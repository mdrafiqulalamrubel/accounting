<?php
/**
 * modules/credit_notes/create.php
 * Create Credit Note — against a Sales Invoice or standalone
 * DB: credit_notes(voucher_no, cn_date, party_id, ref_invoice_id, reason, grand_total, status)
 *     credit_note_items(credit_note_id, item_id, qty, rate, taxable_amount, tax_amount, total_amount)
 */
require_once '../../config/config.php';
require_once '../sales/CreditNote.php';

Auth::check();
$companyId = Auth::companyId();
$pageTitle = 'New Credit Note';

// Handle POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    try {
        $lines = [];
        foreach ($_POST['item_id'] as $i => $itemId) {
            if (!$itemId) continue;
            $qty  = (float)($_POST['qty'][$i]  ?? 0);
            $rate = (float)($_POST['rate'][$i] ?? 0);
            if ($qty <= 0 || $rate <= 0) continue;
            $disc    = (float)($_POST['discount_pct'][$i] ?? 0);
            $discAmt = round($qty * $rate * $disc / 100, 4);
            $taxable = round($qty * $rate - $discAmt, 4);
            $taxAmt  = round($taxable * (float)($_POST['tax_rate'][$i] ?? 0) / 100, 4);
            $total   = $taxable + $taxAmt;
            $lines[] = [
                'item_id'        => (int)$itemId,
                'description'    => $_POST['description'][$i]   ?? '',
                'unit_id'        => (int)($_POST['unit_id'][$i] ?? 0) ?: null,
                'qty'            => $qty,
                'rate'           => $rate,
                'discount_pct'   => $disc,
                'discount_amount'=> $discAmt,
                'taxable_amount' => $taxable,
                'tax_amount'     => $taxAmt,
                'total_amount'   => $total,
                'line_order'     => $i,
            ];
        }
        if (empty($lines)) throw new Exception('Add at least one line item.');

        $id = CreditNote::create([
            'cn_date'       => $_POST['cn_date'],
            'party_id'      => (int)$_POST['party_id'],
            'ref_invoice_id'=> (int)($_POST['ref_invoice_id'] ?? 0) ?: null,
            'reason'        => $_POST['reason'] ?? '',
            'narration'     => $_POST['narration'] ?? '',
        ], $lines, $companyId);

        echo json_encode(['ok'=>true,'id'=>$id,'msg'=>'Credit Note created successfully.','redirect'=>'view.php?id='.$id]);
    } catch (Exception $e) {
        echo json_encode(['ok'=>false,'msg'=>$e->getMessage()]);
    }
    exit;
}

// Load reference invoice if provided
$refInvoiceId = (int)($_GET['invoice_id'] ?? 0);
$refInvoice   = null;
$refLines     = [];
if ($refInvoiceId) {
    $refInvoice = Database::fetchOne(
        "SELECT i.*, p.name AS party_name FROM invoices i LEFT JOIN parties p ON p.id=i.party_id WHERE i.id=? AND i.company_id=?",
        [$refInvoiceId, $companyId]
    );
    $refLines = Database::fetchAll(
        "SELECT ii.*, it.name AS item_name, u.symbol AS unit_symbol FROM invoice_items ii
         LEFT JOIN items it ON it.id=ii.item_id LEFT JOIN units u ON u.id=ii.unit_id
         WHERE ii.invoice_id=?",
        [$refInvoiceId]
    );
}

// Load customers, invoices, items
$customers = Database::fetchAll(
    "SELECT id, name, code FROM parties WHERE company_id=? AND party_type IN ('customer','both') AND is_active=1 ORDER BY name",
    [$companyId]
);
$openInvoices = Database::fetchAll(
    "SELECT i.id, i.voucher_no, i.invoice_date, i.grand_total, i.balance_due, p.name AS party_name
     FROM invoices i LEFT JOIN parties p ON p.id=i.party_id
     WHERE i.company_id=? AND i.invoice_type='sales' AND i.status NOT IN ('cancelled')
       AND i.balance_due > 0
     ORDER BY i.invoice_date DESC LIMIT 300",
    [$companyId]
);
$items = Database::fetchAll(
    "SELECT i.id, i.code, i.name, i.sales_price, u.id AS unit_id, u.symbol AS unit
     FROM items i LEFT JOIN units u ON u.id=i.unit_id
     WHERE i.company_id=? AND i.is_active=1 ORDER BY i.name",
    [$companyId]
);
$units = Database::fetchAll("SELECT id, symbol FROM units ORDER BY symbol", []);

