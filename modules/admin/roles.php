<?php
/**
 * modules/admin/roles.php — User Role & Permission Management
 */
require_once dirname(__DIR__, 2) . '/config/config.php';
Auth::check();
$companyId = Auth::companyId();
$pageTitle = 'Roles & Permissions';

// Module-Based & Menu-Based Permission Tree
$PERM_TREE = [
    'acc' => [
        'name'  => '📊 Accounting & Banking',
        'perms' => [
            'accounts.view'      => 'View Chart of Accounts',
            'accounts.create'    => 'Create Accounts',
            'accounts.edit'      => 'Edit Accounts',
            'accounts.delete'    => 'Delete Accounts',
            'journal.view'       => 'View Journal Entries',
            'journal.create'     => 'Create Journal Vouchers',
            'journal.post'       => 'Post Journal Entries',
            'journal.reverse'    => 'Reverse Vouchers',
            'cashbook.view'      => 'View Cashbook',
            'cashbook.voucher'   => 'Cash Vouchers',
            'bankbook.view'      => 'View Bankbook',
            'bankbook.voucher'   => 'Bank Vouchers',
            'cheques.view'       => 'View Cheques',
            'cheques.create'     => 'Create Cheques',
            'cheques.clear'      => 'Clear/Bounce Cheques',
            'interest.view'      => 'View Interest Calculations',
            'interest.calculate' => 'Calculate Interest',
            'interest.post'      => 'Post Interest Entries'
        ]
    ],
    'sales' => [
        'name'  => '🛒 Sales & Customers',
        'perms' => [
            'sales.view'    => 'View Sales Invoices & Orders',
            'sales.so'      => 'Create Sales Orders',
            'sales.invoice' => 'Create Sales Invoices',
            'sales.payment' => 'Record Customer Payments',
            'sales.return'  => 'Create Credit Notes & Returns',
            'parties.view'  => 'View Customer Directory',
            'parties.create'=> 'Add New Customer',
            'parties.edit'  => 'Edit Customer Details',
            'parties.delete'=> 'Delete Customer'
        ]
    ],
    'purchase' => [
        'name'  => '🛍️ Purchase & Suppliers',
        'perms' => [
            'purchase.view'   => 'View Purchase Bills & Orders',
            'purchase.po'     => 'Create Purchase Orders',
            'purchase.grn'    => 'Goods Receipt Notes (GRN)',
            'purchase.invoice'=> 'Create Purchase Bills',
            'purchase.payment'=> 'Record Supplier Payments',
            'purchase.dn'     => 'Debit Notes & Purchase Returns'
        ]
    ],
    'inventory' => [
        'name'  => '📦 Inventory & Stock',
        'perms' => [
            'inventory.view'    => 'View Stock Ledger & Warehouses',
            'inventory.transfer'=> 'Stock Transfer Between Warehouses',
            'inventory.adjust'  => 'Stock Adjustments & Revaluation'
        ]
    ],
    'mfg' => [
        'name'  => '🏭 Manufacturing & Assembly',
        'perms' => [
            'bom.view'   => 'View Bill of Materials (BOM)',
            'bom.manage' => 'Manage BOM Recipes',
            'wo.view'    => 'View Production Work Orders',
            'wo.manage'  => 'Manage Work Orders',
            'wo.produce' => 'Record Assembly Production'
        ]
    ],
    'hr' => [
        'name'  => '👥 HR, Leaves & Payroll',
        'perms' => [
            'hr.employees.view'  => 'View Employees & Departments',
            'hr.employees.manage'=> 'Manage Employee Records',
            'hr.leaves.view'     => 'View Leave Applications',
            'hr.leaves.apply'    => 'Apply for Staff Leave',
            'hr.leaves.approve'  => 'Approve/Reject Leave Applications',
            'payroll.view'       => 'View Payroll Runs',
            'payroll.run'        => 'Execute Monthly Payroll',
            'payroll.approve'    => 'Approve Payroll & Disburse Payslips'
        ]
    ],
    'assets' => [
        'name'  => '🏢 Fixed Assets & Budgeting',
        'perms' => [
            'assets.view'       => 'View Fixed Asset Register',
            'assets.manage'     => 'Add & Edit Fixed Assets',
            'assets.depreciate' => 'Run Asset Depreciation',
            'budget.view'       => 'View Company Budgets',
            'budget.create'     => 'Create & Edit Budgets',
            'budget.approve'    => 'Approve Budgets',
            'costcentre.view'   => 'View Cost Centres',
            'costcentre.manage' => 'Manage Cost Centres & Allocation'
        ]
    ],
    'reports' => [
        'name'  => '📈 Financial Reports & MIS',
        'perms' => [
            'reports.view'  => 'View Trial Balance, P&L & Balance Sheet',
            'reports.print' => 'Print Reports & Statements',
            'reports.export'=> 'Export Excel & PDF Reports'
        ]
    ],
    'settings' => [
        'name'  => '⚙️ System Settings & Admin',
        'perms' => [
            'settings.company' => 'Company & Branch Settings',
            'settings.fiscal'  => 'Manage Fiscal Years',
            'settings.users'   => 'User Management',
            'settings.backup'  => 'Database Backup & Restore',
            'admin.roles'      => 'Roles & Permissions Setup',
            'admin.users'      => 'Manage System Users',
            'admin.audit'      => 'View System Audit Logs',
            'admin.import'     => 'Import Master Data',
            'admin.export'     => 'Export Master Data',
            'whatsapp.view'    => 'WhatsApp Integration View',
            'whatsapp.send'    => 'Send WhatsApp Notifications',
            'whatsapp.config'  => 'Configure WhatsApp Gateway'
        ]
    ]
];

