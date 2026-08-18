<?php
/**
 * modules/purchase/debit_notes/create.php
 * Create Debit Note
 */
require_once '../../../config/config.php';
require_once '../../../core/Database.php';
require_once '../../../core/Auth.php';
require_once '../../../core/Currency.php';
require_once '../../../core/Company.php';

Auth::check();
$companyId = Auth::companyId();
$pageTitle = 'Create Debit Note';

// Get suppliers
$suppliers = Database::fetchAll(
    "SELECT id, name FROM parties WHERE company_id = ? AND party_type IN ('supplier', 'both') AND is_active = 1",
    [$companyId]
);

// Get purchase invoices for reference
$invoices = Database::fetchAll(
    "SELECT pi.id, pi.invoice_number, p.name as supplier_name 
     FROM purchase_invoices pi
     JOIN parties p ON p.id = pi.supplier_id
     WHERE pi.company_id = ? AND pi.status IN ('posted', 'partial')
     ORDER BY pi.invoice_date DESC",
    [$companyId]
);

// Get fiscal year
$fiscalYear = Company::getActiveFiscalYear($companyId);

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!$fiscalYear) throw new Exception('No active fiscal year found.');
        
        // Generate Debit Note number
        $dnNumber = 'DN-' . date('Ymd') . '-' . rand(100, 999);
        
        // Insert Debit Note
        $dnId = Database::execute(
            "INSERT INTO debit_notes 
             (company_id, supplier_id, purchase_invoice_id, fiscal_year_id, 
              debit_note_number, debit_note_date, original_invoice_no, original_invoice_date,
              reason, reason_description, subtotal, taxable_amount, cgst_amount, 
              sgst_amount, igst_amount, cess_amount, grand_total, status, created_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'draft', ?)",
            [
                $companyId,
                $_POST['supplier_id'],
                $_POST['purchase_invoice_id'] ?: null,
                $fiscalYear['id'],
                $dnNumber,
                $_POST['debit_note_date'],
                $_POST['original_invoice_no'],
                $_POST['original_invoice_date'],
                $_POST['reason'],
                $_POST['reason_description'],
                $_POST['subtotal'],
                $_POST['taxable_amount'],
                $_POST['cgst_amount'],
                $_POST['sgst_amount'],
                $_POST['igst_amount'],
                $_POST['cess_amount'],
                $_POST['grand_total'],
                Auth::id()
            ]
        );
        
        $_SESSION['success'] = "Debit Note $dnNumber created successfully!";
        header("Location: index.php");
        exit;
        
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}

include '../../../templates/header.php';
?>

<div class="page-header">
    <h1><i class="fas fa-plus-circle text-warning"></i> Create Debit Note</h1>
    <a href="index.php" class="btn btn-secondary">
        <i class="fas fa-arrow-left"></i> Back to List
    </a>
</div>

<?php if (isset($error)): ?>
<div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
<?php endif; ?>

<?php if (!$fiscalYear): ?>
<div class="alert alert-warning">
    No active fiscal year found. Please set up fiscal year in company settings.
</div>
<?php elseif (empty($suppliers)): ?>
<div class="alert alert-warning">
    No suppliers found. Please <a href="../../suppliers/index.php">add suppliers</a> first.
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
                <div class="col-md-6">
                    <label class="form-label">Purchase Invoice (Optional)</label>
                    <select name="purchase_invoice_id" class="form-select">
                        <option value="">-- Select Invoice --</option>
                        <?php foreach ($invoices as $inv): ?>
                        <option value="<?= $inv['id'] ?>">
                            <?= htmlspecialchars($inv['invoice_number'] . ' - ' . $inv['supplier_name']) ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Debit Note Date</label>
                    <input type="date" name="debit_note_date" class="form-control" value="<?= date('Y-m-d') ?>" required>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Original Invoice No.</label>
                    <input type="text" name="original_invoice_no" class="form-control" placeholder="Original invoice number">
                </div>
                <div class="col-md-3">
                    <label class="form-label">Original Invoice Date</label>
                    <input type="date" name="original_invoice_date" class="form-control">
                </div>
                <div class="col-md-3">
                    <label class="form-label">Reason</label>
                    <select name="reason" class="form-select">
                        <option value="damaged_goods">Damaged Goods</option>
                        <option value="shortage">Shortage in Quantity</option>
                        <option value="price_dispute">Price Dispute</option>
                        <option value="return">Return of Goods</option>
                        <option value="other">Other</option>
                    </select>
                </div>
                <div class="col-12">
                    <label class="form-label">Reason Description</label>
                    <textarea name="reason_description" class="form-control" rows="2" placeholder="Detailed reason for debit note..."></textarea>
                </div>
                
                <div class="col-md-3">
                    <label class="form-label">Subtotal</label>
                    <input type="number" name="subtotal" class="form-control" step="0.01" required>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Taxable Amount</label>
                    <input type="number" name="taxable_amount" class="form-control" step="0.01">
                </div>
                <div class="col-md-2">
                    <label class="form-label">CGST</label>
                    <input type="number" name="cgst_amount" class="form-control" step="0.01" value="0">
                </div>
                <div class="col-md-2">
                    <label class="form-label">SGST</label>
                    <input type="number" name="sgst_amount" class="form-control" step="0.01" value="0">
                </div>
                <div class="col-md-2">
                    <label class="form-label">IGST</label>
                    <input type="number" name="igst_amount" class="form-control" step="0.01" value="0">
                </div>
                <div class="col-md-2">
                    <label class="form-label">Cess</label>
                    <input type="number" name="cess_amount" class="form-control" step="0.01" value="0">
                </div>
                <div class="col-md-3">
                    <label class="form-label">Grand Total</label>
                    <input type="number" name="grand_total" class="form-control" step="0.01" required>
                </div>
                <div class="col-12">
                    <button type="submit" class="btn btn-primary">Save Debit Note</button>
                    <a href="index.php" class="btn btn-secondary">Cancel</a>
                </div>
            </div>
        </form>
    </div>
</div>

<?php endif; ?>

<?php include '../../../templates/footer.php'; ?>