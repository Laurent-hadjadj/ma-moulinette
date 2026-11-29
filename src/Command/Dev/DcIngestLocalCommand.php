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

/* MODIF 2026-05-21 : déplacé dans App\Command\Dev. */

namespace App\Command\Dev;

use App\Entity\DcProcessingQueue;
use App\Exception\UnexpectedExecutionPathException;
use App\Service\DependencyCheck\{PayloadDecodeException, PayloadDecoder};
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\{InputArgument, InputInterface};
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Uid\Ulid;

/**
 * MODIF 2026-05-12 : commande locale d'enqueue
 * de rapports DependencyCheck pour les campagnes qualité (audit, tests).
 *
 * Alternative au POST /api/secure/dependency-check/upload : insère directement
 * une row DcProcessingQueue (status=queued) en lisant des fichiers locaux
 * (.json, .zip ou .tgz/.tar.gz). Le worker `app:dependency-check:process` les
 * traite ensuite normalement.
 *
 * Reproduit fidèlement le pattern de ApiDependencyCheckUploadController,
 * y compris le passage par PayloadDecoder (MODIF 2026-11-24 : avant cette
 * date, cette commande dupliquait sa propre lecture JSON et ne touchait
 * jamais PayloadDecoder — aucun test local ne pouvait donc exercer le
 * décodage zip/tgz, ce qui a laissé passer en production un bug de
 * détection des .tgz, cf. PayloadDecoderTest) :
 *   - ULID base32 unique
 *   - payload gzippé (gzencode niveau 6)
 *   - sha256 du JSON décompresse
 *   - content_type = json/zip/tgz selon le fichier
 *   - status = queued
 *
 * Usage :
 *   bin/console app:dc:ingest-local var/                        # tous les *.json/*.zip/*.tgz du dossier
 *   bin/console app:dc:ingest-local var/tetris.json             # un fichier précis
 *   bin/console app:dc:ingest-local var/dependency-check-report.tgz
 *
 * Après enqueue, lancer le worker pour ingérer :
 *   bin/console app:dependency-check:process --batch=50 --max-batches=1
 */
