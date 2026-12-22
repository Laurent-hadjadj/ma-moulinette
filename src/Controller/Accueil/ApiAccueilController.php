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

namespace App\Controller\Accueil;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\HttpFoundation\{Response, JsonResponse, Request};
use \Symfony\Component\Routing\Attribute\Route;
use Psr\Log\LoggerInterface;
use Doctrine\ORM\EntityManagerInterface;
use App\Entity\{ListeProjet, Properties};
use App\Repository\CodeApplicationRepository;
use App\Service\{ClientService, CodeApplicationJsonExporter, UrlBuilderService};

/**
 * [Description ApiAccueilController]
 */
class ApiAccueilController extends AbstractController
{
    /** Définition des constantes */
    private static string $sonarUrl = "sonar.url";
    private static string $europeParis = "Europe/Paris";
    private static string $erreur404 = "Je n'ai pas trouvé de projets sur le serveur SonarQube (Erreur 404).";
    private static string $noData = 'Pas de données disponibles pour le moment.';

    /**
     * [Description for __construct]
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 or later (AGPL-3.0-or-later).
     */
    public function __construct(
        private ClientService $client,
        private LoggerInterface $logger,
        private EntityManagerInterface $em,
        private UrlBuilderService $urlBuilder,
        private CodeApplicationRepository $codeApplicationRepository,
        private CodeApplicationJsonExporter $codeApplicationJsonExporter,
    ) {}

    /**
     * [Description for sonarStatus]
     * Vérifie si le serveur SonarQube est UP
     * http://{url}}/api/status
     *
     * @return JsonResponse
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 or later (AGPL-3.0-or-later).
     */
    #[Route('/api/secure/status', name: 'api_sonar_status', methods: ['POST'])]
    public function apiSonarStatus(Request $request): JsonResponse
    {
        $this->logger->info("[API] 📥 Requête reçue sur /api/status");

        /** Sécurisation de l'URL */
        $url = $this->urlBuilder->build(
            $this->getParameter(self::$sonarUrl),
            '/api/system/status'
        );

        /** On appel le client http */
        $result = $this->client->httpSonarQube($url);

        if ($result['code'] !== 200) {
            $this->logger->critical('[Accueil] 🔴 SonarQube indisponible', [
                'code' => $result['code'],
                'url' => $url,
                'erreur' => $result['erreur'] ?? self::$noData
            ]);

            return new JsonResponse([
                'code' => $result['code'],
                'type' => 'critical',
                'message' => "Le serveur SonarQube n'est pas disponible (Erreur {$result['code']}).",
                'trace' => $result['erreur'] ?? self::$noData
            ], Response::HTTP_OK);
        }

        $this->logger->debug('[Accueil] 🛠️ SonarQube est UP', $result);
        return new JsonResponse([
            'code' => $result['code'],
            'result' => $result
        ], Response::HTTP_OK);
    }

