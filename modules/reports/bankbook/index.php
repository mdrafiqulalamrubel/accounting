<?php
require_once '../../../config/config.php';
require_once '../../../core/Database.php';
require_once '../../../core/Auth.php';
require_once '../../../core/Currency.php';
require_once '../../../core/Company.php';
require_once '../Report.php';

Auth::check();
$companyId = Auth::companyId();
$company   = Company::getCurrent();

$fromDate  = $_GET['from_date']  ?? date('Y-m-01');
$toDate    = $_GET['to_date']    ?? date('Y-m-t');
$accountId = !empty($_GET['account_id']) ? (int)$_GET['account_id'] : null;
$branchId  = !empty($_GET['branch_id'])  ? (int)$_GET['branch_id']  : null;

$bankAccounts = Report::getBankAccounts($companyId);
$branches     = Company::getBranches($companyId);
$bookData     = Report::getBankBook($companyId, $fromDate, $toDate, $accountId, $branchId);

include '../../../templates/header.php';
?>

<!-- Top Bar -->
<div class="d-flex justify-content-between align-items-center mb-3 no-print">
    <h1 class="mb-0"><i class="fas fa-university text-primary me-2"></i>Bank Book</h1>
    <div class="d-flex gap-2">
        <button class="btn btn-outline-primary btn-sm" onclick="window.print()">
            <i class="fas fa-print"></i> Print
        </button>
        <a href="export.php?<?= http_build_query($_GET) ?>" class="btn btn-outline-success btn-sm">
            <i class="fas fa-file-csv"></i> Export CSV
        </a>
    </div>
</div>

<!-- Filter Card -->
<div class="card mb-3 no-print">
    <div class="card-body py-2">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-md-2">
                <label class="form-label small mb-1">From Date</label>
                <input type="date" name="from_date" class="form-control form-control-sm"
                       value="<?= htmlspecialchars($fromDate) ?>">
            </div>
            <div class="col-md-2">
                <label class="form-label small mb-1">To Date</label>
                <input type="date" name="to_date" class="form-control form-control-sm"
                       value="<?= htmlspecialchars($toDate) ?>">
            </div>
            <div class="col-md-3">
                <label class="form-label small mb-1">Bank Account</label>
                <select name="account_id" class="form-select form-select-sm">
                    <option value="">All Bank Accounts</option>
                    <?php foreach ($bankAccounts as $acc): ?>
                    <option value="<?= $acc['id'] ?>"
                            <?= $accountId === (int)$acc['id'] ? 'selected' : '' ?>>
                        <?= htmlspecialchars($acc['code'] . ' — ' . $acc['name']) ?>
                        <?php if ($acc['bank_name']): ?>
                            (<?= htmlspecialchars($acc['bank_name']) ?>)
                        <?php endif; ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php if ($branches): ?>
            <div class="col-md-2">
                <label class="form-label small mb-1">Branch</label>
                <select name="branch_id" class="form-select form-select-sm">
                    <option value="">All Branches</option>
                    <?php foreach ($branches as $br): ?>
                    <option value="<?= $br['id'] ?>"
                            <?= $branchId === (int)$br['id'] ? 'selected' : '' ?>>
                        <?= htmlspecialchars($br['name']) ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php endif; ?>
            <div class="col-auto">
                <button type="submit" class="btn btn-sm btn-primary">
                    <i class="fas fa-filter"></i> Filter
                </button>
                <a href="index.php" class="btn btn-sm btn-outline-secondary ms-1">Reset</a>
            </div>
        </form>
    </div>
</div>

<!-- PRINT HEADER -->
<div class="print-header text-center mb-4">
    <h4 class="mb-0"><?= htmlspecialchars($company['name'] ?? APP_NAME) ?></h4>
    <?php if (!empty($company['address'])): ?>
    <small><?= htmlspecialchars($company['address']) ?></small><br>
    <?php endif; ?>
    <h5 class="mt-2 mb-0">Bank Book</h5>
    <small>Period: <?= date('d M Y', strtotime($fromDate)) ?> — <?= date('d M Y', strtotime($toDate)) ?></small>
</div>

<!-- BANK BOOK STATEMENTS -->
<?php if (empty($bookData)): ?>
<div class="alert alert-info">
    <i class="fas fa-info-circle"></i>
    No bank accounts found or no transactions in the selected period.
    <?php if (empty($bankAccounts)): ?>
    <br>Tip: Mark accounts as <strong>Bank</strong> (is_bank = 1) in the Chart of Accounts.
    <?php endif; ?>
</div>
<?php else: ?>

<?php foreach ($bookData as $accId => $data):
    $accInfo = Database::fetchOne(
        'SELECT code, name, bank_name, bank_account_no FROM chart_of_accounts WHERE id = ?',
        [$accId]
    );
