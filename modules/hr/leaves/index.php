<?php
/**
 * modules/hr/leaves/index.php
 * HR Leave Management — Leave Types, Leave Applications & Approval Workflow
 */
require_once dirname(__DIR__, 3) . '/config/config.php';
require_once dirname(__DIR__) . '/Employee.php';

Auth::check();
$companyId = Auth::companyId();
$pageTitle = 'Leave Management';

// AJAX actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    $action = $_POST['action'] ?? '';

    try {
        if ($action === 'save_type') {
            $id = (int)($_POST['id'] ?? 0);
            $name = trim($_POST['name'] ?? '');
            $code = strtoupper(trim($_POST['code'] ?? ''));
            $days = (int)($_POST['days_allowed'] ?? 0);
            $isPaid = (int)($_POST['is_paid'] ?? 1);

            if (!$name || !$code) throw new Exception('Leave name and code are required.');

            if ($id) {
                Database::execute(
                    "UPDATE leave_types SET name=?, code=?, days_allowed=?, is_paid=? WHERE id=? AND company_id=?",
                    [$name, $code, $days, $isPaid, $id, $companyId]
                );
            } else {
                Database::execute(
                    "INSERT INTO leave_types (company_id, name, code, days_allowed, is_paid) VALUES (?,?,?,?,?)",
                    [$companyId, $name, $code, $days, $isPaid]
                );
            }
            echo json_encode(['ok' => true, 'msg' => 'Leave type saved.']);
        } 
        elseif ($action === 'save_application') {
            $empId = (int)($_POST['employee_id'] ?? 0);
            $typeId = (int)($_POST['leave_type_id'] ?? 0);
            $fromDate = $_POST['from_date'] ?? '';
            $toDate = $_POST['to_date'] ?? '';
            $reason = trim($_POST['reason'] ?? '');

            if (!$empId || !$typeId || !$fromDate || !$toDate) {
                throw new Exception('Employee, leave type, and dates are required.');
            }

            $diff = (strtotime($toDate) - strtotime($fromDate)) / (60 * 60 * 24) + 1;
            if ($diff <= 0) throw new Exception('End date must be on or after start date.');

            Database::execute(
                "INSERT INTO leave_applications (company_id, employee_id, leave_type_id, from_date, to_date, days, reason, status)
                 VALUES (?,?,?,?,?,?,?,'pending')",
                [$companyId, $empId, $typeId, $fromDate, $toDate, $diff, $reason]
            );
            echo json_encode(['ok' => true, 'msg' => 'Leave application submitted successfully.']);
        }
        elseif ($action === 'update_status') {
            $id = (int)($_POST['id'] ?? 0);
            $status = $_POST['status'] ?? 'pending';
            if (!in_array($status, ['approved', 'rejected', 'cancelled'])) {
                throw new Exception('Invalid status.');
            }

            Database::execute(
                "UPDATE leave_applications SET status=?, approved_by=?, approved_at=NOW() WHERE id=? AND company_id=?",
                [$status, Auth::id(), $id, $companyId]
            );
            echo json_encode(['ok' => true, 'msg' => 'Leave application ' . ucfirst($status) . '.']);
        }
        else {
            echo json_encode(['ok' => false, 'msg' => 'Unknown action.']);
        }
    } catch (Exception $e) {
        echo json_encode(['ok' => false, 'msg' => $e->getMessage()]);
    }
    exit;
}

// Data Loading
$leaveTypes = Database::fetchAll("SELECT * FROM leave_types WHERE company_id=? ORDER BY name", [$companyId]);

// Auto-seed default leave types if empty
if (empty($leaveTypes)) {
    $defaultTypes = [
        ['Casual Leave', 'CL', 14, 1],
        ['Sick Leave', 'SL', 10, 1],
        ['Earned Leave', 'EL', 15, 1],
        ['Unpaid Leave', 'LWP', 0, 0]
    ];
    foreach ($defaultTypes as $dt) {
        Database::execute(
            "INSERT INTO leave_types (company_id, name, code, days_allowed, is_paid) VALUES (?,?,?,?,?)",
            [$companyId, $dt[0], $dt[1], $dt[2], $dt[3]]
        );
    }
    $leaveTypes = Database::fetchAll("SELECT * FROM leave_types WHERE company_id=? ORDER BY name", [$companyId]);
}

