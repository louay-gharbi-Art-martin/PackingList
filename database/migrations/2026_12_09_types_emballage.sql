-- Migration : types d'emballage (palettes, cartons, couvercles) + type de palette obligatoire à la génération.
-- A appliquer AVANT de déployer le code (sinon la génération de palettes échoue), après sauvegarde de la base.
-- Les palettes existantes gardent un type vide (« Non renseigné »).
SET NAMES utf8mb4;

/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `types_emballage` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `categorie` enum('palette','carton','couvercle') NOT NULL COMMENT 'Palette, carton ou couvercle',
  `code` varchar(30) NOT NULL COMMENT 'Code court : EUR, US, C60x40...',
  `libelle` varchar(100) NOT NULL COMMENT 'Libellé affiché : Palette Europe 120x80',
  `longueur_mm` smallint(5) unsigned DEFAULT NULL COMMENT 'Longueur en mm',
  `largeur_mm` smallint(5) unsigned DEFAULT NULL COMMENT 'Largeur en mm',
  `hauteur_mm` smallint(5) unsigned DEFAULT NULL COMMENT 'Hauteur en mm',
  `poids_vide_kg` decimal(7,2) unsigned DEFAULT NULL COMMENT 'Poids à vide (tare)',
  `actif` tinyint(1) NOT NULL DEFAULT 1 COMMENT '0 = masqué dans les listes, conservé pour l''historique',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_type_emballage_categorie_code` (`categorie`,`code`),
  KEY `idx_type_emballage_actif` (`categorie`,`actif`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Types de palettes et de cartons';
/*!40101 SET character_set_client = @saved_cs_client */;
INSERT INTO `types_emballage` VALUES (1,'palette','P1','Palette 1,20 m x 0,80 m',1200,800,NULL,NULL,1,'2026-12-01 09:12:15','2026-12-08 14:46:30');
INSERT INTO `types_emballage` VALUES (2,'palette','P2','Palette standard Euro EPAL 1,2/0,8 pour SMOON',1200,800,NULL,NULL,1,'2026-12-01 09:12:15','2026-12-08 14:46:43');
INSERT INTO `types_emballage` VALUES (3,'palette','P3','Palette standard 1,6 m x 1,1 m',1600,1100,NULL,NULL,1,'2026-12-01 09:12:15','2026-12-08 14:46:51');
INSERT INTO `types_emballage` VALUES (4,'carton','A1','Carton double ondulation blanchi 300x200x200 mm, imprimé',300,200,200,NULL,1,'2026-12-01 09:12:15','2026-12-08 15:06:24');
INSERT INTO `types_emballage` VALUES (5,'carton','A2','Carton DO écru 300x200x200 mm - standard',300,200,200,NULL,1,'2026-12-01 09:12:15','2026-12-08 15:06:53');
INSERT INTO `types_emballage` VALUES (6,'carton','A3','Carton DO blanchi 400x300x200 mm, avec logo',400,300,200,NULL,1,'2026-12-01 09:12:15','2026-12-08 15:06:59');
INSERT INTO `types_emballage` VALUES (7,'carton','A4','Carton double ondulation blanchi 500x400x260 mm, imprimé',500,400,260,NULL,1,'2026-12-01 09:12:15','2026-12-08 15:07:04');
INSERT INTO `types_emballage` VALUES (8,'carton','A5','Carton double ondulation écru 600x400x400 mm',600,400,400,NULL,1,'2026-12-01 09:12:15','2026-12-08 15:07:09');
INSERT INTO `types_emballage` VALUES (9,'carton','A6','Carton double ondulation 600x400x200 mm - standard neutre',600,400,200,NULL,1,'2026-12-01 09:12:15','2026-12-08 15:07:19');
INSERT INTO `types_emballage` VALUES (10,'carton','A7','Carton double ondulation 600x300x280 mm - standard neutre',600,300,280,NULL,1,'2026-12-01 09:12:15','2026-12-08 15:07:35');
INSERT INTO `types_emballage` VALUES (11,'carton','A8','Carton double ondulation blanchi 800x400x300 mm, imprimé',800,400,300,NULL,1,'2026-12-01 09:12:15','2026-12-08 15:07:47');
INSERT INTO `types_emballage` VALUES (12,'carton','A9','Carton DO écru 1605x1095x1140 mm',1605,1095,1140,NULL,1,'2026-12-01 09:12:15','2026-12-08 15:07:55');
INSERT INTO `types_emballage` VALUES (13,'couvercle','13','Couvercle DO écru 1615x1105x150 mm',1615,1105,150,NULL,1,'2026-12-01 09:12:15','2026-12-01 09:15:44');

ALTER TABLE `palettes`
  ADD COLUMN `type_emballage_id` int(10) unsigned DEFAULT NULL COMMENT 'Type de palette (types_emballage, categorie palette)' AFTER `code`,
  ADD KEY `fk_palettes_type_emballage` (`type_emballage_id`),
  ADD CONSTRAINT `fk_palettes_type_emballage` FOREIGN KEY (`type_emballage_id`) REFERENCES `types_emballage` (`id`) ON UPDATE CASCADE;

-- Contrôle
SELECT id, categorie, code, libelle FROM types_emballage ORDER BY id;
SHOW COLUMNS FROM palettes LIKE 'type_emballage_id';
