-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Jun 10, 2026 at 08:38 AM
-- Server version: 10.4.32-MariaDB
-- PHP Version: 8.2.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `accounting`
--

-- --------------------------------------------------------

--
-- Table structure for table `account_types`
--

CREATE TABLE `account_types` (
  `id` int(10) UNSIGNED NOT NULL,
  `name` varchar(80) NOT NULL,
  `code` varchar(20) NOT NULL,
  `normal_balance` enum('debit','credit') NOT NULL,
  `affects_bs` tinyint(1) DEFAULT 0,
  `affects_pl` tinyint(1) DEFAULT 0,
  `affects_trading` tinyint(1) DEFAULT 0,
  `sort_order` tinyint(3) UNSIGNED DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `account_types`
--

INSERT INTO `account_types` (`id`, `name`, `code`, `normal_balance`, `affects_bs`, `affects_pl`, `affects_trading`, `sort_order`) VALUES
(1, 'Asset', 'ASSET', 'debit', 1, 0, 0, 1),
(2, 'Liability', 'LIABILITY', 'credit', 1, 0, 0, 2),
(3, 'Equity', 'EQUITY', 'credit', 1, 0, 0, 3),
(4, 'Income', 'INCOME', 'credit', 0, 1, 1, 4),
(5, 'Cost of Goods Sold', 'COGS', 'debit', 0, 1, 1, 5),
(6, 'Expense', 'EXPENSE', 'debit', 0, 1, 0, 6),
(7, 'Bank', 'BANK', 'debit', 1, 0, 0, 7),
(8, 'Cash', 'CASH', 'debit', 1, 0, 0, 8);

-- --------------------------------------------------------

--
-- Table structure for table `asset_categories`
--

CREATE TABLE `asset_categories` (
  `id` int(10) UNSIGNED NOT NULL,
  `company_id` int(10) UNSIGNED NOT NULL,
  `name` varchar(120) NOT NULL,
  `depreciation_method` enum('straight_line','declining_balance','none') DEFAULT 'straight_line',
  `useful_life_years` decimal(5,2) DEFAULT 5.00,
  `salvage_percent` decimal(5,2) DEFAULT 0.00,
  `asset_account_id` int(10) UNSIGNED DEFAULT NULL,
  `dep_account_id` int(10) UNSIGNED DEFAULT NULL,
  `acc_dep_account_id` int(10) UNSIGNED DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `asset_depreciation_log`
--

CREATE TABLE `asset_depreciation_log` (
  `id` int(10) UNSIGNED NOT NULL,
  `asset_id` int(10) UNSIGNED NOT NULL,
  `dep_date` date NOT NULL,
  `amount` decimal(20,4) NOT NULL,
  `book_value_after` decimal(20,4) DEFAULT NULL,
  `journal_entry_id` int(10) UNSIGNED DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `attendance`
--

CREATE TABLE `attendance` (
  `id` int(10) UNSIGNED NOT NULL,
  `company_id` int(10) UNSIGNED NOT NULL,
  `employee_id` int(10) UNSIGNED NOT NULL,
  `att_date` date NOT NULL,
  `status` enum('present','absent','half_day','leave','holiday','weekly_off') NOT NULL,
  `in_time` time DEFAULT NULL,
  `out_time` time DEFAULT NULL,
  `overtime_hrs` decimal(5,2) DEFAULT 0.00,
  `remarks` varchar(200) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `audit_log`
--

CREATE TABLE `audit_log` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `company_id` int(10) UNSIGNED DEFAULT NULL,
  `user_id` int(10) UNSIGNED DEFAULT NULL,
  `action` varchar(50) DEFAULT NULL,
  `table_name` varchar(60) DEFAULT NULL,
  `record_id` int(10) UNSIGNED DEFAULT NULL,
  `old_values` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`old_values`)),
  `new_values` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`new_values`)),
  `ip_address` varchar(45) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `backup_log`
--

