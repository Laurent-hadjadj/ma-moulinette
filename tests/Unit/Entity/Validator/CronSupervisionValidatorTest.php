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

namespace App\Tests\Unit\Entity\Validator;

use App\Entity\CronSupervision;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Validator\ConstraintViolation;

/**
 * [Description CronSupervisionValidatorTest]
 * @author     Laurent HADJADJ <laurent_h@me.com>
 * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
 */
class CronSupervisionValidatorTest extends KernelTestCase
{
    private static string $commandName = 'app:dependency-check:process';
    private static string $modifiePar = 'laurent.hadjadj@ma-moulinette.fr';
    private static string $dateModification = '2026-11-24 10:00:00+01';
    private static string $dateEnregistrement = '2026-11-24 09:00:00+01';

    private function getEntity(): CronSupervision
    {
        return (new CronSupervision())
            ->setCommandName(self::$commandName)
            ->setActif(true)
            ->setModifiePar(self::$modifiePar)
            ->setDateModification(new \DateTime(self::$dateModification))
            ->setDateEnregistrement(new \DateTimeImmutable(self::$dateEnregistrement));
    }

    public function assertHasErrors(CronSupervision $entity, int $number = 0): void
    {
        self::bootKernel();
        $container = static::getContainer();
        $errors = $container->get('validator')->validate($entity);
        $messages = [];
        /** @var ConstraintViolation $error */
        foreach ($errors as $error) {
            $messages[] = $error->getPropertyPath() . ' => ' . $error->getMessage();
        }
        $this->assertCount($number, $errors, implode(', ', $messages));
    }

    public function testValidEntity(): void
    {
        $this->assertHasErrors($this->getEntity(), 0);
    }

    public function testInvalidBlankCommandName(): void
    {
        $this->assertHasErrors($this->getEntity()->setCommandName(''), 1);
    }

    public function testValidBlankModifiePar(): void
    {
        // modifiePar est nullable, sans contrainte NotBlank - une commande
        // jamais basculée manuellement n'a pas d'auteur.
        $this->assertHasErrors($this->getEntity()->setModifiePar(null), 0);
    }

    public function testInvalidTooLongFields(): void
    {
        $this->assertHasErrors($this->getEntity()->setCommandName(str_repeat('a', 129)), 1);
        $this->assertHasErrors($this->getEntity()->setModifiePar(str_repeat('a', 256)), 1);
    }

    public function testCountAttribut(): void
    {
        $entity = $this->getEntity();
        $reflectionClass = new \ReflectionClass($entity);
        $nbAttributs = count($reflectionClass->getProperties());
        $this->assertEquals($nbAttributs, 6);
    }
}
