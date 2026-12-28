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
use Symfony\Component\HttpFoundation\{JsonResponse, Response, Request};
use \Symfony\Component\Routing\Attribute\Route;
use Psr\Log\LoggerInterface;
use Doctrine\ORM\EntityManagerInterface;
use App\Entity\{Owasp, OwaspDetails, HotspotOwasp, HotspotDetails};

/**
 * Endpoints AJAX de peinture de la page OWASP (vulnérabilités + hotspots).
 */
class ApiOwaspPeintureController extends AbstractController
{
    use AppUserAware;
    use ProjetPerimetreGuard;

    private static string $erreur400 = "La requête est incorrecte (Erreur 400).";
    private static string $noData = 'Pas de données';
    private static string $logE400 = "[Owasp-Peinture] ❌ Requête invalide : clé 'maven_key' manquante ou JSON mal formé.";

    public function __construct(
        private EntityManagerInterface $em,
        private LoggerInterface $logger,
    ) {}

    /**
     * Vérifie que la clé Maven reçue (envoyée par le client depuis
     * `sessionStorage.ma_moulinette_projet`, pas depuis un token décodé
     * côté serveur comme sur Suivi/COSUI/OWASP-page) appartient bien au
     * groupe fonctionnel de l'utilisateur authentifié.
     *
     * @param string $maven_key
     *
     * @return JsonResponse|null null si autorisé, sinon la réponse JSON à renvoyer telle quelle.
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    private function checkPerimetre(string $maven_key): ?JsonResponse
    {
        $perimetre = $this->verifierPerimetreProjet($maven_key, '[Owasp-Peinture]');
        if ($perimetre['code'] === 200) {
            return null;
        }

        $type = in_array($perimetre['code'], [404, 406], true) ? 'warning' : 'error';
        return new JsonResponse([
            'code' => $perimetre['code'],
            'type' => $type,
            'message' => $perimetre['message']
                ?? "Une erreur est survenue lors de la vérification du périmètre (Erreur {$perimetre['code']}).",
        ], Response::HTTP_OK);
    }

    /**
     * Somme un champ (total/blocker/critical/major/minor) à travers toutes les
     * catégories A1..A10 présentes dans `categories` (JSON, sparse — une
     * catégorie absente compte pour 0 ; cf. owasp.md).
     *
     * @param array<string, array{total: int, blocker: int, critical: int, major: int, minor: int, info: int, source: string}> $categories
     * @param string $field 'total', 'blocker', 'critical', 'major' ou 'minor'
     *
     * @return int
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    private static function somme(array $categories, string $field): int
    {
        $total = 0;
        foreach ($categories as $data) {
            $total += $data[$field] ?? 0;
        }
        return $total;
    }

    /**
     * Dérive une source globale (core/findsecbugs/mixed) à partir des sources
     * par catégorie — pour l'affichage actuel (payload à plat), en attendant
     * que le front expose la source par catégorie individuellement.
     *
     * @param array<string, array{source: string}> $categories
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    private static function deriveSource(array $categories): string
    {
        $sources = array_values(array_unique(array_column($categories, 'source')));
        if (count($sources) === 0) {
            return 'core';
        }
        return count($sources) === 1 ? $sources[0] : 'mixed';
    }

    /**
     * Synthèse des vulnérabilités OWASP du projet (totaux par catégorie/sévérité).
     *
     * @param Request $request
     *
     * @return JsonResponse
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    #[Route('/api/secure/peinture/owasp/liste', name: 'peinture_owasp_liste', methods: ['POST'])]
    public function peintureOwaspListe(Request $request): JsonResponse
    {
        $this->logger->info("[API] 📥 Requête reçue sur /api/peinture/owasp/liste");

        $owaspRepos = $this->em->getRepository(Owasp::class);

        $data = json_decode($request->getContent());

        if (
            $data === null
            || !property_exists($data, 'maven_key') || !is_string($data->maven_key)
            || !property_exists($data, 'referential_owasp')
        ) {
            $this->logger->error("[Owasp-Peinture] ❌ Requête invalide : clé 'maven_key', 'referential_owasp' manquante ou JSON mal formé.", [
                'payload' => $data ?? self::$noData
            ]);

            return new JsonResponse([
                'code' => 400,
                'type' => 'error',
                'message' => self::$erreur400
            ], Response::HTTP_OK);
        }

        $guard = $this->checkPerimetre($data->maven_key);
        if ($guard !== null) {
            return $guard;
        }

        $map = [
            'maven_key' => $data->maven_key,
            'referential_owasp' => $data->referential_owasp
        ];
        $result = $owaspRepos->selectOwaspOrderByDateEnregistrement($map);
        if ($result['code'] !== 200) {
            $this->logger->error('[Owasp-Peinture] ❌ Échec de la requête selectOwaspOrderByDateEnregistrement.', [
                'code' => $result['code'],
                'erreur' => $result['erreur'] ?? self::$noData,
                'maven_key' => $data->maven_key,
                'referential_owasp' => $data->referential_owasp
            ]);

            return new JsonResponse([
                'code' => $result['code'],
                'type' => 'error',
                'message' => "Une Erreur est survenue lors de la récupération des données ({$result['code']}).",
                'trace' => $result['erreur'] ?? self::$noData
            ], Response::HTTP_OK);
        }

        if (empty($result['liste'])) {
            $this->logger->warning("[Owasp-Peinture] ⚠️ La liste des signalements OWASP est vide.");

            return new JsonResponse([
                'code' => 406,
                'liste' => $result['liste']
            ], Response::HTTP_OK);
        }

        $ligne = $result['liste'][0];
        $referential_owasp = $ligne['referential_owasp'];
        // `categories` (JSON, sparse) : cf. owasp.md.
        $categories = json_decode((string) ($ligne['categories'] ?? '{}'), true) ?? [];

        $total = self::somme($categories, 'total');
        $bloquant = self::somme($categories, 'blocker');
        $critique = self::somme($categories, 'critical');
        $majeur = self::somme($categories, 'major');
        $mineur = self::somme($categories, 'minor');

        $payload = [
            'code' => 200,
            'referential_owasp' => $referential_owasp,
            // 'core' (règle SonarSource), 'findsecbugs' (tag owasp-aXX jamais
            // indexé par la facette officielle) ou 'mixed' (cf. owasp.md).
            'source' => self::deriveSource($categories),
            'total' => $total,
            'version' => $ligne['version'],
            'date_version' => $ligne['date_version'],
            'bloquant' => $bloquant,
            'critique' => $critique,
            'majeur' => $majeur,
            'mineur' => $mineur,
            'module_frontend' => $ligne['module_frontend'] ?? null,
            'module_backend' => $ligne['module_backend'] ?? null,
            'module_autre' => $ligne['module_autre'] ?? null,
        ];
        $severities = ['' => 'total', 'Blocker' => 'blocker', 'Critical' => 'critical', 'Major' => 'major', 'Minor' => 'minor'];
        for ($i = 1; $i <= 10; $i++) {
            $cat = $categories["a{$i}"] ?? null;
            foreach ($severities as $suffix => $field) {
                $payload["a{$i}{$suffix}"] = $cat[$field] ?? 0;
            }
        }

        $this->logger->debug('[OWASP-Peinture] 🛠️ Liste des menaces OWASP.', [
            'data' => $payload
        ]);
        return new JsonResponse($payload, Response::HTTP_OK);
    }

    /**
     * Les 10 vulnérabilités OWASP les plus critiques du projet (triées par
     * sévérité), plus le nombre total de vulnérabilités classées.
     *
     * @param Request $request
     *
     * @return JsonResponse
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    #[Route('/api/secure/peinture/owasp/details', name: 'peinture_owasp_details', methods: ['POST'])]
    public function peintureOwaspDetails(Request $request): JsonResponse
    {
        $this->logger->info("[API] 📥 Requête reçue sur /api/peinture/owasp/details");

        $owaspDetailsRepos = $this->em->getRepository(OwaspDetails::class);

        $data = json_decode($request->getContent());

        if (
            $data === null
            || !property_exists($data, 'maven_key') || !is_string($data->maven_key)
            || !property_exists($data, 'referential_owasp')
        ) {
            $this->logger->error("[Owasp-Peinture] ❌ Requête invalide : clé 'maven_key', 'referential_owasp' manquante ou JSON mal formé.", [
                'payload' => $data ?? self::$noData
            ]);

            return new JsonResponse([
                'code' => 400,
                'type' => 'error',
                'message' => self::$erreur400
            ], Response::HTTP_OK);
        }

        $guard = $this->checkPerimetre($data->maven_key);
        if ($guard !== null) {
            return $guard;
        }

        $map = [
            'maven_key' => $data->maven_key,
            'referential_owasp' => $data->referential_owasp
        ];

        $details = $owaspDetailsRepos->selectOwaspDetailsTop10BySeverity($map);
        if ($details['code'] !== 200) {
            $this->logger->error('[Owasp-Peinture] ❌ Échec de la requête selectOwaspDetailsTop10BySeverity.', [
                'code' => $details['code'],
                'erreur' => $details['erreur'] ?? self::$noData,
                'maven_key' => $data->maven_key,
                'referential_owasp' => $data->referential_owasp
            ]);

            return new JsonResponse([
                'code' => $details['code'],
                'type' => 'error',
                'message' => "Une Erreur est survenue lors de la récupération du détail des vulnérabilités ({$details['code']}).",
                'trace' => $details['erreur'] ?? self::$noData
            ], Response::HTTP_OK);
        }

        $total = $owaspDetailsRepos->countOwaspDetails($map);
        if ($total['code'] !== 200) {
            $this->logger->error('[Owasp-Peinture] ❌ Échec de la requête countOwaspDetails.', [
                'code' => $total['code'],
                'erreur' => $total['erreur'] ?? self::$noData,
                'maven_key' => $data->maven_key,
                'referential_owasp' => $data->referential_owasp
            ]);

            return new JsonResponse([
                'code' => $total['code'],
                'type' => 'error',
                'message' => "Une Erreur est survenue lors du comptage des vulnérabilités ({$total['code']}).",
                'trace' => $total['erreur'] ?? self::$noData
            ], Response::HTTP_OK);
        }

        return new JsonResponse([
            'code' => 200,
            'details' => $details['details'],
            'total' => $total['total'],
        ], Response::HTTP_OK);
    }

    /**
     * Synthèse des Security Hotspots du projet (reviewed/to_review/probability).
     *
     * @param Request $request
     *
     * @return JsonResponse
     *
     * @author    Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    #[Route('/api/secure/peinture/owasp/hotspot/info', name: 'peinture_owasp_hotspot_info', methods: ['POST'])]
    public function peintureOwaspHotspotInfo(Request $request): JsonResponse
    {
        $this->logger->info("[API] 📥 Requête reçue sur /api/peinture/owasp/hotspot/info");

        $hotspotOwaspRepos = $this->em->getRepository(HotspotOwasp::class);

        $data = json_decode($request->getContent());

        if ($data === null || !property_exists($data, 'maven_key') || !is_string($data->maven_key)) {
            $this->logger->error(self::$logE400, [
                'payload' => $data ?? self::$noData
            ]);

            return new JsonResponse([
                'code' => 400,
                'type' => 'error',
                'message' => self::$erreur400
            ], Response::HTTP_OK);
        }

        $guard = $this->checkPerimetre($data->maven_key);
        if ($guard !== null) {
            return $guard;
        }

        $map = [
            'maven_key' => $data->maven_key,
            'status' => 'REVIEWED'
        ];
        $reviewed = $hotspotOwaspRepos->countHotspotOwaspStatus($map);
        if ($reviewed['code'] !== 200) {
            $this->logger->error('[Owasp-Peinture] ❌ Échec de la requête countHotspotOwaspStatus.', [
                'code' => $reviewed['code'],
                'erreur' => $reviewed['erreur'] ?? self::$noData,
                'maven_key' => $data->maven_key,
                'status' => 'REVIEWED'
            ]);

            return new JsonResponse([
                'code' => $reviewed['code'],
                'type' => 'error',
                'message' => "Une Erreur est survenue lors de la récupération des données pour les menaces au statut 'REVIEW' ({$reviewed['code']}).",
                'trace' => $reviewed['erreur'] ?? self::$noData
            ], Response::HTTP_OK);
        }

        $map = [
            'maven_key' => $data->maven_key,
            'status' => 'TO_REVIEW'
        ];
        $toReview = $hotspotOwaspRepos->countHotspotOwaspStatus($map);

        if ($toReview['code'] !== 200) {
            $this->logger->error('[Owasp-Peinture] ❌ Échec de la requête countHotspotOwaspStatus.', [
                'code' => $toReview['code'],
                'erreur' => $toReview['erreur'] ?? self::$noData,
                'maven_key' => $data->maven_key,
                'status' => 'TO_REVIEW'
            ]);

            return new JsonResponse([
                'code' => $toReview['code'],
                'type' => 'error',
                'message' => "Une Erreur est survenue lors de la récupération des données pour les menaces au statut 'TO_REVIEW' ({$toReview['code']}).",
                'trace' => $toReview['erreur'] ?? self::$noData
            ], Response::HTTP_OK);
        }

        $map = ['maven_key' => $data->maven_key];
        $probability = $hotspotOwaspRepos->countHotspotOwaspProbability($map);

        if ($probability['code'] !== 200) {
            $this->logger->error('[Owasp-Peinture] ❌ Échec de la requête countHotspotOwaspProbability.', [
                'code' => $probability['code'],
                'erreur' => $probability['erreur'] ?? self::$noData,
                'maven_key' => $data->maven_key,
            ]);

            return new JsonResponse([
                'code' => $probability['code'],
                'type' => 'error',
                'message' => "Une Erreur est survenue lors de la récupération des probabilité ({$probability['code']}).",
                'trace' => $probability['erreur'] ?? self::$noData
            ], Response::HTTP_OK);
        }

        $high = $medium = $low = 0;
        foreach ($probability['nombre'] as $elt) {
            if ($elt['probability'] == "HIGH") {
                $high = $elt['total'];
            }
            if ($elt['probability'] == "MEDIUM") {
                $medium = $elt['total'];
            }
            if ($elt['probability'] == "LOW") {
                $low = $elt['total'];
            }
        }

        return new JsonResponse([
            'code' => 200,
            'reviewed' => $reviewed['request'][0]['nombre'],
            'toReview' => $toReview['request'][0]['nombre'],
            'total' => $reviewed['request'][0]['nombre'] + $toReview['request'][0]['nombre'],
            'high' => $high,
            'medium' => $medium,
            'low' => $low
        ], Response::HTTP_OK);
    }

    /**
     * Nombre de Security Hotspots par catégorie OWASP A1..A10.
     *
     * @param Request $request
     *
     * @return JsonResponse
     *
     * @author    Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    #[Route('/api/secure/peinture/owasp/hotspot/liste', name: 'peinture_owasp_hotspot_liste', methods: ['POST'])]
    public function peintureOwaspHotspotListe(Request $request): JsonResponse
    {
        $this->logger->info("[API] 📥 Requête reçue sur /api/peinture/owasp/hotspot/liste");

        $hotspotOwaspRepos = $this->em->getRepository(HotspotOwasp::class);

        $data = json_decode($request->getContent());

        if ($data === null || !property_exists($data, 'maven_key') || !is_string($data->maven_key)) {
            $this->logger->error(self::$logE400, [
                'payload' => $data ?? self::$noData
            ]);

            return new JsonResponse([
                'code' => 400,
                'type' => 'error',
                'message' => self::$erreur400
            ], Response::HTTP_OK);
        }

        $guard = $this->checkPerimetre($data->maven_key);
        if ($guard !== null) {
            return $guard;
        }

        $map = ['maven_key' => $data->maven_key];
        $menaces = $hotspotOwaspRepos->countHotspotOwaspMenaces($map);

        if ($menaces['code'] !== 200) {
            $this->logger->error('[Owasp-Peinture] ❌ Échec de la requête countHotspotOwaspMenaces.', [
                'code' => $menaces['code'],
                'erreur' => $menaces['erreur'] ?? self::$noData,
                'maven_key' => $data->maven_key,
            ]);

            return new JsonResponse([
                'code' => $menaces['code'],
                'type' => 'error',
                'message' => "Une Erreur est survenue lors de la récupération des données pour les menaces potentielles au statut 'TO_REVIEWED' ({$menaces['code']}).",
                'trace' => $menaces['erreur'] ?? self::$noData
            ], Response::HTTP_OK);
        }

        $payload = ['code' => 200];
        for ($i = 1; $i <= 10; $i++) {
            $payload["menaceA{$i}"] = 0;
        }
        foreach ($menaces['menaces'] as $elt) {
            $key = 'menaceA' . substr((string) $elt['menace'], 1);
            if (array_key_exists($key, $payload)) {
                $payload[$key] = $elt['total'];
            }
        }

        return new JsonResponse($payload, Response::HTTP_OK);
    }

    /**
     * Liste détaillée des Security Hotspots du projet, par statut.
     *
     * @param Request $request
     *
     * @return JsonResponse
     *
     * @author    Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    #[Route('/api/secure/peinture/owasp/hotspot/details', name: 'peinture_owasp_hotspot_details', methods: ['POST'])]
    public function peintureOwaspHotspotDetails(Request $request): JsonResponse
    {
        $this->logger->info("[API] 📥 Requête reçue sur /api/peinture/owasp/hotspot/details");

        $hotspotDetailsRepos = $this->em->getRepository(HotspotDetails::class);

        $data = json_decode($request->getContent());

        if ($data === null || !property_exists($data, 'maven_key') || !is_string($data->maven_key)) {
            $this->logger->error(self::$logE400, [
                'payload' => $data ?? self::$noData
            ]);

            return new JsonResponse([
                'code' => 400,
                'type' => 'error',
                'message' => self::$erreur400
            ], Response::HTTP_OK);
        }

        $guard = $this->checkPerimetre($data->maven_key);
        if ($guard !== null) {
            return $guard;
        }

        $map = ['maven_key' => $data->maven_key];
        $details = $hotspotDetailsRepos->selectHotspotDetailsByStatus($map);

        if ($details['code'] !== 200) {
            $this->logger->error('[Owasp-Peinture] ❌ Échec de la requête selectHotspotDetailsByStatus.', [
                'code' => $details['code'],
                'erreur' => $details['erreur'] ?? self::$noData,
                'maven_key' => $data->maven_key,
            ]);

            return new JsonResponse([
                'code' => $details['code'],
                'type' => 'error',
                'message' => "Une Erreur est survenue lors de la récupération du détail des menaces ({$details['code']}).",
                'trace' => $details['erreur'] ?? self::$noData
            ], Response::HTTP_OK);
        }

        return new JsonResponse([
            'code' => 200,
            'details' => $details
        ], Response::HTTP_OK);
    }

    /**
     * Répartition HIGH/MEDIUM/LOW des hotspots d'une menace OWASP donnée.
     *
     * @param Request $request
     *
     * @return JsonResponse
     *
     * @author    Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    #[Route('/api/secure/peinture/owasp/hotspot/severity', name: 'peinture_owasp_hotspot_severity', methods: ['POST'])]
    public function peintureOwaspSeverity(Request $request): JsonResponse
    {
        $this->logger->info("[API] 📥 Requête reçue sur /api/peinture/owasp/hotspot/severity");

        $hotspotOwaspRepos = $this->em->getRepository(HotspotOwasp::class);

        $data = json_decode($request->getContent());

        if (
            $data === null
            || !property_exists($data, 'maven_key') || !is_string($data->maven_key)
            || !property_exists($data, 'menace') || !is_string($data->menace)
            || !property_exists($data, 'referential_owasp')
        ) {
            $this->logger->error("[Owasp-Peinture] ❌ Requête invalide : clé 'maven_key', 'menace' ou 'referential_owasp' manquante, ou JSON mal formé.", [
                'payload' => $data ?? self::$noData
            ]);

            return new JsonResponse([
                'code' => 400,
                'type' => 'error',
                'message' => self::$erreur400
            ], Response::HTTP_OK);
        }

        $guard = $this->checkPerimetre($data->maven_key);
        if ($guard !== null) {
            return $guard;
        }

        // referential_owasp est requis : sans lui, les 2 référentiels sont
        // comptés ensemble (voir countHotspotOwaspMenaceByStatus()).
        $map = [
            'maven_key' => $data->maven_key,
            'menace' => $data->menace,
            'referential_owasp' => $data->referential_owasp,
            'probability' => 'HIGH'
        ];
        $high = $hotspotOwaspRepos->countHotspotOwaspMenaceByStatus($map);

        if ($high['code'] !== 200) {
            $this->logger->error('[Owasp-Peinture] ❌ Échec de la requête countHotspotOwaspMenaceByStatus (HIGH).', [
                'code' => $high['code'],
                'erreur' => $high['erreur'] ?? self::$noData,
                'maven_key' => $data->maven_key,
                'probability' => 'HIGH',
                'menace' => $data->menace
            ]);

            return new JsonResponse([
                'code' => $high['code'],
                'type' => 'error',
                'message' => "Une Erreur est survenue lors de la récupération des données des menaces potentielles de probabilité <strong>High</strong> ({$high['code']}).",
                'trace' => $high['erreur'] ?? self::$noData
            ], Response::HTTP_OK);
        }

        $map = [
            'maven_key' => $data->maven_key,
            'menace' => $data->menace,
            'referential_owasp' => $data->referential_owasp,
            'probability' => 'MEDIUM'
        ];
        $medium = $hotspotOwaspRepos->countHotspotOwaspMenaceByStatus($map);

        if ($medium['code'] !== 200) {
            $this->logger->error('[Owasp-Peinture] ❌ Échec de la requête countHotspotOwaspMenaceByStatus (MEDIUM).', [
                'code' => $medium['code'],
                'erreur' => $medium['erreur'] ?? self::$noData,
                'maven_key' => $data->maven_key,
                'probability' => 'MEDIUM',
                'menace' => $data->menace
            ]);

            return new JsonResponse([
                'code' => $medium['code'],
                'type' => 'error',
                'message' => "Une Erreur est survenue lors de la récupération des données des menaces potentielles de probabilité <strong>Medium</strong> ({$medium['code']}).",
                'trace' => $medium['erreur'] ?? self::$noData
            ], Response::HTTP_OK);
        }

        $map = [
            'maven_key' => $data->maven_key,
            'menace' => $data->menace,
            'referential_owasp' => $data->referential_owasp,
            'probability' => 'LOW'
        ];
        $low = $hotspotOwaspRepos->countHotspotOwaspMenaceByStatus($map);

        if ($low['code'] !== 200) {
            $this->logger->error('[Owasp-Peinture] ❌ Échec de la requête countHotspotOwaspMenaceByStatus (LOW).', [
                'code' => $low['code'],
                'erreur' => $low['erreur'] ?? self::$noData,
                'maven_key' => $data->maven_key,
                'probability' => 'LOW',
                'menace' => $data->menace
            ]);

            return new JsonResponse([
                'code' => $low['code'],
                'type' => 'error',
                'message' => "Une Erreur est survenue lors de la récupération des données des menaces potentielles de probabilité <strong>Low</strong> ({$low['code']}).",
                'trace' => $low['erreur'] ?? self::$noData
            ], Response::HTTP_OK);
        }

        $x_high = $high['nombre']['total'] ?? 0;
        $x_medium = $medium['nombre']['total'] ?? 0;
        $x_low = $low['nombre']['total'] ?? 0;

        return new JsonResponse([
            'code' => 200,
            'high' => $x_high,
            'medium' => $x_medium,
            'low' => $x_low
        ], Response::HTTP_OK);
    }
}
