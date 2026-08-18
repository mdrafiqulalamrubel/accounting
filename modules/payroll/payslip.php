<?php
/**
 * modules/payroll/payslip.php — Individual Employee Payslip (Printable)
 */
require_once '../../config/config.php';
require_once 'Payroll.php';

Auth::check();
$companyId = Auth::companyId();

$detailId = (int)($_GET['detail_id'] ?? 0);
$empId    = (int)($_GET['employee_id'] ?? 0);

// Find the payroll detail
if ($detailId) {
    $detail = Database::fetchOne(
        'SELECT pd.*,
                pr.pay_month, pr.pay_year, pr.from_date, pr.to_date, pr.status,
                e.employee_code, e.name AS employee_name, e.pan, e.pf_number,
                e.esi_number, e.uan, e.bank_name, e.bank_account_no, e.bank_ifsc,
                e.dob, e.join_date, e.email, e.phone,
                d.name AS department_name, dg.name AS designation_name
         FROM payroll_details pd
         JOIN payroll_runs pr ON pr.id=pd.payroll_run_id
         JOIN employees e ON e.id=pd.employee_id
         LEFT JOIN departments d ON d.id=e.department_id
         LEFT JOIN designations dg ON dg.id=e.designation_id
         WHERE pd.id=? AND pr.company_id=?',
        [$detailId, $companyId]
    );
} elseif ($empId) {
    // Latest payslip for employee
    $detail = Database::fetchOne(
        'SELECT pd.*,
                pr.pay_month, pr.pay_year, pr.from_date, pr.to_date, pr.status,
                e.employee_code, e.name AS employee_name, e.pan, e.pf_number,
                e.esi_number, e.uan, e.bank_name, e.bank_account_no, e.bank_ifsc,
                e.dob, e.join_date, e.email, e.phone,
                d.name AS department_name, dg.name AS designation_name
         FROM payroll_details pd
         JOIN payroll_runs pr ON pr.id=pd.payroll_run_id
         JOIN employees e ON e.id=pd.employee_id
         LEFT JOIN departments d ON d.id=e.department_id
         LEFT JOIN designations dg ON dg.id=e.designation_id
         WHERE pd.employee_id=? AND pr.company_id=? AND pr.status IN ("approved","paid")
         ORDER BY pr.pay_year DESC, pr.pay_month DESC LIMIT 1',
        [$empId, $companyId]
    );
}

if (!$detail) { die('Payslip not found.'); }

$company = Company::getCurrent();
$period  = date('F Y', mktime(0,0,0,$detail['pay_month'],1,$detail['pay_year']));
$pageTitle = "Payslip — {$detail['employee_name']} — $period";

// Get component details
$compDetails = Database::fetchAll(
    'SELECT pcd.*, sc.name, sc.code, sc.component_type
     FROM payroll_component_details pcd
     JOIN salary_components sc ON sc.id=pcd.component_id
     WHERE pcd.payroll_detail_id=?
     ORDER BY sc.component_type, sc.code',
    [$detail['id']]
);

$earnings     = array_filter($compDetails, fn($c) => $c['component_type'] === 'earning');
$deductions   = array_filter($compDetails, fn($c) => $c['component_type'] === 'deduction');
$employerContribs = array_filter($compDetails, fn($c) => $c['component_type'] === 'employer_contribution');

// Number to words (simplified)
function numberToWords(float $amount): string {
    $ones = ['','One','Two','Three','Four','Five','Six','Seven','Eight','Nine',
             'Ten','Eleven','Twelve','Thirteen','Fourteen','Fifteen','Sixteen',
             'Seventeen','Eighteen','Nineteen'];
    $tens = ['','','Twenty','Thirty','Forty','Fifty','Sixty','Seventy','Eighty','Ninety'];
    $n = (int)$amount;
    if ($n === 0) return 'Zero';
    $result = '';
    if ($n >= 100000) {
        $result .= numberToWords(floor($n/100000)) . ' Lakh ';
        $n %= 100000;
    }
    if ($n >= 1000) {
        $result .= numberToWords(floor($n/1000)) . ' Thousand ';
        $n %= 1000;
    }
    if ($n >= 100) {
        $result .= $ones[floor($n/100)] . ' Hundred ';
        $n %= 100;
    }
    if ($n >= 20) {
        $result .= $tens[floor($n/10)] . ' ';
        $n %= 10;
    }
    if ($n > 0) $result .= $ones[$n] . ' ';
    return trim($result);
}

$netWords = numberToWords($detail['net_salary']) . ' Only';

include '../../templates/header.php';
?>

<!-- Print Controls (screen only) -->
<div class="d-flex gap-2 mb-3 no-print">
    <button class="btn btn-primary" onclick="window.print()">
        <i class="fas fa-print me-1"></i> Print Payslip
    </button>
    <a href="payroll_view.php?id=<?= $detail['payroll_run_id'] ?>"
       class="btn btn-outline-secondary">
        <i class="fas fa-arrow-left me-1"></i> Back to Payroll
    </a>
    <a href="?detail_id=<?= $detailId ?>&print=1" target="_blank"
       class="btn btn-outline-info">
        <i class="fas fa-external-link-alt me-1"></i> Open in New Tab
    </a>
