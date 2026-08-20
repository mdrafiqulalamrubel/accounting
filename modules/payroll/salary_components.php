<?php
/**
 * modules/payroll/salary_components.php — Salary Components Master
 */
require_once dirname(__DIR__, 2) . '/config/config.php';
Auth::check();
$companyId = Auth::companyId();
$pageTitle = 'Salary Components';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    $action = $_POST['action'] ?? '';
    if ($action === 'create') {
        try {
            $id = Database::execute(
                'INSERT INTO salary_components
                 (company_id, name, code, component_type, calc_type, calc_basis,
                  value, is_taxable, is_pf_applicable, is_esi_applicable, is_active)
                 VALUES (?,?,?,?,?,?,?,?,?,?,1)',
                [
                    $companyId,
                    trim($_POST['name']),
                    strtoupper(trim($_POST['code'])),
                    $_POST['component_type'],
                    $_POST['calc_type'],
                    $_POST['calc_basis'] ?: null,
                    (float)($_POST['value'] ?? 0),
                    (int)($_POST['is_taxable'] ?? 0),
                    (int)($_POST['is_pf_applicable'] ?? 0),
                    (int)($_POST['is_esi_applicable'] ?? 0),
                ]
            );
            echo json_encode(['ok' => true, 'id' => $id, 'msg' => 'Component created.']);
        } catch (Exception $e) {
            echo json_encode(['ok' => false, 'msg' => $e->getMessage()]);
        }
        exit;
    }
    if ($action === 'update') {
        try {
            Database::execute(
                'UPDATE salary_components
                 SET name=?, code=?, component_type=?, calc_type=?, calc_basis=?,
                     value=?, is_taxable=?, is_pf_applicable=?, is_esi_applicable=?, is_active=?
                 WHERE id=? AND company_id=?',
                [
                    trim($_POST['name']),
                    strtoupper(trim($_POST['code'])),
                    $_POST['component_type'],
                    $_POST['calc_type'],
                    $_POST['calc_basis'] ?: null,
                    (float)($_POST['value'] ?? 0),
                    (int)($_POST['is_taxable'] ?? 0),
                    (int)($_POST['is_pf_applicable'] ?? 0),
                    (int)($_POST['is_esi_applicable'] ?? 0),
                    (int)($_POST['is_active'] ?? 1),
                    (int)$_POST['id'], $companyId,
                ]
            );
            echo json_encode(['ok' => true, 'msg' => 'Updated.']);
        } catch (Exception $e) {
            echo json_encode(['ok' => false, 'msg' => $e->getMessage()]);
        }
        exit;
    }
    if ($action === 'get') {
        echo json_encode(Database::fetchOne('SELECT * FROM salary_components WHERE id=? AND company_id=?', [(int)$_POST['id'], $companyId]));
        exit;
    }
    echo json_encode(['ok'=>false,'msg'=>'Unknown.']); exit;
}

$components = Database::fetchAll(
    'SELECT * FROM salary_components WHERE company_id=? ORDER BY component_type, name',
    [$companyId]
);

$typeGroups = ['earning'=>[], 'deduction'=>[], 'employer_contribution'=>[]];
foreach ($components as $c) { $typeGroups[$c['component_type']][] = $c; }
$typeLabels = ['earning'=>'Earnings','deduction'=>'Deductions','employer_contribution'=>'Employer Contributions'];
$typeColors = ['earning'=>'success','deduction'=>'danger','employer_contribution'=>'warning'];

include BASE_PATH . 'templates/header.php';
?>

<div class="page-header">
    <h1><i class="fas fa-list me-2 text-info"></i>Salary Components</h1>
    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#compModal">
        <i class="fas fa-plus"></i> New Component
    </button>
</div>

