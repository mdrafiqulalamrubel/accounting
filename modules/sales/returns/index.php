<?php
/**
 * modules/sales/returns/index.php
 * Sales Returns (Return Invoices)
 */
require_once '../../../config/config.php';
require_once '../Sales.php';

Auth::check();
$companyId = Auth::companyId();
$pageTitle = 'Sales Returns';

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

// Sales Returns are stored as credit_notes or a returns table
$where  = ['company_id = ?', "return_type = 'sales_return'"];
$params = [$companyId];
if (!empty($filters['search'])) {
    $s = '%' . $filters['search'] . '%';
    $where[] = '(return_no LIKE ? OR customer_name LIKE ?)';
    $params  = array_merge($params, [$s, $s]);
}
if (!empty($filters['party_id'])) {
    $where[] = 'party_id = ?';
    $params[] = $filters['party_id'];
}
if (!empty($filters['from_date'])) {
    $where[] = 'return_date >= ?';
    $params[] = $filters['from_date'];
}
if (!empty($filters['to_date'])) {
    $where[] = 'return_date <= ?';
    $params[] = $filters['to_date'];
}

$whereStr = implode(' AND ', $where);
$offset   = ($page - 1) * $perPage;

// Try fetching from sales_returns table (may not exist yet — handle gracefully)
try {
    $returns = Database::fetchAll(
        "SELECT sr.*, p.name AS party_name, p.phone AS party_phone
         FROM sales_returns sr
         LEFT JOIN parties p ON p.id = sr.party_id
         WHERE {$whereStr}
         ORDER BY sr.return_date DESC, sr.id DESC
         LIMIT {$perPage} OFFSET {$offset}",
        $params
    );
    $total = Database::fetchOne("SELECT COUNT(*) AS cnt FROM sales_returns WHERE {$whereStr}", $params)['cnt'] ?? 0;
} catch (Exception $e) {
    $returns = [];
    $total   = 0;
}

$pages = $total > 0 ? ceil($total / $perPage) : 1;

$customers = Database::fetchAll(
    "SELECT id, name, code FROM parties WHERE company_id=? AND party_type IN ('customer','both') AND is_active=1 ORDER BY name",
    [$companyId]
);

include BASE_PATH . 'templates/header.php';
?>

<div class="page-header">
    <h1><i class="fas fa-rotate-left text-warning me-2"></i>Sales Returns</h1>
    <a href="create.php" class="btn btn-warning text-white">
        <i class="fas fa-plus me-1"></i> New Return
    </a>
</div>

<!-- Filter Bar -->
<div class="card mb-3">
    <div class="card-body py-2">
        <form method="get" class="row g-2 align-items-end">
            <div class="col-md-3">
                <input type="text" name="search" class="form-control form-control-sm"
                       placeholder="Search return no, customer..." value="<?= htmlspecialchars($filters['search']) ?>">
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
                <input type="date" name="from_date" class="form-control form-control-sm" value="<?= $filters['from_date'] ?>">
            </div>
            <div class="col-md-2">
                <input type="date" name="to_date" class="form-control form-control-sm" value="<?= $filters['to_date'] ?>">
            </div>
            <div class="col-md-2">
                <button class="btn btn-primary btn-sm w-100"><i class="fas fa-search me-1"></i>Filter</button>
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
                    <th>Return No</th>
                    <th>Return Date</th>
                    <th>Customer</th>
                    <th>Against Invoice</th>
                    <th class="text-end">Amount</th>
                    <th>Status</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($returns)): ?>
                <tr>
                    <td colspan="8" class="text-center text-muted py-5">
                        <i class="fas fa-rotate-left fa-2x mb-2 text-muted d-block"></i>
                        No sales returns found.
                        <a href="create.php" class="d-block mt-1">Record a sales return →</a>
                    </td>
                </tr>
                <?php else: ?>
                <?php foreach ($returns as $i => $r): ?>
                <tr>
                    <td class="text-muted small"><?= ($page-1)*$perPage+$i+1 ?></td>
                    <td><a href="view.php?id=<?= $r['id'] ?>" class="fw-semibold text-decoration-none"><?= htmlspecialchars($r['return_no']) ?></a></td>
                    <td class="small"><?= date('d M Y', strtotime($r['return_date'])) ?></td>
                    <td><?= htmlspecialchars($r['party_name'] ?? '—') ?></td>
                    <td><?= htmlspecialchars($r['invoice_no'] ?? '—') ?></td>
                    <td class="text-end"><?= Currency::format((float)$r['total_amount'], $companyId) ?></td>
                    <td><span class="badge bg-<?= $r['status']==='posted'?'success':'secondary' ?>"><?= ucfirst($r['status']) ?></span></td>
                    <td>
                        <a href="view.php?id=<?= $r['id'] ?>" class="btn btn-xs btn-outline-primary"><i class="fas fa-eye"></i></a>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php include BASE_PATH . 'templates/footer.php'; ?>
