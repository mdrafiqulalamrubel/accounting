<?php
/**
 * modules/sales/index.php
 * Lists Sales Invoices, Sales Orders, or Delivery Notes based on ?type=
 */
require_once dirname(__DIR__, 2) . '/config/config.php';
require_once __DIR__ . '/Sales.php';

Auth::check();
$companyId = Auth::companyId();

// Determine which document type
$type = $_GET['type'] ?? 'sales';
$validTypes = ['sales', 'sales_order', 'delivery_note'];
if (!in_array($type, $validTypes)) $type = 'sales';

$typeLabels = [
    'sales'         => 'Sales Invoices',
    'sales_order'   => 'Sales Orders',
    'delivery_note' => 'Delivery Notes',
];
$typeIcons = [
    'sales'         => 'fa-file-invoice-dollar text-success',
    'sales_order'   => 'fa-cart-shopping text-primary',
    'delivery_note' => 'fa-truck text-warning',
];
$pageTitle = $typeLabels[$type];

// AJAX actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    $action = $_POST['action'] ?? '';

    if ($action === 'cancel') {
        try {
            Sales::cancel((int)$_POST['id'], $companyId);
            echo json_encode(['ok' => true, 'msg' => 'Document cancelled.']);
        } catch (Exception $e) {
            echo json_encode(['ok' => false, 'msg' => $e->getMessage()]);
        }
        exit;
    }

    if ($action === 'confirm') {
        try {
            Sales::confirm((int)$_POST['id'], $companyId);
            echo json_encode(['ok' => true, 'msg' => 'Invoice confirmed and journal posted.']);
        } catch (Exception $e) {
            echo json_encode(['ok' => false, 'msg' => $e->getMessage()]);
        }
        exit;
    }

    if ($action === 'convert_order') {
        try {
            $newId = Sales::convertOrder((int)$_POST['id'], $companyId, $_POST['target_type']);
            echo json_encode(['ok' => true, 'msg' => 'Converted successfully.', 'new_id' => $newId,
                              'redirect' => 'view.php?id=' . $newId]);
        } catch (Exception $e) {
            echo json_encode(['ok' => false, 'msg' => $e->getMessage()]);
        }
        exit;
    }

    echo json_encode(['ok' => false, 'msg' => 'Unknown action.']);
    exit;
}

// Filters & Pagination
$filters = [
    'from_date' => $_GET['from_date'] ?? date('Y-m-01'),
    'to_date'   => $_GET['to_date']   ?? date('Y-m-t'),
    'status'    => $_GET['status']    ?? '',
    'party_id'  => (int)($_GET['party_id'] ?? 0),
    'search'    => $_GET['search']    ?? '',
];
$page   = max(1, (int)($_GET['page'] ?? 1));
$result = Sales::getList($companyId, $type, $filters, $page);
$summary = Sales::getSummary($companyId, $filters['from_date'], $filters['to_date']);

// Load parties for dropdown
$parties = Database::fetchAll(
    "SELECT id, name, code FROM parties
     WHERE company_id=? AND party_type IN ('customer','both') AND is_active=1
     ORDER BY name",
    [$companyId]
);

include BASE_PATH . 'templates/header.php';
?>

<div class="page-header">
    <h1>
        <i class="fas <?= $typeIcons[$type] ?> me-2"></i><?= $pageTitle ?>
    </h1>
    <div class="d-flex gap-2">
        <!-- Type Switcher -->
        <div class="btn-group btn-group-sm no-print">
            <?php foreach ($typeLabels as $t => $lbl): ?>
            <a href="?type=<?= $t ?>" class="btn btn-<?= $type===$t?'primary':'outline-secondary' ?>">
                <?= $lbl ?>
            </a>
            <?php endforeach; ?>
        </div>
        <a href="<?= BASE_URL ?>modules/sales/create.php?type=<?= $type ?>" class="btn btn-primary btn-sm">
            <i class="fas fa-plus"></i> New
        </a>
    </div>
</div>

<!-- Summary Cards -->
<div class="row g-3 mb-3">
    <div class="col-md-3">
        <div class="summary-card blue">
            <div class="label">Invoices This Period</div>
            <div class="value"><?= $summary['sales']['count'] ?></div>
            <div class="text-muted small mt-1"><?= Currency::format($summary['sales']['amount'], $companyId) ?></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="summary-card red">
            <div class="label">Outstanding (Due)</div>
            <div class="value"><?= Currency::format($summary['sales']['due'], $companyId) ?></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="summary-card" style="border-left:4px solid #F59E0B">
            <div class="label">Open Orders</div>
            <div class="value"><?= $summary['sales_order']['count'] ?></div>
            <div class="text-muted small mt-1"><?= Currency::format($summary['sales_order']['amount'], $companyId) ?></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="summary-card red">
            <div class="label"><i class="fas fa-exclamation-circle me-1"></i>Overdue</div>
            <div class="value"><?= $summary['overdue'] ?></div>
            <div class="text-muted small mt-1">invoices past due</div>
        </div>
    </div>
