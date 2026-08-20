<?php
/**
 * modules/hr/departments.php — Department & Designation Management
 */
require_once dirname(__DIR__, 2) . '/config/config.php';
require_once __DIR__ . '/Employee.php';

Auth::check();
$companyId = Auth::companyId();
$pageTitle = 'Departments & Designations';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    $action = $_POST['action'] ?? '';

    if ($action === 'create_dept') {
        try {
            $id = Database::execute(
                'INSERT INTO departments (company_id, name, description) VALUES (?,?,?)',
                [$companyId, trim($_POST['name']), $_POST['description'] ?? null]
            );
            echo json_encode(['ok' => true, 'id' => $id, 'msg' => 'Department created.']);
        } catch (Exception $e) {
            echo json_encode(['ok' => false, 'msg' => $e->getMessage()]);
        }
        exit;
    }
    if ($action === 'update_dept') {
        Database::execute(
            'UPDATE departments SET name=?, description=? WHERE id=? AND company_id=?',
            [trim($_POST['name']), $_POST['description']??null, (int)$_POST['id'], $companyId]
        );
        echo json_encode(['ok' => true, 'msg' => 'Updated.']);
        exit;
    }
    if ($action === 'create_desig') {
        try {
            $id = Database::execute(
                'INSERT INTO designations (company_id, department_id, name) VALUES (?,?,?)',
                [$companyId, $_POST['department_id'] ?: null, trim($_POST['name'])]
            );
            echo json_encode(['ok' => true, 'id' => $id, 'msg' => 'Designation created.']);
        } catch (Exception $e) {
            echo json_encode(['ok' => false, 'msg' => $e->getMessage()]);
        }
        exit;
    }
    if ($action === 'update_desig') {
        Database::execute(
            'UPDATE designations SET name=?, department_id=? WHERE id=? AND company_id=?',
            [trim($_POST['name']), $_POST['department_id']?:null, (int)$_POST['id'], $companyId]
        );
        echo json_encode(['ok' => true, 'msg' => 'Updated.']);
        exit;
    }
    if ($action === 'delete_dept') {
        try {
            $id = (int)($_POST['id'] ?? 0);
            $empCount = (int)(Database::fetchOne('SELECT COUNT(*) AS c FROM employees WHERE department_id=? AND company_id=?', [$id, $companyId])['c'] ?? 0);
            if ($empCount > 0) {
                echo json_encode(['ok' => false, 'msg' => "Cannot delete department: $empCount employee(s) assigned to it."]);
                exit;
            }
            $desigCount = (int)(Database::fetchOne('SELECT COUNT(*) AS c FROM designations WHERE department_id=? AND company_id=?', [$id, $companyId])['c'] ?? 0);
            if ($desigCount > 0) {
                echo json_encode(['ok' => false, 'msg' => "Cannot delete department: $desigCount designation(s) linked to it."]);
                exit;
            }
            Database::execute('DELETE FROM departments WHERE id=? AND company_id=?', [$id, $companyId]);
            echo json_encode(['ok' => true, 'msg' => 'Department deleted successfully.']);
        } catch (Exception $e) {
            echo json_encode(['ok' => false, 'msg' => $e->getMessage()]);
        }
        exit;
    }
    if ($action === 'delete_desig') {
        try {
            $id = (int)($_POST['id'] ?? 0);
            $empCount = (int)(Database::fetchOne('SELECT COUNT(*) AS c FROM employees WHERE designation_id=? AND company_id=?', [$id, $companyId])['c'] ?? 0);
            if ($empCount > 0) {
                echo json_encode(['ok' => false, 'msg' => "Cannot delete designation: $empCount employee(s) assigned to it."]);
                exit;
            }
            Database::execute('DELETE FROM designations WHERE id=? AND company_id=?', [$id, $companyId]);
            echo json_encode(['ok' => true, 'msg' => 'Designation deleted successfully.']);
        } catch (Exception $e) {
            echo json_encode(['ok' => false, 'msg' => $e->getMessage()]);
        }
        exit;
    }
    echo json_encode(['ok' => false, 'msg' => 'Unknown.']); exit;
}

$departments  = Employee::getDepartments($companyId);
$designations = Database::fetchAll(
    'SELECT dg.*, d.name AS dept_name, COUNT(e.id) AS emp_count
     FROM designations dg
     LEFT JOIN departments d ON d.id=dg.department_id
     LEFT JOIN employees e ON e.designation_id=dg.id AND e.is_active=1
     WHERE dg.company_id=?
     GROUP BY dg.id ORDER BY d.name, dg.name',
    [$companyId]
);

