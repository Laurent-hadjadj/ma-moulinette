/*
####################################################
##                                                ##
##           Create COMMENTS                      ##
##           V3.11.0 - 22/12/2026                 ##
##                                                ##
####################################################*/

--- 2025-11-30 : Migration postGreSql 18
--- 2026-02-05 : Ajout du commentaire pour visitor_id de la table user_agent_event.
--- 2026-02-05 : Ajout de l'index pour visitor_id et user_id de la table user_agent_analysis
--- 2026-03-08 : Ajout de la colonne last_activity_at à la table utilisateur
--- 2026-03-29 : Ajout des attributs SonarQube 10 et 2024, alignement des noms sur la version CORE (8 & 9).
--- 2026-03-29 : Ajout de coverage_rating et duplicated_lines_rating.
--- 2026-04-07 : Ajout des commentaires sur les tables groupe_utilisateur, groupe_fonctionnel et utilisateur
--- 2026-04-07 : Ajout des commentaires sur les colonnes de la table portefeuille
--- 2026-04-26 : Correction des commentaires date et type de la table information_projet en date_analyse et type_analyse
--- 2026-04-26 : Ajout des commentaires sur les colonnes de la table user_role_log
--- 2026-05-03 : Correction du titre d'en-tête (était "Create TABLES").
--- 2026-05-05 : Suppression des index pour user_analysis et user_agent
--- 2026-05-08 : Ajout des commentaires (partielles) pour les tables dc_cve, dc_dependency, dc_finding, dc_processing_queue, dc_scan
--- 2026-05-14 : Ajout des commentaires pour logger_breakdown de la table historique et les attributs de la table logger_detail.
--- 2026-05-17 : Ajout des commentaires pour la table clean_code et les 15 colonnes SonarQube 10+ de la table historique.
--- 2026-06-09 : Ajout des commentaires pour user_agent_event et user_agent_analysis (intégration schéma ma_moulinette).
--- 2026-06-28 : Ajout des commentaires manquant sur les tables
--- 2026-07-23 : Renommage actuator_info_value en actuator_info_cle
--- 2026-09-28 : Ajout des commentaires pour les mesures RCI sur la table Historique. Ajout des commentaires pour la table RCI.
--- 2026-10-06 : ajout commentaires pour les attributs scope_main, scope_test, bug_scope_main, bug_scope_test, vulnerability_scope_main, vulnerability_scope_test, code_smell_scope_main, code_smell_scope_test
--- 2026-10-08 : Ajout du commentaire pour la colone sonarqube_server_version pour tracer la version du serveur SonarQube ayant produit cette ligne.
-- 2026-10-08 : Ajout des commentaires pour les attributs de la table eco_conception.
--- 2026-10-11 : Ajout de maintainability_issue_severity, reliability_issue_severity, security_issue_severity (métriques optionnelles, pas encore LTS).
--- 2026-10-13 : Ajout des commentaires pour les tables zap_rule, zap_processing_queue, zap_scan et owasp_dast.
--- 2026-10-26 : Ajout des commentaires pour les attributs de la table accessibility.
--- 2026-10-27 : Remplacement des commentaires des 60 colonnes a1..a10/aN_blocker..minor + source de la table owasp par categories/module_frontend/backend/autre.
--- 2026-11-24 : Ajout de la table cron_supervision.
--- 2026-12-13 : Ajout des commentaires pour la table semgrep_rule, semgrep_scan, semgrep_finding.
--- 2026-12-20 : Ajout des commentaires pour la table code_application.
--- 2026-12-22 : Ajout des colonnes totp_secret, totp_enabled.

-- ⚠️ Le script doit être lancé avec l'utilisateur propriétaire du schema
\c ma_moulinette postgres;

-- ============================================
-- SCHEMA ma_moulinette
-- ============================================
COMMENT ON SCHEMA ma_moulinette IS 'Schéma de la base de données ma_oulinette';

-- ============================================
-- TABLE activity
-- ============================================

COMMENT ON TABLE ma_moulinette.activity IS 'Journal d''activité d''imports SonarQube, ';
COMMENT ON COLUMN ma_moulinette.activity.id IS 'Identifiant unique de la table activité';
COMMENT ON COLUMN ma_moulinette.activity.maven_key IS 'Clé Maven du projet';
COMMENT ON COLUMN ma_moulinette.activity.project_name IS 'Nom du projet associé à la clé maven';
COMMENT ON COLUMN ma_moulinette.activity.analyse_id IS 'Identifiant de l’analyse du projet';
COMMENT ON COLUMN ma_moulinette.activity.status IS 'Statut du traitement d’import';
COMMENT ON COLUMN ma_moulinette.activity.submitter_login IS 'Utilisateur soumettant l’import';
COMMENT ON COLUMN ma_moulinette.activity.submitted_at IS 'Date et heure de la soumission du traitement d’import des données';
COMMENT ON COLUMN ma_moulinette.activity.started_at IS 'Date et heure du debut du traitement d’import des données';
COMMENT ON COLUMN ma_moulinette.activity.executed_at IS 'Date et heure de fin du traitement d’import des données';
COMMENT ON COLUMN ma_moulinette.activity.execution_time IS 'Temps d’execution du traitement d’import des données';

-- ============================================
-- TABLE activity_historique
-- ============================================

COMMENT ON TABLE ma_moulinette.activity IS 'Journal agrégé de l''activité d''imports SonarQube.';
COMMENT ON COLUMN ma_moulinette.activity_historique.id IS 'Identifiant unique de la table.';
COMMENT ON COLUMN ma_moulinette.activity_historique.year IS 'Année.';
COMMENT ON COLUMN ma_moulinette.activity_historique.day IS 'Nombre jour d’activité.';
COMMENT ON COLUMN ma_moulinette.activity_historique.analyse IS 'Nombre d’analyse.';
COMMENT ON COLUMN ma_moulinette.activity_historique.analyse_average IS 'Moyenne des analyses.';
COMMENT ON COLUMN ma_moulinette.activity_historique.success IS 'Nombre d’analyse réussi.';
COMMENT ON COLUMN ma_moulinette.activity_historique.failed IS 'Nombre d’analyse en échec.';
COMMENT ON COLUMN ma_moulinette.activity_historique.success_rate IS 'Taux de réussite.';
COMMENT ON COLUMN ma_moulinette.activity_historique.max_time IS 'Temps maximum d’une analyse en seconde.';
COMMENT ON COLUMN ma_moulinette.activity_historique.date_enregistrement IS 'Date de l’enregistrement';

-- ============================================
-- TABLE activity_batch_report
-- ============================================

COMMENT ON TABLE ma_moulinette.activity_batch_report IS 'Table des traitements d''ingestion des tâches SonarQube.';
COMMENT ON COLUMN ma_moulinette.activity_batch_report.id IS 'Identifiant unique de la table.';
COMMENT ON COLUMN ma_moulinette.activity_batch_report.date_start IS 'Date de début de l’intervalle pour l’extraction des tâches.';
COMMENT ON COLUMN ma_moulinette.activity_batch_report.date_end IS 'Date de fin de l’intervalle pour l’extraction des tâches.';
COMMENT ON COLUMN ma_moulinette.activity_batch_report.task_count IS 'Nombre total de tâches récupérées dans le lot.';
COMMENT ON COLUMN ma_moulinette.activity_batch_report.task_done IS 'Nombre de tâches traitées dans le lot.';
COMMENT ON COLUMN ma_moulinette.activity_batch_report.page IS 'Numéro de la page traitée (utilisé pour la pagination).';
COMMENT ON COLUMN ma_moulinette.activity_batch_report.last_error IS 'Liste des erreurs rencontrées durant le traitement des tâches.';
COMMENT ON COLUMN ma_moulinette.activity_batch_report.date_enregistrement IS 'Date et heure de l’enregistrement du rapport dans la base de données.';

-- ============================================
-- TABLE actuator
-- ============================================

COMMENT ON TABLE ma_moulinette.actuator IS 'Table de configuration des points d''accès actuator';
COMMENT ON COLUMN ma_moulinette.actuator.id IS 'Identifiant unique de la table';
COMMENT ON COLUMN ma_moulinette.actuator.maven_key IS 'Clé Maven du projet';
COMMENT ON COLUMN ma_moulinette.actuator.nom_application IS 'Nom de l’application.';
COMMENT ON COLUMN ma_moulinette.actuator.url IS 'URL de base du serveur.';
COMMENT ON COLUMN ma_moulinette.actuator.actuator_user IS 'Nom de l’utilisateur Actuator';
COMMENT ON COLUMN ma_moulinette.actuator.actuator_password IS 'Mot de passe de l’utilisateur Actuator';
COMMENT ON COLUMN ma_moulinette.actuator.personne IS 'Prénom et nom de l’utilisateur';
COMMENT ON COLUMN ma_moulinette.actuator.date_modification IS 'Date de la dernière modification.';
COMMENT ON COLUMN ma_moulinette.actuator.date_enregistrement IS 'Date d’enregistrement.';

-- ============================================
-- TABLE actuator_info
-- ============================================

COMMENT ON TABLE ma_moulinette.actuator_info IS 'Table des clé Actuator à parser.';
COMMENT ON COLUMN ma_moulinette.actuator_info.id IS 'Identifiant unique de la table';
COMMENT ON COLUMN ma_moulinette.actuator_info.actuator_info_description IS 'Description courte.';
COMMENT ON COLUMN ma_moulinette.actuator_info.actuator_info_cle IS 'Nœud JSON à extraire de la réponse actuator/info (ex. app.version).';

-- ============================================
-- TABLE anomalie
-- ============================================

COMMENT ON TABLE ma_moulinette.anomalie IS 'Table de collecte des anomalies';
COMMENT ON COLUMN ma_moulinette.anomalie.id IS 'Identifiant unique de l’anomalie';
COMMENT ON COLUMN ma_moulinette.anomalie.maven_key IS 'Clé Maven du projet';
COMMENT ON COLUMN ma_moulinette.anomalie.project_name IS 'Nom du projet';
COMMENT ON COLUMN ma_moulinette.anomalie.anomalie_total IS 'Nombre total d’anomalies';
COMMENT ON COLUMN ma_moulinette.anomalie.dette_minute IS 'Minutes totales de la dette technique';
COMMENT ON COLUMN ma_moulinette.anomalie.dette_reliability_minute IS 'Minutes de la dette de fiabilité';
COMMENT ON COLUMN ma_moulinette.anomalie.dette_vulnerability_minute IS 'Minutes de la dette de vulnérabilité';
COMMENT ON COLUMN ma_moulinette.anomalie.dette_code_smell_minute IS 'Minutes de la dette de odeurs de code';
COMMENT ON COLUMN ma_moulinette.anomalie.dette_reliability IS 'Dette de fiabilité';
COMMENT ON COLUMN ma_moulinette.anomalie.dette_vulnerability IS 'Dette de vulnérabilité';
COMMENT ON COLUMN ma_moulinette.anomalie.dette IS 'Dette générale';
COMMENT ON COLUMN ma_moulinette.anomalie.dette_code_smell IS 'Dette des mauvaises pratiques';
COMMENT ON COLUMN ma_moulinette.anomalie.frontend IS 'Problèmes liés au frontend';
COMMENT ON COLUMN ma_moulinette.anomalie.backend IS 'Problèmes liés au backend';
COMMENT ON COLUMN ma_moulinette.anomalie.autre IS 'Autres problèmes';
COMMENT ON COLUMN ma_moulinette.anomalie.inconnu IS 'Problèmes inconnus';
COMMENT ON COLUMN ma_moulinette.anomalie.blocker IS 'Problèmes bloquants';
COMMENT ON COLUMN ma_moulinette.anomalie.critical IS 'Problèmes critiques';
COMMENT ON COLUMN ma_moulinette.anomalie.major IS 'Problèmes majeurs';
COMMENT ON COLUMN ma_moulinette.anomalie.info IS 'Informations sur les problèmes mineurs';
COMMENT ON COLUMN ma_moulinette.anomalie.minor IS 'Problèmes mineurs';
COMMENT ON COLUMN ma_moulinette.anomalie.bug IS 'Nombre total de bugs';
COMMENT ON COLUMN ma_moulinette.anomalie.vulnerability IS 'Nombre total de vulnérabilités';
COMMENT ON COLUMN ma_moulinette.anomalie.code_smell IS 'Nombre total de mauvaises pratiques';
COMMENT ON COLUMN ma_moulinette.anomalie.scope_main IS 'Nombre total de problèmes sur le code source (scope MAIN)';
COMMENT ON COLUMN ma_moulinette.anomalie.scope_test IS 'Nombre total de problèmes sur le code de test (scope TEST)';
COMMENT ON COLUMN ma_moulinette.anomalie.bug_scope_main IS 'Nombre de bugs sur le code source (scope MAIN)';
COMMENT ON COLUMN ma_moulinette.anomalie.bug_scope_test IS 'Nombre de bugs sur le code de test (scope TEST)';
COMMENT ON COLUMN ma_moulinette.anomalie.vulnerability_scope_main IS 'Nombre de vulnérabilités sur le code source (scope MAIN)';
COMMENT ON COLUMN ma_moulinette.anomalie.vulnerability_scope_test IS 'Nombre de vulnérabilités sur le code de test (scope TEST)';
COMMENT ON COLUMN ma_moulinette.anomalie.code_smell_scope_main IS 'Nombre de mauvaises pratiques sur le code source (scope MAIN)';
COMMENT ON COLUMN ma_moulinette.anomalie.code_smell_scope_test IS 'Nombre de mauvaises pratiques sur le code de test (scope TEST)';
COMMENT ON COLUMN ma_moulinette.anomalie.mode_collecte IS 'Mode de collecte : collecte, traitement manuel ou traitement automatique';
COMMENT ON COLUMN ma_moulinette.anomalie.utilisateur_collecte IS 'Compte de l’utilisateur qui a réalisé la collecte';
COMMENT ON COLUMN ma_moulinette.anomalie.date_enregistrement IS 'Date d’enregistrement de l’anomalie';

-- ============================================
-- TABLE anomalie_details
-- ============================================

COMMENT ON TABLE ma_moulinette.anomalie_details IS 'Table de collecte du détails de chaque anomalie identifiée.';
COMMENT ON COLUMN ma_moulinette.anomalie_details.id IS 'Identifiant unique pour les détails de l’anomalie';
COMMENT ON COLUMN ma_moulinette.anomalie_details.maven_key IS 'Clé Maven du projet';
COMMENT ON COLUMN ma_moulinette.anomalie_details.name IS 'Nom de l’anomalie';
COMMENT ON COLUMN ma_moulinette.anomalie_details.bug_blocker IS 'Nombre de bugs bloquants';
COMMENT ON COLUMN ma_moulinette.anomalie_details.bug_critical IS 'Nombre de bugs critiques';
COMMENT ON COLUMN ma_moulinette.anomalie_details.bug_info IS 'Nombre de bugs d’information';
COMMENT ON COLUMN ma_moulinette.anomalie_details.bug_major IS 'Nombre de bugs majeurs';
COMMENT ON COLUMN ma_moulinette.anomalie_details.bug_minor IS 'Nombre de bugs mineurs';
COMMENT ON COLUMN ma_moulinette.anomalie_details.vulnerability_blocker IS 'Nombre de vulnérabilités bloquantes';
COMMENT ON COLUMN ma_moulinette.anomalie_details.vulnerability_critical IS 'Nombre de vulnérabilités critiques';
COMMENT ON COLUMN ma_moulinette.anomalie_details.vulnerability_info IS 'Nombre de vulnérabilités d’information';
COMMENT ON COLUMN ma_moulinette.anomalie_details.vulnerability_major IS 'Nombre de vulnérabilités majeures';
COMMENT ON COLUMN ma_moulinette.anomalie_details.vulnerability_minor IS 'Nombre de vulnérabilités mineures';
COMMENT ON COLUMN ma_moulinette.anomalie_details.code_smell_blocker IS 'Nombre de mauvaises pratiques bloquantes';
COMMENT ON COLUMN ma_moulinette.anomalie_details.code_smell_critical IS 'Nombre de mauvaises pratiques critiques';
COMMENT ON COLUMN ma_moulinette.anomalie_details.code_smell_info IS 'Nombre de mauvaises pratiques d’information';
COMMENT ON COLUMN ma_moulinette.anomalie_details.code_smell_major IS 'Nombre de mauvaises pratiques majeures';
COMMENT ON COLUMN ma_moulinette.anomalie_details.code_smell_minor IS 'Nombre de mauvaises pratiques mineures';
COMMENT ON COLUMN ma_moulinette.anomalie_details.mode_collecte IS 'Mode de collecte : collecte, traitement manuel ou traitement automatique';
COMMENT ON COLUMN ma_moulinette.anomalie_details.utilisateur_collecte IS 'Compte de l’utilisateur qui a réalisé la collecte';
COMMENT ON COLUMN ma_moulinette.anomalie_details.date_enregistrement IS 'Date d’enregistrement des détails de l’anomalie';

-- ============================================
-- TABLE batch
-- ============================================

COMMENT ON TABLE ma_moulinette.batch IS 'Journal des traitements';
COMMENT ON COLUMN ma_moulinette.batch.id IS 'Identifiant unique du traitement';
COMMENT ON COLUMN ma_moulinette.batch.activated IS 'Statut d’activité du traitement';
COMMENT ON COLUMN ma_moulinette.batch.automatique IS 'Mode manuel ou automatique';
COMMENT ON COLUMN ma_moulinette.batch.titre IS 'Titre du batch, unique';
COMMENT ON COLUMN ma_moulinette.batch.description IS 'Description du traitement';
COMMENT ON COLUMN ma_moulinette.batch.responsable IS 'Identifiant de l’utilisateur responsable';
COMMENT ON COLUMN ma_moulinette.batch.responsable_short IS 'Identifiant court de l’utilisateur responsable du traitement';
COMMENT ON COLUMN ma_moulinette.batch.portefeuille IS 'Portefeuille de projet, unique';
COMMENT ON COLUMN ma_moulinette.batch.nombre_projet IS 'Nombre de projets dans le traitement';
COMMENT ON COLUMN ma_moulinette.batch.execution IS 'État d’exécution du traitement';
COMMENT ON COLUMN ma_moulinette.batch.traitement_id IS 'Identifiant unique du traitement';
COMMENT ON COLUMN ma_moulinette.batch.date_modification IS 'Date de la dernière modification du traitement';
COMMENT ON COLUMN ma_moulinette.batch.date_enregistrement IS 'Date d’enregistrement du traitement';

-- ============================================
-- TABLE batch_traitement
-- ============================================

COMMENT ON TABLE ma_moulinette.batch_traitement IS 'table de Résultats des traitements';
COMMENT ON COLUMN ma_moulinette.batch_traitement.id IS 'Identifiant unique du traitement';
COMMENT ON COLUMN ma_moulinette.batch_traitement.mode_collecte IS 'Mode de collecte du traitement';
COMMENT ON COLUMN ma_moulinette.batch_traitement.activated IS 'Indique si le traitement est activé ou non';
COMMENT ON COLUMN ma_moulinette.batch_traitement.success IS 'Indique si le traitement a réussi ou échoué';
COMMENT ON COLUMN ma_moulinette.batch_traitement.pending IS 'Indique si le traitement est en attente de traitement.';
COMMENT ON COLUMN ma_moulinette.batch_traitement.in_progress IS 'Indique si le traitement est en cours.';
COMMENT ON COLUMN ma_moulinette.batch_traitement.titre IS 'Titre du traitement';
COMMENT ON COLUMN ma_moulinette.batch_traitement.portefeuille IS 'Nom du portefeuille de projets associé';
COMMENT ON COLUMN ma_moulinette.batch_traitement.nombre_projet IS 'Nombre de projets traités';
COMMENT ON COLUMN ma_moulinette.batch_traitement.responsable IS 'Responsable du traitement';
COMMENT ON COLUMN ma_moulinette.batch_traitement.responsable_short IS 'Identifiant court de l’utilisateur responsable du traitement';
COMMENT ON COLUMN ma_moulinette.batch_traitement.debut_traitement IS 'Date et heure de début du traitement';
COMMENT ON COLUMN ma_moulinette.batch_traitement.fin_traitement IS 'Date et heure de fin du traitement';
COMMENT ON COLUMN ma_moulinette.batch_traitement.traitement_id IS 'Identifiant unique du traitement';
COMMENT ON COLUMN ma_moulinette.batch_traitement.date_enregistrement IS 'Date d’enregistrement du traitement dans le système';

-- ============================================
-- TABLE batch_execution
-- ============================================

COMMENT ON TABLE ma_moulinette.batch_execution IS 'Journal d''exécutions de traitement.';
COMMENT ON COLUMN ma_moulinette.batch_execution.id IS 'Identifiant unique de la table batch_execution.';
COMMENT ON COLUMN ma_moulinette.batch_execution.nom_traitement IS 'Nom du batch exécuté.';
COMMENT ON COLUMN ma_moulinette.batch_execution.execution_id IS 'Référence unique du journal.';
COMMENT ON COLUMN ma_moulinette.batch_execution.traitement_id IS 'Référence unique du traitement.';
COMMENT ON COLUMN ma_moulinette.batch_execution.mode_collecte IS 'Mode de collecte : COLLECTE | TRAITEMENT MANUEL | TRAITEMENT AUTOMATIQUE.';
COMMENT ON COLUMN ma_moulinette.batch_execution.utilisateur_collecte IS 'Compte de l’utilisateur qui a réalisé la collecte.';
COMMENT ON COLUMN ma_moulinette.batch_execution.date_enregistrement IS 'Date d’enregistrement du journal de l’exécution du batch.';

-- ============================================
-- TABLE batch_execution_journal
-- ============================================

COMMENT ON TABLE ma_moulinette.batch_execution_journal IS 'Journal détaillé des collectes/exécutions associées à un batch.';
COMMENT ON COLUMN ma_moulinette.batch_execution_journal.nom_projet IS 'Nom du projet traité';
COMMENT ON COLUMN ma_moulinette.batch_execution_journal.portefeuille IS 'Nom du portefeuille de projets associé';
COMMENT ON COLUMN ma_moulinette.batch_execution_journal.id IS 'Identifiant unique de la table batch_execution_journal';
COMMENT ON COLUMN ma_moulinette.batch_execution_journal.code IS 'Code de statut du traitement (200 = OK, 500 = Erreur, etc.)';
COMMENT ON COLUMN ma_moulinette.batch_execution_journal.compte_rendu IS 'Compte rendu HTML compresssé du traitement.';
COMMENT ON COLUMN ma_moulinette.batch_execution_journal.date_execution IS 'Date d’exécution de la collecte.';
COMMENT ON COLUMN ma_moulinette.batch_execution_journal.job_id IS 'Clé étrangère vers batch_execution.id';

