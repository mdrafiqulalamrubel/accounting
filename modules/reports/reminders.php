<?php
/**
 * modules/reports/reminders.php
 * Bulk Payment Reminders — WhatsApp / Email, CSV Export of Outstanding
 */
require_once '../../config/config.php';
Auth::check();
$companyId = Auth::companyId();
$pageTitle = 'Payment Reminders & Export';

$asAt   = $_GET['as_at'] ?? date('Y-m-d');
$minDue = (float)($_GET['min_due'] ?? 0);

// Handle CSV export
if (($_GET['export'] ?? '') === 'csv') {
    $data = Database::fetchAll(
        "SELECT p.name AS customer, p.mobile, p.email, p.gstin,
                COUNT(i.id) AS invoice_count,
                COALESCE(SUM(i.grand_total),0) AS total_invoiced,
                COALESCE(SUM(i.paid_amount),0) AS total_paid,
                COALESCE(SUM(i.balance_due),0) AS outstanding,
                MIN(i.invoice_date) AS oldest_invoice,
                SUM(CASE WHEN DATEDIFF(?,IFNULL(i.due_date,i.invoice_date))>0 THEN i.balance_due ELSE 0 END) AS overdue
         FROM parties p
         JOIN invoices i ON i.party_id=p.id AND i.company_id=p.company_id
         WHERE p.company_id=? AND p.party_type IN ('customer','both')
           AND i.invoice_type='sales' AND i.status NOT IN ('paid','cancelled')
           AND i.balance_due > ? AND i.invoice_date <= ?
         GROUP BY p.id
         ORDER BY outstanding DESC",
        [$asAt, $companyId, $minDue, $asAt]
    );
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="outstanding_receivables_' . $asAt . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Customer','Mobile','Email','GSTIN','Invoices','Invoiced','Paid','Outstanding','Overdue','Oldest Invoice']);
    foreach ($data as $row) {
        fputcsv($out, [
            $row['customer'], $row['mobile'] ?? '', $row['email'] ?? '', $row['gstin'] ?? '',
            $row['invoice_count'],
            number_format((float)$row['total_invoiced'],2),
            number_format((float)$row['total_paid'],2),
            number_format((float)$row['outstanding'],2),
            number_format((float)$row['overdue'],2),
            $row['oldest_invoice'] ? date('d M Y',strtotime($row['oldest_invoice'])) : '',
        ]);
    }
    fclose($out);
    exit;
}

// Load outstanding data
$outstanding = [];
try {
    $outstanding = Database::fetchAll(
        "SELECT p.id AS party_id, p.name, p.mobile, p.email, p.gstin,
                COUNT(i.id) AS invoice_count,
                COALESCE(SUM(i.grand_total),0) AS total_invoiced,
                COALESCE(SUM(i.paid_amount),0) AS total_paid,
                COALESCE(SUM(i.balance_due),0) AS outstanding,
                MIN(i.invoice_date) AS oldest_invoice,
                SUM(CASE WHEN DATEDIFF(?,IFNULL(i.due_date,i.invoice_date))>0 THEN i.balance_due ELSE 0 END) AS overdue,
                MAX(DATEDIFF(?,IFNULL(i.due_date,i.invoice_date))) AS max_overdue_days
         FROM parties p
         JOIN invoices i ON i.party_id=p.id AND i.company_id=p.company_id
         WHERE p.company_id=? AND p.party_type IN ('customer','both')
           AND i.invoice_type='sales' AND i.status NOT IN ('paid','cancelled')
           AND i.balance_due > ? AND i.invoice_date <= ?
         GROUP BY p.id
         ORDER BY outstanding DESC",
        [$asAt, $asAt, $companyId, $minDue, $asAt]
    );
} catch (Exception $e) { $outstanding = []; }

$company     = Company::getCurrent();
$totalOutst  = array_sum(array_column($outstanding, 'outstanding'));
$totalOverdue= array_sum(array_column($outstanding, 'overdue'));

