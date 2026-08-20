<?php
/**
 * modules/inventory/batches.php — Batch / Lot Inventory Management
 */
require_once '../../config/config.php';
require_once 'Inventory.php';

Auth::check();
$companyId = Auth::companyId();
$pageTitle = 'Batch Inventory';

$filterItemId = (int)($_GET['item_id'] ?? 0);
$filterExpiring = !empty($_GET['expiring']);

// AJAX
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    $action = $_POST['action'] ?? '';

    if ($action === 'create_batch') {
        try {
            $id = Database::execute(
                'INSERT INTO item_batches
                 (company_id, item_id, batch_number, lot_number, manufacture_date,
                  expiry_date, mrp, purchase_price, is_active)
                 VALUES (?,?,?,?,?,?,?,?,1)',
                [
                    $companyId,
                    (int)$_POST['item_id'],
                    trim($_POST['batch_number']),
                    $_POST['lot_number']       ?? null,
                    $_POST['manufacture_date'] ?: null,
                    $_POST['expiry_date']      ?: null,
                    (float)($_POST['mrp']            ?? 0),
                    (float)($_POST['purchase_price'] ?? 0),
                ]
            );
            echo json_encode(['ok' => true, 'id' => $id, 'msg' => 'Batch created.']);
        } catch (Exception $e) {
            echo json_encode(['ok' => false, 'msg' => $e->getMessage()]);
        }
        exit;
    }
    if ($action === 'update_batch') {
        try {
            Database::execute(
                'UPDATE item_batches
                 SET batch_number=?, lot_number=?, manufacture_date=?,
                     expiry_date=?, mrp=?, purchase_price=?, is_active=?
                 WHERE id=? AND company_id=?',
                [
                    trim($_POST['batch_number']),
                    $_POST['lot_number']       ?? null,
                    $_POST['manufacture_date'] ?: null,
                    $_POST['expiry_date']      ?: null,
                    (float)($_POST['mrp']            ?? 0),
                    (float)($_POST['purchase_price'] ?? 0),
                    (int)($_POST['is_active']  ?? 1),
                    (int)$_POST['id'],
                    $companyId,
                ]
            );
            echo json_encode(['ok' => true, 'msg' => 'Batch updated.']);
        } catch (Exception $e) {
            echo json_encode(['ok' => false, 'msg' => $e->getMessage()]);
        }
        exit;
    }
    if ($action === 'get_batch') {
        $b = Database::fetchOne(
            'SELECT * FROM item_batches WHERE id=? AND company_id=?',
            [(int)$_POST['id'], $companyId]
        );
        echo json_encode($b ?: ['ok' => false]);
        exit;
    }

    echo json_encode(['ok' => false, 'msg' => 'Unknown action.']); exit;
}

// Filters
$where  = ['ib.company_id = ?'];
$params = [$companyId];

if ($filterItemId) {
    $where[]  = 'ib.item_id = ?';
    $params[] = $filterItemId;
}
if ($filterExpiring) {
    $where[]  = 'ib.expiry_date IS NOT NULL AND ib.expiry_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)';
}

$whereStr = implode(' AND ', $where);

$batches = Database::fetchAll(
    "SELECT ib.*,
            i.code   AS item_code,
            i.name   AS item_name,
            u.symbol AS unit_symbol,
            COALESCE((
                SELECT SUM(sb.qty) FROM stock_balance sb
                WHERE sb.item_id = ib.item_id AND sb.batch_id = ib.id AND sb.company_id = ib.company_id
            ), 0) AS stock_qty,
            COALESCE((
                SELECT SUM(sb.value) FROM stock_balance sb
                WHERE sb.item_id = ib.item_id AND sb.batch_id = ib.id AND sb.company_id = ib.company_id
            ), 0) AS stock_value
     FROM item_batches ib
     JOIN items i ON i.id = ib.item_id
     LEFT JOIN units u ON u.id = i.unit_id
     WHERE $whereStr
     ORDER BY ib.expiry_date ASC, i.name ASC, ib.batch_number ASC",
    $params
);

$items = Database::fetchAll(
    'SELECT id, code, name FROM items WHERE company_id=? AND is_active=1 AND is_batch_tracked=1 ORDER BY name',
    [$companyId]
);

$filterItem = $filterItemId ? Database::fetchOne('SELECT name FROM items WHERE id=?', [$filterItemId]) : null;

include '../../templates/header.php';
?>

<div class="page-header">
    <h1><i class="fas fa-layer-group me-2 text-info"></i>Batch / Lot Inventory</h1>
    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#batchModal">
        <i class="fas fa-plus"></i> New Batch
    </button>
</div>

<?php if ($filterExpiring): ?>
<div class="alert alert-warning d-flex align-items-center gap-2">
    <i class="fas fa-clock"></i>
    <span>Showing batches expiring within 30 days.
        <a href="batches.php" class="ms-2">Show all batches</a>
    </span>
</div>
<?php endif; ?>

