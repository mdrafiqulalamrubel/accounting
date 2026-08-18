<?php
/**
 * modules/gst/gstr1.php
 * GSTR-1 Return Report — Outward Supplies
 */
require_once '../../config/config.php';
Auth::check();
$companyId = Auth::companyId();
$pageTitle = 'GSTR-1 — Outward Supplies';

$fyId    = (int)($_GET['fy_id'] ?? 0);
$month   = (int)($_GET['month'] ?? date('n'));
$year    = (int)($_GET['year']  ?? date('Y'));
$quarter = (int)($_GET['quarter'] ?? 0);

$fiscalYears = Database::fetchAll(
    "SELECT * FROM fiscal_years WHERE company_id=? ORDER BY start_date DESC",
    [$companyId]
);
$activeFY = Company::getActiveFiscalYear($companyId);

$fromDate = $toDate = null;
if ($quarter) {
    $qMonths = [1=>[4,6],2=>[7,9],3=>[10,12],4=>[1,3]];
    [$m1,$m2] = $qMonths[$quarter] ?? [date('n'), date('n')];
    $yr = $quarter == 4 ? $year+1 : $year;
    $fromDate = date('Y-m-01', mktime(0,0,0,$m1,1,$year));
    $toDate   = date('Y-m-t',  mktime(0,0,0,$m2,1,$yr));
} else {
    $fromDate = date('Y-m-01', mktime(0,0,0,$month,1,$year));
    $toDate   = date('Y-m-t',  mktime(0,0,0,$month,1,$year));
}

// Fetch taxable sales invoices in period
$b2b = $b2c = $exports = [];
try {
    $invoices = Database::fetchAll(
        "SELECT i.id, i.voucher_no, i.invoice_date, i.grand_total,
                i.cgst_amount, i.sgst_amount, i.igst_amount, i.taxable_amount,
                i.irn, i.status,
                p.name AS customer_name, p.gstin, p.state_code
         FROM invoices i
         LEFT JOIN parties p ON p.id = i.party_id
         WHERE i.company_id=? AND i.invoice_type='sales' AND i.status NOT IN ('draft','cancelled')
               AND i.invoice_date BETWEEN ? AND ?
         ORDER BY i.invoice_date",
        [$companyId, $fromDate, $toDate]
    );
    foreach ($invoices as $inv) {
        // Map column names for template compatibility
        $inv['taxable_amt'] = $inv['taxable_amount'];
        $inv['cgst_amt']    = $inv['cgst_amount'];
        $inv['sgst_amt']    = $inv['sgst_amount'];
        $inv['igst_amt']    = $inv['igst_amount'];
        if (!empty($inv['gstin'])) $b2b[] = $inv;
        else $b2c[] = $inv;
    }
} catch (Exception $e) { $invoices = []; }

$totalTaxable = array_sum(array_column(array_merge($b2b,$b2c), 'taxable_amt'));
$totalCGST    = array_sum(array_column(array_merge($b2b,$b2c), 'cgst_amt'));
$totalSGST    = array_sum(array_column(array_merge($b2b,$b2c), 'sgst_amt'));
$totalIGST    = array_sum(array_column(array_merge($b2b,$b2c), 'igst_amt'));
$totalTax     = $totalCGST + $totalSGST + $totalIGST;

include BASE_PATH . 'templates/header.php';
?>

