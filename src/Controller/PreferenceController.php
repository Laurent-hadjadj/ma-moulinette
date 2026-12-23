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

namespace App\Controller;

use App\Controller\Traits\AppUserAware;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Symfony\Component\HttpFoundation\{JsonResponse, Request, Response};
use Symfony\Component\Routing\Attribute\Route;
use Psr\Log\LoggerInterface;
use Doctrine\ORM\EntityManagerInterface;
use App\Service\UserAgent\UserAgentTrackingFacade;

/**
 * Préférences utilisateur (statuts affichés/masqués, projets et versions favoris).
 */
class PreferenceController extends AbstractController
{
    use AppUserAware;

    private static string $erreur400 = "La requête est incorrecte (Erreur 400).";
    private static string $erreur500 = "Une erreur est survenue lors de la mise à jour des préférences (Erreur 500).";
    private static string $noData = 'Pas de données';

    /** Catégories autorisées pour la lecture/écriture des préférences */
    private const CATEGORIES_AUTORISEES = ['suivi_projet', 'favori_projet', 'favori_version', 'presentation_projet'];

    private string $logoEntreprise;
    private string $marqueEntrepriseShort;
    private string $marqueEntrepriseLong;
    private string $environnement;
    private string $version;
    private string $dateCopyright;

    public function __construct(
        private EntityManagerInterface $em,
        private LoggerInterface $logger,
        ParameterBagInterface $params,
        private UserAgentTrackingFacade $tracking
    ) {
        $this->logoEntreprise = $params->get('logo.entreprise');
        $this->marqueEntrepriseShort = $params->get('marque.entreprise.short');
        $this->marqueEntrepriseLong = $params->get('marque.entreprise.long');
        $this->environnement = $params->get('environnement');
        $this->version = $params->get('version');
        $this->dateCopyright = \date('Y');
    }

    /**
     * Variables de rendu communes (gabarit, logo, version).
     *
     * @return array<int|string, mixed>
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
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
            'date_copyright' => $this->dateCopyright
        ];
    }

    /**
     * Construit le JSON complet des préférences (mêmes clés que celles lues
     * partout ailleurs dans l'application : statut + suivi_projet/favori_projet/favori_version).
     *
     * @param array<string, mixed> $statut
     * @param array<int, mixed> $suiviProjet
     * @param array<int, mixed> $favoriProjet
     * @param array<int, mixed> $favoriVersion
     *
     * @return string|false
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    private function buildPreferenceJson(array $statut, array $suiviProjet, array $favoriProjet, array $favoriVersion): string|false
    {
        return json_encode([
            'statut' => $statut,
            'suivi_projet' => $suiviProjet,
            'favori_projet' => $favoriProjet,
            'favori_version' => $favoriVersion,
        ]);
    }

    /**
     * Met à jour la colonne 'preference' de l'utilisateur via une requête paramétrée.
     * Évite l'injection SQL en utilisant bindValue.
     *
     * @param string $jarray
     * @param string $courriel
     *
     * @return bool true si succès, false sinon
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    private function updatePreference(string $jarray, string $courriel): bool
    {
        try {
            $stmt = $this->em->getConnection()->prepare(
                "UPDATE utilisateur SET preference = :preference WHERE courriel = :courriel"
            );
            $stmt->bindValue('preference', $jarray);
            $stmt->bindValue('courriel', $courriel);
            $stmt->executeStatement();
            return true;
        } catch (\Throwable $e) {
            $this->logger->critical('[Preference] 🔴 Échec de la mise à jour des préférences.', [
                'courriel' => $courriel,
                'exception' => $e->getMessage()
            ]);
            return false;
        }
    }

    /**
     * Met à jour le statut (affiché/masqué) d'une catégorie de préférences.
     *
     * @param Request $request
     *
     * @return JsonResponse
     *
     * @author    Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    #[Route('/api/secure/preference/statut', name: 'api_preference_statut', methods: 'POST')]
    public function apiPreferenceStatut(Request $request): JsonResponse
    {
        $data = json_decode($request->getContent());

        if (
            $data === null
            || !property_exists($data, 'statut')
            || !property_exists($data, 'category') || !is_string($data->category)
        ) {
            $this->logger->error("[Preference-Statut] ❌ Requête invalide : clé 'statut' ou 'category' manquante ou JSON mal formé.", [
                'payload' => $data ?? self::$noData
            ]);
            return new JsonResponse([
                'code' => 400,
                'type' => 'error',
                'message' => self::$erreur400
            ], Response::HTTP_OK);
        }

        $etat = $data->statut;
        $category = $data->category;

        /** Whitelist des catégories autorisées (évite l'écriture d'une clé arbitraire dans 'statut'). */
        if (!in_array($category, self::CATEGORIES_AUTORISEES, true)) {
            $this->logger->error("[Preference-Statut] ❌ Catégorie inconnue ou non autorisée.", [
                'category' => $category
            ]);
            return new JsonResponse([
                'code' => 400,
                'type' => 'error',
                'message' => self::$erreur400
            ], Response::HTTP_OK);
        }

