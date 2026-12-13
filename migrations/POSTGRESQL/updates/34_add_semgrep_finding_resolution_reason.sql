/*
####################################################
##                                                ##
##         Mise à jour de la base de données      ##
##               V1.0.0 - 13/12/2026               ##
##                                                ##
####################################################*/

-- Laurent HADJADJ, 13/12/2026 - Motif de triage d'une occurrence Semgrep
-- (sera corrigé / faux positif / ne sera pas corrigé / autre), saisi en même
-- temps que le commentaire obligatoire au marquage faux positif - permet des
-- statistiques et une piste d'audit par motif, pas seulement par commentaire
-- libre.

\c ma_moulinette postgres;

ALTER TABLE ma_moulinette.semgrep_finding ADD COLUMN IF NOT EXISTS resolution_reason VARCHAR(32) NULL;

COMMENT ON COLUMN ma_moulinette.semgrep_finding.resolution_reason IS 'Motif de triage (sera_corrige/faux_positif/ne_sera_pas_corrige/autre), saisi avec le commentaire obligatoire au marquage faux positif.';
