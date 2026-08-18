<?php
/**
 * modules/sales/returns/create.php
 * Create Sales Return
 */
require_once '../../../config/config.php';
require_once '../Sales.php';

Auth::check();
$companyId = Auth::companyId();
$pageTitle = 'New Sales Return';

// Handle AJAX POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    try {
        $lines = json_decode($_POST['lines_json'] ?? '[]', true);
        $id    = Sales::createReturn($_POST, $lines, $companyId);
        echo json_encode(['ok' => true, 'id' => $id, 'msg' => 'Sales Return recorded.', 'redirect' => 'view.php?id='.$id]);
    } catch (Exception $e) {
        echo json_encode(['ok' => false, 'msg' => $e->getMessage()]);
    }
    exit;
}

$customers = Database::fetchAll(
    "SELECT id, name, code, phone FROM parties WHERE company_id=? AND party_type IN ('customer','both') AND is_active=1 ORDER BY name",
    [$companyId]
);
$items = Database::fetchAll(
    "SELECT i.id, i.code, i.name, i.sales_price, u.symbol AS unit_symbol
     FROM items i LEFT JOIN units u ON u.id=i.unit_id
     WHERE i.company_id=? AND i.is_active=1 ORDER BY i.name",
    [$companyId]
);
$warehouses = Database::fetchAll(
    "SELECT id, name FROM warehouses WHERE company_id=? AND is_active=1 ORDER BY name",
    [$companyId]
);
$salesAccounts = Database::fetchAll(
    "SELECT id, code, name FROM chart_of_accounts WHERE company_id=? AND is_active=1 AND account_type='income' ORDER BY name",
    [$companyId]
);

include BASE_PATH . 'templates/header.php';
?>

<div class="page-header">
    <h1><i class="fas fa-rotate-left text-warning me-2"></i>New Sales Return</h1>
    <a href="index.php" class="btn btn-outline-secondary btn-sm"><i class="fas fa-arrow-left"></i> Back</a>
</div>

