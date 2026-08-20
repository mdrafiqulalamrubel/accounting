<?php
require_once '../../config/config.php';
require_once '../../core/Database.php';
require_once '../../core/Auth.php';
require_once '../../core/Currency.php';
require_once '../../core/Company.php';

Auth::check();
$companyId = Auth::companyId();

// ─── AJAX: Save/Update current company settings ───────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_company') {
    header('Content-Type: application/json');
    try {
        $logo = null;
        if (!empty($_FILES['logo']['tmp_name'])) {
            $ext     = strtolower(pathinfo($_FILES['logo']['name'], PATHINFO_EXTENSION));
            $allowed = ['jpg','jpeg','png','gif','webp'];
            if (!in_array($ext, $allowed)) throw new Exception('Invalid image type.');
            $logo = 'logo_' . $companyId . '_' . time() . '.' . $ext;
            move_uploaded_file($_FILES['logo']['tmp_name'], UPLOAD_PATH . $logo);
        }
        $sql = 'UPDATE companies SET name=?, legal_name=?, address=?, phone=?, email=?,
                fiscal_year_start=?, fiscal_year_end=?, date_format=?, currency_id=?, updated_at=NOW()'
             . ($logo ? ', logo=?' : '') . ' WHERE id=?';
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

// ─── AJAX: Create New Company ─────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'create_company') {
    header('Content-Type: application/json');
    try {
        $name = trim($_POST['new_name'] ?? '');
        if (!$name) throw new Exception('Company name is required.');

        // Insert new company
        Database::execute(
            'INSERT INTO companies (name, legal_name, address, phone, email, date_format, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, NOW(), NOW())',
            [
                $name,
                trim($_POST['new_legal_name'] ?? '') ?: null,
                trim($_POST['new_address']    ?? '') ?: null,
                trim($_POST['new_phone']      ?? '') ?: null,
                trim($_POST['new_email']      ?? '') ?: null,
                'Y-m-d',
            ]
        );
        $newCompanyId = (int) Database::getInstance()->lastInsertId();

        // Seed a default fiscal year for the new company
        $year = date('Y');
        Database::execute(
            'INSERT INTO fiscal_years (company_id, name, start_date, end_date, is_active, is_closed)
             VALUES (?, ?, ?, ?, 1, 0)',
            [$newCompanyId, "FY $year", "$year-01-01", "$year-12-31"]
        );

        // Seed a default base currency (BDT)
        Database::execute(
            'INSERT INTO currencies (company_id, code, name, symbol, symbol_position, decimal_places, thousands_sep, decimal_sep, is_base, is_active)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1, 1)',
            [$newCompanyId, 'BDT', 'Bangladeshi Taka', '৳', 'before', 2, ',', '.']
        );
        $newCurrencyId = (int) Database::getInstance()->lastInsertId();

        // Link currency back to company
        Database::execute('UPDATE companies SET currency_id=? WHERE id=?', [$newCurrencyId, $newCompanyId]);

        // Seed a default Head Office branch
        Database::execute(
            'INSERT INTO branches (company_id, name, code, is_head, is_active) VALUES (?, ?, ?, 1, 1)',
            [$newCompanyId, 'Head Office', 'HO']
        );

        echo json_encode([
            'ok'  => true,
            'msg' => "Company \"$name\" created successfully! You can now switch to it using the selector in the top bar.",
            'id'  => $newCompanyId,
        ]);
    } catch (Exception $e) {
        echo json_encode(['ok' => false, 'msg' => $e->getMessage()]);
    }
    exit;
}

// ─── AJAX: Save Currency ──────────────────────────────────────────────────────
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
                    (int)($_POST['is_active'] ?? 1), $id, $companyId
                ]
            );
        } else {
            Database::execute(
                'INSERT INTO currencies (company_id,code,name,symbol,symbol_position,
                 decimal_places,thousands_sep,decimal_sep,is_base,is_active) VALUES (?,?,?,?,?,?,?,?,?,?)',
                [
                    $companyId, $_POST['code'], $_POST['cur_name'], $_POST['symbol'],
                    $_POST['symbol_position'], (int)$_POST['decimal_places'],
                    $_POST['thousands_sep'], $_POST['decimal_sep'],
                    (int)($_POST['is_base'] ?? 0), 1
                ]
            );
        }
        echo json_encode(['ok' => true, 'msg' => 'Currency saved.']);
    } catch (Exception $e) {
        echo json_encode(['ok' => false, 'msg' => $e->getMessage()]);
    }
    exit;
}

