<?php
require_once '../../config/config.php';
require_once '../../core/Database.php';
require_once '../../core/Auth.php';
require_once '../../core/Currency.php';
require_once '../../core/Company.php';

Auth::check();
$companyId = Auth::companyId();

// Handle POST: update company settings
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_company') {
    header('Content-Type: application/json');
    try {
        $logo = null;
        if (!empty($_FILES['logo']['tmp_name'])) {
            $ext  = strtolower(pathinfo($_FILES['logo']['name'], PATHINFO_EXTENSION));
            $allowed = ['jpg','jpeg','png','gif','webp'];
            if (!in_array($ext, $allowed)) throw new Exception('Invalid image type.');
            $logo = 'logo_' . $companyId . '_' . time() . '.' . $ext;
            move_uploaded_file($_FILES['logo']['tmp_name'], UPLOAD_PATH . $logo);
        }

        $sql = 'UPDATE companies SET
                name=?, legal_name=?, address=?, phone=?, email=?,
                fiscal_year_start=?, fiscal_year_end=?, date_format=?,
                currency_id=?, updated_at=NOW()
                ' . ($logo ? ', logo=?' : '') . '
                WHERE id=?';

        $params = [
            $_POST['name'],
            $_POST['legal_name']        ?? null,
            $_POST['address']           ?? null,
            $_POST['phone']             ?? null,
            $_POST['email']             ?? null,
            $_POST['fiscal_year_start'] ?? null,
            $_POST['fiscal_year_end']   ?? null,
            $_POST['date_format']       ?? 'Y-m-d',
            $_POST['currency_id']       ?? null,
        ];
        if ($logo) $params[] = $logo;
        $params[] = $companyId;

        Database::execute($sql, $params);
        echo json_encode(['ok' => true, 'msg' => 'Company settings saved.']);
    } catch (Exception $e) {
        echo json_encode(['ok' => false, 'msg' => $e->getMessage()]);
    }
    exit;
}

// Handle POST: save currency
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_currency') {
    header('Content-Type: application/json');
    try {
        $id = (int)($_POST['currency_id_edit'] ?? 0);
        if ($id) {
            Database::execute(
                'UPDATE currencies SET code=?,name=?,symbol=?,symbol_position=?,
                 decimal_places=?,thousands_sep=?,decimal_sep=?,is_active=? WHERE id=? AND company_id=?',
                [
                    $_POST['code'], $_POST['cur_name'], $_POST['symbol'],
                    $_POST['symbol_position'], (int)$_POST['decimal_places'],
                    $_POST['thousands_sep'], $_POST['decimal_sep'],
                    (int)($_POST['is_active']??1), $id, $companyId
                ]
            );
        } else {
            Database::execute(
                'INSERT INTO currencies (company_id,code,name,symbol,symbol_position,
                 decimal_places,thousands_sep,decimal_sep,is_base,is_active)
                 VALUES (?,?,?,?,?,?,?,?,?,?)',
                [
                    $companyId, $_POST['code'], $_POST['cur_name'], $_POST['symbol'],
                    $_POST['symbol_position'], (int)$_POST['decimal_places'],
                    $_POST['thousands_sep'], $_POST['decimal_sep'],
                    (int)($_POST['is_base']??0), 1
                ]
            );
        }
        echo json_encode(['ok' => true, 'msg' => 'Currency saved.']);
    } catch (Exception $e) {
        echo json_encode(['ok' => false, 'msg' => $e->getMessage()]);
    }
    exit;
}

// Handle POST: save branch
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_branch') {
    header('Content-Type: application/json');
    try {
        $id = (int)($_POST['branch_id_edit'] ?? 0);
        if ($id) {
            Database::execute(
                'UPDATE branches SET name=?,code=?,address=?,phone=?,is_head=?,is_active=? WHERE id=? AND company_id=?',
                [$_POST['bname'],$_POST['bcode'],$_POST['baddress']??null,
                 $_POST['bphone']??null,(int)($_POST['is_head']??0),(int)($_POST['bis_active']??1),$id,$companyId]
            );
        } else {
            Database::execute(
                'INSERT INTO branches (company_id,name,code,address,phone,is_head,is_active) VALUES (?,?,?,?,?,?,?)',
                [$companyId,$_POST['bname'],$_POST['bcode'],$_POST['baddress']??null,
                 $_POST['bphone']??null,(int)($_POST['is_head']??0),1]
            );
        }
        echo json_encode(['ok' => true, 'msg' => 'Branch saved.']);
    } catch (Exception $e) {
        echo json_encode(['ok' => false, 'msg' => $e->getMessage()]);
    }
    exit;
}