-- ============================================
-- TABLE batch_profiling
-- ============================================

COMMENT ON TABLE ma_moulinette.batch_profiling IS 'Table des statistiques de performances pour les traitements manuels ou automatiques.';
COMMENT ON COLUMN ma_moulinette.batch_profiling.id IS 'Clé primaire auto-incrémentée.';
COMMENT ON COLUMN ma_moulinette.batch_profiling.portefeuille IS 'Nom du portefeuille traité (ex: LOT-3, JAVA, etc.).';
COMMENT ON COLUMN ma_moulinette.batch_profiling.execution_reference IS 'Référence ULID ou UUID du traitement principal (BatchExecution.executionId).';
COMMENT ON COLUMN ma_moulinette.batch_profiling.nb_projets IS 'Nombre de projets analysés durant l’exécution.';
COMMENT ON COLUMN ma_moulinette.batch_profiling.temps_total IS 'Temps total d’exécution du batch en secondes (float).';
COMMENT ON COLUMN ma_moulinette.batch_profiling.temps_moyen IS 'Temps moyen par projet en secondes.';
COMMENT ON COLUMN ma_moulinette.batch_profiling.memoire_peak IS 'Mémoire maximale utilisée durant le traitement (en Mo).';
COMMENT ON COLUMN ma_moulinette.batch_profiling.memoire_moyenne IS 'Mémoire moyenne utilisée par projet (en Mo).';
COMMENT ON COLUMN ma_moulinette.batch_profiling.utilisateur IS 'Utilisateur ayant déclenché le traitement.';
COMMENT ON COLUMN ma_moulinette.batch_profiling.date_execution IS 'Horodatage de fin d’exécution du traitement';

-- ============================================
-- TABLE clean_code  — MODIF 2026-05-17
-- ============================================

COMMENT ON TABLE ma_moulinette.clean_code IS 'Indicateurs SonarQube 10+ par projet : clean code taxonomy, impact qualités/sévérités, conformité OWASP/SANS/CWE. Un enregistrement par projet (dernière collecte).';
COMMENT ON COLUMN ma_moulinette.clean_code.id IS 'Identifiant unique auto-incrémenté.';
COMMENT ON COLUMN ma_moulinette.clean_code.maven_key IS '[CORE] Clé unique du projet SonarQube.';
COMMENT ON COLUMN ma_moulinette.clean_code.project_name IS '[CORE] Nom court du projet extrait de la maven_key.';
COMMENT ON COLUMN ma_moulinette.clean_code.issue_total IS '[SQ10+] Nombre total d''issues ouvertes au moment de la collecte.';
COMMENT ON COLUMN ma_moulinette.clean_code.cc_consistent IS '[SQ10+] Issues catégorie CONSISTENT : conventions, formatage, nommage.';
COMMENT ON COLUMN ma_moulinette.clean_code.cc_intentional IS '[SQ10+] Issues catégorie INTENTIONAL : logique claire, code complet et efficace.';
COMMENT ON COLUMN ma_moulinette.clean_code.cc_adaptable IS '[SQ10+] Issues catégorie ADAPTABLE : code modulaire, focalisé, testable.';
COMMENT ON COLUMN ma_moulinette.clean_code.cc_responsible IS '[SQ10+] Issues catégorie RESPONSIBLE : code fiable, légal, éthique — indicateur critique gouvernance.';
COMMENT ON COLUMN ma_moulinette.clean_code.quality_maintainability IS '[SQ10+] Issues impactant la qualité MAINTAINABILITY.';
COMMENT ON COLUMN ma_moulinette.clean_code.quality_reliability IS '[SQ10+] Issues impactant la qualité RELIABILITY (bugs).';
COMMENT ON COLUMN ma_moulinette.clean_code.quality_security IS '[SQ10+] Issues impactant la qualité SECURITY.';
COMMENT ON COLUMN ma_moulinette.clean_code.impact_blocker IS '[SQ10+] Issues de sévérité impact BLOCKER.';
COMMENT ON COLUMN ma_moulinette.clean_code.impact_high IS '[SQ10+] Issues de sévérité impact HIGH.';
COMMENT ON COLUMN ma_moulinette.clean_code.impact_medium IS '[SQ10+] Issues de sévérité impact MEDIUM.';
COMMENT ON COLUMN ma_moulinette.clean_code.impact_low IS '[SQ10+] Issues de sévérité impact LOW.';
COMMENT ON COLUMN ma_moulinette.clean_code.impact_info IS '[SQ10+] Issues de sévérité impact INFO.';
COMMENT ON COLUMN ma_moulinette.clean_code.owasp_top10 IS '[COMPLIANCE] Issues taggées OWASP Top 10 2021 (A1–A10).';
COMMENT ON COLUMN ma_moulinette.clean_code.sans_top25 IS '[COMPLIANCE] Issues taggées SANS/CWE Top 25 (insecure-interaction, risky-resource, porous-defenses).';
COMMENT ON COLUMN ma_moulinette.clean_code.cwe IS '[COMPLIANCE] Total des occurrences CWE (approximation : peut cumuler plusieurs tags par issue).';
COMMENT ON COLUMN ma_moulinette.clean_code.mode_collecte IS '[MA-MOULINETTE] Type de collecte : COLLECTE | TRAITEMENT MANUEL | TRAITEMENT AUTOMATIQUE.';
COMMENT ON COLUMN ma_moulinette.clean_code.utilisateur_collecte IS '[MA-MOULINETTE] Auteur de la collecte.';
COMMENT ON COLUMN ma_moulinette.clean_code.date_enregistrement IS '[MA-MOULINETTE] Date de la collecte.';

-- ============================================
-- TABLE groupe utilisateur
-- ============================================

COMMENT ON TABLE ma_moulinette.groupe_utilisateur IS 'Table des groupes utilisateurs.';
COMMENT ON COLUMN ma_moulinette.groupe_utilisateur.id IS 'Identifiant unique de la table groupe_utilisateur.';
COMMENT ON COLUMN ma_moulinette.groupe_utilisateur.groupe_utilisateur IS 'Groupe des utilisateurs.';
COMMENT ON COLUMN ma_moulinette.groupe_utilisateur.groupe_id IS 'Identifiant du groupe utilisateur.';
COMMENT ON COLUMN ma_moulinette.groupe_utilisateur.date_modification IS 'Date de modification.';
COMMENT ON COLUMN ma_moulinette.groupe_utilisateur.date_enregistrement IS 'Date d’enregistrement';

-- ============================================
-- TABLE groupe fonctionnel
-- ============================================

COMMENT ON TABLE ma_moulinette.groupe_fonctionnel IS 'Table des groupes fonctionnels.';
COMMENT ON COLUMN ma_moulinette.groupe_fonctionnel.id IS 'Identifiant unique de la table groupe_fonctionnel.';
COMMENT ON COLUMN ma_moulinette.groupe_fonctionnel.groupe_fonctionnel IS 'Nom du groupe fonctionnel correspondant à un tag SonarQube.';
COMMENT ON COLUMN ma_moulinette.groupe_fonctionnel.description IS 'Description du groupe fonctionnel.';
COMMENT ON COLUMN ma_moulinette.groupe_fonctionnel.date_modification IS 'Date de modification.';
COMMENT ON COLUMN ma_moulinette.groupe_fonctionnel.date_enregistrement IS 'Date d’enregistrement';

-- ============================================
-- TABLE historique
-- ============================================

