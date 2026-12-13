# 🔒 Page Sécurité

Page d'accès transverse (`/securite`) vers les 3 modules de sécurité qui ne dépendent pas d'un projet sélectionné en particulier : Dependency-Check (card **Java Check**), npm audit (card **NPM Check**) et Semgrep. Visible depuis le pied de page de [l'Accueil](accueil.md), uniquement si l'utilisateur a le  `ROLE_SECURITY`.

!!! note "✅ Séparé de la page Projet"
    Avant cette page, ces 3 modules vivaient en boutons sur la page [Projet](projet.md), mélangés avec OWASP — le seul des 4 réellement lié au `maven_key` sélectionné (un bouton désactivé tant qu'aucun projet n'est choisi, qui ouvre `/owasp` avec un jeton offusqué porteur de ce projet). Les 3 autres étaient déjà de simples liens
    statiques vers des pages « centrale » indépendantes du projet courant — cette page corrige l'incohérence en les regroupant là où ils ont réellement leur place, en dehors du contexte « un projet à la fois ».

!!! note "ℹ️ Et ZAP ?"
    ZAP (DAST) n'est volontairement pas sur cette page : comme OWASP, il a besoin d'un `maven_key` pour afficher quoi que ce soit, ce n'est pas un module « indépendant du projet courant ». Il reste accessible par un lien sur la page [OWASP](owasp.md), qui repasse le token déjà décodé — voir [OWASP › ZAP (DAST)](owasp.md#8️⃣--zap-dast).

## 🗺️ Cartographie

<!-- markdownlint-disable MD046 -->
```mermaid
flowchart TD
    Home[🏠 Accueil] -.->|"bouton Sécurité<br/>ROLE_SECURITY"| Secu[🔒 Sécurité]
    Secu -->|"card Java Check"| DC[🛡️ Dependency-Check]
    Secu -->|"card NPM Check"| Npm[📦 npm audit]
    Secu -->|"card Semgrep"| Sg[🧹 Semgrep]
```
<!-- markdownlint-enable MD046 -->

## 🧭 Chemin de fer de la page

<!-- markdownlint-disable MD046 -->
```text
Page Sécurité (/securite)
│
├── 🧵 Fil d'Ariane : Accueil › Sécurité
├── 🔔 Zone de messages (flash serveur uniquement)
├── 👻 Titre : 🔒 Sécurité
│
└── 🃏 3 cards (icône + titre + description courte)
         ├── ☕ Java Check      → /dependency-check
         ├── 📦 NPM Check       → /npm-audit
         └── 🧹 Semgrep         → /semgrep
```
<!-- markdownlint-enable MD046 -->

Page 100% statique, aucune donnée métier — même pattern de card que la page [Statistiques](statistiques.md) (`.stats-card`).

## Voir aussi

- [OWASP](owasp.md) — reste sur la page Projet, seul module de sécurité réellement lié à un projet sélectionné.
- [Dependency-Check](../dependency-check/pages.md), [npm audit](npm-audit.md), [Semgrep](semgrep.md) — les 3 modules
  accessibles depuis cette page.
