<?php
/**
 * modules/reports/export_bs.php
 * Export Balance Sheet to CSV
 */
require_once '../../config/config.php';
Auth::check();
$companyId = Auth::companyId();
$asOfDate  = $_GET['as_of_date'] ?? date('Y-m-t');

function getBsRows(int $companyId, string $typeCode, string $asOf): array {
    return Database::fetchAll(
        'SELECT c.code, c.name, c.is_group, c.level, c.opening_balance, c.ob_type,
                COALESCE(SUM(jl.dr_amount),0) AS tx_dr,
                COALESCE(SUM(jl.cr_amount),0) AS tx_cr
         FROM chart_of_accounts c
         JOIN account_types at ON at.id = c.account_type_id
         LEFT JOIN journal_lines jl ON jl.account_id = c.id
         LEFT JOIN journal_entries je ON je.id = jl.journal_entry_id
              AND je.company_id = c.company_id AND je.status="posted" AND je.entry_date <= ?
         WHERE c.company_id = ? AND at.code = ? AND c.is_active = 1
         GROUP BY c.id ORDER BY c.sort_order, c.code',
        [$asOf, $companyId, $typeCode]
    );
}

function calcBal(array $row, string $typeCode): float {
    $ob  = (float)$row['opening_balance'];
    $obD = $row['ob_type']==='debit'  ? $ob : 0;
    $obC = $row['ob_type']==='credit' ? $ob : 0;
    $net = ($obD+(float)$row['tx_dr']) - ($obC+(float)$row['tx_cr']);
    return in_array($typeCode,['ASSET','BANK','CASH']) ? $net : -$net;
}

header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="BalanceSheet_'.$asOfDate.'.csv"');
$fp = fopen('php://output','w');
fwrite($fp,"\xEF\xBB\xBF");
fputcsv($fp,['Balance Sheet — As at '.$asOfDate]);
fputcsv($fp,[]);
fputcsv($fp,['Side','Code','Account','Balance']);

$totalAssets = 0;
fputcsv($fp,['=== ASSETS ===']);
foreach (['ASSET','BANK','CASH'] as $tc) {
    foreach (getBsRows($companyId,$tc,$asOfDate) as $r) {
        $bal = calcBal($r,$tc);
        if (!$r['is_group']) $totalAssets += $bal;
        fputcsv($fp,['Asset', $r['code'], str_repeat('  ',$r['level']-1).$r['name'],
                     number_format(abs($bal),2)]);
    }
}
fputcsv($fp,['','','Total Assets', number_format($totalAssets,2)]);
fputcsv($fp,[]);

$totalLiab = 0;
fputcsv($fp,['=== LIABILITIES ===']);
foreach (getBsRows($companyId,'LIABILITY',$asOfDate) as $r) {
    $bal = calcBal($r,'LIABILITY');
    if (!$r['is_group']) $totalLiab += $bal;
    fputcsv($fp,['Liability', $r['code'], $r['name'], number_format(abs($bal),2)]);
}
fputcsv($fp,['','','Total Liabilities', number_format($totalLiab,2)]);
fputcsv($fp,[]);

$totalEquity = 0;
fputcsv($fp,['=== EQUITY ===']);
foreach (getBsRows($companyId,'EQUITY',$asOfDate) as $r) {
    $bal = calcBal($r,'EQUITY');
    if (!$r['is_group']) $totalEquity += $bal;
    fputcsv($fp,['Equity', $r['code'], $r['name'], number_format(abs($bal),2)]);
}
fputcsv($fp,['','','Total Equity', number_format($totalEquity,2)]);
fputcsv($fp,[]);
fputcsv($fp,['','','Total Liabilities + Equity', number_format($totalLiab+$totalEquity,2)]);
fputcsv($fp,['','','Difference', number_format(abs($totalAssets-($totalLiab+$totalEquity)),2)]);
fclose($fp); exit;