$company    = Company::getCurrent();
$currencies = Currency::getActive($companyId);
$branches   = Company::getBranches($companyId);
$allCur     = Database::fetchAll('SELECT * FROM currencies WHERE company_id=?', [$companyId]);

include '../../templates/header.php';
?>

<div class="page-header"><h1>Company Settings</h1></div>

<ul class="nav nav-tabs mb-4" id="settingsTabs">
    <li class="nav-item">
        <a class="nav-link active" href="#company" data-bs-toggle="tab">
            <i class="fas fa-building"></i> Company
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link" href="#currencies" data-bs-toggle="tab">
            <i class="fas fa-coins"></i> Currencies
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link" href="#branches" data-bs-toggle="tab">
            <i class="fas fa-code-branch"></i> Branches
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link" href="#fiscal" data-bs-toggle="tab">
            <i class="fas fa-calendar-alt"></i> Fiscal Years
        </a>
    </li>
</ul>

<div class="tab-content">

    <!-- TAB: Company -->
    <div class="tab-pane fade show active" id="company">
        <div class="card">
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label">Company Name <span class="text-danger">*</span></label>
                        <input type="text" id="c_name" class="form-control"
                               value="<?= htmlspecialchars($company['name'] ?? '') ?>">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Legal Name</label>
                        <input type="text" id="c_legal_name" class="form-control"
                               value="<?= htmlspecialchars($company['legal_name'] ?? '') ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Phone</label>
                        <input type="text" id="c_phone" class="form-control"
                               value="<?= htmlspecialchars($company['phone'] ?? '') ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Email</label>
                        <input type="email" id="c_email" class="form-control"
                               value="<?= htmlspecialchars($company['email'] ?? '') ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Date Format</label>
                        <select id="c_date_format" class="form-select">
                            <?php foreach ([
                                'd-m-Y' => 'DD-MM-YYYY',
                                'Y-m-d' => 'YYYY-MM-DD',
                                'd/m/Y' => 'DD/MM/YYYY',
                                'm/d/Y' => 'MM/DD/YYYY',
                                'd M Y' => 'DD Mon YYYY',
                            ] as $fmt => $label): ?>
                            <option value="<?= $fmt ?>"
                                    <?= ($company['date_format']??'Y-m-d')===$fmt?'selected':'' ?>>
                                <?= $label ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-12">
                        <label class="form-label">Address</label>
                        <textarea id="c_address" class="form-control" rows="2">
                            <?= htmlspecialchars($company['address'] ?? '') ?>
                        </textarea>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Base Currency</label>
                        <select id="c_currency_id" class="form-select">
                            <?php foreach ($allCur as $c): ?>
                            <option value="<?= $c['id'] ?>"
                                    <?= ($company['currency_id']==$c['id'])?'selected':'' ?>>
                                <?= htmlspecialchars($c['code'] . ' — ' . $c['name']) ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Fiscal Year Start</label>
                        <input type="date" id="c_fy_start" class="form-control"
                               value="<?= $company['fiscal_year_start'] ?? '' ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Fiscal Year End</label>
                        <input type="date" id="c_fy_end" class="form-control"
                               value="<?= $company['fiscal_year_end'] ?? '' ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Company Logo</label>
                        <input type="file" id="c_logo" class="form-control" accept="image/*">
                        <?php if ($company['logo']): ?>
                        <img src="<?= BASE_URL ?>assets/uploads/<?= $company['logo'] ?>"
                             class="mt-2 rounded" style="max-height:60px">
                        <?php endif; ?>
                    </div>
                    <div class="col-12">
                        <button class="btn btn-primary px-4" onclick="saveCompany()">
                            <i class="fas fa-save"></i> Save Settings
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- TAB: Currencies -->
    <div class="tab-pane fade" id="currencies">
        <div class="d-flex justify-content-between mb-3">
            <h5 class="mb-0">Currencies</h5>
            <button class="btn btn-primary btn-sm" onclick="openCurrencyModal()">
                <i class="fas fa-plus"></i> Add Currency
            </button>
        </div>
        <div class="card">
            <table class="table table-hover mb-0">
                <thead class="table-dark">
                    <tr>
                        <th>Code</th><th>Name</th><th>Symbol</th>
                        <th>Format</th><th>Base?</th><th>Status</th><th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($allCur as $c): ?>
                <tr>
                    <td><strong><?= htmlspecialchars($c['code']) ?></strong></td>
                    <td><?= htmlspecialchars($c['name']) ?></td>
                    <td><?= htmlspecialchars($c['symbol']) ?></td>
                    <td>
                        <small class="text-muted">
                            <?= $c['symbol_position']==='before' ? $c['symbol'].'1'.$c['thousands_sep'].'234'.$c['decimal_sep'].'56' : '1'.$c['thousands_sep'].'234'.$c['decimal_sep'].'56 '.$c['symbol'] ?>
                        </small>
                    </td>
                    <td><?= $c['is_base'] ? '<span class="badge bg-success">Base</span>' : '' ?></td>
                    <td><?= $c['is_active'] ? '<span class="badge bg-success">Active</span>' : '<span class="badge bg-secondary">Inactive</span>' ?></td>
                    <td>
                        <button class="btn btn-xs btn-outline-primary"
                                data-json="<?= htmlspecialchars(json_encode($c), ENT_QUOTES, 'UTF-8') ?>"
                                onclick="editCurrency(this)">
                            <i class="fas fa-edit"></i> Edit
                        </button>
                    </td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- TAB: Branches -->
    <div class="tab-pane fade" id="branches">
        <div class="d-flex justify-content-between mb-3">
            <h5 class="mb-0">Branches</h5>
            <button class="btn btn-primary btn-sm" onclick="openBranchModal()">
                <i class="fas fa-plus"></i> Add Branch
            </button>
        </div>
        <div class="card">
            <table class="table table-hover mb-0">
                <thead class="table-dark">
                    <tr><th>Code</th><th>Branch Name</th><th>Phone</th><th>Head?</th><th>Status</th><th>Actions</th></tr>
                </thead>
                <tbody>
                <?php foreach ($branches as $b): ?>
                <tr>
                    <td><code><?= htmlspecialchars($b['code']) ?></code></td>
                    <td><?= htmlspecialchars($b['name']) ?></td>
                    <td><?= htmlspecialchars($b['phone'] ?? '') ?></td>
                    <td><?= $b['is_head'] ? '<span class="badge bg-primary">Head Office</span>' : '' ?></td>
                    <td><?= $b['is_active'] ? '<span class="badge bg-success">Active</span>' : '<span class="badge bg-secondary">Inactive</span>' ?></td>
                    <td>
                        <button class="btn btn-xs btn-outline-primary"
                                data-json="<?= htmlspecialchars(json_encode($b), ENT_QUOTES, 'UTF-8') ?>"
                                onclick="editBranch(this)">
                            <i class="fas fa-edit"></i> Edit
                        </button>
                    </td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- TAB: Fiscal Years -->
    <div class="tab-pane fade" id="fiscal">
        <?php
        $fiscalYears = Database::fetchAll(
            'SELECT * FROM fiscal_years WHERE company_id=? ORDER BY start_date DESC',
            [$companyId]
        );
        ?>
        <div class="d-flex justify-content-between mb-3">
            <h5 class="mb-0">Fiscal Years</h5>
            <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#fyModal">
                <i class="fas fa-plus"></i> Add Fiscal Year
            </button>
        </div>
        <div class="card">
            <table class="table table-hover mb-0">
                <thead class="table-dark">
                    <tr><th>Name</th><th>Start</th><th>End</th><th>Active</th><th>Closed</th><th>Actions</th></tr>
                </thead>
                <tbody>
                <?php foreach ($fiscalYears as $fy): ?>
                <tr>
                    <td><?= htmlspecialchars($fy['name']) ?></td>
                    <td><?= $fy['start_date'] ?></td>
                    <td><?= $fy['end_date'] ?></td>
                    <td><?= $fy['is_active'] ? '<span class="badge bg-success">Active</span>' : '' ?></td>
                    <td><?= $fy['is_closed'] ? '<span class="badge bg-danger">Closed</span>' : '' ?></td>
                    <td>
                        <?php if (!$fy['is_active'] && !$fy['is_closed']): ?>
                        <button class="btn btn-xs btn-outline-success"
                                onclick="setActiveFY(<?= $fy['id'] ?>)">Set Active</button>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Currency Modal -->
