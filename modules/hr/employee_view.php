<?php
/**
 * modules/hr/employee_view.php
 * Employee Profile — Full details, payroll summary, attendance summary
 */
require_once dirname(__DIR__, 2) . '/config/config.php';
require_once __DIR__ . '/Employee.php';
Auth::check();
$companyId = Auth::companyId();
$empId = (int)($_GET['id'] ?? 0);

$emp = Database::fetchOne(
    "SELECT e.*,
            d.name AS department_name,
            des.name AS designation_name,
            ss.name AS salary_structure_name,
            a.name AS account_name
     FROM employees e
     LEFT JOIN departments d   ON d.id   = e.department_id
     LEFT JOIN designations des ON des.id = e.designation_id
     LEFT JOIN salary_structures ss ON ss.id = e.salary_structure_id
     LEFT JOIN chart_of_accounts a ON a.id = e.account_id
     WHERE e.id=? AND e.company_id=?",
    [$empId, $companyId]
);

if (!$emp) { header('Location: ' . BASE_URL . 'modules/hr/employees/index.php'); exit; }

$pageTitle = 'Employee: ' . $emp['name'];

// Payroll history (last 6 runs)
$payrollRuns = Database::fetchAll(
    "SELECT pr.pay_month AS period_month, pr.pay_year AS period_year, pr.status,
            pd.gross_salary, pd.net_salary, pd.total_deductions
     FROM payroll_runs pr
     JOIN payroll_details pd ON pd.payroll_run_id = pr.id
     WHERE pd.employee_id=? AND pr.company_id=?
     ORDER BY pr.pay_year DESC, pr.pay_month DESC LIMIT 6",
    [$empId, $companyId]
);

// Attendance summary (current month)
$attMonth = Database::fetchOne(
    "SELECT COUNT(*) AS total_days,
            SUM(CASE WHEN status='present' THEN 1 ELSE 0 END) AS present,
            SUM(CASE WHEN status='absent' THEN 1 ELSE 0 END) AS absent,
            SUM(CASE WHEN status='half_day' THEN 0.5 ELSE 0 END) AS half_days,
            SUM(CASE WHEN status='leave' THEN 1 ELSE 0 END) AS on_leave
     FROM attendance WHERE employee_id=? AND MONTH(att_date)=MONTH(CURDATE()) AND YEAR(att_date)=YEAR(CURDATE())",
    [$empId]
) ?? [];

// Salary components
$salaryComponents = [];
if ($emp['salary_structure_id']) {
    $salaryComponents = Database::fetchAll(
        "SELECT sc.name, sc.type, ssc.calculation_type, ssc.value
         FROM salary_structure_components ssc
         JOIN salary_components sc ON sc.id = ssc.salary_component_id
         WHERE ssc.salary_structure_id=?
         ORDER BY sc.type, sc.name",
        [$emp['salary_structure_id']]
    );
}

$typeColors = ['full_time'=>'success','part_time'=>'info','contract'=>'warning text-dark','probation'=>'secondary'];
$tc = $typeColors[$emp['employment_type']] ?? 'secondary';

