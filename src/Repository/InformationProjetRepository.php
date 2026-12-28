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

use App\Entity\InformationProjet;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<InformationProjet>
 */
class InformationProjetRepository extends ServiceEntityRepository
{
  private static string $removeReturnLine = "/\s+/u";
  private static string $mavenKey = ':maven_key';
  private static string $noDataBase = 'La connexion à la base de données a échoué.';

  public function __construct(ManagerRegistry $registry)
  {
    parent::__construct($registry, InformationProjet::class);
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
   * Vérifie si le projet existe.
   *
   * @param array<int|string, mixed> $map
   *
   * @return array<int|string, mixed>
   * @author     Laurent HADJADJ <laurent_h@me.com>
   * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 or later (AGPL-3.0-or-later).
   */
  public function selectInformationProjetIsValide(array $map): array
  {
    $sql = "SELECT *
            FROM ma_moulinette.information_projet
            WHERE maven_key=:maven_key LIMIT 1";
    try {
      $stmt = $this->getEntityManager()->getConnection()->prepare(preg_replace(self::$removeReturnLine, " ", $sql));
      $stmt->bindValue(self::$mavenKey, $map['maven_key']);
      $isValide = $stmt->executeQuery()->fetchAllAssociative();
      /** j'ai pas trouvé de projet */
      if (!$isValide) {
        return ['code' => 404, 'erreur' => "Je n'ai pas trouvé le projet dans la base de données."];
      }
    } catch (\Throwable $e) {
      return $this->handleDatabaseException($e);
    }
    return ['code' => 200, 'is_valide' => $isValide[0], 'erreur' => ''];
  }

  /**
   * Retourne la liste des versions pour un projet.
   *
   * @param array<int|string, mixed> $map
   *
   * @return array<int|string, mixed>
   * @author     Laurent HADJADJ <laurent_h@me.com>
   * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 or later (AGPL-3.0-or-later).
   */
  public function selectInformationProjetVersion(array $map): array
  {
    // Colonnes `date_analyse`/`type_analyse` côté DB, aliasées en 'date'/'type' pour préserver
    // les clés attendues par les callers (ApiPeintureController, BatchCollecteHotspot*Controller,
    // BatchCollecteOwaspController).
    $sql = "SELECT maven_key, analyse_key, project_version as version, date_analyse AS date,
                    type_analyse AS type, version_sonar, version_release_sonar, version_snapshot_sonar, version_autre_sonar
            FROM ma_moulinette.information_projet
            WHERE maven_key = :maven_key";
    try {
      $stmt = $this->getEntityManager()->getConnection()->prepare(preg_replace(self::$removeReturnLine, " ", $sql));
      $stmt->bindValue(self::$mavenKey, $map['maven_key']);
      $data = $stmt->executeQuery()->fetchAssociative();
    } catch (\Throwable $e) {
      return $this->handleDatabaseException($e);
    }
    return ['code' => 200, 'info' => $data, 'erreur' => ''];
  }

  /**
   * Liste des maven_key ayant au moins une ligne dans information_projet —
   * table toujours peuplée en premier par n'importe quelle collecte
   * (interactive ou batch), avant tout autre indicateur. Sert de signal
   * "projet déjà collecté au moins une fois" pour le sélecteur de la page
   * Projet (pastille) : une seule requête groupée, pas de N+1 par projet.
   *
   * @return array<int|string, mixed>
   * @author     Laurent HADJADJ <laurent_h@me.com>
   * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 or later (AGPL-3.0-or-later).
   */
  public function selectAllMavenKeys(): array
  {
    $sql = "SELECT DISTINCT maven_key
            FROM ma_moulinette.information_projet";
    try {
      $stmt = $this->getEntityManager()->getConnection()->prepare(preg_replace(self::$removeReturnLine, " ", $sql));
      $data = $stmt->executeQuery()->fetchFirstColumn();
    } catch (\Throwable $e) {
      return $this->handleDatabaseException($e);
    }
    return ['code' => 200, 'liste' => $data, 'erreur' => ''];
  }

  /**
   * On supprime les informations sur le projet
   *
   * @param array<int|string, mixed> $map
   *
   * @return array<int|string, mixed>
   * @author     Laurent HADJADJ <laurent_h@me.com>
   * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 or later (AGPL-3.0-or-later).
   */
  public function deleteInformationProjetMavenKey(array $map): array
  {
    $sql = "DELETE
            FROM ma_moulinette.information_projet
            WHERE maven_key=:maven_key";
    try {
      $this->getEntityManager()->getConnection()->beginTransaction();
      $stmt = $this->getEntityManager()->getConnection()->prepare(preg_replace(self::$removeReturnLine, " ", $sql));
      $stmt->bindValue(self::$mavenKey, $map['maven_key']);
      $stmt->executeStatement();
      $this->getEntityManager()->getConnection()->commit();
    } catch (\Throwable $e) {
      $this->getEntityManager()->getConnection()->rollBack();
      return $this->handleDatabaseException($e);
    }
    return ['code' => 200, 'erreur' => ''];
  }

  /**
   * Insère/à jour les informations générales d'un projet.
   *
   * @param array<int|string, mixed> $map
   *
   * @return array<int|string, mixed>
   * @author     Laurent HADJADJ <laurent_h@me.com>
   * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 or later (AGPL-3.0-or-later).
   */
  public function insertInformationProjet(array $map): array
  {
    // Colonnes date_analyse/type_analyse ; placeholders :date/:type conservés (les callers
    // passent $map['date']/$map['type']).
    $sql = "INSERT INTO ma_moulinette.information_projet
              (maven_key, analyse_key, date_analyse, project_version, type_analyse, version_sonar, version_release_sonar, version_snapshot_sonar, version_autre_sonar, mode_collecte, utilisateur_collecte, date_enregistrement)
            VALUES
              (:maven_key, :analyse_key, :date, :project_version, :type, :version_sonar, :version_release_sonar, :version_snapshot_sonar, :version_autre_sonar,:mode_collecte, :utilisateur_collecte, :date_enregistrement)";
    try {
      $this->getEntityManager()->getConnection()->beginTransaction();
      $stmt = $this->getEntityManager()->getConnection()->prepare(preg_replace(self::$removeReturnLine, " ", $sql));
      $stmt->bindValue(self::$mavenKey, $map['maven_key']);
      $stmt->bindValue(':analyse_key', $map['analyse_key']);
      $stmt->bindValue(':date', $map['date']);
      $stmt->bindValue(':project_version', $map['project_version']);
      $stmt->bindValue(':type', $map['type']);
      $stmt->bindValue(':version_sonar', $map['version_sonar']);
      $stmt->bindValue(':version_release_sonar', $map['version_release_sonar']);
      $stmt->bindValue(':version_snapshot_sonar', $map['version_snapshot_sonar']);
      $stmt->bindValue(':version_autre_sonar', $map['version_autre_sonar']);
      $stmt->bindValue(':mode_collecte', $map['mode_collecte']);
      $stmt->bindValue(':utilisateur_collecte', $map['utilisateur_collecte']);
      /** on formate la date avant de l'enregistrer */
      $stmt->bindValue(':date_enregistrement', $map['date_enregistrement']->format('Y-m-d H:i:sO'));
      $stmt->executeStatement();
      $this->getEntityManager()->getConnection()->commit();
    } catch (\Throwable $e) {
      $this->getEntityManager()->getConnection()->rollBack();
      return $this->handleDatabaseException($e);
    }

    return ['code' => 200, 'erreur' =>  ''];
  }
}
