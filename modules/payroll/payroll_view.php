<?php
/**
 * modules/payroll/payroll_view.php — Payroll Run Detail View
 */
require_once '../../config/config.php';
require_once 'Payroll.php';

Auth::check();
$companyId = Auth::companyId();

$runId = (int)($_GET['id'] ?? 0);
$run   = Database::fetchOne(
    'SELECT * FROM payroll_runs WHERE id=? AND company_id=?', [$runId, $companyId]
);
if (!$run) { header('Location: payroll_run.php'); exit; }

$period    = date('F Y', mktime(0,0,0,$run['pay_month'],1,$run['pay_year']));
$pageTitle = "Payroll — $period";
$company   = Company::getCurrent();

// Employee details
$details = Database::fetchAll(
    'SELECT pd.*,
            e.employee_code, e.name AS employee_name, e.pan,
            e.bank_name, e.bank_account_no, e.bank_ifsc,
            d.name  AS department_name,
            dg.name AS designation_name
     FROM payroll_details pd
     JOIN employees e ON e.id = pd.employee_id
     LEFT JOIN departments d  ON d.id  = e.department_id
     LEFT JOIN designations dg ON dg.id = e.designation_id
     WHERE pd.payroll_run_id=?
     ORDER BY e.name ASC',
    [$runId]
);

// Get component details for each payroll detail
$compDetailsMap = [];
if (!empty($details)) {
    $pdIds       = array_column($details, 'id');
    $placeholder = implode(',', array_fill(0, count($pdIds), '?'));
    $compDetails = Database::fetchAll(
        "SELECT pcd.*, sc.name, sc.code, sc.component_type
         FROM payroll_component_details pcd
         JOIN salary_components sc ON sc.id=pcd.component_id
         WHERE pcd.payroll_detail_id IN ($placeholder)
         ORDER BY sc.component_type, sc.code",
        $pdIds
    );
    foreach ($compDetails as $cd) {
        $compDetailsMap[$cd['payroll_detail_id']][] = $cd;
    }
}

$statusColors = ['draft'=>'secondary','processed'=>'warning','approved'=>'success','paid'=>'primary'];
$filterDept   = (int)($_GET['dept'] ?? 0);

include '../../templates/header.php';
?>

<!-- Header -->
<div class="d-flex justify-content-between align-items-center mb-3 no-print">
    <div class="d-flex gap-2 align-items-center">
        <a href="payroll_run.php" class="btn btn-outline-secondary btn-sm">
            <i class="fas fa-arrow-left"></i> Back
        </a>
        <div>
            <h5 class="mb-0">Payroll — <?= $period ?></h5>
            <small class="text-muted">
                <?= date('d M Y', strtotime($run['from_date'])) ?> to
                <?= date('d M Y', strtotime($run['to_date'])) ?>
            </small>
        </div>
        <span class="badge bg-<?= $statusColors[$run['status']] ?? 'secondary' ?> fs-6">
            <?= ucfirst($run['status']) ?>
        </span>
    </div>
    <div class="d-flex gap-2">
        <button class="btn btn-outline-primary btn-sm" onclick="window.print()">
            <i class="fas fa-print"></i> Print Summary
        </button>
        <a href="payroll_export.php?id=<?= $runId ?>"
           class="btn btn-outline-success btn-sm">
            <i class="fas fa-file-csv"></i> Export CSV
        </a>
    </div>
</div>

<!-- Summary KPIs -->
<div class="row g-3 mb-3">
    <div class="col-md-2">
        <div class="summary-card blue">
            <div class="label">Employees</div>
            <div class="value"><?= count($details) ?></div>
        </div>
    </div>
    <div class="col-md-2">
        <div class="summary-card green">
            <div class="label">Gross Salary</div>
            <div class="value" style="font-size:16px"><?= Currency::format($run['total_gross'], $companyId) ?></div>
        </div>
    </div>
    <div class="col-md-2">
        <div class="summary-card red">
            <div class="label">Total Deductions</div>
            <div class="value" style="font-size:16px"><?= Currency::format($run['total_deductions'], $companyId) ?></div>
        </div>
    </div>
    <div class="col-md-2">
        <div class="summary-card">
            <div class="label">Net Payable</div>
            <div class="value" style="font-size:16px"><?= Currency::format($run['total_net'], $companyId) ?></div>
        </div>
    </div>
    <div class="col-md-2">
        <div class="summary-card" style="border-left:4px solid #7C3AED">
            <div class="label">PF (Employee)</div>
            <div class="value" style="font-size:16px">
                <?= Currency::format(array_sum(array_column($details,'pf_employee')), $companyId) ?>
            </div>
        </div>
    </div>
    <div class="col-md-2">
        <div class="summary-card" style="border-left:4px solid #0891B2">
            <div class="label">ESI (Employee)</div>
            <div class="value" style="font-size:16px">
                <?= Currency::format(array_sum(array_column($details,'esi_employee')), $companyId) ?>
            </div>
        </div>
    </div>
