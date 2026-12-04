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

use App\Repository\InformationProjetRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * [Description InformationProjet]
 *
 * @author     Laurent HADJADJ <laurent_h@me.com>
 * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
 */
#[ORM\Entity(repositoryClass: InformationProjetRepository::class)]
#[ORM\Table(name: "information_projet", schema: "ma_moulinette")]
class InformationProjet
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(
        name: 'id',
        type: Types::INTEGER,
        nullable: false,
        options: ['comment' => 'Identifiant unique pour chaque instance de InformationProjet']
    )]
    private int $id;

    #[ORM\Column(
        name: 'maven_key',
        type: Types::STRING,
        length: 255,
        nullable: false,
        options: ['comment' => 'Clé Maven du projet']
    )]
    #[Assert\NotBlank(message: "La clé Maven ne peut pas être vide.")]
    #[Assert\Length(
        max: 255,
        maxMessage: "La clé Maven ne doit pas dépasser 255 caractères."
    )]
    private string $mavenKey;

    #[ORM\Column(
        name: 'analyse_key',
        type: Types::STRING,
        length: 64,
        nullable: false,
        options: ['comment' => 'Clé d’analyse du projet']
    )]
    #[Assert\NotBlank(message: "La clé d'analyse ne peut pas être vide.")]
    #[Assert\Length(
        max: 64,
        maxMessage: "La clé d'analyse ne doit pas dépasser 64 caractères."
    )]
    private string $analyseKey;

    /**
     * MODIF 2026-05-04 : alignement entité avec la DB. Colonnes `date` et `type` renommées en
     * `date_analyse` et `type_analyse` côté DB le 2026-04-26 (cf. comments.sql:17, indexes.sql:15).
     * Renommage propriétés : $date → $dateAnalyse, $type → $typeAnalyse + name: explicite. */
    #[ORM\Column(
        name: 'date_analyse',
        type: Types::DATETIMETZ_IMMUTABLE,
        nullable: false,
        options: ['comment' => 'Date de l’analyse du projet']
    )]
    #[Assert\NotNull(message: "La date de l'analyse ne peut pas être nulle.")]
    private \DateTimeImmutable $dateAnalyse;

    #[ORM\Column(
        name: 'project_version',
        type: Types::STRING,
        length: 32,
        nullable: false,
        options: ['comment' => 'Version du projet lors de l’analyse']
    )]
    #[Assert\NotBlank(message: "La version du projet ne peut pas être vide.")]
    #[Assert\Length(
        max: 32,
        maxMessage: "La version du projet ne doit pas dépasser 32 caractères."
    )]
    private string $projectVersion;

    #[ORM\Column(
        name: 'type_analyse',
        type: Types::STRING,
        length: 32,
        nullable: false,
        options: ['comment' => 'Type d’analyse effectuée']
    )]
    #[Assert\NotBlank(message: "Le type d'analyse ne peut pas être vide.")]
    #[Assert\Length(
        max: 32,
        maxMessage: "Le type d'analyse ne doit pas dépasser 32 caractères."
    )]
    private string $typeAnalyse;

    #[ORM\Column(
        name: 'version_sonar',
        type: Types::INTEGER,
        nullable: false,
        options: ['default' => 0, 'comment' => 'Nombre total de version sur le serveur SonarQube.']
    )]
    private int $versionSonar = 0;

    #[ORM\Column(
        name: 'version_release_sonar',
        type: Types::INTEGER,
        nullable: false,
        options: ['default' => 0, 'comment' => 'Nombre de version Release sur le serveur SonarQube.']
    )]
    private int $versionReleaseSonar = 0;

    #[ORM\Column(
        name: 'version_snapshot_sonar',
        type: Types::INTEGER,
        nullable: false,
        options: ['default' => 0, 'comment' => 'Nombre de version Snapshot sur le serveur SonarQube.']
    )]
    private int $versionSnapshotSonar = 0;

    #[ORM\Column(
        name: 'version_autre_sonar',
        type: Types::INTEGER,
        nullable: false,
        options: ['default' => 0, 'comment' => 'Nombre de version Autre sur le serveur SonarQube.']
    )]
    private int $versionAutreSonar = 0;

    #[ORM\Column(
        name: 'mode_collecte',
        type: Types::STRING,
        length: 32,
        nullable: true,
        options: ['comment' => 'Mode de collecte : [COLLECTE] | [TRAITEMENT MANUEL] | [TRAITEMENT AUTOMATIQUE]']
    )]
    #[Assert\Length(
        max: 32,
        maxMessage: "Le mode de collecte ne peut pas dépasser 32 caractères."
    )]
    private ?string $modeCollecte = null;

    #[ORM\Column(
        name: 'utilisateur_collecte',
        type: Types::STRING,
        length: 320,
        nullable: true,
        options: ['comment' => "Compte de l'utilisateur qui a réalisé la collecte."]
    )]
    #[Assert\Length(
        max: 320,
        maxMessage: "Le compte de l’utilisateur ne peut pas dépasser 320 caractères."
    )]
    private ?string $utilisateurCollecte = null;

    #[ORM\Column(
        name: 'date_enregistrement',
        type: Types::DATETIMETZ_IMMUTABLE,
        nullable: false,
        options: ['comment' => 'Date d’enregistrement de l’information du projet']
    )]
    #[Assert\NotNull(message: "La date d'enregistrement ne peut pas être nulle.")]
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

    public function getMavenKey(): ?string
    {
        return $this->mavenKey;
    }

    public function setMavenKey(string $mavenKey): static
    {
        $this->mavenKey = $mavenKey;

        return $this;
    }

    public function getAnalyseKey(): ?string
    {
        return $this->analyseKey;
    }

    public function setAnalyseKey(string $analyseKey): static
    {
        $this->analyseKey = $analyseKey;

        return $this;
    }

    public function getDateAnalyse(): ?\DateTimeImmutable
    {
        return $this->dateAnalyse;
    }

    public function setDateAnalyse(\DateTimeImmutable $dateAnalyse): static
    {
        $this->dateAnalyse = $dateAnalyse;

        return $this;
    }

    public function getProjectVersion(): ?string
    {
        return $this->projectVersion;
    }

    public function setProjectVersion(string $projectVersion): static
    {
        $this->projectVersion = $projectVersion;

        return $this;
    }

    public function getTypeAnalyse(): ?string
    {
        return $this->typeAnalyse;
    }

    public function setTypeAnalyse(string $typeAnalyse): static
    {
        $this->typeAnalyse = $typeAnalyse;

        return $this;
    }

    public function getVersionSonar(): int
    {
        return $this->versionSonar;
    }

    public function setVersionSonar(int $versionSonar): self
    {
        $this->versionSonar = $versionSonar;
        return $this;
    }

    public function getVersionReleaseSonar(): int
    {
        return $this->versionReleaseSonar;
    }

    public function setVersionReleaseSonar(int $versionReleaseSonar): self
    {
        $this->versionReleaseSonar = $versionReleaseSonar;
        return $this;
    }

    public function getVersionSnapshotSonar(): int
    {
        return $this->versionSnapshotSonar;
    }

    public function setVersionSnapshotSonar(int $versionSnapshotSonar): self
    {
        $this->versionSnapshotSonar = $versionSnapshotSonar;
        return $this;
    }

    public function getVersionAutreSonar(): int
    {
        return $this->versionAutreSonar;
    }

    public function setVersionAutreSonar(int $versionAutreSonar): self
    {
        $this->versionAutreSonar = $versionAutreSonar;
        return $this;
    }


    public function getModeCollecte(): ?string
    {
        return $this->modeCollecte;
    }

    public function setModeCollecte(?string $modeCollecte): static
    {
        $this->modeCollecte = $modeCollecte;

        return $this;
    }

    public function getUtilisateurCollecte(): ?string
    {
        return $this->utilisateurCollecte;
    }

    public function setUtilisateurCollecte(?string $utilisateurCollecte): static
    {
        $this->utilisateurCollecte = $utilisateurCollecte;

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
