<?php
/**
 * modules/gst/settings.php
 * GST Settings — GSTIN, API credentials, e-Invoice switch
 */
require_once '../../config/config.php';
Auth::check();
$companyId = Auth::companyId();
$pageTitle = 'GST Settings';

// POST handler
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    try {
        $existing = Database::fetchOne("SELECT id FROM gst_settings WHERE company_id=?", [$companyId]);
        $fields = [
            'gstin'              => trim($_POST['gstin'] ?? ''),
            'trade_name'         => trim($_POST['trade_name'] ?? ''),
            'state_code'         => trim($_POST['state_code'] ?? ''),
            'state_name'         => trim($_POST['state_name'] ?? ''),
            'business_type'      => $_POST['business_type'] ?? 'regular',
            'api_sandbox'        => isset($_POST['api_sandbox']) ? 1 : 0,
            'api_key'            => trim($_POST['api_key'] ?? ''),
            'api_secret'         => trim($_POST['api_secret'] ?? ''),
            'enable_einvoice'    => isset($_POST['enable_einvoice']) ? 1 : 0,
        ];
        if ($existing) {
            $set = implode(', ', array_map(fn($k) => "$k=?", array_keys($fields)));
            Database::execute(
                "UPDATE gst_settings SET $set, updated_at=NOW() WHERE company_id=?",
                [...array_values($fields), $companyId]
            );
        } else {
            $cols = implode(', ', array_keys($fields));
            $phs  = implode(', ', array_fill(0, count($fields), '?'));
            Database::execute(
                "INSERT INTO gst_settings (company_id, $cols, updated_at) VALUES (?, $phs, NOW())",
                [$companyId, ...array_values($fields)]
            );
        }
        // Also update company GSTIN if provided
        if ($fields['gstin']) {
            Database::execute("UPDATE companies SET gstin=? WHERE id=?", [$fields['gstin'], $companyId]);
        }
        echo json_encode(['ok' => true, 'msg' => 'GST settings saved successfully.']);
    } catch (Exception $e) {
        echo json_encode(['ok' => false, 'msg' => $e->getMessage()]);
    }
    exit;
}

$settings = Database::fetchOne("SELECT * FROM gst_settings WHERE company_id=?", [$companyId]) ?? [];
$company  = Company::getCurrent();

// Merge company GSTIN if settings empty
if (empty($settings['gstin']) && !empty($company['gstin'])) {
    $settings['gstin'] = $company['gstin'];
}

include BASE_PATH . 'templates/header.php';
?>

<div class="page-header">
    <h1><i class="fas fa-cog me-2 text-success"></i>GST Settings</h1>
</div>

<div class="alert alert-info">
    <i class="fas fa-info-circle me-2"></i>
    Configure your GSTIN, filing preferences, and e-Invoice API credentials here.
    These settings are used across GSTR-1, GSTR-3B, and e-Invoice generation.
</div>

<form id="gstForm">

<!-- GSTIN & Basic Info -->
<div class="card mb-3">
    <div class="card-header"><strong><i class="fas fa-id-card me-1"></i>GSTIN & Business Info</strong></div>
    <div class="card-body">
        <div class="row g-3">
            <div class="col-md-4">
                <label class="form-label small">GSTIN <span class="text-danger">*</span></label>
                <input type="text" name="gstin" class="form-control form-control-sm"
                       value="<?= htmlspecialchars($settings['gstin'] ?? '') ?>"
                       placeholder="22AAAAA0000A1Z5" maxlength="15"
                       pattern="[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z]{1}[1-9A-Z]{1}Z[0-9A-Z]{1}">
                <div class="form-text small">15-character GST Identification Number</div>
            </div>
            <div class="col-md-4">
                <label class="form-label small">Trade Name</label>
                <input type="text" name="trade_name" class="form-control form-control-sm"
                       value="<?= htmlspecialchars($settings['trade_name'] ?? $company['name'] ?? '') ?>">
            </div>
            <div class="col-md-2">
                <label class="form-label small">State Code</label>
                <input type="text" name="state_code" class="form-control form-control-sm"
                       value="<?= htmlspecialchars($settings['state_code'] ?? '') ?>"
                       placeholder="e.g. 22" maxlength="5">
            </div>
            <div class="col-md-2">
                <label class="form-label small">State Name</label>
                <input type="text" name="state_name" class="form-control form-control-sm"
                       value="<?= htmlspecialchars($settings['state_name'] ?? '') ?>">
            </div>
            <div class="col-md-4">
                <label class="form-label small">Business Type</label>
                <select name="business_type" class="form-select form-select-sm">
                    <?php
                    $btypes = ['regular'=>'Regular', 'composition'=>'Composition', 'sez'=>'SEZ', 'overseas'=>'Overseas'];
                    foreach ($btypes as $v => $l):
                    ?>
                    <option value="<?= $v ?>" <?= ($settings['business_type'] ?? 'regular') === $v ? 'selected' : '' ?>><?= $l ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
    </div>
</div>

