<?php
/**
 * modules/fixed_assets/view.php
 * View Fixed Asset Detail — real DB schema
 */
require_once '../../config/config.php';
require_once 'FixedAsset.php';

Auth::check();
$companyId = Auth::companyId();
$id    = (int)($_GET['id'] ?? 0);
$asset = FixedAsset::find($id, $companyId);
if (!$asset) { header('Location: index.php'); exit; }

$pageTitle = 'Asset: ' . $asset['name'];
$schedule  = FixedAsset::getSchedule($asset);
$annDep    = FixedAsset::calculateDepreciation($asset);

$cost    = (float)$asset['purchase_cost'];
$accDep  = (float)$asset['accumulated_dep'];
$bookVal = (float)$asset['current_value'];
$salvage = (float)$asset['salvage_value'];
$depPct  = $cost > 0 ? round($accDep / $cost * 100, 1) : 0;

// Approximate depreciation log from journal entries related to this asset
// (real system would join journal_entries — show placeholder for now)
$depLogs = [];

include BASE_PATH . 'templates/header.php';
?>

<div class="page-header no-print">
    <h1><i class="fas fa-building me-2 text-info"></i><?= htmlspecialchars($asset['name']) ?></h1>
    <div class="d-flex gap-2">
        <a href="index.php" class="btn btn-outline-secondary btn-sm"><i class="fas fa-arrow-left"></i> Register</a>
        <a href="depreciation.php?asset_id=<?= $id ?>" class="btn btn-warning text-white btn-sm"><i class="fas fa-calculator"></i> Depreciate</a>
        <a href="schedule.php?asset_id=<?= $id ?>" class="btn btn-outline-info btn-sm"><i class="fas fa-calendar-alt"></i> Schedule</a>
        <?php if ($asset['status'] === 'active'): ?>
        <a href="disposal.php?asset_id=<?= $id ?>" class="btn btn-outline-danger btn-sm"><i class="fas fa-times-circle"></i> Dispose</a>
        <?php endif; ?>
        <button onclick="window.print()" class="btn btn-outline-secondary btn-sm"><i class="fas fa-print"></i></button>
    </div>
</div>

<!-- Status Banner -->
<div class="alert alert-<?= $asset['status']==='active'?'success':($asset['status']==='fully_depreciated'?'warning':'secondary') ?> py-2 d-flex align-items-center gap-3">
    <span class="badge bg-<?= $asset['status']==='active'?'success':($asset['status']==='fully_depreciated'?'warning text-dark':'secondary') ?> fs-6">
        <?= ucfirst(str_replace('_',' ',$asset['status'])) ?>
    </span>
    <strong><?= htmlspecialchars($asset['asset_code']) ?></strong>
    <span class="text-muted small">Category: <?= htmlspecialchars($asset['category_name'] ?? '—') ?></span>
    <span class="text-muted small">Method: <?= FixedAsset::methodShort($asset['depreciation_method']) ?> · <?= $asset['useful_life_years'] ?> Years</span>
</div>

<!-- KPI Cards -->
<div class="row g-3 mb-4">
    <div class="col-md-3">
        <div class="summary-card">
            <div class="label">Original Cost</div>
            <div class="value" style="font-size:18px"><?= Currency::format($cost, $companyId) ?></div>
            <div class="text-muted small"><?= date('d M Y', strtotime($asset['purchase_date'])) ?></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="summary-card red">
            <div class="label">Accumulated Dep.</div>
            <div class="value" style="font-size:18px"><?= Currency::format($accDep, $companyId) ?></div>
            <div class="text-muted small"><?= $depPct ?>% of cost</div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="summary-card green">
            <div class="label">Net Book Value</div>
            <div class="value" style="font-size:18px"><?= Currency::format($bookVal, $companyId) ?></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="summary-card blue">
            <div class="label">Annual Dep. (Year 1)</div>
            <div class="value" style="font-size:18px"><?= Currency::format($annDep, $companyId) ?></div>
        </div>
    </div>
</div>

<!-- Depreciation Progress -->
<div class="card mb-3">
    <div class="card-body py-3">
        <div class="d-flex justify-content-between mb-1">
            <span class="small text-muted">Depreciation Progress</span>
            <span class="small fw-semibold"><?= $depPct ?>%</span>
        </div>
        <div class="progress" style="height:14px">
            <div class="progress-bar bg-<?= $depPct>80?'danger':($depPct>50?'warning':'success') ?>"
                 style="width:<?= $depPct ?>%"></div>
        </div>
        <div class="d-flex justify-content-between mt-1">
            <span class="small text-muted">Salvage: <?= Currency::format($salvage, $companyId) ?></span>
            <span class="small text-muted">Last Dep.: <?= $asset['last_dep_date'] ? date('d M Y', strtotime($asset['last_dep_date'])) : 'Never' ?></span>
        </div>
    </div>
