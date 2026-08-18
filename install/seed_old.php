<?php
/**
 * install/seed.php
 *
 * Run this ONCE in the browser:
 *   http://localhost/accounting/install/seed.php
 *
 * Creates:
 *  - Demo company
 *  - Base currency (BDT)
 *  - Fiscal year 2024-25
 *  - Admin user  →  admin@example.com / Admin@123
 *  - Default chart of accounts groups
 */

require_once dirname(__DIR__) . '/config/config.php';

// Safety: block after first run (delete this file after setup)
if (file_exists(__DIR__ . '/installed.lock')) {
    die('<h2 style="font-family:sans-serif;color:red">
         Already installed. Delete <code>install/installed.lock</code> to re-run.</h2>');
}

$errors = [];
$done   = [];

try {
    $pdo = Database::getInstance();
    $pdo->beginTransaction();

    /* ── 1. Company ─────────────────────────────────────────── */
    $pdo->prepare(
        'INSERT IGNORE INTO companies
         (id, name, legal_name, address, phone, email,
          fiscal_year_start, fiscal_year_end, date_format,
          enable_gst, enable_inventory, created_at)
         VALUES (1,?,?,?,?,?,?,?,?,?,?,NOW())'
    )->execute([
        'Demo Company Ltd.',
        'Demo Company Limited',
        'Dhaka, Bangladesh',
        '+880-2-12345678',
        'admin@example.com',
        date('Y') . '-01-01',
        date('Y') . '-12-31',
        'd-m-Y',
        0,
        1,
    ]);
    $done[] = '✅ Company created.';

    /* ── 2. Currency ────────────────────────────────────────── */
    $pdo->prepare(
        'INSERT IGNORE INTO currencies
         (company_id, code, name, symbol, symbol_position,
          decimal_places, thousands_sep, decimal_sep, is_base, is_active)
         VALUES (1,?,?,?,?,?,?,?,1,1)'
    )->execute(['BDT','Bangladeshi Taka','৳','before',2,',','.',]);
    $curId = (int)$pdo->lastInsertId() ?: 1;

    // Link currency to company
    $pdo->prepare('UPDATE companies SET currency_id = ? WHERE id = 1')
        ->execute([$curId]);
    $done[] = '✅ Currency (BDT) created.';

    /* ── 3. Fiscal Year ─────────────────────────────────────── */
    $pdo->prepare(
        'INSERT IGNORE INTO fiscal_years
         (company_id, name, start_date, end_date, is_active, is_closed)
         VALUES (1,?,?,?,1,0)'
    )->execute([
        'FY ' . date('Y') . '-' . (date('Y')+1),
        date('Y') . '-01-01',
        date('Y') . '-12-31',
    ]);
    $fyId = (int)$pdo->lastInsertId() ?: 1;
    $done[] = '✅ Fiscal Year created.';

    /* ── 4. Branch (Head Office) ────────────────────────────── */
    $pdo->prepare(
        'INSERT IGNORE INTO branches
         (company_id, name, code, is_head, is_active)
         VALUES (1,?,?,1,1)'
    )->execute(['Head Office','HO']);
    $branchId = (int)$pdo->lastInsertId() ?: 1;
    $done[] = '✅ Head Office branch created.';

    /* ── 5. Roles ───────────────────────────────────────────── */
    $pdo->prepare(
        'INSERT IGNORE INTO roles (id, name, permissions) VALUES (1,?,?)'
    )->execute(['superadmin', json_encode(['*'])]);

    $pdo->prepare(
        'INSERT IGNORE INTO roles (id, name, permissions) VALUES (2,?,?)'
    )->execute(['admin', json_encode(['company.*','accounts.*','journal.*','reports.*','inventory.*'])]);

    $pdo->prepare(
        'INSERT IGNORE INTO roles (id, name, permissions) VALUES (3,?,?)'
    )->execute(['accountant', json_encode(['journal.*','reports.*'])]);

    $pdo->prepare(
        'INSERT IGNORE INTO roles (id, name, permissions) VALUES (4,?,?)'
    )->execute(['auditor', json_encode(['reports.view'])]);
    $done[] = '✅ Roles created.';

    /* ── 6. Admin User ──────────────────────────────────────── */
    $passwordHash = password_hash('Admin@123', PASSWORD_BCRYPT);
    $pdo->prepare(
        'INSERT IGNORE INTO users
         (name, email, password_hash, role_id, company_id, branch_id, is_active)
         VALUES (?,?,?,1,1,?,1)'
    )->execute(['Administrator', 'admin@example.com', $passwordHash, $branchId]);
    $done[] = '✅ Admin user created → admin@example.com / Admin@123';

    /* ── 7. Chart of Accounts — Default Groups ──────────────── */
    $coa = [
        // [parent_id, type_id, code, name, is_group, is_bank, is_cash, ob_type, sort]
        // TYPE IDs from account_types: 1=Asset,2=Liability,3=Equity,4=Income,5=COGS,6=Expense,7=Bank,8=Cash

        // ASSETS (group)
        [null, 1, '1000', 'Assets',                    1, 0, 0, 'debit',  10],
        [null, 1, '1100', 'Current Assets',            1, 0, 0, 'debit',  11],
        [null, 8, '1110', 'Cash in Hand',              0, 0, 1, 'debit',  12],
        [null, 7, '1120', 'Bank Accounts',             1, 0, 0, 'debit',  13],
        [null, 7, '1121', 'Current Account - Default', 0, 1, 0, 'debit',  14],
        [null, 1, '1130', 'Accounts Receivable',       0, 0, 0, 'debit',  15],
        [null, 1, '1140', 'Inventory / Stock',         0, 0, 0, 'debit',  16],
        [null, 1, '1150', 'Prepaid Expenses',          0, 0, 0, 'debit',  17],
        [null, 1, '1200', 'Fixed Assets',              1, 0, 0, 'debit',  20],
        [null, 1, '1210', 'Land & Building',           0, 0, 0, 'debit',  21],
        [null, 1, '1220', 'Furniture & Fixtures',      0, 0, 0, 'debit',  22],
        [null, 1, '1230', 'Plant & Machinery',         0, 0, 0, 'debit',  23],
        [null, 1, '1240', 'Computer & Equipment',      0, 0, 0, 'debit',  24],
        [null, 1, '1250', 'Acc. Depreciation',         0, 0, 0, 'credit', 25],

        // LIABILITIES
        [null, 2, '2000', 'Liabilities',               1, 0, 0, 'credit', 30],
        [null, 2, '2100', 'Current Liabilities',       1, 0, 0, 'credit', 31],
        [null, 2, '2110', 'Accounts Payable',          0, 0, 0, 'credit', 32],
        [null, 2, '2120', 'GST Payable',               0, 0, 0, 'credit', 33],
        [null, 2, '2121', 'CGST Payable',              0, 0, 0, 'credit', 34],
        [null, 2, '2122', 'SGST Payable',              0, 0, 0, 'credit', 35],
        [null, 2, '2123', 'IGST Payable',              0, 0, 0, 'credit', 36],
        [null, 2, '2130', 'TDS Payable',               0, 0, 0, 'credit', 37],
        [null, 2, '2140', 'Salary Payable',            0, 0, 0, 'credit', 38],
        [null, 2, '2150', 'Short Term Loans',          0, 0, 0, 'credit', 39],
        [null, 2, '2200', 'Long Term Liabilities',     1, 0, 0, 'credit', 40],
        [null, 2, '2210', 'Long Term Loans',           0, 0, 0, 'credit', 41],

        // EQUITY
        [null, 3, '3000', 'Equity / Capital',          1, 0, 0, 'credit', 50],
        [null, 3, '3100', 'Share Capital',             0, 0, 0, 'credit', 51],
        [null, 3, '3200', 'Retained Earnings',         0, 0, 0, 'credit', 52],
        [null, 3, '3300', 'Drawings',                  0, 0, 0, 'debit',  53],
        [null, 3, '3400', 'Reserves & Surplus',        0, 0, 0, 'credit', 54],

        // INCOME
        [null, 4, '4000', 'Income',                    1, 0, 0, 'credit', 60],
        [null, 4, '4100', 'Sales Revenue',             0, 0, 0, 'credit', 61],
        [null, 4, '4200', 'Other Income',              0, 0, 0, 'credit', 62],
        [null, 4, '4300', 'Interest Income',           0, 0, 0, 'credit', 63],

        // COGS
        [null, 5, '5000', 'Cost of Goods Sold',        1, 0, 0, 'debit',  70],
        [null, 5, '5100', 'Purchases',                 0, 0, 0, 'debit',  71],
        [null, 5, '5200', 'Purchase Returns',          0, 0, 0, 'credit', 72],
        [null, 5, '5300', 'Direct Labour',             0, 0, 0, 'debit',  73],
        [null, 5, '5400', 'Manufacturing Expenses',    0, 0, 0, 'debit',  74],

        // EXPENSES
        [null, 6, '6000', 'Expenses',                  1, 0, 0, 'debit',  80],
        [null, 6, '6100', 'Salaries & Wages',          0, 0, 0, 'debit',  81],
        [null, 6, '6200', 'Rent',                      0, 0, 0, 'debit',  82],
        [null, 6, '6300', 'Electricity & Utilities',   0, 0, 0, 'debit',  83],
        [null, 6, '6400', 'Office Supplies',           0, 0, 0, 'debit',  84],
        [null, 6, '6500', 'Advertisement',             0, 0, 0, 'debit',  85],
        [null, 6, '6600', 'Travel & Conveyance',       0, 0, 0, 'debit',  86],
        [null, 6, '6700', 'Bank Charges',              0, 0, 0, 'debit',  87],
        [null, 6, '6800', 'Depreciation',              0, 0, 0, 'debit',  88],
        [null, 6, '6900', 'Miscellaneous Expenses',    0, 0, 0, 'debit',  89],
        [null, 1, '1160', 'Input GST (ITC)',           1, 0, 0, 'debit',  18],
        [null, 1, '1161', 'CGST Input',                0, 0, 0, 'debit',  19],
        [null, 1, '1162', 'SGST Input',                0, 0, 0, 'debit',  20],
        [null, 1, '1163', 'IGST Input',                0, 0, 0, 'debit',  21],
    ];

    $coaStmt = $pdo->prepare(
        'INSERT IGNORE INTO chart_of_accounts
         (company_id, parent_id, account_type_id, code, name, is_group,
          is_bank, is_cash, ob_type, sort_order, level, is_active)
         VALUES (1,?,?,?,?,?,?,?,?,?,1,1)'
    );

    foreach ($coa as $row) {
        $coaStmt->execute([
            $row[0],  // parent_id (all NULL here; set manually after if needed)
            $row[1],  // account_type_id
            $row[2],  // code
            $row[3],  // name
            $row[4],  // is_group
            $row[5],  // is_bank
            $row[6],  // is_cash
            $row[7],  // ob_type
            $row[8],  // sort_order
        ]);
    }
    $done[] = '✅ Default Chart of Accounts created (' . count($coa) . ' accounts).';

    /* ── 8. Default Voucher Sequences ───────────────────────── */
    $seqs = [
        ['JV', 'JV-', 5],
        ['PV', 'PV-', 5],
        ['RV', 'RV-', 5],
        ['BPV','BPV-',5],
        ['BRV','BRV-',5],
        ['CV', 'CV-', 5],
        ['OR', 'OR-', 5],
    ];
    $seqStmt = $pdo->prepare(
        'INSERT IGNORE INTO voucher_sequences
         (company_id, branch_id, voucher_type, prefix, last_number, pad_length)
         VALUES (1,?,?,?,0,?)'
    );
    foreach ($seqs as [$type, $prefix, $pad]) {
        $seqStmt->execute([$branchId, $type, $prefix, $pad]);
    }
    $done[] = '✅ Voucher sequences created.';

    $pdo->commit();

    // Write lock file
    file_put_contents(__DIR__ . '/installed.lock', date('Y-m-d H:i:s'));

} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
    $errors[] = '❌ ERROR: ' . $e->getMessage();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Install — <?= APP_NAME ?></title>
<link rel="stylesheet"
      href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
</head>
<body class="bg-light">
<div class="container py-5" style="max-width:640px">
    <div class="card shadow-sm">
        <div class="card-header bg-dark text-white">
            <h5 class="mb-0"><i class="bi bi-gear me-2"></i><?= APP_NAME ?> — Installation</h5>
        </div>
        <div class="card-body">
            <?php foreach ($done as $msg): ?>
            <p class="mb-1"><?= $msg ?></p>
            <?php endforeach; ?>
            <?php foreach ($errors as $e): ?>
            <p class="text-danger mb-1"><?= $e ?></p>
            <?php endforeach; ?>

            <?php if (empty($errors)): ?>
            <hr>
            <div class="alert alert-success">
                <strong>✅ Installation complete!</strong><br>
                Login at:
                <a href="<?= BASE_URL ?>login.php"><?= BASE_URL ?>login.php</a><br>
                Email: <code>admin@example.com</code><br>
                Password: <code>Admin@123</code>
            </div>
            <div class="alert alert-warning">
                ⚠️ <strong>Delete or restrict access to <code>/install/</code></strong>
                after setup for security.
            </div>
            <a href="<?= BASE_URL ?>login.php" class="btn btn-primary">
                Go to Login →
            </a>
            <?php else: ?>
            <div class="alert alert-danger mt-3">
                Fix the errors above and refresh this page.
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>
</body>
</html>
