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
use App\Entity\{InformationProjet, Logger, LoggerDetail};
use App\Service\{ClientService, UrlBuilderService, GetSonarVersionService};

/**
 * Collecte les logs instrumentés par le plugin SonarQube track-logger-method
 * (info/warn/error/debug), agrégés et en détail par fichier/framework.
 */
class BatchCollecteLoggerController extends AbstractController
{
    private static string $sonarUrl = "sonar.url";
    private static string $trackLoggerMethod = 'track-logger-method:';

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
     * Fonction générique pour executer une requête et retourner le résultat dans un tableau
     *
     * @param array<int|string, mixed> $queryParams
     *
     * @return array<int|string, mixed>
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    private function makeRequest(array $queryParams): array
    {
        // /api/project_analyses/search ne supporte pas statuses=OPEN + rules=... (propres
        // à /api/issues/search) : toléré en Sonar 9, 400 en Sonar 10+. /api/issues/search
        // est le bon endpoint, compatible 7+.
        $url = $this->urlBuilder->build(
            $this->getParameter(self::$sonarUrl),
            '/api/issues/search',
            $queryParams
        );

        $this->logger->debug('[Batch Logger] 🛠️ Appel API SonarQube', ['url' => $url]);
        $result = $this->client->httpSonarQube($url);

        if (isset($result['code']) && in_array($result['code'], [400, 401, 403, 404, 407, 414, 418, 422, 429, 500, 502, 503, 504, 505])) {
            $this->logger->error('[Batch Logger] ❌ Erreur SonarQube', [
                'url' => $url,
                'code' => $result['code'],
                'erreur' => $result['erreur'] ?? 'Erreur Sonar inconnue.'
            ]);

            return [
                'code' => $result['code'],
                'erreur' => $result['erreur'] ?? 'Erreur Sonar inconnue.'
            ];
        }

        // Le tableau d'issues (jusqu'à ps=500) sert à peupler logger_details
        // (1 ligne par occurrence, drill-down par fichier + framework).
        return [
            'total'  => $result['json']['paging']['total'] ?? -1,
            'issues' => $result['json']['issues'] ?? [],
        ];
    }