</div>

<!-- Filters -->
<div class="card mb-3">
    <div class="card-body py-2">
        <form method="GET" class="row g-2 align-items-end">
            <input type="hidden" name="type" value="<?= $type ?>">
            <div class="col-md-2">
                <label class="form-label small mb-1">From</label>
                <input type="date" name="from_date" class="form-control form-control-sm"
                       value="<?= $filters['from_date'] ?>">
            </div>
            <div class="col-md-2">
                <label class="form-label small mb-1">To</label>
                <input type="date" name="to_date" class="form-control form-control-sm"
                       value="<?= $filters['to_date'] ?>">
            </div>
            <div class="col-md-2">
                <label class="form-label small mb-1">Customer</label>
                <select name="party_id" class="form-select form-select-sm">
                    <option value="">All Customers</option>
                    <?php foreach ($parties as $p): ?>
                    <option value="<?= $p['id'] ?>"
                            <?= $filters['party_id']===$p['id']?'selected':'' ?>>
                        <?= htmlspecialchars($p['name']) ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small mb-1">Status</label>
                <select name="status" class="form-select form-select-sm">
                    <option value="">All</option>
                    <?php foreach (['draft','confirmed','partial','paid','cancelled'] as $s): ?>
                    <option value="<?= $s ?>"
                            <?= $filters['status']===$s?'selected':'' ?>><?= ucfirst($s) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label small mb-1">Search</label>
                <input type="text" name="search" class="form-control form-control-sm"
                       placeholder="Invoice no, customer, narration..."
                       value="<?= htmlspecialchars($filters['search']) ?>">
            </div>
            <div class="col-auto">
                <button type="submit" class="btn btn-sm btn-primary">
                    <i class="fas fa-filter"></i>
                </button>
                <a href="?type=<?= $type ?>" class="btn btn-sm btn-outline-secondary ms-1">Reset</a>
            </div>
        </form>
    </div>
</div>

