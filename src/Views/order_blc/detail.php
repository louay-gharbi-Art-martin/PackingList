<?php
// src/Views/order_blc/detail.php — récapitulatif d'un BLC AMF (colis, commande, quantités, PL, palettes)
// Variables attendues: $blc, $lines, $summary, $baseUrl
$fmtQty = fn($q) => is_numeric($q) ? rtrim(rtrim(number_format((float)$q, 3, ',', ' '), '0'), ',') : '';
$fmtDate = fn($d, $f = 'd/m/Y') => $d ? (new DateTime($d))->format($f) : '';
$siteQs = !empty($siteParam) ? '&site=' . (int)$siteParam : ''; // administrateur global : site choisi
$q = urlencode($blc) . $siteQs;
$list = fn(array $values) => $values ? htmlspecialchars(implode(', ', $values)) : '<span class="text-muted">—</span>';
?>
<style>
    .blc-title { font-family: var(--bs-font-monospace); font-size: 1.6rem; font-weight: 700; }
    .blc-summary dt { color: #6c757d; font-weight: 500; font-size: .8rem; text-transform: uppercase; letter-spacing: .3px; }
    .blc-summary dd { font-size: 1rem; margin-bottom: .6rem; }
    .blc-kpi { font-size: 1.6rem; font-weight: 700; line-height: 1.1; }
    #blcDetailTable td, #blcDetailTable th { font-size: .82rem; vertical-align: middle; }
    @media print {
        .admin-sidebar, .admin-main-header, .admin-main-footer, .no-print, .alert { display: none !important; }
        .admin-main-content { margin-left: 0 !important; }
        .admin-page-content { padding: 0 !important; }
        .card { border: 1px solid #999 !important; box-shadow: none !important; }
        #blcDetailTable td, #blcDetailTable th { font-size: 9pt; padding: 2px 4px; }
        @page { size: A4 landscape; margin: 10mm; }
    }
</style>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <a href="<?= htmlspecialchars($baseUrl) ?>/commandes-blc?q=<?= urlencode($summary['orders'][0] ?? '') . $siteQs ?>" class="btn btn-sm btn-outline-secondary no-print me-2"><i class="fas fa-arrow-left"></i> Retour</a>
        <span class="text-muted">Pré-BL AMF</span> <span class="blc-title"><?= htmlspecialchars($blc) ?></span>
    </div>
    <div class="no-print d-flex gap-2">
        <button type="button" class="btn btn-sm btn-outline-dark" onclick="window.print()"><i class="fas fa-print me-1"></i>Imprimer</button>
        <a href="<?= htmlspecialchars($baseUrl) ?>/commandes-blc/detail/xlsx?blc=<?= $q ?>" class="btn btn-sm btn-outline-success"><i class="fas fa-file-excel me-1"></i>Excel</a>
        <a href="<?= htmlspecialchars($baseUrl) ?>/commandes-blc/detail/pdf?blc=<?= $q ?>" class="btn btn-sm btn-outline-danger"><i class="fas fa-file-pdf me-1"></i>PDF</a>
    </div>
</div>

<div class="row g-3 mb-3">
    <div class="col-lg-8">
        <div class="card h-100">
            <div class="card-body">
                <dl class="row blc-summary mb-0">
                    <dt class="col-sm-3">Commande</dt><dd class="col-sm-9"><strong><?= $list($summary['orders']) ?></strong></dd>
                    <dt class="col-sm-3">Client</dt><dd class="col-sm-9"><?= $list($summary['clients']) ?></dd>
                    <dt class="col-sm-3">CP de livraison</dt><dd class="col-sm-9"><?= $summary['delivery_postal_codes'] ? '<strong>' . $list($summary['delivery_postal_codes']) . '</strong>' : '<span class="text-muted">non confirmé</span>' ?></dd>
                    <dt class="col-sm-3">CP (étiquette)</dt><dd class="col-sm-9"><?= $list($summary['postal_codes']) ?></dd>
                    <dt class="col-sm-3">Packing List(s)</dt><dd class="col-sm-9"><?= $list($summary['pl_references']) ?></dd>
                    <dt class="col-sm-3">Palette(s)</dt><dd class="col-sm-9"><?= $list($summary['palette_codes']) ?></dd>
                    <dt class="col-sm-3">Expédiée le</dt><dd class="col-sm-9"><?= $list(array_map($fmtDate, $summary['ship_dates'])) ?></dd>
                    <dt class="col-sm-3">Saisie</dt>
                    <dd class="col-sm-9 small">
                        <?= $fmtDate($summary['first_at'], 'd/m/Y H:i') ?><?= $summary['last_at'] !== $summary['first_at'] ? ' → ' . $fmtDate($summary['last_at'], 'd/m/Y H:i') : '' ?>
                        par <?= $list($summary['users']) ?>
                    </dd>
                </dl>
            </div>
        </div>
    </div>
    <div class="col-lg-4">
        <div class="card h-100">
            <div class="card-body d-flex justify-content-around text-center align-items-center">
                <div><div class="blc-kpi"><?= (int)$summary['nb_colis'] ?></div><div class="small text-muted">colis</div></div>
                <div><div class="blc-kpi"><?= (int)$summary['nb_lines'] ?></div><div class="small text-muted">lignes de commande</div></div>
                <div><div class="blc-kpi"><?= $fmtQty($summary['total_qty']) ?></div><div class="small text-muted">quantité totale</div></div>
            </div>
        </div>
    </div>
</div>

<div class="table-responsive">
    <table class="table table-sm table-striped table-bordered" id="blcDetailTable">
        <thead class="table-light">
            <tr>
                <th>Cde</th><th>Ligne</th><th>Colis</th><th>Groupage</th><th>OF</th><th>Réf. interne</th><th>Code article</th>
                <th>Libellé</th><th>Réf. client</th><th class="text-end">Qté</th><th>Unité</th><th>PL</th><th>Palette</th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($lines as $l): ?>
            <tr>
                <td><?= htmlspecialchars((string)($l['order_number'] ?? '')) ?></td>
                <td><?= htmlspecialchars((string)($l['line_number'] ?? '')) ?></td>
                <td><strong><?= htmlspecialchars($l['package_number']) ?></strong></td>
                <td class="text-muted"><?= htmlspecialchars($l['groupage_number'] ?? '') ?></td>
                <td><?= htmlspecialchars($l['of_number'] ?? '') ?></td>
                <td><?= htmlspecialchars($l['internal_reference'] ?? '') ?></td>
                <td><?= htmlspecialchars($l['article_reference'] ?? '') ?></td>
                <td><?= htmlspecialchars($l['label'] ?? '') ?></td>
                <td><?= htmlspecialchars($l['sku'] ?? '') ?></td>
                <td class="text-end"><?= $fmtQty($l['quantity']) ?></td>
                <td><?= htmlspecialchars($l['unit'] ?? '') ?></td>
                <td><?= htmlspecialchars($l['pl_reference']) ?></td>
                <td><?= htmlspecialchars($l['palette_code']) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
        <tfoot>
            <tr class="fw-bold">
                <td colspan="9" class="text-end">Total : <?= (int)$summary['nb_colis'] ?> colis</td>
                <td class="text-end"><?= $fmtQty($summary['total_qty']) ?></td>
                <td colspan="3"></td>
            </tr>
        </tfoot>
    </table>
</div>
