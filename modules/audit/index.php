<?php
/**
 * modules/audit/index.php
 * System Audit Log Viewer
 */
require_once '../../config/config.php';

Auth::check();
$companyId = Auth::companyId();
$pageTitle = 'Audit Log';

// CSV export
if (isset($_GET['export'])) {
    $rows = Database::fetchAll("SELECT * FROM audit_log WHERE company_id=? ORDER BY created_at DESC LIMIT 5000", [$companyId]);
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="audit_'.date('Ymd').'.csv"');
    $fp = fopen('php://output','w');
    fwrite($fp,"\xEF\xBB\xBF");
    fputcsv($fp,['ID','Date','User','Action','Module','Record','Notes','IP','Severity']);
    foreach($rows as $r) {
        fputcsv($fp,[$r['id'],$r['created_at'],$r['user_name']??'',$r['action'],$r['module']??'',$r['record_label']??'',$r['notes']??'',$r['ip_address']??'',$r['severity']??'info']);
    }
    fclose($fp); exit;
}

$f = [
    'action'    => $_GET['action']    ?? '',
    'module'    => $_GET['module']    ?? '',
    'severity'  => $_GET['severity']  ?? '',
    'from_date' => $_GET['from_date'] ?? date('Y-m-d', strtotime('-7 days')),
    'to_date'   => $_GET['to_date']   ?? date('Y-m-d'),
    'search'    => $_GET['search']    ?? ''
];
$page = max(1, (int)($_GET['page'] ?? 1));
$pp   = 50;
$where  = ['al.company_id=?'];
$params = [$companyId];

if ($f['action'])    { $where[] = 'al.action=?';             $params[] = $f['action']; }
if ($f['module'])    { $where[] = 'al.module=?';             $params[] = $f['module']; }
if ($f['severity'])  { $where[] = 'al.severity=?';           $params[] = $f['severity']; }
if ($f['from_date']) { $where[] = 'DATE(al.created_at)>=?';  $params[] = $f['from_date']; }
if ($f['to_date'])   { $where[] = 'DATE(al.created_at)<=?';  $params[] = $f['to_date']; }
if ($f['search']) {
    $where[] = '(al.record_label LIKE ? OR al.notes LIKE ? OR al.user_name LIKE ? OR al.table_name LIKE ?)';
    $q = '%' . $f['search'] . '%';
    $params = array_merge($params, [$q, $q, $q, $q]);
}

$ws = implode(' AND ', $where);
$totalCountRow = Database::fetchOne("SELECT COUNT(*) AS c FROM audit_log al WHERE $ws", $params);
$total = (int)($totalCountRow['c'] ?? 0);

$offset = ($page - 1) * $pp;
$rows = Database::fetchAll("SELECT al.* FROM audit_log al WHERE $ws ORDER BY al.created_at DESC LIMIT $pp OFFSET $offset", $params);

$stats = Database::fetchOne(
    "SELECT COUNT(*) AS total,
            SUM(severity='warning') AS warn,
            SUM(severity='error') AS err,
            SUM(action='login') AS logins,
            SUM(action='deleted') AS dels
     FROM audit_log WHERE company_id=? AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)",
    [$companyId]
) ?? [];

$actions = Database::fetchAll("SELECT DISTINCT action FROM audit_log WHERE company_id=? AND action IS NOT NULL ORDER BY action", [$companyId]);
$modules = Database::fetchAll("SELECT DISTINCT module FROM audit_log WHERE company_id=? AND module IS NOT NULL ORDER BY module", [$companyId]);

include BASE_PATH . 'templates/header.php';
?>

<div class="page-header">
    <h1><i class="fas fa-shield-alt me-2 text-primary"></i>Audit Log</h1>
    <div class="d-flex gap-2">
        <a href="?export=1&<?= http_build_query($f) ?>" class="btn btn-outline-success btn-sm">
            <i class="fas fa-file-csv me-1"></i> Export CSV
        </a>
    </div>
</div>

<div class="row g-3 mb-3">
    <?php
    $cards = [
        ['Events (7d)', $stats['total'] ?? 0, 'blue'],
        ['Logins',      $stats['logins'] ?? 0, 'green'],
        ['Warnings',    $stats['warn']   ?? 0, 'orange'],
        ['Errors',      $stats['err']    ?? 0, 'red'],
        ['Deletions',   $stats['dels']   ?? 0, 'red']
    ];
    foreach ($cards as [$label, $val, $color]):
    ?>
    <div class="col">
        <div class="summary-card <?= $color ?>">
            <div class="label"><?= $label ?></div>
            <div class="value"><?= number_format((float)$val) ?></div>
        </div>
    </div>
    <?php endforeach; ?>
</div>

