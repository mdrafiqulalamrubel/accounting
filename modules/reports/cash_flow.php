<?php
/**
 * modules/reports/cash_flow.php
 * Cash Flow Statement — Indirect Method
 * Operating + Investing + Financing Activities
 */
require_once '../../config/config.php';

Auth::check();
$companyId = Auth::companyId();
$pageTitle = 'Cash Flow Statement';

$fromDate = $_GET['from_date'] ?? date('Y-m-01');
$toDate   = $_GET['to_date']   ?? date('Y-m-t');
$company  = Company::getCurrent();

/* ── Helper: sum dr-cr for account types in period ────────── */
function getTypeNet(int $companyId, array $typeCodes, string $from, string $to): float
{
    $placeholders = implode(',', array_fill(0, count($typeCodes), '?'));
    $params = array_merge($typeCodes, [$companyId, $from, $to]);
    $row = Database::fetchOne(
        "SELECT COALESCE(SUM(jl.dr_amount),0) AS dr,
                COALESCE(SUM(jl.cr_amount),0) AS cr
         FROM journal_lines jl
         JOIN journal_entries je ON je.id = jl.journal_entry_id
         JOIN chart_of_accounts c ON c.id = jl.account_id
         JOIN account_types at ON at.id = c.account_type_id
         WHERE at.code IN ($placeholders)
           AND je.company_id = ?
           AND je.status     = 'posted'
           AND je.entry_date BETWEEN ? AND ?",
        $params
    );
    return (float)$row['dr'] - (float)$row['cr'];
}

function getAccountNet(int $companyId, string $isField, string $from, string $to): float
{
    $row = Database::fetchOne(
        "SELECT COALESCE(SUM(jl.dr_amount),0) AS dr,
                COALESCE(SUM(jl.cr_amount),0) AS cr
         FROM journal_lines jl
         JOIN journal_entries je ON je.id = jl.journal_entry_id
         JOIN chart_of_accounts c ON c.id = jl.account_id
         WHERE c.$isField = 1
           AND je.company_id = ?
           AND je.status = 'posted'
           AND je.entry_date BETWEEN ? AND ?",
        [$companyId, $from, $to]
    );
    return (float)$row['dr'] - (float)$row['cr'];
}

/* ── A: Operating Activities (Indirect Method) ───────────── */
// Start with Net Profit
$incomeNet  = -getTypeNet($companyId, ['INCOME'],           $fromDate, $toDate); // income = cr>dr
$cogsNet    =  getTypeNet($companyId, ['COGS'],             $fromDate, $toDate); // expense = dr>cr
$expenseNet =  getTypeNet($companyId, ['EXPENSE'],          $fromDate, $toDate);
$netProfit  = $incomeNet - $cogsNet - $expenseNet;

// Adjustments: depreciation (non-cash — look for accounts named "depreciation")
$depAccounts = Database::fetchAll(
    "SELECT id FROM chart_of_accounts
     WHERE company_id=? AND is_active=1 AND is_group=0
       AND LOWER(name) LIKE '%depreciation%'",
    [$companyId]
);
$depreciation = 0;
foreach ($depAccounts as $da) {
    $r = Database::fetchOne(
        'SELECT COALESCE(SUM(jl.dr_amount),0) AS dr,
                COALESCE(SUM(jl.cr_amount),0) AS cr
         FROM journal_lines jl
         JOIN journal_entries je ON je.id=jl.journal_entry_id
         WHERE jl.account_id=? AND je.company_id=? AND je.status="posted"
           AND je.entry_date BETWEEN ? AND ?',
        [$da['id'], $companyId, $fromDate, $toDate]
    );
    $depreciation += (float)$r['dr'] - (float)$r['cr'];
}

// Changes in working capital
$arChange = getTypeNet($companyId, ['ASSET'],     $fromDate, $toDate); // increase in AR = cash out
$apChange = -getTypeNet($companyId, ['LIABILITY'],$fromDate, $toDate); // increase in AP = cash in

$operatingCF = $netProfit + $depreciation - $arChange + $apChange;

/* ── B: Investing Activities ─────────────────────────────── */
// Purchases of fixed assets (credit to bank/cash, debit to fixed asset accounts)
$fixedAssetAccounts = Database::fetchAll(
    "SELECT id FROM chart_of_accounts
     WHERE company_id=? AND is_active=1 AND is_group=0 AND sort_order BETWEEN 20 AND 29",
    [$companyId]
);
$capEx = 0;
foreach ($fixedAssetAccounts as $fa) {
    $r = Database::fetchOne(
        'SELECT COALESCE(SUM(jl.dr_amount),0) AS dr,
                COALESCE(SUM(jl.cr_amount),0) AS cr
         FROM journal_lines jl
         JOIN journal_entries je ON je.id=jl.journal_entry_id
         WHERE jl.account_id=? AND je.company_id=? AND je.status="posted"
           AND je.entry_date BETWEEN ? AND ?',
        [$fa['id'], $companyId, $fromDate, $toDate]
    );
    $capEx += (float)$r['dr'] - (float)$r['cr'];
}
$investingCF = -$capEx;