COMMENT ON TABLE ma_moulinette.historique IS ' Table de <fées> pour les indicateurs agrégées collectés.';
COMMENT ON COLUMN ma_moulinette.historique.maven_key IS '[CORE] Clé unique du projet, souvent project_key
(fr.monapplication:ma-moulinette).';
COMMENT ON COLUMN ma_moulinette.historique.version IS '[CORE] Version du projet lors de l''analyse. Permet de suivre l''évolution du projet dans le temps.';
COMMENT ON COLUMN ma_moulinette.historique.date_version IS '[CORE] Date de l''analyse du projet';
COMMENT ON COLUMN ma_moulinette.historique.sonarqube_server_version IS '[MA-MOULINETTE] Version du serveur SonarQube ayant produit cette ligne.';
COMMENT ON COLUMN ma_moulinette.historique.project_name IS '[CORE] Nom du projet i.e. extrait de la maven_key.';
COMMENT ON COLUMN ma_moulinette.historique.analyse_key IS '[CORE] Identifiant unique d’une analyse SonarQube. Permet de tracer un scan précis.';
COMMENT ON COLUMN ma_moulinette.historique.version_release IS '[MA-MOULINETTE] Nombre de version de type RELEASE.';
COMMENT ON COLUMN ma_moulinette.historique.version_snapshot IS '[MA-MOULINETTE] Nombre de version de type SNAPSHOT.';
COMMENT ON COLUMN ma_moulinette.historique.version_autre IS '[MA-MOULINETTE] Nombre de version de type RC, ALPHA, BETA,...';
COMMENT ON COLUMN ma_moulinette.historique.repartition_frontend IS '[MA-MOULINETTE] Nombre de signalement FRONTEND.';
COMMENT ON COLUMN ma_moulinette.historique.repartition_backend IS '[MA-MOULINETTE] Nombre de signalement BACKEND.';
COMMENT ON COLUMN ma_moulinette.historique.repartition_autre IS '[MA-MOULINETTE] Nombre de signalement AUTRE (autre modules).';
COMMENT ON COLUMN ma_moulinette.historique.repartition_inconnu IS '[MA-MOULINETTE] Nombre de signalement INCONNU.';
COMMENT ON COLUMN ma_moulinette.historique.java_no_sonar IS '[CORE] Nombre de noSonar pour JAVA (java:S1309).';
COMMENT ON COLUMN ma_moulinette.historique.python_no_sonar IS '[CORE] Nombre de noSonar pour PYTHON (python:S1309).';
COMMENT ON COLUMN ma_moulinette.historique.php_no_sonar IS '[CORE] Nombre de noSonar pour PHP (php:S1309).';
COMMENT ON COLUMN ma_moulinette.historique.suppress_warning IS '[CORE] Nombre de suppressWarning pour JAVA (java:S1309).';
COMMENT ON COLUMN ma_moulinette.historique.no_pmd IS '[CORE] Nombre de noPMD pour JAVA (java:S1310).';
COMMENT ON COLUMN ma_moulinette.historique.check_style IS '[CORE] Nombre de checkstyle:off pour JAVA (java:S1315).';
COMMENT ON COLUMN ma_moulinette.historique.java_todo IS '[CORE] Nombre de todo pour java (java:S1135).';
COMMENT ON COLUMN ma_moulinette.historique.python_todo IS '[CORE] Nombre de todo pour python (python:S1135).';
COMMENT ON COLUMN ma_moulinette.historique.php_todo IS '[CORE] Nombre de todo pour php (php:S1135).';
COMMENT ON COLUMN ma_moulinette.historique.xml_todo IS '[CORE] Nombre de todo pour xml (xml:S1135).';
COMMENT ON COLUMN ma_moulinette.historique.web_todo IS '[CORE] Nombre de todo pour web (web:S1135).';
COMMENT ON COLUMN ma_moulinette.historique.javascript_todo IS '[CORE] Nombre de todo pour javascript (javascript:S1135).';
COMMENT ON COLUMN ma_moulinette.historique.typescript_todo IS '[CORE] Nombre de todo pour typescript (typescript:S1135).';
COMMENT ON COLUMN ma_moulinette.historique.ruby_todo IS '[CORE] Nombre de todo pour ruby (ruby:S1135).';
COMMENT ON COLUMN ma_moulinette.historique.alert_status IS '[CORE] Statut du Quality Gate. Indique si les critères qualité sont respectés. Les valeurs possibles sont : OK, WARN, ERROR, NONE. Permet de suivre l’évolution de la qualité du projet dans le temps.';
COMMENT ON COLUMN ma_moulinette.historique.lines IS '[CORE] Nombre total de lignes du projet, incluant code, commentaires et lignes vides. Cette métrique donne une vision globale de la taille du code source. Elle permet de suivre l’évolution volumétrique du projet dans le temps.';
COMMENT ON COLUMN ma_moulinette.historique.ncloc IS '[CORE] Nombre de lignes de code effectives, excluant commentaires et lignes vides. Elle représente la quantité réelle de logique métier. C’est une métrique clé pour évaluer la taille fonctionnelle du projet et suivre sa croissance ou sa réduction au fil du temps.';
COMMENT ON COLUMN ma_moulinette.historique.ncloc_language_distribution IS '[CORE] Répartition des lignes de code par langage de programmation. Permet d’identifier les technologies dominantes du projet. Utile pour adapter les stratégies de développement et de maintenance en fonction des langages utilisés.';
COMMENT ON COLUMN ma_moulinette.historique.files IS '[CORE] Nombre total de fichiers analysés dans le projet. Reflète la structure et la granularité du code. Peut être utilisé pour évaluer la complexité organisationnelle.';
COMMENT ON COLUMN ma_moulinette.historique.classes IS '[CORE] Nombre de classes définies dans le code. Indique le niveau d’abstraction et de modularité. Une augmentation peut traduire une architecture plus structurée ou plus complexe.';
COMMENT ON COLUMN ma_moulinette.historique.functions IS '[CORE] Nombre de fonctions ou méthodes présentes dans le code. Permet
d’évaluer la granularité des traitements. Une forte densité peut indiquer un bon découpage ou une complexité excessive.';
COMMENT ON COLUMN ma_moulinette.historique.statements IS '[CORE] Nombre total d’instructions exécutables dans le code. Représente la quantité réelle de logique exécutée. Sert notamment au calcul de la couverture de tests.';
COMMENT ON COLUMN ma_moulinette.historique.comment_lines IS '[CORE] Nombre de lignes contenant des commentaires. Les commentaires facilitent la compréhension du code. Un bon équilibre est essentiel pour la maintenabilité.';
COMMENT ON COLUMN ma_moulinette.historique.comment_lines_density IS '[CORE] Pourcentage de commentaires par rapport au code total. Permet d’évaluer la qualité de la documentation interne. Un taux trop bas peut indiquer un manque de clarté, tandis qu’un taux trop élevé peut suggérer un code difficile à comprendre.';
COMMENT ON COLUMN ma_moulinette.historique.comment_lines_rating IS '[MA-MOULINETTE] Note commentaire (A-E). Permet d’évaluer la qualité des commentaires. Une note élevée indique des commentaires pertinents et bien rédigés, tandis qu’une note basse peut signaler des commentaires insuffisants ou de mauvaise qualité.';
COMMENT ON COLUMN ma_moulinette.historique.coverage IS '[CORE] Pourcentage global de couverture du code par les tests. Mesure la part de code exécutée pendant les tests. Un taux élevé améliore la confiance dans la qualité du code.';
COMMENT ON COLUMN ma_moulinette.historique.branch_coverage IS '[CORE] Couverture des conditions logiques du code (if, switch). Vérifie que toutes les branches sont testées. Réduit les risques de comportements inattendus.';
COMMENT ON COLUMN ma_moulinette.historique.line_coverage IS '[CORE] Pourcentage de lignes exécutées par les tests. Donne une vision simple de la couverture. Complémentaire à la couverture des branches.';
COMMENT ON COLUMN ma_moulinette.historique.lines_to_cover IS '[CORE] Nombre de lignes de code devant être couvertes par les tests. Sert de base au calcul de la couverture. Permet d’identifier les zones critiques.';
COMMENT ON COLUMN ma_moulinette.historique.conditions_to_cover IS '[CORE] Nombre total de conditions à tester. Inclut les branches logiques du code. Plus ce nombre est élevé, plus les tests doivent être complets.';
COMMENT ON COLUMN ma_moulinette.historique.uncovered_conditions IS '[CORE] Nombre de conditions non couvertes par les tests. Indique les zones de risque. Doit être réduit pour améliorer la qualité.';
COMMENT ON COLUMN ma_moulinette.historique.tests IS '[CORE] Nombre total de tests unitaires exécutés. Reflète la stratégie de test du projet. Plus il est élevé, meilleure est la couverture potentielle.';
COMMENT ON COLUMN ma_moulinette.historique.test_execution_time IS '[CORE] Durée totale d’exécution des tests unitaires. Permet d’évaluer leur performance. Un temps trop long peut ralentir les cycles de développement.';
COMMENT ON COLUMN ma_moulinette.historique.test_errors IS '[CORE] Nombre d’erreurs techniques lors de l’exécution des tests. Ces erreurs empêchent leur bon déroulement. Elles doivent être corrigées rapidement.';
COMMENT ON COLUMN ma_moulinette.historique.test_failures IS '[CORE] Nombre de tests ayant échoué. Indique des anomalies fonctionnelles ou régressions. Doit être proche de zéro pour garantir la qualité.';
COMMENT ON COLUMN ma_moulinette.historique.skipped_tests IS '[CORE] Nombre de tests ignorés lors de l’exécution. Ces tests ne contribuent pas à la couverture. Un nombre élevé peut masquer des risques.';
COMMENT ON COLUMN ma_moulinette.historique.test_success_density IS '[CORE] Pourcentage de tests réussis. Mesure la stabilité de  la suite de tests. Un taux élevé indique un code fiable.';
COMMENT ON COLUMN ma_moulinette.historique.duplicated_files IS '[CORE] Nombre de fichiers contenant des duplications. Permet d’identifier les zones redondantes. Impacte la maintenabilité.';
COMMENT ON COLUMN ma_moulinette.historique.duplicated_blocks IS '[CORE] Nombre de blocs de code dupliqués. Indique la présence de copier-coller. La duplication augmente la dette technique.';
COMMENT ON COLUMN ma_moulinette.historique.duplicated_lines IS '[CORE] Nombre de lignes dupliquées dans le code. Représente le volume de duplication. Plus il est élevé, plus le risque de maintenance est important.';
COMMENT ON COLUMN ma_moulinette.historique.duplicated_lines_density IS '[CORE] Pourcentage de duplication dans le code. Mesure la proportion de code copié. Une valeur élevée dégrade la qualité globale.';
COMMENT ON COLUMN ma_moulinette.historique.complexity IS '[CORE] Complexité cyclomatique du code. Mesure le nombre de chemins d’exécution. Une valeur élevée rend le code difficile à tester.';
COMMENT ON COLUMN ma_moulinette.historique.complexity_rating IS '[MA-MOULINETTE] Note de complexité cyclomatique du code. Permet d’évaluer la qualité de la structure du code. Une note élevée indique un code plus complexe et potentiellement plus difficile à maintenir.';
COMMENT ON COLUMN ma_moulinette.historique.cognitive_complexity IS '[CORE] Complexité cognitive du code. Évalue la difficulté de compréhension humaine. Une valeur élevée indique un code difficile à lire.';
COMMENT ON COLUMN ma_moulinette.historique.cognitive_complexity_rating IS '[MA-MOULINETTE] Note de complexité cognitive du code. Permet d’évaluer la lisibilité du code. Une note élevée indique un code potentiellement difficile à comprendre et à maintenir. Il est recommandé de viser une note basse pour améliorer la maintenabilité.';
COMMENT ON COLUMN ma_moulinette.historique.complexity_ratio IS '[MA-MOULINETTE] Ratio de complexité cyclomatique exprimé en pourcentage par rapport à une base de référence (par exemple le nombre de lignes de code ou de fonctions). Cette métrique permet d’évaluer le niveau global de complexité logique du projet. Un ratio élevé indique un code comportant de nombreux chemins d’exécution, donc plus difficile à tester, maintenir et sécuriser.';
COMMENT ON COLUMN ma_moulinette.historique.cognitive_complexity_ratio IS '[MA-MOULINETTE] Ratio de complexité cognitive exprimé en pourcentage par rapport à une base de référence (par exemple le nombre de lignes de code ou de fonctions). Cette métrique permet d’évaluer la difficulté globale de compréhension du code à l’échelle du projet. Un ratio élevé indique un code potentiellement difficile à lire, maintenir et faire évoluer.';
COMMENT ON COLUMN ma_moulinette.historique.open_issues IS '[CORE] Nombre d’issues ouvertes. Représente les problèmes en attente de correction. Permet de suivre la dette en cours.';
COMMENT ON COLUMN ma_moulinette.historique.reopened_issues IS '[CORE] Nombre d’issues réouvertes après correction. Indique des corrections insuffisantes. Peut révéler un manque de qualité dans les fix.';
COMMENT ON COLUMN ma_moulinette.historique.confirmed_issues IS '[CORE] Nombre d’issues confirmées comme valides. Exclut les faux positifs. Représente les problèmes réels.';
COMMENT ON COLUMN ma_moulinette.historique.false_positive_issues IS '[CORE] Nombre d’issues faussement positives.';
COMMENT ON COLUMN ma_moulinette.historique.accepted_issues IS '[10] Nombre d’issues acceptées sans correction. Ces problèmes sont connus mais jugés non prioritaires. Ils restent dans le code.';
COMMENT ON COLUMN ma_moulinette.historique.high_impact_accepted_issues IS '[10] Nombre d’issues acceptées avec un impact élevé (blocker ou high). Représente un risque assumé. Doit être surveillé attentivement.';
COMMENT ON COLUMN ma_moulinette.historique.violations IS '[CORE] Nombre total d’issues détectées. Inclut bugs, vulnérabilités et code smells. Donne une vision globale de la qualité.';
COMMENT ON COLUMN ma_moulinette.historique.blocker_violations IS '[CORE] Nombre d’issues de sévérité bloquante détectées dans le code. Ces problèmes représentent des risques critiques pouvant empêcher le bon fonctionnement ou la mise en production. Ils doivent être corrigés en priorité absolue.';
COMMENT ON COLUMN ma_moulinette.historique.critical_violations IS '[CORE] Nombre d’issues de sévérité critique identifiées. Ces anomalies peuvent entraîner des dysfonctionnements importants ou des comportements incorrects. Leur correction est fortement recommandée avant toute mise en production.';
COMMENT ON COLUMN ma_moulinette.historique.major_violations IS '[CORE] Nombre d’issues de sévérité majeure détectées. Elles impactent la qualité du code et sa maintenabilité sans être bloquantes. Leur traitement permet d’améliorer la robustesse globale du projet.';
COMMENT ON COLUMN ma_moulinette.historique.minor_violations IS '[CORE] Nombre d’issues de sévérité mineure présentes dans le code. Ces problèmes ont un impact limité et concernent souvent des améliorations de style ou de bonnes pratiques. Leur correction reste recommandée pour maintenir un code propre.';
COMMENT ON COLUMN ma_moulinette.historique.info_violations IS '[CORE] Nombre d’issues informatives détectées. Elles n’impactent pas directement la qualité ou le fonctionnement du code. Elles servent principalement à signaler des optimisations ou des bonnes pratiques à suivre.';
COMMENT ON COLUMN ma_moulinette.historique.scope_main IS '[MA-MOULINETTE] Nombre total de problèmes sur le code source (scope MAIN). Null si non calculé.';
COMMENT ON COLUMN ma_moulinette.historique.scope_test IS '[MA-MOULINETTE] Nombre total de problèmes sur le code de test (scope TEST). Null si non calculé.';
COMMENT ON COLUMN ma_moulinette.historique.bug_scope_main IS '[MA-MOULINETTE] Nombre de bugs sur le code source (scope MAIN). Null si non calculé.';
COMMENT ON COLUMN ma_moulinette.historique.bug_scope_test IS '[MA-MOULINETTE] Nombre de bugs sur le code de test (scope TEST). Null si non calculé.';
COMMENT ON COLUMN ma_moulinette.historique.vulnerability_scope_main IS '[MA-MOULINETTE] Nombre de vulnérabilités sur le code source (scope MAIN). Null si non calculé.';
COMMENT ON COLUMN ma_moulinette.historique.vulnerability_scope_test IS '[MA-MOULINETTE] Nombre de vulnérabilités sur le code de test (scope TEST). Null si non calculé.';
COMMENT ON COLUMN ma_moulinette.historique.code_smell_scope_main IS '[MA-MOULINETTE] Nombre de mauvaises pratiques sur le code source (scope MAIN). Null si non calculé.';
COMMENT ON COLUMN ma_moulinette.historique.code_smell_scope_test IS '[MA-MOULINETTE] Nombre de mauvaises pratiques sur le code de test (scope TEST). Null si non calculé.';
COMMENT ON COLUMN ma_moulinette.historique.software_quality_blocker_issues IS '[2024] Nombre d’issues de sévérité bloquante selon le modèle de qualité logiciel récent. Ces problèmes représentent des risques critiques pouvant empêcher le fonctionnement correct ou la mise en production. Ils doivent être corrigés immédiatement.';
COMMENT ON COLUMN ma_moulinette.historique.software_quality_high_issues IS '[2024] Nombre d’issues de sévérité élevée détectées dans le code. Elles peuvent avoir un impact important sur la qualité, la fiabilité ou la sécurité. Leur correction est fortement prioritaire.';
COMMENT ON COLUMN ma_moulinette.historique.software_quality_medium_issues IS '[2024] Nombre d’issues de sévérité moyenne identifiées. Ces problèmes ont un impact modéré sur la qualité du code ou sa maintenabilité. Ils doivent être traités pour améliorer progressivement la qualité globale.';
COMMENT ON COLUMN ma_moulinette.historique.software_quality_low_issues IS '[2024] Nombre d’issues de sévérité faible détectées. Elles concernent généralement des optimisations ou des améliorations mineures. Leur correction contribue à maintenir un code propre et cohérent.';
COMMENT ON COLUMN ma_moulinette.historique.software_quality_info_issues IS '[2024] Nombre d’issues informatives dans le modèle de qualité logiciel. Elles n’ont pas d’impact direct sur le fonctionnement ou la qualité. Elles servent principalement à signaler des bonnes pratiques ou des améliorations possibles.';
COMMENT ON COLUMN ma_moulinette.historique.code_smells IS '[CORE] Nombre de mauvaises pratiques détectées. Impacte la maintenabilité sans bloquer l’exécution. Contribue à la dette technique.';
COMMENT ON COLUMN ma_moulinette.historique.code_smell_blocker IS '[CORE] Nombre de mauvaises pratiques bloquants. Ces problèmes représentent des risques critiques pour la maintenabilité du code. Ils doivent être corrigés en priorité pour éviter une dette technique importante.';
COMMENT ON COLUMN ma_moulinette.historique.code_smell_critical IS '[CORE] Nombre de mauvaises pratiques critiques. Ces problèmes ont un impact significatif sur la maintenabilité du code. Leur correction est fortement recommandée pour améliorer la qualité globale du projet.';
COMMENT ON COLUMN ma_moulinette.historique.code_smell_major IS '[CORE] Nombre de mauvaises pratiques majeurs. Ces problèmes affectent la qualité du code et sa maintenabilité. Leur traitement permet d’améliorer la robustesse et la lisibilité du projet.';
COMMENT ON COLUMN ma_moulinette.historique.code_smell_minor IS '[CORE] Nombre de mauvaises pratiques mineurs. Ces problèmes ont un impact limité sur la qualité du code. Leur correction reste recommandée pour maintenir un code propre et cohérent.';
COMMENT ON COLUMN ma_moulinette.historique.code_smell_info IS '[CORE] Nombre de mauvaises pratiques d’information. Ces problèmes n’impactent pas directement la maintenabilité du code. Ils servent principalement à signaler des optimisations ou des bonnes pratiques à suivre.';
COMMENT ON COLUMN ma_moulinette.historique.maintainability_issues IS '[10] Ensemble des issues liées à la maintenabilité du code. Elles regroupent principalement les code smells impactant la lisibilité et l’évolution du projet. Ces problèmes augmentent la dette technique et rendent les modifications futures plus coûteuses.';
COMMENT ON COLUMN ma_moulinette.historique.sqale_index IS '[CORE] Dette technique estimée en minutes. Représente l’effort de correction total. Permet de prioriser les actions.';
COMMENT ON COLUMN ma_moulinette.historique.sqale_debt_ratio IS '[CORE] Ratio de dette technique par rapport au coût de développement. Exprimé en pourcentage. Plus il est faible, meilleure est la qualité.';
COMMENT ON COLUMN ma_moulinette.historique.sqale_rating IS '[CORE] Note du niveau de maintenabilité. Permet d’évaluer la qualité de maintenabilité du code. Une note élevée indique une dette technique faible.';
COMMENT ON COLUMN ma_moulinette.historique.effort_to_reach_maintainability_rating_a IS '[10] Effort estimé nécessaire pour atteindre la note A en maintenabilité. Exprimé généralement en temps (minutes ou jours). Permet d’évaluer le coût d’amélioration du code.';
COMMENT ON COLUMN ma_moulinette.historique.software_quality_maintainability_issues IS '[2024] Nombre d’issues liées à la maintenabilité selon le modèle de qualité logiciel récent. Inclut les problèmes impactant la lisibilité et l’évolution du code. Une valeur élevée indique un besoin de refactoring.';
COMMENT ON COLUMN ma_moulinette.historique.software_quality_maintainability_rating IS '[10] Note de maintenabilité pour la qualité logicielle.';
COMMENT ON COLUMN ma_moulinette.historique.software_quality_maintainability_debt_ratio IS '[10] Ratio de dette technique lié à la maintenabilité, exprimé en pourcentage. Il compare l’effort de correction au coût estimé de développement du code. Plus ce ratio est faible, meilleure est la qualité de maintenabilité.';
COMMENT ON COLUMN ma_moulinette.historique.software_quality_maintainability_remediation_effort IS '[10] Effort total requis pour corriger les problèmes de maintenabilité. Représente la dette technique associée aux code smells. Sert à prioriser les actions de refactoring.';
COMMENT ON COLUMN ma_moulinette.historique.effort_to_reach_software_quality_maintainability_rating_a IS '[2024] Effort estimé pour atteindre la note A en maintenabilité dans le modèle software quality. Représente le coût de correction des problèmes identifiés. Permet d’anticiper les travaux d’amélioration.';
COMMENT ON COLUMN ma_moulinette.historique.bugs IS '[CORE] Nombre de bugs détectés. Représente les défauts pouvant provoquer des erreurs. Impact direct sur la fiabilité.';
COMMENT ON COLUMN ma_moulinette.historique.bug_blocker IS '[CORE] Nombre de bugs bloquants. Ces problèmes représentent des risques critiques pouvant empêcher le bon fonctionnement ou la mise en production. Ils doivent être corrigés en priorité absolue.';
COMMENT ON COLUMN ma_moulinette.historique.bug_critical IS '[CORE] Nombre de bugs critiques. Ces anomalies peuvent entraîner des dysfonctionnements importants ou des comportements incorrects. Leur correction est fortement recommandée avant toute mise en production.';
COMMENT ON COLUMN ma_moulinette.historique.bug_major IS '[CORE] Nombre de bugs majeurs. Ces problèmes impactent la qualité du code et sa maintenabilité sans être bloquants. Leur traitement permet d’améliorer la robustesse globale du projet.';
COMMENT ON COLUMN ma_moulinette.historique.bug_minor IS '[CORE] Nombre de bugs mineurs.';
COMMENT ON COLUMN ma_moulinette.historique.bug_info IS '[CORE] Nombre de bugs d’information.';
COMMENT ON COLUMN ma_moulinette.historique.reliability_issues IS '[10] Nombre d’issues liées à la fiabilité du code, principalement les bugs. Ces problèmes peuvent provoquer des erreurs à l’exécution ou des comportements inattendus. Leur correction est essentielle pour garantir la stabilité de l’application.';
COMMENT ON COLUMN ma_moulinette.historique.reliability_rating IS '[CORE] Note de fiabilité de A à E. Basée sur les bugs détectés. Permet d’évaluer le niveau de risque.';
COMMENT ON COLUMN ma_moulinette.historique.reliability_remediation_effort IS '[CORE] Effort estimé nécessaire pour corriger les problèmes de fiabilité du code, généralement exprimé en temps. Cette métrique correspond au coût de résolution des bugs identifiés. Elle permet de prioriser les actions visant à améliorer la stabilité du logiciel.';
COMMENT ON COLUMN ma_moulinette.historique.software_quality_reliability_issues IS '[2024] Nombre d’issues de fiabilité selon le modèle de qualité logiciel récent. Inclut les bugs impactant le comportement du système. Une valeur élevée indique un risque accru d’erreurs en production.';
COMMENT ON COLUMN ma_moulinette.historique.software_quality_reliability_rating IS '[10] Note de fiabilité selon le modèle de qualité logiciel, allant de A à E. Elle est calculée en fonction du nombre et de la sévérité des bugs détectés. Une note élevée indique un faible risque de défaillance en production.';
COMMENT ON COLUMN ma_moulinette.historique.software_quality_reliability_remediation_effort IS '[10] Effort total requis pour corriger les problèmes de fiabilité identifiés. Représente le coût de résolution des bugs dans le modèle software quality. Permet d’anticiper les travaux nécessaires pour améliorer la stabilité.';
COMMENT ON COLUMN ma_moulinette.historique.vulnerabilities IS '[CORE] Nombre de vulnérabilités de sécurité détectées. Ces failles peuvent être exploitées. Doivent être corrigées rapidement.';
COMMENT ON COLUMN ma_moulinette.historique.vulnerability_blocker IS '[CORE] Nombre de vulnérabilités bloquantes. Ces failles représentent des risques critiques pour la sécurité du système. Elles doivent être corrigées en priorité absolue pour éviter des attaques potentielles.';
COMMENT ON COLUMN ma_moulinette.historique.vulnerability_critical IS '[CORE] Nombre de vulnérabilités critiques. Ces failles peuvent entraîner des compromissions importantes du système. Leur correction est fortement recommandée avant toute mise en production.';
COMMENT ON COLUMN ma_moulinette.historique.vulnerability_major IS '[CORE] Nombre de vulnérabilités majeures. Ces failles impactent la sécurité du système sans être bloquantes. Leur traitement permet d’améliorer la robustesse globale du projet.';
COMMENT ON COLUMN ma_moulinette.historique.vulnerability_minor IS '[CORE] Nombre de vulnérabilités mineures. Ces failles ont un impact limité sur la sécurité du système. Leur correction reste recommandée pour maintenir un niveau de sécurité adéquat.';
COMMENT ON COLUMN ma_moulinette.historique.vulnerability_info IS '[CORE] Nombre de vulnérabilités d’information. Ces failles n’impactent pas directement la sécurité du système. Elles servent principalement à signaler des optimisations ou des bonnes pratiques à suivre pour renforcer la sécurité.';
COMMENT ON COLUMN ma_moulinette.historique.security_issues IS '[10] Ensemble des problèmes de sécurité détectés dans le code, incluant les vulnérabilités. Ces issues peuvent exposer l’application à des attaques ou des failles exploitables. Leur analyse et correction sont essentielles pour protéger le système.';
COMMENT ON COLUMN ma_moulinette.historique.security_rating IS '[CORE] Note de sécurité de A à E. Basée sur les vulnérabilités. Indique le niveau de risque global.';
COMMENT ON COLUMN ma_moulinette.historique.security_remediation_effort IS '[CORE] Effort estimé nécessaire pour corriger les vulnérabilités de sécurité détectées dans le code. Exprimé généralement en temps, il représente le coût de mise en conformité. Cette métrique aide à prioriser les actions de sécurisation du projet.';
COMMENT ON COLUMN ma_moulinette.historique.software_quality_security_issues IS '[2024] Nombre d’issues de sécurité identifiées dans le modèle de qualité logiciel récent. Inclut les vulnérabilités pouvant compromettre le système. Une valeur élevée indique un niveau de risque important.';
COMMENT ON COLUMN ma_moulinette.historique.software_quality_security_rating IS '[10] Note de sécurité du projet selon le modèle software quality, allant de A à E. Elle dépend du nombre et de la sévérité des vulnérabilités identifiées. Une note élevée indique un faible niveau de risque en matière de sécurité.';
COMMENT ON COLUMN ma_moulinette.historique.software_quality_security_remediation_effort IS '[10] Effort total requis pour corriger les problèmes de sécurité selon le modèle software quality. Représente le coût global de remédiation des vulnérabilités. Permet d’évaluer l’investissement nécessaire pour sécuriser l’application.';
COMMENT ON COLUMN ma_moulinette.historique.security_hotspots IS '[CORE] Nombre de Security Hotspots identifiés, c’est-à-dire des zones de code sensibles nécessitant une revue manuelle. Ces éléments ne sont pas forcément des vulnérabilités mais peuvent le devenir selon le contexte. Ils doivent être analysés par un développeur ou un expert sécurité.';
COMMENT ON COLUMN ma_moulinette.historique.security_review_rating IS '[CORE] Note de revue des Security Hotspots, allant de A à E. Elle reflète la qualité et le niveau de complétude des analyses effectuées sur les zones sensibles. Une bonne note indique un processus de revue sécurité maîtrisé.';
COMMENT ON COLUMN ma_moulinette.historique.security_hotspots_reviewed IS '[CORE] Pourcentage de Security Hotspots ayant été examinés et validés. Indique le niveau de couverture des revues de sécurité manuelles. Un taux élevé signifie que les zones sensibles ont été correctement analysées.';
COMMENT ON COLUMN ma_moulinette.historique.maintainability_issue_severity IS '[OPTIONNEL] Pire sévérité des problèmes de maintenabilité sur le code global. Métrique apparue entre SonarQube 26.3.0 et 26.9.0, pas encore documentée/LTS par SonarSource — collectée via un appel séparé non bloquant.';
COMMENT ON COLUMN ma_moulinette.historique.reliability_issue_severity IS '[OPTIONNEL] Pire sévérité des problèmes de fiabilité sur le code global. Métrique apparue entre SonarQube 26.3.0 et 26.9.0, pas encore documentée/LTS par SonarSource — collectée via un appel séparé non bloquant.';
COMMENT ON COLUMN ma_moulinette.historique.security_issue_severity IS '[OPTIONNEL] Pire sévérité des problèmes de sécurité sur le code global. Métrique apparue entre SonarQube 26.3.0 et 26.9.0, pas encore documentée/LTS par SonarSource — collectée via un appel séparé non bloquant.';
COMMENT ON COLUMN ma_moulinette.historique.menace_potentielle_to_review_high IS '[CORE] Nombre de menaces potentielles de sécurité de niveau élevé à vérifier.';
COMMENT ON COLUMN ma_moulinette.historique.menace_potentielle_to_review_medium IS '[CORE] Nombre de menaces potentielles moyennes à vérifier.';
COMMENT ON COLUMN ma_moulinette.historique.menace_potentielle_to_review_low IS '[CORE] Nombre de menaces potentielles faibles à vérifier.';
COMMENT ON COLUMN ma_moulinette.historique.menace_potentielle_reviewed_high IS '[CORE] Nombre de menaces potentielle élevées vérifiées.';
COMMENT ON COLUMN ma_moulinette.historique.menace_potentielle_reviewed_medium IS '[CORE] Nombre de menaces potentielle moyennes vérifiées.';
COMMENT ON COLUMN ma_moulinette.historique.menace_potentielle_reviewed_low IS '[CORE] Nombre de menaces potentielle faibles vérifiées.';
COMMENT ON COLUMN ma_moulinette.historique.menace_potentielle_totale IS '[MA-MOULINETTE] Nombre total de menaces potentielles vérifiées.';
COMMENT ON COLUMN ma_moulinette.historique.actuator_info IS '[MA-MOULINETTE] Information Actuator du projet.';
COMMENT ON COLUMN ma_moulinette.historique.logger_info IS '[MA-MOULINETTE] Nombre de logger de type INFO.';
COMMENT ON COLUMN ma_moulinette.historique.logger_warn IS '[MA-MOULINETTE] Nombre de logger de type WARN.';
COMMENT ON COLUMN ma_moulinette.historique.logger_error IS '[MA-MOULINETTE] Nombre de logger de type ERROR.';
COMMENT ON COLUMN ma_moulinette.historique.logger_debug IS '[MA-MOULINETTE] Nombre de logger de type DEBUG.';
-- MODIF 2026-05-17 : indicateurs SonarQube 10+
COMMENT ON COLUMN ma_moulinette.historique.cc_consistent IS '[SQ10+] Issues catégorie CONSISTENT : conventions, formatage, nommage. Null si collecte clean code non réalisée.';
COMMENT ON COLUMN ma_moulinette.historique.cc_intentional IS '[SQ10+] Issues catégorie INTENTIONAL : logique claire, code complet et efficace. Null si collecte clean code non réalisée.';
COMMENT ON COLUMN ma_moulinette.historique.cc_adaptable IS '[SQ10+] Issues catégorie ADAPTABLE : code modulaire, focalisé, testable. Null si collecte clean code non réalisée.';
COMMENT ON COLUMN ma_moulinette.historique.cc_responsible IS '[SQ10+] Issues catégorie RESPONSIBLE : code fiable, légal, éthique — indicateur critique gouvernance. Null si collecte clean code non réalisée.';
COMMENT ON COLUMN ma_moulinette.historique.quality_maintainability IS '[SQ10+] Issues impactant la qualité MAINTAINABILITY. Null si collecte clean code non réalisée.';
COMMENT ON COLUMN ma_moulinette.historique.quality_reliability IS '[SQ10+] Issues impactant la qualité RELIABILITY (bugs). Null si collecte clean code non réalisée.';
COMMENT ON COLUMN ma_moulinette.historique.quality_security IS '[SQ10+] Issues impactant la qualité SECURITY. Null si collecte clean code non réalisée.';
COMMENT ON COLUMN ma_moulinette.historique.impact_blocker IS '[SQ10+] Issues de sévérité impact BLOCKER. Null si collecte clean code non réalisée.';
COMMENT ON COLUMN ma_moulinette.historique.impact_high IS '[SQ10+] Issues de sévérité impact HIGH. Null si collecte clean code non réalisée.';
COMMENT ON COLUMN ma_moulinette.historique.impact_medium IS '[SQ10+] Issues de sévérité impact MEDIUM. Null si collecte clean code non réalisée.';
COMMENT ON COLUMN ma_moulinette.historique.impact_low IS '[SQ10+] Issues de sévérité impact LOW. Null si collecte clean code non réalisée.';
COMMENT ON COLUMN ma_moulinette.historique.impact_info IS '[SQ10+] Issues de sévérité impact INFO. Null si collecte clean code non réalisée.';
COMMENT ON COLUMN ma_moulinette.historique.owasp_top10 IS '[COMPLIANCE] Issues taggées OWASP Top 10 2021 (A1–A10). Null si collecte clean code non réalisée.';
COMMENT ON COLUMN ma_moulinette.historique.sans_top25 IS '[COMPLIANCE] Issues taggées SANS/CWE Top 25. Null si collecte clean code non réalisée.';
COMMENT ON COLUMN ma_moulinette.historique.cwe IS '[COMPLIANCE] Total occurrences CWE (approximation). Null si collecte clean code non réalisée.';
COMMENT ON COLUMN ma_moulinette.historique.logger_breakdown IS '[MA-MOULINETTE] Breakdown loggers par level × framework au moment de la version. Format JSONB : {info: {SLF4J: N, "Commons Logging": M, "—": K}, warn: {...}, error: {...}, debug: {...}}. Null si plugin track-logger-method désactivé ou non collecté.';
COMMENT ON COLUMN ma_moulinette.historique.rci_indicator IS '[MA-MOULINETTE] RCI (Risk Criticality Index) global. 100 - (poids pondéré des anomalies / ncloc) * 100, borné à 0. Taxonomie de sévérité sélectionnée selon sonar.version (8/9 ou Clean Code 2024+). Null si non calculé.';
COMMENT ON COLUMN ma_moulinette.historique.rci_rating IS '[MA-MOULINETTE] Note A-E dérivée de rci_indicator. Null si non calculé.';
COMMENT ON COLUMN ma_moulinette.historique.rci_ncloc IS '[MA-MOULINETTE] Nombre de lignes de code pris en compte pour le RCI global. Null si non calculé.';
COMMENT ON COLUMN ma_moulinette.historique.rci_weight IS '[MA-MOULINETTE] Poids pondéré des anomalies (BLOCKER=10, CRITICAL=5, MAJOR=3, MINOR=1, INFO=0) pour le RCI global. Null si non calculé.';
COMMENT ON COLUMN ma_moulinette.historique.rci_frontend_indicator IS '[MA-MOULINETTE] RCI du module frontend (classification par mots-clés module.frontend). Marge d''erreur : classification approximative, voir doc test-e2e/suivi. Null si non calculé ou module vide.';
COMMENT ON COLUMN ma_moulinette.historique.rci_frontend_rating IS '[MA-MOULINETTE] Note A-E dérivée de rci_frontend_indicator. Null si non calculé ou module vide.';
COMMENT ON COLUMN ma_moulinette.historique.rci_frontend_ncloc IS '[MA-MOULINETTE] Nombre de lignes de code du module frontend. Null si non calculé ou module vide.';
COMMENT ON COLUMN ma_moulinette.historique.rci_frontend_weight IS '[MA-MOULINETTE] Poids pondéré des anomalies du module frontend. Null si non calculé ou module vide.';
COMMENT ON COLUMN ma_moulinette.historique.rci_backend_indicator IS '[MA-MOULINETTE] RCI du module backend (classification par mots-clés module.backend). Marge d''erreur : classification approximative. Null si non calculé ou module vide.';
COMMENT ON COLUMN ma_moulinette.historique.rci_backend_rating IS '[MA-MOULINETTE] Note A-E dérivée de rci_backend_indicator. Null si non calculé ou module vide.';
COMMENT ON COLUMN ma_moulinette.historique.rci_backend_ncloc IS '[MA-MOULINETTE] Nombre de lignes de code du module backend. Null si non calculé ou module vide.';
COMMENT ON COLUMN ma_moulinette.historique.rci_backend_weight IS '[MA-MOULINETTE] Poids pondéré des anomalies du module backend. Null si non calculé ou module vide.';
COMMENT ON COLUMN ma_moulinette.historique.rci_autre_indicator IS '[MA-MOULINETTE] RCI du module autre (classification par mots-clés module.autre). Marge d''erreur : classification approximative. Null si non calculé ou module vide.';
COMMENT ON COLUMN ma_moulinette.historique.rci_autre_rating IS '[MA-MOULINETTE] Note A-E dérivée de rci_autre_indicator. Null si non calculé ou module vide.';
COMMENT ON COLUMN ma_moulinette.historique.rci_autre_ncloc IS '[MA-MOULINETTE] Nombre de lignes de code du module autre. Null si non calculé ou module vide.';
COMMENT ON COLUMN ma_moulinette.historique.rci_autre_weight IS '[MA-MOULINETTE] Poids pondéré des anomalies du module autre. Null si non calculé ou module vide.';
COMMENT ON COLUMN ma_moulinette.historique.rci_inconnu_indicator IS '[MA-MOULINETTE] RCI des fichiers non classés (ni frontend, ni backend, ni autre). Null si non calculé ou aucun fichier non classé.';
COMMENT ON COLUMN ma_moulinette.historique.rci_inconnu_rating IS '[MA-MOULINETTE] Note A-E dérivée de rci_inconnu_indicator. Null si non calculé ou aucun fichier non classé.';
COMMENT ON COLUMN ma_moulinette.historique.rci_inconnu_ncloc IS '[MA-MOULINETTE] Nombre de lignes de code des fichiers non classés. Null si non calculé ou aucun fichier non classé.';
COMMENT ON COLUMN ma_moulinette.historique.rci_inconnu_weight IS '[MA-MOULINETTE] Poids pondéré des anomalies des fichiers non classés. Null si non calculé ou aucun fichier non classé.';
COMMENT ON COLUMN ma_moulinette.historique.eco_anomalies IS '[MA-MOULINETTE] Empreinte Écologique : nombre d''anomalies (OPEN) détectées par les règles SonarQube Creedengo (creedengo-java/javascript/php/python). Null si le plugin CREEDENGO_ENABLED est désactivé ou non collecté.';
COMMENT ON COLUMN ma_moulinette.historique.eco_dette_minute IS '[MA-MOULINETTE] Empreinte Écologique : dette estimée en minutes (effortTotal SonarQube) pour ces mêmes anomalies. Null dans les mêmes conditions.';
COMMENT ON COLUMN ma_moulinette.historique.eco_rating IS '[MA-MOULINETTE] Empreinte Écologique : note A-E dérivée du ratio eco_dette_minute / (ncloc * 30), seuils SQALE 5/10/20/50%. Null si non calculé.';
COMMENT ON COLUMN ma_moulinette.historique.eco_java_anomalies IS '[MA-MOULINETTE] Empreinte Écologique : nombre d''anomalies (OPEN) pour le langage Java. Null si le langage est absent du projet ou le plugin désactivé.';
COMMENT ON COLUMN ma_moulinette.historique.eco_java_dette_minute IS '[MA-MOULINETTE] Empreinte Écologique : dette estimée en minutes pour le langage Java. Null dans les mêmes conditions.';
COMMENT ON COLUMN ma_moulinette.historique.eco_java_rating IS '[MA-MOULINETTE] Empreinte Écologique : note A-E pour le langage Java. Null dans les mêmes conditions.';
COMMENT ON COLUMN ma_moulinette.historique.eco_javascript_anomalies IS '[MA-MOULINETTE] Empreinte Écologique : nombre d''anomalies (OPEN) pour le langage JavaScript. Null si le langage est absent du projet ou le plugin désactivé.';
COMMENT ON COLUMN ma_moulinette.historique.eco_javascript_dette_minute IS '[MA-MOULINETTE] Empreinte Écologique : dette estimée en minutes pour le langage JavaScript. Null dans les mêmes conditions.';
COMMENT ON COLUMN ma_moulinette.historique.eco_javascript_rating IS '[MA-MOULINETTE] Empreinte Écologique : note A-E pour le langage JavaScript. Null dans les mêmes conditions.';
COMMENT ON COLUMN ma_moulinette.historique.eco_php_anomalies IS '[MA-MOULINETTE] Empreinte Écologique : nombre d''anomalies (OPEN) pour le langage PHP. Null si le langage est absent du projet ou le plugin désactivé.';
COMMENT ON COLUMN ma_moulinette.historique.eco_php_dette_minute IS '[MA-MOULINETTE] Empreinte Écologique : dette estimée en minutes pour le langage PHP. Null dans les mêmes conditions.';
COMMENT ON COLUMN ma_moulinette.historique.eco_php_rating IS '[MA-MOULINETTE] Empreinte Écologique : note A-E pour le langage PHP. Null dans les mêmes conditions.';
COMMENT ON COLUMN ma_moulinette.historique.eco_python_anomalies IS '[MA-MOULINETTE] Empreinte Écologique : nombre d''anomalies (OPEN) pour le langage Python. Null si le langage est absent du projet ou le plugin désactivé.';
COMMENT ON COLUMN ma_moulinette.historique.eco_python_dette_minute IS '[MA-MOULINETTE] Empreinte Écologique : dette estimée en minutes pour le langage Python. Null dans les mêmes conditions.';
COMMENT ON COLUMN ma_moulinette.historique.eco_python_rating IS '[MA-MOULINETTE] Empreinte Écologique : note A-E pour le langage Python. Null dans les mêmes conditions.';
COMMENT ON COLUMN ma_moulinette.historique.initial IS '[MA-MOULINETTE] Indique si c’est la version de référence. Permet de suivre l’évolution du projet à partir d’un point de départ.';
COMMENT ON COLUMN ma_moulinette.historique.mode_collecte IS '[MA-MOULINETTE] Type de collecte : REBUILD | COLLECTE | TRAITEMENT MANUEL | TRAITEMENT AUTOMATIQUE.';
COMMENT ON COLUMN ma_moulinette.historique.utilisateur_collecte IS '[MA-MOULINETTE] Auteur de la collecte de données.';
COMMENT ON COLUMN ma_moulinette.historique.date_enregistrement IS '[MA-MOULINETTE] date de l’événement.';

