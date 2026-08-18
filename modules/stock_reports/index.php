<?php
/**
 * modules/stock_reports/index.php
 * Stock Reports — uses real stock_balance table
 *
 * stock_balance: company_id, item_id, warehouse_id, batch_id, qty, value, avg_cost
 * reorder_rules: company_id, item_id, warehouse_id, reorder_level, reorder_qty, max_stock_level
 */
require_once '../../config/config.php';
Auth::check();
$companyId   = Auth::companyId();
$pageTitle   = 'Stock Reports';

$report      = $_GET['report'] ?? 'summary';
$warehouseId = (int)($_GET['warehouse_id'] ?? 0);
$categoryId  = (int)($_GET['category_id'] ?? 0);

$warehouses = Database::fetchAll("SELECT id, name FROM warehouses WHERE company_id=? AND is_active=1 ORDER BY name", [$companyId]);
try { $categories = Database::fetchAll("SELECT id, name FROM item_categories WHERE company_id=? ORDER BY name", [$companyId]); }
catch (Exception $e) { $categories = []; }

$reportData  = [];
$totalValue  = 0;
$totalQty    = 0;
$lowCount    = 0;

// Build stock summary from stock_balance (current totals per item)
$where  = ['i.company_id = ?'];
$params = [$companyId];
if ($categoryId) { $where[] = 'i.category_id = ?'; $params[] = $categoryId; }
$whereStr = implode(' AND ', $where);

// Stock summary joining stock_balance
$sbWhere  = 'sb.company_id = ?';
$sbParams = [$companyId];
if ($warehouseId) { $sbWhere .= ' AND sb.warehouse_id = ?'; $sbParams[] = $warehouseId; }

$reportData = Database::fetchAll(
    "SELECT i.id, i.code, i.name, i.purchase_price, i.sales_price, i.min_stock AS reorder_level,
            ic.name AS category_name, u.symbol AS unit,
            COALESCE(SUM(sb.qty), 0) AS qty_on_hand,
            COALESCE(SUM(sb.value), 0) AS stock_value,
            COALESCE(AVG(sb.avg_cost), i.purchase_price) AS avg_cost
     FROM items i
     LEFT JOIN item_categories ic ON ic.id = i.category_id
     LEFT JOIN units u ON u.id = i.unit_id
     LEFT JOIN stock_balance sb ON sb.item_id = i.id AND ({$sbWhere})
     WHERE {$whereStr} AND i.is_active = 1
     GROUP BY i.id
     ORDER BY i.name",
    array_merge($params, $sbParams)
);

foreach ($reportData as &$row) {
    $totalValue += (float)$row['stock_value'];
    $totalQty   += (float)$row['qty_on_hand'];
    if ((float)$row['reorder_level'] > 0 && (float)$row['qty_on_hand'] <= (float)$row['reorder_level']) {
        $lowCount++;
    }
}
unset($row);

include BASE_PATH . 'templates/header.php';
?>

<div class="page-header">
    <h1><i class="fas fa-chart-line me-2"></i>Stock Reports</h1>
    <button onclick="window.print()" class="btn btn-outline-secondary btn-sm no-print"><i class="fas fa-print"></i></button>
</div>

<!-- Report Type Tabs -->
<div class="no-print mb-3 d-flex gap-2 flex-wrap">
    <a href="?report=summary<?= $warehouseId?"&warehouse_id=$warehouseId":"" ?>" class="btn btn-sm btn-<?= $report==='summary'?'primary':'outline-primary' ?>">
        <i class="fas fa-warehouse me-1"></i>Stock Summary
    </a>
    <a href="?report=low_stock<?= $warehouseId?"&warehouse_id=$warehouseId":"" ?>" class="btn btn-sm btn-<?= $report==='low_stock'?'danger':'outline-danger' ?>">
        <i class="fas fa-triangle-exclamation me-1"></i>Low Stock Alerts
    </a>
    <a href="<?= BASE_URL ?>modules/inventory/stock_ledger/index.php" class="btn btn-sm btn-outline-info">
        <i class="fas fa-list-check me-1"></i>Stock Ledger
    </a>
    <a href="<?= BASE_URL ?>modules/inventory/reorder/index.php" class="btn btn-sm btn-outline-warning">
        <i class="fas fa-bell me-1"></i>Reorder Alerts
    </a>
</div>