<div class="page-header">
    <h1><i class="fas fa-file-export me-2"></i>GSTR-1 — Outward Supplies Return</h1>
    <button class="btn btn-success btn-sm" onclick="window.print()"><i class="fas fa-print me-1"></i>Print</button>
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
                <label class="form-label small">Quarter (Optional)</label>
                <select name="quarter" class="form-select form-select-sm">
                    <option value="0">Monthly</option>
                    <option value="1" <?= $quarter==1?'selected':'' ?>>Q1 (Apr–Jun)</option>
                    <option value="2" <?= $quarter==2?'selected':'' ?>>Q2 (Jul–Sep)</option>
                    <option value="3" <?= $quarter==3?'selected':'' ?>>Q3 (Oct–Dec)</option>
                    <option value="4" <?= $quarter==4?'selected':'' ?>>Q4 (Jan–Mar)</option>
                </select>
            </div>
            <div class="col-md-2">
                <button class="btn btn-primary btn-sm w-100">Generate GSTR-1</button>
            </div>
            <div class="col-md-4 text-end">
                <a href="#" class="btn btn-outline-success btn-sm" onclick="exportCSV()">
                    <i class="fas fa-file-csv me-1"></i>Export CSV
                </a>
                <a href="#" class="btn btn-outline-primary btn-sm ms-1" onclick="exportJSON()">
                    <i class="fas fa-file-code me-1"></i>Export JSON
                </a>
            </div>
        </form>
    </div>
</div>

<!-- Period Banner -->
<div class="alert alert-info py-2">
    <strong>Period:</strong> <?= date('d M Y', strtotime($fromDate)) ?> to <?= date('d M Y', strtotime($toDate)) ?>
    &nbsp;|&nbsp; <strong>Total Invoices:</strong> <?= count($b2b) + count($b2c) ?>
    &nbsp;|&nbsp; <strong>Taxable Value:</strong> <?= Currency::format($totalTaxable, $companyId) ?>
    &nbsp;|&nbsp; <strong>Total Tax:</strong> <?= Currency::format($totalTax, $companyId) ?>
</div>

<!-- Summary Cards -->
<div class="row g-3 mb-4">
    <div class="col-md-3">
        <div class="summary-card blue">
            <div class="label">B2B Invoices (with GSTIN)</div>
            <div class="value"><?= count($b2b) ?></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="summary-card">
            <div class="label">B2C Invoices</div>
            <div class="value"><?= count($b2c) ?></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="summary-card green">
            <div class="label">Total Taxable Value</div>
            <div class="value" style="font-size:16px"><?= Currency::format($totalTaxable, $companyId) ?></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="summary-card red">
            <div class="label">Total Tax (GST)</div>
            <div class="value" style="font-size:16px"><?= Currency::format($totalTax, $companyId) ?></div>
        </div>
    </div>
</div>

<!-- Section 4A: B2B Invoices -->
<div class="card mb-3">
    <div class="card-header">
        <strong>4A — B2B Invoices (Registered Buyers)</strong>
    </div>
    <div class="table-responsive">
        <table class="stmt-table">
            <thead>
                <tr>
                    <th>Invoice No</th>
                    <th>Date</th>
                    <th>Customer</th>
                    <th>GSTIN</th>
                    <th class="text-end">Taxable Value</th>
                    <th class="text-end">CGST</th>
                    <th class="text-end">SGST</th>
                    <th class="text-end">IGST</th>
                    <th class="text-end">Total</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($b2b)): ?>
                <tr><td colspan="9" class="text-center text-muted py-3">No B2B invoices for this period</td></tr>
                <?php else: ?>
                <?php foreach ($b2b as $inv): ?>
                <tr>
                    <td><a href="<?= BASE_URL ?>modules/sales/invoices/view.php?id=<?= $inv['id'] ?>" class="text-decoration-none"><?= htmlspecialchars($inv['voucher_no'] ?? $inv['id']) ?></a></td>
                    <td class="small"><?= date('d M Y', strtotime($inv['invoice_date'])) ?></td>
                    <td><?= htmlspecialchars($inv['customer_name']) ?></td>
                    <td><code><?= htmlspecialchars($inv['gstin'] ?? '') ?></code></td>
                    <td class="text-end"><?= Currency::format((float)$inv['taxable_amt'], $companyId) ?></td>
                    <td class="text-end"><?= Currency::format((float)$inv['cgst_amt'], $companyId) ?></td>
                    <td class="text-end"><?= Currency::format((float)$inv['sgst_amt'], $companyId) ?></td>
                    <td class="text-end"><?= Currency::format((float)$inv['igst_amt'], $companyId) ?></td>
                    <td class="text-end fw-semibold"><?= Currency::format((float)$inv['grand_total'], $companyId) ?></td>
                </tr>
                <?php endforeach; ?>
                <tr class="table-secondary fw-bold">
                    <td colspan="4">B2B Total</td>
                    <td class="text-end"><?= Currency::format(array_sum(array_column($b2b,'taxable_amt')), $companyId) ?></td>
                    <td class="text-end"><?= Currency::format(array_sum(array_column($b2b,'cgst_amt')), $companyId) ?></td>
                    <td class="text-end"><?= Currency::format(array_sum(array_column($b2b,'sgst_amt')), $companyId) ?></td>
                    <td class="text-end"><?= Currency::format(array_sum(array_column($b2b,'igst_amt')), $companyId) ?></td>
                    <td class="text-end"><?= Currency::format(array_sum(array_column($b2b,'grand_total')), $companyId) ?></td>
                </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Section 5: B2C Invoices -->
