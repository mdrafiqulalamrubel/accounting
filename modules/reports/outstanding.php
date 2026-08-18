<?php
/**
 * modules/reports/outstanding.php
 * Outstanding Receivables & Payables Dashboard
 * Uses the invoices table (party_id, invoice_type, balance_due, status)
 */
require_once '../../config/config.php';
Auth::check();
$companyId = Auth::companyId();
$pageTitle = 'Outstanding Balances';

$view     = $_GET['view'] ?? 'receivables'; // receivables | payables | both
$asAt     = $_GET['as_at'] ?? date('Y-m-d');
$ageDays  = [0, 30, 60, 90]; // aging buckets

// ── Receivables (Sales Invoices with balance_due > 0) ──────────────
$receivables = [];
$totalRec    = 0;
if ($view !== 'payables') {
    try {
        $receivables = Database::fetchAll(
            "SELECT p.id AS party_id, p.name AS party_name, p.mobile, p.email,
                    p.credit_days, p.credit_limit,
                    COUNT(i.id) AS invoice_count,
                    COALESCE(SUM(i.grand_total), 0) AS total_invoiced,
                    COALESCE(SUM(i.paid_amount), 0) AS total_paid,
                    COALESCE(SUM(i.balance_due), 0) AS outstanding,
                    MIN(i.invoice_date) AS oldest_invoice,
                    MAX(i.invoice_date) AS latest_invoice,
                    SUM(CASE WHEN DATEDIFF(?, IFNULL(i.due_date, i.invoice_date)) > 0 THEN i.balance_due ELSE 0 END) AS overdue_amount,
                    MAX(DATEDIFF(?, IFNULL(i.due_date, i.invoice_date))) AS max_overdue_days
             FROM parties p
             JOIN invoices i ON i.party_id = p.id AND i.company_id = p.company_id
             WHERE p.company_id = ?
               AND p.party_type IN ('customer','both')
               AND i.invoice_type = 'sales'
               AND i.status NOT IN ('paid','cancelled')
               AND i.invoice_date <= ?
               AND i.balance_due > 0.01
             GROUP BY p.id
             ORDER BY outstanding DESC",
            [$asAt, $asAt, $companyId, $asAt]
        );
        $totalRec = array_sum(array_column($receivables, 'outstanding'));
    } catch (Exception $e) { $receivables = []; }
}

// ── Payables (Purchase Invoices with balance_due > 0) ──────────────
$payables = [];
$totalPay = 0;
if ($view !== 'receivables') {
    try {
        $payables = Database::fetchAll(
            "SELECT p.id AS party_id, p.name AS party_name, p.mobile, p.email,
                    p.credit_days,
                    COUNT(i.id) AS invoice_count,
                    COALESCE(SUM(i.grand_total), 0) AS total_invoiced,
                    COALESCE(SUM(i.paid_amount), 0) AS total_paid,
                    COALESCE(SUM(i.balance_due), 0) AS outstanding,
                    MIN(i.invoice_date) AS oldest_invoice,
                    MAX(i.invoice_date) AS latest_invoice,
                    SUM(CASE WHEN DATEDIFF(?, IFNULL(i.due_date, i.invoice_date)) > 0 THEN i.balance_due ELSE 0 END) AS overdue_amount,
                    MAX(DATEDIFF(?, IFNULL(i.due_date, i.invoice_date))) AS max_overdue_days
             FROM parties p
             JOIN invoices i ON i.party_id = p.id AND i.company_id = p.company_id
             WHERE p.company_id = ?
               AND p.party_type IN ('supplier','both')
               AND i.invoice_type = 'purchase'
               AND i.status NOT IN ('paid','cancelled')
               AND i.invoice_date <= ?
               AND i.balance_due > 0.01
             GROUP BY p.id
             ORDER BY outstanding DESC",
            [$asAt, $asAt, $companyId, $asAt]
        );
        $totalPay = array_sum(array_column($payables, 'outstanding'));
    } catch (Exception $e) { $payables = []; }
}

