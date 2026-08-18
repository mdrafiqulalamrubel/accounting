<?php
/**
 * modules/reports/export_trial.php
 * Export Trial Balance to CSV
 */
require_once '../../config/config.php';
Auth::check();
$companyId = Auth::companyId();
$asOfDate  = $_GET['as_of_date'] ?? date('Y-m-t');
$showZero  = (int)($_GET['show_zero'] ?? 0);

$accounts = Database::fetchAll(
    'SELECT c.id, c.code, c.name, c.is_group, c.level,
            c.opening_balance, c.ob_type,
            at.name AS type_name, at.sort_order AS type_sort
     FROM chart_of_accounts c
     JOIN account_types at ON at.id = c.account_type_id
     WHERE c.company_id = ? AND c.is_active = 1
     ORDER BY at.sort_order, c.sort_order, c.code',
    [$companyId]
);
$postedTotals = Database::fetchAll(
    'SELECT jl.account_id,
            COALESCE(SUM(jl.dr_amount),0) AS dr,
            COALESCE(SUM(jl.cr_amount),0) AS cr
     FROM journal_lines jl
     JOIN journal_entries je ON je.id = jl.journal_entry_id
     WHERE je.company_id = ? AND je.status = "posted" AND je.entry_date <= ?
     GROUP BY jl.account_id',
    [$companyId, $asOfDate]
);
$totalsMap = [];
foreach ($postedTotals as $t) $totalsMap[$t['account_id']] = $t;

header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="TrialBalance_'.$asOfDate.'.csv"');
$fp = fopen('php://output','w');
fwrite($fp,"\xEF\xBB\xBF");
fputcsv($fp,['Trial Balance — As at '.$asOfDate]);
fputcsv($fp,[]);
fputcsv($fp,['Code','Account Name','Type','Level','Total Debit','Total Credit','Balance Dr','Balance Cr']);

$grandDr = $grandCr = 0;
foreach ($accounts as $acc) {
    $ob   = (float)$acc['opening_balance'];
    $obDr = $acc['ob_type']==='debit'  ? $ob : 0;
    $obCr = $acc['ob_type']==='credit' ? $ob : 0;
    $txDr = (float)($totalsMap[$acc['id']]['dr'] ?? 0);
    $txCr = (float)($totalsMap[$acc['id']]['cr'] ?? 0);
    $totD = $obDr + $txDr;
    $totC = $obCr + $txCr;
    $net  = $totD - $totC;
    $bDr  = $net > 0 ? $net : 0;
    $bCr  = $net < 0 ? abs($net) : 0;
    if (!$showZero && $totD == 0 && $totC == 0) continue;
    if (!$acc['is_group']) { $grandDr += $bDr; $grandCr += $bCr; }
    fputcsv($fp,[
        $acc['code'], $acc['name'], $acc['type_name'], $acc['level'],
        $totD > 0 ? number_format($totD,2) : '',
        $totC > 0 ? number_format($totC,2) : '',
        $bDr  > 0 ? number_format($bDr, 2) : '',
        $bCr  > 0 ? number_format($bCr, 2) : '',
    ]);
}
fputcsv($fp,[]);
fputcsv($fp,['','GRAND TOTAL','','',
    number_format($grandDr,2), number_format($grandCr,2),
    number_format($grandDr,2), number_format($grandCr,2)]);
fclose($fp); exit;
