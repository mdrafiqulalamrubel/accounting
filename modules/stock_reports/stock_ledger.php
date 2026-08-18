<?php
/**
 * modules/stock_reports/stock_ledger.php — Stock Ledger Report
 */
require_once '../../config/config.php';
require_once '../inventory/Inventory.php';

Auth::check();
$companyId = Auth::companyId();
$pageTitle = 'Stock Ledger';
$company   = Company::getCurrent();

$fromDate    = $_GET['from_date']    ?? date('Y-m-01');
$toDate      = $_GET['to_date']      ?? date('Y-m-t');
$itemId      = (int)($_GET['item_id']      ?? 0);
$warehouseId = (int)($_GET['warehouse_id'] ?? 0);
$batchId     = (int)($_GET['batch_id']     ?? 0);

if (!$itemId) {
    // Show item picker if no item selected
    $items = Database::fetchAll(
        'SELECT i.id, i.code, i.name, ic.name AS category_name
         FROM items i
         LEFT JOIN item_categories ic ON ic.id = i.category_id
         WHERE i.company_id=? AND i.is_active=1 ORDER BY ic.name, i.name',
        [$companyId]
    );
    include '../../templates/header.php';
    ?>
    <div class="page-header">
        <h1><i class="fas fa-list-check me-2 text-warning"></i>Stock Ledger</h1>
    </div>
    <div class="card">
        <div class="card-header"><strong>Select an Item to View Ledger</strong></div>
        <div class="card-body">
            <div class="row g-2 mb-3">
                <div class="col-md-4">
                    <input type="text" id="itemSearch" class="form-control form-control-sm"
                           placeholder="Search item..." oninput="filterItems()">
                </div>
            </div>
            <div class="table-responsive">
            <table class="stmt-table" id="itemPicker">
                <thead>
                    <tr><th>Code</th><th>Item Name</th><th>Category</th><th class="text-center">Select</th></tr>
                </thead>
                <tbody>
                <?php foreach ($items as $it): ?>
                <tr data-name="<?= strtolower(htmlspecialchars($it['name'])) ?>"
                    data-code="<?= strtolower(htmlspecialchars($it['code'])) ?>">
                    <td><code><?= htmlspecialchars($it['code']) ?></code></td>
                    <td><?= htmlspecialchars($it['name']) ?></td>
                    <td class="text-muted small"><?= htmlspecialchars($it['category_name'] ?? '—') ?></td>
                    <td class="text-center">
                        <a href="stock_ledger.php?item_id=<?= $it['id'] ?>"
                           class="btn btn-sm btn-outline-primary">View Ledger</a>
                    </td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            </div>
        </div>
    </div>
    <script>
    function filterItems() {
        const q = document.getElementById('itemSearch').value.toLowerCase();
        document.querySelectorAll('#itemPicker tbody tr').forEach(tr => {
            const match = tr.dataset.name.includes(q) || tr.dataset.code.includes(q);
            tr.style.display = match ? '' : 'none';
        });
    }
    </script>
    <?php include '../../templates/footer.php'; ?>
    <?php exit;
}

// Load item details
$item = Database::fetchOne(
    'SELECT i.*, u.symbol AS unit_symbol FROM items i
     LEFT JOIN units u ON u.id = i.unit_id
     WHERE i.id=? AND i.company_id=?',
    [$itemId, $companyId]
);
if (!$item) { header('Location: stock_ledger.php'); exit; }

// Build ledger query
$where  = ['sl.company_id=?', 'sl.item_id=?', 'sl.transaction_date>=?', 'sl.transaction_date<=?'];
$params = [$companyId, $itemId, $fromDate, $toDate];

if ($warehouseId) {
    $where[]  = 'sl.warehouse_id=?';
    $params[] = $warehouseId;
}
if ($batchId) {
    $where[]  = 'sl.batch_id=?';
    $params[] = $batchId;
}

$whereStr = implode(' AND ', $where);

// Opening balance (before fromDate)
$obWhere  = ['sl.company_id=?', 'sl.item_id=?', 'sl.transaction_date<?'];
$obParams = [$companyId, $itemId, $fromDate];
if ($warehouseId) { $obWhere[]  = 'sl.warehouse_id=?'; $obParams[] = $warehouseId; }
if ($batchId)     { $obWhere[]  = 'sl.batch_id=?';     $obParams[] = $batchId; }
$obWhereStr = implode(' AND ', $obWhere);

