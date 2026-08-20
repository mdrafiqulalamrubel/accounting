<?php
/**
 * modules/budget/index.php  —  Budget Management + Variance Report
 */
require_once '../../config/config.php';

Auth::check();
$companyId = Auth::companyId();
$pageTitle = 'Budgeting';

// ── AJAX ─────────────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    $action = $_POST['action'] ?? '';
    try {

        // ── Save budget header ───────────────────────────────────────────────
        if ($action === 'save_budget') {
            $id = (int)($_POST['id'] ?? 0);
            if (!trim($_POST['name'] ?? '')) throw new Exception('Budget name is required.');
            if (!$_POST['fiscal_year_id'] ?? 0) throw new Exception('Fiscal year is required.');

            if ($id) {
                Database::execute(
                    'UPDATE budgets SET name=?,fiscal_year_id=?,budget_type=?,period_type=?,status=?
                     WHERE id=? AND company_id=?',
                    [
                        trim($_POST['name']),
                        (int)$_POST['fiscal_year_id'],
                        $_POST['budget_type'] ?? 'account',
                        $_POST['period_type'] ?? 'monthly',
                        $_POST['status']      ?? 'draft',
                        $id, $companyId,
                    ]
                );
                echo json_encode(['ok' => true, 'id' => $id, 'msg' => 'Budget updated.']);
            } else {
                $newId = Database::execute(
                    'INSERT INTO budgets (company_id,fiscal_year_id,name,budget_type,period_type,status)
                     VALUES (?,?,?,?,?,?)',
                    [
                        $companyId,
                        (int)$_POST['fiscal_year_id'],
                        trim($_POST['name']),
                        $_POST['budget_type'] ?? 'account',
                        $_POST['period_type'] ?? 'monthly',
                        'draft',
                    ]
                );
                echo json_encode(['ok' => true, 'id' => $newId, 'msg' => 'Budget created.']);
            }

        // ── Save budget lines ────────────────────────────────────────────────
        } elseif ($action === 'save_lines') {
            $budgetId = (int)$_POST['budget_id'];
            $budget   = Database::fetchOne(
                'SELECT * FROM budgets WHERE id=? AND company_id=?', [$budgetId, $companyId]
            );
            if (!$budget) throw new Exception('Budget not found.');
            if ($budget['status'] === 'approved') throw new Exception('Cannot edit an approved budget.');

            $lines = json_decode($_POST['lines'] ?? '[]', true);
            if (!is_array($lines)) throw new Exception('Invalid lines data.');

            // Delete existing and re-insert
            Database::execute('DELETE FROM budget_lines WHERE budget_id=?', [$budgetId]);
            $inserted = 0;
            foreach ($lines as $l) {
                $amount = (float)($l['amount'] ?? 0);
                if ($amount == 0) continue;
                Database::execute(
                    'INSERT INTO budget_lines
                     (budget_id,account_id,cost_centre_id,period_month,period_quarter,amount,notes)
                     VALUES (?,?,?,?,?,?,?)',
                    [
                        $budgetId,
                        (int)($l['account_id']     ?? 0) ?: null,
                        (int)($l['cost_centre_id'] ?? 0) ?: null,
                        (int)($l['period_month']   ?? 0) ?: null,
                        (int)($l['period_quarter'] ?? 0) ?: null,
                        $amount,
                        $l['notes'] ?? null,
                    ]
                );
                $inserted++;
            }
            echo json_encode(['ok' => true, 'msg' => "$inserted budget lines saved."]);

        // ── Approve ─────────────────────────────────────────────────────────
        } elseif ($action === 'approve') {
            $budgetId = (int)$_POST['id'];
            $hasLines = Database::fetchOne('SELECT COUNT(*) AS c FROM budget_lines WHERE budget_id=?', [$budgetId]);
            if ($hasLines['c'] == 0) throw new Exception('Cannot approve budget with no lines.');
            Database::execute(
                'UPDATE budgets SET status="approved" WHERE id=? AND company_id=?',
                [$budgetId, $companyId]
            );
            echo json_encode(['ok' => true, 'msg' => 'Budget approved.']);

        // ── Delete ───────────────────────────────────────────────────────────
        } elseif ($action === 'delete') {
            $budgetId = (int)$_POST['id'];
            Database::execute('DELETE FROM budget_lines WHERE budget_id=?', [$budgetId]);
            Database::execute('DELETE FROM budgets WHERE id=? AND company_id=?', [$budgetId, $companyId]);
            echo json_encode(['ok' => true, 'msg' => 'Budget deleted.']);

        // ── Get budget with lines (for editing) ──────────────────────────────
        } elseif ($action === 'get_budget') {
            $budgetId = (int)$_POST['id'];
            $budget   = Database::fetchOne(
                'SELECT b.*, fy.name AS fy_name
                 FROM budgets b JOIN fiscal_years fy ON fy.id=b.fiscal_year_id
                 WHERE b.id=? AND b.company_id=?',
                [$budgetId, $companyId]
            );
            if (!$budget) throw new Exception('Budget not found.');
            $budget['lines'] = Database::fetchAll(
                'SELECT bl.*,
                        acc.code AS account_code, acc.name AS account_name,
                        cc.name  AS cost_centre_name
                 FROM budget_lines bl
                 LEFT JOIN chart_of_accounts acc ON acc.id = bl.account_id
                 LEFT JOIN cost_centres      cc  ON cc.id  = bl.cost_centre_id
                 WHERE bl.budget_id=?
                 ORDER BY bl.period_month, bl.period_quarter, acc.sort_order',
                [$budgetId]
            );
            echo json_encode($budget);

        // ── Variance report ──────────────────────────────────────────────────
        } elseif ($action === 'variance_report') {
            $budgetId = (int)$_POST['budget_id'];
            $fromDate = $_POST['from_date'] ?? date('Y-m-01');
            $toDate   = $_POST['to_date']   ?? date('Y-m-t');

            $budget = Database::fetchOne(
                'SELECT b.*, fy.name AS fy_name
                 FROM budgets b JOIN fiscal_years fy ON fy.id=b.fiscal_year_id
                 WHERE b.id=? AND b.company_id=?',
                [$budgetId, $companyId]
            );
            if (!$budget) throw new Exception('Budget not found.');

            // Get all budget lines grouped by account
            $budgetLines = Database::fetchAll(
                'SELECT bl.account_id,
                        acc.code AS account_code, acc.name AS account_name,
                        at.code  AS account_type_code,
                        SUM(bl.amount) AS budgeted
                 FROM budget_lines bl
                 JOIN chart_of_accounts acc ON acc.id = bl.account_id
                 JOIN account_types     at  ON at.id  = acc.account_type_id
                 WHERE bl.budget_id = ?
                 GROUP BY bl.account_id
                 ORDER BY acc.sort_order, acc.code',
                [$budgetId]
            );

            // Get actuals for each account
            $rows = [];
            foreach ($budgetLines as $line) {
                $actual = Database::fetchOne(
                    'SELECT COALESCE(SUM(jl.dr_amount),0) AS dr,
                            COALESCE(SUM(jl.cr_amount),0) AS cr
                     FROM journal_lines jl
                     JOIN journal_entries je ON je.id=jl.journal_entry_id
                     WHERE jl.account_id = ?
                       AND je.company_id = ?
                       AND je.status     = "posted"
                       AND je.entry_date BETWEEN ? AND ?',
                    [$line['account_id'], $companyId, $fromDate, $toDate]
                );

                // For expense/COGS accounts, actual = Dr; for income, actual = Cr
                $isExpense = in_array($line['account_type_code'], ['EXP','COGS','DIRECTEXP']);
                $actualAmt = $isExpense
                    ? (float)$actual['dr'] - (float)$actual['cr']
                    : (float)$actual['cr'] - (float)$actual['dr'];

                $budgeted  = (float)$line['budgeted'];
                $variance  = $budgeted - $actualAmt;
                $pct       = $budgeted > 0 ? round($variance / $budgeted * 100, 1) : null;

                $rows[] = [
                    'account_code'      => $line['account_code'],
                    'account_name'      => $line['account_name'],
                    'account_type_code' => $line['account_type_code'],
                    'budgeted'          => $budgeted,
                    'actual'            => $actualAmt,
                    'variance'          => $variance,
                    'variance_pct'      => $pct,
                    'over_budget'       => $actualAmt > $budgeted,
                ];
            }

            echo json_encode([
                'ok'     => true,
                'budget' => $budget,
                'rows'   => $rows,
                'period' => "$fromDate to $toDate",
            ]);

        } else {
            echo json_encode(['ok' => false, 'msg' => 'Unknown action.']);
        }
    } catch (Exception $e) {
        echo json_encode(['ok' => false, 'msg' => $e->getMessage()]);
    }
    exit;
}

