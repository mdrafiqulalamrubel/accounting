<?php
/**
 * modules/templates/index.php
 * Invoice Template Management
 */
require_once '../../config/config.php';
Auth::check();
$companyId = Auth::companyId();
$pageTitle = 'Invoice Templates';

include BASE_PATH . 'templates/header.php';
?>

<div class="page-header">
    <h1><i class="fas fa-palette me-2"></i>Invoice Templates</h1>
</div>

<div class="alert alert-info">
    <i class="fas fa-info-circle me-2"></i>
    Choose and customize the print template for your invoices, receipts, and reports.
</div>

<div class="row g-3">
    <?php
    $templates = [
        ['id'=>'classic',  'name'=>'Classic',    'desc'=>'Clean, professional layout with header and table format.', 'color'=>'primary'],
        ['id'=>'modern',   'name'=>'Modern',      'desc'=>'Contemporary design with colored header and modern typography.', 'color'=>'success'],
        ['id'=>'minimal',  'name'=>'Minimal',     'desc'=>'Simple, clean layout with maximum white space.', 'color'=>'secondary'],
        ['id'=>'thermal',  'name'=>'Thermal POS', 'desc'=>'Narrow 80mm format for thermal receipt printers.', 'color'=>'warning'],
    ];
    foreach ($templates as $tpl):
    ?>
    <div class="col-md-3">
        <div class="card h-100">
            <div class="card-header bg-<?= $tpl['color'] ?> text-white">
                <strong><?= $tpl['name'] ?></strong>
            </div>
            <div class="card-body">
                <p class="text-muted small"><?= $tpl['desc'] ?></p>
                <!-- Preview thumbnail placeholder -->
                <div class="border rounded bg-light p-3 text-center mb-3" style="height:120px">
                    <i class="fas fa-file-invoice fa-3x text-muted mt-2"></i>
                    <div class="small text-muted mt-2"><?= $tpl['name'] ?> Template</div>
                </div>
                <div class="d-grid gap-1">
                    <a href="<?= BASE_URL ?>modules/sales/invoices/view.php?template=<?= $tpl['id'] ?>"
                       class="btn btn-sm btn-outline-<?= $tpl['color'] ?>" target="_blank">
                        <i class="fas fa-eye me-1"></i>Preview
                    </a>
                </div>
            </div>
        </div>
    </div>
    <?php endforeach; ?>
</div>

<div class="card mt-4">
    <div class="card-header"><strong>Template Configuration</strong></div>
    <div class="card-body">
        <div class="row g-3">
            <div class="col-md-6">
                <label class="form-label small">Company Logo</label>
                <input type="file" class="form-control form-control-sm" accept="image/*">
                <div class="text-muted small mt-1">Recommended: PNG, max 200×80px</div>
            </div>
            <div class="col-md-3">
                <label class="form-label small">Primary Color</label>
                <input type="color" class="form-control form-control-sm form-control-color" value="#2563EB">
            </div>
            <div class="col-md-3">
                <label class="form-label small">Font Size</label>
                <select class="form-select form-select-sm">
                    <option value="small">Small (12px)</option>
                    <option value="medium" selected>Medium (13px)</option>
                    <option value="large">Large (14px)</option>
                </select>
            </div>
            <div class="col-md-6">
                <label class="form-label small">Invoice Footer Text</label>
                <textarea class="form-control form-control-sm" rows="2" placeholder="Terms & conditions, bank details, thank you message..."></textarea>
            </div>
            <div class="col-md-6">
                <label class="form-label small">Custom Fields</label>
                <input type="text" class="form-control form-control-sm" placeholder="e.g. PAN No, GST No (already set in company settings)">
            </div>
        </div>
        <div class="mt-3">
            <button class="btn btn-primary btn-sm"><i class="fas fa-save me-1"></i>Save Settings</button>
        </div>
    </div>
</div>

<?php include BASE_PATH . 'templates/footer.php'; ?>