    /**
     * Parse une issue Sonar en row `logger_details`. Retourne null si la row
     * est invalide (sans level ou sans file_path qui sont NOT NULL en BDD).
     *
     * Défensif (compat plugin v1.x) : framework et line_number peuvent être
     * null sans rejeter la row.
     *
     * @param array<string, mixed> $issue
     *
     * @return array<string, mixed>|null
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    private static function parseIssueToDetail(
        array $issue,
        string $mavenKey,
        ?string $projectVersion,
        string $modeCollecte,
        string $utilisateurCollecte,
        \DateTimeImmutable $date,
    ): ?array {
        // level depuis `rule` : "track-logger-method:track-<level>-method"
        $rule = (string) ($issue['rule'] ?? '');
        if (preg_match('/track-(\w+)-method$/u', $rule, $m) !== 1) {
            // rule malformee, on skip
            return null;
        }
        $level = strtolower($m[1]);

        // framework depuis le `message` (plugin v2+). Pattern : "...[<framework>]"
        // En v1, le message n'a pas de [...] -> framework = null (insertion quand meme).
        $framework = null;
        $message = (string) ($issue['message'] ?? '');
        if (preg_match('/\[([^\]]+)\]\s*$/u', $message, $m) === 1) {
            $framework = trim($m[1]);
        }

        // file_path depuis `component` : "<group>:<artifact>:<chemin/dans/repo>"
        // On prend tout apres les 2 premiers ':' (le chemin peut en contenir).
        $component = (string) ($issue['component'] ?? '');
        $parts = explode(':', $component, 3);
        if (count($parts) !== 3 || $parts[2] === '') {
            // pas de file_path identifiable, on skip (NOT NULL)
            return null;
        }
        $filePath  = $parts[2];
        $fileName  = basename($filePath);
        // ex: ApplicationExceptionHandler.java -> ApplicationExceptionHandler
        $className = pathinfo($fileName, PATHINFO_FILENAME);

        // `line` est absent (jamais null, absent de la clé) sur certaines issues ;
        // la ligne reste exposée via `textRange.startLine`, repli avant d'abandonner.
        if (isset($issue['line'])) {
            $lineNumber = (int) $issue['line'];
        } elseif (isset($issue['textRange']['startLine'])) {
            $lineNumber = (int) $issue['textRange']['startLine'];
        } else {
            $lineNumber = null;
        }
        $sonarIssueKey = isset($issue['key']) ? (string) $issue['key'] : null;

        return [
            'maven_key'            => $mavenKey,
            'project_version'      => $projectVersion,
            'level'                => $level,
            'framework'            => $framework,
            'file_path'            => $filePath,
            'file_name'            => $fileName,
            'class_name'           => $className,
            'line_number'          => $lineNumber,
            'sonar_issue_key'      => $sonarIssueKey,
            'mode_collecte'        => $modeCollecte,
            'utilisateur_collecte' => $utilisateurCollecte,
            'date_enregistrement'  => $date,
        ];
    }

    /**
     * Collecte les logs track-logger-method du projet et les insère dans Logger (+ LoggerDetail).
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
    public function BatchCollecteLogger(string $maven_key, string $mode_collecte, string $utilisateur_collecte): array
    {
        $maven_key = htmlspecialchars($maven_key, ENT_QUOTES, 'UTF-8');
        $loggerRepos = $this->em->getRepository(Logger::class);

        $this->logger->info('[Batch Logger] ℹ️ Début de collecte pour les logger Java', [
            'maven_key' => $maven_key,
            'mode_collecte' => $mode_collecte,
            'utilisateur' => $utilisateur_collecte
        ]);

        $loggerPlugin = $this->getParameter('track.logger.method');
        if ((bool)$loggerPlugin === false || $loggerPlugin === 'false' || $loggerPlugin === 'False') {
            $this->logger->info("[Batch Logger] ⚠️ Collecte non lancée : plugin désactivé (TRACK_LOGGER_METHOD=false)", [
                'maven_key' => $maven_key
            ]);

            return [
                'code' => 404,
                'message' => "La collecte des LOGGERS n'a pas été lancée. (TRACK_LOGGER_METHOD=false).",
                'historique' => [
                    'logger_info' => 0,
                    'logger_warn' => 0,
                    'logger_error' => 0,
                    'logger_debug' => 0,
                ]
            ];
        }

        $method = [
            'track-info-method',
            'track-warn-method',
            'track-error-method',
            'track-debug-method'
        ];
        // componentKeys renommée components depuis SonarQube 10.2, statuses renommée
        // issueStatuses depuis la 10.4 (cf. GetSonarVersionService::issueStatusParam()).
        $componentKeyParam = $this->sonarVersion->componentKeyParam();
        $issueStatus = $this->sonarVersion->issueStatusParam();
        $queryParams = [
            $method[0] => [
                $componentKeyParam => $maven_key,
                'facets'  => 'rules',
                $issueStatus['param'] => $issueStatus['value'],
                'rules' => self::$trackLoggerMethod . $method[0],
                'ps' => 500
            ],
            $method[1] => [
                $componentKeyParam => $maven_key,
                'facets'  => 'rules',
                $issueStatus['param'] => $issueStatus['value'],
                'rules' => self::$trackLoggerMethod . $method[1],
                'ps' => 500
            ],
            $method[2] => [
                $componentKeyParam => $maven_key,
                'facets'  => 'rules',
                $issueStatus['param'] => $issueStatus['value'],
                'rules' => self::$trackLoggerMethod . $method[2],
                'ps' => 500
            ],
            $method[3] => [
                $componentKeyParam => $maven_key,
                'facets'  => 'rules',
                $issueStatus['param'] => $issueStatus['value'],
                'rules' => self::$trackLoggerMethod . $method[3],
                'ps' => 500
            ]
        ];

        $results = [];
        foreach ($method as $tracker) {
            $this->logger->debug("[Batch Logger] 🛠️ Appel API Sonar : {$tracker}", [
                'params' => $queryParams[$tracker]
            ]);
            $results[$tracker] = self::makeRequest($queryParams[$tracker]);

            if (isset($results[$tracker]['code']) && $results[$tracker]['code'] !== 200) {
                $this->logger->error("[Batch Logger] ❌ Erreur API pour {$tracker}", [
                    'code' => $results[$tracker]['code'],
                    'erreur' => $results[$tracker]['erreur'] ?? 'Erreur inconnue'
                ]);

                return [
                    'code' => $results[$tracker]['code'],
                    'erreur' => $results[$tracker]['erreur'],
                    'tracker' => $tracker
                ];
            }
        }

        $map = ['maven_key' => $maven_key];
        $delete = $loggerRepos->deleteLoggerMavenKey($map);
        if ($delete['code'] !== 200) {
            $this->logger->error("[Batch Logger] ❌ Échec de la requête deleteLoggerMavenKey", [
                'maven_key' => $maven_key,
                'erreur' => $delete['erreur']
            ]);

            return [
                'code' => $delete['code'],
                'erreur' => $delete['erreur']
            ];
        }

        $date = new \DateTimeImmutable('now', new \DateTimeZone("Europe/Paris"));
        $loggerData = [
            'maven_key' => $maven_key,
            'logger_info' => $results['track-info-method']['total'] ?? 0,
            'logger_warn' => $results['track-warn-method']['total'] ?? 0,
            'logger_error' => $results['track-error-method']['total'] ?? 0,
            'logger_debug' => $results['track-debug-method']['total'] ?? 0,
            'mode_collecte' => $mode_collecte,
            'utilisateur_collecte' => $utilisateur_collecte,
            'date_enregistrement' => $date
        ];

        $insert = $loggerRepos->insertLogger($loggerData);

        if ($insert['code'] !== 200) {
            $this->logger->error("[Batch Logger] ❌ Échec de la requête insertLogger", [
                'maven_key' => $maven_key,
                'erreur' => $insert['erreur']
            ]);

            return [
                'code' => $insert['code'],
                'erreur' => $insert['erreur']
            ];
        }

        // Peuplement de logger_details pour le drill-down par fichier + framework (1 ligne
        // par occurrence, DELETE + batch INSERT). Non bloquant : un échec est loggé sans
        // faire planter la collecte (la table `logger` aggregate est déjà à jour).
        $detailsRepos = $this->em->getRepository(LoggerDetail::class);
        $delete = $detailsRepos->deleteLoggerDetailMavenKey(['maven_key' => $maven_key]);
        if ($delete['code'] !== 200) {
            $this->logger->warning("[Batch Logger] ⚠️ Échec deleteLoggerDetailMavenKey, drill-down potentiellement obsolete", [
                'maven_key' => $maven_key,
                'erreur' => $delete['erreur'],
            ]);
        } else {
            // Version courante depuis information_projet, stockée dans chaque row
            // logger_details (drill-down "loggers de la version X"). Null si absente
            // (colonne nullable), c'est valide.
            $projectVersion = null;
            $informationProjetRepos = $this->em->getRepository(InformationProjet::class);
            $versionResult = $informationProjetRepos->selectInformationProjetVersion(['maven_key' => $maven_key]);
            // fetchAssociative() retourne un tableau plat, pas [0].
            if (($versionResult['code'] ?? 500) === 200 && !empty($versionResult['info']['version'])) {
                $projectVersion = (string) $versionResult['info']['version'];
            }

            $detailRows = [];
            foreach ($method as $tracker) {
                $issues = $results[$tracker]['issues'] ?? [];
                foreach ($issues as $issue) {
                    if (!is_array($issue)) {
                        continue;
                    }
                    $row = self::parseIssueToDetail($issue, $maven_key, $projectVersion, $mode_collecte, $utilisateur_collecte, $date);
                    if ($row !== null) {
                        $detailRows[] = $row;
                    }
                }
            }

            $insertDetails = $detailsRepos->insertLoggerDetailBatch($detailRows);
            if ($insertDetails['code'] !== 200) {
                $this->logger->warning("[Batch Logger] ⚠️ Echec insertLoggerDetailBatch, drill-down indisponible", [
                    'maven_key' => $maven_key,
                    'nb_rows'   => count($detailRows),
                    'erreur'    => $insertDetails['erreur'],
                ]);
            } else {
                $this->logger->info("[Batch Logger] ℹ️ logger_details peuples", [
                    'maven_key' => $maven_key,
                    'nb_rows'   => $insertDetails['nombre'],
                ]);
            }
        }

        $this->logger->info("[Batch Logger] ℹ️ Collecte réussie", [
            'maven_key' => $maven_key,
            'info' => $loggerData['logger_info'],
            'warn' => $loggerData['logger_warn'],
            'error' => $loggerData['logger_error'],
            'debug' => $loggerData['logger_debug']
        ]);

        // Breakdown level × framework exposé au front : { info: { SLF4J: N, "—": K }, ... }.
        // Les frameworks null (plugin v1.x non parsable) sont consolidés sous la clé "—"
        // (pas de clé string-null en JSON). Vide si aucun logger_details inséré.
        $breakdown = ['info' => [], 'warn' => [], 'error' => [], 'debug' => []];
        $breakdownResult = $detailsRepos->countByMavenKeyGroupedByLevelAndFramework($maven_key);
        if ($breakdownResult['code'] === 200) {
            foreach ($breakdownResult['liste'] as $row) {
                $level     = (string) $row['level'];
                $framework = $row['framework'] !== null ? (string) $row['framework'] : '—';
                $nb        = (int) $row['nb'];
                if (!isset($breakdown[$level])) {
                    $breakdown[$level] = [];
                }
                $breakdown[$level][$framework] = $nb;
            }
        }

        $historique = [
            'maven_key' => $maven_key,
            'logger_info' => $loggerData['logger_info'],
            'logger_warn' => $loggerData['logger_warn'],
            'logger_error' => $loggerData['logger_error'],
            'logger_debug' => $loggerData['logger_debug'],
            'breakdown' => $breakdown,
        ];

        return [
            'code' => 200,
            'message' => 'La collecte des Logger Java pour le projet est terminée.',
            'historique' => $historique
        ];
    }
}
