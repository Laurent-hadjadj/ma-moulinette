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

namespace App\Tests\Unit\EventSubscriber;

use App\Entity\Utilisateur;
use App\EventSubscriber\MfaReenrollmentRequiredSubscriber;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

class MfaReenrollmentRequiredSubscriberTest extends TestCase
{
    /** @var TokenStorageInterface&Stub */ private TokenStorageInterface $tokenStorage;
    private RouterInterface $router;
    private MfaReenrollmentRequiredSubscriber $subscriber;
    /** @var callable */ private $controleurOriginal;

    protected function setUp(): void
    {
        $this->tokenStorage = $this->createStub(TokenStorageInterface::class);
        $this->router = $this->createStub(RouterInterface::class);
        $this->router->method('getContext')->willReturn(new RequestContext());
        $this->router->method('generate')->willReturnCallback(
            static fn (string $nom): string => $nom === 'mfa_reenrolement' ? '/mfa/reenrolement' : '/inconnu'
        );

        $this->subscriber = new MfaReenrollmentRequiredSubscriber($this->tokenStorage, $this->router);
        $this->controleurOriginal = static fn () => null;
    }

    private function evenement(string $route): ControllerEvent
    {
        $request = Request::create('/' . $route);
        $request->attributes->set('_route', $route);

        return new ControllerEvent(
            $this->createStub(HttpKernelInterface::class),
            $this->controleurOriginal,
            $request,
            HttpKernelInterface::MAIN_REQUEST
        );
    }

    public function testEcouteKernelController(): void
    {
        $abonnements = MfaReenrollmentRequiredSubscriber::getSubscribedEvents();
        $this->assertArrayHasKey(KernelEvents::CONTROLLER, $abonnements);
    }

    public function testNeFaitRienSiPasDeFlag(): void
    {
        $utilisateur = new Utilisateur();
        $this->tokenStorage->method('getToken')->willReturn(new UsernamePasswordToken($utilisateur, 'main', ['ROLE_UTILISATEUR']));

        $event = $this->evenement('accueil');
        $this->subscriber->onKernelController($event);

        $this->assertSame($this->controleurOriginal, $event->getController());
    }

    public function testBloqueEtRedirigeQuandLeFlagEstPose(): void
    {
        $utilisateur = new Utilisateur();
        $utilisateur->setMfaReenrollmentRequired(true);
        $this->tokenStorage->method('getToken')->willReturn(new UsernamePasswordToken($utilisateur, 'main', ['ROLE_UTILISATEUR']));

        $event = $this->evenement('accueil');
        $this->subscriber->onKernelController($event);

        $this->assertNotSame($this->controleurOriginal, $event->getController());
        $reponse = ($event->getController())();
        $this->assertInstanceOf(RedirectResponse::class, $reponse);
        $this->assertSame('/mfa/reenrolement', $reponse->getTargetUrl());
    }

    public function testNeBloquePasLesRoutesAutorisees(): void
    {
        $utilisateur = new Utilisateur();
        $utilisateur->setMfaReenrollmentRequired(true);
        $this->tokenStorage->method('getToken')->willReturn(new UsernamePasswordToken($utilisateur, 'main', ['ROLE_UTILISATEUR']));

        foreach (['mfa_reenrolement', 'api_mfa_demarrer', 'api_mfa_confirmer', 'logout', '_wdt'] as $route) {
            $event = $this->evenement($route);
            $this->subscriber->onKernelController($event);

            $this->assertSame($this->controleurOriginal, $event->getController(), "Route '{$route}' ne devrait pas être bloquée.");
        }
    }

    public function testNeFaitRienSansUtilisateurAuthentifie(): void
    {
        $this->tokenStorage->method('getToken')->willReturn(null);

        $event = $this->evenement('accueil');
        $this->subscriber->onKernelController($event);

        $this->assertSame($this->controleurOriginal, $event->getController());
    }
}