// ── AJAX ──────────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'save_role') {
            $id   = (int)($_POST['id'] ?? 0);
            $name = trim($_POST['name'] ?? '');
            if (!$name) throw new Exception('Role name is required.');
            $perms = json_decode($_POST['permissions'] ?? '[]', true);

            if ($id) {
                Database::execute(
                    'UPDATE roles SET name=?,permissions=?,is_active=? WHERE id=?',
                    [$name, json_encode($perms), (int)($_POST['is_active']??1), $id]
                );
                echo json_encode(['ok'=>true,'msg'=>'Role updated successfully.']);
            } else {
                $newId = Database::execute(
                    'INSERT INTO roles (company_id,name,permissions,is_active) VALUES (?,?,?,1)',
                    [$companyId, $name, json_encode($perms)]
                );
                echo json_encode(['ok'=>true,'id'=>$newId,'msg'=>'Role created successfully.']);
            }

        } elseif ($action === 'delete_role') {
            $id   = (int)$_POST['id'];
            $used = Database::fetchOne('SELECT COUNT(*) AS c FROM users WHERE role_id=?', [$id]);
            if ($used['c'] > 0) throw new Exception('Role is assigned to active users — cannot delete.');
            Database::execute('DELETE FROM roles WHERE id=?', [$id]);
            echo json_encode(['ok'=>true,'msg'=>'Role deleted.']);

        } elseif ($action === 'get_role') {
            $r = Database::fetchOne('SELECT * FROM roles WHERE id=?', [(int)$_POST['id']]);
            if ($r) $r['permissions'] = json_decode($r['permissions'] ?? '[]', true);
            echo json_encode($r ?: ['ok'=>false, 'msg'=>'Role not found']);

        } elseif ($action === 'save_user') {
            $id       = (int)($_POST['id'] ?? 0);
            $name     = trim($_POST['name']  ?? '');
            $email    = trim($_POST['email'] ?? '');
            $roleId   = (int)($_POST['role_id'] ?? 0);
            if (!$name || !$email) throw new Exception('Name and email are required.');

            if ($id) {
                $sql    = 'UPDATE users SET name=?,email=?,role_id=?,branch_id=?,lang_code=?,is_active=?';
                $params = [$name,$email,$roleId,(int)($_POST['branch_id']??0)?:null,$_POST['lang_code']??'en',(int)($_POST['is_active']??1)];
                if (!empty($_POST['password'])) {
                    $sql   .= ',password_hash=?';
                    $params[] = password_hash($_POST['password'], PASSWORD_DEFAULT);
                }
                $sql   .= ' WHERE id=? AND company_id=?';
                $params[] = $id; $params[] = $companyId;
                Database::execute($sql, $params);
                echo json_encode(['ok'=>true,'msg'=>'User updated successfully.']);
            } else {
                if (empty($_POST['password'])) throw new Exception('Password is required for new users.');
                $dup = Database::fetchOne('SELECT id FROM users WHERE email=?', [$email]);
                if ($dup) throw new Exception('Email already in use.');
                $newId = Database::execute(
                    'INSERT INTO users
                     (company_id,branch_id,name,email,password_hash,role_id,lang_code,is_active)
                     VALUES (?,?,?,?,?,?,?,1)',
                    [
                        $companyId,
                        (int)($_POST['branch_id']??0)?:null,
                        $name, $email,
                        password_hash($_POST['password'], PASSWORD_DEFAULT),
                        $roleId,
                        $_POST['lang_code'] ?? 'en',
                    ]
                );
                echo json_encode(['ok'=>true,'id'=>$newId,'msg'=>'User created successfully.']);
            }

        } elseif ($action === 'toggle_user') {
            $id   = (int)$_POST['id'];
            $user = Database::fetchOne('SELECT is_active FROM users WHERE id=? AND company_id=?', [$id,$companyId]);
            if (!$user) throw new Exception('User not found.');
            $new  = $user['is_active'] ? 0 : 1;
            Database::execute('UPDATE users SET is_active=?,login_attempts=0,locked_until=NULL WHERE id=?', [$new,$id]);
            echo json_encode(['ok'=>true,'msg'=>'User '.($new?'activated':'deactivated').'.']);

        } elseif ($action === 'reset_password') {
            $id   = (int)$_POST['id'];
            $pwd  = trim($_POST['password'] ?? '');
            if (strlen($pwd) < 6) throw new Exception('Password must be at least 6 characters.');
            Database::execute(
                'UPDATE users SET password_hash=?,login_attempts=0,locked_until=NULL,
                 password_changed_at=NOW() WHERE id=? AND company_id=?',
                [password_hash($pwd, PASSWORD_DEFAULT), $id, $companyId]
            );
            echo json_encode(['ok'=>true,'msg'=>'Password reset successfully.']);

        } elseif ($action === 'get_user_perms') {
            $userId = (int)$_POST['user_id'];
            $perms  = Database::fetchAll('SELECT permission, granted FROM user_permissions WHERE user_id=?', [$userId]);
            $grants = []; $denies = [];
            foreach ($perms as $p) {
                if ($p['granted']) $grants[] = $p['permission'];
                else $denies[] = $p['permission'];
            }
            echo json_encode(['ok'=>true, 'grants'=>$grants, 'denies'=>$denies]);

        } elseif ($action === 'save_user_perms') {
            $userId = (int)$_POST['user_id'];
            $grants = json_decode($_POST['grants'] ?? '[]', true);
            $denies = json_decode($_POST['denies'] ?? '[]', true);
            Database::execute('DELETE FROM user_permissions WHERE user_id=?', [$userId]);
            foreach ($grants as $p) {
                Database::execute('INSERT INTO user_permissions (user_id,permission,granted) VALUES (?,?,1)', [$userId,$p]);
            }
            foreach ($denies as $p) {
                Database::execute('INSERT INTO user_permissions (user_id,permission,granted) VALUES (?,?,0)', [$userId,$p]);
            }
            echo json_encode(['ok'=>true,'msg'=>'User permissions saved successfully.']);

        } else {
            echo json_encode(['ok'=>false,'msg'=>'Unknown action.']);
        }
    } catch (Exception $e) {
        echo json_encode(['ok'=>false,'msg'=>$e->getMessage()]);
    }
    exit;
}

