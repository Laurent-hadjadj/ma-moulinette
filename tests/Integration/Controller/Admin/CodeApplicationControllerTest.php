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

use App\Entity\{CodeApplication, ListeProjet, Utilisateur};
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * [Description CodeApplicationControllerTest]
 */
class CodeApplicationControllerTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;

    private const MEL = 'emma.durand@ma-moulinette.fr';
    private const MAVEN_KEY = 'fr.ma-moulinette:code-app-test';

    /** @var array<string, string> */
    private const HEADERS = [
        'HTTP_Origin'           => 'https://localhost',
        'HTTP_X_INTERNAL_FRONT' => 'front-app',
    ];

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->em     = static::getContainer()->get(EntityManagerInterface::class);

        $this->em->getConnection()->executeStatement(
            'DELETE FROM ma_moulinette.code_application WHERE maven_key = :mk',
            ['mk' => self::MAVEN_KEY]
        );
        $this->em->getConnection()->executeStatement(
            'DELETE FROM ma_moulinette.liste_projet WHERE maven_key = :mk',
            ['mk' => self::MAVEN_KEY]
        );
    }

    protected function tearDown(): void
    {
        $this->em->getConnection()->executeStatement(
            'DELETE FROM ma_moulinette.code_application WHERE maven_key = :mk',
            ['mk' => self::MAVEN_KEY]
        );
        $this->em->getConnection()->executeStatement(
            'DELETE FROM ma_moulinette.liste_projet WHERE maven_key = :mk',
            ['mk' => self::MAVEN_KEY]
        );
        parent::tearDown();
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

    private function seedListeProjet(): void
    {
        $projet = new ListeProjet(
            mavenKey: self::MAVEN_KEY,
            name: 'code-app-test',
            visibility: 'public',
            tags: ['fr-test']
        );
        $this->em->persist($projet);
        $this->em->flush();
    }

    /**
     * Récupère un jeton CSRF réel via la page rendue plutôt que d'appeler
     * CsrfTokenManagerInterface directement : ce service a besoin d'une
     * session HTTP active, qui n'existe qu'après une vraie requête
     * (SessionNotFoundException sinon).
     */
    private function csrfToken(): string
    {
        $crawler = $this->client->request('GET', '/admin/codes-applicatifs');
        return (string) $crawler->filter('#js-code-application-tbody')->attr('data-csrf-token');
    }

    public function testIndexDeniesRoleUtilisateur(): void
    {
        $this->loginWithRoles(['ROLE_UTILISATEUR']);

        $this->client->request('GET', '/admin/codes-applicatifs');

        $this->assertSame(403, $this->client->getResponse()->getStatusCode());
    }

    public function testIndexAllowsRoleBatch(): void
    {
        $this->loginWithRoles(['ROLE_BATCH']);

        $this->client->request('GET', '/admin/codes-applicatifs');

        $this->assertSame(200, $this->client->getResponse()->getStatusCode());
    }

    public function testListDeniesRoleUtilisateur(): void
    {
        $this->loginWithRoles(['ROLE_UTILISATEUR']);

        $this->client->request('GET', '/api/secure/admin/codes-applicatifs/list', [], [], self::HEADERS);

        $this->assertSame(403, $this->client->getResponse()->getStatusCode());
    }

    public function testListReturnsProjectWithNullCodeAppWhenNoneSaved(): void
    {
        $this->seedListeProjet();
        $this->loginWithRoles(['ROLE_BATCH']);

        $this->client->request('GET', '/api/secure/admin/codes-applicatifs/list', [], [], self::HEADERS);

        $this->assertSame(200, $this->client->getResponse()->getStatusCode());
        $payload = json_decode((string) $this->client->getResponse()->getContent(), true);
        $this->assertSame(200, $payload['code']);

        $ligne = current(array_filter($payload['projets'], static fn(array $p) => $p['maven_key'] === self::MAVEN_KEY));
        $this->assertNotFalse($ligne, 'Le projet seedé doit apparaître dans la liste.');
        $this->assertSame('code-app-test', $ligne['name']);
        $this->assertSame(['fr-test'], $ligne['tags']);
        $this->assertNull($ligne['code_app']);
    }

    public function testSaveUpsertsCodeAndRegeneratesJsonFile(): void
    {
        $this->seedListeProjet();
        $this->loginWithRoles(['ROLE_BATCH']);

        $this->client->request(
            'POST',
            '/api/secure/admin/codes-applicatifs/enregistrer',
            [],
            [],
            self::HEADERS + ['CONTENT_TYPE' => 'application/json'],
            json_encode(['maven_key' => self::MAVEN_KEY, 'code_app' => 'App Test', '_token' => $this->csrfToken()], JSON_THROW_ON_ERROR)
        );

        $this->assertSame(200, $this->client->getResponse()->getStatusCode());
        $payload = json_decode((string) $this->client->getResponse()->getContent(), true);
        $this->assertSame(200, $payload['code']);
        $this->assertSame('App Test', $payload['code_app']);

        $this->em->clear();
        $row = $this->em->getRepository(CodeApplication::class)->findOneBy(['mavenKey' => self::MAVEN_KEY]);
        $this->assertNotNull($row);
        $this->assertSame('App Test', $row->getCodeApp());
        $this->assertSame(self::MEL, $row->getModifiePar());

        $exportPath = static::getContainer()->getParameter('sonar_tags.business_tag_file_path');
        $this->assertFileExists($exportPath);
        $exported = json_decode((string) file_get_contents($exportPath), true);
        $this->assertArrayHasKey('_genere_le', $exported[0], 'La 1ère entrée doit être la traçabilité de génération.');
        $ligne = current(array_filter($exported, static fn(array $r) => ($r['project_key'] ?? null) === self::MAVEN_KEY));
        $this->assertNotFalse($ligne, 'Le fichier régénéré doit contenir le projet enregistré.');
        $this->assertSame('App Test', $ligne['code_apli']);
    }

    public function testSaveClearsCodeWhenEmpty(): void
    {
        $this->seedListeProjet();
        $this->em->persist((new CodeApplication())
            ->setMavenKey(self::MAVEN_KEY)
            ->setCodeApp('ancien-code')
            ->setModifiePar(self::MEL));
        $this->em->flush();

        $this->loginWithRoles(['ROLE_BATCH']);

        $this->client->request(
            'POST',
            '/api/secure/admin/codes-applicatifs/enregistrer',
            [],
            [],
            self::HEADERS + ['CONTENT_TYPE' => 'application/json'],
            json_encode(['maven_key' => self::MAVEN_KEY, 'code_app' => '', '_token' => $this->csrfToken()], JSON_THROW_ON_ERROR)
        );

        $this->assertSame(200, $this->client->getResponse()->getStatusCode());
        $payload = json_decode((string) $this->client->getResponse()->getContent(), true);
        $this->assertSame(200, $payload['code']);
        $this->assertNull($payload['code_app']);

        $this->em->clear();
        $row = $this->em->getRepository(CodeApplication::class)->findOneBy(['mavenKey' => self::MAVEN_KEY]);
        $this->assertNotNull($row);
        $this->assertNull($row->getCodeApp());
    }

    public function testSaveRejectsInvalidCsrfToken(): void
    {
        $this->seedListeProjet();
        $this->loginWithRoles(['ROLE_BATCH']);

        $this->client->request(
            'POST',
            '/api/secure/admin/codes-applicatifs/enregistrer',
            [],
            [],
            self::HEADERS + ['CONTENT_TYPE' => 'application/json'],
            json_encode(['maven_key' => self::MAVEN_KEY, 'code_app' => 'x', '_token' => 'invalide'], JSON_THROW_ON_ERROR)
        );

        $this->assertSame(200, $this->client->getResponse()->getStatusCode());
        $payload = json_decode((string) $this->client->getResponse()->getContent(), true);
        $this->assertSame(403, $payload['code']);
    }

    public function testSaveRejectsInvalidCodeAppCharacters(): void
    {
        $this->seedListeProjet();
        $this->loginWithRoles(['ROLE_BATCH']);

        $this->client->request(
            'POST',
            '/api/secure/admin/codes-applicatifs/enregistrer',
            [],
            [],
            self::HEADERS + ['CONTENT_TYPE' => 'application/json'],
            json_encode(['maven_key' => self::MAVEN_KEY, 'code_app' => 'invalide avec espaces !', '_token' => $this->csrfToken()], JSON_THROW_ON_ERROR)
        );

        $this->assertSame(200, $this->client->getResponse()->getStatusCode());
        $payload = json_decode((string) $this->client->getResponse()->getContent(), true);
        $this->assertSame(400, $payload['code']);
    }

    public function testSaveRejectsCodeAppLongerThan12Characters(): void
    {
        $this->seedListeProjet();
        $this->loginWithRoles(['ROLE_BATCH']);

        $this->client->request(
            'POST',
            '/api/secure/admin/codes-applicatifs/enregistrer',
            [],
            [],
            self::HEADERS + ['CONTENT_TYPE' => 'application/json'],
            json_encode(['maven_key' => self::MAVEN_KEY, 'code_app' => 'ABCDEFGHIJKLM', '_token' => $this->csrfToken()], JSON_THROW_ON_ERROR)
        );

        $this->assertSame(200, $this->client->getResponse()->getStatusCode());
        $payload = json_decode((string) $this->client->getResponse()->getContent(), true);
        $this->assertSame(400, $payload['code']);
    }
}
