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

namespace App\Controller\Projet;

use App\Controller\Traits\AppUserAware;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{JsonResponse, Response, Request};
use \Symfony\Component\Routing\Attribute\Route;
use Psr\Log\LoggerInterface;
use Doctrine\ORM\EntityManagerInterface;
use App\Entity\{Utilisateur, ListeProjet, InformationProjet};
use App\Repository\ListeProjetRepository;

/**
 * API favoris et liste de projets (/api/secure/favori, /api/secure/projet/liste).
 */
class ApiProjetController extends AbstractController
{
    use AppUserAware;

    private static string $erreur400 = "La requête est incorrecte (Erreur 400).";
    private static string $erreur404 = "Vous devez être rattaché à un groupe fonctionnel (Erreur 404).";
    private static string $erreur406 = "Je n'ai pas trouvé de projets pour ton groupe fonctionnel. " .
        "Vérifie le nom du tag utilisé dans SonarQube (Erreur 406).";
    private static string $noData = 'Pas de données disponibles pour cette requête.';

    public function __construct(
        private EntityManagerInterface $em,
        private LoggerInterface $logger
    ) {}

    /**
     * Change le statut favori d'un projet pour l'utilisateur connecté.
     *
     * @param Request $request
     *
     * @return JsonResponse
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    #[Route('/api/secure/favori', name: 'favori', methods: ['POST'])]
    public function favori(Request $request): JsonResponse
    {
        $this->logger->info("[API] 📥 Requête reçue sur /api/favori");

        $user = $this->appUser();
        $username = $user->getUserIdentifier();
        $courriel = $user->getCourriel();
        $preference = $user->getPreference();

        $utilisateurRepos = $this->em->getRepository(Utilisateur::class);
        $data = json_decode($request->getContent());

        if ($data === null || !property_exists($data, 'maven_key') || !is_string($data->maven_key)) {
            $this->logger->error("[Favori] ❌ Requête invalide : clé 'maven_key' manquante ou JSON mal formé.", [
                'utilisateur' => $username,
                'payload' => $data
            ]);

            return new JsonResponse([
                'code' => 400,
                'type' => 'error',
                'message' => self::$erreur400,
            ], Response::HTTP_OK);
        }

        $map = [
            'maven_key' => $data->maven_key,
            'courriel' => $courriel
        ];

        $this->logger->info('[Favori] ℹ️ Début mise à jour du favori.', [
            'utilisateur' => $username,
            'maven_key' => $data->maven_key
        ]);

        $requestUpdate = $utilisateurRepos->updateUtilisateurFavoriProjet($preference, $map);

        if ($requestUpdate['code'] !== 200) {
            $this->logger->error('[Favori] ❌ Échec mise à jour du favori.', [
                'utilisateur' => $username,
                'maven_key' => $data->maven_key,
                'erreur' => $requestUpdate['erreur'] ?? 'non précisée'
            ]);

            return new JsonResponse([
                'code' => $requestUpdate['code'],
                'type' => 'error',
                'message' => "La mise à jour du projet en favori a échoué (Erreur 500).",
                'trace' => $requestUpdate['erreur']
            ], Response::HTTP_OK);
        }

        $this->logger->info('[Favori] ℹ️ Mise à jour réussie.', [
            'utilisateur' => $username,
            'maven_key' => $data->maven_key,
            'statut' => $requestUpdate['statut']
        ]);

        return new JsonResponse([
            'code' => 200,
            'statut' => $requestUpdate['statut']
        ], Response::HTTP_OK);
    }

    /**
     * Statut favori d'un projet pour l'utilisateur connecté.
     *
     * @param Request $request
     *
     * @return JsonResponse
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    #[Route('/api/secure/favori/check', name: 'favori_check', methods: ['POST'])]
    public function favoriCheck(Request $request): JsonResponse
    {
        $this->logger->info("[API] 📥 Requête reçue sur /api/favori/check");

        $user = $this->appUser();
        $username = $user->getUserIdentifier();
        $data = json_decode($request->getContent());

        if ($data === null || !property_exists($data, 'maven_key') || !is_string($data->maven_key)) {
            $this->logger->error("[Favori-Check] ❌ Requête invalide : clé 'maven_key' manquante ou JSON mal formé.", [
                'utilisateur' => $username,
                'payload' => $data
            ]);

            return new JsonResponse([
                'code' => 400,
                'type' => 'error',
                'message' => self::$erreur400,
            ], Response::HTTP_OK);
        }

        $preference = $user->getPreference();
        if (!isset($preference['favori_projet']) || !is_array($preference['favori_projet'])) {
            $this->logger->error("[Favori-Check] ❌ Requête invalide : clé 'favori_projet', 'favori_projet' manquante ou JSON mal formé. ", [
                'utilisateur' => $username,
                'preferences' => $preference
            ]);

            return new JsonResponse([
                'code' => 500,
                'type' => 'error',
                'message' => "Impossible d'accéder aux favoris de l'utilisateur (Erreur 500)."
            ], Response::HTTP_OK);
        }

        $favori = in_array($data->maven_key, $preference['favori_projet']);

        $this->logger->info('[Favori-Check] ℹ️ Favori vérifié avec succès.', [
            'utilisateur' => $username,
            'maven_key' => $data->maven_key,
            'est_favori' => $favori
        ]);

        return new JsonResponse([
            'code' => 200,
            'favori' => $favori
        ], Response::HTTP_OK);
    }

    /**
     * Liste des projets (nom + clé) du groupe fonctionnel de l'utilisateur connecté.
     *
     * @return JsonResponse
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    #[Route('/api/secure/projet/liste', name: 'projet_liste', methods: ['POST'])]
    public function liste_projet(Request $request): JsonResponse
    {
        $this->logger->info("[API] 📥 Requête reçue sur /api/projet/liste");

        $user = $this->appUser();
        $username = $user->getUserIdentifier();
        $listeProjetRepos = $this->em->getRepository(ListeProjet::class);
        $groupes = $user->getListeGroupeFonctionnel();

        if (empty($groupes)) {
            $this->logger->warning("[Projet-Liste] ⚠️ Aucun groupe associé à l'utilisateur.", [
                'utilisateur' => $username
            ]);

            return new JsonResponse([
                'code' => 404,
                'type' => 'error',
                'message' => self::$erreur404
            ], Response::HTTP_OK);
        }

        $this->logger->info('[Projet-Liste]  ℹ️ Groupes récupérés.', [
            'utilisateur' => $username,
            'groupes' => $groupes
        ]);

        $tagPrefixes = ListeProjetRepository::normalizeGroupesToTagPrefixes($groupes);
        $this->logger->debug('[Projet-Liste] 🛠️ Prefixes tag construits.', [
            'prefixes' => $tagPrefixes
        ]);

        $requestListe = $listeProjetRepos->selectListeProjetByGroupe($tagPrefixes);

        if ($requestListe['code'] != 200) {
            $this->logger->error("[Projet-Liste] ❌ Erreur lors de la récupération des projets.", [
                'utilisateur' => $username,
                'code' => $requestListe['code'],
                'erreur' => $requestListe['erreur'] ?? 'Erreur inconnue'
            ]);

            return new JsonResponse([
                'code' => $requestListe['code'],
                'type' => 'error',
                'message' => "Une erreur s'est produite lors de la construction de la liste des projets (Erreur 500).",
                'trace' => $requestListe['erreur'] ?? self::$noData
            ], Response::HTTP_OK);
        }

        $projets = $requestListe['liste'];

        if (empty($projets)) {
            $this->logger->warning('[Projet-Liste] ⚠️ Aucun projet trouvé pour les groupes spécifiés.', [
                'utilisateur' => $username,
                'groupes fonctionnels' => $groupes
            ]);

            return new JsonResponse([
                'code' => 406,
                'type' => 'warning',
                'message' => self::$erreur406
            ], Response::HTTP_OK);
        }

        $this->logger->info('[Projet-Liste] ℹ️ Projets récupérés avec succès.', [
            'utilisateur' => $username,
            'nombre_projets' => count($projets)
        ]);

        // Pastille "déjà collecté" (information_projet est toujours la 1re table peuplée
        // par n'importe quelle collecte) : best-effort, un échec ne doit jamais bloquer
        // la liste des projets, qui repart simplement non marquée "collecté".
        $informationProjetRepos = $this->em->getRepository(InformationProjet::class);
        $collectedResult = $informationProjetRepos->selectAllMavenKeys();
        $collectedKeys = $collectedResult['code'] === 200 ? array_flip($collectedResult['liste']) : [];
        if ($collectedResult['code'] !== 200) {
            $this->logger->warning('[Projet-Liste] ⚠️ Échec de la récupération des projets déjà collectés (pastille).', [
                'code' => $collectedResult['code'],
                'erreur' => $collectedResult['erreur'] ?? self::$noData
            ]);
        }
        foreach ($projets as &$projet) {
            $projet['collected'] = isset($collectedKeys[$projet['id']]);
        }
        unset($projet);

        return new JsonResponse([
            'code' => 200,
            'projet' => $projets
        ], Response::HTTP_OK);
    }
}
