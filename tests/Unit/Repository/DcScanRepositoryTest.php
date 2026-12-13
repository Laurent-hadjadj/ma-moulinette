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

declare(strict_types=1);

namespace App\Tests\Unit\Repository;

use App\Entity\DcScan;
use App\Repository\DcScanRepository;
use Doctrine\DBAL\{Connection, Result};
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\Persistence\ManagerRegistry;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;

/**
 * MODIF 2026-05-08 : tests Unit pour DcScanRepository.
 * Couvre listLatestPerProject + handleDatabaseException.
 */
#[AllowMockObjectsWithoutExpectations]
class DcScanRepositoryTest extends TestCase
{
    /**
     * @param array<int, array<string, mixed>>|\Throwable $rowsOrException
     */
    private function buildRepo(array|\Throwable $rowsOrException): DcScanRepository
    {
        $connection = $this->createStub(Connection::class);

        if ($rowsOrException instanceof \Throwable) {
            $connection->method('executeQuery')->willThrowException($rowsOrException);
        } else {
            $result = $this->createStub(Result::class);
            $result->method('fetchAllAssociative')->willReturn($rowsOrException);
            $connection->method('executeQuery')->willReturn($result);
        }

        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('getConnection')->willReturn($connection);
        $em->method('getClassMetadata')->willReturn(new ClassMetadata(DcScan::class));

        $registry = $this->createStub(ManagerRegistry::class);
        $registry->method('getManagerForClass')->willReturn($em);

        return new DcScanRepository($registry);
    }

    public function testHandleDatabaseExceptionFallsBackToGenericMessage(): void
    {
        $repo = $this->buildRepo([]);
        $exception = new \RuntimeException('boom');

        $result = $repo->handleDatabaseException($exception);

        $this->assertSame(500, $result['code']);
        $this->assertSame('boom', $result['erreur']);
    }

    public function testListLatestPerProjectReturnsMappedRows(): void
    {
        $repo = $this->buildRepo([
            [
                'id' => '42',
                'maven_key' => 'fr.ma-moulinette:ma-moulinette',
                'project_group' => 'fr.ma-moulinette',
                'project_artifact' => 'ma-moulinette',
                'project_version' => '1.0.0',
                'scan_date' => '2026-05-08 12:00:00',
                'dep_count_total' => '120',
                'dep_count_vulnerable' => '15',
                'cve_count_total' => '42',
                'cve_count_critical' => '3',
                'cve_count_high' => '12',
                'cve_count_medium' => '20',
                'cve_count_low' => '7',
            ],
        ]);

        $result = $repo->listLatestPerProject();

        $this->assertSame(200, $result['code']);
        $this->assertSame('', $result['erreur']);
        $this->assertCount(1, $result['liste']);
        $this->assertSame(42, $result['liste'][0]['id']);
        $this->assertSame('fr.ma-moulinette:ma-moulinette', $result['liste'][0]['maven_key']);
        $this->assertSame('1.0.0', $result['liste'][0]['project_version']);
        $this->assertSame('2026-05-08 12:00:00', $result['liste'][0]['scan_date']->format('Y-m-d H:i:s'));
        $this->assertSame(120, $result['liste'][0]['dep_count_total']);
        $this->assertSame(3, $result['liste'][0]['cve_count_critical']);
        $this->assertSame(12, $result['liste'][0]['cve_count_high']);
    }

    public function testListLatestPerProjectReturnsEmptyListWhenNoData(): void
    {
        $repo = $this->buildRepo([]);

        $this->assertSame(['code' => 200, 'liste' => [], 'erreur' => ''], $repo->listLatestPerProject());
    }

    public function testListLatestPerProjectCastsCountersToInt(): void
    {
        // PG renvoie tout en string ; on verifie le cast en (int).
        $repo = $this->buildRepo([
            [
                'id' => '1',
                'maven_key' => 'k',
                'project_group' => 'g',
                'project_artifact' => 'a',
                'project_version' => 'v',
                'scan_date' => '2026-01-01 00:00:00',
                'dep_count_total' => '0',
                'dep_count_vulnerable' => '0',
                'cve_count_total' => '0',
                'cve_count_critical' => '0',
                'cve_count_high' => '0',
                'cve_count_medium' => '0',
                'cve_count_low' => '0',
            ],
        ]);

        $result = $repo->listLatestPerProject();
        assert(array_key_exists('liste', $result));
        // PG renvoie des chaines ('1', '0'...) ; assertSame (strict) distingue int de string, donc
        // vérifie bien le cast (int) cote repository, pas seulement la valeur.
        $this->assertSame(1, $result['liste'][0]['id']);
        $this->assertSame(0, $result['liste'][0]['dep_count_total']);
        $this->assertSame(0, $result['liste'][0]['cve_count_critical']);
    }

    public function testListLatestPerProjectReturnsErrorOnDatabaseException(): void
    {
        $repo = $this->buildRepo(new \RuntimeException('db fail'));

        $result = $repo->listLatestPerProject();

        $this->assertSame(500, $result['code']);
        $this->assertSame('db fail', $result['erreur']);
    }

    /* ============ aggregateSeverityByDay ============
     * MODIF 2026-05-11 : tests Unit. */

    public function testAggregateSeverityByDayReturnsMappedRows(): void
    {
        $repo = $this->buildRepo([
            ['day' => '2026-05-09', 'critical' => '3', 'high' => '8', 'medium' => '12', 'low' => '5'],
            ['day' => '2026-05-10', 'critical' => '5', 'high' => '10', 'medium' => '15', 'low' => '7'],
        ]);

        $result = $repo->aggregateSeverityByDay();

        $this->assertSame(200, $result['code']);
        $this->assertSame('', $result['erreur']);
        $this->assertCount(2, $result['liste']);
        $this->assertSame('2026-05-09', $result['liste'][0]['day']);
        $this->assertSame(3, $result['liste'][0]['critical']);
        $this->assertSame(8, $result['liste'][0]['high']);
        $this->assertSame(5, $result['liste'][1]['critical']);
        $this->assertSame(7, $result['liste'][1]['low']);
    }

