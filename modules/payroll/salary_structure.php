<?php
/**
 * modules/payroll/salary_structure.php — Salary Structure Management
 */
require_once dirname(__DIR__, 2) . '/config/config.php';
require_once __DIR__ . '/Payroll.php';

Auth::check();
$companyId = Auth::companyId();
$pageTitle = 'Salary Structures';

// AJAX
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    $action = $_POST['action'] ?? '';

    if ($action === 'create_structure') {
        try {
            $id = Database::execute(
                'INSERT INTO salary_structures (company_id, name, is_active) VALUES (?,?,1)',
                [$companyId, trim($_POST['name'])]
            );
            echo json_encode(['ok' => true, 'id' => $id, 'msg' => 'Structure created.']);
        } catch (Exception $e) {
            echo json_encode(['ok' => false, 'msg' => $e->getMessage()]);
        }
        exit;
    }
    if ($action === 'update_structure') {
        try {
            Database::execute(
                'UPDATE salary_structures SET name=?, is_active=? WHERE id=? AND company_id=?',
                [trim($_POST['name']), (int)$_POST['is_active'], (int)$_POST['id'], $companyId]
            );
            echo json_encode(['ok' => true, 'msg' => 'Updated.']);
        } catch (Exception $e) {
            echo json_encode(['ok' => false, 'msg' => $e->getMessage()]);
        }
        exit;
    }
    if ($action === 'save_components') {
        try {
            $items = json_decode($_POST['items_json'] ?? '[]', true);
            Payroll::saveStructureComponents((int)$_POST['structure_id'], $items);
            echo json_encode(['ok' => true, 'msg' => 'Components saved.']);
        } catch (Exception $e) {
            echo json_encode(['ok' => false, 'msg' => $e->getMessage()]);
        }
        exit;
    }
    if ($action === 'get_components') {
        $comps = Payroll::getStructureComponents((int)$_POST['id']);
        echo json_encode($comps);
        exit;
    }

    echo json_encode(['ok' => false, 'msg' => 'Unknown action.']); exit;
}

$structures  = Payroll::getStructures($companyId);
$allComponents = Database::fetchAll(
    'SELECT * FROM salary_components WHERE company_id=? AND is_active=1 ORDER BY component_type, name',
    [$companyId]
);

// Group components by type
$compByType = ['earning'=>[], 'deduction'=>[], 'employer_contribution'=>[]];
foreach ($allComponents as $c) { $compByType[$c['component_type']][] = $c; }

include BASE_PATH . 'templates/header.php';
?>

<div class="page-header">
    <h1><i class="fas fa-layer-group me-2 text-success"></i>Salary Structures</h1>
    <div class="d-flex gap-2">
        <a href="salary_components.php" class="btn btn-outline-secondary btn-sm">
            <i class="fas fa-list"></i> Manage Components
        </a>
        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#ssModal">
            <i class="fas fa-plus"></i> New Structure
        </button>
    </div>
</div>

<div class="row g-3">
<?php foreach ($structures as $ss): ?>
<div class="col-md-4">
    <div class="card h-100">
        <div class="card-header d-flex justify-content-between align-items-center">
            <div>
                <strong><?= htmlspecialchars($ss['name']) ?></strong>
                <?php if (!$ss['is_active']): ?>
                <span class="badge bg-secondary ms-1">Inactive</span>
                <?php endif; ?>
            </div>
            <div class="btn-group btn-group-sm">
                <button class="btn btn-outline-primary btn-xs"
                        onclick="editStructure(<?= $ss['id'] ?>, '<?= addslashes($ss['name']) ?>', <?= $ss['is_active'] ?>)"
                        title="Edit Name">
                    <i class="fas fa-edit"></i>
                </button>
                <button class="btn btn-outline-success btn-xs"
                        onclick="manageComponents(<?= $ss['id'] ?>, '<?= addslashes($ss['name']) ?>')"
                        title="Manage Components">
                    <i class="fas fa-cogs"></i>
                </button>
            </div>
        </div>
        <div class="card-body py-2">
            <div class="row g-2 text-center mb-2">
                <div class="col-6">
                    <div class="text-muted small">Components</div>
                    <div class="fw-bold"><?= $ss['component_count'] ?></div>
                </div>
                <div class="col-6">
                    <div class="text-muted small">Employees</div>
                    <div class="fw-bold"><?= $ss['employee_count'] ?></div>
                </div>
            </div>
        </div>
        <div class="card-footer py-1 text-center">
            <button class="btn btn-sm btn-outline-primary w-100"
                    onclick="manageComponents(<?= $ss['id'] ?>, '<?= addslashes($ss['name']) ?>')">
                <i class="fas fa-cogs me-1"></i>Configure Components
            </button>
        </div>
    </div>
