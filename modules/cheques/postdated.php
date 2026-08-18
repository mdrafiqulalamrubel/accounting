<?php
/**
 * modules/cheques/postdated.php
 * Post-dated Cheque Management
 */
require_once '../../config/config.php';
require_once 'Cheque.php';

Auth::check();
$companyId = Auth::companyId();
$pageTitle = 'Post-dated Cheques';

$type     = $_GET['type'] ?? 'both'; // received | issued | both
$status   = $_GET['status'] ?? 'pending';
$fromDate = $_GET['from_date'] ?? date('Y-m-01');
$toDate   = $_GET['to_date']   ?? date('Y-m-d', strtotime('+3 months'));

$where  = ['c.company_id = ?', 'c.cheque_date > CURDATE()'];
$params = [$companyId];
if ($type !== 'both') { $where[] = 'c.cheque_type = ?'; $params[] = $type; }
if ($status) { $where[] = 'c.status = ?'; $params[] = $status; }

$whereStr = implode(' AND ', $where);

try {
    $cheques = Database::fetchAll(
        "SELECT c.*, p.name AS party_name
         FROM cheques c
         LEFT JOIN parties p ON p.id = c.party_id
         WHERE {$whereStr}
         ORDER BY c.cheque_date ASC",
        $params
    );
} catch (Exception $e) { $cheques = []; }

$totalAmt = array_sum(array_column($cheques, 'amount'));

include BASE_PATH . 'templates/header.php';
?>

<div class="page-header">
    <h1><i class="fas fa-calendar-days me-2"></i>Post-dated Cheques</h1>
</div>

<div class="alert alert-info py-2 small">
    <i class="fas fa-info-circle me-1"></i>
    These are cheques with a future date. Monitor and encash on or after the cheque date.
    Total pending value: <strong><?= Currency::format($totalAmt, $companyId) ?></strong>
</div>

<!-- Filters -->
<div class="card mb-3">
    <div class="card-body py-2">
        <form method="get" class="row g-2 align-items-end">
            <div class="col-md-2">
                <select name="type" class="form-select form-select-sm">
                    <option value="both" <?= $type==='both'?'selected':'' ?>>Both Types</option>
                    <option value="received" <?= $type==='received'?'selected':'' ?>>Received</option>
                    <option value="issued" <?= $type==='issued'?'selected':'' ?>>Issued</option>
                </select>
            </div>
            <div class="col-md-2">
                <select name="status" class="form-select form-select-sm">
                    <option value="pending" <?= $status==='pending'?'selected':'' ?>>Pending</option>
                    <option value="cleared" <?= $status==='cleared'?'selected':'' ?>>Cleared</option>
                    <option value="bounced" <?= $status==='bounced'?'selected':'' ?>>Bounced</option>
                    <option value="" <?= $status===''?'selected':'' ?>>All</option>
                </select>
            </div>
            <div class="col-md-2">
                <button class="btn btn-primary btn-sm w-100">Filter</button>
            </div>
        </form>
    </div>
</div>

<div class="card">
    <div class="table-responsive">
        <table class="stmt-table">
            <thead>
                <tr>
                    <th>#</th>
                    <th>Cheque No</th>
                    <th>Type</th>
                    <th>Party</th>
                    <th>Bank</th>
                    <th>Cheque Date</th>
                    <th>Days Until</th>
                    <th class="text-end">Amount</th>
                    <th>Status</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($cheques)): ?>
                <tr><td colspan="10" class="text-center text-muted py-4">No post-dated cheques found.</td></tr>
                <?php else: ?>
                <?php foreach ($cheques as $i => $ch): ?>
                <?php
                    $daysLeft = (strtotime($ch['cheque_date']) - time()) / 86400;
                    $daysLabel = $daysLeft > 0 ? 'In ' . (int)$daysLeft . ' days' : 'Today';
                    $sc = $ch['status'] === 'pending' ? ($daysLeft <= 7 ? 'warning text-dark' : 'info text-dark') : ($ch['status']==='cleared'?'success':'danger');
                ?>
                <tr class="<?= $daysLeft <= 7 && $ch['status']==='pending' ? 'table-warning' : '' ?>">
                    <td class="text-muted small"><?= $i+1 ?></td>
                    <td class="fw-semibold"><?= htmlspecialchars($ch['cheque_no']) ?></td>
                    <td><span class="badge bg-<?= $ch['cheque_type']==='received'?'success':'danger' ?>"><?= ucfirst($ch['cheque_type']) ?></span></td>
                    <td><?= htmlspecialchars($ch['party_name'] ?? '—') ?></td>
                    <td class="small"><?= htmlspecialchars($ch['bank_name'] ?? '—') ?></td>
                    <td class="small fw-semibold"><?= date('d M Y', strtotime($ch['cheque_date'])) ?></td>
                    <td class="small <?= $daysLeft <= 3 ? 'text-danger fw-bold' : ($daysLeft <= 7 ? 'text-warning fw-semibold' : '') ?>"><?= $daysLabel ?></td>
                    <td class="text-end fw-semibold"><?= Currency::format((float)$ch['amount'], $companyId) ?></td>
                    <td><span class="badge bg-<?= $sc ?>"><?= ucfirst($ch['status']) ?></span></td>
                    <td>
                        <button class="btn btn-xs btn-outline-success" title="Mark Cleared">
                            <i class="fas fa-check"></i>
                        </button>
                        <button class="btn btn-xs btn-outline-danger" title="Mark Bounced">
                            <i class="fas fa-times"></i>
                        </button>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
            <tfoot>
                <tr class="table-dark">
                    <td colspan="7" class="text-end fw-bold">Total Pending:</td>
                    <td class="text-end fw-bold"><?= Currency::format($totalAmt, $companyId) ?></td>
                    <td colspan="2"></td>
                </tr>
            </tfoot>
        </table>
    </div>
</div>

<?php include BASE_PATH . 'templates/footer.php'; ?>
