<?php
/**
 * modules/suppliers/view.php
 * Supplier Profile — full view with balance, POs, invoices, ledger
 */
require_once '../../config/config.php';
require_once 'Supplier.php';

Auth::check();
$companyId = Auth::companyId();
$id        = (int)($_GET['id'] ?? 0);
$supplier  = Supplier::find($id, $companyId);

if (!$supplier) { header('Location: index.php'); exit; }

$pageTitle = 'Supplier: '.$supplier['name'];
$balance   = Supplier::getBalance($id, $companyId);
$stats     = Supplier::getPurchaseStats($id, $companyId);

// Recent POs
$recentPOs = Database::fetchAll(
    'SELECT id, po_number, po_date, grand_total, status
     FROM purchase_orders WHERE supplier_id=? AND company_id=?
     ORDER BY po_date DESC LIMIT 10',
    [$id, $companyId]
);

// Recent invoices
$recentInvoices = Database::fetchAll(
    'SELECT id, invoice_number, invoice_date, grand_total, balance_due, status
     FROM purchase_invoices WHERE supplier_id=? AND company_id=?
     ORDER BY invoice_date DESC LIMIT 10',
    [$id, $companyId]
);

include '../../templates/header.php';
?>

<div class="page-header">
    <div>
        <a href="index.php" class="text-muted text-decoration-none small">
            <i class="fas fa-arrow-left me-1"></i>Back to Suppliers
        </a>
        <h1 class="mb-0"><?= htmlspecialchars($supplier['name']) ?></h1>
        <div class="mt-1">
            <span class="badge bg-secondary"><?= htmlspecialchars($supplier['supplier_code'] ?? '') ?></span>
            <span class="badge bg-info text-dark ms-1"><?= ucfirst($supplier['supplier_type']) ?></span>
            <?= $supplier['is_active']
                ? '<span class="badge bg-success ms-1">Active</span>'
                : '<span class="badge bg-danger ms-1">Inactive</span>' ?>
            <?= $supplier['blacklisted']
                ? '<span class="badge bg-danger ms-1">Blacklisted</span>' : '' ?>
            <?= $supplier['msme_no']
                ? '<span class="badge bg-warning text-dark ms-1">MSME</span>' : '' ?>
        </div>
    </div>
    <div class="d-flex gap-2">
        <a href="../purchase/orders/create.php?supplier_id=<?= $id ?>"
           class="btn btn-success btn-sm">
            <i class="fas fa-shopping-cart me-1"></i>New PO
        </a>
        <button class="btn btn-outline-primary btn-sm"
                onclick="window.location='index.php?edit=<?= $id ?>'">
            <i class="fas fa-edit me-1"></i>Edit
        </button>
        <button onclick="window.print()" class="btn btn-outline-secondary btn-sm">
            <i class="fas fa-print"></i>
        </button>
    </div>
</div>

<!-- Balance Cards -->
<div class="row g-3 mb-3">
    <div class="col-md-3">
        <div class="summary-card <?= $balance['balance'] > 0 ? 'red' : 'green' ?>">
            <div class="label">Outstanding Balance (AP)</div>
            <div class="value"><?= Currency::format($balance['balance'], $companyId) ?></div>
            <div class="text-muted small"><?= $balance['side'] === 'Cr' ? 'We owe them' : 'They owe us' ?></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="summary-card <?= $balance['overdue'] > 0 ? 'red' : '' ?>">
            <div class="label">Overdue Amount</div>
            <div class="value"><?= Currency::format($balance['overdue'], $companyId) ?></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="summary-card blue">
            <div class="label">Total Purchases</div>
            <div class="value"><?= Currency::format((float)$stats['total_value'], $companyId) ?></div>
            <div class="text-muted small"><?= $stats['total_orders'] ?> orders</div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="summary-card">
            <div class="label">Last Order</div>
            <div class="value" style="font-size:16px">
                <?= $stats['last_order_date']
                    ? date('d M Y', strtotime($stats['last_order_date']))
                    : 'Never' ?>
            </div>
        </div>
    </div>
</div>

