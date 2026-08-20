<?php
/**
 * modules/accounts/voucher_types.php
 * Custom Voucher Types & Numbering Series Management
 */
require_once dirname(__DIR__, 2) . '/config/config.php';
Auth::check();
$companyId = Auth::companyId();
$pageTitle = 'Custom Voucher Types & Series';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    $action = $_POST['action'] ?? '';

    if ($action === 'save') {
        try {
            $id = (int)($_POST['id'] ?? 0);
            $name = trim($_POST['name'] ?? '');
            $parent = $_POST['parent_type'] ?? 'sales';
            $numbering = $_POST['numbering_type'] ?? 'auto';
            $prefix = trim($_POST['prefix'] ?? '');
            $suffix = trim($_POST['suffix'] ?? '');
            $padding = max(3, (int)($_POST['zero_padding'] ?? 5));
            $restart = $_POST['restart_frequency'] ?? 'yearly';

            if (!$name) throw new Exception('Voucher type name is required.');

            if ($id) {
                Database::execute(
                    "UPDATE voucher_types SET name=?, parent_type=?, numbering_type=?, prefix=?, suffix=?, zero_padding=?, restart_frequency=? WHERE id=? AND company_id=?",
                    [$name, $parent, $numbering, $prefix, $suffix, $padding, $restart, $id, $companyId]
                );
            } else {
                Database::execute(
                    "INSERT INTO voucher_types (company_id, name, parent_type, numbering_type, prefix, suffix, zero_padding, restart_frequency) VALUES (?,?,?,?,?,?,?,?)",
                    [$companyId, $name, $parent, $numbering, $prefix, $suffix, $padding, $restart]
                );
            }
            echo json_encode(['ok' => true, 'msg' => 'Voucher type saved successfully.']);
        } catch (Exception $e) {
            echo json_encode(['ok' => false, 'msg' => $e->getMessage()]);
        }
        exit;
    }

    if ($action === 'delete') {
        try {
            $id = (int)($_POST['id'] ?? 0);
            Database::execute("DELETE FROM voucher_types WHERE id=? AND company_id=?", [$id, $companyId]);
            echo json_encode(['ok' => true, 'msg' => 'Voucher type deleted.']);
        } catch (Exception $e) {
            echo json_encode(['ok' => false, 'msg' => $e->getMessage()]);
        }
        exit;
    }
    echo json_encode(['ok' => false, 'msg' => 'Unknown action.']); exit;
}

$types = Database::fetchAll("SELECT * FROM voucher_types WHERE company_id=? ORDER BY parent_type, name", [$companyId]);

include BASE_PATH . 'templates/header.php';
?>

<div class="page-header">
    <h1><i class="fas fa-barcode me-2 text-primary"></i>Custom Voucher Types & Series</h1>
    <button class="btn btn-primary btn-sm" onclick="openModal(0)">
        <i class="fas fa-plus me-1"></i> New Voucher Type
    </button>
</div>

<div class="card">
    <div class="card-body p-0">
        <table class="stmt-table">
            <thead>
                <tr>
                    <th>Voucher Series Name</th>
                    <th>Parent Type</th>
                    <th>Numbering</th>
                    <th>Prefix Format</th>
                    <th>Number Padding</th>
                    <th>Reset Rule</th>
                    <th>Sample Number Format</th>
                    <th class="text-center">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($types)): ?>
                <tr><td colspan="8" class="text-center text-muted py-4">No custom voucher types configured yet.</td></tr>
                <?php else: ?>
                <?php foreach ($types as $t): ?>
                <tr>
                    <td class="fw-bold"><?= htmlspecialchars($t['name']) ?></td>
                    <td><span class="badge bg-secondary"><?= strtoupper($t['parent_type']) ?></span></td>
                    <td><?= ucfirst($t['numbering_type']) ?></td>
                    <td><code><?= htmlspecialchars($t['prefix']) ?></code></td>
                    <td><?= $t['zero_padding'] ?> digits</td>
                    <td><?= ucfirst($t['restart_frequency']) ?></td>
                    <td><code class="text-primary"><?= htmlspecialchars($t['prefix']) ?><?= str_pad('1', $t['zero_padding'], '0', STR_PAD_LEFT) ?><?= htmlspecialchars($t['suffix']) ?></code></td>
                    <td class="text-center">
                        <button class="btn btn-xs btn-outline-primary" onclick="openModal(<?= $t['id'] ?>, <?= htmlspecialchars(json_encode($t), ENT_QUOTES) ?>)">
                            <i class="fas fa-edit"></i>
                        </button>
                        <button class="btn btn-xs btn-outline-danger ms-1" onclick="delType(<?= $t['id'] ?>, '<?= htmlspecialchars(addslashes($t['name']), ENT_QUOTES) ?>')">
                            <i class="fas fa-trash"></i>
                        </button>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Modal -->
