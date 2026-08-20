<?php
/**
 * modules/settings/language.php  —  Language & Localisation Settings
 */
require_once '../../config/config.php';
require_once '../../core/Lang.php';
Auth::check();
$companyId = Auth::companyId();
$pageTitle = 'Language Settings';
Lang::load();

// ── AJAX ──────────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'switch_lang') {
            $code = trim($_POST['code'] ?? 'en');
            // Validate code exists
            $lang = Database::fetchOne('SELECT * FROM languages WHERE code=? AND is_active=1', [$code]);
            if (!$lang) throw new Exception('Language not available.');
            Lang::saveForUser(Auth::id(), $code);
            echo json_encode(['ok' => true, 'msg' => 'Language switched to ' . $lang['name'] . '.', 'reload' => true]);

        } elseif ($action === 'save_lang') {
            // Admin: add/edit a language record
            $id   = (int)($_POST['id'] ?? 0);
            $code = trim($_POST['code'] ?? '');
            $name = trim($_POST['name'] ?? '');
            if (!$code || !$name) throw new Exception('Code and name are required.');
            if ($id) {
                Database::execute(
                    'UPDATE languages SET name=?,native_name=?,rtl=?,is_active=? WHERE id=?',
                    [$name, $_POST['native_name']??$name, (int)($_POST['rtl']??0), (int)($_POST['is_active']??1), $id]
                );
            } else {
                $dup = Database::fetchOne('SELECT id FROM languages WHERE code=?', [$code]);
                if ($dup) throw new Exception('Language code already exists.');
                Database::execute(
                    'INSERT INTO languages (code,name,native_name,rtl,is_active) VALUES (?,?,?,?,?)',
                    [$code, $name, $_POST['native_name']??$name, (int)($_POST['rtl']??0), (int)($_POST['is_active']??1)]
                );
            }
            echo json_encode(['ok' => true, 'msg' => 'Language saved.']);

        } elseif ($action === 'save_company_lang') {
            // Set default language for this company
            $code = trim($_POST['code'] ?? 'en');
            Database::execute(
                'UPDATE companies SET default_lang=? WHERE id=?', [$code, $companyId]
            );
            echo json_encode(['ok' => true, 'msg' => 'Company default language updated.']);

        } else {
            echo json_encode(['ok' => false, 'msg' => 'Unknown action.']);
        }
    } catch (Exception $e) {
        echo json_encode(['ok' => false, 'msg' => $e->getMessage()]);
    }
    exit;
}

$languages    = Database::fetchAll('SELECT * FROM languages ORDER BY is_active DESC, name');
$currentLang  = Lang::current();
$company      = Database::fetchOne('SELECT default_lang FROM companies WHERE id=?', [$companyId]);
$companyLang  = $company['default_lang'] ?? 'en';

// Available lang files on disk
$diskLangs = [];
$langDir   = ROOT_PATH . '/lang/';
if (is_dir($langDir)) {
    foreach (scandir($langDir) as $d) {
        if ($d !== '.' && $d !== '..' && is_dir($langDir.$d)) {
            $diskLangs[] = $d;
        }
    }
}

include '../../templates/header.php';
?>

<div class="page-header">
    <h1><i class="fas fa-language me-2 text-primary"></i>Language &amp; Localisation</h1>
    <button class="btn btn-primary btn-sm" onclick="openLangModal()">
        <i class="fas fa-plus me-1"></i>Add Language
    </button>
</div>

