<?php
/**
 * modules/hr/employees.php — Employee Master
 */
require_once dirname(__DIR__, 2) . '/config/config.php';
require_once __DIR__ . '/Employee.php';

Auth::check();
$companyId = Auth::companyId();
$pageTitle = 'Employee Master';

// AJAX
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    $action = $_POST['action'] ?? '';

    if ($action === 'create') {
        try {
            $id = Employee::create($_POST, $companyId);
            echo json_encode(['ok' => true, 'id' => $id, 'msg' => 'Employee created.']);
        } catch (Exception $e) {
            echo json_encode(['ok' => false, 'msg' => $e->getMessage()]);
        }
        exit;
    }
    if ($action === 'update') {
        try {
            Employee::update((int)$_POST['id'], $_POST, $companyId);
            echo json_encode(['ok' => true, 'msg' => 'Employee updated.']);
        } catch (Exception $e) {
            echo json_encode(['ok' => false, 'msg' => $e->getMessage()]);
        }
        exit;
    }
    if ($action === 'get') {
        echo json_encode(Employee::find((int)$_POST['id'], $companyId) ?: ['ok' => false]);
        exit;
    }
    if ($action === 'toggle_active') {
        $emp = Employee::find((int)$_POST['id'], $companyId);
        if ($emp) {
            Employee::update((int)$_POST['id'], array_merge($emp, ['is_active' => $emp['is_active'] ? 0 : 1]), $companyId);
            echo json_encode(['ok' => true, 'msg' => 'Status updated.']);
        } else {
            echo json_encode(['ok' => false, 'msg' => 'Not found.']);
        }
        exit;
    }
    if ($action === 'create_department') {
        try {
            $id = Employee::createDepartment($_POST['name'], $companyId);
            echo json_encode(['ok' => true, 'id' => $id, 'msg' => 'Department created.']);
        } catch (Exception $e) {
            echo json_encode(['ok' => false, 'msg' => $e->getMessage()]);
        }
        exit;
    }
    if ($action === 'create_designation') {
        try {
            $id = Employee::createDesignation($_POST['name'], $companyId);
            echo json_encode(['ok' => true, 'id' => $id, 'msg' => 'Designation created.']);
        } catch (Exception $e) {
            echo json_encode(['ok' => false, 'msg' => $e->getMessage()]);
        }
        exit;
    }

    echo json_encode(['ok' => false, 'msg' => 'Unknown action.']); exit;
}

$filters = [
    'search'          => $_GET['search']          ?? '',
    'department_id'   => (int)($_GET['department_id']  ?? 0),
    'designation_id'  => (int)($_GET['designation_id'] ?? 0),
    'is_active'       => $_GET['is_active']       ?? '1',
    'employment_type' => $_GET['employment_type'] ?? '',
];
$page   = max(1, (int)($_GET['page'] ?? 1));
$result = Employee::getList($companyId, $filters, $page);
$stats  = Employee::getDashboardStats($companyId);

$departments   = Employee::getDepartments($companyId);
$designations  = Employee::getDesignations($companyId);
$salaryStructs = Database::fetchAll('SELECT id,name FROM salary_structures WHERE company_id=? AND is_active=1 ORDER BY name', [$companyId]);
$costCentres   = Database::fetchAll('SELECT id,name FROM cost_centres WHERE company_id=? ORDER BY name', [$companyId]);
$branches      = Database::fetchAll('SELECT id,name FROM branches WHERE company_id=? ORDER BY name', [$companyId]);
$accounts      = Database::fetchAll('SELECT id,code,name FROM chart_of_accounts WHERE company_id=? AND is_group=0 AND is_active=1 ORDER BY code', [$companyId]);

include BASE_PATH . 'templates/header.php';
?>

<div class="page-header">
    <h1><i class="fas fa-users me-2 text-primary"></i>Employee Master</h1>
    <div class="page-header-actions">
        <a href="<?= BASE_URL ?>modules/hr/departments/index.php" class="btn btn-outline-secondary btn-sm">
            <i class="fas fa-building me-1"></i><span class="d-none d-sm-inline">Departments</span>
        </a>
        <button class="btn btn-primary btn-sm" onclick="openNewEmpModal()">
            <i class="fas fa-plus me-1"></i><span class="d-none d-sm-inline">New Employee</span>
        </button>
    </div>