CREATE TABLE `backup_log` (
  `id` int(10) UNSIGNED NOT NULL,
  `company_id` int(10) UNSIGNED NOT NULL,
  `filename` varchar(255) DEFAULT NULL,
  `file_size` int(10) UNSIGNED DEFAULT NULL,
  `backup_type` enum('manual','scheduled','auto') DEFAULT 'manual',
  `status` enum('success','failed') DEFAULT 'success',
  `notes` text DEFAULT NULL,
  `created_by` int(10) UNSIGNED DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `bank_reconciliations`
--

CREATE TABLE `bank_reconciliations` (
  `id` int(10) UNSIGNED NOT NULL,
  `company_id` int(10) UNSIGNED NOT NULL,
  `account_id` int(10) UNSIGNED NOT NULL,
  `period_start` date NOT NULL,
  `period_end` date NOT NULL,
  `statement_balance` decimal(20,4) DEFAULT NULL,
  `book_balance` decimal(20,4) DEFAULT NULL,
  `status` enum('open','reconciled') DEFAULT 'open',
  `notes` text DEFAULT NULL,
  `created_by` int(10) UNSIGNED DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `bank_reconciliation_items`
--

CREATE TABLE `bank_reconciliation_items` (
  `id` int(10) UNSIGNED NOT NULL,
  `reconciliation_id` int(10) UNSIGNED NOT NULL,
  `journal_line_id` int(10) UNSIGNED NOT NULL,
  `is_cleared` tinyint(1) DEFAULT 0,
  `cleared_date` date DEFAULT NULL,
  `statement_ref` varchar(100) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `barcode_scans`
--

CREATE TABLE `barcode_scans` (
  `id` int(10) UNSIGNED NOT NULL,
  `company_id` int(10) UNSIGNED NOT NULL,
  `barcode` varchar(200) NOT NULL,
  `item_id` int(10) UNSIGNED DEFAULT NULL,
  `action` enum('lookup','stock_in','stock_out','transfer','adjustment') DEFAULT 'lookup',
  `warehouse_id` int(10) UNSIGNED DEFAULT NULL,
  `qty` decimal(20,4) DEFAULT 1.0000,
  `scan_by` int(10) UNSIGNED DEFAULT NULL,
  `scanned_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `bom_headers`
--

CREATE TABLE `bom_headers` (
  `id` int(10) UNSIGNED NOT NULL,
  `company_id` int(10) UNSIGNED NOT NULL,
  `finished_item_id` int(10) UNSIGNED NOT NULL,
  `bom_code` varchar(30) DEFAULT NULL,
  `qty_produced` decimal(20,4) NOT NULL DEFAULT 1.0000,
  `unit_id` int(10) UNSIGNED DEFAULT NULL,
  `bom_type` enum('standard','custom') DEFAULT 'standard',
  `is_active` tinyint(1) DEFAULT 1,
  `version` varchar(20) DEFAULT '1.0',
  `notes` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `bom_items`
--

CREATE TABLE `bom_items` (
  `id` int(10) UNSIGNED NOT NULL,
  `bom_id` int(10) UNSIGNED NOT NULL,
  `item_id` int(10) UNSIGNED NOT NULL,
  `qty` decimal(20,4) NOT NULL,
  `unit_id` int(10) UNSIGNED DEFAULT NULL,
  `waste_pct` decimal(5,2) DEFAULT 0.00,
  `is_optional` tinyint(1) DEFAULT 0,
  `sequence` smallint(5) UNSIGNED DEFAULT 0,
  `notes` varchar(200) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `branches`
--

CREATE TABLE `branches` (
  `id` int(10) UNSIGNED NOT NULL,
  `company_id` int(10) UNSIGNED NOT NULL,
  `name` varchar(200) NOT NULL,
  `code` varchar(20) DEFAULT NULL,
  `address` text DEFAULT NULL,
  `phone` varchar(30) DEFAULT NULL,
  `is_head` tinyint(1) DEFAULT 0,
  `is_active` tinyint(1) DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `branches`
--

INSERT INTO `branches` (`id`, `company_id`, `name`, `code`, `address`, `phone`, `is_head`, `is_active`, `created_at`) VALUES
(1, 1, 'Head Office', 'HO', NULL, NULL, 1, 1, '2026-06-10 05:58:21'),
(2, 1, 'Head Office', 'HO', NULL, NULL, 1, 1, '2026-06-10 06:24:41');

-- --------------------------------------------------------

--
-- Table structure for table `budgets`
--

CREATE TABLE `budgets` (
  `id` int(10) UNSIGNED NOT NULL,
  `company_id` int(10) UNSIGNED NOT NULL,
  `fiscal_year_id` int(10) UNSIGNED NOT NULL,
  `name` varchar(120) NOT NULL,
  `budget_type` enum('account','cost_centre') DEFAULT 'account',
  `period_type` enum('monthly','quarterly','yearly') DEFAULT 'monthly',
  `status` enum('draft','approved') DEFAULT 'draft',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `budget_lines`
--

CREATE TABLE `budget_lines` (
  `id` int(10) UNSIGNED NOT NULL,
  `budget_id` int(10) UNSIGNED NOT NULL,
  `account_id` int(10) UNSIGNED DEFAULT NULL,
  `cost_centre_id` int(10) UNSIGNED DEFAULT NULL,
  `period_month` tinyint(3) UNSIGNED DEFAULT NULL,
  `period_quarter` tinyint(3) UNSIGNED DEFAULT NULL,
  `amount` decimal(20,4) NOT NULL,
  `notes` varchar(200) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `chart_of_accounts`
--

CREATE TABLE `chart_of_accounts` (
  `id` int(10) UNSIGNED NOT NULL,
  `company_id` int(10) UNSIGNED NOT NULL,
  `parent_id` int(10) UNSIGNED DEFAULT NULL,
  `account_type_id` int(10) UNSIGNED NOT NULL,
  `code` varchar(30) NOT NULL,
  `name` varchar(200) NOT NULL,
  `description` text DEFAULT NULL,
  `level` tinyint(3) UNSIGNED DEFAULT 1,
  `is_group` tinyint(1) DEFAULT 0,
  `is_bank` tinyint(1) DEFAULT 0,
  `is_cash` tinyint(1) DEFAULT 0,
  `bank_name` varchar(120) DEFAULT NULL,
  `bank_account_no` varchar(60) DEFAULT NULL,
  `opening_balance` decimal(20,4) DEFAULT 0.0000,
  `ob_type` enum('debit','credit') DEFAULT 'debit',
  `currency_id` int(10) UNSIGNED DEFAULT NULL,
  `is_active` tinyint(1) DEFAULT 1,
  `sort_order` int(10) UNSIGNED DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `chart_of_accounts`
--

INSERT INTO `chart_of_accounts` (`id`, `company_id`, `parent_id`, `account_type_id`, `code`, `name`, `description`, `level`, `is_group`, `is_bank`, `is_cash`, `bank_name`, `bank_account_no`, `opening_balance`, `ob_type`, `currency_id`, `is_active`, `sort_order`, `created_at`, `updated_at`) VALUES
(1, 1, NULL, 1, '1000', 'Current Assets', NULL, 1, 1, 0, 0, NULL, NULL, 0.0000, 'debit', NULL, 1, 10, '2026-06-10 06:13:49', '2026-06-10 06:13:49'),
(2, 1, NULL, 8, '1010', 'Cash in Hand (Main)', NULL, 1, 0, 0, 1, NULL, NULL, 0.0000, 'debit', NULL, 1, 11, '2026-06-10 06:13:49', '2026-06-10 06:13:49'),
(3, 1, NULL, 8, '1011', 'Cash in Hand (Petty Cash)', NULL, 1, 0, 0, 1, NULL, NULL, 0.0000, 'debit', NULL, 1, 12, '2026-06-10 06:13:49', '2026-06-10 06:13:49'),
(4, 1, NULL, 7, '1020', 'Bank Accounts', NULL, 1, 1, 0, 0, NULL, NULL, 0.0000, 'debit', NULL, 1, 13, '2026-06-10 06:13:49', '2026-06-10 06:13:49'),
(5, 1, NULL, 7, '1021', 'Current Account - Standard Chartered', NULL, 1, 0, 1, 0, NULL, NULL, 0.0000, 'debit', NULL, 1, 14, '2026-06-10 06:13:49', '2026-06-10 06:13:49'),
(6, 1, NULL, 7, '1022', 'Current Account - Dutch Bangla', NULL, 1, 0, 1, 0, NULL, NULL, 0.0000, 'debit', NULL, 1, 15, '2026-06-10 06:13:49', '2026-06-10 06:13:49'),
(7, 1, NULL, 7, '1023', 'Savings Account', NULL, 1, 0, 1, 0, NULL, NULL, 0.0000, 'debit', NULL, 1, 16, '2026-06-10 06:13:49', '2026-06-10 06:13:49'),
(8, 1, NULL, 1, '1030', 'Accounts Receivable', NULL, 1, 1, 0, 0, NULL, NULL, 0.0000, 'debit', NULL, 1, 17, '2026-06-10 06:13:49', '2026-06-10 06:13:49'),
(9, 1, NULL, 1, '1031', 'Sundry Debtors', NULL, 1, 0, 0, 0, NULL, NULL, 0.0000, 'debit', NULL, 1, 18, '2026-06-10 06:13:49', '2026-06-10 06:13:49'),
(10, 1, NULL, 1, '1040', 'Inventory / Stock', NULL, 1, 0, 0, 0, NULL, NULL, 0.0000, 'debit', NULL, 1, 19, '2026-06-10 06:13:49', '2026-06-10 06:13:49'),
(11, 1, NULL, 1, '1050', 'Prepaid Expenses', NULL, 1, 0, 0, 0, NULL, NULL, 0.0000, 'debit', NULL, 1, 20, '2026-06-10 06:13:49', '2026-06-10 06:13:49'),
(12, 1, NULL, 1, '1060', 'Advances to Suppliers', NULL, 1, 0, 0, 0, NULL, NULL, 0.0000, 'debit', NULL, 1, 21, '2026-06-10 06:13:49', '2026-06-10 06:13:49'),
(13, 1, NULL, 1, '1070', 'Accrued Income', NULL, 1, 0, 0, 0, NULL, NULL, 0.0000, 'debit', NULL, 1, 22, '2026-06-10 06:13:49', '2026-06-10 06:13:49'),
(14, 1, NULL, 1, '1080', 'Deposits', NULL, 1, 0, 0, 0, NULL, NULL, 0.0000, 'debit', NULL, 1, 23, '2026-06-10 06:13:49', '2026-06-10 06:13:49'),
(15, 1, NULL, 1, '1090', 'Short Term Investments', NULL, 1, 0, 0, 0, NULL, NULL, 0.0000, 'debit', NULL, 1, 24, '2026-06-10 06:13:49', '2026-06-10 06:13:49'),
(16, 1, NULL, 1, '1100', 'Fixed Assets', NULL, 1, 1, 0, 0, NULL, NULL, 0.0000, 'debit', NULL, 1, 30, '2026-06-10 06:13:49', '2026-06-10 06:13:49'),
(17, 1, NULL, 1, '1110', 'Land & Building', NULL, 1, 0, 0, 0, NULL, NULL, 0.0000, 'debit', NULL, 1, 31, '2026-06-10 06:13:49', '2026-06-10 06:13:49'),
(18, 1, NULL, 1, '1120', 'Furniture & Fixtures', NULL, 1, 0, 0, 0, NULL, NULL, 0.0000, 'debit', NULL, 1, 32, '2026-06-10 06:13:49', '2026-06-10 06:13:49'),
(19, 1, NULL, 1, '1130', 'Office Equipment', NULL, 1, 0, 0, 0, NULL, NULL, 0.0000, 'debit', NULL, 1, 33, '2026-06-10 06:13:49', '2026-06-10 06:13:49'),
(20, 1, NULL, 1, '1140', 'Computers & IT Equipment', NULL, 1, 0, 0, 0, NULL, NULL, 0.0000, 'debit', NULL, 1, 34, '2026-06-10 06:13:49', '2026-06-10 06:13:49'),
(21, 1, NULL, 1, '1150', 'Vehicles', NULL, 1, 0, 0, 0, NULL, NULL, 0.0000, 'debit', NULL, 1, 35, '2026-06-10 06:13:49', '2026-06-10 06:13:49'),
(22, 1, NULL, 1, '1160', 'Plant & Machinery', NULL, 1, 0, 0, 0, NULL, NULL, 0.0000, 'debit', NULL, 1, 36, '2026-06-10 06:13:49', '2026-06-10 06:13:49'),
(23, 1, NULL, 1, '1170', 'Accumulated Depreciation - Land & Building', NULL, 1, 0, 0, 0, NULL, NULL, 0.0000, 'credit', NULL, 1, 37, '2026-06-10 06:13:49', '2026-06-10 06:13:49'),
(24, 1, NULL, 1, '1171', 'Accumulated Depreciation - Furniture', NULL, 1, 0, 0, 0, NULL, NULL, 0.0000, 'credit', NULL, 1, 38, '2026-06-10 06:13:49', '2026-06-10 06:13:49'),
(25, 1, NULL, 1, '1172', 'Accumulated Depreciation - Equipment', NULL, 1, 0, 0, 0, NULL, NULL, 0.0000, 'credit', NULL, 1, 39, '2026-06-10 06:13:49', '2026-06-10 06:13:49'),
(26, 1, NULL, 1, '1173', 'Accumulated Depreciation - Computers', NULL, 1, 0, 0, 0, NULL, NULL, 0.0000, 'credit', NULL, 1, 40, '2026-06-10 06:13:49', '2026-06-10 06:13:49'),
(27, 1, NULL, 1, '1174', 'Accumulated Depreciation - Vehicles', NULL, 1, 0, 0, 0, NULL, NULL, 0.0000, 'credit', NULL, 1, 41, '2026-06-10 06:13:49', '2026-06-10 06:13:49'),
(28, 1, NULL, 2, '2000', 'Current Liabilities', NULL, 1, 1, 0, 0, NULL, NULL, 0.0000, 'credit', NULL, 1, 50, '2026-06-10 06:13:49', '2026-06-10 06:13:49'),
(29, 1, NULL, 2, '2010', 'Accounts Payable', NULL, 1, 1, 0, 0, NULL, NULL, 0.0000, 'credit', NULL, 1, 51, '2026-06-10 06:13:49', '2026-06-10 06:13:49'),
(30, 1, NULL, 2, '2011', 'Sundry Creditors', NULL, 1, 0, 0, 0, NULL, NULL, 0.0000, 'credit', NULL, 1, 52, '2026-06-10 06:13:49', '2026-06-10 06:13:49'),
(31, 1, NULL, 2, '2020', 'Accrued Expenses', NULL, 1, 0, 0, 0, NULL, NULL, 0.0000, 'credit', NULL, 1, 53, '2026-06-10 06:13:49', '2026-06-10 06:13:49'),
(32, 1, NULL, 2, '2030', 'Unearned Revenue', NULL, 1, 0, 0, 0, NULL, NULL, 0.0000, 'credit', NULL, 1, 54, '2026-06-10 06:13:49', '2026-06-10 06:13:49'),
(33, 1, NULL, 2, '2040', 'Salary Payable', NULL, 1, 0, 0, 0, NULL, NULL, 0.0000, 'credit', NULL, 1, 55, '2026-06-10 06:13:49', '2026-06-10 06:13:49'),
(34, 1, NULL, 2, '2050', 'Tax Payable', NULL, 1, 1, 0, 0, NULL, NULL, 0.0000, 'credit', NULL, 1, 56, '2026-06-10 06:13:49', '2026-06-10 06:13:49'),
(35, 1, NULL, 2, '2051', 'Income Tax Payable', NULL, 1, 0, 0, 0, NULL, NULL, 0.0000, 'credit', NULL, 1, 57, '2026-06-10 06:13:49', '2026-06-10 06:13:49'),
(36, 1, NULL, 2, '2052', 'VAT Payable', NULL, 1, 0, 0, 0, NULL, NULL, 0.0000, 'credit', NULL, 1, 58, '2026-06-10 06:13:49', '2026-06-10 06:13:49'),
(37, 1, NULL, 2, '2053', 'GST Payable', NULL, 1, 0, 0, 0, NULL, NULL, 0.0000, 'credit', NULL, 1, 59, '2026-06-10 06:13:49', '2026-06-10 06:13:49'),
(38, 1, NULL, 2, '2060', 'Short Term Loans', NULL, 1, 0, 0, 0, NULL, NULL, 0.0000, 'credit', NULL, 1, 60, '2026-06-10 06:13:49', '2026-06-10 06:13:49'),
(39, 1, NULL, 2, '2070', 'Bank Overdraft', NULL, 1, 0, 0, 0, NULL, NULL, 0.0000, 'credit', NULL, 1, 61, '2026-06-10 06:13:49', '2026-06-10 06:13:49'),
(40, 1, NULL, 2, '2100', 'Long Term Liabilities', NULL, 1, 1, 0, 0, NULL, NULL, 0.0000, 'credit', NULL, 1, 70, '2026-06-10 06:13:49', '2026-06-10 06:13:49'),
(41, 1, NULL, 2, '2110', 'Long Term Loans', NULL, 1, 0, 0, 0, NULL, NULL, 0.0000, 'credit', NULL, 1, 71, '2026-06-10 06:13:49', '2026-06-10 06:13:49'),
(42, 1, NULL, 2, '2120', 'Deferred Tax Liabilities', NULL, 1, 0, 0, 0, NULL, NULL, 0.0000, 'credit', NULL, 1, 72, '2026-06-10 06:13:49', '2026-06-10 06:13:49'),
(43, 1, NULL, 3, '3000', 'Shareholders Equity', NULL, 1, 1, 0, 0, NULL, NULL, 0.0000, 'credit', NULL, 1, 80, '2026-06-10 06:13:49', '2026-06-10 06:13:49'),
(44, 1, NULL, 3, '3010', 'Share Capital', NULL, 1, 0, 0, 0, NULL, NULL, 0.0000, 'credit', NULL, 1, 81, '2026-06-10 06:13:49', '2026-06-10 06:13:49'),
(45, 1, NULL, 3, '3020', 'Retained Earnings', NULL, 1, 0, 0, 0, NULL, NULL, 0.0000, 'credit', NULL, 1, 82, '2026-06-10 06:13:49', '2026-06-10 06:13:49'),
(46, 1, NULL, 3, '3030', 'General Reserve', NULL, 1, 0, 0, 0, NULL, NULL, 0.0000, 'credit', NULL, 1, 83, '2026-06-10 06:13:49', '2026-06-10 06:13:49'),
(47, 1, NULL, 3, '3040', 'Capital Reserve', NULL, 1, 0, 0, 0, NULL, NULL, 0.0000, 'credit', NULL, 1, 84, '2026-06-10 06:13:49', '2026-06-10 06:13:49'),
(48, 1, NULL, 3, '3050', 'Revaluation Reserve', NULL, 1, 0, 0, 0, NULL, NULL, 0.0000, 'credit', NULL, 1, 85, '2026-06-10 06:13:49', '2026-06-10 06:13:49'),
(49, 1, NULL, 3, '3060', 'Current Year Profit/Loss', NULL, 1, 0, 0, 0, NULL, NULL, 0.0000, 'credit', NULL, 1, 86, '2026-06-10 06:13:49', '2026-06-10 06:13:49'),
(50, 1, NULL, 3, '3070', 'Drawings', NULL, 1, 0, 0, 0, NULL, NULL, 0.0000, 'debit', NULL, 1, 87, '2026-06-10 06:13:49', '2026-06-10 06:13:49'),
(51, 1, NULL, 4, '4000', 'Operating Income', NULL, 1, 1, 0, 0, NULL, NULL, 0.0000, 'credit', NULL, 1, 100, '2026-06-10 06:13:49', '2026-06-10 06:13:49'),
(52, 1, NULL, 4, '4010', 'Sales Revenue', NULL, 1, 0, 0, 0, NULL, NULL, 0.0000, 'credit', NULL, 1, 101, '2026-06-10 06:13:49', '2026-06-10 06:13:49'),
(53, 1, NULL, 4, '4020', 'Service Revenue', NULL, 1, 0, 0, 0, NULL, NULL, 0.0000, 'credit', NULL, 1, 102, '2026-06-10 06:13:49', '2026-06-10 06:13:49'),
(54, 1, NULL, 4, '4030', 'Discount Received', NULL, 1, 0, 0, 0, NULL, NULL, 0.0000, 'credit', NULL, 1, 103, '2026-06-10 06:13:49', '2026-06-10 06:13:49'),
(55, 1, NULL, 4, '4040', 'Commission Received', NULL, 1, 0, 0, 0, NULL, NULL, 0.0000, 'credit', NULL, 1, 104, '2026-06-10 06:13:49', '2026-06-10 06:13:49'),
(56, 1, NULL, 4, '4050', 'Rental Income', NULL, 1, 0, 0, 0, NULL, NULL, 0.0000, 'credit', NULL, 1, 105, '2026-06-10 06:13:49', '2026-06-10 06:13:49'),
(57, 1, NULL, 4, '4100', 'Other Income', NULL, 1, 1, 0, 0, NULL, NULL, 0.0000, 'credit', NULL, 1, 110, '2026-06-10 06:13:49', '2026-06-10 06:13:49'),
(58, 1, NULL, 4, '4110', 'Interest Income', NULL, 1, 0, 0, 0, NULL, NULL, 0.0000, 'credit', NULL, 1, 111, '2026-06-10 06:13:49', '2026-06-10 06:13:49'),
(59, 1, NULL, 4, '4120', 'Dividend Income', NULL, 1, 0, 0, 0, NULL, NULL, 0.0000, 'credit', NULL, 1, 112, '2026-06-10 06:13:49', '2026-06-10 06:13:49'),
(60, 1, NULL, 4, '4130', 'Profit on Sale of Assets', NULL, 1, 0, 0, 0, NULL, NULL, 0.0000, 'credit', NULL, 1, 113, '2026-06-10 06:13:49', '2026-06-10 06:13:49'),
(61, 1, NULL, 4, '4140', 'Miscellaneous Income', NULL, 1, 0, 0, 0, NULL, NULL, 0.0000, 'credit', NULL, 1, 114, '2026-06-10 06:13:49', '2026-06-10 06:13:49'),
(62, 1, NULL, 5, '5000', 'Cost of Goods Sold', NULL, 1, 1, 0, 0, NULL, NULL, 0.0000, 'debit', NULL, 1, 120, '2026-06-10 06:13:49', '2026-06-10 06:13:49'),
(63, 1, NULL, 5, '5010', 'Opening Stock', NULL, 1, 0, 0, 0, NULL, NULL, 0.0000, 'debit', NULL, 1, 121, '2026-06-10 06:13:49', '2026-06-10 06:13:49'),
(64, 1, NULL, 5, '5020', 'Purchases', NULL, 1, 0, 0, 0, NULL, NULL, 0.0000, 'debit', NULL, 1, 122, '2026-06-10 06:13:49', '2026-06-10 06:13:49'),
(65, 1, NULL, 5, '5030', 'Purchase Returns', NULL, 1, 0, 0, 0, NULL, NULL, 0.0000, 'credit', NULL, 1, 123, '2026-06-10 06:13:49', '2026-06-10 06:13:49'),
(66, 1, NULL, 5, '5040', 'Freight & Carriage Inward', NULL, 1, 0, 0, 0, NULL, NULL, 0.0000, 'debit', NULL, 1, 124, '2026-06-10 06:13:49', '2026-06-10 06:13:49'),
(67, 1, NULL, 5, '5050', 'Custom Duty & Clearing', NULL, 1, 0, 0, 0, NULL, NULL, 0.0000, 'debit', NULL, 1, 125, '2026-06-10 06:13:49', '2026-06-10 06:13:49'),
(68, 1, NULL, 5, '5060', 'Closing Stock', NULL, 1, 0, 0, 0, NULL, NULL, 0.0000, 'credit', NULL, 1, 126, '2026-06-10 06:13:49', '2026-06-10 06:13:49'),
(69, 1, NULL, 6, '6000', 'Operating Expenses', NULL, 1, 1, 0, 0, NULL, NULL, 0.0000, 'debit', NULL, 1, 130, '2026-06-10 06:13:49', '2026-06-10 06:13:49'),
(70, 1, NULL, 6, '6110', 'Salaries & Wages', NULL, 1, 0, 0, 0, NULL, NULL, 0.0000, 'debit', NULL, 1, 132, '2026-06-10 06:13:49', '2026-06-10 06:13:49'),
(71, 1, NULL, 6, '6120', 'Bonuses', NULL, 1, 0, 0, 0, NULL, NULL, 0.0000, 'debit', NULL, 1, 133, '2026-06-10 06:13:49', '2026-06-10 06:13:49'),
(72, 1, NULL, 6, '6130', 'Provident Fund Contribution', NULL, 1, 0, 0, 0, NULL, NULL, 0.0000, 'debit', NULL, 1, 134, '2026-06-10 06:13:49', '2026-06-10 06:13:49'),
(73, 1, NULL, 6, '6140', 'Staff Welfare', NULL, 1, 0, 0, 0, NULL, NULL, 0.0000, 'debit', NULL, 1, 135, '2026-06-10 06:13:49', '2026-06-10 06:13:49'),
(74, 1, NULL, 6, '6211', 'Office Rent', NULL, 1, 0, 0, 0, NULL, NULL, 0.0000, 'debit', NULL, 1, 142, '2026-06-10 06:13:49', '2026-06-10 06:13:49'),
(75, 1, NULL, 6, '6212', 'Electricity Bill', NULL, 1, 0, 0, 0, NULL, NULL, 0.0000, 'debit', NULL, 1, 143, '2026-06-10 06:13:49', '2026-06-10 06:13:49'),
(76, 1, NULL, 6, '6213', 'Water Bill', NULL, 1, 0, 0, 0, NULL, NULL, 0.0000, 'debit', NULL, 1, 144, '2026-06-10 06:13:49', '2026-06-10 06:13:49'),
(77, 1, NULL, 6, '6220', 'Internet & Telephone', NULL, 1, 0, 0, 0, NULL, NULL, 0.0000, 'debit', NULL, 1, 146, '2026-06-10 06:13:49', '2026-06-10 06:13:49'),
(78, 1, NULL, 6, '6230', 'Office Supplies', NULL, 1, 0, 0, 0, NULL, NULL, 0.0000, 'debit', NULL, 1, 147, '2026-06-10 06:13:49', '2026-06-10 06:13:49'),
(79, 1, NULL, 6, '6240', 'Printing & Stationery', NULL, 1, 0, 0, 0, NULL, NULL, 0.0000, 'debit', NULL, 1, 148, '2026-06-10 06:13:49', '2026-06-10 06:13:49'),
(80, 1, NULL, 6, '6310', 'Advertisement', NULL, 1, 0, 0, 0, NULL, NULL, 0.0000, 'debit', NULL, 1, 151, '2026-06-10 06:13:49', '2026-06-10 06:13:49'),
(81, 1, NULL, 6, '6320', 'Sales Commission', NULL, 1, 0, 0, 0, NULL, NULL, 0.0000, 'debit', NULL, 1, 152, '2026-06-10 06:13:49', '2026-06-10 06:13:49'),
(82, 1, NULL, 6, '6410', 'Travel & Tour', NULL, 1, 0, 0, 0, NULL, NULL, 0.0000, 'debit', NULL, 1, 161, '2026-06-10 06:13:49', '2026-06-10 06:13:49'),
(83, 1, NULL, 6, '6420', 'Conveyance', NULL, 1, 0, 0, 0, NULL, NULL, 0.0000, 'debit', NULL, 1, 162, '2026-06-10 06:13:49', '2026-06-10 06:13:49'),
(84, 1, NULL, 6, '6510', 'Bank Charges', NULL, 1, 0, 0, 0, NULL, NULL, 0.0000, 'debit', NULL, 1, 171, '2026-06-10 06:13:49', '2026-06-10 06:13:49'),
(85, 1, NULL, 6, '6520', 'Interest Expense', NULL, 1, 0, 0, 0, NULL, NULL, 0.0000, 'debit', NULL, 1, 172, '2026-06-10 06:13:49', '2026-06-10 06:13:49'),
(86, 1, NULL, 6, '6610', 'Audit Fees', NULL, 1, 0, 0, 0, NULL, NULL, 0.0000, 'debit', NULL, 1, 181, '2026-06-10 06:13:49', '2026-06-10 06:13:49'),
(87, 1, NULL, 6, '6620', 'Legal & Professional Fees', NULL, 1, 0, 0, 0, NULL, NULL, 0.0000, 'debit', NULL, 1, 182, '2026-06-10 06:13:49', '2026-06-10 06:13:49'),
(88, 1, NULL, 6, '6710', 'Building Maintenance', NULL, 1, 0, 0, 0, NULL, NULL, 0.0000, 'debit', NULL, 1, 191, '2026-06-10 06:13:49', '2026-06-10 06:13:49'),
(89, 1, NULL, 6, '6810', 'Depreciation - Building', NULL, 1, 0, 0, 0, NULL, NULL, 0.0000, 'debit', NULL, 1, 201, '2026-06-10 06:13:49', '2026-06-10 06:13:49'),
(90, 1, NULL, 6, '6820', 'Depreciation - Furniture', NULL, 1, 0, 0, 0, NULL, NULL, 0.0000, 'debit', NULL, 1, 202, '2026-06-10 06:13:49', '2026-06-10 06:13:49'),
(91, 1, NULL, 6, '6830', 'Depreciation - Equipment', NULL, 1, 0, 0, 0, NULL, NULL, 0.0000, 'debit', NULL, 1, 203, '2026-06-10 06:13:49', '2026-06-10 06:13:49'),
(92, 1, NULL, 6, '6840', 'Depreciation - Computers', NULL, 1, 0, 0, 0, NULL, NULL, 0.0000, 'debit', NULL, 1, 204, '2026-06-10 06:13:49', '2026-06-10 06:13:49'),
(93, 1, NULL, 6, '6850', 'Depreciation - Vehicles', NULL, 1, 0, 0, 0, NULL, NULL, 0.0000, 'debit', NULL, 1, 205, '2026-06-10 06:13:49', '2026-06-10 06:13:49'),
(94, 1, NULL, 6, '6910', 'Income Tax Expense', NULL, 1, 0, 0, 0, NULL, NULL, 0.0000, 'debit', NULL, 1, 211, '2026-06-10 06:13:49', '2026-06-10 06:13:49'),
(95, 1, NULL, 6, '6991', 'Insurance', NULL, 1, 0, 0, 0, NULL, NULL, 0.0000, 'debit', NULL, 1, 221, '2026-06-10 06:13:49', '2026-06-10 06:13:49'),
(96, 1, NULL, 6, '6995', 'Miscellaneous Expenses', NULL, 1, 0, 0, 0, NULL, NULL, 0.0000, 'debit', NULL, 1, 225, '2026-06-10 06:13:49', '2026-06-10 06:13:49');

-- --------------------------------------------------------

--
-- Table structure for table `cheques`
--

CREATE TABLE `cheques` (
  `id` int(10) UNSIGNED NOT NULL,
  `company_id` int(10) UNSIGNED NOT NULL,
  `cheque_type` enum('issued','received') NOT NULL,
  `cheque_no` varchar(50) NOT NULL,
  `cheque_date` date NOT NULL,
  `bank_name` varchar(120) DEFAULT NULL,
  `amount` decimal(20,4) NOT NULL,
  `party_id` int(10) UNSIGNED DEFAULT NULL,
  `bank_account_id` int(10) UNSIGNED DEFAULT NULL,
  `journal_entry_id` int(10) UNSIGNED DEFAULT NULL,
  `status` enum('pending','cleared','bounced','cancelled','post_dated') DEFAULT 'pending',
  `clearing_date` date DEFAULT NULL,
  `cleared_by` int(10) UNSIGNED DEFAULT NULL,
  `notes` varchar(300) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `companies`
--

CREATE TABLE `companies` (
  `id` int(10) UNSIGNED NOT NULL,
  `name` varchar(200) NOT NULL,
  `legal_name` varchar(200) DEFAULT NULL,
  `address` text DEFAULT NULL,
  `phone` varchar(30) DEFAULT NULL,
  `email` varchar(120) DEFAULT NULL,
  `logo` varchar(255) DEFAULT NULL,
  `currency_id` int(10) UNSIGNED DEFAULT NULL,
  `fiscal_year_start` date DEFAULT NULL,
  `fiscal_year_end` date DEFAULT NULL,
  `date_format` varchar(20) DEFAULT 'Y-m-d',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `companies`
--

INSERT INTO `companies` (`id`, `name`, `legal_name`, `address`, `phone`, `email`, `logo`, `currency_id`, `fiscal_year_start`, `fiscal_year_end`, `date_format`, `created_at`, `updated_at`) VALUES
(1, 'Demo Company Ltd.', 'Demo Company Limited', 'Dhaka, Bangladesh', '+880-2-12345678', 'admin@example.com', NULL, NULL, NULL, NULL, 'Y-m-d', '2026-06-10 05:58:07', '2026-06-10 05:58:07');

-- --------------------------------------------------------

--
-- Table structure for table `cost_centres`
--

CREATE TABLE `cost_centres` (
  `id` int(10) UNSIGNED NOT NULL,
  `company_id` int(10) UNSIGNED NOT NULL,
  `parent_id` int(10) UNSIGNED DEFAULT NULL,
  `name` varchar(120) NOT NULL,
  `code` varchar(20) DEFAULT NULL,
  `centre_type` enum('cost','profit','both') DEFAULT 'cost',
  `is_active` tinyint(1) DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `credit_notes`
--

CREATE TABLE `credit_notes` (
  `id` int(10) UNSIGNED NOT NULL,
  `company_id` int(10) UNSIGNED NOT NULL,
  `branch_id` int(10) UNSIGNED DEFAULT NULL,
  `voucher_no` varchar(40) NOT NULL,
  `cn_date` date NOT NULL,
  `party_id` int(10) UNSIGNED NOT NULL,
  `ref_invoice_id` int(10) UNSIGNED DEFAULT NULL,
  `fiscal_year_id` int(10) UNSIGNED NOT NULL,
  `reason` varchar(300) DEFAULT NULL,
  `narration` text DEFAULT NULL,
  `subtotal` decimal(20,4) DEFAULT 0.0000,
  `discount_amount` decimal(20,4) DEFAULT 0.0000,
  `total_tax` decimal(20,4) DEFAULT 0.0000,
  `grand_total` decimal(20,4) DEFAULT 0.0000,
  `status` enum('draft','confirmed','cancelled') DEFAULT 'draft',
  `journal_entry_id` int(10) UNSIGNED DEFAULT NULL,
  `created_by` int(10) UNSIGNED DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `credit_note_items`
--

CREATE TABLE `credit_note_items` (
  `id` int(10) UNSIGNED NOT NULL,
  `credit_note_id` int(10) UNSIGNED NOT NULL,
  `item_id` int(10) UNSIGNED NOT NULL,
  `description` varchar(500) DEFAULT NULL,
  `unit_id` int(10) UNSIGNED DEFAULT NULL,
  `qty` decimal(20,4) DEFAULT 1.0000,
  `rate` decimal(20,4) DEFAULT 0.0000,
  `discount_pct` decimal(5,2) DEFAULT 0.00,
  `discount_amount` decimal(20,4) DEFAULT 0.0000,
  `taxable_amount` decimal(20,4) DEFAULT 0.0000,
  `tax_amount` decimal(20,4) DEFAULT 0.0000,
  `total_amount` decimal(20,4) DEFAULT 0.0000,
  `line_order` smallint(5) UNSIGNED DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `currencies`
--

CREATE TABLE `currencies` (
  `id` int(10) UNSIGNED NOT NULL,
  `company_id` int(10) UNSIGNED NOT NULL,
  `code` varchar(10) NOT NULL,
  `name` varchar(80) NOT NULL,
  `symbol` varchar(10) NOT NULL,
  `symbol_position` enum('before','after') DEFAULT 'before',
  `decimal_places` tinyint(3) UNSIGNED DEFAULT 2,
  `thousands_sep` varchar(5) DEFAULT ',',
  `decimal_sep` varchar(5) DEFAULT '.',
  `is_base` tinyint(1) DEFAULT 0,
  `is_active` tinyint(1) DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `currencies`
--

INSERT INTO `currencies` (`id`, `company_id`, `code`, `name`, `symbol`, `symbol_position`, `decimal_places`, `thousands_sep`, `decimal_sep`, `is_base`, `is_active`, `created_at`) VALUES
(1, 1, 'BDT', 'Bangladeshi Taka', '৳', 'before', 2, ',', '.', 1, 1, '2026-06-10 06:20:49');

-- --------------------------------------------------------

--
-- Table structure for table `departments`
--

CREATE TABLE `departments` (
  `id` int(10) UNSIGNED NOT NULL,
  `company_id` int(10) UNSIGNED NOT NULL,
  `name` varchar(120) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `designations`
--

CREATE TABLE `designations` (
  `id` int(10) UNSIGNED NOT NULL,
  `company_id` int(10) UNSIGNED NOT NULL,
  `name` varchar(120) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `employees`
--

CREATE TABLE `employees` (
  `id` int(10) UNSIGNED NOT NULL,
  `company_id` int(10) UNSIGNED NOT NULL,
  `branch_id` int(10) UNSIGNED DEFAULT NULL,
  `department_id` int(10) UNSIGNED DEFAULT NULL,
  `designation_id` int(10) UNSIGNED DEFAULT NULL,
  `employee_code` varchar(30) NOT NULL,
  `name` varchar(200) NOT NULL,
  `father_name` varchar(200) DEFAULT NULL,
  `dob` date DEFAULT NULL,
  `gender` enum('male','female','other') DEFAULT NULL,
  `marital_status` enum('single','married','divorced','widowed') DEFAULT NULL,
  `email` varchar(120) DEFAULT NULL,
  `phone` varchar(30) DEFAULT NULL,
  `address` text DEFAULT NULL,
  `join_date` date NOT NULL,
  `leave_date` date DEFAULT NULL,
  `employment_type` enum('full_time','part_time','contract','probation') DEFAULT 'full_time',
  `pan` varchar(20) DEFAULT NULL,
  `aadhaar` varchar(20) DEFAULT NULL,
  `pf_number` varchar(30) DEFAULT NULL,
  `esi_number` varchar(30) DEFAULT NULL,
  `uan` varchar(30) DEFAULT NULL,
  `bank_name` varchar(120) DEFAULT NULL,
  `bank_account_no` varchar(60) DEFAULT NULL,
  `bank_ifsc` varchar(20) DEFAULT NULL,
  `salary_structure_id` int(10) UNSIGNED DEFAULT NULL,
  `cost_centre_id` int(10) UNSIGNED DEFAULT NULL,
  `account_id` int(10) UNSIGNED DEFAULT NULL,
  `is_active` tinyint(1) DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `employee_salary_overrides`
--

CREATE TABLE `employee_salary_overrides` (
  `id` int(10) UNSIGNED NOT NULL,
  `employee_id` int(10) UNSIGNED NOT NULL,
  `component_id` int(10) UNSIGNED NOT NULL,
  `monthly_amount` decimal(20,4) NOT NULL DEFAULT 0.0000,
  `effective_from` date NOT NULL,
  `effective_to` date DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `eway_bills`
--

CREATE TABLE `eway_bills` (
  `id` int(10) UNSIGNED NOT NULL,
  `company_id` int(10) UNSIGNED NOT NULL,
  `invoice_id` int(10) UNSIGNED DEFAULT NULL,
  `eway_bill_no` varchar(30) DEFAULT NULL,
  `generated_date` date DEFAULT NULL,
  `valid_till` date DEFAULT NULL,
  `transporter_id` varchar(30) DEFAULT NULL,
  `vehicle_no` varchar(20) DEFAULT NULL,
  `distance_km` int(10) UNSIGNED DEFAULT NULL,
  `supply_type` varchar(30) DEFAULT NULL,
  `doc_type` varchar(30) DEFAULT NULL,
  `status` enum('generated','cancelled') DEFAULT 'generated',
  `json_request` text DEFAULT NULL,
  `json_response` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `exchange_rates`
--

CREATE TABLE `exchange_rates` (
  `id` int(10) UNSIGNED NOT NULL,
  `company_id` int(10) UNSIGNED NOT NULL,
  `from_currency` int(10) UNSIGNED NOT NULL,
  `to_currency` int(10) UNSIGNED NOT NULL,
  `rate` decimal(20,8) NOT NULL,
  `rate_date` date NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `fiscal_years`
--

CREATE TABLE `fiscal_years` (
  `id` int(10) UNSIGNED NOT NULL,
  `company_id` int(10) UNSIGNED NOT NULL,
  `name` varchar(100) NOT NULL,
  `start_date` date NOT NULL,
  `end_date` date NOT NULL,
  `is_active` tinyint(1) DEFAULT 0,
  `is_closed` tinyint(1) DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `fiscal_years`
--

INSERT INTO `fiscal_years` (`id`, `company_id`, `name`, `start_date`, `end_date`, `is_active`, `is_closed`, `created_at`) VALUES
(1, 1, 'FY 2024-25', '2024-07-01', '2025-06-30', 1, 0, '2026-06-10 06:20:49'),
(2, 1, 'FY 2024-25', '2024-07-01', '2025-06-30', 1, 0, '2026-06-10 06:24:40');

-- --------------------------------------------------------

--
-- Table structure for table `fixed_assets`
--

CREATE TABLE `fixed_assets` (
  `id` int(10) UNSIGNED NOT NULL,
  `company_id` int(10) UNSIGNED NOT NULL,
  `branch_id` int(10) UNSIGNED DEFAULT NULL,
  `category_id` int(10) UNSIGNED NOT NULL,
  `asset_code` varchar(30) NOT NULL,
  `name` varchar(200) NOT NULL,
  `description` text DEFAULT NULL,
  `purchase_date` date NOT NULL,
  `purchase_cost` decimal(20,4) NOT NULL,
  `salvage_value` decimal(20,4) DEFAULT 0.0000,
  `useful_life_years` decimal(5,2) NOT NULL,
  `depreciation_method` enum('straight_line','declining_balance') DEFAULT 'straight_line',
  `current_value` decimal(20,4) DEFAULT NULL,
  `accumulated_dep` decimal(20,4) DEFAULT 0.0000,
  `last_dep_date` date DEFAULT NULL,
  `disposal_date` date DEFAULT NULL,
  `disposal_value` decimal(20,4) DEFAULT NULL,
  `status` enum('active','disposed','fully_depreciated') DEFAULT 'active',
  `notes` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `gst_returns`
--

CREATE TABLE `gst_returns` (
  `id` int(10) UNSIGNED NOT NULL,
  `company_id` int(10) UNSIGNED NOT NULL,
  `return_type` enum('gstr1','gstr3b','gstr2','gstr9','gstr9c') NOT NULL,
  `period_month` tinyint(3) UNSIGNED DEFAULT NULL,
  `period_year` smallint(5) UNSIGNED DEFAULT NULL,
  `status` enum('draft','filed','submitted') DEFAULT 'draft',
  `filed_date` date DEFAULT NULL,
  `arn` varchar(50) DEFAULT NULL,
  `json_data` longtext DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `hsn_codes`
--

CREATE TABLE `hsn_codes` (
  `id` int(10) UNSIGNED NOT NULL,
  `company_id` int(10) UNSIGNED NOT NULL,
  `hsn_code` varchar(20) NOT NULL,
  `description` varchar(300) DEFAULT NULL,
  `tax_cat_id` int(10) UNSIGNED DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `import_logs`
--

CREATE TABLE `import_logs` (
  `id` int(10) UNSIGNED NOT NULL,
  `company_id` int(10) UNSIGNED NOT NULL,
  `import_type` varchar(60) NOT NULL COMMENT 'accounts, parties, items, journal',
  `filename` varchar(255) DEFAULT NULL,
  `total_rows` int(10) UNSIGNED DEFAULT 0,
  `success_rows` int(10) UNSIGNED DEFAULT 0,
  `error_rows` int(10) UNSIGNED DEFAULT 0,
  `errors` longtext DEFAULT NULL,
  `status` enum('running','completed','failed') DEFAULT 'running',
  `created_by` int(10) UNSIGNED DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `interest_configurations`
--

CREATE TABLE `interest_configurations` (
  `id` int(10) UNSIGNED NOT NULL,
  `company_id` int(10) UNSIGNED NOT NULL,
  `name` varchar(120) NOT NULL,
  `applies_to` enum('receivable','payable','both') DEFAULT 'both',
  `rate_pct` decimal(8,4) NOT NULL,
  `calc_method` enum('simple','compound') DEFAULT 'simple',
  `calc_frequency` enum('daily','monthly','quarterly','yearly') DEFAULT 'monthly',
  `grace_days` smallint(5) UNSIGNED DEFAULT 0,
  `account_id` int(10) UNSIGNED DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `interest_ledger`
--

CREATE TABLE `interest_ledger` (
  `id` int(10) UNSIGNED NOT NULL,
  `company_id` int(10) UNSIGNED NOT NULL,
  `interest_config_id` int(10) UNSIGNED NOT NULL,
  `party_id` int(10) UNSIGNED NOT NULL,
  `invoice_id` int(10) UNSIGNED DEFAULT NULL,
  `calc_from` date NOT NULL,
  `calc_to` date NOT NULL,
  `principal` decimal(20,4) NOT NULL,
  `rate_pct` decimal(8,4) NOT NULL,
  `days` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `interest_amount` decimal(20,4) NOT NULL,
  `journal_entry_id` int(10) UNSIGNED DEFAULT NULL,
  `status` enum('calculated','posted','waived') DEFAULT 'calculated',
  `waive_reason` varchar(255) DEFAULT NULL,
  `created_by` int(10) UNSIGNED DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `invoices`
--

CREATE TABLE `invoices` (
  `id` int(10) UNSIGNED NOT NULL,
  `company_id` int(10) UNSIGNED NOT NULL,
  `branch_id` int(10) UNSIGNED DEFAULT NULL,
  `invoice_type` enum('sales','purchase','sales_return','purchase_return','sales_order','purchase_order','delivery_note','grn','proforma','quotation') NOT NULL,
  `voucher_no` varchar(40) NOT NULL,
  `invoice_date` date NOT NULL,
  `due_date` date DEFAULT NULL,
  `party_id` int(10) UNSIGNED NOT NULL,
  `billing_address_id` int(10) UNSIGNED DEFAULT NULL,
  `shipping_address_id` int(10) UNSIGNED DEFAULT NULL,
  `warehouse_id` int(10) UNSIGNED DEFAULT NULL,
  `ref_invoice_id` int(10) UNSIGNED DEFAULT NULL,
  `price_list_id` int(10) UNSIGNED DEFAULT NULL,
  `currency_id` int(10) UNSIGNED DEFAULT NULL,
  `exchange_rate` decimal(20,8) DEFAULT 1.00000000,
  `fiscal_year_id` int(10) UNSIGNED NOT NULL,
  `subtotal` decimal(20,4) DEFAULT 0.0000,
  `discount_amount` decimal(20,4) DEFAULT 0.0000,
  `discount_pct` decimal(5,2) DEFAULT 0.00,
  `taxable_amount` decimal(20,4) DEFAULT 0.0000,
  `cgst_amount` decimal(20,4) DEFAULT 0.0000,
  `sgst_amount` decimal(20,4) DEFAULT 0.0000,
  `igst_amount` decimal(20,4) DEFAULT 0.0000,
  `cess_amount` decimal(20,4) DEFAULT 0.0000,
  `vat_amount` decimal(20,4) DEFAULT 0.0000,
  `total_tax` decimal(20,4) DEFAULT 0.0000,
  `round_off` decimal(10,4) DEFAULT 0.0000,
  `grand_total` decimal(20,4) DEFAULT 0.0000,
  `paid_amount` decimal(20,4) DEFAULT 0.0000,
  `balance_due` decimal(20,4) DEFAULT 0.0000,
  `narration` text DEFAULT NULL,
  `terms` text DEFAULT NULL,
  `shipping_charges` decimal(20,4) DEFAULT 0.0000,
  `is_igst` tinyint(1) DEFAULT 0,
  `place_of_supply` varchar(5) DEFAULT NULL,
  `eway_bill_no` varchar(30) DEFAULT NULL,
  `irn` varchar(100) DEFAULT NULL,
  `irn_ack_no` varchar(50) DEFAULT NULL,
  `irn_ack_date` date DEFAULT NULL,
  `qr_code` text DEFAULT NULL,
  `status` enum('draft','confirmed','partial','paid','cancelled','returned') DEFAULT 'draft',
  `journal_entry_id` int(10) UNSIGNED DEFAULT NULL,
  `created_by` int(10) UNSIGNED DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `invoice_items`
--

CREATE TABLE `invoice_items` (
  `id` int(10) UNSIGNED NOT NULL,
  `invoice_id` int(10) UNSIGNED NOT NULL,
  `item_id` int(10) UNSIGNED NOT NULL,
  `warehouse_id` int(10) UNSIGNED DEFAULT NULL,
  `batch_id` int(10) UNSIGNED DEFAULT NULL,
  `description` varchar(500) DEFAULT NULL,
  `hsn_code` varchar(20) DEFAULT NULL,
  `unit_id` int(10) UNSIGNED DEFAULT NULL,
  `qty` decimal(20,4) NOT NULL DEFAULT 1.0000,
  `free_qty` decimal(20,4) DEFAULT 0.0000,
  `rate` decimal(20,4) NOT NULL DEFAULT 0.0000,
  `discount_pct` decimal(5,2) DEFAULT 0.00,
  `discount_amount` decimal(20,4) DEFAULT 0.0000,
  `taxable_amount` decimal(20,4) DEFAULT 0.0000,
  `tax_cat_id` int(10) UNSIGNED DEFAULT NULL,
  `cgst_rate` decimal(5,2) DEFAULT 0.00,
  `sgst_rate` decimal(5,2) DEFAULT 0.00,
  `igst_rate` decimal(5,2) DEFAULT 0.00,
  `cess_rate` decimal(5,2) DEFAULT 0.00,
  `cgst_amount` decimal(20,4) DEFAULT 0.0000,
  `sgst_amount` decimal(20,4) DEFAULT 0.0000,
  `igst_amount` decimal(20,4) DEFAULT 0.0000,
  `cess_amount` decimal(20,4) DEFAULT 0.0000,
  `total_amount` decimal(20,4) NOT NULL DEFAULT 0.0000,
  `line_order` smallint(5) UNSIGNED DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `invoice_payments`
--

CREATE TABLE `invoice_payments` (
  `id` int(10) UNSIGNED NOT NULL,
  `company_id` int(10) UNSIGNED NOT NULL,
  `invoice_id` int(10) UNSIGNED NOT NULL,
  `payment_date` date NOT NULL,
  `amount` decimal(20,4) NOT NULL,
  `payment_mode` enum('cash','bank','upi','cheque','neft','rtgs','other') DEFAULT 'cash',
  `cheque_no` varchar(50) DEFAULT NULL,
  `cheque_date` date DEFAULT NULL,
  `bank_account_id` int(10) UNSIGNED DEFAULT NULL,
  `narration` varchar(300) DEFAULT NULL,
  `journal_entry_id` int(10) UNSIGNED DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `invoice_templates`
--

CREATE TABLE `invoice_templates` (
  `id` int(10) UNSIGNED NOT NULL,
  `company_id` int(10) UNSIGNED NOT NULL,
  `name` varchar(120) NOT NULL,
  `invoice_type` varchar(30) DEFAULT NULL,
  `template_html` longtext DEFAULT NULL,
  `css` text DEFAULT NULL,
  `logo_position` varchar(20) DEFAULT 'left',
  `show_signature` tinyint(1) DEFAULT 1,
  `show_qr` tinyint(1) DEFAULT 1,
  `show_bank` tinyint(1) DEFAULT 1,
  `is_default` tinyint(1) DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `items`
--

CREATE TABLE `items` (
  `id` int(10) UNSIGNED NOT NULL,
  `company_id` int(10) UNSIGNED NOT NULL,
  `category_id` int(10) UNSIGNED DEFAULT NULL,
  `code` varchar(50) NOT NULL,
  `name` varchar(200) NOT NULL,
  `description` text DEFAULT NULL,
  `item_type` enum('goods','service','combo') DEFAULT 'goods',
  `hsn_id` int(10) UNSIGNED DEFAULT NULL,
  `tax_cat_id` int(10) UNSIGNED DEFAULT NULL,
  `unit_id` int(10) UNSIGNED DEFAULT NULL,
  `purchase_unit_id` int(10) UNSIGNED DEFAULT NULL,
  `sales_price` decimal(20,4) DEFAULT 0.0000,
  `purchase_price` decimal(20,4) DEFAULT 0.0000,
  `mrp` decimal(20,4) DEFAULT 0.0000,
  `min_stock` decimal(20,4) DEFAULT 0.0000,
  `reorder_qty` decimal(20,4) DEFAULT 0.0000,
  `opening_stock` decimal(20,4) DEFAULT 0.0000,
  `opening_value` decimal(20,4) DEFAULT 0.0000,
  `valuation_method` enum('fifo','lifo','average','standard') DEFAULT 'average',
  `is_batch_tracked` tinyint(1) DEFAULT 0,
  `is_serial_tracked` tinyint(1) DEFAULT 0,
  `barcode` varchar(100) DEFAULT NULL,
  `image` varchar(255) DEFAULT NULL,
  `sales_account_id` int(10) UNSIGNED DEFAULT NULL,
  `purchase_account_id` int(10) UNSIGNED DEFAULT NULL,
  `stock_account_id` int(10) UNSIGNED DEFAULT NULL,
  `is_active` tinyint(1) DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `item_batches`
--

CREATE TABLE `item_batches` (
  `id` int(10) UNSIGNED NOT NULL,
  `company_id` int(10) UNSIGNED NOT NULL,
  `item_id` int(10) UNSIGNED NOT NULL,
  `batch_number` varchar(100) NOT NULL,
  `lot_number` varchar(100) DEFAULT NULL,
  `manufacture_date` date DEFAULT NULL,
  `expiry_date` date DEFAULT NULL,
  `cost_price` decimal(20,4) DEFAULT 0.0000,
  `mrp` decimal(20,4) DEFAULT 0.0000,
  `is_active` tinyint(1) DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `item_categories`
--

CREATE TABLE `item_categories` (
  `id` int(10) UNSIGNED NOT NULL,
  `company_id` int(10) UNSIGNED NOT NULL,
  `parent_id` int(10) UNSIGNED DEFAULT NULL,
  `name` varchar(120) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `journal_entries`
--

CREATE TABLE `journal_entries` (
  `id` int(10) UNSIGNED NOT NULL,
  `company_id` int(10) UNSIGNED NOT NULL,
  `branch_id` int(10) UNSIGNED DEFAULT NULL,
  `fiscal_year_id` int(10) UNSIGNED NOT NULL,
  `voucher_no` varchar(30) NOT NULL,
  `voucher_type` enum('JV','PV','RV','BPV','BRV','CV','OR') NOT NULL DEFAULT 'JV',
  `entry_date` date NOT NULL,
  `reference` varchar(100) DEFAULT NULL,
  `narration` text DEFAULT NULL,
  `currency_id` int(10) UNSIGNED DEFAULT NULL,
  `exchange_rate` decimal(20,8) DEFAULT 1.00000000,
  `total_debit` decimal(20,4) DEFAULT 0.0000,
  `total_credit` decimal(20,4) DEFAULT 0.0000,
  `status` enum('draft','posted','reversed') DEFAULT 'draft',
  `reversed_by` int(10) UNSIGNED DEFAULT NULL,
  `created_by` int(10) UNSIGNED DEFAULT NULL,
  `posted_by` int(10) UNSIGNED DEFAULT NULL,
  `posted_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `is_post_dated` tinyint(1) DEFAULT 0,
  `effective_date` date DEFAULT NULL,
  `scenario_id` int(10) UNSIGNED DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `journal_entries`
--

INSERT INTO `journal_entries` (`id`, `company_id`, `branch_id`, `fiscal_year_id`, `voucher_no`, `voucher_type`, `entry_date`, `reference`, `narration`, `currency_id`, `exchange_rate`, `total_debit`, `total_credit`, `status`, `reversed_by`, `created_by`, `posted_by`, `posted_at`, `created_at`, `updated_at`, `is_post_dated`, `effective_date`, `scenario_id`) VALUES
(1, 1, 1, 1, 'OP-00001', 'OR', '2024-07-01', NULL, 'Opening Balance Entry', NULL, 1.00000000, 500000.0000, 500000.0000, 'posted', NULL, 1, 1, '2026-06-10 06:21:13', '2026-06-10 06:21:13', '2026-06-10 06:21:13', 0, NULL, NULL),
(3, 1, 1, 1, 'BPV-00001', 'BPV', '2024-07-15', NULL, 'Purchase from Tech Wholesale', NULL, 1.00000000, 75000.0000, 75000.0000, 'posted', NULL, 1, 1, '2026-06-10 06:24:41', '2026-06-10 06:24:41', '2026-06-10 06:24:41', 0, NULL, NULL),
(4, 1, 1, 1, 'BPV-00002', 'BPV', '2024-08-10', NULL, 'Purchase from Office Mart', NULL, 1.00000000, 25000.0000, 25000.0000, 'posted', NULL, 1, 1, '2026-06-10 06:24:41', '2026-06-10 06:24:41', '2026-06-10 06:24:41', 0, NULL, NULL),
(5, 1, 1, 1, 'RV-00001', 'RV', '2024-07-20', NULL, 'Credit Sale to Retail Mart', NULL, 1.00000000, 60000.0000, 60000.0000, 'posted', NULL, 1, 1, '2026-06-10 06:24:41', '2026-06-10 06:24:41', '2026-06-10 06:24:41', 0, NULL, NULL),
(6, 1, 1, 1, 'RV-00002', 'RV', '2024-08-15', NULL, 'Credit Sale to Super Store', NULL, 1.00000000, 45000.0000, 45000.0000, 'posted', NULL, 1, 1, '2026-06-10 06:24:41', '2026-06-10 06:24:41', '2026-06-10 06:24:41', 0, NULL, NULL),
(7, 1, 1, 1, 'PV-00001', 'PV', '2024-08-20', NULL, 'Payment to Tech Wholesale', NULL, 1.00000000, 40000.0000, 40000.0000, 'posted', NULL, 1, 1, '2026-06-10 06:24:41', '2026-06-10 06:24:41', '2026-06-10 06:24:41', 0, NULL, NULL),
(8, 1, 1, 1, 'PV-00002', 'PV', '2024-08-01', NULL, 'Monthly Rent Payment', NULL, 1.00000000, 30000.0000, 30000.0000, 'posted', NULL, 1, 1, '2026-06-10 06:24:41', '2026-06-10 06:24:41', '2026-06-10 06:24:41', 0, NULL, NULL),
(9, 1, 1, 1, 'PV-00003', 'PV', '2024-08-28', NULL, 'Monthly Salary Payment', NULL, 1.00000000, 45000.0000, 45000.0000, 'posted', NULL, 1, 1, '2026-06-10 06:24:41', '2026-06-10 06:24:41', '2026-06-10 06:24:41', 0, NULL, NULL),
(10, 1, 1, 1, 'PV-00004', 'PV', '2024-08-30', NULL, 'Utilities Bill Payment', NULL, 1.00000000, 8000.0000, 8000.0000, 'posted', NULL, 1, 1, '2026-06-10 06:24:41', '2026-06-10 06:24:41', '2026-06-10 06:24:41', 0, NULL, NULL),
(11, 1, 1, 1, 'PV-00005', 'PV', '2024-08-15', NULL, 'Office Supplies Purchase', NULL, 1.00000000, 5000.0000, 5000.0000, 'posted', NULL, 1, 1, '2026-06-10 06:24:41', '2026-06-10 06:24:41', '2026-06-10 06:24:41', 0, NULL, NULL),
(12, 1, 1, 1, 'JV-00001', 'JV', '2024-08-31', NULL, 'Monthly Depreciation on Equipment', NULL, 1.00000000, 833.0000, 833.0000, 'posted', NULL, 1, 1, '2026-06-10 06:24:42', '2026-06-10 06:24:42', '2026-06-10 06:24:42', 0, NULL, NULL),
(13, 1, 1, 1, 'JV-00002', 'JV', '2024-08-31', NULL, 'Monthly Interest on Loan', NULL, 1.00000000, 1000.0000, 1000.0000, 'posted', NULL, 1, 1, '2026-06-10 06:24:42', '2026-06-10 06:24:42', '2026-06-10 06:24:42', 0, NULL, NULL),
(15, 1, 1, 1, 'OP-00099', 'OR', '2024-07-01', NULL, 'Opening Balance Entry', NULL, 1.00000000, 300000.0000, 300000.0000, 'posted', NULL, 1, 1, '2026-06-10 06:26:37', '2026-06-10 06:26:37', '2026-06-10 06:26:37', 0, NULL, NULL),
(16, 1, 1, 1, 'BPV-00099', 'BPV', '2024-07-15', NULL, 'Purchase from Tech Wholesale', NULL, 1.00000000, 75000.0000, 75000.0000, 'posted', NULL, 1, 1, '2026-06-10 06:29:38', '2026-06-10 06:29:38', '2026-06-10 06:29:38', 0, NULL, NULL),
(18, 1, 1, 1, 'JV-00099', 'JV', '2024-08-31', NULL, 'Monthly Interest on Loan', NULL, 1.00000000, 1000.0000, 1000.0000, 'posted', NULL, 1, 1, '2026-06-10 06:35:41', '2026-06-10 06:35:41', '2026-06-10 06:35:41', 0, NULL, NULL);

-- --------------------------------------------------------

--
-- Table structure for table `journal_lines`
--

CREATE TABLE `journal_lines` (
  `id` int(10) UNSIGNED NOT NULL,
  `journal_entry_id` int(10) UNSIGNED NOT NULL,
  `account_id` int(10) UNSIGNED NOT NULL,
  `dr_amount` decimal(20,4) DEFAULT 0.0000,
  `cr_amount` decimal(20,4) DEFAULT 0.0000,
  `narration` varchar(500) DEFAULT NULL,
  `cost_center` varchar(100) DEFAULT NULL,
  `line_order` tinyint(3) UNSIGNED DEFAULT 0,
  `cost_centre_id` int(10) UNSIGNED DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `journal_lines`
--

INSERT INTO `journal_lines` (`id`, `journal_entry_id`, `account_id`, `dr_amount`, `cr_amount`, `narration`, `cost_center`, `line_order`, `cost_centre_id`) VALUES
(1, 1, 1, 50000.0000, 0.0000, 'Opening Cash Balance', NULL, 1, NULL),
(2, 1, 2, 150000.0000, 0.0000, 'Opening Bank Balance', NULL, 2, NULL),
(3, 1, 4, 100000.0000, 0.0000, 'Opening Inventory', NULL, 3, NULL),
(4, 1, 6, 200000.0000, 0.0000, 'Office Equipment', NULL, 4, NULL),
(5, 1, 8, 0.0000, 50000.0000, 'Accounts Payable - Suppliers', NULL, 5, NULL),
(6, 1, 11, 0.0000, 100000.0000, 'Short Term Loan', NULL, 6, NULL),
(7, 1, 12, 0.0000, 350000.0000, 'Owner\'s Capital', NULL, 7, NULL),
(14, 3, 12, 75000.0000, 0.0000, 'Purchase - Electronics', NULL, 1, NULL),
(15, 3, 7, 0.0000, 75000.0000, 'Tech Wholesale - Creditor', NULL, 2, NULL),
(16, 4, 12, 25000.0000, 0.0000, 'Purchase - Office Supplies', NULL, 1, NULL),
(17, 4, 7, 0.0000, 25000.0000, 'Office Mart - Creditor', NULL, 2, NULL),
(18, 5, 3, 60000.0000, 0.0000, 'Retail Mart - Receivable', NULL, 1, NULL),
(19, 5, 11, 0.0000, 60000.0000, 'Sales Revenue', NULL, 2, NULL),
(20, 6, 3, 45000.0000, 0.0000, 'Super Store - Receivable', NULL, 1, NULL),
(21, 6, 11, 0.0000, 45000.0000, 'Sales Revenue', NULL, 2, NULL),
(24, 7, 7, 40000.0000, 0.0000, 'Tech Wholesale - Creditor', NULL, 1, NULL),
(25, 7, 2, 0.0000, 40000.0000, 'Bank Payment - Tech Wholesale', NULL, 2, NULL),
(28, 8, 14, 30000.0000, 0.0000, 'Office Rent August', NULL, 1, NULL),
(29, 8, 2, 0.0000, 30000.0000, 'Bank Payment - Rent', NULL, 2, NULL),
(30, 9, 13, 45000.0000, 0.0000, 'Staff Salaries August', NULL, 1, NULL),
(31, 9, 2, 0.0000, 45000.0000, 'Bank Payment - Salaries', NULL, 2, NULL),
(32, 10, 15, 8000.0000, 0.0000, 'Electricity & Water Bills', NULL, 1, NULL),
(33, 10, 2, 0.0000, 8000.0000, 'Bank Payment - Utilities', NULL, 2, NULL),
(34, 11, 16, 5000.0000, 0.0000, 'Stationery & Office Supplies', NULL, 1, NULL),
(35, 11, 1, 0.0000, 5000.0000, 'Cash Payment', NULL, 2, NULL),
(36, 12, 18, 833.0000, 0.0000, 'Depreciation Expense', NULL, 1, NULL),
(37, 12, 6, 0.0000, 833.0000, 'Accumulated Depreciation', NULL, 2, NULL),
(44, 15, 1, 50000.0000, 0.0000, 'Opening Cash Balance', NULL, 1, NULL),
(45, 15, 2, 150000.0000, 0.0000, 'Opening Bank Balance', NULL, 2, NULL),
(46, 15, 4, 50000.0000, 0.0000, 'Opening Inventory', NULL, 3, NULL),
(47, 15, 5, 50000.0000, 0.0000, 'Office Equipment', NULL, 4, NULL),
(48, 15, 7, 0.0000, 50000.0000, 'Accounts Payable', NULL, 5, NULL),
(49, 15, 9, 0.0000, 250000.0000, 'Owner\'s Capital', NULL, 6, NULL),
(50, 16, 12, 75000.0000, 0.0000, 'Purchase - Electronics', NULL, 1, NULL),
(51, 16, 7, 0.0000, 75000.0000, 'Tech Wholesale - Creditor', NULL, 2, NULL),
(52, 18, 19, 1000.0000, 0.0000, 'Interest Expense', NULL, 1, NULL),
(53, 18, 8, 0.0000, 1000.0000, 'Interest Accrued on Loan', NULL, 2, NULL);

-- --------------------------------------------------------

--
-- Table structure for table `languages`
--

CREATE TABLE `languages` (
  `id` int(10) UNSIGNED NOT NULL,
  `code` varchar(10) NOT NULL,
  `name` varchar(60) NOT NULL,
  `rtl` tinyint(1) DEFAULT 0,
  `is_active` tinyint(1) DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `languages`
--

INSERT INTO `languages` (`id`, `code`, `name`, `rtl`, `is_active`) VALUES
(1, 'en', 'English', 0, 1),
(2, 'hi', 'Hindi', 0, 1),
(3, 'bn', 'Bengali', 0, 1),
(4, 'ar', 'Arabic', 1, 1),
(5, 'ta', 'Tamil', 0, 1),
(6, 'ur', 'Urdu', 1, 1);

-- --------------------------------------------------------

--
-- Table structure for table `leave_applications`
--

CREATE TABLE `leave_applications` (
  `id` int(10) UNSIGNED NOT NULL,
  `company_id` int(10) UNSIGNED NOT NULL,
  `employee_id` int(10) UNSIGNED NOT NULL,
  `leave_type_id` int(10) UNSIGNED NOT NULL,
  `from_date` date NOT NULL,
  `to_date` date NOT NULL,
  `days` decimal(4,1) NOT NULL,
  `reason` text DEFAULT NULL,
  `status` enum('pending','approved','rejected','cancelled') DEFAULT 'pending',
  `approved_by` int(10) UNSIGNED DEFAULT NULL,
  `approved_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `leave_types`
--

CREATE TABLE `leave_types` (
  `id` int(10) UNSIGNED NOT NULL,
  `company_id` int(10) UNSIGNED NOT NULL,
  `name` varchar(80) NOT NULL,
  `code` varchar(10) NOT NULL,
  `days_allowed` smallint(5) UNSIGNED DEFAULT 0,
  `is_paid` tinyint(1) DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `parties`
--

CREATE TABLE `parties` (
  `id` int(10) UNSIGNED NOT NULL,
  `company_id` int(10) UNSIGNED NOT NULL,
  `branch_id` int(10) UNSIGNED DEFAULT NULL,
  `party_type` enum('customer','supplier','both') NOT NULL,
  `account_id` int(10) UNSIGNED DEFAULT NULL,
  `code` varchar(30) DEFAULT NULL,
  `name` varchar(200) NOT NULL,
  `legal_name` varchar(200) DEFAULT NULL,
  `gstin` varchar(20) DEFAULT NULL,
  `pan` varchar(20) DEFAULT NULL,
  `email` varchar(120) DEFAULT NULL,
  `phone` varchar(30) DEFAULT NULL,
  `mobile` varchar(30) DEFAULT NULL,
  `address_line1` varchar(200) DEFAULT NULL,
  `address_line2` varchar(200) DEFAULT NULL,
  `city` varchar(80) DEFAULT NULL,
  `state` varchar(80) DEFAULT NULL,
  `country` varchar(80) DEFAULT 'India',
  `pincode` varchar(20) DEFAULT NULL,
  `state_code` varchar(5) DEFAULT NULL,
  `credit_limit` decimal(20,4) DEFAULT 0.0000,
  `credit_days` smallint(5) UNSIGNED DEFAULT 30,
  `opening_balance` decimal(20,4) DEFAULT 0.0000,
  `ob_type` enum('debit','credit') DEFAULT 'debit',
  `price_list_id` int(10) UNSIGNED DEFAULT NULL,
  `currency_id` int(10) UNSIGNED DEFAULT NULL,
  `tds_applicable` tinyint(1) DEFAULT 0,
  `tds_rate` decimal(5,2) DEFAULT 0.00,
  `is_active` tinyint(1) DEFAULT 1,
  `notes` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `parties`
--

INSERT INTO `parties` (`id`, `company_id`, `branch_id`, `party_type`, `account_id`, `code`, `name`, `legal_name`, `gstin`, `pan`, `email`, `phone`, `mobile`, `address_line1`, `address_line2`, `city`, `state`, `country`, `pincode`, `state_code`, `credit_limit`, `credit_days`, `opening_balance`, `ob_type`, `price_list_id`, `currency_id`, `tds_applicable`, `tds_rate`, `is_active`, `notes`, `created_at`, `updated_at`) VALUES
(1, 1, NULL, 'supplier', NULL, 'SUP-001', 'Tech Wholesale Ltd.', NULL, NULL, NULL, 'sales@techwholesale.com', '01712345678', NULL, '234 Industrial Area, Dhaka', NULL, NULL, NULL, 'India', NULL, NULL, 0.0000, 30, 0.0000, 'debit', NULL, NULL, 0, 0.00, 1, NULL, '2026-06-10 06:21:02', '2026-06-10 06:21:02'),
(2, 1, NULL, 'supplier', NULL, 'SUP-002', 'Office Mart', NULL, NULL, NULL, 'orders@officemart.com', '01812345679', NULL, '55 Commercial Street, Dhaka', NULL, NULL, NULL, 'India', NULL, NULL, 0.0000, 45, 0.0000, 'debit', NULL, NULL, 0, 0.00, 1, NULL, '2026-06-10 06:21:02', '2026-06-10 06:21:02'),
(3, 1, NULL, 'supplier', NULL, 'SUP-003', 'Global Electronics', NULL, NULL, NULL, 'info@globalelec.com', '01912345680', NULL, '112 Electronics Complex, Dhaka', NULL, NULL, NULL, 'India', NULL, NULL, 0.0000, 30, 0.0000, 'debit', NULL, NULL, 0, 0.00, 1, NULL, '2026-06-10 06:21:02', '2026-06-10 06:21:02'),
(4, 1, NULL, 'supplier', NULL, 'SUP-004', 'Furniture World', NULL, NULL, NULL, 'contact@furnitureworld.com', '01798765432', NULL, '78 Furniture Market, Dhaka', NULL, NULL, NULL, 'India', NULL, NULL, 0.0000, 60, 0.0000, 'debit', NULL, NULL, 0, 0.00, 1, NULL, '2026-06-10 06:21:02', '2026-06-10 06:21:02'),
(5, 1, NULL, 'customer', NULL, 'CUS-001', 'Retail Mart', NULL, NULL, NULL, 'accounts@retailmart.com', '01912345678', NULL, '45 Shopping Mall, Dhaka', NULL, NULL, NULL, 'India', NULL, NULL, 0.0000, 30, 0.0000, 'debit', NULL, NULL, 0, 0.00, 1, NULL, '2026-06-10 06:21:02', '2026-06-10 06:21:02'),
(6, 1, NULL, 'customer', NULL, 'CUS-002', 'Super Store Ltd.', NULL, NULL, NULL, 'purchase@superstore.com', '01512345678', NULL, '67 Commercial Complex, Chittagong', NULL, NULL, NULL, 'India', NULL, NULL, 0.0000, 30, 0.0000, 'debit', NULL, NULL, 0, 0.00, 1, NULL, '2026-06-10 06:21:02', '2026-06-10 06:21:02'),
(7, 1, NULL, 'customer', NULL, 'CUS-003', 'Online Shop BD', NULL, NULL, NULL, 'orders@onlineshop.com', '01612345678', NULL, '89 E-Commerce Hub, Dhaka', NULL, NULL, NULL, 'India', NULL, NULL, 0.0000, 15, 0.0000, 'debit', NULL, NULL, 0, 0.00, 1, NULL, '2026-06-10 06:21:02', '2026-06-10 06:21:02'),
(8, 1, NULL, 'customer', NULL, 'CUS-004', 'Wholesale Distributors', NULL, NULL, NULL, 'info@wholesalebd.com', '01712345699', NULL, '123 Wholesale Market, Dhaka', NULL, NULL, NULL, 'India', NULL, NULL, 0.0000, 45, 0.0000, 'debit', NULL, NULL, 0, 0.00, 1, NULL, '2026-06-10 06:21:02', '2026-06-10 06:21:02');

-- --------------------------------------------------------

--
-- Table structure for table `party_addresses`
--

CREATE TABLE `party_addresses` (
  `id` int(10) UNSIGNED NOT NULL,
  `party_id` int(10) UNSIGNED NOT NULL,
  `label` varchar(60) DEFAULT NULL,
  `address_line1` varchar(200) DEFAULT NULL,
  `address_line2` varchar(200) DEFAULT NULL,
  `city` varchar(80) DEFAULT NULL,
  `state` varchar(80) DEFAULT NULL,
  `country` varchar(80) DEFAULT NULL,
  `pincode` varchar(20) DEFAULT NULL,
  `state_code` varchar(5) DEFAULT NULL,
  `is_default` tinyint(1) DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `party_contacts`
--

CREATE TABLE `party_contacts` (
  `id` int(10) UNSIGNED NOT NULL,
  `party_id` int(10) UNSIGNED NOT NULL,
  `name` varchar(120) DEFAULT NULL,
  `designation` varchar(80) DEFAULT NULL,
  `phone` varchar(30) DEFAULT NULL,
  `email` varchar(120) DEFAULT NULL,
  `is_primary` tinyint(1) DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `payroll_component_details`
--

CREATE TABLE `payroll_component_details` (
  `id` int(10) UNSIGNED NOT NULL,
  `payroll_detail_id` int(10) UNSIGNED NOT NULL,
  `component_id` int(10) UNSIGNED NOT NULL,
  `amount` decimal(20,4) DEFAULT 0.0000
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `payroll_details`
--

CREATE TABLE `payroll_details` (
  `id` int(10) UNSIGNED NOT NULL,
  `payroll_run_id` int(10) UNSIGNED NOT NULL,
  `employee_id` int(10) UNSIGNED NOT NULL,
  `working_days` decimal(5,2) DEFAULT 0.00,
  `present_days` decimal(5,2) DEFAULT 0.00,
  `loss_of_pay_days` decimal(5,2) DEFAULT 0.00,
  `overtime_hrs` decimal(6,2) DEFAULT 0.00,
  `gross_salary` decimal(20,4) DEFAULT 0.0000,
  `total_deductions` decimal(20,4) DEFAULT 0.0000,
  `net_salary` decimal(20,4) DEFAULT 0.0000,
  `pf_employee` decimal(20,4) DEFAULT 0.0000,
  `esi_employee` decimal(20,4) DEFAULT 0.0000,
  `tds_amount` decimal(20,4) DEFAULT 0.0000,
  `pf_employer` decimal(20,4) DEFAULT 0.0000,
  `esi_employer` decimal(20,4) DEFAULT 0.0000,
  `is_paid` tinyint(1) DEFAULT 0,
  `payment_date` date DEFAULT NULL,
  `payment_mode` enum('bank','cash') DEFAULT 'bank'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `payroll_runs`
--

CREATE TABLE `payroll_runs` (
  `id` int(10) UNSIGNED NOT NULL,
  `company_id` int(10) UNSIGNED NOT NULL,
  `branch_id` int(10) UNSIGNED DEFAULT NULL,
  `pay_month` tinyint(3) UNSIGNED NOT NULL,
  `pay_year` smallint(5) UNSIGNED NOT NULL,
  `from_date` date NOT NULL,
  `to_date` date NOT NULL,
  `status` enum('draft','processed','approved','paid') DEFAULT 'draft',
  `total_gross` decimal(20,4) DEFAULT 0.0000,
  `total_deductions` decimal(20,4) DEFAULT 0.0000,
  `total_net` decimal(20,4) DEFAULT 0.0000,
  `journal_entry_id` int(10) UNSIGNED DEFAULT NULL,
  `created_by` int(10) UNSIGNED DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `price_lists`
--

CREATE TABLE `price_lists` (
  `id` int(10) UNSIGNED NOT NULL,
  `company_id` int(10) UNSIGNED NOT NULL,
  `name` varchar(120) NOT NULL,
  `currency_id` int(10) UNSIGNED DEFAULT NULL,
  `type` enum('sales','purchase','both') DEFAULT 'sales',
  `is_default` tinyint(1) DEFAULT 0,
  `is_active` tinyint(1) DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `price_list_items`
--

CREATE TABLE `price_list_items` (
  `id` int(10) UNSIGNED NOT NULL,
  `price_list_id` int(10) UNSIGNED NOT NULL,
  `item_id` int(10) UNSIGNED NOT NULL,
  `unit_id` int(10) UNSIGNED DEFAULT NULL,
  `price` decimal(20,4) NOT NULL,
  `discount_pct` decimal(5,2) DEFAULT 0.00,
  `effective_from` date DEFAULT NULL,
  `effective_to` date DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `roles`
--

CREATE TABLE `roles` (
  `id` int(10) UNSIGNED NOT NULL,
  `company_id` int(10) UNSIGNED DEFAULT NULL COMMENT 'NULL = system-wide, else company-specific',
  `name` varchar(60) NOT NULL,
  `permissions` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`permissions`))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `roles`
--

INSERT INTO `roles` (`id`, `company_id`, `name`, `permissions`) VALUES
(1, NULL, 'superadmin', '[\"*\"]'),
(2, NULL, 'admin', '[\"company.*\",\"accounts.*\",\"journal.*\",\"reports.*\"]'),
(3, NULL, 'accountant', '[\"journal.*\",\"reports.*\"]'),
(4, NULL, 'auditor', '[\"reports.view\"]');

-- --------------------------------------------------------

--
-- Table structure for table `salary_components`
--

CREATE TABLE `salary_components` (
  `id` int(10) UNSIGNED NOT NULL,
  `company_id` int(10) UNSIGNED NOT NULL,
  `name` varchar(120) NOT NULL,
  `code` varchar(20) NOT NULL,
  `component_type` enum('earning','deduction','employer_contribution') NOT NULL,
  `calc_type` enum('fixed','percentage','formula') DEFAULT 'fixed',
  `calc_basis` varchar(100) DEFAULT NULL,
  `value` decimal(10,4) DEFAULT 0.0000,
  `is_taxable` tinyint(1) DEFAULT 0,
  `is_pf_applicable` tinyint(1) DEFAULT 0,
  `is_esi_applicable` tinyint(1) DEFAULT 0,
  `account_id` int(10) UNSIGNED DEFAULT NULL,
  `is_active` tinyint(1) DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `salary_structures`
--

CREATE TABLE `salary_structures` (
  `id` int(10) UNSIGNED NOT NULL,
  `company_id` int(10) UNSIGNED NOT NULL,
  `name` varchar(120) NOT NULL,
  `is_active` tinyint(1) DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `salary_structure_components`
--

CREATE TABLE `salary_structure_components` (
  `id` int(10) UNSIGNED NOT NULL,
  `salary_structure_id` int(10) UNSIGNED NOT NULL,
  `component_id` int(10) UNSIGNED NOT NULL,
  `monthly_amount` decimal(20,4) DEFAULT 0.0000,
  `sequence` tinyint(3) UNSIGNED DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `scenarios`
--

CREATE TABLE `scenarios` (
  `id` int(10) UNSIGNED NOT NULL,
  `company_id` int(10) UNSIGNED NOT NULL,
  `name` varchar(120) NOT NULL,
  `description` text DEFAULT NULL,
  `is_active` tinyint(1) DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `statutory_configs`
--

CREATE TABLE `statutory_configs` (
  `id` int(10) UNSIGNED NOT NULL,
  `company_id` int(10) UNSIGNED NOT NULL,
  `pf_employee_rate` decimal(5,2) DEFAULT 12.00,
  `pf_employer_rate` decimal(5,2) DEFAULT 12.00,
  `pf_wage_ceiling` decimal(12,2) DEFAULT 15000.00,
  `pf_account_id` int(10) UNSIGNED DEFAULT NULL,
  `esi_employee_rate` decimal(5,2) DEFAULT 0.75,
  `esi_employer_rate` decimal(5,2) DEFAULT 3.25,
  `esi_wage_ceiling` decimal(12,2) DEFAULT 21000.00,
  `esi_account_id` int(10) UNSIGNED DEFAULT NULL,
  `tds_account_id` int(10) UNSIGNED DEFAULT NULL,
  `professional_tax_account_id` int(10) UNSIGNED DEFAULT NULL,
  `salary_expense_account_id` int(10) UNSIGNED DEFAULT NULL,
  `salary_payable_account_id` int(10) UNSIGNED DEFAULT NULL,
  `pf_employer_expense_account_id` int(10) UNSIGNED DEFAULT NULL,
  `esi_employer_expense_account_id` int(10) UNSIGNED DEFAULT NULL,
  `standard_working_days` tinyint(4) DEFAULT 26,
  `overtime_rate_multiplier` decimal(4,2) DEFAULT 1.50,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `stock_adjustments`
--

CREATE TABLE `stock_adjustments` (
  `id` int(10) UNSIGNED NOT NULL,
  `company_id` int(10) UNSIGNED NOT NULL,
  `voucher_no` varchar(40) NOT NULL,
  `adj_date` date NOT NULL,
  `warehouse_id` int(10) UNSIGNED NOT NULL,
  `adj_type` enum('write_off','write_in','damage','correction','opening') DEFAULT 'correction',
  `narration` text DEFAULT NULL,
  `status` enum('draft','confirmed','cancelled') DEFAULT 'draft',
  `fiscal_year_id` int(10) UNSIGNED NOT NULL,
  `journal_entry_id` int(10) UNSIGNED DEFAULT NULL,
  `created_by` int(10) UNSIGNED DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `stock_adjustment_items`
--

CREATE TABLE `stock_adjustment_items` (
  `id` int(10) UNSIGNED NOT NULL,
  `adjustment_id` int(10) UNSIGNED NOT NULL,
  `item_id` int(10) UNSIGNED NOT NULL,
  `batch_id` int(10) UNSIGNED DEFAULT NULL,
  `unit_id` int(10) UNSIGNED DEFAULT NULL,
  `qty_system` decimal(20,4) DEFAULT 0.0000,
  `qty_physical` decimal(20,4) DEFAULT 0.0000,
  `variance` decimal(20,4) GENERATED ALWAYS AS (`qty_physical` - `qty_system`) STORED,
  `rate` decimal(20,4) DEFAULT 0.0000,
  `line_order` smallint(5) UNSIGNED DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `stock_balance`
--

CREATE TABLE `stock_balance` (
  `id` int(10) UNSIGNED NOT NULL,
  `company_id` int(10) UNSIGNED NOT NULL,
  `item_id` int(10) UNSIGNED NOT NULL,
  `warehouse_id` int(10) UNSIGNED NOT NULL,
  `batch_id` int(10) UNSIGNED DEFAULT NULL,
  `qty` decimal(20,4) DEFAULT 0.0000,
  `value` decimal(20,4) DEFAULT 0.0000,
  `avg_cost` decimal(20,4) DEFAULT 0.0000
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `stock_ledger`
--

CREATE TABLE `stock_ledger` (
  `id` int(10) UNSIGNED NOT NULL,
  `company_id` int(10) UNSIGNED NOT NULL,
  `item_id` int(10) UNSIGNED NOT NULL,
  `warehouse_id` int(10) UNSIGNED DEFAULT NULL,
  `batch_id` int(10) UNSIGNED DEFAULT NULL,
  `transaction_type` enum('purchase','sale','transfer','adjustment','opening','return_in','return_out','manufacture','consume') NOT NULL,
  `transaction_date` date NOT NULL,
  `ref_type` varchar(30) DEFAULT NULL,
  `ref_id` int(10) UNSIGNED DEFAULT NULL,
  `in_qty` decimal(20,4) DEFAULT 0.0000,
  `out_qty` decimal(20,4) DEFAULT 0.0000,
  `rate` decimal(20,4) DEFAULT 0.0000,
  `value` decimal(20,4) DEFAULT 0.0000,
  `balance_qty` decimal(20,4) DEFAULT 0.0000,
  `balance_value` decimal(20,4) DEFAULT 0.0000,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `stock_transfers`
--

CREATE TABLE `stock_transfers` (
  `id` int(10) UNSIGNED NOT NULL,
  `company_id` int(10) UNSIGNED NOT NULL,
  `voucher_no` varchar(40) NOT NULL,
  `transfer_date` date NOT NULL,
  `from_warehouse_id` int(10) UNSIGNED NOT NULL,
  `to_warehouse_id` int(10) UNSIGNED NOT NULL,
  `narration` text DEFAULT NULL,
  `status` enum('draft','confirmed','cancelled') DEFAULT 'draft',
  `fiscal_year_id` int(10) UNSIGNED NOT NULL,
  `created_by` int(10) UNSIGNED DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `stock_transfer_items`
--

CREATE TABLE `stock_transfer_items` (
  `id` int(10) UNSIGNED NOT NULL,
  `transfer_id` int(10) UNSIGNED NOT NULL,
  `item_id` int(10) UNSIGNED NOT NULL,
  `batch_id` int(10) UNSIGNED DEFAULT NULL,
  `unit_id` int(10) UNSIGNED DEFAULT NULL,
  `qty` decimal(20,4) NOT NULL,
  `rate` decimal(20,4) DEFAULT 0.0000,
  `line_order` smallint(5) UNSIGNED DEFAULT 0,
  `notes` varchar(300) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `tax_categories`
--

CREATE TABLE `tax_categories` (
  `id` int(10) UNSIGNED NOT NULL,
  `company_id` int(10) UNSIGNED NOT NULL,
  `name` varchar(80) NOT NULL,
  `code` varchar(20) NOT NULL,
  `tax_type` enum('gst','vat','none') DEFAULT 'gst',
  `is_active` tinyint(1) DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `tax_rates`
--

CREATE TABLE `tax_rates` (
  `id` int(10) UNSIGNED NOT NULL,
  `tax_category_id` int(10) UNSIGNED NOT NULL,
  `company_id` int(10) UNSIGNED NOT NULL,
  `name` varchar(80) NOT NULL,
  `rate` decimal(8,4) NOT NULL,
  `component` enum('cgst','sgst','igst','cess','vat','other') DEFAULT 'igst',
  `account_id` int(10) UNSIGNED DEFAULT NULL,
  `effective_from` date NOT NULL,
  `effective_to` date DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `tds_slabs`
--

CREATE TABLE `tds_slabs` (
  `id` int(10) UNSIGNED NOT NULL,
  `company_id` int(10) UNSIGNED NOT NULL,
  `fiscal_year_id` int(10) UNSIGNED NOT NULL,
  `regime` enum('old','new') DEFAULT 'new',
  `from_amount` decimal(14,2) NOT NULL DEFAULT 0.00,
  `to_amount` decimal(14,2) DEFAULT NULL,
  `rate` decimal(5,2) NOT NULL DEFAULT 0.00
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `units`
--

CREATE TABLE `units` (
  `id` int(10) UNSIGNED NOT NULL,
  `company_id` int(10) UNSIGNED NOT NULL,
  `name` varchar(60) NOT NULL,
  `symbol` varchar(20) NOT NULL,
  `base_unit_id` int(10) UNSIGNED DEFAULT NULL,
  `conversion` decimal(20,8) DEFAULT 1.00000000
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` int(10) UNSIGNED NOT NULL,
  `name` varchar(120) NOT NULL,
  `email` varchar(120) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `role_id` int(10) UNSIGNED NOT NULL,
  `company_id` int(10) UNSIGNED DEFAULT NULL,
  `branch_id` int(10) UNSIGNED DEFAULT NULL,
  `lang_code` varchar(10) DEFAULT 'en',
  `timezone` varchar(60) DEFAULT 'Asia/Dhaka',
  `theme` varchar(30) DEFAULT 'light',
  `two_fa_enabled` tinyint(1) DEFAULT 0,
  `two_fa_secret` varchar(64) DEFAULT NULL,
  `password_changed_at` timestamp NULL DEFAULT NULL,
  `login_attempts` tinyint(3) UNSIGNED DEFAULT 0,
  `locked_until` timestamp NULL DEFAULT NULL,
  `is_active` tinyint(1) DEFAULT 1,
  `last_login` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id`, `name`, `email`, `password_hash`, `role_id`, `company_id`, `branch_id`, `lang_code`, `timezone`, `theme`, `two_fa_enabled`, `two_fa_secret`, `password_changed_at`, `login_attempts`, `locked_until`, `is_active`, `last_login`, `created_at`) VALUES
(2, 'Administrator', 'admin@example.com', '$2y$10$CqLhtnvhd0v9zaUXp3g8Uu6t/u9l7/hB30OW/lfBUNoW2wpGoveRS', 1, 1, 1, 'en', 'Asia/Dhaka', 'light', 0, NULL, NULL, 0, NULL, 1, '2026-06-10 06:09:21', '2026-06-10 05:58:07'),
(4, 'Test User', 'test@example.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 1, 1, NULL, 'en', 'Asia/Dhaka', 'light', 0, NULL, NULL, 0, NULL, 1, NULL, '2026-06-10 06:05:52');

-- --------------------------------------------------------

--
-- Table structure for table `user_permissions`
--

CREATE TABLE `user_permissions` (
  `id` int(10) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED NOT NULL,
  `permission` varchar(100) NOT NULL,
  `granted` tinyint(1) DEFAULT 1 COMMENT '1=grant, 0=deny'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `voucher_sequences`
--

CREATE TABLE `voucher_sequences` (
  `id` int(10) UNSIGNED NOT NULL,
  `company_id` int(10) UNSIGNED NOT NULL,
  `branch_id` int(10) UNSIGNED DEFAULT NULL,
  `voucher_type` varchar(10) NOT NULL,
  `prefix` varchar(20) DEFAULT '',
  `last_number` int(10) UNSIGNED DEFAULT 0,
  `pad_length` tinyint(3) UNSIGNED DEFAULT 5
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `warehouses`
--

CREATE TABLE `warehouses` (
  `id` int(10) UNSIGNED NOT NULL,
  `company_id` int(10) UNSIGNED NOT NULL,
  `branch_id` int(10) UNSIGNED DEFAULT NULL,
  `name` varchar(120) NOT NULL,
  `code` varchar(20) DEFAULT NULL,
  `address` text DEFAULT NULL,
  `is_active` tinyint(1) DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `whatsapp_config`
--

CREATE TABLE `whatsapp_config` (
  `id` int(10) UNSIGNED NOT NULL,
  `company_id` int(10) UNSIGNED NOT NULL,
  `provider` enum('twilio','meta','wati','custom') DEFAULT 'meta',
  `api_url` varchar(500) DEFAULT NULL,
  `api_key` varchar(500) DEFAULT NULL,
  `phone_id` varchar(100) DEFAULT NULL,
  `from_number` varchar(30) DEFAULT NULL,
  `is_active` tinyint(1) DEFAULT 0,
  `test_mode` tinyint(1) DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `whatsapp_log`
--

CREATE TABLE `whatsapp_log` (
  `id` int(10) UNSIGNED NOT NULL,
  `company_id` int(10) UNSIGNED NOT NULL,
  `message_type` enum('invoice','payslip','statement','reminder') NOT NULL,
  `ref_id` int(10) UNSIGNED DEFAULT NULL,
  `mobile` varchar(20) DEFAULT NULL,
  `message` text DEFAULT NULL,
  `status` enum('queued','sent','delivered','failed') DEFAULT 'queued',
  `sent_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `whatsapp_templates`
--

CREATE TABLE `whatsapp_templates` (
  `id` int(10) UNSIGNED NOT NULL,
  `company_id` int(10) UNSIGNED NOT NULL,
  `template_key` varchar(60) NOT NULL COMMENT 'invoice_due, payment_receipt, interest_notice',
  `lang_code` varchar(10) DEFAULT 'en',
  `body` text NOT NULL,
  `is_active` tinyint(1) DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `work_orders`
--

CREATE TABLE `work_orders` (
  `id` int(10) UNSIGNED NOT NULL,
  `company_id` int(10) UNSIGNED NOT NULL,
  `branch_id` int(10) UNSIGNED DEFAULT NULL,
  `bom_id` int(10) UNSIGNED NOT NULL,
  `wo_number` varchar(30) NOT NULL,
  `planned_date` date NOT NULL,
  `completion_date` date DEFAULT NULL,
  `qty_planned` decimal(20,4) NOT NULL,
  `qty_produced` decimal(20,4) DEFAULT 0.0000,
  `warehouse_id` int(10) UNSIGNED DEFAULT NULL,
  `status` enum('draft','released','in_progress','completed','cancelled') DEFAULT 'draft',
  `notes` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Indexes for dumped tables
--

--
-- Indexes for table `account_types`
--
ALTER TABLE `account_types`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `code` (`code`);

--
-- Indexes for table `asset_categories`
--
ALTER TABLE `asset_categories`
  ADD PRIMARY KEY (`id`),
  ADD KEY `company_id` (`company_id`);

--
-- Indexes for table `asset_depreciation_log`
--
ALTER TABLE `asset_depreciation_log`
  ADD PRIMARY KEY (`id`),
  ADD KEY `asset_id` (`asset_id`),
  ADD KEY `journal_entry_id` (`journal_entry_id`);

--
-- Indexes for table `attendance`
--
ALTER TABLE `attendance`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_attendance` (`company_id`,`employee_id`,`att_date`),
  ADD UNIQUE KEY `uq_att_emp_date` (`company_id`,`employee_id`,`att_date`),
  ADD KEY `idx_att_emp_date` (`employee_id`,`att_date`),
  ADD KEY `idx_att_date` (`company_id`,`att_date`),
  ADD KEY `idx_att_employee` (`company_id`,`employee_id`);

--
-- Indexes for table `audit_log`
--
ALTER TABLE `audit_log`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `backup_log`
--
ALTER TABLE `backup_log`
  ADD PRIMARY KEY (`id`),
  ADD KEY `company_id` (`company_id`);

--
-- Indexes for table `bank_reconciliations`
--
ALTER TABLE `bank_reconciliations`
  ADD PRIMARY KEY (`id`),
  ADD KEY `company_id` (`company_id`),
  ADD KEY `account_id` (`account_id`);

--
-- Indexes for table `bank_reconciliation_items`
--
ALTER TABLE `bank_reconciliation_items`
  ADD PRIMARY KEY (`id`),
  ADD KEY `reconciliation_id` (`reconciliation_id`),
  ADD KEY `journal_line_id` (`journal_line_id`);

--
-- Indexes for table `barcode_scans`
--
ALTER TABLE `barcode_scans`
  ADD PRIMARY KEY (`id`),
  ADD KEY `company_id` (`company_id`),
  ADD KEY `item_id` (`item_id`);

--
-- Indexes for table `bom_headers`
--
ALTER TABLE `bom_headers`
  ADD PRIMARY KEY (`id`),
  ADD KEY `company_id` (`company_id`),
  ADD KEY `finished_item_id` (`finished_item_id`),
  ADD KEY `unit_id` (`unit_id`);

--
-- Indexes for table `bom_items`
--
ALTER TABLE `bom_items`
  ADD PRIMARY KEY (`id`),
  ADD KEY `bom_id` (`bom_id`),
  ADD KEY `item_id` (`item_id`),
  ADD KEY `unit_id` (`unit_id`);

--
-- Indexes for table `branches`
--
ALTER TABLE `branches`
  ADD PRIMARY KEY (`id`),
  ADD KEY `company_id` (`company_id`);

--
-- Indexes for table `budgets`
--
ALTER TABLE `budgets`
  ADD PRIMARY KEY (`id`),
  ADD KEY `company_id` (`company_id`),
  ADD KEY `fiscal_year_id` (`fiscal_year_id`);

--
-- Indexes for table `budget_lines`
--
ALTER TABLE `budget_lines`
  ADD PRIMARY KEY (`id`),
  ADD KEY `budget_id` (`budget_id`),
  ADD KEY `account_id` (`account_id`),
  ADD KEY `cost_centre_id` (`cost_centre_id`);

--
-- Indexes for table `chart_of_accounts`
--
ALTER TABLE `chart_of_accounts`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_coa_code` (`company_id`,`code`),
  ADD KEY `currency_id` (`currency_id`),
  ADD KEY `idx_coa_parent` (`parent_id`),
  ADD KEY `idx_coa_type` (`account_type_id`),
  ADD KEY `idx_coa_company` (`company_id`);

--
-- Indexes for table `cheques`
--
ALTER TABLE `cheques`
  ADD PRIMARY KEY (`id`),
  ADD KEY `company_id` (`company_id`),
  ADD KEY `party_id` (`party_id`),
  ADD KEY `bank_account_id` (`bank_account_id`),
  ADD KEY `journal_entry_id` (`journal_entry_id`);

--
-- Indexes for table `companies`
--
ALTER TABLE `companies`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_company_currency` (`currency_id`);

--
-- Indexes for table `cost_centres`
--
ALTER TABLE `cost_centres`
  ADD PRIMARY KEY (`id`),
  ADD KEY `company_id` (`company_id`),
  ADD KEY `parent_id` (`parent_id`);

--
-- Indexes for table `credit_notes`
--
ALTER TABLE `credit_notes`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fiscal_year_id` (`fiscal_year_id`),
  ADD KEY `idx_cn_company` (`company_id`),
  ADD KEY `idx_cn_party` (`party_id`),
  ADD KEY `idx_cn_status` (`status`);

--
-- Indexes for table `credit_note_items`
--
ALTER TABLE `credit_note_items`
  ADD PRIMARY KEY (`id`),
  ADD KEY `credit_note_id` (`credit_note_id`),
  ADD KEY `item_id` (`item_id`);

--
-- Indexes for table `currencies`
--
ALTER TABLE `currencies`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_currency_code` (`company_id`,`code`);

--
-- Indexes for table `departments`
--
ALTER TABLE `departments`
  ADD PRIMARY KEY (`id`),
  ADD KEY `company_id` (`company_id`);

--
-- Indexes for table `designations`
--
ALTER TABLE `designations`
  ADD PRIMARY KEY (`id`),
  ADD KEY `company_id` (`company_id`);

--
-- Indexes for table `employees`
--
ALTER TABLE `employees`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_emp_code` (`company_id`,`employee_code`),
  ADD KEY `branch_id` (`branch_id`),
  ADD KEY `designation_id` (`designation_id`),
  ADD KEY `idx_emp_company` (`company_id`),
  ADD KEY `idx_emp_dept` (`department_id`),
  ADD KEY `idx_emp_active` (`is_active`),
  ADD KEY `idx_emp_company_active` (`company_id`,`is_active`),
  ADD KEY `idx_emp_department` (`company_id`,`department_id`),
  ADD KEY `idx_emp_structure` (`salary_structure_id`);

--
-- Indexes for table `employee_salary_overrides`
--
ALTER TABLE `employee_salary_overrides`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_emp_comp_date` (`employee_id`,`component_id`,`effective_from`),
  ADD KEY `component_id` (`component_id`);

--
-- Indexes for table `eway_bills`
--
ALTER TABLE `eway_bills`
  ADD PRIMARY KEY (`id`),
  ADD KEY `company_id` (`company_id`),
  ADD KEY `invoice_id` (`invoice_id`);

--
-- Indexes for table `exchange_rates`
--
ALTER TABLE `exchange_rates`
  ADD PRIMARY KEY (`id`),
  ADD KEY `company_id` (`company_id`),
  ADD KEY `from_currency` (`from_currency`),
  ADD KEY `to_currency` (`to_currency`);

--
-- Indexes for table `fiscal_years`
--
ALTER TABLE `fiscal_years`
  ADD PRIMARY KEY (`id`),
  ADD KEY `company_id` (`company_id`);

--
-- Indexes for table `fixed_assets`
--
ALTER TABLE `fixed_assets`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_asset_code` (`company_id`,`asset_code`),
  ADD KEY `branch_id` (`branch_id`),
  ADD KEY `category_id` (`category_id`);

--
-- Indexes for table `gst_returns`
--
ALTER TABLE `gst_returns`
  ADD PRIMARY KEY (`id`),
  ADD KEY `company_id` (`company_id`);

--
-- Indexes for table `hsn_codes`
--
ALTER TABLE `hsn_codes`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_hsn` (`company_id`,`hsn_code`),
  ADD KEY `tax_cat_id` (`tax_cat_id`);

--
-- Indexes for table `import_logs`
--
ALTER TABLE `import_logs`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `interest_configurations`
--
ALTER TABLE `interest_configurations`
  ADD PRIMARY KEY (`id`),
  ADD KEY `company_id` (`company_id`),
  ADD KEY `account_id` (`account_id`);

--
-- Indexes for table `interest_ledger`
--
ALTER TABLE `interest_ledger`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_party` (`party_id`),
  ADD KEY `idx_config` (`interest_config_id`);

--
-- Indexes for table `invoices`
--
ALTER TABLE `invoices`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_invoice` (`company_id`,`invoice_type`,`voucher_no`),
  ADD KEY `branch_id` (`branch_id`),
  ADD KEY `warehouse_id` (`warehouse_id`),
  ADD KEY `fiscal_year_id` (`fiscal_year_id`),
  ADD KEY `currency_id` (`currency_id`),
  ADD KEY `journal_entry_id` (`journal_entry_id`),
  ADD KEY `idx_inv_party` (`party_id`),
  ADD KEY `idx_inv_date` (`invoice_date`),
  ADD KEY `idx_inv_type` (`invoice_type`),
  ADD KEY `idx_inv_status` (`status`),
  ADD KEY `idx_inv_company` (`company_id`,`invoice_type`,`invoice_date`),
  ADD KEY `idx_inv_company_type` (`company_id`,`invoice_type`),
  ADD KEY `idx_inv_ref` (`ref_invoice_id`);

--
-- Indexes for table `invoice_items`
--
ALTER TABLE `invoice_items`
  ADD PRIMARY KEY (`id`),
  ADD KEY `warehouse_id` (`warehouse_id`),
  ADD KEY `batch_id` (`batch_id`),
  ADD KEY `unit_id` (`unit_id`),
  ADD KEY `tax_cat_id` (`tax_cat_id`),
  ADD KEY `idx_ii_invoice` (`invoice_id`),
  ADD KEY `idx_ii_item` (`item_id`);

--
-- Indexes for table `invoice_payments`
--
ALTER TABLE `invoice_payments`
  ADD PRIMARY KEY (`id`),
  ADD KEY `bank_account_id` (`bank_account_id`),
  ADD KEY `journal_entry_id` (`journal_entry_id`),
  ADD KEY `idx_ip_invoice` (`invoice_id`),
  ADD KEY `idx_ip_company` (`company_id`);

--
-- Indexes for table `invoice_templates`
--
ALTER TABLE `invoice_templates`
  ADD PRIMARY KEY (`id`),
  ADD KEY `company_id` (`company_id`);

--
-- Indexes for table `items`
--
ALTER TABLE `items`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_item_code` (`company_id`,`code`),
  ADD KEY `category_id` (`category_id`),
  ADD KEY `hsn_id` (`hsn_id`),
  ADD KEY `tax_cat_id` (`tax_cat_id`),
  ADD KEY `unit_id` (`unit_id`),
  ADD KEY `purchase_unit_id` (`purchase_unit_id`),
  ADD KEY `sales_account_id` (`sales_account_id`),
  ADD KEY `purchase_account_id` (`purchase_account_id`),
  ADD KEY `stock_account_id` (`stock_account_id`),
  ADD KEY `idx_item_company_active` (`company_id`,`is_active`),
  ADD KEY `idx_item_barcode` (`barcode`),
  ADD KEY `idx_item_category` (`company_id`,`category_id`);

--
-- Indexes for table `item_batches`
--
ALTER TABLE `item_batches`
  ADD PRIMARY KEY (`id`),
  ADD KEY `item_id` (`item_id`),
  ADD KEY `idx_batch_item` (`company_id`,`item_id`),
  ADD KEY `idx_batch_expiry` (`expiry_date`);

--
-- Indexes for table `item_categories`
--
ALTER TABLE `item_categories`
  ADD PRIMARY KEY (`id`),
  ADD KEY `company_id` (`company_id`),
  ADD KEY `parent_id` (`parent_id`);

--
-- Indexes for table `journal_entries`
--
ALTER TABLE `journal_entries`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_voucher` (`company_id`,`voucher_no`,`voucher_type`),
  ADD KEY `branch_id` (`branch_id`),
  ADD KEY `fiscal_year_id` (`fiscal_year_id`),
  ADD KEY `idx_je_company_date` (`company_id`,`entry_date`),
  ADD KEY `idx_je_status` (`status`),
  ADD KEY `idx_je_voucher_type` (`voucher_type`),
  ADD KEY `scenario_id` (`scenario_id`);

--
-- Indexes for table `journal_lines`
--
ALTER TABLE `journal_lines`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_jl_account` (`account_id`),
  ADD KEY `idx_jl_entry` (`journal_entry_id`),
  ADD KEY `cost_centre_id` (`cost_centre_id`);

--
-- Indexes for table `languages`
--
ALTER TABLE `languages`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `code` (`code`);

--
-- Indexes for table `leave_applications`
--
ALTER TABLE `leave_applications`
  ADD PRIMARY KEY (`id`),
  ADD KEY `employee_id` (`employee_id`),
  ADD KEY `leave_type_id` (`leave_type_id`),
  ADD KEY `idx_la_employee` (`company_id`,`employee_id`),
  ADD KEY `idx_la_status` (`company_id`,`status`);

--
-- Indexes for table `leave_types`
--
ALTER TABLE `leave_types`
  ADD PRIMARY KEY (`id`),
  ADD KEY `company_id` (`company_id`);

--
-- Indexes for table `parties`
--
ALTER TABLE `parties`
  ADD PRIMARY KEY (`id`),
  ADD KEY `branch_id` (`branch_id`),
  ADD KEY `account_id` (`account_id`),
  ADD KEY `currency_id` (`currency_id`),
  ADD KEY `idx_party_type` (`party_type`),
  ADD KEY `idx_party_company` (`company_id`),
  ADD KEY `idx_party_gstin` (`gstin`),
  ADD KEY `idx_party_active` (`company_id`,`is_active`);

--
-- Indexes for table `party_addresses`
--
ALTER TABLE `party_addresses`
  ADD PRIMARY KEY (`id`),
  ADD KEY `party_id` (`party_id`);

--
-- Indexes for table `party_contacts`
--
ALTER TABLE `party_contacts`
  ADD PRIMARY KEY (`id`),
  ADD KEY `party_id` (`party_id`);

--
-- Indexes for table `payroll_component_details`
--
ALTER TABLE `payroll_component_details`
  ADD PRIMARY KEY (`id`),
  ADD KEY `payroll_detail_id` (`payroll_detail_id`),
  ADD KEY `component_id` (`component_id`);

--
-- Indexes for table `payroll_details`
--
ALTER TABLE `payroll_details`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_pd_run` (`payroll_run_id`),
  ADD KEY `idx_pd_employee` (`employee_id`);

--
-- Indexes for table `payroll_runs`
--
ALTER TABLE `payroll_runs`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_payroll` (`company_id`,`branch_id`,`pay_month`,`pay_year`),
  ADD KEY `journal_entry_id` (`journal_entry_id`),
  ADD KEY `idx_pay_period` (`company_id`,`pay_year`,`pay_month`),
  ADD KEY `idx_pr_company_month` (`company_id`,`pay_year`,`pay_month`),
  ADD KEY `idx_pr_status` (`company_id`,`status`);

--
-- Indexes for table `price_lists`
--
ALTER TABLE `price_lists`
  ADD PRIMARY KEY (`id`),
  ADD KEY `company_id` (`company_id`),
  ADD KEY `currency_id` (`currency_id`);

--
-- Indexes for table `price_list_items`
--
ALTER TABLE `price_list_items`
  ADD PRIMARY KEY (`id`),
  ADD KEY `price_list_id` (`price_list_id`);

--
-- Indexes for table `roles`
--
ALTER TABLE `roles`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `name` (`name`);

--
-- Indexes for table `salary_components`
--
ALTER TABLE `salary_components`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_salary_comp` (`company_id`,`code`),
  ADD KEY `account_id` (`account_id`);

--
-- Indexes for table `salary_structures`
--
ALTER TABLE `salary_structures`
  ADD PRIMARY KEY (`id`),
  ADD KEY `company_id` (`company_id`);

--
-- Indexes for table `salary_structure_components`
--
ALTER TABLE `salary_structure_components`
  ADD PRIMARY KEY (`id`),
  ADD KEY `salary_structure_id` (`salary_structure_id`),
  ADD KEY `component_id` (`component_id`);

--
-- Indexes for table `scenarios`
--
ALTER TABLE `scenarios`
  ADD PRIMARY KEY (`id`),
  ADD KEY `company_id` (`company_id`);

--
-- Indexes for table `statutory_configs`
--
ALTER TABLE `statutory_configs`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `company_id` (`company_id`);

--
-- Indexes for table `stock_adjustments`
--
ALTER TABLE `stock_adjustments`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `stock_adjustment_items`
--
ALTER TABLE `stock_adjustment_items`
  ADD PRIMARY KEY (`id`),
  ADD KEY `adjustment_id` (`adjustment_id`),
  ADD KEY `item_id` (`item_id`);

--
-- Indexes for table `stock_balance`
--
ALTER TABLE `stock_balance`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_stock` (`company_id`,`item_id`,`warehouse_id`,`batch_id`),
  ADD UNIQUE KEY `uq_sb_item_wh_batch` (`company_id`,`item_id`,`warehouse_id`,`batch_id`),
  ADD KEY `batch_id` (`batch_id`),
  ADD KEY `idx_sb_item` (`item_id`),
  ADD KEY `idx_sb_wh` (`warehouse_id`);

--
-- Indexes for table `stock_ledger`
--
ALTER TABLE `stock_ledger`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_sl_item` (`item_id`),
  ADD KEY `idx_sl_warehouse` (`warehouse_id`),
  ADD KEY `idx_sl_date` (`transaction_date`),
  ADD KEY `idx_sl_ref` (`ref_type`,`ref_id`),
  ADD KEY `idx_sl_company_item` (`company_id`,`item_id`),
  ADD KEY `idx_sl_batch` (`batch_id`);

--
-- Indexes for table `stock_transfers`
--
ALTER TABLE `stock_transfers`
  ADD PRIMARY KEY (`id`),
  ADD KEY `company_id` (`company_id`),
  ADD KEY `from_warehouse_id` (`from_warehouse_id`),
  ADD KEY `to_warehouse_id` (`to_warehouse_id`);

--
-- Indexes for table `stock_transfer_items`
--
ALTER TABLE `stock_transfer_items`
  ADD PRIMARY KEY (`id`),
  ADD KEY `transfer_id` (`transfer_id`),
  ADD KEY `item_id` (`item_id`);

--
-- Indexes for table `tax_categories`
--
ALTER TABLE `tax_categories`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_tax_cat` (`company_id`,`code`);

--
-- Indexes for table `tax_rates`
--
ALTER TABLE `tax_rates`
  ADD PRIMARY KEY (`id`),
  ADD KEY `tax_category_id` (`tax_category_id`),
  ADD KEY `company_id` (`company_id`),
  ADD KEY `account_id` (`account_id`);

--
-- Indexes for table `tds_slabs`
--
ALTER TABLE `tds_slabs`
  ADD PRIMARY KEY (`id`),
  ADD KEY `company_id` (`company_id`);

--
-- Indexes for table `units`
--
ALTER TABLE `units`
  ADD PRIMARY KEY (`id`),
  ADD KEY `company_id` (`company_id`),
  ADD KEY `base_unit_id` (`base_unit_id`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `email` (`email`),
  ADD KEY `role_id` (`role_id`),
  ADD KEY `company_id` (`company_id`),
  ADD KEY `branch_id` (`branch_id`);

--
-- Indexes for table `user_permissions`
--
ALTER TABLE `user_permissions`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_user_perm` (`user_id`,`permission`),
  ADD KEY `idx_user` (`user_id`);

--
-- Indexes for table `voucher_sequences`
--
ALTER TABLE `voucher_sequences`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_seq` (`company_id`,`branch_id`,`voucher_type`);

--
-- Indexes for table `warehouses`
--
ALTER TABLE `warehouses`
  ADD PRIMARY KEY (`id`),
  ADD KEY `company_id` (`company_id`),
  ADD KEY `branch_id` (`branch_id`);

--
-- Indexes for table `whatsapp_config`
--
ALTER TABLE `whatsapp_config`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_company` (`company_id`);

--
-- Indexes for table `whatsapp_log`
--
ALTER TABLE `whatsapp_log`
  ADD PRIMARY KEY (`id`),
  ADD KEY `company_id` (`company_id`);

--
-- Indexes for table `whatsapp_templates`
--
ALTER TABLE `whatsapp_templates`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_tpl` (`company_id`,`template_key`,`lang_code`);

--
-- Indexes for table `work_orders`
--
ALTER TABLE `work_orders`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_wo` (`company_id`,`wo_number`),
  ADD KEY `branch_id` (`branch_id`),
  ADD KEY `bom_id` (`bom_id`),
  ADD KEY `warehouse_id` (`warehouse_id`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `account_types`
--
ALTER TABLE `account_types`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

--
-- AUTO_INCREMENT for table `asset_categories`
--
ALTER TABLE `asset_categories`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `asset_depreciation_log`
--
ALTER TABLE `asset_depreciation_log`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `attendance`
--
ALTER TABLE `attendance`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `audit_log`
--
ALTER TABLE `audit_log`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `backup_log`
--
ALTER TABLE `backup_log`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `bank_reconciliations`
--
ALTER TABLE `bank_reconciliations`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `bank_reconciliation_items`
--
ALTER TABLE `bank_reconciliation_items`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `barcode_scans`
--
ALTER TABLE `barcode_scans`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `bom_headers`
--
ALTER TABLE `bom_headers`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `bom_items`
--
ALTER TABLE `bom_items`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `branches`
--
ALTER TABLE `branches`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `budgets`
--
ALTER TABLE `budgets`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `budget_lines`
--
ALTER TABLE `budget_lines`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `chart_of_accounts`
--
ALTER TABLE `chart_of_accounts`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=97;

--
-- AUTO_INCREMENT for table `cheques`
--
ALTER TABLE `cheques`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `companies`
--
ALTER TABLE `companies`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `cost_centres`
--
ALTER TABLE `cost_centres`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `credit_notes`
--
ALTER TABLE `credit_notes`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `credit_note_items`
--
ALTER TABLE `credit_note_items`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `currencies`
--
ALTER TABLE `currencies`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `departments`
--
ALTER TABLE `departments`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `designations`
--
ALTER TABLE `designations`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `employees`
--
ALTER TABLE `employees`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `employee_salary_overrides`
--
ALTER TABLE `employee_salary_overrides`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `eway_bills`
--
ALTER TABLE `eway_bills`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `exchange_rates`
--
ALTER TABLE `exchange_rates`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `fiscal_years`
--
ALTER TABLE `fiscal_years`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `fixed_assets`
--
ALTER TABLE `fixed_assets`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `gst_returns`
--
ALTER TABLE `gst_returns`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `hsn_codes`
--
ALTER TABLE `hsn_codes`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `import_logs`
--
ALTER TABLE `import_logs`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `interest_configurations`
--
ALTER TABLE `interest_configurations`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `interest_ledger`
--
ALTER TABLE `interest_ledger`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `invoices`
--
ALTER TABLE `invoices`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `invoice_items`
--
ALTER TABLE `invoice_items`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `invoice_payments`
--
ALTER TABLE `invoice_payments`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `invoice_templates`
--
ALTER TABLE `invoice_templates`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `items`
--
ALTER TABLE `items`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `item_batches`
--
ALTER TABLE `item_batches`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `item_categories`
--
ALTER TABLE `item_categories`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `journal_entries`
--
ALTER TABLE `journal_entries`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=19;

--
-- AUTO_INCREMENT for table `journal_lines`
--
ALTER TABLE `journal_lines`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=54;

--
-- AUTO_INCREMENT for table `languages`
--
ALTER TABLE `languages`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `leave_applications`
--
ALTER TABLE `leave_applications`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `leave_types`
--
ALTER TABLE `leave_types`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=15;

--
-- AUTO_INCREMENT for table `parties`
--
ALTER TABLE `parties`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

--
-- AUTO_INCREMENT for table `party_addresses`
--
ALTER TABLE `party_addresses`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `party_contacts`
--
ALTER TABLE `party_contacts`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `payroll_component_details`
--
ALTER TABLE `payroll_component_details`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `payroll_details`
--
ALTER TABLE `payroll_details`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `payroll_runs`
--
ALTER TABLE `payroll_runs`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `price_lists`
--
ALTER TABLE `price_lists`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `price_list_items`
--
ALTER TABLE `price_list_items`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `roles`
--
ALTER TABLE `roles`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `salary_components`
--
ALTER TABLE `salary_components`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=29;

--
-- AUTO_INCREMENT for table `salary_structures`
--
ALTER TABLE `salary_structures`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `salary_structure_components`
--
ALTER TABLE `salary_structure_components`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `scenarios`
--
ALTER TABLE `scenarios`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `statutory_configs`
--
ALTER TABLE `statutory_configs`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `stock_adjustments`
--
ALTER TABLE `stock_adjustments`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `stock_adjustment_items`
--
ALTER TABLE `stock_adjustment_items`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `stock_balance`
--
ALTER TABLE `stock_balance`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `stock_ledger`
--
ALTER TABLE `stock_ledger`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `stock_transfers`
--
ALTER TABLE `stock_transfers`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `stock_transfer_items`
--
ALTER TABLE `stock_transfer_items`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `tax_categories`
--
ALTER TABLE `tax_categories`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `tax_rates`
--
ALTER TABLE `tax_rates`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `tds_slabs`
--
ALTER TABLE `tds_slabs`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=13;

--
-- AUTO_INCREMENT for table `units`
--
ALTER TABLE `units`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `user_permissions`
--
ALTER TABLE `user_permissions`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `voucher_sequences`
--
ALTER TABLE `voucher_sequences`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `warehouses`
--
ALTER TABLE `warehouses`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `whatsapp_config`
--
ALTER TABLE `whatsapp_config`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `whatsapp_log`
--
ALTER TABLE `whatsapp_log`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `whatsapp_templates`
--
ALTER TABLE `whatsapp_templates`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `work_orders`
--
ALTER TABLE `work_orders`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `asset_categories`
--
ALTER TABLE `asset_categories`
  ADD CONSTRAINT `asset_categories_ibfk_1` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`);

--
-- Constraints for table `asset_depreciation_log`
--
ALTER TABLE `asset_depreciation_log`
  ADD CONSTRAINT `asset_depreciation_log_ibfk_1` FOREIGN KEY (`asset_id`) REFERENCES `fixed_assets` (`id`),
  ADD CONSTRAINT `asset_depreciation_log_ibfk_2` FOREIGN KEY (`journal_entry_id`) REFERENCES `journal_entries` (`id`);

--
-- Constraints for table `attendance`
--
ALTER TABLE `attendance`
  ADD CONSTRAINT `attendance_ibfk_1` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`),
  ADD CONSTRAINT `attendance_ibfk_2` FOREIGN KEY (`employee_id`) REFERENCES `employees` (`id`);

--
-- Constraints for table `backup_log`
--
ALTER TABLE `backup_log`
  ADD CONSTRAINT `backup_log_ibfk_1` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`);

--
-- Constraints for table `bank_reconciliations`
--
ALTER TABLE `bank_reconciliations`
  ADD CONSTRAINT `bank_reconciliations_ibfk_1` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`),
  ADD CONSTRAINT `bank_reconciliations_ibfk_2` FOREIGN KEY (`account_id`) REFERENCES `chart_of_accounts` (`id`);

--
-- Constraints for table `bank_reconciliation_items`
--
ALTER TABLE `bank_reconciliation_items`
  ADD CONSTRAINT `bank_reconciliation_items_ibfk_1` FOREIGN KEY (`reconciliation_id`) REFERENCES `bank_reconciliations` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `bank_reconciliation_items_ibfk_2` FOREIGN KEY (`journal_line_id`) REFERENCES `journal_lines` (`id`);

--
-- Constraints for table `barcode_scans`
--
ALTER TABLE `barcode_scans`
  ADD CONSTRAINT `barcode_scans_ibfk_1` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`),
  ADD CONSTRAINT `barcode_scans_ibfk_2` FOREIGN KEY (`item_id`) REFERENCES `items` (`id`);

--
-- Constraints for table `bom_headers`
--
ALTER TABLE `bom_headers`
  ADD CONSTRAINT `bom_headers_ibfk_1` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`),
  ADD CONSTRAINT `bom_headers_ibfk_2` FOREIGN KEY (`finished_item_id`) REFERENCES `items` (`id`),
  ADD CONSTRAINT `bom_headers_ibfk_3` FOREIGN KEY (`unit_id`) REFERENCES `units` (`id`);

--
-- Constraints for table `bom_items`
--
ALTER TABLE `bom_items`
  ADD CONSTRAINT `bom_items_ibfk_1` FOREIGN KEY (`bom_id`) REFERENCES `bom_headers` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `bom_items_ibfk_2` FOREIGN KEY (`item_id`) REFERENCES `items` (`id`),
  ADD CONSTRAINT `bom_items_ibfk_3` FOREIGN KEY (`unit_id`) REFERENCES `units` (`id`);

--
-- Constraints for table `branches`
--
ALTER TABLE `branches`
  ADD CONSTRAINT `branches_ibfk_1` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `budgets`
--
ALTER TABLE `budgets`
  ADD CONSTRAINT `budgets_ibfk_1` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`),
  ADD CONSTRAINT `budgets_ibfk_2` FOREIGN KEY (`fiscal_year_id`) REFERENCES `fiscal_years` (`id`);

--
-- Constraints for table `budget_lines`
--
ALTER TABLE `budget_lines`
  ADD CONSTRAINT `budget_lines_ibfk_1` FOREIGN KEY (`budget_id`) REFERENCES `budgets` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `budget_lines_ibfk_2` FOREIGN KEY (`account_id`) REFERENCES `chart_of_accounts` (`id`),
  ADD CONSTRAINT `budget_lines_ibfk_3` FOREIGN KEY (`cost_centre_id`) REFERENCES `cost_centres` (`id`);

--
-- Constraints for table `chart_of_accounts`
--
ALTER TABLE `chart_of_accounts`
  ADD CONSTRAINT `chart_of_accounts_ibfk_1` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `chart_of_accounts_ibfk_2` FOREIGN KEY (`parent_id`) REFERENCES `chart_of_accounts` (`id`),
  ADD CONSTRAINT `chart_of_accounts_ibfk_3` FOREIGN KEY (`account_type_id`) REFERENCES `account_types` (`id`),
  ADD CONSTRAINT `chart_of_accounts_ibfk_4` FOREIGN KEY (`currency_id`) REFERENCES `currencies` (`id`);

--
-- Constraints for table `cheques`
--
ALTER TABLE `cheques`
  ADD CONSTRAINT `cheques_ibfk_1` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`),
  ADD CONSTRAINT `cheques_ibfk_2` FOREIGN KEY (`party_id`) REFERENCES `parties` (`id`),
  ADD CONSTRAINT `cheques_ibfk_3` FOREIGN KEY (`bank_account_id`) REFERENCES `chart_of_accounts` (`id`),
  ADD CONSTRAINT `cheques_ibfk_4` FOREIGN KEY (`journal_entry_id`) REFERENCES `journal_entries` (`id`);

--
-- Constraints for table `companies`
--
ALTER TABLE `companies`
  ADD CONSTRAINT `fk_company_currency` FOREIGN KEY (`currency_id`) REFERENCES `currencies` (`id`);

--
-- Constraints for table `cost_centres`
--
ALTER TABLE `cost_centres`
  ADD CONSTRAINT `cost_centres_ibfk_1` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`),
  ADD CONSTRAINT `cost_centres_ibfk_2` FOREIGN KEY (`parent_id`) REFERENCES `cost_centres` (`id`);

--
-- Constraints for table `credit_notes`
--
ALTER TABLE `credit_notes`
  ADD CONSTRAINT `credit_notes_ibfk_1` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`),
  ADD CONSTRAINT `credit_notes_ibfk_2` FOREIGN KEY (`party_id`) REFERENCES `parties` (`id`),
  ADD CONSTRAINT `credit_notes_ibfk_3` FOREIGN KEY (`fiscal_year_id`) REFERENCES `fiscal_years` (`id`);

--
-- Constraints for table `credit_note_items`
--
ALTER TABLE `credit_note_items`
  ADD CONSTRAINT `credit_note_items_ibfk_1` FOREIGN KEY (`credit_note_id`) REFERENCES `credit_notes` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `credit_note_items_ibfk_2` FOREIGN KEY (`item_id`) REFERENCES `items` (`id`);

--
-- Constraints for table `currencies`
--
ALTER TABLE `currencies`
  ADD CONSTRAINT `currencies_ibfk_1` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `departments`
--
ALTER TABLE `departments`
  ADD CONSTRAINT `departments_ibfk_1` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`);

--
-- Constraints for table `designations`
--
ALTER TABLE `designations`
  ADD CONSTRAINT `designations_ibfk_1` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`);

--
-- Constraints for table `employees`
--
ALTER TABLE `employees`
  ADD CONSTRAINT `employees_ibfk_1` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`),
  ADD CONSTRAINT `employees_ibfk_2` FOREIGN KEY (`branch_id`) REFERENCES `branches` (`id`),
  ADD CONSTRAINT `employees_ibfk_3` FOREIGN KEY (`department_id`) REFERENCES `departments` (`id`),
  ADD CONSTRAINT `employees_ibfk_4` FOREIGN KEY (`designation_id`) REFERENCES `designations` (`id`);

--
-- Constraints for table `employee_salary_overrides`
--
ALTER TABLE `employee_salary_overrides`
  ADD CONSTRAINT `employee_salary_overrides_ibfk_1` FOREIGN KEY (`employee_id`) REFERENCES `employees` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `employee_salary_overrides_ibfk_2` FOREIGN KEY (`component_id`) REFERENCES `salary_components` (`id`);

--
-- Constraints for table `eway_bills`
--
ALTER TABLE `eway_bills`
  ADD CONSTRAINT `eway_bills_ibfk_1` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`),
  ADD CONSTRAINT `eway_bills_ibfk_2` FOREIGN KEY (`invoice_id`) REFERENCES `invoices` (`id`);

--
-- Constraints for table `exchange_rates`
--
ALTER TABLE `exchange_rates`
  ADD CONSTRAINT `exchange_rates_ibfk_1` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`),
  ADD CONSTRAINT `exchange_rates_ibfk_2` FOREIGN KEY (`from_currency`) REFERENCES `currencies` (`id`),
  ADD CONSTRAINT `exchange_rates_ibfk_3` FOREIGN KEY (`to_currency`) REFERENCES `currencies` (`id`);

--
-- Constraints for table `fiscal_years`
--
ALTER TABLE `fiscal_years`
  ADD CONSTRAINT `fiscal_years_ibfk_1` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `fixed_assets`
--
ALTER TABLE `fixed_assets`
  ADD CONSTRAINT `fixed_assets_ibfk_1` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`),
  ADD CONSTRAINT `fixed_assets_ibfk_2` FOREIGN KEY (`branch_id`) REFERENCES `branches` (`id`),
  ADD CONSTRAINT `fixed_assets_ibfk_3` FOREIGN KEY (`category_id`) REFERENCES `asset_categories` (`id`);

--
-- Constraints for table `gst_returns`
--
ALTER TABLE `gst_returns`
  ADD CONSTRAINT `gst_returns_ibfk_1` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`);

--
-- Constraints for table `hsn_codes`
--
ALTER TABLE `hsn_codes`
  ADD CONSTRAINT `hsn_codes_ibfk_1` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`),
  ADD CONSTRAINT `hsn_codes_ibfk_2` FOREIGN KEY (`tax_cat_id`) REFERENCES `tax_categories` (`id`);

--
-- Constraints for table `interest_configurations`
--
ALTER TABLE `interest_configurations`
  ADD CONSTRAINT `interest_configurations_ibfk_1` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`),
  ADD CONSTRAINT `interest_configurations_ibfk_2` FOREIGN KEY (`account_id`) REFERENCES `chart_of_accounts` (`id`);