// Build default WhatsApp message template
$waTemplate  = $_GET['wa_msg'] ?? "Dear {name},\n\nThis is a friendly reminder that your outstanding balance with {company} is *₹{amount}*.\nPlease arrange payment at your earliest convenience.\n\nThank you!";

include BASE_PATH . 'templates/header.php';
?>

<div class="page-header">
    <h1><i class="fas fa-bell me-2 text-warning"></i>Payment Reminders & Export</h1>
    <div class="d-flex gap-2">
        <a href="outstanding.php" class="btn btn-outline-info btn-sm"><i class="fas fa-balance-scale me-1"></i>Full Report</a>
        <a href="?as_at=<?= $asAt ?>&min_due=<?= $minDue ?>&export=csv" class="btn btn-success btn-sm">
            <i class="fas fa-download me-1"></i>Export CSV
        </a>
    </div>
</div>

<!-- Filters + Message Template -->
<div class="row g-3 mb-3">
    <div class="col-md-5">
        <div class="card h-100">
            <div class="card-header"><strong><i class="fas fa-filter me-1"></i>Filters</strong></div>
            <div class="card-body">
                <form method="get" class="row g-2">
                    <div class="col-6">
                        <label class="form-label small">As At Date</label>
                        <input type="date" name="as_at" class="form-control form-control-sm" value="<?= $asAt ?>">
                    </div>
                    <div class="col-6">
                        <label class="form-label small">Min Outstanding (₹)</label>
                        <input type="number" name="min_due" class="form-control form-control-sm" value="<?= $minDue ?>" min="0" step="100">
                    </div>
                    <div class="col-12 mt-2">
                        <button class="btn btn-primary btn-sm w-100"><i class="fas fa-sync me-1"></i>Refresh</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <div class="col-md-7">
        <div class="card h-100">
            <div class="card-header"><strong><i class="fab fa-whatsapp me-1 text-success"></i>WhatsApp Message Template</strong></div>
            <div class="card-body">
                <textarea id="waTemplate" class="form-control form-control-sm" rows="4"
                          placeholder="Message template..."><?= htmlspecialchars($waTemplate) ?></textarea>
                <div class="small text-muted mt-1">
                    Variables: <code>{name}</code> = Customer Name, <code>{amount}</code> = Outstanding, <code>{company}</code> = Your Company
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Summary -->
<div class="row g-3 mb-3">
    <div class="col-md-4">
        <div class="summary-card">
            <div class="label">Customers with Outstanding</div>
            <div class="value"><?= count($outstanding) ?></div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="summary-card red">
            <div class="label">Total Outstanding</div>
            <div class="value" style="font-size:18px"><?= Currency::format($totalOutst, $companyId) ?></div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="summary-card red">
            <div class="label">Total Overdue</div>
            <div class="value" style="font-size:18px"><?= Currency::format($totalOverdue, $companyId) ?></div>
        </div>
    </div>
</div>

<!-- Bulk Actions Bar -->
<div class="card mb-3 no-print">
    <div class="card-body py-2 d-flex gap-3 align-items-center">
        <div>
            <input type="checkbox" id="selectAll" onchange="toggleAll(this)"> <label for="selectAll" class="small">Select All</label>
        </div>
        <span class="text-muted small" id="selectedCount">0 selected</span>
        <button class="btn btn-success btn-sm" onclick="sendBulkWA()">
            <i class="fab fa-whatsapp me-1"></i>Send WhatsApp to Selected
        </button>
        <button class="btn btn-info btn-sm" onclick="sendBulkEmail()">
            <i class="fas fa-envelope me-1"></i>Send Email to Selected
        </button>
        <a href="?as_at=<?= $asAt ?>&min_due=<?= $minDue ?>&export=csv" class="btn btn-secondary btn-sm ms-auto">
            <i class="fas fa-file-csv me-1"></i>Export All to CSV
        </a>
    </div>
</div>

