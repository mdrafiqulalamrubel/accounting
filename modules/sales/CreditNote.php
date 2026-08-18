<?php
/**
 * CreditNote.php — Credit Notes / Sales Returns (Phase 6)
 */
class CreditNote
{
    public static function getList(
        int   $companyId,
        array $filters  = [],
        int   $page     = 1,
        int   $perPage  = 25
    ): array {
        $where  = ['cn.company_id = ?'];
        $params = [$companyId];

        if (!empty($filters['party_id'])) {
            $where[]  = 'cn.party_id = ?';
            $params[] = (int) $filters['party_id'];
        }
        if (!empty($filters['status'])) {
            $where[]  = 'cn.status = ?';
            $params[] = $filters['status'];
        }
        if (!empty($filters['from_date'])) {
            $where[]  = 'cn.cn_date >= ?';
            $params[] = $filters['from_date'];
        }
        if (!empty($filters['to_date'])) {
            $where[]  = 'cn.cn_date <= ?';
            $params[] = $filters['to_date'];
        }
        if (!empty($filters['search'])) {
            $s        = '%' . $filters['search'] . '%';
            $where[]  = '(cn.voucher_no LIKE ? OR p.name LIKE ?)';
            $params[] = $s; $params[] = $s;
        }

        $whereStr = implode(' AND ', $where);
        $offset   = ($page - 1) * $perPage;

        $total = (int) Database::fetchOne(
            "SELECT COUNT(*) AS cnt FROM credit_notes cn
             LEFT JOIN parties p ON p.id = cn.party_id
             WHERE $whereStr",
            $params
        )['cnt'];

        $rows = Database::fetchAll(
            "SELECT cn.*,
                    p.name         AS party_name,
                    p.phone        AS party_phone,
                    ri.voucher_no  AS ref_voucher_no
             FROM credit_notes cn
             LEFT JOIN parties  p  ON p.id  = cn.party_id
             LEFT JOIN invoices ri ON ri.id = cn.ref_invoice_id
             WHERE $whereStr
             ORDER BY cn.cn_date DESC, cn.id DESC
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

    public static function find(int $id, int $companyId): ?array
    {
        return Database::fetchOne(
            'SELECT cn.*,
                    p.name          AS party_name,
                    p.phone         AS party_phone,
                    p.email         AS party_email,
                    p.address_line1, p.city, p.state, p.country,
                    p.gstin         AS party_gstin,
                    ri.voucher_no   AS ref_voucher_no
             FROM credit_notes cn
             LEFT JOIN parties  p  ON p.id  = cn.party_id
             LEFT JOIN invoices ri ON ri.id = cn.ref_invoice_id
             WHERE cn.id = ? AND cn.company_id = ?',
            [$id, $companyId]
        );
    }

    public static function getItems(int $cnId): array
    {
        return Database::fetchAll(
            'SELECT cni.*,
                    i.name      AS item_name,
                    i.code      AS item_code,
                    u.symbol    AS unit_symbol
             FROM credit_note_items cni
             JOIN items i ON i.id = cni.item_id
             LEFT JOIN units u ON u.id = cni.unit_id
             WHERE cni.credit_note_id = ?
             ORDER BY cni.line_order ASC',
            [$cnId]
        );
    }

    public static function create(array $data, array $lines, int $companyId): int
    {
        if (empty($lines)) throw new Exception('At least one line item is required.');

        $fy = Company::getActiveFiscalYear($companyId);
        if (!$fy) throw new Exception('No active fiscal year found.');

        $voucherNo = Company::nextVoucherNo('CN', $companyId, Auth::branchId());

        // Compute totals
        $subtotal = $discount = $totalTax = 0.0;
        foreach ($lines as &$line) {
            $qty      = (float)($line['qty']  ?? 1);
            $rate     = (float)($line['rate'] ?? 0);
            $discPct  = (float)($line['discount_pct'] ?? 0);
            $lineAmt  = $qty * $rate;
            $discAmt  = $lineAmt * $discPct / 100;
            $taxable  = $lineAmt - $discAmt;
            $taxAmt   = (float)($line['tax_amount'] ?? 0);

            $line['discount_amount'] = $discAmt;
            $line['taxable_amount']  = $taxable;
            $line['total_amount']    = $taxable + $taxAmt;

            $subtotal += $lineAmt;
            $discount += $discAmt;
            $totalTax += $taxAmt;
        }
        unset($line);
        $grandTotal = ($subtotal - $discount) + $totalTax;

        Database::beginTransaction();
        try {
            $cnId = Database::execute(
                'INSERT INTO credit_notes
                 (company_id, branch_id, voucher_no, cn_date, party_id,
                  ref_invoice_id, fiscal_year_id, reason, narration,
                  subtotal, discount_amount, total_tax, grand_total,
                  status, created_by)
                 VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
                [
                    $companyId,
                    Auth::branchId(),
                    $voucherNo,
                    $data['cn_date'],
                    (int) $data['party_id'],
                    $data['ref_invoice_id'] ?: null,
                    $fy['id'],
                    $data['reason']    ?? null,
                    $data['narration'] ?? null,
                    $subtotal,
                    $discount,
                    $totalTax,
                    $grandTotal,
                    'draft',
                    Auth::id(),
                ]
            );

            foreach ($lines as $i => $line) {
                Database::execute(
                    'INSERT INTO credit_note_items
                     (credit_note_id, item_id, description, unit_id, qty, rate,
                      discount_pct, discount_amount, taxable_amount, tax_amount,
                      total_amount, line_order)
                     VALUES (?,?,?,?,?,?,?,?,?,?,?,?)',
                    [
                        $cnId,
                        (int) $line['item_id'],
                        $line['description']    ?? null,
                        $line['unit_id']        ?: null,
                        (float)($line['qty']    ?? 1),
                        (float)($line['rate']   ?? 0),
                        (float)($line['discount_pct']    ?? 0),
                        (float)($line['discount_amount'] ?? 0),
                        (float)($line['taxable_amount']  ?? 0),
                        (float)($line['tax_amount']      ?? 0),
                        (float)($line['total_amount']    ?? 0),
                        $i,
                    ]
                );
            }

            Database::commit();
            return $cnId;
        } catch (Throwable $e) {
            Database::rollBack();
            throw $e;
        }
    }

    public static function confirm(int $id, int $companyId): void
    {
        $cn = self::find($id, $companyId);
        if (!$cn || $cn['status'] !== 'draft') throw new Exception('Only draft credit notes can be confirmed.');

        $party = Database::fetchOne(
            'SELECT account_id FROM parties WHERE id = ?', [$cn['party_id']]
        );
        $arAccountId = $party['account_id'] ?? null;
        if (!$arAccountId) throw new Exception('Customer has no linked AR account.');

        // Find a generic sales returns account or use sales income account
        $salesReturnAcc = Database::fetchOne(
            "SELECT id FROM chart_of_accounts
             WHERE company_id=? AND is_group=0 AND is_active=1
               AND (LOWER(name) LIKE '%sales return%' OR LOWER(name) LIKE '%return%')
             LIMIT 1",
            [$companyId]
        );
        // Fallback to any income account
        if (!$salesReturnAcc) {
            $salesReturnAcc = Database::fetchOne(
                "SELECT id FROM chart_of_accounts
                 WHERE company_id=? AND is_group=0 AND is_active=1
                   AND account_type_id IN (SELECT id FROM account_types WHERE code='INCOME')
                 LIMIT 1",
                [$companyId]
            );
        }
        if (!$salesReturnAcc) throw new Exception('No income/sales return account found.');

        Database::beginTransaction();
        try {
            $fy   = Company::getActiveFiscalYear($companyId);
            $jeId = Database::execute(
                'INSERT INTO journal_entries
                 (company_id, branch_id, fiscal_year_id, voucher_no, voucher_type,
                  entry_date, narration, total_debit, total_credit, status, created_by)
                 VALUES (?,?,?,?,?,?,?,?,?,?,?)',
                [
                    $companyId, Auth::branchId(), $fy['id'],
                    $cn['voucher_no'], 'CN',
                    $cn['cn_date'],
                    'Credit Note: ' . $cn['voucher_no'],
                    (float)$cn['grand_total'],
                    (float)$cn['grand_total'],
                    'posted', Auth::id(),
                ]
            );

            // DR Sales Returns, CR Accounts Receivable
            Database::execute(
                'INSERT INTO journal_lines (journal_entry_id, account_id, dr_amount, cr_amount, narration, line_order)
                 VALUES (?,?,?,?,?,?)',
                [$jeId, $salesReturnAcc['id'], (float)$cn['grand_total'], 0, 'Sales Return — '.$cn['voucher_no'], 0]
            );
            Database::execute(
                'INSERT INTO journal_lines (journal_entry_id, account_id, dr_amount, cr_amount, narration, line_order)
                 VALUES (?,?,?,?,?,?)',
                [$jeId, $arAccountId, 0, (float)$cn['grand_total'], 'AR Credit — '.$cn['voucher_no'], 1]
            );

            Database::execute(
                'UPDATE credit_notes SET status="confirmed", journal_entry_id=?, updated_at=NOW()
                 WHERE id=? AND company_id=?',
                [$jeId, $id, $companyId]
            );

            // If linked to invoice, update its balance
            if ($cn['ref_invoice_id']) {
                Database::execute(
                    'UPDATE invoices
                     SET balance_due = GREATEST(0, balance_due - ?),
                         paid_amount  = paid_amount + ?,
                         status = CASE WHEN balance_due - ? <= 0.01 THEN "paid"
                                       WHEN paid_amount > 0 THEN "partial"
                                       ELSE status END,
                         updated_at = NOW()
                     WHERE id=? AND company_id=?',
                    [
                        (float)$cn['grand_total'],
                        (float)$cn['grand_total'],
                        (float)$cn['grand_total'],
                        $cn['ref_invoice_id'],
                        $companyId,
                    ]
                );
            }

            Database::commit();
        } catch (Throwable $e) {
            Database::rollBack();
            throw $e;
        }
    }

    public static function cancel(int $id, int $companyId): void
    {
        $cn = self::find($id, $companyId);
        if (!$cn) throw new Exception('Not found.');
        if ($cn['status'] === 'cancelled') throw new Exception('Already cancelled.');
        Database::execute(
            'UPDATE credit_notes SET status="cancelled", updated_at=NOW() WHERE id=? AND company_id=?',
            [$id, $companyId]
        );
    }
}