--
-- Constraints for table `invoices`
--
ALTER TABLE `invoices`
  ADD CONSTRAINT `invoices_ibfk_1` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`),
  ADD CONSTRAINT `invoices_ibfk_2` FOREIGN KEY (`branch_id`) REFERENCES `branches` (`id`),
  ADD CONSTRAINT `invoices_ibfk_3` FOREIGN KEY (`party_id`) REFERENCES `parties` (`id`),
  ADD CONSTRAINT `invoices_ibfk_4` FOREIGN KEY (`warehouse_id`) REFERENCES `warehouses` (`id`),
  ADD CONSTRAINT `invoices_ibfk_5` FOREIGN KEY (`fiscal_year_id`) REFERENCES `fiscal_years` (`id`),
  ADD CONSTRAINT `invoices_ibfk_6` FOREIGN KEY (`currency_id`) REFERENCES `currencies` (`id`),
  ADD CONSTRAINT `invoices_ibfk_7` FOREIGN KEY (`journal_entry_id`) REFERENCES `journal_entries` (`id`);

--
-- Constraints for table `invoice_items`
--
ALTER TABLE `invoice_items`
  ADD CONSTRAINT `invoice_items_ibfk_1` FOREIGN KEY (`invoice_id`) REFERENCES `invoices` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `invoice_items_ibfk_2` FOREIGN KEY (`item_id`) REFERENCES `items` (`id`),
  ADD CONSTRAINT `invoice_items_ibfk_3` FOREIGN KEY (`warehouse_id`) REFERENCES `warehouses` (`id`),
  ADD CONSTRAINT `invoice_items_ibfk_4` FOREIGN KEY (`batch_id`) REFERENCES `item_batches` (`id`),
  ADD CONSTRAINT `invoice_items_ibfk_5` FOREIGN KEY (`unit_id`) REFERENCES `units` (`id`),
  ADD CONSTRAINT `invoice_items_ibfk_6` FOREIGN KEY (`tax_cat_id`) REFERENCES `tax_categories` (`id`);

--
-- Constraints for table `invoice_payments`
--
ALTER TABLE `invoice_payments`
  ADD CONSTRAINT `invoice_payments_ibfk_1` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`),
  ADD CONSTRAINT `invoice_payments_ibfk_2` FOREIGN KEY (`invoice_id`) REFERENCES `invoices` (`id`),
  ADD CONSTRAINT `invoice_payments_ibfk_3` FOREIGN KEY (`bank_account_id`) REFERENCES `chart_of_accounts` (`id`),
  ADD CONSTRAINT `invoice_payments_ibfk_4` FOREIGN KEY (`journal_entry_id`) REFERENCES `journal_entries` (`id`);