// ─── AJAX: Save Branch ────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_branch') {
    header('Content-Type: application/json');
    try {
        $id = (int)($_POST['branch_id_edit'] ?? 0);
        if ($id) {
            Database::execute(
                'UPDATE branches SET name=?,code=?,address=?,phone=?,is_head=?,is_active=? WHERE id=? AND company_id=?',
                [
                    $_POST['bname'], $_POST['bcode'], $_POST['baddress'] ?? null,
                    $_POST['bphone'] ?? null, (int)($_POST['is_head'] ?? 0),
                    (int)($_POST['bis_active'] ?? 1), $id, $companyId
                ]
            );
        } else {
            Database::execute(
                'INSERT INTO branches (company_id,name,code,address,phone,is_head,is_active) VALUES (?,?,?,?,?,?,?)',
                [
                    $companyId, $_POST['bname'], $_POST['bcode'],
                    $_POST['baddress'] ?? null, $_POST['bphone'] ?? null,
                    (int)($_POST['is_head'] ?? 0), 1
                ]
            );
        }
        echo json_encode(['ok' => true, 'msg' => 'Branch saved.']);
    } catch (Exception $e) {
        echo json_encode(['ok' => false, 'msg' => $e->getMessage()]);
    }
    exit;
}

// ─── AJAX: Add Fiscal Year ────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_fy') {
    header('Content-Type: application/json');
    try {
        $name  = trim($_POST['fy_name']  ?? '');
        $start = $_POST['fy_start'] ?? '';
        $end   = $_POST['fy_end']   ?? '';
        if (!$name || !$start || !$end) throw new Exception('Name, start date and end date are required.');
        Database::execute(
            'INSERT INTO fiscal_years (company_id, name, start_date, end_date, is_active, is_closed) VALUES (?,?,?,?,0,0)',
            [$companyId, $name, $start, $end]
        );
        echo json_encode(['ok' => true, 'msg' => 'Fiscal year added.']);
    } catch (Exception $e) {
        echo json_encode(['ok' => false, 'msg' => $e->getMessage()]);
    }
    exit;
}

// ─── AJAX: Set Active Fiscal Year ────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'set_active_fy') {
    header('Content-Type: application/json');
    try {
        $id = (int)($_POST['fy_id'] ?? 0);
        if (!$id) throw new Exception('Invalid ID.');
        Database::execute('UPDATE fiscal_years SET is_active=0 WHERE company_id=?', [$companyId]);
        Database::execute('UPDATE fiscal_years SET is_active=1 WHERE id=? AND company_id=?', [$id, $companyId]);
        echo json_encode(['ok' => true, 'msg' => 'Active fiscal year updated.']);
    } catch (Exception $e) {
        echo json_encode(['ok' => false, 'msg' => $e->getMessage()]);
    }
    exit;
}

// ─── Data ─────────────────────────────────────────────────────────────────────
$company      = Company::getCurrent();
$currencies   = Currency::getActive($companyId);
$branches     = Database::fetchAll('SELECT * FROM branches WHERE company_id=? ORDER BY name', [$companyId]);
$allCur       = Database::fetchAll('SELECT * FROM currencies WHERE company_id=? ORDER BY code', [$companyId]);
$fiscalYears  = Database::fetchAll('SELECT * FROM fiscal_years WHERE company_id=? ORDER BY start_date DESC', [$companyId]);
$allCompanies = Database::fetchAll('SELECT id, name FROM companies ORDER BY name');

$pageTitle = 'Company Settings';
include '../../templates/header.php';
?>

<div class="page-header">
    <h1><i class="fas fa-building me-2 text-primary"></i>Company Settings</h1>
    <div class="page-header-actions">
        <button class="btn btn-success btn-sm" onclick="openNewCompanyModal()">
            <i class="fas fa-plus me-1"></i>New Company
        </button>
    </div>
</div>