<?php if ($filterItem): ?>
<div class="alert alert-info d-flex align-items-center gap-2">
    <i class="fas fa-filter"></i>
    <span>Filtered by item: <strong><?= htmlspecialchars($filterItem['name']) ?></strong>
        <a href="batches.php" class="ms-2">Clear filter</a>
    </span>
</div>
<?php endif; ?>

<!-- Quick Stats -->
<div class="row g-3 mb-3">
    <?php
    $totalBatches  = count($batches);
    $expiredCount  = count(array_filter($batches, fn($b) => $b['expiry_date'] && $b['expiry_date'] < date('Y-m-d')));
    $expiringCount = count(array_filter($batches, fn($b) =>
        $b['expiry_date'] &&
        $b['expiry_date'] >= date('Y-m-d') &&
        $b['expiry_date'] <= date('Y-m-d', strtotime('+30 days'))
    ));
    $totalValue = array_sum(array_column($batches, 'stock_value'));
    ?>
    <div class="col-md-3">
        <div class="summary-card blue"><div class="label">Total Batches</div>
            <div class="value"><?= $totalBatches ?></div></div>
    </div>
    <div class="col-md-3">
        <div class="summary-card red"><div class="label">Expired Batches</div>
            <div class="value"><?= $expiredCount ?></div></div>
    </div>
    <div class="col-md-3">
        <div class="summary-card" style="border-left:4px solid #F59E0B">
            <div class="label">Expiring in 30 Days</div>
            <div class="value"><?= $expiringCount ?></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="summary-card green"><div class="label">Total Batch Value</div>
            <div class="value" style="font-size:16px"><?= Currency::format($totalValue, $companyId) ?></div></div>
    </div>
</div>

<!-- Batch Table -->
<div class="card">
    <div class="card-body p-0">
        <div class="table-responsive">
        <table class="stmt-table">
            <thead>
                <tr>
                    <th>Batch No</th>
                    <th>Item</th>
                    <th style="width:80px">Lot No</th>
                    <th style="width:100px">Mfg Date</th>
                    <th style="width:100px">Expiry</th>
                    <th style="width:80px" class="text-end">MRP</th>
                    <th style="width:90px" class="text-end">Stock Qty</th>
                    <th style="width:90px" class="text-end">Stock Value</th>
                    <th style="width:70px" class="text-center">Status</th>
                    <th style="width:80px" class="text-center">Actions</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($batches)): ?>
            <tr><td colspan="10" class="text-center py-4 text-muted">No batches found.</td></tr>
            <?php else: ?>
            <?php foreach ($batches as $b):
                $expired  = $b['expiry_date'] && $b['expiry_date'] < date('Y-m-d');
                $expiring = !$expired && $b['expiry_date'] && $b['expiry_date'] <= date('Y-m-d', strtotime('+30 days'));
                $rowClass = $expired ? 'table-danger' : ($expiring ? 'table-warning' : '');
            ?>
            <tr class="<?= $rowClass ?>">
                <td><code class="fw-bold"><?= htmlspecialchars($b['batch_number']) ?></code></td>
                <td>
                    <div class="fw-medium"><?= htmlspecialchars($b['item_name']) ?></div>
                    <small class="text-muted"><?= htmlspecialchars($b['item_code']) ?></small>
                </td>
                <td class="small text-muted"><?= htmlspecialchars($b['lot_number'] ?? '—') ?></td>
                <td class="small"><?= $b['manufacture_date'] ? date('d M Y', strtotime($b['manufacture_date'])) : '—' ?></td>
                <td class="small <?= $expired ? 'text-danger fw-bold' : ($expiring ? 'text-warning fw-bold' : '') ?>">
                    <?= $b['expiry_date'] ? date('d M Y', strtotime($b['expiry_date'])) : '—' ?>
                    <?php if ($expired):  ?><br><small>⚠ Expired</small>
                    <?php elseif ($expiring): ?><br><small>⚠ Expiring soon</small>
                    <?php endif; ?>
                </td>
                <td class="text-end"><?= $b['mrp'] > 0 ? Currency::format($b['mrp'], $companyId) : '—' ?></td>
                <td class="text-end <?= $b['stock_qty'] > 0 ? 'text-success fw-medium' : 'text-muted' ?>">
                    <?= rtrim(rtrim(number_format($b['stock_qty'], 4), '0'), '.') ?>
                    <small><?= htmlspecialchars($b['unit_symbol'] ?? '') ?></small>
                </td>
                <td class="text-end text-muted small"><?= Currency::format($b['stock_value'], $companyId) ?></td>
                <td class="text-center">
                    <span class="badge bg-<?= $b['is_active'] ? 'success' : 'secondary' ?>">
                        <?= $b['is_active'] ? 'Active' : 'Inactive' ?>
                    </span>
                </td>
                <td class="text-center">
                    <button class="btn btn-outline-primary btn-xs"
                            onclick="editBatch(<?= $b['id'] ?>)" title="Edit">
                        <i class="fas fa-edit"></i>
                    </button>
                </td>
            </tr>
            <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
        </div>
    </div>
