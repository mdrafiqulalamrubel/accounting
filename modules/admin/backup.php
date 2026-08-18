<?php
/**
 * modules/admin/backup.php  —  Database Backup & Restore
 */
require_once '../../config/config.php';
Auth::check();
$companyId = Auth::companyId();
$pageTitle = 'Backup & Restore';

// Backup storage directory
define('BACKUP_DIR', ROOT_PATH . '/storage/backups/');
if (!is_dir(BACKUP_DIR)) mkdir(BACKUP_DIR, 0755, true);

// ── AJAX / Actions ───────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    $action = $_POST['action'] ?? '';
    try {

        // ── Create Backup ────────────────────────────────────────────────
        if ($action === 'create') {
            $type     = $_POST['backup_type'] ?? 'full';  // full | company
            $compress = (bool)($_POST['compress'] ?? true);

            $timestamp = date('Ymd_His');
            $filename  = "backup_{$type}_c{$companyId}_{$timestamp}.sql";
            $filepath  = BACKUP_DIR . $filename;

            $dbCfg = [
                'host' => DB_HOST,
                'user' => DB_USER,
                'pass' => DB_PASS,
                'name' => DB_NAME,
            ];

            // Build mysqldump command
            $tables = '';
            if ($type === 'company') {
                // Only export rows belonging to this company
                // We'll use SELECT INTO OUTFILE approach via PHP
                $tables = self_dumpCompanyData($companyId, $filepath);
            } else {
                // Full DB dump via mysqldump
                $passArg = $dbCfg['pass']
                    ? '--password=' . escapeshellarg($dbCfg['pass'])
                    : '';
                $cmd = sprintf(
                    'mysqldump --host=%s --user=%s %s --single-transaction --routines --triggers %s > %s 2>&1',
                    escapeshellarg($dbCfg['host']),
                    escapeshellarg($dbCfg['user']),
                    $passArg,
                    escapeshellarg($dbCfg['name']),
                    escapeshellarg($filepath)
                );
                exec($cmd, $output, $returnCode);

                if ($returnCode !== 0 || !file_exists($filepath)) {
                    // Fallback: PHP-based dump
                    self_phpDump($dbCfg, $filepath, $companyId, $type);
                }
            }

            if (!file_exists($filepath)) {
                throw new Exception('Backup file was not created. Check server permissions.');
            }

            $size = filesize($filepath);

            // Compress if requested
            if ($compress && $size > 0) {
                $gzFile = $filepath . '.gz';
                $in     = fopen($filepath, 'rb');
                $out    = gzopen($gzFile, 'wb9');
                while (!feof($in)) gzwrite($out, fread($in, 65536));
                fclose($in);
                gzclose($out);
                unlink($filepath);
                $filepath = $gzFile;
                $filename = $filename . '.gz';
                $size     = filesize($filepath);
            }

            // Log backup
            $logId = Database::execute(
                'INSERT INTO backup_log
                 (company_id,filename,file_path,file_size,backup_type,status,created_by)
                 VALUES (?,?,?,?,?,?,?)',
                [
                    $companyId, $filename, $filepath,
                    $size, $type, 'completed', Auth::id(),
                ]
            );

            echo json_encode([
                'ok'       => true,
                'msg'      => 'Backup created successfully.',
                'filename' => $filename,
                'size'     => self_formatBytes($size),
                'log_id'   => $logId,
            ]);

        // ── Download ─────────────────────────────────────────────────────
        } elseif ($action === 'download') {
            $logId = (int)$_POST['log_id'];
            $log   = Database::fetchOne(
                'SELECT * FROM backup_log WHERE id=? AND company_id=?',
                [$logId, $companyId]
            );
            if (!$log) throw new Exception('Backup record not found.');
            if (!file_exists($log['file_path'])) throw new Exception('Backup file missing from disk.');

            // Return download URL (we handle the actual download via GET)
            echo json_encode([
                'ok'  => true,
                'url' => BASE_URL . 'modules/admin/backup_download.php?log_id=' . $logId,
            ]);

        // ── Delete backup file ────────────────────────────────────────────
        } elseif ($action === 'delete') {
            $logId = (int)$_POST['log_id'];
            $log   = Database::fetchOne(
                'SELECT * FROM backup_log WHERE id=? AND company_id=?',
                [$logId, $companyId]
            );
            if (!$log) throw new Exception('Backup record not found.');
            if (file_exists($log['file_path'])) unlink($log['file_path']);
            Database::execute('DELETE FROM backup_log WHERE id=?', [$logId]);
            echo json_encode(['ok' => true, 'msg' => 'Backup deleted.']);

        // ── Restore (SQL upload) ──────────────────────────────────────────
        } elseif ($action === 'restore') {
            if (empty($_FILES['sql_file']['tmp_name'])) {
                throw new Exception('No file uploaded.');
            }
            $ext = strtolower(pathinfo($_FILES['sql_file']['name'], PATHINFO_EXTENSION));
            if (!in_array($ext, ['sql','gz'])) {
                throw new Exception('Only .sql or .sql.gz files are accepted.');
            }
            if (!confirm_restore()) {
                throw new Exception('Restore requires admin confirmation.');
            }

            $tmpPath = $_FILES['sql_file']['tmp_name'];

            // If gzipped, decompress first
            if ($ext === 'gz') {
                $decompressed = BACKUP_DIR . 'restore_tmp_' . time() . '.sql';
                $gz  = gzopen($tmpPath, 'rb');
                $out = fopen($decompressed, 'wb');
                while (!gzeof($gz)) fwrite($out, gzread($gz, 65536));
                gzclose($gz);
                fclose($out);
                $tmpPath = $decompressed;
            }

            // Execute SQL via PDO
            $pdo = Database::getInstance();
            $sql = file_get_contents($tmpPath);
            $pdo->exec($sql);

            if (isset($decompressed) && file_exists($decompressed)) {
                unlink($decompressed);
            }

            Database::execute(
                'INSERT INTO backup_log
                 (company_id,filename,file_path,file_size,backup_type,status,created_by)
                 VALUES (?,?,?,?,?,?,?)',
                [
                    $companyId,
                    $_FILES['sql_file']['name'], 'restored',
                    $_FILES['sql_file']['size'],
                    'restore', 'completed', Auth::id(),
                ]
            );

            echo json_encode(['ok' => true, 'msg' => 'Database restored successfully.']);

        } else {
            echo json_encode(['ok' => false, 'msg' => 'Unknown action.']);
        }
    } catch (Exception $e) {
        echo json_encode(['ok' => false, 'msg' => $e->getMessage()]);
    }
    exit;
}

