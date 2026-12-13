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

use App\Repository\SemgrepRuleRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Référentiel global dé-dupliqué des règles Semgrep (une par rule_reference).
 * Clé naturelle : rule_reference (ex. "SEC-001"), lu dans extra.metadata.rule-reference
 * du rapport Semgrep. Un rapport généré avec des règles hors référentiel externe
 * (sans ce champ) retombe sur check_id comme clé.
 *
 * @author     Laurent HADJADJ <laurent_h@me.com>
 * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
 */
#[ORM\Entity(repositoryClass: SemgrepRuleRepository::class)]
#[ORM\Table(name: 'semgrep_rule', schema: 'ma_moulinette')]
class SemgrepRule
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(
        name: 'id',
        type: Types::BIGINT
    )]
    private int|string|null $id = null;

    /**
     * MODIF 04/12/2026 : élargie de 32 à 255 — repli sur check_id quand le
     * rapport ne porte pas la métadonnée rule-reference (rapport généré avec
     * des règles hors référentiel externe, ex. registre Semgrep public pour un
     * langage comme PHP) : un check_id de ce type peut dépasser largement 32
     * caractères, provoquant un "value too long" à l'ingestion (même bug que
     * dc_cve.cve_id, voir updates/20_alter_dc_cve_id_length.sql).
     */
    #[ORM\Column(
        name: 'rule_reference',
        type: Types::STRING,
        length: 255,
        unique: true,
        nullable: false
    )]
    #[Assert\NotBlank]
    #[Assert\Length(max: 255)]
    private string $ruleReference;

    #[ORM\Column(
        name: 'rule_family',
        type: Types::STRING,
        length: 16,
        nullable: true
    )]
    private ?string $ruleFamily = null;

    #[ORM\Column(
        name: 'rule_severity',
        type: Types::STRING,
        length: 16,
        nullable: true
    )]
    private ?string $ruleSeverity = null;

    #[ORM\Column(
        name: 'check_id',
        type: Types::STRING,
        length: 255,
        nullable: false
    )]
    private string $checkId;

    #[ORM\Column(
        name: 'message',
        type: Types::TEXT,
        nullable: true
    )]
    private ?string $message = null;

    #[ORM\Column(
        name: 'outils',
        type: Types::STRING,
        length: 255,
        nullable: true
    )]
    private ?string $outils = null;

    #[ORM\Column(
        name: 'first_seen_at',
        type: Types::DATETIMETZ_IMMUTABLE,
        nullable: false
    )]
    private \DateTimeImmutable $firstSeenAt;

    #[ORM\Column(
        name: 'last_seen_at',
        type: Types::DATETIMETZ_IMMUTABLE,
        nullable: false
    )]
    private \DateTimeImmutable $lastSeenAt;

    public function __construct()
    {
        $now = new \DateTimeImmutable();
        $this->firstSeenAt = $now;
        $this->lastSeenAt  = $now;
    }

    public function getId(): int|string|null
    {
        return $this->id;
    }

    public function getRuleReference(): string
    {
        return $this->ruleReference;
    }
    public function setRuleReference(string $v): self
    {
        $this->ruleReference = $v;
        return $this;
    }

    public function getRuleFamily(): ?string
    {
        return $this->ruleFamily;
    }
    public function setRuleFamily(?string $v): self
    {
        $this->ruleFamily = $v;
        return $this;
    }

    public function getRuleSeverity(): ?string
    {
        return $this->ruleSeverity;
    }
    public function setRuleSeverity(?string $v): self
    {
        $this->ruleSeverity = $v;
        return $this;
    }

    public function getCheckId(): string
    {
        return $this->checkId;
    }
    public function setCheckId(string $v): self
    {
        $this->checkId = $v;
        return $this;
    }

    public function getMessage(): ?string
    {
        return $this->message;
    }
    public function setMessage(?string $v): self
    {
        $this->message = $v;
        return $this;
    }

    public function getOutils(): ?string
    {
        return $this->outils;
    }
    public function setOutils(?string $v): self
    {
        $this->outils = $v;
        return $this;
    }

    public function getFirstSeenAt(): \DateTimeImmutable
    {
        return $this->firstSeenAt;
    }
    public function setFirstSeenAt(\DateTimeImmutable $d): self
    {
        $this->firstSeenAt = $d;
        return $this;
    }

    public function getLastSeenAt(): \DateTimeImmutable
    {
        return $this->lastSeenAt;
    }
    public function setLastSeenAt(\DateTimeImmutable $d): self
    {
        $this->lastSeenAt = $d;
        return $this;
    }
}
