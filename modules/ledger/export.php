<?php
/**
 * modules/ledger/export.php
 * Export Ledger Book to CSV
 */
require_once '../../config/config.php';
require_once 'LedgerBook.php';

Auth::check();
$companyId = Auth::companyId();
$fromDate  = $_GET['from_date']  ?? date('Y-m-01');
$toDate    = $_GET['to_date']    ?? date('Y-m-t');
$accountId = (int)($_GET['account_id'] ?? 0);

if (!$accountId) { header('Location: index.php'); exit; }

$statement = LedgerBook::buildStatement($accountId, $companyId, $fromDate, $toDate);
$accName   = $statement['account']['code'].' '.$statement['account']['name'];

header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="Ledger_'.preg_replace('/[^A-Za-z0-9_-]/', '_', $accName).'_'.$fromDate.'_to_'.$toDate.'.csv"');

$fp = fopen('php://output', 'w');
fwrite($fp, "\xEF\xBB\xBF");

fputcsv($fp, ['Ledger: '.$accName]);
fputcsv($fp, ['Type:', $statement['account']['type_name']]);
fputcsv($fp, ['Period:', $fromDate.' to '.$toDate]);
fputcsv($fp, []);
fputcsv($fp, ['Date','Voucher No','Type','Particulars','Debit','Credit','Balance','Side']);

fputcsv($fp, [
    $fromDate,'','','Opening Balance b/d',
    $statement['opening']['side']==='Dr' ? number_format($statement['opening']['amount'],2) : '',
    $statement['opening']['side']==='Cr' ? number_format($statement['opening']['amount'],2) : '',
    number_format($statement['opening']['amount'],2),
    $statement['opening']['side'],
]);

foreach ($statement['rows'] as $row) {
    fputcsv($fp, [
        $row['date'], $row['voucher_no'], $row['voucher_type'],
        $row['particulars'],
        $row['dr_amount']>0 ? number_format($row['dr_amount'],2) : '',
        $row['cr_amount']>0 ? number_format($row['cr_amount'],2) : '',
        number_format($row['balance'],2),
        $row['balance_side'],
    ]);
}

fputcsv($fp, []);
fputcsv($fp, ['','','','Period Total',
    number_format($statement['total_dr'],2),
    number_format($statement['total_cr'],2),'','']);
fputcsv($fp, ['','','','Closing Balance c/d','','',
    number_format($statement['closing']['amount'],2),
    $statement['closing']['side']]);

fclose($fp);
exit;
