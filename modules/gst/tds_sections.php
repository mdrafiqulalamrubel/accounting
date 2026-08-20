<?php
/**
 * modules/gst/tds_sections.php
 * TDS Tax Rates & Section Threshold Configuration
 */
require_once dirname(__DIR__, 2) . '/config/config.php';
Auth::check();
$companyId = Auth::companyId();
$pageTitle = 'TDS Rates & Section Setup';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    $action = $_POST['action'] ?? '';

    if ($action === 'save') {
        try {
            $id = (int)($_POST['id'] ?? 0);
            $code = trim($_POST['code'] ?? '');
            $name = trim($_POST['name'] ?? '');
            $ind = (float)($_POST['rate_individual'] ?? 1.0);
            $comp = (float)($_POST['rate_company'] ?? 2.0);
            $thresh = (float)($_POST['threshold_amount'] ?? 30000.0);

            if (!$code || !$name) throw new Exception('Code and name are required.');

            if ($id) {
                Database::execute(
                    "UPDATE tds_sections SET code=?, name=?, rate_individual=?, rate_company=?, threshold_amount=? WHERE id=?",
                    [$code, $name, $ind, $comp, $thresh, $id]
                );
            } else {
                Database::execute(
                    "INSERT INTO tds_sections (code, name, rate_individual, rate_company, threshold_amount) VALUES (?,?,?,?,?)",
                    [$code, $name, $ind, $comp, $thresh]
                );
            }
            echo json_encode(['ok' => true, 'msg' => 'TDS section saved.']);
        } catch (Exception $e) {
            echo json_encode(['ok' => false, 'msg' => $e->getMessage()]);
        }
        exit;
    }
    echo json_encode(['ok' => false, 'msg' => 'Unknown action.']); exit;
}

$sections = Database::fetchAll("SELECT * FROM tds_sections ORDER BY code");

include BASE_PATH . 'templates/header.php';
?>

<div class="page-header">
    <h1><i class="fas fa-percent me-2 text-primary"></i>TDS Rates & Section Setup</h1>
    <button class="btn btn-primary btn-sm" onclick="openModal(0)">
        <i class="fas fa-plus me-1"></i> New TDS Section
    </button>
</div>

<div class="card">
    <div class="card-body p-0">
        <table class="stmt-table">
            <thead>
                <tr>
                    <th>Section Code</th>
                    <th>Nature of Payment</th>
                    <th class="text-center">Rate (Individual)</th>
                    <th class="text-center">Rate (Company)</th>
                    <th class="text-end">Exemption Threshold</th>
                    <th class="text-center">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($sections as $s): ?>
                <tr>
                    <td><code><?= htmlspecialchars($s['code']) ?></code></td>
                    <td class="fw-bold"><?= htmlspecialchars($s['name']) ?></td>
                    <td class="text-center"><span class="badge bg-info text-dark"><?= $s['rate_individual'] ?>%</span></td>
                    <td class="text-center"><span class="badge bg-primary"><?= $s['rate_company'] ?>%</span></td>
                    <td class="text-end font-monospace">৳<?= number_format($s['threshold_amount'], 2) ?></td>
                    <td class="text-center">
                        <button class="btn btn-xs btn-outline-primary" onclick="openModal(<?= $s['id'] ?>, <?= htmlspecialchars(json_encode($s), ENT_QUOTES) ?>)">
                            <i class="fas fa-edit"></i>
                        </button>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Modal -->
<div class="modal fade" id="tdsModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="tdsTitle">New TDS Section</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <form id="tdsForm">
                    <input type="hidden" id="tdsId" name="id" value="0">
                    <input type="hidden" name="action" value="save">
                    <div class="mb-3">
                        <label class="form-label small">Section Code <span class="text-danger">*</span></label>
                        <input type="text" name="code" id="tdsCode" class="form-control form-control-sm" placeholder="e.g. Sec 194C" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small">Nature of Payment Description <span class="text-danger">*</span></label>
                        <input type="text" name="name" id="tdsName" class="form-control form-control-sm" placeholder="e.g. Payment to Contractors" required>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-md-6">
                            <label class="form-label small">Individual Rate (%)</label>
                            <input type="number" step="0.01" name="rate_individual" id="tdsInd" class="form-control form-control-sm" value="1.00">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small">Company Rate (%)</label>
                            <input type="number" step="0.01" name="rate_company" id="tdsComp" class="form-control form-control-sm" value="2.00">
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small">Annual Threshold Exemption Limit (BDT)</label>
                        <input type="number" step="1000" name="threshold_amount" id="tdsThresh" class="form-control form-control-sm" value="30000">
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary btn-sm" onclick="saveTds()">Save Section</button>
            </div>
        </div>
    </div>
</div>

let tdsModal;
document.addEventListener('DOMContentLoaded', () => {
    tdsModal = new bootstrap.Modal(document.getElementById('tdsModal'));
});

function openModal(id, data=null) {
    document.getElementById('tdsId').value    = id || 0;
    document.getElementById('tdsCode').value  = data?.code || '';
    document.getElementById('tdsName').value  = data?.name || '';
    document.getElementById('tdsInd').value   = data?.rate_individual || 1.0;
    document.getElementById('tdsComp').value  = data?.rate_company || 2.0;
    document.getElementById('tdsThresh').value= data?.threshold_amount || 30000;
    document.getElementById('tdsTitle').textContent = id ? 'Edit TDS Section' : 'New TDS Section';
    tdsModal.show();
}

function saveTds() {
    fetch('<?= BASE_URL ?>modules/gst/tds_sections.php', {
        method: 'POST',
        body: new URLSearchParams(new FormData(document.getElementById('tdsForm')))
    }).then(r => r.json()).then(d => {
        showToast(d.msg, d.ok ? 'success' : 'danger');
        if (d.ok) { tdsModal.hide(); location.reload(); }
    });
}
</script>

<?php include BASE_PATH . 'templates/footer.php'; ?>
