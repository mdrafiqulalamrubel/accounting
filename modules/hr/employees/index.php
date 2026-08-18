<?php
/**
 * modules/hr/employees/index.php
 * Employee Master — wrapper for hr/employees.php
 */
require_once dirname(__DIR__, 3) . '/config/config.php';
require_once dirname(__DIR__) . '/Employee.php';

Auth::check();
$companyId = Auth::companyId();
$pageTitle = 'Employee Master';

include dirname(__DIR__) . '/employees.php';
