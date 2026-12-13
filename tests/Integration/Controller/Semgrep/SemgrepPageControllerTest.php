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

use App\Entity\{ListeProjet, SemgrepFinding, SemgrepRule, SemgrepScan, Utilisateur};
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Tests smoke pages Semgrep — même stratégie que NpmAuditPageControllerTest
 * (login user existant, fixture minimale, validation rendu HTTP + mots-clés
 * clés dans le HTML).
 */
class SemgrepPageControllerTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private const SEMGREP = '/semgrep';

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
    }

    protected function tearDown(): void
    {
        $this->supprimerProjetsDeTest();
        parent::tearDown();
    }

    private function supprimerProjetsDeTest(): void
    {
        $this->em->getConnection()->executeStatement(
            "DELETE FROM ma_moulinette.liste_projet WHERE maven_key IN ("
            . "'fr.ma-moulinette:semgrep-demo', 'fr.hors-perimetre:semgrep-externe')"
        );
    }

    public function testIndexReturns200WhenEmpty(): void
    {
        $this->client->request('GET', self::SEMGREP);
        $this->assertSame(200, $this->client->getResponse()->getStatusCode());
        $body = (string) $this->client->getResponse()->getContent();
        $this->assertStringContainsString('Rapports importés', $body);
        $this->assertStringContainsString('Aucun rapport', $body);
    }

    public function testIndexListsImportedScans(): void
    {
        $this->seedMinimalFixture();

        $this->client->request('GET', self::SEMGREP);
        $this->assertSame(200, $this->client->getResponse()->getStatusCode());
        $body = (string) $this->client->getResponse()->getContent();
        $this->assertStringContainsString('semgrep-demo', $body);
        $this->assertStringContainsString('1.0.0', $body);
    }

    public function testIndexShowsSeverityCountsForRuleWithoutRuleReferenceMetadata(): void
    {
        // BUG CORRIGÉ 05/12/2026 : nb_findings_critical/major/minor (figées à
        // l'ingestion) ne comptaient que les résultats avec une métadonnée
        // rule-severity — restaient à 0 pour un rapport généré avec des
        // règles hors référentiel externe (ex. registre public), malgré de
        // vrais résultats. listLatestPerProject() les recalcule désormais
        // dynamiquement avec repli sur severity_at_scan (ERROR/WARNING/INFO).
        $listeProjet = new ListeProjet(
            mavenKey: 'fr.ma-moulinette:semgrep-generic',
            name: 'semgrep-generic',
            visibility: 'public',
            tags: ['fr-test-acl']
        );
        $this->em->persist($listeProjet);

        $rule = (new SemgrepRule())
            ->setRuleReference('generic.secrets.security.detected-bcrypt-hash.detected-bcrypt-hash')
            ->setCheckId('generic.secrets.security.detected-bcrypt-hash.detected-bcrypt-hash')
            ->setMessage('bcrypt hash detected');
        $this->em->persist($rule);

        $scan = (new SemgrepScan())
            ->setProjectGroup('fr.ma-moulinette')
            ->setProjectArtifact('semgrep-generic')
            ->setProjectVersion('1.0.0')
            ->setScanDate(new \DateTimeImmutable())
            ->setUploadedBy('emma.durand@ma-moulinette.fr');
        $this->em->persist($scan);
        $this->em->flush();

        $finding = (new SemgrepFinding())
            ->setScan($scan)
            ->setRule($rule)
            ->setFilePath('.env.local')
            ->setLineStart(1)
            ->setLineEnd(1)
            ->setSeverityAtScan('ERROR');
        $this->em->persist($finding);
        $this->em->flush();

        $this->client->request('GET', self::SEMGREP);
        $body = (string) $this->client->getResponse()->getContent();
        $this->assertStringContainsString('badge-level-critical">1<', $body);

        $this->em->getConnection()->executeStatement(
            "DELETE FROM ma_moulinette.liste_projet WHERE maven_key = 'fr.ma-moulinette:semgrep-generic'"
        );
    }

    public function testIndexFiltersOutOfScopeProjects(): void
    {
        $this->seedMinimalFixture();
        $this->seedOutOfScopeScan();

        $this->client->request('GET', self::SEMGREP);
        $this->assertSame(200, $this->client->getResponse()->getStatusCode());
        $body = (string) $this->client->getResponse()->getContent();
        $this->assertStringContainsString('semgrep-demo', $body);
        $this->assertStringNotContainsString('semgrep-externe', $body);
    }

    public function testDetailReturns403ForProjectOutsideAcl(): void
    {
        $this->client->request('GET', '/semgrep/projet/x.y/unknown/0.0.0');
        $this->assertSame(403, $this->client->getResponse()->getStatusCode());
    }

    public function testDetailReturns404WhenNoScanForVersion(): void
    {
        $this->seedMinimalFixture();
        $this->client->request('GET', '/semgrep/projet/fr.ma-moulinette/semgrep-demo/9.9.9');
        $this->assertSame(404, $this->client->getResponse()->getStatusCode());
    }

    public function testDetailShowsFindings(): void
    {
        $this->seedMinimalFixture();

        $this->client->request('GET', '/semgrep/projet/fr.ma-moulinette/semgrep-demo/1.0.0');
        $this->assertSame(200, $this->client->getResponse()->getStatusCode());
        $body = (string) $this->client->getResponse()->getContent();
        $this->assertStringContainsString('SEC-001', $body);
        $this->assertStringContainsString('Critical', $body);
    }

    public function testDetailGroupsRepeatedFindingsByRuleWithOccurrenceCount(): void
    {
        $this->seedMinimalFixture();
        // 2e occurrence de la même règle (fichier différent) sur le même scan.
        $scan = $this->em->getRepository(SemgrepScan::class)->findOneBy(['projectArtifact' => 'semgrep-demo']);
        $rule = $this->em->getRepository(SemgrepRule::class)->findOneBy(['ruleReference' => 'SEC-001']);
        $finding = (new SemgrepFinding())
            ->setScan($scan)
            ->setRule($rule)
            ->setFilePath('Bar.java')
            ->setLineStart(5)
            ->setLineEnd(5)
            ->setSeverityAtScan('ERROR');
        $this->em->persist($finding);
        $this->em->flush();

        $this->client->request('GET', '/semgrep/projet/fr.ma-moulinette/semgrep-demo/1.0.0');
        $body = (string) $this->client->getResponse()->getContent();
        $this->assertStringContainsString('Par règle (1)', $body);

        $byRule = static::getContainer()->get(\App\Repository\SemgrepFindingRepository::class)
            ->groupByRule((int) $scan->getId())['liste'] ?? [];
        $this->assertCount(1, $byRule);
        $this->assertSame(2, (int) $byRule[0]['occurrences']);
    }

    public function testRegleReturns403ForProjectOutsideAcl(): void
    {
        $this->client->request('GET', '/semgrep/projet/x.y/unknown/0.0.0/regle/SEC-001');
        $this->assertSame(403, $this->client->getResponse()->getStatusCode());
    }

    public function testRegleReturns404ForUnknownCode(): void
    {
        $this->seedMinimalFixture();
        $this->client->request('GET', '/semgrep/projet/fr.ma-moulinette/semgrep-demo/1.0.0/regle/SEC-999');
        $this->assertSame(404, $this->client->getResponse()->getStatusCode());
    }

    public function testRegleShowsFullMessageAndOccurrences(): void
    {
        $this->seedMinimalFixture();

        $this->client->request('GET', '/semgrep/projet/fr.ma-moulinette/semgrep-demo/1.0.0/regle/SEC-001');
        $this->assertSame(200, $this->client->getResponse()->getStatusCode());
        $body = (string) $this->client->getResponse()->getContent();
        $this->assertStringContainsString('SEC-001', $body);
        $this->assertStringContainsString('Foo.java', $body);
        $this->assertStringContainsString('Occurrences (1)', $body);
    }

    public function testDetailShowsKpiTiles(): void
    {
        $this->seedMinimalFixture();

        $this->client->request('GET', '/semgrep/projet/fr.ma-moulinette/semgrep-demo/1.0.0');
        $body = (string) $this->client->getResponse()->getContent();

        $this->assertStringContainsString('semgrep-info-tile', $body);
        $this->assertStringContainsString('Scan du', $body);
        $this->assertStringContainsString('Résultats actifs', $body);
        $this->assertStringContainsString('Faux positifs', $body);
    }

    public function testDetailShowsWarningWhenRulesErrored(): void
    {
        $this->seedMinimalFixture(nbRulesErrored: 2);

        $this->client->request('GET', '/semgrep/projet/fr.ma-moulinette/semgrep-demo/1.0.0');
        $body = (string) $this->client->getResponse()->getContent();
        $this->assertStringContainsString('configuration côté Semgrep', $body);
    }

    public function testImporterPageIsAccessible(): void
    {
        $this->client->request('GET', '/semgrep/importer');
        $this->assertSame(200, $this->client->getResponse()->getStatusCode());
        $body = (string) $this->client->getResponse()->getContent();
        $this->assertStringContainsString('semgrep --json', $body);
    }

    public function testMarkingFalsePositiveWithCommentRemovesItFromActiveCountsButKeepsItVisible(): void
    {
        $this->seedMinimalFixture();
        $finding = $this->em->getRepository(SemgrepFinding::class)->findOneBy([]);

        $crawler = $this->client->request('GET', '/semgrep/projet/fr.ma-moulinette/semgrep-demo/1.0.0/regle/SEC-001');
        $token = $crawler->filter('input[name="_token"]')->attr('value');

        $this->client->request('POST', sprintf(
            '/semgrep/projet/fr.ma-moulinette/semgrep-demo/1.0.0/regle/SEC-001/finding/%d/toggle-faux-positif',
            $finding->getId()
        ), ['_token' => $token, 'value' => '1', 'comment' => 'Donnée de test, pas une vraie fuite', 'motif' => 'faux_positif']);
        $this->assertResponseRedirects('/semgrep/projet/fr.ma-moulinette/semgrep-demo/1.0.0/regle/SEC-001');

        $this->em->clear();
        $updated = $this->em->getRepository(SemgrepFinding::class)->find($finding->getId());
        $this->assertTrue($updated->isFalsePositive());
        $this->assertNotNull($updated->getMarkedBy());
        $this->assertSame('Donnée de test, pas une vraie fuite', $updated->getComment());
        $this->assertSame('faux_positif', $updated->getResolutionReason());

        $this->client->request('GET', '/semgrep/projet/fr.ma-moulinette/semgrep-demo/1.0.0');
        $body = (string) $this->client->getResponse()->getContent();
        $this->assertStringContainsString('(+1 FP)', $body);

        $this->client->request('GET', '/semgrep/projet/fr.ma-moulinette/semgrep-demo/1.0.0/regle/SEC-001');
        $body = (string) $this->client->getResponse()->getContent();
        $this->assertStringContainsString('Foo.java', $body, 'reste visible pour pouvoir décocher');
        $this->assertStringContainsString('Donnée de test, pas une vraie fuite', $body);
        $this->assertStringContainsString('Faux positif', $body, 'libellé du motif affiché');
    }

    public function testRejectsFalsePositiveToggleWithInvalidCsrfToken(): void
    {
        $this->seedMinimalFixture();
        $finding = $this->em->getRepository(SemgrepFinding::class)->findOneBy([]);

        $this->client->request('POST', sprintf(
            '/semgrep/projet/fr.ma-moulinette/semgrep-demo/1.0.0/regle/SEC-001/finding/%d/toggle-faux-positif',
            $finding->getId()
        ), ['_token' => 'invalide', 'value' => '1']);

        $this->em->clear();
        $updated = $this->em->getRepository(SemgrepFinding::class)->find($finding->getId());
        $this->assertFalse($updated->isFalsePositive());
    }

    /**
     * Défense en profondeur : la modale JS impose commentaire + motif avant soumission, mais le
     * serveur doit refuser le marquage même sans elle (requête forgée).
     */
    public function testRejectsFalsePositiveToggleWithoutCommentOrMotif(): void
    {
        $this->seedMinimalFixture();
        $finding = $this->em->getRepository(SemgrepFinding::class)->findOneBy([]);

        $crawler = $this->client->request('GET', '/semgrep/projet/fr.ma-moulinette/semgrep-demo/1.0.0/regle/SEC-001');
        $token = $crawler->filter('input[name="_token"]')->attr('value');

        $this->client->request('POST', sprintf(
            '/semgrep/projet/fr.ma-moulinette/semgrep-demo/1.0.0/regle/SEC-001/finding/%d/toggle-faux-positif',
            $finding->getId()
        ), ['_token' => $token, 'value' => '1']);

        $this->em->clear();
        $updated = $this->em->getRepository(SemgrepFinding::class)->find($finding->getId());
        $this->assertFalse($updated->isFalsePositive(), 'commentaire et motif manquants : le marquage ne doit pas avoir lieu');
    }

    public function testBulkTogglesAllOccurrencesWithSharedCommentAndMotif(): void
    {
        $this->seedMinimalFixture();
        $rule = $this->em->getRepository(SemgrepRule::class)->findOneBy(['ruleReference' => 'SEC-001']);
        $scan = $this->em->getRepository(SemgrepScan::class)->findOneBy(['projectArtifact' => 'semgrep-demo']);
        $finding2 = (new SemgrepFinding())
            ->setScan($scan)->setRule($rule)
            ->setFilePath('Bar.java')->setLineStart(5)->setLineEnd(5)->setSeverityAtScan('ERROR');
        $this->em->persist($finding2);
        $this->em->flush();

        $finding1 = $this->em->getRepository(SemgrepFinding::class)->findOneBy(['filePath' => 'Foo.java']);

        $crawler = $this->client->request('GET', '/semgrep/projet/fr.ma-moulinette/semgrep-demo/1.0.0/regle/SEC-001');
        $token = $crawler->filter('#semgrep-fp-bulk-form input[name="_token"]')->attr('value');

        $this->client->request('POST', '/semgrep/projet/fr.ma-moulinette/semgrep-demo/1.0.0/regle/SEC-001/toggle-faux-positif-bulk', [
            '_token' => $token,
            'value' => '1',
            'comment' => 'Lot marqué en revue de code',
            'motif' => 'sera_corrige',
            'findingIds' => [(string) $finding1->getId(), (string) $finding2->getId()],
        ]);
        $this->assertResponseRedirects('/semgrep/projet/fr.ma-moulinette/semgrep-demo/1.0.0/regle/SEC-001');

        $this->em->clear();
        foreach ([$finding1->getId(), $finding2->getId()] as $id) {
            $updated = $this->em->getRepository(SemgrepFinding::class)->find($id);
            $this->assertTrue($updated->isFalsePositive());
            $this->assertSame('Lot marqué en revue de code', $updated->getComment());
            $this->assertSame('sera_corrige', $updated->getResolutionReason());
        }
    }

    public function testHistoriqueReturns403ForProjectOutsideAcl(): void
    {
        $this->client->request('GET', '/semgrep/projet/x.y/unknown/historique');
        $this->assertSame(403, $this->client->getResponse()->getStatusCode());
    }

    public function testHistoriqueReturns200WhenNoScan(): void
    {
        $listeProjet = new ListeProjet(
            mavenKey: 'fr.ma-moulinette:semgrep-demo',
            name: 'semgrep-demo',
            visibility: 'public',
            tags: ['fr-test-acl']
        );
        $this->em->persist($listeProjet);
        $this->em->flush();

        $this->client->request('GET', '/semgrep/projet/fr.ma-moulinette/semgrep-demo/historique');
        $this->assertSame(200, $this->client->getResponse()->getStatusCode());
        $body = (string) $this->client->getResponse()->getContent();
        $this->assertStringContainsString('Aucun rapport Semgrep trouvé', $body);
    }

    public function testHistoriqueShowsScansChronologicallyWithDeltas(): void
    {
        $this->seedMinimalFixture();
        // 2e rapport, plus récent, avec plus de résultats (régression à faire ressortir en delta).
        $rule = $this->em->getRepository(SemgrepRule::class)->findOneBy(['ruleReference' => 'SEC-001']);
        $scan2 = (new SemgrepScan())
            ->setProjectGroup('fr.ma-moulinette')
            ->setProjectArtifact('semgrep-demo')
            ->setProjectVersion('1.1.0')
            ->setScanDate(new \DateTimeImmutable('2026-12-06T08:00:00+01:00'))
            ->setUploadedBy('emma.durand@ma-moulinette.fr');
        $this->em->persist($scan2);
        $this->em->flush();
        $finding2 = (new SemgrepFinding())
            ->setScan($scan2)->setRule($rule)
            ->setFilePath('Foo.java')->setLineStart(10)->setLineEnd(12)->setSeverityAtScan('ERROR');
        $this->em->persist($finding2);
        $finding3 = (new SemgrepFinding())
            ->setScan($scan2)->setRule($rule)
            ->setFilePath('Bar.java')->setLineStart(5)->setLineEnd(5)->setSeverityAtScan('ERROR');
        $this->em->persist($finding3);
        $this->em->flush();

        $this->client->request('GET', '/semgrep/projet/fr.ma-moulinette/semgrep-demo/historique');
        $this->assertSame(200, $this->client->getResponse()->getStatusCode());
        $body = (string) $this->client->getResponse()->getContent();
        $this->assertStringContainsString('1.0.0', $body);
        $this->assertStringContainsString('1.1.0', $body);
        $this->assertStringContainsString('semgrep-historique-data', $body);
        $this->assertStringContainsString('↑ +1', $body);
    }

    public function testDashboardReturns403ForProjectOutsideAcl(): void
    {
        $this->client->request('GET', '/semgrep/projet/x.y/unknown/0.0.0/dashboard');
        $this->assertSame(403, $this->client->getResponse()->getStatusCode());
    }

    public function testDashboardReturns404WhenNoScanForVersion(): void
    {
        $this->seedMinimalFixture();
        $this->client->request('GET', '/semgrep/projet/fr.ma-moulinette/semgrep-demo/9.9.9/dashboard');
        $this->assertSame(404, $this->client->getResponse()->getStatusCode());
    }

    public function testDashboardShowsChartData(): void
    {
        $this->seedMinimalFixture();
        $this->client->request('GET', '/semgrep/projet/fr.ma-moulinette/semgrep-demo/1.0.0/dashboard');
        $this->assertSame(200, $this->client->getResponse()->getStatusCode());
        $body = (string) $this->client->getResponse()->getContent();
        $this->assertStringContainsString('semgrep-chart-data', $body);
        $this->assertStringContainsString('"critical":1', str_replace(' ', '', $body));
    }

    public function testRapportPdfReturns403ForProjectOutsideAcl(): void
    {
        $this->client->request('GET', '/semgrep/projet/x.y/unknown/0.0.0/pdf');
        $this->assertSame(403, $this->client->getResponse()->getStatusCode());
    }

    public function testRapportPdfReturns404RedirectWhenNoScanForVersion(): void
    {
        $this->seedMinimalFixture();
        $this->client->request('GET', '/semgrep/projet/fr.ma-moulinette/semgrep-demo/9.9.9/pdf');
        $this->assertResponseRedirects('/semgrep/projet/fr.ma-moulinette/semgrep-demo/9.9.9');
    }

    public function testRapportPdfReturnsPdfBinaryWithFalsePositivesList(): void
    {
        $this->seedMinimalFixture();
        $finding = $this->em->getRepository(SemgrepFinding::class)->findOneBy([]);
        $finding->setIsFalsePositive(true)
            ->setComment('Donnée de test, pas une vraie fuite')
            ->setMarkedBy('laurent')
            ->setMarkedAt(new \DateTimeImmutable('2026-12-05T14:30:00+01:00'));
        $this->em->flush();

        $this->client->request('GET', '/semgrep/projet/fr.ma-moulinette/semgrep-demo/1.0.0/pdf');

        $this->assertSame(200, $this->client->getResponse()->getStatusCode());
        $this->assertSame('application/pdf', $this->client->getResponse()->headers->get('Content-Type'));
        $pdf = (string) $this->client->getResponse()->getContent();
        $this->assertStringStartsWith('%PDF', $pdf);
    }

    private function seedMinimalFixture(int $nbRulesErrored = 0): void
    {
        $listeProjet = new ListeProjet(
            mavenKey: 'fr.ma-moulinette:semgrep-demo',
            name: 'semgrep-demo',
            visibility: 'public',
            tags: ['fr-test-acl']
        );
        $this->em->persist($listeProjet);

        $rule = (new SemgrepRule())
            ->setRuleReference('SEC-001')
            ->setRuleFamily('SEC')
            ->setRuleSeverity('Critical')
            ->setCheckId('community-SEC-001-requestbody-without-valid')
            ->setMessage('SEC-001 message');
        $this->em->persist($rule);

        $scan = (new SemgrepScan())
            ->setProjectGroup('fr.ma-moulinette')
            ->setProjectArtifact('semgrep-demo')
            ->setProjectVersion('1.0.0')
            ->setScanDate(new \DateTimeImmutable('2026-12-04T08:00:00+01:00'))
            ->setSemgrepVersion('1.188.0')
            ->setNbFindingsTotal(1)
            ->setNbFindingsCritical(1)
            ->setNbRulesErrored($nbRulesErrored)
            ->setUploadedBy('emma.durand@ma-moulinette.fr');
        $this->em->persist($scan);
        $this->em->flush();

        $finding = (new SemgrepFinding())
            ->setScan($scan)
            ->setRule($rule)
            ->setFilePath('Foo.java')
            ->setLineStart(10)
            ->setLineEnd(12)
            ->setSeverityAtScan('ERROR');
        $this->em->persist($finding);
        $this->em->flush();
    }

    private function seedOutOfScopeScan(): void
    {
        $listeProjet = new ListeProjet(
            mavenKey: 'fr.hors-perimetre:semgrep-externe',
            name: 'semgrep-externe',
            visibility: 'public',
            tags: ['autre-groupe-acl']
        );
        $this->em->persist($listeProjet);

        $scan = (new SemgrepScan())
            ->setProjectGroup('fr.hors-perimetre')
            ->setProjectArtifact('semgrep-externe')
            ->setProjectVersion('1.0.0')
            ->setScanDate(new \DateTimeImmutable())
            ->setUploadedBy('emma.durand@ma-moulinette.fr');
        $this->em->persist($scan);
        $this->em->flush();
    }
}
