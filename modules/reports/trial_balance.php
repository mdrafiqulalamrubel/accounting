<?php
/**
 * modules/reports/trial_balance.php
 * Trial Balance — all accounts with debit/credit totals
 */
require_once '../../config/config.php';

Auth::check();
$companyId = Auth::companyId();
$pageTitle = 'Trial Balance';

$asOfDate  = $_GET['as_of_date'] ?? date('Y-m-t');
$showZero  = (int)($_GET['show_zero'] ?? 0);
$company   = Company::getCurrent();

/* ── Fetch all accounts with balances ─────────────────────── */
$accounts = Database::fetchAll(
    'SELECT c.id, c.code, c.name, c.is_group, c.level, c.parent_id,
            c.opening_balance, c.ob_type,
            at.name AS type_name, at.code AS type_code, at.normal_balance,
            at.sort_order AS type_sort
     FROM chart_of_accounts c
     JOIN account_types at ON at.id = c.account_type_id
     WHERE c.company_id = ? AND c.is_active = 1
     ORDER BY at.sort_order, c.sort_order, c.code',
    [$companyId]
);

/* ── Get posted totals up to asOfDate ────────────────────── */
$postedTotals = Database::fetchAll(
    'SELECT jl.account_id,
            COALESCE(SUM(jl.dr_amount),0) AS dr,
            COALESCE(SUM(jl.cr_amount),0) AS cr
     FROM journal_lines jl
     JOIN journal_entries je ON je.id = jl.journal_entry_id
     WHERE je.company_id = ? AND je.status = "posted"
       AND je.entry_date <= ?
     GROUP BY jl.account_id',
    [$companyId, $asOfDate]
);
$totalsMap = [];
foreach ($postedTotals as $t) {
    $totalsMap[$t['account_id']] = $t;
}

/* ── Build rows with net balance ─────────────────────────── */
$rows       = [];
$grandDr    = 0;
$grandCr    = 0;

foreach ($accounts as $acc) {
    $ob    = (float)$acc['opening_balance'];
    $obDr  = $acc['ob_type'] === 'debit'  ? $ob : 0;
    $obCr  = $acc['ob_type'] === 'credit' ? $ob : 0;

    $txDr  = (float)($totalsMap[$acc['id']]['dr'] ?? 0);
    $txCr  = (float)($totalsMap[$acc['id']]['cr'] ?? 0);

    $totDr = $obDr + $txDr;
    $totCr = $obCr + $txCr;
    $net   = $totDr - $totCr;

    if (!$showZero && $totDr == 0 && $totCr == 0) continue;

    $balDr = $net > 0 ? $net : 0;
    $balCr = $net < 0 ? abs($net) : 0;

    if (!$acc['is_group']) {
        $grandDr += $balDr;
        $grandCr += $balCr;
    }

    $rows[] = array_merge($acc, [
        'total_dr' => $totDr,
        'total_cr' => $totCr,
        'bal_dr'   => $balDr,
        'bal_cr'   => $balCr,
    ]);
}

include '../../templates/header.php';
?>

<div class="page-header no-print">
    <h1><i class="fas fa-balance-scale me-2 text-primary"></i>Trial Balance</h1>
    <div class="d-flex gap-2">
        <button onclick="window.print()" class="btn btn-outline-secondary btn-sm">
            <i class="fas fa-print"></i> Print
        </button>
        <a href="export_trial.php?<?= http_build_query($_GET) ?>"
           class="btn btn-outline-success btn-sm">
            <i class="fas fa-file-csv"></i> CSV
        </a>
    </div>
</div>

<!-- Filters -->
<div class="card mb-3 no-print">
    <div class="card-body py-2">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-md-3">
                <label class="form-label small mb-1">As of Date</label>
                <input type="date" name="as_of_date" class="form-control form-control-sm"
                       value="<?= $asOfDate ?>">
            </div>
            <div class="col-md-3 d-flex align-items-end">
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" name="show_zero"
                           value="1" id="showZero" <?= $showZero?'checked':'' ?>>
                    <label class="form-check-label small" for="showZero">
                        Show zero-balance accounts
                    </label>
                </div>
            </div>
            <div class="col-auto">
                <button class="btn btn-primary btn-sm">Show</button>
            </div>
        </form>
    </div>
</div>

