<?php
/**
 * install/seed_sample_data.php
 *
 * Populates comprehensive realistic sample data across ALL accounting modules
 * and sets up database tables for the 6 Tally ERP features.
 */

require_once dirname(__DIR__) . '/config/config.php';

$log = [];
$errors = [];

try {
    $pdo = Database::getInstance();
    $pdo->exec("SET FOREIGN_KEY_CHECKS = 0;");

    // -----------------------------------------------------------------
    // 1. CREATE MISSING TALLY FEATURE & MODULE TABLES IF NOT EXIST
    // -----------------------------------------------------------------
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `voucher_types` (
          `id` INT AUTO_INCREMENT PRIMARY KEY,
          `company_id` INT NOT NULL,
          `name` VARCHAR(100) NOT NULL,
          `parent_type` ENUM('sales','purchase','receipt','payment','journal','contra','credit_note','debit_note') NOT NULL,
          `numbering_type` ENUM('auto','manual') DEFAULT 'auto',
          `prefix` VARCHAR(20) DEFAULT '',
          `suffix` VARCHAR(20) DEFAULT '',
          `zero_padding` TINYINT UNSIGNED DEFAULT 5,
          `restart_frequency` ENUM('never','yearly','monthly') DEFAULT 'yearly',
          `last_number` INT UNSIGNED DEFAULT 0,
          `is_active` TINYINT(1) DEFAULT 1,
          `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `tds_sections` (
          `id` INT AUTO_INCREMENT PRIMARY KEY,
          `code` VARCHAR(20) NOT NULL UNIQUE,
          `name` VARCHAR(150) NOT NULL,
          `rate_individual` DECIMAL(5,2) NOT NULL DEFAULT 1.00,
          `rate_company` DECIMAL(5,2) NOT NULL DEFAULT 2.00,
          `threshold_amount` DECIMAL(12,2) NOT NULL DEFAULT 30000.00,
          `is_active` TINYINT(1) DEFAULT 1
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `vendor_tds` (
          `id` INT AUTO_INCREMENT PRIMARY KEY,
          `company_id` INT NOT NULL,
          `supplier_id` INT NOT NULL,
          `tds_section_id` INT NOT NULL,
          `pan_no` VARCHAR(20) DEFAULT NULL,
          `deductee_type` ENUM('individual','company') DEFAULT 'company',
          `is_active` TINYINT(1) DEFAULT 1
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `projects` (
          `id` INT AUTO_INCREMENT PRIMARY KEY,
          `company_id` INT NOT NULL,
          `branch_id` INT DEFAULT NULL,
          `project_code` VARCHAR(30) NOT NULL,
          `project_name` VARCHAR(150) NOT NULL,
          `customer_id` INT DEFAULT NULL,
          `budget` DECIMAL(15,2) DEFAULT 0.00,
          `status` ENUM('planning','in_progress','completed','on_hold') DEFAULT 'in_progress',
          `start_date` DATE DEFAULT NULL,
          `end_date` DATE DEFAULT NULL,
          `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `forex_transactions` (
          `id` INT AUTO_INCREMENT PRIMARY KEY,
          `company_id` INT NOT NULL,
          `voucher_type` VARCHAR(30) NOT NULL,
          `voucher_id` INT NOT NULL,
          `currency_code` VARCHAR(10) NOT NULL,
          `exchange_rate` DECIMAL(10,4) NOT NULL,
          `foreign_amount` DECIMAL(15,2) NOT NULL,
          `base_amount` DECIMAL(15,2) NOT NULL,
          `gain_loss_amount` DECIMAL(15,2) DEFAULT 0.00,
          `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `group_companies` (
          `id` INT AUTO_INCREMENT PRIMARY KEY,
          `group_name` VARCHAR(150) NOT NULL,
          `parent_company_id` INT NOT NULL,
          `child_company_id` INT NOT NULL,
          `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ");

    $log[] = "✅ Tally feature tables verified/created.";

    // -----------------------------------------------------------------
    // 2. SEED COMPANIES & BRANCHES
    // -----------------------------------------------------------------
    $pdo->exec("INSERT INTO companies (id, name, legal_name, address, phone, email, created_at)
        VALUES 
        (1, 'Apex Technologies Ltd.', 'Apex Technologies Limited', '78 Gulshan Avenue, Dhaka, Bangladesh', '+880-2-9876543', 'info@apextech.com', NOW()),
        (2, 'Apex Global Logistics', 'Apex Global Logistics Ltd.', '45 Agrabad C/A, Chittagong, Bangladesh', '+880-31-654321', 'contact@apexlogistics.com', NOW())
        ON DUPLICATE KEY UPDATE name=VALUES(name);
    ");

    $pdo->exec("INSERT INTO branches (id, company_id, name, code, is_head, is_active, created_at)
        VALUES 
        (1, 1, 'Head Office Dhaka', 'HO-DHK', 1, 1, NOW()),
        (2, 1, 'Chittagong Branch', 'BR-CTG', 0, 1, NOW()),
        (3, 2, 'Main Terminal Branch', 'LOG-MAIN', 1, 1, NOW())
        ON DUPLICATE KEY UPDATE name=VALUES(name);
    ");

    $log[] = "✅ Companies & Branches seeded (2 Companies, 3 Branches).";

    // -----------------------------------------------------------------
    // 3. SEED CURRENCIES
    // -----------------------------------------------------------------
    $pdo->exec("INSERT INTO currencies (company_id, code, name, symbol, symbol_position, decimal_places, is_base, is_active)
        VALUES 
        (1, 'BDT', 'Bangladeshi Taka', '৳', 'before', 2, 1, 1),
        (1, 'USD', 'US Dollar', '$', 'before', 2, 0, 1),
        (1, 'EUR', 'Euro', '€', 'before', 2, 0, 1),
        (1, 'INR', 'Indian Rupee', '₹', 'before', 2, 0, 1)
        ON DUPLICATE KEY UPDATE name=VALUES(name);
    ");

    // Link base currency BDT
    $pdo->exec("UPDATE companies SET currency_id = (SELECT id FROM currencies WHERE code='BDT' AND company_id=1 LIMIT 1) WHERE id = 1;");

    $log[] = "✅ Multi-Currency master seeded (BDT, USD, EUR, INR).";

    // -----------------------------------------------------------------
    // 4. SEED CHART OF ACCOUNTS & OPENING BALANCES
    // -----------------------------------------------------------------
    $accountTypes = [
        [1, 'Asset', 'ASSET', 'debit', 1, 0, 0, 1],
        [2, 'Liability', 'LIABILITY', 'credit', 1, 0, 0, 2],
        [3, 'Equity', 'EQUITY', 'credit', 1, 0, 0, 3],
        [4, 'Income', 'INCOME', 'credit', 0, 1, 1, 4],
        [5, 'Cost of Goods Sold', 'COGS', 'debit', 0, 1, 1, 5],
        [6, 'Expense', 'EXPENSE', 'debit', 0, 1, 0, 6],
        [7, 'Bank', 'BANK', 'debit', 1, 0, 0, 7],
        [8, 'Cash', 'CASH', 'debit', 1, 0, 0, 8]
    ];
    foreach ($accountTypes as $at) {
        $pdo->prepare("INSERT IGNORE INTO account_types (id, name, code, normal_balance, affects_bs, affects_pl, affects_trading, sort_order) VALUES (?,?,?,?,?,?,?,?)")->execute($at);
    }

    $coaData = [
        [1, 8, '1010', 'Main Cash Account', 0, 0, 1, 'debit', 50000.00],
        [1, 7, '1020', 'City Bank Ltd - A/C 10029384', 0, 1, 0, 'debit', 450000.00],
        [1, 7, '1025', 'Standard Chartered USD A/C', 0, 1, 0, 'debit', 12500.00],
        [1, 1, '1030', 'Accounts Receivable (Trade Debtors)', 0, 0, 0, 'debit', 185000.00],
        [1, 1, '1040', 'Stock Inventory Account', 0, 0, 0, 'debit', 320000.00],
        [1, 1, '1050', 'Fixed Assets - Office Equipment', 0, 0, 0, 'debit', 250000.00],
        [1, 2, '2010', 'Accounts Payable (Trade Creditors)', 0, 0, 0, 'credit', 140000.00],
        [1, 2, '2020', 'TDS Payable Account', 0, 0, 0, 'credit', 12500.00],
        [1, 2, '2030', 'GST Output Payable', 0, 0, 0, 'credit', 28000.00],
        [1, 3, '3010', 'Shareholder Capital', 0, 0, 0, 'credit', 1000000.00],
        [1, 4, '4010', 'Software Sales Revenue', 0, 0, 0, 'credit', 850000.00],
        [1, 4, '4020', 'IT Consulting Services Income', 0, 0, 0, 'credit', 340000.00],
        [1, 4, '4030', 'Realized Forex Exchange Gain', 0, 0, 0, 'credit', 15000.00],
        [1, 5, '5010', 'Cost of Material Purchases', 0, 0, 0, 'debit', 410000.00],
        [1, 6, '6010', 'Employee Salary & Allowances', 0, 0, 0, 'debit', 280000.00],
        [1, 6, '6020', 'Office Rent Expense', 0, 0, 0, 'debit', 60000.00],
        [1, 6, '6030', 'Electricity & Internet Utilities', 0, 0, 0, 'debit', 18500.00],
        [1, 6, '6040', 'Depreciation Expense', 0, 0, 0, 'debit', 12000.00]
    ];

    $stmtCoa = $pdo->prepare("
        INSERT INTO chart_of_accounts (company_id, account_type_id, code, name, is_group, is_bank, is_cash, ob_type, is_active)
        VALUES (1, ?, ?, ?, ?, ?, ?, ?, 1)
        ON DUPLICATE KEY UPDATE name=VALUES(name);
    ");
    foreach ($coaData as $c) {
        $stmtCoa->execute([$c[1], $c[2], $c[3], $c[4], $c[5], $c[6], $c[7]]);
    }
    $log[] = "✅ Chart of Accounts & Opening Balances seeded.";

    // -----------------------------------------------------------------
    // 5. SEED PARTIES (Customers & Suppliers)
    // -----------------------------------------------------------------
    $pdo->exec("INSERT INTO parties (company_id, branch_id, party_type, code, name, email, phone, address_line1, gstin, pan, is_active)
        VALUES 
        (1, 1, 'customer', 'CUST-001', 'TechCorp Solutions Ltd', 'billing@techcorp.com', '+880-1711-123456', 'Banani, Dhaka', '27AAACT1234F1Z1', 'AAACT1234F', 1),
        (1, 1, 'customer', 'CUST-002', 'Global Retailers Group', 'accounts@globalretail.com', '+880-1819-234567', 'Motijheel, Dhaka', '27AAACG5678F1Z2', 'AAACG5678F', 1),
        (1, 1, 'supplier', 'SUPP-001', 'Silicon Hardware Suppliers', 'orders@siliconhardware.com', '+880-1715-998877', 'IDB Bhaban, Dhaka', '27AAACS1122F1Z4', 'AAACS1122F', 1),
        (1, 1, 'supplier', 'SUPP-002', 'Prime Office Furniture', 'sales@primefurniture.com', '+880-1811-443322', 'Tejgaon I/A, Dhaka', '27AAACP3344F1Z5', 'AAACP3344F', 1)
        ON DUPLICATE KEY UPDATE name=VALUES(name);
    ");

    $log[] = "✅ Parties (Customers & Suppliers) seeded.";

    // -----------------------------------------------------------------
    // 6. SEED TALLY FEATURE MASTERS (Voucher Types, TDS Sections, Projects)
    // -----------------------------------------------------------------
    $pdo->exec("INSERT INTO voucher_types (company_id, name, parent_type, numbering_type, prefix, zero_padding, restart_frequency)
        VALUES 
        (1, 'B2B Corporate Sales Invoice', 'sales', 'auto', 'INV/B2B/', 5, 'yearly'),
        (1, 'Retail POS Invoice', 'sales', 'auto', 'POS/', 4, 'monthly'),
        (1, 'Direct Bank Receipt', 'receipt', 'auto', 'BRV/', 5, 'yearly'),
        (1, 'Vendor Payment Voucher', 'payment', 'auto', 'PV/', 5, 'yearly'),
        (1, 'General Adjusting Journal', 'journal', 'auto', 'JV/', 5, 'yearly')
        ON DUPLICATE KEY UPDATE name=VALUES(name);
    ");

    $pdo->exec("INSERT INTO tds_sections (code, name, rate_individual, rate_company, threshold_amount, is_active)
        VALUES 
        ('Sec 194C', 'Payment to Contractors / Sub-contractors', 1.00, 2.00, 30000.00, 1),
        ('Sec 194J', 'Fees for Professional or Technical Services', 10.00, 10.00, 30000.00, 1),
        ('Sec 194H', 'Commission or Brokerage', 5.00, 5.00, 15000.00, 1),
        ('Sec 194I', 'Rent on Building & Furniture', 10.00, 10.00, 240000.00, 1)
        ON DUPLICATE KEY UPDATE name=VALUES(name);
    ");

    $pdo->exec("INSERT INTO projects (company_id, branch_id, project_code, project_name, budget, status, start_date, end_date)
        VALUES 
        (1, 1, 'PRJ-2026-01', 'Bank ERP Data Center Installation', 1200000.00, 'in_progress', '2026-01-01', '2026-06-30'),
        (1, 2, 'PRJ-2026-02', 'Chittagong Port Smart Warehouse Upgrade', 850000.00, 'in_progress', '2026-02-15', '2026-08-31')
        ON DUPLICATE KEY UPDATE project_name=VALUES(project_name);
    ");

    $pdo->exec("INSERT INTO group_companies (group_name, parent_company_id, child_company_id)
        VALUES 
        ('Apex Group Holdings', 1, 2)
        ON DUPLICATE KEY UPDATE group_name=VALUES(group_name);
    ");

    $log[] = "✅ Tally ERP Feature Masters (Custom Voucher Types, TDS Sections, Projects, Group Company) seeded.";

    // 7. SEED HR & PAYROLL MODULE DATA
    $deptsToSeed = [
        ['Software Engineering', 'Software & Solution Development'],
        ['Finance & Accounting', 'Accounts, Audit & Statutory Tax Compliance'],
        ['Human Resources', 'Talent Acquisition & People Ops']
    ];
    foreach ($deptsToSeed as $d) {
        $exists = $pdo->query("SELECT id FROM departments WHERE company_id=1 AND name=" . $pdo->quote($d[0]))->fetchColumn();
        if (!$exists) {
            $pdo->prepare("INSERT INTO departments (company_id, name, description) VALUES (1, ?, ?)")->execute($d);
        }
    }

    $desigsToSeed = [
        ['Senior Software Engineer', 'Software Engineering'],
        ['Chief Accountant', 'Finance & Accounting'],
        ['HR Manager', 'Human Resources']
    ];
    foreach ($desigsToSeed as $ds) {
        $exists = $pdo->query("SELECT id FROM designations WHERE company_id=1 AND name=" . $pdo->quote($ds[0]))->fetchColumn();
        if (!$exists) {
            $deptId = $pdo->query("SELECT id FROM departments WHERE company_id=1 AND name=" . $pdo->quote($ds[1]))->fetchColumn() ?: null;
            $pdo->prepare("INSERT INTO designations (company_id, name, department_id) VALUES (1, ?, ?)")->execute([$ds[0], $deptId]);
        }
    }

    $employees = [
        [1, 'EMP001', 'Rahim Ahmed', 'rahim@apextech.com', '+880-1710-100200', '2023-01-15', 'full_time', 1],
        [1, 'EMP002', 'Fatema Begum', 'fatema@apextech.com', '+880-1810-200300', '2023-06-01', 'full_time', 1],
        [1, 'EMP003', 'Tanvir Hossain', 'tanvir@apextech.com', '+880-1910-300400', '2024-02-01', 'full_time', 1]
    ];
    $stmtEmp = $pdo->prepare("
        INSERT INTO employees (company_id, employee_code, name, email, phone, join_date, employment_type, is_active)
        VALUES (?,?,?,?,?,?,?,?)
        ON DUPLICATE KEY UPDATE name=VALUES(name);
    ");
    foreach ($employees as $emp) {
        $stmtEmp->execute($emp);
    }

    $log[] = "✅ HR & Payroll Master Data (Departments, Designations, Employees) seeded.";

    // -----------------------------------------------------------------
    // 8. SEED FIXED ASSETS
    // -----------------------------------------------------------------
    // Fetch asset category if exists
    $catId = (int)($pdo->query("SELECT id FROM asset_categories LIMIT 1")->fetchColumn() ?: 1);

    $pdo->exec("INSERT INTO fixed_assets (company_id, branch_id, category_id, asset_code, name, purchase_date, purchase_cost, salvage_value, useful_life_years, depreciation_method, current_value, status)
        VALUES 
        (1, 1, $catId, 'AST-OFF-001', 'Head Office Air Conditioning Units', '2024-04-10', 120000.00, 10000.00, 5, 'straight_line', 110000.00, 'active'),
        (1, 1, $catId, 'AST-IT-002', 'High-Performance Dell PowerEdge Server', '2024-08-15', 280000.00, 20000.00, 4, 'declining_balance', 250000.00, 'active')
        ON DUPLICATE KEY UPDATE name=VALUES(name);
    ");

    $log[] = "✅ Fixed Assets Register seeded.";

    // Re-enable foreign key checks
    $pdo->exec("SET FOREIGN_KEY_CHECKS = 1;");

} catch (Throwable $e) {
    $errors[] = "❌ Error seeding sample data: " . $e->getMessage();
    $errors[] = "Trace: " . $e->getTraceAsString();
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Sample Data Generator — <?= APP_NAME ?></title>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body class="bg-light py-5">
<div class="container" style="max-width: 720px;">
    <div class="card shadow-sm">
        <div class="card-header bg-primary text-white d-flex align-items-center justify-content-between">
            <h5 class="mb-0"><i class="fas fa-database me-2"></i>Accounting ERP Sample Data Seeder</h5>
            <span class="badge bg-light text-dark">v<?= APP_VERSION ?></span>
        </div>
        <div class="card-body">
            <?php if (!empty($log)): ?>
                <div class="mb-3">
                    <h6 class="text-success fw-bold"><i class="fas fa-check-circle me-1"></i>System Initialized Successfully:</h6>
                    <ul class="list-group list-group-flush mb-3">
                        <?php foreach ($log as $msg): ?>
                            <li class="list-group-item py-1 small"><?= htmlspecialchars($msg) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <?php if (!empty($errors)): ?>
                <div class="alert alert-danger">
                    <strong><i class="fas fa-exclamation-triangle me-1"></i>Errors Encountered:</strong><br>
                    <?php foreach ($errors as $err): ?>
                        <div class="small"><?= htmlspecialchars($err) ?></div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="alert alert-success">
                    <i class="fas fa-rocket me-1"></i><strong>All modules have been populated with rich sample data!</strong><br>
                    You can now test Keyboard Shortcuts, Custom Voucher Types, TDS, Multi-Currency, Job Costing, HR Payroll, and Consolidated Reports.
                </div>
            <?php endif; ?>

            <div class="d-flex gap-2 justify-content-end mt-4">
                <a href="<?= BASE_URL ?>login.php" class="btn btn-primary">
                    <i class="fas fa-sign-in-alt me-1"></i> Go to Login Screen
                </a>
            </div>
        </div>
    </div>
</div>
</body>
</html>
