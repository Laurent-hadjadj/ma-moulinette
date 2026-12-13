/*
####################################################
##                                                ##
##         Mise à jour de la base de données      ##
##               V1.0.0 - 05/12/2026              ##
##                                                ##
####################################################*/

-- Laurent HADJADJ, 05/12/2026 - Nombre de règles réellement exécutées par
-- Semgrep lors de l'analyse (bloc "time.rules" du JSON, nécessite `--time`
-- à la génération du rapport) — NULL pour les rapports déjà importés avant
-- cette colonne, ou générés sans cette option.

\c ma_moulinette postgres;

ALTER TABLE ma_moulinette.semgrep_scan ADD COLUMN IF NOT EXISTS nb_rules_checked INTEGER NULL;

COMMENT ON COLUMN ma_moulinette.semgrep_scan.nb_rules_checked IS 'Nombre de règles exécutées par Semgrep (time.rules du rapport, nécessite --time) — NULL si non disponible.';
