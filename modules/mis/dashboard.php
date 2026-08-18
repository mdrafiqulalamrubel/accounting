<?php
require_once '../../config/config.php';
Auth::check();
$companyId = Auth::companyId();
$pageTitle = 'MIS Dashboard';

if (isset($_GET['api'])) {
    header('Content-Type: application/json');
    $period = $_GET['period'] ?? 'month';
    [$from, $to] = match($period) {
        'today'      => [date('Y-m-d'), date('Y-m-d')],
        'week'       => [date('Y-m-d', strtotime('monday this week')), date('Y-m-d')],
        'month'      => [date('Y-m-01'), date('Y-m-t')],
        'last_month' => [date('Y-m-01', strtotime('first day of last month')), date('Y-m-t', strtotime('last day of last month'))],
        'quarter'    => [date('Y-m-01', mktime(0,0,0,(int)ceil(date('n')/3)*3-2,1)), date('Y-m-t', mktime(0,0,0,(int)ceil(date('n')/3)*3,1))],
        'year'       => [date('Y-01-01'), date('Y-12-31')],
        default      => [date('Y-m-01'), date('Y-m-t')],
    };
    switch ($_GET['api']) {
        case 'kpis':
            $sales = Database::fetchOne("SELECT COUNT(*) AS cnt, COALESCE(SUM(grand_total),0) AS rev, COALESCE(SUM(paid_amount),0) AS col FROM invoices WHERE company_id=? AND invoice_type='sales' AND status NOT IN('cancelled') AND invoice_date BETWEEN ? AND ?", [$companyId,$from,$to]) ?? [];
            $purchases = Database::fetchOne("SELECT COALESCE(SUM(grand_total),0) AS val FROM purchase_invoices WHERE company_id=? AND status NOT IN('cancelled') AND invoice_date BETWEEN ? AND ?", [$companyId,$from,$to]) ?? [];
            $ar = Database::fetchOne("SELECT COALESCE(SUM(balance_due),0) AS t FROM invoices WHERE company_id=? AND invoice_type='sales' AND status IN('confirmed','partial')", [$companyId]) ?? [];
            $ap = Database::fetchOne("SELECT COALESCE(SUM(balance_due),0) AS t FROM purchase_invoices WHERE company_id=? AND status IN('posted','partial')", [$companyId]) ?? [];
            $overdueAr = Database::fetchOne("SELECT COALESCE(SUM(balance_due),0) AS t FROM invoices WHERE company_id=? AND invoice_type='sales' AND status IN('confirmed','partial') AND due_date < CURDATE()", [$companyId]) ?? [];
            $overdueAp = Database::fetchOne("SELECT COALESCE(SUM(balance_due),0) AS t FROM purchase_invoices WHERE company_id=? AND status IN('posted','partial') AND due_date < CURDATE()", [$companyId]) ?? [];
            // Cash/Bank
            $cashAccs = Database::fetchAll("SELECT id, opening_balance, ob_type FROM chart_of_accounts WHERE company_id=? AND is_cash=1 AND is_active=1", [$companyId]);
            $bankAccs = Database::fetchAll("SELECT id, opening_balance, ob_type FROM chart_of_accounts WHERE company_id=? AND is_bank=1 AND is_active=1", [$companyId]);
            $calcBal = function($accs) use ($companyId) {
                $t = 0;
                foreach ($accs as $a) {
                    $ob = (float)$a['opening_balance'];
                    $net = $a['ob_type']==='debit' ? $ob : -$ob;
                    $r = Database::fetchOne("SELECT COALESCE(SUM(jl.dr_amount),0) AS dr, COALESCE(SUM(jl.cr_amount),0) AS cr FROM journal_lines jl JOIN journal_entries je ON je.id=jl.journal_entry_id WHERE jl.account_id=? AND je.company_id=? AND je.status='posted'", [$a['id'],$companyId]);
                    $t += $net + (float)$r['dr'] - (float)$r['cr'];
                }
                return round($t,2);
            };
            // Net profit
            $inc = Database::fetchOne("SELECT COALESCE(SUM(jl.cr_amount-jl.dr_amount),0) AS n FROM journal_lines jl JOIN journal_entries je ON je.id=jl.journal_entry_id JOIN chart_of_accounts c ON c.id=jl.account_id JOIN account_types at ON at.id=c.account_type_id WHERE je.company_id=? AND je.status='posted' AND at.code='INCOME' AND je.entry_date BETWEEN ? AND ?", [$companyId,$from,$to]);
            $exp = Database::fetchOne("SELECT COALESCE(SUM(jl.dr_amount-jl.cr_amount),0) AS n FROM journal_lines jl JOIN journal_entries je ON je.id=jl.journal_entry_id JOIN chart_of_accounts c ON c.id=jl.account_id JOIN account_types at ON at.id=c.account_type_id WHERE je.company_id=? AND je.status='posted' AND at.code IN('EXPENSE','COGS') AND je.entry_date BETWEEN ? AND ?", [$companyId,$from,$to]);
            $netProfit = (float)($inc['n']??0) - (float)($exp['n']??0);
            $cashBal = $calcBal($cashAccs);
            $bankBal = $calcBal($bankAccs);
            echo json_encode(['sales_count'=>(int)($sales['cnt']??0),'revenue'=>(float)($sales['rev']??0),'collected'=>(float)($sales['col']??0),'purchase_value'=>(float)($purchases['val']??0),'ar_outstanding'=>(float)($ar['t']??0),'ap_outstanding'=>(float)($ap['t']??0),'overdue_ar'=>(float)($overdueAr['t']??0),'overdue_ap'=>(float)($overdueAp['t']??0),'net_profit'=>$netProfit,'profit_margin'=>(float)($sales['rev']??0)>0?round($netProfit/(float)$sales['rev']*100,2):0,'cash_balance'=>$cashBal,'bank_balance'=>$bankBal,'total_liquid'=>round($cashBal+$bankBal,2)]);
            break;
        case 'trend':
            $rows = Database::fetchAll("SELECT DATE_FORMAT(invoice_date,'%Y-%m') AS month, COALESCE(SUM(grand_total),0) AS sales, COUNT(*) AS cnt FROM invoices WHERE company_id=? AND invoice_type='sales' AND status NOT IN('cancelled') AND invoice_date BETWEEN ? AND ? GROUP BY month ORDER BY month", [$companyId,$from,$to]);
            $prows = Database::fetchAll("SELECT DATE_FORMAT(invoice_date,'%Y-%m') AS month, COALESCE(SUM(grand_total),0) AS purchases FROM purchase_invoices WHERE company_id=? AND status NOT IN('cancelled') AND invoice_date BETWEEN ? AND ? GROUP BY month ORDER BY month", [$companyId,$from,$to]);
            $pm = []; foreach($prows as $r) $pm[$r['month']] = $r['purchases'];
            $out = array_map(fn($r)=>['month'=>$r['month'],'label'=>date('M Y',strtotime($r['month'].'-01')),'sales'=>(float)$r['sales'],'purchases'=>(float)($pm[$r['month']]??0),'count'=>(int)$r['cnt']], $rows);
            echo json_encode($out);
            break;
        case 'alerts':
            $alerts = [];
            $oAr=(int)Database::fetchOne("SELECT COUNT(*) AS c FROM invoices WHERE company_id=? AND invoice_type='sales' AND status IN('confirmed','partial') AND due_date < CURDATE()",[$companyId])['c'];
            if($oAr>0) $alerts[]=['type'=>'danger','icon'=>'fas fa-exclamation-circle','msg'=>"$oAr customer invoice(s) overdue.",'link'=>'../mis/reports.php?report=aging&type=receivable'];
            $oAp=(int)Database::fetchOne("SELECT COUNT(*) AS c FROM purchase_invoices WHERE company_id=? AND status IN('posted','partial') AND due_date < CURDATE()",[$companyId])['c'];
            if($oAp>0) $alerts[]=['type'=>'warning','icon'=>'fas fa-clock','msg'=>"$oAp supplier payment(s) overdue.",'link'=>'../purchase/invoices/index.php'];
            $fy=Company::getActiveFiscalYear($companyId);
            if(!$fy) $alerts[]=['type'=>'danger','icon'=>'fas fa-calendar-times','msg'=>'No active fiscal year found.','link'=>'../settings/company.php'];
            echo json_encode($alerts);
            break;
        default:
            echo json_encode(['error'=>'Unknown API']);
    }
    exit;
}

