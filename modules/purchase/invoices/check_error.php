<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);

echo "<h2>Debug - Check Purchase Module</h2>";

// Check if files exist
$files = [
    '../../../config/config.php',
    '../../../core/Database.php',
    '../../../core/Auth.php',
    '../../../core/Currency.php',
    '../../../core/Company.php',
    '../../suppliers/Supplier.php',
    'PurchaseInvoice.php'
];

foreach ($files as $file) {
    if (file_exists($file)) {
        echo "<p style='color:green'>✓ $file exists</p>";
    } else {
        echo "<p style='color:red'>✗ $file NOT found</p>";
    }
}

// Try to include and test
require_once '../../../config/config.php';
require_once '../../../core/Database.php';
require_once '../../../core/Auth.php';
require_once '../../../core/Currency.php';
require_once '../../../core/Company.php';
require_once '../../suppliers/Supplier.php';
require_once 'PurchaseInvoice.php';

echo "<hr>";

// Test Supplier class
try {
    $suppliers = Supplier::getAll(1);
    echo "<p>✓ Supplier::getAll() works. Found: " . count($suppliers) . " suppliers</p>";
} catch (Exception $e) {
    echo "<p style='color:red'>✗ Supplier error: " . $e->getMessage() . "</p>";
}

// Test PurchaseInvoice class
try {
    $result = PurchaseInvoice::getList(1);
    echo "<p>✓ PurchaseInvoice::getList() works. Total: " . $result['total'] . "</p>";
} catch (Exception $e) {
    echo "<p style='color:red'>✗ PurchaseInvoice error: " . $e->getMessage() . "</p>";
    echo "<p>File: " . $e->getFile() . " Line: " . $e->getLine() . "</p>";
}