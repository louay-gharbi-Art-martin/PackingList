-- Migration : dimension du colis (texte libre, ex. « 60x40x40 cm »). Vide pour les colis existants.
-- A appliquer manuellement apres sauvegarde de la base.

ALTER TABLE colis
  ADD COLUMN dimension_colis VARCHAR(10) NULL DEFAULT NULL COMMENT 'Dimension du colis (texte libre)' AFTER unit,
  ALGORITHM = INPLACE, LOCK = SHARED; -- index FULLTEXT : reconstruction avec lectures possibles, écritures (scans) en attente quelques secondes
