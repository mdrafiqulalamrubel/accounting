<?php
/**
 * modules/manufacturing/bom_list.php  —  Bill of Materials
 */
require_once dirname(__DIR__, 2) . '/config/config.php';
require_once __DIR__ . '/Manufacturing.php';

Auth::check();
$companyId = Auth::companyId();
$pageTitle = 'Bill of Materials';

// ── AJAX ────────────────────────────────────────────────────────────────────
// Resolve correct self URL for AJAX (works even when included via bom/index.php)
define('BOM_LIST_URL', BASE_URL . 'modules/manufacturing/bom_list.php');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'delete') {
            echo json_encode(Manufacturing::deleteBOM((int)$_POST['id'], $companyId));
        } elseif ($action === 'toggle_active') {
            $bom = Database::fetchOne('SELECT is_active FROM bom_headers WHERE id=? AND company_id=?', [(int)$_POST['id'], $companyId]);
            if (!$bom) throw new Exception('BOM not found.');
            Database::execute('UPDATE bom_headers SET is_active=? WHERE id=? AND company_id=?',
                [(int)!$bom['is_active'], (int)$_POST['id'], $companyId]);
            echo json_encode(['ok' => true, 'msg' => 'BOM status updated.']);
        } elseif ($action === 'check_feasibility') {
            $result = Manufacturing::checkFeasibility((int)$_POST['bom_id'], (float)$_POST['qty'], $companyId);
            echo json_encode($result);
        } else {
            echo json_encode(['ok' => false, 'msg' => 'Unknown action.']);
        }
    } catch (Exception $e) {
        echo json_encode(['ok' => false, 'msg' => $e->getMessage()]);
    }
    exit;
}

$search = $_GET['search'] ?? '';
$boms   = Manufacturing::getBOMs($companyId, $search);

include BASE_PATH . 'templates/header.php';
?>

<div class="page-header">
    <h1><i class="fas fa-layer-group me-2 text-primary"></i>Bill of Materials</h1>
    <div class="d-flex gap-2">
        <form method="get" class="d-flex gap-2">
            <input type="text" name="search" class="form-control form-control-sm"
                   placeholder="Search item or BOM code…"
                   value="<?= htmlspecialchars($search) ?>">
            <button class="btn btn-outline-primary btn-sm"><i class="fas fa-search"></i></button>
            <?php if ($search): ?>
            <a href="<?= BASE_URL ?>modules/manufacturing/bom_list.php" class="btn btn-outline-secondary btn-sm">Clear</a>
            <?php endif; ?>
        </form>
        <a href="<?= BASE_URL ?>modules/manufacturing/bom_form.php" class="btn btn-primary btn-sm">
            <i class="fas fa-plus me-1"></i>New BOM
        </a>
    </div>
</div>

<!-- Summary Cards -->
<div class="row g-3 mb-3">
    <div class="col-md-4">
        <div class="summary-card blue">
            <div class="label">Total BOMs</div>
            <div class="value"><?= count($boms) ?></div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="summary-card green">
            <div class="label">Active BOMs</div>
            <div class="value"><?= count(array_filter($boms, fn($b) => $b['is_active'])) ?></div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="summary-card">
            <div class="label">Standard BOMs</div>
            <div class="value"><?= count(array_filter($boms, fn($b) => $b['bom_type'] === 'standard')) ?></div>
        </div>
    </div>
</div>

<!-- Data Table -->
<div class="card shadow-sm">
    <div class="table-responsive">
        <table class="stmt-table">
            <thead>
                <tr>
                    <th>BOM Code</th>
                    <th>Finished Item</th>
                    <th>Type</th>
                    <th>Version</th>
                    <th class="text-end">Batch Qty</th>
                    <th class="text-center">Components</th>
                    <th class="text-end">Est. Unit Cost</th>
                    <th>Status</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($boms)): ?>
                <tr>
                    <td colspan="9" class="text-center text-muted py-4">
                        <i class="fas fa-layer-group fa-2x mb-2 d-block text-muted"></i>
                        No Bill of Materials found.
                        <a href="<?= BASE_URL ?>modules/manufacturing/bom_form.php">Create your first BOM</a>
                    </td>
                </tr>
                <?php else: foreach ($boms as $b): ?>
                <tr>
                    <td><code><?= htmlspecialchars($b['bom_code']) ?></code></td>
                    <td>
                        <div class="fw-semibold"><?= htmlspecialchars($b['item_name']) ?></div>
                        <small class="text-muted">Code: <?= htmlspecialchars($b['item_code']) ?></small>
                    </td>
                    <td><span class="badge bg-secondary"><?= ucfirst($b['bom_type']) ?></span></td>
                    <td><span class="badge bg-light text-dark border">v<?= htmlspecialchars($b['version']) ?></span></td>
                    <td class="text-end"><?= number_format((float)$b['qty_produced'], 2) ?> <?= htmlspecialchars($b['unit_symbol'] ?? '') ?></td>
                    <td class="text-center">
                        <span class="badge bg-info text-dark"><?= (int)$b['component_count'] ?> items</span>
                    </td>
                    <td class="text-end fw-semibold">
                        <?= Currency::format((float)$b['unit_cost'], $companyId) ?>
                    </td>
                    <td>
                        <span class="badge bg-<?= $b['is_active'] ? 'success' : 'secondary' ?>">
                            <?= $b['is_active'] ? 'Active' : 'Inactive' ?>
                        </span>
                    </td>
                    <td>
                        <div class="btn-group btn-group-sm">
                            <a href="<?= BASE_URL ?>modules/manufacturing/bom_form.php?edit=<?= $b['id'] ?>"
                               class="btn btn-outline-primary" title="Edit">
                                <i class="fas fa-edit"></i>
                            </a>
                            <button class="btn btn-outline-info"
                                    onclick="openFeasibilityModal(<?= $b['id'] ?>, '<?= htmlspecialchars($b['item_name'], ENT_QUOTES) ?>')"
                                    title="Check Feasibility">
                                <i class="fas fa-calculator"></i>
                            </button>
                            <a href="<?= BASE_URL ?>modules/manufacturing/wo_form.php?bom_id=<?= $b['id'] ?>"
                               class="btn btn-outline-success" title="Create Work Order">
                                <i class="fas fa-industry"></i>
                            </a>
                            <button class="btn btn-outline-<?= $b['is_active'] ? 'warning' : 'secondary' ?>"
                                    onclick="toggleActive(<?= $b['id'] ?>)" title="Toggle Status">
                                <i class="fas fa-power-off"></i>
                            </button>
                            <button class="btn btn-outline-danger"
                                    onclick="deleteBOM(<?= $b['id'] ?>)" title="Delete">
                                <i class="fas fa-trash"></i>
                            </button>
                        </div>
                    </td>
                </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Feasibility Modal -->
