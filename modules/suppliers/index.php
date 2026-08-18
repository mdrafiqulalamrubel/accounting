<?php
/**
 * modules/suppliers/index.php
 * Supplier Master — list, create, edit, view
 */
require_once '../../config/config.php';
require_once 'Supplier.php';

Auth::check();
$companyId = Auth::companyId();
$pageTitle = 'Supplier Master';

// AJAX
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    $action = $_POST['action'] ?? '';
    try {
        match ($action) {
            'create' => (function () use ($companyId) {
                $id = Supplier::create($_POST, $companyId);
                echo json_encode(['ok'=>true,'id'=>$id,'msg'=>'Supplier created successfully.']);
            })(),
            'update' => (function () use ($companyId) {
                Supplier::update((int)$_POST['id'], $_POST, $companyId);
                echo json_encode(['ok'=>true,'msg'=>'Supplier updated.']);
            })(),
            'delete' => (function () use ($companyId) {
                echo json_encode(Supplier::delete((int)$_POST['id'], $companyId));
            })(),
            'get' => (function () use ($companyId) {
                echo json_encode(Supplier::find((int)$_POST['id'], $companyId));
            })(),
            default => throw new Exception('Unknown action'),
        };
    } catch (Exception $e) {
        echo json_encode(['ok'=>false,'msg'=>$e->getMessage()]);
    }
    exit;
}

$filters = [
    'search'        => $_GET['search']        ?? '',
    'is_active'     => $_GET['is_active']     ?? '1',
    'supplier_type' => $_GET['supplier_type'] ?? '',
];
$page   = max(1,(int)($_GET['page'] ?? 1));
$result = Supplier::getList($companyId, $filters, $page);

$allAccounts = Database::fetchAll(
    'SELECT id, code, name FROM chart_of_accounts
     WHERE company_id=? AND is_group=0 AND is_active=1
     ORDER BY sort_order, code',
    [$companyId]
);

include '../../templates/header.php';
?>

<div class="page-header">
    <h1><i class="fas fa-truck me-2 text-warning"></i>Supplier Master</h1>
    <button class="btn btn-primary" id="newSupplierBtn">
        <i class="fas fa-plus"></i> New Supplier
    </button>
</div>

<!-- Stats -->
<?php
$stats = Database::fetchOne(
    'SELECT 
        COUNT(*) AS total,
        SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END) AS active,
        SUM(CASE WHEN blacklisted = 1 THEN 1 ELSE 0 END) AS blacklisted
     FROM parties WHERE company_id = ? AND party_type IN ("supplier", "both")', 
    [$companyId]
) ?? ['total'=>0,'active'=>0,'blacklisted'=>0];
?>
<div class="row g-3 mb-3">
    <div class="col-md-3">
        <div class="summary-card blue">
            <div class="label">Total Suppliers</div>
            <div class="value"><?= number_format($stats['total']) ?></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="summary-card green">
            <div class="label">Active Suppliers</div>
            <div class="value"><?= number_format($stats['active']) ?></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="summary-card red">
            <div class="label">Blacklisted</div>
            <div class="value"><?= number_format($stats['blacklisted']) ?></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="summary-card">
            <div class="label">This Page</div>
            <div class="value"><?= number_format(count($result['rows'])) ?></div>
        </div>
    </div>
</div>

<!-- Filters -->
<div class="card mb-3">
    <div class="card-body py-2">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-md-4">
                <label class="form-label small mb-1">Search</label>
                <input type="text" name="search" class="form-control form-control-sm"
                       placeholder="Name, code, GSTIN, phone..."
                       value="<?= htmlspecialchars($filters['search']) ?>">
            </div>
            <div class="col-md-2">
                <label class="form-label small mb-1">Type</label>
                <select name="supplier_type" class="form-select form-select-sm">
                    <option value="">All Types</option>
                    <?php foreach (['manufacturer'=>'Manufacturer','trader'=>'Trader',
                                   'service'=>'Service','importer'=>'Importer','other'=>'Other'] as $v=>$l): ?>
                    <option value="<?= $v ?>" <?= $filters['supplier_type']===$v?'selected':'' ?>><?= $l ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small mb-1">Status</label>
                <select name="is_active" class="form-select form-select-sm">
                    <option value="">All</option>
                    <option value="1" <?= $filters['is_active']==='1'?'selected':'' ?>>Active</option>
                    <option value="0" <?= $filters['is_active']==='0'?'selected':'' ?>>Inactive</option>
                </select>
            </div>
            <div class="col-auto">
                <button class="btn btn-primary btn-sm">
                    <i class="fas fa-search"></i> Search
                </button>
                <a href="index.php" class="btn btn-outline-secondary btn-sm">Reset</a>
            </div>
        </form>
    </div>
