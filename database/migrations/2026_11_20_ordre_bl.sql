-- Migration : table blc_amf renommée ordre_bl, une ligne par colis avec deux numéros :
--   bl_tunisie  : N° de BL Tunisie, saisi colis par colis (écran « BL Tunisie », sites de production)
--   pre_bl_amf  : N° de pré-BL AMF, attribué à un ou plusieurs BL Tunisie entiers (écran « Pré-BL AMF »)
-- Les numéros déjà saisis dans blc_amf (ex. 1928) sont des pré-BL AMF : ils passent tels quels dans pre_bl_amf, bl_tunisie vide.
-- updated_at / updated_by_user_id = attribution du pré-BL AMF ; bl_tunisie_at / bl_tunisie_by_user_id = saisie du BL Tunisie.
-- A appliquer manuellement apres sauvegarde de la base. Table petite : instantané.

RENAME TABLE blc_amf TO ordre_bl;

ALTER TABLE ordre_bl
  COMMENT = 'Ordres BL des colis : BL Tunisie et pré-BL AMF',
  CHANGE COLUMN blc_amf pre_bl_amf VARCHAR(100) NULL DEFAULT NULL COMMENT 'N° de pré-BL AMF (regroupe un ou plusieurs BL Tunisie)',
  MODIFY COLUMN updated_at DATETIME NULL DEFAULT NULL COMMENT 'Attribution du pré-BL AMF : date',
  MODIFY COLUMN updated_by_user_id INT(10) UNSIGNED NULL DEFAULT NULL COMMENT 'Attribution du pré-BL AMF : utilisateur',
  ADD COLUMN bl_tunisie VARCHAR(20) NULL DEFAULT NULL COMMENT 'N° de BL Tunisie' AFTER colis_id,
  ADD COLUMN bl_tunisie_at DATETIME NULL DEFAULT NULL COMMENT 'Saisie du BL Tunisie : date' AFTER bl_tunisie,
  ADD COLUMN bl_tunisie_by_user_id INT(10) UNSIGNED NULL DEFAULT NULL COMMENT 'Saisie du BL Tunisie : utilisateur' AFTER bl_tunisie_at,
  ADD KEY idx_ordre_bl_tunisie (bl_tunisie),
  ADD CONSTRAINT fk_ordre_bl_tunisie_user FOREIGN KEY (bl_tunisie_by_user_id) REFERENCES users (id) ON DELETE SET NULL ON UPDATE CASCADE;
