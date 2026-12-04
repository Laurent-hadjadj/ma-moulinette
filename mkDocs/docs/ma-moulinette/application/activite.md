# 📅 Activité SonarQube

La page Activité est un **tableau de bord en lecture seule** de l'historique des tâches d'exécution SonarQube (background tasks, `api/ce/activity`), agrégé **par année**. L'accès à la page (affichage) et les trois actions (recalcul, lancer la collecte, graphiques) exigent tous le rôle **`ROLE_ACTIVITY`**.

## 1️⃣ 🗺️ Cartographie

Le **bandeau commun** (logo, Préférences, Déconnexion, courriel) est identique sur toutes les pages — voir [Page d'accueil › Bandeau commun](accueil.md#bandeau-commun-present-sur-toutes-les-pages). Contenu propre à la page :

<!-- markdownlint-disable MD046 -->
```mermaid
flowchart TD
    Plan[🗺️ Plan du site] -->|lien direct| Act[📅 Activité]
    Home[⚙️ Back-office /admin] -->|"carte « Activité SonarQube »<br/>ROLE_ACTIVITY"| Act
    Act -->|"🔄 Recalculer — ROLE_ACTIVITY"| Reagg[📊 Ré-agrège activity → activity_historique]
    Act -->|"📥 Lancer la collecte — ROLE_ACTIVITY"| Collecte[⏬ app:activity:collecte<br/>jamais la journée en cours]
    Act -->|"📈 Courbes analyses / projets — ROLE_ACTIVITY"| Graph[📉 Graphique par jour]
```
<!-- markdownlint-enable MD046 -->

## 2️⃣ 🧭 Chemin de fer de la page

<!-- markdownlint-disable MD046 -->
```text
Page Activité
│
├── 🧵 Fil d'Ariane : Accueil › Activité
├── 🔔 Zone de messages (flash serveur + messages JS)
├── 🗓️ Dernière date d'enregistrement
│
├── 🔄 Bouton « Recalculer les statistiques » (ROLE_ACTIVITY)
│        └── ré-agrège activity → activity_historique (pas de collecte SonarQube)
├── 📥 Bouton « Lancer la collecte » (ROLE_ACTIVITY, ajout 2026-11)
│        └── invoque directement app:activity:collecte (même pipeline que le cron, y compris
│            CronSupervisionGuard) — rattrape un retard, mais s'arrête toujours à hier (J-1),
│            jamais la journée en cours, même déclenché manuellement
│
├── 📊 Tableau annuel (une ligne par année) — 8 colonnes
│        Année · Jour · Analyse · Moyenne/jour · Succès · Échec · Taux · Temp Max
│
├── 📈 3 boutons de tracé (ROLE_ACTIVITY)
│        ├── Courbes des analyses
│        ├── Courbes des projets
│        └── Courbe analyses + projets
│
├── 📉 Graphique (canvas, dessiné à la demande)
│
├── 🕐 Distribution temporelle (rendu serveur, sans AJAX) — 3 blocs tableau + graphique
│        ├── Dernier jour avec des données (par heure, 7h-19h)
│        ├── Semaine (lundi → dernier jour avec des données, jamais aujourd'hui)
│        └── Ce mois (par semaine)
│
└── 🏆 Palmarès (rendu serveur, sans AJAX) — 3 blocs tableau + graphique
         ├── Top 10 des pics d'analyse (toutes périodes)
         ├── Top 8 projets — même semaine que le bloc « Semaine » ci-dessus (+ ligne « Autres » + total)
         └── Top 8 projets — mois en cours (+ ligne « Autres » + total)
```
<!-- markdownlint-enable MD046 -->

## 3️⃣ 📊 Le tableau annuel

Une ligne par année, issue de `activity_historique` :

| Colonne | Signification | Source |
| --- | --- | --- |
| **Année** | Année des analyses | `year` |
| **Jour** | Nombre de jours depuis la première analyse | `day` |
| **Analyse** | **Nombre total** d'analyses | `analyse` |
| **Moyenne** | Moyenne d'analyses **par jour** | `analyse_average` |
| **Succès** | Analyses réussies (`status = SUCCESS`) | `success` |
| **Échec** | Analyses échouées (`status = FAILED`) | `failed` |
| **Taux de réussite** | `succès / total × 100` (≤ 100 %) | `success_rate` |
| **Temp Max** | Durée d'exécution maximale (`H:i:s`) | `max_time` |

Le bouton **« Recalculer les statistiques »** (re)génère ce tableau à partir de la table `activity` — il ne collecte rien depuis SonarQube.

## 4️⃣ 📈 Les graphiques

Trois séries temporelles (analyses/jour, projets/jour, ou les deux) tracées dans un canvas via Chart.js, sur les données de l'**année courante** (`activity`). Le tracé se fait à la demande au clic sur un bouton (appel `POST /api/secure/activity/dessin`).

## 5️⃣ 🕐 Distribution temporelle et palmarès

Section ajoutée pour répartir la charge d'analyse dans le temps (où se concentrent les analyses : heure de la journée, jour de la semaine, semaine du mois) et réorganiser les anciens tableaux « Top 10 » en tableau + graphique.

Six blocs, tous rendus **côté serveur** (pas d'AJAX, contrairement au reste de la page) : un tableau à gauche, un graphique Chart.js à droite (empilés en dessous de 1024px de large), sur le même pattern que `dependency_check/executive.html.twig`.

**3 blocs de distribution temporelle**, dans l'ordre heure → jour → semaine :

| Bloc | Période | Colonnes du tableau | Graphique |
| --- | --- | --- | --- |
| Dernier jour avec des données | Par heure, 7h → 19h (plage fixe) | Heure · Analyses · Projets · Part des projets | Barres verticales (ordre chronologique) |
| Semaine | Lundi → dimanche de la semaine du dernier jour avec des données (7 jours systématiques ; samedi/dimanche affichés seulement s'ils ont une vraie analyse) | Jour · Analyses · Projets · Part des projets | Courbe (tendance) |
| Ce mois | Par semaine (bornée au lundi de la 1ʳᵉ semaine ISO du mois, pas au 1ᵉʳ calendaire) | Semaine · Analyses · Projets · Part des projets | Courbe (tendance) |

!!! note "✅ Correction : jours/semaines sans analyse désormais affichés à 0"
    Les tableaux « Semaine »/« Ce mois » ne listaient auparavant que les jours/semaines ayant **au moins une analyse** — contrairement au tableau horaire, qui complétait déjà à 0. Un jour sans aucune analyse (collecte pas encore passée, ou en retard) disparaissait silencieusement du tableau au lieu d'apparaître avec la valeur 0, donnant l'impression trompeuse d'un décalage de plusieurs jours sur les données. Les deux tableaux listent désormais **tous** les jours/semaines de la période, avec la valeur 0 pour ceux sans analyse.

!!! note "✅ Correction (30/11/2026) : positionnement sur le dernier jour avec des données, plus sur « hier »/« aujourd'hui »"
    `app:activity:collecte` ne collecte **jamais** la journée en cours (ni par le cron, ni via le bouton « Lancer la collecte » — voir section 6️⃣), par choix délibéré de la commande. Deux problèmes :
    <!--markdown-46-disabled-->
    - Le bloc horaire regardait strictement **hier (J-1)**. Le lundi, hier est **dimanche** : s'il n'y a aucune analyse le week-end (cas courant), le bloc était vide alors que **vendredi** avait des données. Il affiche désormais le **dernier jour réellement collecté** — vendredi dans cet exemple.
    - Le tableau « Semaine » listait lundi → **aujourd'hui**, or aujourd'hui n'est **jamais** collecté par construction : sa dernière ligne affichait donc systématiquement 0, laissant croire à tort qu'« il n'y a jamais les données du jour ». Pire, le lundi matin, la semaine en cours (lundi → dimanche = hier) n'a souvent **aucune** donnée collectée, rendant le tableau entièrement vide. Le tableau s'arrête désormais à hier au plus tard et **bascule automatiquement sur la semaine précédente** si la semaine en cours n'a encore aucune donnée — son titre (« Semaine du dd/mm au dd/mm ») reflète toujours exactement la période réellement affichée. Le bloc « Top 8 projets » juste en dessous (section suivante) porte sur cette même semaine.
    <!--markdown-46-enable-->

!!! note "✅ Correction (02/12/2026) : le tableau « Semaine » pouvait se réduire à un seul jour"
     : la borne haute du tableau « Semaine » était le dernier jour avec des données lui-même — quand ce jour tombait un **lundi**, le tableau n'affichait qu'une seule ligne (« Semaine du 30/11 au 30/11 »), donnant l'impression fausse qu'une semaine ne dure qu'un jour. Une semaine calendaire fait pourtant toujours **7 jours**, qu'elle ait ou non déjà des données sur tous ses jours. Le tableau couvre désormais systématiquement du lundi au dimanche de cette semaine ; lundi à vendredi restent zero-fill (toujours affichés, y compris à 0), tandis que **samedi et dimanche ne sont affichés que s'ils portent une vraie analyse** — une analyse le week-end reste exceptionnelle mais possible, et ne doit jamais être masquée si elle a réellement eu lieu (demande explicite de l'utilisateur).

!!! note "✅ Correction (02/12/2026) : le tableau « Ce mois (par semaine) » affichait 0 pour la semaine à cheval sur 2 mois"
    Même signalement : la semaine 49 (30/11 → 06/12) affichait 0 dans le tableau « Ce mois (par semaine) » alors que le tableau « Semaine » juste au-dessus montrait de vraies données pour ces mêmes jours. Cause : le regroupement par semaine partait strictement du **1ᵉʳ du mois**, qui ignore les jours de la semaine tombant avant cette date dès que la 1ʳᵉ semaine ISO du mois chevauche le mois précédent. Corrigé par une requête dédiée au regroupement, bornée au **lundi de la 1ʳᵉ semaine ISO du mois** plutôt qu'au 1ᵉʳ calendaire. Le Top 8 projets du mois (section suivante) reste volontairement sur une période calendaire stricte (1ᵉʳ du mois → aujourd'hui) et n'est pas concerné par ce correctif.

**3 blocs de palmarès**, dans l'ordre pics → semaine → mois :

| Bloc | Contenu | Ligne « Autres » + Total |
| --- | --- | --- |
| Top 10 des pics d'analyse | Les 10 dates avec le plus d'analyses, toutes périodes confondues, en lettres (`Lundi 24 novembre`) | ❌ Non (nature différente : classement de dates, pas de projets) |
| Top 8 projets — semaine | Les 8 projets les plus analysés sur la même semaine que le bloc « Semaine » ci-dessus | ✅ Oui — part en % du total réel de la période |
| Top 8 projets — mois en cours | Les 8 projets les plus analysés ce mois | ✅ Oui — part en % du total réel de la période |

Les 3 graphiques de palmarès sont des barres horizontales triées (même pattern que le bloc « Répartition par famille technologique » de `dependency_check/executive.html.twig`), construites à partir des **mêmes données** que leur tableau — pas un second appel serveur.

!!! note "✅ Corrections d'affichage (revue sur données de production, novembre 2026)"
    - **Dates en lettres** sur le Top 10 des pics d'analyse (`Lundi 24 novembre` au lieu de `24/11/2026`) — la table a la place, et le jour de la semaine aide à repérer un éventuel motif récurrent sur une liste qui couvre plusieurs mois.
    - **Noms de projet non tronqués silencieusement** sur les 2 Top 8 : un nom coupé par l'ellipsis CSS existante (ex. `Vitirestructuratio…`) affiche désormais le nom complet au survol (`title`).

## 6️⃣ ⚙️ Comment la page est alimentée

!!! note "🏗️ Collecte : commande unique, déclenchée par le cron ou par un bouton"
    Historiquement, cette page comparait les tâches SonarQube à la base et **lançait la collecte directement** dans la requête HTTP. Depuis la migration de mai 2026 (collecte directe → Messenger → commande CLI), la **collecte est assurée uniquement par la commande `app:activity:collecte`** — voir [Traitement quotidien](../architecture/processus-batch-activity.md). Cette commande reste exécutée chaque nuit par le **cron** (Supercronic, 22h00), mais peut désormais aussi être **déclenchée manuellement** depuis la page via le bouton **« Lancer la collecte »** : même commande, même pipeline (y compris le garde-fou `CronSupervisionGuard` — si la commande a été désactivée depuis [la page de supervision des traitements planifiés](../back-office/supervision-cron.md), ce bouton ne fait rien non plus, par cohérence volontaire). Ajouté pour permettre de rattraper un retard sans attendre la nuit suivante, sans avoir à se connecter au serveur.

!!! warning "⚠️ Même manuel, ne collecte jamais la journée en cours"
    La fenêtre de collecte s'arrête **toujours à hier (J-1)**, qu'elle soit déclenchée par le cron ou manuellement via ce bouton — la journée en cours n'apparaît jamais, par choix délibéré (une analyse en cours de journée peut encore être en train de s'exécuter côté SonarQube, donc pas considérée comme une donnée stable). Ce bouton rattrape un retard (ex. après un cron en panne), il ne fait pas apparaître de statistiques « en direct » du jour même.

