<?php
/**
 * modules/admin/import_export.php  —  Data Import / Export
 * Import: Chart of Accounts, Parties, Items, Journal Entries (CSV)
 * Export: Any module to CSV/Excel
 */
require_once '../../config/config.php';
Auth::check();
$companyId = Auth::companyId();
$pageTitle = 'Import / Export';

// ── CSV Template definitions ───────────────────────────────────────────────
$templates = [
    'accounts' => [
        'label'   => 'Chart of Accounts',
        'headers' => ['code','name','account_type','parent_code','is_group','opening_balance','ob_type'],
        'example' => ['1001','Cash in Hand','Asset','','0','50000','debit'],
    ],
    'parties' => [
        'label'   => 'Parties (Customers / Suppliers)',
        'headers' => ['code','name','party_type','phone','email','address','city','credit_limit','credit_days','opening_balance','ob_type'],
        'example' => ['C001','ABC Company','customer','+880XXXXXXXXX','info@abc.com','123 Main St','Dhaka','100000','30','25000','debit'],
    ],
    'items' => [
        'label'   => 'Items / Products',
        'headers' => ['code','name','item_type','category','unit','purchase_price','sales_price','min_stock','opening_qty','opening_rate'],
        'example' => ['ITM001','Rice 5kg','goods','Grocery','KG','200','250','100','500','195'],
    ],
    'journal' => [
        'label'   => 'Journal Entries (Opening Balances)',
        'headers' => ['entry_date','voucher_type','narration','account_code','dr_amount','cr_amount','line_narration'],
        'example' => ['2024-04-01','JV','Opening Balance','1001','50000','','Cash opening'],
    ],
    'suppliers' => [
        'label'   => 'Suppliers (Subset of Parties)',
        'headers' => ['code','name','phone','email','address','city','credit_days','gstin'],
        'example' => ['S001','XYZ Suppliers','+880XXXXXXXXX','xyz@supplier.com','456 Supply Rd','Chittagong','45','19XXXXX'],
    ],
];

// ── AJAX handlers ─────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    $action = $_POST['action'] ?? '';
    try {

        // ── Download template ─────────────────────────────────────────────
        if ($action === 'download_template') {
            $type = $_POST['type'] ?? '';
            if (!isset($templates[$type])) throw new Exception('Unknown template type.');
            // Return CSV as base64 for JS download
            $tpl    = $templates[$type];
            $rows   = [implode(',', $tpl['headers'])];
            $rows[] = implode(',', array_map(fn($v) => '"' . str_replace('"','""',$v) . '"', $tpl['example']));
            $csv    = implode("\n", $rows);
            echo json_encode(['ok' => true, 'csv' => base64_encode($csv), 'filename' => "template_{$type}.csv"]);

        // ── Import ────────────────────────────────────────────────────────
        } elseif ($action === 'import') {
            if (empty($_FILES['csv_file']['tmp_name'])) throw new Exception('No file uploaded.');
            $type = $_POST['import_type'] ?? '';
            if (!isset($templates[$type])) throw new Exception('Unknown import type.');
            $skipFirst = (bool)($_POST['skip_header'] ?? true);

            $rows     = self_parseCSV($_FILES['csv_file']['tmp_name']);
            if ($skipFirst && !empty($rows)) array_shift($rows);
            if (empty($rows)) throw new Exception('No data rows found in file.');

            $logId = Database::execute(
                'INSERT INTO import_logs (company_id,import_type,filename,total_rows,status,created_by)
                 VALUES (?,?,?,?,?,?)',
                [$companyId, $type, $_FILES['csv_file']['name'], count($rows), 'running', Auth::id()]
            );

            $success = 0; $errors = []; $errorRows = 0;

            foreach ($rows as $i => $row) {
                $lineNo = $i + ($skipFirst ? 2 : 1);
                try {
                    match($type) {
                        'accounts'  => self_importAccount($row, $companyId),
                        'parties'   => self_importParty($row, $companyId, 'both'),
                        'suppliers' => self_importParty($row, $companyId, 'supplier'),
                        'items'     => self_importItem($row, $companyId),
                        'journal'   => self_importJournal($row, $companyId),
                    };
                    $success++;
                } catch (Exception $e) {
                    $errorRows++;
                    $errors[] = "Row $lineNo: " . $e->getMessage();
                }
            }

            Database::execute(
                'UPDATE import_logs SET success_rows=?,error_rows=?,errors=?,status=? WHERE id=?',
                [$success, $errorRows, implode("\n", $errors), 'completed', $logId]
            );

            echo json_encode([
                'ok'      => true,
                'success' => $success,
                'errors'  => $errorRows,
                'messages'=> array_slice($errors, 0, 20),
                'msg'     => "Import complete: $success imported, $errorRows errors.",
            ]);

        // ── Export ────────────────────────────────────────────────────────
        } elseif ($action === 'export') {
            $type    = $_POST['export_type'] ?? '';
            $from    = $_POST['from_date']   ?? '';
            $to      = $_POST['to_date']     ?? '';
            $data    = self_exportData($type, $companyId, $from, $to);
            echo json_encode(['ok'=>true,'csv'=>base64_encode($data['csv']),'filename'=>$data['filename'],'rows'=>$data['rows']]);

        } else {
            echo json_encode(['ok'=>false,'msg'=>'Unknown action.']);
        }
    } catch (Exception $e) {
        echo json_encode(['ok'=>false,'msg'=>$e->getMessage()]);
    }
    exit;
}

