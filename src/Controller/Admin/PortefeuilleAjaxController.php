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

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Psr\Log\LoggerInterface;

/**
 * Contrôleur AJAX pour les endpoints Portefeuille.
 * N'hérite PAS de AbstractCrudController pour éviter l'interception EasyAdmin.
 *
 * ROLE_BATCH, aligné sur PortefeuilleCrudController (pas ROLE_GESTIONNAIRE) : les deux
 * rôles sont des branches indépendantes de la hiérarchie (security.yaml), un rôle différent
 * ici refuserait silencieusement le filtrage à un utilisateur qui voit pourtant la page.
 */
#[IsGranted('ROLE_BATCH')]
class PortefeuilleAjaxController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private LoggerInterface $logger )
    {
    }

    /**
     * Retourne la liste des projets filtrée par tag (nom groupe = tag SonarQube).
     * Si le tag ne correspond à aucun projet (tag jamais posé, ou retiré côté
     * SonarQube), renvoie une liste vide : ce n'est pas une erreur, le groupe
     * fonctionnel n'a simplement aucun projet pour l'instant (pas de repli sur
     * le périmètre complet).
     *
     * Route dédiée (hors PortefeuilleCrudController) pour éviter l'interception
     * EasyAdmin : entityId = 'list-projets' y provoquerait une exception SQL integer.
     */
    #[Route('/api/secure/admin/portefeuille/list-projets', name: 'admin_ajax_portefeuille_list_projets', methods: ['GET'])]
    public function listProjets(Request $request): JsonResponse
    {
        $this->logger->info("[EasyAdmin] 📥 Requête reçue sur api/secure/admin/portefeuille/list-projets");

        $selectedGroupe = $request->query->get('groupe');
        $params = [];
        $sql = "SELECT name, maven_key FROM ma_moulinette.liste_projet";

        if (!empty($selectedGroupe)) {
            $sql .= " WHERE jsonb_exists(tags::jsonb, :tag)";
            $params['tag'] = mb_strtolower(trim($selectedGroupe));
        }

        $sql .= " ORDER BY name ASC";
        $stmt = $this->em->getConnection()->prepare($sql);
        foreach ($params as $name => $value) {
            $stmt->bindValue($name, $value);
        }

        return new JsonResponse($stmt->executeQuery()->fetchAllAssociative());
    }
}