<!-- All Companies Quick Overview -->
<div class="alert alert-info d-flex align-items-center gap-2 mb-3 py-2 px-3" style="font-size:13px">
    <i class="fas fa-info-circle"></i>
    <span>Currently editing: <strong><?= htmlspecialchars($company['name'] ?? 'Unknown') ?></strong>
    &nbsp;·&nbsp; <?= count($allCompanies) ?> total compan<?= count($allCompanies) === 1 ? 'y' : 'ies' ?> in system.
    Switch companies using the selector in the top navigation bar.</span>
</div>

<!-- Tabs -->
<ul class="nav nav-tabs mb-4" id="settingsTabs" style="flex-wrap:nowrap;overflow-x:auto;-webkit-overflow-scrolling:touch">
    <li class="nav-item" style="white-space:nowrap">
        <a class="nav-link active" href="#company" data-bs-toggle="tab">
            <i class="fas fa-building me-1"></i>Company
        </a>
    </li>
    <li class="nav-item" style="white-space:nowrap">
        <a class="nav-link" href="#currencies" data-bs-toggle="tab">
            <i class="fas fa-coins me-1"></i>Currencies
        </a>
    </li>
    <li class="nav-item" style="white-space:nowrap">
        <a class="nav-link" href="#branches" data-bs-toggle="tab">
            <i class="fas fa-code-branch me-1"></i>Branches
        </a>
    </li>
    <li class="nav-item" style="white-space:nowrap">
        <a class="nav-link" href="#fiscal" data-bs-toggle="tab">
            <i class="fas fa-calendar-alt me-1"></i>Fiscal Years
        </a>
    </li>
    <li class="nav-item" style="white-space:nowrap">
        <a class="nav-link" href="#allcompanies" data-bs-toggle="tab">
            <i class="fas fa-layer-group me-1"></i>All Companies
        </a>
    </li>
</ul>

