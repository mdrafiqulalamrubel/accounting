<?php
/**
 * Strips CREATE VIEW blocks from accounting.sql for shared hosting import.
 * Run: php install/strip_views.php
 */
$inputFile  = __DIR__ . '/../accounting.sql';
$outputFile = __DIR__ . '/../accounting_online.sql';

if (!file_exists($inputFile)) {
    die("ERROR: accounting.sql not found at $inputFile\n");
}

$sql = file_get_contents($inputFile);
$originalLen = strlen($sql);

// 1. Remove "Stand-in structure for view" blocks (fake CREATE TABLE for the view)
//    Matches: comment line + blank line + CREATE TABLE `vw_...` (...); 
$sql = preg_replace(
    '/-- Stand-in structure for view `vw_[^`]+`.*?\n[^\n]*\n' .
    'CREATE TABLE `vw_[^`]+` \(.*?\);\n/s',
    "-- [VIEW stand-in table removed for shared hosting compatibility]\n",
    $sql
);

// 2. Remove actual CREATE VIEW / DROP TABLE + CREATE ALGORITHM blocks
$sql = preg_replace(
    '/-- Structure for view `vw_[^`]+`.*?\n[^\n]*\n' .
    'DROP TABLE IF EXISTS `vw_[^`]+`;\n' .
    'CREATE ALGORITHM[^;]+;\n/s',
    "-- [CREATE VIEW removed - not permitted on shared hosting]\n",
    $sql
);

// 3. Safety: also remove any bare CREATE VIEW ... ; lines not caught above
$sql = preg_replace(
    '/^CREATE\s+(ALGORITHM\s*=\s*\S+\s+)?(DEFINER\s*=\s*\S+\s+)?SQL\s+SECURITY\s+\S+\s+VIEW\s+.*?;\s*$/ms',
    "-- [CREATE VIEW removed]\n",
    $sql
);

// Verify
$remaining = substr_count($sql, 'CREATE VIEW') + substr_count($sql, 'CREATE ALGORITHM');
$viewRefs  = preg_match_all('/vw_\w+/', $sql, $m);

file_put_contents($outputFile, $sql);

echo "✅ Done!\n";
echo "  Input size : " . number_format($originalLen)        . " bytes\n";
echo "  Output size: " . number_format(strlen($sql))        . " bytes\n";
echo "  Removed    : " . number_format($originalLen - strlen($sql)) . " bytes\n";
echo "  Remaining CREATE VIEW/ALGORITHM: $remaining\n";
echo "  Remaining 'vw_' references: $viewRefs\n";
if ($viewRefs > 0) {
    echo "  References found: " . implode(', ', array_unique($m[0])) . "\n";
}
echo "  Output file: $outputFile\n";
echo "\nIMPORT THIS FILE to your online phpMyAdmin:\n  accounting_online.sql\n";
