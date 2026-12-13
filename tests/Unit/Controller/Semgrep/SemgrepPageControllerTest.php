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

namespace App\Tests\Unit\Controller\Semgrep;

use App\Controller\Semgrep\SemgrepPageController;
use App\Entity\{SemgrepScan, Utilisateur};
use App\Repository\{SemgrepFindingRepository, SemgrepScanRepository};
use App\Service\{MesProjets, PdfExportService};
use App\Service\UserAgent\UserAgentTrackingFacade;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Flash\FlashBagInterface;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Twig\Environment;

/**
 * MODIF 13/12/2026 : couvre les branches `code !== 200` ajoutées au contrôleur en même temps que
 * handleDatabaseException() sur les repositories Semgrep - une vraie panne base de données n'était
 * exercée nulle part (les tests Integration utilisent une vraie base, incapable de la simuler).
 */
#[AllowMockObjectsWithoutExpectations]
class SemgrepPageControllerTest extends TestCase
{
    private const GROUP    = 'fr.ma-moulinette';
    private const ARTIFACT = 'ma-moulinette';
    private const VERSION  = '1.2.3';
    private const RULE_REF = 'php.lang.security.eval-use';

    /** @var SemgrepScanRepository&MockObject */    private MockObject $scanRepo;
    /** @var SemgrepFindingRepository&MockObject */ private MockObject $findingRepo;
    /** @var LoggerInterface&MockObject */          private MockObject $logger;
    /** @var MesProjets&MockObject */               private MockObject $mesProjets;
    /** @var UserAgentTrackingFacade&MockObject */  private MockObject $tracking;
    /** @var PdfExportService&MockObject */         private MockObject $pdfService;

    /** @var TokenStorageInterface&MockObject */  private MockObject $tokenStorage;
    /** @var CsrfTokenManagerInterface&MockObject */ private MockObject $csrfManager;
    /** @var Environment&MockObject */            private MockObject $twig;
    /** @var FlashBagInterface&MockObject */      private MockObject $flashBag;
    /** @var RouterInterface&MockObject */        private MockObject $router;

    private SemgrepPageController $controller;

    protected function setUp(): void
    {
        $params = $this->createMock(ParameterBagInterface::class);
        $params->method('get')->willReturnMap([
            ['logo.entreprise',         'logo.png'],
            ['marque.entreprise.short', 'MM'],
            ['marque.entreprise.long',  'Ma-Moulinette'],
            ['environnement',           'test'],
            ['version',                 '0.0.0'],
        ]);

        $this->scanRepo    = $this->createMock(SemgrepScanRepository::class);
        $this->findingRepo = $this->createMock(SemgrepFindingRepository::class);
        $this->logger      = $this->createMock(LoggerInterface::class);
        $this->mesProjets  = $this->createMock(MesProjets::class);
        $this->tracking    = $this->createMock(UserAgentTrackingFacade::class);
        $this->pdfService  = $this->createMock(PdfExportService::class);

        $this->tokenStorage = $this->createMock(TokenStorageInterface::class);
        $this->csrfManager  = $this->createMock(CsrfTokenManagerInterface::class);

        $this->twig = $this->createMock(Environment::class);
        $this->twig->method('render')->willReturn('<html>ok</html>');

        $this->flashBag = $this->createMock(FlashBagInterface::class);
        $session = $this->createMock(Session::class);
        $session->method('getFlashBag')->willReturn($this->flashBag);
        $requestStack = $this->createMock(RequestStack::class);
        $requestStack->method('getSession')->willReturn($session);

        $this->router = $this->createMock(RouterInterface::class);
        $this->router->method('generate')->willReturn('/semgrep/projet/' . self::GROUP . '/' . self::ARTIFACT . '/' . self::VERSION);

        $container = $this->createMock(ContainerInterface::class);
        $container->method('has')->willReturnCallback(
            fn(string $id): bool => in_array($id, [
                'twig', 'request_stack', 'security.token_storage', 'router', 'security.csrf.token_manager',
            ], true)
        );
        $container->method('get')->willReturnMap([
            ['twig',                        $this->twig],
            ['request_stack',               $requestStack],
            ['security.token_storage',      $this->tokenStorage],
            ['router',                      $this->router],
            ['security.csrf.token_manager', $this->csrfManager],
        ]);

        $this->controller = new SemgrepPageController(
            $params,
            $this->scanRepo,
            $this->findingRepo,
            $this->logger,
            $this->mesProjets,
            $this->tracking,
            $this->pdfService,
        );
        $this->controller->setContainer($container);
    }

