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

use App\Repository\ProfilesRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Snapshot des profils de qualité SonarQube (langage, nombre de règles actives).
 *
 * @author     Laurent HADJADJ <laurent_h@me.com>
 * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
 */
#[ORM\Entity(repositoryClass: ProfilesRepository::class)]
#[ORM\Table(name: "profiles", schema: "ma_moulinette")]
class Profiles
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(
        name: 'id',
        type: Types::INTEGER,
        nullable: false,
        options: ['comment' => 'Identifiant unique pour chaque profil']
    )]
    private int $id;

    #[ORM\Column(
        name: 'key',
        type: Types::STRING,
        length: 56,
        nullable: false,
        options: ['comment' => 'Clé unique du profil']
    )]
    #[Assert\NotBlank]
    #[Assert\Length(
        max: 56,
        maxMessage: "La clé du profil ne doit pas dépasser 56 caractères."
    )]
    private string $key;

    #[ORM\Column(
        name: 'name',
        type: Types::STRING,
        length: 128,
        nullable: false,
        options: ['comment' => 'Nom du profil']
    )]
    #[Assert\NotBlank]
    #[Assert\Length(
        max: 128,
        maxMessage: "Le nom ne peut pas dépasser 128 caractères."
    )]
    private string $name;

    #[ORM\Column(
        name: 'language_name',
        type: Types::STRING,
        length: 64,
        nullable: false,
        options: ['comment' => 'Nom du langage de programmation']
    )]
    #[Assert\NotBlank]
    #[Assert\Length(
        max: 64,
        maxMessage: "Le langage ne peut pas dépasser 64 caractères."
    )]
    private string $languageName;

    #[ORM\Column(
        name: 'active_rule_count',
        type: Types::INTEGER,
        nullable: false,
        options: ['comment' => 'Nombre de règles actives associées au profil']
    )]
    #[Assert\PositiveOrZero]
    private int $activeRuleCount;

    #[ORM\Column(
        name: 'rules_updated_at',
        type: Types::DATETIMETZ_IMMUTABLE,
        nullable: false,
        options: ['comment' => 'Date de la dernière mise à jour des règles']
    )]
    #[Assert\NotNull]
    private \DateTimeImmutable $rulesUpdatedAt;

    #[ORM\Column(
        name: 'referential_default',
        type: Types::BOOLEAN,
        nullable: false,
        options: ['comment' => 'Indique si le profil est le profil par défaut']
    )]
    #[Assert\NotNull]
    private bool $referentialDefault;

    #[ORM\Column(
        name: 'date_enregistrement',
        type: Types::DATETIMETZ_IMMUTABLE,
        nullable: false,
        options: ['comment' => 'Date d’enregistrement du profil']
    )]
    #[Assert\NotNull]
    private \DateTimeImmutable $dateEnregistrement;

    public function getId(): ?int
    {
        return $this->id;
    }
    public function setId(int $id): self
    {
        $this->id = $id;
        return $this;
    }

    public function getKey(): ?string
    {
        return $this->key;
    }

    public function setKey(string $key): static
    {
        $this->key = $key;

        return $this;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function setName(string $name): static
    {
        $this->name = $name;

        return $this;
    }

    public function getLanguageName(): ?string
    {
        return $this->languageName;
    }

    public function setLanguageName(string $languageName): static
    {
        $this->languageName = $languageName;

        return $this;
    }

    public function getActiveRuleCount(): ?int
    {
        return $this->activeRuleCount;
    }

    public function setActiveRuleCount(int $activeRuleCount): static
    {
        $this->activeRuleCount = $activeRuleCount;

        return $this;
    }

    public function getRulesUpdatedAt(): ?\DateTimeImmutable
    {
        return $this->rulesUpdatedAt;
    }

    public function setRulesUpdatedAt(\DateTimeImmutable $rulesUpdatedAt): static
    {
        $this->rulesUpdatedAt = $rulesUpdatedAt;

        return $this;
    }

    public function isReferentialDefault(): ?bool
    {
        return $this->referentialDefault;
    }

    public function setReferentialDefault(bool $referentialDefault): static
    {
        $this->referentialDefault = $referentialDefault;

        return $this;
    }

    public function getDateEnregistrement(): ?\DateTimeImmutable
    {
        return $this->dateEnregistrement;
    }

    public function setDateEnregistrement(\DateTimeImmutable $dateEnregistrement): static
    {
        $this->dateEnregistrement = $dateEnregistrement;

        return $this;
    }
}
