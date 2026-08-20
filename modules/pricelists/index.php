<?php
/**
 * modules/pricelists/index.php
 * Price List Management
 */
require_once '../../config/config.php';
Auth::check();
$companyId = Auth::companyId();
$pageTitle = 'Price Lists';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    $action = $_POST['action'] ?? '';
    if ($action === 'save') {
        try {
            $id       = (int)($_POST['id'] ?? 0);
            $name     = trim($_POST['name'] ?? '');
            $type     = $_POST['price_type'] ?? 'sales';
            $discount = (float)($_POST['discount_pct'] ?? 0);
            $isActive = (int)($_POST['is_active'] ?? 1);
            if (!$name) throw new Exception('Name is required.');
            if ($id) {
                Database::execute("UPDATE price_lists SET name=?, price_type=?, discount_pct=?, is_active=? WHERE id=? AND company_id=?",
                    [$name,$type,$discount,$isActive,$id,$companyId]);
            } else {
                Database::execute("INSERT INTO price_lists (company_id,name,price_type,discount_pct,is_active) VALUES (?,?,?,?,?)",
                    [$companyId,$name,$type,$discount,$isActive]);
            }
            echo json_encode(['ok'=>true,'msg'=>'Price list saved.']);
        } catch (Exception $e) { echo json_encode(['ok'=>false,'msg'=>$e->getMessage()]); }
        exit;
    }
    echo json_encode(['ok'=>false,'msg'=>'Unknown action.']); exit;
}

try {
    $priceLists = Database::fetchAll("SELECT * FROM price_lists WHERE company_id=? ORDER BY name", [$companyId]);
} catch (Exception $e) { $priceLists = []; }

include BASE_PATH . 'templates/header.php';
?>

<div class="page-header">
    <h1><i class="fas fa-tags me-2"></i>Price Lists</h1>
    <button class="btn btn-primary" onclick="openModal(0)"><i class="fas fa-plus me-1"></i>New Price List</button>
</div>

<div class="card">
    <div class="table-responsive">
        <table class="stmt-table">
            <thead><tr><th>#</th><th>Name</th><th>Type</th><th>Discount %</th><th>Status</th><th>Actions</th></tr></thead>
            <tbody>
                <?php if (empty($priceLists)): ?>
                <tr><td colspan="6" class="text-center text-muted py-4">No price lists. <a href="#" onclick="openModal(0)">Create first →</a></td></tr>
                <?php else: foreach ($priceLists as $i => $pl): ?>
                <tr>
                    <td><?= $i+1 ?></td>
                    <td class="fw-semibold"><?= htmlspecialchars($pl['name']) ?></td>
                    <td><span class="badge bg-info text-dark"><?= ucfirst($pl['price_type']??'sales') ?></span></td>
                    <td><?= number_format((float)($pl['discount_pct']??0),2) ?>%</td>
                    <td><span class="badge bg-<?= $pl['is_active']?'success':'secondary' ?>"><?= $pl['is_active']?'Active':'Inactive' ?></span></td>
                    <td>
                        <button class="btn btn-xs btn-outline-primary" onclick="openModal(<?= $pl['id'] ?>,<?= htmlspecialchars(json_encode($pl),ENT_QUOTES) ?>)"><i class="fas fa-edit"></i></button>
                    </td>
                </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="modal fade" id="plModal" tabindex="-1">
    <div class="modal-dialog"><div class="modal-content">
        <div class="modal-header"><h5 class="modal-title" id="plTitle">New Price List</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body">
            <form id="plForm">
                <input type="hidden" id="plId" name="id" value="0"><input type="hidden" name="action" value="save">
                <div class="mb-2"><label class="form-label small">Name *</label><input type="text" name="name" id="plName" class="form-control form-control-sm" required></div>
                <div class="mb-2"><label class="form-label small">Type</label>
                    <select name="price_type" id="plType" class="form-select form-select-sm">
                        <option value="sales">Sales</option><option value="purchase">Purchase</option>
                    </select>
                </div>
                <div class="mb-2"><label class="form-label small">Default Discount %</label><input type="number" name="discount_pct" id="plDisc" class="form-control form-control-sm" step="0.01" value="0"></div>
                <div class="form-check"><input type="checkbox" name="is_active" id="plActive" class="form-check-input" value="1" checked><label class="form-check-label small" for="plActive">Active</label></div>
            </form>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
            <button type="button" class="btn btn-primary btn-sm" onclick="savePL()">Save</button>
        </div>
    </div></div>
</div>

let plModal;
document.addEventListener('DOMContentLoaded', () => {
    plModal = new bootstrap.Modal(document.getElementById('plModal'));
});
function openModal(id,d=null) {
    document.getElementById('plId').value = id||0;
    document.getElementById('plName').value = d?.name||'';
    document.getElementById('plType').value = d?.price_type||'sales';
    document.getElementById('plDisc').value = d?.discount_pct||0;
    document.getElementById('plActive').checked = d?!!parseInt(d.is_active):true;
    document.getElementById('plTitle').textContent = id?'Edit Price List':'New Price List';
    plModal.show();
}
function savePL() {
    const fd=new FormData(document.getElementById('plForm'));
    fd.set('is_active',document.getElementById('plActive').checked?1:0);
    fetch('',{method:'POST',body:fd}).then(r=>r.json()).then(d=>{
        if(d.ok){alert(d.msg);plModal.hide();location.reload();}else alert(d.msg);
    });
}
</script>

<?php include BASE_PATH . 'templates/footer.php'; ?>
