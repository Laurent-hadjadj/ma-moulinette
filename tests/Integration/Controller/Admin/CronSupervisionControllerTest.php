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

namespace App\Tests\Integration\Controller\Admin;

use App\Entity\{CronSupervision, Utilisateur};
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * [Description CronSupervisionControllerTest]
 */
class CronSupervisionControllerTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;

    private const MEL = 'emma.durand@ma-moulinette.fr';

    /** @var array<string, string> */
    private const HEADERS = [
        'HTTP_Origin'           => 'https://localhost',
        'HTTP_X_INTERNAL_FRONT' => 'front-app',
    ];

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->em     = static::getContainer()->get(EntityManagerInterface::class);

        $this->em->getConnection()->executeStatement('DELETE FROM ma_moulinette.cron_supervision');
    }

    /**
     * @param array<int, string> $roles
     */
    private function loginWithRoles(array $roles): Utilisateur
    {
        $user = $this->em->getRepository(Utilisateur::class)->findOneBy(['courriel' => self::MEL]);
        $this->assertNotNull($user, 'Fixtures Utilisateur doivent être chargées (emma.durand@ma-moulinette.fr).');

        $user->setRoles($roles);
        $this->em->flush();

        $this->client->loginUser($user);

        return $user;
    }

    public function testIndexDeniesRoleUtilisateur(): void
    {
        $this->loginWithRoles(['ROLE_UTILISATEUR']);

        $this->client->request('GET', '/admin/supervision-cron');

        $this->assertSame(403, $this->client->getResponse()->getStatusCode());
    }

    public function testIndexAllowsRoleSupervisionCron(): void
    {
        $this->loginWithRoles(['ROLE_SUPERVISION_CRON']);

        $this->client->request('GET', '/admin/supervision-cron');

        $this->assertSame(200, $this->client->getResponse()->getStatusCode());
    }

    public function testListDeniesRoleUtilisateur(): void
    {
        $this->loginWithRoles(['ROLE_UTILISATEUR']);

        $this->client->request('GET', '/api/secure/admin/supervision-cron/list', [], [], self::HEADERS);

        $this->assertSame(403, $this->client->getResponse()->getStatusCode());
    }

    /**
     * Note : var/health/ est un dossier réel (pas un répertoire de test
     * isolé) - une commande réellement exécutée sur cette même machine
     * (hors de ce test) peut donc légitimement apparaître "vert". On ne
     * fige donc pas le statut exact, seulement la forme de la réponse et
     * le fait que "actif" vaut true par défaut (fail-open, aucune ligne
     * cron_supervision après le DELETE de setUp()).
     */
    public function testListReturns12CommandsAllActiveByDefault(): void
    {
        $this->loginWithRoles(['ROLE_SUPERVISION_CRON']);

        $this->client->request('GET', '/api/secure/admin/supervision-cron/list', [], [], self::HEADERS);

        $this->assertSame(200, $this->client->getResponse()->getStatusCode());
        $payload = json_decode((string) $this->client->getResponse()->getContent(), true);
        $this->assertSame(200, $payload['code']);
        $this->assertCount(12, $payload['commandes']);
        foreach ($payload['commandes'] as $commande) {
            $this->assertTrue($commande['actif'], $commande['command'] . ' devrait être actif par défaut (fail-open).');
            $this->assertContains($commande['statut'], ['vert', 'gris']);
            $this->assertNotSame('', $commande['planification']);
            $this->assertNotSame('', $commande['derniere_execution']);
        }
    }

    public function testToggleDisablesCommandAndPersists(): void
    {
        $this->loginWithRoles(['ROLE_SUPERVISION_CRON']);

        $this->client->request(
            'POST',
            '/api/secure/admin/supervision-cron/toggle',
            [],
            [],
            self::HEADERS + ['CONTENT_TYPE' => 'application/json'],
            json_encode(['command' => 'app:dependency-check:process', 'actif' => false], JSON_THROW_ON_ERROR)
        );

        $this->assertSame(200, $this->client->getResponse()->getStatusCode());
        $payload = json_decode((string) $this->client->getResponse()->getContent(), true);
        $this->assertSame(200, $payload['code']);
        $this->assertFalse($payload['actif']);

        $this->em->clear();
        $row = $this->em->getRepository(CronSupervision::class)->findOneBy(['commandName' => 'app:dependency-check:process']);
        $this->assertNotNull($row);
        $this->assertFalse($row->isActif());
        $this->assertSame(self::MEL, $row->getModifiePar());
    }

    public function testToggleRejectsUnknownCommand(): void
    {
        $this->loginWithRoles(['ROLE_SUPERVISION_CRON']);

        $this->client->request(
            'POST',
            '/api/secure/admin/supervision-cron/toggle',
            [],
            [],
            self::HEADERS + ['CONTENT_TYPE' => 'application/json'],
            json_encode(['command' => 'app:inexistante:commande', 'actif' => false], JSON_THROW_ON_ERROR)
        );

        $this->assertSame(200, $this->client->getResponse()->getStatusCode());
        $payload = json_decode((string) $this->client->getResponse()->getContent(), true);
        $this->assertSame(400, $payload['code']);
    }
}
