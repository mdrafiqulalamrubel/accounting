<?php
/**
 * modules/purchase/debit_notes/view.php
 * View Debit Note Details
 */
require_once '../../../config/config.php';
require_once '../../../core/Database.php';
require_once '../../../core/Auth.php';
require_once '../../../core/Currency.php';
require_once '../../../core/Company.php';

Auth::check();
$companyId = Auth::companyId();
$id = (int)($_GET['id'] ?? 0);

// Get debit note details
$debitNote = Database::fetchOne(
    "SELECT dn.*, p.name as supplier_name, p.gstin as supplier_gstin,
            p.address_line1, p.city, p.state, p.phone as supplier_phone,
            p.email as supplier_email
     FROM debit_notes dn
     LEFT JOIN parties p ON p.id = dn.supplier_id
     WHERE dn.id = ? AND dn.company_id = ?",
    [$id, $companyId]
);

if (!$debitNote) {
    header('Location: index.php');
    exit;
}

// Get debit note items
$items = Database::fetchAll(
    "SELECT dni.*, i.name as item_name, i.code as item_code
     FROM debit_note_items dni
     LEFT JOIN items i ON i.id = dni.item_id
     WHERE dni.debit_note_id = ?
     ORDER BY dni.line_order",
    [$id]
);

$pageTitle = 'Debit Note - ' . $debitNote['debit_note_number'];

include '../../../templates/header.php';
?>

<div class="page-header d-flex justify-content-between">
    <h1><i class="fas fa-file-invoice text-warning"></i> Debit Note: <?= htmlspecialchars($debitNote['debit_note_number']) ?></h1>
    <div>
        <button class="btn btn-outline-primary" onclick="window.print()">
            <i class="fas fa-print"></i> Print
        </button>
        <?php if ($debitNote['status'] === 'draft'): ?>
        <button class="btn btn-success" onclick="approveDebitNote(<?= $debitNote['id'] ?>)">
            <i class="fas fa-check"></i> Approve & Create Journal
        </button>
        <?php endif; ?>
        <a href="index.php" class="btn btn-secondary">
            <i class="fas fa-arrow-left"></i> Back
        </a>
    </div>
</div>

