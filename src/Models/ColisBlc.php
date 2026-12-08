<?php
// src/Models/ColisBlc.php

namespace App\Models;

use PDO;
use PDOException;
use DateTime;

/**
 * BL Tunisie attribué colis par colis (table ordre_bl, colonne bl_tunisie) : on coche des colis et on leur donne un BL commun.
 * - Un colis a au plus un BL Tunisie ; une commande peut avoir plusieurs BL ; un BL peut regrouper plusieurs commandes.
 * - Un utilisateur ne voit et ne modifie que les colis des Packing Lists de son site.
 * - Le code postal de livraison est confirmé à la saisie du BL Tunisie (un seul par BL).
 * - Un colis dont le BL Tunisie est rattaché à un pré-BL AMF (ordre_bl.pre_bl_amf, voir PreBlAmf) ne peut plus changer de BL Tunisie.
 * - Colis saisis avant le BL Tunisie (pré-BL AMF sans BL Tunisie) : ils reçoivent leur BL Tunisie en gardant leur pré-BL,
 *   un BL Tunisie ne regroupant que des colis d'un même pré-BL.
 * Colis concernés : colis produits (simples ou fils de groupage) ; les colis parents (groupages) n'ont pas de BL.
 */
class ColisBlc
{
    public const MAX_LENGTH = 6;