// ── Party Ledger (all voucher entries for a party) ─────────────────
$partyId = (int)($_GET['party_id'] ?? 0);
$partyLedger = [];
$partyDetails = null;
if ($partyId) {
    try {
        $partyDetails = Database::fetchOne(
            "SELECT * FROM parties WHERE id=? AND company_id=?",
            [$partyId, $companyId]
        );
        // Journal entries for this party
        $partyLedger = Database::fetchAll(
            "SELECT je.voucher_no, je.voucher_type, je.entry_date, je.narration,
                    je.total_debit, je.total_credit, je.status
             FROM journal_entries je
             WHERE je.party_id = ? AND je.company_id = ? AND je.status = 'posted'
             ORDER BY je.entry_date ASC, je.id ASC",
            [$partyId, $companyId]
        );
    } catch (Exception $e) { $partyLedger = []; }
}

include BASE_PATH . 'templates/header.php';
?>

<div class="page-header">
    <h1><i class="fas fa-balance-scale me-2 text-warning"></i>Outstanding Balances</h1>
    <div class="d-flex gap-2">
        <button onclick="window.print()" class="btn btn-outline-secondary btn-sm no-print"><i class="fas fa-print"></i></button>
    </div>
</div>

<!-- View Tabs -->
<div class="d-flex gap-2 mb-3 no-print">
    <a href="?view=receivables&as_at=<?= $asAt ?>" class="btn btn-sm btn-<?= $view==='receivables'?'success':'outline-success' ?>">
        <i class="fas fa-arrow-down me-1"></i>Receivables (<?= count($receivables) ?>)
    </a>
    <a href="?view=payables&as_at=<?= $asAt ?>" class="btn btn-sm btn-<?= $view==='payables'?'danger':'outline-danger' ?>">
        <i class="fas fa-arrow-up me-1"></i>Payables (<?= count($payables) ?>)
    </a>
    <a href="?view=both&as_at=<?= $asAt ?>" class="btn btn-sm btn-<?= $view==='both'?'primary':'outline-primary' ?>">
        <i class="fas fa-exchange-alt me-1"></i>Both
    </a>
    <form method="get" class="ms-auto d-flex gap-2 align-items-center">
        <input type="hidden" name="view" value="<?= $view ?>">
        <label class="form-label small mb-0">As at:</label>
        <input type="date" name="as_at" class="form-control form-control-sm" value="<?= $asAt ?>" style="width:150px">
        <button class="btn btn-primary btn-sm">Go</button>
    </form>
</div>

<!-- KPI Summary Row -->
<div class="row g-3 mb-4">
    <?php if ($view !== 'payables'): ?>
    <div class="col-md-3">
        <div class="summary-card green">
            <div class="label"><i class="fas fa-arrow-down me-1"></i>Total Receivable</div>
            <div class="value"><?= Currency::format($totalRec, $companyId) ?></div>
            <div class="text-muted small"><?= count($receivables) ?> customers</div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="summary-card red">
            <div class="label">Overdue Receivable</div>
            <?php $overdueRec = array_sum(array_column($receivables, 'overdue_amount')); ?>
            <div class="value"><?= Currency::format($overdueRec, $companyId) ?></div>
            <div class="text-muted small"><?= count(array_filter($receivables, fn($r)=>(float)$r['overdue_amount']>0)) ?> customers overdue</div>
        </div>
    </div>
    <?php endif; ?>
    <?php if ($view !== 'receivables'): ?>
    <div class="col-md-3">
        <div class="summary-card red">
            <div class="label"><i class="fas fa-arrow-up me-1"></i>Total Payable</div>
            <div class="value"><?= Currency::format($totalPay, $companyId) ?></div>
            <div class="text-muted small"><?= count($payables) ?> suppliers</div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="summary-card">
            <div class="label">Net Position</div>
            <?php $net = $totalRec - $totalPay; ?>
            <div class="value text-<?= $net >= 0 ? 'success' : 'danger' ?>"><?= Currency::format(abs($net), $companyId) ?></div>
            <div class="text-muted small"><?= $net >= 0 ? '↑ Net Receivable' : '↓ Net Payable' ?></div>
        </div>
    </div>
    <?php endif; ?>
</div>

