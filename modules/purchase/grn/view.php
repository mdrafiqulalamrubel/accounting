<?php
require_once '../../../config/config.php';

Auth::check();
$companyId = Auth::companyId();
$id = (int)($_GET['id'] ?? 0);

// Fetch GRN with supplier info and PO number if linked
$grn = Database::fetchOne(
    "SELECT gr.*,
            p.name        AS supplier_name,
            p.phone       AS supplier_phone,
            p.email       AS supplier_email,
            p.mobile      AS supplier_mobile,
            p.gstin       AS supplier_gstin,
            CONCAT_WS(', ', NULLIF(p.address_line1,''), NULLIF(p.city,''), NULLIF(p.state,'')) AS supplier_address,
            po.po_number  AS po_number
     FROM goods_receipts gr
     LEFT JOIN parties p          ON p.id  = gr.supplier_id
     LEFT JOIN purchase_orders po ON po.id = gr.po_id
     WHERE gr.id = ? AND gr.company_id = ?",
    [$id, $companyId]
);

if (!$grn) {
    header('Location: index.php');
    exit;
}

// Fetch line items with item name, code, and unit
$items = Database::fetchAll(
    "SELECT gri.*,
            i.name AS item_name,
            i.code AS item_code,
            u.name AS unit_name
     FROM goods_receipt_items gri
     LEFT JOIN items i ON i.id = gri.item_id
     LEFT JOIN units u ON u.id = gri.unit_id
     WHERE gri.grn_id = ?
     ORDER BY gri.line_order, gri.id",
    [$id]
);

$pageTitle = 'GRN — ' . $grn['grn_number'];

// Status badge colour map
$statusColors = [
    'draft'            => 'secondary',
    'received'         => 'primary',
    'quality_check'    => 'warning',
    'accepted'         => 'success',
    'partial_accepted' => 'info',
    'rejected'         => 'danger',
    'billed'           => 'dark',
];

include '../../../templates/header.php';
?>

