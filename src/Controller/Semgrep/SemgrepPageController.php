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

declare(strict_types=1);

namespace App\Controller\Semgrep;

use App\Controller\Traits\AppUserAware;
use App\Entity\SemgrepFinding;
use App\Repository\{SemgrepFindingRepository, SemgrepScanRepository};
use App\Service\{MesProjets, PdfExportService};
use App\Service\UserAgent\UserAgentTrackingFacade;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Symfony\Component\HttpFoundation\{Request, Response};
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * [Description SemgrepPageController]
 *
 * Pages web du module Semgrep (référentiel externe) — même rôle (`ROLE_SECURITY`)
 * et même anti-IDOR (périmètre `groupe_fonctionnel`) que les autres modules
 * de sécurité, mais pipeline MANUEL : Semgrep ne peut pas tourner sur le
 * serveur, c'est un utilisateur qui dépose son rapport à la main via un
 * formulaire (/semgrep/importer) et non via une queue.
 *
 * Pages :
 *  - /semgrep                                        -> index : liste des rapports déposés
 *  - /semgrep/importer                               -> formulaire d'import
 *  - /semgrep/projet/{group}/{artifact}/{version}    -> détail d'un scan
 */
#[IsGranted('ROLE_SECURITY')]
class SemgrepPageController extends AbstractController
{
    use AppUserAware;

    /** Permissif aussi pour ruleReference : un check_id de secours (règle hors référentiel externe) est un identifiant pointé, ex. "generic.secrets.security.detected-bcrypt-hash.detected-bcrypt-hash". */
    private const REGEX = '[A-Za-z0-9._-]+';
    private const HORS_PERIMETRE = 'Projet hors périmètre.';
    private const PAGE_INDEX = 'semgrep/index.html.twig';

    private string $logoEntreprise;
    private string $marqueEntrepriseShort;
    private string $marqueEntrepriseLong;
    private string $environnement;
    private string $version;
    private string $dateCopyright;

