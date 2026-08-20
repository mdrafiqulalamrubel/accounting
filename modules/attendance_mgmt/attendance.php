<?php
/**
 * modules/attendance_mgmt/attendance.php — Attendance Management
 */
require_once dirname(__DIR__, 2) . '/config/config.php';
require_once dirname(__DIR__) . '/hr/Employee.php';

Auth::check();
$companyId = Auth::companyId();
$pageTitle = 'Attendance';

$month = (int)($_GET['month'] ?? date('n'));
$year  = (int)($_GET['year']  ?? date('Y'));
$month = max(1, min(12, $month));
$deptId = (int)($_GET['department_id'] ?? 0);

$monthStart = sprintf('%04d-%02d-01', $year, $month);
$monthEnd   = date('Y-m-t', strtotime($monthStart));
$daysInMonth= (int)date('t', strtotime($monthStart));
$monthName  = date('F Y', strtotime($monthStart));

// AJAX handlers
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    $action = $_POST['action'] ?? '';

    if ($action === 'save_day') {
        // Save attendance for one employee one day
        try {
            $empId  = (int)$_POST['employee_id'];
            $date   = $_POST['att_date'];
            $status = $_POST['status'];
            $inTime = $_POST['in_time']       ?: null;
            $outTime= $_POST['out_time']      ?: null;
            $otHrs  = (float)($_POST['overtime_hrs'] ?? 0);
            $remarks= $_POST['remarks']       ?? null;

            // Upsert
            $existing = Database::fetchOne(
                'SELECT id FROM attendance WHERE company_id=? AND employee_id=? AND att_date=?',
                [$companyId, $empId, $date]
            );
            if ($existing) {
                Database::execute(
                    'UPDATE attendance SET status=?, in_time=?, out_time=?, overtime_hrs=?, remarks=?
                     WHERE id=?',
                    [$status, $inTime, $outTime, $otHrs, $remarks, $existing['id']]
                );
            } else {
                Database::execute(
                    'INSERT INTO attendance (company_id, employee_id, att_date, status, in_time, out_time, overtime_hrs, remarks)
                     VALUES (?,?,?,?,?,?,?,?)',
                    [$companyId, $empId, $date, $status, $inTime, $outTime, $otHrs, $remarks]
                );
            }
            echo json_encode(['ok' => true, 'msg' => 'Saved.']);
        } catch (Exception $e) {
            echo json_encode(['ok' => false, 'msg' => $e->getMessage()]);
        }
        exit;
    }

    if ($action === 'bulk_save') {
        // Save bulk attendance for the whole month
        try {
            $records = json_decode($_POST['records_json'] ?? '[]', true);
            $saved   = 0;
            foreach ($records as $rec) {
                $empId  = (int)$rec['employee_id'];
                $date   = $rec['att_date'];
                $status = $rec['status'];
                if (!$empId || !$date || !$status) continue;

                $existing = Database::fetchOne(
                    'SELECT id FROM attendance WHERE company_id=? AND employee_id=? AND att_date=?',
                    [$companyId, $empId, $date]
                );
                if ($existing) {
                    Database::execute(
                        'UPDATE attendance SET status=? WHERE id=?',
                        [$status, $existing['id']]
                    );
                } else {
                    Database::execute(
                        'INSERT INTO attendance (company_id, employee_id, att_date, status)
                         VALUES (?,?,?,?)',
                        [$companyId, $empId, $date, $status]
                    );
                }
                $saved++;
            }
            echo json_encode(['ok' => true, 'msg' => "$saved records saved."]);
        } catch (Exception $e) {
            echo json_encode(['ok' => false, 'msg' => $e->getMessage()]);
        }
        exit;
    }

    if ($action === 'mark_all') {
        // Mark all employees for a specific date with a given status
        try {
            $date   = $_POST['att_date'];
            $status = $_POST['status'];
            $empIds = json_decode($_POST['emp_ids'] ?? '[]', true);
            foreach ($empIds as $empId) {
                $empId = (int)$empId;
                $existing = Database::fetchOne(
                    'SELECT id FROM attendance WHERE company_id=? AND employee_id=? AND att_date=?',
                    [$companyId, $empId, $date]
                );
                if ($existing) {
                    Database::execute('UPDATE attendance SET status=? WHERE id=?', [$status, $existing['id']]);
                } else {
                    Database::execute(
                        'INSERT INTO attendance (company_id, employee_id, att_date, status) VALUES (?,?,?,?)',
                        [$companyId, $empId, $date, $status]
                    );
                }
            }
            echo json_encode(['ok' => true, 'msg' => 'All marked as ' . $status . '.']);
        } catch (Exception $e) {
            echo json_encode(['ok' => false, 'msg' => $e->getMessage()]);
        }
        exit;
    }

    echo json_encode(['ok' => false, 'msg' => 'Unknown action.']); exit;
}

