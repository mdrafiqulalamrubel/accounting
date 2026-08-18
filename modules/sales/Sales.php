<?php
/**
 * Sales.php — Phase 6 Sales Module Model
 * Handles: Sales Invoice, Sales Order, Delivery Note, Credit Note
 *
 * invoice_type values used:
 *   'sales'          → Sales Invoice   (SI)
 *   'sales_order'    → Sales Order     (SO)
 *   'delivery_note'  → Delivery Note   (DN)
 *   (credit notes stored in credit_notes table, voucher type CN)
 */
class Sales
{
    // ---------------------------------------------------------------
    // INVOICE LIST (paginated with filters)
    // ---------------------------------------------------------------
    public static function getList(
        int    $companyId,
        string $invoiceType,
        array  $filters  = [],
        int    $page     = 1,
        int    $perPage  = 25
    ): array {
        $where  = ['i.company_id = ?', 'i.invoice_type = ?'];
        $params = [$companyId, $invoiceType];

        if (!empty($filters['party_id'])) {
            $where[]  = 'i.party_id = ?';
            $params[] = (int)$filters['party_id'];
        }
        if (!empty($filters['status'])) {
            $where[]  = 'i.status = ?';
            $params[] = $filters['status'];
        }
        if (!empty($filters['from_date'])) {
            $where[]  = 'i.invoice_date >= ?';
            $params[] = $filters['from_date'];
        }
        if (!empty($filters['to_date'])) {
            $where[]  = 'i.invoice_date <= ?';
            $params[] = $filters['to_date'];
        }
        if (!empty($filters['search'])) {
            $s        = '%' . $filters['search'] . '%';
            $where[]  = '(i.voucher_no LIKE ? OR p.name LIKE ? OR i.narration LIKE ?)';
            $params   = array_merge($params, [$s, $s, $s]);
        }

        $whereStr = implode(' AND ', $where);
        $offset   = ($page - 1) * $perPage;

        $total = (int) Database::fetchOne(
            "SELECT COUNT(*) AS cnt
             FROM invoices i
             LEFT JOIN parties p ON p.id = i.party_id
             WHERE $whereStr",
            $params
        )['cnt'];

        $rows = Database::fetchAll(
            "SELECT i.*,
                    p.name          AS party_name,
                    p.phone         AS party_phone,
                    p.email         AS party_email,
                    b.name          AS branch_name
             FROM invoices i
             LEFT JOIN parties  p ON p.id = i.party_id
             LEFT JOIN branches b ON b.id = i.branch_id
             WHERE $whereStr
             ORDER BY i.invoice_date DESC, i.id DESC
             LIMIT $perPage OFFSET $offset",
            $params
        );

        return [
            'rows'        => $rows,
            'total'       => $total,
            'page'        => $page,
            'per_page'    => $perPage,
            'total_pages' => (int) ceil($total / $perPage),
        ];
    }

    // ---------------------------------------------------------------
    // FIND SINGLE INVOICE
    // ---------------------------------------------------------------
    public static function find(int $id, int $companyId): ?array
    {
        $inv = Database::fetchOne(
            'SELECT i.*,
                    p.name              AS party_name,
                    p.email             AS party_email,
                    p.phone             AS party_phone,
                    p.mobile            AS party_mobile,
                    p.address_line1,
                    p.address_line2,
                    p.city,
                    p.state,
                    p.country,
                    p.pincode,
                    p.gstin             AS party_gstin,
                    p.credit_days,
                    b.name              AS branch_name,
                    cur.symbol          AS currency_symbol,
                    fy.name             AS fiscal_year_name
             FROM invoices i
             LEFT JOIN parties      p   ON p.id   = i.party_id
             LEFT JOIN branches     b   ON b.id   = i.branch_id
             LEFT JOIN currencies   cur ON cur.id = i.currency_id
             LEFT JOIN fiscal_years fy  ON fy.id  = i.fiscal_year_id
             WHERE i.id = ? AND i.company_id = ?',
            [$id, $companyId]
        );
        return $inv;
    }

