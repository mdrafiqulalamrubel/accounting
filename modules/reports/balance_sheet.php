<?php
/**
 * modules/reports/balance_sheet.php
 * Balance Sheet — Assets = Liabilities + Equity
 */
require_once '../../config/config.php';

Auth::check();
$companyId = Auth::companyId();
$pageTitle = 'Balance Sheet';

$asOfDate = $_GET['as_of_date'] ?? date('Y-m-t');
$company  = Company::getCurrent();

/* ── Helper: get accounts + balances for a type ──────────── */
function getBsSection(int $companyId, string $typeCode, string $asOf): array
{
    $rows = Database::fetchAll(
        'SELECT c.id, c.code, c.name, c.is_group, c.level, c.parent_id,
                c.opening_balance, c.ob_type,
                COALESCE(SUM(jl.dr_amount),0) AS tx_dr,
                COALESCE(SUM(jl.cr_amount),0) AS tx_cr
         FROM chart_of_accounts c
         JOIN account_types at ON at.id = c.account_type_id
         LEFT JOIN journal_lines jl ON jl.account_id = c.id
         LEFT JOIN journal_entries je ON je.id = jl.journal_entry_id
              AND je.company_id = c.company_id
              AND je.status = "posted"
              AND je.entry_date <= ?
         WHERE c.company_id = ? AND at.code = ? AND c.is_active = 1
         GROUP BY c.id
         ORDER BY c.sort_order, c.code',
        [$asOf, $companyId, $typeCode]
    );

    $items = [];
    $total = 0.0;

    foreach ($rows as $r) {
        $ob  = (float)$r['opening_balance'];
        $obD = $r['ob_type'] === 'debit'  ? $ob : 0;
        $obC = $r['ob_type'] === 'credit' ? $ob : 0;
        $dr  = $obD + (float)$r['tx_dr'];
        $cr  = $obC + (float)$r['tx_cr'];
        $net = $dr - $cr;

        // Normal balance direction
        $balance = match($typeCode) {
            'ASSET','BANK','CASH','EXPENSE','COGS' => $net,   // debit-normal → positive = Dr
            default                                 => -$net,  // credit-normal → positive = Cr
        };

        if (!$r['is_group']) $total += $balance;

        $items[] = [
            'code'     => $r['code'],
            'name'     => $r['name'],
            'is_group' => $r['is_group'],
            'level'    => $r['level'],
            'balance'  => $balance,
        ];
    }

    return ['items' => $items, 'total' => $total];
}

$assets      = getBsSection($companyId, 'ASSET',     $asOfDate);
$bankAssets  = getBsSection($companyId, 'BANK',      $asOfDate);
$cashAssets  = getBsSection($companyId, 'CASH',      $asOfDate);
$liabilities = getBsSection($companyId, 'LIABILITY', $asOfDate);
$equity      = getBsSection($companyId, 'EQUITY',    $asOfDate);

// Net Profit from P&L (up to asOfDate)
$fy = Company::getActiveFiscalYear($companyId);
$incomeTotal = 0; $expTotal = 0;
if ($fy) {
    $incRows = Database::fetchOne(
        'SELECT COALESCE(SUM(jl.cr_amount - jl.dr_amount),0) AS net
         FROM journal_lines jl
         JOIN journal_entries je ON je.id = jl.journal_entry_id
         JOIN chart_of_accounts c ON c.id = jl.account_id
         JOIN account_types at ON at.id = c.account_type_id
         WHERE je.company_id=? AND je.status="posted"
           AND at.code="INCOME" AND je.entry_date <= ?',
        [$companyId, $asOfDate]
    );
    $expRows = Database::fetchOne(
        'SELECT COALESCE(SUM(jl.dr_amount - jl.cr_amount),0) AS net
         FROM journal_lines jl
         JOIN journal_entries je ON je.id = jl.journal_entry_id
         JOIN chart_of_accounts c ON c.id = jl.account_id
         JOIN account_types at ON at.id = c.account_type_id
         WHERE je.company_id=? AND je.status="posted"
           AND at.code IN ("EXPENSE","COGS") AND je.entry_date <= ?',
        [$companyId, $asOfDate]
    );
    $incomeTotal = (float)($incRows['net'] ?? 0);
    $expTotal    = (float)($expRows['net'] ?? 0);
}
$retainedEarnings = $incomeTotal - $expTotal;

$totalAssets = $assets['total'] + $bankAssets['total'] + $cashAssets['total'];
$totalLiabEquity = $liabilities['total'] + $equity['total'] + $retainedEarnings;
$difference  = abs($totalAssets - $totalLiabEquity);

