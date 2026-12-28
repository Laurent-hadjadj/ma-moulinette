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

namespace App\Tests\Unit\Controller\Auth;

use App\Controller\Auth\MfaController;
use App\Entity\Utilisateur;
use App\Repository\UtilisateurRepository;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Scheb\TwoFactorBundle\Security\TwoFactor\Provider\Totp\TotpAuthenticatorInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Flash\FlashBagInterface;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

#[AllowMockObjectsWithoutExpectations]
class MfaControllerTest extends TestCase
{
    /** @var LoggerInterface&MockObject */               private MockObject $logger;
    /** @var TotpAuthenticatorInterface&MockObject */    private MockObject $totpAuthenticator;
    /** @var UtilisateurRepository&MockObject */         private MockObject $utilisateurRepo;
    /** @var TokenStorageInterface&MockObject */         private MockObject $tokenStorage;
    /** @var CsrfTokenManagerInterface&MockObject */     private MockObject $csrfManager;
    /** @var FlashBagInterface&MockObject */             private MockObject $flashBag;
    /** @var RouterInterface&MockObject */               private MockObject $router;

    private MfaController $controller;

    protected function setUp(): void
    {
        $this->logger = $this->createMock(LoggerInterface::class);
        $this->totpAuthenticator = $this->createMock(TotpAuthenticatorInterface::class);
        $this->utilisateurRepo = $this->createMock(UtilisateurRepository::class);
        $this->tokenStorage = $this->createMock(TokenStorageInterface::class);
        $this->csrfManager = $this->createMock(CsrfTokenManagerInterface::class);

        $this->flashBag = $this->createMock(FlashBagInterface::class);
        $session = $this->createMock(Session::class);
        $session->method('getFlashBag')->willReturn($this->flashBag);
        $requestStack = $this->createMock(RequestStack::class);
        $requestStack->method('getSession')->willReturn($session);

        $this->router = $this->createMock(RouterInterface::class);
        $this->router->method('generate')->willReturnMap([
            ['2fa_login', [], 1, '/2fa'],
            ['login', [], 1, '/login'],
        ]);

        $container = $this->createMock(ContainerInterface::class);
        $container->method('has')->willReturnCallback(
            fn(string $id): bool => in_array($id, [
                'security.token_storage', 'security.csrf.token_manager', 'request_stack', 'router',
            ], true)
        );
        $container->method('get')->willReturnMap([
            ['security.token_storage', 1, $this->tokenStorage],
            ['security.csrf.token_manager', 1, $this->csrfManager],
            ['request_stack', 1, $requestStack],
            ['router', 1, $this->router],
        ]);

        $this->controller = new MfaController($this->logger, $this->totpAuthenticator);
        $this->controller->setContainer($container);
    }

    /* ============ demarrer ============ */

    public function testDemarrerGenereUnSecretEtUnQrCode(): void
    {
        $this->stubTokenStorageUser($this->makeUser());
        $this->totpAuthenticator->method('generateSecret')->willReturn('SECRET123');
        $this->totpAuthenticator->method('getQRContent')->willReturn('otpauth://totp/test');

        $response = $this->controller->demarrer($this->requestWithSession());
        $data = json_decode((string) $response->getContent(), true);

        $this->assertSame(200, $data['code']);
        $this->assertSame('SECRET123', $data['secret']);
        $this->assertStringContainsString('<svg', $data['qr_svg']);
    }

    /* ============ confirmer ============ */

    public function testConfirmerReturns400OnInvalidJson(): void
    {
        $response = $this->controller->confirmer($this->jsonRequest('garbage'), $this->utilisateurRepo);
        $data = json_decode((string) $response->getContent(), true);

        $this->assertSame(400, $data['code']);
    }

    public function testConfirmerReturns400WhenNoSecretInSession(): void
    {
        $this->stubTokenStorageUser($this->makeUser());

        $response = $this->controller->confirmer($this->jsonRequest(['code' => '123456']), $this->utilisateurRepo);
        $data = json_decode((string) $response->getContent(), true);

        $this->assertSame(400, $data['code']);
    }