<div class="row g-3">
    <!-- Left: Details -->
    <div class="col-md-4">
        <div class="card mb-3">
            <div class="card-header"><strong>Contact Information</strong></div>
            <div class="card-body p-0">
                <table class="table table-sm mb-0">
                    <?php $rows = [
                        ['Legal Name',    $supplier['legal_name']],
                        ['GSTIN',         $supplier['gstin']],
                        ['PAN',           $supplier['pan']],
                        ['Email',         $supplier['email']],
                        ['Phone',         $supplier['phone']],
                        ['Mobile',        $supplier['mobile']],
                        ['Website',       $supplier['website']],
                    ];
                    foreach ($rows as [$label, $value]):
                        if (!$value) continue; ?>
                    <tr>
                        <td class="text-muted small" style="width:40%"><?= $label ?></td>
                        <td class="small">
                            <?php if ($label === 'Email'): ?>
                            <a href="mailto:<?= htmlspecialchars($value) ?>"><?= htmlspecialchars($value) ?></a>
                            <?php elseif ($label === 'Website'): ?>
                            <a href="<?= htmlspecialchars($value) ?>" target="_blank"><?= htmlspecialchars($value) ?></a>
                            <?php else: ?>
                            <?= htmlspecialchars($value) ?>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </table>
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-header"><strong>Address</strong></div>
            <div class="card-body">
                <address class="small mb-0">
                    <?= htmlspecialchars($supplier['address_line1'] ?? '') ?>
                    <?php if ($supplier['address_line2']): ?>
                    <br><?= htmlspecialchars($supplier['address_line2']) ?>
                    <?php endif; ?>
                    <?php if ($supplier['city']): ?>
                    <br><?= htmlspecialchars($supplier['city']) ?>
                    <?php endif; ?>
                    <?= $supplier['state'] ? ', '.htmlspecialchars($supplier['state']) : '' ?>
                    <?= $supplier['pincode'] ? ' - '.htmlspecialchars($supplier['pincode']) : '' ?>
                    <br><?= htmlspecialchars($supplier['country'] ?? '') ?>
                    <?php if ($supplier['state_code']): ?>
                    <br><span class="badge bg-secondary" style="font-size:10px">
                        State Code: <?= htmlspecialchars($supplier['state_code']) ?>
                    </span>
                    <?php endif; ?>
                </address>
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-header"><strong>Financial Terms</strong></div>
            <div class="card-body p-0">
                <table class="table table-sm mb-0">
                    <tr><td class="text-muted small">Credit Days</td>
                        <td class="small"><?= $supplier['credit_days'] ?> days</td></tr>
                    <tr><td class="text-muted small">Credit Limit</td>
                        <td class="small"><?= Currency::format((float)$supplier['credit_limit'], $companyId) ?></td></tr>
                    <?php if ($supplier['payment_terms']): ?>
                    <tr><td class="text-muted small">Payment Terms</td>
                        <td class="small"><?= htmlspecialchars($supplier['payment_terms']) ?></td></tr>
                    <?php endif; ?>
                    <?php if ($supplier['tds_applicable']): ?>
                    <tr><td class="text-muted small">TDS</td>
                        <td class="small"><?= $supplier['tds_section'] ?> @ <?= $supplier['tds_rate'] ?>%</td></tr>
                    <?php endif; ?>
                    <?php if ($supplier['lead_time_days']): ?>
                    <tr><td class="text-muted small">Lead Time</td>
                        <td class="small"><?= $supplier['lead_time_days'] ?> days</td></tr>
                    <?php endif; ?>
                </table>
            </div>
        </div>

        <?php if ($supplier['bank_account_no']): ?>
        <div class="card">
            <div class="card-header"><strong>Bank Details</strong></div>
            <div class="card-body p-0">
                <table class="table table-sm mb-0">
                    <tr><td class="text-muted small">Bank</td>
                        <td class="small"><?= htmlspecialchars($supplier['bank_name'] ?? '') ?></td></tr>
                    <tr><td class="text-muted small">Account No</td>
                        <td class="small"><code><?= htmlspecialchars($supplier['bank_account_no']) ?></code></td></tr>
                    <tr><td class="text-muted small">IFSC</td>
                        <td class="small"><?= htmlspecialchars($supplier['bank_ifsc'] ?? '') ?></td></tr>
                    <tr><td class="text-muted small">Branch</td>
                        <td class="small"><?= htmlspecialchars($supplier['bank_branch'] ?? '') ?></td></tr>
                </table>
            </div>
        </div>
        <?php endif; ?>
    </div>

    <!-- Right: POs + Invoices -->
    <div class="col-md-8">

        <!-- Recent Purchase Orders -->
        <div class="card mb-3">
            <div class="card-header d-flex justify-content-between">
                <strong>Recent Purchase Orders</strong>
                <a href="../purchase/orders/index.php?supplier_id=<?= $id ?>"
                   class="btn btn-xs btn-outline-primary">View All</a>
            </div>
            <div class="table-responsive">
                <table class="table table-sm table-hover mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>PO Number</th>
                            <th>Date</th>
                            <th class="text-end">Amount</th>
                            <th class="text-center">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($recentPOs)): ?>
                        <tr><td colspan="4" class="text-center text-muted py-3">No POs yet.</td></tr>
                        <?php else: ?>
                        <?php foreach ($recentPOs as $po): ?>
                        <tr>
                            <td>
                                <a href="../purchase/orders/view.php?id=<?= $po['id'] ?>"
                                   class="fw-semibold text-decoration-none">
                                    <?= htmlspecialchars($po['po_number']) ?>
                                </a>
                            </td>
                            <td><?= date('d M Y', strtotime($po['po_date'])) ?></td>
                            <td class="text-end"><?= Currency::format((float)$po['grand_total'], $companyId) ?></td>
                            <td class="text-center">
                                <span class="badge bg-<?= match($po['status']){
                                    'received'=>'success','sent'=>'info text-dark',
                                    'draft'=>'warning text-dark','cancelled'=>'danger',default=>'secondary'
                                } ?>">
                                    <?= ucfirst($po['status']) ?>
                                </span>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Recent Invoices -->
        <div class="card mb-3">
            <div class="card-header d-flex justify-content-between">
                <strong>Recent Invoices (Bills)</strong>
                <a href="../purchase/invoices/index.php?supplier_id=<?= $id ?>"
                   class="btn btn-xs btn-outline-primary">View All</a>
            </div>
            <div class="table-responsive">
                <table class="table table-sm table-hover mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Invoice No</th>
                            <th>Date</th>
                            <th class="text-end">Total</th>
                            <th class="text-end">Balance</th>
                            <th class="text-center">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($recentInvoices)): ?>
                        <tr><td colspan="5" class="text-center text-muted py-3">No invoices yet.</td></tr>
                        <?php else: ?>
                        <?php foreach ($recentInvoices as $inv): ?>
                        <tr>
                            <td>
                                <a href="../purchase/invoices/view.php?id=<?= $inv['id'] ?>"
                                   class="fw-semibold text-decoration-none">
                                    <?= htmlspecialchars($inv['invoice_number']) ?>
                                </a>
                            </td>
                            <td><?= date('d M Y', strtotime($inv['invoice_date'])) ?></td>
                            <td class="text-end"><?= Currency::format((float)$inv['grand_total'], $companyId) ?></td>
                            <td class="text-end <?= (float)$inv['balance_due'] > 0 ? 'text-danger fw-semibold' : '' ?>">
                                <?= Currency::format((float)$inv['balance_due'], $companyId) ?>
                            </td>
                            <td class="text-center">
                                <span class="badge bg-<?= match($inv['status']){
                                    'paid'=>'success','posted'=>'primary',
                                    'partial'=>'info text-dark','draft'=>'warning text-dark',
                                    'cancelled'=>'danger',default=>'secondary'
                                } ?>">
                                    <?= ucfirst($inv['status']) ?>
                                </span>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <?php if ($supplier['notes']): ?>
        <div class="card">
            <div class="card-header"><strong>Notes</strong></div>
            <div class="card-body">
                <p class="mb-0 text-muted"><?= nl2br(htmlspecialchars($supplier['notes'])) ?></p>
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>

<style>
@media print {
    .no-print, .page-header .d-flex { display: none !important; }
}
</style>
<?php include '../../templates/footer.php'; ?>