include '../../templates/header.php';
?>

<div class="page-header no-print">
    <h1><i class="fas fa-scale-balanced me-2 text-primary"></i>Balance Sheet</h1>
    <div class="d-flex gap-2">
        <button onclick="window.print()" class="btn btn-outline-secondary btn-sm">
            <i class="fas fa-print"></i> Print
        </button>
        <a href="export_bs.php?<?= http_build_query($_GET) ?>"
           class="btn btn-outline-success btn-sm">
            <i class="fas fa-file-csv"></i> CSV
        </a>
    </div>
</div>

<!-- Filters -->
<div class="card mb-3 no-print">
    <div class="card-body py-2">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-md-3">
                <label class="form-label small mb-1">As at Date</label>
                <input type="date" name="as_of_date" class="form-control form-control-sm"
                       value="<?= $asOfDate ?>">
            </div>
            <div class="col-auto">
                <button class="btn btn-primary btn-sm">Show</button>
            </div>
        </form>
    </div>
</div>

<?php if ($difference > 0.01): ?>
<div class="alert alert-danger no-print">
    <i class="fas fa-exclamation-triangle me-2"></i>
    <strong>Balance Sheet does not balance!</strong>
    Difference: <?= Currency::format($difference, $companyId) ?>.
    Check for incomplete chart of accounts or unposted entries.
</div>
<?php else: ?>
<div class="alert alert-success no-print">
    <i class="fas fa-check-circle me-2"></i>
    Balance Sheet is balanced. Total Assets = Total Liabilities + Equity
    = <strong><?= Currency::format($totalAssets, $companyId) ?></strong>
</div>
<?php endif; ?>

<!-- Print Header -->
<div class="print-only" style="display:none;text-align:center;margin-bottom:16px">
    <h4><?= htmlspecialchars($company['name'] ?? '') ?></h4>
    <h5>Balance Sheet</h5>
    <p style="font-size:12px;margin:0">As at <?= date('d F Y', strtotime($asOfDate)) ?></p>
</div>

