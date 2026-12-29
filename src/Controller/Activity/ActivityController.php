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

namespace App\Controller\Activity;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Symfony\Component\HttpFoundation\{Request, Response};
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Psr\Log\LoggerInterface;

use Doctrine\ORM\EntityManagerInterface;
use App\Entity\{Activity, ActivityHistorique};
use App\Repository\ActivityRepository;
use App\Service\ClientService;
use App\Service\CronSupervision\CronSupervisionGuard;
use App\Service\PdfExportService;
use App\Service\UserAgent\UserAgentTrackingFacade;

/**
 * Page Activité : KPI/tableaux de fréquence d'analyse SonarQube (lecture 100%
 * locale) et export PDF du même rapport.
 */
class ActivityController extends AbstractController
{

    private static string $sonarUrl = "sonar.url";
    private static string $page = "activity/index.html.twig";
    private static string $timezone = 'Europe/Paris';
    private static string $formatDate = 'd/m/Y';
    private static string $mondayThisWeek = 'monday this week';

    /** @var array<int, string> */
    private static array $joursFr = [1 => 'Lundi', 2 => 'Mardi', 3 => 'Mercredi', 4 => 'Jeudi', 5 => 'Vendredi', 6 => 'Samedi', 7 => 'Dimanche'];

    /** @var array<int, string> */
    private static array $moisFr = [
        1 => 'janvier', 2 => 'février', 3 => 'mars', 4 => 'avril', 5 => 'mai', 6 => 'juin',
        7 => 'juillet', 8 => 'août', 9 => 'septembre', 10 => 'octobre', 11 => 'novembre', 12 => 'décembre',
    ];

    private const NO_DATA = 'Pas de données disponibles pour le moment.';

    // Même seuil que CronSupervisionController::EXPECTED_INTERVALS['app:activity:collecte']
    // (26h = 24h + marge DST/gigue) - le job est quotidien, à 22h00.
    private const EXPECTED_COLLECTE_INTERVAL_SECONDS = 93600;

    private string $logoEntreprise;
    private string $marqueEntrepriseShort;
    private string $marqueEntrepriseLong;
    private string $environnement;
    private string $version;
    private string $dateCopyright;

    /**
     * Injection des dépendances du contrôleur.
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 or later (AGPL-3.0-or-later).
     */
    public function __construct(
        private EntityManagerInterface $em,
        ParameterBagInterface $params,
        private ClientService $client,
        private PdfExportService $pdfExportService,
        private LoggerInterface $logger,
        private UserAgentTrackingFacade $tracking,
        private CronSupervisionGuard $cronGuard
    ) {
        $this->logoEntreprise = $params->get('logo.entreprise');
        $this->marqueEntrepriseShort = $params->get('marque.entreprise.short');
        $this->marqueEntrepriseLong = $params->get('marque.entreprise.long');
        $this->environnement = $params->get('environnement');
        $this->version = $params->get('version');
        $this->dateCopyright = \date('Y');
    }

