<?php
/**
 * modules/inventory/adjustment/index.php
 * Stock Adjustment — Write-off, write-in, damage, physical count correction
 */
require_once '../../../config/config.php';
Auth::check();
$companyId = Auth::companyId();
$pageTitle = 'Stock Adjustments';

// AJAX POST handlers
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    $action = $_POST['action'] ?? '';
    try {
        switch ($action) {
            case 'create':
                $id = createAdjustment($_POST, $companyId);
                echo json_encode(['ok'=>true,'id'=>$id,'msg'=>'Stock adjustment created. ID: '.$id]);
                break;
            case 'confirm':
                confirmAdjustment((int)$_POST['id'], $companyId);
                echo json_encode(['ok'=>true,'msg'=>'Adjustment confirmed and stock updated.']);
                break;
            case 'cancel':
                Database::execute(
                    "UPDATE stock_adjustments SET status='cancelled', updated_at=NOW() WHERE id=? AND company_id=? AND status='draft'",
                    [(int)$_POST['id'], $companyId]
                );
                echo json_encode(['ok'=>true,'msg'=>'Adjustment cancelled.']);
                break;
            default:
                throw new Exception('Unknown action.');
        }
    } catch (Exception $e) {
        echo json_encode(['ok'=>false,'msg'=>$e->getMessage()]);
    }
    exit;
}

function createAdjustment(array $data, int $companyId): int
{
    $items = json_decode($data['items_json'] ?? '[]', true);
    if (empty($items)) throw new Exception('At least one item is required.');
    $fy = Company::getActiveFiscalYear($companyId);
    if (!$fy) throw new Exception('No active fiscal year.');

    $seq = Database::fetchOne("SELECT COUNT(*)+1 AS n FROM stock_adjustments WHERE company_id=?", [$companyId])['n'] ?? 1;
    $voucherNo = 'SA-' . str_pad($seq, 5, '0', STR_PAD_LEFT);

    Database::beginTransaction();
    try {
        $id = Database::execute(
            "INSERT INTO stock_adjustments (company_id, voucher_no, adj_date, warehouse_id, adj_type, narration, status, fiscal_year_id, created_by)
             VALUES (?,?,?,?,?,?,?,?,?)",
            [$companyId, $voucherNo, $data['adj_date'], (int)$data['warehouse_id'], $data['adj_type']??'correction', $data['narration']??null, 'draft', $fy['id'], Auth::id()]
        );
        foreach ($items as $i => $item) {
            $qtySys  = (float)($item['qty_system']   ?? 0);
            $qtyPhy  = (float)($item['qty_physical']  ?? 0);
            Database::execute(
                "INSERT INTO stock_adjustment_items (adjustment_id, item_id, unit_id, qty_system, qty_physical, rate, line_order)
                 VALUES (?,?,?,?,?,?,?)",
                [$id, (int)$item['item_id'], $item['unit_id']?:null, $qtySys, $qtyPhy, (float)($item['rate']??0), $i]
            );
        }
        Database::commit();
        return $id;
    } catch (Throwable $e) { Database::rollBack(); throw $e; }
}

function confirmAdjustment(int $id, int $companyId): void
{
    $adj = Database::fetchOne("SELECT * FROM stock_adjustments WHERE id=? AND company_id=?", [$id, $companyId]);
    if (!$adj || $adj['status'] !== 'draft') throw new Exception('Only draft adjustments can be confirmed.');

    $items = Database::fetchAll("SELECT * FROM stock_adjustment_items WHERE adjustment_id=?", [$id]);

    Database::beginTransaction();
    try {
        foreach ($items as $item) {
            $variance = (float)$item['qty_physical'] - (float)$item['qty_system'];
            if (abs($variance) < 0.0001) continue;

            $qtyIn  = $variance > 0 ? $variance : 0;
            $qtyOut = $variance < 0 ? abs($variance) : 0;

            Database::execute(
                "INSERT INTO stock_ledger (company_id, item_id, warehouse_id, transaction_type, transaction_date, ref_type, ref_id, in_qty, out_qty, rate)
                 VALUES (?,?,?,'adjustment',?,?,?,?,?,?)",
                [$companyId, $item['item_id'], $adj['warehouse_id'], $adj['adj_date'], 'ADJUSTMENT', $id, $qtyIn, $qtyOut, (float)$item['rate']]
            );

            Database::execute(
                "INSERT INTO stock_balance (company_id, item_id, warehouse_id, qty) VALUES (?,?,?,0)
                 ON DUPLICATE KEY UPDATE qty = qty + ?",
                [$companyId, $item['item_id'], $adj['warehouse_id'], $variance]
            );
        }

        Database::execute("UPDATE stock_adjustments SET status='confirmed', updated_at=NOW() WHERE id=?", [$id]);
        Database::commit();
    } catch (Throwable $e) { Database::rollBack(); throw $e; }
}

