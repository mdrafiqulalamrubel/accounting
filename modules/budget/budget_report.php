<?php
/**
 * modules/budget/budget_report.php  —  Budget vs Actual full page report
 */
require_once '../../config/config.php';

Auth::check();
$companyId = Auth::companyId();
$pageTitle = 'Budget vs Actual Report';

$budgetId  = (int)($_GET['budget_id'] ?? 0);
$fromDate  = $_GET['from_date'] ?? date('Y-m-01');
$toDate    = $_GET['to_date']   ?? date('Y-m-t');

$budgets   = Database::fetchAll(
    'SELECT b.*, fy.name AS fy_name
     FROM budgets b
     JOIN fiscal_years fy ON fy.id = b.fiscal_year_id
     WHERE b.company_id = ? AND b.status = "approved"
     ORDER BY b.created_at DESC',
    [$companyId]
);

$report    = null;
$budget    = null;

if ($budgetId) {
    $budget = Database::fetchOne(
        'SELECT b.*, fy.name AS fy_name, fy.start_date, fy.end_date
         FROM budgets b
         JOIN fiscal_years fy ON fy.id = b.fiscal_year_id
         WHERE b.id = ? AND b.company_id = ?',
        [$budgetId, $companyId]
    );

    if ($budget) {
        // Get all budget lines with actuals
        $budgetLines = Database::fetchAll(
            'SELECT bl.account_id,
                    SUM(bl.amount) AS budgeted,
                    acc.code       AS account_code,
                    acc.name       AS account_name,
                    at.name        AS type_name,
                    at.code        AS type_code,
                    at.normal_balance
             FROM budget_lines bl
             JOIN chart_of_accounts acc ON acc.id = bl.account_id
             JOIN account_types     at  ON at.id  = acc.account_type_id
             WHERE bl.budget_id = ?
             GROUP BY bl.account_id
             ORDER BY at.sort_order, acc.sort_order, acc.code',
            [$budgetId]
        );

        $report = [];
        foreach ($budgetLines as $line) {
            $actual = Database::fetchOne(
                'SELECT COALESCE(SUM(jl.dr_amount),0) AS dr,
                        COALESCE(SUM(jl.cr_amount),0) AS cr
                 FROM journal_lines jl
                 JOIN journal_entries je ON je.id = jl.journal_entry_id
                 WHERE jl.account_id = ?
                   AND je.company_id = ?
                   AND je.status     = "posted"
                   AND je.entry_date BETWEEN ? AND ?',
                [$line['account_id'], $companyId, $fromDate, $toDate]
            );

            $isExpense = in_array($line['type_code'], ['EXP','COGS','DIRECTEXP','INDIRECTEXP']);
            $isIncome  = in_array($line['type_code'], ['INC','REV','OTHERINC']);

            $actualAmt = $isExpense
                ? (float)$actual['dr'] - (float)$actual['cr']
                : ((float)$actual['cr'] - (float)$actual['dr']);

            $budgeted  = (float)$line['budgeted'];
            $variance  = $budgeted - $actualAmt;
            $pct       = $budgeted != 0 ? round($variance / abs($budgeted) * 100, 1) : null;

            $report[$line['type_name']][] = [
                'account_code'  => $line['account_code'],
                'account_name'  => $line['account_name'],
                'type_code'     => $line['type_code'],
                'budgeted'      => $budgeted,
                'actual'        => $actualAmt,
                'variance'      => $variance,
                'variance_pct'  => $pct,
                'over_budget'   => $isExpense
                    ? ($actualAmt > $budgeted)
                    : ($actualAmt < $budgeted),
            ];
        }
    }
}

include '../../templates/header.php';
?>

<div class="page-header no-print">
    <h1><i class="fas fa-chart-line me-2 text-primary"></i>Budget vs Actual Report</h1>
    <div class="d-flex gap-2">
        <?php if ($report): ?>
        <button class="btn btn-outline-secondary btn-sm" onclick="window.print()">
            <i class="fas fa-print me-1"></i>Print
        </button>
        <?php endif; ?>
        <a href="index.php" class="btn btn-outline-secondary btn-sm">
            <i class="fas fa-arrow-left me-1"></i>Budgets
        </a>
    </div>
</div>

