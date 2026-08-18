<?php
require_once '../../config/config.php';
require_once '../../core/Database.php';
require_once '../../core/Auth.php';
require_once '../../core/Currency.php';
require_once '../../core/Company.php';
require_once 'JournalEntry.php';

Auth::check();
$companyId = Auth::companyId();

$filters = [
    'from_date'    => $_GET['from_date']    ?? date('Y-m-01'),
    'to_date'      => $_GET['to_date']      ?? date('Y-m-t'),
    'voucher_type' => $_GET['voucher_type'] ?? '',
    'status'       => $_GET['status']       ?? '',
    'party_id'     => (int)($_GET['party_id'] ?? 0) ?: null,
    'search'       => $_GET['search']       ?? '',
];
$page   = max(1, (int)($_GET['page'] ?? 1));
$result = JournalEntry::getList($companyId, $filters, $page);

// Load parties for filter dropdown
$parties = Database::fetchAll(
    "SELECT id, name FROM parties WHERE company_id=? AND is_active=1 ORDER BY name LIMIT 200",
    [$companyId]
);

include '../../templates/header.php';
?>

<div class="page-header d-flex justify-content-between align-items-center">
    <h1>Journal Entries</h1>
    <div class="d-flex gap-2">
        <a href="create.php" class="btn btn-primary">
            <i class="fas fa-plus"></i> New Entry
        </a>
        <a href="create.php?type=PV" class="btn btn-outline-danger">Payment Voucher</a>
        <a href="create.php?type=RV" class="btn btn-outline-success">Receipt Voucher</a>
        <a href="create.php?type=BPV" class="btn btn-outline-warning">Bank Payment</a>
        <a href="create.php?type=BRV" class="btn btn-outline-info">Bank Receipt</a>
    </div>
</div>

<!-- Filters -->
<div class="card mb-3">
    <div class="card-body py-2">
        <form method="GET" class="row g-2 align-items-end">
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
                <label class="form-label small mb-1">Type</label>
                <select name="voucher_type" class="form-select form-select-sm">
                    <option value="">All Types</option>
                    <?php foreach (['JV','PV','RV','BPV','BRV','CV','OR'] as $t): ?>
                    <option value="<?= $t ?>"
                            <?= $filters['voucher_type']===$t ? 'selected':'' ?>>
                        <?= $t ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small mb-1">Status</label>
                <select name="status" class="form-select form-select-sm">
                    <option value="">All</option>
                    <option value="draft"    <?= $filters['status']==='draft'    ?'selected':'' ?>>Draft</option>
                    <option value="posted"   <?= $filters['status']==='posted'   ?'selected':'' ?>>Posted</option>
                    <option value="reversed" <?= $filters['status']==='reversed' ?'selected':'' ?>>Reversed</option>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small mb-1">Party</label>
                <select name="party_id" class="form-select form-select-sm">
                    <option value="">All Parties</option>
                    <?php foreach ($parties as $p): ?>
                    <option value="<?= $p['id'] ?>" <?= $filters['party_id']==$p['id']?'selected':'' ?>>
                        <?= htmlspecialchars($p['name']) ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small mb-1">Search</label>
                <input type="text" name="search" class="form-control form-control-sm"
                       placeholder="Voucher no, party..."
                       value="<?= htmlspecialchars($filters['search']) ?>">
            </div>
            <div class="col-auto">
                <button type="submit" class="btn btn-sm btn-primary">Filter</button>
                <a href="index.php" class="btn btn-sm btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div>
</div>

<!-- Summary Cards -->
<div class="row g-3 mb-3">
    <?php
    $totDr = array_sum(array_column($result['rows'], 'total_debit'));
    $totCr = array_sum(array_column($result['rows'], 'total_credit'));
    ?>
    <div class="col-md-3">
        <div class="card border-0 bg-primary text-white">
            <div class="card-body py-2">
                <div class="small opacity-75">Total Entries</div>
                <div class="fs-4 fw-bold"><?= number_format($result['total']) ?></div>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card border-0 bg-success text-white">
            <div class="card-body py-2">
                <div class="small opacity-75">Total Debit</div>
                <div class="fs-5 fw-bold"><?= Currency::format($totDr, $companyId) ?></div>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card border-0 bg-danger text-white">
            <div class="card-body py-2">
                <div class="small opacity-75">Total Credit</div>
                <div class="fs-5 fw-bold"><?= Currency::format($totCr, $companyId) ?></div>
            </div>
        </div>
    </div>
</div>

