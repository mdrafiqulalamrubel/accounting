<?php
/**
 * modules/items/index.php — Item Master
 */
require_once '../../config/config.php';
require_once 'Item.php';

Auth::check();
$companyId = Auth::companyId();
$pageTitle = 'Item Master';

// AJAX
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    $action = $_POST['action'] ?? '';

    if ($action === 'create') {
        try {
            $id = Item::create($_POST, $companyId);
            echo json_encode(['ok' => true, 'id' => $id, 'msg' => 'Item created.']);
        } catch (Exception $e) {
            echo json_encode(['ok' => false, 'msg' => $e->getMessage()]);
        }
        exit;
    }
    if ($action === 'update') {
        try {
            Item::update((int)$_POST['id'], $_POST, $companyId);
            echo json_encode(['ok' => true, 'msg' => 'Item updated.']);
        } catch (Exception $e) {
            echo json_encode(['ok' => false, 'msg' => $e->getMessage()]);
        }
        exit;
    }
    if ($action === 'get') {
        echo json_encode(Item::find((int)$_POST['id'], $companyId) ?: ['ok' => false]);
        exit;
    }
    if ($action === 'toggle_active') {
        $it = Item::find((int)$_POST['id'], $companyId);
        if ($it) {
            Item::update((int)$_POST['id'], array_merge($it, ['is_active' => $it['is_active'] ? 0 : 1]), $companyId);
            echo json_encode(['ok' => true, 'msg' => 'Status updated.']);
        } else {
            echo json_encode(['ok' => false, 'msg' => 'Not found.']);
        }
        exit;
    }
    if ($action === 'create_category') {
        try {
            $id = Item::createCategory($_POST['name'], $companyId);
            echo json_encode(['ok' => true, 'id' => $id, 'msg' => 'Category created.']);
        } catch (Exception $e) {
            echo json_encode(['ok' => false, 'msg' => $e->getMessage()]);
        }
        exit;
    }
    if ($action === 'barcode_lookup') {
        $item = Item::findByBarcode(trim($_POST['barcode']), $companyId);
        if ($item) {
            Item::logBarcodeScan($_POST['barcode'], $companyId, 'lookup', $item['id']);
            echo json_encode(['ok' => true, 'item' => $item]);
        } else {
            echo json_encode(['ok' => false, 'msg' => 'Barcode not found.']);
        }
        exit;
    }

    echo json_encode(['ok' => false, 'msg' => 'Unknown action.']);
    exit;
}

$filters = [
    'search'      => $_GET['search']      ?? '',
    'category_id' => (int)($_GET['category_id'] ?? 0),
    'item_type'   => $_GET['item_type']   ?? '',
    'is_active'   => $_GET['is_active']   ?? '1',
    'low_stock'   => !empty($_GET['low_stock']),
];
$page   = max(1, (int)($_GET['page'] ?? 1));
$result = Item::getList($companyId, $filters, $page);
$stats  = Item::getDashboardStats($companyId);

$categories = Item::getCategories($companyId);
$units      = Database::fetchAll('SELECT id,name,symbol FROM units WHERE company_id=? ORDER BY name', [$companyId]);
$taxCats    = Database::fetchAll('SELECT id,name FROM tax_categories WHERE company_id=? AND is_active=1 ORDER BY name', [$companyId]);
$hsnCodes   = Database::fetchAll('SELECT id,hsn_code,description FROM hsn_codes WHERE company_id=? ORDER BY hsn_code', [$companyId]);
$accounts   = Database::fetchAll(
    'SELECT id,code,name FROM chart_of_accounts WHERE company_id=? AND is_group=0 AND is_active=1 ORDER BY code',
    [$companyId]
);
$warehouses = Database::fetchAll('SELECT id,name,code FROM warehouses WHERE company_id=? AND is_active=1 ORDER BY name', [$companyId]);

include '../../templates/header.php';
?>

<div class="page-header">
    <h1><i class="fas fa-boxes-stacked me-2 text-primary"></i>Item Master</h1>
    <div class="d-flex gap-2">
        <button class="btn btn-outline-secondary btn-sm" data-bs-toggle="modal" data-bs-target="#barcodeModal">
            <i class="fas fa-barcode"></i> Barcode Scan
        </button>
        <button class="btn btn-outline-info btn-sm" data-bs-toggle="modal" data-bs-target="#catModal">
            <i class="fas fa-folder-plus"></i> Add Category
        </button>
        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#itemModal">
            <i class="fas fa-plus"></i> New Item
        </button>
    </div>