<!-- Outstanding Table with Action Buttons -->
<div class="card">
    <div class="table-responsive">
        <table class="stmt-table" id="reminderTable">
            <thead>
                <tr>
                    <th width="40"><input type="checkbox" id="checkAll" onchange="toggleAll(this)"></th>
                    <th>#</th>
                    <th>Customer</th>
                    <th>Mobile</th>
                    <th>Email</th>
                    <th class="text-center">Invoices</th>
                    <th class="text-end">Outstanding</th>
                    <th class="text-end">Overdue</th>
                    <th>Oldest</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($outstanding)): ?>
                <tr>
                    <td colspan="10" class="text-center py-5 text-muted">
                        <i class="fas fa-check-circle fa-2x mb-2 text-success d-block"></i>
                        No outstanding payments! All customers are paid up.
                    </td>
                </tr>
                <?php else: ?>
                <?php foreach ($outstanding as $i => $row): ?>
                <?php
                    $isOverdue  = (float)$row['overdue'] > 0;
                    $overdueDays = (int)$row['max_overdue_days'];
                    $hasMobile  = !empty($row['mobile']);
                    $hasEmail   = !empty($row['email']);
                    $outstanding_fmt = number_format((float)$row['outstanding'], 2);
                    $waMsg = str_replace(
                        ['{name}','{amount}','{company}'],
                        [addslashes($row['name']), $outstanding_fmt, addslashes($company['name'] ?? 'Us')],
                        $waTemplate
                    );
                ?>
                <tr class="<?= $isOverdue ? 'table-warning' : '' ?>"
                    data-name="<?= htmlspecialchars($row['name']) ?>"
                    data-mobile="<?= htmlspecialchars($row['mobile'] ?? '') ?>"
                    data-email="<?= htmlspecialchars($row['email'] ?? '') ?>"
                    data-amount="<?= $outstanding_fmt ?>">
                    <td><input type="checkbox" class="row-check" onchange="updateCount()"></td>
                    <td class="text-muted small"><?= $i+1 ?></td>
                    <td>
                        <div class="fw-semibold"><?= htmlspecialchars($row['name']) ?></div>
                        <?php if ($isOverdue): ?>
                        <span class="badge bg-danger" style="font-size:9px"><?= $overdueDays ?>d overdue</span>
                        <?php endif; ?>
                    </td>
                    <td class="small">
                        <?= htmlspecialchars($row['mobile'] ?? '—') ?>
                        <?php if ($hasMobile): ?>
                        <a href="<?= BASE_URL ?>modules/reports/party_ledger.php?party_id=<?= $row['party_id'] ?>" class="text-info ms-1" title="Ledger"><i class="fas fa-book" style="font-size:10px"></i></a>
                        <?php endif; ?>
                    </td>
                    <td class="small"><?= htmlspecialchars($row['email'] ?? '—') ?></td>
                    <td class="text-center"><?= $row['invoice_count'] ?></td>
                    <td class="text-end fw-bold text-danger"><?= Currency::format((float)$row['outstanding'], $companyId) ?></td>
                    <td class="text-end <?= $isOverdue ? 'fw-bold text-danger' : 'text-muted' ?>">
                        <?= $isOverdue ? Currency::format((float)$row['overdue'], $companyId) : '—' ?>
                    </td>
                    <td class="small"><?= $row['oldest_invoice'] ? date('d M Y', strtotime($row['oldest_invoice'])) : '—' ?></td>
                    <td>
                        <?php if ($hasMobile): ?>
                        <?php
                            $waMsgEncoded = urlencode("Dear ".$row['name'].",\n\nThis is a friendly reminder that your outstanding balance with ".($company['name']??'us')." is ₹".$outstanding_fmt.".\nPlease arrange payment at your earliest convenience.\n\nThank you!");
                        ?>
                        <a href="https://wa.me/<?= preg_replace('/\D/', '', $row['mobile']) ?>?text=<?= $waMsgEncoded ?>"
                           target="_blank" class="btn btn-xs btn-success" title="WhatsApp">
                            <i class="fab fa-whatsapp"></i>
                        </a>
                        <?php endif; ?>
                        <?php if ($hasEmail): ?>
                        <a href="mailto:<?= htmlspecialchars($row['email']) ?>?subject=Payment+Reminder&body=<?= urlencode('Dear '.$row['name'].','.PHP_EOL.PHP_EOL.'Your outstanding balance is ₹'.$outstanding_fmt.'.'.PHP_EOL.'Please arrange payment.'.PHP_EOL.PHP_EOL.'Regards,'.PHP_EOL.($company['name']??'')) ?>"
                           class="btn btn-xs btn-outline-info" title="Email">
                            <i class="fas fa-envelope"></i>
                        </a>
                        <?php endif; ?>
                        <a href="<?= BASE_URL ?>modules/reports/party_ledger.php?party_id=<?= $row['party_id'] ?>"
                           class="btn btn-xs btn-outline-primary" title="Ledger">
                            <i class="fas fa-book"></i>
                        </a>
                        <a href="<?= BASE_URL ?>modules/journal/create.php?type=RV&party_id=<?= $row['party_id'] ?>"
                           class="btn btn-xs btn-outline-dark" title="Record Payment">
                            <i class="fas fa-plus"></i>
                        </a>
                    </td>
                </tr>
                <?php endforeach; ?>
                <tr class="table-dark">
                    <td colspan="6" class="text-end fw-bold">TOTAL</td>
                    <td class="text-end fw-bold"><?= Currency::format($totalOutst, $companyId) ?></td>
                    <td class="text-end fw-bold text-danger"><?= Currency::format($totalOverdue, $companyId) ?></td>
                    <td colspan="2"></td>
                </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
