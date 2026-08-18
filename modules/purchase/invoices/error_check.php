<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

echo "<h2>Error Check - Purchase Module</h2>";

try {
    require_once '../../../config/config.php';
    echo "<p>✓ config.php loaded</p>";
    
    require_once '../../../core/Database.php';
    echo "<p>✓ Database.php loaded</p>";
    
    require_once '../../../core/Auth.php';
    echo "<p>✓ Auth.php loaded</p>";
    
    require_once '../../../core/Currency.php';
    echo "<p>✓ Currency.php loaded</p>";
    
    require_once '../../../core/Company.php';
    echo "<p>✓ Company.php loaded</p>";
    
    require_once '../../suppliers/Supplier.php';
    echo "<p>✓ Supplier.php loaded</p>";
    
    require_once 'PurchaseInvoice.php';
    echo "<p>✓ PurchaseInvoice.php loaded</p>";
    
    echo "<p style='color:green'>All files loaded successfully!</p>";
    
} catch (Throwable $e) {
    echo "<p style='color:red'>ERROR: " . $e->getMessage() . "</p>";
    echo "<p>File: " . $e->getFile() . "</p>";
    echo "<p>Line: " . $e->getLine() . "</p>";
}
?>