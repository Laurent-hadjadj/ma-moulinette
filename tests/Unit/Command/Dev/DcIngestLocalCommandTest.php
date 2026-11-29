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

namespace App\Tests\Unit\Command\Dev;

use App\Command\Dev\DcIngestLocalCommand;
use App\Service\DependencyCheck\PayloadDecoder;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * MODIF 2026-05-21 : tests Unit de la garde env=dev et du comportement de base de DcIngestLocalCommand.
 *
 * MODIF 2026-11-24 : la commande délègue désormais entièrement à PayloadDecoder (plus de lecture JSON
 * dupliquée à la main) - nouveaux tests utilisant les vraies fixtures tar/zip de tests/Fixtures/
 * dc-archives/, exactement ce qui a laissé passer en production le bug de détection .tgz
 * (cf. PayloadDecoderTest) : aucun test local n'exerçait auparavant ce décodage.
 */
#[AllowMockObjectsWithoutExpectations]
class DcIngestLocalCommandTest extends TestCase
{
    private const FIXTURES_DIR = __DIR__ . '/../../../Fixtures/dc-archives';

    /** @var EntityManagerInterface&\PHPUnit\Framework\MockObject\MockObject */
    private $em;

    private PayloadDecoder $payloadDecoder;

    protected function setUp(): void
    {
        $this->em            = $this->createMock(EntityManagerInterface::class);
        $this->payloadDecoder = new PayloadDecoder();
    }

    public function testRefusedInProdEnv(): void
    {
        $cmd    = new DcIngestLocalCommand($this->em, $this->payloadDecoder, 'prod');
        $tester = new CommandTester($cmd);

        $exit = $tester->execute(['path' => '/tmp']);

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('dev', $tester->getDisplay());
    }

    public function testRefusedInTestEnv(): void
    {
        $cmd    = new DcIngestLocalCommand($this->em, $this->payloadDecoder, 'test');
        $tester = new CommandTester($cmd);

        $exit = $tester->execute(['path' => '/tmp']);

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('dev', $tester->getDisplay());
    }

    public function testPathNotFoundReturnsFailure(): void
    {
        $cmd    = new DcIngestLocalCommand($this->em, $this->payloadDecoder, 'dev');
        $tester = new CommandTester($cmd);

        $exit = $tester->execute(['path' => '/chemin/qui/nexiste/pas']);

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('introuvable', $tester->getDisplay());
    }

    public function testEmptyDirectoryReturnsSuccess(): void
    {
        // Dossier vide = aucun fichier trouvé → SUCCESS (warning)
        $tmpDir = sys_get_temp_dir() . '/dc_ingest_test_' . uniqid();
        mkdir($tmpDir);

        try {
            $cmd    = new DcIngestLocalCommand($this->em, $this->payloadDecoder, 'dev');
            $tester = new CommandTester($cmd);

            $exit = $tester->execute(['path' => $tmpDir]);

            $this->assertSame(0, $exit);
        } finally {
            rmdir($tmpDir);
        }
    }

    public function testIngestsRealTgzFile(): void
    {
        $this->em->expects(self::once())->method('persist');
        $this->em->expects(self::once())->method('flush');

        $cmd    = new DcIngestLocalCommand($this->em, $this->payloadDecoder, 'dev');
        $tester = new CommandTester($cmd);

        $exit = $tester->execute(['path' => self::FIXTURES_DIR . '/TetrisGame-1.1.0-RELEASE.tgz']);

        $this->assertSame(0, $exit);
        $this->assertStringContainsString('1 fichier(s) enqueue, 0 erreur(s).', $tester->getDisplay());
    }

    public function testIngestsRealZipFile(): void
    {
        $this->em->expects(self::once())->method('persist');
        $this->em->expects(self::once())->method('flush');

        $cmd    = new DcIngestLocalCommand($this->em, $this->payloadDecoder, 'dev');
        $tester = new CommandTester($cmd);

        $exit = $tester->execute(['path' => self::FIXTURES_DIR . '/TetrisGame-1.1.0-RELEASE.zip']);

        $this->assertSame(0, $exit);
        $this->assertStringContainsString('1 fichier(s) enqueue, 0 erreur(s).', $tester->getDisplay());
    }

    public function testFindsAllSupportedExtensionsInDirectory(): void
    {
        // Le dossier de fixtures contient 1 .tgz + 1 .zip → 2 enqueues.
        $this->em->expects(self::exactly(2))->method('persist');
        $this->em->expects(self::exactly(2))->method('flush');

        $cmd    = new DcIngestLocalCommand($this->em, $this->payloadDecoder, 'dev');
        $tester = new CommandTester($cmd);

        $exit = $tester->execute(['path' => self::FIXTURES_DIR]);

        $this->assertSame(0, $exit);
        $this->assertStringContainsString('2 fichier(s) enqueue, 0 erreur(s).', $tester->getDisplay());
    }
}
