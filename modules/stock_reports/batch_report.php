<?php
/**
 * modules/stock_reports/batch_report.php — Batch Expiry & Status Report
 */
require_once '../../config/config.php';
Auth::check();
$companyId = Auth::companyId();
$company   = Company::getCurrent();
$pageTitle = 'Batch Report';

$expiring   = !empty($_GET['expiring']);
$expired    = !empty($_GET['expired']);
$itemId     = (int)($_GET['item_id'] ?? 0);
$days       = max(1, (int)($_GET['days'] ?? 30));

$where  = ['ib.company_id=?', "ib.expiry_date IS NOT NULL"];
$params = [$companyId];

if ($expiring && !$expired) {
    $where[]  = 'ib.expiry_date >= CURDATE()';
    $where[]  = "ib.expiry_date <= DATE_ADD(CURDATE(), INTERVAL ? DAY)";
    $params[] = $days;
} elseif ($expired) {
    $where[] = 'ib.expiry_date < CURDATE()';
}

if ($itemId) {
    $where[]  = 'ib.item_id=?';
    $params[] = $itemId;
}

$whereStr = implode(' AND ', $where);

$batches = Database::fetchAll(
    "SELECT ib.*,
            i.code AS item_code, i.name AS item_name,
            u.symbol AS unit_symbol,
            DATEDIFF(ib.expiry_date, CURDATE()) AS days_to_expiry,
            COALESCE((
                SELECT SUM(sb.qty) FROM stock_balance sb
                WHERE sb.item_id=ib.item_id AND sb.batch_id=ib.id AND sb.company_id=ib.company_id
            ),0) AS stock_qty,
            COALESCE((
                SELECT SUM(sb.value) FROM stock_balance sb
                WHERE sb.item_id=ib.item_id AND sb.batch_id=ib.id AND sb.company_id=ib.company_id
            ),0) AS stock_value
     FROM item_batches ib
     JOIN items i ON i.id=ib.item_id
     LEFT JOIN units u ON u.id=i.unit_id
     WHERE $whereStr
     ORDER BY ib.expiry_date ASC",
    $params
);

include '../../templates/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3 no-print">
    <h1><i class="fas fa-clock me-2 text-warning"></i>Batch Expiry Report</h1>
    <button class="btn btn-outline-primary btn-sm" onclick="window.print()">
        <i class="fas fa-print"></i> Print
    </button>
</div>

<!-- Filters -->
<div class="card mb-3 no-print">
    <div class="card-body py-2">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-auto">
                <div class="form-check form-check-inline">
                    <input class="form-check-input" type="checkbox" name="expiring" id="chkExpiring"
                           value="1" <?= $expiring?'checked':'' ?>>
                    <label class="form-check-label small" for="chkExpiring">Expiring</label>
                </div>
                <div class="form-check form-check-inline">
                    <input class="form-check-input" type="checkbox" name="expired" id="chkExpired"
                           value="1" <?= $expired?'checked':'' ?>>
                    <label class="form-check-label small" for="chkExpired">Already Expired</label>
                </div>
            </div>
            <div class="col-md-2">
                <label class="form-label small mb-1">Expiring within (days)</label>
                <input type="number" name="days" class="form-control form-control-sm"
                       value="<?= $days ?>" min="1">
            </div>
            <div class="col-auto">
                <button type="submit" class="btn btn-sm btn-primary"><i class="fas fa-filter"></i> Apply</button>
                <a href="batch_report.php" class="btn btn-sm btn-outline-secondary ms-1">Reset</a>
            </div>
        </form>
    </div>
</div>

<?php if ($expiring || $expired): ?>
<div class="alert alert-<?= $expired?'danger':'warning' ?> d-flex gap-2 align-items-center">
    <i class="fas fa-triangle-exclamation fs-5"></i>
    <span>
        <?= $expired ? 'Showing expired batches.' : "Showing batches expiring within $days days." ?>
        <strong><?= count($batches) ?> batch(es)</strong> found.
        Stock at risk: <strong><?= Currency::format(array_sum(array_column($batches,'stock_value')), $companyId) ?></strong>
    </span>
