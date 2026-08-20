<?php
/**
 * Creates accounting_online.sql — 100% clean, no VIEWs, safe for shared hosting.
 * Run: php install/make_clean_sql.php
 */
$inputFile  = __DIR__ . '/../accounting.sql';
$outputFile = __DIR__ . '/../accounting_online.sql';

if (!file_exists($inputFile)) {
    die("ERROR: accounting.sql not found.\n");
}

$lines   = file($inputFile);
$out     = [];
$skip    = false;
$skipped = 0;

for ($i = 0; $i < count($lines); $i++) {
    $line = $lines[$i];

    // Start skipping at "Stand-in structure for view" comment
    if (preg_match('/^-- Stand-in structure for view/i', $line)) {
        $skip = true;
    }

    // Start skipping at "Structure for view" comment (the real CREATE VIEW block)
    if (preg_match('/^-- Structure for view/i', $line)) {
        $skip = true;
    }

    // Start skipping at any DROP TABLE for a view name
    if (preg_match('/^DROP TABLE IF EXISTS `vw_/i', $line)) {
        $skip = true;
    }

    // Start skipping at any CREATE ALGORITHM / CREATE VIEW line
    if (preg_match('/^CREATE (ALGORITHM|.*?VIEW\s)/i', $line)) {
        $skip = true;
    }

    if ($skip) {
        $skipped++;
        // Stop skipping after a line ending with ";\n" (end of SQL statement)
        // or after a separator line like "-- ---"
        if (
            preg_match('/;\s*$/', rtrim($line)) ||
            preg_match('/^-- -{10,}/', $line)
        ) {
            $skip = false;
            // Add a marker comment
            $out[] = "-- [removed: view/statement not supported on shared hosting]\n";
        }
        continue;
    }

    $out[] = $line;
}

file_put_contents($outputFile, implode('', $out));

// Final verification
$finalContent = file_get_contents($outputFile);
$hasView      = preg_match('/CREATE\s+(ALGORITHM|.*?VIEW\s)/i', $finalContent);
$hasDrop      = substr_count($finalContent, 'vw_');

echo "✅ accounting_online.sql generated!\n";
echo "   Original lines : " . count($lines) . "\n";
echo "   Output lines   : " . count($out)   . "\n";
echo "   Lines skipped  : $skipped\n";
echo "   CREATE VIEW remaining: " . ($hasView ? "⚠️  YES - check manually!" : "✅ NONE") . "\n";
echo "   'vw_' references remaining: $hasDrop (only comments are OK)\n";
echo "\n📁 File saved: $outputFile\n";
echo "   Size: " . number_format(filesize($outputFile) / 1024, 1) . " KB\n";
echo "\n👉 Import THIS file in phpMyAdmin: accounting_online.sql\n";
