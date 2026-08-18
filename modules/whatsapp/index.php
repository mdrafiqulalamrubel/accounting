<?php
/**
 * modules/whatsapp/index.php  —  WhatsApp Integration
 * Supports Meta (WhatsApp Business API), Twilio, WATI, Custom HTTP
 */
require_once '../../config/config.php';
Auth::check();
$companyId = Auth::companyId();
$pageTitle = 'WhatsApp';

// ── AJAX ──────────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    $action = $_POST['action'] ?? '';
    try {

        // ── Save WhatsApp Config ─────────────────────────────────────────
        if ($action === 'save_config') {
            $existing = Database::fetchOne(
                'SELECT id FROM whatsapp_config WHERE company_id=?', [$companyId]
            );
            if ($existing) {
                Database::execute(
                    'UPDATE whatsapp_config SET
                     provider=?,api_url=?,api_key=?,phone_id=?,from_number=?,
                     is_active=?,test_mode=?,updated_at=NOW()
                     WHERE company_id=?',
                    [
                        $_POST['provider'],
                        $_POST['api_url']     ?? null,
                        trim($_POST['api_key'] ?? ''),
                        trim($_POST['phone_id'] ?? ''),
                        trim($_POST['from_number'] ?? ''),
                        (int)($_POST['is_active'] ?? 0),
                        (int)($_POST['test_mode']  ?? 1),
                        $companyId,
                    ]
                );
            } else {
                Database::execute(
                    'INSERT INTO whatsapp_config
                     (company_id,provider,api_url,api_key,phone_id,from_number,is_active,test_mode)
                     VALUES (?,?,?,?,?,?,?,?)',
                    [
                        $companyId,
                        $_POST['provider'],
                        $_POST['api_url']      ?? null,
                        trim($_POST['api_key'] ?? ''),
                        trim($_POST['phone_id'] ?? ''),
                        trim($_POST['from_number'] ?? ''),
                        (int)($_POST['is_active'] ?? 0),
                        (int)($_POST['test_mode']  ?? 1),
                    ]
                );
            }
            echo json_encode(['ok' => true, 'msg' => 'WhatsApp configuration saved.']);

        // ── Save Template ─────────────────────────────────────────────────
        } elseif ($action === 'save_template') {
            $key  = trim($_POST['template_key'] ?? '');
            $lang = trim($_POST['lang_code']    ?? 'en');
            $body = trim($_POST['body']         ?? '');
            if (!$key || !$body) throw new Exception('Key and body are required.');

            Database::execute(
                'INSERT INTO whatsapp_templates
                 (company_id,template_key,lang_code,body,is_active)
                 VALUES (?,?,?,?,1)
                 ON DUPLICATE KEY UPDATE body=VALUES(body), is_active=1',
                [$companyId, $key, $lang, $body]
            );
            echo json_encode(['ok' => true, 'msg' => 'Template saved.']);

        // ── Send WhatsApp Message ─────────────────────────────────────────
        } elseif ($action === 'send') {
            $to      = preg_replace('/[^0-9+]/', '', $_POST['to'] ?? '');
            $message = trim($_POST['message'] ?? '');
            if (strlen($to) < 8)  throw new Exception('Invalid phone number.');
            if (!$message)        throw new Exception('Message cannot be empty.');

            $cfg = Database::fetchOne(
                'SELECT * FROM whatsapp_config WHERE company_id=? AND is_active=1',
                [$companyId]
            );
            if (!$cfg) throw new Exception('WhatsApp is not configured or not active.');

            $logId = Database::execute(
                'INSERT INTO whatsapp_log
                 (company_id,to_number,message,ref_type,ref_id,status,sent_at)
                 VALUES (?,?,?,?,?,?,NOW())',
                [
                    $companyId, $to, $message,
                    $_POST['ref_type'] ?? null,
                    (int)($_POST['ref_id'] ?? 0) ?: null,
                    'queued',
                ]
            );

            // Dispatch based on provider
            $result = self_sendWhatsApp($cfg, $to, $message);

            Database::execute(
                'UPDATE whatsapp_log SET status=?,provider_msg_id=?,error_message=?
                 WHERE id=?',
                [
                    $result['ok'] ? 'sent' : 'failed',
                    $result['message_id'] ?? null,
                    $result['error']      ?? null,
                    $logId,
                ]
            );

            echo json_encode([
                'ok'  => $result['ok'],
                'msg' => $result['ok']
                    ? 'Message sent successfully.'
                    : 'Failed: ' . ($result['error'] ?? 'Unknown error'),
            ]);

        // ── Send Bulk (invoice reminders) ─────────────────────────────────
        } elseif ($action === 'send_bulk') {
            $templateKey = $_POST['template_key'] ?? 'invoice_due';
            $invoiceIds  = json_decode($_POST['invoice_ids'] ?? '[]', true);
            if (empty($invoiceIds)) throw new Exception('No invoices selected.');

            $cfg = Database::fetchOne(
                'SELECT * FROM whatsapp_config WHERE company_id=? AND is_active=1',
                [$companyId]
            );
            if (!$cfg) throw new Exception('WhatsApp is not configured.');

            $tpl = Database::fetchOne(
                'SELECT body FROM whatsapp_templates
                 WHERE company_id=? AND template_key=? AND is_active=1
                 ORDER BY lang_code LIMIT 1',
                [$companyId, $templateKey]
            );
            if (!$tpl) throw new Exception("Template '{$templateKey}' not found.");

            $sent = 0; $failed = 0;
            foreach ($invoiceIds as $invId) {
                $inv = Database::fetchOne(
                    'SELECT i.*,p.name AS party_name,p.mobile,p.phone
                     FROM invoices i JOIN parties p ON p.id=i.party_id
                     WHERE i.id=? AND i.company_id=?',
                    [(int)$invId, $companyId]
                );
                if (!$inv) continue;
                $mobile = preg_replace('/[^0-9+]/', '', $inv['mobile'] ?? $inv['phone'] ?? '');
                if (strlen($mobile) < 8) { $failed++; continue; }

                // Build message from template
                $msg = str_replace(
                    ['{party}', '{voucher_no}', '{amount}', '{due_date}', '{company}'],
                    [
                        $inv['party_name'],
                        $inv['voucher_no'],
                        number_format($inv['balance_due'], 2),
                        $inv['due_date'] ? date('d M Y', strtotime($inv['due_date'])) : '',
                        Database::fetchOne('SELECT name FROM companies WHERE id=?',[$companyId])['name'] ?? '',
                    ],
                    $tpl['body']
                );

                $logId = Database::execute(
                    'INSERT INTO whatsapp_log
                     (company_id,to_number,message,ref_type,ref_id,status,sent_at)
                     VALUES (?,?,?,?,?,?,NOW())',
                    [$companyId, $mobile, $msg, 'invoice', $invId, 'queued']
                );
                $result = self_sendWhatsApp($cfg, $mobile, $msg);
                Database::execute(
                    'UPDATE whatsapp_log SET status=?,provider_msg_id=?,error_message=?
                     WHERE id=?',
                    [
                        $result['ok'] ? 'sent' : 'failed',
                        $result['message_id'] ?? null,
                        $result['error']      ?? null,
                        $logId,
                    ]
                );
                $result['ok'] ? $sent++ : $failed++;
            }
            echo json_encode(['ok' => true, 'msg' => "Sent: $sent, Failed: $failed"]);

        // ── Get log ───────────────────────────────────────────────────────
        } elseif ($action === 'get_log') {
            $rows = Database::fetchAll(
                'SELECT wl.*
                 FROM whatsapp_log wl
                 WHERE wl.company_id=?
                 ORDER BY wl.sent_at DESC
                 LIMIT 200',
                [$companyId]
            );
            echo json_encode($rows);

        } else {
            echo json_encode(['ok' => false, 'msg' => 'Unknown action.']);
        }
    } catch (Exception $e) {
        echo json_encode(['ok' => false, 'msg' => $e->getMessage()]);
    }
    exit;
}

