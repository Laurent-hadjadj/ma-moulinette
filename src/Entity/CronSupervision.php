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

use App\Repository\CronSupervisionRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * [Description CronSupervision]
 *
 * Une ligne par commande planifiée via Supercronic (docker/etc/cron/ma-moulinette) :
 * permet de la désactiver sans toucher à la crontab ni redéployer. L'absence de
 * ligne pour une commande vaut "actif" (fail-open) — voir CronSupervisionGuard.
 *
 * @author     Laurent HADJADJ <laurent_h@me.com>
 * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
 */
#[ORM\Entity(repositoryClass: CronSupervisionRepository::class)]
#[ORM\Table(
    name: "cron_supervision",
    schema: "ma_moulinette",
    options: ['comment' => 'État actif/inactif des commandes planifiées via Supercronic']
)]
class CronSupervision
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(
        name: 'id',
        type: Types::INTEGER,
        nullable: false,
        options: ['comment' => 'Identifiant unique pour la table cron_supervision']
    )]
    private ?int $id = null;

    #[ORM\Column(
        name: 'command_name',
        type: Types::STRING,
        length: 128,
        unique: true,
        nullable: false,
        options: ['comment' => 'Nom de la commande Symfony planifiée (ex. app:dependency-check:process), unique']
    )]
    #[Assert\NotBlank]
    #[Assert\Length(
        max: 128,
        maxMessage: "Le nom de la commande ne doit pas dépasser 128 caractères."
    )]
    private string $commandName;

    #[ORM\Column(
        name: 'actif',
        type: Types::BOOLEAN,
        nullable: false,
        options: ['comment' => 'true = la commande exécute son traitement, false = exécution ignorée (silencieux)', 'default' => true]
    )]
    private bool $actif = true;

    #[ORM\Column(
        name: 'modifie_par',
        type: Types::STRING,
        length: 255,
        nullable: true,
        options: ['comment' => 'Courriel de l’administrateur ayant basculé le switch pour la dernière fois']
    )]
    #[Assert\Length(
        max: 255,
        maxMessage: "Le courriel ne doit pas dépasser 255 caractères."
    )]
    private ?string $modifiePar = null;

    #[ORM\Column(
        name: 'date_modification',
        type: Types::DATETIMETZ_MUTABLE,
        nullable: true,
        options: ['comment' => 'Date de la dernière bascule actif/inactif']
    )]
    private ?\DateTimeInterface $dateModification = null;

    #[ORM\Column(
        name: 'date_enregistrement',
        type: Types::DATETIMETZ_IMMUTABLE,
        nullable: false,
        options: ['comment' => 'Date de création de la ligne']
    )]
    private \DateTimeImmutable $dateEnregistrement;

    public function __construct()
    {
        $this->dateEnregistrement = new \DateTimeImmutable('now', new \DateTimeZone('Europe/Paris'));
    }

    // -----------------------
    // Getters & Setters
    // -----------------------

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCommandName(): string
    {
        return $this->commandName;
    }

    public function setCommandName(string $commandName): self
    {
        $this->commandName = $commandName;
        return $this;
    }

    public function isActif(): bool
    {
        return $this->actif;
    }

    public function setActif(bool $actif): self
    {
        $this->actif = $actif;
        return $this;
    }

    public function getModifiePar(): ?string
    {
        return $this->modifiePar;
    }

    public function setModifiePar(?string $modifiePar): self
    {
        $this->modifiePar = $modifiePar;
        return $this;
    }

    public function getDateModification(): ?\DateTimeInterface
    {
        return $this->dateModification;
    }

    public function setDateModification(?\DateTimeInterface $dateModification): self
    {
        $this->dateModification = $dateModification;
        return $this;
    }

    public function getDateEnregistrement(): \DateTimeImmutable
    {
        return $this->dateEnregistrement;
    }

    public function setDateEnregistrement(\DateTimeImmutable $dateEnregistrement): self
    {
        $this->dateEnregistrement = $dateEnregistrement;
        return $this;
    }
}
