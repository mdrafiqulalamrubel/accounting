<?php
/**
 * modules/purchase/debit_notes/index.php
 * Debit Notes List
 */
require_once '../../../config/config.php';
require_once '../../../core/Database.php';
require_once '../../../core/Auth.php';
require_once '../../../core/Currency.php';

Auth::check();
$companyId = Auth::companyId();
$pageTitle = 'Debit Notes';

// Get debit notes with supplier names
$debitNotes = Database::fetchAll(
    "SELECT dn.*, p.name as supplier_name 
     FROM debit_notes dn
     LEFT JOIN parties p ON p.id = dn.supplier_id
     WHERE dn.company_id = ? 
     ORDER BY dn.debit_note_date DESC 
     LIMIT 50",
    [$companyId]
);

include '../../../templates/header.php';
?>

<div class="page-header d-flex justify-content-between">
    <h1><i class="fas fa-file-invoice text-warning"></i> Debit Notes</h1>
    <a href="create.php" class="btn btn-primary">
        <i class="fas fa-plus"></i> New Debit Note
    </a>
</div>

<!-- Stats -->
<?php
$stats = Database::fetchOne(
    "SELECT 
        COUNT(*) as total,
        SUM(CASE WHEN status = 'draft' THEN 1 ELSE 0 END) as draft,
        SUM(CASE WHEN status = 'approved' THEN 1 ELSE 0 END) as approved,
        SUM(CASE WHEN status = 'issued' THEN 1 ELSE 0 END) as issued,
        COALESCE(SUM(grand_total), 0) as total_value
     FROM debit_notes WHERE company_id = ?",
    [$companyId]
) ?? ['total'=>0, 'draft'=>0, 'approved'=>0, 'issued'=>0, 'total_value'=>0];
?>

<div class="row g-3 mb-3">
    <div class="col-md-3">
        <div class="summary-card blue">
            <div class="label">Total Debit Notes</div>
            <div class="value"><?= number_format($stats['total']) ?></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="summary-card">
            <div class="label">Draft</div>
            <div class="value"><?= number_format($stats['draft']) ?></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="summary-card green">
            <div class="label">Approved/Issued</div>
            <div class="value"><?= number_format($stats['approved'] + $stats['issued']) ?></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="summary-card red">
            <div class="label">Total Value</div>
            <div class="value"><?= Currency::format($stats['total_value'], $companyId) ?></div>
        </div>
    </div>
</div>

<div class="card">
    <div class="table-responsive">
        <table class="table table-hover mb-0">
            <thead class="table-dark">
                <tr>
                    <th>Debit Note No.</th>
                    <th>Date</th>
                    <th>Supplier</th>
                    <th>Original Invoice</th>
                    <th>Reason</th>
                    <th class="text-end">Amount</th>
                    <th class="text-center">Status</th>
                    <th class="text-center">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($debitNotes)): ?>
                <tr>
                    <td colspan="8" class="text-center text-muted py-4">
                        No debit notes found. <a href="create.php">Create one →</a>
                    </td
                </tr>
                <?php else: ?>
                    <?php foreach ($debitNotes as $dn): 
                        $statusClass = match($dn['status'] ?? 'draft') {
                            'draft' => 'warning',
                            'approved' => 'info',
                            'issued' => 'success',
                            'cancelled' => 'danger',
                            default => 'secondary'
                        };
                    ?>
                    <tr>
                        <td><strong><?= htmlspecialchars($dn['debit_note_number']) ?></strong></td>
                        <td><?= date('d M Y', strtotime($dn['debit_note_date'])) ?></td>
                        <td><?= htmlspecialchars($dn['supplier_name'] ?? '-') ?></td>
                        <td><?= htmlspecialchars($dn['original_invoice_no'] ?? '-') ?></td>
                        <td><?= ucfirst(str_replace('_', ' ', $dn['reason'] ?? 'other')) ?></td>
                        <td class="text-end"><?= Currency::format($dn['grand_total'] ?? 0, $companyId) ?></td>
                        <td class="text-center">
                            <span class="badge bg-<?= $statusClass ?>">
                                <?= ucfirst($dn['status'] ?? 'Draft') ?>
                            </span>
                        </td>
                        <td class="text-center">
                            <a href="view.php?id=<?= $dn['id'] ?>" class="btn btn-xs btn-outline-primary">
                                <i class="fas fa-eye"></i>
                            </a>
                            <?php if (($dn['status'] ?? '') == 'draft'): ?>
                            <button class="btn btn-xs btn-outline-success" onclick="approveDebitNote(<?= $dn['id'] ?>)">
                                <i class="fas fa-check"></i> Approve
                            </button>
                            <?php endif; ?>
                         </td
                    </table>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
function approveDebitNote(id) {
    if (!confirm('Approve this debit note? This will create a journal entry.')) return;
    
    fetch('actions.php', {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: new URLSearchParams({action: 'approve', id: id})
    })
    .then(r => r.json())
    .then(res => {
        alert(res.msg);
        if (res.ok) location.reload();
    });
}
</script>

<?php include '../../../templates/footer.php'; ?>