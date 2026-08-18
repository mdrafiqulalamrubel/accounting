<?php
require_once '../../config/config.php';
require_once '../../core/Database.php';
require_once '../../core/Auth.php';
require_once '../../core/Currency.php';
require_once 'Account.php';

Auth::check();
$companyId = Auth::companyId();

// Handle AJAX requests
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['action'])) {
    header('Content-Type: application/json');

    $action = $_POST['action'];

    if ($action === 'create') {
        try {
            $id = Account::create($_POST, $companyId);
            echo json_encode(['ok' => true, 'id' => $id, 'msg' => 'Account created successfully.']);
        } catch (Exception $e) {
            echo json_encode(['ok' => false, 'msg' => $e->getMessage()]);
        }
        exit;
    }

    if ($action === 'update') {
        try {
            Account::update((int)$_POST['id'], $_POST, $companyId);
            echo json_encode(['ok' => true, 'msg' => 'Account updated successfully.']);
        } catch (Exception $e) {
            echo json_encode(['ok' => false, 'msg' => $e->getMessage()]);
        }
        exit;
    }

    if ($action === 'delete') {
        $result = Account::delete((int)$_POST['id'], $companyId);
        echo json_encode($result);
        exit;
    }

    if ($action === 'get') {
        $acc = Account::find((int)$_POST['id'], $companyId);
        echo json_encode($acc ?: ['ok' => false]);
        exit;
    }
}

$accountTypes = Database::fetchAll('SELECT * FROM account_types ORDER BY sort_order');
$currencies   = Currency::getActive($companyId);
$tree         = Account::getTree($companyId);
$flat         = Account::getFlat($companyId);
$company      = Company::getCurrent();

include '../../templates/header.php';
?>

<div class="page-header d-flex justify-content-between align-items-center">
    <h1>Chart of Accounts</h1>
    <div class="d-flex gap-2">
        <button class="btn btn-outline-secondary" onclick="window.print()">
            <i class="fas fa-print"></i> Print
        </button>
        <button class="btn btn-primary" id="newAccountBtn">
            <i class="fas fa-plus"></i> New Account
        </button>
    </div>
</div>

