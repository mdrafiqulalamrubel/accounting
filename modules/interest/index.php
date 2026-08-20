<?php
/**
 * modules/interest/index.php
 * Interest Calculation — configure rates, calculate on overdue invoices,
 * post to journal, waive interest.
 */
require_once '../../config/config.php';
Auth::check();
$companyId = Auth::companyId();
$pageTitle = 'Interest Calculation';

// ── AJAX ──────────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    $action = $_POST['action'] ?? '';
    try {
        // ── Save / Update Interest Config ────────────────────────────────
        if ($action === 'save_config') {
            $id = (int)($_POST['id'] ?? 0);
            if (!trim($_POST['name'] ?? '')) throw new Exception('Name is required.');
            if ((float)($_POST['rate_pct'] ?? 0) <= 0) throw new Exception('Rate must be > 0.');

            if ($id) {
                Database::execute(
                    'UPDATE interest_configurations SET
                     name=?,applies_to=?,rate_pct=?,calc_method=?,
                     calc_frequency=?,grace_days=?,account_id=?
                     WHERE id=? AND company_id=?',
                    [
                        trim($_POST['name']),
                        $_POST['applies_to']      ?? 'both',
                        (float)$_POST['rate_pct'],
                        $_POST['calc_method']     ?? 'simple',
                        $_POST['calc_frequency']  ?? 'monthly',
                        (int)($_POST['grace_days'] ?? 0),
                        (int)($_POST['account_id'] ?? 0) ?: null,
                        $id, $companyId,
                    ]
                );
            } else {
                $id = Database::execute(
                    'INSERT INTO interest_configurations
                     (company_id,name,applies_to,rate_pct,calc_method,calc_frequency,grace_days,account_id)
                     VALUES (?,?,?,?,?,?,?,?)',
                    [
                        $companyId,
                        trim($_POST['name']),
                        $_POST['applies_to']      ?? 'both',
                        (float)$_POST['rate_pct'],
                        $_POST['calc_method']     ?? 'simple',
                        $_POST['calc_frequency']  ?? 'monthly',
                        (int)($_POST['grace_days'] ?? 0),
                        (int)($_POST['account_id'] ?? 0) ?: null,
                    ]
                );
            }
            echo json_encode(['ok' => true, 'id' => $id, 'msg' => 'Interest configuration saved.']);

        // ── Delete Config ─────────────────────────────────────────────────
        } elseif ($action === 'delete_config') {
            $id   = (int)$_POST['id'];
            $used = Database::fetchOne(
                'SELECT COUNT(*) AS c FROM interest_ledger WHERE interest_config_id=?', [$id]
            );
            if ($used['c'] > 0) throw new Exception('Config has posted entries — cannot delete.');
            Database::execute(
                'DELETE FROM interest_configurations WHERE id=? AND company_id=?', [$id, $companyId]
            );
            echo json_encode(['ok' => true, 'msg' => 'Configuration deleted.']);

        // ── Calculate interest preview ────────────────────────────────────
        } elseif ($action === 'calculate') {
            $configId = (int)$_POST['config_id'];
            $asOfDate = $_POST['as_of_date'] ?? date('Y-m-d');

            $config = Database::fetchOne(
                'SELECT * FROM interest_configurations WHERE id=? AND company_id=?',
                [$configId, $companyId]
            );
            if (!$config) throw new Exception('Configuration not found.');

            // Get overdue invoices based on applies_to
            $partyType = match($config['applies_to']) {
                'receivable' => 'customer',
                'payable'    => 'supplier',
                default      => '%',
            };
            $invType = match($config['applies_to']) {
                'receivable' => 'sales',
                'payable'    => 'purchase',
                default      => '%',
            };

            $invoices = Database::fetchAll(
                'SELECT i.id, i.voucher_no, i.invoice_date, i.due_date,
                        i.grand_total, i.paid_amount, i.balance_due,
                        p.name AS party_name, p.id AS party_id
                 FROM invoices i
                 JOIN parties p ON p.id = i.party_id
                 WHERE i.company_id = ?
                   AND i.invoice_type LIKE ?
                   AND p.party_type LIKE ?
                   AND i.status NOT IN ("cancelled","paid","draft")
                   AND i.balance_due > 0
                   AND i.due_date < ?
                 ORDER BY i.due_date',
                [$companyId, $invType, $partyType, $asOfDate]
            );

            $results = [];
            foreach ($invoices as $inv) {
                $dueDate   = new DateTime($inv['due_date']);
                $asOf      = new DateTime($asOfDate);
                $days      = (int)$dueDate->diff($asOf)->days;
                $graceDays = (int)$config['grace_days'];
                $netDays   = max(0, $days - $graceDays);

                if ($netDays <= 0) continue;

                $principal = (float)$inv['balance_due'];
                $rate      = (float)$config['rate_pct'];

                if ($config['calc_method'] === 'compound') {
                    $periods = match($config['calc_frequency']) {
                        'daily'     => $netDays,
                        'monthly'   => round($netDays / 30, 4),
                        'quarterly' => round($netDays / 91, 4),
                        'yearly'    => round($netDays / 365, 4),
                        default     => round($netDays / 30, 4),
                    };
                    $interest = round($principal * (pow(1 + $rate/100, $periods) - 1), 4);
                } else {
                    // Simple interest: P × R × D / (365 × 100)
                    $interest = round($principal * $rate * $netDays / (365 * 100), 4);
                }

                // Check if already calculated
                $exists = Database::fetchOne(
                    'SELECT id FROM interest_ledger
                     WHERE interest_config_id=? AND invoice_id=? AND status IN ("calculated","posted")',
                    [$configId, $inv['id']]
                );

                $results[] = [
                    'invoice_id'    => $inv['id'],
                    'voucher_no'    => $inv['voucher_no'],
                    'party_id'      => $inv['party_id'],
                    'party_name'    => $inv['party_name'],
                    'due_date'      => $inv['due_date'],
                    'balance_due'   => $principal,
                    'days_overdue'  => $days,
                    'net_days'      => $netDays,
                    'interest'      => $interest,
                    'already_calc'  => (bool)$exists,
                    'ledger_id'     => $exists['id'] ?? null,
                ];
            }
            echo json_encode(['ok' => true, 'results' => $results, 'config' => $config]);

        // ── Post interest entries ─────────────────────────────────────────
        } elseif ($action === 'post_interest') {
            $configId  = (int)$_POST['config_id'];
            $asOfDate  = $_POST['as_of_date'] ?? date('Y-m-d');
            $entries   = json_decode($_POST['entries'] ?? '[]', true);
            if (empty($entries)) throw new Exception('No entries to post.');

            $config = Database::fetchOne(
                'SELECT * FROM interest_configurations WHERE id=? AND company_id=?',
                [$configId, $companyId]
            );
            if (!$config) throw new Exception('Configuration not found.');

            $fy = Company::getActiveFiscalYear($companyId);
            if (!$fy) throw new Exception('No active fiscal year.');

            Database::beginTransaction();
            $posted = 0;
            try {
                foreach ($entries as $e) {
                    $invId    = (int)$e['invoice_id'];
                    $partyId  = (int)$e['party_id'];
                    $interest = (float)$e['interest'];
                    $days     = (int)$e['net_days'];
                    $principal= (float)$e['balance_due'];

                    if ($interest <= 0) continue;

                    // Get party's account for Dr/Cr
                    $party = Database::fetchOne(
                        'SELECT account_id, party_type FROM parties WHERE id=?', [$partyId]
                    );

                    // Insert interest ledger record
                    $ledgerId = Database::execute(
                        'INSERT INTO interest_ledger
                         (company_id,interest_config_id,party_id,invoice_id,
                          calc_from,calc_to,principal,rate_pct,days,interest_amount,
                          status,created_by)
                         VALUES (?,?,?,?,?,?,?,?,?,?,?,?)',
                        [
                            $companyId, $configId, $partyId, $invId,
                            $e['due_date'], $asOfDate,
                            $principal, (float)$config['rate_pct'], $days,
                            $interest, 'calculated', Auth::id(),
                        ]
                    );

                    // Post journal if interest account is configured
                    if ($config['account_id'] && $party['account_id']) {
                        $vno = Company::nextVoucherNo('JV', $companyId, Auth::branchId());
                        // Receivable: Dr Party / Cr Interest Income
                        // Payable:    Dr Interest Expense / Cr Party
                        $isReceivable = $party['party_type'] === 'customer';
                        $drAccId  = $isReceivable ? $party['account_id']   : $config['account_id'];
                        $crAccId  = $isReceivable ? $config['account_id']  : $party['account_id'];

                        $jeId = Database::execute(
                            'INSERT INTO journal_entries
                             (company_id,branch_id,fiscal_year_id,voucher_no,voucher_type,
                              entry_date,reference,narration,total_debit,total_credit,
                              status,created_by)
                             VALUES (?,?,?,?,?,?,?,?,?,?,?,?)',
                            [
                                $companyId, Auth::branchId(), $fy['id'], $vno, 'JV',
                                $asOfDate,
                                $e['voucher_no'] ?? '',
                                'Interest on overdue invoice ' . ($e['voucher_no'] ?? ''),
                                $interest, $interest, 'posted', Auth::id(),
                            ]
                        );
                        Database::execute(
                            'INSERT INTO journal_lines
                             (journal_entry_id,account_id,dr_amount,cr_amount,narration,line_order)
                             VALUES (?,?,?,0,?,1),(?,?,0,?,?,2)',
                            [
                                $jeId, $drAccId, $interest,
                                'Interest charged',
                                $jeId, $crAccId, $interest,
                                'Interest income/expense',
                            ]
                        );
                        Database::execute(
                            'UPDATE interest_ledger SET journal_entry_id=?,status="posted"
                             WHERE id=?',
                            [$jeId, $ledgerId]
                        );
                    } else {
                        Database::execute(
                            'UPDATE interest_ledger SET status="posted" WHERE id=?', [$ledgerId]
                        );
                    }
                    $posted++;
                }
                Database::commit();
                echo json_encode(['ok' => true, 'msg' => "$posted interest entries posted."]);
            } catch (Throwable $e) {
                Database::rollBack();
                throw $e;
            }

        // ── Waive interest ────────────────────────────────────────────────
        } elseif ($action === 'waive') {
            $ledgerId = (int)$_POST['ledger_id'];
            $reason   = trim($_POST['reason'] ?? '');
            if (!$reason) throw new Exception('Waiver reason is required.');
            Database::execute(
                'UPDATE interest_ledger SET status="waived",waive_reason=?
                 WHERE id=? AND company_id=?',
                [$reason, $ledgerId, $companyId]
            );
            echo json_encode(['ok' => true, 'msg' => 'Interest waived.']);

        } else {
            echo json_encode(['ok' => false, 'msg' => 'Unknown action.']);
        }
    } catch (Exception $e) {
        echo json_encode(['ok' => false, 'msg' => $e->getMessage()]);
    }
    exit;
}

