<?php
/**
 * modules/customers/index.php  — Customer Master
 */
require_once '../../config/config.php';
require_once 'Customer.php';

Auth::check();
$companyId = Auth::companyId();
$pageTitle = 'Customer Master';

// AJAX Actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    $action = $_POST['action'] ?? '';

    if ($action === 'create') {
        try {
            $id = Customer::create($_POST, $companyId);
            echo json_encode(['ok' => true, 'id' => $id, 'msg' => 'Customer created.']);
        } catch (Exception $e) {
            echo json_encode(['ok' => false, 'msg' => $e->getMessage()]);
        }
        exit;
    }

    if ($action === 'update') {
        try {
            Customer::update((int)$_POST['id'], $_POST, $companyId);
            echo json_encode(['ok' => true, 'msg' => 'Customer updated.']);
        } catch (Exception $e) {
            echo json_encode(['ok' => false, 'msg' => $e->getMessage()]);
        }
        exit;
    }

    if ($action === 'get') {
        $c = Customer::find((int)$_POST['id'], $companyId);
        echo json_encode($c ?: ['ok' => false]);
        exit;
    }

    if ($action === 'toggle_active') {
        $c = Customer::find((int)$_POST['id'], $companyId);
        if ($c) {
            Customer::update((int)$_POST['id'],
                array_merge($c, ['is_active' => $c['is_active'] ? 0 : 1]),
                $companyId
            );
            echo json_encode(['ok' => true, 'msg' => 'Status updated.']);
        } else {
            echo json_encode(['ok' => false, 'msg' => 'Not found.']);
        }
        exit;
    }

    echo json_encode(['ok' => false, 'msg' => 'Unknown action.']);
    exit;
}

$filters = [
    'search'    => $_GET['search']    ?? '',
    'is_active' => $_GET['is_active'] ?? '',
];
$page   = max(1, (int)($_GET['page'] ?? 1));
$result = Customer::getList($companyId, $filters, $page);
$topCustomers = Customer::getTopCustomers($companyId, 5);

// Dropdowns for form
$priceLists = Database::fetchAll(
    "SELECT id, name FROM price_lists WHERE company_id=? AND is_active=1 ORDER BY name",
    [$companyId]
);
$currencies = Currency::getActive($companyId);
$arAccounts = Database::fetchAll(
    "SELECT id, code, name FROM chart_of_accounts
     WHERE company_id=? AND is_group=0 AND is_active=1
       AND account_type_id IN (SELECT id FROM account_types WHERE code='ASSET')
     ORDER BY code",
    [$companyId]
);

include '../../templates/header.php';
?>

<div class="page-header">
    <h1><i class="fas fa-users me-2 text-info"></i>Customer Master</h1>
    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#customerModal">
        <i class="fas fa-plus"></i> New Customer
    </button>
</div>

<!-- Top Customers Strip -->
<?php if (!empty($topCustomers)): ?>
<div class="row g-2 mb-3">
    <?php foreach ($topCustomers as $tc): ?>
    <div class="col-md-2">
        <div class="summary-card" style="border-left:4px solid #2563EB">
            <div class="label small"><?= htmlspecialchars($tc['name']) ?></div>
            <div class="value" style="font-size:16px"><?= Currency::format($tc['total_revenue'], $companyId) ?></div>
            <small class="text-muted"><?= $tc['invoice_count'] ?> invoices</small>
        </div>
    </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<!-- Filters -->
<div class="card mb-3">
    <div class="card-body py-2">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-md-4">
                <input type="text" name="search" class="form-control form-control-sm"
                       placeholder="Search name, code, phone, email..."
                       value="<?= htmlspecialchars($filters['search']) ?>">
            </div>
            <div class="col-md-2">
                <select name="is_active" class="form-select form-select-sm">
                    <option value="">All Status</option>
                    <option value="1" <?= $filters['is_active']==='1'?'selected':'' ?>>Active</option>
                    <option value="0" <?= $filters['is_active']==='0'?'selected':'' ?>>Inactive</option>
                </select>
            </div>
            <div class="col-auto">
                <button type="submit" class="btn btn-sm btn-primary">
                    <i class="fas fa-search"></i> Search
                </button>
                <a href="index.php" class="btn btn-sm btn-outline-secondary ms-1">Reset</a>
            </div>
        </form>
    </div>