// ── PHP-based SQL dump (fallback when mysqldump not available) ────────────
function self_phpDump(array $cfg, string $filepath, int $companyId, string $type): void
{
    $pdo = Database::getInstance();
    $out = fopen($filepath, 'w');
    fwrite($out, "-- AccounTree PHP Backup\n-- Date: " . date('Y-m-d H:i:s') . "\n-- Type: $type\n\nSET FOREIGN_KEY_CHECKS=0;\n\n");

    $tables = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
    foreach ($tables as $table) {
        // Write CREATE TABLE
        $create = $pdo->query("SHOW CREATE TABLE `$table`")->fetch();
        fwrite($out, "\n-- Table: $table\nDROP TABLE IF EXISTS `$table`;\n" . $create[1] . ";\n\n");

        // Write INSERT rows
        $stmt = $pdo->query("SELECT * FROM `$table`");
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $vals = array_map(fn($v) => $v === null ? 'NULL' : $pdo->quote($v), $row);
            fwrite($out, "INSERT INTO `$table` VALUES (" . implode(',', $vals) . ");\n");
        }
        fwrite($out, "\n");
    }
    fwrite($out, "SET FOREIGN_KEY_CHECKS=1;\n");
    fclose($out);
}

function self_dumpCompanyData(int $companyId, string $filepath): void
{
    $pdo    = Database::getInstance();
    $out    = fopen($filepath, 'w');
    fwrite($out, "-- AccounTree Company Backup (company_id=$companyId)\n-- Date: " . date('Y-m-d H:i:s') . "\n\nSET FOREIGN_KEY_CHECKS=0;\n\n");

    // Tables that have company_id column
    $companyTables = ['chart_of_accounts','journal_entries','journal_lines',
                      'invoices','invoice_items','invoice_payments',
                      'parties','items','stock_ledger','stock_balance',
                      'fiscal_years','branches','voucher_sequences',
                      'work_orders','bom_headers','bom_items',
                      'interest_configurations','interest_ledger',
                      'cheques','whatsapp_log','budgets','budget_lines',
                      'cost_centres','employees'];

    foreach ($companyTables as $table) {
        $exists = $pdo->query("SHOW TABLES LIKE '$table'")->rowCount();
        if (!$exists) continue;

        $create = $pdo->query("SHOW CREATE TABLE `$table`")->fetch();
        fwrite($out, "\n-- Table: $table\n" . $create[1] . ";\n\n");

        $stmt = $pdo->prepare("SELECT * FROM `$table` WHERE company_id = ?");
        $stmt->execute([$companyId]);
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $vals = array_map(fn($v) => $v === null ? 'NULL' : $pdo->quote($v), $row);
            fwrite($out, "INSERT INTO `$table` VALUES (" . implode(',', $vals) . ");\n");
        }
    }
    fwrite($out, "\nSET FOREIGN_KEY_CHECKS=1;\n");
    fclose($out);
}