// ── Send dispatcher ───────────────────────────────────────────────────────
function self_sendWhatsApp(array $cfg, string $to, string $message): array
{
    if ((int)$cfg['test_mode']) {
        // Test mode: log only, don't actually send
        return ['ok' => true, 'message_id' => 'TEST_' . time(), 'error' => null];
    }

    try {
        switch ($cfg['provider']) {
            case 'meta':
                return sendMeta($cfg, $to, $message);
            case 'twilio':
                return sendTwilio($cfg, $to, $message);
            case 'wati':
                return sendWATI($cfg, $to, $message);
            case 'custom':
                return sendCustom($cfg, $to, $message);
            default:
                return ['ok' => false, 'message_id' => null, 'error' => 'Unknown provider'];
        }
    } catch (Throwable $e) {
        return ['ok' => false, 'message_id' => null, 'error' => $e->getMessage()];
    }
}

function sendMeta(array $cfg, string $to, string $message): array
{
    $url    = "https://graph.facebook.com/v18.0/{$cfg['phone_id']}/messages";
    $payload= json_encode([
        'messaging_product' => 'whatsapp',
        'to'                => $to,
        'type'              => 'text',
        'text'              => ['body' => $message],
    ]);
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $payload,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER     => [
            'Authorization: Bearer ' . $cfg['api_key'],
            'Content-Type: application/json',
        ],
    ]);
    $resp   = json_decode(curl_exec($ch), true);
    $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($status >= 200 && $status < 300 && isset($resp['messages'][0]['id'])) {
        return ['ok' => true, 'message_id' => $resp['messages'][0]['id'], 'error' => null];
    }
    return ['ok' => false, 'message_id' => null,
            'error' => $resp['error']['message'] ?? 'Meta API error'];
}