$obRow = Database::fetchOne(
    "SELECT COALESCE(SUM(sl.in_qty),0) AS total_in,
            COALESCE(SUM(sl.out_qty),0) AS total_out
     FROM stock_ledger sl WHERE $obWhereStr",
    $obParams
);
$openingQty = (float)$obRow['total_in'] - (float)$obRow['total_out'];

// Ledger rows
$rows = Database::fetchAll(
    "SELECT sl.*,
            w.name  AS warehouse_name,
            ib.batch_number,
            ib.expiry_date
     FROM stock_ledger sl
     LEFT JOIN warehouses   w  ON w.id  = sl.warehouse_id
     LEFT JOIN item_batches ib ON ib.id = sl.batch_id
     WHERE $whereStr
     ORDER BY sl.transaction_date ASC, sl.id ASC",
    $params
);

// Attach running balance
$running  = $openingQty;
$totalIn  = 0.0;
$totalOut = 0.0;
$totalInVal = 0.0;
$totalOutVal= 0.0;
foreach ($rows as &$row) {
    $in  = (float)$row['in_qty'];
    $out = (float)$row['out_qty'];
    $running   += $in - $out;
    $totalIn   += $in;
    $totalOut  += $out;
    $totalInVal  += $in  * (float)$row['rate'];
    $totalOutVal += $out * (float)$row['rate'];
    $row['running_balance'] = $running;
}
unset($row);
$closingQty = $openingQty + $totalIn - $totalOut;

$warehouses = Database::fetchAll('SELECT id,name FROM warehouses WHERE company_id=? AND is_active=1 ORDER BY name', [$companyId]);
$batches    = Database::fetchAll('SELECT id,batch_number FROM item_batches WHERE item_id=? AND company_id=? ORDER BY batch_number', [$itemId, $companyId]);

$txTypeColors = [
    'purchase'=>'success','sale'=>'danger','transfer'=>'primary','adjustment'=>'warning',
    'opening'=>'info','return_in'=>'success','return_out'=>'danger',
];

include '../../templates/header.php';
?>

<!-- Header -->
<div class="d-flex justify-content-between align-items-center mb-3 no-print">
    <div class="d-flex align-items-center gap-2">
        <a href="stock_ledger.php" class="btn btn-outline-secondary btn-sm">
            <i class="fas fa-arrow-left"></i>
        </a>
        <div>
            <h5 class="mb-0">Stock Ledger — <?= htmlspecialchars($item['name']) ?></h5>
            <small class="text-muted"><code><?= htmlspecialchars($item['code']) ?></code>
                <?php if ($item['unit_symbol']): ?> | Unit: <?= htmlspecialchars($item['unit_symbol']) ?><?php endif; ?>
            </small>
        </div>
    </div>
    <div class="d-flex gap-2">
        <button class="btn btn-outline-primary btn-sm" onclick="window.print()">
            <i class="fas fa-print"></i> Print
        </button>
        <a href="stock_ledger_export.php?<?= http_build_query($_GET) ?>"
           class="btn btn-outline-success btn-sm">
            <i class="fas fa-file-csv"></i> Export CSV
        </a>
    </div>
</div>

<!-- Filters -->
<div class="card mb-3 no-print">
    <div class="card-body py-2">
        <form method="GET" class="row g-2 align-items-end">
            <input type="hidden" name="item_id" value="<?= $itemId ?>">
            <div class="col-md-2">
                <label class="form-label small mb-1">From Date</label>
                <input type="date" name="from_date" class="form-control form-control-sm" value="<?= $fromDate ?>">
            </div>
            <div class="col-md-2">
                <label class="form-label small mb-1">To Date</label>
                <input type="date" name="to_date" class="form-control form-control-sm" value="<?= $toDate ?>">
            </div>
            <div class="col-md-3">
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
            <?php if (!empty($batches)): ?>
            <div class="col-md-2">
                <label class="form-label small mb-1">Batch</label>
                <select name="batch_id" class="form-select form-select-sm">
                    <option value="">All Batches</option>
                    <?php foreach ($batches as $b): ?>
                    <option value="<?= $b['id'] ?>" <?= $batchId===$b['id']?'selected':'' ?>>
                        <?= htmlspecialchars($b['batch_number']) ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php endif; ?>
            <div class="col-auto">
                <button type="submit" class="btn btn-sm btn-primary"><i class="fas fa-filter"></i> Apply</button>
                <a href="stock_ledger.php?item_id=<?= $itemId ?>" class="btn btn-sm btn-outline-secondary ms-1">Reset</a>
            </div>
        </form>
    </div>
