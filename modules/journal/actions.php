<?php
require_once '../../config/config.php';
require_once '../../core/Database.php';
require_once '../../core/Auth.php';
require_once '../../core/Company.php';
require_once 'JournalEntry.php';

Auth::check();
header('Content-Type: application/json');

$companyId = Auth::companyId();
$action    = $_POST['action'] ?? '';

try {
    if ($action === 'post') {
        JournalEntry::post((int)$_POST['id'], $companyId);
        echo json_encode(['ok' => true, 'msg' => 'Entry posted successfully.']);

    } elseif ($action === 'reverse') {
        $newId = JournalEntry::reverse(
            (int)$_POST['id'],
            $companyId,
            $_POST['date'],
            $_POST['narration'] ?? ''
        );
        echo json_encode(['ok' => true, 'msg' => 'Reversed successfully. New entry ID: ' . $newId]);

    } else {
        echo json_encode(['ok' => false, 'msg' => 'Unknown action.']);
    }
} catch (Exception $e) {
    echo json_encode(['ok' => false, 'msg' => $e->getMessage()]);
}