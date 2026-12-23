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
use App\Entity\NoSonar;
use App\Service\{ClientService, UrlBuilderService, GetSonarVersionService};

/**
 * Collecte des annotations noSonar/suppressWarning/noPMD/checkstyle d'un projet.
 */
class BatchCollecteNoSonarController extends AbstractController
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
     * Collecte les annotations noSonar/suppressWarning/noPMD/checkstyle et les
     * insère dans NoSonar.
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
    public function BatchCollecteNoSonar(string $maven_key, string $mode_collecte, string $utilisateur_collecte): array
    {
        $maven_key = htmlspecialchars($maven_key, ENT_QUOTES, 'UTF-8');
        $noSonarRepository = $this->em->getRepository(NoSonar::class);
        $date = new \DateTimeImmutable('now', new \DateTimeZone(self::$europeParis));

        $this->logger->info('[Batch NoSonar] ℹ️ Début de collecte des annotations noSonar et suppressWarning', [
            'maven_key' => $maven_key,
            'mode_collecte' => $mode_collecte,
            'utilisateur' => $utilisateur_collecte
        ]);

        // componentKeys renommée components depuis SonarQube 10.2 (cf. componentKeyParam()).
        $url = $this->urlBuilder->build(
            $this->getParameter(self::$sonarUrl),
            '/api/issues/search',
            [
                $this->sonarVersion->componentKeyParam() => $maven_key,
                // Les 6 rules couvrent tout le switch en aval (java:S1310 = no_pmd,
                // java:S1315 = check_style) ; en retirer une laisse sa colonne historique à NULL.
                'rules' => 'java:S1309,java:S1310,java:S1315,java:NoSonar,python:NoSonar,php:NoSonar',
                'p' => 1,
                'ps' => 500
            ]
        );

        $this->logger->debug('[Batch Logger] 🛠️ Appel API SonarQube', ['url' => $url]);
        $result = $this->client->httpSonarQube($url);

        if (isset($result['code']) && in_array($result['code'], [400, 401, 403, 404, 407, 414, 418, 422, 429, 500, 502, 503, 504, 505])) {
            $this->logger->error('[Batch NoSonar] ❌ Erreur SonarQube', [
                'url' => $url,
                'code' => $result['code'],
                'erreur' => $result['erreur'] ?? 'Erreur Sonar inconnue.'
            ]);
            return [
                'code' => $result['code'],
                'erreur' => $result['erreur'] ?? 'Erreur Sonar inconnue.'
            ];
        }

        $map = ['maven_key' => $maven_key];
        $delete = $noSonarRepository->deleteNoSonarMavenKey($map);
        if ($delete['code'] != 200) {
            $this->logger->error('[Batch NoSonar] ❌ Échec de la requête deleteNoSonarMavenKey', [
                'maven_key' => $maven_key,
                'erreur' => $delete['erreur']
            ]);

            return [
                'code' => $delete['code'],
                'erreur' => $delete['erreur']
            ];
        }

        // Dénombrement des annotations noSonar/noPMD/checkstyle/suppressWarning trouvées.
        $java_no_sonar = $python_no_sonar = $php_no_sonar = $suppress_warning = $no_pmd = $check_style = $inconnu = 0;
        $mapData = [];
        if ($result['json']['paging']['total'] !== 0) {
            foreach ($result['json']['issues'] as $issue) {
                switch ($issue['rule']) {
                    case 'java:S1309':
                        $suppress_warning++;
                        break;
                    case 'java:S1310':
                        $no_pmd++;
                        break;
                    case 'java:S1315':
                        $check_style++;
                        break;
                    case 'java:NoSonar':
                        $java_no_sonar++;
                        break;
                    case 'python:NoSonar':
                        $python_no_sonar++;
                        break;
                    case 'php:NoSonar':
                        $php_no_sonar++;
                        break;
                    default:
                        $inconnu++;
                        break;
                }
                $component = str_replace('$maven_key :', '', $issue['component']);
                $line = empty($issue['line']) ? 0 : $issue['line'];

                $mapData[] = [
                    'maven_key' => $maven_key,
                    'rule' => $issue["rule"],
                    'component' => $component,
                    'line' => $line,
                    'mode_collecte' => $mode_collecte,
                    'utilisateur_collecte' => $utilisateur_collecte,
                    'date_enregistrement' => $date
                ];
            }
        } else {
            $this->logger->info("[Batch NoSonar] ℹ️ Il n'y a pas de no_sonar ou de suppress_warning.");
        }

        $this->logger->debug('[Batch NoSonar] 🛠️  Résultats analysés', [
            'java_no_sonar' => $java_no_sonar,
            'python_no_sonar' => $python_no_sonar,
            'php_no_sonar' => $php_no_sonar,
            'check_style' => $check_style,
            'no_pmd' => $no_pmd,
            'suppress_warning' => $suppress_warning,
            'inconnu' => $inconnu
        ]);

        $insert = $noSonarRepository->insertNoSonar($mapData);
        if ($insert['code'] != 200) {
            $this->logger->error('[Batch NoSonar] ❌ Échec de la requête insertNoSonar', [
                'maven_key' => $maven_key,
                'erreur' => $insert['erreur']
            ]);
            return [
                'code' => $insert['code'],
                'erreur' => $insert['erreur']
            ];
        }

        $this->logger->info('[Batch NoSonar] ℹ️ Insertion terminée avec succès', [
            'java_no_sonar' => $java_no_sonar,
            'python_no_sonar' => $python_no_sonar,
            'php_no_sonar' => $php_no_sonar,
            'check_style' => $check_style,
            'no_pmd' => $no_pmd,
            'suppress_warning' => $suppress_warning,
            'inconnu' => $inconnu
        ]);

        $historique = [
            'java_no_sonar' => $java_no_sonar,
            'python_no_sonar' => $python_no_sonar,
            'php_no_sonar' => $php_no_sonar,
            'check_style' => $check_style,
            'no_pmd' => $no_pmd,
            'suppress_warning' => $suppress_warning,
            'total_no_sonar' => $java_no_sonar + $python_no_sonar + $php_no_sonar,
        ];

        return [
            'code' => 200,
            'message' => 'La collecte des annotations noSonar et suppressWarning est terminée.',
            'historique' => $historique
        ];
    }
}
