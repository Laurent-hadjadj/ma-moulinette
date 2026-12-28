# 🔐 Double authentification (MFA)

## 🎯 Objectif

Le MFA (TOTP, type Google Authenticator/Authy) est **optionnel** : rien n'est imposé, chaque utilisateur l'active lui-même s'il le souhaite depuis la modale « Informations personnelles » (icône ⚙️ du bandeau, `information.mfa.html.twig`). Une fois activé, un code à 6 chiffres est demandé à chaque connexion, en plus du mot de passe.

## 1️⃣ 🗺️ Cartographie

<!-- markdownlint-disable MD046 -->
```mermaid
flowchart TD
    Bouton["🔐 Bouton « Double authentification »<br/>modale Informations personnelles"] -->|POST /api/secure/mfa/demarrer| Demarrer[⚙️ MfaController::démarrer]
    Demarrer -->|secret en session, jamais persisté| QR["🖼️ QR code SVG + clé manuelle + 6 cases"]
    QR -->|code à 6 chiffres saisi| Confirmer[⚙️ MfaController::confirmer]
    Confirmer -->|code valide| Enable[(utilisateur.totp_enabled = true)]
    Confirmer -->|code invalide| QR

    Login[🔑 Connexion réussie] --> Check{"totp_enabled ?"}
    Check -->|oui| Challenge["🔢 /2fa : 6 cases"]
    Check -->|non| ReenrolCheck{"mfa_reenrollment_required ?"}
    Challenge -->|code valide| ReenrolCheck
    Challenge -->|code invalide| Challenge
    Challenge -->|"🗑️ Révoquer (code valide requis)"| Disable2[(totp_enabled=false)] --> Login

    ReenrolCheck -->|non| Accueil[🏠 Accueil]
    ReenrolCheck -->|oui| Reenrol["🔐 /mfa/reenrolement : nouveau QR code<br/>bloque TOUTE autre page (MfaRéenrollmentRequiredSubscriber)"]
    Reenrol -->|code valide| Enable

    Desactiver["🗑️ Bouton « Désactiver »<br/>code TOTP uniquement"] -->|POST /api/secure/mfa/desactiver| DesactiverCtrl[⚙️ MfaController::désactiver]
    DesactiverCtrl --> Disable[(totp_enabled = false)]

    Perdu["📵 Téléphone perdu"] -.-> Admin["👤 Gestionnaire<br/>/admin/utilisateur - Révoquer le MFA"]
    Admin --> Revoke[(totp_enabled=false<br/>mfa_reenrollment_required=true)]
    Revoke -.-> Login
```
<!-- markdownlint-enable MD046 -->

## 2️⃣ 🧭 Activation

<!-- markdownlint-disable MD046 -->
```text
Modale « Informations personnelles »
│
└── 🔐 Bouton « Double authentification »
         │
         └── Modale dédiée
                  ├── 🖼️ QR code (SVG)               → à scanner avec l'application d'authentification
                  ├── 🔤 Clé manuelle                → secours si le QR code ne peut pas être scanné
                  ├── 🔢 Code à 6 chiffres           → preuve que l'application est bien configurée
                  ├── ✅ Bouton « Confirmer »        → active le MFA si le code est valide
                  └── ❌ Bouton « Fermer »
```
<!-- markdownlint-enable MD046 -->

Le secret TOTP généré par `MfaController::demarrer()` (`scheb/2fa-totp`) n'est **jamais persisté** tant que l'utilisateur n'a pas prouvé qu'il l'a bien enregistré : il reste en session le temps de la confirmation (`MfaController::confirmer()`). Le QR code est rendu en SVG inline côté serveur (`bacon/bacon-qr-code`), sans dépendre d'une extension d'image.

## 3️⃣ 🗑️ Désactivation et révocation

Toujours par **code TOTP valide** — jamais par le seul mot de passe : si le mot de passe est compromis, le 2ᵉ facteur doit rester un rempart, en cas de mot de passe compromis.

- **Self-service** (modale « Informations personnelles ») : `MfaController::desactiver()`, code TOTP requis.
- **Depuis la page de challenge `/2fa`** (bouton « Révoquer », à côté de « Valider ») : utile pour « je change de téléphone mais j'ai encore l'ancien sous la main » — `MfaController::revoquerPendantChallenge()`, code
  TOTP requis, termine la session en cours (reconnexion nécessaire).
- **Téléphone réellement perdu** (plus aucun code valide possible) : aucun code de secours dans cette
version — un gestionnaire révoque depuis `/admin/utilisateur` (action « Révoquer le MFA », visible seulement si le MFA est actif). Contrairement aux deux voies ci-dessus, cette révocation pose
`utilisateur.mfa_reenrollment_required = true` : voir section suivante.

## 4️⃣ 🔒 Ré-enrôlement obligatoire après révocation admin

Une révocation administrateur signifie que l'utilisateur avait choisi le MFA et a perdu son moyen de le prouver — contrairement aux deux autres voies de désactivation, ce n'est pas un choix de repasser en authentification simple. À la prochaine connexion, `MfaReenrollmentRequiredSubscriber` bloque **toute** page (sauf `/mfa/reenrolement`, les 2 appels AJAX d'enrôlement et `/logout`) et redirige systématiquement vers `/mfa/reenrolement` : nouveau QR code, aucune échappatoire sur cette page (pas de bouton « je ne veux plus de MFA »). Une fois le nouveau code confirmé, `mfa_reenrollment_required` repasse à `false` et l'accès normal est rétabli.

Ce blocage est un vrai garde-fou (vérifié à chaque requête, via `kernel.controller`) — contrairement au
mécanisme `reset_password` existant, qui n'est qu'une redirection ponctuelle au login (`CustomAuthenticator::onAuthenticationSuccess()`), contournable en navigant directement vers une autre URL.

## 5️⃣ ⚙️ Détails techniques

- Bundle `scheb/2fa-bundle` (hook au niveau du firewall `main`, indépendant de `App\Security\CustomAuthenticator` — voir [Authentification](authentification.md)).
- Algorithme TOTP standard (RFC 6238) : SHA1, 6 chiffres, période 30 secondes — compatible Google Authenticator/Authy.
- QR code : émetteur `Ma-Moulinette`, libellé = environnement (`dev`/`test`/`prod`), jamais le courriel de l'utilisateur (`Utilisateur::getTotpAuthenticationUsername()` retourne `null`, `server_name` dans `scheb_2fa.yaml` fournit l'environnement).
- `utilisateur.totp_secret`/`totp_enabled`/`mfa_reenrollment_required` : colonnes nullables/par défaut, aucune migration de données nécessaire pour les comptes existants (MFA désactivé par défaut).

## 6️⃣ 📚 Pour aller plus loin

- [Authentification](authentification.md) : flux de connexion complet.
- [Changer son mot de passe](mise_a_jour_du_mot_de_passe.md) : même modale « Informations personnelles ».

-**-- FIN --**-

[Retour au menu principal](/index.html)
