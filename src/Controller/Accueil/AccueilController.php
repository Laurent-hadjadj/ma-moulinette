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

use App\Controller\Traits\AppUserAware;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Symfony\Component\HttpFoundation\{JsonResponse, Response};
use \Symfony\Component\Routing\Attribute\Route;
use Psr\Log\LoggerInterface;
use Doctrine\ORM\EntityManagerInterface;
use App\Entity\{ListeProjet, Profiles, Properties, Historique, MaMoulinette};
use App\Service\{ClientService, UrlBuilderService};
use App\Service\UserAgent\UserAgentTrackingFacade;
use App\Service\UserAgent\UserAgentAnalysisService;

/**
 * Page d'accueil : synchronise les compteurs projets/profils entre SonarQube et
 * la base locale (table `properties`), affiche les favoris de l'utilisateur.
 */
class AccueilController extends AbstractController
{
    use AppUserAware;

    private static string $page = 'accueil/index.html.twig';
    private static string $sonarUrl = 'sonar.url';
    private static string $europeParis = 'Europe/Paris';
    private static string $noData = 'Pas de données disponibles.';

    private string $logoEntreprise;
    private string $marqueEntrepriseShort;
    private string $marqueEntrepriseLong;
    private string $environnement;
    private string $version;
    private string $dateCopyright;

    private int $userAgentBatch;

