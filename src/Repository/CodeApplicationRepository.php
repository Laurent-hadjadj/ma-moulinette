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

use App\Entity\CodeApplication;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * [Description CodeApplicationRepository]
 *
 * @extends ServiceEntityRepository<CodeApplication>
 *
 * @author     Laurent HADJADJ <laurent_h@me.com>
 * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
 */
class CodeApplicationRepository extends ServiceEntityRepository
{
    private static string $noDataBase = 'La connexion à la base de données a échoué.';

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, CodeApplication::class);
    }

    /**
     * [Description for handleDatabaseException]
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
     * [Description for findByMavenKey]
     *
     * @param string $mavenKey
     *
     * @return CodeApplication|null
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    public function findByMavenKey(string $mavenKey): ?CodeApplication
    {
        return $this->findOneBy(['mavenKey' => $mavenKey]);
    }

    /**
     * [Description for listeProjetsAvecCode]
     *
     * Tous les projets de liste_projet (rafraîchie périodiquement depuis l'API
     * SonarQube), avec leur code applicatif s'il a été saisi (LEFT JOIN, jointure
     * par maven_key côté application - pas de FK, cf. CodeApplication). Un projet
     * sans code saisi apparaît quand même, avec code_app = null.
     *
     * @return array{code: 200, liste: array<int, array{maven_key: string, name: string, tags: array<int, string>, code_app: string|null}>, erreur: string}|array{code: 500, erreur: string}|array{code: 23505, erreur: string}
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    public function listeProjetsAvecCode(): array
    {
        $sql = <<<SQL
            SELECT lp.maven_key, lp.name, lp.tags, ca.code_app
            FROM ma_moulinette.liste_projet lp
            LEFT JOIN ma_moulinette.code_application ca ON ca.maven_key = lp.maven_key
            ORDER BY lp.name ASC
            SQL;

        try {
            $rows = $this->getEntityManager()->getConnection()
                ->executeQuery($sql)
                ->fetchAllAssociative();
        } catch (\Throwable $e) {
            return $this->handleDatabaseException($e);
        }

        $liste = array_map(static fn(array $r) => [
            'maven_key' => $r['maven_key'],
            'name'      => $r['name'],
            'tags'      => json_decode((string) $r['tags'], true) ?: [],
            'code_app'  => $r['code_app'],
        ], $rows);

        return ['code' => 200, 'liste' => $liste, 'erreur' => ''];
    }

    /**
     * [Description for listeTousLesCodes]
     *
     * Tous les codes applicatifs non vides, pour la régénération du fichier JSON
     * de tags métier (CodeApplicationJsonExporter), lu par app:sonar:update-tags.
     *
     * @return array{code: 200, liste: array<int, array<string, mixed>>, erreur: string}|array{code: 500, erreur: string}|array{code: 23505, erreur: string}
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    public function listeTousLesCodes(): array
    {
        try {
            $rows = $this->getEntityManager()->getConnection()->fetchAllAssociative(
                "SELECT maven_key, code_app FROM ma_moulinette.code_application WHERE code_app IS NOT NULL AND code_app != '' ORDER BY maven_key ASC"
            );
        } catch (\Throwable $e) {
            return $this->handleDatabaseException($e);
        }

        return ['code' => 200, 'liste' => $rows, 'erreur' => ''];
    }

    /**
     * [Description for upsertCodeApp]
     *
     * Insère ou met à jour le code applicatif d'un projet. `codeApp` vide/null
     * efface le code existant (le projet repasse sans tag métier).
     *
     * @param string $mavenKey
     * @param string|null $codeApp
     * @param string $modifiePar
     *
     * @return array{code: 200, erreur: string}|array{code: 500, erreur: string}|array{code: 23505, erreur: string}
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    public function upsertCodeApp(string $mavenKey, ?string $codeApp, string $modifiePar): array
    {
        $sql = <<<SQL
            INSERT INTO ma_moulinette.code_application (maven_key, code_app, modifie_par, date_modification)
            VALUES (:maven_key, :code_app, :modifie_par, CURRENT_TIMESTAMP(0))
            ON CONFLICT (maven_key) DO UPDATE SET
                code_app = EXCLUDED.code_app,
                modifie_par = EXCLUDED.modifie_par,
                date_modification = EXCLUDED.date_modification
            SQL;

        try {
            $this->getEntityManager()->getConnection()->executeStatement($sql, [
                'maven_key'   => $mavenKey,
                'code_app'    => $codeApp,
                'modifie_par' => $modifiePar,
            ]);
        } catch (\Throwable $e) {
            return $this->handleDatabaseException($e);
        }

        return ['code' => 200, 'erreur' => ''];
    }
}
