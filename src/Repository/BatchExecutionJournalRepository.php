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

use App\Entity\BatchExecutionJournal;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use App\Repository\Traits\DoctrineParamHelperTrait;

/**
 * @extends ServiceEntityRepository<BatchExecutionJournal>
 */
class BatchExecutionJournalRepository extends ServiceEntityRepository
{
  use DoctrineParamHelperTrait;

  private static string $removeReturnLine = "/\s+/u";
  private static string $noDataBase = 'La connexion à la base de données a échoué.';
  private static string $jobId = ':job_id';

  public function __construct(ManagerRegistry $registry)
  {
    parent::__construct($registry, BatchExecutionJournal::class);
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
   * Supprime le journal d'exécution d'un job batch.
   *
   * @return array<int|string, mixed>
   * @author     Laurent HADJADJ <laurent_h@me.com>
   * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 or later (AGPL-3.0-or-later).
   */
  public function deleteJournal(string $job_id): array
  {
    $sql = "DELETE
            FROM ma_moulinette.batch_execution_journal
            WHERE job_id = :job_id";

    $conn = $this->getEntityManager()->getConnection();

    try {
      $conn->beginTransaction();
      $stmt = $conn->prepare(preg_replace(self::$removeReturnLine, " ", $sql));
      $stmt->bindValue(self::$jobId, $job_id);
      $stmt->executeStatement();
      $conn->commit();
    } catch (\Throwable $e) {
      $conn->rollBack();
      return $this->handleDatabaseException($e);
    }

    return ['code' => 200, 'erreur' => ''];
  }


  /**
   * Compteurs ok/ko/oko (code=200/autre/202) du journal d'un job batch.
   *
   * @return array<int|string, mixed>
   * @author     Laurent HADJADJ <laurent_h@me.com>
   * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 or later (AGPL-3.0-or-later).
   */
  public function countBatchExecutionJournalCode(string $job_id): array
  {
    // ok/ko/oko strictement exclusifs (code=200/ni200ni202/202), même logique que
    // selectBatchExecutionJournalNomProjetAndStatus() : oko est une catégorie à part, pas un
    // sous-ensemble de ko.
    $sql = "SELECT
              SUM(CASE WHEN code = 200 THEN 1 ELSE 0 END) AS ok_count,
              SUM(CASE WHEN code != 200 AND code != 202 THEN 1 ELSE 0 END) AS ko_count,
              SUM(CASE WHEN code = 202 THEN 1 ELSE 0 END) AS oko_count
            FROM ma_moulinette.batch_execution_journal
            WHERE job_id = :job_id";
    $conn = $this->getEntityManager()->getConnection();

    try {
      $stmt = $conn->prepare(preg_replace(self::$removeReturnLine, " ", $sql));
      $stmt->bindValue(self::$jobId, $job_id);
      $exec = $stmt->executeQuery()->fetchAllAssociative();
    } catch (\Throwable $e) {
      return $this->handleDatabaseException($e);
    }

    return [
      'code' => 200,
      'ok' => $exec[0]['ok_count'],
      'ko' => $exec[0]['ko_count'],
      'oko' => $exec[0]['oko_count'],
      'erreur' => ''
    ];
  }

  /**
   * Liste nom_projet/status (ok/oko/ko) du journal d'un job batch.
   *
   * @return array<int|string, mixed>
   * @author     Laurent HADJADJ <laurent_h@me.com>
   * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 or later (AGPL-3.0-or-later).
   */
  public function selectBatchExecutionJournalNomProjetAndStatus(string $job_id): array
  {
    $sql = "SELECT nom_projet, job_id,
              CASE
                WHEN code = 200 THEN 'ok'
                WHEN code = 202 THEN 'oko'
                ELSE 'ko'
              END AS status
            FROM ma_moulinette.batch_execution_journal
            WHERE job_id = :job_id
            ORDER BY nom_projet ASC";

    $conn = $this->getEntityManager()->getConnection();

    try {
      $stmt = $conn->prepare(preg_replace(self::$removeReturnLine, " ", $sql));
      $stmt->bindValue(self::$jobId, $job_id);
      $exec = $stmt->executeQuery()->fetchAllAssociative();
    } catch (\Throwable $e) {
      return $this->handleDatabaseException($e);
    }

    return [
      'code' => 200,
      'liste' => $exec,
      'erreur' => ''
    ];
  }

  /**
   * Compte-rendu d'exécution pour un projet précis d'un job batch.
   *
   * @param array<string, mixed> $map
   *
   * @return array<int|string, mixed>
   * @author     Laurent HADJADJ <laurent_h@me.com>
   * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 or later (AGPL-3.0-or-later).
   */
  public function selectBatchExecutionJournalByJob(array $map): array
  {
    $sql = "SELECT compte_rendu
            FROM ma_moulinette.batch_execution_journal
            WHERE job_id = :job_id
              AND nom_projet = :nom_projet";

    $conn = $this->getEntityManager()->getConnection();

    try {
      $stmt = $conn->prepare(preg_replace(self::$removeReturnLine, " ", $sql));
      $stmt->bindValue(self::$jobId, $map['job_id']);
      $stmt->bindValue(':nom_projet', $map['nom_projet']);
      $exec = $stmt->executeQuery()->fetchAllAssociative();
    } catch (\Throwable $e) {
      return $this->handleDatabaseException($e);
    }

    return [
      'code' => 200,
      'journal' => $exec,
      'erreur' => ''
    ];
  }
}
