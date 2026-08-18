<?php
/**
 * modules/purchase/orders/create.php
 * Create New Purchase Order
 */
require_once '../../../config/config.php';
require_once '../../../core/Database.php';
require_once '../../../core/Auth.php';
require_once '../../../core/Currency.php';

Auth::check();
$companyId = Auth::companyId();
$pageTitle = 'Create Purchase Order';

// Get suppliers
$suppliers = Database::fetchAll(
    "SELECT id, code, name FROM parties WHERE company_id = ? AND party_type IN ('supplier', 'both') AND is_active = 1 ORDER BY name",
    [$companyId]
);

// Get items
$items = Database::fetchAll(
    "SELECT id, code, name, purchase_price FROM items WHERE company_id = ? AND is_active = 1 ORDER BY name",
    [$companyId]
);

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        // Generate PO number
        $poNumber = 'PO-' . date('Ymd') . '-' . rand(100, 999);
        
        // Calculate totals
        $subtotal = 0;
        $items_data = [];
        
        if (isset($_POST['item_id']) && is_array($_POST['item_id'])) {
            foreach ($_POST['item_id'] as $i => $itemId) {
                if (empty($itemId)) continue;
                
                $qty = (float)($_POST['qty'][$i] ?? 0);
                $rate = (float)($_POST['rate'][$i] ?? 0);
                
                if ($qty <= 0 || $rate <= 0) continue;
                
                $amount = $qty * $rate;
                $subtotal += $amount;
                
                $items_data[] = [
                    'item_id' => $itemId,
                    'qty' => $qty,
                    'rate' => $rate,
                    'amount' => $amount
                ];
            }
        }
        
        if (empty($items_data)) {
            throw new Exception('Please add at least one item.');
        }
        
        $grandTotal = $subtotal;
        
        // Insert purchase order
        $stmt = Database::execute(
            "INSERT INTO purchase_orders 
             (company_id, supplier_id, po_number, po_date, subtotal, grand_total, status, created_by)
             VALUES (?, ?, ?, ?, ?, ?, 'draft', ?)",
            [
                $companyId,
                $_POST['supplier_id'],
                $poNumber,
                $_POST['po_date'],
                $subtotal,
                $grandTotal,
                Auth::id()
            ]
        );
        
        $poId = Database::getInstance()->lastInsertId();
        
        // Insert PO items
        foreach ($items_data as $item) {
            Database::execute(
                "INSERT INTO purchase_order_items 
                 (po_id, item_id, quantity, rate, amount)
                 VALUES (?, ?, ?, ?, ?)",
                [
                    $poId,
                    $item['item_id'],
                    $item['qty'],
                    $item['rate'],
                    $item['amount']
                ]
            );
        }
        
        $_SESSION['success'] = "Purchase Order $poNumber created successfully!";
        header("Location: index.php");
        exit;
        
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}

include '../../../templates/header.php';
?>

<div class="page-header d-flex justify-content-between">
    <h1><i class="fas fa-plus-circle text-primary"></i> Create Purchase Order</h1>
    <a href="index.php" class="btn btn-secondary">
        <i class="fas fa-arrow-left"></i> Back to List
    </a>
</div>

<?php if (isset($error)): ?>
<div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
<?php endif; ?>

<?php if (empty($suppliers)): ?>
<div class="alert alert-warning">
    No suppliers found. Please <a href="../../suppliers/index.php">add suppliers</a> first.
</div>
<?php elseif (empty($items)): ?>
<div class="alert alert-warning">
    No items found. Please <a href="../../items/index.php">add items</a> first.
</div>
<?php else: ?>

