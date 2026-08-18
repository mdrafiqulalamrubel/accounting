<?php
/**
 * modules/manufacturing/wo_form.php  —  Create Work Order
 */
require_once dirname(__DIR__, 2) . '/config/config.php';
require_once __DIR__ . '/Manufacturing.php';

Auth::check();
$companyId = Auth::companyId();
$bomId     = (int)($_GET['bom_id'] ?? 0);
$pageTitle = 'New Work Order';

$bom       = $bomId ? Manufacturing::findBOM($bomId, $companyId) : null;
$boms      = Manufacturing::getBOMs($companyId);
$boms      = array_filter($boms, fn($b) => $b['is_active']);
$warehouses= Manufacturing::getWarehouses($companyId);

// POST handler
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'create_wo') {
            $id = Manufacturing::createWO($_POST, $companyId);
            echo json_encode(['ok' => true, 'id' => $id, 'msg' => 'Work Order created.']);
        } elseif ($action === 'get_bom') {
            $b = Manufacturing::findBOM((int)$_POST['bom_id'], $companyId);
            echo json_encode($b ?: ['ok' => false]);
        } elseif ($action === 'check_feasibility') {
            $r = Manufacturing::checkFeasibility((int)$_POST['bom_id'], (float)$_POST['qty'], $companyId);
            echo json_encode($r);
        } else {
            echo json_encode(['ok' => false, 'msg' => 'Unknown action.']);
        }
    } catch (Exception $e) {
        echo json_encode(['ok' => false, 'msg' => $e->getMessage()]);
    }
    exit;
}

include '../../templates/header.php';
?>

<div class="page-header">
    <h1><i class="fas fa-industry me-2 text-success"></i>New Work Order</h1>
    <a href="wo_list.php" class="btn btn-outline-secondary btn-sm">
        <i class="fas fa-arrow-left me-1"></i>WO List
    </a>
</div>

