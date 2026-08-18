<?php
/**
 * modules/fixed_assets/disposal.php
 * Asset Disposal / Write-off / Sale
 */
require_once '../../config/config.php';
require_once 'FixedAsset.php';

Auth::check();
$companyId = Auth::companyId();
$assetId   = (int)($_GET['asset_id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    try {
        $assetId = (int)$_POST['asset_id'];
        FixedAsset::dispose($assetId, $companyId, $_POST);
        echo json_encode(['ok' => true, 'msg' => 'Asset disposed successfully.', 'redirect' => 'index.php']);
    } catch (Exception $e) {
        echo json_encode(['ok' => false, 'msg' => $e->getMessage()]);
    }
    exit;
}

if (!$assetId) { header('Location: index.php'); exit; }
$asset = FixedAsset::find($assetId, $companyId);
if (!$asset) { header('Location: index.php'); exit; }
if ($asset['status'] !== 'active') {
    header('Location: view.php?id=' . $assetId); exit;
}

$pageTitle = 'Dispose Asset — ' . $asset['name'];

$bankAccounts = Database::fetchAll(
    "SELECT id, code, name FROM chart_of_accounts WHERE company_id=? AND (is_bank=1 OR is_cash=1) AND is_active=1 ORDER BY name",
    [$companyId]
);

include BASE_PATH . 'templates/header.php';
?>

<div class="page-header">
    <h1><i class="fas fa-trash-arrow-up me-2 text-danger"></i>Dispose Asset</h1>
    <a href="view.php?id=<?= $assetId ?>" class="btn btn-outline-secondary btn-sm"><i class="fas fa-arrow-left"></i> Back to Asset</a>
</div>

<div class="alert alert-danger">
    <i class="fas fa-exclamation-triangle me-2"></i>
    <strong>Warning:</strong> Disposing an asset is irreversible. Please verify all details before proceeding.
</div>

<!-- Asset Summary -->
<div class="card mb-3 border-danger">
    <div class="card-header bg-danger text-white"><strong>Asset Being Disposed</strong></div>
    <div class="card-body">
        <div class="row">
            <div class="col-md-3">
                <div class="small text-muted">Asset Name</div>
                <div class="fw-bold"><?= htmlspecialchars($asset['name']) ?></div>
                <div class="text-muted small"><?= htmlspecialchars($asset['asset_code']) ?></div>
            </div>
            <div class="col-md-3">
                <div class="small text-muted">Original Cost</div>
                <div class="fw-bold"><?= Currency::format((float)$asset['purchase_cost'], $companyId) ?></div>
            </div>
            <div class="col-md-3">
                <div class="small text-muted">Accumulated Depreciation</div>
                <div class="fw-bold text-danger"><?= Currency::format((float)$asset['accumulated_dep'], $companyId) ?></div>
            </div>
            <div class="col-md-3">
                <div class="small text-muted">Current Book Value</div>
                <div class="fw-bold text-primary fs-5"><?= Currency::format((float)$asset['current_value'], $companyId) ?></div>
            </div>
        </div>
    </div>
</div>

<!-- Disposal Form -->
<div class="card">
    <div class="card-header"><strong>Disposal Details</strong></div>
    <div class="card-body">
        <form id="disposalForm">
            <input type="hidden" name="asset_id" value="<?= $assetId ?>">
            <div class="row g-3">
                <div class="col-md-3">
                    <label class="form-label small">Disposal Date <span class="text-danger">*</span></label>
                    <input type="date" name="disposal_date" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>" required>
                </div>
                <div class="col-md-3">
                    <label class="form-label small">Disposal Type <span class="text-danger">*</span></label>
                    <select name="disposal_type" id="dispType" class="form-select form-select-sm" onchange="toggleSaleFields()">
                        <option value="sale">Sale</option>
                        <option value="scrapped">Scrapped / Write-off</option>
                        <option value="donated">Donated</option>
                        <option value="transfer">Transferred to Another Company</option>
                    </select>
                </div>
                <div class="col-md-3 sale-field">
                    <label class="form-label small">Sale Price</label>
                    <input type="number" name="sale_price" id="salePrice" class="form-control form-control-sm"
                           step="0.01" min="0" value="0" onchange="calcGainLoss()">
                </div>
                <div class="col-md-3 sale-field">
                    <label class="form-label small">Payment Received In</label>
                    <select name="bank_account_id" class="form-select form-select-sm">
                        <option value="">— Cash/Bank Account —</option>
                        <?php foreach ($bankAccounts as $acc): ?>
                        <option value="<?= $acc['id'] ?>"><?= htmlspecialchars($acc['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label small">Reason / Description <span class="text-danger">*</span></label>
                    <textarea name="reason" class="form-control form-control-sm" rows="2" required
                              placeholder="Reason for disposal, condition, buyer details..."></textarea>
                </div>
                <div class="col-md-6">
                    <!-- Gain/Loss Preview -->
                    <div class="card bg-light h-100">
                        <div class="card-body p-2">
                            <div class="row text-center">
                                <div class="col-4">
                                    <div class="small text-muted">Book Value</div>
                                    <div class="fw-bold"><?= number_format((float)$asset['current_value'], 2) ?></div>
                                </div>
                                <div class="col-4">
                                    <div class="small text-muted">Sale Price</div>
                                    <div class="fw-bold" id="pvSalePrice">0.00</div>
                                </div>
                                <div class="col-4">
                                    <div class="small text-muted">Gain / (Loss)</div>
                                    <div class="fw-bold" id="pvGainLoss">0.00</div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="mt-4 d-flex gap-2">
                <button type="button" class="btn btn-danger" onclick="submitDisposal()">
                    <i class="fas fa-trash-arrow-up me-1"></i>Confirm Disposal
                </button>
                <a href="view.php?id=<?= $assetId ?>" class="btn btn-outline-secondary">Cancel</a>
            </div>
        </form>
    </div>
</div>

<script>
const bookValue = <?= (float)$asset['current_value'] ?>;

function toggleSaleFields() {
    const type = document.getElementById('dispType').value;
    document.querySelectorAll('.sale-field').forEach(el => {
        el.style.display = type === 'sale' ? '' : 'none';
    });
    calcGainLoss();
}

function calcGainLoss() {
    const salePrice = parseFloat(document.getElementById('salePrice')?.value) || 0;
    const gainLoss  = salePrice - bookValue;
    document.getElementById('pvSalePrice').textContent = salePrice.toFixed(2);
    const glEl = document.getElementById('pvGainLoss');
    glEl.textContent  = gainLoss.toFixed(2);
    glEl.className    = 'fw-bold ' + (gainLoss >= 0 ? 'text-success' : 'text-danger');
}

function submitDisposal() {
    if (!confirm('Confirm disposal? This action cannot be reversed.')) return;
    const fd = new FormData(document.getElementById('disposalForm'));
    fetch('', {method:'POST', body:fd})
        .then(r=>r.json()).then(d=>{
            if (d.ok) { alert(d.msg); window.location.href = d.redirect; }
            else alert('Error: ' + d.msg);
        });
}

toggleSaleFields();
</script>

<?php include BASE_PATH . 'templates/footer.php'; ?>
