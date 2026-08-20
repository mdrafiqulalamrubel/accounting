<?php
/**
 * modules/cost_centre/index.php  —  Cost Centre Management
 */
require_once '../../config/config.php';

Auth::check();
$companyId = Auth::companyId();
$pageTitle = 'Cost Centres';

// ── AJAX ─────────────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'save') {
            $id   = (int)($_POST['id'] ?? 0);
            $name = trim($_POST['name'] ?? '');
            if (!$name) throw new Exception('Name is required.');

            // Unique code check
            if (!empty($_POST['code'])) {
                $dup = Database::fetchOne(
                    'SELECT id FROM cost_centres WHERE company_id=? AND code=? AND id!=?',
                    [$companyId, trim($_POST['code']), $id]
                );
                if ($dup) throw new Exception('Code already in use.');
            }

            if ($id) {
                Database::execute(
                    'UPDATE cost_centres SET name=?,code=?,parent_id=?,centre_type=?,is_active=?
                     WHERE id=? AND company_id=?',
                    [
                        $name,
                        trim($_POST['code'] ?? '') ?: null,
                        (int)($_POST['parent_id'] ?? 0) ?: null,
                        $_POST['centre_type'] ?? 'cost',
                        (int)($_POST['is_active'] ?? 1),
                        $id, $companyId,
                    ]
                );
                echo json_encode(['ok' => true, 'msg' => 'Cost centre updated.']);
            } else {
                $newId = Database::execute(
                    'INSERT INTO cost_centres (company_id,name,code,parent_id,centre_type,is_active)
                     VALUES (?,?,?,?,?,?)',
                    [
                        $companyId,
                        $name,
                        trim($_POST['code'] ?? '') ?: null,
                        (int)($_POST['parent_id'] ?? 0) ?: null,
                        $_POST['centre_type'] ?? 'cost',
                        (int)($_POST['is_active'] ?? 1),
                    ]
                );
                echo json_encode(['ok' => true, 'id' => $newId, 'msg' => 'Cost centre created.']);
            }

        } elseif ($action === 'get') {
            $cc = Database::fetchOne(
                'SELECT * FROM cost_centres WHERE id=? AND company_id=?',
                [(int)$_POST['id'], $companyId]
            );
            echo json_encode($cc ?: ['ok' => false]);

        } elseif ($action === 'delete') {
            $id    = (int)$_POST['id'];
            // Check children
            $kids  = Database::fetchOne('SELECT COUNT(*) AS c FROM cost_centres WHERE parent_id=?', [$id]);
            if ($kids['c'] > 0) throw new Exception('Cannot delete: has sub-cost-centres.');
            // Check usage in journal lines
            $used  = Database::fetchOne('SELECT COUNT(*) AS c FROM journal_lines WHERE cost_centre_id=?', [$id]);
            if ($used['c'] > 0) throw new Exception('Cannot delete: used in journal entries.');
            Database::execute('DELETE FROM cost_centres WHERE id=? AND company_id=?', [$id, $companyId]);
            echo json_encode(['ok' => true, 'msg' => 'Cost centre deleted.']);

        } elseif ($action === 'ledger') {
            // Get all journal lines for a cost centre with totals
            $ccId     = (int)$_POST['cc_id'];
            $fromDate = $_POST['from_date'] ?? date('Y-m-01');
            $toDate   = $_POST['to_date']   ?? date('Y-m-t');
            $rows     = Database::fetchAll(
                'SELECT je.entry_date, je.voucher_no, je.voucher_type,
                        jl.dr_amount, jl.cr_amount, jl.narration AS line_nar,
                        je.narration AS je_nar,
                        acc.name AS account_name, acc.code AS account_code
                 FROM journal_lines jl
                 JOIN journal_entries je  ON je.id  = jl.journal_entry_id
                 JOIN chart_of_accounts acc ON acc.id = jl.account_id
                 WHERE jl.cost_centre_id = ?
                   AND je.company_id     = ?
                   AND je.status         = "posted"
                   AND je.entry_date BETWEEN ? AND ?
                 ORDER BY je.entry_date, je.id',
                [$ccId, $companyId, $fromDate, $toDate]
            );
            $totalDr = array_sum(array_column($rows,'dr_amount'));
            $totalCr = array_sum(array_column($rows,'cr_amount'));
            echo json_encode(['ok'=>true,'rows'=>$rows,'total_dr'=>$totalDr,'total_cr'=>$totalCr]);

        } else {
            echo json_encode(['ok' => false, 'msg' => 'Unknown action.']);
        }
    } catch (Exception $e) {
        echo json_encode(['ok' => false, 'msg' => $e->getMessage()]);
    }
    exit;
}