// ── Page data ─────────────────────────────────────────────────────────────
$configs  = Database::fetchAll(
    'SELECT ic.*,
            acc.name AS account_name,
            (SELECT COUNT(*) FROM interest_ledger il WHERE il.interest_config_id=ic.id) AS entry_count
     FROM interest_configurations ic
     LEFT JOIN chart_of_accounts acc ON acc.id = ic.account_id
     WHERE ic.company_id=?
     ORDER BY ic.name',
    [$companyId]
);

$accounts = Database::fetchAll(
    'SELECT id,code,name FROM chart_of_accounts
     WHERE company_id=? AND is_group=0 AND is_active=1
     ORDER BY sort_order,code',
    [$companyId]
);

$ledgerHistory = Database::fetchAll(
    'SELECT il.*,
            ic.name  AS config_name,
            p.name   AS party_name,
            i.voucher_no
     FROM interest_ledger il
     JOIN interest_configurations ic ON ic.id = il.interest_config_id
     JOIN parties p ON p.id = il.party_id
     LEFT JOIN invoices i ON i.id = il.invoice_id
     WHERE il.company_id=?
     ORDER BY il.created_at DESC
     LIMIT 100',
    [$companyId]
);

include '../../templates/header.php';
?>

<div class="page-header">
    <h1><i class="fas fa-percentage me-2 text-primary"></i>Interest Calculation</h1>
    <button class="btn btn-primary btn-sm" onclick="openConfigModal()">
        <i class="fas fa-plus me-1"></i>New Configuration
    </button>
