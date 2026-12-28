# 🧩 Ma-Moulinette

[![Version](https://img.shields.io/badge/version-2.14.0-blue)](CHANGELOG.md)
[![PHP](https://img.shields.io/badge/PHP-%E2%89%A5%208.5.12-777BB4?logo=php&logoColor=white)](https://www.php.net/)
[![Symfony](https://img.shields.io/badge/Symfony-8.2.2-000000?logo=symfony&logoColor=white)](https://symfony.com/)
[![PostgreSQL](https://img.shields.io/badge/PostgreSQL-18-4169E1?logo=postgresql&logoColor=white)](https://www.postgresql.org/)
[![Tests](https://img.shields.io/badge/tests-5259%20passed-success?logo=phpunit&logoColor=white)](mkDocs/docs/ma-moulinette/developpement/test-unitaire.md)
[![Assertions](https://img.shields.io/badge/assertions-13758-success)](mkDocs/docs/ma-moulinette/developpement/test-unitaire.md)
[![Coverage](https://img.shields.io/badge/coverage-82.83%25-brightgreen)](mkDocs/docs/ma-moulinette/developpement/test-unitaire.md)
[![PHPStan](https://img.shields.io/badge/PHPStan-level%207-blueviolet?logo=php&logoColor=white)](https://phpstan.org/)
[![Licence](https://img.shields.io/badge/licence-AGPL%203.0-blue)](LICENSE)

┏┓┏┓┏┓━┏━━┓━┏━━━┓\
┃┃┃┃┃┃━┗┫┣┛━┃┏━┓┃\
┃┃┃┃┃┃━━┃┃━━┃┗━┛┃\
┃┗┛┗┛┃━━┃┃━━┃┏━━┛\
┗┓┏┓┏┛━┏┫┣┓━┃┃\
━┗┛┗┛━━┗━━┛━┗┛  NeXt 2.14.0 Release on December 2026 !

**Ma-Moulinette** est une application web open-source dont l’objectif est de **simplifier la consultation et le suivi des indicateurs de qualité logicielle** collectés depuis un serveur **SonarQube**.

Elle s’appuie sur les **API publiques** de SonarQube et est **compatible** avec les versions :

- SonarQube **8.9.9 LTS**
- SonarQube **9.9.8 LTS**
- SonarQube **10 LTA**
- SonarQube **2024 LTA**
- SonarQube **2025 LTA**
- SonarQube **2026** (2026-12)

> [!NOTE]
> L'application est compatible pour la version 8 et 9 avec l'extension track-logger-method-1.4.0-RELEASE et avec la version track-logger-method-2.0.0-RELEASE pour SonarQube 10 , 2024, 2025 et 2026.

_
> [!CAUTION]
> Pour les versions **8, 9, 10, 2024 et 2025**, l'application part du principe que le serveur SonarQube interrogé est sur la **dernière version LTS/LTA connue** de sa ligne (tableau ci-dessous) — un point-release intermédiaire peut manquer des métriques récentes.
>
> **Exception : l'année en cours (2026)**. Aucune LTA finale n'est encore connue pour cette ligne, donc aucune version précise n'est exigée. Certaines métriques apparues en cours d'année (ex. `maintainability_issue_severity`, `reliability_issue_severity`, `security_issue_severity`, cf. [CHANGELOG](CHANGELOG.md)) peuvent être absentes selon le point-release exact de votre serveur — ce n'est pas bloquant : elles sont collectées via un appel séparé et non bloquant, et remontent `null` si le serveur ne les connaît pas encore.
>
> | `SONAR_VERSION` | Dernière LTS/LTA connue | Statut |
> | --- | --- | --- |
> | `8` | 8.9.9 | Clôturée |
> | `9` | 9.9.8 | Clôturée |
> | `10` | 10.7 | Clôturée |
> | `2024` | 24.12.0 | Clôturée |
> | `2025` | 25.12.0 | Clôturée |
> | `2026` | *26.5.0* | Année en cours, voir ci-dessus |
>
> ⚠️ À mettre à jour lors du passage à l'année 2027 :\
> Ajouter une ligne `2027` et fixer la LTA finale de la ligne 2026 dans ce tableau.
> Pour le moment la version 2026.4 est la dernière LTA connue, mais elle n'est pas encore LTA finale.

## 💡 Philosophie du projet

Conçue à la fois comme **outil de pilotage qualité** et **cadre pédagogique**, Ma-Moulinette est utilisée :

- comme **plateforme de démonstration et d’expérimentation** dans l’enseignement supérieur (BTS, BUT, Licence, etc.) ;
- comme **projet support** pour la formation aux bonnes pratiques de développement, d’intégration continue et de qualité logicielle.

Ce double objectif a guidé son développement : offrir une **application robuste, claire et documentée**, tout en restant **accessible aux étudiants et formateurs**.

## 📜 Licence

> [!NOTE]
>
> - **Code** : [GNU AGPL 3.0 ou ultérieure](LICENSE) (`AGPL-3.0-or-later`), licence à copyleft : le logiciel reste ouvert, y compris lorsqu'il est proposé comme service web.
> - **Documentation** (`README.md`, `mkDocs/docs/`) : [CC BY-SA 4.0](mkDocs/LICENSE.md).
>
> **Changement de licence.** Depuis le 4 novembre 2026, le code est distribué sous AGPL 3.0. Jusqu'à la version 2.5.0 incluse (tag `v2.5.0`), il était publié sous [CC BY-NC-SA 4.0](LICENSES/CC-BY-NC-SA-4.0.txt) ; ces versions restent sous cette licence. L'usage commercial est désormais autorisé, à condition de respecter le copyleft. Les en-têtes de fichiers antérieurs mentionnent encore l'ancienne licence : en cas de contradiction, le fichier [LICENSE](LICENSE) prévaut. **Motif et portée du changement : [LICENSING.md](LICENSING.md)**. Attributions : [NOTICE](NOTICE).

## 📖 Histoire du projet

Le projet est né lors d’un échange avec mes étudiants en **stage PHP/Symfony**, autour de l’analyse de code et de la qualité logicielle avec **SonarQube**.
L’idée initiale : concevoir une **application web simple** en **HTML5/JS**, illustrant les bonnes pratiques de développement et d’architecture.

La première version, développée en une dizaine de jours, reposait sur :

- **HTML5 / CSS / JavaScript**,
- **IndexedDB (Dexie.js)** pour le stockage local.

Cette version légère et autonome permettait un **suivi local des projets SonarQube**, mais n’était pas adaptée à un déploiement en production en condition de multi-utilisateurs.

Après plusieurs réécritures, le projet a été migré vers **PHP / Symfony**, permettant une architecture solide, une base de données centralisée et des traitements automatisés.

## 🚀 État actuel

> [!NOTE] Information sur le projet (relevé du 28/12/2026)
>

| Langage   | Fichiers  | Code   | Commentaires | Vides | Total |
| --------- | --------: | -----: | -----------: | ----: | ----: |
|  PHP      |  353      | 61996  | 27130        | 10972 | 100098 |
|  HTML    |  166      | 30174  | 1179         | 2183  | 33536 |
|  JS      |  96       | 11631  | 4858         | 1878  | 18367 |
|  CSS     |  41       | 6933   | 1482         | 1448  | 9863 |
|  SQL     |  90       | 3514   | 1907         | 820   | 6241 |
|  MIGRATION |  29     | 1635   | 479          | 308   | 2422 |

### 📊 Qualité du code (relevé du 28/12/2026)

| Indicateur | Valeur |
| --- | --- |
| Tests unitaires (`tests/Unit`) | **4 395** tests / 11 337 assertions |
| Tests d'intégration (`tests/Integration`) | **864** tests / 2 425 assertions |
| **Total** | **5 529** tests / **13 758** assertions |
| Tests End-to-End (`tests/e2e`) | **23** suites Playwright |
| Couverture — lignes | **82,83 %** |
| Analyse statique | **PHPStan niveau 7** (0 erreur sur tout le périmètre configuré) |

> [!TIP]
> Le détail des suites, la procédure de relevé et la stratégie d'analyse statique sont décrits dans
> [Tests unitaires et d'intégration](mkDocs/docs/ma-moulinette/developpement/test-unitaire.md).

Aujourd’hui, **Ma-Moulinette** est une application stable et évolutive, utilisée dans différents contextes (formation, évaluation continue, démonstration).

La **version 2.14.0** ajoute la **double authentification (MFA/TOTP)**, optionnelle et activable en self-service (QR code, révocation toujours par code — jamais par le seul mot de passe —, ré-enrôlement obligatoire après une révocation par un gestionnaire) ; sur la page exécutive Dependency-Check et dans son rapport PDF, le nombre de dépendances ajoutées par l'équipe de développement par rapport au socle d'entreprise, avec le détail des dépendances vulnérables ajoutées ; et une nouvelle page `/admin/codes-applicatifs` qui remplace le dépôt manuel du fichier JSON de tags métier utilisé par `app:sonar:update-tags` par un formulaire d'édition en base, régénérant ce fichier automatiquement et se synchronisant avec SonarQube au rafraîchissement tant qu'un projet n'a pas été repris en main depuis la page — voir [CHANGELOG.md](CHANGELOG.md). La **version 2.13.1** corrige 6 pages où un attribut `onclick`/`onchange`/`onsubmit` inline restait bloqué silencieusement par le CSP (`script-src` sans `unsafe-inline`) : filtres Dependency-Check/Semgrep sans effet, confirmation de suppression Actuator jamais déclenchée — remplacés par des gestionnaires jQuery `.on(...)`. La **version 2.13.0** ajoute le module **Semgrep** (4ᵉ pipeline de sécurité, import manuel de rapport JSON, historique, dashboard et rapport PDF) et une nouvelle page **Sécurité** regroupant Dependency-Check/npm audit/Semgrep, en plus de correctifs sur `/statistiques/projet` (colonnes Dependency-Check) et sur Dependency-Check Mutualisables (filtre par socle) — voir [CHANGELOG.md](CHANGELOG.md).

### ✅ Fonctionnalités disponibles

- [x] Base de données **PostgreSQL** centralisée ;
- [x] Gestion des **utilisateurs** et **groupes utilisateurs/fonctionnels**  et **préférences individuelles** ;
- [x] Support LDAP pour l’authentification et la gestion des utilisateurs ;
- [x] Mise en place d'un mécanisme MFA à la main de l'utilisateur ;
- [x] Refonte de la gestion des ROLES et des permissions ;
- [x] Support de la **collecte Actuator** pour les projets Java ;
- [x] Support de la **collecte SonarQube 10.x** ;
- [x] Gestion des **portefeuilles de projets** sonarQube ;
- [x] **Collecte asynchrone** des indicateurs manuellement ou via un batch PHP ;
- [x] **Historisation** des résultats et métriques en base ;
- [x] Intégration des **indicateurs SonarQube 10.x** ;
- [x] Ingestion des rapports Owasp Dependency-Check ;
- [x] Ingestion des rapports Zap Scan (mode Gore) ;
- [X] Ingestion manuel des rapports semgrep ;
- [x] Ingestion des rapports `npm audit` ;
- [x] Ajout de la page projet, dashboard e* et **sécurisation** de l’application ;
- [x] Tableaux de bord et **visualisation** des indicateurs, avec **filtrage** et **tri** pour les mesures Legacy et SonarQube 10.x ;
- [x] Tableaux de bord pour les indicateurs OWASP Dependency-Check ;
- [x] Tableaux de bord pour les indicateurs ZAP Scan ;
- [x] Tableaux de bord pour les indicateurs NPM audit, dont une vue cross-projets par paquet (pas de vue exécutive façon Dependency-Check : pas de socle de versions npm comparable) ;
- [x] Tableaux de bord pour les indicateurs semgrep ;
- [x] Publication de rapports d’analyse au format PDF pour les projets suivis, les portefeuilles et les groupes fonctionnels, les rapports incluent les indicateurs SonarQube et OWASP Dependency-Check, ZAP Scan et NPM ;
- [x] Amélioration des logs (traces plus détaillé, gestion des erreurs, etc.) et consultation des logs via l’interface web ;
- [x] Nouveau système de **documentation** avec **MkDocs**.
- [x] Ajout des tests unitaires et des tests d’intégration pour les composants critiques de l’application (5 045 tests, 13 150 assertions — voir le tableau « Qualité du code » ci-dessus) ;
- [x] Mise sous contrôle de l’**analyse statique** avec PHPStan (niveau 7, 0 erreur sur tout le périmètre).
- [x] Ajout des tests End-to-End avec Playwright (22 suites, cf. tableau « Qualité du code » ci-dessus) ;
- [x] Ajout de la collecte des indicateurs SonarQube 2026.14 (LTA) et des versions ultérieures ;
- [x]  Ajout du mode démo pour les utilisateurs non authentifiés (cf. [CHANGELOG.md](CHANGELOG.md)) ;
- [x] Page de supervision des traitements planifiés (cron) : dernière exécution réelle, pastille vert/gris, switch actif/inactif par commande ;
- [x] Page de gestion du code Application ;

### 🧱 Fonctionnalités en cours de finalisation

Liste des évolutions restantes :

- [ ] Finalisation de la récupération "j'ai oublié mon mot de passe" ;
- [ ] Migration des Security Hotspots SonarQube (`/api/hotspots/*`), dépréciés depuis la version SonarQube 2026.4, vers `issues/search` ;
- [ ] Ajout du de l'authentification MFA ;

## 🔐 Compte administrateur

- [x] Son identifiant de connexion est <admin@ma-moulinette.fr>.
- [x] Son mot de passe est : `eYK8k4[T;99N!em^`

> [!WARNING]
> ☠️ **Important**, le mot de passe du compte `admin` étant rendu public, il est **obligatoire de le changer** lors du déploiement de l'application.

## Iconographie Ma-Moulinette

> Informations

- ✅ success
- 📌 primary/notice
- 📄 notice
- 🚫 Interdit
- ☠️ C'est pas bien

> Loggers

- ℹ️ info
- ❌ error
- ⚠️ warning
- 🔴 critical
- 🛠️ debug

-**-- FIN --**-
