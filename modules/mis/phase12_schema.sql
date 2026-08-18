-- ============================================================
-- PHASE 12: Schema — Run after Phase 1 base schema
-- ============================================================
USE accounting_system;
SET FOREIGN_KEY_CHECKS = 0;

CREATE TABLE IF NOT EXISTS audit_log (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id INT UNSIGNED DEFAULT NULL,
    branch_id INT UNSIGNED DEFAULT NULL,
    user_id INT UNSIGNED DEFAULT NULL,
    user_name VARCHAR(120) DEFAULT NULL,
    action VARCHAR(50) NOT NULL,
    module VARCHAR(60) DEFAULT NULL,
    table_name VARCHAR(80) DEFAULT NULL,
    record_id BIGINT UNSIGNED DEFAULT NULL,
    record_label VARCHAR(200) DEFAULT NULL,
    old_values JSON DEFAULT NULL,
    new_values JSON DEFAULT NULL,
    changed_fields JSON DEFAULT NULL,
    ip_address VARCHAR(45) DEFAULT NULL,
    user_agent VARCHAR(500) DEFAULT NULL,
    session_id VARCHAR(100) DEFAULT NULL,
    severity ENUM('info','warning','error','critical') DEFAULT 'info',
    notes VARCHAR(500) DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_al_company (company_id),
    INDEX idx_al_user (user_id),
    INDEX idx_al_action (action),
    INDEX idx_al_module (module),
    INDEX idx_al_created (created_at),
    INDEX idx_al_severity (severity)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS invoice_templates (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id INT UNSIGNED NOT NULL,
    name VARCHAR(120) NOT NULL,
    template_type ENUM('sales_invoice','purchase_order','delivery_note','credit_note','debit_note','payment_receipt','statement','payslip','custom') DEFAULT 'sales_invoice',
    description VARCHAR(300),
    orientation ENUM('portrait','landscape') DEFAULT 'portrait',
    paper_size ENUM('A4','A5','letter','legal','custom') DEFAULT 'A4',
    show_logo TINYINT(1) DEFAULT 1,
    show_company_addr TINYINT(1) DEFAULT 1,
    show_party_addr TINYINT(1) DEFAULT 1,
    show_gstin TINYINT(1) DEFAULT 1,
    show_hsn TINYINT(1) DEFAULT 1,
    show_bank_details TINYINT(1) DEFAULT 1,
    show_qr_code TINYINT(1) DEFAULT 1,
    show_signature TINYINT(1) DEFAULT 1,
    show_terms TINYINT(1) DEFAULT 1,
    show_tax_summary TINYINT(1) DEFAULT 1,
    primary_color VARCHAR(10) DEFAULT '#2563EB',
    accent_color VARCHAR(10) DEFAULT '#1E293B',
    font_size TINYINT UNSIGNED DEFAULT 12,
    font_family VARCHAR(60) DEFAULT 'Arial, sans-serif',
    header_html TEXT,
    footer_html TEXT,
    custom_css TEXT,
    watermark_text VARCHAR(100) DEFAULT NULL,
    custom_fields JSON DEFAULT NULL,
    is_default TINYINT(1) DEFAULT 0,
    is_active TINYINT(1) DEFAULT 1,
    created_by INT UNSIGNED DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS e_invoices (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id INT UNSIGNED NOT NULL,
    invoice_id INT UNSIGNED DEFAULT NULL,
    invoice_type ENUM('sales','purchase') DEFAULT 'sales',
    invoice_no VARCHAR(50) NOT NULL,
    invoice_date DATE NOT NULL,
    irn VARCHAR(100) DEFAULT NULL,
    ack_no VARCHAR(20) DEFAULT NULL,
    ack_date DATETIME DEFAULT NULL,
    signed_invoice LONGTEXT DEFAULT NULL,
    signed_qr_code LONGTEXT DEFAULT NULL,
    qr_image_path VARCHAR(255) DEFAULT NULL,
    seller_gstin VARCHAR(20),
    buyer_gstin VARCHAR(20),
    total_taxable DECIMAL(20,4) DEFAULT 0,
    total_cgst DECIMAL(20,4) DEFAULT 0,
    total_sgst DECIMAL(20,4) DEFAULT 0,
    total_igst DECIMAL(20,4) DEFAULT 0,
    total_cess DECIMAL(20,4) DEFAULT 0,
    total_value DECIMAL(20,4) DEFAULT 0,
    status ENUM('pending','generated','cancelled','invalid') DEFAULT 'pending',
    cancel_date DATETIME DEFAULT NULL,
    cancel_reason VARCHAR(300) DEFAULT NULL,
    cancel_remarks VARCHAR(300) DEFAULT NULL,
    request_payload LONGTEXT DEFAULT NULL,
    response_data LONGTEXT DEFAULT NULL,
    error_message TEXT DEFAULT NULL,
    retry_count TINYINT UNSIGNED DEFAULT 0,
    created_by INT UNSIGNED DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (company_id) REFERENCES companies(id),
    UNIQUE KEY uq_einvoice_irn (irn),
    INDEX idx_einv_invoice (invoice_id, invoice_type),
    INDEX idx_einv_status (status),
    INDEX idx_einv_company (company_id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS user_sessions (
    id VARCHAR(128) PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    company_id INT UNSIGNED DEFAULT NULL,
    branch_id INT UNSIGNED DEFAULT NULL,
    ip_address VARCHAR(45),
    user_agent VARCHAR(500),
    last_activity TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    data MEDIUMTEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_sess_user (user_id),
    INDEX idx_sess_activity (last_activity)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS api_keys (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id INT UNSIGNED NOT NULL,
    user_id INT UNSIGNED DEFAULT NULL,
    name VARCHAR(120) NOT NULL,
    api_key VARCHAR(64) NOT NULL UNIQUE,
    secret_hash VARCHAR(255) NOT NULL,
    permissions JSON DEFAULT NULL,
    allowed_ips TEXT DEFAULT NULL,
    last_used TIMESTAMP NULL,
    expires_at TIMESTAMP NULL,
    is_active TINYINT(1) DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE,
    INDEX idx_apikey_key (api_key)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS backup_log (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id INT UNSIGNED NOT NULL,
    filename VARCHAR(255) NOT NULL,
    file_size BIGINT UNSIGNED DEFAULT 0,
    file_path VARCHAR(500) DEFAULT NULL,
    backup_type ENUM('manual','scheduled','auto','pre_update') DEFAULT 'manual',
    storage ENUM('local','cloud','both') DEFAULT 'local',
    status ENUM('pending','success','failed') DEFAULT 'pending',
    error_message TEXT,
    tables_count INT UNSIGNED DEFAULT 0,
    rows_count BIGINT UNSIGNED DEFAULT 0,
    download_token VARCHAR(64) DEFAULT NULL,
    expires_at TIMESTAMP NULL,
    created_by INT UNSIGNED DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (company_id) REFERENCES companies(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS notifications (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id INT UNSIGNED NOT NULL,
    user_id INT UNSIGNED DEFAULT NULL,
    title VARCHAR(200) NOT NULL,
    message TEXT,
    type ENUM('info','success','warning','error') DEFAULT 'info',
    icon VARCHAR(50) DEFAULT 'fas fa-bell',
    link VARCHAR(300) DEFAULT NULL,
    is_read TINYINT(1) DEFAULT 0,
    read_at TIMESTAMP NULL,
    expires_at TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (company_id) REFERENCES companies(id),
    INDEX idx_notif_user (user_id, is_read),
    INDEX idx_notif_company (company_id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS mis_report_schedules (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id INT UNSIGNED NOT NULL,
    name VARCHAR(120) NOT NULL,
    report_type VARCHAR(60) NOT NULL,
    frequency ENUM('daily','weekly','monthly','quarterly') DEFAULT 'monthly',
    send_email TINYINT(1) DEFAULT 0,
    email_to TEXT DEFAULT NULL,
    last_run TIMESTAMP NULL,
    next_run DATE DEFAULT NULL,
    is_active TINYINT(1) DEFAULT 1,
    created_by INT UNSIGNED DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (company_id) REFERENCES companies(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS whatsapp_log (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id INT UNSIGNED NOT NULL,
    mobile VARCHAR(20),
    message VARCHAR(500),
    status ENUM('queued','sent','delivered','failed','deeplink') DEFAULT 'queued',
    sent_at TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (company_id) REFERENCES companies(id),
    INDEX idx_wa_company (company_id)
) ENGINE=InnoDB;

-- Add columns to companies table
ALTER TABLE companies ADD COLUMN IF NOT EXISTS smtp_host VARCHAR(120) DEFAULT NULL;
ALTER TABLE companies ADD COLUMN IF NOT EXISTS smtp_port SMALLINT UNSIGNED DEFAULT 587;
ALTER TABLE companies ADD COLUMN IF NOT EXISTS smtp_user VARCHAR(120) DEFAULT NULL;
ALTER TABLE companies ADD COLUMN IF NOT EXISTS smtp_pass VARCHAR(255) DEFAULT NULL;
ALTER TABLE companies ADD COLUMN IF NOT EXISTS smtp_from_email VARCHAR(120) DEFAULT NULL;
ALTER TABLE companies ADD COLUMN IF NOT EXISTS smtp_encryption ENUM('tls','ssl','none') DEFAULT 'tls';
ALTER TABLE companies ADD COLUMN IF NOT EXISTS whatsapp_api_key VARCHAR(255) DEFAULT NULL;
ALTER TABLE companies ADD COLUMN IF NOT EXISTS upi_id VARCHAR(80) DEFAULT NULL;
ALTER TABLE companies ADD COLUMN IF NOT EXISTS bank_name VARCHAR(120) DEFAULT NULL;
ALTER TABLE companies ADD COLUMN IF NOT EXISTS bank_account_no VARCHAR(60) DEFAULT NULL;
ALTER TABLE companies ADD COLUMN IF NOT EXISTS bank_ifsc VARCHAR(20) DEFAULT NULL;
ALTER TABLE companies ADD COLUMN IF NOT EXISTS city VARCHAR(80) DEFAULT NULL;
ALTER TABLE companies ADD COLUMN IF NOT EXISTS pincode VARCHAR(20) DEFAULT NULL;

-- Add IRN fields to invoices if table exists
ALTER TABLE invoices ADD COLUMN IF NOT EXISTS irn VARCHAR(100) DEFAULT NULL;
ALTER TABLE invoices ADD COLUMN IF NOT EXISTS irn_ack_no VARCHAR(50) DEFAULT NULL;
ALTER TABLE invoices ADD COLUMN IF NOT EXISTS irn_ack_date DATETIME DEFAULT NULL;
ALTER TABLE invoices ADD COLUMN IF NOT EXISTS qr_code_data TEXT DEFAULT NULL;

SET FOREIGN_KEY_CHECKS = 1;