    // ---------------------------------------------------------------
    // GET LINE ITEMS FOR AN INVOICE
    // ---------------------------------------------------------------
    public static function getItems(int $invoiceId): array
    {
        return Database::fetchAll(
            'SELECT ii.*,
                    it.name     AS item_name,
                    it.code     AS item_code,
                    it.item_type,
                    u.symbol    AS unit_symbol
             FROM invoice_items ii
             JOIN items it ON it.id = ii.item_id
             LEFT JOIN units u ON u.id = ii.unit_id
             WHERE ii.invoice_id = ?
             ORDER BY ii.line_order ASC',
            [$invoiceId]
        );
    }

    // ---------------------------------------------------------------
    // GET PAYMENTS FOR AN INVOICE
    // ---------------------------------------------------------------
    public static function getPayments(int $invoiceId): array
    {
        return Database::fetchAll(
            'SELECT ip.*,
                    ca.name AS bank_account_name
             FROM invoice_payments ip
             LEFT JOIN chart_of_accounts ca ON ca.id = ip.bank_account_id
             WHERE ip.invoice_id = ?
             ORDER BY ip.payment_date ASC',
            [$invoiceId]
        );
    }

    // ---------------------------------------------------------------
    // CREATE INVOICE (Sales Invoice / Sales Order / Delivery Note)
    // ---------------------------------------------------------------
    public static function create(array $data, array $lines, int $companyId): int
    {
        if (empty($lines)) {
            throw new Exception('At least one line item is required.');
        }

        $fy = Company::getActiveFiscalYear($companyId);
        if (!$fy) throw new Exception('No active fiscal year found.');

        // Voucher type map
        $typeMap = [
            'sales'         => 'SI',
            'sales_order'   => 'SO',
            'delivery_note' => 'DN',
        ];
        $voucherType = $typeMap[$data['invoice_type']] ?? 'SI';
        $voucherNo   = Company::nextVoucherNo($voucherType, $companyId, Auth::branchId());

        // Compute totals from lines
        $totals = self::computeTotals($lines);

        Database::beginTransaction();
        try {
            $invoiceId = Database::execute(
                'INSERT INTO invoices
                 (company_id, branch_id, invoice_type, voucher_no, invoice_date,
                  due_date, party_id, price_list_id, currency_id, exchange_rate,
                  fiscal_year_id, subtotal, discount_amount, discount_pct,
                  taxable_amount, total_tax, grand_total, balance_due,
                  narration, terms, shipping_charges, status, created_by)
                 VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
                [
                    $companyId,
                    Auth::branchId(),
                    $data['invoice_type'],
                    $voucherNo,
                    $data['invoice_date'],
                    $data['due_date']          ?? null,
                    (int) $data['party_id'],
                    $data['price_list_id']     ?: null,
                    $data['currency_id']       ?: null,
                    (float)($data['exchange_rate'] ?? 1),
                    $fy['id'],
                    $totals['subtotal'],
                    $totals['discount_amount'],
                    $totals['discount_pct'],
                    $totals['taxable_amount'],
                    $totals['total_tax'],
                    $totals['grand_total'],
                    $totals['grand_total'],     // balance_due = grand_total on creation
                    $data['narration']         ?? null,
                    $data['terms']             ?? null,
                    (float)($data['shipping_charges'] ?? 0),
                    'draft',
                    Auth::id(),
                ]
            );

            // Insert line items
            foreach ($lines as $i => $line) {
                Database::execute(
                    'INSERT INTO invoice_items
                     (invoice_id, item_id, description, unit_id, qty, free_qty,
                      rate, discount_pct, discount_amount, taxable_amount,
                      cgst_rate, sgst_rate, igst_rate, cess_rate,
                      cgst_amount, sgst_amount, igst_amount, cess_amount,
                      total_amount, line_order)
                     VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
                    [
                        $invoiceId,
                        (int) $line['item_id'],
                        $line['description']    ?? null,
                        $line['unit_id']        ?: null,
                        (float)($line['qty']    ?? 1),
                        (float)($line['free_qty'] ?? 0),
                        (float) $line['rate'],
                        (float)($line['discount_pct']    ?? 0),
                        (float)($line['discount_amount'] ?? 0),
                        (float)($line['taxable_amount']  ?? 0),
                        (float)($line['cgst_rate']   ?? 0),
                        (float)($line['sgst_rate']   ?? 0),
                        (float)($line['igst_rate']   ?? 0),
                        (float)($line['cess_rate']   ?? 0),
                        (float)($line['cgst_amount'] ?? 0),
                        (float)($line['sgst_amount'] ?? 0),
                        (float)($line['igst_amount'] ?? 0),
                        (float)($line['cess_amount'] ?? 0),
                        (float)($line['total_amount'] ?? 0),
                        $i,
                    ]
                );
            }

            Database::commit();
            return $invoiceId;

        } catch (Throwable $e) {
            Database::rollBack();
            throw $e;
        }
    }

