<?php

/*
 *  Ma-Moulinette
 *  --------------
 *  Copyright (c) 2015-2026.
 *  Laurent HADJADJ <laurent_h@me.com>.
 *  Licensed under the GNU AGPL 3.0 or later (AGPL-3.0-or-later).
 *  ---
 *  Vous pouvez obtenir une copie de la licence à l'adresse suivante :
 *  https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Repository;

use App\Entity\DcCve;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Référentiel global des CVE.
 *
 * @extends ServiceEntityRepository<DcCve>
 */
class DcCveRepository extends ServiceEntityRepository
{
    private static string $noDataBase = 'La connexion à la base de données a échoué.';

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, DcCve::class);
    }

    /**
     * Convertit une exception DBAL en réponse {code, erreur} homogène.
     *
     * @param \Throwable $e
     *
     * @return array{code: int, erreur: string}
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    public function handleDatabaseException(\Throwable $e): array
    {
        $message = $e->getMessage();

        if ($e instanceof \Doctrine\DBAL\Exception\ConnectionException) {
            $message = self::$noDataBase;
        }

        if ($e instanceof \Doctrine\DBAL\Exception\NotNullConstraintViolationException) {
            $message = $e->getMessage();
        }

        if ($e instanceof \Doctrine\DBAL\Exception\UniqueConstraintViolationException) {
            return ['code' => 23505, 'erreur' => 'Les informations existent déjà.'];
        }

        return ['code' => 500, 'erreur' => $message];
    }

    /**
     * Retrouve une CVE par son identifiant (ex. "CVE-2024-1234").
     *
     * @param string $cveId
     *
     * @return DcCve|null
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    public function findByCveId(string $cveId): ?DcCve
    {
        return $this->findOneBy(['cveId' => $cveId]);
    }

    /**
     * Vue agrégée : combien de projets touchés par chaque CWE, avec la liste des projets concernés. Tri par nb de projets desc puis cwe asc.
     *
     * @param array<int, string>|null $allowedMavenKeys
     * @param array<int, int>|null    $allowedScanIds
     *
     * @return array{code: 200, liste: array<int, array{cwe: string, nb_projets: int, projets: array<int, string>}>, erreur: string}|array{code: int, erreur: string}
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    public function countProjectsByCwe(
        ?array $allowedMavenKeys = null,
        // Restreint l'agrégation aux scans latest selon mode prod/dev.
        ?array $allowedScanIds = null
    ): array {
        // Filtre optionnel par maven_keys : null = org-wide, [] = retour vide, [keys] = WHERE IN.
        if ($allowedMavenKeys !== null && empty($allowedMavenKeys)) {
            return ['code' => 200, 'liste' => [], 'erreur' => ''];
        }
        if ($allowedScanIds !== null && empty($allowedScanIds)) {
            return ['code' => 200, 'liste' => [], 'erreur' => ''];
        }
        $whereClauses = [];
        if ($allowedMavenKeys !== null) {
            $whereClauses[] = 's.maven_key IN (:keys)';
        }
        if ($allowedScanIds  !== null) {
            $whereClauses[] = 's.id IN (:scan_ids)';
        }
        $whereScope = $whereClauses !== [] ? 'WHERE ' . implode(' AND ', $whereClauses) : '';
        $sql = <<<SQL
            SELECT
                cwe.value::text AS cwe,
                COUNT(DISTINCT s.maven_key) AS nb_projets,
                array_agg(DISTINCT s.project_artifact ORDER BY s.project_artifact) AS projets
            FROM ma_moulinette.dc_finding f
                JOIN ma_moulinette.dc_cve c   ON f.cve_id = c.id
                JOIN ma_moulinette.dc_scan s  ON f.scan_id = s.id
                CROSS JOIN LATERAL jsonb_array_elements_text(c.cwes) AS cwe(value)
            $whereScope
            GROUP BY cwe.value
            ORDER BY nb_projets DESC, cwe ASC
        SQL;

        $params = [];
        $types  = [];
        if ($allowedMavenKeys !== null) {
            $params['keys'] = $allowedMavenKeys;
            $types['keys']  = \Doctrine\DBAL\ArrayParameterType::STRING;
        }
        if ($allowedScanIds !== null) {
            $params['scan_ids'] = $allowedScanIds;
            $types['scan_ids']  = \Doctrine\DBAL\ArrayParameterType::INTEGER;
        }

        try {
            $rows = $this->getEntityManager()->getConnection()->executeQuery($sql, $params, $types)->fetchAllAssociative();
        } catch (\Throwable $e) {
            return $this->handleDatabaseException($e);
        }

        $liste = array_map(static fn(array $r) => [
            'cwe' => $r['cwe'],
            'nb_projets' => (int) $r['nb_projets'],
            'projets' => self::parsePgArray($r['projets']),
        ], $rows);

        return ['code' => 200, 'liste' => $liste, 'erreur' => ''];
    }

    /**
     * CVE critiques touchant plusieurs projets.
     *
     * @param array<int, string>|null $allowedMavenKeys
     * @param array<int, int>|null    $allowedScanIds
     *
     * @return array{code: 200, liste: array<int, array<string, mixed>>, erreur: string}|array{code: int, erreur: string}
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    public function findCriticalCvesAcrossProjects(
        int $minProjects = 2,
        ?array $allowedMavenKeys = null,
        // Restreint l'agrégation aux scans latest selon mode prod/dev.
        ?array $allowedScanIds = null
    ): array {
        // Filtre optionnel par maven_keys : null = org-wide, [] = retour vide, [keys] = AND IN.
        if ($allowedMavenKeys !== null && empty($allowedMavenKeys)) {
            return ['code' => 200, 'liste' => [], 'erreur' => ''];
        }
        if ($allowedScanIds !== null && empty($allowedScanIds)) {
            return ['code' => 200, 'liste' => [], 'erreur' => ''];
        }
        $andClauses = [];
        if ($allowedMavenKeys !== null) {
            $andClauses[] = 'AND s.maven_key IN (:keys)';
        }
        if ($allowedScanIds  !== null) {
            $andClauses[] = 'AND s.id IN (:scan_ids)';
        }
        $andScope = implode(' ', $andClauses);
        $sql = <<<SQL
            SELECT
                c.cve_id,
                c.severity,
                c.cvss_v3_score,
                c.description,
                COUNT(DISTINCT s.maven_key) AS nb_projets,
                array_agg(DISTINCT s.project_artifact ORDER BY s.project_artifact) AS projets
            FROM ma_moulinette.dc_finding f
                JOIN ma_moulinette.dc_cve c  ON f.cve_id = c.id
                JOIN ma_moulinette.dc_scan s ON f.scan_id = s.id
            WHERE c.severity IN ('CRITICAL', 'HIGH')
            $andScope
            GROUP BY c.id
            HAVING COUNT(DISTINCT s.maven_key) >= :min
            ORDER BY nb_projets DESC, c.cvss_v3_score DESC NULLS LAST
        SQL;

        $params = ['min' => $minProjects];
        $types  = [];
        if ($allowedMavenKeys !== null) {
            $params['keys'] = $allowedMavenKeys;
            $types['keys']  = \Doctrine\DBAL\ArrayParameterType::STRING;
        }
        if ($allowedScanIds !== null) {
            $params['scan_ids'] = $allowedScanIds;
            $types['scan_ids']  = \Doctrine\DBAL\ArrayParameterType::INTEGER;
        }

        try {
            $rows = $this->getEntityManager()->getConnection()
                ->executeQuery($sql, $params, $types)
                ->fetchAllAssociative();
        } catch (\Throwable $e) {
            return $this->handleDatabaseException($e);
        }

        $liste = array_map(static fn(array $r) => [
            'cve_id' => $r['cve_id'],
            'severity' => $r['severity'],
            'cvss_v3_score' => $r['cvss_v3_score'] !== null ? (float) $r['cvss_v3_score'] : null,
            'description' => $r['description'],
            'nb_projets' => (int) $r['nb_projets'],
            'projets' => self::parsePgArray($r['projets']),
        ], $rows);

        return ['code' => 200, 'liste' => $liste, 'erreur' => ''];
    }

    /**
     * CVE de sévérité CRITICAL du périmètre, triées par CVSS v3 desc puis cve_id asc
     * (stabilité). Contrairement à findCriticalCvesAcrossProjects : pas de filtrage
     * minProjects, sévérité stricte 'CRITICAL' (pas HIGH). Utilisée par le fragment
     * "Mon périmètre" du dashboard.
     *
     * @param array<int, string>|null $allowedMavenKeys
     * @param array<int, int>|null    $allowedScanIds
     *
     * @return array{code: 200, liste: array<int, array<string, mixed>>, erreur: string}|array{code: int, erreur: string}
     */
    public function listTopCriticalCves(
        int $limit = 10,
        ?array $allowedMavenKeys = null,
        // Restreint l'agrégation aux scans latest selon mode prod/dev.
        ?array $allowedScanIds = null
    ): array {
        if ($allowedMavenKeys !== null && empty($allowedMavenKeys)) {
            return ['code' => 200, 'liste' => [], 'erreur' => ''];
        }
        if ($allowedScanIds !== null && empty($allowedScanIds)) {
            return ['code' => 200, 'liste' => [], 'erreur' => ''];
        }
        $limit = max(1, $limit);
        $andClauses = [];
        if ($allowedMavenKeys !== null) {
            $andClauses[] = 'AND s.maven_key IN (:keys)';
        }
        if ($allowedScanIds  !== null) {
            $andClauses[] = 'AND s.id IN (:scan_ids)';
        }
        $andScope = implode(' ', $andClauses);
        $sql = <<<SQL
            SELECT
                c.cve_id,
                c.severity,
                c.cvss_v3_score,
                c.description,
                COUNT(DISTINCT s.maven_key) AS nb_projets,
                array_agg(DISTINCT s.project_artifact ORDER BY s.project_artifact) AS projets
            FROM ma_moulinette.dc_finding f
                JOIN ma_moulinette.dc_cve c  ON f.cve_id = c.id
                JOIN ma_moulinette.dc_scan s ON f.scan_id = s.id
            WHERE c.severity = 'CRITICAL'
            $andScope
            GROUP BY c.id
            ORDER BY c.cvss_v3_score DESC NULLS LAST, c.cve_id ASC
            LIMIT :lim
        SQL;

        $params = ['lim' => $limit];
        $types  = [];
        if ($allowedMavenKeys !== null) {
            $params['keys'] = $allowedMavenKeys;
            $types['keys']  = \Doctrine\DBAL\ArrayParameterType::STRING;
        }
        if ($allowedScanIds !== null) {
            $params['scan_ids'] = $allowedScanIds;
            $types['scan_ids']  = \Doctrine\DBAL\ArrayParameterType::INTEGER;
        }

        try {
            $rows = $this->getEntityManager()->getConnection()
                ->executeQuery($sql, $params, $types)
                ->fetchAllAssociative();
        } catch (\Throwable $e) {
            return $this->handleDatabaseException($e);
        }

        $liste = array_map(static fn(array $r) => [
            'cve_id'        => $r['cve_id'],
            'severity'      => $r['severity'],
            'cvss_v3_score' => $r['cvss_v3_score'] !== null ? (float) $r['cvss_v3_score'] : null,
            'description'   => $r['description'],
            'nb_projets'    => (int) $r['nb_projets'],
            'projets'       => self::parsePgArray($r['projets']),
        ], $rows);

        return ['code' => 200, 'liste' => $liste, 'erreur' => ''];
    }

    /**
     * Findings CRITICAL "vraiment nouveaux" du périmètre = CVE présentes dans le dernier
     * scan d'un projet mais absentes du scan immédiatement antérieur (même
     * group/artifact/version). Remplace l'ancien fenêtrage 7 jours, qui pouvait masquer une
     * CVE qui traîne (reste affichée) ou en faire disparaître une nouvelle (hors fenêtre).
     *
     * Stratégie SQL en 1 aller-retour : CTE `latest_scans` (dernier scan par projet) +
     * `previous_scan_per_project` (scan antérieur, NULL si premier scan) ; on garde les
     * findings CRITICAL du latest absentes du previous (NOT EXISTS), avec un flag
     * `is_first_scan` pour distinguer "1ère analyse" de "vraiment apparu". Une ligne par
     * finding (pas dédup par CVE), triée scan_date desc puis cvss desc.
     *
     * @param array<int, string>|null $allowedMavenKeys
     *
     * @return array{code: 200, liste: array<int, array<string, mixed>>, erreur: string}|array{code: int, erreur: string}
     */
    public function listNewCriticalSinceLastScan(
        int $hardLimit = 50,
        ?array $allowedMavenKeys = null
    ): array {
        if ($allowedMavenKeys !== null && empty($allowedMavenKeys)) {
            return ['code' => 200, 'liste' => [], 'erreur' => ''];
        }
        $hardLimit = max(1, $hardLimit);
        $whereScopeCte = $allowedMavenKeys !== null ? 'WHERE s.maven_key IN (:keys)' : '';
        $sql = <<<SQL
            WITH latest_scans AS (
                SELECT DISTINCT ON (s.project_group, s.project_artifact, s.project_version)
                    s.id,
                    s.project_group,
                    s.project_artifact,
                    s.project_version,
                    s.scan_date
                FROM ma_moulinette.dc_scan s
                $whereScopeCte
                ORDER BY s.project_group, s.project_artifact, s.project_version, s.scan_date DESC
            ),
            previous_scan_per_project AS (
                SELECT
                    ls.id AS latest_id,
                    (SELECT s2.id
                        FROM ma_moulinette.dc_scan s2
                        WHERE s2.project_group    = ls.project_group
                            AND s2.project_artifact = ls.project_artifact
                            AND s2.project_version  = ls.project_version
                            AND s2.scan_date        < ls.scan_date
                        ORDER BY s2.scan_date DESC
                        LIMIT 1) AS previous_id
                FROM latest_scans ls
            )
            SELECT
                c.cve_id,
                c.cvss_v3_score,
                s.project_group,
                s.project_artifact,
                s.project_version,
                s.maven_key,
                s.scan_date,
                d.product       AS dep_product,
                d.version       AS dep_version,
                (psp.previous_id IS NULL) AS is_first_scan
            FROM ma_moulinette.dc_finding f
                JOIN ma_moulinette.dc_cve c        ON f.cve_id = c.id
                JOIN ma_moulinette.dc_scan s       ON f.scan_id = s.id
                JOIN ma_moulinette.dc_dependency d ON f.dependency_id = d.id
                JOIN latest_scans ls               ON s.id = ls.id
                LEFT JOIN previous_scan_per_project psp ON psp.latest_id = ls.id
            WHERE c.severity = 'CRITICAL'
                -- NOT EXISTS sur (product, version, cve_id), pas cve_id seul : si la même CVE
                -- était dans le previous sur une dep différente, la nouvelle apparition sur la
                -- dep courante doit être marquée "nouvelle" (symétrique de computeScanDiff).
                AND (
                    psp.previous_id IS NULL
                    OR NOT EXISTS (
                        SELECT 1
                        FROM ma_moulinette.dc_finding f2
                            JOIN ma_moulinette.dc_dependency d2 ON f2.dependency_id = d2.id
                        WHERE f2.scan_id = psp.previous_id
                          AND f2.cve_id  = f.cve_id
                          AND d2.product = d.product
                          AND d2.version = d.version
                    )
                )
            ORDER BY s.scan_date DESC, c.cvss_v3_score DESC NULLS LAST, c.cve_id ASC
            LIMIT :lim
        SQL;

        $params = ['lim' => $hardLimit];
        $types  = [];
        if ($allowedMavenKeys !== null) {
            $params['keys'] = $allowedMavenKeys;
            $types['keys']  = \Doctrine\DBAL\ArrayParameterType::STRING;
        }

        try {
            $rows = $this->getEntityManager()->getConnection()
                ->executeQuery($sql, $params, $types)
                ->fetchAllAssociative();
        } catch (\Throwable $e) {
            return $this->handleDatabaseException($e);
        }

        $liste = array_map(static fn(array $r) => [
            'cve_id'           => $r['cve_id'],
            'cvss_v3_score'    => $r['cvss_v3_score'] !== null ? (float) $r['cvss_v3_score'] : null,
            'project_group'    => $r['project_group'],
            'project_artifact' => $r['project_artifact'],
            'project_version'  => $r['project_version'],
            'maven_key'        => $r['maven_key'],
            'scan_date'        => $r['scan_date'],
            'dep_product'      => $r['dep_product'],
            'dep_version'      => $r['dep_version'],
            'is_first_scan'    => (bool) $r['is_first_scan'],
        ], $rows);

        return ['code' => 200, 'liste' => $liste, 'erreur' => ''];
    }

    /**
     * Variante "agrégée par CVE" de listNewCriticalSinceLastScan : 1 ligne par cve_id avec un
     * sous-tableau `impacted_apps` listant tous les scans où cette CVE apparaît comme
     * nouvelle (avec leur socle). Évite le panneau "10 lignes pour la même CVE" qui saturait
     * l'affichage — 1 ligne par CVE distincte + une modale détaillée listant les apps
     * (et leur socle, pour identifier l'origine : socle vs jar embarqué).
     *
     * @param int                       $hardLimit         max CVE distinctes retournées
     * @param array<int, string>|null   $allowedMavenKeys  périmètre user
     *
     * @return array{code: 200, liste: array<int, array<string, mixed>>, erreur: string}|array{code: int, erreur: string}
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    public function listNewCriticalCvesGroupedByCve(
        int $hardLimit = 25,
        ?array $allowedMavenKeys = null
    ): array {
        if ($allowedMavenKeys !== null && empty($allowedMavenKeys)) {
            return ['code' => 200, 'liste' => [], 'erreur' => ''];
        }
        $hardLimit = max(1, $hardLimit);
        $whereScopeCte = $allowedMavenKeys !== null ? 'WHERE s.maven_key IN (:keys)' : '';

        // Logique identique a listNewCriticalSinceLastScan (CTE latest_scans
        // + previous_scan_per_project + NOT EXISTS sur (cve_id, product, version))
        // mais on agrège le résultat par cve_id avec json_agg pour les apps impactées.
        $sql = <<<SQL
            WITH latest_scans AS (
                SELECT DISTINCT ON (s.project_group, s.project_artifact, s.project_version)
                    s.id, s.project_group, s.project_artifact, s.project_version, s.scan_date,
                    s.parent_label, s.parent_version
                FROM ma_moulinette.dc_scan s
                $whereScopeCte
                ORDER BY s.project_group, s.project_artifact, s.project_version, s.scan_date DESC
            ),
            previous_scan_per_project AS (
                SELECT
                    ls.id AS latest_id,
                    (SELECT s2.id
                        FROM ma_moulinette.dc_scan s2
                        WHERE s2.project_group    = ls.project_group
                            AND s2.project_artifact = ls.project_artifact
                            AND s2.project_version  = ls.project_version
                            AND s2.scan_date        < ls.scan_date
                        ORDER BY s2.scan_date DESC
                        LIMIT 1) AS previous_id
                FROM latest_scans ls
            ),
            new_findings AS (
                SELECT
                    c.cve_id, c.cvss_v3_score, c.severity, c.description,
                    ls.project_group, ls.project_artifact, ls.project_version,
                    ls.scan_date, ls.parent_label, ls.parent_version,
                    d.product AS dep_product, d.version AS dep_version,
                    (psp.previous_id IS NULL) AS is_first_scan
                FROM ma_moulinette.dc_finding f
                    JOIN ma_moulinette.dc_cve c        ON f.cve_id = c.id
                    JOIN ma_moulinette.dc_dependency d ON f.dependency_id = d.id
                    JOIN latest_scans ls               ON f.scan_id = ls.id
                    LEFT JOIN previous_scan_per_project psp ON psp.latest_id = ls.id
                WHERE c.severity = 'CRITICAL'
                    AND (
                        psp.previous_id IS NULL
                        OR NOT EXISTS (
                            SELECT 1
                            FROM ma_moulinette.dc_finding f2
                                JOIN ma_moulinette.dc_dependency d2 ON f2.dependency_id = d2.id
                            WHERE f2.scan_id = psp.previous_id
                                AND f2.cve_id  = f.cve_id
                                AND d2.product = d.product
                                AND d2.version = d.version
                        )
                )
            )
            SELECT
                cve_id,
                MAX(cvss_v3_score) AS cvss_v3_score,
                MAX(severity)      AS severity,
                MAX(description)   AS description,
                COUNT(DISTINCT (project_group || ':' || project_artifact || ':' || project_version)) AS nb_apps_impactees,
                BOOL_OR(is_first_scan) AS any_first_scan,
                MAX(scan_date)         AS last_seen_date,
                json_agg(
                    json_build_object(
                        'group',          project_group,
                        'artifact',       project_artifact,
                        'version',        project_version,
                        'scan_date',      scan_date,
                        'parent_label',   parent_label,
                        'parent_version', parent_version,
                        'dep_product',    dep_product,
                        'dep_version',    dep_version,
                        'is_first_scan',  is_first_scan
                    )
                    ORDER BY scan_date DESC, project_artifact ASC
                ) AS impacted_apps_json
            FROM new_findings
            GROUP BY cve_id
            ORDER BY nb_apps_impactees DESC, MAX(cvss_v3_score) DESC NULLS LAST, cve_id ASC
            LIMIT :lim
        SQL;

        $params = ['lim' => $hardLimit];
        $types  = [];
        if ($allowedMavenKeys !== null) {
            $params['keys'] = $allowedMavenKeys;
            $types['keys']  = \Doctrine\DBAL\ArrayParameterType::STRING;
        }

        try {
            $rows = $this->getEntityManager()->getConnection()
                ->executeQuery($sql, $params, $types)
                ->fetchAllAssociative();
        } catch (\Throwable $e) {
            return $this->handleDatabaseException($e);
        }

        $liste = array_map(static function (array $r): array {
            $apps = [];
            $raw = (string) ($r['impacted_apps_json'] ?? '');
            if ($raw !== '') {
                $decoded = json_decode($raw, true);
                if (is_array($decoded)) {
                    $apps = $decoded;
                }
            }
            return [
                'cve_id'             => $r['cve_id'],
                'cvss_v3_score'      => $r['cvss_v3_score'] !== null ? (float) $r['cvss_v3_score'] : null,
                'severity'           => $r['severity'],
                'description'        => $r['description'],
                'nb_apps_impactees'  => (int) $r['nb_apps_impactees'],
                'any_first_scan'     => (bool) $r['any_first_scan'],
                'last_seen_date'     => $r['last_seen_date'],
                'impacted_apps'      => $apps,
            ];
        }, $rows);

        return ['code' => 200, 'liste' => $liste, 'erreur' => ''];
    }

    /**
     * Retourne les CVE présentes dans ≥2 des scans donnés. Sert à la page comparer pour
     * identifier rapidement les CVE communes entre 2-4 apps sélectionnées.
     *
     * @param array<int, int> $scanIds liste d'IDs de scans à comparer
     * @return array{code: 200, liste: array<int, array<string, mixed>>, erreur: string}|array{code: int, erreur: string}
     */
    public function findCommonCvesForScans(array $scanIds): array
    {
        // reindex pour list strict
        $scanIds = array_values($scanIds);
        if (count($scanIds) < 2) {
            return ['code' => 200, 'liste' => [], 'erreur' => ''];
        }

        $sql = <<<SQL
            SELECT
                c.cve_id,
                c.severity,
                c.cvss_v3_score,
                COUNT(DISTINCT f.scan_id) AS nb_scans,
                array_agg(DISTINCT f.scan_id ORDER BY f.scan_id) AS scan_ids
            FROM ma_moulinette.dc_finding f
                JOIN ma_moulinette.dc_cve c ON f.cve_id = c.id
            WHERE f.scan_id IN (:scan_ids)
            GROUP BY c.id, c.cve_id, c.severity, c.cvss_v3_score
            HAVING COUNT(DISTINCT f.scan_id) >= 2
            ORDER BY
                nb_scans DESC,
                CASE c.severity
                    WHEN 'CRITICAL' THEN 1
                    WHEN 'HIGH' THEN 2
                    WHEN 'MEDIUM' THEN 3
                    WHEN 'LOW' THEN 4
                    ELSE 5
                END,
                c.cvss_v3_score DESC NULLS LAST
        SQL;

        try {
            $rows = $this->getEntityManager()->getConnection()
                ->executeQuery(
                    $sql,
                    ['scan_ids' => array_map('intval', $scanIds)],
                    ['scan_ids' => \Doctrine\DBAL\ArrayParameterType::INTEGER]
                )
                ->fetchAllAssociative();
        } catch (\Throwable $e) {
            return $this->handleDatabaseException($e);
        }

        $liste = array_map(static fn(array $r): array => [
            'cve_id'        => $r['cve_id'],
            'severity'      => $r['severity'],
            'cvss_v3_score' => $r['cvss_v3_score'] !== null ? (float) $r['cvss_v3_score'] : null,
            'nb_scans'      => (int) $r['nb_scans'],
            'scan_ids'      => array_map('intval', self::parsePgArray($r['scan_ids'])),
        ], $rows);

        return ['code' => 200, 'liste' => $liste, 'erreur' => ''];
    }

    /**
     * Parse une représentation textuelle PostgreSQL d'array (ex: {"a","b"}) vers PHP.
     *
     * @param string|null $raw
     *
     * @return array<int, string>
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    private static function parsePgArray(?string $raw): array
    {
        if ($raw === null || $raw === '' || $raw === '{}') {
            return [];
        }
        $trimmed = trim($raw, '{}');
        if ($trimmed === '') {
            return [];
        }
        // Format simple : valeurs séparées par , avec éventuelles guillemets
        return array_map(
            static fn(?string $v) => trim($v ?? '', '"'),
            str_getcsv($trimmed, ',', '"', '\\')
        );
    }
}
