/*
####################################################
##                                                ##
##           Create INDEXES                       ##
##           V2.11.0 - 20/12/2026                  ##
##                                                ##
####################################################*/

--- 2025-11-30 : Migration postGreSql 18
--- 2026-02-05 : Ajout de l'index pour visitor_id et user_id de la table user_agent_analysis
--- 2026-04-13 : Corrections des indexes pour la tables portefeuille (titre, groupe)
--- 2026-04-26 : Suppression de  idx_batch_execution_journal_job et idx_batch_execution_journal_date_execution de la table batch_execution_journal (non utilisés et peu sélectifs)
--- 2026-04-26 : Suppression des indexes pour la table batch_profiling en double (portefeuille et utilisateur sont déjà indexés dans un index combiné)
--- 2026-04-26 : Renommage de idx_groupe_date en idx_groupe_fonctionnel_date de la table groupe_fonctionnel pour plus de clarté
--- 2026-04-26 : Correction de la colonne date en date_analyse de la table information_projet
--- 2026-04-26 : Suppression des indexes de la tables notes
--- 2026-04-26 : Ajout des indexes pour user_role_log
--- 2026-05-03 : Correction du titre d'en-tête (était "Create TABLES").
--- 2026-05-05 : Suppression des index pour user_analysis et user_event (user_agent).
--- 2026-05-08 : Ajout des commentaires (partielles) pour les tables dc_cve, dc_dependency, dc_finding, dc_processing_queue, dc_scan.
--- 2026-05-14 : Ajout des indexes pour dc_scan (projet, récents, latest_overall/release).
--- 2026-05-17 : Ajout des indexes pour clean_code.
--- 2026-06-09 : Réintégration des indexes user_agent_event et user_agent_analysis (schéma ma_moulinette).
--- 2026-09-25 : Ajout des indexes pour la table RCI.
--- 2026-10-08 : Ajout des indexes pour la table eco_conception.
--- 2026-10-13 : Ajout des indexes pour les tables zap_rule, zap_processing_queue, zap_scan et owasp_dast.
--- 2026-10-26 : Ajout des indexes pour la table accessibility.
--- 2026-11-24 : Ajout des indexes pour la table cron_supervision
--- 2026-12-13 : Ajout des indexes pour la table semgrep_rule, semgrep_scan, semgrep_finding.
--- 2026-12-20 : Ajout des indexes pour la table code_application.


-- ⚠️ Le script doit être lancé avec l'utilisateur propriétaire du schema
\c ma_moulinette postgres;

-- activity_batch_report
CREATE INDEX IF NOT EXISTS idx_activity_batch_report_date_enr ON ma_moulinette.activity_batch_report (date_enregistrement ASC NULLS LAST);
CREATE INDEX IF NOT EXISTS idx_task_status ON ma_moulinette.activity_batch_report (task_count, task_done, page);
CREATE INDEX IF NOT EXISTS idx_last_error_error_code ON ma_moulinette.activity_batch_report ((last_error->>'errorCode'));

-- activity_historique
CREATE INDEX IF NOT EXISTS idx_activity_historique_year ON ma_moulinette.activity_historique (year);
CREATE INDEX IF NOT EXISTS idx_activity_historique_day ON ma_moulinette.activity_historique (day);
CREATE INDEX IF NOT EXISTS idx_activity_historique_analyse ON ma_moulinette.activity_historique ("analyse");
CREATE INDEX IF NOT EXISTS idx_activity_historique_success_rate ON ma_moulinette.activity_historique (success_rate);
CREATE INDEX IF NOT EXISTS idx_activity_historique_date_enregistrement ON ma_moulinette.activity_historique (date_enregistrement);

-- activity

CREATE INDEX IF NOT EXISTS idx_activity_maven_key ON ma_moulinette.activity (maven_key);
CREATE INDEX IF NOT EXISTS idx_activity_executed_at ON ma_moulinette.activity (executed_at);
CREATE INDEX IF NOT EXISTS idx_activity_mk_execat ON ma_moulinette.activity (maven_key, executed_at);
CREATE INDEX IF NOT EXISTS idx_activity_analyse_id ON ma_moulinette.activity (analyse_id);

-- actuator
CREATE INDEX IF NOT EXISTS idx_actuator_maven_key ON ma_moulinette.actuator (maven_key);
CREATE INDEX IF NOT EXISTS idx_actuator_url ON ma_moulinette.actuator (url);

