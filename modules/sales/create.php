<?php
/**
 * modules/sales/create.php
 * Create Sales Invoice, Sales Order, or Delivery Note
 */
require_once dirname(__DIR__, 2) . '/config/config.php';
require_once __DIR__ . '/Sales.php';

Auth::check();
$companyId = Auth::companyId();

$type = $_GET['type'] ?? 'sales';
$validTypes = ['sales', 'sales_order', 'delivery_note'];
if (!in_array($type, $validTypes)) $type = 'sales';

$typeLabels = [
    'sales'         => 'Sales Invoice',
    'sales_order'   => 'Sales Order',
    'delivery_note' => 'Delivery Note',
];
$pageTitle = 'New ' . $typeLabels[$type];

// Handle AJAX POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    try {
        $lines = json_decode($_POST['lines_json'] ?? '[]', true);
        $id    = Sales::create($_POST, $lines, $companyId);
        echo json_encode(['ok' => true, 'id' => $id,
                          'msg' => $typeLabels[$type] . ' created.',
                          'redirect' => 'view.php?id=' . $id]);
    } catch (Exception $e) {
        echo json_encode(['ok' => false, 'msg' => $e->getMessage()]);
    }
    exit;
}

// Dropdowns
$customers = Database::fetchAll(
    "SELECT id, name, code, phone, email, credit_days, price_list_id
     FROM parties WHERE company_id=? AND party_type IN ('customer','both') AND is_active=1 ORDER BY name",
    [$companyId]
);
$items = Database::fetchAll(
    "SELECT i.id, i.code, i.name, i.sales_price, i.item_type,
            u.symbol AS unit_symbol, u.id AS unit_id,
            i.tax_cat_id
     FROM items i
     LEFT JOIN units u ON u.id = i.unit_id
     WHERE i.company_id=? AND i.is_active=1 ORDER BY i.name",
    [$companyId]
);
$priceLists = Database::fetchAll(
    "SELECT id, name FROM price_lists WHERE company_id=? AND is_active=1 ORDER BY name",
    [$companyId]
);
$warehouses = Database::fetchAll(
    "SELECT id, name FROM warehouses WHERE company_id=? AND is_active=1 ORDER BY name",
    [$companyId]
);
$taxCats = Database::fetchAll(
    "SELECT tc.id, tc.name, tc.code,
            SUM(CASE WHEN tr.component='cgst' THEN tr.rate ELSE 0 END) AS cgst_rate,
            SUM(CASE WHEN tr.component='sgst' THEN tr.rate ELSE 0 END) AS sgst_rate,
            SUM(CASE WHEN tr.component='igst' THEN tr.rate ELSE 0 END) AS igst_rate,
            SUM(CASE WHEN tr.component='cess' THEN tr.rate ELSE 0 END) AS cess_rate
     FROM tax_categories tc
     LEFT JOIN tax_rates tr ON tr.tax_category_id = tc.id AND tr.company_id=?
     WHERE tc.company_id=? AND tc.is_active=1
     GROUP BY tc.id ORDER BY tc.name",
    [$companyId, $companyId]
);
$currencies = Currency::getActive($companyId);

// JSON data for JS
$itemsJson    = json_encode(array_combine(array_column($items, 'id'), $items));
$taxCatsJson  = json_encode(array_combine(array_column($taxCats, 'id'), $taxCats));

include BASE_PATH . 'templates/header.php';
?>

<style>
/* Sales form responsive table */
@media (max-width: 767.98px) {
    #linesTable th.hide-sm,
    #linesTable td.hide-sm { display: none !important; }
    #linesTable { font-size: 12px; }
    #linesTable .form-select,
    #linesTable .form-control { font-size: 12px; padding: 2px 4px; }
}
</style>

<div class="page-header">
    <h1><i class="fas fa-plus-circle me-2 text-primary"></i><?= $pageTitle ?></h1>
    <a href="<?= BASE_URL ?>modules/sales/index.php?type=<?= $type ?>" class="btn btn-outline-secondary btn-sm">
        <i class="fas fa-arrow-left"></i> Back
    </a>
</div>

<form id="salesForm">
<input type="hidden" name="invoice_type" value="<?= $type ?>">