    /** Un N° de BL (Tunisie ou pré-BL AMF) est un nombre : chiffres uniquement (6 max), sans lettre ni symbole. */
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
     * Clé 'blc_amf' = N° de BL Tunisie du colis (nom historique gardé pour la vue), 'pre_bl_amf' = son pré-BL AMF éventuel.
     * @param array $filters date_from, date_to (Y-m-d, date d'expédition de la PL),
     *                       q (commande, client, code postal, colis, OF, BL Tunisie, pré-BL, palette, PL), blc_status ('' | 'missing' | 'filled'),
     *                       blc (N° de BL Tunisie exact : colis de ce BL uniquement)
     */
    public static function getColis(?int $siteId, array $filters = []): array
    {
        // $siteId null : tous les sites (administrateur global uniquement, contrôlé par OrderBlcController).
        $where = ["c.type <> 'parent'"];
        $params = [];
        if ($siteId !== null) { $where[] = "pl.site_id = :site"; $params[':site'] = $siteId; }
        if (!empty($filters['date_from'])) { $where[] = "pl.ship_date >= :dfrom"; $params[':dfrom'] = $filters['date_from']; }
        if (!empty($filters['date_to']))   { $where[] = "pl.ship_date <= :dto";   $params[':dto'] = $filters['date_to']; }
        if (($filters['q'] ?? '') !== '') {
            $like = '%' . addcslashes($filters['q'], '%_\\') . '%';
            $cols = ['c.order_number', 'c.client_name', 'c.postal_code', 'c.package_number', 'c.of_number', 'ob.bl_tunisie', 'ob.pre_bl_amf',
                     'p.code', 'pl.reference'];
            $or = [];
            foreach ($cols as $i => $col) { $or[] = "$col LIKE :q$i"; $params[":q$i"] = $like; }
            $where[] = '(' . implode(' OR ', $or) . ')';
        }
        if (($filters['blc_status'] ?? '') === 'missing') $where[] = "ob.bl_tunisie IS NULL";
        if (($filters['blc_status'] ?? '') === 'filled')  $where[] = "ob.bl_tunisie IS NOT NULL";
        if (($filters['blc'] ?? '') !== '') { $where[] = "ob.bl_tunisie = :blc"; $params[':blc'] = $filters['blc']; }

        $sql = "SELECT c.id, c.package_number, par.package_number AS groupage_number, c.order_number, c.line_number,
                       TRIM(COALESCE(c.client_name, '')) AS client_name, TRIM(COALESCE(c.postal_code, '')) AS postal_code,
                       c.of_number, c.internal_reference, c.article_reference, c.label, c.sku, c.quantity, c.unit,
                       pl.reference AS pl_reference, pl.ship_date, p.code AS palette_code, pl.site_id, st.code AS site_code,
                       ob.bl_tunisie AS blc_amf, ob.pre_bl_amf, ob.delivery_postal_code,
                       ob.bl_tunisie_at AS updated_at, u.username AS updated_by_name
                " . self::FROM . "
                LEFT JOIN sites st ON st.id = pl.site_id
                LEFT JOIN ordre_bl ob ON ob.colis_id = c.id
                LEFT JOIN users u ON u.id = ob.bl_tunisie_by_user_id
                WHERE " . implode(' AND ', $where) . "
                ORDER BY pl.ship_date DESC, c.order_number DESC, c.line_number + 0, c.line_number, c.package_number";
        try {
            $stmt = getPDO()->prepare($sql);
            $stmt->execute($params);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Erreur ColisBlc::getColis site " . ($siteId ?? 'tous') . ": " . $e->getMessage());
            return [];
        }
    }

    /**
     * Récapitulatif d'un BL Tunisie sur le site : colis + synthèse (commande, client, quantités, PL, palettes, saisie).
     * @return array|null ['blc', 'lines', 'summary'] ou null si aucun colis du site ne porte ce BL
     */
    public static function getBlcDetail(string $blc, int $siteId): ?array
    {
        $lines = self::getColis($siteId, ['blc' => $blc]);
        if (!$lines) return null;
        // Ordre de lecture d'un bon de livraison : commande, ligne, colis
        usort($lines, fn($a, $b) => [(string)$a['order_number'], (int)$a['line_number'], (string)$a['line_number'], $a['package_number']]
                                <=> [(string)$b['order_number'], (int)$b['line_number'], (string)$b['line_number'], $b['package_number']]);
        $distinct = fn(string $key) => array_values(array_unique(array_filter(array_map(fn($l) => (string)($l[$key] ?? ''), $lines), 'strlen')));
        $dates = array_filter(array_column($lines, 'updated_at'));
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
                'first_at' => $dates ? min($dates) : null,
                'last_at' => $dates ? max($dates) : null,
            ],
        ];
    }

    /**
     * Semaines d'expédition (ISO) des PL du site, la plus récente en premier.
     * @return array [['year' => int, 'week' => int, 'nb_pl' => int, 'nb_pal' => int], ...]
     */
    public static function getShipWeeks(?int $siteId): array
    {
        try {
            // $siteId null : semaines de tous les sites.
            $stmt = getPDO()->prepare("SELECT pl.ship_date, (SELECT COUNT(*) FROM palettes p WHERE p.packing_list_id = pl.id) AS nb_pal
                                       FROM packing_lists pl WHERE pl.ship_date IS NOT NULL" . ($siteId !== null ? " AND pl.site_id = :site" : ''));
            $stmt->execute($siteId !== null ? [':site' => $siteId] : []);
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
     * Attribue le BL Tunisie aux colis donnés (remplace leur BL Tunisie éventuel).
     * Le N° est unique tous sites confondus : s'il est déjà porté par d'autres colis de ce site, il faut $addToExisting
     * (ajout confirmé au groupe existant) ; s'il est porté par des colis d'un autre site, c'est toujours refusé.
     * Refusé aussi si un colis sélectionné, ou le BL visé, est déjà rattaché à un pré-BL AMF.
     * $deliveryPostalCode : code postal de livraison confirmé, appliqué à TOUT le BL (un seul code par BL).
     * @return array ['status' => ok|invalid|exists|duplicate|locked|error, 'message' => string, 'count' => int, 'replaced' => int]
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
            // Colis dont le BL Tunisie est déjà dans un pré-BL AMF : leur BL Tunisie est figé
            $lockedRows = array_filter($selected, fn($r) => $r['pre_bl_amf'] !== null && $r['bl_tunisie'] !== null);
            if ($lockedRows) {
                $pdo->rollBack();
                $locked = array_values(array_unique(array_map(fn($r) => (string)$r['pre_bl_amf'], $lockedRows)));
                return ['status' => 'locked', 'message' => count($lockedRows) . " colis sélectionné(s) sont déjà dans le pré-BL AMF " . implode(', ', $locked)
                    . " : leur BL Tunisie ne peut plus être modifié. Retirez d'abord le pré-BL AMF."];
            }
            // Colis saisis avant le BL Tunisie (pré-BL AMF sans BL Tunisie) : ils reçoivent leur BL Tunisie et gardent leur pré-BL.
            // Un BL Tunisie ne doit appartenir qu'à un seul pré-BL : pas de mélange de pré-BL différents, ni avec des colis sans pré-BL.
            $selPre = array_values(array_unique(array_map(fn($r) => (string)$r['pre_bl_amf'], $selected)));
            if (count($selPre) > 1) {
                $pdo->rollBack();
                $labels = array_map(fn($p) => $p === '' ? 'sans pré-BL' : "pré-BL {$p}", $selPre);
                return ['status' => 'locked', 'message' => 'Les colis sélectionnés appartiennent à des pré-BL AMF différents (' . implode(', ', $labels)
                    . ') : un BL Tunisie ne peut regrouper que des colis d\'un même pré-BL. Sélectionnez-les séparément.'];
            }
            $legacyPre = $selPre[0];
            // Même colis : le N° de BL Tunisie doit être différent de son N° de pré-BL AMF.
            if ($legacyPre !== '' && $legacyPre === $blc) {
                $pdo->rollBack();
                return ['status' => 'invalid', 'message' => "Le N° de BL Tunisie doit être différent du N° de pré-BL AMF des colis sélectionnés ({$legacyPre})."];
            }

            // Un N° de BL Tunisie est unique, tous sites confondus : il ne désigne qu'un seul groupe de colis.
            // FOR UPDATE verrouille aussi l'index du N° : deux saisies simultanées du même N° ne passent pas toutes les deux.
            $used = $pdo->prepare("SELECT ob.colis_id, TRIM(COALESCE(c.order_number, '')) AS order_number, pl.site_id, ob.delivery_postal_code, ob.pre_bl_amf
                                   FROM ordre_bl ob
                                   JOIN colis c ON c.id = ob.colis_id
                                   LEFT JOIN colis par ON par.id = c.parent_colis_id
                                   LEFT JOIN palettes p ON p.id = COALESCE(c.palette_id, par.palette_id)
                                   LEFT JOIN packing_lists pl ON pl.id = p.packing_list_id
                                   WHERE ob.bl_tunisie = ? FOR UPDATE");
            $used->execute([$blc]);
            $others = array_filter($used->fetchAll(PDO::FETCH_ASSOC), fn($r) => !in_array((int)$r['colis_id'], $colisIds, true));
            if ($others) {
                if (array_filter($others, fn($r) => (int)$r['site_id'] !== $siteId)) {
                    $pdo->rollBack();
                    return ['status' => 'duplicate', 'message' => "Le BL Tunisie « {$blc} » est déjà utilisé sur un autre site. Un N° de BL Tunisie ne peut être utilisé qu'une seule fois."];
                }
                $otherPre = array_values(array_unique(array_filter(array_map(fn($r) => (string)$r['pre_bl_amf'], $others), 'strlen')));
                if ($otherPre) {
                    $pdo->rollBack();
                    return ['status' => 'locked', 'message' => "Le BL Tunisie « {$blc} » est déjà dans le pré-BL AMF " . implode(', ', $otherPre)
                        . " : on ne peut plus y ajouter de colis. Retirez d'abord le pré-BL AMF."];
                }
                if ($legacyPre !== '') {
                    $pdo->rollBack();
                    return ['status' => 'locked', 'message' => "Les colis sélectionnés sont dans le pré-BL AMF {$legacyPre} ; le BL Tunisie « {$blc} » existe déjà sur d'autres colis sans ce pré-BL. Choisissez un autre N° de BL Tunisie."];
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
            $replaced = count(array_filter($selected, fn($r) => $r['bl_tunisie'] !== null && $r['bl_tunisie'] !== $blc));
            $stmt = $pdo->prepare("INSERT INTO ordre_bl (colis_id, bl_tunisie, delivery_postal_code, bl_tunisie_at, bl_tunisie_by_user_id) VALUES (:c, :b, :cp, NOW(), :u)
                                   ON DUPLICATE KEY UPDATE bl_tunisie = VALUES(bl_tunisie), delivery_postal_code = VALUES(delivery_postal_code),
                                                           bl_tunisie_at = NOW(), bl_tunisie_by_user_id = VALUES(bl_tunisie_by_user_id)");
            foreach ($colisIds as $id) {
                $stmt->bindValue(':c', $id, PDO::PARAM_INT);
                $stmt->bindValue(':b', $blc);
                $stmt->bindValue(':cp', $deliveryPostalCode);
                $stmt->bindValue(':u', $userId, $userId === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
                $stmt->execute();
            }
            // Un seul code postal de livraison par BL : les colis déjà dans ce BL prennent le code confirmé.
            $sync = $pdo->prepare("UPDATE ordre_bl SET delivery_postal_code = ? WHERE bl_tunisie = ? AND NOT (delivery_postal_code <=> ?)");
            $sync->execute([$deliveryPostalCode, $blc, $deliveryPostalCode]);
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
     * Retire le BL Tunisie des colis donnés (limités au site ; $siteId null = tous les sites, administrateur global).
     * Les colis déjà dans un pré-BL AMF sont laissés tels quels.
     * @return array|false ['removed' => int, 'locked' => int] ou false en cas d'erreur
     */
    public static function remove(array $colisIds, ?int $siteId): array|false
    {
        $colisIds = self::cleanIds($colisIds);
        if (!$colisIds) return ['removed' => 0, 'locked' => 0];
        $in = implode(',', array_fill(0, count($colisIds), '?'));
        $pdo = getPDO();
        try {
            $pdo->beginTransaction();
            $mine = $pdo->prepare("SELECT ob.colis_id, ob.bl_tunisie, ob.pre_bl_amf " . self::FROM . "
                                   JOIN ordre_bl ob ON ob.colis_id = c.id
                                   WHERE c.id IN ($in)" . ($siteId !== null ? " AND pl.site_id = ?" : '') . " AND ob.bl_tunisie IS NOT NULL FOR UPDATE");
            $mine->execute($siteId !== null ? array_merge($colisIds, [$siteId]) : $colisIds);
            $rows = $mine->fetchAll(PDO::FETCH_ASSOC);
            $free = array_map(fn($r) => (int)$r['colis_id'], array_filter($rows, fn($r) => $r['pre_bl_amf'] === null));
            $locked = count($rows) - count($free);
            if ($free) {
                // Sans pré-BL AMF, la ligne ne porte plus rien : elle est supprimée.
                $inFree = implode(',', array_fill(0, count($free), '?'));
                $pdo->prepare("DELETE FROM ordre_bl WHERE colis_id IN ($inFree) AND pre_bl_amf IS NULL")->execute($free);
            }
            $pdo->commit();
            return ['removed' => count($free), 'locked' => $locked, 'removed_ids' => array_values($free)];
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log("Erreur ColisBlc::remove: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Pré-BL AMF des colis donnés (pour les exports XLSX / PDF des colis d'une PL).
     * @return array [colis_id => "pré-BL AMF"] (colis sans pré-BL absents)
     */
    public static function getMap(array $colisIds): array
    {
        $colisIds = self::cleanIds($colisIds);
        if (!$colisIds) return [];
        try {
            $in = implode(',', array_fill(0, count($colisIds), '?'));
            $stmt = getPDO()->prepare("SELECT colis_id, pre_bl_amf FROM ordre_bl WHERE colis_id IN ($in) AND pre_bl_amf IS NOT NULL AND pre_bl_amf <> ''");
            $stmt->execute($colisIds);
            $map = [];
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $map[(int)$r['colis_id']] = (string)$r['pre_bl_amf'];
            }
            return $map;
        } catch (PDOException $e) {
            error_log("Erreur ColisBlc::getMap: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Sites des colis donnés (hors groupages) : sert à l'administrateur en vue « Tous les sites »,
     * dont l'attribution se fait sur le site des colis cochés. @return int[]|null null en cas d'erreur
     */
    public static function sitesOfColis(array $colisIds): ?array
    {
        $colisIds = self::cleanIds($colisIds);
        if (!$colisIds) return [];
        $in = implode(',', array_fill(0, count($colisIds), '?'));
        try {
            $stmt = getPDO()->prepare("SELECT DISTINCT pl.site_id " . self::FROM . " WHERE c.id IN ($in) AND c.type <> 'parent'");
            $stmt->execute($colisIds);
            return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
        } catch (PDOException $e) {
            error_log("Erreur ColisBlc::sitesOfColis: " . $e->getMessage());
            return null;
        }
    }

    /** Site du BL Tunisie (un N° n'existe que sur un seul site), null si introuvable. */
    public static function siteOfBl(string $blc): ?int
    {
        try {
            $stmt = getPDO()->prepare("SELECT MIN(pl.site_id) " . self::FROM . " JOIN ordre_bl ob ON ob.colis_id = c.id WHERE ob.bl_tunisie = ?");
            $stmt->execute([$blc]);
            $site = $stmt->fetchColumn();
            return $site === false || $site === null ? null : (int)$site;
        } catch (PDOException $e) {
            error_log("Erreur ColisBlc::siteOfBl: " . $e->getMessage());
            return null;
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
        $stmt = $pdo->prepare("SELECT c.id, TRIM(COALESCE(c.order_number, '')) AS order_number, ob.bl_tunisie, ob.pre_bl_amf
                               " . self::FROM . "
                               LEFT JOIN ordre_bl ob ON ob.colis_id = c.id
                               WHERE c.id IN ($in) AND c.type <> 'parent' AND pl.site_id = ?
                               FOR UPDATE");
        $stmt->execute(array_merge($colisIds, [$siteId]));
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
