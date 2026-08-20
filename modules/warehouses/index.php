<?php
/**
 * modules/warehouses/index.php — Warehouse / Location Management
 */
require_once '../../config/config.php';
Auth::check();
$companyId = Auth::companyId();
$pageTitle = 'Warehouses';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    $action = $_POST['action'] ?? '';

    if ($action === 'create') {
        try {
            $id = Database::execute(
                'INSERT INTO warehouses (company_id, branch_id, name, code, address, manager_name, phone, is_active)
                 VALUES (?,?,?,?,?,?,?,1)',
                [
                    $companyId,
                    $_POST['branch_id'] ?: null,
                    trim($_POST['name']),
                    strtoupper(trim($_POST['code'])),
                    $_POST['address']      ?? null,
                    $_POST['manager_name'] ?? null,
                    $_POST['phone']        ?? null,
                ]
            );
            echo json_encode(['ok' => true, 'id' => $id, 'msg' => 'Warehouse created.']);
        } catch (Exception $e) {
            echo json_encode(['ok' => false, 'msg' => $e->getMessage()]);
        }
        exit;
    }
    if ($action === 'update') {
        try {
            Database::execute(
                'UPDATE warehouses SET name=?, code=?, address=?, manager_name=?, phone=?, is_active=?
                 WHERE id=? AND company_id=?',
                [
                    trim($_POST['name']),
                    strtoupper(trim($_POST['code'])),
                    $_POST['address']      ?? null,
                    $_POST['manager_name'] ?? null,
                    $_POST['phone']        ?? null,
                    (int)($_POST['is_active'] ?? 1),
                    (int)$_POST['id'],
                    $companyId,
                ]
            );
            echo json_encode(['ok' => true, 'msg' => 'Updated.']);
        } catch (Exception $e) {
            echo json_encode(['ok' => false, 'msg' => $e->getMessage()]);
        }
        exit;
    }
    if ($action === 'get') {
        echo json_encode(Database::fetchOne('SELECT * FROM warehouses WHERE id=? AND company_id=?', [(int)$_POST['id'], $companyId]));
        exit;
    }
    echo json_encode(['ok' => false, 'msg' => 'Unknown action.']); exit;
}

// Load warehouses with stock value
$warehouses = Database::fetchAll(
    'SELECT w.*,
            COUNT(DISTINCT sb.item_id) AS item_count,
            COALESCE(SUM(sb.qty),0)   AS total_qty,
            COALESCE(SUM(sb.value),0) AS total_value
     FROM warehouses w
     LEFT JOIN stock_balance sb ON sb.warehouse_id = w.id AND sb.company_id = w.company_id AND sb.qty > 0
     WHERE w.company_id=?
     GROUP BY w.id
     ORDER BY w.name',
    [$companyId]
);

include '../../templates/header.php';
?>

<div class="page-header">
    <h1><i class="fas fa-warehouse me-2 text-secondary"></i>Warehouses & Locations</h1>
    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#whModal">
        <i class="fas fa-plus"></i> New Warehouse
    </button>
</div>

<!-- Warehouse Cards -->
<div class="row g-3">
<?php foreach ($warehouses as $wh): ?>
<div class="col-md-4">
    <div class="card h-100 <?= !$wh['is_active'] ? 'opacity-75' : '' ?>">
        <div class="card-header d-flex justify-content-between align-items-center">
            <div>
                <strong><?= htmlspecialchars($wh['name']) ?></strong>
                <code class="ms-2 small"><?= htmlspecialchars($wh['code']) ?></code>
            </div>
            <div class="d-flex gap-1 align-items-center">
                <?php if (!$wh['is_active']): ?>
                <span class="badge bg-secondary">Inactive</span>
                <?php endif; ?>
                <button class="btn btn-outline-primary btn-xs"
                        onclick="editWh(<?= $wh['id'] ?>)" title="Edit">
                    <i class="fas fa-edit"></i>
                </button>
            </div>
        </div>
        <div class="card-body py-2">
            <div class="row g-2 text-center mb-2">
                <div class="col-4">
                    <div class="text-muted small">Items</div>
                    <div class="fw-bold"><?= $wh['item_count'] ?></div>
                </div>
                <div class="col-8">
                    <div class="text-muted small">Stock Value</div>
                    <div class="fw-bold text-success"><?= Currency::format($wh['total_value'], $companyId) ?></div>
                </div>
            </div>
            <?php if ($wh['address']): ?>
            <div class="small text-muted mb-1"><i class="fas fa-location-dot me-1"></i><?= htmlspecialchars($wh['address']) ?></div>
            <?php endif; ?>
            <?php if ($wh['manager_name']): ?>
            <div class="small text-muted"><i class="fas fa-user me-1"></i><?= htmlspecialchars($wh['manager_name']) ?></div>
            <?php endif; ?>
            <?php if ($wh['phone']): ?>
            <div class="small text-muted"><i class="fas fa-phone me-1"></i><?= htmlspecialchars($wh['phone']) ?></div>
            <?php endif; ?>
        </div>
        <div class="card-footer text-center py-1">
            <a href="../stock_reports/stock_summary.php?warehouse_id=<?= $wh['id'] ?>"
               class="btn btn-sm btn-outline-success w-100">
                <i class="fas fa-list me-1"></i>View Stock
            </a>
        </div>
    </div>