</div>

<!-- KPI Cards -->
<div class="row g-3 mb-3">
    <div class="col-md-3">
        <div class="summary-card blue">
            <div class="label">Total Employees</div>
            <div class="value"><?= $stats['total'] ?></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="summary-card green">
            <div class="label">Joined Last 30 Days</div>
            <div class="value"><?= $stats['new30'] ?></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="summary-card" style="border-left:4px solid #F59E0B">
            <div class="label">On Probation</div>
            <div class="value"><?= $stats['probation'] ?></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="summary-card">
            <div class="label">Departments</div>
            <div class="value"><?= $stats['depts'] ?></div>
        </div>
    </div>
</div>

<!-- Filters -->
<div class="card mb-3">
    <div class="card-body py-2">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-md-3">
                <input type="text" name="search" class="form-control form-control-sm"
                       placeholder="Name, code, phone, email..."
                       value="<?= htmlspecialchars($filters['search']) ?>">
            </div>
            <div class="col-md-2">
                <select name="department_id" class="form-select form-select-sm">
                    <option value="">All Departments</option>
                    <?php foreach ($departments as $d): ?>
                    <option value="<?= $d['id'] ?>"
                            <?= $filters['department_id']===$d['id']?'selected':'' ?>>
                        <?= htmlspecialchars($d['name']) ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <select name="employment_type" class="form-select form-select-sm">
                    <option value="">All Types</option>
                    <?php foreach (['full_time'=>'Full Time','part_time'=>'Part Time','contract'=>'Contract','probation'=>'Probation'] as $v=>$l): ?>
                    <option value="<?= $v ?>" <?= $filters['employment_type']===$v?'selected':'' ?>><?= $l ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <select name="is_active" class="form-select form-select-sm">
                    <option value="1" <?= $filters['is_active']==='1'?'selected':'' ?>>Active</option>
                    <option value="0" <?= $filters['is_active']==='0'?'selected':'' ?>>Inactive</option>
                    <option value=""  <?= $filters['is_active']===''?'selected':''  ?>>All</option>
                </select>
            </div>
            <div class="col-auto">
                <button type="submit" class="btn btn-sm btn-primary">
                    <i class="fas fa-filter"></i> Filter
                </button>
                <a href="<?= BASE_URL ?>modules/hr/employees/index.php" class="btn btn-sm btn-outline-secondary ms-1">Reset</a>
            </div>
        </form>
    </div>
</div>