</div>

<!-- Customer Table -->
<div class="card">
    <div class="card-body p-0">
        <table class="stmt-table">
            <thead>
                <tr>
                    <th style="width:90px">Code</th>
                    <th>Name</th>
                    <th>Contact</th>
                    <th style="width:80px" class="text-center">Credit Days</th>
                    <th style="width:110px" class="text-end">Credit Limit</th>
                    <th style="width:120px" class="text-end">Outstanding</th>
                    <th style="width:70px" class="text-center">Status</th>
                    <th style="width:110px" class="text-center">Actions</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($result['rows'])): ?>
            <tr><td colspan="8" class="text-center py-4 text-muted">No customers found.</td></tr>
            <?php else: ?>
            <?php foreach ($result['rows'] as $c): ?>
            <tr>
                <td><code><?= htmlspecialchars($c['code']) ?></code></td>
                <td>
                    <div class="fw-medium"><?= htmlspecialchars($c['name']) ?></div>
                    <?php if ($c['city']): ?>
                    <small class="text-muted"><?= htmlspecialchars($c['city']) ?><?= $c['state'] ? ', '.$c['state'] : '' ?></small>
                    <?php endif; ?>
                    <?php if ($c['price_list_name']): ?>
                    <small class="badge bg-light text-dark border ms-1"><?= htmlspecialchars($c['price_list_name']) ?></small>
                    <?php endif; ?>
                </td>
                <td>
                    <?php if ($c['phone'] || $c['mobile']): ?>
                    <div class="small"><i class="fas fa-phone me-1 text-muted"></i><?= htmlspecialchars($c['phone'] ?: $c['mobile']) ?></div>
                    <?php endif; ?>
                    <?php if ($c['email']): ?>
                    <div class="small"><i class="fas fa-envelope me-1 text-muted"></i><?= htmlspecialchars($c['email']) ?></div>
                    <?php endif; ?>
                </td>
                <td class="text-center"><?= $c['credit_days'] ?> days</td>
                <td class="text-end"><?= $c['credit_limit'] > 0 ? Currency::format($c['credit_limit'], $companyId) : '—' ?></td>
                <td class="text-end <?= $c['outstanding'] > 0 ? 'text-danger fw-medium' : 'text-muted' ?>">
                    <?= $c['outstanding'] > 0 ? Currency::format($c['outstanding'], $companyId) : '—' ?>
                </td>
                <td class="text-center">
                    <span class="badge bg-<?= $c['is_active'] ? 'success' : 'secondary' ?>">
                        <?= $c['is_active'] ? 'Active' : 'Inactive' ?>
                    </span>
                </td>
                <td class="text-center">
                    <div class="btn-group btn-group-sm">
                        <a href="statement.php?id=<?= $c['id'] ?>"
                           class="btn btn-outline-info btn-xs" title="Statement">
                            <i class="fas fa-file-alt"></i>
                        </a>
                        <button class="btn btn-outline-primary btn-xs"
                                onclick="editCustomer(<?= $c['id'] ?>)" title="Edit">
                            <i class="fas fa-edit"></i>
                        </button>
                        <button class="btn btn-outline-<?= $c['is_active']?'danger':'success' ?> btn-xs"
                                onclick="confirmAction('index.php',{action:'toggle_active',id:<?= $c['id'] ?>},
                                null, ()=>location.reload())"
                                title="<?= $c['is_active'] ? 'Deactivate' : 'Activate' ?>">
                            <i class="fas fa-<?= $c['is_active'] ? 'ban' : 'check' ?>"></i>
                        </button>
                    </div>
                </td>
            </tr>
            <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Pagination -->
