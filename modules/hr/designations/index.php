<?php
/**
 * modules/hr/designations/index.php
 * Designations / Job Titles Management
 */
require_once dirname(__DIR__, 3) . '/config/config.php';
Auth::check();
$companyId = Auth::companyId();
$pageTitle = 'Designations';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    $action = $_POST['action'] ?? '';

    if ($action === 'save') {
        try {
            $id   = (int)($_POST['id'] ?? 0);
            $name = trim($_POST['name'] ?? '');
            $deptId = (int)($_POST['department_id'] ?? 0);
            $grade  = trim($_POST['grade'] ?? '');
            if (!$name) throw new Exception('Designation name is required.');

            if ($id) {
                Database::execute(
                    "UPDATE designations SET name=?, department_id=?, grade=? WHERE id=? AND company_id=?",
                    [$name, $deptId ?: null, $grade, $id, $companyId]
                );
            } else {
                Database::execute(
                    "INSERT INTO designations (company_id, name, department_id, grade) VALUES (?,?,?,?)",
                    [$companyId, $name, $deptId ?: null, $grade]
                );
            }
            echo json_encode(['ok' => true, 'msg' => 'Designation saved.']);
        } catch (Exception $e) {
            echo json_encode(['ok' => false, 'msg' => $e->getMessage()]);
        }
        exit;
    }

    if ($action === 'delete') {
        try {
            $id = (int)($_POST['id'] ?? 0);
            // Check if used
            $used = Database::fetchOne("SELECT COUNT(*) AS cnt FROM employees WHERE designation_id=?", [$id])['cnt'] ?? 0;
            if ($used > 0) throw new Exception("Cannot delete — $used employee(s) use this designation.");
            Database::execute("DELETE FROM designations WHERE id=? AND company_id=?", [$id, $companyId]);
            echo json_encode(['ok' => true, 'msg' => 'Designation deleted.']);
        } catch (Exception $e) {
            echo json_encode(['ok' => false, 'msg' => $e->getMessage()]);
        }
        exit;
    }
    echo json_encode(['ok' => false, 'msg' => 'Unknown action.']); exit;
}

try {
    $designations = Database::fetchAll(
        "SELECT d.*, dept.name AS dept_name
         FROM designations d
         LEFT JOIN departments dept ON dept.id = d.department_id
         WHERE d.company_id=? ORDER BY d.name",
        [$companyId]
    );
} catch (Exception $e) { $designations = []; }

try {
    $departments = Database::fetchAll(
        "SELECT id, name FROM departments WHERE company_id=? AND is_active=1 ORDER BY name",
        [$companyId]
    );
} catch (Exception $e) { $departments = []; }

include BASE_PATH . 'templates/header.php';
?>

<div class="page-header">
    <h1><i class="fas fa-tag me-2"></i>Designations</h1>
    <button class="btn btn-primary" onclick="openModal(0)">
        <i class="fas fa-plus me-1"></i>New Designation
    </button>
</div>

<div class="card">
    <div class="table-responsive">
        <table class="stmt-table">
            <thead>
                <tr>
                    <th>#</th>
                    <th>Designation</th>
                    <th>Department</th>
                    <th>Grade/Level</th>
                    <th>Employees</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($designations)): ?>
                <tr><td colspan="6" class="text-center text-muted py-4">No designations found.</td></tr>
                <?php else: ?>
                <?php foreach ($designations as $i => $d): ?>
                <?php
                    try {
                        $empCount = Database::fetchOne("SELECT COUNT(*) AS cnt FROM employees WHERE designation_id=?", [$d['id']])['cnt'] ?? 0;
                    } catch (Exception $e) { $empCount = 0; }
                ?>
                <tr>
                    <td class="text-muted small"><?= $i+1 ?></td>
                    <td class="fw-semibold"><?= htmlspecialchars($d['name']) ?></td>
                    <td><?= htmlspecialchars($d['dept_name'] ?? '—') ?></td>
                    <td><?= htmlspecialchars($d['grade'] ?? '—') ?></td>
                    <td><span class="badge bg-info text-dark"><?= $empCount ?> staff</span></td>
                    <td>
                        <button class="btn btn-xs btn-outline-primary"
                                onclick="openModal(<?= $d['id'] ?>, <?= htmlspecialchars(json_encode($d), ENT_QUOTES) ?>)">
                            <i class="fas fa-edit"></i>
                        </button>
                        <button class="btn btn-xs btn-outline-danger" onclick="delDesg(<?= $d['id'] ?>)">
                            <i class="fas fa-trash"></i>
                        </button>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Modal -->
<div class="modal fade" id="desgModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="desgTitle">New Designation</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <form id="desgForm">
                    <input type="hidden" id="desgId" name="id" value="0">
                    <input type="hidden" name="action" value="save">
                    <div class="mb-3">
                        <label class="form-label small">Designation Name <span class="text-danger">*</span></label>
                        <input type="text" name="name" id="desgName" class="form-control form-control-sm" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small">Department</label>
                        <select name="department_id" id="desgDept" class="form-select form-select-sm">
                            <option value="">— All Departments —</option>
                            <?php foreach ($departments as $dept): ?>
                            <option value="<?= $dept['id'] ?>"><?= htmlspecialchars($dept['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small">Grade/Level</label>
                        <input type="text" name="grade" id="desgGrade" class="form-control form-control-sm"
                               placeholder="e.g. L1, Manager, Senior">
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary btn-sm" onclick="saveDesg()">Save</button>
            </div>
        </div>
    </div>
</div>

<script>
let desgModal;
function getDesgModal() {
    if (!desgModal) desgModal = new bootstrap.Modal(document.getElementById('desgModal'));
    return desgModal;
}

function openModal(id, data=null) {
    document.getElementById('desgId').value    = id||0;
    document.getElementById('desgName').value  = data?.name||'';
    document.getElementById('desgDept').value  = data?.department_id||'';
    document.getElementById('desgGrade').value = data?.grade||'';
    document.getElementById('desgTitle').textContent = id ? 'Edit Designation' : 'New Designation';
    getDesgModal().show();
}

function saveDesg() {
    const fd = new FormData(document.getElementById('desgForm'));
    fetch('', {method:'POST', body:fd})
        .then(r=>r.json()).then(d=>{
            if (d.ok) { alert(d.msg); getDesgModal().hide(); location.reload(); }
            else alert('Error: ' + d.msg);
        });
}

function delDesg(id) {
    if (!confirm('Delete this designation?')) return;
    const fd = new FormData();
    fd.append('action','delete'); fd.append('id',id);
    fetch('', {method:'POST', body:fd})
        .then(r=>r.json()).then(d=>{
            if (d.ok) { alert(d.msg); location.reload(); }
            else alert('Error: ' + d.msg);
        });
}
</script>

<?php include BASE_PATH . 'templates/footer.php'; ?>
