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

namespace App\Controller\Owasp;

use App\Controller\Traits\{AppUserAware, ProjetPerimetreGuard};
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\HttpFoundation\{Request, Response, ResponseHeaderBag};
use Psr\Log\LoggerInterface;
use Doctrine\ORM\EntityManagerInterface;

use App\Entity\{OwaspTop10, Owasp, OwaspDetails, HotspotOwasp, HotspotDetails, Historique};
use App\Repository\DcScanRepository;
use App\Repository\ZapScanRepository;
use App\Service\{PdfExportService};
use App\Service\Owasp\OwaspRuleClassifierService;
use App\Service\UserAgent\UserAgentTrackingFacade;

/**
 * Page OWASP Top 10 (vulnérabilités + hotspots) par projet, et son rapport PDF.
 */
class OwaspController extends AbstractController
{
    use AppUserAware;
    use ProjetPerimetreGuard;

    private static string $page = "owasp/index.html.twig";
    private static string $erreur404 = "⚠️ Les informations concernant les référentiels OWASP n'ont pas été trouvés.";
    private static string $erreur400 = '❌ La requête est incorrecte (Erreur 400).';
    private static string $infoAucunProjet = 'ℹ️ Sélectionnez un projet depuis la page Projet pour accéder à cette vue.';
    private static string $noData = 'Pas de données';

    private string $logoEntreprise;
    private string $marqueEntrepriseShort;
    private string $marqueEntrepriseLong;
    private string $environnement;
    private string $version;
    private string $dateCopyright;

    public function __construct(
        ParameterBagInterface $params,
        private EntityManagerInterface $em,
        private LoggerInterface $logger,
        private PdfExportService $pdfExportService,
        private DcScanRepository $dcScanRepository,
        private ZapScanRepository $zapScanRepository,
        private OwaspRuleClassifierService $ruleClassifier,
        private UserAgentTrackingFacade $tracking
    ) {
        $this->logoEntreprise = $params->get('logo.entreprise');
        $this->marqueEntrepriseShort = $params->get('marque.entreprise.short');
        $this->marqueEntrepriseLong = $params->get('marque.entreprise.long');
        $this->environnement = $params->get('environnement');
        $this->version = $params->get('version');
        $this->dateCopyright = \date('Y');
    }