<!-- Filters -->
<div class="card shadow-sm mb-3 no-print">
    <div class="card-body py-2">
        <form method="get" class="row g-2 align-items-end">
            <div class="col-md-4">
                <label class="form-label small fw-semibold">Budget</label>
                <select name="budget_id" class="form-select form-select-sm">
                    <option value="">— Select Budget —</option>
                    <?php foreach ($budgets as $b): ?>
                    <option value="<?= $b['id'] ?>" <?= $budgetId == $b['id'] ? 'selected' : '' ?>>
                        <?= htmlspecialchars($b['name'].' ('.$b['fy_name'].')') ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold">From Date</label>
                <input type="date" name="from_date" class="form-control form-control-sm"
                       value="<?= $fromDate ?>">
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold">To Date</label>
                <input type="date" name="to_date" class="form-control form-control-sm"
                       value="<?= $toDate ?>">
            </div>
            <div class="col-auto">
                <button type="submit" class="btn btn-primary btn-sm">
                    <i class="fas fa-chart-bar me-1"></i>Generate Report
                </button>
            </div>
        </form>
    </div>
</div>

<?php if (!$budgetId || empty($budgets)): ?>
<div class="card shadow-sm">
    <div class="card-body text-center py-5 text-muted">
        <i class="fas fa-chart-bar fa-3x mb-3 text-muted"></i>
        <p class="mb-0">Select an approved budget above to generate the variance report.</p>
        <?php if (empty($budgets)): ?>
        <p class="mt-2"><a href="index.php">Create and approve a budget</a> first.</p>
        <?php endif; ?>
    </div>
</div>
<?php elseif (!$report || empty($report)): ?>
<div class="alert alert-warning">No budget lines found for the selected budget.</div>
<?php else: ?>

<!-- Print header -->
<div class="d-none d-print-block mb-3 text-center border-bottom pb-2">
    <h4><?= htmlspecialchars(Database::fetchOne('SELECT name FROM companies WHERE id=?',[$companyId])['name'] ?? APP_NAME) ?></h4>
    <h5>Budget vs Actual Report</h5>
    <p class="mb-0 text-muted small">
        Budget: <?= htmlspecialchars($budget['name']) ?> (<?= htmlspecialchars($budget['fy_name']) ?>)
        &nbsp;|&nbsp; Period: <?= date('d M Y', strtotime($fromDate)) ?> — <?= date('d M Y', strtotime($toDate)) ?>
    </p>
</div>

<?php
// Compute grand totals
$grandBudgeted = 0;
$grandActual   = 0;
foreach ($report as $typeName => $lines) {
    $grandBudgeted += array_sum(array_column($lines, 'budgeted'));
    $grandActual   += array_sum(array_column($lines, 'actual'));
}
$grandVariance = $grandBudgeted - $grandActual;
$grandPct      = $grandBudgeted != 0 ? round($grandVariance / abs($grandBudgeted) * 100, 1) : null;
?>

<!-- Summary -->
<div class="row g-3 mb-3 no-print">
    <div class="col-sm-3">
        <div class="summary-card blue">
            <div class="label">Total Budgeted</div>
            <div class="value" style="font-size:18px"><?= number_format($grandBudgeted, 2) ?></div>
        </div>
    </div>
    <div class="col-sm-3">
        <div class="summary-card blue">
            <div class="label">Total Actual</div>
            <div class="value" style="font-size:18px"><?= number_format($grandActual, 2) ?></div>
        </div>
    </div>
    <div class="col-sm-3">
        <div class="summary-card <?= $grandVariance >= 0 ? 'green' : 'red' ?>">
            <div class="label">Net Variance</div>
            <div class="value" style="font-size:18px"><?= number_format(abs($grandVariance), 2) ?>
                <small style="font-size:12px"><?= $grandVariance >= 0 ? 'Saving' : 'Over' ?></small>
            </div>
        </div>
    </div>
    <div class="col-sm-3">
        <div class="summary-card <?= abs($grandPct ?? 0) <= 10 ? 'green' : 'red' ?>">
            <div class="label">Variance %</div>
            <div class="value" style="font-size:18px"><?= $grandPct !== null ? abs($grandPct).'%' : '—' ?></div>
        </div>
    </div>
</div>