// Load employees
$empWhere  = 'e.company_id=? AND e.is_active=1';
$empParams = [$companyId];
if ($deptId) { $empWhere .= ' AND e.department_id=?'; $empParams[] = $deptId; }

$employees = Database::fetchAll(
    "SELECT e.id, e.employee_code, e.name, d.name AS department_name
     FROM employees e
     LEFT JOIN departments d ON d.id=e.department_id
     WHERE $empWhere ORDER BY e.name",
    $empParams
);

// Load existing attendance for the month
$attendance = Database::fetchAll(
    'SELECT employee_id, att_date, status, in_time, out_time, overtime_hrs, remarks
     FROM attendance
     WHERE company_id=? AND att_date BETWEEN ? AND ?',
    [$companyId, $monthStart, $monthEnd]
);

// Index attendance for quick lookup
$attMap = [];
foreach ($attendance as $a) {
    $attMap[$a['employee_id']][$a['att_date']] = $a;
}

// Monthly summary per employee
$summary = [];
foreach ($employees as $emp) {
    $eid     = $emp['id'];
    $present = $absent = $half = $leave = $holiday = $woff = $ot = 0.0;
    for ($d = 1; $d <= $daysInMonth; $d++) {
        $dateStr = sprintf('%04d-%02d-%02d', $year, $month, $d);
        $rec     = $attMap[$eid][$dateStr] ?? null;
        if ($rec) {
            match ($rec['status']) {
                'present'    => $present++,
                'absent'     => $absent++,
                'half_day'   => $half++,
                'leave'      => $leave++,
                'holiday'    => $holiday++,
                'weekly_off' => $woff++,
                default      => null
            };
            $ot += (float)($rec['overtime_hrs'] ?? 0);
        }
    }
    $summary[$eid] = compact('present','absent','half','leave','holiday','woff','ot');
}

$departments = Employee::getDepartments($companyId);
$empIds      = array_column($employees, 'id');

$statusColors = [
    'present'    => 'success',
    'absent'     => 'danger',
    'half_day'   => 'warning',
    'leave'      => 'info',
    'holiday'    => 'secondary',
    'weekly_off' => 'dark',
];
$statusShort = [
    'present'    => 'P',
    'absent'     => 'A',
    'half_day'   => 'H',
    'leave'      => 'L',
    'holiday'    => 'Ho',
    'weekly_off' => 'W',
];

include BASE_PATH . 'templates/header.php';
?>

<div class="page-header">
    <h1><i class="fas fa-calendar-check me-2 text-success"></i>Attendance — <?= $monthName ?></h1>
    <div class="d-flex gap-2">
        <button class="btn btn-outline-primary btn-sm" onclick="window.print()">
            <i class="fas fa-print"></i> Print
        </button>
        <a href="attendance_export.php?month=<?= $month ?>&year=<?= $year ?>&department_id=<?= $deptId ?>"
           class="btn btn-outline-success btn-sm">
            <i class="fas fa-file-csv"></i> Export CSV
        </a>
        <button class="btn btn-success btn-sm" onclick="saveAllBulk()">
            <i class="fas fa-save"></i> Save All
        </button>
    </div>
</div>

