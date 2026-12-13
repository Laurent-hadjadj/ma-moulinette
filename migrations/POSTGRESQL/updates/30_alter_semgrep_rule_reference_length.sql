/*
####################################################
##                                                ##
##         Mise à jour de la base de données      ##
##               V1.0.0 - 13/12/2026               ##
##                                                ##
####################################################*/

-- Laurent HADJADJ, 04/12/2026 - semgrep_rule.rule_reference : VARCHAR(32) -> VARCHAR(255).
-- BUG CORRIGÉ : rule_reference retombe sur check_id quand le rapport ne porte pas
-- la métadonnée rule-reference (rapport généré avec des règles hors référentiel
-- externe, ex. registre Semgrep public pour un langage comme PHP) — un check_id
-- de ce type dépasse largement 32 caractères, confirmé par un message
-- ("value too long for type character varying(32)" à l'import d'un rapport
-- sur ma-moulinette). Même bug que dc_cve.cve_id, voir
-- updates/20_alter_dc_cve_id_length.sql.

\c ma_moulinette postgres;

DO $$
DECLARE
    current_length INTEGER;
BEGIN
    SELECT character_maximum_length
    FROM information_schema.columns
    WHERE table_schema = 'ma_moulinette'
        AND table_name = 'semgrep_rule'
        AND column_name = 'rule_reference'
    INTO current_length;

    IF current_length IS NULL THEN
        RAISE NOTICE 'Colonne ma_moulinette.semgrep_rule.rule_reference introuvable (table pas encore créée ?).';
    ELSIF current_length >= 255 THEN
        RAISE NOTICE 'ma_moulinette.semgrep_rule.rule_reference est déjà VARCHAR(%), rien à faire.', current_length;
    ELSE
        ALTER TABLE ma_moulinette.semgrep_rule ALTER COLUMN rule_reference TYPE VARCHAR(255);
        RAISE NOTICE 'ma_moulinette.semgrep_rule.rule_reference élargie de VARCHAR(%) à VARCHAR(255).', current_length;
    END IF;
END $$;
