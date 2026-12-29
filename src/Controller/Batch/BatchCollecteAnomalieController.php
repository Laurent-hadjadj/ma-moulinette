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
use App\Entity\Anomalie;
use App\Service\{ExtractName, DateTools, ClientService, UrlBuilderService, GetSonarVersionService};

/**
 * Collecte les anomalies SonarQube (bugs/vulnérabilités/code smells, sévérités,
 * dette, répartition par module frontend/backend/autre) d'un projet.
 */
class BatchCollecteAnomalieController extends AbstractController
{
    private static string $sonarUrl = "sonar.url";
    private static string $europeParis = "Europe/Paris";
    private static string $beginRegEx = '/\b(?:';
    private static string $endRegEx = ')\b/i';

    /**
     * Injection des dépendances.
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    public function __construct(
        private EntityManagerInterface $em,
        private ClientService $client,
        private ExtractName $serviceExtractName,
        private DateTools $serviceDateTools,
        private UrlBuilderService $urlBuilder,
        private GetSonarVersionService $sonarVersion,
        private LoggerInterface $logger
    ) {}

    /**
     * Calcule la répartition des anomalies par module, à partir du chemin de
     * chaque répertoire (facet 'directories') comparé aux listes de mots-clés
     * frontend/backend/autre.
     *
     * @param string $maven_key
     * @param array{property: string, values: array<int, array{val: string, count: int}>} $facet
     * @param int|null $anomalieTotal total général, pour réassigner les orphans (issues sans directory) à 'inconnu'
     *
     * @return array<int|string, mixed>
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 or later (AGPL-3.0-or-later).
     */
    private function batchAnalyseAnomalie(array $facet, string $maven_key, ?int $anomalieTotal = null): array
    {
        $this->logger->info('[Batch Anomalie] ℹ️ Début de l’analyse des répertoires', [
            'nombre_directory' => count($facet['values'])
        ]);

        $scoreFrontend = $scoreBackend = $scoreAutre = $scoreInconnu = 0;

        $listeFrontend = $this->getParameter('module.frontend');
        $listeBackend = $this->getParameter('module.backend');
        $listeAutre = $this->getParameter('module.autre');

        $frontendKeywords = array_map('strtolower', array_map('trim', explode(',', $listeFrontend)));
        $backendKeywords = array_map('strtolower', array_map('trim', explode(',', $listeBackend)));
        $autreKeywords = array_map('strtolower', array_map('trim', explode(',', $listeAutre)));

        // On prépare les regex pour une vérification rapide
        // Utilisation de preg_quote pour échapper d'éventuels caractères spéciaux dans les mots-clés
        $regexFrontend = self::$beginRegEx . implode('|', array_map('preg_quote', $frontendKeywords)) . self::$endRegEx;
        $regexBackend  = self::$beginRegEx . implode('|', array_map('preg_quote', $backendKeywords)) . self::$endRegEx;
        $regexAutre  = self::$beginRegEx . implode('|', array_map('preg_quote', $autreKeywords)) . self::$endRegEx;

        try {
            foreach ($facet['values'] as $directory) {
                $path = str_replace($maven_key . ':', '', $directory['val']);
                $count = $directory['count'];

                if (preg_match($regexFrontend, $path)) {
                    $scoreFrontend += $count;
                } elseif (preg_match($regexBackend, $path)) {
                    $scoreBackend += $count;
                } elseif (preg_match($regexAutre, $path)) {
                    $scoreAutre += $count;
                } else {
                    $scoreInconnu += $count;
                }
            }
        } catch (\Exception $e) {
            $this->logger->critical("[Batch Anomalie] 🔴 Exception lors de l'analyse du chemin", [
                'exception' => $e->getMessage()
            ]);

            return [
                'code' => 500,
                'type' => 'critical',
                'message' => "Une erreur inétendue lors de l'analyse du chemin (<strong>batchAnalyseAnomalie</strong>) est survenue (Erreur 500).",
            ];
        }

        // Orphans : issues sans directory → réassignées à 'inconnu' pour préserver l'invariant total = somme(modules).
        if ($anomalieTotal !== null) {
            $orphans = $anomalieTotal - ($scoreFrontend + $scoreBackend + $scoreAutre + $scoreInconnu);
            if ($orphans > 0) {
                $scoreInconnu += $orphans;
            }
        }

        $this->logger->info('[Batch Anomalie] ℹ️ Analyse du chemin.', [
            'frontend' => $scoreFrontend,
            'backend' => $scoreBackend,
            'autre' => $scoreAutre,
            'inconnu' => $scoreInconnu
        ]);

        return [
            'code' => 200,
            'frontend' => $scoreFrontend,
            'backend' => $scoreBackend,
            'autre' => $scoreAutre,
            'inconnu' => $scoreInconnu
        ];
    }

