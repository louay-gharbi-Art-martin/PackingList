<?php
// src/Views/receptions/client_packing.php
// Colisage client : tous les colis reçus (réceptions clôturées) et non livrés, sans filtre de semaine.
// Variables attendues: $data (cf. Reception::getClientPackingOpen), $selectedClient, $baseUrl

$clients = $data['clients'];
$exportUrl = fn(string $format, ?string $client = null) => htmlspecialchars($baseUrl . '/receptions/client-packing/export/' . $format
    . ($client !== null ? '?client=' . urlencode($client) : ''));
$pageUrl = fn(?string $client = null) => htmlspecialchars($baseUrl . '/receptions/client-packing'
    . ($client !== null ? '?client=' . urlencode($client) : ''));
$palettesUrl = fn(string $client) => htmlspecialchars($baseUrl . '/client-palettes?client=' . urlencode($client));

// Répartition d'une liste de lignes : à placer / sur palette ouverte / sur palette clôturée (prête à livrer).
$split = function (array $lines): array {
    $r = ['todo' => 0, 'open' => 0, 'closed' => 0, 'palettes' => []];
    foreach ($lines as $l) {
        if ($l['cp_id'] === null) { $r['todo']++; continue; }
        $r[$l['cp_status'] === 'closed' ? 'closed' : 'open']++;
        $r['palettes'][$l['cp_id']] = true;
    }
    return $r;
};
$all = $split(array_merge(...array_values($clients ?: [[]])));
$nbColis = array_sum(array_map('count', $clients));
?>

<div class="d-flex flex-wrap justify-content-between align-items-end mb-3 gap-2">
    <div>
        <h5 class="mb-0"><i class="fas fa-boxes me-2"></i>Colis reçus non livrés</h5>
        <div class="text-muted small">Toutes semaines d'expédition · seules les réceptions clôturées alimentent le colisage · un colis disparaît de la liste quand sa palette client est marquée livrée</div>
    </div>
    <div>
        <a href="<?= htmlspecialchars($baseUrl) ?>/receptions" class="btn btn-sm btn-outline-secondary"><i class="fas fa-arrow-left me-1"></i>Réceptions</a>
        <?php if ($clients): ?>
            <a href="<?= $exportUrl('xlsx') ?>" class="btn btn-sm btn-success"><i class="fas fa-file-excel me-1"></i>XLSX tous clients</a>
            <a href="<?= $exportUrl('pdf') ?>" class="btn btn-sm btn-danger"><i class="fas fa-file-pdf me-1"></i>PDF tous clients</a>
        <?php endif; ?>
    </div>
</div>

<?php if (!$clients): ?>
    <div class="alert alert-info">Aucun colis reçu en attente de livraison.</div>
