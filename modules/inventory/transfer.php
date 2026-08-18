<?php
/**
 * modules/inventory/transfer.php — Stock Transfer (Multi-Location)
 */
require_once '../../config/config.php';
require_once 'Inventory.php';

Auth::check();
$companyId = Auth::companyId();
$pageTitle = 'Stock Transfers';

// AJAX
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    $action = $_POST['action'] ?? '';

    if ($action === 'create') {
        try {
            $lines = json_decode($_POST['lines_json'] ?? '[]', true);
            $id    = Inventory::createTransfer($_POST, $lines, $companyId);
            echo json_encode(['ok' => true, 'id' => $id,
                              'msg' => 'Transfer created.',
                              'redirect' => 'transfer.php?view=' . $id]);
        } catch (Exception $e) {
            echo json_encode(['ok' => false, 'msg' => $e->getMessage()]);
        }
        exit;
    }
    if ($action === 'confirm') {
        try {
            Inventory::confirmTransfer((int)$_POST['id'], $companyId);
            echo json_encode(['ok' => true, 'msg' => 'Transfer confirmed. Stock moved.']);
        } catch (Exception $e) {
            echo json_encode(['ok' => false, 'msg' => $e->getMessage()]);
        }
        exit;
    }
    if ($action === 'cancel') {
        Database::execute(
            'UPDATE stock_transfers SET status="cancelled" WHERE id=? AND company_id=? AND status="draft"',
            [(int)$_POST['id'], $companyId]
        );
        echo json_encode(['ok' => true, 'msg' => 'Cancelled.']);
        exit;
    }
    if ($action === 'get_item_stock') {
        // Return stock per warehouse for an item (for barcode/item picker)
        $stocks = Database::fetchAll(
            'SELECT sb.warehouse_id, sb.qty, sb.avg_cost, w.name AS warehouse_name
             FROM stock_balance sb
             JOIN warehouses w ON w.id = sb.warehouse_id
             WHERE sb.item_id=? AND sb.company_id=? AND sb.qty > 0',
            [(int)$_POST['item_id'], $companyId]
        );
        echo json_encode(['ok' => true, 'stocks' => $stocks]);
        exit;
    }
    echo json_encode(['ok' => false, 'msg' => 'Unknown action.']); exit;
}

