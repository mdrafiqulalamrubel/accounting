<?php
/**
 * modules/sales/returns/view.php
 * View Sales Return detail
 */
require_once '../../../config/config.php';
require_once '../Sales.php';

Auth::check();
$companyId = Auth::companyId();
$id = (int)($_GET['id'] ?? 0);

try {
    $return = Database::fetchOne(
        "SELECT sr.*, p.name AS party_name, p.phone AS party_phone, p.address AS party_address
         FROM sales_returns sr
         LEFT JOIN parties p ON p.id = sr.party_id
         WHERE sr.id=? AND sr.company_id=?",
        [$id, $companyId]
    );
} catch (Exception $e) { $return = null; }

if (!$return) { header('Location: index.php'); exit; }

$pageTitle = 'Sales Return — ' . $return['return_no'];

try {
    $lines = Database::fetchAll(
        "SELECT srl.*, i.name AS item_name, i.code AS item_code, u.symbol AS unit_symbol
         FROM sales_return_lines srl
         LEFT JOIN items i ON i.id = srl.item_id
         LEFT JOIN units u ON u.id = i.unit_id
         WHERE srl.return_id=?",
        [$id]
    );
} catch (Exception $e) { $lines = []; }

$company = Company::getCurrent();
include BASE_PATH . 'templates/header.php';
?>

<div class="page-header no-print">
    <h1><i class="fas fa-rotate-left text-warning me-2"></i><?= htmlspecialchars($pageTitle) ?></h1>
    <div class="d-flex gap-2">
        <a href="index.php" class="btn btn-outline-secondary btn-sm"><i class="fas fa-arrow-left"></i> Back</a>
        <button onclick="window.print()" class="btn btn-outline-secondary btn-sm"><i class="fas fa-print"></i> Print</button>
    </div>
</div>

<div class="card mb-3">
    <div class="card-body">
        <div class="row">
            <div class="col-md-6">
                <h5 class="fw-bold text-uppercase"><?= htmlspecialchars($company['name'] ?? '') ?></h5>
                <div class="text-muted small"><?= nl2br(htmlspecialchars($company['address'] ?? '')) ?></div>
            </div>
            <div class="col-md-6 text-end">
                <h5 class="fw-bold text-warning">SALES RETURN</h5>
                <div><strong>Return No:</strong> <?= htmlspecialchars($return['return_no']) ?></div>
                <div><strong>Date:</strong> <?= date('d M Y', strtotime($return['return_date'])) ?></div>
                <?php if ($return['invoice_no']): ?>
                <div><strong>Against Invoice:</strong> <?= htmlspecialchars($return['invoice_no']) ?></div>
                <?php endif; ?>
            </div>
        </div>
        <hr>
        <div class="row">
            <div class="col-md-6">
                <div class="fw-semibold">Customer:</div>
                <div><?= htmlspecialchars($return['party_name'] ?? '—') ?></div>
                <div class="text-muted small"><?= htmlspecialchars($return['party_phone'] ?? '') ?></div>
                <div class="text-muted small"><?= htmlspecialchars($return['party_address'] ?? '') ?></div>
            </div>
            <div class="col-md-6 text-end">
                <span class="badge bg-<?= $return['status']==='posted'?'success':'secondary' ?> fs-6">
                    <?= ucfirst($return['status'] ?? 'draft') ?>
                </span>
            </div>
        </div>
    </div>
</div>

<div class="card mb-3">
    <div class="table-responsive">
        <table class="stmt-table">
            <thead>
                <tr>
                    <th>#</th>
                    <th>Item</th>
                    <th>Qty</th>
                    <th>Unit</th>
                    <th class="text-end">Rate</th>
                    <th class="text-end">Amount</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($lines as $i => $l): ?>
                <tr>
                    <td><?= $i+1 ?></td>
                    <td>
                        <div class="fw-semibold"><?= htmlspecialchars($l['item_name'] ?? '—') ?></div>
                        <div class="text-muted small"><?= htmlspecialchars($l['item_code'] ?? '') ?></div>
                    </td>
                    <td><?= number_format((float)$l['qty'], 2) ?></td>
                    <td><?= htmlspecialchars($l['unit_symbol'] ?? '') ?></td>
                    <td class="text-end"><?= Currency::format((float)$l['rate'], $companyId) ?></td>
                    <td class="text-end"><?= Currency::format((float)$l['amount'], $companyId) ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="5" class="text-end fw-bold">Total Return Amount:</td>
                    <td class="text-end fw-bold"><?= Currency::format((float)$return['total_amount'], $companyId) ?></td>
                </tr>
            </tfoot>
        </table>
    </div>
</div>

<?php if ($return['narration']): ?>
<div class="card mb-3">
    <div class="card-body">
        <strong>Narration/Reason:</strong> <?= htmlspecialchars($return['narration']) ?>
    </div>
</div>
<?php endif; ?>

<?php include BASE_PATH . 'templates/footer.php'; ?>
