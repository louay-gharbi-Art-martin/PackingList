<?php
// src/Views/order_blc/index.php
// Variables attendues: $site (null si le compte n'a pas de site), $colis, $filters, $weeks, $nbMissing, $baseUrl,
// $vue : 'commande' (commandes → lignes → colis) ou 'palette' (palettes → commandes → colis)
use App\Models\ColisBlc;

$vue = ($vue ?? 'commande') === 'palette' ? 'palette' : 'commande';
$byPalette = $vue === 'palette';
$listPath = $byPalette ? '/commandes-blc/palettes' : '/commandes-blc';

if ($site === null): ?>
    <div class="alert alert-warning">
        <i class="fas fa-exclamation-triangle me-1"></i>
        Votre compte n'est rattaché à <strong>aucun site</strong> : la saisie des BL Tunisie se fait uniquement sur les colis de votre site.
        Demandez à un administrateur de vous rattacher à un site (Utilisateurs → Modifier → Site de rattachement).
    </div>
<?php return; endif;

// Administrateur global en vue « Tous les sites » : commandes séparées par site, site affiché sur chaque commande.
$allSites = $allSites ?? false;
// Regroupement de 1er niveau (les colis arrivent triés par expédition puis commande) :
// par commande, ou par palette (vue « par palette » : palette du colis, ou de son groupage).
// $orders garde son nom historique : en vue palette, chaque entrée est une palette.
$orders = [];
foreach ($colis as $c) {
    $key = ($allSites ? $c['site_id'] . '|' : '')
         . ($byPalette ? $c['pl_reference'] . '|' . $c['palette_code'] : (string)($c['order_number'] ?? ''));
    $orders[$key] ??= ['order_number' => $c['order_number'], 'client_name' => $c['client_name'], 'postal_code' => $c['postal_code'],
                       'ship_date' => $c['ship_date'], 'site_code' => $c['site_code'] ?? '',
                       'pl_reference' => $c['pl_reference'], 'palette_code' => $c['palette_code'], 'colis' => []];
    $orders[$key]['colis'][] = $c;
}
if ($byPalette) {
    // Palettes : expédition la plus récente d'abord, puis PL et code palette
    uasort($orders, fn($a, $b) => [(string)$b['ship_date'], $a['pl_reference'], $a['palette_code']]
                              <=> [(string)$a['ship_date'], $b['pl_reference'], $b['palette_code']]);
}
// 2e niveau : par ligne de commande (vue commande) ou par commande (vue palette) ;
// tri naturel, sans n° en dernier ; colis triés par numéro
foreach ($orders as &$o) {
    $lines = [];
    foreach ($o['colis'] as $c) {
        $lines[(string)(($byPalette ? $c['order_number'] : $c['line_number']) ?? '')][] = $c;
    }
    uksort($lines, fn($a, $b) => ($a === '') <=> ($b === '') ?: strnatcmp($a, $b));
    foreach ($lines as &$lc) {
        usort($lc, fn($a, $b) => strnatcmp((string)$a['package_number'], (string)$b['package_number']));
    }
    unset($lc);
    $o['lines'] = $lines;
}
unset($o);
$fmtQty = fn($q) => is_numeric($q) ? rtrim(rtrim(number_format((float)$q, 3, ',', ' '), '0'), ',') : '';
// Administrateur global (sans site) : le site choisi est transmis dans les liens et les requêtes
$adminSites = $adminSites ?? [];
$siteQs = !empty($siteParam) ? '&site=' . rawurlencode((string)$siteParam) : ''; // id du site, ou « all »
?>
<style>
    #blcTable .order-row td { background: #eef2f7; border-top: 2px solid #c5cfdb; padding-top: 9px; padding-bottom: 9px; font-size: .9rem; }
    #blcTable .order-row .order-toggle { cursor: pointer; user-select: none; }
    #blcTable .order-row .order-toggle:hover { color: #0d6efd; }
    #blcTable .order-row .chevron, #blcTable .line-row .chevron { display: inline-block; width: 1em; transition: transform .15s; color: #6c757d; }
    #blcTable .order-row.open .chevron, #blcTable .line-row.open .chevron { transform: rotate(90deg); }
    #blcTable .order-row .sep { color: #adb5bd; margin: 0 .7rem; }
    #blcTable .order-row .blc-badge { padding: .1rem .45rem; font-size: .8rem; }
    #blcTable tr.colis-row.collapsed, #blcTable tr.line-row.collapsed { display: none; }
    #blcTable .line-row td { background: #f8f9fa; padding-top: 6px; padding-bottom: 6px; font-size: .85rem; }
    #blcTable .line-row .line-title { padding-left: 1.6rem; cursor: pointer; user-select: none; }
    #blcTable .line-row .line-title:hover { color: #0d6efd; }
    #blcTable .line-row .sep { color: #adb5bd; margin: 0 .6rem; }
    #blcTable tr.colis-row td:nth-child(2) { padding-left: 1.4rem; }
    #blcTable tr.colis-row.selected td { background: #fff3cd; }
    #blcTable .blc-badge { font-family: var(--bs-font-monospace); font-weight: 600; background: #f1f3f5; border: 1px solid #dee2e6; border-radius: .25rem; padding: .05rem .45rem; }
    #blcTable .blc-badge.fresh { background: #e8f5e9; border-color: #a3cfbb; color: #198754; }
    #blcTable a.blc-badge { color: inherit; text-decoration: none; }
    #blcTable a.blc-badge:hover { border-color: #0d6efd; color: #0d6efd; }
    #blcTable .blc-none { color: #adb5bd; font-style: italic; }
    #blcTable td, #blcTable th { vertical-align: middle; }
    .blc-fab { display: inline-flex; gap: 4px; vertical-align: middle; } /* dans la ligne du résumé, après « colis sans BLC » */
    .blc-fab .btn { border-radius: 999px; }
    .blc-modal-colis { max-height: 150px; overflow-y: auto; display: flex; flex-wrap: wrap; gap: 4px; }
    .blc-modal-colis span { font-family: var(--bs-font-monospace); font-size: .78rem; background: #f1f3f5; border: 1px solid #dee2e6; border-radius: .25rem; padding: 0 .4rem; }
</style>

<form method="get" action="<?= htmlspecialchars($baseUrl . $listPath) ?>" class="row gx-2 gy-2 align-items-end mb-2">
    <?php if ($adminSites): ?>
    <div class="col-md-2">
        <label for="site" class="form-label form-label-sm mb-0 small">Site <span class="text-muted">(admin)</span></label>
        <!-- Changement de site : les semaines diffèrent, on repart sur la plus récente du nouveau site -->
        <select name="site" id="site" class="form-select form-select-sm" onchange="this.form.week.selectedIndex = -1; this.form.submit();">
            <option value="all" <?= $allSites ? 'selected' : '' ?>>Tous les sites</option>
            <?php foreach ($adminSites as $s): ?>
                <option value="<?= (int)$s->id ?>" <?= (int)$s->id === (int)$site->id ? 'selected' : '' ?>><?= htmlspecialchars($s->name) ?> (<?= htmlspecialchars($s->code) ?>)</option>
            <?php endforeach; ?>
        </select>
    </div>
    <?php endif; ?>
    <div class="col-md-<?= $adminSites ? 2 : 3 ?>">
        <label for="week" class="form-label form-label-sm mb-0 small">Semaine d'expédition</label>
        <select name="week" id="week" class="form-select form-select-sm" onchange="this.form.submit();">
            <option value="all" <?= $filters['week'] === 'all' ? 'selected' : '' ?>>Toutes les semaines</option>
            <?php foreach ($weeks as $w): ?>
                <?php $val = sprintf('%d-W%02d', $w['year'], $w['week']); ?>
                <option value="<?= $val ?>" <?= $filters['week'] === $val ? 'selected' : '' ?>>S<?= sprintf('%02d', $w['week']) ?> <?= $w['year'] ?> — <?= $w['nb_pl'] ?> PL · <?= $w['nb_pal'] ?? 0 ?> palette</option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="col-md-5">
        <label for="q" class="form-label form-label-sm mb-0 small">Recherche</label>
        <input type="text" name="q" id="q" class="form-control form-control-sm" placeholder="Commande, client, CP, colis, OF, palette ou BL Tunisie" value="<?= htmlspecialchars($filters['q']) ?>">
    </div>
    <div class="col-md-<?= $adminSites ? 3 : 4 ?>">
        <button type="submit" class="btn btn-sm btn-outline-primary"><i class="fas fa-filter"></i> Filtrer</button>
        <a href="<?= htmlspecialchars($baseUrl . $listPath) ?><?= $siteQs ? '?' . ltrim($siteQs, '&') : '' ?>" class="btn btn-sm btn-outline-secondary" title="Réinitialiser"><i class="fas fa-times"></i></a>
    </div>
</form>

<div class="d-flex flex-wrap justify-content-between align-items-center mb-2 gap-2">
    <div>
        <span class="badge bg-dark me-1"><i class="fas fa-industry me-1"></i><?= htmlspecialchars($site->name) ?><?= $allSites ? '' : ' (' . htmlspecialchars($site->code) . ')' ?></span>
        <strong><?= count($colis) ?></strong> colis · <?= count($orders) ?> <?= $byPalette ? 'palette(s)' : 'commande(s)' ?>
        · <span class="badge bg-<?= $nbMissing ? 'warning text-dark' : 'success' ?>" id="missingBadge"><span id="missingCount"><?= $nbMissing ?></span> colis sans BL Tunisie</span>
        <?php if ($colis): ?>
        <!-- Apparaît dès qu'un colis est coché, ouvre la popup de saisie du BLC -->
        <span class="blc-fab d-none ms-2" id="blcActionBar">
            <button type="button" class="btn btn-sm btn-primary" id="openBlcModal">
                <i class="fas fa-tag me-1"></i><strong class="sel-count">0</strong> colis · <span class="sel-dest"></span>
                <span class="ms-2 ps-2 border-start border-light">Attribuer un BL Tunisie</span>
            </button>
            <button type="button" class="btn btn-sm btn-light border" id="clearBtn" title="Tout décocher"><i class="fas fa-times"></i></button>
        </span>
        <?php endif; ?>
    </div>
    <div class="d-flex align-items-center gap-2">
        <?php if ($colis): ?>
            <button type="button" class="btn btn-sm btn-outline-secondary py-0" id="expandAll"><i class="fas fa-plus-square me-1"></i>Tout ouvrir</button>
            <button type="button" class="btn btn-sm btn-outline-secondary py-0" id="collapseAll"><i class="fas fa-minus-square me-1"></i>Tout fermer</button>
        <?php endif; ?>
    </div>
</div>

<?php if (!$colis): ?>
    <div class="alert alert-info">Aucun colis pour ces critères sur votre site.</div>
<?php else: ?>
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-0" id="blcTable">
            <thead class="table-light">
                <tr>
                    <th style="width: 32px;"></th>
                    <th>Colis</th>
                    <th>Groupage</th>
                    <th>Ligne</th>
                    <th>Réf. article</th>
                    <th>Libellé</th>
                    <th class="text-end">Qté</th>
                    <th>PL / palette</th>
                    <th>BL Tunisie</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($orders as $o): ?>
                <?php
                    $blcs = array_values(array_unique(array_filter(array_column($o['colis'], 'blc_amf'))));
                    $nbWithout = count(array_filter($o['colis'], fn($c) => $c['blc_amf'] === null));
                ?>
                <?php $open = count($orders) === 1; // une seule commande affichée (recherche) : ouverte d'office ?>
                <tr class="order-row<?= $open ? ' open' : '' ?>">
                    <td><input type="checkbox" class="form-check-input order-check" title="Cocher tous les colis de la <?= $byPalette ? 'palette' : 'commande' ?>"></td>
                    <?php $oQtys = array_filter(array_column($o['colis'], 'quantity'), 'is_numeric'); ?>
                    <td colspan="5" class="order-toggle" title="Ouvrir / fermer les colis de la <?= $byPalette ? 'palette' : 'commande' ?>">
                        <span class="chevron"><i class="fas fa-chevron-right"></i></span>
                        <?php if ($allSites): ?><span class="badge bg-dark me-1" title="Site"><?= htmlspecialchars($o['site_code']) ?></span><?php endif; ?>
                        <?php if ($byPalette): ?>
                        <?php $pClients = array_values(array_unique(array_filter(array_column($o['colis'], 'client_name'), 'strlen'))); ?>
                        <i class="fas fa-pallet text-muted me-1"></i><strong><?= htmlspecialchars($o['palette_code']) ?></strong><span class="sep">|</span><?= htmlspecialchars($o['pl_reference']) ?><span class="sep">|</span><strong><?= count($o['lines']) ?></strong> commande(s) · <strong><?= count($o['colis']) ?></strong> colis<?php if ($pClients): ?><span class="sep">|</span><span class="text-muted"><?= htmlspecialchars(implode(', ', $pClients)) ?></span><?php endif; ?><span class="sep">|</span><?= $o['ship_date'] ? (new DateTime($o['ship_date']))->format('d/m/y') : '?' ?>
                        <?php else: ?>
                        <strong>Cde <?= htmlspecialchars($o['order_number'] ?? '(sans n°)') ?></strong><span class="sep">|</span><?= htmlspecialchars($o['client_name'] !== '' ? $o['client_name'] : '(sans client)') ?><?php if ($o['postal_code'] !== ''): ?> <span class="text-muted">(<?= htmlspecialchars($o['postal_code']) ?>)</span><?php endif; ?><span class="sep">|</span><strong><?= count($o['lines']) ?></strong> ligne(s) · <strong><?= count($o['colis']) ?></strong> colis<span class="sep">|</span><?= $o['ship_date'] ? (new DateTime($o['ship_date']))->format('d/m/y') : '?' ?>
                        <?php endif; ?>
                        <span class="badge bg-primary ms-1 sel-badge d-none"></span>
                    </td>
                    <td class="order-toggle text-end text-nowrap" title="Quantité totale de la commande"><strong><?= $oQtys ? $fmtQty(array_sum($oQtys)) : '' ?></strong></td>
                    <td class="order-toggle"></td>
                    <td class="order-toggle">
                        <span class="order-blcs"><?php foreach ($blcs as $b): ?><a href="<?= htmlspecialchars($baseUrl) ?>/commandes-blc/detail?blc=<?= urlencode($b) . $siteQs ?>" class="blc-badge me-1" title="Récapitulatif du BL Tunisie <?= htmlspecialchars($b) ?>"><?= htmlspecialchars($b) ?></a><?php endforeach; ?><?php if ($nbWithout): ?><span class="badge bg-warning text-dark"><?= $nbWithout ?> colis sans BL Tunisie</span><?php endif; ?></span>
                    </td>
                </tr>
                <?php foreach ($o['lines'] as $lineNo => $lineColis): ?>
                    <?php
                        $uniq = fn($k) => implode(', ', array_values(array_unique(array_filter(array_map(fn($c) => (string)($c[$k] ?? ''), $lineColis), fn($v) => $v !== ''))));
                        $qtys = array_filter(array_column($lineColis, 'quantity'), 'is_numeric');
                    ?>
                    <tr class="line-row<?= $open ? ' open' : ' collapsed' ?>">
                        <td><input type="checkbox" class="form-check-input line-check" title="Cocher tous les colis de la <?= $byPalette ? 'commande sur cette palette' : 'ligne' ?>"></td>
                        <td colspan="5" class="line-title" title="Ouvrir / fermer les colis de la <?= $byPalette ? 'commande' : 'ligne' ?>">
                            <span class="chevron"><i class="fas fa-chevron-right"></i></span>
                            <?php if ($byPalette): ?>
                            <strong>Cde <?= htmlspecialchars($lineNo !== '' ? (string)$lineNo : '(sans n°)') ?></strong>
                            <?php if ($uniq('client_name') !== ''): ?><span class="sep">|</span><?= htmlspecialchars($uniq('client_name')) ?><?php endif; ?>
                            <?php if ($uniq('postal_code') !== ''): ?> <span class="text-muted">(<?= htmlspecialchars($uniq('postal_code')) ?>)</span><?php endif; ?>
                            <?php else: ?>
                            <strong>Ligne <?= htmlspecialchars($lineNo !== '' ? (string)$lineNo : '(sans n°)') ?></strong>
                            <?php if ($uniq('article_reference') !== ''): ?><span class="sep">|</span><?= htmlspecialchars($uniq('article_reference')) ?><?php endif; ?>
                            <?php if ($uniq('label') !== ''): ?><span class="sep">|</span><span class="text-muted"><?= htmlspecialchars($uniq('label')) ?></span><?php endif; ?>
                            <?php endif; ?>
                            <span class="sep">|</span><strong><?= count($lineColis) ?></strong> colis
                        </td>
                        <td class="line-title text-end text-nowrap" title="Quantité totale de la ligne"><strong><?= $qtys ? $fmtQty(array_sum($qtys)) : '' ?></strong></td>
                        <td colspan="2" class="line-title"></td>
                    </tr>
                <?php foreach ($lineColis as $c): ?>
                    <tr class="colis-row<?= $open ? '' : ' collapsed' ?>" data-id="<?= (int)$c['id'] ?>"
                        data-order="<?= htmlspecialchars((string)($c['order_number'] ?? '')) ?>"
                        data-palette="<?= htmlspecialchars((string)$c['palette_code']) ?>"
                        data-blc="<?= htmlspecialchars($c['blc_amf'] ?? '') ?>"
                        data-cp="<?= htmlspecialchars($c['postal_code']) ?>"
                        data-dcp="<?= htmlspecialchars($c['delivery_postal_code'] ?? '') ?>">
                        <td><input type="checkbox" class="form-check-input colis-check" aria-label="Sélectionner le colis <?= htmlspecialchars($c['package_number']) ?>"></td>
                        <td><strong><?= htmlspecialchars($c['package_number']) ?></strong></td>
                        <td class="small text-muted"><?= htmlspecialchars($c['groupage_number'] ?? '') ?></td>
                        <td class="small"><?= htmlspecialchars((string)($c['line_number'] ?? '')) ?></td>
                        <td class="small"><?= htmlspecialchars($c['article_reference'] ?? '') ?></td>
                        <td class="small"><?= htmlspecialchars($c['label'] ?? '') ?></td>
                        <td class="small text-end"><?= $fmtQty($c['quantity']) ?></td>
                        <td class="small"><?= htmlspecialchars($c['pl_reference']) ?><br><span class="text-muted"><?= htmlspecialchars($c['palette_code']) ?></span></td>
                        <td class="blc-cell">
                            <?php if ($c['blc_amf'] !== null): ?>
                                <a href="<?= htmlspecialchars($baseUrl) ?>/commandes-blc/detail?blc=<?= urlencode($c['blc_amf']) . $siteQs ?>" class="blc-badge" title="Récapitulatif du BL Tunisie"><?= htmlspecialchars($c['blc_amf']) ?></a><span class="blc-dcp small text-muted ms-1"><?= ($c['delivery_postal_code'] ?? '') !== '' ? 'CP ' . htmlspecialchars($c['delivery_postal_code']) : '' ?></span>
                                <?php if ($c['updated_at']): ?><div class="small text-muted"><?= (new DateTime($c['updated_at']))->format('d/m/Y H:i') ?> · <?= htmlspecialchars($c['updated_by_name'] ?? '') ?></div><?php endif; ?>
                            <?php else: ?>
                                <span class="blc-none">Aucun</span>
                            <?php endif; ?>                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php endforeach; ?>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <div class="modal fade" id="blcModal" tabindex="-1" aria-labelledby="blcModalTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header py-2">
                    <h5 class="modal-title" id="blcModalTitle"><i class="fas fa-tag me-1"></i>BL Tunisie — <span class="sel-dest"></span></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button>
                </div>
                <div class="modal-body">
                    <p class="mb-1"><strong class="sel-count">0</strong> colis sélectionné(s) :</p>
                    <div class="blc-modal-colis mb-2" id="selColisList"></div>
                    <div class="small text-muted mb-2" id="selCurrentBlc"></div>
                    <label for="blcInput" class="form-label mb-1">N° de BL Tunisie</label>
                    <input type="text" class="form-control form-control-lg" id="blcInput" maxlength="<?= ColisBlc::MAX_LENGTH ?>" autocomplete="off"
                           inputmode="numeric" pattern="[0-9]{1,<?= ColisBlc::MAX_LENGTH ?>}" placeholder="<?= ColisBlc::MAX_LENGTH ?> chiffres max, puis Entrée">
                    <div class="invalid-feedback">Chiffres uniquement (<?= ColisBlc::MAX_LENGTH ?> max) : pas de lettre, d'espace ni de symbole.</div>
                    <!-- Code postal de livraison : prérempli depuis les colis, à confirmer ou corriger (un seul par BLC) -->
                    <div class="mt-3 p-2 rounded border bg-light">
                        <label for="cpInput" class="form-label mb-1"><i class="fas fa-truck me-1"></i><strong>Code postal de livraison</strong> — confirmez ou corrigez</label>
                        <input type="text" class="form-control form-control-lg" id="cpInput" maxlength="<?= ColisBlc::POSTAL_MAX_LENGTH ?>" autocomplete="off"
                               style="text-transform: uppercase;" placeholder="Ex. 69100">
                        <div class="invalid-feedback">Code postal invalide : lettres, chiffres, espace ou tiret, avec au moins un chiffre.</div>
                        <div class="small mt-1" id="cpHint"></div>
                    </div>
                    <div class="small mt-2" id="blcMsg"></div>
                </div>
                <div class="modal-footer py-2 justify-content-between">
                    <button type="button" class="btn btn-sm btn-outline-danger" id="removeBtn"><i class="fas fa-eraser me-1"></i>Retirer le BL Tunisie</button>
                    <div>
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Annuler</button>
                        <button type="button" class="btn btn-success" id="assignBtn"><i class="fas fa-check me-1"></i>Confirmer le CP et attribuer</button>
                    </div>
                </div>
            </div>
        </div>
    </div>
<?php endif; ?>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const table = document.getElementById('blcTable');
    if (!table) return;
    const baseUrlBlc = '<?= htmlspecialchars($baseUrl, ENT_QUOTES) ?>';
    const siteQs = '<?= $siteQs ?>'; // administrateur global : site choisi (vide sinon)
    const BY_PALETTE = <?= $byPalette ? 'true' : 'false' ?>; // vue par palette
    const rows = Array.from(table.querySelectorAll('tr.colis-row'));
    const bar = document.getElementById('blcActionBar');
    const input = document.getElementById('blcInput');
    const assignBtn = document.getElementById('assignBtn');
    const removeBtn = document.getElementById('removeBtn');
    const msg = document.getElementById('blcMsg');
    const modalEl = document.getElementById('blcModal');
    const modal = bootstrap.Modal.getOrCreateInstance(modalEl);
    let lastClicked = null;

    const cpInput = document.getElementById('cpInput');
    const cpHint = document.getElementById('cpHint');
    const normCp = s => s.trim().replace(/\s+/g, ' ').toUpperCase();
    const isValidCp = cp => cp.length <= <?= ColisBlc::POSTAL_MAX_LENGTH ?> && /^[A-Z0-9][A-Z0-9 -]*$/.test(cp) && /[0-9]/.test(cp);
    // Code postal de livraison proposé : celui déjà confirmé sur le BLC des colis, sinon celui des étiquettes s'il est unique
    function prefillCp() {
        const sel = selectedRows();
        const uniq = list => [...new Set(list.filter(v => v !== ''))];
        const confirmed = uniq(sel.map(r => r.dataset.dcp));
        const labels = uniq(sel.map(r => r.dataset.cp));
        const proposed = confirmed.length === 1 ? confirmed[0] : (labels.length === 1 ? labels[0] : '');
        cpInput.value = proposed;
        cpInput.classList.toggle('is-invalid', proposed !== '' && !isValidCp(normCp(proposed)));
        let hint = labels.length === 0 ? 'Aucun code postal sur les étiquettes : saisissez-le.'
                 : labels.length === 1 ? 'Code postal de l\'étiquette : ' + labels[0]
                 : '⚠ Plusieurs codes postaux sur les étiquettes (' + labels.join(', ') + ') : saisissez le code de livraison du BL Tunisie.';
        if (confirmed.length === 1) hint += ' · déjà confirmé sur le BL Tunisie : ' + confirmed[0];
        if (proposed !== '' && !isValidCp(normCp(proposed))) hint += ' · ⚠ code étiquette incorrect, corrigez-le.';
        else if (/^[0-9]{4}$/.test(proposed)) hint += ' · ⚠ 4 chiffres : 0 initial manquant ou adresse à l\'étranger ? Vérifiez.';
        cpHint.textContent = hint;
        cpHint.className = 'small mt-1 ' + (hint.includes('⚠') ? 'text-danger fw-semibold' : 'text-muted');
    }

    // Popup de saisie : ouverture depuis le bouton flottant, curseur directement dans le champ BLC
    document.getElementById('openBlcModal').addEventListener('click', () => { msg.textContent = ''; prefillCp(); modal.show(); });
    modalEl.addEventListener('shown.bs.modal', () => { input.focus(); input.select(); });
    // Message de confirmation affiché après la fermeture de la popup
    const notify = (text, type) => {
        if (typeof window.showToast === 'function') { window.showToast(escapeHtml(text), type); return; }
        alert(text);
    };

    const csrf = () => window.csrfToken ? window.csrfToken() : (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
    const selectedRows = () => rows.filter(r => r.querySelector('.colis-check').checked);
    // Lignes du tableau sous un en-tête (commande ou ligne de commande), jusqu'au prochain en-tête de même niveau ou supérieur
    const blockOf = (head, stopClasses) => { const list = []; let r = head.nextElementSibling; while (r && !stopClasses.some(c => r.classList.contains(c))) { list.push(r); r = r.nextElementSibling; } return list; };
    const orderRowsOf = orderRow => blockOf(orderRow, ['order-row']).filter(r => r.classList.contains('colis-row'));
    const lineRowsOf = lineRow => blockOf(lineRow, ['order-row', 'line-row']);
    const escapeHtml = s => s.replace(/[&<>"']/g, ch => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ch]));
    // Badge BLC cliquable vers son récapitulatif
    const blcLink = (b, cls = '') => '<a href="' + baseUrlBlc + '/commandes-blc/detail?blc=' + encodeURIComponent(b) + siteQs + '" class="blc-badge ' + cls + '" title="Récapitulatif du BL Tunisie">' + escapeHtml(b) + '</a>';

    function refresh() {
        const sel = selectedRows();
        rows.forEach(r => r.classList.toggle('selected', r.querySelector('.colis-check').checked));
        table.querySelectorAll('tr.order-row').forEach(or => {
            const list = orderRowsOf(or); const n = list.filter(r => r.querySelector('.colis-check').checked).length;
            const box = or.querySelector('.order-check'); box.checked = n > 0 && n === list.length; box.indeterminate = n > 0 && n < list.length;
            // Résumé de la ligne commande : colis cochés, BLC de la commande, colis sans BLC
            const selBadge = or.querySelector('.sel-badge');
            selBadge.textContent = n + ' colis sélectionné(s)'; selBadge.classList.toggle('d-none', n === 0);
            const blcs = [...new Set(list.map(r => r.dataset.blc).filter(b => b !== ''))];
            const without = list.filter(r => r.dataset.blc === '').length;
            or.querySelector('.order-blcs').innerHTML = blcs.map(b => blcLink(b, 'me-1')).join('')
                + (without ? '<span class="badge bg-warning text-dark">' + without + ' colis sans BL Tunisie</span>' : '');
        });
        table.querySelectorAll('tr.line-row').forEach(lr => {
            const list = lineRowsOf(lr); const n = list.filter(r => r.querySelector('.colis-check').checked).length;
            const box = lr.querySelector('.line-check'); box.checked = n > 0 && n === list.length; box.indeterminate = n > 0 && n < list.length;
        });
        bar.classList.toggle('d-none', sel.length === 0);
        if (sel.length === 0 && modalEl.classList.contains('show')) modal.hide();
        const orders = [...new Set(sel.map(r => r.dataset.order))];
        let destLabel = orders.length === 1 ? 'commande ' + (orders[0] || '(sans n°)') : (orders.length > 1 ? orders.length + ' commandes (' + orders.join(', ') + ')' : '');
        if (BY_PALETTE && sel.length) { // vue par palette : palettes sélectionnées, puis commandes
            const pals = [...new Set(sel.map(r => r.dataset.palette))];
            destLabel = (pals.length === 1 ? 'palette ' + pals[0] : pals.length + ' palettes') + ' · ' + destLabel;
        }
        document.querySelectorAll('.sel-count').forEach(el => el.textContent = sel.length);
        document.querySelectorAll('.sel-dest').forEach(el => el.textContent = destLabel);
        // Popup : colis sélectionnés et leurs BLC actuels
        document.getElementById('selColisList').innerHTML = sel.map(r => '<span>' + escapeHtml(r.cells[1].textContent.trim()) + '</span>').join('');
        const current = [...new Set(sel.map(r => r.dataset.blc).filter(b => b !== ''))];
        const nbWith = sel.filter(r => r.dataset.blc !== '').length;
        document.getElementById('selCurrentBlc').textContent = nbWith
            ? nbWith + ' colis ont déjà un BL Tunisie (' + current.join(', ') + ') : il sera remplacé.' : 'Aucun de ces colis n\'a encore de BL Tunisie.';
        assignBtn.disabled = sel.length === 0;
        removeBtn.disabled = !sel.some(r => r.dataset.blc !== '');
        const nbMissing = rows.filter(r => r.dataset.blc === '').length;
        document.getElementById('missingCount').textContent = nbMissing;
        // Couleur du badge recalculée : orange s'il reste des colis sans BL Tunisie, vert sinon
        const badge = document.getElementById('missingBadge');
        badge.classList.toggle('bg-warning', nbMissing > 0);
        badge.classList.toggle('text-dark', nbMissing > 0);
        badge.classList.toggle('bg-success', nbMissing === 0);
    }

    rows.forEach((r, idx) => {
        r.querySelector('.colis-check').addEventListener('click', e => {
            // Maj+clic : coche/décoche toute la plage depuis le dernier colis cliqué
            if (e.shiftKey && lastClicked !== null) {
                const [a, b] = [Math.min(lastClicked, idx), Math.max(lastClicked, idx)];
                for (let i = a; i <= b; i++) {
                    if (!rows[i].classList.contains('collapsed')) rows[i].querySelector('.colis-check').checked = e.target.checked; // commandes fermées ignorées
                }
            }
            lastClicked = idx;
            refresh();
        });
    });
    table.querySelectorAll('tr.order-row .order-check').forEach(box => box.addEventListener('change', e => {
        orderRowsOf(e.target.closest('tr')).forEach(r => r.querySelector('.colis-check').checked = e.target.checked);
        refresh();
    }));
    table.querySelectorAll('tr.line-row .line-check').forEach(box => box.addEventListener('change', e => {
        lineRowsOf(e.target.closest('tr')).forEach(r => r.querySelector('.colis-check').checked = e.target.checked);
        refresh();
    }));
    // Deux niveaux : la commande s'ouvre sur ses lignes, chaque ligne s'ouvre sur ses colis
    const linesOf = orderRow => blockOf(orderRow, ['order-row']).filter(r => r.classList.contains('line-row'));
    const setLineOpen = (lineRow, open) => {
        lineRow.classList.toggle('open', open);
        lineRowsOf(lineRow).forEach(r => r.classList.toggle('collapsed', !open));
    };
    // Ouvrir une commande affiche ses lignes (colis fermés) ; la fermer masque lignes et colis
    const setOpen = (orderRow, open, withColis = false) => {
        orderRow.classList.toggle('open', open);
        linesOf(orderRow).forEach(lr => { lr.classList.toggle('collapsed', !open); setLineOpen(lr, open && withColis); });
    };
    table.querySelectorAll('tr.line-row .line-title').forEach(td => td.addEventListener('click', () => {
        const lr = td.closest('tr'); setLineOpen(lr, !lr.classList.contains('open'));
    }));
    table.querySelectorAll('tr.order-row .order-toggle').forEach(td => td.addEventListener('click', e => {
        if (e.target.closest('a')) return; // clic sur un BL Tunisie : ouvre son récapitulatif, pas la commande
        const or = td.closest('tr'); setOpen(or, !or.classList.contains('open'));
    }));
    document.getElementById('expandAll').addEventListener('click', () => table.querySelectorAll('tr.order-row').forEach(or => setOpen(or, true, true)));
    document.getElementById('collapseAll').addEventListener('click', () => table.querySelectorAll('tr.order-row').forEach(or => setOpen(or, false)));

    document.getElementById('clearBtn').addEventListener('click', () => { rows.forEach(r => r.querySelector('.colis-check').checked = false); msg.textContent = ''; refresh(); });

    function send(url, extra) {
        const sel = selectedRows();
        const body = new URLSearchParams(extra);
        sel.forEach(r => body.append('colis_ids[]', r.dataset.id));
        if (siteQs) body.append('site', siteQs.replace('&site=', ''));
        assignBtn.disabled = removeBtn.disabled = true;
        return fetch(baseUrlBlc + url, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-Token': csrf() },
            body
        })
            .then(r => r.json().catch(() => ({ error: 'Réponse invalide du serveur (' + r.status + ').' })).then(data => ({ ok: r.ok, data })))
            .then(({ ok, data }) => {
                if (ok) {
                    // Succès : la popup se ferme, confirmation en toast
                    msg.textContent = '';
                    modal.hide();
                    notify(data.message, 'success');
                    sel.data = data; // réponse du serveur (ex. colis réellement modifiés)
                    return sel;
                }
                // BLC déjà attribué à d'autres colis du site : ajout au groupe existant après confirmation
                if (data.confirm_add && window.confirm(data.error + '\n\nCe BL Tunisie existe déjà : ajouter ces colis ?')) {
                    return send(url, Object.assign({}, extra, { add_to_existing: '1' }));
                }
                msg.className = 'small mt-2 text-danger fw-semibold';
                msg.textContent = data.error || 'Erreur.';
                if (data.field === 'cp') { cpInput.classList.add('is-invalid'); cpInput.focus(); cpInput.select(); }
                return null;
            })
            .catch(() => { msg.className = 'small mt-2 text-danger fw-semibold'; msg.textContent = 'Erreur réseau : rien n\'a été enregistré.'; return null; })
            .finally(refresh);
    }

    const BLC_RE = /^[0-9]{1,<?= ColisBlc::MAX_LENGTH ?>}$/; // N° de BLC : chiffres uniquement, <?= ColisBlc::MAX_LENGTH ?> max
    const cpLabel = cp => '<span class="blc-dcp small text-muted ms-1">CP ' + escapeHtml(cp) + '</span>';
    function assign() {
        const blc = input.value.trim();
        if (!blc) { input.focus(); return; }
        if (!BLC_RE.test(blc)) { input.classList.add('is-invalid'); input.focus(); input.select(); return; } // N° de BLC : chiffres uniquement
        const cp = normCp(cpInput.value);
        if (!isValidCp(cp)) { cpInput.classList.add('is-invalid'); cpInput.focus(); cpInput.select(); return; } // CP de livraison à confirmer
        send('/commandes-blc/assign', { blc_amf: blc, delivery_postal_code: cp }).then(sel => {
            if (!sel) return;
            const now = new Date().toLocaleString('fr-FR', { day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit' }).replace(',', '');
            sel.forEach(r => {
                r.dataset.blc = blc;
                r.querySelector('.blc-cell').innerHTML = blcLink(blc, 'fresh') + cpLabel(cp) + '<div class="small text-muted">' + now + ' · vous</div>';
                r.querySelector('.colis-check').checked = false;
            });
            // Un seul CP par BLC : les autres colis affichés de ce BLC prennent aussi le code confirmé
            rows.filter(r => r.dataset.blc === blc).forEach(r => {
                r.dataset.dcp = cp;
                const span = r.querySelector('.blc-dcp');
                if (span) span.textContent = 'CP ' + cp;
            });
            input.value = '';
            refresh();
        });
    }
    assignBtn.addEventListener('click', assign);
    // Signalement immédiat d'une lettre, d'un espace ou d'un symbole dans le N° de BLC
    input.addEventListener('input', () => input.classList.toggle('is-invalid', input.value.trim() !== '' && !BLC_RE.test(input.value.trim())));
    cpInput.addEventListener('input', () => cpInput.classList.toggle('is-invalid', cpInput.value.trim() !== '' && !isValidCp(normCp(cpInput.value))));
    modalEl.addEventListener('hidden.bs.modal', () => { input.classList.remove('is-invalid'); cpInput.classList.remove('is-invalid'); });
    // Entrée dans le N° de BLC → passage au code postal à confirmer ; Entrée dans le code postal → attribution
    input.addEventListener('keydown', e => {
        if (e.key !== 'Enter') return;
        e.preventDefault();
        const blc = input.value.trim();
        if (!blc || !BLC_RE.test(blc)) { if (blc) input.classList.add('is-invalid'); return; }
        cpInput.focus(); cpInput.select();
    });
    cpInput.addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); if (!assignBtn.disabled) assign(); } });

    removeBtn.addEventListener('click', () => {
        const n = selectedRows().filter(r => r.dataset.blc !== '').length;
        if (!confirm('Retirer le BL Tunisie de ' + n + ' colis ?')) return;
        send('/commandes-blc/remove', {}).then(sel => {
            if (!sel) return;
            // Seuls les colis réellement libérés (ceux déjà dans un pré-BL AMF restent tels quels)
            const done = new Set((sel.data.removed_ids || []).map(String));
            sel.filter(r => done.has(r.dataset.id)).forEach(r => { r.dataset.blc = ''; r.dataset.dcp = ''; r.querySelector('.blc-cell').innerHTML = '<span class="blc-none">Aucun</span>'; r.querySelector('.colis-check').checked = false; });
            refresh();
        });
    });
    refresh();
});
</script>
