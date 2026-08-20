<?php
/**
 * install/fix_balance_sheet.php
 * ─────────────────────────────────────────────────────────────────────────────
 * ONE-TIME FIX: Replaces all broken sample journal data for company_id = 1
 * and produces a properly balanced Balance Sheet where:
 *      Assets  =  Liabilities  +  Equity
 *
 * HOW TO RUN:
 *   http://yourdomain.com/accounting/install/fix_balance_sheet.php
 *
 * WHAT IT DOES:
 *   1. Deletes all existing journal_entries / journal_lines for company 1
 *   2. Inserts a clean, double-entry balanced opening balance (2026-01-01)
 *   3. Inserts realistic monthly transactions (Jan – Aug 2026)
 *   4. Verifies the final debit = credit check
 *   5. Prints a balance sheet summary
 *
 * DELETE THIS FILE after running it on your server!
 * ─────────────────────────────────────────────────────────────────────────────
 */

require_once dirname(__DIR__) . '/config/config.php';

$pdo = Database::getInstance();
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$companyId = 1; // ← Change if needed
$log = [];
$fyCache = [];

function logMsg(string $msg, bool $ok = true): void {
    global $log;
    $log[] = ['ok' => $ok, 'msg' => $msg];
}

/**
 * Insert a balanced journal entry.
 * $lines = [ [account_code, dr_amount, cr_amount], ... ]
 */
function insertJE(PDO $pdo, int $cid, string $date, string $narration, array $lines): int
{
    global $fyCache;

    $resolved = [];
    foreach ($lines as [$code, $dr, $cr]) {
        $stmt = $pdo->prepare('SELECT id FROM chart_of_accounts WHERE code=? AND company_id=? LIMIT 1');
        $stmt->execute([$code, $cid]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) throw new RuntimeException("Account code '$code' not found for company $cid");
        $resolved[] = [(int)$row['id'], (float)$dr, (float)$cr];
    }

    $totalDr = array_sum(array_column($resolved, 1));
    $totalCr = array_sum(array_column($resolved, 2));
    if (abs($totalDr - $totalCr) > 0.01) {
        throw new RuntimeException("JE '$narration' on $date UNBALANCED: Dr=$totalDr Cr=$totalCr");
    }

    // Auto-detect fiscal year for this entry date (cached per company)
    if (!isset($fyCache[$cid])) {
        $fyStmt = $pdo->prepare(
            'SELECT id, start_date, end_date FROM fiscal_years WHERE company_id=? ORDER BY is_active DESC, start_date DESC'
        );
        $fyStmt->execute([$cid]);
        $fyCache[$cid] = $fyStmt->fetchAll(PDO::FETCH_ASSOC);
    }
    $fyId = null;
    foreach ($fyCache[$cid] as $fy) {
        if ($date >= $fy['start_date'] && $date <= $fy['end_date']) {
            $fyId = (int)$fy['id'];
            break;
        }
    }
    // Fallback: use first available fiscal year
    if (!$fyId && !empty($fyCache[$cid])) {
        $fyId = (int)$fyCache[$cid][0]['id'];
    }
    if (!$fyId) throw new RuntimeException("No fiscal year found for company $cid. Please create one first.");

    // Generate a guaranteed-unique voucher number using microseconds
    static $vSeq = 0;
    $vSeq++;
    $voucherNo = 'JV-' . str_replace('-', '', $date) . '-' . str_pad($vSeq, 4, '0', STR_PAD_LEFT) . '-' . substr(microtime(true)*1000, -3);
    // Truncate to 30 chars (column limit)
    $voucherNo = substr($voucherNo, 0, 30);

    $pdo->prepare(
        'INSERT INTO journal_entries
         (company_id, fiscal_year_id, voucher_no, voucher_type, entry_date,
          narration, status, total_debit, total_credit, created_at)
         VALUES (?, ?, ?, "JV", ?, ?, "posted", ?, ?, NOW())'
    )->execute([$cid, $fyId, $voucherNo, $date, $narration, $totalDr, $totalCr]);
    $jeId = (int)$pdo->lastInsertId();

    foreach ($resolved as $i => [$accId, $dr, $cr]) {
        $pdo->prepare(
            'INSERT INTO journal_lines
             (journal_entry_id, account_id, dr_amount, cr_amount, narration)
             VALUES (?, ?, ?, ?, ?)'
        )->execute([$jeId, $accId, $dr, $cr, $narration]);
    }
    return $jeId;
}