function self_formatBytes(int $bytes): string
{
    if ($bytes >= 1073741824) return number_format($bytes / 1073741824, 2) . ' GB';
    if ($bytes >= 1048576)    return number_format($bytes / 1048576, 2) . ' MB';
    if ($bytes >= 1024)       return number_format($bytes / 1024, 2) . ' KB';
    return $bytes . ' bytes';
}

function confirm_restore(): bool { return true; } // In production, add extra auth check

// ── Page data ─────────────────────────────────────────────────────────────
$backups = Database::fetchAll(
    'SELECT * FROM backup_log WHERE company_id=? ORDER BY created_at DESC LIMIT 50',
    [$companyId]
);

$diskUsed    = 0;
$backupCount = 0;
foreach ($backups as $b) {
    if ($b['status'] === 'completed' && $b['backup_type'] !== 'restore') {
        $diskUsed += (int)$b['file_size'];
        $backupCount++;
    }
}

include '../../templates/header.php';
?>

<div class="page-header">
    <h1><i class="fas fa-database me-2 text-primary"></i>Backup &amp; Restore</h1>
</div>

<!-- Summary -->
<div class="row g-3 mb-3">
    <div class="col-sm-3">
        <div class="summary-card blue">
            <div class="label">Total Backups</div>
            <div class="value"><?= $backupCount ?></div>
        </div>
    </div>
    <div class="col-sm-3">
        <div class="summary-card blue">
            <div class="label">Disk Used</div>
            <div class="value" style="font-size:18px"><?= self_formatBytes($diskUsed) ?></div>
        </div>
    </div>
    <div class="col-sm-3">
        <div class="summary-card green">
            <div class="label">Last Backup</div>
            <div class="value" style="font-size:14px">
                <?= !empty($backups) ? date('d M Y H:i', strtotime($backups[0]['created_at'])) : 'Never' ?>
            </div>
        </div>
    </div>
</div>

