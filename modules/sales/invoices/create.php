<?php
/**
 * modules/sales/invoices/create.php
 * Create Sales Invoice — wrapper that sets type=sales then includes parent create
 */
$_GET['type'] = 'sales';
require_once dirname(__DIR__) . '/create.php';
