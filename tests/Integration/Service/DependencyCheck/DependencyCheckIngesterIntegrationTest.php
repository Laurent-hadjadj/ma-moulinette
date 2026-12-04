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

namespace App\Tests\Integration\Service\DependencyCheck;

use App\Entity\{DcCve, DcDependency, DcFinding, DcProcessingQueue, DcScan};
use App\Service\DependencyCheck\DependencyCheckIngester;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Ulid;

/**
 * MODIF 2026-05-08 : test Integration end-to-end de l'Ingester avec le sample reel 3 MB de production.
 *
 * Valide :
 *  - parsing du vrai format DC v1.1
 *  - dedup CVE/dep dans une vraie transaction Doctrine
 *  - compteurs scan corrects (vs. l'analyse manuelle markdown)
 *  - Idempotence : 2eme ingest du meme rapport -> meme scan
 *
 */
class DependencyCheckIngesterIntegrationTest extends KernelTestCase
{
    private EntityManagerInterface $em;
    private DependencyCheckIngester $ingester;

    protected function setUp(): void
    {
        self::bootKernel();
        $container = self::getContainer();
        $this->em = $container->get(EntityManagerInterface::class);
        $this->ingester = $container->get(DependencyCheckIngester::class);

        // Cleanup tables DC pour isolation
        $this->em->getConnection()->executeStatement('DELETE FROM ma_moulinette.dc_finding');
        $this->em->getConnection()->executeStatement('DELETE FROM ma_moulinette.dc_scan');
        $this->em->getConnection()->executeStatement('DELETE FROM ma_moulinette.dc_dependency');
        $this->em->getConnection()->executeStatement('DELETE FROM ma_moulinette.dc_cve');
        $this->em->getConnection()->executeStatement('DELETE FROM ma_moulinette.dc_processing_queue');
    }

    public function testIngestRealSamplePopulatesExpectedCounts(): void
    {
        $samplePath = __DIR__ . '/../../../../tests/Fixtures/dc-json/2048-1.0-SNAPSHOT.json';
        if (!file_exists($samplePath)) {
            $this->markTestSkipped('Sample 2048-1.0-SNAPSHOT.json absent dans /tests/Fixtures/dc-json/');
        }

        $queue = $this->insertQueueFromSample($samplePath);

        $scan = $this->ingester->ingest($queue);
        $this->em->clear();

        // Recharge depuis la BDD
        $scan = $this->em->getRepository(DcScan::class)->find($scan->getId());

        $this->assertSame('de.merv:2048', $scan->getMavenKey());
        $this->assertSame('1.0-SNAPSHOT', $scan->getProjectVersion());
        $this->assertSame('12.2.0', $scan->getEngineVersion());

        // Comptages attendus pour le sample réel
        $this->assertSame(35, $scan->getDepCountTotal());
        $this->assertSame(6, $scan->getDepCountVulnerable());
        $this->assertSame(18, $scan->getCveCountTotal());

        // Repartition par severity
        $this->assertGreaterThan(0, $scan->getCveCountCritical());
        $this->assertGreaterThan(0, $scan->getCveCountHigh());
        $this->assertGreaterThan(0, $scan->getCveCountMedium());

        // Tables peuplées correctement
        $this->assertSame(6, (int) $this->em->getConnection()
            ->executeQuery('SELECT COUNT(*) FROM ma_moulinette.dc_dependency')->fetchOne());
        $this->assertSame(18, (int) $this->em->getConnection()
            ->executeQuery('SELECT COUNT(*) FROM ma_moulinette.dc_finding')->fetchOne());

        // Sanity check : 4 sévérités distinctes présentes en CVE
        $severities = $this->em->getConnection()
            ->executeQuery("SELECT DISTINCT severity FROM ma_moulinette.dc_cve ORDER BY severity")
            ->fetchFirstColumn();
        $this->assertContains('CRITICAL', $severities);
        $this->assertContains('HIGH', $severities);
        $this->assertContains('MEDIUM', $severities);
    }

    public function testIngestSampleTwiceIsIdempotent(): void
    {
        $samplePath = __DIR__ . '/../../../../tests/Fixtures/dc-json/2048-1.0-SNAPSHOT.json';
        if (!file_exists($samplePath)) {
            $this->markTestSkipped('Sample 2048-1.0-SNAPSHOT.json absent dans /tests/Fixtures/dc-json/');
        }

        // 1ere ingestion : le scan est crée
        $queue1 = $this->insertQueueFromSample($samplePath);
        $scan1 = $this->ingester->ingest($queue1);
        $scanId1 = $scan1->getId();

        // 2eme ingestion via une autre row queue mais meme contenu
        // -> meme (group, artifact, version, scan_date) -> idempotence
        $this->em->clear();
        $queue2 = $this->insertQueueFromSample($samplePath, distinct: true);
        $scan2 = $this->ingester->ingest($queue2);

        $this->assertSame($scanId1, $scan2->getId(), 'Le 2eme ingest doit retourner le meme scan');

        // 1 seul scan en BDD au final
        $this->assertSame(1, (int) $this->em->getConnection()
            ->executeQuery('SELECT COUNT(*) FROM ma_moulinette.dc_scan')->fetchOne());
    }

