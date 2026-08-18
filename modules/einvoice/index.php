<?php
/**
 * modules/einvoice/index.php
 * E-Invoicing (IRN) — Invoice Reference Number
 */
require_once '../../config/config.php';
Auth::check();
$companyId = Auth::companyId();
$pageTitle = 'E-Invoicing (IRN)';

// Handle POST (AJAX save IRN)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    try {
        $action    = $_POST['action'] ?? '';
        $invoiceId = (int)($_POST['invoice_id'] ?? 0);
        if ($action === 'record_irn' && $invoiceId) {
            $irn     = trim($_POST['irn']      ?? '');
            $ackNo   = trim($_POST['irn_ack_no']  ?? '');
            $ackDate = $_POST['ack_date'] ?? null;
            if (!$irn) throw new Exception('IRN number is required.');
            Database::execute(
                "UPDATE invoices SET irn=?, irn_ack_no=?, irn_ack_date=?, updated_at=NOW()
                 WHERE id=? AND company_id=?",
                [$irn, $ackNo ?: null, $ackDate ?: null, $invoiceId, $companyId]
            );
            echo json_encode(['ok'=>true,'msg'=>'IRN recorded successfully for invoice.']);
        } else {
            throw new Exception('Invalid action or missing invoice ID.');
        }
    } catch (Exception $e) {
        echo json_encode(['ok'=>false,'msg'=>$e->getMessage()]);
    }
    exit;
}

$search   = trim($_GET['search'] ?? '');
$status   = $_GET['status'] ?? '';
$fromDate = $_GET['from_date'] ?? date('Y-m-01');
$toDate   = $_GET['to_date']   ?? date('Y-m-d');

try {
    $invoices = Database::fetchAll(
        "SELECT i.id, i.voucher_no, i.invoice_date, i.grand_total,
                i.irn, i.irn_ack_no, i.irn_ack_date,
                p.name AS party_name, p.gstin
         FROM invoices i
         LEFT JOIN parties p ON p.id = i.party_id
         WHERE i.company_id=? AND i.invoice_type='sales'
               AND i.invoice_date BETWEEN ? AND ?
         ORDER BY i.invoice_date DESC LIMIT 200",
        [$companyId, $fromDate, $toDate]
    );
} catch (Exception $e) { $invoices = []; }

$totalIRN   = count(array_filter($invoices, fn($r) => !empty($r['irn'])));
$pendingIRN = count(array_filter($invoices, fn($r) =>  empty($r['irn'])));

include BASE_PATH . 'templates/header.php';
?>

<div class="page-header">
    <h1><i class="fas fa-file-invoice me-2"></i>E-Invoicing (IRN)</h1>
</div>

<div class="alert alert-info">
    <i class="fas fa-info-circle me-2"></i>
    <strong>E-Invoice:</strong> Applicable for B2B invoices. IRN (Invoice Reference Number) is generated from the IRP (Invoice Registration Portal).
    Businesses with turnover above the threshold must generate IRN for every B2B invoice.
</div>

<!-- Summary Cards -->
<div class="row g-3 mb-4">
    <div class="col-md-4">
        <div class="summary-card green">
            <div class="label"><i class="fas fa-check-circle me-1"></i>IRN Generated</div>
            <div class="value"><?= $totalIRN ?></div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="summary-card red">
            <div class="label"><i class="fas fa-clock me-1"></i>Pending IRN</div>
            <div class="value"><?= $pendingIRN ?></div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="summary-card blue">
            <div class="label"><i class="fas fa-file-invoice me-1"></i>Total Invoices</div>
            <div class="value"><?= count($invoices) ?></div>
        </div>
    </div>
</div>

<!-- Filters -->
<div class="card mb-3">
    <div class="card-body py-2">
        <form method="get" class="row g-2 align-items-end">
            <div class="col-md-3">
                <input type="text" name="search" class="form-control form-control-sm" placeholder="Invoice No / IRN" value="<?= htmlspecialchars($search) ?>">
            </div>
            <div class="col-md-2">
                <select name="status" class="form-select form-select-sm">
                    <option value="">All</option>
                    <option value="generated" <?= $status==='generated'?'selected':'' ?>>IRN Generated</option>
                    <option value="pending"   <?= $status==='pending'?'selected':'' ?>>Pending</option>
                    <option value="cancelled" <?= $status==='cancelled'?'selected':'' ?>>Cancelled</option>
                </select>
            </div>
            <div class="col-md-2">
                <input type="date" name="from_date" class="form-control form-control-sm" value="<?= $fromDate ?>">
            </div>
            <div class="col-md-2">
                <input type="date" name="to_date" class="form-control form-control-sm" value="<?= $toDate ?>">
            </div>
            <div class="col-md-2">
                <button class="btn btn-primary btn-sm w-100">Filter</button>
            </div>
        </form>
    </div>
