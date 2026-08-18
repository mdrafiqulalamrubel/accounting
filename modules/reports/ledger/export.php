<?php
require_once '../../../config/config.php';
require_once '../../../core/Database.php';
require_once '../../../core/Auth.php';
require_once '../../../core/Currency.php';
require_once '../../../core/Company.php';
require_once '../Report.php';

Auth::check();
$companyId = Auth::companyId();

$accountId = (int)($_GET['id'] ?? 0);
if (!$accountId) exit('Invalid account.');

$fromDate = $_GET['from_date'] ?? date('Y-m-01');
$toDate   = $_GET['to_date']   ?? date('Y-m-t');
$branchId = !empty($_GET['branch_id']) ? (int)$_GET['branch_id'] : null;

$ledger = Report::getLedger($companyId, $accountId, $fromDate, $toDate, $branchId);
if (empty($ledger)) exit('No data.');

$account  = $ledger['account'];
$filename = 'ledger_' . preg_replace('/[^a-z0-9]+/i', '_', $account['code'])
          . '_' . $fromDate . '_to_' . $toDate . '.csv';

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');

$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF");

fputcsv($out, ['General Ledger']);
fputcsv($out, ['Account:', $account['code'] . ' — ' . $account['name']]);
fputcsv($out, ['Type:', $account['type_name']]);
fputcsv($out, ['Period:', $fromDate . ' to ' . $toDate]);
fputcsv($out, []);
fputcsv($out, ['Date','Voucher No','Type','Narration','Reference','Debit','Credit','Balance','Dr/Cr']);

// Opening
fputcsv($out, [
    $fromDate, '', '', 'Balance Brought Forward (Opening)', '',
    $ledger['opening_side']==='Dr' ? number_format(abs($ledger['opening_bal']),2) : '',
    $ledger['opening_side']==='Cr' ? number_format(abs($ledger['opening_bal']),2) : '',
    number_format(abs($ledger['opening_bal']),2),
    $ledger['opening_side'],
]);

foreach ($ledger['rows'] as $row) {
    fputcsv($out, [
        $row['entry_date'],
        $row['voucher_no'],
        $row['voucher_type'],
        $row['line_narration'] ?: $row['je_narration'],
        $row['reference'] ?? '',
        $row['dr_amount'] > 0 ? number_format($row['dr_amount'],2) : '',
        $row['cr_amount'] > 0 ? number_format($row['cr_amount'],2) : '',
        number_format(abs($row['running_balance']),2),
        $row['balance_side'],
    ]);
}

// Totals
fputcsv($out, [
    '', '', '', 'Period Total', '',
    number_format($ledger['total_dr'],2),
    number_format($ledger['total_cr'],2),
    '', '',
]);

// Closing
fputcsv($out, [
    $toDate, '', '', 'Balance Carried Forward (Closing)', '',
    $ledger['closing_side']==='Dr' ? number_format(abs($ledger['closing_bal']),2) : '',
    $ledger['closing_side']==='Cr' ? number_format(abs($ledger['closing_bal']),2) : '',
    number_format(abs($ledger['closing_bal']),2),
    $ledger['closing_side'],
]);

fclose($out);
exit;