</div>

<!-- KPI Cards -->
<div class="row g-3 mb-3">
    <div class="col-md-3">
        <div class="summary-card blue">
            <div class="label">Total Active Items</div>
            <div class="value"><?= number_format($stats['totalItems']) ?></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="summary-card green">
            <div class="label">Total Stock Value</div>
            <div class="value" style="font-size:18px"><?= Currency::format($stats['totalStockValue'], $companyId) ?></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="summary-card red">
            <div class="label"><i class="fas fa-triangle-exclamation me-1"></i>Low Stock Items</div>
            <div class="value"><?= $stats['lowStock'] ?></div>
            <a href="?low_stock=1" class="small text-danger">View all</a>
        </div>
    </div>
    <div class="col-md-3">
        <div class="summary-card" style="border-left:4px solid #F59E0B">
            <div class="label"><i class="fas fa-clock me-1"></i>Batches Expiring (30d)</div>
            <div class="value"><?= $stats['expiringBatches'] ?></div>
            <a href="../stock_reports/batch_report.php?expiring=1" class="small text-warning">View</a>
        </div>
    </div>
</div>

<!-- Filters -->
<div class="card mb-3">
    <div class="card-body py-2">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-md-3">
                <input type="text" name="search" class="form-control form-control-sm"
                       placeholder="Name, code, barcode..."
                       value="<?= htmlspecialchars($filters['search']) ?>">
            </div>
            <div class="col-md-2">
                <select name="category_id" class="form-select form-select-sm">
                    <option value="">All Categories</option>
                    <?php foreach ($categories as $cat): ?>
                    <option value="<?= $cat['id'] ?>"
                            <?= $filters['category_id'] === (int)$cat['id'] ? 'selected' : '' ?>>
                        <?= htmlspecialchars($cat['name']) ?> (<?= $cat['item_count'] ?>)
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <select name="item_type" class="form-select form-select-sm">
                    <option value="">All Types</option>
                    <option value="goods"   <?= $filters['item_type']==='goods'   ?'selected':'' ?>>Goods</option>
                    <option value="service" <?= $filters['item_type']==='service' ?'selected':'' ?>>Service</option>
                    <option value="combo"   <?= $filters['item_type']==='combo'   ?'selected':'' ?>>Combo</option>
                </select>
            </div>
            <div class="col-md-2">
                <select name="is_active" class="form-select form-select-sm">
                    <option value="1" <?= $filters['is_active']==='1'?'selected':'' ?>>Active</option>
                    <option value="0" <?= $filters['is_active']==='0'?'selected':'' ?>>Inactive</option>
                    <option value=""  <?= $filters['is_active']===''?'selected':''  ?>>All</option>
                </select>
            </div>
            <div class="col-auto">
                <div class="form-check form-check-inline mb-0">
                    <input class="form-check-input" type="checkbox" name="low_stock" id="chkLow"
                           value="1" <?= $filters['low_stock'] ? 'checked' : '' ?>>
                    <label class="form-check-label small" for="chkLow">Low Stock Only</label>
                </div>
            </div>
            <div class="col-auto">
                <button type="submit" class="btn btn-sm btn-primary">
                    <i class="fas fa-filter"></i> Filter
                </button>
                <a href="index.php" class="btn btn-sm btn-outline-secondary ms-1">Reset</a>
            </div>
        </form>
    </div>
</div>

