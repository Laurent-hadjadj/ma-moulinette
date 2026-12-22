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

use App\Repository\CodeApplicationRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * [Description CodeApplication]
 *
 * Code applicatif ("code APP") par projet, saisi depuis la page
 * /admin/codes-applicatifs et utilisé comme tag métier par app:sonar:update-tags.
 * Table indépendante de liste_projet (entièrement vidée/réinsérée à chaque
 * rafraîchissement depuis l'API SonarQube) : aucune FK, jointure par maven_key
 * faite côté application uniquement (cf. CodeApplicationRepository).
 *
 * @author     Laurent HADJADJ <laurent_h@me.com>
 * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
 */
#[ORM\Entity(repositoryClass: CodeApplicationRepository::class)]
#[ORM\Table(
    name: "code_application",
    schema: "ma_moulinette",
    options: ['comment' => 'Code applicatif par projet, utilisé comme tag métier par app:sonar:update-tags']
)]
class CodeApplication
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(
        name: 'id',
        type: Types::INTEGER,
        nullable: false,
        options: ['comment' => 'Identifiant unique pour la table code_application']
    )]
    private ?int $id = null;

    #[ORM\Column(
        name: 'maven_key',
        type: Types::STRING,
        length: 255,
        unique: true,
        nullable: false,
        options: ['comment' => 'Clé Maven du projet (groupId:artifactId), unique']
    )]
    #[Assert\NotBlank]
    #[Assert\Length(
        max: 255,
        maxMessage: "La clé Maven ne doit pas dépasser 255 caractères."
    )]
    private string $mavenKey;

    #[ORM\Column(
        name: 'code_app',
        type: Types::STRING,
        length: 64,
        nullable: true,
        options: ['comment' => 'Code applicatif saisi par un gestionnaire - NULL/vide = pas de tag métier pour ce projet']
    )]
    #[Assert\Length(
        max: 12,
        maxMessage: "Le code applicatif ne doit pas dépasser 12 caractères."
    )]
    #[Assert\Regex(
        pattern: '/^[a-zA-Z \-]*$/',
        message: "Le code applicatif ne peut contenir que des lettres, espaces et tirets."
    )]
    private ?string $codeApp = null;

    #[ORM\Column(
        name: 'modifie_par',
        type: Types::STRING,
        length: 320,
        nullable: false,
        options: ['comment' => "Courriel de l'utilisateur ayant saisi/modifié le code pour la dernière fois"]
    )]
    #[Assert\NotBlank]
    private string $modifiePar;

    #[ORM\Column(
        name: 'date_modification',
        type: Types::DATETIMETZ_MUTABLE,
        nullable: false,
        options: ['comment' => 'Date de la dernière modification du code applicatif']
    )]
    private \DateTimeInterface $dateModification;

    public function __construct()
    {
        $this->dateModification = new \DateTime('now', new \DateTimeZone('Europe/Paris'));
    }

    // -----------------------
    // Getters & Setters
    // -----------------------

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getMavenKey(): string
    {
        return $this->mavenKey;
    }

    public function setMavenKey(string $mavenKey): self
    {
        $this->mavenKey = $mavenKey;
        return $this;
    }

    public function getCodeApp(): ?string
    {
        return $this->codeApp;
    }

    public function setCodeApp(?string $codeApp): self
    {
        $this->codeApp = $codeApp;
        return $this;
    }

    public function getModifiePar(): string
    {
        return $this->modifiePar;
    }

    public function setModifiePar(string $modifiePar): self
    {
        $this->modifiePar = $modifiePar;
        return $this;
    }

    public function getDateModification(): \DateTimeInterface
    {
        return $this->dateModification;
    }

    public function setDateModification(\DateTimeInterface $dateModification): self
    {
        $this->dateModification = $dateModification;
        return $this;
    }
}