-- actuator_info
CREATE INDEX IF NOT EXISTS idx_actuator_info_actuator_id ON ma_moulinette.actuator_info (actuator_id);

-- anomalie
CREATE INDEX IF NOT EXISTS idx_anomalie_maven_key ON ma_moulinette.anomalie (maven_key);
CREATE INDEX IF NOT EXISTS idx_anomalie_project_name ON ma_moulinette.anomalie (project_name);
CREATE INDEX IF NOT EXISTS idx_anomalie_date ON ma_moulinette.anomalie (date_enregistrement);

-- anomalie_details
CREATE INDEX IF NOT EXISTS idx_anomalie_details_maven_key ON ma_moulinette.anomalie_details (maven_key);
CREATE INDEX IF NOT EXISTS idx_anomalie_details_name ON ma_moulinette.anomalie_details (name);

-- batch_execution
CREATE INDEX IF NOT EXISTS idx_batch_execution_traitement_id ON ma_moulinette.batch_execution(traitement_id);
CREATE INDEX IF NOT EXISTS idx_batch_execution_execution_id ON ma_moulinette.batch_execution (execution_id);
CREATE INDEX IF NOT EXISTS idx_batch_execution_date_enregistrement ON ma_moulinette.batch_execution(date_enregistrement);

-- batch_execution_journal
CREATE INDEX IF NOT EXISTS idx_batch_exec_journal_job_id ON ma_moulinette.batch_execution_journal (job_id);
CREATE INDEX IF NOT EXISTS idx_batch_exec_journal_date ON ma_moulinette.batch_execution_journal (date_execution);
CREATE INDEX IF NOT EXISTS idx_batch_exec_journal_nom_projet ON ma_moulinette.batch_execution_journal (nom_projet);

-- batch_profiling — voir bloc complet documenté plus bas (L215+)
-- (les 3 indexes portefeuille/date/utilisateur sont creees la-bas)

-- batch_traitement
CREATE INDEX IF NOT EXISTS idx_batch_traitement_portefeuille ON ma_moulinette.batch_traitement(portefeuille);
CREATE INDEX IF NOT EXISTS idx_batch_traitement_traitement_id ON ma_moulinette.batch_traitement(traitement_id);
CREATE INDEX IF NOT EXISTS idx_batch_traitement_date ON ma_moulinette.batch_traitement(date_enregistrement);
CREATE INDEX IF NOT EXISTS idx_batch_traitement_in_progress ON ma_moulinette.batch_traitement(in_progress);

-- batch
CREATE INDEX IF NOT EXISTS idx_batch_portefeuille ON ma_moulinette.batch(portefeuille);
CREATE INDEX IF NOT EXISTS idx_batch_traitement_id ON ma_moulinette.batch(traitement_id);
CREATE INDEX IF NOT EXISTS idx_batch_date_enregistrement ON ma_moulinette.batch(date_enregistrement);
CREATE INDEX IF NOT EXISTS idx_batch_activated ON ma_moulinette.batch(activated);

-- clean_code — MODIF 2026-05-17
CREATE INDEX IF NOT EXISTS idx_clean_code_maven_key ON ma_moulinette.clean_code (maven_key);
CREATE INDEX IF NOT EXISTS idx_clean_code_date ON ma_moulinette.clean_code (date_enregistrement);

-- rci — MODIF 2026-09-25
CREATE INDEX IF NOT EXISTS idx_rci_maven_key ON ma_moulinette.rci (maven_key);
CREATE INDEX IF NOT EXISTS idx_rci_date ON ma_moulinette.rci (date_enregistrement);

-- eco_conception — MODIF 2026-10-08
CREATE INDEX IF NOT EXISTS idx_eco_conception_maven_key ON ma_moulinette.eco_conception (maven_key);
CREATE INDEX IF NOT EXISTS idx_eco_conception_date ON ma_moulinette.eco_conception (date_enregistrement);

-- accessibility — MODIF 2026-10-26
CREATE INDEX IF NOT EXISTS idx_accessibility_maven_key ON ma_moulinette.accessibility (maven_key);
CREATE INDEX IF NOT EXISTS idx_accessibility_date ON ma_moulinette.accessibility (date_enregistrement);

