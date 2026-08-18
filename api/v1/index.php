<?php
require_once dirname(dirname(__DIR__)) . '/config/config.php';

header('Content-Type: application/json; charset=UTF-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: X-API-Key, X-API-Secret, Content-Type, Accept');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(200); exit; }

function apiOk(array $data, int $code = 200): void { http_response_code($code); echo json_encode(['status'=>'success','timestamp'=>date('c'),'data'=>$data],JSON_PRETTY_PRINT); exit; }
function apiErr(string $msg, int $code = 400): void { http_response_code($code); echo json_encode(['status'=>'error','timestamp'=>date('c'),'message'=>$msg]); exit; }
function paginate(array $rows, int $total, int $page, int $pp): array { return ['items'=>$rows,'pagination'=>['total'=>$total,'page'=>$page,'per_page'=>$pp,'total_pages'=>(int)ceil($total/$pp),'has_next'=>$page*$pp<$total,'has_prev'=>$page>1]]; }

// Auth
function auth(): array {
    $apiKey = $_SERVER['HTTP_X_API_KEY'] ?? '';
    $secret = $_SERVER['HTTP_X_API_SECRET'] ?? '';
    if (!$apiKey || !$secret) apiErr('Missing X-API-Key and X-API-Secret headers.', 401);
    $key = Database::fetchOne('SELECT ak.*,c.id AS cid,c.name AS company_name FROM api_keys ak JOIN companies c ON c.id=ak.company_id WHERE ak.api_key=? AND ak.is_active=1', [$apiKey]);
    if (!$key) apiErr('Invalid API key.', 401);
    if ($key['expires_at'] && strtotime($key['expires_at']) < time()) apiErr('API key expired.', 401);
    if (!password_verify($secret, $key['secret_hash'])) apiErr('Invalid API secret.', 401);
    if ($key['allowed_ips']) {
        $clientIp = $_SERVER['REMOTE_ADDR'] ?? '';
        $allowed = false;
        foreach (array_map('trim', explode(',', $key['allowed_ips'])) as $ip) {
            if (strpos($ip, '/') !== false) {
                [$sub,$bits] = explode('/', $ip);
                $mask = -1 << (32-(int)$bits);
                if ((ip2long($clientIp) & $mask) === (ip2long($sub) & $mask)) { $allowed=true; break; }
            } elseif ($ip === $clientIp) { $allowed=true; break; }
        }
        if (!$allowed) apiErr('IP not allowed.', 403);
    }
    Database::execute('UPDATE api_keys SET last_used=NOW() WHERE id=?', [$key['id']]);
    return $key;
}

function perm(array $key, string $p): void {
    $perms = json_decode($key['permissions']??'[]', true)??[];
    if (!in_array('*',$perms) && !in_array($p,$perms)) apiErr("Permission denied. Required: $p", 403);
}

// Router
$uri    = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$method = $_SERVER['REQUEST_METHOD'];
$path   = rtrim(str_replace('/api/v1', '', $uri), '/') ?: '/';
$body   = [];
if (in_array($method,['POST','PUT','PATCH'])) {
    $raw = file_get_contents('php://input');
    $body = json_decode($raw, true) ?? $_POST;
}
$page   = max(1,(int)($_GET['page']??1));
$pp     = min(100,max(1,(int)($_GET['per_page']??25)));
$offset = ($page-1)*$pp;

// Public: health
if ($path==='/health') apiOk(['status'=>'ok','app'=>APP_NAME,'version'=>APP_VERSION,'time'=>date('c'),'php'=>PHP_VERSION]);

// All others require auth
$k  = auth();
$cid = (int)$k['cid'];

