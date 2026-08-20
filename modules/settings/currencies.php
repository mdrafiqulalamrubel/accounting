<?php
/**
 * modules/settings/currencies.php
 * Currency Management
 */
require_once '../../config/config.php';
Auth::check();
$companyId = Auth::companyId();
$pageTitle = 'Currencies';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    $action = $_POST['action'] ?? '';

    if ($action === 'save') {
        try {
            $id       = (int)($_POST['id'] ?? 0);
            $code     = strtoupper(trim($_POST['code'] ?? ''));
            $name     = trim($_POST['name'] ?? '');
            $symbol   = trim($_POST['symbol'] ?? '');
            $symPos   = $_POST['symbol_position'] ?? 'before';
            $dp       = (int)($_POST['decimal_places'] ?? 2);
            $thouSep  = $_POST['thousands_sep'] ?? ',';
            $decSep   = $_POST['decimal_sep'] ?? '.';
            $exchRate = (float)($_POST['exchange_rate'] ?? 1);
            $isBase   = (int)($_POST['is_base'] ?? 0);
            $isActive = (int)($_POST['is_active'] ?? 1);

            if (!$code || !$name || !$symbol) throw new Exception('Code, name and symbol are required.');

            if ($isBase) {
                Database::execute("UPDATE currencies SET is_base=0 WHERE company_id=?", [$companyId]);
            }

            if ($id) {
                Database::execute(
                    "UPDATE currencies SET code=?, name=?, symbol=?, symbol_position=?, decimal_places=?,
                     thousands_sep=?, decimal_sep=?, exchange_rate=?, is_base=?, is_active=? WHERE id=? AND company_id=?",
                    [$code,$name,$symbol,$symPos,$dp,$thouSep,$decSep,$exchRate,$isBase,$isActive,$id,$companyId]
                );
            } else {
                $exists = Database::fetchOne("SELECT id FROM currencies WHERE code=? AND company_id=?", [$code, $companyId]);
                if ($exists) throw new Exception("Currency code '$code' already exists.");
                Database::execute(
                    "INSERT INTO currencies (company_id,code,name,symbol,symbol_position,decimal_places,thousands_sep,decimal_sep,exchange_rate,is_base,is_active) VALUES (?,?,?,?,?,?,?,?,?,?,?)",
                    [$companyId,$code,$name,$symbol,$symPos,$dp,$thouSep,$decSep,$exchRate,$isBase,$isActive]
                );
            }
            echo json_encode(['ok' => true, 'msg' => 'Currency saved.']);
        } catch (Exception $e) {
            echo json_encode(['ok' => false, 'msg' => $e->getMessage()]);
        }
        exit;
    }
    echo json_encode(['ok' => false, 'msg' => 'Unknown action.']); exit;
}

$currencies = Currency::getActive($companyId);
include BASE_PATH . 'templates/header.php';
?>

<div class="page-header">
    <h1><i class="fas fa-coins me-2"></i>Currencies</h1>
    <button class="btn btn-primary" onclick="openModal(0)">
        <i class="fas fa-plus me-1"></i>Add Currency
    </button>
</div>

<div class="card">
    <div class="table-responsive">
        <table class="stmt-table">
            <thead>
                <tr>
                    <th>Code</th>
                    <th>Name</th>
                    <th>Symbol</th>
                    <th>Position</th>
                    <th>Decimals</th>
                    <th>Exchange Rate</th>
                    <th>Status</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($currencies as $c): ?>
                <tr>
                    <td><span class="badge bg-dark"><?= htmlspecialchars($c['code']) ?></span></td>
                    <td class="fw-semibold"><?= htmlspecialchars($c['name']) ?></td>
                    <td class="fw-bold fs-5"><?= htmlspecialchars($c['symbol']) ?></td>
                    <td class="small"><?= $c['symbol_position'] ?></td>
                    <td class="small"><?= $c['decimal_places'] ?></td>
                    <td><?= $c['is_base'] ? '<span class="badge bg-success">BASE</span>' : number_format((float)$c['exchange_rate'], 4) ?></td>
                    <td>
                        <?php if ($c['is_base']): ?>
                        <span class="badge bg-primary">Base Currency</span>
                        <?php elseif ($c['is_active']): ?>
                        <span class="badge bg-success">Active</span>
                        <?php else: ?>
                        <span class="badge bg-secondary">Inactive</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <button class="btn btn-xs btn-outline-primary"
                                data-json="<?= htmlspecialchars(json_encode($c), ENT_QUOTES, 'UTF-8') ?>"
                                onclick="openModal(this)">
                            <i class="fas fa-edit"></i> Edit
                        </button>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Modal -->