<?php else: ?>
    <div class="d-flex flex-wrap gap-2 mb-3">
        <span class="badge bg-dark p-2"><?= $nbColis ?> colis non livrés</span>
        <span class="badge bg-secondary p-2"><?= $all['todo'] ?> à placer</span>
        <span class="badge bg-warning text-dark p-2"><?= $all['open'] ?> sur palette ouverte</span>
        <span class="badge bg-success p-2"><?= $all['closed'] ?> sur palette clôturée (à livrer)</span>
        <span class="badge bg-light text-dark border p-2"><?= count($clients) ?> destination(s)</span>
    </div>

    <div class="card mb-3">
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
            <strong>Clients (<?= count($clients) ?>)</strong>
            <input type="search" id="clientFilter" class="form-control form-control-sm" style="max-width: 260px;" placeholder="Filtrer un client ou un code postal…" aria-label="Filtrer les clients">
        </div>
        <div class="table-responsive">
            <table class="table table-sm table-hover mb-0" id="clientsTable">
                <thead><tr><th>Client</th><th>Code postal</th><th>Commandes</th><th>Colis</th><th>Quantité</th>
                    <th>À placer</th><th>Palette ouverte</th><th>Clôturée (à livrer)</th><th style="width: 260px;">Actions</th></tr></thead>
                <tbody>
                <?php foreach ($clients as $client => $lines): ?>
                    <?php
                        $nbOrders = count(array_unique(array_map(fn($l) => (string)$l['order_number'], $lines)));
                        $qty = array_sum(array_map(fn($l) => $l['quantity'] ?? 0, $lines));
                        $s = $split($lines);
                    ?>
                    <tr class="<?= $client === $selectedClient ? 'table-primary' : '' ?>" data-filter="<?= htmlspecialchars(mb_strtolower($client)) ?>">
                        <td><strong><?= htmlspecialchars($lines[0]['client_name']) ?></strong></td>
                        <td><span class="badge bg-light text-dark border"><?= htmlspecialchars($lines[0]['postal_code'] !== '' ? $lines[0]['postal_code'] : 'sans CP') ?></span></td>
                        <td><?= $nbOrders ?></td>
                        <td><?= count($lines) ?></td>
                        <td><?= htmlspecialchars((string)$qty) ?></td>
                        <td><?= $s['todo'] ? '<span class="badge bg-secondary">' . $s['todo'] . '</span>' : '<span class="text-muted">0</span>' ?></td>
                        <td><?= $s['open'] ? '<span class="badge bg-warning text-dark">' . $s['open'] . '</span>' : '<span class="text-muted">0</span>' ?></td>
                        <td><?= $s['closed'] ? '<span class="badge bg-success">' . $s['closed'] . '</span>' : '<span class="text-muted">0</span>' ?>
                            <?php if ($s['palettes']): ?><small class="text-muted"><?= count($s['palettes']) ?> palette(s)</small><?php endif; ?></td>
                        <td>
                            <a href="<?= $palettesUrl($client) ?>" class="btn btn-sm btn-primary py-0" title="Palettes client"><i class="fas fa-pallet me-1"></i>Palettes</a>
                            <a href="<?= $pageUrl($client) ?>#detail" class="btn btn-sm btn-outline-primary py-0" title="Voir le détail"><i class="fas fa-eye"></i></a>
                            <a href="<?= $exportUrl('xlsx', $client) ?>" class="btn btn-sm btn-outline-success py-0" title="Export XLSX"><i class="fas fa-file-excel"></i></a>
                            <a href="<?= $exportUrl('pdf', $client) ?>" class="btn btn-sm btn-outline-danger py-0" title="Export PDF"><i class="fas fa-file-pdf"></i></a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <?php if ($selectedClient !== null): ?>
        <div class="card mb-3" id="detail">
            <div class="card-header d-flex justify-content-between align-items-center">
                <strong>Colis non livrés — <?= htmlspecialchars($selectedClient) ?> (<?= count($clients[$selectedClient]) ?>)</strong>
                <a href="<?= $pageUrl() ?>" class="btn btn-sm btn-outline-secondary py-0" title="Fermer"><i class="fas fa-times"></i></a>
            </div>
            <div class="table-responsive">
                <table class="table table-sm table-striped mb-0 small">
                    <thead>
                        <tr><th>N° commande</th><th>Ligne</th><th>Colis</th><th>Groupage</th><th>OF</th><th>Code article</th><th>Libellé</th>
                            <th>Réf. client</th><th>Qté</th><th>Code postal</th><th>Palette Tunisie</th><th>Packing List</th><th>Palette client</th></tr>
                    </thead>
                    <tbody>
                    <?php foreach ($clients[$selectedClient] as $l): ?>
                        <tr>
                            <td><?= htmlspecialchars($l['order_number'] ?? '') ?></td>
                            <td><?= htmlspecialchars($l['line_number'] ?? '') ?></td>
                            <td><?= htmlspecialchars($l['package_number']) ?></td>
                            <td><?= htmlspecialchars($l['groupage_number'] ?? '') ?></td>
                            <td><?= htmlspecialchars($l['of_number'] ?? '') ?></td>
                            <td><?= htmlspecialchars($l['article_reference'] ?? '') ?></td>
                            <td><?= htmlspecialchars($l['label'] ?? '') ?></td>
                            <td><?= htmlspecialchars($l['sku'] ?? '') ?></td>
                            <td><?= $l['quantity'] !== null ? htmlspecialchars((string)$l['quantity']) : '' ?></td>
                            <td><?= htmlspecialchars($l['postal_code'] ?? '') ?></td>
                            <td><?= htmlspecialchars($l['palette_code']) ?></td>
                            <td><?= htmlspecialchars($l['pl_reference']) ?></td>
                            <td>
                                <?php if ($l['cp_id'] !== null): ?>
                                    <a href="<?= htmlspecialchars($baseUrl) ?>/client-palettes/<?= $l['cp_id'] ?>"><?= htmlspecialchars($l['cp_code']) ?></a>
                                    <span class="badge bg-<?= $l['cp_status'] === 'closed' ? 'success' : 'warning text-dark' ?>"><?= $l['cp_status'] === 'closed' ? 'clôturée' : 'ouverte' ?></span>
                                <?php else: ?>
                                    <span class="text-muted">à placer</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>

    <script>
    // Filtre instantané des lignes clients (nom ou code postal).
    document.getElementById('clientFilter').addEventListener('input', function () {
        const q = this.value.trim().toLowerCase();
        document.querySelectorAll('#clientsTable tbody tr').forEach(function (tr) {
            tr.hidden = q !== '' && !tr.dataset.filter.includes(q);
        });
    });
    </script>
<?php endif; ?>