-- groupe utilisateur
CREATE INDEX IF NOT EXISTS idx_groupe_groupe_utilisateur ON ma_moulinette.groupe_utilisateur (groupe_utilisateur);
CREATE INDEX IF NOT EXISTS idx_groupe_id ON ma_moulinette.groupe_utilisateur (groupe_id);
CREATE INDEX IF NOT EXISTS idx_groupe_date ON ma_moulinette.groupe_utilisateur (date_enregistrement);

-- groupe fonctionnel
CREATE INDEX IF NOT EXISTS idx_groupe_groupe_fonctionnel ON ma_moulinette.groupe_fonctionnel (groupe_fonctionnel);
CREATE INDEX IF NOT EXISTS idx_groupe_fonctionnel_date ON ma_moulinette.groupe_fonctionnel (date_enregistrement);

-- historique
CREATE INDEX IF NOT EXISTS idx_historique_maven_key ON ma_moulinette.historique (maven_key);
CREATE INDEX IF NOT EXISTS idx_historique_date ON ma_moulinette.historique (date_enregistrement);

-- hotspot_details
CREATE INDEX IF NOT EXISTS idx_hotspot_details_maven_key ON ma_moulinette.hotspot_details (maven_key);
CREATE INDEX IF NOT EXISTS idx_hotspot_details_version ON ma_moulinette.hotspot_details (version);
CREATE INDEX IF NOT EXISTS idx_hotspot_details_date_enregistrement ON ma_moulinette.hotspot_details (date_enregistrement);

-- hotspot_owasp
CREATE INDEX IF NOT EXISTS idx_hotspot_owasp_maven_key ON ma_moulinette.hotspot_owasp (maven_key);
CREATE INDEX IF NOT EXISTS idx_hotspot_owasp_date_version ON ma_moulinette.hotspot_owasp (date_version);
CREATE INDEX IF NOT EXISTS idx_hotspot_owasp_date ON ma_moulinette.hotspot_owasp (date_enregistrement);
CREATE INDEX IF NOT EXISTS idx_hotspot_owasp_rule_key ON ma_moulinette.hotspot_owasp (rule_key);

-- hotspots

CREATE INDEX IF NOT EXISTS idx_hotspots_maven_key ON ma_moulinette.hotspots (maven_key);
CREATE INDEX IF NOT EXISTS idx_hotspots_date_version ON ma_moulinette.hotspots (date_version);
CREATE INDEX IF NOT EXISTS idx_hotspots_hotspot_key ON ma_moulinette.hotspots (hotspot_key);
CREATE INDEX IF NOT EXISTS idx_hotspots_date_enregistrement ON ma_moulinette.hotspots (date_enregistrement);

-- information_projet
CREATE INDEX IF NOT EXISTS idx_information_projet_maven_key ON ma_moulinette.information_projet (maven_key);
CREATE INDEX IF NOT EXISTS idx_information_projet_date ON ma_moulinette.information_projet (date_analyse);
CREATE INDEX IF NOT EXISTS idx_information_projet_enregistrement ON ma_moulinette.information_projet (date_enregistrement);

-- liste_projet
CREATE INDEX IF NOT EXISTS idx_liste_projet_maven_key ON ma_moulinette.liste_projet (maven_key);
CREATE INDEX IF NOT EXISTS idx_liste_projet_name ON ma_moulinette.liste_projet (name);
CREATE INDEX IF NOT EXISTS idx_liste_projet_date ON ma_moulinette.liste_projet (date_enregistrement);

-- logger
CREATE INDEX IF NOT EXISTS idx_logger_maven_key ON ma_moulinette.logger (maven_key);
CREATE INDEX IF NOT EXISTS idx_logger_date ON ma_moulinette.logger (date_enregistrement);

-- logger_detail

CREATE INDEX IF NOT EXISTS idx_logger_details_maven_key  ON ma_moulinette.logger_details (maven_key);
CREATE INDEX IF NOT EXISTS idx_logger_details_level      ON ma_moulinette.logger_details (level);
CREATE INDEX IF NOT EXISTS idx_logger_details_framework  ON ma_moulinette.logger_details (framework);

-- ma_moulinette
CREATE INDEX IF NOT EXISTS idx_ma_moulinette_version ON ma_moulinette.ma_moulinette (version);
CREATE INDEX IF NOT EXISTS idx_ma_moulinette_date_version ON ma_moulinette.ma_moulinette (date_version);
CREATE INDEX IF NOT EXISTS idx_ma_moulinette_date_enregistrement ON ma_moulinette.ma_moulinette (date_enregistrement);