function sendTwilio(array $cfg, string $to, string $message): array
{
    $parts  = explode(':', $cfg['api_key'], 2); // accountSid:authToken
    if (count($parts) < 2) return ['ok'=>false,'message_id'=>null,'error'=>'Invalid Twilio key format (use SID:TOKEN)'];
    [$sid, $token] = $parts;
    $url    = "https://api.twilio.com/2010-04-01/Accounts/{$sid}/Messages.json";
    $ch     = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => http_build_query([
            'From' => 'whatsapp:' . $cfg['from_number'],
            'To'   => 'whatsapp:' . $to,
            'Body' => $message,
        ]),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_USERPWD        => "$sid:$token",
    ]);
    $resp   = json_decode(curl_exec($ch), true);
    curl_close($ch);
    if (isset($resp['sid'])) {
        return ['ok' => true, 'message_id' => $resp['sid'], 'error' => null];
    }
    return ['ok'=>false,'message_id'=>null,'error'=>$resp['message']??'Twilio error'];
}

function sendWATI(array $cfg, string $to, string $message): array
{
    $url  = rtrim($cfg['api_url'] ?? 'https://live-server.wati.io', '/') . '/api/v1/sendSessionMessage/' . ltrim($to, '+');
    $ch   = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => json_encode(['messageText' => $message]),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER     => [
            'Authorization: Bearer ' . $cfg['api_key'],
            'Content-Type: application/json',
        ],
    ]);
    $resp = json_decode(curl_exec($ch), true);
    curl_close($ch);
    return isset($resp['result'])
        ? ['ok'=>true,'message_id'=>null,'error'=>null]
        : ['ok'=>false,'message_id'=>null,'error'=>$resp['message']??'WATI error'];
}

function sendCustom(array $cfg, string $to, string $message): array
{
    if (empty($cfg['api_url'])) return ['ok'=>false,'message_id'=>null,'error'=>'API URL not set'];
    $ch = curl_init($cfg['api_url']);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => json_encode(['to'=>$to,'message'=>$message,'key'=>$cfg['api_key']]),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
    ]);
    $resp   = json_decode(curl_exec($ch), true);
    $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return $status >= 200 && $status < 300
        ? ['ok'=>true,'message_id'=>$resp['id']??null,'error'=>null]
        : ['ok'=>false,'message_id'=>null,'error'=>$resp['error']??'HTTP '.$status];
}

// ── Page data ─────────────────────────────────────────────────────────────
$waConfig  = Database::fetchOne(
    'SELECT * FROM whatsapp_config WHERE company_id=?', [$companyId]
);
$templates = Database::fetchAll(
    'SELECT * FROM whatsapp_templates WHERE company_id=? ORDER BY template_key,lang_code',
    [$companyId]
);
$recentLog = Database::fetchAll(
    'SELECT * FROM whatsapp_log WHERE company_id=? ORDER BY sent_at DESC LIMIT 50',
    [$companyId]
);