<form id="returnForm">
<div class="card mb-3">
    <div class="card-header"><strong>Return Details</strong></div>
    <div class="card-body">
        <div class="row g-3">
            <div class="col-md-3">
                <label class="form-label small">Customer <span class="text-danger">*</span></label>
                <select name="party_id" class="form-select form-select-sm" required id="customerSelect">
                    <option value="">— Select Customer —</option>
                    <?php foreach ($customers as $c): ?>
                    <option value="<?= $c['id'] ?>"><?= htmlspecialchars($c['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label small">Against Invoice No</label>
                <input type="text" name="invoice_no" class="form-control form-control-sm" placeholder="SI/2024/001">
            </div>
            <div class="col-md-2">
                <label class="form-label small">Return Date <span class="text-danger">*</span></label>
                <input type="date" name="return_date" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>" required>
            </div>
            <div class="col-md-2">
                <label class="form-label small">Warehouse</label>
                <select name="warehouse_id" class="form-select form-select-sm">
                    <option value="">— Select Warehouse —</option>
                    <?php foreach ($warehouses as $w): ?>
                    <option value="<?= $w['id'] ?>"><?= htmlspecialchars($w['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small">Return Reason</label>
                <select name="return_reason" class="form-select form-select-sm">
                    <option value="defective">Defective Goods</option>
                    <option value="wrong_item">Wrong Item Delivered</option>
                    <option value="excess_qty">Excess Quantity</option>
                    <option value="quality">Quality Issue</option>
                    <option value="other">Other</option>
                </select>
            </div>
            <div class="col-md-12">
                <label class="form-label small">Narration</label>
                <textarea name="narration" class="form-control form-control-sm" rows="2" placeholder="Reason for return..."></textarea>
            </div>
        </div>
    </div>
</div>

<!-- Line Items -->
<div class="card mb-3">
    <div class="card-header d-flex justify-content-between align-items-center">
        <strong>Returned Items</strong>
        <button type="button" class="btn btn-sm btn-outline-primary" onclick="addLine()">
            <i class="fas fa-plus me-1"></i>Add Item
        </button>
    </div>
    <div class="table-responsive">
        <table class="table table-sm mb-0" id="lineTable">
            <thead class="table-dark">
                <tr>
                    <th style="width:35%">Item</th>
                    <th style="width:10%">Qty</th>
                    <th style="width:10%">Unit</th>
                    <th style="width:15%">Rate</th>
                    <th style="width:15%" class="text-end">Amount</th>
                    <th style="width:5%"></th>
                </tr>
            </thead>
            <tbody id="lineBody"></tbody>
            <tfoot>
                <tr>
                    <td colspan="4" class="text-end fw-semibold">Total Return Amount:</td>
                    <td class="text-end fw-bold" id="totalAmt">0.00</td>
                    <td></td>
                </tr>
            </tfoot>
        </table>
    </div>
</div>

<input type="hidden" name="lines_json" id="linesJson">
<div class="d-flex gap-2">
    <button type="button" class="btn btn-warning text-white" onclick="submitForm()">
        <i class="fas fa-save me-1"></i>Save Sales Return
    </button>
    <a href="index.php" class="btn btn-outline-secondary">Cancel</a>
</div>
</form>

<script>
const ITEMS = <?= json_encode(array_combine(array_column($items,'id'), $items)) ?>;
let lineCount = 0;

function addLine() {
    lineCount++;
    const itemOpts = Object.values(ITEMS).map(it =>
        `<option value="${it.id}" data-price="${it.sales_price}" data-unit="${it.unit_symbol??''}">${it.code} — ${it.name}</option>`
    ).join('');
    const tr = document.createElement('tr');
    tr.id = 'line_' + lineCount;
    tr.innerHTML = `
        <td><select class="form-select form-select-sm item-sel" onchange="itemChanged(this,${lineCount})">
            <option value="">— Select Item —</option>${itemOpts}
        </select></td>
        <td><input type="number" class="form-control form-control-sm qty" min="0.001" step="any" value="1" onchange="calcLine(${lineCount})"></td>
        <td><input type="text" class="form-control form-control-sm unit-inp" readonly></td>
        <td><input type="number" class="form-control form-control-sm rate" step="any" value="0" onchange="calcLine(${lineCount})"></td>
        <td class="text-end fw-semibold line-amt">0.00</td>
        <td><button type="button" class="btn btn-xs btn-outline-danger" onclick="removeLine(${lineCount})"><i class="fas fa-trash"></i></button></td>
    `;
    document.getElementById('lineBody').appendChild(tr);
}

function itemChanged(sel, n) {
    const opt = sel.options[sel.selectedIndex];
    const price = parseFloat(opt.dataset.price || 0);
    const unit  = opt.dataset.unit || '';
    const row   = document.getElementById('line_' + n);
    row.querySelector('.rate').value = price.toFixed(2);
    row.querySelector('.unit-inp').value = unit;
    calcLine(n);
}

function calcLine(n) {
    const row  = document.getElementById('line_' + n);
    const qty  = parseFloat(row.querySelector('.qty').value) || 0;
    const rate = parseFloat(row.querySelector('.rate').value) || 0;
    const amt  = qty * rate;
    row.querySelector('.line-amt').textContent = amt.toFixed(2);
    calcTotal();
}

function calcTotal() {
    let total = 0;
    document.querySelectorAll('.line-amt').forEach(el => total += parseFloat(el.textContent) || 0);
    document.getElementById('totalAmt').textContent = total.toFixed(2);
}

function removeLine(n) {
    document.getElementById('line_' + n)?.remove();
    calcTotal();
}

function submitForm() {
    const lines = [];
    document.querySelectorAll('#lineBody tr').forEach(tr => {
        const item = tr.querySelector('.item-sel')?.value;
        if (!item) return;
        lines.push({
            item_id: item,
            qty:     parseFloat(tr.querySelector('.qty').value) || 0,
            rate:    parseFloat(tr.querySelector('.rate').value) || 0,
            amount:  parseFloat(tr.querySelector('.line-amt').textContent) || 0,
        });
    });
    if (lines.length === 0) { alert('Add at least one returned item.'); return; }
    document.getElementById('linesJson').value = JSON.stringify(lines);

    const fd = new FormData(document.getElementById('returnForm'));
    fetch('', {method:'POST', body:fd})
        .then(r=>r.json()).then(d=>{
            if (d.ok) {
                alert(d.msg);
                window.location.href = d.redirect;
            } else {
                alert('Error: ' + d.msg);
            }
        });
}

// Add first line
addLine();
</script>

<?php include BASE_PATH . 'templates/footer.php'; ?>
