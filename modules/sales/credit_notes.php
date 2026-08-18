<?php
/**
 * modules/sales/credit_notes.php — Credit Notes Management
 */
require_once '../../config/config.php';
require_once 'Sales.php';
require_once 'CreditNote.php';

Auth::check();
$companyId = Auth::companyId();
$pageTitle = 'Credit Notes';

// View single
if (!empty($_GET['view'])) {
    $id = (int)$_GET['view'];
    $cn = CreditNote::find($id, $companyId);
    if (!$cn) { header('Location: credit_notes.php'); exit; }
    $lines   = CreditNote::getItems($id);
    $company = Company::getCurrent();

    // AJAX
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        header('Content-Type: application/json');
        $action = $_POST['action'] ?? '';
        if ($action === 'confirm') {
            try { CreditNote::confirm($id, $companyId); echo json_encode(['ok'=>true,'msg'=>'Confirmed.']); }
            catch (Exception $e) { echo json_encode(['ok'=>false,'msg'=>$e->getMessage()]); }
            exit;
        }
        if ($action === 'cancel') {
            try { CreditNote::cancel($id, $companyId); echo json_encode(['ok'=>true,'msg'=>'Cancelled.']); }
            catch (Exception $e) { echo json_encode(['ok'=>false,'msg'=>$e->getMessage()]); }
            exit;
        }
        echo json_encode(['ok'=>false,'msg'=>'Unknown action.']); exit;
    }

    include '../../templates/header.php';

    $statusColors = ['draft'=>'secondary','confirmed'=>'primary','cancelled'=>'danger'];
    ?>
    <!-- View Mode -->
    <div class="d-flex justify-content-between align-items-center mb-3 no-print">
        <div class="d-flex gap-2 align-items-center">
            <a href="credit_notes.php" class="btn btn-outline-secondary btn-sm">
                <i class="fas fa-arrow-left"></i> Back
            </a>
            <span class="badge bg-<?= $statusColors[$cn['status']] ?? 'secondary' ?> fs-6">
                <?= ucfirst($cn['status']) ?>
            </span>
        </div>
        <div class="d-flex gap-2">
            <?php if ($cn['status'] === 'draft'): ?>
            <button class="btn btn-success btn-sm"
                    onclick="confirmAction('credit_notes.php?view=<?= $id ?>',
                    {action:'confirm'},'Confirm and post journal entry?',()=>location.reload())">
                <i class="fas fa-check"></i> Confirm
            </button>
            <button class="btn btn-danger btn-sm"
                    onclick="confirmAction('credit_notes.php?view=<?= $id ?>',
                    {action:'cancel'},'Cancel this credit note?',()=>location.reload())">
                <i class="fas fa-ban"></i> Cancel
            </button>
            <?php endif; ?>
            <button class="btn btn-outline-primary btn-sm" onclick="window.print()">
                <i class="fas fa-print"></i> Print
            </button>
        </div>
    </div>

    <div class="card" id="cnPrint">
        <div class="card-body p-4">
            <!-- Header -->
            <div class="row align-items-start mb-3 pb-3 border-bottom">
                <div class="col-7">
                    <h4 class="mb-0"><?= htmlspecialchars($company['name'] ?? APP_NAME) ?></h4>
                    <?php if (!empty($company['address'])): ?>
                    <small class="text-muted"><?= nl2br(htmlspecialchars($company['address'])) ?></small>
                    <?php endif; ?>
                </div>
                <div class="col-5 text-end">
                    <h4 class="text-danger mb-1">CREDIT NOTE</h4>
                    <h5 class="fw-bold mb-1"><?= htmlspecialchars($cn['voucher_no']) ?></h5>
                    <div class="text-muted small">
                        <div><strong>Date:</strong> <?= date('d M Y', strtotime($cn['cn_date'])) ?></div>
                        <?php if ($cn['ref_voucher_no']): ?>
                        <div><strong>Against:</strong> <?= htmlspecialchars($cn['ref_voucher_no']) ?></div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Customer -->
            <div class="row mb-3">
                <div class="col-6">
                    <div class="fw-bold small text-muted text-uppercase mb-1">Customer</div>
                    <div class="fw-bold"><?= htmlspecialchars($cn['party_name']) ?></div>
                    <?php foreach (['address_line1','city','state'] as $f): ?>
                    <?php if (!empty($cn[$f])): ?><div class="small"><?= htmlspecialchars($cn[$f]) ?></div><?php endif; ?>
                    <?php endforeach; ?>
                    <?php if ($cn['party_gstin']): ?>
                    <div class="small text-muted">GSTIN: <?= htmlspecialchars($cn['party_gstin']) ?></div>
                    <?php endif; ?>
                </div>
                <?php if ($cn['reason']): ?>
                <div class="col-6">
                    <div class="fw-bold small text-muted text-uppercase mb-1">Reason</div>
                    <div class="text-muted"><?= htmlspecialchars($cn['reason']) ?></div>
                </div>
                <?php endif; ?>
            </div>

            <!-- Lines -->
            <table class="stmt-table mb-3">
                <thead>
                    <tr>
                        <th>#</th><th>Item</th><th class="text-end">Qty</th>
                        <th class="text-end">Rate</th><th class="text-end">Disc%</th>
                        <th class="text-end">Taxable</th><th class="text-end">Tax</th>
                        <th class="text-end">Amount</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($lines as $i => $line): ?>
                <tr>
                    <td><?= $i+1 ?></td>
                    <td>
                        <div class="fw-medium"><?= htmlspecialchars($line['item_name']) ?></div>
                        <?php if ($line['description']): ?>
                        <small class="text-muted"><?= htmlspecialchars($line['description']) ?></small>
                        <?php endif; ?>
                    </td>
                    <td class="text-end"><?= rtrim(rtrim(number_format($line['qty'],4),'0'),'.') ?> <?= $line['unit_symbol']??'' ?></td>
                    <td class="text-end"><?= Currency::format($line['rate'],$companyId) ?></td>
                    <td class="text-end"><?= $line['discount_pct']>0 ? $line['discount_pct'].'%' : '—' ?></td>
                    <td class="text-end"><?= Currency::format($line['taxable_amount'],$companyId) ?></td>
                    <td class="text-end"><?= $line['tax_amount']>0 ? Currency::format($line['tax_amount'],$companyId) : '—' ?></td>
                    <td class="text-end fw-medium"><?= Currency::format($line['total_amount'],$companyId) ?></td>
                </tr>
                <?php endforeach; ?>
                </tbody>
                <tfoot>
                    <?php if ($cn['discount_amount']>0): ?>
                    <tr><td colspan="6" class="text-end text-danger">Discount</td>
                        <td colspan="2" class="text-end text-danger">–<?= Currency::format($cn['discount_amount'],$companyId) ?></td></tr>
                    <?php endif; ?>
                    <?php if ($cn['total_tax']>0): ?>
                    <tr><td colspan="6" class="text-end">Total Tax</td>
                        <td colspan="2" class="text-end"><?= Currency::format($cn['total_tax'],$companyId) ?></td></tr>
                    <?php endif; ?>
                    <tr class="fw-bold">
                        <td colspan="6" class="text-end text-danger">Total Credit Amount</td>
                        <td colspan="2" class="text-end text-danger fs-5"><?= Currency::format($cn['grand_total'],$companyId) ?></td>
                    </tr>
                </tfoot>
            </table>

            <?php if ($cn['narration']): ?>
            <div class="text-muted small mb-3">Notes: <?= nl2br(htmlspecialchars($cn['narration'])) ?></div>
            <?php endif; ?>

            <div class="row mt-5">
                <div class="col-4 text-center"><div class="border-top pt-2 small">Prepared By</div></div>
                <div class="col-4 text-center"><div class="border-top pt-2 small">Checked By</div></div>
                <div class="col-4 text-center"><div class="border-top pt-2 small">Authorized Signatory</div></div>
            </div>
        </div>
    </div>

    <style>
    @media print {
        .no-print{display:none!important} .card{border:none;box-shadow:none}
        .stmt-table th{background:#333!important;-webkit-print-color-adjust:exact;print-color-adjust:exact}
        body{font-size:11px}
    }
    </style>
    <?php include '../../templates/footer.php'; ?>
    <?php
    exit; // end view mode
}

