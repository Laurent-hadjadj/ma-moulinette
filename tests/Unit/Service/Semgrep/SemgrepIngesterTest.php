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

namespace App\Tests\Unit\Service\Semgrep;

use App\Entity\SemgrepRule;
use App\Repository\SemgrepRuleRepository;
use App\Service\Semgrep\{SemgrepIngester, SemgrepReportDecodeResult};
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[AllowMockObjectsWithoutExpectations]
class SemgrepIngesterTest extends TestCase
{
    /** @var EntityManagerInterface&\PHPUnit\Framework\MockObject\MockObject */
    private $em;
    /** @var SemgrepRuleRepository&\PHPUnit\Framework\MockObject\MockObject */
    private $ruleRepo;
    /** @var LoggerInterface&\PHPUnit\Framework\MockObject\MockObject */
    private $logger;

    private SemgrepIngester $ingester;

    /** @var object[] */
    private array $persisted = [];

    protected function setUp(): void
    {
        $this->em       = $this->createMock(EntityManagerInterface::class);
        $this->ruleRepo = $this->createMock(SemgrepRuleRepository::class);
        $this->logger   = $this->createMock(LoggerInterface::class);

        $this->persisted = [];
        $this->em->method('persist')->willReturnCallback(function (object $entity) {
            $this->persisted[] = $entity;
            if ($entity instanceof \App\Entity\SemgrepScan) {
                // simule l'auto-increment de l'id après flush()
                (new \ReflectionProperty($entity, 'id'))->setValue($entity, 1);
            }
        });

        $this->ingester = new SemgrepIngester($this->em, $this->ruleRepo, $this->logger);
    }

    /**
     * @return array<string, mixed>
     */
    private function buildResult(string $ruleReference, ?string $ruleSeverity): array
    {
        return [
            'check_id' => 'community-' . $ruleReference,
            'path'     => 'Foo.java',
            'start'    => ['line' => 10],
            'end'      => ['line' => 12],
            'extra'    => [
                'message'  => 'message',
                'severity' => 'ERROR',
                'metadata' => [
                    'rule-reference'     => $ruleReference,
                    'rule-family'  => 'SEC',
                    'rule-severity' => $ruleSeverity,
                ],
            ],
        ];
    }

    public function testCountsFindingsBySeverite(): void
    {
        $this->ruleRepo->method('findByRuleReference')->willReturn(null);

        $decoded = new SemgrepReportDecodeResult(
            results: [
                $this->buildResult('SEC-001', 'Critical'),
                $this->buildResult('SEC-002', 'Major'),
                $this->buildResult('SEC-003', 'Minor'),
                $this->buildResult('SEC-004', null),
            ],
            semgrepVersion: '1.188.0',
            nbRulesErrored: 0,
            decodedSize: 1024,
        );

        $scan = $this->ingester->ingest($decoded, 'fr.ma-moulinette', 'ma-moulinette', '1.0.0', 'laurent');

        $this->assertSame(4, $scan->getNbFindingsTotal());
        $this->assertSame(1, $scan->getNbFindingsCritical());
        $this->assertSame(1, $scan->getNbFindingsMajor());
        $this->assertSame(1, $scan->getNbFindingsMinor());
        $this->assertSame('1.188.0', $scan->getSemgrepVersion());
    }

    public function testReusesExistingRuleInsteadOfCreatingDuplicate(): void
    {
        $existingRule = (new SemgrepRule())->setRuleReference('SEC-001')->setCheckId('community-SEC-001');
        $this->ruleRepo->method('findByRuleReference')->willReturn($existingRule);

        $decoded = new SemgrepReportDecodeResult(
            results: [$this->buildResult('SEC-001', 'Critical'), $this->buildResult('SEC-001', 'Critical')],
            semgrepVersion: null,
            nbRulesErrored: 0,
            decodedSize: 512,
        );

        $this->ingester->ingest($decoded, 'fr.ma-moulinette', 'ma-moulinette', '1.0.0', 'laurent');

        $rulesPersisted = array_filter($this->persisted, static fn($e) => $e instanceof SemgrepRule);
        $this->assertCount(0, $rulesPersisted, 'La règle existante ne doit jamais être re-persistée');
    }

