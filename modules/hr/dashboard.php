<?php
/**
 * modules/hr/dashboard.php — HR & Payroll Dashboard
 */
require_once dirname(__DIR__, 2) . '/config/config.php';
require_once __DIR__ . '/Employee.php';

Auth::check();
$companyId = Auth::companyId();
$pageTitle = 'HR Dashboard';

$stats    = Employee::getDashboardStats($companyId);
$month    = (int)date('n');
$year     = (int)date('Y');
$mStart   = date('Y-m-01');
$mEnd     = date('Y-m-t');

// Department headcount
$deptStats = Database::fetchAll(
    'SELECT d.name, COUNT(e.id) AS count
     FROM departments d
     LEFT JOIN employees e ON e.department_id=d.id AND e.company_id=d.company_id AND e.is_active=1
     WHERE d.company_id=?
     GROUP BY d.id ORDER BY count DESC LIMIT 8',
    [$companyId]
);

// Latest payroll run
$latestRun = Database::fetchOne(
    'SELECT * FROM payroll_runs WHERE company_id=? ORDER BY pay_year DESC, pay_month DESC LIMIT 1',
    [$companyId]
);

// Current month attendance summary
$attSummary = Database::fetchOne(
    "SELECT
        COUNT(DISTINCT CASE WHEN status='present' THEN employee_id END) AS present_today,
        COUNT(DISTINCT CASE WHEN status='absent'  THEN employee_id END) AS absent_today,
        COUNT(DISTINCT CASE WHEN status='leave'   THEN employee_id END) AS on_leave_today
     FROM attendance
     WHERE company_id=? AND att_date=CURDATE()",
    [$companyId]
);

// Upcoming birthdays (next 30 days)
$birthdays = Database::fetchAll(
    "SELECT name, employee_code, dob,
            DATE_FORMAT(CONCAT(YEAR(CURDATE()), DATE_FORMAT(dob,'-%m-%d')),'%d %b') AS bday_this_year
     FROM employees
     WHERE company_id=? AND is_active=1 AND dob IS NOT NULL
       AND DATE_FORMAT(dob,'%m-%d') BETWEEN
           DATE_FORMAT(CURDATE(),'%m-%d') AND
           DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL 30 DAY),'%m-%d')
     ORDER BY DATE_FORMAT(dob,'%m-%d')
     LIMIT 8",
    [$companyId]
);

// Work anniversaries (joined same month)
$anniversaries = Database::fetchAll(
    "SELECT name, employee_code, join_date,
            TIMESTAMPDIFF(YEAR, join_date, CURDATE()) AS years
     FROM employees
     WHERE company_id=? AND is_active=1 AND join_date IS NOT NULL
       AND MONTH(join_date)=MONTH(CURDATE())
       AND YEAR(join_date) < YEAR(CURDATE())
     ORDER BY DAY(join_date)
     LIMIT 6",
    [$companyId]
);

// Employment type breakdown
$empTypeStats = Database::fetchAll(
    "SELECT employment_type, COUNT(*) AS count
     FROM employees WHERE company_id=? AND is_active=1
     GROUP BY employment_type ORDER BY count DESC",
    [$companyId]
);

// Recent joiners
$recentJoiners = Database::fetchAll(
    'SELECT e.name, e.employee_code, e.join_date, d.name AS dept
     FROM employees e
     LEFT JOIN departments d ON d.id=e.department_id
     WHERE e.company_id=? AND e.join_date >= DATE_SUB(CURDATE(), INTERVAL 60 DAY)
     ORDER BY e.join_date DESC LIMIT 6',
    [$companyId]
);

include BASE_PATH . 'templates/header.php';
?>

<div class="page-header">
    <h1><i class="fas fa-users-gear me-2 text-primary"></i>HR Dashboard</h1>
    <div class="d-flex gap-2">
        <a href="<?= BASE_URL ?>modules/hr/employees/index.php" class="btn btn-outline-primary btn-sm">
            <i class="fas fa-users"></i> Employees
        </a>
        <a href="../attendance_mgmt/attendance.php" class="btn btn-outline-success btn-sm">
            <i class="fas fa-calendar-check"></i> Attendance
        </a>
        <a href="../payroll/payroll_run.php" class="btn btn-outline-warning btn-sm">
            <i class="fas fa-money-bill-wave"></i> Payroll
        </a>
    </div>
</div>

