<?php
/**
 * modules/inventory/adjustment.php — Stock Adjustment / Physical Count
 */
require_once '../../config/config.php';
require_once 'Inventory.php';

Auth::check();
$companyId = Auth::companyId();
$pageTitle = 'Stock Adjustments';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    $action = $_POST['action'] ?? '';

    if ($action === 'create') {
        try {
            $lines = json_decode($_POST['lines_json'] ?? '[]', true);
            $id    = Inventory::createAdjustment($_POST, $lines, $companyId);
            echo json_encode(['ok'=>true,'id'=>$id,'msg'=>'Adjustment created.',
                              'redirect'=>'adjustment.php?view='.$id]);
        } catch (Exception $e) {
            echo json_encode(['ok'=>false,'msg'=>$e->getMessage()]);
        }
        exit;
    }
    if ($action === 'confirm') {
        try {
            Inventory::confirmAdjustment((int)$_POST['id'], $companyId);
            echo json_encode(['ok'=>true,'msg'=>'Adjustment confirmed. Stock updated.']);
        } catch (Exception $e) {
            echo json_encode(['ok'=>false,'msg'=>$e->getMessage()]);
        }
        exit;
    }
    if ($action === 'get_system_qty') {
        // Return current balance for item+warehouse
        $bal = Inventory::getBalance($companyId, (int)$_POST['item_id'],
                                     (int)$_POST['warehouse_id'],
                                     $_POST['batch_id'] ? (int)$_POST['batch_id'] : null);
        echo json_encode(['ok'=>true,'qty'=>(float)$bal['qty'], 'rate'=>(float)$bal['avg_cost']]);
        exit;
    }
    echo json_encode(['ok'=>false,'msg'=>'Unknown action.']); exit;
}