    /**
     * Variables de rendu communes (gabarit, logo, version).
     *
     * @return array<int|string, mixed>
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
            'date_copyright' => $this->dateCopyright
        ];
    }

    /**
     * Ajoute un message flash de type 'notice' puis rend la page OWASP.
     *
     * @param string $type
     * @param string $message
     * @param string|null $trace
     * @param array<int|string, mixed> $render
     *
     * @return Response
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    private function addFlashAndRender(string $type, string $message, string|null $trace, array $render): Response
    {
        $this->logger->info("[OWASP] ℹ️ Ajout d’un message flash de type '{$type}'");
        $this->logger->debug("Contenu du message flash", [
            'message' => $message,
            'trace' => $trace ?? 'Pas de traces',
            'render_keys' => array_keys($render),
        ]);

        $this->addFlash('notice', [
            'type' => $type,
            'message' => $message,
            'trace' => $trace ?? null,
        ]);

        return $this->render(self::$page, $render);
    }

    /**
     * Décode un token ROT13+base64 contenant deux parties séparées par |.
     * Retourne la seconde partie si le format est correct, sinon null.
     *
     * @param string $token
     *
     * @return string|null
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    private function decodeToken(string $token): ?string
    {
        $this->logger->debug("[OWASP] 🛠️ Tentative de décodage du token", ['token_brut' => $token]);

        $string = str_rot13($token);
        // strict : false si invalide plutôt qu'un résultat tronqué
        $decoded = base64_decode($string, true);
        if ($decoded === false) {
            $this->logger->warning("[OWASP] ⚠️ Échec du décodage base64 du token", ['token_rot13' => $string]);
            return null;
        }

        $parts = preg_split("/[|]+/", $decoded);

        if ($parts === false || count($parts) !== 2) {
            $this->logger->warning("[OWASP] ⚠️ Format de token invalide après décodage", ['decoded' => $decoded]);
            return null;
        }

        // Casse préservée (pas de strtolower) : une comparaison stricte avec
        // `liste_projet`/`historique` (ProjetPerimetreGuard/selectOwaspVersion)
        // rejetterait sinon toute clé Maven à casse mixte.
        $result = $parts[1];
        $this->logger->info("[OWASP] ℹ️ Token décodé avec succès", ['valeur_extraite' => $result]);

        return $result;
    }

    /**
     * Page web OWASP.
     *
     * @param Request $request
     *
     * @return Response
     *
     * @author    Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    #[Route('/owasp', name: 'owasp')]
    public function index(Request $request): Response
    {
        $this->tracking->track('OWASP');

        $render = $this->genericRender();

        // Valeurs par défaut pour toutes les clés lues par le template sans garde
        // `is defined` : un retour anticipé (token, périmètre, échec de lecture
        // d'un référentiel) sinon un render incomplet qui ferait planter Twig.
        $render['sonar_version'] = (int) $this->getParameter('sonar.version');
        $render['application'] = null;
        $render['application_group'] = null;
        $render['application_version'] = null;
        $render['has_dc_scan'] = false;
        $render['has_zap_scan'] = false;
        $render['zap_link_token'] = null;
        $render['owasp_rule_count_2017'] = 0;
        $render['owasp_rule_count_2021'] = 0;

        $token = $request->query->get('token');
        if (empty($token)) {
            // Token absent = navigation sans contexte, pas une anomalie (contrairement
            // à un token présent mais indécodable ci-dessous, qui reste une erreur 400).
            $this->logger->info('[OWASP] ℹ️ Token absent, aucun projet sélectionné.');
            return $this->addFlashAndRender('info', self::$infoAucunProjet, 'token', $render);
        }

        $maven_key = $this->decodeToken($token);
        if (null === $maven_key) {
            $this->logger->error('[OWASP] ❌ Échec du décodage du token.');
            return $this->addFlashAndRender('error', self::$erreur400, 'Problème de décodage du token.', $render);
        }

        $perimetre = $this->verifierPerimetreProjet($maven_key, '[OWASP]');
        if ($perimetre['code'] !== 200) {
            $message = $perimetre['message']
                ?? "Une erreur est survenue lors de la vérification du périmètre (Erreur {$perimetre['code']}).";
            return $this->addFlashAndRender('warning', $message, null, $render);
        }

        $owaspTop10Repos = $this->em->getRepository(OwaspTop10::class);
        $owaspRepos = $this->em->getRepository(Owasp::class);

        $map = ['referential_version' => 2017];
        $owasp_2017 = $owaspTop10Repos->selectOwaspTop10Referential($map);

        if ($owasp_2017['code'] != 200) {
            $this->logger->error('[Owasp] ❌ Échec selectOwaspTop10Referential 2017.', [
                'code' => $owasp_2017['code'],
                'erreur' => $owasp_2017['erreur'] ?? self::$noData
            ]);
            $this->addFlash('notice', [
                'type' => 'error',
                'message' => '❌' . ($owasp_2017['erreur'] ?? self::$noData)
            ]);
            return $this->render(self::$page, $render);
        }

        $map = ['referential_version' => 2021];
        $owasp_2021 = $owaspTop10Repos->selectOwaspTop10Referential($map);

        if ($owasp_2021['code'] != 200) {
            $this->logger->error('[Owasp] ❌ Échec selectOwaspTop10Referential 2021.', [
                'code' => $owasp_2021['code'],
                'erreur' => $owasp_2021['erreur'] ?? self::$noData
            ]);
            $this->addFlash('notice', [
                'type' => 'error',
                'message' => '❌' . ($owasp_2021['erreur'] ?? self::$noData)
            ]);
            return $this->render(self::$page, $render);
        }

        $map = ['referential_version' => 2025];
        $owasp_2025 = $owaspTop10Repos->selectOwaspTop10Referential($map);

        if ($owasp_2025['code'] != 200) {
            $this->logger->error('[Owasp] ❌ Échec selectOwaspTop10Referential 2025.', [
                'code' => $owasp_2025['code'],
                'erreur' => $owasp_2025['erreur'] ?? self::$noData
            ]);
            $this->addFlash('notice', [
                'type' => 'error',
                'message' => '❌' . ($owasp_2025['erreur'] ?? self::$noData)
            ]);
            return $this->render(self::$page, $render);
        }

        if (count($owasp_2017['liste']) === 0 && count($owasp_2021['liste']) === 0 && count($owasp_2025['liste']) === 0) {
            $this->logger->warning('[Owasp] ⚠️ Référentiels OWASP 2017, 2021 et 2025 vides.');
            $this->addFlash('notice', [
                'type' => 'warning',
                'message' => self::$erreur404
            ]);
        }

        $breadCrumb = $owaspRepos->selectOwaspVersion($maven_key);
        if (($breadCrumb['code'] ?? 500) !== 200) {
            $this->logger->error('[OWASP] ❌ Échec de la requête selectOwaspVersion.', [
                'code'   => $breadCrumb['code'] ?? 500,
                'erreur' => $breadCrumb['erreur'] ?? '',
            ]);
            $this->addFlash('notice', [
                'type'    => 'error',
                'message' => sprintf(
                    'La récupération de la version du projet a échoué (Erreur %s). %s',
                    $breadCrumb['code'] ?? 500,
                    $breadCrumb['erreur'] ?? ''
                ),
            ]);
        }

        // Garde-fou null : breadCrumb['application'] peut être null si
        // selectOwaspVersion a échoué ou n'a trouvé aucune ligne.
        $mavenKeyComplete = $breadCrumb['application'] ?? null;
        $parts = is_string($mavenKeyComplete) ? explode(':', $mavenKeyComplete) : [];

        $render['serveur'] = $this->getParameter('sonar.url');
        $render['owasp_2017'] = $owasp_2017;
        $render['owasp_2021'] = $owasp_2021;
        $render['owasp_2025'] = $owasp_2025;
        // Nombre de règles (core + FindSecBugs) par référentiel, pour le callout
        // d'information de la page (donnée statique, indépendante du projet).
        $render['owasp_rule_count_2017'] = $this->ruleClassifier->ruleCount(2017);
        $render['owasp_rule_count_2021'] = $this->ruleClassifier->ruleCount(2021);
        $render['application_group']   = $parts[0] ?? null;
        $render['application']         = $parts[1] ?? null;
        $render['application_version'] = $breadCrumb['version'] ?? null;

        // Le bouton DC est découplé du breadcrumb OWASP Sonar (qui peut être vide
        // pour un projet scanné DC mais sans analyse OWASP récente) : on expose
        // dc_link_* depuis le dernier scan DC existant, peu importe l'état de `owasp`.
        $render['has_dc_scan']      = false;
        $render['dc_link_group']    = null;
        $render['dc_link_artifact'] = null;
        $render['dc_link_version']  = null;
        $latestDcScan = $this->dcScanRepository->findLatestByMavenKey($maven_key);
        if ($latestDcScan !== null) {
            $render['has_dc_scan']      = true;
            $render['dc_link_group']    = $latestDcScan->getProjectGroup();
            $render['dc_link_artifact'] = $latestDcScan->getProjectArtifact();
            $render['dc_link_version']  = $latestDcScan->getProjectVersion();
        }

        // Un maven_key peut recouvrir plusieurs cibles DAST (lanes) ; on vérifie
        // juste qu'au moins une existe, /zap se charge de les restituer toutes.
        if ($this->zapScanRepository->listDistinctTargetUrlsByMavenKey($maven_key) !== []) {
            $render['has_zap_scan']   = true;
            $render['zap_link_token'] = $token;
        }

        return $this->render(self::$page, $render);
    }

    /**
     * Page de détail d'une catégorie OWASP Top 10.
     *
     * @param int $id
     *
     * @return Response
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    #[Route('/owasp/detail/{id}', name: 'owasp_detail', condition: "params['id'] < 31", methods: ['GET', 'HEAD'])]
    public function details(int $id): Response
    {
        $this->tracking->track('OWASP_DETAILS');

        $render = $this->genericRender();

        $owaspTop10Repos = $this->em->getRepository(OwaspTop10::class);

        $map = ['menace' => $id];
        $liste = $owaspTop10Repos->selectOwaspTop10Details($map);
        if ($liste['code'] != 200) {
            $this->logger->error('[Owasp] ❌ Échec selectOwaspTop10Details.', [
                'code' => $liste['code'],
                'erreur' => $liste['erreur'] ?? self::$noData,
                'menace' => $id
            ]);
            $this->addFlash('notice', [
                'type' => 'error',
                'message' => '❌' . ($liste['erreur'] ?? self::$noData)
            ]);
            return $this->render(self::$page, $render);
        }
        $render['menace'] = $id;
        $render['owasp'] = $liste['details'][0];
        return $this->render('owasp/detail.html.twig', $render);
    }

    /**
     * Libellés des catégories OWASP par référentiel. Clés en int (pas string) :
     * PHP convertit déjà les clés string numériques en int, et un @return
     * déclaré en string tromperait l'analyse statique sur l'accès réel.
     *
     * @return array<int, array<int, string>>
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    private static function owaspLabels(): array
    {
        return [
            2017 => [
                1 => "Attaques d'injection",
                2 => "Authentification défaillante",
                3 => "Fuites de données sensibles",
                4 => "Entités externes XML (XXE)",
                5 => "Contrôle d'accès défaillant",
                6 => "Configurations défaillantes",
                7 => "Attaques cross-site scripting (XSS)",
                8 => "Désérialisation sans validation",
                9 => "Composants tiers vulnérables",
                10 => "Journalisation et surveillance insuffisantes",
            ],
            2021 => [
                1 => "Contrôle d'accès défaillant",
                2 => "Défauts cryptographiques",
                3 => "Injections",
                4 => "Conception non sécurisée",
                5 => "Mauvaise configuration de sécurité",
                6 => "Composants vulnérables et obsolètes",
                7 => "Identification et authentification défaillantes",
                8 => "Manque d'intégrité des données et du logiciel",
                9 => "Carences des systèmes de contrôle et de journalisation",
                10 => "Falsification de requête côté serveur (SSRF)",
            ],
            2025 => [
                1 => "Contrôle d’accès défaillant",
                2 => "Mauvaise configuration de sécurité",
                3 => "Défaillances de la chaîne d’approvisionnement des logiciels",
                4 => "Défaillances cryptographiques",
                5 => "Injection",
                6 => "Conception non sécurisée",
                7 => "Défauts d’authentification",
                8 => "Défauts d’intégrité des logiciels ou des données",
                9 => "Défaillances en matière de journalisation et d’alerte",
                10 => "Mauvaise gestion des conditions exceptionnelles",
            ],
        ];
    }

    /**
     * Export PDF du rapport OWASP : information projet, synthèse vulnérabilités
     * + hotspots, liste détaillée des menaces, graphique de répartition par
     * catégorie A1..A10. Agrège côté serveur via les repos Owasp / HotspotOwasp
     * / HotspotDetails (mêmes que les endpoints API utilisés par la page web)
     * puis délègue le rendu PDF à PdfExportService::generateOwaspPdf.
     *
     * @param Request $request
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    #[Route('/owasp/rapport/pdf', name: 'owasp_rapport_pdf', methods: ['GET'])]
    public function rapportPdf(Request $request): Response
    {
        $mavenKey = (string) $request->query->get('maven_key', '');
        /** Cast int : la colonne `referential_owasp` est INTEGER côté DB.
         *  Postgres accepte le cast string→int silencieusement mais on est
         *  explicite pour éviter toute ambiguïté sur la comparaison du WHERE. */
        $referentialOwasp = (int) ($request->query->get('referential_owasp', 2021));
        if (!in_array($referentialOwasp, [2017, 2021], true)) {
            $referentialOwasp = 2021;
        }
        $download = (bool) $request->query->get('download', false);

