<?php
/**
 * modules/gst/setup/index.php
 * GST Setup & Company GST Details
 */
require_once '../../../config/config.php';

Auth::check();
$companyId = Auth::companyId();
$pageTitle = 'GST Setup';

// POST handler
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    try {
        $action = $_POST['action'] ?? '';
        if ($action === 'save_gst_settings') {
            $gstNumber    = trim($_POST['gst_number'] ?? '');
            $tradeName    = trim($_POST['gst_trade_name'] ?? '');
            $stateCode    = trim($_POST['gst_state_code'] ?? '');
            $stateName    = trim($_POST['gst_state_name'] ?? '');
            $businessType = $_POST['gst_business_type'] ?? 'regular';
            $enableEInv   = isset($_POST['enable_einvoice']) ? 1 : 0;

            // Update company record
            Database::execute(
                "UPDATE companies SET gst_number=?, gst_trade_name=?, gst_state_code=?, gst_state_name=?, gst_business_type=?, enable_einvoice=? WHERE id=?",
                [$gstNumber, $tradeName, $stateCode, $stateName, $businessType, $enableEInv, $companyId]
            );

            // Sync with gst_settings table if exists
            $existing = Database::fetchOne("SELECT id FROM gst_settings WHERE company_id=?", [$companyId]);
            if ($existing) {
                Database::execute(
                    "UPDATE gst_settings SET gstin=?, trade_name=?, state_code=?, state_name=?, business_type=?, enable_einvoice=?, updated_at=NOW() WHERE company_id=?",
                    [$gstNumber, $tradeName, $stateCode, $stateName, $businessType, $enableEInv, $companyId]
                );
            } else {
                Database::execute(
                    "INSERT INTO gst_settings (company_id, gstin, trade_name, state_code, state_name, business_type, enable_einvoice, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, NOW())",
                    [$companyId, $gstNumber, $tradeName, $stateCode, $stateName, $businessType, $enableEInv]
                );
            }

            echo json_encode(['ok' => true, 'msg' => 'GST Setup details saved successfully!']);
        } else {
            throw new Exception('Invalid action');
        }
    } catch (Exception $e) {
        echo json_encode(['ok' => false, 'msg' => $e->getMessage()]);
    }
    exit;
}

// Get company GST details
$company = Database::fetchOne('SELECT * FROM companies WHERE id = ?', [$companyId]);

include BASE_PATH . 'templates/header.php';
?>

<div class="page-header">
    <h1><i class="fas fa-file-invoice-dollar text-success me-2"></i>GST & Tax Setup</h1>
</div>

<div class="row">
    <div class="col-md-7">
        <div class="card mb-3">
            <div class="card-header bg-white">
                <h5 class="mb-0 fw-bold"><i class="fas fa-building text-primary me-2"></i>Company GST Details</h5>
            </div>
            <div class="card-body">
                <form id="gstForm">
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">GSTIN Number</label>
                        <input type="text" name="gst_number" class="form-control form-control-sm" 
                               value="<?= htmlspecialchars($company['gst_number'] ?? '') ?>"
                               placeholder="15-digit GSTIN (e.g. 22AAAAA0000A1Z5)" maxlength="15">
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Trade Name</label>
                        <input type="text" name="gst_trade_name" class="form-control form-control-sm" 
                               value="<?= htmlspecialchars($company['gst_trade_name'] ?? '') ?>" placeholder="Registered Trade Name">
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">State Code</label>
                            <input type="text" name="gst_state_code" class="form-control form-control-sm" 
                                   value="<?= htmlspecialchars($company['gst_state_code'] ?? '') ?>" placeholder="e.g. 22">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">State Name</label>
                            <input type="text" name="gst_state_name" class="form-control form-control-sm" 
                                   value="<?= htmlspecialchars($company['gst_state_name'] ?? '') ?>" placeholder="e.g. West Bengal">
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Business Type</label>
                        <select name="gst_business_type" class="form-select form-select-sm">
                            <option value="regular" <?= ($company['gst_business_type']??'regular')==='regular'?'selected':'' ?>>Regular</option>
                            <option value="composition" <?= ($company['gst_business_type']??'')==='composition'?'selected':'' ?>>Composition</option>
                            <option value="casual" <?= ($company['gst_business_type']??'')==='casual'?'selected':'' ?>>Casual Taxable</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" name="enable_einvoice" id="einvoiceSwitch" value="1"
                                   <?= ($company['enable_einvoice'] ?? 0) ? 'checked' : '' ?>>
                            <label class="form-check-label small fw-semibold" for="einvoiceSwitch">Enable E-Invoicing (IRN)</label>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-success btn-sm">
                        <i class="fas fa-save me-1"></i>Save Setup
                    </button>
                </form>
            </div>
        </div>
    </div>

    <div class="col-md-5">
        <div class="card mb-3">
            <div class="card-header bg-white">
                <h5 class="mb-0 fw-bold"><i class="fas fa-th-list text-info me-2"></i>GST Modules Quick Access</h5>
            </div>
            <div class="card-body">
                <div class="list-group list-group-flush">
                    <a href="<?= BASE_URL ?>modules/gst/gstr1.php" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center">
                        <div><i class="fas fa-file-export text-primary me-2"></i>GSTR-1 Return</div>
                        <i class="fas fa-chevron-right text-muted small"></i>
                    </a>
                    <a href="<?= BASE_URL ?>modules/gst/gstr3b.php" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center">
                        <div><i class="fas fa-file-alt text-success me-2"></i>GSTR-3B Return</div>
                        <i class="fas fa-chevron-right text-muted small"></i>
                    </a>
                    <a href="<?= BASE_URL ?>modules/gst/ewaybill.php" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center">
                        <div><i class="fas fa-truck text-warning me-2"></i>E-Way Bills</div>
                        <i class="fas fa-chevron-right text-muted small"></i>
                    </a>
                    <a href="<?= BASE_URL ?>modules/einvoice/index.php" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center">
                        <div><i class="fas fa-file-invoice text-info me-2"></i>E-Invoicing (IRN)</div>
                        <i class="fas fa-chevron-right text-muted small"></i>
                    </a>
                    <a href="<?= BASE_URL ?>modules/gst/settings.php" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center">
                        <div><i class="fas fa-cog text-secondary me-2"></i>Detailed GST & API Settings</div>
                        <i class="fas fa-chevron-right text-muted small"></i>
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
document.getElementById('gstForm').addEventListener('submit', function(e) {
    e.preventDefault();
    const formData = new FormData(this);
    formData.append('action', 'save_gst_settings');
    
    fetch('', { method: 'POST', body: formData })
        .then(r => r.json())
        .then(res => {
            if (res.ok) {
                alert(res.msg);
            } else {
                alert('Error: ' + res.msg);
            }
        })
        .catch(err => alert('Error: ' + err.message));
});
</script>

<?php include BASE_PATH . 'templates/footer.php'; ?>