    public function testCreatesNewRuleWhenUnknown(): void
    {
        $this->ruleRepo->method('findByRuleReference')->willReturn(null);

        $decoded = new SemgrepReportDecodeResult(
            results: [$this->buildResult('SEC-001', 'Critical')],
            semgrepVersion: null,
            nbRulesErrored: 0,
            decodedSize: 512,
        );

        $this->ingester->ingest($decoded, 'fr.ma-moulinette', 'ma-moulinette', '1.0.0', 'laurent');

        $rulesPersisted = array_values(array_filter($this->persisted, static fn($e) => $e instanceof SemgrepRule));
        $this->assertCount(1, $rulesPersisted);
        $this->assertSame('SEC-001', $rulesPersisted[0]->getRuleReference());
    }

    public function testFallsBackToGenericFamilleMetadataKey(): void
    {
        $this->ruleRepo->method('findByRuleReference')->willReturn(null);

        $result = [
            'check_id' => 'php-commun-eval-usage',
            'path'     => 'Foo.php',
            'start'    => ['line' => 10],
            'end'      => ['line' => 12],
            'extra'    => [
                'message'  => 'message',
                'severity' => 'ERROR',
                'metadata' => ['famille' => 'commun'],
            ],
        ];

        $decoded = new SemgrepReportDecodeResult(
            results: [$result],
            semgrepVersion: null,
            nbRulesErrored: 0,
            decodedSize: 512,
        );

        $this->ingester->ingest($decoded, 'fr.ma-moulinette', 'ma-moulinette', '1.0.0', 'laurent');

        $rulesPersisted = array_values(array_filter($this->persisted, static fn($e) => $e instanceof SemgrepRule));
        $this->assertCount(1, $rulesPersisted);
        $this->assertSame('commun', $rulesPersisted[0]->getRuleFamily());
    }

    public function testPropagatesNbRulesErroredFromDecodedResult(): void
    {
        $this->ruleRepo->method('findByRuleReference')->willReturn(null);

        $decoded = new SemgrepReportDecodeResult(
            results: [$this->buildResult('SEC-001', 'Critical')],
            semgrepVersion: null,
            nbRulesErrored: 5,
            decodedSize: 512,
        );

        $scan = $this->ingester->ingest($decoded, 'fr.ma-moulinette', 'ma-moulinette', '1.0.0', 'laurent');

        $this->assertSame(5, $scan->getNbRulesErrored());
    }

    public function testPropagatesNbRulesCheckedFromDecodedResult(): void
    {
        $this->ruleRepo->method('findByRuleReference')->willReturn(null);

        $decoded = new SemgrepReportDecodeResult(
            results: [$this->buildResult('SEC-001', 'Critical')],
            semgrepVersion: null,
            nbRulesErrored: 0,
            decodedSize: 512,
            nbRulesChecked: 553,
        );

        $scan = $this->ingester->ingest($decoded, 'fr.ma-moulinette', 'ma-moulinette', '1.0.0', 'laurent');

        $this->assertSame(553, $scan->getNbRulesChecked());
    }

    public function testNbRulesCheckedIsNullWhenAbsentFromDecodedResult(): void
    {
        $this->ruleRepo->method('findByRuleReference')->willReturn(null);

        $decoded = new SemgrepReportDecodeResult(
            results: [$this->buildResult('SEC-001', 'Critical')],
            semgrepVersion: null,
            nbRulesErrored: 0,
            decodedSize: 512,
        );

        $scan = $this->ingester->ingest($decoded, 'fr.ma-moulinette', 'ma-moulinette', '1.0.0', 'laurent');

        $this->assertNull($scan->getNbRulesChecked());
    }

    public function testRollsBackOnFailure(): void
    {
        $this->ruleRepo->method('findByRuleReference')->willReturn(null);
        $this->em->expects($this->once())->method('rollback');
        $this->em->method('flush')->willThrowException(new \RuntimeException('boom'));

        $decoded = new SemgrepReportDecodeResult(
            results: [$this->buildResult('SEC-001', 'Critical')],
            semgrepVersion: null,
            nbRulesErrored: 0,
            decodedSize: 512,
        );

        $this->expectException(\RuntimeException::class);
        $this->ingester->ingest($decoded, 'fr.ma-moulinette', 'ma-moulinette', '1.0.0', 'laurent');
    }
}