    public function __construct(
        ParameterBagInterface $params,
        private readonly SemgrepScanRepository $scanRepository,
        private readonly SemgrepFindingRepository $findingRepository,
        private readonly LoggerInterface $logger,
        private readonly MesProjets $mesProjets,
        private readonly UserAgentTrackingFacade $tracking,
        private readonly PdfExportService $pdfExportService,
    ) {
        $this->logoEntreprise        = $params->get('logo.entreprise');
        $this->marqueEntrepriseShort = $params->get('marque.entreprise.short');
        $this->marqueEntrepriseLong  = $params->get('marque.entreprise.long');
        $this->environnement         = $params->get('environnement');
        $this->version               = $params->get('version');
        $this->dateCopyright         = date('Y');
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
            'type_footer'             => null,
            'logo_entreprise'         => $this->logoEntreprise,
            'marque_entreprise_short' => $this->marqueEntrepriseShort,
            'marque_entreprise_long'  => $this->marqueEntrepriseLong,
            'env'                     => $this->environnement,
            'version'                 => $this->version,
            'date_copyright'          => $this->dateCopyright,
        ];
    }

    /**
     * [Description for mesProjetsAccessibles]
     *
     * Ensemble des "{group}:{artifact}" accessibles à l'utilisateur connecté
     * selon ses groupes_fonctionnels, et liste brute {id, text} pour peupler
     * le select2 du formulaire d'import — même source que ProjetController
     * (`ListeProjetRepository::selectListeProjetByGroupe()` via `MesProjets`).
     *
     * @return array{allowed: array<string, true>, projets: array<int, array<string, mixed>>}|null
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    private function mesProjetsAccessibles(): ?array
    {
        $groupes = $this->appUser()->getListeGroupeFonctionnel();
        if (empty($groupes)) {
            return null;
        }
        $mesProjets = $this->mesProjets->liste($groupes);
        if (($mesProjets['code'] ?? 500) !== 200 || !isset($mesProjets['projets'])) {
            return null;
        }
        $allowed = [];
        foreach ($mesProjets['projets'] as $projet) {
            if (isset($projet['id'])) {
                $allowed[(string) $projet['id']] = true;
            }
        }
        return ['allowed' => $allowed, 'projets' => $mesProjets['projets']];
    }

    /**
     * [Description for isProjectAccessible]
     *
     * @param string $group
     * @param string $artifact
     *
     * @return bool
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    private function isProjectAccessible(string $group, string $artifact): bool
    {
        $mes = $this->mesProjetsAccessibles();
        return $mes !== null && isset($mes['allowed']["{$group}:{$artifact}"]);
    }

    /**
     * [Description for index]
     *
     * @return Response
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    #[Route('/semgrep', name: 'semgrep_index', methods: ['GET'])]
    public function index(): Response
    {
        $this->tracking->track('SEMGREP_INDEX');

        $render = $this->genericRender();

        $mes = $this->mesProjetsAccessibles();
        if ($mes === null) {
            $this->addFlash('notice', [
                'type'    => 'info',
                'message' => 'ℹ️ Aucun projet accessible dans votre périmètre groupe_fonctionnel.',
            ]);
            $render['scans'] = [];
            return $this->render(self::PAGE_INDEX, $render);
        }

        $allowedKeys = array_keys($mes['allowed']);
        $result = $this->scanRepository->listLatestPerProject();
        if ($result['code'] !== 200) {
            $this->logger->error('[Semgrep] ❌ Échec de la requête listLatestPerProject.', [
                'code' => $result['code'], 'erreur' => $result['erreur'],
            ]);
            $this->addFlash('notice', [
                'type'    => 'error',
                'message' => sprintf('❌ La récupération des rapports Semgrep a échoué (Erreur %s). %s', $result['code'], $result['erreur']),
            ]);
            $render['scans'] = [];
            return $this->render(self::PAGE_INDEX, $render);
        }

        $render['scans'] = array_values(array_filter(
            $result['liste'],
            static fn(array $row) => in_array($row['project_group'] . ':' . $row['project_artifact'], $allowedKeys, true)
        ));

        return $this->render(self::PAGE_INDEX, $render);
    }

    /**
     * [Description for importer]
     *
     * @return Response
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    #[Route('/semgrep/importer', name: 'semgrep_importer', methods: ['GET'])]
    public function importer(): Response
    {
        $this->tracking->track('SEMGREP_IMPORTER');

        $render = $this->genericRender();

        $mes = $this->mesProjetsAccessibles();
        $render['liste_projet'] = $mes['projets'] ?? [];

        return $this->render('semgrep/importer.html.twig', $render);
    }

    /**
     * [Description for historique]
     *
     * Page historique d'un projet — évolution dans le temps de tous ses rapports Semgrep
     * déposés, toutes versions confondues. Déclarée AVANT semgrep_detail : sinon le segment
     * {version} de cette dernière capture "historique" (même précaution que sur la page
     * dc_projet_history/dc_projet).
     *
     * @param string $group
     * @param string $artifact
     * @param Request $request
     *
     * @return Response
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    #[Route(
        path: '/semgrep/projet/{group}/{artifact}/historique',
        name: 'semgrep_historique',
        methods: ['GET'],
        requirements: ['group' => self::REGEX, 'artifact' => self::REGEX]
    )]
    public function historique(string $group, string $artifact, Request $request): Response
    {
        $this->tracking->track('SEMGREP_HISTORIQUE');

        $render = $this->genericRender();
        $render['project_group']    = $group;
        $render['project_artifact'] = $artifact;

        if (!$this->isProjectAccessible($group, $artifact)) {
            $this->logger->warning('[Semgrep] ⚠️ Projet hors périmètre de l\'utilisateur (historique).', [
                'group' => $group, 'artifact' => $artifact,
            ]);
            throw $this->createAccessDeniedException(self::HORS_PERIMETRE);
        }

        $result = $this->scanRepository->listHistoryForProject($group, $artifact);
        if ($result['code'] !== 200) {
            $this->logger->error('[Semgrep] ❌ Échec de la requête listHistoryForProject.', [
                'group' => $group, 'artifact' => $artifact, 'code' => $result['code'], 'erreur' => $result['erreur'],
            ]);
            $this->addFlash('notice', [
                'type'    => 'error',
                'message' => sprintf('❌ La récupération de l\'historique Semgrep a échoué (Erreur %s). %s', $result['code'], $result['erreur']),
            ]);
            $render['show_no_change']    = false;
            $render['nb_hidden_days']    = 0;
            $render['history']           = [];
            $render['chart_data']        = ['labels' => [], 'versions' => [], 'critical' => [], 'major' => [], 'minor' => []];
            $render['nb_scans']          = 0;
            $render['nb_days']           = 0;
            $render['nb_rows_displayed'] = 0;
            $render['first_scan_date']   = null;
            $render['last_scan_date']    = null;
            $render['nb_versions']       = 0;
            return $this->render('semgrep/historique.html.twig', $render);
        }
        $history = $result['liste'];

        /**
         * Regroupement par jour calendaire (1 ligne/jour, compteur de rapports ce jour-là) —
         * même convention que DependencyCheckPageController::history(). Toggle
         * '?show_no_change=1' pour voir le détail brut par rapport.
         */
        $dailyByKey = [];
        foreach ($history as $s) {
            $dayKey = $s['scan_date']->format('Y-m-d');
            $nbScansJour = ($dailyByKey[$dayKey]['nb_scans_jour'] ?? 0) + 1;
            $dailyByKey[$dayKey] = $s;
            $dailyByKey[$dayKey]['nb_scans_jour'] = $nbScansJour;
        }
        $daily = $this->computeDeltas(array_values($dailyByKey));

        $showNoChange = in_array(
            (string) $request->query->get('show_no_change', ''),
            ['1', 'true', 'on'],
            true
        );
        $render['show_no_change'] = $showNoChange;
        $render['nb_hidden_days'] = count(array_filter($daily, static fn(array $d): bool => $d['no_change']));

        if ($showNoChange) {
            $rows = $this->computeDeltas(array_map(static function (array $s): array {
                $s['nb_scans_jour'] = 1;
                return $s;
            }, $history));
        } else {
            $rows = $daily;
        }

        $render['history']    = array_reverse($rows);
        $render['chart_data'] = [
            'labels'   => array_map(static fn(array $s): string => $s['scan_date']->format('Y-m-d H:i'), $history),
            'versions' => array_map(static fn(array $s): string => $s['project_version'], $history),
            'critical' => array_map(static fn(array $s): int => $s['nb_findings_critical'], $history),
            'major'    => array_map(static fn(array $s): int => $s['nb_findings_major'], $history),
            'minor'    => array_map(static fn(array $s): int => $s['nb_findings_minor'], $history),
        ];
        $render['nb_scans']          = count($history);
        $render['nb_days']           = count($daily);
        $render['nb_rows_displayed'] = count($rows);

        if (!empty($history)) {
            $render['first_scan_date'] = $history[0]['scan_date'];
            $render['last_scan_date']  = end($history)['scan_date'];
            $render['nb_versions']     = count(array_unique(array_column($history, 'project_version')));
        } else {
            $render['first_scan_date'] = null;
            $render['last_scan_date']  = null;
            $render['nb_versions']     = 0;
        }

        return $this->render('semgrep/historique.html.twig', $render);
    }

    /**
     * [Description for dashboard]
     *
     * Dashboard (graphiques) du dernier scan d'un projet/version — répartition par sévérité
     * (camembert) et top 10 des règles les plus actives (barres horizontales). Réutilise
     * countBySeverite()/groupByRule(), déjà calculés pour la page de détail.
     *
     * @param string $group
     * @param string $artifact
     * @param string $version
     *
     * @return Response
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    #[Route(
        path: '/semgrep/projet/{group}/{artifact}/{version}/dashboard',
        name: 'semgrep_dashboard',
        methods: ['GET'],
        requirements: ['group' => self::REGEX, 'artifact' => self::REGEX, 'version' => self::REGEX]
    )]
    public function dashboard(string $group, string $artifact, string $version): Response
    {
        $this->tracking->track('SEMGREP_DASHBOARD');

        if (!$this->isProjectAccessible($group, $artifact)) {
            $this->logger->warning('[Semgrep] ⚠️ Projet hors périmètre de l\'utilisateur (dashboard).', [
                'group' => $group, 'artifact' => $artifact,
            ]);
            throw $this->createAccessDeniedException(self::HORS_PERIMETRE);
        }

        $scan = $this->scanRepository->findLatestForProject($group, $artifact, $version);
        if ($scan === null) {
            throw $this->createNotFoundException();
        }

        $scanId = (int) $scan->getId();

        $render = $this->genericRender();
        $render['scan'] = $scan;
        $render['project_group']    = $group;
        $render['project_artifact'] = $artifact;
        $render['project_version']  = $version;

        $severiteResult = $this->findingRepository->countBySeverite($scanId);
        if ($severiteResult['code'] !== 200) {
            $this->logger->error('[Semgrep] ❌ Échec de la requête countBySeverite.', [
                'scan_id' => $scanId, 'code' => $severiteResult['code'], 'erreur' => $severiteResult['erreur'],
            ]);
            $this->addFlash('notice', [
                'type'    => 'error',
                'message' => sprintf('❌ La récupération des sévérités a échoué (Erreur %s). %s', $severiteResult['code'], $severiteResult['erreur']),
            ]);
        }
        $severiteParCle = ['critical' => 0, 'major' => 0, 'minor' => 0];
        foreach ($severiteResult['liste'] ?? [] as $s) {
            $cle = match (true) {
                in_array($s['severite'], ['Critical', 'ERROR'], true) => 'critical',
                in_array($s['severite'], ['Major', 'WARNING'], true)  => 'major',
                default => 'minor',
            };
            $severiteParCle[$cle] += (int) $s['cnt'];
        }

        $ruleResult = $this->findingRepository->groupByRule($scanId);
        if ($ruleResult['code'] !== 200) {
            $this->logger->error('[Semgrep] ❌ Échec de la requête groupByRule().', [
                'scan_id' => $scanId, 'code' => $ruleResult['code'], 'erreur' => $ruleResult['erreur'],
            ]);
            $this->addFlash('notice', [
                'type'    => 'error',
                'message' => sprintf('❌ La récupération des règles a échoué (Erreur %s).. %s', $ruleResult['code'], $ruleResult['erreur']),
            ]);
        }
        $topRules = array_slice($ruleResult['liste'] ?? [], 0, 10);
        $topRules = array_filter($topRules, static fn(array $r): bool => $r['occurrences'] > 0);

        $render['chart_data'] = [
            'severity'  => $severiteParCle,
            'topRules'  => [
                'labels' => array_values(array_map(static fn(array $r): string => $r['rule_reference'], $topRules)),
                'counts' => array_values(array_map(static fn(array $r): int => (int) $r['occurrences'], $topRules)),
            ],
        ];

        return $this->render('semgrep/dashboard.html.twig', $render);
    }

    /**
     * [Description for rapportPdf]
     *
     * Rapport PDF — Résumé, Tendance, Faux positifs
     * (règle/fichier/commentaire/marqué par/marqué le) en portrait,
     * Détail par règle en paysage (seulement si non vide).
     *
     * @param string $group
     * @param string $artifact
     * @param string $version
     * @param Request $request
     *
     * @return Response
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    #[Route(
        path: '/semgrep/projet/{group}/{artifact}/{version}/pdf',
        name: 'semgrep_rapport_pdf',
        methods: ['GET'],
        requirements: ['group' => self::REGEX, 'artifact' => self::REGEX, 'version' => self::REGEX]
    )]
    public function rapportPdf(string $group, string $artifact, string $version, Request $request): Response
    {
        $this->tracking->track('SEMGREP_RAPPORT_PDF');

        if (!$this->isProjectAccessible($group, $artifact)) {
            $this->logger->warning('[Semgrep] ⚠️ Projet hors périmètre de l\'utilisateur (rapport PDF).', [
                'group' => $group, 'artifact' => $artifact,
            ]);
            throw $this->createAccessDeniedException(self::HORS_PERIMETRE);
        }

        $scan = $this->scanRepository->findLatestForProject($group, $artifact, $version);
        if ($scan === null) {
            $this->addFlash('notice', [
                'type'    => 'warning',
                'message' => sprintf(
                    '⚠️ Aucun rapport Semgrep trouvé pour %s:%s:%s. Impossible de générer le rapport PDF.',
                    $group,
                    $artifact,
                    $version
                ),
            ]);
            return $this->redirectToRoute('semgrep_detail', ['group' => $group, 'artifact' => $artifact, 'version' => $version]);
        }

        $scanId = (int) $scan->getId();

        $severiteResult     = $this->findingRepository->countBySeverite($scanId);
        $ruleResult         = $this->findingRepository->groupByRule($scanId);
        $fauxPositifsResult = $this->findingRepository->listFalsePositivesForScan($scanId);
        $historyResult      = $this->scanRepository->listHistoryForProject($group, $artifact);

        if ($severiteResult['code'] !== 200 || $ruleResult['code'] !== 200 || $fauxPositifsResult['code'] !== 200 || $historyResult['code'] !== 200) {
            $this->logger->error('[Semgrep] ❌ Échec d\'une requête de préparation du rapport PDF.', [
                'group' => $group, 'artifact' => $artifact, 'version' => $version,
                'severite_code' => $severiteResult['code'], 'severite_erreur' => $severiteResult['erreur'],
                'rule_code' => $ruleResult['code'], 'rule_erreur' => $ruleResult['erreur'],
                'faux_positifs_code' => $fauxPositifsResult['code'], 'faux_positifs_erreur' => $fauxPositifsResult['erreur'],
                'history_code' => $historyResult['code'], 'history_erreur' => $historyResult['erreur'],
            ]);
            $this->addFlash('notice', [
                'type'    => 'error',
                'message' => '❌ Impossible de générer le rapport PDF : erreur technique lors de la lecture des données.',
            ]);
            return $this->redirectToRoute('semgrep_detail', ['group' => $group, 'artifact' => $artifact, 'version' => $version]);
        }

        $severiteCounts = $severiteResult['liste'];

        $documentType = (string) $request->query->get('type', 'Document confidentiel');
        $wmParam = strtolower((string) $request->query->get('watermark', ''));
        $watermarkOverride = match ($wmParam) {
            'on', '1', 'true', 'yes' => true,
            'off', '0', 'false', 'no' => false,
            default => null,
        };

        $pdf = $this->pdfExportService->generateSemgrepPdf(
            [
                'project_group'    => $group,
                'project_artifact' => $artifact,
                'project_version'  => $version,
                'scan'             => $scan,
                'severite_counts'  => $severiteCounts,
                'nb_actifs'        => array_sum(array_column($severiteCounts, 'cnt')),
                'nb_faux_positifs' => $this->findingRepository->countFalsePositives($scanId),
                'by_rule'          => $ruleResult['liste'],
                'faux_positifs'    => $fauxPositifsResult['liste'],
                'motifs'           => SemgrepFinding::REASONS,
                'history'          => $historyResult['liste'],
            ],
            $documentType,
            $watermarkOverride,
        );

        $filename = sprintf('rapport-semgrep-%s-%s.pdf', $artifact, $version);

        return new Response($pdf, 200, [
            'Content-Type'        => 'application/pdf',
            'Content-Disposition' => sprintf('attachment; filename="%s"', $filename),
        ]);
    }

    /**
     * [Description for detail]
     *
     * @param string $group
     * @param string $artifact
     * @param string $version
     *
     * @return Response
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    #[Route(
        path: '/semgrep/projet/{group}/{artifact}/{version}',
        name: 'semgrep_detail',
        methods: ['GET'],
        requirements: ['group' => self::REGEX, 'artifact' => self::REGEX, 'version' => self::REGEX]
    )]
    public function detail(string $group, string $artifact, string $version): Response
    {
        $this->tracking->track('SEMGREP_DETAIL');

        if (!$this->isProjectAccessible($group, $artifact)) {
            $this->logger->warning('[Semgrep] ⚠️ Projet hors périmètre de l\'utilisateur.', [
                'group' => $group, 'artifact' => $artifact,
            ]);
            throw $this->createAccessDeniedException(self::HORS_PERIMETRE);
        }

        $scan = $this->scanRepository->findLatestForProject($group, $artifact, $version);
        if ($scan === null) {
            throw $this->createNotFoundException();
        }

        $scanId = (int) $scan->getId();

        $render = $this->genericRender();
        $render['scan'] = $scan;

        $severiteResult = $this->findingRepository->countBySeverite($scanId);
        if ($severiteResult['code'] !== 200) {
            $this->logger->error('[Semgrep] ❌ Échec de la requête countBySeverite.', [
                'scan_id' => $scanId, 'code' => $severiteResult['code'], 'erreur' => $severiteResult['erreur'],
            ]);
            $this->addFlash('notice', [
                'type'    => 'error',
                'message' => sprintf('❌ La récupération des sévérités a échoué (Erreur %s). %s', $severiteResult['code'], $severiteResult['erreur']),
            ]);
        }
        $severiteCounts = $severiteResult['liste'] ?? [];
        $render['severite_counts'] = $severiteCounts;
        $render['nb_actifs'] = array_sum(array_column($severiteCounts, 'cnt'));

        $ruleResult = $this->findingRepository->groupByRule($scanId);
        if ($ruleResult['code'] !== 200) {
            $this->logger->error('[Semgrep] ❌ Échec de la requête groupByRule.', [
                'scan_id' => $scanId, 'code' => $ruleResult['code'], 'erreur' => $ruleResult['erreur'],
            ]);
            $this->addFlash('notice', [
                'type'    => 'error',
                'message' => sprintf('❌ La récupération des règles a échoué (Erreur %s). %s', $ruleResult['code'], $ruleResult['erreur']),
            ]);
        }
        $render['by_rule'] = $ruleResult['liste'] ?? [];

        $render['nb_faux_positifs'] = $this->findingRepository->countFalsePositives($scanId);

        return $this->render('semgrep/detail.html.twig', $render);
    }

    /**
     * [Description for rule]
     *
     * @param string $group
     * @param string $artifact
     * @param string $version
     * @param string $ruleReference
     *
     * @return Response
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    #[Route(
        path: '/semgrep/projet/{group}/{artifact}/{version}/regle/{ruleReference}',
        name: 'semgrep_regle',
        methods: ['GET'],
        requirements: ['group' => self::REGEX, 'artifact' => self::REGEX, 'version' => self::REGEX, 'ruleReference' => self::REGEX]
    )]
    public function rule(string $group, string $artifact, string $version, string $ruleReference): Response
    {
        $this->tracking->track('SEMGREP_REGLE');

        if (!$this->isProjectAccessible($group, $artifact)) {
            $this->logger->warning('[Semgrep] ⚠️ Projet hors périmètre de l\'utilisateur.', [
                'group' => $group, 'artifact' => $artifact,
            ]);
            throw $this->createAccessDeniedException(self::HORS_PERIMETRE);
        }

        $scan = $this->scanRepository->findLatestForProject($group, $artifact, $version);
        if ($scan === null) {
            throw $this->createNotFoundException();
        }

        $scanId = (int) $scan->getId();

        $findingsResult = $this->findingRepository->listForScanAndRule($scanId, $ruleReference);
        if ($findingsResult['code'] !== 200) {
            $this->logger->error('[Semgrep] ❌ Échec de la requête listForScanAndRule.', [
                'scan_id' => $scanId, 'rule_reference' => $ruleReference,
                'code' => $findingsResult['code'], 'erreur' => $findingsResult['erreur'],
            ]);
            $this->addFlash('notice', [
                'type'    => 'error',
                'message' => sprintf('❌ La récupération des occurrences a échoué (Erreur %s). %s', $findingsResult['code'], $findingsResult['erreur']),
            ]);
            return $this->redirectToRoute('semgrep_detail', ['group' => $group, 'artifact' => $artifact, 'version' => $version]);
        }
        $findings = $findingsResult['liste'];
        if ($findings === []) {
            throw $this->createNotFoundException();
        }

        $ruleResult = $this->findingRepository->groupByRule($scanId);
        if ($ruleResult['code'] !== 200) {
            $this->logger->error('[Semgrep] ❌ Échec de la requête groupByRule.', [
                'scan_id' => $scanId, 'code' => $ruleResult['code'], 'erreur' => $ruleResult['erreur'],
            ]);
            $this->addFlash('notice', [
                'type'    => 'error',
                'message' => sprintf('❌ La récupération des règles a échoué (Erreur %s). %s', $ruleResult['code'], $ruleResult['erreur']),
            ]);
            return $this->redirectToRoute('semgrep_detail', ['group' => $group, 'artifact' => $artifact, 'version' => $version]);
        }

        $rule = null;
        foreach ($ruleResult['liste'] as $r) {
            if ($r['rule_reference'] === $ruleReference) {
                $rule = $r;
                break;
            }
        }
        if ($rule === null) {
            throw $this->createNotFoundException();
        }

        $render = $this->genericRender();
        $render['scan'] = $scan;
        $render['rule'] = $rule;
        $render['findings'] = $findings;
        $render['motifs'] = SemgrepFinding::REASONS;

        return $this->render('semgrep/regle.html.twig', $render);
    }

    /**
     * [Description for toggleFauxPositif]
     *
     * @param Request $request
     * @param string $group
     * @param string $artifact
     * @param string $version
     * @param string $ruleReference
     * @param int $findingId
     *
     * @return Response
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    #[Route(
        path: '/semgrep/projet/{group}/{artifact}/{version}/regle/{ruleReference}/finding/{findingId}/toggle-faux-positif',
        name: 'semgrep_toggle_faux_positif',
        methods: ['POST'],
        requirements: ['group' => self::REGEX, 'artifact' => self::REGEX, 'version' => self::REGEX, 'ruleReference' => self::REGEX, 'findingId' => '\d+']
    )]
    public function toggleFauxPositif(
        Request $request,
        string $group,
        string $artifact,
        string $version,
        string $ruleReference,
        int $findingId,
    ): Response {
        $redirect = $this->redirectToRoute('semgrep_regle', [
            'group' => $group, 'artifact' => $artifact, 'version' => $version, 'ruleReference' => $ruleReference,
        ]);

        if (!$this->isCsrfTokenValid('semgrep_toggle_faux_positif', (string) $request->request->get('_token'))) {
            $this->addFlash('notice', ['type' => 'error', 'message' => '❌ Jeton de sécurité invalide, merci de réessayer.']);
            return $redirect;
        }

        if (!$this->isProjectAccessible($group, $artifact)) {
            $this->logger->warning('[Semgrep] ⚠️ Projet hors périmètre de l\'utilisateur (toggle faux positif).', [
                'group' => $group, 'artifact' => $artifact,
            ]);
            throw $this->createAccessDeniedException(self::HORS_PERIMETRE);
        }

        $scan = $this->scanRepository->findLatestForProject($group, $artifact, $version);
        if ($scan === null) {
            throw $this->createNotFoundException();
        }

        $value = $request->request->getBoolean('value');
        $comment = trim((string) $request->request->get('comment'));
        $reason = (string) $request->request->get('motif');

        /**
         * Au marquage (value=true), commentaire ET motif sont obligatoires — appliqué aussi
         * côté serveur, la modale JS n'étant qu'un confort, pas la vraie protection
         * (défense en profondeur, même logique que partout ailleurs dans ce projet).
         */
        if ($value && ($comment === '' || !isset(SemgrepFinding::REASONS[$reason]))) {
            $this->addFlash('notice', ['type' => 'error', 'message' => '❌ Un commentaire et un motif sont obligatoires pour marquer une occurrence comme faux positif.']);
            return $redirect;
        }

        $result = $this->findingRepository->setFalsePositive(
            $findingId,
            (int) $scan->getId(),
            $value,
            $comment !== '' ? $comment : null,
            (string) $this->getUser()?->getUserIdentifier(),
            $value ? $reason : null,
        );

        if ($result['code'] !== 200) {
            $this->logger->error('[Semgrep] ❌ Échec de la requête setFalsePositive.', [
                'finding_id' => $findingId, 'code' => $result['code'], 'erreur' => $result['erreur'],
            ]);
            $this->addFlash('notice', [
                'type'    => 'error',
                'message' => sprintf('❌ Erreur technique, merci de réessayer (Erreur %s).', $result['code']),
            ]);
            return $redirect;
        }

        if (!$result['updated']) {
            $this->addFlash('notice', ['type' => 'error', 'message' => '❌ Résultat introuvable pour ce scan.']);
        }

        return $redirect;
    }

    /**
     * [Description for toggleFauxPositifBulk]
     *
     * Même marquage que toggleFauxPositif(), appliqué d'un coup à toutes les occurrences
     * sélectionnées (« Tout cocher »/« Tout décocher » de la page règle) — un seul
     * commentaire/motif partagé pour tout le lot.
     *
     * @param Request $request
     * @param string $group
     * @param string $artifact
     * @param string $version
     * @param string $ruleReference
     *
     * @return Response
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    #[Route(
        path: '/semgrep/projet/{group}/{artifact}/{version}/regle/{ruleReference}/toggle-faux-positif-bulk',
        name: 'semgrep_toggle_faux_positif_bulk',
        methods: ['POST'],
        requirements: ['group' => self::REGEX, 'artifact' => self::REGEX, 'version' => self::REGEX, 'ruleReference' => self::REGEX]
    )]
    public function toggleFauxPositifBulk(
        Request $request,
        string $group,
        string $artifact,
        string $version,
        string $ruleReference,
    ): Response {
        $redirect = $this->redirectToRoute('semgrep_regle', [
            'group' => $group, 'artifact' => $artifact, 'version' => $version, 'ruleReference' => $ruleReference,
        ]);

        if (!$this->isCsrfTokenValid('semgrep_toggle_faux_positif_bulk', (string) $request->request->get('_token'))) {
            $this->addFlash('notice', ['type' => 'error', 'message' => '❌ Jeton de sécurité invalide, merci de réessayer.']);
            return $redirect;
        }

        if (!$this->isProjectAccessible($group, $artifact)) {
            $this->logger->warning('[Semgrep] ⚠️ Projet hors périmètre de l\'utilisateur (toggle faux positif bulk).', [
                'group' => $group, 'artifact' => $artifact,
            ]);
            throw $this->createAccessDeniedException(self::HORS_PERIMETRE);
        }

        $scan = $this->scanRepository->findLatestForProject($group, $artifact, $version);
        if ($scan === null) {
            throw $this->createNotFoundException();
        }

        $value = $request->request->getBoolean('value');
        $comment = trim((string) $request->request->get('comment'));
        $reason = (string) $request->request->get('motif');
        $findingIds = array_values(array_filter(array_map(
            static fn(mixed $id): int => (int) $id,
            $request->request->all('findingIds')
        ), static fn(int $id): bool => $id > 0));

        if ($findingIds === []) {
            $this->addFlash('notice', ['type' => 'warning', 'message' => '⚠️ Aucune occurrence sélectionnée.']);
            return $redirect;
        }

        if ($value && ($comment === '' || !isset(SemgrepFinding::REASONS[$reason]))) {
            $this->addFlash('notice', ['type' => 'error', 'message' => '❌ Un commentaire et un motif sont obligatoires pour marquer des occurrences comme faux positif.']);
            return $redirect;
        }

        $result = $this->findingRepository->setFalsePositiveBulk(
            $findingIds,
            (int) $scan->getId(),
            $value,
            $comment !== '' ? $comment : null,
            (string) $this->getUser()?->getUserIdentifier(),
            $value ? $reason : null,
        );

        if ($result['code'] !== 200) {
            $this->logger->error('[Semgrep] ❌ Échec de la requête setFalsePositiveBulk.', [
                'finding_ids' => $findingIds, 'code' => $result['code'], 'erreur' => $result['erreur'],
            ]);
            $this->addFlash('notice', [
                'type'    => 'error',
                'message' => sprintf('❌ Erreur technique, merci de réessayer (Erreur %s).', $result['code']),
            ]);
            return $redirect;
        }

        $this->addFlash('notice', [
            'type'    => 'success',
            'message' => sprintf('✅ %d occurrence(s) mise(s) à jour.', $result['nb_updated']),
        ]);

        return $redirect;
    }

    /**
     * [Description for computeDeltas]
     *
     * Deltas vs ligne précédente (critical/major/minor + no_change sur le total) —
     * même logique que DependencyCheckPageController::computeDeltas(), adaptée aux 3 paliers
     * de sévérité Semgrep. Première ligne : tous les deltas null (« 1er rapport »),
     * jamais masquée.
     *
     * @param array<int, array<string, mixed>> $rows
     *
     * @return array<int, array<string, mixed>>
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    private function computeDeltas(array $rows): array
    {
        $previous = null;
        foreach ($rows as &$r) {
            if ($previous === null) {
                $r['delta_critical'] = null;
                $r['delta_major']    = null;
                $r['delta_minor']    = null;
                $r['no_change']      = false;
            } else {
                $r['delta_critical'] = $r['nb_findings_critical'] - $previous['nb_findings_critical'];
                $r['delta_major']    = $r['nb_findings_major']    - $previous['nb_findings_major'];
                $r['delta_minor']    = $r['nb_findings_minor']    - $previous['nb_findings_minor'];
                $r['no_change'] = $r['delta_critical'] === 0
                    && $r['delta_major'] === 0
                    && $r['delta_minor'] === 0
                    && $r['nb_findings_total'] === $previous['nb_findings_total'];
            }
            $previous = $r;
        }
        unset($r);

        return $rows;
    }
}