<?php foreach ($typeGroups as $type => $comps): ?>
<div class="card mb-3">
    <div class="card-header bg-<?= $typeColors[$type] ?> text-white">
        <strong><?= $typeLabels[$type] ?></strong>
        <span class="badge bg-white text-<?= $typeColors[$type] ?> ms-2"><?= count($comps) ?></span>
    </div>
    <div class="card-body p-0">
        <table class="stmt-table">
            <thead>
                <tr>
                    <th>Name</th><th style="width:80px">Code</th>
                    <th style="width:90px">Calc Type</th>
                    <th style="width:80px">Basis</th>
                    <th style="width:80px" class="text-end">Value / %</th>
                    <th style="width:60px" class="text-center">Taxable</th>
                    <th style="width:50px" class="text-center">PF</th>
                    <th style="width:50px" class="text-center">ESI</th>
                    <th style="width:60px" class="text-center">Active</th>
                    <th style="width:70px" class="text-center">Edit</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($comps)): ?>
            <tr><td colspan="10" class="text-center text-muted py-2">None yet.</td></tr>
            <?php else: ?>
            <?php foreach ($comps as $c): ?>
            <tr>
                <td class="fw-medium"><?= htmlspecialchars($c['name']) ?></td>
                <td><code><?= htmlspecialchars($c['code']) ?></code></td>
                <td><span class="badge bg-secondary"><?= $c['calc_type'] ?></span></td>
                <td class="text-muted small"><?= htmlspecialchars($c['calc_basis'] ?? '—') ?></td>
                <td class="text-end"><?= $c['value'] > 0 ? ($c['calc_type']==='percentage' ? $c['value'].'%' : number_format($c['value'],2)) : '—' ?></td>
                <td class="text-center"><?= $c['is_taxable'] ? '<i class="fas fa-check text-success"></i>' : '—' ?></td>
                <td class="text-center"><?= $c['is_pf_applicable'] ? '<i class="fas fa-check text-success"></i>' : '—' ?></td>
                <td class="text-center"><?= $c['is_esi_applicable'] ? '<i class="fas fa-check text-success"></i>' : '—' ?></td>
                <td class="text-center">
                    <span class="badge bg-<?= $c['is_active']?'success':'secondary' ?>"><?= $c['is_active']?'Yes':'No' ?></span>
                </td>
                <td class="text-center">
                    <button class="btn btn-outline-primary btn-xs" onclick="editComp(<?= $c['id'] ?>)">
                        <i class="fas fa-edit"></i>
                    </button>
                </td>
            </tr>
            <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endforeach; ?>

<!-- Component Modal -->
<div class="modal fade" id="compModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="compModalTitle">New Salary Component</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="compId">
                <div class="row g-3">
                    <div class="col-md-7">
                        <label class="form-label small">Component Name *</label>
                        <input type="text" id="compName" class="form-control form-control-sm">
                    </div>
                    <div class="col-md-5">
                        <label class="form-label small">Code * (UPPERCASE)</label>
                        <input type="text" id="compCode" class="form-control form-control-sm"
                               maxlength="20" oninput="this.value=this.value.toUpperCase()">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small">Type</label>
                        <select id="compType" class="form-select form-select-sm">
                            <option value="earning">Earning</option>
                            <option value="deduction">Deduction</option>
                            <option value="employer_contribution">Employer Contribution</option>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small">Calc Type</label>
                        <select id="compCalcType" class="form-select form-select-sm" onchange="toggleBasis()">
                            <option value="fixed">Fixed Amount</option>
                            <option value="percentage">Percentage</option>
                            <option value="formula">Formula</option>
                        </select>
                    </div>
                    <div class="col-md-4" id="basisRow">
                        <label class="form-label small">Basis (for %)</label>
                        <select id="compBasis" class="form-select form-select-sm">
                            <option value="">—</option>
                            <option value="BASIC">Basic Salary</option>
                            <option value="GROSS">Gross Salary</option>
                            <option value="CTC">CTC</option>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small">Value / %</label>
                        <input type="number" id="compValue" class="form-control form-control-sm"
                               value="0" step="0.01" min="0">
                    </div>
                    <div class="col-md-3">
                        <div class="form-check mt-4">
                            <input class="form-check-input" type="checkbox" id="compTaxable">
                            <label class="form-check-label small" for="compTaxable">Taxable</label>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="form-check mt-4">
                            <input class="form-check-input" type="checkbox" id="compPf">
                            <label class="form-check-label small" for="compPf">PF Applicable</label>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="form-check mt-4">
                            <input class="form-check-input" type="checkbox" id="compEsi">
                            <label class="form-check-label small" for="compEsi">ESI Applicable</label>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="form-check mt-4">
                            <input class="form-check-input" type="checkbox" id="compActive" checked>
                            <label class="form-check-label small" for="compActive">Active</label>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-primary btn-sm" onclick="saveComp()"><i class="fas fa-save"></i> Save</button>
                <button class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
            </div>
        </div>
    </div>
