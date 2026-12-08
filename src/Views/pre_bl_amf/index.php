<?php
// src/Views/pre_bl_amf/index.php — BL Tunisie de tous les sites, à regrouper dans un pré-BL AMF
// Variables : $bls (PreBlAmf::getBlTunisie), $colisByBl (PreBlAmf::getColisByBl), $filters, $weeks, $sites, $isAdmin, $baseUrl
use App\Models\ColisBlc;
$colisByBl = $colisByBl ?? [];

$fmtQty = fn($q) => is_numeric($q) ? rtrim(rtrim(number_format((float)$q, 3, ',', ' '), '0'), ',') : '';
$fmtDate = fn($d, $f = 'd/m/y') => $d ? (new DateTime($d))->format($f) : '';
$nbMissing = count(array_filter($bls, fn($b) => $b['pre_bl_amf'] === null));
?>
<style>
    #preBlTable td, #preBlTable th { vertical-align: middle; }
    #preBlTable tr.selected td { background: #fff3cd; }
    #preBlTable .bl-num, .pre-badge { font-family: var(--bs-font-monospace); font-weight: 600; }
    .pre-badge { background: #e7f1ff; border: 1px solid #9ec5fe; border-radius: .25rem; padding: .05rem .45rem; color: #084298; }
    .sel-list { max-height: 150px; overflow-y: auto; display: flex; flex-wrap: wrap; gap: 4px; }
    .sel-list span { font-family: var(--bs-font-monospace); font-size: .78rem; background: #f1f3f5; border: 1px solid #dee2e6; border-radius: .25rem; padding: 0 .4rem; }
    /* Ouverture d'une ligne BL : contenu (colis) */
    #preBlTable tr.bl-row { cursor: pointer; }
    #preBlTable .bl-toggle { border: 0; background: none; padding: 0 .2rem; color: #6c757d; }
    #preBlTable .bl-toggle i { transition: transform .15s; }
    #preBlTable tr.bl-row.open .bl-toggle i { transform: rotate(90deg); }
    #preBlTable tr.bl-row.open td { border-bottom-color: transparent; }
    #preBlTable tr.bl-detail > td { background: #f8f9fa; padding: 6px 10px 12px 44px; }
    #preBlTable .bl-detail table { font-size: .8rem; background: #fff; margin: 0; }
    #preBlTable .bl-detail th { font-weight: 600; background: #f1f3f5; white-space: nowrap; }
    #preBlTable .bl-detail .mono { font-family: var(--bs-font-monospace); }
</style>

<form method="get" action="<?= htmlspecialchars($baseUrl) ?>/pre-bl-amf" class="row gx-2 gy-2 align-items-end mb-2">
    <div class="col-md-2">
        <label for="status" class="form-label form-label-sm mb-0 small">Pré-BL AMF</label>
        <select name="status" id="status" class="form-select form-select-sm" onchange="this.form.submit();">
            <option value="missing" <?= $filters['status'] === 'missing' ? 'selected' : '' ?>>BL Tunisie sans pré-BL</option>
            <option value="filled" <?= $filters['status'] === 'filled' ? 'selected' : '' ?>>BL Tunisie avec pré-BL</option>
            <option value="" <?= $filters['status'] === '' ? 'selected' : '' ?>>Tous les BL Tunisie</option>
        </select>
    </div>
    <div class="col-md-2">
        <label for="site" class="form-label form-label-sm mb-0 small">Site</label>
        <select name="site" id="site" class="form-select form-select-sm" onchange="this.form.submit();" <?= $isAdmin ? '' : 'disabled title="Votre site"' ?>>
            <?php if ($isAdmin): ?><option value="">Tous les sites</option><?php endif; ?>
            <?php foreach ($sites as $s): ?>
                <?php if (!$isAdmin && (int)$s->id !== (int)$filters['site_id']) continue; ?>
                <option value="<?= (int)$s->id ?>" <?= (int)$filters['site_id'] === (int)$s->id ? 'selected' : '' ?>><?= htmlspecialchars($s->name) ?> (<?= htmlspecialchars($s->code) ?>)</option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="col-md-2">
        <label for="week" class="form-label form-label-sm mb-0 small">Semaine d'expédition</label>
        <select name="week" id="week" class="form-select form-select-sm" onchange="this.form.submit();">
            <option value="">Toutes les semaines</option>
            <?php foreach ($weeks as $w): ?>
                <?php $val = sprintf('%d-W%02d', $w['year'], $w['week']); ?>
                <option value="<?= $val ?>" <?= $filters['week'] === $val ? 'selected' : '' ?>>S<?= sprintf('%02d', $w['week']) ?> <?= $w['year'] ?> — <?= $w['nb_bl'] ?> BL Tunisie</option>
            <?php endforeach; ?>
            <?php if ($filters['week'] !== '' && !in_array($filters['week'], array_map(fn($w) => sprintf('%d-W%02d', $w['year'], $w['week']), $weeks), true)): ?>
                <option value="<?= htmlspecialchars($filters['week']) ?>" selected><?= htmlspecialchars($filters['week']) ?></option>
            <?php endif; ?>
        </select>
    </div>
    <div class="col-md-3">
        <label for="q" class="form-label form-label-sm mb-0 small">Recherche</label>
        <input type="text" name="q" id="q" class="form-control form-control-sm" placeholder="BL Tunisie, pré-BL, commande, client, CP" value="<?= htmlspecialchars($filters['q']) ?>">
    </div>
    <div class="col-md-3">
        <button type="submit" class="btn btn-sm btn-outline-primary"><i class="fas fa-filter"></i> Filtrer</button>
        <a href="<?= htmlspecialchars($baseUrl) ?>/pre-bl-amf" class="btn btn-sm btn-outline-secondary" title="Réinitialiser"><i class="fas fa-times"></i></a>
    </div>
</form>

<div class="d-flex flex-wrap align-items-center mb-2 gap-2">
    <strong><?= count($bls) ?></strong> BL Tunisie
    · <span class="badge bg-<?= $nbMissing ? 'warning text-dark' : 'success' ?>"><?= $nbMissing ?> sans pré-BL AMF</span>
    <span class="d-none ms-2" id="actionBar">
        <button type="button" class="btn btn-sm btn-primary" id="openModal"><i class="fas fa-layer-group me-1"></i><strong class="sel-count">0</strong> BL Tunisie
            <span class="ms-2 ps-2 border-start border-light">Attribuer un pré-BL AMF</span></button>
        <button type="button" class="btn btn-sm btn-light border" id="clearBtn" title="Tout décocher"><i class="fas fa-times"></i></button>
    </span>
    <?php if ($bls): ?>
        <span class="ms-auto">
            <button type="button" class="btn btn-sm btn-outline-secondary" id="expandAll"><i class="fas fa-plus-square me-1"></i>Tout ouvrir</button>
            <button type="button" class="btn btn-sm btn-outline-secondary" id="collapseAll"><i class="fas fa-minus-square me-1"></i>Tout fermer</button>
        </span>
    <?php endif; ?>
</div>

<?php if (!$bls): ?>
    <div class="alert alert-info">Aucun BL Tunisie pour ces critères.</div>
<?php else: ?>
    <div class="table-responsive">
        <table class="table table-sm table-hover align-middle mb-0" id="preBlTable">
            <thead class="table-light">
                <tr>
                    <th style="width: 32px;"><input type="checkbox" class="form-check-input" id="checkAll" title="Tout cocher"></th>
                    <th style="width: 28px;"></th>
                    <th>BL Tunisie</th>
                    <th>Site</th>
                    <th>Commande AMF</th>
                    <th>Client(s)</th>
                    <th>CP livraison</th>
                    <th class="text-end">Colis</th>
                    <th class="text-end">Qté</th>
                    <th>Expédition</th>
                    <th>Saisi</th>
                    <th>Pré-BL AMF</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($bls as $b): ?>
                <?php $detailId = 'bl-detail-' . preg_replace('/\D/', '', $b['bl_tunisie']); ?>
                <tr class="bl-row" data-bl="<?= htmlspecialchars($b['bl_tunisie']) ?>" data-pre="<?= htmlspecialchars($b['pre_bl_amf'] ?? '') ?>" data-cp="<?= htmlspecialchars($b['delivery_postal_codes'] ?? '') ?>">
                    <td><input type="checkbox" class="form-check-input bl-check" aria-label="Sélectionner le BL Tunisie <?= htmlspecialchars($b['bl_tunisie']) ?>"></td>
                    <td><button type="button" class="bl-toggle" aria-expanded="false" aria-controls="<?= $detailId ?>" title="Voir le contenu du BL Tunisie"><i class="fas fa-chevron-right"></i></button></td>
                    <td class="bl-num">
                        <?php if ($isAdmin): ?>
                            <a href="<?= htmlspecialchars($baseUrl) ?>/commandes-blc/detail?blc=<?= urlencode($b['bl_tunisie']) ?>&site=<?= (int)$b['site_id'] ?>" title="Récapitulatif du BL Tunisie"><?= htmlspecialchars($b['bl_tunisie']) ?></a>
                        <?php else: ?><?= htmlspecialchars($b['bl_tunisie']) ?><?php endif; ?>
                    </td>
                    <td class="small"><?= htmlspecialchars($b['sites'] ?? '') ?></td>
                    <td class="small"><?= htmlspecialchars($b['orders'] ?? '') ?></td>
                    <td class="small"><?= htmlspecialchars($b['clients'] ?? '') ?></td>
                    <td class="small"><?= htmlspecialchars($b['delivery_postal_codes'] ?? '') ?></td>
                    <td class="small text-end"><?= (int)$b['nb_colis'] ?></td>
                    <td class="small text-end"><?= $fmtQty($b['total_qty']) ?></td>
                    <td class="small"><?= $fmtDate($b['ship_date']) ?></td>
                    <td class="small text-muted"><?= $fmtDate($b['bl_at'], 'd/m/y H:i') ?><?= $b['bl_by'] ? ' · ' . htmlspecialchars($b['bl_by']) : '' ?></td>
                    <td>
                        <?php if ($b['pre_bl_amf'] !== null): ?>
                            <span class="pre-badge"><?= htmlspecialchars($b['pre_bl_amf']) ?></span>
                            <div class="small text-muted"><?= $fmtDate($b['pre_bl_at'], 'd/m/y H:i') ?><?= $b['pre_bl_by'] ? ' · ' . htmlspecialchars($b['pre_bl_by']) : '' ?></div>
                        <?php else: ?>
                            <span class="text-muted fst-italic">Aucun</span>
                        <?php endif; ?>
                    </td>
                </tr>
                <tr class="bl-detail d-none" id="<?= $detailId ?>">
                    <td colspan="12">
                        <?php $content = $colisByBl[$b['bl_tunisie']] ?? []; ?>
                        <?php if (!$content): ?>
                            <span class="small text-muted fst-italic">Contenu indisponible.</span>
                        <?php else: ?>
                            <table class="table table-sm table-bordered">
                                <thead><tr>
                                    <th>Colis</th><th>Groupage</th><th>Palette</th><th>Packing List</th><th>Commande AMF</th>
                                    <th>Ligne</th><th>Réf. article</th><th>Libellé</th><th class="text-end">Qté</th><th>Unité</th>
                                </tr></thead>
                                <tbody>
                                <?php foreach ($content as $c): ?>
                                    <tr>
                                        <td class="mono"><?= htmlspecialchars($c['package_number'] ?? '') ?></td>
                                        <td class="mono"><?= htmlspecialchars($c['groupage'] ?? '') ?></td>
                                        <td class="mono"><?= htmlspecialchars($c['palette_code'] ?? '') ?></td>
                                        <td><?= htmlspecialchars($c['pl_reference'] ?? '') ?></td>
                                        <td><?= htmlspecialchars($c['order_ref'] ?? '') ?></td>
                                        <td><?= htmlspecialchars($c['line_number'] ?? '') ?></td>
                                        <td><?= htmlspecialchars($c['article_reference'] ?? '') ?></td>
                                        <td><?= htmlspecialchars($c['label'] ?? '') ?></td>
                                        <td class="text-end"><?= $fmtQty($c['quantity']) ?></td>
                                        <td><?= htmlspecialchars($c['unit'] ?? '') ?></td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <div class="modal fade" id="preModal" tabindex="-1" aria-labelledby="preModalTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header py-2">
                    <h5 class="modal-title" id="preModalTitle"><i class="fas fa-layer-group me-1"></i>Pré-BL AMF</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button>
                </div>
                <div class="modal-body">
                    <p class="mb-1"><strong class="sel-count">0</strong> BL Tunisie sélectionné(s) :</p>
                    <div class="sel-list mb-2" id="selList"></div>
                    <div class="small mb-2" id="selInfo"></div>
                    <label for="preInput" class="form-label mb-1">N° de pré-BL AMF</label>
                    <input type="text" class="form-control form-control-lg" id="preInput" maxlength="<?= ColisBlc::MAX_LENGTH ?>" autocomplete="off"
                           inputmode="numeric" placeholder="<?= ColisBlc::MAX_LENGTH ?> chiffres max, puis Entrée">
                    <div class="invalid-feedback">Chiffres uniquement (<?= ColisBlc::MAX_LENGTH ?> max).</div>
                    <div class="small mt-2" id="msg"></div>
                </div>
                <div class="modal-footer py-2 justify-content-between">
                    <button type="button" class="btn btn-sm btn-outline-danger" id="removeBtn"><i class="fas fa-eraser me-1"></i>Retirer le pré-BL AMF</button>
                    <div>
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Annuler</button>
                        <button type="button" class="btn btn-success" id="assignBtn"><i class="fas fa-check me-1"></i>Attribuer</button>
                    </div>
                </div>
            </div>
        </div>
    </div>
<?php endif; ?>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const table = document.getElementById('preBlTable');
    if (!table) return;
    const baseUrl = '<?= htmlspecialchars($baseUrl, ENT_QUOTES) ?>';
    const rows = Array.from(table.querySelectorAll('tbody tr.bl-row'));

    // Ouverture d'une ligne BL : clic sur le chevron ou sur la ligne (hors case à cocher et lien)
    function setOpen(row, open) {
        const detail = document.getElementById(row.querySelector('.bl-toggle').getAttribute('aria-controls'));
        row.classList.toggle('open', open);
        row.querySelector('.bl-toggle').setAttribute('aria-expanded', open ? 'true' : 'false');
        if (detail) detail.classList.toggle('d-none', !open);
    }
    rows.forEach(r => r.addEventListener('click', e => {
        if (e.target.closest('input, a') ) return;
        setOpen(r, !r.classList.contains('open'));
    }));
    document.getElementById('expandAll').addEventListener('click', () => rows.forEach(r => setOpen(r, true)));
    document.getElementById('collapseAll').addEventListener('click', () => rows.forEach(r => setOpen(r, false)));
    const bar = document.getElementById('actionBar');
    const modalEl = document.getElementById('preModal');
    const modal = bootstrap.Modal.getOrCreateInstance(modalEl);
    const input = document.getElementById('preInput');
    const msg = document.getElementById('msg');
    const assignBtn = document.getElementById('assignBtn');
    const removeBtn = document.getElementById('removeBtn');
    const RE = /^[0-9]{1,<?= ColisBlc::MAX_LENGTH ?>}$/;
    const esc = s => s.replace(/[&<>"']/g, ch => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ch]));
    const csrf = () => window.csrfToken ? window.csrfToken() : (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
    const selected = () => rows.filter(r => r.querySelector('.bl-check').checked);
    let lastClicked = null;

    function refresh() {
        const sel = selected();
        rows.forEach(r => r.classList.toggle('selected', r.querySelector('.bl-check').checked));
        bar.classList.toggle('d-none', sel.length === 0);
        document.querySelectorAll('.sel-count').forEach(el => el.textContent = sel.length);
        document.getElementById('selList').innerHTML = sel.map(r => '<span>' + esc(r.dataset.bl) + '</span>').join('');
        const pres = [...new Set(sel.map(r => r.dataset.pre).filter(p => p !== ''))];
        const cps = [...new Set(sel.flatMap(r => r.dataset.cp.split(',').map(s => s.trim())).filter(c => c !== ''))];
        let info = pres.length ? pres.length + ' pré-BL actuel(s) : ' + pres.join(', ') + ' (sera remplacé).' : 'Aucun de ces BL n\'a encore de pré-BL AMF.';
        if (cps.length > 1) info += ' ⚠ Codes postaux de livraison différents : ' + cps.join(', ') + '.';
        const infoEl = document.getElementById('selInfo');
        infoEl.textContent = info;
        infoEl.className = 'small mb-2 ' + (cps.length > 1 ? 'text-danger fw-semibold' : 'text-muted');
        removeBtn.disabled = pres.length === 0;
        document.getElementById('checkAll').checked = sel.length > 0 && sel.length === rows.length;
    }
    rows.forEach((r, idx) => r.querySelector('.bl-check').addEventListener('click', e => {
        // Maj+clic : coche / décoche toute la plage
        if (e.shiftKey && lastClicked !== null) {
            const [a, b] = [Math.min(lastClicked, idx), Math.max(lastClicked, idx)];
            for (let i = a; i <= b; i++) rows[i].querySelector('.bl-check').checked = e.target.checked;
        }
        lastClicked = idx;
        refresh();
    }));
    document.getElementById('checkAll').addEventListener('change', e => { rows.forEach(r => r.querySelector('.bl-check').checked = e.target.checked); refresh(); });
    document.getElementById('clearBtn').addEventListener('click', () => { rows.forEach(r => r.querySelector('.bl-check').checked = false); refresh(); });
    document.getElementById('openModal').addEventListener('click', () => { msg.textContent = ''; input.classList.remove('is-invalid'); modal.show(); });
    modalEl.addEventListener('shown.bs.modal', () => { input.focus(); input.select(); });

    function send(url, extra) {
        const body = new URLSearchParams(extra);
        selected().forEach(r => body.append('bl_tunisie[]', r.dataset.bl));
        assignBtn.disabled = removeBtn.disabled = true;
        return fetch(baseUrl + url, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-Token': csrf() },
            body
        })
            .then(r => r.json().catch(() => ({ error: 'Réponse invalide du serveur (' + r.status + ').' })).then(data => ({ ok: r.ok, data })))
            .then(({ ok, data }) => {
                if (ok) {
                    modal.hide();
                    if (typeof window.showToast === 'function') window.showToast(esc(data.message), 'success'); else alert(data.message);
                    setTimeout(() => location.reload(), 800); // liste rechargée : regroupements et statuts à jour
                    return;
                }
                if (data.confirm_add && window.confirm(data.error + '\n\nAjouter ces BL Tunisie à ce pré-BL AMF ?')) {
                    return send(url, Object.assign({}, extra, { add_to_existing: '1' }));
                }
                msg.className = 'small mt-2 text-danger fw-semibold';
                msg.textContent = data.error || 'Erreur.';
            })
            .catch(() => { msg.className = 'small mt-2 text-danger fw-semibold'; msg.textContent = 'Erreur réseau : rien n\'a été enregistré.'; })
            .finally(() => { assignBtn.disabled = false; refresh(); });
    }
    function assign() {
        const v = input.value.trim();
        if (!RE.test(v)) { input.classList.add('is-invalid'); input.focus(); input.select(); return; }
        send('/pre-bl-amf/assign', { pre_bl_amf: v });
    }
    assignBtn.addEventListener('click', assign);
    input.addEventListener('input', () => input.classList.toggle('is-invalid', input.value.trim() !== '' && !RE.test(input.value.trim())));
    input.addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); assign(); } });
    removeBtn.addEventListener('click', () => {
        if (!confirm('Retirer le pré-BL AMF de ' + selected().filter(r => r.dataset.pre !== '').length + ' BL Tunisie ?')) return;
        send('/pre-bl-amf/remove', {});
    });
    refresh();
});
</script>