$errors = [];
$balance = null;
$bsRows  = [];
$totalAssets = $totalLiab = $totalEquity = $totalIncome = $totalExpense = 0;

try {
    $pdo->beginTransaction();

    // ── 1. WIPE old journal data for this company ────────────────────────────
    $pdo->prepare(
        'DELETE jl FROM journal_lines jl
         JOIN journal_entries je ON je.id = jl.journal_entry_id
         WHERE je.company_id = ?'
    )->execute([$companyId]);
    $pdo->prepare('DELETE FROM journal_entries WHERE company_id = ?')->execute([$companyId]);
    logMsg("Deleted old journal entries for company $companyId");

    // ── 1b. ENSURE a fiscal year covering 2026 exists ────────────────────────
    $fy2026 = $pdo->prepare(
        'SELECT id FROM fiscal_years WHERE company_id=? AND start_date<=? AND end_date>=? LIMIT 1'
    );
    $fy2026->execute([$companyId, '2026-01-01', '2026-08-31']);
    if (!$fy2026->fetch()) {
        // Insert FY 2026 (Jan – Dec calendar year)
        $pdo->prepare(
            'INSERT INTO fiscal_years (company_id, name, start_date, end_date, is_active)
             VALUES (?, "FY 2026", "2026-01-01", "2026-12-31", 1)
             ON DUPLICATE KEY UPDATE id=id'
        )->execute([$companyId]);
        // Reset fiscal year cache so insertJE picks up the new FY
        global $fyCache;
        $fyCache = [];
        logMsg('Fiscal Year 2026 (Jan–Dec) created for company ' . $companyId);
    } else {
        logMsg('Fiscal Year covering 2026 already exists ✓');
    }
    //
    //  ASSETS (Debit):
    //    1010 Main Cash            150,000
    //    1011 Petty Cash            50,000
    //    1021 Standard Chartered   300,000
    //    1022 Dutch Bangla Bank    200,000
    //    1031 Accounts Receivable  120,000
    //    1040 Stock Inventory      180,000
    //    1050 Office Equipment     250,000
    //    1060 Advances to Suppliers 80,000
    //    1110 Land & Building      500,000
    //    1120 Furniture & Fixtures  80,000
    //    1140 Computers & IT        90,000
    //                           ---------
    //  TOTAL ASSETS:            2,000,000
    //
    //  LIABILITIES + EQUITY (Credit):
    //    2011 Sundry Creditors     150,000
    //    2060 Short-Term Loans     250,000
    //    2110 Long-Term Loans      600,000
    //    3010 Shareholder Capital 1,000,000
    //                           ---------
    //  TOTAL L+E:               2,000,000
    // ─────────────────────────────────────────────────────────────────────────
    $j = insertJE($pdo, $companyId, '2026-01-01', 'Opening Balance 2026', [
        ['1010', 150000, 0],
        ['1011',  50000, 0],
        ['1021', 300000, 0],
        ['1022', 200000, 0],
        ['1031', 120000, 0],
        ['1040', 180000, 0],
        ['1050', 250000, 0],
        ['1060',  80000, 0],
        ['1110', 500000, 0],
        ['1120',  80000, 0],
        ['1140',  90000, 0],
        ['2011',      0, 150000],
        ['2060',      0, 250000],
        ['2110',      0, 600000],
        ['3010',      0, 1000000],
    ]);
    logMsg("JE#$j Opening Balance (2,000,000 Dr = 2,000,000 Cr)");

    // ── JAN 2026 ─────────────────────────────────────────────────────────────
    $j = insertJE($pdo, $companyId, '2026-01-10', 'Software Sales - January 2026', [
        ['1021', 200000, 0],
        ['4010',      0, 200000],
    ]); logMsg("JE#$j Jan Sales 200,000");

    $j = insertJE($pdo, $companyId, '2026-01-12', 'Purchase of Goods from Supplier - Jan', [
        ['5020', 120000, 0],
        ['2011',      0, 120000],
    ]); logMsg("JE#$j Jan Purchase 120,000");

    $j = insertJE($pdo, $companyId, '2026-01-15', 'Office Rent - January 2026', [
        ['6211', 30000, 0],
        ['1021',     0, 30000],
    ]);
    $j = insertJE($pdo, $companyId, '2026-01-31', 'Salaries - January 2026', [
        ['6110', 85000, 0],
        ['1021',     0, 85000],
    ]); logMsg("JE#$j Jan Salaries 85,000");

    $j = insertJE($pdo, $companyId, '2026-01-31', 'Utilities - January 2026', [
        ['6212', 12000, 0],
        ['1010',     0, 12000],
    ]);

    // ── FEB 2026 ─────────────────────────────────────────────────────────────
    $j = insertJE($pdo, $companyId, '2026-02-05', 'IT Consulting Income - February', [
        ['1022', 80000, 0],
        ['4020',     0, 80000],
    ]); logMsg("JE#$j Feb Consulting 80,000");

    $j = insertJE($pdo, $companyId, '2026-02-08', 'Payment to Suppliers - February', [
        ['2011', 100000, 0],
        ['1022',      0, 100000],
    ]);
    $j = insertJE($pdo, $companyId, '2026-02-28', 'Rent & Salaries - February 2026', [
        ['6211',  30000, 0],
        ['6110',  85000, 0],
        ['1021',      0, 115000],
    ]);

    // ── MAR 2026 ─────────────────────────────────────────────────────────────
    $j = insertJE($pdo, $companyId, '2026-03-10', 'Software Sales - March 2026', [
        ['1031', 150000, 0],
        ['4010',      0, 150000],
    ]); logMsg("JE#$j Mar Sales 150,000 (credit sale)");

    $j = insertJE($pdo, $companyId, '2026-03-15', 'Computer Purchase - March 2026', [
        ['1140', 60000, 0],
        ['1021',     0, 60000],
    ]);
    $j = insertJE($pdo, $companyId, '2026-03-31', 'Rent & Salaries - March 2026', [
        ['6211',  30000, 0],
        ['6110',  85000, 0],
        ['1021',      0, 115000],
    ]);
    $j = insertJE($pdo, $companyId, '2026-03-31', 'Depreciation - March 2026', [
        ['6830', 2083, 0],
        ['6840', 1000, 0],
        ['1172',    0, 2083],
        ['1173',    0, 1000],
    ]); logMsg("JE#$j Mar Depreciation");

    // ── APR 2026 ─────────────────────────────────────────────────────────────
    $j = insertJE($pdo, $companyId, '2026-04-05', 'Collection from Debtors - April', [
        ['1021', 120000, 0],
        ['1031',      0, 120000],
    ]); logMsg("JE#$j Apr Collection from debtors");

    $j = insertJE($pdo, $companyId, '2026-04-12', 'Consulting Revenue - April', [
        ['1022', 95000, 0],
        ['4020',     0, 95000],
    ]);
    $j = insertJE($pdo, $companyId, '2026-04-20', 'Loan Repayment - April', [
        ['2060', 50000, 0],
        ['1021',     0, 50000],
    ]); logMsg("JE#$j Apr Short-term loan repayment 50,000");

    $j = insertJE($pdo, $companyId, '2026-04-30', 'Rent & Salaries - April 2026', [
        ['6211',  30000, 0],
        ['6110',  85000, 0],
        ['1021',      0, 115000],
    ]);
    $j = insertJE($pdo, $companyId, '2026-04-30', 'Depreciation - April 2026', [
        ['6830', 2083, 0],
        ['6840', 1000, 0],
        ['1172',    0, 2083],
        ['1173',    0, 1000],
    ]);

    // ── MAY 2026 ─────────────────────────────────────────────────────────────
    $j = insertJE($pdo, $companyId, '2026-05-08', 'Software Sales - May 2026', [
        ['1031', 180000, 0],
        ['4010',      0, 180000],
    ]); logMsg("JE#$j May Sales 180,000");

    $j = insertJE($pdo, $companyId, '2026-05-15', 'Purchase of Stock - May', [
        ['5020', 90000, 0],
        ['2011',     0, 90000],
    ]);
    $j = insertJE($pdo, $companyId, '2026-05-31', 'Rent & Salaries - May 2026', [
        ['6211',  30000, 0],
        ['6110',  85000, 0],
        ['1021',      0, 115000],
    ]);
    $j = insertJE($pdo, $companyId, '2026-05-31', 'Depreciation - May 2026', [
        ['6830', 2083, 0],
        ['6840', 1000, 0],
        ['1172',    0, 2083],
        ['1173',    0, 1000],
    ]);

    // ── JUN 2026 ─────────────────────────────────────────────────────────────
    $j = insertJE($pdo, $companyId, '2026-06-05', 'Collection from Debtors - June', [
        ['1021', 150000, 0],
        ['1031',      0, 150000],
    ]); logMsg("JE#$j Jun Collection from debtors");

    $j = insertJE($pdo, $companyId, '2026-06-12', 'IT Consulting Revenue - June', [
        ['1022', 110000, 0],
        ['4020',      0, 110000],
    ]);
    $j = insertJE($pdo, $companyId, '2026-06-20', 'Pay Suppliers - June', [
        ['2011', 80000, 0],
        ['1021',     0, 80000],
    ]);
    $j = insertJE($pdo, $companyId, '2026-06-30', 'Rent & Salaries - June 2026', [
        ['6211',  30000, 0],
        ['6110',  85000, 0],
        ['1021',      0, 115000],
    ]);
    $j = insertJE($pdo, $companyId, '2026-06-30', 'Depreciation - June 2026', [
        ['6830', 2083, 0],
        ['6840', 1000, 0],
        ['1172',    0, 2083],
        ['1173',    0, 1000],
    ]);
    $j = insertJE($pdo, $companyId, '2026-06-30', 'Q1 Dividend Payment', [
        ['3070', 50000, 0],
        ['1021',     0, 50000],
    ]); logMsg("JE#$j Jun Dividend 50,000");

    // ── JUL 2026 ─────────────────────────────────────────────────────────────
    $j = insertJE($pdo, $companyId, '2026-07-10', 'Software Sales - July 2026', [
        ['1031', 200000, 0],
        ['4010',      0, 200000],
    ]); logMsg("JE#$j Jul Sales 200,000");

    $j = insertJE($pdo, $companyId, '2026-07-15', 'Purchase of Stock - July', [
        ['5020', 75000, 0],
        ['2011',     0, 75000],
    ]);
    $j = insertJE($pdo, $companyId, '2026-07-20', 'Commission Received - July', [
        ['1022', 25000, 0],
        ['4040',     0, 25000],
    ]);
    $j = insertJE($pdo, $companyId, '2026-07-31', 'Rent & Salaries - July 2026', [
        ['6211',  30000, 0],
        ['6110',  85000, 0],
        ['1021',      0, 115000],
    ]);
    $j = insertJE($pdo, $companyId, '2026-07-31', 'Depreciation - July 2026', [
        ['6830', 2083, 0],
        ['6840', 1000, 0],
        ['1172',    0, 2083],
        ['1173',    0, 1000],
    ]);

    // ── AUG 2026 ─────────────────────────────────────────────────────────────
    $j = insertJE($pdo, $companyId, '2026-08-05', 'Collection from Debtors - August', [
        ['1021', 200000, 0],
        ['1031',      0, 200000],
    ]); logMsg("JE#$j Aug Collection from debtors");

    $j = insertJE($pdo, $companyId, '2026-08-10', 'IT Consulting Revenue - August', [
        ['1022', 120000, 0],
        ['4020',      0, 120000],
    ]);
    $j = insertJE($pdo, $companyId, '2026-08-15', 'Office Supplies & Stationery - Aug', [
        ['6240', 15000, 0],
        ['1010',     0, 15000],
    ]);
    $j = insertJE($pdo, $companyId, '2026-08-18', 'Travel & Conveyance - Aug', [
        ['6410', 8000, 0],
        ['1010',    0, 8000],
    ]);
    $j = insertJE($pdo, $companyId, '2026-08-31', 'Rent & Salaries - August 2026', [
        ['6211',  30000, 0],
        ['6110',  85000, 0],
        ['1021',      0, 115000],
    ]);
    $j = insertJE($pdo, $companyId, '2026-08-31', 'Depreciation - August 2026', [
        ['6830', 2083, 0],
        ['6840', 1000, 0],
        ['1172',    0, 2083],
        ['1173',    0, 1000],
    ]);
    $j = insertJE($pdo, $companyId, '2026-08-31', 'Interest on Long-Term Loan (Jan-Aug)', [
        ['6520', 48000, 0],
        ['1021',     0, 48000],
    ]); logMsg("JE#$j Interest Expense 48,000 (8 months × 6,000)");

    $pdo->commit();
    logMsg("✅ All journal entries committed successfully");

    // ── VERIFICATION ──────────────────────────────────────────────────────────
    $chk = $pdo->prepare(
        'SELECT ROUND(SUM(dr_amount),2) AS total_dr,
                ROUND(SUM(cr_amount),2) AS total_cr,
                ROUND(SUM(dr_amount)-SUM(cr_amount),2) AS diff
         FROM journal_lines jl
         JOIN journal_entries je ON je.id = jl.journal_entry_id
         WHERE je.company_id=? AND je.status="posted"'
    );
    $chk->execute([$companyId]);
    $balance = $chk->fetch(PDO::FETCH_ASSOC);

    $bsQ = $pdo->prepare(
        'SELECT at.code,
                ROUND(COALESCE(SUM(jl.dr_amount),0) - COALESCE(SUM(jl.cr_amount),0),2) AS net_dr
         FROM chart_of_accounts c
         JOIN account_types at ON at.id = c.account_type_id
         LEFT JOIN journal_lines jl ON jl.account_id = c.id
         LEFT JOIN journal_entries je ON je.id = jl.journal_entry_id
              AND je.company_id = c.company_id AND je.status = "posted"
         WHERE c.company_id=? AND c.is_active=1 AND c.is_group=0
         GROUP BY at.code'
    );
    $bsQ->execute([$companyId]);
    $bsRows = $bsQ->fetchAll(PDO::FETCH_ASSOC);

    foreach ($bsRows as $row) {
        $net = (float)$row['net_dr'];
        switch ($row['code']) {
            case 'ASSET': case 'BANK': case 'CASH': $totalAssets  += $net;  break;
            case 'LIABILITY':                         $totalLiab    += -$net; break;
            case 'EQUITY':                            $totalEquity  += -$net; break;
            case 'INCOME':                            $totalIncome  += -$net; break;
            case 'COGS': case 'EXPENSE':              $totalExpense +=  $net; break;
        }
    }

} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    $errors[] = $e->getMessage();
    logMsg("ROLLBACK: " . $e->getMessage(), false);
}