$months = ['','Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];

include BASE_PATH . 'templates/header.php';
?>

<div class="page-header no-print">
    <h1><i class="fas fa-user-tie me-2 text-primary"></i><?= htmlspecialchars($emp['name']) ?></h1>
    <div class="d-flex gap-2">
        <a href="<?= BASE_URL ?>modules/hr/employees/index.php" class="btn btn-outline-secondary btn-sm"><i class="fas fa-arrow-left me-1"></i>Back</a>
        <button onclick="window.print()" class="btn btn-outline-secondary btn-sm"><i class="fas fa-print"></i></button>
        <a href="<?= BASE_URL ?>modules/payroll/payslips.php?employee_id=<?= $empId ?>" class="btn btn-outline-info btn-sm">
            <i class="fas fa-file-lines me-1"></i>Payslips
        </a>
    </div>
</div>

<div class="row g-3">
    <!-- Left Column: Profile -->
    <div class="col-md-4">
        <!-- Profile Card -->
        <div class="card mb-3">
            <div class="card-body text-center py-4">
                <div style="width:80px;height:80px;background:linear-gradient(135deg,#667eea,#764ba2);border-radius:50%;display:flex;align-items:center;justify-content:center;margin:0 auto 12px;font-size:32px;color:white;font-weight:700;">
                    <?= strtoupper(substr($emp['name'],0,1)) ?>
                </div>
                <h5 class="fw-bold mb-1"><?= htmlspecialchars($emp['name']) ?></h5>
                <div class="text-muted small mb-2"><?= htmlspecialchars($emp['designation_name'] ?? '—') ?></div>
                <div class="mb-2">
                    <span class="badge bg-<?= $tc ?>"><?= ucfirst(str_replace('_',' ',$emp['employment_type'])) ?></span>
                    <span class="badge bg-<?= $emp['is_active'] ? 'success' : 'secondary' ?> ms-1"><?= $emp['is_active'] ? 'Active' : 'Inactive' ?></span>
                </div>
                <div class="text-muted small"><code><?= htmlspecialchars($emp['employee_code']) ?></code></div>
            </div>
        </div>

        <!-- Personal Info -->
        <div class="card mb-3">
            <div class="card-header"><strong>Personal Info</strong></div>
            <div class="card-body p-0">
                <table class="table table-sm mb-0 small">
                    <tr><th style="width:40%" class="ps-3">Department</th><td><?= htmlspecialchars($emp['department_name'] ?? '—') ?></td></tr>
                    <tr><th class="ps-3">Gender</th><td><?= ucfirst($emp['gender'] ?? '—') ?></td></tr>
                    <tr><th class="ps-3">DOB</th><td><?= $emp['dob'] ? date('d M Y', strtotime($emp['dob'])) : '—' ?></td></tr>
                    <tr><th class="ps-3">Marital Status</th><td><?= ucfirst($emp['marital_status'] ?? '—') ?></td></tr>
                    <tr><th class="ps-3">Father Name</th><td><?= htmlspecialchars($emp['father_name'] ?? '—') ?></td></tr>
                    <tr><th class="ps-3">Phone</th><td><?= htmlspecialchars($emp['phone'] ?? '—') ?></td></tr>
                    <tr><th class="ps-3">Email</th><td><?= htmlspecialchars($emp['email'] ?? '—') ?></td></tr>
                    <tr><th class="ps-3">Join Date</th><td><?= date('d M Y', strtotime($emp['join_date'])) ?></td></tr>
                    <?php if ($emp['leave_date']): ?>
                    <tr><th class="ps-3">Left On</th><td class="text-danger"><?= date('d M Y', strtotime($emp['leave_date'])) ?></td></tr>
                    <?php endif; ?>
                    <tr><th class="ps-3">Address</th><td><?= htmlspecialchars(substr($emp['address'] ?? '—', 0, 60)) ?></td></tr>
                </table>
            </div>
        </div>

        <!-- Statutory / Banking -->
        <div class="card">
            <div class="card-header"><strong>Statutory & Banking</strong></div>
            <div class="card-body p-0">
                <table class="table table-sm mb-0 small">
                    <tr><th style="width:40%" class="ps-3">PAN</th><td><?= htmlspecialchars($emp['pan'] ?? '—') ?></td></tr>
                    <tr><th class="ps-3">Aadhaar</th><td><?= $emp['aadhaar'] ? '****' . substr($emp['aadhaar'],-4) : '—' ?></td></tr>
                    <tr><th class="ps-3">PF No.</th><td><?= htmlspecialchars($emp['pf_number'] ?? '—') ?></td></tr>
                    <tr><th class="ps-3">ESI No.</th><td><?= htmlspecialchars($emp['esi_number'] ?? '—') ?></td></tr>
                    <tr><th class="ps-3">UAN</th><td><?= htmlspecialchars($emp['uan'] ?? '—') ?></td></tr>
                    <tr><th class="ps-3">Bank</th><td><?= htmlspecialchars($emp['bank_name'] ?? '—') ?></td></tr>
                    <tr><th class="ps-3">Account No.</th><td><?= $emp['bank_account_no'] ? '****' . substr($emp['bank_account_no'],-4) : '—' ?></td></tr>
                    <tr><th class="ps-3">IFSC</th><td><?= htmlspecialchars($emp['bank_ifsc'] ?? '—') ?></td></tr>
                </table>
            </div>
        </div>
    </div>

    <!-- Right Column: Payroll & Attendance -->
    <div class="col-md-8">

        <!-- Attendance This Month -->
        <div class="row g-3 mb-3">
            <?php
            $attFields = [
                ['present',  'Present Days',   'success'],
                ['absent',   'Absent Days',    'danger'],
                ['on_leave', 'On Leave',       'warning'],
                ['half_days','Half Days',      'info'],
            ];
            foreach ($attFields as [$key, $label, $color]):
            ?>
            <div class="col-md-3">
                <div class="summary-card <?= $color ?>">
                    <div class="label"><?= $label ?></div>
                    <div class="value"><?= number_format((float)($attMonth[$key]??0),1) ?></div>
                    <div class="text-muted small">This Month</div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>

        <!-- Salary Structure -->
        <?php if (!empty($salaryComponents)): ?>
        <div class="card mb-3">
            <div class="card-header d-flex justify-content-between">
                <strong>Salary Structure: <?= htmlspecialchars($emp['salary_structure_name'] ?? '') ?></strong>
            </div>
            <div class="table-responsive">
                <table class="stmt-table">
                    <thead>
                        <tr><th>Component</th><th>Type</th><th>Basis</th><th class="text-end">Amount / Rate</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($salaryComponents as $comp): ?>
                        <tr>
                            <td><?= htmlspecialchars($comp['name']) ?></td>
                            <td>
                                <span class="badge bg-<?= $comp['type']==='earning'?'success':'danger' ?>">
                                    <?= ucfirst($comp['type']) ?>
                                </span>
                            </td>
                            <td class="text-muted small"><?= ucfirst($comp['calculation_type'] ?? '') ?></td>
                            <td class="text-end fw-semibold"><?= $comp['value'] ?>
                                <?= $comp['calculation_type']==='percentage' ? '%' : '' ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php endif; ?>

        <!-- Payroll History -->
        <div class="card">
            <div class="card-header"><strong>Recent Payroll History</strong></div>
            <?php if (empty($payrollRuns)): ?>
            <div class="card-body text-muted small"><i class="fas fa-info-circle me-1"></i>No payroll processed yet.</div>
            <?php else: ?>
            <div class="table-responsive">
                <table class="stmt-table">
                    <thead>
                        <tr><th>Period</th><th>Status</th><th class="text-end">Gross</th><th class="text-end">Deductions</th><th class="text-end">Net Pay</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($payrollRuns as $run): ?>
                        <tr>
                            <td class="fw-semibold"><?= $months[(int)$run['period_month']] ?> <?= $run['period_year'] ?></td>
                            <td><span class="badge bg-<?= $run['status']==='paid'?'success':'info' ?>"><?= ucfirst($run['status']) ?></span></td>
                            <td class="text-end"><?= Currency::format((float)$run['gross_salary'], $companyId) ?></td>
                            <td class="text-end text-danger"><?= Currency::format((float)$run['total_deductions'], $companyId) ?></td>
                            <td class="text-end fw-bold text-success"><?= Currency::format((float)$run['net_salary'], $companyId) ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>
        </div>

    </div>
</div>

<?php include BASE_PATH . 'templates/footer.php'; ?>