include BASE_PATH . 'templates/header.php';
?>

<div class="page-header">
    <h1><i class="fas fa-file-circle-minus text-danger me-2"></i>New Credit Note</h1>
    <a href="index.php" class="btn btn-outline-secondary btn-sm"><i class="fas fa-arrow-left me-1"></i>Back</a>
</div>

<form id="cnForm">

<!-- Header -->
<div class="card mb-3">
    <div class="card-header"><strong><i class="fas fa-info-circle me-1"></i>Credit Note Details</strong></div>
    <div class="card-body">
        <div class="row g-3">
            <div class="col-md-2">
                <label class="form-label small">Date <span class="text-danger">*</span></label>
                <input type="date" name="cn_date" class="form-control form-control-sm"
                       value="<?= date('Y-m-d') ?>" required>
            </div>
            <div class="col-md-4">
                <label class="form-label small">Customer <span class="text-danger">*</span></label>
                <select name="party_id" id="partySelect" class="form-select form-select-sm" required onchange="loadCustomerInvoices()">
                    <option value="">— Select Customer —</option>
                    <?php foreach ($customers as $c): ?>
                    <option value="<?= $c['id'] ?>" <?= ($refInvoice && $refInvoice['party_id']==$c['id']) ? 'selected' : '' ?>>
                        <?= htmlspecialchars($c['code'] ? $c['code'].' — ' : '') ?><?= htmlspecialchars($c['name']) ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label small">Against Invoice (Optional)</label>
                <select name="ref_invoice_id" id="invoiceSelect" class="form-select form-select-sm" onchange="loadInvoiceLines()">
                    <option value="">— Standalone (no invoice) —</option>
                    <?php foreach ($openInvoices as $inv): ?>
                    <option value="<?= $inv['id'] ?>"
                            data-party="<?= $inv['party_id'] ?? '' ?>"
                            data-total="<?= $inv['grand_total'] ?>"
                            data-due="<?= $inv['balance_due'] ?>"
                            <?= $refInvoiceId == $inv['id'] ? 'selected' : '' ?>>
                        <?= htmlspecialchars($inv['voucher_no']) ?> — <?= htmlspecialchars($inv['party_name']) ?>
                        (₹<?= number_format((float)$inv['balance_due'],2) ?> due)
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label small">Reason for Credit Note <span class="text-danger">*</span></label>
                <input type="text" name="reason" class="form-control form-control-sm" required
                       placeholder="e.g. Goods returned, Price correction...">
            </div>
            <div class="col-12">
                <label class="form-label small">Narration</label>
                <textarea name="narration" class="form-control form-control-sm" rows="1"
                          placeholder="Internal notes..."></textarea>
            </div>
        </div>
    </div>
</div>