$netProfit      = $totalIncome - $totalExpense;
$totalLiabEquity = $totalLiab + $totalEquity + $netProfit;
$isBalanced      = abs($totalAssets - $totalLiabEquity) < 1;
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Balance Sheet Fix Result</title>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
<style>
  body { font-family:'Segoe UI',sans-serif; background:#F1F5F9; padding:24px; }
  .log-ok  { background:#D1FAE5; color:#065F46; padding:3px 8px; border-radius:4px; font-family:monospace; font-size:13px; }
  .log-err { background:#FEE2E2; color:#991B1B; padding:3px 8px; border-radius:4px; font-family:monospace; font-size:13px; }
  .bs-card { background:linear-gradient(135deg,#1D4ED8,#3B82F6); color:#fff; border-radius:12px; padding:24px; }
</style>
</head>
<body>
<div class="container" style="max-width:900px">

  <h2 class="fw-bold text-primary mb-1">🔧 Balance Sheet Fix Script</h2>
  <p class="text-muted mb-4">Company ID: <strong><?= $companyId ?></strong> &nbsp;|&nbsp; <?= date('d M Y H:i:s') ?></p>

  <?php if (!empty($errors)): ?>
  <div class="alert alert-danger">
    <strong>❌ Error:</strong>
    <ul class="mb-0 mt-1"><?php foreach ($errors as $e): ?><li><?= htmlspecialchars($e) ?></li><?php endforeach; ?></ul>
  </div>
  <?php endif; ?>

  <div class="card mb-4">
    <div class="card-header fw-semibold">📋 Execution Log</div>
    <div class="card-body py-2">
      <?php foreach ($log as $l): ?>
      <div class="mb-1 <?= $l['ok'] ? 'log-ok' : 'log-err' ?>"><?= htmlspecialchars($l['msg']) ?></div>
      <?php endforeach; ?>
    </div>
  </div>

  <?php if ($balance): ?>
  <div class="row g-3 mb-4">
    <div class="col-md-4">
      <div class="card text-center py-3">
        <div class="small text-muted">Total Debits</div>
        <div class="fs-5 fw-bold text-success"><?= number_format($balance['total_dr'],2) ?></div>
      </div>
    </div>
    <div class="col-md-4">
      <div class="card text-center py-3">
        <div class="small text-muted">Total Credits</div>
        <div class="fs-5 fw-bold text-primary"><?= number_format($balance['total_cr'],2) ?></div>
      </div>
    </div>
    <div class="col-md-4">
      <div class="card text-center py-3">
        <div class="small text-muted">Journal Difference</div>
        <div class="fs-5 fw-bold <?= abs($balance['diff']) < 0.01 ? 'text-success' : 'text-danger' ?>">
          <?= abs($balance['diff']) < 0.01 ? '✓ 0.00 (Balanced)' : number_format(abs($balance['diff']),2) . ' ✗' ?>
        </div>
      </div>
    </div>
  </div>

  <div class="bs-card mb-4">
    <h5 class="fw-bold mb-3">📊 Balance Sheet Summary (as of <?= date('d M Y') ?>)</h5>
    <div class="row g-3">
      <div class="col-md-6">
        <div class="small opacity-75 fw-semibold mb-1">ASSETS</div>
        <?php foreach ($bsRows as $r): if (in_array($r['code'],['ASSET','BANK','CASH'])): ?>
        <div class="d-flex justify-content-between">
          <span><?= $r['code'] ?></span>
          <span><?= number_format((float)$r['net_dr'],2) ?></span>
        </div>
        <?php endif; endforeach; ?>
        <div class="d-flex justify-content-between border-top pt-2 mt-2 fw-bold">
          <span>TOTAL ASSETS</span><span><?= number_format($totalAssets,2) ?></span>
        </div>
      </div>
      <div class="col-md-6">
        <div class="small opacity-75 fw-semibold mb-1">LIABILITIES + EQUITY</div>
        <div class="d-flex justify-content-between"><span>Liabilities</span><span><?= number_format($totalLiab,2) ?></span></div>
        <div class="d-flex justify-content-between"><span>Equity</span><span><?= number_format($totalEquity,2) ?></span></div>
        <div class="d-flex justify-content-between"><span>Net Profit (YTD)</span><span><?= number_format($netProfit,2) ?></span></div>
        <div class="d-flex justify-content-between border-top pt-2 mt-2 fw-bold">
          <span>TOTAL L + E</span><span><?= number_format($totalLiabEquity,2) ?></span>
        </div>
      </div>
    </div>
    <div class="text-center mt-4 fs-5 fw-bold p-3" style="background:rgba(255,255,255,.15);border-radius:8px">
      <?= $isBalanced
        ? '✅ BALANCED! Assets (' . number_format($totalAssets,2) . ') = L+E (' . number_format($totalLiabEquity,2) . ')'
        : '❌ Still unbalanced by: ' . number_format(abs($totalAssets - $totalLiabEquity),2) ?>
    </div>
  </div>

  <div class="card mb-4">
    <div class="card-header fw-semibold">📈 P&amp;L Summary (Jan – Aug 2026)</div>
    <div class="card-body">
      <div class="row text-center g-3">
        <div class="col-4">
          <div class="small text-muted">Total Revenue</div>
          <div class="fs-5 fw-bold text-success"><?= number_format($totalIncome,2) ?></div>
        </div>
        <div class="col-4">
          <div class="small text-muted">Total Expenses</div>
          <div class="fs-5 fw-bold text-danger"><?= number_format($totalExpense,2) ?></div>
        </div>
        <div class="col-4">
          <div class="small text-muted">Net Profit</div>
          <div class="fs-5 fw-bold <?= $netProfit >= 0 ? 'text-success' : 'text-danger' ?>"><?= number_format($netProfit,2) ?></div>
        </div>
      </div>
    </div>
  </div>
  <?php endif; ?>

  <div class="alert alert-warning">
    <strong>⚠️ Security:</strong> Delete or rename <code>fix_balance_sheet.php</code> after running it on your server.
  </div>
  <div class="d-flex gap-2">
    <a href="../modules/reports/balance_sheet.php" class="btn btn-primary">📊 View Balance Sheet</a>
    <a href="../modules/reports/pnl.php" class="btn btn-outline-success">📈 View P&amp;L</a>
    <a href="../modules/reports/trial_balance.php" class="btn btn-outline-secondary">⚖️ Trial Balance</a>
  </div>
</div>
</body>
</html>
