<?php
/**
 * modules/inventory/barcode.php — Barcode Generator & Label Printer
 */
require_once '../../config/config.php';
Auth::check();
$companyId = Auth::companyId();
$pageTitle = 'Barcode Generator';

// AJAX: get item details by ID or barcode
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    $action = $_POST['action'] ?? '';

    if ($action === 'lookup') {
        $q = trim($_POST['query'] ?? '');
        $item = Database::fetchOne(
            'SELECT i.id, i.code, i.name, i.barcode, i.sales_price, i.mrp,
                    u.symbol AS unit_symbol, ic.name AS category_name
             FROM items i
             LEFT JOIN units u ON u.id=i.unit_id
             LEFT JOIN item_categories ic ON ic.id=i.category_id
             WHERE i.company_id=? AND i.is_active=1
               AND (i.barcode=? OR i.code=? OR i.id=?)
             LIMIT 1',
            [$companyId, $q, $q, (int)$q]
        );
        echo json_encode($item ?: ['ok' => false, 'msg' => 'Item not found.']);
        exit;
    }
    if ($action === 'assign_barcode') {
        $itemId  = (int)$_POST['item_id'];
        $barcode = trim($_POST['barcode']);
        // Check uniqueness
        $exists = Database::fetchOne(
            'SELECT id FROM items WHERE barcode=? AND company_id=? AND id!=?',
            [$barcode, $companyId, $itemId]
        );
        if ($exists) {
            echo json_encode(['ok'=>false,'msg'=>'Barcode already assigned to another item.']);
        } else {
            Database::execute('UPDATE items SET barcode=? WHERE id=? AND company_id=?', [$barcode,$itemId,$companyId]);
            echo json_encode(['ok'=>true,'msg'=>'Barcode assigned.']);
        }
        exit;
    }

    echo json_encode(['ok'=>false,'msg'=>'Unknown action.']); exit;
}

$items = Database::fetchAll(
    'SELECT i.id, i.code, i.name, i.barcode, i.sales_price, i.mrp
     FROM items i WHERE i.company_id=? AND i.is_active=1 ORDER BY i.name',
    [$companyId]
);
$company = Company::getCurrent();

include '../../templates/header.php';
?>

<div class="page-header">
    <h1><i class="fas fa-barcode me-2 text-dark"></i>Barcode Generator & Label Printer</h1>
</div>