</div>

<!-- Summary Cards -->
<div class="row g-3 mb-3">
    <div class="col-md-2">
        <div class="summary-card blue">
            <div class="label">Opening Stock</div>
            <div class="value" style="font-size:18px">
                <?= rtrim(rtrim(number_format($openingQty, 4), '0'), '.') ?>
                <small><?= htmlspecialchars($item['unit_symbol'] ?? '') ?></small>
            </div>
        </div>
    </div>
    <div class="col-md-2">
        <div class="summary-card green">
            <div class="label">Total IN</div>
            <div class="value" style="font-size:18px"><?= rtrim(rtrim(number_format($totalIn,4),'0'),'.') ?></div>
            <small class="text-muted"><?= Currency::format($totalInVal, $companyId) ?></small>
        </div>
    </div>
    <div class="col-md-2">
        <div class="summary-card red">
            <div class="label">Total OUT</div>
            <div class="value" style="font-size:18px"><?= rtrim(rtrim(number_format($totalOut,4),'0'),'.') ?></div>
            <small class="text-muted"><?= Currency::format($totalOutVal, $companyId) ?></small>
        </div>
    </div>
    <div class="col-md-2">
        <div class="summary-card <?= $closingQty < ($item['min_stock']??0) && $item['min_stock']>0 ? 'red' : 'green' ?>">
            <div class="label">Closing Stock</div>
            <div class="value" style="font-size:18px">
                <?= rtrim(rtrim(number_format($closingQty, 4), '0'), '.') ?>
                <small><?= htmlspecialchars($item['unit_symbol'] ?? '') ?></small>
            </div>
        </div>
    </div>
    <div class="col-md-2">
        <div class="summary-card">
            <div class="label">Net Movement</div>
            <?php $net = $totalIn - $totalOut; ?>
            <div class="value <?= $net >= 0 ? 'text-success' : 'text-danger' ?>" style="font-size:18px">
                <?= $net >= 0 ? '+' : '' ?><?= rtrim(rtrim(number_format($net,4),'0'),'.') ?>
            </div>
        </div>
    </div>
    <div class="col-md-2">
        <div class="summary-card">
            <div class="label">Transactions</div>
            <div class="value" style="font-size:18px"><?= count($rows) ?></div>
        </div>
    </div>
</div>

<!-- PRINT HEADER -->
<div class="print-header text-center mb-3">
    <h4 class="mb-0"><?= htmlspecialchars($company['name'] ?? APP_NAME) ?></h4>
    <h5 class="mt-1 mb-0">Stock Ledger</h5>
    <strong><?= htmlspecialchars($item['code'].' — '.$item['name']) ?></strong><br>
    <small>Period: <?= date('d M Y',strtotime($fromDate)) ?> — <?= date('d M Y',strtotime($toDate)) ?></small>
    <?php if ($warehouseId): ?>
    <?php $wn = Database::fetchOne('SELECT name FROM warehouses WHERE id=?',[$warehouseId]); ?>
    <small> | Warehouse: <?= htmlspecialchars($wn['name']??'') ?></small>
    <?php endif; ?>
</div>

