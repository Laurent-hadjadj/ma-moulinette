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

namespace App\Entity;

use App\Repository\SemgrepFindingRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Jointure binaire scan x règle (pas de dimension "dependency" : un finding
 * Semgrep est un emplacement de code, pas une dépendance). severityAtScan =
 * sévérité Semgrep native (ERROR/WARNING/INFO), distincte de
 * SemgrepRule::ruleSeverity (Critical/Major/Minor, propre au référentiel).
 *
 * @author     Laurent HADJADJ <laurent_h@me.com>
 * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
 */
#[ORM\Entity(repositoryClass: SemgrepFindingRepository::class)]
#[ORM\Table(name: 'semgrep_finding', schema: 'ma_moulinette')]
class SemgrepFinding
{
    /**
     * Motifs de triage proposés au marquage faux positif (code stocké en base => libellé
     * affiché) — source unique réutilisée par le select du formulaire et la validation serveur.
     */
    public const REASONS = [
        'sera_corrige'        => 'Sera corrigé',
        'faux_positif'        => 'Faux positif',
        'ne_sera_pas_corrige' => 'Ne sera pas corrigé',
        'autre'               => 'Autre',
    ];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(
        name: 'id',
        type: Types::BIGINT
    )]
    private int|string|null $id = null;

    #[ORM\ManyToOne(targetEntity: SemgrepScan::class)]
    #[ORM\JoinColumn(
        name: 'scan_id',
        referencedColumnName: 'id',
        nullable: false,
        onDelete: 'CASCADE'
    )]
    private SemgrepScan $scan;

    #[ORM\ManyToOne(targetEntity: SemgrepRule::class)]
    #[ORM\JoinColumn(
        name: 'rule_id',
        referencedColumnName: 'id',
        nullable: false,
        onDelete: 'RESTRICT'
    )]
    private SemgrepRule $rule;

    #[ORM\Column(
        name: 'file_path',
        type: Types::STRING,
        length: 1024,
        nullable: false
    )]
    #[Assert\NotBlank]
    private string $filePath;

    #[ORM\Column(
        name: 'line_start',
        type: Types::INTEGER,
        nullable: false
    )]
    private int $lineStart;

    #[ORM\Column(
        name: 'line_end',
        type: Types::INTEGER,
        nullable: false
    )]
    private int $lineEnd;

    #[ORM\Column(
        name: 'severity_at_scan',
        type: Types::STRING,
        length: 16,
        nullable: false
    )]
    private string $severityAtScan;

    /**
     * Triage manuel : une occurrence marquée faux positif est retirée des
     * compteurs actifs (tuiles KPI, "Occurrences" par règle) mais reste
     * visible et décochable dans le détail — jamais supprimée.
     */
    #[ORM\Column(
        name: 'is_false_positive',
        type: Types::BOOLEAN,
        nullable: false,
        options: ['default' => false]
    )]
    private bool $isFalsePositive = false;

    #[ORM\Column(
        name: 'comment',
        type: Types::TEXT,
        nullable: true
    )]
    private ?string $comment = null;

    /**
     * Motif de triage, saisi en même temps que le commentaire obligatoire au marquage faux
     * positif (ex. "sera_corrige", "faux_positif", "ne_sera_pas_corrige", "autre") — permet des
     * statistiques et une piste d'audit par motif, pas seulement par commentaire libre.
     */
    #[ORM\Column(
        name: 'resolution_reason',
        type: Types::STRING,
        length: 32,
        nullable: true
    )]
    private ?string $resolutionReason = null;

    #[ORM\Column(
        name: 'marked_by',
        type: Types::STRING,
        length: 255,
        nullable: true
    )]
    private ?string $markedBy = null;

    #[ORM\Column(
        name: 'marked_at',
        type: Types::DATETIMETZ_IMMUTABLE,
        nullable: true
    )]
    private ?\DateTimeImmutable $markedAt = null;

    #[ORM\Column(
        name: 'created_at',
        type: Types::DATETIMETZ_IMMUTABLE,
        nullable: false
    )]
    private \DateTimeImmutable $createdAt;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): int|string|null
    {
        return $this->id;
    }

    public function getScan(): SemgrepScan
    {
        return $this->scan;
    }
    public function setScan(SemgrepScan $s): self
    {
        $this->scan = $s;
        return $this;
    }

    public function getRule(): SemgrepRule
    {
        return $this->rule;
    }
    public function setRule(SemgrepRule $r): self
    {
        $this->rule = $r;
        return $this;
    }

    public function getFilePath(): string
    {
        return $this->filePath;
    }
    public function setFilePath(string $v): self
    {
        $this->filePath = $v;
        return $this;
    }

    public function getLineStart(): int
    {
        return $this->lineStart;
    }
    public function setLineStart(int $v): self
    {
        $this->lineStart = $v;
        return $this;
    }

    public function getLineEnd(): int
    {
        return $this->lineEnd;
    }
    public function setLineEnd(int $v): self
    {
        $this->lineEnd = $v;
        return $this;
    }

    public function getSeverityAtScan(): string
    {
        return $this->severityAtScan;
    }
    public function setSeverityAtScan(string $v): self
    {
        $this->severityAtScan = $v;
        return $this;
    }

    public function isFalsePositive(): bool
    {
        return $this->isFalsePositive;
    }
    public function setIsFalsePositive(bool $v): self
    {
        $this->isFalsePositive = $v;
        return $this;
    }

    public function getComment(): ?string
    {
        return $this->comment;
    }
    public function setComment(?string $v): self
    {
        $this->comment = $v;
        return $this;
    }

    public function getResolutionReason(): ?string
    {
        return $this->resolutionReason;
    }
    public function setResolutionReason(?string $v): self
    {
        $this->resolutionReason = $v;
        return $this;
    }

    public function getMarkedBy(): ?string
    {
        return $this->markedBy;
    }
    public function setMarkedBy(?string $v): self
    {
        $this->markedBy = $v;
        return $this;
    }

    public function getMarkedAt(): ?\DateTimeImmutable
    {
        return $this->markedAt;
    }
    public function setMarkedAt(?\DateTimeImmutable $v): self
    {
        $this->markedAt = $v;
        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
    public function setCreatedAt(\DateTimeImmutable $d): self
    {
        $this->createdAt = $d;
        return $this;
    }
}