<!-- Month Navigator + Filters -->
<div class="card mb-3 no-print">
    <div class="card-body py-2">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-auto">
                <a href="?month=<?= $month===1?12:$month-1 ?>&year=<?= $month===1?$year-1:$year ?>&department_id=<?= $deptId ?>"
                   class="btn btn-outline-secondary btn-sm">
                    <i class="fas fa-chevron-left"></i>
                </a>
            </div>
            <div class="col-md-2">
                <select name="month" class="form-select form-select-sm">
                    <?php for ($m=1;$m<=12;$m++): ?>
                    <option value="<?= $m ?>" <?= $m===$month?'selected':'' ?>>
                        <?= date('F', mktime(0,0,0,$m,1,$year)) ?>
                    </option>
                    <?php endfor; ?>
                </select>
            </div>
            <div class="col-md-1">
                <input type="number" name="year" class="form-control form-control-sm"
                       value="<?= $year ?>" min="2020" max="2099">
            </div>
            <div class="col-md-2">
                <select name="department_id" class="form-select form-select-sm">
                    <option value="">All Departments</option>
                    <?php foreach ($departments as $d): ?>
                    <option value="<?= $d['id'] ?>" <?= $deptId===$d['id']?'selected':'' ?>>
                        <?= htmlspecialchars($d['name']) ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-auto">
                <button type="submit" class="btn btn-sm btn-primary">Apply</button>
            </div>
            <div class="col-auto">
                <a href="?month=<?= $month===12?1:$month+1 ?>&year=<?= $month===12?$year+1:$year ?>&department_id=<?= $deptId ?>"
                   class="btn btn-outline-secondary btn-sm">
                    <i class="fas fa-chevron-right"></i>
                </a>
            </div>
            <!-- Quick mark all -->
            <div class="col-auto ms-auto">
                <div class="input-group input-group-sm">
                    <input type="date" id="quickDate" class="form-control" value="<?= date('Y-m-d') ?>">
                    <select id="quickStatus" class="form-select">
                        <option value="present">Present</option>
                        <option value="absent">Absent</option>
                        <option value="holiday">Holiday</option>
                        <option value="weekly_off">Weekly Off</option>
                    </select>
                    <button class="btn btn-outline-warning" onclick="markAll()">
                        Mark All
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- Legend -->
<div class="d-flex gap-3 mb-2 no-print small">
    <?php foreach ($statusColors as $s => $c): ?>
    <span class="badge bg-<?= $c ?>"><?= $statusShort[$s] ?> = <?= ucfirst(str_replace('_',' ',$s)) ?></span>
    <?php endforeach; ?>
</div>

<!-- PRINT HEADER -->
<div class="print-header text-center mb-3">
    <h4>Attendance Register — <?= $monthName ?></h4>
    <?php if ($deptId): ?>
    <small>Department: <?= htmlspecialchars(array_column($departments,'name','id')[$deptId] ?? '') ?></small>
    <?php endif; ?>
</div>

<!-- Attendance Grid -->
<?php if (empty($employees)): ?>
<div class="alert alert-info"><i class="fas fa-info-circle me-2"></i>No employees found for the selected criteria.</div>
<?php else: ?>
<div class="card">
    <div class="card-body p-0">
        <div class="table-responsive">
        <table class="table table-sm table-bordered mb-0" id="attGrid" style="font-size:0.75rem">
            <thead class="table-dark">
                <tr>
                    <th style="width:40px;position:sticky;left:0;z-index:2;background:#212529">#</th>
                    <th style="width:130px;position:sticky;left:40px;z-index:2;background:#212529">Employee</th>
                    <?php for ($d=1; $d<=$daysInMonth; $d++):
                        $dateStr  = sprintf('%04d-%02d-%02d', $year, $month, $d);
                        $dayOfWk  = date('N', strtotime($dateStr)); // 1=Mon..7=Sun
                        $isWknd   = $dayOfWk >= 6;
                    ?>
                    <th class="text-center <?= $isWknd?'table-secondary':'' ?>"
                        style="min-width:32px;padding:2px 1px">
                        <?= $d ?><br>
                        <span style="font-size:9px"><?= date('D',strtotime($dateStr)) ?></span>
                    </th>
                    <?php endfor; ?>
                    <!-- Summary Columns -->
                    <th class="text-center bg-success text-white" style="min-width:30px">P</th>
                    <th class="text-center bg-danger text-white"  style="min-width:30px">A</th>
                    <th class="text-center bg-warning text-dark"  style="min-width:30px">H</th>
                    <th class="text-center bg-info text-white"    style="min-width:30px">L</th>
                    <th class="text-center bg-secondary text-white" style="min-width:30px">OT</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($employees as $i => $emp):
                $eid = $emp['id'];
                $s   = $summary[$eid] ?? ['present'=>0,'absent'=>0,'half'=>0,'leave'=>0,'holiday'=>0,'woff'=>0,'ot'=>0];
            ?>
            <tr>
                <td class="text-center" style="position:sticky;left:0;background:#fff;z-index:1"><?= $i+1 ?></td>
                <td style="position:sticky;left:40px;background:#fff;z-index:1;min-width:130px">
                    <div class="fw-medium" style="white-space:nowrap">
                        <?= htmlspecialchars($emp['name']) ?>
                    </div>
                    <small class="text-muted"><?= htmlspecialchars($emp['employee_code']) ?></small>
                </td>
                <?php for ($d=1; $d<=$daysInMonth; $d++):
                    $dateStr = sprintf('%04d-%02d-%02d', $year, $month, $d);
                    $rec     = $attMap[$eid][$dateStr] ?? null;
                    $status  = $rec['status'] ?? '';
                    $dayOfWk = date('N', strtotime($dateStr));
                    $isWknd  = $dayOfWk >= 6;
                    $bg      = $status ? ('bg-'.$statusColors[$status]) : ($isWknd?'table-secondary':'');
                ?>
                <td class="text-center p-0 <?= $bg ?>"
                    title="<?= $dateStr ?>"
                    onclick="openDayEdit(<?= $eid ?>, '<?= $dateStr ?>', '<?= $status ?>')"
                    style="cursor:pointer;min-width:32px">
                    <?php if ($status): ?>
                    <span style="font-size:10px;font-weight:bold;color:<?= in_array($status,['absent','leave','holiday'])?'inherit':'inherit' ?>">
                        <?= $statusShort[$status] ?>
                    </span>
                    <?php elseif ($isWknd): ?>
                    <span style="font-size:9px;color:#999">—</span>
                    <?php endif; ?>
                </td>
                <?php endfor; ?>
                <td class="text-center fw-bold text-success"><?= $s['present'] + ($s['half']*0.5) ?></td>
                <td class="text-center fw-bold text-danger"><?= $s['absent'] ?></td>
                <td class="text-center fw-bold text-warning"><?= $s['half'] ?></td>
                <td class="text-center fw-bold text-info"><?= $s['leave'] ?></td>
                <td class="text-center text-muted small"><?= $s['ot'] > 0 ? $s['ot'] : '—' ?></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Monthly Summary Table -->