</div>
<?php endforeach; ?>
<?php if (empty($structures)): ?>
<div class="col-12">
    <div class="alert alert-info">No salary structures yet. Create one to start processing payroll.</div>
</div>
<?php endif; ?>
</div>

<!-- Create/Edit Structure Modal -->
<div class="modal fade" id="ssModal" tabindex="-1">
    <div class="modal-dialog modal-sm">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="ssModalTitle">New Salary Structure</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="ssId">
                <div class="mb-2">
                    <label class="form-label small">Structure Name <span class="text-danger">*</span></label>
                    <input type="text" id="ssName" class="form-control form-control-sm"
                           placeholder="e.g. Staff Grade A, Management">
                </div>
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" id="ssActive" checked>
                    <label class="form-check-label small" for="ssActive">Active</label>
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-primary btn-sm" onclick="saveStructure()">
                    <i class="fas fa-save"></i> Save
                </button>
                <button class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
            </div>
        </div>
    </div>
</div>

<!-- Component Manager Modal -->
<div class="modal fade" id="compModal" tabindex="-1">
    <div class="modal-dialog modal-xl">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="compModalTitle">Configure Components</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="compStructId">
                <div class="alert alert-info py-2 mb-3 small">
                    <i class="fas fa-info-circle me-1"></i>
                    Enter the monthly amount for each component. Leave 0 to use the default calculation.
                    Components with calc_type = percentage/formula will compute automatically during payroll.
                </div>

                <?php foreach (['earning'=>'Earnings (Credit)', 'deduction'=>'Deductions (Debit)', 'employer_contribution'=>'Employer Contributions'] as $type => $label): ?>
                <h6 class="mt-3 mb-2 text-<?= $type==='earning'?'success':($type==='deduction'?'danger':'warning') ?>">
                    <i class="fas fa-<?= $type==='earning'?'plus-circle':($type==='deduction'?'minus-circle':'building') ?> me-1"></i>
                    <?= $label ?>
                </h6>
                <table class="table table-sm table-bordered mb-3">
                    <thead class="table-light">
                        <tr>
                            <th style="width:40px"><input type="checkbox" class="form-check-input"
                                onchange="toggleTypeAll('<?= $type ?>', this)"></th>
                            <th>Component</th>
                            <th style="width:100px">Calc Type</th>
                            <th style="width:80px">Basis</th>
                            <th style="width:90px">Default %</th>
                            <th style="width:130px">Monthly Amount (₹)</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($compByType[$type] as $comp): ?>
                    <tr data-comp-type="<?= $type ?>">
                        <td class="text-center">
                            <input type="checkbox" class="form-check-input comp-check"
                                   data-comp-id="<?= $comp['id'] ?>"
                                   data-type="<?= $type ?>">
                        </td>
                        <td>
                            <div class="fw-medium"><?= htmlspecialchars($comp['name']) ?></div>
                            <small class="text-muted"><?= htmlspecialchars($comp['code']) ?></small>
                        </td>
                        <td><span class="badge bg-secondary"><?= $comp['calc_type'] ?></span></td>
                        <td class="text-muted small"><?= htmlspecialchars($comp['calc_basis'] ?? '—') ?></td>
                        <td class="text-muted small text-end">
                            <?= $comp['calc_type']==='percentage' ? $comp['value'].'%' : '—' ?>
                        </td>
                        <td>
                            <input type="number"
                                   class="form-control form-control-sm text-end comp-amount"
                                   data-comp-id="<?= $comp['id'] ?>"
                                   placeholder="0.00"
                                   min="0" step="0.01" value="">
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <?php endforeach; ?>
            </div>
            <div class="modal-footer">
                <button class="btn btn-primary btn-sm" onclick="saveComponents()">
                    <i class="fas fa-save"></i> Save Components
                </button>
                <button class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
            </div>
        </div>
    </div>
