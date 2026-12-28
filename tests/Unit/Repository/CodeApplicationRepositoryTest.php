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

use App\Entity\CodeApplication;
use App\Repository\CodeApplicationRepository;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\{ConnectionException, UniqueConstraintViolationException};
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\Persistence\ManagerRegistry;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;

/**
 * Couvre handleDatabaseException. Les méthodes SQL brut (listeProjetsAvecCode,
 * listeTousLesCodes, upsertCodeApp) et findByMavenKey (ORM) sont couvertes par
 * les tests d'intégration (même convention que NpmVulnerabilityRepositoryTest).
 */
#[AllowMockObjectsWithoutExpectations]
class CodeApplicationRepositoryTest extends TestCase
{
    private CodeApplicationRepository $repo;

    protected function setUp(): void
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $connection = $this->createMock(Connection::class);
        $em->method('getClassMetadata')->willReturn(new ClassMetadata(CodeApplication::class));
        $em->method('getConnection')->willReturn($connection);

        $registry = $this->createMock(ManagerRegistry::class);
        $registry->method('getManagerForClass')->willReturn($em);

        $this->repo = new CodeApplicationRepository($registry);
    }

    public function testHandleDatabaseExceptionGenericMessage(): void
    {
        $result = $this->repo->handleDatabaseException(new \RuntimeException('boom'));
        $this->assertSame(500, $result['code']);
        $this->assertSame('boom', $result['erreur']);
    }

    public function testHandleDatabaseExceptionConnection(): void
    {
        $exception = new class('SQLSTATE[08006]') extends ConnectionException {
            public function __construct(string $message) { \Exception::__construct($message); }
        };
        $result = $this->repo->handleDatabaseException($exception);
        $this->assertSame(500, $result['code']);
        $this->assertStringContainsString('connexion', $result['erreur']);
    }

    public function testHandleDatabaseExceptionUniqueReturnsCustomCode(): void
    {
        $exception = new class('dup') extends UniqueConstraintViolationException {
            public function __construct(string $message) { \Exception::__construct($message); }
        };
        $result = $this->repo->handleDatabaseException($exception);
        $this->assertSame(23505, $result['code']);
        $this->assertSame('Les informations existent déjà.', $result['erreur']);
    }
}