// VIEW MODE
if (!empty($_GET['view'])) {
    $id = (int)$_GET['view'];
    $transfer = Database::fetchOne(
        'SELECT st.*,
                fw.name AS from_wh_name,
                tw.name AS to_wh_name
         FROM stock_transfers st
         JOIN warehouses fw ON fw.id = st.from_warehouse_id
         JOIN warehouses tw ON tw.id = st.to_warehouse_id
         WHERE st.id=? AND st.company_id=?',
        [$id, $companyId]
    );
    if (!$transfer) { header('Location: transfer.php'); exit; }

    $lines = Database::fetchAll(
        'SELECT sti.*,
                i.code AS item_code, i.name AS item_name,
                u.symbol AS unit_symbol,
                ib.batch_number
         FROM stock_transfer_items sti
         JOIN items i ON i.id = sti.item_id
         LEFT JOIN units u ON u.id = sti.unit_id
         LEFT JOIN item_batches ib ON ib.id = sti.batch_id
         WHERE sti.transfer_id=?
         ORDER BY sti.line_order',
        [$id]
    );

    $statusColors = ['draft'=>'secondary','confirmed'=>'success','cancelled'=>'danger'];
    include '../../templates/header.php';
    ?>
    <div class="d-flex justify-content-between align-items-center mb-3 no-print">
        <div class="d-flex gap-2 align-items-center">
            <a href="transfer.php" class="btn btn-outline-secondary btn-sm">
                <i class="fas fa-arrow-left"></i> Back
            </a>
            <h5 class="mb-0"><?= htmlspecialchars($transfer['voucher_no']) ?></h5>
            <span class="badge bg-<?= $statusColors[$transfer['status']] ?>">
                <?= ucfirst($transfer['status']) ?>
            </span>
        </div>
        <div class="d-flex gap-2">
            <?php if ($transfer['status'] === 'draft'): ?>
            <button class="btn btn-success btn-sm"
                    onclick="confirmAction('transfer.php',{action:'confirm',id:<?= $id ?>},
                    'Confirm transfer and move stock?',()=>location.reload())">
                <i class="fas fa-check"></i> Confirm Transfer
            </button>
            <button class="btn btn-danger btn-sm"
                    onclick="confirmAction('transfer.php',{action:'cancel',id:<?= $id ?>},
                    'Cancel this transfer?',()=>location.reload())">
                <i class="fas fa-ban"></i> Cancel
            </button>
            <?php endif; ?>
            <button class="btn btn-outline-primary btn-sm" onclick="window.print()">
                <i class="fas fa-print"></i> Print
            </button>
        </div>
    </div>

    <div class="card">
        <div class="card-body p-4">
            <!-- Header -->
            <div class="row mb-3 pb-3 border-bottom">
                <div class="col-6">
                    <h5>Stock Transfer</h5>
                    <div class="text-muted small">
                        Voucher: <strong><?= htmlspecialchars($transfer['voucher_no']) ?></strong><br>
                        Date: <strong><?= date('d M Y', strtotime($transfer['transfer_date'])) ?></strong>
                    </div>
                </div>
                <div class="col-6 text-end">
                    <div class="row g-2">
                        <div class="col-6">
                            <div class="card border-danger h-100">
                                <div class="card-body py-2">
                                    <div class="text-muted small">FROM</div>
                                    <div class="fw-bold text-danger"><?= htmlspecialchars($transfer['from_wh_name']) ?></div>
                                </div>
                            </div>
                        </div>
                        <div class="col-6">
                            <div class="card border-success h-100">
                                <div class="card-body py-2">
                                    <div class="text-muted small">TO</div>
                                    <div class="fw-bold text-success"><?= htmlspecialchars($transfer['to_wh_name']) ?></div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <table class="stmt-table mb-3">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Item</th>
                        <th>Batch</th>
                        <th style="width:90px" class="text-end">Qty</th>
                        <th style="width:90px">Unit</th>
                        <th style="width:100px" class="text-end">Rate</th>
                        <th style="width:110px" class="text-end">Value</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($lines as $i => $l): ?>
                <tr>
                    <td><?= $i+1 ?></td>
                    <td>
                        <div class="fw-medium"><?= htmlspecialchars($l['item_name']) ?></div>
                        <small class="text-muted"><?= htmlspecialchars($l['item_code']) ?></small>
                    </td>
                    <td><?= $l['batch_number'] ? '<code>'.htmlspecialchars($l['batch_number']).'</code>' : '—' ?></td>
                    <td class="text-end fw-medium"><?= rtrim(rtrim(number_format($l['qty'],4),'0'),'.') ?></td>
                    <td><?= htmlspecialchars($l['unit_symbol'] ?? '—') ?></td>
                    <td class="text-end"><?= Currency::format($l['rate'], $companyId) ?></td>
                    <td class="text-end"><?= Currency::format($l['qty'] * $l['rate'], $companyId) ?></td>
                </tr>
                <?php endforeach; ?>
                </tbody>
                <tfoot>
                    <tr class="fw-bold">
                        <td colspan="6" class="text-end">Total Value</td>
                        <td class="text-end"><?= Currency::format(array_sum(array_map(fn($l) => $l['qty']*$l['rate'], $lines)), $companyId) ?></td>
                    </tr>
                </tfoot>
            </table>

            <?php if ($transfer['narration']): ?>
            <div class="text-muted small">Notes: <?= nl2br(htmlspecialchars($transfer['narration'])) ?></div>
            <?php endif; ?>

            <div class="row mt-5 print-only">
                <div class="col-4 text-center"><div class="border-top pt-2 small">Prepared By</div></div>
                <div class="col-4 text-center"><div class="border-top pt-2 small">Warehouse Manager</div></div>
                <div class="col-4 text-center"><div class="border-top pt-2 small">Authorized By</div></div>
            </div>
        </div>
    </div>
    <style>
    @media print {
        .no-print{display:none!important} .card{border:none;box-shadow:none}
        body{font-size:11px}
    }
    </style>
    <?php include '../../templates/footer.php'; ?>
    <?php exit;
}

// LIST MODE
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 25;
$offset  = ($page - 1) * $perPage;

$transfers = Database::fetchAll(
    'SELECT st.*,
            fw.name AS from_wh_name,
            tw.name AS to_wh_name
     FROM stock_transfers st
     JOIN warehouses fw ON fw.id = st.from_warehouse_id
     JOIN warehouses tw ON tw.id = st.to_warehouse_id
     WHERE st.company_id=?
     ORDER BY st.transfer_date DESC, st.id DESC
     LIMIT '.$perPage.' OFFSET '.$offset,
    [$companyId]
);

