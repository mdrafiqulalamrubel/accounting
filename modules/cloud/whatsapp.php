<?php
/**
 * modules/cloud/whatsapp.php
 * WhatsApp Sharing Integration
 */
require_once '../../config/config.php';

// Use existing whatsapp module
$whatsappFile = BASE_PATH . 'modules/whatsapp/index.php';
if (file_exists($whatsappFile)) {
    include $whatsappFile;
} else {
    Auth::check();
    $companyId = Auth::companyId();
    $pageTitle = 'WhatsApp Sharing';
    include BASE_PATH . 'templates/header.php';
    ?>
    <div class="page-header">
        <h1><i class="fab fa-whatsapp me-2 text-success"></i>WhatsApp Sharing</h1>
    </div>
    <div class="alert alert-success">
        <i class="fab fa-whatsapp me-2 fa-lg"></i>
        <strong>WhatsApp Integration</strong> — Share invoices, payment reminders, and statements directly via WhatsApp.
    </div>
    <div class="row g-3">
        <div class="col-md-4">
            <div class="card">
                <div class="card-header bg-success text-white"><strong>Share Invoices</strong></div>
                <div class="card-body">
                    <p class="text-muted small">Send sales invoices as PDF to customers via WhatsApp.</p>
                    <a href="<?= BASE_URL ?>modules/sales/invoices/index.php" class="btn btn-sm btn-outline-success">Go to Invoices</a>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card">
                <div class="card-header bg-success text-white"><strong>Payment Reminders</strong></div>
                <div class="card-body">
                    <p class="text-muted small">Send payment reminders for overdue invoices.</p>
                    <a href="<?= BASE_URL ?>modules/customers/index.php" class="btn btn-sm btn-outline-success">Go to Customers</a>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card">
                <div class="card-header bg-success text-white"><strong>Account Statements</strong></div>
                <div class="card-body">
                    <p class="text-muted small">Share customer account statements.</p>
                    <a href="<?= BASE_URL ?>modules/customers/statement.php" class="btn btn-sm btn-outline-success">View Statements</a>
                </div>
            </div>
        </div>
    </div>
    <div class="card mt-4">
        <div class="card-header"><strong>WhatsApp API Configuration</strong></div>
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label small">API Provider</label>
                    <select class="form-select form-select-sm">
                        <option>WhatsApp Business API</option>
                        <option>Twilio</option>
                        <option>WaBusiness</option>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label small">Phone Number ID</label>
                    <input type="text" class="form-control form-control-sm" placeholder="WhatsApp Business Phone ID">
                </div>
                <div class="col-md-4">
                    <label class="form-label small">API Token</label>
                    <input type="password" class="form-control form-control-sm" placeholder="Bearer token">
                </div>
            </div>
            <div class="mt-3">
                <button class="btn btn-success btn-sm"><i class="fas fa-save me-1"></i>Save Configuration</button>
            </div>
        </div>
    </div>
    <?php
    include BASE_PATH . 'templates/footer.php';
}