    public function testConfirmerReturns422WhenCodeIsInvalid(): void
    {
        $this->stubTokenStorageUser($this->makeUser());
        $this->totpAuthenticator->method('checkCode')->willReturn(false);

        $request = $this->jsonRequest(['code' => '000000']);
        $request->getSession()->set('mfa_pending_secret', 'SECRET123');

        $response = $this->controller->confirmer($request, $this->utilisateurRepo);
        $data = json_decode((string) $response->getContent(), true);

        $this->assertSame(422, $data['code']);
    }

    public function testConfirmerHappyPath(): void
    {
        $this->stubTokenStorageUser($this->makeUser());
        $this->totpAuthenticator->method('checkCode')->willReturn(true);
        $this->utilisateurRepo->expects($this->once())
            ->method('enableTotp')
            ->with('u@ma-moulinette.fr', 'SECRET123')
            ->willReturn(['code' => 200, 'erreur' => '']);

        $request = $this->jsonRequest(['code' => '123456']);
        $request->getSession()->set('mfa_pending_secret', 'SECRET123');

        $response = $this->controller->confirmer($request, $this->utilisateurRepo);
        $data = json_decode((string) $response->getContent(), true);

        $this->assertSame(200, $data['code']);
        $this->assertFalse($request->getSession()->has('mfa_pending_secret'));
    }

    public function testConfirmerReturnsErrorWhenPersistenceFails(): void
    {
        $this->stubTokenStorageUser($this->makeUser());
        $this->totpAuthenticator->method('checkCode')->willReturn(true);
        $this->utilisateurRepo->method('enableTotp')->willReturn(['code' => 500, 'erreur' => 'db fail']);

        $request = $this->jsonRequest(['code' => '123456']);
        $request->getSession()->set('mfa_pending_secret', 'SECRET123');

        $response = $this->controller->confirmer($request, $this->utilisateurRepo);
        $data = json_decode((string) $response->getContent(), true);

        $this->assertSame(500, $data['code']);
        $this->assertSame('db fail', $data['trace']);
    }

    /* ============ desactiver ============ */

    public function testDesactiverReturns400OnInvalidJson(): void
    {
        $response = $this->controller->desactiver($this->jsonRequest('garbage'), $this->utilisateurRepo);
        $data = json_decode((string) $response->getContent(), true);

        $this->assertSame(400, $data['code']);
    }

    public function testDesactiverReturns400WhenCodeIsMissing(): void
    {
        $response = $this->controller->desactiver($this->jsonRequest(['autre' => 'valeur']), $this->utilisateurRepo);
        $data = json_decode((string) $response->getContent(), true);

        $this->assertSame(400, $data['code']);
    }

    public function testDesactiverReturns422WhenCodeIsInvalid(): void
    {
        $this->stubTokenStorageUser($this->makeUser());
        $this->totpAuthenticator->method('checkCode')->willReturn(false);

        $response = $this->controller->desactiver($this->jsonRequest(['code' => '000000']), $this->utilisateurRepo);
        $data = json_decode((string) $response->getContent(), true);

        $this->assertSame(422, $data['code']);
    }

    public function testDesactiverHappyPathAvecCodeTotp(): void
    {
        $this->stubTokenStorageUser($this->makeUser());
        $this->totpAuthenticator->method('checkCode')->willReturn(true);
        $this->utilisateurRepo->method('disableTotp')->willReturn(['code' => 200, 'erreur' => '']);

        $response = $this->controller->desactiver($this->jsonRequest(['code' => '123456']), $this->utilisateurRepo);
        $data = json_decode((string) $response->getContent(), true);

        $this->assertSame(200, $data['code']);
    }

    public function testDesactiverReturnsErrorWhenPersistenceFails(): void
    {
        $this->stubTokenStorageUser($this->makeUser());
        $this->totpAuthenticator->method('checkCode')->willReturn(true);
        $this->utilisateurRepo->method('disableTotp')->willReturn(['code' => 500, 'erreur' => 'db fail']);

        $response = $this->controller->desactiver($this->jsonRequest(['code' => '123456']), $this->utilisateurRepo);
        $data = json_decode((string) $response->getContent(), true);

        $this->assertSame(500, $data['code']);
        $this->assertSame('db fail', $data['trace']);
    }