<div class="tab-content">

    <!-- ── TAB: Company Profile ── -->
    <div class="tab-pane fade show active" id="company">
        <div class="card">
            <div class="card-header fw-semibold"><i class="fas fa-pen-to-square me-1 text-primary"></i>Edit Company Profile</div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Company Name <span class="text-danger">*</span></label>
                        <input type="text" id="c_name" class="form-control form-control-sm"
                               value="<?= htmlspecialchars($company['name'] ?? '') ?>">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Legal Name</label>
                        <input type="text" id="c_legal_name" class="form-control form-control-sm"
                               value="<?= htmlspecialchars($company['legal_name'] ?? '') ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Phone</label>
                        <input type="text" id="c_phone" class="form-control form-control-sm"
                               value="<?= htmlspecialchars($company['phone'] ?? '') ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Email</label>
                        <input type="email" id="c_email" class="form-control form-control-sm"
                               value="<?= htmlspecialchars($company['email'] ?? '') ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Date Format</label>
                        <select id="c_date_format" class="form-select form-select-sm">
                            <?php foreach (['d-m-Y'=>'DD-MM-YYYY','Y-m-d'=>'YYYY-MM-DD','d/m/Y'=>'DD/MM/YYYY','m/d/Y'=>'MM/DD/YYYY','d M Y'=>'DD Mon YYYY'] as $fmt => $label): ?>
                            <option value="<?= $fmt ?>" <?= ($company['date_format'] ?? 'Y-m-d') === $fmt ? 'selected' : '' ?>><?= $label ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-semibold">Address</label>
                        <textarea id="c_address" class="form-control form-control-sm" rows="2"><?= htmlspecialchars($company['address'] ?? '') ?></textarea>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Base Currency</label>
                        <select id="c_currency_id" class="form-select form-select-sm">
                            <?php foreach ($allCur as $c): ?>
                            <option value="<?= $c['id'] ?>" <?= ($company['currency_id'] == $c['id']) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($c['code'] . ' — ' . $c['name']) ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Fiscal Year Start</label>
                        <input type="date" id="c_fy_start" class="form-control form-control-sm"
                               value="<?= $company['fiscal_year_start'] ?? '' ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Fiscal Year End</label>
                        <input type="date" id="c_fy_end" class="form-control form-control-sm"
                               value="<?= $company['fiscal_year_end'] ?? '' ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Company Logo</label>
                        <input type="file" id="c_logo" class="form-control form-control-sm" accept="image/*">
                        <?php if (!empty($company['logo'])): ?>
                        <img src="<?= BASE_URL ?>assets/uploads/<?= htmlspecialchars($company['logo']) ?>"
                             class="mt-2 rounded border" style="max-height:60px;max-width:150px">
                        <?php endif; ?>
                    </div>
                    <div class="col-12">
                        <button class="btn btn-primary px-4" onclick="saveCompany()">
                            <i class="fas fa-save me-1"></i>Save Settings
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- ── TAB: Currencies ── -->
    <div class="tab-pane fade" id="currencies">
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
                <span class="fw-semibold"><i class="fas fa-coins me-1 text-primary"></i>Currencies</span>
                <button class="btn btn-primary btn-sm" onclick="openCurrencyModal()">
                    <i class="fas fa-plus me-1"></i>Add Currency
                </button>
            </div>
            <div class="table-responsive-wrapper">
                <table class="stmt-table">
                    <thead>
                        <tr>
                            <th>Code</th><th>Name</th><th>Symbol</th>
                            <th>Format Preview</th><th>Base?</th><th>Status</th><th class="text-center">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($allCur as $c): ?>
                    <tr>
                        <td><strong><?= htmlspecialchars($c['code']) ?></strong></td>
                        <td><?= htmlspecialchars($c['name']) ?></td>
                        <td><?= htmlspecialchars($c['symbol']) ?></td>
                        <td><small class="text-muted">
                            <?= $c['symbol_position'] === 'before'
                                ? $c['symbol'] . '1' . $c['thousands_sep'] . '234' . $c['decimal_sep'] . '56'
                                : '1' . $c['thousands_sep'] . '234' . $c['decimal_sep'] . '56 ' . $c['symbol'] ?>
                        </small></td>
                        <td><?= $c['is_base'] ? '<span class="badge bg-success">Base</span>' : '' ?></td>
                        <td><?= $c['is_active'] ? '<span class="badge bg-success">Active</span>' : '<span class="badge bg-secondary">Inactive</span>' ?></td>
                        <td class="text-center">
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
    </div>

    <!-- ── TAB: Branches ── -->
    <div class="tab-pane fade" id="branches">
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
                <span class="fw-semibold"><i class="fas fa-code-branch me-1 text-primary"></i>Branches</span>
                <button class="btn btn-primary btn-sm" onclick="openBranchModal()">
                    <i class="fas fa-plus me-1"></i>Add Branch
                </button>
            </div>
            <div class="table-responsive-wrapper">
                <table class="stmt-table">
                    <thead>
                        <tr><th>Code</th><th>Branch Name</th><th>Phone</th><th>Head?</th><th>Status</th><th class="text-center">Actions</th></tr>
                    </thead>
                    <tbody>
                    <?php foreach ($branches as $b): ?>
                    <tr>
                        <td><code><?= htmlspecialchars($b['code']) ?></code></td>
                        <td><?= htmlspecialchars($b['name']) ?></td>
                        <td><?= htmlspecialchars($b['phone'] ?? '') ?></td>
                        <td><?= $b['is_head'] ? '<span class="badge bg-primary">Head Office</span>' : '' ?></td>
                        <td><?= $b['is_active'] ? '<span class="badge bg-success">Active</span>' : '<span class="badge bg-secondary">Inactive</span>' ?></td>
                        <td class="text-center">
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
    </div>

    <!-- ── TAB: Fiscal Years ── -->
    <div class="tab-pane fade" id="fiscal">
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
                <span class="fw-semibold"><i class="fas fa-calendar-alt me-1 text-primary"></i>Fiscal Years</span>
                <button class="btn btn-primary btn-sm" onclick="openFYModal()">
                    <i class="fas fa-plus me-1"></i>Add Fiscal Year
                </button>
            </div>
            <div class="table-responsive-wrapper">
                <table class="stmt-table">
                    <thead>
                        <tr><th>Name</th><th>Start Date</th><th>End Date</th><th>Active</th><th>Closed</th><th class="text-center">Actions</th></tr>
                    </thead>
                    <tbody>
                    <?php foreach ($fiscalYears as $fy): ?>
                    <tr>
                        <td class="fw-bold"><?= htmlspecialchars($fy['name']) ?></td>
                        <td><?= $fy['start_date'] ?></td>
                        <td><?= $fy['end_date'] ?></td>
                        <td><?= $fy['is_active'] ? '<span class="badge bg-success">Active</span>' : '' ?></td>
                        <td><?= $fy['is_closed'] ? '<span class="badge bg-danger">Closed</span>' : '' ?></td>
                        <td class="text-center">
                            <?php if (!$fy['is_active'] && !$fy['is_closed']): ?>
                            <button class="btn btn-xs btn-outline-success"
                                    onclick="setActiveFY(<?= $fy['id'] ?>)">Set Active</button>
                            <?php elseif ($fy['is_active']): ?>
                            <span class="text-muted small">Current</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- ── TAB: All Companies ── -->
    <div class="tab-pane fade" id="allcompanies">
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
                <span class="fw-semibold"><i class="fas fa-layer-group me-1 text-primary"></i>All Companies in System</span>
                <button class="btn btn-success btn-sm" onclick="openNewCompanyModal()">
                    <i class="fas fa-plus me-1"></i>Create New Company
                </button>
            </div>
            <div class="table-responsive-wrapper">
                <table class="stmt-table">
                    <thead>
                        <tr><th>#</th><th>Company Name</th><th>Legal Name</th><th>Phone</th><th>Email</th><th class="text-center">Action</th></tr>
                    </thead>
                    <tbody>
                    <?php foreach ($allCompanies as $ac): ?>
                    <tr <?= $ac['id'] == $companyId ? 'style="background:#EFF6FF"' : '' ?>>
                        <td><code><?= $ac['id'] ?></code></td>
                        <td class="fw-bold">
                            <?= htmlspecialchars($ac['name']) ?>
                            <?php if ($ac['id'] == $companyId): ?>
                            <span class="badge bg-primary ms-1">Current</span>
                            <?php endif; ?>
                        </td>
                        <td><?= htmlspecialchars($ac['legal_name'] ?? '—') ?></td>
                        <td><?= htmlspecialchars($ac['phone'] ?? '—') ?></td>
                        <td><?= htmlspecialchars($ac['email'] ?? '—') ?></td>
                        <td class="text-center">
                            <?php if ($ac['id'] != $companyId): ?>
                            <form action="<?= BASE_URL ?>switch_company.php" method="POST" style="display:inline">
                                <input type="hidden" name="company_id" value="<?= $ac['id'] ?>">
                                <button class="btn btn-xs btn-outline-primary" type="submit">
                                    <i class="fas fa-right-left me-1"></i>Switch
                                </button>
                            </form>
                            <?php else: ?>
                            <span class="text-muted small">—</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