$items      = Database::fetchAll(
    'SELECT i.id,i.code,i.name,u.symbol AS unit_symbol,u.id AS unit_id, i.is_batch_tracked
     FROM items i LEFT JOIN units u ON u.id=i.unit_id
     WHERE i.company_id=? AND i.is_active=1 ORDER BY i.name',
    [$companyId]
);
$warehouses = Database::fetchAll('SELECT id,name,code FROM warehouses WHERE company_id=? AND is_active=1 ORDER BY name', [$companyId]);

include '../../templates/header.php';
?>

<div class="page-header">
    <h1><i class="fas fa-exchange-alt me-2 text-primary"></i>Stock Transfers</h1>
    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#transferModal">
        <i class="fas fa-plus"></i> New Transfer
    </button>
</div>

<div class="card">
    <div class="card-body p-0">
        <table class="stmt-table">
            <thead>
                <tr>
                    <th style="width:120px">Voucher</th>
                    <th style="width:100px">Date</th>
                    <th>From</th>
                    <th>To</th>
                    <th style="width:100px" class="text-center">Status</th>
                    <th style="width:100px" class="text-center">Actions</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($transfers)): ?>
            <tr><td colspan="6" class="text-center py-4 text-muted">No transfers found.</td></tr>
            <?php else: ?>
            <?php foreach ($transfers as $t):
                $sc = ['draft'=>'secondary','confirmed'=>'success','cancelled'=>'danger'];
            ?>
            <tr>
                <td><a href="transfer.php?view=<?= $t['id'] ?>" class="fw-medium text-decoration-none"><?= htmlspecialchars($t['voucher_no']) ?></a></td>
                <td><?= date('d M Y', strtotime($t['transfer_date'])) ?></td>
                <td><span class="text-danger"><?= htmlspecialchars($t['from_wh_name']) ?></span></td>
                <td><span class="text-success"><?= htmlspecialchars($t['to_wh_name']) ?></span></td>
                <td class="text-center"><span class="badge bg-<?= $sc[$t['status']] ?>"><?= ucfirst($t['status']) ?></span></td>
                <td class="text-center">
                    <div class="btn-group btn-group-sm">
                        <a href="transfer.php?view=<?= $t['id'] ?>" class="btn btn-outline-primary btn-xs"><i class="fas fa-eye"></i></a>
                        <?php if ($t['status'] === 'draft'): ?>
                        <button class="btn btn-outline-success btn-xs"
                                onclick="confirmAction('transfer.php',{action:'confirm',id:<?= $t['id'] ?>},'Confirm transfer?',()=>location.reload())">
                            <i class="fas fa-check"></i>
                        </button>
                        <?php endif; ?>
                    </div>
                </td>
            </tr>
            <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Transfer Create Modal -->
