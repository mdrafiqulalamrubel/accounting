<?php
require_once '../../../config/config.php';
require_once '../../../core/Database.php';
require_once '../../../core/Auth.php';
require_once '../../../core/Currency.php';
require_once '../../../core/Company.php';
require_once '../../suppliers/Supplier.php';
require_once 'PurchaseInvoice.php';

Auth::check();
$companyId = Auth::companyId();
$invoiceId = (int)($_GET['id'] ?? 0);

$invoice = PurchaseInvoice::find($invoiceId, $companyId);
if (!$invoice) {
    header('Location: index.php');
    exit;
}

$items = PurchaseInvoice::getItems($invoiceId);

include '../../../templates/header.php';
$pageTitle = 'Purchase Invoice - ' . $invoice['invoice_number'];
?>

<div class="page-header d-flex justify-content-between">
    <h1><i class="fas fa-file-invoice text-danger"></i> Purchase Invoice</h1>
    <div>
        <button class="btn btn-outline-primary" onclick="window.print()">
            <i class="fas fa-print"></i> Print
        </button>
        <a href="index.php" class="btn btn-secondary">
            <i class="fas fa-arrow-left"></i> Back
        </a>
    </div>
</div>

<div class="card">
    <div class="card-body">
        <!-- Invoice Header -->
        <div class="row mb-4">
            <div class="col-md-6">
                <h5>Supplier Information</h5>
                <p class="mb-1"><strong><?= htmlspecialchars($invoice['supplier_name']) ?></strong></p>
                <p class="mb-1"><?= nl2br(htmlspecialchars($invoice['address_line1'] ?? '')) ?></p>
                <p class="mb-1">GSTIN: <?= htmlspecialchars($invoice['supplier_gstin'] ?? '-') ?></p>
            </div>
            <div class="col-md-6 text-end">
                <h5>Invoice Details</h5>
                <p class="mb-1"><strong>Invoice No:</strong> <?= htmlspecialchars($invoice['invoice_number']) ?></p>
                <p class="mb-1"><strong>Date:</strong> <?= date('d M Y', strtotime($invoice['invoice_date'])) ?></p>
                <p class="mb-1"><strong>Due Date:</strong> <?= $invoice['due_date'] ? date('d M Y', strtotime($invoice['due_date'])) : '-' ?></p>
                <?php if ($invoice['supplier_invoice_no']): ?>
                <p class="mb-1"><strong>Supplier Invoice:</strong> <?= htmlspecialchars($invoice['supplier_invoice_no']) ?></p>
                <?php endif; ?>
            </div>
        </div>
        
        <!-- Items Table -->
        <div class="table-responsive">
            <table class="table table-bordered">
                <thead class="table-dark">
                    <tr>
                        <th>#</th>
                        <th>Item</th>
                        <th class="text-end">Quantity</th>
                        <th class="text-end">Rate</th>
                        <th class="text-end">Taxable Amount</th>
                        <th class="text-end">Total</th>
                    </tr>
                </thead>
                <tbody>
                    <?php 
                    $total = 0;
                    foreach ($items as $i => $item): 
                        $total += $item['total_amount'];
                    ?>
                    <tr>
                        <td><?= $i + 1 ?></td>
                        <td><?= htmlspecialchars($item['item_name'] ?? $item['item_code']) ?></td>
                        <td class="text-end"><?= number_format($item['qty'], 2) ?></td>
                        <td class="text-end"><?= Currency::format($item['rate'], $companyId) ?></td>
                        <td class="text-end"><?= Currency::format($item['taxable_amount'], $companyId) ?></td>
                        <td class="text-end fw-bold"><?= Currency::format($item['total_amount'], $companyId) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot class="table-light">
                    <tr>
                        <td colspan="5" class="text-end fw-bold">Grand Total</td>
                        <td class="text-end fw-bold"><?= Currency::format($total, $companyId) ?></td>
                    </tr>
                </tfoot>
            </table>
        </div>
        
        <!-- Narration -->
        <?php if ($invoice['narration']): ?>
        <div class="mt-3">
            <strong>Narration:</strong>
            <p class="text-muted"><?= nl2br(htmlspecialchars($invoice['narration'])) ?></p>
        </div>
        <?php endif; ?>
        
        <!-- Status -->
        <div class="mt-3">
            <strong>Status:</strong>
            <span class="badge bg-<?= match($invoice['status']) {
                'draft' => 'warning',
                'posted' => 'primary',
                'paid' => 'success',
                'partial' => 'info',
                default => 'secondary'
            } ?>">
                <?= ucfirst($invoice['status']) ?>
            </span>
        </div>
        
        <!-- Action Buttons -->
        <div class="mt-4">
            <?php if ($invoice['status'] === 'draft'): ?>
            <button class="btn btn-success" onclick="postInvoice(<?= $invoice['id'] ?>)">
                <i class="fas fa-check"></i> Post Invoice (Create Journal)
            </button>
            <?php endif; ?>
            <?php if (in_array($invoice['status'], ['posted', 'partial']) && $invoice['balance_due'] > 0): ?>
            <button class="btn btn-warning" onclick="recordPayment(<?= $invoice['id'] ?>, <?= $invoice['balance_due'] ?>)">
                <i class="fas fa-money-bill"></i> Record Payment
            </button>
            <?php endif; ?>
        </div>
    </div>
</div>

<script>
function postInvoice(id) {
    if (!confirm('Post this invoice? A journal entry will be created.')) return;
    
    fetch('', {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: new URLSearchParams({action: 'post', id: id})
    })
    .then(r => r.json())
    .then(res => {
        alert(res.msg);
        if (res.ok) location.reload();
    })
    .catch(err => alert('Error: ' + err.message));
}

function recordPayment(id, balance) {
    const amount = prompt('Enter payment amount:', balance);
    if (!amount || amount <= 0) return;
    
    const date = prompt('Payment date (YYYY-MM-DD):', new Date().toISOString().slice(0,10));
    if (!date) return;
    
    fetch('', {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: new URLSearchParams({
            action: 'record_payment', 
            id: id, 
            amount: amount,
            payment_date: date,
            payment_mode: 'bank'
        })
    })
    .then(r => r.json())
    .then(res => {
        alert(res.msg);
        if (res.ok) location.reload();
    })
    .catch(err => alert('Error: ' + err.message));
}
</script>

<?php include '../../../templates/footer.php'; ?>