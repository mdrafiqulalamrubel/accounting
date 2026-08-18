<?php
/**
 * modules/inventory/transfer/index.php
 * Stock Transfer — Inter-Warehouse Transfer Management
 */
require_once '../../../config/config.php';
Auth::check();
$companyId = Auth::companyId();
$pageTitle = 'Stock Transfers';

// AJAX handlers
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    $action = $_POST['action'] ?? '';
    try {
        switch ($action) {
            case 'create':
                $id = createTransfer($_POST, $companyId);
                echo json_encode(['ok'=>true,'id'=>$id,'msg'=>'Stock transfer created. ID: '.$id]);
                break;
            case 'confirm':
                confirmTransfer((int)$_POST['id'], $companyId);
                echo json_encode(['ok'=>true,'msg'=>'Transfer confirmed and stock updated.']);
                break;
            case 'cancel':
                Database::execute(
                    "UPDATE stock_transfers SET status='cancelled', updated_at=NOW() WHERE id=? AND company_id=? AND status='draft'",
                    [(int)$_POST['id'], $companyId]
                );
                echo json_encode(['ok'=>true,'msg'=>'Transfer cancelled.']);
                break;
            default:
                throw new Exception('Unknown action.');
        }
    } catch (Exception $e) {
        echo json_encode(['ok'=>false,'msg'=>$e->getMessage()]);
    }
    exit;
}

function createTransfer(array $data, int $companyId): int
{
    $items = json_decode($data['items_json'] ?? '[]', true);
    if (empty($items)) throw new Exception('At least one item is required.');
    $fromWh = (int)$data['from_warehouse_id'];
    $toWh   = (int)$data['to_warehouse_id'];
    if ($fromWh === $toWh) throw new Exception('From and To warehouses cannot be the same.');

    $fy = Company::getActiveFiscalYear($companyId);
    if (!$fy) throw new Exception('No active fiscal year.');

    $seq = Database::fetchOne("SELECT COUNT(*)+1 AS n FROM stock_transfers WHERE company_id=?", [$companyId])['n'] ?? 1;
    $voucherNo = 'ST-' . str_pad($seq, 5, '0', STR_PAD_LEFT);

    Database::beginTransaction();
    try {
        $id = Database::execute(
            "INSERT INTO stock_transfers (company_id, voucher_no, transfer_date, from_warehouse_id, to_warehouse_id, narration, status, fiscal_year_id, created_by)
             VALUES (?,?,?,?,?,?,?,?,?)",
            [$companyId, $voucherNo, $data['transfer_date'], $fromWh, $toWh, $data['narration']??null, 'draft', $fy['id'], Auth::id()]
        );
        foreach ($items as $i => $item) {
            Database::execute(
                "INSERT INTO stock_transfer_items (transfer_id, item_id, unit_id, qty, rate, line_order)
                 VALUES (?,?,?,?,?,?)",
                [$id, (int)$item['item_id'], $item['unit_id']?:null, (float)$item['qty'], (float)($item['rate']??0), $i]
            );
        }
        Database::commit();
        return $id;
    } catch (Throwable $e) { Database::rollBack(); throw $e; }
}