<!-- Search & Filter Bar (hidden when printing) -->
<div class="card mb-3 no-print">
    <div class="card-body py-2">
        <div class="row g-2 align-items-center">
            <div class="col-md-4">
                <input type="text" id="searchAccounts" class="form-control"
                       placeholder="Search accounts..." oninput="filterTree()">
            </div>
            <div class="col-md-3">
                <select id="filterType" class="form-select" onchange="filterTree()">
                    <option value="">All Types</option>
                    <?php foreach ($accountTypes as $t): ?>
                    <option value="<?= $t['code'] ?>"><?= htmlspecialchars($t['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <select id="filterKind" class="form-select" onchange="filterTree()">
                    <option value="">All</option>
                    <option value="group">Groups Only</option>
                    <option value="ledger">Ledgers Only</option>
                </select>
            </div>
            <div class="col-auto ms-auto">
                <button class="btn btn-sm btn-outline-secondary" onclick="expandAll()">Expand All</button>
                <button class="btn btn-sm btn-outline-secondary" onclick="collapseAll()">Collapse All</button>
            </div>
        </div>
    </div>
</div>

<!-- Print Header (visible only when printing) -->
<div class="print-header" style="display:none; text-align:center; margin-bottom:30px;">
    <h2><?= htmlspecialchars($company['name'] ?? APP_NAME) ?></h2>
    <h3>Chart of Accounts</h3>
    <p>Generated on: <?= date('d-m-Y h:i A') ?></p>
    <hr>
</div>

<!-- Account Tree Table -->
<div class="card">
    <div class="table-responsive">
        <table class="table table-hover table-sm mb-0" id="coaTable">
            <thead class="table-dark">
                <tr>
                    <th style="width:36px"></th>
                    <th>Code</th>
                    <th>Account Name</th>
                    <th>Type</th>
                    <th>Kind</th>
                    <th class="text-end">Opening Balance</th>
                    <th class="text-center">Status</th>
                    <th class="text-center no-print" style="width:120px">Actions</th>
                </tr>
            </thead>
            <tbody id="treeBody">
                <?php renderTree($tree, 0); ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Modal: Create / Edit Account -->
<div class="modal fade" id="accountModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="modalTitle">New Account</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="accountId">
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label">Account Code <span class="text-danger">*</span></label>
                        <input type="text" id="f_code" class="form-control"
                               placeholder="e.g. 1001" required>
                    </div>
                    <div class="col-md-8">
                        <label class="form-label">Account Name <span class="text-danger">*</span></label>
                        <input type="text" id="f_name" class="form-control"
                               placeholder="e.g. Cash in Hand" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Account Type <span class="text-danger">*</span></label>
                        <select id="f_account_type_id" class="form-select" required>
                            <option value="">Select type...</option>
                            <?php foreach ($accountTypes as $t): ?>
                            <option value="<?= $t['id'] ?>"><?= htmlspecialchars($t['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Parent Account</label>
                        <select id="f_parent_id" class="form-select">
                            <option value="">— Root Level —</option>
                            <?php foreach ($flat as $a): ?>
                            <option value="<?= $a['id'] ?>"
                                    data-group="<?= $a['is_group'] ?>">
                                <?= htmlspecialchars($a['display_name']) ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Account Kind</label>
                        <div class="d-flex gap-3 mt-1">
                            <div class="form-check">
                                <input class="form-check-input" type="radio"
                                       name="is_group" id="kind_ledger" value="0" checked>
                                <label class="form-check-label" for="kind_ledger">Ledger</label>
                            </div>
                            <div class="form-check">
                                <input class="form-check-input" type="radio"
                                       name="is_group" id="kind_group" value="1">
                                <label class="form-check-label" for="kind_group">Group/Header</label>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Is Bank Account?</label>
                        <div class="form-check form-switch mt-1">
                            <input class="form-check-input" type="checkbox" id="f_is_bank"
                                   onchange="toggleBankFields()">
                            <label class="form-check-label" for="f_is_bank">Bank Account</label>
                        </div>
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" id="f_is_cash">
                            <label class="form-check-label" for="f_is_cash">Cash Account</label>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Currency</label>
                        <select id="f_currency_id" class="form-select">
                            <option value="">Default</option>
                            <?php foreach ($currencies as $c): ?>
                            <option value="<?= $c['id'] ?>">
                                <?= htmlspecialchars($c['code'] . ' — ' . $c['name']) ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <!-- Bank fields (shown conditionally) -->
                    <div class="col-12" id="bankFields" style="display:none">
                        <div class="card bg-light p-3">
                            <div class="row g-2">
                                <div class="col-md-6">
                                    <label class="form-label">Bank Name</label>
                                    <input type="text" id="f_bank_name" class="form-control"
                                           placeholder="e.g. Dhaka Bank Ltd.">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label">Account Number</label>
                                    <input type="text" id="f_bank_account_no" class="form-control"
                                           placeholder="e.g. 1234567890">
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Opening Balance -->
                    <div class="col-md-6">
                        <label class="form-label">Opening Balance</label>
                        <input type="number" id="f_opening_balance" class="form-control"
                               value="0" step="0.01" min="0">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">OB Type</label>
                        <select id="f_ob_type" class="form-select">
                            <option value="debit">Debit (Dr)</option>
                            <option value="credit">Credit (Cr)</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Sort Order</label>
                        <input type="number" id="f_sort_order" class="form-control" value="0">
                    </div>
                    <div class="col-12">
                        <label class="form-label">Description</label>
                        <textarea id="f_description" class="form-control" rows="2"></textarea>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary" id="saveAccountBtn">
                    <i class="fas fa-save"></i> Save Account
                </button>
            </div>
        </div>
    </div>
</div>

<?php
// Render tree rows recursively
function renderTree(array $nodes, int $depth): void {
    foreach ($nodes as $node) {
        $indent  = $depth * 20;
        $hasKids = !empty($node['children']);
        $badge   = $node['is_group']
            ? '<span class="badge bg-secondary">Group</span>'
            : '<span class="badge bg-success">Ledger</span>';
        $status  = $node['is_active']
            ? '<span class="badge bg-success">Active</span>'
            : '<span class="badge bg-secondary">Inactive</span>';
        $ob = number_format((float)$node['opening_balance'], 2)
            . ' ' . strtoupper($node['ob_type']);

        $rowClass = $node['is_group'] ? 'table-light fw-semibold' : '';
        echo "<tr class='account-row $rowClass'
                  data-id='{$node['id']}'
                  data-type='{$node['type_code']}'
                  data-kind='" . ($node['is_group'] ? 'group' : 'ledger') . "'
                  data-name='" . htmlspecialchars($node['name'], ENT_QUOTES) . "'
                  data-depth='$depth'>";

        // Toggle column
        echo "<td class='text-center' style='padding-left:{$indent}px'>";
        if ($hasKids) {
            echo "<button class='btn btn-xs btn-link toggle-btn p-0' onclick='toggleRow(this)'>
                    <i class='fas fa-chevron-down'></i>
                  </button>";
        }
        echo "</td>";

        echo "<td style='padding-left:{$indent}px'>
                <code class='text-muted small'>{$node['code']}</code>
              </td>";
        echo "<td style='padding-left:" . ($hasKids ? 0 : 4) . "px'>
                " . htmlspecialchars($node['name']) . "
              </td>";
        echo "<td><small class='text-muted'>" . htmlspecialchars($node['type_name']) . "</small></td>";
        echo "<td>$badge</td>";
        echo "<td class='text-end'><small>$ob</small></td>";
        echo "<td class='text-center'>$status</td>";
        echo "<td class='text-center no-print'>
                <button class='btn btn-xs btn-outline-primary me-1'
                        onclick='editAccount({$node['id']})' title='Edit'>
                    <i class='fas fa-edit'></i>
                </button>
                <button class='btn btn-xs btn-outline-success me-1'
                        onclick='addChild({$node['id']})' title='Add Sub-Account'>
                    <i class='fas fa-plus'></i>
                </button>
                <button class='btn btn-xs btn-outline-danger'
                        onclick='deleteAccount({$node['id']}, \"{$node['name']}\")' title='Delete'>
                    <i class='fas fa-trash'></i>
                </button>
              </td>";
        echo "</tr>";

        if ($hasKids) {
            renderTree($node['children'], $depth + 1);
        }
    }
}
?>

<script>
// Wait for DOM to be fully loaded
document.addEventListener('DOMContentLoaded', function() {
    // Initialize modal only after DOM is ready
    if (typeof bootstrap !== 'undefined') {
        window.accountModal = new bootstrap.Modal(document.getElementById('accountModal'));
    }
    
    // New Account button
    const newBtn = document.getElementById('newAccountBtn');
    if (newBtn) {
        newBtn.addEventListener('click', function() {
            openModal();
        });
    }
    
    // Save Account button
    const saveBtn = document.getElementById('saveAccountBtn');
    if (saveBtn) {
        saveBtn.addEventListener('click', function() {
            saveAccount();
        });
    }
});

// Print functionality - show print header before printing
window.onbeforeprint = function() {
    var printHeader = document.querySelector('.print-header');
    if (printHeader) {
        printHeader.style.display = 'block';
    }
    // Expand all rows for printing
    expandAll();
};

window.onafterprint = function() {
    var printHeader = document.querySelector('.print-header');
    if (printHeader) {
        printHeader.style.display = 'none';
    }
};

// Use window object to make functions globally available
window.openModal = function(parentId = null) {
    console.log('openModal called');
    
    document.getElementById('modalTitle').textContent = 'New Account';
    document.getElementById('accountId').value = '';
    document.getElementById('f_code').value = '';
    document.getElementById('f_name').value = '';
    document.getElementById('f_account_type_id').value = '';
    document.getElementById('f_parent_id').value = parentId || '';
    document.getElementById('f_opening_balance').value = '0';
    document.getElementById('f_ob_type').value = 'debit';
    document.getElementById('f_sort_order').value = '0';
    document.getElementById('f_description').value = '';
    document.getElementById('f_is_bank').checked = false;
    document.getElementById('f_is_cash').checked = false;
    document.getElementById('f_bank_name').value = '';
    document.getElementById('f_bank_account_no').value = '';
    
    var ledgerRadio = document.querySelector('input[name="is_group"][value="0"]');
    if (ledgerRadio) ledgerRadio.checked = true;
    
    document.getElementById('bankFields').style.display = 'none';
    
    if (window.accountModal) {
        window.accountModal.show();
    } else if (typeof bootstrap !== 'undefined') {
        window.accountModal = new bootstrap.Modal(document.getElementById('accountModal'));
        window.accountModal.show();
    }
};

window.addChild = function(parentId) {
    window.openModal(parentId);
};

window.editAccount = function(id) {
    fetch('', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: new URLSearchParams({ action: 'get', id: id })
    })
    .then(function(r) { return r.json(); })
    .then(function(acc) {
        if (!acc.id) {
            alert('Account not found');
            return;
        }
        
        document.getElementById('modalTitle').textContent = 'Edit Account';
        document.getElementById('accountId').value = acc.id;
        document.getElementById('f_code').value = acc.code;
        document.getElementById('f_name').value = acc.name;
        document.getElementById('f_account_type_id').value = acc.account_type_id;
        document.getElementById('f_parent_id').value = acc.parent_id || '';
        document.getElementById('f_opening_balance').value = acc.opening_balance;
        document.getElementById('f_ob_type').value = acc.ob_type;
        document.getElementById('f_sort_order').value = acc.sort_order;
        document.getElementById('f_description').value = acc.description || '';
        document.getElementById('f_is_bank').checked = acc.is_bank == 1;
        document.getElementById('f_is_cash').checked = acc.is_cash == 1;
        document.getElementById('f_bank_name').value = acc.bank_name || '';
        document.getElementById('f_bank_account_no').value = acc.bank_account_no || '';
        
        var groupRadio = document.querySelector('input[name="is_group"][value="' + acc.is_group + '"]');
        if (groupRadio) groupRadio.checked = true;
        
        document.getElementById('f_currency_id').value = acc.currency_id || '';
        
        window.toggleBankFields();
        
        if (window.accountModal) {
            window.accountModal.show();
        } else if (typeof bootstrap !== 'undefined') {
            window.accountModal = new bootstrap.Modal(document.getElementById('accountModal'));
            window.accountModal.show();
        }
    })
    .catch(function(err) {
        alert('Error: ' + err.message);
    });
};

window.saveAccount = function() {
    var id = document.getElementById('accountId').value;
    var data = {
        action: id ? 'update' : 'create',
        id: id,
        code: document.getElementById('f_code').value.trim(),
        name: document.getElementById('f_name').value.trim(),
        account_type_id: document.getElementById('f_account_type_id').value,
        parent_id: document.getElementById('f_parent_id').value,
        is_group: document.querySelector('input[name="is_group"]:checked') ? document.querySelector('input[name="is_group"]:checked').value : '0',
        is_bank: document.getElementById('f_is_bank').checked ? 1 : 0,
        is_cash: document.getElementById('f_is_cash').checked ? 1 : 0,
        bank_name: document.getElementById('f_bank_name').value,
        bank_account_no: document.getElementById('f_bank_account_no').value,
        opening_balance: document.getElementById('f_opening_balance').value,
        ob_type: document.getElementById('f_ob_type').value,
        currency_id: document.getElementById('f_currency_id').value,
        sort_order: document.getElementById('f_sort_order').value,
        description: document.getElementById('f_description').value
    };

    if (!data.code || !data.name || !data.account_type_id) {
        alert('Code, Name, and Type are required.');
        return;
    }

    fetch('', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: new URLSearchParams(data)
    })
    .then(function(r) { return r.json(); })
    .then(function(res) {
        if (res.ok) {
            if (window.accountModal) window.accountModal.hide();
            if (typeof window.showToast === 'function') {
                window.showToast(res.msg, 'success');
            } else {
                alert(res.msg);
            }
            setTimeout(function() { location.reload(); }, 800);
        } else {
            if (typeof window.showToast === 'function') {
                window.showToast(res.msg, 'danger');
            } else {
                alert(res.msg);
            }
        }
    });
};

window.deleteAccount = function(id, name) {
    if (!confirm('Delete account "' + name + '"?\nThis cannot be undone.')) return;
    
    fetch('', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: new URLSearchParams({ action: 'delete', id: id })
    })
    .then(function(r) { return r.json(); })
    .then(function(res) {
        if (res.ok) {
            if (typeof window.showToast === 'function') {
                window.showToast(res.msg, 'success');
            } else {
                alert(res.msg);
            }
            setTimeout(function() { location.reload(); }, 800);
        } else {
            if (typeof window.showToast === 'function') {
                window.showToast(res.msg, 'danger');
            } else {
                alert(res.msg);
            }
        }
    });
};

window.toggleBankFields = function() {
    var show = document.getElementById('f_is_bank').checked;
    document.getElementById('bankFields').style.display = show ? 'block' : 'none';
};

window.toggleRow = function(btn) {
    var tr = btn.closest('tr');
    var depth = parseInt(tr.dataset.depth);
    var icon = btn.querySelector('i');
    var isOpen = icon.classList.contains('fa-chevron-down');

    icon.classList.toggle('fa-chevron-down', !isOpen);
    icon.classList.toggle('fa-chevron-right', isOpen);

    var next = tr.nextElementSibling;
    while (next) {
        var nd = parseInt(next.dataset.depth);
        if (isNaN(nd) || nd <= depth) break;
        next.style.display = isOpen ? 'none' : '';
        next = next.nextElementSibling;
    }
};

window.expandAll = function() {
    document.querySelectorAll('.account-row').forEach(function(r) { r.style.display = ''; });
    document.querySelectorAll('.toggle-btn i').forEach(function(i) {
        i.classList.add('fa-chevron-down');
        i.classList.remove('fa-chevron-right');
    });
};

window.collapseAll = function() {
    document.querySelectorAll('.account-row').forEach(function(r) {
        var depth = parseInt(r.dataset.depth);
        if (depth > 0) r.style.display = 'none';
    });
    document.querySelectorAll('.toggle-btn i').forEach(function(i) {
        i.classList.remove('fa-chevron-down');
        i.classList.add('fa-chevron-right');
    });
};

window.filterTree = function() {
    var q = document.getElementById('searchAccounts').value.toLowerCase();
    var type = document.getElementById('filterType').value;
    var kind = document.getElementById('filterKind').value;

    document.querySelectorAll('.account-row').forEach(function(row) {
        var name = (row.dataset.name || '').toLowerCase();
        var rowType = row.dataset.type || '';
        var rowKind = row.dataset.kind || '';
        var matchQ = !q || name.indexOf(q) !== -1;
        var matchT = !type || rowType === type;
        var matchK = !kind || rowKind === kind;
        row.style.display = (matchQ && matchT && matchK) ? '' : 'none';
    });
};

// Simple fallback toast if footer's showToast is not available
if (typeof window.showToast !== 'function') {
    window.showToast = function(msg, type) {
        var t = document.createElement('div');
        t.className = 'alert alert-' + type + ' position-fixed bottom-0 end-0 m-3 shadow';
        t.style.zIndex = 9999;
        t.textContent = msg;
        document.body.appendChild(t);
        setTimeout(function() { t.remove(); }, 3000);
    };
}

console.log('Chart of Accounts JavaScript loaded');
</script>

<style>
@media print {
    .no-print, .sidebar, .topbar, .page-header .btn, .card .no-print {
        display: none !important;
    }
    .main {
        margin: 0 !important;
        padding: 0 !important;
    }
    .card {
        border: none !important;
        box-shadow: none !important;
    }
    .table {
        width: 100% !important;
    }
    .print-header {
        display: block !important;
    }
    body {
        background: white;
        font-size: 12px;
    }
    .badge {
        border: 1px solid #ccc;
        background: none !important;
        color: #333 !important;
    }
}
</style>

<?php include '../../templates/footer.php'; ?>