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

declare(strict_types=1);

namespace App\Tests\Unit\Repository;

use App\Entity\SemgrepScan;
use App\Repository\SemgrepScanRepository;
use Doctrine\DBAL\{Connection, Result};
use Doctrine\DBAL\Exception\{ConnectionException, UniqueConstraintViolationException};
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\Persistence\ManagerRegistry;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;

/**
 * Tests Unit pour SemgrepScanRepository::listHistoryForProject() — même stratégie
 * (Connection/Result stubbés) que DcScanRepositoryTest.
 */
#[AllowMockObjectsWithoutExpectations]
class SemgrepScanRepositoryTest extends TestCase
{
    /**
     * @param array<int, array<string, mixed>>|\Throwable $rowsOrException
     */
    private function buildRepo(array|\Throwable $rowsOrException): SemgrepScanRepository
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
        $em->method('getClassMetadata')->willReturn(new ClassMetadata(SemgrepScan::class));

        $registry = $this->createStub(ManagerRegistry::class);
        $registry->method('getManagerForClass')->willReturn($em);

        return new SemgrepScanRepository($registry);
    }

    public function testHandleDatabaseExceptionFallsBackToGenericMessage(): void
    {
        $repo = $this->buildRepo([]);
        $exception = new \RuntimeException('boom');

        $result = $repo->handleDatabaseException($exception);

        $this->assertSame(500, $result['code']);
        $this->assertSame('boom', $result['erreur']);
    }

    public function testHandleDatabaseExceptionConnectionReturnsFriendlyMessage(): void
    {
        $repo = $this->buildRepo([]);
        $exception = new class('SQLSTATE[08006]') extends ConnectionException {
            public function __construct(string $message) { \Exception::__construct($message); }
        };

        $result = $repo->handleDatabaseException($exception);

        $this->assertSame(500, $result['code']);
        $this->assertStringContainsString('connexion', $result['erreur']);
    }

    public function testHandleDatabaseExceptionUniqueConstraintReturnsCustomCode(): void
    {
        $repo = $this->buildRepo([]);
        $exception = new class('dup') extends UniqueConstraintViolationException {
            public function __construct(string $message) { \Exception::__construct($message); }
        };

        $result = $repo->handleDatabaseException($exception);

        $this->assertSame(23505, $result['code']);
        $this->assertSame('Les informations existent déjà.', $result['erreur']);
    }

    public function testListHistoryForProjectReturnsEmptyArrayWhenNoData(): void
    {
        $repo = $this->buildRepo([]);

        $this->assertSame(['code' => 200, 'liste' => [], 'erreur' => ''], $repo->listHistoryForProject('fr.ma-moulinette', 'demo'));
    }

    public function testListHistoryForProjectMapsRowsChronologically(): void
    {
        $repo = $this->buildRepo([
            [
                'id' => '1', 'project_group' => 'fr.ma-moulinette', 'project_artifact' => 'demo',
                'project_version' => '1.0.0', 'scan_date' => '2026-12-01 08:00:00+01',
                'uploaded_by' => 'laurent', 'nb_rules_checked' => '553', 'nb_rules_errored' => '0',
                'nb_findings_critical' => '2', 'nb_findings_major' => '1', 'nb_findings_minor' => '0',
                'nb_findings_total' => '3',
            ],
            [
                'id' => '2', 'project_group' => 'fr.ma-moulinette', 'project_artifact' => 'demo',
                'project_version' => '1.1.0', 'scan_date' => '2026-12-05 09:00:00+01',
                'uploaded_by' => 'laurent', 'nb_rules_checked' => null, 'nb_rules_errored' => '2',
                'nb_findings_critical' => '0', 'nb_findings_major' => '1', 'nb_findings_minor' => '4',
                'nb_findings_total' => '5',
            ],
        ]);

        $result = $repo->listHistoryForProject('fr.ma-moulinette', 'demo');

        $this->assertSame(200, $result['code']);
        $this->assertSame('', $result['erreur']);
        $liste = $result['liste'];
        $this->assertCount(2, $liste);
        $this->assertSame(1, $liste[0]['id']);
        $this->assertSame('1.0.0', $liste[0]['project_version']);
        $this->assertInstanceOf(\DateTimeImmutable::class, $liste[0]['scan_date']);
        $this->assertSame(553, $liste[0]['nb_rules_checked']);
        $this->assertNull($liste[1]['nb_rules_checked']);
        $this->assertSame(2, $liste[1]['nb_rules_errored']);
        $this->assertSame(5, $liste[1]['nb_findings_total']);
    }

    public function testListHistoryForProjectReturnsErrorOnDatabaseException(): void
    {
        $repo = $this->buildRepo(new \RuntimeException('boom'));

        $result = $repo->listHistoryForProject('fr.ma-moulinette', 'demo');

        $this->assertSame(500, $result['code']);
        $this->assertSame('boom', $result['erreur']);
    }

    public function testListLatestPerProjectReturnsEmptyListWhenNoData(): void
    {
        $repo = $this->buildRepo([]);

        $this->assertSame(['code' => 200, 'liste' => [], 'erreur' => ''], $repo->listLatestPerProject());
    }

    public function testListLatestPerProjectReturnsErrorOnDatabaseException(): void
    {
        $repo = $this->buildRepo(new \RuntimeException('db fail'));

        $result = $repo->listLatestPerProject();

        $this->assertSame(500, $result['code']);
        $this->assertSame('db fail', $result['erreur']);
    }
}