</div>

<!-- PRINT HEADER -->
<div class="print-header text-center mb-3">
    <h4><?= htmlspecialchars($company['name'] ?? APP_NAME) ?></h4>
    <h5>Salary Register — <?= $period ?></h5>
    <small><?= date('d M Y',strtotime($run['from_date'])) ?> to <?= date('d M Y',strtotime($run['to_date'])) ?></small>
</div>

<!-- Employee-wise Table -->
<div class="card mb-3">
    <div class="card-header d-flex justify-content-between align-items-center">
        <strong>Employee Salary Details</strong>
        <small class="text-muted"><?= count($details) ?> employees</small>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
        <table class="stmt-table">
            <thead>
                <tr>
                    <th style="width:35px">#</th>
                    <th style="width:90px">Code</th>
                    <th>Name</th>
                    <th style="width:110px">Department</th>
                    <th style="width:70px" class="text-center">Days</th>
                    <th style="width:70px" class="text-center">Present</th>
                    <th style="width:70px" class="text-center">LOP</th>
                    <th style="width:100px" class="text-end">Gross</th>
                    <th style="width:70px" class="text-end">PF</th>
                    <th style="width:70px" class="text-end">ESI</th>
                    <th style="width:70px" class="text-end">TDS</th>
                    <th style="width:80px" class="text-end">Total Ded.</th>
                    <th style="width:100px" class="text-end fw-bold">Net Pay</th>
                    <th style="width:60px" class="text-center no-print">Slip</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($details as $i => $det): ?>
            <tr>
                <td class="text-muted small"><?= $i+1 ?></td>
                <td><code><?= htmlspecialchars($det['employee_code']) ?></code></td>
                <td>
                    <div class="fw-medium"><?= htmlspecialchars($det['employee_name']) ?></div>
                    <small class="text-muted"><?= htmlspecialchars($det['designation_name'] ?? '') ?></small>
                </td>
                <td class="text-muted small"><?= htmlspecialchars($det['department_name'] ?? '—') ?></td>
                <td class="text-center"><?= (int)$det['working_days'] ?></td>
                <td class="text-center text-success"><?= number_format($det['present_days'],1) ?></td>
                <td class="text-center <?= $det['loss_of_pay_days'] > 0 ? 'text-danger' : 'text-muted' ?>">
                    <?= $det['loss_of_pay_days'] > 0 ? number_format($det['loss_of_pay_days'],1) : '—' ?>
                </td>
                <td class="text-end"><?= Currency::format($det['gross_salary'], $companyId) ?></td>
                <td class="text-end text-muted small"><?= $det['pf_employee'] > 0 ? Currency::format($det['pf_employee'], $companyId) : '—' ?></td>
                <td class="text-end text-muted small"><?= $det['esi_employee'] > 0 ? Currency::format($det['esi_employee'], $companyId) : '—' ?></td>
                <td class="text-end text-muted small"><?= $det['tds_amount'] > 0 ? Currency::format($det['tds_amount'], $companyId) : '—' ?></td>
                <td class="text-end text-danger"><?= Currency::format($det['total_deductions'], $companyId) ?></td>
                <td class="text-end fw-bold text-success"><?= Currency::format($det['net_salary'], $companyId) ?></td>
                <td class="text-center no-print">
                    <a href="payslip.php?detail_id=<?= $det['id'] ?>"
                       class="btn btn-xs btn-outline-primary" target="_blank" title="View Payslip">
                        <i class="fas fa-file-alt"></i>
                    </a>
                </td>
            </tr>
            <?php endforeach; ?>
            </tbody>
            <tfoot>
                <tr class="table-dark fw-bold">
                    <td colspan="7" class="text-end">TOTALS</td>
                    <td class="text-end"><?= Currency::format($run['total_gross'], $companyId) ?></td>
                    <td class="text-end"><?= Currency::format(array_sum(array_column($details,'pf_employee')), $companyId) ?></td>
                    <td class="text-end"><?= Currency::format(array_sum(array_column($details,'esi_employee')), $companyId) ?></td>
                    <td class="text-end"><?= Currency::format(array_sum(array_column($details,'tds_amount')), $companyId) ?></td>
                    <td class="text-end"><?= Currency::format($run['total_deductions'], $companyId) ?></td>
                    <td class="text-end"><?= Currency::format($run['total_net'], $companyId) ?></td>
                    <td class="no-print"></td>
                </tr>
            </tfoot>
        </table>
        </div>
    </div>
