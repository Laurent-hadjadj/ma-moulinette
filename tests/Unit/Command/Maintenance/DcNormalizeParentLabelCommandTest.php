<?php

/*
 *  Ma-Moulinette
 *  --------------
 *  Copyright © 2015-2026
 *  Laurent HADJADJ <laurent_h@me.com>.
 *  Licensed under the GNU AGPL 3.0 or later (AGPL-3.0-or-later).
 *  ---
 *  Vous pouvez obtenir une copie de la licence à l'adresse suivante :
 *  https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Tests\Unit\Command\Maintenance;

use App\Command\Maintenance\DcNormalizeParentLabelCommand;
use App\Entity\DcScan;
use App\Repository\DcScanRepository;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * MODIF 2026-12-02 : tests Unit pour app:dc:normalize-parent-label (correction des lignes
 * dc_scan.parent_label encore au format "groupId:artifactId").
 */
#[AllowMockObjectsWithoutExpectations]
class DcNormalizeParentLabelCommandTest extends TestCase
{
    /** @var DcScanRepository&\PHPUnit\Framework\MockObject\MockObject */
    private $scanRepository;
    /** @var EntityManagerInterface&\PHPUnit\Framework\MockObject\MockObject */
    private $em;

    private CommandTester $tester;

    protected function setUp(): void
    {
        $this->scanRepository = $this->createMock(DcScanRepository::class);
        $this->em              = $this->createMock(EntityManagerInterface::class);

        $cmd = new DcNormalizeParentLabelCommand($this->scanRepository, $this->em);
        $this->tester = new CommandTester($cmd);
    }

    private function dirtyScan(string $mavenKey, string $parentLabel): DcScan
    {
        $scan = new DcScan();
        $scan->setMavenKey($mavenKey);
        $scan->setParentLabel($parentLabel);
        return $scan;
    }

    public function testReturnsSuccessWithoutWritingWhenNothingToFix(): void
    {
        $this->scanRepository->method('findAllWithColonInParentLabel')->willReturn([]);
        $this->em->expects($this->never())->method('flush');

        $exit = $this->tester->execute([]);

        $this->assertSame(Command::SUCCESS, $exit);
        $this->assertStringContainsString('Aucune ligne', $this->tester->getDisplay());
    }

    public function testNormalizesDirtyLabelsAndFlushes(): void
    {
        $scanJavaConfig = $this->dirtyScan('fr.acme:java-config', 'fr.acme:java-config');
        $scanSpringboot = $this->dirtyScan('fr.acme-interne:springboot-fam-config', 'fr.acme-interne:springboot-fam-config');
        $this->scanRepository->method('findAllWithColonInParentLabel')->willReturn([$scanJavaConfig, $scanSpringboot]);
        $this->em->expects($this->once())->method('flush');

        $exit = $this->tester->execute([]);

        $this->assertSame(Command::SUCCESS, $exit);
        $this->assertSame('java-config', $scanJavaConfig->getParentLabel());
        $this->assertSame('springboot-fam-config', $scanSpringboot->getParentLabel());
        $this->assertStringContainsString('2 ligne(s) corrigée(s)', $this->tester->getDisplay());
    }

    public function testDryRunDoesNotWriteAndLeavesLabelsUntouched(): void
    {
        $scan = $this->dirtyScan('fr.acme:java-config', 'fr.acme:java-config');
        $this->scanRepository->method('findAllWithColonInParentLabel')->willReturn([$scan]);
        $this->em->expects($this->never())->method('flush');

        $exit = $this->tester->execute(['--dry-run' => true]);

        $this->assertSame(Command::SUCCESS, $exit);
        $this->assertSame('fr.acme:java-config', $scan->getParentLabel());
        $this->assertStringContainsString('DRY-RUN', $this->tester->getDisplay());
        $this->assertStringContainsString('"fr.acme:java-config" -> "java-config"', $this->tester->getDisplay());
    }
}
