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
$pageTitle = 'Create Purchase Invoice';

// Get suppliers
$suppliers = Supplier::getAll($companyId);

// Get fiscal year
$fiscalYear = Company::getActiveFiscalYear($companyId);

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $fy = $fiscalYear;
        if (!$fy) throw new Exception('No active fiscal year found.');
        
        // Generate invoice number
        $invoiceNumber = 'PO-' . date('Ymd') . '-' . rand(1000, 9999);
        
        // Insert invoice
        $invoiceId = Database::execute(
            "INSERT INTO purchase_invoices 
             (company_id, supplier_id, fiscal_year_id, invoice_number, invoice_date, 
              due_date, supplier_invoice_no, grand_total, balance_due, status, created_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'draft', ?)",
            [
                $companyId,
                $_POST['supplier_id'],
                $fy['id'],
                $invoiceNumber,
                $_POST['invoice_date'],
                $_POST['due_date'] ?: null,
                $_POST['supplier_invoice_no'] ?: null,
                $_POST['grand_total'],
                $_POST['grand_total'],
                Auth::id()
            ]
        );
        
        $_SESSION['success'] = "Invoice created successfully! Invoice No: " . $invoiceNumber;
        header("Location: index.php");
        exit;
        
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}

include '../../../templates/header.php';
?>

<div class="page-header d-flex justify-content-between">
    <h1><i class="fas fa-plus-circle text-primary"></i> Create Purchase Invoice</h1>
    <a href="index.php" class="btn btn-secondary">
        <i class="fas fa-arrow-left"></i> Back to List
    </a>
</div>

<?php if (isset($error)): ?>
<div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
<?php endif; ?>

<?php if (empty($suppliers)): ?>
<div class="alert alert-warning">
    No suppliers found. Please add suppliers first.
</div>
<?php elseif (!$fiscalYear): ?>
<div class="alert alert-warning">
    No active fiscal year found. Please set up fiscal year in company settings.
</div>
<?php else: ?>

<div class="card">
    <div class="card-body">
        <form method="POST" action="">
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label">Supplier <span class="text-danger">*</span></label>
                    <select name="supplier_id" class="form-select" required>
                        <option value="">-- Select Supplier --</option>
                        <?php foreach ($suppliers as $s): ?>
                        <option value="<?= $s['id'] ?>"><?= htmlspecialchars($s['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Invoice Date</label>
                    <input type="date" name="invoice_date" class="form-control" value="<?= date('Y-m-d') ?>" required>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Due Date</label>
                    <input type="date" name="due_date" class="form-control" value="<?= date('Y-m-d', strtotime('+30 days')) ?>">
                </div>
                <div class="col-md-6">
                    <label class="form-label">Supplier Invoice No.</label>
                    <input type="text" name="supplier_invoice_no" class="form-control" placeholder="Optional">
                </div>
                <div class="col-md-6">
                    <label class="form-label">Grand Total <span class="text-danger">*</span></label>
                    <input type="number" name="grand_total" class="form-control" step="0.01" required>
                </div>
                <div class="col-12">
                    <button type="submit" class="btn btn-primary">Save Invoice</button>
                    <a href="index.php" class="btn btn-secondary">Cancel</a>
                </div>
            </div>
        </form>
    </div>
</div>

<?php endif; ?>

<?php include '../../../templates/footer.php'; ?>