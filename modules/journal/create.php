<?php
/**
 * modules/journal/create.php
 * Upgraded — With Party (Customer/Supplier) linkage for ALL voucher types (JV, PV, RV, BPV, BRV, CV, OR)
 * Supports Header Party & Per-Line Party Allocation
 */
require_once '../../config/config.php';
require_once '../../core/Database.php';
require_once '../../core/Auth.php';
require_once '../../core/Currency.php';
require_once '../../core/Company.php';
require_once '../accounts/Account.php';
require_once 'JournalEntry.php';

Auth::check();
$companyId   = Auth::companyId();
$voucherType = $_GET['type'] ?? 'JV';
$accounts    = Account::getLedgers($companyId);
$currencies  = Currency::getActive($companyId);

// Handle POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    try {
        $lines = [];
        foreach ($_POST['account_id'] as $i => $accId) {
            $dr = (float)($_POST['dr_amount'][$i] ?? 0);
            $cr = (float)($_POST['cr_amount'][$i] ?? 0);
            if ($dr == 0 && $cr == 0) continue;
            
            $lineParty = !empty($_POST['party_id_line'][$i]) ? (int)$_POST['party_id_line'][$i] : (!empty($_POST['party_id']) ? (int)$_POST['party_id'] : null);

            $lines[] = [
                'account_id'     => (int)$accId,
                'party_id'       => $lineParty,
                'dr_amount'      => $dr,
                'cr_amount'      => $cr,
                'narration'      => $_POST['line_narration'][$i] ?? null,
                'cost_centre_id' => (int)($_POST['cost_centre_id'][$i] ?? 0) ?: null,
            ];
        }

        $jeId = JournalEntry::create([
            'voucher_type'  => $_POST['voucher_type'],
            'entry_date'    => $_POST['entry_date'],
            'reference'     => $_POST['reference']     ?? null,
            'narration'     => $_POST['narration']     ?? null,
            'currency_id'   => $_POST['currency_id']   ?? null,
            'exchange_rate' => $_POST['exchange_rate'] ?? 1,
            'party_id'      => (int)($_POST['party_id'] ?? 0) ?: null,
        ], $lines, $companyId);

        if (!empty($_POST['auto_post'])) {
            JournalEntry::post($jeId, $companyId);
        }

        $vNo = JournalEntry::find($jeId, $companyId)['voucher_no'] ?? '';
        echo json_encode([
            'ok'  => true,
            'id'  => $jeId,
            'msg' => 'Voucher saved: ' . $vNo,
            'redirect' => 'view.php?id=' . $jeId,
        ]);
    } catch (Exception $e) {
        echo json_encode(['ok' => false, 'msg' => $e->getMessage()]);
    }
    exit;
}

// Party labels & config
$partyLabel = match($voucherType) {
    'PV','BPV' => ['label' => 'Paid To (Supplier / Party)', 'type' => "('supplier','both')"],
    'RV','BRV' => ['label' => 'Received From (Customer / Party)', 'type' => "('customer','both')"],
    default    => ['label' => 'Party / Customer / Supplier (Optional)', 'type' => "('customer','supplier','both')"],
};

// Load parties
$parties = Database::fetchAll(
    "SELECT id, name, code, party_type, mobile,
            COALESCE((
                SELECT SUM(balance_due) FROM invoices
                WHERE party_id=p.id AND company_id=p.company_id AND status NOT IN ('paid','cancelled')
            ), 0) AS outstanding_balance
     FROM parties p
     WHERE p.company_id=? AND p.is_active=1 AND p.party_type IN ('customer','supplier','both')
     ORDER BY p.name",
    [$companyId]
);

$costCentres = Database::fetchAll(
    "SELECT id, name FROM cost_centres WHERE company_id=? AND is_active=1 ORDER BY name",
    [$companyId]
);

$voucherLabels = [
    'JV'  => ['label' => 'Journal Voucher',     'icon' => 'fa-book',            'color' => 'primary'],
    'PV'  => ['label' => 'Cash Payment',         'icon' => 'fa-money-bill-wave', 'color' => 'danger'],
    'RV'  => ['label' => 'Cash Receipt',         'icon' => 'fa-hand-holding-usd','color' => 'success'],
    'BPV' => ['label' => 'Bank Payment',         'icon' => 'fa-university',      'color' => 'warning'],
    'BRV' => ['label' => 'Bank Receipt',         'icon' => 'fa-piggy-bank',      'color' => 'info'],
    'CV'  => ['label' => 'Contra Voucher',       'icon' => 'fa-exchange-alt',    'color' => 'secondary'],
    'OR'  => ['label' => 'Opening Entry',        'icon' => 'fa-play-circle',     'color' => 'dark'],
];

$vInfo     = $voucherLabels[$voucherType] ?? $voucherLabels['JV'];
$showParty = true; // Always enable party selection for ALL voucher types
$pageTitle = $vInfo['label'];