<!-- Items Table -->
<div class="card">
    <div class="card-body p-0">
        <div class="table-responsive">
        <table class="stmt-table">
            <thead>
                <tr>
                    <th style="width:90px">Code</th>
                    <th>Item Name</th>
                    <th style="width:90px" class="text-center">Type</th>
                    <th style="width:100px">Category</th>
                    <th style="width:100px" class="text-end">Sales Price</th>
                    <th style="width:100px" class="text-end">Purchase Price</th>
                    <th style="width:90px" class="text-end">Stock Qty</th>
                    <th style="width:90px" class="text-end">Stock Value</th>
                    <th style="width:70px" class="text-center">Status</th>
                    <th style="width:100px" class="text-center">Actions</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($result['rows'])): ?>
            <tr><td colspan="10" class="text-center py-4 text-muted">No items found.</td></tr>
            <?php else: ?>
            <?php foreach ($result['rows'] as $item):
                $isLow = $item['min_stock'] > 0 && $item['stock_qty'] < $item['min_stock'];
            ?>
            <tr class="<?= $isLow ? 'table-warning' : '' ?>">
                <td>
                    <code><?= htmlspecialchars($item['code']) ?></code>
                    <?php if ($item['barcode']): ?>
                    <br><small class="text-muted"><i class="fas fa-barcode"></i> <?= htmlspecialchars($item['barcode']) ?></small>
                    <?php endif; ?>
                </td>
                <td>
                    <div class="fw-medium">
                        <a href="view.php?id=<?= $item['id'] ?>" class="text-decoration-none">
                            <?= htmlspecialchars($item['name']) ?>
                        </a>
                    </div>
                    <?php if ($item['description']): ?>
                    <small class="text-muted"><?= htmlspecialchars(substr($item['description'], 0, 60)) ?><?= strlen($item['description']) > 60 ? '...' : '' ?></small>
                    <?php endif; ?>
                    <?php if ($item['hsn_code_val']): ?>
                    <small class="badge bg-light text-dark border ms-1">HSN <?= htmlspecialchars($item['hsn_code_val']) ?></small>
                    <?php endif; ?>
                    <?php if ($item['is_batch_tracked']): ?>
                    <small class="badge bg-info ms-1">Batch</small>
                    <?php endif; ?>
                </td>
                <td class="text-center">
                    <?php $typeColors = ['goods'=>'primary','service'=>'success','combo'=>'warning']; ?>
                    <span class="badge bg-<?= $typeColors[$item['item_type']] ?? 'secondary' ?>">
                        <?= ucfirst($item['item_type']) ?>
                    </span>
                </td>
                <td class="text-muted small"><?= htmlspecialchars($item['category_name'] ?? '—') ?></td>
                <td class="text-end"><?= Currency::format($item['sales_price'], $companyId) ?></td>
                <td class="text-end text-muted"><?= Currency::format($item['purchase_price'], $companyId) ?></td>
                <td class="text-end">
                    <?php if ($item['item_type'] !== 'service'): ?>
                    <span class="<?= $isLow ? 'text-danger fw-bold' : 'text-success fw-medium' ?>">
                        <?= rtrim(rtrim(number_format($item['stock_qty'], 4), '0'), '.') ?>
                        <small><?= htmlspecialchars($item['unit_symbol'] ?? '') ?></small>
                    </span>
                    <?php if ($isLow): ?>
                    <br><small class="text-danger">Min: <?= $item['min_stock'] ?></small>
                    <?php endif; ?>
                    <?php else: ?>
                    <span class="text-muted">—</span>
                    <?php endif; ?>
                </td>
                <td class="text-end text-muted small">
                    <?= $item['item_type'] !== 'service' ? Currency::format($item['stock_value'], $companyId) : '—' ?>
                </td>
                <td class="text-center">
                    <span class="badge bg-<?= $item['is_active'] ? 'success' : 'secondary' ?>">
                        <?= $item['is_active'] ? 'Active' : 'Inactive' ?>
                    </span>
                </td>
                <td class="text-center">
                    <div class="btn-group btn-group-sm">
                        <a href="view.php?id=<?= $item['id'] ?>" class="btn btn-outline-info btn-xs"
                           title="View"><i class="fas fa-eye"></i></a>
                        <button class="btn btn-outline-primary btn-xs"
                                onclick="editItem(<?= $item['id'] ?>)" title="Edit">
                            <i class="fas fa-edit"></i>
                        </button>
                        <a href="../stock_reports/stock_ledger.php?item_id=<?= $item['id'] ?>"
                           class="btn btn-outline-warning btn-xs" title="Ledger">
                            <i class="fas fa-list"></i>
                        </a>
                        <button class="btn btn-outline-<?= $item['is_active'] ? 'danger' : 'success' ?> btn-xs"
                                onclick="confirmAction('index.php',{action:'toggle_active',id:<?= $item['id'] ?>},
                                null,()=>location.reload())"
                                title="<?= $item['is_active'] ? 'Deactivate' : 'Activate' ?>">
                            <i class="fas fa-<?= $item['is_active'] ? 'ban' : 'check' ?>"></i>
                        </button>
                    </div>
                </td>
            </tr>
            <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
            <?php if (!empty($result['rows'])): ?>
            <tfoot>
                <tr class="table-dark fw-bold">
                    <td colspan="7" class="text-end">Total Stock Value (this page)</td>
                    <td class="text-end">
                        <?= Currency::format(array_sum(array_column($result['rows'], 'stock_value')), $companyId) ?>
                    </td>
                    <td colspan="2"></td>
                </tr>
            </tfoot>
            <?php endif; ?>
        </table>
        </div>
    </div>
