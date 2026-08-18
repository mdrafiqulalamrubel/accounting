<?php
/**
 * modules/ledger/index.php
 * Ledger Books — individual account statement
 */
require_once '../../config/config.php';
require_once 'LedgerBook.php';

Auth::check();
$companyId = Auth::companyId();
$pageTitle = 'Ledger Book';

$fromDate  = $_GET['from_date']  ?? date('Y-m-01');
$toDate    = $_GET['to_date']    ?? date('Y-m-t');
$accountId = (int)($_GET['account_id'] ?? 0);

$statement   = null;
$allAccounts = LedgerBook::getAllAccounts($companyId);
$grouped     = LedgerBook::getGrouped($companyId);

if ($accountId) {
    $statement = LedgerBook::buildStatement($accountId, $companyId, $fromDate, $toDate);
}

$company = Company::getCurrent();
include '../../templates/header.php';
?>

<div class="page-header no-print">
    <h1><i class="fas fa-book me-2 text-warning"></i>Ledger Book</h1>
    <div class="d-flex gap-2">
        <?php if ($statement): ?>
        <button class="btn btn-outline-secondary btn-sm" onclick="window.print()">
            <i class="fas fa-print"></i> Print
        </button>
        <a href="export.php?<?= http_build_query($_GET) ?>" class="btn btn-outline-success btn-sm">
            <i class="fas fa-file-csv"></i> Export CSV
        </a>
        <?php endif; ?>
    </div>
</div>

<!-- Filters -->
<div class="card mb-3 no-print">
    <div class="card-body py-2">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-md-4">
                <label class="form-label small mb-1">Account</label>
                <div class="input-group input-group-sm">
                    <select name="account_id" id="accountSelect" class="form-select form-select-sm">
                        <option value="">— Select Account —</option>
                        <?php foreach ($grouped as $typeName => $accounts): ?>
                        <optgroup label="── <?= htmlspecialchars($typeName) ?> ──">
                            <?php foreach ($accounts as $a): ?>
                            <option value="<?= $a['id'] ?>"
                                    <?= $a['id']==$accountId?'selected':'' ?>>
                                <?= str_repeat('  ',$a['level']-1) ?>
                                <?= htmlspecialchars($a['code'].' — '.$a['name']) ?>
                                <?= $a['is_group'] ? ' [Group]' : '' ?>
                            </option>
                            <?php endforeach; ?>
                        </optgroup>
                        <?php endforeach; ?>
                    </select>
                    <button type="button" class="btn btn-outline-secondary"
                            data-bs-toggle="modal" data-bs-target="#accountChooser">
                        <i class="fas fa-search"></i>
                    </button>
                </div>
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
                    'This Month' => [date('Y-m-01'), date('Y-m-t')],
                    'Last Month' => [date('Y-m-01',strtotime('first day of last month')),
                                     date('Y-m-t', strtotime('last day of last month'))],
                    'This Quarter'=> [date('Y-m-01',mktime(0,0,0,(int)ceil(date('n')/3)*3-2,1)),
                                      date('Y-m-t', mktime(0,0,0,(int)ceil(date('n')/3)*3,  1))],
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

<!-- Print Header -->
<?php if ($statement): ?>
<div class="print-only" style="display:none;text-align:center;margin-bottom:16px">
    <h4><?= htmlspecialchars($company['name'] ?? '') ?></h4>
    <p style="margin:0;font-size:12px"><?= htmlspecialchars($company['address'] ?? '') ?></p>
    <h5 style="margin-top:8px">
        Ledger: <?= htmlspecialchars($statement['account']['code'].' — '.$statement['account']['name']) ?>
    </h5>
    <p style="font-size:12px;margin:0">
        Type: <?= htmlspecialchars($statement['account']['type_name']) ?> |
        Period: <?= date('d M Y',strtotime($fromDate)) ?> to <?= date('d M Y',strtotime($toDate)) ?>
    </p>
</div>

<!-- Account Info Bar -->
<div class="row g-3 mb-3 no-print">
    <div class="col-md-3">
        <div class="summary-card" style="border-left:4px solid #2563EB">
            <div class="label">Account</div>
            <div style="font-size:15px;font-weight:600">
                <?= htmlspecialchars($statement['account']['name']) ?>
            </div>
            <div class="text-muted small">
                <?= htmlspecialchars($statement['account']['code']) ?> |
                <?= htmlspecialchars($statement['account']['type_name']) ?>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="summary-card">
            <div class="label">Opening Balance</div>
            <div class="value <?= $statement['opening']['side']==='Dr'?'text-success':'text-danger' ?>"
                 style="font-size:18px">
                <?= Currency::format($statement['opening']['amount'],$companyId) ?>
                <small><?= $statement['opening']['side'] ?></small>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="summary-card green">
            <div class="label">Total Debit</div>
            <div class="value" style="font-size:18px">
                <?= Currency::format($statement['total_dr'],$companyId) ?>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="summary-card red">
            <div class="label">Total Credit</div>
            <div class="value" style="font-size:18px">
                <?= Currency::format($statement['total_cr'],$companyId) ?>
            </div>
        </div>
    </div>