        $preference = $this->appUser()->getPreference();
        $courriel = $this->appUser()->getCourriel();

        $statut = $preference['statut'];
        $suiviProjet = $preference['suivi_projet'];
        $favoriProjet = $preference['favori_projet'];
        $favoriVersion = $preference['favori_version'];

        $statut[$category] = $etat;

        $jarray = $this->buildPreferenceJson($statut, $suiviProjet, $favoriProjet, $favoriVersion);

        if ($jarray === false || !$this->updatePreference($jarray, (string) $courriel)) {
            return new JsonResponse([
                'code' => 500,
                'type' => 'error',
                'message' => self::$erreur500
            ], Response::HTTP_OK);
        }

        return new JsonResponse([
            'code' => 200,
            'statut' => $statut,
            'category' => $category
        ], Response::HTTP_OK);
    }

    /**
     * Supprime un projet favori.
     *
     * @param Request $request
     *
     * @return JsonResponse
     *
     * @author    Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    #[Route('/api/secure/preference/favori/delete', name: 'api_preference_favori_delete', methods: 'POST')]
    public function apiPreferenceFavoriDelete(Request $request): JsonResponse
    {
        $data = json_decode($request->getContent());

        if ($data === null || !property_exists($data, 'mavenKey') || !is_string($data->mavenKey)) {
            $this->logger->error("[Preference-FavoriDelete] ❌ Requête invalide : clé 'mavenKey' manquante ou JSON mal formé.", [
                'payload' => $data ?? self::$noData
            ]);
            return new JsonResponse([
                'code' => 400,
                'type' => 'error',
                'message' => self::$erreur400
            ], Response::HTTP_OK);
        }

        $mavenKey = $data->mavenKey;

        $preference = $this->appUser()->getPreference();
        $courriel = $this->appUser()->getCourriel();

        $statut = $preference['statut'];
        $suiviProjet = $preference['suivi_projet'];
        $favoriVersion = $preference['favori_version'];

        $nouvelleListeFavori = array_values(array_diff($preference['favori_projet'], [$mavenKey]));

        $jarray = $this->buildPreferenceJson($statut, $suiviProjet, $nouvelleListeFavori, $favoriVersion);

        if ($jarray === false || !$this->updatePreference($jarray, (string) $courriel)) {
            return new JsonResponse([
                'code' => 500,
                'type' => 'error',
                'message' => self::$erreur500
            ], Response::HTTP_OK);
        }

        return new JsonResponse(['code' => 200], Response::HTTP_OK);
    }

    /**
     * Supprime une version favorite.
     *
     * @param Request $request
     *
     * @return JsonResponse
     *
     * @author    Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    #[Route('/api/secure/preference/version/delete', name: 'api_preference_version_delete', methods: 'POST')]
    public function apiPreferenceVersionDelete(Request $request): JsonResponse
    {
        $data = json_decode($request->getContent());

        if (
            $data === null
            || !property_exists($data, 'index')
            || !property_exists($data, 'mavenKey') || !is_string($data->mavenKey)
            || !property_exists($data, 'version') || !is_string($data->version)
        ) {
            $this->logger->error("[Preference-VersionDelete] ❌ Requête invalide : clé 'index', 'mavenKey' ou 'version' manquante ou JSON mal formé.", [
                'payload' => $data ?? self::$noData
            ]);
            return new JsonResponse([
                'code' => 400,
                'type' => 'error',
                'message' => self::$erreur400
            ], Response::HTTP_OK);
        }

        $index = $data->index;
        $mavenKey = $data->mavenKey;
        $version = $data->version;

        $preference = $this->appUser()->getPreference();
        $courriel = $this->appUser()->getCourriel();

        $statut = $preference['statut'];
        $suiviProjet = $preference['suivi_projet'];
        $favoriProjet = $preference['favori_projet'];

        /**
         * Le modèle :
         * "favori_version":[ {"mavenKey":["version","version"]}, {"mavenKey":["version"]} ]
         */
        if (!isset($preference['favori_version'][$index][$mavenKey]) || !is_array($preference['favori_version'][$index][$mavenKey])) {
            $this->logger->warning("[Preference-VersionDelete] ⚠️ Index ou mavenKey introuvable dans les préférences.", [
                'courriel' => $courriel,
                'index' => $index,
                'mavenKey' => $mavenKey
            ]);
            return new JsonResponse([
                'code' => 404,
                'type' => 'warning',
                'message' => "La version demandée n'existe pas dans les préférences (Erreur 404)."
            ], Response::HTTP_OK);
        }

        $nouvelleListeVersion = array_values(array_diff($preference['favori_version'][$index][$mavenKey], [$version]));
        $nouvelleVersion = [$mavenKey => $nouvelleListeVersion];

        $object = [];
        foreach ($preference['favori_version'] as $key => $value) {
            if ($key === $index) {
                $object[] = $nouvelleVersion;
            } else {
                $object[] = $value;
            }
        }

        $jarray = $this->buildPreferenceJson($statut, $suiviProjet, $favoriProjet, $object);

        if ($jarray === false || !$this->updatePreference($jarray, (string) $courriel)) {
            return new JsonResponse([
                'code' => 500,
                'type' => 'error',
                'message' => self::$erreur500
            ], Response::HTTP_OK);
        }

        return new JsonResponse(['code' => 200], Response::HTTP_OK);
    }

    /**
     * Renvoie le statut et les préférences d'une catégorie.
     *
     * @param Request $request
     *
     * @return JsonResponse
     *
     * @author    Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    #[Route('/api/secure/preference/category', name: 'api_preference_category', methods: 'GET')]
    public function apiPreferenceCategory(Request $request): JsonResponse
    {
        $category = $request->query->get('category');

        /** Whitelist des catégories autorisées (évite l'accès arbitraire à des clés du tableau). */
        if ($category === null || !in_array($category, self::CATEGORIES_AUTORISEES, true)) {
            $this->logger->error("[Preference-Category] ❌ Catégorie inconnue ou non autorisée.", [
                'category' => $category ?? self::$noData
            ]);
            return new JsonResponse([
                'code' => 400,
                'type' => 'error',
                'message' => self::$erreur400
            ], Response::HTTP_OK);
        }

        $preference = $this->appUser()->getPreference();

        return new JsonResponse([
            'code' => 200,
            'statut' => $preference['statut'],
            $category => $preference[$category]
        ], Response::HTTP_OK);
    }

    /**
     * Affiche la page des préférences.
     *
     * @return Response
     *
     * @author    Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    #[Route('/preferences', name: 'preferences', methods: 'GET')]
    public function index(): Response
    {
        $this->tracking->track('PREFERENCE');
        $prenom = $this->appUser()->getPrenom();
        $nom = $this->appUser()->getNom();
        $avatar = $this->appUser()->getAvatar();
        $courriel = $this->appUser()->getCourriel();
        $roles = $this->appUser()->getRoles();
        $groupeUtilisateur = $this->appUser()->getGroupeUtilisateur();
        if (empty($groupeUtilisateur)) {
            $groupeUtilisateur = "Aucun";
        }
        $groupesFonctionnel = $this->appUser()->getListeGroupeFonctionnel();
        if (empty($groupesFonctionnel)) {
            $groupesFonctionnel[0] = "null";
        }

        $preferences = $this->appUser()->getPreference();
        $descriptionSuiviProjet = "Liste des projets à suivre.";
        $descriptionFavoriProjet = "Liste des projets favoris.";
        $descriptionFavoriVersion = "Liste des versions favorites.";
        $descriptionPresentationProjet = "Affichage de la page Projet en tuiles (nouveau) plutôt qu'en 3 colonnes (classique).";

        $mesPreferences = [
            "suivi_projet" => ["option" => "Projet", "description" => $descriptionSuiviProjet, "statut" => $preferences['statut']['suivi_projet']],
            "favori_projet" => [
                "option" => "Favori",
                "description" => $descriptionFavoriProjet,
                "statut" => $preferences['statut']['favori_projet']
            ],
            "favori_version" => [
                "option" => "Version",
                "description" => $descriptionFavoriVersion,
                "statut" => $preferences['statut']['favori_version']
            ],
            // Repli explicite sur false : clé absente des préférences existantes tant
            // que l'utilisateur n'a pas basculé l'option (présentation classique).
            "presentation_projet" => [
                "option" => "Presentation",
                "description" => $descriptionPresentationProjet,
                "statut" => $preferences['statut']['presentation_projet'] ?? false
            ],
        ];

        $render = $this->genericRender();
        $render['prenom'] = $prenom;
        $render['nom'] = $nom;
        $render['avatar'] = $avatar;
        $render['courriel'] = $courriel;
        $render['roles'] = $roles;
        $render['groupeUtilisateur'] = $groupeUtilisateur;
        $render['groupesFonctionnel'] = $groupesFonctionnel;
        /* Ne pas réaffecter $render['version'] : genericRender() y place la version applicative,
           utilisée par le bandeau (header.html.twig). */
        $render['preferences'] = $mesPreferences;
        $render['peut_voir_actuator'] = $this->isGranted('ROLE_ACTUATOR');
        return $this->render('preference/index.html.twig', $render);
    }
}