<div class="modal fade" id="currencyModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Currency</h5>
                <button class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="currency_id_edit">
                <div class="row g-3">
                    <div class="col-md-4"><label class="form-label">Code</label>
                        <input type="text" id="cur_code" class="form-control" placeholder="BDT">
                    </div>
                    <div class="col-md-8"><label class="form-label">Name</label>
                        <input type="text" id="cur_name" class="form-control" placeholder="Bangladeshi Taka">
                    </div>
                    <div class="col-md-4"><label class="form-label">Symbol</label>
                        <input type="text" id="cur_symbol" class="form-control" placeholder="৳">
                    </div>
                    <div class="col-md-4"><label class="form-label">Position</label>
                        <select id="cur_symbol_position" class="form-select">
                            <option value="before">Before (৳100)</option>
                            <option value="after">After (100 ৳)</option>
                        </select>
                    </div>
                    <div class="col-md-4"><label class="form-label">Decimals</label>
                        <input type="number" id="cur_decimal_places" class="form-control" value="2" min="0" max="4">
                    </div>
                    <div class="col-md-4"><label class="form-label">Thousands Sep.</label>
                        <input type="text" id="cur_thousands_sep" class="form-control" value="," maxlength="1">
                    </div>
                    <div class="col-md-4"><label class="form-label">Decimal Sep.</label>
                        <input type="text" id="cur_decimal_sep" class="form-control" value="." maxlength="1">
                    </div>
                    <div class="col-md-4">
                        <div class="form-check form-switch mt-4">
                            <input class="form-check-input" type="checkbox" id="cur_is_base">
                            <label class="form-check-label" for="cur_is_base">Base Currency</label>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button class="btn btn-primary" onclick="saveCurrency()">Save</button>
            </div>
        </div>
    </div>