</div>

<!-- Batch Modal -->
<div class="modal fade" id="batchModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="batchModalTitle">New Batch</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="batchId">
                <div class="row g-3">
                    <div class="col-md-12">
                        <label class="form-label small">Item <span class="text-danger">*</span></label>
                        <select id="batchItem" class="form-select form-select-sm" required>
                            <option value="">— Select Batch-Tracked Item —</option>
                            <?php foreach ($items as $it): ?>
                            <option value="<?= $it['id'] ?>"
                                    <?= $filterItemId === (int)$it['id'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($it['code'] . ' — ' . $it['name']) ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small">Batch Number <span class="text-danger">*</span></label>
                        <div class="input-group input-group-sm">
                            <input type="text" id="batchNumber" class="form-control" required>
                            <button type="button" class="btn btn-outline-secondary"
                                    onclick="genBatchNo()">Auto</button>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small">Lot Number</label>
                        <input type="text" id="batchLot" class="form-control form-control-sm">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small">Manufacture Date</label>
                        <input type="date" id="batchMfg" class="form-control form-control-sm">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small">Expiry Date</label>
                        <input type="date" id="batchExp" class="form-control form-control-sm">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small">MRP</label>
                        <input type="number" id="batchMrp" class="form-control form-control-sm"
                               value="0" min="0" step="0.01">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small">Purchase Price</label>
                        <input type="number" id="batchPurchasePrice" class="form-control form-control-sm"
                               value="0" min="0" step="0.01">
                    </div>
                    <div class="col-auto">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" id="batchActive" checked>
                            <label class="form-check-label small" for="batchActive">Active</label>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-primary btn-sm" onclick="saveBatch()">
                    <i class="fas fa-save"></i> Save Batch
                </button>
                <button class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
            </div>
        </div>
    </div>
</div>

let batchModal;
document.addEventListener('DOMContentLoaded', () => {
    batchModal = new bootstrap.Modal(document.getElementById('batchModal'));
});

function genBatchNo() {
    const now = new Date();
    const bn = 'B' + now.getFullYear().toString().slice(-2)
             + String(now.getMonth()+1).padStart(2,'0')
             + String(now.getDate()).padStart(2,'0')
             + String(now.getTime()).slice(-4);
    document.getElementById('batchNumber').value = bn;
}

function editBatch(id) {
    fetch('batches.php', {
        method:'POST', headers:{'Content-Type':'application/x-www-form-urlencoded'},
        body: new URLSearchParams({action:'get_batch', id})
    }).then(r=>r.json()).then(b => {
        if (!b?.id) { showToast('Not found','danger'); return; }
        document.getElementById('batchId').value     = b.id;
        document.getElementById('batchItem').value   = b.item_id;
        document.getElementById('batchNumber').value = b.batch_number;
        document.getElementById('batchLot').value    = b.lot_number || '';
        document.getElementById('batchMfg').value    = b.manufacture_date || '';
        document.getElementById('batchExp').value    = b.expiry_date || '';
        document.getElementById('batchMrp').value    = b.mrp || '0';
        document.getElementById('batchPurchasePrice').value = b.purchase_price || '0';
        document.getElementById('batchActive').checked = !!parseInt(b.is_active);
        document.getElementById('batchModalTitle').textContent = 'Edit Batch';
        batchModal.show();
    });
}

function saveBatch() {
    const id = document.getElementById('batchId').value;
    const payload = {
        action:          id ? 'update_batch' : 'create_batch',
        id,
        item_id:         document.getElementById('batchItem').value,
        batch_number:    document.getElementById('batchNumber').value,
        lot_number:      document.getElementById('batchLot').value,
        manufacture_date:document.getElementById('batchMfg').value,
        expiry_date:     document.getElementById('batchExp').value,
        mrp:             document.getElementById('batchMrp').value,
        purchase_price:  document.getElementById('batchPurchasePrice').value,
        is_active:       document.getElementById('batchActive').checked ? 1 : 0,
    };
    fetch('batches.php', {
        method:'POST', headers:{'Content-Type':'application/x-www-form-urlencoded'},
        body: new URLSearchParams(payload)
    }).then(r=>r.json()).then(res => {
        showToast(res.msg, res.ok?'success':'danger');
        if (res.ok) { batchModal.hide(); location.reload(); }
    });
}

document.getElementById('batchModal').addEventListener('show.bs.modal', e => {
    if (!e.relatedTarget) return;
    document.getElementById('batchId').value = '';
    document.getElementById('batchModalTitle').textContent = 'New Batch';
    ['batchNumber','batchLot','batchMfg','batchExp'].forEach(i => document.getElementById(i).value = '');
    ['batchMrp','batchPurchasePrice'].forEach(i => document.getElementById(i).value = '0');
    document.getElementById('batchActive').checked = true;
    if (<?= $filterItemId ?>) document.getElementById('batchItem').value = '<?= $filterItemId ?>';
});
</script>

<?php include '../../templates/footer.php'; ?>
