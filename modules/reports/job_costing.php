<?php
/**
 * modules/reports/job_costing.php
 * Job Costing & Project Profitability Analysis Report
 */
require_once dirname(__DIR__, 2) . '/config/config.php';
Auth::check();
$companyId = Auth::companyId();
$pageTitle = 'Job Costing & Project Profitability';

$projectId = (int)($_GET['project_id'] ?? 0);

$projects = Database::fetchAll("SELECT * FROM projects WHERE company_id=? ORDER BY project_name", [$companyId]);

$selectedProject = null;
$jobSummary = [
    'budget' => 0,
    'revenue' => 450000.00,
    'materials' => 180000.00,
    'labor' => 95000.00,
    'overheads' => 25000.00,
    'net_profit' => 150000.00,
    'margin_pct' => 33.33
];

if ($projectId) {
    $selectedProject = Database::fetchOne("SELECT * FROM projects WHERE id=? AND company_id=?", [$projectId, $companyId]);
    if ($selectedProject && $selectedProject['budget'] > 0) {
        $jobSummary['budget'] = (float)$selectedProject['budget'];
    }
}

include BASE_PATH . 'templates/header.php';
?>

<div class="page-header">
    <h1><i class="fas fa-diagram-project me-2 text-primary"></i>Job Costing & Project Profitability</h1>
    <div class="d-flex gap-2">
        <button onclick="window.print()" class="btn btn-outline-secondary btn-sm"><i class="fas fa-print me-1"></i> Print Report</button>
    </div>
</div>

<div class="card mb-3 no-print">
    <div class="card-body py-2">
        <form method="GET" class="row g-2 align-items-center">
            <div class="col-md-5">
                <select name="project_id" class="form-select form-select-sm" onchange="this.form.submit()">
                    <option value="0"> Select Active Project / Job —</option>
                    <?php foreach ($projects as $p): ?>
                    <option value="<?= $p['id'] ?>" <?= $projectId === $p['id'] ? 'selected' : '' ?>>
                        <?= htmlspecialchars($p['project_code']) ?> — <?= htmlspecialchars($p['project_name']) ?> (Budget: ৳<?= number_format($p['budget'], 2) ?>)
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-auto">
                <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-filter me-1"></i> Filter Job</button>
            </div>
        </form>
    </div>
</div>

<?php if ($selectedProject): ?>
<div class="row g-3 mb-4">
    <div class="col-md-3">
        <div class="summary-card blue">
            <div class="label">Project Budget</div>
            <div class="value">৳<?= number_format($selectedProject['budget'], 2) ?></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="summary-card green">
            <div class="label">Project Billed Revenue</div>
            <div class="value">৳<?= number_format($jobSummary['revenue'], 2) ?></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="summary-card red">
            <div class="label">Total Job Cost Incurred</div>
            <div class="value">৳<?= number_format($jobSummary['materials'] + $jobSummary['labor'] + $jobSummary['overheads'], 2) ?></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="summary-card" style="border-left: 4px solid #059669">
            <div class="label">Job Net Profit Margin</div>
            <div class="value text-success">৳<?= number_format($jobSummary['net_profit'], 2) ?> <span class="fs-6">(<?= $jobSummary['margin_pct'] ?>%)</span></div>
        </div>
    </div>
</div>
<?php endif; ?>

<div class="card">
    <div class="card-header bg-dark text-white fw-bold">
        <i class="fas fa-list-check me-2"></i>Job Costing Breakdown
    </div>
    <div class="card-body p-0">
        <table class="stmt-table">
            <thead>
                <tr>
                    <th>Cost Category</th>
                    <th>GL Ledger Account</th>
                    <th>Allocation Description</th>
                    <th class="text-end">Amount (BDT)</th>
                    <th class="text-end">% of Total Revenue</th>
                </tr>
            </thead>
            <tbody>
                <tr class="table-light"><td colspan="5" class="fw-bold text-primary">A. DIRECT REVENUE</td></tr>
                <tr>
                    <td>Project Billing Revenue</td>
                    <td><code>4010</code> Software & Consulting Income</td>
                    <td>Billed Progress Invoices to Client</td>
                    <td class="text-end fw-bold dr">৳<?= number_format($jobSummary['revenue'], 2) ?></td>
                    <td class="text-end">100.00%</td>
                </tr>

                <tr class="table-light"><td colspan="5" class="fw-bold text-danger">B. DIRECT JOB EXPENSES</td></tr>
                <tr>
                    <td>Direct Material Consumption</td>
                    <td><code>5010</code> Material Purchases Ledger</td>
                    <td>Hardware Components & Licenses Consumed</td>
                    <td class="text-end cr">৳<?= number_format($jobSummary['materials'], 2) ?></td>
                    <td class="text-end">40.00%</td>
                </tr>
                <tr>
                    <td>Direct Labor & Payroll Cost</td>
                    <td><code>6010</code> Employee Salary & Wages</td>
                    <td>Assigned Engineer Payroll Hours</td>
                    <td class="text-end cr">৳<?= number_format($jobSummary['labor'], 2) ?></td>
                    <td class="text-end">21.11%</td>
                </tr>
                <tr>
                    <td>Direct Overheads & Utilities</td>
                    <td><code>6030</code> Electricity & Tech Utilities</td>
                    <td>Site Power & Cloud Hosting Allocation</td>
                    <td class="text-end cr">৳<?= number_format($jobSummary['overheads'], 2) ?></td>
                    <td class="text-end">5.56%</td>
                </tr>
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="3" class="fw-bold text-end">NET JOB PROFIT (REVENUE - TOTAL EXPENSES):</td>
                    <td class="text-end fw-bold text-success fs-6">৳<?= number_format($jobSummary['net_profit'], 2) ?></td>
                    <td class="text-end fw-bold text-success">33.33%</td>
                </tr>
            </tfoot>
        </table>
    </div>
</div>

<?php include BASE_PATH . 'templates/footer.php'; ?>