        if ($mavenKey === '') {
            throw $this->createNotFoundException('Clé Maven manquante.');
        }

        $perimetre = $this->verifierPerimetreProjet($mavenKey, '[OWASP]');
        if ($perimetre['code'] !== 200) {
            throw $this->createNotFoundException($perimetre['message'] ?? self::$erreur404);
        }

        $owaspRepo = $this->em->getRepository(Owasp::class);
        $owaspDetailsRepo = $this->em->getRepository(OwaspDetails::class);
        $hotspotOwaspRepo = $this->em->getRepository(HotspotOwasp::class);
        $hotspotDetailsRepo = $this->em->getRepository(HotspotDetails::class);

        // Vulnérabilités OWASP par catégorie + sévérité (mêmes données que peintureOwaspListe).
        $owaspResult = $owaspRepo->selectOwaspOrderByDateEnregistrement([
            'maven_key' => $mavenKey,
            'referential_owasp' => $referentialOwasp,
        ]);

        $vuln = ['total' => 0, 'blocker' => 0, 'critical' => 0, 'major' => 0, 'minor' => 0];
        $version = null;
        $dateVersion = null;
        // Répartition par module des vulnérabilités OWASP (colonnes owasp.module_*),
        // même source que la page web — pas une répartition par hotspots.
        $moduleCounts = ['frontend' => 0, 'backend' => 0, 'autre' => 0];
        $categoriesFaille = array_fill(1, 10, 0);
        /** Severity breakdown par catégorie pour calculer le rating A-E à la
         *  manière de la page (cf. JS remplissageOwaspInfo) :
         *   blocker > 1 → E ; critical > 1 → D ; major > 1 → C ;
         *   minor > 1 → B ; sinon (tout 0) → A. */
        $sevBreakdown = array_fill(1, 10, ['blocker' => 0, 'critical' => 0, 'major' => 0, 'minor' => 0]);