// ================================================================
// LIST MODE
// ================================================================

// AJAX
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    $action = $_POST['action'] ?? '';

    if ($action === 'create') {
        try {
            $lines = json_decode($_POST['lines_json'] ?? '[]', true);
            $id    = CreditNote::create($_POST, $lines, $companyId);
            echo json_encode(['ok'=>true,'id'=>$id,'msg'=>'Credit Note created.',
                              'redirect'=>'credit_notes.php?view='.$id]);
        } catch (Exception $e) { echo json_encode(['ok'=>false,'msg'=>$e->getMessage()]); }
        exit;
    }
    if ($action === 'confirm') {
        try { CreditNote::confirm((int)$_POST['id'], $companyId); echo json_encode(['ok'=>true,'msg'=>'Confirmed.']); }
        catch (Exception $e) { echo json_encode(['ok'=>false,'msg'=>$e->getMessage()]); }
        exit;
    }
    if ($action === 'cancel') {
        try { CreditNote::cancel((int)$_POST['id'], $companyId); echo json_encode(['ok'=>true,'msg'=>'Cancelled.']); }
        catch (Exception $e) { echo json_encode(['ok'=>false,'msg'=>$e->getMessage()]); }
        exit;
    }
    echo json_encode(['ok'=>false,'msg'=>'Unknown.']); exit;
}