</div><!-- /tab-content -->

<!-- ─── NEW COMPANY MODAL ──────────────────────────────────────────────────── -->
<div class="modal fade" id="newCompanyModal" tabindex="-1" aria-labelledby="newCompanyModalTitle">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header bg-success text-white">
                <h5 class="modal-title" id="newCompanyModalTitle">
                    <i class="fas fa-building me-2"></i>Create New Company
                </h5>
                <button class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-info py-2 px-3 small mb-3">
                    <i class="fas fa-info-circle me-1"></i>
                    A default fiscal year (current calendar year), base currency (BDT), and Head Office branch will be auto-created. You can edit them after creation.
                </div>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Company Name <span class="text-danger">*</span></label>
                        <input type="text" id="new_name" class="form-control form-control-sm" placeholder="e.g. Apex Technologies Ltd.">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Legal Name</label>
                        <input type="text" id="new_legal_name" class="form-control form-control-sm" placeholder="Registered legal name">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Phone</label>
                        <input type="text" id="new_phone" class="form-control form-control-sm" placeholder="+880-2-...">
                    </div>
                    <div class="col-md-8">
                        <label class="form-label small fw-semibold">Email</label>
                        <input type="email" id="new_email" class="form-control form-control-sm" placeholder="admin@company.com">
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-semibold">Address</label>
                        <textarea id="new_address" class="form-control form-control-sm" rows="2" placeholder="Company address..."></textarea>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                <button class="btn btn-success btn-sm" id="createCompanyBtn" onclick="createCompany()">
                    <i class="fas fa-building me-1"></i>Create Company
                </button>
            </div>
        </div>
    </div>