// Overdue invoices for bulk send
$overdueInvoices = Database::fetchAll(
    'SELECT i.id,i.voucher_no,i.due_date,i.balance_due,
            p.name AS party_name, p.mobile, p.phone
     FROM invoices i
     JOIN parties p ON p.id=i.party_id
     WHERE i.company_id=?
       AND i.status NOT IN ("cancelled","paid","draft")
       AND i.balance_due > 0
       AND i.due_date < CURDATE()
     ORDER BY i.due_date
     LIMIT 100',
    [$companyId]
);

$defaultTemplates = [
    'invoice_due'       => "Dear {party},\nYour invoice {voucher_no} of amount {amount} was due on {due_date}. Kindly arrange payment at the earliest.\n— {company}",
    'payment_receipt'   => "Dear {party},\nThank you! We received your payment of {amount} against {voucher_no}.\n— {company}",
    'interest_notice'   => "Dear {party},\nPlease note that interest has been charged on your overdue invoice {voucher_no}. Amount: {amount}.\n— {company}",
    'po_confirmation'   => "Dear {party},\nYour Purchase Order {voucher_no} has been confirmed. Expected delivery: {due_date}.\n— {company}",
];

include '../../templates/header.php';
?>

<div class="page-header">
    <h1><i class="fab fa-whatsapp me-2 text-success"></i>WhatsApp Integration</h1>
    <?php if ($waConfig && $waConfig['is_active']): ?>
    <span class="badge bg-success fs-6"><i class="fas fa-circle me-1"></i>Active</span>
    <?php else: ?>
    <span class="badge bg-secondary fs-6">Inactive</span>
    <?php endif; ?>
</div>

<!-- Nav tabs -->
<ul class="nav nav-tabs mb-3" id="waTabs">
    <li class="nav-item"><a class="nav-link active" data-bs-toggle="tab" href="#tabConfig">
        <i class="fas fa-cog me-1"></i>Configuration
    </a></li>
    <li class="nav-item"><a class="nav-link" data-bs-toggle="tab" href="#tabTemplates">
        <i class="fas fa-file-alt me-1"></i>Templates
    </a></li>
    <li class="nav-item"><a class="nav-link" data-bs-toggle="tab" href="#tabSend">
        <i class="fas fa-paper-plane me-1"></i>Send Message
    </a></li>
    <li class="nav-item"><a class="nav-link" data-bs-toggle="tab" href="#tabBulk">
        <i class="fas fa-users me-1"></i>Bulk Reminders
        <?php if (count($overdueInvoices)): ?>
        <span class="badge bg-danger ms-1"><?= count($overdueInvoices) ?></span>
        <?php endif; ?>
    </a></li>
    <li class="nav-item"><a class="nav-link" data-bs-toggle="tab" href="#tabLog">
        <i class="fas fa-history me-1"></i>Log
        <span class="badge bg-secondary ms-1"><?= count($recentLog) ?></span>
    </a></li>
</ul>