<!-- Filters -->
<div class="card mb-3 no-print">
    <div class="card-body py-2">
        <form method="get" class="row g-2 align-items-end">
            <input type="hidden" name="report" value="<?= htmlspecialchars($report) ?>">
            <div class="col-md-3">
                <select name="warehouse_id" class="form-select form-select-sm">
                    <option value="">All Warehouses</option>
                    <?php foreach ($warehouses as $w): ?>
                    <option value="<?= $w['id'] ?>" <?= $warehouseId==$w['id']?'selected':'' ?>><?= htmlspecialchars($w['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <select name="category_id" class="form-select form-select-sm">
                    <option value="">All Categories</option>
                    <?php foreach ($categories as $cat): ?>
                    <option value="<?= $cat['id'] ?>" <?= $categoryId==$cat['id']?'selected':'' ?>><?= htmlspecialchars($cat['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <button class="btn btn-primary btn-sm w-100">Apply</button>
            </div>
        </form>
    </div>
</div>

<!-- Summary Cards -->
<div class="row g-3 mb-4">
    <div class="col-md-3">
        <div class="summary-card blue">
            <div class="label">Total Items</div>
            <div class="value"><?= count($reportData) ?></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="summary-card green">
            <div class="label">Total Stock Value</div>
            <div class="value" style="font-size:18px"><?= Currency::format($totalValue, $companyId) ?></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="summary-card red">
            <div class="label">Low Stock Items</div>
            <div class="value"><?= $lowCount ?></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="summary-card">
            <div class="label">Out of Stock</div>
            <div class="value"><?= count(array_filter($reportData, fn($r)=>(float)$r['qty_on_hand'] <= 0)) ?></div>
        </div>
    </div>
</div>

<!-- Stock Table -->
<div class="card">
    <div class="card-header"><strong>Stock Summary</strong> — <?= $warehouseId ? 'Selected Warehouse' : 'All Warehouses' ?></div>
    <div class="table-responsive">
        <table class="stmt-table">
            <thead>
                <tr>
                    <th>#</th>
                    <th>Code</th>
                    <th>Item Name</th>
                    <th>Category</th>
                    <th>Unit</th>
                    <th class="text-end">Qty on Hand</th>
                    <th class="text-end">Avg Cost</th>
                    <th class="text-end">Stock Value</th>
                    <th class="text-end">MRP/Sale Price</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                <?php
                $filtered = $report === 'low_stock'
                    ? array_filter($reportData, fn($r) => (float)$r['reorder_level']>0 && (float)$r['qty_on_hand'] <= (float)$r['reorder_level'])
                    : $reportData;
                ?>
                <?php if (empty($filtered)): ?>
                <tr>
                    <td colspan="10" class="text-center text-muted py-4">
                        <?= $report === 'low_stock' ? '✅ No low stock items found!' : 'No items found.' ?>
                    </td>
                </tr>
                <?php else: ?>
                <?php foreach (array_values($filtered) as $i => $row): ?>
                <?php
                    $qty      = (float)$row['qty_on_hand'];
                    $reorder  = (float)$row['reorder_level'];
                    $isLow    = $reorder > 0 && $qty <= $reorder;
                    $isOut    = $qty <= 0;
                    $rowClass = $isOut ? 'table-danger' : ($isLow ? 'table-warning' : '');
                ?>
                <tr class="<?= $rowClass ?>">
                    <td class="text-muted small"><?= $i+1 ?></td>
                    <td><code><?= htmlspecialchars($row['code']) ?></code></td>
                    <td>
                        <a href="<?= BASE_URL ?>modules/inventory/stock_ledger/index.php?item_id=<?= $row['id'] ?>"
                           class="fw-semibold text-decoration-none">
                            <?= htmlspecialchars($row['name']) ?>
                        </a>
                    </td>
                    <td class="small text-muted"><?= htmlspecialchars($row['category_name'] ?? '—') ?></td>
                    <td><?= htmlspecialchars($row['unit'] ?? '—') ?></td>
                    <td class="text-end fw-semibold <?= $isOut?'text-danger':'' ?>">
                        <?= number_format($qty, 3) ?>
                        <?php if ($isLow && !$isOut): ?>
                        <span class="badge bg-warning text-dark ms-1" style="font-size:10px">Low</span>
                        <?php endif; ?>
                    </td>
                    <td class="text-end small"><?= Currency::format((float)$row['avg_cost'], $companyId) ?></td>
                    <td class="text-end"><?= Currency::format((float)$row['stock_value'], $companyId) ?></td>
                    <td class="text-end small"><?= Currency::format((float)$row['sales_price'], $companyId) ?></td>
                    <td>
                        <?php if ($isOut): ?>
                        <span class="badge bg-danger">Out of Stock</span>
                        <?php elseif ($isLow): ?>
                        <span class="badge bg-warning text-dark">Low Stock</span>
                        <?php else: ?>
                        <span class="badge bg-success">In Stock</span>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
            <tfoot>
                <tr class="table-dark">
                    <td colspan="7" class="text-end fw-bold">Total Stock Value:</td>
                    <td class="text-end fw-bold"><?= Currency::format($totalValue, $companyId) ?></td>
                    <td colspan="2"></td>
                </tr>
            </tfoot>
        </table>
    </div>
</div>

<?php include BASE_PATH . 'templates/footer.php'; ?>