</div>
<?php endforeach; ?>
<?php if (empty($warehouses)): ?>
<div class="col-12">
    <div class="alert alert-info">No warehouses yet. Create one to start tracking multi-location inventory.</div>
</div>
<?php endif; ?>
</div>

<!-- Warehouse Modal -->
<div class="modal fade" id="whModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="whModalTitle">New Warehouse</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="whId">
                <div class="row g-3">
                    <div class="col-md-8">
                        <label class="form-label small">Warehouse Name <span class="text-danger">*</span></label>
                        <input type="text" id="whName" class="form-control form-control-sm" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small">Code <span class="text-danger">*</span></label>
                        <input type="text" id="whCode" class="form-control form-control-sm"
                               placeholder="e.g. MW" maxlength="10" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small">Manager Name</label>
                        <input type="text" id="whManager" class="form-control form-control-sm">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small">Phone</label>
                        <input type="text" id="whPhone" class="form-control form-control-sm">
                    </div>
                    <div class="col-md-12">
                        <label class="form-label small">Address</label>
                        <textarea id="whAddress" class="form-control form-control-sm" rows="2"></textarea>
                    </div>
                    <div class="col-auto">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" id="whActive" checked>
                            <label class="form-check-label small" for="whActive">Active</label>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-primary btn-sm" onclick="saveWh()">
                    <i class="fas fa-save"></i> Save
                </button>
                <button class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
            </div>
        </div>
    </div>
</div>

let whModal;
document.addEventListener('DOMContentLoaded', () => {
    whModal = new bootstrap.Modal(document.getElementById('whModal'));
});

function editWh(id) {
    fetch('index.php', {
        method:'POST', headers:{'Content-Type':'application/x-www-form-urlencoded'},
        body: new URLSearchParams({action:'get', id})
    }).then(r=>r.json()).then(w => {
        if (!w?.id) return;
        document.getElementById('whId').value      = w.id;
        document.getElementById('whName').value    = w.name;
        document.getElementById('whCode').value    = w.code;
        document.getElementById('whManager').value = w.manager_name || '';
        document.getElementById('whPhone').value   = w.phone || '';
        document.getElementById('whAddress').value = w.address || '';
        document.getElementById('whActive').checked= !!parseInt(w.is_active);
        document.getElementById('whModalTitle').textContent = 'Edit Warehouse';
        whModal.show();
    });
}

function saveWh() {
    const id = document.getElementById('whId').value;
    fetch('index.php', {
        method:'POST', headers:{'Content-Type':'application/x-www-form-urlencoded'},
        body: new URLSearchParams({
            action:       id ? 'update' : 'create',
            id,
            name:         document.getElementById('whName').value,
            code:         document.getElementById('whCode').value,
            manager_name: document.getElementById('whManager').value,
            phone:        document.getElementById('whPhone').value,
            address:      document.getElementById('whAddress').value,
            is_active:    document.getElementById('whActive').checked ? 1 : 0,
        })
    }).then(r=>r.json()).then(res => {
        showToast(res.msg, res.ok?'success':'danger');
        if (res.ok) { whModal.hide(); location.reload(); }
    });
}

document.getElementById('whModal').addEventListener('show.bs.modal', e => {
    if (!e.relatedTarget) return;
    document.getElementById('whId').value = '';
    document.getElementById('whModalTitle').textContent = 'New Warehouse';
    ['whName','whCode','whManager','whPhone','whAddress'].forEach(i => document.getElementById(i).value='');
    document.getElementById('whActive').checked = true;
});
</script>

<?php include '../../templates/footer.php'; ?>