<div class="card">
    <div class="card-body">
        <form method="POST" action="" id="poForm">
            <div class="row g-3 mb-4">
                <div class="col-md-5">
                    <label class="form-label">Supplier <span class="text-danger">*</span></label>
                    <select name="supplier_id" class="form-select" required>
                        <option value="">-- Select Supplier --</option>
                        <?php foreach ($suppliers as $s): ?>
                        <option value="<?= $s['id'] ?>"><?= htmlspecialchars($s['code'] . ' - ' . $s['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label">PO Date <span class="text-danger">*</span></label>
                    <input type="date" name="po_date" class="form-control" value="<?= date('Y-m-d') ?>" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Notes</label>
                    <input type="text" name="notes" class="form-control" placeholder="Optional notes">
                </div>
            </div>
            
            <!-- Items Table -->
            <div class="card mb-3">
                <div class="card-header bg-success text-white d-flex justify-content-between">
                    <h5 class="mb-0"><i class="fas fa-list"></i> Items</h5>
                    <button type="button" class="btn btn-sm btn-light" onclick="addRow()">
                        <i class="fas fa-plus"></i> Add Item
                    </button>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-bordered mb-0" id="itemsTable">
                            <thead class="table-light">
                                <tr>
                                    <th style="width:40%">Item</th>
                                    <th style="width:20%">Quantity</th>
                                    <th style="width:20%">Rate</th>
                                    <th style="width:15%">Amount</th>
                                    <th style="width:5%"></th>
                                </tr>
                            </thead>
                            <tbody id="itemsBody">
                                <tr class="item-row">
                                    <td class="align-middle">
                                        <select name="item_id[]" class="form-select form-select-sm item-select" required>
                                            <option value="">-- Select Item --</option>
                                            <?php foreach ($items as $item): ?>
                                            <option value="<?= $item['id'] ?>" data-price="<?= $item['purchase_price'] ?>">
                                                <?= htmlspecialchars($item['code'] . ' - ' . $item['name']) ?>
                                            </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </td>
                                    <td class="align-middle">
                                        <input type="number" name="qty[]" class="form-control form-control-sm qty" value="1" step="0.01" min="0.01">
                                    </td>
                                    <td class="align-middle">
                                        <input type="number" name="rate[]" class="form-control form-control-sm rate" value="0" step="0.01" min="0">
                                    </td>
                                    <td class="align-middle">
                                        <input type="text" class="form-control form-control-sm amount text-end fw-bold" readonly>
                                    </td>
                                    <td class="text-center align-middle">
                                        <button type="button" class="btn btn-sm btn-outline-danger" onclick="removeRow(this)">
                                            <i class="fas fa-trash"></i>
                                        </button>
                                    </td>
                                </tr>
                            </tbody>
                            <tfoot class="table-dark">
                                <tr>
                                    <td colspan="3" class="text-end fw-bold">Grand Total</td>
                                    <td class="text-end fw-bold" id="grandTotal">0.00</td>
                                    <td></td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>
            </div>
            
            <div class="text-end">
                <button type="submit" class="btn btn-primary btn-lg">
                    <i class="fas fa-save"></i> Create Purchase Order
                </button>
                <a href="index.php" class="btn btn-secondary btn-lg">Cancel</a>
            </div>
        </form>
    </div>
</div>

<script>
function calculateRow(row) {
    const qty = parseFloat(row.querySelector('.qty').value) || 0;
    const rate = parseFloat(row.querySelector('.rate').value) || 0;
    const amount = qty * rate;
    
    row.querySelector('.amount').value = amount.toFixed(2);
    calculateTotal();
}

function calculateTotal() {
    let total = 0;
    document.querySelectorAll('.amount').forEach(input => {
        total += parseFloat(input.value) || 0;
    });
    document.getElementById('grandTotal').innerHTML = total.toFixed(2);
}

function addRow() {
    const tbody = document.getElementById('itemsBody');
    const originalRow = document.querySelector('.item-row');
    const newRow = originalRow.cloneNode(true);
    
    // Clear values in new row
    newRow.querySelector('.item-select').value = '';
    newRow.querySelector('.qty').value = '1';
    newRow.querySelector('.rate').value = '0';
    newRow.querySelector('.amount').value = '0.00';
    
    // Add event listeners
    newRow.querySelector('.item-select').addEventListener('change', function() {
        const price = this.options[this.selectedIndex]?.dataset.price || 0;
        newRow.querySelector('.rate').value = price;
        calculateRow(newRow);
    });
    newRow.querySelector('.qty').addEventListener('input', () => calculateRow(newRow));
    newRow.querySelector('.rate').addEventListener('input', () => calculateRow(newRow));
    
    tbody.appendChild(newRow);
}

function removeRow(btn) {
    const rows = document.querySelectorAll('.item-row');
    if (rows.length <= 1) {
        alert('At least one item is required.');
        return;
    }
    btn.closest('.item-row').remove();
    calculateTotal();
}

// Initialize event listeners for existing row
document.addEventListener('DOMContentLoaded', function() {
    const firstRow = document.querySelector('.item-row');
    if (firstRow) {
        firstRow.querySelector('.item-select').addEventListener('change', function() {
            const price = this.options[this.selectedIndex]?.dataset.price || 0;
            firstRow.querySelector('.rate').value = price;
            calculateRow(firstRow);
        });
        firstRow.querySelector('.qty').addEventListener('input', () => calculateRow(firstRow));
        firstRow.querySelector('.rate').addEventListener('input', () => calculateRow(firstRow));
    }
});
</script>

<?php endif; ?>

<?php include '../../../templates/footer.php'; ?>