// ── Page data ─────────────────────────────────────────────────────────────────
$budgets    = Database::fetchAll(
    'SELECT b.*, fy.name AS fy_name,
            COUNT(bl.id) AS line_count,
            COALESCE(SUM(bl.amount),0) AS total_budgeted
     FROM budgets b
     JOIN fiscal_years fy ON fy.id=b.fiscal_year_id
     LEFT JOIN budget_lines bl ON bl.budget_id=b.id
     WHERE b.company_id=?
     GROUP BY b.id
     ORDER BY b.created_at DESC',
    [$companyId]
);

$fiscalYears   = Database::fetchAll(
    'SELECT * FROM fiscal_years WHERE company_id=? ORDER BY start_date DESC', [$companyId]
);
$accounts      = Database::fetchAll(
    'SELECT id, code, name, account_type_id
     FROM chart_of_accounts
     WHERE company_id=? AND is_group=0 AND is_active=1
     ORDER BY sort_order, code',
    [$companyId]
);
$costCentres   = Database::fetchAll(
    'SELECT * FROM cost_centres WHERE company_id=? AND is_active=1 ORDER BY name', [$companyId]
);

include '../../templates/header.php';
?>

<div class="page-header">
    <h1><i class="fas fa-chart-bar me-2 text-primary"></i>Budgeting</h1>
    <button class="btn btn-primary btn-sm" onclick="openBudgetModal()">
        <i class="fas fa-plus me-1"></i>New Budget
    </button>