--
-- Constraints for table `invoice_templates`
--
ALTER TABLE `invoice_templates`
  ADD CONSTRAINT `invoice_templates_ibfk_1` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`);

--
-- Constraints for table `items`
--
ALTER TABLE `items`
  ADD CONSTRAINT `items_ibfk_1` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`),
  ADD CONSTRAINT `items_ibfk_2` FOREIGN KEY (`category_id`) REFERENCES `item_categories` (`id`),
  ADD CONSTRAINT `items_ibfk_3` FOREIGN KEY (`hsn_id`) REFERENCES `hsn_codes` (`id`),
  ADD CONSTRAINT `items_ibfk_4` FOREIGN KEY (`tax_cat_id`) REFERENCES `tax_categories` (`id`),
  ADD CONSTRAINT `items_ibfk_5` FOREIGN KEY (`unit_id`) REFERENCES `units` (`id`),
  ADD CONSTRAINT `items_ibfk_6` FOREIGN KEY (`purchase_unit_id`) REFERENCES `units` (`id`),
  ADD CONSTRAINT `items_ibfk_7` FOREIGN KEY (`sales_account_id`) REFERENCES `chart_of_accounts` (`id`),
  ADD CONSTRAINT `items_ibfk_8` FOREIGN KEY (`purchase_account_id`) REFERENCES `chart_of_accounts` (`id`),
  ADD CONSTRAINT `items_ibfk_9` FOREIGN KEY (`stock_account_id`) REFERENCES `chart_of_accounts` (`id`);

