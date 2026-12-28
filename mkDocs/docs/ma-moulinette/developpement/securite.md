# 🔐 Gestion de la sécurité

## 👤 Compte administrateur

Un compte `admin` (`admin@ma-moulinette.fr`, rôle `ROLE_INTERNAL`) est créé par les fixtures de base (`migrations/POSTGRESQL/90_fixtures/fixtures.sql`). Son mot de passe par défaut est **`eYK8k4[T;99N!em^`** (également documenté dans `README.md`).

!!! warning "🔒 Changement obligatoire avant toute mise en production"
    Ce mot de passe est un identifiant de démarrage connu et public (documenté ici et dans `README.md` volontairement), ce n'est pas un secret — il **doit être changé manuellement** avant toute exposition de l'environnement au-delà d'un poste de développement local.
    Sur la fixture `admin`, `reset_password` vaut `false` : le changement **n'est pas forcé automatiquement** à la première connexion, contrairement aux autres comptes créés via l'application (où `reset_password = true` par défaut).
    Une fois un gestionnaire applicatif nommé, il est recommandé de désactiver le compte `admin` (attribut `actif`) plutôt que de le laisser actif en permanence.

## 🌐 Filtrage par host/proxy

`config/packages/framework.yaml` restreint les hosts autorisés et déclare les en-têtes de confiance pour le reverse proxy Traefik (voir [Environnement d'exécution](../architecture/architecture-technique.md#-environnement-dexécution)) :

```yaml
trusted_hosts: ['%env(TRUST_HOST1)%', '%env(TRUST_HOST2)%']
trusted_proxies: '%env(TRUSTED_PROXIES)%'
trusted_headers: ['x-forwarded-for', 'x-forwarded-host', 'x-forwarded-proto', 'x-forwarded-port', 'x-forwarded-prefix']
```

`TRUST_HOST1`/`TRUST_HOST2` sont définis par environnement dans `.env.local` (jamais dans `.env` versionné).

## 🛡️ En-têtes de sécurité HTTP

Un scan ZAP actif complet (attack strength High, threshold Low, toutes règles) lancé le 16/10/2026 sur
l'environnement de développement local a confirmé l'absence de tout en-tête de sécurité HTTP applicatif (aucune alerte High par ailleurs — voir la note en fin de section). `App\EventSubscriber\SecurityHeadersSubscriber` (écoute `kernel.response`) corrige ce point :

| En-tête | Valeur | Pourquoi |
| --- | --- | --- |
| `Content-Security-Policy` | **env Prod uniquement** : `default-src 'self'; script-src 'self' 'nonce-<par requête>' 'strict-dynamic'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'`. **Absent en env  dev** (`kernel.debug=true`) | `script-src 'self'` seul (sans nonce) bloquait en réalité **tout** le JS applicatif en environnement de prod — voir la note dédiée ci-dessous, bug trouvé le 03/11/2026. `style-src` reste `'unsafe-inline'` en prod : 91 attributs `style="..."` inline répartis sur 24 fichiers Twig, refactor hors scope. `img-src` autorise `data:` (CSS applicatif et EasyAdmin). `frame-ancestors 'none'` + `X-Frame-Options: DENY` : double protection anti-clickjacking, aucun `<iframe>` dans l'appli donc aucun coût |
| `X-Frame-Options` | `DENY` | Filet pour les navigateurs qui ignorent `frame-ancestors` |
| `X-Content-Type-Options` | `nosniff` | Directive universellement sûre |
| `X-Powered-By` | retiré (`header_remove()`) | Émis par PHP lui-même (`expose_php`) avant que Symfony construise sa `Response` : pas présent dans `$response->headers`, donc pas retirable via `headers->remove()`. `bin/php-conf/php-855.ini` (`expose_php = Off`) documente la même intention côté configuration serveur pour un hébergeur qui partirait de ce fichier en environnement de prod |

!!! note "🔴 Bug : `script-src 'self'` bloquait tout le JS applicatif en environnement de prod (03/11/2026)"
    Signalé via la page de login : bouton « Afficher le mot de passe » totalement inopérant, 8 erreurs console sans détail, **aucune anomalie dans l'onglet Réseau** des DevTools (déjà rencontré par le passé — code inline + CSP).
    Cause confirmée en lisant `Symfony\Component\AssetMapper\ImportMap\ImportMapRenderer::render()` : asset-mapper rend `<script type="importmap">` (la table de résolution des imports) et le point d'entrée `<script type="module">import '...';</script>` **en inline** — jamais via `<script src="...">`. Un CSP `script-src 'self'` sans `'unsafe-inline'` ni nonce les bloque donc tous les deux, silencieusement (le blocage CSP d'un script inline n'émet aucune requête réseau, contrairement à un 404).
    Confirmé sur `/login` (`curl` sur le serveur de dev) : le rendu réel contient exactement `<script type="importmap">` et `<script type="module">import 'login';</script>`, sans attribut.
    **Fix** : un nonce (`App\Security\CspNonceProvider`, une valeur aléatoire par requête) est ajouté à `script-src` et injecté dans le corps de la réponse HTML sur ces 2 balises précises (`App\EventSubscriber\SecurityHeadersSubscriber::injectScriptNonce()`, remplacement ciblé — pas de nonce côté rendu Twig, `ImportMapRenderer` est une classe `@final` du composant asset-mapper, l'étendre casserait la règle PHPStan `class.extendsFinalByPhpDoc`). Un 3ᵉ bloc de script inline (le polyfill `es-module-shims`, conditionnel) est supprimé par ailleurs plutôt que couvert : `config/packages/asset_mapper.yaml`, `importmap_polyfill: false` — inutile sur les navigateurs réellement ciblés (tous supportent les import maps nativement depuis 2022-2023).

    <!-- markdownlint-disable MD046 -->
    **2ᵉ bug trouvé en testant le correctif ci-dessus** : une fois le nonce posé, le JavaScript restait non exécuté : `injectScriptNonce()` sortait toujours sans rien faire, car sa garde sur `Content-Type` contient `text/html` lisait une en-tête pas encore posée — `Response::prepare()` (qui pose ce `Content-Type` par défaut) est appelé par le listener natif `ResponseListener`, sur ce même événement `kernel.response`, à la même priorité (0) que notre propre subscriber : selon l'ordre réel d'exécution des deux, le nôtre pouvait s'exécuter avant. Garde retirée (inoffensif sur une réponse non HTML, les littéraux recherchés n'y apparaissent jamais).

    <!-- markdownlint-enable MD046 -->
    **3ᵉ bug, même test** : une fois le nonce réellement injecté dans les balises, le JS restait bloqué — Chromium headless donnait la raison exacte en console : `Loading the script 'data:application/javascript,' violates ... script-src`. AssetMapper charge les CSS importées en JS via un faux module `data:application/javascript,...` (mécanisme interne, non une ressource `'self'`), que `script-src 'self' 'nonce-...'` ne couvre pas. Ajout de `'strict-dynamic'` (CSP niveau 3) : un script porteur du nonce propage sa confiance à tout ce qu'il charge, quel que soit le schéma/l'origine ; les navigateurs qui ne le supportent pas retombent sur `'self'`. Revérifié en Chromium headless : plus aucune erreur CSP.

!!! note "SRI (Sub Resource Integrity) non implémenté — volontairement"
    Le scan a aussi signalé l'absence d'attributs `integrity`/`crossorigin` sur les balises `<script>`/`<link>`.
    Le SRI protège contre l'altération d'une ressource chargée depuis un **tiers** (CDN, hébergeur externe) :
    Ma-Moulinette ne charge aucune ressource tierce (pas de CDN, pas de Google Fonts, tout est chargé en même origine via asset-mapper/importmap), donc cette protection n'a pas d'objet ici.

!!! note "Résultat complet du scan ZAP du 16/10/2026"
    Aucune alerte High. Trois catégories relevées (`X-Debug-Token`, commentaires « suspicious » contenant `<!-- START of Symfony Web Debug Toolbar -->`, cookie de session `sf_redirect`) sont des artefacts de la **Web Debug Toolbar en mode dev**, déjà absente en production (blocs `when@prod:` de `config/packages/framework.yaml`) — pas des correctifs de code. L'alerte « Timestamp Disclosure » (un nombre à 10 chiffres coïncidant avec une plage de timestamp Unix plausible) a été triée et confirmée comme faux positif : les chaînes exactes rapportées n'apparaissent dans aucune réponse HTTP réelle (`/sitemap.xml` et `/vendor/autoload_runtime.php`, les deux 404 — aucune route de ce nom dans l'appli).

## 🧼 Sanitization du HTML externe (rapports ZAP)

La page [ZAP (DAST)](../application/zap.md) affiche la description, la solution et la référence de chaque règle ZAP déclenchée, directement fournies par le catalogue de règles de ZAP sous forme de HTML (`<p>...</p>`). Avant le 26/10/2026, ce HTML était rendu via `|raw` sans aucune neutralisation côté Symfony : un rapport malveillant (déposé via `POST /api/secure/zap/upload`, protégé par jeton mais pas par validation de contenu) aurait pu injecter du JavaScript exécuté dans le navigateur de l'utilisateur consultant la page.

Correctif : `App\Service\Zap\ZapIngester::findOrCreateRule()` passe ces 3 champs au composant [symfony/html-sanitizer](https://symfony.com/doc/current/html_sanitizer.html) (sanitizer nommé`app.zap_rule_text`, défini dans `config/packages/html_sanitizer.yaml`) **une seule fois, à l'ingestion**,
avant toute persistance en base — jamais au rendu. La liste blanche se limite à la seule balise `<p>`, sans attribut : sur l'ensemble des rapports ZAP réels inspectés (plusieurs scans distincts, plusieurs centaines d'alertes), ces 3 champs n'ont jamais contenu autre chose. Les templates (`zap/index.html.twig`, export PDF) peuvent donc utiliser `|raw` sans risque, le contenu étant déjà neutralisé en amont.

!!! warning "Ne pas réintroduire ces champs ailleurs sans repasser par ce sanitizer"
    `ZapRule::description`/`solution`/`reference` sont assainis une seule fois, à la création de la ligne — une ré-exposition (API, export, autre vue) doit soit réutiliser la valeur déjà en base (déjà sûre), soit repasser explicitement par `html_sanitizer.sanitizer.app.zap_rule_text` si la source change.

## 🧩 Rôles et hiérarchie

`config/packages/security.yaml` définit la hiérarchie de rôles suivante :

<!-- markdownlint-disable MD046 -->
```mermaid
flowchart TD
    NONE["ROLE_NONE (compte désactivé, aucun privilège)"]
    U["ROLE_UTILISATEUR (base - toute page privée hors périmètre restreint)"]
    U --> REFERENTIAL["ROLE_REFERENTIAL"]
    U --> COLLECTE["ROLE_COLLECTE"]
    U --> SUIVI["ROLE_SUIVI"]
    U --> BATCH["ROLE_BATCH"]
    U --> ACTUATOR["ROLE_ACTUATOR"]
    U --> SECURITY["ROLE_SECURITY"]
    U --> ACTIVITY["ROLE_ACTIVITY"]
    U --> SUPERVISION_CRON["ROLE_SUPERVISION_CRON"]
    U --> GESTIONNAIRE["ROLE_GESTIONNAIRE"]
    GESTIONNAIRE --> INTERNAL["ROLE_INTERNAL"]
    SECURITY --> SECURITY_ANALYTICS["ROLE_SECURITY_ANALYTICS"]
```
<!-- markdownlint-enable MD046 -->

!!! note "🧬 Hiérarchie à plat, pas en cascade"
    Contrairement à une hiérarchie classique où un rôle hériterait des droits d'un autre rôle métier, ici **tous les rôles fonctionnels héritent uniquement de `ROLE_UTILISATEUR`** — `ROLE_BATCH` n'inclut pas `ROLE_COLLECTE` par exemple. Seules deux chaînes existent : `ROLE_SECURITY_ANALYTICS → ROLE_SECURITY` et `ROLE_INTERNAL → ROLE_GESTIONNAIRE`.
    Un utilisateur qui doit accéder à plusieurs périmètres fonctionnels doit se voir attribuer chaque rôle explicitement.

`ROLE_NONE` est une sentinelle sans aucun privilège, utilisée pour les comptes désactivés ou pas encore affectés (notamment en jeu de données E2E).

## 🧱 Firewalls

Deux firewalls sont configurés :

| Firewall | Périmètre | Authentification |
| --- | --- | --- |
| `api` | `^/api` | Contexte partagé avec `main` (session), erreurs gérées par `App\Security\ApiSecurityHandler` (retour JSON, pas de redirection HTML) |
| `main` | `^/` | Formulaire de login + `App\Security\CustomAuthenticator` (authentification locale et LDAP, voir [Annuaire LDAP local](openldap-local.md)) |

Le firewall `main` applique un throttling de connexion : **3 tentatives par tranche de 15 minutes**. `remember_me` est désactivé. Un hook MFA (`two_factor:`, `scheb/2fa-bundle`) s'ajoute **après** une connexion réussie, indépendamment de `CustomAuthenticator` — seulement pour les comptes ayant activé le MFA (optionnel, voir [Double authentification (MFA)](../authentification/mfa.md)). Un `EventSubscriber` dédié (`MfaReenrollmentRequiredSubscriber`, sur `kernel.controller`) bloque en plus **toute** page tant qu'un ré-enrôlement MFA est exigé suite à une révocation par un gestionnaire (téléphone perdu) — un vrai garde-fou vérifié à chaque requête, contrairement au mécanisme `reset_password` qui n'est qu'une redirection ponctuelle au login.

## 🚦 Points d'accès (`access_control`)

```yaml
access_control:
    - { path: ^/logout, roles: PUBLIC_ACCESS }   # voir note ci-dessous (pare-feu lazy + 2FA en attente)
    - { path: ^/2fa, role: IS_AUTHENTICATED_2FA_IN_PROGRESS }   # challenge MFA, voir ci-dessous

    - { path: ^/api/public/, roles: PUBLIC_ACCESS }
    - { path: ^/api/secure/dependency-check/, roles: PUBLIC_ACCESS }   # protégé par token bearer dédié
    - { path: ^/api/secure/zap/, roles: PUBLIC_ACCESS }                # idem, ZapIngestTokenSubscriber
    - { path: ^/api/secure/npm-audit/, roles: PUBLIC_ACCESS }          # idem, NpmAuditTokenSubscriber
    - { path: ^/api/secure/, roles: ROLE_UTILISATEUR }

    - { path: ^/login, roles: PUBLIC_ACCESS }
    - { path: ^/register, roles: PUBLIC_ACCESS }
    - { path: ^/welcome, roles: PUBLIC_ACCESS }
    - { path: ^/plan-du-site, roles: PUBLIC_ACCESS }
    - { path: ^/mention-legal, roles: PUBLIC_ACCESS }
    - { path: ^/donnees-personnelles, roles: PUBLIC_ACCESS }
    - { path: ^/demo/indisponible, roles: PUBLIC_ACCESS }   # instance de démonstration

    - { path: ^/admin, roles: ROLE_UTILISATEUR }
    - { path: ^/, roles: ROLE_UTILISATEUR }
```

`/api/secure/dependency-check/*`, `/api/secure/zap/*` et `/api/secure/npm-audit/*` sont publiques **au sens Symfony** (`PUBLIC_ACCESS`) car leur authentification ne repose pas sur une session utilisateur mais sur un token bearer dédié, vérifié par un event subscriber distinct par scanner (`DependencyCheckTokenSubscriber`, `ZapIngestTokenSubscriber`, `NpmAuditTokenSubscriber`) — voir [Filtrage des appels API internes](../architecture/architecture-technique.md#-filtrage-des-appels-api-internes--apiclientheadersubscriber) pour le détail des mécanismes de sécurité API qui coexistent.

`IS_AUTHENTICATED_2FA_IN_PROGRESS` est un rôle virtuel posé par `scheb/2fa-bundle` : il n'autorise **que** la page de challenge MFA (`/2fa`), le temps que l'utilisateur saisisse son code — voir [Double authentification (MFA)](../authentification/mfa.md).

`^/logout` en `PUBLIC_ACCESS` est nécessaire à cause d'une interaction entre le pare-feu `lazy` et le MFA en
attente : dès qu'une route n'est pas `PUBLIC_ACCESS`, le pare-feu lazy force une évaluation immédiate d'`access_control`
avant même de laisser une chance au gestionnaire de déconnexion de répondre — un `TwoFactorToken` (2FA en attente)
n'ayant pas `ROLE_UTILISATEUR`, `/logout` était refusé et renvoyait sur `/2fa` au lieu de déconnecter.

Au-delà de `ROLE_UTILISATEUR` (accès de base à toute page privée), certaines fonctionnalités exigent un rôle fonctionnel supplémentaire, vérifié au niveau du controller (`#[IsGranted(...)]` ou `$this->isGranted(...)`) :

| Fonctionnalité | Rôle requis | Vérifié dans |
| --- | --- | --- |
| Collecte manuelle d'un projet | `ROLE_COLLECTE` | `ApiCollecteController` |
| Traitement batch (page + actions) | `ROLE_BATCH` | `BatchController`, `ProfilingController`/`ProfilingApiController` |
| Collecte Actuator (Spring Boot) | `ROLE_ACTUATOR` | `ActuatorController` |
| Page Activité SonarQube (affichage + actions) | `ROLE_ACTIVITY` | `ActivityController`, `ApiActivityController` |
| Toutes les pages DependencyCheck | `ROLE_SECURITY` | `DependencyCheckPageController` (attribut de classe) |
| Vue transverse multi-projets DependencyCheck | `ROLE_SECURITY_ANALYTICS` | `isAnalyticsMode()` (`DependencyCheckPageController`) |
| Toutes les pages npm audit | `ROLE_SECURITY` | `NpmAuditPageController` (attribut de classe) |
| Vue cross-projets par paquet npm audit | `ROLE_SECURITY_ANALYTICS` | `NpmAuditPageController::paquets()` (attribut de méthode) |
| Mise à jour du référentiel (projets/tags, Accueil) + Quality Profiles | `ROLE_REFERENTIAL` | `ApiAccueilController`, `ApiProfilController` |
| Supervision des traitements planifiés (pastille/switch cron) | `ROLE_SUPERVISION_CRON` | `CronSupervisionController` (attribut de classe) |
| Gestion des portefeuilles (actions Ajax) | `ROLE_BATCH` | `PortefeuilleAjaxController` |
| Statistiques d'utilisation transverses | `ROLE_INTERNAL` | `StatistiqueController` |
| Journal d'administration (logs applicatifs) | `ROLE_INTERNAL` | `AdminLogController` |
| Journal des changements de rôle | `ROLE_INTERNAL` | `UserRoleLogController` |
| CRUD Utilisateur / Groupe Utilisateur / Groupe Fonctionnel (back-office) | `ROLE_GESTIONNAIRE` (EasyAdmin) | `UtilisateurCrudController`, `GroupeUtilisateurCrudController`, `GroupeFonctionnelCrudController` |
| CRUD Portefeuille / Batch (back-office) | `ROLE_BATCH` (EasyAdmin) | `PortefeuilleCrudController`, `BatchCrudController` |

!!! note "✅ Renforcement : contrôle de rôle strict sur les 5 CRUD EasyAdmin"
    5 contrôleurs ne portaient **aucune restriction de rôle côté serveur** : seul `admin/home.html.twig` masquait leur carte d'accès sur la page d'accueil du back-office (`is_granted('ROLE_GESTIONNAIRE')`/`is_granted('ROLE_BATCH')`), un filtrage purement cosmétique — la route restait accessible par URL directe à tout compte `ROLE_UTILISATEUR` (le rôle minimal exigé par `access_control` sur `^/admin`).
    **Corrigé** en ajoutant `#[IsGranted(...)]` sur chacun des 5 contrôleurs, alignés sur le rôle déjà voulu par la page d'accueil — désormais une requête sans le rôle requis reçoit un **403** avant même d'atteindre la moindre logique métier, au lieu de dépendre du seul masquage de l'interface.
    Voir [Gestion des utilisateurs](../back-office/utilisateur.md) pour le détail de l'impact découvert (désactivation de compte sans contrôle de rôle).

!!! caution "⚠️ Cette liste n'est pas exhaustive"
    De nouvelles fonctionnalités peuvent introduire de nouvelles restrictions de rôle sans que cette page soit mise à jour immédiatement.
    En cas de doute sur le rôle requis par une page, chercher `#[IsGranted]` ou `isGranted(`/`denyAccessUnlessGranted(` dans le controller concerné — c'est la source de vérité.
    **Ne jamais se fier au seul masquage d'une carte ou d'un lien dans l'interface** (`home.html.twig`, menu latéral) : ce n'est qu'un confort d'affichage, pas une garantie de contrôle d'accès — voir le renforcement ci-dessus.

## 🎓 Jetons de navigation vs sécurité réelle (démonstration boîte noire)

Plusieurs pages (Suivi, Répartition, COSUI, OWASP, Clean Code) sont ouvertes depuis un bouton JavaScript qui construit une URL du type `?token=...` — un encodage **ROT13 + Base64** de la clé Maven (`salt|maven_key`), décodé côté serveur par une méthode `decodeToken()` dupliquée dans chaque contrôleur concerné.

**Pourquoi une URL et pas un vrai appel sécurisé ?** Une route Symfony déclarée en `GET` n'a pas de corps de requête exploitable pour transporter un paramètre applicatif, et une navigation classique (`<a href>`, `location.href = ...`) ne permet pas d'ajouter un en-tête HTTP personnalisé — la seule façon de transmettre la clé du projet est donc la chaîne de requête de l'URL.
Le jeton n'est **pas conçu comme un mécanisme de sécurité** : c'est une réponse à cette contrainte mécanique du GET, et un confort (éviter d'afficher `?maven_key=fr.example:mon-projet` en clair dans la barre d'adresse).

!!! tip "Pourquoi ROT13 et pas du sha256+clé symétrique ?"
    Dans tous les cas, à défaut d'utiliser une clé externe, un Vault ou un provider de sécurité, il sera toujours possible de lire le code sur le dépôt GitHub, ou directement depuis son navigateur en éditant le code JS. Pourquoi utiliser un mécanisme aussi complexe pour arriver au même résultat ?
    L'objectif n'est **pas** de bloquer l'IDOR par le token lui-même — cette protection-là vient des contrôles serveur (cf. plus bas), pas de l'encodage choisi. Le seul but ici est d'éviter d'exposer la clé du projet en clair dans l'URL, par confort. ROT13 est donc largement suffisant pour ce simple objectif d'obfuscation, et c'est amusant à coder.

!!! note "🧪 Vérification empirique en boîte noire (sans lire le code)"
    Trois appels `curl` strictement anonymes (aucun cookie de session, aucune connexion préalable) contre l'application locale :

```text
$ curl -s -D - -o /dev/null http://localhost:8000/suivi
HTTP/1.1 302 Found
Location: /login

$ curl -s -D - -o /dev/null "http://localhost:8000/suivi/set?token=<jeton_forgé_au_hasard>"
HTTP/1.1 302 Found
Location: /login

$ curl -s -X POST -H "Content-Type: application/json" \
        -d '{"maven_key":"fr.ma-moulinette:ma-moulinette"}' \
        http://localhost:8000/api/secure/suivi/version/liste
{"code":403,"message":"[API-Credential] 🚫 Accès interdit : client non autorisé."}
```

Dans les 3 cas, **aucun contrôleur métier n'est exécuté** (ni `SuiviController::suivi()`/`setSession()`, ni `ApiSuiviController`), mais pas par le même mécanisme : les 2 premiers appels (pages web) sont interceptés par le pare-feu `main` (redirection `/login`, aucune session), tandis que le 3ᵉ (`/api/secure/*`) est bloqué en amont par `ApiClientHeaderSubscriber` (vérification Origin/Referer/`X-Internal-Front`, voir [Filtrage des appels API internes](../architecture/architecture-technique.md#-filtrage-des-appels-api-internes--apiclientheadersubscriber)) — un event subscriber distinct du pare-feu, pas `App\Security\ApiSecurityHandler`.

Dans les 3 cas, le jeton n'est jamais lu ni décodé, qu'il soit valide, forgé au hasard, ou absent. C'est exactement la même réponse qu'on obtienne un jeton correctement formé ou une suite de caractères aléatoire : **le contenu du jeton ne change rien tant qu'aucune session authentifiée n'est présente.**

**Ce qui protège réellement l'accès** (indépendamment du jeton) :

1. **Le pare-feu Symfony** (`access_control`, voir ci-dessus) — une session authentifiée valide (`ROLE_UTILISATEUR` a minima) est exigée pour atteindre la moindre route `^/` ou `^/api/secure/`.
2. **Les contrôles serveur par rôle/périmètre**, exécutés seulement *après* le pare-feu, pour l'utilisateur *authentifié* réel : `ROLE_COLLECTE` sur Répartition, `listeProjet()` (appartenance au groupe fonctionnel) sur Suivi.
   Ces contrôles s'appliquent que la clé Maven soit arrivée via un jeton, une session, ou un paramètre en clair — le canal de transport n'a aucune incidence sur eux.

Un attaquant capable de forger un jeton valide (après rétro-ingénierie du JS, triviale avec les outils de développement du navigateur) n'obtient donc **rien de plus** qu'un utilisateur qui taperait l'URL à la main : il lui faut de toute façon une session authentifiée légitime, et cette session reste bornée à son propre périmètre par les contrôles du point 2.

## 🛡️ Routes publiques et jeton client (`/api/public/*`)

Les routes `/api/public/*` sont ouvertes (`PUBLIC_ACCESS`) : celles qui déclenchent un traitement (`/api/public/traitement/automatique/liste`, `/api/public/traitement/automatique/start`) sont protégées par le jeton `API_CLIENT_TOKEN` transmis dans le corps JSON (`token`).
La vérification est centralisée dans `AppSecurityClientTokenVerifier` (retour `ResultatJeton`) :

| Situation | Résultat | Réponse HTTP |
| --- | --- | --- |
| Jeton attendu absent, vide ou égal à `changeme` | `Desactive` (**échec fermé**) | `503`, journal `critical` |
| Jeton fourni absent, vide ou différent | `Refuse` | `403`, journal `error` (adresse IP seule) |
| Jeton identique | `Valide` | traitement exécuté |
| Corps JSON qui n'est pas un objet | — | `400` (plus d'erreur 500) |

- **Comparaison à temps constant** (`hash_equals`) : l'ancienne comparaison `!==` laissait passer la chaîne vide face à un jeton attendu vide, et faisait fuiter des informations par le temps de réponse.
- **Le jeton fourni n'est jamais écrit dans les journaux** : la charge utile journalisée est copiée sans la propriété `token`.
- **Même valeur sentinelle** (`changeme`) que les dépôts de rapports (Dependency-Check, ZAP) : un seul comportement « fermé » dans toute l'application (test de contrat dans `ClientTokenVerifierTest`).
- **Healthcheck public** (`/api/public/healthcheck/status`) : en cas d'échec, la réponse est `503` avec un message générique (« Le service est temporairement indisponible. ») ; le détail (état de la base, nom de table) n'est écrit que dans les journaux, la route étant visible de tout visiteur anonyme.

## 🔑 Hachage des mots de passe

Algorithme **bcrypt**, coût 13 en production/développement (`config/packages/security.yaml`). En environnement de test, le coût est abaissé au minimum (`cost: 4`) pour ne pas ralentir la suite de tests — voir [Tests unitaires](test-unitaire.md).

## 🔐 Jetons d'authentification SonarQube

Ma-Moulinette appelle l'API SonarQube avec deux jetons distincts, définis en `.env.local` :

| Variable | Utilisé par | Type de jeton attendu |
| --- | --- | --- |
| `SONAR_TOKEN` | Collecte standard (`ApiCollecteController`, `BatchCollecteInformationProjetController`, etc.) — appels `/api/measures/*`, `/api/issues/*`, `/api/project_analyses/search`... | **Jeton personnel (User Token)** |
| `SONAR_ACTIVITY_TOKEN` | Page [Activité SonarQube](../application/activite.md) — appel `/api/ce/activity` | **Jeton personnel (User Token)**, compte **administrateur** (permission « Administer System ») |

!!! caution "⚠️ Les jetons d'analyse (projet ou global) ne conviennent PAS pour ces appels"
    Depuis SonarQube 2025/2026, trois portées de jeton existent : **jeton d'analyse de projet**, **jeton d'analyse globale**, et **jeton personnel (utilisateur)**.
    Les deux premiers sont conçus **uniquement pour pousser des résultats d'analyse** (`sonar-scanner ... -Dsonar.token=...`) — ils n'ont **pas accès aux endpoints Web API de lecture** (mesures, issues, historique des tâches, etc.), quelle que soit leur portée.
    Un jeton d'analyse globale a ainsi provoqué un `403 Insufficient privileges` sur `/api/project_analyses/search` (incident `tetris:TetrisGame`, 2026-07-15) — passer à un jeton d'analyse **projet** ne change rien au problème, car **la nature du jeton** (analyse vs personnel) est en cause, pas sa portée.
    Seul un **jeton personnel**, généré depuis *My Account → Security* d'un compte utilisateur ayant les permissions nécessaires sur le(s) projet(s) concerné(s) (a minima *Browse*), fonctionne de façon fiable pour ces appels.

## 🖍️ Filtrage côté Twig et controllers

Dans les templates Twig :

```twig
{% if is_granted('ROLE_UTILISATEUR') %} ... {% endif %}
{% if is_granted('ROLE_GESTIONNAIRE') %} ... {% endif %}
```

Dans les controllers, par attribut ou par appel explicite :

```php
#[IsGranted('ROLE_UTILISATEUR')]
```

```php
$this->denyAccessUnlessGranted(
    "ROLE_BATCH",
    null,
    "L'utilisateur essaye d'accéder à la page sans avoir le rôle ROLE_BATCH"
);
```

## 📚 Pour aller plus loin

- [Architecture technique](../architecture/architecture-technique.md) : filtrage des appels API internes, rôles vs. architecture globale.
- [Annuaire LDAP local](openldap-local.md) : authentification LDAP/AD en complément du compte local.

-**-- FIN --**-

[Retour au menu principal](/index.html)
