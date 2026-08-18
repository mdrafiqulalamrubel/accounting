<?php
/**
 * modules/payroll/payroll_run.php — Payroll Run Management
 */
require_once dirname(__DIR__, 2) . '/config/config.php';
require_once __DIR__ . '/Payroll.php';

Auth::check();
$companyId = Auth::companyId();
$pageTitle = 'Payroll Run';

// AJAX
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    $action = $_POST['action'] ?? '';

    if ($action === 'create') {
        try {
            $id = Payroll::createRun($_POST, $companyId);
            echo json_encode(['ok' => true, 'id' => $id, 'msg' => 'Payroll run created.']);
        } catch (Exception $e) {
            echo json_encode(['ok' => false, 'msg' => $e->getMessage()]);
        }
        exit;
    }
    if ($action === 'process') {
        try {
            $result = Payroll::processRun((int)$_POST['id'], $companyId);
            echo json_encode([
                'ok'  => true,
                'msg' => "Processed {$result['processed']} employees. Gross: " .
                         number_format($result['total_gross'], 2) .
                         " | Net: " . number_format($result['total_net'], 2),
            ]);
        } catch (Exception $e) {
            echo json_encode(['ok' => false, 'msg' => $e->getMessage()]);
        }
        exit;
    }
    if ($action === 'approve') {
        try {
            Payroll::approveRun((int)$_POST['id'], $companyId);
            echo json_encode(['ok' => true, 'msg' => 'Payroll approved and journal posted.']);
        } catch (Exception $e) {
            echo json_encode(['ok' => false, 'msg' => $e->getMessage()]);
        }
        exit;
    }
    if ($action === 'mark_paid') {
        try {
            Payroll::markPaid((int)$_POST['id'], $companyId);
            echo json_encode(['ok' => true, 'msg' => 'Payroll marked as paid.']);
        } catch (Exception $e) {
            echo json_encode(['ok' => false, 'msg' => $e->getMessage()]);
        }
        exit;
    }

    echo json_encode(['ok' => false, 'msg' => 'Unknown action.']); exit;
}

// Fetch all runs
$runs = Database::fetchAll(
    'SELECT pr.*,
            COUNT(pd.id) AS employee_count
     FROM payroll_runs pr
     LEFT JOIN payroll_details pd ON pd.payroll_run_id = pr.id
     WHERE pr.company_id=?
     GROUP BY pr.id
     ORDER BY pr.pay_year DESC, pr.pay_month DESC',
    [$companyId]
);

$statusColors = [
    'draft'     => 'secondary',
    'processed' => 'warning',
    'approved'  => 'success',
    'paid'      => 'primary',
];

include BASE_PATH . 'templates/header.php';
?>

<div class="page-header">
    <h1><i class="fas fa-money-bill-wave me-2 text-success"></i>Payroll Runs</h1>
    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#runModal">
        <i class="fas fa-plus"></i> New Payroll Run
    </button>
</div>

<!-- Payroll Run List -->
<div class="card">
    <div class="card-body p-0">
        <table class="stmt-table">
            <thead>
                <tr>
                    <th style="width:140px">Period</th>
                    <th style="width:130px">Date Range</th>
                    <th style="width:90px" class="text-center">Employees</th>
                    <th style="width:130px" class="text-end">Gross Salary</th>
                    <th style="width:130px" class="text-end">Deductions</th>
                    <th style="width:130px" class="text-end">Net Salary</th>
                    <th style="width:100px" class="text-center">Status</th>
                    <th style="width:200px" class="text-center">Actions</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($runs)): ?>
            <tr>
                <td colspan="8" class="text-center py-4 text-muted">
                    No payroll runs yet. Create one to get started.
                </td>
            </tr>
            <?php else: ?>
            <?php foreach ($runs as $run): ?>
            <tr>
                <td class="fw-medium">
                    <?= date('F Y', mktime(0,0,0,$run['pay_month'],1,$run['pay_year'])) ?>
                </td>
                <td class="text-muted small">
                    <?= date('d M', strtotime($run['from_date'])) ?> —
                    <?= date('d M Y', strtotime($run['to_date'])) ?>
                </td>
                <td class="text-center"><?= $run['employee_count'] ?></td>
                <td class="text-end"><?= $run['total_gross'] ? Currency::format($run['total_gross'], $companyId) : '—' ?></td>
                <td class="text-end text-danger"><?= $run['total_deductions'] ? Currency::format($run['total_deductions'], $companyId) : '—' ?></td>
                <td class="text-end fw-bold text-success"><?= $run['total_net'] ? Currency::format($run['total_net'], $companyId) : '—' ?></td>
                <td class="text-center">
                    <span class="badge bg-<?= $statusColors[$run['status']] ?? 'secondary' ?>">
                        <?= ucfirst($run['status']) ?>
                    </span>
                </td>
                <td class="text-center">
                    <div class="btn-group btn-group-sm">
                        <a href="payroll_view.php?id=<?= $run['id'] ?>"
                           class="btn btn-outline-info btn-xs" title="View Details">
                            <i class="fas fa-eye"></i>
                        </a>
                        <?php if ($run['status'] === 'draft' || $run['status'] === 'processed'): ?>
                        <button class="btn btn-outline-warning btn-xs"
                                onclick="confirmAction('payroll_run.php',
                                {action:'process',id:<?= $run['id'] ?>},
                                'Process payroll for all employees?',
                                ()=>location.reload())"
                                title="Process">
                            <i class="fas fa-play"></i> Process
                        </button>
                        <?php endif; ?>
                        <?php if ($run['status'] === 'processed'): ?>
                        <button class="btn btn-outline-success btn-xs"
                                onclick="confirmAction('payroll_run.php',
                                {action:'approve',id:<?= $run['id'] ?>},
                                'Approve payroll and post journal entries?',
                                ()=>location.reload())"
                                title="Approve">
                            <i class="fas fa-check"></i> Approve
                        </button>
                        <?php endif; ?>
                        <?php if ($run['status'] === 'approved'): ?>
                        <button class="btn btn-outline-primary btn-xs"
                                onclick="confirmAction('payroll_run.php',
                                {action:'mark_paid',id:<?= $run['id'] ?>},
                                'Mark this payroll as paid?',
                                ()=>location.reload())"
                                title="Mark Paid">
                            <i class="fas fa-money-bill"></i> Paid
                        </button>
                        <?php endif; ?>
                    </div>
                </td>
            </tr>
            <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Payroll Run Status Help -->