function confirmTransfer(int $id, int $companyId): void
{
    $tr = Database::fetchOne("SELECT * FROM stock_transfers WHERE id=? AND company_id=?", [$id, $companyId]);
    if (!$tr || $tr['status'] !== 'draft') throw new Exception('Only draft transfers can be confirmed.');

    $items = Database::fetchAll("SELECT * FROM stock_transfer_items WHERE transfer_id=?", [$id]);

    Database::beginTransaction();
    try {
        foreach ($items as $item) {
            // Deduct from source warehouse
            Database::execute(
                "INSERT INTO stock_ledger (company_id, item_id, warehouse_id, transaction_type, transaction_date, ref_type, ref_id, in_qty, out_qty, rate)
                 VALUES (?,?,?,'transfer',?,?,?,0,?,?)",
                [$companyId, $item['item_id'], $tr['from_warehouse_id'], $tr['transfer_date'], 'TRANSFER', $id, (float)$item['qty'], (float)$item['rate']]
            );
            // Add to destination warehouse
            Database::execute(
                "INSERT INTO stock_ledger (company_id, item_id, warehouse_id, transaction_type, transaction_date, ref_type, ref_id, in_qty, out_qty, rate)
                 VALUES (?,?,?,'transfer',?,?,?,?,0,?)",
                [$companyId, $item['item_id'], $tr['to_warehouse_id'], $tr['transfer_date'], 'TRANSFER', $id, (float)$item['qty'], (float)$item['rate']]
            );
            // Update stock_balance for FROM (deduct)
            Database::execute(
                "INSERT INTO stock_balance (company_id, item_id, warehouse_id, qty) VALUES (?,?,?,0)
                 ON DUPLICATE KEY UPDATE qty = qty - ?",
                [$companyId, $item['item_id'], $tr['from_warehouse_id'], (float)$item['qty']]
            );
            // Update stock_balance for TO (add)
            Database::execute(
                "INSERT INTO stock_balance (company_id, item_id, warehouse_id, qty) VALUES (?,?,?,0)
                 ON DUPLICATE KEY UPDATE qty = qty + ?",
                [$companyId, $item['item_id'], $tr['to_warehouse_id'], (float)$item['qty']]
            );
        }
        Database::execute("UPDATE stock_transfers SET status='confirmed', updated_at=NOW() WHERE id=?", [$id]);
        Database::commit();
    } catch (Throwable $e) { Database::rollBack(); throw $e; }
}

// ─── Load data for display ──────────────────────────────────────────────────
$fromDate = $_GET['from_date'] ?? date('Y-m-01');
$toDate   = $_GET['to_date']   ?? date('Y-m-d');
$whFilter = (int)($_GET['warehouse_id'] ?? 0);

$transfers = Database::fetchAll(
    "SELECT st.*,
            fw.name AS from_wh, tw.name AS to_wh,
            (SELECT COUNT(*) FROM stock_transfer_items WHERE transfer_id=st.id) AS item_count
     FROM stock_transfers st
     LEFT JOIN warehouses fw ON fw.id = st.from_warehouse_id
     LEFT JOIN warehouses tw ON tw.id = st.to_warehouse_id
     WHERE st.company_id=? AND st.transfer_date BETWEEN ? AND ?
     " . ($whFilter ? "AND (st.from_warehouse_id=? OR st.to_warehouse_id=?)" : "") . "
     ORDER BY st.transfer_date DESC, st.id DESC LIMIT 200",
    $whFilter ? [$companyId,$fromDate,$toDate,$whFilter,$whFilter] : [$companyId,$fromDate,$toDate]
);

$warehouses = Database::fetchAll("SELECT id, name, code FROM warehouses WHERE company_id=? AND is_active=1 ORDER BY name", [$companyId]);
$items      = Database::fetchAll("SELECT i.id, i.name, i.code, u.symbol AS unit_symbol, u.id AS unit_id FROM items i LEFT JOIN units u ON u.id=i.unit_id WHERE i.company_id=? AND i.is_active=1 ORDER BY i.name", [$companyId]);

include BASE_PATH . 'templates/header.php';
?>

<div class="page-header">
    <h1><i class="fas fa-exchange-alt me-2 text-primary"></i>Stock Transfers</h1>
    <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#newTransferModal">
        <i class="fas fa-plus me-1"></i>New Transfer
    </button>
</div>

