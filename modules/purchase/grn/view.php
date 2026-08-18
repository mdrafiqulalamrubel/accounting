<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);

require_once '../../../config/config.php';
require_once '../../../core/Database.php';
require_once '../../../core/Auth.php';
require_once '../../../core/Currency.php';

Auth::check();
$companyId = Auth::companyId();
$id = (int)($_GET['id'] ?? 0);

$grn = Database::fetchOne(
    "SELECT gr.*, p.name as supplier_name 
     FROM goods_receipts gr
     LEFT JOIN parties p ON p.id = gr.supplier_id
     WHERE gr.id = ? AND gr.company_id = ?",
    [$id, $companyId]
);

if (!$grn) {
    header('Location: index.php');
    exit;
}

$items = Database::fetchAll(
    "SELECT gri.*, i.name as item_name, i.code as item_code
     FROM goods_receipt_items gri
     LEFT JOIN items i ON i.id = gri.item_id
     WHERE gri.grn_id = ?
     ORDER BY gri.line_order",
    [$id]
);

$pageTitle = 'GRN - ' . $grn['grn_number'];

include '../../../templates/header.php';
?>

<div class="page-header d-flex justify-content-between">
    <h1><i class="fas fa-boxes text-success"></i> Goods Receipt Note: <?= htmlspecialchars($grn['grn_number']) ?></h1>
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
        <div class="row mb-4">
            <div class="col-md-6">
                <h5>Supplier Details</h5>
                <p><strong><?= htmlspecialchars($grn['supplier_name'] ?? '-') ?></strong></p>
                <p>Supplier ID: <?= $grn['supplier_id'] ?></p>
            </div>
            <div class="col-md-6 text-end">
                <h5>GRN Details</h5>
                <p><strong>GRN Number:</strong> <?= htmlspecialchars($grn['grn_number']) ?></p>
                <p><strong>Date:</strong> <?= date('d M Y', strtotime($grn['grn_date'])) ?></p>
                <p><strong>PO Number:</strong> <?= htmlspecialchars($grn['po_number'] ?? '-') ?></p>
                <p><strong>Status:</strong> <?= ucfirst($grn['status'] ?? 'Draft') ?></p>
            </div>
        </div>
        
        <div class="table-responsive">
            <table class="table table-bordered">
                <thead class="table-dark">
                    <tr>
                        <th>Item</th>
                        <th class="text-end">Quantity</th>
                        <th class="text-end">Rate</th>
                        <th class="text-end">Total</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($items)): ?>
                    <tr>
                        <td colspan="4" class="text-center text-muted">No items found.</td
                    </tr>
                    <?php else: ?>
                        <?php foreach ($items as $item): ?>
                        <tr>
                            <td><?= htmlspecialchars($item['item_name'] ?? $item['item_code'] ?? '-') ?></td
                            <td class="text-end"><?= number_format($item['qty_accepted'] ?? 0, 2) ?></td
                            <td class="text-end"><?= Currency::format($item['rate'] ?? 0, $companyId) ?></td
                            <td class="text-end"><?= Currency::format($item['total_amount'] ?? 0, $companyId) ?></td
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
                <tfoot class="table-light">
                    <tr>
                        <td colspan="3" class="text-end fw-bold">Grand Total</td
                        <td class="text-end fw-bold"><?= Currency::format($grn['grand_total'] ?? 0, $companyId) ?></td
                    </tr>
                </tfoot>
            </table>
        </div>
        
        <?php if ($grn['narration']): ?>
        <div class="mt-3">
            <strong>Narration:</strong>
            <p class="text-muted"><?= nl2br(htmlspecialchars($grn['narration'])) ?></p>
        </div>
        <?php endif; ?>
    </div>
</div>

<?php include '../../../templates/footer.php'; ?>