        if ($owaspResult['code'] === 200 && !empty($owaspResult['liste'])) {
            $ligne = $owaspResult['liste'][0];
            $version = $ligne['version'] ?? null;
            $dateVersion = $ligne['date_version'] ?? null;
            $moduleCounts['frontend'] = (int) ($ligne['module_frontend'] ?? 0);
            $moduleCounts['backend']  = (int) ($ligne['module_backend']  ?? 0);
            $moduleCounts['autre']    = (int) ($ligne['module_autre']    ?? 0);
            // `categories` (JSON, sparse) : cf. owasp.md.
            $categories = json_decode((string) ($ligne['categories'] ?? '{}'), true) ?? [];
            for ($i = 1; $i <= 10; $i++) {
                $cat = $categories["a{$i}"] ?? null;
                $categoriesFaille[$i] = (int) ($cat['total'] ?? 0);
                $sevBreakdown[$i] = [
                    'blocker'  => (int) ($cat['blocker'] ?? 0),
                    'critical' => (int) ($cat['critical'] ?? 0),
                    'major'    => (int) ($cat['major'] ?? 0),
                    'minor'    => (int) ($cat['minor'] ?? 0),
                ];
                $vuln['total']    += $categoriesFaille[$i];
                $vuln['blocker']  += $sevBreakdown[$i]['blocker'];
                $vuln['critical'] += $sevBreakdown[$i]['critical'];
                $vuln['major']    += $sevBreakdown[$i]['major'];
                $vuln['minor']    += $sevBreakdown[$i]['minor'];
            }
        }