// GET /accounts
if ($path==='/accounts' && $method==='GET') {
    perm($k,'read');
    $where=['c.company_id=?']; $params=[$cid];
    if(!empty($_GET['search'])){$where[]='(c.code LIKE ? OR c.name LIKE ?)';$q='%'.$_GET['search'].'%';$params[]=$q;$params[]=$q;}
    if(!empty($_GET['type'])){$where[]='at.code=?';$params[]=$_GET['type'];}
    $ws=implode(' AND ',$where);
    $total=(int)Database::fetchOne("SELECT COUNT(*) AS c FROM chart_of_accounts c JOIN account_types at ON at.id=c.account_type_id WHERE $ws AND c.is_active=1",$params)['c'];
    $rows=Database::fetchAll("SELECT c.id,c.code,c.name,c.level,c.is_group,c.is_bank,c.is_cash,c.opening_balance,c.ob_type,at.name AS type_name,at.code AS type_code FROM chart_of_accounts c JOIN account_types at ON at.id=c.account_type_id WHERE $ws AND c.is_active=1 ORDER BY at.sort_order,c.sort_order LIMIT $pp OFFSET $offset",$params);
    apiOk(paginate($rows,$total,$page,$pp));
}

// GET /journal-entries
if ($path==='/journal-entries' && $method==='GET') {
    perm($k,'read');
    $where=['je.company_id=?']; $params=[$cid];
    if(!empty($_GET['status'])){$where[]='je.status=?';$params[]=$_GET['status'];}
    if(!empty($_GET['voucher_type'])){$where[]='je.voucher_type=?';$params[]=$_GET['voucher_type'];}
    if(!empty($_GET['from_date'])){$where[]='je.entry_date>=?';$params[]=$_GET['from_date'];}
    if(!empty($_GET['to_date'])){$where[]='je.entry_date<=?';$params[]=$_GET['to_date'];}
    $ws=implode(' AND ',$where);
    $total=(int)Database::fetchOne("SELECT COUNT(*) AS c FROM journal_entries je WHERE $ws",$params)['c'];
    $rows=Database::fetchAll("SELECT je.id,je.voucher_no,je.voucher_type,je.entry_date,je.narration,je.total_debit,je.total_credit,je.status,je.created_at FROM journal_entries je WHERE $ws ORDER BY je.entry_date DESC,je.id DESC LIMIT $pp OFFSET $offset",$params);
    apiOk(paginate($rows,$total,$page,$pp));
}

// GET /journal-entries/:id
if (preg_match('#^/journal-entries/(\d+)$#',$path,$m) && $method==='GET') {
    perm($k,'read');
    $je=Database::fetchOne('SELECT * FROM journal_entries WHERE id=? AND company_id=?',[(int)$m[1],$cid]);
    if(!$je) apiErr('Not found.',404);
    $je['lines']=Database::fetchAll('SELECT jl.*,c.code AS account_code,c.name AS account_name FROM journal_lines jl JOIN chart_of_accounts c ON c.id=jl.account_id WHERE jl.journal_entry_id=? ORDER BY jl.line_order',[$je['id']]);
    apiOk(['entry'=>$je]);
}

// POST /journal-entries
if ($path==='/journal-entries' && $method==='POST') {
    perm($k,'write');
    $fy=Company::getActiveFiscalYear($cid);
    if(!$fy) apiErr('No active fiscal year.',422);
    $lines=$body['lines']??[];
    if(count($lines)<2) apiErr('Minimum 2 lines required.',422);
    $dr=array_sum(array_column($lines,'dr_amount'));
    $cr=array_sum(array_column($lines,'cr_amount'));
    if(abs($dr-$cr)>0.01) apiErr(sprintf('Unbalanced entry. Dr: %.2f, Cr: %.2f',$dr,$cr),422);
    $vtype=strtoupper($body['voucher_type']??'JV');
    $vno=Company::nextVoucherNo($vtype,$cid,null);
    $pdo=Database::getInstance(); $pdo->beginTransaction();
    try {
        $id=Database::execute('INSERT INTO journal_entries (company_id,fiscal_year_id,voucher_no,voucher_type,entry_date,narration,total_debit,total_credit,status,created_by) VALUES (?,?,?,?,?,?,?,?,?,?)',[$cid,$fy['id'],$vno,$vtype,$body['entry_date']??date('Y-m-d'),$body['narration']??null,$dr,$cr,'draft',$k['user_id']??null]);
        foreach($lines as $i=>$line) Database::execute('INSERT INTO journal_lines (journal_entry_id,account_id,dr_amount,cr_amount,narration,line_order) VALUES (?,?,?,?,?,?)',[$id,$line['account_id'],$line['dr_amount']??0,$line['cr_amount']??0,$line['narration']??null,$i]);
        $pdo->commit();
    } catch(Throwable $e){ $pdo->rollBack(); apiErr('Failed: '.$e->getMessage(),500); }
    apiOk(['id'=>$id,'voucher_no'=>$vno,'status'=>'draft'],201);
}

