<?php
/**
 * modules/manufacturing/bom_form.php  —  Create / Edit BOM
 */
require_once dirname(__DIR__, 2) . '/config/config.php';
require_once __DIR__ . '/Manufacturing.php';

Auth::check();
$companyId = Auth::companyId();
// Support both ?edit= (canonical) and ?id= (legacy) URL parameter
$editId    = (int)($_GET['edit'] ?? $_GET['id'] ?? 0);
$bom       = $editId ? Manufacturing::findBOM($editId, $companyId) : null;
$pageTitle = $bom ? 'Edit BOM: '.($bom['bom_code'] ?: 'BOM-'.$bom['id']) : 'New Bill of Materials';

// POST save
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_bom') {
    header('Content-Type: application/json');
    try {
        $comps = json_decode($_POST['components'] ?? '[]', true);
        $id    = Manufacturing::saveBOM($_POST, $comps, $companyId);
        echo json_encode(['ok' => true, 'id' => $id, 'msg' => 'BOM saved successfully.']);
    } catch (Exception $e) {
        echo json_encode(['ok' => false, 'msg' => $e->getMessage()]);
    }
    exit;
}

$items      = Manufacturing::getItems($companyId);
$units      = Manufacturing::getUnits($companyId);
$finishedItems = array_filter($items, fn($i) => in_array($i['item_type'], ['goods','combo']));

include '../../templates/header.php';
?>

<style>
/* BOM Form responsive overrides */
@media (max-width: 991.98px) {
    .bom-header-col .sticky-top { position: static !important; }
}
/* Hide less critical columns on small screens */
@media (max-width: 767.98px) {
    .bom-comp-table th.hide-sm,
    .bom-comp-table td.hide-sm { display: none !important; }
    .bom-comp-table { font-size: 12px; }
    .bom-comp-table .form-select,
    .bom-comp-table .form-control { font-size: 12px; }
}
</style>

<div class="page-header">
    <h1><i class="fas fa-layer-group me-2 text-primary"></i><?= htmlspecialchars($pageTitle) ?></h1>
    <a href="<?= BASE_URL ?>modules/manufacturing/bom_list.php" class="btn btn-outline-secondary btn-sm">
        <i class="fas fa-arrow-left me-1"></i>Back to BOMs
    </a>
</div>

