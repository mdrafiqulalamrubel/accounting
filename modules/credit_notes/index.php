<?php
/**
 * modules/credit_notes/index.php
 * Credit Notes — standalone redirect to sales/credit_notes.php
 */
require_once '../../config/config.php';
require_once '../sales/Sales.php';
require_once '../sales/CreditNote.php';

Auth::check();
$companyId = Auth::companyId();
$pageTitle = 'Credit Notes';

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

$result = CreditNote::getList($companyId, $filters, $page, $perPage);
$notes  = $result['data'];
$total  = $result['total'];
$pages  = ceil(max($total,1) / $perPage);

$customers = Database::fetchAll(
    "SELECT id, name FROM parties WHERE company_id=? AND party_type IN ('customer','both') AND is_active=1 ORDER BY name",
    [$companyId]
);

include BASE_PATH . 'templates/header.php';
?>

<div class="page-header">
    <h1><i class="fas fa-file-circle-minus text-danger me-2"></i>Credit Notes</h1>
    <a href="create.php" class="btn btn-danger">
        <i class="fas fa-plus me-1"></i> New Credit Note
    </a>
</div>

<div class="card mb-3">
    <div class="card-body py-2">
        <form method="get" class="row g-2 align-items-end">
            <div class="col-md-3">
                <input type="text" name="search" class="form-control form-control-sm"
                       placeholder="Search CN no, customer..." value="<?= htmlspecialchars($filters['search']) ?>">
            </div>
            <div class="col-md-3">
                <select name="customer_id" class="form-select form-select-sm">
                    <option value="">All Customers</option>
                    <?php foreach ($customers as $c): ?>
                    <option value="<?= $c['id'] ?>" <?= $filters['party_id']==$c['id']?'selected':'' ?>>
                        <?= htmlspecialchars($c['name']) ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <select name="status" class="form-select form-select-sm">
                    <option value="">All Status</option>
                    <option value="draft" <?= $filters['status']==='draft'?'selected':'' ?>>Draft</option>
                    <option value="approved" <?= $filters['status']==='approved'?'selected':'' ?>>Approved</option>
                    <option value="confirmed" <?= $filters['status']==='confirmed'?'selected':'' ?>>Confirmed</option>
                    <option value="applied" <?= $filters['status']==='applied'?'selected':'' ?>>Applied</option>
                    <option value="cancelled" <?= $filters['status']==='cancelled'?'selected':'' ?>>Cancelled</option>
                </select>
            </div>
            <div class="col-md-2">
                <input type="date" name="from_date" class="form-control form-control-sm" value="<?= $filters['from_date'] ?>">
            </div>
            <div class="col-md-2">
                <button class="btn btn-primary btn-sm w-100">Filter</button>
            </div>
        </form>
    </div>
</div>

<div class="card">
    <div class="table-responsive">
        <table class="stmt-table">
            <thead>
                <tr>
                    <th>#</th>
                    <th>CN Number</th>
                    <th>Date</th>
                    <th>Customer</th>
                    <th>Against Invoice</th>
                    <th>Reason</th>
                    <th class="text-end">Amount</th>
                    <th>Status</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($notes)): ?>
                <tr>
                    <td colspan="9" class="text-center text-muted py-5">
                        <i class="fas fa-file-circle-minus fa-2x mb-2 text-muted d-block"></i>
                        No credit notes found.
                        <a href="create.php" class="d-block mt-1">Create first credit note →</a>
                    </td>
                </tr>
                <?php else: ?>
                <?php foreach ($notes as $i => $cn): ?>
                <tr>
                    <td class="text-muted small"><?= ($page-1)*$perPage+$i+1 ?></td>
                    <td><a href="view.php?id=<?= $cn['id'] ?>" class="fw-semibold text-decoration-none text-danger"><?= htmlspecialchars($cn['voucher_no']) ?></a></td>
                    <td class="small"><?= date('d M Y', strtotime($cn['cn_date'])) ?></td>
                    <td><?= htmlspecialchars($cn['party_name'] ?? '—') ?></td>
                    <td><?= htmlspecialchars($cn['invoice_no'] ?? '—') ?></td>
                    <td class="small text-muted"><?= htmlspecialchars(substr($cn['reason'] ?? '', 0, 40)) ?></td>
                    <td class="text-end text-danger"><?= Currency::format((float)$cn['grand_total'], $companyId) ?></td>
                    <td>
                        <?php
                        $sc = ['draft'=>'secondary','approved'=>'primary','applied'=>'success','cancelled'=>'dark'];
                        ?>
                        <span class="badge bg-<?= $sc[$cn['status']] ?? 'secondary' ?>"><?= ucfirst($cn['status']) ?></span>
                    </td>
                    <td>
                        <a href="view.php?id=<?= $cn['id'] ?>" class="btn btn-xs btn-outline-primary"><i class="fas fa-eye"></i></a>
                        <a href="view.php?id=<?= $cn['id'] ?>&print=1" class="btn btn-xs btn-outline-secondary" target="_blank"><i class="fas fa-print"></i></a>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php include BASE_PATH . 'templates/footer.php'; ?>