    /** @param array<int, string> $groupes */
    private function stubUser(array $groupes, string $identifier = 'test@ma-moulinette.fr'): void
    {
        $user = $this->createMock(Utilisateur::class);
        $user->method('getListeGroupeFonctionnel')->willReturn($groupes);
        $user->method('getUserIdentifier')->willReturn($identifier);
        $token = new UsernamePasswordToken($user, 'main', ['ROLE_USER']);
        $this->tokenStorage->method('getToken')->willReturn($token);
    }

    /** Projet accessible : user avec des groupes + mesProjets qui le retourne dans la liste. */
    private function stubProjectAccessible(string $group = self::GROUP, string $artifact = self::ARTIFACT): void
    {
        $this->stubUser(['G1']);
        $this->mesProjets->method('liste')->willReturn([
            'code'    => 200,
            'projets' => [['id' => "{$group}:{$artifact}"]],
        ]);
    }

    private function makeScan(int $id = 1): SemgrepScan&MockObject
    {
        $scan = $this->createMock(SemgrepScan::class);
        $scan->method('getId')->willReturn($id);
        return $scan;
    }

    /* =========================================================
     * index()
     * ========================================================= */

    public function testIndexFlashesErrorWhenRepositoryFails(): void
    {
        $this->stubUser(['G1']);
        $this->mesProjets->method('liste')->willReturn([
            'code' => 200, 'projets' => [['id' => self::GROUP . ':' . self::ARTIFACT]],
        ]);
        $this->scanRepo->method('listLatestPerProject')
            ->willReturn(['code' => 500, 'erreur' => 'db fail', 'liste' => []]);
        $this->flashBag->expects($this->once())->method('add');

        $response = $this->controller->index();

        $this->assertSame(200, $response->getStatusCode());
    }

    public function testIndexHappyPath(): void
    {
        $this->stubProjectAccessible();
        $this->scanRepo->method('listLatestPerProject')
            ->willReturn(['code' => 200, 'liste' => [['project_group' => self::GROUP, 'project_artifact' => self::ARTIFACT]]]);

        $response = $this->controller->index();

        $this->assertSame(200, $response->getStatusCode());
    }

    /* =========================================================
     * historique()
     * ========================================================= */

    public function testHistoriqueThrows403WhenNotAccessible(): void
    {
        $this->stubUser([]);
        $this->expectException(AccessDeniedException::class);
        $this->controller->historique(self::GROUP, self::ARTIFACT, Request::create('/'));
    }

    public function testHistoriqueFlashesErrorWhenRepositoryFails(): void
    {
        $this->stubProjectAccessible();
        $this->scanRepo->method('listHistoryForProject')
            ->willReturn(['code' => 500, 'erreur' => 'db fail']);
        $this->flashBag->expects($this->once())->method('add');

        $response = $this->controller->historique(self::GROUP, self::ARTIFACT, Request::create('/'));

        $this->assertSame(200, $response->getStatusCode());
    }

    /* =========================================================
     * dashboard()
     * ========================================================= */

    public function testDashboardThrows403WhenNotAccessible(): void
    {
        $this->stubUser([]);
        $this->expectException(AccessDeniedException::class);
        $this->controller->dashboard(self::GROUP, self::ARTIFACT, self::VERSION);
    }

    public function testDashboardThrows404WhenNoScanFound(): void
    {
        $this->stubProjectAccessible();
        $this->scanRepo->method('findLatestForProject')->willReturn(null);

        $this->expectException(\Symfony\Component\HttpKernel\Exception\NotFoundHttpException::class);
        $this->controller->dashboard(self::GROUP, self::ARTIFACT, self::VERSION);
    }

