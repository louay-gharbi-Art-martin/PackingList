-- Migration : table BLC AMF (BLC attribué par COLIS), remplace la saisie par commande de 2026_10_31_order_blc.sql.
-- Un colis a au plus un BLC ; une même commande peut avoir plusieurs BLC ;
-- un BLC peut regrouper des colis de plusieurs commandes.
-- Les BLC saisis par commande ne sont PAS repris (décision : repartir de zéro).
-- A appliquer manuellement apres sauvegarde de la base.

CREATE TABLE IF NOT EXISTS blc_amf (
  colis_id INT UNSIGNED NOT NULL COMMENT 'Colis produit (simple ou fils de groupage)',
  blc_amf VARCHAR(100) NOT NULL COMMENT 'N° de BLC AMF',
  updated_at DATETIME NOT NULL,
  updated_by_user_id INT UNSIGNED DEFAULT NULL,
  PRIMARY KEY (colis_id),
  KEY idx_blc_amf_numero (blc_amf),
  CONSTRAINT fk_blc_amf_colis FOREIGN KEY (colis_id) REFERENCES colis (id) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_blc_amf_user FOREIGN KEY (updated_by_user_id) REFERENCES users (id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='BLC AMF des colis';

-- Ancienne saisie par commande abandonnée.
DROP TABLE IF EXISTS order_blc;

-- Permission (déjà créée par 2026_10_31 si elle a été appliquée) + attribution au rôle Administrateur.
INSERT IGNORE INTO permissions (name, description) VALUES
  ('order_blc_manage', 'Saisir et modifier les BLC AMF des colis');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.name = 'order_blc_manage'
WHERE r.name = 'Administrateur';
