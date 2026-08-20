<?php
/**
 * install/clean_depts.php
 * Cleans up duplicate departments and designations from the database.
 * Usage: Visit http://your-domain/install/clean_depts.php
 */

require_once dirname(__DIR__) . '/config/config.php';

try {
    $pdo = Database::getInstance();
    $pdo->exec("SET FOREIGN_KEY_CHECKS = 0;");
    echo "<h3>Disabling FOREIGN_KEY_CHECKS...</h3>";

    // 1. Fetch departments
    $depts = Database::fetchAll("SELECT * FROM departments");
    $deptMap = []; // old_id => canonical_id
    $canonicalDepts = []; // name => canonical_id

    foreach ($depts as $d) {
        $name = trim($d['name']);
        if (!isset($canonicalDepts[$name])) {
            $canonicalDepts[$name] = $d['id'];
        }
        $deptMap[$d['id']] = $canonicalDepts[$name];
    }

    // 2. Fetch designations
    $desigs = Database::fetchAll("SELECT * FROM designations");
    $desigMap = []; // old_id => canonical_id
    $canonicalDesigs = []; // name => canonical_id

    foreach ($desigs as $dg) {
        $name = trim($dg['name']);
        if (!isset($canonicalDesigs[$name])) {
            $canonicalDesigs[$name] = $dg['id'];
        }
        $desigMap[$dg['id']] = $canonicalDesigs[$name];
    }

    echo "<p>Canonical Departments mapping: " . htmlspecialchars(json_encode($canonicalDepts)) . "</p>";
    echo "<p>Canonical Designations mapping: " . htmlspecialchars(json_encode($canonicalDesigs)) . "</p>";

    // 3. Update employees
    $employees = Database::fetchAll("SELECT id, name, department_id, designation_id FROM employees");
    foreach ($employees as $e) {
        $oldDeptId = $e['department_id'];
        $oldDesigId = $e['designation_id'];
        $newDeptId = $oldDeptId ? ($deptMap[$oldDeptId] ?? $oldDeptId) : null;
        $newDesigId = $oldDesigId ? ($desigMap[$oldDesigId] ?? $oldDesigId) : null;

        if ($newDeptId !== $oldDeptId || $newDesigId !== $oldDesigId) {
            Database::execute(
                "UPDATE employees SET department_id = ?, designation_id = ? WHERE id = ?",
                [$newDeptId, $newDesigId, $e['id']]
            );
            echo "<li>Updated Employee {$e['name']} (ID: {$e['id']}): Dept {$oldDeptId} -> {$newDeptId}, Desig {$oldDesigId} -> {$newDesigId}</li>";
        }
    }

    // 4. Update designations department_id
    foreach ($desigs as $dg) {
        $oldDeptId = $dg['department_id'];
        $newDeptId = $oldDeptId ? ($deptMap[$oldDeptId] ?? $oldDeptId) : null;
        if ($newDeptId !== $oldDeptId) {
            Database::execute("UPDATE designations SET department_id = ? WHERE id = ?", [$newDeptId, $dg['id']]);
        }
    }

    // Link canonical designations to parent departments
    $softEngDeptId = $canonicalDepts['Software Engineering'] ?? $canonicalDepts['Engineering & IT'] ?? null;
    $finDeptId = $canonicalDepts['Finance & Accounting'] ?? null;
    $hrDeptId = $canonicalDepts['Human Resources'] ?? null;

    if ($softEngDeptId && isset($canonicalDesigs['Senior Software Engineer'])) {
        Database::execute("UPDATE designations SET department_id = ? WHERE id = ?", [$softEngDeptId, $canonicalDesigs['Senior Software Engineer']]);
        echo "<li>Linked 'Senior Software Engineer' to Department ID: {$softEngDeptId}</li>";
    }
    if ($finDeptId) {
        if (isset($canonicalDesigs['Senior Accountant'])) {
            Database::execute("UPDATE designations SET department_id = ? WHERE id = ?", [$finDeptId, $canonicalDesigs['Senior Accountant']]);
            echo "<li>Linked 'Senior Accountant' to Department ID: {$finDeptId}</li>";
        }
        if (isset($canonicalDesigs['Chief Accountant'])) {
            Database::execute("UPDATE designations SET department_id = ? WHERE id = ?", [$finDeptId, $canonicalDesigs['Chief Accountant']]);
            echo "<li>Linked 'Chief Accountant' to Department ID: {$finDeptId}</li>";
        }
    }
    if ($hrDeptId && isset($canonicalDesigs['HR Manager'])) {
        Database::execute("UPDATE designations SET department_id = ? WHERE id = ?", [$hrDeptId, $canonicalDesigs['HR Manager']]);
        echo "<li>Linked 'HR Manager' to Department ID: {$hrDeptId}</li>";
    }

    // 5. Delete duplicate departments
    $canonicalDeptIds = array_values($canonicalDepts);
    if (!empty($canonicalDeptIds)) {
        $inQuery = implode(',', array_map('intval', $canonicalDeptIds));
        $deletedDepts = Database::execute("DELETE FROM departments WHERE id NOT IN ($inQuery)", []);
        echo "<p>Deleted {$deletedDepts} duplicate department records.</p>";
    }

    // 6. Delete duplicate designations
    $canonicalDesigIds = array_values($canonicalDesigs);
    if (!empty($canonicalDesigIds)) {
        $inQuery = implode(',', array_map('intval', $canonicalDesigIds));
        $deletedDesigs = Database::execute("DELETE FROM designations WHERE id NOT IN ($inQuery)", []);
        echo "<p>Deleted {$deletedDesigs} duplicate designation records.</p>";
    }

    $pdo->exec("SET FOREIGN_KEY_CHECKS = 1;");
    echo "<h3>Re-enabling FOREIGN_KEY_CHECKS...</h3>";
    echo "<h2 style='color: green;'>Database cleanup completed successfully!</h2>";

} catch (Exception $e) {
    echo "<h2 style='color: red;'>Fatal Error: " . htmlspecialchars($e->getMessage()) . "</h2>";
}
