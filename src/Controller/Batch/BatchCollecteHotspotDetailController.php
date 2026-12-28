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

namespace App\Controller\Batch;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Psr\Log\LoggerInterface;
use Doctrine\ORM\EntityManagerInterface;
use App\Entity\{InformationProjet, Hotspots, HotspotDetails};
use App\Service\{ClientService, UrlBuilderService};

/**
 * Collecte le détail des security hotspots (catégorie, sévérité, module,
 * fichier, ligne) d'un projet, hotspot par hotspot.
 */
class BatchCollecteHotspotDetailController extends AbstractController
{
    private static string $sonarUrl = 'sonar.url';
    private static string $europeParis = 'Europe/Paris';

    /**
     * Injection des dépendances.
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    public function __construct(
        private EntityManagerInterface $em,
        private ClientService $client,
        private UrlBuilderService $urlBuilder,
        private LoggerInterface $logger
    ) {}

    /**
     * Convertit une probabilité de vulnérabilité SonarQube en niveau numérique.
     *
     * @param string $probability
     *
     * @return int
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    private function vulnerabilityProbability(string $probability): int
    {
        $levels = [
            'HIGH' => 1,
            'MEDIUM' => 2,
            'LOW' => 3,
        ];

        return $levels[$probability] ?? -1;
    }

    /**
     * Agrège une liste {niveau, hotspot} (issue de selectHotspotsByNiveau) en
     * compteurs high/medium/low/total.
     *
     * @param array<int, array{niveau: string, hotspot: string}> $niveaux
     *
     * @return array<int|string, mixed>
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    private function vulnerabilityProbabilityListe(array $niveaux): array
    {
        $total = $high = $medium = $low = 0;

        foreach ($niveaux as $niveau) {
            if ($niveau['niveau'] == '1') {
                $high = $niveau['hotspot'];
            }
            if ($niveau['niveau'] == '2') {
                $medium = $niveau['hotspot'];
            }
            if ($niveau['niveau'] == '3') {
                $low = $niveau['hotspot'];
            }
        }
        $total = intval($high) + intval($medium) + intval($low);

        return [
            'high' => $high,
            'medium' => $medium,
            'low' => $low,
            'total' => $total
        ];
    }

    /**
     * Récupère le détail d'un hotspot (/api/hotspots/show) et sa répartition par module.
     *
     * @return array<int|string, mixed>
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    public function hotspotDetail(string $maven_key, string $hotspotKey): array
    {
        $maven_key = htmlspecialchars($maven_key, ENT_QUOTES, 'UTF-8');
        $url = $this->urlBuilder->build(
            $this->getParameter(self::$sonarUrl),
            '/api/hotspots/show',
            ['hotspot' => $hotspotKey]
        );

        $this->logger->debug("[Batch HotspotDétail] 🛠️ Appel API SonarQube", ['url' => $url]);
        $result = $this->client->httpSonarQube($url);

        if (isset($result['code']) && in_array($result['code'], [400, 401, 403, 404, 407, 414, 418, 422, 429, 500, 502, 503, 504, 505])) {
            $this->logger->error("[HotspotDetail] ❌ Erreur API SonarQube", [
                'url' => $url,
                'code' => $result['code'],
                'erreur' => $result['erreur'] ?? 'Erreur inconnue.'
            ]);

            return [
                'code' => $result['code'],
                'erreur' => $result['erreur'] ?? 'Erreur Sonar inconnue.'
            ];
        }

        if (!array_key_exists('json', $result)) {
            $this->logger->error("[HotspotDetail] ❌ Résultat API invalide ou vide", [
                'hotspot_key' => $hotspotKey
            ]);

            return [
                'security_category' =>  'NC',
                'severity' => 'NC',
                'niveau' => 'NC',
                'status' => 'NC',
                'resolution' => 'NC',
                'frontend' => 'NC',
                'backend' => 'NC',
                'autre' => 'NC',
                'file_name' => 'NC',
                'file_path' => 'NC',
                'line' => 'NC',
                'rule_key' => 'NC',
                'rule_name' => 'NC',
                'message' => 'Aucune données trouvée pour ce projet.',
                'hotspot_key' => 'NC',
            ];
        }

        // Hotspot trouvé mais non évalué par SonarQube : qualifié MEDIUM par défaut.
        $severity = empty($result['json']['rule']['vulnerabilityProbability']) ? 'MEDIUM' : $result['json']['rule']['vulnerabilityProbability'];
        $niveau = $this->vulnerabilityProbability($severity);

        $score_frontend = $score_backend = $score_autre = $score_inconnu = 0;
        $path = '';
        if (array_key_exists('path', $result['json']['component'])) {
            $path = $result['json']['component']['path'];
        } elseif (array_key_exists('component', $result['json'])) {
            // ex. "key" => "fr.ma-moulinette:ma-moulinette:assets/js/app-password.js"
            $path = str_replace($maven_key . ':', '', $result['json']['component']['key']);
        } else {
            // Branche intentionnellement vide (else terminal requis par la règle S126).
            $this->logger->debug('[BatchHotspotDetail] 🔍 Aucune clé path/component trouvée dans le résultat JSON.');
        }

        $liste_frontend = $this->getParameter('module.frontend');
        $liste_backend = $this->getParameter('module.backend');
        $liste_autre = $this->getParameter('module.autre');

        $frontend = array_map('strtolower', array_map('trim', explode(',', $liste_frontend)));
        $backend = array_map('strtolower', array_map('trim', explode(',', $liste_backend)));
        $autre = array_map('strtolower', array_map('trim', explode(',', $liste_autre)));

        foreach ($frontend as $module) {
            if (preg_match("/\b$module\b/", $path)) {
                $score_frontend = 1;
                break;
            }
        }

        foreach ($backend as $module) {
            if (preg_match("/\b$module\b/", $path)) {
                $score_backend = 1;
                break;
            }
        }

        foreach ($autre as $module) {
            if (preg_match("/\b$module\b/", $path)) {
                $score_autre = 1;
                break;
            }
        }
        $score_inconnu = ($score_frontend === 0 && $score_backend === 0 && $score_autre === 0) ? 1 : 0;

        return [
            'security_category' => $result['json']['rule'] ? $result['json']['rule']['securityCategory'] : 'NC',
            'severity' => $severity,
            'niveau' => $niveau,
            'status' => $result['json']['status'],
            'resolution' => $result['json']['resolution'] ?? 'Todo',
            'frontend' => $score_frontend,
            'backend' => $score_backend,
            'autre' => $score_autre,
            'inconnu' => $score_inconnu,
            'file_name' => $result['json']['component'] ? $result['json']['component']['name'] : 'NC',
            'file_path' => $path,
            'line' => empty($result['json']['line']) ? 0 : $result['json']['line'],
            'rule_key' => $result['json']['rule'] ? $result['json']['rule']['key'] : 'NC',
            'rule_name' => $result['json']['rule'] ? $result['json']['rule']['name'] : 'NC',
            'message' => $result['json']['message'],
            'hotspot_key' => $result['json']['key'],
        ];
    }

    /**
     * Collecte le détail de chaque hotspot TO_REVIEW du projet et les insère
     * dans HotspotDetails, puis calcule les compteurs de menaces potentielles.
     *
     * @param string $maven_key
     * @param string $mode_collecte
     * @param string $utilisateur_collecte
     *
     * @return array<int|string, mixed>
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    public function batchCollecteHotspotDetail(string $maven_key, string $mode_collecte, string $utilisateur_collecte): array
    {
        $mavenKey = htmlspecialchars($maven_key, ENT_QUOTES, 'UTF-8');
        $hotspotsRepos = $this->em->getRepository(Hotspots::class);
        $hotspotDetailsRepos = $this->em->getRepository(HotspotDetails::class);
        $informationProjetRepos = $this->em->getRepository(InformationProjet::class);

        $this->logger->info('[Batch HotspotDétail] ℹ️ Début de collecte du détail des hotspots.', [
            'maven_key' => $maven_key,
            'mode_collecte' => $mode_collecte,
            'utilisateur' => $utilisateur_collecte
        ]);

        $map = ['maven_key' => $maven_key];
        $information = $informationProjetRepos->selectInformationProjetVersion($map);
        if ($information['code'] !== 200) {
            $this->logger->error('[HotspotDetail] ❌ Erreur récupération projet', [
                'maven_key' => $maven_key,
                'erreur' => $information['erreur']
            ]);

            return [
                'code' => $information['code'],
                'erreur' => $information['erreur']
            ];
        }

        if (empty($information['info'])) {
            $this->logger->warning('[HotspotDetail] ⚠️ Aucune information trouvée sur le projet', [
                'maven_key' => $maven_key
            ]);

            return [
                'code' => 404,
                'message' => "Aucune information n'a été trouvée (Erreur 404)."
            ];
        }

        $dateVersion = new \DateTimeImmutable($information['info']['date'], new \DateTimeZone(self::$europeParis));
        $date = new \DateTimeImmutable('now', new \DateTimeZone(self::$europeParis));

        $map = ['maven_key' => $mavenKey];
        $liste = $hotspotsRepos->selectHotspotsToReview($map);

        if ($liste['code'] !== 200) {
            $this->logger->error('[HotspotDetail] ❌ Échec de la requête selectHotspotsToReview.', [
                'maven_key' => $maven_key,
                'erreur' => $liste['erreur']
            ]);

            return [
                'code' => $liste['code'],
                'erreur' => $liste['erreur']
            ];
        }

        $map = ['maven_key' => $mavenKey];
        $delete = $hotspotDetailsRepos->deleteHotspotDetailsMavenKey($map);

        if ($delete['code'] !== 200) {
            $this->logger->error('[HotspotDetail] ❌ Échec de la requête deleteHotspotsDetailsMavenKey.', [
                'maven_key' => $maven_key,
                'erreur' => $delete['erreur']
            ]);

            return [
                'code' => $delete['code'],
                'erreur' => $delete['erreur']
            ];
        }


        if (empty($liste['liste'])) {
            $this->logger->warning('[HotspotDetail] ⚠️ Liste TO_REVIEW vide', [
                'maven_key' => $maven_key
            ]);

            return [
                'code' => 200,
                'message' => "Liste est vide. Aucune menace potentielle n'a été trouvée.",
                'nombre' => 0,
                'historique' => [
                    'menace_potentielle_totale' => 0,
                    'menace_potentielle_to_review_high' => 0,
                    'menace_potentielle_to_review_medium' => 0,
                    'menace_potentielle_to_review_low' => 0,
                    'menace_potentielle_reviewed_high' => 0,
                    'menace_potentielle_reviewed_medium' => 0,
                    'menace_potentielle_reviewed_low' => 0
                ]
            ];
        }

        $ligne = 0;
        $mapDataGeneral = [];
        $mapDataDetail = [];
        $mapData = [];

        foreach ($liste['liste'] as $elt) {
            $ligne++;
            $mapDataDetail = $this->hotspotDetail($mavenKey, $elt['hotspot_key']);
            $mapDataGeneral = [
                'mode_collecte' => $mode_collecte,
                'utilisateur_collecte' => $utilisateur_collecte,
                'maven_key' => $mavenKey,
                'version' => $information['info']['version'],
                'date_version' => $dateVersion,
                'date_enregistrement' => $date,
                'hotspot_key' => $elt['hotspot_key']
            ];
            $mapData[] = array_merge($mapDataGeneral, $mapDataDetail);
        }

        $insert = $hotspotDetailsRepos->insertHotspotDetails($mapData);

        if ($insert['code'] !== 200) {
            $this->logger->error('[HotspotDetail] ❌ Échec de la requête insertHotspotDetails.', [
                'maven_key' => $maven_key,
                'erreur' => $insert['erreur']
            ]);

            return [
                'code' => $insert['code'],
                'erreur' => $insert['erreur']
            ];
        }

        $this->logger->info('[HotspotDetail] ℹ️ Détails des hotspots collectés et enregistrés', [
            'maven_key' => $maven_key,
            'utilisateur' => $utilisateur_collecte,
            'nombre_détails' => count($mapData)
        ]);

        // Compte les "menaces potentielles" (hotspots) par niveau 1/2/3, pour TO_REVIEW et REVIEWED.
        $map = ['maven_key' => $maven_key, 'status' => 'TO_REVIEW'];
        $getToReview = $hotspotsRepos->selectHotspotsByNiveau($map);

        if ($getToReview['code'] !== 200) {
            return [
                'code' => $getToReview['code'],
                'type' => 'error',
                'message' => "La récupération des données a échouée pour selectHotspotsByNiveau avec TO_REVIEW (Erreur {$getToReview['code']}).",
                'trace' => $getToReview['erreur'],
                'test' => 'TO_REVIEW'
            ];
        }

        $map = ['maven_key' => $maven_key, 'status' => 'REVIEWED'];

        $getReviewed = $hotspotsRepos->selectHotspotsByNiveau($map);
        if ($getReviewed['code'] !== 200) {

            return [
                'code' => $getReviewed['code'],
                'type' => 'error',
                'message' => "La récupération des données a échouée pour selectHotspotsByNiveau avec REVIEWED (Erreur {$getReviewed['code']}).",
                'trace' => $getReviewed['erreur'],
                'test' => 'REVIEWED'
            ];
        }

        $toReview = $this->vulnerabilityProbabilityListe($getToReview['liste']);
        $reviewed = $this->vulnerabilityProbabilityListe($getReviewed['liste']);

        $historique = [
            'menace_potentielle_totale' => $toReview['total'] ?? 0,
            'menace_potentielle_to_review_high' => $toReview['high'] ?? 0,
            'menace_potentielle_to_review_medium' => $toReview['medium'] ?? 0,
            'menace_potentielle_to_review_low' => $toReview['low'] ?? 0,
            'menace_potentielle_reviewed_high' => $reviewed['high'] ?? 0,
            'menace_potentielle_reviewed_medium' => $reviewed['medium'] ?? 0,
            'menace_potentielle_reviewed_low' => $reviewed['low'] ?? 0
        ];

        return [
            'code' => 200,
            'nombre' => count($liste),
            'message' => "La collecte deu détail des menaces potentielles du projet est terminée.",
            'historique' => $historique,
        ];
    }
}
