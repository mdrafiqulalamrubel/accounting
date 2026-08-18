<?php
/**
 * modules/payroll/payroll_export.php — Payroll CSV Export
 */
require_once '../../config/config.php';
Auth::check();
$companyId = Auth::companyId();

$runId = (int)($_GET['id'] ?? 0);
$run   = Database::fetchOne(
    'SELECT * FROM payroll_runs WHERE id=? AND company_id=?', [$runId, $companyId]
);
if (!$run) exit('Not found.');

$period   = date('F_Y', mktime(0,0,0,$run['pay_month'],1,$run['pay_year']));
$filename = "payroll_{$period}.csv";

$details = Database::fetchAll(
    'SELECT pd.*,
            e.employee_code, e.name AS employee_name, e.pan, e.pf_number,
            e.esi_number, e.uan, e.bank_name, e.bank_account_no, e.bank_ifsc,
            d.name AS department_name, dg.name AS designation_name
     FROM payroll_details pd
     JOIN employees e ON e.id=pd.employee_id
     LEFT JOIN departments d ON d.id=e.department_id
     LEFT JOIN designations dg ON dg.id=e.designation_id
     WHERE pd.payroll_run_id=? ORDER BY e.name',
    [$runId]
);

header('Content-Type: text/csv; charset=utf-8');
header("Content-Disposition: attachment; filename=\"$filename\"");
$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF");

// Header
fputcsv($out, ['Payroll Register', date('F Y', mktime(0,0,0,$run['pay_month'],1,$run['pay_year']))]);
fputcsv($out, ['From:', $run['from_date'], 'To:', $run['to_date']]);
fputcsv($out, []);
fputcsv($out, [
    'Code','Employee Name','Department','Designation',
    'PAN','PF Number','UAN','ESI Number',
    'Working Days','Present Days','LOP Days','OT Hrs',
    'Gross Salary','PF Employee','ESI Employee','TDS',
    'Prof Tax','Total Deductions','Net Salary',
    'PF Employer','ESI Employer',
    'Bank Name','Account No','IFSC',
]);

foreach ($details as $d) {
    fputcsv($out, [
        $d['employee_code'],
        $d['employee_name'],
        $d['department_name'] ?? '',
        $d['designation_name'] ?? '',
        $d['pan'] ?? '',
        $d['pf_number'] ?? '',
        $d['uan'] ?? '',
        $d['esi_number'] ?? '',
        $d['working_days'],
        number_format($d['present_days'],2),
        number_format($d['loss_of_pay_days'],2),
        number_format($d['overtime_hrs'],2),
        number_format($d['gross_salary'],2),
        number_format($d['pf_employee'],2),
        number_format($d['esi_employee'],2),
        number_format($d['tds_amount'],2),
        '', // PT not stored separately; could be added
        number_format($d['total_deductions'],2),
        number_format($d['net_salary'],2),
        number_format($d['pf_employer'],2),
        number_format($d['esi_employer'],2),
        $d['bank_name'] ?? '',
        $d['bank_account_no'] ?? '',
        $d['bank_ifsc'] ?? '',
    ]);
}

// Totals
fputcsv($out, []);
fputcsv($out, ['','','','','','','','','','','','',
    number_format($run['total_gross'],2),'','','','',
    number_format($run['total_deductions'],2),
    number_format($run['total_net'],2),'','','','','',
]);

fclose($out);
exit;
