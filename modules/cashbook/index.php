<?php
/**
 * modules/cashbook/index.php
 * Cash Book — statement-style report
 */
require_once '../../config/config.php';
require_once 'CashBook.php';

Auth::check();
$companyId = Auth::companyId();
$pageTitle = 'Cash Book';

// Defaults
$fromDate   = $_GET['from_date']   ?? date('Y-m-01');
$toDate     = $_GET['to_date']     ?? date('Y-m-t');
$accountId  = (int) ($_GET['account_id'] ?? 0);

$cashAccounts = CashBook::getCashAccounts($companyId);

// Default to first cash account if none selected
if (!$accountId && !empty($cashAccounts)) {
    $accountId = (int) $cashAccounts[0]['id'];
}

$statement   = [];
$daily       = CashBook::getDailySummary($companyId, date('Y-m-d'));
$selectedAcc = null;

if ($accountId) {
    $statement   = CashBook::buildStatement($accountId, $companyId, $fromDate, $toDate);
    foreach ($cashAccounts as $a) {
        if ((int)$a['id'] === $accountId) { $selectedAcc = $a; break; }
    }
}

$company = Company::getCurrent();

include '../../templates/header.php';
?>

<!-- ── Filters ─────────────────────────────────────────────── -->
<div class="page-header no-print">
    <h1><i class="fas fa-money-bill-wave me-2 text-success"></i>Cash Book</h1>
    <div class="d-flex gap-2">
        <button class="btn btn-outline-secondary btn-sm" onclick="window.print()">
            <i class="fas fa-print"></i> Print
        </button>
        <a href="export.php?<?= http_build_query($_GET) ?>" class="btn btn-outline-success btn-sm">
            <i class="fas fa-file-excel"></i> Export CSV
        </a>
    </div>
</div>

<div class="card mb-3 no-print">
    <div class="card-body py-2">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-md-3">
                <label class="form-label small mb-1">Cash Account</label>
                <select name="account_id" class="form-select form-select-sm">
                    <?php foreach ($cashAccounts as $a): ?>
                    <option value="<?= $a['id'] ?>"
                            <?= $a['id']==$accountId?'selected':'' ?>>
                        <?= htmlspecialchars($a['code'].' — '.$a['name']) ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small mb-1">From Date</label>
                <input type="date" name="from_date" class="form-control form-control-sm"
                       value="<?= $fromDate ?>">
            </div>
            <div class="col-md-2">
                <label class="form-label small mb-1">To Date</label>
                <input type="date" name="to_date" class="form-control form-control-sm"
                       value="<?= $toDate ?>">
            </div>
            <div class="col-auto">
                <button type="submit" class="btn btn-primary btn-sm">
                    <i class="fas fa-search"></i> Show
                </button>
                <a href="index.php" class="btn btn-outline-secondary btn-sm">Reset</a>
            </div>
            <!-- Quick range buttons -->
            <div class="col-auto">
                <?php
                $ranges = [
                    'Today'     => [date('Y-m-d'), date('Y-m-d')],
                    'This Week' => [date('Y-m-d', strtotime('monday this week')), date('Y-m-d')],
                    'This Month'=> [date('Y-m-01'), date('Y-m-t')],
                    'Last Month'=> [date('Y-m-01', strtotime('first day of last month')),
                                    date('Y-m-t', strtotime('last day of last month'))],
                ];
                foreach ($ranges as $label => [$f, $t]):
                ?>
                <a href="?account_id=<?= $accountId ?>&from_date=<?= $f ?>&to_date=<?= $t ?>"
                   class="btn btn-outline-secondary btn-sm">
                    <?= $label ?>
                </a>
                <?php endforeach; ?>
            </div>
        </form>
    </div>
</div>

<!-- ── Today's Summary Cards ───────────────────────────────── -->
<div class="row g-3 mb-3 no-print">
    <div class="col-md-4">
        <div class="summary-card green">
            <div class="label"><i class="fas fa-arrow-down me-1"></i>Today's Receipts</div>
            <div class="value"><?= Currency::format($daily['receipts'], $companyId) ?></div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="summary-card red">
            <div class="label"><i class="fas fa-arrow-up me-1"></i>Today's Payments</div>
            <div class="value"><?= Currency::format($daily['payments'], $companyId) ?></div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="summary-card blue">
            <div class="label"><i class="fas fa-coins me-1"></i>Net Cash Today</div>
            <div class="value"><?= Currency::format($daily['net'], $companyId) ?></div>
        </div>
    </div>
</div>

<!-- ── Print Header (hidden on screen) ─────────────────────── -->
<div class="print-only" style="display:none;text-align:center;margin-bottom:16px">
    <h4><?= htmlspecialchars($company['name'] ?? '') ?></h4>
    <p style="margin:0;font-size:12px"><?= htmlspecialchars($company['address'] ?? '') ?></p>
    <h5 style="margin-top:8px">Cash Book — <?= htmlspecialchars($selectedAcc['name'] ?? '') ?></h5>
    <p style="font-size:12px;margin:0">
        Period: <?= date('d M Y', strtotime($fromDate)) ?> to <?= date('d M Y', strtotime($toDate)) ?>
    </p>
</div>

<?php if ($accountId && !empty($statement)): ?>