$filters = [
    'from_date' => $_GET['from_date'] ?? date('Y-m-01'),
    'to_date'   => $_GET['to_date']   ?? date('Y-m-t'),
    'status'    => $_GET['status']    ?? '',
    'party_id'  => (int)($_GET['party_id'] ?? 0),
    'search'    => $_GET['search']    ?? '',
];
$page   = max(1,(int)($_GET['page']??1));
$result = CreditNote::getList($companyId, $filters, $page);

$customers = Database::fetchAll(
    "SELECT id,name FROM parties WHERE company_id=? AND party_type IN ('customer','both') AND is_active=1 ORDER BY name",
    [$companyId]
);
$items = Database::fetchAll(
    "SELECT i.id,i.code,i.name,i.sales_price,u.id AS unit_id,u.symbol AS unit_symbol
     FROM items i LEFT JOIN units u ON u.id=i.unit_id
     WHERE i.company_id=? AND i.is_active=1 ORDER BY i.name",
    [$companyId]
);
$invoices = Database::fetchAll(
    "SELECT id,voucher_no,balance_due FROM invoices
     WHERE company_id=? AND invoice_type='sales' AND status NOT IN ('cancelled','paid')
     ORDER BY invoice_date DESC LIMIT 200",
    [$companyId]
);

include '../../templates/header.php';
?>

<div class="page-header">
    <h1><i class="fas fa-file-excel me-2 text-danger"></i>Credit Notes</h1>
    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#cnCreateModal">
        <i class="fas fa-plus"></i> New Credit Note
    </button>
</div>