</div>

<!-- Table -->
<div class="card">
    <div class="table-responsive">
        <table class="table table-hover mb-0">
            <thead class="table-dark">
                <tr>
                    <th>Code</th>
                    <th>Supplier Name</th>
                    <th>GSTIN</th>
                    <th>Phone / Email</th>
                    <th>City</th>
                    <th>Type</th>
                    <th class="text-center">Credit Days</th>
                    <th class="text-center">Status</th>
                    <th class="text-center">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($result['rows'])): ?>
                <tr>
                    <td colspan="9" class="text-center text-muted py-4">
                        No suppliers found.
                        <a href="#" id="addFirstSupplier">Add your first supplier →</a>
                    </td>
                </tr>
                <?php else: ?>
                    <?php foreach ($result['rows'] as $s): ?>
                    <tr class="<?= ($s['blacklisted'] ?? 0) ? 'table-danger' : '' ?>">
                        <td><code><?= htmlspecialchars($s['code'] ?? '') ?></code></td>
                        <td>
                            <a href="view.php?id=<?= $s['id'] ?>"
                               class="fw-semibold text-decoration-none">
                                <?= htmlspecialchars($s['name']) ?>
                            </a>
                            <?php if ($s['blacklisted'] ?? 0): ?>
                            <span class="badge bg-danger ms-1">Blacklisted</span>
                            <?php endif; ?>
                            <?php if ($s['msme_no'] ?? ''): ?>
                            <span class="badge bg-info text-dark ms-1" style="font-size:10px">MSME</span>
                            <?php endif; ?>
                        </td>
                        <td class="small"><?= htmlspecialchars($s['gstin'] ?? '—') ?></td>
                        <td class="small">
                            <?= htmlspecialchars($s['phone'] ?? $s['mobile'] ?? '') ?>
                            <?php if ($s['email'] ?? ''): ?>
                            <br><span class="text-muted"><?= htmlspecialchars($s['email']) ?></span>
                            <?php endif; ?>
                        </td>
                        <td class="small"><?= htmlspecialchars($s['city'] ?? '') ?></td>
                        <td>
                            <span class="badge bg-secondary" style="font-size:10px">
                                <?= ucfirst($s['supplier_type'] ?? '') ?>
                            </span>
                        </td>
                        <td class="text-center"><?= $s['credit_days'] ?? 30 ?> days</td>
                        <td class="text-center">
                            <?= ($s['is_active'] ?? 0)
                                ? '<span class="badge bg-success">Active</span>'
                                : '<span class="badge bg-secondary">Inactive</span>' ?>
                        </td>
                        <td class="text-center">
                            <a href="view.php?id=<?= $s['id'] ?>"
                               class="btn btn-xs btn-outline-info me-1" title="View">
                                <i class="fas fa-eye"></i>
                            </a>
                            <button class="btn btn-xs btn-outline-primary me-1"
                                    onclick="editSupplier(<?= $s['id'] ?>)" title="Edit">
                                <i class="fas fa-edit"></i>
                            </button>
                            <button class="btn btn-xs btn-outline-danger"
                                    onclick="deleteSupplier(<?= $s['id'] ?>,'<?= htmlspecialchars($s['name'], ENT_QUOTES) ?>')"
                                    title="Delete">
                                <i class="fas fa-trash"></i>
                            </button>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <!-- Pagination -->
    <?php if ($result['total_pages'] > 1): ?>
    <div class="card-footer d-flex justify-content-between align-items-center">
        <small class="text-muted">
            Showing <?= ($page-1)*$result['per_page']+1 ?>–<?= min($page*$result['per_page'],$result['total']) ?>
            of <?= $result['total'] ?>
        </small>
        <nav>
            <ul class="pagination pagination-sm mb-0">
                <?php for ($p=1;$p<=$result['total_pages'];$p++): ?>
                <li class="page-item <?= $p===$page?'active':'' ?>">
                    <a class="page-link" href="?<?= http_build_query(array_merge($_GET,['page'=>$p])) ?>">
                        <?= $p ?>
                    </a>
                </li>
                <?php endfor; ?>
            </ul>
        </nav>
    </div>
    <?php endif; ?>
