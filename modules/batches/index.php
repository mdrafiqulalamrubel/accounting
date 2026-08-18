<?php
/**
 * modules/batches/index.php
 * Item Batch / Lot Management — Track batches with expiry dates
 */
require_once '../../config/config.php';
Auth::check();
$companyId = Auth::companyId();
$pageTitle = 'Batch / Lot Management';

// POST handlers
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    $action = $_POST['action'] ?? '';
    try {
        switch ($action) {
            case 'create':
                $id = Database::execute(
                    "INSERT INTO item_batches (company_id, item_id, batch_number, lot_number, manufacture_date, expiry_date, cost_price, mrp, is_active)
                     VALUES (?,?,?,?,?,?,?,?,1)",
                    [
                        $companyId,
                        (int)$_POST['item_id'],
                        trim($_POST['batch_number']),
                        trim($_POST['lot_number'] ?? '') ?: null,
                        $_POST['manufacture_date'] ?: null,
                        $_POST['expiry_date'] ?: null,
                        (float)($_POST['cost_price'] ?? 0),
                        (float)($_POST['mrp'] ?? 0),
                    ]
                );
                echo json_encode(['ok'=>true,'id'=>$id,'msg'=>'Batch created.']);
                break;
            case 'toggle':
                Database::execute(
                    "UPDATE item_batches SET is_active = !is_active, updated_at=NOW() WHERE id=? AND company_id=?",
                    [(int)$_POST['id'], $companyId]
                );
                echo json_encode(['ok'=>true,'msg'=>'Status toggled.']);
                break;
            default:
                throw new Exception('Unknown action.');
        }
    } catch (Exception $e) {
        echo json_encode(['ok'=>false,'msg'=>$e->getMessage()]);
    }
    exit;
}

// Filters
$search    = trim($_GET['search'] ?? '');
$itemId    = (int)($_GET['item_id'] ?? 0);
$expiring  = $_GET['expiring'] ?? '';    // soon | expired

$where  = ['ib.company_id = ?'];
$params = [$companyId];
if ($search) { $where[] = "(ib.batch_number LIKE ? OR ib.lot_number LIKE ? OR i.name LIKE ?)"; $s="%$search%"; $params=array_merge($params,[$s,$s,$s]); }
if ($itemId) { $where[] = "ib.item_id = ?"; $params[] = $itemId; }
if ($expiring === 'soon') { $where[] = "ib.expiry_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)"; }
if ($expiring === 'expired') { $where[] = "ib.expiry_date < CURDATE()"; }

$whereStr = implode(' AND ', $where);

$batches = Database::fetchAll(
    "SELECT ib.*, i.name AS item_name, i.code AS item_code
     FROM item_batches ib
     JOIN items i ON i.id=ib.item_id
     WHERE $whereStr
     ORDER BY ib.expiry_date ASC, ib.id DESC LIMIT 300",
    $params
);

$items = Database::fetchAll("SELECT id, name, code FROM items WHERE company_id=? AND is_active=1 ORDER BY name", [$companyId]);

// Stats
$stats = Database::fetchOne(
    "SELECT COUNT(*) AS total,
            SUM(CASE WHEN expiry_date < CURDATE() AND expiry_date IS NOT NULL THEN 1 ELSE 0 END) AS expired,
            SUM(CASE WHEN expiry_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY) THEN 1 ELSE 0 END) AS expiring_soon,
            SUM(CASE WHEN is_active=1 THEN 1 ELSE 0 END) AS active_count
     FROM item_batches WHERE company_id=?",
    [$companyId]
) ?? [];

include BASE_PATH . 'templates/header.php';
?>

<div class="page-header">
    <h1><i class="fas fa-boxes-stacked me-2 text-info"></i>Batch / Lot Management</h1>
    <button class="btn btn-info btn-sm text-white" data-bs-toggle="modal" data-bs-target="#newBatchModal">
        <i class="fas fa-plus me-1"></i>New Batch
    </button>
</div>

