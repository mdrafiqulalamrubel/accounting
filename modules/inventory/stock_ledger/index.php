<?php
/**
 * modules/inventory/stock_ledger/index.php
 * Stock Ledger — real DB schema (stock_ledger table)
 *
 * Actual columns: id, company_id, item_id, warehouse_id, batch_id,
 *   transaction_type (purchase|sale|transfer|adjustment|opening|return_in|return_out|manufacture|consume),
 *   transaction_date, ref_type, ref_id, in_qty, out_qty, rate, value,
 *   balance_qty, balance_value, created_at
 */
require_once '../../../config/config.php';

Auth::check();
$companyId = Auth::companyId();
$pageTitle = 'Stock Ledger';

$itemId      = (int)($_GET['item_id'] ?? 0);
$warehouseId = (int)($_GET['warehouse_id'] ?? 0);
$fromDate    = $_GET['from_date'] ?? date('Y-m-01');
$toDate      = $_GET['to_date']   ?? date('Y-m-d');
$page        = max(1,(int)($_GET['page'] ?? 1));
$perPage     = 50;

$items = Database::fetchAll(
    "SELECT id, code, name FROM items WHERE company_id=? AND is_active=1 ORDER BY name",
    [$companyId]
);
$warehouses = Database::fetchAll(
    "SELECT id, name FROM warehouses WHERE company_id=? AND is_active=1 ORDER BY name",
    [$companyId]
);

$ledger     = [];
$totalIn    = 0;
$totalOut   = 0;
$openingQty = 0;
$openingVal = 0;
$selectedItem = null;

if ($itemId) {
    $selectedItem = Database::fetchOne(
        "SELECT i.*, u.symbol AS unit_symbol FROM items i LEFT JOIN units u ON u.id=i.unit_id WHERE i.id=? AND i.company_id=?",
        [$itemId, $companyId]
    );

    // Opening balance = last balance_qty before fromDate
    $openingRow = Database::fetchOne(
        "SELECT balance_qty, balance_value FROM stock_ledger
         WHERE company_id=? AND item_id=?
           " . ($warehouseId ? "AND warehouse_id=?" : "") . "
           AND transaction_date < ?
         ORDER BY transaction_date DESC, id DESC LIMIT 1",
        $warehouseId
            ? [$companyId, $itemId, $warehouseId, $fromDate]
            : [$companyId, $itemId, $fromDate]
    );
    $openingQty = (float)($openingRow['balance_qty'] ?? 0);
    $openingVal = (float)($openingRow['balance_value'] ?? 0);

    // Ledger in period
    $where  = ['sl.company_id=?', 'sl.item_id=?', 'sl.transaction_date BETWEEN ? AND ?'];
    $params = [$companyId, $itemId, $fromDate, $toDate];
    if ($warehouseId) { $where[] = 'sl.warehouse_id=?'; $params[] = $warehouseId; }

    $offset   = ($page-1)*$perPage;
    $whereStr = implode(' AND ', $where);
    $total    = Database::fetchOne("SELECT COUNT(*) AS cnt FROM stock_ledger sl WHERE {$whereStr}", $params)['cnt'] ?? 0;

    $ledger = Database::fetchAll(
        "SELECT sl.*, w.name AS warehouse_name, b.batch_no
         FROM stock_ledger sl
         LEFT JOIN warehouses w ON w.id=sl.warehouse_id
         LEFT JOIN item_batches b ON b.id=sl.batch_id
         WHERE {$whereStr}
         ORDER BY sl.transaction_date ASC, sl.id ASC
         LIMIT {$perPage} OFFSET {$offset}",
        $params
    );

    foreach ($ledger as $row) {
        $totalIn  += (float)$row['in_qty'];
        $totalOut += (float)$row['out_qty'];
    }
}

