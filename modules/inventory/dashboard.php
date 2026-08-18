<?php
/**
 * modules/inventory/dashboard.php — Inventory Dashboard
 */
require_once '../../config/config.php';
require_once '../items/Item.php';
require_once 'Inventory.php';

Auth::check();
$companyId = Auth::companyId();
$pageTitle = 'Inventory Dashboard';

$stats      = Item::getDashboardStats($companyId);
$lowStock   = Database::fetchAll(
    "SELECT i.id, i.code, i.name, i.min_stock, i.reorder_qty,
            u.symbol AS unit_symbol,
            COALESCE(SUM(sb.qty),0) AS total_qty
     FROM items i
     LEFT JOIN units u ON u.id=i.unit_id
     LEFT JOIN stock_balance sb ON sb.item_id=i.id AND sb.company_id=i.company_id
     WHERE i.company_id=? AND i.is_active=1 AND i.min_stock>0 AND i.item_type='goods'
     GROUP BY i.id
     HAVING total_qty < i.min_stock
     ORDER BY (total_qty/i.min_stock) ASC
     LIMIT 8",
    [$companyId]
);

$expiringBatches = Database::fetchAll(
    "SELECT ib.batch_number, ib.expiry_date,
            i.code AS item_code, i.name AS item_name,
            DATEDIFF(ib.expiry_date, CURDATE()) AS days_left,
            COALESCE((SELECT SUM(sb.qty) FROM stock_balance sb
                      WHERE sb.item_id=ib.item_id AND sb.batch_id=ib.id AND sb.company_id=ib.company_id),0) AS stock_qty
     FROM item_batches ib
     JOIN items i ON i.id=ib.item_id
     WHERE ib.company_id=? AND ib.is_active=1
       AND ib.expiry_date IS NOT NULL
       AND ib.expiry_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)
     ORDER BY ib.expiry_date ASC
     LIMIT 8",
    [$companyId]
);

$recentTransfers = Database::fetchAll(
    'SELECT st.voucher_no, st.transfer_date, st.status,
            fw.name AS from_wh, tw.name AS to_wh
     FROM stock_transfers st
     JOIN warehouses fw ON fw.id=st.from_warehouse_id
     JOIN warehouses tw ON tw.id=st.to_warehouse_id
     WHERE st.company_id=?
     ORDER BY st.created_at DESC LIMIT 6',
    [$companyId]
);

$recentAdjustments = Database::fetchAll(
    'SELECT sa.voucher_no, sa.adj_date, sa.adj_type, sa.status, w.name AS warehouse_name
     FROM stock_adjustments sa
     JOIN warehouses w ON w.id=sa.warehouse_id
     WHERE sa.company_id=?
     ORDER BY sa.created_at DESC LIMIT 6',
    [$companyId]
);

// Top items by stock value
$topByValue = Database::fetchAll(
    'SELECT i.id, i.code, i.name, u.symbol AS unit_symbol,
            COALESCE(SUM(sb.qty),0) AS total_qty,
            COALESCE(SUM(sb.value),0) AS total_value
     FROM items i
     LEFT JOIN units u ON u.id=i.unit_id
     LEFT JOIN stock_balance sb ON sb.item_id=i.id AND sb.company_id=i.company_id
     WHERE i.company_id=? AND i.is_active=1
     GROUP BY i.id
     ORDER BY total_value DESC LIMIT 8',
    [$companyId]
);

// Stock by warehouse
$warehouseStock = Database::fetchAll(
    'SELECT w.name, w.code,
            COUNT(DISTINCT sb.item_id) AS item_count,
            COALESCE(SUM(sb.value),0) AS total_value
     FROM warehouses w
     LEFT JOIN stock_balance sb ON sb.warehouse_id=w.id AND sb.company_id=w.company_id AND sb.qty>0
     WHERE w.company_id=? AND w.is_active=1
     GROUP BY w.id
     ORDER BY total_value DESC',
    [$companyId]
);

include '../../templates/header.php';
?>