include BASE_PATH . 'templates/header.php';
?>

<div class="page-header">
    <h1><i class="fas fa-building me-2 text-secondary"></i>Departments & Designations</h1>
    <div class="d-flex gap-2">
        <button class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#deptModal">
            <i class="fas fa-plus"></i> New Department
        </button>
        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#desigModal">
            <i class="fas fa-plus"></i> New Designation
        </button>
    </div>
</div>

<div class="row g-3">
    <!-- Departments -->
    <div class="col-md-5">
        <div class="card">
            <div class="card-header"><strong>Departments</strong></div>
            <div class="card-body p-0">
                <table class="stmt-table">
                    <thead>
                        <tr><th>Department Name</th><th class="text-center">Employees</th><th class="text-center">Actions</th></tr>
                    </thead>
                    <tbody>
                    <?php foreach ($departments as $d): ?>
                    <tr>
                        <td>
                            <div class="fw-medium"><?= htmlspecialchars($d['name']) ?></div>
                            <?php if (!empty($d['description'])): ?>
                            <small class="text-muted"><?= htmlspecialchars($d['description']) ?></small>
                            <?php endif; ?>
                        </td>
                        <td class="text-center"><span class="badge bg-primary"><?= $d['emp_count'] ?></span></td>
                        <td class="text-center">
                            <button class="btn btn-outline-primary btn-xs"
                                    onclick="editDept(<?= $d['id'] ?>, '<?= htmlspecialchars(addslashes($d['name']), ENT_QUOTES) ?>', '<?= htmlspecialchars(addslashes($d['description']??''), ENT_QUOTES) ?>')" title="Edit">
                                <i class="fas fa-edit"></i>
                            </button>
                            <button class="btn btn-outline-danger btn-xs ms-1"
                                    onclick="deleteDept(<?= $d['id'] ?>, '<?= htmlspecialchars(addslashes($d['name']), ENT_QUOTES) ?>')" title="Delete">
                                <i class="fas fa-trash"></i>
                            </button>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    <?php if (empty($departments)): ?>
                    <tr><td colspan="3" class="text-center text-muted py-3">No departments yet.</td></tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Designations -->
    <div class="col-md-7">
        <div class="card">
            <div class="card-header"><strong>Designations</strong></div>
            <div class="card-body p-0">
                <table class="stmt-table">
                    <thead>
                        <tr><th>Designation</th><th>Department</th><th class="text-center">Employees</th><th class="text-center">Actions</th></tr>
                    </thead>
                    <tbody>
                    <?php foreach ($designations as $dg): ?>
                    <tr>
                        <td class="fw-medium"><?= htmlspecialchars($dg['name']) ?></td>
                        <td class="text-muted small"><?= htmlspecialchars($dg['dept_name'] ?? '—') ?></td>
                        <td class="text-center"><span class="badge bg-secondary"><?= $dg['emp_count'] ?></span></td>
                        <td class="text-center">
                            <button class="btn btn-outline-primary btn-xs"
                                    onclick="editDesig(<?= $dg['id'] ?>, '<?= htmlspecialchars(addslashes($dg['name']), ENT_QUOTES) ?>', <?= $dg['department_id'] ?: 'null' ?>)" title="Edit">
                                <i class="fas fa-edit"></i>
                            </button>
                            <button class="btn btn-outline-danger btn-xs ms-1"
                                    onclick="deleteDesig(<?= $dg['id'] ?>, '<?= htmlspecialchars(addslashes($dg['name']), ENT_QUOTES) ?>')" title="Delete">
                                <i class="fas fa-trash"></i>
                            </button>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    <?php if (empty($designations)): ?>
                    <tr><td colspan="4" class="text-center text-muted py-3">No designations yet.</td></tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Department Modal -->
<div class="modal fade" id="deptModal" tabindex="-1">
    <div class="modal-dialog modal-sm">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="deptModalTitle">New Department</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="deptId">
                <div class="mb-2">
                    <label class="form-label small">Name <span class="text-danger">*</span></label>
                    <input type="text" id="deptName" class="form-control form-control-sm">
                </div>
                <div class="mb-2">
                    <label class="form-label small">Description</label>
                    <input type="text" id="deptDesc" class="form-control form-control-sm">
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-primary btn-sm" onclick="saveDept()"><i class="fas fa-save"></i> Save</button>
                <button class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
            </div>
        </div>
    </div>
</div>