--
-- Constraints for table `item_batches`
--
ALTER TABLE `item_batches`
  ADD CONSTRAINT `item_batches_ibfk_1` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`),
  ADD CONSTRAINT `item_batches_ibfk_2` FOREIGN KEY (`item_id`) REFERENCES `items` (`id`);

--
-- Constraints for table `item_categories`
--
ALTER TABLE `item_categories`
  ADD CONSTRAINT `item_categories_ibfk_1` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`),
  ADD CONSTRAINT `item_categories_ibfk_2` FOREIGN KEY (`parent_id`) REFERENCES `item_categories` (`id`);

--
-- Constraints for table `journal_entries`
--
ALTER TABLE `journal_entries`
  ADD CONSTRAINT `journal_entries_ibfk_1` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`),
  ADD CONSTRAINT `journal_entries_ibfk_2` FOREIGN KEY (`branch_id`) REFERENCES `branches` (`id`),
  ADD CONSTRAINT `journal_entries_ibfk_3` FOREIGN KEY (`fiscal_year_id`) REFERENCES `fiscal_years` (`id`),
  ADD CONSTRAINT `journal_entries_ibfk_4` FOREIGN KEY (`scenario_id`) REFERENCES `scenarios` (`id`);

--
-- Constraints for table `journal_lines`
--
ALTER TABLE `journal_lines`
  ADD CONSTRAINT `journal_lines_ibfk_1` FOREIGN KEY (`journal_entry_id`) REFERENCES `journal_entries` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `journal_lines_ibfk_2` FOREIGN KEY (`account_id`) REFERENCES `chart_of_accounts` (`id`),
  ADD CONSTRAINT `journal_lines_ibfk_3` FOREIGN KEY (`cost_centre_id`) REFERENCES `cost_centres` (`id`);

--
-- Constraints for table `leave_applications`
--
ALTER TABLE `leave_applications`
  ADD CONSTRAINT `leave_applications_ibfk_1` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`),
  ADD CONSTRAINT `leave_applications_ibfk_2` FOREIGN KEY (`employee_id`) REFERENCES `employees` (`id`),
  ADD CONSTRAINT `leave_applications_ibfk_3` FOREIGN KEY (`leave_type_id`) REFERENCES `leave_types` (`id`);

