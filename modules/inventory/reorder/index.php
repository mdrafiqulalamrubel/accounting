<?php
/**
 * modules/inventory/reorder/index.php
 * Reorder Level Management — view alerts, set levels, auto-PO
 */
require_once '../../../config/config.php';
require_once '../../../core/Database.php';
require_once '../../../core/Auth.php';
require_once '../../../core/Currency.php';
require_once '../../../core/Company.php';

Auth::check();
$companyId = Auth::companyId();
$pageTitle = 'Reorder Level Management';

// AJAX handlers
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    $action = $_POST['action'] ?? '';
    try {
        switch ($action) {
            case 'save_rule':
                $id = saveReorderRule($_POST, $companyId);
                echo json_encode(['ok'=>true,'id'=>$id,'msg'=>'Reorder rule saved.']);
                break;
            case 'delete_rule':
                Database::execute(
                    'DELETE FROM reorder_rules WHERE id=? AND company_id=?',
                    [(int)$_POST['id'], $companyId]
                );
                echo json_encode(['ok'=>true,'msg'=>'Rule deleted.']);
                break;
            case 'create_po':
                $poId = createAutoPo((int)$_POST['item_id'], (int)$_POST['rule_id'], $companyId);
                echo json_encode(['ok'=>true,'po_id'=>$poId,'msg'=>'Draft PO created.']);
                break;
            default:
                throw new Exception('Unknown action.');
        }
    } catch (Exception $e) {
        echo json_encode(['ok'=>false,'msg'=>$e->getMessage()]);
    }
    exit;
}

function saveReorderRule(array $data, int $companyId): int
{
    $id = (int)($data['id'] ?? 0);
    if ($id) {
        Database::execute(
            'UPDATE reorder_rules SET supplier_id=?, warehouse_id=?, reorder_level=?,
             reorder_qty=?, max_stock_level=?, safety_stock=?, lead_time_days=?,
             auto_po=?, is_active=? WHERE id=? AND company_id=?',
            [
                $data['supplier_id']   ?: null,
                $data['warehouse_id']  ?: null,
                (float)$data['reorder_level'],
                (float)$data['reorder_qty'],
                (float)($data['max_stock_level'] ?? 0),
                (float)($data['safety_stock']    ?? 0),
                (int)($data['lead_time_days']    ?? 0),
                (int)($data['auto_po']           ?? 0),
                (int)($data['is_active']         ?? 1),
                $id, $companyId
            ]
        );
        return $id;
    }
    return Database::execute(
        'INSERT INTO reorder_rules
         (company_id, item_id, supplier_id, warehouse_id, reorder_level,
          reorder_qty, max_stock_level, safety_stock, lead_time_days, auto_po, is_active, created_by)
         VALUES (?,?,?,?,?,?,?,?,?,?,?,?)',
        [
            $companyId,
            (int)$data['item_id'],
            $data['supplier_id']   ?: null,
            $data['warehouse_id']  ?: null,
            (float)$data['reorder_level'],
            (float)$data['reorder_qty'],
            (float)($data['max_stock_level'] ?? 0),
            (float)($data['safety_stock']    ?? 0),
            (int)($data['lead_time_days']    ?? 0),
            (int)($data['auto_po']           ?? 0),
            1,
            Auth::id()
        ]
    );
}

