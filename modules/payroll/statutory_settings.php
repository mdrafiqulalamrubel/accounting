<?php
/**
 * modules/payroll/statutory_settings.php — PF/ESI/TDS Configuration
 */
require_once dirname(__DIR__, 2) . '/config/config.php';
Auth::check();
$companyId = Auth::companyId();
$pageTitle = 'Statutory Settings';

$cfg = Database::fetchOne('SELECT * FROM statutory_configs WHERE company_id=?', [$companyId]);

// Save
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    try {
        if ($cfg) {
            Database::execute(
                'UPDATE statutory_configs SET
                 pf_employee_rate=?, pf_employer_rate=?, pf_wage_ceiling=?,
                 esi_employee_rate=?, esi_employer_rate=?, esi_wage_ceiling=?,
                 standard_working_days=?, overtime_rate_multiplier=?,
                 pf_account_id=?, esi_account_id=?, tds_account_id=?,
                 professional_tax_account_id=?,
                 salary_expense_account_id=?, salary_payable_account_id=?,
                 pf_employer_expense_account_id=?, esi_employer_expense_account_id=?
                 WHERE company_id=?',
                [
                    (float)$_POST['pf_employee_rate'],
                    (float)$_POST['pf_employer_rate'],
                    (float)$_POST['pf_wage_ceiling'],
                    (float)$_POST['esi_employee_rate'],
                    (float)$_POST['esi_employer_rate'],
                    (float)$_POST['esi_wage_ceiling'],
                    (int)$_POST['standard_working_days'],
                    (float)$_POST['overtime_rate_multiplier'],
                    $_POST['pf_account_id']                  ?: null,
                    $_POST['esi_account_id']                 ?: null,
                    $_POST['tds_account_id']                 ?: null,
                    $_POST['professional_tax_account_id']    ?: null,
                    $_POST['salary_expense_account_id']      ?: null,
                    $_POST['salary_payable_account_id']      ?: null,
                    $_POST['pf_employer_expense_account_id'] ?: null,
                    $_POST['esi_employer_expense_account_id'] ?: null,
                    $companyId,
                ]
            );
        } else {
            Database::execute(
                'INSERT INTO statutory_configs (company_id,
                 pf_employee_rate, pf_employer_rate, pf_wage_ceiling,
                 esi_employee_rate, esi_employer_rate, esi_wage_ceiling,
                 standard_working_days, overtime_rate_multiplier,
                 pf_account_id, esi_account_id, tds_account_id,
                 professional_tax_account_id,
                 salary_expense_account_id, salary_payable_account_id,
                 pf_employer_expense_account_id, esi_employer_expense_account_id)
                 VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
                [
                    $companyId,
                    (float)$_POST['pf_employee_rate'],
                    (float)$_POST['pf_employer_rate'],
                    (float)$_POST['pf_wage_ceiling'],
                    (float)$_POST['esi_employee_rate'],
                    (float)$_POST['esi_employer_rate'],
                    (float)$_POST['esi_wage_ceiling'],
                    (int)$_POST['standard_working_days'],
                    (float)$_POST['overtime_rate_multiplier'],
                    $_POST['pf_account_id']                  ?: null,
                    $_POST['esi_account_id']                 ?: null,
                    $_POST['tds_account_id']                 ?: null,
                    $_POST['professional_tax_account_id']    ?: null,
                    $_POST['salary_expense_account_id']      ?: null,
                    $_POST['salary_payable_account_id']      ?: null,
                    $_POST['pf_employer_expense_account_id'] ?: null,
                    $_POST['esi_employer_expense_account_id']?: null,
                ]
            );
        }
        echo json_encode(['ok' => true, 'msg' => 'Statutory settings saved.']);
    } catch (Exception $e) {
        echo json_encode(['ok' => false, 'msg' => $e->getMessage()]);
    }
    exit;
}