</div>

<!-- Branch Modal -->
<div class="modal fade" id="branchModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Branch</h5>
                <button class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="branch_id_edit">
                <div class="row g-3">
                    <div class="col-md-4"><label class="form-label">Code</label>
                        <input type="text" id="b_code" class="form-control" placeholder="HO">
                    </div>
                    <div class="col-md-8"><label class="form-label">Branch Name</label>
                        <input type="text" id="b_name" class="form-control" placeholder="Head Office">
                    </div>
                    <div class="col-md-6"><label class="form-label">Phone</label>
                        <input type="text" id="b_phone" class="form-control">
                    </div>
                    <div class="col-md-6">
                        <div class="form-check form-switch mt-4">
                            <input class="form-check-input" type="checkbox" id="b_is_head">
                            <label class="form-check-label" for="b_is_head">Head Office</label>
                        </div>
                    </div>
                    <div class="col-12"><label class="form-label">Address</label>
                        <textarea id="b_address" class="form-control" rows="2"></textarea>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button class="btn btn-primary" onclick="saveBranch()">Save</button>
            </div>
        </div>
    </div>
</div>

<script>
const curModal    = new bootstrap.Modal(document.getElementById('currencyModal'));
const branchModal = new bootstrap.Modal(document.getElementById('branchModal'));

function saveCompany() {
    const fd = new FormData();
    fd.append('action',            'save_company');
    fd.append('name',              document.getElementById('c_name').value);
    fd.append('legal_name',        document.getElementById('c_legal_name').value);
    fd.append('phone',             document.getElementById('c_phone').value);
    fd.append('email',             document.getElementById('c_email').value);
    fd.append('address',           document.getElementById('c_address').value);
    fd.append('date_format',       document.getElementById('c_date_format').value);
    fd.append('currency_id',       document.getElementById('c_currency_id').value);
    fd.append('fiscal_year_start', document.getElementById('c_fy_start').value);
    fd.append('fiscal_year_end',   document.getElementById('c_fy_end').value);
    const logo = document.getElementById('c_logo').files[0];
    if (logo) fd.append('logo', logo);

    fetch('', { method: 'POST', body: fd })
    .then(r => r.json())
    .then(res => showToast(res.msg, res.ok ? 'success' : 'danger'));
}