<!-- Filters -->
<div class="card mb-3">
    <div class="card-body py-2">
        <form method="get" class="row g-2 align-items-end">
            <div class="col-md-3">
                <label class="form-label small">From Date</label>
                <input type="date" name="from_date" class="form-control form-control-sm" value="<?= $fromDate ?>">
            </div>
            <div class="col-md-3">
                <label class="form-label small">To Date</label>
                <input type="date" name="to_date" class="form-control form-control-sm" value="<?= $toDate ?>">
            </div>
            <div class="col-md-3">
                <label class="form-label small">Warehouse</label>
                <select name="warehouse_id" class="form-select form-select-sm">
                    <option value="">All Warehouses</option>
                    <?php foreach ($warehouses as $w): ?>
                    <option value="<?= $w['id'] ?>" <?= $whFilter==$w['id']?'selected':'' ?>><?= htmlspecialchars($w['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <button class="btn btn-primary btn-sm w-100"><i class="fas fa-search me-1"></i>Filter</button>
            </div>
        </form>
    </div>
</div>

<!-- Transfer List -->
<div class="card">
    <div class="table-responsive">
        <table class="stmt-table">
            <thead>
                <tr>
                    <th>#</th>
                    <th>Voucher No</th>
                    <th>Date</th>
                    <th>From Warehouse</th>
                    <th>To Warehouse</th>
                    <th class="text-center">Items</th>
                    <th>Status</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($transfers)): ?>
                <tr><td colspan="8" class="text-center py-5 text-muted">
                    <i class="fas fa-exchange-alt fa-2x mb-2 d-block text-muted"></i>
                    No stock transfers found for the selected period.
                </td></tr>
                <?php else: ?>
                <?php foreach ($transfers as $i => $tr): ?>
                <?php $sc = ['draft'=>'secondary','confirmed'=>'success','cancelled'=>'dark'][$tr['status']] ?? 'secondary'; ?>
                <tr>
                    <td class="text-muted small"><?= $i+1 ?></td>
                    <td class="fw-semibold text-primary"><?= htmlspecialchars($tr['voucher_no']) ?></td>
                    <td class="small"><?= date('d M Y', strtotime($tr['transfer_date'])) ?></td>
                    <td><?= htmlspecialchars($tr['from_wh'] ?? '—') ?></td>
                    <td><?= htmlspecialchars($tr['to_wh'] ?? '—') ?></td>
                    <td class="text-center"><span class="badge bg-info text-dark"><?= $tr['item_count'] ?></span></td>
                    <td><span class="badge bg-<?= $sc ?>"><?= ucfirst($tr['status']) ?></span></td>
                    <td>
                        <?php if ($tr['status'] === 'draft'): ?>
                        <button class="btn btn-xs btn-success" onclick="confirmTransfer(<?= $tr['id'] ?>, '<?= $tr['voucher_no'] ?>')">
                            <i class="fas fa-check"></i> Confirm
                        </button>
                        <button class="btn btn-xs btn-outline-danger" onclick="cancelTransfer(<?= $tr['id'] ?>)">
                            <i class="fas fa-times"></i>
                        </button>
                        <?php endif; ?>
                        <button class="btn btn-xs btn-outline-info" onclick="viewItems(<?= $tr['id'] ?>)">
                            <i class="fas fa-list"></i>
                        </button>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- New Transfer Modal -->
<div class="modal fade" id="newTransferModal" tabindex="-1">
    <div class="modal-dialog modal-xl">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="fas fa-exchange-alt me-2"></i>New Stock Transfer</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3 mb-3">
                    <div class="col-md-3">
                        <label class="form-label small">Transfer Date <span class="text-danger">*</span></label>
                        <input type="date" id="trDate" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small">From Warehouse <span class="text-danger">*</span></label>
                        <select id="fromWh" class="form-select form-select-sm">
                            <option value="">— Select —</option>
                            <?php foreach ($warehouses as $w): ?>
                            <option value="<?= $w['id'] ?>"><?= htmlspecialchars($w['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small">To Warehouse <span class="text-danger">*</span></label>
                        <select id="toWh" class="form-select form-select-sm">
                            <option value="">— Select —</option>
                            <?php foreach ($warehouses as $w): ?>
                            <option value="<?= $w['id'] ?>"><?= htmlspecialchars($w['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small">Narration</label>
                        <input type="text" id="trNarr" class="form-control form-control-sm" placeholder="Reason for transfer">
                    </div>
                </div>
                <!-- Line items -->
                <table class="table table-sm" id="trItemsTable">
                    <thead class="table-secondary">
                        <tr>
                            <th>Item</th>
                            <th style="width:100px">Qty</th>
                            <th style="width:110px">Rate/Cost</th>
                            <th style="width:50px"></th>
                        </tr>
                    </thead>
                    <tbody id="trItems">
                        <tr class="item-row">
                            <td>
                                <select class="form-select form-select-sm item-sel">
                                    <option value="">— Select Item —</option>
                                    <?php foreach ($items as $it): ?>
                                    <option value="<?= $it['id'] ?>" data-unit="<?= $it['unit_id'] ?>"><?= htmlspecialchars($it['code']?$it['code'].' — ':'' . $it['name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </td>
                            <td><input type="number" class="form-control form-control-sm qty-input" min="0.001" step="0.001" value="1"></td>
                            <td><input type="number" class="form-control form-control-sm rate-input" min="0" step="0.01" value="0" placeholder="Cost"></td>
                            <td><button type="button" class="btn btn-xs btn-outline-danger" onclick="removeRow(this)"><i class="fas fa-trash"></i></button></td>
                        </tr>
                    </tbody>
                </table>
                <button type="button" class="btn btn-outline-primary btn-sm" onclick="addItemRow()">
                    <i class="fas fa-plus me-1"></i>Add Item
                </button>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                <button class="btn btn-primary btn-sm" onclick="saveTransfer()">
                    <i class="fas fa-save me-1"></i>Save Transfer (Draft)
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Items View Modal -->
<div class="modal fade" id="viewItemsModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Transfer Items</h5>
                <button class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="viewItemsBody">Loading...</div>
        </div>
    </div>
</div>

<script>
const itemsData = <?= json_encode(array_values($items)) ?>;

function addItemRow() {
    const tbody = document.getElementById('trItems');
    const first = tbody.querySelector('.item-row');
    const clone = first.cloneNode(true);
    clone.querySelectorAll('input').forEach(el => el.value = el.defaultValue);
    clone.querySelector('select').value = '';
    tbody.appendChild(clone);
}

function removeRow(btn) {
    const rows = document.querySelectorAll('#trItems .item-row');
    if (rows.length > 1) btn.closest('tr').remove();
}

function saveTransfer() {
    const fromWh = document.getElementById('fromWh').value;
    const toWh   = document.getElementById('toWh').value;
    const date   = document.getElementById('trDate').value;
    if (!fromWh || !toWh || !date) { alert('Please fill all required fields.'); return; }
    if (fromWh === toWh) { alert('From and To warehouses cannot be the same.'); return; }

    const items = [];
    document.querySelectorAll('#trItems .item-row').forEach(row => {
        const itemId = row.querySelector('.item-sel').value;
        const qty    = parseFloat(row.querySelector('.qty-input').value) || 0;
        const rate   = parseFloat(row.querySelector('.rate-input').value) || 0;
        const unitId = row.querySelector('.item-sel option:checked')?.dataset?.unit || null;
        if (itemId && qty > 0) items.push({item_id:itemId, qty, rate, unit_id:unitId});
    });

    if (!items.length) { alert('Add at least one item with quantity.'); return; }

    const fd = new FormData();
    fd.append('action', 'create');
    fd.append('transfer_date', date);
    fd.append('from_warehouse_id', fromWh);
    fd.append('to_warehouse_id', toWh);
    fd.append('narration', document.getElementById('trNarr').value);
    fd.append('items_json', JSON.stringify(items));

    fetch('', {method:'POST', body:fd})
        .then(r=>r.json()).then(d=>{
            if (d.ok) { bootstrap.Modal.getInstance(document.getElementById('newTransferModal')).hide(); location.reload(); }
            else alert('Error: ' + d.msg);
        });
}

function confirmTransfer(id, vno) {
    if (!confirm(`Confirm transfer ${vno}? This will update stock balances.`)) return;
    const fd = new FormData();
    fd.append('action','confirm'); fd.append('id', id);
    fetch('',{method:'POST',body:fd}).then(r=>r.json()).then(d=>{ if(d.ok) location.reload(); else alert(d.msg); });
}

function cancelTransfer(id) {
    if (!confirm('Cancel this transfer?')) return;
    const fd = new FormData();
    fd.append('action','cancel'); fd.append('id', id);
    fetch('',{method:'POST',body:fd}).then(r=>r.json()).then(d=>{ if(d.ok) location.reload(); else alert(d.msg); });
}

function viewItems(id) {
    const modal = new bootstrap.Modal(document.getElementById('viewItemsModal'));
    document.getElementById('viewItemsBody').innerHTML = '<div class="text-center py-3"><i class="fas fa-spinner fa-spin"></i> Loading...</div>';
    modal.show();
    fetch(`view_items.php?id=${id}`).then(r=>r.text()).then(html=>{
        document.getElementById('viewItemsBody').innerHTML = html;
    }).catch(()=>{
        document.getElementById('viewItemsBody').innerHTML = '<div class="alert alert-info">Items view not available.</div>';
    });
}
</script>

<?php include BASE_PATH . 'templates/footer.php'; ?>