<!-- Table -->
<div class="card">
    <div class="card-body p-0">
        <table class="stmt-table">
            <thead>
                <tr>
                    <th style="width:130px">Voucher No</th>
                    <th style="width:100px">Date</th>
                    <th>Customer</th>
                    <?php if ($type === 'sales'): ?><th style="width:100px">Due Date</th><?php endif; ?>
                    <th style="width:110px" class="text-end">Amount</th>
                    <?php if ($type === 'sales'): ?>
                    <th style="width:110px" class="text-end">Balance Due</th>
                    <?php endif; ?>
                    <th style="width:90px" class="text-center">Status</th>
                    <th style="width:110px" class="text-center">Actions</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($result['rows'])): ?>
            <tr><td colspan="8" class="text-center py-4 text-muted">No records found.</td></tr>
            <?php else: ?>
            <?php foreach ($result['rows'] as $row): ?>
            <?php
                $isOverdue = $type === 'sales'
                    && !in_array($row['status'],['paid','cancelled'])
                    && !empty($row['due_date'])
                    && $row['due_date'] < date('Y-m-d');
                $statusColors = [
                    'draft'     => 'secondary',
                    'confirmed' => 'primary',
                    'partial'   => 'warning',
                    'paid'      => 'success',
                    'cancelled' => 'danger',
                    'returned'  => 'dark',
                ];
            ?>
            <tr class="<?= $isOverdue ? 'table-danger' : '' ?>">
                <td>
                    <a href="<?= BASE_URL ?>modules/sales/view.php?id=<?= $row['id'] ?>" class="fw-medium text-decoration-none">
                        <?= htmlspecialchars($row['voucher_no']) ?>
                    </a>
                </td>
                <td><?= date('d M Y', strtotime($row['invoice_date'])) ?></td>
                <td>
                    <?= htmlspecialchars($row['party_name']) ?>
                    <?php if ($row['party_phone']): ?>
                    <small class="text-muted d-block"><?= htmlspecialchars($row['party_phone']) ?></small>
                    <?php endif; ?>
                </td>
                <?php if ($type === 'sales'): ?>
                <td class="<?= $isOverdue ? 'text-danger fw-bold' : '' ?>">
                    <?= $row['due_date'] ? date('d M Y', strtotime($row['due_date'])) : '—' ?>
                    <?php if ($isOverdue): ?> <small>(Overdue)</small><?php endif; ?>
                </td>
                <?php endif; ?>
                <td class="text-end fw-medium"><?= Currency::format($row['grand_total'], $companyId) ?></td>
                <?php if ($type === 'sales'): ?>
                <td class="text-end <?= $row['balance_due'] > 0 ? 'text-danger' : 'text-success' ?>">
                    <?= Currency::format($row['balance_due'], $companyId) ?>
                </td>
                <?php endif; ?>
                <td class="text-center">
                    <span class="badge bg-<?= $statusColors[$row['status']] ?? 'secondary' ?>">
                        <?= ucfirst($row['status']) ?>
                    </span>
                </td>
                <td class="text-center">
                    <div class="btn-group btn-group-sm">
                        <a href="<?= BASE_URL ?>modules/sales/view.php?id=<?= $row['id'] ?>" class="btn btn-outline-primary btn-xs"
                           title="View"><i class="fas fa-eye"></i></a>
                        <?php if ($row['status'] === 'draft'): ?>
                        <button class="btn btn-outline-success btn-xs"
                                onclick="confirmAction('index.php?type=<?= $type ?>',
                                {action:'confirm',id:<?= $row['id'] ?>},
                                'Confirm and post journal entry?',
                                ()=>location.reload())"
                                title="Confirm">
                            <i class="fas fa-check"></i>
                        </button>
                        <?php endif; ?>
                        <?php if ($type === 'sales_order' && $row['status'] !== 'cancelled'): ?>
                        <button class="btn btn-outline-warning btn-xs"
                                onclick="convertOrder(<?= $row['id'] ?>, 'delivery_note')"
                                title="To Delivery Note">
                            <i class="fas fa-truck"></i>
                        </button>
                        <button class="btn btn-outline-success btn-xs"
                                onclick="convertOrder(<?= $row['id'] ?>, 'sales')"
                                title="To Invoice">
                            <i class="fas fa-file-invoice"></i>
                        </button>
                        <?php endif; ?>
                        <?php if (!in_array($row['status'], ['paid','cancelled'])): ?>
                        <button class="btn btn-outline-danger btn-xs"
                                onclick="confirmAction('index.php?type=<?= $type ?>',
                                {action:'cancel',id:<?= $row['id'] ?>},
                                'Cancel this document?',
                                ()=>location.reload())"
                                title="Cancel">
                            <i class="fas fa-ban"></i>
                        </button>
                        <?php endif; ?>
                    </div>
                </td>
            </tr>
            <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
            <?php if (!empty($result['rows'])): ?>
            <tfoot>
                <tr>
                    <td colspan="<?= $type==='sales' ? 4 : 3 ?>" class="text-end">
                        Page <?= $result['page'] ?> of <?= $result['total_pages'] ?>
                        (<?= $result['total'] ?> records)
                    </td>
                    <td class="text-end fw-bold">
                        <?= Currency::format(array_sum(array_column($result['rows'], 'grand_total')), $companyId) ?>
                    </td>
                    <?php if ($type === 'sales'): ?>
                    <td class="text-end fw-bold text-danger">
                        <?= Currency::format(array_sum(array_column($result['rows'], 'balance_due')), $companyId) ?>
                    </td>
                    <?php endif; ?>
                    <td colspan="2"></td>
                </tr>
            </tfoot>
            <?php endif; ?>
        </table>
    </div>
</div>

<!-- Pagination -->
<?php if ($result['total_pages'] > 1): ?>
<nav class="mt-3">
    <ul class="pagination pagination-sm justify-content-center">
        <?php for ($p = 1; $p <= $result['total_pages']; $p++): ?>
        <li class="page-item <?= $p===$result['page']?'active':'' ?>">
            <a class="page-link" href="?type=<?= $type ?>&<?= http_build_query(array_merge($filters, ['page'=>$p])) ?>">
                <?= $p ?>
            </a>
        </li>
        <?php endfor; ?>
    </ul>
</nav>
<?php endif; ?>

<script>
function convertOrder(id, targetType) {
    const label = targetType === 'delivery_note' ? 'Delivery Note' : 'Sales Invoice';
    if (!confirm('Convert this order to a ' + label + '?')) return;
    fetch('<?= BASE_URL ?>modules/sales/index.php?type=<?= $type ?>', {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: new URLSearchParams({action: 'convert_order', id, target_type: targetType})
    })
    .then(r => r.json())
    .then(res => {
        showToast(res.msg, res.ok ? 'success' : 'danger');
        if (res.ok && res.redirect) setTimeout(() => location.href = res.redirect, 800);
    });
}
</script>

<?php include BASE_PATH . 'templates/footer.php'; ?>