<div class="tab-content">

    <!-- ── CONFIGURATION ──────────────────────────────────────────── -->
    <div class="tab-pane fade show active" id="tabConfig">
        <div class="card shadow-sm">
            <div class="card-header py-2 bg-success text-white fw-semibold">
                <i class="fab fa-whatsapp me-1"></i> API Configuration
            </div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-3">
                        <label class="form-label fw-semibold">Provider</label>
                        <select id="waProv" class="form-select" onchange="onProviderChange()">
                            <option value="meta"   <?= ($waConfig['provider']??'meta')==='meta'   ?'selected':'' ?>>Meta (Official API)</option>
                            <option value="twilio" <?= ($waConfig['provider']??'')==='twilio' ?'selected':'' ?>>Twilio</option>
                            <option value="wati"   <?= ($waConfig['provider']??'')==='wati'   ?'selected':'' ?>>WATI</option>
                            <option value="custom" <?= ($waConfig['provider']??'')==='custom' ?'selected':'' ?>>Custom HTTP</option>
                        </select>
                    </div>
                    <div class="col-md-4" id="waApiUrlWrap">
                        <label class="form-label fw-semibold">API URL</label>
                        <input type="text" id="waApiUrl" class="form-control"
                               placeholder="https://graph.facebook.com/v18.0/..."
                               value="<?= htmlspecialchars($waConfig['api_url'] ?? '') ?>">
                    </div>
                    <div class="col-md-5">
                        <label class="form-label fw-semibold">API Key / Token <span class="text-danger">*</span></label>
                        <input type="password" id="waApiKey" class="form-control"
                               placeholder="Paste your API key or Bearer token"
                               value="<?= htmlspecialchars($waConfig['api_key'] ?? '') ?>">
                    </div>
                    <div class="col-md-4" id="waPhoneIdWrap">
                        <label class="form-label fw-semibold">Phone Number ID (Meta)</label>
                        <input type="text" id="waPhoneId" class="form-control"
                               placeholder="e.g. 123456789012345"
                               value="<?= htmlspecialchars($waConfig['phone_id'] ?? '') ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">From Number</label>
                        <input type="text" id="waFromNo" class="form-control"
                               placeholder="+8801XXXXXXXXX"
                               value="<?= htmlspecialchars($waConfig['from_number'] ?? '') ?>">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label fw-semibold">Status</label>
                        <div class="form-check form-switch mt-2">
                            <input class="form-check-input" type="checkbox" id="waActive"
                                   <?= ($waConfig['is_active'] ?? 0) ? 'checked' : '' ?>>
                            <label class="form-check-label" for="waActive">Active</label>
                        </div>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label fw-semibold">Test Mode</label>
                        <div class="form-check form-switch mt-2">
                            <input class="form-check-input" type="checkbox" id="waTest"
                                   <?= ($waConfig['test_mode'] ?? 1) ? 'checked' : '' ?>>
                            <label class="form-check-label" for="waTest">
                                <span class="badge bg-warning text-dark">Test</span>
                            </label>
                        </div>
                    </div>
                    <div class="col-12">
                        <div class="alert alert-info py-2 mb-0 small">
                            <i class="fas fa-info-circle me-1"></i>
                            <strong>Test Mode ON:</strong> Messages are logged but NOT actually sent.
                            Turn off Test Mode to go live.
                        </div>
                    </div>
                </div>
                <div class="mt-3 d-flex gap-2">
                    <button class="btn btn-success" onclick="saveWAConfig()">
                        <i class="fas fa-save me-1"></i>Save Configuration
                    </button>
                    <button class="btn btn-outline-success" onclick="testSend()">
                        <i class="fas fa-vial me-1"></i>Send Test Message
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- ── TEMPLATES ──────────────────────────────────────────────── -->
    <div class="tab-pane fade" id="tabTemplates">
        <div class="row g-3">
            <div class="col-md-5">
                <div class="card shadow-sm">
                    <div class="card-header py-2 bg-dark text-white fw-semibold">Edit / Create Template</div>
                    <div class="card-body">
                        <div class="mb-3">
                            <label class="form-label fw-semibold">Template Key</label>
                            <select id="tplKey" class="form-select" onchange="loadTemplate()">
                                <option value="invoice_due">Invoice Due Reminder</option>
                                <option value="payment_receipt">Payment Receipt</option>
                                <option value="interest_notice">Interest Notice</option>
                                <option value="po_confirmation">PO Confirmation</option>
                                <option value="custom">Custom</option>
                            </select>
                        </div>
                        <div class="mb-3" id="customKeyWrap" style="display:none">
                            <label class="form-label small">Custom Template Key</label>
                            <input type="text" id="tplCustomKey" class="form-control form-control-sm"
                                   placeholder="my_custom_key">
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-semibold">Language</label>
                            <select id="tplLang" class="form-select" onchange="loadTemplate()">
                                <option value="en">English</option>
                                <option value="bn">Bengali (বাংলা)</option>
                                <option value="ar">Arabic (العربية)</option>
                            </select>
                        </div>
                        <div class="mb-2">
                            <label class="form-label fw-semibold">Message Body <span class="text-danger">*</span></label>
                            <textarea id="tplBody" class="form-control font-monospace" rows="7"
                                      placeholder="Use {party}, {voucher_no}, {amount}, {due_date}, {company}"></textarea>
                        </div>
                        <div class="d-flex justify-content-between align-items-center">
                            <small class="text-muted">
                                Placeholders: <code>{party}</code> <code>{voucher_no}</code>
                                <code>{amount}</code> <code>{due_date}</code> <code>{company}</code>
                            </small>
                            <button class="btn btn-success btn-sm" onclick="saveTemplate()">
                                <i class="fas fa-save me-1"></i>Save
                            </button>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-7">
                <div class="card shadow-sm">
                    <div class="card-header py-2 bg-light fw-semibold">Saved Templates</div>
                    <table class="table table-sm mb-0">
                        <thead class="table-secondary">
                            <tr><th>Key</th><th>Lang</th><th>Preview</th><th class="text-end">Actions</th></tr>
                        </thead>
                        <tbody>
                        <?php if (empty($templates)): ?>
                        <tr><td colspan="4" class="text-muted text-center py-3">No templates yet.</td></tr>
                        <?php else: ?>
                        <?php foreach ($templates as $t): ?>
                        <tr>
                            <td><code class="small"><?= htmlspecialchars($t['template_key']) ?></code></td>
                            <td><span class="badge bg-secondary"><?= strtoupper($t['lang_code']) ?></span></td>
                            <td class="text-muted small text-truncate" style="max-width:220px">
                                <?= htmlspecialchars(mb_substr($t['body'], 0, 60)) ?>…
                            </td>
                            <td class="text-end pe-2">
                                <button class="btn btn-link btn-sm p-0 text-primary"
                                        onclick="loadTemplateDirect('<?= addslashes($t['template_key']) ?>',
                                            '<?= addslashes($t['lang_code']) ?>',
                                            <?= json_encode($t['body']) ?>)">
                                    <i class="fas fa-edit"></i>
                                </button>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- ── SEND MESSAGE ────────────────────────────────────────────── -->
    <div class="tab-pane fade" id="tabSend">
        <div class="card shadow-sm" style="max-width:600px">
            <div class="card-header py-2 bg-success text-white fw-semibold">
                <i class="fab fa-whatsapp me-1"></i> Send WhatsApp Message
            </div>
            <div class="card-body">
                <div class="mb-3">
                    <label class="form-label fw-semibold">To (Mobile Number) <span class="text-danger">*</span></label>
                    <input type="tel" id="sendTo" class="form-control"
                           placeholder="+8801XXXXXXXXX">
                    <small class="text-muted">Include country code, e.g. +880XXXXXXXXXX</small>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-semibold">Use Template</label>
                    <select id="sendTplKey" class="form-select form-select-sm" onchange="fillFromTemplate()">
                        <option value="">— Custom Message —</option>
                        <?php foreach ($templates as $t): ?>
                        <option value="<?= htmlspecialchars($t['template_key']) ?>"
                                data-body="<?= htmlspecialchars($t['body']) ?>">
                            <?= htmlspecialchars($t['template_key']) ?> (<?= $t['lang_code'] ?>)
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-semibold">Message <span class="text-danger">*</span></label>
                    <textarea id="sendMsg" class="form-control" rows="5"
                              placeholder="Type your message…"></textarea>
                    <div class="d-flex justify-content-end mt-1">
                        <small class="text-muted" id="charCount">0 characters</small>
                    </div>
                </div>
                <button class="btn btn-success w-100" onclick="sendMessage()">
                    <i class="fab fa-whatsapp me-1"></i>Send Message
                </button>
            </div>
        </div>
    </div>

    <!-- ── BULK REMINDERS ──────────────────────────────────────────── -->
    <div class="tab-pane fade" id="tabBulk">
        <div class="card shadow-sm mb-3">
            <div class="card-header d-flex justify-content-between align-items-center py-2">
                <span class="fw-semibold"><i class="fas fa-users me-1"></i>Send Bulk Payment Reminders</span>
                <div class="d-flex gap-2 align-items-center">
                    <select id="bulkTemplate" class="form-select form-select-sm" style="width:200px">
                        <option value="invoice_due">Invoice Due Reminder</option>
                        <option value="payment_receipt">Payment Receipt</option>
                        <option value="interest_notice">Interest Notice</option>
                    </select>
                    <button class="btn btn-success btn-sm" onclick="sendBulk()">
                        <i class="fab fa-whatsapp me-1"></i>Send to Selected
                    </button>
                </div>
            </div>
            <div class="table-responsive">
                <table class="table table-sm table-hover mb-0">
                    <thead class="table-secondary">
                        <tr>
                            <th style="width:40px">
                                <input type="checkbox" id="bulkAllChk"
                                       onchange="document.querySelectorAll('.bulk-chk').forEach(c=>c.checked=this.checked)">
                            </th>
                            <th>Invoice</th><th>Party</th><th>Due Date</th>
                            <th class="text-end">Balance</th><th>Mobile</th>
                            <th class="text-center">WA Status</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (empty($overdueInvoices)): ?>
                    <tr><td colspan="7" class="text-muted text-center py-3">No overdue invoices found.</td></tr>
                    <?php else: ?>
                    <?php foreach ($overdueInvoices as $oi):
                        $mobile = $oi['mobile'] ?? $oi['phone'] ?? '';
                        $hasMobile = strlen(preg_replace('/[^0-9+]/','',$mobile)) >= 8;
                    ?>
                    <tr class="<?= !$hasMobile ? 'table-secondary' : '' ?>">
                        <td>
                            <input type="checkbox" class="bulk-chk"
                                   value="<?= $oi['id'] ?>" <?= !$hasMobile ? 'disabled' : '' ?>>
                        </td>
                        <td><?= htmlspecialchars($oi['voucher_no']) ?></td>
                        <td><?= htmlspecialchars($oi['party_name']) ?></td>
                        <td class="text-danger"><?= date('d M Y', strtotime($oi['due_date'])) ?></td>
                        <td class="text-end fw-semibold"><?= number_format($oi['balance_due'], 2) ?></td>
                        <td>
                            <?php if ($hasMobile): ?>
                            <code class="text-success small"><?= htmlspecialchars($mobile) ?></code>
                            <?php else: ?>
                            <small class="text-danger"><i class="fas fa-exclamation-triangle me-1"></i>No mobile</small>
                            <?php endif; ?>
                        </td>
                        <td class="text-center">
                            <?php
                            $lastLog = Database::fetchOne(
                                'SELECT status,sent_at FROM whatsapp_log
                                 WHERE company_id=? AND ref_type="invoice" AND ref_id=?
                                 ORDER BY sent_at DESC LIMIT 1',
                                [$companyId, $oi['id']]
                            );
                            if ($lastLog):
                            ?>
                            <span class="badge bg-<?= $lastLog['status']==='sent'?'success':($lastLog['status']==='failed'?'danger':'secondary') ?>">
                                <?= $lastLog['status'] ?>
                            </span>
                            <small class="text-muted d-block"><?= date('d M', strtotime($lastLog['sent_at'])) ?></small>
                            <?php else: ?>
                            <span class="text-muted">—</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- ── LOG ─────────────────────────────────────────────────────── -->
    <div class="tab-pane fade" id="tabLog">
        <div class="card shadow-sm">
            <div class="card-header py-2 bg-light fw-semibold">
                <i class="fas fa-history me-1"></i>Message Log (Last 50)
            </div>
            <div class="table-responsive">
                <table class="table table-sm mb-0">
                    <thead class="table-secondary">
                        <tr>
                            <th>Sent At</th><th>To</th><th>Message</th>
                            <th class="text-center">Status</th><th>Ref</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (empty($recentLog)): ?>
                    <tr><td colspan="5" class="text-muted text-center py-3">No messages sent yet.</td></tr>
                    <?php else: ?>
                    <?php foreach ($recentLog as $log): ?>
                    <tr>
                        <td class="text-muted small"><?= date('d M H:i', strtotime($log['sent_at'])) ?></td>
                        <td><code class="small"><?= htmlspecialchars($log['to_number']) ?></code></td>
                        <td class="text-muted small text-truncate" style="max-width:280px">
                            <?= htmlspecialchars(mb_substr($log['message'], 0, 80)) ?>
                        </td>
                        <td class="text-center">
                            <?php
                            $lc = ['sent'=>'success','failed'=>'danger','queued'=>'warning text-dark','delivered'=>'success'];
                            ?>
                            <span class="badge bg-<?= $lc[$log['status']] ?? 'secondary' ?>">
                                <?= ucfirst($log['status']) ?>
                            </span>
                        </td>
                        <td class="text-muted small">
                            <?= $log['ref_type'] ? htmlspecialchars($log['ref_type'].'#'.$log['ref_id']) : '—' ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

