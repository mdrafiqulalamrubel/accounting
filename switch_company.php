<?php
/**
 * switch_company.php — Instant Multi-Company & Branch Switcher for SaaS
 */
require_once __DIR__ . '/config/config.php';
Auth::check();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $companyId = (int)($_POST['company_id'] ?? 0);
    $branchId  = (int)($_POST['branch_id'] ?? 0);

    if ($companyId > 0) {
        $co = Database::fetchOne("SELECT id FROM companies WHERE id=?", [$companyId]);
        if ($co) {
            $_SESSION['company_id'] = $companyId;
            if ($branchId > 0) {
                $_SESSION['branch_id'] = $branchId;
            } else {
                $b = Database::fetchOne("SELECT id FROM branches WHERE company_id=? ORDER BY is_head DESC LIMIT 1", [$companyId]);
                $_SESSION['branch_id'] = $b['id'] ?? null;
            }
        }
    }
}

$redirect = $_SERVER['HTTP_REFERER'] ?? (BASE_URL . 'index.php');
header('Location: ' . $redirect);
exit;