<!-- E-Invoice API -->
<div class="card mb-3">
    <div class="card-header d-flex align-items-center justify-content-between">
        <strong><i class="fas fa-plug me-1"></i>E-Invoice API Credentials (IRP Portal)</strong>
        <div class="form-check form-switch mb-0">
            <input class="form-check-input" type="checkbox" name="enable_einvoice" id="enableEI"
                   <?= ($settings['enable_einvoice'] ?? 0) ? 'checked' : '' ?>>
            <label class="form-check-label small" for="enableEI">Enable E-Invoicing</label>
        </div>
    </div>
    <div class="card-body">
        <div class="row g-3">
            <div class="col-12">
                <div class="form-check form-switch">
                    <input class="form-check-input" type="checkbox" name="api_sandbox" id="sandboxMode"
                           <?= ($settings['api_sandbox'] ?? 1) ? 'checked' : '' ?>>
                    <label class="form-check-label" for="sandboxMode">
                        Use Sandbox (Test) Mode
                        <span class="badge bg-warning text-dark ms-1">recommended for testing</span>
                    </label>
                </div>
            </div>
            <div class="col-md-6">
                <label class="form-label small">API Username / Key</label>
                <input type="text" name="api_key" class="form-control form-control-sm"
                       value="<?= htmlspecialchars($settings['api_key'] ?? '') ?>"
                       placeholder="Your IRP API username">
            </div>
            <div class="col-md-6">
                <label class="form-label small">API Password / Secret</label>
                <input type="password" name="api_secret" class="form-control form-control-sm"
                       value="<?= htmlspecialchars($settings['api_secret'] ?? '') ?>"
                       placeholder="Your IRP API password">
            </div>
        </div>
        <div class="alert alert-warning mt-3 small mb-0">
            <i class="fas fa-exclamation-triangle me-1"></i>
            <strong>Note:</strong> To generate IRN, register at
            <a href="https://einvoice1.gst.gov.in" target="_blank">einvoice1.gst.gov.in</a>.
            E-Invoicing is mandatory for businesses with turnover ≥ ₹5 Cr.
        </div>
    </div>
</div>

<!-- Quick Links -->
<div class="card mb-3">
    <div class="card-header"><strong><i class="fas fa-link me-1"></i>Quick Links</strong></div>
    <div class="card-body">
        <div class="d-flex gap-3 flex-wrap">
            <a href="<?= BASE_URL ?>modules/gst/gstr1.php" class="btn btn-outline-primary btn-sm">
                <i class="fas fa-file-alt me-1"></i>GSTR-1 Return
            </a>
            <a href="<?= BASE_URL ?>modules/gst/gstr3b.php" class="btn btn-outline-success btn-sm">
                <i class="fas fa-file-alt me-1"></i>GSTR-3B Return
            </a>
            <a href="<?= BASE_URL ?>modules/einvoice/index.php" class="btn btn-outline-info btn-sm">
                <i class="fas fa-file-invoice me-1"></i>E-Invoice (IRN)
            </a>
            <a href="<?= BASE_URL ?>modules/gst/ewaybill.php" class="btn btn-outline-warning btn-sm">
                <i class="fas fa-truck me-1"></i>E-Way Bills
            </a>
        </div>
    </div>
</div>

<div class="d-flex gap-2">
    <button type="button" class="btn btn-success" onclick="saveSettings()">
        <i class="fas fa-save me-1"></i>Save GST Settings
    </button>
    <button type="button" class="btn btn-outline-secondary" onclick="testConnection()" id="testBtn">
        <i class="fas fa-plug me-1"></i>Test API Connection
    </button>
</div>

</form>

<script>
function saveSettings() {
    const fd = new FormData(document.getElementById('gstForm'));
    // checkboxes
    if (!document.getElementById('sandboxMode').checked) fd.delete('api_sandbox');
    if (!document.getElementById('enableEI').checked) fd.delete('enable_einvoice');
    fetch('', {method:'POST', body:fd})
        .then(r=>r.json()).then(d=>{
            if (d.ok) { showToast(d.msg, 'success'); }
            else alert('Error: ' + d.msg);
        });
}

function testConnection() {
    const btn = document.getElementById('testBtn');
    btn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i>Testing...';
    btn.disabled = true;
    setTimeout(() => {
        btn.innerHTML = '<i class="fas fa-plug me-1"></i>Test API Connection';
        btn.disabled = false;
        alert('API test requires live IRP credentials. Please verify credentials on einvoice1.gst.gov.in');
    }, 1500);
}

function showToast(msg, type) {
    const toast = document.createElement('div');
    toast.className = `alert alert-${type} position-fixed bottom-0 end-0 m-3`;
    toast.style.zIndex = 9999;
    toast.innerHTML = `<i class="fas fa-check-circle me-1"></i>${msg}`;
    document.body.appendChild(toast);
    setTimeout(() => toast.remove(), 3000);
}
</script>

<?php include BASE_PATH . 'templates/footer.php'; ?>