-- ============================================
-- TABLE hotspot_details
-- ============================================

COMMENT ON TABLE ma_moulinette.hotspot_details IS 'Table de collecte du détails de chaque menace potentielle collectée.';
COMMENT ON COLUMN ma_moulinette.hotspot_details.id IS 'Identifiant unique pour la table hotspot owasp details';
COMMENT ON COLUMN ma_moulinette.hotspot_details.maven_key IS 'Clé Maven du projet';
COMMENT ON COLUMN ma_moulinette.hotspot_details.version IS 'Version du projet';
COMMENT ON COLUMN ma_moulinette.hotspot_details.date_version IS 'Date de la publication du projet';
COMMENT ON COLUMN ma_moulinette.hotspot_details.security_category IS 'Défini la catégorie de sécurité du hotspot';
COMMENT ON COLUMN ma_moulinette.hotspot_details.rule_key IS 'Règle SonarQube associée au hotspot';
COMMENT ON COLUMN ma_moulinette.hotspot_details.rule_name IS 'Nom de la règle SonarQube';
COMMENT ON COLUMN ma_moulinette.hotspot_details.severity IS 'Sévérité du hotspot';
COMMENT ON COLUMN ma_moulinette.hotspot_details.status IS 'Statut du hotspot TO_REVIEW, REVIEWED';
COMMENT ON COLUMN ma_moulinette.hotspot_details.resolution IS 'État du hotspot : FIXED, SAFE, ACKNOWLEDGED';
COMMENT ON COLUMN ma_moulinette.hotspot_details.niveau IS 'Niveau de risque du hotspot';
COMMENT ON COLUMN ma_moulinette.hotspot_details.frontend IS 'Présent dans le frontend';
COMMENT ON COLUMN ma_moulinette.hotspot_details.backend IS 'Présent dans le backend';
COMMENT ON COLUMN ma_moulinette.hotspot_details.autre IS 'Présent dans les Autres modules';
COMMENT ON COLUMN ma_moulinette.hotspot_details.file_name IS 'Nom du Fichier associé au hotspot';
COMMENT ON COLUMN ma_moulinette.hotspot_details.file_path IS 'Chemin du Fichier associé au hotspot';
COMMENT ON COLUMN ma_moulinette.hotspot_details.line IS 'Ligne du fichier où se situe le hotspot';
COMMENT ON COLUMN ma_moulinette.hotspot_details.message IS 'Message descriptif du hotspot';
COMMENT ON COLUMN ma_moulinette.hotspot_details.hotspot_key IS 'Clé unique du hotspot';
COMMENT ON COLUMN ma_moulinette.hotspot_details.mode_collecte IS 'Mode de collecte : collecte, traitement manuel ou traitement automatique';
COMMENT ON COLUMN ma_moulinette.hotspot_details.utilisateur_collecte IS 'Compte de l’utilisateur qui a réalisé la collecte';
COMMENT ON COLUMN ma_moulinette.hotspot_details.date_enregistrement IS 'Date d’enregistrement du détail de hotspot';

-- ============================================
-- TABLE hotspot_owasp
-- ============================================

COMMENT ON TABLE ma_moulinette.hotspot_owasp IS 'Table de collecte des failles OWASP identifiées.';
COMMENT ON COLUMN ma_moulinette.hotspot_owasp.id IS 'Identifiant unique pour chaque hotspot OWASP';
COMMENT ON COLUMN ma_moulinette.hotspot_owasp.referential_owasp IS 'Référentiel OWASP 2017, 2021';
COMMENT ON COLUMN ma_moulinette.hotspot_owasp.maven_key IS 'Clé Maven du projet';
COMMENT ON COLUMN ma_moulinette.hotspot_owasp.version IS 'Version du hotspot OWASP';
COMMENT ON COLUMN ma_moulinette.hotspot_owasp.date_version IS 'Date de la version du hotspot OWASP';
COMMENT ON COLUMN ma_moulinette.hotspot_owasp.menace IS 'Menace évaluée du hotspot OWASP';
COMMENT ON COLUMN ma_moulinette.hotspot_owasp.security_category IS 'Défini la catégorie de sécurité du hotspot';
COMMENT ON COLUMN ma_moulinette.hotspot_owasp.rule_key IS 'Règle SonarQube';
COMMENT ON COLUMN ma_moulinette.hotspot_owasp.probability IS 'Probabilité du hotspot OWASP';
COMMENT ON COLUMN ma_moulinette.hotspot_owasp.status IS 'Statut du hotspot OWASP';
COMMENT ON COLUMN ma_moulinette.hotspot_owasp.resolution IS 'État du hotspot : FIXED, SAFE, ACKNOWLEDGED';
COMMENT ON COLUMN ma_moulinette.hotspot_owasp.niveau IS 'Niveau de risque du hotspot';
COMMENT ON COLUMN ma_moulinette.hotspot_owasp.mode_collecte IS 'Mode de collecte : collecte, traitement manuel ou traitement automatique';
COMMENT ON COLUMN ma_moulinette.hotspot_owasp.utilisateur_collecte IS 'Compte de l’utilisateur qui a réalisé la collecte';
COMMENT ON COLUMN ma_moulinette.hotspot_owasp.date_enregistrement IS 'Date d’enregistrement du hotspot OWASP';

-- ============================================
-- TABLE hotspots
-- ============================================

COMMENT ON TABLE ma_moulinette.hotspots IS 'Table de collecte des menaces potentielles identifiées.';
COMMENT ON COLUMN ma_moulinette.hotspots.id IS 'Identifiant unique pour chaque hotspot';
COMMENT ON COLUMN ma_moulinette.hotspots.maven_key IS 'Clé Maven du projet';
COMMENT ON COLUMN ma_moulinette.hotspots.version IS 'Version du hotspot';
COMMENT ON COLUMN ma_moulinette.hotspots.date_version IS 'Date de la version du hotspot';
COMMENT ON COLUMN ma_moulinette.hotspots.hotspot_key IS 'Clé unique du hotspot';
COMMENT ON COLUMN ma_moulinette.hotspots.security_category IS 'Défini la catégorie de sécurité du hotspot';
COMMENT ON COLUMN ma_moulinette.hotspots.rule_key IS 'Clé de la règle SonarQube';
COMMENT ON COLUMN ma_moulinette.hotspots.probability IS 'Probabilité de risque du hotspot';
COMMENT ON COLUMN ma_moulinette.hotspots.status IS 'Statut du hotspot : TO_REVIEW, REVIEWED';
COMMENT ON COLUMN ma_moulinette.hotspots.resolution IS 'État du hotspot : FIXED, SAFE, ACKNOWLEDGED';
COMMENT ON COLUMN ma_moulinette.hotspots.niveau IS 'Niveau de risque du hotspot';
COMMENT ON COLUMN ma_moulinette.hotspots.mode_collecte IS 'Mode de collecte : collecte, traitement manuel ou traitement automatique';
COMMENT ON COLUMN ma_moulinette.hotspots.utilisateur_collecte IS 'Compte de l’utilisateur qui a réalisé la collecte';
COMMENT ON COLUMN ma_moulinette.hotspots.date_enregistrement IS 'Date d’enregistrement du hotspot';

-- ============================================
-- TABLE information_projet
-- ============================================

COMMENT ON TABLE ma_moulinette.information_projet IS 'Table de collecte des informations générales du projet.';
COMMENT ON COLUMN ma_moulinette.information_projet.id IS 'Identifiant unique pour chaque instance de InformationProjet';
COMMENT ON COLUMN ma_moulinette.information_projet.maven_key IS 'Clé Maven du projet';
COMMENT ON COLUMN ma_moulinette.information_projet.analyse_key IS 'Clé d’analyse du projet';
COMMENT ON COLUMN ma_moulinette.information_projet.date_analyse IS 'Date de l’analyse du projet';
COMMENT ON COLUMN ma_moulinette.information_projet.project_version IS 'Version du projet lors de l’analyse';
COMMENT ON COLUMN ma_moulinette.information_projet.type_analyse IS 'Type d’analyse effectuée';
COMMENT ON COLUMN ma_moulinette.information_projet.version_sonar IS 'Nombre total de version sur le serveur SonarQube';
COMMENT ON COLUMN ma_moulinette.information_projet.version_release_sonar IS 'Nombre de version Release sur le serveur SonarQube';
COMMENT ON COLUMN ma_moulinette.information_projet.version_snapshot_sonar IS 'Nombre de version Snapshot sur le serveur SonarQube';
COMMENT ON COLUMN ma_moulinette.information_projet.version_autre_sonar IS 'Nombre de version Autre sur le serveur SonarQube';
COMMENT ON COLUMN ma_moulinette.information_projet.mode_collecte IS 'Mode de collecte : collecte, traitement manuel ou traitement automatique';
COMMENT ON COLUMN ma_moulinette.information_projet.utilisateur_collecte IS 'Compte de l’utilisateur qui a réalisé la collecte';
COMMENT ON COLUMN ma_moulinette.information_projet.date_enregistrement IS 'Date d’enregistrement de l’information du projet';

-- ============================================
-- TABLE liste_projet
-- ============================================

COMMENT ON TABLE ma_moulinette.liste_projet IS 'Table de projets disponible sur le serveur SonarQube';
COMMENT ON COLUMN ma_moulinette.liste_projet.id IS 'Identifiant unique pour chaque instance de ListeProjet';
COMMENT ON COLUMN ma_moulinette.liste_projet.maven_key IS 'Clé Maven du projet';
COMMENT ON COLUMN ma_moulinette.liste_projet.name IS 'Nom du projet';
COMMENT ON COLUMN ma_moulinette.liste_projet.tags IS 'Tags associés au projet sous forme de tableau JSON';
COMMENT ON COLUMN ma_moulinette.liste_projet.visibility IS 'Visibilité du projet';
COMMENT ON COLUMN ma_moulinette.liste_projet.date_enregistrement IS 'Date d’enregistrement du projet';

-- ============================================
-- TABLE logger
-- ============================================

COMMENT ON TABLE ma_moulinette.logger IS 'Table de collecte des type de loggers JAVA.';
COMMENT ON COLUMN ma_moulinette.logger.id IS 'Identifiant unique pour chaque instance de ListeProjet';
COMMENT ON COLUMN ma_moulinette.logger.maven_key IS 'Clé Maven du projet';
COMMENT ON COLUMN ma_moulinette.logger.logger_info IS 'Nombre d’appels de log niveau INFO';
COMMENT ON COLUMN ma_moulinette.logger.logger_warn IS 'Nombre d’appels de log niveau WARN';
COMMENT ON COLUMN ma_moulinette.logger.logger_error IS 'Nombre d’appels de log niveau ERROR';
COMMENT ON COLUMN ma_moulinette.logger.logger_debug IS 'Nombre d’appels de log niveau DEBUG';
COMMENT ON COLUMN ma_moulinette.logger.mode_collecte IS 'Mode de collecte : collecte, traitement manuel ou traitement automatique';
COMMENT ON COLUMN ma_moulinette.logger.utilisateur_collecte IS 'Compte de l’utilisateur qui a réalisé la collecte';
COMMENT ON COLUMN ma_moulinette.logger.date_enregistrement IS 'Date d’enregistrement du projet';


-- ============================================
-- TABLE logger_detail
-- ============================================

COMMENT ON TABLE ma_moulinette.logger_details IS 'Table de collecte du détails de chaque logger.';
COMMENT ON TABLE  ma_moulinette.logger_details                       IS 'Détail des loggers détectés par le plugin track-logger-method v2+ (1 ligne par occurrence). Table dropped/refilled a chaque collecte par maven_key.';
COMMENT ON COLUMN ma_moulinette.logger_details.id                    IS 'Identifiant unique pour chaque ligne de logger_details (BIGSERIAL).';
COMMENT ON COLUMN ma_moulinette.logger_details.maven_key             IS 'Clé Maven du projet.';
COMMENT ON COLUMN ma_moulinette.logger_details.project_version       IS 'Version du projet au moment de la collecte (récupérée depuis information_projet).';
COMMENT ON COLUMN ma_moulinette.logger_details.level                 IS 'Niveau du logger : info / warn / error / debug';
COMMENT ON COLUMN ma_moulinette.logger_details.framework             IS 'Framework de logging : SLF4J, Commons Logging, java.util.logging, Log4j... Null si plugin v1.x.';
COMMENT ON COLUMN ma_moulinette.logger_details.file_path             IS 'Chemin relatif du fichier source. Extrait du champ component Sonar apres les 2 premiers segments group:artifact:';
COMMENT ON COLUMN ma_moulinette.logger_details.file_name             IS 'Basename du fichier (ex: ApplicationExceptionHandler.java).';
COMMENT ON COLUMN ma_moulinette.logger_details.class_name            IS 'Nom de la classe (file_name sans extension).';
COMMENT ON COLUMN ma_moulinette.logger_details.line_number           IS 'Numéro de ligne dans le fichier. Null si plugin v1.x ou champ Sonar absent.';
COMMENT ON COLUMN ma_moulinette.logger_details.sonar_issue_key       IS 'UUID issue cote SonarQube. Garde pour audit/traçabilité (lien direct possible vers Sonar).';
COMMENT ON COLUMN ma_moulinette.logger_details.mode_collecte         IS 'Mode de collecte : collecte, traitement manuel ou traitement automatique';
COMMENT ON COLUMN ma_moulinette.logger_details.utilisateur_collecte  IS 'Compte de l''utilisateur qui a réalisé la collecte.';
COMMENT ON COLUMN ma_moulinette.logger_details.date_enregistrement   IS 'Date d''enregistrement de la collecte (TIMESTAMPTZ).';

-- ============================================
-- TABLE ma_moulinette
-- ============================================

COMMENT ON TABLE ma_moulinette.ma_moulinette IS 'Table des versions de l''application.';
COMMENT ON COLUMN ma_moulinette.ma_moulinette.id IS 'Unique identifier for each MaMoulinette instance';
COMMENT ON COLUMN ma_moulinette.ma_moulinette.version IS 'Numéro de version de Ma-Moulinette';
COMMENT ON COLUMN ma_moulinette.ma_moulinette.date_version IS 'Date de publication de la version';
COMMENT ON COLUMN ma_moulinette.ma_moulinette.date_enregistrement IS 'Date d’enregistrement';

-- ============================================
-- TABLE mesures
-- ============================================

COMMENT ON TABLE ma_moulinette.mesures IS 'Table de collecte des mesures.';
COMMENT ON COLUMN ma_moulinette.mesures.id IS 'Identifiant unique pour chaque mesure';
COMMENT ON COLUMN ma_moulinette.mesures.maven_key IS '[CORE] Clé unique du projet, souvent project_key (fr.monapplication:ma-moulinette).';
COMMENT ON COLUMN ma_moulinette.mesures.project_name IS '[CORE] Nom du projet i.e. extrait de la maven_key.';