</div>

<!-- Pagination -->
<?php if ($result['total_pages'] > 1): ?>
<nav class="mt-3">
    <ul class="pagination pagination-sm justify-content-center">
        <?php for ($p = 1; $p <= $result['total_pages']; $p++): ?>
        <li class="page-item <?= $p === $result['page'] ? 'active' : '' ?>">
            <a class="page-link"
               href="?<?= http_build_query(array_merge($filters, ['page' => $p])) ?>">
                <?= $p ?>
            </a>
        </li>
        <?php endfor; ?>
    </ul>
</nav>
<?php endif; ?>

<!-- ================================================================
     ITEM MODAL (Create / Edit)
     ================================================================ -->
<div class="modal fade" id="itemModal" tabindex="-1">
    <div class="modal-dialog modal-xl">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="itemModalTitle">New Item</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="itemId">
                <!-- Nav Tabs -->
                <ul class="nav nav-tabs mb-3" id="itemTabs">
                    <li class="nav-item"><a class="nav-link active" data-bs-toggle="tab" href="#tabBasic">Basic Info</a></li>
                    <li class="nav-item"><a class="nav-link" data-bs-toggle="tab" href="#tabPricing">Pricing & Tax</a></li>
                    <li class="nav-item"><a class="nav-link" data-bs-toggle="tab" href="#tabInventory">Inventory</a></li>
                    <li class="nav-item"><a class="nav-link" data-bs-toggle="tab" href="#tabAccounts">Accounts</a></li>
                </ul>
                <div class="tab-content">
                    <!-- Basic Info Tab -->
                    <div class="tab-pane fade show active" id="tabBasic">
                        <div class="row g-3">
                            <div class="col-md-3">
                                <label class="form-label small">Item Code</label>
                                <input type="text" id="iCode" class="form-control form-control-sm"
                                       placeholder="Auto-generated">
                            </div>
                            <div class="col-md-5">
                                <label class="form-label small">Item Name <span class="text-danger">*</span></label>
                                <input type="text" id="iName" class="form-control form-control-sm" required>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small">Type</label>
                                <select id="iType" class="form-select form-select-sm">
                                    <option value="goods">Goods</option>
                                    <option value="service">Service</option>
                                    <option value="combo">Combo</option>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small">Category</label>
                                <select id="iCategory" class="form-select form-select-sm">
                                    <option value="">— Uncategorised —</option>
                                    <?php foreach ($categories as $cat): ?>
                                    <option value="<?= $cat['id'] ?>"><?= htmlspecialchars($cat['name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small">Unit of Measure</label>
                                <select id="iUnit" class="form-select form-select-sm">
                                    <option value="">— Select —</option>
                                    <?php foreach ($units as $u): ?>
                                    <option value="<?= $u['id'] ?>"><?= htmlspecialchars($u['name'] . ' (' . $u['symbol'] . ')') ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small">Purchase Unit</label>
                                <select id="iPurchaseUnit" class="form-select form-select-sm">
                                    <option value="">Same as Sales Unit</option>
                                    <?php foreach ($units as $u): ?>
                                    <option value="<?= $u['id'] ?>"><?= htmlspecialchars($u['name'] . ' (' . $u['symbol'] . ')') ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small">Barcode / SKU</label>
                                <div class="input-group input-group-sm">
                                    <input type="text" id="iBarcode" class="form-control">
                                    <button type="button" class="btn btn-outline-secondary"
                                            onclick="generateBarcode()"><i class="fas fa-barcode"></i></button>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small">HSN Code</label>
                                <select id="iHsn" class="form-select form-select-sm">
                                    <option value="">— Select —</option>
                                    <?php foreach ($hsnCodes as $h): ?>
                                    <option value="<?= $h['id'] ?>"><?= htmlspecialchars($h['hsn_code']) ?> — <?= htmlspecialchars($h['description'] ?? '') ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-12">
                                <label class="form-label small">Description</label>
                                <textarea id="iDesc" class="form-control form-control-sm" rows="2"></textarea>
                            </div>
                            <div class="col-auto">
                                <div class="form-check"><input class="form-check-input" type="checkbox" id="iActive" checked>
                                <label class="form-check-label small" for="iActive">Active</label></div>
                            </div>
                        </div>
                    </div>

                    <!-- Pricing & Tax Tab -->
                    <div class="tab-pane fade" id="tabPricing">
                        <div class="row g-3">
                            <div class="col-md-3">
                                <label class="form-label small">Sales Price</label>
                                <input type="number" id="iSalesPrice" class="form-control form-control-sm"
                                       value="0" min="0" step="0.0001">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small">Purchase Price</label>
                                <input type="number" id="iPurchasePrice" class="form-control form-control-sm"
                                       value="0" min="0" step="0.0001">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small">MRP</label>
                                <input type="number" id="iMrp" class="form-control form-control-sm"
                                       value="0" min="0" step="0.0001">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small">Tax Category</label>
                                <select id="iTaxCat" class="form-select form-select-sm">
                                    <option value="">No Tax</option>
                                    <?php foreach ($taxCats as $tc): ?>
                                    <option value="<?= $tc['id'] ?>"><?= htmlspecialchars($tc['name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                    </div>

                    <!-- Inventory Tab -->
                    <div class="tab-pane fade" id="tabInventory">
                        <div class="row g-3">
                            <div class="col-md-3">
                                <label class="form-label small">Valuation Method</label>
                                <select id="iValMethod" class="form-select form-select-sm">
                                    <option value="average">Weighted Average</option>
                                    <option value="fifo">FIFO</option>
                                    <option value="lifo">LIFO</option>
                                    <option value="standard">Standard Cost</option>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small">Minimum Stock</label>
                                <input type="number" id="iMinStock" class="form-control form-control-sm"
                                       value="0" min="0" step="0.001">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small">Reorder Quantity</label>
                                <input type="number" id="iReorderQty" class="form-control form-control-sm"
                                       value="0" min="0" step="0.001">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small">Opening Stock</label>
                                <input type="number" id="iOpeningStock" class="form-control form-control-sm"
                                       value="0" min="0" step="0.001">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small">Opening Value</label>
                                <input type="number" id="iOpeningValue" class="form-control form-control-sm"
                                       value="0" min="0" step="0.01">
                            </div>
                            <div class="col-auto">
                                <div class="form-check mt-4">
                                    <input class="form-check-input" type="checkbox" id="iBatchTracked">
                                    <label class="form-check-label small" for="iBatchTracked">Batch / Lot Tracked</label>
                                </div>
                            </div>
                            <div class="col-auto">
                                <div class="form-check mt-4">
                                    <input class="form-check-input" type="checkbox" id="iSerialTracked">
                                    <label class="form-check-label small" for="iSerialTracked">Serial Number Tracked</label>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Accounts Tab -->
                    <div class="tab-pane fade" id="tabAccounts">
                        <div class="row g-3">
                            <?php
                            $accOpts = '<option value="">— Select Account —</option>';
                            foreach ($accounts as $acc) {
                                $accOpts .= '<option value="'.$acc['id'].'">'.htmlspecialchars($acc['code'].' — '.$acc['name']).'</option>';
                            }
                            ?>
                            <div class="col-md-4">
                                <label class="form-label small">Sales Account</label>
                                <select id="iSalesAcc" class="form-select form-select-sm"><?= $accOpts ?></select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small">Purchase Account</label>
                                <select id="iPurchaseAcc" class="form-select form-select-sm"><?= $accOpts ?></select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small">Stock / Inventory Account</label>
                                <select id="iStockAcc" class="form-select form-select-sm"><?= $accOpts ?></select>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-primary btn-sm" onclick="saveItem()">
                    <i class="fas fa-save"></i> Save Item
                </button>
                <button class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
            </div>
        </div>
    </div>
</div>

<!-- Category Modal -->
<div class="modal fade" id="catModal" tabindex="-1">
    <div class="modal-dialog modal-sm">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Add Category</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <input type="text" id="catName" class="form-control form-control-sm"
                       placeholder="Category name">
            </div>
            <div class="modal-footer">
                <button class="btn btn-primary btn-sm" onclick="saveCategory()">
                    <i class="fas fa-save"></i> Save
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Barcode Scan Modal -->
<div class="modal fade" id="barcodeModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="fas fa-barcode me-2"></i>Barcode Lookup</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <div class="input-group">
                        <input type="text" id="barcodeInput" class="form-control"
                               placeholder="Scan or type barcode..." autofocus>
                        <button class="btn btn-primary" onclick="lookupBarcode()">
                            <i class="fas fa-search"></i> Lookup
                        </button>
                    </div>
                    <small class="text-muted">Connect a USB barcode scanner and scan directly.</small>
                </div>
                <div id="barcodeResult"></div>
            </div>
        </div>
    </div>
</div>

<script>
const itemModal = new bootstrap.Modal(document.getElementById('itemModal'));
const catModal  = new bootstrap.Modal(document.getElementById('catModal'));

// ── Item CRUD ────────────────────────────────────────────────────
function editItem(id) {
    fetch('index.php', {
        method:'POST', headers:{'Content-Type':'application/x-www-form-urlencoded'},
        body: new URLSearchParams({action:'get', id})
    }).then(r=>r.json()).then(it => {
        if (!it?.id) { showToast('Not found','danger'); return; }
        document.getElementById('itemId').value = it.id;
        document.getElementById('iCode').value       = it.code || '';
        document.getElementById('iName').value       = it.name || '';
        document.getElementById('iDesc').value       = it.description || '';
        document.getElementById('iType').value       = it.item_type || 'goods';
        document.getElementById('iCategory').value   = it.category_id || '';
        document.getElementById('iUnit').value       = it.unit_id || '';
        document.getElementById('iPurchaseUnit').value = it.purchase_unit_id || '';
        document.getElementById('iBarcode').value    = it.barcode || '';
        document.getElementById('iHsn').value        = it.hsn_id || '';
        document.getElementById('iSalesPrice').value = it.sales_price || '0';
        document.getElementById('iPurchasePrice').value = it.purchase_price || '0';
        document.getElementById('iMrp').value        = it.mrp || '0';
        document.getElementById('iTaxCat').value     = it.tax_cat_id || '';
        document.getElementById('iValMethod').value  = it.valuation_method || 'average';
        document.getElementById('iMinStock').value   = it.min_stock || '0';
        document.getElementById('iReorderQty').value = it.reorder_qty || '0';
        document.getElementById('iOpeningStock').value = it.opening_stock || '0';
        document.getElementById('iOpeningValue').value = it.opening_value || '0';
        document.getElementById('iBatchTracked').checked  = !!parseInt(it.is_batch_tracked);
        document.getElementById('iSerialTracked').checked = !!parseInt(it.is_serial_tracked);
        document.getElementById('iSalesAcc').value    = it.sales_account_id || '';
        document.getElementById('iPurchaseAcc').value = it.purchase_account_id || '';
        document.getElementById('iStockAcc').value    = it.stock_account_id || '';
        document.getElementById('iActive').checked   = !!parseInt(it.is_active);
        document.getElementById('itemModalTitle').textContent = 'Edit Item';
        itemModal.show();
    });
}

function saveItem() {
    const id = document.getElementById('itemId').value;
    const payload = {
        action: id ? 'update' : 'create', id,
        code:            document.getElementById('iCode').value,
        name:            document.getElementById('iName').value,
        description:     document.getElementById('iDesc').value,
        item_type:       document.getElementById('iType').value,
        category_id:     document.getElementById('iCategory').value,
        unit_id:         document.getElementById('iUnit').value,
        purchase_unit_id:document.getElementById('iPurchaseUnit').value,
        barcode:         document.getElementById('iBarcode').value,
        hsn_id:          document.getElementById('iHsn').value,
        sales_price:     document.getElementById('iSalesPrice').value,
        purchase_price:  document.getElementById('iPurchasePrice').value,
        mrp:             document.getElementById('iMrp').value,
        tax_cat_id:      document.getElementById('iTaxCat').value,
        valuation_method:document.getElementById('iValMethod').value,
        min_stock:       document.getElementById('iMinStock').value,
        reorder_qty:     document.getElementById('iReorderQty').value,
        opening_stock:   document.getElementById('iOpeningStock').value,
        opening_value:   document.getElementById('iOpeningValue').value,
        is_batch_tracked: document.getElementById('iBatchTracked').checked ? 1 : 0,
        is_serial_tracked:document.getElementById('iSerialTracked').checked ? 1 : 0,
        sales_account_id:   document.getElementById('iSalesAcc').value,
        purchase_account_id:document.getElementById('iPurchaseAcc').value,
        stock_account_id:   document.getElementById('iStockAcc').value,
        is_active:       document.getElementById('iActive').checked ? 1 : 0,
    };
    fetch('index.php', {
        method:'POST', headers:{'Content-Type':'application/x-www-form-urlencoded'},
        body: new URLSearchParams(payload)
    }).then(r=>r.json()).then(res => {
        showToast(res.msg, res.ok?'success':'danger');
        if (res.ok) { itemModal.hide(); location.reload(); }
    });
}

function generateBarcode() {
    // Simple EAN-13 style barcode generation using timestamp
    const ts = Date.now().toString().slice(-12);
    document.getElementById('iBarcode').value = ts;
}

function saveCategory() {
    const name = document.getElementById('catName').value.trim();
    if (!name) { showToast('Enter category name','warning'); return; }
    fetch('index.php', {
        method:'POST', headers:{'Content-Type':'application/x-www-form-urlencoded'},
        body: new URLSearchParams({action:'create_category', name})
    }).then(r=>r.json()).then(res => {
        showToast(res.msg, res.ok?'success':'danger');
        if (res.ok) { catModal.hide(); location.reload(); }
    });
}

// Barcode Lookup
document.getElementById('barcodeInput')?.addEventListener('keydown', e => {
    if (e.key === 'Enter') lookupBarcode();
});

function lookupBarcode() {
    const bc = document.getElementById('barcodeInput').value.trim();
    if (!bc) return;
    fetch('index.php', {
        method:'POST', headers:{'Content-Type':'application/x-www-form-urlencoded'},
        body: new URLSearchParams({action:'barcode_lookup', barcode: bc})
    }).then(r=>r.json()).then(res => {
        const div = document.getElementById('barcodeResult');
        if (res.ok) {
            const it = res.item;
            div.innerHTML = `
              <div class="card border-success">
                <div class="card-body py-2">
                  <div class="row">
                    <div class="col-8">
                      <div class="fw-bold text-success">${it.name}</div>
                      <small class="text-muted">Code: ${it.code} | Category: ${it.category_name||'—'}</small><br>
                      <small>Sales Price: <strong>${parseFloat(it.sales_price).toFixed(2)}</strong>
                             | Purchase: <strong>${parseFloat(it.purchase_price).toFixed(2)}</strong></small>
                    </div>
                    <div class="col-4 text-end">
                      <div class="fw-bold fs-5 text-${parseFloat(it.stock_qty)>0?'success':'danger'}">
                        ${parseFloat(it.stock_qty).toFixed(2)} ${it.unit_symbol||''}
                      </div>
                      <small class="text-muted">In Stock</small><br>
                      <a href="view.php?id=${it.id}" class="btn btn-sm btn-outline-primary mt-1">View Item</a>
                    </div>
                  </div>
                </div>
              </div>`;
        } else {
            div.innerHTML = `<div class="alert alert-danger py-2">${res.msg}</div>`;
        }
    });
}

// Reset modal on new item
document.getElementById('itemModal').addEventListener('show.bs.modal', e => {
    if (!e.relatedTarget) return;
    document.getElementById('itemId').value = '';
    document.getElementById('itemModalTitle').textContent = 'New Item';
    ['iCode','iName','iDesc','iBarcode','iOpeningStock','iOpeningValue'].forEach(id => {
        const el = document.getElementById(id); if (el) el.value = '';
    });
    ['iSalesPrice','iPurchasePrice','iMrp','iMinStock','iReorderQty'].forEach(id => {
        const el = document.getElementById(id); if (el) el.value = '0';
    });
    ['iType','iCategory','iUnit','iPurchaseUnit','iHsn','iTaxCat','iValMethod',
     'iSalesAcc','iPurchaseAcc','iStockAcc'].forEach(id => {
        const el = document.getElementById(id); if (el) el.value = '';
    });
    document.getElementById('iType').value = 'goods';
    document.getElementById('iValMethod').value = 'average';
    document.getElementById('iBatchTracked').checked = false;
    document.getElementById('iSerialTracked').checked = false;
    document.getElementById('iActive').checked = true;
});
</script>

<?php include '../../templates/footer.php'; ?>
