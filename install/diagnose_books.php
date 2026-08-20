<?php
/**
 * DIAGNOSTIC SCRIPT for Bankbook / Cashbook "Can't handle this request"
 * Run at: https://dacc.free.je/install/diagnose_books.php
 * DELETE THIS FILE after diagnosis is done.
 */
header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html>
<head>
<title>Diagnose: BankBook / CashBook</title>
<style>
body { font-family: monospace; padding: 20px; background: #111; color: #eee; }
h2   { color: #38bdf8; border-bottom: 1px solid #333; padding-bottom: 6px; }
.ok  { color: #4ade80; }
.err { color: #f87171; }
.warn{ color: #fbbf24; }
table { border-collapse: collapse; margin-top: 8px; font-size: 13px; }
th, td { border: 1px solid #444; padding: 4px 10px; text-align: left; }
th { background: #1e293b; color: #94a3b8; }
pre { background: #1e293b; padding: 12px; border-radius: 6px; overflow-x:auto; }
</style>
</head>
<body>

<h2>🔍 BankBook / CashBook Diagnostics</h2>

<?php
function ok(string $msg)   { echo "<div class='ok'>✅ $msg</div>"; }
function err(string $msg)  { echo "<div class='err'>❌ $msg</div>"; }
function warn(string $msg) { echo "<div class='warn'>⚠️  $msg</div>"; }
function show_table(array $rows): void {
    if (empty($rows)) { echo "<div class='warn'>— No rows returned —</div>"; return; }
    echo '<table><thead><tr>';
    foreach (array_keys($rows[0]) as $col) echo '<th>' . htmlspecialchars($col) . '</th>';
    echo '</tr></thead><tbody>';
    foreach ($rows as $r) {
        echo '<tr>';
        foreach ($r as $v) echo '<td>' . htmlspecialchars((string)$v) . '</td>';
        echo '</tr>';
    }
    echo '</tbody></table>';
}

// ── 1. PHP & Server info ─────────────────────────────────────────────────────
echo '<h2>1. PHP / Server</h2>';
echo '<pre>';
echo 'PHP Version  : ' . PHP_VERSION . "\n";
echo 'Server       : ' . ($_SERVER['SERVER_SOFTWARE'] ?? 'unknown') . "\n";
echo 'display_errors: ' . ini_get('display_errors') . "\n";
echo 'error_log    : ' . ini_get('error_log') . "\n";
echo '</pre>';

// ── 2. Config & DB connection ────────────────────────────────────────────────
echo '<h2>2. Config / DB Connection</h2>';
$configPath = __DIR__ . '/../config/config.php';
if (!file_exists($configPath)) {
    err("config/config.php not found at: $configPath");
} else {
    ok("config/config.php found");
    try {
        require_once $configPath;
        ok("config.php loaded without errors");
    } catch (Throwable $e) {
        err("config.php threw: " . $e->getMessage());
    }
}

// ── 3. Test raw PDO connection ───────────────────────────────────────────────
echo '<h2>3. Raw PDO Connection Test</h2>';
try {
    // Try to read DB credentials from config
    $dbHost = defined('DB_HOST') ? DB_HOST : (defined('DB_SERVER') ? DB_SERVER : 'localhost');
    $dbName = defined('DB_NAME') ? DB_NAME : (defined('DB_DATABASE') ? DB_DATABASE : '');
    $dbUser = defined('DB_USER') ? DB_USER : (defined('DB_USERNAME') ? DB_USERNAME : '');
    $dbPass = defined('DB_PASS') ? DB_PASS : (defined('DB_PASSWORD') ? DB_PASSWORD : '');

    echo "<pre>Host: $dbHost | DB: $dbName | User: $dbUser</pre>";

    $pdo = new PDO("mysql:host=$dbHost;dbname=$dbName;charset=utf8mb4", $dbUser, $dbPass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    ]);
    ok("PDO connection successful");

    // MySQL version
    $ver = $pdo->query('SELECT VERSION() AS v')->fetchColumn();
    ok("MySQL Version: $ver");

    $companyId = 1;

    // ── 4. Check chart_of_accounts columns ──────────────────────────────────
    echo '<h2>4. chart_of_accounts — is_bank / is_cash columns</h2>';
    $cols = $pdo->query("SHOW COLUMNS FROM chart_of_accounts LIKE 'is_%'")->fetchAll(PDO::FETCH_ASSOC);
    $colNames = array_column($cols, 'Field');

    if (in_array('is_bank', $colNames)) ok("Column <b>is_bank</b> EXISTS");
    else err("Column <b>is_bank</b> MISSING — bankbook will fail");

    if (in_array('is_cash', $colNames)) ok("Column <b>is_cash</b> EXISTS");
    else err("Column <b>is_cash</b> MISSING — cashbook will fail");

    // ── 5. Bank accounts ─────────────────────────────────────────────────────
    echo '<h2>5. Bank Accounts (is_bank=1)</h2>';
    if (in_array('is_bank', $colNames)) {
        $bankRows = $pdo->prepare(
            'SELECT id, code, name, is_bank, is_active FROM chart_of_accounts
             WHERE company_id=? AND is_bank=1 ORDER BY code'
        );
        $bankRows->execute([$companyId]);
        $banks = $bankRows->fetchAll(PDO::FETCH_ASSOC);
        if (empty($banks)) {
            err("No accounts have is_bank=1 — bankbook will show empty/error");
            // Show all asset accounts
            warn("Showing first 10 accounts to help identify bank accounts:");
            $all = $pdo->prepare('SELECT id,code,name,is_bank,is_cash,is_active FROM chart_of_accounts WHERE company_id=? LIMIT 10');
            $all->execute([$companyId]);
            show_table($all->fetchAll(PDO::FETCH_ASSOC));
        } else {
            ok(count($banks) . " bank account(s) found");
            show_table($banks);
        }
    }

    // ── 6. Cash accounts ─────────────────────────────────────────────────────
    echo '<h2>6. Cash Accounts (is_cash=1)</h2>';
    if (in_array('is_cash', $colNames)) {
        $cashRows = $pdo->prepare(
            'SELECT id, code, name, is_cash, is_active FROM chart_of_accounts
             WHERE company_id=? AND is_cash=1 ORDER BY code'
        );
        $cashRows->execute([$companyId]);
        $cashes = $cashRows->fetchAll(PDO::FETCH_ASSOC);
        if (empty($cashes)) {
            err("No accounts have is_cash=1 — cashbook will show empty/error");
        } else {
            ok(count($cashes) . " cash account(s) found");
            show_table($cashes);
        }
    }

    // ── 7. Test the exact GROUP_CONCAT query ──────────────────────────────────
    echo '<h2>7. GROUP_CONCAT Query Test (the actual bookbook query)</h2>';
    try {
        $testQ = $pdo->query(
            'SELECT
                je.entry_date,
                je.voucher_no,
                jl.dr_amount,
                jl.cr_amount,
                GROUP_CONCAT(DISTINCT opp.name SEPARATOR ", ") AS particulars
             FROM journal_lines jl
             JOIN journal_entries je   ON je.id  = jl.journal_entry_id
             LEFT JOIN journal_lines  opp_jl ON opp_jl.journal_entry_id = je.id AND opp_jl.id <> jl.id
             LEFT JOIN chart_of_accounts opp  ON opp.id = opp_jl.account_id
             WHERE je.company_id = ' . (int)$companyId . '
               AND je.status = "posted"
             GROUP BY jl.id
             ORDER BY je.entry_date ASC
             LIMIT 5'
        );
        $trows = $testQ->fetchAll(PDO::FETCH_ASSOC);
        ok("GROUP_CONCAT query executed successfully (" . count($trows) . " rows returned)");
        if (!empty($trows)) show_table($trows);
        else warn("Query ran fine but returned 0 rows (no posted journal entries?)");
    } catch (Throwable $qe) {
        err("GROUP_CONCAT query FAILED: " . $qe->getMessage());
    }

    // ── 8. journal_entries count ─────────────────────────────────────────────
    echo '<h2>8. Journal Entry Stats</h2>';
    $jeStats = $pdo->prepare(
        'SELECT status, COUNT(*) AS cnt FROM journal_entries WHERE company_id=? GROUP BY status'
    );
    $jeStats->execute([$companyId]);
    $statRows = $jeStats->fetchAll(PDO::FETCH_ASSOC);
    if (empty($statRows)) {
        warn("No journal entries found for company $companyId");
    } else {
        show_table($statRows);
    }

    // ── 9. BankBook.php / CashBook.php file check ────────────────────────────
    echo '<h2>9. Class File Check</h2>';
    $bbPath = __DIR__ . '/../modules/bankbook/BankBook.php';
    $cbPath = __DIR__ . '/../modules/cashbook/CashBook.php';
    if (file_exists($bbPath)) ok("BankBook.php found at: $bbPath");
    else err("BankBook.php NOT FOUND — upload the file!");
    if (file_exists($cbPath)) ok("CashBook.php found at: $cbPath");
    else err("CashBook.php NOT FOUND — upload the file!");

    // Check for -- comments in the files
    foreach ([['BankBook', $bbPath], ['CashBook', $cbPath]] as [$label, $path]) {
        if (file_exists($path)) {
            $content = file_get_contents($path);
            if (strpos($content, '-- ') !== false) {
                err("$label.php still contains SQL inline comments (-- ) — re-upload the fixed version!");
            } else {
                ok("$label.php has no inline SQL comments ✓");
            }
            if (strpos($content, 'ORDER BY opp.name') !== false) {
                err("$label.php still has 'ORDER BY opp.name' inside GROUP_CONCAT — re-upload!");
            } else {
                ok("$label.php GROUP_CONCAT has no ORDER BY ✓");
            }
        }
    }

} catch (Throwable $e) {
    err("DB Connection / Query FAILED: " . $e->getMessage());
    echo '<pre class="err">' . htmlspecialchars($e->getTraceAsString()) . '</pre>';
}

echo '<h2>✅ Diagnostics Complete</h2>';
echo '<p class="warn">⚠️ <strong>Delete this file from your server after reading the results!</strong></p>';
?>
</body>
</html>
