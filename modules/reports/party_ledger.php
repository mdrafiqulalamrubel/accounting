<?php
/**
 * modules/reports/party_ledger.php
 * Party Ledger — All transactions for a customer/supplier
 * Source: journal_entries (posted) with party_id + invoices for reference
 */
require_once '../../config/config.php';
Auth::check();
$companyId = Auth::companyId();
$pageTitle = 'Party Ledger';

$partyId  = (int)($_GET['party_id'] ?? 0);
$fromDate = $_GET['from_date'] ?? date('Y-m-01');
$toDate   = $_GET['to_date']   ?? date('Y-m-d');
$type     = $_GET['type']      ?? 'customer'; // customer | supplier

// Load all parties
$parties = Database::fetchAll(
    "SELECT id, name, code, party_type FROM parties WHERE company_id=? AND is_active=1 ORDER BY name",
    [$companyId]
);

$party    = null;
$entries  = [];
$invoices = [];
$openBal  = 0;
$totDr    = 0;
$totCr    = 0;

if ($partyId) {
    $party = Database::fetchOne(
        "SELECT p.*, a.name AS account_name
         FROM parties p LEFT JOIN chart_of_accounts a ON a.id=p.account_id
         WHERE p.id=? AND p.company_id=?",
        [$partyId, $companyId]
    );

    // Opening balance from journal entries BEFORE fromDate
    $obRow = Database::fetchOne(
        "SELECT COALESCE(SUM(jl.dr_amount),0) AS dr, COALESCE(SUM(jl.cr_amount),0) AS cr
         FROM journal_entries je
         JOIN journal_lines jl ON jl.journal_entry_id = je.id
         WHERE je.party_id=? AND je.company_id=? AND je.status='posted' AND je.entry_date < ?
           AND jl.account_id = (SELECT account_id FROM parties WHERE id=?)",
        [$partyId, $companyId, $fromDate, $partyId]
    );
    // If party has no linked account, use invoice balance
    if (($obRow['dr'] ?? 0) == 0 && ($obRow['cr'] ?? 0) == 0) {
        // Opening from invoices prior to fromDate
        $invOb = Database::fetchOne(
            "SELECT COALESCE(SUM(grand_total),0) AS ttl, COALESCE(SUM(paid_amount),0) AS paid
             FROM invoices WHERE party_id=? AND company_id=? AND invoice_date < ?
               AND invoice_type IN ('sales','purchase') AND status NOT IN ('cancelled')",
            [$partyId, $companyId, $fromDate]
        );
        $openBal = (float)($invOb['ttl'] ?? 0) - (float)($invOb['paid'] ?? 0);
    } else {
        $openBal = (float)($obRow['dr'] ?? 0) - (float)($obRow['cr'] ?? 0);
    }

    // Journal entries in period for this party
    $entries = Database::fetchAll(
        "SELECT je.id, je.voucher_no, je.voucher_type, je.entry_date, je.narration, je.reference,
                je.total_debit, je.total_credit
         FROM journal_entries je
         WHERE je.party_id=? AND je.company_id=? AND je.status='posted'
               AND je.entry_date BETWEEN ? AND ?
         ORDER BY je.entry_date ASC, je.id ASC",
        [$partyId, $companyId, $fromDate, $toDate]
    );

    // Invoices in period for this party
    $invoices = Database::fetchAll(
        "SELECT id, voucher_no, invoice_type, invoice_date, due_date,
                grand_total, paid_amount, balance_due, status
         FROM invoices
         WHERE party_id=? AND company_id=? AND invoice_type IN ('sales','purchase')
               AND status NOT IN ('cancelled')
               AND invoice_date BETWEEN ? AND ?
         ORDER BY invoice_date ASC",
        [$partyId, $companyId, $fromDate, $toDate]
    );

    foreach ($entries as $e) {
        $totDr += (float)$e['total_debit'];
        $totCr += (float)$e['total_credit'];
    }
}

include BASE_PATH . 'templates/header.php';
?>

<div class="page-header">
    <h1><i class="fas fa-user-clock me-2 text-info"></i>Party Ledger</h1>
    <?php if ($party): ?>
    <button onclick="window.print()" class="btn btn-outline-secondary btn-sm no-print">
        <i class="fas fa-print"></i>
    </button>
    <?php endif; ?>
</div>

