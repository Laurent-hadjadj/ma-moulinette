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

namespace App\Controller\Securite;

use App\Service\UserAgent\UserAgentTrackingFacade;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Page centrale « Sécurité » (`/securite`) — point d'entrée transverse vers les 3
 * modules de sécurité non liés à un projet précis (Dependency-Check, npm
 * audit, Semgrep), séparé de la page Projet où ils vivaient auparavant
 * mélangés avec OWASP (seul module réellement lié au `maven_key`
 * sélectionné). Page 100% statique : aucune donnée métier, juste des liens.
 */
#[IsGranted('ROLE_SECURITY')]
class SecuritePageController extends AbstractController
{
    private string $logoEntreprise;
    private string $marqueEntrepriseShort;
    private string $marqueEntrepriseLong;
    private string $environnement;
    private string $version;
    private string $dateCopyright;

    public function __construct(
        ParameterBagInterface $params,
        private readonly UserAgentTrackingFacade $tracking,
    ) {
        $this->logoEntreprise        = $params->get('logo.entreprise');
        $this->marqueEntrepriseShort = $params->get('marque.entreprise.short');
        $this->marqueEntrepriseLong  = $params->get('marque.entreprise.long');
        $this->environnement         = $params->get('environnement');
        $this->version               = $params->get('version');
        $this->dateCopyright         = date('Y');
    }

    /**
     * Variables de rendu communes à toutes les pages de ce contrôleur.
     *
     * @return array<string, mixed>
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    private function genericRender(): array
    {
        return [
            'type_footer'             => null,
            'logo_entreprise'         => $this->logoEntreprise,
            'marque_entreprise_short' => $this->marqueEntrepriseShort,
            'marque_entreprise_long'  => $this->marqueEntrepriseLong,
            'env'                     => $this->environnement,
            'version'                 => $this->version,
            'date_copyright'          => $this->dateCopyright,
        ];
    }

    /**
     * Page /securite : liste des liens vers les modules de sécurité transverses.
     *
     * @return Response
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    #[Route('/securite', name: 'securite_index', methods: ['GET'])]
    public function index(): Response
    {
        $this->tracking->track('SECURITE_INDEX');

        return $this->render('securite/index.html.twig', $this->genericRender());
    }
}