<div class="page-header">
    <h1><i class="fas fa-warehouse me-2 text-primary"></i>Inventory Dashboard</h1>
    <div class="d-flex gap-2">
        <a href="../items/index.php" class="btn btn-outline-primary btn-sm">
            <i class="fas fa-boxes-stacked"></i> Items
        </a>
        <a href="transfer.php" class="btn btn-outline-info btn-sm">
            <i class="fas fa-exchange-alt"></i> Transfers
        </a>
        <a href="adjustment.php" class="btn btn-outline-warning btn-sm">
            <i class="fas fa-sliders"></i> Adjustments
        </a>
        <a href="barcode.php" class="btn btn-outline-dark btn-sm">
            <i class="fas fa-barcode"></i> Barcodes
        </a>
    </div>
</div>

<!-- KPI Cards -->
<div class="row g-3 mb-4">
    <div class="col-md-3">
        <div class="summary-card blue">
            <div class="label">Total Active Items</div>
            <div class="value"><?= number_format($stats['totalItems']) ?></div>
            <a href="../items/index.php" class="small text-muted">View all →</a>
        </div>
    </div>
    <div class="col-md-3">
        <div class="summary-card green">
            <div class="label">Total Stock Value</div>
            <div class="value" style="font-size:18px"><?= Currency::format($stats['totalStockValue'], $companyId) ?></div>
            <a href="../stock_reports/stock_summary.php?report=valuation" class="small text-muted">Valuation →</a>
        </div>
    </div>
    <div class="col-md-3">
        <div class="summary-card red">
            <div class="label"><i class="fas fa-triangle-exclamation me-1"></i>Low Stock Items</div>
            <div class="value"><?= $stats['lowStock'] ?></div>
            <a href="../stock_reports/stock_summary.php?report=low_stock" class="small text-danger">View →</a>
        </div>
    </div>
    <div class="col-md-3">
        <div class="summary-card" style="border-left:4px solid #F59E0B">
            <div class="label"><i class="fas fa-clock me-1"></i>Batches Expiring (30d)</div>
            <div class="value"><?= $stats['expiringBatches'] ?></div>
            <a href="../stock_reports/batch_report.php?expiring=1" class="small text-warning">View →</a>
        </div>
    </div>
</div>