<!-- Filter Form -->
<div class="card mb-3">
    <div class="card-body py-2">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-md-3">
                <label class="form-label small mb-1">Search</label>
                <input type="text" name="search" class="form-control form-control-sm" value="<?= htmlspecialchars($f['search']) ?>" placeholder="User, record, notes...">
            </div>
            <div class="col-md-2">
                <label class="form-label small mb-1">Action</label>
                <select name="action" class="form-select form-select-sm">
                    <option value="">All Actions</option>
                    <?php foreach ($actions as $a): ?>
                    <option value="<?= htmlspecialchars($a['action']) ?>" <?= $f['action'] === $a['action'] ? 'selected' : '' ?>><?= ucfirst(htmlspecialchars($a['action'])) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small mb-1">Module</label>
                <select name="module" class="form-select form-select-sm">
                    <option value="">All Modules</option>
                    <?php foreach ($modules as $m): ?>
                    <option value="<?= htmlspecialchars($m['module']) ?>" <?= $f['module'] === $m['module'] ? 'selected' : '' ?>><?= ucfirst(htmlspecialchars($m['module'])) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small mb-1">Severity</label>
                <select name="severity" class="form-select form-select-sm">
                    <option value="">All Severities</option>
                    <?php foreach (['info', 'warning', 'error', 'critical'] as $sv): ?>
                    <option value="<?= $sv ?>" <?= $f['severity'] === $sv ? 'selected' : '' ?>><?= ucfirst($sv) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small mb-1">Date Range</label>
                <div class="input-group input-group-sm">
                    <input type="date" name="from_date" class="form-control" value="<?= $f['from_date'] ?>">
                    <input type="date" name="to_date" class="form-control" value="<?= $f['to_date'] ?>">
                </div>
            </div>
            <div class="col-auto">
                <button class="btn btn-primary btn-sm"><i class="fas fa-filter me-1"></i>Filter</button>
                <a href="index.php" class="btn btn-outline-secondary btn-sm">Reset</a>
            </div>
        </form>
    </div>
</div>

<!-- Logs Table -->
<div class="card">
    <div class="table-responsive">
        <table class="stmt-table">
            <thead>
                <tr>
                    <th style="width:140px">Date/Time</th>
                    <th>User</th>
                    <th>Action</th>
                    <th>Module</th>
                    <th>Record</th>
                    <th>Notes</th>
                    <th>IP Address</th>
                    <th>Severity</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($rows)): ?>
                <tr>
                    <td colspan="8" class="text-center text-muted py-4">
                        <i class="fas fa-shield-alt fa-2x mb-2 d-block text-muted"></i>
                        No audit events found for the selected criteria.
                    </td>
                </tr>
                <?php else: foreach ($rows as $log):
                    $ac = match($log['action']) {
                        'created' => 'success',
                        'updated' => 'primary',
                        'deleted' => 'danger',
                        'posted'  => 'success',
                        'login'   => 'info',
                        'login_failed' => 'danger',
                        default   => 'secondary'
                    };
                    $sc = match($log['severity'] ?? 'info') {
                        'warning'  => 'bg-warning text-dark',
                        'error'    => 'bg-danger',
                        'critical' => 'bg-danger',
                        default    => 'bg-light text-dark border'
                    };
                    $changed = json_decode($log['changed_fields'] ?? '[]', true) ?? [];
                ?>
                <tr class="<?= match($log['severity'] ?? 'info') {'warning'=>'table-warning','error'=>'table-danger','critical'=>'table-danger',default=>''} ?>">
                    <td class="small text-muted"><?= date('d M y H:i:s', strtotime($log['created_at'])) ?></td>
                    <td class="small fw-semibold"><?= htmlspecialchars($log['user_name'] ?? 'System') ?></td>
                    <td><span class="badge bg-<?= $ac ?>" style="font-size:10px"><?= htmlspecialchars($log['action']) ?></span></td>
                    <td class="small text-muted"><?= htmlspecialchars($log['module'] ?? 'Core') ?></td>
                    <td class="small">
                        <?php if (!empty($log['table_name'])): ?>
                            <span class="text-muted"><?= htmlspecialchars($log['table_name']) ?></span>
                            <?php if (!empty($log['record_id'])): ?> <code>#<?= $log['record_id'] ?></code><?php endif; ?>
                        <?php endif; ?>
                        <?php if (!empty($log['record_label'])): ?><br><?= htmlspecialchars(substr($log['record_label'], 0, 40)) ?><?php endif; ?>
                    </td>
                    <td class="small">
                        <?= htmlspecialchars(substr($log['notes'] ?? '', 0, 60)) ?>
                        <?php if (!empty($changed)): ?><br>
                            <?php foreach (array_slice($changed, 0, 3) as $cf): ?>
                                <span class="badge bg-light text-dark border me-1" style="font-size:9px"><?= htmlspecialchars($cf) ?></span>
                            <?php endforeach; ?>
                            <?php if (count($changed) > 3): ?>
                                <span class="text-muted" style="font-size:9px">+<?= count($changed) - 3 ?> more</span>
                            <?php endif; ?>
                        <?php endif; ?>
                    </td>
                    <td class="small text-muted"><?= htmlspecialchars($log['ip_address'] ?? '—') ?></td>
                    <td><span class="badge <?= $sc ?>" style="font-size:10px"><?= ucfirst(htmlspecialchars($log['severity'] ?? 'info')) ?></span></td>
                </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
    
    <div class="card-footer d-flex justify-content-between align-items-center py-2">
        <small class="text-muted"><?= number_format($total) ?> total audit log events</small>
        <?php $tp = (int)ceil($total / $pp); if ($tp > 1): ?>
        <nav>
            <ul class="pagination pagination-sm mb-0">
                <?php for ($p = max(1, $page - 3); $p <= min($tp, $page + 3); $p++): ?>
                <li class="page-item <?= $p === $page ? 'active' : '' ?>">
                    <a class="page-link" href="?<?= http_build_query(array_merge($_GET, ['page' => $p])) ?>"><?= $p ?></a>
                </li>
                <?php endfor; ?>
            </ul>
        </nav>
        <?php endif; ?>
    </div>
</div>

<?php include BASE_PATH . 'templates/footer.php'; ?>