</div>

<!-- Statement Table -->
<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center no-print">
        <strong>
            <?= htmlspecialchars($statement['account']['code'].' — '.$statement['account']['name']) ?>
        </strong>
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
                    <th style="width:55px">Type</th>
                    <th>Particulars (Contra Account)</th>
                    <th class="text-end" style="width:130px">Debit</th>
                    <th class="text-end" style="width:130px">Credit</th>
                    <th class="text-end" style="width:140px">Balance</th>
                </tr>
            </thead>
            <tbody>
                <!-- Opening Balance -->
                <tr style="background:#EFF6FF;font-weight:600">
                    <td><?= date('d M Y',strtotime($fromDate)) ?></td>
                    <td colspan="3">Opening Balance b/d</td>
                    <td class="text-end">
                        <?= $statement['opening']['side']==='Dr'
                            ? '<span class="dr">'.Currency::format($statement['opening']['amount'],$companyId).'</span>'
                            : '' ?>
                    </td>
                    <td class="text-end">
                        <?= $statement['opening']['side']==='Cr'
                            ? '<span class="cr">'.Currency::format($statement['opening']['amount'],$companyId).'</span>'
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
                    <td colspan="7" class="text-center text-muted py-4">
                        No transactions found for this period.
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
                    <td>
                        <span><?= htmlspecialchars($row['particulars']) ?></span>
                        <?php if ($row['narration'] && $row['narration'] !== $row['particulars']): ?>
                        <br><small class="text-muted">
                            <?= htmlspecialchars(substr($row['narration'],0,100)) ?>
                        </small>
                        <?php endif; ?>
                        <?php if ($row['branch']): ?>
                        <br><small class="badge bg-light text-dark border">
                            <?= htmlspecialchars($row['branch']) ?>
                        </small>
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
                    <td colspan="4" class="text-end fw-bold">Period Total</td>
                    <td class="text-end dr fw-bold">
                        <?= Currency::format($statement['total_dr'],$companyId) ?>
                    </td>
                    <td class="text-end cr fw-bold">
                        <?= Currency::format($statement['total_cr'],$companyId) ?>
                    </td>
                    <td></td>
                </tr>
                <tr style="background:#FFFBEB">
                    <td colspan="4" class="fw-bold">Closing Balance c/d</td>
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

<?php else: ?>
<!-- No account selected -->
<div class="card">
    <div class="card-body text-center py-5">
        <i class="fas fa-book fa-3x text-muted mb-3"></i>
        <h5 class="text-muted">Select an account above to view its ledger statement</h5>
        <p class="text-muted small">You can search by clicking the <i class="fas fa-search"></i> button</p>
    </div>
</div>
<?php endif; ?>

<!-- Account Chooser Modal -->
<div class="modal fade" id="accountChooser" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Select Account</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <input type="text" id="accountSearch" class="form-control mb-3"
                       placeholder="Search by code or name...">
                <div style="max-height:400px;overflow-y:auto">
                    <table class="table table-hover table-sm" id="accountChooserTable">
                        <thead class="table-dark sticky-top">
                            <tr>
                                <th>Code</th>
                                <th>Account Name</th>
                                <th>Type</th>
                                <th>Kind</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($allAccounts as $a): ?>
                            <tr class="chooser-row" style="cursor:pointer"
                                data-id="<?= $a['id'] ?>"
                                data-name="<?= htmlspecialchars($a['code'].' '.$a['name'],ENT_QUOTES) ?>"
                                onclick="selectAccount(<?= $a['id'] ?>, '<?= htmlspecialchars($a['code'].' — '.$a['name'],ENT_QUOTES) ?>')">
                                <td><code><?= htmlspecialchars($a['code']) ?></code></td>
                                <td><?= str_repeat('&nbsp;&nbsp;',$a['level']-1).htmlspecialchars($a['name']) ?></td>
                                <td><small class="text-muted"><?= htmlspecialchars($a['type_name']) ?></small></td>
                                <td>
                                    <?= $a['is_group']
                                        ? '<span class="badge bg-secondary">Group</span>'
                                        : '<span class="badge bg-success">Ledger</span>' ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
// Account chooser search
document.getElementById('accountSearch').addEventListener('input', function() {
    const q = this.value.toLowerCase();
    document.querySelectorAll('.chooser-row').forEach(row => {
        row.style.display = row.dataset.name.toLowerCase().includes(q) ? '' : 'none';
    });
});

function selectAccount(id, name) {
    document.getElementById('accountSelect').value = id;
    bootstrap.Modal.getInstance(document.getElementById('accountChooser')).hide();
    // Auto-submit the filter form
    document.getElementById('accountSelect').closest('form').submit();
}
</script>

<style>
@media print { .print-only { display:block !important; } }
</style>
<?php include '../../templates/footer.php'; ?>
