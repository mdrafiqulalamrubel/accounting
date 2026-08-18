<?php
/**
 * modules/customers/statement.php — Customer Account Statement
 */
require_once '../../config/config.php';
require_once 'Customer.php';

Auth::check();
$companyId = Auth::companyId();

$id       = (int)($_GET['id'] ?? 0);
$customer = Customer::find($id, $companyId);
if (!$customer) { header('Location: index.php'); exit; }

$fromDate  = $_GET['from_date'] ?? date('Y-m-01');
$toDate    = $_GET['to_date']   ?? date('Y-m-t');
$stmt      = Customer::getStatement($id, $companyId, $fromDate, $toDate);
$company   = Company::getCurrent();
$pageTitle = 'Statement — ' . $customer['name'];

include '../../templates/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3 no-print">
    <div class="d-flex align-items-center gap-2">
        <a href="index.php" class="btn btn-outline-secondary btn-sm">
            <i class="fas fa-arrow-left"></i> Back
        </a>
        <h5 class="mb-0"><?= htmlspecialchars($customer['name']) ?></h5>
    </div>
    <div class="d-flex gap-2">
        <button class="btn btn-outline-primary btn-sm" onclick="window.print()">
            <i class="fas fa-print"></i> Print
        </button>
    </div>
</div>

<!-- Date Filter -->
<div class="card mb-3 no-print">
    <div class="card-body py-2">
        <form method="GET" class="row g-2 align-items-end">
            <input type="hidden" name="id" value="<?= $id ?>">
            <div class="col-md-2">
                <label class="form-label small mb-1">From Date</label>
                <input type="date" name="from_date" class="form-control form-control-sm"
                       value="<?= $fromDate ?>">
            </div>
            <div class="col-md-2">
                <label class="form-label small mb-1">To Date</label>
                <input type="date" name="to_date" class="form-control form-control-sm"
                       value="<?= $toDate ?>">
            </div>
            <div class="col-auto">
                <button type="submit" class="btn btn-sm btn-primary">
                    <i class="fas fa-filter"></i> Apply
                </button>
            </div>
        </form>
    </div>
</div>

<!-- PRINT HEADER -->
<div class="print-header text-center mb-4">
    <h4 class="mb-0"><?= htmlspecialchars($company['name'] ?? APP_NAME) ?></h4>
    <h5 class="mt-1 mb-0">Customer Account Statement</h5>
    <strong><?= htmlspecialchars($customer['name']) ?></strong>
    <?php if ($customer['gstin']): ?>
    <small> | GSTIN: <?= htmlspecialchars($customer['gstin']) ?></small>
    <?php endif; ?>
    <br><small>Period: <?= date('d M Y', strtotime($fromDate)) ?> — <?= date('d M Y', strtotime($toDate)) ?></small>
</div>

<!-- Summary Cards -->
<div class="row g-3 mb-3">
    <div class="col-md-3">
        <div class="summary-card blue">
            <div class="label">Total Invoiced</div>
            <div class="value"><?= Currency::format($stmt['totalInvoiced'], $companyId) ?></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="summary-card green">
            <div class="label">Total Paid</div>
            <div class="value"><?= Currency::format($stmt['totalPaid'], $companyId) ?></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="summary-card red">
            <div class="label">Outstanding Due</div>
            <div class="value"><?= Currency::format($stmt['totalDue'], $companyId) ?></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="summary-card">
            <div class="label">Credit Days / Limit</div>
            <div class="value" style="font-size:18px">
                <?= $customer['credit_days'] ?> days
            </div>
            <small class="text-muted">
                Limit: <?= $customer['credit_limit'] > 0
                    ? Currency::format($customer['credit_limit'], $companyId)
                    : 'No limit' ?>
            </small>
        </div>
    </div>
</div>

<!-- Customer Info -->
<div class="row g-3 mb-3">
    <div class="col-md-5">
        <div class="card h-100">
            <div class="card-header"><strong>Customer Details</strong></div>
            <div class="card-body py-2">
                <table class="table table-sm mb-0">
                    <tr><td class="text-muted small" style="width:120px">Code</td>
                        <td><code><?= htmlspecialchars($customer['code']) ?></code></td></tr>
                    <?php if ($customer['phone']): ?>
                    <tr><td class="text-muted small">Phone</td>
                        <td><?= htmlspecialchars($customer['phone']) ?></td></tr>
                    <?php endif; ?>
                    <?php if ($customer['email']): ?>
                    <tr><td class="text-muted small">Email</td>
                        <td><?= htmlspecialchars($customer['email']) ?></td></tr>
                    <?php endif; ?>
                    <?php if ($customer['address_line1']): ?>
                    <tr><td class="text-muted small">Address</td>
                        <td><?= htmlspecialchars($customer['address_line1'])
                            . ($customer['city'] ? ', '.$customer['city'] : '') ?></td></tr>
                    <?php endif; ?>
                    <?php if ($customer['gstin']): ?>
                    <tr><td class="text-muted small">GSTIN</td>
                        <td><?= htmlspecialchars($customer['gstin']) ?></td></tr>
                    <?php endif; ?>
                    <?php if ($customer['price_list_name']): ?>
                    <tr><td class="text-muted small">Price List</td>
                        <td><?= htmlspecialchars($customer['price_list_name']) ?></td></tr>
                    <?php endif; ?>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Invoices Table -->