    public function testDashboardFlashesErrorWhenSeveriteAndRuleRequestsFail(): void
    {
        $this->stubProjectAccessible();
        $this->scanRepo->method('findLatestForProject')->willReturn($this->makeScan());
        $this->findingRepo->method('countBySeverite')->willReturn(['code' => 500, 'erreur' => 'db fail']);
        $this->findingRepo->method('groupByRule')->willReturn(['code' => 500, 'erreur' => 'db fail']);
        $this->flashBag->expects($this->exactly(2))->method('add');

        $response = $this->controller->dashboard(self::GROUP, self::ARTIFACT, self::VERSION);

        $this->assertSame(200, $response->getStatusCode());
    }

    public function testDashboardHappyPath(): void
    {
        $this->stubProjectAccessible();
        $this->scanRepo->method('findLatestForProject')->willReturn($this->makeScan());
        $this->findingRepo->method('countBySeverite')
            ->willReturn(['code' => 200, 'liste' => [['severite' => 'Critical', 'cnt' => 2]], 'erreur' => '']);
        $this->findingRepo->method('groupByRule')
            ->willReturn(['code' => 200, 'liste' => [['rule_reference' => self::RULE_REF, 'occurrences' => 2]], 'erreur' => '']);

        $response = $this->controller->dashboard(self::GROUP, self::ARTIFACT, self::VERSION);

        $this->assertSame(200, $response->getStatusCode());
    }

    /* =========================================================
     * rapportPdf()
     * ========================================================= */

    public function testRapportPdfThrows403WhenNotAccessible(): void
    {
        $this->stubUser([]);
        $this->expectException(AccessDeniedException::class);
        $this->controller->rapportPdf(self::GROUP, self::ARTIFACT, self::VERSION, Request::create('/'));
    }

    public function testRapportPdfRedirectsWhenNoScanFound(): void
    {
        $this->stubProjectAccessible();
        $this->scanRepo->method('findLatestForProject')->willReturn(null);
        $this->flashBag->expects($this->once())->method('add');
        $this->pdfService->expects($this->never())->method('generateSemgrepPdf');

        $response = $this->controller->rapportPdf(self::GROUP, self::ARTIFACT, self::VERSION, Request::create('/'));

        $this->assertSame(302, $response->getStatusCode());
    }

    public function testRapportPdfRedirectsWhenAnyPreparationQueryFails(): void
    {
        $this->stubProjectAccessible();
        $this->scanRepo->method('findLatestForProject')->willReturn($this->makeScan());
        $this->findingRepo->method('countBySeverite')->willReturn(['code' => 500, 'erreur' => 'db fail']);
        $this->findingRepo->method('groupByRule')->willReturn(['code' => 200, 'liste' => [], 'erreur' => '']);
        $this->findingRepo->method('listFalsePositivesForScan')->willReturn(['code' => 200, 'liste' => [], 'erreur' => '']);
        $this->scanRepo->method('listHistoryForProject')->willReturn(['code' => 200, 'liste' => [], 'erreur' => '']);
        $this->flashBag->expects($this->once())->method('add');
        $this->pdfService->expects($this->never())->method('generateSemgrepPdf');

        $response = $this->controller->rapportPdf(self::GROUP, self::ARTIFACT, self::VERSION, Request::create('/'));

        $this->assertSame(302, $response->getStatusCode());
    }

    public function testRapportPdfReturnsPdfOnSuccess(): void
    {
        $this->stubProjectAccessible();
        $this->scanRepo->method('findLatestForProject')->willReturn($this->makeScan());
        $this->findingRepo->method('countBySeverite')->willReturn(['code' => 200, 'liste' => [], 'erreur' => '']);
        $this->findingRepo->method('groupByRule')->willReturn(['code' => 200, 'liste' => [], 'erreur' => '']);
        $this->findingRepo->method('listFalsePositivesForScan')->willReturn(['code' => 200, 'liste' => [], 'erreur' => '']);
        $this->findingRepo->method('countFalsePositives')->willReturn(0);
        $this->scanRepo->method('listHistoryForProject')->willReturn(['code' => 200, 'liste' => [], 'erreur' => '']);
        $this->pdfService->method('generateSemgrepPdf')->willReturn('%PDF-1.4 fake');

        $response = $this->controller->rapportPdf(self::GROUP, self::ARTIFACT, self::VERSION, Request::create('/'));

        $this->assertSame(200, $response->getStatusCode());
        $this->assertStringContainsString('application/pdf', $response->headers->get('Content-Type') ?? '');
    }

