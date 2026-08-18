<?php
/**
 * modules/items/view.php — Item Detail with stock per warehouse, batches
 */
require_once '../../config/config.php';
require_once 'Item.php';

Auth::check();
$companyId = Auth::companyId();

$id   = (int)($_GET['id'] ?? 0);
$item = Item::find($id, $companyId);
if (!$item) { header('Location: index.php'); exit; }

$pageTitle  = $item['name'];
$stockByWh  = Item::getStockByWarehouse($id, $companyId);

// Recent stock ledger (last 15 entries)
$recentLedger = Database::fetchAll(
    'SELECT sl.*,
            w.name AS warehouse_name,
            ib.batch_number
     FROM stock_ledger sl
     LEFT JOIN warehouses   w  ON w.id  = sl.warehouse_id
     LEFT JOIN item_batches ib ON ib.id = sl.batch_id
     WHERE sl.item_id = ? AND sl.company_id = ?
     ORDER BY sl.transaction_date DESC, sl.id DESC
     LIMIT 15',
    [$id, $companyId]
);

// Batches (if batch-tracked)
$batches = [];
if ($item['is_batch_tracked']) {
    $batches = Database::fetchAll(
        'SELECT ib.*,
                COALESCE((
                    SELECT SUM(sb.qty) FROM stock_balance sb
                    WHERE sb.item_id = ? AND sb.batch_id = ib.id AND sb.company_id = ?
                ), 0) AS stock_qty
         FROM item_batches ib
         WHERE ib.item_id = ? AND ib.company_id = ?
         ORDER BY ib.expiry_date ASC, ib.batch_number ASC',
        [$id, $companyId, $id, $companyId]
    );
}

$txTypeColors = [
    'purchase'   => 'success', 'sale'       => 'danger',
    'transfer'   => 'primary', 'adjustment' => 'warning',
    'opening'    => 'info',    'return_in'  => 'success',
    'return_out' => 'danger',  'manufacture'=> 'purple',
    'consume'    => 'warning',
];

include '../../templates/header.php';
?>

<!-- Header -->
<div class="d-flex justify-content-between align-items-center mb-3">
    <div class="d-flex align-items-center gap-2">
        <a href="index.php" class="btn btn-outline-secondary btn-sm">
            <i class="fas fa-arrow-left"></i>
        </a>
        <div>
            <h4 class="mb-0"><?= htmlspecialchars($item['name']) ?></h4>
            <small class="text-muted">
                <code><?= htmlspecialchars($item['code']) ?></code>
                <?php if ($item['barcode']): ?>
                &nbsp;|&nbsp;<i class="fas fa-barcode"></i> <?= htmlspecialchars($item['barcode']) ?>
                <?php endif; ?>
                <?php if ($item['category_name']): ?>
                &nbsp;|&nbsp; <?= htmlspecialchars($item['category_name']) ?>
                <?php endif; ?>
            </small>
        </div>
    </div>
    <div class="d-flex gap-2">
        <button class="btn btn-outline-primary btn-sm"
                onclick="editItem(<?= $item['id'] ?>)">
            <i class="fas fa-edit"></i> Edit
        </button>
        <a href="../stock_reports/stock_ledger.php?item_id=<?= $item['id'] ?>"
           class="btn btn-outline-warning btn-sm">
            <i class="fas fa-list"></i> Full Ledger
        </a>
        <button class="btn btn-outline-success btn-sm" onclick="window.print()">
            <i class="fas fa-print"></i> Print
        </button>
    </div>
</div>

<!-- KPI Strip -->
<div class="row g-3 mb-3">
    <div class="col-md-2">
        <div class="summary-card <?= ($item['stock_qty'] <= $item['min_stock'] && $item['min_stock']>0) ? 'red' : 'green' ?>">
            <div class="label">Current Stock</div>
            <div class="value" style="font-size:20px">
                <?= rtrim(rtrim(number_format($item['stock_qty'], 4), '0'), '.') ?>
                <small><?= htmlspecialchars($item['unit_symbol'] ?? '') ?></small>
            </div>
        </div>
    </div>
    <div class="col-md-2">
        <div class="summary-card blue">
            <div class="label">Stock Value</div>
            <div class="value" style="font-size:18px"><?= Currency::format($item['stock_value'], $companyId) ?></div>
        </div>
    </div>
    <div class="col-md-2">
        <div class="summary-card">
            <div class="label">Sales Price</div>
            <div class="value" style="font-size:18px"><?= Currency::format($item['sales_price'], $companyId) ?></div>
        </div>
    </div>
    <div class="col-md-2">
        <div class="summary-card">
            <div class="label">Purchase Price</div>
            <div class="value" style="font-size:18px"><?= Currency::format($item['purchase_price'], $companyId) ?></div>
        </div>
    </div>
    <div class="col-md-2">
        <div class="summary-card">
            <div class="label">Min Stock</div>
            <div class="value" style="font-size:18px"><?= $item['min_stock'] ?></div>
        </div>
    </div>
    <div class="col-md-2">
        <div class="summary-card">
            <div class="label">Reorder Qty</div>
            <div class="value" style="font-size:18px"><?= $item['reorder_qty'] ?></div>
        </div>
    </div>