function toggleAll(master) {
    document.querySelectorAll('.row-check').forEach(cb => cb.checked = master.checked);
    updateCount();
}

function updateCount() {
    const n = document.querySelectorAll('.row-check:checked').length;
    document.getElementById('selectedCount').textContent = n + ' selected';
    document.getElementById('checkAll').checked = n > 0 &&
        n === document.querySelectorAll('.row-check').length;
    document.getElementById('selectAll').checked = document.getElementById('checkAll').checked;
}

function getSelected() {
    const rows = [];
    document.querySelectorAll('#reminderTable tbody tr').forEach(tr => {
        const cb = tr.querySelector('.row-check');
        if (cb && cb.checked) {
            rows.push({
                name   : tr.dataset.name,
                mobile : tr.dataset.mobile,
                email  : tr.dataset.email,
                amount : tr.dataset.amount,
            });
        }
    });
    return rows;
}

function buildMsg(template, row) {
    const company = <?= json_encode($company['name'] ?? 'Us') ?>;
    return template
        .replace(/{name}/g,    row.name)
        .replace(/{amount}/g,  row.amount)
        .replace(/{company}/g, company);
}

function sendBulkWA() {
    const selected = getSelected();
    if (!selected.length) { alert('Select at least one customer.'); return; }
    const template = document.getElementById('waTemplate').value;
    if (!confirm(`Open WhatsApp chat for ${selected.length} customer(s)?`)) return;
    selected.forEach((row, i) => {
        if (!row.mobile) return;
        const clean = row.mobile.replace(/\D/g,'');
        const msg   = encodeURIComponent(buildMsg(template, row));
        setTimeout(() => window.open(`https://wa.me/${clean}?text=${msg}`, '_blank'), i * 400);
    });
}

function sendBulkEmail() {
    const selected = getSelected();
    if (!selected.length) { alert('Select at least one customer.'); return; }
    const template = document.getElementById('waTemplate').value;
    selected.forEach(row => {
        if (!row.email) return;
        const body = encodeURIComponent(buildMsg(template, row));
        window.location.href = `mailto:${row.email}?subject=Payment Reminder&body=${body}`;
    });
}
</script>

<?php include BASE_PATH . 'templates/footer.php'; ?>
