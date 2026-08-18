<?php
/**
 * modules/manufacturing/job_cost_report.php  —  Job Costing Summary Report
 */
require_once dirname(__DIR__, 2) . '/config/config.php';
require_once __DIR__ . '/Manufacturing.php';

Auth::check();
$companyId = Auth::companyId();
$pageTitle = 'Job Costing Report';

$filters = [
    'from_date' => $_GET['from_date'] ?? date('Y-m-01'),
    'to_date'   => $_GET['to_date']   ?? date('Y-m-t'),
    'status'    => $_GET['status']    ?? '',
];

$rows = Manufacturing::getJobCostReport($companyId, $filters);

// Aggregate totals
$totalMaterial = array_sum(array_column($rows, 'material_cost'));
$totalOverhead = array_sum(array_column($rows, 'overhead_cost'));
$totalCost     = array_sum(array_column($rows, 'total_cost'));
$totalQtyPlan  = array_sum(array_column($rows, 'qty_planned'));

include BASE_PATH . 'templates/header.php';
?>

<div class="page-header no-print">
    <h1><i class="fas fa-chart-bar me-2 text-primary"></i>Job Costing Report</h1>
    <div class="d-flex gap-2">
        <button class="btn btn-outline-secondary btn-sm" onclick="window.print()">
            <i class="fas fa-print me-1"></i>Print
        </button>
        <a href="<?= BASE_URL ?>modules/manufacturing/wo_list.php" class="btn btn-outline-secondary btn-sm">
            <i class="fas fa-industry me-1"></i>Work Orders
        </a>
    </div>
</div>

<!-- Filters -->
<div class="card shadow-sm mb-3 no-print">
    <div class="card-body py-2">
        <form method="get" class="row g-2 align-items-end">
            <div class="col-md-3">
                <label class="form-label small fw-semibold">From Date</label>
                <input type="date" name="from_date" class="form-control form-control-sm"
                       value="<?= $filters['from_date'] ?>">
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold">To Date</label>
                <input type="date" name="to_date" class="form-control form-control-sm"
                       value="<?= $filters['to_date'] ?>">
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold">Status</label>
                <select name="status" class="form-select form-select-sm">
                    <option value="">All Status</option>
                    <option value="draft" <?= $filters['status']==='draft'?'selected':'' ?>>Draft</option>
                    <option value="released" <?= $filters['status']==='released'?'selected':'' ?>>Released</option>
                    <option value="in_progress" <?= $filters['status']==='in_progress'?'selected':'' ?>>In Progress</option>
                    <option value="completed" <?= $filters['status']==='completed'?'selected':'' ?>>Completed</option>
                </select>
            </div>
            <div class="col-auto">
                <button class="btn btn-primary btn-sm"><i class="fas fa-filter me-1"></i>Filter</button>
                <a href="index.php" class="btn btn-outline-secondary btn-sm">Reset</a>
            </div>
        </form>
    </div>
</div>

<!-- Key Performance Indicators -->
<div class="row g-3 mb-3">
    <div class="col-md-3">
        <div class="summary-card blue">
            <div class="label">Total Work Orders</div>
            <div class="value"><?= count($rows) ?></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="summary-card green">
            <div class="label">Total Material Cost</div>
            <div class="value"><?= Currency::format($totalMaterial, $companyId) ?></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="summary-card orange">
            <div class="label">Total Overhead Cost</div>
            <div class="value"><?= Currency::format($totalOverhead, $companyId) ?></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="summary-card red">
            <div class="label">Total Production Cost</div>
            <div class="value"><?= Currency::format($totalCost, $companyId) ?></div>
        </div>
    </div>
</div>

<!-- Main Data Table -->
<div class="card shadow-sm">
    <div class="table-responsive">
        <table class="stmt-table">
            <thead>
                <tr>
                    <th>WO #</th>
                    <th>Date</th>
                    <th>Finished Item</th>
                    <th>Status</th>
                    <th class="text-end">Qty Planned</th>
                    <th class="text-end">Material Cost</th>
                    <th class="text-end">Overhead Cost</th>
                    <th class="text-end">Total Cost</th>
                    <th class="text-end">Unit Cost</th>
                    <th class="no-print">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($rows)): ?>
                <tr>
                    <td colspan="10" class="text-center text-muted py-4">
                        <i class="fas fa-clipboard-list fa-2x mb-2 d-block text-muted"></i>
                        No work orders found for the selected period.
                    </td>
                </tr>
                <?php else: foreach ($rows as $r):
                    $sc = match($r['status']) {
                        'completed'   => 'success',
                        'in_progress' => 'primary',
                        'released'    => 'info',
                        'draft'       => 'secondary',
                        default       => 'dark'
                    };
                ?>
                <tr>
                    <td class="fw-semibold">
                        <a href="<?= BASE_URL ?>modules/manufacturing/wo_view.php?id=<?= $r['wo_id'] ?>">
                            <?= htmlspecialchars($r['wo_number']) ?>
                        </a>
                    </td>
                    <td class="small"><?= date('d M Y', strtotime($r['planned_date'])) ?></td>
                    <td>
                        <div class="fw-semibold"><?= htmlspecialchars($r['finished_item_name']) ?></div>
                        <small class="text-muted"><code><?= htmlspecialchars($r['finished_item_code']) ?></code></small>
                    </td>
                    <td><span class="badge bg-<?= $sc ?>"><?= ucfirst(str_replace('_',' ',$r['status'])) ?></span></td>
                    <td class="text-end fw-semibold"><?= number_format((float)$r['qty_planned'], 2) ?></td>
                    <td class="text-end"><?= Currency::format((float)$r['material_cost'], $companyId) ?></td>
                    <td class="text-end text-muted"><?= Currency::format((float)$r['overhead_cost'], $companyId) ?></td>
                    <td class="text-end fw-bold text-success"><?= Currency::format((float)$r['total_cost'], $companyId) ?></td>
                    <td class="text-end fw-bold"><?= Currency::format((float)$r['unit_cost'], $companyId) ?></td>
                    <td class="no-print">
                        <a href="<?= BASE_URL ?>modules/manufacturing/wo_view.php?id=<?= $r['wo_id'] ?>"
                           class="btn btn-xs btn-outline-primary" title="View Details">
                            <i class="fas fa-eye"></i>
                        </a>
                    </td>
                </tr>
                <?php endforeach; endif; ?>
            </tbody>
            <?php if (!empty($rows)): ?>
            <tfoot>
                <tr class="table-dark">
                    <td colspan="4" class="fw-bold text-end">Grand Total:</td>
                    <td class="text-end fw-bold"><?= number_format($totalQtyPlan, 2) ?></td>
                    <td class="text-end fw-bold"><?= Currency::format($totalMaterial, $companyId) ?></td>
                    <td class="text-end fw-bold"><?= Currency::format($totalOverhead, $companyId) ?></td>
                    <td class="text-end fw-bold text-success"><?= Currency::format($totalCost, $companyId) ?></td>
                    <td colspan="2"></td>
                </tr>
            </tfoot>
            <?php endif; ?>
        </table>
    </div>
</div>

<?php include BASE_PATH . 'templates/footer.php'; ?>