<div class="modal fade" id="feasibilityModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="fas fa-calculator me-2"></i>Stock Feasibility Check</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="feasibilityBomId">
                <div class="row align-items-center mb-3">
                    <div class="col-md-6">
                        <strong>Finished Item:</strong> <span id="feasibilityItemName"></span>
                    </div>
                    <div class="col-md-6 d-flex align-items-center gap-2">
                        <label class="form-label mb-0 small text-nowrap">Production Qty:</label>
                        <input type="number" id="feasibilityQty" class="form-control form-control-sm"
                               value="1" min="0.01" step="any" onchange="runFeasibilityCheck()">
                    </div>
                </div>
                <div id="feasibilityStatusAlert"></div>
                <div id="feasibilityTable">
                    <div class="text-center py-3 text-muted"><i class="fas fa-spinner fa-spin"></i> Checking stock…</div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
const BOM_LIST_URL = '<?= BASE_URL ?>modules/manufacturing/bom_list.php';
let feasModal;
document.addEventListener('DOMContentLoaded', () => {
    feasModal = new bootstrap.Modal(document.getElementById('feasibilityModal'));
});

function toggleActive(id) {
    const fd = new FormData();
    fd.append('action', 'toggle_active');
    fd.append('id', id);
    fetch(BOM_LIST_URL, { method: 'POST', body: fd })
        .then(r => r.json())
        .then(d => { if (d.ok) location.reload(); else showToast(d.msg, 'danger'); });
}

function deleteBOM(id) {
    if (!confirm('Are you sure you want to delete this BOM?')) return;
    const fd = new FormData();
    fd.append('action', 'delete');
    fd.append('id', id);
    fetch(BOM_LIST_URL, { method: 'POST', body: fd })
        .then(r => r.json())
        .then(d => {
            showToast(d.msg, d.ok ? 'success' : 'danger');
            if (d.ok) setTimeout(() => location.reload(), 800);
        });
}

function openFeasibilityModal(bomId, itemName) {
    document.getElementById('feasibilityBomId').value = bomId;
    document.getElementById('feasibilityItemName').textContent = itemName;
    document.getElementById('feasibilityQty').value = 1;
    feasModal.show();
    runFeasibilityCheck();
}

function runFeasibilityCheck() {
    const bomId = document.getElementById('feasibilityBomId').value;
    const qty   = document.getElementById('feasibilityQty').value;
    const fd    = new FormData();
    fd.append('action', 'check_feasibility');
    fd.append('bom_id', bomId);
    fd.append('qty', qty);

    fetch(BOM_LIST_URL, { method: 'POST', body: fd })
    .then(r => r.json())
    .then(data => {
        const alertEl = document.getElementById('feasibilityStatusAlert');
        if (data.can_make) {
            alertEl.innerHTML = '<div class="alert alert-success py-2"><i class="fas fa-check-circle me-2"></i>Sufficient stock available to produce this quantity.</div>';
        } else {
            alertEl.innerHTML = '<div class="alert alert-danger py-2"><i class="fas fa-exclamation-triangle me-2"></i>Insufficient stock for required components.</div>';
        }

        let html = `<table class="stmt-table">
            <thead>
                <tr>
                    <th>Component</th>
                    <th class="text-end">Required Qty</th>
                    <th class="text-end">Available Stock</th>
                    <th class="text-end">Shortfall</th>
                    <th class="text-center">Status</th>
                </tr>
            </thead>
            <tbody>`;

        (data.components || []).forEach(c => {
            const cls   = c.sufficient ? 'text-success' : 'text-danger fw-bold';
            const badge = c.sufficient
                ? '<span class="badge bg-success">OK</span>'
                : (c.is_optional
                    ? '<span class="badge bg-warning text-dark">Optional</span>'
                    : '<span class="badge bg-danger">Short</span>');
            html += `<tr class="${c.sufficient ? '' : (c.is_optional ? 'table-warning' : 'table-danger bg-opacity-10')}">
                <td>${c.item_name} <small class="text-muted">${c.item_code}</small></td>
                <td class="text-end">${c.required.toFixed(2)} ${c.unit_symbol||''}</td>
                <td class="text-end ${cls}">${c.available.toFixed(2)} ${c.unit_symbol||''}</td>
                <td class="text-end text-danger">${c.shortfall > 0 ? c.shortfall.toFixed(2) : '—'}</td>
                <td class="text-center">${badge}</td>
            </tr>`;
        });
        html += '</tbody></table>';
        document.getElementById('feasibilityTable').innerHTML = html;
    });
}
</script>

<?php include BASE_PATH . 'templates/footer.php'; ?>
