/*
####################################################
##                                                ##
##         Mise à jour de la base de données      ##
##               V1.0.0 - 13/12/2026              ##
##                                                ##
####################################################*/

-- Laurent HADJADJ, 13/12/2026 - Commentaire libre accompagnant le marquage
-- faux positif d'une occurrence Semgrep (justification du triage).

\c ma_moulinette postgres;

ALTER TABLE ma_moulinette.semgrep_finding ADD COLUMN IF NOT EXISTS comment TEXT NULL;

COMMENT ON COLUMN ma_moulinette.semgrep_finding.comment IS 'Justification libre du marquage faux positif (ou de son annulation), saisie par marked_by.';