// ── Import functions ───────────────────────────────────────────────────────
function self_parseCSV(string $filepath): array
{
    $rows = [];
    if (($h = fopen($filepath, 'r')) !== false) {
        while (($row = fgetcsv($h)) !== false) {
            $rows[] = array_map('trim', $row);
        }
        fclose($h);
    }
    return $rows;
}

function self_importAccount(array $row, int $companyId): void
{
    [$code, $name, $typeName, $parentCode, $isGroup, $ob, $obType] = array_pad($row, 7, '');
    if (!$code || !$name) throw new Exception('Code and Name are required.');

    $type = Database::fetchOne(
        'SELECT id FROM account_types WHERE name LIKE ? LIMIT 1', ["%$typeName%"]
    );
    if (!$type) throw new Exception("Account type '$typeName' not found.");

    $parentId = null;
    if ($parentCode) {
        $parent = Database::fetchOne(
            'SELECT id FROM chart_of_accounts WHERE company_id=? AND code=?',
            [$companyId, $parentCode]
        );
        if ($parent) $parentId = $parent['id'];
    }

    $exists = Database::fetchOne(
        'SELECT id FROM chart_of_accounts WHERE company_id=? AND code=?', [$companyId, $code]
    );
    if ($exists) {
        Database::execute(
            'UPDATE chart_of_accounts SET name=?,account_type_id=?,parent_id=?,
             is_group=?,opening_balance=?,ob_type=? WHERE id=?',
            [$name,$type['id'],$parentId,(int)$isGroup,(float)$ob,$obType?:'debit',$exists['id']]
        );
    } else {
        Database::execute(
            'INSERT INTO chart_of_accounts
             (company_id,code,name,account_type_id,parent_id,is_group,opening_balance,ob_type,is_active)
             VALUES (?,?,?,?,?,?,?,?,1)',
            [$companyId,$code,$name,$type['id'],$parentId,(int)$isGroup,(float)$ob,$obType?:'debit']
        );
    }
}

