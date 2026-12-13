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

namespace App\Tests\Integration\Controller\Securite;

use App\Entity\Utilisateur;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Test smoke de la page hub Sécurité — même stratégie que
 * SemgrepPageControllerTest/NpmAuditPageControllerTest (login utilisateur
 * existant, validation rendu HTTP + mots-clés clés dans le HTML), mais sans
 * fixture : page 100% statique, aucune donnée métier.
 */
class SecuritePageControllerTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private const SECURITE = '/securite';

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->em     = static::getContainer()->get(EntityManagerInterface::class);
    }

    /**
     * @param array<int, string> $roles
     */
    private function loginAvec(array $roles): Utilisateur
    {
        $user = $this->em->getRepository(Utilisateur::class)
            ->findOneBy(['courriel' => 'emma.durand@ma-moulinette.fr']);
        $this->assertNotNull($user, 'Fixtures Utilisateur doivent être chargées (emma.durand@ma-moulinette.fr).');

        $user->setRoles($roles);
        $this->em->flush();

        $this->client->loginUser($user);

        return $user;
    }

    public function testIndexReturns200ForRoleSecurity(): void
    {
        $this->loginAvec(['ROLE_UTILISATEUR', 'ROLE_SECURITY']);

        $this->client->request('GET', self::SECURITE);

        $this->assertSame(200, $this->client->getResponse()->getStatusCode());
        $body = (string) $this->client->getResponse()->getContent();
        $this->assertStringContainsString('Java Check', $body);
        $this->assertStringContainsString('NPM Check', $body);
        $this->assertStringContainsString('Semgrep', $body);
    }

    public function testIndexReturns403WithoutRoleSecurity(): void
    {
        $this->loginAvec(['ROLE_UTILISATEUR']);

        $this->client->request('GET', self::SECURITE);

        $this->assertSame(403, $this->client->getResponse()->getStatusCode());
    }
}