include BASE_PATH . 'templates/header.php';
?>

<style>
/* Journal form responsive */
@media (max-width: 767.98px) {
    #linesTable th.hide-sm,
    #linesTable td.hide-sm { display: none !important; }
    #linesTable { font-size: 12px; }
    #linesTable .form-select,
    #linesTable .form-control { font-size: 12px; }
    .voucher-type-btns { display: none; }
    .col-md-2 { margin-bottom: 8px; }
}
</style>

<div class="page-header">
    <h1><i class="fas <?= $vInfo['icon'] ?> me-2 text-<?= $vInfo['color'] ?>"></i><?= $vInfo['label'] ?></h1>
    <div class="d-flex gap-1 flex-wrap">
        <?php foreach ($voucherLabels as $code => $v): ?>
        <a href="create.php?type=<?= $code ?>"
           class="btn btn-sm btn-<?= $code===$voucherType ? $v['color'] : 'outline-'.$v['color'] ?>">
            <?= $code ?>
        </a>
        <?php endforeach; ?>
        <a href="index.php" class="btn btn-sm btn-outline-secondary ms-2">
            <i class="fas fa-list me-1"></i>List
        </a>
    </div>
</div>

<div class="card shadow-sm">
    <div class="card-body">

        <!-- Header Fields -->
        <div class="row g-3 mb-3">

            <!-- Voucher Type -->
            <div class="col-md-2">
                <label class="form-label small fw-semibold">Voucher Type</label>
                <select id="voucher_type" class="form-select form-select-sm"
                        onchange="window.location='create.php?type='+this.value">
                    <?php foreach ($voucherLabels as $code => $v): ?>
                    <option value="<?= $code ?>" <?= $code===$voucherType?'selected':'' ?>><?= $code ?> — <?= $v['label'] ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- Date -->
            <div class="col-md-2">
                <label class="form-label small fw-semibold">Date <span class="text-danger">*</span></label>
                <input type="date" id="entry_date" class="form-control form-control-sm"
                       value="<?= date('Y-m-d') ?>" required>
            </div>

            <!-- Reference / Cheque -->
            <div class="col-md-2">
                <label class="form-label small fw-semibold">
                    <?= in_array($voucherType, ['BPV','BRV']) ? 'Cheque / Ref No.' : 'Reference' ?>
                </label>
                <input type="text" id="reference" class="form-control form-control-sm"
                       placeholder="<?= in_array($voucherType, ['BPV','BRV']) ? 'Cheque no...' : 'Optional' ?>">
            </div>

            <!-- Currency -->
            <div class="col-md-2">
                <label class="form-label small fw-semibold">Currency</label>
                <select id="currency_id" class="form-select form-select-sm">
                    <?php foreach ($currencies as $c): ?>
                    <option value="<?= $c['id'] ?>" <?= $c['is_base']?'selected':'' ?>>
                        <?= $c['code'] ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- Exchange Rate -->
            <div class="col-md-2">
                <label class="form-label small fw-semibold">Exchange Rate</label>
                <input type="number" id="exchange_rate" class="form-control form-control-sm"
                       value="1" step="0.000001">
            </div>

        </div>

        <!-- PARTY FIELD — Main Header Party -->
        <div class="row g-3 mb-3">
            <div class="col-md-5">
                <label class="form-label small fw-semibold text-<?= $vInfo['color'] ?>">
                    <i class="fas fa-user-tag me-1"></i><?= $partyLabel['label'] ?>
                </label>
                <select id="party_id" class="form-select form-select-sm" onchange="onPartyChange()">
                    <option value="">— Select Customer / Supplier (Optional) —</option>
                    <?php foreach ($parties as $p): ?>
                    <option value="<?= $p['id'] ?>"
                            data-name="<?= htmlspecialchars($p['name']) ?>"
                            data-type="<?= $p['party_type'] ?>"
                            data-outstanding="<?= number_format((float)$p['outstanding_balance'], 2) ?>">
                        [<?= strtoupper($p['party_type']) ?>] <?= htmlspecialchars($p['code'] ? $p['code'].' — ' : '') ?><?= htmlspecialchars($p['name']) ?>
                        <?= $p['mobile'] ? '('.$p['mobile'].')' : '' ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <div id="partyInfo" class="d-none mt-1">
                    <div class="card bg-light py-2 px-3">
                        <div class="small text-muted">Outstanding Balance</div>
                        <div class="fw-bold text-danger" id="partyOutstanding">—</div>
                        <div class="small text-muted" id="partyType"></div>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="d-flex gap-2 mt-3">
                    <a href="<?= BASE_URL ?>modules/customers/index.php" target="_blank"
                       class="btn btn-sm btn-outline-success">
                        <i class="fas fa-user-plus me-1"></i>New Customer
                    </a>
                    <a href="<?= BASE_URL ?>modules/suppliers/index.php" target="_blank"
                       class="btn btn-sm btn-outline-warning">
                        <i class="fas fa-truck me-1"></i>New Supplier
                    </a>
                </div>
            </div>
        </div>

        <!-- Narration -->
        <div class="mb-3">
            <label class="form-label small fw-semibold">Narration / Description</label>
            <textarea id="narration" class="form-control form-control-sm" rows="2"
                      placeholder="Enter overall voucher narration..."></textarea>
        </div>

        <!-- Journal Lines -->
        <div class="table-responsive mb-3">
            <table class="table table-bordered table-sm" id="linesTable">
                <thead class="table-dark">
                <tr>
                        <th style="width:30%">Account / Ledger</th>
                        <th class="hide-sm" style="width:22%">Party / Customer / Supplier</th>
                        <th class="hide-sm" style="width:16%">Line Narration</th>
                        <?php if (!empty($costCentres)): ?>
                        <th class="hide-sm" style="width:12%">Cost Centre</th>
                        <?php endif; ?>
                        <th style="width:10%" class="text-end">Debit (Dr)</th>
                        <th style="width:10%" class="text-end">Credit (Cr)</th>
                        <th style="width:4%" class="text-center">Del</th>
                    </tr>
                </thead>
                <tbody id="linesBody">
                    <?php for ($i = 0; $i < 3; $i++): ?>
                    <tr class="line-row">
                        <td>
                            <select name="account_id[]" class="form-select form-select-sm account-select" onchange="onLineAccountChange(this)">
                                <option value="">— Select Account —</option>
                                <?php foreach ($accounts as $a): ?>
                                <option value="<?= $a['id'] ?>"
                                        data-type="<?= $a['type_code'] ?>"
                                        data-normal="<?= $a['normal_balance'] ?>"
                                        data-is-cash="<?= $a['is_cash'] ?? 0 ?>"
                                        data-is-bank="<?= $a['is_bank'] ?? 0 ?>">
                                    <?= htmlspecialchars($a['code'] . ' — ' . $a['name']) ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </td>
                        <td class="hide-sm">
                            <select name="party_id_line[]" class="form-select form-select-sm line-party-select">
                                <option value="">— Party (Optional) —</option>
                                <?php foreach ($parties as $p): ?>
                                <option value="<?= $p['id'] ?>">
                                    [<?= strtoupper($p['party_type']) ?>] <?= htmlspecialchars($p['name']) ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </td>
                        <td class="hide-sm">
                            <input type="text" name="line_narration[]"
                                   class="form-control form-control-sm" placeholder="Line note...">
                        </td>
                        <?php if (!empty($costCentres)): ?>
                        <td class="hide-sm">
                            <select name="cost_centre_id[]" class="form-select form-select-sm">
                                <option value="">—</option>
                                <?php foreach ($costCentres as $cc): ?>
                                <option value="<?= $cc['id'] ?>"><?= htmlspecialchars($cc['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </td>
                        <?php endif; ?>
                        <td>
                            <input type="number" name="dr_amount[]"
                                   class="form-control form-control-sm text-end dr-field"
                                   value="" step="0.01" min="0" oninput="recalc()">
                        </td>
                        <td>
                            <input type="number" name="cr_amount[]"
                                   class="form-control form-control-sm text-end cr-field"
                                   value="" step="0.01" min="0" oninput="recalc()">
                        </td>
                        <td class="text-center">
                            <button type="button" class="btn btn-sm btn-outline-danger"
                                    onclick="removeLine(this)"><i class="fas fa-times"></i></button>
                        </td>
                    </tr>
                    <?php endfor; ?>
                </tbody>
                <tfoot>
                    <tr class="table-secondary fw-bold">
                        <td colspan="<?= !empty($costCentres) ? 4 : 3 ?>" class="text-end">TOTAL</td>
                        <td class="text-end text-success" id="totalDr">0.00</td>
                        <td class="text-end text-danger" id="totalCr">0.00</td>
                        <td></td>
                    </tr>
                    <tr id="unbalancedRow" class="table-warning d-none">
                        <td colspan="<?= !empty($costCentres) ? 7 : 6 ?>" class="text-center text-danger small py-1">
                            <i class="fas fa-exclamation-triangle me-1"></i>
                            Voucher is unbalanced by <strong id="diffAmount">0.00</strong>. Debit and Credit must be equal.
                        </td>
                    </tr>
                </tfoot>
            </table>
        </div>

        <div class="d-flex justify-content-between align-items-center">
            <button type="button" class="btn btn-sm btn-outline-secondary" onclick="addLine()">
                <i class="fas fa-plus me-1"></i>Add Row
            </button>
            <div class="d-flex gap-2">
                <div class="form-check me-2 align-self-center">
                    <input type="checkbox" id="auto_post" class="form-check-input" value="1" checked>
                    <label class="form-check-label small" for="auto_post">Post Immediately</label>
                </div>
                <button type="button" class="btn btn-success btn-sm" onclick="saveVoucher()">
                    <i class="fas fa-save me-1"></i>Save Voucher
                </button>
            </div>
        </div>

    </div>
</div>

<script>
function onPartyChange() {
    const sel = document.getElementById('party_id');
    const opt = sel.options[sel.selectedIndex];
    const info = document.getElementById('partyInfo');
    if (!sel.value) {
        info.classList.add('d-none');
        return;
    }
    document.getElementById('partyOutstanding').textContent = '<?= Currency::symbol($companyId) ?> ' + opt.dataset.outstanding;
    document.getElementById('partyType').textContent = 'Type: ' + opt.dataset.type.toUpperCase();
    info.classList.remove('d-none');
}

function onLineAccountChange(sel) {
    const row = sel.closest('tr');
    const lineParty = row.querySelector('.line-party-select');
    const headerParty = document.getElementById('party_id').value;
    if (headerParty && !lineParty.value) {
        lineParty.value = headerParty;
    }
}

function recalc() {
    let totalDr = 0, totalCr = 0;
    document.querySelectorAll('.dr-field').forEach(el => totalDr += parseFloat(el.value) || 0);
    document.querySelectorAll('.cr-field').forEach(el => totalCr += parseFloat(el.value) || 0);

    document.getElementById('totalDr').textContent = totalDr.toFixed(2);
    document.getElementById('totalCr').textContent = totalCr.toFixed(2);

    const diff = Math.abs(totalDr - totalCr);
    const unbalRow = document.getElementById('unbalancedRow');
    if (diff > 0.01) {
        unbalRow.classList.remove('d-none');
        document.getElementById('diffAmount').textContent = diff.toFixed(2);
    } else {
        unbalRow.classList.add('d-none');
    }
}

function addLine() {
    const tbody = document.getElementById('linesBody');
    const firstRow = tbody.querySelector('.line-row');
    const clone = firstRow.cloneNode(true);

    clone.querySelectorAll('input').forEach(el => el.value = '');
    clone.querySelectorAll('select').forEach(el => el.selectedIndex = 0);
    tbody.appendChild(clone);
}

function removeLine(btn) {
    const rows = document.querySelectorAll('.line-row');
    if (rows.length <= 2) {
        alert('A voucher requires at least 2 lines.');
        return;
    }
    btn.closest('tr').remove();
    recalc();
}

function saveVoucher() {
    const entryDate = document.getElementById('entry_date').value;
    if (!entryDate) { alert('Entry date is required.'); return; }

    const fd = new FormData();
    fd.append('voucher_type',  document.getElementById('voucher_type').value);
    fd.append('entry_date',    entryDate);
    fd.append('reference',     document.getElementById('reference').value);
    fd.append('narration',     document.getElementById('narration').value);
    fd.append('currency_id',   document.getElementById('currency_id').value);
    fd.append('exchange_rate', document.getElementById('exchange_rate').value);
    fd.append('party_id',      document.getElementById('party_id')?.value || '');
    if (document.getElementById('auto_post').checked) {
        fd.append('auto_post', 1);
    }

    let hasLine = false;
    document.querySelectorAll('.line-row').forEach(tr => {
        const accId = tr.querySelector('.account-select').value;
        const lineParty = tr.querySelector('.line-party-select').value;
        const dr    = parseFloat(tr.querySelector('.dr-field').value) || 0;
        const cr    = parseFloat(tr.querySelector('.cr-field').value) || 0;
        if (accId && (dr > 0 || cr > 0)) {
            hasLine = true;
            fd.append('account_id[]',     accId);
            fd.append('party_id_line[]',  lineParty);
            fd.append('dr_amount[]',      dr);
            fd.append('cr_amount[]',      cr);
            fd.append('line_narration[]', tr.querySelector('input[name="line_narration[]"]')?.value || '');
            <?php if (!empty($costCentres)): ?>
            fd.append('cost_centre_id[]', tr.querySelector('select[name="cost_centre_id[]"]')?.value || '');
            <?php endif; ?>
        }
    });

    if (!hasLine) {
        alert('Please enter at least 2 lines with valid amounts.');
        return;
    }

    fetch('create.php?type=' + document.getElementById('voucher_type').value, {
        method: 'POST',
        body: fd
    })
    .then(r => r.json())
    .then(data => {
        if (data.ok) {
            alert(data.msg);
            window.location.href = data.redirect;
        } else {
            alert('Error: ' + data.msg);
        }
    })
    .catch(err => alert('Network error: ' + err.message));
}
</script>

<?php include BASE_PATH . 'templates/footer.php'; ?>