</div>

<!-- ─── CURRENCY MODAL ─────────────────────────────────────────────────────── -->
<div class="modal fade" id="currencyModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="currencyModalTitle">Currency</h5>
                <button class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="currency_id_edit">
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Code</label>
                        <input type="text" id="cur_code" class="form-control form-control-sm" placeholder="BDT">
                    </div>
                    <div class="col-md-8">
                        <label class="form-label small fw-semibold">Name</label>
                        <input type="text" id="cur_name" class="form-control form-control-sm" placeholder="Bangladeshi Taka">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Symbol</label>
                        <input type="text" id="cur_symbol" class="form-control form-control-sm" placeholder="৳">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Position</label>
                        <select id="cur_symbol_position" class="form-select form-select-sm">
                            <option value="before">Before (৳100)</option>
                            <option value="after">After (100 ৳)</option>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Decimals</label>
                        <input type="number" id="cur_decimal_places" class="form-control form-control-sm" value="2" min="0" max="4">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Thousands Sep.</label>
                        <input type="text" id="cur_thousands_sep" class="form-control form-control-sm" value="," maxlength="1">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Decimal Sep.</label>
                        <input type="text" id="cur_decimal_sep" class="form-control form-control-sm" value="." maxlength="1">
                    </div>
                    <div class="col-md-4">
                        <div class="form-check form-switch mt-2">
                            <input class="form-check-input" type="checkbox" id="cur_is_base">
                            <label class="form-check-label small" for="cur_is_base">Base Currency</label>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                <button class="btn btn-primary btn-sm" onclick="saveCurrency()"><i class="fas fa-save me-1"></i>Save</button>
            </div>
        </div>
    </div>
</div>

<!-- ─── BRANCH MODAL ───────────────────────────────────────────────────────── -->
<div class="modal fade" id="branchModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="branchModalTitle">Branch</h5>
                <button class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="branch_id_edit">
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Code</label>
                        <input type="text" id="b_code" class="form-control form-control-sm" placeholder="HO">
                    </div>
                    <div class="col-md-8">
                        <label class="form-label small fw-semibold">Branch Name</label>
                        <input type="text" id="b_name" class="form-control form-control-sm" placeholder="Head Office">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Phone</label>
                        <input type="text" id="b_phone" class="form-control form-control-sm">
                    </div>
                    <div class="col-md-6">
                        <div class="form-check form-switch mt-4">
                            <input class="form-check-input" type="checkbox" id="b_is_head">
                            <label class="form-check-label small" for="b_is_head">Head Office</label>
                        </div>
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-semibold">Address</label>
                        <textarea id="b_address" class="form-control form-control-sm" rows="2"></textarea>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                <button class="btn btn-primary btn-sm" onclick="saveBranch()"><i class="fas fa-save me-1"></i>Save</button>
            </div>
        </div>
    </div>
</div>

<!-- ─── FISCAL YEAR MODAL ──────────────────────────────────────────────────── -->
<div class="modal fade" id="fyModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Add Fiscal Year</h5>
                <button class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-12">
                        <label class="form-label small fw-semibold">Name <span class="text-danger">*</span></label>
                        <input type="text" id="fy_name" class="form-control form-control-sm" placeholder="e.g. FY 2026-27">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Start Date <span class="text-danger">*</span></label>
                        <input type="date" id="fy_start" class="form-control form-control-sm">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">End Date <span class="text-danger">*</span></label>
                        <input type="date" id="fy_end" class="form-control form-control-sm">
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                <button class="btn btn-primary btn-sm" onclick="saveFY()"><i class="fas fa-save me-1"></i>Add</button>
            </div>
        </div>
    </div>
</div>

<script>
const COMPANY_URL = '<?= BASE_URL ?>modules/settings/company.php';

// ── Lazy modal getters (Bootstrap loads AFTER this <script> block in footer.php) ──
function getModal(id) { return bootstrap.Modal.getOrCreateInstance(document.getElementById(id)); }

