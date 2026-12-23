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

use App\Entity\DcDependency;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Référentiel des dépendances analysées par Dependency-Check, avec les vues
 * agrégées "top vulnérables" et "mutualisables" (socle/convergence) du dashboard.
 *
 * @extends ServiceEntityRepository<DcDependency>
 */
class DcDependencyRepository extends ServiceEntityRepository
{
    private static string $noDataBase = 'La connexion à la base de données a échoué.';

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, DcDependency::class);
    }

    /**
     * @return array{code: int, erreur: string}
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
     * Retrouve une dépendance par son sha1.
     *
     * @param string $sha1
     *
     * @return DcDependency|null
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    public function findBySha1(string $sha1): ?DcDependency
    {
        return $this->findOneBy(['sha1' => $sha1]);
    }

    /**
     * Vue agrégée : top des dépendances vulnérables les plus répandues.
     *
     * @param int $limit
     * @param array<int, string>|null $allowedMavenKeys
     * @param array<int, int>|null    $allowedScanIds
     *
     * @return array{code: 200, liste: array<int, array<string, mixed>>, erreur: string}|array{code: int, erreur: string}
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    public function topVulnerableDependencies(
        int $limit = 20,
        ?array $allowedMavenKeys = null,
        // Restreint l'agrégation aux scans dont l'id est dans la liste (= versions latest
        // selon mode prod/dev). null = pas de restriction.
        ?array $allowedScanIds = null
    ): array {
        // Filtre optionnel par maven_keys : null = org-wide, [] = retour vide, [keys] = WHERE IN.
        if ($allowedMavenKeys !== null && empty($allowedMavenKeys)) {
            return ['code' => 200, 'liste' => [], 'erreur' => ''];
        }
        if ($allowedScanIds !== null && empty($allowedScanIds)) {
            return ['code' => 200, 'liste' => [], 'erreur' => ''];
        }
        // GROUP BY (product, version), pas d.id : dc_dependency a un sha1 unique par finding
        // (cf. DependencyCheckIngester), donc grouper par d.id donnerait toujours nb_projets=1.
        // MIN() pour les champs stables (pkg_coordinates/file_name/vendor), Postgres pre-16
        // n'ayant pas ANY_VALUE.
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
                MIN(d.pkg_coordinates) AS pkg_coordinates,
                MIN(d.file_name)       AS file_name,
                MIN(d.vendor)          AS vendor,
                d.product,
                d.version,
                COUNT(DISTINCT s.maven_key) AS nb_projets,
                COUNT(DISTINCT f.cve_id) AS nb_cves
            FROM ma_moulinette.dc_finding f
                JOIN ma_moulinette.dc_dependency d ON f.dependency_id = d.id
                JOIN ma_moulinette.dc_scan s       ON f.scan_id = s.id
            $whereScope
            GROUP BY d.product, d.version
            ORDER BY nb_projets DESC, nb_cves DESC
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
            'pkg_coordinates' => $r['pkg_coordinates'],
            'file_name' => $r['file_name'],
            'vendor' => $r['vendor'],
            'product' => $r['product'],
            'version' => $r['version'],
            'nb_projets' => (int) $r['nb_projets'],
            'nb_cves' => (int) $r['nb_cves'],
        ], $rows);

        return ['code' => 200, 'liste' => $liste, 'erreur' => ''];
    }

    /**
     * Dépendances présentes dans >= minProjects projets distincts du périmètre, avec leur
     * répartition CVE par sévérité. Pas de tri par "gain mutualisation" côté SQL : il se fait
     * côté PHP après calcul du JH (qui dépend de la répartition par sévérité). hardLimit
     * (défaut 200) sert de garde-fou ; on récupère hardLimit+1 lignes pour détecter une
     * troncature silencieuse et la signaler via 'truncated'.
     *
     * @param array<int, string>|null $allowedMavenKeys
     * @param array<int, int>|null    $allowedScanIds
     *
     * @return array{code: 200, liste: array<int, array<string, mixed>>, erreur: string, truncated?: bool}|array{code: int, erreur: string}
     */
    public function topMutualisableDependencies(
        int $minProjects = 2,
        int $hardLimit = 200,
        ?array $allowedMavenKeys = null,
        // Si fourni, restreint l'agrégation aux scans dont l'id est dans la liste (= versions
        // latest selon mode prod/dev). Si null, agrège sur tout le périmètre maven_keys.
        ?array $allowedScanIds = null
    ): array {
        if ($allowedMavenKeys !== null && empty($allowedMavenKeys)) {
            return ['code' => 200, 'liste' => [], 'erreur' => ''];
        }
        if ($allowedScanIds !== null && empty($allowedScanIds)) {
            return ['code' => 200, 'liste' => [], 'erreur' => ''];
        }
        $minProjects = max(2, $minProjects);
        $hardLimit   = max(1, $hardLimit);

        $whereClauses = [];
        if ($allowedMavenKeys !== null) {
            $whereClauses[] = 's.maven_key IN (:keys)';
        }
        if ($allowedScanIds !== null) {
            $whereClauses[] = 's.id IN (:scan_ids)';
        }
        $whereScope = $whereClauses !== [] ? 'WHERE ' . implode(' AND ', $whereClauses) : '';

        // GROUP BY (product, version), pas d.id : le sha1 de dc_dependency diffère d'un scan à
        // l'autre pour la même lib (idem topVulnerableDependencies).
        //
        // nb_archetypes_distincts = nb de FAMILLES d'archetype distinctes (par parent_label,
        // sans la version) : 1 = VIA ARCHETYPE (déjà mutualisé), >= 2 = CONVERGENCE (vraie
        // opportunité). La CTE known_bom_labels évite de compter un BOM lui-même
        // (parent_label NULL) comme standalone : un scan dont l'artifact correspond à un
        // parent_label connu appartient à sa propre famille, pas à "standalone" — sinon
        // nb_archetypes_distincts était gonflé pour les deps partagées BOM + apps qui en héritent.
        $sql = <<<SQL
            WITH known_bom_labels AS (
                SELECT DISTINCT parent_label AS label
                FROM ma_moulinette.dc_scan
                WHERE parent_label IS NOT NULL
            )
            SELECT
                MIN(d.pkg_coordinates) AS pkg_coordinates,
                MIN(d.file_name)       AS file_name,
                MIN(d.vendor)          AS vendor,
                d.product,
                d.version,
                COUNT(DISTINCT s.maven_key) AS nb_projets,
                COUNT(DISTINCT f.cve_id)    AS nb_cves,
                COUNT(DISTINCT f.cve_id) FILTER (WHERE c.severity = 'CRITICAL') AS nb_critical,
                COUNT(DISTINCT f.cve_id) FILTER (WHERE c.severity = 'HIGH')     AS nb_high,
                COUNT(DISTINCT f.cve_id) FILTER (WHERE c.severity = 'MEDIUM')   AS nb_medium,
                COUNT(DISTINCT f.cve_id) FILTER (WHERE c.severity = 'LOW')      AS nb_low,
                COUNT(DISTINCT
                    CASE
                        WHEN s.parent_label IS NOT NULL
                            THEN s.parent_label
                        WHEN s.project_artifact IN (SELECT label FROM known_bom_labels)
                            THEN s.project_artifact
                        WHEN s.project_group || ':' || s.project_artifact IN (SELECT label FROM known_bom_labels)
                            THEN s.project_group || ':' || s.project_artifact
                        ELSE '__standalone_' || s.maven_key
                    END
                ) AS nb_archetypes_distincts,
                -- Projets utilisateurs de cette dépendance, agrégés en string
                -- "group##artifact##version;;...", parsés côté PHP en tableau structuré.
                -- Séparateurs ';;'/'##' choisis pour ne pas collider avec les caractères Maven (:, ., -).
                STRING_AGG(
                    DISTINCT s.project_group || '##' || s.project_artifact || '##' || s.project_version,
                    ';;'
                ) AS using_projects_raw
            FROM ma_moulinette.dc_finding f
                JOIN ma_moulinette.dc_dependency d ON f.dependency_id = d.id
                JOIN ma_moulinette.dc_cve c        ON f.cve_id = c.id
                JOIN ma_moulinette.dc_scan s       ON f.scan_id = s.id
            $whereScope
            GROUP BY d.product, d.version
            HAVING COUNT(DISTINCT s.maven_key) >= :min
            ORDER BY nb_projets DESC, nb_cves DESC
            LIMIT :lim
        SQL;

        // +1 pour détecter la troncature (cf. docblock de la méthode) sans requête COUNT séparée.
        $params = ['min' => $minProjects, 'lim' => $hardLimit + 1];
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

        $truncated = count($rows) > $hardLimit;
        if ($truncated) {
            $rows = array_slice($rows, 0, $hardLimit);
        }

        $liste = array_map(static function (array $r): array {
            $nbArchetypes = (int) $r['nb_archetypes_distincts'];

            // Parse la string agrégée "group##artifact##version;;..." en triplets, triés
            // artifact ASC pour un affichage stable.
            $usingProjects = [];
            $raw = (string) ($r['using_projects_raw'] ?? '');
            if ($raw !== '') {
                foreach (explode(';;', $raw) as $triplet) {
                    $parts = explode('##', $triplet);
                    if (count($parts) === 3) {
                        $usingProjects[] = [
                            'group'    => $parts[0],
                            'artifact' => $parts[1],
                            'version'  => $parts[2],
                        ];
                    }
                }
                usort(
                    $usingProjects,
                    static fn(array $a, array $b): int =>
                    strcmp($a['artifact'], $b['artifact'])
                        ?: strcmp($a['version'], $b['version'])
                );
            }

            return [
                'pkg_coordinates'         => $r['pkg_coordinates'],
                'file_name'               => $r['file_name'],
                'vendor'                  => $r['vendor'],
                'product'                 => $r['product'],
                'version'                 => $r['version'],
                'nb_projets'              => (int) $r['nb_projets'],
                'nb_cves'                 => (int) $r['nb_cves'],
                'nb_critical'             => (int) $r['nb_critical'],
                'nb_high'                 => (int) $r['nb_high'],
                'nb_medium'               => (int) $r['nb_medium'],
                'nb_low'                  => (int) $r['nb_low'],
                'nb_archetypes_distincts' => $nbArchetypes,
                // true si toutes les apps utilisatrices partagent le meme archetype
                // (deja mutualise par heritage). false si convergence réelle.
                'is_via_archetype'        => $nbArchetypes <= 1,
                'using_projects'          => $usingProjects,
            ];
        }, $rows);

        return ['code' => 200, 'liste' => $liste, 'erreur' => '', 'truncated' => $truncated];
    }
}
