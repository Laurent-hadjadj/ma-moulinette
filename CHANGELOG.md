# Changelog

Toutes les évolutions notables de Ma-Moulinette sont documentées dans ce fichier.

Le format est basé sur [Keep a Changelog](https://keepachangelog.com/fr/1.1.0/), et ce projet adhère (au mieux, l'historique antérieur à cette convention restant dans son style d'origine) au [Semantic Versioning](https://semver.org/lang/fr/).

## [2.12.0] - 04-12-2026

### Ajouté

- **Dependency-Check — page KPI : nouveau tableau + graphique « Répartition des socles par version »** (nom de l'archétype, version simplifiée, nombre, fréquence), limités aux applications ayant un socle d'entreprise déclaré. Une version dont l'étiquette n'est pas `RELEASE` (`SNAPSHOT`, `RC*`...) est signalée en rouge foncé avec ⚠️, dans le tableau comme sur le graphique — règle de gouvernance : ces étiquettes sont interdites en production, pas un simple indicateur bas. Vue adoption/conformité des releases, distincte des sections CVE existantes du Dashboard (« Synthèse par socle », « Distribution archétype × socle »).
- **Statistiques (`/statistiques/projet`) — nouvelle colonne « Socle »**, juste après la colonne Version : version simplifiée du socle d'entreprise (Dependency-Check) + pastille carrée de couleur pastel par type d'archétype (tooltip sur la pastille : version brute). Légende au-dessus du tableau (pastille + nom de l'archétype), sur 2 colonnes en largeur moyenne, limitée aux 8 socles les plus fréquents parmi les projets affichés. Un projet sans scan Dependency-Check (ou sans socle déclaré) affiche un simple tiret, sans bloquer le reste de la page.
- **Connexion — les messages d'erreur précis passent par le système de message flash plutôt que par le bloc d'erreur générique du formulaire** : nouvelle sous-classe `App\Security\PreciseAuthenticationException`, levée par `CustomAuthenticator` pour les messages qui identifient précisément la situation (compte désactivé, compte inexistant, annuaire d'entreprise indisponible, compte créé en attente d'habilitation). `onAuthenticationFailure()` route désormais ces messages vers `addFlash()` (bandeau dismissible `_message.html.twig`, déjà utilisé sur les autres pages de l'application, sans limite pratique de longueur), et laisse les messages volontairement imprécis (« Identifiant ou mot de passe incorrect ») sur le mécanisme `error.messageKey` existant, inchangé.

### Corrigé

- **Connexion — un compte local désactivé était traité exactement comme un compte inexistant** : le lookup local filtrait sur `courriel` ET `actif = true`, si bien qu'un compte désactivé et un compte réellement inexistant produisaient tous les deux une absence de résultat, et tombaient tous les deux dans une tentative de bind LDAP — avec, en pratique, le même message générique « identifiant ou mot de passe incorrect », sans jamais indiquer qu'un compte existait réellement mais était désactivé. Corrigé : le statut du compte est désormais vérifié explicitement avant toute tentative (locale ou LDAP) ; un compte désactivé affiche directement « Votre compte a été désactivé. Merci de contacter un gestionnaire de l'application. » et ne déclenche plus aucun bind LDAP — ce qui limite aussi le risque de verrouillage de compte ou de blocage d'IP côté annuaire d'entreprise en cas de tentatives répétées sur un compte déjà désactivé.
- **Connexion — une panne de l'annuaire d'entreprise (serveur LDAP injoignable) était confondue avec un rejet explicite d'identifiants** : les deux situations renvoyaient le même message, y compris pour un utilisateur purement local ayant simplement tapé un mauvais mot de passe — l'exposant à tort à un message mentionnant une infrastructure qu'il n'utilise peut-être même pas, et masquant le vrai problème : une panne LDAP ne veut pas dire la même chose selon qu'un compte local existe ou non. Corrigé : la panne réseau (`Symfony\Component\Ldap\Exception\ExceptionInterface`, hors rejet explicite `InvalidCredentialsException`) est désormais traitée comme un cas distinct. Avec un compte local actif existant, le message reste volontairement imprécis (« identifiant ou mot de passe incorrect »), sans jamais mentionner l'annuaire. Sans aucun compte local, un nouveau message reconnaît honnêtement l'impossibilité de vérifier, plutôt que d'affirmer à tort qu'aucun compte n'existe alors que le serveur n'a simplement pas répondu.
- **Messages d'authentification — plusieurs incohérences de formulation** : un préfixe de debug `[InvalidCredentialsException]` restait visible par l'utilisateur sur une des 3 variantes du message générique « identifiant ou mot de passe incorrect » (retiré, les 3 variantes affichent désormais exactement le même texte) ; le message d'auto-provisioning utilisait des apostrophes typographiques alors que tous les autres messages du fichier utilisent l'apostrophe droite (uniformisé) ; le terme « administrateur local », qui ne correspond à aucun rôle réel de l'application, a été remplacé par « gestionnaire de l'application » dans les 4 messages précis — cohérent avec `ROLE_GESTIONNAIRE`, seul rôle habilité à activer un compte et lui attribuer des rôles (`UtilisateurCrudController`).
- **Page Activity — message « SonarQube a des analyses plus récentes que la base » affiché en permanence** : ce message comparait la base à la dernière tâche SonarQube, alors que `app:activity:collecte` s'arrête toujours à hier (J-1) par conception — dès qu'une analyse tournait aujourd'hui, l'écart était positif en permanence, un faux « retard » jamais résolu en cliquant sur « Recalculer les statistiques » (qui ne rappelle pas SonarQube). Le message s'appuie désormais sur le heartbeat réel de la commande (`var/health/app-activity-collecte.txt`, le même que la page de supervision des traitements planifiés) : à jour si la commande a tourné dans les dernières 26h, sinon vrai avertissement de panne, invitant à consulter cette page.
- **Page Activity — le bloc « Hier (par heure) » était vide le lundi, alors que vendredi avait de vraies données** : le bloc regardait strictement hier (J-1) ; le lundi, hier est dimanche, généralement sans aucune analyse SonarQube (pas d'activité le week-end). Le bloc affiche désormais la distribution horaire du **dernier jour réellement collecté** (jamais après hier), vendredi dans cet exemple, au lieu d'un dimanche systématiquement vide.
- **Page Activity — le tableau « Cette semaine » donnait l'impression de ne jamais avoir les données du jour, et apparaissait entièrement vide le lundi matin** : le tableau listait lundi → aujourd'hui, or aujourd'hui n'est jamais collecté par construction — sa dernière ligne affichait donc systématiquement 0, et le lundi matin, la semaine en cours (lundi → dimanche = hier) n'avait souvent encore aucune donnée du tout, rendant le tableau entièrement vide. Le tableau (renommé « Semaine », titre dynamique reflétant la période réellement affichée) s'arrête désormais à hier au plus tard et bascule automatiquement sur la dernière semaine ayant des données si la semaine en cours n'en a encore aucune. Le bloc « Top 8 projets » associé porte sur cette même semaine, pour rester cohérent.
- **Page Activity — le tableau « Semaine » pouvait se réduire à une seule journée** (ex. « Semaine du 30/11 au 30/11 ») : la borne haute du tableau était le dernier jour avec des données lui-même, qui peut tomber un lundi — jour où la semaine n'a encore qu'une seule journée collectée. Une semaine calendaire fait pourtant toujours 7 jours, qu'elle ait ou non déjà des données sur tous ses jours. Le tableau couvre désormais systématiquement du lundi au dimanche de cette semaine ; lundi à vendredi restent zero-fill (affichés même à 0), tandis que samedi et dimanche ne sont affichés que s'ils portent une vraie analyse — une analyse le week-end reste exceptionnelle mais possible, et ne doit jamais être masquée si elle a réellement eu lieu (demande explicite de l'utilisateur).
- **Page Activity — le tableau « Ce mois (par semaine) » affichait 0 pour la semaine à cheval sur le mois précédent**, alors que le tableau « Semaine » juste au-dessus montrait de vraies données pour les mêmes jours (ex. semaine 49 = 30/11 → 06/12 : seul le 1er décembre tombe dans le mois calendaire, mais la semaine ISO démarre le 30 novembre). Cause : le regroupement par semaine partait du 1er du mois, qui ignore les jours de la semaine tombant avant cette date. Corrigé par une requête dédiée, bornée au lundi de la 1re semaine ISO du mois plutôt qu'au 1er du mois lui-même — le Top 8 projets du mois (période calendaire stricte) n'est pas concerné, et reste inchangé.
- **`ActivityRepositoryTest::testDistributionHoraireJourGroupeParHeure()` ne nettoyait jamais les lignes qu'il insérait** (préfixe `AY_test_horaire_*`, datées du jour de l'exécution), contrairement à toutes les autres suites de tests de ce domaine — trouvé en vérifiant les 3 correctifs ci-dessus (ces lignes orphelines, datées « hier » à l'exécution suivante de la suite, faussaient les tests du bloc horaire/semaine en faisant croire à de vraies analyses récentes). `tearDown()` supprime désormais ces lignes.
- **Dependency-Check — le socle (`X-Parent-Label`/`X-Parent-Version`/`X-Archetype-Version`) envoyé par la CI pouvait être silencieusement perdu**, page mutualisables : sélecteur de filtre par socle toujours vide malgré un socle bien enregistré dans la queue. Cause : `DependencyCheckIngester::ingest()` calcule l'idempotence sur `(groupe, artefact, version, date de scan interne au rapport)` — si un scan existe déjà pour ce triplet exact (ex. rapport ré-uploadé après ajout du socle à la CI, sans que le rapport DependencyCheck lui-même ait été régénéré), le code retournait l'existant tel quel, sans jamais regarder si la nouvelle entrée de queue apportait un socle différent. Corrigé : le socle de la nouvelle entrée est désormais synchronisé sur le scan existant s'il est renseigné et différent (une entrée sans socle ne peut jamais effacer un socle déjà connu).
- **Dependency-Check — page Historique d'une application (`/dependency-check/projet/{group}/{artifact}/history`) difficile à lire pour une application scannée plusieurs fois par jour** : jusqu'à 15 scans d'une même version SNAPSHOT pouvaient apparaître le même jour, noyant le tableau. Le tableau n'affiche désormais qu'une ligne par jour calendaire (le dernier scan du jour, avec le nombre de scans réels indiqué sous la date), et masque par défaut les jours sans aucun changement vs le jour précédent affiché (case à cocher pour tout revoir). Le graphique d'évolution reste sur l'historique brut (tous les scans), inchangé.
- **Dependency-Check — page Historique : cocher « Afficher aussi les jours sans changement » ne faisait rien de visible sur un projet scanné plusieurs fois par jour**, sur un projet réel (20 scans répartis sur 5 jours, certains jours partageant les mêmes compteurs de CVE). Cause : le regroupement par jour calendaire (ci-dessus) est inconditionnel — les scans répétés à l'intérieur d'une même journée ne sont jamais visibles, case cochée ou non, puisque la case ne portait que sur des **jours entiers** identiques au jour précédent, jamais sur les scans qui les composent. Cochée, la page bascule désormais sur l'historique brut (1 ligne par scan réel, deltas recalculés entre scans consécutifs) pour que ces doublons intra-journée deviennent enfin visibles ; décochée, le comportement (1 ligne par jour) est inchangé.
- **Dependency-Check — un même socle d'entreprise pouvait apparaître sous 2 libellés différents dans les sélecteurs (mutualisables, dashboard)** : un défaut de parsing du `pom.xml` côté script CI faisait parfois envoyer `groupId:artifactId` (ex. `fr.exemple:java-config`) au lieu du seul `artifactId` dans l'en-tête `X-Parent-Label`, créant un doublon selon que la CI envoyait le groupId ou non. Corrigé à l'injection (`SocleVersionParser::normalizeParentLabel()`, groupId retiré systématiquement) + script de rattrapage pour les lignes déjà en base (`php bin/console app:dc:normalize-parent-label [--dry-run]`). À l'affichage, les sélecteurs ne montrent plus que l'archétype et une version simplifiée (étiquette `-RELEASE`/`.RELEASE` retirée) plutôt que le couple brut `parent_label@parent_version`.
- **npm audit — un rapport `.tgz` réel était rejeté en 400 (« JSON invalide »)** : même défaut que celui déjà corrigé sur Dependency-Check (ci-dessus), jamais reporté sur ce second pipeline d'ingestion. `NpmAuditPayloadDecoder::probeGzipForTar()` utilisait `gzdecode($body, 512)`, qui échoue en bloc dès que la taille décompressée dépasse 512 octets — systématique pour un vrai rapport. Le `.tgz` était alors mal détecté comme simple gzip, et le tar binaire brut atterrissait dans le parseur JSON. Corrigé par la même API d'inflation incrémentale (`inflate_init`/`inflate_add`) que `PayloadDecoder` (DC).
- **Page Projet — le dénombrement des violations (bloc « Qualité ») faussait la perception réelle d'un projet** en comptant les violations de sévérité INFO comme les autres, alors qu'une INFO ne représente généralement pas un vrai défaut (souvent liée à une règle d'entreprise). Cette distinction « réel (hors INFO) / total SonarQube » existait déjà pour les mauvaises pratiques (code smell) seules : l'emplacement était bien prévu dans le gabarit pour les bugs, mais le calcul backend manquait (valeur figée sur `-`) ; rien n'existait pour les vulnérabilités. Corrigé pour les 3 types ET pour le total général des violations — la valeur brute SonarQube reste affichée en parallèle, jamais masquée. Nouveau code couleur d'origine (🔵 Ma-Moulinette hors INFO / ⚪ SonarQube total) avec légende et infobulles, appliqué aux deux présentations de la page Projet (classique et tuiles). Le commentaire affirmant qu'une sévérité INFO « n'a pas de dette technique associée » a été corrigé : c'est une simplification du décompte affiché, pas une propriété vérifiée de la dette technique SonarQube (`sqale_index`), que Ma-Moulinette ne recalcule jamais par sévérité.

### Tests

- `CustomAuthenticatorTest` : 21 tests (4 nouveaux dans ce lot) couvrant les 3 cas de connexion revus (compte inexistant/désactivé/actif), la distinction panne LDAP/rejet explicite d'identifiants, et le routage flash vs bloc d'erreur générique selon le type d'exception levée (`PreciseAuthenticationException` vs `CustomUserMessageAuthenticationException`).
- `ActivityControllerTest` : 2 nouveaux tests sur le message de fraîcheur (heartbeat récent → message « à jour », heartbeat périmé → avertissement de panne).
- `ActivityControllerIndexTest` : test sur le repli du bloc horaire vers le dernier jour avec des données ; 3 tests sur le tableau « Semaine » (couverture systématique des 7 jours lundi-dimanche avec masquage du week-end vide, affichage du week-end quand il porte une vraie analyse, bascule sur la semaine précédente quand la semaine en cours est vide) ; 1 test sur le tableau « Ce mois (par semaine) » (inclusion des jours du mois précédent dans la 1re semaine ISO à cheval sur 2 mois).
- `CronSupervisionGuardTest` : 2 nouveaux tests sur la nouvelle méthode `lastRun()` (sentinelle si jamais exécutée, lecture du heartbeat réel écrit par `guard()`).
- `DependencyCheckIngesterIntegrationTest` : 2 nouveaux tests sur la synchronisation du socle lors d'un ingest idempotent (apport d'un nouveau socle, non-effacement d'un socle déjà connu par une entrée sans header).
- `DependencyCheckPageControllerTest` (Unit) : 3 nouveaux tests sur la page Historique (fusion de plusieurs scans du même jour en 1 ligne, masquage/affichage des jours sans changement, et la vue détaillée 1 ligne/scan révélée par `?show_no_change=1` sur un jour à plusieurs scans). `DependencyCheckPageControllerTest` (Integration) : 1 nouveau test bout-en-bout sur ce même correctif (requête HTTP réelle avec/sans `show_no_change=1`).
- `ApiPeintureControllerTest` : 1 nouveau test sur le calcul « réel » (hors INFO) des bugs/vulnérabilités/mauvaises pratiques, avec des valeurs distinctes par sévérité reprenant un cas réel.
- `NpmAuditPayloadDecoderTest` : 1 nouveau test de régression sur un vrai `.tgz` (> 512 octets décompressés), construit via `PharData`, qui échoue sur l'ancien `gzdecode($body, 512)` et passe avec le correctif.
- `StatistiqueControllerTest` : 3 nouveaux tests sur la colonne « Socle » (légende triée par fréquence avec couleurs distinctes par archétype, absence d'entrée pour un projet sans scan Dependency-Check, limite de la légende à 8 entrées au-delà de 8 archétypes distincts). `DcScanRepositoryTest` : 3 nouveaux tests sur `findLatestSocleByMavenKeys()` (entrée vide, mappage par maven_key, repli sur tableau vide en cas d'erreur base).

### Documentation

- `authentification/authentification.md` : diagramme Mermaid du flux de connexion entièrement revu (3 cas compte inexistant/désactivé/actif, distinction panne LDAP/rejet d'identifiants), nouveau tableau récapitulatif des 14 messages possibles avec leur canal d'affichage (flash/bloc d'erreur générique), notes de correction.
- `application/activite.md` : chemin de fer, tableaux des 2 blocs et des messages flash mis à jour pour l'ancrage sur le dernier jour avec des données et le message basé sur le heartbeat.
- `application/projet.md` : nouvelle note sur le dénombrement réel/total des violations (3 types + total), le code couleur d'origine, et la nuance sur la dette technique/complexité.
- Statistiques régénérées via `app:admin:refresh-stats` et `composer test:coverage` (5 045 tests / 13 150 assertions, 82,54 % de lignes couvertes).

## [2.11.0] - 29-11-2026

### Ajouté

- **Page de supervision des traitements planifiés** (`/admin/supervision-cron`, nouveau rôle `ROLE_SUPERVISION_CRON`) : liste des 12 commandes exécutées via Supercronic (`docker/etc/cron/ma-moulinette`) avec, pour chacune, sa dernière exécution réelle, une pastille vert/gris (à jour / en retard ou jamais exécutée, seuil propre à chaque commande selon sa fréquence attendue), et un switch pour la désactiver sans toucher à la crontab ni redéployer. Accessible depuis une nouvelle tuile sur la page d'accueil EasyAdmin, au même niveau que « Préférences »/« Log ».
  - **Détection « Supercronic appelle-t-il bien cette commande ? »** : chaque commande écrit, dès son invocation (avant toute autre logique, qu'elle soit active ou non), un fichier *heartbeat* (`var/health/<commande>.txt`, juste une date) — répond à une question différente de « le traitement a-t-il réussi » : une crontab cassée ou un conteneur arrêté se voit immédiatement (pastille grise), indépendamment du résultat métier. Absence de fichier = traitée comme la sentinelle `01/01/1980 00:00:00` (jamais besoin de pré-créer les fichiers).
  - **Désactivation silencieuse** : une commande désactivée sort en succès (le job Supercronic ne remonte jamais en erreur) sans exécuter son traitement métier, avec un message loggé sur le channel `cron` existant. Nouveau service `CronSupervisionGuard`, un seul point d'appel par commande (ping + vérification du flag en un seul appel) pour éviter qu'une future commande n'en câble qu'une moitié.
  - Nouvelle table `cron_supervision` (une ligne par commande, absence de ligne = actif par défaut — une commande jamais encore configurée continue de fonctionner normalement).
  - `ROLE_SUPERVISION_CRON` marqué sensible (`RoleManagerService::ROLES_SENSIBLES`, comme `ROLE_BATCH`/`ROLE_ACTUATOR`) : seul un éditeur `ROLE_INTERNAL` peut l'accorder, puisqu'il permet de désactiver des traitements de production.
- **Page de liste Dependency-Check (`/dependency-check`) et rapport PDF projet — amélioration UX**, demandée une fois le volume réel de production atteint sur ce module.
  - Liste : tri par nom de projet (au lieu du groupe Maven), colonne Projet sur 2 lignes (nom + groupe), nouvelle pastille de version colorée par nature (bleu release, violet RC, marron snapshot, gris autre — remplace le badge « Pas de release ingérée »), colonnes CRITICAL/HIGH/MEDIUM/LOW centrées avec une largeur unique.
  - Liste, rapport invisible dans la liste malgré sa page détail accessible : nouveau badge « 🔧 dev plus récent » sur une ligne release lorsqu'une version SNAPSHOT/RC plus récente a bien été ingérée mais reste masquée par le choix délibéré de la vue Pilotage de toujours préférer la release (comportement existant, pas un bug — la version dev reste consultable via le toggle « Suivi (dev) »). Le badge rend ce masquage visible plutôt que silencieux, avec le numéro de version exact au survol.
  - Rapport PDF (page de synthèse executive) : Top dépendances vulnérables 5→7 lignes (8 débordait sur la page suivante) avec une nouvelle colonne « Dont critique », Top CWE 5→10, nouveau tableau « Top 10 des familles de dépendances » (Spring Framework, Spring Boot désormais distinct, Jackson, Apache CXF...) avec le détail des dépendances par famille, triées par volume de CVE (pas par CVSS) — la famille « Autres » reste toujours en dernière ligne.
- **Page Activity (`/activity`) — ajustements** : Top 10 des pics d'analyse avec des dates « en lettres » (`Lundi 24 novembre` au lieu de `24/11/2026`, table et graphique partageant la même donnée) ; Top 8 projets (semaine/mois) avec le nom complet du projet affiché au survol quand il est tronqué par l'ellipsis existante.
- **Page Activity — nouveau bouton « Lancer la collecte »** : invoque directement `app:activity:collecte` (même pipeline que le cron nocturne, y compris le garde-fou `CronSupervisionGuard`) sans passer par le serveur — pour rattraper un retard sans attendre la nuit suivante. Comme en mode CLI/cron, la fenêtre de collecte s'arrête toujours à hier (J-1) : la journée en cours n'est jamais collectée, même déclenché manuellement — documenté explicitement pour éviter toute confusion.

### Corrigé

- **`app:dependency-check:*` — upload d'un rapport `.tgz` réel rejeté en 400 (« JSON invalide »)**, alors que le même rapport fonctionne en `.json` ou `.zip` : `PayloadDecoder::probeGzipForTar()` utilisait `gzdecode($body, 512)` pour sonder uniquement l'en-tête tar, mais ce 2ᵉ paramètre n'est pas une troncature de sortie — c'est une taille de buffer zlib qui fait échouer `gzdecode()` en bloc (retour `false`) dès que la taille décompressée réelle la dépasse, ce qui arrive systématiquement pour un vrai rapport (quelques dizaines de Ko à plusieurs Mo une fois décompressé). Remplacé par l'API d'inflation incrémentale (`inflate_init`/`inflate_add`), qui décompresse le corps en entier avant de vérifier le magic `ustar` (POSIX et GNU, cette dernière variante étant celle produite par `tar czf` sur un serveur Linux) — même pattern déjà appliqué à `ZapPayloadDecoder` pour un bug similaire.
- **`app:dc:ingest-local` ne pouvait tester que des rapports JSON**, jamais zip/tgz : la commande dupliquait sa propre lecture JSON et ne passait jamais par `PayloadDecoder` — c'est précisément ce qui a laissé le bug ci-dessus invisible en local, aucun test (manuel ou automatisé) n'exerçant le décodage tgz avant la production. La commande délègue désormais entièrement à `PayloadDecoder` (mêmes formats que l'endpoint HTTP : `.json`/`.zip`/`.tgz`/`.tar.gz`).
- **`app:sonar:update-tags --dry-run` n'appliquait jamais aucun tag métier** depuis `var/liste_code_appli.json`, alors que le fichier était bien trouvé et son JSON valide : `loadBusinessTagMap()` lisait la clé `code_apli` (schéma documenté dans `config/packages/sonar_tags.yaml`), mais le fichier réel fourni par l'export externe utilise `code_appli` (double « p »). Code rendu tolérant aux deux clés (`code_apli` prioritaire si les deux sont présentes).
- **`ROLE_SUPERVISION_CRON` (et, en réalité, `ROLE_BATCH`/`ROLE_ACTUATOR`/`ROLE_ACTIVITY` depuis toujours) disparaissait silencieusement à la moindre modification de profil par un éditeur `ROLE_GESTIONNAIRE`**, y compris en éditant son propre compte : `RoleManagerService::normalize()` retirait intégralement les rôles sensibles des rôles soumis par un éditeur sans `ROLE_INTERNAL`, même ceux déjà présents — correct pour bloquer une nouvelle demande (anti-élévation de privilège), mais le formulaire restreint de `UtilisateurCrudController` ne montre même pas la case de ces rôles, donc leur absence du formulaire soumis n'est jamais une suppression volontaire. Corrigé à deux niveaux : un rôle sensible déjà présent est désormais restauré après la normalisation ; sa case est affichée (visible mais non interactive) pour un éditeur sans `ROLE_INTERNAL`, plutôt qu'un formulaire qui mentirait sur l'état réel de l'utilisateur modifié.
- **Page Activity — les tableaux « Cette semaine »/« Ce mois » semblaient avoir plusieurs jours de retard sur les données affichées**, alors que les dates étaient correctement calculées : `listeAnalyseProjetPeriode()` ne retourne que les jours ayant au moins une analyse, contrairement au tableau horaire qui complète déjà à 0 — un jour sans aucune analyse (collecte pas encore passée, ou en panne) disparaissait donc silencieusement du tableau au lieu d'apparaître à 0, donnant l'impression trompeuse d'un décalage. Les 2 tableaux listent désormais tous les jours/semaines de la période, avec 0 pour ceux sans analyse. Au passage, `$lundiSemaine` gardait l'heure courante au lieu de minuit, ce qui excluait silencieusement les analyses du lundi matin avant cette heure de la semaine en cours — corrigé à minuit pile.
- **`.gitlab-ci.yml` — job de déploiement forcé en `chmod -R 777` sur `var/sessions|cache|log|health`** faute de mieux face au problème récurrent de droits entre l'utilisateur SSH de déploiement et l'utilisateur du serveur web : remplacé par des ACL (`setfacl`), qui détectent automatiquement l'utilisateur du serveur web et lui donnent (ainsi qu'à l'utilisateur de déploiement) des droits précis, sans rendre les dossiers modifiables par n'importe quel utilisateur du serveur. Repli sur `chmod 775` (jamais `777`) si `setfacl` reste indisponible.
- **Page Activity — le bloc « Aujourd'hui (par heure) » était toujours vide par construction** : `app:activity:collecte` ne collecte jamais la journée en cours (cf. correctif ci-dessus), un bloc « Aujourd'hui » ne pouvait donc jamais afficher de données, quel que soit l'état réel de la collecte. Renommé « Hier (par heure) », regarde désormais J-1 — la période la plus récente pour laquelle des données peuvent exister —, avec la date exacte affichée dynamiquement dans le titre.
- **Liste Dependency-Check et page détail pouvaient afficher des totaux CVE différents pour visiblement la même version**, `DcLatestVersionUpdater::recomputeFor()` (qui détermine quel scan la liste affiche) n'avait pas de tri explicite ; quand une même version est scannée plusieurs fois (ex. un SNAPSHOT re-scanné sans changer de version), le scan retenu n'était pas garanti être le plus récent, contrairement à la page détail qui trie déjà par date de scan. Corrigé par l'ajout d'un tri explicite sur la date de scan, pour que les deux pages résolvent systématiquement le même scan.
- **`.gitlab-ci.yml` — job `build_ma_moulinette_job` cassé** (`ERROR: unable to select packages - php85-pgsql/php85-pdo_pgsql`) : ces 2 paquets Alpine natifs pour PHP 8.5 n'existent pas dans le dépôt Alpine 3.22 (version trop récente pour y être packagée), et étaient de toute façon inutiles — le PHP de l'image est compilé depuis les sources, et `pdo_pgsql`/`ldap` sont déjà construits juste après via `docker-php-ext-install`/`docker-php-ext-configure`. Retirés de la commande `apk add`.
- **`.gitlab-ci.yml` — job `build_ma_moulinette_job` cassé (suite)** : une fois le correctif ci-dessus appliqué, `composer install` échouait systématiquement (« Root composer.json requires php >=8.5.0 but your php version (8.4.10) does not satisfy that requirement ») — l'image `composer:lts` embarque encore PHP 8.4, non pas 8.5. Remplacée par `php:8.5.12-cli-alpine` (version exacte alignée sur l'environnement de dev local), avec Composer installé via l'installeur officiel vérifié par signature (non préinstallé sur cette image nue) et `git`/`unzip` ajoutés (fournis par `composer:lts`, absents de l'image PHP nue, nécessaires à Composer pour les paquets VCS et l'extraction des archives Packagist).
- **Page Activity — scroll horizontal sur toute la page sans aucun élément visible à droite** : le tooltip de la dernière colonne (« Temp Max ») du tableau « Indicateurs clés » s'ouvrait toujours vers la droite (largeur fixe 227px), débordant du viewport — invisible au repos (`visibility: hidden`) mais toujours présent dans la zone défilable de la page. Ce tooltip s'ouvre désormais vers la gauche pour cette dernière colonne uniquement (flèche comprise).

### Modifié

- **`.gitlab-ci.yml` — nettoyage et amélioration  de la robustesse** (pipeline fonctionnel mais pas optimisé) : image `maven:3.8.6-openjdk-8` (hors sujet, ce job ne fait que SSH/SCP) remplacée par `debian:bookworm-slim` ; suppression du re-téléchargement des artifacts via l'API GitLab (lecture `JOB_ID` + `curl`), devenu inutile depuis que `needs:` les fournit déjà directement ; `jq`/`bc` retirés (jamais utilisés ou remplaçables par du shell pur) ; `set -e` ajouté dans les commandes distantes — un échec de l'archivage de l'ancienne version ne stoppait pas le script, qui continuait vers la suppression de la version en cours sans sauvegarde exploitable ; traces de débogage superflues retirées.
- **Suppression de code mort repéré en relisant le code et la doc Activity** : `ActivityRepository::insertActivity()`/`ActivityRepository::nombreJourAnneeDonnee()` (aucun appelant hors de leurs propres tests) et `src/Schedule.php` (planificateur Symfony Scheduler laissé vide depuis sa création, remplacé de fait par Supercronic + les commandes `app:*`).
- **Documentation de `app:sonar:update-tags` centralisée** : les commentaires du code (`UpdateSonarqubeTagsCommand.php`) et de la configuration (`config/packages/sonar_tags.yaml`), qui dupliquaient l'explication complète du comportement, réduits à un pointeur vers `mkDocs/.../commandes/prod.md` — seuls les commentaires « pourquoi » non dupliqués (historique d'un bug corrigé) restent dans le code.

### Tests

- `PayloadDecoderTest` : 2 nouveaux tests sur de vraies archives (`tests/Fixtures/dc-archives/`, construites avec les vrais outils `tar`/`zip` en ligne de commande) — reproduisent exactement le bug ci-dessus (tar décompressé à 40 960 octets, largement au-delà de l'ancienne limite de 512).
- `DcIngestLocalCommandTest` : 3 nouveaux tests (ingestion réelle d'un `.tgz`, d'un `.zip`, et d'un dossier contenant les deux formats).
- `CronSupervisionGuardTest`, `CronSupervisionCaseTest`/`CronSupervisionValidatorTest`, `CronSupervisionRepositoryTest` (Integration), `CronSupervisionControllerTest` (Integration : 403/200, liste des 12 commandes, bascule persistée). 3 des 12 commandes (`DependencyCheckPurgeCommand`, `UpdateSonarqubeTagsCommand`, `ZapProcessCommand`) ont un test de régression dédié confirmant qu'une commande désactivée sort en succès sans exécuter sa logique métier ; `ActivityCollecteCommand` n'avait jusqu'ici aucun test (confirmé par grep global) — nouveau fichier de test couvrant au moins ce câblage.
- `UpdateSonarqubeTagsCommandTest` : 4 nouveaux tests sur `loadBusinessTagMap()` (alias `code_appli` accepté, ligne sans `project_key` ignorée, ligne sans aucune clé de code ignorée, priorité à la clé documentée quand les deux sont présentes).
- `RoleManagerServiceTest` : 2 nouveaux tests de régression confirmant qu'un rôle sensible déjà présent survit à une édition par un éditeur sans `ROLE_INTERNAL` (`ROLE_SUPERVISION_CRON`, puis `ROLE_BATCH`/`ROLE_ACTUATOR`/`ROLE_ACTIVITY`).
- `LatestVersionResolverTest` : 8 nouveaux tests sur `classify()` (pastille de version). `DependencyCheckPageControllerHelpersTest` : 1 nouveau test sur le comptage `nb_critical` de `computeTopDeps()`. `DcExecutiveAnalyticsServiceTest` (les 2 fichiers) : nouveaux tests sur `computeFamilyDepsBreakdown()` (tri par volume, pas par CVSS ; « Autres » toujours en dernier ; liste des dépendances distinctes par famille) et sur la distinction Spring Boot / Spring Framework dans `guessFamily()`.
- `DependencyCheckPageControllerTest` : 2 nouveaux tests Integration sur le badge « dev plus récent » (reproduit le scénario signalé — release + SNAPSHOT plus récent — et vérifie l'absence du badge sans version dev).
- `ActivityControllerIndexTest` : nouveau test Integration vérifiant que tous les jours lundi→aujourd'hui apparaissent dans « Cette semaine » même sans aucune analyse enregistrée. `ActivityControllerTest` : 3 nouveaux tests sur `formatDateLettres()`. `ApiActivityControllerTest` : 4 nouveaux tests sur le bouton « Lancer la collecte » (403 sans rôle, 200 si succès, 500 si la commande échoue, 500 sur exception).

### Documentation

- Nouvelle page `mkDocs/docs/ma-moulinette/back-office/supervision-cron.md` (cartographie, mécanisme pastille/switch, rôle, liste des 12 commandes couvertes) ; `dashboard.md` et la navigation mkDocs mis à jour (nouvelle tuile, nouveau rôle dans le schéma de cartographie).
- `application/npm-audit.md` : section « Côté CI » étoffée en fiche de référence directement copiable (variables nécessaires, commandes `npm` séparées de l'appel HTTP, tableau des headers, tableau des codes de réponse à vérifier).
- `dependency-check/pages-index-projet.md` : chemin de fer de la liste et section Export PDF mis à jour (pastille de version, badge « dev plus récent » avec note explicative, Top 7/10/10). `application/activite.md` : cartographie, chemin de fer et alimentation mis à jour pour le nouveau bouton de collecte manuelle ; retrait du bandeau « 🚧 WIP » de la section distribution/palmarès, remplacé par le bilan des correctifs.
- `templates/footer/plan-du-site.html.twig` : ajout de l'entrée « Supervision des traitements planifiés », qui manquait depuis l'ajout de cette page.
- `architecture-base-de-donnees.md` : comptage des objets SQL recalculé exhaustivement pour la nouvelle table `cron_supervision` (Tables 59→60, Index 171→172, Commentaires 989→994, Contraintes 60→61) ; au passage, un nombre de tables resté à « 52 » dans le tableau d'organisation des scripts (périmé depuis plusieurs versions) a été corrigé à 60.
- `commandes/prod.md` (section `app:sonar:update-tags`) : structure attendue du fichier JSON de tags métier précisée (exemple de tableau complet, description des 2 clés, alias `code_appli` toléré, comportement sur entrée invalide) — manquait jusqu'ici.
- Statistiques (lignes de code, nombre de tests/assertions, couverture) régénérées via `app:admin:refresh-stats` et `composer test:coverage` (5 035 tests / 13 103 assertions, 82,47 % de lignes couvertes).

## [2.10.1] - 23-11-2026

### Modifié

- **Licence des en-têtes de fichiers — migration CC-BY-NC-SA 4.0 → AGPL 3.0-or-later achevée** : relecture complète des blocs PHPDoc du code applicatif (suppression de la ligne `Created at:` devenue obsolète, ajout des en-têtes manquants sur les méthodes qui n'en avaient pas, correction de blocs mal formés), puis correction systématique des en-têtes de fichier et URLs restés en CC-BY-NC-SA après cette première relecture (620 fichiers additionnels), y compris le pied de page mkDocs qui affichait encore « CC 4.0 ». Plus aucune occurrence de l'ancien en-tête dans le code applicatif (hors `LICENSES/CC-BY-NC-SA-4.0.txt`, conservé comme texte historique pour les versions ≤2.5.0). Nouveau script dev `bin/cli/remove_created_date_cli.php` pour automatiser la suppression de la ligne `Created at:` sur un dossier donné.
- **`app:sonar:update-tags` — exceptions dédiées pour la lecture du fichier de tags métier** : `loadBusinessTagMap()` levait un `\RuntimeException` générique dans ses deux cas d'erreur (fichier illisible, structure JSON inattendue) ; remplacés par `BusinessTagFileReadException`/`BusinessTagFileFormatException`, dédiées et explicites.
- **Exceptions npm audit déplacées** : `NpmAuditIngestException`/`NpmAuditPayloadDecodeException` passent de `src/Service/NpmAudit/` à `src/Exception/Npm/`, cohérent avec le découpage déjà en place pour Dependency-Check et ZAP (les exceptions dédiées vivent dans `src/Exception/`, pas dans la couche service).

### Corrigé

- **`NpmAuditPayloadDecoderTest` n'important plus la bonne classe** après le déplacement ci-dessus (`use App\Service\NpmAudit\NpmAuditPayloadDecodeException` resté sur l'ancien namespace) — corrigé, `App\Exception\Npm\NpmAuditPayloadDecodeException`.
- **PHPStan niveau 7 — 11 erreurs trouvées et corrigées après la relecture des 873 fichiers** : docblock de `NpmAuditPageController::buildStackedSeverityChartData()` avec un `@return` dupliqué (un type précis suivi d'un second, générique, qui masquait le premier aux yeux de PHPStan) ; `@phpstan-ignore-next-line` devenu orphelin dans `BatchCrudController::deleteEntity()` ; generics manquants (`FormBuilderInterface<T>`) sur `ActuatorFormType`/`ActuatorInfoFormType`/`ResetPasswordFormType` ; typage du nouveau script `remove_created_date_cli.php`.
- **Rattrapage — script SQL de version 2.10.0 jamais suivi** : `migrations/POSTGRESQL/updates/24_insert_ma_moulinette_version.sql` avait été créé localement mais oublié lors de la publication de la 2.10.0 — committé maintenant, avec son équivalent pour la 2.10.1 (`25_insert_ma_moulinette_version.sql`).

## [2.10.0] - 22-11-2026

### Ajouté

- 🚧 **Page Activité — distribution temporelle + refonte des palmarès (WIP, à affiner en 2.11.0)** : 3 nouveaux blocs tableau + graphique montrant où se concentrent les analyses (aujourd'hui par heure 7h-19h, cette semaine par jour, ce mois par semaine — jusqu'ici seuls les 2 derniers existaient, en tableau seul sans graphique). Les 3 anciens tableaux « Top 10 » sont réorganisés en tableau + graphique (barres horizontales triées, même pattern que `dependency_check/executive.html.twig`) ; les 2 « Top projets » (semaine/mois) passent à Top 8 avec une ligne « Autres » (somme du reste) et un total — le tableau des pics d'analyse (classement de dates, pas de projets) reste à Top 10 sans cette ligne. Nouvelle méthode `ActivityRepository::distributionHoraireJour()`. Vérification visuelle faite mais jugée insuffisante (peu de données réelles disponibles) — une nouvelle passe avec un volume de données plus représentatif est prévue, des ajustements de mise en page/seuils/libellés sont probables.
- **Modale « Information » (page de suivi des batchs)** : légende des seuils de couleur de la barre de progression (≥80 %/40-79 %/<40 %) et libellés texte sous les icônes de la timeline (« succès »/« erreur(s) »/« déjà à jour »), jusqu'ici sans aucune explication visible. Les 5 badges en ligne (Nombre de projets/Mode de collecte/Durée/Résultat/Activé) sont remplacés par des tuiles (titre, trait, valeur), dont la couleur reste l'indicateur visuel pour Résultat/Activé — une largeur de badge commune aurait laissé beaucoup de vide disproportionné entre les valeurs courtes (« Oui ») et longues (« Automatique »).
- **Rôle `ROLE_REFERENTIAL`** : nouveau rôle dédié à la mise à jour du référentiel de projets/tags (page Accueil, bouton « Mettre à jour le référentiel ») et à la consultation des Quality Profiles, jusqu'ici protégés par `ROLE_GESTIONNAIRE` (trop large pour cet usage précis). Déclaré dans la hiérarchie (`security.yaml`, hérite de `ROLE_UTILISATEUR`), assignable depuis le back-office Utilisateurs.
- **Tests d'intégration e2e (page de suivi des batchs)** : les boutons « Afficher le rapport » et « Télécharger le PDF » n'avaient jusqu'ici aucune couverture (Unit, Integration ou e2e) — c'est ce trou de couverture qui a laissé passer les bugs ULID et Twig ci-dessous sans qu'aucun test ne les détecte. Nouvelle étape dans `21-traitement-profiling.spec.ts`, qui vérifie en conditions réelles (requête HTTP directe, même session que la page) que les deux liens répondent 200 avec un PDF, une fois un traitement réellement exécuté.
- **`app:sonar:update-tags` — périmètre restreint à une liste de groupes** (`sonar_tags.target_groups`) : seuls les projets dont l'un des groupes porte exactement un des noms de la liste sont nettoyés puis retagués (détection directe par nom) ; tous les autres sont ignorés sans aucune modification (nouveau compteur « Ignorés » en fin d'exécution). Noms de groupes définis par la variable d'environnement `SONAR_TAGS_TARGET_GROUPS` (`.env.local`, jamais committée), non en dur dans `config/packages/sonar_tags.yaml` — garde-fou normalisant une valeur vide en périmètre vide (le processeur `csv` de Symfony transforme sinon `""` en `[""]`, et non en `[]`). L'ancien critère de repli (permissions `{codeviewer, securityhotspotadmin, user}` + marqueur de description `"2021"`, utilisé pour deviner le groupe d'un projet avant que les groupes cibles soient explicites) est retiré, devenu inutile : `sonar_tags.group_permissions`/`sonar_tags.group_description_marker` n'existent plus.
- **`app:sonar:update-tags` — tag métier additionnel depuis un fichier JSON** (`sonar_tags.business_tag_file_candidates`) : après le retag par groupe, un second tag optionnel (ex. `mon-app`) est ajouté — sans remplacer le tag de groupe, les deux cohabitent en un seul appel (`java,mon-app`) — pour les projets présents dans un fichier JSON de correspondance maven_key→code applicatif métier (`{"project_key": "...", "code_apli": "..."}`), cherché par défaut dans `var/liste_code_appli.json` puis `migrations/liste_code_appli.json`. Fichier optionnel : absent ou invalide, l'étape est simplement ignorée (nouveau compteur « Tag métier » en fin d'exécution), sans impact sur le clean + retag par groupe.
- **Nouveau module « npm audit »** : pipeline d'ingestion et de restitution des vulnérabilités de dépendances npm (JS/TS), sur le même principe que Dependency-Check (Java/Maven) déjà en production — un rapport `npm audit --json` généré côté CI est poussé vers Ma-Moulinette (`POST /api/secure/npm-audit/upload`), mis en file (`npm_processing_queue`), puis ingéré par un worker (`app:npm-audit:process`) dans 4 tables dédiées (`npm_scan`, `npm_dependency`, `npm_vulnerability`, `npm_finding`).
  - Le payload d'upload enveloppe jusqu'à 3 rapports bruts (`{"full": {...}, "prodOnly"?: {...}, "installed"?: {...}}`) : `prodOnly` (sortie de `npm audit --omit=dev --json`), quand il est fourni, permet de déterminer de façon fiable si une vulnérabilité touche un paquet de production ou seulement de développement — une information que `npm audit --json` seul ne donne pas par vulnérabilité, uniquement en totaux globaux. `installed` (sortie de `npm ls --all --json`), quand il est fourni, permet d'afficher la version réellement installée d'un paquet (`npm audit --json` seul ne la restitue jamais, seulement une plage de version vulnérable).
  - 3 pages web (`ROLE_SECURITY`, anti-IDOR par périmètre groupe fonctionnel, même pattern que Dependency-Check) : liste des paquets scannés, détail d'un scan (tuiles de synthèse, répartition par sévérité, tableau des vulnérabilités avec colonnes Origine et version installée), dashboard (4 graphiques : répartition par sévérité, par origine, direct/transitif, top 10 paquets vulnérables du scan).
  - Nouveau bouton « 📦 npm audit » sur la page Projet, visible avec `ROLE_SECURITY`.
  - Commandes `app:npm-audit:process` (worker), `app:npm-audit:purge` (purge de la file), `app:npm-audit:ingest-local` (rejeu d'un rapport local, dev uniquement, options `--prod-only`/`--installed`). Les deux premières sont planifiées au cron Supercronic (`docker/etc/cron/ma-moulinette`) : worker toutes les minutes, purge quotidienne à 3h15 (rétention 30 jours) — même pattern que Dependency-Check.
  - **Colonne « Origine »** (page détail d'un scan) : `Production`/`Dev` quand le payload contient le rapport `prodOnly`, `Indéterminé` sinon.
  - **Version réellement installée** (page détail d'un scan) : affichée sous la plage de version vulnérable, quand `installed` est fourni. Si l'arbre installé contient plusieurs versions distinctes du même paquet (conflit de résolution npm, confirmé en conditions réelles sur un vrai projet), toutes sont affichées plutôt que d'en choisir une arbitrairement.
  - **Dashboard complet** : 3 graphiques supplémentaires au-delà de la répartition par sévérité — vulnérabilités par origine (Production/Dev/Indéterminé), par type de dépendance (direct/transitif), et top 10 des paquets les plus vulnérables de ce scan. Adaptation assumée par rapport au plan initial : le graphique « origine » ne distingue que production/non-production, pas *optional*/*peer* séparément pour une vulnérabilité donnée — `npm audit` ne permet pas cette granularité par vulnérabilité.
  - **Tableau « Paquets concernés »** (page détail d'un scan, avant le détail par avis de sécurité) : 1 ligne par paquet distinct ayant au moins un avis réel — Paquet/Type/Origine/CVSS (le plus élevé)/CWE (nombre de catégories distinctes) — avec une note expliquant CVSS/CWE/GHSA. Ce tableau évite une confusion réelle avec le total `metadata.vulnerabilities` de npm audit, qui compte des **paquets** classés par pire sévérité (pas des avis de sécurité) et peut inclure un paquet sans aucun avis qui lui soit propre, signalé uniquement par propagation depuis une dépendance vulnérable.
  - **Rapport PDF** (bouton sur la page détail d'un scan) : même mécanisme de fusion FPDI (orientations mixtes) que le rapport Dependency-Check. Portrait : Résumé (identification, paquets concernés par origine, répartition par sévérité), **Tendance** (nouveau — évolution du nombre de vulnérabilités sur les 10 derniers scans de ce projet, histogramme + delta coloré vs le scan précédent pour mesurer rémédiation/dégradation), Focus stratégique (tableaux croisés sévérité × origine et × direct/transitif, top 10 paquets vulnérables). Paysage en dernier : détail complet par avis de sécurité — volontairement après les synthèses, pas avant.
  - **Vue cross-projets par paquet** (`/npm-audit/paquets`, nouveau rôle `ROLE_SECURITY_ANALYTICS` requis en plus de `ROLE_SECURITY`, pas d'anti-IDOR par périmètre — volontairement globale) : pour chaque paquet npm touché par au moins un avis de sécurité, nombre de projets distincts concernés (calculé sur le dernier scan de chaque projet, pour ne pas compter plusieurs fois un même projet rescanné), avis cumulés et pire sévérité. 4 tuiles de synthèse + top 10 en graphique + tableau complet. Pensée comme l'équivalent, en plus simple, de la vue "mutualisables" de Dependency-Check — sans la notion de socle/archétype, qui n'a pas d'équivalent côté npm.

### Corrigé

- **Page de suivi des batchs — bouton de lancement manuel bloqué définitivement après certains cas d'erreur** : le verrou anti-rejeu (`suppressClick`, bloque bien les doubles-clics pendant l'exécution) n'était remis à `false` que dans 2 des 5 chemins de sortie de `lancerTraitementSiPossible()` — en cas d'échec de récupération d'état, de traitement déjà en cours (mise en file d'attente) ou d'erreur serveur, le bouton restait bloqué jusqu'au rechargement de la page. Corrigé pour les 5 chemins. **Spinner absent pendant l'exécution** : la classe CSS `.blink` était retirée à la fin du traitement mais n'était jamais ajoutée nulle part — aucun retour visuel pendant que le job tourne. Ajoutée dès le clic (`index-batch.js`), retirée dans tous les chemins de sortie. En corrigeant : une 2ᵉ `@keyframes blink` (collision de nom CSS globale) cassait silencieusement l'animation de `.bulle-retry`, qui faisait un `visibility` toggle au lieu du fondu prévu — renommée en `@keyframes blinkIcon`, dédiée au spinner. Fonction JS `traitementManuel()` (doublon mort, jamais appelé, ciblait une route `/api/secure/traitement/manuel` qui n'existe plus côté serveur) supprimée. Test e2e (`21-traitement-profiling.spec.ts`) étendu pour verrouiller ces 2 régressions.
- **Modale « Information » (page de suivi des batchs) — compteur de succès négatif** : `BatchExecutionJournalRepository::countBatchExecutionJournalCode()` comptait `ko` comme `code != 200`, ce qui incluait aussi les `code = 202` (« déjà à jour ») comptés par ailleurs dans `oko` — les 2 valeurs n'étaient pas mutuellement exclusives. Le script corrigeait ça en affichant `ok - oko`, ce qui devenait négatif dès que `oko > ok` (ex. « ✔️ -5 »). Requête alignée sur la même logique que `selectBatchExecutionJournalNomProjetAndStatus()` (déjà correcte), le calcul JS devenu inutile est retiré. Un deuxième bug, trouvé en corrigeant le premier : la barre de progression de la timeline calculait `ok + oko / total` (priorité d'opérateurs) au lieu de `(ok + oko) / total`, produisant un pourcentage pouvant dépasser 100 %. Un troisième, trouvé en testant : le sélecteur de projet (« Consulter un journal d'exécution ») affichait « En attente » pour tout projet au statut `oko`, laissant croire à tort qu'il restait quelque chose à faire — corrigé en « Déjà à jour », même sémantique que le rapport PDF.
- **Page de suivi des batchs — boutons « Afficher le rapport »/« Voir le journal »/« Télécharger le PDF » en erreur 500** : `traitement_id` est un objet `Ulid`, mais `BatchExecutionRepository`/`BatchTraitementRepository` le liaient comme un simple `string` dans leurs requêtes SQL. Les méthodes `deleteTraitement()` convertissaient déjà correctement via un helper dédié (`bindUlidAsString()`) ; `selectBatchExecutionLastTraitementId()` et `selectBatchTraitementByTraitementId()` ne le faisaient pas — corrigé pour les 4 méthodes concernées, de façon homogène.
- **Rapport PDF des traitements batchs — erreur 500 sur un filtre Twig** : le template (`rapport-zurb-foundation.html.twig`) appliquait le filtre `date()` à une valeur déjà formatée en chaîne par `PdfExportService` (`'22/04/2026 09:30'`), que Twig tentait de réinterpréter comme une date brute. Nouveau template `rapport-colleteuse.html.twig` (remplace l'ancien), qui affiche directement la chaîne déjà formatée.
- **Page de suivi des batchs — liens rapport/PDF actifs sur un traitement jamais exécuté** : les liens « Afficher »/« Télécharger » pointaient toujours vers la route du rapport, même pour un traitement sans exécution (`debut` vide) — un clic menait à une 404 (`BatchExecution` introuvable). Les liens pointent désormais vers `#` dans ce cas.
- **Page de suivi des batchs — liens rapport/PDF restant inactifs (`#`) après un traitement lancé sans recharger la page** : symétrique du bug ci-dessus — ces liens sont rendus côté Twig au chargement de la page, donc jamais rafraîchis après un traitement déclenché en AJAX (bouton « I am human »), même une fois le rapport réellement disponible. Le bloc JS censé les mettre à jour existait mais était intégralement commenté (code mort) et construisait de toute façon une URL obsolète, ne correspondant à aucune route. `index-batch.js` reconstruit désormais les 2 liens juste après un traitement réussi.
- **Page Accueil — régression de routage introduite par une session précédente** : deux méthodes internes (`getListeFavoriProjet()`, `getListeFavoriVersion()`) avaient été rendues `public` avec un attribut `#[Route]`, alors qu'elles ne sont que des fonctions d'aide appelées en interne par `index()`. Remises `private`, sans attribut `#[Route]`. En cohérence, les 2 routes correspondantes sont retirées de la liste blanche du mode démo (`ModeDemo::MOTIFS_LECTURE`), devenues du code mort.
- **Passe de nettoyage qualité SonarQube (scripts JS) — 5 régressions introduites par le nettoyage lui-même**, trouvées en revue avant publication :
  - `index-projet.js` : un `await selectProjet()` ajouté en tête de module, sans `try/catch`, interrompait l'enregistrement de tous les gestionnaires de clic du fichier si l'appel échouait (session expirée, timeout réseau) — la page devenait alors totalement inerte au premier aléa réseau. `try/catch` ajouté.
  - `index-projet.js` : `collectLoggerFrameworks()` utilisait `.sort((a, b) => 0)` (comparateur nul, correction ratée d'une règle Sonar sur `.sort()` sans comparateur) — le tri était en réalité désactivé. Corrigé en `.sort((a, b) => a.localeCompare(b))`.
  - `index-repartition-module.js` : le handler de collecte des `BUG` avait été parallélisé (`Promise.all` après la boucle) alors que son coupe-circuit (lecture d'un flag `sessionStorage` entre deux appels) suppose un enchaînement strictement séquentiel — l'arrêt immédiat sur erreur ne fonctionnait plus. Revenu à une boucle séquentielle, comme les 2 handlers analogues (`VULNERABILITY`, `CODE_SMELL`) qui avaient correctement gardé ce pattern.
  - `app-admin-log.js` : le remplacement de `FileReader` par `blob.text().then(...)` avait perdu son `.catch()` (présent dans le fichier sœur `app-user-role-log.js`) — rejection non gérée possible en cas d'échec de lecture du blob. Ajouté.
  - `index-accueil.js` : `isNaN(t.private)` → `Number.isNaN(t.private)` ne repliait plus sur l'affichage `-` quand `t.private` est `undefined` (clé absente de la réponse API) — `Number.isNaN(undefined)` vaut `false`, contrairement à `isNaN(undefined)`. Repli explicite restauré.
  - `rapport-colleteuse.html.twig` : guillemets CSS orphelins en fin de règle sur `.legend-mini`/`.legend-mini-status`, retirés.
- **`ApiClientHeaderSubscriber` ne reconnaissait pas les routes `/api/secure/npm-audit/`** : contrairement à `/api/secure/dependency-check/` et `/api/secure/zap/`, déjà exclues de son contrôle Origin/Referer (ces endpoints sont protégés par un token bearer dédié, pas par une session navigateur), les routes npm audit n'avaient pas cette exclusion — une requête CI avec un token npm audit valide se faisait tout de même rejeter en 403 par ce second contrôle. Trouvé par un test d'intégration avant mise en production, corrigé par l'ajout de l'exclusion (même pattern que les deux précédentes).
- **`NpmFindingRepository::markIsProdForScan()` produisait une erreur de syntaxe SQL** : la requête utilisait `d.name = ANY(:names)` avec un paramètre de type tableau (`ArrayParameterType::STRING`), prévu par Doctrine DBAL pour l'expansion `IN (?, ?, ...)`, pas pour `ANY()` qui attend un vrai tableau PostgreSQL — confirmé en conditions réelles (`SQLSTATE[42601]`). Corrigée en `IN (:names)`.
- **`ZapPayloadDecoder::probeGzipForTar()` ne détectait jamais correctement une archive `.tar.gz` réelle** : `gzdecode($body, 512)` paraissait limiter la sortie à 512 octets, mais ce 2ᵉ paramètre est en réalité une taille de buffer zlib — l'appel échoue purement (`false`) si la taille décompressée dépasse cette limite, ce qui arrive systématiquement (un simple en-tête tar fait déjà 512 octets). Tout upload ZAP au format TGZ était donc mal classé en simple gzip et son contenu (l'archive TAR brute) envoyé tel quel à `json_decode()`, qui échouait — ce chemin n'avait jamais de test et n'a probablement jamais fonctionné en conditions réelles. Remplacé par l'API d'inflation incrémentale (`inflate_add`), qui alimente le flux par petits blocs et s'arrête dès que le magic `ustar` est lisible (sûr face à un zip-bomb). Couverture de `ZapPayloadDecoder` passée de 54 % à 91 % (zip, tgz, gzip corrompu, charset toléré).
- **`CustomAuthenticator::authenticate()` (chemins LDAP) sans aucun test** : bind réussi + utilisateur existant actif/inactif, auto-provisioning complet d'un nouvel utilisateur LDAP (incluant l'erreur « groupe par défaut introuvable »), erreur LDAP générique — tous non couverts (47,5 % de lignes). 6 nouveaux tests, couverture passée à 100 %.
- **`ExceptionListener::maskSensitive()` jamais testé, et pas insensible à la casse** : les patterns `password=`/`secret=`/`token=`/`key=` ne masquaient pas une valeur en casse différente (`Password=`, `SECRET=`) avant écriture dans les logs — un secret réel aurait pu y apparaître en clair selon sa casse. Flag `/i` ajouté, 6 nouveaux tests, couverture passée de 14 % à 100 %.
- **Code mort retiré** (confirmé par grep global, 0 appelant) : `ZapFindingRepository::findByScan()`, `ZapRuleRepository::findByPluginid()` (remplacée par `findByAlertRef()` depuis le 15/10, jamais retirée).
- **`app:dependency-check:process`/`app:zap:process`/`app:npm-audit:process` ne journalisaient rien quand la file est vide** : un `StreamHandler` Monolog ne crée son fichier qu'au premier enregistrement effectivement écrit, donc `var/log/cron.log` pouvait rester totalement absent malgré des exécutions réussies chaque minute (trouvé en environnement sans aucun rapport encore uploadé). Un heartbeat `info` « queue vide » est désormais loggé toutes les 15 minutes par ces 3 commandes (minutes 00/15/30/45, sans état persisté), pour garantir une preuve de vie sans noyer le fichier une fois les files réellement actives. Nouveaux tests unitaires sur le throttle (`isHeartbeatDue()`).
- **`app:sonar:update-tags` comptait « Tagué » un projet dont le retag avait en réalité échoué** : les compteurs (`Archivés`/`Tagués`/`Sans tag`) étaient incrémentés avant l'appel réel de retag, pas après — un projet dont le clean (`"aucun"`) réussissait mais dont le retag échouait (confirmé en conditions réelles : `403 Insufficient privileges` sur `/api/project_tags/set`, permission SonarQube manquante sur ce projet précis) se retrouvait donc compté comme traité avec succès dans le résumé final, alors que son tag de groupe n'avait jamais été appliqué. Compteurs déplacés après le succès réel de l'appel.
- **Page Projet — `enregistrement()` plantait silencieusement sans avoir ouvert la modale de détail des Hotspots** : 6 cellules (`#js-menace-potentielle-to-review-*`/`-reviewed-*`) ne sont injectées dans le DOM par `peinture.js` (`afficheMenacePotentielle()`) qu'à l'ouverture de cette modale — jamais systématiquement après un simple « Afficher », contrairement à `#js-menace-potentielle-totale` (statique dans le gabarit Twig). Un enregistrement sans avoir ouvert la modale (cas normal et fréquent) levait `Cannot read properties of null (reading 'dataset')`, sans appel réseau ni message affiché — trouvé via un test e2e (`page.on('pageerror')`). Lecture défensive ajoutée (repli à `0` si la cellule est absente du DOM).
- **Dépendances** : mise à jour (`doctrine/dbal`, `doctrine/doctrine-bundle`, `doctrine/orm`, `easycorp/easyadmin-bundle`, `setasign/fpdi`, `phpstan/phpstan`, `phpstan/phpstan-phpunit`, `phpunit/phpunit`) — `config/reference.php` (cache de référence Symfony pour l'auto-complétion IDE) régénéré en conséquence.
- **Les 5 tables npm audit n'avaient aucun commentaire dans `60_comments/comments.sql`** : le script idempotent `updates/23_create_npm_audit_tables.sql` en posait déjà (dans ses propres blocs `DO $$`), mais jamais dans le fichier centralisé utilisé par un install complet — contrairement à toutes les autres tables du projet (DependencyCheck compris), qui n'ont aucun commentaire inline dans `20_tables/`. Ajoutés, avec la documentation de l'architecture base de données mise à jour en conséquence (jamais faite depuis la création du module).

### Tests

- Test unitaire de régression (`BatchTraitementRepositoryTest::testSelectBatchTraitementByTraitementIdReturnsFirstRow`) : stubbait encore `fetchAllAssociative()` alors que le code appelle désormais `fetchAssociative()` — corrigé, plus un nouveau cas « aucune ligne » et un cas « vrai objet `Ulid` » (confirme le bind RFC4122, pas seulement une string déjà convertie).
- Nouveau test d'intégration (`BatchExecutionRepositoryTest::testSelectBatchExecutionLastTraitementIdAcceptsRealUlidObject`) pour la même régression côté `BatchExecutionRepository`.
- Nouveau test unitaire (`BatchControllerTest::testInformationReturns404WhenJobIdEmpty`) pour la branche 404 de `traitementInformation()` (job_id manquant), jusqu'ici sans couverture.
- Nouveaux tests d'intégration (`ApiAccueilAccessControlTest`) et unitaire (`ApiProfilControllerTest`) pour `ROLE_REFERENTIAL` : 200 avec ce rôle, 403 sans, et vérification que c'est bien ce rôle précis qui est contrôlé (pas un autre par accident).
- Test d'intégration de régression (`BatchExecutionJournalRepositoryTest::testCountBatchExecutionJournalCodeAggregatesByStatus`) étendu avec un 2ᵉ code d'erreur distinct, pour confirmer que `ok`/`ko`/`oko` sont bien mutuellement exclusifs (leur somme égale le nombre total d'entrées).
- Suite Unit pour les 3 commandes (`NpmAuditProcessCommandTest`, `NpmAuditPurgeCommandTest`, `NpmAuditIngestLocalCommandTest`), sur le modèle des commandes Dependency-Check équivalentes.
- Suite d'intégration pour l'upload (`ApiNpmAuditUploadControllerTest`), qui a révélé en conditions réelles le bug `ApiClientHeaderSubscriber` ci-dessus avant toute mise en production.
- Suite d'intégration pour l'ingestion (`NpmAuditIngesterIntegrationTest`, à partir d'un extrait réel non confidentiel d'un rapport `npm audit` public) et pour les 5 repositories npm (round-trip SQL brut : requêtes de listing, marquage prod/dev, agrégats dashboard).
- Suite d'intégration pour les pages (`NpmAuditPageControllerTest`, 18 tests) : liste filtrée par périmètre, détail d'un scan (dont le tableau « Paquets concernés », agrégation testée sur un paquet à 2 avis distincts), dashboard (4 graphiques), rapport PDF (PDF valide, 403 ACL, redirection si scan absent), vue cross-projets par paquet (403 sans `ROLE_SECURITY_ANALYTICS`, 200 avec) — anti-IDOR, affichage avec et sans données.
- **e2e `08-controle-acces.spec.ts`** : mis à jour pour le resserrement `ROLE_GESTIONNAIRE`→`ROLE_REFERENTIAL` sur `/api/secure/accueil/*` (403 attendu pour Aurélie, qui n'a que `ROLE_GESTIONNAIRE` ; 200 pour Nathan, qui cumule désormais aussi `ROLE_REFERENTIAL` — seed `seed-after-spec-08-roles-transverses.sql` mis à jour en conséquence). En creusant un 401 inattendu sur ces mêmes requêtes, trouvé un bug d'infrastructure de test indépendant : `page.request.post()` ne transmet pas de façon fiable les cookies de session du contexte Playwright dans ce projet — un nouvel helper `apiPost()` attache désormais explicitement le cookie, comme le fait déjà le reste de la suite.
- **e2e `11-owasp.spec.ts`** : sélecteurs obsolètes mis à jour (`#nombre-faille-owasp`→`#js-owasp-total`, `#tbody`→`#js-tbody-owasp-details`) suite au découpage du tableau de détail en 2 tables distinctes (vulnérabilités/hotspots).
- Nouveaux tests d'intégration repository (`NpmFindingRepositoryTest`) pour les 3 agrégats du dashboard (`countByOriginAndSeverity`, `countByDirectAndSeverity`, `topVulnerableDependenciesForScan`), pour `NpmScanRepository::listHistoryByProject()` (tri chronologique, limite, isolation par projet), pour `NpmDependencyRepository::listProjectImpact()` (dédoublonnage sur le dernier scan de chaque projet, confirmé sur un cas réel de rescan), et nouveaux tests unitaires pour l'option `--installed` de `NpmAuditIngestLocalCommand`.

### Documentation

- **README / mkDocs** : `securite.md` mis à jour pour `ROLE_REFERENTIAL` et pour la correction `ROLE_GESTIONNAIRE` → `ROLE_BATCH` sur la gestion des portefeuilles (jamais répercutée depuis la 2.9.1). `traitement.md` complété pour les boutons « Afficher le rapport »/« Télécharger le PDF ». Statistiques (lignes de code, nombre de tests/assertions, couverture) régénérées via `app:admin:refresh-stats` et `composer test:coverage` (4 692 tests / 12 058 assertions, 81,28 % de lignes couvertes).
- Nouvelle page `mkDocs/docs/ma-moulinette/application/npm-audit.md` (cartographie, chemin de fer, contenu des pages, limites connues des données, messages) ; entrée de navigation ajoutée ; `projet.md` mis à jour (diagramme, tableau des boutons, section finale).
- `securite.md` : 2 nouvelles lignes dans le tableau des rôles pour npm audit (`ROLE_SECURITY` pour tout le module, `ROLE_SECURITY_ANALYTICS` pour la vue cross-projets par paquet) — absentes depuis la création du module.
- `architecture-base-de-donnees.md` : npm audit n'y figurait pas du tout depuis sa création. Comptage des objets SQL recalculé exhaustivement (Tables 54→59, Index 157→171, Contraintes 51→60, Commentaires 989), diagramme Mermaid ER npm audit ajouté, section « Tables par domaine » complétée, 3 phrases ne mentionnant que DependencyCheck (puis +ZAP) corrigées pour inclure npm audit.

## [2.9.0] - 16-11-2026

### Ajouté

- **Instance de démonstration — déploiement** : la démo suit désormais le schéma de la production. Les images ne contiennent plus le code : `docker-compose.demo.yml` utilise l'image PHP de la production (`php-custom.dockerfile`) et l'image `nginx` officielle, avec un dossier `app` (code construit, assets compilés) monté en lecture seule (`DEMO_APP_DIR`). `php-demo.dockerfile` et `nginx-demo.dockerfile` sont supprimés. Les pages `architecture/demo/installation.md`, `mise-a-jour.md` et `etapes-detaillees.md` donnent, pas à pas et rejouable à chaque version, le clone (`git checkout <tag>`), la construction (`composer install --no-dev` dans un conteneur jetable, autoloader optimisé, `asset-map:compile`), la sauvegarde `tar.gz` de l'ancien `app`, le démarrage et `restaurer-demo.sh`, avec la mise à jour, le retour arrière et la remise à zéro. Pièges relevés au test : `composer.lock` et `symfony.lock` ne sont pas versionnés, donc Symfony Flex dépose des fichiers d'exemple (`compose.yaml`, `base.html.twig`…) si Composer tourne dans le dossier du code ; `--classmap-authoritative` a produit un autoloader incomplet sur un montage Windows ;  `assets/js/common/secrets.local.js` (ignoré par git, fourni par le pipeline) est repris du modèle `.dist`.
- **Instance de démonstration — script `deployer-demo.sh`** : `docker/demo/deployer-demo.sh <tag>` automatise tout le déploiement (clone et tag, image PHP, construction du code, secrets, mise en place avec sauvegarde `tar.gz`, démarrage, restauration, contrôle HTTP). Les secrets de `.env` sont générés à chaque déploiement avec `openssl` ; les mots de passe PostgreSQL sont appliqués à la base existante par `ALTER ROLE`. `DEMO_USER_PASSWORD` (communiqué aux visiteurs) et `DEMO_SONAR_*` (valeurs externes) sont conservés. Si la construction est incomplète, l'ancienne version reste en place. Correction de la procédure : `assets/vendor/` (ignoré par git) est téléchargé par `importmap:install` avant `asset-map:compile`, qui échouait sinon sur « foundation-sites vendor asset is missing ».
- **Instance de démonstration — identité visuelle** : logo dédié (`assets/images/logo-demo.png`, repris par `LOGO_ENTREPRISE`) et étiquette d'environnement **verte** `DEMO` à côté de la version (`header.html.twig`, à côté du rouge `DEV`, du bleu `REC` et du gris `PRD`) ; le plan du site mentionne le nouveau drapeau.
- **Instance de démonstration — page « Action indisponible »** : une page refusée par le mode démo est redirigée vers `/demo/indisponible` (`DemoController`, route publique et autorisée), rendue avec le gabarit de l'application (en-tête, pied de page, logo, lien de retour à l'accueil) au lieu d'un HTML minimal. L'engrenage du menu ouvre directement les préférences en démo, `/admin` (portail d'administration) y étant fermé. Test d'intégration `DemoControllerTest`.
- **Instance de démonstration — écritures tolérées** : en plus de la connexion, le changement d'avatar (`POST utilisateur/change-me`), les préférences (`POST preference/statut`, dont la vue par défaut de la page projet, et `GET preference/category`) et le choix de la version de référence d'un projet (`PUT suivi/version/reference`). Le compte de démonstration reçoit `ROLE_SUIVI` (qui n'ouvre que la référence et la corbeille) ; la corbeille, la suppression de favoris, `/admin` et la mise à jour depuis SonarQube restent interdits. La version de référence est une donnée partagée, jusqu'à la restauration nocturne.

### Corrigé

- **CronTab** : Correction de l'heure du commentaire de collecte dans la crontab (01h30).
- **Pile e2e** : Correction de la version pour php_version 8.5.12-fpm-trixie (le service php-fpm utilisait une image cli)"
- **Pile php-demo** : Correction de la version pour php_version 8.5.12-fpm-trixie (l'image php-fpm utilisait une image 8.5-fpm-bookworm)."
- **Image PHP de production (`docker/php-custom.dockerfile`)** : `fileinfo` est retirée de `docker-php-ext-install` et de l'activation du `php.ini` : elle est déjà compilée dans l'image `php` officielle. Le second exemplaire provoquait « PHP Warning: Module "fileinfo" is already loaded » à chaque commande PHP (console, tâches). Retirer seulement la ligne `ext-install` aurait donné « Unable to load dynamic library » : les deux retraits vont ensemble. Vérifié sur l'image de base : extension chargée, `finfo` détecte `application/pdf`, aucun avertissement.
- **Restauration de la démo (`docker/demo/restaurer-demo.sh`)** : sur un hôte Debian/Ubuntu, l'assemblage du schéma échouait avec « Permission denied » sur `/tmp/schema-demo.sql`. Ce fichier est créé par `init-schema.sh` avec l'utilisateur `postgres` ; réécrit par root (`docker compose exec` sans `-u`), il est refusé quand `fs.protected_regular` est actif (`/tmp` collant, fichier d'un autre utilisateur). Le noyau de Docker Desktop n'a pas ce réglage : le défaut n'apparaissait pas en local. L'étape s'exécute désormais avec `exec -T -u postgres`. Les messages `NOTICE` de PostgreSQL (« table … does not exist, skipping » du `DROP … IF EXISTS` sur une base neuve, « truncate cascades ») sont masqués par `PGOPTIONS=-c client_min_messages=warning` : ils sortent sur l'erreur standard, que `>/dev/null` ne retient pas ; avertissements et erreurs restent affichés.
- **Mentions légales** : la page indiquait encore « CC BY-NC-SA 4.0 » pour le code. Elle indique désormais le code sous **GNU AGPL 3.0 ou ultérieure** et la documentation sous **CC BY-SA 4.0** (liens et pictogrammes Creative Commons conservés pour la documentation), avec le rappel que les versions jusqu'à la 2.5.0 incluse restent sous CC BY-NC-SA 4.0. L'en-tête HTML de la page est aligné.
- **Démo — message d'erreur de la page profil** : « mise à jour de la liste » affichait « Erreur technique lors de l'appel à l'API … [object Object] » au lieu d'un message. Le refus du mode démo ignorait la convention de l'application (en-tête `X-Api-Custom-403` : HTTP 200 avec `code`, `type` et `message`, que `showMessage` affiche) et renvoyait un 403 de type `demo`, inconnu de l'interface. Il suit désormais cette convention (`type: warning`). Tests : réponse 200 avec l'en-tête, 403 sans.
- **Démo — page Clean Code vide** : la table `clean_code` est alimentée par la collecte interactive de la page projet (`ApiCollecteController` → `BatchCollecteCleanCodeController`), pas par la collecte batch `CollecteController` que `app:demo:preparer` utilisait : le jeu de données de la démo n'avait aucune ligne Clean Code. La commande collecte maintenant ces indicateurs pour chaque projet (aussi quand l'analyse est déjà à jour, code 202 ; « NON SUPPORTÉ » sans erreur pour un SonarQube antérieur à la 10), avec une colonne « Clean Code » au compte rendu ; `preparer-donnees.sh` affiche le nombre de lignes Clean Code par projet. Tests : appel pour chaque projet, y compris à jour, pas d'appel si la collecte échoue, comptes rendus OK / NON SUPPORTÉ / échec / exception.
- **Tests — isolation de `DependencyCheckPageControllerTest`** : la classe n'effaçait avant chaque test que 2 des 6 projets à clé fixe qu'elle insère ; trois tests laissaient `bravo`, `projet-a`, `projet-b` et `projet-wip` en base et le passage suivant échouait sur `uq_liste_projet_maven_key`. Les 6 clés sont maintenant effacées dans `setUp` et `tearDown`. Le test n'a pas été rejoué sur l'ancien code ; la cause est déduite de l'analyse.

### Documentation

- **Instance de démonstration — documentation** : la documentation (`architecture/demo.md` et `architecture/demo/`, ajoutée à la navigation mkDocs) est découpée en huit pages : **vue d'ensemble** (données, code et restauration, avec un schéma et un tableau « quelle commande, quand »), **installation initiale** et **mise à jour** (schémas Mermaid, commandes dans l'ordre, retour arrière, remise à zéro, renouvellement du jeton SonarQube), **préparer les données** (prérequis SonarQube, `preparer-donnees.sh`, options et cas d'usage, lecture du résultat), **référence des scripts** (où, quand, pourquoi, options, ce qui est modifié), **étapes détaillées** de `deployer-demo.sh`, **sécurité et mode démo** (isolation, secrets, compte, liste blanche) et **dépannage** (symptôme, cause, action, reste à faire avant ouverture). La règle de cohérence est explicitée : les données sont un export sans schéma, à préparer avec le même tag que celui déployé ou un tag plus ancien. Liens internes et ancres vérifiés par script (42 liens, 0 erreur) ; les schémas n'ont pas été rendus par MkDocs, absent du poste de développement.
- **Instance de démonstration — secrets** : `docker/demo/.env.exemple` indique le type de chaque secret (hexadécimal ou base64) et la section « Secrets de `docker/demo/.env` » de `architecture/demo/securite.md` le détaille en tableau. Point de vigilance : `DEMO_APP_SECRET` sert aussi de clé Actuator et doit être du base64 de 32 octets (`openssl rand -base64 32`) ; un hexadécimal de 48 caractères est refusé (`InvalidCipherKeyException`). `DEMO_DB_USER_PASSWORD` reste en hexadécimal : il entre dans l'URL `DATABASE_URL`.
- **Revue de la documentation** : numérotation des paragraphes avec des emojis, corrections les liens cassés et corrections markdown.

## [2.8.0] - 15-11-2026

### Ajouté

- **Instance de démonstration (`docker/demo/`)** : pile Docker séparée de la production et des tests e2e (PostgreSQL dédié, PHP en `prod` sans debug, nginx lié à `127.0.0.1`, **aucun conteneur cron**), jetons vides (routes de traitement et d'ingestion fermées en 503), `restaurer-demo.sh` pour la remise à l'état de référence. Le mode démo applicatif (liste blanche de routes) reste à livrer : ne pas exposer la pile.
- **Mode démo (`APP_MODE_DEMO=1`)** : `DemoModeSubscriber` et la liste blanche `ModeDemo` refusent (403) toute requête non explicitement autorisée, avant le routage et le pare-feu. Sans effet par défaut (`APP_MODE_DEMO=0`). 330 tests ajoutés (`ModeDemoTest`, `DemoModeSubscriberTest`).
- **Compte de démonstration (`docker/demo/reference-demo.sql`)** : appliqué à chaque restauration, il supprime le compte d'initialisation `admin@ma-moulinette.fr` et crée `demo@ma-moulinette.fr` avec le groupe utilisateur `ma-moulinette-demo` et le groupe fonctionnel `ma-moulinette` (préfixe de tag SonarQube). Rôle `ROLE_UTILISATEUR` **uniquement** : `ROLE_GESTIONNAIRE` ouvre le CRUD des utilisateurs et des groupes. Mot de passe : `DEMO_USER_PASSWORD` (seule l'empreinte bcrypt entre en base).
- **Préparation des données de démonstration** : pile PostgreSQL jetable (`docker/demo/docker-compose.prepa.yml`, `127.0.0.1:5435`), commande `app:demo:preparer` (env `dev`) qui rafraîchit la liste des projets et les profils, collecte chaque projet dont un tag commence par le préfixe demandé, reconstruit l'historique par version, puis `docker/demo/preparer-donnees.sh` exporte `donnees/demo.sql.gz` chargé par `restaurer-demo.sh`. Garde-fou : la commande refuse toute connexion autre que le port 5435 de la pile de préparation (jamais la base de développement ni de production).
- **Contrôle du compte SonarQube de la démo (`docker/demo/verifier-sonar.sh`)** : vérifie en lecture seule que le jeton n'a aucun droit global, voit les projets, lit mesures, anomalies, hotspots, analyses et profils, et est refusé sur le code source et les routes d'administration.
- **Pile e2e — sidecar supercronic (`supercron-e2e`)** : traite en tâche de fond les files d'ingestion OWASP Dependency-Check et ZAP, pour tester l'ingestion de bout en bout (dépôt du rapport, file, traitement). L'image part de `php-fpm-e2e` (contexte `additional_contexts`) : code, `vendor/` et extensions sont déjà présents, même environnement (ancre YAML) et même volume `var/`. La crontab e2e (`docker/e2e/ma-moulinette`) est réduite aux deux traitements de file : ni collecte SonarQube ni purges, qui effaceraient les données de test. Le build échouait de deux façons : chemin `COPY` relatif au mauvais contexte, et somme SHA1 de `supercronic-linux-amd64` v0.2.30 erronée (valeur officielle : celle des notes de release).

### Corrigé

- **Dependency-Check (ingestion)** : Deux bugs réels trouvés en ingérant un rapport OWASP DependencyCheck volumineux.\
(1) `DependencyCheckIngester::ingest()` ne dé-dupliquait les entités `DcDependency`/`DcCve` elles-mêmes que localement (caches `depCache`/`cveCache`), sans empêcher de créer deux fois le **couple** (dépendance, CVE) lorsqu'une même dépendance (même `sha1`) apparaît plusieurs fois dans le rapport — par exemple un `.jar` présent à la fois seul et imbriqué dans un `.war` qui le regroupe (ex. `guava-19.0.jar` et `webapp.war: guava-19.0.jar`), chaque occurrence listant indépendamment les mêmes CVE. Violait la contrainte unique `uq_dc_finding_triplet` (`scan_id`, `dependency_id`, `cve_id`) au moment du `flush`, jamais vérifiée en test Unit (`EntityManager` mocké) donc jamais détectée avant une vraie ingestion. Corrigé par un nouveau cache `findingCache`, même pattern que les caches existants.\
(2) `DcCve::$cveId` était limité à `VARCHAR(64)`, alors que le champ `name` d'une vulnerability DependencyCheck n'est pas toujours un identifiant court (`CVE-YYYY-NNNNN`/`GHSA-...`) : l'analyseur **Retire.js** (dépendances JavaScript) y place parfois un titre libre, confirmé jusqu'à 74 caractères en conditions réelles — provoquant un `value too long for type character varying(64)` à l'ingestion. Colonne élargie à `VARCHAR(255)` (entité, migration `20_tables`, nouveau script idempotent `updates/20_alter_dc_cve_id_length.sql`), avec une troncature défensive côté service en complément.
- **Sécurité — traitements automatiques (`/api/public/traitement/automatique/liste` et `/automatique/start`)** : le jeton client était comparé avec `!==` ; un jeton attendu vide acceptait la chaîne vide, et le jeton fourni était recopié dans les journaux. Vérification centralisée dans `ClientTokenVerifier` (`hash_equals`, échec fermé en `503` si le jeton attendu est vide ou `changeme`, `403` si refusé, jamais de jeton dans les journaux). Un corps JSON qui n'est pas un objet provoquait une erreur 500 (`TypeError`) : il répond désormais `400`.
- **Nouvelle installation (`migrations/POSTGRESQL/99_master_install.sql`)** : le script maître n'incluait pas `20_tables/owasp_details.sql`, d'où une erreur à la création des index (`relation ma_moulinette.owasp_details does not exist`) sur toute base installée depuis zéro.
- **Cron de production (`docker/cron-ma-moulinette.dockerfile`, `docker/etc/cron/ma-moulinette`)** : quatre défauts empêchaient le sidecar supercronic de démarrer ou de travailler.\
(1) La crontab était invalide depuis sa création (14/07/2026) : 5 lignes d'en-tête de section commençaient par un espace au lieu de `#`, supercronic s'arrêtait sur « bad crontab line ».\
(2) La somme SHA1 de `supercronic-linux-amd64` v0.2.30 ne correspondait pas au binaire (build en échec) ; la valeur est désormais celle des notes de release, avec un commentaire qui impose de la recalculer à chaque changement de version.\
(3) `apt autoremove` supprimait aussi les bibliothèques d'exécution `libicu` et `libzip` : les extensions `intl` et `zip` ne se chargeaient plus, alors que le traitement Dependency-Check décompresse des rapports zip.\
(4) Le healthcheck appelait `pgrep`, absent de l'image, et échouait donc toujours ; il utilise `pidof`. Vérifié sur l'image construite : extensions chargées sans avertissement, `supercronic -test` répond « crontab is valid ».
- **Sécurité — healthcheck public (`/api/public/healthcheck/status`)** : le détail des erreurs internes (état de la base, nom de table) était renvoyé à tout visiteur anonyme. La réponse est désormais générique (`503`), le détail part dans les journaux.
- **Reconstruction de l'historique (`app:historique:rebuild`)** : deux défauts.\
(1) `HistoriqueRepository::insertHistoriqueAjoutProjet()` convertissait `date_version` en texte alors que la commande lui passe un `DateTime` : erreur « Object of class DateTime could not be converted to string » dès qu'une ligne existait déjà pour la version (la valeur est maintenant normalisée, comme `date_enregistrement`).\
(2) Une version déjà présente (code 23505) était comptée comme un échec et faisait retourner `FAILURE` ; elle est désormais indiquée « déjà présente(s) » sans être une erreur. Tests de non-régression qui échouent sur l'ancien code.
- **Reconstruction de l'historique — projet sans `sonar.projectVersion`** : sur une analyse sans version (SonarQube renvoie « not provided »), `app:historique:rebuild` échouait en SQLSTATE 23502 (`sonarqube_server_version` NOT NULL absent de la carte reconstruite, comme déjà corrigé pour la page Suivi) puis, cette colonne renseignée, créait une **2e ligne pour la même analyse** (la collecte écrit `date_version` en UTC, la reconstruction en heure locale ; `date_version` est un VARCHAR et une version non standard n'est pas dé-dupliquée par version). La commande lit désormais la version du serveur et ignore une analyse dont la clé existe déjà (`HistoriqueRepository::analyseExiste()`), comptée « déjà présente(s) ».\
Tests de non-régression qui échouent sans le correctif.
- **Page Accueil — routes des favoris** : `AccueilController::getListeFavoriProjet()` (`/api/secure/accueil/favori/liste/projet`) et `getListeFavoriVersion()` (`/accueil/favori/liste/version`) étaient déclarées `private` tout en portant `#[Route]` : le routeur ne pouvait pas les appeler et chaque URL répondait 500 (« should be public and non-abstract »). Les méthodes sont publiques ; la première reste réservée à `ROLE_GESTIONNAIRE`.\
Nouveau test `ControllerRoutesPubliquesTest` qui parcourt tous les contrôleurs et refuse toute méthode routée non publique (échoue sur l'ancien code, en nommant les deux méthodes).

### Documentation

- **README / mkDocs** : Statistiques régénérées le 15/11/2026 via `app:admin:refresh-stats`, la campagne complète avec couverture (`composer test:coverage`) et `phpstan analyse` : 4 658 tests / 11 981 assertions (3 955 / 10 209 en `unit`, 703 / 1 772 en `integration`), 81,24 % de lignes couvertes, PHPStan niveau 7 sans erreur ; code PHP : 328 fichiers, 56 559 lignes de code. Le relevé précédent (12/11/2026) donnait 4 232 tests / 11 430 assertions, 81,14 %.
- **Tests** : Nouveaux tests de régression pour 4 bugs corrigés dans cette version, tous sans couverture jusqu'ici — `StatistiqueControllerMaMoulinetteTest`/`UtilisateurCrudSortTest` (Integration, rendu/tri réels) ; `07-suivi.spec.ts`/`06-collecte-manuelle.spec.ts` (e2e Playwright : survol de graphique, chip de compteurs, rechargement de modale — comportements navigateur invisibles à Unit/Integration). Nouveau test pour le bug de dédoublonnage `DependencyCheckIngester` (`DependencyCheckIngesterTest`, une même dépendance apparaissant deux fois dans le rapport) ; le second bug (longueur de `dc_cve.cve_id`) n'a pas d'équivalent en Unit (`EntityManager` mocké, la contrainte de longueur PostgreSQL n'y est jamais exercée) — vérifié directement en conditions réelles, par une ré-ingestion complète du rapport ayant révélé le bug. Cette version ajoute 426 tests unitaires : jeton client (`ClientTokenVerifierTest`), mode démo (`ModeDemoTest`, `DemoModeSubscriberTest`), préparation des données (`DemoPreparerCommandTest`), reconstruction de l'historique, routes des favoris et garde-fou sur les méthodes routées (`ControllerRoutesPubliquesTest`).
- **Instance de démonstration** : nouvelle page `architecture/demo.md` (composition, isolation, restauration, reste à faire, pièges) ajoutée à la navigation mkDocs.
- **Instance de démonstration** : sections « Compte de démonstration » (rôle minimal et raison) et « Alimenter les données » (pile de préparation, `app:demo:preparer`, export, option `--export-seulement`) dans `architecture/demo.md`.
- **Sécurité / tests** : nouvelle section « Routes publiques et jeton client » dans `securite.md`, précisions dans `traitement.md`, `prod.md` et `test-e2e.md` (Spec 22). Nouveaux tests : `ClientTokenVerifierTest` (40), cas ajoutés à `BatchAutoControllerTest` et `HealthCheckControllerTest` ; ils échouent sur l'ancien code. Couverture de ces trois classes : 100 %, sauf le corps du constructeur privé de `ClientTokenVerifier` (volontairement non couvert, classe non instanciable).

## [2.7.0] - 07-11-2026

### Ajouté

- **Page Projet** : Le sélecteur de projet affiche désormais, juste au-dessus de la liste déroulante, le nombre total de projets du périmètre de l'utilisateur ainsi que leur répartition collectés (pastille verte) / à collecter (pastille grise) — jusqu'ici, seule la pastille individuelle de chaque projet dans la liste déroulante donnait cette information, sans vue d'ensemble. Entièrement calculé côté client depuis les données déjà transmises par `/api/secure/projet/liste` (aucun appel réseau supplémentaire), mis à jour aussi bien au chargement de la page qu'après chaque collecte réussie. Sur petit écran, les libellés texte sont masqués (seules les pastilles et les chiffres restent visibles, agrandies, pour éviter un retour à la ligne) ; le détail complet reste disponible aux lecteurs d'écran via un attribut `aria-label` dédié, à toutes les tailles d'écran.

### Corrigé

- **Page Suivi** : La modale « Ajouter une version » (`ApiSuiviController::suiviMiseAJour()`) omettait `sonarqube_server_version` dans les données envoyées à `insertHistoriqueAjoutProjet()` — ce repository liste explicitement toutes les colonnes de sa whitelist et bind `null` pour toute clé absente du payload, ce qui écrase le `DEFAULT 'inconnu'` de cette colonne `NOT NULL` et fait échouer l'INSERT en base réelle. Corrigé en reprenant le même appel à `GetSonarVersionService::getSonarQubeVersion()` que `CollecteController` (avec le même repli sur `'inconnu'` en cas d'échec HTTP). Le test du happy path masquait ce bug depuis l'origine : `insertHistoriqueAjoutProjet()` étant mocké en Unit, aucune assertion ne portait sur le contenu réel du `$map` envoyé — complété.
- **Menu icônes (en-tête, toutes les pages)** : La colonne du menu d'icônes (préférences/déconnexion) était en `small-7` au lieu de `small-6`, désalignée avec la colonne voisine sur petit écran.
- **Back-office › Utilisateurs** : Un clic sur l'en-tête de colonne « Groupe fonctionnel » du CRUD EasyAdmin déclenchait une erreur 500 (`could not identify an ordering operator for type json`) — ce champ est stocké en colonne `json` (non en `jsonb`), sans opérateur d'ordre en PostgreSQL, et restait sortable par défaut sur la page d'index. Scindé en deux champs (liste non triable / formulaire), même pattern déjà en place pour le champ `roles`, lui aussi en JSON.
- **Page Suivi** : Après une action dans la modale « Ajouter une version » ou « Modifier » (suppression d'une version, sélection/désélection du suivi, bascule « version de référence »), l'affichage de la page (compteur, graphiques, tableaux — tous rendus côté serveur au chargement initial, sans route JSON pour les rafraîchir en JS) ne se mettait jamais à jour sans un F5 manuel. Un gestionnaire existant ciblait un id (`#fermer-modifier-analyse`) renommé depuis dans le template, donc silencieusement inopérant ; la modale « Ajouter » n'avait quant à elle jamais eu de rafraîchissement. Les deux modales rechargent désormais automatiquement la page à leur fermeture (`closed.zf.reveal`, couvre aussi Échap et le clic extérieur, pas seulement le bouton « Fermer »).
- **Page Statistiques (`/statistiques/ma-moulinette`)** : Les graphiques (anomalies, projets) ne s'affichaient jamais (`JSON parse error` en console) — le template utilisait des accolades Twig simples (`{ chart_anomalies | raw }`) au lieu de `{{ chart_anomalies|raw }}` : syntaxiquement valide pour Twig (texte littéral, pas une erreur de parsing), donc jamais détecté par `lint:twig` ; `admin-stats.js` capturait l'erreur et abandonnait silencieusement le rendu.
- **Page Suivi (graphiques)** : Le survol d'un point des graphiques « Historique des anomalies » et RCI par portée déclenchait un `RangeError` (« Format string contains an unescaped latin alphabet character `l` ») — `tooltipFormat: 'll'` est un token Moment.js, pas date-fns (l'adaptateur réellement utilisé ici, `chartjs-adapter-date-fns`). Corrigé en `'dd LLL yyyy'`, cohérent avec le format déjà utilisé ailleurs dans le même fichier. Le rendu initial des graphiques n'était pas affecté, seule l'interaction (tooltip au survol).
- **Dépendances** : Mise à jour des dépendances. Passage à la version 8.1.11, pour résoudre une faille de sécurité, sur Symfony. Plancher de version (`^X.Y.Z`) de chaque paquet aligné sur la version réellement installée (vérifié avec le vérificateur de semver de Composer : 67/67 OK).
- **Collecte des Logger (plugin `track-logger-method`)** : `BatchCollecteLoggerController::parseIssueToDetail()` ne lisait que la clé `line` de la réponse SonarQube — or certaines issues n'ont jamais cette clé, seulement `textRange.startLine`, qui porte pourtant la même information. `logger_details.line_number` restait donc `NULL` pour ces lignes. Corrigé par un repli sur `textRange.startLine` avant d'abandonner.

### Documentation

- **Page Projet** : Nouvelle note décrivant le chip de compteurs total/collectés/à collecter, son calcul côté client et son comportement sur petit écran.
- **Page Suivi** : Nouvelle note décrivant le rechargement automatique des 2 modales à leur fermeture.
- **README / mkDocs** : Statistiques (lignes de code, nombre de tests/assertions, couverture) régénérées via `app:admin:refresh-stats` et `composer test:coverage` (4 231 tests / 11 426 assertions, 81,13 % de lignes couvertes).
- **Veille SonarQube** : Nouveau snapshot `bin/metrics/metrics_26.11.0.json` (0 changement vs 26.10.0) — dépréciation complète de `/api/hotspots/search,show,change_status` repérée (depuis la version SonarQube « 2026.4 », toujours fonctionnelle), migration vers `issues/search` différée à une future 2.8.0.
- **Tests** : Nouveaux tests de régression pour 4 bugs corrigés dans cette version, tous sans couverture jusqu'ici — `StatistiqueControllerMaMoulinetteTest`/`UtilisateurCrudSortTest` (Integration, rendu/tri réels) ; `07-suivi.spec.ts`/`06-collecte-manuelle.spec.ts` (e2e Playwright : survol de graphique, chip de compteurs, rechargement de modale — comportements navigateur invisibles à Unit/Integration).

## [2.6.0] - 04-11-2026

### Corrigé

- **Toutes les pages (prod/recette)** : La CSP `script-src 'self'` bloquait en réalité tout le JavaScript applicatif en environnement de PROD — asset-mapper rend `<script type="importmap">` et le point d'entrée `<script type="module">` en inline (pas de `src="..."`), jamais couvert par `'self'` seul. Reproduit sur la page de login (bouton « Afficher le mot de passe » totalement inopérant), sans aucune anomalie dans l'onglet Réseau des DevTools (le blocage CSP d'un script inline n'émet aucune requête). Un nonce par requête (`CspNonceProvider`) est désormais ajouté à `script-src` et injecté dans les 2 balises concernées ; le polyfill `es-module-shims` (3ᵉ bloc de script inline, conditionnel) est supprimé plutôt que couvert, inutile sur les navigateurs réellement ciblés (`importmap_polyfill: false`). Vérification en conditions réelles (Chromium headless, pas une hypothèse) : 2 bugs supplémentaires trouvés et corrigés avant mise en recette — une garde sur `Content-Type` empêchait toujours l'injection du nonce (en-tête pas encore posé à cet instant, `Response::prepare()` et ce subscriber partagent le même événement `kernel.response` à la même priorité) ; `'strict-dynamic'` a dû être ajouté à `script-src`, le nonce seul ne couvrant pas le chargement interne des CSS importées en JS par asset-mapper (`data:application/javascript,...`). Déployé en recette, un 3ᵉ bug est apparu sur le back-office : `'strict-dynamic'` désactive tout allow-listing par origine (y compris `'self'`), donc une balise `<script src="...">` classique sans nonce — ex. `/bundles/easyadmin/app.js`, rendue par du code vendor qu'on ne maîtrise pas — reste bloquée. `injectScriptNonce()` ajoute désormais le nonce à **toute** balise `<script>` du rendu qui n'en porte pas déjà un, plutôt qu'aux 2 seules balises inline d'asset-mapper. Un 4ᵉ bug, celui-là réellement côté infrastructure et non applicatif, a ensuite été identifié en déploiement réel : le gabarit nginx fourni (`docker/etc/nginx/sites-enabled/prod_ma_moulinette`) pose ses propres `X-Frame-Options`/`X-Content-Type-Options`/`X-XSS-Protection`/`Content-Security-Policy` statiques, en plus de ceux posés par `SecurityHeadersSubscriber` — avec deux `Content-Security-Policy` reçues, le navigateur applique leur **intersection** (jamais leur union), et la CSP statique de nginx (`script-src 'self'` sans nonce) neutralisait systématiquement celle, correcte, de l'application. Confirmé en isolant totalement la cause (CSP applicative désactivée puis retirée entièrement : le blocage persistait exactement aux mêmes lignes). Les 4 `add_header` du gabarit nginx sont désormais commentés (pas supprimés) ; la responsabilité des en-têtes de sécurité HTTP revient entièrement à l'application. Un interrupteur `$cspEnabled` (`services.yaml`, `true` par défaut) permet de désactiver la CSP applicative sans toucher au code si une autre couche en pose une — utile pour isoler ce genre de conflit sans devoir choisir entre « tout retirer » et « tout garder ». `.gitlab-ci.yml` : le script de déploiement ne recréait jamais `var/sessions/` après un déploiement (`var/` est entièrement ignoré par git, ce dossier ne survivait que par accident, protégé par une erreur de permission sur l'ancien cache qui empêchait le nettoyage complet) — `mkdir -p`/`chmod 777` ajoutés après l'extraction, et un `docker restart php-fpm-ma-moulinette` documenté en commentaire (désactivé par défaut, à activer si le cache applicatif redevient périmé malgré les `chmod`).
- **Back-office › Utilisateurs** : Un gestionnaire pouvait supprimer son propre compte depuis le CRUD EasyAdmin — la session restait authentifiée après la suppression de la ligne en base, et la requête suivante plantait (`EntityUserProvider::refreshUser()` ne retrouve plus l'identifiant : « You cannot refresh a user from the EntityUserProvider that does not contain an identifier. »). Reproduit en conditions réelles. `UtilisateurCrudController::deleteEntity()` compare désormais le courriel de la cible à celui de l'éditeur connecté et bloque la suppression (message flash), quel que soit son rôle.
- **Page Suivi** : La page renvoyait une erreur 500 (`SQLSTATE[42703] column "eco_rating" does not exist`) sur toute base dont la table `historique` avait été peuplée uniquement via les scripts de migration idempotents (pas via un install complet) — `migrations/POSTGRESQL/updates/08_alter_historique_eco_conception.sql` n'a jamais ajouté que 2 des 15 colonnes `eco_*` (Empreinte Écologique) depuis sa création, et son test d'existence portait sur une des 2 colonnes déjà présentes, ce qui faisait sauter tout le script sans jamais ajouter le reste, même rejoué. Les 13 colonnes manquantes sont ajoutées, le test d'idempotence porte désormais sur `eco_rating` (la colonne réellement absente).
- **Page Mes Projets / Statistiques Projet** : Audit des couleurs `!important` demandé par Sonar — 6 `!important` retirés (aucune règle à surcharger, ou spécificité déjà suffisante), 4 classes passées en sélecteur doublé plutôt que `!important` (`.couleur-vert`/`.orange`/`.rouge`/`.bordeaux`, posées en JS par-dessus des règles de même spécificité chargées après elles selon la page), 1 conservé volontairement et documenté (`.clicked-true`/`.clicked-false`, nécessaire pour surcharger un sélecteur ID).
- **Plusieurs pages** (OWASP, ZAP, Suivi, Préférences, Profil, Projet, Répartition par module) : `#c45d4e` (accent hover « danger »/suppression, et libellé de sévérité `.stats-list-orange`) échouait le contraste WCAG AA en texte sur fond clair (4,18:1, sous le seuil 4,5:1) — remplacé par `#ba5705` (rôle « texte orange », déjà la référence de l'application) ou `#bf0815` (rôle « texte/hover rouge »), selon l'usage réel de chaque occurrence.
- **Page Clean Code** : Le badge de niveau de risque (`.badge-level`) n'avait jamais de règle dans `clean-code.css` (la seule feuille importée par cette page) ni dans `common.css` — rendu sans aucun style depuis l'origine de la page. Portée depuis `dependency-check.css`, où la même convention existe déjà.
- **Page Dependency-Check** : Deux boutons (`#bouton-ouvrir-dc-index`, `#bouton-ouvrir-dc-history`) n'avaient jamais eu de règle dans le groupe de sélecteurs partagé de `dependency-check.css` — rendus sans style (base et `:hover`) depuis leur ajout.
- **Page Projet** : Le journal de collecte affichait toujours « (14) » pour l'étape finale (« La collecte des données est terminée »), numéro copié d'une étape antérieure — corrigé en « (17) », cohérent avec la numérotation réelle des étapes précédentes.
- **Toutes les pages** : Trouvés en vérifiant le correctif CSP ci-dessus en conditions réelles (Chromium headless) — 2 favicons jamais générés (`favicon/apple-touch-icon.png`, doublon d'une icône 180x180 déjà présente sous un autre nom ; `favicon/safari-pinned-tab.svg`, aucune source monochrome disponible) retirés de `head.html.twig` plutôt que fabriqués. Modale de choix d'avatar (incluse sur toutes les pages via `header.html.twig`) : l'avatar « chiffre 1 » référençait `avatar/chiffre/1.png`, absent du disque (seul `01.png` existe) — AssetMapper ne pouvant pas résoudre le chemin, le `<img>` pointait silencieusement vers l'URL brute, non servie. Même défaut (concaténation `~ i ~` incomplète) corrigé par anticipation dans `register.html.twig`, sans conséquence actuelle (boucle à une seule itération).

### Ajouté

- **Page Clean Code** : Les 3 tuiles « Impact qualité logicielle » (Maintenabilité/Fiabilité/Sécurité) affichent désormais la pire sévérité rencontrée pour chaque dimension (`maintainability_issue_severity`/`reliability_issue_severity`/`security_issue_severity`, métriques optionnelles SonarQube 26.3.0-26.9.0, collectées mais jamais affichées — leur sémantique n'était alors pas documentée). Confirmée via l'API SonarQube (`/api/metrics/search` : « Worst severity of {dimension} issues ») et par recoupement avec un projet (`/api/issues/search`, facette `impactSeverities`) : encodage 0/5/10/15/20/25 = aucune issue/INFO/LOW/MEDIUM/HIGH/BLOCKER.
- **Pages Actuator, Dependency-Check, ZAP** : Lien « Projet » ajouté au fil d'Ariane, entre « Accueil » et la page courante — raccourci direct, évite de repasser par la page d'accueil pour revenir sur le projet en cours.

### Modifié

- **Licence** : le code passe de CC BY-NC-SA 4.0 (licence non reconnue comme open source, sa clause « pas d'usage commercial » étant incompatible avec cette définition) à **AGPL 3.0 ou ultérieure** — licence à copyleft dont la clause réseau garantit que le logiciel reste ouvert même proposé comme service hébergé. La documentation (`README.md`, `mkDocs/docs/`) passe en CC BY-SA 4.0. Les versions publiées jusqu'à la 2.5.0 incluse restent sous l'ancienne licence (irrévocable) ; son texte est conservé dans `LICENSES/CC-BY-NC-SA-4.0.txt`. Détail et portée du changement : [LICENSING.md](LICENSING.md).

### Documentation

- **Page Répartition** : Mise à jour de la description du verrou de session du bouton « Historique », qui décrivait encore son intention d'origine (corrigée le 30/10/2026 — seule une vraie erreur serveur le déclenche désormais, plus le 404 normal « pas encore de données historisées »).
- **Architecture base de données** : Ajout des tables `owasp_details` et `accessibility`, absentes depuis leur création respective ; compteur de tables mis à jour (52 → 54).
- **Page Actuator** : Ajout du chemin de fer (absent jusqu'ici, contrairement aux autres pages applicatives) pour la liste `/actuator` et pour le formulaire partagé `/actuator/info`/`/actuator/{id}/modifier`.
- **Page ZAP** : Ajout du chemin de fer, absent jusqu'ici, y compris le tableau « Détail des alertes » et ses modales, jamais mentionnés dans la section « Contenu de la page » existante.
- **Gestion de la sécurité** : Table des en-têtes HTTP et nouvelle note décrivant le bug CSP/asset-mapper ci-dessus (cause, vérification, correctif).

## [2.5.0] - 01-11-2026

### Ajouté

- **Page OWASP** : Nouveau service `OwaspRuleClassifierService`, qui classe localement les vulnérabilités OWASP par catégorie (A1-A10, référentiels 2017/2021) à partir d'une table de correspondance règle → catégorie (65 règles SonarSource lues depuis les métadonnées officielles du plugin Java, 61 règles du plugin tiers FindSecBugs lues depuis leur tag `owasp-aX`).
- **Page OWASP** : Nouveau tableau de détail des 10 vulnérabilités OWASP les plus critiques (triées par sévérité : Bloquant > Critique > Majeur > Mineur), avec le nombre total réel affiché en dessous — jusqu'ici, le seul tableau de détail de la page ne listait que les Security Hotspots, jamais les vulnérabilités OWASP elles-mêmes. Nouvelle table `owasp_details` (une ligne par vulnérabilité classée et par référentiel, snapshot réécrit à chaque collecte comme `owasp`), alimentée au passage dans la collecte existante : `line`/`message` étaient déjà présents dans la réponse SonarQube déjà interrogée, simplement jamais capturés jusqu'ici, donc aucun appel réseau supplémentaire. L'export PDF est réorganisé en conséquence : une page dédiée à ce nouveau tableau, placée avant la page des Security Hotspots (déjà renommée le 27/10 pour clarifier qu'elle ne couvre jamais les vulnérabilités OWASP elles-mêmes).
- **Page Projet** : Le sélecteur de projet affiche désormais une pastille verte (« Collecté ») ou grise (« Jamais collecté ») à côté de chaque projet, pour savoir avant de cliquer sur « Peinture » si des données existent déjà — jusqu'ici, la seule façon de le savoir était de cliquer et d'obtenir un message d'erreur en l'absence de collecte préalable. Le signal repose sur `information_projet`, la toute première table peuplée par n'importe quelle collecte (interactive ou batch), avant tout autre indicateur. La pastille du projet qui vient d'être collecté bascule au vert immédiatement après succès, sans recharger la page ni refaire d'appel réseau.

### Corrigé

- **Page OWASP** : La facette officielle SonarQube (`owaspTop10`/`owaspTop10-2021`) ne classe jamais les règles du plugin tiers FindSecBugs (elles ne portent qu'un tag texte libre, jamais le bloc structuré `securityStandards` que lit la facette) — vérifié en direct sur une instance SonarQube réelle : 453 vulnérabilités d'injection SQL détectées par FindSecBugs sur un projet, 0 d'entre elles visibles via la facette. Le mécanisme de secours existant (classification par catégorie, un appel SonarQube par catégorie) ne récupérait que les compteurs globaux, jamais le détail par sévérité d'une catégorie classée uniquement par FindSecBugs (tableau de détail vide côté page malgré un total non nul). Remplacé par un appel unique, paginé, filtré sur la liste complète des règles couvrant OWASP (core + FindSecBugs), classées localement — `BatchCollecteOwaspController` ne fait plus qu'un seul appel SonarQube pour les vulnérabilités (hors Security Hotspots, toujours classés comme avant, non concernés par ce défaut).

### Modifié

- **Page OWASP** : La table `owasp` remplace ses 60 colonnes quasi identiques (`a1`..`a10` + 5 niveaux de sévérité chacune) et la colonne `source` par une seule colonne JSON `categories` (sparse, uniquement les catégories réellement touchées) — simplification du schéma, et la provenance de la classification (règle SonarSource, FindSecBugs, ou les deux) est désormais correcte par catégorie plutôt qu'approximée au niveau de la ligne entière.
- **Page OWASP** : Nouveau champ de répartition par module (`module_frontend`/`module_backend`/`module_autre`) sur les vulnérabilités OWASP, classées par la même méthode que RCI (regex sur le chemin du fichier) — remplace la répartition par module affichée jusqu'ici, basée sur les hotspots uniquement.
- **Page OWASP** : Bloc d'informations en tête de page restructuré : deux petites tuiles compteur (total + note A-E, Vulnérabilités OWASP et Hotspot) affichées en premier, suivies des deux tuiles de détail par sévérité — au lieu d'un seul bloc mélangeant vulnérabilités et hotspots. Nouvelle note A-E pour les vulnérabilités OWASP (jusqu'ici seul Hotspot en avait une), calculée sur la pire sévérité présente (Bloquant > Critique > Majeur > Mineur), même convention visuelle `.stat-note`/`note-vertX` que les tuiles Accessibilité/RCI/Empreinte Écologique de la page Projet (le tableau de synthèse A1-A10 garde son badge existant, inchangé). Nouveau callout indiquant le nombre de règles (SonarQube + FindSecBugs) couvrant le référentiel actif.
- **Page OWASP** : Les données du référentiel par défaut (2021 si disponible, sinon 2017) s'affichent désormais dès le chargement de la page, sans avoir à cliquer sur un bouton de référentiel au préalable ; les 3 boutons restent utilisables pour changer de référentiel ensuite.

### Corrigé (suite, vérification manuelle)

- **Page OWASP** : Le texte « Référentiel OWASP Actuel » était partiellement masqué par les tuiles d'informations qui le suivent directement (`margin-bottom` négatif hérité de l'ancienne mise en page à un seul fieldset) ;
- **Page OWASP** : Dans la modale de détail d'une catégorie, les badges de sévérité des vulnérabilités (Bloquant/Critique/Majeur) réutilisaient les couleurs à 3 niveaux des hotspots (Élevée/Moyenne/Faible) ; Mineur n'avait aucune couleur du tout (pas de pastille, désalignement visuel avec les 3 autres) — 4ᵉ couleur ajoutée (vert clair), complétant l'échelle A-E déjà utilisée ailleurs sur la page ;
- **Page OWASP** : Sur un projet sans aucun Security Hotspot classé OWASP, la colonne Hotspot du tableau de synthèse A1-A10 affichait un badge bleu (couleur par défaut de Foundation) au lieu d'un badge vert — le repli par défaut utilisait la classe littérale `a` au lieu de `note-a` (préfixe utilisé par toutes les autres couleurs de note de l'application), donc une classe CSS qui ne correspond à aucune règle ;
- **Page OWASP** : Le calcul de la note A-E des hotspots (`calculNoteHotspot()`, colonne Hotspot du tableau A1-A10) avait des trous aux valeurs de taux exactement égales à 0,31/0,51/0,71/0,81 — aucune des bornes (`>`/`<` strictes, pas de recouvrement) ne matchait ces valeurs précises, laissant le badge sans couleur (bleu par défaut de Foundation). Réécrit en cascade sans trou ;
- **Page OWASP** : Dans le tableau de synthèse A1-A10, un nombre de failles/hotspots à 2 chiffres (≥10) décalait le badge de note vers la droite par rapport aux lignes à 1 chiffre (le nombre n'avait pas de largeur fixe) — largeur minimale + alignement à droite ajoutés ;
- **Page OWASP** : Dans la modale de détail d'une catégorie, `.stat-list` utilisait `text-align: center` sur des éléments `display: inline-block`, ce qui ne les répartissait pas en colonnes correctement alignées (décalage visible entre les 4 colonnes Vulnérabilités et les 3 colonnes Hotspots). Remplacé par `display: grid` / `grid-auto-flow: column` ; la modale elle-même repasse de `reveal large` à `reveal small` (la largeur large n'était nécessaire que pour compenser l'ancien alignement défaillant) ;
- **Page OWASP** : Plusieurs clics rapprochés sur l'icône 🔎 d'une catégorie (le temps que l'appel AJAX réponde) empilaient autant de gestionnaires asynchrones en parallèle, chacun rouvrant/refermant la modale de détail à la résolution de sa propre promesse — jusqu'à une dizaine d'ouvertures/fermetures en rafale pour une dizaine de clics. Garde anti-double-clic ajoutée (les clics reçus pendant un chargement en cours sont ignorés) ; la modale s'ouvre désormais immédiatement avec un indicateur de chargement, plutôt que d'attendre la fin de l'appel avant de s'ouvrir ;
- **Page OWASP** : Le titre et la légende du tableau détaillé en bas de page (« Liste des failles de sécurité ») laissaient croire qu'il couvrait les vulnérabilités OWASP, alors qu'il n'a jamais listé que les Security Hotspots (fonctionnalité SonarQube appelée à disparaître) — titre et légende précisés, aucun changement de données (les vulnérabilités OWASP n'ont pas de détail ligne à ligne, seulement des compteurs par catégorie, déjà visibles dans la modale de détail du tableau de synthèse).

### Corrigé (suite, nouveau tableau de détail des vulnérabilités OWASP)

- **Page OWASP** : La première ligne (A1) du tableau de synthèse A1-A10 était visiblement plus haute que les autres — son icône SVG portait une coquille (`viewlight` au lieu de `viewbox`) depuis l'origine du tableau, jamais remarquée tant que personne n'avait comparé les 10 lignes côte à côte. Sans `viewBox` valide, le SVG ne respecte pas ses dimensions déclarées et se redimensionne hors normes. Corrigé ;
- **Page OWASP** : La modale de détail d'une catégorie (répartition par sévérité des vulnérabilités, ajoutée le 26/10) n'affichait plus aucune donnée — un renommage d'identifiants effectué en parallèle sur la page (préfixe `js-`) n'avait été répercuté que côté modèle, jamais côté script, qui continuait à cibler les anciens identifiants ; les données étaient bien reçues du serveur mais jamais injectées dans la page ;
- **Page OWASP** : Même défaut sur le tableau détaillé des Security Hotspots après un renommage similaire de son corps de tableau — une coquille (« hotpot » au lieu de « hotspot ») sur 2 des 3 références au nouvel identifiant empêchait le tableau de s'afficher ;
- **Page OWASP** : Dans la tuile « Répartition par module », les nombres (Frontend/Backend/Autre) et leurs pourcentages n'avaient aucune largeur fixe — un module à 0 ne s'alignait pas sous un module à 2 chiffres, chaque ligne démarrant à une position différente selon le nombre de chiffres affichés par les deux lignes voisines. Largeur minimale et alignement à droite ajoutés sur les deux colonnes (même principe que le correctif déjà appliqué au tableau de synthèse A1-A10) ;
- **Collecte OWASP** : Une collecte réelle sur un projet avec des messages SonarQube longs (notamment certaines règles FindSecBugs) faisait échouer tout l'enregistrement du détail des vulnérabilités (« valeur trop longue pour le type character varying(255) », transaction entière annulée) — le message et le chemin de fichier d'une issue n'étaient jamais bornés avant l'insertion, alors que les colonnes correspondantes sont limitées à 255 caractères. Tronqués par prudence avant l'enregistrement ;
- **Export PDF OWASP** : L'en-tête de colonne « Composant »/« Component » des deux tableaux de détail (vulnérabilités, hotspots) s'affichait dans une police minuscule et fine au lieu du style d'en-tête normal — la règle appliquant une police à chasse fixe réduite aux chemins de fichier des cellules ciblait par erreur l'en-tête lui-même (même classe CSS réutilisée sur les deux) ;
- **Page et export PDF OWASP** : La répartition par module (Frontend/Backend/Autre) affichée à côté d'un référentiel donné ne correspondait jamais à son propre total de vulnérabilités — trouvé en comparant le PDF du référentiel 2021 (83 vulnérabilités) à sa répartition par module, qui totalisait 541 (le total du référentiel 2017). La répartition était calculée une seule fois globalement (toute vulnérabilité classée sur au moins un référentiel), puis cette même valeur était reportée à l'identique sur les lignes 2017 et 2021 de la table `owasp` — ce défaut touchait aussi bien la page web que le PDF, les deux lisant la même donnée. Calculée désormais séparément pour chaque référentiel.

### Nettoyé (style inline, portée transverse à 24 fichiers)

- **Templates** : Suppression de 76 attributs `style="..."` figés sur 89 recensés dans `templates/` (Batch, ZAP, Statistique, Activity, Suivi, Dependency-Check, et les 10 gabarits d'export PDF `rapport/*`), remplacés par des classes CSS réutilisables — complète le même nettoyage déjà fait sur `owasp.css` lors du chantier ci-dessus. Les 13 occurrences restantes sont des styles réellement dynamiques (`--percent: {{ row.percent }}`, `height: {{ heightPx }}px;` pour les barres de graphique), une valeur par ligne qu'aucune classe statique ne peut remplacer. Nouvelles classes utilitaires génériques dans `common.css` (`display-none`, `width/height-100-percent`, `flex-direction-column`, `flex-1-1-auto`, `word-break-all`, `cursor-pointer`, `gap-05`, `font-size-075`, `font-weight-600`/`700`, etc.) ; classes propres à une page quand la valeur était spécifique (`dependency-check.css` : `dc-score-good`/`warn`/`bad` pour un score sécurité jusqu'ici en couleur conditionnelle inline, `min-height-320`/`280` ; `suivi.css` : `chart-container-360`) ; classes locales dans le `<style>` embarqué de chaque gabarit PDF autonome (Dompdf ne charge pas la feuille de style applicative) — `page-break-before`, répété tel quel 6 fois dans un seul fichier, en est le meilleur exemple.
- **Page Activity** : Le spinner de rafraîchissement (`$spinner.show()`/`.hide()` en jQuery) serait resté bloqué invisible après la conversion de son état initial en classe CSS — `.show()`/`.hide()` ne manipulent que le style inline, jamais une classe. `index-activity.js` bascule sur `.removeClass('display-none')`/`.addClass('display-none')`, seul endroit où le changement a nécessité de toucher du JS en plus du CSS/Twig.

### Corrigé (suite, vérification manuelle sur les projets de tests)

- **Page Projet** : Sur la tuile Accessibilité, la ligne « Anomalies » (total) collait au détail par langage juste en dessous — marge basse ajoutée, même convention déjà utilisée partout ailleurs sur la page (`margin-bottom-07`).
- **Page Projet** : La couleur de l'option survolée/sélectionnée dans le sélecteur de projet (select2) était trop proche de la couleur de fond, rendant l'option sélectionnée peu visible — passée de `#00445b` à `#ddd`.
- **Page Répartition par module** : Le bouton « Historique » pouvait rester bloqué sur le message générique « Une erreur générale […] a été rencontrée (Erreur 500). » pour le reste de la session, même après une Collecte + Analyse + Enregistrement réussis entre-temps — un verrou de session (`sessionStorage`) se posait sur **toute** réponse autre que 200/201, y compris le 404 normal « pas encore de données historisées » (un état attendu et récupérable, pas une panne). Une fois posé, le clic suivant ne rappelait plus jamais l'API et affichait ce message générique au lieu du vrai résultat. Seule une vraie erreur serveur verrouille désormais ; un rechargement de page n'est plus nécessaire pour s'en sortir.

### Corrigé (suite, badge de note vide sur le tableau de synthèse A1-A10)

- **Page OWASP** : Le badge de note pouvait s'afficher sans couleur ni lettre (`class="badge "`) dès qu'une catégorie comptait exactement 1 occurrence d'une seule sévérité (ex. une seule anomalie mineure) — l'initialisation par défaut (`c=[], n=[]`, des tableaux vides) ne retombait sur aucune valeur valide quand aucune des conditions de seuil (`> 1`, au lieu de `>= 1`) ne matchait. Corrigé sur les 40 occurrences concernées (A1-A10 × Mineur/Majeur/Critique/Bloquant) ; corrigé également, la catégorie A4 comparait ses propres compteurs à ceux de la catégorie A1 (copier-coller, oui c'est de ma faute).

### Modifié (palette des notes et des couleurs, portée transverse à 9 fichiers CSS)

- **Notes A-E** (badges `.note-a`..`.note-e` / `.note-vertX`/`.note-jaune`/`.note-orange`/`.note-rouge`, Quality Gate `.qg-warn`) : La note D passe de `#ba5705` (brun, contraste 4,67:1 avec du texte blanc — à la limite du seuil WCAG AA) à `#ed7d20` avec du texte noir (7,55:1). Même correctif appliqué aux notes B et C de l'ancienne convention (`common.css`), qui gardaient encore du texte blanc malgré un fond trop clair pour ce contraste (ratio ~2:1 et ~1,7:1) — la convention plus récente des tuiles (RCI/Empreinte Écologique/Accessibilité/OWASP) l'avait déjà corrigé, pas l'ancienne ;
- **Orange** : Deux teintes différentes et incohérentes coexistaient pour un même usage (texte sur fond clair) — `#c75e08` (`.couleur-orange`) et `#ba5705` (`.color-orange`) — unifiées sur `#ba5705`, la seule des deux qui passe le contraste WCAG AA (4,67:1 contre 4,17:1) ;
- **Page Accueil** : `.couleur-vert`/`.couleur-rouge` étaient redéfinies dans la feuille de style de cette page avec des valeurs différentes de celles de `common.css` (`#971c09`/`#187e3d` contre `#bf0815`/`#048404`), les deux en `!important` — ces 2 classes rendaient différemment selon que la page chargeait aussi cette feuille de style. Découplées des classes `.plus`/`.moins`, qui gardent désormais leurs propres couleurs ;
- **Visibilité au survol sur fond bleu** : Le lien du pied de page et l'accordéon des préférences changeaient de couleur au survol vers `#ba5705`, une teinte trop proche en luminosité du bleu maison (`#00445b`) pour être clairement perceptible (écart de contraste 2,27:1) — passés à `#ed7d20` (écart porté à 3,81:1) ;
- **Mes Projets** : Les badges Fiabilité/Sécurité/Maintenabilité (`span.label.success/.warning/.alert`) affichaient les couleurs par défaut de Foundation (vert vif, orange ambré, rouge brique), jamais alignées sur la palette du reste de l'application — recolorés sur `#077e07`/`#ed7d20`/`#d4333f`. Largeur désormais fixe par colonne plutôt que dépendante du nombre de chiffres affichés (ex. `47` et `104 337` prenaient des largeurs très différentes dans la même colonne) — Fiabilité/Sécurité restent étroites (violations corrigées en priorité, rarement plus de 10 000), Maintenabilité est plus large (10 000 à 100 000 courant).

### Ajouté (suite)

- **Page OWASP** : Les 2 tuiles compteur (Vulnérabilités OWASP, Hotspot) affichent désormais une bordure gauche colorée selon leur note A-E (même palette que les badges), sur le même principe que les tuiles de la page Code-Clean — posée dynamiquement en JavaScript, la note n'étant connue qu'après l'appel de peinture.

### Corrigé (suite, audit des `!important` sur les couleurs — relevé par Sonar)

- **6 `!important` retirés**, sans changement visuel : `.plus`/`.moins` (page Accueil) et le hover `#ffc` de `.source-link`/`.timeline a` (aucune autre règle à surcharger) ; le hover du bouton OWASP désactivé (le sélecteur était déjà plus spécifique que son voisin, ID + classe + `:hover` contre ID + `:hover` seul) ; `.section-sep th` de `statistique-projet.css` (classe non utilisée actuellement, qualifiée par précaution avec `.tbl-projets` pour rester correcte si elle est réutilisée un jour).
- **4 classes passées en sélecteur doublé** (`.couleur-vert.couleur-vert`, technique CSS standard — même résultat, aucun changement de markup) plutôt que `!important`, dans `common.css` et son duplicata `easy-admin.css` : ces classes sont posées en JS par-dessus d'autres règles de même spécificité (1 classe) chargées après elles selon la page, le gain de spécificité règle le problème sans dépendre de l'ordre de chargement.
- **1 `!important` conservé volontairement** (`.clicked-true`/`.clicked-false` de `common.css`), documenté en commentaire : posées en JS sur des boutons identifiés par **ID**, qui ont déjà leur propre `background-color` — un ID bat toujours une classe, `!important` est ici la seule façon de surcharger.

### Modifié (suite, normalisation de la page Statistiques › Projet)

- **Page Statistiques projet** : Les badges de note A-E (`.note-A`..`.note-E`/`.note-na`), de Quality Gate (`.qg-ok`/`.qg-ko`/`.qg-na`) et le texte des violations dépassant un seuil (`.num-warn`) utilisaient eux aussi les couleurs par défaut de Foundation, une 3ᵉ palette incohérente avec les 2 autres déjà normalisées sur cette page et sur Mes Projets — alignés sur `#077e07`/`#a3c50b`/`#edbf05`/`#ed7d20`/`#d4333f` (pairage du texte noir/blanc corrigé au passage sur la note D, qui restait en blanc sur un fond devenu trop clair), `#e0e0e0`/`#5f5e5e` pour l'état « non disponible » et `#bf0815` pour `.num-warn`. Pas d'équivalent orange pour la Quality Gate : SonarQube n'a que 3 états réels (OK/ERROR/absent), pas de palier intermédiaire.

## [2.4.0] - 27-10-2026

### Ajouté

- **Page ZAP** : Une clé Maven peut recouvrir plusieurs cibles DAST réelles (ex. tier présentation + tier métier d'une même application, suivis sous la même clé côté SonarQube mais scannés séparément) — la page affiche désormais une « lane » (KPI, graphiques, tableaux et historique entièrement indépendants) par cible (`target_url`) distincte détectée pour le projet, plutôt que de mélanger leurs scans dans un historique unique. L'export PDF accepte un paramètre `target_url` pour cibler la lane à exporter (repli sur la cible la plus récemment scannée si omis, pour les liens déjà existants) ;
- **Page OWASP** : La modale « Détail » d'une catégorie (icône 🔎 du tableau de synthèse) affiche désormais la répartition par sévérité des **vulnérabilités** (Bloquant/Critique/Majeur/Mineur), en plus de celle des hotspots (Élevée/Moyenne/Faible) déjà présente — elle ne montrait jusqu'ici jamais les vulnérabilités, même quand la catégorie en comptait ;
- **Personnalisation du nom affiché** : Le nom de l'application affiché dans l'interface (titre des pages, en-tête, pied de page, mentions légales, rapports PDF…) est désormais piloté par la nouvelle variable d'environnement `MA_MOULINETTE_NAME` (défaut : `Ma-Moulinette`), exposée à tous les templates Twig via une variable globale `app_name` — plus besoin de modifier le code pour déployer l'application sous un autre nom. Ne concerne pas le nom de domaine `ma-moulinette.fr` ni le dépôt GitHub, cités tels quels. Voir « Pour bien démarrer » pour la marche à suivre ;
- **Page Projet** : Nouveau bloc « Accessibilité », basé sur le tag SonarQube `accessibility` (122 règles CSS/Web/JavaScript/TypeScript, pas de facette WCAG officielle côté SonarQube) : nombre d'anomalies et note A-E globale, détaillées directement par langage (4 lignes, sans modale). Suit le pattern RCI (pas celui, défaillant, de l'Empreinte Écologique) : l'historique est alimenté par les deux pipelines, y compris un enregistrement manuel depuis la page. Disponible dans les deux présentations (classique et tuiles).

### Corrigé

- **Collecte** : SonarQube renvoie parfois une clé `<null>` dans `ncloc_language_distribution` quand il ne détermine pas le langage d'une partie du code (ex. `<null>=71;css=79;java=1948;...` — sa propre interface affiche « UNKNOWN » pour ce même cas) — la clé brute `<null>` remontait telle quelle jusqu'à l'affichage. Normalisée en « Inconnu » une seule fois, à la collecte (`BuildMapHistoryService`, point d'entrée partagé par la collecte interactive, le batch/cron et la commande de reconstruction de l'historique), pour ne plus avoir à la retraiter à chaque peinture ;
- **Page ZAP** : Le scan « le plus récent » affiché en tête de page pouvait être choisi de façon non déterministe quand deux scans partageaient exactement le même horodatage (`generated_at`) — cas réel après ingestion d'un rapport ZAP multi-site scindé en plusieurs rapports mono-site (même horodatage hérité du rapport d'origine). Un critère de tri secondaire (`id` décroissant) départage désormais les égalités, en faveur du scan le plus récemment ingéré ;
- **Page ZAP** : Ajustements de la modale de détail d'une alerte (taille agrandie, marge basse manquante sur le pied de modale) et d'un identifiant de bouton de fermeture manquant dans la feuille de style ;
- **Page ZAP** : Depuis l'introduction des lanes, les modales de détail d'une alerte ne s'affichaient plus pour aucune alerte, quelle que soit la page (boucle du template sur une variable qui n'existait plus au niveau racine) — corrigé en itérant sur les alertes de chaque lane ;
- **Page OWASP** : Le bouton d'accès à la page ZAP ne tenait plus compte que les scans sont désormais répartis en plusieurs cibles (lane) pour un même projet — corrigé pour afficher le bouton dès qu'au moins une cible a un scan, la page ZAP se chargeant elle-même de les restituer toutes ;
- **Export PDF ZAP** : L'aperçu tronqué de la description d'une alerte affichait les balises `<p>` du HTML d'origine de façon littérale (texte échappé, pas interprété) — nettoyé avant troncature ;
- **Page Projet** : Le journal de collecte affichait le même message (« J'ai trouvé X failles. ») pour les référentiels OWASP 2017 et 2021, sans distinction — impossible de savoir lequel des deux comptes concernait quel référentiel. Chaque message précise désormais le référentiel ;
- **Page OWASP** : Au clic sur une barre du graphique « Répartition des failles », l'infobulle affichait `[object Object]%` au lieu du nombre réel — `context.parsed` est l'objet `{x, y}` du point sous Chart.js, pas directement la valeur ; corrigé pour lire `context.parsed.y` ;
- **Page Projet** : Lancer une collecte puis cliquer directement sur « Enregistrer » sans passer par « Afficher » faisait planter `enregistrement.js` (`TypeError: Cannot read properties of null (reading 'dataset')`, sans message pour l'utilisateur) — un élément du DOM posé uniquement par `peinture.js` était lu sans garde-fou. Message clair désormais affiché (« Aucune donnée à enregistrer : lance une Peinture avant d'enregistrer. ») ;
- **Page OWASP** : Trois bugs réels dans le calcul des vulnérabilités par catégorie, trouvés en recoupant les résultats réels d'un projet avec des appels API SonarQube directs — secours par tag `owasp-aXX` zéro-paddé ne matchant jamais le vrai format des tags (`owasp-a6`, pas `owasp-a06`), bascule tout-ou-rien par référentiel masquant les catégories classées uniquement par tag dès qu'une autre catégorie du même référentiel était classée par la facette officielle, répartition par sévérité structurellement vide pour toute catégorie classée par la facette officielle — voir la documentation « Page OWASP » pour le détail complet des 3 bugs ;
- **Page OWASP** : Le comptage par sévérité de la modale « Détail » d'une catégorie (hotspots) ne filtrait pas par référentiel — il sommait silencieusement 2017 et 2021, affichant le même résultat quel que soit l'onglet actif. La modale affichait aussi le contenu de la catégorie précédemment cliqué pendant un instant avant de se mettre à jour (ouverture avant la fin du chargement asynchrone) ;
- **Page OWASP** : La modale « Détail » d'une catégorie était trop étroite pour aligner ses 4 colonnes de sévérité des vulnérabilités sur une seule ligne (la 4ᵉ passait à la ligne, incohérent avec la ligne de hotspots juste en dessous) et son titre n'utilisait pas la police/le style du reste de la page — largeur et titre alignés sur la convention du reste de l'application ;
- **Page Projet (Accessibilité)** : Un langage absent du projet (aucune ligne dans `ncloc_language_distribution`, ex. TypeScript sur un projet qui n'en a pas) affichait `0` anomalie et aucune note — indiscernable d'un langage réellement présent et sans aucune anomalie trouvée. `0` reste désormais réservé à ce dernier cas ; un langage absent affiche un tiret grisé (nouvelle classe `.note-gris`) et son appel API `/api/issues/search` n'est plus effectué du tout ;
- **Page Projet (tuiles)** : Sur la tuile « Répartition », la ligne « Maintenabilité » (deux compteurs non compressibles, mauvaises pratiques réelles / total) débordait de la tuile dès qu'un projet comptait beaucoup de violations. Scindée en deux sous-lignes (« Réelles » / « Total », même convention que le détail par langage d'Accessibilité), sans changer la largeur des tuiles ;
- **Page Projet** : `clean_screen()` (effacement de l'écran avant une nouvelle collecte) ne nettoyait pas les champs Accessibilité (compteur et note globaux, détail par langage, attribut `data-accessibility-mesures-json` posé par la peinture) — les anciennes valeurs restaient affichées pendant le chargement d'une nouvelle collecte. Corrigé, sur le même modèle que le bloc Empreinte Écologique voisin ;
- **Migrations** : La table `accessibility` n'avait ses index et commentaires de colonnes que dans le script idempotent (`updates/13_create_accessibility_table.sql`), pas dans les fichiers centralisés utilisés par une installation complète (`40_indexes/indexes.sql`, `60_comments/comments.sql`) — une base créée via `99_master_install.sql` se serait retrouvée sans ces index/commentaires, contrairement à une base mise à jour via le script idempotent. Complété, aligné sur `eco_conception` ;
- **Historique** : L'entité Doctrine `Historique` n'avait jamais été mise à jour avec les 15 colonnes `accessibility_*` — contrairement à RCI et à l'Empreinte Écologique, dont les colonnes équivalentes sont mappées depuis leur introduction. La colonne SQL et la whitelist d'insertion dynamique (`HistoriqueRepository::$historiqueColumns`) étaient correctes, seule l'entité elle-même ignorait ces colonnes (aucun getter/setter, pas de contrainte de validation sur les notes). Complété, aligné sur le bloc Empreinte Écologique voisin.

### Sécurité

- **Page ZAP** : La description, la solution et la référence de chaque règle ZAP (HTML fourni par le catalogue de règles de ZAP) étaient rendues sans aucune neutralisation côté Symfony (`|raw`), malgré un commentaire de sécurité dans le code indiquant l'inverse — un rapport déposé via `POST /api/secure/zap/upload` (protégé par jeton, mais pas par validation de contenu) aurait pu faire exécuter du JavaScript dans le navigateur d'un utilisateur consultant la page. Ces 3 champs sont désormais neutralisés une seule fois, à l'ingestion, via [symfony/html-sanitizer](https://symfony.com/doc/current/html_sanitizer.html) (voir la documentation « Gestion de la sécurité »), avant toute persistance en base.

### Documentation

- **Architecture base de données** : La page décrivant le modèle de données n'avait pas suivi l'ajout des tables ZAP (DAST) (`zap_processing_queue`, `zap_scan`, `zap_rule`, `zap_finding`, `owasp_dast`) ni de `eco_conception` (Empreinte Écologique, Creedengo) — nouveau diagramme entité-relation pour le domaine ZAP, nouvelle section dédiée, et l'ensemble des compteurs (tables, index, commentaires, contraintes, fonctions) recomptés et mis à jour ;
- **Page ZAP** : Nouvelle section décrivant les lanes (plusieurs cibles sous une même clé Maven) et le paramètre `target_url` de l'export PDF ;
- **Sécurité** : Nouvelle section décrivant la neutralisation du HTML externe des règles ZAP ;
- **Page OWASP** : Nouvelles notes décrivant les 3 bugs du calcul par catégorie (secours par tag, fusion catégorie par catégorie, répartition par sévérité) et les bugs de la modale « Détail » (filtre référentiel manquant, contenu pas à jour, absence de sévérité des vulnérabilités) ;
- **Page Projet** : Nouvelle note décrivant le crash d'enregistrement sans Peinture préalable et son correctif ;
- **Pour bien démarrer** / **Architecture technique** : Nouvelle section décrivant la variable `MA_MOULINETTE_NAME` et sa distinction avec `MARQUE_ENTREPRISE_SHORT`/`MARQUE_ENTREPRISE_LONG` (auteur/éditeur, pas le nom du produit) ;
- **Page Projet** : Nouvelle section « Bloc Accessibilité » décrivant le choix du tag `accessibility` (plutôt que `wcag`), l'absence de détail par critère WCAG exploitable via l'API, le pattern d'historique (aligné sur RCI, pas sur l'Empreinte Écologique) et la distinction « 0 mesuré » / « non calculable » ;
- **README** / **Tests unitaires et d'intégration** : Statistiques (lignes de code, nombre de tests/assertions, couverture) régénérées via `app:admin:refresh-stats` et `composer test:coverage` (4 220 tests / 11 380 assertions, 80,95 % de lignes couvertes), version affichée alignée sur 2.4.0 ;
- **Tests** : `Entity\Accessibility` et `Repository\AccessibilityRepository` n'apparaissaient même pas dans le rapport de couverture (0 % réel, comme l'entité `EcoConception`, un gap déjà existant dans le projet) — 48 nouveaux tests ajoutés (`AccessibilityCaseTest` : 18 paires getter/setter, `AccessibilityValidationTest` : contraintes `Assert` NotBlank/Length/PositiveOrZero/Choice exercées avec le vrai validateur Symfony, `AccessibilityRepositoryTest` : `handleDatabaseException` et les branches `catch`/`rollback` des 3 méthodes SQL). `Entity\Accessibility` passe à 98,27 % de lignes couvertes, `AccessibilityRepository` à 100 % ;
- **Tests** : `Entity\Historique` n'avait jamais été mise à jour avec les 15 colonnes `accessibility_*`, contrairement à ses équivalentes `rci_*`/`eco_*` — 25 tests supplémentaires (`HistoriqueCaseTest`, `HistoriqueValidatorTest`) couvrent désormais les getters/setters et les contraintes de validation des 5 notes A-E, et `HistoriqueRepositoryTest` (Integration) prouve que ces colonnes sont réellement persistées par l'INSERT dynamique de `HistoriqueRepository`, pas silencieusement ignorées par sa whitelist statique. Une fixture `AccessibilityFixtures` (nouvelle, calquée sur `RciFixtures`) corrige par ailleurs une incohérence : Accessibilité disait suivre le pattern RCI partout, sauf pour son test Integration, qui construisait ses données sans fixture.

## [2.3.0] - 25-10-2026

### Ajouté

- **Préférences** : Nouvelle option « Presentation » sur `/preferences` (même mécanisme de bascule Oui/Non que les favoris) permettant de choisir, pour la page Projet, entre la présentation classique (3 colonnes) et une nouvelle présentation en tuiles (une tuile par domaine : Application, Volumétrie, Complexité, Qualité interne, Tests & Violations, Analyse, Empreinte, Qualité, Répartition, Dette). Désactivée par défaut (présentation classique) pour ne rien changer aux utilisateurs existants ;
- **Mes Projets** : Ajout d'un encart d'information précisant que la colonne Version correspond à la version analysée lors de la dernière collecte, pas nécessairement à la dernière version publiée du projet ;
- **Page Projet** : Affichage de métriques déjà collectées et persistées par SonarQube, mais jamais montrées jusqu'ici, dans les deux présentations (tuile et classique) — statut du cycle de vie des violations (ouvertes/confirmées/réouvertes) et violations acceptées à fort impact dans le bloc Tests & Violations ; détail de la couverture (lignes/branches/conditions non couvertes) et de la duplication (lignes/blocs/fichiers dupliqués), avec une barre de progression pour chacune des deux mesures globales, dans le bloc Qualité interne ; nombre total de points de complexité cyclomatique et cognitive (nouvelle section « Points de complexité »), en plus des ratios déjà affichés, dans le bloc Complexité.

### Corrigé

- **Mes Projets** : Les en-têtes de colonne du tableau (DataTables) restaient alignés à gauche malgré la classe `text-center` ajoutée dans le template — la feuille de style du thème DataTables/Foundation (`table.dataTable thead th { text-align: left; }`) est plus spécifique que la classe utilitaire Foundation `.text-center` et la surcharge systématiquement, y compris sur la ligne d'en-tête groupée (colspan) que les réglages `columnDefs`/`className` de DataTables ne peuvent pas atteindre. Corrigé en ciblant l'ID de la table (`#table-mes-projets thead th.text-center`), pour les deux lignes d'en-tête ;
- **Page Projet (tuiles)** : Dans les nouveaux blocs de présentation en tuiles, chaque titre de section avait une balise `<span>` d'icône mal fermée (`<span aria-hidden="true">🏀<span>Titre</h2>`), ainsi qu'un attribut `title` mal orthographié (`titre=`) et une coquille visible (« NoS0NAR » au lieu de « NoSONAR ») — ces deux dernières également présentes dans le bloc classique correspondant, corrigées aux deux endroits ;
- **Page Projet (tuiles)** : Les tuiles utilisaient une largeur calée sur leur contenu (`large-auto`), ce qui donnait des tuiles de largeurs très inégales sur une même ligne au sein d'un même bloc — remplacées par des largeurs fixes par breakpoint. L'espacement entre tuiles est désormais géré par `grid-margin-x` (compense proprement la gouttière à tous les breakpoints, y compris en mode empilé sur mobile, contrairement à une marge manuelle sur les cellules) ;
- **Page Projet (tuiles)** : Les icônes de section (emoji) étaient répétées sans distinction entre plusieurs tuiles d'un même bloc (⚾/🏀/👜 réutilisés partout) — remplacées par des icônes distinctes et porteuses de sens ; la tuile « Répartition » dupliquée (deux tuiles portant le même nom pour des données différentes : violations/scope d'un côté, répartition par module applicatif de l'autre) a été renommée en « Modules » ;
- **Page Projet** : La ligne « Dette technique » de la tuile/bloc Dette pouvait chevaucher la ligne suivante (« Ratio de dette ») quand la durée affichée était longue, faute de place sur une ligne partagée avec le label et le bouton de détail — scindée en deux lignes (label + bouton, puis la durée sur sa propre ligne) ;
- **Page Projet** : En largeur mobile, la marge fixe de 2rem de part et d'autre du contenu de la page laissait trop peu de place aux tuiles, provoquant des débordements visuels — réduite (0,2 à 0,5rem selon la largeur) sur ce breakpoint uniquement ;
- **Page CoSUI** : Le graphique de distribution des notes touchait le pied de page, faute de marge sous le dernier bloc de contenu — ajout de la marge standard déjà appliquée ailleurs dans l'application ;
- **Sécurité HTTP** : Les tests `SecurityHeadersSubscriberTest` (Unit et Integration) attendaient encore un en-tête `Content-Security-Policy` en environnement de débogage, alors que le correctif CSP du 21/10 (désactivation volontaire du CSP quand `kernel.debug` est vrai, pour ne plus bloquer les scripts injectés par la Web Debug Toolbar) a changé ce comportement — tests mis à jour pour refléter le nouveau comportement voulu (aucun CSP en dev, CSP complet en prod) ;
- **Page Accueil** : Le batch d'analyse User-Agent (`runBatch()`) est désormais aussi déclenché depuis la page Accueil (en plus de Projet et Statistique), avec une taille de lot codée en dur (`100`) au lieu du paramètre configurable `USER_AGENT_BATCH_AUTOMATIQUE` déjà utilisé par les deux autres pages — corrigé pour respecter ce réglage, y compris la désactivation du batch quand la variable d'environnement est vide ;
- **User-Agent** : Deux appels concurrents à `runBatch()` (déclenchables depuis Accueil, Projet et Statistique) pouvaient sélectionner et traiter le même événement en double, faute de verrouillage lors de la réclamation du lot — nouvelle méthode `UserAgentEventRepository::claimPendingEvents()` (`SELECT ... FOR UPDATE SKIP LOCKED` dans une transaction courte), qui remplace l'ancien verrouillage ligne par ligne non protégé contre la concurrence. Même principe déjà utilisé par `DcProcessingQueueRepository`/`ZapProcessingQueueRepository::claimNextBatch()`.

## [2.2.0] - 18-10-2026

Ajout de nouvelles fonctionnalités à l'application.

### Ajouté

- **USER_AGENT** : Personnalisation du nombre de `USER_AGENT` traité par le batch automatique (page PROJET) et manuel (index). Attention, deux nouvelles propriétés doivent être ajoutées.
- **Tests** : Ajout des tests unitaires pour couvrir les paramètres du nombre de tracements à réaliser en manuel ou automatique ;
- **RCI** : Intégration de l'indicateur RCI (plugin `sonar-rci`) aux indicateurs standards, avec un détail par module (frontend/backend/autre/inconnu) en plus de la mesure globale — nouvelle table `rci`, colonnes `historique.rci_*` (indicateur, note, nombre de lignes de code et poids des anomalies, pour le global et chaque module), calculé automatiquement à la suite de la collecte (aucune action manuelle requise). Côté page Projet : note A-E affichée à côté de la Quality Gate, et nouvelle fenêtre de détail (tableau + graphique en barres empilées RCI/dette) par module.
- **Anomalies** : Répartition des anomalies par portée SonarQube (`MAIN` = code source, `TEST` = code de test), globale et par catégorie (bug/vulnérabilité/mauvaise pratique) — 8 nouvelles colonnes sur la table `anomalie` et sur `historique`, calculées par les deux flux de collecte (batch/cron et interactif). Côté page Projet : ligne « Scope Main/Test » (répartition en %) et nouvelle fenêtre de détail (tableau + graphique en barres empilées) par catégorie, sur le même modèle que RCI.
- **Historique** : Chaque ligne de `historique` porte désormais la version du serveur SonarQube qui l'a produite (colonne `sonarqube_server_version`, simple marqueur de traçabilité, « inconnu » si la requête échoue — aucun affichage associé) ;
- **Suivi** : Tendance RCI et Scope Main/Test ajoutée à la page Suivi (tableau de synthèse + nouveau graphique en lignes pleines) et au rapport PDF (tableau de synthèse + nouvelle page dédiée RCI : note, indice global, indice ncloc, indice de dette, par version) ;
**Empreinte Écologique** : Nouvel indicateur basé sur les plugins SonarQube Creedengo (creedengo-java/javascript/php/python, détection d'anti-patterns éco-conception) — nombre d'anomalies, dette estimée et note A-E (seuils SQALE 5/10/20/50%, identiques au RCI), globaux et par langage (Java/JavaScript/PHP/Python), calculés automatiquement à la suite de la collecte (aucune action manuelle requise), nouvelle table `eco_conception` + colonnes `historique.eco_*`. Activable via la propriété applicative `CREEDENGO_ENABLED` (même principe que l'extension `track-logger-method`) : désactivé par défaut, les serveurs SonarQube sans ces plugins ne sont pas impactés et la page Projet affiche `-`. Côté page Projet : ligne « Empreinte Écologique » (nombre d'anomalies + badge de note).
- **Mesures** : Collecte des 3 métriques `maintainability_issue_severity`, `reliability_issue_severity`, `security_issue_severity` (apparues sur SonarQube entre les versions 26.3.0 et 26.9.0, pas encore documentées par SonarSource au moment de l'ajout) — nouvelles colonnes nullables sur `mesures` et `historique`, valeur brute (pas de note A-E, sémantique pas encore connue). Récupérées via un appel `/api/measures/component` séparé et non bloquant : un serveur qui ne les connaît pas encore renvoie simplement `null` sur ces 3 colonnes, sans impacter le reste de la collecte des mesures. Collecte uniquement pour l'instant (pas d'affichage sur la page Projet) ;
- **ZAP (DAST)** : Nouvel indicateur complémentaire au module OWASP existant (analyse statique SonarQube) : ingestion de rapports produits par le scanner dynamique [ZAP](https://www.zaproxy.org/), postés par la CI via `POST /api/secure/zap/upload` (token bearer dédié, file d'attente, worker `app:zap:process`, découplé des pipelines de collecte habituels — même principe que l'extension OWASP Dependency-Check déjà en place). Les alertes ZAP sont automatiquement regroupées par catégorie OWASP Top 10 (2017 et 2021, les deux référentiels déjà utilisés côté analyse statique), nouvelle table `owasp_dast`. Nouvelle page `/zap`, accessible comme Dependency-Check depuis la page OWASP (rôle `ROLE_SECURITY`) : indicateurs clés, répartition par catégorie et par niveau de risque, graphiques (dont l'évolution dans le temps) et historique des analyses. Nouvelle commande `app:zap:purge` (purge des rapports terminés plus anciens que N jours, même principe que `app:dependency-check:purge`) ;
- **Commandes Prod** : Journalisation dédiée des commandes planifiées par le cron Docker (`app:*`) sur un nouveau channel Monolog `cron` (fichier `var/log/cron.log` en production), plutôt que sur le journal applicatif générique — consultable depuis la page d'administration des journaux (nouveau filtre « Cron »). S'applique à 8 des 10 commandes de `src/Command/Prod/` (les 2 exceptions : `app:sonar:compare-metrics`, outil de diagnostic sans journalisation, et `app:dependency-check:reprocess`, outil de reprise manuelle jamais planifié) ;
- **RGPD** : Purge automatique du journal des modifications de rôle (`app:user-role-log:purge`), de l'activité de collecte SonarQube (`app:activity:purge`, tables `activity`/`activity_historique`) et des événements/analyses User-Agent (`app:user-agent:purge`, tables `user_agent_event`/`user_agent_analysis`), jusqu'ici conservés sans limite — comble l'écart identifié dans [l'analyse de conformité RGPD](mkDocs/docs/ma-moulinette/conformite/rgpd.md). Durées de rétention par défaut (365 jours pour les deux premiers, 180 jours pour la donnée purement statistique User-Agent) réglables sans redéploiement via les variables d'environnement `USER_ROLE_LOG_RETENTION_DAYS`/`ACTIVITY_RETENTION_DAYS`/`USER_AGENT_RETENTION_DAYS`, cron quotidien ;

### Modifié

- **Historique** : Pour une version RELEASE, RC, BETA ou ALPHA, enregistrer une nouvelle analyse de la **même** version remplace désormais la ligne existante au lieu d'en créer une nouvelle (une seule ligne par version, la plus récente). Les versions SNAPSHOT ne sont pas concernées : leur numéro de version ne change pas entre deux analyses (plusieurs par jour en développement), chaque analyse reste donc historisée comme avant ;
- **Code-Clean** : Suppression du style inline sur la page (dashboard) ;
- **Statistiques** : Ajustement de la taille du titre (index) ;
- **Tests** : Utilisation de la fixture dc-json 2048-1.0-SNAPSHOT dans les deux tests "skipped" par faute de trouver un rapport dans /var ;
- **Doc** : Mise à jour des statistiques de tests (README, page d'accueil mkDocs, test-unitaire.md) ;
- **RCI** : Le calcul global et le détail par module partagent désormais une seule taxonomie de sévérité (sélectionnée selon la version de SonarQube) au lieu de deux paires de colonnes distinctes (`rci_core_*`/`rci_2024_*` fusionnées en `rci_indicator`/`rci_rating`) ;
- **PHPStan** : Campagne de réduction de la dette niveau 6 (153 → 68 notifications) — ajout des types manquants (propriétés, paramètres, retours, generics `ServiceEntityRepository`), typage explicite des doublures PHPUnit (`&MockObject`/`&Stub`) sur les propriétés de test, sans changement de comportement ;
- **Tests** : Couverture de lignes portée de 79,54% à 80,29% (objectif SonarQube) — complète les tests getter/setter des entités `Historique`, `Mesures`, `Anomalie`, `Owasp`, `BatchExecutionJournal` (attributs ajoutés aux sessions précédentes jamais exercés par un test) et crée les tests manquants pour `Rci`/`CleanCode` (aucun test unitaire n'existait pour ces deux entités, seuls les tests d'intégration les touchaient indirectement) ;
- **Appels SonarQube** : Le paramètre `componentKeys` de `/api/issues/search` (renommé `components` depuis SonarQube 10.2) est désormais choisi dynamiquement selon la vraie version du serveur interrogé (`GetSonarVersionService`, mise en cache 5 minutes), au lieu d'être codé en dur — `components` par défaut, `componentKeys` uniquement sur confirmation d'un serveur 8/9. Aucun changement de comportement sur les serveurs actuellement supportés (l'ancienne clé reste acceptée partout, seul un avertissement de dépréciation disparaît des journaux SonarQube).
- **Anomalies actives** : Le filtre de statut sur `/api/issues/search` (`statuses`, déprécié depuis SonarQube 10.4) est lui aussi choisi dynamiquement selon la vraie version du serveur — `statuses=OPEN,CONFIRMED,REOPENED` pour les serveurs 8/9/10, `issueStatuses=OPEN,CONFIRMED,ACCEPTED` à partir de 2024 (modèle de statuts redéfini par SonarQube, pas un simple renommage). Au passage, les 6 contrôleurs concernés utilisent désormais le même périmètre d'anomalies « actives » (certains ne filtraient jusqu'ici que sur `OPEN` seul). Vérifié en conditions réelles (comparaison de totaux avant/après un changement de statut réel sur un projet) — voir `mkDocs/docs/ma-moulinette/application/projet.md` pour la règle complète et ses conséquences.

### Corrigé

- **Anomalies par module** : Un projet jamais collecté côté anomalies (frontend/backend/autre/inconnu, répartition par portée MAIN/TEST) affichait `0` comme s'il avait été collecté avec zéro anomalie par module, au lieu de `-` (pas encore collecté). Corrigé côté `ApiPeintureController` (`?? null` au lieu de `?? 0`) et côté JS (`peinture.js` route désormais ces 4 champs par le helper d'affichage commun ; les champs non collectés ne sont plus écrits dans un `data-*` attribut, pour qu'`enregistrement.js` les transmette comme réellement absents plutôt que comme la chaîne `"null"`, qui aurait fait échouer l'enregistrement en base) ;
- **RCI** : Le report des indicateurs RCI globaux (indicateur/note) vers `historique` était incomplet lors de l'enregistrement interactif (page Projet) — seul le détail par module était pris en compte, pas la mesure globale ;
- **RCI** : La lecture de la dernière mesure RCI ne gérait pas le cas d'un projet sans collecte RCI préalable (absence de ligne en base), ce qui pouvait remonter des valeurs incohérentes au lieu d'un simple « aucune donnée » ;
- **Répartition** : Sélection de la facette de sévérité par son nom plutôt que par sa position dans la réponse SonarQube, pour rester correcte quel que soit le nombre de facettes demandées ;
- **Anomalies** : Les colonnes `historique.repartition_frontend/backend/autre/inconnu` restaient toujours vides lors d'une collecte planifiée ou manuelle (seule la saisie interactive les renseignait) — la répartition par module n'était historisée que dans un seul des deux flux de collecte ;
- **Historique** : Le nom de colonne envisagé pour la version du serveur SonarQube (`version_sonar`) était déjà pris par `information_projet.version_sonar`, qui désigne un concept différent (nombre de versions connues) — renommé en `sonarqube_server_version` avant toute collecte réelle ;
- **Appels SonarQube** : Quand une facette demandée n'existe pas sur la version du serveur interrogé (ex. `owaspTop10-2021` sur un serveur en version 8, cf. `SONAR_VERSION`), le message technique brut de SonarQube est désormais remplacé par un message explicite pointant vers le paramètre à vérifier, au lieu d'être affiché tel quel ;
- **Rapport PDF Suivi** : Les pastilles de note A-E et Quality Gate (tableaux « Synthèse Qualité », « Suivi des anomalies », tuiles KPI de la page de garde) étaient invisibles dans le PDF — un reformatage antérieur avait répété la classe CSS (`note note-{{...}}`) sur plusieurs lignes, ce qui scinde la classe en plusieurs mots invalides en HTML (`note-` et la lettre séparément) au lieu d'un seul (`note-a`) ; le texte restait alors blanc sur fond blanc. Remis sur une seule ligne.

## [2.1.0] - 20-09-2026

Ajout de nouvelles fonctionnalités à l'application. Mise à jour des dépendances symfony et des statistiques du projet.

### Ajouté

- **Statistiques** : Ajout de l'analyse automatique des statistiques d'utilisation de l'application à l'ouverture de la page projet.
- **Markdown** : Ajout des règles d'exclusion légitimes (MD024).
- **SQL**: Ajout du script d'update automatique de la table ma_moulinette (mise à jour des version 2.0.0 vers 2.1.0).

### Modifié

- **Code-Clean** : Ajout d'une private static pour remplacer un string littéral dans la page `StatistiqueController` ;
- **Symfony** : Migration 8.0.15 en 8.1.7 ;
- **README** : Nouveau tableau sur l'état du projet ;

## [2.0.2] - 19-09-2026

Corrections mineures.

### Ajouté

**Avatar** : Ajout du focus lors de la sélection de l'avatar sur l’événement 'change-me'.

### Modifié

- **Code-Clean** : Correction des balises fermantes et manquantes dans les templates Twig (owasp, accueil, auth, profil, batch, activity, preference projet, plan-du-site, statistiques) ;

### Corrigé

- **Avatar** : Correction du contentType du script `details.js` qui bloquait l'appel Ajax sur le choix de l'avatar.

## [2.0.1] - 13-09-2026

Corrections mineures.

### Modifié

- **projet** : Correction du nettoyage des valeurs quand on relance une collecte sur un projet déjà collecté et affiché ;
- **code-clean** : Correction des balises fermantes dans les templates Twig (erreurs de parsing) ;
- **formatage** : Conversion de certains fichiers en UTF-8 BOM (Windows) vers UTF-8 (Linux) pour éviter les erreurs de parsing Twig, remplacement du formateur twig par html dans vscode et reformatage de tous les fichiers Twig ;

## [2.0.0] - 06-09-2026

Reprise complète du projet initial (Symfony 5.4 / SQLite) vers une architecture Symfony 8 / PostgreSQL 18. Périmètre couvert depuis `v1.6.0`.

### Ajouté

- **Framework** : intégration de `knplabs/knp-paginator-bundle` ;
- **Docker** : stack `docker-compose.yml` complète (base de données, PHP-FPM, cron, NGINX), crontab planifiant les jobs `OWASP DependencyCheck`, `clean-tags`, `collecte` et `activity` via un sidecar Supercronic ;
- **Base de données** : table `Actuator`, colonnes `tags`/`visibilité` sur `liste_projet`, colonnes `mode_collecte`/`utilisateur_collecte` sur la quasi-totalité des tables, tables `batch_traitement`/`batch_profiling` ;
- **Sécurité** : rôles étendus (`COLLECTE`, `BATCH`, `ACTUATOR`, `SUPER_ADMIN`, `INTERNAL`…) ; authentification **LDAP** (OpenLDAP, Microsoft AD) en complément du local, avec provisioning automatique ; honeypot anti-bot sur l'inscription ;
- **Back-office EasyAdmin** : CRUD dédiés groupes fonctionnels/utilisateur, portefeuilles de projets et batch ; nouvelle page **Journal des rôles** (consultation, archive CSV/PDF) ; nouvelle page **Logs applicatifs** ;
- **Traitement & Profiling** : nouveau module de file de traitement (déclenchement manuel/automatique de la collecte, files distinctes, identifiants Ulid, journal d'exécution) et nouvelle page de mesure des performances des traitements ;
- **Actuator** : nouveau module de collecte pour applications Java (déclaration de points d'accès, extraction des clés JSON à chaque analyse, pastille et modale sur la page Projet) ;
- **Pages applicatives** : refonte ou enrichissement de Accueil (vues Projet/Version/Vide), Profil (suivi des référentiels), Activité (nouvelle page), Projet (dette technique, LOGGER Java, répartition par langage, NoSonar), Suivi (tableau des mesures), OWASP (référentiels 2017/2021), Préférences (versions favorites multiples) ;
- **Authentification** : indicateur de qualité du mot de passe à l'inscription, changement de mot de passe forcé à la première connexion admin, option « voir mon mot de passe » ;
- **Accessibilité (RGAA)** : mise en conformité progressive de l'application (sémantique HTML, ARIA, sous-titres) ;
- **Tests** : suite **Playwright End-to-End** (22 suites, `tests/e2e/`) couvrant les parcours applicatifs et back-office critiques — voir [Tests End-to-End](mkDocs/docs/ma-moulinette/developpement/test-e2e.md) ; couverture unitaire/intégration portée à 80 % (`tests/Unit` + `tests/Integration`).

### Modifié

- **Framework** : migration PHP 8.5.5 NTS, Symfony 6.4 → 8.0, PostgreSQL 18 (depuis SQLite), Twig 3, Doctrine DBAL 4/ORM 3, EasyAdmin 4, PHPStan/PHPUnit ;
- **Documentation** : migration vers **mkDocs** (Material) ;
- **Transverse** : décommissionnement de Webpack au profit de **Symfony asset-mapper** ; réécriture des processus de collecte (suppression de la duplication batch/utilisateur) ; normalisation des messages (flash, JS, logs) ; centralisation du traitement des erreurs HTTP/SQL ;
- **Actuator** : collecte **best effort** (un point d'accès en échec n'interrompt plus la collecte du projet) ;
- **Analyse statique** : campagne de réduction PHPStan, dette ramenée de 4 820 à 150 erreurs résiduelles (niveau 6 retenu comme cible du projet).

### Supprimé

- Table `tags` (remplacée par les colonnes `tags`/`visibilité` de `liste_projet`) ;
- Bookmark de préférence en base de données (remplacé par `sessionStorage`) ;
- Suite `tests/Functional` (remplacée par la suite Playwright End-to-End) ;
- « Mode Test » applicatif (remplacé par une vraie base de données de test).

### Sécurité

- Durcissement des contrôles d'accès serveur sur les CRUD EasyAdmin (Utilisateur, Groupes, Portefeuille, Batch), jusque-là protégés par le seul pare-feu ;
- Filtrage par groupe fonctionnel sur les endpoints Suivi/COSUI (périmètre applicatif, pas seulement l'authentification) ;
- Limitation de débit (`symfony/rate-limiter`) sur l'endpoint public de healthcheck.

## [1.6.0] - 30-11-2022

- [CSS] Utilisation du référentiel des couleurs SonarQube pour afficher les notes. Pages concernées : [home], [projet], [owasp], [suivi] et [cosui].
- [Page_COSUI] Ajout d'une page de synthèse de type Comité de Suivi (i.e COSUI) ;
- [CSS] La variation des indicateurs utilise maintenant la class [down] pour marquer une amélioration c'est-à-dire une baisse des signalements, la flèche est verte et pointe vers le bas et [up] pour marquer une augmentation des défauts. La flèche pointe vers le haut sa couleur est rouge ;
- [Page_Projet] Ajout du bouton COSUI ;
- [CSS] Refactorisation des class js- et -enabled pour la page [PROJET] ;
- [Page_Projet] Renommage de la page anomalie.details.html.twig en details.html.twig ;
- [Page_Home] Ajout d'un raccourci pour ouvrir directement la page de suivi ;
- [Page_Suivi] Amélioration de l'information utilisateur de la fenêtre modale d'ajout d'une version ;
- [Page_Suivi] Refactorisation de la page pour prendre en compte le référentiel des couleurs sonar ;
- [Page_Home] Ajout des indicateurs de visibilités ;
- [Page_Suivi] Amélioration de la gestion des codes HTTP (404) ;
- [Page_Dashbord] Ajout du contrôle d'intégrité de la base de données ;
- Mise à jour symfony 6.1.8 ;

## [1.5.0] - 12-10-2022

- [Page_Home] : Gestion des versions ;
  - On vérifie si la version de l'application est dans la table [ma_moulinette] ;
  - On affiche un message  à l'utilisateur si la version de la base est plus ancienne que la version de l'application ;
- [Docker] : Mise à jour de la configuration pour la stack docker ;
- [Symfony] Migration 5.4.4 vers 6.1.4 ;
- [PHP] Migration 8.1.10 ;
- [Securité] Ajout d'un cipher de type legacy pour les accès depuis un serveur NGINX ;
- [Configuration] Remplacement des chemins absolus par des chemins relatifs pour la BD ;
- [Sécurité] Filtrage des connexions par type d'HOST (domaine, IP, RegEx) ;
- [Authentification] Gestion des utilisateurs.
  - Ajout de la table [utilisateur] ;
  - Ajout d'un formulaire de connexion [login] ;
  - Ajout d'un formulaire d'inscription [register];
  - Ajout d'un formulaire de bienvenue [welcome], une fois l'inscription réalisée ;
  - Ajout de l'option **remember-me** ;
  - Ajout d'un firewall et des rôles [USER], [GESTIONNAIRE] et [PUBLIC_ACCESS] ;
  - Ajout des icônes **logout** et **dashboard** et **utilisateurs** dans le haut de page ;
- Ajout du module EasyAdmin :
  - Personnalisation des pages, du menu et des contrôleurs CRUD ;
  - Ajout des indicateurs et des statistiques globales sur la page Dashboard ;
  - Ajout de la page de gestion des comptes utilisateurs [ROLE_GESTIONNAIRE] ;
  - Ajout d'un lien vers la page [HOME] ;
- Activation et optimisation du cache opCahe (pour la prod uniquement);
- Refactoring complet de la documentation ;
- [Projet] Ajout de l'événement **Collecte** sur le bouton `C` du menu rapide ;
- [Erreurs] Personnalisation des erreurs HTTP (en production) ;
- [Utilisateur] Ajout du compte admin ;
- [Home] refactoring de la page :
  - Suppression du code JS et HTML pour les composants nécessitant un droits Admin dans SonarQube ;
  - Suppression des appels Asynchrone JS pour afficher le nombre de projet et de profil ;
  - Ajout de la table properties, contenant la nombre de projet, de profil en base et sur le serveur et leur date de modification ;
  - Ajout dans le contrôleur du processus de gestion des projets et des profils (anciennement en JS) ;
  - Amélioration de l'affichage des messages d'alerte. Suppression du statut pour des callout ;
  - Affichage du nombre de projet et de profil en plus/moins ;
  - Correction SonarQube ;
- [Profil] Correction de l'affichage du statut Actif lors du rechargement de la liste ;
- [Paramétrage] Choix de la fréquence de mise à jour. Par défaut 1 jour ;

## [1.4.0] - 06-07-2022

- [Page Projet] : Modification du pictogramme (SVG) pour le bouton répartition ;
- Modification des appels de web-service Asynchrones (11). Utilisation de la méthode Promise + Callback (await) ;
- [Page Projet] : Modification de la fenêtre modale 'liste des projets'. Ajout des actions suivantes :
  - [V] Sélectionner un projet de la liste et déverrouiller tous les boutons ;
  - [S] Supprimer le projet de la liste des projets déjà analysés ;
  - [C] Lance la collecte des indicateurs SonarQube et le calcul des agrégats ;
  - [R] Lance la restitution des données calculés ;
  - [I] Ouvre la page de suivi des indicateurs ;
  - [O] Ouvre la page du rapport OWASP ;
  - [RM] Ouvre la page de suivi de la répartition par module ;
- [Page Projet] : Ajout de l'attribut "liste" de type boolean à la table "Anomalie" pour gérer l'affichage ou non, du projet, dans la liste des projets déjà analysés.

## [1.3.0] - 03-07-2022

- [Page Suivi] : Correction de l'affichage du tableau de suivi des anomalies par type et sévérité ;
- [Page Projet] : Correction - le bouton analyse Owasp est bloqué tant que l'utilisateur n'a pas choisi un projet ;
- [Page Répartition] Correction - "Impossible to access a key ("setup") on a string variable ("NaN")." ;
- [Page Suivi] : Remplacement des valeurs "null" par -1 au lieu de 0 ;
- [Page Suivi] : Amélioration de l'affichage du tableau de suivi par type d'anomalies (i.e. mise en couleur des types) ;
- [Page Suivi] : Prise en compte de la version de référence pour le tableau de suivi des anomalies par type et sévérité ;
- [Page Répartition] : Ajout du tableau de bord par répartition : frontend, backend, autre ;
- [Page Répartition] : Ajout de l'Indice de Confiance ;
- [Page Répartition] : Masquage des tableaux vides (Fiabilité, sécurité et maintenabilité) ;
- [Page Répartition] : Ajout de la notion de set-up pour la gestion des versions collectées dans la table temp_repartition ;
- [Architecture] :Séparation des EntityProviders : **default** pour la base des données agrégées et **secondary** pour la base des données d'analyse ;
- [Architecture] : Reworking des requêtes pour la base temp. Suppression des requêtes avec EntityManager (SQL), ajout des requêtes en utilisant le ManagerRegistry (findBy,etc...) ;
- [Page Répartition] : Amélioration de l'affichage du tableau des sévérités par type de la page "Repartition". Utilisation d'un accordéon pour réduire la taille de la page ;

## [1.2.6] - 02-06-2022

- [Suivi des indicateurs] : Correction de la méthode de suppression d'une version dans la fenêtre modale "Modifier les paramètres" ;

```plaintext
Uncaught PHP Exception Doctrine\DBAL\Exception\SyntaxErrorException:
"An exception occurred while executing a query: SQLSTATE[HY000]:
General error: 1 near "4.1": syntax error"
```

- [Suivi des indicateurs] : Amélioration de l'affichage du graphique (mode responsive) ;
- [Suivi des indicateurs] : Correction des labels tronqués en haut du graphique ;
- [Suivi des indicateurs] : Modification de la méthode d'injection des données pour le graphique ;

## [1.2.5] - 24-05-2022

- Corrections de l'affichage de la note pour les vulnérabilités et du nombre de mauvaises pratiques, du tableau de la fenêtre modale "ajouter une analyse" (BoardController.php et app-dash.sj) ;
- Correction de l'enregistrement des données collectées lors de l'ajout d'une analyse historisée. Ajout des attributs obligatoires dans la requête (facultatifs en version 1.2.0).
- Formatage et nettoyage de toutes les requêtes complexes SQL : `trim(preg_replace("/\s+/u", " ", $sql))` ;
- Remplacement dans la page de suivi des indicateurs des valeurs null enregistrées avec la valeur "-1" par un tiret "-" ;
- Ajout du rechargement de la page de suivi des indicateurs quand on clique sur le bouton "fermer" de la fenêtre "ajouter une analyse" ;
- Correction du problème des valeurs "null" pour les hotsposts (valeurs non calculés sur les anciennes version de SonarQube) ;
- Correction de la date dans le tableau de suivi quand on ajoute une version depuis l'historique (date du jour au lieu de la date de la version) ;

## [1.2.4] - 17-05-2022

- Ajout de nouvelles exceptions sur les modules Backend et Autre ;
- Mise à jour de la documentation
- Correction du tri sur le tableau des hotspots (page OWASP / Détails).
- Ajout de l'attribut "niveau" à la table hotpspot_details pour gérer le tri ;
- Remplacement du mot "Batch" par "Autre" pour prendre en compte les modules de type "Batch" ou les Autres ;
- Modification des tables : Anomalie, Historique et HotspotDetails pour prendre en compte le changement de l'attribut "batch" par "autre" ;

## [1.2.3] - 12-05-2022

- Correction du traitement et de l'affichage de failles par module.

## [1.2.2] - 11-05-2022

- Ajout d'une base vierge pour démarrer ;
- ApiProjectController : Warning: Undefined array key "date_enregistrement" (ligne 1461) ;
- Correction du format de la date : date("m/d/Y) à date("d/m/Y) pour la page dash, profil et home ;
- Correction de l'ordre des colonnes pour le tableau de suivi des sévérités par type ;
- Correction des hotspots corrigés et toujours en base ;
- Correction "Warning: Undefined array key [line]", suppression de l'affectation en double ;
- Correction de la page OWASP (erreurs typographiques lors de refactoring) ;

## [1.2.1] - 08-05-2022

- Erreur : "Cannot instantiate interface Psr\Log\LoggerInterface". On n'utilise plus l'instanciation (new LoggerInterface) mais l'injection de dépendance ;
- Erreur de syntaxe dans l'utilisation de littérales dans le contrôleur ApiProjetContrôleur ;
- Suppression des dépendances inutiles dans HomeControleur et ProfilControleur ;
- Correction des fautes et erreur de typographie dans le fichier readme.md ;

## [1.2.0] - 05-05-2022

- Corrections SonarQube ;
- Ajustement du niveau de log (debug-->info) ;

## [1.1.0] - 24-04-2022

- Mise à jour du modèle de base de données ;
- Collecte des sévérités par type lors de la collecte, enregistrement dans la table historique, attention le modèle de la table est changé, il faut ajouter les nouveaux attributs (cf. readme);
- Suppression de la table temp_anomalie et réutilisation de la table anomalie, pour enregistrer le détail des sévérités par type ;
- Ajout dans la page du suivi des indicateurs, d'un tableau permettant d'afficher par version, le type d'anomalie par sévérité des trois dernières versions ;
- Correction du problème d'affichage des favoris et de la valeur de référence ;
- Ajout de la date de la version pour les tableaux de suivi ;

## [1.0.0] - 10-04-2022

- Ajout d'un exemple d'édition pour la page suivi des indicateurs ;
- Amélioration de la page et indication de la sévérité en rouge ou vert en fonction de la tendance.

## [0.0.11] - 07-04-2022

- Mise en place du socle de génération de rapport PDF ;
- Ajout dans le tableau de suivi des violations par sévérité mineure ;
- Correction de la couleur pour indiquer la version de référence (rouge) ;

## [0.0.10] - 02-04-2022

- Correction de l'affichage des notes lorsque l'on importe une version manuellement depuis la fenêtre d'ajout de la page de suivi ;
- Blocage des boutons quand le projet n'est pas choisi dans la page projet ;

## [0.0.9] - 31-03-2022

- Remplacement des favicons et du logo ;
- Correction de l'affichage de la version de référence et des favoris (problème de Boxing du Boolean initial et favori );
- Ajout d'un lien "modification" sur la page de suivi des mesures.
  - Permet de supprimer une version ;
  - Active ou désactive, pour une version, le statut favori ;
  - Active ou désactive, pour une version, le statut référence ;
- Reworking des favoris dans la page home ;
- Correction de l'affichage quand le nombre de violations est >20000 (20k) ;

## [0.0.8] - 29-03-2022

- Corrections et amélioration ;
  - Ajout de la note Z pour les applications n'ayant de hotposts ;
  - Correction typographique ;

## [0.0.7] - 28-03-2022

- Version de recette ;
- Mise à jour de la documentation ;
- Mise à jour de la procédure de démarrage et d'arrêt ;

## [0.0.6] - 18-03-2022

- Corrections Sonarqube ;
- Amélioration de la page de suivi des indicateurs (Dash) ;
  - Affichage de la version de référence ;
  - Affichage des 9 dernières versions ;
- Ajout d'un formulaire d'ajout d'une version à partir des données Sonarqube disponible dans l'historique ;
- Refactoring de la sauvegarde ;
- Refactoring de la méthode d'ajout manuel d'une version ;
- Corrections des bugs ;

## [0.0.5] - 13-03-2022

- Ajout de la page dash, pour afficher des tableaux de suivi ;
- Ajout du tableau de suivi des versions analysées ;
- Ajout de graphique pour suivre l'évolution des violations par type ;
- Ajout du tableau de suivi des violations par modules (webapp - front, api - back et batch) ;
- Ajout du tableau de suivi les violations par sévérité (bloquant, critique et majeur) ;

## [0.0.4] - 01-03-2022

- Refactoring de la page projet, création d'une page détails ;
- Mise en place d'un système de sauvegarde pour les données calculées ;
- Correction des bugs ;

## [0.0.3] - 25-02-2022

- Correction de bug ;
- Tests de reprise de plusieurs gros projets à plus de 10000 défauts ;
- Migration de la page security en OWASP ;

## [0.0.2] - 24-02-2022

### Fonctionnalités principales

- Création de la page **Home** :
  - Ajout du header/footer ;
  - Ajout du fil d’Ariane ;
  - Ajout d'une zone pour afficher les traces ;
  - Ajout d'un spinner (à revoir) ;
  - Ajout d'un bouton pour lancer la collecte des projets disponibles sur le serveur sonar ;
  - Affichage du nombre de projets disponible ;
  - Ajout d'un bouton pour afficher la liste des profils qualités ;
  - Affichage du nombre de profils disponible ;
  - Ajout d'une zone Favori, pour afficher les projets favoris (partielle) ;
  - Ajout du bouton "mon projet" pour accéder à la page des projets ;

- Création de la page **Projet** :
  - Ajout du header/footer ;
  - Ajout du fil d’Ariane ;
  - Ajout d'une zone pour afficher les traces ;
  - Ajout d'un spinner (à revoir) ;
  - Ajout d'un bouton pour lancer la collecte des données depuis le serveur Sonar ;
  - Ajout d'une liste de sélection avec recherche à partir de deux lettres ;
  - Ajout d'un petit-cœur, pour marquer les projets Favoris ;
  - Ajout d'un bouton permettant d'afficher l'ensemble des projets présents dans la base locale et ceux en favoris ;
  - Ajout d'un bouton permettant la génération et la restitution des indicateurs (i.e. la peinture) ;
  - Ajout d'une zone **Information** et NoSonar permettant d'afficher les informations générales sur le projet sélectionné :
    - Le nom ;
    - La clé ;
    - Le nombre de versions release ;
    - Le nombre de versions snapshot ;
    - Un bouton "Autre" qui permet d'afficher un graphique représentant la distribution des versions ;
    - La version de la dernière application analysée ;
    - La date de la dernière version analysée ;
    - Le nombre d'exclusions de type @supressWarbing et NoSonar ;
  - Ajout de la zone **Projet** permettant l'affichage des informations techniques du projet :
    - Le nombre de lignes de code ;
    - La couverture de tests ;
    - Le nombre de tests unitaire ;
    - Le niveau de duplications du code ;
    - Le nombre de défauts ;
    - La répartition de la dette technique : fiabilité, sécurité et mauvaise pratique ;
    - Les notes pour les indicateurs qualités et la répartition des hotspots ;
  - Ajout de la zone **Qualité** permettant d'afficher pour chaque indicateur qualité la distribution selon la sévérité ;
  - Ajout d'un bouton permettant d'aller sur la page **Sécurité** OWASP (en cours de migration) ;

- Création de la page **Profil** :
  - Ajout du header/footer ;
  - Ajout du fil d’Ariane ;
  - Affichage du tableau de répartition des règles par langage ;
  - Affichage de la distribution depuis un graphique ;

### Reste à faire

1. Afficher sur le page Home, les projets favoris ;
2. Ajouter la page OWASP Top 10 ;
3. Ajouter le Top 10 des violations ;
4. Ajouter un tableau consolidé permettant la distinction entre la partie frontend (présentation) et backend (métier) ;
5. Ajouter une timeline pour suivre les projets dans le temps et afficher les modifications ;
6. Ajouter les rapports PDF avec les éléments détaillés nécessaires pour les développeurs ;

## [0.0.1] : 24/01/2022

- Création du projet sous Symfony
- Reprise du projet développé eb HTML/CSS, Javascript + DexieJS ;
- Migration sous Symfony 5.4, php 8.1.0 ;
- Migration dexieJs vers SQLite 4 ;
- Migration du code en HTML/JS vers PHP, Twig ;
- Migration vers webpack ;
