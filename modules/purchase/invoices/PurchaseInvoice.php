<?php
/**
 * PurchaseInvoice.php — Purchase Invoice (Bill) model
 * Works with parties table for suppliers
 */
class PurchaseInvoice
{
    // ── List ─────────────────────────────────────────────────

    public static function getList(
        int   $companyId,
        array $filters  = [],
        int   $page     = 1,
        int   $perPage  = 25
    ): array {
        $where  = ['pi.company_id = ?'];
        $params = [$companyId];

        if (!empty($filters['supplier_id'])) {
            $where[] = 'pi.supplier_id = ?'; 
            $params[] = (int)$filters['supplier_id'];
        }
        if (!empty($filters['status'])) {
            $where[] = 'pi.status = ?'; 
            $params[] = $filters['status'];
        }
        if (!empty($filters['from_date'])) {
            $where[] = 'pi.invoice_date >= ?'; 
            $params[] = $filters['from_date'];
        }
        if (!empty($filters['to_date'])) {
            $where[] = 'pi.invoice_date <= ?'; 
            $params[] = $filters['to_date'];
        }
        if (!empty($filters['overdue'])) {
            $where[] = 'pi.due_date < CURDATE() AND pi.status IN ("posted","partial")';
        }
        if (!empty($filters['search'])) {
            $where[] = '(pi.invoice_number LIKE ? OR pi.supplier_invoice_no LIKE ? OR p.name LIKE ?)';
            $q = '%'.$filters['search'].'%';
            $params[] = $q; 
            $params[] = $q; 
            $params[] = $q;
        }

        $whereStr = implode(' AND ', $where);
        $offset   = ($page - 1) * $perPage;

        $total = (int)Database::fetchOne(
            "SELECT COUNT(*) AS cnt
             FROM purchase_invoices pi
             JOIN parties p ON p.id = pi.supplier_id
             WHERE $whereStr", $params
        )['cnt'];

        $rows = Database::fetchAll(
            "SELECT pi.*, p.name AS supplier_name, p.gstin AS supplier_gstin,
                    p.code AS supplier_code, p.credit_days
             FROM purchase_invoices pi
             JOIN parties p ON p.id = pi.supplier_id
             WHERE $whereStr
             ORDER BY pi.invoice_date DESC, pi.id DESC
             LIMIT $perPage OFFSET $offset", $params
        );

        return [
            'rows'        => $rows,
            'total'       => $total,
            'page'        => $page,
            'per_page'    => $perPage,
            'total_pages' => (int)ceil($total / $perPage),
        ];
    }

    public static function find(int $id, int $companyId): ?array
    {
        return Database::fetchOne(
            'SELECT pi.*, p.name AS supplier_name, p.gstin AS supplier_gstin,
                    p.address_line1, p.city, p.state, p.pincode, p.state_code,
                    p.phone AS supplier_phone, p.email AS supplier_email,
                    p.code AS supplier_code, p.credit_days
             FROM purchase_invoices pi
             JOIN parties p ON p.id = pi.supplier_id
             WHERE pi.id=? AND pi.company_id=?',
            [$id, $companyId]
        );
    }

    public static function getItems(int $piId): array
    {
        return Database::fetchAll(
            'SELECT pii.*, i.name AS item_name, i.item_code,
                    u.symbol AS unit_symbol, tc.name AS tax_cat_name
             FROM purchase_invoice_items pii
             JOIN items i ON i.id = pii.item_id
             LEFT JOIN units u ON u.id = pii.unit_id
             LEFT JOIN tax_categories tc ON tc.id = pii.tax_category_id
             WHERE pii.pi_id=? ORDER BY pii.line_order',
            [$piId]
        );
    }

    // ── Create ───────────────────────────────────────────────

