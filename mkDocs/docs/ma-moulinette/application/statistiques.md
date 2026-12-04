# 📊 Statistiques

« Statistiques » regroupe en réalité **5 pages distinctes**, pas une seule : un sélecteur et 4 sous-pages spécialisées. Aucune n'exige de rôle spécifique en consultation (`ROLE_UTILISATEUR` suffit) — seule l'action de recalcul (« Relancer l'analyse ») exige `ROLE_INTERNAL`.

## 🗺️ Cartographie

<!-- markdownlint-disable MD046 -->
```mermaid
flowchart TD
    Admin["🛠️ Back-office EasyAdmin<br/>menu 'Application'"] -->|"Dashboard"| Dash[🧭 Dashboard technique]
    Admin -->|"Ma-Moulinette"| MaMoulinette[📈 Ma-Moulinette]
    Admin -->|"Activité utilisateur"| Util[👤 Statistiques utilisateur]
    Admin -->|"Projets"| Proj[📁 Statistiques projet]
    Index["📋 /statistiques<br/>page sélecteur, 4 cartes"] -.->|non lié depuis le menu admin| Dash
    Index -.-> MaMoulinette
    Index -.-> Util
    Index -.-> Proj
    Util -->|ROLE_INTERNAL| Batch[⚙️ Relancer l'analyse UserAgent]
```
<!-- markdownlint-enable MD046 -->

!!! note "✅ Confusion de nom avec la page Activité corrigée"
    L'entrée de menu EasyAdmin s'appelait **« Activité »** tout court et pointait vers `/statistiques/utilisateur` (statistiques de navigation des utilisateurs de l'application) — un nom identique à celui de la page [Activité](activite.md), qui suit elle les analyses SonarQube (deux fonctionnalités homonymes mais totalement distinctes). Renommée **« Activité utilisateur »** dans `DashboardController::configureMenuItems()` pour lever l'ambiguïté ; la page [Activité](activite.md) (côté SonarQube) garde son nom, elle n'est de toute façon pas liée depuis ce menu.

## 🧭 Dashboard (technique)

Versions PHP/Symfony/PostgreSQL, mémoire utilisée, nombre de tables du schéma, statistiques `pg_stat_activity`/`pg_stat_statements` (si les extensions PostgreSQL correspondantes sont installées), statistiques de code et de couverture de tests (générées par une commande dédiée, `var/admin-stats.json` — un message invite à la relancer si absente).

!!! note "✅ Comptage des tables corrigé"
    La requête de comptage des tables (`SELECT count(*) FROM ma_moulinette.pg_catalog.pg_tables ...`) faisait une référence à 3 parties (base.schéma.table) que PostgreSQL ne supporte pas — `pg_catalog` est un schéma système, jamais imbriqué sous le schéma applicatif `ma_moulinette`. La page renvoyait une erreur 500. Corrigé en interrogeant directement `pg_catalog.pg_tables` (accessible depuis n'importe quel schéma courant).

## 📈 Ma-Moulinette

Compteurs globaux : utilisateurs, projets, profils, règles actives, entrées d'historique, total bugs/vulnérabilités/mauvaises pratiques sur l'ensemble du parc. Deux graphiques (anomalies par type, volumétrie du référentiel).

## 📁 Statistiques projet

Un tableau (23 colonnes, tri/recherche/pagination 100% côté navigateur) : une ligne par projet, dernière synthèse connue dans `historique` — version, socle d'entreprise, Quality Gate, les 8 notes A-E, volumétrie, anomalies, couverture.

!!! note "✅ Couleurs des badges normalisées (30/10/2026)"
    Les badges de note A-E (`.note-A`..`.note-E`/`.note-na`), de Quality Gate (`.qg-ok`/`.qg-ko`/`.qg-na`) et le texte des compteurs de violations dépassant un seuil (`.num-warn`) utilisaient les couleurs **par défaut de Foundation**, jamais alignées sur la palette du reste de l'application — recolorés sur `#077e07`/`#a3c50b`/`#edbf05`/`#ed7d20`/`#d4333f` pour les notes (pairage noir/blanc du texte corrigé au passage sur D, auparavant en blanc sur un fond devenu trop clair), `#e0e0e0`/`#5f5e5e` pour l'état « non disponible » (aligné sur `.note-gris` du reste de l'application) et `#bf0815` pour `.num-warn` (aligné sur `.couleur-rouge`, même rôle texte-sur-fond-clair). La Quality Gate n'a pas d'équivalent « orange » : seulement 3 états réels (OK/ERROR/absent), pas de palier intermédiaire.

!!! note "✅ Colonne « Socle » ajoutée (03/12/2026)"
    Juste après la colonne Version : version simplifiée du socle d'entreprise (Dependency-Check,
    `dc_scan.parent_label`/`parent_version` — étiquette `-RELEASE`/`.RELEASE` retirée, cf.
    `SocleVersionParser`) + une pastille carrée de couleur pastel par type d'archétype (tooltip sur
    la pastille : version brute, non simplifiée). Couleur assignée par fréquence décroissante du
    socle parmi les projets affichés (`StatistiqueController::buildSocleAffichage()`) ; une légende
    (pastille + nom de l'archétype) est affichée au-dessus du tableau, sur 2 colonnes en largeur
    moyenne (empilées en petit écran), limitée aux **8 socles les plus fréquents** — au-delà, la
    pastille reste grise neutre, sans entrée de légende dédiée. Un projet sans scan Dependency-Check
    (ou sans socle déclaré, application standalone) affiche un simple tiret.

## 👤 Statistiques utilisateur

Basée sur le suivi anonymisé de navigation (`user_agent_analysis`, alimentée par un pipeline événement → analyse — voir ci-dessous), **pas** sur une hypothétique table « events ».
Filtre par période (jour/semaine/mois). Contenu : nombre de comptes / comptes actifs, durée moyenne de session, nombre de sessions uniques, répartition OS/navigateurs/appareils, pages vues, répartition par durée de session.

### 🧭 Chemin de fer de la page

<!-- markdownlint-disable MD046 -->
```text
Page Statistiques utilisateur
│
├── 🧵 Fil d'Ariane : Accueil › Statistiques › Utilisateur
├── 🔔 Zone de messages (flash serveur uniquement)
├── 🔘 Filtre de période (jour / semaine / mois, sélecteur de semaine/mois selon le cas)
│
├── 🔢 Comptes disponibles / comptes actifs + badge « Adhésion » (couleur selon le taux)
├── 🗺️ Répartition OS / navigateurs / appareils (par période)
├── 📄 Pages vues uniques (par période)
│
├── ⏱️ Session de travail unique (nombre de sessions uniques — sur tout l'historique)
├── ⏱️ Suivi de la durée de travail moyenne (par période)
│
├── ⏱️ Session de travail globale (catégories courte/moyenne/longue — par période, corrigé)
└── ⏱️ Session de travail (durée par catégorie — par période, corrigé)
```
<!-- markdownlint-enable MD046 -->

!!! note "✅ Le code couleur du taux d'adhésion a été corrigé"
    Le taux d'adhésion (actifs/disponibles) est une fraction ≤ 1, mais le code couleur du template comparait cette fraction à des seuils pensés pour un pourcentage (0-100 au lieu de 0-1) — la couleur « faible adhésion » (rouge) était donc affichée quasiment tout le temps, quel que soit le taux réel (le pourcentage affiché en texte, lui, était correct). Corrigé pour comparer la fraction à `0.25`/`0.50`/`0.75`.

!!! note "✅ Les blocs « Session de travail » respectent désormais la période sélectionnée"
    Les 2 blocs de répartition par catégorie de durée (« Session de travail globale » et « Session de travail ») étaient **toujours calculés sur la journée en cours** (`WHERE created_at::date = CURRENT_DATE` codé en dur côté SQL), indépendamment du filtre de période choisi à l'écran — seul le bloc « Suivi de la durée de travail » respectait réellement la période sélectionnée.
    Corrigé en propageant `[$start, $end]` (déjà calculés pour les autres blocs) jusqu'aux deux requêtes SQL concernées.
    Les blocs « Session de travail unique » (nombre de sessions) et la moyenne de durée de session (`avg_session_duration`) restent, eux, calculés sur l'ensemble de l'historique, sans filtre de période — comportement distinct, non couvert par ce correctif.

### Pipeline de collecte

<!-- markdownlint-disable MD046 -->
```mermaid
flowchart LR
    Nav[Navigation utilisateur] -->|tracking| Evt[(user_agent_event<br/>PENDING)]
    Accueil["Page Accueil<br/>à chaque visite"] --> Batch[UserAgentAnalysisService::runBatch]
    Projet["Page Projet<br/>à chaque visite"] --> Batch
    Btn["Relancer l'analyse<br/>ROLE_INTERNAL"] --> Batch
    Evt --> Batch
    Batch -->|DeviceDetector| Ana[(user_agent_analysis)]
    Ana --> Util
```
<!-- markdownlint-enable MD046 -->

!!! note "✅ Trois points de déclenchement automatiques, un seul réglage de taille de lot"
    `runBatch()` est appelé depuis **3 endroits** : à chaque visite de la page [Accueil](accueil.md) et de la page [Projet](projet.md) (taille de lot définie par `USER_AGENT_BATCH_AUTOMATIQUE`, `0` désactive le batch sur ces deux pages), et depuis le bouton « Relancer l'analyse » de cette page (taille définie par `USER_AGENT_BATCH_MANUEL`). Sur Accueil, l'échec éventuel du batch est uniquement journalisé (`[Accueil] ❌ ...`), sans message affiché à l'utilisateur — ce traitement est invisible pour lui, un message d'erreur serait hors de propos sur la page la plus visitée de l'application.

!!! note "✅ Réclamation protégée contre les appels concurrents (25/10/2026)"
    Avec 3 points de déclenchement automatiques, deux requêtes simultanées (deux visiteurs ouvrant Accueil et Projet au même instant) pouvaient auparavant sélectionner et traiter **le même événement en double** : la sélection des événements « PENDING » et leur passage en « PROCESSING » étaient deux requêtes SQL séparées, sans verrouillage entre les deux.
    `UserAgentEventRepository::claimPendingEvents()` réclame désormais le lot en une transaction courte avec `SELECT ... FOR UPDATE SKIP LOCKED` (PostgreSQL ≥ 9.5) : chaque appel verrouille uniquement les lignes qu'il traite et ignore celles déjà verrouillées par un appel concurrent, sans attendre. Même principe que les files de traitement [Dependency-Check](../dependency-check/pages.md) et ZAP (`DcProcessingQueueRepository`/`ZapProcessingQueueRepository::claimNextBatch()`).

## ⚠️ Messages remontés (Statistiques utilisateur)

Flash serveur uniquement (`StatistiqueUtilisateurController::statistiques()`) — un seul message générique, répété pour chaque étape susceptible d'échouer (comptage disponibles/actifs, OS, navigateur, device, pages vues, durée par période, moyenne, sessions uniques, catégories).

| Sévérité | Déclencheur | Message |
| --- | --- | --- |
| `error` | N'importe laquelle des requêtes de statistiques échoue (code ≠ 200) | Les données n'ont pas été correctement récupérées ({code}). |

## 📚 Pour aller plus loin

- [Activité](activite.md) : suivi des analyses SonarQube (à ne pas confondre avec les statistiques d'utilisation ci-dessus).
- [Gestion de la sécurité](../developpement/securite.md) : `ROLE_INTERNAL`.

-**-- FIN --**-

[Retour au menu principal](/index.html)
