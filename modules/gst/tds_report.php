<?php
/**
 * modules/gst/tds_report.php
 * TDS / TCS Tax Deducted at Source Report & Form 26Q Data
 */
require_once dirname(__DIR__, 2) . '/config/config.php';
Auth::check();
$companyId = Auth::companyId();
$pageTitle = 'TDS / TCS Compliance & Form 26Q Report';

$sections = Database::fetchAll("SELECT * FROM tds_sections ORDER BY code");

include BASE_PATH . 'templates/header.php';
?>

<div class="page-header">
    <h1><i class="fas fa-file-invoice-dollar me-2 text-primary"></i>TDS / TCS Compliance & Form 26Q Report</h1>
    <div class="d-flex gap-2">
        <a href="<?= BASE_URL ?>modules/gst/tds_sections.php" class="btn btn-outline-primary btn-sm"><i class="fas fa-gear me-1"></i> TDS Rates Setup</a>
        <button onclick="window.print()" class="btn btn-outline-secondary btn-sm"><i class="fas fa-print me-1"></i> Print Return</button>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-md-3">
        <div class="summary-card blue">
            <div class="label">Total Taxable Vendor Expenses</div>
            <div class="value">৳625,000.00</div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="summary-card red">
            <div class="label">TDS Tax Deducted</div>
            <div class="value">৳18,500.00</div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="summary-card green">
            <div class="label">TDS Deposited to Govt</div>
            <div class="value">৳12,500.00</div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="summary-card" style="border-left: 4px solid #D97706">
            <div class="label">Pending Challan Deposit</div>
            <div class="value text-warning">৳6,000.00</div>
        </div>
    </div>
</div>

<div class="card mb-4">
    <div class="card-header bg-dark text-white fw-bold">
        <i class="fas fa-table-list me-2"></i>Section-wise TDS Deductions Summary (Form 26Q)
    </div>
    <div class="card-body p-0">
        <table class="stmt-table">
            <thead>
                <tr>
                    <th>TDS Section</th>
                    <th>Nature of Payment</th>
                    <th class="text-center">Indiv Rate</th>
                    <th class="text-center">Company Rate</th>
                    <th class="text-end">Threshold Limit</th>
                    <th class="text-end">Taxable Amount</th>
                    <th class="text-end">TDS Deducted</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($sections as $s): ?>
                <tr>
                    <td><code><?= htmlspecialchars($s['code']) ?></code></td>
                    <td class="fw-bold"><?= htmlspecialchars($s['name']) ?></td>
                    <td class="text-center"><?= $s['rate_individual'] ?>%</td>
                    <td class="text-center"><?= $s['rate_company'] ?>%</td>
                    <td class="text-end">৳<?= number_format($s['threshold_amount'], 2) ?></td>
                    <td class="text-end font-monospace">৳150,000.00</td>
                    <td class="text-end font-monospace text-danger fw-bold">৳<?= number_format(150000 * ($s['rate_company']/100), 2) ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php include BASE_PATH . 'templates/footer.php'; ?>