// ── COMPANY SAVE ────────────────────────────────────────────────────────────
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
    fetch(COMPANY_URL, { method: 'POST', body: fd })
        .then(r => r.json())
        .then(res => showToast(res.msg, res.ok ? 'success' : 'danger'))
        .catch(() => showToast('Network error.', 'danger'));
}

// ── NEW COMPANY ─────────────────────────────────────────────────────────────
function openNewCompanyModal() {
    ['new_name','new_legal_name','new_phone','new_email','new_address'].forEach(id => {
        const el = document.getElementById(id);
        if (el) el.value = '';
    });
    getModal('newCompanyModal').show();
}

function createCompany() {
    const name = document.getElementById('new_name').value.trim();
    if (!name) { showToast('Company name is required.', 'warning'); document.getElementById('new_name').focus(); return; }

    const btn = document.getElementById('createCompanyBtn');
    btn.disabled = true;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i>Creating...';

    const fd = new FormData();
    fd.append('action',         'create_company');
    fd.append('new_name',       name);
    fd.append('new_legal_name', document.getElementById('new_legal_name').value);
    fd.append('new_phone',      document.getElementById('new_phone').value);
    fd.append('new_email',      document.getElementById('new_email').value);
    fd.append('new_address',    document.getElementById('new_address').value);

    fetch(COMPANY_URL, { method: 'POST', body: fd })
        .then(r => r.json())
        .then(res => {
            showToast(res.msg, res.ok ? 'success' : 'danger');
            if (res.ok) {
                getModal('newCompanyModal').hide();
                setTimeout(() => location.reload(), 1200);
            }
        })
        .catch(() => showToast('Network error.', 'danger'))
        .finally(() => {
            btn.disabled = false;
            btn.innerHTML = '<i class="fas fa-building me-1"></i>Create Company';
        });
}

// ── CURRENCY ────────────────────────────────────────────────────────────────
function openCurrencyModal() {
    document.getElementById('currency_id_edit').value = '';
    document.getElementById('currencyModalTitle').textContent = 'Add Currency';
    ['cur_code','cur_name','cur_symbol'].forEach(id => document.getElementById(id).value = '');
    document.getElementById('cur_decimal_places').value    = '2';
    document.getElementById('cur_thousands_sep').value     = ',';
    document.getElementById('cur_decimal_sep').value       = '.';
    document.getElementById('cur_symbol_position').value   = 'before';
    document.getElementById('cur_is_base').checked         = false;
    getModal('currencyModal').show();
}

function editCurrency(target) {
    let c = {};
    try { c = JSON.parse(target.dataset.json || '{}'); } catch(e) {}
    if (!c.id) return;
    document.getElementById('currency_id_edit').value          = c.id;
    document.getElementById('currencyModalTitle').textContent  = 'Edit Currency';
    document.getElementById('cur_code').value                  = c.code          || '';
    document.getElementById('cur_name').value                  = c.name          || '';
    document.getElementById('cur_symbol').value                = c.symbol        || '';
    document.getElementById('cur_symbol_position').value       = c.symbol_position || 'before';
    document.getElementById('cur_decimal_places').value        = c.decimal_places ?? 2;
    document.getElementById('cur_thousands_sep').value         = c.thousands_sep  || ',';
    document.getElementById('cur_decimal_sep').value           = c.decimal_sep    || '.';
    document.getElementById('cur_is_base').checked             = c.is_base == 1;
    getModal('currencyModal').show();
}

function saveCurrency() {
    if (!document.getElementById('cur_code').value.trim()) { showToast('Currency code is required.','warning'); return; }
    const fd = new FormData();
    fd.append('action',           'save_currency');
    fd.append('currency_id_edit', document.getElementById('currency_id_edit').value);
    fd.append('code',             document.getElementById('cur_code').value);
    fd.append('cur_name',         document.getElementById('cur_name').value);
    fd.append('symbol',           document.getElementById('cur_symbol').value);
    fd.append('symbol_position',  document.getElementById('cur_symbol_position').value);
    fd.append('decimal_places',   document.getElementById('cur_decimal_places').value);
    fd.append('thousands_sep',    document.getElementById('cur_thousands_sep').value);
    fd.append('decimal_sep',      document.getElementById('cur_decimal_sep').value);
    fd.append('is_base',          document.getElementById('cur_is_base').checked ? 1 : 0);
    fd.append('is_active',        '1');
    fetch(COMPANY_URL, { method: 'POST', body: fd })
        .then(r => r.json())
        .then(res => {
            showToast(res.msg, res.ok ? 'success' : 'danger');
            if (res.ok) { getModal('currencyModal').hide(); setTimeout(() => location.reload(), 700); }
        })
        .catch(() => showToast('Network error.', 'danger'));
}