// ─── Display ────────────────────────────────────────────────────────────────
$fromDate   = $_GET['from_date'] ?? date('Y-m-01');
$toDate     = $_GET['to_date']   ?? date('Y-m-d');
$adjType    = $_GET['adj_type']  ?? '';

$adjustments = Database::fetchAll(
    "SELECT sa.*, w.name AS warehouse_name,
            (SELECT COUNT(*) FROM stock_adjustment_items WHERE adjustment_id=sa.id) AS item_count
     FROM stock_adjustments sa
     LEFT JOIN warehouses w ON w.id=sa.warehouse_id
     WHERE sa.company_id=? AND sa.adj_date BETWEEN ? AND ?
     " . ($adjType ? "AND sa.adj_type=?" : "") . "
     ORDER BY sa.adj_date DESC, sa.id DESC LIMIT 200",
    $adjType ? [$companyId,$fromDate,$toDate,$adjType] : [$companyId,$fromDate,$toDate]
);

$warehouses = Database::fetchAll("SELECT id, name FROM warehouses WHERE company_id=? AND is_active=1 ORDER BY name", [$companyId]);
$items      = Database::fetchAll(
    "SELECT i.id, i.name, i.code, u.symbol AS unit_symbol, u.id AS unit_id,
            COALESCE(sb.qty_on_hand,0) AS stock
     FROM items i
     LEFT JOIN units u ON u.id=i.unit_id
     LEFT JOIN stock_balance sb ON sb.item_id=i.id AND sb.company_id=i.company_id
     WHERE i.company_id=? AND i.is_active=1 ORDER BY i.name",
    [$companyId]
);

$adjTypes = ['write_off'=>'Write-off (Loss)','write_in'=>'Write-in (Gain)','damage'=>'Damage','correction'=>'Physical Count Correction','opening'=>'Opening Balance'];

include BASE_PATH . 'templates/header.php';
?>

<div class="page-header">
    <h1><i class="fas fa-balance-scale-right me-2 text-warning"></i>Stock Adjustments</h1>
    <button class="btn btn-warning text-dark btn-sm" data-bs-toggle="modal" data-bs-target="#newAdjModal">
        <i class="fas fa-plus me-1"></i>New Adjustment
    </button>
</div>

<!-- Filters -->
<div class="card mb-3">
    <div class="card-body py-2">
        <form method="get" class="row g-2 align-items-end">
            <div class="col-md-3">
                <label class="form-label small">From</label>
                <input type="date" name="from_date" class="form-control form-control-sm" value="<?= $fromDate ?>">
            </div>
            <div class="col-md-3">
                <label class="form-label small">To</label>
                <input type="date" name="to_date" class="form-control form-control-sm" value="<?= $toDate ?>">
            </div>
            <div class="col-md-3">
                <label class="form-label small">Type</label>
                <select name="adj_type" class="form-select form-select-sm">
                    <option value="">All Types</option>
                    <?php foreach ($adjTypes as $v => $l): ?>
                    <option value="<?= $v ?>" <?= $adjType===$v?'selected':'' ?>><?= $l ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <button class="btn btn-warning text-dark btn-sm w-100"><i class="fas fa-search me-1"></i>Filter</button>
            </div>
        </form>
    </div>
</div>

