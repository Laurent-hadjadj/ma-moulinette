<?php

/*
 *  Ma-Moulinette
 *  --------------
 *  Copyright © 2015-2026
 *  Laurent HADJADJ <laurent_h@me.com>.
 *  Licensed under the GNU AGPL 3.0 or later (AGPL-3.0-or-later).
 *  ---
 *  Vous pouvez obtenir une copie de la licence à l'adresse suivante :
 *  https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

// MODIF 2026-06-09 : déplacé depuis Admin/ — AdminMetricsController fusionné dans StatistiqueController
namespace App\Tests\Unit\Controller\Statistique;

use App\Controller\Statistique\StatistiqueController;
use App\Entity\Utilisateur;
use App\Service\MesProjets;
use App\Service\UserAgent\{UserAgentAnalysisService, UserAgentTrackingFacade};
use Doctrine\DBAL\{Connection, Result, Statement};
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Symfony\Component\HttpFoundation\{RedirectResponse, RequestStack};
use Symfony\Component\HttpFoundation\Session\Flash\FlashBag;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Psr\Log\LoggerInterface;
use Twig\Environment;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

#[AllowMockObjectsWithoutExpectations]
class StatistiqueControllerTest extends TestCase
{
    /** @var EntityManagerInterface&MockObject */    private MockObject $em;
    /** @var ParameterBagInterface&MockObject */     private MockObject $params;
    /** @var Environment&MockObject */               private MockObject $twig;
    /** @var Connection&MockObject */                private MockObject $connection;
    /** @var Statement&MockObject */                 private MockObject $statement;
    /** @var Result&MockObject */                    private MockObject $result;
    /** @var UserAgentTrackingFacade&MockObject */   private MockObject $tracking;
    /** @var UserAgentAnalysisService&MockObject */  private MockObject $analysis;
    /** @var MesProjets&MockObject */                private MockObject $mesProjets;
    /** @var TokenStorageInterface&MockObject */     private MockObject $tokenStorage;
    /** @var TokenInterface&MockObject */            private MockObject $token;
    /** @var FlashBag&MockObject */                  private MockObject $flashBag;

    /** @var LoggerInterface&MockObject */           private MockObject $logger;

    private StatistiqueController $controller;

    protected function setUp(): void
    {
        $this->em = $this->createMock(EntityManagerInterface::class);
        $this->params = $this->createMock(ParameterBagInterface::class);
        $this->twig = $this->createMock(Environment::class);
        $this->connection = $this->createMock(Connection::class);
        $this->statement = $this->createMock(Statement::class);
        $this->result = $this->createMock(Result::class);
        $this->tracking = $this->createMock(UserAgentTrackingFacade::class);
        $this->analysis = $this->createMock(UserAgentAnalysisService::class);
        $this->mesProjets = $this->createMock(MesProjets::class);
        $this->tokenStorage = $this->createMock(TokenStorageInterface::class);
        $this->token = $this->createMock(TokenInterface::class);
        $this->tokenStorage->method('getToken')->willReturn($this->token);
        $this->flashBag = $this->createMock(FlashBag::class);

        $this->params->method('get')->willReturnMap([
            ['logo.entreprise', 'logo.png'],
            ['marque.entreprise.short', 'MM'],
            ['marque.entreprise.long', 'Ma-Moulinette'],
            ['environnement', 'dev'],
            ['version', '2.0.0-RELEASE'],
            ['date', '2026-04-23'],
            // kernel.project_dir pointe vers un répertoire sans admin-stats.json
            ['kernel.project_dir', sys_get_temp_dir() . '/mm-test-no-stats'],
        ]);

        $this->em->method('getConnection')->willReturn($this->connection);
        $this->connection->method('prepare')->willReturn($this->statement);
        $this->statement->method('executeQuery')->willReturn($this->result);

        $this->logger = $this->createMock(LoggerInterface::class);

        $session = $this->createMock(Session::class);
        $session->method('getFlashBag')->willReturn($this->flashBag);
        $requestStack = $this->createMock(RequestStack::class);
        $requestStack->method('getSession')->willReturn($session);

        $container = $this->createMock(ContainerInterface::class);
        $container->method('has')->willReturnCallback(
            fn(string $id): bool => in_array($id, ['twig', 'parameter_bag', 'security.token_storage', 'request_stack'], true)
        );
        $container->method('get')->willReturnMap([
            ['twig', 1, $this->twig],
            ['parameter_bag', 1, $this->params],
            ['security.token_storage', 1, $this->tokenStorage],
            ['request_stack', 1, $requestStack],
        ]);

        $this->controller = new StatistiqueController(
            $this->params,
            $this->em,
            $this->tracking,
            $this->analysis,
            $this->mesProjets,
            $this->logger,
        );
        $this->controller->setContainer($container);
    }

    /**
     * @param array<int, string> $groupes
     */
    private function makeUser(array $groupes = ['TeamA']): Utilisateur
    {
        $user = new Utilisateur();
        $user->setCourriel('user@ma-moulinette.fr');
        $user->setListeGroupeFonctionnel($groupes);
        return $user;
    }

    // ===== adminDashboard() =====

    public function testAdminDashboardRendersWithBasicPgInfo(): void
    {
        $this->result->method('fetchAllAssociative')->willReturnOnConsecutiveCalls(
            [['version' => '16.2']],  // postgres_version
            [['total' => 42]],        // ma_moulinette_count
            [['total' => 55]],        // table_count
        );
        // pg_stat_activity + pg_stat_statements via executeQuery
        $this->connection->method('executeQuery')->willReturn($this->result);

        $this->twig->expects($this->once())
            ->method('render')
            ->with('statistique/dashboard.html.twig', $this->callback(
                fn($ctx) =>
                $ctx['postgresql_version'] === '16.2'
                    && $ctx['application_nombre_version'] === 42
                    && $ctx['application_table'] === 55
                    && isset($ctx['php'])
                    && isset($ctx['php_version'])
            ))
            ->willReturn('<html>dashboard</html>');

        $response = $this->controller->adminDashboard();

        $this->assertSame('<html>dashboard</html>', (string) $response->getContent());
    }

    public function testAdminDashboardFallsBackWhenPgStatActivityAbsent(): void
    {
        $this->result->method('fetchAllAssociative')->willReturnOnConsecutiveCalls(
            [['version' => '16.2']],
            [['total' => 1]],
            [['total' => 50]],
        );

        // pg_stat_activity absent → exception → null transmis au template. Les 3 premiers appels
        // (postgres_version, ma_moulinette_count, table_count) ne sont pas protégés par un try/catch
        // dans le contrôleur : eux seuls doivent réussir, pg_stat_activity (4ᵉ appel) et
        // pg_stat_statements (5ᵉ) peuvent échouer sans faire planter le test.
        $this->connection->method('executeQuery')->willReturnCallback(
            function () {
                static $appel = 0;
                $appel++;
                if ($appel <= 3) {
                    return $this->result;
                }
                throw new \RuntimeException('function get_pg_stat_activity() does not exist');
            }
        );

        $this->twig->expects($this->once())
            ->method('render')
            ->with('statistique/dashboard.html.twig', $this->callback(
                fn($ctx) =>
                $ctx['pg_stat_activity_idle'] === null
                    && $ctx['pg_stat_activity_not_idle'] === null
            ))
            ->willReturn('<html>dashboard-fallback</html>');

        $response = $this->controller->adminDashboard();

        $this->assertSame('<html>dashboard-fallback</html>', (string) $response->getContent());
    }

    public function testAdminDashboardPgStatActivityAndStatementsPresent(): void
    {
        $pgStatRow = [['idle_count' => 3, 'not_idle_count' => 2]];
        $pgStmtRow = [['avg_exec_s' => 0.12, 'min_exec_s' => 0.01, 'max_exec_s' => 1.5, 'stddev_exec_s' => 0.08]];

        $this->result->method('fetchAllAssociative')->willReturnOnConsecutiveCalls(
            [['version' => '16.2']],
            [['total' => 5]],
            [['total' => 40]],
        );

        $resultActivity = $this->createMock(Result::class);
        $resultActivity->method('fetchAllAssociative')->willReturn($pgStatRow);

        $resultStatements = $this->createMock(Result::class);
        $resultStatements->method('fetchAllAssociative')->willReturn($pgStmtRow);

        // 3 premiers appels (postgres_version, ma_moulinette_count, table_count) non protégés par
        // try/catch dans le contrôleur : doivent réussir avant pg_stat_activity/pg_stat_statements.
        $this->connection->method('executeQuery')
            ->willReturnOnConsecutiveCalls($this->result, $this->result, $this->result, $resultActivity, $resultStatements);

        $this->twig->expects($this->once())
            ->method('render')
            ->with('statistique/dashboard.html.twig', $this->callback(
                fn($ctx) =>
                $ctx['pg_stat_activity_idle'] === 3
                    && $ctx['pg_stat_activity_not_idle'] === 2
                    && $ctx['pg_stat_statements'] === $pgStmtRow[0]
            ))
            ->willReturn('<html>ok</html>');

        $this->controller->adminDashboard();
    }

    public function testAdminDashboardCodeStatsArraysPresent(): void
    {
        $this->result->method('fetchAllAssociative')->willReturn([['version' => '16.2', 'total' => 0]]);
        $this->connection->method('executeQuery')->willReturn($this->result);

        $this->twig->expects($this->once())
            ->method('render')
            ->with('statistique/dashboard.html.twig', $this->callback(
                fn($ctx) =>
                array_key_exists('html', $ctx)
                    && array_key_exists('php', $ctx)
                    && array_key_exists('css', $ctx)
                    && array_key_exists('js', $ctx)
                    && array_key_exists('md', $ctx)
                    && array_key_exists('sql', $ctx)
                    && array_key_exists('migration', $ctx)
                    && isset($ctx['html']['fichier'])
                    && isset($ctx['php']['code'])
                    // nouvelles variables dynamic-stats
                    && array_key_exists('stats_generated_at', $ctx)
                    && array_key_exists('phpunit_unit', $ctx)
                    && array_key_exists('phpunit_integration', $ctx)
            ))
            ->willReturn('<html>code-stats</html>');

        $this->controller->adminDashboard();
    }

    public function testAdminDashboardFallsBackToHardcodedWhenNoStatsFile(): void
    {
        $this->result->method('fetchAllAssociative')->willReturn([['version' => '16.2', 'total' => 0]]);
        $this->connection->method('executeQuery')->willReturn($this->result);

        $this->twig->expects($this->once())
            ->method('render')
            ->with('statistique/dashboard.html.twig', $this->callback(
                fn($ctx) =>
                $ctx['stats_generated_at'] === null
                    && $ctx['phpunit_unit'] === null
                    // fallback : valeurs hardcodées connues
                    && $ctx['php']['fichier'] === 64
                    && $ctx['html']['code'] === 3389
            ))
            ->willReturn('<html>fallback-hardcoded</html>');

        $this->controller->adminDashboard();
    }

    public function testAdminDashboardUsesStatsFileWhenAvailable(): void
    {
        // Préparer un répertoire + fichier JSON temporaire
        $tmpDir   = sys_get_temp_dir() . '/mm-test-with-stats';
        $varDir   = $tmpDir . '/var';
        @mkdir($varDir, 0777, true);
        $jsonFile = $varDir . '/admin-stats.json';

        file_put_contents($jsonFile, json_encode([
            'generated_at' => '2026-06-08T10:00:00+00:00',
            'cloc' => [
                'php'  => ['fichier' => 99, 'code' => 1111, 'comment' => 222, 'vide' => 333, 'total' => 1666],
                'html' => ['fichier' => 5,  'code' => 500,  'comment' => 50,  'vide' => 50,  'total' => 600],
                'css'  => ['fichier' => 3,  'code' => 300,  'comment' => 30,  'vide' => 30,  'total' => 360],
                'js'   => ['fichier' => 4,  'code' => 400,  'comment' => 40,  'vide' => 40,  'total' => 480],
                'md'   => ['fichier' => 2,  'code' => 200,  'comment' => 0,   'vide' => 20,  'total' => 220],
                'sql'  => ['fichier' => 60, 'code' => 2000, 'comment' => 400, 'vide' => 200, 'total' => 2600],
                'migration' => ['fichier' => 1, 'code' => 10, 'comment' => 0, 'vide' => 2, 'total' => 12],
            ],
            'tests' => [
                'unit'        => ['count' => 2854],
                'integration' => ['count' => 455],
            ],
        ]));

        // Recréer le controller avec kernel.project_dir pointant vers le répertoire temporaire
        $params = $this->createMock(ParameterBagInterface::class);
        $params->method('get')->willReturnMap([
            ['logo.entreprise', 'logo.png'],
            ['marque.entreprise.short', 'MM'],
            ['marque.entreprise.long', 'Ma-Moulinette'],
            ['environnement', 'dev'],
            ['version', '2.0.0-RELEASE'],
            ['date', '2026-04-23'],
            ['kernel.project_dir', $tmpDir],
        ]);

        $container = $this->createMock(\Symfony\Component\DependencyInjection\ContainerInterface::class);
        $container->method('has')->willReturnCallback(
            fn(string $id): bool => in_array($id, ['twig', 'parameter_bag'], true)
        );
        $container->method('get')->willReturnMap([
            ['twig', 1, $this->twig],
            ['parameter_bag', 1, $params],
        ]);

        $ctrl = new StatistiqueController($params, $this->em, $this->tracking, $this->analysis, $this->mesProjets, $this->logger);
        $ctrl->setContainer($container);

        $this->result->method('fetchAllAssociative')->willReturn([['version' => '16.2', 'total' => 0]]);
        $this->connection->method('executeQuery')->willReturn($this->result);

        $this->twig->expects($this->once())
            ->method('render')
            ->with('statistique/dashboard.html.twig', $this->callback(
                fn($ctx) =>
                $ctx['stats_generated_at'] === '2026-06-08T10:00:00+00:00'
                    && $ctx['phpunit_unit'] === 2854
                    && $ctx['phpunit_integration'] === 455
                    && $ctx['php']['fichier'] === 99
                    && $ctx['sql']['fichier'] === 60
            ))
            ->willReturn('<html>dynamic-stats</html>');

        $ctrl->adminDashboard();

        // Nettoyage
        @unlink($jsonFile);
        @rmdir($varDir);
        @rmdir($tmpDir);
    }

    public function testAdminDashboardAppVersionSplit(): void
    {
        $this->result->method('fetchAllAssociative')->willReturn([['version' => '16.2', 'total' => 0]]);
        $this->connection->method('executeQuery')->willReturn($this->result);

        $this->twig->expects($this->once())
            ->method('render')
            ->with('statistique/dashboard.html.twig', $this->callback(
                fn($ctx) =>
                $ctx['application_local_version'] === '2.0.0'
                    && $ctx['app_version'] === '2.0.0-RELEASE'
            ))
            ->willReturn('<html>ok</html>');

        $this->controller->adminDashboard();
    }

    // ===== adminStats() =====

    /**
     * @param array<string, array<int, array{total: int}>> $overrides
     */
    private function stubStatsQueries(array $overrides = []): void
    {
        $defaults = [
            'utilisateur_count'    => [['total' => 5]],
            'projet_count'         => [['total' => 10]],
            'profile_count'        => [['total' => 3]],
            'rule_count'           => [['total' => 500]],
            'historique_count'     => [['total' => 200]],
            'anomalie_count'       => [['total' => 8]],
            'mesure_signalement'   => [['total' => 1000]],
            'mesure_bug'           => [['total' => 400]],
            'mesure_vulnerability' => [['total' => 150]],
            'mesure_code_smell'    => [['total' => 450]],
            'mesure_lines'         => [['total' => 3]],
        ];
        $rows = array_merge($defaults, $overrides);

        // 11 executeQuery() appels séquentiels, chacun lit la valeur suivante via le même mock Result
        // (fetchAllAssociative lui-même consomme ses 11 valeurs consécutives).
        $this->result->method('fetchAllAssociative')->willReturnOnConsecutiveCalls(...array_values($rows));

        // 12ᵉ appel executeQuery() : requête mesures lignes/tests, un Result distinct.
        $mesuresResult = $this->createMock(Result::class);
        $mesuresResult->method('fetchAllAssociative')->willReturn([
            ['lines' => 2000, 'tests' => 300, 'date_enregistrement' => '2026-06-01'],
            ['lines' => 1500, 'tests' => 200, 'date_enregistrement' => '2026-05-15'],
            ['lines' => 500,  'tests' => 50,  'date_enregistrement' => '2026-04-01'],
        ]);
        $this->connection->method('executeQuery')->willReturnOnConsecutiveCalls(
            $this->result, $this->result, $this->result, $this->result, $this->result,
            $this->result, $this->result, $this->result, $this->result, $this->result,
            $this->result,
            $mesuresResult,
        );
    }

    public function testAdminStatsRendersWithAllMetrics(): void
    {
        $this->stubStatsQueries();

        $this->twig->expects($this->once())
            ->method('render')
            ->with('statistique/ma-moulinette.html.twig', $this->callback(
                fn($ctx) =>
                $ctx['application_utilisateur'] === 5
                    && $ctx['projet_projet'] === 10
                    && $ctx['projet_profile'] === 3
                    && $ctx['projet_regle'] === 500
                    && $ctx['projet_historique'] === 200
                    && $ctx['projet_anomalie'] === 8
                    && $ctx['mesure_bug'] === 400
                    && $ctx['mesure_vulnerability'] === 150
                    && $ctx['mesure_code_smell'] === 450
                    && $ctx['projet_line'] === 4000
                    && $ctx['projet_test'] === 550
            ))
            ->willReturn('<html>stats</html>');

        $response = $this->controller->adminStats();

        $this->assertSame('<html>stats</html>', (string) $response->getContent());
    }

    public function testAdminStatsChartDataIsValidJson(): void
    {
        $this->stubStatsQueries();

        $capturedCtx = [];
        $this->twig->method('render')
            ->willReturnCallback(function (string $tpl, array $ctx) use (&$capturedCtx): string {
                $capturedCtx = $ctx;
                return '<html>ok</html>';
            });

        $this->controller->adminStats();

        $this->assertIsString($capturedCtx['chart_anomalies']);
        $this->assertIsString($capturedCtx['chart_projets']);

        $anomalies = json_decode($capturedCtx['chart_anomalies'], true);
        $projets   = json_decode($capturedCtx['chart_projets'],   true);

        $this->assertArrayHasKey('labels', $anomalies);
        $this->assertArrayHasKey('data',   $anomalies);
        $this->assertArrayHasKey('colors', $anomalies);
        $this->assertCount(3, $anomalies['data']);

        $this->assertArrayHasKey('labels', $projets);
        $this->assertArrayHasKey('data',   $projets);
        $this->assertCount(4, $projets['data']);
    }

    public function testAdminStatsChartAnomaliesDataMatchesMesures(): void
    {
        $this->stubStatsQueries([
            'mesure_bug'           => [['total' => 10]],
            'mesure_vulnerability' => [['total' => 5]],
            'mesure_code_smell'    => [['total' => 20]],
        ]);

        $capturedCtx = [];
        $this->twig->method('render')
            ->willReturnCallback(function (string $tpl, array $ctx) use (&$capturedCtx): string {
                $capturedCtx = $ctx;
                return '<html>ok</html>';
            });

        $this->controller->adminStats();

        $anomalies = json_decode($capturedCtx['chart_anomalies'], true);
        $this->assertSame([10, 5, 20], $anomalies['data']);
    }

    public function testAdminStatsWhenNoMesuresLineIsZero(): void
    {
        $this->stubStatsQueries([
            'mesure_lines' => [['total' => 0]],
        ]);

        $this->twig->expects($this->once())
            ->method('render')
            ->with('statistique/ma-moulinette.html.twig', $this->callback(
                fn($ctx) =>
                $ctx['projet_line'] === 0
                    && $ctx['projet_test'] === 0
            ))
            ->willReturn('<html>no-mesures</html>');

        $this->controller->adminStats();
    }

    public function testAdminStatsZeroAnomaliesDoNotBreakChart(): void
    {
        $this->stubStatsQueries([
            'mesure_bug'           => [['total' => 0]],
            'mesure_vulnerability' => [['total' => 0]],
            'mesure_code_smell'    => [['total' => 0]],
        ]);

        $capturedCtx = [];
        $this->twig->method('render')
            ->willReturnCallback(function (string $tpl, array $ctx) use (&$capturedCtx): string {
                $capturedCtx = $ctx;
                return '<html>ok</html>';
            });

        $this->controller->adminStats();

        $anomalies = json_decode($capturedCtx['chart_anomalies'], true);
        $this->assertSame([0, 0, 0], $anomalies['data']);
    }

    public function testAdminStatsGenericRenderVarsPresent(): void
    {
        $this->stubStatsQueries();

        $capturedCtx = [];
        $this->twig->method('render')
            ->willReturnCallback(function (string $tpl, array $ctx) use (&$capturedCtx): string {
                $capturedCtx = $ctx;
                return '<html>ok</html>';
            });

        $this->controller->adminStats();

        $this->assertArrayHasKey('logo_entreprise', $capturedCtx);
        $this->assertArrayHasKey('marque_entreprise_short', $capturedCtx);
        $this->assertArrayHasKey('version', $capturedCtx);
        $this->assertArrayHasKey('env', $capturedCtx);
        $this->assertArrayHasKey('date_copyright', $capturedCtx);
        $this->assertSame('MM', $capturedCtx['marque_entreprise_short']);
        $this->assertSame('2.0.0-RELEASE', $capturedCtx['version']);
    }

    // ===== statistique() — page hub =====

    public function testStatistiqueRendersIndexTemplate(): void
    {
        $this->tracking->expects($this->once())->method('track')->with('STATISTIQUES');

        $this->twig->expects($this->once())
            ->method('render')
            ->with('statistique/index.html.twig', $this->isArray())
            ->willReturn('<html>index</html>');

        $response = $this->controller->statistique();
        $this->assertSame('<html>index</html>', (string) $response->getContent());
    }

    public function testStatistiquePassesGenericRenderVars(): void
    {
        $capturedCtx = [];
        $this->twig->method('render')
            ->willReturnCallback(function (string $tpl, array $ctx) use (&$capturedCtx): string {
                $capturedCtx = $ctx;
                return '<html>ok</html>';
            });

        $this->controller->statistique();

        $this->assertArrayHasKey('logo_entreprise', $capturedCtx);
        $this->assertArrayHasKey('version', $capturedCtx);
        $this->assertArrayHasKey('env', $capturedCtx);
        $this->assertArrayHasKey('date_copyright', $capturedCtx);
        $this->assertSame('MM', $capturedCtx['marque_entreprise_short']);
    }

    // ===== statistiquesProjet() =====
    // MODIF 2026-07-22 : verrouille le fix de périmètre — cette page remontait
    // jusqu'ici les métriques de TOUS les projets à n'importe quel utilisateur
    // authentifié, sans filtrage par groupe fonctionnel.

    public function testStatistiquesProjetFlashesWarningWhenNoGroupeFonctionnel(): void
    {
        $this->token->method('getUser')->willReturn($this->makeUser([]));

        $this->mesProjets->expects($this->never())->method('liste');

        $capturedCtx = [];
        $this->twig->expects($this->once())
            ->method('render')
            ->with('statistique/projet.html.twig', $this->callback(function ($ctx) use (&$capturedCtx) {
                $capturedCtx = $ctx;
                return true;
            }))
            ->willReturn('<html>no-groupe</html>');

        $this->controller->statistiquesProjet();

        $this->assertSame([], $capturedCtx['projets']);
    }

    public function testStatistiquesProjetFlashesWarningWhenNoProjetDansLePerimetre(): void
    {
        $this->token->method('getUser')->willReturn($this->makeUser(['TeamA']));

        $this->mesProjets->expects($this->once())
            ->method('liste')
            ->with(['TeamA'])
            ->willReturn(['code' => 406, 'projets' => []]);

        $this->em->expects($this->never())->method('getRepository');

        $this->twig->expects($this->once())
            ->method('render')
            ->with('statistique/projet.html.twig', $this->callback(fn($ctx) => $ctx['projets'] === []))
            ->willReturn('<html>no-projet</html>');

        $this->controller->statistiquesProjet();
    }

    /**
     * MODIF 2026-12-03 : helper commun aux tests statistiquesProjet() — câble getRepository()
     * sur 2 mocks distincts selon l'entité demandée (Historique vs DcScan), nécessaire depuis
     * l'ajout de la colonne "Socle" (2e appel à getRepository() dans la méthode).
     *
     * @param array<string, array{parent_label: string, parent_version: string}> $socleParMavenKey
     * @param array<string, array{critical: int, high: int, medium: int, low: int}> $vulnParMavenKey
     *
     * @return array{0: MockObject, 1: MockObject} [$historiqueRepo, $dcScanRepo]
     */
    private function mockHistoriqueEtDcScanRepos(array $socleParMavenKey = [], array $vulnParMavenKey = []): array
    {
        $historiqueRepo = $this->createMock(\App\Repository\HistoriqueRepository::class);
        $dcScanRepo = $this->createMock(\App\Repository\DcScanRepository::class);
        $dcScanRepo->method('findLatestSocleByMavenKeys')->willReturn($socleParMavenKey);
        $dcScanRepo->method('findLatestVulnCountsByMavenKeys')->willReturn($vulnParMavenKey);

        $this->em->method('getRepository')->willReturnCallback(
            fn(string $class) => match ($class) {
                \App\Entity\DcScan::class => $dcScanRepo,
                default => $historiqueRepo,
            }
        );

        return [$historiqueRepo, $dcScanRepo];
    }

    public function testStatistiquesProjetFiltersByPerimetreMavenKeys(): void
    {
        $this->token->method('getUser')->willReturn($this->makeUser(['TeamA']));

        $this->mesProjets->expects($this->once())
            ->method('liste')
            ->with(['TeamA'])
            ->willReturn([
                'code' => 200,
                'projets' => [['id' => 'fr.ma-moulinette:app-a'], ['id' => 'fr.ma-moulinette:app-b']],
            ]);

        [$historiqueRepo] = $this->mockHistoriqueEtDcScanRepos();
        $historiqueRepo->expects($this->once())
            ->method('selectAllProjetsDerniereSynthese')
            ->with(['fr.ma-moulinette:app-a', 'fr.ma-moulinette:app-b'])
            ->willReturn(['code' => 200, 'projets' => [['maven_key' => 'fr.ma-moulinette:app-a']]]);

        $capturedCtx = [];
        $this->twig->expects($this->once())
            ->method('render')
            ->with('statistique/projet.html.twig', $this->callback(function ($ctx) use (&$capturedCtx) {
                $capturedCtx = $ctx;
                return true;
            }))
            ->willReturn('<html>ok</html>');

        $this->controller->statistiquesProjet();

        $this->assertSame([['maven_key' => 'fr.ma-moulinette:app-a']], $capturedCtx['projets']);
        $this->assertSame(['TeamA'], $capturedCtx['liste_groupe_fonctionnel']);
    }

    /**
     * MODIF 2026-12-03 : colonne "Socle" — version simplifiée, pastille colorée par archétype
     * (couleur stable pour un même label, 2 labels différents -> 2 couleurs différentes), légende
     * triée par fréquence décroissante.
     */
    public function testStatistiquesProjetBuildsSocleLegendAndColorsByFrequency(): void
    {
        $this->token->method('getUser')->willReturn($this->makeUser(['TeamA']));

        $this->mesProjets->method('liste')->willReturn([
            'code' => 200,
            'projets' => [
                ['id' => 'fr.ma-moulinette:app-a'],
                ['id' => 'fr.ma-moulinette:app-b'],
                ['id' => 'fr.ma-moulinette:app-c'],
            ],
        ]);

        [$historiqueRepo] = $this->mockHistoriqueEtDcScanRepos([
            'fr.ma-moulinette:app-a' => ['parent_label' => 'java-config', 'parent_version' => '4.2.13-RELEASE'],
            'fr.ma-moulinette:app-b' => ['parent_label' => 'java-config', 'parent_version' => '4.2.13-RELEASE'],
            'fr.ma-moulinette:app-c' => ['parent_label' => 'springboot-config', 'parent_version' => '3.5.0-RELEASE'],
        ]);
        $historiqueRepo->method('selectAllProjetsDerniereSynthese')->willReturn([
            'code' => 200,
            'projets' => [
                ['maven_key' => 'fr.ma-moulinette:app-a'],
                ['maven_key' => 'fr.ma-moulinette:app-b'],
                ['maven_key' => 'fr.ma-moulinette:app-c'],
            ],
        ]);

        $capturedCtx = [];
        $this->twig->expects($this->once())->method('render')
            ->with('statistique/projet.html.twig', $this->callback(function ($ctx) use (&$capturedCtx) {
                $capturedCtx = $ctx;
                return true;
            }))
            ->willReturn('<html>ok</html>');

        $this->controller->statistiquesProjet();

        // java-config (2 projets) avant springboot-config (1 projet) dans la légende.
        $this->assertSame(['java-config', 'springboot-config'], array_column($capturedCtx['socle_legend'], 'label'));
        $this->assertNotSame(
            $capturedCtx['socle_legend'][0]['color'],
            $capturedCtx['socle_legend'][1]['color'],
            '2 socles différents doivent avoir 2 couleurs différentes'
        );

        $socleAppA = $capturedCtx['socle_par_projet']['fr.ma-moulinette:app-a'];
        $this->assertSame('4.2.13', $socleAppA['version_simple']);
        $this->assertSame('4.2.13-RELEASE', $socleAppA['version_full']);
        $this->assertSame($capturedCtx['socle_legend'][0]['color'], $socleAppA['color']);
    }

    /**
     * MODIF 2026-12-03 : un projet sans aucun scan Dependency-Check (ou sans socle déclaré) est
     * simplement absent de socle_par_projet — le template affiche alors un tiret (cf.
     * templates/statistique/projet.html.twig).
     */
    public function testStatistiquesProjetOmitsSocleForProjectWithoutDependencyCheckScan(): void
    {
        $this->token->method('getUser')->willReturn($this->makeUser(['TeamA']));

        $this->mesProjets->method('liste')->willReturn([
            'code' => 200,
            'projets' => [['id' => 'fr.ma-moulinette:app-standalone']],
        ]);

        [$historiqueRepo] = $this->mockHistoriqueEtDcScanRepos();
        $historiqueRepo->method('selectAllProjetsDerniereSynthese')->willReturn([
            'code' => 200,
            'projets' => [['maven_key' => 'fr.ma-moulinette:app-standalone']],
        ]);

        $capturedCtx = [];
        $this->twig->expects($this->once())->method('render')
            ->with('statistique/projet.html.twig', $this->callback(function ($ctx) use (&$capturedCtx) {
                $capturedCtx = $ctx;
                return true;
            }))
            ->willReturn('<html>ok</html>');

        $this->controller->statistiquesProjet();

        $this->assertSame([], $capturedCtx['socle_legend']);
        $this->assertArrayNotHasKey('fr.ma-moulinette:app-standalone', $capturedCtx['socle_par_projet']);
    }

    /**
     * MODIF 2026-12-03 : au-delà de 8 archétypes distincts, les suivants n'ont plus d'entrée de
     * légende dédiée (légende limitée à 8 entrées / 4 lignes).
     */
    public function testStatistiquesProjetLimitsSocleLegendToEightEntries(): void
    {
        $this->token->method('getUser')->willReturn($this->makeUser(['TeamA']));

        $mavenKeys = array_map(static fn(int $i): string => "fr.ma-moulinette:app-$i", range(1, 9));

        $this->mesProjets->method('liste')->willReturn([
            'code' => 200,
            'projets' => array_map(static fn(string $k): array => ['id' => $k], $mavenKeys),
        ]);

        // 9 archétypes distincts, chacun sur 1 seul projet (fréquence égale).
        $socles = [];
        foreach ($mavenKeys as $i => $k) {
            $socles[$k] = ['parent_label' => 'archetype-' . $i, 'parent_version' => '1.0.0-RELEASE'];
        }
        [$historiqueRepo] = $this->mockHistoriqueEtDcScanRepos($socles);
        $historiqueRepo->method('selectAllProjetsDerniereSynthese')->willReturn([
            'code' => 200,
            'projets' => array_map(static fn(string $k): array => ['maven_key' => $k], $mavenKeys),
        ]);

        $capturedCtx = [];
        $this->twig->expects($this->once())->method('render')
            ->with('statistique/projet.html.twig', $this->callback(function ($ctx) use (&$capturedCtx) {
                $capturedCtx = $ctx;
                return true;
            }))
            ->willReturn('<html>ok</html>');

        $this->controller->statistiquesProjet();

        $this->assertCount(8, $capturedCtx['socle_legend']);
        $this->assertCount(9, $capturedCtx['socle_par_projet']);
    }

    /**
     * MODIF 2026-12-11 : colonnes CRITICAL/HIGH/MEDIUM/LOW — un projet sans scan Dependency-Check
     * est simplement absent de dc_vuln_par_projet (le template affiche alors un tiret), même
     * convention que socle_par_projet.
     */
    public function testStatistiquesProjetPassesDcVulnCountsToTemplate(): void
    {
        $this->token->method('getUser')->willReturn($this->makeUser(['TeamA']));

        $this->mesProjets->method('liste')->willReturn([
            'code' => 200,
            'projets' => [['id' => 'fr.ma-moulinette:app-a'], ['id' => 'fr.ma-moulinette:app-standalone']],
        ]);

        [$historiqueRepo] = $this->mockHistoriqueEtDcScanRepos([], [
            'fr.ma-moulinette:app-a' => ['critical' => 2, 'high' => 0, 'medium' => 1, 'low' => 0],
        ]);
        $historiqueRepo->method('selectAllProjetsDerniereSynthese')->willReturn([
            'code' => 200,
            'projets' => [
                ['maven_key' => 'fr.ma-moulinette:app-a'],
                ['maven_key' => 'fr.ma-moulinette:app-standalone'],
            ],
        ]);

        $capturedCtx = [];
        $this->twig->expects($this->once())->method('render')
            ->with('statistique/projet.html.twig', $this->callback(function ($ctx) use (&$capturedCtx) {
                $capturedCtx = $ctx;
                return true;
            }))
            ->willReturn('<html>ok</html>');

        $this->controller->statistiquesProjet();

        $this->assertSame(
            ['critical' => 2, 'high' => 0, 'medium' => 1, 'low' => 0],
            $capturedCtx['dc_vuln_par_projet']['fr.ma-moulinette:app-a']
        );
        $this->assertArrayNotHasKey('fr.ma-moulinette:app-standalone', $capturedCtx['dc_vuln_par_projet']);
    }

    // ===== runBatchAnalysis() =====

    /**
     * Crée un partial mock du controller avec addFlash() court-circuité
     * et un container contenant uniquement le routeur (redirect ne nécessite pas twig).
     */
    private function buildControllerForBatch(): StatistiqueController
    {
        $router = $this->createMock(RouterInterface::class);
        $router->method('generate')->willReturn('/statistiques/utilisateur');

        $container = $this->createMock(ContainerInterface::class);
        $container->method('has')->willReturnCallback(
            fn(string $id): bool => in_array($id, ['twig', 'parameter_bag', 'router'], true)
        );
        $container->method('get')->willReturnMap([
            ['twig',          1, $this->twig],
            ['parameter_bag', 1, $this->params],
            ['router',        1, $router],
        ]);

        $ctrl = $this->getMockBuilder(StatistiqueController::class)
            ->setConstructorArgs([$this->params, $this->em, $this->tracking, $this->analysis, $this->mesProjets, $this->logger])
            ->onlyMethods(['addFlash'])
            ->getMock();
        $ctrl->setContainer($container);

        return $ctrl;
    }

    public function testRunBatchRedirectsToUtilisateurOnSuccess(): void
    {
        $ctrl = $this->buildControllerForBatch();
        $this->analysis->method('runBatch')
            ->willReturn(['code' => 200, 'processed' => 42, 'erreurs' => []]);

        $response = $ctrl->runBatchAnalysis();

        $this->assertSame('/statistiques/utilisateur', $response->getTargetUrl());
    }

    /**
     * Régression : en cas d'échec, runBatch() relaie la réponse du repository, qui porte
     * 'erreur' (message) et non 'erreurs' (liste). Le controller faisait count($exec['erreurs'])
     * sur cette clé absente -> TypeError (count(null)) en PHP 8.
     */
    public function testRunBatchRedirectsToUtilisateurOnError(): void
    {
        $ctrl = $this->buildControllerForBatch();
        $this->analysis->method('runBatch')
            ->willReturn(['code' => 500, 'erreur' => 'Échec de la requête selectPendingEvents().']);

        $response = $ctrl->runBatchAnalysis();

        $this->assertSame('/statistiques/utilisateur', $response->getTargetUrl());
    }

    /**
     * Réponse d'échec dégradée (ni 'erreur' ni 'erreurs') : le controller doit rester
     * silencieux plutôt que de lever une erreur sur une clé manquante.
     */
    public function testRunBatchRedirectsOnErrorWithoutErreurKey(): void
    {
        $ctrl = $this->buildControllerForBatch();
        $this->analysis->method('runBatch')
            ->willReturn(['code' => 500]);

        $response = $ctrl->runBatchAnalysis();

        $this->assertSame('/statistiques/utilisateur', $response->getTargetUrl());
    }

    public function testRunBatchCallsTrackingWithBatchKey(): void
    {
        $ctrl = $this->buildControllerForBatch();
        $this->tracking->expects($this->once())->method('track')->with('STATISTIQUES_BATCH');
        $this->analysis->method('runBatch')
            ->willReturn(['code' => 200, 'processed' => 0, 'erreurs' => []]);

        $ctrl->runBatchAnalysis();
    }

    /**
     * @return array<string, array{int|string|null, int}>
     */
    public static function batchManuelValuesProvider(): array
    {
        return [
            'Valeur par défaut (100)' => [100, 100],
            'Valeur null' => [null, 0],
            'Chaîne vide' => ['', 0],
        ];
    }

    /**
     * [Description for testRunBatchCallsAnalysisWithVariousProperties]
     *
     * @param int|string|null $propertyValue
     * @param int $expectedValue
     *
     * @return void
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    #[DataProvider('batchManuelValuesProvider')]
    public function testRunBatchCallsAnalysisWithVariousManuelProperties(int|string|null $propertyValue, int $expectedValue): void
    {
        // 1. Mock du ParameterBag
        $paramsMock = $this->createMock(ParameterBagInterface::class);
        $paramsMock->method('get')->willReturnCallback(function ($key) use ($propertyValue) {
            return match ($key) {
                'user.agent.batch.manuel' => $propertyValue,
                'logo.entreprise' => 'logo.png',
                'marque.entreprise.short' => 'MM',
                'marque.entreprise.long' => 'Ma-Moulinette',
                'environnement' => 'dev',
                'version' => '2.0.0-RELEASE',
                'date' => '2026-04-23',
                'kernel.project_dir' => sys_get_temp_dir() . '/mm-test-no-stats',
                default => null,
            };
        });

        // 2. Mock du Router
        $routerMock = $this->createMock(RouterInterface::class);
        $routerMock->method('generate')->willReturn('/statistiques/utilisateur');

        // 3. Création du contrôleur
        $ctrl = $this->getMockBuilder(StatistiqueController::class)
            ->setConstructorArgs([
                $paramsMock,
                $this->em,
                $this->tracking,
                $this->analysis,
                $this->mesProjets,
                $this->logger,
            ])
            ->onlyMethods(['addFlash'])
            ->getMock();

        // 4. Configuration du container
        $container = $this->createMock(ContainerInterface::class);
        $container->method('has')->willReturnCallback(
            fn(string $id): bool => in_array($id, ['twig', 'parameter_bag', 'router'], true)
        );
        $container->method('get')->willReturnMap([
            ['twig', 1, $this->twig],
            ['parameter_bag', 1, $paramsMock],
            ['router', 1, $routerMock],
        ]);
        $ctrl->setContainer($container);

        // 5. Configuration du mock de analysis
        $this->analysis->expects($this->once())
            ->method('runBatch')
            ->with($expectedValue)
            ->willReturn(['code' => 200, 'processed' => $expectedValue, 'erreurs' => []]);

        // 6. Exécution du test
        $ctrl->runBatchAnalysis();
    }
}
