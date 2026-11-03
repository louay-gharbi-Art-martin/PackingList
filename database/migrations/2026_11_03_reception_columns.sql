-- Migration : traçabilité de la réception France directement sur palettes et colis.
-- Remplace les tables reception_palettes et reception_colis (supprimées ici).
--   palettes.reception_id = réception où la palette a été scannée ; si cette réception est celle d'une autre PL,
--   la palette est « inattendue » dans cette réception.
--   colis.reception_id / received_at / received_by_user_id : renseignés pour tous les colis de la palette
--   (colis de premier niveau et enfants de groupage) au scan de la palette.
-- A appliquer manuellement apres sauvegarde de la base.
-- PRÉREQUIS : reception_palettes et reception_colis doivent être vides (aucune donnée à reprendre) :
--   SELECT (SELECT COUNT(*) FROM reception_palettes) + (SELECT COUNT(*) FROM reception_colis); -- doit donner 0

ALTER TABLE palettes
  ADD COLUMN reception_id INT UNSIGNED DEFAULT NULL COMMENT 'Réception France où la palette a été scannée',
  ADD COLUMN received_at DATETIME DEFAULT NULL COMMENT 'Date du scan de réception',
  ADD COLUMN received_by_user_id INT UNSIGNED DEFAULT NULL,
  ADD KEY idx_palettes_reception (reception_id),
  ADD CONSTRAINT fk_palettes_reception FOREIGN KEY (reception_id) REFERENCES receptions (id) ON DELETE SET NULL,
  ADD CONSTRAINT fk_palettes_received_by FOREIGN KEY (received_by_user_id) REFERENCES users (id) ON DELETE SET NULL;

ALTER TABLE colis
  ADD COLUMN reception_id INT UNSIGNED DEFAULT NULL COMMENT 'Réception France (via le scan de sa palette)',
  ADD COLUMN received_at DATETIME DEFAULT NULL COMMENT 'Date de réception (scan de sa palette)',
  ADD COLUMN received_by_user_id INT UNSIGNED DEFAULT NULL,
  ADD KEY idx_colis_reception (reception_id),
  ADD CONSTRAINT fk_colis_reception FOREIGN KEY (reception_id) REFERENCES receptions (id) ON DELETE SET NULL,
  ADD CONSTRAINT fk_colis_received_by FOREIGN KEY (received_by_user_id) REFERENCES users (id) ON DELETE SET NULL;

-- reception_colis référence reception_palettes : la supprimer en premier.
DROP TABLE reception_colis;
DROP TABLE reception_palettes;
