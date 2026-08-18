<?php
/**
 * modules/reconciliation/view.php
 * Work on a specific bank reconciliation — match & clear transactions
 */
require_once '../../config/config.php';
require_once 'Reconciliation.php';

Auth::check();
$companyId = Auth::companyId();
$pageTitle = 'Bank Reconciliation';
$id        = (int)($_GET['id'] ?? 0);

if (!$id) { header('Location: index.php'); exit; }

// Handle AJAX toggle clear
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    $action = $_POST['action'] ?? '';

    if ($action === 'toggle_clear') {
        try {
            Reconciliation::toggleClear(
                (int)$_POST['reconciliation_id'],
                (int)$_POST['line_id'],
                (bool)(int)$_POST['cleared'],
                $_POST['statement_ref'] ?? '',
                $_POST['cleared_date']  ?? ''
            );
            echo json_encode(['ok' => true]);
        } catch (Exception $e) {
            echo json_encode(['ok' => false, 'msg' => $e->getMessage()]);
        }
        exit;
    }

    if ($action === 'mark_reconciled') {
        try {
            $recon = Reconciliation::find($id, $companyId);
            $summary = Reconciliation::getSummary(
                $id, (int)$recon['account_id'], $companyId,
                $recon['period_start'], $recon['period_end'],
                (float)$recon['statement_balance']
            );
            if (!$summary['is_reconciled']) {
                echo json_encode(['ok' => false, 'msg' => sprintf(
                    'Cannot reconcile. Difference is %s. Clear all matching items first.',
                    number_format(abs($summary['difference']), 2)
                )]);
            } else {
                Reconciliation::markReconciled($id, $companyId, $summary['book_balance']);
                echo json_encode(['ok' => true, 'msg' => 'Reconciliation completed successfully!']);
            }
        } catch (Exception $e) {
            echo json_encode(['ok' => false, 'msg' => $e->getMessage()]);
        }
        exit;
    }

    echo json_encode(['ok' => false, 'msg' => 'Unknown action']);
    exit;
}

$recon = Reconciliation::find($id, $companyId);
if (!$recon) { header('Location: index.php'); exit; }

$transactions = Reconciliation::getBookTransactions(
    $id,
    (int)$recon['account_id'],
    $companyId,
    $recon['period_start'],
    $recon['period_end']
);

$summary = Reconciliation::getSummary(
    $id,
    (int)$recon['account_id'],
    $companyId,
    $recon['period_start'],
    $recon['period_end'],
    (float)$recon['statement_balance']
);

$company = Company::getCurrent();
include '../../templates/header.php';
?>

<div class="page-header no-print">
    <div>
        <a href="index.php" class="text-decoration-none text-muted small">
            <i class="fas fa-arrow-left me-1"></i>Back to List
        </a>
        <h1 class="mb-0">
            <i class="fas fa-arrows-rotate me-2 text-warning"></i>
            Bank Reconciliation
        </h1>
        <small class="text-muted">
            <?= htmlspecialchars($recon['account_name']) ?>
            <?= $recon['bank_name'] ? ' — '.$recon['bank_name'] : '' ?> |
            <?= date('d M Y',strtotime($recon['period_start'])) ?> to
            <?= date('d M Y',strtotime($recon['period_end'])) ?>
        </small>
    </div>
    <div class="d-flex gap-2">
        <?php if ($recon['status'] === 'open'): ?>
        <button class="btn btn-success" onclick="markReconciled()">
            <i class="fas fa-check-double"></i> Mark as Reconciled
        </button>
        <?php endif; ?>
        <button class="btn btn-outline-secondary btn-sm" onclick="window.print()">
            <i class="fas fa-print"></i> Print BRS
        </button>
    </div>
</div>

<!-- BRS Summary Cards -->
<div class="row g-3 mb-4">
    <div class="col-md-3">
        <div class="summary-card blue">
            <div class="label">Bank Statement Balance</div>
            <div class="value"><?= Currency::format((float)$recon['statement_balance'], $companyId) ?></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="summary-card">
            <div class="label">Add: Deposits in Transit</div>
            <div class="value text-success">
                + <?= Currency::format($summary['uncleared_dr'], $companyId) ?>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="summary-card">
            <div class="label">Less: Outstanding Cheques</div>
            <div class="value text-danger">
                − <?= Currency::format($summary['uncleared_cr'], $companyId) ?>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="summary-card <?= $summary['is_reconciled'] ? 'green' : 'red' ?>">
            <div class="label">Difference (must be 0)</div>
            <div class="value">
                <?= Currency::format(abs($summary['difference']), $companyId) ?>
                <?php if ($summary['is_reconciled']): ?>
                <i class="fas fa-check-circle text-success ms-2"></i>
                <?php else: ?>
                <i class="fas fa-exclamation-circle text-danger ms-2"></i>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- BRS Formula Box -->
