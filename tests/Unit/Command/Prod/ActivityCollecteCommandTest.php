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

namespace App\Tests\Unit\Command\Prod;

use App\Command\Prod\ActivityCollecteCommand;
use App\Repository\ActivityRepository;
use App\Service\ActivityReportService;
use App\Service\ClientService;
use App\Service\CronSupervision\CronSupervisionGuard;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;

/**
 * [Description ActivityCollecteCommandTest]
 * Jusqu'au 24/11/2026, cette commande n'avait aucun test Unit  — ce fichier couvre uniquement le
 * câblage de CronSupervisionGuard, pas l'ensemble de la logique métier (fenêtres de rattrapage,
 * pagination SonarQube, etc.), hors périmètre.
 *
 * @author     Laurent HADJADJ <laurent_h@me.com>
 * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
 */
#[AllowMockObjectsWithoutExpectations]
class ActivityCollecteCommandTest extends TestCase
{
    /** @var ActivityRepository&\PHPUnit\Framework\MockObject\MockObject */
    private $activityRepository;
    /** @var ActivityReportService&\PHPUnit\Framework\MockObject\MockObject */
    private $activityReportService;
    /** @var EntityManagerInterface&\PHPUnit\Framework\MockObject\MockObject */
    private $em;
    /** @var ClientService&\PHPUnit\Framework\MockObject\MockObject */
    private $client;
    /** @var LoggerInterface&\PHPUnit\Framework\MockObject\MockObject */
    private $logger;
    /** @var ParameterBagInterface&\PHPUnit\Framework\MockObject\MockObject */
    private $params;
    /** @var CronSupervisionGuard&\PHPUnit\Framework\MockObject\MockObject */
    private $cronGuard;

    protected function setUp(): void
    {
        $this->activityRepository    = $this->createMock(ActivityRepository::class);
        $this->activityReportService = $this->createMock(ActivityReportService::class);
        $this->em                    = $this->createMock(EntityManagerInterface::class);
        $this->client                = $this->createMock(ClientService::class);
        $this->logger                = $this->createMock(LoggerInterface::class);
        $this->params                = $this->createMock(ParameterBagInterface::class);
        $this->cronGuard             = $this->createMock(CronSupervisionGuard::class);
        $this->cronGuard->method('guard')->willReturn(true);
    }

    private function buildCommand(CronSupervisionGuard $cronGuard): ActivityCollecteCommand
    {
        return new ActivityCollecteCommand(
            $this->activityRepository,
            $this->activityReportService,
            $this->em,
            $this->client,
            $this->logger,
            $this->params,
            $cronGuard,
        );
    }

    public function testGuardDisabledSkipsExecutionEntirely(): void
    {
        $disabledGuard = $this->createMock(CronSupervisionGuard::class);
        $disabledGuard->method('guard')->willReturn(false);

        $this->activityRepository->expects($this->never())->method('dernierDate');
        $this->client->expects($this->never())->method('httpActivity');

        $tester = new CommandTester($this->buildCommand($disabledGuard));
        $exit   = $tester->execute(['--dry-run' => true]);

        $this->assertSame(0, $exit);
    }

    public function testGuardEnabledAllowsExecutionDryRun(): void
    {
        $this->activityRepository->method('dernierDate')->willReturn(['liste' => []]);

        $tester = new CommandTester($this->buildCommand($this->cronGuard));
        $exit   = $tester->execute(['--dry-run' => true, '--init-days' => 1]);

        $this->assertSame(0, $exit);
        $this->assertStringContainsString('dry-run', $tester->getDisplay());
    }
}
