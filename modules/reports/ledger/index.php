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

$fromDate = $_GET['from_date'] ?? date('Y-m-01');
$toDate   = $_GET['to_date']   ?? date('Y-m-t');
$typeCode = $_GET['type_code'] ?? '';
$search   = trim($_GET['search'] ?? '');

$accountTypes = Database::fetchAll('SELECT * FROM account_types ORDER BY sort_order');
$accounts     = Report::getLedgerSummaryList($companyId, $fromDate, $toDate, $typeCode);

// Filter by search
if ($search) {
    $accounts = array_filter($accounts, fn($a) =>
        stripos($a['name'], $search) !== false ||
        stripos($a['code'], $search) !== false
    );
}

include '../../../templates/header.php';
?>

<!-- Top Bar -->
<div class="d-flex justify-content-between align-items-center mb-3 no-print">
    <h1 class="mb-0"><i class="fas fa-book text-warning me-2"></i>Ledger Book</h1>
    <div class="d-flex gap-2">
        <button class="btn btn-outline-primary btn-sm" onclick="window.print()">
            <i class="fas fa-print"></i> Print
        </button>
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
            <div class="col-md-2">
                <label class="form-label small mb-1">Account Type</label>
                <select name="type_code" class="form-select form-select-sm">
                    <option value="">All Types</option>
                    <?php foreach ($accountTypes as $t): ?>
                    <option value="<?= $t['code'] ?>"
                            <?= $typeCode === $t['code'] ? 'selected' : '' ?>>
                        <?= htmlspecialchars($t['name']) ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label small mb-1">Search Account</label>
                <input type="text" name="search" class="form-control form-control-sm"
                       placeholder="Name or code..."
                       value="<?= htmlspecialchars($search) ?>">
            </div>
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
<div class="print-header text-center mb-3">
    <h4 class="mb-0"><?= htmlspecialchars($company['name'] ?? APP_NAME) ?></h4>
    <h5 class="mt-1 mb-0">Ledger Book — Account Summary</h5>
    <small>Period: <?= date('d M Y', strtotime($fromDate)) ?> — <?= date('d M Y', strtotime($toDate)) ?></small>
</div>

<!-- Account Summary Table -->
<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span><strong>Accounts</strong> — Click an account to view its full ledger</span>
        <span class="text-muted small"><?= count($accounts) ?> accounts</span>
    </div>
    <div class="card-body p-0">
        <table class="table table-sm table-bordered table-hover mb-0 ledger-list-table">
            <thead class="table-dark">
                <tr>
                    <th style="width:100px">Code</th>
                    <th>Account Name</th>
                    <th style="width:100px" class="text-center">Type</th>
                    <th style="width:60px" class="text-center">Flags</th>
                    <th style="width:130px" class="text-end">Period Debit</th>
                    <th style="width:130px" class="text-end">Period Credit</th>
                    <th style="width:130px" class="text-end">Net Movement</th>
                    <th style="width:80px" class="text-center no-print">Action</th>
                </tr>
            </thead>
            <tbody>
            <?php
            $prevType  = '';
            $grandDr   = 0.0;
            $grandCr   = 0.0;
            foreach ($accounts as $acc):
                $net = (float)$acc['period_dr'] - (float)$acc['period_cr'];
                $grandDr += (float)$acc['period_dr'];
                $grandCr += (float)$acc['period_cr'];
                // Group separator
                if ($acc['type_code'] !== $prevType):
                    $prevType = $acc['type_code'];
            ?>
                <tr class="table-secondary">
                    <td colspan="8" class="fw-bold small py-1 ps-3">
                        <i class="fas fa-folder-open me-1"></i>
                        <?= htmlspecialchars($acc['type_name']) ?>
                    </td>
                </tr>
            <?php endif; ?>
                <tr>
                    <td><code><?= htmlspecialchars($acc['code']) ?></code></td>
                    <td><?= htmlspecialchars($acc['name']) ?></td>
                    <td class="text-center">
                        <span class="badge bg-light text-dark border"><?= htmlspecialchars($acc['type_code']) ?></span>
                    </td>
                    <td class="text-center">
                        <?php if ($acc['is_cash']): ?>
                            <span class="badge bg-success" title="Cash">Ca</span>
                        <?php endif; ?>
                        <?php if ($acc['is_bank']): ?>
                            <span class="badge bg-primary" title="Bank">Bk</span>
                        <?php endif; ?>
                    </td>
                    <td class="text-end <?= $acc['period_dr'] > 0 ? 'text-success' : 'text-muted' ?>">
                        <?= $acc['period_dr'] > 0 ? Currency::format($acc['period_dr'], $companyId) : '—' ?>
                    </td>
                    <td class="text-end <?= $acc['period_cr'] > 0 ? 'text-danger' : 'text-muted' ?>">
                        <?= $acc['period_cr'] > 0 ? Currency::format($acc['period_cr'], $companyId) : '—' ?>
                    </td>
                    <td class="text-end fw-medium <?= $net >= 0 ? 'text-success' : 'text-danger' ?>">
                        <?= Currency::format(abs($net), $companyId) ?>
                        <small><?= $net >= 0 ? 'Dr' : 'Cr' ?></small>
                    </td>
                    <td class="text-center no-print">
                        <a href="view.php?id=<?= $acc['id'] ?>&from_date=<?= urlencode($fromDate) ?>&to_date=<?= urlencode($toDate) ?>"
                           class="btn btn-xs btn-outline-warning btn-sm py-0 px-2"
                           title="View Ledger">
                            <i class="fas fa-eye"></i>
                        </a>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
            <tfoot>
                <tr class="table-dark fw-bold">
                    <td colspan="4" class="text-end">Grand Total</td>
                    <td class="text-end text-success"><?= Currency::format($grandDr, $companyId) ?></td>
                    <td class="text-end text-danger"><?= Currency::format($grandCr, $companyId) ?></td>
                    <td class="text-end">
                        <?php $grandNet = $grandDr - $grandCr; ?>
                        <?= Currency::format(abs($grandNet), $companyId) ?>
                        <small><?= $grandNet >= 0 ? 'Dr' : 'Cr' ?></small>
                    </td>
                    <td class="no-print"></td>
                </tr>
            </tfoot>
        </table>
    </div>
</div>

<style>
@media print {
    .no-print     { display: none !important; }
    .print-header { display: block !important; }
    .card         { border: 1px solid #999 !important; box-shadow: none !important; }
    body          { font-size: 11px; }
}
@media screen {
    .print-header { display: none; }
}
.ledger-list-table th, .ledger-list-table td { font-size: 0.83rem; vertical-align: middle; }
</style>

<?php include '../../../templates/footer.php'; ?>