/* ── C: Financing Activities ─────────────────────────────── */
$equityChange  = -getTypeNet($companyId, ['EQUITY'], $fromDate, $toDate);
$loanChange    = -getTypeNet($companyId, ['LIABILITY'],$fromDate, $toDate) - $apChange;
$financingCF   = $equityChange + $loanChange;

/* ── Net Change in Cash ─────────────────────────────────── */
$netCashChange = $operatingCF + $investingCF + $financingCF;

// Opening cash balance
$openingCash  = getAccountNet($companyId, 'is_cash', '1900-01-01', date('Y-m-d', strtotime($fromDate)-86400));
$openingBank  = getAccountNet($companyId, 'is_bank', '1900-01-01', date('Y-m-d', strtotime($fromDate)-86400));
$openingTotal = $openingCash + $openingBank;

// Closing cash balance
$closingCash  = $openingCash + getAccountNet($companyId, 'is_cash', $fromDate, $toDate);
$closingBank  = $openingBank + getAccountNet($companyId, 'is_bank', $fromDate, $toDate);
$closingTotal = $closingCash + $closingBank;

include '../../templates/header.php';
?>

<div class="page-header no-print">
    <h1><i class="fas fa-water me-2 text-info"></i>Cash Flow Statement</h1>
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
            <div class="col-md-2">
                <label class="form-label small mb-1">From</label>
                <input type="date" name="from_date" class="form-control form-control-sm"
                       value="<?= $fromDate ?>">
            </div>
            <div class="col-md-2">
                <label class="form-label small mb-1">To</label>
                <input type="date" name="to_date" class="form-control form-control-sm"
                       value="<?= $toDate ?>">
            </div>
            <div class="col-auto">
                <button class="btn btn-primary btn-sm">Show</button>
            </div>
        </form>
    </div>
</div>

<!-- Summary Cards -->
<div class="row g-3 mb-4 no-print">
    <div class="col-md-3">
        <div class="summary-card <?= $operatingCF>=0?'green':'red' ?>">
            <div class="label">Operating Activities</div>
            <div class="value" style="font-size:18px">
                <?= ($operatingCF<0?'(':'').Currency::format(abs($operatingCF),$companyId).($operatingCF<0?')':'') ?>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="summary-card <?= $investingCF>=0?'green':'red' ?>">
            <div class="label">Investing Activities</div>
            <div class="value" style="font-size:18px">
                <?= ($investingCF<0?'(':'').Currency::format(abs($investingCF),$companyId).($investingCF<0?')':'') ?>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="summary-card <?= $financingCF>=0?'green':'red' ?>">
            <div class="label">Financing Activities</div>
            <div class="value" style="font-size:18px">
                <?= ($financingCF<0?'(':'').Currency::format(abs($financingCF),$companyId).($financingCF<0?')':'') ?>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="summary-card <?= $netCashChange>=0?'blue':'red' ?>">
            <div class="label">Net Cash Change</div>
            <div class="value" style="font-size:18px">
                <?= ($netCashChange<0?'(':'').Currency::format(abs($netCashChange),$companyId).($netCashChange<0?')':'') ?>
            </div>
        </div>
    </div>
</div>

<!-- Print Header -->
<div class="print-only" style="display:none;text-align:center;margin-bottom:16px">
    <h4><?= htmlspecialchars($company['name'] ?? '') ?></h4>
    <h5>Cash Flow Statement (Indirect Method)</h5>
    <p style="font-size:12px">
        For the period: <?= date('d F Y',strtotime($fromDate)) ?> to <?= date('d F Y',strtotime($toDate)) ?>
    </p>
</div>

