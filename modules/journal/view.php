<?php
require_once '../../config/config.php';
require_once '../../core/Database.php';
require_once '../../core/Auth.php';
require_once '../../core/Currency.php';
require_once '../../core/Company.php';
require_once 'JournalEntry.php';

Auth::check();
$companyId = Auth::companyId();
$id        = (int)($_GET['id'] ?? 0);
$je        = JournalEntry::find($id, $companyId);
if (!$je) { header('Location: index.php'); exit; }

$lines   = JournalEntry::getLines($id);
$company = Company::getCurrent();

include '../../templates/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3 no-print">
    <a href="index.php" class="btn btn-outline-secondary">
        <i class="fas fa-arrow-left"></i> Back
    </a>
    <div class="d-flex gap-2">
        <?php if ($je['status'] === 'draft'): ?>
        <button class="btn btn-success" onclick="postEntry(<?= $id ?>)">
            <i class="fas fa-check"></i> Post Entry
        </button>
        <?php endif; ?>
        <button class="btn btn-outline-primary" onclick="window.print()">
            <i class="fas fa-print"></i> Print
        </button>
    </div>
</div>

<!-- Voucher Print Layout -->
<div class="card voucher-print" id="voucherPrint">
    <div class="card-body p-4">
        <!-- Company Header -->
        <div class="text-center border-bottom pb-3 mb-3">
            <h4 class="mb-0"><?= htmlspecialchars($company['name']) ?></h4>
            <small class="text-muted"><?= htmlspecialchars($company['address'] ?? '') ?></small>
        </div>

        <div class="d-flex justify-content-between align-items-start mb-3">
            <div>
                <h5 class="mb-1">
                    <?php
                    $typeLabels = [
                        'JV'=>'Journal Voucher','PV'=>'Payment Voucher',
                        'RV'=>'Receipt Voucher','BPV'=>'Bank Payment Voucher',
                        'BRV'=>'Bank Receipt Voucher','CV'=>'Contra Voucher',
                        'OR'=>'Opening Entry'
                    ];
                    echo $typeLabels[$je['voucher_type']] ?? $je['voucher_type'];
                    ?>
                </h5>
                <div class="text-muted small">Narration: <?= htmlspecialchars($je['narration'] ?? '—') ?></div>
                <?php if ($je['reference']): ?>
                <div class="text-muted small">Reference: <?= htmlspecialchars($je['reference']) ?></div>
                <?php endif; ?>

                <?php if (!empty($je['party_name'])): ?>
                <div class="mt-2 p-2 border rounded bg-light" style="max-width:320px">
                    <div class="small text-muted">
                        <?= in_array($je['voucher_type'],['PV','BPV']) ? '💸 Paid To' : (in_array($je['voucher_type'],['RV','BRV']) ? '💰 Received From' : '👤 Party') ?>
                    </div>
                    <div class="fw-semibold">
                        <?= htmlspecialchars($je['party_name']) ?>
                        <span class="badge bg-secondary ms-1 small"><?= ucfirst($je['party_type'] ?? '') ?></span>
                    </div>
                    <?php if (!empty($je['party_mobile'])): ?>
                    <div class="small text-muted"><i class="fas fa-phone me-1"></i><?= htmlspecialchars($je['party_mobile']) ?></div>
                    <?php endif; ?>
                    <?php if (!empty($je['party_gstin'])): ?>
                    <div class="small text-muted">GSTIN: <?= htmlspecialchars($je['party_gstin']) ?></div>
                    <?php endif; ?>
                    <div class="mt-1">
                        <?php if (in_array($je['party_type'] ?? '', ['customer','both'])): ?>
                        <a href="<?= BASE_URL ?>modules/customers/statement.php?party_id=<?= $je['party_id'] ?>"
                           class="btn btn-xs btn-outline-info" target="_blank">Statement</a>
                        <?php endif; ?>
                        <?php if (in_array($je['party_type'] ?? '', ['supplier','both'])): ?>
                        <a href="<?= BASE_URL ?>modules/suppliers/view.php?id=<?= $je['party_id'] ?>"
                           class="btn btn-xs btn-outline-warning" target="_blank">Supplier Card</a>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endif; ?>

            </div>
            <div class="text-end">
                <div class="fw-bold fs-5"><?= htmlspecialchars($je['voucher_no']) ?></div>
                <div class="text-muted small"><?= date('d M Y', strtotime($je['entry_date'])) ?></div>
                <span class="badge <?= $je['status']==='posted'?'bg-success':($je['status']==='draft'?'bg-warning text-dark':'bg-secondary') ?>">
                    <?= ucfirst($je['status']) ?>
                </span>
            </div>
        </div>


        <!-- Lines Table -->
        <table class="table table-bordered table-sm">
            <thead class="table-dark">
                <tr>
                    <th>#</th>
                    <th>Account Code</th>
                    <th>Account Name</th>
                    <th>Narration</th>
                    <th class="text-end">Debit</th>
                    <th class="text-end">Credit</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($lines as $i => $line): ?>
                <tr>
                    <td><?= $i+1 ?></td>
                    <td><code><?= htmlspecialchars($line['account_code']) ?></code></td>
                    <td>
                        <?= htmlspecialchars($line['account_name']) ?>
                        <?php if (!empty($line['party_name'])): ?>
                        <br><small class="text-primary fw-semibold"><i class="fas fa-user-tag me-1"></i><?= htmlspecialchars($line['party_name']) ?></small>
                        <?php endif; ?>
                    </td>
                    <td class="text-muted small"><?= htmlspecialchars($line['narration'] ?? '') ?></td>
                    <td class="text-end">
                        <?= $line['dr_amount'] > 0 ? Currency::format($line['dr_amount'], $companyId) : '' ?>
                    </td>
                    <td class="text-end">
                        <?= $line['cr_amount'] > 0 ? Currency::format($line['cr_amount'], $companyId) : '' ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
            <tfoot class="table-light fw-bold">
                <tr>
                    <td colspan="4" class="text-end">TOTAL</td>
                    <td class="text-end text-success">
                        <?= Currency::format($je['total_debit'], $companyId) ?>
                    </td>
                    <td class="text-end text-danger">
                        <?= Currency::format($je['total_credit'], $companyId) ?>
                    </td>
                </tr>
            </tfoot>
        </table>

        <!-- Signatures -->
        <div class="row mt-5 pt-3">
            <div class="col-4 text-center">
                <div class="border-top pt-2">Prepared By</div>
                <small class="text-muted"><?= htmlspecialchars($je['created_by_name'] ?? '') ?></small>
            </div>
            <div class="col-4 text-center">
                <div class="border-top pt-2">Checked By</div>
            </div>
            <div class="col-4 text-center">
                <div class="border-top pt-2">Authorized By</div>
            </div>
        </div>
    </div>
</div>

<style>
@media print {
    .no-print { display: none !important; }
    .card { border: none; box-shadow: none; }
}
</style>

<script>
function postEntry(id) {
    if (!confirm('Post this entry? It cannot be edited after posting.')) return;
    fetch('actions.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: new URLSearchParams({ action: 'post', id })
    })
    .then(r => r.json())
    .then(res => {
        if (res.ok) location.reload();
        else alert(res.msg);
    });
}
</script>

<?php include '../../templates/footer.php'; ?>