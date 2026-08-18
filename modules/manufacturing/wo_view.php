<?php
/**
 * modules/manufacturing/wo_view.php  —  Work Order detail + job costing actions
 */
require_once dirname(__DIR__, 2) . '/config/config.php';
require_once __DIR__ . '/Manufacturing.php';

Auth::check();
$companyId = Auth::companyId();
$id        = (int)($_GET['id'] ?? 0);
$wo        = Manufacturing::findWO($id, $companyId);
if (!$wo) { header('Location: wo_list.php'); exit; }
$pageTitle = 'WO: ' . $wo['wo_number'];

// ── AJAX handlers ─────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'issue_material') {
            $issueId = Manufacturing::issueMaterial($id, $_POST, $companyId);
            echo json_encode(['ok' => true, 'id' => $issueId, 'msg' => 'Material issued and stock updated.']);
        } elseif ($action === 'add_cost') {
            $costId = Manufacturing::addCostEntry($id, $_POST, $companyId);
            echo json_encode(['ok' => true, 'id' => $costId, 'msg' => 'Cost entry added.']);
        } elseif ($action === 'record_production') {
            $prodId = Manufacturing::recordProduction($id, $_POST, $companyId);
            echo json_encode(['ok' => true, 'id' => $prodId, 'msg' => 'Production recorded and stock updated.']);
        } elseif ($action === 'change_status') {
            Manufacturing::updateWOStatus($id, $_POST['status'], $companyId);
            echo json_encode(['ok' => true, 'msg' => 'Status updated.']);
        } else {
            echo json_encode(['ok' => false, 'msg' => 'Unknown action.']);
        }
    } catch (Exception $e) {
        echo json_encode(['ok' => false, 'msg' => $e->getMessage()]);
    }
    exit;
}

$warehouses   = Manufacturing::getWarehouses($companyId);
$costCentres  = Manufacturing::getCostCentres($companyId);
$allAccounts  = Database::fetchAll(
    'SELECT id, code, name FROM chart_of_accounts
     WHERE company_id=? AND is_group=0 AND is_active=1
     ORDER BY sort_order, code',
    [$companyId]
);

$statusConfig = [
    'draft'       => ['Draft',       'warning',   'text-dark'],
    'released'    => ['Released',    'primary',   'text-white'],
    'in_progress' => ['In Progress', 'info',      'text-dark'],
    'completed'   => ['Completed',   'success',   'text-white'],
    'cancelled'   => ['Cancelled',   'secondary', 'text-white'],
];
[$sLabel, $sColor, $sText] = $statusConfig[$wo['status']] ?? [$wo['status'], 'secondary', 'text-white'];

// Progress %
$progress = $wo['qty_planned'] > 0
    ? min(100, round($wo['qty_produced'] / $wo['qty_planned'] * 100))
    : 0;

include '../../templates/header.php';
?>

<div class="page-header no-print">
    <div>
        <h1 class="mb-0"><i class="fas fa-industry me-2 text-success"></i><?= htmlspecialchars($pageTitle) ?></h1>
        <small class="text-muted">
            <?= htmlspecialchars($wo['item_name']) ?> &nbsp;·&nbsp;
            BOM v<?= htmlspecialchars($wo['bom_version']) ?>
        </small>
    </div>
    <div class="d-flex gap-2">
        <?php if ($wo['status'] === 'draft'): ?>
        <button class="btn btn-primary btn-sm"
                onclick="changeStatus('released','Release this Work Order?')">
            <i class="fas fa-play-circle me-1"></i>Release
        </button>
        <?php endif; ?>
        <?php if ($wo['status'] === 'released'): ?>
        <button class="btn btn-info btn-sm"
                onclick="changeStatus('in_progress','Start production?')">
            <i class="fas fa-hammer me-1"></i>Start Production
        </button>
        <?php endif; ?>
        <?php if (in_array($wo['status'], ['draft','released'])): ?>
        <button class="btn btn-outline-danger btn-sm"
                onclick="changeStatus('cancelled','Cancel this Work Order?')">
            <i class="fas fa-ban me-1"></i>Cancel
        </button>
        <?php endif; ?>
        <button class="btn btn-outline-secondary btn-sm" onclick="window.print()">
            <i class="fas fa-print me-1"></i>Print
        </button>
        <a href="wo_list.php" class="btn btn-outline-secondary btn-sm">
            <i class="fas fa-arrow-left me-1"></i>Back
        </a>
    </div>
</div>

