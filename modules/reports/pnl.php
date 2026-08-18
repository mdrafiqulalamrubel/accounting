<?php
/**
 * modules/reports/pnl.php
 * Profit & Loss Statement
 */
require_once '../../config/config.php';

Auth::check();
$companyId = Auth::companyId();
$pageTitle = 'Profit & Loss Account';

$fromDate = $_GET['from_date'] ?? date('Y-m-01');
$toDate   = $_GET['to_date'] ?? date('Y-m-t');
$company  = Company::getCurrent();

// Get all posted journal entries for the period
$entries = Database::fetchAll(
    "SELECT je.*, jl.account_id, jl.dr_amount, jl.cr_amount, ca.code, ca.name as account_name, ca.account_type_id, at.code as type_code
     FROM journal_entries je
     JOIN journal_lines jl ON jl.journal_entry_id = je.id
     JOIN chart_of_accounts ca ON ca.id = jl.account_id
     JOIN account_types at ON at.id = ca.account_type_id
     WHERE je.company_id = ? AND je.status = 'posted'
       AND je.entry_date BETWEEN ? AND ?
     ORDER BY je.entry_date, jl.line_order",
    [$companyId, $fromDate, $toDate]
);

// Calculate totals by account type
$incomeTotal = 0;
$cogsTotal = 0;
$expenseTotal = 0;

$incomeItems = [];
$cogsItems = [];
$expenseItems = [];

foreach ($entries as $row) {
    $typeCode = $row['type_code'];
    $amount = $row['cr_amount'] - $row['dr_amount'];
    
    if ($typeCode == 'INCOME') {
        $incomeTotal += $amount;
        // Group by account
        $key = $row['account_id'];
        if (!isset($incomeItems[$key])) {
            $incomeItems[$key] = ['code' => $row['code'], 'name' => $row['account_name'], 'amount' => 0];
        }
        $incomeItems[$key]['amount'] += $amount;
    } 
    elseif ($typeCode == 'COGS') {
        $cogsTotal += $row['dr_amount'] - $row['cr_amount'];
        $key = $row['account_id'];
        if (!isset($cogsItems[$key])) {
            $cogsItems[$key] = ['code' => $row['code'], 'name' => $row['account_name'], 'amount' => 0];
        }
        $cogsItems[$key]['amount'] += $row['dr_amount'] - $row['cr_amount'];
    }
    elseif ($typeCode == 'EXPENSE') {
        $expenseTotal += $row['dr_amount'] - $row['cr_amount'];
        $key = $row['account_id'];
        if (!isset($expenseItems[$key])) {
            $expenseItems[$key] = ['code' => $row['code'], 'name' => $row['account_name'], 'amount' => 0];
        }
        $expenseItems[$key]['amount'] += $row['dr_amount'] - $row['cr_amount'];
    }
}

// Remove zero amounts
$incomeItems = array_filter($incomeItems, fn($i) => $i['amount'] != 0);
$cogsItems = array_filter($cogsItems, fn($i) => $i['amount'] != 0);
$expenseItems = array_filter($expenseItems, fn($i) => $i['amount'] != 0);

$grossProfit = $incomeTotal - $cogsTotal;
$netProfit = $grossProfit - $expenseTotal;

include '../../templates/header.php';
?>

<div class="page-header no-print">
    <h1><i class="fas fa-chart-line me-2 text-success"></i>Profit & Loss Account</h1>
    <div>
        <button onclick="window.print()" class="btn btn-outline-secondary btn-sm">
            <i class="fas fa-print"></i> Print
        </button>
    </div>
</div>

<!-- Filters -->
<div class="card mb-3 no-print">
    <div class="card-body py-2">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-md-3">
                <label class="form-label small mb-1">From Date</label>
                <input type="date" name="from_date" class="form-control form-control-sm" value="<?= $fromDate ?>">
            </div>
            <div class="col-md-3">
                <label class="form-label small mb-1">To Date</label>
                <input type="date" name="to_date" class="form-control form-control-sm" value="<?= $toDate ?>">
            </div>
            <div class="col-auto">
                <button class="btn btn-primary btn-sm">Show Report</button>
                <a href="pnl.php" class="btn btn-outline-secondary btn-sm">Reset</a>
            </div>
        </form>
    </div>
</div>

