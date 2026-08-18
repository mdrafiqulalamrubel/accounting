<?php
/**
 * modules/sales/orders/index.php
 * Sales Orders — uses unified sales module with type=sales_order
 */
$_GET['type'] = 'sales_order';
require_once dirname(__DIR__) . '/index.php';
