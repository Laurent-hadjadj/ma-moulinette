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

namespace App\Controller\Admin;

use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Asset\Packages;
use Symfony\Component\HttpFoundation\{Response, JsonResponse};
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use App\Entity\{Utilisateur};
use App\Service\ClientService;
use App\Service\UserAgent\UserAgentTrackingFacade;

use EasyCorp\Bundle\EasyAdminBundle\Attribute\{AdminDashboard, AdminRoute};
use EasyCorp\Bundle\EasyAdminBundle\Config\{Crud, Assets, Action, Actions, MenuItem, UserMenu, Dashboard};
use EasyCorp\Bundle\EasyAdminBundle\Contracts\Menu\MenuItemInterface;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractDashboardController;


/**
 * Dashboard EasyAdmin : menu, assets et endpoints de santé/info SonarQube de la page.
 */
#[AdminDashboard(routePath: '/admin', routeName: 'admin')]
class DashboardController extends AbstractDashboardController
{
    private static string $sonarUrl = "sonar.url";

    /**
     * Injection des dépendances du contrôleur.
     *
     * @author    Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    public function __construct(
        private Packages $assets,
        private RouterInterface $router,
        private ClientService $client,
        private UserAgentTrackingFacade $tracking
    ) {}

    /**
     * État du serveur SonarQube (GET /api/system/health) — résultat vide si
     * l'utilisateur SonarQube appelant n'est pas administrateur.
     *
     * @return response
     *
     * @author    Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    #[Route('/api/secure/health', name: 'sonar_health', methods: ['POST'])]
    public function sonarHealth(): Response
    {
        $sonarUrl = $this->getParameter(self::$sonarUrl);
        $url = rtrim(is_string($sonarUrl) ? $sonarUrl : '', '/') . "/api/system/health";
        $result = $this->client->httpSonarQube($url);
        return new JsonResponse($result, Response::HTTP_OK);
    }

    /**
     * Informations système du serveur SonarQube (GET /api/system/info) — nécessite
     * le rôle administrateur côté SonarQube.
     *
     * @return response
     *
     * @author    Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    #[Route('/api/secure/system/info', name: 'information_system', methods: ['POST'])]
    public function informationSystem(): Response
    {
        $sonarUrl = $this->getParameter(self::$sonarUrl);
        $url = rtrim(is_string($sonarUrl) ? $sonarUrl : '', '/') . "/api/system/info";
        $result = $this->client->httpSonarQube($url);
        return new JsonResponse($result, Response::HTTP_OK);
    }

    /**
     * Page d'accueil du back-office.
     *
     * @return Response
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    #[IsGranted('ROLE_UTILISATEUR')]
    #[AdminRoute('/admin', name: 'admin')]
    public function index(): Response
    {
        $this->tracking->track('ADMIN_HOME');
        return $this->render('admin/home.html.twig', ['dateCopyright' => date('Y')]);
    }

    /**
     * Redirige /admin/projet vers la page Projet applicative.
     *
     * @return Response
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    #[Route('/admin/projet', name: 'admin_projet')]
    public function batchSuivi(): Response
    {
        return new RedirectResponse($this->router->generate('projet'));
    }

    /**
     * Apparence générale du dashboard EasyAdmin.
     *
     * @return Dashboard
     *
     * @author    Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    public function configureDashboard(): Dashboard
    {
        $faviconPath = $this->assets->getUrl('favicon/favicon-32x32.png');
        return Dashboard::new()
            ->setTitle('<img src="' . $faviconPath . '" alt="Logo"> Ma Moulinette')
            ->setFaviconPath($faviconPath)
            ->renderContentMaximized()
            ->renderSidebarMinimized()
            ->disableDarkMode();
    }

    /**
     * Menu latéral du back-office.
     *
     * @return iterable<MenuItemInterface>
     *
     * @author    Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    public function configureMenuItems(): iterable
    {
        yield MenuItem::linkToRoute("Retour à l’application", 'fas fa-backward-step', 'admin_projet');

        yield MenuItem::section('Gestion utilisateur');

        yield MenuItem::linkTo(UtilisateurCrudController::class, 'Utilisateurs', 'fas fa-user');
        yield MenuItem::linkTo(GroupeUtilisateurCrudController::class, 'Groupes Utilisateurs', 'fas fa-user-group');
        yield MenuItem::linkTo(GroupeFonctionnelCrudController::class, 'Groupes Fonctionnels', 'fas fa-stamp');

        yield MenuItem::section('Traitement');
        yield MenuItem::linkTo(PortefeuilleCrudController::class, 'Portefeuilles', 'fas fa-wallet');
        yield MenuItem::linkTo(BatchCrudController::class, 'Batch', 'fas fa-cogs');

        yield MenuItem::section('Application');

        yield MenuItem::linkToRoute('Dashboard', 'fas fa-chart-bar', 'statistiques_dashboard');
        yield MenuItem::linkToRoute('Ma-Moulinette', 'fas fa-chart-pie', 'statistiques_sonar_report');
        // Libellé "Activité utilisateur" (pas juste "Activité") pour ne pas confondre avec la
        // page /activity (suivi des analyses SonarQube) : ce menu pointe vers la navigation.
        yield MenuItem::linkToRoute('Activité utilisateur', 'fas fa-chart-line', 'statistiques_utilisateur');
        yield MenuItem::linkToRoute('Projets', 'fas fa-th-list', 'statistiques_projet');
    }

    /**
     * Menu utilisateur (avatar) du dashboard EasyAdmin.
     *
     * @param UserInterface $utilisateur
     *
     * @return UserMenu
     *
     * @author    Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    public function configureUserMenu(UserInterface $utilisateur): UserMenu
    {
        if (!$utilisateur instanceof Utilisateur) {
            throw new \LogicException('Mauvais utilisateur !!!');
        }

        // Asset Mapper + Packages respecte le base path Symfony (X-Forwarded-Prefix du reverse
        // proxy en prod), contrairement à une URL construite à la main.
        $url = $this->assets->getUrl('avatar/' . ($utilisateur->getAvatar() ?? 'personne.png'));

        return parent::configureUserMenu($utilisateur)
            ->setAvatarUrl($url);
    }

    /**
     * Ajoute l'action Détail sur la page liste.
     *
     * @return Actions
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    public function configureActions(): Actions
    {
        return parent::configureActions()
            ->add(Crud::PAGE_INDEX, Action::DETAIL);
    }

    /**
     * Charge les assets CSS/JS spécifiques au back-office EasyAdmin.
     *
     * @return Assets
     *
     * @author    Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    public function configureAssets(): Assets
    {
        return parent::configureAssets()
            ->addAssetMapperEntry('easy-admin', 'easy-footer', 'easy-groupe-fonctionnel')
            ->addHtmlContentToBody('<!-- generated at ' . time() . ' -->');
    }
}
