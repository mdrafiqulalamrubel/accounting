<?php
require_once '../../config/config.php';
Auth::check();
$companyId = Auth::companyId();
$pageTitle = 'MIS Reports';
$report   = $_GET['report']    ?? 'sales_summary';
$fromDate = $_GET['from_date'] ?? date('Y-m-01');
$toDate   = $_GET['to_date']   ?? date('Y-m-t');
$type     = $_GET['type']      ?? 'receivable';
$company  = Company::getCurrent();

// CSV Export
if (isset($_GET['export'])) {
    $fn = "mis_{$report}_".date('Ymd').'.csv';
    header('Content-Type: text/csv; charset=UTF-8');
    header("Content-Disposition: attachment; filename=\"$fn\"");
    $fp = fopen('php://output','w');
    fwrite($fp,"\xEF\xBB\xBF");
}

// Data functions
function salesSummary(int $c, string $f, string $t): array {
    $rows = Database::fetchAll("SELECT invoice_date AS date, COUNT(*) AS invoices, SUM(taxable_amount) AS taxable, SUM(cgst_amount+sgst_amount+igst_amount) AS tax, SUM(grand_total) AS total, SUM(paid_amount) AS collected, SUM(balance_due) AS outstanding FROM invoices WHERE company_id=? AND invoice_type='sales' AND status NOT IN('cancelled') AND invoice_date BETWEEN ? AND ? GROUP BY invoice_date ORDER BY invoice_date DESC",[$c,$f,$t]);
    $totals = Database::fetchOne("SELECT COUNT(*) AS invoices, SUM(grand_total) AS total, SUM(paid_amount) AS collected, SUM(balance_due) AS outstanding, SUM(taxable_amount) AS taxable, SUM(cgst_amount+sgst_amount+igst_amount) AS tax FROM invoices WHERE company_id=? AND invoice_type='sales' AND status NOT IN('cancelled') AND invoice_date BETWEEN ? AND ?",[$c,$f,$t]);
    return ['rows'=>$rows,'totals'=>$totals];
}
function purchaseSummary(int $c, string $f, string $t): array {
    $rows = Database::fetchAll("SELECT pi.invoice_date AS date, s.name AS supplier_name, COUNT(*) AS invoices, SUM(pi.grand_total) AS total, SUM(pi.paid_amount) AS paid, SUM(pi.balance_due) AS outstanding FROM purchase_invoices pi JOIN parties s ON s.id=pi.supplier_id WHERE pi.company_id=? AND pi.status NOT IN('cancelled') AND pi.invoice_date BETWEEN ? AND ? GROUP BY pi.invoice_date, pi.supplier_id ORDER BY pi.invoice_date DESC",[$c,$f,$t]);
    $totals = Database::fetchOne("SELECT COUNT(*) AS invoices, SUM(grand_total) AS total, SUM(paid_amount) AS paid, SUM(balance_due) AS outstanding FROM purchase_invoices WHERE company_id=? AND status NOT IN('cancelled') AND invoice_date BETWEEN ? AND ?",[$c,$f,$t]);
    return ['rows'=>$rows,'totals'=>$totals];
}
function expenseAnalysis(int $c, string $f, string $t): array {
    return Database::fetchAll("SELECT ca.code, ca.name, SUM(jl.dr_amount-jl.cr_amount) AS amount, COUNT(DISTINCT je.id) AS txns FROM journal_lines jl JOIN journal_entries je ON je.id=jl.journal_entry_id JOIN chart_of_accounts ca ON ca.id=jl.account_id JOIN account_types at ON at.id=ca.account_type_id WHERE je.company_id=? AND je.status='posted' AND at.code='EXPENSE' AND je.entry_date BETWEEN ? AND ? AND ca.is_group=0 GROUP BY ca.id HAVING amount>0 ORDER BY amount DESC",[$c,$f,$t]);
}
function itemSalesReport(int $c, string $f, string $t): array {
    return Database::fetchAll("SELECT i.code AS item_code, i.name AS item_name, SUM(ii.qty) AS qty_sold, AVG(ii.rate) AS avg_rate, SUM(ii.taxable_amount) AS taxable, SUM(ii.total_amount) AS revenue, COUNT(DISTINCT inv.id) AS invoice_count FROM invoice_items ii JOIN invoices inv ON inv.id=ii.invoice_id JOIN items i ON i.id=ii.item_id WHERE inv.company_id=? AND inv.invoice_type='sales' AND inv.status NOT IN('cancelled') AND inv.invoice_date BETWEEN ? AND ? GROUP BY ii.item_id ORDER BY revenue DESC",[$c,$f,$t]);
}
function agingReport(int $c, string $type): array {
    if($type==='receivable')
        return Database::fetchAll("SELECT i.voucher_no AS doc_no, i.invoice_date, i.due_date, p.name AS party_name, i.grand_total, i.balance_due, DATEDIFF(CURDATE(),COALESCE(i.due_date,i.invoice_date)) AS age_days FROM invoices i LEFT JOIN parties p ON p.id=i.party_id WHERE i.company_id=? AND i.invoice_type='sales' AND i.status IN('confirmed','partial') ORDER BY age_days DESC",[$c]);
    return Database::fetchAll("SELECT pi.invoice_number AS doc_no, pi.invoice_date, pi.due_date, s.name AS party_name, pi.grand_total, pi.balance_due, DATEDIFF(CURDATE(),COALESCE(pi.due_date,pi.invoice_date)) AS age_days FROM purchase_invoices pi JOIN parties s ON s.id=pi.supplier_id WHERE pi.company_id=? AND pi.status IN('posted','partial') ORDER BY age_days DESC",[$c]);
}
function stockSummary(int $c): array {
    return Database::fetchAll("SELECT i.code AS item_code, i.name AS item_name, u.symbol AS unit, COALESCE(SUM(sb.qty),0) AS qty, COALESCE(SUM(sb.value),0) AS val, MAX(sb.avg_cost) AS avg_cost, i.min_stock AS reorder_level, CASE WHEN COALESCE(SUM(sb.qty),0)<=i.min_stock THEN 1 ELSE 0 END AS is_low FROM items i LEFT JOIN units u ON u.id=i.unit_id LEFT JOIN stock_balance sb ON sb.item_id=i.id AND sb.company_id=i.company_id WHERE i.company_id=? AND i.is_active=1 AND i.item_type='goods' GROUP BY i.id ORDER BY val DESC",[$c]);
}