<div class="row g-3">
    <div class="col-lg-5">
        <div class="card shadow-sm mb-3">
            <div class="card-header py-2 bg-success text-white">
                <i class="fas fa-info-circle me-1"></i> Work Order Details
            </div>
            <div class="card-body">
                <div class="mb-3">
                    <label class="form-label fw-semibold">Bill of Materials <span class="text-danger">*</span></label>
                    <select id="bomId" class="form-select" onchange="onBOMChange()" required>
                        <option value="">— Select BOM —</option>
                        <?php foreach ($boms as $b): ?>
                        <option value="<?= $b['id'] ?>"
                                data-qty="<?= $b['qty_produced'] ?>"
                                data-unit="<?= htmlspecialchars($b['unit_symbol'] ?? '') ?>"
                                <?= $bomId == $b['id'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($b['item_name'].' (v'.$b['version'].')') ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="row g-2 mb-3">
                    <div class="col-7">
                        <label class="form-label fw-semibold">Planned Qty <span class="text-danger">*</span></label>
                        <div class="input-group">
                            <input type="number" id="qtyPlanned" class="form-control"
                                   step="0.01" min="0.01" value="<?= $bom ? $bom['qty_produced'] : 1 ?>"
                                   oninput="onQtyChange()">
                            <span class="input-group-text" id="unitLabel">
                                <?= htmlspecialchars($bom['unit_symbol'] ?? 'unit') ?>
                            </span>
                        </div>
                    </div>
                    <div class="col-5">
                        <label class="form-label fw-semibold">BOM Batch</label>
                        <span class="form-control-plaintext text-muted" id="bomBatchQty">
                            <?= $bom ? number_format($bom['qty_produced'], 2) : '—' ?>
                        </span>
                    </div>
                </div>
                <div class="row g-2 mb-3">
                    <div class="col-6">
                        <label class="form-label fw-semibold">Planned Date <span class="text-danger">*</span></label>
                        <input type="date" id="plannedDate" class="form-control" value="<?= date('Y-m-d') ?>">
                    </div>
                    <div class="col-6">
                        <label class="form-label fw-semibold">Target Completion</label>
                        <input type="date" id="completionDate" class="form-control">
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-semibold">Finished Goods Warehouse</label>
                    <select id="warehouseId" class="form-select">
                        <option value="">— Default Warehouse —</option>
                        <?php foreach ($warehouses as $w): ?>
                        <option value="<?= $w['id'] ?>"><?= htmlspecialchars($w['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-semibold">Notes</label>
                    <textarea id="woNotes" class="form-control" rows="2" placeholder="Production notes…"></textarea>
                </div>
                <div class="d-grid gap-2">
                    <button type="button" class="btn btn-success" onclick="createWO()">
                        <i class="fas fa-check-circle me-1"></i>Create Work Order
                    </button>
                </div>
            </div>
        </div>
    </div>

    <div class="col-lg-7">
        <!-- BOM Preview / Feasibility -->
        <div class="card shadow-sm mb-3" id="bomPreviewCard" style="<?= $bom ? '' : 'display:none' ?>">
            <div class="card-header py-2 bg-dark text-white d-flex justify-content-between">
                <span><i class="fas fa-layer-group me-1"></i>BOM Components</span>
                <span id="feasBadge" class="badge bg-secondary">Select qty to check</span>
            </div>
            <div class="table-responsive">
                <table class="table table-sm mb-0">
                    <thead class="table-secondary">
                        <tr>
                            <th>Component</th>
                            <th class="text-end">Required</th>
                            <th class="text-end">Available</th>
                            <th class="text-end">Shortfall</th>
                            <th class="text-center">Status</th>
                        </tr>
                    </thead>
                    <tbody id="feasibilityBody">
                        <tr><td colspan="5" class="text-muted text-center py-2">Select a BOM to preview components.</td></tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Cost Estimate -->
        <div class="card shadow-sm" id="costEstCard" style="display:none">
            <div class="card-header py-2 bg-light">
                <i class="fas fa-coins me-1"></i> Estimated Production Cost
            </div>
            <div class="card-body py-2">
                <div class="row g-3">
                    <div class="col-4 text-center">
                        <div class="text-muted small">Material Cost</div>
                        <div class="fs-5 fw-bold text-primary" id="estMaterial">0.00</div>
                    </div>
                    <div class="col-4 text-center">
                        <div class="text-muted small">Per Unit</div>
                        <div class="fs-5 fw-bold text-success" id="estPerUnit">0.00</div>
                    </div>
                    <div class="col-4 text-center">
                        <div class="text-muted small">Total (est.)</div>
                        <div class="fs-5 fw-bold" id="estTotal">0.00</div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
let currentBOM = <?= $bom ? json_encode($bom) : 'null' ?>;

document.addEventListener('DOMContentLoaded', () => {
    if (currentBOM) { renderFeasibility(); }
});

function onBOMChange() {
    const id = document.getElementById('bomId').value;
    if (!id) {
        currentBOM = null;
        document.getElementById('bomPreviewCard').style.display = 'none';
        document.getElementById('costEstCard').style.display    = 'none';
        return;
    }
    fetch('wo_form.php', {
        method: 'POST',
        body: new URLSearchParams({action:'get_bom', bom_id:id})
    })
    .then(r => r.json())
    .then(b => {
        if (!b || b.ok === false) return;
        currentBOM = b;
        document.getElementById('unitLabel').textContent    = b.unit_symbol || 'unit';
        document.getElementById('bomBatchQty').textContent  = parseFloat(b.qty_produced).toFixed(2);
        document.getElementById('qtyPlanned').value         = b.qty_produced;
        document.getElementById('bomPreviewCard').style.display = '';
        renderFeasibility();
    });
}

function onQtyChange() { renderFeasibility(); }

function renderFeasibility() {
    if (!currentBOM) return;
    const qty = parseFloat(document.getElementById('qtyPlanned').value || 1);
    fetch('wo_form.php', {
        method: 'POST',
        body: new URLSearchParams({action:'check_feasibility', bom_id:currentBOM.id, qty})
    })
    .then(r => r.json())
    .then(res => {
        if (!res.components) return;
        const badge = document.getElementById('feasBadge');
        badge.textContent  = res.can_make ? '✓ Stock OK' : '✗ Stock Short';
        badge.className    = 'badge bg-' + (res.can_make ? 'success' : 'danger');

        let totalMat = 0;
        const tbody  = document.getElementById('feasibilityBody');
        tbody.innerHTML = res.components.map(c => {
            const ok  = c.sufficient;
            totalMat += c.required * (c.purchase_price || 0);
            return `<tr class="${ok ? '' : (c.is_optional ? 'table-warning' : 'table-danger bg-opacity-10')}">
                <td>${c.item_name} <code class="text-secondary small">${c.item_code}</code>
                    ${c.is_optional ? '<span class="badge bg-warning text-dark ms-1" style="font-size:0.65em">Optional</span>' : ''}
                </td>
                <td class="text-end">${c.required.toFixed(4)} ${c.unit_symbol}</td>
                <td class="text-end ${ok?'text-success':'text-danger'}">${c.available.toFixed(4)}</td>
                <td class="text-end text-danger">${c.shortfall > 0 ? c.shortfall.toFixed(4) : '—'}</td>
                <td class="text-center">${ok
                    ? '<span class="badge bg-success">OK</span>'
                    : (c.is_optional
                        ? '<span class="badge bg-warning text-dark">Optional</span>'
                        : '<span class="badge bg-danger">SHORT</span>')}</td>
            </tr>`;
        }).join('');

        // Cost estimate
        const perUnit = qty > 0 ? totalMat / qty : 0;
        document.getElementById('estMaterial').textContent = totalMat.toFixed(2);
        document.getElementById('estPerUnit').textContent  = perUnit.toFixed(4);
        document.getElementById('estTotal').textContent    = totalMat.toFixed(2);
        document.getElementById('costEstCard').style.display = '';
    });
}

function createWO() {
    const bomId = document.getElementById('bomId').value;
    const qty   = document.getElementById('qtyPlanned').value;
    const date  = document.getElementById('plannedDate').value;
    if (!bomId) { showToast('Select a BOM.','warning'); return; }
    if (!qty || parseFloat(qty) <= 0) { showToast('Enter planned quantity.','warning'); return; }
    if (!date)  { showToast('Select planned date.','warning'); return; }

    fetch('wo_form.php', {
        method: 'POST',
        body: new URLSearchParams({
            action:          'create_wo',
            bom_id:          bomId,
            qty_planned:     qty,
            planned_date:    date,
            completion_date: document.getElementById('completionDate').value,
            warehouse_id:    document.getElementById('warehouseId').value,
            notes:           document.getElementById('woNotes').value,
        })
    })
    .then(r => r.json())
    .then(res => {
        showToast(res.msg, res.ok ? 'success' : 'danger');
        if (res.ok) setTimeout(() => window.location.href = 'wo_view.php?id=' + res.id, 700);
    })
    .catch(() => showToast('Network error.','danger'));
}
</script>

<?php include '../../templates/footer.php'; ?>