function self_importParty(array $row, int $companyId, string $defaultType): void
{
    if ($defaultType === 'supplier') {
        [$code,$name,$phone,$email,$address,$city,$creditDays,$gstin] = array_pad($row,8,'');
        $partyType = 'supplier';
    } else {
        [$code,$name,$partyType,$phone,$email,$address,$city,$creditLimit,$creditDays,$ob,$obType] = array_pad($row,11,'');
        if (!in_array($partyType,['customer','supplier','both'])) $partyType = 'both';
    }
    if (!$name) throw new Exception('Name is required.');

    $exists = $code
        ? Database::fetchOne('SELECT id FROM parties WHERE company_id=? AND code=?',[$companyId,$code])
        : null;

    if ($exists) {
        Database::execute(
            'UPDATE parties SET name=?,phone=?,email=?,address_line1=?,city=?,party_type=? WHERE id=?',
            [$name,$phone??null,$email??null,$address??null,$city??null,$partyType,$exists['id']]
        );
    } else {
        Database::execute(
            'INSERT INTO parties
             (company_id,code,name,party_type,phone,email,address_line1,city,
              credit_limit,credit_days,opening_balance,ob_type,is_active)
             VALUES (?,?,?,?,?,?,?,?,?,?,?,?,1)',
            [
                $companyId,$code??null,$name,$partyType,$phone??null,$email??null,
                $address??null,$city??null,
                (float)($creditLimit??0),(int)($creditDays??30),
                (float)($ob??0),$obType??'credit',
            ]
        );
    }
}

function self_importItem(array $row, int $companyId): void
{
    [$code,$name,$itemType,$category,$unit,$buyPrice,$sellPrice,$minStock,$openQty,$openRate] = array_pad($row,10,'');
    if (!$name) throw new Exception('Name is required.');

    $unitId = null;
    if ($unit) {
        $u = Database::fetchOne('SELECT id FROM units WHERE company_id=? AND symbol=?',[$companyId,$unit]);
        if (!$u) $u = Database::fetchOne('SELECT id FROM units WHERE symbol=?',[$unit]);
        if ($u) $unitId = $u['id'];
    }

    $catId = null;
    if ($category) {
        $c = Database::fetchOne('SELECT id FROM item_categories WHERE company_id=? AND name=?',[$companyId,$category]);
        if (!$c) { $catId = Database::execute('INSERT INTO item_categories (company_id,name) VALUES (?,?)',[$companyId,$category]); }
        else $catId = $c['id'];
    }

    if (!in_array($itemType,['goods','service','combo'])) $itemType='goods';

    $exists = $code
        ? Database::fetchOne('SELECT id FROM items WHERE company_id=? AND code=?',[$companyId,$code])
        : null;

    if ($exists) {
        Database::execute(
            'UPDATE items SET name=?,item_type=?,category_id=?,unit_id=?,
             purchase_price=?,sales_price=?,min_stock=? WHERE id=?',
            [$name,$itemType,$catId,$unitId,(float)$buyPrice,(float)$sellPrice,(float)$minStock,$exists['id']]
        );
    } else {
        $itemId = Database::execute(
            'INSERT INTO items
             (company_id,code,name,item_type,category_id,unit_id,
              purchase_price,sales_price,min_stock,is_active)
             VALUES (?,?,?,?,?,?,?,?,?,1)',
            [$companyId,$code??null,$name,$itemType,$catId,$unitId,(float)$buyPrice,(float)$sellPrice,(float)$minStock]
        );
        // Opening stock
        if ((float)$openQty > 0) {
            Database::execute(
                'INSERT INTO stock_ledger
                 (company_id,item_id,transaction_type,transaction_date,ref_type,ref_id,in_qty,out_qty,rate,value)
                 VALUES (?,?,?,CURDATE(),"import",0,?,0,?,?)',
                [$companyId,$itemId,'opening',(float)$openQty,(float)$openRate,(float)$openQty*(float)$openRate]
            );
            Database::execute(
                'INSERT INTO stock_balance (company_id,item_id,balance_qty,balance_value)
                 VALUES (?,?,?,?)
                 ON DUPLICATE KEY UPDATE balance_qty=balance_qty+VALUES(balance_qty),
                 balance_value=balance_value+VALUES(balance_value)',
                [$companyId,$itemId,(float)$openQty,(float)$openQty*(float)$openRate]
            );
        }
    }
}

