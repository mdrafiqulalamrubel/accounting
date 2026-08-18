<?php
require_once dirname(__DIR__) . '/config/config.php';

if (file_exists(__DIR__ . '/phase12.lock')) {
    die('<div style="font-family:sans-serif;padding:30px;color:green"><h3>✅ Phase 12 already installed.</h3><p>Delete <code>install/phase12.lock</code> to re-run.</p><a href="../index.php">← Dashboard</a></div>');
}

$steps = []; $errors = [];
try {
    $pdo = Database::getInstance();
    $run = function(string $label, string $sql) use ($pdo, &$steps, &$errors): void {
        try { $pdo->exec($sql); $steps[]=['ok'=>true,'label'=>$label]; }
        catch(PDOException $e) {
            $msg=$e->getMessage();
            if(str_contains($msg,'already exists')||str_contains($msg,'Duplicate column')||str_contains($msg,'errno: 121'))
                $steps[]=['ok'=>true,'label'=>$label.' (already exists)'];
            else { $errors[]="$label: $msg"; $steps[]=['ok'=>false,'label'=>"$label — ERROR: $msg"]; }
        }
    };

    $run('audit_log table',"CREATE TABLE IF NOT EXISTS audit_log (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,company_id INT UNSIGNED DEFAULT NULL,branch_id INT UNSIGNED DEFAULT NULL,user_id INT UNSIGNED DEFAULT NULL,user_name VARCHAR(120),action VARCHAR(50) NOT NULL,module VARCHAR(60),table_name VARCHAR(80),record_id BIGINT UNSIGNED,record_label VARCHAR(200),old_values JSON,new_values JSON,changed_fields JSON,ip_address VARCHAR(45),user_agent VARCHAR(500),session_id VARCHAR(100),severity ENUM('info','warning','error','critical') DEFAULT 'info',notes VARCHAR(500),created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,INDEX idx_al_company(company_id),INDEX idx_al_user(user_id),INDEX idx_al_action(action),INDEX idx_al_module(module),INDEX idx_al_created(created_at)) ENGINE=InnoDB");

    $run('invoice_templates table',"CREATE TABLE IF NOT EXISTS invoice_templates (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,company_id INT UNSIGNED NOT NULL,name VARCHAR(120) NOT NULL,template_type ENUM('sales_invoice','purchase_order','delivery_note','credit_note','debit_note','payment_receipt','statement','payslip','custom') DEFAULT 'sales_invoice',description VARCHAR(300),orientation ENUM('portrait','landscape') DEFAULT 'portrait',paper_size ENUM('A4','A5','letter','legal','custom') DEFAULT 'A4',show_logo TINYINT(1) DEFAULT 1,show_company_addr TINYINT(1) DEFAULT 1,show_party_addr TINYINT(1) DEFAULT 1,show_gstin TINYINT(1) DEFAULT 1,show_hsn TINYINT(1) DEFAULT 1,show_bank_details TINYINT(1) DEFAULT 1,show_qr_code TINYINT(1) DEFAULT 1,show_signature TINYINT(1) DEFAULT 1,show_terms TINYINT(1) DEFAULT 1,show_tax_summary TINYINT(1) DEFAULT 1,primary_color VARCHAR(10) DEFAULT '#2563EB',accent_color VARCHAR(10) DEFAULT '#1E293B',font_size TINYINT UNSIGNED DEFAULT 12,font_family VARCHAR(60) DEFAULT 'Arial, sans-serif',header_html TEXT,footer_html TEXT,custom_css TEXT,watermark_text VARCHAR(100),custom_fields JSON,is_default TINYINT(1) DEFAULT 0,is_active TINYINT(1) DEFAULT 1,created_by INT UNSIGNED,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE) ENGINE=InnoDB");

    $run('e_invoices table',"CREATE TABLE IF NOT EXISTS e_invoices (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,company_id INT UNSIGNED NOT NULL,invoice_id INT UNSIGNED,invoice_type ENUM('sales','purchase') DEFAULT 'sales',invoice_no VARCHAR(50) NOT NULL,invoice_date DATE NOT NULL,irn VARCHAR(100) DEFAULT NULL,ack_no VARCHAR(20),ack_date DATETIME,signed_invoice LONGTEXT,signed_qr_code LONGTEXT,qr_image_path VARCHAR(255),seller_gstin VARCHAR(20),buyer_gstin VARCHAR(20),total_taxable DECIMAL(20,4) DEFAULT 0,total_cgst DECIMAL(20,4) DEFAULT 0,total_sgst DECIMAL(20,4) DEFAULT 0,total_igst DECIMAL(20,4) DEFAULT 0,total_cess DECIMAL(20,4) DEFAULT 0,total_value DECIMAL(20,4) DEFAULT 0,status ENUM('pending','generated','cancelled','invalid') DEFAULT 'pending',cancel_date DATETIME,cancel_reason VARCHAR(300),cancel_remarks VARCHAR(300),request_payload LONGTEXT,response_data LONGTEXT,error_message TEXT,retry_count TINYINT UNSIGNED DEFAULT 0,created_by INT UNSIGNED,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,FOREIGN KEY (company_id) REFERENCES companies(id),UNIQUE KEY uq_irn(irn),INDEX idx_einv_invoice(invoice_id,invoice_type),INDEX idx_einv_status(status)) ENGINE=InnoDB");

    $run('user_sessions table',"CREATE TABLE IF NOT EXISTS user_sessions (id VARCHAR(128) PRIMARY KEY,user_id INT UNSIGNED NOT NULL,company_id INT UNSIGNED,branch_id INT UNSIGNED,ip_address VARCHAR(45),user_agent VARCHAR(500),last_activity TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,data MEDIUMTEXT,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,INDEX idx_sess_user(user_id),INDEX idx_sess_activity(last_activity)) ENGINE=InnoDB");

    $run('api_keys table',"CREATE TABLE IF NOT EXISTS api_keys (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,company_id INT UNSIGNED NOT NULL,user_id INT UNSIGNED,name VARCHAR(120) NOT NULL,api_key VARCHAR(64) NOT NULL UNIQUE,secret_hash VARCHAR(255) NOT NULL,permissions JSON,allowed_ips TEXT,last_used TIMESTAMP NULL,expires_at TIMESTAMP NULL,is_active TINYINT(1) DEFAULT 1,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE,INDEX idx_apikey(api_key)) ENGINE=InnoDB");

    $run('backup_log table',"CREATE TABLE IF NOT EXISTS backup_log (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,company_id INT UNSIGNED NOT NULL,filename VARCHAR(255) NOT NULL,file_size BIGINT UNSIGNED DEFAULT 0,file_path VARCHAR(500),backup_type ENUM('manual','scheduled','auto','pre_update') DEFAULT 'manual',storage ENUM('local','cloud','both') DEFAULT 'local',status ENUM('pending','success','failed') DEFAULT 'pending',error_message TEXT,tables_count INT UNSIGNED DEFAULT 0,rows_count BIGINT UNSIGNED DEFAULT 0,download_token VARCHAR(64),expires_at TIMESTAMP NULL,created_by INT UNSIGNED,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,FOREIGN KEY (company_id) REFERENCES companies(id)) ENGINE=InnoDB");

    $run('notifications table',"CREATE TABLE IF NOT EXISTS notifications (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,company_id INT UNSIGNED NOT NULL,user_id INT UNSIGNED,title VARCHAR(200) NOT NULL,message TEXT,type ENUM('info','success','warning','error') DEFAULT 'info',icon VARCHAR(50) DEFAULT 'fas fa-bell',link VARCHAR(300),is_read TINYINT(1) DEFAULT 0,read_at TIMESTAMP NULL,expires_at TIMESTAMP NULL,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,FOREIGN KEY (company_id) REFERENCES companies(id),INDEX idx_notif_user(user_id,is_read)) ENGINE=InnoDB");

    $run('mis_report_schedules table',"CREATE TABLE IF NOT EXISTS mis_report_schedules (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,company_id INT UNSIGNED NOT NULL,name VARCHAR(120) NOT NULL,report_type VARCHAR(60) NOT NULL,frequency ENUM('daily','weekly','monthly','quarterly') DEFAULT 'monthly',send_email TINYINT(1) DEFAULT 0,email_to TEXT,last_run TIMESTAMP NULL,next_run DATE,is_active TINYINT(1) DEFAULT 1,created_by INT UNSIGNED,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,FOREIGN KEY (company_id) REFERENCES companies(id)) ENGINE=InnoDB");

    $run('whatsapp_log table',"CREATE TABLE IF NOT EXISTS whatsapp_log (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,company_id INT UNSIGNED NOT NULL,mobile VARCHAR(20),message VARCHAR(500),status ENUM('queued','sent','delivered','failed','deeplink') DEFAULT 'queued',sent_at TIMESTAMP NULL,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,FOREIGN KEY (company_id) REFERENCES companies(id),INDEX idx_wa_company(company_id)) ENGINE=InnoDB");

    $companyAlters=[
        ['smtp_host','ALTER TABLE companies ADD COLUMN IF NOT EXISTS smtp_host VARCHAR(120) DEFAULT NULL'],
        ['smtp_port','ALTER TABLE companies ADD COLUMN IF NOT EXISTS smtp_port SMALLINT UNSIGNED DEFAULT 587'],
        ['smtp_user','ALTER TABLE companies ADD COLUMN IF NOT EXISTS smtp_user VARCHAR(120) DEFAULT NULL'],
        ['smtp_pass','ALTER TABLE companies ADD COLUMN IF NOT EXISTS smtp_pass VARCHAR(255) DEFAULT NULL'],
        ['smtp_from_email','ALTER TABLE companies ADD COLUMN IF NOT EXISTS smtp_from_email VARCHAR(120) DEFAULT NULL'],
        ['smtp_encryption','ALTER TABLE companies ADD COLUMN IF NOT EXISTS smtp_encryption ENUM(\'tls\',\'ssl\',\'none\') DEFAULT \'tls\''],
        ['whatsapp_api_key','ALTER TABLE companies ADD COLUMN IF NOT EXISTS whatsapp_api_key VARCHAR(255) DEFAULT NULL'],
        ['upi_id','ALTER TABLE companies ADD COLUMN IF NOT EXISTS upi_id VARCHAR(80) DEFAULT NULL'],
        ['bank_name','ALTER TABLE companies ADD COLUMN IF NOT EXISTS bank_name VARCHAR(120) DEFAULT NULL'],
        ['bank_account_no','ALTER TABLE companies ADD COLUMN IF NOT EXISTS bank_account_no VARCHAR(60) DEFAULT NULL'],
        ['bank_ifsc','ALTER TABLE companies ADD COLUMN IF NOT EXISTS bank_ifsc VARCHAR(20) DEFAULT NULL'],
        ['city','ALTER TABLE companies ADD COLUMN IF NOT EXISTS city VARCHAR(80) DEFAULT NULL'],
        ['pincode','ALTER TABLE companies ADD COLUMN IF NOT EXISTS pincode VARCHAR(20) DEFAULT NULL'],
    ];
    foreach($companyAlters as[$l,$s]) $run("Add $l to companies",$s);

    $invExists=$pdo->query("SHOW TABLES LIKE 'invoices'")->rowCount()>0;
    if($invExists){
        foreach([['irn','VARCHAR(100) DEFAULT NULL'],['irn_ack_no','VARCHAR(50) DEFAULT NULL'],['irn_ack_date','DATETIME DEFAULT NULL'],['qr_code_data','TEXT DEFAULT NULL']] as[$col,$def])
            $run("Add $col to invoices","ALTER TABLE invoices ADD COLUMN IF NOT EXISTS $col $def");
    }

    $backupDir=UPLOAD_PATH.'backups/';
    if(!is_dir($backupDir)){if(mkdir($backupDir,0755,true))$steps[]=['ok'=>true,'label'=>'Created backups directory'];else{$errors[]="Could not create $backupDir";$steps[]=['ok'=>false,'label'=>"Failed to create $backupDir"];}}
    else $steps[]=['ok'=>true,'label'=>'Backups directory OK'];

    $apiDir=dirname(__DIR__).'/api/v1/';
    if(!is_dir($apiDir)){mkdir($apiDir,0755,true);$steps[]=['ok'=>true,'label'=>'Created api/v1 directory'];}
    else $steps[]=['ok'=>true,'label'=>'api/v1 directory OK'];

    if(empty($errors)) file_put_contents(__DIR__.'/phase12.lock',date('Y-m-d H:i:s'));
} catch(Throwable $e){ $errors[]='Fatal: '.$e->getMessage(); }

