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

namespace App\Tests\Unit\Service\CronSupervision;

use App\Entity\CronSupervision;
use App\Repository\CronSupervisionRepository;
use App\Service\CronSupervision\CronSupervisionGuard;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * [Description CronSupervisionGuardTest]
 *
 * @author     Laurent HADJADJ <laurent_h@me.com>
 * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
 */
#[AllowMockObjectsWithoutExpectations]
class CronSupervisionGuardTest extends TestCase
{
    /** @var CronSupervisionRepository&\PHPUnit\Framework\MockObject\MockObject */
    private $repository;
    /** @var LoggerInterface&\PHPUnit\Framework\MockObject\MockObject */
    private $logger;
    private string $projectDir;

    protected function setUp(): void
    {
        $this->repository = $this->createMock(CronSupervisionRepository::class);
        $this->logger      = $this->createMock(LoggerInterface::class);
        $this->projectDir  = sys_get_temp_dir() . '/cron-supervision-guard-test-' . uniqid();
    }

    protected function tearDown(): void
    {
        $healthDir = $this->projectDir . '/var/health';
        if (is_dir($healthDir)) {
            foreach (glob($healthDir . '/*.txt') ?: [] as $file) {
                unlink($file);
            }
            rmdir($healthDir);
            rmdir($this->projectDir . '/var');
            rmdir($this->projectDir);
        }
    }

    private function buildGuard(): CronSupervisionGuard
    {
        return new CronSupervisionGuard($this->repository, $this->projectDir);
    }

    public function testGuardReturnsTrueWhenNoRowExists(): void
    {
        $this->repository->method('findByCommandName')->willReturn(null);
        $this->logger->expects($this->never())->method('notice');

        $result = $this->buildGuard()->guard('app:dependency-check:process', $this->logger);

        $this->assertTrue($result);
    }

    public function testGuardReturnsTrueWhenRowIsActive(): void
    {
        $row = (new CronSupervision())->setCommandName('app:zap:process')->setActif(true);
        $this->repository->method('findByCommandName')->willReturn($row);
        $this->logger->expects($this->never())->method('notice');

        $result = $this->buildGuard()->guard('app:zap:process', $this->logger);

        $this->assertTrue($result);
    }

    public function testGuardReturnsFalseAndLogsWhenRowIsInactive(): void
    {
        $row = (new CronSupervision())->setCommandName('app:npm-audit:purge')->setActif(false);
        $this->repository->method('findByCommandName')->willReturn($row);
        $this->logger->expects($this->once())
            ->method('notice')
            ->with(
                $this->stringContains('désactivée'),
                $this->callback(fn(array $context): bool => $context['command'] === 'app:npm-audit:purge')
            );

        $result = $this->buildGuard()->guard('app:npm-audit:purge', $this->logger);

        $this->assertFalse($result);
    }

    public function testGuardWritesHeartbeatFileEvenWhenDisabled(): void
    {
        $row = (new CronSupervision())->setCommandName('app:activity:collecte')->setActif(false);
        $this->repository->method('findByCommandName')->willReturn($row);

        $this->buildGuard()->guard('app:activity:collecte', $this->logger);

        $path = $this->projectDir . '/var/health/app-activity-collecte.txt';
        $this->assertFileExists($path);
        $content = trim((string) file_get_contents($path));
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $content);
    }

    public function testGuardWritesHeartbeatFileWithSanitizedName(): void
    {
        $this->repository->method('findByCommandName')->willReturn(null);

        $this->buildGuard()->guard('app:dependency-check:process', $this->logger);

        $this->assertFileExists($this->projectDir . '/var/health/app-dependency-check-process.txt');
    }

    public function testSanitizeReplacesColonsWithHyphens(): void
    {
        $this->assertSame(
            'app-dependency-check-process',
            CronSupervisionGuard::sanitize('app:dependency-check:process')
        );
    }

    public function testLastRunReturnsSentinelWhenFileAbsent(): void
    {
        $result = $this->buildGuard()->lastRun('app:activity:collecte');

        $this->assertSame('1980-01-01 00:00:00', $result->format('Y-m-d H:i:s'));
    }

    public function testLastRunReadsHeartbeatWrittenByPing(): void
    {
        $this->repository->method('findByCommandName')->willReturn(null);
        $this->buildGuard()->guard('app:activity:collecte', $this->logger);

        $result = $this->buildGuard()->lastRun('app:activity:collecte');

        $now = new \DateTimeImmutable();
        $this->assertLessThanOrEqual(5, abs($now->getTimestamp() - $result->getTimestamp()));
    }
}