<!-- Print Header -->
<div class="print-only" style="display:none;text-align:center;margin-bottom:16px">
    <h4><?= htmlspecialchars($company['name'] ?? '') ?></h4>
    <h5>Trial Balance</h5>
    <p style="font-size:12px;margin:0">As at: <?= date('d F Y', strtotime($asOfDate)) ?></p>
</div>

<!-- Difference Alert -->
<?php $diff = abs($grandDr - $grandCr); ?>
<?php if ($diff > 0.01): ?>
<div class="alert alert-danger no-print">
    <i class="fas fa-exclamation-triangle me-2"></i>
    <strong>Trial Balance does not tally!</strong>
    Difference of <?= Currency::format($diff, $companyId) ?>.
    Check for unbalanced journal entries.
</div>
<?php else: ?>
<div class="alert alert-success no-print">
    <i class="fas fa-check-circle me-2"></i>
    <strong>Trial Balance tallies.</strong> Total Dr = Total Cr
    = <?= Currency::format($grandDr, $companyId) ?>
</div>
<?php endif; ?>

<!-- Trial Balance Table -->
<div class="card">
    <div class="table-responsive">
        <table class="stmt-table">
            <thead>
                <tr>
                    <th style="width:100px">Code</th>
                    <th>Account Name</th>
                    <th class="text-end" style="width:150px">Total Debit</th>
                    <th class="text-end" style="width:150px">Total Credit</th>
                    <th class="text-end" style="width:150px">Balance Dr</th>
                    <th class="text-end" style="width:150px">Balance Cr</th>
                </tr>
            </thead>
            <tbody>
                <?php
                $currentType = '';
                foreach ($rows as $row):
                    // Type section header
                    if ($row['type_name'] !== $currentType):
                        $currentType = $row['type_name'];
                ?>
                <tr style="background:#1E293B">
                    <td colspan="6" style="color:#fff;font-weight:600;padding:8px 14px;font-size:12px;text-transform:uppercase;letter-spacing:.5px">
                        <?= htmlspecialchars($currentType) ?>
                    </td>
                </tr>
                <?php endif; ?>
                <tr <?= $row['is_group'] ? 'style="background:#F8FAFC;font-weight:600"' : '' ?>>
                    <td style="padding-left:<?= 14 + ($row['level']-1)*16 ?>px">
                        <code class="text-muted small"><?= htmlspecialchars($row['code']) ?></code>
                    </td>
                    <td style="padding-left:<?= 14 + ($row['level']-1)*16 ?>px">
                        <?= $row['is_group'] ? '<i class="fas fa-folder text-warning me-1" style="font-size:11px"></i>' : '' ?>
                        <?= htmlspecialchars($row['name']) ?>
                    </td>
                    <td class="text-end">
                        <?= $row['total_dr'] > 0 ? Currency::format($row['total_dr'], $companyId) : '' ?>
                    </td>
                    <td class="text-end">
                        <?= $row['total_cr'] > 0 ? Currency::format($row['total_cr'], $companyId) : '' ?>
                    </td>
                    <td class="text-end dr">
                        <?= $row['bal_dr'] > 0 ? Currency::format($row['bal_dr'], $companyId) : '' ?>
                    </td>
                    <td class="text-end cr">
                        <?= $row['bal_cr'] > 0 ? Currency::format($row['bal_cr'], $companyId) : '' ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
            <tfoot>
                <tr style="background:#1E293B;color:#fff">
                    <td colspan="2" class="fw-bold" style="padding:10px 14px">GRAND TOTAL</td>
                    <td class="text-end fw-bold" style="padding:10px 14px">
                        <?= Currency::format($grandDr, $companyId) ?>
                    </td>
                    <td class="text-end fw-bold" style="padding:10px 14px">
                        <?= Currency::format($grandCr, $companyId) ?>
                    </td>
                    <td class="text-end fw-bold" style="padding:10px 14px">
                        <?= Currency::format($grandDr, $companyId) ?>
                    </td>
                    <td class="text-end fw-bold" style="padding:10px 14px">
                        <?= Currency::format($grandCr, $companyId) ?>
                    </td>
                </tr>
            </tfoot>
        </table>
    </div>
</div>

<style>
@media print { .print-only{display:block!important} }
</style>
<?php include '../../templates/footer.php'; ?>