</div>

<!-- Nav Tabs -->
<ul class="nav nav-tabs mb-3" id="intTabs">
    <li class="nav-item"><a class="nav-link active" data-bs-toggle="tab" href="#tabConfigs">
        <i class="fas fa-cog me-1"></i>Configurations
    </a></li>
    <li class="nav-item"><a class="nav-link" data-bs-toggle="tab" href="#tabCalculate">
        <i class="fas fa-calculator me-1"></i>Calculate &amp; Post
    </a></li>
    <li class="nav-item"><a class="nav-link" data-bs-toggle="tab" href="#tabHistory">
        <i class="fas fa-history me-1"></i>History
        <span class="badge bg-secondary ms-1"><?= count($ledgerHistory) ?></span>
    </a></li>
</ul>

<div class="tab-content">

    <!-- ── CONFIGURATIONS ──────────────────────────────────────────── -->
    <div class="tab-pane fade show active" id="tabConfigs">
        <div class="card shadow-sm">
            <div class="table-responsive">
                <table class="table table-hover table-sm mb-0">
                    <thead class="table-dark">
                        <tr>
                            <th>Name</th><th>Applies To</th><th class="text-end">Rate %</th>
                            <th>Method</th><th>Frequency</th><th class="text-center">Grace Days</th>
                            <th>Interest Account</th><th class="text-center">Entries</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (empty($configs)): ?>
                    <tr><td colspan="9" class="text-center text-muted py-4">
                        No configurations. <a href="#" onclick="openConfigModal()">Create one</a>.
                    </td></tr>
                    <?php else: ?>
                    <?php foreach ($configs as $c): ?>
                    <tr>
                        <td class="fw-semibold"><?= htmlspecialchars($c['name']) ?></td>
                        <td><span class="badge bg-info text-dark"><?= ucfirst($c['applies_to']) ?></span></td>
                        <td class="text-end"><?= number_format($c['rate_pct'], 4) ?>%</td>
                        <td><?= ucfirst($c['calc_method']) ?></td>
                        <td><?= ucfirst($c['calc_frequency']) ?></td>
                        <td class="text-center"><?= $c['grace_days'] ?> days</td>
                        <td class="text-muted small"><?= htmlspecialchars($c['account_name'] ?? '—') ?></td>
                        <td class="text-center">
                            <?php if ($c['entry_count'] > 0): ?>
                            <a href="#tabHistory" data-bs-toggle="tab" class="btn btn-link btn-sm p-0">
                                <?= $c['entry_count'] ?>
                            </a>
                            <?php else: ?>—<?php endif; ?>
                        </td>
                        <td class="text-end pe-2">
                            <button class="btn btn-link btn-sm p-0 me-1 text-primary"
                                    onclick='editConfig(<?= json_encode($c) ?>)' title="Edit">
                                <i class="fas fa-edit"></i>
                            </button>
                            <button class="btn btn-link btn-sm p-0 me-1 text-success"
                                    onclick="openCalculate(<?= $c['id'] ?>, '<?= addslashes($c['name']) ?>')"
                                    title="Calculate Interest">
                                <i class="fas fa-play-circle"></i>
                            </button>
                            <button class="btn btn-link btn-sm p-0 text-danger"
                                    onclick="confirmAction('index.php',
                                        {action:'delete_config',id:<?= $c['id'] ?>},
                                        'Delete configuration &quot;<?= addslashes($c['name']) ?>&quot;?',
                                        ()=>location.reload())"
                                    title="Delete">
                                <i class="fas fa-trash-alt"></i>
                            </button>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- ── CALCULATE & POST ─────────────────────────────────────────── -->
    <div class="tab-pane fade" id="tabCalculate">
        <div class="card shadow-sm mb-3">
            <div class="card-header py-2 bg-light fw-semibold">
                <i class="fas fa-calculator me-1"></i>Calculate Interest on Overdue Invoices
            </div>
            <div class="card-body">
                <div class="row g-3 align-items-end">
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">Interest Configuration <span class="text-danger">*</span></label>
                        <select id="calcConfigId" class="form-select">
                            <option value="">— Select Configuration —</option>
                            <?php foreach ($configs as $c): ?>
                            <option value="<?= $c['id'] ?>" id="cfgOpt<?= $c['id'] ?>">
                                <?= htmlspecialchars($c['name']) ?> (<?= $c['rate_pct'] ?>% <?= $c['calc_method'] ?>)
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-semibold">Calculate As Of Date</label>
                        <input type="date" id="calcAsOf" class="form-control" value="<?= date('Y-m-d') ?>">
                    </div>
                    <div class="col-auto">
                        <button class="btn btn-primary" onclick="runCalculation()">
                            <i class="fas fa-calculator me-1"></i>Calculate
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Results -->
        <div id="calcResults" style="display:none">
            <div class="card shadow-sm">
                <div class="card-header d-flex justify-content-between align-items-center py-2">
                    <span class="fw-semibold"><i class="fas fa-list me-1"></i>Interest Calculation Results</span>
                    <div class="d-flex gap-2">
                        <button class="btn btn-sm btn-outline-secondary" onclick="selectAll(true)">Select All</button>
                        <button class="btn btn-sm btn-outline-secondary" onclick="selectAll(false)">Clear</button>
                        <button class="btn btn-success btn-sm" onclick="postSelected()">
                            <i class="fas fa-check-circle me-1"></i>Post Selected
                        </button>
                    </div>
                </div>
                <div class="table-responsive">
                    <table class="table table-sm mb-0">
                        <thead class="table-secondary">
                            <tr>
                                <th style="width:40px"><input type="checkbox" id="selectAllChk" onchange="selectAll(this.checked)"></th>
                                <th>Invoice</th><th>Party</th><th>Due Date</th>
                                <th class="text-end">Balance</th>
                                <th class="text-center">Days OD</th>
                                <th class="text-center">Net Days</th>
                                <th class="text-end">Interest</th>
                                <th class="text-center">Status</th>
                            </tr>
                        </thead>
                        <tbody id="calcResultsBody"></tbody>
                        <tfoot class="table-secondary fw-bold">
                            <tr>
                                <td colspan="7" class="text-end">Total Interest</td>
                                <td class="text-end text-danger" id="calcTotalInterest">0.00</td>
                                <td></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- ── HISTORY ──────────────────────────────────────────────────── -->
    <div class="tab-pane fade" id="tabHistory">
        <div class="card shadow-sm">
            <div class="table-responsive">
                <table class="table table-hover table-sm mb-0">
                    <thead class="table-dark">
                        <tr>
                            <th>Date</th><th>Config</th><th>Party</th><th>Invoice</th>
                            <th>Period</th><th class="text-end">Principal</th>
                            <th class="text-center">Days</th>
                            <th class="text-end">Interest</th>
                            <th class="text-center">Status</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (empty($ledgerHistory)): ?>
                    <tr><td colspan="10" class="text-muted text-center py-4">No interest entries yet.</td></tr>
                    <?php else: ?>
                    <?php foreach ($ledgerHistory as $il): ?>
                    <tr>
                        <td><?= date('d M Y', strtotime($il['created_at'])) ?></td>
                        <td class="small text-muted"><?= htmlspecialchars($il['config_name']) ?></td>
                        <td><?= htmlspecialchars($il['party_name']) ?></td>
                        <td><small><?= htmlspecialchars($il['voucher_no'] ?? '—') ?></small></td>
                        <td class="text-muted small">
                            <?= date('d/m/Y', strtotime($il['calc_from'])) ?> –
                            <?= date('d/m/Y', strtotime($il['calc_to'])) ?>
                        </td>
                        <td class="text-end"><?= number_format($il['principal'], 2) ?></td>
                        <td class="text-center"><?= $il['days'] ?></td>
                        <td class="text-end fw-semibold text-danger"><?= number_format($il['interest_amount'], 2) ?></td>
                        <td class="text-center">
                            <?php
                            $sc = ['calculated'=>'warning','posted'=>'success','waived'=>'secondary'];
                            ?>
                            <span class="badge bg-<?= $sc[$il['status']] ?? 'secondary' ?>">
                                <?= ucfirst($il['status']) ?>
                            </span>
                        </td>
                        <td class="text-end pe-2">
                            <?php if ($il['status'] === 'calculated'): ?>
                            <button class="btn btn-link btn-sm p-0 text-warning"
                                    onclick="openWaiveModal(<?= $il['id'] ?>)"
                                    title="Waive">
                                <i class="fas fa-times-circle"></i>
                            </button>
                            <?php endif; ?>
                            <?php if ($il['journal_entry_id']): ?>
                            <a href="../journal/view.php?id=<?= $il['journal_entry_id'] ?>"
                               class="btn btn-link btn-sm p-0 ms-1 text-info" title="Journal">
                                <i class="fas fa-book"></i>
                            </a>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