$data = match($report) {
    'sales_summary'    => salesSummary($companyId,$fromDate,$toDate),
    'purchase_summary' => purchaseSummary($companyId,$fromDate,$toDate),
    'expense_analysis' => expenseAnalysis($companyId,$fromDate,$toDate),
    'item_sales'       => itemSalesReport($companyId,$fromDate,$toDate),
    'aging'            => agingReport($companyId,$type),
    'stock_summary'    => stockSummary($companyId),
    default            => [],
};

$reportLabels=['sales_summary'=>'Sales Summary','purchase_summary'=>'Purchase Summary','expense_analysis'=>'Expense Analysis','item_sales'=>'Item-wise Sales','aging'=>'Aging Analysis','stock_summary'=>'Stock Summary'];

include '../../templates/header.php';
?>
<div class="page-header">
<h1><i class="fas fa-chart-bar me-2 text-primary"></i>MIS Reports</h1>
<div class="d-flex gap-2">
<button onclick="window.print()" class="btn btn-outline-secondary btn-sm"><i class="fas fa-print"></i></button>
<a href="?<?=http_build_query(array_merge($_GET,['export'=>'csv']))?>" class="btn btn-outline-success btn-sm"><i class="fas fa-file-csv"></i> Export</a>
</div></div>
<div class="card mb-3"><div class="card-body py-2">
<form method="GET" class="row g-2 align-items-end">
<div class="col-md-3"><label class="form-label small mb-1">Report</label>
<select name="report" class="form-select form-select-sm" onchange="this.form.submit()">
<?php foreach($reportLabels as $k=>$v):?><option value="<?=$k?>" <?=$report===$k?'selected':''?>><?=$v?></option><?php endforeach;?>
</select></div>
<?php if($report!=='stock_summary'):?>
<div class="col-md-2"><label class="form-label small mb-1">From</label>
<input type="date" name="from_date" class="form-control form-control-sm" value="<?=$fromDate?>"></div>
<div class="col-md-2"><label class="form-label small mb-1">To</label>
<input type="date" name="to_date" class="form-control form-control-sm" value="<?=$toDate?>"></div>
<?php endif;?>
<?php if($report==='aging'):?>
<div class="col-md-2"><label class="form-label small mb-1">Type</label>
<select name="type" class="form-select form-select-sm">
<option value="receivable" <?=$type==='receivable'?'selected':''?>>Receivable (AR)</option>
<option value="payable" <?=$type==='payable'?'selected':''?>>Payable (AP)</option>
</select></div><?php endif;?>
<div class="col-auto">
<button class="btn btn-primary btn-sm">Run</button>
<a href="?report=<?=$report?>&from_date=<?=date('Y-m-01')?>&to_date=<?=date('Y-m-t')?>" class="btn btn-outline-secondary btn-sm">This Month</a>
<a href="?report=<?=$report?>&from_date=<?=date('Y-01-01')?>&to_date=<?=date('Y-12-31')?>" class="btn btn-outline-secondary btn-sm">This Year</a>
</div></form></div></div>