<!-- markdownlint-disable MD046 -->
```mermaid
flowchart LR
    Sonar[🟦 SonarQube<br/>api/ce/activity] -->|"⏰ cron quotidien 22h<br/>app:activity:collecte"| TableAct[(activity)]
    Bouton["📥 Bouton « Lancer la collecte »<br/>même commande"] -->|"POST /api/secure/activity/collecte-manuelle"| TableAct
    TableAct -->|"🔄 bouton « Recalculer »<br/>agrégation par année"| TableHist[(activity_historique)]
    TableHist -->|"lecture"| Page[📅 Page Activité<br/>tableau + graphiques]
```
<!-- markdownlint-enable MD046 -->

- **Collecte** (nouvelles tâches, jusqu'à hier inclus) : cron quotidien, ou bouton « Lancer la collecte » en rattrapage manuel.
- **Ré-agrégation** (`activity` → `activity_historique`) : c'est ce que fait le bouton **« Recalculer les statistiques »** — aucun appel à SonarQube.
- **Lecture** : la page lit `activity_historique` pour le tableau, `activity` pour les graphiques (et pour les 6 blocs de distribution/palmarès).

!!! note "🔑 Prérequis de collecte : un token utilisateur administrateur"
    La commande `app:activity:collecte` interroge l'API Compute Engine (`api/ce/activity`), qui exige la permission **« Administer System »**.
    Un **token d'analyse globale ne suffit pas** (`403 Insufficient privileges`) : il faut un **token utilisateur personnel** généré depuis un compte **administrateur**, placé dans `SONAR_ACTIVITY_TOKEN` (variable distincte de `SONAR_TOKEN`) — voir [Jetons d'authentification SonarQube](../developpement/securite.md#-jetons-dauthentification-sonarqube) pour le détail des 3 portées de jeton et pourquoi les jetons d'analyse (projet ou global) ne conviennent à aucun des deux tokens de cette application.
    Les bornes de période sont envoyées au format **ISO 8601 avec offset** (`2026-07-08T00:00:00+0200`), faute de quoi SonarQube renvoie `400 « cannot be parsed »`.

!!! note "🔁 Fenêtre de collecte : reprise incrémentale ou backfill complet"
    - **Reprise** (table déjà peuplée) : la collecte repart de la **dernière date connue en base** (+ 1 jour) jusqu'à hier.
    - **Initialisation** (table vide) : **backfill de tout l'historique** — on part de la **date la plus éloignée** (option `--init-days`, ~3 ans par défaut) jusqu'à hier, découpé en fenêtres de `--catch-up-days` jours (7 par défaut, `1` possible). Ce découpage est **volontaire** : l'API `api/ce/activity` **plafonne à 10 000 résultats par requête** (`p × ps ≤ 10000`) ; des fenêtres étroites restent sous ce plafond et garantissent de **tout récupérer**.

## 7️⃣ ⚠️ Messages remontés par la page

Deux canaux distincts (mécanisme commun dans [Gestion des messages](../erreur/gestion-messages.md)).

### Messages Flash (serveur, au chargement)

| Sévérité | Déclencheur | Message |
| --- | --- | --- |
| `error` | Échec de l'appel SonarQube `api/ce/activity` | ❌ *{erreur}* / ❌ Une erreur est survenue lors de la récupération des analyses. |
| `warning` | Aucune analyse en base pour l'année | ⚠️ Aucune analyse en base pour cette année. La collecte automatique (cron « app:activity:collecte ») alimentera la table. |
| `warning` | Date de dernière analyse indisponible | ⚠️ La date de dernière analyse est indisponible. |
| `warning` | Heartbeat de `app:activity:collecte` périmé (> 26h, cf. page de supervision) | ⏳ La collecte automatique « app:activity:collecte » ne semble plus s'exécuter depuis le *date/heure* — vérifiez la page de supervision des traitements planifiés. |
| `info` | Heartbeat de `app:activity:collecte` récent (≤ 26h) | 📌 La collecte automatique est active (dernière exécution le *date/heure*). Dernière analyse SonarQube enregistrée en base le *date*. |
| `primary` | Statistiques pas encore générées (`activity_historique` vide) | 📊 Aucune statistique n'a encore été générée. Cliquez sur « Recalculer les statistiques » pour construire le tableau. |

!!! note "✅ Correction (30/11/2026) : le message de fraîcheur comparait la base à SonarQube, pas la santé réelle de la collecte"
    L'ancien message comparait la base de données à la **dernière tâche SonarQube** : `app:activity:collecte` s'arrêtant toujours à hier (J-1) par conception, dès qu'une analyse tournait aujourd'hui, l'écart était positif en **permanence** — un faux « retard » affiché quasiment tous les jours, jamais résolu en cliquant sur « Recalculer les statistiques » (qui ne rappelle pas SonarQube, voir ci-dessus). Le week-end aggravait l'effet : l'absence d'analyse samedi/dimanche figeait la base sur vendredi, ressemblant à 2-3 jours de retard le lundi alors que la collecte avait bien tourné (rien à collecter). Le message s'appuie désormais sur le **heartbeat réel** de la commande (`var/health/app-activity-collecte.txt`, le même que la [page de supervision des traitements planifiés](../back-office/supervision-cron.md)) : un écart de données dû à une absence réelle d'activité SonarQube n'est plus confondu avec une panne de la collecte elle-même.

### Messages JS (client, après une action)

| Sévérité | Déclencheur | Message |
| --- | --- | --- |
| `warning` | Rôle `ROLE_ACTIVITY` manquant (403) | ⚠️ Vous n'êtes pas autorisé à effectuer cette opération (Erreur 403). |
| `critical` | Échec du recalcul des statistiques | 🔴 Une erreur globale est survenue lors de la mise à jour (Erreur 500). |
| `error` | Données du graphique indisponibles | ❌ Impossible de récupérer les données du graphique (Erreur *X*). |
| `critical` | Échec du tracé du graphique | 🔴 Une erreur est survenue lors du tracé du graphique (Erreur 500). |
| *(réponse API 204)* | Aucune donnée pour l'année | Aucune donnée d'activité pour cette année. Lancez la collecte via la commande `app:activity:collecte`. |
| *(réponse API 500)* | Échec de l'écriture en base lors du recalcul | ❌ Échec de l'enregistrement des statistiques : *{erreur}* |
| *(inline)* | Tableau vide | Aucune donnée disponible. |
| `success` | Collecte manuelle terminée sans erreur | Collecte lancée - les données vont jusqu'à hier inclus (jamais la journée en cours). *(page rechargée après 1,5 s pour afficher les données fraîches)* |
| `error` | La commande `app:activity:collecte` a retourné un code d'échec | La collecte a rencontré des erreurs - voir le journal (channel cron) pour le détail. |
| `critical` | Exception pendant l'exécution de la collecte manuelle | Erreur inattendue pendant la collecte : *{erreur}* |

## 8️⃣ ✅ Corrections apportées (2026-07-14)

!!! note "✅ Passage en rapport « lecture seule » assumé + fiabilisation"
    Suite à la migration qui a retiré la collecte directe, la page a été fiabilisée :

    <!-- markdownlint-disable MD046 -->
    - **Bouton renommé** « Mise à jour de la liste » → **« Recalculer les statistiques »** (ré-agrégation, pas de collecte).
    - **Colonnes corrigées** : « Analyse » conserve le **total** ; « Moyenne » est enfin **alimentée** (analyses/jour) ; « Échec » n'est plus perdu (clé `failed`) ; **taux = succès/total, borné à 100 %** (formule était inversée).
    - **Recalcul réparé** : la réponse renvoyait la clé `liste` mais le contrôleur/JS lisaient `request` — le tableau ne se remplissait jamais. Aligné sur `liste`.
    - **`max_time` réparé** : la colonne est un `INTEGER` (secondes), mais le contrôleur le formatait en `H:i:s` **avant** l'écriture (`SQLSTATE[22P02]` à l'insertion). Corrigé : stockage en secondes, formatage `H:i:s` uniquement à la lecture.
    - **Échecs d'écriture rendus visibles** : un insert/update en échec ne produisait plus aucune ligne mais affichait quand même « Aucune donnée disponible » sans explication. La page renvoie désormais une erreur explicite (voir tableau des messages JS ci-dessus).
    - **Graphique réparé** : `moment` (jamais importé → `ReferenceError`) remplacé par `date-fns` ; axe cohérent ; titre réel ; gestion des erreurs/403.
    - **Bouton mort retiré** (« Affiche les données du jour »).
    - **Messages pragmatiques** : plus d'invite à « mettre à jour la liste » (impossible depuis l'UI) ; message d'action unique quand le tableau n'est pas encore généré.
    - **Collecte fiabilisée** (`app:activity:collecte`) : URL sans double slash, dates ISO 8601, backfill complet sur table vide, colonnes `activity` élargies (UUID 36 car.), pagination corrigée, erreurs 403/plafond signalées.
    - **Page reliée au back-office** : nouvelle carte **« Activité SonarQube »** sur `admin/home.html.twig` (gated `ROLE_ACTIVITY`) — voir [Dashboard back-office](../back-office/dashboard.md#-page-daccueil-cartes). La page reste aussi accessible depuis le plan du site. En cohérence, l'**affichage de la page** (pas seulement ses actions) est désormais protégé par `#[IsGranted('ROLE_ACTIVITY')]` sur la route `/activity`.
    <!-- markdownlint-enable MD046 -->

## 9️⃣ 📚 Pour aller plus loin

- [Processus de récupération des tâches](../architecture/processus-activity.md) et [Traitement quotidien](../architecture/processus-batch-activity.md) : le mécanisme de collecte (cron + commande).
- [Gestion de la sécurité](../developpement/securite.md) : `ROLE_ACTIVITY`.
- [Statistiques](statistiques.md) : l'autre vue analytique (utilisateurs/sessions).

-**-- FIN --**-

[Retour au menu principal](/index.html)