</div>

<!-- Budget List -->
<div class="card shadow-sm mb-4">
    <div class="card-header py-2 bg-light fw-semibold">Budget List</div>
    <div class="table-responsive">
        <table class="table table-hover table-sm mb-0">
            <thead class="table-dark">
                <tr>
                    <th>Budget Name</th>
                    <th>Fiscal Year</th>
                    <th class="text-center">Type</th>
                    <th class="text-center">Period</th>
                    <th class="text-end">Total Budgeted</th>
                    <th class="text-center">Lines</th>
                    <th class="text-center">Status</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($budgets)): ?>
            <tr><td colspan="8" class="text-center text-muted py-4">
                No budgets found. <a href="#" onclick="openBudgetModal()">Create one</a>.
            </td></tr>
            <?php else: ?>
            <?php foreach ($budgets as $b): ?>
            <tr>
                <td class="fw-semibold"><?= htmlspecialchars($b['name']) ?></td>
                <td class="text-muted small"><?= htmlspecialchars($b['fy_name']) ?></td>
                <td class="text-center">
                    <span class="badge bg-info text-dark"><?= ucfirst($b['budget_type']) ?></span>
                </td>
                <td class="text-center">
                    <span class="badge bg-secondary"><?= ucfirst($b['period_type']) ?></span>
                </td>
                <td class="text-end fw-semibold"><?= number_format($b['total_budgeted'], 2) ?></td>
                <td class="text-center"><?= $b['line_count'] ?></td>
                <td class="text-center">
                    <span class="badge bg-<?= $b['status'] === 'approved' ? 'success' : 'warning text-dark' ?>">
                        <?= ucfirst($b['status']) ?>
                    </span>
                </td>
                <td class="text-end pe-2">
                    <button class="btn btn-link btn-sm p-0 me-1 text-primary"
                            onclick="openBudgetLines(<?= $b['id'] ?>)" title="Edit Lines">
                        <i class="fas fa-list"></i>
                    </button>
                    <button class="btn btn-link btn-sm p-0 me-1 text-info"
                            onclick="openVarianceReport(<?= $b['id'] ?>, '<?= addslashes($b['name']) ?>')"
                            title="Variance Report">
                        <i class="fas fa-chart-line"></i>
                    </button>
                    <?php if ($b['status'] === 'draft'): ?>
                    <button class="btn btn-link btn-sm p-0 me-1 text-success"
                            onclick="confirmAction('index.php',{action:'approve',id:<?= $b['id'] ?>},'Approve this budget?',()=>location.reload())"
                            title="Approve">
                        <i class="fas fa-check-circle"></i>
                    </button>
                    <?php endif; ?>
                    <button class="btn btn-link btn-sm p-0 text-danger"
                            onclick="confirmAction('index.php',{action:'delete',id:<?= $b['id'] ?>},'Delete budget \"<?= addslashes($b['name']) ?>\"?',()=>location.reload())"
                            title="Delete">
                        <i class="fas fa-trash-alt"></i>
                    </button>
                </td>
            </tr>
            <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- ── Budget Header Modal ────────────────────────────────────────────────── -->
