<?php
/**
 * modules/fixed_assets/index.php
 * Fixed Asset Register — uses actual DB schema
 */
require_once '../../config/config.php';
require_once 'FixedAsset.php';

Auth::check();
$companyId = Auth::companyId();
$pageTitle = 'Fixed Asset Register';

$filters = [
    'search'      => trim($_GET['search'] ?? ''),
    'status'      => $_GET['status'] ?? '',
    'category_id' => (int)($_GET['category_id'] ?? 0),
];
$page    = max(1, (int)($_GET['page'] ?? 1));
$perPage = 25;

$result = FixedAsset::getList($companyId, $filters, $page, $perPage);
$assets = $result['data'];
$total  = $result['total'];
$pages  = ceil(max($total, 1) / $perPage);
$stats  = FixedAsset::getSummaryStats($companyId);

$categories = Database::fetchAll(
    "SELECT id, name FROM asset_categories WHERE company_id=? ORDER BY name",
    [$companyId]
);

include BASE_PATH . 'templates/header.php';
?>

<div class="page-header">
    <h1><i class="fas fa-building me-2 text-info"></i>Fixed Asset Register</h1>
    <div class="d-flex gap-2">
        <a href="create.php" class="btn btn-primary">
            <i class="fas fa-plus me-1"></i>Add Asset
        </a>
        <a href="depreciation.php" class="btn btn-warning text-white">
            <i class="fas fa-calculator me-1"></i>Run Depreciation
        </a>
        <a href="schedule.php" class="btn btn-outline-info">
            <i class="fas fa-calendar-alt me-1"></i>Schedule
        </a>
    </div>
</div>

<!-- Summary Cards -->
<div class="row g-3 mb-4">
    <div class="col-md-3">
        <div class="summary-card blue">
            <div class="label"><i class="fas fa-building me-1"></i>Total Assets</div>
            <div class="value"><?= number_format($stats['total_assets'] ?? 0) ?></div>
            <div class="text-muted small mt-1"><?= $stats['active_count'] ?? 0 ?> active · <?= $stats['fully_dep_count'] ?? 0 ?> fully dep.</div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="summary-card">
            <div class="label">Original Cost</div>
            <div class="value" style="font-size:16px"><?= Currency::format((float)($stats['total_cost']??0), $companyId) ?></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="summary-card red">
            <div class="label">Accumulated Dep.</div>
            <div class="value" style="font-size:16px"><?= Currency::format((float)($stats['total_dep']??0), $companyId) ?></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="summary-card green">
            <div class="label">Net Book Value</div>
            <div class="value" style="font-size:16px"><?= Currency::format((float)($stats['total_book_value']??0), $companyId) ?></div>
        </div>
    </div>
</div>

<!-- Filter Bar -->
<div class="card mb-3">
    <div class="card-body py-2">
        <form method="get" class="row g-2 align-items-end">
            <div class="col-md-4">
                <input type="text" name="search" class="form-control form-control-sm"
                       placeholder="Asset name or code..." value="<?= htmlspecialchars($filters['search']) ?>">
            </div>
            <div class="col-md-3">
                <select name="category_id" class="form-select form-select-sm">
                    <option value="">All Categories</option>
                    <?php foreach ($categories as $cat): ?>
                    <option value="<?= $cat['id'] ?>" <?= $filters['category_id']==$cat['id']?'selected':'' ?>>
                        <?= htmlspecialchars($cat['name']) ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <select name="status" class="form-select form-select-sm">
                    <option value="">All Status</option>
                    <option value="active"            <?= $filters['status']==='active'?'selected':'' ?>>Active</option>
                    <option value="disposed"          <?= $filters['status']==='disposed'?'selected':'' ?>>Disposed</option>
                    <option value="fully_depreciated" <?= $filters['status']==='fully_depreciated'?'selected':'' ?>>Fully Depreciated</option>
                </select>
            </div>
            <div class="col-md-3">
                <button class="btn btn-primary btn-sm"><i class="fas fa-search me-1"></i>Filter</button>
                <a href="?" class="btn btn-outline-secondary btn-sm">Reset</a>
            </div>
        </form>
    </div>
</div>

