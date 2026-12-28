# 🔑 Authentification

La page d'authentification est **la porte d'entrée** de Ma-Moulinette : aucune autre page n'est accessible sans s'être connecté, sauf le plan du site, les conditions d'utilisation et les mentions légales.

C'est un simple formulaire (identifiant + mot de passe) qui, une fois validé, ouvre la page [Accueil](../application/accueil.md).

!!! note "🚫 Pas d'auto-inscription"
    Il n'existe **aucun formulaire d'inscription libre** dans l'application (aucune route/controller d'inscription dans le code actuel), et **aucun lien « mot de passe oublié »** sur cette page.

    Un compte est créé soit manuellement par un gestionnaire depuis le [back-office](../back-office/utilisateur.md), soit automatiquement lors d'une première tentative de connexion via l'annuaire LDAP (voir plus bas) — dans ce dernier cas le compte est créé **inactif**, en attente d'habilitation.

## 1️⃣ 🗺️ Cartographie — où mène l'authentification

<!-- markdownlint-disable MD046 -->
```mermaid
flowchart TD
    Login[🔑 Page Authentification<br/>identifiant + mot de passe] -->|✅ Valider| Check{Identifiants valides ?}
    Check -->|Non| Login2[🔑 Retour au formulaire<br/>+ message d'erreur]
    Check -->|"Oui, mot de passe à réinitialiser<br/>(indicateur reset_password)"| Reset[🔒 Changer mon mot de passe]
    Check -->|Oui, compte normal| Accueil[🏠 Accueil]
    Reset -->|Nouveau mot de passe validé| Accueil
```
<!-- markdownlint-enable MD046 -->

- Le seul bouton du formulaire, **✅ Valider**, déclenche la vérification des identifiants.
- En cas de succès « normal », l'utilisateur arrive directement sur la page [Accueil](../application/accueil.md).
- Si son compte porte l'indicateur `reset_password` (cas du compte `admin` livré par défaut — voir [Gestion de la sécurité](../developpement/securite.md#-compte-administrateur)), il est d'abord redirigé vers la page [Changer mon mot de passe](mise_a_jour_du_mot_de_passe.md), qu'il doit valider **avant** d'atteindre l'accueil.
- En cas d'échec, retour au formulaire avec un message d'erreur (volontairement générique).
- Un bouton « Afficher » permet de basculer l'affichage du mot de passe saisi en clair, pour faciliter la saisie.

