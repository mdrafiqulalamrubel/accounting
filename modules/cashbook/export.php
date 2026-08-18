<?php
/**
 * modules/cashbook/export.php
 * Export Cash Book to CSV
 */
require_once '../../config/config.php';
require_once 'CashBook.php';

Auth::check();
$companyId = Auth::companyId();

$fromDate  = $_GET['from_date']  ?? date('Y-m-01');
$toDate    = $_GET['to_date']    ?? date('Y-m-t');
$accountId = (int)($_GET['account_id'] ?? 0);

if (!$accountId) {
    $accs = CashBook::getCashAccounts($companyId);
    $accountId = !empty($accs) ? (int)$accs[0]['id'] : 0;
}

$statement = $accountId
    ? CashBook::buildStatement($accountId, $companyId, $fromDate, $toDate)
    : ['opening' => ['amount'=>0,'side'=>'Dr'], 'rows' => [], 'total_dr'=>0, 'total_cr'=>0,
       'closing' => ['amount'=>0,'side'=>'Dr']];

$accName   = '';
foreach (CashBook::getCashAccounts($companyId) as $a) {
    if ((int)$a['id'] === $accountId) { $accName = $a['name']; break; }
}

$filename = 'CashBook_' . $accName . '_' . $fromDate . '_to_' . $toDate . '.csv';

header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Cache-Control: no-cache');

$fp = fopen('php://output', 'w');
// BOM for Excel UTF-8
fwrite($fp, "\xEF\xBB\xBF");

// Header info
fputcsv($fp, ['Cash Book — ' . $accName]);
fputcsv($fp, ['Period:', $fromDate . ' to ' . $toDate]);
fputcsv($fp, []);

// Column headers
fputcsv($fp, ['Date', 'Voucher No', 'Type', 'Particulars', 'Receipts (Dr)', 'Payments (Cr)', 'Balance', 'Side']);

// Opening balance
fputcsv($fp, [
    $fromDate, '', '', 'Opening Balance',
    $statement['opening']['side'] === 'Dr' ? number_format($statement['opening']['amount'], 2) : '',
    $statement['opening']['side'] === 'Cr' ? number_format($statement['opening']['amount'], 2) : '',
    number_format($statement['opening']['amount'], 2),
    $statement['opening']['side'],
]);

foreach ($statement['rows'] as $row) {
    fputcsv($fp, [
        $row['date'],
        $row['voucher_no'],
        $row['voucher_type'],
        $row['particulars'],
        $row['dr_amount'] > 0 ? number_format($row['dr_amount'], 2) : '',
        $row['cr_amount'] > 0 ? number_format($row['cr_amount'], 2) : '',
        number_format($row['balance'], 2),
        $row['balance_side'],
    ]);
}

// Totals
fputcsv($fp, []);
fputcsv($fp, ['', '', '', 'Period Total',
    number_format($statement['total_dr'], 2),
    number_format($statement['total_cr'], 2), '', '']);
fputcsv($fp, ['', '', '', 'Closing Balance', '', '',
    number_format($statement['closing']['amount'], 2),
    $statement['closing']['side']]);

fclose($fp);
exit;