</div>
<?php endif; ?>

<div class="card">
    <div class="card-body p-0">
        <table class="stmt-table">
            <thead>
                <tr>
                    <th>Batch No</th><th>Item</th><th>Lot No</th>
                    <th style="width:100px">Mfg Date</th>
                    <th style="width:110px">Expiry Date</th>
                    <th style="width:90px" class="text-center">Days Left</th>
                    <th style="width:90px" class="text-end">Stock Qty</th>
                    <th style="width:100px" class="text-end">Stock Value</th>
                    <th style="width:80px" class="text-end">MRP</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($batches)): ?>
            <tr><td colspan="9" class="text-center py-4 text-muted">No matching batches found.</td></tr>
            <?php else: ?>
            <?php foreach ($batches as $b):
                $daysLeft = (int)$b['days_to_expiry'];
                $isExpired = $daysLeft < 0;
                $isCritical = !$isExpired && $daysLeft <= 7;
                $isWarning  = !$isExpired && !$isCritical && $daysLeft <= 30;
                $rowClass   = $isExpired ? 'table-danger' : ($isCritical ? 'table-danger' : ($isWarning ? 'table-warning' : ''));
            ?>
            <tr class="<?= $rowClass ?>">
                <td><code class="fw-bold"><?= htmlspecialchars($b['batch_number']) ?></code></td>
                <td>
                    <div class="fw-medium"><?= htmlspecialchars($b['item_name']) ?></div>
                    <small class="text-muted"><?= htmlspecialchars($b['item_code']) ?></small>
                </td>
                <td class="small text-muted"><?= htmlspecialchars($b['lot_number']??'—') ?></td>
                <td class="small"><?= $b['manufacture_date'] ? date('d M Y',strtotime($b['manufacture_date'])) : '—' ?></td>
                <td class="small fw-bold"><?= date('d M Y',strtotime($b['expiry_date'])) ?></td>
                <td class="text-center">
                    <?php if ($isExpired): ?>
                    <span class="badge bg-danger">Expired <?= abs($daysLeft) ?>d ago</span>
                    <?php elseif ($isCritical): ?>
                    <span class="badge bg-danger"><?= $daysLeft ?>d left</span>
                    <?php elseif ($isWarning): ?>
                    <span class="badge bg-warning text-dark"><?= $daysLeft ?>d left</span>
                    <?php else: ?>
                    <span class="text-muted"><?= $daysLeft ?>d</span>
                    <?php endif; ?>
                </td>
                <td class="text-end <?= $b['stock_qty']>0?'text-success fw-medium':'text-muted' ?>">
                    <?= rtrim(rtrim(number_format($b['stock_qty'],4),'0'),'.') ?>
                    <small><?= htmlspecialchars($b['unit_symbol']??'') ?></small>
                </td>
                <td class="text-end <?= $b['stock_value']>0?'fw-medium':'' ?>">
                    <?= $b['stock_value']>0 ? Currency::format($b['stock_value'],$companyId) : '—' ?>
                </td>
                <td class="text-end text-muted"><?= $b['mrp']>0?Currency::format($b['mrp'],$companyId):'—' ?></td>
            </tr>
            <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
            <?php if (!empty($batches)): ?>
            <tfoot>
                <tr class="table-dark fw-bold">
                    <td colspan="6" class="text-end">Total at Risk</td>
                    <td class="text-end"><?= rtrim(rtrim(number_format(array_sum(array_column($batches,'stock_qty')),4),'0'),'.') ?></td>
                    <td class="text-end"><?= Currency::format(array_sum(array_column($batches,'stock_value')),$companyId) ?></td>
                    <td></td>
                </tr>
            </tfoot>
            <?php endif; ?>
        </table>
    </div>
</div>

<style>
@media print {
    .no-print{display:none!important}
    .stmt-table th{background:#333!important;-webkit-print-color-adjust:exact;print-color-adjust:exact}
    body{font-size:11px}
}
</style>

<?php include '../../templates/footer.php'; ?>