<!-- RECEIVABLES TABLE -->
<?php if ($view !== 'payables' && !empty($receivables)): ?>
<div class="card mb-4">
    <div class="card-header bg-success text-white d-flex justify-content-between">
        <strong><i class="fas fa-arrow-down me-1"></i>Receivables — Customers Owing You</strong>
        <span class="badge bg-white text-success fw-bold"><?= Currency::format($totalRec, $companyId) ?></span>
    </div>
    <div class="table-responsive">
        <table class="stmt-table">
            <thead>
                <tr>
                    <th>#</th>
                    <th>Customer</th>
                    <th>Contact</th>
                    <th class="text-center">Invoices</th>
                    <th class="text-end">Invoiced</th>
                    <th class="text-end">Paid</th>
                    <th class="text-end">Outstanding</th>
                    <th class="text-end text-danger">Overdue</th>
                    <th>Oldest Invoice</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($receivables as $i => $row): ?>
                <?php
                    $isOverdue  = (float)$row['overdue_amount'] > 0;
                    $overdueDays = (int)$row['max_overdue_days'];
                ?>
                <tr class="<?= $isOverdue ? 'table-warning' : '' ?>">
                    <td class="text-muted small"><?= $i+1 ?></td>
                    <td>
                        <a href="<?= BASE_URL ?>modules/customers/statement.php?party_id=<?= $row['party_id'] ?>"
                           class="fw-semibold text-decoration-none">
                            <?= htmlspecialchars($row['party_name']) ?>
                        </a>
                        <?php if ($isOverdue): ?>
                        <span class="badge bg-danger ms-1" style="font-size:10px"><?= $overdueDays ?>d overdue</span>
                        <?php endif; ?>
                    </td>
                    <td class="small text-muted">
                        <?= htmlspecialchars($row['mobile'] ?? '') ?>
                        <?php if ($row['email']): ?><br><span style="font-size:10px"><?= htmlspecialchars($row['email']) ?></span><?php endif; ?>
                    </td>
                    <td class="text-center"><?= $row['invoice_count'] ?></td>
                    <td class="text-end"><?= Currency::format((float)$row['total_invoiced'], $companyId) ?></td>
                    <td class="text-end text-success"><?= Currency::format((float)$row['total_paid'], $companyId) ?></td>
                    <td class="text-end fw-bold text-success"><?= Currency::format((float)$row['outstanding'], $companyId) ?></td>
                    <td class="text-end <?= $isOverdue ? 'text-danger fw-bold' : 'text-muted' ?>">
                        <?= $isOverdue ? Currency::format((float)$row['overdue_amount'], $companyId) : '—' ?>
                    </td>
                    <td class="small"><?= $row['oldest_invoice'] ? date('d M Y', strtotime($row['oldest_invoice'])) : '—' ?></td>
                    <td>
                        <a href="<?= BASE_URL ?>modules/customers/statement.php?party_id=<?= $row['party_id'] ?>"
                           class="btn btn-xs btn-outline-info" title="Statement">
                            <i class="fas fa-file-alt"></i>
                        </a>
                        <?php if ($row['mobile']): ?>
                        <a href="https://wa.me/<?= preg_replace('/\D/','',$row['mobile']) ?>?text=<?= urlencode('Dear '.$row['party_name'].', your outstanding balance is '.Currency::format((float)$row['outstanding'], $companyId).'. Please arrange payment. Thank you.') ?>"
                           target="_blank" class="btn btn-xs btn-outline-success" title="WhatsApp Reminder">
                            <i class="fab fa-whatsapp"></i>
                        </a>
                        <?php endif; ?>
                        <a href="<?= BASE_URL ?>modules/journal/create.php?type=RV&party_id=<?= $row['party_id'] ?>"
                           class="btn btn-xs btn-outline-primary" title="Receive Payment">
                            <i class="fas fa-plus"></i>
                        </a>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
            <tfoot>
                <tr class="table-dark">
                    <td colspan="6" class="text-end fw-bold">Total Outstanding:</td>
                    <td class="text-end fw-bold"><?= Currency::format($totalRec, $companyId) ?></td>
                    <td class="text-end fw-bold text-danger"><?= Currency::format($overdueRec ?? 0, $companyId) ?></td>
                    <td colspan="2"></td>
                </tr>
            </tfoot>
        </table>
    </div>