        // Fallback : si Owasp n'a pas de ligne pour (maven_key, referential_owasp)
        // (ex. projet qui n'a que des données 2017, PDF demandé en 2021), on
        // récupère version + date_version depuis la dernière entrée Historique.
        if ($version === null || $dateVersion === null) {
            $historiqueRepo = $this->em->getRepository(Historique::class);
            $last = $historiqueRepo->selectHistoriqueProjetLast(['maven_key' => $mavenKey]);
            if (($last['code'] ?? null) === 200 && !empty($last['infos'])) {
                $version ??= $last['infos'][0]['version'] ?? null;
                $dateVersion ??= $last['infos'][0]['date_version'] ?? null;
            }
        }

        $reviewed = $hotspotOwaspRepo->countHotspotOwaspStatus(['maven_key' => $mavenKey, 'status' => 'REVIEWED']);
        $toReview = $hotspotOwaspRepo->countHotspotOwaspStatus(['maven_key' => $mavenKey, 'status' => 'TO_REVIEW']);
        $probability = $hotspotOwaspRepo->countHotspotOwaspProbability(['maven_key' => $mavenKey]);
        $menaces = $hotspotOwaspRepo->countHotspotOwaspMenaces(['maven_key' => $mavenKey]);

        $hotspots = [
            'reviewed'  => (int) ($reviewed['request'][0]['nombre'] ?? 0),
            'to_review' => (int) ($toReview['request'][0]['nombre'] ?? 0),
            'high'      => 0,
            'medium'    => 0,
            'low'       => 0,
            'note'      => '--',
            'taux'      => 0.0,
        ];
        $hotspots['total'] = $hotspots['reviewed'] + $hotspots['to_review'];

