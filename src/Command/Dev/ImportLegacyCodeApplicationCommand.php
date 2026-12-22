<?php

/*
 *  Ma-Moulinette
 *  --------------
 *  Copyright (c) 2015-2026.
 *  Laurent HADJADJ <laurent_h@me.com>.
 *  Licensed under the GNU AGPL 3.0 or later (AGPL-3.0-or-later).
 *  ---
 *  Vous pouvez obtenir une copie de la licence à l'adresse suivante :
 *  https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Command\Dev;

use App\Repository\CodeApplicationRepository;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\{InputInterface, InputOption};
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * [Description ImportLegacyCodeApplicationCommand]
 *
 * Commande de migration ponctuelle (à lancer une seule fois, lors du déploiement
 * de la page /admin/codes-applicatifs) : reprend en base les codes applicatifs
 * déjà présents dans le fichier JSON de tags métier (var/liste_code_appli.json,
 * déposé/édité à la main jusqu'ici) - sans cet import, le 1er enregistrement
 * fait depuis la page régénérerait ce fichier sans eux,
 * les perdant silencieusement.
 *
 * Lit le même fichier : sonar_tags.business_tag_file_candidates et le même
 * format que UpdateSonarqubeTagsCommand::loadBusinessTagMap() ({"project_key",
 * "code_apli" ou "code_appli"}).
 *
 * @author     Laurent HADJADJ <laurent_h@me.com>
 * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
 */
#[AsCommand(
    name: 'app:code-application:import-legacy',
    description: 'Migration ponctuelle : reprend en base les codes applicatifs du fichier JSON déposé à la main.',
)]
class ImportLegacyCodeApplicationCommand extends Command
{
    /**
     * @param string[] $sonarTagsBusinessTagFileCandidates
     */
    public function __construct(
        private readonly CodeApplicationRepository $repository,
        #[Autowire(param: 'sonar_tags.business_tag_file_candidates')]
        private readonly array $sonarTagsBusinessTagFileCandidates = [],
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Simule l\'import sans écrire en base.')
            ->addOption('modifie-par', null, InputOption::VALUE_REQUIRED, 'Valeur à enregistrer dans modifie_par.', 'import-legacy@ma-moulinette.fr');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $dryRun = (bool) $input->getOption('dry-run');
        $modifiePar = (string) $input->getOption('modifie-par');

        $path = null;
        foreach ($this->sonarTagsBusinessTagFileCandidates as $candidate) {
            if ($candidate !== '' && is_file($candidate)) {
                $path = $candidate;
                break;
            }
        }
        if ($path === null) {
            $io->warning('Aucun fichier de tags métier trouvé (sonar_tags.business_tag_file_candidates) - rien à importer.');
            return Command::SUCCESS;
        }

        $content = file_get_contents($path);
        if ($content === false) {
            $io->error(sprintf('Lecture impossible de %s.', $path));
            return Command::FAILURE;
        }

        try {
            $rows = json_decode($content, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            $io->error(sprintf('JSON invalide dans %s : %s', $path, $e->getMessage()));
            return Command::FAILURE;
        }
        if (!is_array($rows)) {
            $io->error(sprintf('Structure JSON inattendue dans %s (tableau attendu).', $path));
            return Command::FAILURE;
        }

        $io->section(sprintf('Import depuis %s (%s)', $path, $dryRun ? 'dry-run' : 'écriture en base'));

        $nbImportes = 0;
        $nbIgnores = 0;
        foreach ($rows as $row) {
            if (!is_array($row)) {
                $nbIgnores++;
                continue;
            }
            $mavenKey  = trim((string) ($row['project_key'] ?? ''));
            $codeApp   = trim((string) ($row['code_apli'] ?? $row['code_appli'] ?? ''));
            if ($mavenKey === '' || $codeApp === '') {
                $nbIgnores++;
                continue;
            }

            if ($dryRun) {
                $io->writeln(sprintf('  %s -> %s', $mavenKey, $codeApp));
                $nbImportes++;
                continue;
            }

            $result = $this->repository->upsertCodeApp($mavenKey, $codeApp, $modifiePar);
            if ($result['code'] !== 200) {
                $io->warning(sprintf('Échec pour %s (Erreur %s) : %s', $mavenKey, $result['code'], $result['erreur']));
                $nbIgnores++;
                continue;
            }
            $nbImportes++;
        }

        $io->success(sprintf('%d code(s) importé(s), %d ligne(s) ignorée(s) (vide ou invalide).', $nbImportes, $nbIgnores));

        return Command::SUCCESS;
    }
}