--
-- Constraints for table `leave_types`
--
ALTER TABLE `leave_types`
  ADD CONSTRAINT `leave_types_ibfk_1` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`);

--
-- Constraints for table `parties`
--
ALTER TABLE `parties`
  ADD CONSTRAINT `parties_ibfk_1` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`),
  ADD CONSTRAINT `parties_ibfk_2` FOREIGN KEY (`branch_id`) REFERENCES `branches` (`id`),
  ADD CONSTRAINT `parties_ibfk_3` FOREIGN KEY (`account_id`) REFERENCES `chart_of_accounts` (`id`),
  ADD CONSTRAINT `parties_ibfk_4` FOREIGN KEY (`currency_id`) REFERENCES `currencies` (`id`);

--
-- Constraints for table `party_addresses`
--
ALTER TABLE `party_addresses`
  ADD CONSTRAINT `party_addresses_ibfk_1` FOREIGN KEY (`party_id`) REFERENCES `parties` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `party_contacts`
--
ALTER TABLE `party_contacts`
  ADD CONSTRAINT `party_contacts_ibfk_1` FOREIGN KEY (`party_id`) REFERENCES `parties` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `payroll_component_details`
--
ALTER TABLE `payroll_component_details`
  ADD CONSTRAINT `payroll_component_details_ibfk_1` FOREIGN KEY (`payroll_detail_id`) REFERENCES `payroll_details` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `payroll_component_details_ibfk_2` FOREIGN KEY (`component_id`) REFERENCES `salary_components` (`id`);