</div>


<script>
let compModal;
function getCompModal() {
    if (!compModal) compModal = new bootstrap.Modal(document.getElementById('compModal'));
    return compModal;
}

function toggleBasis() {
    const t = document.getElementById('compCalcType').value;
    document.getElementById('basisRow').style.display = t==='percentage' ? '' : 'none';
}
toggleBasis();

function editComp(id) {
    fetch('salary_components.php', {
        method:'POST', headers:{'Content-Type':'application/x-www-form-urlencoded'},
        body: new URLSearchParams({action:'get', id})
    }).then(r=>r.json()).then(c => {
        if (!c?.id) return;
        document.getElementById('compId').value        = c.id;
        document.getElementById('compName').value      = c.name;
        document.getElementById('compCode').value      = c.code;
        document.getElementById('compType').value      = c.component_type;
        document.getElementById('compCalcType').value  = c.calc_type;
        document.getElementById('compBasis').value     = c.calc_basis || '';
        document.getElementById('compValue').value     = c.value || '0';
        document.getElementById('compTaxable').checked = !!parseInt(c.is_taxable);
        document.getElementById('compPf').checked      = !!parseInt(c.is_pf_applicable);
        document.getElementById('compEsi').checked     = !!parseInt(c.is_esi_applicable);
        document.getElementById('compActive').checked  = !!parseInt(c.is_active);
        document.getElementById('compModalTitle').textContent = 'Edit Component';
        toggleBasis();
        getCompModal().show();
    });
}

function saveComp() {
    const id = document.getElementById('compId').value;
    fetch('salary_components.php', {
        method:'POST', headers:{'Content-Type':'application/x-www-form-urlencoded'},
        body: new URLSearchParams({
            action:           id ? 'update' : 'create', id,
            name:             document.getElementById('compName').value,
            code:             document.getElementById('compCode').value,
            component_type:   document.getElementById('compType').value,
            calc_type:        document.getElementById('compCalcType').value,
            calc_basis:       document.getElementById('compBasis').value,
            value:            document.getElementById('compValue').value,
            is_taxable:       document.getElementById('compTaxable').checked ? 1 : 0,
            is_pf_applicable: document.getElementById('compPf').checked ? 1 : 0,
            is_esi_applicable:document.getElementById('compEsi').checked ? 1 : 0,
            is_active:        document.getElementById('compActive').checked ? 1 : 0,
        })
    }).then(r=>r.json()).then(res => {
        showToast(res.msg, res.ok?'success':'danger');
        if (res.ok) { getCompModal().hide(); location.reload(); }
    });
}

document.getElementById('compModal').addEventListener('show.bs.modal', e => {
    if (!e.relatedTarget) return;
    document.getElementById('compId').value = '';
    document.getElementById('compModalTitle').textContent = 'New Salary Component';
    ['compName','compCode'].forEach(i => document.getElementById(i).value='');
    document.getElementById('compType').value = 'earning';
    document.getElementById('compCalcType').value = 'fixed';
    document.getElementById('compBasis').value = '';
    document.getElementById('compValue').value = '0';
    ['compTaxable','compPf','compEsi'].forEach(i => document.getElementById(i).checked=false);
    document.getElementById('compActive').checked = true;
    toggleBasis();
});
</script>

<?php include BASE_PATH . 'templates/footer.php'; ?>