</div>

<!-- ================================================================
     PAYSLIP DOCUMENT
     ================================================================ -->
<div class="payslip-wrapper" id="payslipDoc">
    <!-- Company Header -->
    <div class="payslip-header">
        <div class="d-flex justify-content-between align-items-start mb-3">
            <div>
                <?php if (!empty($company['logo'])): ?>
                <img src="<?= BASE_URL ?>assets/uploads/<?= htmlspecialchars($company['logo']) ?>"
                     alt="Logo" style="max-height:50px;max-width:160px" class="mb-2"><br>
                <?php endif; ?>
                <h5 class="mb-0"><?= htmlspecialchars($company['name'] ?? APP_NAME) ?></h5>
                <?php if (!empty($company['address'])): ?>
                <small><?= nl2br(htmlspecialchars($company['address'])) ?></small>
                <?php endif; ?>
                <?php if (!empty($company['phone'])): ?>
                <small class="d-block">Ph: <?= htmlspecialchars($company['phone']) ?></small>
                <?php endif; ?>
            </div>
            <div class="text-end">
                <div class="payslip-title">PAYSLIP</div>
                <div class="payslip-period"><?= $period ?></div>
                <small class="text-muted">
                    <?= date('d M Y', strtotime($detail['from_date'])) ?> to
                    <?= date('d M Y', strtotime($detail['to_date'])) ?>
                </small>
            </div>
        </div>
        <hr>

        <!-- Employee Info Grid -->
        <div class="row g-0 mb-3">
            <div class="col-6">
                <table class="emp-info-table">
                    <tr><td class="label">Employee Name</td><td>: <strong><?= htmlspecialchars($detail['employee_name']) ?></strong></td></tr>
                    <tr><td class="label">Employee Code</td><td>: <?= htmlspecialchars($detail['employee_code']) ?></td></tr>
                    <tr><td class="label">Department</td><td>: <?= htmlspecialchars($detail['department_name'] ?? '—') ?></td></tr>
                    <tr><td class="label">Designation</td><td>: <?= htmlspecialchars($detail['designation_name'] ?? '—') ?></td></tr>
                    <tr><td class="label">Date of Joining</td><td>: <?= $detail['join_date'] ? date('d M Y', strtotime($detail['join_date'])) : '—' ?></td></tr>
                </table>
            </div>
            <div class="col-6">
                <table class="emp-info-table">
                    <tr><td class="label">PAN</td><td>: <?= htmlspecialchars($detail['pan'] ?? '—') ?></td></tr>
                    <tr><td class="label">PF Number</td><td>: <?= htmlspecialchars($detail['pf_number'] ?? '—') ?></td></tr>
                    <tr><td class="label">UAN</td><td>: <?= htmlspecialchars($detail['uan'] ?? '—') ?></td></tr>
                    <tr><td class="label">ESI Number</td><td>: <?= htmlspecialchars($detail['esi_number'] ?? '—') ?></td></tr>
                    <tr><td class="label">Bank A/C</td>
                        <td>: <?= htmlspecialchars($detail['bank_account_no'] ?? '—') ?>
                            <?php if ($detail['bank_name']): ?>
                            (<?= htmlspecialchars($detail['bank_name']) ?>)
                            <?php endif; ?>
                        </td>
                    </tr>
                </table>
            </div>
        </div>

        <!-- Attendance Row -->
        <div class="att-row">
            <div class="att-cell">
                <div class="att-label">Working Days</div>
                <div class="att-value"><?= (int)$detail['working_days'] ?></div>
            </div>
            <div class="att-cell">
                <div class="att-label">Days Present</div>
                <div class="att-value text-success"><?= number_format($detail['present_days'],1) ?></div>
            </div>
            <div class="att-cell">
                <div class="att-label">Loss of Pay</div>
                <div class="att-value text-danger"><?= number_format($detail['loss_of_pay_days'],1) ?></div>
            </div>
            <div class="att-cell">
                <div class="att-label">Overtime (Hrs)</div>
                <div class="att-value"><?= number_format($detail['overtime_hrs'],1) ?></div>
            </div>
        </div>
    </div>

    <!-- Salary Table -->
    <table class="payslip-table">
        <thead>
            <tr>
                <th colspan="2" class="text-center text-success" style="width:50%">EARNINGS</th>
                <th colspan="2" class="text-center text-danger" style="width:50%">DEDUCTIONS</th>
            </tr>
            <tr>
                <th>Component</th>
                <th class="text-end">Amount</th>
                <th>Component</th>
                <th class="text-end">Amount</th>
            </tr>
        </thead>
        <tbody>
        <?php
        $earningsArr   = array_values($earnings);
        $deductionsArr = array_values($deductions);
        $rows = max(count($earningsArr), count($deductionsArr));
        for ($r = 0; $r < $rows; $r++):
            $e = $earningsArr[$r] ?? null;
            $d = $deductionsArr[$r] ?? null;
        ?>
        <tr>
            <td><?= $e ? htmlspecialchars($e['name']) : '' ?></td>
            <td class="text-end"><?= $e ? Currency::format($e['amount'], $companyId) : '' ?></td>
            <td><?= $d ? htmlspecialchars($d['name']) : '' ?></td>
            <td class="text-end text-danger"><?= $d ? Currency::format($d['amount'], $companyId) : '' ?></td>
        </tr>
        <?php endfor; ?>
        </tbody>
        <tfoot>
            <tr class="total-row">
                <td class="fw-bold">Gross Salary</td>
                <td class="text-end fw-bold text-success"><?= Currency::format($detail['gross_salary'], $companyId) ?></td>
                <td class="fw-bold">Total Deductions</td>
                <td class="text-end fw-bold text-danger"><?= Currency::format($detail['total_deductions'], $companyId) ?></td>
            </tr>
        </tfoot>
    </table>

    <!-- Employer Contributions (informational) -->
    <?php if (!empty($employerContribs)): ?>
    <div class="mt-2 mb-2">
        <small class="text-muted fw-bold">Employer Contributions (not deducted from salary):</small>
        <?php foreach ($employerContribs as $ec): ?>
        <small class="ms-3 text-muted"><?= htmlspecialchars($ec['name']) ?>: <?= Currency::format($ec['amount'], $companyId) ?></small>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <!-- Net Pay Box -->
    <div class="net-pay-box">
        <div class="d-flex justify-content-between align-items-center">
            <div>
                <div class="net-label">NET PAY (Take Home)</div>
                <div class="net-words"><?= $netWords ?></div>
            </div>
            <div class="net-amount"><?= Currency::format($detail['net_salary'], $companyId) ?></div>
        </div>
    </div>

    <!-- Footer Signatures -->
    <div class="payslip-footer">
        <div class="sig-block">
            <div class="sig-line"></div>
            <div>Employee Signature</div>
        </div>
        <div class="sig-block text-end">
            <div class="sig-line"></div>
            <div>Authorized Signatory</div>
        </div>
    </div>

    <div class="payslip-note">
        This is a computer-generated payslip and does not require a physical signature.
    </div>