</div>

<!-- ── Config Modal ───────────────────────────────────────────────────────── -->
<div class="modal fade" id="configModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title" id="configModalTitle">
                    <i class="fas fa-percentage me-2"></i>New Interest Configuration
                </h5>
                <button class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="cfgId">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Configuration Name <span class="text-danger">*</span></label>
                        <input type="text" id="cfgName" class="form-control"
                               placeholder="e.g. Late Payment Interest 18%">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-semibold">Rate (% per annum) <span class="text-danger">*</span></label>
                        <div class="input-group">
                            <input type="number" id="cfgRate" class="form-control text-end"
                                   step="0.0001" min="0.0001" placeholder="18.00">
                            <span class="input-group-text">%</span>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-semibold">Grace Days</label>
                        <input type="number" id="cfgGrace" class="form-control" min="0" value="0"
                               title="Days after due date before interest begins">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">Applies To</label>
                        <select id="cfgAppliesTo" class="form-select">
                            <option value="receivable">Receivable (Customers)</option>
                            <option value="payable">Payable (Suppliers)</option>
                            <option value="both">Both</option>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">Calculation Method</label>
                        <select id="cfgMethod" class="form-select">
                            <option value="simple">Simple Interest</option>
                            <option value="compound">Compound Interest</option>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">Compounding Frequency</label>
                        <select id="cfgFreq" class="form-select">
                            <option value="daily">Daily</option>
                            <option value="monthly" selected>Monthly</option>
                            <option value="quarterly">Quarterly</option>
                            <option value="yearly">Yearly</option>
                        </select>
                    </div>
                    <div class="col-12">
                        <label class="form-label fw-semibold">Interest Income / Expense Account</label>
                        <select id="cfgAccount" class="form-select">
                            <option value="">— Select Account (recommended) —</option>
                            <?php foreach ($accounts as $a): ?>
                            <option value="<?= $a['id'] ?>">
                                <?= htmlspecialchars($a['code'].' — '.$a['name']) ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                        <small class="text-muted">Journal entries will be posted to this account when interest is charged.</small>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button class="btn btn-primary" onclick="saveConfig()">
                    <i class="fas fa-save me-1"></i>Save Configuration
                </button>
            </div>
        </div>
    </div>
