<?php
/**
 * modules/stock_reports/stock_summary.php
 * Stock Summary | Stock Valuation | Low Stock | Movement Summary
 */
require_once '../../config/config.php';
require_once '../inventory/Inventory.php';

Auth::check();
$companyId = Auth::companyId();
$company   = Company::getCurrent();

$reportType  = $_GET['report'] ?? 'summary';   // summary | valuation | low_stock | movement
$warehouseId = (int)($_GET['warehouse_id'] ?? 0);
$categoryId  = (int)($_GET['category_id']  ?? 0);
$fromDate    = $_GET['from_date'] ?? date('Y-m-01');
$toDate      = $_GET['to_date']   ?? date('Y-m-t');

$reportLabels = [
    'summary'    => 'Stock Summary',
    'valuation'  => 'Stock Valuation',
    'low_stock'  => 'Low Stock Report',
    'movement'   => 'Stock Movement Summary',
];
$pageTitle = $reportLabels[$reportType] ?? 'Stock Report';

$warehouses = Database::fetchAll('SELECT id,name FROM warehouses WHERE company_id=? AND is_active=1 ORDER BY name', [$companyId]);
$categories = Database::fetchAll('SELECT id,name FROM item_categories WHERE company_id=? ORDER BY name', [$companyId]);

// ── DATA ─────────────────────────────────────────────────────────────
$data = [];

if ($reportType === 'summary' || $reportType === 'valuation') {
    $data = Inventory::getStockSummary($companyId, $warehouseId ?: null, $categoryId ?: null);

} elseif ($reportType === 'low_stock') {
    $data = Database::fetchAll(
        "SELECT i.id, i.code, i.name, i.min_stock, i.reorder_qty,
                ic.name AS category_name,
                u.symbol AS unit_symbol,
                COALESCE(SUM(sb.qty),0) AS total_qty,
                COALESCE(SUM(sb.value),0) AS total_value
         FROM items i
         LEFT JOIN item_categories ic ON ic.id = i.category_id
         LEFT JOIN units           u  ON u.id  = i.unit_id
         LEFT JOIN stock_balance   sb ON sb.item_id = i.id AND sb.company_id = i.company_id
         WHERE i.company_id=? AND i.is_active=1
           AND i.item_type != 'service'
           AND i.min_stock > 0
         GROUP BY i.id
         HAVING total_qty < i.min_stock
         ORDER BY (total_qty / i.min_stock) ASC, i.name ASC",
        [$companyId]
    );

} elseif ($reportType === 'movement') {
    $whFilter = $warehouseId ? 'AND sl.warehouse_id=?' : '';
    $params   = [$companyId, $fromDate, $toDate];
    if ($warehouseId) $params[] = $warehouseId;

    $data = Database::fetchAll(
        "SELECT i.id, i.code, i.name, ic.name AS category_name, u.symbol AS unit_symbol,
                COALESCE(SUM(sl.in_qty),0)   AS total_in,
                COALESCE(SUM(sl.out_qty),0)  AS total_out,
                COALESCE(SUM(sl.in_qty * sl.rate),0)  AS value_in,
                COALESCE(SUM(sl.out_qty * sl.rate),0) AS value_out
         FROM items i
         LEFT JOIN item_categories ic ON ic.id = i.category_id
         LEFT JOIN units           u  ON u.id  = i.unit_id
         LEFT JOIN stock_ledger    sl ON sl.item_id=i.id AND sl.company_id=i.company_id
                AND sl.transaction_date BETWEEN ? AND ? $whFilter
         WHERE i.company_id=? AND i.is_active=1 AND i.item_type != 'service'
         GROUP BY i.id
         HAVING (total_in > 0 OR total_out > 0)
         ORDER BY ic.name, i.name",
        array_merge([$companyId], [$fromDate, $toDate], $warehouseId ? [$warehouseId] : [], [$companyId])
    );
}

// Totals
$grandTotalValue = array_sum(array_column($data, 'total_value'));
$grandTotalQty   = array_sum(array_column($data, 'total_qty'));

include '../../templates/header.php';
?>

<!-- Top Bar -->
<div class="d-flex justify-content-between align-items-center mb-3 no-print">
    <h1><i class="fas fa-chart-bar me-2 text-primary"></i><?= $pageTitle ?></h1>
    <div class="d-flex gap-2">
        <button class="btn btn-outline-primary btn-sm" onclick="window.print()">
            <i class="fas fa-print"></i> Print
        </button>
        <a href="?<?= http_build_query(array_merge($_GET, ['export'=>'csv'])) ?>"
           class="btn btn-outline-success btn-sm">
            <i class="fas fa-file-csv"></i> CSV
        </a>
    </div>