</div>

<script>
const WA_URL   = window.location.pathname;
const DEF_TPLS = <?= json_encode($defaultTemplates) ?>;
const SAVED_TPLS = <?= json_encode(array_column($templates, null, 'template_key')) ?>;

function onProviderChange() {
    const prov  = document.getElementById('waProv').value;
    const apiUrl= document.getElementById('waApiUrlWrap');
    const phId  = document.getElementById('waPhoneIdWrap');
    apiUrl.style.display = ['wati','custom'].includes(prov) ? '' : 'none';
    phId.style.display   = prov === 'meta' ? '' : 'none';
}
onProviderChange();

function saveWAConfig() {
    fetch(WA_URL, {method:'POST', body: new URLSearchParams({
        action:      'save_config',
        provider:    document.getElementById('waProv').value,
        api_url:     document.getElementById('waApiUrl').value,
        api_key:     document.getElementById('waApiKey').value,
        phone_id:    document.getElementById('waPhoneId').value,
        from_number: document.getElementById('waFromNo').value,
        is_active:   document.getElementById('waActive').checked  ? 1 : 0,
        test_mode:   document.getElementById('waTest').checked    ? 1 : 0,
    })})
    .then(r=>r.json())
    .then(res=>showToast(res.msg,res.ok?'success':'danger'));
}

