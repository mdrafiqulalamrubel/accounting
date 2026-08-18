<?php
/**
 * install/seed.php
 *
 * Run this ONCE in the browser:
 *   http://localhost/accounting_system/install/seed.php
 */

require_once dirname(__DIR__) . '/config/config.php';

// Safety: block after first run
if (file_exists(__DIR__ . '/installed.lock')) {
    die('<h2 style="font-family:sans-serif;color:red">
         Already installed. Delete <code>install/installed.lock</code> to re-run.</h2>');
}

$errors = [];
$done   = [];

try {
    $pdo = Database::getInstance();
    
    // Start transaction
    $pdo->beginTransaction();
    
    /* ── 1. Create Company if not exists ── */
    $stmt = $pdo->prepare('SELECT id FROM companies WHERE id = 1');
    $stmt->execute();
    $companyExists = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$companyExists) {
        $stmt = $pdo->prepare(
            'INSERT INTO companies (id, name, legal_name, address, phone, email, created_at)
             VALUES (1, ?, ?, ?, ?, ?, NOW())'
        );
        $stmt->execute([
            'Demo Company Ltd.',
            'Demo Company Limited',
            'Dhaka, Bangladesh',
            '+880-2-12345678',
            'admin@example.com'
        ]);
        $done[] = '✅ Company created.';
    } else {
        $done[] = '✅ Company already exists.';
    }

    /* ── 2. Create Currency (BDT) ── */
    $stmt = $pdo->prepare('SELECT id FROM currencies WHERE company_id = 1 AND code = "BDT"');
    $stmt->execute();
    $curExists = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$curExists) {
        $stmt = $pdo->prepare(
            'INSERT INTO currencies (company_id, code, name, symbol, symbol_position, decimal_places, thousands_sep, decimal_sep, is_base, is_active, created_at)
             VALUES (1, ?, ?, ?, ?, ?, ?, ?, 1, 1, NOW())'
        );
        $stmt->execute(['BDT', 'Bangladeshi Taka', '৳', 'before', 2, ',', '.']);
        $curId = (int)$pdo->lastInsertId();
        
        // Link currency to company
        $stmt = $pdo->prepare('UPDATE companies SET currency_id = ? WHERE id = 1');
        $stmt->execute([$curId]);
        $done[] = '✅ Currency (BDT) created.';
    } else {
        $done[] = '✅ Currency already exists.';
    }

    /* ── 3. Create Fiscal Year ── */
    $stmt = $pdo->prepare('SELECT id FROM fiscal_years WHERE company_id = 1 AND is_active = 1');
    $stmt->execute();
    $fyExists = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$fyExists) {
        $stmt = $pdo->prepare(
            'INSERT INTO fiscal_years (company_id, name, start_date, end_date, is_active, is_closed, created_at)
             VALUES (1, ?, ?, ?, 1, 0, NOW())'
        );
        $stmt->execute([
            'FY 2024-25',
            '2024-04-01',
            '2025-03-31'
        ]);
        $done[] = '✅ Fiscal Year created.';
    } else {
        $done[] = '✅ Fiscal Year already exists.';
    }

    /* ── 4. Create Branch (Head Office) ── */
    $stmt = $pdo->prepare('SELECT id FROM branches WHERE company_id = 1 AND code = "HO"');
    $stmt->execute();
    $branchExists = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$branchExists) {
        $stmt = $pdo->prepare(
            'INSERT INTO branches (company_id, name, code, is_head, is_active, created_at)
             VALUES (1, ?, ?, 1, 1, NOW())'
        );
        $stmt->execute(['Head Office', 'HO']);
        $branchId = (int)$pdo->lastInsertId();
        $done[] = '✅ Head Office branch created.';
    } else {
        $branchId = $branchExists['id'];
        $done[] = '✅ Branch already exists.';
    }

    /* ── 5. Create Roles ── */
    $roles = [
        [1, 'superadmin', '["*"]'],
        [2, 'admin', '["company.*","accounts.*","journal.*","reports.*"]'],
        [3, 'accountant', '["journal.*","reports.*"]'],
        [4, 'auditor', '["reports.view"]']
    ];
    
    foreach ($roles as $role) {
        $stmt = $pdo->prepare('INSERT IGNORE INTO roles (id, name, permissions) VALUES (?, ?, ?)');
        $stmt->execute([$role[0], $role[1], $role[2]]);
    }
    $done[] = '✅ Roles created.';

    /* ── 6. Create Admin User (password: Admin@123) ── */
    $stmt = $pdo->prepare('SELECT id FROM users WHERE email = "admin@example.com"');
    $stmt->execute();
    $userExists = $stmt->fetch(PDO::FETCH_ASSOC);
    
    // Password hash for 'Admin@123'
    $passwordHash = '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi';
    
    if (!$userExists) {
        $stmt = $pdo->prepare(
            'INSERT INTO users (name, email, password_hash, role_id, company_id, branch_id, is_active, created_at)
             VALUES (?, ?, ?, 1, ?, ?, 1, NOW())'
        );
        $stmt->execute(['Administrator', 'admin@example.com', $passwordHash, 1, $branchId]);
        $done[] = '✅ Admin user created → admin@example.com / Admin@123';
    } else {
        // Update existing user
        $stmt = $pdo->prepare(
            'UPDATE users SET password_hash = ?, role_id = 1, company_id = 1, branch_id = ?, is_active = 1 WHERE email = "admin@example.com"'
        );
        $stmt->execute([$passwordHash, $branchId]);
        $done[] = '✅ Admin user updated → admin@example.com / Admin@123';
    }

    /* ── 7. Create Account Types if missing ── */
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
    
    foreach ($accountTypes as $type) {
        $stmt = $pdo->prepare('INSERT IGNORE INTO account_types (id, name, code, normal_balance, affects_bs, affects_pl, affects_trading, sort_order) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
        $stmt->execute($type);
    }
    $done[] = '✅ Account Types created.';

    /* ── 8. Create Basic Chart of Accounts ── */
    $coa = [
        [null, 1, '1000', 'Assets', 1, 0, 0, 'debit', 10],
        [null, 8, '1010', 'Cash in Hand', 0, 0, 1, 'debit', 11],
        [null, 7, '1020', 'Bank Account', 0, 1, 0, 'debit', 12],
        [null, 1, '1030', 'Accounts Receivable', 0, 0, 0, 'debit', 13],
        [null, 1, '1040', 'Inventory', 0, 0, 0, 'debit', 14],
        [null, 2, '2000', 'Liabilities', 1, 0, 0, 'credit', 20],
        [null, 2, '2010', 'Accounts Payable', 0, 0, 0, 'credit', 21],
        [null, 3, '3000', 'Equity', 1, 0, 0, 'credit', 30],
        [null, 3, '3010', 'Owner\'s Capital', 0, 0, 0, 'credit', 31],
        [null, 4, '4000', 'Income', 1, 0, 0, 'credit', 40],
        [null, 4, '4010', 'Sales Revenue', 0, 0, 0, 'credit', 41],
        [null, 6, '5000', 'Expenses', 1, 0, 0, 'debit', 50],
        [null, 6, '5010', 'Salary Expense', 0, 0, 0, 'debit', 51],
        [null, 6, '5020', 'Rent Expense', 0, 0, 0, 'debit', 52],
        [null, 6, '5030', 'Utilities Expense', 0, 0, 0, 'debit', 53],
        [null, 5, '6000', 'Cost of Goods Sold', 1, 0, 0, 'debit', 60],
        [null, 5, '6010', 'Purchases', 0, 0, 0, 'debit', 61],
    ];

    $coaStmt = $pdo->prepare(
        'INSERT IGNORE INTO chart_of_accounts (company_id, parent_id, account_type_id, code, name, is_group, is_bank, is_cash, ob_type, sort_order, is_active)
         VALUES (1, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)'
    );

    $coaCount = 0;
    foreach ($coa as $row) {
        $result = $coaStmt->execute([
            $row[0], $row[1], $row[2], $row[3], $row[4], 
            $row[5], $row[6], $row[7], $row[8]
        ]);
        if ($result) $coaCount++;
    }
    $done[] = "✅ Chart of Accounts created ($coaCount accounts).";

    /* ── 9. Create Voucher Sequences ── */
    $seqs = [
        ['JV', 'JV-', 5],
        ['PV', 'PV-', 5],
        ['RV', 'RV-', 5],
        ['BPV', 'BPV-', 5],
        ['BRV', 'BRV-', 5],
        ['CV', 'CV-', 5],
        ['OR', 'OR-', 5],
    ];
    
    $seqStmt = $pdo->prepare(
        'INSERT IGNORE INTO voucher_sequences (company_id, branch_id, voucher_type, prefix, last_number, pad_length)
         VALUES (1, ?, ?, ?, 0, ?)'
    );
    
    foreach ($seqs as $seq) {
        $seqStmt->execute([$branchId, $seq[0], $seq[1], $seq[2]]);
    }
    $done[] = '✅ Voucher sequences created.';

    // Commit transaction
    $pdo->commit();

    // Write lock file
    file_put_contents(__DIR__ . '/installed.lock', date('Y-m-d H:i:s'));

} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $errors[] = '❌ ERROR: ' . $e->getMessage();
    $errors[] = 'Stack trace: ' . $e->getTraceAsString();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Install — <?= APP_NAME ?></title>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