<!-- Entries Table -->
<div class="card">
    <div class="table-responsive">
        <table class="table table-hover mb-0">
            <thead class="table-dark">
                <tr>
                    <th>Voucher No</th>
                    <th>Type</th>
                    <th>Date</th>
                    <th>Party</th>
                    <th>Narration</th>
                    <th class="text-end">Debit</th>
                    <th class="text-end">Credit</th>
                    <th class="text-center">Status</th>
                    <th class="text-center">Actions</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($result['rows'])): ?>
                <tr><td colspan="9" class="text-center text-muted py-4">No entries found.</td></tr>
            <?php else: ?>
                <?php foreach ($result['rows'] as $je): ?>
                <?php
                    $statusClass = match($je['status']) {
                        'posted'   => 'bg-success',
                        'draft'    => 'bg-warning text-dark',
                        'reversed' => 'bg-secondary',
                        default    => 'bg-light text-dark',
                    };
                ?>
                <tr>
                    <td>
                        <a href="view.php?id=<?= $je['id'] ?>" class="fw-semibold text-decoration-none">
                            <?= htmlspecialchars($je['voucher_no']) ?>
                        </a>
                    </td>
                    <td><span class="badge bg-info text-dark"><?= $je['voucher_type'] ?></span></td>
                    <td><?= date('d M Y', strtotime($je['entry_date'])) ?></td>
                    <td class="small">
                        <?php if (!empty($je['party_name'])): ?>
                        <a href="?party_id=<?= $je['party_id'] ?>" class="text-decoration-none">
                            <i class="fas fa-user me-1 text-muted"></i><?= htmlspecialchars($je['party_name']) ?>
                        </a>
                        <?php else: ?>
                        <span class="text-muted">—</span>
                        <?php endif; ?>
                    </td>
                    <td class="text-muted small" style="max-width:200px">
                        <?= htmlspecialchars(substr($je['narration'] ?? '', 0, 50)) ?>
                    </td>
                    <td class="text-end"><?= Currency::format($je['total_debit'], $companyId) ?></td>
                    <td class="text-end"><?= Currency::format($je['total_credit'], $companyId) ?></td>
                    <td class="text-center">
                        <span class="badge <?= $statusClass ?>"><?= ucfirst($je['status']) ?></span>
                    </td>
                    <td class="text-center">
                        <a href="view.php?id=<?= $je['id'] ?>" class="btn btn-xs btn-outline-primary" title="View">
                            <i class="fas fa-eye"></i>
                        </a>
                        <?php if ($je['status'] === 'draft'): ?>
                        <a href="edit.php?id=<?= $je['id'] ?>" class="btn btn-xs btn-outline-warning" title="Edit">
                            <i class="fas fa-edit"></i>
                        </a>
                        <button onclick="postEntry(<?= $je['id'] ?>)" class="btn btn-xs btn-outline-success" title="Post">
                            <i class="fas fa-check"></i>
                        </button>
                        <?php endif; ?>
                        <?php if ($je['status'] === 'posted' && !$je['reversed_by']): ?>
                        <button onclick="reverseEntry(<?= $je['id'] ?>)" class="btn btn-xs btn-outline-secondary" title="Reverse">
                            <i class="fas fa-undo"></i>
                        </button>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>

    <!-- Pagination -->
    <?php if ($result['total_pages'] > 1): ?>
    <div class="card-footer d-flex justify-content-between align-items-center">
        <small class="text-muted">
            Showing <?= ($page-1)*$result['per_page']+1 ?>–<?= min($page*$result['per_page'], $result['total']) ?>
            of <?= $result['total'] ?> entries
        </small>
        <nav>
            <ul class="pagination pagination-sm mb-0">
                <?php for ($p = 1; $p <= $result['total_pages']; $p++): ?>
                <li class="page-item <?= $p===$page?'active':'' ?>">
                    <a class="page-link" href="?<?= http_build_query(array_merge($_GET,['page'=>$p])) ?>">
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
function postEntry(id) {
    if (!confirm('Post this entry? It cannot be edited after posting.')) return;
    fetch('actions.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: new URLSearchParams({ action: 'post', id })
    })
    .then(r => r.json())
    .then(res => {
        if (res.ok) location.reload();
        else alert(res.msg);
    });
}

function reverseEntry(id) {
    const date = prompt('Reversal date (YYYY-MM-DD):', new Date().toISOString().slice(0,10));
    if (!date) return;
    fetch('actions.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: new URLSearchParams({ action: 'reverse', id, date })
    })
    .then(r => r.json())
    .then(res => {
        if (res.ok) location.reload();
        else alert(res.msg);
    });
}
</script>

<?php include '../../templates/footer.php'; ?>