// ── Build tree ────────────────────────────────────────────────────────────────
$allCCs = Database::fetchAll(
    'SELECT cc.*, p.name AS parent_name,
            (SELECT COUNT(*) FROM journal_lines jl WHERE jl.cost_centre_id = cc.id) AS txn_count
     FROM cost_centres cc
     LEFT JOIN cost_centres p ON p.id = cc.parent_id
     WHERE cc.company_id = ?
     ORDER BY cc.name',
    [$companyId]
);

// Build id=>node map then tree
$map = [];
foreach ($allCCs as $cc) { $cc['children'] = []; $map[$cc['id']] = $cc; }
$tree = [];
foreach ($map as $id => &$node) {
    if ($node['parent_id'] && isset($map[$node['parent_id']])) {
        $map[$node['parent_id']]['children'][] = &$node;
    } else {
        $tree[] = &$node;
    }
}
unset($node);

$typeConfig = [
    'cost'   => ['Cost Centre',   'primary'],
    'profit' => ['Profit Centre', 'success'],
    'both'   => ['Both',          'info'],
];

include '../../templates/header.php';
?>

<div class="page-header">
    <h1><i class="fas fa-sitemap me-2 text-primary"></i>Cost Centres</h1>
    <button class="btn btn-primary btn-sm" onclick="openCCModal()">
        <i class="fas fa-plus me-1"></i>New Cost Centre
    </button>
</div>

<!-- Summary -->
<div class="row g-3 mb-3">
    <div class="col-sm-3">
        <div class="summary-card blue">
            <div class="label">Total Cost Centres</div>
            <div class="value"><?= count($allCCs) ?></div>
        </div>
    </div>
    <div class="col-sm-3">
        <div class="summary-card green">
            <div class="label">Active</div>
            <div class="value"><?= count(array_filter($allCCs, fn($c) => $c['is_active'])) ?></div>
        </div>
    </div>
    <div class="col-sm-3">
        <div class="summary-card blue">
            <div class="label">Used in Transactions</div>
            <div class="value"><?= count(array_filter($allCCs, fn($c) => $c['txn_count'] > 0)) ?></div>
        </div>
    </div>
</div>

<div class="card shadow-sm">
    <div class="table-responsive">
        <table class="table table-hover table-sm mb-0" id="ccTable">
            <thead class="table-dark">
                <tr>
                    <th>Code</th>
                    <th>Cost Centre Name</th>
                    <th>Parent</th>
                    <th class="text-center">Type</th>
                    <th class="text-center">Transactions</th>
                    <th class="text-center">Status</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($allCCs)): ?>
            <tr><td colspan="7" class="text-center text-muted py-4">
                No cost centres found. <a href="#" onclick="openCCModal()">Create one</a>.
            </td></tr>
            <?php else: ?>
            <?php
            function renderCCTree(array $nodes, int $depth = 0): void {
                foreach ($nodes as $cc):
                    global $typeConfig;
                    [$tLabel, $tColor] = $typeConfig[$cc['centre_type']] ?? [$cc['centre_type'], 'secondary'];
                    $indent = $depth * 20;
            ?>
            <tr class="<?= !$cc['is_active'] ? 'table-secondary text-muted' : '' ?>">
                <td><code class="small text-secondary"><?= htmlspecialchars($cc['code'] ?? '—') ?></code></td>
                <td>
                    <span style="padding-left:<?= $indent ?>px">
                        <?php if ($depth > 0): ?><i class="fas fa-level-up-alt fa-rotate-90 text-muted me-1" style="font-size:11px"></i><?php endif; ?>
                        <?php if (!empty($cc['children'])): ?>
                        <i class="fas fa-folder text-warning me-1" style="font-size:12px"></i>
                        <?php else: ?>
                        <i class="fas fa-tag text-info me-1" style="font-size:12px"></i>
                        <?php endif; ?>
                        <strong><?= htmlspecialchars($cc['name']) ?></strong>
                    </span>
                </td>
                <td class="text-muted small"><?= htmlspecialchars($cc['parent_name'] ?? '—') ?></td>
                <td class="text-center">
                    <span class="badge bg-<?= $tColor ?>"><?= $tLabel ?></span>
                </td>
                <td class="text-center">
                    <?php if ($cc['txn_count'] > 0): ?>
                    <button class="btn btn-link btn-sm p-0 text-primary"
                            onclick="openLedger(<?= $cc['id'] ?>, '<?= addslashes($cc['name']) ?>')">
                        <?= $cc['txn_count'] ?> entries
                    </button>
                    <?php else: ?>
                    <span class="text-muted">—</span>
                    <?php endif; ?>
                </td>
                <td class="text-center">
                    <span class="badge bg-<?= $cc['is_active'] ? 'success' : 'secondary' ?>">
                        <?= $cc['is_active'] ? 'Active' : 'Inactive' ?>
                    </span>
                </td>
                <td class="text-end pe-2">
                    <button class="btn btn-link btn-sm p-0 me-1 text-primary"
                            onclick="editCC(<?= $cc['id'] ?>)" title="Edit">
                        <i class="fas fa-edit"></i>
                    </button>
                    <button class="btn btn-link btn-sm p-0 me-1 text-success"
                            onclick="openCCModal(<?= $cc['id'] ?>)" title="Add Sub-Centre">
                        <i class="fas fa-plus-circle"></i>
                    </button>
                    <button class="btn btn-link btn-sm p-0 text-danger"
                            onclick="deleteCC(<?= $cc['id'] ?>, '<?= addslashes($cc['name']) ?>')"
                            title="Delete">
                        <i class="fas fa-trash-alt"></i>
                    </button>
                </td>
            </tr>
            <?php
                    if (!empty($cc['children'])) renderCCTree($cc['children'], $depth + 1);
                endforeach;
            }
            renderCCTree($tree);
            ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- ── Cost Centre Modal ──────────────────────────────────────────────────── -->
