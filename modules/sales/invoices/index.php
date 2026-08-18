<?php
/**
 * modules/sales/invoices/index.php
 * Sales Invoices — forwards to the unified sales module
 */
require_once '../../../config/config.php';
require_once '../Sales.php';

Auth::check();
$companyId = Auth::companyId();
$type = 'sales';
$pageTitle = 'Sales Invoices';

// AJAX actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    $action = $_POST['action'] ?? '';
    if ($action === 'cancel') {
        try {
            Sales::cancel((int)$_POST['id'], $companyId);
            echo json_encode(['ok' => true, 'msg' => 'Invoice cancelled.']);
        } catch (Exception $e) {
            echo json_encode(['ok' => false, 'msg' => $e->getMessage()]);
        }
    } else {
        echo json_encode(['ok' => false, 'msg' => 'Unknown action']);
    }
    exit;
}

// Filters
$filters = [
    'search'    => trim($_GET['search'] ?? ''),
    'status'    => $_GET['status'] ?? '',
    'party_id'  => (int)($_GET['customer_id'] ?? 0),
    'from_date' => $_GET['from_date'] ?? '',
    'to_date'   => $_GET['to_date'] ?? '',
];
$page    = max(1, (int)($_GET['page'] ?? 1));
$perPage = 25;

$result   = Sales::getList($companyId, $type, $filters, $page, $perPage);
$invoices = $result['data'];
$total    = $result['total'];
$pages    = ceil($total / $perPage);

$customers = Database::fetchAll(
    "SELECT id, name, code FROM parties WHERE company_id=? AND party_type IN ('customer','both') AND is_active=1 ORDER BY name",
    [$companyId]
);

// Summary stats
$stats = Database::fetchOne(
    "SELECT COUNT(*) AS cnt,
            COALESCE(SUM(grand_total),0) AS total_amt,
            COALESCE(SUM(CASE WHEN status='paid' THEN grand_total ELSE 0 END),0) AS paid_amt,
            COALESCE(SUM(CASE WHEN status='overdue' THEN grand_total ELSE 0 END),0) AS overdue_amt
     FROM invoices WHERE company_id=? AND invoice_type='sales'",
    [$companyId]
);

include BASE_PATH . 'templates/header.php';
?>

<div class="page-header">
    <h1><i class="fas fa-file-invoice-dollar text-success me-2"></i>Sales Invoices</h1>
    <a href="<?= BASE_URL ?>modules/sales/invoices/create.php" class="btn btn-success">
        <i class="fas fa-plus me-1"></i> New Invoice
    </a>
</div>

<!-- Stats Row -->
<div class="row g-3 mb-4">
    <div class="col-md-3">
        <div class="summary-card blue">
            <div class="label"><i class="fas fa-file-invoice me-1"></i>Total Invoices</div>
            <div class="value"><?= number_format($stats['cnt'] ?? 0) ?></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="summary-card">
            <div class="label"><i class="fas fa-dollar-sign me-1"></i>Total Amount</div>
            <div class="value" style="font-size:18px"><?= Currency::format((float)($stats['total_amt'] ?? 0), $companyId) ?></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="summary-card green">
            <div class="label"><i class="fas fa-check-circle me-1"></i>Paid</div>
            <div class="value" style="font-size:18px"><?= Currency::format((float)($stats['paid_amt'] ?? 0), $companyId) ?></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="summary-card red">
            <div class="label"><i class="fas fa-clock me-1"></i>Overdue</div>
            <div class="value" style="font-size:18px"><?= Currency::format((float)($stats['overdue_amt'] ?? 0), $companyId) ?></div>
        </div>
    </div>
</div>

<!-- Filter Bar -->
<div class="card mb-3">
    <div class="card-body py-2">
        <form method="get" class="row g-2 align-items-end">
            <div class="col-md-3">
                <input type="text" name="search" class="form-control form-control-sm"
                       placeholder="Search invoice no, customer..." value="<?= htmlspecialchars($filters['search']) ?>">
            </div>
            <div class="col-md-2">
                <select name="customer_id" class="form-select form-select-sm">
                    <option value="">All Customers</option>
                    <?php foreach ($customers as $c): ?>
                    <option value="<?= $c['id'] ?>" <?= $filters['party_id'] == $c['id'] ? 'selected' : '' ?>>
                        <?= htmlspecialchars($c['name']) ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <select name="status" class="form-select form-select-sm">
                    <option value="">All Status</option>
                    <option value="draft" <?= $filters['status']==='draft'?'selected':'' ?>>Draft</option>
                    <option value="sent" <?= $filters['status']==='sent'?'selected':'' ?>>Sent</option>
                    <option value="partial" <?= $filters['status']==='partial'?'selected':'' ?>>Partial</option>
                    <option value="paid" <?= $filters['status']==='paid'?'selected':'' ?>>Paid</option>
                    <option value="overdue" <?= $filters['status']==='overdue'?'selected':'' ?>>Overdue</option>
                    <option value="cancelled" <?= $filters['status']==='cancelled'?'selected':'' ?>>Cancelled</option>
                </select>
            </div>
            <div class="col-md-2">
                <input type="date" name="from_date" class="form-control form-control-sm"
                       value="<?= $filters['from_date'] ?>" placeholder="From Date">
            </div>
            <div class="col-md-2">
                <input type="date" name="to_date" class="form-control form-control-sm"
                       value="<?= $filters['to_date'] ?>" placeholder="To Date">
            </div>
            <div class="col-md-1">
                <button class="btn btn-primary btn-sm w-100">Filter</button>
            </div>
        </form>
    </div>