?>
<div class="card mb-4 statement-card">
    <!-- Account Header -->
    <div class="card-header bg-primary text-white">
        <div class="d-flex justify-content-between align-items-center">
            <div>
                <strong><?= htmlspecialchars($accInfo['name'] ?? 'Bank Account') ?></strong>
                <span class="ms-2 opacity-75 small"><?= htmlspecialchars($accInfo['code'] ?? '') ?></span>
                <?php if (!empty($accInfo['bank_name'])): ?>
                <span class="ms-3 opacity-75 small">
                    <i class="fas fa-building-columns"></i>
                    <?= htmlspecialchars($accInfo['bank_name']) ?>
                    <?php if (!empty($accInfo['bank_account_no'])): ?>
                    &nbsp;|&nbsp; A/C: <?= htmlspecialchars($accInfo['bank_account_no']) ?>
                    <?php endif; ?>
                </span>
                <?php endif; ?>
            </div>
            <span class="badge bg-white text-primary">Bank Account</span>
        </div>
    </div>

    <div class="card-body p-0">
        <table class="table table-sm table-bordered mb-0 statement-table">
            <thead class="table-light">
                <tr>
                    <th style="width:90px">Date</th>
                    <th style="width:110px">Voucher No</th>
                    <th style="width:60px">Type</th>
                    <th>Particulars / Narration</th>
                    <th style="width:80px" class="text-center">Cheque/Ref</th>
                    <th style="width:120px" class="text-end">Receipts (Dr)</th>
                    <th style="width:120px" class="text-end">Payments (Cr)</th>
                    <th style="width:130px" class="text-end">Balance</th>
                </tr>
            </thead>
            <tbody>
                <!-- Opening Balance -->
                <tr class="table-warning fw-semibold">
                    <td><?= date('d M Y', strtotime($fromDate)) ?></td>
                    <td colspan="3"><em>Opening Balance</em></td>
                    <td></td>
                    <td class="text-end">
                        <?php if ($data['opening_side'] === 'Dr'): ?>
                            <?= Currency::format(abs($data['opening_bal']), $companyId) ?>
                        <?php endif; ?>
                    </td>
                    <td class="text-end">
                        <?php if ($data['opening_side'] === 'Cr'): ?>
                            <?= Currency::format(abs($data['opening_bal']), $companyId) ?>
                        <?php endif; ?>
                    </td>
                    <td class="text-end">
                        <?= Currency::format(abs($data['opening_bal']), $companyId) ?>
                        <span class="badge <?= $data['opening_side']==='Dr'?'bg-success':'bg-danger' ?> ms-1">
                            <?= $data['opening_side'] ?>
                        </span>
                    </td>
                </tr>

                <!-- Transactions -->
                <?php if (empty($data['rows'])): ?>
                <tr>
                    <td colspan="8" class="text-center text-muted py-3">
                        <em>No transactions in this period</em>
                    </td>
                </tr>
                <?php else: ?>
                <?php foreach ($data['rows'] as $row): ?>
                <tr>
                    <td class="text-nowrap"><?= date('d M Y', strtotime($row['entry_date'])) ?></td>
                    <td>
                        <a href="../../journal/view.php?id=<?= $row['journal_entry_id'] ?>"
                           class="text-decoration-none fw-medium no-print-link">
                            <?= htmlspecialchars($row['voucher_no']) ?>
                        </a>
                        <span class="print-only"><?= htmlspecialchars($row['voucher_no']) ?></span>
                    </td>
                    <td><span class="badge bg-secondary"><?= htmlspecialchars($row['voucher_type']) ?></span></td>
                    <td><?= htmlspecialchars($row['line_narration'] ?: $row['je_narration'] ?: '—') ?></td>
                    <td class="text-center text-muted small">
                        <?= htmlspecialchars($row['reference'] ?? '') ?>
                    </td>
                    <td class="text-end <?= $row['dr_amount'] > 0 ? 'text-success fw-medium' : 'text-muted' ?>">
                        <?= $row['dr_amount'] > 0 ? Currency::format($row['dr_amount'], $companyId) : '' ?>
                    </td>
                    <td class="text-end <?= $row['cr_amount'] > 0 ? 'text-danger fw-medium' : 'text-muted' ?>">
                        <?= $row['cr_amount'] > 0 ? Currency::format($row['cr_amount'], $companyId) : '' ?>
                    </td>
                    <td class="text-end">
                        <?= Currency::format(abs($row['running_balance']), $companyId) ?>
                        <span class="badge <?= $row['balance_side']==='Dr'?'bg-success':'bg-danger' ?> ms-1">
                            <?= $row['balance_side'] ?>
                        </span>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
            <tfoot>
                <tr class="table-secondary fw-bold">
                    <td colspan="4" class="text-end">Period Total</td>
                    <td></td>
                    <td class="text-end text-success"><?= Currency::format($data['total_dr'], $companyId) ?></td>
                    <td class="text-end text-danger"><?= Currency::format($data['total_cr'], $companyId) ?></td>
                    <td></td>
                </tr>
                <tr class="table-dark fw-bold">
                    <td><?= date('d M Y', strtotime($toDate)) ?></td>
                    <td colspan="3"><em>Closing Balance</em></td>
                    <td></td>
                    <td class="text-end">
                        <?php if ($data['closing_side'] === 'Dr'): ?>
                            <?= Currency::format(abs($data['closing_bal']), $companyId) ?>
                        <?php endif; ?>
                    </td>
                    <td class="text-end">
                        <?php if ($data['closing_side'] === 'Cr'): ?>
                            <?= Currency::format(abs($data['closing_bal']), $companyId) ?>
                        <?php endif; ?>
                    </td>
                    <td class="text-end">
                        <?= Currency::format(abs($data['closing_bal']), $companyId) ?>
                        <span class="badge <?= $data['closing_side']==='Dr'?'bg-success':'bg-danger' ?> ms-1">
                            <?= $data['closing_side'] ?>
                        </span>
                    </td>
                </tr>
            </tfoot>
        </table>
    </div>
</div>
<?php endforeach; ?>
<?php endif; ?>

<style>
@media print {
    .no-print              { display: none !important; }
    .print-header          { display: block !important; }
    .card                  { border: 1px solid #999 !important; box-shadow: none !important; page-break-inside: avoid; }
    .card-header           { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    a.no-print-link        { display: none; }
    .print-only            { display: inline !important; }
    body                   { font-size: 11px; }
}
@media screen {
    .print-header { display: none; }
    .print-only   { display: none; }
}
.statement-table th, .statement-table td { font-size: 0.82rem; vertical-align: middle; }
.statement-card { box-shadow: 0 1px 6px rgba(0,0,0,.08); }
</style>

<?php include '../../../templates/footer.php'; ?>