<!-- List -->
<div class="card">
    <div class="table-responsive">
        <table class="stmt-table">
            <thead>
                <tr>
                    <th>#</th><th>Voucher</th><th>Date</th><th>Warehouse</th>
                    <th>Type</th><th class="text-center">Items</th><th>Status</th><th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($adjustments)): ?>
                <tr><td colspan="8" class="text-center py-5 text-muted">
                    <i class="fas fa-balance-scale fa-2x mb-2 d-block"></i>No adjustments found.
                </td></tr>
                <?php else: ?>
                <?php foreach ($adjustments as $i => $adj): ?>
                <?php
                    $sc = ['draft'=>'secondary','confirmed'=>'success','cancelled'=>'dark'][$adj['status']] ?? 'secondary';
                    $tc = ['write_off'=>'danger','write_in'=>'success','damage'=>'warning','correction'=>'info','opening'=>'primary'][$adj['adj_type']] ?? 'secondary';
                ?>
                <tr>
                    <td class="text-muted small"><?= $i+1 ?></td>
                    <td class="fw-semibold text-warning"><?= htmlspecialchars($adj['voucher_no']) ?></td>
                    <td class="small"><?= date('d M Y', strtotime($adj['adj_date'])) ?></td>
                    <td><?= htmlspecialchars($adj['warehouse_name'] ?? '—') ?></td>
                    <td><span class="badge bg-<?= $tc ?>"><?= $adjTypes[$adj['adj_type']] ?? $adj['adj_type'] ?></span></td>
                    <td class="text-center"><?= $adj['item_count'] ?></td>
                    <td><span class="badge bg-<?= $sc ?>"><?= ucfirst($adj['status']) ?></span></td>
                    <td>
                        <?php if ($adj['status'] === 'draft'): ?>
                        <button class="btn btn-xs btn-success" onclick="confirmAdj(<?= $adj['id'] ?>, '<?= $adj['voucher_no'] ?>')">
                            <i class="fas fa-check"></i> Confirm
                        </button>
                        <button class="btn btn-xs btn-outline-danger" onclick="cancelAdj(<?= $adj['id'] ?>)">
                            <i class="fas fa-times"></i>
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

