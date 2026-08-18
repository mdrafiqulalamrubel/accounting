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

$accountId = (int)($_GET['id'] ?? 0);
if (!$accountId) {
    header('Location: index.php');
    exit;
}

$fromDate = $_GET['from_date'] ?? date('Y-m-01');
$toDate   = $_GET['to_date']   ?? date('Y-m-t');
$branchId = !empty($_GET['branch_id']) ? (int)$_GET['branch_id'] : null;

$ledger   = Report::getLedger($companyId, $accountId, $fromDate, $toDate, $branchId);
if (empty($ledger)) {
    header('Location: index.php');
    exit;
}

$account  = $ledger['account'];
$branches = Company::getBranches($companyId);

include '../../../templates/header.php';
?>

<!-- Navigation & Actions -->
<div class="d-flex justify-content-between align-items-center mb-3 no-print">
    <div class="d-flex align-items-center gap-2">
        <a href="index.php?from_date=<?= urlencode($fromDate) ?>&to_date=<?= urlencode($toDate) ?>"
           class="btn btn-outline-secondary btn-sm">
            <i class="fas fa-arrow-left"></i> Back to Ledger Book
        </a>
        <h5 class="mb-0 ms-2">
            <code class="text-muted"><?= htmlspecialchars($account['code']) ?></code>
            <?= htmlspecialchars($account['name']) ?>
        </h5>
    </div>
    <div class="d-flex gap-2">
        <button class="btn btn-outline-primary btn-sm" onclick="window.print()">
            <i class="fas fa-print"></i> Print
        </button>
        <a href="export.php?id=<?= $accountId ?>&from_date=<?= urlencode($fromDate) ?>&to_date=<?= urlencode($toDate) ?>"
           class="btn btn-outline-success btn-sm">
            <i class="fas fa-file-csv"></i> Export CSV
        </a>
    </div>
</div>

<!-- Date / Branch Filter -->
<div class="card mb-3 no-print">
    <div class="card-body py-2">
        <form method="GET" class="row g-2 align-items-end">
            <input type="hidden" name="id" value="<?= $accountId ?>">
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
                    <i class="fas fa-filter"></i> Apply
                </button>
            </div>
        </form>
    </div>
</div>

<!-- PRINT HEADER -->
<div class="print-header text-center mb-3">
    <h4 class="mb-0"><?= htmlspecialchars($company['name'] ?? APP_NAME) ?></h4>
    <?php if (!empty($company['address'])): ?>
    <small><?= htmlspecialchars($company['address']) ?></small><br>
    <?php endif; ?>
    <h5 class="mt-2 mb-0">General Ledger</h5>
    <strong><?= htmlspecialchars($account['code'] . ' — ' . $account['name']) ?></strong><br>
    <small>Period: <?= date('d M Y', strtotime($fromDate)) ?> — <?= date('d M Y', strtotime($toDate)) ?></small>
</div>

<!-- Account Info Bar -->
<div class="row g-3 mb-3">
    <div class="col-md-3">
        <div class="card border-start border-4 border-warning h-100">
            <div class="card-body py-2">
                <div class="text-muted small">Account Type</div>
                <div class="fw-bold"><?= htmlspecialchars($account['type_name']) ?></div>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card border-start border-4 border-info h-100">
            <div class="card-body py-2">
                <div class="text-muted small">Opening Balance</div>
                <div class="fw-bold <?= $ledger['opening_side']==='Dr'?'text-success':'text-danger' ?>">
                    <?= Currency::format(abs($ledger['opening_bal']), $companyId) ?>
                    <span class="badge <?= $ledger['opening_side']==='Dr'?'bg-success':'bg-danger' ?>">
                        <?= $ledger['opening_side'] ?>
                    </span>
                </div>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card border-start border-4 border-success h-100">
            <div class="card-body py-2">
                <div class="text-muted small">Total Debit / Credit</div>
                <div class="fw-bold">
                    <span class="text-success"><?= Currency::format($ledger['total_dr'], $companyId) ?></span>
                    &nbsp;/&nbsp;
                    <span class="text-danger"><?= Currency::format($ledger['total_cr'], $companyId) ?></span>
                </div>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card border-start border-4 border-primary h-100">
            <div class="card-body py-2">
                <div class="text-muted small">Closing Balance</div>
                <div class="fw-bold <?= $ledger['closing_side']==='Dr'?'text-success':'text-danger' ?>">
                    <?= Currency::format(abs($ledger['closing_bal']), $companyId) ?>
                    <span class="badge <?= $ledger['closing_side']==='Dr'?'bg-success':'bg-danger' ?>">
                        <?= $ledger['closing_side'] ?>
                    </span>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Ledger Statement Table -->