    /**
     * Valeurs par défaut communes à tous les rendus de cette page.
     *
     * @return array<int|string, mixed>
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 or later (AGPL-3.0-or-later).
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
            'date_copyright' => $this->dateCopyright
        ];
    }

    /**
     * Page Activité : tableaux locaux (toujours affichés) + vérification de
     * disponibilité de SonarQube et de fraîcheur de la collecte.
     *
     * @return Response
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 or later (AGPL-3.0-or-later).
     */
    #[Route('/activity', name: 'activity', methods: 'GET')]
    #[IsGranted('ROLE_ACTIVITY')]
    public function index(): Response
    {
        $this->tracking->track('ACTIVITY');

        $activityRepos = $this->em->getRepository(Activity::class);
        $activityHistoriqueRepos = $this->em->getRepository(ActivityHistorique::class);

        $actualDate = new \DateTime('now', new \DateTimeZone(self::$timezone));
        $actualYear = $actualDate->format('Y');

        $data = [
            'year' => '---',
            'day' => '---',
            'analyse' => '---',
            'success' => '---',
            'failed' => '---',
            'max_time' => '---',
            'analyse_average' => '---',
            'success_rate' => '---',
            'date_enregistrement' => '---'
        ];

        $render = $this->genericRender();
        $render['data'] = [$data];

        // Calculés dès maintenant (lecture 100% locale) pour s'afficher même si l'appel SonarQube
        // ci-dessous échoue : ce contenu n'a aucune dépendance au serveur SonarQube.
        $render += $this->buildTableauxLocaux($activityRepos);

        $sonarUrl = $this->getParameter(self::$sonarUrl);
        // évite un double slash si SONAR_URL finit par "/"
        $url = rtrim(is_string($sonarUrl) ? $sonarUrl : '', '/');
        $queryParams = ['ps' => 1];
        $result = $this->client->httpActivity("$url/api/ce/activity?" . http_build_query($queryParams));

        if (isset($result['code']) && in_array($result['code'], [400, 401, 403, 404, 407, 414, 418, 422, 429, 500, 502, 503, 504, 505])) {
            $this->logger->error('[Activity-Page] ❌ Échec de l\'appel httpActivity.', [
                'code' => $result['code'],
                'erreur' => $result['erreur'] ?? self::NO_DATA
            ]);
            $this->addFlash('notice', [
                'type' => 'error',
                'message' => '❌' . ($result['erreur'] ?? 'Erreur SonarQube')
            ]);
            return $this->render(self::$page, $render);
        }

        $selectActivity = $activityRepos->selectActivity($actualYear);
        if (($selectActivity['code'] ?? 0) !== 200) {
            $this->logger->error('[Activity-Page] ❌ Échec de la requête selectActivity.', [
                'code' => $selectActivity['code'] ?? self::NO_DATA,
                'erreur' => $selectActivity['erreur'] ?? self::NO_DATA
            ]);
            $this->addFlash('notice', [
                'type' => 'error',
                'message' => "❌ Une erreur est survenue lors de la récupération des analyses."
            ]);
            return $this->render(self::$page, $render);
        }

        $listeAnalyse = $selectActivity['liste'];
        if (empty($listeAnalyse)) {
            $this->addFlash('notice', [
                'type' => 'warning',
                'message' => "⚠️ Aucune analyse en base pour cette année. La collecte automatique (cron « app:activity:collecte ») alimentera la table."
            ]);
            return $this->render(self::$page, $render);
        }

        $dernierDate = $activityRepos->dernierDate();
        if (($dernierDate['code'] ?? 0) !== 200 || empty($dernierDate['liste']['date'])) {
            $this->logger->warning('[Activity-Page] ⚠️ Date de dernière analyse indisponible.');
            $this->addFlash('notice', [
                'type' => 'warning',
                'message' => "⚠️ La date de dernière analyse est indisponible."
            ]);
            return $this->render(self::$page, $render);
        }
        $dateBase = new \DateTime($dernierDate['liste']['date']);

        // Si activity_historique est vide (jamais généré), un seul message d'action et on s'arrête :
        // pas la comparaison de fraîcheur ci-dessous, qui prêterait à confusion ("à jour" sans tableau).
        $listeHistorique = $activityHistoriqueRepos->selectActivity();
        if (empty($listeHistorique['liste'])) {
            $this->addFlash('notice', [
                'type' => 'primary',
                'message' => "📊 Aucune statistique n'a encore été générée. Cliquez sur « Recalculer les statistiques » pour construire le tableau."
            ]);
            return $this->render(self::$page, $render);
        }

        // Fraîcheur jugée sur le heartbeat de la commande (non sur un écart de date avec la dernière
        // analyse SonarQube) : app:activity:collecte s'arrête toujours à J-1 par conception, et un
        // week-end sans analyse donnerait un faux retard alors que la collecte a bien tourné.
        $derniereExecutionCollecte = $this->cronGuard->lastRun('app:activity:collecte');
        $ageExecutionSecondes = (new \DateTimeImmutable('now', new \DateTimeZone(self::$timezone)))->getTimestamp()
            - $derniereExecutionCollecte->getTimestamp();

        if ($ageExecutionSecondes > self::EXPECTED_COLLECTE_INTERVAL_SECONDS) {
            $this->addFlash('notice', [
                'type' => 'warning',
                'message' => "⏳ La collecte automatique « app:activity:collecte » ne semble plus s'exécuter depuis le "
                    . $derniereExecutionCollecte->format('d/m/Y à H:i') . " — vérifiez la page de supervision des traitements planifiés."
            ]);
        } else {
            $this->addFlash('notice', [
                'type' => 'info',
                'message' => "📌 La collecte automatique est active (dernière exécution le " . $derniereExecutionCollecte->format('d/m/Y à H:i')
                    . "). Dernière analyse SonarQube enregistrée en base le " . $dateBase->format(self::$formatDate) . "."
            ]);
        }

        $nombreLignes = count($listeHistorique['liste']);
        for ($i = 0; $i < $nombreLignes; $i++) {
            $listeHistorique['liste'][$i]['max_time'] = gmdate('H:i:s', (int) $listeHistorique['liste'][$i]['max_time']);
        }

        /** On formate la date d'enregistrement (depuis l'historique BDD, pas $result qui est l'API SonarQube) */
        $rawDateEnregistrement = $listeHistorique['liste'][0]['date_enregistrement'] ?? null;
        $listeHistorique['liste'][0]['date_enregistrement'] = $rawDateEnregistrement
            ? (new \DateTime($rawDateEnregistrement))->format('d-m-Y H:i:s')
            : (new \DateTime('1980-01-01 00:00:00'))->format('d-m-Y H:i:s');

        $render['data'] = $listeHistorique['liste'];
        return $this->render(self::$page, $render);
    }