$company = Company::getCurrent();
include '../../templates/header.php';
?>
<div class="page-header">
    <h1><i class="fas fa-chart-pie me-2 text-primary"></i>MIS Dashboard</h1>
    <div class="d-flex gap-2 align-items-center">
        <select id="periodSel" class="form-select form-select-sm" style="width:150px" onchange="loadAll()">
            <option value="today">Today</option>
            <option value="week">This Week</option>
            <option value="month" selected>This Month</option>
            <option value="last_month">Last Month</option>
            <option value="quarter">This Quarter</option>
            <option value="year">This Year</option>
        </select>
        <button class="btn btn-outline-secondary btn-sm" onclick="loadAll()"><i class="fas fa-sync"></i></button>
        <button class="btn btn-outline-secondary btn-sm" onclick="window.print()"><i class="fas fa-print"></i></button>
    </div>
</div>
<div id="alertsBox" class="mb-3"></div>
<!-- KPI Cards -->
<div class="row g-3 mb-3">
<?php $kpis=[['kpi_rev','Total Revenue','fas fa-rupee-sign','green'],['kpi_profit','Net Profit','fas fa-chart-line','green'],['kpi_ar','Receivable (AR)','fas fa-hand-holding-usd','blue'],['kpi_ap','Payable (AP)','fas fa-credit-card','red'],['kpi_cash','Cash Balance','fas fa-money-bill',''],['kpi_bank','Bank Balance','fas fa-university','blue'],['kpi_oar','Overdue AR','fas fa-exclamation','red'],['kpi_oap','Overdue AP','fas fa-clock','red']];
foreach($kpis as[$id,$label,$icon,$color]):?>
<div class="col-md-3 col-6">
<div class="summary-card <?=$color?>"><div class="label"><i class="<?=$icon?> me-1 opacity-75"></i><?=$label?></div>
<div class="value" id="<?=$id?>"><span class="spinner-border spinner-border-sm text-muted"></span></div></div></div>
<?php endforeach;?>
</div>
<!-- Charts -->
<div class="row g-3 mb-3">
<div class="col-md-8"><div class="card h-100">
<div class="card-header d-flex justify-content-between"><strong>Sales vs Purchases</strong><span class="badge bg-secondary" id="trendPeriod"></span></div>
<div class="card-body"><canvas id="trendChart" height="200"></canvas></div></div></div>
<div class="col-md-4"><div class="card h-100">
<div class="card-header"><strong>Liquidity</strong></div>
<div class="card-body d-flex flex-column justify-content-center">
<canvas id="liqChart" height="200"></canvas>
<div class="text-center mt-2"><span class="badge bg-success me-2">■ Cash</span><span class="badge bg-primary">■ Bank</span></div>
</div></div></div></div>
<!-- Quick Links -->
<div class="row g-3">
<div class="col-md-4"><div class="card"><div class="card-header"><strong>Quick Reports</strong></div><div class="card-body p-2">
<?php $links=[['../reports/trial_balance.php','fas fa-scale-balanced','Trial Balance','dark'],['../reports/pnl.php','fas fa-chart-line','Profit & Loss','success'],['../reports/balance_sheet.php','fas fa-file-invoice-dollar','Balance Sheet','primary'],['reports.php?report=sales_summary','fas fa-chart-bar','Sales Summary','success'],['reports.php?report=purchase_summary','fas fa-shopping-cart','Purchase Summary','primary'],['reports.php?report=expense_analysis','fas fa-pie-chart','Expense Analysis','warning'],['reports.php?report=aging&type=receivable','fas fa-clock','AR Aging','danger'],['reports.php?report=stock_summary','fas fa-boxes','Stock Summary','secondary']];
foreach($links as[$url,$icon,$label,$color]):?>
<a href="<?=$url?>" class="d-flex align-items-center gap-2 p-2 mb-1 rounded text-decoration-none text-dark" onmouseover="this.style.background='#F3F4F6'" onmouseout="this.style.background=''">
<i class="<?=$icon?> text-<?=$color?>" style="width:18px;text-align:center"></i><span style="font-size:13px"><?=$label?></span>
<i class="fas fa-chevron-right ms-auto text-muted" style="font-size:10px"></i></a>
<?php endforeach;?></div></div></div>
<div class="col-md-8"><div class="card"><div class="card-header"><strong>Recent Journal Entries</strong></div>
<div class="table-responsive"><table class="table table-sm table-hover mb-0"><thead class="table-light"><tr><th>Voucher No</th><th>Date</th><th class="text-end">Amount</th><th>Status</th></tr></thead><tbody>
<?php $recent=Database::fetchAll("SELECT voucher_no,entry_date,total_debit,status FROM journal_entries WHERE company_id=? ORDER BY created_at DESC LIMIT 8",[$companyId]);
foreach($recent as $je):$sc=match($je['status']){'posted'=>'success','draft'=>'warning text-dark','reversed'=>'secondary',default=>'light text-dark'};?>
<tr><td><strong><?=htmlspecialchars($je['voucher_no'])?></strong></td>
<td><?=date('d M Y',strtotime($je['entry_date']))?></td>
<td class="text-end"><?=Currency::format((float)$je['total_debit'],$companyId)?></td>
<td><span class="badge bg-<?=$sc?>"><?=ucfirst($je['status'])?></span></td></tr>
<?php endforeach;?></tbody></table></div></div></div></div>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<script>
const SYM='<?=Currency::symbol($companyId)?>';
let trendChart,liqChart;
function fmt(n){return SYM+new Intl.NumberFormat('en-IN',{minimumFractionDigits:2}).format(n);}
async function loadAll(){
  const p=document.getElementById('periodSel').value;
  const [kpis,trend,alerts]=await Promise.all([
    fetch('?api=kpis&period='+p).then(r=>r.json()),
    fetch('?api=trend&period='+p).then(r=>r.json()),
    fetch('?api=alerts&period='+p).then(r=>r.json()),
  ]);
  // KPIs
  const map={kpi_rev:kpis.revenue,kpi_profit:kpis.net_profit,kpi_ar:kpis.ar_outstanding,kpi_ap:kpis.ap_outstanding,kpi_cash:kpis.cash_balance,kpi_bank:kpis.bank_balance,kpi_oar:kpis.overdue_ar,kpi_oap:kpis.overdue_ap};
  for(const[id,val] of Object.entries(map)){const el=document.getElementById(id);if(el)el.textContent=fmt(val||0);}
  // Trend chart
  document.getElementById('trendPeriod').textContent=p.replace('_',' ').toUpperCase();
  if(trendChart)trendChart.destroy();
  const ctx=document.getElementById('trendChart').getContext('2d');
  trendChart=new Chart(ctx,{type:'bar',data:{labels:trend.map(d=>d.label),datasets:[{label:'Sales',data:trend.map(d=>d.sales),backgroundColor:'rgba(37,99,235,.8)',borderRadius:4},{label:'Purchases',data:trend.map(d=>d.purchases),backgroundColor:'rgba(220,38,38,.7)',borderRadius:4}]},options:{responsive:true,plugins:{legend:{position:'top'}},scales:{y:{beginAtZero:true,ticks:{callback:v=>SYM+new Intl.NumberFormat('en-IN',{notation:'compact'}).format(v)}}}}});
  // Liquidity
  if(liqChart)liqChart.destroy();
  const lctx=document.getElementById('liqChart').getContext('2d');
  liqChart=new Chart(lctx,{type:'doughnut',data:{labels:['Cash','Bank'],datasets:[{data:[Math.abs(kpis.cash_balance),Math.abs(kpis.bank_balance)],backgroundColor:['#16A34A','#2563EB'],borderWidth:2}]},options:{responsive:true,plugins:{legend:{display:false}}}});
  // Alerts
  const ab=document.getElementById('alertsBox');
  ab.innerHTML=alerts.map(a=>`<div class="alert alert-${a.type} d-flex align-items-center gap-2 py-2 mb-2"><i class="${a.icon}"></i><span class="flex-grow-1 small">${a.msg}</span><a href="${a.link}" class="btn btn-xs btn-outline-${a.type}">View</a></div>`).join('');
}
document.addEventListener('DOMContentLoaded',loadAll);
setInterval(loadAll,5*60*1000);
</script>
<?php include '../../templates/footer.php'; ?>