<div class="modal fade" id="ccModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title" id="ccModalTitle">
                    <i class="fas fa-sitemap me-2"></i>New Cost Centre
                </h5>
                <button class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="ccId">
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">Code</label>
                        <input type="text" id="ccCode" class="form-control" placeholder="CC-001">
                    </div>
                    <div class="col-md-8">
                        <label class="form-label fw-semibold">Name <span class="text-danger">*</span></label>
                        <input type="text" id="ccName" class="form-control" placeholder="e.g. Production Department">
                    </div>
                    <div class="col-12">
                        <label class="form-label fw-semibold">Parent Cost Centre</label>
                        <select id="ccParent" class="form-select">
                            <option value="">— None (Root) —</option>
                            <?php foreach ($allCCs as $cc): ?>
                            <option value="<?= $cc['id'] ?>"><?= htmlspecialchars($cc['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Centre Type</label>
                        <select id="ccType" class="form-select">
                            <option value="cost">Cost Centre</option>
                            <option value="profit">Profit Centre</option>
                            <option value="both">Both</option>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Status</label>
                        <select id="ccActive" class="form-select">
                            <option value="1">Active</option>
                            <option value="0">Inactive</option>
                        </select>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button class="btn btn-primary" onclick="saveCC()">
                    <i class="fas fa-save me-1"></i>Save
                </button>
            </div>
        </div>
    </div>
</div>

<!-- ── CC Ledger Modal ────────────────────────────────────────────────────── -->
<div class="modal fade" id="ccLedgerModal" tabindex="-1">
    <div class="modal-dialog modal-xl">
        <div class="modal-content">
            <div class="modal-header bg-dark text-white">
                <h5 class="modal-title" id="ccLedgerTitle">Cost Centre Ledger</h5>
                <button class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-2 mb-3">
                    <div class="col-md-3">
                        <input type="date" id="ledgerFrom" class="form-control form-control-sm"
                               value="<?= date('Y-m-01') ?>" onchange="refreshLedger()">
                    </div>
                    <div class="col-md-3">
                        <input type="date" id="ledgerTo" class="form-control form-control-sm"
                               value="<?= date('Y-m-t') ?>" onchange="refreshLedger()">
                    </div>
                </div>
                <div id="ccLedgerContent">
                    <p class="text-muted text-center">Loading…</p>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
const CC_URL = window.location.pathname;

// Lazy modal getters — Bootstrap JS loads in footer.php AFTER this <script> block
function getCCModal()     { return bootstrap.Modal.getOrCreateInstance(document.getElementById('ccModal')); }
function getLedModal()    { return bootstrap.Modal.getOrCreateInstance(document.getElementById('ccLedgerModal')); }

let currentLedgerCC = null;

function openCCModal(parentId) {
    parentId = parentId || '';
    document.getElementById('ccId').value      = '';
    document.getElementById('ccCode').value    = '';
    document.getElementById('ccName').value    = '';
    document.getElementById('ccParent').value  = parentId;
    document.getElementById('ccType').value    = 'cost';
    document.getElementById('ccActive').value  = '1';
    document.getElementById('ccModalTitle').innerHTML = '<i class="fas fa-sitemap me-2"></i>New Cost Centre';
    getCCModal().show();
}

function editCC(id) {
    fetch(CC_URL, {method: 'POST', body: new URLSearchParams({action: 'get', id: id})})
    .then(function(r) { return r.json(); })
    .then(function(cc) {
        if (!cc || cc.ok === false) { showToast('Not found.', 'danger'); return; }
        document.getElementById('ccId').value     = cc.id;
        document.getElementById('ccCode').value   = cc.code || '';
        document.getElementById('ccName').value   = cc.name;
        document.getElementById('ccParent').value = cc.parent_id || '';
        document.getElementById('ccType').value   = cc.centre_type;
        document.getElementById('ccActive').value = cc.is_active;
        document.getElementById('ccModalTitle').innerHTML = '<i class="fas fa-edit me-2"></i>Edit: ' + cc.name;
        getCCModal().show();
    })
    .catch(function() { showToast('Network error.', 'danger'); });
}

function saveCC() {
    const name = document.getElementById('ccName').value.trim();
    if (!name) { showToast('Name is required.', 'warning'); document.getElementById('ccName').focus(); return; }

    const btn = document.querySelector('#ccModal .btn-primary');
    if (btn) { btn.disabled = true; btn.textContent = 'Saving…'; }

    fetch(CC_URL, {method: 'POST', body: new URLSearchParams({
        action:      'save',
        id:          document.getElementById('ccId').value,
        name:        name,
        code:        document.getElementById('ccCode').value,
        parent_id:   document.getElementById('ccParent').value,
        centre_type: document.getElementById('ccType').value,
        is_active:   document.getElementById('ccActive').value,
    })})
    .then(function(r) { return r.json(); })
    .then(function(res) {
        showToast(res.msg, res.ok ? 'success' : 'danger');
        if (res.ok) { getCCModal().hide(); setTimeout(function() { location.reload(); }, 700); }
    })
    .catch(function() { showToast('Network error.', 'danger'); })
    .finally(function() { if (btn) { btn.disabled = false; btn.innerHTML = '<i class="fas fa-save me-1"></i>Save'; } });
}

function deleteCC(id, name) {
    if (!confirm('Delete cost centre "' + name + '"?')) return;
    fetch(CC_URL, {method: 'POST', body: new URLSearchParams({action: 'delete', id: id})})
    .then(function(r) { return r.json(); })
    .then(function(res) {
        showToast(res.msg, res.ok ? 'success' : 'danger');
        if (res.ok) setTimeout(function() { location.reload(); }, 700);
    })
    .catch(function() { showToast('Network error.', 'danger'); });
}

// ── Ledger ──────────────────────────────────────────────────────────────────
function openLedger(ccId, name) {
    currentLedgerCC = ccId;
    document.getElementById('ccLedgerTitle').textContent = 'Cost Centre Ledger: ' + name;
    refreshLedger();
    getLedModal().show();
}

function refreshLedger() {
    if (!currentLedgerCC) return;
    const from = document.getElementById('ledgerFrom').value;
    const to   = document.getElementById('ledgerTo').value;
    fetch(CC_URL, {method:'POST', body: new URLSearchParams({
        action:'ledger', cc_id:currentLedgerCC, from_date:from, to_date:to
    })})
    .then(r=>r.json())
    .then(res => {
        if (!res.ok) { document.getElementById('ccLedgerContent').innerHTML = '<p class="text-danger">'+res.msg+'</p>'; return; }
        if (!res.rows.length) {
            document.getElementById('ccLedgerContent').innerHTML = '<p class="text-muted text-center py-3">No transactions in this period.</p>';
            return;
        }
        let html = `<table class="table table-sm stmt-table">
            <thead><tr>
                <th>Date</th><th>Voucher No</th><th>Account</th><th>Narration</th>
                <th class="text-end">Debit</th><th class="text-end">Credit</th>
            </tr></thead><tbody>`;
        res.rows.forEach(r => {
            html += `<tr>
                <td>${r.entry_date}</td>
                <td>${r.voucher_no}</td>
                <td>${r.account_name} <code class="text-secondary small">${r.account_code}</code></td>
                <td class="text-muted small">${r.line_nar || r.je_nar || ''}</td>
                <td class="text-end dr">${r.dr_amount > 0 ? parseFloat(r.dr_amount).toFixed(2) : '—'}</td>
                <td class="text-end cr">${r.cr_amount > 0 ? parseFloat(r.cr_amount).toFixed(2) : '—'}</td>
            </tr>`;
        });
        html += `</tbody><tfoot><tr>
            <td colspan="4" class="text-end fw-bold">Total</td>
            <td class="text-end fw-bold dr">${parseFloat(res.total_dr).toFixed(2)}</td>
            <td class="text-end fw-bold cr">${parseFloat(res.total_cr).toFixed(2)}</td>
        </tr></tfoot></table>`;
        document.getElementById('ccLedgerContent').innerHTML = html;
    });
}
</script>

<?php include '../../templates/footer.php'; ?>
