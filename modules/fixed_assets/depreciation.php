<?php
/**
 * modules/fixed_assets/depreciation.php
 * Run Depreciation — Single Asset or Batch
 */
require_once '../../config/config.php';
require_once 'FixedAsset.php';

Auth::check();
$companyId = Auth::companyId();
$pageTitle = 'Run Depreciation';

$preselectedId = (int)($_GET['asset_id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    $action = $_POST['action'] ?? '';

    if ($action === 'preview') {
        try {
            $assetId = (int)$_POST['asset_id'];
            $asset   = FixedAsset::find($assetId, $companyId);
            if (!$asset) throw new Exception('Asset not found.');
            $annDep = FixedAsset::calculateDepreciation($asset);
            $months = (int)($_POST['months'] ?? 12);
            $depAmt = round($annDep * $months / 12, 2);
            echo json_encode([
                'ok'         => true,
                'asset_name' => $asset['name'],
                'method'     => $asset['depreciation_method'],
                'annual'     => $annDep,
                'months'     => $months,
                'amount'     => $depAmt,
                'book_value' => $asset['current_value'],
                'new_bv'     => max((float)$asset['salvage_value'], (float)$asset['current_value'] - $depAmt),
            ]);
        } catch (Exception $e) {
            echo json_encode(['ok' => false, 'msg' => $e->getMessage()]);
        }
        exit;
    }

    if ($action === 'run') {
        try {
            $assetId = (int)$_POST['asset_id'];
            $depDate = $_POST['dep_date'] ?? date('Y-m-d');
            $amount  = (float)$_POST['amount'];
            $method  = $_POST['method'] ?? 'SLM';
            $narr    = trim($_POST['narration'] ?? '');

            if ($amount <= 0) throw new Exception('Depreciation amount must be positive.');

            $logId = FixedAsset::runDepreciation($assetId, $companyId, $depDate, $amount, $method, $narr);
            echo json_encode(['ok' => true, 'msg' => 'Depreciation posted successfully. Log ID: ' . $logId]);
        } catch (Exception $e) {
            echo json_encode(['ok' => false, 'msg' => $e->getMessage()]);
        }
        exit;
    }

    if ($action === 'batch') {
        // Batch depreciation for all active assets
        try {
            $depDate = $_POST['dep_date'] ?? date('Y-m-d');
            $months  = (int)($_POST['months'] ?? 12);
            $narr    = 'Annual depreciation run - ' . date('Y');

            $assets = Database::fetchAll(
                "SELECT * FROM fixed_assets WHERE company_id=? AND status='active' AND depreciation_method != 'None'",
                [$companyId]
            );

            $results = ['success' => 0, 'failed' => 0, 'total_dep' => 0];
            foreach ($assets as $asset) {
                try {
                    $annDep = FixedAsset::calculateDepreciation($asset);
                    $depAmt = $annDep * $months / 12;
                    if ($depAmt > 0) {
                        FixedAsset::runDepreciation($asset['id'], $companyId, $depDate, round($depAmt, 2), $asset['depreciation_method'], $narr);
                        $results['success']++;
                        $results['total_dep'] += $depAmt;
                    }
                } catch (Exception $e) {
                    $results['failed']++;
                }
            }

            echo json_encode([
                'ok'  => true,
                'msg' => "Batch complete. {$results['success']} assets depreciated, {$results['failed']} failed. Total: " . number_format($results['total_dep'], 2),
            ]);
        } catch (Exception $e) {
            echo json_encode(['ok' => false, 'msg' => $e->getMessage()]);
        }
        exit;
    }
    echo json_encode(['ok' => false, 'msg' => 'Unknown action.']); exit;
}

// Active assets for selection
$assets = Database::fetchAll(
    "SELECT id, asset_code, name, depreciation_method, useful_life_years, current_value, salvage_value, purchase_cost, accumulated_dep
     FROM fixed_assets WHERE company_id=? AND status='active' AND depreciation_method != 'None'
     ORDER BY name",
    [$companyId]
);

include BASE_PATH . 'templates/header.php';
?>

<div class="page-header">
    <h1><i class="fas fa-calculator me-2 text-warning"></i>Run Depreciation</h1>
    <a href="index.php" class="btn btn-outline-secondary btn-sm"><i class="fas fa-arrow-left"></i> Back</a>
</div>

<!-- Batch Run -->
<div class="card mb-4 border-warning">
    <div class="card-header bg-warning text-dark">
        <strong><i class="fas fa-layer-group me-1"></i>Batch Depreciation Run (All Assets)</strong>
    </div>
    <div class="card-body">
        <p class="text-muted small">Run depreciation for all <?= count($assets) ?> active assets at once.</p>
        <div class="row g-3 align-items-end">
            <div class="col-md-3">
                <label class="form-label small">Depreciation Date</label>
                <input type="date" id="batchDate" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>">
            </div>
            <div class="col-md-2">
                <label class="form-label small">Period (Months)</label>
                <select id="batchMonths" class="form-select form-select-sm">
                    <option value="1">1 Month</option>
                    <option value="3">1 Quarter (3M)</option>
                    <option value="6">6 Months</option>
                    <option value="12" selected>1 Year (12M)</option>
                </select>
            </div>
            <div class="col-md-3">
                <button class="btn btn-warning text-dark" onclick="runBatch()">
                    <i class="fas fa-bolt me-1"></i>Run Batch Depreciation
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Individual Asset -->
<div class="card">
    <div class="card-header"><strong>Individual Asset Depreciation</strong></div>
    <div class="card-body">
        <div class="row g-3">
            <div class="col-md-4">
                <label class="form-label small">Select Asset <span class="text-danger">*</span></label>
                <select id="assetSel" class="form-select form-select-sm" onchange="loadAsset()">
                    <option value="">— Select Asset —</option>
                    <?php foreach ($assets as $a): ?>
                    <option value="<?= $a['id'] ?>"
                            data-method="<?= $a['depreciation_method'] ?>"
                            data-bv="<?= $a['current_value'] ?>"
                            data-cost="<?= $a['purchase_cost'] ?>"
                            data-salvage="<?= $a['salvage_value'] ?>"
                            data-life="<?= $a['useful_life_years'] ?>"
                            <?= $preselectedId == $a['id'] ? 'selected' : '' ?>>
                        <?= htmlspecialchars($a['asset_code'] . ' — ' . $a['name']) ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small">Depreciation Date</label>
                <input type="date" id="depDate" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>">
            </div>
            <div class="col-md-2">
                <label class="form-label small">Period (Months)</label>
                <select id="depMonths" class="form-select form-select-sm" onchange="previewDep()">
                    <option value="1">1 Month</option>
                    <option value="3">1 Quarter</option>
                    <option value="6">6 Months</option>
                    <option value="12" selected>1 Year</option>
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label small">Narration</label>
                <input type="text" id="depNarr" class="form-control form-control-sm"
                       value="Annual depreciation - <?= date('Y') ?>">
            </div>
        </div>

        <!-- Preview Box -->
        <div id="previewBox" class="mt-3" style="display:none">
            <div class="card bg-light">
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-3">
                            <div class="small text-muted">Method</div>
                            <div class="fw-semibold" id="pvMethod">—</div>
                        </div>
                        <div class="col-md-3">
                            <div class="small text-muted">Current Book Value</div>
                            <div class="fw-semibold" id="pvBV">—</div>
                        </div>
                        <div class="col-md-3">
                            <div class="small text-muted">Depreciation Amount</div>
                            <div class="fw-bold text-danger fs-5" id="pvAmount">—</div>
                        </div>
                        <div class="col-md-3">
                            <div class="small text-muted">New Book Value</div>
                            <div class="fw-bold text-success" id="pvNewBV">—</div>
                        </div>
                    </div>
                    <div class="mt-3">
                        <label class="form-label small">Amount to Post (editable)</label>
                        <input type="number" id="depAmount" class="form-control form-control-sm" step="0.01" style="max-width:200px">
                    </div>
                    <button class="btn btn-danger mt-2" onclick="postDepreciation()">
                        <i class="fas fa-check me-1"></i>Post Depreciation Entry
                    </button>
                </div>
            </div>
        </div>

        <?php if (empty($assets)): ?>
        <div class="alert alert-info mt-3">No active assets with depreciation configured.</div>
        <?php endif; ?>
    </div>
</div>

<script>
function loadAsset() {
    const sel = document.getElementById('assetSel');
    if (!sel.value) { document.getElementById('previewBox').style.display='none'; return; }
    previewDep();
}

function previewDep() {
    const assetId = document.getElementById('assetSel').value;
    if (!assetId) return;
    const months = document.getElementById('depMonths').value;
    const fd = new FormData();
    fd.append('action', 'preview');
    fd.append('asset_id', assetId);
    fd.append('months', months);
    fetch('', {method:'POST', body:fd})
        .then(r=>r.json()).then(d=>{
            if (d.ok) {
                document.getElementById('pvMethod').textContent  = d.method;
                document.getElementById('pvBV').textContent     = parseFloat(d.book_value).toFixed(2);
                document.getElementById('pvAmount').textContent = parseFloat(d.amount).toFixed(2);
                document.getElementById('pvNewBV').textContent  = parseFloat(d.new_bv).toFixed(2);
                document.getElementById('depAmount').value      = parseFloat(d.amount).toFixed(2);
                document.getElementById('previewBox').style.display = 'block';
            }
        });
}

function postDepreciation() {
    const assetId = document.getElementById('assetSel').value;
    const amount  = document.getElementById('depAmount').value;
    const depDate = document.getElementById('depDate').value;
    const narr    = document.getElementById('depNarr').value;
    const sel     = document.getElementById('assetSel');
    const method  = sel.options[sel.selectedIndex]?.dataset?.method || 'SLM';

    if (!assetId || !amount || !depDate) { alert('Fill all fields first.'); return; }
    if (!confirm(`Post depreciation of ${amount} for this asset?`)) return;

    const fd = new FormData();
    fd.append('action', 'run');
    fd.append('asset_id', assetId);
    fd.append('dep_date', depDate);
    fd.append('amount', amount);
    fd.append('method', method);
    fd.append('narration', narr);

    fetch('', {method:'POST', body:fd})
        .then(r=>r.json()).then(d=>{
            if (d.ok) { alert(d.msg); location.reload(); }
            else alert('Error: ' + d.msg);
        });
}

function runBatch() {
    const date   = document.getElementById('batchDate').value;
    const months = document.getElementById('batchMonths').value;
    if (!confirm(`Run batch depreciation for ALL ${<?= count($assets) ?>} assets for ${months} month(s)?\n\nThis cannot be undone.`)) return;
    const fd = new FormData();
    fd.append('action', 'batch');
    fd.append('dep_date', date);
    fd.append('months', months);
    fetch('', {method:'POST', body:fd})
        .then(r=>r.json()).then(d=>{
            alert(d.msg);
            if (d.ok) location.reload();
        });
}

// Auto-load if preselected
<?php if ($preselectedId): ?>
document.getElementById('assetSel').value = '<?= $preselectedId ?>';
setTimeout(loadAsset, 100);
<?php endif; ?>
</script>

<?php include BASE_PATH . 'templates/footer.php'; ?>