<div class="card mb-3">
    <div class="card-header"><strong>5 — B2C Invoices (Unregistered Buyers)</strong></div>
    <div class="table-responsive">
        <table class="stmt-table">
            <thead>
                <tr>
                    <th>Invoice No</th>
                    <th>Date</th>
                    <th>Customer</th>
                    <th class="text-end">Taxable Value</th>
                    <th class="text-end">CGST</th>
                    <th class="text-end">SGST</th>
                    <th class="text-end">Total</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($b2c)): ?>
                <tr><td colspan="7" class="text-center text-muted py-3">No B2C invoices for this period</td></tr>
                <?php else: ?>
                <?php foreach ($b2c as $inv): ?>
                <tr>
                    <td><?= htmlspecialchars($inv['voucher_no']) ?></td>
                    <td class="small"><?= date('d M Y', strtotime($inv['invoice_date'])) ?></td>
                    <td><?= htmlspecialchars($inv['customer_name']) ?></td>
                    <td class="text-end"><?= Currency::format((float)$inv['taxable_amt'], $companyId) ?></td>
                    <td class="text-end"><?= Currency::format((float)$inv['cgst_amt'], $companyId) ?></td>
                    <td class="text-end"><?= Currency::format((float)$inv['sgst_amt'], $companyId) ?></td>
                    <td class="text-end fw-semibold"><?= Currency::format((float)$inv['grand_total'], $companyId) ?></td>
                </tr>
                <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
function exportCSV() {
    const rows = [['Invoice No','Date','Customer','GSTIN','Taxable','CGST','SGST','IGST','Total']];
    // Populated from PHP data via inline JSON
    const data = <?= json_encode(array_merge($b2b,$b2c)) ?>;
    data.forEach(d => rows.push([d.voucher_no, d.invoice_date, d.customer_name, d.gstin||'', d.taxable_amt, d.cgst_amt, d.sgst_amt, d.igst_amt||0, d.grand_total]));
    const csv = rows.map(r => r.map(v => '"' + String(v).replace(/"/g,'""') + '"').join(',')).join('\n');
    const a = document.createElement('a');
    a.href = 'data:text/csv;charset=utf-8,' + encodeURIComponent(csv);
    a.download = 'GSTR1_<?= $year ?>_<?= str_pad($month,2,'0',STR_PAD_LEFT) ?>.csv';
    a.click();
}

function exportJSON() {
    const data = <?= json_encode(array_merge($b2b,$b2c)) ?>;
    const a = document.createElement('a');
    a.href = 'data:application/json;charset=utf-8,' + encodeURIComponent(JSON.stringify(data, null, 2));
    a.download = 'GSTR1_<?= $year ?>_<?= str_pad($month,2,'0',STR_PAD_LEFT) ?>.json';
    a.click();
}
</script>

<?php include BASE_PATH . 'templates/footer.php'; ?>