<!-- KPIs -->
<div class="row g-3 mb-3">
    <div class="col-md-3">
        <div class="summary-card blue">
            <div class="label">Total Batches</div>
            <div class="value"><?= $stats['total'] ?? 0 ?></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="summary-card green">
            <div class="label">Active</div>
            <div class="value"><?= $stats['active_count'] ?? 0 ?></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="summary-card" style="background:linear-gradient(135deg,#f39c12,#e67e22)">
            <div class="label">Expiring (30 days)</div>
            <div class="value"><?= $stats['expiring_soon'] ?? 0 ?></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="summary-card red">
            <div class="label">Expired</div>
            <div class="value"><?= $stats['expired'] ?? 0 ?></div>
        </div>
    </div>
</div>

<!-- Filters -->
<div class="card mb-3">
    <div class="card-body py-2">
        <form method="get" class="row g-2 align-items-end">
            <div class="col-md-3">
                <input type="text" name="search" class="form-control form-control-sm"
                       placeholder="Batch No / Lot / Item" value="<?= htmlspecialchars($search) ?>">
            </div>
            <div class="col-md-3">
                <select name="item_id" class="form-select form-select-sm">
                    <option value="">All Items</option>
                    <?php foreach ($items as $it): ?>
                    <option value="<?= $it['id'] ?>" <?= $itemId==$it['id']?'selected':'' ?>><?= htmlspecialchars(($it['code']?$it['code'].' — ':'').$it['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <select name="expiring" class="form-select form-select-sm">
                    <option value="">All Batches</option>
                    <option value="soon" <?= $expiring==='soon'?'selected':'' ?>>Expiring in 30 Days</option>
                    <option value="expired" <?= $expiring==='expired'?'selected':'' ?>>Expired</option>
                </select>
            </div>
            <div class="col-md-3">
                <button class="btn btn-info btn-sm text-white w-100"><i class="fas fa-search me-1"></i>Filter</button>
            </div>
        </form>
    </div>
</div>

<!-- Quick filter badges -->
<div class="d-flex gap-2 mb-3">
    <a href="?" class="btn btn-sm <?= !$expiring ? 'btn-primary' : 'btn-outline-secondary' ?>">All</a>
    <a href="?expiring=soon" class="btn btn-sm <?= $expiring==='soon' ? 'btn-warning' : 'btn-outline-warning' ?>">
        <i class="fas fa-clock me-1"></i>Expiring Soon (<?= $stats['expiring_soon']??0 ?>)
    </a>
    <a href="?expiring=expired" class="btn btn-sm <?= $expiring==='expired' ? 'btn-danger' : 'btn-outline-danger' ?>">
        <i class="fas fa-exclamation-triangle me-1"></i>Expired (<?= $stats['expired']??0 ?>)
    </a>
</div>

<!-- Batch List -->
<div class="card">
    <div class="table-responsive">
        <table class="stmt-table">
            <thead>
                <tr>
                    <th>#</th>
                    <th>Batch No</th>
                    <th>Lot No</th>
                    <th>Item</th>
                    <th>Mfg Date</th>
                    <th>Expiry Date</th>
                    <th class="text-end">Cost</th>
                    <th class="text-end">MRP</th>
                    <th>Status</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($batches)): ?>
                <tr><td colspan="10" class="text-center py-5 text-muted">
                    <i class="fas fa-boxes-stacked fa-2x mb-2 d-block text-muted"></i>No batches found.
                </td></tr>
                <?php else: ?>
                <?php foreach ($batches as $i => $b): ?>
                <?php
                    $isExpired = $b['expiry_date'] && strtotime($b['expiry_date']) < time();
                    $expiringSoon = $b['expiry_date'] && strtotime($b['expiry_date']) < strtotime('+30 days') && !$isExpired;
                    $rowClass = $isExpired ? 'table-danger' : ($expiringSoon ? 'table-warning' : '');
                ?>
                <tr class="<?= $rowClass ?>">
                    <td class="text-muted small"><?= $i+1 ?></td>
                    <td class="fw-semibold text-info"><?= htmlspecialchars($b['batch_number']) ?></td>
                    <td class="small text-muted"><?= htmlspecialchars($b['lot_number'] ?? '—') ?></td>
                    <td>
                        <div class="fw-semibold small"><?= htmlspecialchars($b['item_name']) ?></div>
                        <?php if ($b['item_code']): ?><div class="text-muted" style="font-size:11px"><?= htmlspecialchars($b['item_code']) ?></div><?php endif; ?>
                    </td>
                    <td class="small"><?= $b['manufacture_date'] ? date('d M Y',strtotime($b['manufacture_date'])) : '—' ?></td>
                    <td class="small <?= $isExpired?'fw-bold text-danger':($expiringSoon?'fw-bold text-warning':'') ?>">
                        <?= $b['expiry_date'] ? date('d M Y',strtotime($b['expiry_date'])) : '—' ?>
                        <?php if ($isExpired): ?><span class="badge bg-danger ms-1" style="font-size:9px">EXPIRED</span><?php endif; ?>
                        <?php if ($expiringSoon): ?><span class="badge bg-warning text-dark ms-1" style="font-size:9px">SOON</span><?php endif; ?>
                    </td>
                    <td class="text-end small"><?= $b['cost_price'] > 0 ? Currency::format((float)$b['cost_price'],$companyId) : '—' ?></td>
                    <td class="text-end small"><?= $b['mrp'] > 0 ? Currency::format((float)$b['mrp'],$companyId) : '—' ?></td>
                    <td>
                        <span class="badge bg-<?= $b['is_active']?'success':'secondary' ?>">
                            <?= $b['is_active'] ? 'Active' : 'Inactive' ?>
                        </span>
                    </td>
                    <td>
                        <button class="btn btn-xs btn-outline-<?= $b['is_active']?'warning':'success' ?>"
                                onclick="toggleBatch(<?= $b['id'] ?>)">
                            <?= $b['is_active'] ? '<i class="fas fa-pause"></i>' : '<i class="fas fa-play"></i>' ?>
                        </button>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- New Batch Modal -->
<div class="modal fade" id="newBatchModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="fas fa-boxes-stacked me-2"></i>Add New Batch</h5>
                <button class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label small">Item <span class="text-danger">*</span></label>
                        <select id="bItem" class="form-select form-select-sm" required>
                            <option value="">— Select Item —</option>
                            <?php foreach ($items as $it): ?>
                            <option value="<?= $it['id'] ?>"><?= htmlspecialchars(($it['code']?$it['code'].' — ':'').$it['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small">Batch Number <span class="text-danger">*</span></label>
                        <input type="text" id="bBatch" class="form-control form-control-sm" placeholder="e.g. BT-2024-001">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small">Lot Number</label>
                        <input type="text" id="bLot" class="form-control form-control-sm" placeholder="Optional">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small">Manufacture Date</label>
                        <input type="date" id="bMfg" class="form-control form-control-sm">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small">Expiry Date</label>
                        <input type="date" id="bExp" class="form-control form-control-sm">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small">Cost Price</label>
                        <input type="number" id="bCost" class="form-control form-control-sm" step="0.01" value="0">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small">MRP</label>
                        <input type="number" id="bMrp" class="form-control form-control-sm" step="0.01" value="0">
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                <button class="btn btn-info text-white btn-sm" onclick="saveBatch()">
                    <i class="fas fa-save me-1"></i>Save Batch
                </button>
            </div>
        </div>
    </div>
</div>

<script>
function saveBatch() {
    const item = document.getElementById('bItem').value;
    const batch= document.getElementById('bBatch').value.trim();
    if (!item || !batch) { alert('Item and Batch Number are required.'); return; }

    const fd = new FormData();
    fd.append('action','create');
    fd.append('item_id',item);
    fd.append('batch_number',batch);
    fd.append('lot_number',document.getElementById('bLot').value);
    fd.append('manufacture_date',document.getElementById('bMfg').value);
    fd.append('expiry_date',document.getElementById('bExp').value);
    fd.append('cost_price',document.getElementById('bCost').value);
    fd.append('mrp',document.getElementById('bMrp').value);

    fetch('',{method:'POST',body:fd}).then(r=>r.json()).then(d=>{
        if(d.ok){bootstrap.Modal.getInstance(document.getElementById('newBatchModal')).hide();location.reload();}
        else alert('Error: '+d.msg);
    });
}

function toggleBatch(id) {
    const fd = new FormData(); fd.append('action','toggle'); fd.append('id',id);
    fetch('',{method:'POST',body:fd}).then(r=>r.json()).then(d=>{ if(d.ok) location.reload(); else alert(d.msg); });
}
</script>

<?php include BASE_PATH . 'templates/footer.php'; ?>