<div class="row g-3">

    <!-- My Language Preference -->
    <div class="col-md-4">
        <div class="card shadow-sm mb-3">
            <div class="card-header py-2 bg-primary text-white fw-semibold">
                <i class="fas fa-user me-1"></i> My Language Preference
            </div>
            <div class="card-body">
                <p class="text-muted small">
                    This sets the UI language for <strong>your account only</strong>.
                    Other users are not affected.
                </p>
                <div class="d-grid gap-2">
                    <?php foreach ($languages as $l): ?>
                    <?php if (!$l['is_active']) continue; ?>
                    <button class="btn btn-<?= $l['code'] === $currentLang ? 'primary' : 'outline-secondary' ?> text-start d-flex justify-content-between align-items-center"
                            onclick="switchLang('<?= htmlspecialchars($l['code']) ?>')">
                        <span>
                            <?php
                            $flags = ['en'=>'🇬🇧','bn'=>'🇧🇩','ar'=>'🇸🇦','hi'=>'🇮🇳','ur'=>'🇵🇰','fr'=>'🇫🇷','de'=>'🇩🇪'];
                            echo ($flags[$l['code']] ?? '🌐') . ' ';
                            ?>
                            <?= htmlspecialchars($l['name']) ?>
                            <?php if (!empty($l['native_name']) && $l['native_name'] !== $l['name']): ?>
                            <small class="text-muted ms-1">(<?= htmlspecialchars($l['native_name']) ?>)</small>
                            <?php endif; ?>
                        </span>
                        <?php if ($l['code'] === $currentLang): ?>
                        <span class="badge bg-white text-primary">Active</span>
                        <?php endif; ?>
                        <?php if ($l['rtl']): ?>
                        <span class="badge bg-info text-dark ms-1">RTL</span>
                        <?php endif; ?>
                    </button>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <!-- Company Default -->
        <div class="card shadow-sm">
            <div class="card-header py-2 bg-light fw-semibold">
                <i class="fas fa-building me-1"></i> Company Default Language
            </div>
            <div class="card-body">
                <p class="text-muted small">Sets the default language for new users in this company.</p>
                <div class="d-flex gap-2">
                    <select id="companyLangSel" class="form-select">
                        <?php foreach ($languages as $l): ?>
                        <?php if (!$l['is_active']) continue; ?>
                        <option value="<?= $l['code'] ?>" <?= $companyLang === $l['code'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($l['name']) ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                    <button class="btn btn-primary" onclick="saveCompanyLang()">
                        <i class="fas fa-save"></i>
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Language Management -->
    <div class="col-md-8">
        <div class="card shadow-sm mb-3">
            <div class="card-header py-2 bg-light fw-semibold">
                <i class="fas fa-globe me-1"></i> Installed Languages
            </div>
            <div class="table-responsive">
                <table class="table table-hover table-sm mb-0">
                    <thead class="table-dark">
                        <tr>
                            <th>Code</th>
                            <th>Language</th>
                            <th>Native Name</th>
                            <th class="text-center">RTL</th>
                            <th class="text-center">Files on Disk</th>
                            <th class="text-center">Status</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (empty($languages)): ?>
                    <tr><td colspan="7" class="text-muted text-center py-4">No languages defined.</td></tr>
                    <?php else: ?>
                    <?php foreach ($languages as $l): ?>
                    <tr class="<?= !$l['is_active'] ? 'table-secondary text-muted' : '' ?>">
                        <td>
                            <span class="badge bg-secondary font-monospace"><?= htmlspecialchars($l['code']) ?></span>
                        </td>
                        <td class="fw-semibold"><?= htmlspecialchars($l['name']) ?></td>
                        <td class="text-muted"><?= htmlspecialchars($l['native_name'] ?? $l['name']) ?></td>
                        <td class="text-center">
                            <?php if ($l['rtl']): ?>
                            <i class="fas fa-check-circle text-info" title="Right-to-Left"></i>
                            <?php else: ?>
                            <span class="text-muted">—</span>
                            <?php endif; ?>
                        </td>
                        <td class="text-center">
                            <?php if (in_array($l['code'], $diskLangs)): ?>
                            <span class="badge bg-success">
                                <i class="fas fa-check me-1"></i>Available
                            </span>
                            <?php else: ?>
                            <span class="badge bg-warning text-dark">
                                <i class="fas fa-exclamation me-1"></i>Missing
                            </span>
                            <?php endif; ?>
                        </td>
                        <td class="text-center">
                            <span class="badge bg-<?= $l['is_active'] ? 'success' : 'secondary' ?>">
                                <?= $l['is_active'] ? 'Active' : 'Inactive' ?>
                            </span>
                        </td>
                        <td class="text-end pe-2">
                            <button class="btn btn-link btn-sm p-0 me-1 text-primary"
                                    onclick='editLang(<?= json_encode($l) ?>)' title="Edit">
                                <i class="fas fa-edit"></i>
                            </button>
                            <?php if ($l['code'] !== $currentLang): ?>
                            <button class="btn btn-link btn-sm p-0 text-success"
                                    onclick="switchLang('<?= htmlspecialchars($l['code']) ?>')"
                                    title="Switch to this language">
                                <i class="fas fa-exchange-alt"></i>
                            </button>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Translation status -->
        <div class="card shadow-sm border-0 bg-light">
            <div class="card-body py-2">
                <h6 class="fw-semibold mb-2"><i class="fas fa-info-circle text-info me-1"></i>Adding New Languages</h6>
                <ol class="small text-muted mb-0 ps-3">
                    <li>Add the language record here (code, name, RTL flag)</li>
                    <li>Create <code>lang/<strong>code</strong>/strings.php</code> on your server</li>
                    <li>Copy <code>lang/en/strings.php</code> as a starting template</li>
                    <li>Translate the values (keep the keys in English)</li>
                    <li>Activate the language and test by switching your UI language</li>
                </ol>
            </div>
        </div>
    </div>

</div>

<!-- Language Modal -->
<div class="modal fade" id="langModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title" id="langModalTitle">
                    <i class="fas fa-language me-2"></i>Add Language
                </h5>
                <button class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="lId">
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">Language Code <span class="text-danger">*</span></label>
                        <input type="text" id="lCode" class="form-control font-monospace"
                               placeholder="e.g. fr" maxlength="10">
                        <small class="text-muted">ISO 639-1 code (en, bn, ar, fr…)</small>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">Name (English) <span class="text-danger">*</span></label>
                        <input type="text" id="lName" class="form-control" placeholder="e.g. French">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">Native Name</label>
                        <input type="text" id="lNative" class="form-control" placeholder="e.g. Français">
                    </div>
                    <div class="col-md-6">
                        <div class="form-check form-switch mt-3">
                            <input class="form-check-input" type="checkbox" id="lRTL">
                            <label class="form-check-label fw-semibold" for="lRTL">
                                Right-to-Left (RTL) language
                            </label>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Status</label>
                        <select id="lActive" class="form-select">
                            <option value="1">Active</option>
                            <option value="0">Inactive</option>
                        </select>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button class="btn btn-primary" onclick="saveLang()">
                    <i class="fas fa-save me-1"></i>Save Language
                </button>
            </div>
        </div>
    </div>
</div>

<script>
const LANG_URL = window.location.pathname;
let langModal;
document.addEventListener('DOMContentLoaded', () => {
    langModal = new bootstrap.Modal(document.getElementById('langModal'));
});

function switchLang(code) {
    fetch(LANG_URL, {method:'POST', body: new URLSearchParams({action:'switch_lang', code})})
    .then(r=>r.json())
    .then(res => {
        showToast(res.msg, res.ok ? 'success' : 'danger');
        if (res.ok && res.reload) setTimeout(() => location.reload(), 500);
    });
}

function saveCompanyLang() {
    const code = document.getElementById('companyLangSel').value;
    fetch(LANG_URL, {method:'POST', body: new URLSearchParams({action:'save_company_lang', code})})
    .then(r=>r.json())
    .then(res => showToast(res.msg, res.ok ? 'success' : 'danger'));
}

function openLangModal() {
    document.getElementById('lId').value     = '';
    document.getElementById('lCode').value   = '';
    document.getElementById('lName').value   = '';
    document.getElementById('lNative').value = '';
    document.getElementById('lRTL').checked  = false;
    document.getElementById('lActive').value = '1';
    document.getElementById('langModalTitle').innerHTML =
        '<i class="fas fa-language me-2"></i>Add Language';
    langModal.show();
}

function editLang(l) {
    document.getElementById('lId').value     = l.id;
    document.getElementById('lCode').value   = l.code;
    document.getElementById('lName').value   = l.name;
    document.getElementById('lNative').value = l.native_name || l.name;
    document.getElementById('lRTL').checked  = l.rtl == 1;
    document.getElementById('lActive').value = l.is_active;
    document.getElementById('langModalTitle').innerHTML =
        '<i class="fas fa-edit me-2"></i>Edit: ' + l.name;
    langModal.show();
}

function saveLang() {
    const code = document.getElementById('lCode').value.trim();
    const name = document.getElementById('lName').value.trim();
    if (!code || !name) { showToast('Code and name are required.','warning'); return; }
    fetch(LANG_URL, {method:'POST', body: new URLSearchParams({
        action:      'save_lang',
        id:          document.getElementById('lId').value,
        code, name,
        native_name: document.getElementById('lNative').value,
        rtl:         document.getElementById('lRTL').checked ? 1 : 0,
        is_active:   document.getElementById('lActive').value,
    })})
    .then(r=>r.json())
    .then(res => {
        showToast(res.msg, res.ok ? 'success' : 'danger');
        if (res.ok) { langModal.hide(); setTimeout(()=>location.reload(), 700); }
    });
}
</script>

<?php include '../../templates/footer.php'; ?>
