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

namespace App\Command\Prod;

use App\Repository\{UserAgentAnalysisRepository, UserAgentEventRepository};
use App\Service\CronSupervision\CronSupervisionGuard;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\{InputInterface, InputOption};
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * [Description UserAgentPurgeCommand]
 *
 * MODIF 2026-10-18 : purge RGPD des événements et analyses User-Agent
 * (user_agent_event + user_agent_analysis), jusqu'ici conservés sans limite —
 * écart identifié dans mkDocs/docs/ma-moulinette/conformite/rgpd.md
 * (section 13, action 3). Donnée purement statistique (page Statistiques) :
 * rétention par défaut plus courte que le journal des rôles/l'activité.
 *
 * Les deux tables sont purgées l'une après l'autre (pas de contrainte de clé
 * étrangère entre elles, user_agent_analysis est calculée séparément depuis
 * user_agent_event) sur le même seuil de rétention ; une purge partielle en
 * cas d'échec intermédiaire n'est pas bloquante, l'opération est idempotente
 * (relancer la commande termine le travail restant). Durée de rétention par
 * défaut réglable via la variable d'environnement USER_AGENT_RETENTION_DAYS
 * (config/services.yaml), surchargeable ponctuellement par --days.
 *
 * Usage typique :
 *   - cron quotidien en prod
 *   - manuel a la demande en dev
 *
 * Exemples :
 *   php bin/console app:user-agent:purge                  -> purge >retention par défaut
 *   php bin/console app:user-agent:purge --days=90        -> purge >90j
 *   php bin/console app:user-agent:purge --dry-run        -> simulation
 */
#[AsCommand(
    name: 'app:user-agent:purge',
    description: 'Purge user_agent_event/user_agent_analysis plus anciens que N jours.',
)]
class UserAgentPurgeCommand extends Command
{
    public function __construct(
        private readonly UserAgentEventRepository $eventRepository,
        private readonly UserAgentAnalysisRepository $analysisRepository,
        private readonly int $defaultDays,
        /* MODIF 2026-10-15 : log dédié aux commandes de la crontab Docker
         * (cf. config/packages/monolog.yaml, channel "cron"). */
        #[Autowire(service: 'monolog.logger.cron')]
        private readonly LoggerInterface $logger,
        private readonly CronSupervisionGuard $cronGuard,
    ) {
        parent::__construct();
    }

    /**
     * [Description for configure]
     *
     * @return void
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    protected function configure(): void
    {
        $this
            ->addOption(
                'days',
                'd',
                InputOption::VALUE_REQUIRED,
                'Nombre de jours de retention (lignes plus vieilles sont purgées).',
                $this->defaultDays
            )
            ->addOption(
                'dry-run',
                null,
                InputOption::VALUE_NONE,
                'Affiche le nombre de lignes qui seraient purgées sans rien supprimer.'
            );
    }

    /**
     * [Description for execute]
     *
     * @param InputInterface $input
     * @param OutputInterface $output
     *
     * @return int
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        if (!$this->cronGuard->guard((string) $this->getName(), $this->logger)) {
            return Command::SUCCESS;
        }

        $io = new SymfonyStyle($input, $output);

        $days   = max(1, (int) $input->getOption('days'));
        $dryRun = (bool) $input->getOption('dry-run');

        $io->section(sprintf(
            'Purge User-Agent (user_agent_event/user_agent_analysis) : retention %d jour(s)%s',
            $days,
            $dryRun ? ' [DRY-RUN]' : ''
        ));

        try {
            if ($dryRun) {
                $countEvent    = $this->eventRepository->countOlderThan($days);
                $countAnalysis = $this->analysisRepository->countOlderThan($days);
            } else {
                $countEvent    = $this->eventRepository->purge($days);
                $countAnalysis = $this->analysisRepository->purge($days);
            }
        } catch (\Throwable $e) {
            $io->error('❌ Échec de la purge : ' . $e->getMessage());
            $this->logger->critical('[UserAgent-Purge] ❌ Échec.', [
                'error'   => $e->getMessage(),
                'days'    => $days,
                'dry_run' => $dryRun,
            ]);
            return Command::FAILURE;
        }

        $total = $countEvent + $countAnalysis;

        if ($dryRun) {
            $io->note(sprintf('%d ligne(s) seraient purgées (dry-run, rien supprimé).', $total));
        } else {
            $io->success(sprintf('ℹ️ %d ligne(s) supprimée(s).', $total));
            $this->logger->info('[UserAgent-Purge] ℹ️ Purge effectuée.', [
                'rows_deleted_event'    => $countEvent,
                'rows_deleted_analysis' => $countAnalysis,
                'days'                  => $days,
            ]);
        }

        $io->definitionList(
            ['user_agent_event'    => $countEvent],
            ['user_agent_analysis' => $countAnalysis],
        );

        return Command::SUCCESS;
    }
}