</div>

<!-- Statutory Summary -->
<div class="row g-3 mb-3">
    <div class="col-md-6">
        <div class="card">
            <div class="card-header"><strong>PF Summary</strong></div>
            <div class="card-body p-0">
                <table class="stmt-table">
                    <tbody>
                        <tr><td>Employee PF (12% of Basic)</td>
                            <td class="text-end fw-medium"><?= Currency::format(array_sum(array_column($details,'pf_employee')), $companyId) ?></td></tr>
                        <tr><td>Employer PF (12% of Basic)</td>
                            <td class="text-end fw-medium"><?= Currency::format(array_sum(array_column($details,'pf_employer')), $companyId) ?></td></tr>
                        <tr class="table-light fw-bold"><td>Total PF Liability</td>
                            <td class="text-end">
                                <?= Currency::format(
                                    array_sum(array_column($details,'pf_employee')) +
                                    array_sum(array_column($details,'pf_employer')),
                                    $companyId
                                ) ?>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <div class="col-md-6">
        <div class="card">
            <div class="card-header"><strong>ESI Summary</strong></div>
            <div class="card-body p-0">
                <table class="stmt-table">
                    <tbody>
                        <tr><td>Employee ESI (0.75% of Gross)</td>
                            <td class="text-end fw-medium"><?= Currency::format(array_sum(array_column($details,'esi_employee')), $companyId) ?></td></tr>
                        <tr><td>Employer ESI (3.25% of Gross)</td>
                            <td class="text-end fw-medium"><?= Currency::format(array_sum(array_column($details,'esi_employer')), $companyId) ?></td></tr>
                        <tr class="table-light fw-bold"><td>Total ESI Liability</td>
                            <td class="text-end">
                                <?= Currency::format(
                                    array_sum(array_column($details,'esi_employee')) +
                                    array_sum(array_column($details,'esi_employer')),
                                    $companyId
                                ) ?>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Bank Transfer List -->
<div class="card no-print">
    <div class="card-header"><strong>Bank Transfer List</strong></div>
    <div class="card-body p-0">
        <table class="stmt-table">
            <thead>
                <tr>
                    <th>Employee</th><th>Bank Name</th><th>Account No</th>
                    <th>IFSC</th><th class="text-end">Net Amount</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($details as $det): ?>
            <tr>
                <td>
                    <div class="fw-medium"><?= htmlspecialchars($det['employee_name']) ?></div>
                    <small class="text-muted"><?= htmlspecialchars($det['employee_code']) ?></small>
                </td>
                <td><?= htmlspecialchars($det['bank_name'] ?? '—') ?></td>
                <td><code><?= htmlspecialchars($det['bank_account_no'] ?? '—') ?></code></td>
                <td class="text-muted small"><?= htmlspecialchars($det['bank_ifsc'] ?? '—') ?></td>
                <td class="text-end fw-bold text-success"><?= Currency::format($det['net_salary'], $companyId) ?></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
            <tfoot>
                <tr class="table-dark fw-bold">
                    <td colspan="4" class="text-end">Total Transfer</td>
                    <td class="text-end text-success"><?= Currency::format($run['total_net'], $companyId) ?></td>
                </tr>
            </tfoot>
        </table>
    </div>
</div>

<style>
@media print {
    .no-print{display:none!important}
    .print-header{display:block!important}
    .card{border:1px solid #999!important;box-shadow:none!important;margin-bottom:10px!important}
    .stmt-table th{background:#333!important;-webkit-print-color-adjust:exact;print-color-adjust:exact}
    body{font-size:10px}
}
@media screen{.print-header{display:none}}
</style>

<?php include '../../templates/footer.php'; ?>
