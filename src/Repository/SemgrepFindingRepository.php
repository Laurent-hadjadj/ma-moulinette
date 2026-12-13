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

use App\Entity\SemgrepFinding;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\{ArrayParameterType, ParameterType};
use Doctrine\Persistence\ManagerRegistry;

/**
 * [Description SemgrepFindingRepository]
 *
 * Findings = jointure scan x rule.
 *
 * @extends ServiceEntityRepository<SemgrepFinding>
 */
class SemgrepFindingRepository extends ServiceEntityRepository
{
    private static string $noDataBase = 'La connexion à la base de données a échoué.';

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, SemgrepFinding::class);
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
     * [Description for listForScan]
     *
     * Tous les findings d'un scan (faux positifs inclus — sinon aucun moyen
     * de les décocher depuis l'interface), joints à leur règle. Groupés par
     * famille du référentiel externe (NULL en dernier), triés par sévérité native Semgrep.
     *
     * @param int $scanId
     *
     * @return array{code: 200, liste: array<int, array<string, mixed>>, erreur: string}|array{code: 500, erreur: string}|array{code: 23505, erreur: string}
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    public function listForScan(int $scanId): array
    {
        $sql = <<<SQL
            SELECT
                f.id,
                f.file_path,
                f.line_start,
                f.line_end,
                f.severity_at_scan,
                f.is_false_positive,
                r.rule_reference,
                r.rule_family,
                r.rule_severity,
                r.check_id,
                r.message
            FROM ma_moulinette.semgrep_finding f
                JOIN ma_moulinette.semgrep_rule r ON f.rule_id = r.id
            WHERE f.scan_id = :scan
            ORDER BY
                r.rule_family NULLS LAST,
                CASE f.severity_at_scan
                    WHEN 'ERROR'   THEN 1
                    WHEN 'WARNING' THEN 2
                    ELSE 3
                END,
                f.file_path,
                f.line_start
        SQL;

        try {
            $rows = $this->getEntityManager()->getConnection()
                ->executeQuery($sql, ['scan' => $scanId])
                ->fetchAllAssociative();
        } catch (\Throwable $e) {
            return $this->handleDatabaseException($e);
        }

        return ['code' => 200, 'liste' => $rows, 'erreur' => ''];
    }

    /**
     * [Description for countBySeverite]
     *
     * Compteurs par sévérité (toutes familles confondues), pour les tuiles KPI en tête de la
     * page de détail — occurrences actives uniquement (faux positifs exclus, comptés à part
     * via countFalsePositives()).
     * Repli sur la sévérité Semgrep native (ERROR/WARNING/INFO) quand rule_severity est
     * absent — un rapport généré avec des règles hors référentiel externe (ex. registre
     * public pour un langage sans couverture du référentiel externe) voyait sinon TOUS ses
     * résultats regroupés sous un seul "Non classé" uniforme, qui ne distingue plus rien
     * (confirmé en conditions réelles : 1085 résultats, 1 seule tuile).
     *
     * @param int $scanId
     *
     * @return array{code: 200, liste: array<int, array<string, mixed>>, erreur: string}|array{code: 500, erreur: string}|array{code: 23505, erreur: string}
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    public function countBySeverite(int $scanId): array
    {
        $sql = <<<SQL
            SELECT
                COALESCE(r.rule_severity, f.severity_at_scan) AS severite,
                COUNT(*) AS cnt
            FROM ma_moulinette.semgrep_finding f
                JOIN ma_moulinette.semgrep_rule r ON f.rule_id = r.id
            WHERE f.scan_id = :scan AND f.is_false_positive = false
            GROUP BY severite
            ORDER BY
                CASE COALESCE(r.rule_severity, f.severity_at_scan)
                    WHEN 'Critical' THEN 1
                    WHEN 'ERROR'    THEN 2
                    WHEN 'Major'    THEN 3
                    WHEN 'WARNING'  THEN 4
                    WHEN 'Minor'    THEN 5
                    WHEN 'INFO'     THEN 6
                    ELSE 7
                END
        SQL;

        try {
            $rows = $this->getEntityManager()->getConnection()
                ->executeQuery($sql, ['scan' => $scanId])
                ->fetchAllAssociative();
        } catch (\Throwable $e) {
            return $this->handleDatabaseException($e);
        }

        return ['code' => 200, 'liste' => $rows, 'erreur' => ''];
    }

    /**
     * [Description for countFalsePositives]
     *
     * Nombre total d'occurrences marquées faux positif sur ce scan, pour la tuile KPI dédiée.
     *
     * Retour scalaire : pas de catch silencieux ici (même convention que
     * ActivityRepository::countOlderThan()/purge()) — une exception remonte telle quelle à
     * l'appelant plutôt que de se déguiser en "0 faux positif" trompeur.
     *
     * @param int $scanId
     *
     * @return int
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    public function countFalsePositives(int $scanId): int
    {
        return (int) $this->getEntityManager()->getConnection()->executeQuery(
            'SELECT COUNT(*) FROM ma_moulinette.semgrep_finding WHERE scan_id = :scan AND is_false_positive = true',
            ['scan' => $scanId]
        )->fetchOne();
    }

    /**
     * [Description for groupByRule]
     *
     * Un finding Semgrep réel est souvent répété des dizaines de fois sur un même projet
     * (même règle, fichiers différents) : la liste brute devient vite illisible. Vue groupée
     * par règle — une ligne par rule_reference, avec son nombre d'occurrences actives et de
     * faux positifs — pour l'affichage par défaut. Une règle entièrement traitée en faux
     * positif (occurrences actives = 0) reste listée : sinon plus aucun moyen de la
     * retrouver pour décocher.
     *
     * @param int $scanId
     *
     * @return array{code: 200, liste: array<int, array<string, mixed>>, erreur: string}|array {code: 500, erreur: string}|array{code: 23505, erreur: string}
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    public function groupByRule(int $scanId): array
    {
        $sql = <<<SQL
            SELECT
                r.rule_reference,
                r.rule_family,
                COALESCE(r.rule_severity, f.severity_at_scan) AS severite,
                r.message,
                COUNT(*) FILTER (WHERE NOT f.is_false_positive) AS occurrences,
                COUNT(*) FILTER (WHERE f.is_false_positive) AS faux_positifs
            FROM ma_moulinette.semgrep_finding f
                JOIN ma_moulinette.semgrep_rule r ON f.rule_id = r.id
            WHERE f.scan_id = :scan
            GROUP BY r.rule_reference, r.rule_family, severite, r.message
            ORDER BY
                CASE COALESCE(r.rule_severity, f.severity_at_scan)
                    WHEN 'Critical' THEN 1
                    WHEN 'ERROR'    THEN 2
                    WHEN 'Major'    THEN 3
                    WHEN 'WARNING'  THEN 4
                    WHEN 'Minor'    THEN 5
                    WHEN 'INFO'     THEN 6
                    ELSE 7
                END,
                occurrences DESC,
                r.rule_reference
        SQL;

        try {
            $rows = $this->getEntityManager()->getConnection()
                ->executeQuery($sql, ['scan' => $scanId])
                ->fetchAllAssociative();
        } catch (\Throwable $e) {
            return $this->handleDatabaseException($e);
        }

        return ['code' => 200, 'liste' => $rows, 'erreur' => ''];
    }

    /**
     * [Description for listForScanAndRule]
     *
     * Toutes les occurrences d'une règle précise sur un scan — page dédiée
     * `/semgrep/.../regle/{ruleReference}`, pour ne pas surcharger la vue
     * d'ensemble "Par règle" avec le détail fichier/ligne de chaque règle.
     *
     * @param int $scanId
     * @param string $ruleReference
     *
     * @return array{code: 200, liste: array<int, array<string, mixed>>, erreur: string}|array{code: 500, erreur: string}|array{code: 23505, erreur: string}
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    public function listForScanAndRule(int $scanId, string $ruleReference): array
    {
        $sql = <<<SQL
            SELECT f.id, f.file_path, f.line_start, f.line_end, f.is_false_positive, f.comment, f.resolution_reason, f.marked_by, f.marked_at
            FROM ma_moulinette.semgrep_finding f
                JOIN ma_moulinette.semgrep_rule r ON f.rule_id = r.id
            WHERE f.scan_id = :scan AND r.rule_reference = :rule_reference
            ORDER BY f.file_path, f.line_start
        SQL;

        try {
            $rows = $this->getEntityManager()->getConnection()
                ->executeQuery($sql, ['scan' => $scanId, 'rule_reference' => $ruleReference])
                ->fetchAllAssociative();
        } catch (\Throwable $e) {
            return $this->handleDatabaseException($e);
        }

        return ['code' => 200, 'liste' => $rows, 'erreur' => ''];
    }

    /**
     * [Description for listFalsePositivesForScan]
     *
     * Toutes les occurrences marquées faux positif sur ce scan, avec qui et quand — pour la
     * section « Faux positifs » du rapport PDF (demande explicite : la liste complète, pas
     * seulement le total déjà disponible via countFalsePositives()).
     *
     * @param int $scanId
     *
     * @return array{code: 200, liste: array<int, array<string, mixed>>, erreur: string}|array{code: 500, erreur: string}|array{code: 23505, erreur: string}
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    public function listFalsePositivesForScan(int $scanId): array
    {
        $sql = <<<SQL
            SELECT
                f.file_path, f.line_start, f.line_end, f.comment, f.resolution_reason, f.marked_by, f.marked_at,
                r.rule_reference, r.rule_family
            FROM ma_moulinette.semgrep_finding f
                JOIN ma_moulinette.semgrep_rule r ON f.rule_id = r.id
            WHERE f.scan_id = :scan AND f.is_false_positive = true
            ORDER BY r.rule_reference, f.file_path, f.line_start
        SQL;

        try {
            $rows = $this->getEntityManager()->getConnection()
                ->executeQuery($sql, ['scan' => $scanId])
                ->fetchAllAssociative();
        } catch (\Throwable $e) {
            return $this->handleDatabaseException($e);
        }

        return ['code' => 200, 'liste' => $rows, 'erreur' => ''];
    }

    /**
     * [Description for setFalsePositive]
     *
     * Marque/démarque une occurrence comme faux positif, avec une justification libre —
     * décochable, seuls l'état, le commentaire et l'auteur du dernier changement sont
     * conservés (pas un historique).
     * `scanId` (déjà validé par le périmètre groupe_fonctionnel de l'appelant) contraint la
     * mise à jour à ce scan précis : anti-IDOR, un identifiant de finding d'un autre projet
     * ne peut rien modifier ici.
     *
     * `updated` distingue le cas "0 ligne affectée" (finding introuvable pour ce scan, ID
     * invalide ou anti-IDOR — pas une erreur serveur) du cas "exception" (`code` 500/23505,
     * via handleDatabaseException()) : les deux étaient auparavant confondus sous un simple
     * `false`, sans aucun moyen pour l'appelant de logger/distinguer une vraie panne base de
     *  données.
     *
     * @param int $findingId
     * @param int $scanId
     * @param bool $value
     * @param string|null $comment
     * @param string $markedBy
     * @param string|null $reason
     *
     * @return array{code: 200, erreur: string, updated: bool}|array{code: 500, erreur: string}|array{code: 23505, erreur: string}
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    public function setFalsePositive(int $findingId, int $scanId, bool $value, ?string $comment, string $markedBy, ?string $reason = null): array
    {
        try {
            $affected = $this->getEntityManager()->getConnection()->executeStatement(
                'UPDATE ma_moulinette.semgrep_finding
                SET is_false_positive = :value, comment = :comment, resolution_reason = :reason, marked_by = :marked_by, marked_at = CURRENT_TIMESTAMP(0)
                WHERE id = :id AND scan_id = :scan',
                ['value' => $value, 'comment' => $comment, 'reason' => $reason, 'marked_by' => $markedBy, 'id' => $findingId, 'scan' => $scanId],
                ['value' => ParameterType::BOOLEAN, 'comment' => ParameterType::STRING, 'reason' => ParameterType::STRING, 'marked_by' => ParameterType::STRING, 'id' => ParameterType::INTEGER, 'scan' => ParameterType::INTEGER]
            );
        } catch (\Throwable $e) {
            return $this->handleDatabaseException($e);
        }

        return ['code' => 200, 'erreur' => '', 'updated' => $affected > 0];
    }

    /**
     * [Description for setFalsePositiveBulk]
     *
     * Même marquage que setFalsePositive(), appliqué d'un coup à plusieurs occurrences
     * («  Tout cocher »/« Tout décocher » sur la page règle) — un seul commentaire/motif
     *  partagé pour tout le lot, plutôt qu'un commentaire par occurrence. `scanId` contraint
     * la mise à jour (anti-IDOR), même garde-fou que setFalsePositive().
     *
     * @param array<int, int> $findingIds
     * @param int $scanId
     * @param bool $value
     * @param string|null $comment
     * @param string $markedBy
     * @param string|null $reason
     *
     * @return array{code: 200, erreur: string, nb_updated: int}|array{code: 500, erreur: string}|array{code: 23505, erreur: string}
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    public function setFalsePositiveBulk(array $findingIds, int $scanId, bool $value, ?string $comment, string $markedBy, ?string $reason = null): array
    {
        if ($findingIds === []) {
            return ['code' => 200, 'erreur' => '', 'nb_updated' => 0];
        }

        try {
            $affected = $this->getEntityManager()->getConnection()->executeStatement(
                'UPDATE ma_moulinette.semgrep_finding
                SET is_false_positive = :value, comment = :comment, resolution_reason = :reason, marked_by = :marked_by, marked_at = CURRENT_TIMESTAMP(0)
                WHERE scan_id = :scan AND id IN (:ids)',
                ['value' => $value, 'comment' => $comment, 'reason' => $reason, 'marked_by' => $markedBy, 'scan' => $scanId, 'ids' => $findingIds],
                ['value' => ParameterType::BOOLEAN, 'comment' => ParameterType::STRING, 'reason' => ParameterType::STRING, 'marked_by' => ParameterType::STRING, 'scan' => ParameterType::INTEGER, 'ids' => ArrayParameterType::INTEGER]
            );
        } catch (\Throwable $e) {
            return $this->handleDatabaseException($e);
        }

        return ['code' => 200, 'erreur' => '', 'nb_updated' => (int) $affected];
    }
}