        if (($probability['code'] ?? null) === 200) {
            foreach ($probability['nombre'] ?? [] as $row) {
                $level = strtolower((string) ($row['probability'] ?? ''));
                if (isset($hotspots[$level])) {
                    $hotspots[$level] = (int) ($row['total'] ?? 0);
                }
            }
        }

        // Note A-E selon le taux de review (reproduit la logique JS
        // remplissageHotspotInfo + calculNoteHotspot) ; taux = 1 - (toReview / total).
        if ($hotspots['total'] > 0) {
            $hotspots['taux'] = 1 - ($hotspots['to_review'] / $hotspots['total']);
            $hotspots['note'] = $hotspots['taux'] > 0
                ? self::computeHotspotNoteFromTaux($hotspots['taux'])
                : '--';
        }

        $categoriesHotspot = array_fill(1, 10, 0);
        if (($menaces['code'] ?? null) === 200) {
            foreach ($menaces['menaces'] ?? [] as $row) {
                $idx = (int) substr((string) ($row['menace'] ?? 'A0'), 1);
                if ($idx >= 1 && $idx <= 10) {
                    $categoriesHotspot[$idx] = (int) ($row['total'] ?? 0);
                }
            }
        }

        $detailsResult = $hotspotDetailsRepo->selectHotspotDetailsByStatus(['maven_key' => $mavenKey]);
        $repartition = $moduleCounts;
        $hotspotMenacesListe = [];
        if (($detailsResult['code'] ?? null) === 200) {
            foreach ($detailsResult['menaces'] ?? [] as $row) {
                $hotspotMenacesListe[] = [
                    'rule'      => $row['rule_key'] ?? $row['rule_name'] ?? '—',
                    'severity'  => $row['severity'] ?? '',
                    'component' => $row['file_path'] ?? $row['file_name'] ?? '—',
                    'ligne'     => $row['line'] ?? '—',
                    'message'   => $row['message'] ?? '—',
                    'status'    => $row['status'] ?? '—',
                ];
            }
        }

        // Détail des 10 vulnérabilités OWASP les plus critiques (triées par
        // sévérité) + total réel — distinct des Security Hotspots ci-dessus.
        $owaspDetailsMap = ['maven_key' => $mavenKey, 'referential_owasp' => $referentialOwasp];
        $owaspDetailsResult = $owaspDetailsRepo->selectOwaspDetailsTop10BySeverity($owaspDetailsMap);
        $owaspDetailsListe = [];
        if (($owaspDetailsResult['code'] ?? null) === 200) {
            foreach ($owaspDetailsResult['details'] ?? [] as $row) {
                $owaspDetailsListe[] = [
                    'rule'       => $row['rule_key'] ?? '—',
                    'severity'   => $row['severity'] ?? '',
                    'categories' => $row['categories'] ?? '—',
                    'component'  => $row['file_path'] ?? '—',
                    'ligne'      => $row['line'] ?? '—',
                    'message'    => $row['message'] ?? '—',
                ];
            }
        }
        $owaspDetailsTotalResult = $owaspDetailsRepo->countOwaspDetails($owaspDetailsMap);
        $owaspDetailsTotal = ($owaspDetailsTotalResult['code'] ?? null) === 200 ? $owaspDetailsTotalResult['total'] : 0;