!!! warning Attention
    Les identifiants de connexion sont sensibles. Veuillez les saisir avec précaution.
    Un compteur de tentatives est appliqué pour éviter les attaques par force brute — voir [Gestion de la sécurité](../developpement/securite.md#-firewalls).

## 2️⃣ 🧭 Chemin de fer de la page

L'écran est en deux colonnes : une **vidéo décorative** à gauche (sans rôle fonctionnel) et le **formulaire de connexion** à droite. En haut, le fil d'Ariane rappelle la position dans le site.

<!-- markdownlint-disable MD046 -->
```text
Page Authentification
│
├── 🧵 Fil d'Ariane : Accueil › Authentification
│
├── 🎬 Colonne gauche  : vidéo d'illustration (décorative, muette, en boucle)
│
└── 📝 Colonne droite  : formulaire « Authentification »
        │
        ├── 🔤 Champ « Courriel »        → identifiant : « prenom.nom » ou « email@domaine.fr »
        │                                  (curseur placé ici automatiquement)
        ├── 🔒 Champ « Mot de passe »    → masqué par défaut
        │        └── 👁️ Bouton « Afficher » → affiche / masque le mot de passe saisi
        ├── ✅ Bouton « Valider »        → envoie le formulaire (ouvre l'Accueil si OK)
        └── ⚠️ Zone de message           → affiche l'erreur d'authentification le cas échéant
```
<!-- markdownlint-enable MD046 -->

### 📝 Éléments du formulaire

| Élément | Type | Comportement |
| --- | --- | --- |
| **Courriel** | champ texte | Accepte une **adresse mèl complète** (`email@domaine.fr`) **ou** un **identifiant court** (`prenom.nom`). Le curseur s'y place à l'ouverture de la page. Champ obligatoire. |
| **Mot de passe** | champ masqué | Saisie du mot de passe. Champ obligatoire. |
| **Afficher** | bouton | Bascule l'affichage du mot de passe en clair / masqué (aide à la saisie). N'envoie rien. |
| **✅ Valider** | bouton d'envoi | Soumet le formulaire et lance le processus d'authentification. En cas de succès, ouvre la page [Accueil](../application/accueil.md). |
| *(jeton CSRF)* | champ caché | Jeton anti-rejeu (`authenticate`) inséré automatiquement ; l'utilisateur n'a rien à saisir. |

!!! note "💡 Identifiant court ou adresse complète"
    Si vous saisissez un **identifiant court** (`prenom.nom`) au lieu d'une adresse complète, l'application reconstitue l'adresse en lui ajoutant le **domaine de repli** configuré pour l'instance (variable `LDAP_UPN_SUFFIX`).
    Une adresse mèl complète est toujours acceptée telle quelle.

## 3️⃣ 🔀 Ce qui se passe quand on valide

Au clic sur **✅ Valider**, `App\Security\CustomAuthenticator` distingue d'abord **3 cas** selon l'existence et le statut du compte local, puis tente les identifiants dans cet ordre : d'abord le **compte local**, puis, en cas d'échec, l'**annuaire LDAP**.

<!-- markdownlint-disable MD046 -->
```mermaid
flowchart TD
    Start(["🔑 Validation du formulaire"]) --> Lookup{"Compte local ?<br/>(recherche par courriel, sans filtre actif)"}

    Lookup -->|"Compte trouvé, mais désactivé"| Disabled["🚫 'Votre compte a été désactivé.<br/>Merci de contacter un gestionnaire<br/>de l'application.'"]
    Disabled --> ExitForm1(["↩️ Retour au formulaire<br/>— aucun bind LDAP tenté"])

    Lookup -->|"Compte trouvé, actif"| LocalPwd{"Mot de passe<br/>local correct ?"}
    LocalPwd -->|"Oui"| Success(["✅ Connecté → Accueil<br/>(ou Changer mon mot de passe)"])
    LocalPwd -->|"Non"| TryLdap

    Lookup -->|"Aucun compte local"| TryLdap{"Bind LDAP"}

    TryLdap -->|"Rejeté ou introuvable<br/>(LDAP a répondu),<br/>ET aucun compte local"| NoAccount["🔎 'Aucun compte ne correspond à cet<br/>identifiant. Contactez un gestionnaire<br/>de l'application, ou connectez-vous avec<br/>un compte d'entreprise valide.'"]
    NoAccount --> ExitForm2(["↩️ Retour au formulaire"])

    TryLdap -->|"Serveur LDAP INJOIGNABLE<br/>(panne réseau),<br/>ET aucun compte local"| LdapDown["📡 'Impossible de vérifier votre identité<br/>pour le moment (annuaire d'entreprise<br/>indisponible). Réessayez plus tard, ou<br/>contactez un gestionnaire de l'application.'"]
    LdapDown --> ExitForm2b(["↩️ Retour au formulaire"])

    TryLdap -->|"Échec LDAP, quelle qu'en soit la<br/>raison (rejet OU panne),<br/>MAIS un compte local actif existe"| Vague["❓ 'Identifiant ou mot de passe incorrect.'<br/>(message volontairement imprécis,<br/>jamais de mention de l'annuaire)"]
    Vague --> ExitForm3(["↩️ Retour au formulaire"])

    TryLdap -->|"Succès, compte local<br/>déjà connu (actif)"| Success

    TryLdap -->|"Succès, aucun compte local"| Provision["📝 Auto-provisioning<br/>(compte créé INACTIF, rôle ROLE_NONE)"]
    Provision --> Pending["⏳ 'Votre compte a été créé mais n'est<br/>pas encore autorisé. Veuillez contacter<br/>un gestionnaire de l'application.'"]
    Pending --> ExitForm4(["↩️ Retour au formulaire"])
```
<!-- markdownlint-enable MD046 -->

- L'identifiant saisi est **normalisé en minuscules** ; il peut être une adresse courriel ou un identifiant court.
- **Un seul lookup local**, sans filtre sur le statut `actif` — contrairement à avant (voir note de correction ci-dessous), ce qui permet de distinguer explicitement « compte inexistant » et « compte désactivé ».
- **Compte désactivé** : sortie **immédiate**, avant tout test de mot de passe local et **sans jamais tenter de bind LDAP** — évite de consommer une tentative de connexion inutile côté annuaire d'entreprise (risque de verrouillage de compte ou de blocage d'IP côté AD en cas de tentatives répétées).
- **Compte actif** : authentification locale tentée d'abord (hash bcrypt). Un ancien mot de passe stocké dans un format non normalisé est ré-encodé automatiquement à la volée (message « Votre mot de passe a été automatiquement mis à jour »). En cas d'échec du mot de passe local, repli sur l'annuaire LDAP.
- **Authentification LDAP** (repli, ou tentative directe si aucun compte local) : un *bind* est tenté avec les identifiants saisis. En cas de succès, un compte local existant (forcément actif à ce stade) est réutilisé ; sinon un compte est **auto-provisionné** — inactif, rôle `ROLE_NONE`, rattaché au groupe utilisateur « En attente » — voir [Annuaire LDAP local](../developpement/openldap-local.md) pour la configuration de développement. Même en passant par LDAP, le statut `actif` du compte local déjà connu est **revérifié explicitement** avant de considérer la connexion réussie.
- Pour se connecter, un compte doit avoir le rôle `ROLE_UTILISATEUR` (ou un rôle qui en hérite) **et** le statut `actif` : un compte inactif ne peut pas se connecter, quel que soit son mot de passe.
- **Précision du message selon le cas** : le message est **précis** quand on sait déjà qu'aucun compte local n'existe pour cette adresse (« aucun compte ne correspond... ») ou qu'il existe mais est désactivé (« compte désactivé »). Il reste volontairement **imprécis** (« identifiant ou mot de passe incorrect ») uniquement quand un compte local **actif** existe mais qu'aucune des deux méthodes (local, LDAP) ne fonctionne — pour ne jamais révéler si c'est le mot de passe local ou l'annuaire d'entreprise qui est en cause.
- **Panne LDAP (serveur injoignable) distinguée d'un rejet d'identifiants** : si l'annuaire d'entreprise ne répond pas du tout (timeout réseau, 3 s configurés), ce n'est pas la même situation qu'un identifiant explicitement rejeté par LDAP.
  - **Aucun compte local** + panne LDAP → on ne peut **ni confirmer ni infirmer** l'existence d'un compte d'entreprise (le serveur n'a pas répondu) → message honnête : *« Impossible de vérifier votre identité pour le moment (annuaire d'entreprise indisponible). Réessayez plus tard, ou contactez un gestionnaire de l'application. »*
  - **Compte local actif existant** + panne LDAP → reste le message **imprécis** habituel (« identifiant ou mot de passe incorrect ») — un utilisateur purement local qui tape un mauvais mot de passe ne doit **jamais** voir une mention de l'annuaire d'entreprise, qu'il n'utilise peut-être même pas.

### 📋 Récapitulatif de tous les messages de `CustomAuthenticator`

Depuis le correctif ci-dessous, chaque message est affiché par l'un de **2 mécanismes distincts**,
selon qu'il est précis ou volontairement vague (colonne « Canal ») :

- **Flash** (`addFlash`, bandeau `_message.html.twig`, dismissible, place pour un message long) — pour
  tous les messages **précis** (`PreciseAuthenticationException`) : compte désactivé, compte inexistant,
  annuaire d'entreprise indisponible, compte créé en attente d'habilitation.
- **Bloc d'erreur générique** (`error.messageKey`, ligne courte sous le formulaire, inchangé) — pour les
  messages **volontairement imprécis** (« Identifiant ou mot de passe incorrect »), et pour l'erreur de
  configuration (groupe par défaut introuvable, cas admin, pas un cas utilisateur normal).

| # | Compte local | Résultat LDAP | Message affiché | Précis ? | Canal |
| --- | --- | --- | --- | --- | --- |
| 1 | Existe, **désactivé** | *(jamais tenté)* | « Votre compte a été désactivé. Merci de contacter un gestionnaire de l'application. » | ✅ Précis | 🟦 Flash |
| 2 | Existe, **actif** | *(pas nécessaire)* mot de passe local correct | *(pas de message — connexion réussie)* | — | — |
| 3 | Existe, **actif**, mot de passe local correct mais hash ancien format | *(pas nécessaire)* | « Votre mot de passe a été automatiquement mis à jour. » *(flash succès, en plus de la connexion réussie)* | — | 🟦 Flash *(déjà existant)* |
| 4 | Existe, **actif**, mot de passe local faux | Bind réussi, compte local retrouvé | *(pas de message — connexion réussie via LDAP)* | — | — |
| 5 | Existe, **actif**, mot de passe local faux | Identifiants rejetés (`InvalidCredentialsException`) | « Identifiant ou mot de passe incorrect. » | ❓ Imprécis *(volontaire)* | ⬜ Erreur générique |
| 6 | Existe, **actif**, mot de passe local faux | Recherche LDAP vide (bind OK, utilisateur introuvable) | « Identifiant ou mot de passe incorrect. » | ❓ Imprécis *(volontaire)* | ⬜ Erreur générique |
| 7 | Existe, **actif**, mot de passe local faux | Serveur LDAP injoignable (panne) | « Identifiant ou mot de passe incorrect. » | ❓ Imprécis *(volontaire)* | ⬜ Erreur générique |
| 8 | **Inexistant** | Bind LDAP réussi, utilisateur LDAP retrouvé et déjà connu en base, **désactivé** | « Votre compte a été désactivé. Merci de contacter un gestionnaire de l'application. » | ✅ Précis | 🟦 Flash |
| 9 | **Inexistant** | Bind LDAP réussi, utilisateur LDAP retrouvé et déjà connu en base, **actif** | *(pas de message — connexion réussie via LDAP)* | — | — |
| 10 | **Inexistant** | Bind LDAP réussi, utilisateur LDAP **jamais vu** → auto-provisioning (compte créé inactif) | « Votre compte a été créé mais n'est pas encore autorisé. Veuillez contacter un gestionnaire de l'application. » | ✅ Précis | 🟦 Flash |
| 11 | **Inexistant** | Identifiants rejetés (`InvalidCredentialsException`) | « Aucun compte ne correspond à cet identifiant. Contactez un gestionnaire de l'application, ou connectez-vous avec un compte d'entreprise valide. » | ✅ Précis | 🟦 Flash |
| 12 | **Inexistant** | Recherche LDAP vide (bind OK, utilisateur introuvable) | « Aucun compte ne correspond à cet identifiant. Contactez un gestionnaire de l'application, ou connectez-vous avec un compte d'entreprise valide. » | ✅ Précis | 🟦 Flash |
| 13 | **Inexistant** | Serveur LDAP injoignable (panne) | « Impossible de vérifier votre identité pour le moment (annuaire d'entreprise indisponible). Réessayez plus tard, ou contactez un gestionnaire de l'application. » | ⚠️ Honnête *(ni confirme ni infirme)* | 🟦 Flash |
| 14 | *(indifférent)* | Auto-provisioning impossible : groupe par défaut « Utilisateur en attente » introuvable en base | « Le groupe par défaut "Utilisateur en attente" est introuvable. » | 🔧 Erreur de configuration, pas un cas utilisateur normal | ⬜ Erreur générique |

!!! note "✅ Correction — uniformisation des messages (préfixe de debug + apostrophes)"
    Repéré en vérifiant l'exhaustivité du tableau ci-dessus, 2 incohérences résiduelles (présentes avant ce chantier, pas introduites par lui) :

    - le message imprécis de la ligne 5 portait un préfixe technique `[InvalidCredentialsException]`, visible par l'utilisateur final, absent des lignes 6 et 7 qui affichent pourtant le même message — retiré, les 3 lignes affichent désormais exactement le même texte ;
    - le message « Votre compte a été créé mais... » (ligne 10) utilisait des apostrophes typographiques (`'`), alors que tous les autres messages du fichier utilisent l'apostrophe droite (`'`) — uniformisé.

!!! note "✅ Correction — « administrateur local » remplacé par « gestionnaire de l'application »"
    3 des 4 messages précis invitaient à contacter un « administrateur local », terme qui ne correspond à aucun rôle réel de l'application — confirmé en relisant `UtilisateurCrudController` : c'est `ROLE_GESTIONNAIRE` (pas un rôle « administrateur ») qui permet d'activer un compte et de lui attribuer des rôles. Les 4 messages précis utilisent désormais tous « contacter un gestionnaire de l'application », cohérent avec le message « compte désactivé » qui employait déjà ce terme.

!!! note "✅ Correction (02/12/2026, suite) — messages précis basculés sur addFlash()"
    Jusqu'ici, **tous** les messages (précis comme imprécis) partageaient le même mécanisme d'affichage :
    `AuthenticationUtils::getLastAuthenticationError()` → `error.messageKey` → une seule ligne sous le
    formulaire (`<output class="label alert">`), sans mise en forme ni retour à la ligne. Adapté à un
    message court et volontairement vague, mais à l'étroit pour les messages précis (plus longs,
    explicatifs, avec une vraie marche à suivre pour l'utilisateur).

    Corrigé : nouvelle sous-classe marqueur `App\Security\PreciseAuthenticationException` (étend
    `CustomUserMessageAuthenticationException`), levée par `CustomAuthenticator::authenticate()` pour les
    5 messages précis (lignes 1, 8, 10, 11, 12, 13 du tableau ci-dessus — la ligne 10 inclus).
    `CustomAuthenticator::onAuthenticationFailure()` distingue désormais ce type via `instanceof` et
    route :

    - un message précis vers `$session->getFlashBag()->add('notice', ['type' => 'warning', 'message' => ...])`
      — même mécanisme `_message.html.twig` que les autres pages de l'application (callout dismissible,
      coloré, pas de limite de longueur pratique) ;
    - un message imprécis (ou l'erreur de configuration) reste sur le mécanisme `error.messageKey`
      existant, **inchangé**.

    `templates/auth/login.html.twig` inclut désormais `_message.html.twig` (même emplacement que sur les
    autres pages : juste après le fil d'Ariane, avant `<main>`) — aucun nouvel import JS nécessaire, le
    bootstrap Foundation déjà chargé par `login.js` gère nativement le bouton de fermeture
    (`data-closable`).

!!! note "✅ Correction — domaine de repli configurable"
    Le domaine de repli n'est **plus codé en dur** dans `CustomAuthenticator` : il est désormais **injecté par configuration** via la variable d'environnement `LDAP_UPN_SUFFIX` (valeur de démonstration `@ma-moulinette.fr`, à surcharger dans `.env.local` sur une instance réelle). Chaque instance paramètre ainsi son propre domaine, sans valeur d'entreprise inscrite dans le code.

!!! note "✅ Correction (02/12/2026) — compte local désactivé : message précis, plus de tentative LDAP inutile"
    Avant ce correctif, la recherche du compte local (`courriel` + `actif = true`) échouait **silencieusement** si le compte existait mais était inactif — le flux partait alors directement en tentative LDAP, **comme si le compte n'existait pas**. Pour un compte purement local (jamais présent dans l'annuaire) et inactif, l'échec du bind LDAP renvoyait le message générique « identifiant ou mot de passe incorrect », sans jamais indiquer qu'un compte existait réellement mais était désactivé — trouvé en relisant le code.

    Corrigé : le statut du compte est vérifié **avant** toute tentative (locale ou LDAP). Un compte désactivé affiche désormais directement le message « Votre compte a été désactivé. Merci de contacter un gestionnaire de l'application. » et ne déclenche **plus aucun bind LDAP** — ce qui limite aussi le risque de verrouillage du compte d'entreprise ou de blocage d'IP côté annuaire en cas de tentatives répétées sur un compte qu'on sait déjà désactivé.

    Au passage, le cas « aucun compte local pour cette adresse » bénéficie aussi d'un message plus précis quand l'authentification LDAP échoue ou ne trouve personne (« Aucun compte ne correspond à cet identifiant... »), au lieu du même message générique que pour un compte actif dont le mot de passe est simplement incorrect.

!!! note "✅ Correction (02/12/2026, suite) — panne LDAP distinguée d'un rejet d'identifiants"
    Constaté en testant le correctif ci-dessus en conditions réelles : **toute** panne du serveur LDAP (timeout réseau) renvoyait le même message générique « Impossible de se connecter à l'annuaire d'entreprise », y compris pour un utilisateur purement local ayant simplement tapé un mauvais mot de passe — ce qui l'exposait, à tort, à un message mentionnant une infrastructure qu'il n'utilise peut-être même pas, et masquait le véritable problème architectural : une panne LDAP ne veut pas dire la même chose selon qu'un compte local existe ou non.

    Corrigé : la panne LDAP est maintenant traitée comme un 3ᵉ cas distinct d'un rejet d'identifiants (`InvalidCredentialsException`) :

    - compte local actif existant → message imprécis habituel, jamais de mention de l'annuaire ;
    - aucun compte local → nouveau message honnête reconnaissant qu'on n'a pas pu vérifier (plutôt que d'affirmer à tort « aucun compte » alors que le serveur n'a simplement pas répondu).

!!! note "🔐 Double authentification (MFA), optionnelle"
    Chaque utilisateur peut activer lui-même une double authentification (TOTP) sur ce firewall, sans que ce soit imposé — voir [Double authentification (MFA)](mfa.md).

## 4️⃣ 🔒 Protection contre le brute-force

Le firewall applique un **throttling** de connexion : 3 tentatives par tranche de 15 minutes — voir [Gestion de la sécurité](../developpement/securite.md#-firewalls).

## 5️⃣ ➡️ Après connexion

| Situation | Page ouverte |
| --- | --- |
| Compte normal | [🏠 Accueil](../application/accueil.md) |
| Compte avec `reset_password` actif (ex. `admin` par défaut) | [🔒 Changer mon mot de passe](mise_a_jour_du_mot_de_passe.md), puis Accueil après validation |

-**-- FIN --**-

[Retour au menu principal](/index.html)