<?php if ($result['total_pages'] > 1): ?>
<nav class="mt-3">
    <ul class="pagination pagination-sm justify-content-center">
        <?php for ($p = 1; $p <= $result['total_pages']; $p++): ?>
        <li class="page-item <?= $p===$result['page']?'active':'' ?>">
            <a class="page-link" href="?<?= http_build_query(array_merge($filters,['page'=>$p])) ?>"><?= $p ?></a>
        </li>
        <?php endfor; ?>
    </ul>
</nav>
<?php endif; ?>

<!-- Customer Modal (Create / Edit) -->
<div class="modal fade" id="customerModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="customerModalTitle">New Customer</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="custId" value="">
                <div class="row g-3">
                    <!-- Basic Info -->
                    <div class="col-md-3">
                        <label class="form-label small">Customer Code</label>
                        <input type="text" id="custCode" class="form-control form-control-sm"
                               placeholder="Auto-generated">
                    </div>
                    <div class="col-md-5">
                        <label class="form-label small">Name <span class="text-danger">*</span></label>
                        <input type="text" id="custName" class="form-control form-control-sm" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small">Legal Name</label>
                        <input type="text" id="custLegal" class="form-control form-control-sm">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small">Phone</label>
                        <input type="text" id="custPhone" class="form-control form-control-sm">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small">Mobile</label>
                        <input type="text" id="custMobile" class="form-control form-control-sm">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small">Email</label>
                        <input type="email" id="custEmail" class="form-control form-control-sm">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small">GSTIN / VAT No</label>
                        <input type="text" id="custGstin" class="form-control form-control-sm">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small">PAN / TIN</label>
                        <input type="text" id="custPan" class="form-control form-control-sm">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small">Price List</label>
                        <select id="custPriceList" class="form-select form-select-sm">
                            <option value="">Default</option>
                            <?php foreach ($priceLists as $pl): ?>
                            <option value="<?= $pl['id'] ?>"><?= htmlspecialchars($pl['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <!-- Address -->
                    <div class="col-md-6">
                        <label class="form-label small">Address Line 1</label>
                        <input type="text" id="custAddr1" class="form-control form-control-sm">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small">Address Line 2</label>
                        <input type="text" id="custAddr2" class="form-control form-control-sm">
                    </div>
                    <div class="col-md-3"><label class="form-label small">City</label>
                        <input type="text" id="custCity" class="form-control form-control-sm">
                    </div>
                    <div class="col-md-3"><label class="form-label small">State</label>
                        <input type="text" id="custState" class="form-control form-control-sm">
                    </div>
                    <div class="col-md-3"><label class="form-label small">Country</label>
                        <input type="text" id="custCountry" class="form-control form-control-sm" value="Bangladesh">
                    </div>
                    <div class="col-md-3"><label class="form-label small">Postcode</label>
                        <input type="text" id="custPin" class="form-control form-control-sm">
                    </div>
                    <!-- Credit -->
                    <div class="col-md-4">
                        <label class="form-label small">Credit Limit</label>
                        <input type="number" id="custCreditLimit" class="form-control form-control-sm"
                               value="0" min="0" step="0.01">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small">Credit Days</label>
                        <input type="number" id="custCreditDays" class="form-control form-control-sm"
                               value="30" min="0">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small">Opening Balance</label>
                        <div class="input-group input-group-sm">
                            <input type="number" id="custOb" class="form-control" value="0" min="0" step="0.01">
                            <select id="custObType" class="form-select" style="max-width:80px">
                                <option value="debit">Dr</option>
                                <option value="credit">Cr</option>
                            </select>
                        </div>
                    </div>
                    <div class="col-md-12">
                        <label class="form-label small">Notes</label>
                        <textarea id="custNotes" class="form-control form-control-sm" rows="2"></textarea>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-primary btn-sm" onclick="saveCustomer()">
                    <i class="fas fa-save"></i> Save
                </button>
                <button class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
            </div>
        </div>
    </div>
</div>

<script>
let custModal;
document.addEventListener('DOMContentLoaded', () => {
    custModal = new bootstrap.Modal(document.getElementById('customerModal'));
});

function editCustomer(id) {
    fetch('index.php', {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: new URLSearchParams({action: 'get', id})
    })
    .then(r => r.json())
    .then(c => {
        if (!c || !c.id) { showToast('Not found','danger'); return; }
        document.getElementById('custId').value         = c.id;
        document.getElementById('custCode').value       = c.code || '';
        document.getElementById('custName').value       = c.name || '';
        document.getElementById('custLegal').value      = c.legal_name || '';
        document.getElementById('custPhone').value      = c.phone || '';
        document.getElementById('custMobile').value     = c.mobile || '';
        document.getElementById('custEmail').value      = c.email || '';
        document.getElementById('custGstin').value      = c.gstin || '';
        document.getElementById('custPan').value        = c.pan || '';
        document.getElementById('custPriceList').value  = c.price_list_id || '';
        document.getElementById('custAddr1').value      = c.address_line1 || '';
        document.getElementById('custAddr2').value      = c.address_line2 || '';
        document.getElementById('custCity').value       = c.city || '';
        document.getElementById('custState').value      = c.state || '';
        document.getElementById('custCountry').value    = c.country || 'Bangladesh';
        document.getElementById('custPin').value        = c.pincode || '';
        document.getElementById('custCreditLimit').value= c.credit_limit || 0;
        document.getElementById('custCreditDays').value = c.credit_days || 30;
        document.getElementById('custOb').value         = c.opening_balance || 0;
        document.getElementById('custObType').value     = c.ob_type || 'debit';
        document.getElementById('custNotes').value      = c.notes || '';
        document.getElementById('customerModalTitle').textContent = 'Edit Customer';
        custModal.show();
    });
}

function saveCustomer() {
    const id = document.getElementById('custId').value;
    const payload = {
        action:           id ? 'update' : 'create',
        id,
        code:             document.getElementById('custCode').value,
        name:             document.getElementById('custName').value,
        legal_name:       document.getElementById('custLegal').value,
        phone:            document.getElementById('custPhone').value,
        mobile:           document.getElementById('custMobile').value,
        email:            document.getElementById('custEmail').value,
        gstin:            document.getElementById('custGstin').value,
        pan:              document.getElementById('custPan').value,
        price_list_id:    document.getElementById('custPriceList').value,
        address_line1:    document.getElementById('custAddr1').value,
        address_line2:    document.getElementById('custAddr2').value,
        city:             document.getElementById('custCity').value,
        state:            document.getElementById('custState').value,
        country:          document.getElementById('custCountry').value,
        pincode:          document.getElementById('custPin').value,
        credit_limit:     document.getElementById('custCreditLimit').value,
        credit_days:      document.getElementById('custCreditDays').value,
        opening_balance:  document.getElementById('custOb').value,
        ob_type:          document.getElementById('custObType').value,
        notes:            document.getElementById('custNotes').value,
        is_active:        1,
    };

    fetch('index.php', {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: new URLSearchParams(payload)
    })
    .then(r => r.json())
    .then(res => {
        showToast(res.msg, res.ok ? 'success' : 'danger');
        if (res.ok) { custModal.hide(); location.reload(); }
    });
}

// Reset modal on open for new
document.getElementById('customerModal').addEventListener('show.bs.modal', e => {
    if (!e.relatedTarget) return; // triggered by editCustomer — already filled
    document.getElementById('custId').value = '';
    document.getElementById('customerModalTitle').textContent = 'New Customer';
    ['custCode','custName','custLegal','custPhone','custMobile','custEmail',
     'custGstin','custPan','custAddr1','custAddr2','custCity','custState','custPin','custNotes'
    ].forEach(id => document.getElementById(id).value = '');
    document.getElementById('custCountry').value    = 'Bangladesh';
    document.getElementById('custCreditLimit').value= '0';
    document.getElementById('custCreditDays').value = '30';
    document.getElementById('custOb').value         = '0';
    document.getElementById('custObType').value     = 'debit';
    document.getElementById('custPriceList').value  = '';
});
</script>

<?php include '../../templates/footer.php'; ?>
