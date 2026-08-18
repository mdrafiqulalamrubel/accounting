<?php
/**
 * modules/credit_notes/view.php
 * View / Print Credit Note
 */
require_once '../../config/config.php';
require_once '../sales/CreditNote.php';

Auth::check();
$companyId = Auth::companyId();
$id   = (int)($_GET['id'] ?? 0);
$note = CreditNote::find($id, $companyId);
if (!$note) { header('Location: index.php'); exit; }

$lines   = CreditNote::getItems($id);
$company = Company::getCurrent();
$pageTitle = 'Credit Note: ' . $note['voucher_no'];

// Handle actions via POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'confirm') {
            CreditNote::confirm($id, $companyId);
            echo json_encode(['ok'=>true,'msg'=>'Credit Note confirmed.']);
        } elseif ($action === 'cancel') {
            CreditNote::cancel($id, $companyId);
            echo json_encode(['ok'=>true,'msg'=>'Credit Note cancelled.']);
        } else {
            throw new Exception('Unknown action.');
        }
    } catch (Exception $e) {
        echo json_encode(['ok'=>false,'msg'=>$e->getMessage()]);
    }
    exit;
}

$statusColors = ['draft'=>'warning text-dark', 'confirmed'=>'success', 'cancelled'=>'secondary'];
$sc = $statusColors[$note['status']] ?? 'secondary';

include BASE_PATH . 'templates/header.php';
?>

<div class="page-header no-print">
    <h1><i class="fas fa-file-circle-minus text-danger me-2"></i><?= htmlspecialchars($note['voucher_no']) ?></h1>
    <div class="d-flex gap-2">
        <a href="index.php" class="btn btn-outline-secondary btn-sm"><i class="fas fa-arrow-left me-1"></i>Back</a>
        <?php if ($note['status'] === 'draft'): ?>
        <button class="btn btn-success btn-sm" onclick="doAction('confirm')">
            <i class="fas fa-check-double me-1"></i>Confirm
        </button>
        <button class="btn btn-outline-danger btn-sm" onclick="doAction('cancel')">
            <i class="fas fa-ban me-1"></i>Cancel
        </button>
        <?php endif; ?>
        <button class="btn btn-outline-secondary btn-sm" onclick="window.print()">
            <i class="fas fa-print me-1"></i>Print
        </button>
        <a href="create.php" class="btn btn-danger btn-sm">
            <i class="fas fa-plus me-1"></i>New CN
        </a>
    </div>
</div>