<!-- New Adjustment Modal -->
<div class="modal fade" id="newAdjModal" tabindex="-1">
    <div class="modal-dialog modal-xl">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="fas fa-balance-scale-right me-2"></i>New Stock Adjustment</h5>
                <button class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3 mb-3">
                    <div class="col-md-2">
                        <label class="form-label small">Date <span class="text-danger">*</span></label>
                        <input type="date" id="adjDate" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small">Warehouse <span class="text-danger">*</span></label>
                        <select id="adjWh" class="form-select form-select-sm">
                            <option value="">— Select —</option>
                            <?php foreach ($warehouses as $w): ?>
                            <option value="<?= $w['id'] ?>"><?= htmlspecialchars($w['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small">Adjustment Type <span class="text-danger">*</span></label>
                        <select id="adjType" class="form-select form-select-sm">
                            <?php foreach ($adjTypes as $v => $l): ?>
                            <option value="<?= $v ?>"><?= $l ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small">Narration / Reason</label>
                        <input type="text" id="adjNarr" class="form-control form-control-sm" placeholder="Reason for adjustment">
                    </div>
                </div>
                <!-- Items -->
                <table class="table table-sm">
                    <thead class="table-secondary">
                        <tr>
                            <th>Item</th>
                            <th style="width:110px">System Qty</th>
                            <th style="width:110px">Physical Qty</th>
                            <th style="width:90px" class="text-center">Variance</th>
                            <th style="width:100px">Rate</th>
                            <th style="width:40px"></th>
                        </tr>
                    </thead>
                    <tbody id="adjItems">
                        <tr class="item-row">
                            <td>
                                <select class="form-select form-select-sm item-sel" onchange="loadStock(this)">
                                    <option value="">— Item —</option>
                                    <?php foreach ($items as $it): ?>
                                    <option value="<?= $it['id'] ?>" data-unit="<?= $it['unit_id'] ?>" data-stock="<?= round((float)$it['stock'],3) ?>">
                                        <?= htmlspecialchars(($it['code']?$it['code'].' ':'').$it['name']) ?>
                                    </option>
                                    <?php endforeach; ?>
                                </select>
                            </td>
                            <td><input type="number" class="form-control form-control-sm sys-qty" step="0.001" value="0" readonly style="background:#f8f9fa"></td>
                            <td><input type="number" class="form-control form-control-sm phy-qty" step="0.001" value="0" oninput="calcVar(this)"></td>
                            <td class="text-center align-middle"><span class="variance-label fw-bold">0</span></td>
                            <td><input type="number" class="form-control form-control-sm rate-input" step="0.01" value="0" min="0"></td>
                            <td><button class="btn btn-xs btn-outline-danger" onclick="removeRow(this)"><i class="fas fa-trash"></i></button></td>
                        </tr>
                    </tbody>
                </table>
                <button type="button" class="btn btn-outline-warning btn-sm" onclick="addAdjRow()">
                    <i class="fas fa-plus me-1"></i>Add Item
                </button>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                <button class="btn btn-warning text-dark btn-sm" onclick="saveAdj()">
                    <i class="fas fa-save me-1"></i>Save Adjustment (Draft)
                </button>
            </div>
        </div>
    </div>
</div>

<script>
function loadStock(sel) {
    const row = sel.closest('tr');
    const stock = sel.options[sel.selectedIndex]?.dataset?.stock || 0;
    row.querySelector('.sys-qty').value = stock;
    calcVar(row.querySelector('.phy-qty'));
}

function calcVar(input) {
    const row = input.closest('tr');
    const sys = parseFloat(row.querySelector('.sys-qty').value) || 0;
    const phy = parseFloat(input.value) || 0;
    const variance = phy - sys;
    const label = row.querySelector('.variance-label');
    label.textContent = variance.toFixed(3);
    label.className = 'variance-label fw-bold ' + (variance < 0 ? 'text-danger' : variance > 0 ? 'text-success' : '');
}

function addAdjRow() {
    const tbody = document.getElementById('adjItems');
    const clone = tbody.querySelector('.item-row').cloneNode(true);
    clone.querySelector('.item-sel').value = '';
    clone.querySelector('.sys-qty').value = '0';
    clone.querySelector('.phy-qty').value = '0';
    clone.querySelector('.variance-label').textContent = '0';
    clone.querySelector('.rate-input').value = '0';
    tbody.appendChild(clone);
}

function removeRow(btn) {
    const rows = document.querySelectorAll('#adjItems .item-row');
    if (rows.length > 1) btn.closest('tr').remove();
}

function saveAdj() {
    const wh   = document.getElementById('adjWh').value;
    const date = document.getElementById('adjDate').value;
    const type = document.getElementById('adjType').value;
    if (!wh || !date) { alert('Select warehouse and date.'); return; }

    const items = [];
    document.querySelectorAll('#adjItems .item-row').forEach(row => {
        const itemId = row.querySelector('.item-sel').value;
        if (!itemId) return;
        const unitId = row.querySelector('.item-sel option:checked')?.dataset?.unit || null;
        items.push({
            item_id:     itemId,
            unit_id:     unitId,
            qty_system:  parseFloat(row.querySelector('.sys-qty').value) || 0,
            qty_physical:parseFloat(row.querySelector('.phy-qty').value) || 0,
            rate:        parseFloat(row.querySelector('.rate-input').value) || 0,
        });
    });

    if (!items.length) { alert('Add at least one item.'); return; }

    const fd = new FormData();
    fd.append('action','create'); fd.append('adj_date',date);
    fd.append('warehouse_id',wh); fd.append('adj_type',type);
    fd.append('narration',document.getElementById('adjNarr').value);
    fd.append('items_json',JSON.stringify(items));

    fetch('',{method:'POST',body:fd}).then(r=>r.json()).then(d=>{
        if(d.ok){bootstrap.Modal.getInstance(document.getElementById('newAdjModal')).hide();location.reload();}
        else alert('Error: '+d.msg);
    });
}

function confirmAdj(id, vno) {
    if (!confirm(`Confirm adjustment ${vno}? This will update stock permanently.`)) return;
    const fd = new FormData(); fd.append('action','confirm'); fd.append('id',id);
    fetch('',{method:'POST',body:fd}).then(r=>r.json()).then(d=>{ if(d.ok) location.reload(); else alert(d.msg); });
}

function cancelAdj(id) {
    if (!confirm('Cancel this adjustment?')) return;
    const fd = new FormData(); fd.append('action','cancel'); fd.append('id',id);
    fetch('',{method:'POST',body:fd}).then(r=>r.json()).then(d=>{ if(d.ok) location.reload(); else alert(d.msg); });
}
</script>

<?php include BASE_PATH . 'templates/footer.php'; ?>
