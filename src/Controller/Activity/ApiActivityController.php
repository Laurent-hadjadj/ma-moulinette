<?php

/*
 *  Ma-Moulinette
 *  --------------
 *  Copyright (c) 2021-2026.
 *  Laurent HADJADJ <laurent_h@me.com>.
 *  Licensed under the GNU AGPL 3.0 or later (AGPL-3.0-or-later).
 *  ---
 *  Vous pouvez obtenir une copie de la licence à l'adresse suivante :
 *  https://www.gnu.org/licenses/agpl-3.0.html
 */

/**
 * La collecte des tâches SonarQube est assurée par ActivityCollecteCommand (cron ou
 * CLI) : sauvegardeHistorique() ne fait qu'agréger les stats déjà en base.
 */

namespace App\Controller\Activity;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use \Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\HttpFoundation\{JsonResponse, Request, Response};
use Psr\Log\LoggerInterface;
use Doctrine\ORM\EntityManagerInterface;
use App\Entity\{Activity, ActivityHistorique};
use App\Command\Prod\ActivityCollecteCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * Endpoints API de la page Activité : collecte manuelle, agrégation annuelle
 * (sauvegarde dans l'historique) et données des graphiques.
 */
class ApiActivityController extends AbstractController
{
    private static string $europeParis   = 'Europe/Paris';
    private static string $erreur400     = "La requête est incorrecte (Erreur 400).";
    private static string $erreur403     = "Vous devez avoir le rôle ACTIVITY pour réaliser cette action (Erreur 403).";
    private static string $loggerE403    = "[Enregistrement] Accès refusé pour l'utilisateur (pas le rôle ROLE_ACTIVITY).";
    private static string $noData        = 'Pas de données';

    /**
     * Injection des dépendances du contrôleur.
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    public function __construct(
        private EntityManagerInterface $em,
        private Security $security,
        private LoggerInterface $logger,
        private ActivityCollecteCommand $activityCollecteCommand,
    ) {}

    /**
     * Nombre de jours entre deux dates.
     *
     * @param \DateTime $premiereDate
     * @param \DateTime $secondeDate
     *
     * @return int
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    private function calculDifferenceDate(\DateTime $premiereDate, \DateTime $secondeDate): int
    {
        return (int) $premiereDate->diff($secondeDate)->format('%a');
    }

    /**
     * Formate une durée en secondes en H:i:s.
     *
     * @param int $data
     *
     * @return string
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    private function formatDureeMax(int $data): string
    {
        return gmdate("H:i:s", $data);
    }

    /**
     * Moyenne d'analyses par jour.
     *
     * @param int $nbJour
     * @param int $nbAnalyse
     *
     * @return int
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    private function calculAnalyseMoyenne(int $nbJour, int $nbAnalyse): int
    {
        if ($nbJour === 0) {
            return 0;
        }
        return (int) round($nbAnalyse / $nbJour);
    }

    /**
     * Taux de réussite (succès / total), en pourcentage.
     *
     * @param int $nbAnalyseTotal
     * @param int $nbAnalyseReussite
     *
     * @return float
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    private function calculeTauxReussite(int $nbAnalyseTotal, int $nbAnalyseReussite): float
    {
        if ($nbAnalyseTotal === 0) {
            return 0.0;
        }
        return round($nbAnalyseReussite / $nbAnalyseTotal * 100, 1);
    }

    /**
     * Bouton manuel "Lancer la collecte" : invoque directement ActivityCollecteCommand
     * (même pipeline que le cron, y compris CronSupervisionGuard — désactivée depuis la
     * page de supervision, elle ne fait rien non plus ici). Comme en mode cron, la fenêtre
     * s'arrête toujours à hier (J-1) : ce bouton rattrape un retard, jamais le jour même.
     *
     * @return JsonResponse
     *
     * @author    Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    #[Route('/api/secure/activity/collecte-manuelle', name: 'api_activity_collecte_manuelle', methods: ['POST'])]
    public function lancerCollecteManuelle(): JsonResponse
    {
        $this->logger->info('[API] 📥 Requête reçue sur /api/secure/activity/collecte-manuelle');

        if (!$this->isGranted('ROLE_ACTIVITY')) {
            $this->logger->error(self::$loggerE403, ['user' => $this->security->getUser()]);
            return new JsonResponse([
                'code'    => 403,
                'type'    => 'warning',
                'message' => self::$erreur403,
            ], Response::HTTP_OK);
        }

        $output = new BufferedOutput();

        try {
            $exitCode = $this->activityCollecteCommand->run(new ArrayInput([]), $output);
        } catch (\Throwable $e) {
            $this->logger->error('[Activity-CollecteManuelle] ❌ Exception pendant la collecte manuelle.', [
                'error' => $e->getMessage(),
            ]);
            return new JsonResponse([
                'code'    => 500,
                'type'    => 'critical',
                'message' => 'Erreur inattendue pendant la collecte : ' . $e->getMessage(),
            ], Response::HTTP_OK);
        }

        $texte = $output->fetch();

        if ($exitCode !== Command::SUCCESS) {
            $this->logger->error('[Activity-CollecteManuelle] ❌ Collecte manuelle terminée avec des erreurs.', [
                'output' => $texte,
            ]);
            return new JsonResponse([
                'code'    => 500,
                'type'    => 'error',
                'message' => "La collecte a rencontré des erreurs - voir le journal (channel cron) pour le détail.",
            ], Response::HTTP_OK);
        }

        $this->logger->info('[Activity-CollecteManuelle] ℹ️ Collecte manuelle terminée.', ['output' => $texte]);

        return new JsonResponse([
            'code'    => 200,
            'type'    => 'success',
            'message' => "Collecte lancée - les données vont jusqu'à hier inclus (jamais la journée en cours).",
        ], Response::HTTP_OK);
    }

    /**
     * Agrège les statistiques d'activité de l'année courante depuis la base.
     * La collecte des tâches SonarQube est assurée par app:activity:collecte (cron).
     *
     * @return JsonResponse
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    #[Route('/api/secure/activity/sauvegarde', name: 'sauvegarde_historique', methods: ['POST'])]
    public function sauvegardeHistorique(): JsonResponse
    {
        $this->logger->info("[API] 📥 Requête reçue sur /api/activity/sauvegarde");

        $user = $this->security->getUser();

        if (!$this->isGranted('ROLE_ACTIVITY')) {
            $this->logger->error(self::$loggerE403, ['user' => $user]);
            return new JsonResponse([
                'code'    => 403,
                'type'    => 'warning',
                'message' => self::$erreur403,
            ], Response::HTTP_OK);
        }

        $activityRepos              = $this->em->getRepository(Activity::class);
        $activityHistoriqueRepository = $this->em->getRepository(ActivityHistorique::class);
        $dateActuelle = new \DateTime('now', new \DateTimeZone(self::$europeParis));
        $year         = (int) $dateActuelle->format('Y');

        $result = $activityRepos->premiereDate($year);
        if (empty($result['liste']) || !isset($result['liste']['date'])) {
            return new JsonResponse([
                'code'    => 204,
                'type'    => 'warning',
                'message' => 'Aucune donnée d\'activité pour cette année. Lancez la collecte via la commande app:activity:collecte.',
            ], Response::HTTP_OK);
        }

        $donneeTableau[$year]['day'] = $this->calculDifferenceDate(
            new \DateTime($result['liste']['date']),
            $dateActuelle
        );

        $result = $activityRepos->nombreAnalyse($year);
        $donneeTableau[$year]['analyse'] = (int) ($result['request']['nb_analyse'] ?? 0);

        $result = $activityRepos->nombreStatus($year, 'SUCCESS');
        $donneeTableau[$year]['success'] = (int) ($result['request']['nb_status'] ?? 0);

        $result = $activityRepos->nombreStatus($year, 'FAILED');
        // Clé 'failed' pour correspondre au binding SQL du repository (et non 'fail').
        $donneeTableau[$year]['failed'] = (int) ($result['request']['nb_status'] ?? 0);

        $result = $activityRepos->tempsExecutionMax($year);
        // Stocké en SECONDES (colonne max_time INTEGER) ; formaté H:i:s à l'affichage.
        $donneeTableau[$year]['max_time'] = (int) ($result['request']['max_time'] ?? 0);

        // La colonne « Analyse » conserve le TOTAL ; la moyenne va dans sa colonne dédiée.
        $donneeTableau[$year]['analyse_average'] = $this->calculAnalyseMoyenne(
            $donneeTableau[$year]['day'],
            $donneeTableau[$year]['analyse']
        );
        // Taux de réussite = succès / total (et non l'inverse).
        $donneeTableau[$year]['success_rate'] = $this->calculeTauxReussite(
            $donneeTableau[$year]['analyse'],
            $donneeTableau[$year]['success']
        );
        $donneeTableau[$year]['date_enregistrement'] = $dateActuelle;

        // selectActivity() renvoie la clé 'liste' (et non 'request').
        $verifUpdateOuInsert = $activityHistoriqueRepository->selectActivity($year);
        if (empty($verifUpdateOuInsert['liste'])) {
            $ecriture = $activityHistoriqueRepository->insertHistoriqueActivity($donneeTableau);
        } else {
            $ecriture = $activityHistoriqueRepository->updateHistoriqueActivity($donneeTableau);
        }

        // On NE masque plus un échec d'écriture (sinon le front affiche « Aucune donnée »
        // sans raison). Si l'insert/update échoue, on remonte l'erreur explicitement.
        if (($ecriture['code'] ?? 200) !== 200) {
            $this->logger->error('[API] ❌ Échec écriture activity_historique.', $ecriture);
            return new JsonResponse([
                'code'    => 500,
                'type'    => 'error',
                'message' => "Échec de l'enregistrement des statistiques : " . ($ecriture['erreur'] ?? 'erreur inconnue'),
            ], Response::HTTP_OK);
        }

        $tableHistoriqueActivity = $activityHistoriqueRepository->selectActivity();
        if (!empty($tableHistoriqueActivity['liste'])) {
            // max_time est stocké en secondes → formaté H:i:s pour l'affichage.
            foreach ($tableHistoriqueActivity['liste'] as $i => $ligne) {
                $tableHistoriqueActivity['liste'][$i]['max_time'] = $this->formatDureeMax((int) ($ligne['max_time'] ?? 0));
            }
            $tableHistoriqueActivity['liste'][0]['date_enregistrement'] =
                (new \DateTime($tableHistoriqueActivity['liste'][0]['date_enregistrement']))->format('d-m-Y H:i:s');
        }

        return new JsonResponse([
            'code'       => 200,
            'listeDonnee' => $tableHistoriqueActivity,
        ], Response::HTTP_OK);
    }

    /**
     * Récupération des données pour les graphiques d'activité.
     *
     * @return JsonResponse
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    #[Route('/api/secure/activity/dessin', name: 'api_dessin', methods: ['POST'])]
    public function apiDessin(Request $request): JsonResponse
    {
        $this->logger->info("[API] 📥 Requête reçue sur /api/activity/dessin");

        $user = $this->security->getUser();

        if (!$this->isGranted('ROLE_ACTIVITY')) {
            $this->logger->error(self::$loggerE403, ['user' => $user]);
            return new JsonResponse([
                'code'    => 403,
                'type'    => 'warning',
                'message' => self::$erreur403,
            ], Response::HTTP_OK);
        }

        $dateActuelle = new \DateTime('now', new \DateTimeZone(self::$europeParis));
        $activityRepos = $this->em->getRepository(Activity::class);
        $data = json_decode($request->getContent());

        if ($data === null || !property_exists($data, 'source') || !is_string($data->source)) {
            $this->logger->error("[Activity-Dessin] Requête invalide : clé 'source' manquante ou JSON mal formé.", [
                'payload' => $data ?? self::$noData,
            ]);

            return new JsonResponse([
                'code'    => 400,
                'type'    => 'error',
                'message' => self::$erreur400,
            ], Response::HTTP_OK);
        }

        $source   = $data->source;
        $response = [];
        switch ($source) {
            case 'analyse':
                $response = $activityRepos->listeAnalyseJour($dateActuelle->format('Y'));
                break;
            case 'projet':
                $response = $activityRepos->listeProjectAnalyse($dateActuelle->format('Y'));
                break;
            case 'projet_analyse':
                $response = $activityRepos->listeAnalyseProjet($dateActuelle->format('Y'));
                break;
            default:
                $this->logger->error("[Activity-Dessin] ❌ Source inconnue.", ['source' => $source]);

                return new JsonResponse([
                    'code'    => 400,
                    'type'    => 'error',
                    'message' => "La source demandée est inconnue (Erreur 400).",
                ], Response::HTTP_OK);
        }

        return new JsonResponse([
            'code' => 200,
            'listeDonnee' => $response
        ], Response::HTTP_OK);
    }
}