<div class="modal fade" id="budgetModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title" id="budgetModalTitle">New Budget</h5>
                <button class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="bId">
                <div class="mb-3">
                    <label class="form-label fw-semibold">Budget Name <span class="text-danger">*</span></label>
                    <input type="text" id="bName" class="form-control" placeholder="e.g. Annual Budget 2025-26">
                </div>
                <div class="mb-3">
                    <label class="form-label fw-semibold">Fiscal Year <span class="text-danger">*</span></label>
                    <select id="bFY" class="form-select">
                        <option value="">— Select Fiscal Year —</option>
                        <?php foreach ($fiscalYears as $fy): ?>
                        <option value="<?= $fy['id'] ?>" <?= $fy['is_active'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($fy['name']) ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Budget Type</label>
                        <select id="bType" class="form-select">
                            <option value="account">Account-wise</option>
                            <option value="cost_centre">Cost Centre-wise</option>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Period Type</label>
                        <select id="bPeriod" class="form-select">
                            <option value="monthly">Monthly</option>
                            <option value="quarterly">Quarterly</option>
                            <option value="yearly">Yearly</option>
                        </select>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button class="btn btn-primary" onclick="saveBudget()">
                    <i class="fas fa-save me-1"></i>Save & Add Lines
                </button>
            </div>
        </div>
    </div>
</div>

<!-- ── Budget Lines Modal ─────────────────────────────────────────────────── -->
<div class="modal fade" id="linesModal" tabindex="-1">
    <div class="modal-dialog modal-xl modal-fullscreen-lg-down">
        <div class="modal-content">
            <div class="modal-header bg-dark text-white">
                <div>
                    <h5 class="modal-title mb-0" id="linesModalTitle">Budget Lines</h5>
                    <small id="linesModalSubtitle" class="text-muted"></small>
                </div>
                <button class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-0">
                <div class="p-3 border-bottom bg-light d-flex gap-2 align-items-center">
                    <button class="btn btn-sm btn-outline-primary" onclick="addBudgetLine()">
                        <i class="fas fa-plus me-1"></i>Add Line
                    </button>
                    <button class="btn btn-sm btn-outline-success" onclick="addAllAccounts()">
                        <i class="fas fa-magic me-1"></i>Add All Accounts
                    </button>
                    <span class="ms-auto fw-semibold">
                        Total: <span id="budgetLinesTotal" class="text-primary">0.00</span>
                    </span>
                </div>
                <div class="table-responsive" style="max-height:60vh;overflow-y:auto">
                    <table class="table table-sm mb-0">
                        <thead class="table-secondary" style="position:sticky;top:0;z-index:1">
                            <tr>
                                <th style="width:36px">#</th>
                                <th>Account</th>
                                <th style="width:160px">Cost Centre</th>
                                <th style="width:90px" class="text-center" id="periodHeader">Period</th>
                                <th style="width:140px" class="text-end">Budget Amount</th>
                                <th style="width:160px">Notes</th>
                                <th style="width:34px"></th>
                            </tr>
                        </thead>
                        <tbody id="budgetLinesBody"></tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                <button class="btn btn-primary" onclick="saveBudgetLines()">
                    <i class="fas fa-save me-1"></i>Save All Lines
                </button>
            </div>
        </div>
    </div>
</div>

<!-- ── Variance Report Modal ──────────────────────────────────────────────── -->
<div class="modal fade" id="varianceModal" tabindex="-1">
    <div class="modal-dialog modal-xl">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title" id="varianceTitle">Budget Variance Report</h5>
                <button class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-2 mb-3 align-items-end">
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">From Date</label>
                        <input type="date" id="varFrom" class="form-control form-control-sm"
                               value="<?= date('Y-m-01') ?>">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">To Date</label>
                        <input type="date" id="varTo" class="form-control form-control-sm"
                               value="<?= date('Y-m-t') ?>">
                    </div>
                    <div class="col-auto">
                        <button class="btn btn-primary btn-sm" onclick="runVarianceReport()">
                            <i class="fas fa-sync me-1"></i>Refresh
                        </button>
                        <button class="btn btn-outline-secondary btn-sm" onclick="window.print()">
                            <i class="fas fa-print me-1"></i>Print
                        </button>
                    </div>
                </div>
                <div id="varianceContent">
                    <p class="text-muted text-center py-3">Loading variance report…</p>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
const BUDGET_URL   = window.location.pathname;
const ALL_ACCOUNTS = <?= json_encode(array_map(fn($a) => [
    'id'      => $a['id'],
    'code'    => $a['code'],
    'name'    => $a['name'],
    'display' => $a['code'].' — '.$a['name'],
], $accounts)) ?>;
const ALL_CC = <?= json_encode(array_map(fn($c) => [
    'id' => $c['id'], 'name' => $c['name']
], $costCentres)) ?>;

// Lazy modal getters — Bootstrap JS loads in footer.php AFTER this <script> block
function getBudgetModal()   { return bootstrap.Modal.getOrCreateInstance(document.getElementById('budgetModal')); }
function getLinesModal()    { return bootstrap.Modal.getOrCreateInstance(document.getElementById('linesModal')); }
function getVarianceModal() { return bootstrap.Modal.getOrCreateInstance(document.getElementById('varianceModal')); }

let currentBudgetId   = null;
let currentBudgetData = null;
let currentVarianceBudgetId = null;

// ── Budget header ────────────────────────────────────────────────────────────
function openBudgetModal(id) {
    id = id || null;
    document.getElementById('bId').value   = id || '';
    document.getElementById('bName').value = '';
    document.getElementById('bType').value   = 'account';
    document.getElementById('bPeriod').value = 'monthly';
    document.getElementById('budgetModalTitle').textContent = id ? 'Edit Budget' : 'New Budget';
    getBudgetModal().show();
}

function saveBudget() {
    const name = document.getElementById('bName').value.trim();
    const fyId = document.getElementById('bFY').value;
    if (!name) { showToast('Budget name is required.', 'warning'); document.getElementById('bName').focus(); return; }
    if (!fyId) { showToast('Select a fiscal year.', 'warning'); return; }

    const btn = document.querySelector('#budgetModal .btn-primary');
    if (btn) { btn.disabled = true; btn.textContent = 'Saving…'; }

    fetch(BUDGET_URL, {method: 'POST', body: new URLSearchParams({
        action:         'save_budget',
        id:             document.getElementById('bId').value,
        name:           name,
        fiscal_year_id: fyId,
        budget_type:    document.getElementById('bType').value,
        period_type:    document.getElementById('bPeriod').value,
    })})
    .then(r => r.json())
    .then(res => {
        showToast(res.msg, res.ok ? 'success' : 'danger');
        if (res.ok) {
            getBudgetModal().hide();
            setTimeout(() => location.reload(), 500);
        }
    })
    .catch(() => showToast('Network error.', 'danger'))
    .finally(() => { if (btn) { btn.disabled = false; btn.innerHTML = '<i class="fas fa-save me-1"></i>Save & Add Lines'; } });
}

// ── Budget lines ─────────────────────────────────────────────────────────────
function openBudgetLines(budgetId) {
    currentBudgetId = budgetId;
    document.getElementById('budgetLinesBody').innerHTML = '<tr><td colspan="7" class="text-center text-muted py-3"><i class="fas fa-spinner fa-spin me-2"></i>Loading…</td></tr>';
    getLinesModal().show();

    fetch(BUDGET_URL, {method: 'POST', body: new URLSearchParams({action: 'get_budget', id: budgetId})})
    .then(r => r.json())
    .then(budget => {
        currentBudgetData = budget;
        document.getElementById('linesModalTitle').textContent    = 'Budget Lines: ' + budget.name;
        document.getElementById('linesModalSubtitle').textContent = budget.fy_name + ' · ' + budget.period_type;

        const pHeader = document.getElementById('periodHeader');
        if (budget.period_type === 'monthly')        pHeader.textContent = 'Month';
        else if (budget.period_type === 'quarterly') pHeader.textContent = 'Quarter';
        else                                         pHeader.textContent = 'Period';

        document.getElementById('budgetLinesBody').innerHTML = '';
        if (budget.lines && budget.lines.length > 0) {
            budget.lines.forEach(function(l) { addBudgetLine(l); });
        } else {
            addBudgetLine(); addBudgetLine(); addBudgetLine();
        }
        recalcBudgetTotal();
    })
    .catch(function() { showToast('Failed to load budget lines.', 'danger'); });
}

function addBudgetLine(data = {}) {
    const n       = document.querySelectorAll('#budgetLinesBody tr').length + 1;
    const tr      = document.createElement('tr');
    const accOpts = ALL_ACCOUNTS.map(a =>
        `<option value="${a.id}" ${data.account_id == a.id ? 'selected' : ''}>${a.display}</option>`
    ).join('');
    const ccOpts  = ALL_CC.map(c =>
        `<option value="${c.id}" ${data.cost_centre_id == c.id ? 'selected' : ''}>${c.name}</option>`
    ).join('');

    // Period input depends on budget type
    const periodType = currentBudgetData?.period_type || 'monthly';
    let periodInput = '';
    if (periodType === 'monthly') {
        const months = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];
        const opts   = months.map((m,i) =>
            `<option value="${i+1}" ${data.period_month == i+1 ? 'selected' : ''}>${m}</option>`
        ).join('');
        periodInput = `<select class="form-select form-select-sm bl-period-month">
                          <option value="">All</option>${opts}</select>`;
    } else if (periodType === 'quarterly') {
        const qopts = [1,2,3,4].map(q =>
            `<option value="${q}" ${data.period_quarter == q ? 'selected' : ''}>Q${q}</option>`
        ).join('');
        periodInput = `<select class="form-select form-select-sm bl-period-quarter">
                          <option value="">All</option>${qopts}</select>`;
    } else {
        periodInput = '<span class="text-muted small">Full Year</span>';
    }

    tr.innerHTML = `
        <td class="text-muted small text-center">${n}</td>
        <td>
            <select class="form-select form-select-sm bl-account">
                <option value="">— Account —</option>${accOpts}
            </select>
        </td>
        <td>
            <select class="form-select form-select-sm bl-cc">
                <option value="">— CC —</option>${ccOpts}
            </select>
        </td>
        <td>${periodInput}</td>
        <td>
            <input type="number" class="form-control form-control-sm text-end bl-amount"
                   step="0.01" min="0" value="${data.amount || ''}"
                   placeholder="0.00" oninput="recalcBudgetTotal()">
        </td>
        <td>
            <input type="text" class="form-control form-control-sm bl-notes"
                   value="${data.notes||''}" placeholder="Optional">
        </td>
        <td>
            <button type="button" class="btn btn-link btn-sm p-0 text-danger"
                    onclick="this.closest('tr').remove();recalcBudgetTotal()">
                <i class="fas fa-times"></i>
            </button>
        </td>`;
    document.getElementById('budgetLinesBody').appendChild(tr);
}

