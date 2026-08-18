-- ============================================================
-- PHASE 7: Purchase Management — Database Schema
-- Run AFTER: accounting.sql + gst_schema.sql
-- ============================================================

USE accounting_system;
SET FOREIGN_KEY_CHECKS = 0;

-- ============================================================
-- SUPPLIERS (extends parties table concept as dedicated table)
-- ============================================================
CREATE TABLE IF NOT EXISTS suppliers (
    id                  INT UNSIGNED    AUTO_INCREMENT PRIMARY KEY,
    company_id          INT UNSIGNED    NOT NULL,
    branch_id           INT UNSIGNED    DEFAULT NULL,
    account_id          INT UNSIGNED    DEFAULT NULL COMMENT 'Linked COA payable ledger',
    supplier_code       VARCHAR(30)     DEFAULT NULL,
    name                VARCHAR(200)    NOT NULL,
    legal_name          VARCHAR(200)    DEFAULT NULL,
    gstin               VARCHAR(20)     DEFAULT NULL,
    pan                 VARCHAR(20)     DEFAULT NULL,
    tan                 VARCHAR(20)     DEFAULT NULL,
    msme_no             VARCHAR(30)     DEFAULT NULL,
    msme_type           ENUM('micro','small','medium') DEFAULT NULL,
    email               VARCHAR(120)    DEFAULT NULL,
    phone               VARCHAR(30)     DEFAULT NULL,
    mobile              VARCHAR(30)     DEFAULT NULL,
    website             VARCHAR(200)    DEFAULT NULL,
    -- Billing Address
    address_line1       VARCHAR(200)    DEFAULT NULL,
    address_line2       VARCHAR(200)    DEFAULT NULL,
    city                VARCHAR(80)     DEFAULT NULL,
    state               VARCHAR(80)     DEFAULT NULL,
    country             VARCHAR(80)     DEFAULT 'India',
    pincode             VARCHAR(20)     DEFAULT NULL,
    state_code          VARCHAR(5)      DEFAULT NULL,
    -- Financial
    credit_limit        DECIMAL(20,4)   DEFAULT 0,
    credit_days         SMALLINT UNSIGNED DEFAULT 30,
    payment_terms       VARCHAR(200)    DEFAULT NULL,
    currency_id         INT UNSIGNED    DEFAULT NULL,
    price_list_id       INT UNSIGNED    DEFAULT NULL,
    opening_balance     DECIMAL(20,4)   DEFAULT 0,
    ob_type             ENUM('debit','credit') DEFAULT 'credit',
    -- Bank Details
    bank_name           VARCHAR(120)    DEFAULT NULL,
    bank_account_no     VARCHAR(60)     DEFAULT NULL,
    bank_ifsc           VARCHAR(20)     DEFAULT NULL,
    bank_branch         VARCHAR(120)    DEFAULT NULL,
    bank_account_type   ENUM('savings','current','cc','od') DEFAULT 'current',
    -- Tax
    tds_applicable      TINYINT(1)      DEFAULT 0,
    tds_section         VARCHAR(20)     DEFAULT NULL COMMENT '194C, 194J etc.',
    tds_rate            DECIMAL(5,2)    DEFAULT 0,
    -- Categories
    supplier_category   VARCHAR(80)     DEFAULT NULL,
    supplier_type       ENUM('manufacturer','trader','service','importer','other') DEFAULT 'trader',
    lead_time_days      SMALLINT UNSIGNED DEFAULT 0 COMMENT 'Average delivery days',
    -- Status
    is_active           TINYINT(1)      DEFAULT 1,
    blacklisted         TINYINT(1)      DEFAULT 0,
    blacklist_reason    VARCHAR(300)    DEFAULT NULL,
    notes               TEXT,
    created_by          INT UNSIGNED    DEFAULT NULL,
    created_at          TIMESTAMP       DEFAULT CURRENT_TIMESTAMP,
    updated_at          TIMESTAMP       DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (company_id)    REFERENCES companies(id) ON DELETE CASCADE,
    FOREIGN KEY (branch_id)     REFERENCES branches(id),
    FOREIGN KEY (account_id)    REFERENCES chart_of_accounts(id),
    FOREIGN KEY (currency_id)   REFERENCES currencies(id),
    UNIQUE KEY uq_supplier_code (company_id, supplier_code),
    INDEX idx_supplier_gstin    (gstin),
    INDEX idx_supplier_name     (company_id, name)
) ENGINE=InnoDB COMMENT='Supplier / Vendor master';