</div>

<!-- ── Waive Modal ────────────────────────────────────────────────────────── -->
<div class="modal fade" id="waiveModal" tabindex="-1">
    <div class="modal-dialog modal-sm">
        <div class="modal-content">
            <div class="modal-header bg-warning text-dark">
                <h6 class="modal-title"><i class="fas fa-times-circle me-2"></i>Waive Interest</h6>
                <button class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="waiveLedgerId">
                <label class="form-label fw-semibold">Reason for Waiver <span class="text-danger">*</span></label>
                <textarea id="waiveReason" class="form-control" rows="3"
                          placeholder="e.g. Customer goodwill, payment arrangement"></textarea>
            </div>
            <div class="modal-footer py-2">
                <button class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                <button class="btn btn-warning btn-sm" onclick="submitWaive()">Waive Interest</button>
            </div>
        </div>
    </div>
</div>

<script>
const INT_URL    = window.location.pathname;
let cfgModal, waiveModal;
document.addEventListener('DOMContentLoaded', () => {
    cfgModal   = new bootstrap.Modal(document.getElementById('configModal'));
    waiveModal = new bootstrap.Modal(document.getElementById('waiveModal'));
});
let calcData     = [];
let currentCalcConfig = null;

// ── Config CRUD ─────────────────────────────────────────────────────────────
function openConfigModal() {
    document.getElementById('cfgId').value     = '';
    document.getElementById('cfgName').value   = '';
    document.getElementById('cfgRate').value   = '';
    document.getElementById('cfgGrace').value  = '0';
    document.getElementById('cfgAppliesTo').value = 'receivable';
    document.getElementById('cfgMethod').value = 'simple';
    document.getElementById('cfgFreq').value   = 'monthly';
    document.getElementById('cfgAccount').value= '';
    document.getElementById('configModalTitle').innerHTML =
        '<i class="fas fa-percentage me-2"></i>New Interest Configuration';
    cfgModal.show();
}

