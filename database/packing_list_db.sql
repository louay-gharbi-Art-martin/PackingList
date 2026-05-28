-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Hôte : 127.0.0.1
-- Généré le : ven. 30 mai 2025 à 11:10
-- Version du serveur : 10.4.32-MariaDB
-- Version de PHP : 8.2.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Base de données : `packing_list_db`
--

-- --------------------------------------------------------

--
-- Structure de la table `colis`
--

CREATE TABLE `colis` (
  `id` int(10) UNSIGNED NOT NULL,
  `palette_id` int(10) UNSIGNED DEFAULT NULL,
  `package_number` varchar(255) NOT NULL,
  `payload_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL CHECK (json_valid(`payload_json`)),
  `scan_date_time` datetime NOT NULL,
  `scanned_by_user_id` int(10) UNSIGNED DEFAULT NULL,
  `type` enum('parent','product') NOT NULL DEFAULT 'product',
  `parent_colis_id` int(10) UNSIGNED DEFAULT NULL,
  `client_name` varchar(255) DEFAULT NULL,
  `of_number` varchar(100) DEFAULT NULL,
  `order_number` varchar(100) DEFAULT NULL,
  `sku` varchar(100) DEFAULT NULL,
  `label` varchar(255) DEFAULT NULL,
  `quantity` int(10) UNSIGNED DEFAULT NULL,
  `internal_reference` varchar(255) DEFAULT NULL COMMENT 'Pour ref_interne du QR code',
  `article_reference` varchar(100) DEFAULT NULL COMMENT 'Pour ref_article du QR code',
  `unit` varchar(20) DEFAULT NULL COMMENT 'Pour unit du QR code',
  `postal_code` varchar(20) DEFAULT NULL COMMENT 'Pour code_postal du QR code',
  `line_number` varchar(50) DEFAULT NULL COMMENT 'Pour ligne du QR code (VARCHAR pour flexibilité)',
  `comment` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Table des colis scannés';

--
-- Déchargement des données de la table `colis`
--

INSERT INTO `colis` (`id`, `palette_id`, `package_number`, `payload_json`, `scan_date_time`, `scanned_by_user_id`, `type`, `parent_colis_id`, `client_name`, `of_number`, `order_number`, `sku`, `label`, `quantity`, `internal_reference`, `article_reference`, `unit`, `postal_code`, `line_number`, `comment`, `created_at`, `updated_at`) VALUES
(21, 2, '000165', '{\"package_number\":\"000165\",\"qty\":\"60\",\"of_number\":\"271307\",\"ref_interne\":\"000226525 \\/ 180679 \\/ 2024-08-12DEC\",\"client_name\":\"CSMOON\",\"ref_article\":\"QNSMO09A.2XLSME001\",\"label\":\"DECATHLON HELEADES BAIN PLAGE FLUX MOYEN NOIR CINTRE TXXL\",\"sku\":\"BA01-HELFM-NRC6-DEC\",\"order_number\":\"34934\",\"unit\":\"UNI\",\"code_postal\":\"38290\",\"ligne\":\"5\"}', '2025-05-27 10:45:38', 1, 'product', NULL, 'CSMOON', '271307', '34934', 'BA01-HELFM-NRC6-DEC', 'DECATHLON HELEADES BAIN PLAGE FLUX MOYEN NOIR CINTRE TXXL', 60, '000226525 / 180679 / 2024-08-12DEC', 'QNSMO09A.2XLSME001', 'UNI', '38290', '5', NULL, '2025-05-27 08:45:38', '2025-05-27 08:45:38'),
(22, 1, '0001', '{\"package_number\":\"0001\",\"qty\":\"60\",\"of_number\":\"271307\",\"ref_interne\":\"000226525 \\/ 180679 \\/ 2024-08-12DEC\",\"client_name\":\"CSMOON\",\"ref_article\":\"QNSMO09A.2XLSME001\",\"label\":\"DECATHLON HELEADES BAIN PLAGE FLUX MOYEN NOIR CINTRE TXXL\",\"sku\":\"BA01-HELFM-NRC6-DEC\",\"order_number\":\"34934\",\"unit\":\"UNI\",\"code_postal\":\"38290\",\"ligne\":\"5\"}', '2025-05-28 00:16:12', 1, 'product', NULL, 'CSMOON', '271307', '34934', 'BA01-HELFM-NRC6-DEC', 'DECATHLON HELEADES BAIN PLAGE FLUX MOYEN NOIR CINTRE TXXL', 60, '000226525 / 180679 / 2024-08-12DEC', 'QNSMO09A.2XLSME001', 'UNI', '38290', '5', NULL, '2025-05-27 22:16:12', '2025-05-27 22:16:12'),
(23, 1, '00015', '{\"package_number\":\"00015\",\"qty\":\"60\",\"of_number\":\"271307\",\"ref_interne\":\"000226525 \\/ 180679 \\/ 2024-08-12DEC\",\"client_name\":\"CSMOON\",\"ref_article\":\"QNSMO09A.2XLSME001\",\"label\":\"DECATHLON HELEADES BAIN PLAGE FLUX MOYEN NOIR CINTRE TXXL\",\"sku\":\"BA01-HELFM-NRC6-DEC\",\"order_number\":\"34934\",\"unit\":\"UNI\",\"code_postal\":\"38290\",\"ligne\":\"5\"}', '2025-05-28 00:16:36', 1, 'product', NULL, 'CSMOON', '271307', '34934', 'BA01-HELFM-NRC6-DEC', 'DECATHLON HELEADES BAIN PLAGE FLUX MOYEN NOIR CINTRE TXXL', 60, '000226525 / 180679 / 2024-08-12DEC', 'QNSMO09A.2XLSME001', 'UNI', '38290', '5', NULL, '2025-05-27 22:16:36', '2025-05-27 22:16:36'),
(24, 1, '00016', '{\"package_number\":\"00016\",\"qty\":\"60\",\"of_number\":\"271307\",\"ref_interne\":\"000226525 \\/ 180679 \\/ 2024-08-12DEC\",\"client_name\":\"CSMOON\",\"ref_article\":\"QNSMO09A.2XLSME001\",\"label\":\"DECATHLON HELEADES BAIN PLAGE FLUX MOYEN NOIR CINTRE TXXL\",\"sku\":\"BA01-HELFM-NRC6-DEC\",\"order_number\":\"34934\",\"unit\":\"UNI\",\"code_postal\":\"38290\",\"ligne\":\"5\"}', '2025-05-28 00:17:01', 1, 'product', NULL, 'CSMOON', '271307', '34934', 'BA01-HELFM-NRC6-DEC', 'DECATHLON HELEADES BAIN PLAGE FLUX MOYEN NOIR CINTRE TXXL', 60, '000226525 / 180679 / 2024-08-12DEC', 'QNSMO09A.2XLSME001', 'UNI', '38290', '5', NULL, '2025-05-27 22:17:01', '2025-05-27 22:17:01'),
(25, 1, '000166', '{\"package_number\":\"000166\",\"qty\":\"60\",\"of_number\":\"271307\",\"ref_interne\":\"000226525 \\/ 180679 \\/ 2024-08-12DEC\",\"client_name\":\"CSMOON\",\"ref_article\":\"QNSMO09A.2XLSME001\",\"label\":\"DECATHLON HELEADES BAIN PLAGE FLUX MOYEN NOIR CINTRE TXXL\",\"sku\":\"BA01-HELFM-NRC6-DEC\",\"order_number\":\"34934\",\"unit\":\"UNI\",\"code_postal\":\"38290\",\"ligne\":\"5\"}', '2025-05-28 00:17:31', 1, 'product', NULL, 'CSMOON', '271307', '34934', 'BA01-HELFM-NRC6-DEC', 'DECATHLON HELEADES BAIN PLAGE FLUX MOYEN NOIR CINTRE TXXL', 60, '000226525 / 180679 / 2024-08-12DEC', 'QNSMO09A.2XLSME001', 'UNI', '38290', '5', NULL, '2025-05-27 22:17:31', '2025-05-27 22:17:31');

-- --------------------------------------------------------

--
-- Structure de la table `dynamic_counters`
--

CREATE TABLE `dynamic_counters` (
  `id` int(10) UNSIGNED NOT NULL,
  `counter_key` varchar(100) NOT NULL,
  `current_value` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Table des compteurs dynamiques';

--
-- Déchargement des données de la table `dynamic_counters`
--

INSERT INTO `dynamic_counters` (`id`, `counter_key`, `current_value`, `updated_at`) VALUES
(1, 'counter_simple_packing_list_global_simple', 2, '2025-05-27 08:39:44'),
(2, 'counter_pal_global', 10, '2025-05-27 08:40:24');

-- --------------------------------------------------------

--
-- Structure de la table `packing_lists`
--

CREATE TABLE `packing_lists` (
  `id` int(10) UNSIGNED NOT NULL,
  `reference` varchar(100) NOT NULL,
  `ship_date` date NOT NULL,
  `status` enum('open','closed') NOT NULL DEFAULT 'open',
  `created_by_user_id` int(10) UNSIGNED DEFAULT NULL,
  `closed_by_user_id` int(10) UNSIGNED DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `site_id` int(10) UNSIGNED DEFAULT NULL COMMENT 'ID du site auquel cette PL est rattachée'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Table des listes de colisage (Packing Lists)';

--
-- Déchargement des données de la table `packing_lists`
--

INSERT INTO `packing_lists` (`id`, `reference`, `ship_date`, `status`, `created_by_user_id`, `closed_by_user_id`, `created_at`, `updated_at`, `site_id`) VALUES
(1, 'PL-BK3-2025-1', '2025-05-31', 'open', 1, NULL, '2025-05-26 21:49:31', '2025-05-26 21:49:31', 1),
(2, 'PL-BK2-2025-2', '2025-05-31', 'closed', 1, 1, '2025-05-27 08:39:44', '2025-05-27 09:24:49', 2);

-- --------------------------------------------------------

--
-- Structure de la table `palettes`
--

CREATE TABLE `palettes` (
  `id` int(10) UNSIGNED NOT NULL,
  `packing_list_id` int(10) UNSIGNED NOT NULL,
  `code` varchar(100) NOT NULL,
  `qr_code_path` varchar(255) DEFAULT NULL COMMENT 'Chemin public relatif vers l''image du QR code',
  `status` enum('generated','open','closed') NOT NULL DEFAULT 'generated',
  `max_colis` int(10) UNSIGNED DEFAULT NULL,
  `open_date_time` datetime DEFAULT NULL,
  `close_date_time` datetime DEFAULT NULL,
  `created_by_user_id` int(10) UNSIGNED DEFAULT NULL,
  `opened_by_user_id` int(10) UNSIGNED DEFAULT NULL,
  `closed_by_user_id` int(10) UNSIGNED DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Table des palettes';

--
-- Déchargement des données de la table `palettes`
--

INSERT INTO `palettes` (`id`, `packing_list_id`, `code`, `qr_code_path`, `status`, `max_colis`, `open_date_time`, `close_date_time`, `created_by_user_id`, `opened_by_user_id`, `closed_by_user_id`, `created_at`, `updated_at`) VALUES
(1, 1, 'PAL2025-0001', 'http://localhost/packinglist/public/qrcodes/palettes/palette_PAL2025-0001_1.png', 'open', 20, '2025-05-26 23:51:22', NULL, 1, 1, NULL, '2025-05-26 21:50:58', '2025-05-26 21:51:22'),
(2, 2, 'PAL2025-0002', 'http://localhost/packinglist/public/qrcodes/palettes/palette_PAL2025-0002_2.png', 'closed', 70, '2025-05-27 10:43:54', '2025-05-27 11:24:49', 1, 1, 1, '2025-05-27 08:40:24', '2025-05-27 09:24:49');

-- --------------------------------------------------------

--
-- Structure de la table `permissions`
--

CREATE TABLE `permissions` (
  `id` int(10) UNSIGNED NOT NULL,
  `name` varchar(100) NOT NULL,
  `description` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Table des permissions applicatives';

--
-- Déchargement des données de la table `permissions`
--

INSERT INTO `permissions` (`id`, `name`, `description`, `created_at`, `updated_at`) VALUES
(1, 'user_manage', 'Gérer les utilisateurs (CRUD)', '2025-05-10 23:17:10', '2025-05-10 23:17:10'),
(2, 'role_manage', 'Gérer les rôles (CRUD)', '2025-05-10 23:17:10', '2025-05-10 23:17:10'),
(3, 'permission_manage', 'Gérer les permissions (CRUD)', '2025-05-10 23:17:10', '2025-05-10 23:17:10'),
(4, 'user_assign_roles', 'Assigner des rôles aux utilisateurs', '2025-05-10 23:17:10', '2025-05-10 23:17:10'),
(5, 'role_assign_permissions', 'Assigner des permissions aux rôles', '2025-05-10 23:17:10', '2025-05-10 23:17:10'),
(6, 'settings_manage', 'Gérer le paramétrage de l\'application', '2025-05-10 23:17:10', '2025-05-10 23:17:10'),
(7, 'packinglist_create', 'Créer une Packing List', '2025-05-10 23:17:10', '2025-05-10 23:17:10'),
(8, 'packinglist_read_all', 'Voir toutes les Packing Lists', '2025-05-10 23:17:10', '2025-05-10 23:17:10'),
(9, 'packinglist_read_own', 'Voir ses propres Packing Lists (si applicable)', '2025-05-10 23:17:10', '2025-05-10 23:17:10'),
(10, 'packinglist_update', 'Modifier une Packing List (ex: date expédition)', '2025-05-10 23:17:10', '2025-05-10 23:17:10'),
(11, 'packinglist_delete', 'Supprimer une Packing List', '2025-05-10 23:17:10', '2025-05-10 23:17:10'),
(12, 'packinglist_close', 'Fermer une Packing List', '2025-05-10 23:17:10', '2025-05-10 23:17:10'),
(13, 'palette_create', 'Créer/Générer une palette pour une Packing List', '2025-05-10 23:17:10', '2025-05-10 23:17:10'),
(14, 'palette_read_all', 'Voir toutes les palettes', '2025-05-10 23:17:10', '2025-05-10 23:17:10'),
(15, 'palette_read_details', 'Voir les détails d\'une palette', '2025-05-10 23:17:10', '2025-05-10 23:17:10'),
(16, 'palette_update_max_colis', 'Modifier le max_colis d\'une palette', '2025-05-10 23:17:10', '2025-05-10 23:17:10'),
(17, 'palette_open', 'Ouvrir une palette (premier scan)', '2025-05-10 23:17:10', '2025-05-10 23:17:10'),
(18, 'palette_close', 'Fermer une palette', '2025-05-10 23:17:10', '2025-05-10 23:17:10'),
(19, 'palette_delete', 'Supprimer une palette (sous conditions)', '2025-05-10 23:17:10', '2025-05-10 23:17:10'),
(20, 'colis_scan', 'Scanner des colis sur une palette', '2025-05-10 23:17:10', '2025-05-10 23:17:10'),
(21, 'colis_read_all', 'Voir tous les colis (admin)', '2025-05-10 23:17:10', '2025-05-10 23:17:10'),
(22, 'colis_read_on_palette', 'Voir les colis d\'une palette', '2025-05-10 23:17:10', '2025-05-10 23:17:10'),
(23, 'colis_delete', 'Dé-scanner/Supprimer un colis d\'une palette', '2025-05-10 23:17:10', '2025-05-10 23:17:10'),
(24, 'colis_move', 'Déplacer un colis vers une autre palette', '2025-05-10 23:17:10', '2025-05-10 23:17:10'),
(25, 'theoretical_import_csv', 'Importer le fichier CSV des quantités théoriques', '2025-05-10 23:17:10', '2025-05-10 23:17:10'),
(26, 'theoretical_view_deviations', 'Voir le suivi des écarts', '2025-05-10 23:17:10', '2025-05-10 23:17:10'),
(27, 'dashboard_view', 'Accéder aux tableaux de bord et KPIs', '2025-05-10 23:17:10', '2025-05-10 23:17:10'),
(28, 'palette_reopen', 'réouvrir une palette fermée', '2025-05-18 22:59:25', '2025-05-18 22:59:25'),
(29, 'packinglist_reopen', 'Réouvrir une packing List', '2025-05-18 23:04:26', '2025-05-18 23:04:26'),
(30, 'packinglist_read_one', 'Voir les détails d\'une Packing List spécifique.', '2025-05-23 08:16:53', '2025-05-25 12:41:59'),
(32, 'dashboard_view_kpis_own_site', 'Voir les KPIs pour son propre site sur le tableau de bord.', '2025-05-25 12:42:00', '2025-05-25 12:42:00'),
(33, 'dashboard_view_kpis_all_sites', 'Voir les KPIs agrégés ou par site pour tous les sites.', '2025-05-25 12:42:00', '2025-05-25 12:42:00'),
(34, 'dashboard_view_pending_tasks_own_site', 'Voir les tâches en attente pour son propre site.', '2025-05-25 12:42:00', '2025-05-25 12:42:00'),
(35, 'dashboard_view_pending_tasks_all_sites', 'Voir les tâches en attente pour tous les sites.', '2025-05-25 12:42:00', '2025-05-25 12:42:00'),
(36, 'dashboard_view_operator_widget', 'Voir les widgets spécifiques à l\'opérateur.', '2025-05-25 12:42:00', '2025-05-25 12:42:00'),
(37, 'site_manage', 'Gérer les sites (CRUD, lister, créer, modifier, supprimer).', '2025-05-25 12:42:00', '2025-05-25 12:42:00'),
(38, 'packinglist_export_colis_xlsx', 'Exporter les colis d\'une PL en XLSX.', '2025-05-25 12:42:00', '2025-05-25 12:42:00'),
(39, 'packinglist_export_colis_pdf', 'Exporter les colis d\'une PL en PDF.', '2025-05-25 12:42:00', '2025-05-25 12:42:00'),
(40, 'palette_print_qr', 'Imprimer les QR codes des palettes.', '2025-05-25 12:42:00', '2025-05-25 12:42:00');

-- --------------------------------------------------------

--
-- Structure de la table `roles`
--

CREATE TABLE `roles` (
  `id` int(10) UNSIGNED NOT NULL,
  `name` varchar(50) NOT NULL,
  `description` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Table des rôles utilisateurs';

--
-- Déchargement des données de la table `roles`
--

INSERT INTO `roles` (`id`, `name`, `description`, `created_at`, `updated_at`) VALUES
(1, 'Administrateur', 'Accès complet à toutes les fonctionnalités.', '2025-05-10 23:17:10', '2025-05-10 23:17:10'),
(2, 'Superviseur', 'Gestion des Packing Lists, palettes, suivi des écarts, tableaux de bord.', '2025-05-10 23:17:10', '2025-05-10 23:17:10'),
(3, 'Opérateur de Scan', 'Scan des palettes et colis, accès limité.', '2025-05-10 23:17:10', '2025-05-10 23:17:10');

-- --------------------------------------------------------

--
-- Structure de la table `role_permissions`
--

CREATE TABLE `role_permissions` (
  `role_id` int(10) UNSIGNED NOT NULL,
  `permission_id` int(10) UNSIGNED NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Table de liaison rôles-permissions';

--
-- Déchargement des données de la table `role_permissions`
--

INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES
(1, 1),
(1, 2),
(1, 3),
(1, 4),
(1, 5),
(1, 6),
(1, 7),
(1, 8),
(1, 9),
(1, 10),
(1, 11),
(1, 12),
(1, 13),
(1, 14),
(1, 15),
(1, 16),
(1, 17),
(1, 18),
(1, 19),
(1, 20),
(1, 21),
(1, 22),
(1, 23),
(1, 24),
(1, 25),
(1, 26),
(1, 27),
(1, 28),
(1, 29),
(1, 30),
(1, 32),
(1, 33),
(1, 34),
(1, 35),
(1, 36),
(1, 37),
(1, 38),
(1, 39),
(1, 40),
(1, 41),
(2, 7),
(2, 8),
(2, 9),
(2, 10),
(2, 11),
(2, 12),
(2, 13),
(2, 14),
(2, 15),
(2, 16),
(2, 17),
(2, 18),
(2, 19),
(2, 20),
(2, 22),
(2, 23),
(2, 24),
(2, 27),
(2, 28),
(2, 29),
(2, 30),
(2, 34),
(2, 36),
(2, 41),
(3, 8),
(3, 9),
(3, 13),
(3, 14),
(3, 15),
(3, 16),
(3, 17),
(3, 18),
(3, 20),
(3, 22),
(3, 24),
(3, 26),
(3, 41);

-- --------------------------------------------------------

--
-- Structure de la table `settings`
--

CREATE TABLE `settings` (
  `id` int(10) UNSIGNED NOT NULL,
  `setting_key` varchar(100) NOT NULL,
  `setting_value` text DEFAULT NULL,
  `description` text DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Table des paramètres de l''application';

--
-- Déchargement des données de la table `settings`
--

INSERT INTO `settings` (`id`, `setting_key`, `setting_value`, `description`, `updated_at`) VALUES
(1, 'packing_list_reference_pattern', 'PL-{SITE_CODE}-{YYYY}-{COUNTER_GLOBAL}', NULL, '2025-05-25 13:46:51'),
(2, 'palette_code_pattern', 'PAL{YYYY}-{COUNTER_GLOBAL_4DIGITS}', NULL, '2025-05-26 21:50:40');

-- --------------------------------------------------------

--
-- Structure de la table `sites`
--

CREATE TABLE `sites` (
  `id` int(10) UNSIGNED NOT NULL,
  `code` varchar(20) NOT NULL COMMENT 'Code unique du site (ex: PANTIN, LYON01)',
  `name` varchar(100) NOT NULL COMMENT 'Nom complet du site',
  `address` text DEFAULT NULL COMMENT 'Adresse du site',
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Table des sites opérationnels';

--
-- Déchargement des données de la table `sites`
--

INSERT INTO `sites` (`id`, `code`, `name`, `address`, `is_active`, `created_at`, `updated_at`) VALUES
(1, 'BK3', 'BK3', 'Route de SOMAA', 1, '2025-05-23 12:27:39', '2025-05-23 12:30:16'),
(2, 'BK2', 'BK2', 'Route de KELIBIA', 1, '2025-05-23 12:27:39', '2025-05-23 12:30:50'),
(3, 'TESTS', 'site de test', 'rue de tunis', 1, '2025-05-25 13:56:09', '2025-05-25 15:14:33');

-- --------------------------------------------------------

--
-- Structure de la table `theoretical_exports`
--

CREATE TABLE `theoretical_exports` (
  `id` int(10) UNSIGNED NOT NULL,
  `site_id` int(10) UNSIGNED NOT NULL COMMENT 'ID du site auquel cet export théorique est rattaché',
  `import_year` smallint(5) UNSIGNED NOT NULL COMMENT 'Année de l''import/de validité de ce théorique',
  `import_week` tinyint(3) UNSIGNED NOT NULL COMMENT 'Numéro de semaine ISO (1-53) de l''import/de validité',
  `of_number` varchar(100) NOT NULL COMMENT 'Numéro d''Ordre de Fabrication',
  `order_number` varchar(100) NOT NULL COMMENT 'Numéro de commande',
  `sku` varchar(100) NOT NULL COMMENT 'Référence SKU de l''article',
  `expected_quantity` int(10) UNSIGNED NOT NULL COMMENT 'Quantité théoriquement attendue',
  `imported_at` datetime DEFAULT current_timestamp() COMMENT 'Date et heure de l''import effectif',
  `imported_by_user_id` int(10) UNSIGNED DEFAULT NULL COMMENT 'Utilisateur ayant effectué l''import',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Table des exports théoriques attendus par site et semaine';

-- --------------------------------------------------------

--
-- Structure de la table `users`
--

CREATE TABLE `users` (
  `id` int(10) UNSIGNED NOT NULL,
  `username` varchar(50) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `email` varchar(100) NOT NULL,
  `first_name` varchar(50) DEFAULT NULL,
  `last_name` varchar(50) DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `site_id` int(10) UNSIGNED DEFAULT NULL COMMENT 'ID du site auquel cet utilisateur est principalement rattaché'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Table des utilisateurs';

--
-- Déchargement des données de la table `users`
--

INSERT INTO `users` (`id`, `username`, `password_hash`, `email`, `first_name`, `last_name`, `is_active`, `created_at`, `updated_at`, `site_id`) VALUES
(1, 'admin', '$2y$10$l8Sp3kOnrh/tm/Q6WQi68OmPflP0sitCm6LPzIlbjZ64JiaVnH.yO', 'admin@example.com', 'Admin', 'User', 1, '2025-05-10 23:17:10', '2025-05-11 02:12:36', NULL),
(4, 'Moalla Issam', '$2y$10$j0nsOhsCLoTmQXyJ7tZiC.bnKMfebt6JQE/9t8RXgid0RXsAWPhiq', 'moalla.issam@gmail.com', 'Issam', 'Moalla', 1, '2025-05-12 20:09:03', '2025-05-24 14:59:37', 2),
(5, 'Moalla Issam 2', '$2y$10$pJ7hGJyP1SO3ifAQknnIhOOSlBcYoqYP04oLf7cFiHwf3xe.8vTCG', 'User3@gmail.com', 'Issam', 'Moalla', 1, '2025-05-12 21:47:50', '2025-05-23 12:32:11', 2),
(6, 'User4', '$2y$10$JMbUGGuiwSXxltlxaL6rpOSgimB7zIl2Sh.gt4sEXrBCux9uLhBf2', 'user4@mondomaine.com', 'user4', 'User4', 1, '2025-05-12 22:46:15', '2025-05-24 13:52:47', 1);

-- --------------------------------------------------------

--
-- Structure de la table `user_roles`
--

CREATE TABLE `user_roles` (
  `user_id` int(10) UNSIGNED NOT NULL,
  `role_id` int(10) UNSIGNED NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Table de liaison utilisateurs-rôles';

--
-- Déchargement des données de la table `user_roles`
--

INSERT INTO `user_roles` (`user_id`, `role_id`) VALUES
(1, 1),
(4, 2),
(5, 3),
(6, 2);

--
-- Index pour les tables déchargées
--

--
-- Index pour la table `colis`
--
ALTER TABLE `colis`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `package_number` (`package_number`),
  ADD KEY `scanned_by_user_id` (`scanned_by_user_id`),
  ADD KEY `idx_colis_palette_id` (`palette_id`),
  ADD KEY `idx_colis_of_number` (`of_number`),
  ADD KEY `idx_colis_order_number` (`order_number`),
  ADD KEY `idx_colis_sku` (`sku`),
  ADD KEY `idx_colis_parent_id` (`parent_colis_id`);

--
-- Index pour la table `dynamic_counters`
--
ALTER TABLE `dynamic_counters`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `counter_key` (`counter_key`);

--
-- Index pour la table `packing_lists`
--
ALTER TABLE `packing_lists`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `reference` (`reference`),
  ADD KEY `created_by_user_id` (`created_by_user_id`),
  ADD KEY `closed_by_user_id` (`closed_by_user_id`),
  ADD KEY `fk_packing_lists_site_id` (`site_id`);

--
-- Index pour la table `palettes`
--
ALTER TABLE `palettes`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `code` (`code`),
  ADD KEY `created_by_user_id` (`created_by_user_id`),
  ADD KEY `opened_by_user_id` (`opened_by_user_id`),
  ADD KEY `closed_by_user_id` (`closed_by_user_id`),
  ADD KEY `idx_palettes_packing_list_id` (`packing_list_id`),
  ADD KEY `idx_palettes_status` (`status`);

--
-- Index pour la table `permissions`
--
ALTER TABLE `permissions`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `name` (`name`);

--
-- Index pour la table `roles`
--
ALTER TABLE `roles`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `name` (`name`);

--
-- Index pour la table `role_permissions`
--
ALTER TABLE `role_permissions`
  ADD PRIMARY KEY (`role_id`,`permission_id`),
  ADD KEY `permission_id` (`permission_id`);

--
-- Index pour la table `settings`
--
ALTER TABLE `settings`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `setting_key` (`setting_key`);

--
-- Index pour la table `sites`
--
ALTER TABLE `sites`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `code` (`code`);

--
-- Index pour la table `theoretical_exports`
--
ALTER TABLE `theoretical_exports`
  ADD PRIMARY KEY (`id`),
  ADD KEY `imported_by_user_id` (`imported_by_user_id`),
  ADD KEY `idx_theoretical_site_week` (`site_id`,`import_year`,`import_week`),
  ADD KEY `idx_theoretical_lookup_key` (`site_id`,`import_year`,`import_week`,`of_number`,`order_number`,`sku`);

--
-- Index pour la table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `username` (`username`),
  ADD UNIQUE KEY `email` (`email`),
  ADD KEY `fk_users_site_id` (`site_id`);

--
-- Index pour la table `user_roles`
--
ALTER TABLE `user_roles`
  ADD PRIMARY KEY (`user_id`,`role_id`),
  ADD KEY `role_id` (`role_id`);

--
-- AUTO_INCREMENT pour les tables déchargées
--

--
-- AUTO_INCREMENT pour la table `colis`
--
ALTER TABLE `colis`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=26;

--
-- AUTO_INCREMENT pour la table `dynamic_counters`
--
ALTER TABLE `dynamic_counters`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=13;

--
-- AUTO_INCREMENT pour la table `packing_lists`
--
ALTER TABLE `packing_lists`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT pour la table `palettes`
--
ALTER TABLE `palettes`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=11;

--
-- AUTO_INCREMENT pour la table `permissions`
--
ALTER TABLE `permissions`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=42;

--
-- AUTO_INCREMENT pour la table `roles`
--
ALTER TABLE `roles`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT pour la table `settings`
--
ALTER TABLE `settings`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT pour la table `sites`
--
ALTER TABLE `sites`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT pour la table `theoretical_exports`
--
ALTER TABLE `theoretical_exports`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `users`
--
ALTER TABLE `users`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- Contraintes pour les tables déchargées
--

--
-- Contraintes pour la table `colis`
--
ALTER TABLE `colis`
  ADD CONSTRAINT `colis_ibfk_1` FOREIGN KEY (`palette_id`) REFERENCES `palettes` (`id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `colis_ibfk_2` FOREIGN KEY (`scanned_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `colis_ibfk_3` FOREIGN KEY (`parent_colis_id`) REFERENCES `colis` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Contraintes pour la table `packing_lists`
--
ALTER TABLE `packing_lists`
  ADD CONSTRAINT `fk_packing_lists_site_id` FOREIGN KEY (`site_id`) REFERENCES `sites` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `packing_lists_ibfk_1` FOREIGN KEY (`created_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `packing_lists_ibfk_2` FOREIGN KEY (`closed_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;

--
-- Contraintes pour la table `palettes`
--
ALTER TABLE `palettes`
  ADD CONSTRAINT `palettes_ibfk_1` FOREIGN KEY (`packing_list_id`) REFERENCES `packing_lists` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `palettes_ibfk_2` FOREIGN KEY (`created_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `palettes_ibfk_3` FOREIGN KEY (`opened_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `palettes_ibfk_4` FOREIGN KEY (`closed_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;

--
-- Contraintes pour la table `role_permissions`
--
ALTER TABLE `role_permissions`
  ADD CONSTRAINT `role_permissions_ibfk_1` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `role_permissions_ibfk_2` FOREIGN KEY (`permission_id`) REFERENCES `permissions` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Contraintes pour la table `theoretical_exports`
--
ALTER TABLE `theoretical_exports`
  ADD CONSTRAINT `theoretical_exports_ibfk_1` FOREIGN KEY (`site_id`) REFERENCES `sites` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `theoretical_exports_ibfk_2` FOREIGN KEY (`imported_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;

--
-- Contraintes pour la table `users`
--
ALTER TABLE `users`
  ADD CONSTRAINT `fk_users_site_id` FOREIGN KEY (`site_id`) REFERENCES `sites` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;

--
-- Contraintes pour la table `user_roles`
--
ALTER TABLE `user_roles`
  ADD CONSTRAINT `user_roles_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `user_roles_ibfk_2` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
