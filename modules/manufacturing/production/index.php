<?php
/**
 * modules/manufacturing/production/index.php
 * Production Planning & Scheduling
 */
require_once dirname(__DIR__, 3) . '/config/config.php';
require_once dirname(__DIR__) . '/Manufacturing.php';

Auth::check();
$companyId = Auth::companyId();
$pageTitle = 'Production Planning';

// Fetch work orders with their status and scheduled dates
try {
    $workOrders = Database::fetchAll(
        "SELECT wo.*, 
                b.finished_item_id, i.name AS item_name, i.code AS item_code,
                u.symbol AS unit_symbol
         FROM work_orders wo
         JOIN bom_headers b ON b.id = wo.bom_id
         JOIN items i ON i.id = b.finished_item_id
         LEFT JOIN units u ON u.id = i.unit_id
         WHERE wo.company_id=?
         ORDER BY wo.planned_date DESC",
        [$companyId]
    );
} catch (Exception $e) {
    $workOrders = [];
}

// BOMS for new work order
$boms = Database::fetchAll(
    "SELECT b.id, b.bom_code, i.name AS item_name
     FROM bom_headers b
     JOIN items i ON i.id = b.finished_item_id
     WHERE b.company_id=? AND b.is_active=1
     ORDER BY b.bom_code",
    [$companyId]
);

include BASE_PATH . 'templates/header.php';
?>

<div class="page-header">
    <h1><i class="fas fa-industry me-2 text-primary"></i>Production Planning & Scheduling</h1>
    <div class="d-flex gap-2">
        <a href="<?= BASE_URL ?>modules/manufacturing/wo_form.php" class="btn btn-primary btn-sm">
            <i class="fas fa-plus me-1"></i>New Work Order
        </a>
    </div>
</div>

<!-- Summary Cards -->
<div class="row g-3 mb-3">
    <div class="col-md-3">
        <div class="summary-card blue">
            <div class="label">Total Scheduled</div>
            <div class="value"><?= count($workOrders) ?></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="summary-card orange">
            <div class="label">In Progress</div>
            <div class="value"><?= count(array_filter($workOrders, fn($w) => $w['status'] === 'in_progress')) ?></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="summary-card green">
            <div class="label">Completed</div>
            <div class="value"><?= count(array_filter($workOrders, fn($w) => $w['status'] === 'completed')) ?></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="summary-card">
            <div class="label">Planned Qty</div>
            <div class="value"><?= number_format(array_sum(array_column($workOrders, 'qty_planned')), 2) ?></div>
        </div>
    </div>
</div>

<!-- Work Orders Table -->
<div class="card shadow-sm">
    <div class="table-responsive">
        <table class="stmt-table">
            <thead>
                <tr>
                    <th>WO #</th>
                    <th>Planned Date</th>
                    <th>Finished Product</th>
                    <th class="text-end">Qty Planned</th>
                    <th class="text-end">Qty Produced</th>
                    <th>Status</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($workOrders)): ?>
                <tr>
                    <td colspan="7" class="text-center text-muted py-4">
                        <i class="fas fa-industry fa-2x mb-2 d-block text-muted"></i>
                        No work orders scheduled.
                    </td>
                </tr>
                <?php else: foreach ($workOrders as $wo):
                    $sc = match($wo['status']) {
                        'completed'   => 'success',
                        'in_progress' => 'primary',
                        'released'    => 'info',
                        'draft'       => 'secondary',
                        default       => 'dark'
                    };
                ?>
                <tr>
                    <td class="fw-semibold">
                        <a href="<?= BASE_URL ?>modules/manufacturing/wo_view.php?id=<?= $wo['id'] ?>">
                            <?= htmlspecialchars($wo['wo_number']) ?>
                        </a>
                    </td>
                    <td class="small"><?= date('d M Y', strtotime($wo['planned_date'])) ?></td>
                    <td>
                        <div class="fw-semibold"><?= htmlspecialchars($wo['item_name']) ?></div>
                        <small class="text-muted">Code: <?= htmlspecialchars($wo['item_code']) ?></small>
                    </td>
                    <td class="text-end fw-semibold"><?= number_format((float)$wo['qty_planned'], 2) ?> <?= htmlspecialchars($wo['unit_symbol'] ?? '') ?></td>
                    <td class="text-end text-success fw-bold"><?= number_format((float)$wo['qty_produced'], 2) ?> <?= htmlspecialchars($wo['unit_symbol'] ?? '') ?></td>
                    <td><span class="badge bg-<?= $sc ?>"><?= ucfirst(str_replace('_',' ',$wo['status'])) ?></span></td>
                    <td>
                        <a href="<?= BASE_URL ?>modules/manufacturing/wo_view.php?id=<?= $wo['id'] ?>" class="btn btn-xs btn-outline-primary">
                            <i class="fas fa-eye me-1"></i>View
                        </a>
                    </td>
                </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php include BASE_PATH . 'templates/footer.php'; ?>