<!-- Print header -->
<div class="print-only" style="display:none;text-align:center;margin-bottom:12px">
<h4><?=htmlspecialchars($company['name']??'')?></h4>
<h5><?=$reportLabels[$report]??''?></h5>
<?php if($report!=='stock_summary'):?><p style="font-size:12px">Period: <?=date('d M Y',strtotime($fromDate))?> to <?=date('d M Y',strtotime($toDate))?></p><?php endif;?>
</div>

<?php if($report==='sales_summary'):
$t=$data['totals']??[];?>
<div class="row g-3 mb-3">
<div class="col-md-3"><div class="summary-card green"><div class="label">Revenue</div><div class="value"><?=Currency::format((float)($t['total']??0),$companyId)?></div></div></div>
<div class="col-md-3"><div class="summary-card blue"><div class="label">Collected</div><div class="value"><?=Currency::format((float)($t['collected']??0),$companyId)?></div></div></div>
<div class="col-md-3"><div class="summary-card red"><div class="label">Outstanding</div><div class="value"><?=Currency::format((float)($t['outstanding']??0),$companyId)?></div></div></div>
<div class="col-md-3"><div class="summary-card"><div class="label">Invoices</div><div class="value"><?=number_format((int)($t['invoices']??0))?></div></div></div>
</div>
<div class="card"><div class="table-responsive"><table class="stmt-table">
<thead><tr><th>Date</th><th class="text-end">Invoices</th><th class="text-end">Taxable</th><th class="text-end">Tax</th><th class="text-end">Total</th><th class="text-end">Collected</th><th class="text-end">Outstanding</th></tr></thead>
<tbody><?php if(empty($data['rows'])):?><tr><td colspan="7" class="text-center text-muted py-3">No data.</td></tr>
<?php else: foreach($data['rows'] as $r):?>
<tr><td><?=date('d M Y',strtotime($r['date']))?></td><td class="text-end"><?=$r['invoices']?></td>
<td class="text-end"><?=Currency::format((float)$r['taxable'],$companyId)?></td>
<td class="text-end"><?=Currency::format((float)$r['tax'],$companyId)?></td>
<td class="text-end fw-semibold"><?=Currency::format((float)$r['total'],$companyId)?></td>
<td class="text-end dr"><?=Currency::format((float)$r['collected'],$companyId)?></td>
<td class="text-end <?=(float)$r['outstanding']>0?'cr':''?>"><?=Currency::format((float)$r['outstanding'],$companyId)?></td></tr>
<?php endforeach; endif;?>
</tbody><tfoot><tr><td class="fw-bold">TOTAL</td><td class="text-end fw-bold"><?=$t['invoices']??0?></td>
<td class="text-end fw-bold"><?=Currency::format((float)($t['taxable']??0),$companyId)?></td>
<td class="text-end fw-bold"><?=Currency::format((float)($t['tax']??0),$companyId)?></td>
<td class="text-end fw-bold"><?=Currency::format((float)($t['total']??0),$companyId)?></td>
<td class="text-end fw-bold dr"><?=Currency::format((float)($t['collected']??0),$companyId)?></td>
<td class="text-end fw-bold cr"><?=Currency::format((float)($t['outstanding']??0),$companyId)?></td></tr></tfoot>
</table></div></div>

