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

namespace App\Tests\Integration\Repository;

use App\Entity\CronSupervision;
use App\Repository\CronSupervisionRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

class CronSupervisionRepositoryTest extends KernelTestCase
{
    private EntityManagerInterface $em;
    private CronSupervisionRepository $repo;

    protected function setUp(): void
    {
        self::bootKernel();
        $container = static::getContainer();
        $this->em = $container->get(EntityManagerInterface::class);
        $this->repo = $this->em->getRepository(CronSupervision::class);

        $this->em->getConnection()->executeStatement('DELETE FROM ma_moulinette.cron_supervision');
    }

    public function testFindByCommandNameReturnsNullWhenNotFound(): void
    {
        $this->assertNull($this->repo->findByCommandName('app:inexistante:commande'));
    }

    public function testFindByCommandNameReturnsEntity(): void
    {
        $row = (new CronSupervision())->setCommandName('app:dependency-check:process')->setActif(false);
        $this->em->persist($row);
        $this->em->flush();

        $found = $this->repo->findByCommandName('app:dependency-check:process');

        $this->assertNotNull($found);
        $this->assertSame($row->getId(), $found->getId());
        $this->assertFalse($found->isActif());
    }

    public function testCommandNameIsUniqueInDatabase(): void
    {
        $row1 = (new CronSupervision())->setCommandName('app:zap:process')->setActif(true);
        $this->em->persist($row1);
        $this->em->flush();

        $this->expectException(\Doctrine\DBAL\Exception\UniqueConstraintViolationException::class);

        $row2 = (new CronSupervision())->setCommandName('app:zap:process')->setActif(false);
        $this->em->persist($row2);
        $this->em->flush();
    }

    public function testUpdateActifAndModifiePar(): void
    {
        $row = (new CronSupervision())->setCommandName('app:npm-audit:purge')->setActif(true);
        $this->em->persist($row);
        $this->em->flush();

        $row->setActif(false);
        $row->setModifiePar('admin@ma-moulinette.fr');
        $row->setDateModification(new \DateTime());
        $this->em->flush();
        $this->em->clear();

        $reloaded = $this->repo->findByCommandName('app:npm-audit:purge');
        $this->assertNotNull($reloaded);
        $this->assertFalse($reloaded->isActif());
        $this->assertSame('admin@ma-moulinette.fr', $reloaded->getModifiePar());
        $this->assertNotNull($reloaded->getDateModification());
    }

    protected function tearDown(): void
    {
        parent::tearDown();

        $container = static::getContainer();
        $entityManager = $container->get(EntityManagerInterface::class);
        $entityManager->close();
    }
}
