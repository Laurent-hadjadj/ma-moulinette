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

declare(strict_types=1);

namespace App\Command\Maintenance;

use App\Repository\DcScanRepository;
use App\Service\DependencyCheck\SocleVersionParser;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * MODIF 2026-12-02 : corrige les lignes `dc_scan.parent_label` encore au format
 * "groupId:artifactId" (ex. "fr.acme:java-config"), un défaut de parsing côté script CI
 * (cf. mkDocs/docs/ma-moulinette/dependency-check/exploitation.md) qui faisait apparaître le
 * même socle sous 2 libellés différents dans les sélecteurs (mutualisables/dashboard), selon
 * que la CI envoyait le groupId ou non.
 *
 * Les nouveaux scans sont déjà normalisés dès l'injection (ApiDependencyCheckUploadController::upload(),
 * via SocleVersionParser::normalizeParentLabel()) ; cette commande ne sert qu'au rattrapage ponctuel
 * des lignes déjà en base.
 *
 * Idempotente : relancée sans lignes à corriger, elle ne fait rien.
 *
 * Usage :
 *   php bin/console app:dc:normalize-parent-label --dry-run   (aperçu, aucune écriture)
 *   php bin/console app:dc:normalize-parent-label             (correction effective)
 */
#[AsCommand(
    name: 'app:dc:normalize-parent-label',
    description: 'Outil one-shot : retire le groupId de dc_scan.parent_label ("groupId:artifactId" -> "artifactId").',
)]
class DcNormalizeParentLabelCommand extends Command
{
    public function __construct(
        private readonly DcScanRepository $scanRepository,
        private readonly EntityManagerInterface $em,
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
        $this->addOption(
            'dry-run',
            null,
            InputOption::VALUE_NONE,
            'Affiche les lignes qui seraient corrigées sans rien modifier.'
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
        $io     = new SymfonyStyle($input, $output);
        $dryRun = (bool) $input->getOption('dry-run');

        $io->section(sprintf('Normalisation de dc_scan.parent_label%s', $dryRun ? ' [DRY-RUN]' : ''));

        $scans = $this->scanRepository->findAllWithColonInParentLabel();
        if ($scans === []) {
            $io->writeln(' Aucune ligne à corriger (parent_label déjà propre partout).');
            return Command::SUCCESS;
        }

        $io->writeln(sprintf(' %d ligne(s) à corriger :', count($scans)));
        $io->writeln('');

        $nbCorrigees = 0;
        foreach ($scans as $scan) {
            $avant = $scan->getParentLabel();
            $apres = SocleVersionParser::normalizeParentLabel($avant);
            $io->writeln(sprintf('   - maven_key=%s : "%s" -> "%s"', $scan->getMavenKey(), $avant ?? '', $apres ?? ''));
            if (!$dryRun) {
                $scan->setParentLabel($apres);
                $nbCorrigees++;
            }
        }

        if ($dryRun) {
            $io->writeln('');
            $io->note('Dry-run : aucune écriture effectuée. Relance sans --dry-run pour appliquer la correction.');
            return Command::SUCCESS;
        }

        $this->em->flush();

        $io->writeln('');
        $io->success(sprintf('%d ligne(s) corrigée(s).', $nbCorrigees));

        return Command::SUCCESS;
    }
}