-- ============================================================
-- SUPPLIER CONTACTS
-- ============================================================
CREATE TABLE IF NOT EXISTS supplier_contacts (
    id              INT UNSIGNED    AUTO_INCREMENT PRIMARY KEY,
    supplier_id     INT UNSIGNED    NOT NULL,
    name            VARCHAR(120)    NOT NULL,
    designation     VARCHAR(80)     DEFAULT NULL,
    department      VARCHAR(80)     DEFAULT NULL,
    phone           VARCHAR(30)     DEFAULT NULL,
    mobile          VARCHAR(30)     DEFAULT NULL,
    email           VARCHAR(120)    DEFAULT NULL,
    is_primary      TINYINT(1)      DEFAULT 0,
    FOREIGN KEY (supplier_id) REFERENCES suppliers(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ============================================================
-- SUPPLIER ADDRESSES
-- ============================================================
CREATE TABLE IF NOT EXISTS supplier_addresses (
    id              INT UNSIGNED    AUTO_INCREMENT PRIMARY KEY,
    supplier_id     INT UNSIGNED    NOT NULL,
    label           VARCHAR(60)     DEFAULT 'Billing',
    address_line1   VARCHAR(200),
    address_line2   VARCHAR(200),
    city            VARCHAR(80),
    state           VARCHAR(80),
    country         VARCHAR(80)     DEFAULT 'India',
    pincode         VARCHAR(20),
    state_code      VARCHAR(5),
    gstin           VARCHAR(20)     COMMENT 'Branch GSTIN',
    is_default      TINYINT(1)      DEFAULT 0,
    FOREIGN KEY (supplier_id) REFERENCES suppliers(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ============================================================
-- UNITS OF MEASURE (shared with inventory)
-- ============================================================
CREATE TABLE IF NOT EXISTS units (
    id              INT UNSIGNED    AUTO_INCREMENT PRIMARY KEY,
    company_id      INT UNSIGNED    NOT NULL,
    name            VARCHAR(60)     NOT NULL,
    symbol          VARCHAR(20)     NOT NULL,
    base_unit_id    INT UNSIGNED    DEFAULT NULL,
    conversion      DECIMAL(20,8)   DEFAULT 1,
    uqc_code        VARCHAR(10)     DEFAULT NULL COMMENT 'GST UQC code e.g. NOS, KGS',
    is_active       TINYINT(1)      DEFAULT 1,
    FOREIGN KEY (company_id)   REFERENCES companies(id),
    FOREIGN KEY (base_unit_id) REFERENCES units(id)
) ENGINE=InnoDB;

-- ============================================================
-- ITEM CATEGORIES
-- ============================================================
CREATE TABLE IF NOT EXISTS item_categories (
    id              INT UNSIGNED    AUTO_INCREMENT PRIMARY KEY,
    company_id      INT UNSIGNED    NOT NULL,
    parent_id       INT UNSIGNED    DEFAULT NULL,
    name            VARCHAR(120)    NOT NULL,
    code            VARCHAR(20)     DEFAULT NULL,
    FOREIGN KEY (company_id) REFERENCES companies(id),
    FOREIGN KEY (parent_id)  REFERENCES item_categories(id)
) ENGINE=InnoDB;

-- ============================================================
-- WAREHOUSES / GODOWNS
-- ============================================================
CREATE TABLE IF NOT EXISTS warehouses (
    id              INT UNSIGNED    AUTO_INCREMENT PRIMARY KEY,
    company_id      INT UNSIGNED    NOT NULL,
    branch_id       INT UNSIGNED    DEFAULT NULL,
    name            VARCHAR(120)    NOT NULL,
    code            VARCHAR(20)     DEFAULT NULL,
    address         TEXT,
    incharge_name   VARCHAR(120)    DEFAULT NULL,
    is_active       TINYINT(1)      DEFAULT 1,
    FOREIGN KEY (company_id) REFERENCES companies(id),
    FOREIGN KEY (branch_id)  REFERENCES branches(id)
) ENGINE=InnoDB;

-- ============================================================
-- ITEMS / PRODUCTS
-- ============================================================
CREATE TABLE IF NOT EXISTS items (
    id                      INT UNSIGNED    AUTO_INCREMENT PRIMARY KEY,
    company_id              INT UNSIGNED    NOT NULL,
    category_id             INT UNSIGNED    DEFAULT NULL,
    item_code               VARCHAR(50)     NOT NULL,
    name                    VARCHAR(200)    NOT NULL,
    description             TEXT,
    item_type               ENUM('goods','service','combo') DEFAULT 'goods',
    hsn_code                VARCHAR(20)     DEFAULT NULL,
    tax_category_id         INT UNSIGNED    DEFAULT NULL,
    -- Units
    unit_id                 INT UNSIGNED    DEFAULT NULL COMMENT 'Sales unit',
    purchase_unit_id        INT UNSIGNED    DEFAULT NULL COMMENT 'Purchase unit',
    -- Pricing
    sales_price             DECIMAL(20,4)   DEFAULT 0,
    purchase_price          DECIMAL(20,4)   DEFAULT 0,
    mrp                     DECIMAL(20,4)   DEFAULT 0,
    landed_cost             DECIMAL(20,4)   DEFAULT 0,
    -- Stock controls
    min_stock               DECIMAL(20,4)   DEFAULT 0 COMMENT 'Reorder level',
    max_stock               DECIMAL(20,4)   DEFAULT 0,
    reorder_qty             DECIMAL(20,4)   DEFAULT 0,
    safety_stock            DECIMAL(20,4)   DEFAULT 0,
    lead_time_days          SMALLINT UNSIGNED DEFAULT 0,
    -- Tracking
    valuation_method        ENUM('fifo','lifo','average','standard') DEFAULT 'average',
    is_batch_tracked        TINYINT(1)      DEFAULT 0,
    is_serial_tracked       TINYINT(1)      DEFAULT 0,
    is_expiry_tracked       TINYINT(1)      DEFAULT 0,
    -- Accounts
    sales_account_id        INT UNSIGNED    DEFAULT NULL,
    purchase_account_id     INT UNSIGNED    DEFAULT NULL,
    stock_account_id        INT UNSIGNED    DEFAULT NULL,
    -- Meta
    barcode                 VARCHAR(100)    DEFAULT NULL,
    image                   VARCHAR(255)    DEFAULT NULL,
    preferred_supplier_id   INT UNSIGNED    DEFAULT NULL,
    is_active               TINYINT(1)      DEFAULT 1,
    created_at              TIMESTAMP       DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (company_id)         REFERENCES companies(id),
    FOREIGN KEY (category_id)        REFERENCES item_categories(id),
    FOREIGN KEY (unit_id)            REFERENCES units(id),
    FOREIGN KEY (purchase_unit_id)   REFERENCES units(id),
    FOREIGN KEY (sales_account_id)   REFERENCES chart_of_accounts(id),
    FOREIGN KEY (purchase_account_id) REFERENCES chart_of_accounts(id),
    FOREIGN KEY (stock_account_id)   REFERENCES chart_of_accounts(id),
    UNIQUE KEY uq_item_code (company_id, item_code),
    INDEX idx_item_name     (company_id, name),
    INDEX idx_item_barcode  (barcode)
) ENGINE=InnoDB COMMENT='Item / Product master';

-- ============================================================
-- STOCK BALANCE (current stock snapshot)
-- ============================================================
CREATE TABLE IF NOT EXISTS stock_balance (
    id              INT UNSIGNED    AUTO_INCREMENT PRIMARY KEY,
    company_id      INT UNSIGNED    NOT NULL,
    item_id         INT UNSIGNED    NOT NULL,
    warehouse_id    INT UNSIGNED    NOT NULL,
    batch_id        INT UNSIGNED    DEFAULT NULL,
    qty             DECIMAL(20,4)   DEFAULT 0,
    reserved_qty    DECIMAL(20,4)   DEFAULT 0 COMMENT 'Reserved for open orders',
    value           DECIMAL(20,4)   DEFAULT 0,
    avg_cost        DECIMAL(20,4)   DEFAULT 0,
    last_updated    TIMESTAMP       DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (company_id)  REFERENCES companies(id),
    FOREIGN KEY (item_id)     REFERENCES items(id),
    FOREIGN KEY (warehouse_id) REFERENCES warehouses(id),
    UNIQUE KEY uq_stock (company_id, item_id, warehouse_id, batch_id)
) ENGINE=InnoDB;

-- ============================================================
-- STOCK LEDGER (every in/out movement)
-- ============================================================
CREATE TABLE IF NOT EXISTS stock_ledger (
    id                  INT UNSIGNED    AUTO_INCREMENT PRIMARY KEY,
    company_id          INT UNSIGNED    NOT NULL,
    item_id             INT UNSIGNED    NOT NULL,
    warehouse_id        INT UNSIGNED    DEFAULT NULL,
    batch_id            INT UNSIGNED    DEFAULT NULL,
    transaction_type    ENUM('purchase','sale','transfer_in','transfer_out',
                             'adjustment_in','adjustment_out','opening',
                             'return_in','return_out','manufacture','consume',
                             'grn','grn_return') NOT NULL,
    transaction_date    DATE            NOT NULL,
    ref_type            VARCHAR(30)     DEFAULT NULL COMMENT 'purchase_order, grn, invoice...',
    ref_id              INT UNSIGNED    DEFAULT NULL,
    ref_no              VARCHAR(50)     DEFAULT NULL,
    in_qty              DECIMAL(20,4)   DEFAULT 0,
    out_qty             DECIMAL(20,4)   DEFAULT 0,
    rate                DECIMAL(20,4)   DEFAULT 0,
    value               DECIMAL(20,4)   DEFAULT 0,
    balance_qty         DECIMAL(20,4)   DEFAULT 0,
    balance_value       DECIMAL(20,4)   DEFAULT 0,
    narration           VARCHAR(300)    DEFAULT NULL,
    created_by          INT UNSIGNED    DEFAULT NULL,
    created_at          TIMESTAMP       DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (company_id)   REFERENCES companies(id),
    FOREIGN KEY (item_id)      REFERENCES items(id),
    FOREIGN KEY (warehouse_id) REFERENCES warehouses(id),
    INDEX idx_sl_item      (item_id),
    INDEX idx_sl_warehouse (warehouse_id),
    INDEX idx_sl_date      (transaction_date),
    INDEX idx_sl_ref       (ref_type, ref_id)
) ENGINE=InnoDB;

-- ============================================================
-- PURCHASE ORDERS
-- ============================================================
CREATE TABLE IF NOT EXISTS purchase_orders (
    id                  INT UNSIGNED    AUTO_INCREMENT PRIMARY KEY,
    company_id          INT UNSIGNED    NOT NULL,
    branch_id           INT UNSIGNED    DEFAULT NULL,
    supplier_id         INT UNSIGNED    NOT NULL,
    warehouse_id        INT UNSIGNED    DEFAULT NULL,
    fiscal_year_id      INT UNSIGNED    NOT NULL,
    po_number           VARCHAR(40)     NOT NULL,
    po_date             DATE            NOT NULL,
    expected_date       DATE            DEFAULT NULL,
    supplier_ref        VARCHAR(50)     DEFAULT NULL COMMENT 'Supplier quote/ref number',
    currency_id         INT UNSIGNED    DEFAULT NULL,
    exchange_rate       DECIMAL(20,8)   DEFAULT 1,
    billing_address     TEXT,
    shipping_address    TEXT,
    -- Amounts
    subtotal            DECIMAL(20,4)   DEFAULT 0,
    discount_pct        DECIMAL(5,2)    DEFAULT 0,
    discount_amount     DECIMAL(20,4)   DEFAULT 0,
    taxable_amount      DECIMAL(20,4)   DEFAULT 0,
    cgst_amount         DECIMAL(20,4)   DEFAULT 0,
    sgst_amount         DECIMAL(20,4)   DEFAULT 0,
    igst_amount         DECIMAL(20,4)   DEFAULT 0,
    cess_amount         DECIMAL(20,4)   DEFAULT 0,
    other_charges       DECIMAL(20,4)   DEFAULT 0,
    round_off           DECIMAL(10,4)   DEFAULT 0,
    grand_total         DECIMAL(20,4)   DEFAULT 0,
    -- Status
    status              ENUM('draft','sent','acknowledged','partial','received','cancelled','closed') DEFAULT 'draft',
    narration           TEXT,
    terms               TEXT,
    approved_by         INT UNSIGNED    DEFAULT NULL,
    approved_at         TIMESTAMP       NULL,
    created_by          INT UNSIGNED    DEFAULT NULL,
    created_at          TIMESTAMP       DEFAULT CURRENT_TIMESTAMP,
    updated_at          TIMESTAMP       DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (company_id)    REFERENCES companies(id),
    FOREIGN KEY (branch_id)     REFERENCES branches(id),
    FOREIGN KEY (supplier_id)   REFERENCES suppliers(id),
    FOREIGN KEY (warehouse_id)  REFERENCES warehouses(id),
    FOREIGN KEY (fiscal_year_id) REFERENCES fiscal_years(id),
    FOREIGN KEY (currency_id)   REFERENCES currencies(id),
    UNIQUE KEY uq_po_number (company_id, po_number),
    INDEX idx_po_supplier  (supplier_id),
    INDEX idx_po_date      (po_date),
    INDEX idx_po_status    (status)
) ENGINE=InnoDB;

-- ============================================================
-- PURCHASE ORDER ITEMS
-- ============================================================
CREATE TABLE IF NOT EXISTS purchase_order_items (
    id                  INT UNSIGNED    AUTO_INCREMENT PRIMARY KEY,
    po_id               INT UNSIGNED    NOT NULL,
    item_id             INT UNSIGNED    NOT NULL,
    description         VARCHAR(500),
    hsn_code            VARCHAR(20)     DEFAULT NULL,
    unit_id             INT UNSIGNED    DEFAULT NULL,
    qty_ordered         DECIMAL(20,4)   NOT NULL DEFAULT 0,
    qty_received        DECIMAL(20,4)   DEFAULT 0 COMMENT 'Updated by GRN',
    qty_billed          DECIMAL(20,4)   DEFAULT 0 COMMENT 'Updated by purchase invoice',
    qty_cancelled       DECIMAL(20,4)   DEFAULT 0,
    rate                DECIMAL(20,4)   NOT NULL DEFAULT 0,
    discount_pct        DECIMAL(5,2)    DEFAULT 0,
    discount_amount     DECIMAL(20,4)   DEFAULT 0,
    taxable_amount      DECIMAL(20,4)   DEFAULT 0,
    tax_category_id     INT UNSIGNED    DEFAULT NULL,
    cgst_rate           DECIMAL(5,2)    DEFAULT 0,
    sgst_rate           DECIMAL(5,2)    DEFAULT 0,
    igst_rate           DECIMAL(5,2)    DEFAULT 0,
    cess_rate           DECIMAL(5,2)    DEFAULT 0,
    cgst_amount         DECIMAL(20,4)   DEFAULT 0,
    sgst_amount         DECIMAL(20,4)   DEFAULT 0,
    igst_amount         DECIMAL(20,4)   DEFAULT 0,
    cess_amount         DECIMAL(20,4)   DEFAULT 0,
    total_amount        DECIMAL(20,4)   DEFAULT 0,
    expected_date       DATE            DEFAULT NULL,
    warehouse_id        INT UNSIGNED    DEFAULT NULL,
    line_order          SMALLINT        DEFAULT 0,
    FOREIGN KEY (po_id)           REFERENCES purchase_orders(id) ON DELETE CASCADE,
    FOREIGN KEY (item_id)         REFERENCES items(id),
    FOREIGN KEY (unit_id)         REFERENCES units(id),
    FOREIGN KEY (tax_category_id) REFERENCES tax_categories(id),
    FOREIGN KEY (warehouse_id)    REFERENCES warehouses(id)
) ENGINE=InnoDB;

-- ============================================================
-- GOODS RECEIPT NOTES (GRN)
-- ============================================================
CREATE TABLE IF NOT EXISTS goods_receipts (
    id                  INT UNSIGNED    AUTO_INCREMENT PRIMARY KEY,
    company_id          INT UNSIGNED    NOT NULL,
    branch_id           INT UNSIGNED    DEFAULT NULL,
    supplier_id         INT UNSIGNED    NOT NULL,
    po_id               INT UNSIGNED    DEFAULT NULL,
    warehouse_id        INT UNSIGNED    DEFAULT NULL,
    fiscal_year_id      INT UNSIGNED    NOT NULL,
    grn_number          VARCHAR(40)     NOT NULL,
    grn_date            DATE            NOT NULL,
    supplier_dc_no      VARCHAR(50)     DEFAULT NULL COMMENT 'Supplier delivery challan',
    supplier_dc_date    DATE            DEFAULT NULL,
    vehicle_no          VARCHAR(20)     DEFAULT NULL,
    lr_no               VARCHAR(50)     DEFAULT NULL COMMENT 'Lorry receipt number',
    -- Amounts (pre-billing amounts based on PO rates)
    subtotal            DECIMAL(20,4)   DEFAULT 0,
    taxable_amount      DECIMAL(20,4)   DEFAULT 0,
    cgst_amount         DECIMAL(20,4)   DEFAULT 0,
    sgst_amount         DECIMAL(20,4)   DEFAULT 0,
    igst_amount         DECIMAL(20,4)   DEFAULT 0,
    grand_total         DECIMAL(20,4)   DEFAULT 0,
    -- Status
    status              ENUM('draft','received','quality_check','accepted',
                             'partial_accepted','rejected','billed') DEFAULT 'draft',
    qc_remarks          TEXT,
    narration           TEXT,
    journal_entry_id    INT UNSIGNED    DEFAULT NULL COMMENT 'Stock JE on acceptance',
    billed_invoice_id   INT UNSIGNED    DEFAULT NULL,
    created_by          INT UNSIGNED    DEFAULT NULL,
    created_at          TIMESTAMP       DEFAULT CURRENT_TIMESTAMP,
    updated_at          TIMESTAMP       DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (company_id)        REFERENCES companies(id),
    FOREIGN KEY (branch_id)         REFERENCES branches(id),
    FOREIGN KEY (supplier_id)       REFERENCES suppliers(id),
    FOREIGN KEY (po_id)             REFERENCES purchase_orders(id),
    FOREIGN KEY (warehouse_id)      REFERENCES warehouses(id),
    FOREIGN KEY (fiscal_year_id)    REFERENCES fiscal_years(id),
    FOREIGN KEY (journal_entry_id)  REFERENCES journal_entries(id),
    UNIQUE KEY uq_grn_number (company_id, grn_number),
    INDEX idx_grn_supplier (supplier_id),
    INDEX idx_grn_date     (grn_date),
    INDEX idx_grn_status   (status)
) ENGINE=InnoDB;

-- ============================================================
-- GRN ITEMS
-- ============================================================
CREATE TABLE IF NOT EXISTS goods_receipt_items (
    id                  INT UNSIGNED    AUTO_INCREMENT PRIMARY KEY,
    grn_id              INT UNSIGNED    NOT NULL,
    po_item_id          INT UNSIGNED    DEFAULT NULL,
    item_id             INT UNSIGNED    NOT NULL,
    description         VARCHAR(500),
    hsn_code            VARCHAR(20)     DEFAULT NULL,
    unit_id             INT UNSIGNED    DEFAULT NULL,
    qty_received        DECIMAL(20,4)   NOT NULL DEFAULT 0,
    qty_accepted        DECIMAL(20,4)   DEFAULT 0,
    qty_rejected        DECIMAL(20,4)   DEFAULT 0,
    reject_reason       VARCHAR(300)    DEFAULT NULL,
    rate                DECIMAL(20,4)   DEFAULT 0,
    taxable_amount      DECIMAL(20,4)   DEFAULT 0,
    tax_category_id     INT UNSIGNED    DEFAULT NULL,
    cgst_rate           DECIMAL(5,2)    DEFAULT 0,
    sgst_rate           DECIMAL(5,2)    DEFAULT 0,
    igst_rate           DECIMAL(5,2)    DEFAULT 0,
    cgst_amount         DECIMAL(20,4)   DEFAULT 0,
    sgst_amount         DECIMAL(20,4)   DEFAULT 0,
    igst_amount         DECIMAL(20,4)   DEFAULT 0,
    total_amount        DECIMAL(20,4)   DEFAULT 0,
    batch_no            VARCHAR(100)    DEFAULT NULL,
    expiry_date         DATE            DEFAULT NULL,
    warehouse_id        INT UNSIGNED    DEFAULT NULL,
    bin_location        VARCHAR(50)     DEFAULT NULL,
    line_order          SMALLINT        DEFAULT 0,
    FOREIGN KEY (grn_id)          REFERENCES goods_receipts(id) ON DELETE CASCADE,
    FOREIGN KEY (po_item_id)      REFERENCES purchase_order_items(id),
    FOREIGN KEY (item_id)         REFERENCES items(id),
    FOREIGN KEY (unit_id)         REFERENCES units(id),
    FOREIGN KEY (tax_category_id) REFERENCES tax_categories(id),
    FOREIGN KEY (warehouse_id)    REFERENCES warehouses(id)
) ENGINE=InnoDB;

-- ============================================================
-- PURCHASE INVOICES (Bills)
-- ============================================================
CREATE TABLE IF NOT EXISTS purchase_invoices (
    id                  INT UNSIGNED    AUTO_INCREMENT PRIMARY KEY,
    company_id          INT UNSIGNED    NOT NULL,
    branch_id           INT UNSIGNED    DEFAULT NULL,
    supplier_id         INT UNSIGNED    NOT NULL,
    grn_id              INT UNSIGNED    DEFAULT NULL COMMENT 'Linked GRN',
    po_id               INT UNSIGNED    DEFAULT NULL COMMENT 'Linked PO',
    warehouse_id        INT UNSIGNED    DEFAULT NULL,
    fiscal_year_id      INT UNSIGNED    NOT NULL,
    invoice_number      VARCHAR(40)     NOT NULL COMMENT 'Our internal bill number',
    invoice_date        DATE            NOT NULL,
    due_date            DATE            DEFAULT NULL,
    supplier_invoice_no VARCHAR(50)     DEFAULT NULL COMMENT 'Supplier invoice number',
    supplier_invoice_date DATE          DEFAULT NULL,
    currency_id         INT UNSIGNED    DEFAULT NULL,
    exchange_rate       DECIMAL(20,8)   DEFAULT 1,
    place_of_supply     VARCHAR(5)      DEFAULT NULL,
    is_igst             TINYINT(1)      DEFAULT 0,
    -- Amounts
    subtotal            DECIMAL(20,4)   DEFAULT 0,
    discount_pct        DECIMAL(5,2)    DEFAULT 0,
    discount_amount     DECIMAL(20,4)   DEFAULT 0,
    taxable_amount      DECIMAL(20,4)   DEFAULT 0,
    cgst_amount         DECIMAL(20,4)   DEFAULT 0,
    sgst_amount         DECIMAL(20,4)   DEFAULT 0,
    igst_amount         DECIMAL(20,4)   DEFAULT 0,
    cess_amount         DECIMAL(20,4)   DEFAULT 0,
    tds_amount          DECIMAL(20,4)   DEFAULT 0,
    other_charges       DECIMAL(20,4)   DEFAULT 0,
    round_off           DECIMAL(10,4)   DEFAULT 0,
    grand_total         DECIMAL(20,4)   DEFAULT 0,
    paid_amount         DECIMAL(20,4)   DEFAULT 0,
    balance_due         DECIMAL(20,4)   DEFAULT 0,
    -- Status
    status              ENUM('draft','posted','partial','paid','cancelled','disputed') DEFAULT 'draft',
    narration           TEXT,
    journal_entry_id    INT UNSIGNED    DEFAULT NULL,
    created_by          INT UNSIGNED    DEFAULT NULL,
    created_at          TIMESTAMP       DEFAULT CURRENT_TIMESTAMP,
    updated_at          TIMESTAMP       DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (company_id)        REFERENCES companies(id),
    FOREIGN KEY (branch_id)         REFERENCES branches(id),
    FOREIGN KEY (supplier_id)       REFERENCES suppliers(id),
    FOREIGN KEY (grn_id)            REFERENCES goods_receipts(id),
    FOREIGN KEY (po_id)             REFERENCES purchase_orders(id),
    FOREIGN KEY (warehouse_id)      REFERENCES warehouses(id),
    FOREIGN KEY (fiscal_year_id)    REFERENCES fiscal_years(id),
    FOREIGN KEY (currency_id)       REFERENCES currencies(id),
    FOREIGN KEY (journal_entry_id)  REFERENCES journal_entries(id),
    UNIQUE KEY uq_pi_number (company_id, invoice_number),
    INDEX idx_pi_supplier  (supplier_id),
    INDEX idx_pi_date      (invoice_date),
    INDEX idx_pi_status    (status),
    INDEX idx_pi_due       (due_date)
) ENGINE=InnoDB;

-- ============================================================
-- PURCHASE INVOICE ITEMS
-- ============================================================
CREATE TABLE IF NOT EXISTS purchase_invoice_items (
    id                  INT UNSIGNED    AUTO_INCREMENT PRIMARY KEY,
    pi_id               INT UNSIGNED    NOT NULL,
    grn_item_id         INT UNSIGNED    DEFAULT NULL,
    po_item_id          INT UNSIGNED    DEFAULT NULL,
    item_id             INT UNSIGNED    NOT NULL,
    description         VARCHAR(500),
    hsn_code            VARCHAR(20)     DEFAULT NULL,
    unit_id             INT UNSIGNED    DEFAULT NULL,
    qty                 DECIMAL(20,4)   NOT NULL DEFAULT 0,
    rate                DECIMAL(20,4)   NOT NULL DEFAULT 0,
    discount_pct        DECIMAL(5,2)    DEFAULT 0,
    discount_amount     DECIMAL(20,4)   DEFAULT 0,
    taxable_amount      DECIMAL(20,4)   DEFAULT 0,
    tax_category_id     INT UNSIGNED    DEFAULT NULL,
    cgst_rate           DECIMAL(5,2)    DEFAULT 0,
    sgst_rate           DECIMAL(5,2)    DEFAULT 0,
    igst_rate           DECIMAL(5,2)    DEFAULT 0,
    cess_rate           DECIMAL(5,2)    DEFAULT 0,
    cgst_amount         DECIMAL(20,4)   DEFAULT 0,
    sgst_amount         DECIMAL(20,4)   DEFAULT 0,
    igst_amount         DECIMAL(20,4)   DEFAULT 0,
    cess_amount         DECIMAL(20,4)   DEFAULT 0,
    total_amount        DECIMAL(20,4)   DEFAULT 0,
    batch_no            VARCHAR(100)    DEFAULT NULL,
    expiry_date         DATE            DEFAULT NULL,
    warehouse_id        INT UNSIGNED    DEFAULT NULL,
    line_order          SMALLINT        DEFAULT 0,
    FOREIGN KEY (pi_id)           REFERENCES purchase_invoices(id) ON DELETE CASCADE,
    FOREIGN KEY (grn_item_id)     REFERENCES goods_receipt_items(id),
    FOREIGN KEY (po_item_id)      REFERENCES purchase_order_items(id),
    FOREIGN KEY (item_id)         REFERENCES items(id),
    FOREIGN KEY (unit_id)         REFERENCES units(id),
    FOREIGN KEY (tax_category_id) REFERENCES tax_categories(id),
    FOREIGN KEY (warehouse_id)    REFERENCES warehouses(id)
) ENGINE=InnoDB;

-- ============================================================
-- DEBIT NOTES (Purchase Returns)
-- ============================================================
CREATE TABLE IF NOT EXISTS debit_notes (
    id                  INT UNSIGNED    AUTO_INCREMENT PRIMARY KEY,
    company_id          INT UNSIGNED    NOT NULL,
    branch_id           INT UNSIGNED    DEFAULT NULL,
    supplier_id         INT UNSIGNED    NOT NULL,
    pi_id               INT UNSIGNED    DEFAULT NULL COMMENT 'Original purchase invoice',
    grn_id              INT UNSIGNED    DEFAULT NULL,
    warehouse_id        INT UNSIGNED    DEFAULT NULL,
    fiscal_year_id      INT UNSIGNED    NOT NULL,
    dn_number           VARCHAR(40)     NOT NULL,
    dn_date             DATE            NOT NULL,
    reason              ENUM('quality','wrong_item','excess_qty','price_diff',
                             'damaged','other') DEFAULT 'other',
    reason_detail       VARCHAR(300)    DEFAULT NULL,
    -- Amounts
    subtotal            DECIMAL(20,4)   DEFAULT 0,
    discount_amount     DECIMAL(20,4)   DEFAULT 0,
    taxable_amount      DECIMAL(20,4)   DEFAULT 0,
    cgst_amount         DECIMAL(20,4)   DEFAULT 0,
    sgst_amount         DECIMAL(20,4)   DEFAULT 0,
    igst_amount         DECIMAL(20,4)   DEFAULT 0,
    cess_amount         DECIMAL(20,4)   DEFAULT 0,
    grand_total         DECIMAL(20,4)   DEFAULT 0,
    -- Settlement
    adjustment_type     ENUM('refund','credit_note','against_future') DEFAULT 'credit_note',
    settled_amount      DECIMAL(20,4)   DEFAULT 0,
    status              ENUM('draft','approved','settled','cancelled') DEFAULT 'draft',
    narration           TEXT,
    journal_entry_id    INT UNSIGNED    DEFAULT NULL,
    created_by          INT UNSIGNED    DEFAULT NULL,
    created_at          TIMESTAMP       DEFAULT CURRENT_TIMESTAMP,
    updated_at          TIMESTAMP       DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (company_id)        REFERENCES companies(id),
    FOREIGN KEY (branch_id)         REFERENCES branches(id),
    FOREIGN KEY (supplier_id)       REFERENCES suppliers(id),
    FOREIGN KEY (pi_id)             REFERENCES purchase_invoices(id),
    FOREIGN KEY (grn_id)            REFERENCES goods_receipts(id),
    FOREIGN KEY (warehouse_id)      REFERENCES warehouses(id),
    FOREIGN KEY (fiscal_year_id)    REFERENCES fiscal_years(id),
    FOREIGN KEY (journal_entry_id)  REFERENCES journal_entries(id),
    UNIQUE KEY uq_dn_number (company_id, dn_number)
) ENGINE=InnoDB;

-- ============================================================
-- DEBIT NOTE ITEMS
-- ============================================================
CREATE TABLE IF NOT EXISTS debit_note_items (
    id                  INT UNSIGNED    AUTO_INCREMENT PRIMARY KEY,
    dn_id               INT UNSIGNED    NOT NULL,
    pi_item_id          INT UNSIGNED    DEFAULT NULL,
    item_id             INT UNSIGNED    NOT NULL,
    description         VARCHAR(500),
    hsn_code            VARCHAR(20)     DEFAULT NULL,
    unit_id             INT UNSIGNED    DEFAULT NULL,
    qty                 DECIMAL(20,4)   NOT NULL DEFAULT 0,
    rate                DECIMAL(20,4)   NOT NULL DEFAULT 0,
    taxable_amount      DECIMAL(20,4)   DEFAULT 0,
    tax_category_id     INT UNSIGNED    DEFAULT NULL,
    cgst_rate           DECIMAL(5,2)    DEFAULT 0,
    sgst_rate           DECIMAL(5,2)    DEFAULT 0,
    igst_rate           DECIMAL(5,2)    DEFAULT 0,
    cgst_amount         DECIMAL(20,4)   DEFAULT 0,
    sgst_amount         DECIMAL(20,4)   DEFAULT 0,
    igst_amount         DECIMAL(20,4)   DEFAULT 0,
    total_amount        DECIMAL(20,4)   DEFAULT 0,
    line_order          SMALLINT        DEFAULT 0,
    FOREIGN KEY (dn_id)           REFERENCES debit_notes(id) ON DELETE CASCADE,
    FOREIGN KEY (pi_item_id)      REFERENCES purchase_invoice_items(id),
    FOREIGN KEY (item_id)         REFERENCES items(id),
    FOREIGN KEY (unit_id)         REFERENCES units(id),
    FOREIGN KEY (tax_category_id) REFERENCES tax_categories(id)
) ENGINE=InnoDB;

-- ============================================================
-- REORDER LEVEL MANAGEMENT
-- ============================================================
CREATE TABLE IF NOT EXISTS reorder_rules (
    id                  INT UNSIGNED    AUTO_INCREMENT PRIMARY KEY,
    company_id          INT UNSIGNED    NOT NULL,
    item_id             INT UNSIGNED    NOT NULL,
    warehouse_id        INT UNSIGNED    DEFAULT NULL COMMENT 'NULL = all warehouses',
    supplier_id         INT UNSIGNED    DEFAULT NULL COMMENT 'Preferred supplier',
    reorder_level       DECIMAL(20,4)   NOT NULL DEFAULT 0 COMMENT 'Trigger point',
    reorder_qty         DECIMAL(20,4)   NOT NULL DEFAULT 0 COMMENT 'Qty to order',
    max_stock_level     DECIMAL(20,4)   DEFAULT 0,
    safety_stock        DECIMAL(20,4)   DEFAULT 0,
    lead_time_days      SMALLINT        DEFAULT 0,
    auto_po             TINYINT(1)      DEFAULT 0 COMMENT '1=auto create draft PO',
    is_active           TINYINT(1)      DEFAULT 1,
    last_checked        TIMESTAMP       NULL,
    last_po_date        DATE            DEFAULT NULL,
    FOREIGN KEY (company_id)  REFERENCES companies(id),
    FOREIGN KEY (item_id)     REFERENCES items(id),
    FOREIGN KEY (warehouse_id) REFERENCES warehouses(id),
    FOREIGN KEY (supplier_id) REFERENCES suppliers(id),
    UNIQUE KEY uq_reorder (company_id, item_id, warehouse_id)
) ENGINE=InnoDB;

-- ============================================================
-- PAYMENT TERMS MASTER
-- ============================================================
CREATE TABLE IF NOT EXISTS payment_terms (
    id              INT UNSIGNED    AUTO_INCREMENT PRIMARY KEY,
    company_id      INT UNSIGNED    NOT NULL,
    name            VARCHAR(80)     NOT NULL,
    days            SMALLINT UNSIGNED DEFAULT 0,
    description     VARCHAR(200),
    FOREIGN KEY (company_id) REFERENCES companies(id)
) ENGINE=InnoDB;

-- Seed common payment terms
INSERT IGNORE INTO payment_terms (company_id, name, days, description)
SELECT 1,'Immediate',0,'Payment due immediately'
UNION ALL SELECT 1,'Net 7',7,'Payment due within 7 days'
UNION ALL SELECT 1,'Net 15',15,'Payment due within 15 days'
UNION ALL SELECT 1,'Net 30',30,'Payment due within 30 days'
UNION ALL SELECT 1,'Net 45',45,'Payment due within 45 days'
UNION ALL SELECT 1,'Net 60',60,'Payment due within 60 days';

-- ============================================================
-- PERFORMANCE INDEXES
-- ============================================================
ALTER TABLE purchase_orders
    ADD INDEX IF NOT EXISTS idx_po_company_date (company_id, po_date DESC);

ALTER TABLE goods_receipts
    ADD INDEX IF NOT EXISTS idx_grn_po (po_id);

ALTER TABLE purchase_invoices
    ADD INDEX IF NOT EXISTS idx_pi_company_date (company_id, invoice_date DESC);

ALTER TABLE stock_ledger
    ADD INDEX IF NOT EXISTS idx_sl_company_date (company_id, transaction_date DESC);

SET FOREIGN_KEY_CHECKS = 1;
