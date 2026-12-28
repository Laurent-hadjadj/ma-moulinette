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

namespace App\Controller\Auth;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Symfony\Component\HttpFoundation\{RedirectResponse, Response};
use \Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;
use Psr\Log\LoggerInterface;
use App\Service\UserAgent\UserAgentTrackingFacade;

/**
 * Pages et routes d'authentification : login, logout, redirection si déjà connecté.
 */
class LoginController extends AbstractController
{
    private string $logoEntreprise;
    private string $marqueEntrepriseShort;
    private string $marqueEntrepriseLong;
    private string $environnement;
    private string $version;
    private string $dateCopyright;
    private string $rgaa;

    public function __construct(
        private UrlGeneratorInterface $router,
        ParameterBagInterface $params,
        private LoggerInterface $logger,
        private AuthenticationUtils $authenticationUtils,
        private UserAgentTrackingFacade $tracking
    ) {
        $this->logoEntreprise = $params->get('logo.entreprise');
        $this->marqueEntrepriseShort = $params->get('marque.entreprise.short');
        $this->marqueEntrepriseLong = $params->get('marque.entreprise.long');
        $this->environnement = $params->get('environnement');
        $this->version = $params->get('version');
        $this->dateCopyright = \date('Y');
        $this->rgaa = $params->get('rgaa');
    }

    /**
     * Valeurs par défaut communes à tous les rendus de cette page.
     *
     * @return array<int|string, mixed>
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 or later (AGPL-3.0-or-later).
     */
    private function genericRender(): array
    {
        return [
            'type_footer' => null,
            'logo_entreprise' => $this->logoEntreprise,
            'marque_entreprise_short' => $this->marqueEntrepriseShort,
            'marque_entreprise_long' => $this->marqueEntrepriseLong,
            'env' => $this->environnement,
            'version' => $this->version,
            'date_copyright' => $this->dateCopyright,
            'rgaa' => $this->rgaa
        ];
    }

    /**
     * Racine du site : redirige vers /accueil si déjà connecté, sinon affiche /login.
     *
     * @return Response
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 or later (AGPL-3.0-or-later).
     */
    #[Route('/', name: 're_login')]
    public function reLogin(): Response
    {
        if ($this->getUser() !== null) {
            $this->tracking->track('LOGIN_PAGE_REDIRECT');

            $this->logger->info('[Auth] ℹ️ Utilisateur déjà authentifié - redirection vers accueil.');
            return $this->redirectToRoute('accueil');
        }

        $error = $this->authenticationUtils->getLastAuthenticationError();
        if ($error) {
            $this->logger->warning("[Auth] ⚠️ Échec d'authentification détecté.", ['erreur' => $error->getMessage()]);
        } else {
            $this->logger->info('[Auth] ℹ️ Affichage du formulaire de connexion.');
        }

        $render = $this->genericRender();
        $render['error'] = $error;
        $render['type_footer'] = 'complet';
        return $this->render('auth/login.html.twig', $render);
    }

    /**
     * Page de login.
     *
     * @return Response
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 or later (AGPL-3.0-or-later).
     */
    #[Route('/login', name: 'login')]
    public function login(): Response
    {
        $this->tracking->track('LOGIN_PAGE_VIEW');

        if ($this->getUser() !== null) {
            $this->logger->info('[Auth] ℹ️ Utilisateur connecté - redirection directe vers la page accueil.');
            return $this->redirectToRoute('accueil');
        }

        $error = $this->authenticationUtils->getLastAuthenticationError();
        if ($error) {
            $this->logger->warning("[Auth] ⚠️ Échec d'authentification : ", ['erreur' => $error->getMessage()]);
        } else {
            $this->logger->info('[Auth] ℹ️ Affichage de la page de connexion (login).');
        }

        $this->tracking->track('LOGOUT');

        $render = $this->genericRender();
        $render['error'] = $error;
        $render['type_footer'] = 'complet';

        return $this->render('auth/login.html.twig', $render);
    }

    /**
     * Déconnexion : redirige vers /login.
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 or later (AGPL-3.0-or-later).
     */
    #[Route('/logout', name: 'logout')]
    public function logout(): RedirectResponse
    {
        $this->logger->info('[Auth] ℹ️ Déconnexion utilisateur – redirection vers la page login.');
        return new RedirectResponse($this->router->generate('login'));
    }

    /**
     * Page intermédiaire de sortie, trace le logout puis redirige vers /logout.
     *
     * @return RedirectResponse
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 or later (AGPL-3.0-or-later).
     */
    #[Route('/logout/au-revoir', name: 'logout_au_revoir')]
    public function logoutExit(): Response
    {
        $this->logger->info('[Auth] ℹ️ Déconnexion utilisateur – redirection vers la page de login');

        // Track logout AVANT l’invalidation
        $this->tracking->track('LOGOUT');

        return new RedirectResponse($this->router->generate('logout'));
    }
}