function self_importJournal(array $row, int $companyId): void
{
    static $currentJE = null;
    static $currentVno = null;
    [$date,$voucherType,$narration,$accCode,$dr,$cr,$lineNar] = array_pad($row,7,'');
    if (!$accCode) throw new Exception('Account code is required.');

    $acc = Database::fetchOne(
        'SELECT id FROM chart_of_accounts WHERE company_id=? AND code=?', [$companyId,$accCode]
    );
    if (!$acc) throw new Exception("Account '$accCode' not found.");

    // Group rows by date+narration into same JE
    $jeKey = $date.'|'.$narration;
    if ($jeKey !== $currentVno) {
        $fy = Company::getActiveFiscalYear($companyId);
        if (!$fy) throw new Exception('No active fiscal year.');
        $vno = Company::nextVoucherNo('JV', $companyId, null);
        $currentJE = Database::execute(
            'INSERT INTO journal_entries
             (company_id,fiscal_year_id,voucher_no,voucher_type,entry_date,narration,
              total_debit,total_credit,status)
             VALUES (?,?,?,?,?,?,0,0,"posted")',
            [$companyId,$fy['id'],$vno,$voucherType?:'JV',$date,$narration]
        );
        $currentVno = $jeKey;
    }

    Database::execute(
        'INSERT INTO journal_lines (journal_entry_id,account_id,dr_amount,cr_amount,narration,line_order)
         VALUES (?,?,?,?,?,?)',
        [$currentJE,$acc['id'],(float)$dr,(float)$cr,$lineNar,0]
    );

    // Update JE totals
    Database::execute(
        'UPDATE journal_entries SET
         total_debit=(SELECT SUM(dr_amount) FROM journal_lines WHERE journal_entry_id=?),
         total_credit=(SELECT SUM(cr_amount) FROM journal_lines WHERE journal_entry_id=?)
         WHERE id=?',
        [$currentJE,$currentJE,$currentJE]
    );
}

