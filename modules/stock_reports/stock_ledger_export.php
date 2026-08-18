<?php
/**
 * modules/stock_reports/stock_ledger_export.php — Stock Ledger CSV Export
 */
require_once '../../config/config.php';
Auth::check();
$companyId = Auth::companyId();

$itemId      = (int)($_GET['item_id']      ?? 0);
$warehouseId = (int)($_GET['warehouse_id'] ?? 0);
$batchId     = (int)($_GET['batch_id']     ?? 0);
$fromDate    = $_GET['from_date'] ?? date('Y-m-01');
$toDate      = $_GET['to_date']   ?? date('Y-m-t');

if (!$itemId) { header('Location: stock_ledger.php'); exit; }

$item = Database::fetchOne(
    'SELECT i.*, u.symbol AS unit_symbol FROM items i
     LEFT JOIN units u ON u.id=i.unit_id
     WHERE i.id=? AND i.company_id=?',
    [$itemId, $companyId]
);
if (!$item) exit('Item not found.');

// Opening balance
$obWhere  = ['sl.company_id=?', 'sl.item_id=?', 'sl.transaction_date<?'];
$obParams = [$companyId, $itemId, $fromDate];
if ($warehouseId) { $obWhere[] = 'sl.warehouse_id=?'; $obParams[] = $warehouseId; }
if ($batchId)     { $obWhere[] = 'sl.batch_id=?';     $obParams[] = $batchId; }

$obRow = Database::fetchOne(
    'SELECT COALESCE(SUM(sl.in_qty),0) AS tin, COALESCE(SUM(sl.out_qty),0) AS tout
     FROM stock_ledger sl WHERE ' . implode(' AND ', $obWhere),
    $obParams
);
$openingQty = (float)$obRow['tin'] - (float)$obRow['tout'];

// Ledger rows
$where  = ['sl.company_id=?', 'sl.item_id=?', 'sl.transaction_date>=?', 'sl.transaction_date<=?'];
$params = [$companyId, $itemId, $fromDate, $toDate];
if ($warehouseId) { $where[] = 'sl.warehouse_id=?'; $params[] = $warehouseId; }
if ($batchId)     { $where[] = 'sl.batch_id=?';     $params[] = $batchId; }

$rows = Database::fetchAll(
    'SELECT sl.*, w.name AS warehouse_name, ib.batch_number
     FROM stock_ledger sl
     LEFT JOIN warehouses w ON w.id=sl.warehouse_id
     LEFT JOIN item_batches ib ON ib.id=sl.batch_id
     WHERE ' . implode(' AND ', $where) . '
     ORDER BY sl.transaction_date ASC, sl.id ASC',
    $params
);

$filename = 'stock_ledger_' . preg_replace('/[^a-z0-9]/i','_',$item['code'])
          . '_' . $fromDate . '_to_' . $toDate . '.csv';

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF");

fputcsv($out, ['Stock Ledger']);
fputcsv($out, ['Item:', $item['code'] . ' — ' . $item['name']]);
fputcsv($out, ['Unit:', $item['unit_symbol'] ?? '']);
fputcsv($out, ['Period:', $fromDate . ' to ' . $toDate]);
fputcsv($out, []);
fputcsv($out, ['Date','Type','Ref Type','Ref ID','Warehouse','Batch','Rate','IN Qty','OUT Qty','Balance Qty','IN Value','OUT Value']);

// Opening row
fputcsv($out, [$fromDate,'Opening Balance','','','','','',
    $openingQty > 0 ? number_format($openingQty,4) : '',
    $openingQty < 0 ? number_format(abs($openingQty),4) : '',
    number_format(abs($openingQty),4),'','']);

$running = $openingQty;
foreach ($rows as $row) {
    $in  = (float)$row['in_qty'];
    $out = (float)$row['out_qty'];
    $running += $in - $out;
    fputcsv($out, [
        $row['transaction_date'],
        ucfirst(str_replace('_',' ', $row['transaction_type'])),
        $row['ref_type'] ?? '',
        $row['ref_id']   ?? '',
        $row['warehouse_name'] ?? '',
        $row['batch_number']   ?? '',
        number_format($row['rate'], 4),
        $in  > 0 ? number_format($in, 4)  : '',
        $out > 0 ? number_format($out, 4) : '',
        number_format($running, 4),
        $in  > 0 ? number_format($in  * $row['rate'], 2) : '',
        $out > 0 ? number_format($out * $row['rate'], 2) : '',
    ]);
}

fclose($out);
exit;
