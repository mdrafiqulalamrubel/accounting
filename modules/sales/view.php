<?php
/**
 * modules/sales/view.php
 * View & Print Sales Invoice / Sales Order / Delivery Note
 * Includes QR Payment code generation
 */
require_once dirname(__DIR__, 2) . '/config/config.php';
require_once __DIR__ . '/Sales.php';

Auth::check();
$companyId = Auth::companyId();

$id  = (int)($_GET['id'] ?? 0);
$inv = Sales::find($id, $companyId);
if (!$inv) { header('Location: index.php'); exit; }

$lines    = Sales::getItems($id);
$payments = Sales::getPayments($id);
$company  = Company::getCurrent();

$typeLabels = [
    'sales'         => 'Sales Invoice',
    'sales_order'   => 'Sales Order',
    'delivery_note' => 'Delivery Note',
];
$docLabel   = $typeLabels[$inv['invoice_type']] ?? 'Document';
$pageTitle  = $docLabel . ' — ' . $inv['voucher_no'];

// Generate QR data
$qrData = Sales::generateUpiQrData($company ?? [], $inv);

// Handle payment recording (AJAX)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    $action = $_POST['action'] ?? '';
    if ($action === 'record_payment') {
        try {
            Sales::recordPayment($id, $companyId, $_POST);
            echo json_encode(['ok' => true, 'msg' => 'Payment recorded.']);
        } catch (Exception $e) {
            echo json_encode(['ok' => false, 'msg' => $e->getMessage()]);
        }
        exit;
    }
    if ($action === 'confirm') {
        try {
            Sales::confirm($id, $companyId);
            echo json_encode(['ok' => true, 'msg' => 'Confirmed and journal posted.']);
        } catch (Exception $e) {
            echo json_encode(['ok' => false, 'msg' => $e->getMessage()]);
        }
        exit;
    }
    echo json_encode(['ok' => false, 'msg' => 'Unknown action.']);
    exit;
}

$statusColors = [
    'draft'=>'secondary','confirmed'=>'primary','partial'=>'warning',
    'paid'=>'success','cancelled'=>'danger','returned'=>'dark',
];

include BASE_PATH . 'templates/header.php';
?>

<!-- Action Bar (no-print) -->
<div class="d-flex justify-content-between align-items-center mb-3 no-print">
    <div class="d-flex align-items-center gap-2">
        <a href="<?= BASE_URL ?>modules/sales/index.php?type=<?= $inv['invoice_type'] ?>"
           class="btn btn-outline-secondary btn-sm">
            <i class="fas fa-arrow-left"></i> Back
        </a>
        <span class="badge bg-<?= $statusColors[$inv['status']] ?? 'secondary' ?> fs-6">
            <?= ucfirst($inv['status']) ?>
        </span>
    </div>
    <div class="d-flex gap-2">
        <?php if ($inv['status'] === 'draft'): ?>
        <button class="btn btn-success btn-sm"
                onclick="confirmAction('view.php?id=<?= $id ?>',
                {action:'confirm'},
                'Confirm and post journal entry?',
                ()=>location.reload())">
            <i class="fas fa-check"></i> Confirm
        </button>
        <?php endif; ?>
        <?php if ($inv['invoice_type'] === 'sales' && in_array($inv['status'],['confirmed','partial'])): ?>
        <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#paymentModal">
            <i class="fas fa-money-bill"></i> Record Payment
        </button>
        <?php endif; ?>
        <button class="btn btn-outline-primary btn-sm" onclick="window.print()">
            <i class="fas fa-print"></i> Print
        </button>
        <?php if ($inv['invoice_type'] === 'sales_order'): ?>
        <a href="index.php?type=delivery_note" class="btn btn-outline-warning btn-sm"
           onclick="event.preventDefault(); convertAndRedirect(<?= $id ?>, 'delivery_note')">
            <i class="fas fa-truck"></i> To Delivery Note
        </a>
        <a href="index.php?type=sales" class="btn btn-outline-success btn-sm"
           onclick="event.preventDefault(); convertAndRedirect(<?= $id ?>, 'sales')">
            <i class="fas fa-file-invoice"></i> To Invoice
        </a>
        <?php endif; ?>
    </div>