</div>
<?php elseif ($view !== 'payables'): ?>
<div class="alert alert-success"><i class="fas fa-check-circle me-2"></i>No outstanding receivables as at <?= date('d M Y', strtotime($asAt)) ?>!</div>
<?php endif; ?>

<!-- PAYABLES TABLE -->
<?php if ($view !== 'receivables' && !empty($payables)): ?>
<div class="card mb-4">
    <div class="card-header bg-danger text-white d-flex justify-content-between">
        <strong><i class="fas fa-arrow-up me-1"></i>Payables — You Owe Suppliers</strong>
        <span class="badge bg-white text-danger fw-bold"><?= Currency::format($totalPay, $companyId) ?></span>
    </div>
    <div class="table-responsive">
        <table class="stmt-table">
            <thead>
                <tr>
                    <th>#</th>
                    <th>Supplier</th>
                    <th>Contact</th>
                    <th class="text-center">Bills</th>
                    <th class="text-end">Billed</th>
                    <th class="text-end">Paid</th>
                    <th class="text-end">Outstanding</th>
                    <th class="text-end text-danger">Overdue</th>
                    <th>Oldest Bill</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($payables as $i => $row): ?>
                <?php $isOverdue = (float)$row['overdue_amount'] > 0; ?>
                <tr class="<?= $isOverdue ? 'table-danger' : '' ?>">
                    <td class="text-muted small"><?= $i+1 ?></td>
                    <td>
                        <a href="<?= BASE_URL ?>modules/suppliers/view.php?id=<?= $row['party_id'] ?>"
                           class="fw-semibold text-decoration-none">
                            <?= htmlspecialchars($row['party_name']) ?>
                        </a>
                        <?php if ($isOverdue): ?>
                        <span class="badge bg-danger ms-1" style="font-size:10px"><?= (int)$row['max_overdue_days'] ?>d overdue</span>
                        <?php endif; ?>
                    </td>
                    <td class="small text-muted"><?= htmlspecialchars($row['mobile'] ?? '') ?></td>
                    <td class="text-center"><?= $row['invoice_count'] ?></td>
                    <td class="text-end"><?= Currency::format((float)$row['total_invoiced'], $companyId) ?></td>
                    <td class="text-end text-success"><?= Currency::format((float)$row['total_paid'], $companyId) ?></td>
                    <td class="text-end fw-bold text-danger"><?= Currency::format((float)$row['outstanding'], $companyId) ?></td>
                    <td class="text-end <?= $isOverdue ? 'text-danger fw-bold' : 'text-muted' ?>">
                        <?= $isOverdue ? Currency::format((float)$row['overdue_amount'], $companyId) : '—' ?>
                    </td>
                    <td class="small"><?= $row['oldest_invoice'] ? date('d M Y', strtotime($row['oldest_invoice'])) : '—' ?></td>
                    <td>
                        <a href="<?= BASE_URL ?>modules/journal/create.php?type=PV&party_id=<?= $row['party_id'] ?>"
                           class="btn btn-xs btn-outline-danger" title="Pay Supplier">
                            <i class="fas fa-money-bill-wave"></i>
                        </a>
                        <a href="<?= BASE_URL ?>modules/purchase/invoices/index.php?party_id=<?= $row['party_id'] ?>"
                           class="btn btn-xs btn-outline-secondary" title="View Bills">
                            <i class="fas fa-file-invoice"></i>
                        </a>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
            <tfoot>
                <tr class="table-dark">
                    <td colspan="6" class="text-end fw-bold">Total Payable:</td>
                    <td class="text-end fw-bold"><?= Currency::format($totalPay, $companyId) ?></td>
                    <td colspan="3"></td>
                </tr>
            </tfoot>
        </table>
    </div>
</div>
<?php elseif ($view !== 'receivables'): ?>
<div class="alert alert-success"><i class="fas fa-check-circle me-2"></i>No outstanding payables!</div>
<?php endif; ?>

<?php include BASE_PATH . 'templates/footer.php'; ?>
