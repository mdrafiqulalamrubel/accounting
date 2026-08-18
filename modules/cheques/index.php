<?php
/**
 * modules/cheques/index.php - Cheque Management
 */
require_once '../../config/config.php';
require_once '../../core/Database.php';
require_once '../../core/Auth.php';
require_once '../../core/Currency.php';
require_once '../../core/Company.php';

Auth::check();
$companyId = Auth::companyId();
$pageTitle = 'Cheque Management';

// AJAX handlers
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    $action = $_POST['action'] ?? '';
    
    try {
        if ($action === 'save') {
            $id = (int)($_POST['id'] ?? 0);
            
            if (empty($_POST['cheque_no'])) throw new Exception('Cheque number is required.');
            if (empty($_POST['amount']) || (float)$_POST['amount'] <= 0) throw new Exception('Amount must be greater than 0.');
            if (empty($_POST['cheque_date'])) throw new Exception('Cheque date is required.');
            
            // Auto-detect post-dated
            $status = $_POST['status'] ?? 'pending';
            if ($status === 'pending' && $_POST['cheque_date'] > date('Y-m-d')) {
                $status = 'post_dated';
            }
            
            if ($id) {
                Database::execute(
                    'UPDATE cheques SET 
                     cheque_type = ?, cheque_no = ?, cheque_date = ?, bank_name = ?,
                     amount = ?, party_id = ?, bank_account_id = ?, status = ?, notes = ?
                     WHERE id = ? AND company_id = ?',
                    [
                        $_POST['cheque_type'],
                        trim($_POST['cheque_no']),
                        $_POST['cheque_date'],
                        $_POST['bank_name'] ?? null,
                        (float)$_POST['amount'],
                        !empty($_POST['party_id']) ? (int)$_POST['party_id'] : null,
                        !empty($_POST['bank_account_id']) ? (int)$_POST['bank_account_id'] : null,
                        $status,
                        $_POST['notes'] ?? null,
                        $id, $companyId
                    ]
                );
                echo json_encode(['ok' => true, 'msg' => 'Cheque updated successfully.']);
            } else {
                $newId = Database::execute(
                    'INSERT INTO cheques 
                     (company_id, cheque_type, cheque_no, cheque_date, bank_name,
                      amount, party_id, bank_account_id, status, notes)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    [
                        $companyId,
                        $_POST['cheque_type'],
                        trim($_POST['cheque_no']),
                        $_POST['cheque_date'],
                        $_POST['bank_name'] ?? null,
                        (float)$_POST['amount'],
                        !empty($_POST['party_id']) ? (int)$_POST['party_id'] : null,
                        !empty($_POST['bank_account_id']) ? (int)$_POST['bank_account_id'] : null,
                        $status,
                        $_POST['notes'] ?? null
                    ]
                );
                echo json_encode(['ok' => true, 'id' => $newId, 'msg' => 'Cheque recorded successfully.']);
            }
            
        } elseif ($action === 'update_status') {
            $id = (int)$_POST['id'];
            $newStatus = $_POST['status'];
            $clearingDate = $_POST['clearing_date'] ?? date('Y-m-d');
            
            $allowed = ['cleared', 'bounced', 'cancelled'];
            if (!in_array($newStatus, $allowed)) throw new Exception('Invalid status.');
            
            Database::execute(
                'UPDATE cheques SET status = ?, clearing_date = ?, cleared_by = ?, updated_at = NOW()
                 WHERE id = ? AND company_id = ?',
                [$newStatus, $clearingDate, Auth::id(), $id, $companyId]
            );
            echo json_encode(['ok' => true, 'msg' => 'Cheque status updated to ' . $newStatus]);
            
        } elseif ($action === 'get') {
            $cheque = Database::fetchOne(
                'SELECT c.*, p.name as party_name 
                 FROM cheques c
                 LEFT JOIN parties p ON p.id = c.party_id
                 WHERE c.id = ? AND c.company_id = ?',
                [(int)$_POST['id'], $companyId]
            );
            echo json_encode($cheque ?: ['ok' => false]);
            
        } elseif ($action === 'delete') {
            $cheque = Database::fetchOne(
                'SELECT status FROM cheques WHERE id = ? AND company_id = ?',
                [(int)$_POST['id'], $companyId]
            );
            if (!$cheque) throw new Exception('Cheque not found.');
            if ($cheque['status'] === 'cleared') throw new Exception('Cannot delete cleared cheque.');
            
            Database::execute(
                'DELETE FROM cheques WHERE id = ? AND company_id = ?',
                [(int)$_POST['id'], $companyId]
            );
            echo json_encode(['ok' => true, 'msg' => 'Cheque deleted.']);
            
        } else {
            echo json_encode(['ok' => false, 'msg' => 'Unknown action.']);
        }
    } catch (Exception $e) {
        echo json_encode(['ok' => false, 'msg' => $e->getMessage()]);
    }
    exit;
}