    /**
     * [Description for accueilProjetListe]
     * Récupération de la liste des projets.
     * Demandé (#bouton-mise-a-jour-referential).
     * http://{url}/api/components/search_projects?ps=500
     *
     * @return JsonResponse
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 or later (AGPL-3.0-or-later).
     */
    #[Route('/api/secure/accueil/projet', name: 'accueil_projet_liste', methods: ['POST'], defaults: ['role' => 'ROLE_REFERENTIAL'])]
    #[IsGranted('ROLE_REFERENTIAL')]
    public function accueilProjetListe(): JsonResponse
    {
        $this->logger->info("[API] 📥 Requête reçue sur /api/accueil/projet");

        /** On instancie l'EntityRepository */
        $listeProjetRepos = $this->em->getRepository(ListeProjet::class);
        $propertiesRepos = $this->em->getRepository(Properties::class);

        /** Sécurisation de l'URL */
        $url = $this->urlBuilder->build(
            $this->getParameter(self::$sonarUrl),
            '/api/components/search_projects',
            ['ps' => 500]
        );

        /** On appel le client http */
        $this->logger->info('[Accueil-projet] ℹ️ Récupération des projets SonarQube', ['url' => $url]);
        $result = $this->client->httpSonarQube($url);

        if ($result['code'] != 200) {
            $this->logger->error("[Accueil-projet] ❌ Erreur de l'appel à SonarQube.", [
                'code' => $result['code'],
                'url' => $url,
                'erreur' => $result['erreur'] ?? self::$noData
            ]);

            return new JsonResponse([
                'code' => $result['code'],
                'type' => 'error',
                'message' => "Une erreur est survenue lors de la recherche des projets depuis le serveur SonarQube (Erreur {$result['code']}).",
                'trace' => $result['erreur'] ?? self::$noData
            ], Response::HTTP_OK);
        }

        /** On créé un objet DateTimeImmutable */
        $date = new \DateTimeImmutable('now', new \DateTimeZone(self::$europeParis));

        /** On, initialiser les variables  */
        $public = $private = $emptyTags = $nombre = 0;

        /** On vérifie que SonarQube a au moins 1 projet */
        if (array_key_exists('json', $result) && empty($result['json']['components'])) {
            $this->logger->warning('[Accueil-projet] ⚠️ Aucun projet Sonar trouvé.');

            return new JsonResponse([
                'code' => 404,
                'type' => 'warning',
                'message' => "Aucun projet sonar trouvé (Erreur 404).",
                'trace' => self::$erreur404
            ], Response::HTTP_OK);
        }

        /** On supprime les données de la table avant d'importer les données. */
        $delete = $listeProjetRepos->deleteListeProjet();
        if ($delete['code'] !== 200) {
            $this->logger->error('[Accueil-projet] ❌ Échec de la requête deleteListeProjet.', [
                'code' => $delete['code'],
                'erreur' => $delete['erreur'] ?? self::$noData
            ]);

            return new JsonResponse([
                'code' => $delete['code'],
                'type' => 'error',
                'message' => "La suppression de la liste des projets a échouée ({$delete['code']}).",
                'trace' => $delete['erreur'] ?? self::$noData
            ], Response::HTTP_OK);
        }

        /**
         * Si la table est vide on insert les résultats et
         * On revoie les résultats.
         */
        foreach ($result['json']['components'] as $projet) {
            /**
             *  On exclue les projets archivés avec la particule "-SVN".
             *  "project": "fr.domaine:mon-application-SVN"
             */
            if (strpos($projet['key'], '-SVN') !== false) {
                $this->logger->debug('🛠️ [Accueil-projet] Projet ignoré (SVN)', ['key' => $projet['key']]);
                continue;
            }
            $listeProjet = new ListeProjet();
            $listeProjet->setMavenKey($projet["key"]);
            $listeProjet->setName($projet["name"]);
            $tags = (empty($projet['tags'])) ? ['@AUCUN'] : $projet['tags'];
            $listeProjet->setTags($tags);
            $listeProjet->setVisibility($projet["visibility"]);
            $listeProjet->setDateEnregistrement($date);

            $this->em->persist($listeProjet);
            $nombre++;

            $projet['visibility'] === 'public' ? $public++ : $private++;
            if (empty($projet["tags"])) {
                $emptyTags++;
            }
        }

        /** On flush les enregistrements */
        $this->em->flush();

        /** On met à jour la table propriétés */
        $map = [
            'projet_bd' => $nombre,
            'projet_sonar' => $nombre,
            'date_modification_projet' => $date
        ];

        $r = $propertiesRepos->updatePropertiesProjet($map);

        if ($r['code'] !== 200) {
            $this->logger->error('[Accueil-projet] ❌ Échec de la requête updatePropertiesProjet.', [
                'code' => $r['code'],
                'map' => $map,
                'erreur' => $r['erreur'] ?? self::$noData
            ]);

            return new JsonResponse([
                'code' => $r['code'],
                'type' => 'error',
                'message' => "La mise à jour des méta-données du projet a échouée ({$r['code']}).",
                'trace' => $r['erreur'] ?? self::$noData
            ], Response::HTTP_OK);
        }

        $this->logger->info('[Accueil-projet] ℹ️ Mise à jour des projets terminée', [
            'nombre' => $nombre,
            'public' => $public,
            'private' => $private,
            'sans_tags' => $emptyTags
        ]);

        /**
         * MODIF 2026-12-22 : aligne les codes applicatifs jamais édités depuis
         * /admin/codes-applicatifs sur le 2e tag SonarQube courant (tag métier) -
         * SonarQube reste leur source de vérité tant qu'aucun utilisateur ne les a
         * repris en main. Sans ça, un tag métier posé/modifié/retiré directement
         * sur SonarQube ne remonterait jamais, et app:sonar:update-tags finirait
         * par l'effacer (remplacement intégral des tags, pas un
         * ajout). Best-effort : un échec ici ne doit jamais faire échouer le
         * rafraîchissement principal de la liste des projets.
         */
        $sync = $this->codeApplicationRepository->syncFromListeProjetTags();
        if ($sync['code'] !== 200) {
            $this->logger->warning('[Accueil-projet] ⚠️ Échec de la synchronisation des codes applicatifs.', [
                'code' => $sync['code'],
                'erreur' => $sync['erreur'],
            ]);
        } elseif ($sync['nb_modifies'] > 0) {
            $this->logger->info('[Accueil-projet] ℹ️ Codes applicatifs alignés depuis SonarQube.', [
                'nb_modifies' => $sync['nb_modifies'],
            ]);

            /** Fichier régénéré seulement si la synchronisation a réellement changé une ligne. */
            $export = $this->codeApplicationJsonExporter->export();
            if ($export['code'] !== 200) {
                $this->logger->warning('[Accueil-projet] ⚠️ Échec de la régénération du fichier de tags métier.', [
                    'code' => $export['code'],
                    'erreur' => $export['erreur'],
                ]);
            }
        }

        return new JsonResponse([
            'code' => 200,
            'type' => 'success',
            'message' => "Mise à jour de la liste des projets effectuée.",
            'nombre' => $nombre,
            'public' => $public,
            'private' => $private,
            'empty_tags' => $emptyTags
        ], Response::HTTP_OK);
    }