<div class="card mb-4 border-primary">
    <div class="card-header bg-primary text-white">
        <strong><i class="fas fa-calculator me-2"></i>Bank Reconciliation Statement</strong>
        <?php if ($recon['status']==='reconciled'): ?>
        <span class="badge bg-success ms-2">Reconciled</span>
        <?php endif; ?>
    </div>
    <div class="card-body">
        <div class="row">
            <div class="col-md-6">
                <table class="table table-sm mb-0">
                    <tbody>
                        <tr>
                            <td>Balance as per Bank Statement</td>
                            <td class="text-end fw-bold">
                                <?= Currency::format((float)$recon['statement_balance'], $companyId) ?>
                            </td>
                        </tr>
                        <tr class="text-success">
                            <td>Add: Deposits in Transit (Uncleared Dr)</td>
                            <td class="text-end">
                                + <?= Currency::format($summary['uncleared_dr'], $companyId) ?>
                            </td>
                        </tr>
                        <tr class="text-danger">
                            <td>Less: Outstanding Cheques (Uncleared Cr)</td>
                            <td class="text-end">
                                − <?= Currency::format($summary['uncleared_cr'], $companyId) ?>
                            </td>
                        </tr>
                        <tr class="fw-bold" style="border-top:2px solid #333">
                            <td>Adjusted Bank Balance</td>
                            <td class="text-end">
                                <?= Currency::format($summary['adjusted_bank'], $companyId) ?>
                            </td>
                        </tr>
                        <tr class="fw-bold">
                            <td>Balance as per Books</td>
                            <td class="text-end">
                                <?= Currency::format($summary['book_balance'], $companyId) ?>
                            </td>
                        </tr>
                        <tr class="<?= $summary['is_reconciled']?'text-success fw-bold':'text-danger fw-bold' ?>">
                            <td>Difference</td>
                            <td class="text-end">
                                <?= Currency::format(abs($summary['difference']), $companyId) ?>
                                <?= $summary['is_reconciled']
                                    ? ' <i class="fas fa-check"></i>'
                                    : ' ← must be 0' ?>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div class="col-md-6 d-flex align-items-center">
                <div class="alert <?= $summary['is_reconciled']?'alert-success':'alert-info' ?> w-100 mb-0">
                    <?php if ($summary['is_reconciled']): ?>
                    <i class="fas fa-check-circle me-2"></i>
                    <strong>Books and bank statement are reconciled!</strong>
                    All items match perfectly.
                    <?php else: ?>
                    <i class="fas fa-info-circle me-2"></i>
                    <strong>How to reconcile:</strong><br>
                    Tick each transaction that appears in your bank statement.
                    Uncleared <span class="text-success">Dr items</span> = deposits in transit.<br>
                    Uncleared <span class="text-danger">Cr items</span> = outstanding cheques.<br>
                    When difference = 0, click <strong>Mark as Reconciled</strong>.
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Transactions Table -->
<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <strong>Book Transactions — <?= date('d M Y',strtotime($recon['period_start'])) ?> to
            <?= date('d M Y',strtotime($recon['period_end'])) ?>
        </strong>
        <div class="d-flex gap-2">
            <button class="btn btn-sm btn-outline-success" onclick="clearAll()">
                Check All
            </button>
            <button class="btn btn-sm btn-outline-secondary" onclick="uncheckAll()">
                Uncheck All
            </button>
            <span class="badge bg-primary" id="clearedCount">
                <?= count(array_filter($transactions, fn($t)=>$t['is_cleared'])) ?>
                / <?= count($transactions) ?> cleared
            </span>
        </div>
    </div>
    <div class="table-responsive">
        <table class="stmt-table" id="txnTable">
            <thead>
                <tr>
                    <th style="width:50px">
                        <input type="checkbox" id="checkAll" onchange="toggleAll(this.checked)">
                    </th>
                    <th style="width:100px">Date</th>
                    <th style="width:120px">Voucher No</th>
                    <th style="width:100px">Ref / Cheque</th>
                    <th>Particulars</th>
                    <th class="text-end" style="width:130px">Receipts (Dr)</th>
                    <th class="text-end" style="width:130px">Payments (Cr)</th>
                    <th style="width:130px">Stmt Ref</th>
                    <th style="width:110px">Clear Date</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($transactions)): ?>
                <tr>
                    <td colspan="9" class="text-center text-muted py-4">
                        No transactions found for this period.
                    </td>
                </tr>
                <?php else: ?>
                <?php foreach ($transactions as $txn): ?>
                <tr id="row_<?= $txn['line_id'] ?>"
                    class="<?= $txn['is_cleared'] ? 'table-success' : '' ?>">
                    <td class="text-center">
                        <input type="checkbox"
                               class="clear-chk"
                               data-line="<?= $txn['line_id'] ?>"
                               <?= $txn['is_cleared'] ? 'checked' : '' ?>
                               onchange="toggleClear(this)"
                               <?= $recon['status']==='reconciled' ? 'disabled' : '' ?>>
                    </td>
                    <td><?= date('d M Y',strtotime($txn['entry_date'])) ?></td>
                    <td>
                        <a href="../journal/view.php?id=<?= $txn['je_id'] ?>"
                           class="text-decoration-none fw-semibold small">
                            <?= htmlspecialchars($txn['voucher_no']) ?>
                        </a>
                    </td>
                    <td class="small text-muted"><?= htmlspecialchars($txn['cheque_ref'] ?? '') ?></td>
                    <td>
                        <?= htmlspecialchars($txn['particulars'] ?: ($txn['narration'] ?? '')) ?>
                    </td>
                    <td class="text-end dr">
                        <?= $txn['dr_amount']>0 ? Currency::format((float)$txn['dr_amount'],$companyId) : '' ?>
                    </td>
                    <td class="text-end cr">
                        <?= $txn['cr_amount']>0 ? Currency::format((float)$txn['cr_amount'],$companyId) : '' ?>
                    </td>
                    <td>
                        <input type="text" class="form-control form-control-sm stmt-ref"
                               data-line="<?= $txn['line_id'] ?>"
                               value="<?= htmlspecialchars($txn['statement_ref'] ?? '') ?>"
                               placeholder="Ref..."
                               onchange="updateRef(this)"
                               <?= $recon['status']==='reconciled' ? 'disabled' : '' ?>>
                    </td>
                    <td>
                        <input type="date" class="form-control form-control-sm clear-date"
                               data-line="<?= $txn['line_id'] ?>"
                               value="<?= $txn['cleared_date'] ?? '' ?>"
                               onchange="updateClearDate(this)"
                               <?= $recon['status']==='reconciled' ? 'disabled' : '' ?>>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
