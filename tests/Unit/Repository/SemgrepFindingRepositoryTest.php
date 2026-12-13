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

use App\Entity\SemgrepFinding;
use App\Repository\SemgrepFindingRepository;
use Doctrine\DBAL\{Connection, Result};
use Doctrine\DBAL\Exception\{ConnectionException, UniqueConstraintViolationException};
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\Persistence\ManagerRegistry;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;

/**
 * Tests Unit pour SemgrepFindingRepository::listFalsePositivesForScan().
 */
#[AllowMockObjectsWithoutExpectations]
class SemgrepFindingRepositoryTest extends TestCase
{
    /**
     * @param array<int, array<string, mixed>>|\Throwable $rowsOrException
     */
    private function buildRepo(array|\Throwable $rowsOrException): SemgrepFindingRepository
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
        $em->method('getClassMetadata')->willReturn(new ClassMetadata(SemgrepFinding::class));

        $registry = $this->createStub(ManagerRegistry::class);
        $registry->method('getManagerForClass')->willReturn($em);

        return new SemgrepFindingRepository($registry);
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

    public function testListFalsePositivesForScanReturnsEmptyArrayWhenNone(): void
    {
        $repo = $this->buildRepo([]);

        $this->assertSame(['code' => 200, 'liste' => [], 'erreur' => ''], $repo->listFalsePositivesForScan(1));
    }

    public function testListFalsePositivesForScanReturnsRuleFileCommentAuthorAndDate(): void
    {
        $repo = $this->buildRepo([
            [
                'file_path' => 'src/Foo.java', 'line_start' => 10, 'line_end' => 12,
                'comment' => 'Faux positif confirmé en revue', 'marked_by' => 'laurent',
                'marked_at' => '2026-12-05 14:30:00+01', 'rule_reference' => 'SEC-001', 'rule_family' => 'SEC',
            ],
        ]);

        $result = $repo->listFalsePositivesForScan(1);

        $this->assertSame(200, $result['code']);
        $liste = $result['liste'];
        $this->assertCount(1, $liste);
        $this->assertSame('SEC-001', $liste[0]['rule_reference']);
        $this->assertSame('laurent', $liste[0]['marked_by']);
        $this->assertSame('Faux positif confirmé en revue', $liste[0]['comment']);
        $this->assertSame('2026-12-05 14:30:00+01', $liste[0]['marked_at']);
    }

    public function testListFalsePositivesForScanReturnsErrorOnDatabaseException(): void
    {
        $repo = $this->buildRepo(new \RuntimeException('boom'));

        $result = $repo->listFalsePositivesForScan(1);

        $this->assertSame(500, $result['code']);
        $this->assertSame('boom', $result['erreur']);
    }

    public function testSetFalsePositiveReturnsUpdatedTrueWhenRowAffected(): void
    {
        $connection = $this->createStub(Connection::class);
        $connection->method('executeStatement')->willReturn(1);

        $repo = $this->buildRepoWithConnection($connection);

        $result = $repo->setFalsePositive(1, 10, true, 'Faux positif confirmé', 'laurent', 'tests');

        $this->assertSame(['code' => 200, 'erreur' => '', 'updated' => true], $result);
    }

    public function testSetFalsePositiveReturnsUpdatedFalseWhenNoRowAffected(): void
    {
        $connection = $this->createStub(Connection::class);
        $connection->method('executeStatement')->willReturn(0);

        $repo = $this->buildRepoWithConnection($connection);

        $result = $repo->setFalsePositive(999, 10, false, null, 'laurent', null);

        $this->assertSame(['code' => 200, 'erreur' => '', 'updated' => false], $result);
    }

    public function testSetFalsePositiveReturnsErrorOnDatabaseException(): void
    {
        $connection = $this->createStub(Connection::class);
        $connection->method('executeStatement')->willThrowException(new \RuntimeException('boom'));

        $repo = $this->buildRepoWithConnection($connection);

        $result = $repo->setFalsePositive(1, 10, true, 'commentaire', 'laurent', 'tests');

        $this->assertSame(500, $result['code']);
        $this->assertSame('boom', $result['erreur']);
    }

    public function testSetFalsePositiveBulkReturnsNbUpdatedZeroWhenNoFindingIds(): void
    {
        $repo = $this->buildRepo([]);

        $this->assertSame(['code' => 200, 'erreur' => '', 'nb_updated' => 0], $repo->setFalsePositiveBulk([], 10, true, 'commentaire', 'laurent', 'tests'));
    }

    public function testSetFalsePositiveBulkReturnsNbUpdatedOnSuccess(): void
    {
        $connection = $this->createStub(Connection::class);
        $connection->method('executeStatement')->willReturn(3);

        $repo = $this->buildRepoWithConnection($connection);

        $result = $repo->setFalsePositiveBulk([1, 2, 3], 10, true, 'commentaire', 'laurent', 'tests');

        $this->assertSame(['code' => 200, 'erreur' => '', 'nb_updated' => 3], $result);
    }

    public function testSetFalsePositiveBulkReturnsErrorOnDatabaseException(): void
    {
        $connection = $this->createStub(Connection::class);
        $connection->method('executeStatement')->willThrowException(new \RuntimeException('boom'));

        $repo = $this->buildRepoWithConnection($connection);

        $result = $repo->setFalsePositiveBulk([1, 2], 10, true, 'commentaire', 'laurent', 'tests');

        $this->assertSame(500, $result['code']);
        $this->assertSame('boom', $result['erreur']);
    }

    private function buildRepoWithConnection(Connection $connection): SemgrepFindingRepository
    {
        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('getConnection')->willReturn($connection);
        $em->method('getClassMetadata')->willReturn(new ClassMetadata(SemgrepFinding::class));

        $registry = $this->createStub(ManagerRegistry::class);
        $registry->method('getManagerForClass')->willReturn($em);

        return new SemgrepFindingRepository($registry);
    }
}