// ── Export functions ───────────────────────────────────────────────────────
function self_exportData(string $type, int $companyId, string $from='', string $to=''): array
{
    $rows = [];
    $filename = "export_{$type}_" . date('Ymd') . ".csv";

    switch ($type) {
        case 'accounts':
            $rows[] = ['Code','Name','Type','Parent Code','Group','Opening Balance','OB Type'];
            $data   = Database::fetchAll(
                'SELECT c.*,at.name AS type_name,p.code AS parent_code
                 FROM chart_of_accounts c
                 JOIN account_types at ON at.id=c.account_type_id
                 LEFT JOIN chart_of_accounts p ON p.id=c.parent_id
                 WHERE c.company_id=? ORDER BY c.sort_order,c.code',
                [$companyId]
            );
            foreach ($data as $r) {
                $rows[] = [$r['code'],$r['name'],$r['type_name'],$r['parent_code']??'',$r['is_group'],$r['opening_balance'],$r['ob_type']];
            }
            break;

        case 'parties':
            $rows[] = ['Code','Name','Type','Phone','Email','City','Credit Limit','Credit Days','Outstanding'];
            $data   = Database::fetchAll(
                'SELECT p.*,
                 COALESCE((SELECT SUM(i.balance_due) FROM invoices i
                  WHERE i.party_id=p.id AND i.company_id=p.company_id
                  AND i.status NOT IN ("cancelled","draft")),0) AS outstanding
                 FROM parties p WHERE p.company_id=? ORDER BY p.name',
                [$companyId]
            );
            foreach ($data as $r) {
                $rows[] = [$r['code']??'',$r['name'],$r['party_type'],$r['phone']??'',$r['email']??'',$r['city']??'',$r['credit_limit'],$r['credit_days'],$r['outstanding']];
            }
            break;

        case 'items':
            $rows[] = ['Code','Name','Type','Unit','Buy Price','Sell Price','Min Stock','Current Stock'];
            $data   = Database::fetchAll(
                'SELECT i.*,u.symbol AS unit,COALESCE(sb.balance_qty,0) AS stock
                 FROM items i LEFT JOIN units u ON u.id=i.unit_id
                 LEFT JOIN stock_balance sb ON sb.item_id=i.id AND sb.company_id=i.company_id
                 WHERE i.company_id=? ORDER BY i.code',
                [$companyId]
            );
            foreach ($data as $r) {
                $rows[] = [$r['code']??'',$r['name'],$r['item_type'],$r['unit']??'',$r['purchase_price'],$r['sales_price'],$r['min_stock'],$r['stock']];
            }
            break;

        case 'journal':
            $rows[] = ['Date','Voucher No','Type','Narration','Account Code','Account','Debit','Credit'];
            $where  = 'je.company_id=? AND je.status="posted"';
            $params = [$companyId];
            if ($from) { $where .= ' AND je.entry_date>=?'; $params[] = $from; }
            if ($to)   { $where .= ' AND je.entry_date<=?'; $params[] = $to; }
            $data = Database::fetchAll(
                "SELECT je.entry_date,je.voucher_no,je.voucher_type,je.narration,
                        acc.code AS acc_code,acc.name AS acc_name,
                        jl.dr_amount,jl.cr_amount
                 FROM journal_entries je
                 JOIN journal_lines jl ON jl.journal_entry_id=je.id
                 JOIN chart_of_accounts acc ON acc.id=jl.account_id
                 WHERE $where ORDER BY je.entry_date,je.id,jl.line_order",
                $params
            );
            foreach ($data as $r) {
                $rows[] = [$r['entry_date'],$r['voucher_no'],$r['voucher_type'],$r['narration'],$r['acc_code'],$r['acc_name'],$r['dr_amount'],$r['cr_amount']];
            }
            break;

        case 'invoices':
            $rows[] = ['Date','Voucher No','Type','Party','Grand Total','Paid','Balance','Status'];
            $where  = 'i.company_id=?';
            $params = [$companyId];
            if ($from) { $where .= ' AND i.invoice_date>=?'; $params[] = $from; }
            if ($to)   { $where .= ' AND i.invoice_date<=?'; $params[] = $to; }
            $data = Database::fetchAll(
                "SELECT i.*,p.name AS party_name FROM invoices i
                 JOIN parties p ON p.id=i.party_id WHERE $where ORDER BY i.invoice_date DESC",
                $params
            );
            foreach ($data as $r) {
                $rows[] = [$r['invoice_date'],$r['voucher_no'],$r['invoice_type'],$r['party_name'],$r['grand_total'],$r['paid_amount'],$r['balance_due'],$r['status']];
            }
            break;

        case 'stock':
            $rows[] = ['Item Code','Item Name','Unit','Balance Qty','Balance Value'];
            $data   = Database::fetchAll(
                'SELECT i.code,i.name,u.symbol AS unit,sb.balance_qty,sb.balance_value
                 FROM stock_balance sb
                 JOIN items i ON i.id=sb.item_id
                 LEFT JOIN units u ON u.id=i.unit_id
                 WHERE sb.company_id=? ORDER BY i.name',
                [$companyId]
            );
            foreach ($data as $r) {
                $rows[] = [$r['code'],$r['name'],$r['unit']??'',$r['balance_qty'],$r['balance_value']];
            }
            break;

        default:
            throw new Exception("Unknown export type: $type");
    }

    // Build CSV
    $csv = '';
    foreach ($rows as $row) {
        $csv .= implode(',', array_map(fn($v) => '"' . str_replace('"','""',(string)$v) . '"', $row)) . "\n";
    }
    return ['csv' => $csv, 'filename' => $filename, 'rows' => count($rows) - 1];
}