#[AsCommand(
    name: 'app:dc:ingest-local',
    description: 'Enqueue des rapports DependencyCheck depuis un dossier local (campagnes qualité).',
)]
class DcIngestLocalCommand extends Command
{
    private const EXTENSIONS = ['json', 'zip', 'tgz', 'tar.gz'];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly PayloadDecoder $payloadDecoder,
        #[Autowire('%kernel.environment%')]
        private readonly string $appEnv,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument(
            'path',
            InputArgument::REQUIRED,
            'Chemin vers un fichier (.json/.zip/.tgz) ou un dossier en contenant (non récursif).'
        );
    }

    /**
     * [Description for execute]
     *
     * @param InputInterface $input
     * @param OutputInterface $output
     *
     * @return int
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io   = new SymfonyStyle($input, $output);
        // MODIF 2026-05-21 : garde-fou env=dev (ingest local = campagnes qualité).
        if ($this->appEnv !== 'dev') {
            $io->error(sprintf('❌ Cette commande est réservée à env=dev (env courant : %s).', $this->appEnv));
            return Command::FAILURE;
        }
        $path = (string) $input->getArgument('path');

        if (!is_readable($path)) {
            $io->error("Chemin introuvable ou non lisible : {$path}");
            return Command::FAILURE;
        }

        $files = is_dir($path) ? $this->findReportFiles($path) : [$path];
        if (empty($files)) {
            $io->warning(sprintf('Aucun fichier (%s) trouvé dans %s', implode('/', self::EXTENSIONS), $path));
            return Command::SUCCESS;
        }

        /**
         * MODIF 2026-05-12 : lecture optionnelle d'un sidecar `dc-metadata.json`
         * situé dans le même dossier que les rapports. Format :
         *   { "ma-moulinette-1.0.0-RELEASE.json": {
         *       "parent_label": "springboot-socle-config",
         *       "parent_version": "1.2.0-RC1",
         *       "archetype_version": "1.2.0-RELEASE"
         *     },
         *     ...
         *   }
         * Permet de simuler les headers HTTP X-Parent-* / X-Archetype-Version
         * envoyés par la CI en prod, pour les campagnes qualité. */
        $metadataDir  = is_dir($path) ? $path : dirname($path);
        $metadataPath = rtrim($metadataDir, '/\\') . DIRECTORY_SEPARATOR . 'dc-metadata.json';
        $metadataMap  = [];
        if (is_file($metadataPath) && is_readable($metadataPath)) {
            $metaRaw = file_get_contents($metadataPath);
            if ($metaRaw !== false && $metaRaw !== '') {
                try {
                    $parsedMeta = json_decode($metaRaw, true, 512, JSON_THROW_ON_ERROR);
                    if (is_array($parsedMeta)) {
                        $metadataMap = $parsedMeta;
                        $io->note(sprintf('Sidecar dc-metadata.json détecté (%d entrées).', count($metadataMap)));
                    }
                } catch (\JsonException $e) {
                    $io->warning('dc-metadata.json présent mais JSON invalide, ignoré : ' . $e->getMessage());
                }
            }
        }

        $enqueued = 0;
        $errors   = 0;
        foreach ($files as $file) {
            $name = basename($file);
            // Skip le fichier sidecar lui-même s'il fait partie du listing
            if ($name === 'dc-metadata.json') {
                continue;
            }
            try {
                $rawBody = file_get_contents($file);
                if ($rawBody === false || $rawBody === '') {
                    throw new PayloadDecodeException(400, 'Fichier vide ou illisible.');
                }

                /**
                 * MODIF 2026-11-24 : lecture déléguée à PayloadDecoder (même
                 * pipeline que ApiDependencyCheckUploadController, json/zip/tgz
                 * compris) — avant cette date, cette commande ne gérait que le
                 * JSON brut, sans jamais exercer le décodage zip/tgz :
                 * un bug de détection des .tgz (cf. PayloadDecoderTest) est ainsi resté
                 * invisible en local et n'a été découvert qu'en production. */
                $decoded = $this->payloadDecoder->decode($rawBody, null);

                $meta = $metadataMap[$name] ?? [];
                $parentLabel      = self::trimMeta($meta['parent_label']      ?? null, 128);
                $parentVersion    = self::trimMeta($meta['parent_version']    ?? null, 64);
                $archetypeVersion = self::trimMeta($meta['archetype_version'] ?? null, 64);

                $payloadGz = gzencode($decoded->jsonString, 6);
                if ($payloadGz === false) {
                    throw new UnexpectedExecutionPathException('Échec de la compression gzip du payload.');
                }

                $entry = (new DcProcessingQueue())
                    ->setUlid((new Ulid())->toBase32())
                    ->setPayloadGz($payloadGz)
                    ->setPayloadSha256($decoded->sha256)
                    ->setPayloadSize($decoded->decodedSize)
                    ->setContentType($decoded->contentType)
                    ->setProjectGroup($decoded->projectGroup)
                    ->setProjectArtifact($decoded->projectArtifact)
                    ->setProjectVersion($decoded->projectVersion)
                    ->setParentLabel($parentLabel)
                    ->setParentVersion($parentVersion)
                    ->setArchetypeVersion($archetypeVersion);

                $this->em->persist($entry);
                $this->em->flush();
                $enqueued++;
                $metaSuffix = $parentLabel !== null || $parentVersion !== null || $archetypeVersion !== null
                    ? sprintf(
                        ' [parent=%s@%s, archetype=%s]',
                        $parentLabel ?? '-',
                        $parentVersion ?? '-',
                        $archetypeVersion ?? '-'
                    )
                    : '';
                $io->writeln(sprintf(
                    '<info>✓</info> %s [%s] → %s:%s:%s%s (ulid=%s)',
                    $name,
                    $decoded->contentType,
                    $decoded->projectGroup,
                    $decoded->projectArtifact,
                    $decoded->projectVersion,
                    $metaSuffix,
                    $entry->getUlid()
                ));
            } catch (PayloadDecodeException $e) {
                $errors++;
                $io->writeln(sprintf('<error>✗ %s : [%d] %s</error>', $name, $e->httpStatus, $e->getMessage()));
            } catch (\Throwable $e) {
                $errors++;
                $io->writeln(sprintf('<error>✗ %s : %s</error>', $name, $e->getMessage()));
            }
        }

        $io->newLine();
        $io->success(sprintf('%d fichier(s) enqueue, %d erreur(s).', $enqueued, $errors));
        if ($enqueued > 0) {
            $io->note("Lancer ensuite : bin/console app:dependency-check:process --batch={$enqueued} --max-batches=1");
        }
        return $errors > 0 ? Command::FAILURE : Command::SUCCESS;
    }

    /**
     * [Description for trimMeta]
     *
     * MODIF 2026-05-12 : nettoie une valeur de sidecar.
     * Retourne null si null/vide/non-string, tronque à la longueur cible.
     *
     * @param mixed $raw
     * @param int $maxLength
     *
     * @return string|null
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    private static function trimMeta(mixed $raw, int $maxLength): ?string
    {
        if (!is_string($raw)) {
            return null;
        }
        $trimmed = trim($raw);
        if ($trimmed === '') {
            return null;
        }
        return substr($trimmed, 0, $maxLength);
    }

    /**
     * [Description for findReportFiles]
     *
     * Liste, dans un dossier (non récursif), tous les fichiers dont
     * l'extension est l'une de self::EXTENSIONS (json/zip/tgz/tar.gz),
     * triés par nom pour un ordre d'exécution reproductible.
     *
     * @param string $dir
     *
     * @return string[]
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    private function findReportFiles(string $dir): array
    {
        $dir = rtrim($dir, '/\\');
        $files = [];
        foreach (self::EXTENSIONS as $extension) {
            $found = glob($dir . DIRECTORY_SEPARATOR . '*.' . $extension);
            if ($found !== false) {
                $files = array_merge($files, $found);
            }
        }
        sort($files);
        return $files;
    }
}
