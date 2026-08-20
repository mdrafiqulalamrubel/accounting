<?php
/**
 * modules/items/categories.php
 * Item Categories Management
 */
require_once '../../config/config.php';
Auth::check();
$companyId = Auth::companyId();
$pageTitle = 'Item Categories';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    $action = $_POST['action'] ?? '';

    if ($action === 'save') {
        try {
            $id       = (int)($_POST['id'] ?? 0);
            $name     = trim($_POST['name'] ?? '');
            $parent   = (int)($_POST['parent_id'] ?? 0);
            $code     = trim($_POST['code'] ?? '');
            $desc     = trim($_POST['description'] ?? '');
            $isActive = (int)($_POST['is_active'] ?? 1);

            if (!$name) throw new Exception('Category name is required.');

            if ($id) {
                Database::execute(
                    "UPDATE item_categories SET name=?, parent_id=?, code=?, description=?, is_active=? WHERE id=? AND company_id=?",
                    [$name, $parent ?: null, $code, $desc, $isActive, $id, $companyId]
                );
            } else {
                Database::execute(
                    "INSERT INTO item_categories (company_id, name, parent_id, code, description, is_active) VALUES (?,?,?,?,?,?)",
                    [$companyId, $name, $parent ?: null, $code, $desc, $isActive]
                );
            }
            echo json_encode(['ok' => true, 'msg' => 'Category saved.']);
        } catch (Exception $e) {
            echo json_encode(['ok' => false, 'msg' => $e->getMessage()]);
        }
        exit;
    }

    if ($action === 'delete') {
        try {
            $id   = (int)($_POST['id'] ?? 0);
            $used = Database::fetchOne("SELECT COUNT(*) AS cnt FROM items WHERE category_id=? AND company_id=?", [$id, $companyId])['cnt'] ?? 0;
            if ($used > 0) throw new Exception("Cannot delete — $used items use this category.");
            Database::execute("DELETE FROM item_categories WHERE id=? AND company_id=?", [$id, $companyId]);
            echo json_encode(['ok' => true, 'msg' => 'Category deleted.']);
        } catch (Exception $e) {
            echo json_encode(['ok' => false, 'msg' => $e->getMessage()]);
        }
        exit;
    }
    echo json_encode(['ok' => false, 'msg' => 'Unknown action.']); exit;
}

try {
    $categories = Database::fetchAll(
        "SELECT c.*, p.name AS parent_name,
                (SELECT COUNT(*) FROM items i WHERE i.category_id=c.id AND i.company_id=c.company_id) AS item_count
         FROM item_categories c
         LEFT JOIN item_categories p ON p.id = c.parent_id
         WHERE c.company_id=? ORDER BY p.name, c.name",
        [$companyId]
    );
    $parentCategories = Database::fetchAll(
        "SELECT id, name FROM item_categories WHERE company_id=? AND parent_id IS NULL ORDER BY name",
        [$companyId]
    );
} catch (Exception $e) {
    $categories = [];
    $parentCategories = [];
}

include BASE_PATH . 'templates/header.php';
?>

<div class="page-header">
    <h1><i class="fas fa-folder-tree me-2"></i>Item Categories</h1>
    <button class="btn btn-primary" onclick="openModal(0)">
        <i class="fas fa-plus me-1"></i>New Category
    </button>
</div>

