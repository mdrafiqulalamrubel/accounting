<?php
/**
 * modules/reports/export_pnl.php
 * Export Profit & Loss to CSV
 */
require_once '../../config/config.php';
Auth::check();
$companyId = Auth::companyId();
$fromDate  = $_GET['from_date'] ?? date('Y-m-01');
$toDate    = $_GET['to_date']   ?? date('Y-m-t');

function getPnlRows(int $companyId, string $typeCode, string $from, string $to): array {
    return Database::fetchAll(
        'SELECT c.code, c.name, c.level,
                COALESCE(SUM(jl.dr_amount),0) AS dr,
                COALESCE(SUM(jl.cr_amount),0) AS cr
         FROM chart_of_accounts c
         JOIN account_types at ON at.id = c.account_type_id
         LEFT JOIN journal_lines jl ON jl.account_id = c.id
         LEFT JOIN journal_entries je ON je.id = jl.journal_entry_id
              AND je.company_id = c.company_id AND je.status="posted"
              AND je.entry_date BETWEEN ? AND ?
         WHERE c.company_id = ? AND at.code = ? AND c.is_group = 0 AND c.is_active = 1
         GROUP BY c.id ORDER BY c.sort_order, c.code',
        [$from, $to, $companyId, $typeCode]
    );
}

$income   = getPnlRows($companyId,'INCOME',  $fromDate, $toDate);
$cogs     = getPnlRows($companyId,'COGS',    $fromDate, $toDate);
$expenses = getPnlRows($companyId,'EXPENSE', $fromDate, $toDate);

header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="PnL_'.$fromDate.'_to_'.$toDate.'.csv"');
$fp = fopen('php://output','w');
fwrite($fp,"\xEF\xBB\xBF");
fputcsv($fp,['Profit & Loss Account']);
fputcsv($fp,['Period:', $fromDate.' to '.$toDate]);
fputcsv($fp,[]);
fputcsv($fp,['Section','Code','Account','Amount']);

$totIncome = $totCogs = $totExp = 0;
fputcsv($fp,['=== INCOME ===']);
foreach ($income as $r) {
    $amt = (float)$r['cr'] - (float)$r['dr'];
    fputcsv($fp,['Income', $r['code'], $r['name'], number_format($amt,2)]);
    $totIncome += $amt;
}
fputcsv($fp,['','','Total Income', number_format($totIncome,2)]);
fputcsv($fp,[]);

fputcsv($fp,['=== COST OF GOODS SOLD ===']);
foreach ($cogs as $r) {
    $amt = (float)$r['dr'] - (float)$r['cr'];
    fputcsv($fp,['COGS', $r['code'], $r['name'], number_format($amt,2)]);
    $totCogs += $amt;
}
fputcsv($fp,['','','Total COGS', number_format($totCogs,2)]);
fputcsv($fp,['','','Gross Profit', number_format($totIncome - $totCogs,2)]);
fputcsv($fp,[]);

fputcsv($fp,['=== EXPENSES ===']);
foreach ($expenses as $r) {
    $amt = (float)$r['dr'] - (float)$r['cr'];
    fputcsv($fp,['Expense', $r['code'], $r['name'], number_format($amt,2)]);
    $totExp += $amt;
}
fputcsv($fp,['','','Total Expenses', number_format($totExp,2)]);
fputcsv($fp,[]);
fputcsv($fp,['','','NET PROFIT / (LOSS)', number_format($totIncome - $totCogs - $totExp,2)]);
fclose($fp); exit;