</div>

<!-- Supplier Modal -->
<div class="modal fade" id="supplierModal" tabindex="-1">
    <div class="modal-dialog modal-xl">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="modalTitle">New Supplier</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="s_id">
                <ul class="nav nav-tabs mb-3" id="supplierFormTabs">
                    <li class="nav-item">
                        <a class="nav-link active" href="#stab1" data-bs-toggle="tab">
                            <i class="fas fa-user me-1"></i>Basic Info
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="#stab2" data-bs-toggle="tab">
                            <i class="fas fa-map-marker me-1"></i>Address
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="#stab3" data-bs-toggle="tab">
                            <i class="fas fa-university me-1"></i>Bank & Finance
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="#stab4" data-bs-toggle="tab">
                            <i class="fas fa-file-invoice me-1"></i>Tax & Terms
                        </a>
                    </li>
                </ul>
                <div class="tab-content">
                    <!-- Tab 1: Basic -->
                    <div class="tab-pane fade show active" id="stab1">
                        <div class="row g-3">
                            <div class="col-md-4">
                                <label class="form-label">Supplier Code</label>
                                <input type="text" id="s_code" class="form-control" placeholder="Auto-generated">
                            </div>
                            <div class="col-md-8">
                                <label class="form-label">Supplier Name <span class="text-danger">*</span></label>
                                <input type="text" id="s_name" class="form-control" placeholder="Full supplier name" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Legal Name</label>
                                <input type="text" id="s_legal_name" class="form-control">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Type</label>
                                <select id="s_type" class="form-select">
                                    <option value="manufacturer">Manufacturer</option>
                                    <option value="trader" selected>Trader</option>
                                    <option value="service">Service Provider</option>
                                    <option value="importer">Importer</option>
                                    <option value="other">Other</option>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Lead Time (days)</label>
                                <input type="number" id="s_lead_time" class="form-control" value="0" min="0">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">GSTIN</label>
                                <input type="text" id="s_gstin" class="form-control" placeholder="29ABCDE1234F1Z5" maxlength="15">
                                <div id="gstin_feedback" class="form-text"></div>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">PAN</label>
                                <input type="text" id="s_pan" class="form-control" maxlength="10" placeholder="ABCDE1234F">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Email</label>
                                <input type="email" id="s_email" class="form-control">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Phone</label>
                                <input type="text" id="s_phone" class="form-control">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Mobile</label>
                                <input type="text" id="s_mobile" class="form-control">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Website</label>
                                <input type="text" id="s_website" class="form-control">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Linked Payable Account</label>
                                <select id="s_account_id" class="form-select">
                                    <option value="">Select COA account...</option>
                                    <?php foreach ($allAccounts as $a): ?>
                                    <option value="<?= $a['id'] ?>"><?= htmlspecialchars($a['code'].' — '.$a['name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Opening Balance</label>
                                <input type="number" id="s_ob" class="form-control" value="0" step="0.01">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">OB Type</label>
                                <select id="s_ob_type" class="form-select">
                                    <option value="credit" selected>Credit (we owe)</option>
                                    <option value="debit">Debit (they owe)</option>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">MSME Number</label>
                                <input type="text" id="s_msme_no" class="form-control">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">MSME Type</label>
                                <select id="s_msme_type" class="form-select">
                                    <option value="">N/A</option>
                                    <option value="micro">Micro</option>
                                    <option value="small">Small</option>
                                    <option value="medium">Medium</option>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Status</label>
                                <div class="form-check form-switch mt-2">
                                    <input class="form-check-input" type="checkbox" id="s_active" checked>
                                    <label class="form-check-label" for="s_active">Active</label>
                                </div>
                            </div>
                            <div class="col-12">
                                <label class="form-label">Notes</label>
                                <textarea id="s_notes" class="form-control" rows="2"></textarea>
                            </div>
                        </div>
                    </div>
                    <!-- Tab 2: Address -->
                    <div class="tab-pane fade" id="stab2">
                        <div class="row g-3">
                            <div class="col-12">
                                <label class="form-label">Address Line 1</label>
                                <input type="text" id="s_addr1" class="form-control">
                            </div>
                            <div class="col-12">
                                <label class="form-label">Address Line 2</label>
                                <input type="text" id="s_addr2" class="form-control">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">City</label>
                                <input type="text" id="s_city" class="form-control">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">State</label>
                                <input type="text" id="s_state" class="form-control">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">State Code</label>
                                <input type="text" id="s_state_code" class="form-control" placeholder="e.g. 27" maxlength="3">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Pincode</label>
                                <input type="text" id="s_pincode" class="form-control">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Country</label>
                                <input type="text" id="s_country" class="form-control" value="India">
                            </div>
                        </div>
                    </div>
                    <!-- Tab 3: Bank -->
                    <div class="tab-pane fade" id="stab3">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label">Bank Name</label>
                                <input type="text" id="s_bank_name" class="form-control">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Account Number</label>
                                <input type="text" id="s_bank_acc" class="form-control">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">IFSC Code</label>
                                <input type="text" id="s_bank_ifsc" class="form-control" placeholder="e.g. SBIN0001234" maxlength="11">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Branch</label>
                                <input type="text" id="s_bank_branch" class="form-control">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Account Type</label>
                                <select id="s_bank_type" class="form-select">
                                    <option value="current" selected>Current</option>
                                    <option value="savings">Savings</option>
                                    <option value="cc">Cash Credit</option>
                                    <option value="od">OD Account</option>
                                </select>
                            </div>
                        </div>
                    </div>
                    <!-- Tab 4: Tax -->
                    <div class="tab-pane fade" id="stab4">
                        <div class="row g-3">
                            <div class="col-md-4">
                                <label class="form-label">Credit Limit</label>
                                <input type="number" id="s_credit_limit" class="form-control" value="0" step="0.01">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Credit Days</label>
                                <input type="number" id="s_credit_days" class="form-control" value="30" min="0">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Payment Terms</label>
                                <input type="text" id="s_payment_terms" class="form-control" placeholder="e.g. Net 30 days">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">TDS Section</label>
                                <select id="s_tds_section" class="form-select">
                                    <option value="">None</option>
                                    <option value="194C">194C — Contractor</option>
                                    <option value="194J">194J — Professional</option>
                                    <option value="194H">194H — Commission</option>
                                    <option value="194I">194I — Rent</option>
                                    <option value="194Q">194Q — Purchase of Goods</option>
                                    <option value="other">Other</option>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">TDS Rate (%)</label>
                                <input type="number" id="s_tds_rate" class="form-control" value="0" step="0.01">
                            </div>
                            <div class="col-md-4">
                                <div class="form-check form-switch mt-4">
                                    <input class="form-check-input" type="checkbox" id="s_tds">
                                    <label class="form-check-label" for="s_tds">TDS Applicable</label>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">TAN</label>
                                <input type="text" id="s_tan" class="form-control" maxlength="10" placeholder="ABCD01234E">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Supplier Category</label>
                                <input type="text" id="s_category" class="form-control" placeholder="e.g. Raw Materials, IT Services">
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary" id="saveSupplierBtn">
                    <i class="fas fa-save me-1"></i>Save Supplier
                </button>
            </div>
        </div>
    </div>
</div>

<script>
let supplierModal = null;

document.addEventListener('DOMContentLoaded', function() {
    const modalElement = document.getElementById('supplierModal');
    if (modalElement && typeof bootstrap !== 'undefined') {
        supplierModal = new bootstrap.Modal(modalElement);
    }
    
    const newBtn = document.getElementById('newSupplierBtn');
    if (newBtn) newBtn.addEventListener('click', function(e) { e.preventDefault(); openModal(); });
    
    const addFirstLink = document.getElementById('addFirstSupplier');
    if (addFirstLink) addFirstLink.addEventListener('click', function(e) { e.preventDefault(); openModal(); });
    
    const saveBtn = document.getElementById('saveSupplierBtn');
    if (saveBtn) saveBtn.addEventListener('click', function() { saveSupplier(); });
    
    const gstinInput = document.getElementById('s_gstin');
    if (gstinInput) gstinInput.addEventListener('input', function() { validateGstin(this); });
});

window.openModal = function() {
    document.getElementById('modalTitle').innerHTML = 'New Supplier';
    document.getElementById('s_id').value = '';
    
    const fields = ['s_code','s_name','s_legal_name','s_gstin','s_pan','s_tan','s_email','s_phone','s_mobile','s_website','s_msme_no','s_notes','s_addr1','s_addr2','s_city','s_state','s_state_code','s_pincode','s_bank_name','s_bank_acc','s_bank_ifsc','s_bank_branch','s_payment_terms','s_category'];
    fields.forEach(id => { const el = document.getElementById(id); if (el) el.value = ''; });
    
    document.getElementById('s_country').value = 'India';
    document.getElementById('s_ob').value = '0';
    document.getElementById('s_credit_limit').value = '0';
    document.getElementById('s_credit_days').value = '30';
    document.getElementById('s_tds_rate').value = '0';
    document.getElementById('s_lead_time').value = '0';
    document.getElementById('s_active').checked = true;
    document.getElementById('s_tds').checked = false;
    document.getElementById('s_type').value = 'trader';
    document.getElementById('s_ob_type').value = 'credit';
    document.getElementById('s_bank_type').value = 'current';
    document.getElementById('s_msme_type').value = '';
    document.getElementById('s_account_id').value = '';
    
    if (supplierModal) supplierModal.show();
    else alert('Please refresh the page and try again.');
};

window.editSupplier = function(id) {
    fetch('', { method: 'POST', headers: {'Content-Type': 'application/x-www-form-urlencoded'}, body: new URLSearchParams({action:'get', id: id}) })
    .then(r => r.json())
    .then(s => {
        if (!s || !s.id) { showToast('Supplier not found', 'danger'); return; }
        document.getElementById('modalTitle').innerHTML = 'Edit Supplier';
        document.getElementById('s_id').value = s.id;
        document.getElementById('s_code').value = s.code || '';
        document.getElementById('s_name').value = s.name || '';
        document.getElementById('s_legal_name').value = s.legal_name || '';
        document.getElementById('s_gstin').value = s.gstin || '';
        document.getElementById('s_pan').value = s.pan || '';
        document.getElementById('s_tan').value = s.tan || '';
        document.getElementById('s_email').value = s.email || '';
        document.getElementById('s_phone').value = s.phone || '';
        document.getElementById('s_mobile').value = s.mobile || '';
        document.getElementById('s_website').value = s.website || '';
        document.getElementById('s_msme_no').value = s.msme_no || '';
        document.getElementById('s_msme_type').value = s.msme_type || '';
        document.getElementById('s_notes').value = s.notes || '';
        document.getElementById('s_addr1').value = s.address_line1 || '';
        document.getElementById('s_addr2').value = s.address_line2 || '';
        document.getElementById('s_city').value = s.city || '';
        document.getElementById('s_state').value = s.state || '';
        document.getElementById('s_state_code').value = s.state_code || '';
        document.getElementById('s_pincode').value = s.pincode || '';
        document.getElementById('s_country').value = s.country || 'India';
        document.getElementById('s_bank_name').value = s.bank_name || '';
        document.getElementById('s_bank_acc').value = s.bank_account_no || '';
        document.getElementById('s_bank_ifsc').value = s.bank_ifsc || '';
        document.getElementById('s_bank_branch').value = s.bank_branch || '';
        document.getElementById('s_bank_type').value = s.bank_account_type || 'current';
        document.getElementById('s_ob').value = s.opening_balance || 0;
        document.getElementById('s_ob_type').value = s.ob_type || 'credit';
        document.getElementById('s_credit_limit').value = s.credit_limit || 0;
        document.getElementById('s_credit_days').value = s.credit_days || 30;
        document.getElementById('s_payment_terms').value = s.payment_terms || '';
        document.getElementById('s_tds').checked = (s.tds_applicable == 1);
        document.getElementById('s_tds_section').value = s.tds_section || '';
        document.getElementById('s_tds_rate').value = s.tds_rate || 0;
        document.getElementById('s_category').value = s.supplier_category || '';
        document.getElementById('s_type').value = s.supplier_type || 'trader';
        document.getElementById('s_lead_time').value = s.lead_time_days || 0;
        document.getElementById('s_account_id').value = s.account_id || '';
        document.getElementById('s_active').checked = (s.is_active == 1);
        if (supplierModal) supplierModal.show();
    })
    .catch(err => showToast('Error: ' + err.message, 'danger'));
};

window.saveSupplier = function() {
    const id = document.getElementById('s_id').value;
    const name = document.getElementById('s_name').value.trim();
    if (!name) { showToast('Supplier name is required.', 'warning'); return; }
    
    fetch('', { method: 'POST', headers: {'Content-Type': 'application/x-www-form-urlencoded'}, body: new URLSearchParams({
        action: id ? 'update' : 'create', id: id, code: document.getElementById('s_code').value, name: name,
        legal_name: document.getElementById('s_legal_name').value, gstin: document.getElementById('s_gstin').value,
        pan: document.getElementById('s_pan').value, tan: document.getElementById('s_tan').value,
        email: document.getElementById('s_email').value, phone: document.getElementById('s_phone').value,
        mobile: document.getElementById('s_mobile').value, website: document.getElementById('s_website').value,
        msme_no: document.getElementById('s_msme_no').value, msme_type: document.getElementById('s_msme_type').value,
        notes: document.getElementById('s_notes').value, address_line1: document.getElementById('s_addr1').value,
        address_line2: document.getElementById('s_addr2').value, city: document.getElementById('s_city').value,
        state: document.getElementById('s_state').value, state_code: document.getElementById('s_state_code').value,
        pincode: document.getElementById('s_pincode').value, country: document.getElementById('s_country').value,
        bank_name: document.getElementById('s_bank_name').value, bank_account_no: document.getElementById('s_bank_acc').value,
        bank_ifsc: document.getElementById('s_bank_ifsc').value, bank_branch: document.getElementById('s_bank_branch').value,
        bank_account_type: document.getElementById('s_bank_type').value, opening_balance: document.getElementById('s_ob').value,
        ob_type: document.getElementById('s_ob_type').value, credit_limit: document.getElementById('s_credit_limit').value,
        credit_days: document.getElementById('s_credit_days').value, payment_terms: document.getElementById('s_payment_terms').value,
        tds_applicable: document.getElementById('s_tds').checked ? 1 : 0, tds_section: document.getElementById('s_tds_section').value,
        tds_rate: document.getElementById('s_tds_rate').value, supplier_category: document.getElementById('s_category').value,
        supplier_type: document.getElementById('s_type').value, lead_time_days: document.getElementById('s_lead_time').value,
        account_id: document.getElementById('s_account_id').value, is_active: document.getElementById('s_active').checked ? 1 : 0
    }) })
    .then(r => r.json())
    .then(res => { showToast(res.msg, res.ok ? 'success' : 'danger'); if (res.ok) { if (supplierModal) supplierModal.hide(); setTimeout(() => location.reload(), 800); } })
    .catch(err => showToast('Error: ' + err.message, 'danger'));
};

window.deleteSupplier = function(id, name) {
    if (!confirm('Delete supplier "' + name + '"?')) return;
    fetch('', { method: 'POST', headers: {'Content-Type': 'application/x-www-form-urlencoded'}, body: new URLSearchParams({action:'delete', id: id}) })
    .then(r => r.json())
    .then(res => { showToast(res.msg, res.ok ? 'success' : 'danger'); if (res.ok) setTimeout(() => location.reload(), 800); });
};

window.validateGstin = function(input) {
    const v = input.value.toUpperCase();
    input.value = v;
    const fb = document.getElementById('gstin_feedback');
    if (!v) { if (fb) fb.textContent = ''; return; }
    const valid = /^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z]{1}[1-9A-Z]{1}Z[0-9A-Z]{1}$/.test(v);
    if (fb) { fb.textContent = valid ? '✓ Valid GSTIN format' : '✗ Invalid GSTIN format'; fb.className = valid ? 'form-text text-success' : 'form-text text-danger'; }
    if (valid && v.length >= 2) { const sc = document.getElementById('s_state_code'); if (sc && !sc.value) sc.value = v.substring(0,2); }
};

window.showToast = function(msg, type) {
    if (typeof window.parent.showToast === 'function') window.parent.showToast(msg, type);
    else { const t = document.createElement('div'); t.className = `alert alert-${type} position-fixed bottom-0 end-0 m-3 shadow`; t.style.zIndex = 9999; t.style.minWidth = '250px'; t.innerHTML = `<i class="fas fa-${type === 'success' ? 'check-circle' : 'exclamation-circle'} me-2"></i> ${msg}`; document.body.appendChild(t); setTimeout(() => t.remove(), 3000); }
};
</script>

<?php include '../../templates/footer.php'; ?>