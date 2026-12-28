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
use App\Entity\{Hotspots, InformationProjet};
use App\Service\{ClientService, UrlBuilderService, GetSonarVersionService};

/**
 * Collecte les security hotspots SonarQube d'un projet.
 */
class BatchCollecteHotspotController extends AbstractController
{
    private static string $sonarUrl = "sonar.url";
    private static string $europeParis = "Europe/Paris";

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
        private GetSonarVersionService $sonarVersion,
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
     * Collecte les hotspots pour l'application.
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
    public function BatchCollecteHotspot(string $maven_key, string $mode_collecte, string $utilisateur_collecte): array
    {
        $maven_key = htmlspecialchars($maven_key, ENT_QUOTES, 'UTF-8');
        $hotspotsRepos = $this->em->getRepository(Hotspots::class);
        $informationProjetRepos = $this->em->getRepository(InformationProjet::class);

        $this->logger->info('[Batch Hotspot] ℹ️ Début de collecte pour les hotspots du projet.', [
            'maven_key' => $maven_key,
            'mode_collecte' => $mode_collecte,
            'utilisateur' => $utilisateur_collecte
        ]);

        $map = ['maven_key' => $maven_key];
        $select = $informationProjetRepos->selectInformationProjetVersion($map);

        if ($select['code'] != 200) {
            $this->logger->error('[Batch Hotspot] ❌ Erreur lors de la récupération des infos projet', [
                'maven_key' => $maven_key,
                'erreur' => $select['erreur']
            ]);

            return [
                'code' => $select['code'],
                'erreur' => $select['erreur']
            ];
        }

        if (!$select['info']) {
            $this->logger->info('[Batch Hotspot] ℹ️ Aucune information trouvée sur le projet', [
                'maven_key' => $maven_key
            ]);

            return [
                'code' => 404,
                'erreur' => 'Aucune information trouvée sur le projet.'
            ];
        }

        $dateVersion = new \DateTimeImmutable($select['info']['date'], new \DateTimeZone(self::$europeParis));

        // projectKey supprimé (pas juste déprécié) sur /api/hotspots/search depuis
        // SonarQube 2026.10, remplacé par project (cf. GetSonarVersionService::hotspotProjectParam()).
        $url = $this->urlBuilder->build(
            $this->getParameter(self::$sonarUrl),
            '/api/hotspots/search',
            [$this->sonarVersion->hotspotProjectParam() => $maven_key, 'ps' => 500, 'p' => 1]
        );

        $this->logger->debug("[Batch Hotspot] 🛠️ Appel API SonarQube", ['url' => $url]);
        $result = $this->client->httpSonarQube($url);

        if (isset($result['code']) && in_array($result['code'], [400, 401, 403, 404, 407, 414, 418, 422, 429, 500, 502, 503, 504, 505])) {
            $this->logger->error("[Batch Hotspot] ❌ Erreur API SonarQube {$url}", [
                'code' => $result['code'],
                'erreur' => $result['erreur'] ?? 'Erreur Sonar inconnue.'
            ]);

            return [
                'code' => $result['code'],
                'erreur' => $result['erreur'] ?? 'Erreur Sonar inconnue.'
            ];
        }

        $date = new \DateTimeImmutable('now', new \DateTimeZone(self::$europeParis));

        $map = ['maven_key' => $maven_key];
        $delete = $hotspotsRepos->deleteHotspotsMavenKey($map);

        if ($delete['code'] != 200) {
            $this->logger->error('[Batch Hotspot] ❌ Échec de suppression des anciens hotspots', [
                'maven_key' => $maven_key,
                'erreur' => $delete['erreur']
            ]);

            return [
                'code' => $delete['code'],
                'erreur' => $delete['erreur']
            ];
        }

        $map = [];
        $high = $medium = $low = 0;
        if ($result['json']['paging']['total'] !== 0) {
            foreach ($result['json']['hotspots'] as $value) {
                $niveau = $this->vulnerabilityProbability($value['vulnerabilityProbability']);
                switch ($niveau) {
                    case 1:
                        $high++;
                        break;
                    case 2:
                        $medium++;
                        break;
                    case 3:
                        $low++;
                        break;
                    default:
                        break;
                }

                $map[] = [
                    'maven_key' => $maven_key,
                    'version' => $select['info']['version'],
                    'date_version' => $dateVersion,
                    'hotspot_key' => $value['key'] ?? 'NC',
                    'security_category' => $value['securityCategory'] ?? 'NC',
                    'rule_key' => $value['ruleKey'] ?? 'NC',
                    'probability' => $value['vulnerabilityProbability'],
                    'status' => $value['status'] ?? 'NC',
                    'resolution' => $value['resolution'] ?? '',
                    'niveau' => $niveau,
                    'mode_collecte' => $mode_collecte,
                    'utilisateur_collecte' => $utilisateur_collecte,
                    'date_enregistrement' => $date
                ];
            }
        } else {
            // Aucun hotspot : ligne 'NC' insérée quand même pour marquer qu'une collecte a eu lieu.
            $niveau = $this->vulnerabilityProbability('NC');
            $map[] = [
                'maven_key' => $maven_key,
                'version' => $select['info']['version'],
                'date_version' => $dateVersion,
                'hotspot_key' => 'NC',
                'security_category' => 'NC',
                'rule_key' => 'NC',
                'probability' => 'NC',
                'status' => 'NC',
                'resolution' => '',
                'niveau' => $niveau,
                'mode_collecte' => $mode_collecte,
                'utilisateur_collecte' => $utilisateur_collecte,
                'date_enregistrement' => $date
            ];
        }

        $insert = $hotspotsRepos->insertHotspots($map);

        if ($insert['code'] !== 200) {
            $this->logger->error('[Batch Hotspot] ❌ Échec de la requête insertHotspots', [
                'maven_key' => $maven_key,
                'erreur' => $insert['erreur']
            ]);

            return [
                'code' => $insert['code'],
                'erreur' => $insert['erreur']
            ];
        }

        $historique = [
            'hotspot_high' => $high,
            'hotspot_medium' => $medium,
            'hotspot_low' => $low,
            'nombre_hotspot' => $high + $medium + $low
        ];

        $this->logger->info('[Batch Hotspot] ℹ️ Collecte terminée avec succès', [
            'maven_key' => $maven_key,
            'utilisateur' => $utilisateur_collecte,
            'nombre_total' => $high + $medium + $low,
            'high' => $high,
            'medium' => $medium,
            'low' => $low
        ]);

        return [
            'code' => 200,
            'message' => "La collecte des hotspots pour ce projet est terminée.",
            'historique' => $historique
        ];
    }
}
