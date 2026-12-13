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

use App\Repository\SemgrepScanRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Un scan = un rapport Semgrep déposé à la main par un utilisateur (pas de
 * jeton CI, pipeline manuel — Semgrep ne peut pas tourner sur le serveur).
 * `scanDate` = horodatage de l'upload : Semgrep ne porte aucune date de scan
 * dans son JSON, contrairement à DependencyCheck/ZAP.
 *
 * @author     Laurent HADJADJ <laurent_h@me.com>
 * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
 */
#[ORM\Entity(repositoryClass: SemgrepScanRepository::class)]
#[ORM\Table(name: 'semgrep_scan', schema: 'ma_moulinette')]
class SemgrepScan
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(
        name: 'id',
        type: Types::BIGINT
    )]
    private int|string|null $id = null;

    #[ORM\Column(
        name: 'project_group',
        type: Types::STRING,
        length: 255,
        nullable: false
    )]
    #[Assert\NotBlank]
    private string $projectGroup;

    #[ORM\Column(
        name: 'project_artifact',
        type: Types::STRING,
        length: 255,
        nullable: false
    )]
    #[Assert\NotBlank]
    private string $projectArtifact;

    #[ORM\Column(
        name: 'project_version',
        type: Types::STRING,
        length: 64,
        nullable: false
    )]
    #[Assert\NotBlank]
    private string $projectVersion;

    #[ORM\Column(
        name: 'scan_date',
        type: Types::DATETIMETZ_IMMUTABLE,
        nullable: false
    )]
    private \DateTimeImmutable $scanDate;

    #[ORM\Column(
        name: 'semgrep_version',
        type: Types::STRING,
        length: 32,
        nullable: true
    )]
    private ?string $semgrepVersion = null;

    #[ORM\Column(
        name: 'nb_findings_total',
        type: Types::INTEGER,
        nullable: false,
        options: ['default' => 0]
    )]
    private int $nbFindingsTotal = 0;

    #[ORM\Column(
        name: 'nb_findings_critical',
        type: Types::INTEGER,
        nullable: false,
        options: ['default' => 0]
    )]
    private int $nbFindingsCritical = 0;

    #[ORM\Column(
        name: 'nb_findings_major',
        type: Types::INTEGER,
        nullable: false,
        options: ['default' => 0]
    )]
    private int $nbFindingsMajor = 0;

    #[ORM\Column(
        name: 'nb_findings_minor',
        type: Types::INTEGER,
        nullable: false,
        options: ['default' => 0]
    )]
    private int $nbFindingsMinor = 0;

    /**
     * Nombre de règles en erreur de configuration dans le rapport (clé
     * "errors" du JSON Semgrep) — 0 = rapport propre. Un rapport avec des
     * règles en erreur est quand même ingéré (les résultats valides
     * restent exploitables), mais la page de détail affiche un avertissement.
     */
    #[ORM\Column(
        name: 'nb_rules_errored',
        type: Types::INTEGER,
        nullable: false,
        options: ['default' => 0]
    )]
    private int $nbRulesErrored = 0;

    /**
     * Nombre de règles réellement exécutées par Semgrep (bloc "time.rules" du
     * JSON, présent seulement si le rapport a été généré avec `--time`) —
     * null si l'information n'est pas disponible (rapport généré sans cette
     * option, y compris tous les rapports importés avant son ajout).
     */
    #[ORM\Column(
        name: 'nb_rules_checked',
        type: Types::INTEGER,
        nullable: true
    )]
    private ?int $nbRulesChecked = null;

    #[ORM\Column(
        name: 'uploaded_by',
        type: Types::STRING,
        length: 255,
        nullable: false
    )]
    private string $uploadedBy;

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

    public function getProjectGroup(): string
    {
        return $this->projectGroup;
    }
    public function setProjectGroup(string $v): self
    {
        $this->projectGroup = $v;
        return $this;
    }

    public function getProjectArtifact(): string
    {
        return $this->projectArtifact;
    }
    public function setProjectArtifact(string $v): self
    {
        $this->projectArtifact = $v;
        return $this;
    }

    public function getProjectVersion(): string
    {
        return $this->projectVersion;
    }
    public function setProjectVersion(string $v): self
    {
        $this->projectVersion = $v;
        return $this;
    }

    public function getScanDate(): \DateTimeImmutable
    {
        return $this->scanDate;
    }
    public function setScanDate(\DateTimeImmutable $d): self
    {
        $this->scanDate = $d;
        return $this;
    }

    public function getSemgrepVersion(): ?string
    {
        return $this->semgrepVersion;
    }
    public function setSemgrepVersion(?string $v): self
    {
        $this->semgrepVersion = $v;
        return $this;
    }

    public function getNbFindingsTotal(): int
    {
        return $this->nbFindingsTotal;
    }
    public function setNbFindingsTotal(int $v): self
    {
        $this->nbFindingsTotal = $v;
        return $this;
    }

    public function getNbFindingsCritical(): int
    {
        return $this->nbFindingsCritical;
    }
    public function setNbFindingsCritical(int $v): self
    {
        $this->nbFindingsCritical = $v;
        return $this;
    }

    public function getNbFindingsMajor(): int
    {
        return $this->nbFindingsMajor;
    }
    public function setNbFindingsMajor(int $v): self
    {
        $this->nbFindingsMajor = $v;
        return $this;
    }

    public function getNbFindingsMinor(): int
    {
        return $this->nbFindingsMinor;
    }
    public function setNbFindingsMinor(int $v): self
    {
        $this->nbFindingsMinor = $v;
        return $this;
    }

    public function getNbRulesErrored(): int
    {
        return $this->nbRulesErrored;
    }
    public function setNbRulesErrored(int $v): self
    {
        $this->nbRulesErrored = $v;
        return $this;
    }

    public function getNbRulesChecked(): ?int
    {
        return $this->nbRulesChecked;
    }
    public function setNbRulesChecked(?int $v): self
    {
        $this->nbRulesChecked = $v;
        return $this;
    }

    public function getUploadedBy(): string
    {
        return $this->uploadedBy;
    }
    public function setUploadedBy(string $v): self
    {
        $this->uploadedBy = $v;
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