--
-- Constraints for table `payroll_details`
--
ALTER TABLE `payroll_details`
  ADD CONSTRAINT `payroll_details_ibfk_1` FOREIGN KEY (`payroll_run_id`) REFERENCES `payroll_runs` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `payroll_details_ibfk_2` FOREIGN KEY (`employee_id`) REFERENCES `employees` (`id`);

--
-- Constraints for table `payroll_runs`
--
ALTER TABLE `payroll_runs`
  ADD CONSTRAINT `payroll_runs_ibfk_1` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`),
  ADD CONSTRAINT `payroll_runs_ibfk_2` FOREIGN KEY (`journal_entry_id`) REFERENCES `journal_entries` (`id`);

--
-- Constraints for table `price_lists`
--
ALTER TABLE `price_lists`
  ADD CONSTRAINT `price_lists_ibfk_1` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`),
  ADD CONSTRAINT `price_lists_ibfk_2` FOREIGN KEY (`currency_id`) REFERENCES `currencies` (`id`);

--
-- Constraints for table `price_list_items`
--
ALTER TABLE `price_list_items`
  ADD CONSTRAINT `price_list_items_ibfk_1` FOREIGN KEY (`price_list_id`) REFERENCES `price_lists` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `salary_components`
--
ALTER TABLE `salary_components`
  ADD CONSTRAINT `salary_components_ibfk_1` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`),
  ADD CONSTRAINT `salary_components_ibfk_2` FOREIGN KEY (`account_id`) REFERENCES `chart_of_accounts` (`id`);

--
-- Constraints for table `salary_structures`
--
ALTER TABLE `salary_structures`
  ADD CONSTRAINT `salary_structures_ibfk_1` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`);