</div>

<!-- ================================================================
     INVOICE PRINT LAYOUT
     ================================================================ -->
<div class="card" id="invoicePrint">
  <div class="card-body p-4">

    <!-- Company Header -->
    <div class="row align-items-start mb-3 pb-3 border-bottom">
        <div class="col-7">
            <?php if (!empty($company['logo'])): ?>
            <img src="<?= BASE_URL ?>assets/uploads/<?= htmlspecialchars($company['logo']) ?>"
                 alt="Logo" style="max-height:60px;max-width:180px" class="mb-2">
            <?php endif; ?>
            <h4 class="mb-0"><?= htmlspecialchars($company['name'] ?? APP_NAME) ?></h4>
            <?php if (!empty($company['address'])): ?>
            <small class="text-muted"><?= nl2br(htmlspecialchars($company['address'])) ?></small>
            <?php endif; ?>
            <?php if (!empty($company['phone'])): ?>
            <small class="text-muted d-block"><i class="fas fa-phone me-1"></i><?= htmlspecialchars($company['phone']) ?></small>
            <?php endif; ?>
            <?php if (!empty($company['email'])): ?>
            <small class="text-muted d-block"><i class="fas fa-envelope me-1"></i><?= htmlspecialchars($company['email']) ?></small>
            <?php endif; ?>
        </div>
        <div class="col-5 text-end">
            <h4 class="text-primary mb-1"><?= $docLabel ?></h4>
            <h5 class="fw-bold mb-1"><?= htmlspecialchars($inv['voucher_no']) ?></h5>
            <div class="text-muted small">
                <div><strong>Date:</strong> <?= date('d M Y', strtotime($inv['invoice_date'])) ?></div>
                <?php if ($inv['due_date']): ?>
                <div><strong>Due:</strong> <?= date('d M Y', strtotime($inv['due_date'])) ?></div>
                <?php endif; ?>
                <?php if ($inv['fiscal_year_name']): ?>
                <div><strong>FY:</strong> <?= htmlspecialchars($inv['fiscal_year_name']) ?></div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Bill To -->
    <div class="row mb-3">
        <div class="col-6">
            <div class="fw-bold text-uppercase small text-muted mb-1">Bill To</div>
            <div class="fw-bold"><?= htmlspecialchars($inv['party_name']) ?></div>
            <?php foreach (['address_line1','address_line2','city','state','country'] as $field): ?>
                <?php if (!empty($inv[$field])): ?>
                <div class="small"><?= htmlspecialchars($inv[$field]) ?></div>
                <?php endif; ?>
            <?php endforeach; ?>
            <?php if ($inv['party_phone']): ?>
            <div class="small text-muted">Ph: <?= htmlspecialchars($inv['party_phone']) ?></div>
            <?php endif; ?>
            <?php if ($inv['party_gstin']): ?>
            <div class="small text-muted">GSTIN: <?= htmlspecialchars($inv['party_gstin']) ?></div>
            <?php endif; ?>
        </div>
        <div class="col-6 text-end">
            <?php if ($inv['invoice_type'] === 'sales' && (float)$inv['balance_due'] > 0): ?>
            <div class="alert alert-warning py-2 px-3 d-inline-block text-start">
                <div class="fw-bold text-muted small">Amount Due</div>
                <div class="fs-4 fw-bold text-danger">
                    <?= Currency::format($inv['balance_due'], $companyId) ?>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Line Items Table -->
    <table class="stmt-table mb-3">
        <thead>
            <tr>
                <th style="width:35px">#</th>
                <th>Item / Description</th>
                <th style="width:60px" class="text-end">Qty</th>
                <th style="width:80px" class="text-end">Rate</th>
                <th style="width:65px" class="text-end">Disc%</th>
                <th style="width:100px" class="text-end">Taxable</th>
                <th style="width:80px" class="text-end">Tax</th>
                <th style="width:110px" class="text-end">Amount</th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($lines as $i => $line):
            $totalTax = (float)$line['cgst_amount'] + (float)$line['sgst_amount']
                       + (float)$line['igst_amount'] + (float)$line['cess_amount'];
            $taxRate  = (float)$line['cgst_rate']   + (float)$line['sgst_rate']
                       + (float)$line['igst_rate']  + (float)$line['cess_rate'];
        ?>
        <tr>
            <td><?= $i + 1 ?></td>
            <td>
                <div class="fw-medium"><?= htmlspecialchars($line['item_name']) ?></div>
                <?php if ($line['description']): ?>
                <div class="text-muted small"><?= htmlspecialchars($line['description']) ?></div>
                <?php endif; ?>
                <?php if ($line['hsn_code']): ?>
                <div class="text-muted small">HSN: <?= htmlspecialchars($line['hsn_code']) ?></div>
                <?php endif; ?>
            </td>
            <td class="text-end"><?= rtrim(rtrim(number_format($line['qty'], 4), '0'), '.') ?> <?= htmlspecialchars($line['unit_symbol'] ?? '') ?></td>
            <td class="text-end"><?= Currency::format($line['rate'], $companyId) ?></td>
            <td class="text-end"><?= $line['discount_pct'] > 0 ? $line['discount_pct'] . '%' : '—' ?></td>
            <td class="text-end"><?= Currency::format($line['taxable_amount'], $companyId) ?></td>
            <td class="text-end">
                <?= $totalTax > 0 ? Currency::format($totalTax, $companyId) : '—' ?>
                <?php if ($taxRate > 0): ?><small class="text-muted">(<?= $taxRate ?>%)</small><?php endif; ?>
            </td>
            <td class="text-end fw-medium"><?= Currency::format($line['total_amount'], $companyId) ?></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
        <tfoot>
            <tr><td colspan="5" class="text-end">Subtotal</td>
                <td class="text-end"><?= Currency::format($inv['subtotal'], $companyId) ?></td>
                <td colspan="2"></td>
            </tr>
            <?php if ((float)$inv['discount_amount'] > 0): ?>
            <tr><td colspan="5" class="text-end text-danger">Discount</td>
                <td class="text-end text-danger">–<?= Currency::format($inv['discount_amount'], $companyId) ?></td>
                <td colspan="2"></td>
            </tr>
            <?php endif; ?>
            <tr><td colspan="5" class="text-end">Taxable Amount</td>
                <td class="text-end"><?= Currency::format($inv['taxable_amount'], $companyId) ?></td>
                <td colspan="2"></td>
            </tr>
            <?php if ((float)$inv['total_tax'] > 0): ?>
            <tr><td colspan="5" class="text-end">Total Tax</td>
                <td class="text-end"><?= Currency::format($inv['total_tax'], $companyId) ?></td>
                <td colspan="2"></td>
            </tr>
            <?php endif; ?>
            <?php if ((float)$inv['shipping_charges'] > 0): ?>
            <tr><td colspan="5" class="text-end">Shipping</td>
                <td class="text-end"><?= Currency::format($inv['shipping_charges'], $companyId) ?></td>
                <td colspan="2"></td>
            </tr>
            <?php endif; ?>
            <tr class="fw-bold fs-6" style="background:#F8FAFC">
                <td colspan="5" class="text-end">Grand Total</td>
                <td class="text-end text-success fs-5"><?= Currency::format($inv['grand_total'], $companyId) ?></td>
                <td colspan="2"></td>
            </tr>
            <?php if ($inv['invoice_type'] === 'sales' && (float)$inv['paid_amount'] > 0): ?>
            <tr><td colspan="5" class="text-end text-success">Amount Paid</td>
                <td class="text-end text-success">–<?= Currency::format($inv['paid_amount'], $companyId) ?></td>
                <td colspan="2"></td>
            </tr>
            <tr class="fw-bold">
                <td colspan="5" class="text-end text-danger">Balance Due</td>
                <td class="text-end text-danger"><?= Currency::format($inv['balance_due'], $companyId) ?></td>
                <td colspan="2"></td>
            </tr>
            <?php endif; ?>
        </tfoot>
    </table>

    <!-- Tax Breakdown (per component) -->
    <?php
    $taxBreak = ['CGST'=>0,'SGST'=>0,'IGST'=>0,'Cess'=>0];
    foreach ($lines as $l) {
        $taxBreak['CGST'] += (float)$l['cgst_amount'];
        $taxBreak['SGST'] += (float)$l['sgst_amount'];
        $taxBreak['IGST'] += (float)$l['igst_amount'];
        $taxBreak['Cess'] += (float)$l['cess_amount'];
    }
    $hasTax = array_sum($taxBreak) > 0;
    ?>
    <?php if ($hasTax): ?>
    <div class="row mb-3">
        <div class="col-md-5">
            <div class="small fw-bold text-muted mb-1">Tax Breakdown</div>
            <table class="table table-sm table-bordered small">
                <?php foreach ($taxBreak as $comp => $amt): if ($amt > 0): ?>
                <tr><td><?= $comp ?></td><td class="text-end"><?= Currency::format($amt, $companyId) ?></td></tr>
                <?php endif; endforeach; ?>
            </table>
        </div>
        <?php if (!empty($company['bank_name'])): ?>
        <div class="col-md-4">
            <div class="small fw-bold text-muted mb-1">Bank Details</div>
            <div class="small">
                <div><?= htmlspecialchars($company['bank_name'] ?? '') ?></div>
                <?php if (!empty($company['bank_account_no'])): ?>
                <div>A/C: <?= htmlspecialchars($company['bank_account_no']) ?></div>
                <?php endif; ?>
                <?php if (!empty($company['bank_ifsc'])): ?>
                <div>IFSC: <?= htmlspecialchars($company['bank_ifsc']) ?></div>
                <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>

        <!-- QR Code for UPI Payment -->
        <?php if ($qrData && $inv['invoice_type'] === 'sales'): ?>
        <div class="col-md-3 text-center">
            <div class="small fw-bold text-muted mb-1">
                <i class="fas fa-qrcode me-1"></i> Scan to Pay (UPI)
            </div>
            <div id="qrCodeDiv"></div>
            <div class="small text-muted mt-1">
                <?= Currency::format($inv['balance_due'], $companyId) ?> due
            </div>
        </div>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <!-- Narration / Terms -->
    <?php if ($inv['narration']): ?>
    <div class="mb-2"><span class="fw-bold small">Notes:</span>
        <span class="text-muted small"><?= nl2br(htmlspecialchars($inv['narration'])) ?></span>
    </div>
    <?php endif; ?>
    <?php if ($inv['terms']): ?>
    <div class="mb-3"><span class="fw-bold small">Terms & Conditions:</span>
        <div class="text-muted small"><?= nl2br(htmlspecialchars($inv['terms'])) ?></div>
    </div>
    <?php endif; ?>

    <!-- Signature -->
    <div class="row mt-5">
        <div class="col-4 text-center"><div class="border-top pt-2 small">Prepared By</div></div>
        <div class="col-4 text-center"><div class="border-top pt-2 small">Checked By</div></div>
        <div class="col-4 text-center"><div class="border-top pt-2 small">Authorized Signatory</div></div>
    </div>

  </div>
