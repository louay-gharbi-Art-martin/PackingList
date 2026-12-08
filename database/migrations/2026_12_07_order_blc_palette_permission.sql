-- Migration : permission de l'écran « BL Tunisie par palette » (/commandes-blc/palettes).
-- L'écran demande aussi order_blc_manage (même attribution que l'écran par commande).
-- Accordée par défaut au rôle Administrateur ; les autres rôles se règlent dans Rôles → Permissions.
-- A appliquer manuellement apres sauvegarde de la base.

INSERT INTO permissions (name, description)
VALUES ('order_blc_palette', 'Attribuer les BL Tunisie par palette')
ON DUPLICATE KEY UPDATE description = VALUES(description);

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.name = 'order_blc_palette'
WHERE r.name = 'Administrateur';

-- Contrôle : rôles ayant la permission
SELECT r.name AS role FROM role_permissions rp
JOIN roles r ON r.id = rp.role_id JOIN permissions p ON p.id = rp.permission_id
WHERE p.name = 'order_blc_palette';
