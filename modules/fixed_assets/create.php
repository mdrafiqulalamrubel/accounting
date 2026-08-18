<?php
/**
 * modules/fixed_assets/create.php
 * Add New Fixed Asset — matches real DB schema
 */
require_once '../../config/config.php';
require_once 'FixedAsset.php';

Auth::check();
$companyId = Auth::companyId();
$pageTitle = 'Add Fixed Asset';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    try {
        $id = FixedAsset::create($_POST, $companyId);
        echo json_encode(['ok' => true, 'id' => $id, 'msg' => 'Asset created successfully.', 'redirect' => 'view.php?id='.$id]);
    } catch (Exception $e) {
        echo json_encode(['ok' => false, 'msg' => $e->getMessage()]);
    }
    exit;
}

$categories = Database::fetchAll(
    "SELECT id, name, depreciation_method, useful_life_years, salvage_percent FROM asset_categories WHERE company_id=? ORDER BY name",
    [$companyId]
);

$suppliers = Database::fetchAll(
    "SELECT id, name FROM parties WHERE company_id=? AND party_type IN ('supplier','both') AND is_active=1 ORDER BY name",
    [$companyId]
);

$categoriesJson = json_encode(array_combine(
    array_column($categories, 'id'),
    $categories
));

include BASE_PATH . 'templates/header.php';
?>

<div class="page-header">
    <h1><i class="fas fa-plus-circle me-2 text-primary"></i>Add Fixed Asset</h1>
    <a href="index.php" class="btn btn-outline-secondary btn-sm"><i class="fas fa-arrow-left"></i> Back</a>
</div>

<form id="assetForm">

<!-- Basic Information -->
<div class="card mb-3">
    <div class="card-header"><strong><i class="fas fa-info-circle me-1"></i>Asset Information</strong></div>
    <div class="card-body">
        <div class="row g-3">
            <div class="col-md-4">
                <label class="form-label small">Asset Name <span class="text-danger">*</span></label>
                <input type="text" name="name" class="form-control form-control-sm" required
                       placeholder="e.g. Office Laptop, Delivery Van">
            </div>
            <div class="col-md-2">
                <label class="form-label small">Asset Code</label>
                <input type="text" name="asset_code" class="form-control form-control-sm" placeholder="Auto if blank">
            </div>
            <div class="col-md-3">
                <label class="form-label small">Category <span class="text-danger">*</span></label>
                <select name="category_id" id="catSelect" class="form-select form-select-sm" onchange="applyCategory()" required>
                    <option value="">— Select Category —</option>
                    <?php foreach ($categories as $cat): ?>
                    <option value="<?= $cat['id'] ?>"
                            data-method="<?= $cat['depreciation_method'] ?>"
                            data-life="<?= $cat['useful_life_years'] ?>">
                        <?= htmlspecialchars($cat['name']) ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label small">Description / Notes</label>
                <input type="text" name="notes" class="form-control form-control-sm" placeholder="Serial no., location, etc.">
            </div>
        </div>
    </div>
</div>

<!-- Financial Details -->
<div class="card mb-3">
    <div class="card-header"><strong><i class="fas fa-dollar-sign me-1"></i>Financial Details</strong></div>
    <div class="card-body">
        <div class="row g-3">
            <div class="col-md-3">
                <label class="form-label small">Purchase Date <span class="text-danger">*</span></label>
                <input type="date" name="purchase_date" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>" required>
            </div>
            <div class="col-md-3">
                <label class="form-label small">Purchase Cost <span class="text-danger">*</span></label>
                <input type="number" name="purchase_cost" id="purchCost" class="form-control form-control-sm"
                       step="0.01" min="0.01" required placeholder="0.00" oninput="updatePreview()">
            </div>
            <div class="col-md-3">
                <label class="form-label small">Salvage / Residual Value</label>
                <input type="number" name="salvage_value" id="salvageVal" class="form-control form-control-sm"
                       step="0.01" min="0" value="0" oninput="updatePreview()">
            </div>
            <div class="col-md-3">
                <label class="form-label small">Existing Accumulated Dep.</label>
                <input type="number" name="accumulated_depreciation" class="form-control form-control-sm"
                       step="0.01" min="0" value="0" placeholder="0 for new assets">
                <div class="text-muted" style="font-size:11px">For existing assets being entered</div>
            </div>
        </div>
    </div>
</div>