<!-- Status + Progress -->
<div class="row g-3 mb-3">
    <div class="col-sm-2">
        <div class="summary-card <?= $sColor === 'success' ? 'green' : ($sColor === 'danger' ? 'red' : 'blue') ?>">
            <div class="label">Status</div>
            <div class="value" style="font-size:16px"><span class="badge bg-<?= $sColor ?> fs-6"><?= $sLabel ?></span></div>
        </div>
    </div>
    <div class="col-sm-2">
        <div class="summary-card blue">
            <div class="label">Planned Qty</div>
            <div class="value"><?= number_format($wo['qty_planned'], 2) ?></div>
        </div>
    </div>
    <div class="col-sm-2">
        <div class="summary-card green">
            <div class="label">Produced</div>
            <div class="value"><?= number_format($wo['qty_produced'], 2) ?></div>
        </div>
    </div>
    <div class="col-sm-2">
        <div class="summary-card blue">
            <div class="label">Material Cost</div>
            <div class="value" style="font-size:16px"><?= number_format($wo['material_cost'], 2) ?></div>
        </div>
    </div>
    <div class="col-sm-2">
        <div class="summary-card blue">
            <div class="label">Overhead Cost</div>
            <div class="value" style="font-size:16px"><?= number_format($wo['overhead_cost'], 2) ?></div>
        </div>
    </div>
    <div class="col-sm-2">
        <div class="summary-card <?= $wo['total_cost'] > 0 ? 'green' : 'blue' ?>">
            <div class="label">Total Cost</div>
            <div class="value" style="font-size:16px"><?= number_format($wo['total_cost'], 2) ?></div>
        </div>
    </div>
</div>

<!-- Progress bar -->
<div class="card shadow-sm mb-3 no-print">
    <div class="card-body py-2">
        <div class="d-flex justify-content-between align-items-center mb-1">
            <small class="text-muted fw-semibold">Production Progress</small>
            <small class="fw-semibold"><?= $progress ?>% &nbsp;
                (<?= number_format($wo['qty_produced'],2) ?> / <?= number_format($wo['qty_planned'],2) ?>
                <?= htmlspecialchars($wo['unit_symbol'] ?? '') ?>)
            </small>
        </div>
        <div class="progress" style="height:14px">
            <div class="progress-bar bg-<?= $progress >= 100 ? 'success' : 'primary' ?>"
                 style="width:<?= $progress ?>%"><?= $progress ?>%</div>
        </div>
        <?php if ($wo['cost_per_unit'] > 0): ?>
        <div class="d-flex justify-content-end mt-1">
            <small class="text-muted">Cost per unit: <strong><?= number_format($wo['cost_per_unit'], 4) ?></strong></small>
        </div>
        <?php endif; ?>
    </div>
</div>

<!-- Main Tabs -->
<ul class="nav nav-tabs mb-3 no-print" id="woTabs">
    <li class="nav-item"><a class="nav-link active" data-bs-toggle="tab" href="#tabBOM">
        <i class="fas fa-layer-group me-1"></i>BOM / Plan
    </a></li>
    <li class="nav-item"><a class="nav-link" data-bs-toggle="tab" href="#tabMaterials">
        <i class="fas fa-boxes me-1"></i>Material Issues
        <span class="badge bg-secondary ms-1"><?= count($wo['material_issues']) ?></span>
    </a></li>
    <li class="nav-item"><a class="nav-link" data-bs-toggle="tab" href="#tabCosts">
        <i class="fas fa-coins me-1"></i>Labour / Overhead
        <span class="badge bg-secondary ms-1"><?= count($wo['cost_entries']) ?></span>
    </a></li>
    <li class="nav-item"><a class="nav-link" data-bs-toggle="tab" href="#tabProduction" id="productionTab">
        <i class="fas fa-box me-1"></i>Production Log
        <span class="badge bg-secondary ms-1"><?= count($wo['production_log']) ?></span>
    </a></li>
    <li class="nav-item"><a class="nav-link" data-bs-toggle="tab" href="#tabJobCost">
        <i class="fas fa-chart-bar me-1"></i>Job Cost Sheet
    </a></li>
</ul>

