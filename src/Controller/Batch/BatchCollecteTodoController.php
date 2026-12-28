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
use App\Entity\Todo;
use App\Service\{ClientService, UrlBuilderService};

/**
 * Collecte les TODO/FIXME (règle S1135 et équivalents) d'un projet, par langage.
 */
class BatchCollecteTodoController extends AbstractController
{
    private static string $sonarUrl = "sonar.url";
    private static string $europeParis = "Europe/Paris";
    private static string $erreurSonarInconnue = 'Erreur SonarQube inconnue.';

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
     * Appelle /api/issues/search pour une page donnée (règles TODO multi-langages).
     *
     * @param int $index
     * @param int $batchSize
     *
     * @return array<int|string, mixed>
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    private function batchCollecte(string $maven_key, int $index, int $batchSize): array
    {
        $maven_key = htmlspecialchars($maven_key, ENT_QUOTES, 'UTF-8');

        $url = $this->urlBuilder->build(
            $this->getParameter(self::$sonarUrl),
            '/api/issues/search',
            [
                'projects' => $maven_key,
                'rules' => 'javascript:S1135,xml:S1135,typescript:S1135,Web:S1135,java:S1135,php:s1135,ruby:s1135,python:s1135',
                'p' => $index,
                'ps' => $batchSize
            ]
        );

        $this->logger->debug('[Batch Todo] 🛠️ Appel API SonarQube', ['url' => $url]);
        $result = $this->client->httpSonarQube($url);

        if (isset($result['code']) && in_array($result['code'], [400, 401, 403, 404, 407, 414, 418, 422, 429, 500, 502, 503, 504, 505])) {
            $this->logger->error('[Batch Todo] ❌ Erreur SonarQube', [
                'url' => $url,
                'code' => $result['code'],
                'erreur' => $result['erreur'] ?? self::$erreurSonarInconnue
            ]);
            return [
                'code' => $result['code'],
                'erreur' => $result['erreur'] ?? self::$erreurSonarInconnue
            ];
        }

        $this->logger->debug('[Batch Todo] 🛠️ Résultat API SonarQube reçu', [
            'total' => $result['json']['paging']['total'] ?? 'inconnu'
        ]);

        return $result['json'];
    }