<!-- Header Card -->
<div class="card mb-3">
    <div class="card-header"><strong>Document Details</strong></div>
    <div class="card-body">
        <div class="row g-3">
            <div class="col-md-4">
                <label class="form-label small">Customer <span class="text-danger">*</span></label>
                <select name="party_id" id="partySelect" class="form-select form-select-sm" required>
                    <option value="">— Select Customer —</option>
                    <?php foreach ($customers as $c): ?>
                    <option value="<?= $c['id'] ?>"
                            data-credit-days="<?= $c['credit_days'] ?>"
                            data-pricelist="<?= $c['price_list_id'] ?>">
                        <?= htmlspecialchars($c['name']) ?>
                        <?php if ($c['code']): ?>(<?= htmlspecialchars($c['code']) ?>)<?php endif; ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small"><?= $typeLabels[$type] ?> Date <span class="text-danger">*</span></label>
                <input type="date" name="invoice_date" class="form-control form-control-sm"
                       value="<?= date('Y-m-d') ?>" required>
            </div>
            <?php if ($type === 'sales'): ?>
            <div class="col-md-2">
                <label class="form-label small">Due Date</label>
                <input type="date" name="due_date" id="dueDate" class="form-control form-control-sm">
            </div>
            <?php endif; ?>
            <div class="col-md-2">
                <label class="form-label small">Price List</label>
                <select name="price_list_id" id="priceListSelect" class="form-select form-select-sm">
                    <option value="">Default</option>
                    <?php foreach ($priceLists as $pl): ?>
                    <option value="<?= $pl['id'] ?>"><?= htmlspecialchars($pl['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small">Currency</label>
                <select name="currency_id" class="form-select form-select-sm">
                    <option value="">Default</option>
                    <?php foreach ($currencies as $cur): ?>
                    <option value="<?= $cur['id'] ?>"><?= htmlspecialchars($cur['code']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php if (!empty($warehouses)): ?>
            <div class="col-md-3">
                <label class="form-label small">Warehouse</label>
                <select name="warehouse_id" class="form-select form-select-sm">
                    <option value="">— Select —</option>
                    <?php foreach ($warehouses as $w): ?>
                    <option value="<?= $w['id'] ?>"><?= htmlspecialchars($w['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php endif; ?>
            <div class="col-md-3">
                <label class="form-label small">Shipping Charges</label>
                <input type="number" name="shipping_charges" class="form-control form-control-sm"
                       value="0" min="0" step="0.01">
            </div>
            <div class="col-md-12">
                <label class="form-label small">Narration / Notes</label>
                <textarea name="narration" class="form-control form-control-sm" rows="2"
                          placeholder="Internal notes or narration..."></textarea>
            </div>
            <div class="col-md-12">
                <label class="form-label small">Terms & Conditions</label>
                <textarea name="terms" class="form-control form-control-sm" rows="2"
                          placeholder="Payment terms, delivery terms..."></textarea>
            </div>
        </div>
    </div>
</div>

<!-- Line Items Card -->
<div class="card mb-3">
    <div class="card-header d-flex justify-content-between align-items-center">
        <strong>Line Items</strong>
        <button type="button" class="btn btn-sm btn-outline-primary" onclick="addLine()">
            <i class="fas fa-plus"></i> Add Item
        </button>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
        <table class="table table-sm table-bordered mb-0" id="linesTable">
            <thead class="table-dark">
                <tr>
                    <th style="width:28%">Item</th>
                    <th class="hide-sm" style="width:18%">Description</th>
                    <th style="width:10%">Qty</th>
                    <th style="width:10%">Rate</th>
                    <th class="hide-sm" style="width:8%">Disc%</th>
                    <th class="hide-sm" style="width:12%">Tax Category</th>
                    <th style="width:10%" class="text-end">Amount</th>
                    <th style="width:4%"></th>
                </tr>
            </thead>
            <tbody id="linesBody">
                <!-- Rows added dynamically -->
            </tbody>
        </table>
        </div>
    </div>
</div>

<!-- Totals Summary -->
<div class="row justify-content-end mb-3">
    <div class="col-md-4 col-12">
        <div class="card">
            <div class="card-body p-3">
                <table class="table table-sm mb-0">
                    <tr><td>Subtotal</td>           <td class="text-end fw-medium" id="sumSubtotal">0.00</td></tr>
                    <tr><td>Discount</td>            <td class="text-end text-danger" id="sumDiscount">0.00</td></tr>
                    <tr><td>Taxable Amount</td>      <td class="text-end" id="sumTaxable">0.00</td></tr>
                    <tr><td>Total Tax</td>           <td class="text-end" id="sumTax">0.00</td></tr>
                    <tr class="fw-bold fs-6">
                        <td>Grand Total</td>
                        <td class="text-end text-success" id="sumGrand">0.00</td>
                    </tr>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Submit -->
<div class="d-flex gap-2 mb-4">
    <button type="button" class="btn btn-primary" onclick="submitForm()">
        <i class="fas fa-save"></i> Save <?= $typeLabels[$type] ?>
    </button>
    <a href="index.php?type=<?= $type ?>" class="btn btn-outline-secondary">Cancel</a>
</div>

</form>

<script>
const ITEMS     = <?= $itemsJson ?>;
const TAX_CATS  = <?= $taxCatsJson ?>;
let lineCount = 0;

// Auto-set due date when customer changes
document.getElementById('partySelect')?.addEventListener('change', function() {
    const opt = this.selectedOptions[0];
    const days = parseInt(opt?.dataset?.creditDays || 0);
    const invDate = document.querySelector('[name=invoice_date]')?.value;
    if (days && invDate) {
        const d = new Date(invDate);
        d.setDate(d.getDate() + days);
        const dd = document.getElementById('dueDate');
        if (dd) dd.value = d.toISOString().split('T')[0];
    }
    const pl = opt?.dataset?.pricelist;
    if (pl) {
        const sel = document.getElementById('priceListSelect');
        if (sel) sel.value = pl;
    }
});

function addLine(itemId='', qty=1, rate=0) {
    const n = lineCount++;
    const tbody = document.getElementById('linesBody');
    const tr = document.createElement('tr');
    tr.id = 'line-' + n;

    // Build item options
    let itemOpts = '<option value="">— Select Item —</option>';
    Object.values(ITEMS).forEach(it => {
        const sel = it.id == itemId ? 'selected' : '';
        itemOpts += `<option value="${it.id}" data-price="${it.sales_price}"
                              data-unit="${it.unit_symbol||''}"
                              data-taxcat="${it.tax_cat_id||''}" ${sel}>
                       ${it.code} — ${it.name}
                     </option>`;
    });

    // Tax category options
    let taxOpts = '<option value="">No Tax</option>';
    Object.values(TAX_CATS).forEach(tc => {
        taxOpts += `<option value="${tc.id}"
                             data-cgst="${tc.cgst_rate}" data-sgst="${tc.sgst_rate}"
                             data-igst="${tc.igst_rate}" data-cess="${tc.cess_rate}">
                      ${tc.name}
                    </option>`;
    });

    tr.innerHTML = `
      <td>
        <select class="form-select form-select-sm line-item" onchange="onItemChange(${n})" name="item_id_${n}" required>
          ${itemOpts}
        </select>
      </td>
      <td class="hide-sm"><input type="text" class="form-control form-control-sm" name="desc_${n}" placeholder="Description"></td>
      <td><input type="number" class="form-control form-control-sm line-qty" id="qty_${n}"
                 value="${qty}" min="0.001" step="0.001" oninput="recalcLine(${n})" name="qty_${n}"></td>
      <td><input type="number" class="form-control form-control-sm line-rate" id="rate_${n}"
                 value="${parseFloat(rate).toFixed(2)}" min="0" step="0.01"
                 oninput="recalcLine(${n})" name="rate_${n}"></td>
      <td class="hide-sm"><input type="number" class="form-control form-control-sm line-disc" id="disc_${n}"
                 value="0" min="0" max="100" step="0.01" oninput="recalcLine(${n})" name="disc_${n}"></td>
      <td class="hide-sm">
        <select class="form-select form-select-sm line-tax" id="tax_${n}" onchange="recalcLine(${n})" name="taxcat_${n}">
          ${taxOpts}
        </select>
        <small class="text-muted" id="taxinfo_${n}"></small>
      </td>
      <td class="text-end fw-medium" id="linetotal_${n}">0.00</td>
      <td class="text-center">
        <button type="button" class="btn btn-outline-danger btn-xs" onclick="removeLine(${n})">
          <i class="fas fa-times"></i>
        </button>
      </td>`;

    tbody.appendChild(tr);

    // Auto-set tax cat if item has one
    if (itemId && ITEMS[itemId]) {
        const tc = ITEMS[itemId].tax_cat_id;
        if (tc) document.querySelector(`#tax_${n}`).value = tc;
    }
    if (rate > 0) recalcLine(n);
}

function onItemChange(n) {
    const sel = document.querySelector(`[name=item_id_${n}]`);
    const opt = sel.selectedOptions[0];
    const price = parseFloat(opt?.dataset?.price || 0);
    const tc    = opt?.dataset?.taxcat || '';
    document.getElementById(`rate_${n}`).value = price.toFixed(2);
    if (tc) document.getElementById(`tax_${n}`).value = tc;
    recalcLine(n);
}

function recalcLine(n) {
    const qty    = parseFloat(document.getElementById(`qty_${n}`)?.value  || 0);
    const rate   = parseFloat(document.getElementById(`rate_${n}`)?.value || 0);
    const disc   = parseFloat(document.getElementById(`disc_${n}`)?.value || 0);
    const taxSel = document.getElementById(`tax_${n}`);
    const taxOpt = taxSel?.selectedOptions[0];

    const lineAmt    = qty * rate;
    const discAmt    = lineAmt * disc / 100;
    const taxable    = lineAmt - discAmt;

    const cgst = parseFloat(taxOpt?.dataset?.cgst || 0);
    const sgst = parseFloat(taxOpt?.dataset?.sgst || 0);
    const igst = parseFloat(taxOpt?.dataset?.igst || 0);
    const cess = parseFloat(taxOpt?.dataset?.cess || 0);
    const taxRate = cgst + sgst + igst + cess;
    const taxAmt  = taxable * taxRate / 100;
    const total   = taxable + taxAmt;

    const el = document.getElementById(`linetotal_${n}`);
    if (el) el.textContent = total.toFixed(2);

    if (taxRate > 0 && document.getElementById(`taxinfo_${n}`)) {
        document.getElementById(`taxinfo_${n}`).textContent = `(${taxRate}%)`;
    }

    recalcTotals();
}

function recalcTotals() {
    let subtotal = 0, discount = 0, taxable = 0, tax = 0;
    document.querySelectorAll('#linesBody tr').forEach(tr => {
        const n = tr.id.replace('line-','');
        const qty   = parseFloat(document.getElementById(`qty_${n}`)?.value  || 0);
        const rate  = parseFloat(document.getElementById(`rate_${n}`)?.value || 0);
        const disc  = parseFloat(document.getElementById(`disc_${n}`)?.value || 0);
        const taxSel= document.getElementById(`tax_${n}`);
        const taxOpt= taxSel?.selectedOptions[0];

        const lineAmt = qty * rate;
        const discAmt = lineAmt * disc / 100;
        const txble   = lineAmt - discAmt;
        const taxRate = parseFloat(taxOpt?.dataset?.cgst||0) + parseFloat(taxOpt?.dataset?.sgst||0)
                      + parseFloat(taxOpt?.dataset?.igst||0) + parseFloat(taxOpt?.dataset?.cess||0);
        const taxAmt  = txble * taxRate / 100;

        subtotal += lineAmt;
        discount += discAmt;
        taxable  += txble;
        tax      += taxAmt;
    });

    document.getElementById('sumSubtotal').textContent = subtotal.toFixed(2);
    document.getElementById('sumDiscount').textContent  = discount.toFixed(2);
    document.getElementById('sumTaxable').textContent   = taxable.toFixed(2);
    document.getElementById('sumTax').textContent       = tax.toFixed(2);
    document.getElementById('sumGrand').textContent     = (taxable + tax).toFixed(2);
}

function removeLine(n) {
    const tr = document.getElementById('line-' + n);
    if (tr) tr.remove();
    recalcTotals();
}

function buildLinesJson() {
    const lines = [];
    document.querySelectorAll('#linesBody tr').forEach(tr => {
        const n      = tr.id.replace('line-','');
        const itemId = document.querySelector(`[name=item_id_${n}]`)?.value;
        if (!itemId) return;
        const qty    = parseFloat(document.getElementById(`qty_${n}`)?.value  || 0);
        const rate   = parseFloat(document.getElementById(`rate_${n}`)?.value || 0);
        const disc   = parseFloat(document.getElementById(`disc_${n}`)?.value || 0);
        const desc   = document.querySelector(`[name=desc_${n}]`)?.value || '';
        const taxSel = document.getElementById(`tax_${n}`);
        const taxOpt = taxSel?.selectedOptions[0];

        const lineAmt = qty * rate;
        const discAmt = lineAmt * disc / 100;
        const txble   = lineAmt - discAmt;
        const cgst    = parseFloat(taxOpt?.dataset?.cgst || 0);
        const sgst    = parseFloat(taxOpt?.dataset?.sgst || 0);
        const igst    = parseFloat(taxOpt?.dataset?.igst || 0);
        const cess    = parseFloat(taxOpt?.dataset?.cess || 0);

        lines.push({
            item_id:         parseInt(itemId),
            description:     desc,
            unit_id:         ITEMS[itemId]?.unit_id || null,
            qty, rate,
            discount_pct:    disc,
            discount_amount: discAmt,
            taxable_amount:  txble,
            cgst_rate: cgst, sgst_rate: sgst, igst_rate: igst, cess_rate: cess,
            cgst_amount: txble*cgst/100, sgst_amount: txble*sgst/100,
            igst_amount: txble*igst/100, cess_amount: txble*cess/100,
            total_amount: txble + txble*(cgst+sgst+igst+cess)/100,
        });
    });
    return lines;
}

function submitForm() {
    const lines = buildLinesJson();
    if (lines.length === 0) { showToast('Add at least one item.', 'warning'); return; }

    const form   = document.getElementById('salesForm');
    const data   = new FormData(form);
    data.append('lines_json', JSON.stringify(lines));

    fetch('create.php?type=<?= $type ?>', { method:'POST', body: data })
    .then(r => r.json())
    .then(res => {
        showToast(res.msg, res.ok ? 'success' : 'danger');
        if (res.ok && res.redirect) setTimeout(() => location.href = res.redirect, 700);
    });
}

// Add one blank row on load
addLine();
</script>

<?php include BASE_PATH . 'templates/footer.php'; ?>