function testSend() {
    const to = prompt('Enter test mobile number (with country code):');
    if (!to) return;
    fetch(WA_URL, {method:'POST', body: new URLSearchParams({
        action:  'send',
        to,
        message: 'Test message from AccounTree WhatsApp integration. ✓',
    })})
    .then(r=>r.json())
    .then(res=>showToast(res.msg,res.ok?'success':'danger'));
}

// Templates
function loadTemplate() {
    const key  = document.getElementById('tplKey').value;
    const lang = document.getElementById('tplLang').value;
    document.getElementById('customKeyWrap').style.display = key==='custom' ? '' : 'none';
    const saved = SAVED_TPLS[key];
    if (saved) {
        document.getElementById('tplBody').value = saved.body;
    } else if (DEF_TPLS[key]) {
        document.getElementById('tplBody').value = DEF_TPLS[key];
    } else {
        document.getElementById('tplBody').value = '';
    }
}

function loadTemplateDirect(key, lang, body) {
    document.getElementById('tplKey').value  = key;
    document.getElementById('tplLang').value = lang;
    document.getElementById('tplBody').value = body;
}

function saveTemplate() {
    const keyEl = document.getElementById('tplKey').value;
    const key   = keyEl === 'custom'
        ? document.getElementById('tplCustomKey').value.trim()
        : keyEl;
    const body  = document.getElementById('tplBody').value.trim();
    if (!key || !body) { showToast('Key and message body required.','warning'); return; }
    fetch(WA_URL, {method:'POST', body: new URLSearchParams({
        action:       'save_template',
        template_key: key,
        lang_code:    document.getElementById('tplLang').value,
        body,
    })})
    .then(r=>r.json())
    .then(res=>{showToast(res.msg,res.ok?'success':'danger');if(res.ok)setTimeout(()=>location.reload(),700);});
}