function createAutoPo(int $itemId, int $ruleId, int $companyId): int
{
    $rule = Database::fetchOne(
        'SELECT r.*, i.name AS item_name, i.purchase_price, i.code as item_code
         FROM reorder_rules r
         JOIN items i ON i.id = r.item_id
         WHERE r.id=? AND r.company_id=?',
        [$ruleId, $companyId]
    );
    if (!$rule) throw new Exception('Rule not found.');
    if (!$rule['supplier_id']) throw new Exception('No supplier set in reorder rule.');

    $fy = Company::getActiveFiscalYear($companyId);
    if (!$fy) throw new Exception('No active fiscal year.');

    // Generate PO number
    $last = Database::fetchOne(
        'SELECT po_number FROM purchase_orders WHERE company_id=? ORDER BY id DESC LIMIT 1',
        [$companyId]
    );
    $num = 1;
    if ($last && preg_match('/(\d+)$/', $last['po_number'], $m)) {
        $num = (int)($m[1] ?? 0) + 1;
    }
    $poNumber = 'PO-' . date('Ymd') . '-' . str_pad($num, 4, '0', STR_PAD_LEFT);

    $qty   = (float)$rule['reorder_qty'];
    $rate  = (float)$rule['purchase_price'];
    $total = $qty * $rate;

    $pdo = Database::getInstance();
    $pdo->beginTransaction();
    try {
        $poId = Database::execute(
            'INSERT INTO purchase_orders
             (company_id, supplier_id, fiscal_year_id, po_number, po_date,
              expected_date, subtotal, grand_total,
              status, narration, created_by)
             VALUES (?,?,?,?,?,?,?,?,?,?,?)',
            [
                $companyId,
                (int)$rule['supplier_id'],
                $fy['id'],
                $poNumber,
                date('Y-m-d'),
                date('Y-m-d', strtotime('+'.$rule['lead_time_days'].' days')),
                $total, $total,
                'draft',
                'Auto-generated from reorder rule for: ' . $rule['item_name'],
                Auth::id(),
            ]
        );

        Database::execute(
            'INSERT INTO purchase_order_items
             (po_id, item_id, quantity, rate, amount, line_order)
             VALUES (?,?,?,?,?,0)',
            [
                $poId,
                $itemId,
                $qty, $rate, $total,
            ]
        );

        // Update last_po_date on rule
        Database::execute(
            'UPDATE reorder_rules SET last_po_date=CURDATE(), last_checked=NOW() WHERE id=?',
            [$ruleId]
        );

        $pdo->commit();
        return $poId;
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

// ── Page Data ─────────────────────────────────────────────────

// Items below reorder level (the alerts)
$belowReorder = Database::fetchAll(
    'SELECT rr.id AS rule_id, i.id AS item_id, i.code AS item_code, i.name AS item_name,
            rr.reorder_level, rr.reorder_qty, rr.safety_stock,
            rr.lead_time_days, rr.auto_po, rr.last_po_date,
            COALESCE(sb.qty, 0) AS current_stock,
            p.name AS supplier_name,
            w.name AS warehouse_name,
            rr.supplier_id, rr.warehouse_id, rr.max_stock_level,
            (rr.reorder_level - COALESCE(sb.qty,0)) AS shortage
     FROM reorder_rules rr
     JOIN items i ON i.id = rr.item_id
     LEFT JOIN parties p ON p.id = rr.supplier_id
     LEFT JOIN warehouses w ON w.id = rr.warehouse_id
     LEFT JOIN stock_balance sb ON sb.item_id = rr.item_id
          AND (rr.warehouse_id IS NULL OR sb.warehouse_id = rr.warehouse_id)
          AND sb.company_id = rr.company_id
     WHERE rr.company_id = ? AND rr.is_active = 1
       AND COALESCE(sb.qty, 0) <= rr.reorder_level
     ORDER BY shortage DESC',
    [$companyId]
);

// All reorder rules
$allRules = Database::fetchAll(
    'SELECT rr.*, i.code AS item_code, i.name AS item_name,
            p.name AS supplier_name, w.name AS warehouse_name,
            COALESCE(sb.qty, 0) AS current_stock
     FROM reorder_rules rr
     JOIN items i ON i.id = rr.item_id
     LEFT JOIN parties p ON p.id = rr.supplier_id
     LEFT JOIN warehouses w ON w.id = rr.warehouse_id
     LEFT JOIN stock_balance sb ON sb.item_id = rr.item_id
          AND sb.company_id = rr.company_id
          AND (rr.warehouse_id IS NULL OR sb.warehouse_id = rr.warehouse_id)
     WHERE rr.company_id = ?
     ORDER BY i.name',
    [$companyId]
);

$allItems = Database::fetchAll(
    'SELECT id, code, name FROM items WHERE company_id=? AND is_active=1 ORDER BY name',
    [$companyId]
);

$suppliers = Database::fetchAll(
    'SELECT id, name FROM parties WHERE company_id=? AND party_type IN ("supplier", "both") AND is_active=1 ORDER BY name',
    [$companyId]
);

$warehouses = Database::fetchAll(
    'SELECT id, name FROM warehouses WHERE company_id=? AND is_active=1 ORDER BY name',
    [$companyId]
);

include '../../../templates/header.php';
?>

<div class="page-header d-flex justify-content-between">
    <h1><i class="fas fa-triangle-exclamation text-warning"></i> Reorder Level Management</h1>
    <button class="btn btn-primary" onclick="openRuleModal()">
        <i class="fas fa-plus"></i> Add Reorder Rule
    </button>
</div>

<!-- Alert Banner -->
<?php if (!empty($belowReorder)): ?>
<div class="alert alert-danger d-flex align-items-start gap-3 mb-3">
    <i class="fas fa-bell fa-lg mt-1"></i>
    <div>
        <strong><?= count($belowReorder) ?> item(s) below reorder level!</strong>
        <div class="mt-1">
            <?php foreach (array_slice($belowReorder, 0, 5) as $b): ?>
            <span class="badge bg-danger me-1">
                <?= htmlspecialchars($b['item_name']) ?>
                (Stock: <?= number_format($b['current_stock'], 2) ?>,
                Level: <?= number_format($b['reorder_level'], 2) ?>)
            </span>
            <?php endforeach; ?>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Stats -->
<div class="row g-3 mb-3">
    <div class="col-md-4">
        <div class="summary-card red">
            <div class="label">Below Reorder Level</div>
            <div class="value"><?= count($belowReorder) ?></div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="summary-card blue">
            <div class="label">Total Reorder Rules</div>
            <div class="value"><?= count($allRules) ?></div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="summary-card">
            <div class="label">Auto-PO Rules</div>
            <div class="value"><?= count(array_filter($allRules, fn($r) => $r['auto_po'])) ?></div>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header bg-dark text-white">
        <ul class="nav nav-tabs card-header-tabs" id="reorderTabs">
            <li class="nav-item">
                <a class="nav-link text-white active" href="#alerts" data-bs-toggle="tab">
                    <i class="fas fa-bell"></i> Alerts
                    <span class="badge bg-danger ms-1"><?= count($belowReorder) ?></span>
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link text-white" href="#rules" data-bs-toggle="tab">
                    <i class="fas fa-list"></i> All Rules
                </a>
            </li>
        </ul>
    </div>
    <div class="card-body p-0">
        <div class="tab-content">
            <!-- Alerts Tab -->
            <div class="tab-pane fade show active" id="alerts">
                <?php if (empty($belowReorder)): ?>
                <div class="text-center py-5">
                    <i class="fas fa-check-circle fa-3x text-success mb-3"></i>
                    <h5 class="text-success">All items are above reorder levels!</h5>
                </div>
                <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead class="table-dark">
                            <tr>
                                <th>Item</th>
                                <th>Supplier</th>
                                <th class="text-end">Current Stock</th>
                                <th class="text-end">Reorder Level</th>
                                <th class="text-end">Order Qty</th>
                                <th class="text-center">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($belowReorder as $item): ?>
                            <tr class="<?= $item['current_stock'] <= 0 ? 'table-danger' : 'table-warning' ?>">
                                <td>
                                    <strong><?= htmlspecialchars($item['item_name']) ?></strong>
                                    <br><small class="text-muted"><?= htmlspecialchars($item['item_code']) ?></small>
                                </td>
                                <td><?= htmlspecialchars($item['supplier_name'] ?? '-') ?></td>
                                <td class="text-end fw-bold"><?= number_format($item['current_stock'], 2) ?></td>
                                <td class="text-end"><?= number_format($item['reorder_level'], 2) ?></td>
                                <td class="text-end text-primary"><?= number_format($item['reorder_qty'], 2) ?></td>
                                <td class="text-center">
                                    <?php if ($item['supplier_id']): ?>
                                    <button class="btn btn-sm btn-success" onclick="createPO(<?= $item['item_id'] ?>, <?= $item['rule_id'] ?>)">
                                        <i class="fas fa-shopping-cart"></i> Create PO
                                    </button>
                                    <?php else: ?>
                                    <a href="../../purchase/orders/create.php" class="btn btn-sm btn-outline-primary">
                                        <i class="fas fa-plus"></i> Add Supplier First
                                    </a>
                                    <?php endif; ?>
                                 </td
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php endif; ?>
            </div>

            <!-- Rules Tab -->
            <div class="tab-pane fade" id="rules">
                <?php if (empty($allRules)): ?>
                <div class="text-center py-5">
                    <i class="fas fa-cogs fa-3x text-muted mb-3"></i>
                    <h5>No reorder rules configured</h5>
                    <button class="btn btn-primary mt-2" onclick="openRuleModal()">Add your first rule →</button>
                </div>
                <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead class="table-dark">
                            <tr>
                                <th>Item</th>
                                <th>Supplier</th>
                                <th class="text-end">Current Stock</th>
                                <th class="text-end">Reorder Level</th>
                                <th class="text-end">Order Qty</th>
                                <th class="text-center">Auto PO</th>
                                <th class="text-center">Status</th>
                                <th class="text-center">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($allRules as $rule): ?>
                            <tr>
                                <td>
                                    <strong><?= htmlspecialchars($rule['item_name']) ?></strong>
                                    <br><small class="text-muted"><?= htmlspecialchars($rule['item_code']) ?></small>
                                </td
                                <td><?= htmlspecialchars($rule['supplier_name'] ?? '-') ?> </td
                                <td class="text-end"><?= number_format($rule['current_stock'], 2) ?> </td
                                <td class="text-end"><?= number_format($rule['reorder_level'], 2) ?> </td
                                <td class="text-end"><?= number_format($rule['reorder_qty'], 2) ?> </td
                                <td class="text-center">
                                    <?= $rule['auto_po'] ? '<span class="badge bg-success">Yes</span>' : '<span class="badge bg-secondary">No</span>' ?>
                                 </td
                                <td class="text-center">
                                    <?= $rule['is_active'] ? '<span class="badge bg-success">Active</span>' : '<span class="badge bg-danger">Inactive</span>' ?>
                                 </td
                                <td class="text-center">
                                    <button class="btn btn-xs btn-outline-primary" onclick='editRule(<?= htmlspecialchars(json_encode($rule)) ?>)'>
                                        <i class="fas fa-edit"></i>
                                    </button>
                                    <button class="btn btn-xs btn-outline-danger" onclick="deleteRule(<?= $rule['id'] ?>)">
                                        <i class="fas fa-trash"></i>
                                    </button>
                                 </td
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Reorder Rule Modal -->
<div class="modal fade" id="ruleModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Reorder Rule</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="rule_id">
                <div class="mb-3">
                    <label class="form-label">Item <span class="text-danger">*</span></label>
                    <select id="rule_item_id" class="form-select">
                        <option value="">Select item...</option>
                        <?php foreach ($allItems as $i): ?>
                        <option value="<?= $i['id'] ?>"><?= htmlspecialchars($i['code'] . ' - ' . $i['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label">Preferred Supplier</label>
                    <select id="rule_supplier_id" class="form-select">
                        <option value="">-- Select Supplier --</option>
                        <?php foreach ($suppliers as $s): ?>
                        <option value="<?= $s['id'] ?>"><?= htmlspecialchars($s['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label">Lead Time (days)</label>
                    <input type="number" id="rule_lead_time" class="form-control" value="0">
                </div>
                <div class="row">
                    <div class="col-md-6">
                        <label class="form-label">Reorder Level</label>
                        <input type="number" id="rule_reorder_level" class="form-control" step="0.01" value="0">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Reorder Quantity</label>
                        <input type="number" id="rule_reorder_qty" class="form-control" step="0.01" value="0">
                    </div>
                </div>
                <div class="form-check mt-3">
                    <input class="form-check-input" type="checkbox" id="rule_auto_po">
                    <label class="form-check-label" for="rule_auto_po">Auto-create Purchase Order</label>
                </div>
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" id="rule_active" checked>
                    <label class="form-check-label" for="rule_active">Active</label>
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button class="btn btn-primary" onclick="saveRule()">Save Rule</button>
            </div>
        </div>
    </div>
</div>

let ruleModal;
document.addEventListener('DOMContentLoaded', () => {
    ruleModal = new bootstrap.Modal(document.getElementById('ruleModal'));
});

function openRuleModal() {
    document.getElementById('rule_id').value = '';
    document.getElementById('rule_item_id').value = '';
    document.getElementById('rule_supplier_id').value = '';
    document.getElementById('rule_lead_time').value = '0';
    document.getElementById('rule_reorder_level').value = '0';
    document.getElementById('rule_reorder_qty').value = '0';
    document.getElementById('rule_auto_po').checked = false;
    document.getElementById('rule_active').checked = true;
    ruleModal.show();
}

function editRule(rule) {
    document.getElementById('rule_id').value = rule.id;
    document.getElementById('rule_item_id').value = rule.item_id;
    document.getElementById('rule_supplier_id').value = rule.supplier_id || '';
    document.getElementById('rule_lead_time').value = rule.lead_time_days;
    document.getElementById('rule_reorder_level').value = rule.reorder_level;
    document.getElementById('rule_reorder_qty').value = rule.reorder_qty;
    document.getElementById('rule_auto_po').checked = rule.auto_po == 1;
    document.getElementById('rule_active').checked = rule.is_active == 1;
    ruleModal.show();
}

function saveRule() {
    const itemId = document.getElementById('rule_item_id').value;
    if (!itemId) {
        alert('Please select an item');
        return;
    }
    
    const formData = new URLSearchParams();
    formData.append('action', 'save_rule');
    formData.append('id', document.getElementById('rule_id').value);
    formData.append('item_id', itemId);
    formData.append('supplier_id', document.getElementById('rule_supplier_id').value);
    formData.append('lead_time_days', document.getElementById('rule_lead_time').value);
    formData.append('reorder_level', document.getElementById('rule_reorder_level').value);
    formData.append('reorder_qty', document.getElementById('rule_reorder_qty').value);
    formData.append('auto_po', document.getElementById('rule_auto_po').checked ? 1 : 0);
    formData.append('is_active', document.getElementById('rule_active').checked ? 1 : 0);
    
    fetch('', { method: 'POST', body: formData })
        .then(r => r.json())
        .then(res => {
            alert(res.msg);
            if (res.ok) {
                ruleModal.hide();
                location.reload();
            }
        });
}

function deleteRule(id) {
    if (!confirm('Delete this reorder rule?')) return;
    
    const formData = new URLSearchParams();
    formData.append('action', 'delete_rule');
    formData.append('id', id);
    
    fetch('', { method: 'POST', body: formData })
        .then(r => r.json())
        .then(res => {
            alert(res.msg);
            if (res.ok) location.reload();
        });
}

function createPO(itemId, ruleId) {
    if (!confirm('Create a purchase order for this item?')) return;
    
    const formData = new URLSearchParams();
    formData.append('action', 'create_po');
    formData.append('item_id', itemId);
    formData.append('rule_id', ruleId);
    
    fetch('', { method: 'POST', body: formData })
        .then(r => r.json())
        .then(res => {
            alert(res.msg);
            if (res.ok && res.po_id) {
                window.location.href = '../../purchase/orders/view.php?id=' + res.po_id;
            }
        });
}
</script>

<?php include '../../../templates/footer.php'; ?>