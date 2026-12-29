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

declare(strict_types=1);

namespace App\Service\Semgrep;

use App\Entity\SemgrepFinding;
use App\Entity\SemgrepRule;
use App\Entity\SemgrepScan;
use App\Repository\SemgrepRuleRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;

/**
 * Ingestion métier d'un rapport Semgrep déjà décodé — appelée en synchrone
 * depuis ApiSemgrepImportController, pas par un worker cron (pipeline manuel,
 * Semgrep ne peut pas tourner sur le serveur).
 *
 * Pipeline :
 *   1. crée un SemgrepScan (compteurs calculés depuis les résultats reçus)
 *   2. pour chaque résultat : findOrCreate SemgrepRule (clé extra.metadata.
 *      rule-reference, repli sur check_id si absente du rapport), crée un
 *      SemgrepFinding
 *   3. tout dans une transaction
 */
class SemgrepIngester
{
    /** @var array<string, SemgrepRule> */
    private array $ruleCache = [];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly SemgrepRuleRepository $ruleRepository,
        private readonly LoggerInterface $logger,
    ) {}

    /**
     * @param SemgrepReportDecodeResult $decoded
     * @param string $projectGroup
     * @param string $projectArtifact
     * @param string $projectVersion
     * @param string $uploadedBy
     *
     * @return SemgrepScan
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    public function ingest(
        SemgrepReportDecodeResult $decoded,
        string $projectGroup,
        string $projectArtifact,
        string $projectVersion,
        string $uploadedBy,
    ): SemgrepScan {
        $this->ruleCache = [];

        $scan = (new SemgrepScan())
            ->setProjectGroup($projectGroup)
            ->setProjectArtifact($projectArtifact)
            ->setProjectVersion($projectVersion)
            ->setScanDate(new \DateTimeImmutable())
            ->setSemgrepVersion($decoded->semgrepVersion)
            ->setNbRulesErrored($decoded->nbRulesErrored)
            ->setNbRulesChecked($decoded->nbRulesChecked)
            ->setUploadedBy($uploadedBy);

        $this->em->beginTransaction();
        try {
            $this->em->persist($scan);
            // pour avoir scan->id
            $this->em->flush();

            $critical = 0;
            $major = 0;
            $minor = 0;

            foreach ($decoded->results as $result) {
                $metadata = is_array($result['extra']['metadata'] ?? null) ? $result['extra']['metadata'] : [];

                $ruleReference = is_string($metadata['rule-reference'] ?? null) ? $metadata['rule-reference'] : $result['check_id'];
                if (is_string($metadata['rule-family'] ?? null)) {
                    $ruleFamily = $metadata['rule-family'];
                } elseif (is_string($metadata['famille'] ?? null)) {
                    $ruleFamily = $metadata['famille'];
                } else {
                    $ruleFamily = null;
                }
                $ruleSeverity = is_string($metadata['rule-severity'] ?? null) ? $metadata['rule-severity'] : null;
                $outils = is_string($metadata['outils'] ?? null) ? substr($metadata['outils'], 0, 255) : null;

                $rule = $this->findOrCreateRule(
                    $ruleReference,
                    $ruleFamily,
                    $ruleSeverity,
                    (string) $result['check_id'],
                    (string) $result['extra']['message'],
                    $outils,
                );

                $finding = (new SemgrepFinding())
                    ->setScan($scan)
                    ->setRule($rule)
                    ->setFilePath(substr((string) $result['path'], 0, 1024))
                    ->setLineStart((int) $result['start']['line'])
                    ->setLineEnd((int) $result['end']['line'])
                    ->setSeverityAtScan((string) $result['extra']['severity']);
                $this->em->persist($finding);

                if ($ruleSeverity === 'Critical') {
                    $critical++;
                } elseif ($ruleSeverity === 'Major') {
                    $major++;
                } elseif ($ruleSeverity === 'Minor') {
                    $minor++;
                }
            }

            $scan
                ->setNbFindingsTotal(count($decoded->results))
                ->setNbFindingsCritical($critical)
                ->setNbFindingsMajor($major)
                ->setNbFindingsMinor($minor);

            $this->em->flush();
            $this->em->commit();

            $this->logger->info('[Semgrep-Ingester] Scan ingéré.', [
                'scan_id'    => $scan->getId(),
                'project'    => sprintf('%s:%s:%s', $projectGroup, $projectArtifact, $projectVersion),
                'nb_total'   => $scan->getNbFindingsTotal(),
                'nb_errored' => $scan->getNbRulesErrored(),
            ]);
        } catch (\Throwable $e) {
            $this->em->rollback();
            $this->logger->error('[Semgrep-Ingester] Échec ingestion, rollback.', ['error' => $e->getMessage()]);
            throw $e;
        }

        return $scan;
    }

    /**
     * @param string $ruleReference
     * @param string|null $ruleFamily
     * @param string|null $ruleSeverity
     * @param string $checkId
     * @param string $message
     * @param string|null $outils
     *
     * @return SemgrepRule
     *
     * @author     Laurent HADJADJ <laurent_h@me.com>
     * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
     */
    private function findOrCreateRule(
        string $ruleReference,
        ?string $ruleFamily,
        ?string $ruleSeverity,
        string $checkId,
        string $message,
        ?string $outils,
    ): SemgrepRule {
        if (isset($this->ruleCache[$ruleReference])) {
            return $this->ruleCache[$ruleReference];
        }

        $existing = $this->ruleRepository->findByRuleReference($ruleReference);
        if ($existing !== null) {
            $existing
                ->setRuleFamily($ruleFamily)
                ->setRuleSeverity($ruleSeverity)
                ->setMessage($message)
                ->setOutils($outils)
                ->setLastSeenAt(new \DateTimeImmutable());
            $this->ruleCache[$ruleReference] = $existing;
            return $existing;
        }

        $rule = (new SemgrepRule())
            ->setRuleReference($ruleReference)
            ->setRuleFamily($ruleFamily)
            ->setRuleSeverity($ruleSeverity)
            ->setCheckId($checkId)
            ->setMessage($message)
            ->setOutils($outils);

        $this->em->persist($rule);
        $this->ruleCache[$ruleReference] = $rule;
        return $rule;
    }
}