$ok=empty($errors);
?>
<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><title>Phase 12 Installer</title>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
</head><body class="bg-light"><div class="container py-4" style="max-width:720px">
<div class="card shadow-sm"><div class="card-header bg-dark text-white d-flex justify-content-between">
<h5 class="mb-0"><i class="fas fa-cloud me-2"></i><?=APP_NAME?> — Phase 12 Installer</h5>
<span class="badge <?=$ok?'bg-success':'bg-danger'?> fs-6"><?=$ok?'✅ Success':'❌ Errors'?></span>
</div><div class="card-body">
<p class="text-muted small"><?=count($steps)?> steps · <?=count($errors)?> errors · <?=date('Y-m-d H:i:s')?></p>
<?php if(!empty($errors)):?>
<div class="alert alert-danger"><h6>Errors:</h6><ul class="mb-0"><?php foreach($errors as $e):?><li><?=htmlspecialchars($e)?></li><?php endforeach;?></ul></div>
<?php endif;?>
<div style="max-height:400px;overflow-y:auto">
<?php foreach($steps as $s):?>
<div class="d-flex align-items-center gap-2 py-1 border-bottom">
<span><?=$s['ok']?'✅':'❌'?></span>
<span class="small <?=$s['ok']?'text-success':'text-danger'?>"><?=htmlspecialchars($s['label'])?></span>
</div><?php endforeach;?>
</div>
<?php if($ok):?>
<div class="alert alert-success mt-3"><h6>🎉 Phase 12 installed!</h6>
<p class="mb-0 small">New: <strong>MIS Dashboard</strong>, <strong>Audit Log</strong>, <strong>Invoice Templates</strong>, <strong>E-Invoicing</strong>, <strong>Cloud Backup</strong>, <strong>WhatsApp</strong>, <strong>REST API</strong></p></div>
<div class="alert alert-warning py-2 small">⚠️ Delete or restrict the <code>/install/</code> folder in production.</div>
<div class="d-flex gap-2">
<a href="<?=BASE_URL?>index.php" class="btn btn-primary">Dashboard →</a>
<a href="<?=BASE_URL?>modules/mis/dashboard.php" class="btn btn-outline-primary">MIS Dashboard →</a>
</div>
<?php else:?>
<div class="alert alert-warning mt-3">Errors found. Fix and re-run.</div>
<button onclick="location.reload()" class="btn btn-primary">Re-run</button>
<?php endif;?>
</div></div></div></body></html>
