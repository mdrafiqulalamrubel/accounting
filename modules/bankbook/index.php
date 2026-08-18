<?php
/**
 * modules/bankbook/index.php
 * Bank Book — statement-style report
 */
require_once '../../config/config.php';
require_once 'BankBook.php';

Auth::check();
$companyId = Auth::companyId();
$pageTitle = 'Bank Book';

$fromDate  = $_GET['from_date']  ?? date('Y-m-01');
$toDate    = $_GET['to_date']    ?? date('Y-m-t');
$accountId = (int)($_GET['account_id'] ?? 0);

$bankAccounts = BankBook::getBankAccounts($companyId);
if (!$accountId && !empty($bankAccounts)) {
    $accountId = (int)$bankAccounts[0]['id'];
}

$statement   = [];
$selectedAcc = null;

if ($accountId) {
    $statement = BankBook::buildStatement($accountId, $companyId, $fromDate, $toDate);
    foreach ($bankAccounts as $a) {
        if ((int)$a['id'] === $accountId) { $selectedAcc = $a; break; }
    }
}

$company = Company::getCurrent();
include '../../templates/header.php';
?>

<div class="page-header no-print">
    <h1><i class="fas fa-university me-2 text-primary"></i>Bank Book</h1>
    <div class="d-flex gap-2">
        <a href="../reconciliation/index.php?account_id=<?= $accountId ?>"
           class="btn btn-outline-warning btn-sm">
            <i class="fas fa-arrows-rotate"></i> Reconcile
        </a>
        <button class="btn btn-outline-secondary btn-sm" onclick="window.print()">
            <i class="fas fa-print"></i> Print
        </button>
        <a href="export.php?<?= http_build_query($_GET) ?>" class="btn btn-outline-success btn-sm">
            <i class="fas fa-file-csv"></i> Export CSV
        </a>
    </div>
</div>

<!-- Filters -->
<div class="card mb-3 no-print">
    <div class="card-body py-2">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-md-3">
                <label class="form-label small mb-1">Bank Account</label>
                <select name="account_id" class="form-select form-select-sm">
                    <?php foreach ($bankAccounts as $a): ?>
                    <option value="<?= $a['id'] ?>" <?= $a['id']==$accountId?'selected':'' ?>>
                        <?= htmlspecialchars($a['code'].' — '.$a['name'])?>
                        <?= $a['bank_name'] ? ' ('.$a['bank_name'].')' : '' ?>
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
            <div class="col-auto">
                <?php
                $ranges = [
                    'Today'      => [date('Y-m-d'), date('Y-m-d')],
                    'This Month' => [date('Y-m-01'), date('Y-m-t')],
                    'Last Month' => [date('Y-m-01',strtotime('first day of last month')),
                                     date('Y-m-t', strtotime('last day of last month'))],
                    'This Year'  => [date('Y-01-01'), date('Y-12-31')],
                ];
                foreach ($ranges as $label => [$f, $t]): ?>
                <a href="?account_id=<?= $accountId ?>&from_date=<?= $f ?>&to_date=<?= $t ?>"
                   class="btn btn-outline-secondary btn-sm"><?= $label ?></a>
                <?php endforeach; ?>
            </div>
        </form>
    </div>
</div>

<?php if ($selectedAcc): ?>
<!-- Bank Account Info Card -->
<div class="row g-3 mb-3 no-print">
    <div class="col-md-4">
        <div class="summary-card blue">
            <div class="label">Bank</div>
            <div style="font-size:16px;font-weight:600">
                <?= htmlspecialchars($selectedAcc['bank_name'] ?? $selectedAcc['name']) ?>
            </div>
            <?php if ($selectedAcc['bank_account_no']): ?>
            <div class="text-muted small">A/C: <?= htmlspecialchars($selectedAcc['bank_account_no']) ?></div>
            <?php endif; ?>
        </div>
    </div>
    <div class="col-md-4">
        <div class="summary-card green">
            <div class="label">Total Receipts (Dr)</div>
            <div class="value"><?= Currency::format($statement['total_dr'], $companyId) ?></div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="summary-card red">
            <div class="label">Total Payments (Cr)</div>
            <div class="value"><?= Currency::format($statement['total_cr'], $companyId) ?></div>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Print Header -->
<div class="print-only" style="display:none;text-align:center;margin-bottom:16px">
    <h4><?= htmlspecialchars($company['name'] ?? '') ?></h4>
    <p style="margin:0;font-size:12px"><?= htmlspecialchars($company['address'] ?? '') ?></p>
    <h5 style="margin-top:8px">Bank Book — <?= htmlspecialchars($selectedAcc['name'] ?? '') ?></h5>
    <?php if ($selectedAcc && $selectedAcc['bank_name']): ?>
    <p style="font-size:12px;margin:0">
        <?= htmlspecialchars($selectedAcc['bank_name']) ?>
        <?= $selectedAcc['bank_account_no'] ? ' | A/C: '.$selectedAcc['bank_account_no'] : '' ?>
    </p>
    <?php endif; ?>
    <p style="font-size:12px;margin:4px 0 0">
        Period: <?= date('d M Y',strtotime($fromDate)) ?> to <?= date('d M Y',strtotime($toDate)) ?>
    </p>
