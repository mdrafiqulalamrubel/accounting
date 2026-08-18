-- ============================================================
-- PHASE 8 — Inventory Module SQL
-- New tables: stock_transfers, stock_transfer_items,
--             item_locations, barcode_scans
-- Indexes + seeds for performance
-- ============================================================

USE accounting;

-- ============================================================
-- STOCK TRANSFERS (multi-location)
-- ============================================================
CREATE TABLE IF NOT EXISTS stock_transfers (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  company_id      INT UNSIGNED NOT NULL,
  voucher_no      VARCHAR(40)  NOT NULL,
  transfer_date   DATE         NOT NULL,
  from_warehouse_id INT UNSIGNED NOT NULL,
  to_warehouse_id   INT UNSIGNED NOT NULL,
  narration       TEXT,
  status          ENUM('draft','confirmed','cancelled') DEFAULT 'draft',
  fiscal_year_id  INT UNSIGNED NOT NULL,
  created_by      INT UNSIGNED,
  created_at      TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
  updated_at      TIMESTAMP    DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (company_id)        REFERENCES companies(id),
  FOREIGN KEY (from_warehouse_id) REFERENCES warehouses(id),
  FOREIGN KEY (to_warehouse_id)   REFERENCES warehouses(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS stock_transfer_items (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  transfer_id     INT UNSIGNED NOT NULL,
  item_id         INT UNSIGNED NOT NULL,
  batch_id        INT UNSIGNED DEFAULT NULL,
  unit_id         INT UNSIGNED DEFAULT NULL,
  qty             DECIMAL(20,4) NOT NULL,
  rate            DECIMAL(20,4) DEFAULT 0.0000,
  line_order      SMALLINT UNSIGNED DEFAULT 0,
  notes           VARCHAR(300),
  FOREIGN KEY (transfer_id) REFERENCES stock_transfers(id) ON DELETE CASCADE,
  FOREIGN KEY (item_id)     REFERENCES items(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- STOCK ADJUSTMENTS (for corrections / write-offs)
-- ============================================================
CREATE TABLE IF NOT EXISTS stock_adjustments (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  company_id      INT UNSIGNED NOT NULL,
  voucher_no      VARCHAR(40)  NOT NULL,
  adj_date        DATE         NOT NULL,
  warehouse_id    INT UNSIGNED NOT NULL,
  adj_type        ENUM('write_off','write_in','damage','correction','opening') DEFAULT 'correction',
  narration       TEXT,
  status          ENUM('draft','confirmed','cancelled') DEFAULT 'draft',
  fiscal_year_id  INT UNSIGNED NOT NULL,
  journal_entry_id INT UNSIGNED DEFAULT NULL,
  created_by      INT UNSIGNED,
  created_at      TIMESTAMP    DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS stock_adjustment_items (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  adjustment_id   INT UNSIGNED NOT NULL,
  item_id         INT UNSIGNED NOT NULL,
  batch_id        INT UNSIGNED DEFAULT NULL,
  unit_id         INT UNSIGNED DEFAULT NULL,
  qty_system      DECIMAL(20,4) DEFAULT 0.0000,  -- book quantity
  qty_physical    DECIMAL(20,4) DEFAULT 0.0000,  -- actual count
  variance        DECIMAL(20,4) GENERATED ALWAYS AS (qty_physical - qty_system) STORED,
  rate            DECIMAL(20,4) DEFAULT 0.0000,
  line_order      SMALLINT UNSIGNED DEFAULT 0,
  FOREIGN KEY (adjustment_id) REFERENCES stock_adjustments(id) ON DELETE CASCADE,
  FOREIGN KEY (item_id)       REFERENCES items(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- BARCODE SCANS LOG
-- ============================================================
CREATE TABLE IF NOT EXISTS barcode_scans (
  id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  company_id   INT UNSIGNED NOT NULL,
  barcode      VARCHAR(200) NOT NULL,
  item_id      INT UNSIGNED DEFAULT NULL,
  action       ENUM('lookup','stock_in','stock_out','transfer','adjustment') DEFAULT 'lookup',
  warehouse_id INT UNSIGNED DEFAULT NULL,
  qty          DECIMAL(20,4) DEFAULT 1.0000,
  scan_by      INT UNSIGNED DEFAULT NULL,
  scanned_at   TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (company_id) REFERENCES companies(id),
  FOREIGN KEY (item_id)    REFERENCES items(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- PERFORMANCE INDEXES
-- ============================================================

-- items
ALTER TABLE items
  ADD INDEX IF NOT EXISTS idx_item_company_active  (company_id, is_active),
  ADD INDEX IF NOT EXISTS idx_item_barcode         (barcode),
  ADD INDEX IF NOT EXISTS idx_item_category        (company_id, category_id);

-- stock_ledger
ALTER TABLE stock_ledger
  ADD INDEX IF NOT EXISTS idx_sl_company_item      (company_id, item_id),
  ADD INDEX IF NOT EXISTS idx_sl_warehouse         (company_id, warehouse_id),
  ADD INDEX IF NOT EXISTS idx_sl_date              (company_id, transaction_date),
  ADD INDEX IF NOT EXISTS idx_sl_batch             (batch_id),
  ADD INDEX IF NOT EXISTS idx_sl_ref               (ref_type, ref_id);

-- stock_balance
ALTER TABLE stock_balance
  ADD UNIQUE INDEX IF NOT EXISTS uq_sb_item_wh_batch (company_id, item_id, warehouse_id, batch_id),
  ADD INDEX IF NOT EXISTS idx_sb_item    (company_id, item_id),
  ADD INDEX IF NOT EXISTS idx_sb_wh      (company_id, warehouse_id);

-- item_batches
ALTER TABLE item_batches
  ADD INDEX IF NOT EXISTS idx_batch_item   (company_id, item_id),
  ADD INDEX IF NOT EXISTS idx_batch_expiry (expiry_date);

-- ============================================================
-- VOUCHER SEQUENCES — Phase 8 types
-- ============================================================
INSERT IGNORE INTO voucher_sequences (company_id, branch_id, voucher_type, prefix, last_number, pad_length)
SELECT 1, NULL, 'ST',  'ST-',  0, 5 UNION ALL   -- Stock Transfer
SELECT 1, NULL, 'SA',  'SA-',  0, 5;            -- Stock Adjustment

-- ============================================================
-- DEFAULT WAREHOUSE (if none exists)
-- ============================================================
INSERT IGNORE INTO warehouses (id, company_id, branch_id, name, code, is_active)
VALUES (1, 1, 1, 'Main Warehouse', 'MW', 1);

-- ============================================================
-- ITEM CATEGORIES SEED
-- ============================================================
INSERT IGNORE INTO item_categories (id, company_id, name)
VALUES
  (1, 1, 'General'),
  (2, 1, 'Raw Materials'),
  (3, 1, 'Finished Goods'),
  (4, 1, 'Consumables'),
  (5, 1, 'Services');
