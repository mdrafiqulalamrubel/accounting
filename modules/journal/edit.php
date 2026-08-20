<?php
/**
 * modules/journal/edit.php
 * Edit Draft Journal Entry — with Party (Customer/Supplier) allocation per line & header
 */
require_once '../../config/config.php';
require_once 'JournalEntry.php';

Auth::check();
$companyId = Auth::companyId();
$id        = (int)($_GET['id'] ?? 0);

$entry = Database::fetchOne(
    "SELECT * FROM journal_entries WHERE id=? AND company_id=? AND status='draft'",
    [$id, $companyId]
);
if (!$entry) {
    header('Location: ' . ($id ? "view.php?id=$id" : "index.php") . '&msg=not_editable');
    exit;
}

$lines = Database::fetchAll(
    "SELECT jl.*, a.name AS account_name, a.code AS account_code, p.name AS party_name
     FROM journal_lines jl
     JOIN chart_of_accounts a ON a.id = jl.account_id
     LEFT JOIN parties p ON p.id = jl.party_id
     WHERE jl.journal_entry_id = ?
     ORDER BY jl.line_order ASC",
    [$id]
);

// Handle save
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    try {
        $lineData = json_decode($_POST['lines_json'] ?? '[]', true);
        if (empty($lineData)) throw new Exception('At least one line is required.');

        $totalDr = 0; $totalCr = 0;
        foreach ($lineData as $l) {
            $totalDr += (float)($l['dr'] ?? 0);
            $totalCr += (float)($l['cr'] ?? 0);
        }
        if (abs($totalDr - $totalCr) > 0.01) throw new Exception('Debit and Credit must balance. Dr=' . $totalDr . ' Cr=' . $totalCr);

        Database::beginTransaction();
        try {
            // Update header
            Database::execute(
                "UPDATE journal_entries SET entry_date=?, narration=?, reference=?, party_id=?, total_debit=?, total_credit=?, updated_at=NOW()
                 WHERE id=? AND company_id=?",
                [$_POST['entry_date'], $_POST['narration']??null, $_POST['reference']??null, !empty($_POST['party_id'])?(int)$_POST['party_id']:null, $totalDr, $totalCr, $id, $companyId]
            );
            // Delete old lines
            Database::execute("DELETE FROM journal_lines WHERE journal_entry_id=?", [$id]);
            // Insert new lines
            foreach ($lineData as $i => $l) {
                Database::execute(
                    "INSERT INTO journal_lines (journal_entry_id, account_id, party_id, dr_amount, cr_amount, narration, line_order)
                     VALUES (?,?,?,?,?,?,?)",
                    [$id, (int)$l['account_id'], !empty($l['party_id'])?(int)$l['party_id']:null, (float)($l['dr']??0), (float)($l['cr']??0), $l['narration']??null, $i]
                );
            }
            Database::commit();
            echo json_encode(['ok'=>true,'msg'=>'Journal entry updated.','redirect'=>"view.php?id=$id"]);
        } catch (Throwable $e) { Database::rollBack(); throw $e; }
    } catch (Exception $e) {
        echo json_encode(['ok'=>false,'msg'=>$e->getMessage()]);
    }
    exit;
}

$accounts = Database::fetchAll(
    "SELECT id, code, name, account_type_id FROM chart_of_accounts
     WHERE company_id=? AND is_group=0 AND is_active=1 ORDER BY code, name",
    [$companyId]
);

$parties = Database::fetchAll(
    "SELECT id, name, code, party_type FROM parties WHERE company_id=? AND is_active=1 ORDER BY name",
    [$companyId]
);

$pageTitle = 'Edit Journal Entry: ' . $entry['voucher_no'];
include BASE_PATH . 'templates/header.php';
?>

<style>
/* Journal edit responsive */
@media (max-width: 767.98px) {
    #linesTable th.hide-sm,
    #linesTable td.hide-sm { display: none !important; }
    #linesTable { font-size: 12px; }
    #linesTable .form-select,
    #linesTable .form-control { font-size: 12px; }
}
</style>

<div class="page-header">
    <h1><i class="fas fa-edit me-2 text-warning"></i>Edit: <?= htmlspecialchars($entry['voucher_no']) ?></h1>
    <div class="d-flex gap-2">
        <a href="view.php?id=<?= $id ?>" class="btn btn-outline-secondary btn-sm"><i class="fas fa-arrow-left me-1"></i>Back to View</a>
        <span class="badge bg-warning text-dark align-self-center">DRAFT</span>
    </div>
</div>

