# 🕰️ Supervision des traitements planifiés

Page de supervision des 12 commandes exécutées automatiquement via Supercronic (`docker/etc/cron/ma-moulinette`). Répond à deux questions distinctes que rien ne permettait de vérifier jusqu'ici : *« Supercronic appelle-t-il bien cette commande ? »* (pastille) et *« ce traitement doit-il réellement s'exécuter ? »* (switch), sans jamais faire échouer le job lui-même.

## 1️⃣ 🗺️ Cartographie

<!-- markdownlint-disable MD046 -->
```mermaid
flowchart LR
    Home["🏠 Accueil /admin<br/>ROLE_SUPERVISION_CRON"] --> Page["🕰️ /admin/supervision-cron"]
    Page -->|GET| List["📋 /api/secure/admin/supervision-cron/list"]
    Page -->|POST| Toggle["🔀 /api/secure/admin/supervision-cron/toggle"]
    List --> Health[("📄 var/health/*.txt<br/>heartbeat")]
    List --> Db[("💾 cron_supervision")]
    Toggle --> Db
    Cron["⏰ Supercronic<br/>12 commandes app:*"] -->|à chaque appel| Guard["CronSupervisionGuard::guard()"]
    Guard -->|écrit, inconditionnel| Health
    Guard -->|lit| Db
```
<!-- markdownlint-enable MD046 -->

## 2️⃣ 🩺 La pastille — « la cron appelle-t-elle bien cette commande ? »

Chaque commande, dès son invocation (avant toute autre logique, qu'elle soit active ou non), écrit la date courante dans `var/health/<commande-avec-tirets>.txt` (ex. `app-dependency-check-process.txt`). Ce fichier répond à une question différente de « le traitement a-t-il réussi » : une crontab cassée, un conteneur arrêté ou une commande renommée se voient immédiatement (pastille grise), indépendamment du résultat métier.

- Fichier absent = jamais exécutée = traité exactement comme la sentinelle `01/01/1980 00:00:00` — aucun fichier n'a besoin d'être pré-créé au déploiement.
- Seuil vert/gris propre à chaque commande (les 3 workers de queue tournent toutes les minutes, les 9 autres sont quotidiens) : vert si la dernière exécution est plus récente que l'intervalle attendu, gris sinon. Seuils définis dans `CronSupervisionController::EXPECTED_INTERVALS`, couplés à la main à la crontab — à mettre à jour si celle-ci change.

## 3️⃣ 🔀 Le switch — « ce traitement doit-il s'exécuter ? »

Désactiver une commande ne touche jamais à la crontab ni ne nécessite de redéploiement : la commande continue d'être appelée par Supercronic (le heartbeat ci-dessus reste donc vert), mais sort immédiatement en succès, sans exécuter son traitement métier, avec un message journalisé sur le channel `cron` existant (`var/log/cron.log`, visible aussi depuis la page [Log](../application/accueil.md)).

- Table `cron_supervision` : une ligne par commande (`command_name`, `actif`, `modifie_par`, `date_modification`). **Absence de ligne = actif** (fail-open) — une commande jamais encore configurée depuis cette page continue de fonctionner normalement.
- `CronSupervisionGuard::guard()` est le seul point d'appel, en tout premier dans `execute()` de chacune des 12 commandes — il écrit le heartbeat (§2) **et** vérifie le flag en un seul appel, pour qu'une future commande ne câble qu'une moitié des deux mécanismes par erreur.

## 4️⃣ 🔐 Rôle

`ROLE_SUPERVISION_CRON` (hérite de `ROLE_UTILISATEUR`) protège la page et les 2 routes API. Marqué **sensible** (`RoleManagerService::ROLES_SENSIBLES`, comme `ROLE_BATCH`/`ROLE_ACTUATOR`) : seul un éditeur `ROLE_INTERNAL` peut l'accorder, puisqu'il permet de désactiver des traitements de production.

## 5️⃣ 📋 Les 12 commandes couvertes

| Commande | Planification |
| --- | --- |
| `app:dependency-check:process` | Toutes les minutes |
| `app:zap:process` | Toutes les minutes |
| `app:npm-audit:process` | Toutes les minutes |
| `app:dependency-check:purge` | Quotidien, 03h00 |
| `app:npm-audit:purge` | Quotidien, 03h15 |
| `app:sonar:update-tags` | Quotidien, 00h30 |
| `app:collecte:run` | Quotidien, 01h30 |
| `app:activity:collecte` | Quotidien, 22h00 |
| `app:batch-profiling:purge` | Quotidien, 04h00 |
| `app:user-role-log:purge` | Quotidien, 04h15 |
| `app:activity:purge` | Quotidien, 04h30 |
| `app:user-agent:purge` | Quotidien, 04h45 |

!!! note "Une nouvelle commande planifiée doit être câblée explicitement"
    Ajouter une commande à `docker/etc/cron/ma-moulinette` ne la fait pas apparaître automatiquement ici : il faut l'ajouter à `CronSupervisionController::EXPECTED_INTERVALS`/`SCHEDULE_LABELS`, injecter `CronSupervisionGuard` dans son constructeur, et appeler `guard()` en tout premier dans `execute()` — même piège que celui déjà documenté dans `AGENTS.md` pour les indicateurs branchés dans un seul des deux orchestrateurs de collecte.

-**-- FIN --**-

[Retour au menu principal](/index.html)