<!-- Line Items -->
<div class="card mb-3">
    <div class="card-header d-flex justify-content-between align-items-center">
        <strong><i class="fas fa-list me-1"></i>Items</strong>
        <button type="button" class="btn btn-outline-primary btn-sm" onclick="addLine()">
            <i class="fas fa-plus me-1"></i>Add Line
        </button>
    </div>
    <div class="table-responsive">
        <table class="table table-bordered table-sm mb-0" id="itemsTable">
            <thead class="table-dark">
                <tr>
                    <th style="width:28%">Item</th>
                    <th style="width:18%">Description</th>
                    <th style="width:7%">Unit</th>
                    <th style="width:8%">Qty</th>
                    <th style="width:10%">Rate</th>
                    <th style="width:7%">Disc%</th>
                    <th style="width:10%">Taxable</th>
                    <th style="width:7%">Tax%</th>
                    <th style="width:10%">Total</th>
                    <th style="width:5%">Del</th>
                </tr>
            </thead>
            <tbody id="itemsBody">
                <?php if ($refLines): ?>
                <?php foreach ($refLines as $li): ?>
                <tr class="line-row">
                    <td>
                        <select name="item_id[]" class="form-select form-select-sm item-select" onchange="itemSelected(this)">
                            <option value="<?= $li['item_id'] ?>" selected><?= htmlspecialchars($li['item_name'] ?? '') ?></option>
                        </select>
                    </td>
                    <td><input type="text" name="description[]" class="form-control form-control-sm" value="<?= htmlspecialchars($li['description'] ?? '') ?>"></td>
                    <td>
                        <select name="unit_id[]" class="form-select form-select-sm">
                            <?php foreach ($units as $u): ?>
                            <option value="<?= $u['id'] ?>" <?= $li['unit_id']==$u['id']?'selected':'' ?>><?= $u['symbol'] ?></option>
                            <?php endforeach; ?>
                        </select>
                    </td>
                    <td><input type="number" name="qty[]" class="form-control form-control-sm qty-f" value="<?= $li['qty'] ?>" step="0.001" min="0.001" oninput="calcLine(this)"></td>
                    <td><input type="number" name="rate[]" class="form-control form-control-sm rate-f" value="<?= $li['rate'] ?>" step="0.01" min="0" oninput="calcLine(this)"></td>
                    <td><input type="number" name="discount_pct[]" class="form-control form-control-sm disc-f" value="<?= $li['discount_pct'] ?>" step="0.01" min="0" max="100" oninput="calcLine(this)"></td>
                    <td><input type="number" name="taxable_amount[]" class="form-control form-control-sm taxable-f" value="<?= $li['taxable_amount'] ?>" readonly tabindex="-1"></td>
                    <td>
                        <?php $taxRate = ($li['cgst_rate'] ?? 0)*2 ?: ($li['igst_rate'] ?? 0); ?>
                        <input type="number" name="tax_rate[]" class="form-control form-control-sm tax-f" value="<?= $taxRate ?>" step="0.01" oninput="calcLine(this)">
                    </td>
                    <td><input type="number" name="total_line[]" class="form-control form-control-sm total-f fw-bold" value="<?= $li['total_amount'] ?>" readonly tabindex="-1"></td>
                    <td class="text-center"><button type="button" class="btn btn-sm btn-outline-danger" onclick="removeLine(this)"><i class="fas fa-times"></i></button></td>
                </tr>
                <?php endforeach; ?>
                <?php else: ?>
                <!-- Default empty row -->
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <!-- Totals -->
    <div class="card-footer">
        <div class="row">
            <div class="col-md-8">
                <small class="text-muted">All amounts are credit to customer account.</small>
            </div>
            <div class="col-md-4">
                <table class="table table-sm mb-0 text-end">
                    <tr><td class="text-muted">Subtotal:</td><td class="fw-semibold" id="sumSubtotal">0.00</td></tr>
                    <tr><td class="text-muted">Total Tax:</td><td class="fw-semibold" id="sumTax">0.00</td></tr>
                    <tr class="table-dark"><td class="fw-bold">Grand Total:</td><td class="fw-bold fs-5 text-danger" id="sumTotal">0.00</td></tr>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Buttons -->
<div class="d-flex gap-2">
    <button type="button" class="btn btn-danger px-4" onclick="submitCN('draft')">
        <i class="fas fa-save me-1"></i>Save as Draft
    </button>
    <button type="button" class="btn btn-success px-4" onclick="submitCN('confirmed')">
        <i class="fas fa-check-double me-1"></i>Save & Confirm
    </button>
    <a href="index.php" class="btn btn-secondary px-4">Cancel</a>
</div>

</form>

<!-- Line Template -->
<template id="lineTemplate">
<tr class="line-row">
    <td>
        <select name="item_id[]" class="form-select form-select-sm item-select" onchange="itemSelected(this)">
            <option value="">— Item —</option>
            <?php foreach ($items as $it): ?>
            <option value="<?= $it['id'] ?>"
                    data-price="<?= $it['sales_price'] ?>"
                    data-unit="<?= $it['unit_id'] ?>">
                <?= htmlspecialchars($it['code'] ? $it['code'].' ' : '') ?><?= htmlspecialchars($it['name']) ?>
            </option>
            <?php endforeach; ?>
        </select>
    </td>
    <td><input type="text" name="description[]" class="form-control form-control-sm" placeholder="Description..."></td>
    <td>
        <select name="unit_id[]" class="form-select form-select-sm">
            <option value="">—</option>
            <?php foreach ($units as $u): ?>
            <option value="<?= $u['id'] ?>"><?= $u['symbol'] ?></option>
            <?php endforeach; ?>
        </select>
    </td>
    <td><input type="number" name="qty[]" class="form-control form-control-sm qty-f" value="1" step="0.001" min="0.001" oninput="calcLine(this)"></td>
    <td><input type="number" name="rate[]" class="form-control form-control-sm rate-f" value="0" step="0.01" min="0" oninput="calcLine(this)"></td>
    <td><input type="number" name="discount_pct[]" class="form-control form-control-sm disc-f" value="0" step="0.01" min="0" max="100" oninput="calcLine(this)"></td>
    <td><input type="number" name="taxable_amount[]" class="form-control form-control-sm taxable-f" value="0" readonly tabindex="-1"></td>
    <td><input type="number" name="tax_rate[]" class="form-control form-control-sm tax-f" value="18" step="0.01" oninput="calcLine(this)"></td>
    <td><input type="number" name="total_line[]" class="form-control form-control-sm total-f fw-bold" value="0" readonly tabindex="-1"></td>
    <td class="text-center"><button type="button" class="btn btn-sm btn-outline-danger" onclick="removeLine(this)"><i class="fas fa-times"></i></button></td>