<!-- Balance Sheet Table -->
<div class="card">
    <div class="card-header" style="background:#1E293B;color:#fff">
        <strong><i class="fas fa-file-invoice-dollar me-2"></i>Balance Sheet</strong>
        <span class="float-end small opacity-75">As at <?= date('d M Y',strtotime($asOfDate)) ?></span>
    </div>
    <div class="table-responsive">
        <div style="display:grid;grid-template-columns:1fr 1fr;border-top:1px solid #E5E7EB">

            <!-- LEFT: Assets -->
            <div style="border-right:2px solid #E5E7EB">
                <div style="background:#EFF6FF;padding:8px 14px;font-weight:700;color:#1D4ED8;font-size:13px;border-bottom:1px solid #E5E7EB">
                    ASSETS
                </div>
                <table class="stmt-table" style="margin:0">
                    <tbody>

                        <?php
                        // Combine all asset types
                        $allAssets = array_merge(
                            [['code'=>'','name'=>'Fixed Assets & Current Assets','is_group'=>1,'level'=>1,'balance'=>0]],
                            $assets['items'],
                            [['code'=>'','name'=>'Bank Accounts','is_group'=>1,'level'=>1,'balance'=>0]],
                            $bankAssets['items'],
                            [['code'=>'','name'=>'Cash Accounts','is_group'=>1,'level'=>1,'balance'=>0]],
                            $cashAssets['items']
                        );
                        foreach ($allAssets as $item):
                            if ($item['is_group'] && $item['balance'] == 0 && !$item['code']) {
                                echo '<tr style="background:#F8FAFC"><td colspan="2" style="padding:6px 14px;font-weight:700;font-size:12px;text-transform:uppercase;color:#374151">'.htmlspecialchars($item['name']).'</td></tr>';
                                continue;
                            }
                        ?>
                        <tr <?= $item['is_group'] ? 'style="background:#F8FAFC;font-weight:600"' : '' ?>>
                            <td style="padding-left:<?= 14+($item['level']-1)*16 ?>px">
                                <?php if (!$item['is_group'] && $item['code']): ?>
                                <code class="text-muted" style="font-size:11px"><?= htmlspecialchars($item['code']) ?></code>&nbsp;
                                <?php endif; ?>
                                <?= htmlspecialchars($item['name']) ?>
                            </td>
                            <td class="text-end <?= $item['balance']>=0?'dr':'cr' ?>">
                                <?= $item['balance'] != 0 ? Currency::format(abs($item['balance']), $companyId) : '' ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot>
                        <tr style="background:#1E293B;color:#fff">
                            <td class="fw-bold" style="padding:10px 14px">Total Assets</td>
                            <td class="text-end fw-bold" style="padding:10px 14px">
                                <?= Currency::format($totalAssets, $companyId) ?>
                            </td>
                        </tr>
                    </tfoot>
                </table>
            </div>

            <!-- RIGHT: Liabilities + Equity -->
            <div>
                <div style="background:#F0FDF4;padding:8px 14px;font-weight:700;color:#166534;font-size:13px;border-bottom:1px solid #E5E7EB">
                    LIABILITIES & EQUITY
                </div>
                <table class="stmt-table" style="margin:0">
                    <tbody>
                        <tr style="background:#F8FAFC">
                            <td colspan="2" style="padding:6px 14px;font-weight:700;font-size:12px;text-transform:uppercase;color:#374151">
                                Liabilities
                            </td>
                        </tr>
                        <?php foreach ($liabilities['items'] as $item): ?>
                        <tr <?= $item['is_group'] ? 'style="background:#F8FAFC;font-weight:600"' : '' ?>>
                            <td style="padding-left:<?= 14+($item['level']-1)*16 ?>px">
                                <?php if (!$item['is_group'] && $item['code']): ?>
                                <code class="text-muted" style="font-size:11px"><?= htmlspecialchars($item['code']) ?></code>&nbsp;
                                <?php endif; ?>
                                <?= htmlspecialchars($item['name']) ?>
                            </td>
                            <td class="text-end">
                                <?= $item['balance'] != 0 ? Currency::format(abs($item['balance']), $companyId) : '' ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>

                        <tr style="background:#F8FAFC">
                            <td colspan="2" style="padding:6px 14px;font-weight:700;font-size:12px;text-transform:uppercase;color:#374151">
                                Equity / Capital
                            </td>
                        </tr>
                        <?php foreach ($equity['items'] as $item): ?>
                        <tr <?= $item['is_group'] ? 'style="background:#F8FAFC;font-weight:600"' : '' ?>>
                            <td style="padding-left:<?= 14+($item['level']-1)*16 ?>px">
                                <?= htmlspecialchars($item['name']) ?>
                            </td>
                            <td class="text-end">
                                <?= $item['balance'] != 0 ? Currency::format(abs($item['balance']), $companyId) : '' ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>

                        <!-- Retained Earnings / Net Profit -->
                        <tr style="background:#FFFBEB;font-weight:600">
                            <td style="padding-left:28px">
                                Current Year <?= $retainedEarnings >= 0 ? 'Profit' : 'Loss' ?>
                                <small class="text-muted fw-normal">
                                    (up to <?= date('d M Y',strtotime($asOfDate)) ?>)
                                </small>
                            </td>
                            <td class="text-end <?= $retainedEarnings>=0?'dr':'cr' ?>">
                                <?= Currency::format(abs($retainedEarnings), $companyId) ?>
                            </td>
                        </tr>
                    </tbody>
                    <tfoot>
                        <tr style="background:#1E293B;color:#fff">
                            <td class="fw-bold" style="padding:10px 14px">Total Liabilities & Equity</td>
                            <td class="text-end fw-bold" style="padding:10px 14px">
                                <?= Currency::format($totalLiabEquity, $companyId) ?>
                            </td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Balance Check Footer -->
<div class="row g-3 mt-3 no-print">
    <div class="col-md-4">
        <div class="summary-card blue">
            <div class="label">Total Assets</div>
            <div class="value"><?= Currency::format($totalAssets, $companyId) ?></div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="summary-card">
            <div class="label">Total Liabilities + Equity</div>
            <div class="value"><?= Currency::format($totalLiabEquity, $companyId) ?></div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="summary-card <?= $difference < 0.01 ? 'green' : 'red' ?>">
            <div class="label">Difference (must be 0)</div>
            <div class="value"><?= Currency::format($difference, $companyId) ?></div>
        </div>
    </div>
</div>

<style>
@media print {
    .print-only { display:block!important; }
    div[style*="background:#1E293B"] { background:#333!important; -webkit-print-color-adjust:exact; }
    div[style*="background:#EFF6FF"] { background:#E0EAFF!important; -webkit-print-color-adjust:exact; }
    div[style*="background:#F0FDF4"] { background:#E0F8EE!important; -webkit-print-color-adjust:exact; }
}
</style>
<?php include '../../templates/footer.php'; ?>
