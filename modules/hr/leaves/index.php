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

// ─── AJAX actions ─────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    $action = $_POST['action'] ?? '';

    try {
        // ── Save / Update Leave Type ──────────────────────────────────────────
        if ($action === 'save_type') {
            $id       = (int)($_POST['id'] ?? 0);
            $name     = trim($_POST['name'] ?? '');
            $code     = strtoupper(trim($_POST['code'] ?? ''));
            $days     = (int)($_POST['days_allowed'] ?? 0);
            $isPaid   = (int)($_POST['is_paid'] ?? 1);

            if (!$name || !$code) throw new Exception('Leave name and code are required.');

            if ($id) {
                Database::execute(
                    "UPDATE leave_types SET name=?, code=?, days_allowed=?, is_paid=? WHERE id=? AND company_id=?",
                    [$name, $code, $days, $isPaid, $id, $companyId]
                );
                echo json_encode(['ok' => true, 'msg' => 'Leave type updated successfully.']);
            } else {
                Database::execute(
                    "INSERT INTO leave_types (company_id, name, code, days_allowed, is_paid) VALUES (?,?,?,?,?)",
                    [$companyId, $name, $code, $days, $isPaid]
                );
                echo json_encode(['ok' => true, 'msg' => 'Leave type added successfully.']);
            }
        }

        // ── Delete Leave Type ─────────────────────────────────────────────────
        elseif ($action === 'delete_type') {
            $id = (int)($_POST['id'] ?? 0);
            if (!$id) throw new Exception('Invalid leave type ID.');

            // Check if any applications use this type
            $usage = Database::fetchOne(
                "SELECT COUNT(*) AS c FROM leave_applications WHERE leave_type_id=? AND company_id=?",
                [$id, $companyId]
            );
            if (($usage['c'] ?? 0) > 0) {
                throw new Exception('Cannot delete — this leave type has existing applications. Deactivate it instead.');
            }
            Database::execute(
                "DELETE FROM leave_types WHERE id=? AND company_id=?",
                [$id, $companyId]
            );
            echo json_encode(['ok' => true, 'msg' => 'Leave type deleted.']);
        }

        // ── Add Leave Application ─────────────────────────────────────────────
        elseif ($action === 'save_application') {
            $appId    = (int)($_POST['app_id'] ?? 0);
            $empId    = (int)($_POST['employee_id'] ?? 0);
            $typeId   = (int)($_POST['leave_type_id'] ?? 0);
            $fromDate = $_POST['from_date'] ?? '';
            $toDate   = $_POST['to_date'] ?? '';
            $reason   = trim($_POST['reason'] ?? '');

            if (!$empId || !$typeId || !$fromDate || !$toDate) {
                throw new Exception('Employee, leave type, and dates are required.');
            }
            $diff = (strtotime($toDate) - strtotime($fromDate)) / (60 * 60 * 24) + 1;
            if ($diff <= 0) throw new Exception('End date must be on or after start date.');

            if ($appId) {
                // Edit existing (only pending allowed)
                $existing = Database::fetchOne(
                    "SELECT status FROM leave_applications WHERE id=? AND company_id=?",
                    [$appId, $companyId]
                );
                if (!$existing) throw new Exception('Leave application not found.');
                if ($existing['status'] !== 'pending') throw new Exception('Only pending applications can be edited.');

                Database::execute(
                    "UPDATE leave_applications SET employee_id=?, leave_type_id=?, from_date=?, to_date=?, days=?, reason=? WHERE id=? AND company_id=?",
                    [$empId, $typeId, $fromDate, $toDate, $diff, $reason, $appId, $companyId]
                );
                echo json_encode(['ok' => true, 'msg' => 'Leave application updated successfully.']);
            } else {
                Database::execute(
                    "INSERT INTO leave_applications (company_id, employee_id, leave_type_id, from_date, to_date, days, reason, status)
                     VALUES (?,?,?,?,?,?,?,'pending')",
                    [$companyId, $empId, $typeId, $fromDate, $toDate, $diff, $reason]
                );
                echo json_encode(['ok' => true, 'msg' => 'Leave application submitted successfully.']);
            }
        }

        // ── Update Leave Status ───────────────────────────────────────────────
        elseif ($action === 'update_status') {
            $id     = (int)($_POST['id'] ?? 0);
            $status = $_POST['status'] ?? '';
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

// ─── Data Loading ─────────────────────────────────────────────────────────────
$leaveTypes = Database::fetchAll("SELECT * FROM leave_types WHERE company_id=? ORDER BY name", [$companyId]);

// Auto-seed default leave types if empty
if (empty($leaveTypes)) {
    $defaultTypes = [
        ['Casual Leave',  'CL',  14, 1],
        ['Sick Leave',    'SL',  10, 1],
        ['Earned Leave',  'EL',  15, 1],
        ['Unpaid Leave',  'LWP',  0, 0],
    ];
    foreach ($defaultTypes as $dt) {
        Database::execute(
            "INSERT INTO leave_types (company_id, name, code, days_allowed, is_paid) VALUES (?,?,?,?,?)",
            [$companyId, $dt[0], $dt[1], $dt[2], $dt[3]]
        );
    }
    $leaveTypes = Database::fetchAll("SELECT * FROM leave_types WHERE company_id=? ORDER BY name", [$companyId]);
}

$employees = Database::fetchAll(
    "SELECT id, name, employee_code FROM employees WHERE company_id=? AND is_active=1 ORDER BY name",
    [$companyId]
);

$applications = Database::fetchAll("
    SELECT la.*, e.name AS employee_name, e.employee_code, lt.name AS leave_type_name, lt.code AS leave_type_code, lt.is_paid
    FROM leave_applications la
    JOIN employees e  ON e.id  = la.employee_id
    JOIN leave_types lt ON lt.id = la.leave_type_id
    WHERE la.company_id=?
    ORDER BY la.created_at DESC
", [$companyId]);

$stats = [
    'pending'  => (int)(Database::fetchOne("SELECT COUNT(*) AS c FROM leave_applications WHERE company_id=? AND status='pending'",  [$companyId])['c'] ?? 0),
    'approved' => (int)(Database::fetchOne("SELECT SUM(days) AS c FROM leave_applications WHERE company_id=? AND status='approved' AND MONTH(from_date)=MONTH(CURDATE())", [$companyId])['c'] ?? 0),
    'types'    => count($leaveTypes),
    'today'    => (int)(Database::fetchOne("SELECT COUNT(*) AS c FROM leave_applications WHERE company_id=? AND status='approved' AND CURDATE() BETWEEN from_date AND to_date", [$companyId])['c'] ?? 0),
];

// Pre-encode leave types for JS (safe JSON inside <script> tag — no HTML entity issues)
$leaveTypesJson = json_encode(array_column($leaveTypes, null, 'id'));

include BASE_PATH . 'templates/header.php';
?>

<div class="page-header">
    <h1><i class="fas fa-umbrella-beach me-2 text-primary"></i>Leave Management</h1>
    <div class="page-header-actions">
        <button class="btn btn-outline-primary btn-sm" onclick="openTypeModal(0)">
            <i class="fas fa-gear me-1"></i><span class="d-none d-sm-inline">Leave Types</span><span class="d-sm-none">Types</span>
        </button>
        <button class="btn btn-primary btn-sm" onclick="openAppModal()">
            <i class="fas fa-plus me-1"></i><span class="d-none d-sm-inline">Apply Leave</span><span class="d-sm-none">Apply</span>
        </button>
    </div>
</div>

<!-- KPI Strip -->
<div class="row g-3 mb-4">
    <div class="col-6 col-md-3">
        <div class="summary-card blue">
            <div class="label">Pending Applications</div>
            <div class="value text-warning"><?= $stats['pending'] ?></div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="summary-card green">
            <div class="label">Approved Days (This Month)</div>
            <div class="value"><?= $stats['approved'] ?> days</div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="summary-card" style="border-left:4px solid #0891b2">
            <div class="label">On Leave Today</div>
            <div class="value text-info"><?= $stats['today'] ?> staff</div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="summary-card">
            <div class="label">Leave Policies</div>
            <div class="value"><?= $stats['types'] ?> types</div>
        </div>
    </div>
</div>

<!-- Tabs -->
<ul class="nav nav-tabs mb-3" style="flex-wrap:nowrap;overflow-x:auto;-webkit-overflow-scrolling:touch">
    <li class="nav-item" style="white-space:nowrap">
        <a class="nav-link active" data-bs-toggle="tab" href="#tabApps">
            <i class="fas fa-list-check me-1"></i>Leave Applications
            <span class="badge bg-secondary ms-1"><?= count($applications) ?></span>
        </a>
    </li>
    <li class="nav-item" style="white-space:nowrap">
        <a class="nav-link" data-bs-toggle="tab" href="#tabTypes">
            <i class="fas fa-sliders me-1"></i>Leave Policies &amp; Types
            <span class="badge bg-secondary ms-1"><?= count($leaveTypes) ?></span>
        </a>
    </li>
</ul>

<div class="tab-content">

    <!-- ── Leave Applications Tab ── -->
    <div class="tab-pane fade show active" id="tabApps">
        <div class="card">
            <div class="card-body p-0">
                <div class="table-responsive-wrapper">
                    <table class="stmt-table">
                        <thead>
                            <tr>
                                <th>Code</th>
                                <th>Employee</th>
                                <th>Leave Type</th>
                                <th>From</th>
                                <th>To</th>
                                <th class="text-center">Days</th>
                                <th>Reason</th>
                                <th class="text-center">Status</th>
                                <th class="text-center no-print">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($applications)): ?>
                            <tr><td colspan="9" class="text-center text-muted py-4">
                                <i class="fas fa-inbox fa-2x mb-2 d-block text-light"></i>
                                No leave applications submitted yet.
                            </td></tr>
                            <?php else: ?>
                            <?php foreach ($applications as $app): ?>
                            <?php
                                $statusBadge = [
                                    'pending'   => 'bg-warning text-dark',
                                    'approved'  => 'bg-success',
                                    'rejected'  => 'bg-danger',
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
                                <td class="text-center no-print" style="white-space:nowrap">
                                    <?php if ($app['status'] === 'pending'): ?>
                                        <!-- Edit pending application -->
                                        <button class="btn btn-xs btn-outline-secondary"
                                                onclick='editApplication(<?= $app["id"] ?>, <?= htmlspecialchars(json_encode($app)) ?>)'
                                                title="Edit">
                                            <i class="fas fa-pencil"></i>
                                        </button>
                                        <!-- Approve -->
                                        <button class="btn btn-xs btn-outline-success ms-1"
                                                onclick="updateStatus(<?= $app['id'] ?>, 'approved')"
                                                title="Approve">
                                            <i class="fas fa-check"></i>
                                        </button>
                                        <!-- Reject -->
                                        <button class="btn btn-xs btn-outline-danger ms-1"
                                                onclick="updateStatus(<?= $app['id'] ?>, 'rejected')"
                                                title="Reject">
                                            <i class="fas fa-times"></i>
                                        </button>
                                        <!-- Cancel (pending) -->
                                        <button class="btn btn-xs btn-outline-secondary ms-1"
                                                onclick="updateStatus(<?= $app['id'] ?>, 'cancelled')"
                                                title="Cancel">
                                            <i class="fas fa-ban"></i>
                                        </button>
                                    <?php elseif ($app['status'] === 'approved'): ?>
                                        <!-- Revoke approval -->
                                        <button class="btn btn-xs btn-outline-secondary"
                                                onclick="updateStatus(<?= $app['id'] ?>, 'cancelled')"
                                                title="Revoke / Cancel">
                                            <i class="fas fa-ban"></i> Revoke
                                        </button>
                                    <?php else: ?>
                                        <span class="text-muted small">—</span>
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
    </div>

    <!-- ── Leave Types Tab ── -->
    <div class="tab-pane fade" id="tabTypes">
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
                <span class="fw-semibold"><i class="fas fa-sliders me-1 text-primary"></i>Leave Policies Configuration</span>
                <button class="btn btn-primary btn-sm" onclick="openTypeModal(0)">
                    <i class="fas fa-plus me-1"></i>New Leave Type
                </button>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive-wrapper">
                    <table class="stmt-table">
                        <thead>
                            <tr>
                                <th>Code</th>
                                <th>Leave Policy Name</th>
                                <th class="text-center">Annual Allowance</th>
                                <th class="text-center">Payment Type</th>
                                <th class="text-center no-print">Actions</th>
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
                                <td class="text-center no-print" style="white-space:nowrap">
                                    <!-- Edit button: pass id only; data fetched from JS map -->
                                    <button class="btn btn-xs btn-outline-primary"
                                            onclick="openTypeModal(<?= $lt['id'] ?>)"
                                            title="Edit">
                                        <i class="fas fa-edit"></i> Edit
                                    </button>
                                    <button class="btn btn-xs btn-outline-danger ms-1"
                                            onclick="deleteType(<?= $lt['id'] ?>, '<?= htmlspecialchars($lt['name'], ENT_QUOTES) ?>')"
                                            title="Delete">
                                        <i class="fas fa-trash"></i>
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
</div>

<!-- ─── Apply / Edit Leave Application Modal ──────────────────────────────── -->
<div class="modal fade" id="appModal" tabindex="-1" aria-labelledby="appModalLabel">
    <div class="modal-dialog modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="appModalLabel">Apply for Leave</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <form id="appForm">
                    <input type="hidden" name="action" value="save_application">
                    <input type="hidden" name="app_id" id="appId" value="0">

                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Employee <span class="text-danger">*</span></label>
                        <select name="employee_id" id="appEmployee" class="form-select form-select-sm" required>
                            <option value="">— Select Employee —</option>
                            <?php foreach ($employees as $e): ?>
                            <option value="<?= $e['id'] ?>"><?= htmlspecialchars($e['employee_code']) ?> — <?= htmlspecialchars($e['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Leave Type <span class="text-danger">*</span></label>
                        <select name="leave_type_id" id="appLeaveType" class="form-select form-select-sm" required>
                            <option value="">— Select Leave Type —</option>
                            <?php foreach ($leaveTypes as $lt): ?>
                            <option value="<?= $lt['id'] ?>"><?= htmlspecialchars($lt['name']) ?> (<?= $lt['code'] ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label class="form-label small fw-semibold">From Date <span class="text-danger">*</span></label>
                            <input type="date" name="from_date" id="appFromDate" class="form-control form-control-sm" required>
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-semibold">To Date <span class="text-danger">*</span></label>
                            <input type="date" name="to_date" id="appToDate" class="form-control form-control-sm" required>
                        </div>
                    </div>

                    <div class="mb-2">
                        <label class="form-label small fw-semibold">Reason / Remarks</label>
                        <textarea name="reason" id="appReason" class="form-control form-control-sm" rows="3" placeholder="Reason for leave..."></textarea>
                    </div>

                    <!-- Live day count preview -->
                    <div id="dayCountPreview" class="text-center text-muted small mt-2" style="display:none">
                        <span class="badge bg-primary fs-6" id="dayCountBadge">0 days</span>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary btn-sm" id="appSubmitBtn" onclick="submitApp()">
                    <i class="fas fa-paper-plane me-1"></i>Submit Application
                </button>
            </div>
        </div>
    </div>
</div>

<!-- ─── Leave Type Add / Edit Modal ──────────────────────────────────────── -->
<div class="modal fade" id="typeModal" tabindex="-1" aria-labelledby="typeModalTitle">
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
                        <label class="form-label small fw-semibold">Leave Type Name <span class="text-danger">*</span></label>
                        <input type="text" name="name" id="typeName" class="form-control form-control-sm"
                               placeholder="e.g. Casual Leave" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Short Code <span class="text-danger">*</span></label>
                        <input type="text" name="code" id="typeCode" class="form-control form-control-sm"
                               placeholder="e.g. CL" maxlength="10" required>
                        <div class="form-text">Uppercase abbreviation used in reports.</div>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label class="form-label small fw-semibold">Annual Allowed Days</label>
                            <input type="number" name="days_allowed" id="typeDays" class="form-control form-control-sm" value="14" min="0">
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-semibold">Payment Status</label>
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
                <button type="button" class="btn btn-primary btn-sm" onclick="saveType()">
                    <i class="fas fa-save me-1"></i>Save Policy
                </button>
            </div>
        </div>
    </div>
</div>

<script>
// ── Leave Type data map (populated server-side) ───────────────────────────
const leaveTypesMap = <?= $leaveTypesJson ?>;
const LEAVE_URL = '<?= BASE_URL ?>modules/hr/leaves/index.php';

// ── Modal helpers ─────────────────────────────────────────────────────────
function getAppModal()  { return bootstrap.Modal.getOrCreateInstance(document.getElementById('appModal'));  }
function getTypeModal() { return bootstrap.Modal.getOrCreateInstance(document.getElementById('typeModal')); }

// ── LEAVE APPLICATION MODAL ───────────────────────────────────────────────

function openAppModal() {
    document.getElementById('appForm').reset();
    document.getElementById('appId').value = 0;
    document.getElementById('appModalLabel').textContent = 'Apply for Leave';
    document.getElementById('appSubmitBtn').innerHTML = '<i class="fas fa-paper-plane me-1"></i>Submit Application';
    document.getElementById('dayCountPreview').style.display = 'none';
    getAppModal().show();
}

function editApplication(id, data) {
    document.getElementById('appId').value             = id;
    document.getElementById('appEmployee').value       = data.employee_id;
    document.getElementById('appLeaveType').value      = data.leave_type_id;
    document.getElementById('appFromDate').value       = data.from_date;
    document.getElementById('appToDate').value         = data.to_date;
    document.getElementById('appReason').value         = data.reason || '';
    document.getElementById('appModalLabel').textContent = 'Edit Leave Application';
    document.getElementById('appSubmitBtn').innerHTML  = '<i class="fas fa-save me-1"></i>Update Application';
    updateDayCount();
    getAppModal().show();
}

['appFromDate','appToDate'].forEach(function(id) {
    document.getElementById(id).addEventListener('change', updateDayCount);
});
function updateDayCount() {
    const from = document.getElementById('appFromDate').value;
    const to   = document.getElementById('appToDate').value;
    const preview = document.getElementById('dayCountPreview');
    const badge   = document.getElementById('dayCountBadge');
    if (from && to) {
        const days = Math.round((new Date(to) - new Date(from)) / 86400000) + 1;
        if (days > 0) {
            badge.textContent = days + (days === 1 ? ' day' : ' days');
            preview.style.display = 'block';
        } else {
            preview.style.display = 'none';
        }
    } else {
        preview.style.display = 'none';
    }
}

function submitApp() {
    const btn = document.getElementById('appSubmitBtn');
    btn.disabled = true;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i>Saving...';

    fetch(LEAVE_URL, {
        method: 'POST',
        body: new URLSearchParams(new FormData(document.getElementById('appForm')))
    })
    .then(r => r.json())
    .then(d => {
        showToast(d.msg, d.ok ? 'success' : 'danger');
        if (d.ok) { getAppModal().hide(); setTimeout(() => location.reload(), 700); }
    })
    .catch(() => showToast('Network error.', 'danger'))
    .finally(() => {
        btn.disabled = false;
        btn.innerHTML = '<i class="fas fa-paper-plane me-1"></i>Submit Application';
    });
}

// ── LEAVE TYPE MODAL ──────────────────────────────────────────────────────

function openTypeModal(id) {
    const data = id ? (leaveTypesMap[id] || null) : null;
    document.getElementById('typeId').value    = id || 0;
    document.getElementById('typeName').value  = data ? data.name          : '';
    document.getElementById('typeCode').value  = data ? data.code          : '';
    document.getElementById('typeDays').value  = data ? data.days_allowed  : 14;
    document.getElementById('typePaid').value  = data ? String(data.is_paid) : '1';
    document.getElementById('typeModalTitle').textContent = id ? 'Edit Leave Type' : 'New Leave Type';
    getTypeModal().show();
}

function saveType() {
    const name = document.getElementById('typeName').value.trim();
    const code = document.getElementById('typeCode').value.trim();
    if (!name || !code) { showToast('Leave name and code are required.', 'warning'); return; }

    fetch(LEAVE_URL, {
        method: 'POST',
        body: new URLSearchParams(new FormData(document.getElementById('typeForm')))
    })
    .then(r => r.json())
    .then(d => {
        showToast(d.msg, d.ok ? 'success' : 'danger');
        if (d.ok) { getTypeModal().hide(); setTimeout(() => location.reload(), 700); }
    })
    .catch(() => showToast('Network error.', 'danger'));
}

function deleteType(id, name) {
    if (!confirm('Delete leave type "' + name + '"?\nThis cannot be undone.')) return;
    fetch(LEAVE_URL, {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: new URLSearchParams({action: 'delete_type', id: id})
    })
    .then(r => r.json())
    .then(d => {
        showToast(d.msg, d.ok ? 'success' : 'danger');
        if (d.ok) setTimeout(() => location.reload(), 700);
    })
    .catch(() => showToast('Network error.', 'danger'));
}

// ── STATUS UPDATES ────────────────────────────────────────────────────────

function updateStatus(id, status) {
    const labels = { approved: 'approve', rejected: 'reject', cancelled: 'cancel' };
    if (!confirm('Are you sure you want to ' + (labels[status] || status) + ' this leave application?')) return;

    fetch(LEAVE_URL, {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: new URLSearchParams({action: 'update_status', id: id, status: status})
    })
    .then(r => r.json())
    .then(d => {
        showToast(d.msg, d.ok ? 'success' : 'danger');
        if (d.ok) setTimeout(() => location.reload(), 700);
    })
    .catch(() => showToast('Network error.', 'danger'));
}
</script>

<?php include BASE_PATH . 'templates/footer.php'; ?>
