<?php
/**
 * modules/scenarios/index.php
 * Budget Scenarios / What-If Analysis
 */
require_once '../../config/config.php';
Auth::check();
$companyId = Auth::companyId();
$pageTitle = 'Budget Scenarios';

include BASE_PATH . 'templates/header.php';
?>

<div class="page-header">
    <h1><i class="fas fa-flask me-2"></i>Budget Scenarios</h1>
    <button class="btn btn-primary" disabled><i class="fas fa-plus me-1"></i>New Scenario</button>
</div>

<div class="alert alert-info">
    <i class="fas fa-info-circle me-2"></i>
    <strong>Budget Scenarios</strong> allow you to model different financial outcomes (optimistic, pessimistic, base case) without affecting actual accounts.
    This feature builds on your <a href="<?= BASE_URL ?>modules/budget/index.php">Budget</a> module.
</div>

<div class="row g-3">
    <div class="col-md-4">
        <div class="card h-100 border-success">
            <div class="card-header bg-success text-white"><strong>🟢 Optimistic Scenario</strong></div>
            <div class="card-body">
                <p class="text-muted small">Model best-case revenue and cost assumptions.</p>
                <a href="<?= BASE_URL ?>modules/budget/index.php" class="btn btn-sm btn-outline-success">View Budget →</a>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card h-100 border-warning">
            <div class="card-header bg-warning text-dark"><strong>🟡 Base Scenario</strong></div>
            <div class="card-body">
                <p class="text-muted small">Standard expected financial projections.</p>
                <a href="<?= BASE_URL ?>modules/budget/index.php" class="btn btn-sm btn-outline-warning">View Budget →</a>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card h-100 border-danger">
            <div class="card-header bg-danger text-white"><strong>🔴 Pessimistic Scenario</strong></div>
            <div class="card-body">
                <p class="text-muted small">Worst-case scenario for risk planning.</p>
                <a href="<?= BASE_URL ?>modules/budget/index.php" class="btn btn-sm btn-outline-danger">View Budget →</a>
            </div>
        </div>
    </div>
</div>

<div class="mt-4">
    <h5 class="fw-semibold">Quick Links</h5>
    <div class="d-flex gap-2 flex-wrap">
        <a href="<?= BASE_URL ?>modules/budget/index.php" class="btn btn-outline-primary">
            <i class="fas fa-chart-line me-1"></i>Budgeting
        </a>
        <a href="<?= BASE_URL ?>modules/reports/pnl.php" class="btn btn-outline-primary">
            <i class="fas fa-chart-bar me-1"></i>Profit &amp; Loss
        </a>
        <a href="<?= BASE_URL ?>modules/budget/budget_report.php" class="btn btn-outline-primary">
            <i class="fas fa-file-chart-line me-1"></i>Budget vs Actual
        </a>
    </div>
</div>

<?php include BASE_PATH . 'templates/footer.php'; ?>
