<?php
// src/Models/ColisBlc.php

namespace App\Models;

use PDO;
use PDOException;
use DateTime;

/**
 * BLC AMF attribué colis par colis : on coche des colis et on leur donne un BLC commun.
 * - Un colis a au plus un BLC ; une commande peut avoir plusieurs BLC ; un BLC peut regrouper plusieurs commandes.
 * - Un utilisateur ne voit et ne modifie que les colis des Packing Lists de son site.
 * Colis concernés : colis produits (simples ou fils de groupage) ; les colis parents (groupages) n'ont pas de BLC.
 */
class ColisBlc
{
    public const MAX_LENGTH = 6;

    /** Un N° de BLC AMF est un nombre : chiffres uniquement (6 max), sans lettre ni symbole. */
    public static function isValidNumber(string $blc): bool
    {
        return preg_match('/^[0-9]{1,' . self::MAX_LENGTH . '}$/', $blc) === 1;
    }

    public const POSTAL_MAX_LENGTH = 20;

    /** Code postal de livraison saisi : majuscules, espaces multiples réduits. */
    public static function normalizePostalCode(string $cp): string
    {
        return strtoupper(preg_replace('/\s+/', ' ', trim($cp)));
    }

    /**
     * Code postal de livraison plausible, France ou étranger (69100, B-9260, 4795-545, KT13 8EX) :
     * lettres, chiffres, espace et tiret, au moins un chiffre. Refuse « . », « - », « xx », « TANGER »…
     */
    public static function isValidPostalCode(string $cp): bool
    {
        return strlen($cp) <= self::POSTAL_MAX_LENGTH
            && preg_match('/^[A-Z0-9][A-Z0-9 -]*$/', $cp) === 1
            && preg_match('/[0-9]/', $cp) === 1;
    }

    // Palette du colis, ou celle de son parent pour un colis fils.
    private const FROM = "FROM colis c
                LEFT JOIN colis par ON par.id = c.parent_colis_id
                JOIN palettes p ON p.id = COALESCE(c.palette_id, par.palette_id)
                JOIN packing_lists pl ON pl.id = p.packing_list_id";

