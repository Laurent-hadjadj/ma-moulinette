<?php

/*
 *  Ma-Moulinette
 *  --------------
 *  Copyright © 2015-2026
 *  Laurent HADJADJ <laurent_h@me.com>.
 *  Licensed under the GNU AGPL 3.0 or later (AGPL-3.0-or-later).
 *  ---
 *  Vous pouvez obtenir une copie de la licence à l'adresse suivante :
 *  https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Command\Maintenance;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Console\Helper\ProgressBar;
use App\Service\CommandRebuildHistorique\{
    SonarAnalysisFetcherService,
    SonarMetricsFetcherService,
    BuildMapHistoryService
};
use App\Repository\HistoriqueRepository;
use App\Service\GetSonarVersionService;
use App\Exception\SonarApiException;

/**
 *  Reconstruit l'historique à partir des données agrégée SonarQube
 *
 */
#[AsCommand(
    name: 'app:historique:rebuild',
    description: 'Reconstruit l’historique Sonar'
)]
class RebuildHistoriqueCommand extends Command
{

    public function __construct(
        private SonarAnalysisFetcherService $analysisFetcher,
        private SonarMetricsFetcherService $metricsFetcher,
        private BuildMapHistoryService $buildMapHistory,
        private HistoriqueRepository $historiqueRepos,
        private GetSonarVersionService $getSonarVersionService,
    ) {
        parent::__construct();

        $this->analysisFetcher = $analysisFetcher;
        $this->metricsFetcher = $metricsFetcher;
        $this->buildMapHistory = $buildMapHistory;
        $this->historiqueRepos = $historiqueRepos;
    }

    /**
     * @return void
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 or later (AGPL-3.0-or-later).
     */
    protected function configure(): void
    {
        $this
            ->setName('app:historique:rebuild')
            ->setDescription('Reconstruit l’historique Sonar')
            ->addOption('project', null, InputOption::VALUE_REQUIRED, 'Clé du projet Sonar')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Simulation sans écriture en base');
    }

    /**
     * ex. app:historique:rebuild --project=sonarlint-visualstudio --dry-run
     *
     * @param InputInterface $input
     * @param OutputInterface $output
     *
     * @return int
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 or later (AGPL-3.0-or-later).
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $project_key = $input->getOption('project');
        $dryRun = $input->getOption('dry-run');

        if (!$project_key) {
            $io->error('Option --project obligatoire');
            return Command::FAILURE;
        }

        $io->title('Reconstruction historique Sonar');
        $io->info("Projet : $project_key");

        if ($dryRun) {
            $io->comment('Mode DRY-RUN activé');
        }

        $analyses = $this->analysisFetcher->fetchLatestAnalysesPerVersion($project_key);
        $analyses = $this->analysisFetcher->computeVersionCounters($analyses);
        $total = count($analyses);

        if ($total === 0) {
            $io->warning('Aucune donnée historique');
            return Command::SUCCESS;
        }

        // La carte de reconstruction (BuildMapHistoryService::metricsRebuild) ne contient pas
        // `sonarqube_server_version`, colonne NOT NULL de `historique` : on la lit une fois,
        // comme la collecte (CollecteController) et la page Suivi.
        $versionServeur = $this->getSonarVersionService->getSonarQubeVersion();
        $sonarqubeServerVersion = (empty($versionServeur) || is_array($versionServeur)) ? 'inconnu' : $versionServeur;

        $progressBar = new ProgressBar($output, $total);
        $progressBar->start();

        $inserted = 0;
        $errors = 0;
        $existantes = 0;

        foreach ($analyses as $analysis) {

            try {
                $metrics = $this->metricsFetcher->fetchMetrics(
                    $project_key,
                    $analysis['analysisKey']
                );
            } catch (SonarApiException $e) {
                $io->warning($e->getMessage());
                $io->newLine();
                $progressBar->advance();
                continue;
            } catch (\Throwable $e) {
                $io->error($e->getMessage());
                $io->newLine();
                $progressBar->advance();
                continue;
            }
            // analytics = full map  ||+ measures = metrics uniquement
            $map = $this->buildMapHistory->metricsRebuild($metrics, $analysis, $project_key, 'analytics');

            if ($dryRun) {

                $progressBar->clear();

                $io->writeln(sprintf(
                    "<info>[%d/%d] Version %s</info>",
                    $progressBar->getProgress(),
                    $progressBar->getMaxSteps(),
                    $map['version'] ?? 'unknown'
                ));

                $io->writeln(sprintf(
                    " <comment>├─ Code</comment> : %s lignes | %s lignes code | %s fichiers | %s classes | %s fonctions",
                    number_format($map['nombre_ligne'] ?? 0, 0, ',', ' '),
                    number_format($map['nombre_ligne_code'] ?? 0, 0, ',', ' '),
                    $map['nombre_files'] ?? 0,
                    $map['nombre_classes'] ?? 0,
                    $map['nombre_functions'] ?? 0
                ));

                $io->writeln(sprintf(
                    " <comment>├─ Qualité</comment> : Coverage %s%% | Duplication %s%% | Dette ratio %s",
                    $map['coverage'] ?? 0,
                    $map['duplicated_lines_density'] ?? 0,
                    $map['sqale_debt_ratio'] ?? 0
                ));

                $io->writeln(sprintf(
                    " <comment>└─ Tests</comment> : %s | Violations %s | Bugs %s | Vuln %s | Smells %s",
                    $map['tests'] ?? 0,
                    $map['violations'] ?? 0,
                    $map['nombre_bug'] ?? 0,
                    $map['nombre_vulnerability'] ?? 0,
                    $map['nombre_code_smell'] ?? 0
                ));

                $io->newLine();
                $progressBar->display();
            } else {
                // insertHistoriqueAjoutProjet() insère UNE ligne (pas un tableau) et renvoie
                // ['code'=>200|500, 'erreur'=>...], pas un compteur.
                $map['sonarqube_server_version'] ??= $sonarqubeServerVersion;

                // Même analyse déjà en base (ex. enregistrée par la collecte) : on ne la réinsère pas.
                if ($this->historiqueRepos->analyseExiste($project_key, (string) ($map['analyse_key'] ?? ''))) {
                    $existantes++;
                    $progressBar->advance();
                    continue;
                }

                $result = $this->historiqueRepos->insertHistoriqueAjoutProjet($map, []);
                if (($result['code'] ?? null) === 200) {
                    $inserted++;
                } elseif (($result['code'] ?? null) === 23505) {
                    // Version déjà en base avec la même date (ex. la collecte vient de l'enregistrer) :
                    // reconstruire est idempotent, ce n'est pas un échec.
                    $existantes++;
                } else {
                    $errors++;
                    $io->warning(sprintf(
                        "Échec insertion version %s : %s",
                        $map['version'] ?? 'unknown',
                        $result['erreur'] ?? 'erreur inconnue'
                    ));
                }
            }

            $progressBar->advance();
        }

        $progressBar->finish();
        $io->newLine(2);

        if (!$dryRun) {
            $io->success(sprintf(
                '%d ligne(s) insérée(s)%s%s',
                $inserted,
                $existantes > 0 ? sprintf(', %d déjà présente(s)', $existantes) : '',
                $errors > 0 ? sprintf(', %d échec(s)', $errors) : ''
            ));
        } else {
            $io->success('Simulation terminée');
        }

        return $errors > 0 ? Command::FAILURE : Command::SUCCESS;
    }
}