    public function testAggregateSeverityByDayReturnsEmptyListWhenScopeIsEmptyArray(): void
    {
        $repo = $this->buildRepo([]);

        $result = $repo->aggregateSeverityByDay(30, []);

        $this->assertSame(['code' => 200, 'liste' => [], 'erreur' => ''], $result);
    }

    public function testAggregateSeverityByDayReturnsEmptyListWhenNoData(): void
    {
        $repo = $this->buildRepo([]);

        $result = $repo->aggregateSeverityByDay();

        $this->assertSame(200, $result['code']);
        $this->assertSame([], $result['liste']);
    }

    public function testAggregateSeverityByDayReturnsErrorOnDatabaseException(): void
    {
        $repo = $this->buildRepo(new \RuntimeException('boom'));

        $result = $repo->aggregateSeverityByDay();

        $this->assertSame(500, $result['code']);
        $this->assertSame('boom', $result['erreur']);
    }

    /* ============ findLatestSocleByMavenKeys ============
     * MODIF 2026-12-03 : colonne "Socle" de /statistiques/projet. */

    public function testFindLatestSocleByMavenKeysReturnsEmptyArrayOnEmptyInput(): void
    {
        $repo = $this->buildRepo([]);

        $this->assertSame([], $repo->findLatestSocleByMavenKeys([]));
    }

    public function testFindLatestSocleByMavenKeysReturnsMapKeyedByMavenKey(): void
    {
        $repo = $this->buildRepo([
            ['maven_key' => 'fr.ma-moulinette:app-a', 'parent_label' => 'java-config', 'parent_version' => '4.2.13-RELEASE'],
            ['maven_key' => 'fr.ma-moulinette:app-b', 'parent_label' => 'springboot-config', 'parent_version' => '3.5.0-RELEASE'],
        ]);

        $result = $repo->findLatestSocleByMavenKeys(['fr.ma-moulinette:app-a', 'fr.ma-moulinette:app-b']);

        $this->assertSame([
            'fr.ma-moulinette:app-a' => ['parent_label' => 'java-config', 'parent_version' => '4.2.13-RELEASE'],
            'fr.ma-moulinette:app-b' => ['parent_label' => 'springboot-config', 'parent_version' => '3.5.0-RELEASE'],
        ], $result);
    }

    public function testFindLatestSocleByMavenKeysReturnsEmptyArrayOnDatabaseException(): void
    {
        $repo = $this->buildRepo(new \RuntimeException('boom'));

        $this->assertSame([], $repo->findLatestSocleByMavenKeys(['fr.ma-moulinette:app-a']));
    }

    /* ============ findLatestVulnCountsByMavenKeys ============
     * MODIF 2026-12-11 : colonnes CRITICAL/HIGH/MEDIUM/LOW de /statistiques/projet. */

    public function testFindLatestVulnCountsByMavenKeysReturnsEmptyArrayOnEmptyInput(): void
    {
        $repo = $this->buildRepo([]);

        $this->assertSame([], $repo->findLatestVulnCountsByMavenKeys([]));
    }

    public function testFindLatestVulnCountsByMavenKeysReturnsMapKeyedByMavenKey(): void
    {
        $repo = $this->buildRepo([
            ['maven_key' => 'fr.ma-moulinette:app-a', 'cve_count_critical' => '2', 'cve_count_high' => '5', 'cve_count_medium' => '0', 'cve_count_low' => '1'],
        ]);

        $result = $repo->findLatestVulnCountsByMavenKeys(['fr.ma-moulinette:app-a']);

        $this->assertSame([
            'fr.ma-moulinette:app-a' => ['critical' => 2, 'high' => 5, 'medium' => 0, 'low' => 1],
        ], $result);
    }

    public function testFindLatestVulnCountsByMavenKeysReturnsEmptyArrayOnDatabaseException(): void
    {
        $repo = $this->buildRepo(new \RuntimeException('boom'));

        $this->assertSame([], $repo->findLatestVulnCountsByMavenKeys(['fr.ma-moulinette:app-a']));
    }

    /**
     * ============ findArchetypeScansBatch ============
     * MODIF 2026-05-13 : tests early-return.
     * Le path SQL/QueryBuilder demande un test d'integration dédié (vraie BDD)
     * car mocker createQueryBuilder + Query::getResult est fragile. */

    public function testFindArchetypeScansBatchReturnsEmptyMapOnEmptyInput(): void
    {
        $repo = $this->buildRepo([]);

        $this->assertSame([], $repo->findArchetypeScansBatch([]));
    }

    public function testFindArchetypeScansBatchSkipsInvalidPairsWhenAllInvalid(): void
    {
        // Toutes les paires sans label ou sans version filtrées -> tableau utile vide
        // -> pas de SQL execute -> retour [] (vérifie le filtrage défensif).
        $repo = $this->buildRepo([]);

        $result = $repo->findArchetypeScansBatch([
            ['label' => '', 'version' => '1.0.0'],
            ['label' => 'foo', 'version' => ''],
            ['label' => null, 'version' => '1.0.0'],
            ['version' => '1.0.0'], // label manquant
            ['label' => 'foo'],     // version manquante
        ]);

        $this->assertSame([], $result);
    }
}
