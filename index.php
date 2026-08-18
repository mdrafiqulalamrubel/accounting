<?php
/**
 * index.php  — Dashboard
 */
require_once __DIR__ . '/config/config.php';

Auth::check();
$companyId = Auth::companyId();
$pageTitle = 'Dashboard';

$company = Company::getCurrent();
$fy      = Company::getActiveFiscalYear($companyId);

/* ── Quick Stats ─────────────────────────────────────────── */
// Total journal entries this month
$thisMonth  = date('Y-m-01');
$thisMonthE = date('Y-m-t');

$jeCount = Database::fetchOne(
    'SELECT COUNT(*) AS cnt FROM journal_entries
     WHERE company_id=? AND status="posted"
       AND entry_date BETWEEN ? AND ?',
    [$companyId, $thisMonth, $thisMonthE]
)['cnt'] ?? 0;

// Total DR/CR this month
$totals = Database::fetchOne(
    'SELECT COALESCE(SUM(total_debit),0)  AS dr,
            COALESCE(SUM(total_credit),0) AS cr
     FROM journal_entries
     WHERE company_id=? AND status="posted"
       AND entry_date BETWEEN ? AND ?',
    [$companyId, $thisMonth, $thisMonthE]
);

// Cash balance
$cashAccs = Database::fetchAll(
    'SELECT id FROM chart_of_accounts
     WHERE company_id=? AND is_cash=1 AND is_active=1',
    [$companyId]
);
$cashBalance = 0;
foreach ($cashAccs as $ca) {
    $b = Database::fetchOne(
        'SELECT COALESCE(SUM(jl.dr_amount),0) AS dr,
                COALESCE(SUM(jl.cr_amount),0) AS cr
         FROM journal_lines jl
         JOIN journal_entries je ON je.id=jl.journal_entry_id
         WHERE jl.account_id=? AND je.company_id=? AND je.status="posted"',
        [$ca['id'], $companyId]
    );
    $acc = Database::fetchOne(
        'SELECT opening_balance, ob_type FROM chart_of_accounts WHERE id=?', [$ca['id']]
    );
    $ob = $acc['ob_type']==='debit' ? (float)$acc['opening_balance'] : -(float)$acc['opening_balance'];
    $cashBalance += $ob + (float)$b['dr'] - (float)$b['cr'];
}

// Recent journal entries
$recentEntries = Database::fetchAll(
    'SELECT je.*, b.name AS branch_name
     FROM journal_entries je
     LEFT JOIN branches b ON b.id=je.branch_id
     WHERE je.company_id=?
     ORDER BY je.created_at DESC LIMIT 8',
    [$companyId]
);

include __DIR__ . '/templates/header.php';
?>

<!-- Welcome banner -->
<div class="row g-3 mb-4">
    <div class="col-12">
        <div class="card" style="background:linear-gradient(135deg,#1E293B,#2563EB);border:none">
            <div class="card-body d-flex justify-content-between align-items-center py-3">
                <div>
                    <h5 class="text-white mb-1">
                        Welcome, <?= htmlspecialchars(Auth::name()) ?>
                    </h5>
                    <small class="text-white opacity-75">
                        <?= htmlspecialchars($company['name'] ?? '') ?>
                        <?php if ($fy): ?>
                        &nbsp;·&nbsp; <?= htmlspecialchars($fy['name']) ?>
                        (<?= date('d M Y',strtotime($fy['start_date'])) ?> –
                         <?= date('d M Y',strtotime($fy['end_date'])) ?>)
                        <?php endif; ?>
                    </small>
                </div>
                <div class="text-white opacity-75 small">
                    <?= date('l, d F Y') ?>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- KPI Cards -->
<div class="row g-3 mb-4">
    <div class="col-md-3">
        <div class="summary-card blue">
            <div class="label"><i class="fas fa-file-invoice me-1"></i>Entries This Month</div>
            <div class="value"><?= number_format($jeCount) ?></div>
            <div class="text-muted small mt-1"><?= date('F Y') ?></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="summary-card green">
            <div class="label"><i class="fas fa-arrow-down me-1"></i>Total Debit (Month)</div>
            <div class="value" style="font-size:18px">
                <?= Currency::format((float)($totals['dr'] ?? 0), $companyId) ?>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="summary-card red">
            <div class="label"><i class="fas fa-arrow-up me-1"></i>Total Credit (Month)</div>
            <div class="value" style="font-size:18px">
                <?= Currency::format((float)($totals['cr'] ?? 0), $companyId) ?>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="summary-card <?= $cashBalance >= 0 ? 'green' : 'red' ?>">
            <div class="label"><i class="fas fa-coins me-1"></i>Cash Balance</div>
            <div class="value" style="font-size:18px">
                <?= Currency::format(abs($cashBalance), $companyId) ?>
                <small><?= $cashBalance >= 0 ? 'Dr' : 'Cr' ?></small>
            </div>
        </div>
    </div>