<style>
@media print {
    .page-header, .no-print { display: none !important; }
    .card { border: none !important; box-shadow: none !important; }
}
.grn-header-card { background: linear-gradient(135deg,#1e3a5f,#2563EB); color:#fff; border-radius: 12px; padding: 20px 24px; margin-bottom: 20px; }
.grn-header-card h2 { font-size: 1.3rem; font-weight: 700; margin: 0; }
.grn-header-card .badge { font-size: 0.8rem; }
.detail-label { font-size: 11px; text-transform: uppercase; letter-spacing: .5px; color: #6B7280; font-weight: 600; }
.detail-value { font-size: 14px; font-weight: 600; color: #111827; }
.qty-col { font-family: monospace; }
</style>

<div class="page-header no-print">
    <h1><i class="fas fa-boxes me-2 text-success"></i>Goods Receipt Note</h1>
    <div class="d-flex gap-2">
        <button class="btn btn-outline-primary btn-sm" onclick="window.print()">
            <i class="fas fa-print me-1"></i>Print
        </button>
        <a href="index.php" class="btn btn-secondary btn-sm">
            <i class="fas fa-arrow-left me-1"></i>Back
        </a>
    </div>
</div>

<!-- GRN Header Banner -->
<div class="grn-header-card">
    <div class="d-flex justify-content-between align-items-start flex-wrap gap-2">
        <div>
            <div class="small opacity-75 mb-1">Goods Receipt Note</div>
            <h2><?= htmlspecialchars($grn['grn_number']) ?></h2>
            <div class="mt-2">
                <span class="badge bg-<?= $statusColors[$grn['status'] ?? 'draft'] ?? 'secondary' ?> me-2">
                    <?= ucwords(str_replace('_', ' ', $grn['status'] ?? 'Draft')) ?>
                </span>
                <span class="opacity-75 small">
                    <i class="fas fa-calendar-alt me-1"></i>
                    <?= date('d M Y', strtotime($grn['grn_date'])) ?>
                </span>
            </div>
        </div>
        <div class="text-end">
            <div class="small opacity-75">Grand Total</div>
            <div style="font-size:1.8rem;font-weight:700">
                <?= number_format((float)$grn['grand_total'], 2) ?>
            </div>
        </div>
    </div>
</div>

<div class="row g-3 mb-3">
    <!-- Supplier Info -->
    <div class="col-md-6">
        <div class="card h-100">
            <div class="card-header py-2 fw-semibold bg-light">
                <i class="fas fa-truck me-2 text-primary"></i>Supplier Details
            </div>
            <div class="card-body">
                <div class="fw-bold fs-6 mb-1"><?= htmlspecialchars($grn['supplier_name'] ?? '—') ?></div>
                <?php if ($grn['supplier_gstin']): ?>
                <div class="small text-muted mb-1"><strong>GSTIN:</strong> <?= htmlspecialchars($grn['supplier_gstin']) ?></div>
                <?php endif; ?>
                <?php if ($grn['supplier_address']): ?>
                <div class="small text-muted mb-1"><i class="fas fa-map-marker-alt me-1"></i><?= htmlspecialchars($grn['supplier_address']) ?></div>
                <?php endif; ?>
                <?php if ($grn['supplier_phone'] || $grn['supplier_mobile']): ?>
                <div class="small text-muted mb-1">
                    <i class="fas fa-phone me-1"></i><?= htmlspecialchars($grn['supplier_phone'] ?: $grn['supplier_mobile']) ?>
                </div>
                <?php endif; ?>
                <?php if ($grn['supplier_email']): ?>
                <div class="small text-muted">
                    <i class="fas fa-envelope me-1"></i><?= htmlspecialchars($grn['supplier_email']) ?>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- GRN Info -->
    <div class="col-md-6">
        <div class="card h-100">
            <div class="card-header py-2 fw-semibold bg-light">
                <i class="fas fa-file-alt me-2 text-success"></i>GRN Details
            </div>
            <div class="card-body">
                <div class="row g-2">
                    <div class="col-6">
                        <div class="detail-label">GRN Number</div>
                        <div class="detail-value"><?= htmlspecialchars($grn['grn_number']) ?></div>
                    </div>
                    <div class="col-6">
                        <div class="detail-label">GRN Date</div>
                        <div class="detail-value"><?= date('d M Y', strtotime($grn['grn_date'])) ?></div>
                    </div>
                    <div class="col-6">
                        <div class="detail-label">PO Reference</div>
                        <div class="detail-value"><?= htmlspecialchars($grn['po_number'] ?? '—') ?></div>
                    </div>
                    <div class="col-6">
                        <div class="detail-label">Status</div>
                        <div class="detail-value">
                            <span class="badge bg-<?= $statusColors[$grn['status'] ?? 'draft'] ?? 'secondary' ?>">
                                <?= ucwords(str_replace('_', ' ', $grn['status'] ?? 'Draft')) ?>
                            </span>
                        </div>
                    </div>
                    <?php if ($grn['supplier_dc_no']): ?>
                    <div class="col-6">
                        <div class="detail-label">Supplier DC No</div>
                        <div class="detail-value"><?= htmlspecialchars($grn['supplier_dc_no']) ?></div>
                    </div>
                    <?php endif; ?>
                    <?php if ($grn['vehicle_no']): ?>
                    <div class="col-6">
                        <div class="detail-label">Vehicle No</div>
                        <div class="detail-value"><?= htmlspecialchars($grn['vehicle_no']) ?></div>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Items Table -->
<div class="card mb-3">
    <div class="card-header py-2 fw-semibold bg-light">
        <i class="fas fa-list me-2 text-primary"></i>
        Items Received
        <span class="badge bg-primary ms-2"><?= count($items) ?> line<?= count($items) !== 1 ? 's' : '' ?></span>
    </div>
    <div class="table-responsive">
        <table class="table table-bordered table-hover mb-0" style="font-size:13px">
            <thead class="table-dark">
                <tr>
                    <th style="width:40px">#</th>
                    <th>Item</th>
                    <th class="text-center" style="width:60px">Unit</th>
                    <th class="text-end" style="width:90px">Received</th>
                    <th class="text-end" style="width:90px">Accepted</th>
                    <th class="text-end" style="width:90px">Rejected</th>
                    <th class="text-end" style="width:110px">Rate</th>
                    <th class="text-end" style="width:120px">Amount</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($items)): ?>
                <tr>
                    <td colspan="8" class="text-center py-4 text-muted">
                        <i class="fas fa-inbox fa-2x d-block mb-2 opacity-25"></i>
                        No items found for this GRN.
                    </td>
                </tr>
                <?php else: ?>
                <?php $rowNum = 0; ?>
                <?php foreach ($items as $item): $rowNum++; ?>
                <tr class="<?= ($item['qty_rejected'] ?? 0) > 0 ? 'table-warning' : '' ?>">
                    <td class="text-muted text-center"><?= $rowNum ?></td>
                    <td>
                        <div class="fw-semibold"><?= htmlspecialchars($item['item_name'] ?? $item['description'] ?? '—') ?></div>
                        <?php if ($item['item_code']): ?>
                        <small class="text-muted"><code><?= htmlspecialchars($item['item_code']) ?></code></small>
                        <?php endif; ?>
                        <?php if ($item['description'] && $item['description'] !== $item['item_name']): ?>
                        <small class="text-muted d-block"><?= htmlspecialchars($item['description']) ?></small>
                        <?php endif; ?>
                        <?php if ($item['batch_no']): ?>
                        <small class="badge bg-light text-dark border">Batch: <?= htmlspecialchars($item['batch_no']) ?></small>
                        <?php endif; ?>
                    </td>
                    <td class="text-center text-muted small"><?= htmlspecialchars($item['unit_name'] ?? '—') ?></td>
                    <td class="text-end qty-col"><?= number_format((float)($item['qty_received'] ?? 0), 2) ?></td>
                    <td class="text-end qty-col text-success fw-semibold"><?= number_format((float)($item['qty_accepted'] ?? 0), 2) ?></td>
                    <td class="text-end qty-col <?= ($item['qty_rejected'] ?? 0) > 0 ? 'text-danger fw-semibold' : 'text-muted' ?>">
                        <?= number_format((float)($item['qty_rejected'] ?? 0), 2) ?>
                        <?php if (($item['qty_rejected'] ?? 0) > 0 && $item['reject_reason']): ?>
                        <div><small class="text-danger"><?= htmlspecialchars($item['reject_reason']) ?></small></div>
                        <?php endif; ?>
                    </td>
                    <td class="text-end"><?= number_format((float)($item['rate'] ?? 0), 2) ?></td>
                    <td class="text-end fw-semibold"><?= number_format((float)($item['total_amount'] ?? 0), 2) ?></td>
                </tr>
                <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
            <tfoot class="table-light">
                <?php if ($grn['subtotal'] && $grn['subtotal'] != $grn['grand_total']): ?>
                <tr>
                    <td colspan="7" class="text-end fw-semibold">Subtotal</td>
                    <td class="text-end"><?= number_format((float)$grn['subtotal'], 2) ?></td>
                </tr>
                <?php if (($grn['cgst_amount'] ?? 0) > 0): ?>
                <tr>
                    <td colspan="7" class="text-end text-muted small">CGST</td>
                    <td class="text-end text-muted small"><?= number_format((float)$grn['cgst_amount'], 2) ?></td>
                </tr>
                <tr>
                    <td colspan="7" class="text-end text-muted small">SGST</td>
                    <td class="text-end text-muted small"><?= number_format((float)$grn['sgst_amount'], 2) ?></td>
                </tr>
                <?php endif; ?>
                <?php endif; ?>
                <tr>
                    <td colspan="7" class="text-end fw-bold fs-6">Grand Total</td>
                    <td class="text-end fw-bold fs-6 text-primary"><?= number_format((float)$grn['grand_total'], 2) ?></td>
                </tr>
            </tfoot>
        </table>
    </div>
</div>

<!-- Narration & Summary Row -->
<div class="row g-3">
    <?php if ($grn['narration']): ?>
    <div class="col-md-8">
        <div class="card">
            <div class="card-header py-2 bg-light fw-semibold">
                <i class="fas fa-comment-alt me-2 text-muted"></i>Narration
            </div>
            <div class="card-body text-muted">
                <?= nl2br(htmlspecialchars($grn['narration'])) ?>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- Quick Summary -->
    <div class="col-md-<?= $grn['narration'] ? '4' : '12' ?>">
        <div class="card">
            <div class="card-header py-2 bg-light fw-semibold">
                <i class="fas fa-chart-pie me-2 text-primary"></i>Receipt Summary
            </div>
            <div class="card-body p-2">
                <?php
                $totalReceived = array_sum(array_column($items, 'qty_received'));
                $totalAccepted = array_sum(array_column($items, 'qty_accepted'));
                $totalRejected = array_sum(array_column($items, 'qty_rejected'));
                ?>
                <div class="d-flex justify-content-between py-1 border-bottom">
                    <span class="text-muted small">Total Lines</span>
                    <span class="fw-semibold"><?= count($items) ?></span>
                </div>
                <div class="d-flex justify-content-between py-1 border-bottom">
                    <span class="text-muted small">Total Qty Received</span>
                    <span class="fw-semibold"><?= number_format($totalReceived, 2) ?></span>
                </div>
                <div class="d-flex justify-content-between py-1 border-bottom">
                    <span class="text-muted small">Total Qty Accepted</span>
                    <span class="fw-semibold text-success"><?= number_format($totalAccepted, 2) ?></span>
                </div>
                <?php if ($totalRejected > 0): ?>
                <div class="d-flex justify-content-between py-1 border-bottom">
                    <span class="text-muted small">Total Qty Rejected</span>
                    <span class="fw-semibold text-danger"><?= number_format($totalRejected, 2) ?></span>
                </div>
                <?php endif; ?>
                <div class="d-flex justify-content-between py-1">
                    <span class="text-muted small">Grand Total</span>
                    <span class="fw-bold text-primary"><?= number_format((float)$grn['grand_total'], 2) ?></span>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include '../../../templates/footer.php'; ?>