<!-- Ledger Table -->
<div class="card statement-card">
    <div class="card-header bg-warning text-dark d-flex justify-content-between">
        <strong><?= htmlspecialchars($item['code'].' — '.$item['name']) ?></strong>
        <span class="small"><?= date('d M Y',strtotime($fromDate)) ?> to <?= date('d M Y',strtotime($toDate)) ?></span>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
        <table class="stmt-table">
            <thead>
                <tr>
                    <th style="width:95px">Date</th>
                    <th style="width:100px">Type</th>
                    <th>Reference / Narration</th>
                    <th style="width:90px">Warehouse</th>
                    <th style="width:70px">Batch</th>
                    <th style="width:80px" class="text-end">Rate</th>
                    <th style="width:80px" class="text-end">IN</th>
                    <th style="width:80px" class="text-end">OUT</th>
                    <th style="width:90px" class="text-end">Balance</th>
                </tr>
            </thead>
            <tbody>
                <!-- Opening Balance Row -->
                <tr class="table-warning fw-semibold">
                    <td><?= date('d M Y',strtotime($fromDate)) ?></td>
                    <td colspan="3"><em>Opening Balance</em></td>
                    <td colspan="2"></td>
                    <td class="text-end"><?= $openingQty > 0 ? rtrim(rtrim(number_format($openingQty,4),'0'),'.') : '' ?></td>
                    <td class="text-end"><?= $openingQty < 0 ? rtrim(rtrim(number_format(abs($openingQty),4),'0'),'.') : '' ?></td>
                    <td class="text-end fw-bold">
                        <?= rtrim(rtrim(number_format(abs($openingQty),4),'0'),'.')?>
                        <small><?= htmlspecialchars($item['unit_symbol']??'') ?></small>
                    </td>
                </tr>

                <?php if (empty($rows)): ?>
                <tr><td colspan="9" class="text-center text-muted py-3"><em>No transactions in this period</em></td></tr>
                <?php else: ?>
                <?php foreach ($rows as $row): ?>
                <tr>
                    <td class="text-nowrap small"><?= date('d M Y',strtotime($row['transaction_date'])) ?></td>
                    <td>
                        <span class="badge bg-<?= $txTypeColors[$row['transaction_type']] ?? 'secondary' ?>">
                            <?= ucfirst(str_replace('_',' ',$row['transaction_type'])) ?>
                        </span>
                    </td>
                    <td class="small">
                        <?php if ($row['ref_type']): ?>
                        <span class="text-muted"><?= htmlspecialchars($row['ref_type']) ?></span>
                        <?php endif; ?>
                        <?php if ($row['ref_id']): ?>
                        <code class="ms-1">#<?= $row['ref_id'] ?></code>
                        <?php endif; ?>
                    </td>
                    <td class="small text-muted"><?= htmlspecialchars($row['warehouse_name'] ?? '—') ?></td>
                    <td class="small">
                        <?php if ($row['batch_number']): ?>
                        <code><?= htmlspecialchars($row['batch_number']) ?></code>
                        <?php else: ?>—
                        <?php endif; ?>
                    </td>
                    <td class="text-end small text-muted">
                        <?= $row['rate'] > 0 ? Currency::format($row['rate'], $companyId) : '—' ?>
                    </td>
                    <td class="text-end dr fw-medium">
                        <?= $row['in_qty'] > 0 ? rtrim(rtrim(number_format($row['in_qty'],4),'0'),'.') : '' ?>
                    </td>
                    <td class="text-end cr fw-medium">
                        <?= $row['out_qty'] > 0 ? rtrim(rtrim(number_format($row['out_qty'],4),'0'),'.') : '' ?>
                    </td>
                    <td class="text-end fw-medium">
                        <?= rtrim(rtrim(number_format($row['running_balance'],4),'0'),'.') ?>
                        <small class="text-muted"><?= htmlspecialchars($item['unit_symbol']??'') ?></small>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
            <tfoot>
                <tr class="table-secondary fw-bold">
                    <td colspan="5" class="text-end">Period Total</td>
                    <td></td>
                    <td class="text-end dr"><?= rtrim(rtrim(number_format($totalIn,4),'0'),'.') ?></td>
                    <td class="text-end cr"><?= rtrim(rtrim(number_format($totalOut,4),'0'),'.') ?></td>
                    <td></td>
                </tr>
                <tr class="table-dark fw-bold">
                    <td><?= date('d M Y',strtotime($toDate)) ?></td>
                    <td colspan="5"><em>Closing Balance</em></td>
                    <td class="text-end"><?= $closingQty > 0 ? rtrim(rtrim(number_format($closingQty,4),'0'),'.') : '' ?></td>
                    <td class="text-end"><?= $closingQty < 0 ? rtrim(rtrim(number_format(abs($closingQty),4),'0'),'.') : '' ?></td>
                    <td class="text-end">
                        <?= rtrim(rtrim(number_format(abs($closingQty),4),'0'),'.') ?>
                        <small><?= htmlspecialchars($item['unit_symbol']??'') ?></small>
                    </td>
                </tr>
            </tfoot>
        </table>
        </div>
    </div>
</div>

<style>
@media print {
    .no-print{display:none!important} .print-header{display:block!important}
    .card{border:1px solid #999!important;box-shadow:none!important}
    .card-header{-webkit-print-color-adjust:exact;print-color-adjust:exact}
    body{font-size:11px}
    .stmt-table th{background:#333!important;color:#fff!important}
}
@media screen { .print-header{display:none} }
.statement-card{box-shadow:0 1px 8px rgba(0,0,0,.1)}
</style>

<?php include '../../templates/footer.php'; ?>