    /**
     * Collecte les TODO/FIXME du projet, page par page, et les insère dans Todo.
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
    public function BatchCollecteTodo(string $maven_key, string $mode_collecte, string $utilisateur_collecte): array
    {
        $maven_key = htmlspecialchars($maven_key, ENT_QUOTES, 'UTF-8');
        $todoRepository = $this->em->getRepository(Todo::class);
        $date = new \DateTimeImmutable('now', new \DateTimeZone(self::$europeParis));

        $this->logger->info('[Batch Todo] ℹ️ Début de collecte des todo pour le projet', [
            'maven_key' => $maven_key,
            'mode_collecte' => $mode_collecte,
            'utilisateur' => $utilisateur_collecte
        ]);

        // Appel léger (1 résultat) pour connaître le total avant de paginer.
        $result = $this->batchCollecte($maven_key, 1, 1);

        // Si batchCollecte a renvoyé une erreur HTTP, on propage sans toucher à la DB.
        if (isset($result['code']) && in_array($result['code'], [400, 401, 403, 404, 407, 414, 418, 422, 429, 500, 502, 503, 504, 505])) {
            return [
                'code' => $result['code'],
                'erreur' => $result['erreur'] ?? self::$erreurSonarInconnue
            ];
        }

        $batchSize = 500;
        $maxPages = 20;

        $map = ['maven_key' => $maven_key];
        $this->logger->debug('[Batch Todo] 🛠️ Suppression des anciennes entrées TODO');

        $delete = $todoRepository->deleteTodoMavenKey($map);

        if ($delete['code'] !== 200) {
            $this->logger->error('[Batch Todo] ❌ Échec de la requête deleteTodoMavenKe', [
                'code' => $delete['code'],
                'erreur' => $delete['erreur']
            ]);

            return [
                'code' => $delete['code'],
                'erreur' => $delete['erreur']
            ];
        }

        // Le retour "pas de todos" doit exposer la même shape que le retour nominal (clé
        // 'historique' avec tous les compteurs à 0), sinon ApiCollecteController::apiCollecteTodo
        // plante sur une clé 'historique' absente.
        if (empty($result['issues']) || $result['paging']['total'] === 0) {
            $this->logger->info('[Batch Todo] ℹ️ Aucun TODO trouvé pour ce projet.', [
                'maven_key' => $maven_key
            ]);

            return [
                'code' => 200,
                'nombre' => 0,
                'message' => 'La collecte des todo pour le projet est terminées, aucun todo trouvé.',
                'historique' => [
                    'java_todo'       => 0,
                    'python_todo'     => 0,
                    'php_todo'        => 0,
                    'xml_todo'        => 0,
                    'web_todo'        => 0,
                    'javascript_todo' => 0,
                    'typescript_todo' => 0,
                    'ruby_todo'       => 0,
                    'total_todo'      => 0,
                ],
            ];
        }

        $java_todo = $python_todo = $php_todo = $xml_todo = $web_todo = $javascript_todo = $typescript_todo = $ruby_todo = $inconnu = 0;
        $mapData = [];
        for ($i = 1; $i <= $maxPages; $i++) {
            $result = $this->batchCollecte($maven_key, $i, $batchSize);

            if (empty($result['issues'])) {
                $this->logger->debug("[Batch Todo] 🛠️ Aucune issue trouvée à la page {$i}, fin de boucle.");
                break;
            }

            foreach ($result['issues'] as $issueData) {
                $component = str_replace('$maven_key :', '', $issueData['component']);
                $line = empty($issueData['line']) ? 0 : $issueData['line'];

                $mapData[] = [
                    'maven_key' => $maven_key,
                    'rule' => $issueData['rule'],
                    'component' => $component,
                    'line' => $line,
                    'mode_collecte' => $mode_collecte,
                    'utilisateur_collecte' => $utilisateur_collecte,
                    'date_enregistrement' => $date
                ];

                switch ($issueData['rule']) {
                    case 'java:S1135':
                        $java_todo++;
                        break;
                    case 'php:S1135':
                        $php_todo++;
                        break;
                    case 'xml:S1315':
                        $xml_todo++;
                        break;
                    case 'web:S1135':
                        $web_todo++;
                        break;
                    case 'python:S1135':
                        $python_todo++;
                        break;
                    case 'javascript:S1135':
                        $javascript_todo++;
                        break;
                    case 'typescript:S1135':
                        $typescript_todo++;
                        break;
                    case 'ruby:S1135':
                        $ruby_todo++;
                        break;
                    default:
                        $inconnu++;
                        break;
                }
            }

            $batchInsert = $todoRepository->insertTodo($mapData);

            if ($batchInsert['code'] !== 200) {
                $this->logger->error('[Batch Todo] ❌ Échec de la requête insertTodo', [
                    'code' => $batchInsert['code'],
                    'erreur' => $batchInsert['erreur']
                ]);

                return [
                    'code' => $batchInsert['code'],
                    'type' => 'error',
                    'message' => "Une erreur est survenue lors de la mise à jour de la table ({$batchInsert['code']}).",
                    'erreur' => $batchInsert['erreur']
                ];
            }

            $mapData = [];
        }

        $nombre = $result['paging']['total'] ?? 0;

        $this->logger->info('[Batch Todo] ℹ️ Collecte terminée avec succès', [
            'maven_key' => $maven_key,
            'total_todo' => $nombre
        ]);

        $historique = [
            'java_todo' => $java_todo,
            'python_todo' => $python_todo,
            'php_todo' => $php_todo,
            'xml_todo' => $xml_todo,
            'web_todo' => $web_todo,
            'javascript_todo' => $javascript_todo,
            'typescript_todo' => $typescript_todo,
            'ruby_todo' => $ruby_todo,
            'total_todo' => $nombre,
        ];

        return [
            'code' => 200,
            'nombre' => $result['paging']['total'] ?? 0,
            'message' => 'La collecte des todo pour le projet est terminées.',
            'historique' => $historique
        ];
    }
}