    /* =========================================================
     * detail()
     * ========================================================= */

    public function testDetailThrows403WhenNotAccessible(): void
    {
        $this->stubUser([]);
        $this->expectException(AccessDeniedException::class);
        $this->controller->detail(self::GROUP, self::ARTIFACT, self::VERSION);
    }

    public function testDetailFlashesErrorWhenSeveriteAndRuleRequestsFail(): void
    {
        $this->stubProjectAccessible();
        $this->scanRepo->method('findLatestForProject')->willReturn($this->makeScan());
        $this->findingRepo->method('countBySeverite')->willReturn(['code' => 500, 'erreur' => 'db fail']);
        $this->findingRepo->method('groupByRule')->willReturn(['code' => 500, 'erreur' => 'db fail']);
        $this->findingRepo->method('countFalsePositives')->willReturn(0);
        $this->flashBag->expects($this->exactly(2))->method('add');

        $response = $this->controller->detail(self::GROUP, self::ARTIFACT, self::VERSION);

        $this->assertSame(200, $response->getStatusCode());
    }

    /* =========================================================
     * rule()
     * ========================================================= */

    public function testRuleThrows403WhenNotAccessible(): void
    {
        $this->stubUser([]);
        $this->expectException(AccessDeniedException::class);
        $this->controller->rule(self::GROUP, self::ARTIFACT, self::VERSION, self::RULE_REF);
    }

    public function testRuleRedirectsWhenListForScanAndRuleFails(): void
    {
        $this->stubProjectAccessible();
        $this->scanRepo->method('findLatestForProject')->willReturn($this->makeScan());
        $this->findingRepo->method('listForScanAndRule')->willReturn(['code' => 500, 'erreur' => 'db fail']);
        $this->flashBag->expects($this->once())->method('add');

        $response = $this->controller->rule(self::GROUP, self::ARTIFACT, self::VERSION, self::RULE_REF);

        $this->assertSame(302, $response->getStatusCode());
    }

    public function testRuleRedirectsWhenGroupByRuleFails(): void
    {
        $this->stubProjectAccessible();
        $this->scanRepo->method('findLatestForProject')->willReturn($this->makeScan());
        $this->findingRepo->method('listForScanAndRule')
            ->willReturn(['code' => 200, 'liste' => [['id' => 1]], 'erreur' => '']);
        $this->findingRepo->method('groupByRule')->willReturn(['code' => 500, 'erreur' => 'db fail']);
        $this->flashBag->expects($this->once())->method('add');

        $response = $this->controller->rule(self::GROUP, self::ARTIFACT, self::VERSION, self::RULE_REF);

        $this->assertSame(302, $response->getStatusCode());
    }

    /* =========================================================
     * toggleFauxPositif()
     * ========================================================= */

    public function testToggleFauxPositifFlashesErrorOnInvalidCsrf(): void
    {
        $this->csrfManager->method('isTokenValid')->willReturn(false);
        $this->flashBag->expects($this->once())->method('add');

        $response = $this->controller->toggleFauxPositif(
            Request::create('/', 'POST'),
            self::GROUP,
            self::ARTIFACT,
            self::VERSION,
            self::RULE_REF,
            1,
        );

        $this->assertSame(302, $response->getStatusCode());
    }

