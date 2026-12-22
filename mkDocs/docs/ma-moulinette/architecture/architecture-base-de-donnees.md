# 🗄️ Architecture — base de données

Depuis la v2.0.0, Ma-Moulinette utilise **une seule base PostgreSQL 18**, dans un schéma unique `ma_moulinette`. Les deux bases SQLite historiques (`data.db` et `temp.db`) ont été décommissionnées.

!!! note "🪶 SQLite décommissionné"
    Jusqu'en v1.6.0, l'application utilisait deux bases SQLite distinctes (`data.db` pour les données de collecte, `temp.db` pour les calculs intermédiaires de répartition).
    La migration vers PostgreSQL a fusionné les deux dans un schéma unique. L'historique détaillé de cette migration est dans `CHANGELOG.md` ; les scripts SQL de l'époque SQLite ne sont plus maintenus.

## 1️⃣ 📊 Vue d'ensemble chiffrée

Décompte réel des objets déclarés dans `migrations/POSTGRESQL/` (un fichier SQL = une définition, comptage exhaustif, pas une estimation) :

| Type d'objet | Nombre | Source |
| --- | :---: | --- |
| Tables | 64 (63 *logged* + 1 *UNLOGGED*, voir ci-dessous) | `20_tables/*.sql` |
| Vues | 5 | `30_views/*.sql` |
| Index | 178 | `40_indexes/indexes.sql` |
| Fonctions PL/pgSQL | 2 (`purge_batch_profiling`, `get_pg_stat_activity`) | `50_functions/*.sql` |
| Commentaires (`COMMENT ON`) | 1009 | `60_comments/comments.sql` |
| Contraintes (`ADD CONSTRAINT`, dont clés étrangères) | 65 | `70_constraints/constraints.sql` |
| Séquences explicites | 0 (colonnes `GENERATED ... AS IDENTITY`, séquences implicites) | — |
| Triggers | 0 | — |

!!! note "🔄 Relevé du 14/12/2026"

