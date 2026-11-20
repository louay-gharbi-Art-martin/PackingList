-- Migration : n° de BL Tunisie du colis (texte, 20 caractères max). Vide pour les colis existants.
-- A appliquer manuellement apres sauvegarde de la base.

ALTER TABLE colis
  ADD COLUMN bl_tunisie VARCHAR(20) NULL DEFAULT NULL COMMENT 'N° de BL Tunisie' AFTER dimension_colis,
  ALGORITHM = INPLACE, LOCK = SHARED; -- index FULLTEXT : reconstruction avec lectures possibles, écritures (scans) en attente quelques secondes