$accounts = Database::fetchAll(
    'SELECT id, code, name FROM chart_of_accounts
     WHERE company_id=? AND is_group=0 AND is_active=1 ORDER BY code',
    [$companyId]
);

function accOpts(array $accounts, ?int $selected): string {
    $o = '<option value="">— Select Account —</option>';
    foreach ($accounts as $a) {
        $sel = $selected === (int)$a['id'] ? 'selected' : '';
        $o  .= "<option value=\"{$a['id']}\" $sel>" . htmlspecialchars($a['code'].' — '.$a['name']) . "</option>";
    }
    return $o;
}

include BASE_PATH . 'templates/header.php';
?>

<div class="page-header">
    <h1><i class="fas fa-shield-halved me-2 text-warning"></i>Statutory Settings</h1>
    <small class="text-muted">PF, ESI, TDS Configuration</small>
</div>

<div class="alert alert-info py-2 mb-3">
    <i class="fas fa-info-circle me-1"></i>
    Configure statutory deduction rates and link them to your chart of accounts for automatic journal posting during payroll approval.
</div>

<form id="statForm">
<div class="row g-3">
    <!-- PF Settings -->
    <div class="col-md-6">
        <div class="card h-100">
            <div class="card-header bg-primary text-white">
                <strong><i class="fas fa-umbrella me-1"></i>Provident Fund (PF)</strong>
            </div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label small">Employee Rate %</label>
                        <input type="number" name="pf_employee_rate" class="form-control form-control-sm"
                               value="<?= $cfg['pf_employee_rate'] ?? 12 ?>" step="0.01">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small">Employer Rate %</label>
                        <input type="number" name="pf_employer_rate" class="form-control form-control-sm"
                               value="<?= $cfg['pf_employer_rate'] ?? 12 ?>" step="0.01">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small">Wage Ceiling (₹)</label>
                        <input type="number" name="pf_wage_ceiling" class="form-control form-control-sm"
                               value="<?= $cfg['pf_wage_ceiling'] ?? 15000 ?>">
                    </div>
                    <div class="col-md-12">
                        <label class="form-label small">PF Liability Account</label>
                        <select name="pf_account_id" class="form-select form-select-sm">
                            <?= accOpts($accounts, (int)($cfg['pf_account_id'] ?? 0)) ?>
                        </select>
                    </div>
                    <div class="col-md-12">
                        <label class="form-label small">PF Employer Expense Account</label>
                        <select name="pf_employer_expense_account_id" class="form-select form-select-sm">
                            <?= accOpts($accounts, (int)($cfg['pf_employer_expense_account_id'] ?? 0)) ?>
                        </select>
                    </div>
                </div>
                <div class="mt-3 p-2 bg-light rounded small text-muted">
                    <strong>Statutory rates (India):</strong> Employee = 12% of Basic, capped at ₹15,000 wage ceiling.
                    Employer = 12% (of which 8.33% goes to EPS, 3.67% to EPF).
                </div>
            </div>
        </div>
    </div>

    <!-- ESI Settings -->
    <div class="col-md-6">
        <div class="card h-100">
            <div class="card-header bg-info text-white">
                <strong><i class="fas fa-hospital me-1"></i>Employees' State Insurance (ESI)</strong>
            </div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label small">Employee Rate %</label>
                        <input type="number" name="esi_employee_rate" class="form-control form-control-sm"
                               value="<?= $cfg['esi_employee_rate'] ?? 0.75 ?>" step="0.01">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small">Employer Rate %</label>
                        <input type="number" name="esi_employer_rate" class="form-control form-control-sm"
                               value="<?= $cfg['esi_employer_rate'] ?? 3.25 ?>" step="0.01">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small">Wage Ceiling (₹)</label>
                        <input type="number" name="esi_wage_ceiling" class="form-control form-control-sm"
                               value="<?= $cfg['esi_wage_ceiling'] ?? 21000 ?>">
                    </div>
                    <div class="col-md-12">
                        <label class="form-label small">ESI Liability Account</label>
                        <select name="esi_account_id" class="form-select form-select-sm">
                            <?= accOpts($accounts, (int)($cfg['esi_account_id'] ?? 0)) ?>
                        </select>
                    </div>
                    <div class="col-md-12">
                        <label class="form-label small">ESI Employer Expense Account</label>
                        <select name="esi_employer_expense_account_id" class="form-select form-select-sm">
                            <?= accOpts($accounts, (int)($cfg['esi_employer_expense_account_id'] ?? 0)) ?>
                        </select>
                    </div>
                </div>
                <div class="mt-3 p-2 bg-light rounded small text-muted">
                    <strong>Applicable when:</strong> Gross salary ≤ ₹21,000/month.
                    Employee = 0.75%, Employer = 3.25% of gross wages.
                </div>
            </div>
        </div>
    </div>

    <!-- TDS / Salary Accounts -->
    <div class="col-md-6">
        <div class="card">
            <div class="card-header bg-danger text-white">
                <strong><i class="fas fa-percent me-1"></i>TDS (Income Tax)</strong>
            </div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-12">
                        <label class="form-label small">TDS Payable Account</label>
                        <select name="tds_account_id" class="form-select form-select-sm">
                            <?= accOpts($accounts, (int)($cfg['tds_account_id'] ?? 0)) ?>
                        </select>
                    </div>
                    <div class="col-md-12">
                        <label class="form-label small">Professional Tax Account</label>
                        <select name="professional_tax_account_id" class="form-select form-select-sm">
                            <?= accOpts($accounts, (int)($cfg['professional_tax_account_id'] ?? 0)) ?>
                        </select>
                    </div>
                </div>
                <div class="mt-3 p-2 bg-light rounded small text-muted">
                    TDS is computed using the new income tax regime slabs. Manage slabs under TDS Slabs configuration.
                </div>
            </div>
        </div>
    </div>

    <!-- Payroll Accounts + Working Days -->
    <div class="col-md-6">
        <div class="card">
            <div class="card-header bg-success text-white">
                <strong><i class="fas fa-book me-1"></i>Payroll Accounts & Policy</strong>
            </div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-12">
                        <label class="form-label small">Salary Expense Account (P&L DR)</label>
                        <select name="salary_expense_account_id" class="form-select form-select-sm">
                            <?= accOpts($accounts, (int)($cfg['salary_expense_account_id'] ?? 0)) ?>
                        </select>
                    </div>
                    <div class="col-md-12">
                        <label class="form-label small">Salary Payable Account (Balance Sheet CR)</label>
                        <select name="salary_payable_account_id" class="form-select form-select-sm">
                            <?= accOpts($accounts, (int)($cfg['salary_payable_account_id'] ?? 0)) ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small">Standard Working Days/Month</label>
                        <input type="number" name="standard_working_days" class="form-control form-control-sm"
                               value="<?= $cfg['standard_working_days'] ?? 26 ?>" min="1" max="31">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small">Overtime Multiplier (x)</label>
                        <input type="number" name="overtime_rate_multiplier" class="form-control form-control-sm"
                               value="<?= $cfg['overtime_rate_multiplier'] ?? 1.5 ?>" step="0.1" min="1">
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="mt-3 mb-4">
    <button type="button" class="btn btn-primary" onclick="saveSettings()">
        <i class="fas fa-save me-1"></i> Save Statutory Settings
    </button>
</div>
</form>

<script>
function saveSettings() {
    const form = document.getElementById('statForm');
    fetch('statutory_settings.php', {
        method:'POST', headers:{'Content-Type':'application/x-www-form-urlencoded'},
        body: new URLSearchParams(new FormData(form))
    }).then(r=>r.json()).then(res => {
        showToast(res.msg, res.ok?'success':'danger');
    });
}
</script>

<?php include BASE_PATH . 'templates/footer.php'; ?>
