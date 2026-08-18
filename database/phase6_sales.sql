-- ============================================================
-- PHASE 6 — Sales Module SQL
-- New tables: price_lists, price_list_items, credit_notes, credit_note_items
-- Indexes for performance
-- ============================================================

USE accounting;

-- ============================================================
-- PRICE LISTS
-- ============================================================
CREATE TABLE IF NOT EXISTS price_lists (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  company_id    INT UNSIGNED NOT NULL,
  name          VARCHAR(120) NOT NULL,
  currency_id   INT UNSIGNED DEFAULT NULL,
  discount_pct  DECIMAL(5,2) DEFAULT 0.00,
  valid_from    DATE DEFAULT NULL,
  valid_to      DATE DEFAULT NULL,
  is_active     TINYINT(1) DEFAULT 1,
  notes         TEXT,
  created_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (company_id)  REFERENCES companies(id) ON DELETE CASCADE,
  FOREIGN KEY (currency_id) REFERENCES currencies(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Price list items (item-level overrides)
CREATE TABLE IF NOT EXISTS price_list_items (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  price_list_id INT UNSIGNED NOT NULL,
  item_id       INT UNSIGNED NOT NULL,
  rate          DECIMAL(20,4) NOT NULL DEFAULT 0.0000,
  discount_pct  DECIMAL(5,2)  DEFAULT 0.00,
  min_qty       DECIMAL(20,4) DEFAULT 0.0000,
  FOREIGN KEY (price_list_id) REFERENCES price_lists(id) ON DELETE CASCADE,
  FOREIGN KEY (item_id)       REFERENCES items(id) ON DELETE CASCADE,
  UNIQUE KEY uq_pli (price_list_id, item_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- CREDIT NOTES (Sales Returns)
-- ============================================================
CREATE TABLE IF NOT EXISTS credit_notes (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  company_id      INT UNSIGNED NOT NULL,
  branch_id       INT UNSIGNED DEFAULT NULL,
  voucher_no      VARCHAR(40)  NOT NULL,
  cn_date         DATE         NOT NULL,
  party_id        INT UNSIGNED NOT NULL,
  ref_invoice_id  INT UNSIGNED DEFAULT NULL,   -- original invoice
  fiscal_year_id  INT UNSIGNED NOT NULL,
  reason          VARCHAR(300),
  narration       TEXT,
  subtotal        DECIMAL(20,4) DEFAULT 0.0000,
  discount_amount DECIMAL(20,4) DEFAULT 0.0000,
  total_tax       DECIMAL(20,4) DEFAULT 0.0000,
  grand_total     DECIMAL(20,4) DEFAULT 0.0000,
  status          ENUM('draft','confirmed','cancelled') DEFAULT 'draft',
  journal_entry_id INT UNSIGNED DEFAULT NULL,
  created_by      INT UNSIGNED,
  created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (company_id)      REFERENCES companies(id),
  FOREIGN KEY (party_id)        REFERENCES parties(id),
  FOREIGN KEY (fiscal_year_id)  REFERENCES fiscal_years(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS credit_note_items (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  credit_note_id  INT UNSIGNED NOT NULL,
  item_id         INT UNSIGNED NOT NULL,
  description     VARCHAR(500),
  unit_id         INT UNSIGNED DEFAULT NULL,
  qty             DECIMAL(20,4) DEFAULT 1.0000,
  rate            DECIMAL(20,4) DEFAULT 0.0000,
  discount_pct    DECIMAL(5,2)  DEFAULT 0.00,
  discount_amount DECIMAL(20,4) DEFAULT 0.0000,
  taxable_amount  DECIMAL(20,4) DEFAULT 0.0000,
  tax_amount      DECIMAL(20,4) DEFAULT 0.0000,
  total_amount    DECIMAL(20,4) DEFAULT 0.0000,
  line_order      SMALLINT UNSIGNED DEFAULT 0,
  FOREIGN KEY (credit_note_id) REFERENCES credit_notes(id) ON DELETE CASCADE,
  FOREIGN KEY (item_id)        REFERENCES items(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- VOUCHER SEQUENCES — seed Phase 6 types
-- ============================================================
INSERT IGNORE INTO voucher_sequences (company_id, branch_id, voucher_type, prefix, last_number, pad_length)
SELECT 1, NULL, 'SI',  'SI-',  0, 5 UNION ALL   -- Sales Invoice
SELECT 1, NULL, 'SO',  'SO-',  0, 5 UNION ALL   -- Sales Order
SELECT 1, NULL, 'DN',  'DN-',  0, 5 UNION ALL   -- Delivery Note
SELECT 1, NULL, 'CN',  'CN-',  0, 5;            -- Credit Note

-- ============================================================
-- PERFORMANCE INDEXES
-- ============================================================
ALTER TABLE invoices
  ADD INDEX IF NOT EXISTS idx_inv_company_type   (company_id, invoice_type),
  ADD INDEX IF NOT EXISTS idx_inv_party          (party_id),
  ADD INDEX IF NOT EXISTS idx_inv_date           (invoice_date),
  ADD INDEX IF NOT EXISTS idx_inv_status         (status),
  ADD INDEX IF NOT EXISTS idx_inv_ref            (ref_invoice_id);

ALTER TABLE invoice_items
  ADD INDEX IF NOT EXISTS idx_ii_invoice (invoice_id),
  ADD INDEX IF NOT EXISTS idx_ii_item    (item_id);

ALTER TABLE invoice_payments
  ADD INDEX IF NOT EXISTS idx_ip_invoice (invoice_id),
  ADD INDEX IF NOT EXISTS idx_ip_company (company_id);

ALTER TABLE parties
  ADD INDEX IF NOT EXISTS idx_party_type   (company_id, party_type),
  ADD INDEX IF NOT EXISTS idx_party_active (company_id, is_active);

ALTER TABLE credit_notes
  ADD INDEX IF NOT EXISTS idx_cn_company (company_id),
  ADD INDEX IF NOT EXISTS idx_cn_party   (party_id),
  ADD INDEX IF NOT EXISTS idx_cn_status  (status);

-- ============================================================
-- OPTIONAL SEED: Default Price List
-- ============================================================
INSERT IGNORE INTO price_lists (company_id, name, is_active)
  VALUES (1, 'Standard Price List', 1);
