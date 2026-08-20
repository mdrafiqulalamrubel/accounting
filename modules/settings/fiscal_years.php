<?php
/**
 * modules/settings/fiscal_years.php
 * Fiscal Year Management
 */
require_once '../../config/config.php';
Auth::check();
$companyId = Auth::companyId();
$pageTitle = 'Fiscal Years';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    $action = $_POST['action'] ?? '';

    if ($action === 'save') {
        try {
            $id    = (int)($_POST['id'] ?? 0);
            $name  = trim($_POST['name'] ?? '');
            $start = $_POST['start_date'] ?? '';
            $end   = $_POST['end_date'] ?? '';
            if (!$name || !$start || !$end) throw new Exception('All fields are required.');
            if ($start >= $end) throw new Exception('End date must be after start date.');
            if ($id) {
                Database::execute(
                    "UPDATE fiscal_years SET name=?, start_date=?, end_date=? WHERE id=? AND company_id=?",
                    [$name, $start, $end, $id, $companyId]
                );
            } else {
                Database::execute(
                    "INSERT INTO fiscal_years (company_id, name, start_date, end_date, is_active) VALUES (?,?,?,?,0)",
                    [$companyId, $name, $start, $end]
                );
            }
            echo json_encode(['ok' => true, 'msg' => 'Fiscal year saved.']);
        } catch (Exception $e) {
            echo json_encode(['ok' => false, 'msg' => $e->getMessage()]);
        }
        exit;
    }

    if ($action === 'activate') {
        try {
            $id = (int)($_POST['id'] ?? 0);
            Database::execute("UPDATE fiscal_years SET is_active=0 WHERE company_id=?", [$companyId]);
            Database::execute("UPDATE fiscal_years SET is_active=1 WHERE id=? AND company_id=?", [$id, $companyId]);
            echo json_encode(['ok' => true, 'msg' => 'Fiscal year activated.']);
        } catch (Exception $e) {
            echo json_encode(['ok' => false, 'msg' => $e->getMessage()]);
        }
        exit;
    }
    echo json_encode(['ok' => false, 'msg' => 'Unknown action.']); exit;
}

$years = Database::fetchAll(
    "SELECT * FROM fiscal_years WHERE company_id=? ORDER BY start_date DESC",
    [$companyId]
);

include BASE_PATH . 'templates/header.php';
?>

<div class="page-header">
    <h1><i class="fas fa-calendar-alt me-2"></i>Fiscal Years</h1>
    <button class="btn btn-primary" onclick="openModal(0)">
        <i class="fas fa-plus me-1"></i>New Fiscal Year
    </button>
</div>

<div class="card">
    <div class="table-responsive">
        <table class="stmt-table">
            <thead>
                <tr>
                    <th>#</th>
                    <th>Name</th>
                    <th>Start Date</th>
                    <th>End Date</th>
                    <th>Duration</th>
                    <th>Status</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($years)): ?>
                <tr><td colspan="7" class="text-center text-muted py-4">No fiscal years defined.</td></tr>
                <?php else: ?>
                <?php foreach ($years as $i => $y): ?>
                <?php
                    $days = (strtotime($y['end_date']) - strtotime($y['start_date'])) / 86400 + 1;
                    $months = round($days / 30.4);
                ?>
                <tr>
                    <td class="text-muted small"><?= $i+1 ?></td>
                    <td class="fw-semibold"><?= htmlspecialchars($y['name']) ?></td>
                    <td><?= date('d M Y', strtotime($y['start_date'])) ?></td>
                    <td><?= date('d M Y', strtotime($y['end_date'])) ?></td>
                    <td class="small text-muted"><?= $months ?> months</td>
                    <td>
                        <?php if ($y['is_active']): ?>
                        <span class="badge bg-success">Active</span>
                        <?php else: ?>
                        <span class="badge bg-secondary">Inactive</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <button class="btn btn-xs btn-outline-primary"
                                data-json="<?= htmlspecialchars(json_encode($y), ENT_QUOTES, 'UTF-8') ?>"
                                onclick="openModal(this)">
                            <i class="fas fa-edit"></i> Edit
                        </button>
                        <?php if (!$y['is_active']): ?>
                        <button class="btn btn-xs btn-outline-success" onclick="activateYear(<?= $y['id'] ?>)" title="Set as Active">
                            <i class="fas fa-check-circle"></i> Activate
                        </button>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Modal -->
<div class="modal fade" id="fyModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="fyModalTitle">New Fiscal Year</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <form id="fyForm">
                    <input type="hidden" id="fyId" name="id" value="0">
                    <input type="hidden" name="action" value="save">
                    <div class="mb-3">
                        <label class="form-label small">Name <span class="text-danger">*</span></label>
                        <input type="text" name="name" id="fyName" class="form-control form-control-sm"
                               placeholder="e.g. FY 2024-25" required>
                    </div>
                    <div class="row g-2">
                        <div class="col-md-6">
                            <label class="form-label small">Start Date <span class="text-danger">*</span></label>
                            <input type="date" name="start_date" id="fyStart" class="form-control form-control-sm" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small">End Date <span class="text-danger">*</span></label>
                            <input type="date" name="end_date" id="fyEnd" class="form-control form-control-sm" required>
                        </div>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary btn-sm" onclick="saveFY()">Save</button>
            </div>
        </div>
    </div>
</div>

<script>
let fyModal;
document.addEventListener('DOMContentLoaded', () => {
    fyModal = new bootstrap.Modal(document.getElementById('fyModal'));
});

function openModal(btnOrId, dataParam = null) {
    let id = 0;
    let data = dataParam;
    if (btnOrId instanceof HTMLElement) {
        try { data = JSON.parse(btnOrId.dataset.json || '{}'); } catch(e) { data = {}; }
        id = data?.id || 0;
    } else {
        id = btnOrId || 0;
    }
    document.getElementById('fyId').value    = id || 0;
    document.getElementById('fyName').value  = data?.name || '';
    document.getElementById('fyStart').value = data?.start_date || '';
    document.getElementById('fyEnd').value   = data?.end_date || '';
    document.getElementById('fyModalTitle').textContent = id ? 'Edit Fiscal Year' : 'New Fiscal Year';
    fyModal.show();
}

function saveFY() {
    const fd = new FormData(document.getElementById('fyForm'));
    fetch('', {method:'POST', body:fd})
        .then(r=>r.json()).then(d=>{
            if (d.ok) { alert(d.msg); fyModal.hide(); location.reload(); }
            else alert('Error: ' + d.msg);
        });
}

function activateYear(id) {
    if (!confirm('Set this as the active fiscal year?')) return;
    const fd = new FormData();
    fd.append('action', 'activate');
    fd.append('id', id);
    fetch('', {method:'POST', body:fd})
        .then(r=>r.json()).then(d=>{
            if (d.ok) { alert(d.msg); location.reload(); }
            else alert(d.msg);
        });
}
</script>

<?php include BASE_PATH . 'templates/footer.php'; ?>
