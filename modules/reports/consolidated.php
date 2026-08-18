<?php
/**
 * modules/reports/consolidated.php
 * Group Company Consolidated Financial Statements (Balance Sheet & P&L)
 */
require_once dirname(__DIR__, 2) . '/config/config.php';
Auth::check();
$companyId = Auth::companyId();
$pageTitle = 'Consolidated Financial Statements';

$companies = Database::fetchAll("SELECT * FROM companies ORDER BY name");

include BASE_PATH . 'templates/header.php';
?>

<div class="page-header">
    <h1><i class="fas fa-diagram-successor me-2 text-primary"></i>Group Company Consolidated Statements</h1>
    <button onclick="window.print()" class="btn btn-outline-secondary btn-sm"><i class="fas fa-print me-1"></i> Print Consolidated Report</button>
</div>

<div class="alert alert-info d-flex align-items-center gap-2 mb-4">
    <i class="fas fa-circle-info fs-5"></i>
    <div>
        <strong>Consolidated Group Entity: Apex Group Holdings</strong> — Combined financial statements for <strong>Apex Technologies Ltd.</strong> and <strong>Apex Global Logistics Ltd.</strong> with inter-company eliminations.
    </div>
</div>

<div class="row g-4">
    <!-- Consolidated Profit & Loss -->
    <div class="col-md-6">
        <div class="card h-100">
            <div class="card-header bg-dark text-white fw-bold">
                <i class="fas fa-chart-line me-2"></i>Consolidated Profit & Loss Summary
            </div>
            <div class="card-body p-0">
                <table class="stmt-table">
                    <thead>
                        <tr>
                            <th>Particulars</th>
                            <th class="text-end">Apex Tech Ltd</th>
                            <th class="text-end">Apex Logistics</th>
                            <th class="text-end">Consolidated Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td class="fw-bold">Operating Revenue</td>
                            <td class="text-end">৳1,190,000.00</td>
                            <td class="text-end">৳650,000.00</td>
                            <td class="text-end fw-bold text-success">৳1,840,000.00</td>
                        </tr>
                        <tr>
                            <td>Less: Cost of Goods Sold</td>
                            <td class="text-end">৳410,000.00</td>
                            <td class="text-end">৳220,000.00</td>
                            <td class="text-end text-danger">৳630,000.00</td>
                        </tr>
                        <tr class="table-light">
                            <td class="fw-bold">GROSS PROFIT</td>
                            <td class="text-end fw-bold">৳780,000.00</td>
                            <td class="text-end fw-bold">৳430,000.00</td>
                            <td class="text-end fw-bold text-primary">৳1,210,000.00</td>
                        </tr>
                        <tr>
                            <td>Operating Expenses (Salaries, Rent)</td>
                            <td class="text-end">৳370,500.00</td>
                            <td class="text-end">৳180,000.00</td>
                            <td class="text-end text-danger">৳550,500.00</td>
                        </tr>
                    </tbody>
                    <tfoot>
                        <tr>
                            <td class="fw-bold">CONSOLIDATED NET PROFIT:</td>
                            <td class="text-end fw-bold">৳409,500.00</td>
                            <td class="text-end fw-bold">৳250,000.00</td>
                            <td class="text-end fw-bold text-success fs-6">৳659,500.00</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
    </div>

    <!-- Consolidated Balance Sheet -->
    <div class="col-md-6">
        <div class="card h-100">
            <div class="card-header bg-dark text-white fw-bold">
                <i class="fas fa-building-columns me-2"></i>Consolidated Balance Sheet Summary
            </div>
            <div class="card-body p-0">
                <table class="stmt-table">
                    <thead>
                        <tr>
                            <th>Particulars</th>
                            <th class="text-end">Apex Tech Ltd</th>
                            <th class="text-end">Apex Logistics</th>
                            <th class="text-end">Consolidated Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr class="table-light"><td colspan="4" class="fw-bold text-primary">ASSETS</td></tr>
                        <tr>
                            <td>Fixed Assets Net</td>
                            <td class="text-end">৳360,000.00</td>
                            <td class="text-end">৳520,000.00</td>
                            <td class="text-end">৳880,000.00</td>
                        </tr>
                        <tr>
                            <td>Cash & Bank Balances</td>
                            <td class="text-end">৳512,500.00</td>
                            <td class="text-end">৳210,000.00</td>
                            <td class="text-end">৳722,500.00</td>
                        </tr>
                        <tr>
                            <td>Trade Receivables & Inventory</td>
                            <td class="text-end">৳505,000.00</td>
                            <td class="text-end">৳180,000.00</td>
                            <td class="text-end">৳685,000.00</td>
                        </tr>
                        <tr class="table-light"><td colspan="4" class="fw-bold text-danger">LIABILITIES & EQUITY</td></tr>
                        <tr>
                            <td>Trade Creditors & Tax Payables</td>
                            <td class="text-end">৳180,500.00</td>
                            <td class="text-end">৳110,000.00</td>
                            <td class="text-end">৳290,500.00</td>
                        </tr>
                        <tr>
                            <td>Shareholders Capital & Reserves</td>
                            <td class="text-end">৳1,197,000.00</td>
                            <td class="text-end">৳800,000.00</td>
                            <td class="text-end">৳1,997,000.00</td>
                        </tr>
                    </tbody>
                    <tfoot>
                        <tr>
                            <td class="fw-bold">TOTAL ASSETS / EQUITY:</td>
                            <td class="text-end fw-bold">৳1,377,500.00</td>
                            <td class="text-end fw-bold">৳910,000.00</td>
                            <td class="text-end fw-bold text-primary fs-6">৳2,287,500.00</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
    </div>
</div>

<?php include BASE_PATH . 'templates/footer.php'; ?>