    public static function create(array $header, array $lines, int $companyId): int
    {
        $fy = Company::getActiveFiscalYear($companyId);
        if (!$fy) throw new Exception('No active fiscal year.');
        if (empty($lines)) throw new Exception('At least one line item required.');

        $invoiceNumber = self::generateNumber($companyId);
        $totals        = self::calcTotals($lines);
        $dueDate       = self::calcDueDate($header, $companyId);

        $pdo = Database::getInstance();
        $pdo->beginTransaction();
        try {
            $piId = Database::execute(
                'INSERT INTO purchase_invoices
                 (company_id, branch_id, supplier_id, warehouse_id,
                  fiscal_year_id, invoice_number, invoice_date, due_date,
                  supplier_invoice_no, supplier_invoice_date, currency_id, exchange_rate,
                  place_of_supply, is_igst, subtotal, discount_pct, discount_amount,
                  taxable_amount, cgst_amount, sgst_amount, igst_amount, cess_amount,
                  tds_amount, other_charges, round_off, grand_total, balance_due,
                  status, narration, created_by)
                 VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
                [
                    $companyId,
                    Auth::branchId(),
                    (int)$header['supplier_id'],
                    $header['warehouse_id']         ?: null,
                    $fy['id'],
                    $invoiceNumber,
                    $header['invoice_date'],
                    $dueDate,
                    $header['supplier_invoice_no'] ?? null,
                    $header['supplier_invoice_date'] ?: null,
                    $header['currency_id']          ?: null,
                    (float)($header['exchange_rate'] ?? 1),
                    $header['place_of_supply']      ?? null,
                    (int)($header['is_igst']        ?? 0),
                    $totals['subtotal'],
                    (float)($header['discount_pct'] ?? 0),
                    $totals['discount_amount'],
                    $totals['taxable_amount'],
                    $totals['cgst_amount'],
                    $totals['sgst_amount'],
                    $totals['igst_amount'],
                    $totals['cess_amount'],
                    (float)($header['tds_amount']   ?? 0),
                    (float)($header['other_charges'] ?? 0),
                    (float)($header['round_off']    ?? 0),
                    $totals['grand_total'],
                    $totals['grand_total'],   // balance_due = grand_total initially
                    'draft',
                    $header['narration']            ?? null,
                    Auth::id(),
                ]
            );

            // Insert line items
            $stmt = $pdo->prepare(
                'INSERT INTO purchase_invoice_items
                 (pi_id, item_id, description, hsn_code,
                  unit_id, qty, rate, discount_pct, discount_amount, taxable_amount,
                  tax_category_id, cgst_rate, sgst_rate, igst_rate, cess_rate,
                  cgst_amount, sgst_amount, igst_amount, cess_amount,
                  total_amount, warehouse_id, line_order)
                 VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)'
            );
            foreach ($lines as $i => $line) {
                $stmt->execute([
                    $piId,
                    (int)$line['item_id'],
                    $line['description']     ?? null,
                    $line['hsn_code']        ?? null,
                    $line['unit_id']         ?: null,
                    (float)$line['qty'],
                    (float)$line['rate'],
                    (float)($line['discount_pct']    ?? 0),
                    (float)($line['discount_amount']  ?? 0),
                    (float)$line['taxable_amount'],
                    $line['tax_category_id'] ?: null,
                    (float)($line['cgst_rate']    ?? 0),
                    (float)($line['sgst_rate']    ?? 0),
                    (float)($line['igst_rate']    ?? 0),
                    (float)($line['cess_rate']    ?? 0),
                    (float)($line['cgst_amount']  ?? 0),
                    (float)($line['sgst_amount']  ?? 0),
                    (float)($line['igst_amount']  ?? 0),
                    (float)($line['cess_amount']  ?? 0),
                    (float)$line['total_amount'],
                    $line['warehouse_id']    ?: null,
                    $i,
                ]);
            }

            $pdo->commit();
            return $piId;
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    // ── Post Invoice → Create Journal Entry ──────────────────

    public static function post(int $piId, int $companyId): void
    {
        $pi    = self::find($piId, $companyId);
        if (!$pi) throw new Exception('Invoice not found.');
        if ($pi['status'] !== 'draft') throw new Exception('Only draft invoices can be posted.');

        $fy = Company::getActiveFiscalYear($companyId);
        if (!$fy) throw new Exception('No active fiscal year.');

        // Get or create supplier payable account
        $supplierAccount = self::getOrCreateSupplierAccount($pi['supplier_id'], $pi['supplier_name'], $companyId);

        $items    = self::getItems($piId);

        $voucherNo = Company::nextVoucherNo('BPV', $companyId, Auth::branchId());

        $pdo = Database::getInstance();
        $pdo->beginTransaction();
        try {
            // Build journal lines
            $jeLines = [];

            // 1. Purchase account(s) — Debit each item's purchase account
            $purchaseSummary = [];
            foreach ($items as $item) {
                $itemRec = Database::fetchOne(
                    'SELECT purchase_account_id FROM items WHERE id=?', [$item['item_id']]
                );
                $accId = $itemRec['purchase_account_id'] ?? null;
                if ($accId) {
                    $purchaseSummary[$accId] = ($purchaseSummary[$accId] ?? 0) + (float)$item['taxable_amount'];
                } else {
                    // Default purchase account
                    $defaultPurchase = Database::fetchOne(
                        "SELECT id FROM chart_of_accounts WHERE company_id=? AND code='5000' LIMIT 1",
                        [$companyId]
                    );
                    if ($defaultPurchase) {
                        $accId = $defaultPurchase['id'];
                        $purchaseSummary[$accId] = ($purchaseSummary[$accId] ?? 0) + (float)$item['taxable_amount'];
                    }
                }
            }
            foreach ($purchaseSummary as $accId => $amount) {
                $jeLines[] = [
                    'account_id' => $accId,
                    'dr_amount'  => $amount,
                    'cr_amount'  => 0,
                    'narration'  => 'Purchase — '.$pi['supplier_name'],
                ];
            }

            // 2. Input GST — Debit (if applicable)
            if ($pi['cgst_amount'] > 0) {
                $cgstAccount = self::getGSTInputAccount($companyId, 'cgst');
                if ($cgstAccount) {
                    $jeLines[] = [
                        'account_id' => $cgstAccount['id'],
                        'dr_amount' => (float)$pi['cgst_amount'],
                        'cr_amount' => 0,
                        'narration' => 'CGST Input'
                    ];
                }
            }
            if ($pi['sgst_amount'] > 0) {
                $sgstAccount = self::getGSTInputAccount($companyId, 'sgst');
                if ($sgstAccount) {
                    $jeLines[] = [
                        'account_id' => $sgstAccount['id'],
                        'dr_amount' => (float)$pi['sgst_amount'],
                        'cr_amount' => 0,
                        'narration' => 'SGST Input'
                    ];
                }
            }
            if ($pi['igst_amount'] > 0) {
                $igstAccount = self::getGSTInputAccount($companyId, 'igst');
                if ($igstAccount) {
                    $jeLines[] = [
                        'account_id' => $igstAccount['id'],
                        'dr_amount' => (float)$pi['igst_amount'],
                        'cr_amount' => 0,
                        'narration' => 'IGST Input'
                    ];
                }
            }

            // 3. TDS payable — Credit (if applicable)
            if ($pi['tds_amount'] > 0) {
                $tdsAcc = Database::fetchOne(
                    'SELECT id FROM chart_of_accounts
                     WHERE company_id=? AND code LIKE "%tds%" AND is_group=0 LIMIT 1',
                    [$companyId]
                );
                if ($tdsAcc) {
                    $jeLines[] = [
                        'account_id' => $tdsAcc['id'],
                        'dr_amount' => 0,
                        'cr_amount' => (float)$pi['tds_amount'],
                        'narration' => 'TDS Payable'
                    ];
                }
            }

            // 4. Supplier payable — Credit (grand_total - tds)
            $payableAmt = (float)$pi['grand_total'] - (float)$pi['tds_amount'];
            $jeLines[] = [
                'account_id' => $supplierAccount['id'],
                'dr_amount'  => 0,
                'cr_amount'  => $payableAmt,
                'narration'  => 'Bill: '.$pi['invoice_number'].' | Supp: '.($pi['supplier_invoice_no'] ?? ''),
            ];

            // Create JE
            $totalDr = array_sum(array_column($jeLines, 'dr_amount'));
            $totalCr = array_sum(array_column($jeLines, 'cr_amount'));

            $jeId = Database::execute(
                'INSERT INTO journal_entries
                 (company_id, branch_id, fiscal_year_id, voucher_no, voucher_type,
                  entry_date, narration, total_debit, total_credit, status, created_by)
                 VALUES (?,?,?,?,?,?,?,?,?,?,?)',
                [
                    $companyId, Auth::branchId(), $fy['id'],
                    $voucherNo, 'BPV', $pi['invoice_date'],
                    'Purchase Invoice: '.$pi['invoice_number'].' — '.$pi['supplier_name'],
                    $totalDr, $totalCr, 'posted', Auth::id(),
                ]
            );

            foreach ($jeLines as $i => $line) {
                Database::execute(
                    'INSERT INTO journal_lines (journal_entry_id, account_id, dr_amount, cr_amount, narration, line_order)
                     VALUES (?,?,?,?,?,?)',
                    [$jeId, $line['account_id'], $line['dr_amount'], $line['cr_amount'], $line['narration'], $i]
                );
            }

            // Update invoice status
            Database::execute(
                'UPDATE purchase_invoices SET status="posted", journal_entry_id=?, updated_at=NOW() WHERE id=?',
                [$jeId, $piId]
            );

            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    // ── Record Payment ────────────────────────────────────────

    public static function recordPayment(int $piId, float $amount, array $paymentData, int $companyId): void
    {
        $pi = self::find($piId, $companyId);
        if (!$pi) throw new Exception('Invoice not found.');
        if (!in_array($pi['status'], ['posted','partial'])) {
            throw new Exception('Payment can only be made against posted invoices.');
        }
        if ($amount <= 0) throw new Exception('Payment amount must be > 0.');
        if ($amount > (float)$pi['balance_due']) {
            throw new Exception('Payment cannot exceed balance due: '.$pi['balance_due']);
        }

        $pdo = Database::getInstance();
        $pdo->beginTransaction();
        try {
            // Record payment
            Database::execute(
                'INSERT INTO purchase_payments
                 (company_id, purchase_invoice_id, payment_date, amount, payment_mode, reference, created_by)
                 VALUES (?,?,?,?,?,?,?)',
                [
                    $companyId,
                    $piId,
                    $paymentData['payment_date'],
                    $amount,
                    $paymentData['payment_mode'] ?? 'bank',
                    $paymentData['reference'] ?? null,
                    Auth::id()
                ]
            );

            $newBalance = (float)$pi['balance_due'] - $amount;
            $newPaid    = (float)$pi['paid_amount']  + $amount;
            $newStatus  = $newBalance <= 0.01 ? 'paid' : 'partial';

            Database::execute(
                'UPDATE purchase_invoices SET paid_amount=?, balance_due=?, status=?, updated_at=NOW() WHERE id=?',
                [$newPaid, $newBalance, $newStatus, $piId]
            );

            // Create payment journal entry
            self::createPaymentJournal($pi, $amount, $paymentData, $companyId);

            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    // ── Payment Journal Entry ─────────────────────────────────

    private static function createPaymentJournal(array $invoice, float $amount, array $paymentData, int $companyId): void
    {
        $fy = Company::getActiveFiscalYear($companyId);
        if (!$fy) throw new Exception('No active fiscal year.');

        $supplierAccount = self::getOrCreateSupplierAccount($invoice['supplier_id'], $invoice['supplier_name'], $companyId);
        
        // Get cash/bank account
        $cashAccount = Database::fetchOne(
            "SELECT id FROM chart_of_accounts WHERE company_id=? AND (is_cash=1 OR is_bank=1) LIMIT 1",
            [$companyId]
        );
        if (!$cashAccount) {
            throw new Exception('Cash/Bank account not found. Please set up chart of accounts.');
        }

        $voucherNo = Company::nextVoucherNo('PV', $companyId, Auth::branchId());

        $jeLines = [
            [
                'account_id' => $supplierAccount['id'],
                'dr_amount' => $amount,
                'cr_amount' => 0,
                'narration' => 'Payment to supplier: ' . $invoice['supplier_name']
            ],
            [
                'account_id' => $cashAccount['id'],
                'dr_amount' => 0,
                'cr_amount' => $amount,
                'narration' => 'Payment for invoice #' . $invoice['invoice_number']
            ]
        ];

        $jeId = Database::execute(
            'INSERT INTO journal_entries
             (company_id, branch_id, fiscal_year_id, voucher_no, voucher_type,
              entry_date, narration, total_debit, total_credit, status, created_by)
             VALUES (?,?,?,?,?,?,?,?,?,?,?)',
            [
                $companyId, Auth::branchId(), $fy['id'],
                $voucherNo, 'PV', $paymentData['payment_date'],
                'Payment to supplier: ' . $invoice['supplier_name'] . ' for invoice #' . $invoice['invoice_number'],
                $amount, $amount, 'posted', Auth::id(),
            ]
        );

        foreach ($jeLines as $i => $line) {
            Database::execute(
                'INSERT INTO journal_lines (journal_entry_id, account_id, dr_amount, cr_amount, narration, line_order)
                 VALUES (?,?,?,?,?,?)',
                [$jeId, $line['account_id'], $line['dr_amount'], $line['cr_amount'], $line['narration'], $i]
            );
        }

        // Link payment to journal entry
        Database::execute(
            "UPDATE purchase_payments SET journal_entry_id = ? 
             WHERE purchase_invoice_id = ? ORDER BY id DESC LIMIT 1",
            [$jeId, $invoice['id']]
        );
    }

    // ── Helpers ──────────────────────────────────────────────

    private static function generateNumber(int $companyId): string
    {
        $last = Database::fetchOne(
            'SELECT invoice_number FROM purchase_invoices WHERE company_id=? ORDER BY id DESC LIMIT 1',
            [$companyId]
        );
        $num = 1;
        if ($last && preg_match('/(\d+)$/', $last['invoice_number'], $m)) {
            $num = (int)($m[1] ?? 0) + 1;
        }
        return 'BILL-' . date('Ymd') . '-' . str_pad($num, 4, '0', STR_PAD_LEFT);
    }

    private static function calcDueDate(array $header, int $companyId): ?string
    {
        if (!empty($header['due_date'])) return $header['due_date'];
        if (empty($header['supplier_id'])) return null;
        $s = Database::fetchOne('SELECT credit_days FROM parties WHERE id=?', [$header['supplier_id']]);
        $days = (int)($s['credit_days'] ?? 30);
        return date('Y-m-d', strtotime($header['invoice_date'] . ' +' . $days . ' days'));
    }

    private static function calcTotals(array $lines): array
    {
        $sub = $disc = $tax = $cgst = $sgst = $igst = $cess = 0;
        foreach ($lines as $l) {
            $sub  += (float)($l['qty'] ?? 0) * (float)($l['rate'] ?? 0);
            $disc += (float)($l['discount_amount'] ?? 0);
            $tax  += (float)($l['taxable_amount'] ?? 0);
            $cgst += (float)($l['cgst_amount'] ?? 0);
            $sgst += (float)($l['sgst_amount'] ?? 0);
            $igst += (float)($l['igst_amount'] ?? 0);
            $cess += (float)($l['cess_amount'] ?? 0);
        }
        return [
            'subtotal'       => round($sub, 4),
            'discount_amount'=> round($disc, 4),
            'taxable_amount' => round($tax, 4),
            'cgst_amount'    => round($cgst, 4),
            'sgst_amount'    => round($sgst, 4),
            'igst_amount'    => round($igst, 4),
            'cess_amount'    => round($cess, 4),
            'grand_total'    => round($tax + $cgst + $sgst + $igst + $cess, 4),
        ];
    }

    private static function getOrCreateSupplierAccount(int $supplierId, string $supplierName, int $companyId): array
    {
        $accountCode = 'AP' . str_pad($supplierId, 5, '0', STR_PAD_LEFT);
        
        $account = Database::fetchOne(
            "SELECT id FROM chart_of_accounts 
             WHERE company_id = ? AND code = ? AND is_active = 1",
            [$companyId, $accountCode]
        );
        
        if (!$account) {
            // Create supplier account in chart of accounts
            $accountId = Database::execute(
                "INSERT INTO chart_of_accounts 
                 (company_id, account_type_id, code, name, is_group, is_active, ob_type, sort_order)
                 VALUES (?, 2, ?, ?, 0, 1, 'credit', 0)",
                [$companyId, $accountCode, 'AP - ' . $supplierName]
            );
            return ['id' => $accountId];
        }
        
        return $account;
    }

    private static function getGSTInputAccount(int $companyId, string $type): ?array
    {
        $code = $type === 'cgst' ? '1161' : ($type === 'sgst' ? '1162' : '1163');
        return Database::fetchOne(
            "SELECT id FROM chart_of_accounts WHERE company_id = ? AND code = ? AND is_active = 1",
            [$companyId, $code]
        );
    }

    // ── Aging ─────────────────────────────────────────────────

    public static function getApAging(int $companyId, string $asOfDate): array
    {
        return Database::fetchAll(
            "SELECT pi.id, pi.invoice_number, pi.invoice_date, pi.due_date,
                    pi.grand_total, pi.paid_amount, pi.balance_due,
                    p.name AS supplier_name,
                    DATEDIFF(?, pi.due_date) AS days_overdue
             FROM purchase_invoices pi
             JOIN parties p ON p.id = pi.supplier_id
             WHERE pi.company_id=?
               AND pi.status IN ('posted','partial')
               AND pi.invoice_date <= ?
             ORDER BY days_overdue DESC, p.name",
            [$asOfDate, $companyId, $asOfDate]
        );
    }
}
?>