<div class="row g-3">
    <div class="col-lg-4 bom-header-col">
        <div class="card shadow-sm sticky-top" style="top:70px">
            <div class="card-header py-2 bg-primary text-white">
                <i class="fas fa-info-circle me-1"></i> BOM Header
            </div>
            <div class="card-body">
                <div class="mb-3">
                    <label class="form-label fw-semibold">Finished Product <span class="text-danger">*</span></label>
                    <select id="finishedItemId" class="form-select" required>
                        <option value="">— Select Item —</option>
                        <?php foreach ($finishedItems as $it): ?>
                        <option value="<?= $it['id'] ?>"
                                <?= ($bom && $bom['finished_item_id'] == $it['id']) ? 'selected' : '' ?>>
                            <?= htmlspecialchars($it['code'].' — '.$it['name']) ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="row g-2 mb-3">
                    <div class="col-8">
                        <label class="form-label fw-semibold">BOM Code</label>
                        <input type="text" id="bomCode" class="form-control"
                               placeholder="Auto if blank"
                               value="<?= htmlspecialchars($bom['bom_code'] ?? '') ?>">
                    </div>
                    <div class="col-4">
                        <label class="form-label fw-semibold">Version</label>
                        <input type="text" id="bomVersion" class="form-control"
                               value="<?= htmlspecialchars($bom['version'] ?? '1.0') ?>">
                    </div>
                </div>
                <div class="row g-2 mb-3">
                    <div class="col-7">
                        <label class="form-label fw-semibold">Qty Produced <span class="text-danger">*</span></label>
                        <input type="number" id="qtyProduced" class="form-control"
                               step="0.0001" min="0.0001"
                               value="<?= $bom['qty_produced'] ?? 1 ?>">
                        <small class="text-muted">Output quantity per batch</small>
                    </div>
                    <div class="col-5">
                        <label class="form-label fw-semibold">Unit</label>
                        <select id="unitId" class="form-select">
                            <option value="">— Unit —</option>
                            <?php foreach ($units as $u): ?>
                            <option value="<?= $u['id'] ?>"
                                    <?= ($bom && $bom['unit_id'] == $u['id']) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($u['symbol']) ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-semibold">BOM Type</label>
                    <select id="bomType" class="form-select">
                        <option value="standard" <?= ($bom['bom_type'] ?? '') === 'standard' ? 'selected' : '' ?>>Standard</option>
                        <option value="custom"   <?= ($bom['bom_type'] ?? '') === 'custom'   ? 'selected' : '' ?>>Custom</option>
                    </select>
                </div>
                <div class="mb-3">
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" id="isActive"
                               <?= (!$bom || $bom['is_active']) ? 'checked' : '' ?>>
                        <label class="form-check-label fw-semibold" for="isActive">Active BOM</label>
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-semibold">Notes</label>
                    <textarea id="bomNotes" class="form-control" rows="2"
                              placeholder="Optional manufacturing notes"><?= htmlspecialchars($bom['notes'] ?? '') ?></textarea>
                </div>

                <button type="button" class="btn btn-primary w-100" onclick="saveBOM()">
                    <i class="fas fa-save me-1"></i>Save BOM
                </button>
            </div>
        </div>
    </div>

    <div class="col-lg-8">
        <div class="card shadow-sm">
            <div class="card-header d-flex justify-content-between align-items-center py-2 bg-dark text-white">
                <span><i class="fas fa-cubes me-1"></i>Raw Materials / Components</span>
                <button type="button" class="btn btn-sm btn-outline-light" onclick="addComponent()">
                    <i class="fas fa-plus"></i> Add Component
                </button>
            </div>
            <div class="table-responsive">
                <table class="table table-sm mb-0 bom-comp-table">
                    <thead class="table-secondary">
                        <tr>
                            <th style="width:32px">#</th>
                            <th>Raw Material / Component <span class="text-danger">*</span></th>
                            <th class="text-end" style="width:100px">Qty <span class="text-danger">*</span></th>
                            <th style="width:75px">Unit</th>
                            <th class="text-center hide-sm" style="width:80px">Waste %</th>
                            <th class="text-center hide-sm" style="width:75px">Optional</th>
                            <th class="hide-sm" style="width:120px">Notes</th>
                            <th style="width:34px"></th>
                        </tr>
                    </thead>
                    <tbody id="componentsBody">
                    <?php if ($bom && !empty($bom['components'])): ?>
                        <?php foreach ($bom['components'] as $i => $c): ?>
                        <tr>
                            <td class="text-muted small text-center align-middle"><?= $i+1 ?></td>
                            <td>
                                <select class="form-select form-select-sm comp-item" onchange="onCompItemSelect(this)">
                                    <option value="">— Select Item —</option>
                                    <?php foreach ($items as $it): ?>
                                    <option value="<?= $it['id'] ?>"
                                            data-price="<?= $it['purchase_price'] ?>"
                                            data-uid="<?= $it['unit_id'] ?>"
                                            data-unit="<?= htmlspecialchars($it['unit_symbol'] ?? '') ?>"
                                            <?= $c['item_id'] == $it['id'] ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($it['code'].' — '.$it['name']) ?>
                                    </option>
                                    <?php endforeach; ?>
                                </select>
                            </td>
                            <td><input type="number" class="form-control form-control-sm text-end comp-qty"
                                       step="0.0001" min="0.0001"
                                       value="<?= $c['qty'] ?>"></td>
                            <td>
                                <select class="form-select form-select-sm comp-unit">
                                    <option value="">—</option>
                                    <?php foreach ($units as $u): ?>
                                    <option value="<?= $u['id'] ?>" <?= $c['unit_id'] == $u['id'] ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($u['symbol']) ?>
                                    </option>
                                    <?php endforeach; ?>
                                </select>
                            </td>
                            <td class="hide-sm"><input type="number" class="form-control form-control-sm text-center comp-waste"
                                       step="0.01" min="0" max="100"
                                       value="<?= $c['waste_pct'] ?>"></td>
                            <td class="text-center hide-sm">
                                <input class="form-check-input comp-optional" type="checkbox"
                                       <?= $c['is_optional'] ? 'checked' : '' ?>>
                            </td>
                            <td class="hide-sm"><input type="text" class="form-control form-control-sm comp-notes"
                                       value="<?= htmlspecialchars($c['notes'] ?? '') ?>"
                                       placeholder="Note"></td>
                            <td><button type="button" class="btn btn-link btn-sm p-0 text-danger"
                                        onclick="removeComponent(this)"><i class="fas fa-times"></i></button></td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <div class="card-footer py-2">
                <small class="text-muted">
                    <i class="fas fa-info-circle me-1"></i>
                    Waste % is added to the required qty when issuing materials to a Work Order.
                    Optional components won't block Work Order creation if out of stock.
                </small>
            </div>
        </div>

        <!-- Cost Preview -->
        <div class="card shadow-sm mt-3">
            <div class="card-header py-2 bg-light">
                <i class="fas fa-calculator me-1"></i> Estimated Material Cost Preview
            </div>
            <div class="card-body p-0">
                <table class="table table-sm mb-0">
                    <thead class="table-secondary">
                        <tr>
                            <th>Component</th>
                            <th class="text-end">Qty</th>
                            <th class="text-end">Unit Price</th>
                            <th class="text-end">Line Cost</th>
                        </tr>
                    </thead>
                    <tbody id="costPreviewBody">
                        <tr><td colspan="4" class="text-muted text-center py-2">Add components to see cost preview.</td></tr>
                    </tbody>
                    <tfoot class="table-light fw-semibold">
                        <tr>
                            <td colspan="3" class="text-end">Total Material Cost</td>
                            <td class="text-end text-primary" id="totalMaterialCost">0.00</td>
                        </tr>
                        <tr>
                            <td colspan="3" class="text-end text-muted small">Cost per Unit (<?= htmlspecialchars($bom['unit_symbol'] ?? 'unit') ?>)</td>
                            <td class="text-end text-muted small" id="costPerUnit">0.00</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
    </div>
