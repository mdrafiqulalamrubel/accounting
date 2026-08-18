<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);

echo "<h2>Debug GRN Module</h2>";

// Check if files exist
$files = [
    '../../../config/config.php',
    '../../../core/Database.php',
    '../../../core/Auth.php',
    '../../../core/Currency.php',
    '../../suppliers/Supplier.php',
    '../orders/PurchaseOrder.php',
    'GoodsReceipt.php'
];

foreach ($files as $file) {
    $fullPath = __DIR__ . '/' . $file;
    if (file_exists($fullPath)) {
        echo "<p style='color:green'>✓ " . $file . " exists</p>";
    } else {
        echo "<p style='color:red'>✗ " . $file . " NOT found at: " . $fullPath . "</p>";
    }
}

// Try to include required files
require_once '../../../config/config.php';
require_once '../../../core/Database.php';
require_once '../../../core/Auth.php';
require_once '../../../core/Currency.php';
require_once '../../suppliers/Supplier.php';
require_once '../orders/PurchaseOrder.php';
require_once 'GoodsReceipt.php';

echo "<p style='color:green'>✓ All files loaded successfully!</p>";

// Test database connection
try {
    $test = Database::fetchOne("SELECT 1 as test");
    echo "<p style='color:green'>✓ Database connection working</p>";
} catch (Exception $e) {
    echo "<p style='color:red'>✗ Database error: " . $e->getMessage() . "</p>";
}

// Test if tables exist
$tables = ['goods_receipts', 'goods_receipt_items', 'stock_balance', 'stock_ledger'];
foreach ($tables as $table) {
    $result = Database::fetchOne("SHOW TABLES LIKE '$table'");
    if ($result) {
        echo "<p style='color:green'>✓ Table '$table' exists</p>";
    } else {
        echo "<p style='color:red'>✗ Table '$table' does NOT exist</p>";
    }
}

echo "<p>If you see this page, PHP is working. Now try the main index.php</p>";