<?php
/**
 * modules/gst/gstr3b.php
 * GSTR-3B — Monthly Return Summary
 */
require_once '../../config/config.php';
Auth::check();
$companyId = Auth::companyId();
$pageTitle = 'GSTR-3B — Monthly Return';

$month = (int)($_GET['month'] ?? date('n'));
$year  = (int)($_GET['year']  ?? date('Y'));
$fromDate = date('Y-m-01', mktime(0,0,0,$month,1,$year));
$toDate   = date('Y-m-t',  mktime(0,0,0,$month,1,$year));

// Outward supplies (sales)
$outward = ['taxable'=>0,'cgst'=>0,'sgst'=>0,'igst'=>0,'cess'=>0,'exempt'=>0];
// Inward supplies (purchases) / Input Tax Credit
$itc = ['cgst'=>0,'sgst'=>0,'igst'=>0,'cess'=>0];

try {
    $salesData = Database::fetchOne(
        "SELECT COALESCE(SUM(i.taxable_amount),0) AS taxable,
                COALESCE(SUM(i.cgst_amount),0) AS cgst,
                COALESCE(SUM(i.sgst_amount),0) AS sgst,
                COALESCE(SUM(i.igst_amount),0) AS igst
         FROM invoices i
         WHERE i.company_id=? AND i.invoice_type='sales' AND i.status NOT IN ('draft','cancelled')
               AND i.invoice_date BETWEEN ? AND ?",
        [$companyId, $fromDate, $toDate]
    );
    $outward['taxable'] = (float)($salesData['taxable'] ?? 0);
    $outward['cgst']    = (float)($salesData['cgst'] ?? 0);
    $outward['sgst']    = (float)($salesData['sgst'] ?? 0);
    $outward['igst']    = (float)($salesData['igst'] ?? 0);
} catch (Exception $e) {}

try {
    $purchData = Database::fetchOne(
        "SELECT COALESCE(SUM(i.cgst_amount),0) AS cgst,
                COALESCE(SUM(i.sgst_amount),0) AS sgst,
                COALESCE(SUM(i.igst_amount),0) AS igst
         FROM invoices i
         WHERE i.company_id=? AND i.invoice_type='purchase' AND i.status NOT IN ('draft','cancelled')
               AND i.invoice_date BETWEEN ? AND ?",
        [$companyId, $fromDate, $toDate]
    );
    $itc['cgst'] = (float)($purchData['cgst'] ?? 0);
    $itc['sgst'] = (float)($purchData['sgst'] ?? 0);
    $itc['igst'] = (float)($purchData['igst'] ?? 0);
} catch (Exception $e) {}

$totalOutTax  = $outward['cgst'] + $outward['sgst'] + $outward['igst'];
$totalITC     = $itc['cgst'] + $itc['sgst'] + $itc['igst'];
$netPayable   = max(0, $totalOutTax - $totalITC);

include BASE_PATH . 'templates/header.php';
?>

<div class="page-header">
    <h1><i class="fas fa-file-alt me-2"></i>GSTR-3B — Monthly Return Summary</h1>
    <button onclick="window.print()" class="btn btn-outline-secondary btn-sm"><i class="fas fa-print"></i> Print</button>
</div>

<!-- Period Selection -->
<div class="card mb-3">
    <div class="card-body py-2">
        <form method="get" class="row g-2 align-items-end">
            <div class="col-md-2">
                <label class="form-label small">Month</label>
                <select name="month" class="form-select form-select-sm">
                    <?php for ($m=1;$m<=12;$m++): ?>
                    <option value="<?= $m ?>" <?= $m==$month?'selected':'' ?>><?= date('F', mktime(0,0,0,$m,1)) ?></option>
                    <?php endfor; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small">Year</label>
                <select name="year" class="form-select form-select-sm">
                    <?php for ($y=date('Y')-2;$y<=date('Y')+1;$y++): ?>
                    <option value="<?= $y ?>" <?= $y==$year?'selected':'' ?>><?= $y ?></option>
                    <?php endfor; ?>
                </select>
            </div>
            <div class="col-md-2">
                <button class="btn btn-primary btn-sm w-100">Generate</button>
            </div>
        </form>
    </div>
</div>

<div class="alert alert-primary py-2">
    <strong>Filing Period:</strong> <?= date('F Y', mktime(0,0,0,$month,1,$year)) ?>
    &nbsp;|&nbsp; <?= date('d M Y', strtotime($fromDate)) ?> to <?= date('d M Y', strtotime($toDate)) ?>
</div>