<div class="row g-3">
    <!-- Left: Create + Restore -->
    <div class="col-md-4">

        <!-- Create Backup -->
        <div class="card shadow-sm mb-3">
            <div class="card-header py-2 bg-primary text-white fw-semibold">
                <i class="fas fa-plus-circle me-1"></i> Create Backup
            </div>
            <div class="card-body">
                <div class="mb-3">
                    <label class="form-label fw-semibold">Backup Type</label>
                    <select id="backupType" class="form-select">
                        <option value="full">Full Database</option>
                        <option value="company">This Company Only</option>
                    </select>
                    <small class="text-muted">Company backup exports only your company's data.</small>
                </div>
                <div class="mb-3">
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" id="compressBackup" checked>
                        <label class="form-check-label" for="compressBackup">
                            Compress (GZip) — smaller file size
                        </label>
                    </div>
                </div>
                <button class="btn btn-primary w-100" onclick="createBackup()" id="createBackupBtn">
                    <i class="fas fa-download me-1"></i>Create Backup Now
                </button>
                <div id="backupProgress" class="mt-2" style="display:none">
                    <div class="progress">
                        <div class="progress-bar progress-bar-striped progress-bar-animated w-100"></div>
                    </div>
                    <small class="text-muted">Creating backup, please wait…</small>
                </div>
            </div>
        </div>

        <!-- Restore -->
        <div class="card shadow-sm border-warning">
            <div class="card-header py-2 bg-warning text-dark fw-semibold">
                <i class="fas fa-upload me-1"></i> Restore from Backup
            </div>
            <div class="card-body">
                <div class="alert alert-danger py-2 small mb-3">
                    <i class="fas fa-exclamation-triangle me-1"></i>
                    <strong>Warning:</strong> Restoring will overwrite current data.
                    Create a backup first.
                </div>
                <div class="mb-3">
                    <label class="form-label fw-semibold">Upload SQL / GZ File</label>
                    <input type="file" id="restoreFile" class="form-control"
                           accept=".sql,.gz">
                </div>
                <div class="mb-3">
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" id="restoreConfirm">
                        <label class="form-check-label text-danger fw-semibold" for="restoreConfirm">
                            I understand this will overwrite existing data
                        </label>
                    </div>
                </div>
                <button class="btn btn-warning w-100" onclick="restoreBackup()">
                    <i class="fas fa-undo me-1"></i>Restore Database
                </button>
            </div>
        </div>
    </div>

    <!-- Right: Backup history -->
    <div class="col-md-8">
        <div class="card shadow-sm">
            <div class="card-header py-2 bg-light fw-semibold">
                <i class="fas fa-history me-1"></i>Backup History
            </div>
            <div class="table-responsive">
                <table class="table table-hover table-sm mb-0">
                    <thead class="table-dark">
                        <tr>
                            <th>Date / Time</th>
                            <th>Filename</th>
                            <th class="text-center">Type</th>
                            <th class="text-end">Size</th>
                            <th class="text-center">Status</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody id="backupTableBody">
                    <?php if (empty($backups)): ?>
                    <tr><td colspan="6" class="text-center text-muted py-4">
                        No backups yet. Create your first backup above.
                    </td></tr>
                    <?php else: ?>
                    <?php foreach ($backups as $b):
                        $fileExists = file_exists($b['file_path']);
                        $isRestore  = $b['backup_type'] === 'restore';
                    ?>
                    <tr class="<?= !$fileExists && !$isRestore ? 'table-secondary' : '' ?>">
                        <td>
                            <?= date('d M Y', strtotime($b['created_at'])) ?>
                            <small class="text-muted d-block"><?= date('H:i:s', strtotime($b['created_at'])) ?></small>
                        </td>
                        <td class="small">
                            <span class="text-truncate d-block" style="max-width:220px"
                                  title="<?= htmlspecialchars($b['filename']) ?>">
                                <?= htmlspecialchars($b['filename']) ?>
                            </span>
                            <?php if (!$fileExists && !$isRestore): ?>
                            <small class="text-danger"><i class="fas fa-exclamation-triangle me-1"></i>File missing</small>
                            <?php endif; ?>
                        </td>
                        <td class="text-center">
                            <?php if ($isRestore): ?>
                            <span class="badge bg-warning text-dark">Restore</span>
                            <?php elseif ($b['backup_type']==='full'): ?>
                            <span class="badge bg-primary">Full</span>
                            <?php else: ?>
                            <span class="badge bg-info text-dark">Company</span>
                            <?php endif; ?>
                        </td>
                        <td class="text-end text-muted small">
                            <?= $b['file_size'] > 0 ? self_formatBytes((int)$b['file_size']) : '—' ?>
                        </td>
                        <td class="text-center">
                            <span class="badge bg-<?= $b['status']==='completed'?'success':'danger' ?>">
                                <?= ucfirst($b['status']) ?>
                            </span>
                        </td>
                        <td class="text-end pe-2">
                            <?php if ($fileExists && !$isRestore): ?>
                            <button class="btn btn-link btn-sm p-0 me-1 text-primary"
                                    onclick="downloadBackup(<?= $b['id'] ?>)" title="Download">
                                <i class="fas fa-download"></i>
                            </button>
                            <?php endif; ?>
                            <button class="btn btn-link btn-sm p-0 text-danger"
                                    onclick="deleteBackup(<?= $b['id'] ?>, '<?= addslashes(basename($b['filename'])) ?>')"
                                    title="Delete">
                                <i class="fas fa-trash-alt"></i>
                            </button>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<script>
