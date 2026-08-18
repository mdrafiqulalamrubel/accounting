<?php
/**
 * Auth — session management & access control
 */
class Auth
{
    public static function start(): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
    }

    public static function check(): void
    {
        self::start();
        if (empty($_SESSION['user_id'])) {
            header('Location: ' . BASE_URL . 'login.php');
            exit;
        }
    }

    public static function id(): int        { return (int)($_SESSION['user_id']    ?? 0); }
    public static function name(): string   { return (string)($_SESSION['user_name'] ?? ''); }
    public static function companyId(): int { return (int)($_SESSION['company_id'] ?? 0); }
    public static function branchId(): ?int
    {
        return isset($_SESSION['branch_id']) && $_SESSION['branch_id']
            ? (int)$_SESSION['branch_id']
            : null;
    }

    public static function login(array $user): void
    {
        self::start();
        $_SESSION['user_id']    = $user['id'];
        $_SESSION['user_name']  = $user['name'];
        $_SESSION['user_email'] = $user['email'];
        $_SESSION['role_id']    = $user['role_id'];
        $_SESSION['company_id'] = $user['company_id'];
        $_SESSION['branch_id']  = $user['branch_id'] ?? null;
        session_regenerate_id(true);
    }

    public static function logout(): void
    {
        self::start();
        session_unset();
        session_destroy();
        header('Location: ' . BASE_URL . 'login.php');
        exit;
    }
}
