<?php
require_once '../../../config/config.php';
require_once '../../../core/Database.php';
require_once '../../../core/Auth.php';
require_once '../../../core/Currency.php';
require_once '../../../core/Company.php';
require_once '../Report.php';

Auth::check();
$companyId = Auth::companyId();

$fromDate  = $_GET['from_date']  ?? date('Y-m-01');
$toDate    = $_GET['to_date']    ?? date('Y-m-t');
$accountId = !empty($_GET['account_id']) ? (int)$_GET['account_id'] : null;
$branchId  = !empty($_GET['branch_id'])  ? (int)$_GET['branch_id']  : null;

$bookData = Report::getCashBook($companyId, $fromDate, $toDate, $accountId, $branchId);

$filename = 'cash_book_' . $fromDate . '_to_' . $toDate . '.csv';
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');

$out = fopen('php://output', 'w');
// BOM for Excel UTF-8 compatibility
fwrite($out, "\xEF\xBB\xBF");

fputcsv($out, ['Cash Book', 'Period: ' . $fromDate . ' to ' . $toDate]);
fputcsv($out, []);

foreach ($bookData as $accId => $data) {
    $accInfo = Database::fetchOne(
        'SELECT code, name FROM chart_of_accounts WHERE id = ?', [$accId]
    );
    fputcsv($out, ['Account:', ($accInfo['code'] ?? '') . ' — ' . ($accInfo['name'] ?? '')]);
    fputcsv($out, ['Date','Voucher No','Type','Narration','Reference','Receipts (Dr)','Payments (Cr)','Balance','Dr/Cr']);

    // Opening
    fputcsv($out, [
        $fromDate, '', '', 'Opening Balance', '',
        $data['opening_side'] === 'Dr' ? number_format(abs($data['opening_bal']), 2) : '',
        $data['opening_side'] === 'Cr' ? number_format(abs($data['opening_bal']), 2) : '',
        number_format(abs($data['opening_bal']), 2),
        $data['opening_side'],
    ]);

    foreach ($data['rows'] as $row) {
        fputcsv($out, [
            $row['entry_date'],
            $row['voucher_no'],
            $row['voucher_type'],
            $row['line_narration'] ?: $row['je_narration'],
            $row['reference'] ?? '',
            $row['dr_amount'] > 0 ? number_format($row['dr_amount'], 2) : '',
            $row['cr_amount'] > 0 ? number_format($row['cr_amount'], 2) : '',
            number_format(abs($row['running_balance']), 2),
            $row['balance_side'],
        ]);
    }

    // Closing
    fputcsv($out, [
        $toDate, '', '', 'Closing Balance', '',
        $data['closing_side'] === 'Dr' ? number_format(abs($data['closing_bal']), 2) : '',
        $data['closing_side'] === 'Cr' ? number_format(abs($data['closing_bal']), 2) : '',
        number_format(abs($data['closing_bal']), 2),
        $data['closing_side'],
    ]);
    fputcsv($out, []);
}

fclose($out);
exit;
