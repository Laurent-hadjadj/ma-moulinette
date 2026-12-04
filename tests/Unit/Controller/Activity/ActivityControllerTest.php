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

namespace App\Tests\Unit\Controller\Activity;

use App\Controller\Activity\ActivityController;
use App\Entity\{Activity, ActivityHistorique};
use App\Service\UserAgent\UserAgentTrackingFacade;
use App\Repository\{ActivityHistoriqueRepository, ActivityRepository};
use App\Service\ClientService;
use App\Service\CronSupervision\CronSupervisionGuard;
use App\Service\PdfExportService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Flash\FlashBag;
use Symfony\Component\HttpFoundation\Session\Session;
use Twig\Environment;

#[AllowMockObjectsWithoutExpectations]
class ActivityControllerTest extends TestCase
{
    /** @var EntityManagerInterface&MockObject */         private MockObject $em;
    /** @var ClientService&MockObject */                  private MockObject $client;
    /** @var PdfExportService&MockObject */                private MockObject $pdfExportService;
    /** @var ParameterBagInterface&MockObject */          private MockObject $params;
    /** @var LoggerInterface&MockObject */                private MockObject $logger;
    /** @var ActivityRepository&MockObject */             private MockObject $activityRepo;
    /** @var ActivityHistoriqueRepository&MockObject */   private MockObject $historiqueRepo;
    /** @var Environment&MockObject */                    private MockObject $twig;
    /** @var FlashBag&MockObject */                       private MockObject $flashBag;

    /** @var UserAgentTrackingFacade&MockObject */        private MockObject $tracking;
    /** @var CronSupervisionGuard&MockObject */            private MockObject $cronGuard;

    private ActivityController $controller;

    protected function setUp(): void
    {
        $this->em = $this->createMock(EntityManagerInterface::class);
        $this->client = $this->createMock(ClientService::class);
        $this->pdfExportService = $this->createMock(PdfExportService::class);
        $this->params = $this->createMock(ParameterBagInterface::class);
        $this->logger = $this->createMock(LoggerInterface::class);
        $this->activityRepo = $this->createMock(ActivityRepository::class);
        $this->historiqueRepo = $this->createMock(ActivityHistoriqueRepository::class);
        $this->twig = $this->createMock(Environment::class);
        $this->flashBag = $this->createMock(FlashBag::class);
        $this->tracking = $this->createMock(UserAgentTrackingFacade::class);
        $this->cronGuard = $this->createMock(CronSupervisionGuard::class);
        // Pas de valeur par défaut ici : PHPUnit retient le PREMIER stub
        // configuré pour `lastRun()` sur tout appel suivant (matchers "any"
        // non remplaçables) - chaque test qui atteint ce code doit donc
        // configurer explicitement sa propre valeur.

        $this->params->method('get')->willReturnMap([
            ['logo.entreprise', 'logo.png'],
            ['marque.entreprise.short', 'MM'],
            ['marque.entreprise.long', 'Ma Moulinette'],
            ['environnement', 'test'],
            ['version', '2.0.0'],
            ['sonar.url', 'https://sonar.example.com'],
        ]);

        $this->em->method('getRepository')->willReturnMap([
            [Activity::class, $this->activityRepo],
            [ActivityHistorique::class, $this->historiqueRepo],
        ]);

        $session = $this->createMock(Session::class);
        $session->method('getFlashBag')->willReturn($this->flashBag);
        $requestStack = $this->createMock(RequestStack::class);
        $requestStack->method('getSession')->willReturn($session);

        $container = $this->createMock(ContainerInterface::class);
        $container->method('has')->willReturnMap([
            ['twig', true],
            ['request_stack', true],
            ['parameter_bag', true],
        ]);
        $container->method('get')->willReturnMap([
            ['twig', 1, $this->twig],
            ['request_stack', 1, $requestStack],
            ['parameter_bag', 1, $this->params],
        ]);

        $this->controller = new ActivityController(
            $this->em,
            $this->params,
            $this->client,
            $this->pdfExportService,
            $this->logger,
            $this->tracking,
            $this->cronGuard
        );
        $this->controller->setContainer($container);
    }

    public function testIndexRendersWithFlashWhenSonarFails(): void
    {
        $this->client->expects($this->once())
            ->method('httpActivity')
            ->willReturn(['code' => 503, 'erreur' => 'down']);

        $this->flashBag->expects($this->once())
            ->method('add')
            ->with('notice', $this->callback(fn($v) => $v['type'] === 'error'));

        $this->twig->expects($this->once())
            ->method('render')
            ->with('activity/index.html.twig', $this->anything())
            ->willReturn('<html>err</html>');

        $this->activityRepo->expects($this->never())->method('selectActivity');

        $response = $this->controller->index();

        $this->assertSame('<html>err</html>', (string) $response->getContent());
    }

    public function testIndexRendersWithWarningWhenAnalysesEmpty(): void
    {
        $this->client->method('httpActivity')->willReturn([
            'code' => 200,
            'json' => ['tasks' => [['executedAt' => '2026-04-10 10:00:00']]],
        ]);
        $this->activityRepo->expects($this->once())
            ->method('selectActivity')
            ->willReturn(['code' => 200, 'liste' => []]);

        $this->flashBag->expects($this->once())
            ->method('add')
            ->with('notice', $this->callback(fn($v) => $v['type'] === 'warning' && str_contains($v['message'], 'Aucune analyse en base')));

        $this->twig->expects($this->once())->method('render')->willReturn('<html>empty</html>');

        $this->controller->index();
    }

