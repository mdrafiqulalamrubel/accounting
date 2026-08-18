<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);

require_once '../../../config/config.php';
require_once '../../../core/Database.php';
require_once '../../../core/Auth.php';
require_once '../../../core/Currency.php';
require_once '../../../core/Company.php';
require_once '../../suppliers/Supplier.php';

Auth::check();
$companyId = Auth::companyId();
$pageTitle = 'Purchase Invoices';

// Get all suppliers for filter
$suppliers = Supplier::getAll($companyId);

// Build the query directly (bypassing PurchaseInvoice class for now)
$where = ["pi.company_id = ?"];  // ← FIXED: use pi.company_id
$params = [$companyId];

$supplier_id = $_GET['supplier_id'] ?? 0;
$status = $_GET['status'] ?? '';
$from_date = $_GET['from_date'] ?? date('Y-m-01');
$to_date = $_GET['to_date'] ?? date('Y-m-t');

if ($supplier_id) {
    $where[] = "pi.supplier_id = ?";
    $params[] = $supplier_id;
}
if ($status) {
    $where[] = "pi.status = ?";
    $params[] = $status;
}
if ($from_date && $to_date) {
    $where[] = "pi.invoice_date BETWEEN ? AND ?";
    $params[] = $from_date;
    $params[] = $to_date;
}

$whereStr = implode(" AND ", $where);

// Get invoices with supplier names
$invoices = Database::fetchAll(
    "SELECT pi.*, p.name as supplier_name 
     FROM purchase_invoices pi
     LEFT JOIN parties p ON p.id = pi.supplier_id
     WHERE $whereStr
     ORDER BY pi.invoice_date DESC",
    $params
);

// Calculate summaries
$total_invoices = count($invoices);
$total_value = array_sum(array_column($invoices, 'grand_total'));
$total_due = array_sum(array_column($invoices, 'balance_due'));

include '../../../templates/header.php';
?>

<div class="page-header d-flex justify-content-between">
    <h1><i class="fas fa-file-invoice text-danger"></i> Purchase Invoices</h1>
    <a href="create.php" class="btn btn-primary">
        <i class="fas fa-plus"></i> New Invoice
    </a>
</div>

<!-- Summary Cards -->
<div class="row g-3 mb-3">
    <div class="col-md-4">
        <div class="summary-card blue">
            <div class="label">Total Invoices</div>
            <div class="value"><?= number_format($total_invoices) ?></div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="summary-card">
            <div class="label">Total Value</div>
            <div class="value"><?= Currency::format($total_value, $companyId) ?></div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="summary-card red">
            <div class="label">Outstanding (AP)</div>
            <div class="value"><?= Currency::format($total_due, $companyId) ?></div>
        </div>
    </div>
</div>

<!-- Filters -->
<div class="card mb-3">
    <div class="card-body">
        <form method="GET" class="row g-2">
            <div class="col-md-3">
                <select name="supplier_id" class="form-select">
                    <option value="">All Suppliers</option>
                    <?php foreach ($suppliers as $s): ?>
                    <option value="<?= $s['id'] ?>" <?= $supplier_id == $s['id'] ? 'selected' : '' ?>>
                        <?= htmlspecialchars($s['name']) ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <select name="status" class="form-select">
                    <option value="">All Status</option>
                    <option value="draft" <?= $status == 'draft' ? 'selected' : '' ?>>Draft</option>
                    <option value="posted" <?= $status == 'posted' ? 'selected' : '' ?>>Posted</option>
                    <option value="partial" <?= $status == 'partial' ? 'selected' : '' ?>>Partial</option>
                    <option value="paid" <?= $status == 'paid' ? 'selected' : '' ?>>Paid</option>
                </select>
            </div>
            <div class="col-md-2">
                <input type="date" name="from_date" class="form-control" value="<?= $from_date ?>">
            </div>
            <div class="col-md-2">
                <input type="date" name="to_date" class="form-control" value="<?= $to_date ?>">
            </div>
            <div class="col-auto">
                <button type="submit" class="btn btn-primary">Filter</button>
                <a href="index.php" class="btn btn-secondary">Reset</a>
            </div>
        </form>
    </div>
</div>

<!-- Invoices Table -->
<div class="card">
    <div class="table-responsive">
        <table class="table table-hover mb-0">
            <thead class="table-dark">
                <tr>
                    <th>Invoice No</th>
                    <th>Supplier</th>
                    <th>Date</th>
                    <th>Due Date</th>
                    <th class="text-end">Grand Total</th>
                    <th class="text-end">Balance Due</th>
                    <th class="text-center">Status</th>
                    <th class="text-center">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($invoices)): ?>
                <tr>
                    <td colspan="8" class="text-center py-4 text-muted">
                        No purchase invoices found.
                        <a href="create.php">Create your first invoice</a>
                    </td>
                </tr>
                <?php else: ?>
                    <?php foreach ($invoices as $inv): ?>
                    <tr>
                        <td>
                            <a href="view.php?id=<?= $inv['id'] ?>" class="fw-bold text-decoration-none">
                                <?= htmlspecialchars($inv['invoice_number']) ?>
                            </a>
                        </td>
                        <td><?= htmlspecialchars($inv['supplier_name'] ?? '-') ?></td>
                        <td><?= date('d M Y', strtotime($inv['invoice_date'])) ?></td>
                        <td><?= $inv['due_date'] ? date('d M Y', strtotime($inv['due_date'])) : '-' ?></td>
                        <td class="text-end"><?= Currency::format($inv['grand_total'], $companyId) ?></td>
                        <td class="text-end <?= $inv['balance_due'] > 0 ? 'text-danger fw-bold' : 'text-success' ?>">
                            <?= Currency::format($inv['balance_due'], $companyId) ?>
                        </td>
                        <td class="text-center">
                            <span class="badge bg-<?= match($inv['status']) {
                                'draft' => 'warning',
                                'posted' => 'primary', 
                                'paid' => 'success',
                                'partial' => 'info',
                                default => 'secondary'
                            } ?>">
                                <?= ucfirst($inv['status']) ?>
                            </span>
                        </td>
                        <td class="text-center">
                            <a href="view.php?id=<?= $inv['id'] ?>" class="btn btn-xs btn-outline-primary">
                                <i class="fas fa-eye"></i>
                            </a>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php include '../../../templates/footer.php'; ?>