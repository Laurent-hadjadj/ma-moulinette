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

use App\Entity\BatchProfiling;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<BatchProfiling>
 */
class BatchProfilingRepository extends ServiceEntityRepository
{
  private static string $removeReturnLine = "/\s+/u";
  private static string $noDataBase = 'La connexion à la base de données a échoué.';

  public function __construct(ManagerRegistry $registry)
  {
    parent::__construct($registry, BatchProfiling::class);
  }

  /**
   * Convertit une exception DBAL en réponse {code, erreur} homogène.
   *
   * @param \Throwable $e
   *
   * @return array<int|string, mixed>
   * @author     Laurent HADJADJ <laurent_h@me.com>
   * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 or later (AGPL-3.0-or-later).
   */
  public function handleDatabaseException(\Throwable $e): array
  {
    $message = $e->getMessage();

    // message = 'SQLSTATE[08006]'
    if ($e instanceof \Doctrine\DBAL\Exception\ConnectionException) {
      $message = self::$noDataBase;
    }

    // state = '23502'
    if ($e instanceof \Doctrine\DBAL\Exception\NotNullConstraintViolationException) {
      $message = $e->getMessage();
    }

    // state = '23505'
    if ($e instanceof \Doctrine\DBAL\Exception\UniqueConstraintViolationException) {
      return ['code' => 23505, 'erreur' => 'Les informations existent déjà.'];
    }

    return ['code' => 500, 'erreur' => $message];
  }

  /**
   * KPI globaux de profiling batch (temps, mémoire) toutes exécutions confondues.
   *
   * @return array<int|string, mixed>
   * @author     Laurent HADJADJ <laurent_h@me.com>
   * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 or later (AGPL-3.0-or-later).
   */
  public function getGlobalKpi(): array
  {
    $sql = "
            SELECT
              ROUND(AVG(temps_total_moyen_s), 2) AS average_time_total,
              ROUND(AVG(temps_moyen_projet_s), 2) AS average_time_projet,
              ROUND(AVG(memoire_peak_moyenne_mo), 2) AS average_memory_peak,
              ROUND(AVG(memoire_moyenne_mo), 2) AS average_memory,
              ROUND(AVG(memoire_peak_max_mo), 2) AS average_memory_peak_max,
              MAX(derniere_execution) AS last_execution
            FROM ma_moulinette.vw_batch_profiling_stats";

    $conn = $this->getEntityManager()->getConnection();

    try {
      $stmt = $conn->prepare(preg_replace(self::$removeReturnLine, ' ', $sql));
      $result = $stmt->executeQuery()->fetchAllAssociative();
    } catch (\Throwable $e) {
      return $this->handleDatabaseException($e);
    }
    return ['code' => 200, 'summary' => $result, 'erreur' => ''];
  }

  /**
   * Synthèse de profiling agrégée par un indicateur (whitelist $validIndicators).
   *
   * @param string $indicateur
   *
   * @return array<int|string, mixed>
   * @author     Laurent HADJADJ <laurent_h@me.com>
   * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 or later (AGPL-3.0-or-later).
   */
  public function findGlobalSummary(string $indicateur, int $limit = 10): array
  {
    // Whitelist : $indicateur est interpolé tel quel dans le SQL ci-dessous (colonne/GROUP BY/ORDER BY).
    $validIndicators = [
      'utilisateur',
      'portefeuille',
      'granularite',
      'periode',
      'nb_projets',
      'nb_exec',
      'derniere_execution'
    ];

    if (!in_array($indicateur, $validIndicators)) {
      throw new \InvalidArgumentException("Indicateur invalide : {$indicateur}");
    }

    $sql = "SELECT {$indicateur},
                  ROUND(AVG(temps_total_moyen_s), 2) AS average_time,
                  ROUND(AVG(memoire_peak_moyenne_mo), 2) AS average_memory
            FROM ma_moulinette.vw_batch_profiling_summary
            GROUP BY {$indicateur}
            ORDER BY {$indicateur} DESC
            LIMIT {$limit}";

    $conn = $this->getEntityManager()->getConnection();

    try {
      $stmt = $conn->prepare(preg_replace(self::$removeReturnLine, ' ', $sql));
      $result = $stmt->executeQuery()->fetchAllAssociative();
    } catch (\Throwable $e) {
      return $this->handleDatabaseException($e);
    }
    return ['code' => 200, 'indicateur' => $result, 'erreur' => ''];
  }