</div>

<!-- Payments History (screen only) -->
<?php if (!empty($payments)): ?>
<div class="card mt-3 no-print">
    <div class="card-header"><strong>Payment History</strong></div>
    <div class="card-body p-0">
        <table class="stmt-table">
            <thead>
                <tr>
                    <th>Date</th><th>Mode</th><th>Cheque/Ref</th>
                    <th>Bank Account</th><th class="text-end">Amount</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($payments as $pmt): ?>
            <tr>
                <td><?= date('d M Y', strtotime($pmt['payment_date'])) ?></td>
                <td><span class="badge bg-secondary"><?= ucfirst($pmt['payment_mode']) ?></span></td>
                <td><?= htmlspecialchars($pmt['cheque_no'] ?? '—') ?></td>
                <td><?= htmlspecialchars($pmt['bank_account_name'] ?? '—') ?></td>
                <td class="text-end fw-medium dr"><?= Currency::format($pmt['amount'], $companyId) ?></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="4" class="text-end fw-bold">Total Paid</td>
                    <td class="text-end fw-bold dr"><?= Currency::format($inv['paid_amount'], $companyId) ?></td>
                </tr>
            </tfoot>
        </table>
    </div>
</div>
<?php endif; ?>

<!-- Payment Modal -->
<?php if ($inv['invoice_type'] === 'sales' && in_array($inv['status'],['confirmed','partial'])): ?>
<div class="modal fade" id="paymentModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Record Payment</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-2">
                    <label class="form-label small">Payment Date</label>
                    <input type="date" id="pmtDate" class="form-control form-control-sm"
                           value="<?= date('Y-m-d') ?>">
                </div>
                <div class="mb-2">
                    <label class="form-label small">Amount <span class="text-muted">(Balance due: <?= Currency::format($inv['balance_due'], $companyId) ?>)</span></label>
                    <input type="number" id="pmtAmount" class="form-control form-control-sm"
                           value="<?= number_format($inv['balance_due'], 2, '.', '') ?>"
                           min="0.01" step="0.01">
                </div>
                <div class="mb-2">
                    <label class="form-label small">Payment Mode</label>
                    <select id="pmtMode" class="form-select form-select-sm"
                            onchange="togglePmtFields()">
                        <option value="cash">Cash</option>
                        <option value="bank">Bank Transfer</option>
                        <option value="upi">UPI</option>
                        <option value="cheque">Cheque</option>
                        <option value="neft">NEFT</option>
                        <option value="rtgs">RTGS</option>
                    </select>
                </div>
                <div id="chequeFields" style="display:none">
                    <div class="mb-2">
                        <label class="form-label small">Cheque No</label>
                        <input type="text" id="pmtChequeNo" class="form-control form-control-sm">
                    </div>
                    <div class="mb-2">
                        <label class="form-label small">Cheque Date</label>
                        <input type="date" id="pmtChequeDate" class="form-control form-control-sm"
                               value="<?= date('Y-m-d') ?>">
                    </div>
                </div>
                <div class="mb-2">
                    <label class="form-label small">Narration</label>
                    <input type="text" id="pmtNarration" class="form-control form-control-sm"
                           value="Payment for <?= htmlspecialchars($inv['voucher_no']) ?>">
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-primary btn-sm" onclick="submitPayment()">
                    <i class="fas fa-save"></i> Record
                </button>
                <button class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- QR Code Library + Script -->