<div class="card mb-3">
    <div class="card-header"><strong>Invoices</strong></div>
    <div class="card-body p-0">
        <table class="stmt-table">
            <thead>
                <tr>
                    <th>Voucher No</th>
                    <th style="width:100px">Date</th>
                    <th style="width:100px">Due Date</th>
                    <th style="width:110px" class="text-end">Amount</th>
                    <th style="width:110px" class="text-end">Paid</th>
                    <th style="width:110px" class="text-end">Balance</th>
                    <th style="width:80px" class="text-center">Status</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($stmt['invoices'])): ?>
            <tr><td colspan="7" class="text-center py-3 text-muted">No invoices in this period.</td></tr>
            <?php else: ?>
            <?php foreach ($stmt['invoices'] as $inv):
                $isOverdue = !in_array($inv['status'],['paid','cancelled'])
                    && $inv['due_date'] && $inv['due_date'] < date('Y-m-d');
                $statusColors = ['draft'=>'secondary','confirmed'=>'primary','partial'=>'warning',
                                 'paid'=>'success','cancelled'=>'danger'];
            ?>
            <tr class="<?= $isOverdue ? 'table-danger' : '' ?>">
                <td>
                    <a href="../sales/view.php?id=" class="text-decoration-none no-print">
                        <?= htmlspecialchars($inv['voucher_no']) ?>
                    </a>
                    <span class="print-only"><?= htmlspecialchars($inv['voucher_no']) ?></span>
                </td>
                <td><?= date('d M Y', strtotime($inv['invoice_date'])) ?></td>
                <td class="<?= $isOverdue ? 'text-danger fw-bold' : '' ?>">
                    <?= $inv['due_date'] ? date('d M Y', strtotime($inv['due_date'])) : '—' ?>
                </td>
                <td class="text-end"><?= Currency::format($inv['grand_total'], $companyId) ?></td>
                <td class="text-end dr"><?= Currency::format($inv['paid_amount'], $companyId) ?></td>
                <td class="text-end <?= $inv['balance_due'] > 0 ? 'cr fw-medium' : 'text-muted' ?>">
                    <?= Currency::format($inv['balance_due'], $companyId) ?>
                </td>
                <td class="text-center">
                    <span class="badge bg-<?= $statusColors[$inv['status']] ?? 'secondary' ?>">
                        <?= ucfirst($inv['status']) ?>
                        <?= $isOverdue ? '⚠' : '' ?>
                    </span>
                </td>
            </tr>
            <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="3" class="text-end fw-bold">Total</td>
                    <td class="text-end fw-bold"><?= Currency::format($stmt['totalInvoiced'], $companyId) ?></td>
                    <td class="text-end fw-bold dr"><?= Currency::format($stmt['totalPaid'], $companyId) ?></td>
                    <td class="text-end fw-bold cr"><?= Currency::format($stmt['totalDue'], $companyId) ?></td>
                    <td></td>
                </tr>
            </tfoot>
        </table>
    </div>
</div>

<!-- Payments Table -->
<?php if (!empty($stmt['payments'])): ?>
<div class="card mb-3">
    <div class="card-header"><strong>Payments Received</strong></div>
    <div class="card-body p-0">
        <table class="stmt-table">
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Against Invoice</th>
                    <th>Mode</th>
                    <th>Cheque/Ref</th>
                    <th class="text-end">Amount</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($stmt['payments'] as $pmt): ?>
            <tr>
                <td><?= date('d M Y', strtotime($pmt['payment_date'])) ?></td>
                <td><?= htmlspecialchars($pmt['voucher_no']) ?></td>
                <td><span class="badge bg-secondary"><?= ucfirst($pmt['payment_mode']) ?></span></td>
                <td><?= htmlspecialchars($pmt['cheque_no'] ?? '—') ?></td>
                <td class="text-end dr fw-medium"><?= Currency::format($pmt['amount'], $companyId) ?></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<!-- Signature Block -->
<div class="row mt-5 print-only">
    <div class="col-4 text-center"><div class="border-top pt-2 small">Prepared By</div></div>
    <div class="col-4 text-center"><div class="border-top pt-2 small">Accounts Manager</div></div>
    <div class="col-4 text-center"><div class="border-top pt-2 small">Authorized Signatory</div></div>
</div>

<style>
@media print {
    .no-print     { display:none!important }
    .print-header { display:block!important }
    .print-only   { display:block!important }
    .card         { border:1px solid #999!important; box-shadow:none!important }
    .stmt-table th{ background:#333!important; -webkit-print-color-adjust:exact; print-color-adjust:exact }
    body          { font-size:11px }
}
@media screen {
    .print-header { display:none }
    .print-only   { display:none }
}
</style>

<?php include '../../templates/footer.php'; ?>
