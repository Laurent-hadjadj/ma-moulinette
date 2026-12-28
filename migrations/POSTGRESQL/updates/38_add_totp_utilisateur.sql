/*
####################################################
##                                                ##
##         Mise à jour de la base de données      ##
##               V1.0.0 - 23/12/2026               ##
##                                                ##
####################################################*/

-- Laurent HADJADJ, 23/12/2026 - MFA (TOTP) optionnel : secret et statut
-- d'activation par utilisateur, chacun active ou non le sien.

\c ma_moulinette postgres;

DO $$
DECLARE
    column_exists BOOLEAN;
BEGIN
    -- Vérifier si la colonne totp_secret existe (colonne représentative des deux)
    SELECT EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = 'ma_moulinette' AND table_name = 'utilisateur' AND column_name = 'totp_secret'
    ) INTO column_exists;

    ALTER TABLE ma_moulinette.utilisateur ADD COLUMN IF NOT EXISTS totp_secret VARCHAR(255) NULL;
    ALTER TABLE ma_moulinette.utilisateur ADD COLUMN IF NOT EXISTS totp_enabled BOOLEAN NOT NULL DEFAULT FALSE;
    ALTER TABLE ma_moulinette.utilisateur ADD COLUMN IF NOT EXISTS mfa_reenrollment_required BOOLEAN NOT NULL DEFAULT FALSE;

    IF NOT column_exists THEN
        RAISE NOTICE 'Ajout des colonnes totp_secret, totp_enabled et mfa_reenrollment_required à la table ma_moulinette.utilisateur.';
    ELSE
        RAISE NOTICE 'Les colonnes totp_secret, totp_enabled et mfa_reenrollment_required existent déjà.';
    END IF;

    -- Commentaires réappliqués à chaque déploiement, même si les colonnes existent déjà.
    COMMENT ON COLUMN ma_moulinette.utilisateur.totp_secret IS 'Secret TOTP (base32), présent seulement si le MFA est activé par l''utilisateur.';
    COMMENT ON COLUMN ma_moulinette.utilisateur.totp_enabled IS 'MFA (TOTP) activé par l''utilisateur - non obligatoire.';
    COMMENT ON COLUMN ma_moulinette.utilisateur.mfa_reenrollment_required IS 'Un gestionnaire a révoqué le MFA (téléphone perdu) : ré-enrôlement (nouveau QR code) obligatoire à la prochaine connexion.';

    RAISE NOTICE 'Commentaires à jour pour totp_secret, totp_enabled et mfa_reenrollment_required.';
END $$;
