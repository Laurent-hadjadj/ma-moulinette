/*
####################################################
##                                                ##
##         Mise à jour de la base de données      ##
##               V1.0.0 - 13/12/2026               ##
##                                                ##
####################################################*/

-- Laurent HADJADJ, 13/12/2026 - Triage manuel des résultats Semgrep : une
-- occurrence marquée faux positif est retirée des compteurs actifs (tuiles
-- KPI, "Occurrences" par règle) mais reste visible et décochable dans le
-- détail, jamais supprimée.

\c ma_moulinette postgres;

ALTER TABLE ma_moulinette.semgrep_finding ADD COLUMN IF NOT EXISTS is_false_positive BOOLEAN NOT NULL DEFAULT false;
ALTER TABLE ma_moulinette.semgrep_finding ADD COLUMN IF NOT EXISTS marked_by VARCHAR(255) NULL;
ALTER TABLE ma_moulinette.semgrep_finding ADD COLUMN IF NOT EXISTS marked_at TIMESTAMP(0) WITH TIME ZONE NULL;

COMMENT ON COLUMN ma_moulinette.semgrep_finding.is_false_positive IS 'Triage manuel : retiré des compteurs actifs si true, jamais supprimé.';
COMMENT ON COLUMN ma_moulinette.semgrep_finding.marked_by IS 'Identifiant de l''utilisateur ayant effectué le dernier changement (cocher ou décocher).';
COMMENT ON COLUMN ma_moulinette.semgrep_finding.marked_at IS 'Horodatage du dernier changement d''état is_false_positive.';