</div>

<div class="card">
    <div class="table-responsive">
        <table class="stmt-table">
            <thead>
                <tr>
                    <th>#</th>
                    <th>Invoice No</th>
                    <th>Date</th>
                    <th>Customer / GSTIN</th>
                    <th class="text-end">Amount</th>
                    <th>IRN Number</th>
                    <th>ACK No</th>
                    <th>ACK Date</th>
                    <th>Status</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($invoices)): ?>
                <tr>
                    <td colspan="10" class="text-center text-muted py-4">No invoices found in this period.</td>
                </tr>
                <?php else: ?>
                <?php foreach ($invoices as $i => $inv): ?>
                <?php
                    $hasIRN = !empty($inv['irn']);
                    $sc = $hasIRN ? 'success' : 'warning text-dark';
                    $statusLabel = $hasIRN ? 'Generated' : 'Pending';
                ?>
                <tr>
                    <td class="text-muted small"><?= $i+1 ?></td>
                    <td>
                        <a href="<?= BASE_URL ?>modules/sales/invoices/view.php?id=<?= $inv['id'] ?>" class="fw-semibold text-decoration-none">
                            <?= htmlspecialchars($inv['voucher_no']) ?>
                        </a>
                    </td>
                    <td class="small"><?= date('d M Y', strtotime($inv['invoice_date'])) ?></td>
                    <td>
                        <div><?= htmlspecialchars($inv['party_name'] ?? '—') ?></div>
                        <code class="small"><?= htmlspecialchars($inv['gstin'] ?? '') ?></code>
                    </td>
                    <td class="text-end"><?= Currency::format((float)$inv['grand_total'], $companyId) ?></td>
                    <td>
                        <?php if ($hasIRN): ?>
                        <code class="small"><?= htmlspecialchars(substr($inv['irn'],0,20)) ?>...</code>
                        <?php else: ?>
                        <span class="text-muted small">—</span>
                        <?php endif; ?>
                    </td>
                    <td class="small"><?= htmlspecialchars($inv['irn_ack_no'] ?? '—') ?></td>
                    <td class="small"><?= $inv['irn_ack_date'] ? date('d M Y', strtotime($inv['irn_ack_date'])) : '—' ?></td>
                    <td><span class="badge bg-<?= $sc ?>"><?= $statusLabel ?></span></td>
                    <td>
                        <?php if (!$hasIRN && !empty($inv['gstin'])): ?>
                        <button class="btn btn-xs btn-success" onclick="updateIRN(<?= $inv['id'] ?>, '<?= htmlspecialchars($inv['voucher_no']) ?>')">
                            <i class="fas fa-link"></i> Record IRN
                        </button>
                        <?php else: ?>
                        <a href="<?= BASE_URL ?>modules/sales/invoices/view.php?id=<?= $inv['id'] ?>" class="btn btn-xs btn-outline-primary">
                            <i class="fas fa-eye"></i>
                        </a>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- IRN Update Modal -->
<div class="modal fade" id="irnModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Record IRN for Invoice</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p class="text-muted small mb-3" id="irnInvLabel"></p>
                <form id="irnForm">
                    <input type="hidden" name="action" value="record_irn">
                    <input type="hidden" name="invoice_id" id="irnInvoiceId">
                    <div class="mb-3">
                        <label class="form-label small">IRN Number <span class="text-danger">*</span></label>
                        <input type="text" name="irn" class="form-control form-control-sm"
                               placeholder="64-character IRN" required maxlength="100">
                    </div>
                    <div class="mb-3">
                        <label class="form-label small">Acknowledgement Number</label>
                        <input type="text" name="irn_ack_no" class="form-control form-control-sm">
                    </div>
                    <div class="mb-3">
                        <label class="form-label small">Acknowledgement Date</label>
                        <input type="date" name="ack_date" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>">
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-success btn-sm" onclick="saveIRN()">Save IRN</button>
            </div>
        </div>
    </div>
</div>

<script>
const irnModal = new bootstrap.Modal(document.getElementById('irnModal'));

function updateIRN(invoiceId, invoiceNo) {
    document.getElementById('irnInvoiceId').value = invoiceId;
    document.getElementById('irnInvLabel').textContent = 'Invoice: ' + invoiceNo;
    irnModal.show();
}

function saveIRN() {
    const fd = new FormData(document.getElementById('irnForm'));
    fetch('', {method:'POST', body:fd})
        .then(r=>r.json()).then(d=>{
            if (d.ok) { alert(d.msg); irnModal.hide(); location.reload(); }
            else alert('Error: ' + d.msg);
        });
}
</script>

<?php include BASE_PATH . 'templates/footer.php'; ?>