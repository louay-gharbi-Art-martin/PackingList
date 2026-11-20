<?php
// src/Views/order_blc/detail_pdf.php — HTML converti en PDF par Dompdf (récapitulatif d'un BLC AMF)
// Variables disponibles : $blc, $lines, $summary, $site, $appName, $currentDate, $logoBase64
$fmtQty = fn($q) => is_numeric($q) ? rtrim(rtrim(number_format((float)$q, 3, ',', ' '), '0'), ',') : '';
$fmtDate = fn($d) => $d ? (new DateTime($d))->format('d/m/Y') : '';
$join = fn(array $v) => htmlspecialchars($v ? implode(', ', $v) : '—');
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Pré-BL AMF <?= htmlspecialchars($blc) ?></title>
    <style>
        @page { margin: 12mm 10mm 14mm 10mm; }
        body { font-family: 'DejaVu Sans', Arial, sans-serif; font-size: 8pt; margin: 0; color: #222; }
        .head { border-bottom: 1px solid #999; padding-bottom: 6px; margin-bottom: 8px; }
        .head img { height: 30px; float: right; }
        .head h1 { font-size: 15pt; margin: 0 0 4px 0; }
        .info { width: 100%; border-collapse: collapse; margin-bottom: 8px; }
        .info td { padding: 2px 6px 2px 0; vertical-align: top; font-size: 8.5pt; }
        .info td.k { color: #555; width: 16%; }
        table.lines { width: 100%; border-collapse: collapse; table-layout: fixed; }
        table.lines th, table.lines td { border: 1px solid #bbb; padding: 2px 3px; text-align: left; vertical-align: top; overflow-wrap: break-word; word-wrap: break-word; }
        table.lines thead th { background: #2c3e50; color: #fff; }
        thead { display: table-header-group; }
        tr { page-break-inside: avoid; }
        td.qty { text-align: right; }
        tfoot td { font-weight: bold; background: #e9ecef; }
        .foot { font-size: 7pt; color: #777; margin-top: 8px; }
    </style>
</head>
<body>
    <div class="head">
        <?php if (!empty($logoBase64)): ?><img src="data:image/jpeg;base64,<?= $logoBase64 ?>" alt="Logo"><?php endif; ?>
        <h1>Pré-BL AMF <?= htmlspecialchars($blc) ?></h1>
        <div>Édité le <?= htmlspecialchars($currentDate) ?><?= $site ? ' · site ' . htmlspecialchars($site->name . ' (' . $site->code . ')') : '' ?></div>
    </div>
    <table class="info">
        <tr><td class="k">Commande</td><td><strong><?= $join($summary['orders']) ?></strong></td>
            <td class="k">Nombre de colis</td><td><strong><?= (int)$summary['nb_colis'] ?></strong></td></tr>
        <tr><td class="k">Client</td><td><?= $join($summary['clients']) ?></td>
            <td class="k">Lignes de commande</td><td><?= (int)$summary['nb_lines'] ?></td></tr>
        <tr><td class="k">CP de livraison</td><td><strong><?= $summary['delivery_postal_codes'] ? $join($summary['delivery_postal_codes']) : 'non confirmé' ?></strong>
                <?php if ($summary['delivery_postal_codes'] !== $summary['postal_codes']): ?><br><span style="color: #666;">étiquette : <?= $join($summary['postal_codes']) ?></span><?php endif; ?></td>
            <td class="k">Quantité totale</td><td><strong><?= $fmtQty($summary['total_qty']) ?></strong></td></tr>
        <tr><td class="k">Packing List(s)</td><td><?= $join($summary['pl_references']) ?></td>
            <td class="k">Expédiée le</td><td><?= $join(array_map($fmtDate, $summary['ship_dates'])) ?></td></tr>
        <tr><td class="k">Palette(s)</td><td colspan="3"><?= $join($summary['palette_codes']) ?></td></tr>
    </table>
    <table class="lines">
        <thead>
            <tr>
                <th style="width: 6%;">Cde</th>
                <th style="width: 4%;">Ligne</th>
                <th style="width: 7%;">Colis</th>
                <th style="width: 7%;">Groupage</th>
                <th style="width: 6%;">OF</th>
                <th style="width: 8%;">Réf. interne</th>
                <th style="width: 11%;">Code article</th>
                <th style="width: 21%;">Libellé</th>
                <th style="width: 9%;">Réf. client</th>
                <th style="width: 5%;">Qté</th>
                <th style="width: 4%;">Unité</th>
                <th style="width: 12%;">PL / palette</th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($lines as $l): ?>
            <tr>
                <td><?= htmlspecialchars((string)($l['order_number'] ?? '')) ?></td>
                <td><?= htmlspecialchars((string)($l['line_number'] ?? '')) ?></td>
                <td><strong><?= htmlspecialchars($l['package_number']) ?></strong></td>
                <td><?= htmlspecialchars($l['groupage_number'] ?? '') ?></td>
                <td><?= htmlspecialchars($l['of_number'] ?? '') ?></td>
                <td><?= htmlspecialchars($l['internal_reference'] ?? '') ?></td>
                <td><?= htmlspecialchars($l['article_reference'] ?? '') ?></td>
                <td><?= htmlspecialchars($l['label'] ?? '') ?></td>
                <td><?= htmlspecialchars($l['sku'] ?? '') ?></td>
                <td class="qty"><?= $fmtQty($l['quantity']) ?></td>
                <td><?= htmlspecialchars($l['unit'] ?? '') ?></td>
                <td><?= htmlspecialchars($l['pl_reference']) ?><br><?= htmlspecialchars($l['palette_code']) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
        <tfoot>
            <tr><td colspan="9" style="text-align: right;">Total : <?= (int)$summary['nb_colis'] ?> colis</td>
                <td class="qty"><?= $fmtQty($summary['total_qty']) ?></td><td colspan="2"></td></tr>
        </tfoot>
    </table>
    <div class="foot">Document généré par <?= htmlspecialchars($appName ?? 'PackingList') ?></div>
</body>
</html>