<!-- Printable Credit Note -->
<div class="card" id="printArea">
    <div class="card-body p-4">

        <!-- Company Header -->
        <div class="text-center border-bottom pb-3 mb-3">
            <h4 class="mb-0 fw-bold"><?= htmlspecialchars($company['name']) ?></h4>
            <?php if ($company['address'] ?? ''): ?>
            <div class="text-muted small"><?= htmlspecialchars($company['address']) ?></div>
            <?php endif; ?>
            <?php if ($company['gstin'] ?? ''): ?>
            <div class="small"><strong>GSTIN:</strong> <?= htmlspecialchars($company['gstin']) ?></div>
            <?php endif; ?>
        </div>

        <!-- Title -->
        <div class="text-center mb-3">
            <h5 class="text-danger fw-bold mb-0">CREDIT NOTE</h5>
            <div class="text-muted small">Original Invoice Credit / Return</div>
        </div>

        <!-- Meta Row -->
        <div class="row mb-3">
            <div class="col-md-6">
                <table class="table table-sm table-borderless mb-0 small">
                    <tr><th style="width:130px">CN Number</th><td class="fw-bold text-danger"><?= htmlspecialchars($note['voucher_no']) ?></td></tr>
                    <tr><th>Date</th><td><?= date('d M Y', strtotime($note['cn_date'])) ?></td></tr>
                    <tr><th>Status</th><td><span class="badge bg-<?= $sc ?>"><?= ucfirst($note['status']) ?></span></td></tr>
                    <?php if (!empty($note['ref_voucher_no'])): ?>
                    <tr><th>Against Invoice</th><td><?= htmlspecialchars($note['ref_voucher_no']) ?></td></tr>
                    <?php endif; ?>
                    <tr><th>Reason</th><td><?= htmlspecialchars($note['reason'] ?? '—') ?></td></tr>
                </table>
            </div>
            <div class="col-md-6">
                <div class="border rounded p-3">
                    <div class="text-muted small">Credit To:</div>
                    <div class="fw-bold fs-6"><?= htmlspecialchars($note['party_name'] ?? '—') ?></div>
                    <?php if (!empty($note['party_phone'])): ?>
                    <div class="small text-muted"><i class="fas fa-phone me-1"></i><?= htmlspecialchars($note['party_phone']) ?></div>
                    <?php endif; ?>
                    <?php if (!empty($note['party_gstin'])): ?>
                    <div class="small text-muted">GSTIN: <?= htmlspecialchars($note['party_gstin']) ?></div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Line Items -->
        <table class="stmt-table mb-3">
            <thead>
                <tr>
                    <th>#</th>
                    <th>Item / Description</th>
                    <th>Unit</th>
                    <th class="text-end">Qty</th>
                    <th class="text-end">Rate</th>
                    <th class="text-end">Disc%</th>
                    <th class="text-end">Taxable</th>
                    <th class="text-end">Tax</th>
                    <th class="text-end">Total</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($lines as $i => $line): ?>
                <tr>
                    <td class="text-muted small"><?= $i+1 ?></td>
                    <td>
                        <div class="fw-semibold"><?= htmlspecialchars($line['item_name'] ?? '—') ?></div>
                        <?php if ($line['description']): ?>
                        <div class="text-muted small"><?= htmlspecialchars($line['description']) ?></div>
                        <?php endif; ?>
                    </td>
                    <td><?= htmlspecialchars($line['unit_symbol'] ?? '—') ?></td>
                    <td class="text-end"><?= number_format((float)$line['qty'],3) ?></td>
                    <td class="text-end"><?= Currency::format((float)$line['rate'], $companyId) ?></td>
                    <td class="text-end"><?= $line['discount_pct'] > 0 ? $line['discount_pct'].'%' : '—' ?></td>
                    <td class="text-end"><?= Currency::format((float)$line['taxable_amount'], $companyId) ?></td>
                    <td class="text-end text-muted small"><?= Currency::format((float)$line['tax_amount'], $companyId) ?></td>
                    <td class="text-end fw-semibold"><?= Currency::format((float)$line['total_amount'], $companyId) ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
            <tfoot>
                <tr class="table-light">
                    <td colspan="6" class="text-end">Subtotal</td>
                    <td class="text-end"><?= Currency::format((float)$note['subtotal'], $companyId) ?></td>
                    <td class="text-end"><?= Currency::format((float)$note['total_tax'], $companyId) ?></td>
                    <td class="text-end fw-semibold"><?= Currency::format((float)$note['subtotal']+(float)$note['total_tax'], $companyId) ?></td>
                </tr>
                <?php if ((float)$note['discount_amount'] > 0): ?>
                <tr>
                    <td colspan="8" class="text-end text-muted">Discount</td>
                    <td class="text-end text-muted">- <?= Currency::format((float)$note['discount_amount'], $companyId) ?></td>
                </tr>
                <?php endif; ?>
                <tr class="table-dark">
                    <td colspan="8" class="text-end fw-bold">GRAND TOTAL (Credit)</td>
                    <td class="text-end fw-bold fs-5 text-danger"><?= Currency::format((float)$note['grand_total'], $companyId) ?></td>
                </tr>
            </tfoot>
        </table>

        <!-- Narration -->
        <?php if ($note['narration']): ?>
        <div class="alert alert-light py-2 small mb-3">
            <strong>Note:</strong> <?= nl2br(htmlspecialchars($note['narration'])) ?>
        </div>
        <?php endif; ?>

        <!-- Journal Entry link -->
        <?php if ($note['journal_entry_id']): ?>
        <div class="no-print">
            <a href="<?= BASE_URL ?>modules/journal/view.php?id=<?= $note['journal_entry_id'] ?>"
               class="btn btn-outline-info btn-sm">
                <i class="fas fa-book me-1"></i>View Journal Entry
            </a>
        </div>
        <?php endif; ?>

        <!-- Signature -->
        <div class="row mt-5 pt-4">
            <div class="col-6 text-center border-top pt-2">
                <div class="small text-muted">Customer Acknowledgement</div>
            </div>
            <div class="col-6 text-center border-top pt-2">
                <div class="small text-muted">Authorised Signatory</div>
                <div class="fw-semibold mt-1"><?= htmlspecialchars($company['name']) ?></div>
            </div>
        </div>

    </div>
</div>

<script>
function doAction(action) {
    const msgs = {confirm:'Confirm this credit note?', cancel:'Cancel this credit note? This cannot be undone.'};
    if (!confirm(msgs[action])) return;
    fetch('', {
        method:'POST',
        headers:{'Content-Type':'application/x-www-form-urlencoded'},
        body:'action='+action+'&id=<?= $id ?>'
    })
    .then(r=>r.json())
    .then(d=>{
        if (d.ok) location.reload();
        else alert('Error: ' + d.msg);
    });
}
</script>

<?php include BASE_PATH . 'templates/footer.php'; ?>