</head>
<body class="bg-light">
<div class="container py-5" style="max-width:640px">
    <div class="card shadow-sm">
        <div class="card-header bg-dark text-white">
            <h5 class="mb-0"><?= APP_NAME ?> — Installation</h5>
        </div>
        <div class="card-body">
            <?php if (!empty($done)): ?>
                <?php foreach ($done as $msg): ?>
                <p class="mb-1 text-success"><?= htmlspecialchars($msg) ?></p>
                <?php endforeach; ?>
            <?php endif; ?>
            
            <?php if (!empty($errors)): ?>
                <?php foreach ($errors as $e): ?>
                <p class="text-danger mb-1"><?= htmlspecialchars($e) ?></p>
                <?php endforeach; ?>
            <?php endif; ?>

            <?php if (empty($errors)): ?>
            <hr>
            <div class="alert alert-success">
                <strong>✅ Installation complete!</strong><br><br>
                <strong>Login Credentials:</strong><br>
                URL: <a href="<?= BASE_URL ?>login.php"><?= BASE_URL ?>login.php</a><br>
                Email: <code>admin@example.com</code><br>
                Password: <code>Admin@123</code>
            </div>
            <div class="alert alert-warning">
                ⚠️ <strong>For security, delete the <code>/install/</code> folder</strong> after setup.
            </div>
            <a href="<?= BASE_URL ?>login.php" class="btn btn-primary">
                Go to Login →
            </a>
            <?php else: ?>
            <div class="alert alert-danger mt-3">
                <strong>Errors encountered:</strong><br>
                <?php foreach ($errors as $e): ?>
                    <?= htmlspecialchars($e) ?><br>
                <?php endforeach; ?>
                <br>Please fix and refresh this page.
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>
</body>
</html>