<!-- Asset Table -->
<div class="card">
    <div class="table-responsive">
        <table class="stmt-table">
            <thead>
                <tr>
                    <th>Asset Code</th>
                    <th>Asset Name</th>
                    <th>Category</th>
                    <th>Purchase Date</th>
                    <th class="text-end">Cost</th>
                    <th class="text-end">Acc. Dep.</th>
                    <th class="text-end">Book Value</th>
                    <th>Method</th>
                    <th>Life (Yrs)</th>
                    <th>Status</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($assets)): ?>
                <tr>
                    <td colspan="11" class="text-center text-muted py-5">
                        <i class="fas fa-building fa-2x mb-2 text-muted d-block"></i>
                        No assets found. <a href="create.php">Add first fixed asset →</a>
                    </td>
                </tr>
                <?php else: ?>
                <?php foreach ($assets as $asset): ?>
                <?php
                    $depPct = (float)$asset['purchase_cost'] > 0
                              ? round((float)$asset['accumulated_dep'] / (float)$asset['purchase_cost'] * 100, 1)
                              : 0;
                    $sc = match($asset['status'] ?? 'active') {
                        'active'           => 'success',
                        'disposed'         => 'secondary',
                        'fully_depreciated'=> 'warning',
                        default            => 'secondary'
                    };
                    $methodShort = FixedAsset::methodShort($asset['depreciation_method'] ?? 'straight_line');
                ?>
                <tr>
                    <td><code><?= htmlspecialchars($asset['asset_code']) ?></code></td>
                    <td>
                        <a href="view.php?id=<?= $asset['id'] ?>" class="fw-semibold text-decoration-none">
                            <?= htmlspecialchars($asset['name']) ?>
                        </a>
                    </td>
                    <td class="small"><?= htmlspecialchars($asset['category_name'] ?? '—') ?></td>
                    <td class="small"><?= date('d M Y', strtotime($asset['purchase_date'])) ?></td>
                    <td class="text-end"><?= Currency::format((float)$asset['purchase_cost'], $companyId) ?></td>
                    <td class="text-end text-danger">
                        <?= Currency::format((float)$asset['accumulated_dep'], $companyId) ?>
                        <div style="font-size:10px" class="text-muted"><?= $depPct ?>%</div>
                    </td>
                    <td class="text-end fw-semibold text-<?= (float)$asset['current_value'] > 0 ? 'success':'danger' ?>">
                        <?= Currency::format((float)$asset['current_value'], $companyId) ?>
                    </td>
                    <td><span class="badge bg-info text-dark"><?= $methodShort ?></span></td>
                    <td class="text-center"><?= number_format((float)$asset['useful_life_years'], 0) ?></td>
                    <td><span class="badge bg-<?= $sc ?>"><?= ucfirst(str_replace('_',' ',$asset['status'] ?? 'active')) ?></span></td>
                    <td>
                        <a href="view.php?id=<?= $asset['id'] ?>" class="btn btn-xs btn-outline-primary" title="View"><i class="fas fa-eye"></i></a>
                        <a href="depreciation.php?asset_id=<?= $asset['id'] ?>" class="btn btn-xs btn-outline-warning" title="Depreciate"><i class="fas fa-calculator"></i></a>
                        <a href="schedule.php?asset_id=<?= $asset['id'] ?>" class="btn btn-xs btn-outline-info" title="Schedule"><i class="fas fa-calendar-alt"></i></a>
                        <?php if ($asset['status'] === 'active'): ?>
                        <a href="disposal.php?asset_id=<?= $asset['id'] ?>" class="btn btn-xs btn-outline-danger" title="Dispose"><i class="fas fa-times-circle"></i></a>
                        <?php endif; ?>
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
        <nav><ul class="pagination pagination-sm mb-0">
            <?php for ($p=1;$p<=$pages;$p++): ?>
            <li class="page-item <?= $p==$page?'active':'' ?>">
                <a class="page-link" href="?page=<?=$p?>&search=<?=urlencode($filters['search'])?>&status=<?=$filters['status']?>"><?= $p ?></a>
            </li>
            <?php endfor; ?>
        </ul></nav>
    </div>
    <?php endif; ?>
</div>

<?php include BASE_PATH . 'templates/footer.php'; ?>