function editConfig(c) {
    document.getElementById('cfgId').value       = c.id;
    document.getElementById('cfgName').value     = c.name;
    document.getElementById('cfgRate').value     = c.rate_pct;
    document.getElementById('cfgGrace').value    = c.grace_days;
    document.getElementById('cfgAppliesTo').value= c.applies_to;
    document.getElementById('cfgMethod').value   = c.calc_method;
    document.getElementById('cfgFreq').value     = c.calc_frequency;
    document.getElementById('cfgAccount').value  = c.account_id || '';
    document.getElementById('configModalTitle').innerHTML =
        '<i class="fas fa-edit me-2"></i>Edit: ' + c.name;
    cfgModal.show();
}

function saveConfig() {
    const name = document.getElementById('cfgName').value.trim();
    const rate = document.getElementById('cfgRate').value;
    if (!name)              { showToast('Name is required.','warning'); return; }
    if (!rate || rate <= 0) { showToast('Rate must be > 0.','warning'); return; }
    fetch(INT_URL, {method:'POST', body: new URLSearchParams({
        action: 'save_config',
        id:         document.getElementById('cfgId').value,
        name, rate_pct: rate,
        grace_days: document.getElementById('cfgGrace').value,
        applies_to: document.getElementById('cfgAppliesTo').value,
        calc_method:document.getElementById('cfgMethod').value,
        calc_frequency:document.getElementById('cfgFreq').value,
        account_id: document.getElementById('cfgAccount').value,
    })})
    .then(r=>r.json())
    .then(res=>{showToast(res.msg,res.ok?'success':'danger');if(res.ok){cfgModal.hide();setTimeout(()=>location.reload(),600);}});
}