[Tables par domaine](#5️⃣--tables-par-domaine) : 64 tables, dont 5 pour DependencyCheck, 4 (+ `owasp_dast`) pour ZAP, 5 pour npm audit et 3 pour Semgrep (les 4 scanners de sécurité du parc), 1 pour la supervision des traitements planifiés (`cron_supervision`), 1 pour les codes applicatifs (`code_application`, tag métier `app:sonar:update-tags`), le reste pour la collecte SonarQube et les fonctionnalités applicatives (activité, batch, back-office…). Le schéma PostgreSQL est volontairement **non relationnel** : la plupart des relations sont gérées par l'application via des clés naturelles (`maven_key`, `groupe_id`, tags JSON) et non par des contraintes SQL `FOREIGN KEY`.\

> Pourquoi ⁉️ c'est un biais noSQL et une organisation déjà implémenté par SonarQube, que j'assume entièrement.

## 2️⃣ 📂 Organisation des scripts de migration

Le schéma est défini par des scripts SQL bruts dans `migrations/POSTGRESQL/`, organisés par type d'objet et exécutés dans un ordre précis (voir `99_master_install.sql`) :

| Dossier | Contenu | Ordre |
| --- | --- | :---: |
| `00_init/` | Drop/création rôle, base, extensions (`pg_stat_statements`), search path | 1 |
| `10_schema/` | Création du schéma `ma_moulinette` | 2 |
| `20_tables/` | 64 tables (un fichier par table) | 3 |
| `30_views/` | 5 vues (statistiques `batch_profiling`) | 4 |
| `40_indexes/` | Les indexes | 5 |
| `50_functions/` | Fonctions PL/pgSQL (ex. purge `batch_profiling`) | 6 |
| `60_comments/` | Commentaires SQL sur tables/colonnes | 7 |
| `70_constraints/` | Contraintes (clés étrangères, uniques) | 8 |
| `80_grants/` | Droits d'accès par rôle | 9 |
| `90_fixtures/` | Données de référence (admin, OWASP, groupes par défaut) | 10 |
| `95_e2e/` | Jeu de données dédié aux tests E2E | — |
| `updates/` | Scripts d'évolution ponctuels hors création initiale | — |

Installation complète (nouvel environnement) :

```bash
psql -U postgres -v ON_ERROR_STOP=1 -f 99_master_install.sql
```

!!! caution "⚠️ Deux mécanismes de migration coexistent"
    `doctrine/doctrine-migrations-bundle` est présent dans `composer.json` et configuré (`config/packages/doctrine_migrations.yaml`, namespace `Migrations` → `migrations/`), mais **le dossier ne contient aucune classe de migration PHP** : le schéma réel est piloté par les scripts SQL ci-dessus, complétés en développement par `php bin/console doctrine:schema:update --force` pour resynchroniser rapidement le mapping Doctrine (`#[ORM\Column(name: ...)]`) sur la base. En cas d'erreur `Undefined column` après un changement d'entité, comparer d'abord le `name:` de la colonne au script `20_tables/<table>.sql` correspondant — un décalage entre les deux est la cause la plus fréquente.

## 3️⃣ 🧊 Tables logged vs tables UNLOGGED

PostgreSQL propose un mode `UNLOGGED` pour les tables : les écritures ne passent pas par le WAL (journal de transactions), ce qui les rend plus rapides mais **non répliquées** et **non garanties après un crash ou un arrêt non propre du serveur** — leur contenu est alors automatiquement vidé (`TRUNCATE` implicite) au redémarrage.
C'est un mécanisme PostgreSQL natif (`CREATE UNLOGGED TABLE`), différent d'une table `TEMPORARY` (qui, elle, est propre à une session/connexion et disparaît à sa fermeture).

Dans `migrations/POSTGRESQL/`, une seule table utilise ce mécanisme aujourd'hui :

| Table | Mode | Rôle |
| --- | --- | --- |
| `repartition_temp` | `UNLOGGED` | Tampon de collecte détaillée pour [Répartition par module](../application/repartition_details.md) — un volume élevé de lignes écrites/purgées à chaque cycle, sans besoin de durabilité (les données utiles sont réécrites dans `repartition` une fois l'analyse terminée) |

Toutes les autres tables du schéma (y compris `repartition`, la table finale versionnée) sont des tables **`logged`** classiques, avec garantie de durabilité standard.

## 4️⃣ 🔗 Convention relationnelle

La grande majorité des tables **ne sont pas reliées par clé étrangère SQL** : les relations se font par clé naturelle au niveau applicatif (`maven_key`, `groupe_id`, tags JSON). Les contraintes `FOREIGN KEY` réellement déclarées (`70_constraints/constraints.sql`) concernent les 4 scanners de sécurité (DependencyCheck, ZAP, npm audit, Semgrep) et deux relations `batch`/`actuator` ponctuelles.

<!-- markdownlint-disable MD046 -->
```mermaid
flowchart LR
    U[👤 utilisateur<br/>groupe_utilisateur, groupe_id<br/>liste_groupe_fonctionnel: JSON]
    GU[👥 groupe_utilisateur<br/>groupe_id]
    GF[🏷️ groupe_fonctionnel]
    P[💼 portefeuille<br/>groupe_fonctionnel, liste: JSON]
    LP[📦 liste_projet<br/>maven_key, tags: JSON]

    U -.->|groupe_id référencé par valeur| GU
    U -.->|préfixes de tags| GF
    P -.->|préfixe de tag| GF
    P -.->|liste de maven_key| LP
```
<!-- markdownlint-enable MD046 -->

Les flèches en pointillés indiquent une **référence par valeur** (chaîne stockée, comparée par `LIKE prefix%` ou recherche dans un tableau JSON), pas une contrainte `FOREIGN KEY` — l'intégrité référentielle de ce périmètre est garantie côté applicatif (services/repository), pas par PostgreSQL.

À l'inverse, les domaines **DependencyCheck**, **ZAP (DAST)**, **npm audit** et **Semgrep** sont des modèles relationnels classiques avec clés étrangères réelles :

<!-- markdownlint-disable MD046 -->
```mermaid
erDiagram
    dc_processing_queue ||--o{ dc_scan : "ingéré vers"
    dc_scan ||--o{ dc_finding : "a"
    dc_dependency ||--o{ dc_finding : "concernée par"
    dc_cve ||--o{ dc_finding : "référencée par"

    dc_processing_queue {
        bigint id PK
        string ulid
        string status
        bytea payload_gzip
        string payload_sha256
    }
    dc_scan {
        bigint id PK
        bigint queue_id FK
        string maven_key
        string project_group
        string project_artifact
        string project_version
        bool is_latest_overall
        bool is_latest_release
    }
    dc_dependency {
        bigint id PK
        char sha1
        string file_name
        string license
    }
    dc_cve {
        bigint id PK
        string cve_id
        string severity
    }
    dc_finding {
        bigint id PK
        bigint scan_id FK
        bigint dependency_id FK
        bigint cve_id FK
        string severity_at_scan
    }
```
<!-- markdownlint-enable MD046 -->

Même principe côté **ZAP (DAST)** — `owasp_dast` rattache un scan à sa classification par catégorie OWASP (2017/2021), sur le même modèle que `hotspot_owasp` pour l'analyse statique :

<!-- markdownlint-disable MD046 -->
```mermaid
erDiagram
    zap_processing_queue ||--o{ zap_scan : "ingéré vers"
    zap_scan ||--o{ zap_finding : "a"
    zap_rule ||--o{ zap_finding : "référencée par"
    zap_scan ||--o{ owasp_dast : "classifié par"

    zap_processing_queue {
        bigint id PK
        string ulid
        string status
        bytea payload_gz
        string payload_sha256
    }
    zap_scan {
        bigint id PK
        bigint queue_id FK
        string maven_key
        string project_version
        string target_url
        timestamptz generated_at
        int alert_count_total
    }
    zap_rule {
        bigint id PK
        string pluginid
        string alert_ref
        string name
        int cweid
        int wascid
    }
    zap_finding {
        bigint id PK
        bigint scan_id FK
        bigint rule_id FK
        int instance_count
        jsonb tags
    }
    owasp_dast {
        bigint id PK
        bigint scan_id FK
        int referential_owasp
        string maven_key
    }
```
<!-- markdownlint-enable MD046 -->

<!-- markdownlint-disable MD046 -->
```mermaid
erDiagram
    npm_processing_queue ||--o{ npm_scan : "ingéré vers"
    npm_scan ||--o{ npm_finding : "a"
    npm_dependency ||--o{ npm_finding : "concernée par"
    npm_vulnerability ||--o{ npm_finding : "référencée par"

    npm_processing_queue {
        bigint id PK
        string ulid
        string status
        bytea payload_gz
        string payload_sha256
        string project_group
        string project_artifact
        string project_version
    }
    npm_scan {
        bigint id PK
        bigint queue_id FK
        string project_group
        string project_artifact
        string project_version
        timestamptz scan_date
        int vuln_count_total
        int dep_count_prod
        int dep_count_dev
    }
    npm_dependency {
        bigint id PK
        string name
    }
    npm_vulnerability {
        bigint id PK
        string advisory_id
        string severity
        jsonb cwes
    }
    npm_finding {
        bigint id PK
        bigint scan_id FK
        bigint dependency_id FK
        bigint vulnerability_id FK
        string severity_at_scan
        string range
        string installed_version
        boolean is_direct
        boolean is_prod
    }
```
<!-- markdownlint-enable MD046 -->

Semgrep n'a pas de queue d'ingestion (pipeline **manuel** : une personne dépose son rapport à la main via `/semgrep/importer`, pas de jeton CI) — seulement un référentiel de règles et une jointure **binaire** scan x règle (pas de dimension `dependency` : un finding Semgrep est un emplacement de code) :

<!-- markdownlint-disable MD046 -->
```mermaid
erDiagram
    semgrep_rule ||--o{ semgrep_finding : "référencée par"
    semgrep_scan ||--o{ semgrep_finding : "a"

    semgrep_rule {
        bigint id PK
        string rule_reference
        string rule_family
        string rule_severity
        string check_id
    }
    semgrep_scan {
        bigint id PK
        string project_group
        string project_artifact
        string project_version
        timestamptz scan_date
        int nb_findings_total
        int nb_rules_errored
    }
    semgrep_finding {
        bigint id PK
        bigint scan_id FK
        bigint rule_id FK
        string severity_at_scan
        boolean is_false_positive
        string resolution_reason
        string marked_by
    }
```
<!-- markdownlint-enable MD046 -->

## 5️⃣ 📋 Tables par domaine

### 🔐 Identité et sécurité

| Table | Rôle |
| --- | --- |
| `utilisateur` | Comptes (local + provisioning LDAP), rôles, préférences JSON |
| `groupe_utilisateur` | Groupes d'accès (ADMIN, CONSULTATION, COLLECTE, GESTIONNAIRE…) |
| `groupe_fonctionnel` | Périmètres fonctionnels (préfixes de tags projet) |
| `user_role_log` | Journal des changements de rôle |

### 💼 Portefeuille et projets

| Table | Rôle |
| --- | --- |
| `portefeuille` | Regroupement de projets par groupe fonctionnel |
| `portefeuille_historique` | Historique des modifications de portefeuille |
| `liste_projet` | Référentiel des projets SonarQube (clé maven, tags, visibilité) |
| `information_projet` | Métadonnées projet (dernière analyse, langage…) |

### 📊 Collecte SonarQube

| Table | Rôle |
| --- | --- |
| `historique` | Série temporelle des indicateurs par version de projet |
| `anomalie`, `anomalie_details` | Bugs/vulnérabilités/code smells, détail par sévérité |
| `hotspots`, `hotspot_details`, `hotspot_owasp` | Hotspots de sécurité, classification OWASP |
| `owasp`, `owasp_top10` | Référentiel OWASP (2017/2021) et rattachement par projet |
| `owasp_details` | Détail des vulnérabilités OWASP classées (une ligne par vulnérabilité et par référentiel) — snapshot réécrit à chaque collecte comme `owasp`. Alimente le tableau des 10 vulnérabilités les plus critiques de la page [OWASP](../application/owasp.md). |
| `mesures` | Mesures brutes (couverture, duplication, complexité…) |
| `no_sonar` | Occurrences `//NOSONAR` |
| `todo` | Occurrences `TODO`/`FIXME` |
| `profiles`, `profiles_historique` | Profils qualité SonarQube suivis |
| `properties` | Propriétés de configuration par projet |
| `repartition` | Répartition des indicateurs par module (frontend/backend/autre), résultat final versionné [🧊 Tables simples vs `UNLOGGED`](#3️⃣--tables-logged-vs-tables-unlogged) |
| `clean_code` | Indicateurs Clean Code (nouveau modèle SonarQube) |
| `rci` | Détail par module (frontend/backend/autre/inconnu) du RCI (Risk Criticality Index, plugin `sonar-rci`) — snapshot courant, une ligne par projet. |
| `eco_conception` | Empreinte Écologique (plugins SonarQube Creedengo `creedengo-java/javascript/php/python`, activable via `CREEDENGO_ENABLED`) — snapshot courant, une ligne par `maven_key`. |
| `accessibility` | Accessibilité (tag SonarQube `accessibility`, langages css/web/javascript/typescript) — snapshot courant, une ligne par `maven_key`, note A-E globale + détail par langage. |

### 📈 Activité SonarQube

| Table | Rôle |
| --- | --- |
| `activity` | Activité de collecte en cours |
| `activity_historique` | Historique des collectes Activity |
| `activity_batch_report` | Rapport de collecte batch Activity |

### ⚙️ Traitement et batch

| Table | Rôle |
| --- | --- |
| `batch` | Configuration des traitements automatiques/manuels |
| `batch_traitement` | Instance de traitement (identifiant ULID) |
| `batch_execution`, `batch_execution_journal` | Exécutions et journal détaillé |
| `batch_profiling` | Mesures de performance des batchs (vues `30_views/`) |

### 🕰️ Supervision des traitements planifiés

| Table | Rôle |
| --- | --- |
| `cron_supervision` | État actif/inactif des 12 commandes planifiées via Supercronic (`docker/etc/cron/ma-moulinette`) — une ligne par commande, absence de ligne = actif par défaut. Voir [Supervision Cron](../back-office/supervision-cron.md). |

### 🏷️ Codes applicatifs

| Table | Rôle |
| --- | --- |
| `code_application` | Code applicatif (« code APP ») par projet, saisi depuis `/admin/codes-applicatifs` et poussé comme tag métier par `app:sonar:update-tags` — une ligne par projet ayant un code renseigné, pas de FK vers `liste_projet` (vidée/réinsérée à chaque rafraîchissement SonarQube). Voir [Codes applicatifs](../back-office/codes-applicatifs.md). |

### 🛡️ DependencyCheck (OWASP)

| Table | Rôle |
| --- | --- |
| `dc_processing_queue` | File d'ingestion des rapports uploadés par la CI |
| `dc_scan` | Un scan = un couple projet/version analysé |
| `dc_dependency` | Référentiel dédupliqué des dépendances (par sha1) |
| `dc_cve` | Référentiel des CVE |
| `dc_finding` | Association scan × dépendance × CVE |

### 🕷️ ZAP (DAST)

| Table | Rôle |
| --- | --- |
| `zap_processing_queue` | File d'ingestion des rapports ZAP uploadés par la CI (`POST /api/secure/zap/upload`) |
| `zap_scan` | Un scan = un rapport ZAP pour (maven_key, project_version, target_url, generated_at) |
| `zap_rule` | Référentiel dédupliqué des règles ZAP déclenchées (par pluginid + alert_ref) |
| `zap_finding` | Association scan × règle, avec instances et tags OWASP bruts (JSONB) |
| `owasp_dast` | Classification d'un scan par catégorie OWASP (2017/2021), construite à partir des tags `OWASP_<année>_AXX` des findings — vide si aucun tag présent dans le rapport source |

### 📦 npm audit

| Table | Rôle |
| --- | --- |
| `npm_processing_queue` | File d'ingestion des rapports npm audit uploadés par la CI (`POST /api/secure/npm-audit/upload`) — enveloppe jusqu'à 3 rapports bruts (`full`/`prodOnly`/`installed`) |
| `npm_scan` | Un scan = un rapport npm audit pour (project_group, project_artifact, project_version, scan_date) |
| `npm_dependency` | Référentiel dédupliqué des paquets npm (par `name` — pas de sha1, un paquet npm n'a pas de fichier binaire unique) |
| `npm_vulnerability` | Référentiel dédupliqué des avis de sécurité (par `advisory_id`, GHSA-ID extrait de `via[].url`) |
| `npm_finding` | Jointure scan × dépendance × avis, avec `is_direct`/`is_prod` (nullable)/`installed_version` — dimensions sans équivalent DependencyCheck |

### 🧹 Semgrep

| Table | Rôle |
| --- | --- |
| `semgrep_rule` | Référentiel dédupliqué des règles Semgrep (clé naturelle `rule_reference`, repli sur `check_id` si absent du rapport) |
| `semgrep_scan` | Un scan = un rapport Semgrep déposé à la main par un utilisateur (`/semgrep/importer`) — pas de queue, pipeline manuel |
| `semgrep_finding` | Jointure binaire scan × règle (pas de dimension dépendance), avec `is_false_positive`/`resolution_reason`/`marked_by`/`marked_at` pour le triage manuel |

### 🌱 Actuator (Spring Boot)

| Table | Rôle |
| --- | --- |
| `actuator` | Résultat de collecte Actuator par projet |
| `actuator_info` | Informations détaillées (build, env) associées |

### 🔭 Observabilité

| Table | Rôle |
| --- | --- |
| `logger`, `logger_detail` | Répartition des appels au logger Java |
| `user_agent_analysis`, `user_agent_event` | Analyse des User-Agent (détection d'activité suspecte) |
| `ma_moulinette` | Table de version applicative |

## 6️⃣ 📚 Pour aller plus loin

- [Architecture technique](architecture-technique.md) : vue d'ensemble applicative.
- [Migration PostgreSQL](../developpement/guide-migration.md) : procédure détaillée pour un nouvel environnement.
- `CHANGELOG.md` : historique complet des évolutions de schéma, y compris la migration SQLite → PostgreSQL.

-**-- FIN --**-

[Retour au menu principal](/index.html)
