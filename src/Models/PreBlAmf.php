<?php
// src/Models/PreBlAmf.php

namespace App\Models;

use PDO;
use PDOException;

/**
 * Pré-BL AMF (table ordre_bl, colonne pre_bl_amf) : regroupe un ou plusieurs BL Tunisie entiers.
 * - Un BL Tunisie a au plus un pré-BL AMF ; un pré-BL AMF peut contenir plusieurs BL Tunisie, de tous les sites.
 * - Le N° est unique : l'attribuer à des BL alors qu'il existe déjà ailleurs demande une confirmation (ajout au groupe).
 * - updated_at / updated_by_user_id de ordre_bl = attribution du pré-BL AMF.
 */
class PreBlAmf
{
    private const FROM = "FROM ordre_bl ob
                JOIN colis c ON c.id = ob.colis_id
                LEFT JOIN colis par ON par.id = c.parent_colis_id
                LEFT JOIN palettes p ON p.id = COALESCE(c.palette_id, par.palette_id)
                LEFT JOIN packing_lists pl ON pl.id = p.packing_list_id
                LEFT JOIN sites s ON s.id = pl.site_id";

    /**
     * BL Tunisie (tous sites), un par ligne, avec leur pré-BL AMF éventuel.
     * @param array $filters status ('' | 'missing' | 'filled'), q (BL, pré-BL, commande, client, CP), site_id
     */
    public static function getBlTunisie(array $filters = []): array
    {
        $where = ['ob.bl_tunisie IS NOT NULL'];
        $params = [];
        if (!empty($filters['site_id'])) { $where[] = 'pl.site_id = :site'; $params[':site'] = (int)$filters['site_id']; }
        $having = [];
        if (($filters['status'] ?? '') === 'missing') $having[] = 'pre_bl_amf IS NULL';
        if (($filters['status'] ?? '') === 'filled')  $having[] = 'pre_bl_amf IS NOT NULL';
        if (!empty($filters['date_from'])) {
            $having[] = 'MIN(pl.ship_date) BETWEEN :d_from AND :d_to';
            $params[':d_from'] = $filters['date_from']; $params[':d_to'] = $filters['date_to'];
        }
        if (($filters['q'] ?? '') !== '') {
            $like = '%' . addcslashes($filters['q'], '%_\\') . '%';
            $or = [];
            foreach (['ob.bl_tunisie', 'ob.pre_bl_amf', 'c.order_number', 'c.client_name', 'ob.delivery_postal_code'] as $i => $col) {
                $or[] = "$col LIKE :q$i"; $params[":q$i"] = $like;
            }
            $where[] = '(' . implode(' OR ', $or) . ')';
        }
        $sql = "SELECT ob.bl_tunisie,
                       GROUP_CONCAT(DISTINCT s.code ORDER BY s.code SEPARATOR ', ') AS sites,
                       MIN(pl.site_id) AS site_id,
                       GROUP_CONCAT(DISTINCT TRIM(c.order_number) ORDER BY c.order_number SEPARATOR ', ') AS orders,
                       GROUP_CONCAT(DISTINCT TRIM(c.client_name) ORDER BY c.client_name SEPARATOR ', ') AS clients,
                       GROUP_CONCAT(DISTINCT ob.delivery_postal_code ORDER BY ob.delivery_postal_code SEPARATOR ', ') AS delivery_postal_codes,
                       COUNT(*) AS nb_colis,
                       SUM(c.quantity) AS total_qty,
                       MIN(pl.ship_date) AS ship_date,
                       MAX(ob.bl_tunisie_at) AS bl_at,
                       GROUP_CONCAT(DISTINCT ub.username SEPARATOR ', ') AS bl_by,
                       MAX(ob.pre_bl_amf) AS pre_bl_amf,
                       COUNT(DISTINCT ob.pre_bl_amf) AS nb_pre_bl,
                       MAX(ob.updated_at) AS pre_bl_at,
                       GROUP_CONCAT(DISTINCT up.username SEPARATOR ', ') AS pre_bl_by
                " . self::FROM . "
                LEFT JOIN users ub ON ub.id = ob.bl_tunisie_by_user_id
                LEFT JOIN users up ON up.id = ob.updated_by_user_id
                WHERE " . implode(' AND ', $where) . "
                GROUP BY ob.bl_tunisie
                " . ($having ? 'HAVING ' . implode(' AND ', $having) : '') . "
                ORDER BY (MAX(ob.pre_bl_amf) IS NULL) DESC, MIN(pl.ship_date) DESC, ob.bl_tunisie DESC";
        try {
            $stmt = getPDO()->prepare($sql);
            $stmt->execute($params);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log('Erreur PreBlAmf::getBlTunisie: ' . $e->getMessage());
            return [];
        }
    }