$typeLabels = [
    'purchase'   => ['label'=>'Purchase',       'class'=>'success'],
    'sale'       => ['label'=>'Sale',            'class'=>'danger'],
    'opening'    => ['label'=>'Opening Stock',   'class'=>'primary'],
    'transfer'   => ['label'=>'Stock Transfer',  'class'=>'info'],
    'adjustment' => ['label'=>'Adjustment',      'class'=>'warning'],
    'return_in'  => ['label'=>'Purchase Return', 'class'=>'secondary'],
    'return_out' => ['label'=>'Sales Return',    'class'=>'secondary'],
    'manufacture'=> ['label'=>'Manufactured',    'class'=>'info'],
    'consume'    => ['label'=>'Consumed',        'class'=>'dark'],
];

include BASE_PATH . 'templates/header.php';
?>

<div class="page-header">
    <h1><i class="fas fa-list-check me-2"></i>Stock Ledger</h1>
    <?php if ($selectedItem): ?>
    <button onclick="window.print()" class="btn btn-outline-secondary btn-sm no-print"><i class="fas fa-print"></i> Print</button>
    <?php endif; ?>
</div>

<!-- Filters -->
<div class="card mb-3 no-print">
    <div class="card-body py-2">
        <form method="get" class="row g-2 align-items-end">
            <div class="col-md-3">
                <label class="form-label small">Item <span class="text-danger">*</span></label>
                <select name="item_id" class="form-select form-select-sm" required>
                    <option value="">— Select Item —</option>
                    <?php foreach ($items as $it): ?>
                    <option value="<?= $it['id'] ?>" <?= $itemId==$it['id']?'selected':'' ?>>
                        <?= htmlspecialchars($it['code'] . ' — ' . $it['name']) ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small">Warehouse</label>
                <select name="warehouse_id" class="form-select form-select-sm">
                    <option value="">All Warehouses</option>
                    <?php foreach ($warehouses as $w): ?>
                    <option value="<?= $w['id'] ?>" <?= $warehouseId==$w['id']?'selected':'' ?>><?= htmlspecialchars($w['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small">From Date</label>
                <input type="date" name="from_date" class="form-control form-control-sm" value="<?= $fromDate ?>">
            </div>
            <div class="col-md-2">
                <label class="form-label small">To Date</label>
                <input type="date" name="to_date" class="form-control form-control-sm" value="<?= $toDate ?>">
            </div>
            <div class="col-md-3">
                <button class="btn btn-primary btn-sm w-100"><i class="fas fa-search me-1"></i>Show Ledger</button>
            </div>
        </form>
    </div>
</div>

<?php if ($selectedItem): ?>

<!-- Summary Cards -->
<div class="row g-3 mb-3">
    <div class="col-md-3">
        <div class="summary-card">
            <div class="label">Item</div>
            <div class="value" style="font-size:15px"><?= htmlspecialchars($selectedItem['name']) ?></div>
            <div class="text-muted small"><?= htmlspecialchars($selectedItem['code']) ?></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="summary-card blue">
            <div class="label">Opening Balance</div>
            <div class="value"><?= number_format($openingQty, 3) ?> <?= htmlspecialchars($selectedItem['unit_symbol']??'') ?></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="summary-card green">
            <div class="label">Total IN (Period)</div>
            <div class="value"><?= number_format($totalIn, 3) ?></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="summary-card red">
            <div class="label">Total OUT (Period)</div>
            <div class="value"><?= number_format($totalOut, 3) ?></div>
        </div>
    </div>
</div>

<!-- Ledger Table -->
<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <strong>Movements: <?= date('d M Y', strtotime($fromDate)) ?> — <?= date('d M Y', strtotime($toDate)) ?></strong>
        <span class="fw-bold">
            Closing:
            <span class="text-<?= ($openingQty + $totalIn - $totalOut) >= 0 ? 'success':'danger' ?>">
                <?= number_format($openingQty + $totalIn - $totalOut, 3) ?> <?= htmlspecialchars($selectedItem['unit_symbol']??'') ?>
            </span>
        </span>
    </div>
    <div class="table-responsive">
        <table class="stmt-table">
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Type</th>
                    <th>Reference</th>
                    <th>Warehouse</th>
                    <th class="text-end">IN Qty</th>
                    <th class="text-end">OUT Qty</th>
                    <th class="text-end">Rate</th>
                    <th class="text-end">Balance Qty</th>
                </tr>
            </thead>
            <tbody>
                <!-- Opening Row -->
                <tr class="table-secondary">
                    <td><?= date('d M Y', strtotime($fromDate)) ?></td>
                    <td><span class="badge bg-secondary">Opening</span></td>
                    <td colspan="2"><em>Opening Balance</em></td>
                    <td class="text-end">—</td>
                    <td class="text-end">—</td>
                    <td class="text-end">—</td>
                    <td class="text-end fw-bold"><?= number_format($openingQty, 3) ?></td>
                </tr>
                <?php foreach ($ledger as $row):
                    $type    = $row['transaction_type'];
                    $tInfo   = $typeLabels[$type] ?? ['label'=>ucfirst($type), 'class'=>'secondary'];
                    $inQty   = (float)$row['in_qty'];
                    $outQty  = (float)$row['out_qty'];
                    $balQty  = (float)$row['balance_qty'];
                ?>
                <tr>
                    <td class="small"><?= date('d M Y', strtotime($row['transaction_date'])) ?></td>
                    <td>
                        <span class="badge bg-<?= $tInfo['class'] ?>"><?= $tInfo['label'] ?></span>
                    </td>
                    <td class="small">
                        <?= htmlspecialchars($row['ref_type'] ?? '') ?>
                        <?= $row['ref_id'] ? '#'.$row['ref_id'] : '' ?>
                        <?= $row['batch_no'] ? '<span class="text-muted ms-1">Batch: '.htmlspecialchars($row['batch_no']).'</span>' : '' ?>
                    </td>
                    <td class="small"><?= htmlspecialchars($row['warehouse_name'] ?? 'Main') ?></td>
                    <td class="text-end dr"><?= $inQty > 0 ? number_format($inQty, 3) : '' ?></td>
                    <td class="text-end cr"><?= $outQty > 0 ? number_format($outQty, 3) : '' ?></td>
                    <td class="text-end small"><?= $row['rate'] ? number_format((float)$row['rate'], 2) : '—' ?></td>
                    <td class="text-end fw-semibold <?= $balQty < 0 ? 'text-danger':'' ?>"><?= number_format($balQty, 3) ?></td>
                </tr>
                <?php endforeach; ?>
                <!-- Closing Row -->
                <tr class="table-dark">
                    <td colspan="7" class="text-end fw-bold">Closing Balance:</td>
                    <td class="text-end fw-bold">
                        <?= number_format($openingQty + $totalIn - $totalOut, 3) ?>
                        <?= htmlspecialchars($selectedItem['unit_symbol']??'') ?>
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
    <?php if ($total > $perPage): ?>
    <div class="card-footer py-2 d-flex justify-content-between align-items-center">
        <small class="text-muted">Showing <?= ($page-1)*$perPage+1 ?>–<?= min($page*$perPage,$total) ?> of <?= $total ?> movements</small>
        <nav><ul class="pagination pagination-sm mb-0">
            <?php $totalPages = ceil($total/$perPage);
            for ($p=1;$p<=$totalPages;$p++): ?>
            <li class="page-item <?= $p==$page?'active':'' ?>">
                <a class="page-link" href="?item_id=<?=$itemId?>&warehouse_id=<?=$warehouseId?>&from_date=<?=$fromDate?>&to_date=<?=$toDate?>&page=<?=$p?>"><?=$p?></a>
            </li>
            <?php endfor; ?>
        </ul></nav>
    </div>
    <?php endif; ?>
</div>

<?php else: ?>
<div class="card">
    <div class="card-body text-center py-5 text-muted">
        <i class="fas fa-list-check fa-3x mb-3 text-muted"></i>
        <p>Select an item above to view its complete stock movement history.</p>
    </div>
</div>
<?php endif; ?>

<?php include BASE_PATH . 'templates/footer.php'; ?>