// VIEW MODE
if (!empty($_GET['view'])) {
    $id  = (int)$_GET['view'];
    $adj = Database::fetchOne(
        'SELECT sa.*, w.name AS warehouse_name FROM stock_adjustments sa
         JOIN warehouses w ON w.id = sa.warehouse_id
         WHERE sa.id=? AND sa.company_id=?',
        [$id, $companyId]
    );
    if (!$adj) { header('Location: adjustment.php'); exit; }

    $lines = Database::fetchAll(
        'SELECT sai.*, i.code AS item_code, i.name AS item_name,
                u.symbol AS unit_symbol, ib.batch_number
         FROM stock_adjustment_items sai
         JOIN items i ON i.id = sai.item_id
         LEFT JOIN units u ON u.id = sai.unit_id
         LEFT JOIN item_batches ib ON ib.id = sai.batch_id
         WHERE sai.adjustment_id=? ORDER BY sai.line_order',
        [$id]
    );

    $sc = ['draft'=>'secondary','confirmed'=>'success','cancelled'=>'danger'];
    include '../../templates/header.php';
    ?>
    <div class="d-flex justify-content-between align-items-center mb-3 no-print">
        <div class="d-flex gap-2 align-items-center">
            <a href="adjustment.php" class="btn btn-outline-secondary btn-sm"><i class="fas fa-arrow-left"></i></a>
            <h5 class="mb-0"><?= htmlspecialchars($adj['voucher_no']) ?></h5>
            <span class="badge bg-<?= $sc[$adj['status']] ?>"><?= ucfirst($adj['status']) ?></span>
        </div>
        <div class="d-flex gap-2">
            <?php if ($adj['status'] === 'draft'): ?>
            <button class="btn btn-success btn-sm"
                    onclick="confirmAction('adjustment.php',{action:'confirm',id:<?= $id ?>},
                    'Confirm adjustment and update stock?',()=>location.reload())">
                <i class="fas fa-check"></i> Confirm
            </button>
            <?php endif; ?>
            <button class="btn btn-outline-primary btn-sm" onclick="window.print()">
                <i class="fas fa-print"></i> Print
            </button>
        </div>
    </div>

    <div class="card">
        <div class="card-body p-4">
            <div class="row mb-3 pb-3 border-bottom">
                <div class="col-6">
                    <h5>Stock Adjustment</h5>
                    <div class="text-muted small">
                        Voucher: <strong><?= htmlspecialchars($adj['voucher_no']) ?></strong><br>
                        Date: <strong><?= date('d M Y', strtotime($adj['adj_date'])) ?></strong><br>
                        Type: <span class="badge bg-warning text-dark"><?= ucfirst(str_replace('_',' ',$adj['adj_type'])) ?></span>
                    </div>
                </div>
                <div class="col-6 text-end">
                    <div class="text-muted small">Warehouse</div>
                    <div class="fw-bold fs-5"><?= htmlspecialchars($adj['warehouse_name']) ?></div>
                    <?php if ($adj['narration']): ?>
                    <div class="text-muted small mt-1"><?= htmlspecialchars($adj['narration']) ?></div>
                    <?php endif; ?>
                </div>
            </div>

            <table class="stmt-table mb-3">
                <thead>
                    <tr>
                        <th>#</th><th>Item</th><th>Batch</th>
                        <th class="text-end" style="width:90px">Book Qty</th>
                        <th class="text-end" style="width:90px">Physical Qty</th>
                        <th class="text-end" style="width:90px">Variance</th>
                        <th class="text-end" style="width:90px">Rate</th>
                        <th class="text-end" style="width:100px">Variance Value</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($lines as $i => $l): ?>
                <tr class="<?= $l['variance'] != 0 ? ($l['variance'] > 0 ? 'table-success' : 'table-danger') : '' ?>">
                    <td><?= $i+1 ?></td>
                    <td>
                        <div class="fw-medium"><?= htmlspecialchars($l['item_name']) ?></div>
                        <small class="text-muted"><?= htmlspecialchars($l['item_code']) ?></small>
                    </td>
                    <td><?= $l['batch_number'] ? '<code>'.htmlspecialchars($l['batch_number']).'</code>' : '—' ?></td>
                    <td class="text-end"><?= rtrim(rtrim(number_format($l['qty_system'],4),'0'),'.') ?></td>
                    <td class="text-end"><?= rtrim(rtrim(number_format($l['qty_physical'],4),'0'),'.') ?></td>
                    <td class="text-end fw-bold <?= $l['variance'] > 0 ? 'text-success' : ($l['variance'] < 0 ? 'text-danger' : 'text-muted') ?>">
                        <?= $l['variance'] > 0 ? '+' : '' ?><?= rtrim(rtrim(number_format($l['variance'],4),'0'),'.') ?>
                    </td>
                    <td class="text-end"><?= Currency::format($l['rate'], $companyId) ?></td>
                    <td class="text-end <?= $l['variance'] > 0 ? 'dr' : ($l['variance'] < 0 ? 'cr' : '') ?>">
                        <?= $l['variance'] != 0 ? Currency::format(abs($l['variance'] * $l['rate']), $companyId) : '—' ?>
                    </td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php include '../../templates/footer.php'; ?>
    <?php exit;
}

// LIST MODE
$adjs = Database::fetchAll(
    'SELECT sa.*, w.name AS warehouse_name FROM stock_adjustments sa
     JOIN warehouses w ON w.id = sa.warehouse_id
     WHERE sa.company_id=? ORDER BY sa.adj_date DESC, sa.id DESC LIMIT 50',
    [$companyId]
);
$items      = Database::fetchAll(
    'SELECT i.id,i.code,i.name,u.symbol AS unit_symbol,u.id AS unit_id,i.is_batch_tracked
     FROM items i LEFT JOIN units u ON u.id=i.unit_id
     WHERE i.company_id=? AND i.is_active=1 AND i.item_type="goods" ORDER BY i.name',
    [$companyId]
);
$warehouses = Database::fetchAll('SELECT id,name FROM warehouses WHERE company_id=? AND is_active=1 ORDER BY name', [$companyId]);

include '../../templates/header.php';
?>

<div class="page-header">
    <h1><i class="fas fa-sliders me-2 text-warning"></i>Stock Adjustments</h1>
    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#adjModal">
        <i class="fas fa-plus"></i> New Adjustment
    </button>
</div>