<!-- Statement Table -->
<div class="card">
    <div class="card-header" style="background:#1E293B;color:#fff">
        <strong>Cash Flow Statement — Indirect Method</strong>
        <span class="float-end small opacity-75">
            <?= date('d M Y',strtotime($fromDate)) ?> – <?= date('d M Y',strtotime($toDate)) ?>
        </span>
    </div>
    <div class="table-responsive">
        <table class="stmt-table">
            <thead>
                <tr>
                    <th>Particulars</th>
                    <th class="text-end" style="width:180px">Amount</th>
                    <th class="text-end" style="width:180px">Total</th>
                </tr>
            </thead>
            <tbody>

                <!-- A: Operating -->
                <tr style="background:#EFF6FF">
                    <td colspan="3" class="fw-bold" style="color:#1D4ED8;padding:10px 14px">
                        A. Cash Flow from Operating Activities
                    </td>
                </tr>
                <tr>
                    <td style="padding-left:30px">Net <?= $netProfit>=0?'Profit':'Loss' ?> for the period</td>
                    <td class="text-end"><?= Currency::format($netProfit,$companyId) ?></td>
                    <td></td>
                </tr>
                <tr style="background:#F8FAFC">
                    <td colspan="3" style="padding:6px 14px;font-size:12px;color:#6B7280">
                        Adjustments for non-cash items:
                    </td>
                </tr>
                <tr>
                    <td style="padding-left:30px">Add: Depreciation & Amortisation</td>
                    <td class="text-end"><?= Currency::format($depreciation,$companyId) ?></td>
                    <td></td>
                </tr>
                <tr style="background:#F8FAFC">
                    <td colspan="3" style="padding:6px 14px;font-size:12px;color:#6B7280">
                        Changes in working capital:
                    </td>
                </tr>
                <tr>
                    <td style="padding-left:30px">
                        <?= $arChange>0?'Increase':'Decrease' ?> in Accounts Receivable
                    </td>
                    <td class="text-end <?= $arChange>0?'cr':'dr' ?>">
                        <?= $arChange>0?'('.Currency::format($arChange,$companyId).')':Currency::format(abs($arChange),$companyId) ?>
                    </td>
                    <td></td>
                </tr>
                <tr>
                    <td style="padding-left:30px">
                        <?= $apChange>0?'Increase':'Decrease' ?> in Accounts Payable
                    </td>
                    <td class="text-end <?= $apChange>0?'dr':'cr' ?>">
                        <?= Currency::format(abs($apChange),$companyId) ?>
                    </td>
                    <td></td>
                </tr>
                <tr style="background:#DBEAFE;font-weight:600">
                    <td>Net Cash from Operating Activities</td>
                    <td></td>
                    <td class="text-end <?= $operatingCF>=0?'dr':'cr' ?>">
                        <?= $operatingCF<0?'('.Currency::format(abs($operatingCF),$companyId).')':Currency::format($operatingCF,$companyId) ?>
                    </td>
                </tr>

                <!-- B: Investing -->
                <tr style="background:#F0FDF4">
                    <td colspan="3" class="fw-bold" style="color:#166534;padding:10px 14px">
                        B. Cash Flow from Investing Activities
                    </td>
                </tr>
                <tr>
                    <td style="padding-left:30px">Purchase of Fixed Assets (Capital Expenditure)</td>
                    <td class="text-end cr">
                        <?= $capEx>0?'('.Currency::format($capEx,$companyId).')':'—' ?>
                    </td>
                    <td></td>
                </tr>
                <tr style="background:#DCFCE7;font-weight:600">
                    <td>Net Cash from Investing Activities</td>
                    <td></td>
                    <td class="text-end <?= $investingCF>=0?'dr':'cr' ?>">
                        <?= $investingCF<0?'('.Currency::format(abs($investingCF),$companyId).')':Currency::format($investingCF,$companyId) ?>
                    </td>
                </tr>

                <!-- C: Financing -->
                <tr style="background:#FFFBEB">
                    <td colspan="3" class="fw-bold" style="color:#92400E;padding:10px 14px">
                        C. Cash Flow from Financing Activities
                    </td>
                </tr>
                <tr>
                    <td style="padding-left:30px">Proceeds from Capital / Equity</td>
                    <td class="text-end"><?= Currency::format($equityChange,$companyId) ?></td>
                    <td></td>
                </tr>
                <tr>
                    <td style="padding-left:30px">Net change in Loans & Borrowings</td>
                    <td class="text-end"><?= Currency::format($loanChange,$companyId) ?></td>
                    <td></td>
                </tr>
                <tr style="background:#FEF9C3;font-weight:600">
                    <td>Net Cash from Financing Activities</td>
                    <td></td>
                    <td class="text-end <?= $financingCF>=0?'dr':'cr' ?>">
                        <?= $financingCF<0?'('.Currency::format(abs($financingCF),$companyId).')':Currency::format($financingCF,$companyId) ?>
                    </td>
                </tr>

                <!-- Summary -->
                <tr style="background:#1E293B;color:#fff">
                    <td class="fw-bold" style="padding:10px 14px">
                        Net Increase / (Decrease) in Cash & Cash Equivalents (A+B+C)
                    </td>
                    <td></td>
                    <td class="text-end fw-bold" style="padding:10px 14px;font-size:16px">
                        <?= $netCashChange<0?'('.Currency::format(abs($netCashChange),$companyId).')':Currency::format($netCashChange,$companyId) ?>
                    </td>
                </tr>
                <tr>
                    <td style="padding-left:14px">Opening Cash & Bank Balance</td>
                    <td></td>
                    <td class="text-end"><?= Currency::format($openingTotal,$companyId) ?></td>
                </tr>
                <tr style="background:#F0FDF4;font-weight:700;font-size:14px">
                    <td style="padding-left:14px">Closing Cash & Bank Balance</td>
                    <td></td>
                    <td class="text-end dr"><?= Currency::format($closingTotal,$companyId) ?></td>
                </tr>
            </tbody>
        </table>
    </div>
</div>

<div class="alert alert-info mt-3 small no-print">
    <i class="fas fa-info-circle me-2"></i>
    <strong>Note:</strong> This is a simplified cash flow using the indirect method.
    Full accuracy requires invoice-level AR/AP tracking (available in Phase 6 — Invoicing module).
    Figures shown are derived from posted journal entries.
</div>

<style>
@media print {
    .print-only { display:block!important; }
    tr[style*="background:#1E293B"] { background:#333!important; -webkit-print-color-adjust:exact; }
}
</style>
<?php include '../../templates/footer.php'; ?>