<?php elseif($report==='purchase_summary'):
$t=$data['totals']??[];?>
<div class="row g-3 mb-3">
<div class="col-md-3"><div class="summary-card red"><div class="label">Total Purchases</div><div class="value"><?=Currency::format((float)($t['total']??0),$companyId)?></div></div></div>
<div class="col-md-3"><div class="summary-card green"><div class="label">Paid</div><div class="value"><?=Currency::format((float)($t['paid']??0),$companyId)?></div></div></div>
<div class="col-md-3"><div class="summary-card"><div class="label">Outstanding AP</div><div class="value"><?=Currency::format((float)($t['outstanding']??0),$companyId)?></div></div></div>
</div>
<div class="card"><div class="table-responsive"><table class="stmt-table">
<thead><tr><th>Date</th><th>Supplier</th><th class="text-end">Bills</th><th class="text-end">Total</th><th class="text-end">Paid</th><th class="text-end">Outstanding</th></tr></thead>
<tbody><?php if(empty($data['rows'])):?><tr><td colspan="6" class="text-center text-muted py-3">No data.</td></tr>
<?php else: foreach($data['rows'] as $r):?>
<tr><td><?=date('d M Y',strtotime($r['date']))?></td><td><?=htmlspecialchars($r['supplier_name'])?></td>
<td class="text-end"><?=$r['invoices']?></td>
<td class="text-end fw-semibold"><?=Currency::format((float)$r['total'],$companyId)?></td>
<td class="text-end dr"><?=Currency::format((float)$r['paid'],$companyId)?></td>
<td class="text-end <?=(float)$r['outstanding']>0?'cr':''?>"><?=Currency::format((float)$r['outstanding'],$companyId)?></td></tr>
<?php endforeach; endif;?></tbody></table></div></div>

<?php elseif($report==='expense_analysis'):
$totalExp=array_sum(array_column($data,'amount'));?>
<div class="row g-3 mb-3">
<div class="col-md-3"><div class="summary-card red"><div class="label">Total Expenses</div><div class="value"><?=Currency::format($totalExp,$companyId)?></div></div></div>
<div class="col-md-3"><div class="summary-card"><div class="label">Categories</div><div class="value"><?=count($data)?></div></div></div>
</div>
<div class="card"><div class="table-responsive"><table class="stmt-table">
<thead><tr><th>Code</th><th>Account</th><th class="text-end">Txns</th><th class="text-end">Amount</th><th style="width:180px">% Share</th></tr></thead>
<tbody><?php if(empty($data)):?><tr><td colspan="5" class="text-center text-muted py-3">No expenses.</td></tr>
<?php else: foreach($data as $r):$pct=$totalExp>0?round($r['amount']/$totalExp*100,1):0;?>
<tr><td><code class="small"><?=htmlspecialchars($r['code'])?></code></td>
<td><?=htmlspecialchars($r['name'])?></td>
<td class="text-end"><?=$r['txns']?></td>
<td class="text-end fw-semibold"><?=Currency::format((float)$r['amount'],$companyId)?></td>
<td><div class="d-flex align-items-center gap-2">
<div class="progress flex-grow-1" style="height:10px"><div class="progress-bar bg-<?=$pct>30?'danger':($pct>15?'warning':'info')?>" style="width:<?=$pct?>%"></div></div>
<span class="small"><?=$pct?>%</span></div></td></tr>
<?php endforeach; endif;?>
</tbody><tfoot><tr><td colspan="3" class="text-end fw-bold">TOTAL</td><td class="text-end fw-bold"><?=Currency::format($totalExp,$companyId)?></td><td></td></tr></tfoot>
</table></div></div>