function addAllAccounts() {
    if (!confirm('Add all active accounts as budget lines?')) return;
    document.getElementById('budgetLinesBody').innerHTML = '';
    ALL_ACCOUNTS.forEach(a => addBudgetLine({account_id: a.id}));
    recalcBudgetTotal();
}

function recalcBudgetTotal() {
    let total = 0;
    document.querySelectorAll('.bl-amount').forEach(inp => {
        total += parseFloat(inp.value || 0);
    });
    document.getElementById('budgetLinesTotal').textContent =
        total.toLocaleString('en', {minimumFractionDigits:2, maximumFractionDigits:2});
}

function saveBudgetLines() {
    if (!currentBudgetId) return;
    const lines = [];
    document.querySelectorAll('#budgetLinesBody tr').forEach(tr => {
        const amount = parseFloat(tr.querySelector('.bl-amount')?.value || 0);
        const accId  = tr.querySelector('.bl-account')?.value;
        if (!accId && amount === 0) return;
        lines.push({
            account_id:     tr.querySelector('.bl-account')?.value     || '',
            cost_centre_id: tr.querySelector('.bl-cc')?.value          || '',
            period_month:   tr.querySelector('.bl-period-month')?.value || '',
            period_quarter: tr.querySelector('.bl-period-quarter')?.value || '',
            amount,
            notes:          tr.querySelector('.bl-notes')?.value || '',
        });
    });

    fetch(BUDGET_URL, {method:'POST', body: new URLSearchParams({
        action:    'save_lines',
        budget_id: currentBudgetId,
        lines:     JSON.stringify(lines),
    })})
    .then(r=>r.json())
    .then(res => showToast(res.msg, res.ok ? 'success' : 'danger'));
}