// Get filters
$typeFilter = $_GET['type'] ?? '';
$statusFilter = $_GET['status'] ?? '';
$from = $_GET['from'] ?? date('Y-m-01');
$to = $_GET['to'] ?? date('Y-m-t');

// Build query
$where = ["c.company_id = ?"];
$params = [$companyId];

if ($typeFilter) {
    $where[] = "c.cheque_type = ?";
    $params[] = $typeFilter;
}
if ($statusFilter) {
    $where[] = "c.status = ?";
    $params[] = $statusFilter;
}
if ($from) {
    $where[] = "c.cheque_date >= ?";
    $params[] = $from;
}
if ($to) {
    $where[] = "c.cheque_date <= ?";
    $params[] = $to;
}

$whereStr = implode(' AND ', $where);

// Get cheques
$cheques = Database::fetchAll(
    "SELECT c.*, p.name AS party_name, acc.name AS bank_account_name
     FROM cheques c
     LEFT JOIN parties p ON p.id = c.party_id
     LEFT JOIN chart_of_accounts acc ON acc.id = c.bank_account_id
     WHERE $whereStr
     ORDER BY c.cheque_date DESC, c.id DESC",
    $params
);

// Get parties for dropdown
$parties = Database::fetchAll(
    "SELECT id, name, party_type FROM parties WHERE company_id = ? AND is_active = 1 ORDER BY name",
    [$companyId]
);

// Get bank accounts for dropdown
$bankAccounts = Database::fetchAll(
    "SELECT id, code, name FROM chart_of_accounts
     WHERE company_id = ? AND is_active = 1 AND (is_bank = 1 OR is_cash = 1)
     ORDER BY sort_order, code",
    [$companyId]
);

// Calculate totals
$totalPending = 0;
$totalCleared = 0;
$totalBounced = 0;

foreach ($cheques as $ch) {
    if (in_array($ch['status'], ['pending', 'post_dated'])) {
        $totalPending += $ch['amount'];
    } elseif ($ch['status'] === 'cleared') {
        $totalCleared += $ch['amount'];
    } elseif ($ch['status'] === 'bounced') {
        $totalBounced += $ch['amount'];
    }
}

// Due soon cheques
$dueSoon = Database::fetchAll(
    "SELECT c.*, p.name AS party_name 
     FROM cheques c
     LEFT JOIN parties p ON p.id = c.party_id
     WHERE c.company_id = ? AND c.status = 'post_dated'
       AND c.cheque_date <= DATE_ADD(CURDATE(), INTERVAL 7 DAY)
     ORDER BY c.cheque_date",
    [$companyId]
);

$statusLabels = [
    'pending' => ['Pending', 'warning'],
    'post_dated' => ['Post-dated', 'info'],
    'cleared' => ['Cleared', 'success'],
    'bounced' => ['Bounced', 'danger'],
    'cancelled' => ['Cancelled', 'secondary']
];