-- mesures
CREATE INDEX IF NOT EXISTS idx_mesures_maven_key ON ma_moulinette.mesures (maven_key);
CREATE INDEX IF NOT EXISTS idx_mesures_project_name ON ma_moulinette.mesures (project_name);
CREATE INDEX IF NOT EXISTS idx_mesures_date ON ma_moulinette.mesures (date_enregistrement);

-- nosonar
CREATE INDEX IF NOT EXISTS idx_no_sonar_maven_key ON ma_moulinette.no_sonar (maven_key);
CREATE INDEX IF NOT EXISTS idx_no_sonar_date_enregistrement ON ma_moulinette.no_sonar (date_enregistrement);

-- owasp_top10
CREATE INDEX IF NOT EXISTS idx_owasp_top10_year ON ma_moulinette.owasp_top10 (year);
CREATE INDEX IF NOT EXISTS idx_owasp_top10_category ON ma_moulinette.owasp_top10 (category);

-- owasp
CREATE INDEX IF NOT EXISTS idx_owasp_maven_key ON ma_moulinette.owasp (maven_key);
CREATE INDEX IF NOT EXISTS idx_owasp_date_version ON ma_moulinette.owasp (date_version);
CREATE INDEX IF NOT EXISTS idx_owasp_key_ver_date ON ma_moulinette.owasp (maven_key, version, date_version);

-- owasp_details
CREATE INDEX IF NOT EXISTS idx_owasp_details_maven_key_referential ON ma_moulinette.owasp_details (maven_key, referential_owasp);
CREATE INDEX IF NOT EXISTS idx_owasp_details_date ON ma_moulinette.owasp_details (date_enregistrement);

-- portefeuille_historique
CREATE INDEX IF NOT EXISTS idx_portefeuille_historique_action ON ma_moulinette.portefeuille_historique (action);
CREATE INDEX IF NOT EXISTS idx_portefeuille_historique_date ON ma_moulinette.portefeuille_historique (date);

-- portefeuille
CREATE INDEX IF NOT EXISTS idx_portefeuille_groupe_fonctionnel ON ma_moulinette.portefeuille (groupe_fonctionnel);
CREATE INDEX IF NOT EXISTS idx_portefeuille_portefeuille ON ma_moulinette.portefeuille (portefeuille);
CREATE INDEX IF NOT EXISTS idx_portefeuille_liste_gin ON ma_moulinette.portefeuille USING gin ((liste::jsonb));

-- profiles_historique
CREATE INDEX IF NOT EXISTS idx_profiles_hist_rule ON ma_moulinette.profiles_historique (rule);
CREATE INDEX IF NOT EXISTS idx_profiles_hist_date ON ma_moulinette.profiles_historique (date);
CREATE INDEX IF NOT EXISTS idx_profiles_hist_lang_date ON ma_moulinette.profiles_historique (language, date);

-- profiles
CREATE INDEX IF NOT EXISTS idx_profiles_language ON ma_moulinette.profiles (language_name);
CREATE INDEX IF NOT EXISTS idx_profiles_date ON ma_moulinette.profiles (date_enregistrement);

-- properties
CREATE INDEX IF NOT EXISTS idx_properties_type ON ma_moulinette.properties (type);

-- repartition
CREATE INDEX IF NOT EXISTS idx_repartition_maven_key ON ma_moulinette.repartition (maven_key);
CREATE INDEX IF NOT EXISTS idx_repartition_name ON ma_moulinette.repartition (name);
CREATE INDEX IF NOT EXISTS idx_repartition_key_name_setup ON ma_moulinette.repartition (maven_key, name, setup);

-- repartition_temp
CREATE INDEX IF NOT EXISTS idx_repartition_temp_maven_key ON ma_moulinette.repartition_temp (maven_key);
CREATE INDEX IF NOT EXISTS idx_repartition_temp_setup ON ma_moulinette.repartition_temp (setup);
CREATE INDEX IF NOT EXISTS idx_repartition_temp_type ON ma_moulinette.repartition_temp (type);

-- \todo
CREATE INDEX IF NOT EXISTS idx_todo_maven_key ON ma_moulinette.todo (maven_key);
CREATE INDEX IF NOT EXISTS idx_todo_rule ON ma_moulinette.todo (rule);
CREATE INDEX IF NOT EXISTS idx_todo_maven_rule ON ma_moulinette.todo (maven_key, rule);