<div class="modal fade" id="curModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="curModalTitle">Add Currency</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <form id="curForm">
                    <input type="hidden" id="curId" name="id" value="0">
                    <input type="hidden" name="action" value="save">
                    <div class="row g-3">
                        <div class="col-md-3">
                            <label class="form-label small">Code <span class="text-danger">*</span></label>
                            <input type="text" name="code" id="cCode" class="form-control form-control-sm" placeholder="USD" maxlength="3" required>
                        </div>
                        <div class="col-md-5">
                            <label class="form-label small">Name <span class="text-danger">*</span></label>
                            <input type="text" name="name" id="cName" class="form-control form-control-sm" placeholder="US Dollar" required>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label small">Symbol <span class="text-danger">*</span></label>
                            <input type="text" name="symbol" id="cSymbol" class="form-control form-control-sm" placeholder="$" maxlength="5" required>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label small">Symbol Position</label>
                            <select name="symbol_position" id="cSymPos" class="form-select form-select-sm">
                                <option value="before">Before</option>
                                <option value="after">After</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small">Decimal Places</label>
                            <input type="number" name="decimal_places" id="cDp" class="form-control form-control-sm" value="2" min="0" max="4">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small">Thousands Separator</label>
                            <input type="text" name="thousands_sep" id="cTs" class="form-control form-control-sm" value="," maxlength="1">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small">Decimal Separator</label>
                            <input type="text" name="decimal_sep" id="cDs" class="form-control form-control-sm" value="." maxlength="1">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small">Exchange Rate (vs Base)</label>
                            <input type="number" name="exchange_rate" id="cRate" class="form-control form-control-sm" value="1" step="0.000001">
                        </div>
                        <div class="col-md-6">
                            <div class="form-check mt-3">
                                <input type="checkbox" name="is_base" id="cIsBase" class="form-check-input" value="1">
                                <label class="form-check-label small" for="cIsBase">Set as Base Currency</label>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-check mt-3">
                                <input type="checkbox" name="is_active" id="cIsActive" class="form-check-input" value="1" checked>
                                <label class="form-check-label small" for="cIsActive">Active</label>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary btn-sm" onclick="saveCur()">Save Currency</button>
            </div>
        </div>
    </div>
</div>

<script>
let curModal;
document.addEventListener('DOMContentLoaded', () => {
    curModal = new bootstrap.Modal(document.getElementById('curModal'));
});

function openModal(btnOrId, dataParam = null) {
    let id = 0;
    let data = dataParam;
    if (btnOrId instanceof HTMLElement) {
        try { data = JSON.parse(btnOrId.dataset.json || '{}'); } catch(e) { data = {}; }
        id = data?.id || 0;
    } else {
        id = btnOrId || 0;
    }
    document.getElementById('curId').value    = id || 0;
    document.getElementById('cCode').value    = data?.code || '';
    document.getElementById('cName').value    = data?.name || '';
    document.getElementById('cSymbol').value  = data?.symbol || '';
    document.getElementById('cSymPos').value  = data?.symbol_position || 'before';
    document.getElementById('cDp').value      = data?.decimal_places ?? 2;
    document.getElementById('cTs').value      = data?.thousands_sep || ',';
    document.getElementById('cDs').value      = data?.decimal_sep || '.';
    document.getElementById('cRate').value    = data?.exchange_rate || 1;
    document.getElementById('cIsBase').checked  = !!parseInt(data?.is_base || 0);
    document.getElementById('cIsActive').checked = !!parseInt(data?.is_active ?? 1);
    document.getElementById('curModalTitle').textContent = id ? 'Edit Currency' : 'Add Currency';
    curModal.show();
}

function saveCur() {
    const fd = new FormData(document.getElementById('curForm'));
    fd.set('is_base',   document.getElementById('cIsBase').checked   ? 1 : 0);
    fd.set('is_active', document.getElementById('cIsActive').checked ? 1 : 0);
    fetch('', {method:'POST', body:fd})
        .then(r=>r.json()).then(d=>{
            if (d.ok) { alert(d.msg); curModal.hide(); location.reload(); }
            else alert('Error: ' + d.msg);
        });
}
</script>

<?php include BASE_PATH . 'templates/footer.php'; ?>
