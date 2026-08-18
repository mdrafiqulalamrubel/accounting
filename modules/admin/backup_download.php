<?php
/**
 * modules/admin/backup_download.php  —  Secure backup file download
 */
require_once '../../config/config.php';
Auth::check();
$companyId = Auth::companyId();

$logId = (int)($_GET['log_id'] ?? 0);
if (!$logId) { http_response_code(400); exit('Invalid request.'); }

$log = Database::fetchOne(
    'SELECT * FROM backup_log WHERE id=? AND company_id=?',
    [$logId, $companyId]
);

if (!$log) { http_response_code(404); exit('Backup not found.'); }
if (!file_exists($log['file_path'])) { http_response_code(404); exit('Backup file missing.'); }

$filename = basename($log['filename']);
$filesize = filesize($log['file_path']);

// Detect MIME type
$ext  = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
$mime = $ext === 'gz' ? 'application/gzip' : 'application/octet-stream';

header('Content-Type: ' . $mime);
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Content-Length: ' . $filesize);
header('Cache-Control: no-cache, no-store, must-revalidate');
header('Pragma: no-cache');
header('Expires: 0');

readfile($log['file_path']);
exit;