// GET /invoices
if ($path==='/invoices' && $method==='GET') {
    perm($k,'read');
    $type=$_GET['type']??'sales';
    $where=['i.company_id=?','i.invoice_type=?']; $params=[$cid,$type];
    if(!empty($_GET['status'])){$where[]='i.status=?';$params[]=$_GET['status'];}
    if(!empty($_GET['from_date'])){$where[]='i.invoice_date>=?';$params[]=$_GET['from_date'];}
    if(!empty($_GET['to_date'])){$where[]='i.invoice_date<=?';$params[]=$_GET['to_date'];}
    $ws=implode(' AND ',$where);
    $total=(int)Database::fetchOne("SELECT COUNT(*) AS c FROM invoices i WHERE $ws",$params)['c'];
    $rows=Database::fetchAll("SELECT i.id,i.voucher_no,i.invoice_date,i.due_date,i.invoice_type,i.grand_total,i.paid_amount,i.balance_due,i.status,i.party_name,i.party_gstin,i.irn FROM invoices i WHERE $ws ORDER BY i.invoice_date DESC LIMIT $pp OFFSET $offset",$params);
    apiOk(paginate($rows,$total,$page,$pp));
}

// GET /suppliers
if ($path==='/suppliers' && $method==='GET') {
    perm($k,'read');
    $total=(int)Database::fetchOne('SELECT COUNT(*) AS c FROM suppliers WHERE company_id=? AND is_active=1',[$cid])['c'];
    $rows=Database::fetchAll("SELECT id,supplier_code,name,gstin,phone,email,city,credit_days,credit_limit FROM suppliers WHERE company_id=? AND is_active=1 ORDER BY name LIMIT $pp OFFSET $offset",[$cid]);
    apiOk(paginate($rows,$total,$page,$pp));
}

// GET /items
if ($path==='/items' && $method==='GET') {
    perm($k,'read');
    $total=(int)Database::fetchOne('SELECT COUNT(*) AS c FROM items WHERE company_id=? AND is_active=1',[$cid])['c'];
    $rows=Database::fetchAll("SELECT i.id,i.item_code,i.name,i.item_type,i.hsn_code,i.sales_price,i.purchase_price,u.symbol AS unit,COALESCE(SUM(sb.qty),0) AS stock_qty FROM items i LEFT JOIN units u ON u.id=i.unit_id LEFT JOIN stock_balance sb ON sb.item_id=i.id AND sb.company_id=i.company_id WHERE i.company_id=? AND i.is_active=1 GROUP BY i.id ORDER BY i.name LIMIT $pp OFFSET $offset",[$cid]);
    apiOk(paginate($rows,$total,$page,$pp));
}