        // Reproduit la logique JS de la page pour cohérence d'affichage.
        $labels = self::owaspLabels()[$referentialOwasp] ?? self::owaspLabels()[2021];
        $totalHotspots = array_sum($categoriesHotspot);
        $categories = [];
        for ($i = 1; $i <= 10; $i++) {
            $categories[] = [
                'id'             => $i,
                'label'          => $labels[$i] ?? "A{$i}",
                'faille'         => $categoriesFaille[$i],
                'faille_rating'  => self::computeFailleRating($sevBreakdown[$i]),
                'hotspot'        => $categoriesHotspot[$i],
                'hotspot_rating' => self::computeHotspotRating($categoriesHotspot[$i], $totalHotspots),
                'hotspot_taux'   => $totalHotspots > 0 ? (1 - ($categoriesHotspot[$i] / $totalHotspots)) : 1,
            ];
        }

        $rapport = [
            'maven_key'         => $mavenKey,
            'project_name'      => self::extractProjectName($mavenKey),
            'version'           => $version,
            'date_version'      => $dateVersion,
            'referential_owasp' => $referentialOwasp,
            'vulnerabilities'   => $vuln,
            'hotspots'          => $hotspots,
            'repartition'       => $repartition,
            'categories'        => $categories,
            'hotspot_menaces'   => $hotspotMenacesListe,
            'owasp_details'       => $owaspDetailsListe,
            'owasp_details_total' => $owaspDetailsTotal,
        ];

        $pdfContent = $this->pdfExportService->generateOwaspPdf($rapport, 'Document Interne');

        $disposition = $download ? ResponseHeaderBag::DISPOSITION_ATTACHMENT : ResponseHeaderBag::DISPOSITION_INLINE;
        $filename = sprintf(
            'rapport_owasp_%s_%s.pdf',
            preg_replace('/[^a-z0-9_-]/iu', '_', $mavenKey),
            date('Y-m-d_H-i')
        );

        return new Response($pdfContent, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => $disposition . '; filename=' . $filename,
        ]);
    }

    /**
     * Dernier segment de la maven_key (ex: "fr.acme:app" → "app").
     *
     * @param string $mavenKey
     *
     * @return string
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    private static function extractProjectName(string $mavenKey): string
    {
        $parts = explode(':', $mavenKey);
        return end($parts) ?: $mavenKey;
    }

    /**
     * Rating A-E d'une catégorie OWASP basé sur la severity breakdown.
     * Reproduit la logique du JS remplissageOwaspInfo (seuil > 1 par sévérité).
     *
     * @param array{blocker: int, critical: int, major: int, minor: int} $sev
     *
     * @return string
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    private static function computeFailleRating(array $sev): string
    {
        if ($sev['blocker'] > 1) {
            return 'E';
        }
        if ($sev['critical'] > 1) {
            return 'D';
        }
        if ($sev['major'] > 1) {
            return 'C';
        }
        if ($sev['minor'] > 1) {
            return 'B';
        }
        return 'A';
    }

    /**
     * Rating A-E hotspot d'une catégorie : taux = 1 - (count_categorie / total).
     * Plus le taux est proche de 1, mieux c'est (cf. JS calculNoteHotspot).
     *
     * @param int $count
     * @param int $total
     *
     * @return string
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    private static function computeHotspotRating(int $count, int $total): string
    {
        if ($total === 0) {
            return 'A';
        }
        $taux = 1 - ($count / $total);
        return self::computeHotspotNoteFromTaux($taux);
    }

    /**
     * Conversion taux → lettre A-E (mêmes seuils que JS calculNoteHotspot).
     *
     * @param float $taux
     *
     * @return string
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    private static function computeHotspotNoteFromTaux(float $taux): string
    {
        if ($taux > 0.79) {
            return 'A';
        }
        if ($taux > 0.71) {
            return 'B';
        }
        if ($taux > 0.51) {
            return 'C';
        }
        if ($taux > 0.31) {
            return 'D';
        }
        return 'E';
    }
}