COMMENT ON COLUMN ma_moulinette.mesures.alert_status IS '[CORE] Statut du Quality Gate. Indique si les critères qualité sont respectés. Les valeurs possibles sont : OK, WARN, ERROR, NONE. Permet de suivre l’évolution de la qualité du projet dans le temps.';
COMMENT ON COLUMN ma_moulinette.mesures.lines IS '[CORE] Nombre total de lignes du projet, incluant code, commentaires et lignes vides. Cette métrique donne une vision globale de la taille du code source. Elle permet de suivre l’évolution volumétrique du projet dans le temps.';
COMMENT ON COLUMN ma_moulinette.mesures.ncloc IS '[CORE] Nombre de lignes de code effectives, excluant commentaires et lignes vides. Elle représente la quantité réelle de logique métier. C’est une métrique clé pour évaluer la taille fonctionnelle du projet et suivre sa croissance ou sa réduction au fil du temps.';
COMMENT ON COLUMN ma_moulinette.mesures.ncloc_language_distribution IS '[CORE] Répartition des lignes de code par langage de programmation. Permet d’identifier les technologies dominantes du projet. Utile pour adapter les stratégies de développement et de maintenance en fonction des langages utilisés.';
COMMENT ON COLUMN ma_moulinette.mesures.files IS '[CORE] Nombre total de fichiers analysés dans le projet. Reflète la structure et la granularité du code. Peut être utilisé pour évaluer la complexité organisationnelle.';
COMMENT ON COLUMN ma_moulinette.mesures.classes IS '[CORE] Nombre de classes définies dans le code. Indique le niveau d’abstraction et de modularité. Une augmentation peut traduire une architecture plus structurée ou plus complexe.';
COMMENT ON COLUMN ma_moulinette.mesures.functions IS '[CORE] Nombre de fonctions ou méthodes présentes dans le code. Permet
d’évaluer la granularité des traitements. Une forte densité peut indiquer un bon découpage ou une complexité excessive.';
COMMENT ON COLUMN ma_moulinette.mesures.statements IS '[CORE] Nombre total d’instructions exécutables dans le code. Représente la quantité réelle de logique exécutée. Sert notamment au calcul de la couverture de tests.';
COMMENT ON COLUMN ma_moulinette.mesures.comment_lines IS '[CORE] Nombre de lignes contenant des commentaires. Les commentaires facilitent la compréhension du code. Un bon équilibre est essentiel pour la maintenabilité.';
COMMENT ON COLUMN ma_moulinette.mesures.comment_lines_density IS '[CORE] Pourcentage de commentaires par rapport au code total. Permet d’évaluer la qualité de la documentation interne. Un taux trop bas peut indiquer un manque de clarté, tandis qu’un taux trop élevé peut suggérer un code difficile à comprendre.';
COMMENT ON COLUMN ma_moulinette.mesures.comment_lines_rating IS '[MA-MOULINETTE] Note commentaire (A-E). Permet d’évaluer la qualité des commentaires. Une note élevée indique des commentaires pertinents et bien rédigés, tandis qu’une note basse peut signaler des commentaires insuffisants ou de mauvaise qualité.';

COMMENT ON COLUMN ma_moulinette.mesures.coverage IS '[CORE] Pourcentage global de couverture du code par les tests. Mesure la part de code exécutée pendant les tests. Un taux élevé améliore la confiance dans la qualité du code.';
COMMENT ON COLUMN ma_moulinette.mesures.coverage_rating IS '[MA-MOULINETTE] Note de couverture des tests. Permet d’évaluer la qualité de la couverture du code. Une note élevée indique une bonne couverture, tandis qu’une note basse peut signaler des zones non testées.';

COMMENT ON COLUMN ma_moulinette.mesures.branch_coverage IS '[CORE] Couverture des conditions logiques du code (if, switch). Vérifie que toutes les branches sont testées. Réduit les risques de comportements inattendus.';
COMMENT ON COLUMN ma_moulinette.mesures.line_coverage IS '[CORE] Pourcentage de lignes exécutées par les tests. Donne une vision simple de la couverture. Complémentaire à la couverture des branches.';
COMMENT ON COLUMN ma_moulinette.mesures.lines_to_cover IS '[CORE] Nombre de lignes de code devant être couvertes par les tests. Sert de base au calcul de la couverture. Permet d’identifier les zones critiques.';
COMMENT ON COLUMN ma_moulinette.mesures.conditions_to_cover IS '[CORE] Nombre total de conditions à tester. Inclut les branches logiques du code. Plus ce nombre est élevé, plus les tests doivent être complets.';
COMMENT ON COLUMN ma_moulinette.mesures.uncovered_conditions IS '[CORE] Nombre de conditions non couvertes par les tests. Indique les zones de risque. Doit être réduit pour améliorer la qualité.';
COMMENT ON COLUMN ma_moulinette.mesures.tests IS '[CORE] Nombre total de tests unitaires exécutés. Reflète la stratégie de test du projet. Plus il est élevé, meilleure est la couverture potentielle.';
COMMENT ON COLUMN ma_moulinette.mesures.test_execution_time IS '[CORE] Durée totale d’exécution des tests unitaires. Permet d’évaluer leur performance. Un temps trop long peut ralentir les cycles de développement.';
COMMENT ON COLUMN ma_moulinette.mesures.test_errors IS '[CORE] Nombre d’erreurs techniques lors de l’exécution des tests. Ces erreurs empêchent leur bon déroulement. Elles doivent être corrigées rapidement.';
COMMENT ON COLUMN ma_moulinette.mesures.test_failures IS '[CORE] Nombre de tests ayant échoué. Indique des anomalies fonctionnelles ou régressions. Doit être proche de zéro pour garantir la qualité.';
COMMENT ON COLUMN ma_moulinette.mesures.skipped_tests IS '[CORE] Nombre de tests ignorés lors de l’exécution. Ces tests ne contribuent pas à la couverture. Un nombre élevé peut masquer des risques.';

COMMENT ON COLUMN ma_moulinette.mesures.test_success_density IS '[CORE] Pourcentage de tests réussis. Mesure la stabilité de  la suite de tests. Un taux élevé indique un code fiable.';
COMMENT ON COLUMN ma_moulinette.mesures.duplicated_files IS '[CORE] Nombre de fichiers contenant des duplications. Permet d’identifier les zones redondantes. Impacte la maintenabilité.';
COMMENT ON COLUMN ma_moulinette.mesures.duplicated_blocks IS '[CORE] Nombre de blocs de code dupliqués. Indique la présence de copier-coller. La duplication augmente la dette technique.';
COMMENT ON COLUMN ma_moulinette.mesures.duplicated_lines IS '[CORE] Nombre de lignes dupliquées dans le code. Représente le volume de duplication. Plus il est élevé, plus le risque de maintenance est important.';
COMMENT ON COLUMN ma_moulinette.mesures.duplicated_lines_density IS '[CORE] Pourcentage de duplication dans le code. Mesure la proportion de code copié. Une valeur élevée dégrade la qualité globale.';
COMMENT ON COLUMN ma_moulinette.mesures.duplicated_lines_rating IS '[MA-MOULINETTE] Note de duplication des lignes. Permet d’évaluer la qualité de la gestion des duplications. Une note élevée indique un code avec beaucoup de lignes dupliquées, ce qui peut compliquer la maintenance.';

COMMENT ON COLUMN ma_moulinette.mesures.complexity IS '[CORE] Complexité cyclomatique du code. Mesure le nombre de chemins d’exécution. Une valeur élevée rend le code difficile à tester.';
COMMENT ON COLUMN ma_moulinette.mesures.complexity_rating IS '[MA-MOULINETTE] Note de complexité cyclomatique du code. Permet d’évaluer la qualité de la structure du code. Une note élevée indique un code plus complexe et potentiellement plus difficile à maintenir.';
COMMENT ON COLUMN ma_moulinette.mesures.cognitive_complexity IS '[CORE] Complexité cognitive du code. Évalue la difficulté de compréhension humaine. Une valeur élevée indique un code difficile à lire.';
COMMENT ON COLUMN ma_moulinette.mesures.cognitive_complexity_rating IS '[MA-MOULINETTE] Note de complexité cognitive du code. Permet d’évaluer la lisibilité du code. Une note élevée indique un code potentiellement difficile à comprendre et à maintenir. Il est recommandé de viser une note basse pour améliorer la maintenabilité.';
COMMENT ON COLUMN ma_moulinette.mesures.complexity_ratio IS '[MA-MOULINETTE] Ratio de complexité cyclomatique exprimé en pourcentage par rapport à une base de référence (par exemple le nombre de lignes de code ou de fonctions). Cette métrique permet d’évaluer le niveau global de complexité logique du projet. Un ratio élevé indique un code comportant de nombreux chemins d’exécution, donc plus difficile à tester, maintenir et sécuriser.';
COMMENT ON COLUMN ma_moulinette.mesures.cognitive_complexity_ratio IS '[MA-MOULINETTE] Ratio de complexité cognitive exprimé en pourcentage par rapport à une base de référence (par exemple le nombre de lignes de code ou de fonctions). Cette métrique permet d’évaluer la difficulté globale de compréhension du code à l’échelle du projet. Un ratio élevé indique un code potentiellement difficile à lire, maintenir et faire évoluer.';

COMMENT ON COLUMN ma_moulinette.mesures.open_issues IS '[CORE] Nombre d’issues ouvertes. Représente les problèmes en attente de correction. Permet de suivre la dette en cours.';
COMMENT ON COLUMN ma_moulinette.mesures.reopened_issues IS '[CORE] Nombre d’issues réouvertes après correction. Indique des corrections insuffisantes. Peut révéler un manque de qualité dans les fix.';
COMMENT ON COLUMN ma_moulinette.mesures.confirmed_issues IS '[CORE] Nombre d’issues confirmées comme valides. Exclut les faux positifs. Représente les problèmes réels.';
COMMENT ON COLUMN ma_moulinette.mesures.false_positive_issues IS '[CORE] Nombre d’issues faussement positives.';
COMMENT ON COLUMN ma_moulinette.mesures.accepted_issues IS '[10] Nombre d’issues acceptées sans correction. Ces problèmes sont connus mais jugés non prioritaires. Ils restent dans le code.';
COMMENT ON COLUMN ma_moulinette.mesures.high_impact_accepted_issues IS '[10] Nombre d’issues acceptées avec un impact élevé (blocker ou high). Représente un risque assumé. Doit être surveillé attentivement.';
COMMENT ON COLUMN ma_moulinette.mesures.violations IS '[CORE] Nombre total d’issues détectées. Inclut bugs, vulnérabilités et code smells. Donne une vision globale de la qualité.';
COMMENT ON COLUMN ma_moulinette.mesures.blocker_violations IS '[CORE] Nombre d’issues de sévérité bloquante détectées dans le code. Ces problèmes représentent des risques critiques pouvant empêcher le bon fonctionnement ou la mise en production. Ils doivent être corrigés en priorité absolue.';
COMMENT ON COLUMN ma_moulinette.mesures.critical_violations IS '[CORE] Nombre d’issues de sévérité critique identifiées. Ces anomalies peuvent entraîner des dysfonctionnements importants ou des comportements incorrects. Leur correction est fortement recommandée avant toute mise en production.';
COMMENT ON COLUMN ma_moulinette.mesures.major_violations IS '[CORE] Nombre d’issues de sévérité majeure détectées. Elles impactent la qualité du code et sa maintenabilité sans être bloquantes. Leur traitement permet d’améliorer la robustesse globale du projet.';
COMMENT ON COLUMN ma_moulinette.mesures.minor_violations IS '[CORE] Nombre d’issues de sévérité mineure présentes dans le code. Ces problèmes ont un impact limité et concernent souvent des améliorations de style ou de bonnes pratiques. Leur correction reste recommandée pour maintenir un code propre.';
COMMENT ON COLUMN ma_moulinette.mesures.info_violations IS '[CORE] Nombre d’issues informatives détectées. Elles n’impactent pas directement la qualité ou le fonctionnement du code. Elles servent principalement à signaler des optimisations ou des bonnes pratiques à suivre.';
COMMENT ON COLUMN ma_moulinette.mesures.software_quality_blocker_issues IS '[2024] Nombre d’issues de sévérité bloquante selon le modèle de qualité logiciel récent. Ces problèmes représentent des risques critiques pouvant empêcher le fonctionnement correct ou la mise en production. Ils doivent être corrigés immédiatement.';
COMMENT ON COLUMN ma_moulinette.mesures.software_quality_high_issues IS '[2024] Nombre d’issues de sévérité élevée détectées dans le code. Elles peuvent avoir un impact important sur la qualité, la fiabilité ou la sécurité. Leur correction est fortement prioritaire.';
COMMENT ON COLUMN ma_moulinette.mesures.software_quality_medium_issues IS '[2024] Nombre d’issues de sévérité moyenne identifiées. Ces problèmes ont un impact modéré sur la qualité du code ou sa maintenabilité. Ils doivent être traités pour améliorer progressivement la qualité globale.';
COMMENT ON COLUMN ma_moulinette.mesures.software_quality_low_issues IS '[2024] Nombre d’issues de sévérité faible détectées. Elles concernent généralement des optimisations ou des améliorations mineures. Leur correction contribue à maintenir un code propre et cohérent.';
COMMENT ON COLUMN ma_moulinette.mesures.software_quality_info_issues IS '[2024] Nombre d’issues informatives dans le modèle de qualité logiciel. Elles n’ont pas d’impact direct sur le fonctionnement ou la qualité. Elles servent principalement à signaler des bonnes pratiques ou des améliorations possibles.';

COMMENT ON COLUMN ma_moulinette.mesures.code_smells IS '[CORE] Nombre de mauvaises pratiques détectées. Impacte la maintenabilité sans bloquer l’exécution. Contribue à la dette technique.';
COMMENT ON COLUMN ma_moulinette.mesures.maintainability_issues IS '[10] Ensemble des issues liées à la maintenabilité du code. Elles regroupent principalement les code smells impactant la lisibilité et l’évolution du projet. Ces problèmes augmentent la dette technique et rendent les modifications futures plus coûteuses.';
COMMENT ON COLUMN ma_moulinette.mesures.sqale_index IS '[CORE] Dette technique estimée en minutes. Représente l’effort de correction total. Permet de prioriser les actions.';
COMMENT ON COLUMN ma_moulinette.mesures.sqale_debt_ratio IS '[CORE] Ratio de dette technique par rapport au coût de développement. Exprimé en pourcentage. Plus il est faible, meilleure est la qualité.';
COMMENT ON COLUMN ma_moulinette.mesures.sqale_rating IS '[CORE] Note du niveau de maintenabilité. Permet d’évaluer la qualité de maintenabilité du code. Une note élevée indique une dette technique faible.';
COMMENT ON COLUMN ma_moulinette.mesures.effort_to_reach_maintainability_rating_a IS '[10] Effort estimé nécessaire pour atteindre la note A en maintenabilité. Exprimé généralement en temps (minutes ou jours). Permet d’évaluer le coût d’amélioration du code.';
COMMENT ON COLUMN ma_moulinette.mesures.software_quality_maintainability_issues IS '[2024] Nombre d’issues liées à la maintenabilité selon le modèle de qualité logiciel récent. Inclut les problèmes impactant la lisibilité et l’évolution du code. Une valeur élevée indique un besoin de refactoring.';
COMMENT ON COLUMN ma_moulinette.mesures.software_quality_maintainability_rating IS '[10] Note de maintenabilité pour la qualité logicielle.';
COMMENT ON COLUMN ma_moulinette.mesures.software_quality_maintainability_debt_ratio IS '[10] Ratio de dette technique lié à la maintenabilité, exprimé en pourcentage. Il compare l’effort de correction au coût estimé de développement du code. Plus ce ratio est faible, meilleure est la qualité de maintenabilité.';
COMMENT ON COLUMN ma_moulinette.mesures.software_quality_maintainability_remediation_effort IS '[10] Effort total requis pour corriger les problèmes de maintenabilité. Représente la dette technique associée aux code smells. Sert à prioriser les actions de refactoring.';
COMMENT ON COLUMN ma_moulinette.mesures.effort_to_reach_software_quality_maintainability_rating_a IS '[2024] Effort estimé pour atteindre la note A en maintenabilité dans le modèle software quality. Représente le coût de correction des problèmes identifiés. Permet d’anticiper les travaux d’amélioration.';

COMMENT ON COLUMN ma_moulinette.mesures.bugs IS '[CORE] Nombre de bugs détectés. Représente les défauts pouvant provoquer des erreurs. Impact direct sur la fiabilité.';
COMMENT ON COLUMN ma_moulinette.mesures.reliability_issues IS '[10] Nombre d’issues liées à la fiabilité du code, principalement les bugs. Ces problèmes peuvent provoquer des erreurs à l’exécution ou des comportements inattendus. Leur correction est essentielle pour garantir la stabilité de l’application.';
COMMENT ON COLUMN ma_moulinette.mesures.reliability_rating IS '[CORE] Note de fiabilité de A à E. Basée sur les bugs détectés. Permet d’évaluer le niveau de risque.';
COMMENT ON COLUMN ma_moulinette.mesures.reliability_remediation_effort IS '[CORE] Effort estimé nécessaire pour corriger les problèmes de fiabilité du code, généralement exprimé en temps. Cette métrique correspond au coût de résolution des bugs identifiés. Elle permet de prioriser les actions visant à améliorer la stabilité du logiciel.';
COMMENT ON COLUMN ma_moulinette.mesures.software_quality_reliability_issues IS '[2024] Nombre d’issues de fiabilité selon le modèle de qualité logiciel récent. Inclut les bugs impactant le comportement du système. Une valeur élevée indique un risque accru d’erreurs en production.';
COMMENT ON COLUMN ma_moulinette.mesures.software_quality_reliability_rating IS '[10] Note de fiabilité selon le modèle de qualité logiciel, allant de A à E. Elle est calculée en fonction du nombre et de la sévérité des bugs détectés. Une note élevée indique un faible risque de défaillance en production.';
COMMENT ON COLUMN ma_moulinette.mesures.software_quality_reliability_remediation_effort IS '[10] Effort total requis pour corriger les problèmes de fiabilité identifiés. Représente le coût de résolution des bugs dans le modèle software quality. Permet d’anticiper les travaux nécessaires pour améliorer la stabilité.';

COMMENT ON COLUMN ma_moulinette.mesures.vulnerabilities IS '[CORE] Nombre de vulnérabilités de sécurité détectées. Ces failles peuvent être exploitées. Doivent être corrigées rapidement.';

COMMENT ON COLUMN ma_moulinette.mesures.security_issues IS '[10] Ensemble des problèmes de sécurité détectés dans le code, incluant les vulnérabilités. Ces issues peuvent exposer l’application à des attaques ou des failles exploitables. Leur analyse et correction sont essentielles pour protéger le système.';
COMMENT ON COLUMN ma_moulinette.mesures.security_rating IS '[CORE] Note de sécurité de A à E. Basée sur les vulnérabilités. Indique le niveau de risque global.';
COMMENT ON COLUMN ma_moulinette.mesures.security_remediation_effort IS '[CORE] Effort estimé nécessaire pour corriger les vulnérabilités de sécurité détectées dans le code. Exprimé généralement en temps, il représente le coût de mise en conformité. Cette métrique aide à prioriser les actions de sécurisation du projet.';
COMMENT ON COLUMN ma_moulinette.mesures.software_quality_security_issues IS '[2024] Nombre d’issues de sécurité identifiées dans le modèle de qualité logiciel récent. Inclut les vulnérabilités pouvant compromettre le système. Une valeur élevée indique un niveau de risque important.';
COMMENT ON COLUMN ma_moulinette.mesures.software_quality_security_rating IS '[10] Note de sécurité du projet selon le modèle software quality, allant de A à E. Elle dépend du nombre et de la sévérité des vulnérabilités identifiées. Une note élevée indique un faible niveau de risque en matière de sécurité.';
COMMENT ON COLUMN ma_moulinette.mesures.software_quality_security_remediation_effort IS '[10] Effort total requis pour corriger les problèmes de sécurité selon le modèle software quality. Représente le coût global de remédiation des vulnérabilités. Permet d’évaluer l’investissement nécessaire pour sécuriser l’application.';

COMMENT ON COLUMN ma_moulinette.mesures.security_hotspots IS '[CORE] Nombre de Security Hotspots identifiés, c’est-à-dire des zones de code sensibles nécessitant une revue manuelle. Ces éléments ne sont pas forcément des vulnérabilités mais peuvent le devenir selon le contexte. Ils doivent être analysés par un développeur ou un expert sécurité.';
COMMENT ON COLUMN ma_moulinette.mesures.security_review_rating IS '[CORE] Note de revue des Security Hotspots, allant de A à E. Elle reflète la qualité et le niveau de complétude des analyses effectuées sur les zones sensibles. Une bonne note indique un processus de revue sécurité maîtrisé.';
COMMENT ON COLUMN ma_moulinette.mesures.security_hotspots_reviewed IS '[CORE] Pourcentage de Security Hotspots ayant été examinés et validés. Indique le niveau de couverture des revues de sécurité manuelles. Un taux élevé signifie que les zones sensibles ont été correctement analysées.';

COMMENT ON COLUMN ma_moulinette.mesures.maintainability_issue_severity IS '[OPTIONNEL] Pire sévérité des problèmes de maintenabilité sur le code global. Métrique apparue entre SonarQube 26.3.0 et 26.9.0, pas encore documentée/LTS par SonarSource — collectée via un appel séparé non bloquant.';
COMMENT ON COLUMN ma_moulinette.mesures.reliability_issue_severity IS '[OPTIONNEL] Pire sévérité des problèmes de fiabilité sur le code global. Métrique apparue entre SonarQube 26.3.0 et 26.9.0, pas encore documentée/LTS par SonarSource — collectée via un appel séparé non bloquant.';
COMMENT ON COLUMN ma_moulinette.mesures.security_issue_severity IS '[OPTIONNEL] Pire sévérité des problèmes de sécurité sur le code global. Métrique apparue entre SonarQube 26.3.0 et 26.9.0, pas encore documentée/LTS par SonarSource — collectée via un appel séparé non bloquant.';

COMMENT ON COLUMN ma_moulinette.mesures.mode_collecte IS '[MA-MOULINETTE] Type de collecte : REBUILD | COLLECTE | TRAITEMENT MANUEL | TRAITEMENT AUTOMATIQUE.';
COMMENT ON COLUMN ma_moulinette.mesures.utilisateur_collecte IS '[MA-MOULINETTE] Auteur de la collecte de données.';
COMMENT ON COLUMN ma_moulinette.mesures.date_enregistrement IS '[MA-MOULINETTE] date de l’événement.';

-- ============================================
-- TABLE no_sonar
-- ============================================

COMMENT ON TABLE ma_moulinette.no_sonar IS 'Table de collecte des no_sonar, suppress_warning, check_style:off et pmd';
COMMENT ON COLUMN ma_moulinette.no_sonar.id IS 'Identifiant unique pour chaque entrée NoSonar';
COMMENT ON COLUMN ma_moulinette.no_sonar.maven_key IS 'Clé Maven du projet';
COMMENT ON COLUMN ma_moulinette.no_sonar.rule IS 'Règle appliquée';
COMMENT ON COLUMN ma_moulinette.no_sonar.component IS 'Composant auquel la règle est appliquée';
COMMENT ON COLUMN ma_moulinette.no_sonar.line IS 'Ligne où la règle est appliquée';
COMMENT ON COLUMN ma_moulinette.no_sonar.mode_collecte IS 'Mode de collecte : collecte, traitement manuel ou traitement automatique';
COMMENT ON COLUMN ma_moulinette.no_sonar.utilisateur_collecte IS 'Compte de l’utilisateur qui a réalisé la collecte';
COMMENT ON COLUMN ma_moulinette.no_sonar.date_enregistrement IS 'Date d’enregistrement de l’entrée NoSonar';