// Data loading
$roles = Database::fetchAll(
    'SELECT r.*, COUNT(u.id) AS user_count
     FROM roles r
     LEFT JOIN users u ON u.role_id=r.id AND u.company_id=?
     WHERE r.company_id=? OR r.company_id IS NULL
     GROUP BY r.id
     ORDER BY r.name',
    [$companyId, $companyId]
);

$users = Database::fetchAll(
    'SELECT u.id, u.name, u.email, u.role_id, u.branch_id, u.lang_code, u.is_active,
            r.name AS role_name, b.name AS branch_name
     FROM users u
     LEFT JOIN roles r ON r.id = u.role_id
     LEFT JOIN branches b ON b.id = u.branch_id
     WHERE u.company_id = ?
     ORDER BY u.name',
    [$companyId]
);

$branches = Database::fetchAll('SELECT id,name FROM branches WHERE company_id=? AND is_active=1 ORDER BY name', [$companyId]);
$langs    = Database::fetchAll('SELECT code,name FROM languages WHERE is_active=1 ORDER BY name');

include BASE_PATH . 'templates/header.php';
?>

<div class="page-header">
    <h1><i class="fas fa-user-shield me-2 text-primary"></i>Users &amp; Roles Management</h1>
    <div class="d-flex gap-2">
        <button class="btn btn-outline-primary btn-sm" onclick="openRoleModal()">
            <i class="fas fa-plus me-1"></i>New Role
        </button>
        <button class="btn btn-primary btn-sm" onclick="openUserModal()">
            <i class="fas fa-user-plus me-1"></i>New User
        </button>
    </div>
</div>

<ul class="nav nav-tabs mb-3">
    <li class="nav-item"><a class="nav-link active" data-bs-toggle="tab" href="#tabRoles">
        <i class="fas fa-shield-alt me-1"></i>Roles
        <span class="badge bg-secondary ms-1"><?= count($roles) ?></span>
    </a></li>
    <li class="nav-item"><a class="nav-link" data-bs-toggle="tab" href="#tabUsers">
        <i class="fas fa-users me-1"></i>Users
        <span class="badge bg-secondary ms-1"><?= count($users) ?></span>
    </a></li>
</ul>

<div class="tab-content">
    <!-- ROLES TAB -->
    <div class="tab-pane fade show active" id="tabRoles">
        <div class="row g-3">
        <?php foreach ($roles as $role):
            $perms = json_decode($role['permissions'] ?? '[]', true) ?: [];
        ?>
        <div class="col-md-6 col-xl-4">
            <div class="card shadow-sm h-100 border">
                <div class="card-header d-flex justify-content-between align-items-center py-2 <?= $role['name']==='Super Admin'?'bg-dark text-white':'bg-light' ?>">
                    <div>
                        <strong><?= htmlspecialchars($role['name']) ?></strong>
                        <?php if (!$role['is_active']): ?>
                        <span class="badge bg-secondary ms-1">Inactive</span>
                        <?php endif; ?>
                    </div>
                    <div class="d-flex gap-2 align-items-center">
                        <span class="badge bg-primary"><?= $role['user_count'] ?> users</span>
                        <button class="btn btn-xs btn-outline-primary" onclick="editRole(<?= $role['id'] ?>)" title="Edit Role & Permissions">
                            <i class="fas fa-edit"></i> Edit
                        </button>
                        <?php if ($role['name'] !== 'Super Admin'): ?>
                        <button class="btn btn-xs btn-outline-danger"
                                onclick="confirmAction('<?= BASE_URL ?>modules/admin/roles.php',
                                    {action:'delete_role',id:<?= $role['id'] ?>},
                                    'Delete role &quot;<?= addslashes($role['name']) ?>&quot;?',
                                    ()=>location.reload())"
                                title="Delete Role">
                            <i class="fas fa-trash-alt"></i>
                        </button>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="card-body py-2">
                    <?php if (in_array('*', $perms)): ?>
                    <span class="badge bg-success me-1">Full System Access (*)</span>
                    <?php elseif (empty($perms)): ?>
                    <span class="text-muted small">No permissions assigned</span>
                    <?php else: ?>
                    <?php foreach (array_slice($perms, 0, 10) as $p): ?>
                    <span class="badge bg-light text-dark border me-1 mb-1" style="font-size:0.75em">
                        <?= htmlspecialchars($p) ?>
                    </span>
                    <?php endforeach; ?>
                    <?php if (count($perms) > 10): ?>
                    <small class="text-muted">+<?= count($perms) - 10 ?> more</small>
                    <?php endif; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
        </div>
    </div>

    <!-- USERS TAB -->
    <div class="tab-pane fade" id="tabUsers">
        <div class="card shadow-sm">
            <div class="table-responsive">
                <table class="stmt-table">
                    <thead>
                        <tr>
                            <th>Name</th><th>Email</th><th>Role</th><th>Branch</th>
                            <th>Language</th><th class="text-center">Status</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($users as $u): ?>
                    <tr>
                        <td><strong><?= htmlspecialchars($u['name']) ?></strong></td>
                        <td class="text-muted small"><?= htmlspecialchars($u['email']) ?></td>
                        <td><span class="badge bg-primary"><?= htmlspecialchars($u['role_name'] ?? 'No Role') ?></span></td>
                        <td class="text-muted small"><?= htmlspecialchars($u['branch_name'] ?? 'All Branches') ?></td>
                        <td class="text-muted small"><?= strtoupper($u['lang_code'] ?? 'en') ?></td>
                        <td class="text-center">
                            <span class="badge bg-<?= $u['is_active'] ? 'success' : 'secondary' ?>">
                                <?= $u['is_active'] ? 'Active' : 'Inactive' ?>
                            </span>
                        </td>
                        <td class="text-end">
                            <button class="btn btn-xs btn-outline-primary"
                                    data-user="<?= htmlspecialchars(json_encode($u), ENT_QUOTES, 'UTF-8') ?>"
                                    onclick="editUser(this)" title="Edit User">
                                <i class="fas fa-edit me-1"></i>Edit
                            </button>
                            <button class="btn btn-xs btn-outline-info ms-1"
                                    data-id="<?= $u['id'] ?>"
                                    data-name="<?= htmlspecialchars($u['name'], ENT_QUOTES, 'UTF-8') ?>"
                                    onclick="openPermModal(this)" title="Configure Override Permissions">
                                <i class="fas fa-key me-1"></i>Perms
                            </button>
                            <button class="btn btn-xs btn-outline-warning ms-1"
                                    data-id="<?= $u['id'] ?>"
                                    data-name="<?= htmlspecialchars($u['name'], ENT_QUOTES, 'UTF-8') ?>"
                                    onclick="openResetPwd(this)" title="Reset Password">
                                <i class="fas fa-lock"></i>
                            </button>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Role Modal -->