    /**
     * Fonction générique pour executer une requête et retourner le résultat dans un tableau
     *
     * @param array<int|string, mixed> $queryParams
     *
     * @return array<int|string, mixed>
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 or later (AGPL-3.0-or-later).
     */
    private function makeRequest(array $queryParams): array
    {
        $url = $this->urlBuilder->build(
            $this->getParameter(self::$sonarUrl),
            '/api/issues/search',
            $queryParams
        );

        $this->logger->debug("[Batch Anomalie] 🛠️ Appel API SonarQube", ['url' => $url]);
        $result = $this->client->httpSonarQube($url);

        if (isset($result['code']) && in_array($result['code'], [400, 401, 403, 404, 407, 414, 418, 422, 429, 500, 502, 503, 504, 505])) {
            $this->logger->error("[Batch Anomalie] ❌ Erreur API SonarQube", [
                'url' => $url,
                'code' => $result['code'],
                'erreur' => $result['erreur'] ?? 'Erreur Sonar inconnue.'
            ]);

            return [
                'code' => $result['code'],
                'erreur' => $result['erreur'] ?? 'Erreur Sonar inconnue.'
            ];
        }

        return $result['json'] ?? [];
    }

    /**
     * Collecte les anomalies du projet et les insère dans Anomalie.
     *
     * @param string $mode_collecte
     * @param string $utilisateur_collecte
     *
     * @return array<int|string, mixed>
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 or later (AGPL-3.0-or-later).
     */
    public function BatchCollecteAnomalie(string $maven_key, string $mode_collecte, string $utilisateur_collecte): array
    {
        $maven_key = htmlspecialchars($maven_key, ENT_QUOTES, 'UTF-8');
        $anomalieRepos = $this->em->getRepository(Anomalie::class);

        $this->logger->info('[Batch Anomalie] ℹ️ Début de la collecte des anomalies.', [
            'maven_key' => $maven_key,
            'mode_collecte' => $mode_collecte,
            'utilisateur' => $utilisateur_collecte
        ]);

        $date = new \DateTimeImmutable('now', new \DateTimeZone(self::$europeParis));

        $app = $this->serviceExtractName->extractNameFromMavenKey($maven_key);

        // componentKeys renommée components depuis SonarQube 10.2, statuses renommée
        // issueStatuses depuis la 10.4 (cf. GetSonarVersionService::issueStatusParam()).
        // Le facet 'scopes' (MAIN/TEST) ajouté sur les 3 appels par catégorie réutilise
        // ces mêmes appels (aucun appel HTTP supplémentaire).
        $componentKeyParam = $this->sonarVersion->componentKeyParam();
        $issueStatus = $this->sonarVersion->issueStatusParam();
        $queryParamsList = [
            'general' => [
                $componentKeyParam => $maven_key,
                'facets' => 'directories,types,severities',
                'p' => 1,
                'ps' => 1,
                $issueStatus['param'] => $issueStatus['value']
            ],
            'BUG' => [
                $componentKeyParam => $maven_key,
                'types' => 'BUG',
                'p' => 1,
                'ps' => 1,
                $issueStatus['param'] => $issueStatus['value'],
                'facets' => 'scopes'
            ],
            'VULNERABILITY' => [
                $componentKeyParam => $maven_key,
                'types' => 'VULNERABILITY',
                'p' => 1,
                'ps' => 1,
                $issueStatus['param'] => $issueStatus['value'],
                'facets' => 'scopes'
            ],
            'CODE_SMELL' => [
                $componentKeyParam => $maven_key,
                'types' => 'CODE_SMELL',
                'p' => 1,
                'ps' => 1,
                $issueStatus['param'] => $issueStatus['value'],
                'facets' => 'scopes'
            ]
        ];

        $results = [];
        $results['general'] = self::makeRequest($queryParamsList['general']);
        if (isset($results['general']['code'])) {
            $this->logger->error("[Batch Anomalie] ❌ Erreur API [general]", ['erreur' => $results['general']]);
            return [
                'code' => $results['general']['code'],
                'erreur' => $results['general']['erreur'],
                'type' => 'general'
            ];
        }

        // Répartition scopes (MAIN/TEST) par catégorie, lue depuis le facet 'scopes'.
        $scopeMainByType = ['BUG' => 0, 'VULNERABILITY' => 0, 'CODE_SMELL' => 0];
        $scopeTestByType = ['BUG' => 0, 'VULNERABILITY' => 0, 'CODE_SMELL' => 0];
        foreach (['BUG', 'VULNERABILITY', 'CODE_SMELL'] as $type) {
            $results[$type] = $this->makeRequest($queryParamsList[$type]);
            if (isset($results[$type]['code'])) {
                $this->logger->error("[Batch Anomalie] ❌  Erreur API [$type]", ['erreur' => $results[$type]]);
                return [
                    'code' => $results[$type]['code'],
                    'erreur' => $results[$type]['erreur'],
                    'type' => $type
                ];
            }

            foreach ($results[$type]['facets'] ?? [] as $facet) {
                if (($facet['property'] ?? '') !== 'scopes') {
                    continue;
                }
                foreach ($facet['values'] as $scope) {
                    if ($scope['val'] === 'MAIN') {
                        $scopeMainByType[$type] = $scope['count'];
                    } elseif ($scope['val'] === 'TEST') {
                        $scopeTestByType[$type] = $scope['count'];
                    } else {
                        $this->logger->warning('[Batch Anomalie] ⚠️ Scope SonarQube inattendu.', [
                            'scope' => $scope['val'],
                            'type' => $type,
                        ]);
                    }
                }
            }
        }
        $scopeMainTotal = array_sum($scopeMainByType);
        $scopeTestTotal = array_sum($scopeTestByType);

        if ($results['general']['paging']['total'] != 0) {

            $map = ['maven_key' => $maven_key];

            $this->logger->info('[batch Anomalie] 🧹 Suppression des anomalies précédentes');
            $delete = $anomalieRepos->deleteAnomalieMavenKey($map);

            if ($delete['code'] != 200) {
                $this->logger->error('[Batch Anomalie] ❌ Échec suppression anomalies précédentes', [
                    'maven_key' => $maven_key,
                    'erreur' => $delete['erreur']
                ]);

                return [
                    'code' => $delete['code'],
                    'erreur' => $delete['erreur']
                ];
            }

            $anomalieTotal = $results['general']['total'];
            $dette = $this->serviceDateTools->minutesTo($results['general']['effortTotal']);
            $detteMinute = $results['general']['effortTotal'];
            $detteReliability = $this->serviceDateTools->minutesTo($results['BUG']['effortTotal']);
            $detteReliabilityMinute = $results['BUG']['effortTotal'];
            $detteVulnerability = $this->serviceDateTools->minutesTo($results['VULNERABILITY']['effortTotal']);
            $detteVulnerabilityMinute = $results['VULNERABILITY']['effortTotal'];
            $detteCodeSmell = $this->serviceDateTools->minutesTo($results['CODE_SMELL']['effortTotal']);
            $detteCodeSmellMinute = $results['CODE_SMELL']['effortTotal'];

            $severities = ['BLOCKER' => 0, 'CRITICAL' => 0, 'MAJOR' => 0, 'INFO' => 0, 'MINOR' => 0];
            $types = ['BUG' => 0, 'VULNERABILITY' => 0, 'CODE_SMELL' => 0];

            foreach ($results['general']['facets'] as $facet) {
                switch ($facet['property']) {
                    case 'severities':
                        foreach ($facet['values'] as $severity) {
                            $severities[$severity['val']] = $severity['count'];
                        }
                        break;
                    case 'types':
                        foreach ($facet['values'] as $type) {
                            $types[$type['val']] = $type['count'];
                        }
                        break;
                    case 'directories':
                        $analyse = $this->batchAnalyseAnomalie($facet, $maven_key, $anomalieTotal);
                        break;
                    default:
                        $this->logger->critical("[Batch Anomalie] 🔴 On ne devrait pas arriver dans le default du switch.");
                        break;
                }
            }
        }

        $map = [
            'maven_key' => $maven_key,
            'project_name' => $app,
            'anomalie_total' => $anomalieTotal ?? 0,
            'dette' => $dette ?? 0,
            'dette_minute' => $detteMinute ?? 0,
            'dette_reliability' => $detteReliability ?? 0,
            'dette_reliability_minute' => $detteReliabilityMinute ?? 0,
            'dette_vulnerability' => $detteVulnerability ?? 0,
            'dette_vulnerability_minute' => $detteVulnerabilityMinute ?? 0,
            'dette_code_smell' => $detteCodeSmell ?? 0,
            'dette_code_smell_minute' => $detteCodeSmellMinute ?? 0,
            'frontend' => $analyse['frontend'] ?? 0,
            'backend' => $analyse['backend'] ?? 0,
            'autre' => $analyse['autre'] ?? 0,
            'inconnu' => $analyse['inconnu'] ?? 0,
            'blocker' => $severities['BLOCKER'] ?? 0,
            'critical' => $severities['CRITICAL'] ?? 0,
            'major' => $severities['MAJOR'] ?? 0,
            'info' => $severities['INFO'] ?? 0,
            'minor' => $severities['MINOR'] ?? 0,
            'bug' => $types['BUG'] ?? 0,
            'vulnerability' => $types['VULNERABILITY'] ?? 0,
            'code_smell' => $types['CODE_SMELL'] ?? 0,
            'scope_main' => $scopeMainTotal,
            'scope_test' => $scopeTestTotal,
            'bug_scope_main' => $scopeMainByType['BUG'],
            'bug_scope_test' => $scopeTestByType['BUG'],
            'vulnerability_scope_main' => $scopeMainByType['VULNERABILITY'],
            'vulnerability_scope_test' => $scopeTestByType['VULNERABILITY'],
            'code_smell_scope_main' => $scopeMainByType['CODE_SMELL'],
            'code_smell_scope_test' => $scopeTestByType['CODE_SMELL'],
            'mode_collecte' => $mode_collecte,
            'utilisateur_collecte' => $utilisateur_collecte,
            'date_enregistrement' => $date
        ];

        $insert = $anomalieRepos->insertAnomalie($map);
        if ($insert['code'] !== 200) {
            $this->logger->error('[Batch Anomalie] ❌ Échec d’insertion en base', ['erreur' => $insert['erreur']]);
            return [
                'code' => $insert['code'],
                'erreur' => $insert['erreur']
            ];
        }

        $historique = [
            'violations' => $anomalieTotal ?? 0,
            'dette' => $detteMinute ?? 0,
            'nombre_bug' => $types['BUG'] ?? 0,
            'nombre_vulnerability' => $types['VULNERABILITY'] ?? 0,
            'nombre_code_smell' => $types['CODE_SMELL'] ?? 0,
            // Préfixe 'repartition_' obligatoire : seule forme présente dans la
            // whitelist de colonnes de HistoriqueRepository (sinon NULL en silence).
            'repartition_frontend' => $analyse['frontend'] ?? 0,
            'repartition_backend' => $analyse['backend'] ?? 0,
            'repartition_autre' => $analyse['autre'] ?? 0,
            'repartition_inconnu' => $analyse['inconnu'] ?? 0,
            'nombre_anomalie_bloquant' => $severities['BLOCKER'] ?? 0,
            'nombre_anomalie_critique' => $severities['CRITICAL'] ?? 0,
            'nombre_anomalie_info' => $severities['INFO'] ?? 0,
            'nombre_anomalie_majeur' => $severities['MAJOR'] ?? 0,
            'nombre_anomalie_mineur' => $severities['MINOR'] ?? 0,
            'scope_main' => $scopeMainTotal,
            'scope_test' => $scopeTestTotal,
            'bug_scope_main' => $scopeMainByType['BUG'],
            'bug_scope_test' => $scopeTestByType['BUG'],
            'vulnerability_scope_main' => $scopeMainByType['VULNERABILITY'],
            'vulnerability_scope_test' => $scopeTestByType['VULNERABILITY'],
            'code_smell_scope_main' => $scopeMainByType['CODE_SMELL'],
            'code_smell_scope_test' => $scopeTestByType['CODE_SMELL']
        ];

        $this->logger->info('[Batch Anomalie] ℹ️ Collecte des anomalies réussie', [
            'maven_key' => $maven_key,
            'violations' => $anomalieTotal ?? 0,
            'frontend' => $analyse['frontend'] ?? 0,
            'backend' => $analyse['backend'] ?? 0,
            'autre' => $analyse['autre'] ?? 0,
            'inconnu' => $analyse['inconnu'] ?? 0,
            'utilisateur' => $utilisateur_collecte
        ]);

        $total = $anomalieTotal ?? 0;
        $info = "Nombre d'anomalie : $total";
        return [
            'code' => 200,
            'info' => $info,
            'message' => "La collecte des anomalies pour ce projet est terminé.",
            'data' => $map,
            'historique' => $historique
        ];
    }
}