include '../../templates/header.php';
?>

<div class="page-header d-flex justify-content-between">
    <h1><i class="fas fa-money-check-alt text-primary"></i> Cheque Management</h1>
    <button class="btn btn-primary" id="newChequeBtn">
        <i class="fas fa-plus"></i> New Cheque
    </button>
</div>

<!-- Alert for due soon cheques -->
<?php if (!empty($dueSoon)): ?>
<div class="alert alert-warning mb-3">
    <i class="fas fa-clock me-2"></i>
    <strong><?= count($dueSoon) ?> post-dated cheque(s)</strong> due within 7 days:
    <?php foreach ($dueSoon as $d): ?>
    <span class="badge bg-warning text-dark ms-1">
        <?= htmlspecialchars($d['cheque_no']) ?> (<?= date('d M', strtotime($d['cheque_date'])) ?>)
    </span>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<!-- Summary Cards -->
<div class="row g-3 mb-3">
    <div class="col-md-3">
        <div class="summary-card">
            <div class="label">Pending / Post-dated</div>
            <div class="value text-warning"><?= Currency::format($totalPending, $companyId) ?></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="summary-card green">
            <div class="label">Cleared</div>
            <div class="value"><?= Currency::format($totalCleared, $companyId) ?></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="summary-card red">
            <div class="label">Bounced</div>
            <div class="value"><?= Currency::format($totalBounced, $companyId) ?></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="summary-card blue">
            <div class="label">Total Cheques</div>
            <div class="value"><?= count($cheques) ?></div>
        </div>
    </div>
</div>

<!-- Filters -->
<div class="card mb-3">
    <div class="card-body">
        <form method="GET" class="row g-2">
            <div class="col-md-2">
                <select name="type" class="form-select">
                    <option value="">All Types</option>
                    <option value="issued" <?= $typeFilter === 'issued' ? 'selected' : '' ?>>Issued</option>
                    <option value="received" <?= $typeFilter === 'received' ? 'selected' : '' ?>>Received</option>
                </select>
            </div>
            <div class="col-md-2">
                <select name="status" class="form-select">
                    <option value="">All Status</option>
                    <?php foreach ($statusLabels as $k => $v): ?>
                    <option value="<?= $k ?>" <?= $statusFilter === $k ? 'selected' : '' ?>><?= $v[0] ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <input type="date" name="from" class="form-control" value="<?= $from ?>">
            </div>
            <div class="col-md-2">
                <input type="date" name="to" class="form-control" value="<?= $to ?>">
            </div>
            <div class="col-auto">
                <button type="submit" class="btn btn-primary">Filter</button>
                <a href="index.php" class="btn btn-secondary">Reset</a>
            </div>
        </form>
    </div>
</div>

