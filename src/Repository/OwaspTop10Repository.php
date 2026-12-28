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

use App\Entity\OwaspTop10;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<OwaspTop10>
 */
class OwaspTop10Repository extends ServiceEntityRepository
{
  private static string $removeReturnLine = "/\s+/u";
  private static string $noDataBase = 'La connexion à la base de données a échoué.';

  public function __construct(ManagerRegistry $registry)
  {
    parent::__construct($registry, OwaspTop10::class);
  }

  /**
   * Convertit une exception DBAL en réponse {code, erreur} homogène.
   *
   * @param \Throwable $e
   *
   * @return array<int|string, mixed>
   * @author     Laurent HADJADJ <laurent_h@me.com>
   * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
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
   * Référentiel OWASP Top 10 complet pour une version donnée.
   *
   * @param array<string, mixed> $map  attend `referential_version`
   *
   * @return array<int|string, mixed>
   * @author     Laurent HADJADJ <laurent_h@me.com>
   * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 or later (AGPL-3.0-or-later).
   */
  public function selectOwaspTop10Referential(array $map): array
  {
    $sql = "SELECT *
            FROM ma_moulinette.owasp_top10
            WHERE year = :referential_version
            ORDER BY id";
    try {
      $stmt = $this->getEntityManager()->getConnection()->prepare(preg_replace(self::$removeReturnLine, " ", $sql));
      $stmt->bindValue(':referential_version', $map['referential_version']);
      $liste = $stmt->executeQuery()->fetchAllAssociative();
    } catch (\Throwable $e) {
      return $this->handleDatabaseException($e);
    }
    return ['code' => 200, 'liste' => $liste, 'erreur' => ''];
  }

  /**
   * Détail d'une menace OWASP Top 10 par son identifiant.
   *
   * @param array<string, mixed> $map  attend `menace`
   *
   * @return array<int|string, mixed>
   * @author     Laurent HADJADJ <laurent_h@me.com>
   * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 or later (AGPL-3.0-or-later).
   */
  public function selectOwaspTop10Details(array $map): array
  {
    $sql = "SELECT *
            FROM ma_moulinette.owasp_top10
            WHERE id = :menace";
    try {
      $stmt = $this->getEntityManager()->getConnection()->prepare(preg_replace(self::$removeReturnLine, " ", $sql));
      $stmt->bindValue(':menace', $map['menace']);
      $details = $stmt->executeQuery()->fetchAllAssociative();
    } catch (\Throwable $e) {
      return $this->handleDatabaseException($e);
    }
    return ['code' => 200, 'details' => $details, 'erreur' => ''];
  }
}