    /**
     * MODIF 2026-11-30 : régression - un 2e ingest idempotent (même groupe/
     * artefact/version/scan_date) qui apportait un socle (parent_label/
     * parent_version/archetype_version) absent du premier ingest le perdait
     * silencieusement : ingest() retournait le scan existant sans jamais
     * regarder les nouveaux champs de la queue.
     */
    public function testIngestTwiceWithNewParentMetadataSyncsOntoExistingScan(): void
    {
        $samplePath = __DIR__ . '/../../../../tests/Fixtures/dc-json/2048-1.0-SNAPSHOT.json';
        if (!file_exists($samplePath)) {
            $this->markTestSkipped('Sample 2048-1.0-SNAPSHOT.json absent dans /tests/Fixtures/dc-json/');
        }

        // 1ere ingestion : pas de socle fourni
        $queue1 = $this->insertQueueFromSample($samplePath);
        $scan1 = $this->ingester->ingest($queue1);
        $scanId1 = $scan1->getId();
        $this->assertNull($scan1->getParentLabel());

        // 2eme ingestion idempotente (meme contenu -> meme scan_date), mais
        // cette fois avec un socle renseigné dans la queue.
        $this->em->clear();
        $queue2 = $this->insertQueueFromSample(
            $samplePath,
            distinct: true,
            parentLabel: 'springboot-fam-config',
            parentVersion: '1.0.0',
            archetypeVersion: '2.0.0'
        );
        $scan2 = $this->ingester->ingest($queue2);

        $this->assertSame($scanId1, $scan2->getId(), 'Le 2eme ingest idempotent doit retourner le meme scan.');
        $this->assertSame('springboot-fam-config', $scan2->getParentLabel());
        $this->assertSame('1.0.0', $scan2->getParentVersion());
        $this->assertSame('2.0.0', $scan2->getArchetypeVersion());

        // Persisté réellement en base.
        $this->em->clear();
        $reloaded = $this->em->getRepository(DcScan::class)->find($scanId1);
        $this->assertSame('springboot-fam-config', $reloaded->getParentLabel());
        $this->assertSame('1.0.0', $reloaded->getParentVersion());
        $this->assertSame('2.0.0', $reloaded->getArchetypeVersion());

        // Toujours 1 seul scan en BDD (pas de doublon créé par la synchronisation).
        $this->assertSame(1, (int) $this->em->getConnection()
            ->executeQuery('SELECT COUNT(*) FROM ma_moulinette.dc_scan')->fetchOne());
    }

    /**
     * MODIF 2026-11-30 : une entrée de queue idempotente SANS socle ne doit jamais effacer un socle
     * déjà connu sur le scan existant (ex. CI qui oublierait temporairement les headers X-Parent-*).
     */
    public function testIngestTwiceWithoutParentMetadataKeepsExistingSocle(): void
    {
        $samplePath = __DIR__ . '/../../../../tests/Fixtures/dc-json/2048-1.0-SNAPSHOT.json';
        if (!file_exists($samplePath)) {
            $this->markTestSkipped('Sample 2048-1.0-SNAPSHOT.json absent dans /tests/Fixtures/dc-json/');
        }

        $queue1 = $this->insertQueueFromSample(
            $samplePath,
            parentLabel: 'springboot-fam-config',
            parentVersion: '1.0.0',
            archetypeVersion: '2.0.0'
        );
        $scan1 = $this->ingester->ingest($queue1);
        $scanId1 = $scan1->getId();

        $this->em->clear();
        $queue2 = $this->insertQueueFromSample($samplePath, distinct: true);
        $scan2 = $this->ingester->ingest($queue2);

        $this->assertSame($scanId1, $scan2->getId());
        $this->assertSame('springboot-fam-config', $scan2->getParentLabel(), 'Un socle déjà connu ne doit pas être effacé par une entrée sans header.');
        $this->assertSame('1.0.0', $scan2->getParentVersion());
        $this->assertSame('2.0.0', $scan2->getArchetypeVersion());
    }

    /**
     * Insère une row queue avec le payload du sample.
     */
    private function insertQueueFromSample(
        string $samplePath,
        bool $distinct = false,
        ?string $parentLabel = null,
        ?string $parentVersion = null,
        ?string $archetypeVersion = null,
    ): DcProcessingQueue {
        $jsonString = file_get_contents($samplePath);
        self::assertNotFalse($jsonString);
        $sha = hash('sha256', $jsonString);
        if ($distinct) {
            // Pour éviter UniqueViolation sur sha256 quand on en met 2
            $sha = hash('sha256', $jsonString . microtime());
        }

        $payloadGz = gzencode($jsonString, 6);
        self::assertNotFalse($payloadGz);

        $queue = (new DcProcessingQueue())
            ->setUlid((new Ulid())->toBase32())
            ->setPayloadGz($payloadGz)
            ->setPayloadSha256($sha)
            ->setPayloadSize(strlen($jsonString))
            ->setContentType(DcProcessingQueue::CONTENT_JSON)
            ->setProjectGroup('de.merv')
            ->setProjectArtifact('2048')
            ->setProjectVersion('1.0-SNAPSHOT')
            ->setParentLabel($parentLabel)
            ->setParentVersion($parentVersion)
            ->setArchetypeVersion($archetypeVersion);

        $this->em->persist($queue);
        $this->em->flush();
        return $queue;
    }
}
