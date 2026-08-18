<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once '../../../config/config.php';
require_once '../../../core/Database.php';
require_once '../../../core/Auth.php';
require_once '../../../core/Currency.php';
require_once '../../../core/Company.php';
require_once '../../suppliers/Supplier.php';
require_once 'PurchaseInvoice.php';

Auth::check();
$companyId = Auth::companyId();

echo "<h1>Purchase Invoices - Test Page</h1>";
echo "<p>Company ID: " . $companyId . "</p>";

// Test database connection
try {
    $test = Database::fetchOne("SELECT COUNT(*) as cnt FROM parties");
    echo "<p>✓ Database connected. Parties count: " . $test['cnt'] . "</p>";
    
    $suppliers = Supplier::getAll($companyId);
    echo "<p>✓ Suppliers found: " . count($suppliers) . "</p>";
    
    $result = PurchaseInvoice::getList($companyId);
    echo "<p>✓ Invoices found: " . $result['total'] . "</p>";
    
    echo "<p style='color:green'>All tests passed! The module is working.</p>";
    
} catch (Exception $e) {
    echo "<p style='color:red'>Error: " . $e->getMessage() . "</p>";
    echo "<p>File: " . $e->getFile() . "</p>";
    echo "<p>Line: " . $e->getLine() . "</p>";
}
?>