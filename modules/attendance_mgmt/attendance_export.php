<?php
/**
 * modules/attendance_mgmt/attendance_export.php — Attendance CSV Export
 */
require_once '../../config/config.php';
Auth::check();
$companyId = Auth::companyId();

$month  = max(1, min(12, (int)($_GET['month'] ?? date('n'))));
$year   = (int)($_GET['year'] ?? date('Y'));
$deptId = (int)($_GET['department_id'] ?? 0);

$monthStart  = sprintf('%04d-%02d-01', $year, $month);
$monthEnd    = date('Y-m-t', strtotime($monthStart));
$daysInMonth = (int)date('t', strtotime($monthStart));
$monthName   = date('F_Y', strtotime($monthStart));

$empWhere  = 'e.company_id=? AND e.is_active=1';
$empParams = [$companyId];
if ($deptId) { $empWhere .= ' AND e.department_id=?'; $empParams[] = $deptId; }

$employees = Database::fetchAll(
    "SELECT e.id, e.employee_code, e.name, d.name AS department_name
     FROM employees e LEFT JOIN departments d ON d.id=e.department_id
     WHERE $empWhere ORDER BY e.name",
    $empParams
);

$attendance = Database::fetchAll(
    'SELECT employee_id, att_date, status, overtime_hrs
     FROM attendance WHERE company_id=? AND att_date BETWEEN ? AND ?',
    [$companyId, $monthStart, $monthEnd]
);

$attMap = [];
foreach ($attendance as $a) {
    $attMap[$a['employee_id']][$a['att_date']] = $a;
}

$filename = "attendance_{$monthName}.csv";
header('Content-Type: text/csv; charset=utf-8');
header("Content-Disposition: attachment; filename=\"$filename\"");
$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF");

// Header row
$headerRow = ['Code', 'Employee', 'Department'];
for ($d = 1; $d <= $daysInMonth; $d++) {
    $dateStr = sprintf('%04d-%02d-%02d', $year, $month, $d);
    $headerRow[] = $d . ' ' . date('D', strtotime($dateStr));
}
$headerRow = array_merge($headerRow, ['Present', 'Absent', 'Half Day', 'Leave', 'Holiday', 'Weekly Off', 'OT Hrs', 'Eff. Days']);
fputcsv($out, $headerRow);

$statusShort = ['present'=>'P','absent'=>'A','half_day'=>'H','leave'=>'L','holiday'=>'Ho','weekly_off'=>'W'];

foreach ($employees as $emp) {
    $eid = $emp['id'];
    $row = [$emp['employee_code'], $emp['name'], $emp['department_name'] ?? ''];

    $present = $absent = $half = $leave = $holiday = $woff = $ot = 0;
    for ($d = 1; $d <= $daysInMonth; $d++) {
        $dateStr = sprintf('%04d-%02d-%02d', $year, $month, $d);
        $rec     = $attMap[$eid][$dateStr] ?? null;
        $status  = $rec['status'] ?? '';
        $row[]   = $status ? ($statusShort[$status] ?? $status) : '';
        if ($status === 'present')    $present++;
        elseif ($status === 'absent') $absent++;
        elseif ($status === 'half_day') $half++;
        elseif ($status === 'leave')  $leave++;
        elseif ($status === 'holiday') $holiday++;
        elseif ($status === 'weekly_off') $woff++;
        $ot += (float)($rec['overtime_hrs'] ?? 0);
    }
    $effDays = $present + ($half * 0.5) + $leave;
    $row = array_merge($row, [$present, $absent, $half, $leave, $holiday, $woff, $ot, $effDays]);
    fputcsv($out, $row);
}

fclose($out);
exit;
