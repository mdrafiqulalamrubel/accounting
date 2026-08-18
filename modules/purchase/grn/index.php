<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);

require_once '../../../config/config.php';
require_once '../../../core/Database.php';
require_once '../../../core/Auth.php';
require_once '../../../core/Currency.php';

Auth::check();
$companyId = Auth::companyId();
$pageTitle = 'Goods Receipt Notes';

// Get GRNs with supplier names using parties table
$grns = Database::fetchAll(
    "SELECT gr.*, p.name as supplier_name, po.po_number
     FROM goods_receipts gr
     LEFT JOIN parties p ON p.id = gr.supplier_id
     LEFT JOIN purchase_orders po ON po.id = gr.po_id
     WHERE gr.company_id = ? 
     ORDER BY gr.grn_date DESC 
     LIMIT 50",
    [$companyId]
);

include '../../../templates/header.php';
?>

<div class="page-header d-flex justify-content-between">
    <h1><i class="fas fa-boxes text-success"></i> Goods Receipt Notes</h1>
    <a href="create.php" class="btn btn-primary">
        <i class="fas fa-plus"></i> New GRN
    </a>
</div>

<!-- Stats -->
<?php
$stats = Database::fetchOne(
    "SELECT 
        COUNT(*) as total,
        SUM(CASE WHEN status = 'received' THEN 1 ELSE 0 END) as received,
        COALESCE(SUM(grand_total), 0) as total_value
     FROM goods_receipts WHERE company_id = ?",
    [$companyId]
);

// Handle null values
$total = (int)($stats['total'] ?? 0);
$received = (int)($stats['received'] ?? 0);
$totalValue = (float)($stats['total_value'] ?? 0);
?>

<div class="row g-3 mb-3">
    <div class="col-md-4">
        <div class="summary-card blue">
            <div class="label">Total GRNs</div>
            <div class="value"><?= number_format($total) ?></div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="summary-card green">
            <div class="label">Received</div>
            <div class="value"><?= number_format($received) ?></div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="summary-card">
            <div class="label">Total Value</div>
            <div class="value" style="font-size:18px">
                <?= Currency::format($totalValue, $companyId) ?>
            </div>
        </div>
    </div>
</div>

<div class="card">
    <div class="table-responsive">
        <table class="table table-hover mb-0">
            <thead class="table-dark">
                <tr>
                    <th>GRN Number</th>
                    <th>Date</th>
                    <th>Supplier</th>
                    <th>PO Number</th>
                    <th>DC No.</th>
                    <th class="text-end">Grand Total</th>
                    <th class="text-center">Status</th>
                    <th class="text-center">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($grns)): ?>
                <tr>
                    <td colspan="8" class="text-center text-muted py-4">
                        No GRNs found. <a href="create.php">Create one →</a>
                    </td
                </tr>
                <?php else: ?>
                    <?php foreach ($grns as $grn): 
                        $status = $grn['status'] ?? 'draft';
                        $statusClass = match($status) {
                            'draft' => 'warning',
                            'received' => 'success',
                            'quality_check' => 'info',
                            'accepted' => 'primary',
                            'partial_accepted' => 'warning',
                            'rejected' => 'danger',
                            'billed' => 'secondary',
                            default => 'secondary'
                        };
                        $statusText = ucfirst(str_replace('_', ' ', $status));
                    ?>
                    <tr>
                        <td><strong><?= htmlspecialchars($grn['grn_number'] ?? '-') ?></strong></td>
                        <td><?= date('d M Y', strtotime($grn['grn_date'])) ?></td>
                        <td><?= htmlspecialchars($grn['supplier_name'] ?? '-') ?></td>
                        <td><?= htmlspecialchars($grn['po_number'] ?? '-') ?></td>
                        <td><?= htmlspecialchars($grn['supplier_dc_no'] ?? '-') ?></td>
                        <td class="text-end"><?= Currency::format((float)($grn['grand_total'] ?? 0), $companyId) ?></td>
                        <td class="text-center">
                            <span class="badge bg-<?= $statusClass ?>">
                                <?= $statusText ?>
                            </span>
                        </td>
                        <td class="text-center">
                            <a href="view.php?id=<?= $grn['id'] ?>" class="btn btn-xs btn-outline-primary">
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