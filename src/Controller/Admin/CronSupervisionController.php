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

namespace App\Controller\Admin;

use App\Controller\Traits\AppUserAware;
use App\Entity\CronSupervision;
use App\Repository\CronSupervisionRepository;
use App\Service\CronSupervision\CronSupervisionGuard;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Symfony\Component\HttpFoundation\{JsonResponse, Request, Response};
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * [Description CronSupervisionController]
 *
 * Page de supervision des commandes planifiées via Supercronic
 * (docker/etc/cron/ma-moulinette) : pastille vert/gris (dernière exécution
 * réelle, fichier heartbeat var/health/, écrit par CronSupervisionGuard quel
 * que soit l'état actif/inactif) + switch pour désactiver silencieusement
 * une commande sans toucher à la crontab ni redéployer (exécution ignorée,
 * message tracé sur le channel "cron", ce n'est pas un échec du job Supercronic).
 *
 * Jusqu'ici, rien ne permettait de savoir si Supercronic appelle réellement
 * une commande (crontab cassée, conteneur down...) ni de la désactiver sans
 * redéployer.
 *
 * @author     Laurent HADJADJ <laurent_h@me.com>
 * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
 */
#[IsGranted('ROLE_SUPERVISION_CRON', message: 'Vous ne disposez pas des droits suffisants pour accéder à cette page.', statusCode: 403)]
class CronSupervisionController extends AbstractController
{
    use AppUserAware;

    private string $logoEntreprise;
    private string $marqueEntrepriseShort;
    private string $marqueEntrepriseLong;
    private string $environnement;
    private string $version;
    private string $dateCopyright;

    /**
     * EXPECTED_INTERVALS
     *
     * Intervalle maximal attendu (secondes) entre deux exécutions réelles
     * avant de considérer la pastille comme grise - couplé 1:1 à
     * docker/etc/cron/ma-moulinette, à maintenir à la main si la crontab
     * change. 300s (5 min) pour les 3 workers de queue (toutes les minutes,
     * marge x5) ; 93600s (26h = 24h + marge DST/gigue) pour les jobs
     * quotidiens.
     *
     * @var array<string, int>
     */
    private const EXPECTED_INTERVALS = [
        'app:dependency-check:process' => 300,
        'app:zap:process'              => 300,
        'app:npm-audit:process'        => 300,
        'app:dependency-check:purge'   => 93600,
        'app:npm-audit:purge'          => 93600,
        'app:sonar:update-tags'        => 93600,
        'app:collecte:run'             => 93600,
        'app:activity:collecte'        => 93600,
        'app:batch-profiling:purge'    => 93600,
        'app:user-role-log:purge'      => 93600,
        'app:activity:purge'           => 93600,
        'app:user-agent:purge'         => 93600,
    ];

    /**
     * SCHEDULE_LABELS
     *
     * Libellé de planification lisible, affiché tel quel sur la page -
     * même source de vérité que docker/etc/cron/ma-moulinette (texte, pas
     * une ré-interprétation de l'expression cron).
     *
     * @var array<string, string>
     */
    private const SCHEDULE_LABELS = [
        'app:dependency-check:process' => 'Toutes les minutes (1)',
        'app:zap:process'              => 'Toutes les minutes (2)',
        'app:npm-audit:process'        => 'Toutes les minutes (3)',
        'app:dependency-check:purge'   => 'Quotidien, 03h00',
        'app:npm-audit:purge'          => 'Quotidien, 03h15',
        'app:sonar:update-tags'        => 'Quotidien, 00h30',
        'app:collecte:run'             => 'Quotidien, 01h30',
        'app:activity:collecte'        => 'Quotidien, 22h00',
        'app:batch-profiling:purge'    => 'Quotidien, 04h00',
        'app:user-role-log:purge'      => 'Quotidien, 04h15',
        'app:activity:purge'           => 'Quotidien, 04h30',
        'app:user-agent:purge'         => 'Quotidien, 04h45',
    ];

    public function __construct(
        ParameterBagInterface $params,
        private readonly LoggerInterface $logger,
        private readonly CronSupervisionRepository $repository,
        private readonly EntityManagerInterface $em,
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
    ) {
        $this->logoEntreprise = $params->get('logo.entreprise');
        $this->marqueEntrepriseShort = $params->get('marque.entreprise.short');
        $this->marqueEntrepriseLong = $params->get('marque.entreprise.long');
        $this->environnement = $params->get('environnement');
        $this->version = $params->get('version');
        $this->dateCopyright = \date('Y');
    }

    /**
     * [Description for genericRender]
     *
     * @return array<string, mixed>
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    private function genericRender(): array
    {
        return [
            'type_footer' => null,
            'logo_entreprise' => $this->logoEntreprise,
            'marque_entreprise_short' => $this->marqueEntrepriseShort,
            'marque_entreprise_long' => $this->marqueEntrepriseLong,
            'env' => $this->environnement,
            'version' => $this->version,
            'date_copyright' => $this->dateCopyright,
        ];
    }

    /**
     * [Description for index]
     *
     * @return Response
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    #[Route('/admin/supervision-cron', name: 'admin_cron_supervision_index')]
    public function index(): Response
    {
        return $this->render('admin/cron_supervision.html.twig', $this->genericRender());
    }

    /**
     * [Description for list]
     *
     * Renvoie, pour chaque commande planifiée (EXPECTED_INTERVALS), sa
     * dernière exécution réelle (heartbeat), la pastille vert/gris qui en
     * découle, et son état actif/inactif.
     *
     * @return JsonResponse
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    #[Route('/api/secure/admin/supervision-cron/list', name: 'admin_cron_supervision_list', methods: ['GET'])]
    public function list(): JsonResponse
    {
        $now = new \DateTimeImmutable();
        $commandes = [];

        foreach (self::EXPECTED_INTERVALS as $commandName => $expectedInterval) {
            $lastRun = $this->readHeartbeat($commandName);
            $ageSeconds = $now->getTimestamp() - $lastRun->getTimestamp();
            $row = $this->repository->findByCommandName($commandName);

            $commandes[] = [
                'command' => $commandName,
                'planification' => self::SCHEDULE_LABELS[$commandName],
                'derniere_execution' => $lastRun->format('d/m/Y H:i:s'),
                'statut' => $ageSeconds <= $expectedInterval ? 'vert' : 'gris',
                'actif' => $row === null || $row->isActif(),
            ];
        }

        return new JsonResponse([
            'code' => 200,
            'commandes' => $commandes,
        ], Response::HTTP_OK);
    }

    /**
     * [Description for toggle]
     *
     * Active ou désactive une commande. Upsert (une commande jamais encore
     * basculée n'a pas de ligne en base — fail-open côté CronSupervisionGuard).
     *
     * @param Request $request
     *
     * @return JsonResponse
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    #[Route('/api/secure/admin/supervision-cron/toggle', name: 'admin_cron_supervision_toggle', methods: ['POST'])]
    public function toggle(Request $request): JsonResponse
    {
        $data = json_decode($request->getContent());

        if (
            $data === null
            || !property_exists($data, 'command') || !is_string($data->command)
            || !property_exists($data, 'actif') || !is_bool($data->actif)
        ) {
            $this->logger->error('[Supervision] ❌ Requête de bascule invalide (command ou actif manquant/mal typé).');
            return new JsonResponse([
                'code' => 400,
                'type' => 'error',
                'message' => 'Requête invalide (Erreur 400).',
            ], Response::HTTP_OK);
        }

        $commandName = $data->command;
        if (!array_key_exists($commandName, self::EXPECTED_INTERVALS)) {
            $this->logger->error('[Supervision] ❌ Commande inconnue.', ['command' => $commandName]);
            return new JsonResponse([
                'code' => 400,
                'type' => 'error',
                'message' => 'Commande inconnue (Erreur 400).',
            ], Response::HTTP_OK);
        }

        $row = $this->repository->findByCommandName($commandName);
        if ($row === null) {
            $row = (new CronSupervision())->setCommandName($commandName);
            $this->em->persist($row);
        }
        $row->setActif($data->actif);
        $row->setModifiePar($this->appUser()->getCourriel());
        $row->setDateModification(new \DateTime());
        $this->em->flush();

        $this->logger->info('[Supervision] ℹ️ Commande basculée.', [
            'command' => $commandName,
            'actif' => $data->actif,
            'par' => $this->appUser()->getCourriel(),
        ]);

        return new JsonResponse([
            'code' => 200,
            'command' => $commandName,
            'actif' => $row->isActif(),
        ], Response::HTTP_OK);
    }

    /**
     * [Description for readHeartbeat]
     *
     * Lit var/health/<commande>.txt. Absent (jamais exécutée) = sentinelle
     * 01/01/1980, sans pré-création de fichier nécessaire (cf.
     * CronSupervisionGuard).
     *
     * @param string $commandName
     *
     * @return \DateTimeImmutable
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    private function readHeartbeat(string $commandName): \DateTimeImmutable
    {
        $path = $this->projectDir . '/var/health/' . CronSupervisionGuard::sanitize($commandName) . '.txt';
        if (is_file($path)) {
            $content = trim((string) file_get_contents($path));
            $date = \DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $content);
            if ($date !== false) {
                return $date;
            }
        }

        return new \DateTimeImmutable('1980-01-01 00:00:00');
    }
}