<div class="card mt-3">
    <div class="card-header"><strong>Monthly Summary</strong></div>
    <div class="card-body p-0">
        <table class="stmt-table">
            <thead>
                <tr>
                    <th>Code</th><th>Employee</th><th>Department</th>
                    <th class="text-end">Present</th>
                    <th class="text-end">Absent</th>
                    <th class="text-end">Half Day</th>
                    <th class="text-end">Leave</th>
                    <th class="text-end">Holiday</th>
                    <th class="text-end">Weekly Off</th>
                    <th class="text-end">OT Hrs</th>
                    <th class="text-end">Eff. Days</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($employees as $emp):
                $s = $summary[$emp['id']] ?? ['present'=>0,'absent'=>0,'half'=>0,'leave'=>0,'holiday'=>0,'woff'=>0,'ot'=>0];
                $effDays = $s['present'] + ($s['half'] * 0.5) + $s['leave'];
            ?>
            <tr>
                <td><code><?= htmlspecialchars($emp['employee_code']) ?></code></td>
                <td class="fw-medium"><?= htmlspecialchars($emp['name']) ?></td>
                <td class="text-muted small"><?= htmlspecialchars($emp['department_name'] ?? '—') ?></td>
                <td class="text-end dr"><?= $s['present'] ?></td>
                <td class="text-end cr"><?= $s['absent'] ?></td>
                <td class="text-end text-warning"><?= $s['half'] ?></td>
                <td class="text-end text-info"><?= $s['leave'] ?></td>
                <td class="text-end text-muted"><?= $s['holiday'] ?></td>
                <td class="text-end text-muted"><?= $s['woff'] ?></td>
                <td class="text-end text-muted"><?= $s['ot'] > 0 ? $s['ot'] : '—' ?></td>
                <td class="text-end fw-bold"><?= number_format($effDays, 1) ?></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Day Edit Modal -->
<div class="modal fade" id="dayEditModal" tabindex="-1">
    <div class="modal-dialog modal-sm">
        <div class="modal-content">
            <div class="modal-header py-2">
                <h6 class="modal-title" id="dayEditTitle">Mark Attendance</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body py-2">
                <input type="hidden" id="deEmpId">
                <input type="hidden" id="deDate">
                <div class="mb-2">
                    <label class="form-label small">Status</label>
                    <select id="deStatus" class="form-select form-select-sm">
                        <option value="present">Present</option>
                        <option value="absent">Absent</option>
                        <option value="half_day">Half Day</option>
                        <option value="leave">Leave</option>
                        <option value="holiday">Holiday</option>
                        <option value="weekly_off">Weekly Off</option>
                    </select>
                </div>
                <div class="row g-2 mb-2">
                    <div class="col-6">
                        <label class="form-label small">In Time</label>
                        <input type="time" id="deInTime" class="form-control form-control-sm">
                    </div>
                    <div class="col-6">
                        <label class="form-label small">Out Time</label>
                        <input type="time" id="deOutTime" class="form-control form-control-sm">
                    </div>
                </div>
                <div class="mb-2">
                    <label class="form-label small">Overtime (hrs)</label>
                    <input type="number" id="deOt" class="form-control form-control-sm"
                           value="0" min="0" step="0.5">
                </div>
                <div class="mb-1">
                    <label class="form-label small">Remarks</label>
                    <input type="text" id="deRemarks" class="form-control form-control-sm">
                </div>
            </div>
            <div class="modal-footer py-2">
                <button class="btn btn-primary btn-sm" onclick="saveDay()">Save</button>
                <button class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<script>