    // ---------------------------------------------------------------
    // CONFIRM INVOICE (draft → confirmed, posts journal entry)
    // ---------------------------------------------------------------
    public static function confirm(int $id, int $companyId): void
    {
        $inv = self::find($id, $companyId);
        if (!$inv)                      throw new Exception('Invoice not found.');
        if ($inv['status'] !== 'draft') throw new Exception('Only draft invoices can be confirmed.');
        if ($inv['invoice_type'] === 'sales_order') {
            // Sales orders don't post journal entries, just confirm
            Database::execute(
                'UPDATE invoices SET status="confirmed", updated_at=NOW() WHERE id=? AND company_id=?',
                [$id, $companyId]
            );
            return;
        }

        $lines   = self::getItems($id);
        $company = Company::getCurrent();

        // Get party's AR account
        $party = Database::fetchOne(
            'SELECT account_id FROM parties WHERE id = ?', [$inv['party_id']]
        );
        $arAccountId = $party['account_id'] ?? null;
        if (!$arAccountId) {
            throw new Exception('Customer has no linked AR account. Please link an account in Customer Master.');
        }

        // Build journal lines: DR Accounts Receivable, CR Sales, CR Tax accounts
        $jeLines = [];

        // Debit AR (grand total)
        $jeLines[] = [
            'account_id' => $arAccountId,
            'dr_amount'  => (float) $inv['grand_total'],
            'cr_amount'  => 0,
            'narration'  => 'AR — ' . $inv['voucher_no'],
        ];

        // Credit Sales Account per item
        $salesByAccount = [];
        foreach ($lines as $line) {
            $item = Database::fetchOne(
                'SELECT sales_account_id FROM items WHERE id = ?', [$line['item_id']]
            );
            $salesAccId = $item['sales_account_id'] ?? null;
            if ($salesAccId) {
                $salesByAccount[$salesAccId] = ($salesByAccount[$salesAccId] ?? 0)
                    + (float) $line['taxable_amount'];
            }
        }
        foreach ($salesByAccount as $accId => $amount) {
            $jeLines[] = [
                'account_id' => $accId,
                'dr_amount'  => 0,
                'cr_amount'  => $amount,
                'narration'  => 'Sales — ' . $inv['voucher_no'],
            ];
        }

        // Tax lines (IGST/CGST/SGST aggregated)
        $taxTotals = [
            'cgst' => 0.0, 'sgst' => 0.0, 'igst' => 0.0, 'cess' => 0.0,
        ];
        foreach ($lines as $line) {
            $taxTotals['cgst'] += (float) $line['cgst_amount'];
            $taxTotals['sgst'] += (float) $line['sgst_amount'];
            $taxTotals['igst'] += (float) $line['igst_amount'];
            $taxTotals['cess'] += (float) $line['cess_amount'];
        }
        foreach ($taxTotals as $component => $amount) {
            if ($amount > 0) {
                // Find tax account for this component
                $taxAcc = Database::fetchOne(
                    'SELECT tr.account_id FROM tax_rates tr
                     JOIN tax_categories tc ON tc.id = tr.tax_category_id
                     WHERE tr.company_id = ? AND tr.component = ?
                     LIMIT 1',
                    [$companyId, $component]
                );
                if ($taxAcc && $taxAcc['account_id']) {
                    $jeLines[] = [
                        'account_id' => $taxAcc['account_id'],
                        'dr_amount'  => 0,
                        'cr_amount'  => $amount,
                        'narration'  => strtoupper($component) . ' — ' . $inv['voucher_no'],
                    ];
                }
            }
        }

        // If no specific sales/tax accounts found, fallback to simple 2-line JV
        if (count($jeLines) === 1) {
            // Just debit AR, credit generic income
            $defaultIncome = Database::fetchOne(
                'SELECT id FROM chart_of_accounts
                 WHERE company_id=? AND account_type_id IN
                   (SELECT id FROM account_types WHERE code IN ("INCOME"))
                 AND is_group=0 LIMIT 1',
                [$companyId]
            );
            if ($defaultIncome) {
                $jeLines[] = [
                    'account_id' => $defaultIncome['id'],
                    'dr_amount'  => 0,
                    'cr_amount'  => (float) $inv['grand_total'],
                    'narration'  => 'Sales — ' . $inv['voucher_no'],
                ];
            }
        }

        // Post journal entry
        Database::beginTransaction();
        try {
            $fy    = Company::getActiveFiscalYear($companyId);
            $jeNo  = Company::nextVoucherNo('SI', $companyId, Auth::branchId());

            $totalDr = array_sum(array_column($jeLines, 'dr_amount'));
            $totalCr = array_sum(array_column($jeLines, 'cr_amount'));

            $jeId = Database::execute(
                'INSERT INTO journal_entries
                 (company_id, branch_id, fiscal_year_id, voucher_no, voucher_type,
                  entry_date, narration, total_debit, total_credit, status, created_by)
                 VALUES (?,?,?,?,?,?,?,?,?,?,?)',
                [
                    $companyId,
                    Auth::branchId(),
                    $fy['id'],
                    $inv['voucher_no'],
                    'SI',
                    $inv['invoice_date'],
                    'Sales Invoice: ' . $inv['voucher_no'],
                    $totalDr,
                    $totalCr,
                    'posted',
                    Auth::id(),
                ]
            );

            foreach ($jeLines as $i => $jl) {
                Database::execute(
                    'INSERT INTO journal_lines
                     (journal_entry_id, account_id, dr_amount, cr_amount, narration, line_order)
                     VALUES (?,?,?,?,?,?)',
                    [$jeId, $jl['account_id'], $jl['dr_amount'], $jl['cr_amount'], $jl['narration'], $i]
                );
            }

            Database::execute(
                'UPDATE invoices
                 SET status="confirmed", journal_entry_id=?, updated_at=NOW()
                 WHERE id=? AND company_id=?',
                [$jeId, $id, $companyId]
            );

            Database::commit();
        } catch (Throwable $e) {
            Database::rollBack();
            throw $e;
        }
    }

