<?php
/**
 * modules/reports/aging.php
 * Aging Analysis — Accounts Receivable & Accounts Payable
 */
require_once '../../config/config.php';

Auth::check();
$companyId = Auth::companyId();
$pageTitle = 'Aging Analysis';

$asOfDate  = $_GET['as_of_date'] ?? date('Y-m-d');
$type      = $_GET['type']       ?? 'receivable';  // receivable | payable
$buckets   = [0, 30, 60, 90, 120]; // days — 0-30, 31-60, 61-90, 91-120, 120+
$company   = Company::getCurrent();

/* ── Identify AR/AP accounts ─────────────────────────────── */
// For AR: debit-normal accounts that track customer balances
// For AP: credit-normal accounts that track supplier balances
// Simplified: we look at all party ledger accounts with outstanding balances
// In full system this comes from Invoices. Here we use ledger balances.

$accountTypeCode = $type === 'receivable' ? 'ASSET' : 'LIABILITY';

// Get party accounts (accounts linked to parties via chart_of_accounts)
// For simplicity: all non-group accounts with activity, group by them
$partiesData = Database::fetchAll(
    'SELECT
        c.id AS account_id,
        c.code,
        c.name,
        c.opening_balance,
        c.ob_type,
        je.entry_date,
        jl.dr_amount,
        jl.cr_amount,
        je.voucher_no,
        je.voucher_type,
        je.id AS je_id
     FROM chart_of_accounts c
     JOIN account_types at ON at.id = c.account_type_id
     LEFT JOIN journal_lines jl ON jl.account_id = c.id
     LEFT JOIN journal_entries je ON je.id = jl.journal_entry_id
          AND je.company_id = c.company_id
          AND je.status = "posted"
          AND je.entry_date <= ?
     WHERE c.company_id = ?
       AND at.code = ?
       AND c.is_group = 0
       AND c.is_active = 1
       AND c.is_bank = 0
       AND c.is_cash = 0
     ORDER BY c.code, je.entry_date',
    [$asOfDate, $companyId, $accountTypeCode]
);

// Group by account and bucket outstanding amounts
$accounts = [];
foreach ($partiesData as $row) {
    $aid = $row['account_id'];
    if (!isset($accounts[$aid])) {
        $ob = (float)$row['opening_balance'];
        $accounts[$aid] = [
            'code'    => $row['code'],
            'name'    => $row['name'],
            'ob'      => $row['ob_type']==='debit' ? $ob : -$ob,
            'txns'    => [],
            'balance' => $row['ob_type']==='debit' ? $ob : -$ob,
            'buckets' => array_fill(0, count($buckets)+1, 0),
        ];
    }
    if ($row['je_id']) {
        $dr = (float)$row['dr_amount'];
        $cr = (float)$row['cr_amount'];
        $accounts[$aid]['balance'] += $dr - $cr;
        $accounts[$aid]['txns'][]   = [
            'date'        => $row['entry_date'],
            'voucher_no'  => $row['voucher_no'],
            'je_id'       => $row['je_id'],
            'dr'          => $dr,
            'cr'          => $cr,
            'age'         => (int)((strtotime($asOfDate) - strtotime($row['entry_date'])) / 86400),
        ];
    }
}

// Filter accounts with non-zero balance and bucket outstanding
$grandBuckets = array_fill(0, count($buckets)+1, 0);
$grandTotal   = 0;
$reportRows   = [];

foreach ($accounts as $aid => $acc) {
    if (abs($acc['balance']) < 0.01) continue;

    // Simple bucketing: put entire balance in one bucket based on oldest unpaid
    // (full FIFO ageing needs invoice-level data — simplified here)
    $oldestAge = 0;
    if (!empty($acc['txns'])) {
        $oldestAge = max(array_column($acc['txns'], 'age'));
    }

    $bucketIdx = count($buckets); // default: last bucket (120+)
    for ($i = 0; $i < count($buckets)-1; $i++) {
        if ($oldestAge <= $buckets[$i+1]) {
            $bucketIdx = $i;
            break;
        }
    }

    $rowBuckets = array_fill(0, count($buckets)+1, 0);
    $rowBuckets[$bucketIdx] = $acc['balance'];
    $grandBuckets[$bucketIdx] += $acc['balance'];
    $grandTotal += $acc['balance'];

    $reportRows[] = [
        'code'        => $acc['code'],
        'name'        => $acc['name'],
        'balance'     => $acc['balance'],
        'oldest_age'  => $oldestAge,
        'buckets'     => $rowBuckets,
        'txn_count'   => count($acc['txns']),
    ];
}

usort($reportRows, fn($a,$b) => $b['balance'] <=> $a['balance']);

include '../../templates/header.php';
?>

<div class="page-header no-print">
    <h1>
        <i class="fas fa-clock me-2 text-warning"></i>
        Aging Analysis —
        <?= $type === 'receivable' ? 'Accounts Receivable' : 'Accounts Payable' ?>
    </h1>
    <div class="d-flex gap-2">
        <button onclick="window.print()" class="btn btn-outline-secondary btn-sm">
            <i class="fas fa-print"></i> Print
        </button>
    </div>