-- utilisateur
CREATE INDEX IF NOT EXISTS idx_utilisateur_courriel ON ma_moulinette.utilisateur (courriel);
CREATE INDEX IF NOT EXISTS idx_utilisateur_nom_prenom ON ma_moulinette.utilisateur (nom, prenom);
CREATE INDEX IF NOT EXISTS idx_utilisateur_actif ON ma_moulinette.utilisateur (actif);

--- user_role_log
CREATE INDEX IF NOT EXISTS idx_user_role_log_user_email ON ma_moulinette.user_role_log (user_email);
CREATE INDEX IF NOT EXISTS idx_user_role_log_editor_email ON ma_moulinette.user_role_log (editor_email);
CREATE INDEX IF NOT EXISTS idx_user_role_log_created_at ON ma_moulinette.user_role_log (created_at);

-- MODIF 2026-06-09 : indexes user_agent_event et user_agent_analysis
-- user_agent_event
CREATE INDEX IF NOT EXISTS idx_event_processing_status ON ma_moulinette.user_agent_event (processing_status);
CREATE INDEX IF NOT EXISTS idx_event_type              ON ma_moulinette.user_agent_event (event_type);
CREATE INDEX IF NOT EXISTS idx_event_created_at        ON ma_moulinette.user_agent_event (created_at);
CREATE INDEX IF NOT EXISTS idx_event_user_id           ON ma_moulinette.user_agent_event (user_id);
CREATE INDEX IF NOT EXISTS idx_event_session_id        ON ma_moulinette.user_agent_event (session_id);
CREATE INDEX IF NOT EXISTS idx_event_visitor_id        ON ma_moulinette.user_agent_event (visitor_id);

-- user_agent_analysis
CREATE INDEX IF NOT EXISTS idx_analysis_device_type  ON ma_moulinette.user_agent_analysis (device_type);
CREATE INDEX IF NOT EXISTS idx_analysis_os_name      ON ma_moulinette.user_agent_analysis (os_name);
CREATE INDEX IF NOT EXISTS idx_analysis_browser_name ON ma_moulinette.user_agent_analysis (browser_name);
CREATE INDEX IF NOT EXISTS idx_analysis_is_bot       ON ma_moulinette.user_agent_analysis (is_bot);
CREATE INDEX IF NOT EXISTS idx_analysis_created_at   ON ma_moulinette.user_agent_analysis (created_at);
CREATE INDEX IF NOT EXISTS idx_analysis_event_type   ON ma_moulinette.user_agent_analysis (event_type);
CREATE INDEX IF NOT EXISTS idx_analysis_session_id   ON ma_moulinette.user_agent_analysis (session_id);
CREATE INDEX IF NOT EXISTS idx_analysis_visitor_id   ON ma_moulinette.user_agent_analysis (visitor_id);
CREATE INDEX IF NOT EXISTS idx_analysis_user_id      ON ma_moulinette.user_agent_analysis (user_id);

-- dc_cve :
-- Index pour vues agrégées par severity
-- Index GIN sur cwes pour requêtes "contains 'CWE-400'"
CREATE INDEX  IF NOT EXISTS idx_dc_cve_severity ON ma_moulinette.dc_cve(severity);
CREATE INDEX  IF NOT EXISTS idx_dc_cve_cwes ON ma_moulinette.dc_cve USING GIN (cwes);

-- dc_dependency : Index pour les recherches usuelles
CREATE INDEX IF NOT EXISTS idx_dc_dependency_pkg ON ma_moulinette.dc_dependency(pkg_coordinates);
CREATE INDEX IF NOT EXISTS idx_dc_dependency_vendor_product ON ma_moulinette.dc_dependency(vendor, product);
CREATE INDEX IF NOT EXISTS idx_dc_dependency_filename ON ma_moulinette.dc_dependency(file_name);

-- dc_finding : Index pour les vues croisées
CREATE INDEX IF NOT EXISTS idx_dc_finding_scan ON ma_moulinette.dc_finding(scan_id);
CREATE INDEX IF NOT EXISTS idx_dc_finding_cve ON ma_moulinette.dc_finding(cve_id);
CREATE INDEX IF NOT EXISTS idx_dc_finding_dependency ON ma_moulinette.dc_finding(dependency_id);
CREATE INDEX IF NOT EXISTS idx_dc_finding_severity ON ma_moulinette.dc_finding(severity_at_scan);