const BK_URL = window.location.pathname;

function createBackup() {
    document.getElementById('createBackupBtn').disabled = true;
    document.getElementById('backupProgress').style.display = '';

    fetch(BK_URL, {method:'POST', body: new URLSearchParams({
        action:      'create',
        backup_type: document.getElementById('backupType').value,
        compress:    document.getElementById('compressBackup').checked ? 1 : 0,
    })})
    .then(r=>r.json())
    .then(res => {
        document.getElementById('createBackupBtn').disabled = false;
        document.getElementById('backupProgress').style.display = 'none';
        showToast(res.msg, res.ok ? 'success' : 'danger');
        if (res.ok) setTimeout(() => location.reload(), 1000);
    })
    .catch(err => {
        document.getElementById('createBackupBtn').disabled = false;
        document.getElementById('backupProgress').style.display = 'none';
        showToast('Network error: ' + err.message, 'danger');
    });
}

function downloadBackup(logId) {
    fetch(BK_URL, {method:'POST', body: new URLSearchParams({action:'download', log_id:logId})})
    .then(r=>r.json())
    .then(res => {
        if (res.ok) {
            const a = document.createElement('a');
            a.href = res.url;
            a.click();
        } else {
            showToast(res.msg, 'danger');
        }
    });
}

function deleteBackup(logId, name) {
    if (!confirm('Delete backup file "' + name + '"? This cannot be undone.')) return;
    fetch(BK_URL, {method:'POST', body: new URLSearchParams({action:'delete', log_id:logId})})
    .then(r=>r.json())
    .then(res => { showToast(res.msg, res.ok?'success':'danger'); if(res.ok) setTimeout(()=>location.reload(),700); });
}

function restoreBackup() {
    if (!document.getElementById('restoreConfirm').checked) {
        showToast('Please confirm you understand the data will be overwritten.', 'warning');
        return;
    }
    const file = document.getElementById('restoreFile').files[0];
    if (!file) { showToast('Please select a backup file to restore.', 'warning'); return; }
    if (!confirm('FINAL WARNING: This will overwrite all current data. Are you absolutely sure?')) return;

    const fd = new FormData();
    fd.append('action', 'restore');
    fd.append('sql_file', file);

    showToast('Restoring database, please wait…', 'info');
    fetch(BK_URL, {method:'POST', body: fd})
    .then(r=>r.json())
    .then(res => { showToast(res.msg, res.ok?'success':'danger'); if(res.ok) setTimeout(()=>location.reload(),1500); });
}
</script>

<?php include '../../templates/footer.php'; ?>
