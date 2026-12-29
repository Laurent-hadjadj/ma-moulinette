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

use App\Repository\UtilisateurRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Scheb\TwoFactorBundle\Model\Totp\TotpConfiguration;
use Scheb\TwoFactorBundle\Model\Totp\TotpConfigurationInterface;
use Scheb\TwoFactorBundle\Model\Totp\TwoFactorInterface;

/**
 * Compte utilisateur de l'application (authentification, rôles, préférences).
 *
 * @author     Laurent HADJADJ <laurent_h@me.com>
 * @copyright  Licensed Ma-Moulinette - GNU AGPL 3.0 ou ultérieure (AGPL-3.0-or-later).
 */
#[ORM\Entity(repositoryClass: UtilisateurRepository::class)]
#[ORM\Table(name: "utilisateur", schema: "ma_moulinette")]
#[UniqueEntity(fields: ['courriel'], message: "La création de votre compte n'a pas aboutie.")]
class Utilisateur implements UserInterface, PasswordAuthenticatedUserInterface, TwoFactorInterface
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(
        name: 'id',
        type: Types::INTEGER,
        nullable: false,
        options: ['comment' => "clé unique de la table utilisateur"]
    )]
    private int $id;

    #[ORM\Column(
        name: 'prenom',
        type: Types::STRING,
        length: 32,
        nullable: false,
        options: ['comment' => "Prénom de l'utilisateur"]
    )]
    #[Assert\NotBlank(groups: ['form', 'default'])]
    private ?string $prenom = null;

    #[ORM\Column(
        name: 'nom',
        type: Types::STRING,
        length: 64,
        nullable: false,
        options: ['comment' => "Nom de l'utilisateur"]
    )]
    #[Assert\NotBlank(groups: ['form', 'default'])]
    private ?string $nom = null;

    #[ORM\Column(
        name: 'avatar',
        type: Types::STRING,
        length: 128,
        nullable: true,
        options: ['comment' => "Avatar de l'utilisateur"]
    )]
    private ?string $avatar = null;

    // RFC 5321
    #[ORM\Column(
        name: 'courriel',
        type: Types::STRING,
        length: 320,
        unique: true,
        options: ['comment' => "Adresse de courriel, clé unique"]
    )]
    #[Assert\NotBlank(groups: ['form', 'default'])]
    #[Assert\Email(groups: ['form', 'default'])]
    private ?string $courriel = null;

    /** @var array<int, string> */
    #[ORM\Column(
        name: 'roles',
        type: Types::JSON,
        nullable: false,
        options: ['comment' => "Liste des rôles"]
    )]
    private array $roles = [];

    #[ORM\Column(name: 'groupe_utilisateur', type: Types::STRING, length: 64, nullable: true, options: [
        'comment' => 'Nom du groupe utilisateur.'
    ])]
    #[Assert\Length(max: 64, maxMessage: "Le nom du groupe utilisateur ne doit pas dépasser 64 caractères.")]
    private ?string $groupeUtilisateur = null;

    #[ORM\Column(
        name: 'groupe_id',
        type: Types::STRING,
        length: 26,
        nullable: false,
        options: ['comment' => "L’identifiant du groupe utilisateur."]
    )]
    #[Assert\NotBlank]
    #[Assert\Length(max: 26, maxMessage: "L'identifiant du groupe utilisateur ne doit pas dépasser 26 caractères.")]
    private ?string $groupeId = null;

    /** @var array<int, string> */
    #[ORM\Column(
        name: 'liste_groupe_fonctionnel',
        type: Types::JSON,
        nullable: true,
        options: ['comment' => "Liste de groupes fonctionnels"]
    )]
    private array $listeGroupeFonctionnel = [];

    #[ORM\Column(name: 'password', type: Types::STRING, length: 255, nullable: false, options: ['comment' => "Mot de passe hashé de l'utilisateur (bcrypt 60 chars, marge pour argon2id ~95)"])]
    #[Assert\NotBlank(groups: ['default'])]
    private string $password;

    #[ORM\Column(
        name: 'actif',
        type: Types::BOOLEAN,
        nullable: false,
        options: ['default' => 0, 'comment' => "L'utilisateur est désactivé"]
    )]
    private bool $actif = false;

    // Préférences de l'utilisateur
    /** @var array<int|string, mixed> */
    #[ORM\Column(
        name: 'preference',
        type: Types::JSON,
        nullable: false,
        options: ['comment' => "Préférences de l'utilisateur"]
    )]
    private array $preference = [];

    #[ORM\Column(
        name: 'reset_password',
        type: Types::BOOLEAN,
        nullable: false,
        options: ['default' => true, 'comment' => "Indicateur de réinitialisation du mot de passe"]
    )]
    private bool $resetPassword = true;

    #[ORM\Column(
        name: 'reset_password_count',
        type: Types::INTEGER,
        nullable: false,
        options: ['default' => 1, 'comment' => 'Nombre de tentative de changement du mot de passe.']
    )]
    private ?int $resetPasswordCount = 1;

    #[ORM\Column(
        name: 'totp_secret',
        type: Types::STRING,
        length: 255,
        nullable: true,
        options: ['comment' => "Secret TOTP (base32), présent seulement si le MFA est activé par l'utilisateur."]
    )]
    private ?string $totpSecret = null;

    #[ORM\Column(
        name: 'totp_enabled',
        type: Types::BOOLEAN,
        nullable: false,
        options: ['default' => false, 'comment' => "MFA (TOTP) activé par l'utilisateur - non obligatoire."]
    )]
    private bool $totpEnabled = false;

    #[ORM\Column(
        name: 'mfa_reenrollment_required',
        type: Types::BOOLEAN,
        nullable: false,
        options: ['default' => false, 'comment' => "Un gestionnaire a révoqué le MFA (téléphone perdu) : ré-enrôlement obligatoire à la prochaine connexion."]
    )]
    private bool $mfaReenrollmentRequired = false;

    #[ORM\Column(
        name: 'last_activity_at',
        type: Types::DATETIME_IMMUTABLE,
        nullable: true
    )]
    private ?\DateTimeImmutable $lastActivityAt = null;

    #[ORM\Column(
        name: 'date_modification',
        type: Types::DATETIME_MUTABLE,
        nullable: true,
        options: ['comment' => "Date de modification"]
    )]
    private ?\DateTimeInterface $dateModification = null;

    #[ORM\Column(
        name: 'date_enregistrement',
        type: Types::DATETIMETZ_IMMUTABLE,
        options: ['comment' => "Date de création"]
    )]
    private ?\DateTimeImmutable $dateEnregistrement = null;

    public function __construct()
    {
        $this->roles = [];
        $this->preference = [];
        $this->resetPasswordCount = 1;
        $this->resetPassword = true;
        $this->actif = false;
        $this->groupeId = '00000000000000000000000000';
        $this->dateEnregistrement = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function setId(int $id): self
    {
        $this->id = $id;

        return $this;
    }

    public function getCourriel(): ?string
    {
        return $this->courriel;
    }

    public function setCourriel(string $courriel): \App\Entity\Utilisateur
    {
        $this->courriel = $courriel;

        return $this;
    }

    // Représentation publique de l'utilisateur (UserInterface) : son adresse courriel.
    // courriel est NOT NULL en base (migrations/POSTGRESQL/20_tables/utilisateur.sql) : un
    // utilisateur authentifié en a toujours un, l'absence signale un bug ailleurs.
    public function getUserIdentifier(): string
    {
        if ($this->courriel === null || $this->courriel === '') {
            throw new \LogicException('Utilisateur sans courriel : impossible de déterminer son identifiant.');
        }

        return $this->courriel;
    }

    // on ne veut pas que l'utilisateur ait un rôle par défaut.
    public function getRoles(): array
    {
        return $this->roles;
    }

    /**
     * @param array<int, string> $roles
     */
    public function setRoles(array $roles): \App\Entity\Utilisateur
    {
        $this->roles = $roles;

        return $this;
    }

    public function getPassword(): ?string
    {
        return $this->password;
    }

    public function setPassword(string $password): \App\Entity\Utilisateur
    {
        $this->password = $password;

        return $this;
    }

    public function setActif(bool $actif): \App\Entity\Utilisateur
    {
        $this->actif = $actif;

        return $this;
    }

    public function getGroupeUtilisateur(): ?string
    {
        return $this->groupeUtilisateur;
    }

    public function setGroupeUtilisateur(?string $groupeUtilisateur): static
    {
        $this->groupeUtilisateur = $groupeUtilisateur;

        return $this;
    }

    public function getGroupeId(): ?string
    {
        return $this->groupeId;
    }

    public function setGroupeId(string $groupeId): static
    {
        $this->groupeId = $groupeId;

        return $this;
    }

    public function getLastActivityAt(): ?\DateTimeImmutable
    {
        return $this->lastActivityAt;
    }

    public function setLastActivityAt(?\DateTimeImmutable $lastActivityAt): self
    {
        $this->lastActivityAt = $lastActivityAt;
        return $this;
    }

    public function getDateModification(): ?\DateTimeInterface
    {
        return $this->dateModification;
    }

    public function setDateModification(\DateTimeInterface $dateModification): \App\Entity\Utilisateur
    {
        if ($dateModification instanceof \DateTimeImmutable) {
            $dateModification = \DateTime::createFromImmutable($dateModification);
        }
        $this->dateModification = $dateModification;

        return $this;
    }

    public function getDateEnregistrement(): ?\DateTimeInterface
    {
        return $this->dateEnregistrement;
    }

    public function setDateEnregistrement(\DateTimeImmutable $dateEnregistrement): \App\Entity\Utilisateur
    {
        $this->dateEnregistrement = $dateEnregistrement;

        return $this;
    }

    /**
     * Returning a salt is only needed, if you are not using a modern
     * hashing algorithm (e.g. bcrypt or sodium) in your security.yaml.
     *
     * @see UserInterface
     */
    public function getSalt(): ?string
    {
        return null;
    }

    /**
     * @see UserInterface
     *
     */
    public function eraseCredentials(): void
    {
        // If you store any temporary, sensitive data on the user, clear it here
        // $this->plainPassword = null;
    }

    public function isActif(): ?bool
    {
        return $this->actif;
    }

    public function getPrenom(): ?string
    {
        return $this->prenom;
    }

    public function setPrenom(string $prenom): \App\Entity\Utilisateur
    {
        $this->prenom = $prenom;

        return $this;
    }

    public function getNom(): ?string
    {
        return $this->nom;
    }

    public function setNom(string $nom): \App\Entity\Utilisateur
    {
        $this->nom = $nom;

        return $this;
    }

    public function getPersonne(): ?string
    {
        return trim("$this->nom $this->prenom");
    }

    public function getAvatar(): ?string
    {
        return $this->avatar;
    }

    public function setAvatar(?string $avatar): \App\Entity\Utilisateur
    {
        $this->avatar = $avatar;

        return $this;
    }

    public function getAvatarUrl(): ?string
    {
        if (!$this->avatar) {
            return null;
        }

        return sprintf('/avatar/%s', $this->avatar);
    }

    /**
     * @return array<int, string>
     */
    public function getListeGroupeFonctionnel(): array
    {
        return $this->listeGroupeFonctionnel;
    }

    /**
     * @param array<int, string> $listeGroupeFonctionnel
     */
    public function setListeGroupeFonctionnel(array $listeGroupeFonctionnel): \App\Entity\Utilisateur
    {
        $this->listeGroupeFonctionnel = $listeGroupeFonctionnel;

        return $this;
    }

    /**
     * @return array<int|string, mixed>
     */
    public function getPreference(): array
    {
        return $this->preference;
    }

    /**
     * @param array<int|string, mixed> $preference
     */
    public function setPreference(array $preference): \App\Entity\Utilisateur
    {
        $this->preference = $preference;

        return $this;
    }

    public function isResetPassword(): ?bool
    {
        return $this->resetPassword;
    }

    public function setResetPassword(?bool $resetPassword): static
    {
        $this->resetPassword = $resetPassword;

        return $this;
    }

    public function getResetPasswordCount(): ?int
    {
        return $this->resetPasswordCount;
    }

    public function setResetPasswordCount(int $resetPasswordCount): static
    {
        $this->resetPasswordCount = $resetPasswordCount;

        return $this;
    }

    public function getTotpSecret(): ?string
    {
        return $this->totpSecret;
    }

    public function setTotpSecret(?string $totpSecret): static
    {
        $this->totpSecret = $totpSecret;

        return $this;
    }

    public function isTotpEnabled(): bool
    {
        return $this->totpEnabled;
    }

    public function setTotpEnabled(bool $totpEnabled): static
    {
        $this->totpEnabled = $totpEnabled;

        return $this;
    }

    public function isTotpAuthenticationEnabled(): bool
    {
        return $this->totpEnabled && $this->totpSecret !== null;
    }

    public function isMfaReenrollmentRequired(): bool
    {
        return $this->mfaReenrollmentRequired;
    }

    public function setMfaReenrollmentRequired(bool $mfaReenrollmentRequired): static
    {
        $this->mfaReenrollmentRequired = $mfaReenrollmentRequired;

        return $this;
    }

    // Pas le courriel : l'appli d'authentification affiche "nom de
    // l'application:environnement"
    // (configuré dans scheb_2fa.yaml), pas besoin d'identifier l'utilisateur
    // dans le libellé.
    public function getTotpAuthenticationUsername(): ?string
    {
        return null;
    }

    // Google Authenticator/Authy : SHA1, 6 chiffres, période 30s (RFC 6238,
    // valeurs par défaut standards).
    public function getTotpAuthenticationConfiguration(): ?TotpConfigurationInterface
    {
        if ($this->totpSecret === null) {
            return null;
        }

        return new TotpConfiguration($this->totpSecret, TotpConfiguration::ALGORITHM_SHA1, 30, 6);
    }
}