// GET /reports/trial-balance
if ($path==='/reports/trial-balance' && $method==='GET') {
    perm($k,'reports');
    $asOf=$_GET['as_of_date']??date('Y-m-t');
    $accounts=Database::fetchAll('SELECT c.id,c.code,c.name,c.opening_balance,c.ob_type,at.code AS type_code FROM chart_of_accounts c JOIN account_types at ON at.id=c.account_type_id WHERE c.company_id=? AND c.is_active=1 AND c.is_group=0 ORDER BY at.sort_order,c.sort_order',[$cid]);
    $txns=Database::fetchAll("SELECT jl.account_id,SUM(jl.dr_amount) AS dr,SUM(jl.cr_amount) AS cr FROM journal_lines jl JOIN journal_entries je ON je.id=jl.journal_entry_id WHERE je.company_id=? AND je.status='posted' AND je.entry_date<=? GROUP BY jl.account_id",[$cid,$asOf]);
    $tmap=[]; foreach($txns as $t) $tmap[$t['account_id']]=$t;
    $rows=[]; $sumDr=$sumCr=0;
    foreach($accounts as $acc){
        $ob=(float)$acc['opening_balance'];
        $obDr=$acc['ob_type']==='debit'?$ob:0; $obCr=$acc['ob_type']==='credit'?$ob:0;
        $txDr=(float)($tmap[$acc['id']]['dr']??0); $txCr=(float)($tmap[$acc['id']]['cr']??0);
        $net=($obDr+$txDr)-($obCr+$txCr);
        $balDr=$net>0?$net:0; $balCr=$net<0?abs($net):0;
        if($balDr==0&&$balCr==0) continue;
        $sumDr+=$balDr; $sumCr+=$balCr;
        $rows[]=['code'=>$acc['code'],'name'=>$acc['name'],'type'=>$acc['type_code'],'bal_dr'=>round($balDr,2),'bal_cr'=>round($balCr,2)];
    }
    apiOk(['as_of_date'=>$asOf,'accounts'=>$rows,'totals'=>['dr'=>round($sumDr,2),'cr'=>round($sumCr,2),'balanced'=>abs($sumDr-$sumCr)<0.01]]);
}

// GET /reports/cash-position
if ($path==='/reports/cash-position' && $method==='GET') {
    perm($k,'reports');
    $cashAccs=Database::fetchAll('SELECT id,opening_balance,ob_type FROM chart_of_accounts WHERE company_id=? AND is_cash=1 AND is_active=1',[$cid]);
    $bankAccs=Database::fetchAll('SELECT id,opening_balance,ob_type FROM chart_of_accounts WHERE company_id=? AND is_bank=1 AND is_active=1',[$cid]);
    $bal=function($accs) use ($cid):float{$t=0;foreach($accs as $a){$ob=(float)$a['opening_balance'];$net=$a['ob_type']==='debit'?$ob:-$ob;$r=Database::fetchOne("SELECT COALESCE(SUM(jl.dr_amount),0) AS dr,COALESCE(SUM(jl.cr_amount),0) AS cr FROM journal_lines jl JOIN journal_entries je ON je.id=jl.journal_entry_id WHERE jl.account_id=? AND je.company_id=? AND je.status='posted'",[$a['id'],$cid]);$t+=$net+(float)$r['dr']-(float)$r['cr'];}return round($t,2);};
    $cash=$bal($cashAccs); $bank=$bal($bankAccs);
    apiOk(['cash_balance'=>$cash,'bank_balance'=>$bank,'total_liquid'=>round($cash+$bank,2),'as_of'=>date('c')]);
}

// GET /reports/ar-aging
if ($path==='/reports/ar-aging' && $method==='GET') {
    perm($k,'reports');
    $rows=Database::fetchAll("SELECT i.voucher_no,i.invoice_date,i.due_date,i.grand_total,i.balance_due,i.party_name,DATEDIFF(CURDATE(),COALESCE(i.due_date,i.invoice_date)) AS age_days FROM invoices i WHERE i.company_id=? AND i.invoice_type='sales' AND i.status IN('confirmed','partial') ORDER BY age_days DESC",[$cid]);
    $b=['current'=>0,'1_30'=>0,'31_60'=>0,'61_90'=>0,'over_90'=>0,'total'=>0];
    foreach($rows as $r){$age=max(0,(int)$r['age_days']);$v=(float)$r['balance_due'];if($age<=0)$b['current']+=$v;elseif($age<=30)$b['1_30']+=$v;elseif($age<=60)$b['31_60']+=$v;elseif($age<=90)$b['61_90']+=$v;else$b['over_90']+=$v;$b['total']+=$v;}
    foreach($b as &$v) $v=round($v,2);
    apiOk(['summary'=>$b,'invoices'=>$rows]);
}

apiErr("Endpoint not found: $method $path", 404);