<?php elseif($report==='item_sales'):
$totRev=array_sum(array_column($data,'revenue'));?>
<div class="card"><div class="table-responsive"><table class="stmt-table">
<thead><tr><th>#</th><th>Item</th><th class="text-end">Qty</th><th class="text-end">Avg Rate</th><th class="text-end">Taxable</th><th class="text-end">Revenue</th><th class="text-end">% Share</th></tr></thead>
<tbody><?php if(empty($data)):?><tr><td colspan="7" class="text-center text-muted py-3">No sales data.</td></tr>
<?php else: foreach($data as $i=>$r):$pct=$totRev>0?round($r['revenue']/$totRev*100,1):0;?>
<tr><td class="text-muted"><?=$i+1?></td>
<td><strong><?=htmlspecialchars($r['item_name'])?></strong><br><small class="text-muted"><?=htmlspecialchars($r['item_code'])?></small></td>
<td class="text-end"><?=number_format((float)$r['qty_sold'],2)?></td>
<td class="text-end"><?=Currency::format((float)$r['avg_rate'],$companyId)?></td>
<td class="text-end"><?=Currency::format((float)$r['taxable'],$companyId)?></td>
<td class="text-end fw-semibold"><?=Currency::format((float)$r['revenue'],$companyId)?></td>
<td class="text-end"><span class="badge bg-primary"><?=$pct?>%</span></td></tr>
<?php endforeach; endif;?>
</tbody><tfoot><tr><td colspan="5" class="text-end fw-bold">TOTAL</td><td class="text-end fw-bold"><?=Currency::format($totRev,$companyId)?></td><td class="text-end fw-bold">100%</td></tr></tfoot>
</table></div></div>

<?php elseif($report==='aging'):
$buckets=['Current'=>[],'1-30'=>[],'31-60'=>[],'61-90'=>[],'90+'=>[]];
$grandTotal=0;
foreach($data as $r){$age=max(0,(int)$r['age_days']);$b=(float)$r['balance_due'];
if($age<=0)$buckets['Current'][]=$r;elseif($age<=30)$buckets['1-30'][]=$r;elseif($age<=60)$buckets['31-60'][]=$r;elseif($age<=90)$buckets['61-90'][]=$r;else$buckets['90+'][]=$r;$grandTotal+=$b;}
$bColors=['Current'=>'success','1-30'=>'info','31-60'=>'warning','61-90'=>'orange','90+'=>'danger'];?>
<div class="row g-2 mb-3">
<?php foreach($buckets as $lbl=>$brows):$bSum=array_sum(array_column($brows,'balance_due'));?>
<div class="col"><div class="card text-center border-<?=$bColors[$lbl]?>">
<div class="card-body py-2"><div class="small fw-bold text-<?=$bColors[$lbl]?>"><?=$lbl?> days</div>
<div class="fw-bold"><?=Currency::format($bSum,$companyId)?></div>
<div class="text-muted" style="font-size:11px"><?=count($brows)?> records</div>
</div></div></div>
<?php endforeach;?>
</div>
<div class="card"><div class="table-responsive"><table class="stmt-table">
<thead><tr><th>Doc No</th><th>Date</th><th>Due Date</th><th>Party</th><th class="text-end">Total</th><th class="text-end">Balance</th><th class="text-center">Age</th><th>Bucket</th></tr></thead>
<tbody><?php if(empty($data)):?><tr><td colspan="8" class="text-center text-muted py-3">No outstanding records.</td></tr>
<?php else: foreach($data as $r):$age=max(0,(int)$r['age_days']);$bkt=$age<=0?'Current':($age<=30?'1-30':($age<=60?'31-60':($age<=90?'61-90':'90+')));?>
<tr class="<?=$age>90?'table-danger':($age>60?'table-warning':'')?>">
<td><strong><?=htmlspecialchars($r['doc_no'])?></strong></td>
<td><?=date('d M Y',strtotime($r['invoice_date']))?></td>
<td><?=$r['due_date']?date('d M Y',strtotime($r['due_date'])):'—'?></td>
<td><?=htmlspecialchars($r['party_name'])?></td>
<td class="text-end"><?=Currency::format((float)$r['grand_total'],$companyId)?></td>
<td class="text-end fw-bold <?=$age>0?'cr':''?>"><?=Currency::format((float)$r['balance_due'],$companyId)?></td>
<td class="text-center"><span class="badge bg-<?=$bColors[$bkt]?>"><?=$age?></span></td>
<td><span class="badge bg-<?=$bColors[$bkt]?> bg-opacity-25 text-<?=$bColors[$bkt]?> border border-<?=$bColors[$bkt]?>"><?=$bkt?></span></td>
</tr>
<?php endforeach; endif;?>
</tbody><tfoot><tr><td colspan="5" class="text-end fw-bold">TOTAL</td><td class="text-end fw-bold cr"><?=Currency::format($grandTotal,$companyId)?></td><td colspan="2"></td></tr></tfoot>
</table></div></div>

