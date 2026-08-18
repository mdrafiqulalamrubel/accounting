<?php
/**
 * modules/manufacturing/wo_list.php  —  Work Order list
 */
require_once dirname(__DIR__, 2) . '/config/config.php';
require_once __DIR__ . '/Manufacturing.php';

Auth::check();
$companyId = Auth::companyId();
$pageTitle = 'Work Orders';

$filters = [
    'status'    => $_GET['status']    ?? '',
    'from_date' => $_GET['from_date'] ?? date('Y-m-01'),
    'to_date'   => $_GET['to_date']   ?? date('Y-m-t'),
    'search'    => $_GET['search']    ?? '',
];

// AJAX status change
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    try {
        Manufacturing::updateWOStatus((int)$_POST['id'], $_POST['status'], $companyId);
        echo json_encode(['ok' => true, 'msg' => 'Work order status updated.']);
    } catch (Exception $e) {
        echo json_encode(['ok' => false, 'msg' => $e->getMessage()]);
    }
    exit;
}

$workOrders = Manufacturing::getWorkOrders($companyId, $filters);

$statusConfig = [
    'draft'       => ['Draft',       'warning'],
    'released'    => ['Released',    'primary'],
    'in_progress' => ['In Progress', 'info'],
    'completed'   => ['Completed',   'success'],
    'cancelled'   => ['Cancelled',   'secondary'],
];

include BASE_PATH . 'templates/header.php';
?>

<div class="page-header">
    <h1><i class="fas fa-industry me-2 text-success"></i>Work Orders</h1>
    <a href="<?= BASE_URL ?>modules/manufacturing/wo_form.php" class="btn btn-success btn-sm">
        <i class="fas fa-plus me-1"></i>New Work Order
    </a>
</div>

<!-- Summary cards -->
<?php
$byStatus  = array_count_values(array_column($workOrders, 'status'));
$totalCost = array_sum(array_column($workOrders, 'total_cost'));
?>
<div class="row g-3 mb-3">
    <div class="col-sm-2">
        <div class="summary-card blue"><div class="label">Total</div><div class="value"><?= count($workOrders) ?></div></div>
    </div>
    <div class="col-sm-2">
        <div class="summary-card yellow"><div class="label">Draft</div><div class="value"><?= $byStatus['draft'] ?? 0 ?></div></div>
    </div>
    <div class="col-sm-2">
        <div class="summary-card blue"><div class="label">Released</div><div class="value"><?= $byStatus['released'] ?? 0 ?></div></div>
    </div>
    <div class="col-sm-2">
        <div class="summary-card yellow"><div class="label">In Progress</div><div class="value"><?= $byStatus['in_progress'] ?? 0 ?></div></div>
    </div>
    <div class="col-sm-2">
        <div class="summary-card green"><div class="label">Completed</div><div class="value"><?= $byStatus['completed'] ?? 0 ?></div></div>
    </div>
    <div class="col-sm-2">
        <div class="summary-card green"><div class="label">Est. Total Cost</div><div class="value" style="font-size:16px"><?= Currency::format($totalCost, $companyId) ?></div></div>
    </div>
</div>

<!-- Filter card -->
<div class="card mb-3">
    <div class="card-body py-2">
        <form method="get" class="row g-2 align-items-center">
            <div class="col-md-3">
                <input type="text" name="search" class="form-control form-control-sm"
                       placeholder="WO #, product name, code…"
                       value="<?= htmlspecialchars($filters['search']) ?>">
            </div>
            <div class="col-md-2">
                <select name="status" class="form-select form-select-sm">
                    <option value="">All Statuses</option>
                    <?php foreach ($statusConfig as $sKey => [$sLabel, $sColor]): ?>
                    <option value="<?= $sKey ?>" <?= $filters['status'] === $sKey ? 'selected' : '' ?>><?= $sLabel ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <input type="date" name="from_date" class="form-control form-control-sm"
                       value="<?= htmlspecialchars($filters['from_date']) ?>">
            </div>
            <div class="col-md-2">
                <input type="date" name="to_date" class="form-control form-control-sm"
                       value="<?= htmlspecialchars($filters['to_date']) ?>">
            </div>
            <div class="col-md-3">
                <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-search me-1"></i>Filter</button>
                <a href="<?= BASE_URL ?>modules/manufacturing/wo_list.php" class="btn btn-outline-secondary btn-sm">Reset</a>
            </div>
        </form>
    </div>