    // ---------------------------------------------------------------
    // RECORD PAYMENT AGAINST INVOICE
    // ---------------------------------------------------------------
    public static function recordPayment(
        int   $invoiceId,
        int   $companyId,
        array $data
    ): int {
        $inv = self::find($invoiceId, $companyId);
        if (!$inv) throw new Exception('Invoice not found.');

        $amount = (float) $data['amount'];
        if ($amount <= 0) throw new Exception('Payment amount must be positive.');
        if ($amount > (float) $inv['balance_due'] + 0.01) {
            throw new Exception('Payment exceeds balance due.');
        }

        Database::beginTransaction();
        try {
            $pmtId = Database::execute(
                'INSERT INTO invoice_payments
                 (company_id, invoice_id, payment_date, amount, payment_mode,
                  cheque_no, cheque_date, bank_account_id, narration)
                 VALUES (?,?,?,?,?,?,?,?,?)',
                [
                    $companyId,
                    $invoiceId,
                    $data['payment_date'],
                    $amount,
                    $data['payment_mode'] ?? 'cash',
                    $data['cheque_no']         ?? null,
                    $data['cheque_date']        ?? null,
                    $data['bank_account_id']    ?: null,
                    $data['narration']          ?? null,
                ]
            );

            // Update paid_amount and balance_due
            $newPaid = (float)$inv['paid_amount'] + $amount;
            $newBal  = (float)$inv['grand_total'] - $newPaid;
            $status  = $newBal <= 0.01 ? 'paid' : 'partial';

            Database::execute(
                'UPDATE invoices SET paid_amount=?, balance_due=?, status=?, updated_at=NOW()
                 WHERE id=? AND company_id=?',
                [$newPaid, max(0, $newBal), $status, $invoiceId, $companyId]
            );

            Database::commit();
            return $pmtId;
        } catch (Throwable $e) {
            Database::rollBack();
            throw $e;
        }
    }