    /**
     * [Description for accueilProjetTags]
     * Récupération du nombre de tags des projets.
     * Demandé (#bouton-mise-a-jour-referential).
     *
     * @return JsonResponse
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 or later (AGPL-3.0-or-later).
     */
    #[Route('/api/secure/accueil/tags', name: 'accueil_projet_tags', methods: ['POST'], defaults: ['role' => 'ROLE_REFERENTIAL'])]
    #[IsGranted('ROLE_REFERENTIAL')]
    public function accueilProjetTags(): JsonResponse
    {
        $this->logger->info("[API] 📥 Requête reçue sur /api/accueil/tags");

        /** On instancie l'EntityRepository */
        $listeProjetRepos = $this->em->getRepository(ListeProjet::class);

        $this->logger->info('[Accueil] ℹ️ Comptage des tags des projets.');
        $tag = $listeProjetRepos->countListeProjetTags();

        if ($tag['code'] != 200) {
            $this->logger->error('[Accueil] ❌ Échec de la requête countListeProjetTags.', [
                'code' => $tag['code'],
                'erreur' => $tag['erreur'] ?? self::$noData
            ]);

            return new JsonResponse([
                'code' => $tag['code'],
                'type' => 'error',
                'message' => "Le dénombrement des tags de projets n'a pas abouti ({$tag['code']}).",
                'trace' => $tag['erreur'] ?? self::$noData
            ], Response::HTTP_OK);
        }

        $this->logger->debug('[Accueil] 🛠️ Nombre de tags comptés', ['tags' => $tag['nombre'][0]['tag'] ?? 0]);
        return new JsonResponse([
            'code' => 200,
            'nombre_tag' => $tag['nombre'][0]['tag'] ?? 0
        ], Response::HTTP_OK);
    }
}
