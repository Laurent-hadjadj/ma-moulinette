<?php

/*
 *  Ma-Moulinette
 *  --------------
 *  Copyright (c) 2015-2026.
 *  Laurent HADJADJ <laurent_h@me.com>.
 *  Licensed under the GNU AGPL 3.0 or later (AGPL-3.0-or-later).
 *  ---
 *  Vous pouvez obtenir une copie de la licence à l'adresse suivante :
 *  https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\DataFixtures;

use App\Entity\Actuator;
use App\Entity\ActuatorInfo;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ObjectManager;

/**
 * Contrat ActuatorInfoKernelTest :
 *  - testActuatorInfoFindOneBy : findOneBy actuator = 5 (id du parent attendu).
 *  - testActuatorInfoCount     : findAll = 4.
 *
 * setval conditionnel : ActuatorFixtures s'exécute avant (ordre alphabétique) et
 * insère déjà 4 Actuators (ids 1-4) sur un doctrine:fixtures:load complet ; un
 * reset inconditionnel provoquerait une collision PK sur l'id=1. On ne reset la
 * séquence que si la table actuator est vide (contexte isolé d'un seul test).
 */

class ActuatorInfoFixtures extends Fixture
{
    public function load(ObjectManager $manager): void
    {
        if ($manager instanceof EntityManagerInterface) {
            $connection = $manager->getConnection();
            if ($connection->getDatabasePlatform() instanceof PostgreSQLPlatform) {
                $existingCount = (int) $connection->fetchOne('SELECT COUNT(*) FROM ma_moulinette.actuator');
                if ($existingCount === 0) {
                    $connection->executeStatement("SELECT setval('ma_moulinette.actuator_id_seq', 1, false);");
                }
            }
        }

        $now = new \DateTimeImmutable('2026-01-01 00:00:00');
        $actuators = [];

        for ($i = 1; $i <= 5; $i++) {
            $suffix = sprintf('%02d', $i);
            $actuator = new Actuator();
            $actuator->setMavenKey('fr.ma-moulinette:actuator-info-app' . $i);
            $actuator->setNomApplication('Application Info ' . $suffix);
            $actuator->setUrl('https://app-info' . $i . '.ma-moulinette.fr/actuator');
            $actuator->setActuatorUser('actuator-info-user-' . $i);
            $actuator->setActuatorPassword('actuator-info-password-' . $i);
            $actuator->setPersonne('Responsable Info ' . $suffix);
            $actuator->setDateEnregistrement($now);
            $manager->persist($actuator);
            $actuators[$i] = $actuator;
        }

        // 4 ActuatorInfos : liens vers les Actuators d'id 1, 2, 3 et 5.
        $infoSpecs = [
            1 => ['Version application 01', 'app.version'],
            2 => ['Version application 02', 'app.version'],
            3 => ['Version application 03', 'app.version'],
            5 => ['Version application 05', 'app.version'],
        ];

        foreach ($infoSpecs as $actuatorIndex => [$desc, $cle]) {
            $info = new ActuatorInfo();
            $info->setActuatorInfoDescription($desc);
            $info->setActuatorInfoCle($cle);
            $actuators[$actuatorIndex]->addActuatorInfo($info);
            $manager->persist($info);
        }

        $manager->flush();
    }
}