-- ============================================
-- TABLE owasp
-- ============================================

COMMENT ON TABLE ma_moulinette.owasp IS 'Table de collecte des violations OWASP TOP 10.';
COMMENT ON COLUMN ma_moulinette.owasp.id IS 'Clé unique pour les enregistrements de la table';
COMMENT ON COLUMN ma_moulinette.owasp.maven_key IS 'Clé unique du projet';
COMMENT ON COLUMN ma_moulinette.owasp.version IS 'Version du projet';
COMMENT ON COLUMN ma_moulinette.owasp.date_version IS 'Date de publication du projet';
COMMENT ON COLUMN ma_moulinette.owasp.effort_total IS 'Effort total pour corriger les anomalies';
COMMENT ON COLUMN ma_moulinette.owasp.categories IS 'Compteurs par catégorie A1..A10 (JSON, sparse) : total/blocker/critical/major/minor/info/source (core|findsecbugs|mixed) — cf. OwaspRuleClassifierService::classify().';
COMMENT ON COLUMN ma_moulinette.owasp.module_frontend IS 'Nombre de vulnérabilités OWASP classées module frontend.';
COMMENT ON COLUMN ma_moulinette.owasp.module_backend IS 'Nombre de vulnérabilités OWASP classées module backend.';
COMMENT ON COLUMN ma_moulinette.owasp.module_autre IS 'Nombre de vulnérabilités OWASP classées module autre (ou non classées).';
COMMENT ON COLUMN ma_moulinette.owasp.mode_collecte IS 'Mode de collecte : collecte, traitement manuel ou traitement automatique';
COMMENT ON COLUMN ma_moulinette.owasp.utilisateur_collecte IS 'Compte de l’utilisateur qui a réalisé la collecte';
COMMENT ON COLUMN ma_moulinette.owasp.date_enregistrement IS 'Date d’enregistrement des données';

-- ============================================
-- TABLE owasp_details
-- ============================================

COMMENT ON TABLE ma_moulinette.owasp_details IS 'Détail individuel de chaque vulnérabilité OWASP classée — snapshot courant, réécrit en entier à chaque collecte, une ligne par (maven_key, referential_owasp, issue).';
COMMENT ON COLUMN ma_moulinette.owasp_details.id IS 'Identifiant unique auto-incrémenté.';
COMMENT ON COLUMN ma_moulinette.owasp_details.maven_key IS 'Clé Maven du projet.';
COMMENT ON COLUMN ma_moulinette.owasp_details.referential_owasp IS 'Référentiel version (2017, 2021).';
COMMENT ON COLUMN ma_moulinette.owasp_details.version IS 'Version du projet.';
COMMENT ON COLUMN ma_moulinette.owasp_details.date_version IS 'Date de publication du projet.';
COMMENT ON COLUMN ma_moulinette.owasp_details.rule_key IS 'Règle SonarQube ou FindSecBugs à l’origine de la vulnérabilité.';
COMMENT ON COLUMN ma_moulinette.owasp_details.categories IS 'Catégories A1..A10 du référentiel concernées par cette règle, concaténées (ex. "A4, A5").';
COMMENT ON COLUMN ma_moulinette.owasp_details.severity IS 'Sévérité SonarQube (BLOCKER, CRITICAL, MAJOR, MINOR, INFO).';
COMMENT ON COLUMN ma_moulinette.owasp_details.source IS 'Origine de la règle : core (SonarSource) ou findsecbugs.';
COMMENT ON COLUMN ma_moulinette.owasp_details.module IS 'Module du fichier concerné : frontend, backend, autre ou inconnu.';
COMMENT ON COLUMN ma_moulinette.owasp_details.file_path IS 'Chemin du fichier concerné (clé Maven du projet retirée).';
COMMENT ON COLUMN ma_moulinette.owasp_details.line IS 'Ligne du fichier où se situe la vulnérabilité (absente pour certaines règles au niveau fichier/architecture).';
COMMENT ON COLUMN ma_moulinette.owasp_details.message IS 'Message descriptif de la vulnérabilité.';
COMMENT ON COLUMN ma_moulinette.owasp_details.mode_collecte IS 'Mode de collecte : collecte, traitement manuel ou traitement automatique.';
COMMENT ON COLUMN ma_moulinette.owasp_details.utilisateur_collecte IS 'Compte de l’utilisateur qui a réalisé la collecte.';
COMMENT ON COLUMN ma_moulinette.owasp_details.date_enregistrement IS 'Date d’enregistrement de la ligne.';

-- ============================================
-- TABLE portefeuille
-- ============================================

COMMENT ON TABLE ma_moulinette.portefeuille IS 'Table des portefeuilles de projets. ';
COMMENT ON COLUMN ma_moulinette.portefeuille.id IS 'Identifiant unique pour chaque portefeuille';
COMMENT ON COLUMN ma_moulinette.portefeuille.portefeuille IS 'Nom unique du portefeuille';
COMMENT ON COLUMN ma_moulinette.portefeuille.groupe_fonctionnel IS 'Nom du groupe fonctionnel associé au portefeuille';
COMMENT ON COLUMN ma_moulinette.portefeuille.liste IS 'Liste des éléments du portefeuille';
COMMENT ON COLUMN ma_moulinette.portefeuille.date_modification IS 'Date de la dernière modification du portefeuille';
COMMENT ON COLUMN ma_moulinette.portefeuille.date_enregistrement IS 'Date d’enregistrement du portefeuille';

-- ============================================
-- TABLE properties
-- ============================================

COMMENT ON TABLE ma_moulinette.properties IS 'Table des propriétés de l''application.';
COMMENT ON COLUMN ma_moulinette.properties.id IS 'Identifiant unique pour la table de propriétés';
COMMENT ON COLUMN ma_moulinette.properties.type IS 'Type de propriété, par défaut properties';
COMMENT ON COLUMN ma_moulinette.properties.projet_bd IS 'Identifiant du projet dans la base de données';
COMMENT ON COLUMN ma_moulinette.properties.projet_sonar IS 'Identifiant du projet dans Sonar';
COMMENT ON COLUMN ma_moulinette.properties.profil_bd IS 'Identifiant du profil dans la base de données';
COMMENT ON COLUMN ma_moulinette.properties.profil_sonar IS 'Identifiant du profil dans Sonar';
COMMENT ON COLUMN ma_moulinette.properties.date_creation IS 'Date de création de la propriété';
COMMENT ON COLUMN ma_moulinette.properties.date_modification_projet IS 'Date de la dernière modification du projet';
COMMENT ON COLUMN ma_moulinette.properties.date_modification_profil IS 'Date de la dernière modification du profil';

-- ============================================
-- TABLE rci
-- ============================================

COMMENT ON TABLE ma_moulinette.rci IS 'RCI (Risk Criticality Index, plugin sonar-rci porté en PHP) : mesure globale et détail par module (frontend/backend/autre/inconnu) — snapshot courant, une ligne par maven_key.';
COMMENT ON COLUMN ma_moulinette.rci.id IS 'Identifiant unique auto-incrémenté.';
COMMENT ON COLUMN ma_moulinette.rci.maven_key IS 'Clé unique du projet SonarQube.';
COMMENT ON COLUMN ma_moulinette.rci.ncloc IS 'Ncloc global de l''application.';
COMMENT ON COLUMN ma_moulinette.rci.weight IS 'Poids global pondéré des anomalies de l''application (blocker×10, critical×5, major×3, minor×1, info×0).';
COMMENT ON COLUMN ma_moulinette.rci.indicator IS 'RCI global de l''application : 100 - (weight / ncloc) * 100, borné à 0. Null si vide.';
COMMENT ON COLUMN ma_moulinette.rci.rating IS 'Note A-E dérivée de indicator. Null si vide.';
COMMENT ON COLUMN ma_moulinette.rci.frontend_ncloc IS 'Ncloc du module frontend (classification par mots-clés module.frontend).';
COMMENT ON COLUMN ma_moulinette.rci.frontend_weight IS 'Poids pondéré des anomalies du module frontend (blocker×10, critical×5, major×3, minor×1, info×0).';
COMMENT ON COLUMN ma_moulinette.rci.frontend_indicator IS 'RCI du module frontend : 100 - (frontend_weight / frontend_ncloc) * 100, borné à 0. Null si module vide.';
COMMENT ON COLUMN ma_moulinette.rci.frontend_rating IS 'Note A-E dérivée de frontend_indicator. Null si module vide.';
COMMENT ON COLUMN ma_moulinette.rci.backend_ncloc IS 'Ncloc du module backend (classification par mots-clés module.backend).';
COMMENT ON COLUMN ma_moulinette.rci.backend_weight IS 'Poids pondéré des anomalies du module backend.';
COMMENT ON COLUMN ma_moulinette.rci.backend_indicator IS 'RCI du module backend. Null si module vide.';
COMMENT ON COLUMN ma_moulinette.rci.backend_rating IS 'Note A-E dérivée de backend_indicator. Null si module vide.';
COMMENT ON COLUMN ma_moulinette.rci.autre_ncloc IS 'Ncloc du module autre (classification par mots-clés module.autre).';
COMMENT ON COLUMN ma_moulinette.rci.autre_weight IS 'Poids pondéré des anomalies du module autre.';
COMMENT ON COLUMN ma_moulinette.rci.autre_indicator IS 'RCI du module autre. Null si module vide.';
COMMENT ON COLUMN ma_moulinette.rci.autre_rating IS 'Note A-E dérivée de autre_indicator. Null si module vide.';
COMMENT ON COLUMN ma_moulinette.rci.inconnu_ncloc IS 'Ncloc des fichiers non classés (ni frontend, ni backend, ni autre).';
COMMENT ON COLUMN ma_moulinette.rci.inconnu_weight IS 'Poids pondéré des anomalies des fichiers non classés.';
COMMENT ON COLUMN ma_moulinette.rci.inconnu_indicator IS 'RCI des fichiers non classés. Null si aucun fichier non classé.';
COMMENT ON COLUMN ma_moulinette.rci.inconnu_rating IS 'Note A-E dérivée de inconnu_indicator. Null si aucun fichier non classé.';
COMMENT ON COLUMN ma_moulinette.rci.mode_collecte IS 'Type de collecte : REBUILD | COLLECTE | TRAITEMENT MANUEL | TRAITEMENT AUTOMATIQUE.';
COMMENT ON COLUMN ma_moulinette.rci.utilisateur_collecte IS 'Compte de l''utilisateur qui a réalisé la collecte.';
COMMENT ON COLUMN ma_moulinette.rci.date_enregistrement IS 'Date d''enregistrement de la ligne.';

-- ============================================
-- TABLE eco_conception
-- ============================================

COMMENT ON TABLE ma_moulinette.eco_conception IS 'Empreinte Écologique (plugins SonarQube Creedengo creedengo-java/javascript/php/python, activable via CREEDENGO_ENABLED) — snapshot courant, une ligne par maven_key.';
COMMENT ON COLUMN ma_moulinette.eco_conception.id IS 'Identifiant unique auto-incrémenté.';
COMMENT ON COLUMN ma_moulinette.eco_conception.maven_key IS 'Clé unique du projet SonarQube.';
COMMENT ON COLUMN ma_moulinette.eco_conception.eco_anomalies IS 'Nombre d''anomalies éco-conception (OPEN), tous langages Creedengo confondus. Null si le plugin est désactivé ou jamais collecté.';
COMMENT ON COLUMN ma_moulinette.eco_conception.eco_dette_minute IS 'Dette estimée en minutes (effortTotal SonarQube), tous langages confondus. Null dans les mêmes conditions.';
COMMENT ON COLUMN ma_moulinette.eco_conception.eco_rating IS 'Note A-E dérivée du ratio eco_dette_minute / (ncloc * 30), seuils SQALE 5/10/20/50%. Null dans les mêmes conditions.';
COMMENT ON COLUMN ma_moulinette.eco_conception.eco_java_anomalies IS 'Nombre d''anomalies éco-conception (OPEN) détectées par les règles creedengo-java. Null si le langage est absent du projet ou le plugin désactivé.';
COMMENT ON COLUMN ma_moulinette.eco_conception.eco_java_dette_minute IS 'Dette estimée en minutes pour le langage Java. Null dans les mêmes conditions.';
COMMENT ON COLUMN ma_moulinette.eco_conception.eco_java_rating IS 'Note A-E pour le langage Java. Null dans les mêmes conditions.';
COMMENT ON COLUMN ma_moulinette.eco_conception.eco_javascript_anomalies IS 'Nombre d''anomalies éco-conception (OPEN) détectées par les règles creedengo-javascript. Null si le langage est absent du projet ou le plugin désactivé.';
COMMENT ON COLUMN ma_moulinette.eco_conception.eco_javascript_dette_minute IS 'Dette estimée en minutes pour le langage JavaScript. Null dans les mêmes conditions.';
COMMENT ON COLUMN ma_moulinette.eco_conception.eco_javascript_rating IS 'Note A-E pour le langage JavaScript. Null dans les mêmes conditions.';
COMMENT ON COLUMN ma_moulinette.eco_conception.eco_php_anomalies IS 'Nombre d''anomalies éco-conception (OPEN) détectées par les règles creedengo-php. Null si le langage est absent du projet ou le plugin désactivé.';
COMMENT ON COLUMN ma_moulinette.eco_conception.eco_php_dette_minute IS 'Dette estimée en minutes pour le langage PHP. Null dans les mêmes conditions.';
COMMENT ON COLUMN ma_moulinette.eco_conception.eco_php_rating IS 'Note A-E pour le langage PHP. Null dans les mêmes conditions.';
COMMENT ON COLUMN ma_moulinette.eco_conception.eco_python_anomalies IS 'Nombre d''anomalies éco-conception (OPEN) détectées par les règles creedengo-python. Null si le langage est absent du projet ou le plugin désactivé.';
COMMENT ON COLUMN ma_moulinette.eco_conception.eco_python_dette_minute IS 'Dette estimée en minutes pour le langage Python. Null dans les mêmes conditions.';
COMMENT ON COLUMN ma_moulinette.eco_conception.eco_python_rating IS 'Note A-E pour le langage Python. Null dans les mêmes conditions.';
COMMENT ON COLUMN ma_moulinette.eco_conception.mode_collecte IS 'Type de collecte : REBUILD | COLLECTE | TRAITEMENT MANUEL | TRAITEMENT AUTOMATIQUE.';
COMMENT ON COLUMN ma_moulinette.eco_conception.utilisateur_collecte IS 'Compte de l''utilisateur qui a réalisé la collecte.';
COMMENT ON COLUMN ma_moulinette.eco_conception.date_enregistrement IS 'Date d''enregistrement de la ligne.';

-- ============================================
-- TABLE accessibility
-- ============================================

COMMENT ON TABLE ma_moulinette.accessibility IS 'Accessibilité (tag SonarQube accessibility, css/web/javascript/typescript) — snapshot courant, une ligne par maven_key.';
COMMENT ON COLUMN ma_moulinette.accessibility.id IS 'Identifiant unique auto-incrémenté.';
COMMENT ON COLUMN ma_moulinette.accessibility.maven_key IS 'Clé unique du projet SonarQube.';
COMMENT ON COLUMN ma_moulinette.accessibility.accessibility_anomalies IS 'Nombre d''anomalies accessibilité (OPEN, tag SonarQube accessibility), tous langages confondus.';
COMMENT ON COLUMN ma_moulinette.accessibility.accessibility_dette_minute IS 'Dette estimée en minutes (effortTotal SonarQube), tous langages confondus.';
COMMENT ON COLUMN ma_moulinette.accessibility.accessibility_rating IS 'Note A-E dérivée du ratio accessibility_dette_minute / (ncloc * 30), seuils SQALE 5/10/20/50%.';
COMMENT ON COLUMN ma_moulinette.accessibility.accessibility_css_anomalies IS 'Nombre d''anomalies accessibilité (OPEN) pour le langage CSS. Null si le langage est absent du projet.';
COMMENT ON COLUMN ma_moulinette.accessibility.accessibility_css_dette_minute IS 'Dette estimée en minutes pour le langage CSS. Null dans les mêmes conditions.';
COMMENT ON COLUMN ma_moulinette.accessibility.accessibility_css_rating IS 'Note A-E pour le langage CSS. Null dans les mêmes conditions.';
COMMENT ON COLUMN ma_moulinette.accessibility.accessibility_web_anomalies IS 'Nombre d''anomalies accessibilité (OPEN) pour le langage Web (HTML). Null si le langage est absent du projet.';
COMMENT ON COLUMN ma_moulinette.accessibility.accessibility_web_dette_minute IS 'Dette estimée en minutes pour le langage Web (HTML). Null dans les mêmes conditions.';
COMMENT ON COLUMN ma_moulinette.accessibility.accessibility_web_rating IS 'Note A-E pour le langage Web (HTML). Null dans les mêmes conditions.';
COMMENT ON COLUMN ma_moulinette.accessibility.accessibility_javascript_anomalies IS 'Nombre d''anomalies accessibilité (OPEN) pour le langage JavaScript. Null si le langage est absent du projet.';
COMMENT ON COLUMN ma_moulinette.accessibility.accessibility_javascript_dette_minute IS 'Dette estimée en minutes pour le langage JavaScript. Null dans les mêmes conditions.';
COMMENT ON COLUMN ma_moulinette.accessibility.accessibility_javascript_rating IS 'Note A-E pour le langage JavaScript. Null dans les mêmes conditions.';
COMMENT ON COLUMN ma_moulinette.accessibility.accessibility_typescript_anomalies IS 'Nombre d''anomalies accessibilité (OPEN) pour le langage TypeScript. Null si le langage est absent du projet.';
COMMENT ON COLUMN ma_moulinette.accessibility.accessibility_typescript_dette_minute IS 'Dette estimée en minutes pour le langage TypeScript. Null dans les mêmes conditions.';
COMMENT ON COLUMN ma_moulinette.accessibility.accessibility_typescript_rating IS 'Note A-E pour le langage TypeScript. Null dans les mêmes conditions.';
COMMENT ON COLUMN ma_moulinette.accessibility.mode_collecte IS 'Type de collecte : REBUILD | COLLECTE | TRAITEMENT MANUEL | TRAITEMENT AUTOMATIQUE.';
COMMENT ON COLUMN ma_moulinette.accessibility.utilisateur_collecte IS 'Compte de l''utilisateur qui a réalisé la collecte.';
COMMENT ON COLUMN ma_moulinette.accessibility.date_enregistrement IS 'Date d''enregistrement de la ligne.';

-- ============================================
-- TABLE repartition_temp
-- ============================================

COMMENT ON TABLE ma_moulinette.repartition_temp IS 'Table temporaire des violations par applications';
COMMENT ON COLUMN ma_moulinette.repartition_temp.id IS 'Identifiant unique pour chaque propriété';
COMMENT ON COLUMN ma_moulinette.repartition_temp.maven_key IS 'Clé identification du projet';
COMMENT ON COLUMN ma_moulinette.repartition_temp.type IS 'Catégorie : BUG, VULNERABILITY ou CODE_SMELL';
COMMENT ON COLUMN ma_moulinette.repartition_temp.severity IS 'Niveau de sévérité de l’anomalie';
COMMENT ON COLUMN ma_moulinette.repartition_temp.setup IS 'Timestamp en milliseconde unique pour chaque analyse';

-- ============================================
-- TABLE repartition
-- ============================================