</div>

<!-- Report Type Tabs -->
<div class="btn-group btn-group-sm mb-3 no-print">
    <?php foreach ($reportLabels as $key => $lbl): ?>
    <a href="?report=<?= $key ?>"
       class="btn btn-<?= $reportType===$key ? 'primary' : 'outline-secondary' ?>">
        <?= $lbl ?>
    </a>
    <?php endforeach; ?>
</div>

<!-- Filters -->
<div class="card mb-3 no-print">
    <div class="card-body py-2">
        <form method="GET" class="row g-2 align-items-end">
            <input type="hidden" name="report" value="<?= $reportType ?>">
            <?php if (in_array($reportType, ['movement'])): ?>
            <div class="col-md-2">
                <label class="form-label small mb-1">From</label>
                <input type="date" name="from_date" class="form-control form-control-sm" value="<?= $fromDate ?>">
            </div>
            <div class="col-md-2">
                <label class="form-label small mb-1">To</label>
                <input type="date" name="to_date" class="form-control form-control-sm" value="<?= $toDate ?>">
            </div>
            <?php endif; ?>
            <div class="col-md-2">
                <label class="form-label small mb-1">Warehouse</label>
                <select name="warehouse_id" class="form-select form-select-sm">
                    <option value="">All Warehouses</option>
                    <?php foreach ($warehouses as $w): ?>
                    <option value="<?= $w['id'] ?>" <?= $warehouseId===$w['id']?'selected':'' ?>>
                        <?= htmlspecialchars($w['name']) ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small mb-1">Category</label>
                <select name="category_id" class="form-select form-select-sm">
                    <option value="">All Categories</option>
                    <?php foreach ($categories as $c): ?>
                    <option value="<?= $c['id'] ?>" <?= $categoryId===$c['id']?'selected':'' ?>>
                        <?= htmlspecialchars($c['name']) ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-auto">
                <button type="submit" class="btn btn-sm btn-primary"><i class="fas fa-filter"></i> Apply</button>
            </div>
        </form>
    </div>
</div>

<!-- PRINT HEADER -->
<div class="print-header text-center mb-3">
    <h4><?= htmlspecialchars($company['name'] ?? APP_NAME) ?></h4>
    <h5><?= $pageTitle ?></h5>
    <?php if (in_array($reportType, ['movement'])): ?>
    <small>Period: <?= date('d M Y',strtotime($fromDate)) ?> — <?= date('d M Y',strtotime($toDate)) ?></small>
    <?php else: ?>
    <small>As of: <?= date('d M Y') ?></small>
    <?php endif; ?>
</div>

<!-- ================================================================
     STOCK SUMMARY / VALUATION
     ================================================================ -->