<!-- Filters -->
<div class="card mb-3">
    <div class="card-body py-2">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-md-2"><input type="date" name="from_date" class="form-control form-control-sm" value="<?= $filters['from_date'] ?>"></div>
            <div class="col-md-2"><input type="date" name="to_date" class="form-control form-control-sm" value="<?= $filters['to_date'] ?>"></div>
            <div class="col-md-3">
                <select name="party_id" class="form-select form-select-sm">
                    <option value="">All Customers</option>
                    <?php foreach ($customers as $c): ?>
                    <option value="<?= $c['id'] ?>" <?= $filters['party_id']===$c['id']?'selected':'' ?>><?= htmlspecialchars($c['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <select name="status" class="form-select form-select-sm">
                    <option value="">All</option>
                    <?php foreach (['draft','confirmed','cancelled'] as $s): ?>
                    <option value="<?= $s ?>" <?= $filters['status']===$s?'selected':'' ?>><?= ucfirst($s) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-auto">
                <button type="submit" class="btn btn-sm btn-primary"><i class="fas fa-filter"></i></button>
                <a href="credit_notes.php" class="btn btn-sm btn-outline-secondary ms-1">Reset</a>
            </div>
        </form>
    </div>
</div>

<!-- Table -->
<div class="card">
    <div class="card-body p-0">
        <table class="stmt-table">
            <thead>
                <tr>
                    <th>Voucher No</th><th>Date</th><th>Customer</th>
                    <th>Against Invoice</th>
                    <th class="text-end">Amount</th>
                    <th class="text-center">Status</th>
                    <th class="text-center">Actions</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($result['rows'])): ?>
            <tr><td colspan="7" class="text-center py-4 text-muted">No credit notes found.</td></tr>
            <?php else: ?>
            <?php foreach ($result['rows'] as $row):
                $sc = ['draft'=>'secondary','confirmed'=>'primary','cancelled'=>'danger'];
            ?>
            <tr>
                <td><a href="credit_notes.php?view=<?= $row['id'] ?>" class="fw-medium text-decoration-none"><?= htmlspecialchars($row['voucher_no']) ?></a></td>
                <td><?= date('d M Y',strtotime($row['cn_date'])) ?></td>
                <td><?= htmlspecialchars($row['party_name']) ?></td>
                <td><?= $row['ref_voucher_no'] ? '<code>'.htmlspecialchars($row['ref_voucher_no']).'</code>' : '—' ?></td>
                <td class="text-end fw-medium text-danger"><?= Currency::format($row['grand_total'],$companyId) ?></td>
                <td class="text-center"><span class="badge bg-<?= $sc[$row['status']]??'secondary' ?>"><?= ucfirst($row['status']) ?></span></td>
                <td class="text-center">
                    <div class="btn-group btn-group-sm">
                        <a href="credit_notes.php?view=<?= $row['id'] ?>" class="btn btn-outline-primary btn-xs"><i class="fas fa-eye"></i></a>
                        <?php if ($row['status']==='draft'): ?>
                        <button class="btn btn-outline-success btn-xs"
                                onclick="confirmAction('credit_notes.php',{action:'confirm',id:<?= $row['id'] ?>},'Confirm?',()=>location.reload())">
                            <i class="fas fa-check"></i></button>
                        <button class="btn btn-outline-danger btn-xs"
                                onclick="confirmAction('credit_notes.php',{action:'cancel',id:<?= $row['id'] ?>},'Cancel?',()=>location.reload())">
                            <i class="fas fa-ban"></i></button>
                        <?php endif; ?>
                    </div>
                </td>
            </tr>
            <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Create Credit Note Modal -->
<div class="modal fade" id="cnCreateModal" tabindex="-1">
    <div class="modal-dialog modal-xl">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">New Credit Note</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3 mb-3">
                    <div class="col-md-4">
                        <label class="form-label small">Customer *</label>
                        <select id="cnParty" class="form-select form-select-sm" required>
                            <option value="">— Select —</option>
                            <?php foreach ($customers as $c): ?>
                            <option value="<?= $c['id'] ?>"><?= htmlspecialchars($c['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small">Date *</label>
                        <input type="date" id="cnDate" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small">Against Invoice</label>
                        <select id="cnRefInv" class="form-select form-select-sm">
                            <option value="">None</option>
                            <?php foreach ($invoices as $inv): ?>
                            <option value="<?= $inv['id'] ?>">
                                <?= htmlspecialchars($inv['voucher_no']) ?>
                                (Due: <?= Currency::format($inv['balance_due'],$companyId) ?>)
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small">Reason</label>
                        <input type="text" id="cnReason" class="form-control form-control-sm"
                               placeholder="Damaged goods, overcharge...">
                    </div>
                    <div class="col-md-12">
                        <label class="form-label small">Narration</label>
                        <input type="text" id="cnNarration" class="form-control form-control-sm">
                    </div>
                </div>

                <!-- Lines -->
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <strong>Items</strong>
                    <button type="button" class="btn btn-sm btn-outline-primary" onclick="cnAddLine()">
                        <i class="fas fa-plus"></i> Add Item
                    </button>
                </div>
                <table class="table table-sm table-bordered" id="cnLinesTable">
                    <thead class="table-dark">
                        <tr>
                            <th style="width:30%">Item</th><th>Desc</th>
                            <th style="width:8%">Qty</th><th style="width:10%">Rate</th>
                            <th style="width:8%">Disc%</th><th style="width:8%">Tax</th>
                            <th style="width:10%" class="text-end">Amount</th><th style="width:4%"></th>
                        </tr>
                    </thead>
                    <tbody id="cnLinesBody"></tbody>
                </table>

                <div class="text-end fw-bold mt-2">
                    Total: <span id="cnGrandTotal" class="text-danger">0.00</span>
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-primary btn-sm" onclick="cnSubmit()">
                    <i class="fas fa-save"></i> Create Credit Note
                </button>
                <button class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
            </div>
        </div>
    </div>
</div>

<script>
const CN_ITEMS = <?= json_encode(array_combine(array_column($items,'id'), $items)) ?>;
let cnLine = 0;

function cnAddLine() {
    const n = cnLine++;
    const tbody = document.getElementById('cnLinesBody');
    const tr = document.createElement('tr');
    tr.id = 'cnline-' + n;
    let opts = '<option value="">— Select Item —</option>';
    Object.values(CN_ITEMS).forEach(it => {
        opts += `<option value="${it.id}" data-price="${it.sales_price}" data-unit="${it.unit_id||''}">${it.code} — ${it.name}</option>`;
    });
    tr.innerHTML = `
      <td><select class="form-select form-select-sm" onchange="cnItemChange(${n})" id="cnItem_${n}">${opts}</select></td>
      <td><input type="text" class="form-control form-control-sm" id="cnDesc_${n}"></td>
      <td><input type="number" class="form-control form-control-sm" id="cnQty_${n}" value="1" min="0.001" step="0.001" oninput="cnRecalc(${n})"></td>
      <td><input type="number" class="form-control form-control-sm" id="cnRate_${n}" value="0" min="0" step="0.01" oninput="cnRecalc(${n})"></td>
      <td><input type="number" class="form-control form-control-sm" id="cnDisc_${n}" value="0" min="0" max="100" step="0.01" oninput="cnRecalc(${n})"></td>
      <td><input type="number" class="form-control form-control-sm" id="cnTax_${n}" value="0" min="0" step="0.01" oninput="cnRecalc(${n})"></td>
      <td class="text-end fw-medium" id="cnTotal_${n}">0.00</td>
      <td><button type="button" class="btn btn-outline-danger btn-xs" onclick="this.closest('tr').remove();cnTotals()"><i class="fas fa-times"></i></button></td>`;
    tbody.appendChild(tr);
}

function cnItemChange(n) {
    const sel = document.getElementById(`cnItem_${n}`);
    const opt = sel.selectedOptions[0];
    document.getElementById(`cnRate_${n}`).value = parseFloat(opt?.dataset?.price||0).toFixed(2);
    cnRecalc(n);
}

function cnRecalc(n) {
    const qty  = parseFloat(document.getElementById(`cnQty_${n}`)?.value  || 0);
    const rate = parseFloat(document.getElementById(`cnRate_${n}`)?.value || 0);
    const disc = parseFloat(document.getElementById(`cnDisc_${n}`)?.value || 0);
    const tax  = parseFloat(document.getElementById(`cnTax_${n}`)?.value  || 0);
    const line = qty*rate;
    const discAmt = line*disc/100;
    const taxable = line-discAmt;
    const total = taxable + tax;
    document.getElementById(`cnTotal_${n}`).textContent = total.toFixed(2);
    cnTotals();
}

function cnTotals() {
    let grand = 0;
    document.querySelectorAll('#cnLinesBody tr').forEach(tr => {
        const n = tr.id.replace('cnline-','');
        const qty  = parseFloat(document.getElementById(`cnQty_${n}`)?.value  || 0);
        const rate = parseFloat(document.getElementById(`cnRate_${n}`)?.value || 0);
        const disc = parseFloat(document.getElementById(`cnDisc_${n}`)?.value || 0);
        const tax  = parseFloat(document.getElementById(`cnTax_${n}`)?.value  || 0);
        grand += (qty*rate*(1-disc/100)) + tax;
    });
    document.getElementById('cnGrandTotal').textContent = grand.toFixed(2);
}

function cnSubmit() {
    const lines = [];
    document.querySelectorAll('#cnLinesBody tr').forEach(tr => {
        const n    = tr.id.replace('cnline-','');
        const item = document.getElementById(`cnItem_${n}`)?.value;
        if (!item) return;
        const qty  = parseFloat(document.getElementById(`cnQty_${n}`)?.value  || 0);
        const rate = parseFloat(document.getElementById(`cnRate_${n}`)?.value || 0);
        const disc = parseFloat(document.getElementById(`cnDisc_${n}`)?.value || 0);
        const tax  = parseFloat(document.getElementById(`cnTax_${n}`)?.value  || 0);
        const lineAmt = qty*rate; const discAmt=lineAmt*disc/100; const taxable=lineAmt-discAmt;
        lines.push({ item_id:parseInt(item), description:document.getElementById(`cnDesc_${n}`).value,
            unit_id: CN_ITEMS[item]?.unit_id||null, qty, rate, discount_pct:disc,
            discount_amount:discAmt, taxable_amount:taxable, tax_amount:tax,
            total_amount: taxable+tax });
    });
    if (!lines.length) { showToast('Add at least one item.','warning'); return; }
    fetch('credit_notes.php', {
        method:'POST', headers:{'Content-Type':'application/x-www-form-urlencoded'},
        body: new URLSearchParams({
            action:'create',
            party_id:     document.getElementById('cnParty').value,
            cn_date:      document.getElementById('cnDate').value,
            ref_invoice_id: document.getElementById('cnRefInv').value,
            reason:       document.getElementById('cnReason').value,
            narration:    document.getElementById('cnNarration').value,
            lines_json:   JSON.stringify(lines),
        })
    })
    .then(r=>r.json())
    .then(res => {
        showToast(res.msg, res.ok?'success':'danger');
        if (res.ok && res.redirect) setTimeout(()=>location.href=res.redirect, 700);
    });
}

// Add one line on modal open
document.getElementById('cnCreateModal').addEventListener('shown.bs.modal', () => {
    if (!document.getElementById('cnLinesBody').children.length) cnAddLine();
});
</script>

<?php include '../../templates/footer.php'; ?>