COMMENT ON TABLE ma_moulinette.repartition IS 'Table des données calculées par application.';
COMMENT ON COLUMN ma_moulinette.repartition.id IS 'ID unique pour chaque répartition';
COMMENT ON COLUMN ma_moulinette.repartition.maven_key IS 'Clé identification du projet';
COMMENT ON COLUMN ma_moulinette.repartition.name IS 'Nom de l’application';
COMMENT ON COLUMN ma_moulinette.repartition.bug_blocker IS 'Nombre de bug bloquant';
COMMENT ON COLUMN ma_moulinette.repartition.bug_critical IS 'Nombre de bug critique';
COMMENT ON COLUMN ma_moulinette.repartition.bug_major IS 'Nombre de bug majeur';
COMMENT ON COLUMN ma_moulinette.repartition.bug_minor IS 'Nombre de bug mineur';
COMMENT ON COLUMN ma_moulinette.repartition.bug_info IS 'Nombre de bug info';
COMMENT ON COLUMN ma_moulinette.repartition.vulnerability_blocker IS 'Nombre de vulnérabilité bloquante';
COMMENT ON COLUMN ma_moulinette.repartition.vulnerability_critical IS 'Nombre de vulnérabilité critique';
COMMENT ON COLUMN ma_moulinette.repartition.vulnerability_major IS 'Nombre de vulnérabilité majeure';
COMMENT ON COLUMN ma_moulinette.repartition.vulnerability_minor IS 'Nombre de vulnérabilité mineure';
COMMENT ON COLUMN ma_moulinette.repartition.vulnerability_info IS 'Nombre de vulnérabilité en info';
COMMENT ON COLUMN ma_moulinette.repartition.code_smell_blocker IS 'Nombre de mauvaise pratique bloquante';
COMMENT ON COLUMN ma_moulinette.repartition.code_smell_critical IS 'Nombre de mauvaise pratique critique';
COMMENT ON COLUMN ma_moulinette.repartition.code_smell_major IS 'Nombre de mauvaise pratique majeure';
COMMENT ON COLUMN ma_moulinette.repartition.code_smell_minor IS 'Nombre de mauvaise pratique mineure';
COMMENT ON COLUMN ma_moulinette.repartition.code_smell_info IS 'Nombre de mauvaise pratique en info';
COMMENT ON COLUMN ma_moulinette.repartition.frontend IS 'Répartition des anomalies (frontend)';
COMMENT ON COLUMN ma_moulinette.repartition.backend IS 'Répartition des anomalies (backend)';
COMMENT ON COLUMN ma_moulinette.repartition.autre IS 'Répartition des anomalies (autre)';
COMMENT ON COLUMN ma_moulinette.repartition.inconnu IS 'Répartition des anomalies (inconnu)';
COMMENT ON COLUMN ma_moulinette.repartition.frontend_bug_blocker IS 'Nombre de bug bloquant (frontend)';
COMMENT ON COLUMN ma_moulinette.repartition.frontend_bug_critical IS 'Nombre de bug critique (frontend)';
COMMENT ON COLUMN ma_moulinette.repartition.frontend_bug_major IS 'Nombre de bug majeur (frontend)';
COMMENT ON COLUMN ma_moulinette.repartition.frontend_bug_minor IS 'Nombre de bug mineur (frontend)';
COMMENT ON COLUMN ma_moulinette.repartition.frontend_bug_info IS 'Nombre de bug informatif (frontend)';
COMMENT ON COLUMN ma_moulinette.repartition.frontend_vulnerability_blocker IS 'Nombre de vulnérabilité bloquante (frontend)';
COMMENT ON COLUMN ma_moulinette.repartition.frontend_vulnerability_critical IS 'Nombre de vulnérabilité critique (frontend)';
COMMENT ON COLUMN ma_moulinette.repartition.frontend_vulnerability_major IS 'Nombre de vulnérabilité majeure (frontend)';
COMMENT ON COLUMN ma_moulinette.repartition.frontend_vulnerability_minor IS 'Nombre de vulnérabilité mineure (frontend)';
COMMENT ON COLUMN ma_moulinette.repartition.frontend_vulnerability_info IS 'Nombre de vulnérabilité informative (frontend)';
COMMENT ON COLUMN ma_moulinette.repartition.frontend_code_smell_blocker IS 'Nombre de code smell bloquant (frontend)';
COMMENT ON COLUMN ma_moulinette.repartition.frontend_code_smell_critical IS 'Nombre de code smell critique (frontend)';
COMMENT ON COLUMN ma_moulinette.repartition.frontend_code_smell_major IS 'Nombre de code smell majeur (frontend)';
COMMENT ON COLUMN ma_moulinette.repartition.frontend_code_smell_minor IS 'Nombre de code smell mineur (frontend)';
COMMENT ON COLUMN ma_moulinette.repartition.frontend_code_smell_info IS 'Nombre de code smell informatif (frontend)';
COMMENT ON COLUMN ma_moulinette.repartition.backend_bug_blocker IS 'Nombre de bug bloquant (backend)';
COMMENT ON COLUMN ma_moulinette.repartition.backend_bug_critical IS 'Nombre de bug critique (backend)';
COMMENT ON COLUMN ma_moulinette.repartition.backend_bug_major IS 'Nombre de bug majeur (backend)';
COMMENT ON COLUMN ma_moulinette.repartition.backend_bug_minor IS 'Nombre de bug mineur (backend)';
COMMENT ON COLUMN ma_moulinette.repartition.backend_bug_info IS 'Nombre de bug informatif (backend)';
COMMENT ON COLUMN ma_moulinette.repartition.backend_vulnerability_blocker IS 'Nombre de vulnérabilité bloquante (backend)';
COMMENT ON COLUMN ma_moulinette.repartition.backend_vulnerability_critical IS 'Nombre de vulnérabilité critique (backend)';
COMMENT ON COLUMN ma_moulinette.repartition.backend_vulnerability_major IS 'Nombre de vulnérabilité majeure (backend)';
COMMENT ON COLUMN ma_moulinette.repartition.backend_vulnerability_minor IS 'Nombre de vulnérabilité mineure (backend)';
COMMENT ON COLUMN ma_moulinette.repartition.backend_vulnerability_info IS 'Nombre de vulnérabilité informative (backend)';
COMMENT ON COLUMN ma_moulinette.repartition.backend_code_smell_blocker IS 'Nombre de code smell bloquant (backend)';
COMMENT ON COLUMN ma_moulinette.repartition.backend_code_smell_critical IS 'Nombre de code smell critique (backend)';
COMMENT ON COLUMN ma_moulinette.repartition.backend_code_smell_major IS 'Nombre de code smell majeur (backend)';
COMMENT ON COLUMN ma_moulinette.repartition.backend_code_smell_minor IS 'Nombre de code smell mineur (backend)';
COMMENT ON COLUMN ma_moulinette.repartition.backend_code_smell_info IS 'Nombre de code smell informatif (backend)';
COMMENT ON COLUMN ma_moulinette.repartition.autre_bug_blocker IS 'Nombre de bug bloquant (autre)';
COMMENT ON COLUMN ma_moulinette.repartition.autre_bug_critical IS 'Nombre de bug critique (autre)';
COMMENT ON COLUMN ma_moulinette.repartition.autre_bug_major IS 'Nombre de bug majeur (autre)';
COMMENT ON COLUMN ma_moulinette.repartition.autre_bug_minor IS 'Nombre de bug mineur (autre)';
COMMENT ON COLUMN ma_moulinette.repartition.autre_bug_info IS 'Nombre de bug informatif (autre)';
COMMENT ON COLUMN ma_moulinette.repartition.autre_vulnerability_blocker IS 'Nombre de vulnérabilité bloquante (autre)';
COMMENT ON COLUMN ma_moulinette.repartition.autre_vulnerability_critical IS 'Nombre de vulnérabilité critique (autre)';
COMMENT ON COLUMN ma_moulinette.repartition.autre_vulnerability_major IS 'Nombre de vulnérabilité majeure (autre)';
COMMENT ON COLUMN ma_moulinette.repartition.autre_vulnerability_minor IS 'Nombre de vulnérabilité mineure (autre)';
COMMENT ON COLUMN ma_moulinette.repartition.autre_vulnerability_info IS 'Nombre de vulnérabilité informative (autre)';
COMMENT ON COLUMN ma_moulinette.repartition.autre_code_smell_blocker IS 'Nombre de code smell bloquant (autre)';
COMMENT ON COLUMN ma_moulinette.repartition.autre_code_smell_critical IS 'Nombre de code smell critique (autre)';
COMMENT ON COLUMN ma_moulinette.repartition.autre_code_smell_major IS 'Nombre de code smell majeur (autre)';
COMMENT ON COLUMN ma_moulinette.repartition.autre_code_smell_minor IS 'Nombre de code smell mineur (autre)';
COMMENT ON COLUMN ma_moulinette.repartition.autre_code_smell_info IS 'Nombre de code smell informatif (autre)';
COMMENT ON COLUMN ma_moulinette.repartition.inconnu_bug_blocker IS 'Nombre de bug bloquant (inconnu)';
COMMENT ON COLUMN ma_moulinette.repartition.inconnu_bug_critical IS 'Nombre de bug critique (inconnu)';
COMMENT ON COLUMN ma_moulinette.repartition.inconnu_bug_major IS 'Nombre de bug majeur (inconnu)';
COMMENT ON COLUMN ma_moulinette.repartition.inconnu_bug_minor IS 'Nombre de bug mineur (inconnu)';
COMMENT ON COLUMN ma_moulinette.repartition.inconnu_bug_info IS 'Nombre de bug informatif (inconnu)';
COMMENT ON COLUMN ma_moulinette.repartition.inconnu_vulnerability_blocker IS 'Nombre de vulnérabilité bloquante (inconnu)';
COMMENT ON COLUMN ma_moulinette.repartition.inconnu_vulnerability_critical IS 'Nombre de vulnérabilité critique (inconnu)';
COMMENT ON COLUMN ma_moulinette.repartition.inconnu_vulnerability_major IS 'Nombre de vulnérabilité majeure (inconnu)';
COMMENT ON COLUMN ma_moulinette.repartition.inconnu_vulnerability_minor IS 'Nombre de vulnérabilité mineure (inconnu)';
COMMENT ON COLUMN ma_moulinette.repartition.inconnu_vulnerability_info IS 'Nombre de vulnérabilité informative (inconnu)';
COMMENT ON COLUMN ma_moulinette.repartition.inconnu_code_smell_blocker IS 'Nombre de code smell bloquant (inconnu)';
COMMENT ON COLUMN ma_moulinette.repartition.inconnu_code_smell_critical IS 'Nombre de code smell critique (inconnu)';
COMMENT ON COLUMN ma_moulinette.repartition.inconnu_code_smell_major IS 'Nombre de code smell majeur (inconnu)';
COMMENT ON COLUMN ma_moulinette.repartition.inconnu_code_smell_minor IS 'Nombre de code smell mineur (inconnu)';
COMMENT ON COLUMN ma_moulinette.repartition.inconnu_code_smell_info IS 'Nombre de code smell informatif (inconnu)';
COMMENT ON COLUMN ma_moulinette.repartition.setup IS 'Timestamp en milliseconde unique pour chaque analyse';
COMMENT ON COLUMN ma_moulinette.repartition.control IS 'Indique l’état d’avancement du process';
COMMENT ON COLUMN ma_moulinette.repartition.mode_collecte IS 'Mode de collecte : collecte, traitement manuel ou traitement automatique';
COMMENT ON COLUMN ma_moulinette.repartition.utilisateur_collecte IS 'Compte de l’utilisateur qui a réalisé la collecte';
COMMENT ON COLUMN ma_moulinette.repartition.date_enregistrement IS 'Date d’enregistrement de la répartition dans le système';

-- ============================================
-- TABLE todo
-- ============================================

COMMENT ON TABLE ma_moulinette.todo IS 'Table de collecte des todos.';
COMMENT ON COLUMN ma_moulinette.todo.id IS 'ID unique pour chaque Todo';
COMMENT ON COLUMN ma_moulinette.todo.maven_key IS 'Clé Maven du projet';
COMMENT ON COLUMN ma_moulinette.todo.rule IS 'Règle appliquée au Todo';
COMMENT ON COLUMN ma_moulinette.todo.component IS 'Détails du composant concerné par le Todo';
COMMENT ON COLUMN ma_moulinette.todo.line IS 'Numéro de ligne du code associée au Todo';
COMMENT ON COLUMN ma_moulinette.todo.mode_collecte IS 'Mode de collecte : collecte, traitement manuel ou traitement automatique';
COMMENT ON COLUMN ma_moulinette.todo.utilisateur_collecte IS 'Compte de l’utilisateur qui a réalisé la collecte';
COMMENT ON COLUMN ma_moulinette.todo.date_enregistrement IS 'Date d’enregistrement du Todo';

-- ============================================
-- TABLE utilisateur
-- ============================================

COMMENT ON TABLE ma_moulinette.utilisateur IS 'Table des utilisateurs.';
COMMENT ON COLUMN ma_moulinette.utilisateur.id IS 'Clé unique de la table';
COMMENT ON COLUMN ma_moulinette.utilisateur.prenom IS 'Prénom de l’utilisateur';
COMMENT ON COLUMN ma_moulinette.utilisateur.nom IS 'Nom de l’utilisateur';
COMMENT ON COLUMN ma_moulinette.utilisateur.avatar IS 'Avatar de l’utilisateur';
COMMENT ON COLUMN ma_moulinette.utilisateur.courriel IS 'Courriel, clé unique';
COMMENT ON COLUMN ma_moulinette.utilisateur.roles IS 'Liste des rôles';
COMMENT ON COLUMN ma_moulinette.utilisateur.groupe_utilisateur IS 'Groupe des utilisateurs.';
COMMENT ON COLUMN ma_moulinette.utilisateur.groupe_id IS 'Identification unique du groupe utilisateur';
COMMENT ON COLUMN ma_moulinette.utilisateur.password IS 'Mot de passe de l’utilisateur';
COMMENT ON COLUMN ma_moulinette.utilisateur.actif IS 'L’utilisateur est désactivé';
COMMENT ON COLUMN ma_moulinette.utilisateur.liste_groupe_fonctionnel IS 'Liste des groupes fonctionnels auxquels l’utilisateur appartient';
COMMENT ON COLUMN ma_moulinette.utilisateur.preference IS 'Préférences de l’utilisateur';
COMMENT ON COLUMN ma_moulinette.utilisateur.reset_password IS 'Indicateur de réinitialisation du mot de passe';
COMMENT ON COLUMN ma_moulinette.utilisateur.reset_password_count IS 'Nombre de tentative avant blocage';
COMMENT ON COLUMN ma_moulinette.utilisateur.totp_secret IS 'Secret TOTP (base32), présent seulement si le MFA est activé par l’utilisateur.';
COMMENT ON COLUMN ma_moulinette.utilisateur.totp_enabled IS 'MFA (TOTP) activé par l’utilisateur - non obligatoire.';
COMMENT ON COLUMN ma_moulinette.utilisateur.mfa_reenrollment_required IS 'Un gestionnaire a révoqué le MFA (téléphone perdu) : ré-enrôlement (nouveau QR code) obligatoire à la prochaine connexion.';
COMMENT ON COLUMN ma_moulinette.utilisateur.last_activity_at IS 'Dernière connexion.';
COMMENT ON COLUMN ma_moulinette.utilisateur.date_modification IS 'Date de modification';
COMMENT ON COLUMN ma_moulinette.utilisateur.date_enregistrement IS 'Date de création';

-- ============================================
-- TABLE user_role_log
-- ============================================

COMMENT ON TABLE ma_moulinette.user_role_log IS 'Journal d''activité des changements sur les rôles sensibles.';
COMMENT ON COLUMN ma_moulinette.user_role_log.old_roles IS 'Rôles anciens de l’utilisateur';
COMMENT ON COLUMN ma_moulinette.user_role_log.new_roles IS 'Nouveaux rôles de l’utilisateur';
COMMENT ON COLUMN ma_moulinette.user_role_log.old_active IS 'Ancien statut actif de l’utilisateur';
COMMENT ON COLUMN ma_moulinette.user_role_log.new_active IS 'Nouveau statut actif de l’utilisateur';
COMMENT ON COLUMN ma_moulinette.user_role_log.alerts IS 'Alertes associées au log';
COMMENT ON COLUMN ma_moulinette.user_role_log.created_at IS 'Date de création du log';

-- ===============================================
-- Table dc_cve
-- ===============================================
COMMENT ON TABLE  ma_moulinette.dc_cve IS 'Référentiel global des CVE détectées - 1 row par CVE unique.';
COMMENT ON COLUMN ma_moulinette.dc_cve.cve_id IS 'Identifiant CVE (CVE-YYYY-NNNNN ou autre format).';
COMMENT ON COLUMN ma_moulinette.dc_cve.cwes IS 'Array JSON des CWE (ex: ["CWE-400", "CWE-770"]).';
COMMENT ON COLUMN ma_moulinette.dc_cve.last_seen_at IS 'Mis a jour a chaque nouveau scan ou cette CVE apparaît.';

COMMENT ON TABLE  ma_moulinette.dc_dependency IS 'Référentiel global des dépendances scannées - 1 row par version unique d''artefact (sha1).';
COMMENT ON COLUMN ma_moulinette.dc_dependency.sha1 IS 'Cle naturelle (sha1 du fichier). Le meme .jar partage le meme sha1 entre projets.';
COMMENT ON COLUMN ma_moulinette.dc_dependency.pkg_coordinates IS 'Coordonnées Package URL (purl) extraites de packages[].id.';

-- ===============================================
-- Table dc_finding
-- ===============================================

COMMENT ON TABLE  ma_moulinette.dc_finding IS 'Jointure ternaire scan x dependency x cve. Snapshot severity/cvss au moment du scan.';
COMMENT ON COLUMN ma_moulinette.dc_finding.severity_at_scan IS 'Snapshot - permet de tracer si NVD requalifie une CVE plus tard.';

-- ===============================================
-- Table dc_processing_queue
-- ===============================================

COMMENT ON TABLE ma_moulinette.dc_processing_queue IS 'Queue d''ingestion des rapports OWASP DependencyCheck postes par les CI GitLab.';
COMMENT ON COLUMN ma_moulinette.dc_processing_queue.ulid IS 'Identifiant public renvoyé au client (ULID Crockford base32).';
COMMENT ON COLUMN ma_moulinette.dc_processing_queue.payload_gz IS 'JSON DependencyCheck compresse (gzip niveau 6) - TOAST gere par PG.';
COMMENT ON COLUMN ma_moulinette.dc_processing_queue.payload_sha256 IS 'sha256 du JSON décompressé - cle d''idempotence.';
COMMENT ON COLUMN ma_moulinette.dc_processing_queue.status IS 'queued | processing | done | failed';

-- ===============================================
-- Table dc_scan
-- ===============================================

COMMENT ON TABLE  ma_moulinette.dc_scan IS '1 scan = 1 rapport DC pour (projet, version, date). Compteurs pre-calcules.';
COMMENT ON COLUMN ma_moulinette.dc_scan.maven_key IS 'group:artifact (compose), pour alignement avec autres tables Owasp.';
COMMENT ON COLUMN ma_moulinette.dc_scan.queue_id IS 'Lien vers la row source dans dc_processing_queue (audit/retraitement).';
COMMENT ON COLUMN ma_moulinette.dc_scan.is_latest_overall
  IS 'TRUE si ce scan est la dernière version (toute) pour (project_group, project_artifact). Maintenu par DcLatestVersionUpdater. Vue dev.';
COMMENT ON COLUMN ma_moulinette.dc_scan.is_latest_release
  IS 'TRUE si ce scan est la dernière version release stable (sans -SNAPSHOT/-RC*/-ALPHA*/-BETA*/-M*) pour (project_group, project_artifact). Maintenu par DcLatestVersionUpdater. Vue prod.';

-- ===============================================
-- Table zap_rule
-- ===============================================
COMMENT ON TABLE  ma_moulinette.zap_rule IS 'Référentiel global des règles ZAP (alertes DAST) - 1 row par pluginid unique.';
COMMENT ON COLUMN ma_moulinette.zap_rule.pluginid IS 'Cle naturelle (identifiant de règle ZAP).';

-- ===============================================
-- Table zap_finding
-- ===============================================
COMMENT ON TABLE  ma_moulinette.zap_finding IS 'Jointure scan x règle. Snapshot risque/confiance ZAP au moment du scan.';
COMMENT ON COLUMN ma_moulinette.zap_finding.riskcode_at_scan IS 'Snapshot - 0=Informational 1=Low 2=Medium 3=High.';
COMMENT ON COLUMN ma_moulinette.zap_finding.tags IS 'Tags bruts de l''alerte (OWASP_2017_AXX, OWASP_2021_AXX, WSTG-*, CWE-*...).';

-- ===============================================
-- Table zap_processing_queue
-- ===============================================
COMMENT ON TABLE ma_moulinette.zap_processing_queue IS 'Queue d''ingestion des rapports ZAP (DAST) postes par la CI.';
COMMENT ON COLUMN ma_moulinette.zap_processing_queue.ulid IS 'Identifiant public renvoyé au client (ULID Crockford base32).';
COMMENT ON COLUMN ma_moulinette.zap_processing_queue.payload_gz IS 'JSON ZAP compresse (gzip niveau 6) - TOAST gere par PG.';
COMMENT ON COLUMN ma_moulinette.zap_processing_queue.payload_sha256 IS 'sha256 du JSON décompressé - cle d''idempotence.';
COMMENT ON COLUMN ma_moulinette.zap_processing_queue.maven_key IS 'Identification projet fournie par la CI (en-tête X-Maven-Key) - absente du payload ZAP lui-même.';
COMMENT ON COLUMN ma_moulinette.zap_processing_queue.status IS 'queued | processing | done | failed';

-- ===============================================
-- Table zap_scan
-- ===============================================
COMMENT ON TABLE  ma_moulinette.zap_scan IS '1 scan = 1 rapport ZAP pour (maven_key, project_version, target_url, generated_at). Compteurs pre-calcules par niveau de risque.';
COMMENT ON COLUMN ma_moulinette.zap_scan.queue_id IS 'Lien vers la row source dans zap_processing_queue (audit/retraitement).';
COMMENT ON COLUMN ma_moulinette.zap_scan.target_url IS 'URL cible scannée (site[0].@name du rapport, ou en-tête X-Target-Url).';

-- ===============================================
-- Table owasp_dast
-- ===============================================
COMMENT ON TABLE  ma_moulinette.owasp_dast IS 'Agrégation OWASP Top 10 (2017/2021) issue d''un scan DAST ZAP, complément de la table owasp (SAST SonarQube). 1 ligne par (scan, référentiel), historisée nativement par scan (contrairement a owasp qui écrase a chaque collecte).';
COMMENT ON COLUMN ma_moulinette.owasp_dast.referential_owasp IS '2017 ou 2021 - une ligne par référentiel réellement observé dans les tags du rapport.';
COMMENT ON COLUMN ma_moulinette.owasp_dast.a1 IS 'Nombre de règles distinctes taguées dans la catégorie A1 (pas le nombre d''instances).';

-- ============================================
-- VIEW vw_batch_profiling_stats
-- ============================================

COMMENT ON VIEW ma_moulinette.vw_batch_profiling_stats IS
'Vue d’analyse consolidée des statistiques de performance des traitements.';
COMMENT ON COLUMN ma_moulinette.vw_batch_profiling_stats.portefeuille IS 'Nom du portefeuille.';
COMMENT ON COLUMN ma_moulinette.vw_batch_profiling_stats.utilisateur IS 'Utilisateur ayant déclenché le traitement.';
COMMENT ON COLUMN ma_moulinette.vw_batch_profiling_stats.nb_executions IS 'Nombre total d’exécutions.';
COMMENT ON COLUMN ma_moulinette.vw_batch_profiling_stats.total_projets IS 'Nombre total de projets analysés.';
COMMENT ON COLUMN ma_moulinette.vw_batch_profiling_stats.temps_total_moyen_s IS 'Temps moyen total par exécution (sec).';
COMMENT ON COLUMN ma_moulinette.vw_batch_profiling_stats.temps_moyen_projet_s IS 'Temps moyen par projet (sec).';
COMMENT ON COLUMN ma_moulinette.vw_batch_profiling_stats.memoire_peak_moyenne_mo IS 'Pic mémoire moyen (Mo).';
COMMENT ON COLUMN ma_moulinette.vw_batch_profiling_stats.memoire_moyenne_mo IS 'Mémoire moyenne (Mo).';
COMMENT ON COLUMN ma_moulinette.vw_batch_profiling_stats.memoire_peak_max_mo IS 'Pic mémoire maximum (Mo).';
COMMENT ON COLUMN ma_moulinette.vw_batch_profiling_stats.derniere_execution IS 'Date de dernière exécution.';

-- ============================================
-- VIEW vw_batch_profiling_weekly
-- ============================================

