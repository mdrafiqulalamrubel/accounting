<?php
/**
 * modules/gst/ewaybill.php
 * E-Way Bill Management
 */
require_once '../../config/config.php';
Auth::check();
$companyId = Auth::companyId();
$pageTitle = 'E-Way Bill';

// Filters
$search   = trim($_GET['search'] ?? '');
$status   = $_GET['status'] ?? '';
$fromDate = $_GET['from_date'] ?? date('Y-m-01');
$toDate   = $_GET['to_date']   ?? date('Y-m-d');

$where  = ['ewb.company_id = ?'];
$params = [$companyId];
if ($search) { $where[] = '(ewb.ewb_no LIKE ? OR ewb.invoice_no LIKE ?)'; $s = '%'.$search.'%'; $params = array_merge($params, [$s,$s]); }
if ($status) { $where[] = 'ewb.status = ?'; $params[] = $status; }
if ($fromDate) { $where[] = 'ewb.generated_date >= ?'; $params[] = $fromDate; }
if ($toDate)   { $where[] = 'ewb.generated_date <= ?'; $params[] = $toDate; }

$whereStr = implode(' AND ', $where);

try {
    $ewaybills = Database::fetchAll(
        "SELECT ewb.*, p.name AS party_name
         FROM eway_bills ewb
         LEFT JOIN parties p ON p.id = ewb.party_id
         WHERE {$whereStr} ORDER BY ewb.generated_date DESC LIMIT 100",
        $params
    );
} catch (Exception $e) { $ewaybills = []; }

include BASE_PATH . 'templates/header.php';
?>

<div class="page-header">
    <h1><i class="fas fa-truck me-2"></i>E-Way Bill</h1>
    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#ewbModal">
        <i class="fas fa-plus me-1"></i>Generate E-Way Bill
    </button>
</div>

<div class="alert alert-info">
    <i class="fas fa-info-circle me-2"></i>
    <strong>Important:</strong> E-Way Bills are required for goods movement with value over ₹50,000.
    EWB number must be generated from the GST Portal and recorded here.
</div>

<!-- Filters -->
<div class="card mb-3">
    <div class="card-body py-2">
        <form method="get" class="row g-2 align-items-end">
            <div class="col-md-3">
                <input type="text" name="search" class="form-control form-control-sm" placeholder="EWB No / Invoice No" value="<?= htmlspecialchars($search) ?>">
            </div>
            <div class="col-md-2">
                <select name="status" class="form-select form-select-sm">
                    <option value="">All Status</option>
                    <option value="active" <?= $status==='active'?'selected':'' ?>>Active</option>
                    <option value="cancelled" <?= $status==='cancelled'?'selected':'' ?>>Cancelled</option>
                    <option value="expired" <?= $status==='expired'?'selected':'' ?>>Expired</option>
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
                    <th>E-Way Bill No</th>
                    <th>Invoice No</th>
                    <th>Date</th>
                    <th>Party</th>
                    <th>From → To</th>
                    <th>Transport Mode</th>
                    <th>Valid Until</th>
                    <th class="text-end">Value</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($ewaybills)): ?>
                <tr>
                    <td colspan="10" class="text-center text-muted py-5">
                        <i class="fas fa-truck fa-2x mb-2 d-block text-muted"></i>
                        No E-Way Bills found.
                        <button class="btn btn-sm btn-outline-primary mt-2" data-bs-toggle="modal" data-bs-target="#ewbModal">
                            Generate First E-Way Bill
                        </button>
                    </td>
                </tr>
                <?php else: ?>
                <?php foreach ($ewaybills as $i => $ewb): ?>
                <?php
                    $validUntil = $ewb['valid_until'] ?? null;
                    $isExpired  = $validUntil && $validUntil < date('Y-m-d');
                    $sc = $ewb['status'] === 'active' ? ($isExpired ? 'warning' : 'success') : 'secondary';
                ?>
                <tr>
                    <td class="text-muted small"><?= $i+1 ?></td>
                    <td><strong><?= htmlspecialchars($ewb['ewb_no'] ?? '—') ?></strong></td>
                    <td><?= htmlspecialchars($ewb['invoice_no'] ?? '—') ?></td>
                    <td class="small"><?= date('d M Y', strtotime($ewb['generated_date'])) ?></td>
                    <td><?= htmlspecialchars($ewb['party_name'] ?? '—') ?></td>
                    <td class="small"><?= htmlspecialchars($ewb['from_place'] ?? '—') ?> → <?= htmlspecialchars($ewb['to_place'] ?? '—') ?></td>
                    <td><?= htmlspecialchars($ewb['transport_mode'] ?? '—') ?></td>
                    <td class="small <?= $isExpired?'text-danger fw-bold':'' ?>">
                        <?= $validUntil ? date('d M Y', strtotime($validUntil)) : '—' ?>
                        <?= $isExpired ? ' (Expired)' : '' ?>
                    </td>
                    <td class="text-end"><?= Currency::format((float)($ewb['total_value']??0), $companyId) ?></td>
                    <td><span class="badge bg-<?= $sc ?>"><?= $isExpired ? 'Expired' : ucfirst($ewb['status']) ?></span></td>
                </tr>
                <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Generate EWB Modal -->
<div class="modal fade" id="ewbModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Record E-Way Bill</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-warning py-2 small">
                    Generate the E-Way Bill from the GST Portal first, then record the EWB number here.
                </div>
                <form id="ewbForm">
                    <input type="hidden" name="action" value="save_ewb">
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label small">EWB Number <span class="text-danger">*</span></label>
                            <input type="text" name="ewb_no" class="form-control form-control-sm" placeholder="12-digit EWB number" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small">Invoice Number <span class="text-danger">*</span></label>
                            <input type="text" name="invoice_no" class="form-control form-control-sm" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small">Generated Date</label>
                            <input type="date" name="generated_date" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small">From (Place)</label>
                            <input type="text" name="from_place" class="form-control form-control-sm" placeholder="City, State">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small">To (Place)</label>
                            <input type="text" name="to_place" class="form-control form-control-sm" placeholder="City, State">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small">Transport Mode</label>
                            <select name="transport_mode" class="form-select form-select-sm">
                                <option value="Road">Road</option>
                                <option value="Rail">Rail</option>
                                <option value="Air">Air</option>
                                <option value="Ship">Ship</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small">Valid Until</label>
                            <input type="date" name="valid_until" class="form-control form-control-sm">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small">Vehicle Number</label>
                            <input type="text" name="vehicle_no" class="form-control form-control-sm" placeholder="KA01AB1234">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small">Total Value</label>
                            <input type="number" name="total_value" class="form-control form-control-sm" step="0.01">
                        </div>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary btn-sm" onclick="saveEWB()">Save E-Way Bill</button>
            </div>
        </div>
    </div>
</div>

<script>
function saveEWB() {
    const fd = new FormData(document.getElementById('ewbForm'));
    fetch('', {method:'POST', body:fd})
        .then(r=>r.json()).then(d=>{
            if (d.ok) { alert(d.msg); bootstrap.Modal.getInstance(document.getElementById('ewbModal')).hide(); location.reload(); }
            else alert('Error: ' + d.msg);
        });
}
</script>

<?php include BASE_PATH . 'templates/footer.php'; ?>