<div class="card statement-card">
    <div class="card-header bg-warning text-dark d-flex justify-content-between">
        <strong>
            <?= htmlspecialchars($account['code']) ?> — <?= htmlspecialchars($account['name']) ?>
        </strong>
        <span class="small">
            <?= date('d M Y', strtotime($fromDate)) ?> to <?= date('d M Y', strtotime($toDate)) ?>
        </span>
    </div>
    <div class="card-body p-0">
        <table class="table table-sm table-bordered mb-0 statement-table">
            <thead class="table-light">
                <tr>
                    <th style="width:90px">Date</th>
                    <th style="width:120px">Voucher No</th>
                    <th style="width:60px">Type</th>
                    <th>Particulars / Narration</th>
                    <th style="width:80px" class="text-center">Reference</th>
                    <th style="width:120px" class="text-end">Debit</th>
                    <th style="width:120px" class="text-end">Credit</th>
                    <th style="width:130px" class="text-end">Balance</th>
                </tr>
            </thead>
            <tbody>
                <!-- Opening Balance -->
                <tr class="table-warning fw-semibold">
                    <td><?= date('d M Y', strtotime($fromDate)) ?></td>
                    <td colspan="3"><em>Balance Brought Forward (Opening)</em></td>
                    <td></td>
                    <td class="text-end">
                        <?php if ($ledger['opening_side'] === 'Dr'): ?>
                            <?= Currency::format(abs($ledger['opening_bal']), $companyId) ?>
                        <?php endif; ?>
                    </td>
                    <td class="text-end">
                        <?php if ($ledger['opening_side'] === 'Cr'): ?>
                            <?= Currency::format(abs($ledger['opening_bal']), $companyId) ?>
                        <?php endif; ?>
                    </td>
                    <td class="text-end">
                        <?= Currency::format(abs($ledger['opening_bal']), $companyId) ?>
                        <span class="badge <?= $ledger['opening_side']==='Dr'?'bg-success':'bg-danger' ?> ms-1">
                            <?= $ledger['opening_side'] ?>
                        </span>
                    </td>
                </tr>

                <!-- Transaction Rows -->
                <?php if (empty($ledger['rows'])): ?>
                <tr>
                    <td colspan="8" class="text-center text-muted py-4">
                        <em>No transactions in this period</em>
                    </td>
                </tr>
                <?php else: ?>
                <?php foreach ($ledger['rows'] as $row): ?>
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
                <!-- Period Totals -->
                <tr class="table-secondary fw-bold">
                    <td colspan="4" class="text-end">Period Total</td>
                    <td></td>
                    <td class="text-end text-success"><?= Currency::format($ledger['total_dr'], $companyId) ?></td>
                    <td class="text-end text-danger"><?= Currency::format($ledger['total_cr'], $companyId) ?></td>
                    <td></td>
                </tr>
                <!-- Closing / Carried Forward -->
                <tr class="table-dark fw-bold">
                    <td><?= date('d M Y', strtotime($toDate)) ?></td>
                    <td colspan="3"><em>Balance Carried Forward (Closing)</em></td>
                    <td></td>
                    <td class="text-end">
                        <?php if ($ledger['closing_side'] === 'Dr'): ?>
                            <?= Currency::format(abs($ledger['closing_bal']), $companyId) ?>
                        <?php endif; ?>
                    </td>
                    <td class="text-end">
                        <?php if ($ledger['closing_side'] === 'Cr'): ?>
                            <?= Currency::format(abs($ledger['closing_bal']), $companyId) ?>
                        <?php endif; ?>
                    </td>
                    <td class="text-end">
                        <?= Currency::format(abs($ledger['closing_bal']), $companyId) ?>
                        <span class="badge <?= $ledger['closing_side']==='Dr'?'bg-success':'bg-danger' ?> ms-1">
                            <?= $ledger['closing_side'] ?>
                        </span>
                    </td>
                </tr>
            </tfoot>
        </table>
    </div>
</div>

<!-- Signature Block (print only) -->
<div class="print-only mt-5 pt-3">
    <div class="row">
        <div class="col-4 text-center"><div class="border-top pt-2">Prepared By</div></div>
        <div class="col-4 text-center"><div class="border-top pt-2">Checked By</div></div>
        <div class="col-4 text-center"><div class="border-top pt-2">Authorized By</div></div>
    </div>
</div>

<style>
@media print {
    .no-print              { display: none !important; }
    .print-header          { display: block !important; }
    .print-only            { display: block !important; }
    a.no-print-link        { display: none; }
    .card                  { border: 1px solid #999 !important; box-shadow: none !important; }
    .card-header           { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    body                   { font-size: 11px; }
}
@media screen {
    .print-header { display: none; }
    .print-only   { display: none; }
}
.statement-table th, .statement-table td { font-size: 0.82rem; vertical-align: middle; }
.statement-card  { box-shadow: 0 1px 8px rgba(0,0,0,.1); }
</style>

<?php include '../../../templates/footer.php'; ?>