<!-- Depreciation Settings -->
<div class="card mb-3">
    <div class="card-header"><strong><i class="fas fa-chart-line me-1"></i>Depreciation</strong></div>
    <div class="card-body">
        <div class="row g-3">
            <div class="col-md-4">
                <label class="form-label small">Method <span class="text-danger">*</span></label>
                <select name="depreciation_method" id="depMethod" class="form-select form-select-sm" onchange="updatePreview()">
                    <option value="straight_line">SLM — Straight Line Method</option>
                    <option value="declining_balance">WDV — Declining Balance</option>
                    <option value="none">None (No Depreciation)</option>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label small">Useful Life (Years) <span class="text-danger">*</span></label>
                <input type="number" name="useful_life_years" id="usefulLife" class="form-control form-control-sm"
                       min="1" max="100" value="5" oninput="updatePreview()">
            </div>
            <div class="col-md-5">
                <!-- Live Preview Card -->
                <div class="card bg-light h-100">
                    <div class="card-body p-2">
                        <div class="small text-muted">Annual Depreciation (Year 1):</div>
                        <div class="fw-bold text-primary fs-5" id="annualDep">—</div>
                        <div class="small text-muted" id="depNote"></div>
                    </div>
                </div>
            </div>
        </div>

        <!-- 5-year preview table -->
        <div class="mt-3" id="depPreview" style="display:none">
            <div class="small fw-semibold mb-2 text-muted">Depreciation Preview (first 5 years):</div>
            <table class="table table-sm table-bordered" style="font-size:12px">
                <thead class="table-dark">
                    <tr>
                        <th>Year</th>
                        <th class="text-end">Opening</th>
                        <th class="text-end">Dep.</th>
                        <th class="text-end">Accum. Dep.</th>
                        <th class="text-end">Closing Value</th>
                    </tr>
                </thead>
                <tbody id="depPreviewBody"></tbody>
            </table>
        </div>
    </div>
</div>

<div class="d-flex gap-2">
    <button type="button" class="btn btn-primary" onclick="submitAsset()">
        <i class="fas fa-save me-1"></i>Save Asset
    </button>
    <a href="index.php" class="btn btn-outline-secondary">Cancel</a>
</div>
</form>

<script>
function applyCategory() {
    const sel = document.getElementById('catSelect');
    const opt = sel.options[sel.selectedIndex];
    if (!opt.value) return;
    document.getElementById('depMethod').value  = opt.dataset.method || 'straight_line';
    document.getElementById('usefulLife').value = opt.dataset.life  || 5;
    updatePreview();
}

function updatePreview() {
    const cost    = parseFloat(document.getElementById('purchCost').value) || 0;
    const salvage = parseFloat(document.getElementById('salvageVal').value) || 0;
    const life    = parseFloat(document.getElementById('usefulLife').value) || 5;
    const method  = document.getElementById('depMethod').value;

    if (!cost || method === 'none') {
        document.getElementById('annualDep').textContent = '—';
        document.getElementById('depPreview').style.display = 'none';
        return;
    }

    let dep1 = 0;
    if (method === 'straight_line') {
        dep1 = (cost - salvage) / life;
        document.getElementById('depNote').textContent = `(${cost} − ${salvage}) ÷ ${life} years`;
    } else {
        const rate = 2 / life;
        dep1 = (cost - salvage) * rate;
        document.getElementById('depNote').textContent = `Book Value × ${(rate*100).toFixed(1)}% (2/Life rule)`;
    }

    document.getElementById('annualDep').textContent = dep1.toFixed(2);

    // Build preview table (5 years)
    const tbody = document.getElementById('depPreviewBody');
    tbody.innerHTML = '';
    let bv = cost, accum = 0;
    const rows = Math.min(life, 5);
    for (let y = 1; y <= rows; y++) {
        let dep = method === 'straight_line'
            ? (cost - salvage) / life
            : Math.max(0, (bv - salvage) * (2 / life));
        dep   = Math.min(dep, Math.max(0, bv - salvage));
        accum += dep;
        const closing = Math.max(salvage, bv - dep);
        const opening = bv;
        bv = closing;
        tbody.innerHTML += `<tr>
            <td>Year ${y}</td>
            <td class="text-end">${opening.toFixed(2)}</td>
            <td class="text-end text-danger">${dep.toFixed(2)}</td>
            <td class="text-end">${accum.toFixed(2)}</td>
            <td class="text-end fw-semibold">${closing.toFixed(2)}</td>
        </tr>`;
        if (closing <= salvage + 0.01) break;
    }
    if (life > 5) {
        tbody.innerHTML += `<tr class="table-info"><td colspan="5" class="text-center small">… ${life-5} more years after saving</td></tr>`;
    }
    document.getElementById('depPreview').style.display = 'block';
}

function submitAsset() {
    const form = document.getElementById('assetForm');
    if (!form.checkValidity()) { form.reportValidity(); return; }
    const fd = new FormData(form);
    fetch('', {method:'POST', body:fd})
        .then(r=>r.json()).then(d=>{
            if (d.ok) { alert(d.msg); window.location.href = d.redirect; }
            else alert('Error: ' + d.msg);
        });
}
</script>

<?php include BASE_PATH . 'templates/footer.php'; ?>
