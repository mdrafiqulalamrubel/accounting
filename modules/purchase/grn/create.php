<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);

require_once '../../../config/config.php';
require_once '../../../core/Database.php';
require_once '../../../core/Auth.php';
require_once '../../../core/Currency.php';
require_once '../../../core/Company.php';

Auth::check();
$companyId = Auth::companyId();
$pageTitle = 'New Goods Receipt Note';

// Get suppliers
$suppliers = Database::fetchAll(
    "SELECT id, name FROM parties WHERE company_id = ? AND party_type IN ('supplier', 'both') AND is_active = 1 ORDER BY name",
    [$companyId]
);

// Get fiscal year
$fiscalYear = Company::getActiveFiscalYear($companyId);

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!$fiscalYear) throw new Exception('No active fiscal year found.');
        
        // Generate GRN number
        $grnNumber = 'GRN-' . date('Ymd') . '-' . rand(100, 999);
        
        // Insert GRN
        $grnId = Database::execute(
            "INSERT INTO goods_receipts 
             (company_id, supplier_id, fiscal_year_id, grn_number, grn_date, grand_total, status, created_by)
             VALUES (?, ?, ?, ?, ?, ?, 'received', ?)",
            [
                $companyId,
                $_POST['supplier_id'],
                $fiscalYear['id'],
                $grnNumber,
                $_POST['grn_date'],
                $_POST['grand_total'],
                Auth::id()
            ]
        );
        
        $_SESSION['success'] = "GRN $grnNumber created successfully!";
        header("Location: index.php");
        exit;
        
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}

include '../../../templates/header.php';
?>

<div class="page-header">
    <h1><i class="fas fa-plus-circle text-success"></i> New Goods Receipt Note</h1>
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
                <div class="col-md-3">
                    <label class="form-label">GRN Date</label>
                    <input type="date" name="grn_date" class="form-control" value="<?= date('Y-m-d') ?>" required>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Grand Total</label>
                    <input type="number" name="grand_total" class="form-control" step="0.01" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Supplier DC No. (Optional)</label>
                    <input type="text" name="supplier_dc_no" class="form-control" placeholder="Delivery Challan No.">
                </div>
                <div class="col-md-6">
                    <label class="form-label">Vehicle No. (Optional)</label>
                    <input type="text" name="vehicle_no" class="form-control" placeholder="Vehicle Number">
                </div>
                <div class="col-12">
                    <label class="form-label">Narration (Optional)</label>
                    <textarea name="narration" class="form-control" rows="2" placeholder="Additional notes..."></textarea>
                </div>
                <div class="col-12">
                    <button type="submit" class="btn btn-primary">Save GRN</button>
                    <a href="index.php" class="btn btn-secondary">Cancel</a>
                </div>
            </div>
        </form>
    </div>
</div>

<?php endif; ?>

<?php include '../../../templates/footer.php'; ?>