<?php
/**
 * modules/reconciliation/index.php
 * Bank Reconciliation — list and create new BRS
 */
require_once '../../config/config.php';
require_once 'Reconciliation.php';
require_once '../bankbook/BankBook.php';

Auth::check();
$companyId = Auth::companyId();
$pageTitle = 'Bank Reconciliation';

// Handle create
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'create') {
    header('Content-Type: application/json');
    try {
        $id = Reconciliation::create($_POST, $companyId);
        echo json_encode(['ok' => true, 'id' => $id, 'msg' => 'Reconciliation created.']);
    } catch (Exception $e) {
        echo json_encode(['ok' => false, 'msg' => $e->getMessage()]);
    }
    exit;
}

$reconciliations = Reconciliation::getList($companyId);
$bankAccounts    = BankBook::getBankAccounts($companyId);

include '../../templates/header.php';
?>

<div class="page-header">
    <h1><i class="fas fa-arrows-rotate me-2 text-warning"></i>Bank Reconciliation</h1>
    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#newBrsModal">
        <i class="fas fa-plus"></i> New Reconciliation
    </button>
</div>

<?php if (empty($bankAccounts)): ?>
<div class="alert alert-warning">
    No bank accounts configured. Mark accounts as Bank in Chart of Accounts first.
</div>
<?php else: ?>

<!-- Reconciliation List -->
<div class="card">
    <div class="table-responsive">
        <table class="table table-hover mb-0">
            <thead class="table-dark">
                <tr>
                    <th>Bank Account</th>
                    <th>Period</th>
                    <th class="text-end">Statement Balance</th>
                    <th class="text-end">Book Balance</th>
                    <th class="text-center">Status</th>
                    <th class="text-center">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($reconciliations)): ?>
                <tr>
                    <td colspan="6" class="text-center text-muted py-5">
                        No reconciliations yet. Click <strong>New Reconciliation</strong> to start.
                    </td>
                </tr>
                <?php else: ?>
                <?php foreach ($reconciliations as $r): ?>
                <tr>
                    <td>
                        <strong><?= htmlspecialchars($r['account_name']) ?></strong>
                        <?php if ($r['bank_name']): ?>
                        <br><small class="text-muted"><?= htmlspecialchars($r['bank_name']) ?></small>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?= date('d M Y',strtotime($r['period_start'])) ?> –
                        <?= date('d M Y',strtotime($r['period_end'])) ?>
                    </td>
                    <td class="text-end">
                        <?= Currency::format((float)$r['statement_balance'], $companyId) ?>
                    </td>
                    <td class="text-end">
                        <?= $r['book_balance']
                            ? Currency::format((float)$r['book_balance'], $companyId)
                            : '<span class="text-muted">—</span>' ?>
                    </td>
                    <td class="text-center">
                        <?php if ($r['status'] === 'reconciled'): ?>
                        <span class="badge bg-success">
                            <i class="fas fa-check me-1"></i>Reconciled
                        </span>
                        <?php else: ?>
                        <span class="badge bg-warning text-dark">
                            <i class="fas fa-clock me-1"></i>Open
                        </span>
                        <?php endif; ?>
                    </td>
                    <td class="text-center">
                        <a href="view.php?id=<?= $r['id'] ?>"
                           class="btn btn-sm btn-outline-primary">
                            <i class="fas fa-eye"></i>
                            <?= $r['status']==='open' ? 'Work on it' : 'View' ?>
                        </a>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<!-- New BRS Modal -->
<div class="modal fade" id="newBrsModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">New Bank Reconciliation</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-12">
                        <label class="form-label">Bank Account <span class="text-danger">*</span></label>
                        <select id="brs_account_id" class="form-select" required>
                            <option value="">Select bank account...</option>
                            <?php foreach ($bankAccounts as $a): ?>
                            <option value="<?= $a['id'] ?>">
                                <?= htmlspecialchars($a['code'].' — '.$a['name']) ?>
                                <?= $a['bank_name'] ? ' ('.$a['bank_name'].')' : '' ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Period From <span class="text-danger">*</span></label>
                        <input type="date" id="brs_period_start" class="form-control"
                               value="<?= date('Y-m-01') ?>">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Period To <span class="text-danger">*</span></label>
                        <input type="date" id="brs_period_end" class="form-control"
                               value="<?= date('Y-m-t') ?>">
                    </div>
                    <div class="col-12">
                        <label class="form-label">
                            Bank Statement Closing Balance
                            <span class="text-danger">*</span>
                        </label>
                        <input type="number" id="brs_stmt_balance" class="form-control"
                               step="0.01" placeholder="As per bank statement">
                    </div>
                    <div class="col-12">
                        <label class="form-label">Notes</label>
                        <textarea id="brs_notes" class="form-control" rows="2"></textarea>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button class="btn btn-primary" onclick="createBrs()">
                    <i class="fas fa-plus"></i> Create & Start
                </button>
            </div>
        </div>
    </div>
</div>

<script>
function createBrs() {
    const data = {
        action:            'create',
        account_id:        document.getElementById('brs_account_id').value,
        period_start:      document.getElementById('brs_period_start').value,
        period_end:        document.getElementById('brs_period_end').value,
        statement_balance: document.getElementById('brs_stmt_balance').value,
        notes:             document.getElementById('brs_notes').value,
    };

    if (!data.account_id || !data.period_start || !data.period_end || data.statement_balance === '') {
        showToast('Please fill all required fields.', 'warning');
        return;
    }

    fetch('', {
        method: 'POST',
        headers: {'Content-Type':'application/x-www-form-urlencoded'},
        body: new URLSearchParams(data)
    })
    .then(r => r.json())
    .then(res => {
        if (res.ok) {
            window.location = 'view.php?id=' + res.id;
        } else {
            showToast(res.msg, 'danger');
        }
    });
}
</script>
<?php include '../../templates/footer.php'; ?>