COMMENT ON VIEW ma_moulinette.vw_batch_profiling_weekly IS 'Vue de synthèse hebdomadaire des performances des batchs (temps moyen, mémoire, nombre d’exécutions).';
COMMENT ON COLUMN ma_moulinette.vw_batch_profiling_weekly.portefeuille IS 'Nom du portefeuille traité.';
COMMENT ON COLUMN ma_moulinette.vw_batch_profiling_weekly.utilisateur IS 'Utilisateur à l’origine des traitements.';
COMMENT ON COLUMN ma_moulinette.vw_batch_profiling_weekly.semaine IS 'Date de début de semaine (lundi).';
COMMENT ON COLUMN ma_moulinette.vw_batch_profiling_weekly.nb_executions IS 'Nombre total d’exécutions durant la semaine.';
COMMENT ON COLUMN ma_moulinette.vw_batch_profiling_weekly.total_projets IS 'Nombre total de projets analysés durant la semaine.';
COMMENT ON COLUMN ma_moulinette.vw_batch_profiling_weekly.temps_total_moyen_s IS 'Temps moyen total d’exécution pour la semaine, en secondes.';
COMMENT ON COLUMN ma_moulinette.vw_batch_profiling_weekly.temps_moyen_projet_s IS 'Temps moyen par projet durant la semaine.';
COMMENT ON COLUMN ma_moulinette.vw_batch_profiling_weekly.memoire_peak_moyenne_mo IS 'Pic mémoire moyen hebdomadaire (Mo).';
COMMENT ON COLUMN ma_moulinette.vw_batch_profiling_weekly.memoire_moyenne_mo IS 'Mémoire moyenne utilisée par projet durant la semaine (Mo).';
COMMENT ON COLUMN ma_moulinette.vw_batch_profiling_weekly.memoire_peak_max_mo IS 'Pic mémoire maximal observé durant la semaine.';

-- ============================================
-- VIEW vw_batch_profiling_monthly
-- ============================================

COMMENT ON VIEW ma_moulinette.vw_batch_profiling_monthly IS 'Vue mensuelle consolidée des performances des batchs (temps moyen, mémoire, nombre d’exécutions).';
COMMENT ON COLUMN ma_moulinette.vw_batch_profiling_monthly.portefeuille IS 'Nom du portefeuille traité.';
COMMENT ON COLUMN ma_moulinette.vw_batch_profiling_monthly.utilisateur IS 'Utilisateur ayant déclenché les traitements.';
COMMENT ON COLUMN ma_moulinette.vw_batch_profiling_monthly.mois IS 'Mois et année du regroupement (format YYYY-MM).';
COMMENT ON COLUMN ma_moulinette.vw_batch_profiling_monthly.nb_executions IS 'Nombre total d’exécutions sur le mois.';
COMMENT ON COLUMN ma_moulinette.vw_batch_profiling_monthly.total_projets IS 'Nombre total de projets analysés durant le mois.';
COMMENT ON COLUMN ma_moulinette.vw_batch_profiling_monthly.temps_total_moyen_s IS 'Temps moyen total d’exécution sur le mois (secondes).';
COMMENT ON COLUMN ma_moulinette.vw_batch_profiling_monthly.temps_moyen_projet_s IS 'Temps moyen par projet sur le mois.';
COMMENT ON COLUMN ma_moulinette.vw_batch_profiling_monthly.memoire_peak_moyenne_mo IS 'Pic mémoire moyen mensuel (Mo).';
COMMENT ON COLUMN ma_moulinette.vw_batch_profiling_monthly.memoire_moyenne_mo IS 'Mémoire moyenne utilisée par projet durant le mois (Mo).';
COMMENT ON COLUMN ma_moulinette.vw_batch_profiling_monthly.memoire_peak_max_mo IS 'Pic mémoire maximal observé sur le mois.';
COMMENT ON COLUMN ma_moulinette.vw_batch_profiling_monthly.derniere_execution IS 'Dernière exécution du mois enregistrée.';

-- ============================================
-- VIEW vw_batch_profiling_global
-- ============================================

COMMENT ON VIEW ma_moulinette.vw_batch_profiling_global IS 'Vue de synthèse globale des performances (moyennes, pics mémoire, historique complet).';
COMMENT ON COLUMN ma_moulinette.vw_batch_profiling_global.portefeuille IS 'Nom du portefeuille traité.';
COMMENT ON COLUMN ma_moulinette.vw_batch_profiling_global.utilisateur IS 'Utilisateur à l’origine des traitements.';
COMMENT ON COLUMN ma_moulinette.vw_batch_profiling_global.nb_executions_total IS 'Nombre total d’exécutions enregistrées pour ce couple portefeuille/utilisateur.';
COMMENT ON COLUMN ma_moulinette.vw_batch_profiling_global.total_projets IS 'Nombre total de projets analysés sur l’historique complet.';
COMMENT ON COLUMN ma_moulinette.vw_batch_profiling_global.temps_total_moyen_s IS 'Temps moyen global d’exécution pour le portefeuille.';
COMMENT ON COLUMN ma_moulinette.vw_batch_profiling_global.temps_moyen_projet_s IS 'Temps moyen par projet sur l’historique.';
COMMENT ON COLUMN ma_moulinette.vw_batch_profiling_global.memoire_peak_moyenne_mo IS 'Pic mémoire moyen global (en Mo).';
COMMENT ON COLUMN ma_moulinette.vw_batch_profiling_global.memoire_moyenne_mo IS 'Mémoire moyenne utilisée par projet sur l’historique.';
COMMENT ON COLUMN ma_moulinette.vw_batch_profiling_global.memoire_peak_max_mo IS 'Pic mémoire maximum observé sur l’historique.';
COMMENT ON COLUMN ma_moulinette.vw_batch_profiling_global.premiere_execution IS 'Date de la première exécution enregistrée.';
COMMENT ON COLUMN ma_moulinette.vw_batch_profiling_global.derniere_execution IS 'Date de la dernière exécution enregistrée.';

-- ============================================
-- VIEW vw_batch_profiling_summary
-- ============================================

COMMENT ON VIEW ma_moulinette.vw_batch_profiling_summary IS 'Vue unifiée regroupant les statistiques hebdomadaires, mensuelles et globales des batchs.';
COMMENT ON COLUMN ma_moulinette.vw_batch_profiling_summary.granularite IS 'Type d’agrégation : Hebdomadaire | Mensuel | Global.';
COMMENT ON COLUMN ma_moulinette.vw_batch_profiling_summary.portefeuille IS 'Nom du portefeuille analysé.';
COMMENT ON COLUMN ma_moulinette.vw_batch_profiling_summary.utilisateur IS 'Utilisateur ayant exécuté les traitements.';
COMMENT ON COLUMN ma_moulinette.vw_batch_profiling_summary.periode IS 'Période représentée : semaine (YYYY-Sxx), mois (YYYY-MM) ou Historique complet.';
COMMENT ON COLUMN ma_moulinette.vw_batch_profiling_summary.nb_exec IS 'Nombre d’exécutions comptabilisées pour la période.';
COMMENT ON COLUMN ma_moulinette.vw_batch_profiling_summary.nb_projets IS 'Total des projets traités sur la période.';
COMMENT ON COLUMN ma_moulinette.vw_batch_profiling_summary.temps_total_moyen_s IS 'Durée moyenne des traitements, en secondes.';
COMMENT ON COLUMN ma_moulinette.vw_batch_profiling_summary.temps_moyen_projet_s IS 'Temps moyen par projet traité, en secondes.';
COMMENT ON COLUMN ma_moulinette.vw_batch_profiling_summary.memoire_peak_moyenne_mo IS 'Pic mémoire moyen observé durant la période.';
COMMENT ON COLUMN ma_moulinette.vw_batch_profiling_summary.memoire_moyenne_mo IS 'Usage mémoire moyen par projet durant la période.';
COMMENT ON COLUMN ma_moulinette.vw_batch_profiling_summary.memoire_peak_max_mo IS 'Plus haut pic mémoire observé dans la période.';
COMMENT ON COLUMN ma_moulinette.vw_batch_profiling_summary.premiere_execution IS 'Date de la première exécution observée (uniquement niveau global).';
COMMENT ON COLUMN ma_moulinette.vw_batch_profiling_summary.derniere_execution IS 'Date de la dernière exécution observée.';

-- ===============================================
-- COMMENTAIRES DES INDEX
-- ===============================================

COMMENT ON INDEX ma_moulinette.idx_batch_profiling_date_execution IS 'Index sur la colonne date_execution pour optimiser les regroupements temporels (weekly, monthly, global).';
COMMENT ON INDEX ma_moulinette.idx_batch_profiling_portefeuille_user IS 'Index composite portefeuille + utilisateur, essentiel pour les vues de statistiques filtrées.';
COMMENT ON INDEX ma_moulinette.idx_batch_profiling_portefeuille IS 'Index sur portefeuille utilisé pour les agrégations globales par zone fonctionnelle.';
COMMENT ON INDEX ma_moulinette.idx_batch_profiling_utilisateur IS 'Index pour optimiser les requêtes par utilisateur (audit, statistiques).';
COMMENT ON INDEX ma_moulinette.idx_batch_profiling_execution_ref IS 'Index sur la référence ULID/UUID du batch, utilisé lors des recherches ciblées.';

-- ===============================================
-- FUNCTION: ma_moulinette.purge_batch_profiling
-- ===============================================

COMMENT ON FUNCTION ma_moulinette.purge_batch_profiling IS
'Supprime les entrées de profiling plus anciennes que X jours et retourne le nombre de lignes supprimées.';

-- MODIF 2026-06-09 : commentaires tables user_agent_event et user_agent_analysis
-- ============================================
-- TABLE user_agent_event
-- ============================================

COMMENT ON TABLE  ma_moulinette.user_agent_event IS 'Table de collecte brute des User-Agent. Source de vérité : user-agent brut, aucune analyse ici, seul le statut de traitement évolue.';
COMMENT ON COLUMN ma_moulinette.user_agent_event.id                IS 'Identifiant unique de l''événement User-Agent.';
COMMENT ON COLUMN ma_moulinette.user_agent_event.event_type        IS 'Type fonctionnel de l''événement déclencheur (LOGIN_PAGE_VIEW, LOGGED, LOGOUT, …).';
COMMENT ON COLUMN ma_moulinette.user_agent_event.url               IS 'URL ou path déclencheur de l''événement. Informatif uniquement.';
COMMENT ON COLUMN ma_moulinette.user_agent_event.user_agent        IS 'User-Agent HTTP brut fourni par le client. Donnée non fiable, ne pas interpréter directement.';
COMMENT ON COLUMN ma_moulinette.user_agent_event.session_id        IS 'Identifiant de session PHP. NULL pour les utilisateurs anonymes.';
COMMENT ON COLUMN ma_moulinette.user_agent_event.user_id           IS 'Identifiant de l''utilisateur authentifié. NULL si anonyme.';
COMMENT ON COLUMN ma_moulinette.user_agent_event.visitor_id        IS 'Identifiant visiteur analytics long terme (stable avant/après login malgré rotation de session).';
COMMENT ON COLUMN ma_moulinette.user_agent_event.auth_state        IS 'État d''authentification lors de l''événement : ANONYMOUS ou AUTHENTICATED.';
COMMENT ON COLUMN ma_moulinette.user_agent_event.processing_status IS 'Statut de traitement par le service d''analyse : PENDING, PROCESSING, DONE, ERROR.';
COMMENT ON COLUMN ma_moulinette.user_agent_event.ip_hash           IS 'Hash SHA-256 de l''adresse IP client. L''IP en clair ne doit jamais être stockée.';
COMMENT ON COLUMN ma_moulinette.user_agent_event.created_at        IS 'Date de création de l''événement.';
COMMENT ON COLUMN ma_moulinette.user_agent_event.processed_at      IS 'Date de fin de traitement par le service d''analyse.';

-- ============================================
-- TABLE user_agent_analysis
-- ============================================

COMMENT ON TABLE  ma_moulinette.user_agent_analysis IS 'Résultats d''analyse User-Agent via Matomo DeviceDetector. Données dénormalisées orientées statistiques et reporting.';
COMMENT ON COLUMN ma_moulinette.user_agent_analysis.id               IS 'Identifiant unique de l''analyse User-Agent.';
COMMENT ON COLUMN ma_moulinette.user_agent_analysis.device_type      IS 'Type d''appareil détecté : desktop, smartphone, tablet, tv, console, unknown.';
COMMENT ON COLUMN ma_moulinette.user_agent_analysis.os_name          IS 'Nom du système d''exploitation (Windows, macOS, Linux, Android, iOS…).';
COMMENT ON COLUMN ma_moulinette.user_agent_analysis.os_version       IS 'Version du système d''exploitation.';
COMMENT ON COLUMN ma_moulinette.user_agent_analysis.browser_name     IS 'Nom du navigateur (Chrome, Firefox, Safari, Edge…).';
COMMENT ON COLUMN ma_moulinette.user_agent_analysis.browser_version  IS 'Version du navigateur.';
COMMENT ON COLUMN ma_moulinette.user_agent_analysis.is_bot           IS 'Vrai si le client est identifié comme bot par DeviceDetector.';
COMMENT ON COLUMN ma_moulinette.user_agent_analysis.detector_version IS 'Version du moteur Matomo DeviceDetector utilisé. Permet de rejouer ou comparer les analyses.';
COMMENT ON COLUMN ma_moulinette.user_agent_analysis.event_type       IS 'Type fonctionnel de l''événement déclencheur (dénormalisé depuis user_agent_event).';
COMMENT ON COLUMN ma_moulinette.user_agent_analysis.url              IS 'URL ou chemin déclencheur (dénormalisé depuis user_agent_event).';
COMMENT ON COLUMN ma_moulinette.user_agent_analysis.session_id       IS 'Identifiant de session PHP associé à l''événement.';
COMMENT ON COLUMN ma_moulinette.user_agent_analysis.visitor_id       IS 'Identifiant visiteur analytics long terme.';
COMMENT ON COLUMN ma_moulinette.user_agent_analysis.user_id          IS 'Identifiant de l''utilisateur authentifié. NULL si anonyme.';
COMMENT ON COLUMN ma_moulinette.user_agent_analysis.created_at       IS 'Date de création de l''analyse.';

-- MODIF 2026-11-22 : commentaires pour les 5 tables du pipeline npm audit
-- (npm_processing_queue, npm_scan, npm_dependency, npm_vulnerability,
-- npm_finding) — manquaient depuis leur création le 20/11/2026, le script
-- idempotent updates/23_create_npm_audit_tables.sql les posait déjà via ses
-- propres DO $$ blocks, mais jamais dans ce fichier centralisé (install
-- complet).
-- ============================================
-- TABLE npm_processing_queue
-- ============================================

COMMENT ON TABLE  ma_moulinette.npm_processing_queue IS 'Queue d''ingestion des rapports npm audit postés par la CI.';
COMMENT ON COLUMN ma_moulinette.npm_processing_queue.ulid IS 'Identifiant public renvoyé au client (ULID Crockford base32).';
COMMENT ON COLUMN ma_moulinette.npm_processing_queue.payload_sha256 IS 'sha256 du JSON décompressé - clé d''idempotence.';
COMMENT ON COLUMN ma_moulinette.npm_processing_queue.project_group IS 'Identification projet fournie par la CI (en-tête X-Project-Group) - absente du payload npm audit lui-même.';
COMMENT ON COLUMN ma_moulinette.npm_processing_queue.payload_gz IS 'JSON npm audit compressé (gzip niveau 6), enveloppe jusqu''à 3 rapports bruts ({"full": {...}, "prodOnly": {...}, "installed": {...}}) - prodOnly pour déterminer npm_finding.is_prod par croisement, installed pour résoudre la version réellement installée.';
COMMENT ON COLUMN ma_moulinette.npm_processing_queue.status IS 'queued | processing | done | failed';

-- ============================================
-- TABLE npm_scan
-- ============================================

COMMENT ON TABLE  ma_moulinette.npm_scan IS '1 scan = 1 rapport npm audit pour (projet, version, date). Compteurs pré-calculés, repris directement de metadata du rapport.';
COMMENT ON COLUMN ma_moulinette.npm_scan.queue_id IS 'Lien vers la row source dans npm_processing_queue (audit/retraitement).';
COMMENT ON COLUMN ma_moulinette.npm_scan.vuln_count_moderate IS 'npm utilise "moderate", pas "medium" comme DependencyCheck - terminologie npm native conservée.';
COMMENT ON COLUMN ma_moulinette.npm_scan.dep_count_prod IS 'metadata.dependencies.prod - sans équivalent DependencyCheck (pas de notion prod/dev pour un .jar Maven).';

-- ============================================
-- TABLE npm_dependency
-- ============================================

COMMENT ON TABLE ma_moulinette.npm_dependency IS 'Référentiel dédupliqué des paquets npm analysés - clé naturelle : name (pas de sha1, un paquet npm n''a pas de fichier binaire unique).';

-- ============================================
-- TABLE npm_vulnerability
-- ============================================

COMMENT ON TABLE  ma_moulinette.npm_vulnerability IS 'Référentiel global dédupliqué des avis de sécurité npm - clé naturelle : advisory_id (GHSA-ID extrait de via[].url).';
COMMENT ON COLUMN ma_moulinette.npm_vulnerability.advisory_id IS 'GHSA-ID (ex. GHSA-27r3-jxmh-p828), plus stable que via[].source (id numérique interne à l''exécution npm).';

-- ============================================
-- TABLE npm_finding
-- ============================================

COMMENT ON TABLE  ma_moulinette.npm_finding IS 'Jointure scan x dependency x vulnerability. Snapshot severity/cvss au moment du scan.';
COMMENT ON COLUMN ma_moulinette.npm_finding.range IS 'Plage de version vulnérable constatée (vulnerabilities[name].range) - PAS une version installée exacte, npm audit --json ne la restitue pas de façon fiable.';
COMMENT ON COLUMN ma_moulinette.npm_finding.installed_version IS 'Version(s) réellement installée(s), si la CI a aussi envoyé un rapport "installed" (npm ls --all --json) dans l''enveloppe d''upload. NULL si absent. Plusieurs versions distinctes jointes par ", " en cas de conflit de résolution npm.';
COMMENT ON COLUMN ma_moulinette.npm_finding.is_prod IS 'NULL = un seul rapport reçu pour l''instant (croisement avec le rapport prod-only pas encore fait) ; true/false = déterminé après croisement. Jamais une sous-estimation silencieuse du risque prod.';

-- ============================================
-- TABLE cron_supervision (ajouté 24/11/2026)
-- ============================================

COMMENT ON TABLE  ma_moulinette.cron_supervision IS 'État actif/inactif des commandes planifiées via Supercronic.';
COMMENT ON COLUMN ma_moulinette.cron_supervision.command_name IS 'Nom de la commande Symfony planifiée (ex. app:dependency-check:process), unique.';
COMMENT ON COLUMN ma_moulinette.cron_supervision.actif IS 'true = la commande exécute son traitement, false = exécution ignorée (silencieux).';
COMMENT ON COLUMN ma_moulinette.cron_supervision.modifie_par IS 'Courriel de l''administrateur ayant basculé le switch pour la dernière fois.';
COMMENT ON COLUMN ma_moulinette.cron_supervision.date_modification IS 'Date de la dernière bascule actif/inactif.';

-- ============================================
-- TABLE semgrep_rule / semgrep_scan / semgrep_finding (ajouté 13/12/2026)
-- ============================================

COMMENT ON TABLE  ma_moulinette.semgrep_rule IS 'Référentiel global dédupliqué des règles Semgrep - clé naturelle : rule_reference (ex. "SEC-001"), repli sur check_id si absent du rapport.';
COMMENT ON COLUMN ma_moulinette.semgrep_rule.rule_reference IS 'Code naturel de la règle dans le référentiel externe, lu dans extra.metadata.rule-reference du rapport Semgrep.';
COMMENT ON COLUMN ma_moulinette.semgrep_rule.rule_family IS 'Famille du référentiel externe de règles (SEC, MON, ANG, EXCEP...) - NULL si le rapport ne porte pas cette métadonnée.';
COMMENT ON COLUMN ma_moulinette.semgrep_rule.rule_severity IS 'Sévérité normalisée du référentiel externe (Critical/Major/Minor), distincte de semgrep_finding.severity_at_scan (sévérité Semgrep native ERROR/WARNING/INFO).';

COMMENT ON TABLE  ma_moulinette.semgrep_scan IS '1 scan = 1 rapport Semgrep déposé à la main par un utilisateur (pipeline manuel, pas de jeton CI).';
COMMENT ON COLUMN ma_moulinette.semgrep_scan.scan_date IS 'Horodatage de l''upload - Semgrep ne porte aucune date de scan dans son JSON.';
COMMENT ON COLUMN ma_moulinette.semgrep_scan.nb_rules_errored IS 'Nombre de règles en erreur de configuration dans le rapport (clé "errors" du JSON Semgrep) - 0 = rapport propre. Le scan est quand même ingéré, un avertissement est affiché.';
COMMENT ON COLUMN ma_moulinette.semgrep_scan.nb_rules_checked IS 'Nombre de règles réellement exécutées (time.rules du rapport) - NULL si le rapport a été généré sans l''option --time.';

COMMENT ON TABLE  ma_moulinette.semgrep_finding IS 'Jointure binaire scan x rule (pas de dimension "dependency" comme DependencyCheck/npm audit : un finding Semgrep est un emplacement de code, pas une dépendance).';
COMMENT ON COLUMN ma_moulinette.semgrep_finding.severity_at_scan IS 'Sévérité Semgrep native (ERROR/WARNING/INFO), distincte de semgrep_rule.rule_severity (Critical/Major/Minor).';
COMMENT ON COLUMN ma_moulinette.semgrep_finding.resolution_reason IS 'Motif de triage saisi avec le commentaire obligatoire au marquage faux positif (sera_corrige/faux_positif/ne_sera_pas_corrige/autre) - stats et piste d''audit.';

-- ============================================
-- TABLE code_application (ajouté 20/12/2026)
-- ============================================

COMMENT ON TABLE  ma_moulinette.code_application IS 'Code applicatif ("code APP") par projet, utilisé comme tag métier par app:sonar:update-tags - remplace le dépôt manuel du JSON. Pas de FK vers liste_projet (table vidée/réinsérée à chaque rafraîchissement SonarQube).';
COMMENT ON COLUMN ma_moulinette.code_application.code_app IS 'Code applicatif saisi par un gestionnaire - NULL/vide = pas de tag métier pour ce projet.';
COMMENT ON COLUMN ma_moulinette.code_application.modifie_par IS 'Courriel de l''utilisateur ayant saisi/modifié le code pour la dernière fois.';
COMMENT ON COLUMN ma_moulinette.code_application.date_modification IS 'Date de la dernière modification du code applicatif.';