<div class="modal fade" id="transferModal" tabindex="-1">
    <div class="modal-dialog modal-xl">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="fas fa-exchange-alt me-2"></i>New Stock Transfer</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3 mb-3">
                    <div class="col-md-2">
                        <label class="form-label small">Date *</label>
                        <input type="date" id="stDate" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small">From Warehouse *</label>
                        <select id="stFrom" class="form-select form-select-sm" required>
                            <option value="">— Select Source —</option>
                            <?php foreach ($warehouses as $w): ?>
                            <option value="<?= $w['id'] ?>"><?= htmlspecialchars($w['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small">To Warehouse *</label>
                        <select id="stTo" class="form-select form-select-sm" required>
                            <option value="">— Select Destination —</option>
                            <?php foreach ($warehouses as $w): ?>
                            <option value="<?= $w['id'] ?>"><?= htmlspecialchars($w['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small">Narration</label>
                        <input type="text" id="stNarration" class="form-control form-control-sm">
                    </div>
                </div>

                <div class="d-flex justify-content-between mb-2">
                    <strong>Items to Transfer</strong>
                    <button type="button" class="btn btn-sm btn-outline-primary" onclick="stAddLine()">
                        <i class="fas fa-plus"></i> Add Item
                    </button>
                </div>

                <table class="table table-sm table-bordered" id="stTable">
                    <thead class="table-dark">
                        <tr>
                            <th style="width:35%">Item</th>
                            <th style="width:15%">Batch</th>
                            <th style="width:12%">Qty</th>
                            <th style="width:12%">Unit</th>
                            <th style="width:14%">Available</th>
                            <th style="width:8%"></th>
                        </tr>
                    </thead>
                    <tbody id="stBody"></tbody>
                </table>
            </div>
            <div class="modal-footer">
                <button class="btn btn-primary btn-sm" onclick="stSubmit()">
                    <i class="fas fa-save"></i> Save Transfer
                </button>
                <button class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
            </div>
        </div>
    </div>
</div>

<script>
const ST_ITEMS = <?= json_encode(array_combine(array_column($items,'id'), $items)) ?>;
let stLine = 0;

function stAddLine() {
    const n = stLine++;
    const tbody = document.getElementById('stBody');
    const tr = document.createElement('tr');
    tr.id = 'stl-'+n;
    let opts = '<option value="">— Select Item —</option>';
    Object.values(ST_ITEMS).forEach(it => {
        opts += `<option value="${it.id}" data-unit="${it.unit_id||''}" data-usym="${it.unit_symbol||''}"
                          data-batch="${it.is_batch_tracked}">${it.code} — ${it.name}</option>`;
    });
    tr.innerHTML = `
      <td><select class="form-select form-select-sm" id="stItem_${n}" onchange="stItemChange(${n})">${opts}</select></td>
      <td><select class="form-select form-select-sm" id="stBatch_${n}"><option value="">N/A</option></select></td>
      <td><input type="number" class="form-control form-control-sm" id="stQty_${n}" value="1" min="0.001" step="0.001"></td>
      <td class="small" id="stUnit_${n}">—</td>
      <td class="small text-success fw-bold" id="stAvail_${n}">—</td>
      <td><button type="button" class="btn btn-outline-danger btn-xs" onclick="this.closest('tr').remove()"><i class="fas fa-times"></i></button></td>`;
    tbody.appendChild(tr);
}

function stItemChange(n) {
    const sel = document.getElementById(`stItem_${n}`);
    const opt = sel.selectedOptions[0];
    const unitSym = opt?.dataset?.usym || '—';
    document.getElementById(`stUnit_${n}`).textContent = unitSym;

    // Get available stock from source warehouse
    const fromWh = document.getElementById('stFrom').value;
    const itemId = sel.value;
    if (!fromWh || !itemId) return;

    fetch('transfer.php', {
        method:'POST', headers:{'Content-Type':'application/x-www-form-urlencoded'},
        body: new URLSearchParams({action:'get_item_stock', item_id: itemId})
    }).then(r=>r.json()).then(res => {
        if (res.ok) {
            const wh = res.stocks.find(s => s.warehouse_id == fromWh);
            const avail = wh ? parseFloat(wh.qty).toFixed(2) : '0.00';
            document.getElementById(`stAvail_${n}`).textContent = avail + ' ' + unitSym;
        }
    });
}

function stSubmit() {
    const fromWh = document.getElementById('stFrom').value;
    const toWh   = document.getElementById('stTo').value;
    if (!fromWh || !toWh) { showToast('Select both warehouses.','warning'); return; }
    if (fromWh === toWh) { showToast('Source and destination must differ.','warning'); return; }

    const lines = [];
    document.querySelectorAll('#stBody tr').forEach(tr => {
        const n = tr.id.replace('stl-','');
        const item = document.getElementById(`stItem_${n}`)?.value;
        if (!item) return;
        const qty   = parseFloat(document.getElementById(`stQty_${n}`)?.value || 0);
        const batch = document.getElementById(`stBatch_${n}`)?.value || null;
        const unit  = ST_ITEMS[item]?.unit_id || null;
        lines.push({ item_id: parseInt(item), batch_id: batch, unit_id: unit, qty });
    });

    if (!lines.length) { showToast('Add at least one item.','warning'); return; }

    fetch('transfer.php', {
        method:'POST', headers:{'Content-Type':'application/x-www-form-urlencoded'},
        body: new URLSearchParams({
            action: 'create',
            transfer_date:      document.getElementById('stDate').value,
            from_warehouse_id:  fromWh,
            to_warehouse_id:    toWh,
            narration:          document.getElementById('stNarration').value,
            lines_json:         JSON.stringify(lines),
        })
    }).then(r=>r.json()).then(res => {
        showToast(res.msg, res.ok?'success':'danger');
        if (res.ok && res.redirect) setTimeout(()=>location.href=res.redirect, 700);
    });
}

document.getElementById('transferModal').addEventListener('shown.bs.modal', () => {
    if (!document.getElementById('stBody').children.length) stAddLine();
});
</script>

<?php include '../../templates/footer.php'; ?>