</div>

<!-- Main Table -->
<div class="card shadow-sm">
    <div class="table-responsive">
        <table class="stmt-table">
            <thead>
                <tr>
                    <th>WO #</th>
                    <th>Date</th>
                    <th>Finished Product</th>
                    <th>BOM Version</th>
                    <th class="text-end">Qty Planned</th>
                    <th class="text-end">Qty Produced</th>
                    <th class="text-end">Est. Unit Cost</th>
                    <th class="text-end">Total Cost</th>
                    <th>Status</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($workOrders)): ?>
            <tr>
                <td colspan="10" class="text-center text-muted py-4">
                    <i class="fas fa-industry fa-2x mb-2 d-block text-muted"></i>
                    No work orders found matching criteria.
                </td>
            </tr>
            <?php else: ?>
            <?php foreach ($workOrders as $wo):
                [$sLabel, $sBadge] = $statusConfig[$wo['status']] ?? [$wo['status'], 'secondary'];
            ?>
            <tr>
                <td>
                    <a href="<?= BASE_URL ?>modules/manufacturing/wo_view.php?id=<?= $wo['id'] ?>" class="fw-bold">
                        <?= htmlspecialchars($wo['wo_number']) ?>
                    </a>
                </td>
                <td class="small"><?= date('d M Y', strtotime($wo['planned_date'])) ?></td>
                <td>
                    <div class="fw-semibold"><?= htmlspecialchars($wo['finished_item_name']) ?></div>
                    <small class="text-muted"><code><?= htmlspecialchars($wo['finished_item_code']) ?></code></small>
                </td>
                <td><small class="text-muted"><?= htmlspecialchars($wo['bom_code']) ?> (v<?= $wo['bom_version'] ?>)</small></td>
                <td class="text-end fw-semibold"><?= number_format((float)$wo['qty_planned'], 2) ?> <?= htmlspecialchars($wo['unit_symbol'] ?? '') ?></td>
                <td class="text-end text-success fw-bold"><?= number_format((float)$wo['qty_produced'], 2) ?> <?= htmlspecialchars($wo['unit_symbol'] ?? '') ?></td>
                <td class="text-end"><?= Currency::format((float)$wo['unit_cost'], $companyId) ?></td>
                <td class="text-end fw-semibold"><?= Currency::format((float)$wo['total_cost'], $companyId) ?></td>
                <td><span class="badge bg-<?= $sBadge ?>"><?= $sLabel ?></span></td>
                <td>
                    <a href="<?= BASE_URL ?>modules/manufacturing/wo_view.php?id=<?= $wo['id'] ?>" class="btn btn-xs btn-outline-primary" title="View Details">
                        <i class="fas fa-eye"></i>
                    </a>
                    <?php if ($wo['status'] === 'draft'): ?>
                    <a href="<?= BASE_URL ?>modules/manufacturing/wo_form.php?id=<?= $wo['id'] ?>" class="btn btn-xs btn-outline-secondary" title="Edit">
                        <i class="fas fa-edit"></i>
                    </a>
                    <button class="btn btn-xs btn-outline-success" onclick="changeStatus(<?= $wo['id'] ?>, 'released')" title="Release Order">
                        <i class="fas fa-play"></i>
                    </button>
                    <?php endif; ?>
                    <?php if ($wo['status'] === 'released'): ?>
                    <button class="btn btn-xs btn-outline-info" onclick="changeStatus(<?= $wo['id'] ?>, 'in_progress')" title="Start Production">
                        <i class="fas fa-hammer"></i>
                    </button>
                    <?php endif; ?>
                    <?php if (in_array($wo['status'], ['released', 'in_progress'])): ?>
                    <button class="btn btn-xs btn-outline-danger" onclick="changeStatus(<?= $wo['id'] ?>, 'cancelled')" title="Cancel Order">
                        <i class="fas fa-ban"></i>
                    </button>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
function changeStatus(id, status) {
    const labels = {released:'Release', in_progress:'Start Production', cancelled:'Cancel', completed:'Complete'};
    if (!confirm((labels[status]||status) + ' this work order?')) return;
    const fd = new FormData();
    fd.append('id', id);
    fd.append('status', status);
    fetch('', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(d => {
            if (d.ok) { alert(d.msg); location.reload(); }
            else alert('Error: ' + d.msg);
        });
}
</script>

<?php include BASE_PATH . 'templates/footer.php'; ?>