<div class="tab-content">

    <!-- ── BOM / PLAN ──────────────────────────────────────────────────── -->
    <div class="tab-pane fade show active" id="tabBOM">
        <div class="row g-3">
            <div class="col-md-5">
                <div class="card shadow-sm">
                    <div class="card-header py-2 bg-light fw-semibold">Work Order Info</div>
                    <div class="card-body py-2">
                        <dl class="row mb-0 small">
                            <dt class="col-5 text-muted">WO Number</dt>
                            <dd class="col-7 fw-semibold"><?= htmlspecialchars($wo['wo_number']) ?></dd>
                            <dt class="col-5 text-muted">Planned Date</dt>
                            <dd class="col-7"><?= date('d M Y', strtotime($wo['planned_date'])) ?></dd>
                            <?php if ($wo['completion_date']): ?>
                            <dt class="col-5 text-muted">Target Completion</dt>
                            <dd class="col-7"><?= date('d M Y', strtotime($wo['completion_date'])) ?></dd>
                            <?php endif; ?>
                            <dt class="col-5 text-muted">Warehouse</dt>
                            <dd class="col-7"><?= htmlspecialchars($wo['warehouse_name'] ?? 'Default') ?></dd>
                            <dt class="col-5 text-muted">BOM Version</dt>
                            <dd class="col-7">v<?= htmlspecialchars($wo['bom_version']) ?></dd>
                            <?php if ($wo['notes']): ?>
                            <dt class="col-5 text-muted">Notes</dt>
                            <dd class="col-7"><?= htmlspecialchars($wo['notes']) ?></dd>
                            <?php endif; ?>
                        </dl>
                    </div>
                </div>
            </div>
            <div class="col-md-7">
                <div class="card shadow-sm">
                    <div class="card-header py-2 bg-light fw-semibold">BOM Components (for <?= number_format($wo['qty_planned'],2) ?> <?= htmlspecialchars($wo['unit_symbol']??'') ?>)</div>
                    <table class="table table-sm mb-0">
                        <thead class="table-secondary">
                            <tr>
                                <th>Component</th>
                                <th class="text-end">Required</th>
                                <th class="text-end">Issued</th>
                                <th class="text-end">Remaining</th>
                                <th class="text-center">Stock</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php
                        $ratio = $wo['qty_planned'] / max((float)$wo['bom']['qty_produced'], 0.0001);
                        foreach ($wo['bom']['components'] as $comp):
                            $required = round($comp['qty'] * $ratio * (1 + (float)$comp['waste_pct']/100), 4);
                            $issued   = 0;
                            foreach ($wo['material_issues'] as $mi) {
                                if ($mi['item_id'] == $comp['item_id']) $issued += (float)$mi['issued_qty'];
                            }
                            $remaining = max(0, $required - $issued);
                            $ok        = (float)$comp['stock_qty'] >= $remaining;
                        ?>
                        <tr>
                            <td>
                                <?= htmlspecialchars($comp['item_name']) ?>
                                <code class="ms-1 text-secondary small"><?= htmlspecialchars($comp['item_code']) ?></code>
                                <?php if ($comp['is_optional']): ?>
                                <span class="badge bg-warning text-dark ms-1" style="font-size:0.65em">Optional</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end"><?= number_format($required,4) ?> <small class="text-muted"><?= htmlspecialchars($comp['unit_symbol']??'') ?></small></td>
                            <td class="text-end text-success"><?= number_format($issued,4) ?></td>
                            <td class="text-end <?= $remaining > 0 ? 'text-danger fw-semibold' : 'text-muted' ?>"><?= $remaining > 0 ? number_format($remaining,4) : '—' ?></td>
                            <td class="text-center">
                                <span class="badge bg-<?= $ok ? 'success' : 'danger' ?>" style="font-size:0.7em">
                                    <?= number_format($comp['stock_qty'],2) ?>
                                </span>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- ── MATERIAL ISSUES ─────────────────────────────────────────────── -->
    <div class="tab-pane fade" id="tabMaterials">
        <?php if (in_array($wo['status'], ['released','in_progress'])): ?>
        <div class="card shadow-sm mb-3">
            <div class="card-header py-2 bg-dark text-white">
                <i class="fas fa-plus-circle me-1"></i>Issue Material to Work Order
            </div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">Component <span class="text-danger">*</span></label>
                        <select id="issueItem" class="form-select form-select-sm" onchange="onIssueItemSelect()">
                            <option value="">— Select Component —</option>
                            <?php foreach ($wo['bom']['components'] as $c): ?>
                            <option value="<?= $c['item_id'] ?>"
                                    data-bom-item="<?= $c['id'] ?>"
                                    data-price="<?= $c['purchase_price'] ?>"
                                    data-unit="<?= htmlspecialchars($c['unit_symbol']??'') ?>">
                                <?= htmlspecialchars($c['item_name']) ?>
                                <small>(Stock: <?= number_format($c['stock_qty'],2) ?>)</small>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small fw-semibold">Issue Date</label>
                        <input type="date" id="issueDate" class="form-control form-control-sm"
                               value="<?= date('Y-m-d') ?>">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small fw-semibold">Qty to Issue <span class="text-danger">*</span></label>
                        <div class="input-group input-group-sm">
                            <input type="number" id="issueQty" class="form-control text-end"
                                   step="0.0001" min="0.0001" placeholder="0.0000"
                                   oninput="calcIssueValue()">
                            <span class="input-group-text" id="issueUnitLabel">unit</span>
                        </div>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small fw-semibold">Rate</label>
                        <input type="number" id="issueRate" class="form-control form-control-sm text-end"
                               step="0.0001" placeholder="0.0000" oninput="calcIssueValue()">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small fw-semibold">Value</label>
                        <input type="text" id="issueValue" class="form-control form-control-sm text-end"
                               readonly placeholder="0.00" style="background:#f8fafc">
                    </div>
                    <div class="col-md-1 d-flex align-items-end">
                        <button class="btn btn-success btn-sm w-100" onclick="issueMaterial()">
                            <i class="fas fa-check"></i> Issue
                        </button>
                    </div>
                </div>
                <div class="row g-3 mt-0">
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Warehouse</label>
                        <select id="issueWarehouse" class="form-select form-select-sm">
                            <option value="">— Warehouse —</option>
                            <?php foreach ($warehouses as $w): ?>
                            <option value="<?= $w['id'] ?>"><?= htmlspecialchars($w['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-5">
                        <label class="form-label small fw-semibold">Notes</label>
                        <input type="text" id="issueNotes" class="form-control form-control-sm" placeholder="Optional">
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- Material issues log -->
        <div class="card shadow-sm">
            <div class="card-header py-2 bg-light fw-semibold">Material Issue Log</div>
            <table class="table table-sm mb-0">
                <thead class="table-secondary">
                    <tr>
                        <th>Date</th><th>Component</th><th class="text-end">Qty</th>
                        <th>Unit</th><th class="text-end">Rate</th><th class="text-end">Value</th><th>Notes</th>
                    </tr>
                </thead>
                <tbody id="materialIssuesLog">
                <?php if (empty($wo['material_issues'])): ?>
                <tr><td colspan="7" class="text-muted text-center py-3">No materials issued yet.</td></tr>
                <?php else: ?>
                <?php foreach ($wo['material_issues'] as $mi): ?>
                <tr>
                    <td><?= date('d M Y', strtotime($mi['issue_date'])) ?></td>
                    <td><?= htmlspecialchars($mi['item_name']) ?> <code class="text-secondary small"><?= htmlspecialchars($mi['item_code']) ?></code></td>
                    <td class="text-end fw-semibold text-success"><?= number_format($mi['issued_qty'], 4) ?></td>
                    <td class="text-muted small"><?= htmlspecialchars($mi['unit_symbol']??'') ?></td>
                    <td class="text-end"><?= number_format($mi['rate'], 4) ?></td>
                    <td class="text-end fw-semibold"><?= number_format($mi['value'], 2) ?></td>
                    <td class="text-muted small"><?= htmlspecialchars($mi['notes']??'') ?></td>
                </tr>
                <?php endforeach; ?>
                <tr class="table-secondary fw-bold">
                    <td colspan="5" class="text-end">Total Material Cost</td>
                    <td class="text-end"><?= number_format($wo['material_cost'], 2) ?></td>
                    <td></td>
                </tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- ── LABOUR / OVERHEAD ───────────────────────────────────────────── -->
    <div class="tab-pane fade" id="tabCosts">
        <?php if (!in_array($wo['status'], ['completed','cancelled'])): ?>
        <div class="card shadow-sm mb-3">
            <div class="card-header py-2 bg-dark text-white">
                <i class="fas fa-plus-circle me-1"></i>Add Labour / Overhead Cost
            </div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-2">
                        <label class="form-label small fw-semibold">Type</label>
                        <select id="costType" class="form-select form-select-sm" onchange="onCostTypeChange()">
                            <option value="labour">Labour</option>
                            <option value="overhead">Overhead</option>
                            <option value="machine">Machine</option>
                            <option value="other">Other</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">Description <span class="text-danger">*</span></label>
                        <input type="text" id="costDesc" class="form-control form-control-sm" placeholder="e.g. Operator wages">
                    </div>
                    <div class="col-md-1">
                        <label class="form-label small fw-semibold">Hours</label>
                        <input type="number" id="costHours" class="form-control form-control-sm"
                               step="0.01" min="0" placeholder="0" oninput="calcCostAmount()">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small fw-semibold">Rate/Hour</label>
                        <input type="number" id="costRate" class="form-control form-control-sm text-end"
                               step="0.01" placeholder="0.00" oninput="calcCostAmount()">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small fw-semibold">Amount <span class="text-danger">*</span></label>
                        <input type="number" id="costAmount" class="form-control form-control-sm text-end"
                               step="0.01" placeholder="0.00">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small fw-semibold">Date</label>
                        <input type="date" id="costDate" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>">
                    </div>
                </div>
                <div class="row g-3 mt-0">
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">Account</label>
                        <select id="costAccount" class="form-select form-select-sm">
                            <option value="">— Account (optional) —</option>
                            <?php foreach ($allAccounts as $a): ?>
                            <option value="<?= $a['id'] ?>"><?= htmlspecialchars($a['code'].' — '.$a['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">Cost Centre</label>
                        <select id="costCentre" class="form-select form-select-sm">
                            <option value="">— Cost Centre (optional) —</option>
                            <?php foreach ($costCentres as $cc): ?>
                            <option value="<?= $cc['id'] ?>"><?= htmlspecialchars($cc['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4 d-flex align-items-end">
                        <button class="btn btn-warning btn-sm" onclick="addCostEntry()">
                            <i class="fas fa-plus me-1"></i>Add Cost Entry
                        </button>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <div class="card shadow-sm">
            <div class="card-header py-2 bg-light fw-semibold">Labour & Overhead Log</div>
            <table class="table table-sm mb-0">
                <thead class="table-secondary">
                    <tr>
                        <th>Date</th><th>Type</th><th>Description</th>
                        <th class="text-end">Hours</th><th class="text-end">Rate</th>
                        <th class="text-end">Amount</th><th>Account</th><th>Cost Centre</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (empty($wo['cost_entries'])): ?>
                <tr><td colspan="8" class="text-muted text-center py-3">No cost entries yet.</td></tr>
                <?php else: ?>
                <?php foreach ($wo['cost_entries'] as $ce): ?>
                <tr>
                    <td><?= date('d M Y', strtotime($ce['entry_date'])) ?></td>
                    <td><span class="badge bg-secondary"><?= ucfirst($ce['cost_type']) ?></span></td>
                    <td><?= htmlspecialchars($ce['description']) ?></td>
                    <td class="text-end text-muted"><?= $ce['hours'] > 0 ? number_format($ce['hours'],2) : '—' ?></td>
                    <td class="text-end text-muted"><?= $ce['rate_per_hour'] > 0 ? number_format($ce['rate_per_hour'],2) : '—' ?></td>
                    <td class="text-end fw-semibold"><?= number_format($ce['amount'],2) ?></td>
                    <td class="text-muted small"><?= htmlspecialchars($ce['account_name']??'—') ?></td>
                    <td class="text-muted small"><?= htmlspecialchars($ce['cost_centre_name']??'—') ?></td>
                </tr>
                <?php endforeach; ?>
                <tr class="table-secondary fw-bold">
                    <td colspan="5" class="text-end">Total Overhead Cost</td>
                    <td class="text-end"><?= number_format($wo['overhead_cost'],2) ?></td>
                    <td colspan="2"></td>
                </tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- ── PRODUCTION LOG ──────────────────────────────────────────────── -->
    <div class="tab-pane fade" id="tabProduction" id="production">
        <?php if (in_array($wo['status'], ['released','in_progress'])): ?>
        <div class="card shadow-sm mb-3" id="production">
            <div class="card-header py-2 bg-success text-white">
                <i class="fas fa-box me-1"></i>Record Production Output
            </div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-2">
                        <label class="form-label small fw-semibold">Production Date</label>
                        <input type="date" id="prodDate" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small fw-semibold">Qty Produced <span class="text-danger">*</span></label>
                        <div class="input-group input-group-sm">
                            <input type="number" id="prodQty" class="form-control text-end"
                                   step="0.01" min="0.01" placeholder="0.00">
                            <span class="input-group-text"><?= htmlspecialchars($wo['unit_symbol']??'unit') ?></span>
                        </div>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small fw-semibold">Qty Rejected</label>
                        <div class="input-group input-group-sm">
                            <input type="number" id="prodRejected" class="form-control text-end"
                                   step="0.01" min="0" value="0" placeholder="0.00">
                            <span class="input-group-text"><?= htmlspecialchars($wo['unit_symbol']??'unit') ?></span>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">Output Warehouse</label>
                        <select id="prodWarehouse" class="form-select form-select-sm">
                            <option value="">— Warehouse —</option>
                            <?php foreach ($warehouses as $w): ?>
                            <option value="<?= $w['id'] ?>"
                                    <?= ($wo['warehouse_id'] == $w['id']) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($w['name']) ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">Notes</label>
                        <input type="text" id="prodNotes" class="form-control form-control-sm" placeholder="Optional">
                    </div>
                    <div class="col-12">
                        <button class="btn btn-success" onclick="recordProduction()">
                            <i class="fas fa-check-circle me-1"></i>Record Production & Update Stock
                        </button>
                        <small class="text-muted ms-2">
                            Remaining: <?= number_format(max(0, $wo['qty_planned'] - $wo['qty_produced']), 2) ?>
                            <?= htmlspecialchars($wo['unit_symbol']??'') ?>
                        </small>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <div class="card shadow-sm">
            <div class="card-header py-2 bg-light fw-semibold">Production Log</div>
            <table class="table table-sm mb-0">
                <thead class="table-secondary">
                    <tr>
                        <th>Date</th><th class="text-end">Produced</th>
                        <th class="text-end">Rejected</th><th>Warehouse</th>
                        <th>Notes</th><th>Journal</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (empty($wo['production_log'])): ?>
                <tr><td colspan="6" class="text-muted text-center py-3">No production recorded yet.</td></tr>
                <?php else: ?>
                <?php foreach ($wo['production_log'] as $pe): ?>
                <tr>
                    <td><?= date('d M Y', strtotime($pe['production_date'])) ?></td>
                    <td class="text-end text-success fw-semibold"><?= number_format($pe['qty_produced'],2) ?></td>
                    <td class="text-end text-danger"><?= $pe['qty_rejected'] > 0 ? number_format($pe['qty_rejected'],2) : '—' ?></td>
                    <td class="text-muted small"><?= htmlspecialchars($pe['warehouse_name']??'—') ?></td>
                    <td class="text-muted small"><?= htmlspecialchars($pe['notes']??'') ?></td>
                    <td>
                        <?php if ($pe['journal_entry_id']): ?>
                        <a href="../journal/view.php?id=<?= $pe['journal_entry_id'] ?>" class="btn btn-link btn-sm p-0">
                            <i class="fas fa-book"></i>
                        </a>
                        <?php else: ?><span class="text-muted">—</span><?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
                <tr class="table-secondary fw-bold">
                    <td class="text-end">Total</td>
                    <td class="text-end text-success"><?= number_format($wo['qty_produced'],2) ?></td>
                    <td colspan="4"></td>
                </tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- ── JOB COST SHEET ──────────────────────────────────────────────── -->
    <div class="tab-pane fade" id="tabJobCost">
        <div class="card shadow-sm">
            <div class="card-header d-flex justify-content-between align-items-center py-2">
                <span class="fw-semibold"><i class="fas fa-chart-bar me-1"></i>Job Cost Sheet — <?= htmlspecialchars($wo['wo_number']) ?></span>
                <button class="btn btn-sm btn-outline-secondary" onclick="window.print()">
                    <i class="fas fa-print me-1"></i>Print
                </button>
            </div>
            <div class="card-body">
                <!-- Header info -->
                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <table class="table table-sm table-borderless mb-0">
                            <tr><td class="text-muted" style="width:140px">Work Order</td><td class="fw-semibold"><?= htmlspecialchars($wo['wo_number']) ?></td></tr>
                            <tr><td class="text-muted">Finished Item</td><td><?= htmlspecialchars($wo['item_name']) ?></td></tr>
                            <tr><td class="text-muted">Planned Qty</td><td><?= number_format($wo['qty_planned'],2) ?> <?= htmlspecialchars($wo['unit_symbol']??'') ?></td></tr>
                            <tr><td class="text-muted">Produced Qty</td><td class="text-success fw-semibold"><?= number_format($wo['qty_produced'],2) ?></td></tr>
                        </table>
                    </div>
                    <div class="col-md-6">
                        <table class="table table-sm table-borderless mb-0">
                            <tr><td class="text-muted" style="width:140px">Planned Date</td><td><?= date('d M Y', strtotime($wo['planned_date'])) ?></td></tr>
                            <?php if ($wo['completion_date']): ?>
                            <tr><td class="text-muted">Completion Date</td><td><?= date('d M Y', strtotime($wo['completion_date'])) ?></td></tr>
                            <?php endif; ?>
                            <tr><td class="text-muted">Status</td><td><span class="badge bg-<?= $sColor ?>"><?= $sLabel ?></span></td></tr>
                            <tr><td class="text-muted">Cost/Unit</td><td class="fw-bold text-primary"><?= $wo['cost_per_unit'] > 0 ? number_format($wo['cost_per_unit'],4) : '—' ?></td></tr>
                        </table>
                    </div>
                </div>

                <hr>

                <!-- Material cost breakdown -->
                <h6 class="fw-semibold mb-2"><i class="fas fa-boxes me-1 text-primary"></i>A. Material Costs</h6>
                <table class="stmt-table mb-3">
                    <thead>
                        <tr><th>Component</th><th class="text-end">Qty Issued</th><th>Unit</th><th class="text-end">Rate</th><th class="text-end">Amount</th></tr>
                    </thead>
                    <tbody>
                    <?php if (empty($wo['material_issues'])): ?>
                    <tr><td colspan="5" class="text-muted">No materials issued.</td></tr>
                    <?php else: ?>
                    <?php foreach ($wo['material_issues'] as $mi): ?>
                    <tr>
                        <td><?= htmlspecialchars($mi['item_name']) ?></td>
                        <td class="text-end"><?= number_format($mi['issued_qty'],4) ?></td>
                        <td class="text-muted small"><?= htmlspecialchars($mi['unit_symbol']??'') ?></td>
                        <td class="text-end"><?= number_format($mi['rate'],4) ?></td>
                        <td class="text-end fw-semibold"><?= number_format($mi['value'],2) ?></td>
                    </tr>
                    <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                    <tfoot>
                        <tr><td colspan="4" class="text-end">Sub-Total Material</td>
                            <td class="text-end"><?= number_format($wo['material_cost'],2) ?></td></tr>
                    </tfoot>
                </table>

                <!-- Overhead cost breakdown -->
                <h6 class="fw-semibold mb-2"><i class="fas fa-coins me-1 text-warning"></i>B. Labour & Overhead Costs</h6>
                <table class="stmt-table mb-3">
                    <thead>
                        <tr><th>Type</th><th>Description</th><th class="text-end">Hours</th><th class="text-end">Rate</th><th class="text-end">Amount</th></tr>
                    </thead>
                    <tbody>
                    <?php if (empty($wo['cost_entries'])): ?>
                    <tr><td colspan="5" class="text-muted">No cost entries.</td></tr>
                    <?php else: ?>
                    <?php foreach ($wo['cost_entries'] as $ce): ?>
                    <tr>
                        <td><span class="badge bg-secondary"><?= ucfirst($ce['cost_type']) ?></span></td>
                        <td><?= htmlspecialchars($ce['description']) ?></td>
                        <td class="text-end text-muted"><?= $ce['hours'] > 0 ? number_format($ce['hours'],2) : '—' ?></td>
                        <td class="text-end text-muted"><?= $ce['rate_per_hour'] > 0 ? number_format($ce['rate_per_hour'],2) : '—' ?></td>
                        <td class="text-end fw-semibold"><?= number_format($ce['amount'],2) ?></td>
                    </tr>
                    <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                    <tfoot>
                        <tr><td colspan="4" class="text-end">Sub-Total Overhead</td>
                            <td class="text-end"><?= number_format($wo['overhead_cost'],2) ?></td></tr>
                    </tfoot>
                </table>

                <!-- Grand total -->
                <table class="table table-sm">
                    <tbody>
                        <tr class="table-light">
                            <td class="fw-semibold">Total Production Cost</td>
                            <td class="text-end fw-bold fs-5 text-primary"><?= number_format($wo['total_cost'],2) ?></td>
                        </tr>
                        <tr>
                            <td class="text-muted">Qty Produced</td>
                            <td class="text-end"><?= number_format($wo['qty_produced'],2) ?> <?= htmlspecialchars($wo['unit_symbol']??'') ?></td>
                        </tr>
                        <tr class="table-success">
                            <td class="fw-bold">Cost Per Unit</td>
                            <td class="text-end fw-bold fs-5 text-success"><?= $wo['cost_per_unit'] > 0 ? number_format($wo['cost_per_unit'],4) : '—' ?></td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

</div><!-- /tab-content -->

<script>
const WO_ID = <?= $id ?>;
const URL   = 'wo_view.php?id=' + WO_ID;

// ── Status change ──────────────────────────────────────────────────────────
function changeStatus(status, confirmMsg) {
    if (!confirm(confirmMsg)) return;
    fetch(URL, {method:'POST', body:new URLSearchParams({action:'change_status', status})})
    .then(r=>r.json())
    .then(res=>{showToast(res.msg,res.ok?'success':'danger'); if(res.ok) setTimeout(()=>location.reload(),700);});
}

// ── Material issue ─────────────────────────────────────────────────────────
function onIssueItemSelect() {
    const sel = document.getElementById('issueItem');
    const opt = sel.options[sel.selectedIndex];
    if (!opt.value) return;
    document.getElementById('issueRate').value      = parseFloat(opt.dataset.price||0).toFixed(4);
    document.getElementById('issueUnitLabel').textContent = opt.dataset.unit || 'unit';
    calcIssueValue();
}

function calcIssueValue() {
    const qty  = parseFloat(document.getElementById('issueQty').value  || 0);
    const rate = parseFloat(document.getElementById('issueRate').value  || 0);
    document.getElementById('issueValue').value = (qty * rate).toFixed(2);
}

function issueMaterial() {
    const itemId = document.getElementById('issueItem').value;
    const qty    = document.getElementById('issueQty').value;
    if (!itemId) { showToast('Select a component.','warning'); return; }
    if (!qty || parseFloat(qty) <= 0) { showToast('Enter quantity to issue.','warning'); return; }

    const sel    = document.getElementById('issueItem');
    const opt    = sel.options[sel.selectedIndex];

    fetch(URL, {method:'POST', body:new URLSearchParams({
        action:       'issue_material',
        item_id:      itemId,
        bom_item_id:  opt.dataset.bomItem || '',
        issue_date:   document.getElementById('issueDate').value,
        issued_qty:   qty,
        planned_qty:  qty,
        rate:         document.getElementById('issueRate').value,
        warehouse_id: document.getElementById('issueWarehouse').value,
        notes:        document.getElementById('issueNotes').value,
    })})
    .then(r=>r.json())
    .then(res=>{showToast(res.msg,res.ok?'success':'danger'); if(res.ok) setTimeout(()=>location.reload(),700);});
}

// ── Cost entry ─────────────────────────────────────────────────────────────
function calcCostAmount() {
    const h = parseFloat(document.getElementById('costHours').value || 0);
    const r = parseFloat(document.getElementById('costRate').value  || 0);
    if (h > 0 && r > 0) document.getElementById('costAmount').value = (h * r).toFixed(2);
}

function onCostTypeChange() { /* could auto-fill common accounts */ }

function addCostEntry() {
    const desc   = document.getElementById('costDesc').value.trim();
    const amount = document.getElementById('costAmount').value;
    if (!desc)   { showToast('Enter a description.','warning'); return; }
    if (!amount || parseFloat(amount) <= 0) { showToast('Enter amount.','warning'); return; }

    fetch(URL, {method:'POST', body:new URLSearchParams({
        action:         'add_cost',
        cost_type:      document.getElementById('costType').value,
        description:    desc,
        hours:          document.getElementById('costHours').value,
        rate_per_hour:  document.getElementById('costRate').value,
        amount,
        entry_date:     document.getElementById('costDate').value,
        account_id:     document.getElementById('costAccount').value,
        cost_centre_id: document.getElementById('costCentre').value,
    })})
    .then(r=>r.json())
    .then(res=>{showToast(res.msg,res.ok?'success':'danger'); if(res.ok) setTimeout(()=>location.reload(),700);});
}

// ── Production ─────────────────────────────────────────────────────────────
function recordProduction() {
    const qty = document.getElementById('prodQty').value;
    if (!qty || parseFloat(qty) <= 0) { showToast('Enter produced quantity.','warning'); return; }

    fetch(URL, {method:'POST', body:new URLSearchParams({
        action:          'record_production',
        production_date: document.getElementById('prodDate').value,
        qty_produced:    qty,
        qty_rejected:    document.getElementById('prodRejected').value || 0,
        warehouse_id:    document.getElementById('prodWarehouse').value,
        notes:           document.getElementById('prodNotes').value,
    })})
    .then(r=>r.json())
    .then(res=>{showToast(res.msg,res.ok?'success':'danger'); if(res.ok) setTimeout(()=>location.reload(),800);});
}

// Auto-open production tab if hash = #production
if (window.location.hash === '#production') {
    document.getElementById('productionTab').click();
}
</script>

<style>
@media print {
    .no-print,.nav-tabs,.tab-pane:not(#tabJobCost),.sidebar,.topbar{display:none!important}
    #tabJobCost{display:block!important;opacity:1!important}
    .main-content{margin:0;padding:12px}
    .card{border:none;box-shadow:none}
    body{background:#fff}
}
</style>

<?php include '../../templates/footer.php'; ?>
