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
use App\Entity\Mesures;
use App\Service\{ClientService, UrlBuilderService};
use App\Service\CommandRebuildHistorique\BuildMapHistoryService;

/**
 * Collecte des mesures SonarQube (métriques standard + optionnelles) pour un
 * projet, persistées dans Mesures.
 */
class BatchCollecteMesureController extends AbstractController
{
    private static string $sonarUrl = "sonar.url";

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
        private LoggerInterface $logger,
        private BuildMapHistoryService $apiBuildRequest
    ) {}

    /**
     * Collecte les métriques SonarQube (standard + optionnelles) et les insère
     * dans Mesures.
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
    public function BatchCollecteMesure(string $maven_key, string $mode_collecte, string $utilisateur_collecte): array
    {
        $mesuresRepos = $this->em->getRepository(Mesures::class);
        $maven_key = htmlspecialchars($maven_key, ENT_QUOTES, 'UTF-8');

        $this->logger->info('[Batch Mesure] ℹ️ Début de collecte', [
            'maven_key' => $maven_key,
            'mode_collecte' => $mode_collecte,
            'utilisateur' => $utilisateur_collecte
        ]);

        // [1] Récupération du projet de base pour vérifier son existence
        $url = $this->urlBuilder->build(
            $this->getParameter(self::$sonarUrl),
            '/api/components/app',
            ['component' => $maven_key]
        );

        $this->logger->debug('[Batch Mesure] 🛠️ Appel API SonarQube', ['url' => $url]);
        $analysis = $this->client->httpSonarQube($url);

        if (isset($analysis['code']) && in_array($analysis['code'], [400, 401, 403, 404, 407, 414, 418, 422, 429, 500, 502, 503, 504, 505])) {
            $this->logger->error('[Batch Mesure] ❌ Erreur SonarQube', [
                'url' => $url,
                'code' => $analysis['code'],
                'erreur' => $analysis['erreur'] ?? 'Erreur Sonar inconnue.'
            ]);

            return [
                'code' => $analysis['code'],
                'erreur' => $analysis['erreur'] ?? 'Erreur Sonar inconnue.'
            ];
        }

        // [2] Suppression des anciennes mesures
        $delete = $mesuresRepos->deleteMesuresMavenKey(['maven_key' => $maven_key]);
        if ($delete['code'] !== 200) {
            $this->logger->error('[Batch Mesure] ❌ Échec de suppression des mesures', [
                'code' => $delete['code'],
                'erreur' => $delete['erreur']
            ]);

            return [
                'code' => $delete['code'],
                'erreur' => $delete['erreur']
            ];
        }

        $this->logger->info('[Batch Mesure] ℹ️ Suppression des anciennes mesures OK', [
            'maven_key' => $maven_key
        ]);

        // [3] Collecte des mesures secondaires : lignes de code, fichiers, classes, fonctions, distribution par langage...
        // getenv() ne voit pas les .env.local en contexte web/FPM, d'où le paramètre Symfony `sonar.version`.
        $versionSonar = (int) $this->getParameter('sonar.version');
        $metrics = $this->apiBuildRequest->metricsKey($versionSonar);
        $url = $this->urlBuilder->build(
            $this->getParameter(self::$sonarUrl),
            '/api/measures/component',
            [
                'component' => $maven_key,
                'metricKeys' => $metrics
            ]
        );

        $this->logger->debug('[Batch Mesure] 🛠️ Appel à SonarQube /measures/component', ['url' => $url]);
        $results = $this->client->httpSonarQube($url);
        $measures = $results['json']['component']['measures'] ?? [];

        $result = [];
        foreach ($measures as $measure) {
            $result[$measure['metric']] = $measure['value'] ?? 0;
        }

        /**
         * Métriques "optionnelles" (maintainability/reliability/
         * security_issue_severity, pas encore documentées par SonarSource sur
         * toutes les versions) : appel séparé et non bloquant. Une seule clé de
         * métrique inconnue fait échouer tout l'appel /api/measures/component
         * (HTTP 404, vérifié en live) — un 404 ici laisse juste ces 3 colonnes à
         * null, sans impacter la collecte des autres mesures. */
        $urlOptionnel = $this->urlBuilder->build(
            $this->getParameter(self::$sonarUrl),
            '/api/measures/component',
            [
                'component' => $maven_key,
                'metricKeys' => $this->apiBuildRequest->optionalMetricsKey()
            ]
        );
        $this->logger->debug('[Batch Mesure] 🛠️ Appel à SonarQube /measures/component (métriques optionnelles)', ['url' => $urlOptionnel]);
        $resultsOptionnel = $this->client->httpSonarQube($urlOptionnel);

        if (isset($resultsOptionnel['code']) && in_array($resultsOptionnel['code'], [400, 401, 403, 404, 407, 414, 418, 422, 429, 500, 502, 503, 504, 505])) {
            $this->logger->info('[Batch Mesure] ℹ️ Métriques optionnelles non disponibles sur ce serveur SonarQube.', [
                'maven_key' => $maven_key,
                'code' => $resultsOptionnel['code'],
            ]);
        } else {
            foreach ($resultsOptionnel['json']['component']['measures'] ?? [] as $measure) {
                $result[$measure['metric']] = $measure['value'] ?? 0;
            }
        }

        $rebuild_metrics = $this->apiBuildRequest->metricsRebuild(
            $result,
            [
                'analysisKey' => null,
                'version' => null,
                'date' => null
            ],
            $maven_key,
            'measures'
        );

        $this->logger->debug('[Batch Mesure] 🛠️ Résumé des métriques extraites', $rebuild_metrics);

        $date = new \DateTimeImmutable('now', new \DateTimeZone("Europe/Paris"));

        $mesureData = array_merge($rebuild_metrics, [
            'maven_key' => $maven_key,
            'project_name' => strtolower($analysis['json']['projectName'] ?? 'inconnu'),
            'mode_collecte' => $mode_collecte,
            'utilisateur_collecte' => $utilisateur_collecte,
            'date_enregistrement' => $date
        ]);

        $insert = $mesuresRepos->insertMesures($mesureData);
        if ($insert['code'] !== 200) {
            $this->logger->error('[Batch Mesure] ❌ Échec de la requête insertMesures', [
                'maven_key' => $maven_key,
                'erreur' => $insert['erreur']
            ]);

            return [
                'code' => $insert['code'],
                'erreur' => $insert['erreur']
            ];
        }

        $this->logger->info('[Batch Mesure] ℹ️ Insertion mesures OK', [
            'maven_key' => $maven_key,
            'nombre_mesures' => count($rebuild_metrics)
        ]);

        return [
            'code' => 200,
            'message' => "La mise à jour des mesures pour le projet est terminées.",
            'data' => $mesureData,
            'historique' => $mesureData
        ];
    }
}