  /**
   * Les N exécutions de profiling les plus récentes.
   *
   * @param int $limit
   *
   * @return array<int|string, mixed>
   * @author     Laurent HADJADJ <laurent_h@me.com>
   * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 or later (AGPL-3.0-or-later).
   */
  public function findLatest(int $limit = 10): array
  {
    return $this->createQueryBuilder('b')
      ->orderBy('b.dateExecution', 'DESC')
      ->setMaxResults($limit)
      ->getQuery()
      ->getArrayResult();
  }

  /**
   * Temps et mémoire moyens par portefeuille.
   *
   * @return array<int|string, mixed>
   * @author     Laurent HADJADJ <laurent_h@me.com>
   * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 or later (AGPL-3.0-or-later).
   */
  public function findStatsByPortefeuille(): array
  {
    return $this->getEntityManager()
      ->getConnection()
      ->executeQuery('SELECT
            portefeuille,
              AVG(temps_moyen) AS average_time,
              AVG(memoire_moyenne) AS average_memory
            FROM batch_profiling
            GROUP BY portefeuille
            ORDER BY portefeuille')
      ->fetchAllAssociative();
  }

  /**
   * Temps et mémoire moyens par semaine et par portefeuille.
   *
   * @return array<int|string, mixed>
   * @author     Laurent HADJADJ <laurent_h@me.com>
   * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 or later (AGPL-3.0-or-later).
   */
  public function findWeeklyStats(): array
  {
    return $this->getEntityManager()
      ->getConnection()
      ->executeQuery('SELECT
                semaine,
                portefeuille,
                temps_total_moyen_s AS average_time,
                memoire_peak_moyenne_mo AS average_memory
            FROM ma_moulinette.vw_batch_profiling_weekly
            ORDER BY semaine ASC, portefeuille ASC')
      ->fetchAllAssociative();
  }

  /**
   * Temps et mémoire moyens par mois.
   *
   * @return array<int|string, mixed>
   * @author     Laurent HADJADJ <laurent_h@me.com>
   * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 or later (AGPL-3.0-or-later).
   */
  public function findMonthlyStats(): array
  {
    return $this->getEntityManager()
      ->getConnection()
      ->executeQuery('SELECT
                mois,
                portefeuille,
                temps_total_moyen_s AS average_time,
                memoire_peak_moyenne_mo AS average_memory
            FROM ma_moulinette.vw_batch_profiling_monthly
            ORDER BY mois ASC')
      ->fetchAllAssociative();
  }

  /**
   * Temps et mémoire moyens par utilisateur.
   *
   * @return array<int|string, mixed>
   * @author     Laurent HADJADJ <laurent_h@me.com>
   * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 or later (AGPL-3.0-or-later).
   */
  public function findUsersStats(): array
  {
    return $this->getEntityManager()
      ->getConnection()
      ->executeQuery('SELECT
                utilisateur,
                temps_total_moyen_s AS average_time,
                memoire_peak_moyenne_mo AS average_memory
            FROM ma_moulinette.vw_batch_profiling_global
            ORDER BY utilisateur ASC')
      ->fetchAllAssociative();
  }

  /**
   * Nombre de lignes que purgerait purge_batch_profiling() sans les supprimer (dry-run).
   *
   * @param int $days
   *
   * @return int
   * @author     Laurent HADJADJ <laurent_h@me.com>
   * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 or later (AGPL-3.0-or-later).
   */
  public function countOlderThan(int $days): int
  {
    return (int) $this->getEntityManager()
      ->getConnection()
      ->executeQuery(
        'SELECT COUNT(*) FROM ma_moulinette.batch_profiling
                WHERE date_execution < NOW() - (:days || \' days\')::INTERVAL',
        ['days' => $days]
      )
      ->fetchOne();
  }

  /**
   * Appelle la fonction PostgreSQL ma_moulinette.purge_batch_profiling(),
   * qui supprime les lignes de batch_profiling plus anciennes que $days jours.
   *
   * @param int $days
   *
   * @return int nombre de lignes supprimées
   * @author     Laurent HADJADJ <laurent_h@me.com>
   * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 or later (AGPL-3.0-or-later).
   */
  public function purge(int $days = 90): int
  {
    return (int) $this->getEntityManager()
      ->getConnection()
      ->executeQuery(
        'SELECT ma_moulinette.purge_batch_profiling(:days) AS deleted',
        ['days' => $days]
      )
      ->fetchOne();
  }
}