<div class="row g-3 mb-3">
    <!-- Low Stock Alert -->
    <div class="col-md-6">
        <div class="card h-100">
            <div class="card-header d-flex justify-content-between align-items-center">
                <strong><i class="fas fa-triangle-exclamation text-danger me-2"></i>Low Stock Alerts</strong>
                <a href="../stock_reports/stock_summary.php?report=low_stock"
                   class="btn btn-xs btn-outline-danger">View All</a>
            </div>
            <div class="card-body p-0">
                <?php if (empty($lowStock)): ?>
                <div class="text-center text-success py-4">
                    <i class="fas fa-check-circle fs-3 mb-2"></i><br>All items above minimum stock
                </div>
                <?php else: ?>
                <table class="stmt-table">
                    <thead>
                        <tr><th>Item</th><th class="text-end">Stock</th><th class="text-end">Min</th><th class="text-center">Status</th></tr>
                    </thead>
                    <tbody>
                    <?php foreach ($lowStock as $ls):
                        $pct = $ls['min_stock'] > 0 ? ($ls['total_qty'] / $ls['min_stock'] * 100) : 0;
                    ?>
                    <tr>
                        <td>
                            <a href="../items/view.php?id=<?= $ls['id'] ?>" class="text-decoration-none fw-medium">
                                <?= htmlspecialchars($ls['name']) ?>
                            </a>
                            <small class="text-muted d-block"><?= htmlspecialchars($ls['code']) ?></small>
                        </td>
                        <td class="text-end text-danger fw-bold">
                            <?= rtrim(rtrim(number_format($ls['total_qty'],4),'0'),'.') ?>
                            <small><?= htmlspecialchars($ls['unit_symbol']??'') ?></small>
                        </td>
                        <td class="text-end text-muted small"><?= $ls['min_stock'] ?></td>
                        <td class="text-center" style="width:100px">
                            <div class="progress" style="height:6px">
                                <div class="progress-bar bg-danger"
                                     style="width:<?= min(100,$pct) ?>%"></div>
                            </div>
                            <small class="text-danger"><?= round($pct) ?>%</small>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Expiring Batches -->
    <div class="col-md-6">
        <div class="card h-100">
            <div class="card-header d-flex justify-content-between align-items-center">
                <strong><i class="fas fa-clock text-warning me-2"></i>Expiring Batches (30 Days)</strong>
                <a href="../stock_reports/batch_report.php?expiring=1"
                   class="btn btn-xs btn-outline-warning">View All</a>
            </div>
            <div class="card-body p-0">
                <?php if (empty($expiringBatches)): ?>
                <div class="text-center text-success py-4">
                    <i class="fas fa-check-circle fs-3 mb-2"></i><br>No batches expiring soon
                </div>
                <?php else: ?>
                <table class="stmt-table">
                    <thead>
                        <tr><th>Batch</th><th>Item</th><th class="text-center">Expiry</th><th class="text-end">Qty</th></tr>
                    </thead>
                    <tbody>
                    <?php foreach ($expiringBatches as $b): ?>
                    <tr class="<?= $b['days_left'] <= 7 ? 'table-danger' : 'table-warning' ?>">
                        <td><code><?= htmlspecialchars($b['batch_number']) ?></code></td>
                        <td class="small"><?= htmlspecialchars($b['item_name']) ?></td>
                        <td class="text-center small">
                            <?= date('d M Y', strtotime($b['expiry_date'])) ?>
                            <br><span class="badge bg-<?= $b['days_left']<=7?'danger':'warning text-dark' ?>">
                                <?= $b['days_left'] ?>d left
                            </span>
                        </td>
                        <td class="text-end fw-medium">
                            <?= rtrim(rtrim(number_format($b['stock_qty'],4),'0'),'.') ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<div class="row g-3 mb-3">
    <!-- Top Items by Value -->
    <div class="col-md-6">
        <div class="card">
            <div class="card-header d-flex justify-content-between">
                <strong><i class="fas fa-trophy text-warning me-2"></i>Top Items by Stock Value</strong>
                <a href="../stock_reports/stock_summary.php?report=valuation"
                   class="btn btn-xs btn-outline-secondary">Full Report</a>
            </div>
            <div class="card-body p-0">
                <table class="stmt-table">
                    <thead>
                        <tr><th>Item</th><th class="text-end">Qty</th><th class="text-end">Value</th></tr>
                    </thead>
                    <tbody>
                    <?php
                    $maxVal = !empty($topByValue) ? (float)$topByValue[0]['total_value'] : 1;
                    foreach ($topByValue as $tv): ?>
                    <tr>
                        <td>
                            <a href="../items/view.php?id=<?= $tv['id'] ?>" class="text-decoration-none fw-medium">
                                <?= htmlspecialchars($tv['name']) ?>
                            </a>
                            <div class="progress mt-1" style="height:3px">
                                <div class="progress-bar bg-success"
                                     style="width:<?= min(100, $maxVal > 0 ? ($tv['total_value']/$maxVal*100) : 0) ?>%"></div>
                            </div>
                        </td>
                        <td class="text-end text-muted small">
                            <?= rtrim(rtrim(number_format($tv['total_qty'],4),'0'),'.') ?>
                            <?= htmlspecialchars($tv['unit_symbol']??'') ?>
                        </td>
                        <td class="text-end fw-medium"><?= Currency::format($tv['total_value'], $companyId) ?></td>
                    </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Warehouse Breakdown -->
    <div class="col-md-6">
        <div class="card">
            <div class="card-header d-flex justify-content-between">
                <strong><i class="fas fa-warehouse me-2"></i>Stock by Warehouse</strong>
                <a href="../warehouses/index.php" class="btn btn-xs btn-outline-secondary">Manage</a>
            </div>
            <div class="card-body p-0">
                <table class="stmt-table">
                    <thead>
                        <tr><th>Warehouse</th><th class="text-end">Items</th><th class="text-end">Value</th></tr>
                    </thead>
                    <tbody>
                    <?php
                    $totalWhVal = array_sum(array_column($warehouseStock, 'total_value'));
                    foreach ($warehouseStock as $wh): ?>
                    <tr>
                        <td>
                            <span class="fw-medium"><?= htmlspecialchars($wh['name']) ?></span>
                            <code class="ms-1 small text-muted"><?= htmlspecialchars($wh['code']) ?></code>
                            <div class="progress mt-1" style="height:3px">
                                <div class="progress-bar bg-primary"
                                     style="width:<?= $totalWhVal > 0 ? round($wh['total_value']/$totalWhVal*100) : 0 ?>%"></div>
                            </div>
                        </td>
                        <td class="text-end text-muted"><?= $wh['item_count'] ?></td>
                        <td class="text-end fw-medium"><?= Currency::format($wh['total_value'], $companyId) ?></td>
                    </tr>
                    <?php endforeach; ?>
                    </tbody>
                    <?php if (!empty($warehouseStock)): ?>
                    <tfoot>
                        <tr class="table-dark fw-bold">
                            <td>Total</td>
                            <td></td>
                            <td class="text-end"><?= Currency::format($totalWhVal, $companyId) ?></td>
                        </tr>
                    </tfoot>
                    <?php endif; ?>
                </table>
            </div>
        </div>
    </div>