<div class="card mt-3">
    <div class="card-body py-2">
        <div class="row g-3 text-center">
            <div class="col-md-3">
                <span class="badge bg-secondary me-1">Draft</span>
                <small class="text-muted">Run created, not yet computed</small>
            </div>
            <div class="col-md-3">
                <span class="badge bg-warning text-dark me-1">Processed</span>
                <small class="text-muted">Salary computed, pending approval</small>
            </div>
            <div class="col-md-3">
                <span class="badge bg-success me-1">Approved</span>
                <small class="text-muted">Journal entries posted to accounts</small>
            </div>
            <div class="col-md-3">
                <span class="badge bg-primary me-1">Paid</span>
                <small class="text-muted">Disbursed to employees</small>
            </div>
        </div>
    </div>
</div>

<!-- Create Run Modal -->
<div class="modal fade" id="runModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">New Payroll Run</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label small">Month <span class="text-danger">*</span></label>
                        <select id="runMonth" class="form-select form-select-sm" onchange="updateDateRange()">
                            <?php for ($m = 1; $m <= 12; $m++): ?>
                            <option value="<?= $m ?>" <?= $m == date('n') ? 'selected' : '' ?>>
                                <?= date('F', mktime(0,0,0,$m,1,2024)) ?>
                            </option>
                            <?php endfor; ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small">Year <span class="text-danger">*</span></label>
                        <input type="number" id="runYear" class="form-control form-control-sm"
                               value="<?= date('Y') ?>" min="2020" max="2099"
                               oninput="updateDateRange()">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small">From Date</label>
                        <input type="date" id="runFrom" class="form-control form-control-sm">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small">To Date</label>
                        <input type="date" id="runTo" class="form-control form-control-sm">
                    </div>
                </div>
                <div class="alert alert-info mt-3 py-2 small mb-0">
                    <i class="fas fa-info-circle me-1"></i>
                    After creating, click <strong>Process</strong> to compute salaries for all active employees
                    with a salary structure assigned.
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-primary btn-sm" onclick="createRun()">
                    <i class="fas fa-plus"></i> Create Run
                </button>
                <button class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
            </div>
        </div>
    </div>
</div>

<script>
function updateDateRange() {
    const m = parseInt(document.getElementById('runMonth').value);
    const y = parseInt(document.getElementById('runYear').value);
    if (!m || !y) return;
    const pad = n => String(n).padStart(2,'0');
    const lastDay = new Date(y, m, 0).getDate();
    document.getElementById('runFrom').value = `${y}-${pad(m)}-01`;
    document.getElementById('runTo').value   = `${y}-${pad(m)}-${lastDay}`;
}
updateDateRange();

function createRun() {
    fetch('payroll_run.php', {
        method:'POST', headers:{'Content-Type':'application/x-www-form-urlencoded'},
        body: new URLSearchParams({
            action:     'create',
            pay_month:  document.getElementById('runMonth').value,
            pay_year:   document.getElementById('runYear').value,
            from_date:  document.getElementById('runFrom').value,
            to_date:    document.getElementById('runTo').value,
        })
    }).then(r=>r.json()).then(res => {
        showToast(res.msg, res.ok?'success':'danger');
        if (res.ok) {
            bootstrap.Modal.getInstance(document.getElementById('runModal')).hide();
            setTimeout(() => location.reload(), 700);
        }
    });
}
</script>

<?php include BASE_PATH . 'templates/footer.php'; ?>