    /**
     * Construit les blocs KPI/semaine/mois/top10 affichés sur la page Activité — même logique
     * d'agrégation que rapportPdf(), mais pour le rendu web direct. Lecture 100% locale (table
     * `activity`).
     *
     * @param \App\Repository\ActivityRepository $activityRepos
     *
     * @return array<string, mixed>
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 or later (AGPL-3.0-or-later).
     */
    private function buildTableauxLocaux(ActivityRepository $activityRepos): array
    {
        $maintenant = new \DateTimeImmutable('now', new \DateTimeZone(self::$timezone));

        /** KPI sur les 90 derniers jours (même période que le rapport PDF). */
        $debutKpi = $maintenant->modify('-90 days');
        $periodeKpi = $activityRepos->listeAnalyseProjetPeriode($debutKpi);
        $joursKpi = ($periodeKpi['code'] ?? 0) === 200 ? $periodeKpi['request'] : [];

        $totalAnalyses = 0;
        $joursAvecActivite = 0;
        $jourPic = ['date' => '—', 'analyse' => 0];
        foreach ($joursKpi as $j) {
            $analyse = (int) $j['analyse'];
            $totalAnalyses += $analyse;
            if ($analyse > 0) {
                $joursAvecActivite++;
            }
            if ($analyse > $jourPic['analyse']) {
                $jourPic = ['date' => (new \DateTimeImmutable($j['day']))->format(self::$formatDate), 'analyse' => $analyse];
            }
        }
        $countProjetsKpi = $activityRepos->countProjetsDistinctsPeriode($debutKpi);
        $totalProjetsKpi = ($countProjetsKpi['code'] ?? 0) === 200 ? (int) ($countProjetsKpi['request']['total'] ?? 0) : 0;
        $moyenneJourKpi = $joursAvecActivite > 0 ? round($totalAnalyses / $joursAvecActivite, 1) : 0;

        // $ancreJour = dernier jour avec des données réelles, plafonné à hier (la collecte ne va
        // jamais au-delà) : évite un "hier" vide le lundi ou après un jour sans aucune analyse.
        // Utilisé ci-dessous pour le bloc horaire et pour choisir quelle semaine afficher.
        $hierMinuit = $maintenant->modify('-1 day')->setTime(0, 0);
        $dernierJourCollecteGlobal = $activityRepos->dernierDate();
        $dernierJourAvecDonnees = (($dernierJourCollecteGlobal['code'] ?? 0) === 200 && !empty($dernierJourCollecteGlobal['liste']['date']))
            ? (new \DateTimeImmutable($dernierJourCollecteGlobal['liste']['date'], new \DateTimeZone(self::$timezone)))->setTime(0, 0)
            : $hierMinuit;
        $ancreJour = $dernierJourAvecDonnees < $hierMinuit ? $dernierJourAvecDonnees : $hierMinuit;

        // Semaine de $ancreJour (bascule sur la précédente si la semaine en cours n'a encore aucune
        // donnée), toujours affichée lundi->dimanche avec zero-fill (listeAnalyseProjetPeriode ne
        // retourne que les jours ayant au moins une analyse) : samedi/dimanche restent masqués s'ils
        // sont vides (voir le `continue` plus bas), lundi à vendredi sont toujours affichés.
        $aujourdHuiMinuit = $maintenant->setTime(0, 0);
        $lundiSemaine = $ancreJour->modify(self::$mondayThisWeek)->setTime(0, 0);
        $borneSemaine = $lundiSemaine->modify('+6 days');
        $periodeSemaine = $activityRepos->listeAnalyseProjetPeriode($lundiSemaine);
        $semaineRows = ($periodeSemaine['code'] ?? 0) === 200 ? $periodeSemaine['request'] : [];
        $parJourSemaine = [];
        foreach ($semaineRows as $j) {
            $parJourSemaine[(new \DateTimeImmutable($j['day']))->format('Y-m-d')] = [
                'analyse' => (int) $j['analyse'],
                'projet' => (int) $j['projet'],
            ];
        }
        $semaineTable = [];
        for ($jourCourant = $lundiSemaine; $jourCourant <= $borneSemaine; $jourCourant = $jourCourant->modify('+1 day')) {
            $cle = $jourCourant->format('Y-m-d');
            $analyse = $parJourSemaine[$cle]['analyse'] ?? 0;
            $projet = $parJourSemaine[$cle]['projet'] ?? 0;
            $estWeekEnd = (int) $jourCourant->format('N') >= 6;
            if ($estWeekEnd && $analyse === 0) {
                continue;
            }
            $semaineTable[] = [
                'jour' => self::$joursFr[(int) $jourCourant->format('N')] . ' ' . $jourCourant->format('d/m'),
                'analyse' => $analyse,
                'projet' => $projet,
                'percent' => $analyse > 0 ? round(($projet / $analyse) * 100, 1) : 0,
            ];
        }
        $semaineLabel = 'Semaine du ' . $lundiSemaine->format('d/m') . ' au ' . $borneSemaine->format('d/m');

        // Mois en cours, regroupé par semaine ISO (1er du mois -> aujourd'hui), zero-fill. Clé
        // 'o-W' (année ISO + semaine), pas seulement 'W', pour ne jamais confondre 2 semaines
        // 52/53 d'années différentes.
        $debutMois = $maintenant->modify('first day of this month')->setTime(0, 0);
        $periodeMois = $activityRepos->listeAnalyseProjetPeriode($debutMois);
        $moisRows = ($periodeMois['code'] ?? 0) === 200 ? $periodeMois['request'] : [];

        // Requête dédiée bornée au lundi de la 1re semaine ISO du mois (pas au 1er du mois) : cette
        // semaine ISO chevauche souvent le mois précédent (ex. semaine 49 pour décembre), des jours
        // que $moisRows ne contient pas. $moisRows/$debutMois restent utilisés tels quels pour le Top
        // 8 projets du mois plus bas, volontairement calendaire strict.
        $debutMoisSemaine = $debutMois->modify(self::$mondayThisWeek)->setTime(0, 0);
        $periodeMoisSemaine = $activityRepos->listeAnalyseProjetPeriode($debutMoisSemaine);
        $moisSemaineRows = ($periodeMoisSemaine['code'] ?? 0) === 200 ? $periodeMoisSemaine['request'] : [];

        $moisParSemaine = [];
        foreach ($moisSemaineRows as $j) {
            $date = new \DateTimeImmutable($j['day']);
            $cle = $date->format('o-W');
            if (!isset($moisParSemaine[$cle])) {
                $moisParSemaine[$cle] = [
                    'semaine' => 'Semaine ' . $date->format('W') . ' (' . $date->modify(self::$mondayThisWeek)->format('d/m') . '-' . $date->modify('sunday this week')->format('d/m') . ')',
                    'analyse' => 0,
                    'projet_max' => 0,
                ];
            }
            $moisParSemaine[$cle]['analyse'] += (int) $j['analyse'];
            $moisParSemaine[$cle]['projet_max'] = max($moisParSemaine[$cle]['projet_max'], (int) $j['projet']);
        }
        $semaineAujourdHui = $aujourdHuiMinuit->modify(self::$mondayThisWeek);
        for ($semaineCourante = $debutMois->modify(self::$mondayThisWeek); $semaineCourante <= $semaineAujourdHui; $semaineCourante = $semaineCourante->modify('+7 days')) {
            $cle = $semaineCourante->format('o-W');
            if (!isset($moisParSemaine[$cle])) {
                $moisParSemaine[$cle] = [
                    'semaine' => 'Semaine ' . $semaineCourante->format('W') . ' (' . $semaineCourante->format('d/m') . '-' . $semaineCourante->modify('sunday this week')->format('d/m') . ')',
                    'analyse' => 0,
                    'projet_max' => 0,
                ];
            }
        }
        ksort($moisParSemaine);
        foreach ($moisParSemaine as &$semaine) {
            $semaine['percent'] = $semaine['analyse'] > 0 ? round(($semaine['projet_max'] / $semaine['analyse']) * 100, 1) : 0;
        }
        unset($semaine);
        $moisTable = array_values($moisParSemaine);

        // Positionné sur $ancreJour (jamais "aujourd'hui", jamais collecté) : plage 7h-19h.
        $debutJour = $ancreJour;
        $finJour = $debutJour->modify('+1 day');
        $distributionHoraire = $activityRepos->distributionHoraireJour($debutJour, $finJour);
        $heureRows = (($distributionHoraire['code'] ?? 0) === 200) ? $distributionHoraire['request'] : [];
        $parHeure = [];
        foreach ($heureRows as $h) {
            $parHeure[(int) $h['heure']] = ['analyse' => (int) $h['analyse'], 'projet' => (int) $h['projet']];
        }

        /**
         * Le graphique garde les 13 heures (7h-19h) avec des zéros, pour visualiser les creux de la
         * journée ; le tableau, lui, ne liste que les heures avec des données — même convention que semaine_table/mois_table (listeAnalyseProjetPeriode ne retourne déjà que les jours/semaines
         * avec au moins une analyse). */
        $heureChart = [];
        $heureTable = [];
        for ($heure = 7; $heure <= 19; $heure++) {
            $analyse = $parHeure[$heure]['analyse'] ?? 0;
            $projet = $parHeure[$heure]['projet'] ?? 0;
            $ligne = [
                'heure' => sprintf('%02dh', $heure),
                'analyse' => $analyse,
                'projet' => $projet,
                'percent' => $analyse > 0 ? round(($projet / $analyse) * 100, 1) : 0,
            ];
            $heureChart[] = $ligne;
            if ($analyse > 0) {
                $heureTable[] = $ligne;
            }
        }

        /** Top 10 pics d'analyse (toutes périodes confondues) — inchangé, pas de ligne Autres/total. */
        $top10Pics = $activityRepos->top10PicsAnalyse(10);
        $top10PicsTable = (($top10Pics['code'] ?? 0) === 200) ? array_map(static fn(array $j) => [
            'date' => self::formatDateLettres(new \DateTimeImmutable($j['day'])),
            'analyse' => (int) $j['analyse'],
            'projet' => (int) $j['projet'],
        ], $top10Pics['request']) : [];

        /**
         * Top 8 projets — semaine ($lundiSemaine, potentiellement la semaine précédente si $ancreJour
         * y a basculé ci-dessus) / mois en cours, avec ligne "Autres" + total.
         */
        $totalAnalysesSemaine = array_sum(array_map(static fn(array $j) => (int) $j['analyse'], $semaineRows));
        $topSemaine = $activityRepos->topProjetsPeriode($lundiSemaine, 8);
        $topSemaineTable = $this->buildTopProjetsAvecAutres(
            (($topSemaine['code'] ?? 0) === 200) ? $topSemaine['request'] : [],
            $totalAnalysesSemaine
        );

        $totalAnalysesMois = array_sum(array_map(static fn(array $j) => (int) $j['analyse'], $moisRows));
        $topMois = $activityRepos->topProjetsPeriode($debutMois, 8);
        $topMoisTable = $this->buildTopProjetsAvecAutres(
            (($topMois['code'] ?? 0) === 200) ? $topMois['request'] : [],
            $totalAnalysesMois
        );

        return [
            'kpi_total_analyses' => $totalAnalyses,
            'kpi_total_projets' => $totalProjetsKpi,
            'kpi_moyenne_jour' => $moyenneJourKpi,
            'kpi_jour_pic' => $jourPic,
            'heure_date_label' => self::formatDateLettres($debutJour),
            'heure_table' => $heureTable,
            'heure_chart' => $heureChart,
            'semaine_table' => $semaineTable,
            'semaine_label' => $semaineLabel,
            'mois_table' => $moisTable,
            'top10_pics' => $top10PicsTable,
            'top10_projets_semaine' => $topSemaineTable,
            'top10_projets_mois' => $topMoisTable,
        ];
    }