$employees = Database::fetchAll("SELECT id, name, employee_code FROM employees WHERE company_id=? AND is_active=1 ORDER BY name", [$companyId]);

$applications = Database::fetchAll("
    SELECT la.*, e.name AS employee_name, e.employee_code, lt.name AS leave_type_name, lt.code AS leave_type_code, lt.is_paid
    FROM leave_applications la
    JOIN employees e ON e.id = la.employee_id
    JOIN leave_types lt ON lt.id = la.leave_type_id
    WHERE la.company_id=?
    ORDER BY la.created_at DESC
", [$companyId]);

$stats = [
    'pending'  => (int)(Database::fetchOne("SELECT COUNT(*) AS c FROM leave_applications WHERE company_id=? AND status='pending'", [$companyId])['c'] ?? 0),
    'approved' => (int)(Database::fetchOne("SELECT SUM(days) AS c FROM leave_applications WHERE company_id=? AND status='approved' AND MONTH(from_date)=MONTH(CURDATE())", [$companyId])['c'] ?? 0),
    'types'    => count($leaveTypes),
    'today'    => (int)(Database::fetchOne("SELECT COUNT(*) AS c FROM leave_applications WHERE company_id=? AND status='approved' AND CURDATE() BETWEEN from_date AND to_date", [$companyId])['c'] ?? 0)
];

include BASE_PATH . 'templates/header.php';
?>

<div class="page-header">
    <h1><i class="fas fa-umbrella-beach me-2 text-primary"></i>Leave Management</h1>
    <div class="d-flex gap-2">
        <button class="btn btn-outline-primary btn-sm" onclick="openTypeModal(0)">
            <i class="fas fa-gear me-1"></i> Leave Types
        </button>
        <button class="btn btn-primary btn-sm" onclick="openAppModal()">
            <i class="fas fa-plus me-1"></i> Apply Leave
        </button>
    </div>
</div>

<!-- KPI Strip -->
<div class="row g-3 mb-4">
    <div class="col-md-3">
        <div class="summary-card blue">
            <div class="label">Pending Applications</div>
            <div class="value text-warning"><?= $stats['pending'] ?></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="summary-card green">
            <div class="label">Approved Leave Days (This Month)</div>
            <div class="value"><?= $stats['approved'] ?> days</div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="summary-card" style="border-left: 4px solid #0891b2">
            <div class="label">On Leave Today</div>
            <div class="value text-info"><?= $stats['today'] ?> staff</div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="summary-card">
            <div class="label">Leave Policies Configured</div>
            <div class="value"><?= $stats['types'] ?> types</div>
        </div>
    </div>
</div>

<!-- Tabs -->
<ul class="nav nav-tabs mb-3">
    <li class="nav-item"><a class="nav-link active" data-bs-toggle="tab" href="#tabApps">
        <i class="fas fa-list-check me-1"></i>Leave Applications
        <span class="badge bg-secondary ms-1"><?= count($applications) ?></span>
    </a></li>
    <li class="nav-item"><a class="nav-link" data-bs-toggle="tab" href="#tabTypes">
        <i class="fas fa-sliders me-1"></i>Leave Policies & Types
        <span class="badge bg-secondary ms-1"><?= count($leaveTypes) ?></span>
    </a></li>
</ul>

<div class="tab-content">
    <!-- Leave Applications Tab -->
    <div class="tab-pane fade show active" id="tabApps">
        <div class="card">
            <div class="card-body p-0">
                <table class="stmt-table">
                    <thead>
                        <tr>
                            <th>Code</th>
                            <th>Employee Name</th>
                            <th>Leave Type</th>
                            <th>From Date</th>
                            <th>To Date</th>
                            <th class="text-center">Days</th>
                            <th>Reason</th>
                            <th class="text-center">Status</th>
                            <th class="text-center">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($applications)): ?>
                        <tr><td colspan="9" class="text-center text-muted py-4">No leave applications submitted yet.</td></tr>
                        <?php else: ?>
                        <?php foreach ($applications as $app): ?>
                        <?php
                            $statusBadge = [
                                'pending'  => 'bg-warning text-dark',
                                'approved' => 'bg-success',
                                'rejected' => 'bg-danger',
                                'cancelled' => 'bg-secondary'
                            ][$app['status']] ?? 'bg-secondary';
                        ?>
                        <tr>
                            <td><code><?= htmlspecialchars($app['employee_code']) ?></code></td>
                            <td class="fw-bold"><?= htmlspecialchars($app['employee_name']) ?></td>
                            <td>
                                <span class="badge bg-light text-dark border">
                                    <?= htmlspecialchars($app['leave_type_name']) ?> (<?= $app['leave_type_code'] ?>)
                                </span>
                            </td>
                            <td><?= date('d M Y', strtotime($app['from_date'])) ?></td>
                            <td><?= date('d M Y', strtotime($app['to_date'])) ?></td>
                            <td class="text-center fw-bold"><?= number_format($app['days'], 1) ?></td>
                            <td class="text-muted small"><?= htmlspecialchars($app['reason'] ?? '—') ?></td>
                            <td class="text-center">
                                <span class="badge <?= $statusBadge ?>"><?= ucfirst($app['status']) ?></span>
                            </td>
                            <td class="text-center">
                                <?php if ($app['status'] === 'pending'): ?>
                                <button class="btn btn-xs btn-outline-success" onclick="updateStatus(<?= $app['id'] ?>, 'approved')" title="Approve">
                                    <i class="fas fa-check"></i>
                                </button>
                                <button class="btn btn-xs btn-outline-danger ms-1" onclick="updateStatus(<?= $app['id'] ?>, 'rejected')" title="Reject">
                                    <i class="fas fa-times"></i>
                                </button>
                                <?php elseif ($app['status'] === 'approved'): ?>
                                <button class="btn btn-xs btn-outline-secondary" onclick="updateStatus(<?= $app['id'] ?>, 'cancelled')" title="Cancel Approval">
                                    <i class="fas fa-ban"></i>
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
    </div>

    <!-- Leave Types Tab -->
    <div class="tab-pane fade" id="tabTypes">
        <div class="card">
            <div class="card-body p-0">
                <table class="stmt-table">
                    <thead>
                        <tr>
                            <th>Code</th>
                            <th>Leave Policy Name</th>
                            <th class="text-center">Annual Allowance</th>
                            <th class="text-center">Type</th>
                            <th class="text-center">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($leaveTypes as $lt): ?>
                        <tr>
                            <td><code><?= htmlspecialchars($lt['code']) ?></code></td>
                            <td class="fw-bold"><?= htmlspecialchars($lt['name']) ?></td>
                            <td class="text-center fw-bold"><?= $lt['days_allowed'] ?> days / year</td>
                            <td class="text-center">
                                <span class="badge bg-<?= $lt['is_paid'] ? 'success' : 'warning text-dark' ?>">
                                    <?= $lt['is_paid'] ? 'Paid Leave' : 'Unpaid (LWP)' ?>
                                </span>
                            </td>
                            <td class="text-center">
                                <button class="btn btn-xs btn-outline-primary" onclick="openTypeModal(<?= $lt['id'] ?>, <?= htmlspecialchars(json_encode($lt), ENT_QUOTES) ?>)">
                                    <i class="fas fa-edit"></i>
                                </button>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Apply Leave Modal -->