<!-- Cheques Table -->
<div class="card">
    <div class="table-responsive">
        <table class="table table-hover mb-0">
            <thead class="table-dark">
                <tr>
                    <th>Cheque No.</th>
                    <th>Type</th>
                    <th>Date</th>
                    <th>Party / Payee</th>
                    <th>Bank</th>
                    <th class="text-end">Amount</th>
                    <th class="text-center">Status</th>
                    <th>Clearing Date</th>
                    <th class="text-center">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($cheques)): ?>
                <tr>
                    <td colspan="9" class="text-center text-muted py-4">
                        No cheques found. Click "New Cheque" to add your first cheque.
                    </td
                </tr>
                <?php else: ?>
                    <?php foreach ($cheques as $ch): ?>
                    <?php $statusInfo = $statusLabels[$ch['status']] ?? ['Unknown', 'secondary']; ?>
                    <tr>
                        <td><strong><?= htmlspecialchars($ch['cheque_no']) ?></strong>
                            <?php if ($ch['status'] === 'post_dated' && $ch['cheque_date'] <= date('Y-m-d')): ?>
                            <span class="badge bg-warning text-dark ms-1">Due</span>
                            <?php endif; ?>
                         </td
                        <td>
                            <span class="badge bg-<?= $ch['cheque_type'] === 'issued' ? 'danger' : 'success' ?>">
                                <?= ucfirst($ch['cheque_type']) ?>
                            </span>
                         </td
                        <td><?= date('d M Y', strtotime($ch['cheque_date'])) ?> </td
                        <td><?= htmlspecialchars($ch['party_name'] ?? '-') ?> </td
                        <td><?= htmlspecialchars($ch['bank_name'] ?? '-') ?> </td
                        <td class="text-end fw-bold"><?= Currency::format($ch['amount'], $companyId) ?> </td
                        <td class="text-center">
                            <span class="badge bg-<?= $statusInfo[1] ?>"><?= $statusInfo[0] ?></span>
                        </td
                        <td class="text-muted small"><?= $ch['clearing_date'] ? date('d M Y', strtotime($ch['clearing_date'])) : '-' ?> </td
                        <td class="text-center">
                            <button class="btn btn-xs btn-outline-primary" onclick="editCheque(<?= $ch['id'] ?>)">
                                <i class="fas fa-edit"></i>
                            </button>
                            <?php if (in_array($ch['status'], ['pending', 'post_dated'])): ?>
                            <button class="btn btn-xs btn-outline-success" onclick="updateStatus(<?= $ch['id'] ?>, 'cleared')">
                                <i class="fas fa-check"></i>
                            </button>
                            <button class="btn btn-xs btn-outline-danger" onclick="updateStatus(<?= $ch['id'] ?>, 'bounced')">
                                <i class="fas fa-times"></i>
                            </button>
                            <?php endif; ?>
                            <?php if ($ch['status'] !== 'cleared'): ?>
                            <button class="btn btn-xs btn-outline-danger" onclick="deleteCheque(<?= $ch['id'] ?>, '<?= htmlspecialchars($ch['cheque_no']) ?>')">
                                <i class="fas fa-trash"></i>
                            </button>
                            <?php endif; ?>
                        </td
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Cheque Modal -->
<div class="modal fade" id="chequeModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title" id="chequeModalTitle">New Cheque</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="ch_id">
                <div class="mb-3">
                    <label class="form-label">Cheque Type <span class="text-danger">*</span></label>
                    <select id="ch_type" class="form-select">
                        <option value="received">Received (from customer)</option>
                        <option value="issued">Issued (to supplier)</option>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label">Cheque Number <span class="text-danger">*</span></label>
                    <input type="text" id="ch_no" class="form-control" placeholder="Enter cheque number" required>
                </div>
                <div class="mb-3">
                    <label class="form-label">Cheque Date <span class="text-danger">*</span></label>
                    <input type="date" id="ch_date" class="form-control" value="<?= date('Y-m-d') ?>" required>
                </div>
                <div class="mb-3">
                    <label class="form-label">Party / Payee</label>
                    <select id="ch_party" class="form-select">
                        <option value="">-- Select Party --</option>
                        <?php foreach ($parties as $p): ?>
                        <option value="<?= $p['id'] ?>"><?= htmlspecialchars($p['name']) ?> (<?= ucfirst($p['party_type']) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label">Bank Name</label>
                    <input type="text" id="ch_bank_name" class="form-control" placeholder="Bank name (e.g., DBBL, SCB)">
                </div>
                <div class="mb-3">
                    <label class="form-label">Bank Account</label>
                    <select id="ch_bank_account" class="form-select">
                        <option value="">-- Select Bank Account --</option>
                        <?php foreach ($bankAccounts as $a): ?>
                        <option value="<?= $a['id'] ?>"><?= htmlspecialchars($a['code'] . ' - ' . $a['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label">Amount <span class="text-danger">*</span></label>
                    <input type="number" id="ch_amount" class="form-control" step="0.01" placeholder="0.00" required>
                </div>
                <div class="mb-3">
                    <label class="form-label">Status</label>
                    <select id="ch_status" class="form-select">
                        <option value="pending">Pending</option>
                        <option value="post_dated">Post-dated</option>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label">Notes</label>
                    <textarea id="ch_notes" class="form-control" rows="2" placeholder="Optional notes..."></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button class="btn btn-primary" id="saveChequeBtn">Save Cheque</button>
            </div>
        </div>
    </div>
</div>

<!-- Status Modal -->
<div class="modal fade" id="statusModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Update Cheque Status</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="status_id">
                <input type="hidden" id="status_new">
                <div class="mb-3">
                    <label class="form-label">Clearing Date</label>
                    <input type="date" id="status_date" class="form-control" value="<?= date('Y-m-d') ?>">
                </div>
                <p class="text-muted small" id="status_message">This action will update the cheque status.</p>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button class="btn btn-primary" id="confirmStatusBtn">Confirm</button>
            </div>
        </div>
    </div>
</div>

<script>
// Initialize modals
let chequeModal, statusModal;

document.addEventListener('DOMContentLoaded', function() {
    // Initialize Bootstrap modals
    if (typeof bootstrap !== 'undefined') {
        chequeModal = new bootstrap.Modal(document.getElementById('chequeModal'));
        statusModal = new bootstrap.Modal(document.getElementById('statusModal'));
    }
    
    // New Cheque button
    const newBtn = document.getElementById('newChequeBtn');
    if (newBtn) {
        newBtn.addEventListener('click', function() {
            openChequeModal();
        });
    }
    
    // Save button
    const saveBtn = document.getElementById('saveChequeBtn');
    if (saveBtn) {
        saveBtn.addEventListener('click', function() {
            saveCheque();
        });
    }
    
    // Confirm status button
    const confirmBtn = document.getElementById('confirmStatusBtn');
    if (confirmBtn) {
        confirmBtn.addEventListener('click', function() {
            confirmStatusUpdate();
        });
    }
});

function openChequeModal() {
    // Reset form
    document.getElementById('ch_id').value = '';
    document.getElementById('ch_type').value = 'received';
    document.getElementById('ch_no').value = '';
    document.getElementById('ch_date').value = '<?= date('Y-m-d') ?>';
    document.getElementById('ch_party').value = '';
    document.getElementById('ch_bank_name').value = '';
    document.getElementById('ch_bank_account').value = '';
    document.getElementById('ch_amount').value = '';
    document.getElementById('ch_status').value = 'pending';
    document.getElementById('ch_notes').value = '';
    document.getElementById('chequeModalTitle').innerHTML = 'New Cheque';
    
    // Show modal
    if (chequeModal) chequeModal.show();
}

function editCheque(id) {
    fetch('', {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: new URLSearchParams({action: 'get', id: id})
    })
    .then(r => r.json())
    .then(ch => {
        if (!ch || ch.ok === false) {
            showToast('Cheque not found', 'danger');
            return;
        }
        document.getElementById('ch_id').value = ch.id;
        document.getElementById('ch_type').value = ch.cheque_type;
        document.getElementById('ch_no').value = ch.cheque_no;
        document.getElementById('ch_date').value = ch.cheque_date;
        document.getElementById('ch_party').value = ch.party_id || '';
        document.getElementById('ch_bank_name').value = ch.bank_name || '';
        document.getElementById('ch_bank_account').value = ch.bank_account_id || '';
        document.getElementById('ch_amount').value = ch.amount;
        document.getElementById('ch_status').value = ch.status;
        document.getElementById('ch_notes').value = ch.notes || '';
        document.getElementById('chequeModalTitle').innerHTML = 'Edit Cheque: ' + ch.cheque_no;
        
        if (chequeModal) chequeModal.show();
    })
    .catch(err => showToast('Error: ' + err.message, 'danger'));
}

function saveCheque() {
    const id = document.getElementById('ch_id').value;
    const no = document.getElementById('ch_no').value.trim();
    const amount = document.getElementById('ch_amount').value;
    const date = document.getElementById('ch_date').value;
    
    if (!no) {
        showToast('Cheque number is required', 'warning');
        return;
    }
    if (!amount || parseFloat(amount) <= 0) {
        showToast('Amount must be greater than 0', 'warning');
        return;
    }
    if (!date) {
        showToast('Cheque date is required', 'warning');
        return;
    }
    
    const formData = new URLSearchParams();
    formData.append('action', 'save');
    formData.append('id', id);
    formData.append('cheque_type', document.getElementById('ch_type').value);
    formData.append('cheque_no', no);
    formData.append('cheque_date', date);
    formData.append('party_id', document.getElementById('ch_party').value);
    formData.append('bank_account_id', document.getElementById('ch_bank_account').value);
    formData.append('bank_name', document.getElementById('ch_bank_name').value);
    formData.append('amount', amount);
    formData.append('status', document.getElementById('ch_status').value);
    formData.append('notes', document.getElementById('ch_notes').value);
    
    fetch('', { method: 'POST', body: formData })
        .then(r => r.json())
        .then(res => {
            showToast(res.msg, res.ok ? 'success' : 'danger');
            if (res.ok) {
                if (chequeModal) chequeModal.hide();
                setTimeout(() => location.reload(), 800);
            }
        })
        .catch(err => showToast('Error: ' + err.message, 'danger'));
}

function updateStatus(id, newStatus) {
    document.getElementById('status_id').value = id;
    document.getElementById('status_new').value = newStatus;
    document.getElementById('status_date').value = '<?= date('Y-m-d') ?>';
    
    const msg = document.getElementById('status_message');
    if (newStatus === 'cleared') {
        msg.innerHTML = 'Marking as cleared will update the cheque status.';
    } else {
        msg.innerHTML = 'Marking as bounced will update the cheque status.';
    }
    
    if (statusModal) statusModal.show();
}

function confirmStatusUpdate() {
    const id = document.getElementById('status_id').value;
    const newStatus = document.getElementById('status_new').value;
    const clearingDate = document.getElementById('status_date').value;
    
    const formData = new URLSearchParams();
    formData.append('action', 'update_status');
    formData.append('id', id);
    formData.append('status', newStatus);
    formData.append('clearing_date', clearingDate);
    
    fetch('', { method: 'POST', body: formData })
        .then(r => r.json())
        .then(res => {
            showToast(res.msg, res.ok ? 'success' : 'danger');
            if (res.ok) {
                if (statusModal) statusModal.hide();
                setTimeout(() => location.reload(), 800);
            }
        })
        .catch(err => showToast('Error: ' + err.message, 'danger'));
}

function deleteCheque(id, no) {
    if (!confirm('Delete cheque ' + no + '? This cannot be undone.')) return;
    
    const formData = new URLSearchParams();
    formData.append('action', 'delete');
    formData.append('id', id);
    
    fetch('', { method: 'POST', body: formData })
        .then(r => r.json())
        .then(res => {
            showToast(res.msg, res.ok ? 'success' : 'danger');
            if (res.ok) setTimeout(() => location.reload(), 800);
        });
}

function showToast(msg, type) {
    const toast = document.createElement('div');
    toast.className = `alert alert-${type} position-fixed bottom-0 end-0 m-3 shadow`;
    toast.style.zIndex = 9999;
    toast.style.minWidth = '250px';
    toast.innerHTML = `<i class="fas fa-${type === 'success' ? 'check-circle' : 'exclamation-circle'} me-2"></i> ${msg}`;
    document.body.appendChild(toast);
    setTimeout(() => toast.remove(), 3000);
}
</script>

<?php include '../../templates/footer.php'; ?>