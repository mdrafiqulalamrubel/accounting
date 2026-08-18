<?php
require_once 'config/config.php';
$companyId = 1;
$users = Database::fetchAll(
    'SELECT u.id, u.name, u.email, u.role_id, u.branch_id, u.lang_code, u.is_active,
            r.name AS role_name, b.name AS branch_name
     FROM users u
     LEFT JOIN roles r ON r.id = u.role_id
     LEFT JOIN branches b ON b.id = u.branch_id
     WHERE u.company_id = ?
     ORDER BY u.name',
    [$companyId]
);
echo "Total users: " . count($users) . "\n\n";
foreach ($users as $u) {
    $json = json_encode($u);
    $escaped = htmlspecialchars($json, ENT_QUOTES, 'UTF-8');
    echo "--- User: " . $u['name'] . "\n";
    echo "Keys: " . implode(', ', array_keys($u)) . "\n";
    echo "JSON valid: " . (json_decode($json) ? 'YES' : 'NO') . "\n";
    echo "JSON: " . substr($json, 0, 300) . "\n\n";
}
