# 🏷️ Codes applicatifs

Page d'administration du code applicatif (« code APP ») par projet, poussé comme second tag SonarQube (tag métier, en plus du tag de groupe) par `app:sonar:update-tags` (voir [commandes](../commandes/prod.md), section 5). Remplace le dépôt manuel du fichier JSON de tags métier (`var/liste_code_appli.json`) : un enregistrement ici régénère directement ce même fichier, la commande n'a besoin d'aucune modification.

## 1️⃣ 🗺️ Cartographie

<!-- markdownlint-disable MD046 -->
```mermaid
flowchart LR
    Refresh["🔄 Actualiser (Accueil)<br/>ROLE_REFERENTIAL"] --> Projets[("💾 liste_projet<br/>maven_key, name, tags")]
    Refresh --> Sync["syncFromListeProjetTags()"]
    Sync -->|"tags[1], si jamais<br/>édité depuis la page"| Db
    Home["🏠 Accueil /admin<br/>ROLE_BATCH"] --> Page["🏷️ /admin/codes-applicatifs"]
    Page -->|GET| List["📋 /api/secure/admin/codes-applicatifs/list"]
    Page -->|POST| Save["💾 /api/secure/admin/codes-applicatifs/enregistrer"]
    List --> Projets
    List --> Db[("💾 code_application")]
    Save --> Db
    Save --> Export["CodeApplicationJsonExporter"]
    Export --> Fichier[("📄 var/liste_code_appli.json")]
    Fichier --> Cron["⏰ app:sonar:update-tags<br/>quotidien, 00h30"]
    Cron -->|"remplace les tags<br/>(pas un ajout)"| Projets
```
<!-- markdownlint-enable MD046 -->

## 2️⃣ 🧭 Chemin de fer

<!-- markdownlint-disable MD046 -->
```text
Page /admin/codes-applicatifs (CodeApplicationController::index, ROLE_BATCH)
│
├── ℹ️ Callout d'info : rôle de la page, lien vers app:sonar:update-tags
├── 🔎 Filtres (DataTables, un par colonne — jamais une recherche globale,
│     une recherche globale ferait remonter des faux positifs, ex. "mou"
│     matchant aussi bien le tag "ma-moulinette" que le projet "mon-moulin") :
│     Filtrer par projet, Filtrer par tag
├── 📊 Colonnes : Clé Maven (groupId / artifactId sur 2 lignes), Projet,
│                  Tag (1er tag seulement = tag de groupe), Code APP
│                  ("—" si vide), Modifier
└── 🔘 Action par ligne : Modifier → ouvre la modale

Modale "Code applicatif"
│
├── 📄 Code applicatif actuel   — lecture seule
├── 🔤 Nouveau code applicatif  — texte, 12 caractères max, lettres/espaces/
│                                  tirets uniquement (caractères interdits
│                                  filtrés en direct)
├── 👁️ Rendu SonarQube          — aperçu en direct (minuscules, tout
│                                  caractère hors a-z0-9 remplacé par un
│                                  tiret — même transformation que
│                                  sanitizeTag() côté serveur)
└── 🔘 Annuler / Enregistrer    — Enregistrer déclenche l'upsert en base
                                   puis la régénération du fichier JSON
```
<!-- markdownlint-enable MD046 -->

## 3️⃣ 💾 Table `code_application`

Une ligne par projet ayant un code renseigné (`maven_key`, `code_app`, `modifie_par`, `date_modification`).
**Pas de clé étrangère vers `liste_projet`** : cette table est entièrement vidée puis réinsérée à chaque rafraîchissement depuis l'API SonarQube (bouton « Actualiser » de l'Accueil) — une FK bloquerait ce rafraîchissement ou perdrait les codes déjà saisis. La jointure (nom, tags, code) se fait uniquement côté application, par `maven_key`, à l'affichage.

**Synchronisation automatique** : à chaque « Actualiser », `CodeApplicationRepository::syncFromListeProjetTags()` aligne `code_app` sur le 2<sup>e</sup> tag SonarQube (`tags[1]`) courant — ajout, changement de valeur, ou suppression (`code_app` repasse alors à NULL) — mais **uniquement pour les projets jamais édités depuis cette page** (ligne absente, ou créée par cette synchronisation elle-même, repérée via `modifie_par = sonarqube-sync@ma-moulinette.fr`). La source de vérité dépend de qui a touché en dernier :

- **Jamais édité depuis la page** → SonarQube reste la référence : tout changement de son tag métier remonte au refresh suivant, sans ça un tag posé/modifié/retiré directement sur SonarQube ne serait jamais reflété ici, et finirait par être écrasé silencieusement par `app:sonar:update-tags` (remplacement intégral des tags du projet, pas un ajout).
- **Déjà édité depuis la page** (`modifie_par` = un vrai compte) → c'est l'inverse, la page pilote désormais SonarQube via le fichier JSON : un refresh ne touche plus jamais cette ligne, même si le tag est retouché à la main sur SonarQube entre-temps.

## 4️⃣ 📄 Régénération du fichier JSON

Chaque enregistrement (`CodeApplicationController::save()`) insert/modifie (*upsert*) la ligne en base puis appelle
`CodeApplicationJsonExporter::export()`, qui réécrit intégralement `var/liste_code_appli.json` (même chemin, même format `[{"project_key": "...", "code_apli": "..."}, ...]` que celui lu par
`UpdateSonarqubeTagsCommand::loadBusinessTagMap()`) à partir de tous les codes non vides en base. Un code vidé (champ laissé vide puis enregistré) efface la ligne du fichier régénéré — le projet repasse sans tag métier au prochain passage de la commande.

!!! warning "Migration ponctuelle des codes déjà déposés à la main"
    Avant le premier enregistrement fait depuis cette page, les codes déjà présents dans `var/liste_code_appli.json` doivent être repris en base, sinon ce premier enregistrement régénérerait le fichier sans eux. Commande à lancer une seule fois, au déploiement : `bin/console app:code-application:import-legacy` (`--dry-run` pour vérifier avant d'écrire).

## 5️⃣ 🔐 Rôle

`ROLE_BATCH` protège la page et les 2 routes API — même rôle que les pages Portefeuilles/Batch ([Traitement](traitement.md)), domaine proche (administration des projets suivis).

-**-- FIN --**-

[Retour au menu principal](/index.html)
