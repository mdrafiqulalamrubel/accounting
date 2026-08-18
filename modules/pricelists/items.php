<?php
/**
 * modules/pricelists/items.php — Manage item prices for a price list
 */
require_once '../../config/config.php';
require_once 'PriceList.php';

Auth::check();
$companyId = Auth::companyId();

$plId      = (int)($_GET['id'] ?? 0);
$priceList = PriceList::find($plId, $companyId);
if (!$priceList) { header('Location: index.php'); exit; }

$pageTitle = 'Price List: ' . $priceList['name'];

// AJAX: save items
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    $action = $_POST['action'] ?? '';
    if ($action === 'save_items') {
        try {
            $items = json_decode($_POST['items_json'] ?? '[]', true);
            PriceList::saveItems($plId, $items);
            echo json_encode(['ok' => true, 'msg' => 'Prices saved.']);
        } catch (Exception $e) {
            echo json_encode(['ok' => false, 'msg' => $e->getMessage()]);
        }
        exit;
    }
    echo json_encode(['ok' => false, 'msg' => 'Unknown action.']);
    exit;
}

// All items for this company
$allItems = Database::fetchAll(
    'SELECT i.id, i.code, i.name, i.sales_price, i.item_type,
            u.symbol AS unit_symbol, ic.name AS category_name
     FROM items i
     LEFT JOIN units          u  ON u.id  = i.unit_id
     LEFT JOIN item_categories ic ON ic.id = i.category_id
     WHERE i.company_id=? AND i.is_active=1
     ORDER BY ic.name, i.name',
    [$companyId]
);

// Existing prices for this list
$existingRaw   = PriceList::getItems($plId);
$existingByItem = [];
foreach ($existingRaw as $r) {
    $existingByItem[$r['item_id']] = $r;
}

include '../../templates/header.php';
?>

<div class="page-header">
    <h1>
        <i class="fas fa-tags me-2 text-warning"></i>
        <?= htmlspecialchars($priceList['name']) ?>
        <small class="text-muted fs-6 ms-2">— Item Prices</small>
    </h1>
    <div class="d-flex gap-2">
        <button class="btn btn-success" onclick="saveItems()">
            <i class="fas fa-save"></i> Save All Prices
        </button>
        <a href="index.php" class="btn btn-outline-secondary btn-sm">
            <i class="fas fa-arrow-left"></i> Back
        </a>
    </div>
</div>

<!-- Info Bar -->
<div class="alert alert-info d-flex gap-3 py-2 mb-3">
    <span><i class="fas fa-info-circle me-1"></i>
        Set custom prices per item. Leave <strong>0</strong> to use the item's default sales price.
    </span>
    <?php if ($priceList['discount_pct'] > 0): ?>
    <span>Global discount: <strong><?= $priceList['discount_pct'] ?>%</strong> (applied on top of item prices)</span>
    <?php endif; ?>
</div>

<!-- Quick Actions -->
<div class="card mb-3">
    <div class="card-body py-2">
        <div class="row g-2 align-items-end">
            <div class="col-md-3">
                <input type="text" id="itemSearch" class="form-control form-control-sm"
                       placeholder="Filter items..." oninput="filterItems()">
            </div>
            <div class="col-auto">
                <button class="btn btn-sm btn-outline-secondary" onclick="fillDefaultPrices()">
                    <i class="fas fa-magic"></i> Fill Defaults
                </button>
                <button class="btn btn-sm btn-outline-warning ms-1" onclick="clearAllPrices()">
                    <i class="fas fa-eraser"></i> Clear All
                </button>
                <div class="d-inline-flex align-items-center ms-3 gap-2">
                    <label class="form-label small mb-0">Apply Markup %</label>
                    <input type="number" id="markupPct" class="form-control form-control-sm"
                           style="width:80px" value="0" step="0.01">
                    <button class="btn btn-sm btn-outline-primary" onclick="applyMarkup()">Apply</button>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Items Table -->