<!-- ── Statement Table ─────────────────────────────────────── -->
<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center no-print">
        <strong><?= htmlspecialchars($selectedAcc['name'] ?? '') ?></strong>
        <span class="text-muted small">
            <?= date('d M Y', strtotime($fromDate)) ?> – <?= date('d M Y', strtotime($toDate)) ?>
        </span>
    </div>
    <div class="table-responsive">
        <table class="stmt-table">
            <thead>
                <tr>
                    <th style="width:100px">Date</th>
                    <th style="width:120px">Voucher No</th>
                    <th style="width:60px">Type</th>
                    <th>Particulars</th>
                    <th class="text-end" style="width:130px">Receipts (Dr)</th>
                    <th class="text-end" style="width:130px">Payments (Cr)</th>
                    <th class="text-end" style="width:140px">Balance</th>
                </tr>
            </thead>
            <tbody>
                <!-- Opening Balance Row -->
                <tr style="background:#EFF6FF">
                    <td><?= date('d M Y', strtotime($fromDate)) ?></td>
                    <td colspan="3"><strong>Opening Balance</strong></td>
                    <td class="text-end">
                        <?php if ($statement['opening']['side'] === 'Dr'): ?>
                        <span class="dr fw-semibold">
                            <?= Currency::format($statement['opening']['amount'], $companyId) ?>
                        </span>
                        <?php else: ?>&nbsp;<?php endif; ?>
                    </td>
                    <td class="text-end">
                        <?php if ($statement['opening']['side'] === 'Cr'): ?>
                        <span class="cr fw-semibold">
                            <?= Currency::format($statement['opening']['amount'], $companyId) ?>
                        </span>
                        <?php else: ?>&nbsp;<?php endif; ?>
                    </td>
                    <td class="text-end balance">
                        <?= Currency::format($statement['opening']['amount'], $companyId) ?>
                        <small class="<?= $statement['opening']['side']==='Dr'?'dr':'cr' ?>">
                            <?= $statement['opening']['side'] ?>
                        </small>
                    </td>
                </tr>

                <?php if (empty($statement['rows'])): ?>
                <tr>
                    <td colspan="7" class="text-center text-muted py-4">
                        No transactions in this period.
                    </td>
                </tr>
                <?php else: ?>
                <?php foreach ($statement['rows'] as $row): ?>
                <tr>
                    <td><?= date('d M Y', strtotime($row['date'])) ?></td>
                    <td>
                        <a href="../journal/view.php?id=<?= $row['je_id'] ?>"
                           class="text-decoration-none fw-semibold small">
                            <?= htmlspecialchars($row['voucher_no']) ?>
                        </a>
                    </td>
                    <td>
                        <span class="badge bg-secondary" style="font-size:10px">
                            <?= $row['voucher_type'] ?>
                        </span>
                    </td>
                    <td>
                        <?= htmlspecialchars($row['particulars']) ?>
                        <?php if ($row['narration'] && $row['narration'] !== $row['particulars']): ?>
                        <br><small class="text-muted">
                            <?= htmlspecialchars(substr($row['narration'],0,80)) ?>
                        </small>
                        <?php endif; ?>
                    </td>
                    <td class="text-end dr">
                        <?= $row['dr_amount'] > 0
                            ? Currency::format($row['dr_amount'], $companyId)
                            : '' ?>
                    </td>
                    <td class="text-end cr">
                        <?= $row['cr_amount'] > 0
                            ? Currency::format($row['cr_amount'], $companyId)
                            : '' ?>
                    </td>
                    <td class="text-end balance">
                        <?= Currency::format($row['balance'], $companyId) ?>
                        <small class="<?= $row['balance_side']==='Dr'?'dr':'cr' ?>">
                            <?= $row['balance_side'] ?>
                        </small>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
            <tfoot>
                <!-- Totals Row -->
                <tr>
                    <td colspan="4" class="text-end fw-bold">Period Total</td>
                    <td class="text-end dr fw-bold">
                        <?= Currency::format($statement['total_dr'], $companyId) ?>
                    </td>
                    <td class="text-end cr fw-bold">
                        <?= Currency::format($statement['total_cr'], $companyId) ?>
                    </td>
                    <td></td>
                </tr>
                <!-- Closing Balance -->
                <tr style="background:#F0FDF4">
                    <td colspan="4" class="fw-bold">Closing Balance</td>
                    <td class="text-end">
                        <?php if ($statement['closing']['side'] === 'Dr'): ?>
                        <span class="dr fw-bold">
                            <?= Currency::format($statement['closing']['amount'], $companyId) ?>
                        </span>
                        <?php endif; ?>
                    </td>
                    <td class="text-end">
                        <?php if ($statement['closing']['side'] === 'Cr'): ?>
                        <span class="cr fw-bold">
                            <?= Currency::format($statement['closing']['amount'], $companyId) ?>
                        </span>
                        <?php endif; ?>
                    </td>
                    <td class="text-end balance fw-bold fs-6">
                        <?= Currency::format($statement['closing']['amount'], $companyId) ?>
                        <small class="<?= $statement['closing']['side']==='Dr'?'dr':'cr' ?>">
                            <?= $statement['closing']['side'] ?>
                        </small>
                    </td>
                </tr>
            </tfoot>
        </table>
    </div>
</div>

<?php elseif (empty($cashAccounts)): ?>
<div class="alert alert-warning">
    <i class="fas fa-exclamation-triangle me-2"></i>
    No cash accounts found. Go to <strong>Chart of Accounts</strong> and mark an account
    as a <em>Cash Account</em>.
</div>
<?php endif; ?>

<style>
@media print {
    .print-only { display:block !important; }
    .stmt-table th { color:#fff; background:#333 !important; -webkit-print-color-adjust:exact; }
}
</style>

<?php include '../../templates/footer.php'; ?>