<div class="modal fade" id="appModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Apply for Leave</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <form id="appForm">
                    <input type="hidden" name="action" value="save_application">
                    <div class="mb-3">
                        <label class="form-label small">Select Employee <span class="text-danger">*</span></label>
                        <select name="employee_id" class="form-select form-select-sm" required>
                            <option value="">— Select Employee —</option>
                            <?php foreach ($employees as $e): ?>
                            <option value="<?= $e['id'] ?>"><?= htmlspecialchars($e['employee_code']) ?> — <?= htmlspecialchars($e['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small">Leave Type <span class="text-danger">*</span></label>
                        <select name="leave_type_id" class="form-select form-select-sm" required>
                            <option value="">— Select Leave Type —</option>
                            <?php foreach ($leaveTypes as $lt): ?>
                            <option value="<?= $lt['id'] ?>"><?= htmlspecialchars($lt['name']) ?> (<?= $lt['code'] ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-md-6">
                            <label class="form-label small">From Date <span class="text-danger">*</span></label>
                            <input type="date" name="from_date" class="form-control form-control-sm" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small">To Date <span class="text-danger">*</span></label>
                            <input type="date" name="to_date" class="form-control form-control-sm" required>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small">Reason / Remarks</label>
                        <textarea name="reason" class="form-control form-control-sm" rows="3" placeholder="Reason for leave..."></textarea>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary btn-sm" onclick="submitApp()">Submit Application</button>
            </div>
        </div>
    </div>
</div>

<!-- Leave Type Modal -->
<div class="modal fade" id="typeModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="typeModalTitle">Configure Leave Type</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <form id="typeForm">
                    <input type="hidden" name="action" value="save_type">
                    <input type="hidden" id="typeId" name="id" value="0">
                    <div class="mb-3">
                        <label class="form-label small">Leave Type Name <span class="text-danger">*</span></label>
                        <input type="text" name="name" id="typeName" class="form-control form-control-sm" placeholder="e.g. Casual Leave" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small">Short Code <span class="text-danger">*</span></label>
                        <input type="text" name="code" id="typeCode" class="form-control form-control-sm" placeholder="e.g. CL" required>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-md-6">
                            <label class="form-label small">Annual Allowed Days</label>
                            <input type="number" name="days_allowed" id="typeDays" class="form-control form-control-sm" value="14" min="0">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small">Payment Status</label>
                            <select name="is_paid" id="typePaid" class="form-select form-select-sm">
                                <option value="1">Paid Leave</option>
                                <option value="0">Unpaid (LWP)</option>
                            </select>
                        </div>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary btn-sm" onclick="saveType()">Save Policy</button>
            </div>
        </div>
    </div>
</div>

<script>
const appModal  = new bootstrap.Modal(document.getElementById('appModal'));
const typeModal = new bootstrap.Modal(document.getElementById('typeModal'));

function openAppModal() {
    document.getElementById('appForm').reset();
    appModal.show();
}

function submitApp() {
    fetch('<?= BASE_URL ?>modules/hr/leaves/index.php', {
        method: 'POST',
        body: new URLSearchParams(new FormData(document.getElementById('appForm')))
    }).then(r => r.json()).then(d => {
        showToast(d.msg, d.ok ? 'success' : 'danger');
        if (d.ok) { appModal.hide(); location.reload(); }
    });
}

function openTypeModal(id, data=null) {
    document.getElementById('typeId').value   = id || 0;
    document.getElementById('typeName').value = data?.name || '';
    document.getElementById('typeCode').value = data?.code || '';
    document.getElementById('typeDays').value = data?.days_allowed || 14;
    document.getElementById('typePaid').value = data?.is_paid !== undefined ? data.is_paid : 1;
    document.getElementById('typeModalTitle').textContent = id ? 'Edit Leave Type' : 'New Leave Type';
    typeModal.show();
}

function saveType() {
    fetch('<?= BASE_URL ?>modules/hr/leaves/index.php', {
        method: 'POST',
        body: new URLSearchParams(new FormData(document.getElementById('typeForm')))
    }).then(r => r.json()).then(d => {
        showToast(d.msg, d.ok ? 'success' : 'danger');
        if (d.ok) { typeModal.hide(); location.reload(); }
    });
}

function updateStatus(id, status) {
    if (!confirm('Mark this leave application as ' + status + '?')) return;
    fetch('<?= BASE_URL ?>modules/hr/leaves/index.php', {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: new URLSearchParams({action: 'update_status', id: id, status: status})
    }).then(r => r.json()).then(d => {
        showToast(d.msg, d.ok ? 'success' : 'danger');
        if (d.ok) { location.reload(); }
    });
}
</script>

<?php include BASE_PATH . 'templates/footer.php'; ?>