    /**
     * Charge les paramètres d'affichage communs à la page.
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 or later (AGPL-3.0-or-later).
     */
    public function __construct(
        private EntityManagerInterface $em,
        private ClientService $client,
        private ParameterBagInterface $params,
        private UrlBuilderService $urlBuilder,
        private LoggerInterface $logger,
        private UserAgentTrackingFacade $tracking,
        private UserAgentAnalysisService $analysis
    ) {
        $this->logoEntreprise = $params->get('logo.entreprise');
        $this->marqueEntrepriseShort = $params->get('marque.entreprise.short');
        $this->marqueEntrepriseLong = $params->get('marque.entreprise.long');
        $this->environnement = $params->get('environnement');
        $this->version = $params->get('version');
        $this->dateCopyright = \date('Y');

        $batchValue = $params->get('user.agent.batch.automatique');
        $this->userAgentBatch = ($batchValue === '') ? 0 : (int) $batchValue;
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
            'date_copyright' => $this->dateCopyright
        ];
    }

    // Accesseurs publics vers les méthodes privées ci-dessous, pour les tests Unit.
    public function getCountProjetBD(): int
    {
        return $this->countProjetBD();
    }

    public function getCountProjetSonar(): int
    {
        return $this->countProjetSonar();
    }

    public function getCountProfilBD(): int
    {
        return $this->countProfilBD();
    }

    public function getCountProfilSonar(): int
    {
        return $this->countProfilSonar();
    }

    /** @return array<int|string, mixed> */
    public function getGetProperties(): array
    {
        return $this->getProperties();
    }

    public function getGetVersion(): string
    {
        return $this->getVersion();
    }

    /**
     * Nombre de projets enregistrés en base (table `liste_projet`).
     *
     * @return int
     *
     * @author    Laurent HADJADJ <laurent_h@me.com>
     * @copyright Licensed Ma-Moulinette - GNU AGPL 3.0 or later (AGPL-3.0-or-later).
     */
    private function countProjetBD(): int
    {
        $this->logger->info('[Accueil] ℹ️ Récupération du nombre de projets en base.');
        $listeProjetRepository = $this->em->getRepository(ListeProjet::class);
        $nombre = $listeProjetRepository->countListeProjet();

        if ($nombre['code'] !== 200 || empty($nombre['request'])) {
            $this->logger->warning('[Accueil] ⚠️ Aucune donnée projet trouvée en base.', $nombre);
            return 0;
        }
        return $nombre['request'][0]['total'];
    }

    /**
     * Nombre de projets disponibles sur le serveur SonarQube, hors projets tagués -SVN.
     *
     * @return int
     *
     * @author    Laurent HADJADJ <laurent_h@me.com>
     * @copyright Licensed Ma-Moulinette - GNU AGPL 3.0 or later (AGPL-3.0-or-later).
     */
    private function countProjetSonar(): int
    {
        $url = $this->urlBuilder->build(
            $this->getParameter(self::$sonarUrl),
            '/api/components/search',
            ['qualifiers' => 'TRK', 'p' => 1, 'ps' => 500]
        );

        $this->logger->info('[Accueil] ℹ️ Appel à SonarQube pour le comptage de projets.', ['url' => $url]);
        $result = $this->client->httpSonarQube($url);

        /* On affiche un message flash pour un timeout ou si le serveur n'est pas démarré. */
        if ($result['code'] !== 200) {
            $this->logger->error("[Accueil] ❌ Erreur lors de l'appel à SonarQube", $result);
            $this->addFlash(
                'notice',
                [
                    'type' => 'error',
                    'message' => "❌ {$result['erreur']}"
                ]
            );
            // On envoi -1 si on a une erreur HTTPClient
            return -1;
        }

        // Exclut les projets tagués -SVN (doublons historiques).
        $count = 0;
        if (isset($result['json']['components'])) {
            foreach ($result['json']['components'] as $component) {
                if (!str_contains($component['project'], '-SVN')) {
                    $count++;
                }
            }
        }

        $this->logger->debug('[Accueil] 🛠️ Nombre de projets valides (hors SVN) trouvés sur SonarQube.', [
            'total' => $count
        ]);
        return $count;
    }

    /**
     * Nombre de profils enregistrés en base.
     *
     * @return int
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 or later (AGPL-3.0-or-later).
     */
    private function countProfilBD(): int
    {
        $this->logger->info('[Accueil] ℹ️ Récupération du nombre de profils en base.');
        $profilesRepository = $this->em->getRepository(Profiles::class);

        $nombre = $profilesRepository->countProfiles();
        if (empty($nombre['request'])) {
            $this->logger->warning('[Accueil] ⚠️ Aucune donnée profil trouvée en base.', $nombre);
            return 0;
        }
        return $nombre['request'][0]['total'];
    }

    /**
     * Nombre de profils qualité disponibles sur SonarQube.
     *
     * @return int
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 or later (AGPL-3.0-or-later).
     */
    private function countProfilSonar(): int
    {
        $url = $this->urlBuilder->build(
            $this->getParameter(self::$sonarUrl),
            '/api/qualityprofiles/search',
            ['defaults' => 'true', 'p' => 1, 'ps' => 500]
        );

        $this->logger->info('[Accueil] ℹ️ Appel à SonarQube pour le comptage des profils.', ['url' => $url]);
        $result = $this->client->httpSonarQube($url);

        if ($result['code'] !== 200) {
            $this->addFlash('notice', [
                'type' => 'error',
                'message' => "❌ {$result['erreur']}"
            ]);
            return -1;
        }

        $count = 0;
        if (isset($result['json']['profiles'])) {
            $count = count($result['json']['profiles']);
        }

        $this->logger->debug('[Accueil] 🛠️ Nombre de profils trouvés sur SonarQube.', [
            'total' => $count
        ]);
        return $count;
    }

    /**
     * Met à jour les compteurs de la table `properties` (projet ou profil selon $type).
     *
     * @param string $type
     * @param int $bd
     * @param int $sonar
     *
     * @return void
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 or later (AGPL-3.0-or-later).
     */
    private function majProperties(string $type, int $bd, int $sonar)
    {
        $this->logger->info('[Accueil] ℹ️ Mise à jour des propriétés.', [
            'type' => $type,
            'bd' => $bd,
            'sonar' => $sonar
        ]);
        $propertiesRepos = $this->em->getRepository(Properties::class);
        $date = new \DateTimeImmutable('now', new \DateTimeZone(self::$europeParis));

        $map = [
            'projet_bd' => $bd,
            'projet_sonar' => $sonar,
            'profil_bd' => $bd,
            'profil_sonar' => $sonar,
            'date_modification_projet' => $date,
            'date_modification_profil' => $date
        ];

        if ($type === 'projet') {
            $propertiesRepos->updatePropertiesProjet($map);
        } else {
            $propertiesRepos->updatePropertiesProfiles($map);
        }
    }

    /**
     * Lit les compteurs persistés dans `properties`, initialisés à 0 si la table
     * est vide.
     *
     * @return array<int|string, mixed>
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 or later (AGPL-3.0-or-later).
     */
    private function getProperties(): array
    {
        $this->logger->info('[Accueil] ℹ️ Récupération des propriétés projets/profils.');
        $propertiesRepos = $this->em->getRepository(Properties::class);
        $getProperties = $propertiesRepos->getProperties('properties');

        if (!$getProperties['request']) {
            $this->logger->warning('[Accueil] ⚠️ Table properties vide, initialisation.');

            $date = new \DateTime('now', new \DateTimeZone(self::$europeParis));
            $map = [
                'projet_bd' => 0,
                'projet_sonar' => 0,
                'profil_bd' => 0,
                'profil_sonar' => 0,
                'date_creation' => $date,
                'date_modification_projet' => $date,
                'date_modification_profil' => $date
            ];

            $insert = $propertiesRepos->insertProperties($map);
            if ($insert['code'] !== 200) {
                $this->logger->error("[Accueil] ❌ Échec de la requête insertProperties", [
                    'code' => $insert['code'],
                    'erreur' => $insert['erreur'] ?? self::$noData
                ]);

                $this->addFlash(
                    'notice',
                    [
                        'type' => 'error',
                        'message' => "❌ {$insert['erreur']}"
                    ]
                );
                return ['code' => 500];
            }
            return $map;
        }

        $row = $getProperties['request'][0];
        $this->logger->debug('[Accueil] 🛠️ Propriétés actuelles chargées.', $row);

        return [
            'projet_bd' => $row['projet_bd'],
            'projet_sonar' => $row['projet_sonar'],
            'date_modification_projet' => $row['date_modification_projet'],
            'profil_bd' => $row['profil_bd'],
            'profil_sonar' => $row['profil_sonar'],
            'date_modification_profil' => $row['date_modification_profil']
        ];
    }

    /**
     * Version de ma-moulinette enregistrée en base (fallback '0.0.0' si absente).
     *
     * @return string
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 or later (AGPL-3.0-or-later).
     */
    private function getVersion(): string
    {
        $this->logger->info('[Accueil] ℹ️ Récupération de la version de ma-moulinette.');
        $repo = $this->em->getRepository(MaMoulinette::class);
        $data = $repo->getMaMoulinetteVersion();

        $version = $data['request'][0]['version'] ?? '0.0.0';
        $this->logger->debug("[Accueil] 🛠️ Version détectée : {$version}");
        return $version;
    }

    /**
     * Version du serveur SonarQube interrogé (-1 si l'appel échoue).
     *
     * @return int|string
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 or later (AGPL-3.0-or-later).
     */
    private function getSonarQubeVersion(): int|string
    {
        $this->logger->info("[Accueil] ℹ️ Récupération de la version de l'application SonarQube.");

        $url = $this->urlBuilder->build(
            $this->getParameter(self::$sonarUrl),
            '/api/server/version',
            []
        );

        $this->logger->info('[Accueil] ℹ️ Appel à SonarQube pour le comptage de projets.', ['url' => $url]);
        $result = $this->client->httpSonarQube($url);

        /* On affiche un message flash pour un timeout ou si le serveur n'est pas démarré. */
        if ($result['code'] !== 200) {
            $this->logger->error("[Accueil] ❌ Erreur lors de l'appel à SonarQube", $result);
            $this->addFlash(
                'notice',
                [
                    'type' => 'error',
                    'message' => "❌ {$result['erreur']}"
                ]
            );
            // On envoi -1 si on a une erreur HTTPClient
            return -1;
        }

        $this->logger->debug('[Accueil] 🛠️ Version du serveur SonarQube.', [
            'version' => $result['json']['texte']
        ]);
        return $result['json']['texte'];
    }

    /**
     * Liste des projets favoris de l'utilisateur, avec détection de
     * désynchronisation (favori en préférence mais absent de l'historique).
     *
     * @return JsonResponse
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 or later (AGPL-3.0-or-later).
     */
    private function getListeFavoriProjet(): JsonResponse
    {
        $historiqueRepos = $this->em->getRepository(Historique::class);
        $nombreProjetFavori = $this->params->get('nombre.favori');
        $user = $this->appUser();
        $preference = $user->getPreference();

        $statutFavoriProjet = $preference['statut']['favori_projet'] ?? [];
        $listeFavoriProjet = $preference['favori_projet'] ?? [];
        $this->logger->info('[Accueil] ℹ️ Chargement des favoris projets.', [
            'statut' => $statutFavoriProjet,
            'nb_favoris' => count($listeFavoriProjet)
        ]);

        $listeProjet = '';
        $desync = [];

        if ($statutFavoriProjet === true && count($listeFavoriProjet) > 0) {
            $map = [
                'liste_projet' => array_values(array_map('strval', $listeFavoriProjet)),
                'nombre_projet_favori' => (int) $nombreProjetFavori,
            ];
            $listeProjet = $historiqueRepos->selectHistoriqueProjetFavori($map);

            // Un projet favori peut ne plus exister dans l'historique (changement de
            // serveur SonarQube, purge SQL) : clés maven en préférence mais absentes.
            $mavenPresents = array_column((array) ($listeProjet['liste'] ?? []), 'mavenkey');
            $desync = array_values(array_diff(
                array_map('strval', $listeFavoriProjet),
                array_map('strval', $mavenPresents)
            ));
        } else {
            $map = [];
        }

        return new JsonResponse([
            'code' => $listeProjet['code'] ?? 200,
            'statut' => $statutFavoriProjet,
            'liste_favori' => $listeProjet,
            'nombre_projet' => count($listeFavoriProjet),
            'desync' => $desync
        ], Response::HTTP_OK);
    }

    /**
     * Liste des projets favoris par version (limité à 4 versions), avec
     * détection de désynchronisation.
     *
     * @return JsonResponse
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 or later (AGPL-3.0-or-later).
     */
    private function getListeFavoriVersion(): JsonResponse
    {
        $historiqueRepos = $this->em->getRepository(Historique::class);
        $preference = $this->appUser()->getPreference();
        $statutFavoriVersion = $preference['statut']['favori_version'];
        $listeFavoriVersion = $preference['favori_version'];

        $liste = [];
        $desync = [];
        if ($statutFavoriVersion === true && count($listeFavoriVersion) > 0) {
            // Structure attendue : [{maven_key: [version1, version2, ...]}, ...]
            foreach ($listeFavoriVersion as $entry) {
                $mavenKey = (string) array_key_first($entry);
                $versions = array_map('strval', (array) $entry[$mavenKey]);
                $resultat = $historiqueRepos->getProjetFavori($mavenKey, $versions);
                $liste[] = $resultat;
                // Aucune version d'historique remontée pour ce favori -> désynchronisé.
                if (empty($resultat['version'])) {
                    $desync[] = $mavenKey;
                }
            }
        }

        $data = [
            'code' => 200,
            'statut' => $statutFavoriVersion,
            'liste_version' => $liste,
            'nombre_projet' => count($listeFavoriVersion),
            'desync' => $desync
        ];
        return new JsonResponse($data, Response::HTTP_OK);
    }

    /**
     * Signale à l'utilisateur un favori sans correspondance dans l'historique
     * (changement de serveur SonarQube ou purge SQL).
     *
     * @param array<int, string> $orphelins Clés maven orphelines.
     *
     * @return void
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 or later (AGPL-3.0-or-later).
     */
    private function flashDesyncFavori(array $orphelins): void
    {
        if ($orphelins === []) {
            return;
        }

        $this->addFlash('notice', [
            'type' => 'warning',
            'message' => sprintf(
                "⚠️ Favori désynchronisé — absent de l'historique : %s. "
                    . "\nRelancez une collecte de ce projet, ou retirez-le depuis la page Préférences.",
                implode(', ', $orphelins)
            ),
        ]);
    }

    /**
     * Page d'accueil : si `properties` est à jour (maj du jour), relit ses
     * valeurs ; sinon interroge SonarQube, compare au référentiel local et
     * remet `properties` à jour si les deux concordent.
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 or later (AGPL-3.0-or-later).
     */
    #[Route('/accueil', name: 'accueil', methods: 'GET')]
    public function index(): Response
    {
        $this->tracking->track('ACCUEIL');
        $exec = $this->analysis->runBatch($this->userAgentBatch);

        /* En cas d'échec, runBatch() relaie la réponse du repository : elle porte 'erreur' (le message, au singulier) et non 'erreurs' (la liste du cas nominal). */
        if ($exec['code'] !== 200) {
            $this->logger->error("[Accueil] ❌ Une erreur s'est produite pendant l'analyse des données UserAgent ({$exec['code']})", [
                'trace' => $exec['erreur'],
            ]);
        }

        $this->logger->info("[Accueil] ℹ️ Chargement de la page d'accueil");
        $listeProjetRepo = $this->em->getRepository(ListeProjet::class);

        $date = new \DateTimeImmutable('now', new \DateTimeZone(self::$europeParis));

        $properties = $this->getProperties();
        $render = $this->genericRender();
        $render += array_fill_keys([
            'refresh_bd',
            'projet_bd',
            'projet_sonar',
            'profil_bd',
            'profil_sonar',
            'composant',
            'nombre_projet_favori',
            'favori',
            'public',
            'private',
            'nombre_projet_local',
            'nombre_tag'
        ], 0);

        // Défaut explicite (pas 0) pour un retour anticipé (properties en erreur ou
        // SonarQube injoignable), écrasé plus bas si l'appel aboutit.
        $render['version_serveur_sonar'] = 'Version inconnue.';

        if (!empty($properties) && array_key_exists('code', $properties) && $properties['code'] !== 200) {
            return $this->render(self::$page, $render);
        }

        $dateModificationProjet = $properties['date_modification_projet'];
        $dateModificationProfil = $properties['date_modification_profil'];

        $dateModProjet = ($dateModificationProjet instanceof \DateTimeInterface) ? $dateModificationProjet : new \DateTime($dateModificationProjet);
        $dateModProfil = ($dateModificationProfil instanceof \DateTimeInterface) ? $dateModificationProfil : new \DateTime($dateModificationProfil);

        $dateVerificationProjet = false;
        $dateVerificationProfil = false;

        if (
            date_diff($dateModProjet, $date)->format('%a') >=
            $this->getParameter('maj.projet')
        ) {
            $this->logger->info('[Accueil] ℹ️ Vérification projet requise.');
            $projetSonar = $this->getCountProjetSonar();
            if ($projetSonar === -1) {
                return $this->render(self::$page, $render);
            }
            $projetBd = $this->getCountProjetBD();
            $dateVerificationProjet = true;
        } else {
            $projetBd = $properties['projet_bd'];
            $projetSonar = $properties['projet_sonar'];
        }

        if (
            date_diff($dateModProfil, $date)->format('%a') >=
            $this->getParameter('maj.profil')
        ) {
            $this->logger->info('[Accueil] ℹ️ Vérification profil requise.');
            $profilBd = $this->getCountProfilBD();
            $profilSonar = $this->getCountProfilSonar();

            if ($profilSonar === -1) {
                return $this->render(self::$page, $render);
            }
            $dateVerificationProfil = true;
        } else {
            $profilBd = $properties['profil_bd'];
            $profilSonar = $properties['profil_sonar'];
        }

        if ($dateVerificationProjet && $projetSonar !== $projetBd) {
            $this->addFlash(
                'info',
                [
                    'type' => 'primary',
                    'message' => '📌 Vous devez mettre à jour le référentiel local pour les ',
                    'ref' => 'PROJETS'
                ]
            );
        } elseif ($dateVerificationProjet && $projetSonar === $projetBd && $projetSonar !== $properties['projet_sonar']) {
            $this->majProperties('projet', $projetBd, $projetSonar);
            // Else requis par la règle SonarQube S126 (pas de if sans else).
        } else {
            $this->logger->debug('[Accueil] 🔍 Référentiel PROJET : aucune condition vérifiée, aucune action requise.');
        }

        if ($dateVerificationProfil && $profilSonar !== $profilBd) {
            $this->addFlash(
                'info',
                [
                    'type' => 'primary',
                    'message' => '📌 Vous devez mettre à jour le référentiel local pour les ',
                    'ref' => 'PROFILS'
                ]
            );
        } elseif ($dateVerificationProfil && $profilSonar === $profilBd && $profilSonar !== $properties['profil_sonar']) {
            $this->majProperties('profil', $profilBd, $profilSonar);
            // Else requis par la règle SonarQube S126 (pas de if sans else).
        } else {
            $this->logger->debug('[Accueil] 🔍 Référentiel PROFIL : aucune condition vérifiée, aucune action requise.');
        }

        $public = $listeProjetRepo->countListeProjetVisibility('public')['request'][0]['visibility'] ?? 0;
        $private = $listeProjetRepo->countListeProjetVisibility('private')['request'][0]['visibility'] ?? 0;
        $tag = $listeProjetRepo->countListeProjetTags();

        $versionBd = $this->getGetVersion();
        $versionApp = $this->getParameter('version');

        if ($versionApp !== $versionBd) {
            $this->addFlash(
                'notice',
                [
                    'type' => 'warning',
                    'message' => "⚠️ La base de données est en version $versionBd. Vous devez passer le script de migration $versionApp."
                ]
            );
        }

        $favoriProjetContent = $this->getListeFavoriProjet()->getContent();
        $favoriVersionContent = $this->getListeFavoriVersion()->getContent();
        $favoriProjet = json_decode($favoriProjetContent === false ? '' : $favoriProjetContent);
        $favoriVersion = json_decode($favoriVersionContent === false ? '' : $favoriVersionContent);

        if ($favoriProjet->statut && $favoriProjet->code !== 500) {
            $favori = $favoriProjet->liste_favori;
            $nombreProjet = $favoriProjet->nombre_projet;
            $composant = 'projet';
            $this->flashDesyncFavori((array) ($favoriProjet->desync ?? []));
        } elseif ($favoriVersion->statut && $favoriVersion->code !== 500) {
            $favori = $favoriVersion->liste_version;
            $nombreProjet = $favoriVersion->nombre_projet;
            $composant = 'version';
            $this->flashDesyncFavori((array) ($favoriVersion->desync ?? []));
        } else {
            $nombreProjet = 0;
            $favori = [];
            $composant = 'vide';
        }

        $sonar_version = $this->getSonarQubeVersion();
        $refreshBD = $this->isGranted('ROLE_GESTIONNAIRE');

        $render['refresh_bd'] = $refreshBD;
        $render['projet_bd'] = $projetBd;
        $render['projet_sonar'] = $projetSonar;
        $render['profil_bd'] = $profilBd;
        $render['profil_sonar'] = $profilSonar;
        $render['composant'] = $composant;
        $render['nombre_projet_favori'] = $nombreProjet;
        $render['favori'] = $favori;
        $render['public'] = $public;
        $render['private'] = $private;
        $render['nombre_projet_local'] = $projetBd;
        $render['nombre_tag'] = $tag['nombre'][0]['tag'];
        $render['version_serveur_sonar'] = ($sonar_version != -1) ? $sonar_version : 'Version inconnue.';

        $this->logger->info("[Accueil] ℹ️ Rendu final de la page d'accueil.");
        return $this->render(self::$page, $render);
    }
}