<!-- Filter -->
<div class="card mb-3 no-print">
    <div class="card-body py-2">
        <form method="get" class="row g-2 align-items-end">
            <div class="col-md-4">
                <label class="form-label small">Party <span class="text-danger">*</span></label>
                <select name="party_id" class="form-select form-select-sm" required>
                    <option value="">— Select Party —</option>
                    <?php foreach ($parties as $p): ?>
                    <option value="<?= $p['id'] ?>" <?= $partyId==$p['id']?'selected':'' ?>>
                        <?= htmlspecialchars(($p['code']?$p['code'].' — ':'') . $p['name'] . ' (' . strtoupper($p['party_type']) . ')') ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small">From</label>
                <input type="date" name="from_date" class="form-control form-control-sm" value="<?= $fromDate ?>">
            </div>
            <div class="col-md-2">
                <label class="form-label small">To</label>
                <input type="date" name="to_date" class="form-control form-control-sm" value="<?= $toDate ?>">
            </div>
            <div class="col-md-4">
                <button class="btn btn-primary btn-sm w-100"><i class="fas fa-search me-1"></i>Show Ledger</button>
            </div>
        </form>
    </div>
</div>

<?php if ($party): ?>

<!-- Party Header -->
<div class="alert alert-info py-2 mb-3 d-flex align-items-center gap-3">
    <i class="fas fa-user fa-2x text-info"></i>
    <div>
        <div class="fw-bold fs-6"><?= htmlspecialchars($party['name']) ?>
            <span class="badge bg-secondary ms-1"><?= ucfirst($party['party_type']) ?></span>
        </div>
        <?php if ($party['mobile']): ?>
        <span class="small text-muted me-3"><i class="fas fa-phone me-1"></i><?= htmlspecialchars($party['mobile']) ?></span>
        <?php endif; ?>
        <?php if ($party['gstin']): ?>
        <span class="small text-muted me-3">GSTIN: <?= htmlspecialchars($party['gstin']) ?></span>
        <?php endif; ?>
        <span class="small text-muted">Period: <?= date('d M Y', strtotime($fromDate)) ?> – <?= date('d M Y', strtotime($toDate)) ?></span>
    </div>
</div>

<!-- KPI Row -->
<div class="row g-3 mb-3">
    <div class="col-md-3">
        <div class="summary-card blue">
            <div class="label">Opening Balance</div>
            <div class="value" style="font-size:16px"><?= Currency::format(abs($openBal), $companyId) ?></div>
            <div class="text-muted small"><?= $openBal >= 0 ? 'Dr (Receivable)' : 'Cr (Payable)' ?></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="summary-card green">
            <div class="label">Total Debit (Period)</div>
            <div class="value" style="font-size:16px"><?= Currency::format($totDr, $companyId) ?></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="summary-card red">
            <div class="label">Total Credit (Period)</div>
            <div class="value" style="font-size:16px"><?= Currency::format($totCr, $companyId) ?></div>
        </div>
    </div>
    <div class="col-md-3">
        <?php $closing = $openBal + $totDr - $totCr; ?>
        <div class="summary-card <?= $closing >= 0 ? 'green' : 'red' ?>">
            <div class="label">Closing Balance</div>
            <div class="value" style="font-size:16px"><?= Currency::format(abs($closing), $companyId) ?></div>
            <div class="text-muted small"><?= $closing >= 0 ? 'Dr' : 'Cr' ?></div>
        </div>
    </div>
</div>

<!-- Journal Entries Ledger -->
<?php if (!empty($entries)): ?>
<div class="card mb-3">
    <div class="card-header"><strong>Voucher-wise Transactions</strong></div>
    <div class="table-responsive">
        <table class="stmt-table">
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Voucher No</th>
                    <th>Type</th>
                    <th>Reference</th>
                    <th>Narration</th>
                    <th class="text-end">Debit (Dr)</th>
                    <th class="text-end">Credit (Cr)</th>
                    <th class="text-end">Balance</th>
                </tr>
            </thead>
            <tbody>
                <tr class="table-secondary">
                    <td colspan="7" class="text-end fw-semibold small">Opening Balance</td>
                    <td class="text-end fw-semibold"><?= Currency::format(abs($openBal), $companyId) ?> <?= $openBal>=0?'Dr':'Cr' ?></td>
                </tr>
                <?php $runBal = $openBal; ?>
                <?php foreach ($entries as $e): ?>
                <?php
                    $runBal += (float)$e['total_debit'] - (float)$e['total_credit'];
                ?>
                <tr>
                    <td class="small"><?= date('d M Y', strtotime($e['entry_date'])) ?></td>
                    <td>
                        <a href="<?= BASE_URL ?>modules/journal/view.php?id=<?= $e['id'] ?>"
                           class="text-decoration-none fw-semibold small"><?= htmlspecialchars($e['voucher_no']) ?></a>
                    </td>
                    <td><span class="badge bg-info text-dark small"><?= $e['voucher_type'] ?></span></td>
                    <td class="small text-muted"><?= htmlspecialchars($e['reference'] ?? '') ?></td>
                    <td class="small text-muted" style="max-width:200px"><?= htmlspecialchars(substr($e['narration'] ?? '', 0, 50)) ?></td>
                    <td class="text-end dr"><?= (float)$e['total_debit'] > 0 ? Currency::format((float)$e['total_debit'], $companyId) : '' ?></td>
                    <td class="text-end cr"><?= (float)$e['total_credit'] > 0 ? Currency::format((float)$e['total_credit'], $companyId) : '' ?></td>
                    <td class="text-end fw-semibold <?= $runBal < 0 ? 'text-danger' : '' ?>"><?= Currency::format(abs($runBal), $companyId) ?> <?= $runBal>=0?'Dr':'Cr' ?></td>
                </tr>
                <?php endforeach; ?>
                <tr class="table-dark">
                    <td colspan="5" class="text-end fw-bold">Closing Balance:</td>
                    <td class="text-end fw-bold"><?= Currency::format($totDr, $companyId) ?></td>
                    <td class="text-end fw-bold"><?= Currency::format($totCr, $companyId) ?></td>
                    <td class="text-end fw-bold"><?= Currency::format(abs($closing), $companyId) ?> <?= $closing>=0?'Dr':'Cr' ?></td>
                </tr>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<!-- Invoice-wise Summary -->