    /**
     * Date "en lettres" (ex. "Lundi 24 novembre"), sans année — utilisé pour le tableau Top 10 des
     * pics d'analyse, où le jour de semaine aide à repérer un motif récurrent sur plusieurs mois.
     *
     * @param \DateTimeImmutable $date
     *
     * @return string
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 or later (AGPL-3.0-or-later).
     */
    private static function formatDateLettres(\DateTimeImmutable $date): string
    {
        return sprintf(
            '%s %d %s',
            self::$joursFr[(int) $date->format('N')],
            (int) $date->format('j'),
            self::$moisFr[(int) $date->format('n')]
        );
    }

    /**
     * Complète un top N projets (maven_key/project_name/analyse) avec une ligne "Autres" (somme des
     * analyses hors top N) et un pourcentage de part du total de la période, pour chaque ligne y
     * compris "Autres".
     *
     * @param array<int, array<string, mixed>> $topRows
     * @param int $totalPeriode
     *
     * @return array{table: array<int, array<string, mixed>>, total: int}
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 or later (AGPL-3.0-or-later).
     */
    private function buildTopProjetsAvecAutres(array $topRows, int $totalPeriode): array
    {
        $sommeAffichee = array_sum(array_map(static fn(array $j) => (int) $j['analyse'], $topRows));
        $autres = $totalPeriode - $sommeAffichee;

        $table = array_map(static function (array $j) use ($totalPeriode) {
            $analyse = (int) $j['analyse'];
            return [
                'maven_key' => $j['maven_key'],
                'project_name' => $j['project_name'],
                'analyse' => $analyse,
                'percent' => $totalPeriode > 0 ? round(($analyse / $totalPeriode) * 100, 1) : 0,
            ];
        }, $topRows);

        if ($autres > 0) {
            $table[] = [
                'maven_key' => null,
                'project_name' => 'Autres',
                'analyse' => $autres,
                'percent' => $totalPeriode > 0 ? round(($autres / $totalPeriode) * 100, 1) : 0,
            ];
        }

        return ['table' => $table, 'total' => $totalPeriode];
    }