</div>

<div class="row g-3">
    <!-- Recent Transfers -->
    <div class="col-md-6">
        <div class="card">
            <div class="card-header d-flex justify-content-between">
                <strong><i class="fas fa-exchange-alt me-2 text-primary"></i>Recent Transfers</strong>
                <a href="transfer.php" class="btn btn-xs btn-outline-primary">All Transfers</a>
            </div>
            <div class="card-body p-0">
                <?php if (empty($recentTransfers)): ?>
                <div class="text-center text-muted py-3">No transfers yet.</div>
                <?php else: ?>
                <table class="stmt-table">
                    <thead>
                        <tr><th>Voucher</th><th>Date</th><th>From → To</th><th class="text-center">Status</th></tr>
                    </thead>
                    <tbody>
                    <?php foreach ($recentTransfers as $t):
                        $sc = ['draft'=>'secondary','confirmed'=>'success','cancelled'=>'danger'];
                    ?>
                    <tr>
                        <td><a href="transfer.php?view=<?= htmlspecialchars($t['voucher_no']) ?>"
                               class="text-decoration-none"><?= htmlspecialchars($t['voucher_no']) ?></a></td>
                        <td class="small"><?= date('d M', strtotime($t['transfer_date'])) ?></td>
                        <td class="small">
                            <span class="text-danger"><?= htmlspecialchars($t['from_wh']) ?></span>
                            <i class="fas fa-arrow-right mx-1 text-muted"></i>
                            <span class="text-success"><?= htmlspecialchars($t['to_wh']) ?></span>
                        </td>
                        <td class="text-center">
                            <span class="badge bg-<?= $sc[$t['status']] ?>"><?= ucfirst($t['status']) ?></span>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Recent Adjustments -->
    <div class="col-md-6">
        <div class="card">
            <div class="card-header d-flex justify-content-between">
                <strong><i class="fas fa-sliders me-2 text-warning"></i>Recent Adjustments</strong>
                <a href="adjustment.php" class="btn btn-xs btn-outline-warning">All Adjustments</a>
            </div>
            <div class="card-body p-0">
                <?php if (empty($recentAdjustments)): ?>
                <div class="text-center text-muted py-3">No adjustments yet.</div>
                <?php else: ?>
                <table class="stmt-table">
                    <thead>
                        <tr><th>Voucher</th><th>Date</th><th>Warehouse</th><th>Type</th><th class="text-center">Status</th></tr>
                    </thead>
                    <tbody>
                    <?php foreach ($recentAdjustments as $a):
                        $sc = ['draft'=>'secondary','confirmed'=>'success','cancelled'=>'danger'];
                    ?>
                    <tr>
                        <td><a href="adjustment.php?view=<?= $a['voucher_no'] ?>"
                               class="text-decoration-none"><?= htmlspecialchars($a['voucher_no']) ?></a></td>
                        <td class="small"><?= date('d M', strtotime($a['adj_date'])) ?></td>
                        <td class="small text-muted"><?= htmlspecialchars($a['warehouse_name']) ?></td>
                        <td><span class="badge bg-warning text-dark"><?= ucfirst(str_replace('_',' ',$a['adj_type'])) ?></span></td>
                        <td class="text-center"><span class="badge bg-<?= $sc[$a['status']] ?>"><?= ucfirst($a['status']) ?></span></td>
                    </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php include '../../templates/footer.php'; ?>