// ── Import log history ─────────────────────────────────────────────────────
$importHistory = Database::fetchAll(
    'SELECT * FROM import_logs WHERE company_id=? ORDER BY created_at DESC LIMIT 20',
    [$companyId]
);

include '../../templates/header.php';
?>

<div class="page-header">
    <h1><i class="fas fa-exchange-alt me-2 text-primary"></i>Import / Export</h1>
</div>

<ul class="nav nav-tabs mb-3">
    <li class="nav-item"><a class="nav-link active" data-bs-toggle="tab" href="#tabImport">
        <i class="fas fa-file-upload me-1"></i>Import Data
    </a></li>
    <li class="nav-item"><a class="nav-link" data-bs-toggle="tab" href="#tabExport">
        <i class="fas fa-file-download me-1"></i>Export Data
    </a></li>
    <li class="nav-item"><a class="nav-link" data-bs-toggle="tab" href="#tabHistory">
        <i class="fas fa-history me-1"></i>Import History
        <span class="badge bg-secondary ms-1"><?= count($importHistory) ?></span>
    </a></li>
</ul>

<div class="tab-content">

    <!-- ── IMPORT ──────────────────────────────────────────────────────── -->
    <div class="tab-pane fade show active" id="tabImport">
        <div class="row g-3">
            <div class="col-md-5">
                <div class="card shadow-sm">
                    <div class="card-header py-2 bg-primary text-white fw-semibold">
                        <i class="fas fa-file-upload me-1"></i>Import CSV
                    </div>
                    <div class="card-body">
                        <div class="mb-3">
                            <label class="form-label fw-semibold">Import Type <span class="text-danger">*</span></label>
                            <select id="importType" class="form-select" onchange="updateImportInfo()">
                                <?php foreach ($templates as $key => $tpl): ?>
                                <option value="<?= $key ?>"><?= htmlspecialchars($tpl['label']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-semibold">CSV File <span class="text-danger">*</span></label>
                            <input type="file" id="importFile" class="form-control" accept=".csv,.txt">
                        </div>
                        <div class="mb-3">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" id="skipHeader" checked>
                                <label class="form-check-label" for="skipHeader">
                                    First row is header (skip it)
                                </label>
                            </div>
                        </div>
                        <div class="d-flex gap-2">
                            <button class="btn btn-outline-secondary" onclick="downloadTemplate()">
                                <i class="fas fa-download me-1"></i>Get Template
                            </button>
                            <button class="btn btn-primary flex-grow-1" onclick="runImport()">
                                <i class="fas fa-file-upload me-1"></i>Import Now
                            </button>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-7">
                <div class="card shadow-sm">
                    <div class="card-header py-2 bg-light fw-semibold">
                        Expected CSV Format
                    </div>
                    <div class="card-body" id="importInfo">
                        <!-- Filled by JS -->
                    </div>
                </div>

                <!-- Results -->
                <div class="card shadow-sm mt-3" id="importResults" style="display:none">
                    <div class="card-header py-2 bg-light fw-semibold">Import Results</div>
                    <div class="card-body" id="importResultsBody"></div>
                </div>
            </div>
        </div>
    </div>

    <!-- ── EXPORT ──────────────────────────────────────────────────────── -->
    <div class="tab-pane fade" id="tabExport">
        <div class="row g-3">
            <?php
            $exportTypes = [
                ['key'=>'accounts',  'label'=>'Chart of Accounts', 'icon'=>'sitemap',      'color'=>'primary',   'dateFilter'=>false],
                ['key'=>'parties',   'label'=>'Parties (All)',      'icon'=>'users',         'color'=>'success',   'dateFilter'=>false],
                ['key'=>'items',     'label'=>'Items / Products',   'icon'=>'boxes',         'color'=>'info',      'dateFilter'=>false],
                ['key'=>'journal',   'label'=>'Journal Entries',    'icon'=>'book',          'color'=>'dark',      'dateFilter'=>true],
                ['key'=>'invoices',  'label'=>'Invoices',           'icon'=>'file-invoice',  'color'=>'warning',   'dateFilter'=>true],
                ['key'=>'stock',     'label'=>'Stock Balance',      'icon'=>'warehouse',     'color'=>'secondary', 'dateFilter'=>false],
            ];
            foreach ($exportTypes as $et):
            ?>
            <div class="col-md-4">
                <div class="card shadow-sm border-0">
                    <div class="card-body text-center py-3">
                        <div class="mb-2">
                            <i class="fas fa-<?= $et['icon'] ?> fa-2x text-<?= $et['color'] ?>"></i>
                        </div>
                        <h6 class="fw-semibold"><?= htmlspecialchars($et['label']) ?></h6>
                        <?php if ($et['dateFilter']): ?>
                        <div class="d-flex gap-1 mb-2">
                            <input type="date" class="form-control form-control-sm export-from"
                                   placeholder="From">
                            <input type="date" class="form-control form-control-sm export-to"
                                   placeholder="To">
                        </div>
                        <?php endif; ?>
                        <button class="btn btn-<?= $et['color'] ?> btn-sm w-100"
                                onclick="exportData('<?= $et['key'] ?>', this)">
                            <i class="fas fa-download me-1"></i>Download CSV
                        </button>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- ── HISTORY ──────────────────────────────────────────────────────── -->
    <div class="tab-pane fade" id="tabHistory">
        <div class="card shadow-sm">
            <div class="table-responsive">
                <table class="table table-sm table-hover mb-0">
                    <thead class="table-dark">
                        <tr>
                            <th>Date</th><th>Type</th><th>File</th>
                            <th class="text-end">Total</th><th class="text-end text-success">Success</th>
                            <th class="text-end text-danger">Errors</th>
                            <th class="text-center">Status</th><th>Error Details</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (empty($importHistory)): ?>
                    <tr><td colspan="8" class="text-muted text-center py-4">No import history.</td></tr>
                    <?php else: ?>
                    <?php foreach ($importHistory as $log): ?>
                    <tr>
                        <td class="small text-muted"><?= date('d M Y H:i', strtotime($log['created_at'])) ?></td>
                        <td><span class="badge bg-secondary"><?= $log['import_type'] ?></span></td>
                        <td class="small text-truncate" style="max-width:150px"><?= htmlspecialchars($log['filename'] ?? '') ?></td>
                        <td class="text-end"><?= $log['total_rows'] ?></td>
                        <td class="text-end text-success fw-semibold"><?= $log['success_rows'] ?></td>
                        <td class="text-end text-danger"><?= $log['error_rows'] ?></td>
                        <td class="text-center">
                            <span class="badge bg-<?= $log['status']==='completed'?'success':'danger' ?>">
                                <?= ucfirst($log['status']) ?>
                            </span>
                        </td>
                        <td>
                            <?php if ($log['errors']): ?>
                            <button class="btn btn-link btn-sm p-0 text-danger"
                                    onclick="showErrors(<?= json_encode($log['errors']) ?>)">
                                View Errors
                            </button>
                            <?php else: ?>
                            <span class="text-muted">—</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Error Modal -->
<div class="modal fade" id="errorsModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header bg-danger text-white">
                <h5 class="modal-title">Import Errors</h5>
                <button class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <pre id="errorsBody" class="small" style="max-height:400px;overflow-y:auto"></pre>
            </div>
        </div>
    </div>
</div>

<script>
const IE_URL = window.location.pathname;
const errModal = new bootstrap.Modal(document.getElementById('errorsModal'));

const TEMPLATE_INFO = <?= json_encode(array_map(fn($t) => [
    'label'   => $t['label'],
    'headers' => $t['headers'],
    'example' => $t['example'],
], $templates)) ?>;

function updateImportInfo() {
    const type = document.getElementById('importType').value;
    const tpl  = TEMPLATE_INFO[type];
    if (!tpl) return;
    document.getElementById('importInfo').innerHTML = `
        <p class="mb-2 small text-muted">Required columns (in order):</p>
        <code class="d-block p-2 bg-light rounded mb-2 small">${tpl.headers.join(', ')}</code>
        <p class="mb-1 small text-muted">Example row:</p>
        <code class="d-block p-2 bg-light rounded small">${tpl.example.join(', ')}</code>
        <small class="text-muted mt-2 d-block">
            <i class="fas fa-info-circle me-1"></i>
            Click "Get Template" to download a sample CSV file with the correct format.
        </small>`;
}
updateImportInfo();

function downloadTemplate() {
    fetch(IE_URL, {method:'POST', body:new URLSearchParams({
        action:'download_template', type:document.getElementById('importType').value
    })})
    .then(r=>r.json())
    .then(res => {
        if (!res.ok) { showToast(res.msg,'danger'); return; }
        const a  = document.createElement('a');
        a.href   = 'data:text/csv;base64,' + res.csv;
        a.download = res.filename;
        a.click();
    });
}

function runImport() {
    const file = document.getElementById('importFile').files[0];
    if (!file) { showToast('Please select a CSV file.','warning'); return; }

    const fd = new FormData();
    fd.append('action',      'import');
    fd.append('import_type', document.getElementById('importType').value);
    fd.append('skip_header', document.getElementById('skipHeader').checked ? '1' : '0');
    fd.append('csv_file',    file);

    showToast('Importing, please wait…','info');
    fetch(IE_URL, {method:'POST', body:fd})
    .then(r=>r.json())
    .then(res => {
        const div = document.getElementById('importResultsBody');
        const resultsCard = document.getElementById('importResults');
        resultsCard.style.display = '';
        if (!res.ok) { div.innerHTML = `<p class="text-danger">${res.msg}</p>`; return; }

        let html = `
            <div class="row g-2 mb-3">
                <div class="col-4 text-center">
                    <div class="fw-bold fs-4 text-success">${res.success}</div>
                    <small class="text-muted">Imported</small>
                </div>
                <div class="col-4 text-center">
                    <div class="fw-bold fs-4 text-danger">${res.errors}</div>
                    <small class="text-muted">Errors</small>
                </div>
            </div>`;
        if (res.messages && res.messages.length) {
            html += `<div class="alert alert-warning py-2"><strong>Error details:</strong><ul class="mb-0 small">`;
            res.messages.forEach(m => { html += `<li>${m}</li>`; });
            html += `</ul></div>`;
        }
        div.innerHTML = html;
        showToast(res.msg, res.errors > 0 ? 'warning' : 'success');
        setTimeout(()=>location.reload(), 1500);
    });
}

function exportData(type, btn) {
    const card   = btn.closest('.card-body');
    const from   = card.querySelector('.export-from')?.value ?? '';
    const to     = card.querySelector('.export-to')?.value   ?? '';
    btn.disabled = true;
    btn.innerHTML= '<i class="fas fa-spinner fa-spin me-1"></i>Exporting…';

    fetch(IE_URL, {method:'POST', body: new URLSearchParams({action:'export', export_type:type, from_date:from, to_date:to})})
    .then(r=>r.json())
    .then(res => {
        btn.disabled = false;
        btn.innerHTML= '<i class="fas fa-download me-1"></i>Download CSV';
        if (!res.ok) { showToast(res.msg,'danger'); return; }
        const a    = document.createElement('a');
        a.href     = 'data:text/csv;base64,' + res.csv;
        a.download = res.filename;
        a.click();
        showToast(`${res.rows} rows exported.`, 'success');
    });
}

function showErrors(errText) {
    document.getElementById('errorsBody').textContent = errText;
    errModal.show();
}
</script>

<?php include '../../templates/footer.php'; ?>