<div class="card">
    <div class="card-body p-0">
        <table class="stmt-table" id="itemsTable">
            <thead>
                <tr>
                    <th style="width:100px">Code</th>
                    <th>Item Name</th>
                    <th style="width:100px">Type</th>
                    <th style="width:100px">Unit</th>
                    <th style="width:120px" class="text-end">Default Price</th>
                    <th style="width:140px" class="text-end">Custom Price</th>
                    <th style="width:100px" class="text-center">Disc%</th>
                    <th style="width:80px" class="text-center">Include</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($allItems as $item):
                $ex = $existingByItem[$item['id']] ?? null;
                $inList = $ex !== null;
            ?>
            <tr data-item-name="<?= strtolower(htmlspecialchars($item['name'])) ?>"
                data-item-code="<?= strtolower(htmlspecialchars($item['code'])) ?>">
                <td><code><?= htmlspecialchars($item['code']) ?></code></td>
                <td>
                    <input type="hidden" class="item-id" value="<?= $item['id'] ?>">
                    <div class="fw-medium"><?= htmlspecialchars($item['name']) ?></div>
                    <?php if ($item['category_name']): ?>
                    <small class="text-muted"><?= htmlspecialchars($item['category_name']) ?></small>
                    <?php endif; ?>
                </td>
                <td><span class="badge bg-light text-dark border"><?= ucfirst($item['item_type']) ?></span></td>
                <td class="text-muted small"><?= htmlspecialchars($item['unit_symbol'] ?? '—') ?></td>
                <td class="text-end text-muted default-price" data-default="<?= $item['sales_price'] ?>">
                    <?= Currency::format($item['sales_price'], $companyId) ?>
                </td>
                <td class="text-end">
                    <input type="number"
                           class="form-control form-control-sm text-end custom-price"
                           value="<?= $ex ? number_format($ex['rate'], 4, '.', '') : '' ?>"
                           placeholder="<?= number_format($item['sales_price'], 2) ?>"
                           min="0" step="0.0001">
                </td>
                <td class="text-center">
                    <input type="number"
                           class="form-control form-control-sm text-center line-disc"
                           value="<?= $ex ? $ex['discount_pct'] : '0' ?>"
                           min="0" max="100" step="0.01" style="max-width:80px;margin:0 auto">
                </td>
                <td class="text-center">
                    <input type="checkbox" class="form-check-input include-check"
                           <?= $inList ? 'checked' : '' ?>>
                </td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="mt-3 mb-4">
    <button class="btn btn-success btn-lg" onclick="saveItems()">
        <i class="fas fa-save me-1"></i> Save All Prices
    </button>
    <span class="text-muted ms-3" id="saveStatus"></span>
</div>

<script>
function filterItems() {
    const q = document.getElementById('itemSearch').value.toLowerCase();
    document.querySelectorAll('#itemsTable tbody tr').forEach(tr => {
        const name = tr.dataset.itemName || '';
        const code = tr.dataset.itemCode || '';
        tr.style.display = (name.includes(q) || code.includes(q)) ? '' : 'none';
    });
}

function fillDefaultPrices() {
    document.querySelectorAll('#itemsTable tbody tr').forEach(tr => {
        const defEl = tr.querySelector('.default-price');
        const priceEl = tr.querySelector('.custom-price');
        if (defEl && priceEl && !priceEl.value) {
            priceEl.value = parseFloat(defEl.dataset.default).toFixed(4);
        }
    });
}

function clearAllPrices() {
    if (!confirm('Clear all custom prices?')) return;
    document.querySelectorAll('.custom-price').forEach(el => el.value = '');
    document.querySelectorAll('.include-check').forEach(el => el.checked = false);
}

function applyMarkup() {
    const pct = parseFloat(document.getElementById('markupPct').value) || 0;
    document.querySelectorAll('#itemsTable tbody tr').forEach(tr => {
        const defEl   = tr.querySelector('.default-price');
        const priceEl = tr.querySelector('.custom-price');
        if (defEl && priceEl) {
            const base  = parseFloat(defEl.dataset.default) || 0;
            priceEl.value = (base * (1 + pct / 100)).toFixed(4);
        }
    });
}

// Auto-check "include" when a price is entered
document.querySelectorAll('.custom-price').forEach(el => {
    el.addEventListener('input', function() {
        const tr = this.closest('tr');
        if (this.value) tr.querySelector('.include-check').checked = true;
    });
});

function saveItems() {
    const items = [];
    document.querySelectorAll('#itemsTable tbody tr').forEach(tr => {
        const included = tr.querySelector('.include-check')?.checked;
        if (!included) return;
        const itemId  = tr.querySelector('.item-id')?.value;
        const price   = tr.querySelector('.custom-price')?.value;
        const disc    = tr.querySelector('.line-disc')?.value || '0';
        const defEl   = tr.querySelector('.default-price');
        const defPrice= defEl ? defEl.dataset.default : '0';

        items.push({
            item_id:     parseInt(itemId),
            rate:        parseFloat(price || defPrice) || 0,
            discount_pct:parseFloat(disc) || 0,
            min_qty:     0,
        });
    });

    document.getElementById('saveStatus').textContent = 'Saving...';
    fetch('items.php?id=<?= $plId ?>', {
        method:'POST',
        headers:{'Content-Type':'application/x-www-form-urlencoded'},
        body: new URLSearchParams({action:'save_items', items_json: JSON.stringify(items)})
    })
    .then(r => r.json())
    .then(res => {
        showToast(res.msg, res.ok?'success':'danger');
        document.getElementById('saveStatus').textContent = res.ok ? '✓ Saved' : '';
    });
}
</script>

<?php include '../../templates/footer.php'; ?>
