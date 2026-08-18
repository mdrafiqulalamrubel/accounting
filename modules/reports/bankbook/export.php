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

$bookData = Report::getBankBook($companyId, $fromDate, $toDate, $accountId, $branchId);

$filename = 'bank_book_' . $fromDate . '_to_' . $toDate . '.csv';
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');

$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM

fputcsv($out, ['Bank Book', 'Period: ' . $fromDate . ' to ' . $toDate]);
fputcsv($out, []);

foreach ($bookData as $accId => $data) {
    $accInfo = Database::fetchOne(
        'SELECT code, name, bank_name, bank_account_no FROM chart_of_accounts WHERE id = ?',
        [$accId]
    );
    fputcsv($out, ['Account:', ($accInfo['code'] ?? '') . ' — ' . ($accInfo['name'] ?? '')]);
    if (!empty($accInfo['bank_name'])) {
        fputcsv($out, ['Bank:', $accInfo['bank_name'], 'A/C No:', $accInfo['bank_account_no'] ?? '']);
    }
    fputcsv($out, ['Date','Voucher No','Type','Narration','Cheque/Ref','Receipts (Dr)','Payments (Cr)','Balance','Dr/Cr']);

    fputcsv($out, [
        $fromDate,'','','Opening Balance','',
        $data['opening_side']==='Dr' ? number_format(abs($data['opening_bal']),2) : '',
        $data['opening_side']==='Cr' ? number_format(abs($data['opening_bal']),2) : '',
        number_format(abs($data['opening_bal']),2),
        $data['opening_side'],
    ]);

    foreach ($data['rows'] as $row) {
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

    fputcsv($out, [
        $toDate,'','','Closing Balance','',
        $data['closing_side']==='Dr' ? number_format(abs($data['closing_bal']),2) : '',
        $data['closing_side']==='Cr' ? number_format(abs($data['closing_bal']),2) : '',
        number_format(abs($data['closing_bal']),2),
        $data['closing_side'],
    ]);
    fputcsv($out, []);
}

fclose($out);
exit;