<!-- Employee Table -->
<div class="card">
    <div class="card-body p-0">
        <div class="table-responsive-wrapper">
        <table class="stmt-table">
            <thead>
                <tr>
                    <th style="width:90px">Code</th>
                    <th>Employee Name</th>
                    <th style="width:120px">Department</th>
                    <th style="width:120px">Designation</th>
                    <th style="width:100px">Type</th>
                    <th style="width:100px">Join Date</th>
                    <th style="width:130px">Contact</th>
                    <th style="width:70px" class="text-center">Status</th>
                    <th style="width:120px" class="text-center">Actions</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($result['rows'])): ?>
            <tr><td colspan="9" class="text-center py-4 text-muted">
                <i class="fas fa-inbox fa-2x mb-2 d-block text-secondary opacity-25"></i>No employees found.
            </td></tr>
            <?php else: ?>
            <?php foreach ($result['rows'] as $emp): ?>
            <tr>
                <td><code><?= htmlspecialchars($emp['employee_code']) ?></code></td>
                <td>
                    <div class="fw-medium">
                        <a href="<?= BASE_URL ?>modules/hr/employee_view.php?id=<?= $emp['id'] ?>" class="text-decoration-none">
                            <?= htmlspecialchars($emp['name']) ?>
                        </a>
                    </div>
                    <?php if ($emp['gender']): ?>
                    <small class="text-muted"><?= ucfirst($emp['gender']) ?></small>
                    <?php endif; ?>
                    <?php if ($emp['salary_structure_name']): ?>
                    <small class="badge bg-light text-dark border ms-1"><?= htmlspecialchars($emp['salary_structure_name']) ?></small>
                    <?php endif; ?>
                </td>
                <td class="text-muted small"><?= htmlspecialchars($emp['department_name'] ?? '—') ?></td>
                <td class="text-muted small"><?= htmlspecialchars($emp['designation_name'] ?? '—') ?></td>
                <td>
                    <?php $typeColors = ['full_time'=>'success','part_time'=>'info','contract'=>'warning','probation'=>'secondary']; ?>
                    <span class="badge bg-<?= $typeColors[$emp['employment_type']] ?? 'secondary' ?>">
                        <?= ucfirst(str_replace('_', ' ', $emp['employment_type'])) ?>
                    </span>
                </td>
                <td class="small"><?= date('d M Y', strtotime($emp['join_date'])) ?></td>
                <td class="small">
                    <?php if ($emp['phone']): ?>
                    <div><i class="fas fa-phone me-1 text-muted"></i><?= htmlspecialchars($emp['phone']) ?></div>
                    <?php endif; ?>
                    <?php if ($emp['email']): ?>
                    <div class="text-muted"><?= htmlspecialchars($emp['email']) ?></div>
                    <?php endif; ?>
                </td>
                <td class="text-center">
                    <span class="badge bg-<?= $emp['is_active'] ? 'success' : 'secondary' ?>">
                        <?= $emp['is_active'] ? 'Active' : 'Inactive' ?>
                    </span>
                </td>
                <td class="text-center" style="white-space:nowrap">
                    <div class="btn-group btn-group-sm">
                        <a href="<?= BASE_URL ?>modules/hr/employee_view.php?id=<?= $emp['id'] ?>"
                           class="btn btn-outline-info btn-xs" title="View">
                            <i class="fas fa-eye"></i>
                        </a>
                        <button class="btn btn-outline-primary btn-xs"
                                onclick="editEmp(<?= $emp['id'] ?>)" title="Edit">
                            <i class="fas fa-edit"></i>
                        </button>
                        <button class="btn btn-outline-<?= $emp['is_active'] ? 'danger' : 'success' ?> btn-xs"
                                onclick="toggleActive(<?= $emp['id'] ?>)"
                                title="<?= $emp['is_active'] ? 'Deactivate' : 'Activate' ?>">
                            <i class="fas fa-<?= $emp['is_active'] ? 'ban' : 'check' ?>"></i>
                        </button>
                    </div>
                </td>
            </tr>
            <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
        </div>
    </div>
</div>

<!-- Pagination -->
<?php if ($result['total_pages'] > 1): ?>
<nav class="mt-3">
    <ul class="pagination pagination-sm justify-content-center">
        <?php for ($p = 1; $p <= $result['total_pages']; $p++): ?>
        <li class="page-item <?= $p===$result['page']?'active':'' ?>">
            <a class="page-link" href="?<?= http_build_query(array_merge($filters,['page'=>$p])) ?>"><?= $p ?></a>
        </li>
        <?php endfor; ?>
    </ul>
</nav>
<?php endif; ?>