</div>

<script>
const BOM_FORM_URL = '<?= BASE_URL ?>modules/manufacturing/bom_form.php';
const BOM_LIST_URL = '<?= BASE_URL ?>modules/manufacturing/bom_list.php';
const EDIT_ID      = <?= $editId ?: 0 ?>;
const ALL_ITEMS = <?= json_encode(array_map(fn($i) => [
    'id'            => $i['id'],
    'code'          => $i['code'],
    'name'          => $i['name'],
    'display'       => $i['code'].' — '.$i['name'],
    'purchase_price'=> (float)$i['purchase_price'],
    'unit_id'       => $i['unit_id'],
    'unit_symbol'   => $i['unit_symbol'] ?? '',
], $items)) ?>;

const ALL_UNITS = <?= json_encode(array_map(fn($u) => [
    'id' => $u['id'], 'symbol' => $u['symbol']
], $units)) ?>;

document.addEventListener('DOMContentLoaded', () => {
    const rows = document.querySelectorAll('#componentsBody tr');
    if (rows.length === 0) { addComponent(); addComponent(); }
    updateCostPreview();
    // Listen for changes on existing rows
    document.getElementById('componentsBody').addEventListener('input', updateCostPreview);
});

function addComponent(data = {}) {
    const n    = document.querySelectorAll('#componentsBody tr').length + 1;
    const tr   = document.createElement('tr');
    const opts = ALL_ITEMS.map(i =>
        `<option value="${i.id}" data-price="${i.purchase_price}"
                 data-uid="${i.unit_id}" data-unit="${i.unit_symbol}"
                 ${data.item_id == i.id ? 'selected' : ''}>${i.display}</option>`
    ).join('');
    const unitOpts = ALL_UNITS.map(u =>
        `<option value="${u.id}" ${data.unit_id == u.id ? 'selected' : ''}>${u.symbol}</option>`
    ).join('');

    tr.innerHTML = `
        <td class="text-muted small text-center align-middle">${n}</td>
        <td>
            <select class="form-select form-select-sm comp-item" onchange="onCompItemSelect(this)">
                <option value="">— Select Item —</option>${opts}
            </select>
        </td>
        <td><input type="number" class="form-control form-control-sm text-end comp-qty"
                   step="0.0001" min="0.0001" value="${data.qty || 1}"
                   oninput="updateCostPreview()"></td>
        <td>
            <select class="form-select form-select-sm comp-unit">
                <option value="">—</option>${unitOpts}
            </select>
        </td>
        <td class="hide-sm"><input type="number" class="form-control form-control-sm text-center comp-waste"
                   step="0.01" min="0" max="100" value="${data.waste_pct || 0}"
                   oninput="updateCostPreview()"></td>
        <td class="text-center hide-sm">
            <input class="form-check-input comp-optional" type="checkbox"
                   ${data.is_optional ? 'checked' : ''}>
        </td>
        <td class="hide-sm"><input type="text" class="form-control form-control-sm comp-notes"
                   value="${data.notes || ''}" placeholder="Note"></td>
        <td><button type="button" class="btn btn-link btn-sm p-0 text-danger"
                    onclick="removeComponent(this)"><i class="fas fa-times"></i></button></td>`;
    document.getElementById('componentsBody').appendChild(tr);
    updateLineNums();
}