<!-- Summary Cards -->
<div class="row g-3 mb-4 no-print">
    <div class="col-md-3">
        <div class="summary-card green">
            <div class="label">Total Income</div>
            <div class="value"><?= Currency::format($incomeTotal, $companyId) ?></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="summary-card red">
            <div class="label">Cost of Goods Sold</div>
            <div class="value"><?= Currency::format($cogsTotal, $companyId) ?></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="summary-card <?= $grossProfit >= 0 ? 'green' : 'red' ?>">
            <div class="label">Gross Profit</div>
            <div class="value"><?= Currency::format(abs($grossProfit), $companyId) ?></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="summary-card <?= $netProfit >= 0 ? 'green' : 'red' ?>">
            <div class="label">Net <?= $netProfit >= 0 ? 'Profit' : 'Loss' ?></div>
            <div class="value"><?= Currency::format(abs($netProfit), $companyId) ?></div>
        </div>
    </div>
</div>

<!-- Trading Account -->
<div class="card mb-4">
    <div class="card-header bg-dark text-white">
        <strong>Trading Account</strong>
        <span class="float-end"><?= date('d M Y', strtotime($fromDate)) ?> - <?= date('d M Y', strtotime($toDate)) ?></span>
    </div>
    <div class="card-body p-0">
        <table class="table table-bordered mb-0">
            <thead class="table-light">
                <tr><th style="width:50%">Particulars</th><th class="text-end" style="width:25%">Amount</th><th style="width:25%">Particulars</th><th class="text-end">Amount</th></tr>
            </thead>
            <tbody>
                <tr>
                    <td><strong>To Opening Stock</strong></td><td class="text-end">-</td>
                    <td><strong>By Sales</strong></td><td class="text-end"><?= Currency::format($incomeTotal, $companyId) ?></td>
                </tr>
                <?php foreach ($cogsItems as $item): ?>
                <tr>
                    <td>To <?= htmlspecialchars($item['name']) ?></td><td class="text-end"><?= Currency::format($item['amount'], $companyId) ?></td>
                    <td></td><td></td>
                </tr>
                <?php endforeach; ?>
                <tr class="fw-bold">
                    <td>Gross Profit c/d</td><td class="text-end"><?= Currency::format($grossProfit, $companyId) ?></td>
                    <td></td><td></td>
                </tr>
                <tr class="table-secondary">
                    <td><strong>Total</strong></td><td class="text-end"><strong><?= Currency::format($incomeTotal + $cogsTotal, $companyId) ?></strong></td>
                    <td><strong>Total</strong></td><td class="text-end"><strong><?= Currency::format($incomeTotal + $cogsTotal, $companyId) ?></strong></td>
                </tr>
            </tbody>
        </table>
    </div>
</div>

<!-- Profit & Loss Account -->
<div class="card">
    <div class="card-header bg-dark text-white">
        <strong>Profit & Loss Account</strong>
    </div>
    <div class="card-body p-0">
        <table class="table table-bordered mb-0">
            <thead class="table-light">
                <tr><th style="width:50%">Particulars</th><th class="text-end" style="width:25%">Amount</th><th style="width:25%">Particulars</th><th class="text-end">Amount</th></tr>
            </thead>
            <tbody>
                <tr class="fw-bold">
                    <td>To Gross Loss b/d</td><td class="text-end">-</td>
                    <td>By Gross Profit b/d</td><td class="text-end"><?= Currency::format($grossProfit, $companyId) ?></td>
                </tr>
                <?php foreach ($expenseItems as $item): ?>
                <tr>
                    <td>To <?= htmlspecialchars($item['name']) ?></td><td class="text-end"><?= Currency::format($item['amount'], $companyId) ?></td>
                    <td></td><td></td>
                </tr>
                <?php endforeach; ?>
                <tr class="fw-bold <?= $netProfit >= 0 ? 'text-success' : 'text-danger' ?>">
                    <td>Net <?= $netProfit >= 0 ? 'Profit' : 'Loss' ?></td><td class="text-end"><?= Currency::format(abs($netProfit), $companyId) ?></td>
                    <td></td><td></td>
                </tr>
                <tr class="table-secondary">
                    <td><strong>Total</strong></td><td class="text-end"><strong><?= Currency::format($expenseTotal + max(0, $netProfit), $companyId) ?></strong></td>
                    <td><strong>Total</strong></td><td class="text-end"><strong><?= Currency::format($grossProfit + max(0, $netProfit), $companyId) ?></strong></td>
                </tr>
            </tbody>
        </table>
    </div>
</div>

<?php include '../../templates/footer.php'; ?>