</div>

<div class="row g-3">
    <!-- Left column: Item details + batches -->
    <div class="col-md-4">
        <!-- Item Info Card -->
        <div class="card mb-3">
            <div class="card-header"><strong>Item Details</strong></div>
            <div class="card-body py-2">
                <table class="table table-sm mb-0">
                    <?php $rows = [
                        'Type'           => ucfirst($item['item_type']),
                        'Unit'           => $item['unit_name'] ?? '—',
                        'Purchase Unit'  => $item['purchase_unit_symbol'] ?? '—',
                        'Tax Category'   => $item['tax_cat_name'] ?? 'No Tax',
                        'HSN Code'       => $item['hsn_code_val'] ?? '—',
                        'MRP'            => Currency::format($item['mrp'], $companyId),
                        'Valuation'      => ucfirst($item['valuation_method']),
                        'Batch Tracked'  => $item['is_batch_tracked']  ? '✓ Yes' : 'No',
                        'Serial Tracked' => $item['is_serial_tracked'] ? '✓ Yes' : 'No',
                        'Sales Account'  => $item['sales_account_name']    ?? '—',
                        'Purchase A/c'   => $item['purchase_account_name'] ?? '—',
                        'Stock A/c'      => $item['stock_account_name']    ?? '—',
                    ]; ?>
                    <?php foreach ($rows as $lbl => $val): ?>
                    <tr>
                        <td class="text-muted small" style="width:45%"><?= $lbl ?></td>
                        <td class="small"><?= htmlspecialchars($val) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </table>
            </div>
        </div>

        <!-- Stock by Warehouse -->
        <div class="card mb-3">
            <div class="card-header d-flex justify-content-between">
                <strong>Stock by Location</strong>
                <a href="../inventory/transfer.php" class="btn btn-xs btn-outline-primary">
                    <i class="fas fa-exchange-alt"></i> Transfer
                </a>
            </div>
            <div class="card-body p-0">
                <table class="stmt-table">
                    <thead>
                        <tr>
                            <th>Warehouse</th>
                            <th class="text-end">Qty</th>
                            <th class="text-end">Value</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (empty($stockByWh)): ?>
                    <tr><td colspan="3" class="text-center text-muted py-2">No stock records.</td></tr>
                    <?php else: ?>
                    <?php
                    $lastWh = null;
                    foreach ($stockByWh as $sb):
                        $isNewWh = $sb['warehouse_name'] !== $lastWh;
                        $lastWh  = $sb['warehouse_name'];
                    ?>
                    <?php if ($isNewWh && $sb['batch_number']): ?>
                    <tr class="table-light">
                        <td colspan="3" class="fw-semibold small ps-2">
                            <i class="fas fa-warehouse me-1"></i><?= htmlspecialchars($sb['warehouse_name']) ?>
                            <?php if ($sb['warehouse_code']): ?>
                            <code class="ms-1"><?= htmlspecialchars($sb['warehouse_code']) ?></code>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endif; ?>
                    <tr>
                        <td>
                            <?php if (!$sb['batch_number']): ?>
                            <span class="fw-medium"><?= htmlspecialchars($sb['warehouse_name']) ?></span>
                            <?php if ($sb['warehouse_code']): ?>
                            <code class="ms-1 small"><?= htmlspecialchars($sb['warehouse_code']) ?></code>
                            <?php endif; ?>
                            <?php else: ?>
                            <small class="ps-3">
                                <span class="badge bg-secondary"><?= htmlspecialchars($sb['batch_number']) ?></span>
                                <?php if ($sb['expiry_date']): ?>
                                <span class="text-muted">Exp: <?= date('d M Y', strtotime($sb['expiry_date'])) ?></span>
                                <?php endif; ?>
                            </small>
                            <?php endif; ?>
                        </td>
                        <td class="text-end <?= $sb['qty'] <= 0 ? 'text-danger' : 'text-success' ?>">
                            <?= rtrim(rtrim(number_format($sb['qty'], 4), '0'), '.') ?>
                        </td>
                        <td class="text-end text-muted small">
                            <?= Currency::format($sb['value'], $companyId) ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Batches -->
        <?php if ($item['is_batch_tracked'] && !empty($batches)): ?>
        <div class="card">
            <div class="card-header d-flex justify-content-between">
                <strong>Batch / Lot Inventory</strong>
                <a href="../inventory/batches.php?item_id=<?= $id ?>"
                   class="btn btn-xs btn-outline-secondary">Manage</a>
            </div>
            <div class="card-body p-0">
                <table class="stmt-table">
                    <thead>
                        <tr>
                            <th>Batch No</th><th>Lot</th>
                            <th style="width:100px">Expiry</th>
                            <th class="text-end" style="width:80px">Qty</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($batches as $b):
                        $expiring = $b['expiry_date'] && $b['expiry_date'] < date('Y-m-d', strtotime('+30 days'));
                        $expired  = $b['expiry_date'] && $b['expiry_date'] < date('Y-m-d');
                    ?>
                    <tr class="<?= $expired ? 'table-danger' : ($expiring ? 'table-warning' : '') ?>">
                        <td><code><?= htmlspecialchars($b['batch_number']) ?></code></td>
                        <td class="text-muted small"><?= htmlspecialchars($b['lot_number'] ?? '—') ?></td>
                        <td class="small <?= $expired ? 'text-danger fw-bold' : ($expiring ? 'text-warning' : '') ?>">
                            <?= $b['expiry_date'] ? date('d M Y', strtotime($b['expiry_date'])) : '—' ?>
                            <?= $expired ? ' ⚠Expired' : ($expiring ? ' ⚠Soon' : '') ?>
                        </td>
                        <td class="text-end <?= $b['stock_qty'] <= 0 ? 'text-danger' : 'text-success' ?>">
                            <?= rtrim(rtrim(number_format($b['stock_qty'], 4), '0'), '.') ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php endif; ?>
    </div>

    <!-- Right column: Recent Stock Ledger -->
    <div class="col-md-8">
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <strong>Recent Stock Movements</strong>
                <a href="../stock_reports/stock_ledger.php?item_id=<?= $item['id'] ?>"
                   class="btn btn-sm btn-outline-warning">
                    <i class="fas fa-list"></i> Full Ledger
                </a>
            </div>
            <div class="card-body p-0">
                <table class="stmt-table">
                    <thead>
                        <tr>
                            <th style="width:95px">Date</th>
                            <th style="width:90px">Type</th>
                            <th>Reference</th>
                            <th style="width:80px">Warehouse</th>
                            <th style="width:70px" class="text-end">In</th>
                            <th style="width:70px" class="text-end">Out</th>
                            <th style="width:90px" class="text-end">Balance</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (empty($recentLedger)): ?>
                    <tr><td colspan="7" class="text-center py-3 text-muted">No stock movements yet.</td></tr>
                    <?php else: ?>
                    <?php foreach ($recentLedger as $sl): ?>
                    <tr>
                        <td class="text-nowrap small"><?= date('d M Y', strtotime($sl['transaction_date'])) ?></td>
                        <td>
                            <span class="badge bg-<?= $txTypeColors[$sl['transaction_type']] ?? 'secondary' ?>">
                                <?= ucfirst(str_replace('_', ' ', $sl['transaction_type'])) ?>
                            </span>
                        </td>
                        <td class="small">
                            <?= htmlspecialchars($sl['ref_type'] ?? '') ?>
                            <?php if ($sl['ref_id']): ?>
                            <code class="ms-1">#<?= $sl['ref_id'] ?></code>
                            <?php endif; ?>
                            <?php if ($sl['batch_number']): ?>
                            <small class="badge bg-light text-dark border ms-1"><?= htmlspecialchars($sl['batch_number']) ?></small>
                            <?php endif; ?>
                        </td>
                        <td class="text-muted small"><?= htmlspecialchars($sl['warehouse_name'] ?? '—') ?></td>
                        <td class="text-end dr">
                            <?= $sl['in_qty'] > 0 ? rtrim(rtrim(number_format($sl['in_qty'], 4), '0'), '.') : '' ?>
                        </td>
                        <td class="text-end cr">
                            <?= $sl['out_qty'] > 0 ? rtrim(rtrim(number_format($sl['out_qty'], 4), '0'), '.') : '' ?>
                        </td>
                        <td class="text-end fw-medium">
                            <?= rtrim(rtrim(number_format($sl['balance_qty'], 4), '0'), '.') ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php include '../../templates/footer.php'; ?>