<?php if ($qrData): ?>
<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
<script>
const qrDiv = document.getElementById('qrCodeDiv');
if (qrDiv) {
    new QRCode(qrDiv, {
        text: <?= json_encode($qrData) ?>,
        width: 100, height: 100,
        colorDark: '#000000', colorLight: '#ffffff',
        correctLevel: QRCode.CorrectLevel.M
    });
}
</script>
<?php endif; ?>

<script>
function togglePmtFields() {
    const mode = document.getElementById('pmtMode').value;
    document.getElementById('chequeFields').style.display = mode === 'cheque' ? 'block' : 'none';
}

function submitPayment() {
    fetch('view.php?id=<?= $id ?>', {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: new URLSearchParams({
            action:          'record_payment',
            payment_date:    document.getElementById('pmtDate').value,
            amount:          document.getElementById('pmtAmount').value,
            payment_mode:    document.getElementById('pmtMode').value,
            cheque_no:       document.getElementById('pmtChequeNo')?.value || '',
            cheque_date:     document.getElementById('pmtChequeDate')?.value || '',
            narration:       document.getElementById('pmtNarration').value,
        })
    })
    .then(r => r.json())
    .then(res => {
        showToast(res.msg, res.ok ? 'success' : 'danger');
        if (res.ok) setTimeout(() => location.reload(), 800);
    });
}

function convertAndRedirect(id, targetType) {
    if (!confirm('Convert this order?')) return;
    fetch('index.php?type=sales_order', {
        method:'POST',
        headers:{'Content-Type':'application/x-www-form-urlencoded'},
        body: new URLSearchParams({action:'convert_order', id, target_type: targetType})
    })
    .then(r => r.json())
    .then(res => {
        showToast(res.msg, res.ok ? 'success' : 'danger');
        if (res.ok && res.redirect) setTimeout(() => location.href = res.redirect, 700);
    });
}
</script>

<style>
@media print {
    .no-print     { display: none !important; }
    .card         { border: none; box-shadow: none; }
    .card-body    { padding: 0 !important; }
    #qrCodeDiv img{ display: block !important; }
    body          { font-size: 11px; }
}
</style>

<?php include BASE_PATH . 'templates/footer.php'; ?>