</div>

<!-- Asset Details Table -->
<div class="row g-3 mb-3">
    <div class="col-md-6">
        <div class="card h-100">
            <div class="card-header"><strong>Asset Details</strong></div>
            <div class="card-body">
                <table class="table table-sm mb-0">
                    <tr><th width="40%">Asset Code</th><td><code><?= htmlspecialchars($asset['asset_code']) ?></code></td></tr>
                    <tr><th>Category</th><td><?= htmlspecialchars($asset['category_name'] ?? '—') ?></td></tr>
                    <tr><th>Purchase Date</th><td><?= date('d M Y', strtotime($asset['purchase_date'])) ?></td></tr>
                    <tr><th>Useful Life</th><td><?= $asset['useful_life_years'] ?> years</td></tr>
                    <tr><th>Dep. Method</th><td><span class="badge bg-info text-dark"><?= FixedAsset::methodLabel($asset['depreciation_method']) ?></span></td></tr>
                    <tr><th>Salvage Value</th><td><?= Currency::format($salvage, $companyId) ?></td></tr>
                    <?php if ($asset['notes']): ?>
                    <tr><th>Notes</th><td class="small text-muted"><?= nl2br(htmlspecialchars($asset['notes'])) ?></td></tr>
                    <?php endif; ?>
                    <?php if ($asset['disposal_date']): ?>
                    <tr class="table-warning"><th>Disposed On</th><td><?= date('d M Y', strtotime($asset['disposal_date'])) ?> @ <?= Currency::format((float)$asset['disposal_value'], $companyId) ?></td></tr>
                    <?php endif; ?>
                </table>
            </div>
        </div>
    </div>
    <div class="col-md-6">
        <div class="card h-100">
            <div class="card-header"><strong>Quick Actions</strong></div>
            <div class="card-body">
                <div class="d-grid gap-2">
                    <a href="depreciation.php?asset_id=<?= $id ?>" class="btn btn-warning text-dark">
                        <i class="fas fa-calculator me-2"></i>Run Depreciation
                    </a>
                    <a href="schedule.php?asset_id=<?= $id ?>" class="btn btn-outline-info">
                        <i class="fas fa-calendar-alt me-2"></i>View Full Schedule
                    </a>
                    <?php if ($asset['status'] === 'active'): ?>
                    <a href="disposal.php?asset_id=<?= $id ?>" class="btn btn-outline-danger">
                        <i class="fas fa-times-circle me-2"></i>Dispose / Sell This Asset
                    </a>
                    <?php endif; ?>
                    <button onclick="window.print()" class="btn btn-outline-secondary">
                        <i class="fas fa-print me-2"></i>Print Asset Card
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Depreciation Schedule (first 10 years) -->
<div class="card">
    <div class="card-header d-flex justify-content-between">
        <strong>Depreciation Schedule</strong>
        <a href="schedule.php?asset_id=<?= $id ?>" class="btn btn-xs btn-outline-info">View Full →</a>
    </div>
    <div class="table-responsive">
        <table class="stmt-table">
            <thead>
                <tr>
                    <th>Period</th>
                    <th class="text-end">Opening Value</th>
                    <th class="text-end">Depreciation</th>
                    <th class="text-end">Accum. Dep.</th>
                    <th class="text-end">Closing (Book) Value</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach (array_slice($schedule, 0, 10) as $row): ?>
                <tr>
                    <td><?= htmlspecialchars($row['period']) ?></td>
                    <td class="text-end"><?= Currency::format($row['opening_value'], $companyId) ?></td>
                    <td class="text-end text-danger"><?= Currency::format($row['depreciation'], $companyId) ?></td>
                    <td class="text-end"><?= Currency::format($row['accum_dep'], $companyId) ?></td>
                    <td class="text-end fw-semibold"><?= Currency::format($row['closing_value'], $companyId) ?></td>
                </tr>
                <?php endforeach; ?>
                <?php if (count($schedule) > 10): ?>
                <tr class="table-info">
                    <td colspan="5" class="text-center small">
                        ... <?= count($schedule)-10 ?> more years.
                        <a href="schedule.php?asset_id=<?= $id ?>">View full schedule →</a>
                    </td>
                </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php include BASE_PATH . 'templates/footer.php'; ?>
