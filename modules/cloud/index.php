<?php
/**
 * modules/cloud/index.php
 * Cloud Backup & API Configuration
 */
require_once '../../config/config.php';
Auth::check();
$companyId = Auth::companyId();
$pageTitle = 'Cloud Backup & API';

// Use existing admin backup functionality
include BASE_PATH . 'modules/admin/backup.php';
