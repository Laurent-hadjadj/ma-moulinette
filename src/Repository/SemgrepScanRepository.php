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

namespace App\Repository;

use App\Entity\SemgrepScan;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * [Description SemgrepScanRepository]
 *
 * @extends ServiceEntityRepository<SemgrepScan>
 */
class SemgrepScanRepository extends ServiceEntityRepository
{
    private static string $noDataBase = 'La connexion à la base de données a échoué.';

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, SemgrepScan::class);
    }

    /**
     * [Description for handleDatabaseException]
     *
     * Toute méthode SQL brut de cette classe catch \Throwable et délègue ici.
     *
     * @param \Throwable $e
     *
     * @return array{code: 500, erreur: string}|array{code: 23505, erreur: string}
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    public function handleDatabaseException(\Throwable $e): array
    {
        $message = $e->getMessage();

        if ($e instanceof \Doctrine\DBAL\Exception\ConnectionException) {
            $message = self::$noDataBase;
        }

        if ($e instanceof \Doctrine\DBAL\Exception\UniqueConstraintViolationException) {
            return ['code' => 23505, 'erreur' => 'Les informations existent déjà.'];
        }

        return ['code' => 500, 'erreur' => $message];
    }

    /**
     * [Description for findLatestForProject]
     *
     * @param string $group
     * @param string $artifact
     * @param string $version
     *
     * @return SemgrepScan|null
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    public function findLatestForProject(string $group, string $artifact, string $version): ?SemgrepScan
    {
        return $this->createQueryBuilder('s')
            ->where('s.projectGroup = :group')
            ->andWhere('s.projectArtifact = :artifact')
            ->andWhere('s.projectVersion = :version')
            ->setParameter('group', $group)
            ->setParameter('artifact', $artifact)
            ->setParameter('version', $version)
            ->orderBy('s.scanDate', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * [Description for listLatestPerProject]
     *
     * 1 ligne par (project_group, project_artifact) — le scan le plus récent, pour la page
     * d'index (liste des rapports déposés).
     *
     * MODIF 05/12/2026 : BUG CORRIGÉ — nb_findings_critical/major/minor (colonnes figées à
     * l'ingestion, voir SemgrepIngester::ingest()) ne comptent que les résultats avec une
     * métadonnée rule-severity. Un rapport généré avec des règles hors référentiel externe
     * (ex. registre public) restait donc à 0/0/0 partout sur cette page, alors que la page
     * de détail (countBySeverite(), avec repli sur severity_at_scan) montrait bien des
     * résultats. Recalculées ici dynamiquement avec le même repli, et faux positifs exclus —
     * cohérent avec la page de détail.
     *
     * @return array{code: 200, liste: array<int, array<string, mixed>>, erreur: string}|array{code: 500, erreur: string}|array{code: 23505, erreur: string}
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    public function listLatestPerProject(): array
    {
        $sql = <<<SQL
            WITH latest AS (
                SELECT DISTINCT ON (project_group, project_artifact)
                    id, project_group, project_artifact, project_version, scan_date, uploaded_by
                FROM ma_moulinette.semgrep_scan
                ORDER BY project_group, project_artifact, scan_date DESC
            )
            SELECT
                latest.*,
                COALESCE(agg.critical, 0) AS nb_findings_critical,
                COALESCE(agg.major, 0) AS nb_findings_major,
                COALESCE(agg.minor, 0) AS nb_findings_minor
            FROM latest
            LEFT JOIN (
                SELECT f.scan_id,
                    SUM(CASE WHEN COALESCE(r.rule_severity, f.severity_at_scan) IN ('Critical', 'ERROR') THEN 1 ELSE 0 END) AS critical,
                    SUM(CASE WHEN COALESCE(r.rule_severity, f.severity_at_scan) IN ('Major', 'WARNING') THEN 1 ELSE 0 END) AS major,
                    SUM(CASE WHEN COALESCE(r.rule_severity, f.severity_at_scan) IN ('Minor', 'INFO') THEN 1 ELSE 0 END) AS minor
                FROM ma_moulinette.semgrep_finding f
                    JOIN ma_moulinette.semgrep_rule r ON f.rule_id = r.id
                WHERE f.is_false_positive = false
                GROUP BY f.scan_id
            ) agg ON agg.scan_id = latest.id
            ORDER BY latest.project_group, latest.project_artifact
        SQL;

        try {
            $rows = $this->getEntityManager()->getConnection()
                ->executeQuery($sql)
                ->fetchAllAssociative();
        } catch (\Throwable $e) {
            return $this->handleDatabaseException($e);
        }

        return ['code' => 200, 'liste' => $rows, 'erreur' => ''];
    }

    /**
     * [Description for listHistoryForProject]
     *
     * Tous les scans d'un couple (group, artifact), toutes versions confondues, triés
     * chronologiquement — page Historique (évolution dans le temps), sur le modèle de
     * DcScanRepository::listHistoryForProject(). Mêmes compteurs dynamiques par sévérité que
     * listLatestPerProject() (COALESCE rule_severity/severity_at_scan, faux positifs exclus) :
     * les colonnes figées nb_findings_critical/major/minor de semgrep_scan ne sont pas
     * fiables pour un rapport sans métadonnée rule-severity.
     *
     * @param string $group
     * @param string $artifact
     *
     * @return array{code: 200, liste: array<int, array<string, mixed>>, erreur: string}|array{code: 500, erreur: string}|array{code: 23505, erreur: string}
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    public function listHistoryForProject(string $group, string $artifact): array
    {
        $sql = <<<SQL
            SELECT
                s.id, s.project_group, s.project_artifact, s.project_version, s.scan_date,
                s.uploaded_by, s.nb_rules_checked, s.nb_rules_errored,
                COALESCE(agg.critical, 0) AS nb_findings_critical,
                COALESCE(agg.major, 0) AS nb_findings_major,
                COALESCE(agg.minor, 0) AS nb_findings_minor,
                COALESCE(agg.total, 0) AS nb_findings_total
            FROM ma_moulinette.semgrep_scan s
            LEFT JOIN (
                SELECT f.scan_id,
                    SUM(CASE WHEN COALESCE(r.rule_severity, f.severity_at_scan) IN ('Critical', 'ERROR') THEN 1 ELSE 0 END) AS critical,
                    SUM(CASE WHEN COALESCE(r.rule_severity, f.severity_at_scan) IN ('Major', 'WARNING') THEN 1 ELSE 0 END) AS major,
                    SUM(CASE WHEN COALESCE(r.rule_severity, f.severity_at_scan) IN ('Minor', 'INFO') THEN 1 ELSE 0 END) AS minor,
                    COUNT(*) AS total
                FROM ma_moulinette.semgrep_finding f
                    JOIN ma_moulinette.semgrep_rule r ON f.rule_id = r.id
                WHERE f.is_false_positive = false
                GROUP BY f.scan_id
            ) agg ON agg.scan_id = s.id
            WHERE s.project_group = :g
            AND s.project_artifact = :a
            ORDER BY s.scan_date ASC
        SQL;

        try {
            $rows = $this->getEntityManager()->getConnection()
                ->executeQuery($sql, ['g' => $group, 'a' => $artifact])
                ->fetchAllAssociative();
        } catch (\Throwable $e) {
            return $this->handleDatabaseException($e);
        }

        $liste = array_map(static fn(array $r): array => [
            'id'                  => (int) $r['id'],
            'project_group'       => $r['project_group'],
            'project_artifact'    => $r['project_artifact'],
            'project_version'     => $r['project_version'],
            'scan_date'           => new \DateTimeImmutable($r['scan_date']),
            'uploaded_by'         => $r['uploaded_by'],
            'nb_rules_checked'    => $r['nb_rules_checked'] !== null ? (int) $r['nb_rules_checked'] : null,
            'nb_rules_errored'    => (int) $r['nb_rules_errored'],
            'nb_findings_critical' => (int) $r['nb_findings_critical'],
            'nb_findings_major'   => (int) $r['nb_findings_major'],
            'nb_findings_minor'   => (int) $r['nb_findings_minor'],
            'nb_findings_total'   => (int) $r['nb_findings_total'],
        ], $rows);

        return ['code' => 200, 'liste' => $liste, 'erreur' => ''];
    }
}