<?php if (in_array($reportType, ['summary', 'valuation'])): ?>
<div class="row g-3 mb-3">
    <div class="col-md-3">
        <div class="summary-card blue">
            <div class="label">Total Items</div>
            <div class="value"><?= count($data) ?></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="summary-card green">
            <div class="label">Total Stock Value</div>
            <div class="value" style="font-size:18px"><?= Currency::format($grandTotalValue, $companyId) ?></div>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-body p-0">
        <div class="table-responsive">
        <table class="stmt-table">
            <thead>
                <tr>
                    <th style="width:90px">Code</th>
                    <th>Item Name</th>
                    <th style="width:100px">Category</th>
                    <th style="width:80px" class="text-center">Unit</th>
                    <th style="width:100px" class="text-end">Qty in Stock</th>
                    <?php if ($reportType === 'valuation'): ?>
                    <th style="width:100px" class="text-end">Avg Cost</th>
                    <th style="width:120px" class="text-end">Stock Value</th>
                    <th style="width:100px" class="text-end">Sales Price</th>
                    <th style="width:120px" class="text-end">Market Value</th>
                    <?php else: ?>
                    <th style="width:120px" class="text-end">Stock Value</th>
                    <th style="width:100px">Locations</th>
                    <?php endif; ?>
                    <th style="width:80px" class="text-center no-print">Action</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($data)): ?>
            <tr><td colspan="10" class="text-center py-4 text-muted">No stock data found.</td></tr>
            <?php else: ?>
            <?php
            $prevCat = '';
            foreach ($data as $row):
                if ($row['category_name'] !== $prevCat):
                    $prevCat = $row['category_name'];
            ?>
                <tr class="table-secondary">
                    <td colspan="<?= $reportType==='valuation' ? 9 : 8 ?>" class="fw-bold small ps-2">
                        <i class="fas fa-folder me-1"></i><?= htmlspecialchars($row['category_name'] ?? 'Uncategorised') ?>
                    </td>
                </tr>
            <?php endif; ?>
            <tr>
                <td><code><?= htmlspecialchars($row['code']) ?></code></td>
                <td class="fw-medium"><?= htmlspecialchars($row['name']) ?></td>
                <td class="text-muted small"><?= htmlspecialchars($row['category_name'] ?? '—') ?></td>
                <td class="text-center small"><?= htmlspecialchars($row['unit_symbol'] ?? '—') ?></td>
                <td class="text-end <?= $row['total_qty'] <= 0 ? 'text-danger' : 'text-success' ?> fw-medium">
                    <?= rtrim(rtrim(number_format($row['total_qty'],4),'0'),'.') ?>
                    <?php if (isset($row['min_stock']) && $row['min_stock'] > 0 && $row['total_qty'] < $row['min_stock']): ?>
                    <i class="fas fa-triangle-exclamation text-danger ms-1" title="Below minimum stock"></i>
                    <?php endif; ?>
                </td>
                <?php if ($reportType === 'valuation'): ?>
                <td class="text-end text-muted small"><?= Currency::format($row['avg_cost'], $companyId) ?></td>
                <td class="text-end fw-medium"><?= Currency::format($row['total_value'], $companyId) ?></td>
                <td class="text-end text-muted"><?= Currency::format($row['sales_price'], $companyId) ?></td>
                <td class="text-end <?= ($row['total_qty'] * $row['sales_price']) > $row['total_value'] ? 'text-success' : 'text-danger' ?>">
                    <?= Currency::format($row['total_qty'] * $row['sales_price'], $companyId) ?>
                </td>
                <?php else: ?>
                <td class="text-end"><?= Currency::format($row['total_value'], $companyId) ?></td>
                <td class="text-muted small"><?= htmlspecialchars($row['warehouses'] ?? '—') ?></td>
                <?php endif; ?>
                <td class="text-center no-print">
                    <a href="stock_ledger.php?item_id=<?= $row['id'] ?>"
                       class="btn btn-outline-warning btn-xs" title="Ledger">
                        <i class="fas fa-list"></i>
                    </a>
                </td>
            </tr>
            <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
            <tfoot>
                <tr class="table-dark fw-bold">
                    <td colspan="4" class="text-end">Total</td>
                    <td class="text-end"><?= rtrim(rtrim(number_format($grandTotalQty,4),'0'),'.') ?></td>
                    <?php if ($reportType === 'valuation'): ?>
                    <td></td>
                    <td class="text-end"><?= Currency::format($grandTotalValue, $companyId) ?></td>
                    <td></td>
                    <td class="text-end">
                        <?= Currency::format(array_sum(array_map(fn($r)=>$r['total_qty']*$r['sales_price'],$data)), $companyId) ?>
                    </td>
                    <?php else: ?>
                    <td class="text-end"><?= Currency::format($grandTotalValue, $companyId) ?></td>
                    <td></td>
                    <?php endif; ?>
                    <td class="no-print"></td>
                </tr>
            </tfoot>
        </table>
        </div>
    </div>
</div>

<?php elseif ($reportType === 'low_stock'): ?>
<!-- ================================================================
     LOW STOCK REPORT
     ================================================================ -->
<div class="alert alert-warning d-flex align-items-center gap-2 mb-3">
    <i class="fas fa-triangle-exclamation fs-5"></i>
    <span><?= count($data) ?> item(s) below minimum stock level.</span>
</div>

<div class="card">
    <div class="card-body p-0">
        <table class="stmt-table">
            <thead>
                <tr>
                    <th>Code</th><th>Item Name</th><th>Category</th><th class="text-center">Unit</th>
                    <th class="text-end">Current Stock</th>
                    <th class="text-end">Min Stock</th>
                    <th class="text-end text-danger">Shortage</th>
                    <th class="text-end">Reorder Qty</th>
                    <th class="text-center no-print">Action</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($data)): ?>
            <tr><td colspan="9" class="text-center py-4 text-success">
                <i class="fas fa-check-circle me-2"></i>All items are above minimum stock levels!
            </td></tr>
            <?php else: ?>
            <?php foreach ($data as $row):
                $shortage = (float)$row['min_stock'] - (float)$row['total_qty'];
                $pct = $row['min_stock'] > 0 ? ($row['total_qty'] / $row['min_stock'] * 100) : 0;
            ?>
            <tr>
                <td><code><?= htmlspecialchars($row['code']) ?></code></td>
                <td class="fw-medium"><?= htmlspecialchars($row['name']) ?></td>
                <td class="text-muted small"><?= htmlspecialchars($row['category_name']??'—') ?></td>
                <td class="text-center small"><?= htmlspecialchars($row['unit_symbol']??'—') ?></td>
                <td class="text-end text-danger fw-bold">
                    <?= rtrim(rtrim(number_format($row['total_qty'],4),'0'),'.') ?>
                    <div class="progress mt-1" style="height:4px">
                        <div class="progress-bar bg-danger" style="width:<?= min(100,$pct) ?>%"></div>
                    </div>
                </td>
                <td class="text-end"><?= rtrim(rtrim(number_format($row['min_stock'],4),'0'),'.') ?></td>
                <td class="text-end text-danger fw-bold"><?= rtrim(rtrim(number_format($shortage,4),'0'),'.') ?></td>
                <td class="text-end text-primary"><?= rtrim(rtrim(number_format($row['reorder_qty'],4),'0'),'.') ?></td>
                <td class="text-center no-print">
                    <a href="stock_ledger.php?item_id=<?= $row['id'] ?>"
                       class="btn btn-xs btn-outline-warning">Ledger</a>
                </td>
            </tr>
            <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php elseif ($reportType === 'movement'): ?>
