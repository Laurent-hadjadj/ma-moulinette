# 🧹 Page Semgrep

Vue de restitution des résultats [Semgrep](https://semgrep.dev/), sur le même principe que [npm audit](npm-audit.md)/[Dependency-Check](../dependency-check/pages.md) : un scanner d'**analyse statique de code**, dont le rapport est généré ailleurs puis **déposé** dans Ma-Moulinette, qui se contente de l'ingérer et de l'afficher.

!!! note "🔒 Pipeline MANUEL, pas de jeton CI"
    Contrairement à Dependency-Check/ZAP/npm audit (poussés automatiquement par la CI via un jeton `X-*-Token`), Semgrep ne peut pas tourner sur le serveur Ma-Moulinette : c'est l'utilisateur qui lance le scan sur son poste et dépose le rapport JSON obtenu via un formulaire de session (`ROLE_SECURITY`, CSRF). Pas de queue, pas de worker cron — l'ingestion est synchrone, dans la même requête HTTP que le dépôt du fichier.
    Pourquoi ? les référentiels de règles personnalisées peuvent être ajoutées en fonction du contexte et de l'utilisateur. C'est donc plus simple que d'utiliser en plus de l'ingestion comme pour DC, NPM et ZAP, une image docker semgrep dans le pipeline CI, ou il faudrait aussi récupérer sur un repos les règles personnalisées des utilisateurs.

Point d'entrée : card **Semgrep** sur la page [Sécurité](securite.md), visible si `ROLE_SECURITY`. Semgrep n'est pas lié à un projet en particulier (contrairement à OWASP, resté sur la page [Projet](projet.md)) — c'est le formulaire d'import (`/semgrep/importer`) qui choisit le projet et la version ciblés.

## 🗺️ Cartographie

<!-- markdownlint-disable MD046 -->
```mermaid
flowchart TD
    User["👤 Utilisateur<br/>lance semgrep sur son poste<br/>(pip install semgrep)"] -->|dépose le rapport<br/>.json/.gz/.zip/.tgz| Import["📤 POST semgrep_import<br/>CSRF + ROLE_SECURITY"]
    Import -->|décodage synchrone| Decoder["🧩 SemgrepReportDecoder"]
    Decoder --> Ingester["⚙️ SemgrepIngester<br/>transaction, pas de queue ni de cron"]
    Ingester --> DB[(semgrep_rule / semgrep_scan / semgrep_finding)]

    SecuPage["🔒 Page Sécurité<br/>card Semgrep<br/>ROLE_SECURITY"] --> Index["🧹 semgrep_index<br/>liste filtrée par groupe fonctionnel"]
    Index --> ImporterForm["📝 semgrep_importer<br/>formulaire + consignes de génération"]
    ImporterForm --> Import
    Index --> Detail["🔍 semgrep_detail<br/>{group}/{artifact}/{version}"]
    Detail --> DB
    Detail --> Regle["📋 semgrep_regle<br/>{code} — triage des faux positifs"]
    Regle --> DB
    Detail --> Historique["📈 semgrep_historique<br/>{group}/{artifact}, toutes versions"]
    Historique --> DB
    Detail --> Dashboard["📊 semgrep_dashboard<br/>même scan"]
    Dashboard --> DB
    Detail --> Pdf["📄 semgrep_rapport_pdf<br/>Résumé + Tendance + Faux positifs + Détail"]
    Pdf --> DB
```
<!-- markdownlint-enable MD046 -->

## 🔀 Pages

1. `GET /semgrep` : liste des rapports importés, filtrée par périmètre `groupe_fonctionnel` (même anti-IDOR que les autres modules de sécurité).
2. `GET /semgrep/importer` : formulaire (sélecteur de projet filtré par périmètre, version au format `majeur.mineur.patch[-qualificatif]`, fichier `.json`) + consignes de génération dans une fenêtre modale.
3. `POST /semgrep/importer` (route `semgrep_import`) : décode, ingère, redirige vers le détail du scan créé. Si un scan existe déjà pour le même projet et la même version, un avertissement explicite est affiché (les faux positifs déjà marqués sur l'ancien scan ne sont pas repris automatiquement) — une case de confirmation permet d'importer quand même, créant un nouveau scan historisé à côté de l'ancien.
4. `GET /semgrep/projet/{group}/{artifact}/{version}` : détail d'un scan — tuiles KPI (sévérités, résultats actifs, faux positifs), tableau groupé par règle, boutons Historique/Dashboard/Rapport PDF.
5. `GET /semgrep/projet/{group}/{artifact}/{version}/regle/{code}` : détail d'une règle — message complet en callout, liste des occurrences (fichier/ligne, colonne **Statut** avec une case à cocher agrandie — nommée « Statut » et non « Faux positif » pour ne pas se confondre avec le motif du même nom). Cocher une occurrence ouvre une fenêtre modale qui impose un **commentaire** et un **motif** (Sera corrigé / Faux positif / Ne sera pas corrigé / Autre) avant d'enregistrer — décocher n'en a pas besoin. Boutons « Tout cocher »/« Tout décocher » pour appliquer le même commentaire/motif à toutes les occurrences de la règle en une seule validation (`POST .../toggle-faux-positif-bulk`). Date, heure et auteur du dernier marquage sont conservés (pas un historique des changements successifs) — avec le motif, ça donne une base pour des statistiques et une piste d'audit.
6. `GET /semgrep/projet/{group}/{artifact}/historique` : évolution dans le temps de tous les rapports d'un projet, toutes versions confondues — déclarée avant la route 4 (sinon son segment `{version}` capture `historique`, même précaution que `dc_projet_history`/`dc_projet`). Line chart (Critical/Major/Minor) + tableau avec deltas colorés, regroupé par jour calendaire par défaut (case « y compris sans changement » pour voir chaque rapport réel).
7. `GET /semgrep/projet/{group}/{artifact}/{version}/dashboard` : graphiques du dernier rapport — camembert de répartition par sévérité, barres horizontales des 10 règles les plus actives.
8. `GET /semgrep/projet/{group}/{artifact}/{version}/pdf` : export PDF (Dompdf + fusion FPDI portrait/paysage, même mécanisme que Dependency-Check/npm audit) — Résumé, Tendance (historique), **Faux positifs** (règle, fichier/ligne, motif, commentaire, marqué par, marqué le — liste complète, pas seulement le total), Détail par règle.

## 🔁 Flux de triage des faux positifs (page règle)

Cocher une occurrence n'enregistre rien tant que la modale n'est pas confirmée — le cochage visuel est annulé immédiatement par JS, puis réappliqué seulement après la réponse serveur (rechargement de page). Décocher, à l'inverse, se soumet directement, sans justification à saisir :

<!-- markdownlint-disable MD046 -->
```mermaid
sequenceDiagram
    actor U as 👤 Utilisateur
    participant JS as 🖱️ index-semgrep-regle.js
    participant M as 🪟 Modale faux positif
    participant S as 🖥️ SemgrepPageController
    participant DB as 🗄️ semgrep_finding

    U->>JS: coche une occurrence
    JS->>JS: annule aussitôt le cochage visuel
    JS->>M: ouvre la modale (fichier ciblé)
    U->>M: choisit un motif + saisit un commentaire
    M->>S: POST toggle-faux-positif (value=1, comment, motif)
    S->>S: valide commentaire ET motif (défense en profondeur,<br/>indépendante de la modale JS)
    S->>DB: UPDATE is_false_positive=true,<br/>resolution_reason, marked_by, marked_at
    S-->>U: redirection — case cochée, motif affiché

    Note over U,DB: Décocher : pas de modale, soumission directe
    U->>JS: décoche une occurrence
    JS->>S: POST toggle-faux-positif (value=0)
    S->>DB: UPDATE is_false_positive=false
    S-->>U: redirection — case décochée
```
<!-- markdownlint-enable MD046 -->

Le bouton « Tout cocher »/« Tout décocher » suit le même principe pour toutes les occurrences de la règle en une seule validation (un seul commentaire/motif partagé, route dédiée `semgrep_toggle_faux_positif_bulk`).

## 📨 Comment générer le rapport JSON

Semgrep s'installe et se lance sur le poste utilisateur de la personne qui scanne :

```bash
cd <racine-du-projet-a-scanner>
pip install semgrep
semgrep --config auto --time --json --output rapport-semgrep.json .
```

- **Se placer dans la racine du <strong>dépôt git</strong> du projet scanné avant de lancer la commande** : c'est ce qui garantit des chemins relatifs dans le JSON, et surtout ce qui active la protection la plus fiable contre le bruit des dépendances (point suivant).
- **Exclure des fichiers/dossiers** se fait du côté du projet scanné, pas de Ma-Moulinette : Semgrep respecte automatiquement `.gitignore` et limite le scan aux fichiers suivis par git (visible dans sa sortie : `Scan was limited to files tracked by git`) — confirmé sur Ma-Moulinette elle-même (0 résultat dans `vendor`/`node_modules` avec cette commande, lancée depuis la racine avec `git` dans le PATH). Si un rapport contient quand même du code tiers, vérifier en premier que la commande a bien été lancée depuis la racine du dépôt avec `git` accessible — un rapport généré hors de ce contexte perd cette protection silencieusement. Filet de sécurité secondaire côté Ma-Moulinette : l'import exclut quand même les chemins contenant `vendor`, `node_modules`, `var`, `.git`, `target`, `dist`, `build`, `.venv`, `__pycache__`, `.angular`, `.next`, `obj`, `coverage` — une liste figée non exhaustive, ce n'est pas une alternative à `.gitignore`.
- `--config auto` sélectionne automatiquement des règles communautaires du [registre public Semgrep](https://semgrep.dev/r) adaptées aux langages détectés dans le projet.
- **Ajouter ses propres règles** : combiner autant de `--config` que nécessaire, en plus ou à la place de `auto` — chacun peut pointer vers un fichier ou un dossier de règles YAML. Ma-Moulinette publie un jeu de règles PHP génériques (pratiques communes à tout ses projets) dans le dossier `semgrep/php-commun.yml` à la racine de ce dépôt, utilisable en option :

```bash
semgrep --config auto --config semgrep/php-commun.yml --time --json --output rapport-semgrep.json .
```

!!! note "✅ Métadonnées de règle optionnelles"
    Un rapport peut porter, par règle, des métadonnées `extra.metadata` arbitraires — si un rapport en contient (ex. une famille, un code, une sévérité propres à un référentiel interne), Ma-Moulinette les lit et les affiche ; sinon, il se rabat sur les informations natives de Semgrep (`check_id`, sévérité `ERROR`/`WARNING`/`INFO`). Aucune métadonnée particulière n'est requise pour qu'un rapport soit exploitable.

- `--time` est optionnel mais recommandé : il ajoute au rapport la liste complète des règles exécutées (`time.rules`), que Ma-Moulinette compte pour afficher la tuile « Règles vérifiées » sur la page de détail. Sans cette option, la tuile affiche « non disponible » — le rapport reste ingéré normalement, cette information n'est qu'un indicateur supplémentaire.

!!! note "📦 Rapport volumineux : compresser plutôt que relever la limite serveur"
    La configuration PHP du serveur limite la taille d'une requête (`post_max_size`), généralement bien en-dessous des 10 Mo acceptés par l'application. Au-delà, PHP vide la requête avant même qu'elle n'atteigne Ma-Moulinette — le formulaire affiche alors un message explicite invitant à compresser le fichier. Un JSON Semgrep se compresse typiquement à 10-20 % de sa taille d'origine (`gzip rapport-semgrep.json`), largement suffisant pour repasser sous la limite sans qu'un administrateur ait à la relever. Formats acceptés en plus de `.json` : `.gz`, `.zip` (1 seul fichier `.json` dans l'archive), `.tgz`/`.tar.gz`.

## 🗄️ Schéma

- `semgrep_rule` : référentiel global dédupliqué des règles, clé naturelle `check_id` (repli sur le code de métadonnée s'il est présent dans le rapport).
- `semgrep_scan` : un scan = un rapport déposé. `scan_date` = horodatage de l'upload (Semgrep ne porte aucune date de scan dans son JSON). `nb_rules_errored` = nombre de règles en erreur de configuration côté Semgrep dans ce rapport précis — un rapport avec des règles en erreur est quand même ingéré (résultats valides conservés), avec un avertissement visible sur la page de détail. `nb_rules_checked` = nombre de règles exécutées (`time.rules` du rapport, nécessite `--time` à la génération), `NULL` si absent du rapport.
- `semgrep_finding` : jointure **binaire** scan x règle — pas de dimension « dependency » comme Dependency-Check/npm audit, un finding Semgrep est un emplacement de code (fichier + lignes), pas une dépendance. `resolution_reason` (nullable) : motif de triage saisi avec le commentaire obligatoire au marquage faux positif (`sera_corrige`/`faux_positif`/`ne_sera_pas_corrige`/`autre`).

## Voir aussi

- [npm audit](npm-audit.md) — même principe d'ingestion différée, mais poussé automatiquement par la CI.
- [Dependency-Check](../dependency-check/pages.md) — même rôle `ROLE_SECURITY`, même anti-IDOR par périmètre.
