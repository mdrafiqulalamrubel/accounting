<?php
/**
 * modules/purchase/orders/index.php
 * Purchase Orders List
 */
require_once '../../../config/config.php';
require_once '../../../core/Database.php';
require_once '../../../core/Auth.php';
require_once '../../../core/Currency.php';

Auth::check();
$companyId = Auth::companyId();
$pageTitle = 'Purchase Orders';

// Get purchase orders
$orders = Database::fetchAll(
    "SELECT po.*, s.name as supplier_name, s.code as supplier_code
     FROM purchase_orders po
     LEFT JOIN parties s ON s.id = po.supplier_id
     WHERE po.company_id = ?
     ORDER BY po.po_date DESC
     LIMIT 100",
    [$companyId]
);

include '../../../templates/header.php';
?>

<div class="page-header d-flex justify-content-between">
    <h1><i class="fas fa-shopping-cart text-primary"></i> Purchase Orders</h1>
    <a href="create.php" class="btn btn-primary">
        <i class="fas fa-plus"></i> New Purchase Order
    </a>
</div>

<!-- Stats -->
<div class="row g-3 mb-3">
    <div class="col-md-3">
        <div class="summary-card blue">
            <div class="label">Total Orders</div>
            <div class="value"><?= number_format(count($orders)) ?></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="summary-card">
            <div class="label">Draft</div>
            <div class="value"><?= number_format(count(array_filter($orders, function($o) { return $o['status'] == 'draft'; }))) ?></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="summary-card green">
            <div class="label">Sent</div>
            <div class="value"><?= number_format(count(array_filter($orders, function($o) { return $o['status'] == 'sent'; }))) ?></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="summary-card">
            <div class="label">Received</div>
            <div class="value"><?= number_format(count(array_filter($orders, function($o) { return $o['status'] == 'received'; }))) ?></div>
        </div>
    </div>
</div>

<!-- Orders Table -->
<div class="card">
    <div class="table-responsive">
        <table class="table table-hover mb-0">
            <thead class="table-dark">
                <tr>
                    <th>PO Number</th>
                    <th>Supplier</th>
                    <th>PO Date</th>
                    <th class="text-end">Grand Total</th>
                    <th class="text-center">Status</th>
                    <th class="text-center">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($orders)): ?>
                <tr>
                    <td colspan="6" class="text-center text-muted py-4">
                        No purchase orders found.
                        <a href="create.php">Create your first purchase order</a>
                    </td>
                </tr>
                <?php else: ?>
                    <?php foreach ($orders as $po): ?>
                    <tr>
                        <td><code><?= htmlspecialchars($po['po_number'] ?? '') ?></code></td>
                        <td><?= htmlspecialchars($po['supplier_name'] ?? '-') ?></td>
                        <td><?= date('d M Y', strtotime($po['po_date'])) ?></td>
                        <td class="text-end"><?= Currency::format($po['grand_total'] ?? 0, $companyId) ?></td>
                        <td class="text-center">
                            <?php
                            $statusClass = match($po['status'] ?? 'draft') {
                                'draft' => 'warning',
                                'sent' => 'info',
                                'received' => 'success',
                                'cancelled' => 'danger',
                                default => 'secondary'
                            };
                            ?>
                            <span class="badge bg-<?= $statusClass ?>">
                                <?= ucfirst($po['status'] ?? 'Draft') ?>
                            </span>
                        </td>
                        <td class="text-center">
                            <a href="view.php?id=<?= $po['id'] ?>" class="btn btn-xs btn-outline-primary">
                                <i class="fas fa-eye"></i>
                            </a>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php include '../../../templates/footer.php'; ?>