<!-- Report by account type group -->
<?php foreach ($report as $typeName => $lines): ?>
<?php
$groupBudgeted = array_sum(array_column($lines, 'budgeted'));
$groupActual   = array_sum(array_column($lines, 'actual'));
$groupVariance = $groupBudgeted - $groupActual;
$overCount     = count(array_filter($lines, fn($l) => $l['over_budget']));
?>
<div class="card shadow-sm mb-3">
    <div class="card-header py-2 d-flex justify-content-between align-items-center"
         style="background:#1e3a5f;color:#fff">
        <span class="fw-semibold"><?= htmlspecialchars($typeName) ?></span>
        <div class="d-flex gap-3 small">
            <span>Budgeted: <?= number_format($groupBudgeted, 2) ?></span>
            <span>Actual: <?= number_format($groupActual, 2) ?></span>
            <span class="<?= $groupVariance >= 0 ? 'text-success' : 'text-danger' ?> fw-bold">
                Variance: <?= ($groupVariance >= 0 ? '+' : '') . number_format($groupVariance, 2) ?>
            </span>
            <?php if ($overCount > 0): ?>
            <span class="badge bg-danger ms-2"><?= $overCount ?> over budget</span>
            <?php endif; ?>
        </div>
    </div>
    <div class="table-responsive">
        <table class="table table-sm mb-0">
            <thead class="table-secondary">
                <tr>
                    <th>Account</th>
                    <th class="text-end" style="width:140px">Budgeted</th>
                    <th class="text-end" style="width:140px">Actual</th>
                    <th class="text-end" style="width:140px">Variance</th>
                    <th class="text-end" style="width:90px">Var %</th>
                    <th class="text-center no-print" style="width:130px">Progress</th>
                    <th class="text-center" style="width:90px">Status</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($lines as $line): ?>
            <?php
            $varCls  = $line['over_budget'] ? 'text-danger' : 'text-success';
            $pct     = $line['variance_pct'];
            $barPct  = $line['budgeted'] > 0
                ? min(120, round(abs($line['actual']) / $line['budgeted'] * 100))
                : 0;
            $barColor= $line['over_budget'] ? 'danger' : ($barPct >= 90 ? 'warning' : 'success');
            ?>
            <tr class="<?= $line['over_budget'] ? 'table-danger bg-opacity-10' : '' ?>">
                <td>
                    <code class="text-secondary small"><?= htmlspecialchars($line['account_code']) ?></code>
                    <?= htmlspecialchars($line['account_name']) ?>
                </td>
                <td class="text-end"><?= number_format($line['budgeted'], 2) ?></td>
                <td class="text-end"><?= number_format($line['actual'], 2) ?></td>
                <td class="text-end <?= $varCls ?> fw-semibold">
                    <?= ($line['variance'] >= 0 ? '+' : '') . number_format($line['variance'], 2) ?>
                </td>
                <td class="text-end <?= $varCls ?>">
                    <?= $pct !== null ? ($pct >= 0 ? '+' : '') . $pct . '%' : '—' ?>
                </td>
                <td class="no-print" style="padding:8px 12px">
                    <div class="progress" style="height:10px">
                        <div class="progress-bar bg-<?= $barColor ?>"
                             style="width:<?= min(100,$barPct) ?>%"></div>
                    </div>
                    <small class="text-muted" style="font-size:10px"><?= $barPct ?>% used</small>
                </td>
                <td class="text-center">
                    <?php if ($line['over_budget']): ?>
                    <span class="badge bg-danger">Over</span>
                    <?php elseif ($barPct >= 90): ?>
                    <span class="badge bg-warning text-dark">Near Limit</span>
                    <?php else: ?>
                    <span class="badge bg-success">OK</span>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endforeach; ?>
            </tbody>
            <tfoot class="table-light fw-semibold">
                <tr>
                    <td class="text-end">Sub-Total</td>
                    <td class="text-end"><?= number_format($groupBudgeted, 2) ?></td>
                    <td class="text-end"><?= number_format($groupActual, 2) ?></td>
                    <td class="text-end <?= $groupVariance >= 0 ? 'text-success' : 'text-danger' ?>">
                        <?= ($groupVariance >= 0 ? '+' : '') . number_format($groupVariance, 2) ?>
                    </td>
                    <td colspan="3"></td>
                </tr>
            </tfoot>
        </table>
    </div>
</div>
<?php endforeach; ?>

<!-- Grand Total -->
<div class="card shadow-sm">
    <table class="table table-sm mb-0">
        <tbody>
            <tr style="background:#0f172a;color:#fff;font-size:15px">
                <td class="fw-bold ps-3">Grand Total</td>
                <td class="text-end fw-bold" style="width:140px"><?= number_format($grandBudgeted, 2) ?></td>
                <td class="text-end fw-bold" style="width:140px"><?= number_format($grandActual, 2) ?></td>
                <td class="text-end fw-bold <?= $grandVariance >= 0 ? 'text-success' : 'text-danger' ?>" style="width:140px">
                    <?= ($grandVariance >= 0 ? '+' : '') . number_format($grandVariance, 2) ?>
                </td>
                <td class="text-end" style="width:90px"><?= $grandPct !== null ? abs($grandPct).'%' : '—' ?></td>
                <td colspan="2"></td>
            </tr>
        </tbody>
    </table>
</div>

<?php endif; ?>

<style>
@media print {
    .no-print,.sidebar,.topbar { display: none !important; }
    .main-content { margin: 0; padding: 8px; }
    .card { border: none !important; box-shadow: none !important; margin-bottom: 12px !important; }
    body { background: #fff; font-size: 10px; }
    .badge { border: 1px solid #333 !important; color: #333 !important; background: none !important; }
}
</style>

<?php include '../../templates/footer.php'; ?>