<div class="card">
    <div class="table-responsive">
        <table class="stmt-table">
            <thead>
                <tr>
                    <th>#</th>
                    <th>Category Name</th>
                    <th>Code</th>
                    <th>Parent Category</th>
                    <th>Description</th>
                    <th>Items</th>
                    <th>Status</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($categories)): ?>
                <tr>
                    <td colspan="8" class="text-center text-muted py-5">
                        <i class="fas fa-folder-tree fa-2x mb-2 d-block"></i>
                        No categories yet. <a href="#" onclick="openModal(0)">Create first category →</a>
                    </td>
                </tr>
                <?php else: ?>
                <?php foreach ($categories as $i => $cat): ?>
                <tr>
                    <td class="text-muted small"><?= $i+1 ?></td>
                    <td>
                        <?php if ($cat['parent_id']): ?>
                        <span class="text-muted me-1">↳</span>
                        <?php endif; ?>
                        <span class="fw-semibold"><?= htmlspecialchars($cat['name']) ?></span>
                    </td>
                    <td><code><?= htmlspecialchars($cat['code'] ?? '—') ?></code></td>
                    <td><?= htmlspecialchars($cat['parent_name'] ?? '—') ?></td>
                    <td class="small text-muted"><?= htmlspecialchars(substr($cat['description']??'',0,50)) ?></td>
                    <td>
                        <a href="<?= BASE_URL ?>modules/items/index.php?category_id=<?= $cat['id'] ?>" class="badge bg-info text-dark text-decoration-none">
                            <?= $cat['item_count'] ?> items
                        </a>
                    </td>
                    <td>
                        <span class="badge bg-<?= $cat['is_active'] ? 'success':'secondary' ?>">
                            <?= $cat['is_active'] ? 'Active':'Inactive' ?>
                        </span>
                    </td>
                    <td>
                        <button class="btn btn-xs btn-outline-primary"
                                onclick="openModal(<?= $cat['id'] ?>, <?= htmlspecialchars(json_encode($cat), ENT_QUOTES) ?>)">
                            <i class="fas fa-edit"></i>
                        </button>
                        <?php if ($cat['item_count'] == 0): ?>
                        <button class="btn btn-xs btn-outline-danger" onclick="delCat(<?= $cat['id'] ?>)">
                            <i class="fas fa-trash"></i>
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

<!-- Modal -->
<div class="modal fade" id="catModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="catTitle">New Category</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <form id="catForm">
                    <input type="hidden" id="catId" name="id" value="0">
                    <input type="hidden" name="action" value="save">
                    <div class="mb-3">
                        <label class="form-label small">Category Name <span class="text-danger">*</span></label>
                        <input type="text" name="name" id="catName" class="form-control form-control-sm" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small">Code / Short Name</label>
                        <input type="text" name="code" id="catCode" class="form-control form-control-sm"
                               placeholder="e.g. ELEC, FURN">
                    </div>
                    <div class="mb-3">
                        <label class="form-label small">Parent Category</label>
                        <select name="parent_id" id="catParent" class="form-select form-select-sm">
                            <option value="">— Top Level —</option>
                            <?php foreach ($parentCategories as $pc): ?>
                            <option value="<?= $pc['id'] ?>"><?= htmlspecialchars($pc['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small">Description</label>
                        <textarea name="description" id="catDesc" class="form-control form-control-sm" rows="2"></textarea>
                    </div>
                    <div class="form-check">
                        <input type="checkbox" name="is_active" id="catActive" class="form-check-input" value="1" checked>
                        <label class="form-check-label small" for="catActive">Active</label>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary btn-sm" onclick="saveCat()">Save Category</button>
            </div>
        </div>
    </div>
</div>

let catModal;
document.addEventListener('DOMContentLoaded', () => {
    catModal = new bootstrap.Modal(document.getElementById('catModal'));
});

function openModal(id, data=null) {
    document.getElementById('catId').value     = id||0;
    document.getElementById('catName').value   = data?.name||'';
    document.getElementById('catCode').value   = data?.code||'';
    document.getElementById('catParent').value = data?.parent_id||'';
    document.getElementById('catDesc').value   = data?.description||'';
    document.getElementById('catActive').checked = data ? !!parseInt(data.is_active) : true;
    document.getElementById('catTitle').textContent = id ? 'Edit Category' : 'New Category';
    catModal.show();
}

function saveCat() {
    const fd = new FormData(document.getElementById('catForm'));
    fd.set('is_active', document.getElementById('catActive').checked ? 1 : 0);
    fetch('', {method:'POST', body:fd})
        .then(r=>r.json()).then(d=>{
            if (d.ok) { alert(d.msg); catModal.hide(); location.reload(); }
            else alert('Error: ' + d.msg);
        });
}

function delCat(id) {
    if (!confirm('Delete this category?')) return;
    const fd = new FormData();
    fd.append('action','delete'); fd.append('id',id);
    fetch('', {method:'POST', body:fd})
        .then(r=>r.json()).then(d=>{
            if (d.ok) { alert(d.msg); location.reload(); }
            else alert('Error: ' + d.msg);
        });
}
</script>

<?php include BASE_PATH . 'templates/footer.php'; ?>