<!-- Designation Modal -->
<div class="modal fade" id="desigModal" tabindex="-1">
    <div class="modal-dialog modal-sm">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="desigModalTitle">New Designation</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="desigId">
                <div class="mb-2">
                    <label class="form-label small">Name <span class="text-danger">*</span></label>
                    <input type="text" id="desigName" class="form-control form-control-sm">
                </div>
                <div class="mb-2">
                    <label class="form-label small">Department</label>
                    <select id="desigDept" class="form-select form-select-sm">
                        <option value="">— All Departments —</option>
                        <?php foreach ($departments as $d): ?>
                        <option value="<?= $d['id'] ?>"><?= htmlspecialchars($d['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-primary btn-sm" onclick="saveDesig()"><i class="fas fa-save"></i> Save</button>
                <button class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
            </div>
        </div>
    </div>
</div>

<script>
let deptModal, desigModal;
function getDeptModal() {
    if (!deptModal) deptModal = new bootstrap.Modal(document.getElementById('deptModal'));
    return deptModal;
}
function getDesigModal() {
    if (!desigModal) desigModal = new bootstrap.Modal(document.getElementById('desigModal'));
    return desigModal;
}

function editDept(id, name, desc) {
    document.getElementById('deptId').value   = id;
    document.getElementById('deptName').value = name;
    document.getElementById('deptDesc').value = desc;
    document.getElementById('deptModalTitle').textContent = 'Edit Department';
    getDeptModal().show();
}
function saveDept() {
    const id = document.getElementById('deptId').value;
    fetch('<?= BASE_URL ?>modules/hr/departments.php', {
        method:'POST', headers:{'Content-Type':'application/x-www-form-urlencoded'},
        body: new URLSearchParams({
            action:      id ? 'update_dept' : 'create_dept', id,
            name:        document.getElementById('deptName').value,
            description: document.getElementById('deptDesc').value,
        })
    }).then(r=>r.json()).then(res => {
        showToast(res.msg, res.ok?'success':'danger');
        if (res.ok) { getDeptModal().hide(); location.reload(); }
    });
}

function deleteDept(id, name) {
    if (!confirm(`Are you sure you want to delete department "${name}"?`)) return;
    fetch('<?= BASE_URL ?>modules/hr/departments.php', {
        method:'POST', headers:{'Content-Type':'application/x-www-form-urlencoded'},
        body: new URLSearchParams({action:'delete_dept', id: id})
    }).then(r=>r.json()).then(res => {
        showToast(res.msg, res.ok?'success':'danger');
        if (res.ok) { location.reload(); }
    });
}

function editDesig(id, name, deptId) {
    document.getElementById('desigId').value   = id;
    document.getElementById('desigName').value = name;
    document.getElementById('desigDept').value = deptId || '';
    document.getElementById('desigModalTitle').textContent = 'Edit Designation';
    getDesigModal().show();
}
function saveDesig() {
    const id = document.getElementById('desigId').value;
    fetch('<?= BASE_URL ?>modules/hr/departments.php', {
        method:'POST', headers:{'Content-Type':'application/x-www-form-urlencoded'},
        body: new URLSearchParams({
            action:        id ? 'update_desig' : 'create_desig', id,
            name:          document.getElementById('desigName').value,
            department_id: document.getElementById('desigDept').value,
        })
    }).then(r=>r.json()).then(res => {
        showToast(res.msg, res.ok?'success':'danger');
        if (res.ok) { getDesigModal().hide(); location.reload(); }
    });
}

function deleteDesig(id, name) {
    if (!confirm(`Are you sure you want to delete designation "${name}"?`)) return;
    fetch('<?= BASE_URL ?>modules/hr/departments.php', {
        method:'POST', headers:{'Content-Type':'application/x-www-form-urlencoded'},
        body: new URLSearchParams({action:'delete_desig', id: id})
    }).then(r=>r.json()).then(res => {
        showToast(res.msg, res.ok?'success':'danger');
        if (res.ok) { location.reload(); }
    });
}

document.getElementById('deptModal').addEventListener('show.bs.modal', e => {
    if (!e.relatedTarget) return;
    document.getElementById('deptId').value = '';
    document.getElementById('deptName').value = '';
    document.getElementById('deptDesc').value = '';
    document.getElementById('deptModalTitle').textContent = 'New Department';
});
document.getElementById('desigModal').addEventListener('show.bs.modal', e => {
    if (!e.relatedTarget) return;
    document.getElementById('desigId').value = '';
    document.getElementById('desigName').value = '';
    document.getElementById('desigDept').value = '';
    document.getElementById('desigModalTitle').textContent = 'New Designation';
});
</script>

<?php include BASE_PATH . 'templates/footer.php'; ?>