// ── BRANCH ──────────────────────────────────────────────────────────────────
function openBranchModal() {
    document.getElementById('branch_id_edit').value = '';
    document.getElementById('branchModalTitle').textContent = 'Add Branch';
    ['b_code','b_name','b_phone','b_address'].forEach(id => document.getElementById(id).value = '');
    document.getElementById('b_is_head').checked = false;
    getModal('branchModal').show();
}

function editBranch(target) {
    let b = {};
    try { b = JSON.parse(target.dataset.json || '{}'); } catch(e) {}
    if (!b.id) return;
    document.getElementById('branch_id_edit').value          = b.id;
    document.getElementById('branchModalTitle').textContent  = 'Edit Branch';
    document.getElementById('b_code').value                  = b.code    || '';
    document.getElementById('b_name').value                  = b.name    || '';
    document.getElementById('b_phone').value                 = b.phone   || '';
    document.getElementById('b_address').value               = b.address || '';
    document.getElementById('b_is_head').checked             = b.is_head == 1;
    getModal('branchModal').show();
}

function saveBranch() {
    if (!document.getElementById('b_name').value.trim()) { showToast('Branch name is required.','warning'); return; }
    const fd = new FormData();
    fd.append('action',         'save_branch');
    fd.append('branch_id_edit', document.getElementById('branch_id_edit').value);
    fd.append('bcode',          document.getElementById('b_code').value);
    fd.append('bname',          document.getElementById('b_name').value);
    fd.append('bphone',         document.getElementById('b_phone').value);
    fd.append('baddress',       document.getElementById('b_address').value);
    fd.append('is_head',        document.getElementById('b_is_head').checked ? 1 : 0);
    fd.append('bis_active',     '1');
    fetch(COMPANY_URL, { method: 'POST', body: fd })
        .then(r => r.json())
        .then(res => {
            showToast(res.msg, res.ok ? 'success' : 'danger');
            if (res.ok) { getModal('branchModal').hide(); setTimeout(() => location.reload(), 700); }
        })
        .catch(() => showToast('Network error.', 'danger'));
}

// ── FISCAL YEAR ──────────────────────────────────────────────────────────────
function openFYModal() {
    document.getElementById('fy_name').value  = '';
    document.getElementById('fy_start').value = '';
    document.getElementById('fy_end').value   = '';
    getModal('fyModal').show();
}

function saveFY() {
    const name  = document.getElementById('fy_name').value.trim();
    const start = document.getElementById('fy_start').value;
    const end   = document.getElementById('fy_end').value;
    if (!name || !start || !end) { showToast('All fields are required.','warning'); return; }
    const fd = new FormData();
    fd.append('action',    'save_fy');
    fd.append('fy_name',   name);
    fd.append('fy_start',  start);
    fd.append('fy_end',    end);
    fetch(COMPANY_URL, { method: 'POST', body: fd })
        .then(r => r.json())
        .then(res => {
            showToast(res.msg, res.ok ? 'success' : 'danger');
            if (res.ok) { getModal('fyModal').hide(); setTimeout(() => location.reload(), 700); }
        })
        .catch(() => showToast('Network error.', 'danger'));
}

function setActiveFY(id) {
    if (!confirm('Set this as the active fiscal year?')) return;
    const fd = new FormData();
    fd.append('action', 'set_active_fy');
    fd.append('fy_id',  id);
    fetch(COMPANY_URL, { method: 'POST', body: fd })
        .then(r => r.json())
        .then(res => {
            showToast(res.msg, res.ok ? 'success' : 'danger');
            if (res.ok) setTimeout(() => location.reload(), 700);
        })
        .catch(() => showToast('Network error.', 'danger'));
}
</script>

<?php include '../../templates/footer.php'; ?>