--
-- Constraints for table `salary_structure_components`
--
ALTER TABLE `salary_structure_components`
  ADD CONSTRAINT `salary_structure_components_ibfk_1` FOREIGN KEY (`salary_structure_id`) REFERENCES `salary_structures` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `salary_structure_components_ibfk_2` FOREIGN KEY (`component_id`) REFERENCES `salary_components` (`id`);

--
-- Constraints for table `scenarios`
--
ALTER TABLE `scenarios`
  ADD CONSTRAINT `scenarios_ibfk_1` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`);

--
-- Constraints for table `statutory_configs`
--
ALTER TABLE `statutory_configs`
  ADD CONSTRAINT `statutory_configs_ibfk_1` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`);

--
-- Constraints for table `stock_adjustment_items`
--
ALTER TABLE `stock_adjustment_items`
  ADD CONSTRAINT `stock_adjustment_items_ibfk_1` FOREIGN KEY (`adjustment_id`) REFERENCES `stock_adjustments` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `stock_adjustment_items_ibfk_2` FOREIGN KEY (`item_id`) REFERENCES `items` (`id`);

--
-- Constraints for table `stock_balance`
--
ALTER TABLE `stock_balance`
  ADD CONSTRAINT `stock_balance_ibfk_1` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`),
  ADD CONSTRAINT `stock_balance_ibfk_2` FOREIGN KEY (`item_id`) REFERENCES `items` (`id`),
  ADD CONSTRAINT `stock_balance_ibfk_3` FOREIGN KEY (`warehouse_id`) REFERENCES `warehouses` (`id`),
  ADD CONSTRAINT `stock_balance_ibfk_4` FOREIGN KEY (`batch_id`) REFERENCES `item_batches` (`id`);

--
-- Constraints for table `stock_ledger`
--
ALTER TABLE `stock_ledger`
  ADD CONSTRAINT `stock_ledger_ibfk_1` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`),
  ADD CONSTRAINT `stock_ledger_ibfk_2` FOREIGN KEY (`item_id`) REFERENCES `items` (`id`),
  ADD CONSTRAINT `stock_ledger_ibfk_3` FOREIGN KEY (`warehouse_id`) REFERENCES `warehouses` (`id`);

--
-- Constraints for table `stock_transfers`
--
ALTER TABLE `stock_transfers`
  ADD CONSTRAINT `stock_transfers_ibfk_1` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`),
  ADD CONSTRAINT `stock_transfers_ibfk_2` FOREIGN KEY (`from_warehouse_id`) REFERENCES `warehouses` (`id`),
  ADD CONSTRAINT `stock_transfers_ibfk_3` FOREIGN KEY (`to_warehouse_id`) REFERENCES `warehouses` (`id`);

--
-- Constraints for table `stock_transfer_items`
--
ALTER TABLE `stock_transfer_items`
  ADD CONSTRAINT `stock_transfer_items_ibfk_1` FOREIGN KEY (`transfer_id`) REFERENCES `stock_transfers` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `stock_transfer_items_ibfk_2` FOREIGN KEY (`item_id`) REFERENCES `items` (`id`);

--
-- Constraints for table `tax_categories`
--
ALTER TABLE `tax_categories`
  ADD CONSTRAINT `tax_categories_ibfk_1` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`);

--
-- Constraints for table `tax_rates`
--
ALTER TABLE `tax_rates`
  ADD CONSTRAINT `tax_rates_ibfk_1` FOREIGN KEY (`tax_category_id`) REFERENCES `tax_categories` (`id`),
  ADD CONSTRAINT `tax_rates_ibfk_2` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`),
  ADD CONSTRAINT `tax_rates_ibfk_3` FOREIGN KEY (`account_id`) REFERENCES `chart_of_accounts` (`id`);

--
-- Constraints for table `tds_slabs`
--
ALTER TABLE `tds_slabs`
  ADD CONSTRAINT `tds_slabs_ibfk_1` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`);

--
-- Constraints for table `units`
--
ALTER TABLE `units`
  ADD CONSTRAINT `units_ibfk_1` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`),
  ADD CONSTRAINT `units_ibfk_2` FOREIGN KEY (`base_unit_id`) REFERENCES `units` (`id`);

--
-- Constraints for table `users`
--
ALTER TABLE `users`
  ADD CONSTRAINT `users_ibfk_1` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`),
  ADD CONSTRAINT `users_ibfk_2` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`),
  ADD CONSTRAINT `users_ibfk_3` FOREIGN KEY (`branch_id`) REFERENCES `branches` (`id`);

--
-- Constraints for table `voucher_sequences`
--
ALTER TABLE `voucher_sequences`
  ADD CONSTRAINT `voucher_sequences_ibfk_1` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`);

--
-- Constraints for table `warehouses`
--
ALTER TABLE `warehouses`
  ADD CONSTRAINT `warehouses_ibfk_1` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`),
  ADD CONSTRAINT `warehouses_ibfk_2` FOREIGN KEY (`branch_id`) REFERENCES `branches` (`id`);

--
-- Constraints for table `whatsapp_log`
--
ALTER TABLE `whatsapp_log`
  ADD CONSTRAINT `whatsapp_log_ibfk_1` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`);

--
-- Constraints for table `work_orders`
--
ALTER TABLE `work_orders`
  ADD CONSTRAINT `work_orders_ibfk_1` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`),
  ADD CONSTRAINT `work_orders_ibfk_2` FOREIGN KEY (`branch_id`) REFERENCES `branches` (`id`),
  ADD CONSTRAINT `work_orders_ibfk_3` FOREIGN KEY (`bom_id`) REFERENCES `bom_headers` (`id`),
  ADD CONSTRAINT `work_orders_ibfk_4` FOREIGN KEY (`warehouse_id`) REFERENCES `warehouses` (`id`);
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