<?php elseif($report==='stock_summary'):
$totVal=array_sum(array_column($data,'val'));
$lowItems=array_filter($data,fn($r)=>$r['is_low']);?>
<div class="row g-3 mb-3">
<div class="col-md-3"><div class="summary-card blue"><div class="label">Total Items</div><div class="value"><?=count($data)?></div></div></div>
<div class="col-md-3"><div class="summary-card green"><div class="label">Stock Value</div><div class="value" style="font-size:18px"><?=Currency::format($totVal,$companyId)?></div></div></div>
<div class="col-md-3"><div class="summary-card red"><div class="label">Low Stock</div><div class="value"><?=count($lowItems)?></div></div></div>
</div>
<div class="card"><div class="table-responsive"><table class="stmt-table">
<thead><tr><th>Code</th><th>Item</th><th>Unit</th><th class="text-end">Stock Qty</th><th class="text-end">Avg Cost</th><th class="text-end">Value</th><th class="text-end">Reorder</th><th class="text-center">Status</th></tr></thead>
<tbody><?php if(empty($data)):?><tr><td colspan="8" class="text-center text-muted py-3">No stock data.</td></tr>
<?php else: foreach($data as $r):?>
<tr class="<?=$r['is_low']?'table-warning':''?>">
<td><code class="small"><?=htmlspecialchars($r['item_code'])?></code></td>
<td><?=htmlspecialchars($r['item_name'])?><?php if($r['is_low']):?><span class="badge bg-danger ms-1" style="font-size:9px">LOW</span><?php endif;?></td>
<td class="small"><?=htmlspecialchars($r['unit']??'')?></td>
<td class="text-end <?=(float)$r['qty']<=0?'text-danger fw-bold':''?>"><?=number_format((float)$r['qty'],2)?></td>
<td class="text-end small"><?=Currency::format((float)$r['avg_cost'],$companyId)?></td>
<td class="text-end fw-semibold"><?=Currency::format((float)$r['val'],$companyId)?></td>
<td class="text-end small"><?=number_format((float)$r['reorder_level'],2)?></td>
<td class="text-center"><?php if((float)$r['qty']<=0):?><span class="badge bg-danger">Out</span><?php elseif($r['is_low']):?><span class="badge bg-warning text-dark">Low</span><?php else:?><span class="badge bg-success">OK</span><?php endif;?></td>
</tr>
<?php endforeach; endif;?>
</tbody><tfoot><tr><td colspan="5" class="text-end fw-bold">TOTAL VALUE</td><td class="text-end fw-bold"><?=Currency::format($totVal,$companyId)?></td><td colspan="2"></td></tr></tfoot>
</table></div></div>
<?php endif;?>
<style>@media print{.print-only{display:block!important}.no-print{display:none!important}.stmt-table th{background:#333!important;-webkit-print-color-adjust:exact}}</style>
<?php include '../../templates/footer.php'; ?>