-- dc_processing_queue :
-- Index pour le claim FOR UPDATE SKIP LOCKED par le worker
-- Index pour la recherche par projet
-- Index pour la purge journalière

CREATE INDEX IF NOT EXISTS idx_dc_queue_status_created ON ma_moulinette.dc_processing_queue(status, created_at)  WHERE status IN ('queued', 'processing');
CREATE INDEX IF NOT EXISTS idx_dc_queue_project ON ma_moulinette.dc_processing_queue(project_group, project_artifact, project_version);
CREATE INDEX IF NOT EXISTS idx_dc_queue_created ON ma_moulinette.dc_processing_queue(created_at);

-- dc_scan :
-- Index pour recherche par projet (vue projet)
-- Index pour le dashboard (scans récents)
CREATE INDEX IF NOT EXISTS idx_dc_scan_project ON ma_moulinette.dc_scan(project_group, project_artifact, project_version, scan_date DESC);
CREATE INDEX IF NOT EXISTS idx_dc_scan_maven_key ON ma_moulinette.dc_scan(maven_key, scan_date DESC);
CREATE INDEX IF NOT EXISTS idx_dc_scan_recent ON ma_moulinette.dc_scan(scan_date DESC);
CREATE INDEX IF NOT EXISTS idx_dc_scan_latest_overall
  ON ma_moulinette.dc_scan (is_latest_overall)
  WHERE is_latest_overall = TRUE;
CREATE INDEX IF NOT EXISTS idx_dc_scan_latest_release
  ON ma_moulinette.dc_scan (is_latest_release)
  WHERE is_latest_release = TRUE;

-- 2026-11-20 : npm_vulnerability
CREATE INDEX IF NOT EXISTS idx_npm_vulnerability_severity ON ma_moulinette.npm_vulnerability(severity);
CREATE INDEX IF NOT EXISTS idx_npm_vulnerability_cwes ON ma_moulinette.npm_vulnerability USING GIN (cwes);

-- npm_finding : Index pour les vues croisées
CREATE INDEX IF NOT EXISTS idx_npm_finding_scan ON ma_moulinette.npm_finding(scan_id);
CREATE INDEX IF NOT EXISTS idx_npm_finding_vulnerability ON ma_moulinette.npm_finding(vulnerability_id);
CREATE INDEX IF NOT EXISTS idx_npm_finding_dependency ON ma_moulinette.npm_finding(dependency_id);
CREATE INDEX IF NOT EXISTS idx_npm_finding_severity ON ma_moulinette.npm_finding(severity_at_scan);

-- npm_processing_queue :
CREATE INDEX IF NOT EXISTS idx_npm_queue_status_created ON ma_moulinette.npm_processing_queue(status, created_at) WHERE status IN ('queued', 'processing');
CREATE INDEX IF NOT EXISTS idx_npm_queue_project ON ma_moulinette.npm_processing_queue(project_group, project_artifact, project_version);
CREATE INDEX IF NOT EXISTS idx_npm_queue_created ON ma_moulinette.npm_processing_queue(created_at);

-- npm_scan : Index pour recherche par projet (page projet / dashboard)
CREATE INDEX IF NOT EXISTS idx_npm_scan_project ON ma_moulinette.npm_scan(project_group, project_artifact, project_version, scan_date DESC);
CREATE INDEX IF NOT EXISTS idx_npm_scan_recent ON ma_moulinette.npm_scan(scan_date DESC);

-- zap_rule : Index pour vues agrégées
CREATE INDEX IF NOT EXISTS idx_zap_rule_cweid ON ma_moulinette.zap_rule(cweid);

-- zap_finding : Index pour les vues croisées
CREATE INDEX IF NOT EXISTS idx_zap_finding_scan ON ma_moulinette.zap_finding(scan_id);
CREATE INDEX IF NOT EXISTS idx_zap_finding_rule ON ma_moulinette.zap_finding(rule_id);
CREATE INDEX IF NOT EXISTS idx_zap_finding_risk ON ma_moulinette.zap_finding(riskcode_at_scan);