</div>

<style>
/* Payslip Styles */
.payslip-wrapper {
    max-width: 800px;
    margin: 0 auto;
    background: #fff;
    border: 1px solid #dee2e6;
    border-radius: 8px;
    padding: 28px;
    font-size: 13px;
}
.payslip-title {
    font-size: 22px;
    font-weight: 700;
    color: #1e40af;
    letter-spacing: 2px;
}
.payslip-period {
    font-size: 15px;
    font-weight: 600;
    color: #374151;
}
.emp-info-table td { padding: 2px 6px; font-size: 12px; }
.emp-info-table td.label { color: #6B7280; white-space: nowrap; min-width: 120px; }
.att-row {
    display: flex;
    border: 1px solid #E5E7EB;
    border-radius: 6px;
    overflow: hidden;
    margin-bottom: 16px;
}
.att-cell {
    flex: 1;
    text-align: center;
    padding: 10px 8px;
    border-right: 1px solid #E5E7EB;
    background: #F9FAFB;
}
.att-cell:last-child { border-right: none; }
.att-label { font-size: 10px; color: #6B7280; text-transform: uppercase; letter-spacing: 0.5px; }
.att-value { font-size: 18px; font-weight: 700; margin-top: 4px; }
.payslip-table { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
.payslip-table th { background: #F3F4F6; padding: 8px; border: 1px solid #E5E7EB; font-size: 12px; }
.payslip-table td { padding: 6px 8px; border: 1px solid #E5E7EB; font-size: 12px; }
.payslip-table .total-row td { background: #F9FAFB; border-top: 2px solid #374151; padding: 8px; }
.net-pay-box {
    background: linear-gradient(135deg, #1e40af, #2563eb);
    color: white;
    border-radius: 8px;
    padding: 16px 20px;
    margin-bottom: 20px;
}
.net-label { font-size: 12px; text-transform: uppercase; letter-spacing: 1px; opacity: 0.85; }
.net-words { font-size: 11px; opacity: 0.8; margin-top: 4px; font-style: italic; }
.net-amount { font-size: 28px; font-weight: 700; }
.payslip-footer { display: flex; justify-content: space-between; margin-top: 40px; margin-bottom: 20px; }
.sig-block { width: 180px; }
.sig-line { border-top: 1px solid #374151; margin-bottom: 6px; }
.payslip-note { font-size: 10px; color: #9CA3AF; text-align: center; border-top: 1px solid #E5E7EB; padding-top: 10px; }

@media print {
    .no-print { display: none !important; }
    .payslip-wrapper {
        border: none;
        border-radius: 0;
        padding: 15px;
        max-width: 100%;
        box-shadow: none;
    }
    body { font-size: 11px; margin: 0; }
    @page { margin: 10mm; size: A4; }
    .net-pay-box { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
}
@media screen { .print-header { display: none; } }
</style>

<?php include '../../templates/footer.php'; ?>