// Send
document.getElementById('sendMsg').addEventListener('input', function() {
    document.getElementById('charCount').textContent = this.value.length + ' characters';
});
function fillFromTemplate() {
    const sel = document.getElementById('sendTplKey');
    const opt = sel.options[sel.selectedIndex];
    if (opt.value && opt.dataset.body) {
        document.getElementById('sendMsg').value = opt.dataset.body;
    }
}
function sendMessage() {
    const to  = document.getElementById('sendTo').value.trim();
    const msg = document.getElementById('sendMsg').value.trim();
    if (!to)  { showToast('Enter mobile number.','warning'); return; }
    if (!msg) { showToast('Enter message.','warning'); return; }
    fetch(WA_URL, {method:'POST', body: new URLSearchParams({action:'send', to, message:msg})})
    .then(r=>r.json())
    .then(res=>showToast(res.msg,res.ok?'success':'danger'));
}

// Bulk
function sendBulk() {
    const ids = [...document.querySelectorAll('.bulk-chk:checked')].map(c=>c.value);
    if (!ids.length) { showToast('Select at least one invoice.','warning'); return; }
    if (!confirm(`Send reminders to ${ids.length} parties?`)) return;
    fetch(WA_URL, {method:'POST', body: new URLSearchParams({
        action:       'send_bulk',
        template_key: document.getElementById('bulkTemplate').value,
        invoice_ids:  JSON.stringify(ids),
    })})
    .then(r=>r.json())
    .then(res=>{showToast(res.msg,res.ok?'success':'danger');if(res.ok)setTimeout(()=>location.reload(),800);});
}
</script>

<?php include '../../templates/footer.php'; ?>