-- zap_processing_queue :
-- Index pour le claim FOR UPDATE SKIP LOCKED par le worker
-- Index pour la recherche par projet
-- Index pour la purge journalière
CREATE INDEX IF NOT EXISTS idx_zap_queue_status_created ON ma_moulinette.zap_processing_queue(status, created_at) WHERE status IN ('queued', 'processing');
CREATE INDEX IF NOT EXISTS idx_zap_queue_project ON ma_moulinette.zap_processing_queue(maven_key, project_version);
CREATE INDEX IF NOT EXISTS idx_zap_queue_created ON ma_moulinette.zap_processing_queue(created_at);

-- zap_scan :
-- Index pour recherche par projet (vue projet)
-- Index pour le dashboard (scans récents)
CREATE INDEX IF NOT EXISTS idx_zap_scan_maven_key ON ma_moulinette.zap_scan(maven_key, generated_at DESC);
CREATE INDEX IF NOT EXISTS idx_zap_scan_recent ON ma_moulinette.zap_scan(generated_at DESC);

-- owasp_dast : Index pour recherche par projet et par scan
CREATE INDEX IF NOT EXISTS idx_owasp_dast_maven_key ON ma_moulinette.owasp_dast(maven_key);
CREATE INDEX IF NOT EXISTS idx_owasp_dast_scan ON ma_moulinette.owasp_dast(scan_id);

-- ===============================================
-- INDEXES: ma_moulinette.batch_profiling
-- ===============================================

-- Index principal sur la date (accélère les regroupements temporels et les tris)
CREATE INDEX IF NOT EXISTS idx_batch_profiling_date_execution ON ma_moulinette.batch_profiling (date_execution DESC);

-- Index combiné portefeuille + utilisateur (optimise les vues de statistiques)
CREATE INDEX IF NOT EXISTS idx_batch_profiling_portefeuille_user ON ma_moulinette.batch_profiling (portefeuille, utilisateur);

-- Index portefeuille seul (optimise les agrégations globales)
CREATE INDEX IF NOT EXISTS idx_batch_profiling_portefeuille ON ma_moulinette.batch_profiling (portefeuille);

-- Index utilisateur seul (utile pour les dashboards par utilisateur)
CREATE INDEX IF NOT EXISTS idx_batch_profiling_utilisateur ON ma_moulinette.batch_profiling (utilisateur);

-- Index sur la référence d'exécution (ULID/UUID), utile en inspection directe
CREATE INDEX IF NOT EXISTS idx_batch_profiling_execution_ref ON ma_moulinette.batch_profiling (execution_reference);

-- \todo
--CREATE INDEX IF NOT EXISTS idx_batch_profiling_recent ON ma_moulinette.batch_profiling (date_execution) WHERE date_execution > NOW() - INTERVAL '90 days';

-- ===============================================
-- INDEXES: ma_moulinette.cron_supervision (ajouté 24/11/2026)
-- ===============================================

-- Index sur le nom de commande (déjà couvert par la contrainte UNIQUE, indexé explicitement par cohérence)
CREATE INDEX IF NOT EXISTS idx_cron_supervision_command_name ON ma_moulinette.cron_supervision(command_name);

-- ===============================================
-- INDEXES: ma_moulinette.semgrep_rule / semgrep_scan / semgrep_finding (ajouté 13/12/2026)
-- ===============================================

-- semgrep_scan : Index pour recherche par projet (page projet / historique / dashboard)
CREATE INDEX IF NOT EXISTS idx_semgrep_scan_project ON ma_moulinette.semgrep_scan(project_group, project_artifact, project_version, scan_date DESC);
CREATE INDEX IF NOT EXISTS idx_semgrep_scan_recent ON ma_moulinette.semgrep_scan(scan_date DESC);

-- semgrep_finding : Index pour les vues croisées
CREATE INDEX IF NOT EXISTS idx_semgrep_finding_scan ON ma_moulinette.semgrep_finding(scan_id);
CREATE INDEX IF NOT EXISTS idx_semgrep_finding_rule ON ma_moulinette.semgrep_finding(rule_id);
CREATE INDEX IF NOT EXISTS idx_semgrep_finding_severity ON ma_moulinette.semgrep_finding(severity_at_scan);

-- ===============================================
-- INDEXES: ma_moulinette.code_application (ajouté 20/12/2026)
-- ===============================================

-- Index sur maven_key (déjà couvert par la contrainte UNIQUE, indexé explicitement par cohérence)
CREATE INDEX IF NOT EXISTS idx_code_application_maven_key ON ma_moulinette.code_application(maven_key);
