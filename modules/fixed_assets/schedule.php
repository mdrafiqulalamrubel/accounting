<?php
/**
 * modules/fixed_assets/schedule.php
 * Full Depreciation Schedule for one or all assets
 */
require_once '../../config/config.php';
require_once 'FixedAsset.php';

Auth::check();
$companyId = Auth::companyId();
$assetId   = (int)($_GET['asset_id'] ?? 0);
$pageTitle = 'Depreciation Schedule';

if ($assetId) {
    $asset = FixedAsset::find($assetId, $companyId);
    if (!$asset) { header('Location: index.php'); exit; }
    $schedule  = FixedAsset::getSchedule($asset);
    $pageTitle = 'Depreciation Schedule — ' . $asset['name'];
}

$assets = Database::fetchAll(
    "SELECT id, asset_code, name FROM fixed_assets WHERE company_id=? AND status='active' ORDER BY name",
    [$companyId]
);

include BASE_PATH . 'templates/header.php';
?>

<div class="page-header">
    <h1><i class="fas fa-calendar-alt me-2 text-info"></i>Depreciation Schedule</h1>
    <div class="d-flex gap-2">
        <?php if ($assetId): ?>
        <a href="view.php?id=<?= $assetId ?>" class="btn btn-outline-secondary btn-sm"><i class="fas fa-arrow-left"></i> Back to Asset</a>
        <?php else: ?>
        <a href="index.php" class="btn btn-outline-secondary btn-sm"><i class="fas fa-arrow-left"></i> Asset Register</a>
        <?php endif; ?>
        <button onclick="window.print()" class="btn btn-outline-secondary btn-sm"><i class="fas fa-print"></i> Print</button>
    </div>
</div>

<!-- Asset Selection -->
<div class="card mb-3 no-print">
    <div class="card-body py-2">
        <form method="get" class="row g-2 align-items-end">
            <div class="col-md-4">
                <label class="form-label small">Select Asset</label>
                <select name="asset_id" class="form-select form-select-sm">
                    <option value="">— Select Asset —</option>
                    <?php foreach ($assets as $a): ?>
                    <option value="<?= $a['id'] ?>" <?= $assetId==$a['id']?'selected':'' ?>>
                        <?= htmlspecialchars($a['asset_code'] . ' — ' . $a['name']) ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <button class="btn btn-primary btn-sm w-100">Show Schedule</button>
            </div>
        </form>
    </div>
</div>

<?php if ($assetId && isset($asset)): ?>

<!-- Asset Header -->
<div class="card mb-3">
    <div class="card-body">
        <div class="row">
            <div class="col-md-6">
                <h5 class="fw-bold"><?= htmlspecialchars($asset['name']) ?></h5>
                <div class="text-muted small">Code: <?= htmlspecialchars($asset['asset_code']) ?> | Category: <?= htmlspecialchars($asset['category_name']??'—') ?></div>
            </div>
            <div class="col-md-6">
                <div class="row text-center">
                    <div class="col-4">
                        <div class="small text-muted">Purchase Cost</div>
                        <div class="fw-bold"><?= Currency::format((float)$asset['purchase_cost'], $companyId) ?></div>
                    </div>
                    <div class="col-4">
                        <div class="small text-muted">Method / Rate</div>
                        <div class="fw-bold"><?= FixedAsset::methodShort($asset['depreciation_method']) ?> / <?= $asset['useful_life_years'] ?> yrs</div>
                    </div>
                    <div class="col-4">
                        <div class="small text-muted">Salvage Value</div>
                        <div class="fw-bold"><?= Currency::format((float)$asset['salvage_value'], $companyId) ?></div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Schedule Table -->
<div class="card">
    <div class="card-header"><strong>Full Depreciation Schedule</strong> (<?= count($schedule) ?> years)</div>
    <div class="table-responsive">
        <table class="stmt-table">
            <thead>
                <tr>
                    <th>Year</th>
                    <th>Period</th>
                    <th class="text-end">Opening Value</th>
                    <th class="text-end">Depreciation for Year</th>
                    <th class="text-end">Accumulated Dep.</th>
                    <th class="text-end">Closing (Book) Value</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                <?php
                $totalDep  = 0;
                $postedDep = (float)$asset['accumulated_dep'];
                foreach ($schedule as $row):
                    $totalDep += $row['depreciation'];
                    $isPosted  = $totalDep <= $postedDep;
                ?>
                <tr class="<?= $isPosted ? 'table-success' : '' ?>">
                    <td><span class="badge bg-<?= $isPosted?'success':'light text-dark' ?>"><?= $row['year'] ?></span></td>
                    <td><?= htmlspecialchars($row['period']) ?></td>
                    <td class="text-end"><?= Currency::format($row['opening_value'], $companyId) ?></td>
                    <td class="text-end text-danger fw-semibold"><?= Currency::format($row['depreciation'], $companyId) ?></td>
                    <td class="text-end"><?= Currency::format($row['accum_dep'], $companyId) ?></td>
                    <td class="text-end fw-bold"><?= Currency::format($row['closing_value'], $companyId) ?></td>
                    <td>
                        <?php if ($isPosted): ?>
                        <span class="badge bg-success"><i class="fas fa-check me-1"></i>Posted</span>
                        <?php else: ?>
                        <span class="badge bg-secondary">Pending</span>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
            <tfoot>
                <tr class="table-dark">
                    <td colspan="3" class="text-end fw-bold">Total:</td>
                    <td class="text-end fw-bold"><?= Currency::format($totalDep, $companyId) ?></td>
                    <td colspan="2"></td>
                    <td></td>
                </tr>
            </tfoot>
        </table>
    </div>
    <div class="card-footer small text-muted">
        <i class="fas fa-circle text-success me-1"></i>Green rows = Depreciation already posted
        &nbsp;|&nbsp; Method: <?= FixedAsset::methodShort($asset['depreciation_method']) ?> / Useful life: <?= $asset['useful_life_years'] ?> years
    </div>
</div>

<?php else: ?>
<div class="card">
    <div class="card-body text-center py-5 text-muted">
        <i class="fas fa-calendar-alt fa-3x mb-3 text-info"></i>
        <p>Select an asset above to view its full depreciation schedule.</p>
    </div>
</div>
<?php endif; ?>

<?php include BASE_PATH . 'templates/footer.php'; ?>