    /** Pré-BL AMF portés par des colis sans BL Tunisie (saisies antérieures, ex. 1928) : [['pre_bl_amf', 'nb_colis', 'orders'], ...] */
    /**
     * Semaines d'expédition (ISO) des BL Tunisie et des pré-BL sans BL Tunisie (date = 1re expédition de leurs colis), la plus récente en premier.
     * @return array [['year' => int, 'week' => int, 'nb_bl' => BL Tunisie, 'nb_pre_only' => pré-BL sans BL Tunisie], ...]
     */
    public static function getShipWeeks(?int $siteId = null): array
    {
        try {
            $stmt = getPDO()->prepare("SELECT MIN(pl.ship_date) AS ship_date, MAX(ob.bl_tunisie IS NOT NULL) AS is_bl " . self::FROM . "
                                       WHERE (ob.bl_tunisie IS NOT NULL OR ob.pre_bl_amf IS NOT NULL)" . ($siteId ? ' AND pl.site_id = :site' : '') . "
                                       GROUP BY IF(ob.bl_tunisie IS NULL, CONCAT('P', ob.pre_bl_amf), CONCAT('B', ob.bl_tunisie))");
            $stmt->execute($siteId ? [':site' => $siteId] : []);
            $groups = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log('Erreur PreBlAmf::getShipWeeks: ' . $e->getMessage());
            return [];
        }
        $weeks = [];
        foreach ($groups as $g) {
            if (!$g['ship_date']) continue;
            $d = new \DateTime($g['ship_date']);
            $key = $d->format('o-\WW');
            $weeks[$key] ??= ['year' => (int)$d->format('o'), 'week' => (int)$d->format('W'), 'nb_bl' => 0, 'nb_pre_only' => 0];
            $weeks[$key][(int)$g['is_bl'] ? 'nb_bl' : 'nb_pre_only']++;
        }
        krsort($weeks);
        return array_values($weeks);
    }

    public static function getWithoutBlTunisie(array $filters = []): array
    {
        $where = ['ob.bl_tunisie IS NULL', 'ob.pre_bl_amf IS NOT NULL'];
        $params = [];
        if (!empty($filters['site_id'])) { $where[] = 'pl.site_id = :site'; $params[':site'] = (int)$filters['site_id']; }
        if (($filters['q'] ?? '') !== '') {
            $like = '%' . addcslashes($filters['q'], '%_\\') . '%';
            $or = [];
            foreach (['ob.pre_bl_amf', 'c.order_number', 'c.client_name', 'ob.delivery_postal_code'] as $i => $col) {
                $or[] = "$col LIKE :q$i"; $params[":q$i"] = $like;
            }
            $where[] = '(' . implode(' OR ', $or) . ')';
        }
        $having = '';
        if (!empty($filters['date_from'])) {
            $having = 'HAVING MIN(pl.ship_date) BETWEEN :d_from AND :d_to';
            $params[':d_from'] = $filters['date_from']; $params[':d_to'] = $filters['date_to'];
        }
        try {
            $stmt = getPDO()->prepare("SELECT ob.pre_bl_amf, COUNT(*) AS nb_colis, SUM(c.quantity) AS total_qty, MIN(pl.ship_date) AS ship_date,
                                           GROUP_CONCAT(DISTINCT s.code ORDER BY s.code SEPARATOR ', ') AS sites,
                                           GROUP_CONCAT(DISTINCT TRIM(c.order_number) ORDER BY c.order_number SEPARATOR ', ') AS orders,
                                           GROUP_CONCAT(DISTINCT TRIM(c.client_name) ORDER BY c.client_name SEPARATOR ', ') AS clients,
                                           GROUP_CONCAT(DISTINCT ob.delivery_postal_code ORDER BY ob.delivery_postal_code SEPARATOR ', ') AS delivery_postal_codes,
                                           MAX(ob.updated_at) AS pre_bl_at,
                                           GROUP_CONCAT(DISTINCT up.username SEPARATOR ', ') AS pre_bl_by
                                    " . self::FROM . "
                                    LEFT JOIN users up ON up.id = ob.updated_by_user_id
                                    WHERE " . implode(' AND ', $where) . "
                                    GROUP BY ob.pre_bl_amf $having ORDER BY MAX(ob.updated_at) DESC, ob.pre_bl_amf DESC");
            $stmt->execute($params);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log('Erreur PreBlAmf::getWithoutBlTunisie: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Attribue le pré-BL AMF à tous les colis des BL Tunisie donnés.
     * @return array ['status' => ok|invalid|exists|error, 'message' => string]
     */
    public static function assign(array $blTunisie, string $preBl, ?int $userId, bool $addToExisting = false): array
    {
        $bls = self::cleanBls($blTunisie);
        if (!$bls) return ['status' => 'invalid', 'message' => 'Aucun BL Tunisie sélectionné.'];
        $pdo = getPDO();
        $in = implode(',', array_fill(0, count($bls), '?'));
        try {
            $pdo->beginTransaction();
            $sel = $pdo->prepare("SELECT ob.bl_tunisie, ob.pre_bl_amf FROM ordre_bl ob WHERE ob.bl_tunisie IN ($in) FOR UPDATE");
            $sel->execute($bls);
            $rows = $sel->fetchAll(PDO::FETCH_ASSOC);
            $found = array_values(array_unique(array_column($rows, 'bl_tunisie')));
            if (count($found) !== count($bls)) {
                $pdo->rollBack();
                return ['status' => 'invalid', 'message' => 'BL Tunisie introuvable : ' . implode(', ', array_diff($bls, $found)) . '.'];
            }
            // N° de pré-BL déjà utilisé par d'autres BL Tunisie (ou des colis sans BL Tunisie) : confirmation pour y ajouter ces BL
            $used = $pdo->prepare("SELECT COALESCE(ob.bl_tunisie, '') AS bl_tunisie, COUNT(*) AS n FROM ordre_bl ob WHERE ob.pre_bl_amf = ? GROUP BY 1 FOR UPDATE");
            $used->execute([$preBl]);
            $others = array_filter($used->fetchAll(PDO::FETCH_ASSOC), fn($r) => !in_array($r['bl_tunisie'], $bls, true));
            if ($others && !$addToExisting) {
                $pdo->rollBack();
                $labels = array_map(fn($r) => $r['bl_tunisie'] !== '' ? 'BL ' . $r['bl_tunisie'] : $r['n'] . ' colis sans BL Tunisie', $others);
                return ['status' => 'exists', 'message' => "Le pré-BL AMF « {$preBl} » existe déjà (" . implode(', ', $labels) . ').'];
            }
            $replaced = array_values(array_unique(array_filter(array_map(fn($r) => (string)$r['pre_bl_amf'], $rows), fn($v) => $v !== '' && $v !== $preBl)));
            $upd = $pdo->prepare("UPDATE ordre_bl SET pre_bl_amf = ?, updated_at = NOW(), updated_by_user_id = ? WHERE bl_tunisie IN ($in)");
            $upd->execute(array_merge([$preBl, $userId], $bls));
            $pdo->commit();
            return ['status' => 'ok', 'message' => count($bls) . ' BL Tunisie (' . implode(', ', $bls) . ", " . count($rows) . " colis) : pré-BL AMF « {$preBl} » attribué"
                . ($replaced ? ' (remplace ' . implode(', ', $replaced) . ')' : '') . '.'];
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('Erreur PreBlAmf::assign: ' . $e->getMessage());
            return ['status' => 'error', 'message' => 'Erreur lors de l\'enregistrement du pré-BL AMF.'];
        }
    }

    /** Retire le pré-BL AMF des BL Tunisie donnés. @return int|false nombre de colis modifiés */
    public static function remove(array $blTunisie): int|false
    {
        $bls = self::cleanBls($blTunisie);
        if (!$bls) return 0;
        $in = implode(',', array_fill(0, count($bls), '?'));
        try {
            $stmt = getPDO()->prepare("UPDATE ordre_bl SET pre_bl_amf = NULL, updated_at = NULL, updated_by_user_id = NULL
                                       WHERE bl_tunisie IN ($in) AND pre_bl_amf IS NOT NULL");
            $stmt->execute($bls);
            return $stmt->rowCount();
        } catch (PDOException $e) {
            error_log('Erreur PreBlAmf::remove: ' . $e->getMessage());
            return false;
        }
    }

    private static function cleanBls(array $bls): array
    {
        return array_values(array_unique(array_filter(array_map(fn($b) => trim((string)$b), $bls), fn($b) => ColisBlc::isValidNumber($b))));
    }
}