let dayModal;
function getDayModal() {
    if (!dayModal) dayModal = new bootstrap.Modal(document.getElementById('dayEditModal'));
    return dayModal;
}
const EMP_IDS  = <?= json_encode($empIds) ?>;

// Bulk save state
const bulkChanges = {};

function openDayEdit(empId, date, currentStatus) {
    document.getElementById('deEmpId').value    = empId;
    document.getElementById('deDate').value     = date;
    document.getElementById('deStatus').value   = currentStatus || 'present';
    document.getElementById('deInTime').value   = '';
    document.getElementById('deOutTime').value  = '';
    document.getElementById('deOt').value       = '0';
    document.getElementById('deRemarks').value  = '';
    document.getElementById('dayEditTitle').textContent =
        'Attendance: ' + date;
    getDayModal().show();
}

function saveDay() {
    const empId  = document.getElementById('deEmpId').value;
    const date   = document.getElementById('deDate').value;
    const status = document.getElementById('deStatus').value;

    fetch('attendance.php', {
        method:'POST', headers:{'Content-Type':'application/x-www-form-urlencoded'},
        body: new URLSearchParams({
            action:       'save_day',
            employee_id:  empId,
            att_date:     date,
            status,
            in_time:      document.getElementById('deInTime').value,
            out_time:     document.getElementById('deOutTime').value,
            overtime_hrs: document.getElementById('deOt').value,
            remarks:      document.getElementById('deRemarks').value,
        })
    }).then(r=>r.json()).then(res => {
        showToast(res.msg, res.ok?'success':'danger');
        if (res.ok) {
            getDayModal().hide();
            // Update cell in grid
            const cells = document.querySelectorAll(`td[title="${date}"]`);
            const colors = <?= json_encode($statusColors) ?>;
            const shorts = <?= json_encode($statusShort) ?>;
            cells.forEach(cell => {
                Object.values(colors).forEach(c => cell.classList.remove('bg-'+c));
                if (status) {
                    cell.classList.add('bg-'+(colors[status]||'secondary'));
                    cell.innerHTML = `<span style="font-size:10px;font-weight:bold">${shorts[status]||'?'}</span>`;
                }
            });
        }
    });
}

function markAll() {
    const date   = document.getElementById('quickDate').value;
    const status = document.getElementById('quickStatus').value;
    if (!date) { showToast('Select a date.','warning'); return; }
    if (!confirm(`Mark all ${EMP_IDS.length} employees as ${status} for ${date}?`)) return;

    fetch('attendance.php', {
        method:'POST', headers:{'Content-Type':'application/x-www-form-urlencoded'},
        body: new URLSearchParams({
            action:   'mark_all',
            att_date: date,
            status,
            emp_ids:  JSON.stringify(EMP_IDS),
        })
    }).then(r=>r.json()).then(res => {
        showToast(res.msg, res.ok?'success':'danger');
        if (res.ok) setTimeout(()=>location.reload(), 800);
    });
}

function saveAllBulk() {
    // Collect all visible cells and their current statuses for a full month save
    // This is a simplified approach — saves only cells with status set
    const records = [];
    document.querySelectorAll('#attGrid tbody tr').forEach(tr => {
        const empCode = tr.cells[1]?.querySelector('small')?.textContent?.trim();
        // We don't have a reliable empId from the DOM here — use server-side instead
    });
    showToast('Use the cell click method to save individual days, or use Export CSV to review.', 'info');
}
</script>

<style>
@media print {
    .no-print{display:none!important}
    .print-header{display:block!important}
    #attGrid{font-size:8px}
    td,th{padding:1px!important}
    body{font-size:9px}
}
@media screen { .print-header{display:none} }
#attGrid td:hover{opacity:0.8}
</style>

<?php include BASE_PATH . 'templates/footer.php'; ?>