function openCurrencyModal() {
    document.getElementById('currency_id_edit').value = '';
    ['cur_code','cur_name','cur_symbol'].forEach(id => document.getElementById(id).value = '');
    document.getElementById('cur_decimal_places').value = '2';
    document.getElementById('cur_thousands_sep').value  = ',';
    document.getElementById('cur_decimal_sep').value    = '.';
    curModal.show();
}

function editCurrency(target) {
    let c = target;
    if (target instanceof HTMLElement) {
        try { c = JSON.parse(target.dataset.json || '{}'); } catch(e) { c = {}; }
    }
    if (!c || !c.id) return;
    document.getElementById('currency_id_edit').value     = c.id;
    document.getElementById('cur_code').value             = c.code || '';
    document.getElementById('cur_name').value             = c.name || '';
    document.getElementById('cur_symbol').value           = c.symbol || '';
    document.getElementById('cur_symbol_position').value  = c.symbol_position || 'before';
    document.getElementById('cur_decimal_places').value   = c.decimal_places ?? 2;
    document.getElementById('cur_thousands_sep').value    = c.thousands_sep || ',';
    document.getElementById('cur_decimal_sep').value      = c.decimal_sep || '.';
    document.getElementById('cur_is_base').checked        = c.is_base == 1;
    curModal.show();
}

function saveCurrency() {
    const fd = new FormData();
    fd.append('action',            'save_currency');
    fd.append('currency_id_edit',  document.getElementById('currency_id_edit').value);
    fd.append('code',              document.getElementById('cur_code').value);
    fd.append('cur_name',          document.getElementById('cur_name').value);
    fd.append('symbol',            document.getElementById('cur_symbol').value);
    fd.append('symbol_position',   document.getElementById('cur_symbol_position').value);
    fd.append('decimal_places',    document.getElementById('cur_decimal_places').value);
    fd.append('thousands_sep',     document.getElementById('cur_thousands_sep').value);
    fd.append('decimal_sep',       document.getElementById('cur_decimal_sep').value);
    fd.append('is_base',           document.getElementById('cur_is_base').checked ? 1 : 0);
    fd.append('is_active',         '1');

    fetch('', { method: 'POST', body: fd })
    .then(r => r.json())
    .then(res => {
        if (res.ok) { curModal.hide(); location.reload(); }
        else showToast(res.msg, 'danger');
    });
}

function openBranchModal() {
    document.getElementById('branch_id_edit').value = '';
    ['b_code','b_name','b_phone','b_address'].forEach(id => document.getElementById(id).value = '');
    branchModal.show();
}

function editBranch(target) {
    let b = target;
    if (target instanceof HTMLElement) {
        try { b = JSON.parse(target.dataset.json || '{}'); } catch(e) { b = {}; }
    }
    if (!b || !b.id) return;
    document.getElementById('branch_id_edit').value = b.id;
    document.getElementById('b_code').value    = b.code || '';
    document.getElementById('b_name').value    = b.name || '';
    document.getElementById('b_phone').value   = b.phone || '';
    document.getElementById('b_address').value = b.address || '';
    document.getElementById('b_is_head').checked = b.is_head == 1;
    branchModal.show();
}

function saveBranch() {
    const fd = new FormData();
    fd.append('action',        'save_branch');
    fd.append('branch_id_edit', document.getElementById('branch_id_edit').value);
    fd.append('bcode',          document.getElementById('b_code').value);
    fd.append('bname',          document.getElementById('b_name').value);
    fd.append('bphone',         document.getElementById('b_phone').value);
    fd.append('baddress',       document.getElementById('b_address').value);
    fd.append('is_head',        document.getElementById('b_is_head').checked ? 1 : 0);
    fd.append('bis_active',     '1');

    fetch('', { method: 'POST', body: fd })
    .then(r => r.json())
    .then(res => {
        if (res.ok) { branchModal.hide(); location.reload(); }
        else showToast(res.msg, 'danger');
    });
}

function showToast(msg, type = 'success') {
    const t = document.createElement('div');
    t.className = `alert alert-${type} position-fixed bottom-0 end-0 m-3 shadow`;
    t.style.zIndex = 9999;
    t.textContent = msg;
    document.body.appendChild(t);
    setTimeout(() => t.remove(), 3000);
}
</script>

<?php include '../../templates/footer.php'; ?>