    /* ============ revoquerPendantChallenge ============ */

    public function testRevoquerReturns400WhenCsrfInvalid(): void
    {
        $this->csrfManager->method('isTokenValid')->willReturn(false);
        $this->stubTokenStorageUser($this->makeUser());
        $this->flashBag->expects($this->atLeastOnce())->method('add');

        $response = $this->controller->revoquerPendantChallenge(
            $this->formRequest(['_auth_code' => '123456', '_csrf_mfa_2fa_revoquer' => 'mauvais']),
            $this->utilisateurRepo,
            $this->tokenStorage
        );

        $this->assertSame('/2fa', $response->getTargetUrl());
    }

    public function testRevoquerReturns422WhenCodeIsInvalid(): void
    {
        $this->csrfManager->method('isTokenValid')->willReturn(true);
        $this->stubTokenStorageUser($this->makeUser());
        $this->totpAuthenticator->method('checkCode')->willReturn(false);

        $response = $this->controller->revoquerPendantChallenge(
            $this->formRequest(['_auth_code' => '000000', '_csrf_mfa_2fa_revoquer' => 'bon']),
            $this->utilisateurRepo,
            $this->tokenStorage
        );

        $this->assertSame('/2fa', $response->getTargetUrl());
    }

    public function testRevoquerHappyPath(): void
    {
        $this->csrfManager->method('isTokenValid')->willReturn(true);
        $this->stubTokenStorageUser($this->makeUser());
        $this->totpAuthenticator->method('checkCode')->willReturn(true);
        $this->utilisateurRepo->expects($this->once())
            ->method('disableTotp')
            ->with('u@ma-moulinette.fr')
            ->willReturn(['code' => 200, 'erreur' => '']);
        $this->tokenStorage->expects($this->once())->method('setToken')->with(null);

        $response = $this->controller->revoquerPendantChallenge(
            $this->formRequest(['_auth_code' => '123456', '_csrf_mfa_2fa_revoquer' => 'bon']),
            $this->utilisateurRepo,
            $this->tokenStorage
        );

        $this->assertSame('/login', $response->getTargetUrl());
    }

    public function testRevoquerReturnsErrorWhenPersistenceFails(): void
    {
        $this->csrfManager->method('isTokenValid')->willReturn(true);
        $this->stubTokenStorageUser($this->makeUser());
        $this->totpAuthenticator->method('checkCode')->willReturn(true);
        $this->utilisateurRepo->method('disableTotp')->willReturn(['code' => 500, 'erreur' => 'db fail']);

        $response = $this->controller->revoquerPendantChallenge(
            $this->formRequest(['_auth_code' => '123456', '_csrf_mfa_2fa_revoquer' => 'bon']),
            $this->utilisateurRepo,
            $this->tokenStorage
        );

        $this->assertSame('/2fa', $response->getTargetUrl());
    }

    /* ============ helpers ============ */

    /**
     * @param array<int|string, mixed>|string $body
     */
    private function jsonRequest(array|string $body): Request
    {
        $content = is_string($body) ? $body : json_encode($body, JSON_THROW_ON_ERROR);
        $request = new Request([], [], [], [], [], [], $content);
        $request->setSession(new Session(new MockArraySessionStorage()));
        return $request;
    }

    private function requestWithSession(): Request
    {
        $request = new Request();
        $request->setSession(new Session(new MockArraySessionStorage()));
        return $request;
    }

    /**
     * @param array<string, mixed> $parameters
     */
    private function formRequest(array $parameters): Request
    {
        $request = Request::create('/2fa/revoquer', 'POST', $parameters);
        $request->setSession(new Session(new MockArraySessionStorage()));
        return $request;
    }

    private function makeUser(): Utilisateur
    {
        $u = new Utilisateur();
        $u->setCourriel('u@ma-moulinette.fr');
        return $u;
    }

    private function stubTokenStorageUser(Utilisateur $user): void
    {
        $token = new UsernamePasswordToken($user, 'main', ['ROLE_USER']);
        $this->tokenStorage->method('getToken')->willReturn($token);
    }
}