</tr>
</template>

<script>
// Items price map
const itemPrices = <?= json_encode(array_combine(
    array_column($items, 'id'),
    array_map(fn($it) => ['price'=>$it['sales_price'],'unit_id'=>$it['unit_id']], $items)
)) ?>;

function addLine() {
    const clone = document.getElementById('lineTemplate').content.cloneNode(true);
    document.getElementById('itemsBody').appendChild(clone);
    recalcAll();
}

function removeLine(btn) {
    const rows = document.querySelectorAll('#itemsBody .line-row');
    if (rows.length <= 1) { alert('At least 1 item required.'); return; }
    btn.closest('tr').remove();
    recalcAll();
}

function itemSelected(sel) {
    const opt  = sel.options[sel.selectedIndex];
    const data = itemPrices[opt.value];
    if (!data) return;
    const row   = sel.closest('tr');
    row.querySelector('.rate-f').value = data.price;
    // Set unit
    const unitSel = row.querySelector('select[name="unit_id[]"]');
    if (unitSel && data.unit_id) {
        [...unitSel.options].forEach(o => o.selected = (o.value == data.unit_id));
    }
    calcLine(row.querySelector('.qty-f'));
}

function calcLine(input) {
    const row  = input.closest('tr');
    const qty  = parseFloat(row.querySelector('.qty-f').value) || 0;
    const rate = parseFloat(row.querySelector('.rate-f').value) || 0;
    const disc = parseFloat(row.querySelector('.disc-f').value) || 0;
    const tax  = parseFloat(row.querySelector('.tax-f').value) || 0;
    const discAmt = qty * rate * disc / 100;
    const taxable = Math.max(0, qty * rate - discAmt);
    const taxAmt  = taxable * tax / 100;
    const total   = taxable + taxAmt;
    row.querySelector('.taxable-f').value = taxable.toFixed(2);
    row.querySelector('.total-f').value   = total.toFixed(2);
    recalcAll();
}

function recalcAll() {
    let sub = 0, tax = 0, tot = 0;
    document.querySelectorAll('#itemsBody .line-row').forEach(row => {
        sub += parseFloat(row.querySelector('.taxable-f')?.value) || 0;
        const txbl = parseFloat(row.querySelector('.taxable-f')?.value) || 0;
        const txR  = parseFloat(row.querySelector('.tax-f')?.value) || 0;
        tax += txbl * txR / 100;
        tot += parseFloat(row.querySelector('.total-f')?.value) || 0;
    });
    document.getElementById('sumSubtotal').textContent = sub.toFixed(2);
    document.getElementById('sumTax').textContent      = tax.toFixed(2);
    document.getElementById('sumTotal').textContent    = tot.toFixed(2);
}

function loadInvoiceLines() {
    const sel = document.getElementById('invoiceSelect');
    const id  = sel.value;
    if (!id) return;
    // Auto-set party
    const opt = sel.options[sel.selectedIndex];
    if (opt.dataset.party) document.getElementById('partySelect').value = opt.dataset.party;
}

function submitCN(status) {
    const items = document.querySelectorAll('select[name="item_id[]"]');
    let hasItem = false;
    items.forEach(s => { if (s.value) hasItem = true; });
    if (!hasItem) { alert('Add at least one item.'); return; }
    if (!document.querySelector('select[name="party_id"]').value) { alert('Select a customer.'); return; }

    const fd = new FormData(document.getElementById('cnForm'));
    fd.append('_status', status);

    fetch('', {method:'POST', body:fd})
        .then(r=>r.json())
        .then(d=>{
            if (d.ok) { alert(d.msg); window.location.href = d.redirect; }
            else alert('Error: ' + d.msg);
        });
}

// Init: add a blank line if no ref lines
<?php if (!$refLines): ?>
addLine();
<?php else: ?>
recalcAll();
<?php endif; ?>
</script>

<?php include BASE_PATH . 'templates/footer.php'; ?>