    public function testIndexRendersWithAlertWhenHistoriqueEmpty(): void
    {
        $this->client->method('httpActivity')->willReturn([
            'code' => 200,
            'json' => ['tasks' => [['executedAt' => '2026-04-10 10:00:00']]],
        ]);
        $this->activityRepo->method('selectActivity')->willReturn([
            'code' => 200,
            'liste' => [['foo' => 'bar']],
        ]);
        $this->activityRepo->method('dernierDate')->willReturn([
            'code' => 200,
            'liste' => ['date' => '2026-04-10 10:00:00'],
        ]);
        $this->historiqueRepo->expects($this->once())
            ->method('selectActivity')
            ->willReturn(['liste' => []]);

        $this->flashBag->expects($this->atLeastOnce())
            ->method('add');

        $this->twig->expects($this->once())
            ->method('render')
            ->willReturn('<html>no historique</html>');

        $response = $this->controller->index();

        $this->assertSame('<html>no historique</html>', (string) $response->getContent());
    }

    /**
     * MODIF 2026-11-30 : l'ancien message comparait la base à la dernière tâche SonarQube - toujours
     * positif par construction (collecte J-1), donc permanent et non informatif (jamais résolu par un
     * rafraîchissement manuel). Remplacé par un signal basé sur le heartbeat réel de la commande (page
     * de supervision des traitements planifiés) : heartbeat récent (< 26h) → message "à jour", quel que
     * soit l'écart de données lui-même.
     */
    public function testIndexFlashesInfoNoticeWhenCollecteHeartbeatIsFresh(): void
    {
        $this->client->method('httpActivity')->willReturn([
            'code' => 200,
            'json' => ['tasks' => [['executedAt' => '2026-04-20 10:00:00']]],
        ]);
        $this->activityRepo->method('selectActivity')->willReturn([
            'code' => 200,
            'liste' => [['foo' => 'bar']],
        ]);
        $this->activityRepo->method('dernierDate')->willReturn([
            'code' => 200,
            'liste' => ['date' => '2026-04-10 10:00:00'],
        ]);
        $this->historiqueRepo->method('selectActivity')->willReturn([
            'liste' => [[
                'max_time' => '2026-04-10 10:00:00',
                'date_enregistrement' => '2026-04-10 10:00:00',
            ]],
        ]);
        $this->cronGuard->method('lastRun')->willReturn(new \DateTimeImmutable('-1 hour'));

        $capturedFlashes = [];
        $this->flashBag->method('add')->willReturnCallback(
            function ($type, $value) use (&$capturedFlashes): void {
                $capturedFlashes[] = $value['message'];
            }
        );

        $this->twig->expects($this->once())->method('render')->willReturn('<html>ok</html>');

        $this->controller->index();

        $joined = implode(' | ', $capturedFlashes);
        $this->assertStringContainsString('collecte automatique est active', $joined);
        $this->assertStringNotContainsString('ne semble plus', $joined);
    }

    /**
     * MODIF 2026-11-30 : heartbeat ancien (> 26h, cf. EXPECTED_COLLECTE_INTERVAL_SECONDS) → vraie panne
     * de la commande planifiée, le seul cas qui doit déclencher un avertissement.
     */
    public function testIndexFlashesWarningNoticeWhenCollecteHeartbeatIsStale(): void
    {
        $this->client->method('httpActivity')->willReturn([
            'code' => 200,
            'json' => ['tasks' => [['executedAt' => '2026-04-20 10:00:00']]],
        ]);
        $this->activityRepo->method('selectActivity')->willReturn([
            'code' => 200,
            'liste' => [['foo' => 'bar']],
        ]);
        $this->activityRepo->method('dernierDate')->willReturn([
            'code' => 200,
            'liste' => ['date' => '2026-04-10 10:00:00'],
        ]);
        $this->historiqueRepo->method('selectActivity')->willReturn([
            'liste' => [[
                'max_time' => '2026-04-10 10:00:00',
                'date_enregistrement' => '2026-04-10 10:00:00',
            ]],
        ]);
        $this->cronGuard->method('lastRun')->willReturn(new \DateTimeImmutable('-3 days'));

        $capturedFlashes = [];
        $this->flashBag->method('add')->willReturnCallback(
            function ($type, $value) use (&$capturedFlashes): void {
                $capturedFlashes[] = $value['message'];
            }
        );

        $this->twig->expects($this->once())->method('render')->willReturn('<html>ok</html>');

        $this->controller->index();

        $joined = implode(' | ', $capturedFlashes);
        $this->assertStringContainsString("ne semble plus s'exécuter", $joined);
        $this->assertStringContainsString('supervision des traitements planifiés', $joined);
    }

    /** ====================================================================
     * formatDateLettres (Top 10 des pics d'analyse)
     * ==================================================================== */

    private function callFormatDateLettres(\DateTimeImmutable $date): string
    {
        $reflection = new \ReflectionMethod(ActivityController::class, 'formatDateLettres');
        return $reflection->invoke(null, $date);
    }

    public function testFormatDateLettresMonday(): void
    {
        $this->assertSame('Lundi 23 novembre', $this->callFormatDateLettres(new \DateTimeImmutable('2026-11-23')));
    }

    public function testFormatDateLettresNoLeadingZeroOnDay(): void
    {
        $this->assertSame('Dimanche 1 novembre', $this->callFormatDateLettres(new \DateTimeImmutable('2026-11-01')));
    }

    public function testFormatDateLettresAccentedMonth(): void
    {
        $this->assertSame('Lundi 2 février', $this->callFormatDateLettres(new \DateTimeImmutable('2026-02-02')));
        $this->assertSame('Samedi 1 août', $this->callFormatDateLettres(new \DateTimeImmutable('2026-08-01')));
    }
}