<div class="card">
    <div class="card-body p-0">
        <table class="stmt-table">
            <thead>
                <tr>
                    <th>Voucher</th><th>Date</th><th>Warehouse</th>
                    <th>Type</th><th class="text-center">Status</th><th class="text-center">Actions</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($adjs)): ?>
            <tr><td colspan="6" class="text-center py-4 text-muted">No adjustments found.</td></tr>
            <?php else: ?>
            <?php foreach ($adjs as $a):
                $sc = ['draft'=>'secondary','confirmed'=>'success','cancelled'=>'danger'];
            ?>
            <tr>
                <td><a href="adjustment.php?view=<?= $a['id'] ?>" class="fw-medium text-decoration-none"><?= htmlspecialchars($a['voucher_no']) ?></a></td>
                <td><?= date('d M Y', strtotime($a['adj_date'])) ?></td>
                <td><?= htmlspecialchars($a['warehouse_name']) ?></td>
                <td><span class="badge bg-warning text-dark"><?= ucfirst(str_replace('_',' ',$a['adj_type'])) ?></span></td>
                <td class="text-center"><span class="badge bg-<?= $sc[$a['status']] ?>"><?= ucfirst($a['status']) ?></span></td>
                <td class="text-center">
                    <div class="btn-group btn-group-sm">
                        <a href="adjustment.php?view=<?= $a['id'] ?>" class="btn btn-outline-primary btn-xs"><i class="fas fa-eye"></i></a>
                        <?php if ($a['status']==='draft'): ?>
                        <button class="btn btn-outline-success btn-xs"
                                onclick="confirmAction('adjustment.php',{action:'confirm',id:<?= $a['id'] ?>},'Confirm?',()=>location.reload())">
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