<?php if (!empty($invoices)): ?>
<div class="card">
    <div class="card-header"><strong>Invoice-wise Summary</strong></div>
    <div class="table-responsive">
        <table class="stmt-table">
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Invoice No</th>
                    <th>Type</th>
                    <th>Due Date</th>
                    <th class="text-end">Amount</th>
                    <th class="text-end">Paid</th>
                    <th class="text-end">Balance Due</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($invoices as $inv): ?>
                <?php
                    $isOverdue = $inv['due_date'] && strtotime($inv['due_date']) < time() && (float)$inv['balance_due'] > 0;
                    $sc = ['paid'=>'success','partial'=>'warning text-dark','confirmed'=>'info','cancelled'=>'secondary'][$inv['status']] ?? 'secondary';
                ?>
                <tr class="<?= $isOverdue ? 'table-warning' : '' ?>">
                    <td class="small"><?= date('d M Y', strtotime($inv['invoice_date'])) ?></td>
                    <td>
                        <a href="<?= BASE_URL ?>modules/sales/invoices/view.php?id=<?= $inv['id'] ?>"
                           class="fw-semibold text-decoration-none small">
                            <?= htmlspecialchars($inv['voucher_no']) ?>
                        </a>
                    </td>
                    <td><span class="badge bg-secondary small"><?= ucfirst($inv['invoice_type']) ?></span></td>
                    <td class="small <?= $isOverdue ? 'text-danger fw-bold' : '' ?>">
                        <?= $inv['due_date'] ? date('d M Y', strtotime($inv['due_date'])) : '—' ?>
                        <?php if ($isOverdue): ?><span class="badge bg-danger ms-1" style="font-size:9px">OVERDUE</span><?php endif; ?>
                    </td>
                    <td class="text-end"><?= Currency::format((float)$inv['grand_total'], $companyId) ?></td>
                    <td class="text-end text-success"><?= Currency::format((float)$inv['paid_amount'], $companyId) ?></td>
                    <td class="text-end fw-bold <?= (float)$inv['balance_due'] > 0 ? 'text-danger' : 'text-success' ?>">
                        <?= Currency::format((float)$inv['balance_due'], $companyId) ?>
                    </td>
                    <td><span class="badge bg-<?= $sc ?>"><?= ucfirst($inv['status']) ?></span></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
            <tfoot>
                <tr class="table-dark">
                    <td colspan="4" class="text-end fw-bold">Total:</td>
                    <td class="text-end fw-bold"><?= Currency::format(array_sum(array_column($invoices,'grand_total')), $companyId) ?></td>
                    <td class="text-end fw-bold"><?= Currency::format(array_sum(array_column($invoices,'paid_amount')), $companyId) ?></td>
                    <td class="text-end fw-bold text-danger"><?= Currency::format(array_sum(array_column($invoices,'balance_due')), $companyId) ?></td>
                    <td></td>
                </tr>
            </tfoot>
        </table>
    </div>
</div>
<?php endif; ?>

<?php if (empty($entries) && empty($invoices)): ?>
<div class="alert alert-info"><i class="fas fa-info-circle me-2"></i>No transactions found for this party in the selected period.</div>
<?php endif; ?>

<?php else: ?>
<div class="card">
    <div class="card-body text-center py-5 text-muted">
        <i class="fas fa-user-clock fa-3x mb-3"></i>
        <p>Select a party above to view their complete ledger history.</p>
    </div>
</div>
<?php endif; ?>

<?php include BASE_PATH . 'templates/footer.php'; ?>