<!-- KPI Strip -->
<div class="row g-3 mb-4">
    <div class="col-md-2">
        <div class="summary-card blue">
            <div class="label">Total Employees</div>
            <div class="value"><?= $stats['total'] ?></div>
            <a href="<?= BASE_URL ?>modules/hr/employees/index.php" class="small text-muted">View all →</a>
        </div>
    </div>
    <div class="col-md-2">
        <div class="summary-card green">
            <div class="label">Present Today</div>
            <div class="value"><?= $attSummary['present_today'] ?? 0 ?></div>
        </div>
    </div>
    <div class="col-md-2">
        <div class="summary-card red">
            <div class="label">Absent Today</div>
            <div class="value"><?= $attSummary['absent_today'] ?? 0 ?></div>
        </div>
    </div>
    <div class="col-md-2">
        <div class="summary-card" style="border-left:4px solid #0891B2">
            <div class="label">On Leave Today</div>
            <div class="value"><?= $attSummary['on_leave_today'] ?? 0 ?></div>
        </div>
    </div>
    <div class="col-md-2">
        <div class="summary-card" style="border-left:4px solid #F59E0B">
            <div class="label">On Probation</div>
            <div class="value"><?= $stats['probation'] ?></div>
        </div>
    </div>
    <div class="col-md-2">
        <div class="summary-card">
            <div class="label">Departments</div>
            <div class="value"><?= $stats['depts'] ?></div>
        </div>
    </div>
</div>

