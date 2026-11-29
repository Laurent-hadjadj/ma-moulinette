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

namespace App\Tests\Unit\Entity\Case;

use App\Entity\CronSupervision;
use PHPUnit\Framework\TestCase;

/**
 * [Description CronSupervisionCaseTest]
 * @author     Laurent HADJADJ <laurent_h@me.com>
 * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
 */
class CronSupervisionCaseTest extends TestCase
{
    private CronSupervision $cronSupervision;

    private static string $commandName = 'app:dependency-check:process';
    private static bool $actif = true;
    private static string $modifiePar = 'laurent.hadjadj@ma-moulinette.fr';
    private static string $dateModification = '2026-11-24 10:00:00+01';
    private static string $dateEnregistrement = '2026-11-24 09:00:00+01';

    private function getEntity(): CronSupervision
    {
        return (new CronSupervision())
            ->setCommandName(self::$commandName)
            ->setActif(self::$actif)
            ->setModifiePar(self::$modifiePar)
            ->setDateModification(new \DateTime(self::$dateModification))
            ->setDateEnregistrement(new \DateTimeImmutable(self::$dateEnregistrement));
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->cronSupervision = $this->getEntity();
    }

    public function testSettingAndGettingId(): void
    {
        $reflection = new \ReflectionProperty(CronSupervision::class, 'id');
        $reflection->setValue($this->cronSupervision, 1);
        $this->assertEquals(1, $this->cronSupervision->getId());
    }

    public function testSettingAndGettingCommandName(): void
    {
        $this->cronSupervision->setCommandName(self::$commandName);
        $this->assertEquals(self::$commandName, $this->cronSupervision->getCommandName());
    }

    public function testSettingAndGettingActif(): void
    {
        $this->cronSupervision->setActif(false);
        $this->assertFalse($this->cronSupervision->isActif());

        $this->cronSupervision->setActif(true);
        $this->assertTrue($this->cronSupervision->isActif());
    }

    public function testActifDefaultsToTrue(): void
    {
        // Absence de ligne = actif (fail-open) - même valeur par défaut
        // sur une entité fraîchement construite, cohérent avec ce comportement.
        $entity = new CronSupervision();
        $this->assertTrue($entity->isActif());
    }

    public function testSettingAndGettingModifiePar(): void
    {
        $this->cronSupervision->setModifiePar(self::$modifiePar);
        $this->assertEquals(self::$modifiePar, $this->cronSupervision->getModifiePar());
    }

    public function testSettingAndGettingNullModifiePar(): void
    {
        $this->cronSupervision->setModifiePar(null);
        $this->assertNull($this->cronSupervision->getModifiePar());
    }

    public function testSettingAndGettingDateModification(): void
    {
        $newDate = new \DateTime(self::$dateModification);
        $this->cronSupervision->setDateModification($newDate);
        $this->assertEquals($newDate, $this->cronSupervision->getDateModification());
    }

    public function testSettingAndGettingNullDateModification(): void
    {
        $this->cronSupervision->setDateModification(null);
        $this->assertNull($this->cronSupervision->getDateModification());
    }

    public function testSettingAndGettingDateEnregistrement(): void
    {
        $newDate = new \DateTimeImmutable(self::$dateEnregistrement);
        $this->cronSupervision->setDateEnregistrement($newDate);
        $this->assertEquals($newDate, $this->cronSupervision->getDateEnregistrement());
    }

    public function testConstructorSetsDateEnregistrementToNow(): void
    {
        $before = new \DateTimeImmutable();
        $entity = new CronSupervision();
        $after = new \DateTimeImmutable();

        $this->assertGreaterThanOrEqual($before, $entity->getDateEnregistrement());
        $this->assertLessThanOrEqual($after, $entity->getDateEnregistrement());
    }

    public function testCountAttribut(): void
    {
        $reflectionClass = new \ReflectionClass(new CronSupervision());
        $this->assertEquals(6, count($reflectionClass->getProperties()));
    }
}