</div>

<!-- Table -->
<div class="card">
    <div class="table-responsive">
        <table class="stmt-table">
            <thead>
                <tr>
                    <th>#</th>
                    <th>Invoice No</th>
                    <th>Date</th>
                    <th>Customer</th>
                    <th>Due Date</th>
                    <th class="text-end">Amount</th>
                    <th class="text-end">Paid</th>
                    <th class="text-end">Balance</th>
                    <th>Status</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($invoices)): ?>
                <tr><td colspan="10" class="text-center text-muted py-4">No invoices found. <a href="create.php">Create first invoice →</a></td></tr>
                <?php else: ?>
                <?php foreach ($invoices as $i => $inv): ?>
                <?php
                    $balance = (float)$inv['grand_total'] - (float)($inv['paid_amount'] ?? 0);
                    $statusColors = [
                        'draft' => 'bg-secondary', 'sent' => 'bg-info text-dark',
                        'partial' => 'bg-warning text-dark', 'paid' => 'bg-success',
                        'overdue' => 'bg-danger', 'cancelled' => 'bg-dark'
                    ];
                    $sc = $statusColors[$inv['status']] ?? 'bg-secondary';
                ?>
                <tr>
                    <td class="text-muted small"><?= ($page-1)*$perPage + $i + 1 ?></td>
                    <td>
                        <a href="view.php?id=<?= $inv['id'] ?>" class="fw-semibold text-decoration-none">
                            <?= htmlspecialchars($inv['voucher_no']) ?>
                        </a>
                    </td>
                    <td class="small"><?= date('d M Y', strtotime($inv['invoice_date'])) ?></td>
                    <td>
                        <div class="fw-semibold small"><?= htmlspecialchars($inv['party_name'] ?? '—') ?></div>
                        <div class="text-muted" style="font-size:11px"><?= htmlspecialchars($inv['party_phone'] ?? '') ?></div>
                    </td>
                    <td class="small <?= ($inv['status']==='overdue') ? 'text-danger fw-semibold' : '' ?>">
                        <?= $inv['due_date'] ? date('d M Y', strtotime($inv['due_date'])) : '—' ?>
                    </td>
                    <td class="text-end"><?= Currency::format((float)$inv['grand_total'], $companyId) ?></td>
                    <td class="text-end text-success"><?= Currency::format((float)($inv['paid_amount'] ?? 0), $companyId) ?></td>
                    <td class="text-end <?= $balance > 0 ? 'text-danger fw-semibold' : 'text-success' ?>">
                        <?= Currency::format(abs($balance), $companyId) ?>
                    </td>
                    <td><span class="badge <?= $sc ?>"><?= ucfirst($inv['status']) ?></span></td>
                    <td>
                        <a href="view.php?id=<?= $inv['id'] ?>" class="btn btn-xs btn-outline-primary" title="View">
                            <i class="fas fa-eye"></i>
                        </a>
                        <?php if ($inv['status'] === 'draft'): ?>
                        <button class="btn btn-xs btn-outline-danger btn-cancel" data-id="<?= $inv['id'] ?>" title="Cancel">
                            <i class="fas fa-times"></i>
                        </button>
                        <?php endif; ?>
                        <a href="view.php?id=<?= $inv['id'] ?>&print=1" class="btn btn-xs btn-outline-secondary" title="Print" target="_blank">
                            <i class="fas fa-print"></i>
                        </a>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php if ($pages > 1): ?>
    <div class="card-footer d-flex justify-content-between align-items-center py-2">
        <small class="text-muted">Showing <?= ($page-1)*$perPage+1 ?>–<?= min($page*$perPage,$total) ?> of <?= $total ?></small>
        <nav>
            <ul class="pagination pagination-sm mb-0">
                <?php for ($p=1;$p<=$pages;$p++): ?>
                <li class="page-item <?= $p==$page?'active':'' ?>">
                    <a class="page-link" href="?page=<?=$p?>&search=<?=urlencode($filters['search'])?>&status=<?=$filters['status']?>">
                        <?= $p ?>
                    </a>
                </li>
                <?php endfor; ?>
            </ul>
        </nav>
    </div>
    <?php endif; ?>
</div>

<script>
document.querySelectorAll('.btn-cancel').forEach(btn => {
    btn.addEventListener('click', function() {
        if (!confirm('Cancel this invoice?')) return;
        const fd = new FormData();
        fd.append('action', 'cancel');
        fd.append('id', this.dataset.id);
        fetch('', {method:'POST', body:fd})
            .then(r=>r.json()).then(d=>{
                if (d.ok) location.reload();
                else alert(d.msg);
            });
    });
});
</script>

<?php include BASE_PATH . 'templates/footer.php'; ?>