    // ---------------------------------------------------------------
    // CANCEL INVOICE
    // ---------------------------------------------------------------
    public static function cancel(int $id, int $companyId): void
    {
        $inv = self::find($id, $companyId);
        if (!$inv) throw new Exception('Invoice not found.');
        if (in_array($inv['status'], ['paid', 'cancelled'])) {
            throw new Exception('Cannot cancel a paid or already cancelled invoice.');
        }
        Database::execute(
            'UPDATE invoices SET status="cancelled", updated_at=NOW() WHERE id=? AND company_id=?',
            [$id, $companyId]
        );
    }

    // ---------------------------------------------------------------
    // CONVERT SALES ORDER → DELIVERY NOTE OR SALES INVOICE
    // ---------------------------------------------------------------
    public static function convertOrder(
        int    $orderId,
        int    $companyId,
        string $targetType  // 'delivery_note' or 'sales'
    ): int {
        $order = self::find($orderId, $companyId);
        if (!$order || $order['invoice_type'] !== 'sales_order') {
            throw new Exception('Sales Order not found.');
        }
        if ($order['status'] === 'cancelled') {
            throw new Exception('Cannot convert a cancelled order.');
        }

        $lines = self::getItems($orderId);
        if (empty($lines)) throw new Exception('Order has no items.');

        // Reformat lines for create()
        $newLines = array_map(fn($l) => [
            'item_id'        => $l['item_id'],
            'description'    => $l['description'],
            'unit_id'        => $l['unit_id'],
            'qty'            => $l['qty'],
            'free_qty'       => $l['free_qty'],
            'rate'           => $l['rate'],
            'discount_pct'   => $l['discount_pct'],
            'discount_amount'=> $l['discount_amount'],
            'taxable_amount' => $l['taxable_amount'],
            'cgst_rate'      => $l['cgst_rate'],
            'sgst_rate'      => $l['sgst_rate'],
            'igst_rate'      => $l['igst_rate'],
            'cess_rate'      => $l['cess_rate'],
            'cgst_amount'    => $l['cgst_amount'],
            'sgst_amount'    => $l['sgst_amount'],
            'igst_amount'    => $l['igst_amount'],
            'cess_amount'    => $l['cess_amount'],
            'total_amount'   => $l['total_amount'],
        ], $lines);

        $newData = [
            'invoice_type'    => $targetType,
            'invoice_date'    => date('Y-m-d'),
            'due_date'        => $order['due_date'],
            'party_id'        => $order['party_id'],
            'price_list_id'   => $order['price_list_id'],
            'currency_id'     => $order['currency_id'],
            'exchange_rate'   => $order['exchange_rate'],
            'narration'       => 'Converted from ' . $order['voucher_no'],
            'terms'           => $order['terms'],
            'shipping_charges'=> $order['shipping_charges'],
        ];

        $newId = self::create($newData, $newLines, $companyId);

        // Mark order as confirmed (fulfilled)
        Database::execute(
            'UPDATE invoices SET status="confirmed", ref_invoice_id=?, updated_at=NOW()
             WHERE id=? AND company_id=?',
            [$newId, $orderId, $companyId]
        );

        return $newId;
    }