<div class="row g-3">
    <!-- Left: Item Selector -->
    <div class="col-md-4">
        <div class="card h-100">
            <div class="card-header"><strong>Select Item</strong></div>
            <div class="card-body">
                <!-- Scan or Search -->
                <div class="mb-3">
                    <label class="form-label small">Scan / Search</label>
                    <div class="input-group input-group-sm">
                        <input type="text" id="bcSearch" class="form-control"
                               placeholder="Scan barcode or type item code...">
                        <button class="btn btn-primary" onclick="lookupItem()">
                            <i class="fas fa-search"></i>
                        </button>
                    </div>
                </div>

                <!-- Or pick from list -->
                <div class="mb-3">
                    <label class="form-label small">Or pick from list</label>
                    <select id="itemPick" class="form-select form-select-sm"
                            onchange="loadItemById(this.value)">
                        <option value="">— Select Item —</option>
                        <?php foreach ($items as $it): ?>
                        <option value="<?= $it['id'] ?>"><?= htmlspecialchars($it['code'].' — '.$it['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- Item Details Panel -->
                <div id="itemPanel" style="display:none" class="border rounded p-3 bg-light">
                    <input type="hidden" id="selItemId">
                    <div class="fw-bold mb-1" id="selItemName"></div>
                    <div class="text-muted small mb-2" id="selItemCode"></div>
                    <div class="mb-2">
                        <label class="form-label small mb-1">Barcode</label>
                        <div class="input-group input-group-sm">
                            <input type="text" id="selBarcode" class="form-control">
                            <button class="btn btn-outline-secondary" onclick="autoBarcode()">Auto</button>
                            <button class="btn btn-outline-success" onclick="assignBarcode()">Assign</button>
                        </div>
                    </div>
                    <div class="row g-2">
                        <div class="col-6">
                            <label class="form-label small mb-1">Price Label</label>
                            <input type="number" id="labelPrice" class="form-control form-control-sm"
                                   placeholder="Sales Price">
                        </div>
                        <div class="col-6">
                            <label class="form-label small mb-1">MRP</label>
                            <input type="number" id="labelMrp" class="form-control form-control-sm"
                                   placeholder="MRP">
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Middle: Label Config -->
    <div class="col-md-4">
        <div class="card">
            <div class="card-header"><strong>Label Settings</strong></div>
            <div class="card-body">
                <div class="row g-2">
                    <div class="col-6">
                        <label class="form-label small">Barcode Type</label>
                        <select id="bcType" class="form-select form-select-sm">
                            <option value="CODE128">Code 128</option>
                            <option value="EAN13">EAN-13</option>
                            <option value="CODE39">Code 39</option>
                            <option value="UPC">UPC-A</option>
                            <option value="ITF14">ITF-14</option>
                        </select>
                    </div>
                    <div class="col-6">
                        <label class="form-label small">Labels per Row</label>
                        <select id="labelsPerRow" class="form-select form-select-sm">
                            <option value="1">1</option>
                            <option value="2" selected>2</option>
                            <option value="3">3</option>
                            <option value="4">4</option>
                        </select>
                    </div>
                    <div class="col-6">
                        <label class="form-label small">Copies</label>
                        <input type="number" id="copies" class="form-control form-control-sm"
                               value="1" min="1" max="100">
                    </div>
                    <div class="col-6">
                        <label class="form-label small">Label Width (mm)</label>
                        <input type="number" id="labelW" class="form-control form-control-sm"
                               value="50" min="20">
                    </div>
                    <div class="col-12 d-flex gap-2 mt-2">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" id="showPrice" checked>
                            <label class="form-check-label small" for="showPrice">Show Price</label>
                        </div>
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" id="showMrp" checked>
                            <label class="form-check-label small" for="showMrp">Show MRP</label>
                        </div>
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" id="showCompany">
                            <label class="form-check-label small" for="showCompany">Company Name</label>
                        </div>
                    </div>
                </div>
                <hr>
                <button class="btn btn-warning w-100 mb-2" onclick="generateLabels()">
                    <i class="fas fa-barcode me-2"></i>Generate Labels
                </button>
                <button class="btn btn-primary w-100" onclick="printLabels()" id="printBtn" disabled>
                    <i class="fas fa-print me-2"></i>Print Labels
                </button>
            </div>
        </div>
    </div>

    <!-- Right: Preview -->
    <div class="col-md-4">
        <div class="card">
            <div class="card-header"><strong>Preview</strong></div>
            <div class="card-body" id="previewArea" style="min-height:200px">
                <div class="text-center text-muted py-5">
                    <i class="fas fa-barcode fa-3x mb-2 opacity-25"></i><br>
                    Select an item and click Generate
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Label Print Area (hidden, shown on print) -->
<div id="labelPrintArea" style="display:none"></div>

<!-- JsBarcode CDN -->
<script src="https://cdnjs.cloudflare.com/ajax/libs/jsbarcode/3.11.6/JsBarcode.all.min.js"></script>
<script>
const COMPANY_NAME = '<?= addslashes($company['name'] ?? APP_NAME) ?>';
let currentItem = null;

document.getElementById('bcSearch').addEventListener('keydown', e => {
    if (e.key === 'Enter') lookupItem();
});

function lookupItem() {
    const q = document.getElementById('bcSearch').value.trim();
    if (!q) return;
    fetch('barcode.php', {
        method:'POST', headers:{'Content-Type':'application/x-www-form-urlencoded'},
        body: new URLSearchParams({action:'lookup', query: q})
    }).then(r=>r.json()).then(it => {
        if (!it || it.ok === false) { showToast(it.msg || 'Not found','danger'); return; }
        setItem(it);
    });
}

function loadItemById(id) {
    if (!id) return;
    fetch('barcode.php', {
        method:'POST', headers:{'Content-Type':'application/x-www-form-urlencoded'},
        body: new URLSearchParams({action:'lookup', query: id})
    }).then(r=>r.json()).then(it => {
        if (!it || it.ok === false) return;
        setItem(it);
    });
}

function setItem(it) {
    currentItem = it;
    document.getElementById('selItemId').value      = it.id;
    document.getElementById('selItemName').textContent = it.name;
    document.getElementById('selItemCode').textContent = it.code;
    document.getElementById('selBarcode').value     = it.barcode || '';
    document.getElementById('labelPrice').value     = it.sales_price || '';
    document.getElementById('labelMrp').value       = it.mrp || '';
    document.getElementById('itemPanel').style.display = 'block';
    // Auto-generate preview
    generateLabels();
}

function autoBarcode() {
    const ts = Date.now().toString();
    // Generate 12-digit EAN-compatible
    const base = ts.slice(-11);
    let sum = 0;
    for (let i = 0; i < 11; i++) {
        sum += parseInt(base[i]) * (i % 2 === 0 ? 1 : 3);
    }
    const check = (10 - (sum % 10)) % 10;
    document.getElementById('selBarcode').value = base + check;
}

function assignBarcode() {
    const id = document.getElementById('selItemId').value;
    const bc = document.getElementById('selBarcode').value.trim();
    if (!id || !bc) { showToast('Select an item and enter a barcode.','warning'); return; }
    fetch('barcode.php', {
        method:'POST', headers:{'Content-Type':'application/x-www-form-urlencoded'},
        body: new URLSearchParams({action:'assign_barcode', item_id: id, barcode: bc})
    }).then(r=>r.json()).then(res => {
        showToast(res.msg, res.ok?'success':'danger');
        if (res.ok && currentItem) { currentItem.barcode = bc; generateLabels(); }
    });
}

function generateLabels() {
    const barcode  = document.getElementById('selBarcode').value.trim();
    if (!barcode) { showToast('Enter or assign a barcode first.','warning'); return; }

    const bcType     = document.getElementById('bcType').value;
    const copies     = parseInt(document.getElementById('copies').value) || 1;
    const perRow     = parseInt(document.getElementById('labelsPerRow').value) || 2;
    const showPrice  = document.getElementById('showPrice').checked;
    const showMrp    = document.getElementById('showMrp').checked;
    const showCo     = document.getElementById('showCompany').checked;
    const price      = document.getElementById('labelPrice').value;
    const mrp        = document.getElementById('labelMrp').value;
    const labelW     = parseInt(document.getElementById('labelW').value) || 50;
    const itemName   = document.getElementById('selItemName').textContent;

    function makeLabelHtml(bc, type) {
        const svgId = 'svg_' + Math.random().toString(36).slice(2);
        return `<div class="bc-label" style="width:${labelW}mm;display:inline-block;vertical-align:top;
                border:1px solid #ccc;padding:4px;margin:2px;text-align:center;font-family:sans-serif">
            ${showCo ? `<div style="font-size:7pt;font-weight:bold;margin-bottom:2px">${COMPANY_NAME}</div>` : ''}
            <div style="font-size:7pt;margin-bottom:2px;overflow:hidden;white-space:nowrap">${itemName}</div>
            <svg id="${svgId}"></svg>
            ${showPrice && price ? `<div style="font-size:8pt;font-weight:bold">₹${parseFloat(price).toFixed(2)}</div>` : ''}
            ${showMrp && mrp ? `<div style="font-size:7pt;color:#666">MRP: ₹${parseFloat(mrp).toFixed(2)}</div>` : ''}
        </div>`;
    }

    let html = '<div>';
    for (let r = 0; r < copies; r += perRow) {
        html += '<div style="display:block;margin-bottom:4px">';
        for (let c = 0; c < perRow && r+c < copies; c++) {
            html += makeLabelHtml(barcode, bcType);
        }
        html += '</div>';
    }
    html += '</div>';

    document.getElementById('previewArea').innerHTML = html;
    document.getElementById('labelPrintArea').innerHTML = html;

    // Render barcodes
    setTimeout(() => {
        document.querySelectorAll('[id^="svg_"]').forEach(svg => {
            try {
                JsBarcode(svg, barcode, {
                    format: bcType, width: 1.5, height: 35,
                    displayValue: true, fontSize: 10,
                    margin: 2
                });
            } catch(e) {
                svg.parentNode.innerHTML += `<div style="color:red;font-size:9px">Invalid barcode for ${bcType}</div>`;
            }
        });
        document.getElementById('printBtn').disabled = false;
    }, 100);
}

function printLabels() {
    const printContents = document.getElementById('labelPrintArea').innerHTML;
    const win = window.open('','_blank','width=800,height=600');
    win.document.write(`
        <html><head><title>Barcode Labels</title>
        <style>
            body{margin:0;padding:10px;font-family:sans-serif}
            .bc-label{page-break-inside:avoid;margin:2px}
            @page{margin:5mm}
            @media print{body{padding:0}}
        </style>
        <script src="https://cdnjs.cloudflare.com/ajax/libs/jsbarcode/3.11.6/JsBarcode.all.min.js"><\/script>
        </head><body>${printContents}
        <script>
            window.onload = () => {
                document.querySelectorAll('[id^="svg_"]').forEach(svg => {
                    try {
                        JsBarcode(svg, '<?= addslashes(htmlspecialchars('')) ?>' || svg.closest('.bc-label').querySelector('svg').getAttribute('data-bc') || '', {
                            format: '${document.getElementById('bcType').value}',
                            width:1.5, height:35, fontSize:10, margin:2, displayValue:true
                        });
                    } catch(e){}
                });
                setTimeout(() => window.print(), 500);
            };
        <\/script>
        </body></html>`);
    win.document.close();
}

// Keyboard shortcut: Enter in search
document.addEventListener('keydown', e => {
    if (e.key === 'F2') {
        e.preventDefault();
        document.getElementById('bcSearch').focus();
        document.getElementById('bcSearch').select();
    }
});
</script>

<style>
.bc-label svg { max-width: 100%; }
@media print {
    .no-print, .page-header, nav, .card:not(#labelPrintArea) { display:none!important }
    #labelPrintArea { display:block!important }
}
</style>

<?php include '../../templates/footer.php'; ?>
