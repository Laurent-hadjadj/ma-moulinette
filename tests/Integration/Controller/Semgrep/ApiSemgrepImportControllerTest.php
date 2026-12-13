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

namespace App\Tests\Integration\Controller\Semgrep;

use App\Entity\{ListeProjet, Utilisateur};
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;

class ApiSemgrepImportControllerTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private const IMPORT = '/semgrep/importer';

    private const VALID_REPORT = '{"version":"1.188.0","results":[{"check_id":"community-SEC-001","path":"Foo.java","start":{"line":10},"end":{"line":12},"extra":{"message":"m","severity":"ERROR","metadata":{"rule-reference":"SEC-001","rule-family":"SEC","rule-severity":"Critical"}}}]}';

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->em     = static::getContainer()->get(EntityManagerInterface::class);

        $user = $this->em->getRepository(Utilisateur::class)
            ->findOneBy(['courriel' => 'emma.durand@ma-moulinette.fr']);
        $this->assertNotNull($user, 'Fixtures Utilisateur doivent être chargées (emma.durand@ma-moulinette.fr).');

        $user->setListeGroupeFonctionnel(['fr-test']);
        $user->setRoles(['ROLE_UTILISATEUR', 'ROLE_SECURITY']);
        $this->em->flush();

        $this->client->loginUser($user);

        $this->em->getConnection()->executeStatement('DELETE FROM ma_moulinette.semgrep_finding');
        $this->em->getConnection()->executeStatement('DELETE FROM ma_moulinette.semgrep_scan');
        $this->em->getConnection()->executeStatement('DELETE FROM ma_moulinette.semgrep_rule');
        $this->supprimerProjetsDeTest();

        $listeProjet = new ListeProjet(
            mavenKey: 'fr.ma-moulinette:semgrep-import-demo',
            name: 'semgrep-import-demo',
            visibility: 'public',
            tags: ['fr-test-acl']
        );
        $this->em->persist($listeProjet);
        $this->em->flush();
    }

    protected function tearDown(): void
    {
        $this->supprimerProjetsDeTest();
        parent::tearDown();
    }

    private function supprimerProjetsDeTest(): void
    {
        $this->em->getConnection()->executeStatement(
            "DELETE FROM ma_moulinette.liste_projet WHERE maven_key = 'fr.ma-moulinette:semgrep-import-demo'"
        );
    }

    /**
     * Récupère un jeton CSRF réel via le formulaire rendu plutôt que
     * d'appeler CsrfTokenManagerInterface directement : ce service a besoin
     * d'une session HTTP active, qui n'existe qu'après une vraie requête
     * (SessionNotFoundException sinon).
     */
    private function csrfToken(): string
    {
        $crawler = $this->client->request('GET', '/semgrep/importer');
        return (string) $crawler->filter('input[name="_token"]')->attr('value');
    }

    private function uploadedReportFile(string $content): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'semgrep-test-') . '.json';
        file_put_contents($path, $content);
        return new UploadedFile($path, 'rapport-semgrep.json', 'application/json', null, true);
    }

    private function uploadedGzipReportFile(string $content): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'semgrep-test-') . '.gz';
        file_put_contents($path, (string) gzencode($content));
        return new UploadedFile($path, 'rapport-semgrep.json.gz', 'application/gzip', null, true);
    }

    public function testRejectsInvalidCsrfToken(): void
    {
        $this->client->request('POST', self::IMPORT, [
            '_token'    => 'invalide',
            'maven_key' => 'fr.ma-moulinette:semgrep-import-demo',
            'version'   => '1.0.0',
        ], ['rapport' => $this->uploadedReportFile(self::VALID_REPORT)]);

        $this->assertResponseRedirects('/semgrep/importer');
        $this->client->followRedirect();
        $this->assertStringContainsString('Jeton de sécurité invalide', (string) $this->client->getResponse()->getContent());
    }

    public function testRejectsProjectOutsideAcl(): void
    {
        $this->client->request('POST', self::IMPORT, [
            '_token'    => $this->csrfToken(),
            'maven_key' => 'fr.hors-perimetre:autre',
            'version'   => '1.0.0',
        ], ['rapport' => $this->uploadedReportFile(self::VALID_REPORT)]);

        $this->assertResponseRedirects('/semgrep/importer');
        $this->client->followRedirect();
        $this->assertStringContainsString('périmètre', (string) $this->client->getResponse()->getContent());
    }

    public function testRejectsMissingFields(): void
    {
        $this->client->request('POST', self::IMPORT, [
            '_token'    => $this->csrfToken(),
            'maven_key' => 'fr.ma-moulinette:semgrep-import-demo',
            'version'   => '',
        ], ['rapport' => $this->uploadedReportFile(self::VALID_REPORT)]);

        $this->assertResponseRedirects('/semgrep/importer');
    }

    public function testRejectsMalformedReport(): void
    {
        $this->client->request('POST', self::IMPORT, [
            '_token'    => $this->csrfToken(),
            'maven_key' => 'fr.ma-moulinette:semgrep-import-demo',
            'version'   => '1.0.0',
        ], ['rapport' => $this->uploadedReportFile('{"not":"a semgrep report"}')]);

        $this->assertResponseRedirects('/semgrep/importer');
        $this->client->followRedirect();
        $this->assertStringContainsString('results', (string) $this->client->getResponse()->getContent());
    }

    public function testRejectsInvalidVersionFormat(): void
    {
        $this->client->request('POST', self::IMPORT, [
            '_token'    => $this->csrfToken(),
            'maven_key' => 'fr.ma-moulinette:semgrep-import-demo',
            'version'   => 'pas-une-version',
        ], ['rapport' => $this->uploadedReportFile(self::VALID_REPORT)]);

        $this->assertResponseRedirects('/semgrep/importer');
        $this->client->followRedirect();
        $this->assertStringContainsString('Version invalide', (string) $this->client->getResponse()->getContent());
    }

    public function testRejectsNonJsonFileExtension(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'semgrep-test-') . '.txt';
        file_put_contents($path, self::VALID_REPORT);
        $fichier = new UploadedFile($path, 'rapport-semgrep.txt', 'text/plain', null, true);

        $this->client->request('POST', self::IMPORT, [
            '_token'    => $this->csrfToken(),
            'maven_key' => 'fr.ma-moulinette:semgrep-import-demo',
            'version'   => '1.0.0',
        ], ['rapport' => $fichier]);

        $this->assertResponseRedirects('/semgrep/importer');
        $this->client->followRedirect();
        $this->assertStringContainsString('.json', (string) $this->client->getResponse()->getContent());
    }

    public function testWarnsBeforeReplacingExistingScanWithoutConfirmation(): void
    {
        $this->client->request('POST', self::IMPORT, [
            '_token'    => $this->csrfToken(),
            'maven_key' => 'fr.ma-moulinette:semgrep-import-demo',
            'version'   => '1.0.0',
        ], ['rapport' => $this->uploadedReportFile(self::VALID_REPORT)]);
        $this->assertResponseRedirects('/semgrep/projet/fr.ma-moulinette/semgrep-import-demo/1.0.0');

        $this->client->request('POST', self::IMPORT, [
            '_token'    => $this->csrfToken(),
            'maven_key' => 'fr.ma-moulinette:semgrep-import-demo',
            'version'   => '1.0.0',
        ], ['rapport' => $this->uploadedReportFile(self::VALID_REPORT)]);

        $this->assertResponseRedirects('/semgrep/importer');
        $this->client->followRedirect();
        $this->assertStringContainsString('existe déjà', (string) $this->client->getResponse()->getContent());

        $nbScans = $this->em->getConnection()->executeQuery(
            "SELECT COUNT(*) FROM ma_moulinette.semgrep_scan WHERE project_artifact = 'semgrep-import-demo'"
        )->fetchOne();
        $this->assertSame(1, (int) $nbScans, 'Le second import sans confirmation ne doit pas créer de scan supplémentaire.');
    }

    public function testAllowsSecondScanForSameVersionWhenConfirmed(): void
    {
        $this->client->request('POST', self::IMPORT, [
            '_token'    => $this->csrfToken(),
            'maven_key' => 'fr.ma-moulinette:semgrep-import-demo',
            'version'   => '1.0.0',
        ], ['rapport' => $this->uploadedReportFile(self::VALID_REPORT)]);
        $this->assertResponseRedirects('/semgrep/projet/fr.ma-moulinette/semgrep-import-demo/1.0.0');

        $this->client->request('POST', self::IMPORT, [
            '_token'                 => $this->csrfToken(),
            'maven_key'              => 'fr.ma-moulinette:semgrep-import-demo',
            'version'                => '1.0.0',
            'confirmer_remplacement' => '1',
        ], ['rapport' => $this->uploadedReportFile(self::VALID_REPORT)]);

        $this->assertResponseRedirects('/semgrep/projet/fr.ma-moulinette/semgrep-import-demo/1.0.0');

        $nbScans = $this->em->getConnection()->executeQuery(
            "SELECT COUNT(*) FROM ma_moulinette.semgrep_scan WHERE project_artifact = 'semgrep-import-demo'"
        )->fetchOne();
        $this->assertSame(2, (int) $nbScans, 'Avec confirmation, le second import crée bien un nouveau scan.');
    }

    public function testAcceptsGzipCompressedReport(): void
    {
        $this->client->request('POST', self::IMPORT, [
            '_token'    => $this->csrfToken(),
            'maven_key' => 'fr.ma-moulinette:semgrep-import-demo',
            'version'   => '1.0.0',
        ], ['rapport' => $this->uploadedGzipReportFile(self::VALID_REPORT)]);

        $this->assertResponseRedirects('/semgrep/projet/fr.ma-moulinette/semgrep-import-demo/1.0.0');
    }

    public function testAcceptsValidReportAndRedirectsToDetail(): void
    {
        $this->client->request('POST', self::IMPORT, [
            '_token'    => $this->csrfToken(),
            'maven_key' => 'fr.ma-moulinette:semgrep-import-demo',
            'version'   => '1.0.0',
        ], ['rapport' => $this->uploadedReportFile(self::VALID_REPORT)]);

        $this->assertResponseRedirects('/semgrep/projet/fr.ma-moulinette/semgrep-import-demo/1.0.0');
        $this->client->followRedirect();
        $body = (string) $this->client->getResponse()->getContent();
        $this->assertStringContainsString('SEC-001', $body);

        $scan = $this->em->getConnection()->executeQuery(
            "SELECT nb_findings_total, nb_findings_critical FROM ma_moulinette.semgrep_scan WHERE project_artifact = 'semgrep-import-demo'"
        )->fetchAssociative();
        $this->assertIsArray($scan);
        $this->assertSame(1, $scan['nb_findings_total']);
        $this->assertSame(1, $scan['nb_findings_critical']);
    }
}