// ── Calculate ───────────────────────────────────────────────────────────────
function openCalculate(configId, name) {
    document.getElementById('calcConfigId').value = configId;
    const tab = document.querySelector('[href="#tabCalculate"]');
    bootstrap.Tab.getOrCreateInstance(tab).show();
}

function runCalculation() {
    const configId = document.getElementById('calcConfigId').value;
    const asOf     = document.getElementById('calcAsOf').value;
    if (!configId) { showToast('Select a configuration.','warning'); return; }

    fetch(INT_URL, {method:'POST', body: new URLSearchParams({
        action:'calculate', config_id:configId, as_of_date:asOf
    })})
    .then(r=>r.json())
    .then(res => {
        if (!res.ok) { showToast(res.msg,'danger'); return; }
        calcData = res.results;
        currentCalcConfig = res.config;
        renderCalcResults();
        document.getElementById('calcResults').style.display = '';
    });
}

function renderCalcResults() {
    const tbody = document.getElementById('calcResultsBody');
    if (!calcData.length) {
        tbody.innerHTML = '<tr><td colspan="9" class="text-muted text-center py-3">No overdue invoices found.</td></tr>';
        document.getElementById('calcTotalInterest').textContent = '0.00';
        return;
    }
    let totalInterest = 0;
    tbody.innerHTML = calcData.map((r,i) => {
        totalInterest += r.interest;
        const disabled  = r.already_calc ? 'disabled' : '';
        const checked   = !r.already_calc ? 'checked' : '';
        const existBadge= r.already_calc
            ? '<span class="badge bg-info text-dark ms-1">Already calculated</span>'
            : '';
        return `<tr class="${r.already_calc ? 'table-secondary' : ''}">
            <td><input type="checkbox" class="calc-chk" data-index="${i}" ${checked} ${disabled}></td>
            <td>${r.voucher_no}${existBadge}</td>
            <td>${r.party_name}</td>
            <td class="${r.days_overdue > 30 ? 'text-danger' : ''}">${r.due_date}</td>
            <td class="text-end">${parseFloat(r.balance_due).toFixed(2)}</td>
            <td class="text-center text-danger fw-semibold">${r.days_overdue}</td>
            <td class="text-center">${r.net_days}</td>
            <td class="text-end fw-bold text-danger">${parseFloat(r.interest).toFixed(2)}</td>
            <td class="text-center"><span class="badge bg-warning text-dark">Pending</span></td>
        </tr>`;
    }).join('');
    document.getElementById('calcTotalInterest').textContent =
        totalInterest.toLocaleString('en',{minimumFractionDigits:2,maximumFractionDigits:2});
}