<!-- Employee Modal -->
<div class="modal fade" id="empModal" tabindex="-1">
    <div class="modal-dialog modal-xl">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="empModalTitle">New Employee</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="empId">
                <ul class="nav nav-tabs mb-3" id="empTabs">
                    <li class="nav-item"><a class="nav-link active" data-bs-toggle="tab" href="#tabPersonal">Personal</a></li>
                    <li class="nav-item"><a class="nav-link" data-bs-toggle="tab" href="#tabEmployment">Employment</a></li>
                    <li class="nav-item"><a class="nav-link" data-bs-toggle="tab" href="#tabStatutory">Statutory</a></li>
                    <li class="nav-item"><a class="nav-link" data-bs-toggle="tab" href="#tabBank">Bank</a></li>
                </ul>
                <div class="tab-content">
                    <!-- Personal Tab -->
                    <div class="tab-pane fade show active" id="tabPersonal">
                        <div class="row g-3">
                            <div class="col-md-3">
                                <label class="form-label small">Employee Code</label>
                                <input type="text" id="eCode" class="form-control form-control-sm" placeholder="Auto-generated">
                            </div>
                            <div class="col-md-5">
                                <label class="form-label small">Full Name <span class="text-danger">*</span></label>
                                <input type="text" id="eName" class="form-control form-control-sm" required>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small">Father's Name</label>
                                <input type="text" id="eFather" class="form-control form-control-sm">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small">Date of Birth</label>
                                <input type="date" id="eDob" class="form-control form-control-sm">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small">Gender</label>
                                <select id="eGender" class="form-select form-select-sm">
                                    <option value="">— Select —</option>
                                    <option value="male">Male</option>
                                    <option value="female">Female</option>
                                    <option value="other">Other</option>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small">Marital Status</label>
                                <select id="eMarital" class="form-select form-select-sm">
                                    <option value="">— Select —</option>
                                    <option value="single">Single</option>
                                    <option value="married">Married</option>
                                    <option value="divorced">Divorced</option>
                                    <option value="widowed">Widowed</option>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small">Phone</label>
                                <input type="text" id="ePhone" class="form-control form-control-sm">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small">Email</label>
                                <input type="email" id="eEmail" class="form-control form-control-sm">
                            </div>
                            <div class="col-md-12">
                                <label class="form-label small">Address</label>
                                <textarea id="eAddress" class="form-control form-control-sm" rows="2"></textarea>
                            </div>
                        </div>
                    </div>

                    <!-- Employment Tab -->
                    <div class="tab-pane fade" id="tabEmployment">
                        <div class="row g-3">
                            <div class="col-md-3">
                                <label class="form-label small">Join Date <span class="text-danger">*</span></label>
                                <input type="date" id="eJoinDate" class="form-control form-control-sm" required>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small">Leave Date</label>
                                <input type="date" id="eLeaveDate" class="form-control form-control-sm">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small">Employment Type</label>
                                <select id="eEmpType" class="form-select form-select-sm">
                                    <option value="full_time">Full Time</option>
                                    <option value="part_time">Part Time</option>
                                    <option value="contract">Contract</option>
                                    <option value="probation">Probation</option>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small">Branch</label>
                                <select id="eBranch" class="form-select form-select-sm">
                                    <option value="">— Select —</option>
                                    <?php foreach ($branches as $b): ?>
                                    <option value="<?= $b['id'] ?>"><?= htmlspecialchars($b['name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small">Department</label>
                                <div class="input-group input-group-sm">
                                    <select id="eDept" class="form-select">
                                        <option value="">— Select —</option>
                                        <?php foreach ($departments as $d): ?>
                                        <option value="<?= $d['id'] ?>"><?= htmlspecialchars($d['name']) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <button type="button" class="btn btn-outline-secondary"
                                            onclick="quickCreate('dept')">+</button>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small">Designation</label>
                                <div class="input-group input-group-sm">
                                    <select id="eDesig" class="form-select">
                                        <option value="">— Select —</option>
                                        <?php foreach ($designations as $dg): ?>
                                        <option value="<?= $dg['id'] ?>"><?= htmlspecialchars($dg['name']) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <button type="button" class="btn btn-outline-secondary"
                                            onclick="quickCreate('desig')">+</button>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small">Salary Structure</label>
                                <select id="eSalStruct" class="form-select form-select-sm">
                                    <option value="">— None —</option>
                                    <?php foreach ($salaryStructs as $ss): ?>
                                    <option value="<?= $ss['id'] ?>"><?= htmlspecialchars($ss['name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small">Cost Centre</label>
                                <select id="eCostCentre" class="form-select form-select-sm">
                                    <option value="">— None —</option>
                                    <?php foreach ($costCentres as $cc): ?>
                                    <option value="<?= $cc['id'] ?>"><?= htmlspecialchars($cc['name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small">Salary Payable Account</label>
                                <select id="eAccount" class="form-select form-select-sm">
                                    <option value="">— Select Account —</option>
                                    <?php foreach ($accounts as $acc): ?>
                                    <option value="<?= $acc['id'] ?>"><?= htmlspecialchars($acc['code'].' — '.$acc['name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-auto">
                                <div class="form-check mt-4">
                                    <input class="form-check-input" type="checkbox" id="eActive" checked>
                                    <label class="form-check-label small" for="eActive">Active</label>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Statutory Tab -->
                    <div class="tab-pane fade" id="tabStatutory">
                        <div class="row g-3">
                            <div class="col-md-4">
                                <label class="form-label small">PAN</label>
                                <input type="text" id="ePan" class="form-control form-control-sm"
                                       placeholder="ABCDE1234F" maxlength="10">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small">Aadhaar</label>
                                <input type="text" id="eAadhaar" class="form-control form-control-sm"
                                       maxlength="12">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small">UAN (PF Universal Account)</label>
                                <input type="text" id="eUan" class="form-control form-control-sm" maxlength="12">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small">PF Number</label>
                                <input type="text" id="ePfNo" class="form-control form-control-sm">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small">ESI Number</label>
                                <input type="text" id="eEsiNo" class="form-control form-control-sm">
                            </div>
                        </div>
                    </div>

                    <!-- Bank Tab -->
                    <div class="tab-pane fade" id="tabBank">
                        <div class="row g-3">
                            <div class="col-md-4">
                                <label class="form-label small">Bank Name</label>
                                <input type="text" id="eBankName" class="form-control form-control-sm">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small">Account Number</label>
                                <input type="text" id="eBankAcc" class="form-control form-control-sm">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small">IFSC Code</label>
                                <input type="text" id="eBankIfsc" class="form-control form-control-sm"
                                       placeholder="SBIN0001234" maxlength="11">
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-primary btn-sm" onclick="saveEmp()">
                    <i class="fas fa-save"></i> Save Employee
                </button>
                <button class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
            </div>
        </div>
    </div>
</div>

<script>
const EMP_URL = '<?= BASE_URL ?>modules/hr/employees.php';

// Lazy getter — Bootstrap JS loads in footer.php AFTER this <script> block
function getEmpModal() { return bootstrap.Modal.getOrCreateInstance(document.getElementById('empModal')); }

// Open blank "New Employee" modal
function openNewEmpModal() {
    document.getElementById('empId').value = '';
    document.getElementById('empModalTitle').textContent = 'New Employee';
    ['eCode','eName','eFather','eDob','ePhone','eEmail','eAddress',
     'eJoinDate','eLeaveDate','ePan','eAadhaar','eUan','ePfNo','eEsiNo',
     'eBankName','eBankAcc','eBankIfsc'].forEach(function(i) {
        const el = document.getElementById(i); if (el) el.value = '';
    });
    ['eGender','eMarital','eBranch','eDept','eDesig','eSalStruct','eCostCentre','eAccount'].forEach(function(i) {
        const el = document.getElementById(i); if (el) el.value = '';
    });
    document.getElementById('eEmpType').value   = 'full_time';
    document.getElementById('eActive').checked  = true;
    document.getElementById('eJoinDate').value  = new Date().toISOString().split('T')[0];
    getEmpModal().show();
}

function editEmp(id) {
    fetch(EMP_URL, {
        method: 'POST', headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: new URLSearchParams({action: 'get', id: id})
    })
    .then(r => r.json())
    .then(e => {
        if (!e || !e.id) { showToast('Employee not found.', 'danger'); return; }
        document.getElementById('empId').value       = e.id;
        document.getElementById('eCode').value       = e.employee_code  || '';
        document.getElementById('eName').value       = e.name           || '';
        document.getElementById('eFather').value     = e.father_name    || '';
        document.getElementById('eDob').value        = e.dob            || '';
        document.getElementById('eGender').value     = e.gender         || '';
        document.getElementById('eMarital').value    = e.marital_status || '';
        document.getElementById('ePhone').value      = e.phone          || '';
        document.getElementById('eEmail').value      = e.email          || '';
        document.getElementById('eAddress').value    = e.address        || '';
        document.getElementById('eJoinDate').value   = e.join_date      || '';
        document.getElementById('eLeaveDate').value  = e.leave_date     || '';
        document.getElementById('eEmpType').value    = e.employment_type || 'full_time';
        document.getElementById('eBranch').value     = e.branch_id      || '';
        document.getElementById('eDept').value       = e.department_id  || '';
        document.getElementById('eDesig').value      = e.designation_id || '';
        document.getElementById('eSalStruct').value  = e.salary_structure_id || '';
        document.getElementById('eCostCentre').value = e.cost_centre_id || '';
        document.getElementById('eAccount').value    = e.account_id     || '';
        document.getElementById('eActive').checked   = !!parseInt(e.is_active);
        document.getElementById('ePan').value        = e.pan            || '';
        document.getElementById('eAadhaar').value    = e.aadhaar        || '';
        document.getElementById('eUan').value        = e.uan            || '';
        document.getElementById('ePfNo').value       = e.pf_number      || '';
        document.getElementById('eEsiNo').value      = e.esi_number     || '';
        document.getElementById('eBankName').value   = e.bank_name      || '';
        document.getElementById('eBankAcc').value    = e.bank_account_no || '';
        document.getElementById('eBankIfsc').value   = e.bank_ifsc      || '';
        document.getElementById('empModalTitle').textContent = 'Edit Employee — ' + e.name;
        getEmpModal().show();
    })
    .catch(() => showToast('Network error loading employee.', 'danger'));
}

function saveEmp() {
    const id   = document.getElementById('empId').value;
    const name = document.getElementById('eName').value.trim();
    if (!name) { showToast('Employee name is required.', 'warning'); document.getElementById('eName').focus(); return; }

    const btn = document.querySelector('#empModal .modal-footer .btn-primary');
    if (btn) { btn.disabled = true; btn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i>Saving...'; }

    fetch(EMP_URL, {
        method: 'POST', headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: new URLSearchParams({
            action:              id ? 'update' : 'create',
            id:                  id,
            employee_code:       document.getElementById('eCode').value,
            name:                name,
            father_name:         document.getElementById('eFather').value,
            dob:                 document.getElementById('eDob').value,
            gender:              document.getElementById('eGender').value,
            marital_status:      document.getElementById('eMarital').value,
            phone:               document.getElementById('ePhone').value,
            email:               document.getElementById('eEmail').value,
            address:             document.getElementById('eAddress').value,
            join_date:           document.getElementById('eJoinDate').value,
            leave_date:          document.getElementById('eLeaveDate').value,
            employment_type:     document.getElementById('eEmpType').value,
            branch_id:           document.getElementById('eBranch').value,
            department_id:       document.getElementById('eDept').value,
            designation_id:      document.getElementById('eDesig').value,
            salary_structure_id: document.getElementById('eSalStruct').value,
            cost_centre_id:      document.getElementById('eCostCentre').value,
            account_id:          document.getElementById('eAccount').value,
            is_active:           document.getElementById('eActive').checked ? 1 : 0,
            pan:                 document.getElementById('ePan').value,
            aadhaar:             document.getElementById('eAadhaar').value,
            uan:                 document.getElementById('eUan').value,
            pf_number:           document.getElementById('ePfNo').value,
            esi_number:          document.getElementById('eEsiNo').value,
            bank_name:           document.getElementById('eBankName').value,
            bank_account_no:     document.getElementById('eBankAcc').value,
            bank_ifsc:           document.getElementById('eBankIfsc').value,
        })
    })
    .then(r => r.json())
    .then(res => {
        showToast(res.msg, res.ok ? 'success' : 'danger');
        if (res.ok) { getEmpModal().hide(); setTimeout(() => location.reload(), 700); }
    })
    .catch(() => showToast('Network error.', 'danger'))
    .finally(() => {
        if (btn) { btn.disabled = false; btn.innerHTML = '<i class="fas fa-save me-1"></i>Save Employee'; }
    });
}

function toggleActive(id) {
    confirmAction(EMP_URL, {action: 'toggle_active', id: id}, null, () => location.reload());
}

function quickCreate(type) {
    const label  = type === 'dept' ? 'Department' : 'Designation';
    const action = type === 'dept' ? 'create_department' : 'create_designation';
    const name   = prompt('Enter new ' + label + ' name:');
    if (!name || !name.trim()) return;
    fetch(EMP_URL, {
        method: 'POST', headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: new URLSearchParams({action: action, name: name.trim()})
    })
    .then(r => r.json())
    .then(res => {
        if (res.ok) {
            const sel = document.getElementById(type === 'dept' ? 'eDept' : 'eDesig');
            const opt = new Option(name.trim(), res.id, true, true);
            sel.appendChild(opt);
            showToast(res.msg, 'success');
        } else {
            showToast(res.msg, 'danger');
        }
    })
    .catch(() => showToast('Network error.', 'danger'));
}
</script>

<?php include BASE_PATH . 'templates/footer.php'; ?>