<div class="card shadow-sm">
    <div class="card-header bg-white fw-bold">Voucher Details</div>
    <div class="card-body">
        <div class="row g-3 mb-3">
            <div class="col-md-2">
                <label class="form-label small fw-semibold">Voucher No</label>
                <input type="text" class="form-control form-control-sm" value="<?= htmlspecialchars($entry['voucher_no']) ?>" readonly>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold">Date <span class="text-danger">*</span></label>
                <input type="date" id="entryDate" class="form-control form-control-sm" value="<?= $entry['entry_date'] ?>">
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold">Type</label>
                <input type="text" class="form-control form-control-sm" value="<?= $entry['voucher_type'] ?>" readonly>
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold">Header Party (Customer / Supplier)</label>
                <select id="partyId" class="form-select form-select-sm">
                    <option value="">— Select Party —</option>
                    <?php foreach ($parties as $p): ?>
                    <option value="<?= $p['id'] ?>" <?= $p['id']==$entry['party_id']?'selected':'' ?>>
                        [<?= strtoupper($p['party_type']) ?>] <?= htmlspecialchars($p['name']) ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold">Reference</label>
                <input type="text" id="reference" class="form-control form-control-sm" value="<?= htmlspecialchars($entry['reference'] ?? '') ?>">
            </div>
        </div>

        <div class="mb-3">
            <label class="form-label small fw-semibold">Narration</label>
            <input type="text" id="narration" class="form-control form-control-sm" value="<?= htmlspecialchars($entry['narration'] ?? '') ?>">
        </div>

        <!-- Lines Table -->
        <div class="table-responsive mb-3">
            <table class="table table-sm" id="linesTable">
                <thead class="table-dark">
                    <tr>
                        <th style="width:30%">Account</th>
                        <th class="hide-sm" style="width:25%">Party (Customer / Supplier)</th>
                        <th class="hide-sm" style="width:20%">Line Narration</th>
                        <th style="width:10%" class="text-end">Debit (Dr)</th>
                        <th style="width:10%" class="text-end">Credit (Cr)</th>
                        <th style="width:5%"></th>
                    </tr>
                </thead>
                <tbody id="linesBody">
                    <?php foreach ($lines as $line): ?>
                    <tr class="line-row">
                        <td>
                            <select class="form-select form-select-sm acc-sel">
                                <option value="">— Select Account —</option>
                                <?php foreach ($accounts as $acc): ?>
                                <option value="<?= $acc['id'] ?>" <?= $acc['id']==$line['account_id']?'selected':'' ?>>
                                    <?= htmlspecialchars(($acc['code']?$acc['code'].' — ':'').$acc['name']) ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </td>
                        <td class="hide-sm">
                            <select class="form-select form-select-sm party-sel">
                                <option value="">— Party (Optional) —</option>
                                <?php foreach ($parties as $p): ?>
                                <option value="<?= $p['id'] ?>" <?= $p['id']==$line['party_id']?'selected':'' ?>>
                                    [<?= strtoupper($p['party_type']) ?>] <?= htmlspecialchars($p['name']) ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </td>
                        <td class="hide-sm"><input type="text" class="form-control form-control-sm line-narr" value="<?= htmlspecialchars($line['narration']??'') ?>"></td>
                        <td><input type="number" class="form-control form-control-sm text-end dr-amt" step="0.01" min="0" value="<?= (float)$line['dr_amount'] ?>" oninput="updateTotals()"></td>
                        <td><input type="number" class="form-control form-control-sm text-end cr-amt" step="0.01" min="0" value="<?= (float)$line['cr_amount'] ?>" oninput="updateTotals()"></td>
                        <td class="text-center"><button class="btn btn-xs btn-outline-danger" onclick="removeLine(this)"><i class="fas fa-trash"></i></button></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot>
                    <tr class="table-light fw-bold">
                        <td colspan="3" class="text-end">Totals:</td>
                        <td class="text-end text-success" id="totalDr">0.00</td>
                        <td class="text-end text-danger" id="totalCr">0.00</td>
                        <td></td>
                    </tr>
                    <tr id="diffRow" style="display:none">
                        <td colspan="3" class="text-end text-danger small">Difference:</td>
                        <td colspan="2" class="text-end text-danger fw-bold" id="diffAmt"></td>
                        <td></td>
                    </tr>
                </tfoot>
            </table>
        </div>

        <div class="d-flex gap-2">
            <button class="btn btn-outline-secondary btn-sm" onclick="addLine()">
                <i class="fas fa-plus me-1"></i>Add Line
            </button>
            <button class="btn btn-warning btn-sm ms-auto" onclick="saveEntry()">
                <i class="fas fa-save me-1"></i>Save Changes
            </button>
        </div>
    </div>
</div>

<script>
function updateTotals() {
    let dr=0, cr=0;
    document.querySelectorAll('#linesBody .line-row').forEach(row => {
        dr += parseFloat(row.querySelector('.dr-amt').value)||0;
        cr += parseFloat(row.querySelector('.cr-amt').value)||0;
    });
    document.getElementById('totalDr').textContent = dr.toFixed(2);
    document.getElementById('totalCr').textContent = cr.toFixed(2);
    const diff = Math.abs(dr-cr);
    document.getElementById('diffRow').style.display = diff > 0.005 ? '' : 'none';
    document.getElementById('diffAmt').textContent = diff.toFixed(2);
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
    const rows = document.querySelectorAll('#linesBody .line-row');
    if (rows.length > 2) { btn.closest('tr').remove(); updateTotals(); }
}

function saveEntry() {
    const lines = [];
    let valid = true;
    document.querySelectorAll('#linesBody .line-row').forEach(row => {
        const accId = row.querySelector('.acc-sel').value;
        if (!accId) return;
        lines.push({
            account_id: accId,
            party_id:   row.querySelector('.party-sel').value || null,
            narration:  row.querySelector('.line-narr').value,
            dr:         parseFloat(row.querySelector('.dr-amt').value)||0,
            cr:         parseFloat(row.querySelector('.cr-amt').value)||0,
        });
    });
    if (!lines.length) { alert('At least two lines are required.'); return; }

    const fd = new FormData();
    fd.append('entry_date', document.getElementById('entryDate').value);
    fd.append('party_id',   document.getElementById('partyId').value);
    fd.append('narration',  document.getElementById('narration').value);
    fd.append('reference',  document.getElementById('reference').value);
    fd.append('lines_json', JSON.stringify(lines));

    fetch('', {method:'POST', body:fd})
        .then(r=>r.json()).then(d=>{
            if (d.ok) { alert(d.msg); window.location.href = d.redirect; }
            else alert('Error: ' + d.msg);
        });
}

updateTotals();
</script>

<?php include BASE_PATH . 'templates/footer.php'; ?>