const RECON_ID = <?= $id ?>;

function toggleClear(chk) {
    const lineId  = chk.dataset.line;
    const cleared = chk.checked ? 1 : 0;
    const row     = document.getElementById('row_' + lineId);
    const stmtRef = row.querySelector('.stmt-ref')?.value || '';
    const clearDt = row.querySelector('.clear-date')?.value || '';

    fetch('', {
        method:'POST',
        headers:{'Content-Type':'application/x-www-form-urlencoded'},
        body: new URLSearchParams({
            action:'toggle_clear',
            reconciliation_id: RECON_ID,
            line_id: lineId,
            cleared: cleared,
            statement_ref: stmtRef,
            cleared_date: clearDt
        })
    })
    .then(r=>r.json())
    .then(res => {
        if (res.ok) {
            row.className = cleared ? 'table-success' : '';
            updateClearedCount();
            reloadSummary();
        } else {
            chk.checked = !chk.checked;
            showToast(res.msg, 'danger');
        }
    });
}

function updateRef(input) {
    const lineId  = input.dataset.line;
    const row     = document.getElementById('row_' + lineId);
    const cleared = row.querySelector('.clear-chk').checked ? 1 : 0;
    if (!cleared) return;

    fetch('', {
        method:'POST',
        headers:{'Content-Type':'application/x-www-form-urlencoded'},
        body: new URLSearchParams({
            action:'toggle_clear', reconciliation_id: RECON_ID,
            line_id: lineId, cleared: 1,
            statement_ref: input.value,
            cleared_date: row.querySelector('.clear-date')?.value || ''
        })
    });
}

function updateClearDate(input) {
    const lineId  = input.dataset.line;
    const row     = document.getElementById('row_' + lineId);
    const cleared = row.querySelector('.clear-chk').checked ? 1 : 0;
    if (!cleared) return;

    fetch('', {
        method:'POST',
        headers:{'Content-Type':'application/x-www-form-urlencoded'},
        body: new URLSearchParams({
            action:'toggle_clear', reconciliation_id: RECON_ID,
            line_id: lineId, cleared: 1,
            statement_ref: row.querySelector('.stmt-ref')?.value || '',
            cleared_date: input.value
        })
    });
}

function clearAll() {
    document.querySelectorAll('.clear-chk:not(:checked):not([disabled])').forEach(chk => {
        chk.checked = true;
        toggleClear(chk);
    });
}

function uncheckAll() {
    document.querySelectorAll('.clear-chk:checked:not([disabled])').forEach(chk => {
        chk.checked = false;
        toggleClear(chk);
    });
}

function toggleAll(checked) {
    document.querySelectorAll('.clear-chk:not([disabled])').forEach(chk => {
        if (chk.checked !== checked) {
            chk.checked = checked;
            toggleClear(chk);
        }
    });
}

function updateClearedCount() {
    const total   = document.querySelectorAll('.clear-chk').length;
    const cleared = document.querySelectorAll('.clear-chk:checked').length;
    document.getElementById('clearedCount').textContent = cleared + ' / ' + total + ' cleared';
}

function reloadSummary() {
    // Lightweight — reload page to refresh BRS formula
    setTimeout(() => location.reload(), 400);
}

function markReconciled() {
    confirmAction('', {action:'mark_reconciled'}, 'Mark this reconciliation as complete?', () => {
        setTimeout(() => location.reload(), 800);
    });
}
</script>

<style>
@media print {
    .no-print { display:none !important; }
    .stmt-table th { background:#333 !important; -webkit-print-color-adjust:exact; }
    input[type="checkbox"], input[type="text"], input[type="date"] { display:none; }
}
</style>
<?php include '../../templates/footer.php'; ?>
