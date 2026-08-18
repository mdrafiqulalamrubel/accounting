-- ============================================================
-- Fixed Assets Module — Database Schema Migration
-- Daffodil AcBook v1.0 — Phase: Fixed Assets
-- Run this SQL in your MySQL database: accounting
-- ============================================================

-- Asset Categories (SLM/WDV rates by category)
CREATE TABLE IF NOT EXISTS `asset_categories` (
  `id`                   INT UNSIGNED    NOT NULL AUTO_INCREMENT,
  `company_id`           INT UNSIGNED    NOT NULL,
  `name`                 VARCHAR(100)    NOT NULL,
  `code`                 VARCHAR(20)     NULL,
  `depreciation_method`  ENUM('SLM','WDV','None') NOT NULL DEFAULT 'SLM',
  `depreciation_rate`    DECIMAL(8,4)    NOT NULL DEFAULT 10.0000 COMMENT 'Annual rate %',
  `useful_life_years`    TINYINT UNSIGNED NOT NULL DEFAULT 5,
  `gl_account_id`        INT UNSIGNED    NULL COMMENT 'Fixed Asset GL Account',
  `dep_expense_account`  INT UNSIGNED    NULL COMMENT 'Depreciation Expense GL',
  `accum_dep_account`    INT UNSIGNED    NULL COMMENT 'Accumulated Depreciation GL',
  `description`          TEXT            NULL,
  `is_active`            TINYINT(1)      NOT NULL DEFAULT 1,
  `created_at`           DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  INDEX `idx_company` (`company_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Fixed Asset Register
CREATE TABLE IF NOT EXISTS `fixed_assets` (
  `id`                     INT UNSIGNED    NOT NULL AUTO_INCREMENT,
  `company_id`             INT UNSIGNED    NOT NULL,
  `asset_code`             VARCHAR(50)     NOT NULL,
  `asset_name`             VARCHAR(200)    NOT NULL,
  `category_id`            INT UNSIGNED    NULL,
  `purchase_date`          DATE            NOT NULL,
  `purchase_cost`          DECIMAL(18,4)   NOT NULL DEFAULT 0,
  `salvage_value`          DECIMAL(18,4)   NOT NULL DEFAULT 0 COMMENT 'Residual value at end of life',
  `useful_life_years`      TINYINT UNSIGNED NOT NULL DEFAULT 5,
  `depreciation_method`    ENUM('SLM','WDV','None') NOT NULL DEFAULT 'SLM',
  `depreciation_rate`      DECIMAL(8,4)    NOT NULL DEFAULT 10.0000,
  `accumulated_depreciation` DECIMAL(18,4) NOT NULL DEFAULT 0,
  `book_value`             DECIMAL(18,4)   NOT NULL DEFAULT 0 COMMENT 'Cost minus Accum Dep',
  `location`               VARCHAR(100)    NULL,
  `serial_number`          VARCHAR(100)    NULL,
  `supplier_id`            INT UNSIGNED    NULL,
  `account_id`             INT UNSIGNED    NULL COMMENT 'GL Account for this asset',
  `narration`              TEXT            NULL,
  `status`                 ENUM('active','disposed','scrapped','sold','donated') NOT NULL DEFAULT 'active',
  `disposal_date`          DATE            NULL,
  `disposal_price`         DECIMAL(18,4)   NULL,
  `disposal_gain_loss`     DECIMAL(18,4)   NULL,
  `disposal_reason`        TEXT            NULL,
  `irn_number`             VARCHAR(100)    NULL,
  `created_at`             DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`             DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_code_company` (`company_id`, `asset_code`),
  INDEX `idx_company_status` (`company_id`, `status`),
  INDEX `idx_category` (`category_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Depreciation Log (one row per depreciation run)
CREATE TABLE IF NOT EXISTS `asset_depreciation_log` (
  `id`                  INT UNSIGNED    NOT NULL AUTO_INCREMENT,
  `asset_id`            INT UNSIGNED    NOT NULL,
  `company_id`          INT UNSIGNED    NOT NULL,
  `depreciation_date`   DATE            NOT NULL,
  `amount`              DECIMAL(18,4)   NOT NULL,
  `method`              VARCHAR(10)     NOT NULL,
  `journal_entry_id`    INT UNSIGNED    NULL COMMENT 'Linked JE',
  `narration`           VARCHAR(255)    NULL,
  `created_at`          DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  INDEX `idx_asset` (`asset_id`),
  INDEX `idx_company_date` (`company_id`, `depreciation_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================
-- Sales Returns Table
-- ============================================================
CREATE TABLE IF NOT EXISTS `sales_returns` (
  `id`             INT UNSIGNED    NOT NULL AUTO_INCREMENT,
  `company_id`     INT UNSIGNED    NOT NULL,
  `return_no`      VARCHAR(50)     NOT NULL,
  `party_id`       INT UNSIGNED    NULL COMMENT 'Customer',
  `invoice_id`     INT UNSIGNED    NULL COMMENT 'Original Sales Invoice',
  `invoice_no`     VARCHAR(50)     NULL,
  `return_date`    DATE            NOT NULL,
  `return_type`    VARCHAR(30)     NOT NULL DEFAULT 'sales_return',
  `return_reason`  VARCHAR(50)     NULL,
  `warehouse_id`   INT UNSIGNED    NULL,
  `total_amount`   DECIMAL(18,4)   NOT NULL DEFAULT 0,
  `tax_amount`     DECIMAL(18,4)   NOT NULL DEFAULT 0,
  `narration`      TEXT            NULL,
  `status`         ENUM('draft','posted','cancelled') NOT NULL DEFAULT 'draft',
  `journal_entry_id` INT UNSIGNED  NULL,
  `created_by`     INT UNSIGNED    NULL,
  `created_at`     DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  INDEX `idx_company_date` (`company_id`, `return_date`),
  INDEX `idx_party` (`party_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `sales_return_lines` (
  `id`         INT UNSIGNED    NOT NULL AUTO_INCREMENT,
  `return_id`  INT UNSIGNED    NOT NULL,
  `item_id`    INT UNSIGNED    NULL,
  `qty`        DECIMAL(14,4)   NOT NULL DEFAULT 0,
  `unit_id`    INT UNSIGNED    NULL,
  `rate`       DECIMAL(14,4)   NOT NULL DEFAULT 0,
  `amount`     DECIMAL(18,4)   NOT NULL DEFAULT 0,
  `tax_amount` DECIMAL(14,4)   NOT NULL DEFAULT 0,
  `narration`  VARCHAR(255)    NULL,
  PRIMARY KEY (`id`),
  INDEX `idx_return` (`return_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================
-- E-Way Bills Table
-- ============================================================
CREATE TABLE IF NOT EXISTS `eway_bills` (
  `id`              INT UNSIGNED    NOT NULL AUTO_INCREMENT,
  `company_id`      INT UNSIGNED    NOT NULL,
  `ewb_no`          VARCHAR(20)     NOT NULL,
  `invoice_id`      INT UNSIGNED    NULL,
  `invoice_no`      VARCHAR(50)     NULL,
  `party_id`        INT UNSIGNED    NULL,
  `generated_date`  DATE            NOT NULL,
  `valid_until`     DATE            NULL,
  `from_place`      VARCHAR(100)    NULL,
  `to_place`        VARCHAR(100)    NULL,
  `transport_mode`  VARCHAR(20)     NULL DEFAULT 'Road',
  `vehicle_no`      VARCHAR(20)     NULL,
  `total_value`     DECIMAL(18,4)   NULL,
  `status`          ENUM('active','cancelled','expired') NOT NULL DEFAULT 'active',
  `created_at`      DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  INDEX `idx_company` (`company_id`),
  INDEX `idx_ewb_no` (`ewb_no`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================
-- Designations Table (HR)
-- ============================================================
CREATE TABLE IF NOT EXISTS `designations` (
  `id`            INT UNSIGNED    NOT NULL AUTO_INCREMENT,
  `company_id`    INT UNSIGNED    NOT NULL,
  `name`          VARCHAR(100)    NOT NULL,
  `department_id` INT UNSIGNED    NULL,
  `grade`         VARCHAR(30)     NULL,
  `is_active`     TINYINT(1)      NOT NULL DEFAULT 1,
  `created_at`    DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  INDEX `idx_company` (`company_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================
-- Item Categories Table (if not exists)
-- ============================================================
CREATE TABLE IF NOT EXISTS `item_categories` (
  `id`          INT UNSIGNED    NOT NULL AUTO_INCREMENT,
  `company_id`  INT UNSIGNED    NOT NULL,
  `name`        VARCHAR(100)    NOT NULL,
  `parent_id`   INT UNSIGNED    NULL,
  `code`        VARCHAR(20)     NULL,
  `description` TEXT            NULL,
  `is_active`   TINYINT(1)      NOT NULL DEFAULT 1,
  `created_at`  DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  INDEX `idx_company` (`company_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================
-- Add IRN columns to sales_invoices if not exist
-- ============================================================
ALTER TABLE `sales_invoices`
  ADD COLUMN IF NOT EXISTS `irn_number`  VARCHAR(64)  NULL AFTER `narration`,
  ADD COLUMN IF NOT EXISTS `ack_number`  VARCHAR(20)  NULL AFTER `irn_number`,
  ADD COLUMN IF NOT EXISTS `ack_date`    DATE         NULL AFTER `ack_number`,
  ADD COLUMN IF NOT EXISTS `irn_status`  VARCHAR(20)  NULL AFTER `ack_date`;

-- ============================================================
-- Insert default asset categories
-- (Run for each company if needed — update company_id)
-- ============================================================
-- INSERT INTO asset_categories (company_id, name, depreciation_method, depreciation_rate, useful_life_years) VALUES
-- (1, 'Computers & IT Equipment', 'WDV', 40, 3),
-- (1, 'Office Furniture', 'SLM', 10, 10),
-- (1, 'Plant & Machinery', 'WDV', 15, 10),
-- (1, 'Vehicles', 'WDV', 15, 8),
-- (1, 'Buildings', 'SLM', 2, 50),
-- (1, 'Land', 'None', 0, 0);

SELECT 'Fixed Assets Schema Migration Complete!' AS status;