</div>

<script>
let ssModal, compModal;
function getSsModal() {
    if (!ssModal) ssModal = new bootstrap.Modal(document.getElementById('ssModal'));
    return ssModal;
}
function getCompModal() {
    if (!compModal) compModal = new bootstrap.Modal(document.getElementById('compModal'));
    return compModal;
}

function editStructure(id, name, active) {
    document.getElementById('ssId').value     = id;
    document.getElementById('ssName').value   = name;
    document.getElementById('ssActive').checked = !!active;
    document.getElementById('ssModalTitle').textContent = 'Edit Structure';
    getSsModal().show();
}

function saveStructure() {
    const id = document.getElementById('ssId').value;
    fetch('salary_structure.php', {
        method:'POST', headers:{'Content-Type':'application/x-www-form-urlencoded'},
        body: new URLSearchParams({
            action:     id ? 'update_structure' : 'create_structure',
            id,
            name:       document.getElementById('ssName').value,
            is_active:  document.getElementById('ssActive').checked ? 1 : 0,
        })
    }).then(r=>r.json()).then(res => {
        showToast(res.msg, res.ok?'success':'danger');
        if (res.ok) { getSsModal().hide(); location.reload(); }
    });
}

function manageComponents(id, name) {
    document.getElementById('compStructId').value = id;
    document.getElementById('compModalTitle').textContent = `Components — ${name}`;

    // Reset all
    document.querySelectorAll('.comp-check').forEach(c => c.checked = false);
    document.querySelectorAll('.comp-amount').forEach(a => a.value = '');

    // Load existing
    fetch('salary_structure.php', {
        method:'POST', headers:{'Content-Type':'application/x-www-form-urlencoded'},
        body: new URLSearchParams({action:'get_components', id})
    }).then(r=>r.json()).then(comps => {
        comps.forEach(comp => {
            const chk = document.querySelector(`.comp-check[data-comp-id="${comp.component_id}"]`);
            const amt = document.querySelector(`.comp-amount[data-comp-id="${comp.component_id}"]`);
            if (chk) chk.checked = true;
            if (amt && parseFloat(comp.monthly_amount) > 0) amt.value = parseFloat(comp.monthly_amount).toFixed(2);
        });
    });

    getCompModal().show();
}

function toggleTypeAll(type, master) {
    document.querySelectorAll(`.comp-check[data-type="${type}"]`).forEach(c => c.checked = master.checked);
}

function saveComponents() {
    const structId = document.getElementById('compStructId').value;
    const items    = [];
    document.querySelectorAll('.comp-check:checked').forEach(chk => {
        const compId = chk.dataset.compId;
        const amt    = document.querySelector(`.comp-amount[data-comp-id="${compId}"]`)?.value || '0';
        items.push({ component_id: parseInt(compId), monthly_amount: parseFloat(amt) || 0 });
    });

    fetch('salary_structure.php', {
        method:'POST', headers:{'Content-Type':'application/x-www-form-urlencoded'},
        body: new URLSearchParams({
            action:      'save_components',
            structure_id: structId,
            items_json:  JSON.stringify(items),
        })
    }).then(r=>r.json()).then(res => {
        showToast(res.msg, res.ok?'success':'danger');
        if (res.ok) { getCompModal().hide(); location.reload(); }
    });
}

document.getElementById('ssModal').addEventListener('show.bs.modal', e => {
    if (!e.relatedTarget) return;
    document.getElementById('ssId').value = '';
    document.getElementById('ssName').value = '';
    document.getElementById('ssActive').checked = true;
    document.getElementById('ssModalTitle').textContent = 'New Salary Structure';
});
</script>

<?php include BASE_PATH . 'templates/footer.php'; ?>