    /**
     * Export PDF du rapport Activité : synthèse, histogramme hebdomadaire, journées de pic détectées
     * (écart significatif à la moyenne) et top projets, sur une période glissante (90 jours par
     * défaut). Lecture 100% locale (table `activity`), aucun appel SonarQube — contrairement
     * à index(), qui vérifie en plus la disponibilité du serveur.
     *
     * @param Request $request
     *
     * @return Response
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 or later (AGPL-3.0-or-later).
     */
    #[Route('/activity/rapport/pdf', name: 'activity_rapport_pdf', methods: ['GET'])]
    #[IsGranted('ROLE_ACTIVITY')]
    public function rapportPdf(Request $request): Response
    {
        $days = max(7, (int) $request->query->get('days', 90));
        $download = (bool) $request->query->get('download', false);

        $fin = new \DateTimeImmutable('today', new \DateTimeZone(self::$timezone));
        $debut = $fin->modify("-{$days} days");

        $activityRepos = $this->em->getRepository(Activity::class);
        $periode = $activityRepos->listeAnalyseProjetPeriode($debut);
        $jours = ($periode['code'] ?? 0) === 200 ? $periode['request'] : [];

        $totalAnalyses = 0;
        $joursAvecActivite = 0;
        $jourPic = ['date' => '—', 'analyse' => 0];
        $sommeAnalyse = 0;
        foreach ($jours as $j) {
            $analyse = (int) $j['analyse'];
            $totalAnalyses += $analyse;
            if ($analyse > 0) {
                $joursAvecActivite++;
                $sommeAnalyse += $analyse;
            }
            if ($analyse > $jourPic['analyse']) {
                $jourPic = ['date' => (new \DateTimeImmutable($j['day']))->format(self::$formatDate), 'analyse' => $analyse];
            }
        }
        $moyenneJour = $joursAvecActivite > 0 ? round($sommeAnalyse / $joursAvecActivite, 1) : 0;

        /**
         * Détection des journées de pic : écart significatif à la moyenne (seuil = 2x la moyenne, avec
         * un plancher absolu pour éviter de signaler du bruit sur un faible volume). Classification
         * large/concentré selon le ratio projets distincts / analyses. */
        $seuilPic = max(10, $moyenneJour * 2);
        $pics = [];
        foreach ($jours as $j) {
            $analyse = (int) $j['analyse'];
            $projet = (int) $j['projet'];
            if ($analyse >= $seuilPic) {
                $pics[] = [
                    'date' => (new \DateTimeImmutable($j['day']))->format(self::$formatDate),
                    'dateIso' => $j['day'],
                    'analyse' => $analyse,
                    'projet' => $projet,
                    // $analyse >= $seuilPic >= 10 à ce point : la division par zéro est déjà
                    // impossible, pas besoin d'un garde-fou supplémentaire.
                    'type' => ($projet / $analyse) < 0.3 ? 'concentre' : 'large',
                ];
            }
        }

        /** Agrégation par semaine ISO pour l'histogramme (lisible sur 90 jours,
         *  contrairement à une barre par jour). */
        $semaines = [];
        foreach ($jours as $j) {
            $date = new \DateTimeImmutable($j['day']);
            $cle = $date->format('o-W');
            if (!isset($semaines[$cle])) {
                $lundi = $date->modify(self::$mondayThisWeek);
                $dimanche = $date->modify('sunday this week');
                $semaines[$cle] = [
                    'label' => $lundi->format('d/m') . '-' . $dimanche->format('d/m'),
                    'total' => 0,
                    'projet_max' => 0,
                    'pic' => null,
                ];
            }
            $semaines[$cle]['total'] += (int) $j['analyse'];
            $semaines[$cle]['projet_max'] = max($semaines[$cle]['projet_max'], (int) $j['projet']);
        }
        foreach ($pics as $pic) {
            $date = new \DateTimeImmutable($pic['dateIso']);
            $cle = $date->format('o-W');
            if (isset($semaines[$cle])) {
                $semaines[$cle]['pic'] = $pic['type'];
            }
        }
        $semaines = array_values($semaines);

        $topProjetsResult = $activityRepos->topProjetsPeriode($debut, 10);
        $topProjets = ($topProjetsResult['code'] ?? 0) === 200 ? $topProjetsResult['request'] : [];

        $countProjetsResult = $activityRepos->countProjetsDistinctsPeriode($debut);
        $totalProjets = ($countProjetsResult['code'] ?? 0) === 200 ? (int) ($countProjetsResult['request']['total'] ?? 0) : 0;

        $rapport = [
            'periode_label' => sprintf('%s — %s (%d jours)', $debut->format(self::$formatDate), $fin->format(self::$formatDate), $days),
            'total_analyses' => $totalAnalyses,
            'total_projets' => $totalProjets,
            'moyenne_jour' => $moyenneJour,
            'jour_pic' => $jourPic,
            'semaines' => $semaines,
            'pics' => $pics,
            'top_projets' => $topProjets,
        ];

        $pdfContent = $this->pdfExportService->generateActivityPdf($rapport, 'Document Interne');

        $disposition = $download ? ResponseHeaderBag::DISPOSITION_ATTACHMENT : ResponseHeaderBag::DISPOSITION_INLINE;
        $filename = sprintf('rapport_activity_%s.pdf', date('Y-m-d_H-i'));

        return new Response($pdfContent, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => $disposition . '; filename=' . $filename,
        ]);
    }
}