<div class="card">
    <div class="card-body">
        <!-- Header Information -->
        <div class="row mb-4">
            <div class="col-md-6">
                <h5>Supplier Information</h5>
                <p class="mb-1"><strong><?= htmlspecialchars($debitNote['supplier_name'] ?? '-') ?></strong></p>
                <p class="mb-1">GSTIN: <?= htmlspecialchars($debitNote['supplier_gstin'] ?? '-') ?></p>
                <p class="mb-1">Address: <?= htmlspecialchars($debitNote['address_line1'] ?? '-') ?></p>
                <p class="mb-1">City: <?= htmlspecialchars($debitNote['city'] ?? '-') ?>, <?= htmlspecialchars($debitNote['state'] ?? '-') ?></p>
                <p class="mb-1">Phone: <?= htmlspecialchars($debitNote['supplier_phone'] ?? '-') ?></p>
                <p class="mb-1">Email: <?= htmlspecialchars($debitNote['supplier_email'] ?? '-') ?></p>
            </div>
            <div class="col-md-6 text-end">
                <h5>Debit Note Details</h5>
                <p class="mb-1"><strong>Debit Note No:</strong> <?= htmlspecialchars($debitNote['debit_note_number']) ?></p>
                <p class="mb-1"><strong>Date:</strong> <?= date('d M Y', strtotime($debitNote['debit_note_date'])) ?></p>
                <p class="mb-1"><strong>Original Invoice No:</strong> <?= htmlspecialchars($debitNote['original_invoice_no'] ?? '-') ?></p>
                <p class="mb-1"><strong>Original Invoice Date:</strong> <?= $debitNote['original_invoice_date'] ? date('d M Y', strtotime($debitNote['original_invoice_date'])) : '-' ?></p>
                <p class="mb-1">
                    <strong>Status:</strong>
                    <span class="badge bg-<?= match($debitNote['status']) {
                        'draft' => 'warning',
                        'approved' => 'info',
                        'issued' => 'success',
                        'cancelled' => 'danger',
                        default => 'secondary'
                    } ?>">
                        <?= ucfirst($debitNote['status'] ?? 'Draft') ?>
                    </span>
                </p>
            </div>
        </div>

        <!-- Reason Information -->
        <div class="alert alert-info mb-4">
            <strong>Reason for Debit Note:</strong> <?= ucfirst(str_replace('_', ' ', $debitNote['reason'] ?? 'Other')) ?>
            <?php if ($debitNote['reason_description']): ?>
            <br><strong>Details:</strong> <?= nl2br(htmlspecialchars($debitNote['reason_description'])) ?>
            <?php endif; ?>
        </div>

        <!-- Items Table -->
        <div class="table-responsive">
            <table class="table table-bordered">
                <thead class="table-dark">
                    <tr>
                        <th>#</th>
                        <th>Item</th>
                        <th>HSN Code</th>
                        <th class="text-end">Quantity</th>
                        <th class="text-end">Rate</th>
                        <th class="text-end">Discount</th>
                        <th class="text-end">Taxable Amount</th>
                        <th class="text-end">Tax</th>
                        <th class="text-end">Total</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($items)): ?>
                    <tr>
                        <td colspan="9" class="text-center text-muted py-4">No items found.</td>
                    </tr>
                    <?php else: ?>
                        <?php foreach ($items as $i => $item): ?>
                        <tr>
                            <td><?= $i + 1 ?></td>
                            <td><?= htmlspecialchars($item['item_name'] ?? $item['item_code'] ?? '-') ?></td>
                            <td><?= htmlspecialchars($item['hsn_code'] ?? '-') ?></td>
                            <td class="text-end"><?= number_format($item['quantity'] ?? 0, 2) ?></td>
                            <td class="text-end"><?= Currency::format($item['rate'] ?? 0, $companyId) ?></td>
                            <td class="text-end"><?= number_format($item['discount_pct'] ?? 0, 2) ?>%</td>
                            <td class="text-end"><?= Currency::format($item['taxable_amount'] ?? 0, $companyId) ?></td>
                            <td class="text-end">
                                <?php
                                $tax = ($item['cgst_amount'] ?? 0) + ($item['sgst_amount'] ?? 0) + ($item['igst_amount'] ?? 0);
                                echo Currency::format($tax, $companyId);
                                ?>
                            </td>
                            <td class="text-end"><?= Currency::format($item['total_amount'] ?? 0, $companyId) ?></td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
                <tfoot class="table-light">
                    <tr>
                        <td colspan="6" class="text-end fw-bold">Subtotal</td>
                        <td class="text-end"><?= Currency::format($debitNote['subtotal'] ?? 0, $companyId) ?></td>
                        <td colspan="2"></td>
                    </tr>
                    <tr>
                        <td colspan="6" class="text-end fw-bold">Discount</td>
                        <td class="text-end"><?= Currency::format($debitNote['discount_amount'] ?? 0, $companyId) ?></td>
                        <td colspan="2"></td>
                    </tr>
                    <tr>
                        <td colspan="6" class="text-end fw-bold">Taxable Amount</td>
                        <td class="text-end"><?= Currency::format($debitNote['taxable_amount'] ?? 0, $companyId) ?></td>
                        <td colspan="2"></td>
                    </tr>
                    <?php if (($debitNote['cgst_amount'] ?? 0) > 0): ?>
                    <tr>
                        <td colspan="6" class="text-end fw-bold">CGST</td>
                        <td class="text-end"><?= Currency::format($debitNote['cgst_amount'] ?? 0, $companyId) ?></td>
                        <td colspan="2"></td>
                    </tr>
                    <?php endif; ?>
                    <?php if (($debitNote['sgst_amount'] ?? 0) > 0): ?>
                    <tr>
                        <td colspan="6" class="text-end fw-bold">SGST</td>
                        <td class="text-end"><?= Currency::format($debitNote['sgst_amount'] ?? 0, $companyId) ?></td>
                        <td colspan="2"></td>
                    </tr>
                    <?php endif; ?>
                    <?php if (($debitNote['igst_amount'] ?? 0) > 0): ?>
                    <tr>
                        <td colspan="6" class="text-end fw-bold">IGST</td>
                        <td class="text-end"><?= Currency::format($debitNote['igst_amount'] ?? 0, $companyId) ?></td>
                        <td colspan="2"></td>
                    </tr>
                    <?php endif; ?>
                    <?php if (($debitNote['cess_amount'] ?? 0) > 0): ?>
                    <tr>
                        <td colspan="6" class="text-end fw-bold">Cess</td>
                        <td class="text-end"><?= Currency::format($debitNote['cess_amount'] ?? 0, $companyId) ?></td>
                        <td colspan="2"></td>
                    </tr>
                    <?php endif; ?>
                    <tr class="table-dark fw-bold">
                        <td colspan="6" class="text-end">Grand Total</td>
                        <td class="text-end"><?= Currency::format($debitNote['grand_total'] ?? 0, $companyId) ?></td>
                        <td colspan="2"></td>
                    </tr>
                </tfoot>
            </table>
        </div>

        <!-- Journal Entry Reference -->
        <?php if ($debitNote['journal_entry_id']): ?>
        <div class="mt-3">
            <strong>Journal Entry Reference:</strong>
            <a href="../../journal/view.php?id=<?= $debitNote['journal_entry_id'] ?>" class="text-decoration-none">
                View Journal Entry #<?= $debitNote['journal_entry_id'] ?>
            </a>
        </div>
        <?php endif; ?>
    </div>
</div>

<script>
function approveDebitNote(id) {
    if (!confirm('Approve this debit note? This will create a journal entry and cannot be reversed.')) return;
    
    fetch('actions.php', {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: new URLSearchParams({action: 'approve', id: id})
    })
    .then(r => r.json())
    .then(res => {
        showToast(res.msg, res.ok ? 'success' : 'danger');
        if (res.ok) setTimeout(() => location.reload(), 1500);
    })
    .catch(err => showToast('Error: ' + err.message, 'danger'));
}

function showToast(msg, type) {
    const toast = document.createElement('div');
    toast.className = `alert alert-${type} position-fixed bottom-0 end-0 m-3 shadow`;
    toast.style.zIndex = 9999;
    toast.style.minWidth = '250px';
    toast.innerHTML = `<i class="fas fa-${type === 'success' ? 'check-circle' : 'exclamation-circle'} me-2"></i> ${msg}`;
    document.body.appendChild(toast);
    setTimeout(() => toast.remove(), 3000);
}
</script>

<style>
@media print {
    .btn, .page-header .d-flex, .no-print {
        display: none !important;
    }
}
</style>

<?php include '../../../templates/footer.php'; ?>