<div class="row g-3 mb-3">
    <!-- Department Breakdown -->
    <div class="col-md-5">
        <div class="card h-100">
            <div class="card-header d-flex justify-content-between">
                <strong><i class="fas fa-building me-2"></i>By Department</strong>
                <a href="<?= BASE_URL ?>modules/hr/departments/index.php" class="btn btn-xs btn-outline-secondary">Manage</a>
            </div>
            <div class="card-body p-0">
                <table class="stmt-table">
                    <tbody>
                    <?php
                    $maxCount = !empty($deptStats) ? max(array_column($deptStats,'count')) : 1;
                    foreach ($deptStats as $ds): ?>
                    <tr>
                        <td class="fw-medium"><?= htmlspecialchars($ds['name']) ?></td>
                        <td style="width:120px">
                            <div class="progress" style="height:8px">
                                <div class="progress-bar bg-primary"
                                     style="width:<?= $maxCount>0 ? round($ds['count']/$maxCount*100) : 0 ?>%"></div>
                            </div>
                        </td>
                        <td class="text-end fw-bold" style="width:40px"><?= $ds['count'] ?></td>
                    </tr>
                    <?php endforeach; ?>
                    <?php if (empty($deptStats)): ?>
                    <tr><td colspan="3" class="text-center text-muted py-3">No departments yet.</td></tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Employment Type -->
    <div class="col-md-3">
        <div class="card h-100">
            <div class="card-header"><strong>Employment Type</strong></div>
            <div class="card-body">
                <?php
                $typeColors = ['full_time'=>'success','part_time'=>'info','contract'=>'warning','probation'=>'secondary'];
                $totalEmps  = $stats['total'] ?: 1;
                foreach ($empTypeStats as $et): ?>
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <div>
                        <span class="badge bg-<?= $typeColors[$et['employment_type']] ?? 'secondary' ?> me-1">
                            <?= ucfirst(str_replace('_',' ',$et['employment_type'])) ?>
                        </span>
                    </div>
                    <div class="text-end">
                        <span class="fw-bold"><?= $et['count'] ?></span>
                        <small class="text-muted ms-1">(<?= round($et['count']/$totalEmps*100) ?>%)</small>
                    </div>
                </div>
                <div class="progress mb-2" style="height:4px">
                    <div class="progress-bar bg-<?= $typeColors[$et['employment_type']] ?? 'secondary' ?>"
                         style="width:<?= round($et['count']/$totalEmps*100) ?>%"></div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <!-- Latest Payroll -->
    <div class="col-md-4">
        <div class="card h-100">
            <div class="card-header d-flex justify-content-between">
                <strong><i class="fas fa-money-bill-wave me-2 text-success"></i>Latest Payroll</strong>
                <a href="../payroll/payroll_run.php" class="btn btn-xs btn-outline-success">View All</a>
            </div>
            <div class="card-body">
            <?php if ($latestRun): ?>
                <div class="text-center mb-3">
                    <div class="h4 mb-0">
                        <?= date('F Y', mktime(0,0,0,$latestRun['pay_month'],1,$latestRun['pay_year'])) ?>
                    </div>
                    <span class="badge bg-<?= ['draft'=>'secondary','processed'=>'warning',
                        'approved'=>'success','paid'=>'primary'][$latestRun['status']] ?? 'secondary' ?>">
                        <?= ucfirst($latestRun['status']) ?>
                    </span>
                </div>
                <table class="table table-sm mb-0">
                    <tr><td class="text-muted small">Gross Salary</td>
                        <td class="text-end fw-medium"><?= $latestRun['total_gross'] ? Currency::format($latestRun['total_gross'], $companyId) : '—' ?></td></tr>
                    <tr><td class="text-muted small">Deductions</td>
                        <td class="text-end text-danger"><?= $latestRun['total_deductions'] ? Currency::format($latestRun['total_deductions'], $companyId) : '—' ?></td></tr>
                    <tr class="fw-bold"><td class="text-muted small">Net Payable</td>
                        <td class="text-end text-success"><?= $latestRun['total_net'] ? Currency::format($latestRun['total_net'], $companyId) : '—' ?></td></tr>
                </table>
                <div class="mt-3 text-center">
                    <a href="../payroll/payroll_view.php?id=<?= $latestRun['id'] ?>"
                       class="btn btn-sm btn-outline-primary">View Details</a>
                </div>
            <?php else: ?>
                <div class="text-center text-muted py-4">
                    <i class="fas fa-money-bill-wave fa-2x mb-2 opacity-25"></i><br>
                    No payroll runs yet.
                    <br><a href="../payroll/payroll_run.php" class="btn btn-sm btn-primary mt-2">Create Payroll Run</a>
                </div>
            <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<div class="row g-3">
    <!-- Birthdays -->
    <div class="col-md-4">
        <div class="card">
            <div class="card-header">
                <strong><i class="fas fa-birthday-cake me-2 text-warning"></i>Upcoming Birthdays (30 days)</strong>
            </div>
            <div class="card-body p-0">
                <?php if (empty($birthdays)): ?>
                <div class="text-center text-muted py-3">No birthdays in next 30 days.</div>
                <?php else: ?>
                <table class="stmt-table">
                    <tbody>
                    <?php foreach ($birthdays as $b): ?>
                    <tr>
                        <td>
                            <div class="fw-medium"><?= htmlspecialchars($b['name']) ?></div>
                            <small class="text-muted"><?= htmlspecialchars($b['employee_code']) ?></small>
                        </td>
                        <td class="text-end text-warning fw-bold">
                            <i class="fas fa-birthday-cake me-1"></i>
                            <?= $b['bday_this_year'] ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Work Anniversaries -->
    <div class="col-md-4">
        <div class="card">
            <div class="card-header">
                <strong><i class="fas fa-star me-2 text-info"></i>Work Anniversaries (This Month)</strong>
            </div>
            <div class="card-body p-0">
                <?php if (empty($anniversaries)): ?>
                <div class="text-center text-muted py-3">No anniversaries this month.</div>
                <?php else: ?>
                <table class="stmt-table">
                    <tbody>
                    <?php foreach ($anniversaries as $a): ?>
                    <tr>
                        <td>
                            <div class="fw-medium"><?= htmlspecialchars($a['name']) ?></div>
                            <small class="text-muted"><?= htmlspecialchars($a['employee_code']) ?></small>
                        </td>
                        <td class="text-end">
                            <span class="badge bg-info"><?= $a['years'] ?> yr<?= $a['years']>1?'s':'' ?></span><br>
                            <small class="text-muted"><?= date('d M Y', strtotime($a['join_date'])) ?></small>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Recent Joiners -->
    <div class="col-md-4">
        <div class="card">
            <div class="card-header">
                <strong><i class="fas fa-user-plus me-2 text-success"></i>Recent Joiners (60 days)</strong>
            </div>
            <div class="card-body p-0">
                <?php if (empty($recentJoiners)): ?>
                <div class="text-center text-muted py-3">No recent joiners.</div>
                <?php else: ?>
                <table class="stmt-table">
                    <tbody>
                    <?php foreach ($recentJoiners as $rj): ?>
                    <tr>
                        <td>
                            <div class="fw-medium"><?= htmlspecialchars($rj['name']) ?></div>
                            <small class="text-muted"><?= htmlspecialchars($rj['dept'] ?? '') ?></small>
                        </td>
                        <td class="text-end">
                            <span class="badge bg-success">New</span><br>
                            <small class="text-muted"><?= date('d M Y', strtotime($rj['join_date'])) ?></small>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Quick Action Buttons -->
<div class="card mt-3">
    <div class="card-body py-2">
        <div class="d-flex flex-wrap gap-2">
            <a href="<?= BASE_URL ?>modules/hr/employees/index.php" class="btn btn-outline-primary btn-sm">
                <i class="fas fa-user-plus me-1"></i> Add Employee
            </a>
            <a href="../attendance_mgmt/attendance.php" class="btn btn-outline-success btn-sm">
                <i class="fas fa-calendar-check me-1"></i> Mark Attendance
            </a>
            <a href="../payroll/salary_structure.php" class="btn btn-outline-info btn-sm">
                <i class="fas fa-layer-group me-1"></i> Salary Structures
            </a>
            <a href="../payroll/payroll_run.php" class="btn btn-outline-warning btn-sm">
                <i class="fas fa-play me-1"></i> Run Payroll
            </a>
            <a href="../payroll/statutory_settings.php" class="btn btn-outline-secondary btn-sm">
                <i class="fas fa-shield-halved me-1"></i> Statutory Settings
            </a>
        </div>
    </div>
</div>

<?php include BASE_PATH . 'templates/footer.php'; ?>