    /**
     * Colis du site, groupés par commande (tri : expédition récente, commande, ligne, colis).
     * @param array $filters date_from, date_to (Y-m-d, date d'expédition de la PL),
     *                       q (commande, client, code postal, colis, OF, BLC), blc_status ('' | 'missing' | 'filled'),
     *                       blc (N° de BLC exact : colis de ce BLC uniquement)
     */
    public static function getColis(int $siteId, array $filters = []): array
    {
        $where = ["c.type <> 'parent'", "pl.site_id = :site"];
        $params = [':site' => $siteId];
        if (!empty($filters['date_from'])) { $where[] = "pl.ship_date >= :dfrom"; $params[':dfrom'] = $filters['date_from']; }
        if (!empty($filters['date_to']))   { $where[] = "pl.ship_date <= :dto";   $params[':dto'] = $filters['date_to']; }
        if (($filters['q'] ?? '') !== '') {
            $like = '%' . addcslashes($filters['q'], '%_\\') . '%';
            $cols = ['c.order_number', 'c.client_name', 'c.postal_code', 'c.package_number', 'c.of_number', 'cb.blc_amf'];
            $or = [];
            foreach ($cols as $i => $col) { $or[] = "$col LIKE :q$i"; $params[":q$i"] = $like; }
            $where[] = '(' . implode(' OR ', $or) . ')';
        }
        if (($filters['blc_status'] ?? '') === 'missing') $where[] = "cb.blc_amf IS NULL";
        if (($filters['blc_status'] ?? '') === 'filled')  $where[] = "cb.blc_amf IS NOT NULL";
        if (($filters['blc'] ?? '') !== '') { $where[] = "cb.blc_amf = :blc"; $params[':blc'] = $filters['blc']; }

        $sql = "SELECT c.id, c.package_number, par.package_number AS groupage_number, c.order_number, c.line_number,
                       TRIM(COALESCE(c.client_name, '')) AS client_name, TRIM(COALESCE(c.postal_code, '')) AS postal_code,
                       c.of_number, c.internal_reference, c.article_reference, c.label, c.sku, c.quantity, c.unit,
                       pl.reference AS pl_reference, pl.ship_date, p.code AS palette_code,
                       cb.blc_amf, cb.delivery_postal_code, cb.updated_at, u.username AS updated_by_name
                " . self::FROM . "
                LEFT JOIN blc_amf cb ON cb.colis_id = c.id
                LEFT JOIN users u ON u.id = cb.updated_by_user_id
                WHERE " . implode(' AND ', $where) . "
                ORDER BY pl.ship_date DESC, c.order_number DESC, c.line_number + 0, c.line_number, c.package_number";
        try {
            $stmt = getPDO()->prepare($sql);
            $stmt->execute($params);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Erreur ColisBlc::getColis site {$siteId}: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Récapitulatif d'un BLC sur le site : colis + synthèse (commande, client, quantités, PL, palettes, saisie).
     * @return array|null ['blc', 'lines', 'summary'] ou null si aucun colis du site ne porte ce BLC
     */
    public static function getBlcDetail(string $blc, int $siteId): ?array
    {
        $lines = self::getColis($siteId, ['blc' => $blc]);
        if (!$lines) return null;
        // Ordre de lecture d'un bon de livraison : commande, ligne, colis
        usort($lines, fn($a, $b) => [(string)$a['order_number'], (int)$a['line_number'], (string)$a['line_number'], $a['package_number']]
                                <=> [(string)$b['order_number'], (int)$b['line_number'], (string)$b['line_number'], $b['package_number']]);
        $distinct = fn(string $key) => array_values(array_unique(array_filter(array_map(fn($l) => (string)($l[$key] ?? ''), $lines), 'strlen')));
        $dates = array_column($lines, 'updated_at');
        return [
            'blc' => $blc,
            'lines' => $lines,
            'summary' => [
                'orders' => $distinct('order_number'),
                'clients' => $distinct('client_name'),
                'postal_codes' => $distinct('postal_code'),
                'delivery_postal_codes' => $distinct('delivery_postal_code'),
                'nb_colis' => count($lines),
                'nb_lines' => count(array_unique(array_map(fn($l) => $l['order_number'] . '/' . $l['line_number'], $lines))),
                'total_qty' => array_sum(array_map(fn($l) => is_numeric($l['quantity']) ? (float)$l['quantity'] : 0, $lines)),
                'pl_references' => $distinct('pl_reference'),
                'palette_codes' => $distinct('palette_code'),
                'ship_dates' => $distinct('ship_date'),
                'users' => $distinct('updated_by_name'),
                'first_at' => min($dates),
                'last_at' => max($dates),
            ],
        ];
    }

    /**
     * Semaines d'expédition (ISO) des PL du site, la plus récente en premier.
     * @return array [['year' => int, 'week' => int, 'nb_pl' => int, 'nb_pal' => int], ...]
     */
    public static function getShipWeeks(int $siteId): array
    {
        try {
            $stmt = getPDO()->prepare("SELECT pl.ship_date, (SELECT COUNT(*) FROM palettes p WHERE p.packing_list_id = pl.id) AS nb_pal
                                       FROM packing_lists pl WHERE pl.ship_date IS NOT NULL AND pl.site_id = :site");
            $stmt->execute([':site' => $siteId]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Erreur ColisBlc::getShipWeeks: " . $e->getMessage());
            return [];
        }
        $weeks = [];
        foreach ($rows as $row) {
            $d = new DateTime($row['ship_date']);
            $key = $d->format('o-\WW');
            $weeks[$key] ??= ['year' => (int)$d->format('o'), 'week' => (int)$d->format('W'), 'nb_pl' => 0, 'nb_pal' => 0];
            $weeks[$key]['nb_pl']++;
            $weeks[$key]['nb_pal'] += (int)$row['nb_pal'];
        }
        krsort($weeks);
        return array_values($weeks);
    }

    /**
     * Attribue le BLC aux colis donnés (remplace leur BLC éventuel).
     * Le N° est unique tous sites confondus : s'il est déjà porté par d'autres colis de ce site, il faut $addToExisting
     * (ajout confirmé au groupe existant) ; s'il est porté par des colis d'un autre site, c'est toujours refusé.
     * $deliveryPostalCode : code postal de livraison confirmé, appliqué à TOUT le BLC (un seul code par BLC).
     * @return array ['status' => ok|invalid|exists|duplicate|error, 'message' => string, 'count' => int, 'replaced' => int]
     */
    public static function assign(array $colisIds, string $blc, string $deliveryPostalCode, int $siteId, ?int $userId, bool $addToExisting = false): array
    {
        $colisIds = self::cleanIds($colisIds);
        if (!$colisIds) return ['status' => 'invalid', 'message' => 'Aucun colis sélectionné.'];
        $pdo = getPDO();
        try {
            $pdo->beginTransaction();
            $selected = self::fetchSelected($pdo, $colisIds, $siteId);
            if (count($selected) !== count($colisIds)) {
                $pdo->rollBack();
                return ['status' => 'invalid', 'message' => 'Certains colis sélectionnés sont introuvables, sont des groupages ou n\'appartiennent pas à votre site.'];
            }

            // Un N° de BLC est unique, tous sites confondus : il ne désigne qu'un seul groupe de colis.
            // FOR UPDATE verrouille aussi l'index du N° : deux saisies simultanées du même N° ne passent pas toutes les deux.
            $used = $pdo->prepare("SELECT cb.colis_id, TRIM(COALESCE(c.order_number, '')) AS order_number, pl.site_id, cb.delivery_postal_code
                                   FROM blc_amf cb
                                   JOIN colis c ON c.id = cb.colis_id
                                   LEFT JOIN colis par ON par.id = c.parent_colis_id
                                   LEFT JOIN palettes p ON p.id = COALESCE(c.palette_id, par.palette_id)
                                   LEFT JOIN packing_lists pl ON pl.id = p.packing_list_id
                                   WHERE cb.blc_amf = ? FOR UPDATE");
            $used->execute([$blc]);
            $others = array_filter($used->fetchAll(PDO::FETCH_ASSOC), fn($r) => !in_array((int)$r['colis_id'], $colisIds, true));
            if ($others) {
                if (array_filter($others, fn($r) => (int)$r['site_id'] !== $siteId)) {
                    $pdo->rollBack();
                    return ['status' => 'duplicate', 'message' => "Le BL Tunisie « {$blc} » est déjà utilisé sur un autre site. Un N° de BL Tunisie ne peut être utilisé qu'une seule fois."];
                }
                if (!$addToExisting) {
                    $pdo->rollBack();
                    $usedOrders = array_values(array_unique(array_filter(array_column($others, 'order_number'), 'strlen')));
                    $usedCps = array_values(array_unique(array_filter(array_map('strval', array_column($others, 'delivery_postal_code')), 'strlen')));
                    $cpNote = $usedCps && $usedCps !== [$deliveryPostalCode]
                        ? "\nCode postal de livraison actuel : " . implode(', ', $usedCps) . " → il deviendra {$deliveryPostalCode} pour tout le BL Tunisie." : '';
                    return ['status' => 'exists', 'message' => "Le BL Tunisie « {$blc} » existe déjà sur " . count($others) . ' colis'
                        . ($usedOrders ? ' (commande ' . implode(', ', $usedOrders) . ')' : '') . '.' . $cpNote];
                }
            }

            $orders = array_values(array_unique(array_filter(array_map(fn($r) => (string)$r['order_number'], $selected), 'strlen')));
            $replaced = count(array_filter($selected, fn($r) => $r['blc_amf'] !== null && $r['blc_amf'] !== $blc));
            $stmt = $pdo->prepare("INSERT INTO blc_amf (colis_id, blc_amf, delivery_postal_code, updated_at, updated_by_user_id) VALUES (:c, :b, :cp, NOW(), :u)
                                   ON DUPLICATE KEY UPDATE blc_amf = VALUES(blc_amf), delivery_postal_code = VALUES(delivery_postal_code),
                                                           updated_at = NOW(), updated_by_user_id = VALUES(updated_by_user_id)");
            foreach ($colisIds as $id) {
                $stmt->bindValue(':c', $id, PDO::PARAM_INT);
                $stmt->bindValue(':b', $blc);
                $stmt->bindValue(':cp', $deliveryPostalCode);
                $stmt->bindValue(':u', $userId, $userId === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
                $stmt->execute();
            }
            // Un seul code postal de livraison par BLC : les colis déjà dans ce BLC prennent le code confirmé.
            $sync = $pdo->prepare("UPDATE blc_amf SET delivery_postal_code = ? WHERE blc_amf = ? AND NOT (delivery_postal_code <=> ?)");
            $sync->execute([$deliveryPostalCode, $blc, $deliveryPostalCode]);
            // N° de BL Tunisie recopié sur le colis (colonne colis.bl_tunisie), dans la même transaction.
            $in = implode(',', array_fill(0, count($colisIds), '?'));
            $pdo->prepare("UPDATE colis SET bl_tunisie = ? WHERE id IN ($in)")->execute(array_merge([$blc], $colisIds));
            $pdo->commit();
            $ordersLabel = count($orders) === 1 ? "de la commande {$orders[0]}" : (count($orders) > 1 ? 'des commandes ' . implode(', ', $orders) : '');
            return ['status' => 'ok', 'message' => trim(count($colisIds) . " colis {$ordersLabel}") . " : BL Tunisie « {$blc} » attribué, livraison CP {$deliveryPostalCode}"
                     . ($replaced ? ", dont {$replaced} qui avaient un autre BL Tunisie" : '') . '.', 'count' => count($colisIds), 'replaced' => $replaced];
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log("Erreur ColisBlc::assign: " . $e->getMessage());
            return ['status' => 'error', 'message' => 'Erreur lors de l\'enregistrement du BL Tunisie.'];
        }
    }

    /**
     * Retire le BLC des colis donnés (limités au site).
     * @return int|false nombre de colis dont le BLC a été retiré
     */
    public static function remove(array $colisIds, int $siteId): int|false
    {
        $colisIds = self::cleanIds($colisIds);
        if (!$colisIds) return 0;
        $in = implode(',', array_fill(0, count($colisIds), '?'));
        $pdo = getPDO();
        try {
            $pdo->beginTransaction();
            // Colis du site uniquement : la colonne colis.bl_tunisie est vidée en même temps que le BL est retiré.
            $mine = $pdo->prepare("SELECT c.id " . self::FROM . " WHERE c.id IN ($in) AND pl.site_id = ? FOR UPDATE");
            $mine->execute(array_merge($colisIds, [$siteId]));
            $ids = array_map('intval', $mine->fetchAll(PDO::FETCH_COLUMN));
            if (!$ids) { $pdo->commit(); return 0; }
            $inMine = implode(',', array_fill(0, count($ids), '?'));
            $stmt = $pdo->prepare("DELETE FROM blc_amf WHERE colis_id IN ($inMine)");
            $stmt->execute($ids);
            $removed = $stmt->rowCount();
            $pdo->prepare("UPDATE colis SET bl_tunisie = NULL WHERE id IN ($inMine) AND bl_tunisie IS NOT NULL")->execute($ids);
            $pdo->commit();
            return $removed;
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log("Erreur ColisBlc::remove: " . $e->getMessage());
            return false;
        }
    }

    /**
     * BLC des colis donnés (pour les exports).
     * @return array [colis_id => blc_amf]
     */
    public static function getMap(array $colisIds): array
    {
        $colisIds = self::cleanIds($colisIds);
        if (!$colisIds) return [];
        try {
            $in = implode(',', array_fill(0, count($colisIds), '?'));
            $stmt = getPDO()->prepare("SELECT colis_id, blc_amf FROM blc_amf WHERE colis_id IN ($in)");
            $stmt->execute($colisIds);
            return $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
        } catch (PDOException $e) {
            error_log("Erreur ColisBlc::getMap: " . $e->getMessage());
            return [];
        }
    }

    private static function cleanIds(array $ids): array
    {
        return array_values(array_unique(array_filter(array_map('intval', $ids), fn($id) => $id > 0)));
    }

    /** Colis sélectionnés appartenant au site (hors groupages), verrouillés pour la transaction. */
    private static function fetchSelected(PDO $pdo, array $colisIds, int $siteId): array
    {
        $in = implode(',', array_fill(0, count($colisIds), '?'));
        $stmt = $pdo->prepare("SELECT c.id, TRIM(COALESCE(c.order_number, '')) AS order_number, cb.blc_amf
                               " . self::FROM . "
                               LEFT JOIN blc_amf cb ON cb.colis_id = c.id
                               WHERE c.id IN ($in) AND c.type <> 'parent' AND pl.site_id = ?
                               FOR UPDATE");
        $stmt->execute(array_merge($colisIds, [$siteId]));
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
