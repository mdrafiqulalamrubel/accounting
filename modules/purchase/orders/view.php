<?php
/**
 * modules/purchase/orders/view.php
 * View Purchase Order Details
 */
require_once '../../../config/config.php';
require_once '../../../core/Database.php';
require_once '../../../core/Auth.php';
require_once '../../../core/Currency.php';

Auth::check();
$companyId = Auth::companyId();
$poId = (int)($_GET['id'] ?? 0);

// Get purchase order details
$po = Database::fetchOne(
    "SELECT po.*, s.name as supplier_name, s.email as supplier_email, s.phone as supplier_phone
     FROM purchase_orders po
     LEFT JOIN parties s ON s.id = po.supplier_id
     WHERE po.id = ? AND po.company_id = ?",
    [$poId, $companyId]
);

if (!$po) {
    header('Location: index.php');
    exit;
}

// Get PO items
$items = Database::fetchAll(
    "SELECT poi.*, i.code as item_code, i.name as item_name
     FROM purchase_order_items poi
     LEFT JOIN items i ON i.id = poi.item_id
     WHERE poi.po_id = ?",
    [$poId]
);

$pageTitle = 'Purchase Order - ' . $po['po_number'];

include '../../../templates/header.php';
?>

<div class="page-header d-flex justify-content-between">
    <h1><i class="fas fa-file-invoice"></i> Purchase Order: <?= htmlspecialchars($po['po_number']) ?></h1>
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
        <!-- Header -->
        <div class="row mb-4">
            <div class="col-md-6">
                <h5>Supplier Information</h5>
                <p class="mb-1"><strong><?= htmlspecialchars($po['supplier_name']) ?></strong></p>
                <p class="mb-1">Email: <?= htmlspecialchars($po['supplier_email'] ?? '-') ?></p>
                <p class="mb-1">Phone: <?= htmlspecialchars($po['supplier_phone'] ?? '-') ?></p>
            </div>
            <div class="col-md-6 text-end">
                <h5>Order Details</h5>
                <p class="mb-1"><strong>PO Number:</strong> <?= htmlspecialchars($po['po_number']) ?></p>
                <p class="mb-1"><strong>PO Date:</strong> <?= date('d M Y', strtotime($po['po_date'])) ?></p>
                <p class="mb-1"><strong>Expected Delivery:</strong> <?= $po['expected_date'] ? date('d M Y', strtotime($po['expected_date'])) : '-' ?></p>
                <p class="mb-1">
                    <strong>Status:</strong>
                    <span class="badge bg-<?= match($po['status']) {
                        'draft' => 'warning',
                        'sent' => 'info',
                        'received' => 'success',
                        'cancelled' => 'danger',
                        default => 'secondary'
                    } ?>">
                        <?= ucfirst($po['status']) ?>
                    </span>
                </p>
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
                        <th class="text-end">Amount</th>
                    </tr>
                </thead>
                <tbody>
                    <?php 
                    $total = 0;
                    foreach ($items as $i => $item): 
                        $total += $item['amount'];
                    ?>
                    <tr>
                        <td><?= $i + 1 ?></td
                        <td><?= htmlspecialchars($item['item_name'] ?? $item['item_code']) ?></td
                        <td class="text-end"><?= number_format($item['quantity'], 2) ?></td
                        <td class="text-end"><?= Currency::format($item['rate'], $companyId) ?></td
                        <td class="text-end"><?= Currency::format($item['amount'], $companyId) ?></td
                    </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot class="table-light">
                    <tr>
                        <td colspan="4" class="text-end fw-bold">Grand Total</td
                        <td class="text-end fw-bold"><?= Currency::format($total, $companyId) ?></td
                    </tr>
                </tfoot>
            </table>
        </div>
        
        <!-- Notes -->
        <?php if ($po['notes']): ?>
        <div class="mt-3">
            <strong>Notes:</strong>
            <p class="text-muted"><?= nl2br(htmlspecialchars($po['notes'])) ?></p>
        </div>
        <?php endif; ?>
        
        <!-- Actions -->
        <div class="mt-4">
            <?php if ($po['status'] === 'draft'): ?>
            <button class="btn btn-success" onclick="sendOrder(<?= $po['id'] ?>)">
                <i class="fas fa-paper-plane"></i> Send to Supplier
            </button>
            <?php endif; ?>
        </div>
    </div>
</div>

<script>
function sendOrder(id) {
    if (!confirm('Send this purchase order to the supplier?')) return;
    fetch('../orders/index.php', {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: new URLSearchParams({action: 'send', id: id})
    })
    .then(r => r.json())
    .then(res => {
        alert(res.msg);
        if (res.ok) location.reload();
    });
}
</script>

<?php include '../../../templates/footer.php'; ?>