function selectAll(val) {
    document.querySelectorAll('.calc-chk:not(:disabled)').forEach(c => c.checked = val);
    document.getElementById('selectAllChk').checked = val;
}

function postSelected() {
    const selected = [];
    document.querySelectorAll('.calc-chk:checked').forEach(chk => {
        selected.push(calcData[parseInt(chk.dataset.index)]);
    });
    if (!selected.length) { showToast('Select at least one entry.','warning'); return; }
    if (!confirm(`Post interest for ${selected.length} invoice(s)?`)) return;

    fetch(INT_URL, {method:'POST', body: new URLSearchParams({
        action:      'post_interest',
        config_id:   document.getElementById('calcConfigId').value,
        as_of_date:  document.getElementById('calcAsOf').value,
        entries:     JSON.stringify(selected),
    })})
    .then(r=>r.json())
    .then(res=>{showToast(res.msg,res.ok?'success':'danger');if(res.ok)setTimeout(()=>location.reload(),800);});
}

// ── Waive ───────────────────────────────────────────────────────────────────
function openWaiveModal(ledgerId) {
    document.getElementById('waiveLedgerId').value = ledgerId;
    document.getElementById('waiveReason').value   = '';
    waiveModal.show();
}
function submitWaive() {
    const reason = document.getElementById('waiveReason').value.trim();
    if (!reason) { showToast('Enter a reason.','warning'); return; }
    fetch(INT_URL, {method:'POST', body: new URLSearchParams({
        action:'waive',
        ledger_id: document.getElementById('waiveLedgerId').value,
        reason,
    })})
    .then(r=>r.json())
    .then(res=>{showToast(res.msg,res.ok?'success':'danger');if(res.ok){waiveModal.hide();setTimeout(()=>location.reload(),700);}});
}
</script>

<?php include '../../templates/footer.php'; ?>