<!-- 3.1 Outward Supplies -->
<div class="card mb-3">
    <div class="card-header"><strong>3.1 — Details of Outward Supplies and Inward Supplies Liable to Reverse Charge</strong></div>
    <div class="table-responsive">
        <table class="stmt-table">
            <thead>
                <tr>
                    <th>Nature</th>
                    <th class="text-end">Total Taxable Value</th>
                    <th class="text-end">CGST</th>
                    <th class="text-end">SGST/UTGST</th>
                    <th class="text-end">IGST</th>
                    <th class="text-end">Cess</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td>Outward taxable supplies (other than zero rated, nil rated and exempted)</td>
                    <td class="text-end"><?= Currency::format($outward['taxable'], $companyId) ?></td>
                    <td class="text-end"><?= Currency::format($outward['cgst'], $companyId) ?></td>
                    <td class="text-end"><?= Currency::format($outward['sgst'], $companyId) ?></td>
                    <td class="text-end"><?= Currency::format($outward['igst'], $companyId) ?></td>
                    <td class="text-end"><?= Currency::format($outward['cess'], $companyId) ?></td>
                </tr>
                <tr>
                    <td>Outward taxable supplies (zero rated)</td>
                    <td class="text-end">0.00</td>
                    <td class="text-end">0.00</td>
                    <td class="text-end">0.00</td>
                    <td class="text-end">0.00</td>
                    <td class="text-end">0.00</td>
                </tr>
                <tr>
                    <td>Other outward supplies (Nil rated, exempted)</td>
                    <td class="text-end"><?= Currency::format($outward['exempt'], $companyId) ?></td>
                    <td class="text-end">—</td>
                    <td class="text-end">—</td>
                    <td class="text-end">—</td>
                    <td class="text-end">—</td>
                </tr>
                <tr class="table-secondary fw-bold">
                    <td>Total</td>
                    <td class="text-end"><?= Currency::format($outward['taxable'] + $outward['exempt'], $companyId) ?></td>
                    <td class="text-end"><?= Currency::format($outward['cgst'], $companyId) ?></td>
                    <td class="text-end"><?= Currency::format($outward['sgst'], $companyId) ?></td>
                    <td class="text-end"><?= Currency::format($outward['igst'], $companyId) ?></td>
                    <td class="text-end">0.00</td>
                </tr>
            </tbody>
        </table>
    </div>
</div>

<!-- 4. ITC -->
<div class="card mb-3">
    <div class="card-header"><strong>4 — Eligible Input Tax Credit (ITC)</strong></div>
    <div class="table-responsive">
        <table class="stmt-table">
            <thead>
                <tr>
                    <th>Type</th>
                    <th class="text-end">CGST</th>
                    <th class="text-end">SGST/UTGST</th>
                    <th class="text-end">IGST</th>
                    <th class="text-end">Cess</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td>A) ITC Available (other than imports and ISD)</td>
                    <td class="text-end dr"><?= Currency::format($itc['cgst'], $companyId) ?></td>
                    <td class="text-end dr"><?= Currency::format($itc['sgst'], $companyId) ?></td>
                    <td class="text-end dr"><?= Currency::format($itc['igst'], $companyId) ?></td>
                    <td class="text-end">0.00</td>
                </tr>
                <tr class="table-secondary fw-bold">
                    <td>Net ITC Available</td>
                    <td class="text-end dr"><?= Currency::format($itc['cgst'], $companyId) ?></td>
                    <td class="text-end dr"><?= Currency::format($itc['sgst'], $companyId) ?></td>
                    <td class="text-end dr"><?= Currency::format($itc['igst'], $companyId) ?></td>
                    <td class="text-end">0.00</td>
                </tr>
            </tbody>
        </table>
    </div>
</div>

<!-- Tax Summary -->
<div class="card">
    <div class="card-header"><strong>Tax Liability Summary</strong></div>
    <div class="card-body">
        <div class="row g-3">
            <div class="col-md-4">
                <div class="summary-card red">
                    <div class="label">Total Output Tax</div>
                    <div class="value" style="font-size:18px"><?= Currency::format($totalOutTax, $companyId) ?></div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="summary-card green">
                    <div class="label">Total ITC</div>
                    <div class="value" style="font-size:18px"><?= Currency::format($totalITC, $companyId) ?></div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="summary-card <?= $netPayable > 0 ? 'red' : 'green' ?>">
                    <div class="label">Net Tax Payable</div>
                    <div class="value" style="font-size:18px"><?= Currency::format($netPayable, $companyId) ?></div>
                    <div class="text-muted small mt-1"><?= $netPayable <= 0 ? 'Credit available!' : 'Payable to GST' ?></div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include BASE_PATH . 'templates/footer.php'; ?>