<div class="modal fade" id="vtModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="vtTitle">New Voucher Type</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <form id="vtForm">
                    <input type="hidden" id="vtId" name="id" value="0">
                    <input type="hidden" name="action" value="save">
                    <div class="mb-3">
                        <label class="form-label small">Series Name <span class="text-danger">*</span></label>
                        <input type="text" name="name" id="vtName" class="form-control form-control-sm" placeholder="e.g. Export Sales Invoice" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small">Parent Voucher Category</label>
                        <select name="parent_type" id="vtParent" class="form-select form-select-sm">
                            <option value="sales">Sales Invoice</option>
                            <option value="purchase">Purchase Bill</option>
                            <option value="receipt">Receipt Voucher</option>
                            <option value="payment">Payment Voucher</option>
                            <option value="journal">Journal Voucher</option>
                            <option value="contra">Contra Entry</option>
                        </select>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-md-6">
                            <label class="form-label small">Numbering Method</label>
                            <select name="numbering_type" id="vtNumbering" class="form-select form-select-sm">
                                <option value="auto">Automatic</option>
                                <option value="manual">Manual Entry</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small">Prefix Code</label>
                            <input type="text" name="prefix" id="vtPrefix" class="form-control form-control-sm" placeholder="e.g. EXP/2026/">
                        </div>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-md-6">
                            <label class="form-label small">Zero Padding</label>
                            <input type="number" name="zero_padding" id="vtPadding" class="form-control form-control-sm" value="5" min="3" max="8">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small">Sequence Restart</label>
                            <select name="restart_frequency" id="vtRestart" class="form-select form-select-sm">
                                <option value="yearly">Yearly Reset</option>
                                <option value="monthly">Monthly Reset</option>
                                <option value="never">Never Reset</option>
                            </select>
                        </div>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary btn-sm" onclick="saveType()">Save Series</button>
            </div>
        </div>
    </div>
</div>

let vtModal;
document.addEventListener('DOMContentLoaded', () => {
    vtModal = new bootstrap.Modal(document.getElementById('vtModal'));
});

function openModal(id, data=null) {
    document.getElementById('vtId').value       = id || 0;
    document.getElementById('vtName').value     = data?.name || '';
    document.getElementById('vtParent').value   = data?.parent_type || 'sales';
    document.getElementById('vtNumbering').value= data?.numbering_type || 'auto';
    document.getElementById('vtPrefix').value   = data?.prefix || '';
    document.getElementById('vtPadding').value  = data?.zero_padding || 5;
    document.getElementById('vtRestart').value  = data?.restart_frequency || 'yearly';
    document.getElementById('vtTitle').textContent = id ? 'Edit Voucher Series' : 'New Voucher Series';
    vtModal.show();
}

function saveType() {
    fetch('<?= BASE_URL ?>modules/accounts/voucher_types.php', {
        method: 'POST',
        body: new URLSearchParams(new FormData(document.getElementById('vtForm')))
    }).then(r => r.json()).then(d => {
        showToast(d.msg, d.ok ? 'success' : 'danger');
        if (d.ok) { vtModal.hide(); location.reload(); }
    });
}

function delType(id, name) {
    if (!confirm(`Delete voucher series "${name}"?`)) return;
    fetch('<?= BASE_URL ?>modules/accounts/voucher_types.php', {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: new URLSearchParams({action: 'delete', id: id})
    }).then(r => r.json()).then(d => {
        showToast(d.msg, d.ok ? 'success' : 'danger');
        if (d.ok) { location.reload(); }
    });
}
</script>

<?php include BASE_PATH . 'templates/footer.php'; ?>