<!-- Adjustment Modal -->
<div class="modal fade" id="adjModal" tabindex="-1">
    <div class="modal-dialog modal-xl">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="fas fa-sliders me-2"></i>New Stock Adjustment</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3 mb-3">
                    <div class="col-md-2">
                        <label class="form-label small">Date *</label>
                        <input type="date" id="adjDate" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small">Warehouse *</label>
                        <select id="adjWh" class="form-select form-select-sm" onchange="loadSystemQtys()">
                            <option value="">— Select —</option>
                            <?php foreach ($warehouses as $w): ?>
                            <option value="<?= $w['id'] ?>"><?= htmlspecialchars($w['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small">Adjustment Type</label>
                        <select id="adjType" class="form-select form-select-sm">
                            <option value="correction">Physical Count Correction</option>
                            <option value="write_off">Write-Off (Loss)</option>
                            <option value="write_in">Write-In (Found)</option>
                            <option value="damage">Damage</option>
                            <option value="opening">Opening Stock</option>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small">Narration</label>
                        <input type="text" id="adjNarration" class="form-control form-control-sm" placeholder="Reason for adjustment...">
                    </div>
                </div>
                <div class="d-flex justify-content-between mb-2">
                    <strong>Items</strong>
                    <button type="button" class="btn btn-sm btn-outline-primary" onclick="adjAddLine()">
                        <i class="fas fa-plus"></i> Add Item
                    </button>
                </div>
                <table class="table table-sm table-bordered" id="adjTable">
                    <thead class="table-dark">
                        <tr>
                            <th style="width:35%">Item</th>
                            <th style="width:15%">Book Qty</th>
                            <th style="width:15%">Physical Qty</th>
                            <th style="width:12%">Variance</th>
                            <th style="width:12%">Rate</th>
                            <th style="width:7%"></th>
                        </tr>
                    </thead>
                    <tbody id="adjBody"></tbody>
                </table>
            </div>
            <div class="modal-footer">
                <button class="btn btn-primary btn-sm" onclick="adjSubmit()">
                    <i class="fas fa-save"></i> Save Adjustment
                </button>
                <button class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
            </div>
        </div>
    </div>
</div>

<script>
const ADJ_ITEMS = <?= json_encode(array_combine(array_column($items,'id'), $items)) ?>;
let adjLine = 0;

function adjAddLine() {
    const n = adjLine++;
    const tbody = document.getElementById('adjBody');
    const tr = document.createElement('tr');
    tr.id = 'adj-'+n;
    let opts = '<option value="">— Select Item —</option>';
    Object.values(ADJ_ITEMS).forEach(it => {
        opts += `<option value="${it.id}" data-unit="${it.unit_symbol||''}">${it.code} — ${it.name}</option>`;
    });
    tr.innerHTML = `
      <td>
        <select class="form-select form-select-sm" id="adjItem_${n}" onchange="adjFillSystem(${n})">${opts}</select>
        <small class="text-muted" id="adjUnit_${n}"></small>
      </td>
      <td><input type="number" class="form-control form-control-sm" id="adjSys_${n}" value="0" readonly
                 style="background:#f8f9fa"></td>
      <td><input type="number" class="form-control form-control-sm" id="adjPhy_${n}" value="0" step="0.001"
                 oninput="adjVariance(${n})"></td>
      <td class="fw-bold text-center" id="adjVar_${n}">0</td>
      <td><input type="number" class="form-control form-control-sm" id="adjRate_${n}" value="0" step="0.01"></td>
      <td><button type="button" class="btn btn-outline-danger btn-xs" onclick="this.closest('tr').remove()"><i class="fas fa-times"></i></button></td>`;
    tbody.appendChild(tr);
}

function adjFillSystem(n) {
    const sel = document.getElementById(`adjItem_${n}`);
    const opt = sel.selectedOptions[0];
    document.getElementById(`adjUnit_${n}`).textContent = opt?.dataset?.unit || '';
    const wh = document.getElementById('adjWh').value;
    if (!wh || !sel.value) return;
    fetch('adjustment.php', {
        method:'POST', headers:{'Content-Type':'application/x-www-form-urlencoded'},
        body: new URLSearchParams({action:'get_system_qty', item_id: sel.value, warehouse_id: wh})
    }).then(r=>r.json()).then(res => {
        if (res.ok) {
            document.getElementById(`adjSys_${n}`).value  = parseFloat(res.qty).toFixed(4);
            document.getElementById(`adjRate_${n}`).value = parseFloat(res.rate).toFixed(4);
            document.getElementById(`adjPhy_${n}`).value  = parseFloat(res.qty).toFixed(4);
            adjVariance(n);
        }
    });
}

function adjVariance(n) {
    const sys = parseFloat(document.getElementById(`adjSys_${n}`)?.value || 0);
    const phy = parseFloat(document.getElementById(`adjPhy_${n}`)?.value || 0);
    const v = phy - sys;
    const el = document.getElementById(`adjVar_${n}`);
    el.textContent = (v > 0 ? '+' : '') + v.toFixed(4);
    el.className = 'fw-bold text-center ' + (v > 0 ? 'text-success' : (v < 0 ? 'text-danger' : 'text-muted'));
}

function loadSystemQtys() {
    // Refresh all rows when warehouse changes
    document.querySelectorAll('#adjBody tr').forEach(tr => {
        const n = tr.id.replace('adj-','');
        const sel = document.getElementById(`adjItem_${n}`);
        if (sel?.value) adjFillSystem(n);
    });
}

function adjSubmit() {
    const wh = document.getElementById('adjWh').value;
    if (!wh) { showToast('Select a warehouse.','warning'); return; }
    const lines = [];
    document.querySelectorAll('#adjBody tr').forEach(tr => {
        const n = tr.id.replace('adj-','');
        const item = document.getElementById(`adjItem_${n}`)?.value;
        if (!item) return;
        lines.push({
            item_id:      parseInt(item),
            unit_id:      ADJ_ITEMS[item]?.unit_id || null,
            qty_system:   parseFloat(document.getElementById(`adjSys_${n}`)?.value || 0),
            qty_physical: parseFloat(document.getElementById(`adjPhy_${n}`)?.value || 0),
            rate:         parseFloat(document.getElementById(`adjRate_${n}`)?.value || 0),
        });
    });
    if (!lines.length) { showToast('Add at least one item.','warning'); return; }
    fetch('adjustment.php', {
        method:'POST', headers:{'Content-Type':'application/x-www-form-urlencoded'},
        body: new URLSearchParams({
            action:'create',
            adj_date:    document.getElementById('adjDate').value,
            warehouse_id:wh,
            adj_type:    document.getElementById('adjType').value,
            narration:   document.getElementById('adjNarration').value,
            lines_json:  JSON.stringify(lines),
        })
    }).then(r=>r.json()).then(res => {
        showToast(res.msg, res.ok?'success':'danger');
        if (res.ok && res.redirect) setTimeout(()=>location.href=res.redirect, 700);
    });
}

document.getElementById('adjModal').addEventListener('shown.bs.modal', () => {
    if (!document.getElementById('adjBody').children.length) adjAddLine();
});
</script>

<?php include '../../templates/footer.php'; ?>