</div>

<!-- Quick Links + Recent Entries -->
<div class="row g-3">
    <div class="col-md-4">
        <div class="card h-100">
            <div class="card-header"><strong>Quick Actions</strong></div>
            <div class="card-body p-2">
                <?php
                $links = [
                    ['modules/journal/create.php?type=JV',  'fas fa-plus-circle',     'New Journal Entry',    'primary'],
                    ['modules/journal/create.php?type=PV',  'fas fa-money-bill',       'Payment Voucher',      'danger'],
                    ['modules/journal/create.php?type=RV',  'fas fa-hand-holding-usd', 'Receipt Voucher',      'success'],
                    ['modules/journal/create.php?type=BPV', 'fas fa-university',       'Bank Payment',         'warning'],
                    ['modules/journal/create.php?type=BRV', 'fas fa-university',       'Bank Receipt',         'info'],
                    ['modules/cashbook/index.php',          'fas fa-money-bill-wave',  'Cash Book',            'secondary'],
                    ['modules/bankbook/index.php',          'fas fa-piggy-bank',       'Bank Book',            'secondary'],
                    ['modules/ledger/index.php',            'fas fa-book',             'Ledger',               'secondary'],
                    ['modules/reports/trial_balance.php',   'fas fa-balance-scale',    'Trial Balance',        'secondary'],
                    ['modules/reports/pnl.php',             'fas fa-chart-line',       'Profit & Loss',        'secondary'],
                    ['modules/reports/balance_sheet.php',   'fas fa-file-invoice-dollar','Balance Sheet',      'secondary'],
                    ['modules/accounts/index.php',          'fas fa-list',             'Chart of Accounts',    'secondary'],
                ];
                foreach ($links as [$url, $icon, $label, $color]): ?>
                <a href="<?= BASE_URL . $url ?>"
                   class="d-flex align-items-center gap-2 p-2 mb-1 rounded text-decoration-none text-dark"
                   style="transition:background .1s"
                   onmouseover="this.style.background='#F3F4F6'"
                   onmouseout="this.style.background=''">
                    <i class="<?= $icon ?> text-<?= $color ?>" style="width:20px;text-align:center"></i>
                    <span style="font-size:13px"><?= $label ?></span>
                </a>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <div class="col-md-8">
        <div class="card h-100">
            <div class="card-header d-flex justify-content-between align-items-center">
                <strong>Recent Journal Entries</strong>
                <a href="<?= BASE_URL ?>modules/journal/index.php"
                   class="btn btn-sm btn-outline-primary">View All</a>
            </div>
            <div class="table-responsive">
                <table class="table table-hover table-sm mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Voucher No</th>
                            <th>Type</th>
                            <th>Date</th>
                            <th class="text-end">Amount</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($recentEntries)): ?>
                        <tr>
                            <td colspan="5" class="text-center text-muted py-4">
                                No entries yet.
                                <a href="<?= BASE_URL ?>modules/journal/create.php">Create one →</a>
                            </td>
                        </tr>
                        <?php else: ?>
                        <?php foreach ($recentEntries as $je): ?>
                        <tr>
                            <td>
                                <a href="<?= BASE_URL ?>modules/journal/view.php?id=<?= $je['id'] ?>"
                                   class="fw-semibold text-decoration-none small">
                                    <?= htmlspecialchars($je['voucher_no']) ?>
                                </a>
                            </td>
                            <td><span class="badge bg-info text-dark"><?= $je['voucher_type'] ?></span></td>
                            <td class="small"><?= date('d M Y',strtotime($je['entry_date'])) ?></td>
                            <td class="text-end small">
                                <?= Currency::format((float)$je['total_debit'], $companyId) ?>
                            </td>
                            <td>
                                <span class="badge <?= match($je['status']){
                                    'posted'   => 'bg-success',
                                    'draft'    => 'bg-warning text-dark',
                                    'reversed' => 'bg-secondary',
                                    default    => 'bg-light text-dark'
                                } ?>">
                                    <?= ucfirst($je['status']) ?>
                                </span>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/templates/footer.php'; ?>