function onCompItemSelect(sel) {
    const opt = sel.options[sel.selectedIndex];
    if (!opt.value) return;
    const tr  = sel.closest('tr');
    // Auto-set unit
    const unitSel = tr.querySelector('.comp-unit');
    if (opt.dataset.uid) {
        for (let o of unitSel.options) if (o.value == opt.dataset.uid) { o.selected = true; break; }
    }
    updateCostPreview();
}

function removeComponent(btn) {
    const rows = document.querySelectorAll('#componentsBody tr');
    if (rows.length <= 1) { showToast('BOM must have at least one component.','warning'); return; }
    btn.closest('tr').remove();
    updateLineNums();
    updateCostPreview();
}

function updateLineNums() {
    document.querySelectorAll('#componentsBody tr').forEach((tr,i) => {
        tr.querySelector('td:first-child').textContent = i + 1;
    });
}

function updateCostPreview() {
    let totalCost = 0;
    const rows = [];
    document.querySelectorAll('#componentsBody tr').forEach(tr => {
        const itemSel  = tr.querySelector('.comp-item');
        const qty      = parseFloat(tr.querySelector('.comp-qty')?.value  || 0);
        const wastePct = parseFloat(tr.querySelector('.comp-waste')?.value || 0);
        if (!itemSel?.value || qty <= 0) return;

        const opt      = itemSel.options[itemSel.selectedIndex];
        const price    = parseFloat(opt.dataset.price || 0);
        const effQty   = qty * (1 + wastePct / 100);
        const cost     = effQty * price;
        totalCost     += cost;

        rows.push({
            name:  opt.text.split(' — ')[1] || opt.text,
            qty:   effQty,
            price, cost,
        });
    });

    const qtyOut   = parseFloat(document.getElementById('qtyProduced').value || 1);
    const costPerU = qtyOut > 0 ? totalCost / qtyOut : 0;

    const tbody = document.getElementById('costPreviewBody');
    if (rows.length === 0) {
        tbody.innerHTML = '<tr><td colspan="4" class="text-muted text-center py-2">Add components to see cost preview.</td></tr>';
    } else {
        tbody.innerHTML = rows.map(r => `
            <tr>
                <td>${r.name}</td>
                <td class="text-end">${r.qty.toFixed(4)}</td>
                <td class="text-end">${r.price.toFixed(2)}</td>
                <td class="text-end fw-semibold">${r.cost.toFixed(2)}</td>
            </tr>`).join('');
    }
    document.getElementById('totalMaterialCost').textContent = totalCost.toFixed(2);
    document.getElementById('costPerUnit').textContent       = costPerU.toFixed(4);
}

function saveBOM() {
    const itemId = document.getElementById('finishedItemId').value;
    const qty    = document.getElementById('qtyProduced').value;
    if (!itemId) { showToast('Select a finished item.','warning'); return; }
    if (!qty || parseFloat(qty) <= 0) { showToast('Qty produced must be > 0.','warning'); return; }

    const components = [];
    document.querySelectorAll('#componentsBody tr').forEach(tr => {
        const itemId = tr.querySelector('.comp-item')?.value;
        const qty    = parseFloat(tr.querySelector('.comp-qty')?.value || 0);
        if (!itemId || qty <= 0) return;
        components.push({
            item_id:     itemId,
            qty,
            unit_id:     tr.querySelector('.comp-unit')?.value     || '',
            waste_pct:   tr.querySelector('.comp-waste')?.value    || 0,
            is_optional: tr.querySelector('.comp-optional')?.checked ? 1 : 0,
            notes:       tr.querySelector('.comp-notes')?.value    || '',
        });
    });

    if (components.length === 0) { showToast('Add at least one component.','warning'); return; }

    fetch(BOM_FORM_URL, {
        method: 'POST',
        body: new URLSearchParams({
            action:           'save_bom',
            id:               EDIT_ID,
            finished_item_id: itemId,
            bom_code:         document.getElementById('bomCode').value,
            qty_produced:     qty,
            unit_id:          document.getElementById('unitId').value,
            bom_type:         document.getElementById('bomType').value,
            version:          document.getElementById('bomVersion').value,
            is_active:        document.getElementById('isActive').checked ? 1 : 0,
            notes:            document.getElementById('bomNotes').value,
            components:       JSON.stringify(components),
        })
    })
    .then(r => r.json())
    .then(res => {
        showToast(res.msg, res.ok ? 'success' : 'danger');
        if (res.ok) setTimeout(() => window.location.href = BOM_LIST_URL, 700);
    })
    .catch(() => showToast('Network error.','danger'));
}

document.getElementById('qtyProduced').addEventListener('input', updateCostPreview);
</script>

<?php include '../../templates/footer.php'; ?>
