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

namespace App\EventSubscriber;

use App\Entity\Utilisateur;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

/**
 * Bloque réellement toute page tant qu'un ré-enrôlement MFA est exigé (téléphone perdu, MFA révoqué
 * par un gestionnaire, voir UtilisateurCrudController::desactiverMfa()) - contrairement au mécanisme
 * reset_password (CustomAuthenticator::onAuthenticationSuccess), qui n'est qu'une redirection au login
 * contournable en changeant d'URL, ce garde-fou s'applique à CHAQUE requête.
 *
 * Hooké sur kernel.controller (pas kernel.request comme DemoModeSubscriber) : la sécurité et le
 * routage ont alors déjà résolu le token/l'utilisateur, nécessaires ici.
 *
 * @author     Laurent HADJADJ <laurent_h@me.com>
 * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
 */
final class MfaReenrollmentRequiredSubscriber implements EventSubscriberInterface
{
    /** Routes jamais bloquées : la page de ré-enrôlement elle-même, ses 2 appels AJAX, et la déconnexion. */
    private const ROUTES_AUTORISEES = ['mfa_reenrolement', 'api_mfa_demarrer', 'api_mfa_confirmer', 'logout'];

    public function __construct(
        private readonly TokenStorageInterface $tokenStorage,
        private readonly RouterInterface $router,
    ) {}

    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::CONTROLLER => 'onKernelController'];
    }

    public function onKernelController(ControllerEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $route = (string) $event->getRequest()->attributes->get('_route', '');
        if ($route === '' || str_starts_with($route, '_') || in_array($route, self::ROUTES_AUTORISEES, true)) {
            return;
        }

        $user = $this->tokenStorage->getToken()?->getUser();
        if (!$user instanceof Utilisateur || !$user->isMfaReenrollmentRequired()) {
            return;
        }

        $event->setController(fn (): RedirectResponse => new RedirectResponse($this->router->generate('mfa_reenrolement')));
    }
}