</div>

<!-- Filters -->
<div class="card mb-3 no-print">
    <div class="card-body py-2">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-md-3">
                <label class="form-label small mb-1">Analysis Type</label>
                <select name="type" class="form-select form-select-sm">
                    <option value="receivable" <?= $type==='receivable'?'selected':'' ?>>
                        Accounts Receivable (AR)
                    </option>
                    <option value="payable" <?= $type==='payable'?'selected':'' ?>>
                        Accounts Payable (AP)
                    </option>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small mb-1">As of Date</label>
                <input type="date" name="as_of_date" class="form-control form-control-sm"
                       value="<?= $asOfDate ?>">
            </div>
            <div class="col-auto">
                <button class="btn btn-primary btn-sm">Show</button>
            </div>
        </form>
    </div>
</div>

<!-- Print Header -->
<div class="print-only" style="display:none;text-align:center;margin-bottom:16px">
    <h4><?= htmlspecialchars($company['name'] ?? '') ?></h4>
    <h5>Aging Analysis — <?= $type === 'receivable' ? 'Accounts Receivable' : 'Accounts Payable' ?></h5>
    <p style="font-size:12px;margin:0">As at <?= date('d F Y', strtotime($asOfDate)) ?></p>
</div>

<!-- Bucket Summary -->
<?php
$bucketLabels = ['0-30 days', '31-60 days', '61-90 days', '91-120 days', 'Over 120 days'];
$bucketColors = ['success', 'info', 'warning', 'danger', 'dark'];
?>
<div class="row g-3 mb-3 no-print">
    <?php foreach ($bucketLabels as $i => $label): ?>
    <div class="col">
        <div class="card text-center border-<?= $bucketColors[$i] ?>">
            <div class="card-body py-2">
                <div class="text-<?= $bucketColors[$i] ?> small fw-bold"><?= $label ?></div>
                <div class="fw-bold mt-1">
                    <?= Currency::format($grandBuckets[$i] ?? 0, $companyId) ?>
                </div>
            </div>
        </div>
    </div>
    <?php endforeach; ?>
</div>

<!-- Aging Table -->
<div class="card">
    <div class="card-header d-flex justify-content-between">
        <strong>Aging Schedule — <?= date('d M Y', strtotime($asOfDate)) ?></strong>
        <span class="badge bg-primary"><?= count($reportRows) ?> accounts</span>
    </div>
    <div class="table-responsive">
        <table class="stmt-table">
            <thead>
                <tr>
                    <th>Code</th>
                    <th>Account / Party</th>
                    <th class="text-center">Oldest (days)</th>
                    <?php foreach ($bucketLabels as $label): ?>
                    <th class="text-end"><?= $label ?></th>
                    <?php endforeach; ?>
                    <th class="text-end">Total Outstanding</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($reportRows)): ?>
                <tr>
                    <td colspan="<?= count($bucketLabels)+4 ?>" class="text-center text-muted py-4">
                        No outstanding balances as of <?= date('d M Y',strtotime($asOfDate)) ?>.
                    </td>
                </tr>
                <?php else: ?>
                <?php foreach ($reportRows as $row): ?>
                <tr>
                    <td><code class="small"><?= htmlspecialchars($row['code']) ?></code></td>
                    <td><?= htmlspecialchars($row['name']) ?></td>
                    <td class="text-center">
                        <?php
                        $age = $row['oldest_age'];
                        $cls = $age > 120 ? 'danger' : ($age > 90 ? 'danger' : ($age > 60 ? 'warning' : ($age > 30 ? 'info' : 'success')));
                        ?>
                        <span class="badge bg-<?= $cls ?>"><?= $age ?></span>
                    </td>
                    <?php foreach ($row['buckets'] as $bIdx => $bAmt): ?>
                    <td class="text-end <?= $bAmt > 0 ? 'fw-semibold' : 'text-muted' ?>">
                        <?= $bAmt > 0 ? Currency::format($bAmt, $companyId) : '—' ?>
                    </td>
                    <?php endforeach; ?>
                    <td class="text-end fw-bold <?= $row['balance'] >= 0 ? 'dr' : 'cr' ?>">
                        <?= Currency::format(abs($row['balance']), $companyId) ?>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
            <tfoot>
                <tr style="background:#1E293B;color:#fff">
                    <td colspan="3" class="fw-bold" style="padding:10px 14px">TOTAL</td>
                    <?php foreach ($grandBuckets as $bAmt): ?>
                    <td class="text-end fw-bold" style="padding:10px 14px">
                        <?= $bAmt > 0 ? Currency::format($bAmt, $companyId) : '—' ?>
                    </td>
                    <?php endforeach; ?>
                    <td class="text-end fw-bold" style="padding:10px 14px">
                        <?= Currency::format(abs($grandTotal), $companyId) ?>
                    </td>
                </tr>
            </tfoot>
        </table>
    </div>
</div>

<style>
@media print {
    .print-only { display:block!important; }
    .stmt-table th { background:#333!important; -webkit-print-color-adjust:exact; }
}
</style>
<?php include '../../templates/footer.php'; ?>
