<?php
/**
 * login.php  — root of /accounting/
 * Handles login form + authentication with modern split-screen design
 */
require_once __DIR__ . '/config/config.php';

Auth::start();

// Already logged in → go to dashboard
if (!empty($_SESSION['user_id'])) {
    header('Location: ' . BASE_URL . 'index.php');
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email    = trim($_POST['email']    ?? '');
    $password = trim($_POST['password'] ?? '');

    if (!$email || !$password) {
        $error = 'Email and password are required.';
    } else {
        $user = Database::fetchOne(
            'SELECT u.*, r.name AS role_name
             FROM users u
             JOIN roles r ON r.id = u.role_id
             WHERE u.email = ? AND u.is_active = 1
             LIMIT 1',
            [$email]
        );

        if ($user && password_verify($password, $user['password_hash'])) {
            Auth::login($user);
            // Update last login
            Database::execute(
                'UPDATE users SET last_login = NOW() WHERE id = ?',
                [$user['id']]
            );
            header('Location: ' . BASE_URL . 'index.php');
            exit;
        } else {
            $error = 'Invalid email or password.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Login — <?= APP_NAME ?></title>
<link rel="stylesheet"
      href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
<link rel="stylesheet"
      href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<style>
:root {
    --primary-color: #2563eb;
    --primary-hover: #1d4ed8;
    --dark-bg: #0f172a;
    --card-border: #e2e8f0;
}
* {
    box-sizing: border-box;
    font-family: 'Plus Jakarta Sans', system-ui, -apple-system, sans-serif;
}
body {
    margin: 0;
    padding: 0;
    background-color: #f8fafc;
    min-height: 100vh;
    display: flex;
    overflow-x: hidden;
}
.login-wrapper {
    display: flex;
    width: 100vw;
    min-height: 100vh;
}
/* Left Half: Accounting Banner / Image */
.login-banner {
    flex: 1;
    position: relative;
    background: linear-gradient(135deg, rgba(15, 23, 42, 0.88), rgba(30, 58, 138, 0.82)),
                url('https://images.unsplash.com/photo-1554224155-8d04cb21cd6c?auto=format&fit=crop&w=1400&q=80') center/cover no-repeat;
    display: flex;
    flex-direction: column;
    justify-content: space-between;
    padding: 3.5rem;
    color: #ffffff;
}
.login-banner::before {
    content: '';
    position: absolute;
    top: 0; left: 0; right: 0; bottom: 0;
    background: radial-gradient(circle at 20% 30%, rgba(37, 99, 235, 0.35) 0%, transparent 60%);
    pointer-events: none;
}
.banner-header {
    position: relative;
    z-index: 2;
    display: flex;
    align-items: center;
    gap: 12px;
}
.brand-icon {
    width: 48px;
    height: 48px;
    background: rgba(255, 255, 255, 0.15);
    backdrop-filter: blur(10px);
    border: 1px solid rgba(255, 255, 255, 0.25);
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 22px;
    color: #60a5fa;
    box-shadow: 0 8px 16px rgba(0,0,0,0.2);
}
.brand-title {
    font-size: 24px;
    font-weight: 800;
    letter-spacing: -0.5px;
    margin: 0;
    color: #ffffff;
}
.banner-body {
    position: relative;
    z-index: 2;
    max-width: 520px;
    margin: 2rem 0;
}
.banner-body h1 {
    font-size: 2.5rem;
    font-weight: 800;
    line-height: 1.25;
    margin-bottom: 1rem;
    background: linear-gradient(to right, #ffffff, #93c5fd);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
}
.banner-body p {
    font-size: 1.05rem;
    color: #94a3b8;
    line-height: 1.6;
    margin-bottom: 2rem;
}
.features-grid {
    display: flex;
    flex-direction: column;
    gap: 1.25rem;
}
.feature-card {
    display: flex;
    align-items: flex-start;
    gap: 1rem;
    padding: 1rem 1.25rem;
    background: rgba(255, 255, 255, 0.06);
    backdrop-filter: blur(12px);
    border: 1px solid rgba(255, 255, 255, 0.1);
    border-radius: 14px;
    transition: transform 0.2s ease, background 0.2s ease;
}
.feature-card:hover {
    transform: translateX(6px);
    background: rgba(255, 255, 255, 0.1);
}
.feature-icon {
    width: 38px;
    height: 38px;
    border-radius: 10px;
    background: rgba(37, 99, 235, 0.3);
    color: #60a5fa;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 16px;
    flex-shrink: 0;
}
.feature-info h6 {
    margin: 0 0 2px;
    font-size: 0.95rem;
    font-weight: 700;
    color: #f8fafc;
}
.feature-info p {
    margin: 0;
    font-size: 0.825rem;
    color: #94a3b8;
    line-height: 1.4;
}
.banner-footer {
    position: relative;
    z-index: 2;
    font-size: 0.85rem;
    color: #64748b;
}
.banner-footer strong {
    color: #cbd5e1;
}

/* Right Half: Login Form */
.login-form-container {
    flex: 1;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 2.5rem;
    background-color: #ffffff;
}
.login-form-box {
    width: 100%;
    max-width: 440px;
}
.form-header {
    margin-bottom: 2rem;
}
.form-header h2 {
    font-size: 1.85rem;
    font-weight: 800;
    color: #0f172a;
    letter-spacing: -0.5px;
    margin-bottom: 0.5rem;
}
.form-header p {
    color: #64748b;
    font-size: 0.95rem;
    margin: 0;
}
.form-label {
    font-size: 0.85rem;
    font-weight: 600;
    color: #334155;
    margin-bottom: 0.4rem;
}
.input-group {
    border-radius: 10px;
    box-shadow: 0 1px 2px rgba(0,0,0,0.05);
}
.input-group-text {
    background-color: #f8fafc;
    border-color: #cbd5e1;
    color: #64748b;
    padding-left: 1rem;
    padding-right: 1rem;
    border-radius: 10px 0 0 10px;
}
.form-control {
    border-color: #cbd5e1;
    padding: 0.75rem 1rem;
    font-size: 0.95rem;
    border-radius: 0 10px 10px 0;
    color: #0f172a;
    transition: all 0.15s ease-in-out;
}
.form-control:focus {
    border-color: #2563eb;
    box-shadow: 0 0 0 4px rgba(37, 99, 235, 0.12);
}
.btn-toggle-pass {
    border-color: #cbd5e1;
    background: #f8fafc;
    color: #64748b;
    border-radius: 0 10px 10px 0 !important;
}
.btn-toggle-pass:hover {
    background: #e2e8f0;
    color: #334155;
}
.btn-login {
    background: linear-gradient(135deg, #2563eb 0%, #1d4ed8 100%);
    border: none;
    color: #ffffff;
    padding: 0.85rem 1.5rem;
    border-radius: 10px;
    font-size: 1rem;
    font-weight: 700;
    width: 100%;
    margin-top: 0.5rem;
    box-shadow: 0 4px 12px rgba(37, 99, 235, 0.25);
    transition: all 0.2s ease;
    cursor: pointer;
}
.btn-login:hover {
    background: linear-gradient(135deg, #1d4ed8 0%, #1e40af 100%);
    transform: translateY(-2px);
    box-shadow: 0 6px 18px rgba(37, 99, 235, 0.35);
}
.btn-login:active {
    transform: translateY(0);
}
.demo-box {
    background: #f0fdf4;
    border: 1px solid #bbf7d0;
    border-radius: 12px;
    padding: 1rem 1.25rem;
    margin-top: 2rem;
    font-size: 0.85rem;
    color: #166534;
}
.demo-box strong {
    color: #15803d;
    display: block;
    margin-bottom: 0.5rem;
}
.demo-box code {
    background: #dcfce7;
    color: #14532d;
    padding: 2px 6px;
    border-radius: 4px;
    font-size: 0.85rem;
}
.login-footer-text {
    margin-top: 2rem;
    text-align: center;
    font-size: 0.8rem;
    color: #94a3b8;
}

/* Responsive Breakpoints */
@media (max-width: 991.98px) {
    .login-wrapper {
        flex-direction: column;
    }
    .login-banner {
        padding: 2.5rem 2rem;
    }
    .banner-body h1 {
        font-size: 1.85rem;
    }
    .features-grid {
        display: none;
    }
    .login-form-container {
        padding: 2.5rem 1.5rem;
    }
}
</style>
</head>
<body>

<div class="login-wrapper">
    <!-- Left Half: Accounting Banner -->
    <div class="login-banner">
        <div class="banner-header">
            <div class="brand-icon">
                <i class="fas fa-calculator"></i>
            </div>
            <h3 class="brand-title"><?= APP_NAME ?></h3>
        </div>

        <div class="banner-body">
            <h1>Smart Financial Management for Modern Business</h1>
            <p>Streamline your ledger accounts, GST invoicing, HR payroll, and multi-branch audit compliance with full operational transparency.</p>

            <div class="features-grid">
                <div class="feature-card">
                    <div class="feature-icon">
                        <i class="fas fa-chart-pie"></i>
                    </div>
                    <div class="feature-info">
                        <h6>Real-time Ledger & Analytics</h6>
                        <p>Instant financial reporting, profit & loss, and trial balance calculations.</p>
                    </div>
                </div>

                <div class="feature-card">
                    <div class="feature-icon">
                        <i class="fas fa-file-invoice-dollar"></i>
                    </div>
                    <div class="feature-info">
                        <h6>GST & E-Invoicing Built-in</h6>
                        <p>Generate GSTR1, GSTR3B reports and manage statutory tax filings with ease.</p>
                    </div>
                </div>

                <div class="feature-card">
                    <div class="feature-icon">
                        <i class="fas fa-users-gear"></i>
                    </div>
                    <div class="feature-info">
                        <h6>Automated HR & Payroll</h6>
                        <p>Seamless employee profile management, attendance, and salary slips.</p>
                    </div>
                </div>
            </div>
        </div>

        <div class="banner-footer">
            Designed & Developed by <strong>RAlam Rubel</strong> &nbsp;•&nbsp; <?= APP_NAME ?> v<?= APP_VERSION ?>
        </div>
    </div>

    <!-- Right Half: Login Form -->
    <div class="login-form-container">
        <div class="login-form-box">
            <div class="form-header">
                <h2>Sign In</h2>
                <p>Welcome back! Enter your login details to access your account.</p>
            </div>

            <?php if ($error): ?>
            <div class="alert alert-danger d-flex align-items-center gap-2 py-2.5 px-3 mb-4 rounded-3">
                <i class="fas fa-exclamation-circle fs-5"></i>
                <span class="small fw-semibold"><?= htmlspecialchars($error) ?></span>
            </div>
            <?php endif; ?>

            <form method="POST" autocomplete="on">
                <div class="mb-3">
                    <label class="form-label">Email Address</label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="fas fa-envelope"></i></span>
                        <input type="email" name="email" class="form-control"
                               placeholder="admin@example.com"
                               value="<?= htmlspecialchars($_POST['email'] ?? '') ?>"
                               required autofocus>
                    </div>
                </div>

                <div class="mb-4">
                    <label class="form-label">Password</label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="fas fa-lock"></i></span>
                        <input type="password" name="password" id="passwordField"
                               class="form-control" placeholder="••••••••" required style="border-radius: 0;">
                        <button type="button" class="btn btn-toggle-pass px-3"
                                onclick="togglePass()" id="passBtn">
                            <i class="fas fa-eye" id="passIcon"></i>
                        </button>
                    </div>
                </div>

                <button type="submit" class="btn-login">
                    <i class="fas fa-sign-in-alt me-2"></i>Sign In
                </button>
            </form>

            <!-- Demo credentials box -->
            <div class="demo-box">
                <strong><i class="fas fa-shield-halved me-1"></i>Demo Credentials</strong>
                Email: <code>admin@example.com</code><br>
                Password: <code>Admin@123</code><br>
                <div class="mt-1 text-muted" style="font-size: 0.78rem;">
                    Run <code>install/seed.php</code> if you need to re-seed default demo accounts.
                </div>
            </div>

            <p class="login-footer-text">
                &copy; <?= date('Y') ?> <?= APP_NAME ?>. All rights reserved.
            </p>
        </div>
    </div>
</div>

<script>
function togglePass() {
    const f = document.getElementById('passwordField');
    const i = document.getElementById('passIcon');
    if (f.type === 'password') {
        f.type = 'text';
        i.className = 'fas fa-eye-slash';
    } else {
        f.type = 'password';
        i.className = 'fas fa-eye';
    }
}
</script>
</body>
</html>
