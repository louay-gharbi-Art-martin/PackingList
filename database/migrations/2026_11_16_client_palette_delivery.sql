-- 2026_11_16_client_palette_delivery.sql
-- Palettes client : statut « Livrée » (date + utilisateur) et numérotation par client sans semaine.
-- Additive uniquement : l'ancien code ignore ces colonnes.
--   Colis « non livré » = colis reçu (réception clôturée) qui n'est pas sur une palette client livrée.
--   Nouvelles palettes : code PALC-<CLIENT>-<NNNN> (compteur par client). Les codes existants ne changent pas.
--   ship_year / ship_week restent remplies (semaine de création) pour l'historique.

ALTER TABLE client_palettes
    ADD COLUMN delivered_at DATETIME NULL DEFAULT NULL AFTER closed_by_user_id,
    ADD COLUMN delivered_by_user_id INT(10) UNSIGNED NULL DEFAULT NULL AFTER delivered_at,
    ADD KEY idx_client_palette_delivered (delivered_at),
    ADD CONSTRAINT fk_cp_delivered_by FOREIGN KEY (delivered_by_user_id) REFERENCES users (id) ON DELETE SET NULL ON UPDATE CASCADE;

ALTER TABLE client_palettes
    MODIFY code VARCHAR(80) NOT NULL COMMENT 'PALC-<CLIENT>-<NNNN> (avant le 16/11/2026 : PALC-<CLIENT>-<AAAA>-S<SS>-<NN>)',
    MODIFY ship_year SMALLINT(5) UNSIGNED NOT NULL COMMENT 'Année ISO de création (avant le 16/11/2026 : semaine d''expédition Tunisie)',
    MODIFY ship_week TINYINT(3) UNSIGNED NOT NULL COMMENT 'Semaine ISO de création (avant le 16/11/2026 : semaine d''expédition Tunisie)';