    public function testToggleFauxPositifFlashesErrorWhenRepositoryFails(): void
    {
        $this->csrfManager->method('isTokenValid')->willReturn(true);
        $this->stubProjectAccessible();
        $this->scanRepo->method('findLatestForProject')->willReturn($this->makeScan());
        $this->findingRepo->method('setFalsePositive')->willReturn(['code' => 500, 'erreur' => 'db fail']);
        $this->flashBag->expects($this->once())->method('add');

        $response = $this->controller->toggleFauxPositif(
            Request::create('/', 'POST', ['value' => '0']),
            self::GROUP,
            self::ARTIFACT,
            self::VERSION,
            self::RULE_REF,
            1,
        );

        $this->assertSame(302, $response->getStatusCode());
    }

    public function testToggleFauxPositifFlashesErrorWhenFindingNotUpdated(): void
    {
        $this->csrfManager->method('isTokenValid')->willReturn(true);
        $this->stubProjectAccessible();
        $this->scanRepo->method('findLatestForProject')->willReturn($this->makeScan());
        $this->findingRepo->method('setFalsePositive')
            ->willReturn(['code' => 200, 'erreur' => '', 'updated' => false]);
        $this->flashBag->expects($this->once())->method('add');

        $response = $this->controller->toggleFauxPositif(
            Request::create('/', 'POST', ['value' => '0']),
            self::GROUP,
            self::ARTIFACT,
            self::VERSION,
            self::RULE_REF,
            1,
        );

        $this->assertSame(302, $response->getStatusCode());
    }

    /* =========================================================
     * toggleFauxPositifBulk()
     * ========================================================= */

    public function testToggleFauxPositifBulkFlashesErrorOnInvalidCsrf(): void
    {
        $this->csrfManager->method('isTokenValid')->willReturn(false);
        $this->flashBag->expects($this->once())->method('add');

        $response = $this->controller->toggleFauxPositifBulk(
            Request::create('/', 'POST'),
            self::GROUP,
            self::ARTIFACT,
            self::VERSION,
            self::RULE_REF,
        );

        $this->assertSame(302, $response->getStatusCode());
    }

    public function testToggleFauxPositifBulkFlashesWarningWhenNoFindingIdsSelected(): void
    {
        $this->csrfManager->method('isTokenValid')->willReturn(true);
        $this->stubProjectAccessible();
        $this->scanRepo->method('findLatestForProject')->willReturn($this->makeScan());
        $this->flashBag->expects($this->once())->method('add');

        $response = $this->controller->toggleFauxPositifBulk(
            Request::create('/', 'POST', ['value' => '0']),
            self::GROUP,
            self::ARTIFACT,
            self::VERSION,
            self::RULE_REF,
        );

        $this->assertSame(302, $response->getStatusCode());
    }

    public function testToggleFauxPositifBulkFlashesErrorWhenRepositoryFails(): void
    {
        $this->csrfManager->method('isTokenValid')->willReturn(true);
        $this->stubProjectAccessible();
        $this->scanRepo->method('findLatestForProject')->willReturn($this->makeScan());
        $this->findingRepo->method('setFalsePositiveBulk')->willReturn(['code' => 500, 'erreur' => 'db fail']);
        $this->flashBag->expects($this->once())->method('add');

        $response = $this->controller->toggleFauxPositifBulk(
            Request::create('/', 'POST', ['value' => '0', 'findingIds' => ['1', '2']]),
            self::GROUP,
            self::ARTIFACT,
            self::VERSION,
            self::RULE_REF,
        );

        $this->assertSame(302, $response->getStatusCode());
    }

    public function testToggleFauxPositifBulkFlashesSuccessOnUpdate(): void
    {
        $this->csrfManager->method('isTokenValid')->willReturn(true);
        $this->stubProjectAccessible();
        $this->scanRepo->method('findLatestForProject')->willReturn($this->makeScan());
        $this->findingRepo->method('setFalsePositiveBulk')
            ->willReturn(['code' => 200, 'erreur' => '', 'nb_updated' => 2]);
        $this->flashBag->expects($this->once())->method('add');

        $response = $this->controller->toggleFauxPositifBulk(
            Request::create('/', 'POST', ['value' => '0', 'findingIds' => ['1', '2']]),
            self::GROUP,
            self::ARTIFACT,
            self::VERSION,
            self::RULE_REF,
        );

        $this->assertSame(302, $response->getStatusCode());
    }
}