<!-- ================================================================
     STOCK MOVEMENT SUMMARY
     ================================================================ -->
<div class="row g-3 mb-3">
    <div class="col-md-3">
        <div class="summary-card green">
            <div class="label">Total IN Value</div>
            <div class="value" style="font-size:16px"><?= Currency::format(array_sum(array_column($data,'value_in')),$companyId) ?></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="summary-card red">
            <div class="label">Total OUT Value</div>
            <div class="value" style="font-size:16px"><?= Currency::format(array_sum(array_column($data,'value_out')),$companyId) ?></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="summary-card blue">
            <div class="label">Items with Movement</div>
            <div class="value"><?= count($data) ?></div>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-body p-0">
        <table class="stmt-table">
            <thead>
                <tr>
                    <th>Code</th><th>Item Name</th><th>Category</th><th class="text-center">Unit</th>
                    <th class="text-end">Qty IN</th>
                    <th class="text-end">Value IN</th>
                    <th class="text-end">Qty OUT</th>
                    <th class="text-end">Value OUT</th>
                    <th class="text-end">Net Qty</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($data as $row): $net = (float)$row['total_in'] - (float)$row['total_out']; ?>
            <tr>
                <td><code><?= htmlspecialchars($row['code']) ?></code></td>
                <td class="fw-medium"><?= htmlspecialchars($row['name']) ?></td>
                <td class="text-muted small"><?= htmlspecialchars($row['category_name']??'—') ?></td>
                <td class="text-center small"><?= htmlspecialchars($row['unit_symbol']??'—') ?></td>
                <td class="text-end dr"><?= rtrim(rtrim(number_format($row['total_in'],4),'0'),'.') ?></td>
                <td class="text-end text-muted small"><?= Currency::format($row['value_in'],$companyId) ?></td>
                <td class="text-end cr"><?= rtrim(rtrim(number_format($row['total_out'],4),'0'),'.') ?></td>
                <td class="text-end text-muted small"><?= Currency::format($row['value_out'],$companyId) ?></td>
                <td class="text-end fw-bold <?= $net>=0?'text-success':'text-danger' ?>">
                    <?= $net>=0?'+':'' ?><?= rtrim(rtrim(number_format($net,4),'0'),'.') ?>
                </td>
            </tr>
            <?php endforeach; ?>
            </tbody>
            <tfoot>
                <tr class="table-dark fw-bold">
                    <td colspan="4" class="text-end">Total</td>
                    <td class="text-end dr"><?= rtrim(rtrim(number_format(array_sum(array_column($data,'total_in')),4),'0'),'.') ?></td>
                    <td class="text-end"><?= Currency::format(array_sum(array_column($data,'value_in')),$companyId) ?></td>
                    <td class="text-end cr"><?= rtrim(rtrim(number_format(array_sum(array_column($data,'total_out')),4),'0'),'.') ?></td>
                    <td class="text-end"><?= Currency::format(array_sum(array_column($data,'value_out')),$companyId) ?></td>
                    <td></td>
                </tr>
            </tfoot>
        </table>
    </div>
</div>
<?php endif; ?>

<style>
@media print {
    .no-print{display:none!important} .print-header{display:block!important}
    .card{border:1px solid #999!important;box-shadow:none!important}
    .stmt-table th{background:#333!important;-webkit-print-color-adjust:exact;print-color-adjust:exact}
    body{font-size:11px}
}
@media screen { .print-header{display:none} }
</style>

<?php include '../../templates/footer.php'; ?>