<div class="modal fade" id="roleModal" tabindex="-1">
    <div class="modal-dialog modal-xl">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title" id="roleModalTitle">
                    <i class="fas fa-shield-alt me-2"></i>Configure Role Permissions
                </h5>
                <button class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="rId">
                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Role Name <span class="text-danger">*</span></label>
                        <input type="text" id="rName" class="form-control" placeholder="e.g. Senior Accountant">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-semibold">Status</label>
                        <select id="rActive" class="form-select">
                            <option value="1">Active</option>
                            <option value="0">Inactive</option>
                        </select>
                    </div>
                    <div class="col-md-3 d-flex align-items-end">
                        <div class="form-check mb-2">
                            <input class="form-check-input" type="checkbox" id="rAllPerms" onchange="toggleAllPerms(this.checked)">
                            <label class="form-check-label fw-bold text-success" for="rAllPerms">
                                Full System Access (*)
                            </label>
                        </div>
                    </div>
                </div>
                <hr class="my-2">
                <div class="row g-3" id="permGrid">
                    <?php foreach ($PERM_TREE as $groupKey => $group): ?>
                    <div class="col-md-6 col-lg-4">
                        <div class="card border shadow-sm h-100">
                            <div class="card-header bg-light py-2 px-3 fw-bold d-flex align-items-center justify-content-between">
                                <div class="form-check mb-0">
                                    <input type="checkbox" class="form-check-input group-chk"
                                           id="grp_<?= $groupKey ?>"
                                           onchange="toggleGroup('<?= $groupKey ?>', this.checked)">
                                    <label class="form-check-label text-primary fw-bold" for="grp_<?= $groupKey ?>">
                                        <?= htmlspecialchars($group['name']) ?>
                                    </label>
                                </div>
                                <span class="badge bg-secondary"><?= count($group['perms']) ?> items</span>
                            </div>
                            <div class="card-body py-2 px-3">
                                <?php foreach ($group['perms'] as $pCode => $pLabel): ?>
                                <div class="form-check mb-1">
                                    <input class="form-check-input perm-chk perm-grp-<?= $groupKey ?>"
                                           type="checkbox" id="p_<?= str_replace('.','_',$pCode) ?>"
                                           value="<?= $pCode ?>"
                                           onchange="updateGroupCheck('<?= $groupKey ?>')">
                                    <label class="form-check-label small" for="p_<?= str_replace('.','_',$pCode) ?>">
                                        <?= htmlspecialchars($pLabel) ?> <code class="text-muted ms-1">(<?= $pCode ?>)</code>
                                    </label>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                <button class="btn btn-primary btn-sm" onclick="saveRole()">
                    <i class="fas fa-save me-1"></i>Save Role Permissions
                </button>
            </div>
        </div>
    </div>
</div>