// ── Variance report ──────────────────────────────────────────────────────────
function openVarianceReport(budgetId, name) {
    currentVarianceBudgetId = budgetId;
    document.getElementById('varianceTitle').textContent = 'Variance Report: ' + name;
    getVarianceModal().show();
    runVarianceReport();
}

function runVarianceReport() {
    if (!currentVarianceBudgetId) return;
    const from = document.getElementById('varFrom').value;
    const to   = document.getElementById('varTo').value;
    document.getElementById('varianceContent').innerHTML = '<p class="text-muted text-center py-3">Loading…</p>';

    fetch(BUDGET_URL, {method:'POST', body: new URLSearchParams({
        action:    'variance_report',
        budget_id: currentVarianceBudgetId,
        from_date: from,
        to_date:   to,
    })})
    .then(r=>r.json())
    .then(res => {
        if (!res.ok) {
            document.getElementById('varianceContent').innerHTML = `<p class="text-danger">${res.msg}</p>`;
            return;
        }

        // Summary cards
        const totalBudget = res.rows.reduce((s,r) => s + r.budgeted, 0);
        const totalActual = res.rows.reduce((s,r) => s + r.actual,   0);
        const totalVar    = totalBudget - totalActual;
        const overCount   = res.rows.filter(r => r.over_budget).length;

        const fmt = v => v.toLocaleString('en',{minimumFractionDigits:2,maximumFractionDigits:2});

        let html = `
        <div class="row g-3 mb-3">
            <div class="col-md-3">
                <div class="summary-card blue"><div class="label">Total Budgeted</div><div class="value" style="font-size:18px">${fmt(totalBudget)}</div></div>
            </div>
            <div class="col-md-3">
                <div class="summary-card blue"><div class="label">Total Actual</div><div class="value" style="font-size:18px">${fmt(totalActual)}</div></div>
            </div>
            <div class="col-md-3">
                <div class="summary-card ${totalVar >= 0 ? 'green' : 'red'}">
                    <div class="label">Net Variance</div>
                    <div class="value" style="font-size:18px">${fmt(Math.abs(totalVar))} ${totalVar >= 0 ? 'Saving' : 'Over'}</div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="summary-card red"><div class="label">Over Budget Lines</div><div class="value">${overCount}</div></div>
            </div>
        </div>

        <table class="stmt-table">
            <thead>
                <tr>
                    <th>Account</th>
                    <th class="text-end">Budgeted</th>
                    <th class="text-end">Actual</th>
                    <th class="text-end">Variance</th>
                    <th class="text-end">Variance %</th>
                    <th class="text-center">Status</th>
                </tr>
            </thead>
            <tbody>`;

        res.rows.forEach(r => {
            const varCls  = r.over_budget ? 'text-danger' : 'text-success';
            const varSign = r.variance >= 0 ? '' : '';
            const badge   = r.over_budget
                ? '<span class="badge bg-danger">Over</span>'
                : '<span class="badge bg-success">Under</span>';
            const pctStr  = r.variance_pct !== null ? r.variance_pct + '%' : '—';

            html += `<tr class="${r.over_budget ? 'table-danger bg-opacity-10' : ''}">
                <td><code class="text-secondary small">${r.account_code}</code> ${r.account_name}</td>
                <td class="text-end">${fmt(r.budgeted)}</td>
                <td class="text-end">${fmt(r.actual)}</td>
                <td class="text-end ${varCls} fw-semibold">${fmt(Math.abs(r.variance))}</td>
                <td class="text-end ${varCls}">${pctStr}</td>
                <td class="text-center">${badge}</td>
            </tr>`;
        });

        html += `</tbody>
            <tfoot>
                <tr>
                    <td class="fw-bold">Grand Total</td>
                    <td class="text-end fw-bold">${fmt(totalBudget)}</td>
                    <td class="text-end fw-bold">${fmt(totalActual)}</td>
                    <td class="text-end fw-bold ${totalVar >= 0 ? 'text-success' : 'text-danger'}">${fmt(Math.abs(totalVar))}</td>
                    <td colspan="2"></td>
                </tr>
            </tfoot>
        </table>`;

        document.getElementById('varianceContent').innerHTML = html;
    });
}
</script>

<?php include '../../templates/footer.php'; ?>