</div>

<?php if ($accountId && !empty($statement)): ?>
<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center no-print">
        <strong><?= htmlspecialchars($selectedAcc['name'] ?? '') ?></strong>
        <span class="text-muted small">
            <?= date('d M Y',strtotime($fromDate)) ?> – <?= date('d M Y',strtotime($toDate)) ?>
        </span>
    </div>
    <div class="table-responsive">
        <table class="stmt-table">
            <thead>
                <tr>
                    <th style="width:100px">Date</th>
                    <th style="width:120px">Voucher No</th>
                    <th style="width:60px">Type</th>
                    <th style="width:130px">Cheque / Ref</th>
                    <th>Particulars</th>
                    <th class="text-end" style="width:130px">Receipts (Dr)</th>
                    <th class="text-end" style="width:130px">Payments (Cr)</th>
                    <th class="text-end" style="width:140px">Balance</th>
                </tr>
            </thead>
            <tbody>
                <!-- Opening Balance -->
                <tr style="background:#EFF6FF">
                    <td><?= date('d M Y',strtotime($fromDate)) ?></td>
                    <td colspan="4"><strong>Opening Balance</strong></td>
                    <td class="text-end">
                        <?= $statement['opening']['side']==='Dr'
                            ? '<span class="dr fw-semibold">'.Currency::format($statement['opening']['amount'],$companyId).'</span>'
                            : '' ?>
                    </td>
                    <td class="text-end">
                        <?= $statement['opening']['side']==='Cr'
                            ? '<span class="cr fw-semibold">'.Currency::format($statement['opening']['amount'],$companyId).'</span>'
                            : '' ?>
                    </td>
                    <td class="text-end balance">
                        <?= Currency::format($statement['opening']['amount'],$companyId) ?>
                        <small class="<?= $statement['opening']['side']==='Dr'?'dr':'cr' ?>">
                            <?= $statement['opening']['side'] ?>
                        </small>
                    </td>
                </tr>

                <?php if (empty($statement['rows'])): ?>
                <tr>
                    <td colspan="8" class="text-center text-muted py-4">
                        No bank transactions in this period.
                    </td>
                </tr>
                <?php else: ?>
                <?php foreach ($statement['rows'] as $row): ?>
                <tr>
                    <td><?= date('d M Y',strtotime($row['date'])) ?></td>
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
                    <td class="small text-muted"><?= htmlspecialchars($row['cheque_ref'] ?? '') ?></td>
                    <td>
                        <?= htmlspecialchars($row['particulars']) ?>
                        <?php if ($row['narration'] && $row['narration'] !== $row['particulars']): ?>
                        <br><small class="text-muted"><?= htmlspecialchars(substr($row['narration'],0,80)) ?></small>
                        <?php endif; ?>
                    </td>
                    <td class="text-end dr">
                        <?= $row['dr_amount']>0 ? Currency::format($row['dr_amount'],$companyId) : '' ?>
                    </td>
                    <td class="text-end cr">
                        <?= $row['cr_amount']>0 ? Currency::format($row['cr_amount'],$companyId) : '' ?>
                    </td>
                    <td class="text-end balance">
                        <?= Currency::format($row['balance'],$companyId) ?>
                        <small class="<?= $row['balance_side']==='Dr'?'dr':'cr' ?>">
                            <?= $row['balance_side'] ?>
                        </small>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="5" class="text-end fw-bold">Period Total</td>
                    <td class="text-end dr fw-bold"><?= Currency::format($statement['total_dr'],$companyId) ?></td>
                    <td class="text-end cr fw-bold"><?= Currency::format($statement['total_cr'],$companyId) ?></td>
                    <td></td>
                </tr>
                <tr style="background:#F0FDF4">
                    <td colspan="5" class="fw-bold">Closing Balance</td>
                    <td class="text-end">
                        <?= $statement['closing']['side']==='Dr'
                            ? '<span class="dr fw-bold">'.Currency::format($statement['closing']['amount'],$companyId).'</span>' : '' ?>
                    </td>
                    <td class="text-end">
                        <?= $statement['closing']['side']==='Cr'
                            ? '<span class="cr fw-bold">'.Currency::format($statement['closing']['amount'],$companyId).'</span>' : '' ?>
                    </td>
                    <td class="text-end balance fw-bold fs-6">
                        <?= Currency::format($statement['closing']['amount'],$companyId) ?>
                        <small class="<?= $statement['closing']['side']==='Dr'?'dr':'cr' ?>">
                            <?= $statement['closing']['side'] ?>
                        </small>
                    </td>
                </tr>
            </tfoot>
        </table>
    </div>
</div>

<?php elseif (empty($bankAccounts)): ?>
<div class="alert alert-warning">
    <i class="fas fa-exclamation-triangle me-2"></i>
    No bank accounts found. In <strong>Chart of Accounts</strong>, mark an account as a Bank Account.
</div>
<?php endif; ?>

<style>
@media print { .print-only { display:block !important; } }
</style>
<?php include '../../templates/footer.php'; ?>
