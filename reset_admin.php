<?php
require_once 'config/config.php';
require_once 'core/Database.php';

echo "<h2>Reset Admin Password</h2>";

// First, check if company exists
$company = Database::fetchOne("SELECT id FROM companies WHERE id = 1");
if (!$company) {
    echo "Creating company...<br>";
    Database::execute(
        "INSERT INTO companies (id, name, legal_name, address, phone, email) VALUES (1, 'Demo Company Ltd.', 'Demo Company Limited', 'Dhaka, Bangladesh', '+880-2-12345678', 'admin@example.com')"
    );
    echo "Company created.<br>";
}

// Check if branch exists
$branch = Database::fetchOne("SELECT id FROM branches WHERE company_id = 1");
if (!$branch) {
    Database::execute(
        "INSERT INTO branches (company_id, name, code, is_head, is_active) VALUES (1, 'Head Office', 'HO', 1, 1)"
    );
    $branchId = Database::getInstance()->lastInsertId();
    echo "Branch created.<br>";
} else {
    $branchId = $branch['id'];
}

// Create the correct password hash for 'Admin@123'
$password = 'Admin@123';
$hash = password_hash($password, PASSWORD_DEFAULT);

echo "Password: " . $password . "<br>";
echo "Generated Hash: " . $hash . "<br><br>";

// Delete existing admin user
Database::execute("DELETE FROM users WHERE email = 'admin@example.com'");
echo "Deleted existing admin user.<br>";

// Insert new admin user
$result = Database::execute(
    "INSERT INTO users (name, email, password_hash, role_id, company_id, branch_id, is_active) 
     VALUES (?, ?, ?, 1, 1, ?, 1)",
    ['Administrator', 'admin@example.com', $hash, $branchId]
);

echo "Admin user inserted.<br>";

// Verify
$user = Database::fetchOne("SELECT * FROM users WHERE email = 'admin@example.com'");
if ($user) {
    echo "<br><strong style='color:green'>✓ User found in database!</strong><br>";
    echo "User ID: " . $user['id'] . "<br>";
    echo "Name: " . $user['name'] . "<br>";
    echo "Email: " . $user['email'] . "<br>";
    echo "Company ID: " . $user['company_id'] . "<br>";
    echo "Branch ID: " . $user['branch_id'] . "<br>";
    echo "Active: " . ($user['is_active'] ? 'Yes' : 'No') . "<br>";
    
    // Test password verification
    if (password_verify($password, $user['password_hash'])) {
        echo "<br><strong style='color:green'>✓ Password verification SUCCESSFUL!</strong><br>";
    } else {
        echo "<br><strong style='color:red'>✗ Password verification FAILED!</strong><br>";
    }
} else {
    echo "<br><strong style='color:red'>✗ User not found in database!</strong><br>";
}

echo "<br><a href='login.php' class='btn btn-primary'>Go to Login Page</a>";

// Style
echo "<style>
    body { font-family: Arial; padding: 20px; }
    .btn { background: #4CAF50; color: white; padding: 10px 20px; text-decoration: none; border-radius: 5px; display: inline-block; }
</style>";
?>