<!-- User Modal -->
<div class="modal fade" id="userModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title" id="userModalTitle">
                    <i class="fas fa-user-plus me-2"></i>Configure User
                </h5>
                <button class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="uId">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Full Name <span class="text-danger">*</span></label>
                        <input type="text" id="uName" class="form-control" placeholder="Full name">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Email Address <span class="text-danger">*</span></label>
                        <input type="email" id="uEmail" class="form-control" placeholder="user@company.com">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">Assigned Role <span class="text-danger">*</span></label>
                        <select id="uRole" class="form-select">
                            <option value="">— Select Role —</option>
                            <?php foreach ($roles as $r): ?>
                            <option value="<?= $r['id'] ?>"><?= htmlspecialchars($r['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">Branch Access</label>
                        <select id="uBranch" class="form-select">
                            <option value="">— All Branches —</option>
                            <?php foreach ($branches as $b): ?>
                            <option value="<?= $b['id'] ?>"><?= htmlspecialchars($b['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">System Language</label>
                        <select id="uLang" class="form-select">
                            <?php foreach ($langs ?: [['code'=>'en','name'=>'English'],['code'=>'bn','name'=>'Bengali']] as $l): ?>
                            <option value="<?= $l['code'] ?>"><?= htmlspecialchars($l['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Password <span id="pwdRequired" class="text-danger">*</span></label>
                        <input type="password" id="uPwd" class="form-control" placeholder="Min 6 characters (leave blank to keep current)">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Account Status</label>
                        <select id="uActive" class="form-select">
                            <option value="1">Active Account</option>
                            <option value="0">Disabled Account</option>
                        </select>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                <button class="btn btn-primary btn-sm" onclick="saveUser()">
                    <i class="fas fa-save me-1"></i>Save User Settings
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Reset Password Modal -->
<div class="modal fade" id="resetPwdModal" tabindex="-1">
    <div class="modal-dialog modal-sm">
        <div class="modal-content">
            <div class="modal-header bg-warning text-dark">
                <h6 class="modal-title" id="resetPwdTitle">Reset Password</h6>
                <button class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="resetUserId">
                <label class="form-label fw-semibold">New Password <span class="text-danger">*</span></label>
                <input type="password" id="newPwd" class="form-control" placeholder="Min 6 characters">
            </div>
            <div class="modal-footer py-2">
                <button class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                <button class="btn btn-warning btn-sm" onclick="submitResetPwd()">Reset Password</button>
            </div>
        </div>
    </div>
</div>

<!-- User Override Permissions Modal -->
<div class="modal fade" id="userPermModal" tabindex="-1">
    <div class="modal-dialog modal-xl">
        <div class="modal-content">
            <div class="modal-header bg-info text-white">
                <h5 class="modal-title" id="userPermTitle">Configure User Direct Permissions</h5>
                <button class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="permUserId">
                <div class="alert alert-light border small mb-3">
                    Configure direct menu & action overrides for this user.
                    <span class="badge bg-success ms-1">Grant</span> = Explicitly allow menu item &nbsp;
                    <span class="badge bg-danger ms-1">Deny</span> = Explicitly block menu item
                </div>
                <div class="row g-3" id="userPermGrid">
                    <?php foreach ($PERM_TREE as $groupKey => $group): ?>
                    <div class="col-md-6 col-lg-4">
                        <div class="card border shadow-sm h-100">
                            <div class="card-header bg-light py-2 px-3 fw-bold small text-primary">
                                <?= htmlspecialchars($group['name']) ?>
                            </div>
                            <div class="card-body py-2 px-3">
                                <?php foreach ($group['perms'] as $pCode => $pLabel): ?>
                                <div class="d-flex align-items-center justify-content-between mb-1 pb-1 border-bottom">
                                    <small class="fw-semibold"><?= htmlspecialchars($pLabel) ?></small>
                                    <div class="d-flex align-items-center gap-2">
                                        <div class="form-check form-check-inline m-0">
                                            <input type="checkbox" class="form-check-input up-grant" value="<?= $pCode ?>" title="Grant <?= $pCode ?>">
                                            <label class="form-check-label text-success small">Grant</label>
                                        </div>
                                        <div class="form-check form-check-inline m-0">
                                            <input type="checkbox" class="form-check-input up-deny" value="<?= $pCode ?>" title="Deny <?= $pCode ?>">
                                            <label class="form-check-label text-danger small">Deny</label>
                                        </div>
                                    </div>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                <button class="btn btn-info text-white btn-sm" onclick="saveUserPerms()">
                    <i class="fas fa-save me-1"></i>Save Direct Permissions
                </button>
            </div>
        </div>
    </div>
</div>

<script>
const ROLES_URL = '<?= BASE_URL ?>modules/admin/roles.php';

// Modal instances — initialized after DOM + Bootstrap are ready
let roleModal, userModal, resetModal, permModal;

document.addEventListener('DOMContentLoaded', function () {
    roleModal  = new bootstrap.Modal(document.getElementById('roleModal'));
    userModal  = new bootstrap.Modal(document.getElementById('userModal'));
    resetModal = new bootstrap.Modal(document.getElementById('resetPwdModal'));
    permModal  = new bootstrap.Modal(document.getElementById('userPermModal'));

    // Auto-open tab based on URL hash or query param (e.g. #tabUsers or ?tab=users)
    const hash = window.location.hash || (new URLSearchParams(window.location.search)).get('tab');
    if (hash === '#tabUsers' || hash === 'tabUsers' || hash === 'users') {
        const tabTrigger = document.querySelector('a[href="#tabUsers"]');
        if (tabTrigger) new bootstrap.Tab(tabTrigger).show();
    }
});

function openRoleModal() {
    document.getElementById('rId').value   = '';
    document.getElementById('rName').value = '';
    document.getElementById('rActive').value = '1';
    document.getElementById('rAllPerms').checked = false;
    document.querySelectorAll('.perm-chk').forEach(c => c.checked = false);
    document.querySelectorAll('.group-chk').forEach(c => c.checked = false);
    document.getElementById('roleModalTitle').innerHTML = '<i class="fas fa-shield-alt me-2"></i>New Role';
    roleModal.show();
}

function editRole(id) {
    fetch(ROLES_URL, {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: new URLSearchParams({action: 'get_role', id: id})
    })
    .then(r => r.json())
    .then(role => {
        if (!role || role.ok === false) {
            showToast(role.msg || 'Unable to fetch role data.', 'danger');
            return;
        }
        document.getElementById('rId').value     = role.id;
        document.getElementById('rName').value   = role.name;
        document.getElementById('rActive').value = role.is_active;

        const perms = role.permissions || [];
        const allPerms = perms.includes('*');
        document.getElementById('rAllPerms').checked = allPerms;

        document.querySelectorAll('.perm-chk').forEach(c => {
            c.checked = allPerms || perms.includes(c.value);
        });

        document.querySelectorAll('.group-chk').forEach(c => {
            const grpId = c.id.replace('grp_', '');
            const grpPerms = document.querySelectorAll('.perm-grp-' + grpId);
            c.checked = grpPerms.length > 0 && [...grpPerms].every(p => p.checked);
        });

        document.getElementById('roleModalTitle').innerHTML = '<i class="fas fa-edit me-2"></i>Edit Role: ' + role.name;
        roleModal.show();
    })
    .catch(() => showToast('Error loading role details.', 'danger'));
}

function toggleAllPerms(val) {
    document.querySelectorAll('.perm-chk').forEach(c => c.checked = val);
    document.querySelectorAll('.group-chk').forEach(c => c.checked = val);
}

function toggleGroup(grpId, val) {
    document.querySelectorAll('.perm-grp-' + grpId).forEach(c => c.checked = val);
}

function updateGroupCheck(grpId) {
    const all = document.querySelectorAll('.perm-grp-' + grpId);
    const grpChk = document.getElementById('grp_' + grpId);
    if (grpChk) grpChk.checked = all.length > 0 && [...all].every(c => c.checked);
}

function saveRole() {
    const name = document.getElementById('rName').value.trim();
    if (!name) { showToast('Role name is required.', 'warning'); return; }

    const allPerms = document.getElementById('rAllPerms').checked;
    const perms = allPerms
        ? ['*']
        : [...document.querySelectorAll('.perm-chk:checked')].map(c => c.value);

    fetch(ROLES_URL, {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: new URLSearchParams({
            action:      'save_role',
            id:          document.getElementById('rId').value,
            name:        name,
            is_active:   document.getElementById('rActive').value,
            permissions: JSON.stringify(perms)
        })
    })
    .then(r => r.json())
    .then(res => {
        showToast(res.msg, res.ok ? 'success' : 'danger');
        if (res.ok) { roleModal.hide(); setTimeout(() => location.reload(), 600); }
    });
}

function openUserModal() {
    document.getElementById('uId').value    = '';
    document.getElementById('uName').value  = '';
    document.getElementById('uEmail').value = '';
    document.getElementById('uRole').value  = '';
    document.getElementById('uBranch').value= '';
    document.getElementById('uLang').value  = 'en';
    document.getElementById('uPwd').value   = '';
    document.getElementById('uActive').value= '1';
    document.getElementById('pwdRequired').style.display = '';
    document.getElementById('userModalTitle').innerHTML = '<i class="fas fa-user-plus me-2"></i>New User';
    userModal.show();
}

function editUser(target) {
    let u = target;
    if (target instanceof HTMLElement) {
        try { u = JSON.parse(target.dataset.user || '{}'); }
        catch(e) { console.error('editUser JSON parse error:', e, target.dataset.user); showToast('Error reading user data.', 'danger'); return; }
    }
    if (!u || !u.id) { console.error('editUser: no user id in data', u); showToast('Could not load user data.', 'danger'); return; }

    document.getElementById('uId').value    = u.id;
    document.getElementById('uName').value  = u.name || '';
    document.getElementById('uEmail').value = u.email || '';
    document.getElementById('uPwd').value   = '';
    document.getElementById('pwdRequired').style.display = 'none';
    document.getElementById('userModalTitle').innerHTML = '<i class="fas fa-edit me-2"></i>Edit User: ' + (u.name || '');

    // Set dropdown values — must be strings for .value assignment to work
    document.getElementById('uRole').value   = u.role_id   != null ? String(u.role_id)   : '';
    document.getElementById('uBranch').value = u.branch_id != null ? String(u.branch_id) : '';
    document.getElementById('uLang').value   = u.lang_code || 'en';
    document.getElementById('uActive').value = u.is_active != null ? String(u.is_active)  : '1';

    userModal.show();
}

function saveUser() {
    const name  = document.getElementById('uName').value.trim();
    const email = document.getElementById('uEmail').value.trim();
    if (!name || !email) { showToast('Name and email are required.', 'warning'); return; }

    fetch(ROLES_URL, {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: new URLSearchParams({
            action:    'save_user',
            id:        document.getElementById('uId').value,
            name:      name,
            email:     email,
            role_id:   document.getElementById('uRole').value,
            branch_id: document.getElementById('uBranch').value,
            lang_code: document.getElementById('uLang').value,
            password:  document.getElementById('uPwd').value,
            is_active: document.getElementById('uActive').value
        })
    })
    .then(r => r.json())
    .then(res => {
        showToast(res.msg, res.ok ? 'success' : 'danger');
        if (res.ok) { userModal.hide(); setTimeout(() => location.reload(), 600); }
    });
}

function openResetPwd(target) {
    const userId = target instanceof HTMLElement ? target.dataset.id   : target;
    const name   = target instanceof HTMLElement ? target.dataset.name : arguments[1] || '';
    document.getElementById('resetUserId').value = userId;
    document.getElementById('newPwd').value      = '';
    document.getElementById('resetPwdTitle').textContent = 'Reset Password: ' + name;
    resetModal.show();
}

function submitResetPwd() {
    const pwd = document.getElementById('newPwd').value;
    if (pwd.length < 6) { showToast('Password must be at least 6 characters.', 'warning'); return; }
    fetch(ROLES_URL, {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: new URLSearchParams({
            action:   'reset_password',
            id:       document.getElementById('resetUserId').value,
            password: pwd
        })
    })
    .then(r => r.json())
    .then(res => {
        showToast(res.msg, res.ok ? 'success' : 'danger');
        if (res.ok) resetModal.hide();
    });
}

function openPermModal(target) {
    const userId = target instanceof HTMLElement ? target.dataset.id   : target;
    const name   = target instanceof HTMLElement ? target.dataset.name : arguments[1] || '';
    document.getElementById('permUserId').value = userId;
    document.getElementById('userPermTitle').textContent = 'User Permissions: ' + name;

    fetch(ROLES_URL, {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: new URLSearchParams({action: 'get_user_perms', user_id: userId})
    })
    .then(r => r.json())
    .then(data => {
        document.querySelectorAll('.up-grant').forEach(c => {
            c.checked = (data.grants || []).includes(c.value);
        });
        document.querySelectorAll('.up-deny').forEach(c => {
            c.checked = (data.denies || []).includes(c.value);
        });
        permModal.show();
    })
    .catch(() => permModal.show());
}

function saveUserPerms() {
    const grants = [...document.querySelectorAll('.up-grant:checked')].map(c => c.value);
    const denies = [...document.querySelectorAll('.up-deny:checked')].map(c => c.value);
    fetch(ROLES_URL, {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: new URLSearchParams({
            action:  'save_user_perms',
            user_id: document.getElementById('permUserId').value,
            grants:  JSON.stringify(grants),
            denies:  JSON.stringify(denies)
        })
    })
    .then(r => r.json())
    .then(res => {
        showToast(res.msg, res.ok ? 'success' : 'danger');
        if (res.ok) permModal.hide();
    });
}
</script>

<?php include BASE_PATH . 'templates/footer.php'; ?>


    document.getElementById('rName').value = '';
    document.getElementById('rActive').value = '1';
    document.getElementById('rAllPerms').checked = false;
    document.querySelectorAll('.perm-chk').forEach(c => c.checked = false);
    document.querySelectorAll('.group-chk').forEach(c => c.checked = false);
    document.getElementById('roleModalTitle').innerHTML = '<i class="fas fa-shield-alt me-2"></i>New Role';
    roleModal.show();
}

function editRole(id) {
    fetch(ROLES_URL, {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: new URLSearchParams({action: 'get_role', id: id})
    })
    .then(r => r.json())
    .then(role => {
        if (!role || role.ok === false) {
            showToast(role.msg || 'Unable to fetch role data.', 'danger');
            return;
        }
        document.getElementById('rId').value     = role.id;
        document.getElementById('rName').value   = role.name;
        document.getElementById('rActive').value = role.is_active;

        const perms = role.permissions || [];
        const allPerms = perms.includes('*');
        document.getElementById('rAllPerms').checked = allPerms;

        document.querySelectorAll('.perm-chk').forEach(c => {
            c.checked = allPerms || perms.includes(c.value);
        });
        
        document.querySelectorAll('.group-chk').forEach(c => {
            const grpId = c.id.replace('grp_', '');
            const grpPerms = document.querySelectorAll('.perm-grp-' + grpId);
            c.checked = grpPerms.length > 0 && [...grpPerms].every(p => p.checked);
        });

        document.getElementById('roleModalTitle').innerHTML = '<i class="fas fa-edit me-2"></i>Edit Role: ' + role.name;
        roleModal.show();
    })
    .catch(err => {
        showToast('Error loading role details.', 'danger');
    });
}

function toggleAllPerms(val) {
    document.querySelectorAll('.perm-chk').forEach(c => c.checked = val);
    document.querySelectorAll('.group-chk').forEach(c => c.checked = val);
}

function toggleGroup(grpId, val) {
    document.querySelectorAll('.perm-grp-' + grpId).forEach(c => c.checked = val);
}

function updateGroupCheck(grpId) {
    const all = document.querySelectorAll('.perm-grp-' + grpId);
    const grpChk = document.getElementById('grp_' + grpId);
    if (grpChk) grpChk.checked = all.length > 0 && [...all].every(c => c.checked);
}

function saveRole() {
    const name = document.getElementById('rName').value.trim();
    if (!name) { showToast('Role name is required.', 'warning'); return; }

    const allPerms = document.getElementById('rAllPerms').checked;
    const perms = allPerms
        ? ['*']
        : [...document.querySelectorAll('.perm-chk:checked')].map(c => c.value);

    fetch(ROLES_URL, {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: new URLSearchParams({
            action:      'save_role',
            id:          document.getElementById('rId').value,
            name:        name,
            is_active:   document.getElementById('rActive').value,
            permissions: JSON.stringify(perms)
        })
    })
    .then(r => r.json())
    .then(res => {
        showToast(res.msg, res.ok ? 'success' : 'danger');
        if (res.ok) { roleModal.hide(); setTimeout(() => location.reload(), 600); }
    });
}

// Auto-open tab based on URL hash or query param (e.g. #tabUsers or ?tab=users)
document.addEventListener('DOMContentLoaded', function() {
    const hash = window.location.hash || (new URLSearchParams(window.location.search)).get('tab');
    if (hash === '#tabUsers' || hash === 'tabUsers' || hash === 'users') {
        const tabTrigger = document.querySelector('a[href="#tabUsers"]');
        if (tabTrigger) {
            const tab = new bootstrap.Tab(tabTrigger);
            tab.show();
        }
    }
});

function openUserModal() {
    document.getElementById('uId').value    = '';
    document.getElementById('uName').value  = '';
    document.getElementById('uEmail').value = '';
    document.getElementById('uRole').value  = '';
    document.getElementById('uBranch').value= '';
    document.getElementById('uLang').value  = 'en';
    document.getElementById('uPwd').value   = '';
    document.getElementById('uActive').value= '1';
    document.getElementById('pwdRequired').style.display = '';
    document.getElementById('userModalTitle').innerHTML = '<i class="fas fa-user-plus me-2"></i>New User';
    userModal.show();
}

function editUser(target) {
    let u = target;
    if (target instanceof HTMLElement) {
        try { u = JSON.parse(target.dataset.user || '{}'); } catch(e) { console.error('editUser parse error:', e); u = {}; }
    }
    if (!u || !u.id) { console.error('editUser: no user data', u); return; }

    document.getElementById('uId').value    = u.id;
    document.getElementById('uName').value  = u.name || '';
    document.getElementById('uEmail').value = u.email || '';
    document.getElementById('uPwd').value   = '';
    document.getElementById('pwdRequired').style.display = 'none';
    document.getElementById('userModalTitle').innerHTML = '<i class="fas fa-edit me-2"></i>Edit User: ' + (u.name || '');

    // Set select values after clearing (must do after value assignment)
    const uRole   = document.getElementById('uRole');
    const uBranch = document.getElementById('uBranch');
    const uLang   = document.getElementById('uLang');
    const uActive = document.getElementById('uActive');
    uRole.value   = u.role_id   || '';
    uBranch.value = u.branch_id || '';
    uLang.value   = u.lang_code || 'en';
    uActive.value = (u.is_active !== undefined && u.is_active !== null) ? String(u.is_active) : '1';

    userModal.show();
}

function saveUser() {
    const name  = document.getElementById('uName').value.trim();
    const email = document.getElementById('uEmail').value.trim();
    const role  = document.getElementById('uRole').value;
    if (!name || !email) { showToast('Name and email are required.', 'warning'); return; }

    fetch(ROLES_URL, {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: new URLSearchParams({
            action:    'save_user',
            id:        document.getElementById('uId').value,
            name:      name,
            email:     email,
            role_id:   role,
            branch_id: document.getElementById('uBranch').value,
            lang_code: document.getElementById('uLang').value,
            password:  document.getElementById('uPwd').value,
            is_active: document.getElementById('uActive').value
        })
    })
    .then(r => r.json())
    .then(res => {
        showToast(res.msg, res.ok ? 'success' : 'danger');
        if (res.ok) { userModal.hide(); setTimeout(() => location.reload(), 600); }
    });
}

function openResetPwd(target, nameStr='') {
    let userId = target;
    let name = nameStr;
    if (target instanceof HTMLElement) {
        userId = target.dataset.id;
        name   = target.dataset.name;
    }
    document.getElementById('resetUserId').value = userId;
    document.getElementById('newPwd').value      = '';
    document.getElementById('resetPwdTitle').textContent = 'Reset Password: ' + name;
    resetModal.show();
}

function submitResetPwd() {
    const pwd = document.getElementById('newPwd').value;
    if (pwd.length < 6) { showToast('Password must be at least 6 characters.', 'warning'); return; }
    fetch(ROLES_URL, {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: new URLSearchParams({
            action:   'reset_password',
            id:       document.getElementById('resetUserId').value,
            password: pwd
        })
    })
    .then(r => r.json())
    .then(res => {
        showToast(res.msg, res.ok ? 'success' : 'danger');
        if (res.ok) resetModal.hide();
    });
}

function openPermModal(target, nameStr='') {
    let userId = target;
    let name = nameStr;
    if (target instanceof HTMLElement) {
        userId = target.dataset.id;
        name   = target.dataset.name;
    }
    document.getElementById('permUserId').value = userId;
    document.getElementById('userPermTitle').textContent = 'Direct User Permissions: ' + name;

    fetch(ROLES_URL, {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: new URLSearchParams({action: 'get_user_perms', user_id: userId})
    })
    .then(r => r.json())
    .then(data => {
        document.querySelectorAll('.up-grant').forEach(c => {
            c.checked = (data.grants || []).includes(c.value);
        });
        document.querySelectorAll('.up-deny').forEach(c => {
            c.checked = (data.denies || []).includes(c.value);
        });
        permModal.show();
    })
    .catch(() => { permModal.show(); });
}

function saveUserPerms() {
    const grants = [...document.querySelectorAll('.up-grant:checked')].map(c => c.value);
    const denies = [...document.querySelectorAll('.up-deny:checked')].map(c => c.value);
    fetch(ROLES_URL, {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: new URLSearchParams({
            action:  'save_user_perms',
            user_id: document.getElementById('permUserId').value,
            grants:  JSON.stringify(grants),
            denies:  JSON.stringify(denies)
        })
    })
    .then(r => r.json())
    .then(res => {
        showToast(res.msg, res.ok ? 'success' : 'danger');
        if (res.ok) permModal.hide();
    });
}
</script>

<?php include BASE_PATH . 'templates/footer.php'; ?>