    // ---------------------------------------------------------------
    // SUMMARY STATS (for dashboard cards)
    // ---------------------------------------------------------------
    public static function getSummary(int $companyId, string $fromDate, string $toDate): array
    {
        $rows = Database::fetchAll(
            "SELECT invoice_type, status,
                    COUNT(*)           AS count,
                    SUM(grand_total)   AS total_amount,
                    SUM(balance_due)   AS total_due
             FROM invoices
             WHERE company_id  = ?
               AND invoice_type IN ('sales','sales_order','delivery_note')
               AND invoice_date BETWEEN ? AND ?
               AND status NOT IN ('cancelled')
             GROUP BY invoice_type, status",
            [$companyId, $fromDate, $toDate]
        );

        $summary = [
            'sales'         => ['count'=>0,'amount'=>0,'due'=>0],
            'sales_order'   => ['count'=>0,'amount'=>0,'due'=>0],
            'delivery_note' => ['count'=>0,'amount'=>0,'due'=>0],
            'overdue'       => 0,
        ];

        foreach ($rows as $row) {
            $t = $row['invoice_type'];
            if (isset($summary[$t])) {
                $summary[$t]['count']  += (int)$row['count'];
                $summary[$t]['amount'] += (float)$row['total_amount'];
                $summary[$t]['due']    += (float)$row['total_due'];
            }
        }

        // Overdue count
        $overdue = Database::fetchOne(
            "SELECT COUNT(*) AS cnt FROM invoices
             WHERE company_id=? AND invoice_type='sales'
               AND status NOT IN ('paid','cancelled')
               AND due_date < CURDATE()",
            [$companyId]
        );
        $summary['overdue'] = (int)($overdue['cnt'] ?? 0);

        return $summary;
    }

    // ---------------------------------------------------------------
    // GENERATE QR CODE DATA (UPI Payment)
    // ---------------------------------------------------------------
    public static function generateUpiQrData(array $company, array $invoice): string
    {
        // UPI deep-link format
        $upiId     = $company['upi_id']    ?? '';
        $payeeName = urlencode($company['name'] ?? '');
        $amount    = number_format((float)$invoice['balance_due'], 2, '.', '');
        $tn        = urlencode('INV-' . $invoice['voucher_no']);
        $currency  = 'INR';

        if (!$upiId) return '';

        return "upi://pay?pa={$upiId}&pn={$payeeName}&am={$amount}&cu={$currency}&tn={$tn}";
    }

    // ---------------------------------------------------------------
    // PRIVATE: Compute invoice totals from lines array
    // ---------------------------------------------------------------
    public static function computeTotals(array $lines): array
    {
        $subtotal       = 0.0;
        $discountAmount = 0.0;
        $taxableAmount  = 0.0;
        $totalTax       = 0.0;

        foreach ($lines as &$line) {
            $qty         = (float)($line['qty']   ?? 1);
            $rate        = (float)($line['rate']  ?? 0);
            $discPct     = (float)($line['discount_pct']    ?? 0);
            $lineTotal   = $qty * $rate;
            $lineDisc    = $lineTotal * $discPct / 100;
            $lineTaxable = $lineTotal - $lineDisc;

            $cgstRate = (float)($line['cgst_rate'] ?? 0);
            $sgstRate = (float)($line['sgst_rate'] ?? 0);
            $igstRate = (float)($line['igst_rate'] ?? 0);
            $cessRate = (float)($line['cess_rate'] ?? 0);

            $cgstAmt  = $lineTaxable * $cgstRate / 100;
            $sgstAmt  = $lineTaxable * $sgstRate / 100;
            $igstAmt  = $lineTaxable * $igstRate / 100;
            $cessAmt  = $lineTaxable * $cessRate / 100;
            $lineTax  = $cgstAmt + $sgstAmt + $igstAmt + $cessAmt;

            $line['discount_amount'] = $lineDisc;
            $line['taxable_amount']  = $lineTaxable;
            $line['cgst_amount']     = $cgstAmt;
            $line['sgst_amount']     = $sgstAmt;
            $line['igst_amount']     = $igstAmt;
            $line['cess_amount']     = $cessAmt;
            $line['total_amount']    = $lineTaxable + $lineTax;

            $subtotal       += $lineTotal;
            $discountAmount += $lineDisc;
            $taxableAmount  += $lineTaxable;
            $totalTax       += $lineTax;
        }
        unset($line);

        $grandTotal = $taxableAmount + $totalTax;
        $discPct    = $subtotal > 0 ? ($discountAmount / $subtotal * 100) : 0;

        return compact(
            'subtotal', 'discountAmount', 'discPct',
            'taxableAmount', 'totalTax', 'grandTotal'
        );
    }
}
