<?php
/**
 * Customer.php — Customer Master model (Phase 6)
 * Wraps the existing `parties` table (party_type IN ('customer','both'))
 */
class Customer
{
    // ---------------------------------------------------------------
    // LIST (paginated)
    // ---------------------------------------------------------------
    public static function getList(
        int   $companyId,
        array $filters  = [],
        int   $page     = 1,
        int   $perPage  = 30
    ): array {
        $where  = ["p.company_id = ?", "p.party_type IN ('customer','both')"];
        $params = [$companyId];

        if (!empty($filters['search'])) {
            $s        = '%' . $filters['search'] . '%';
            $where[]  = '(p.name LIKE ? OR p.code LIKE ? OR p.phone LIKE ? OR p.email LIKE ?)';
            $params   = array_merge($params, [$s, $s, $s, $s]);
        }
        if (!empty($filters['is_active'])) {
            $where[]  = 'p.is_active = ?';
            $params[] = (int)$filters['is_active'];
        }

        $whereStr = implode(' AND ', $where);
        $offset   = ($page - 1) * $perPage;

        $total = (int) Database::fetchOne(
            "SELECT COUNT(*) AS cnt FROM parties p WHERE $whereStr",
            $params
        )['cnt'];

        $rows = Database::fetchAll(
            "SELECT p.*,
                    pl.name AS price_list_name,
                    ca.name AS account_name,
                    -- Outstanding balance
                    COALESCE((
                        SELECT SUM(balance_due) FROM invoices
                        WHERE party_id=p.id AND company_id=p.company_id
                          AND invoice_type='sales' AND status NOT IN ('paid','cancelled')
                    ), 0) AS outstanding
             FROM parties p
             LEFT JOIN price_lists          pl ON pl.id = p.price_list_id
             LEFT JOIN chart_of_accounts    ca ON ca.id = p.account_id
             WHERE $whereStr
             ORDER BY p.name ASC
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
    // FIND SINGLE CUSTOMER
    // ---------------------------------------------------------------
    public static function find(int $id, int $companyId): ?array
    {
        return Database::fetchOne(
            "SELECT p.*,
                    pl.name AS price_list_name,
                    ca.name AS account_name,
                    cur.code AS currency_code
             FROM parties p
             LEFT JOIN price_lists       pl  ON pl.id  = p.price_list_id
             LEFT JOIN chart_of_accounts ca  ON ca.id  = p.account_id
             LEFT JOIN currencies        cur ON cur.id = p.currency_id
             WHERE p.id = ? AND p.company_id = ?
               AND p.party_type IN ('customer','both')",
            [$id, $companyId]
        );
    }

    // ---------------------------------------------------------------
    // CREATE
    // ---------------------------------------------------------------
    public static function create(array $data, int $companyId): int
    {
        // Auto-generate code if not provided
        if (empty($data['code'])) {
            $last = Database::fetchOne(
                "SELECT MAX(CAST(SUBSTRING(code,4) AS UNSIGNED)) AS mx
                 FROM parties WHERE company_id=? AND code LIKE 'CUS%'",
                [$companyId]
            );
            $data['code'] = 'CUS' . str_pad(($last['mx'] ?? 0) + 1, 4, '0', STR_PAD_LEFT);
        }

        Database::beginTransaction();
        try {
            $id = Database::execute(
                "INSERT INTO parties
                 (company_id, branch_id, party_type, code, name, legal_name,
                  gstin, pan, email, phone, mobile, address_line1, address_line2,
                  city, state, country, pincode, credit_limit, credit_days,
                  opening_balance, ob_type, price_list_id, currency_id,
                  is_active, notes)
                 VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)",
                [
                    $companyId,
                    $data['branch_id']       ?: null,
                    'customer',
                    trim($data['code']),
                    trim($data['name']),
                    $data['legal_name']      ?? null,
                    $data['gstin']           ?? null,
                    $data['pan']             ?? null,
                    $data['email']           ?? null,
                    $data['phone']           ?? null,
                    $data['mobile']          ?? null,
                    $data['address_line1']   ?? null,
                    $data['address_line2']   ?? null,
                    $data['city']            ?? null,
                    $data['state']           ?? null,
                    $data['country']         ?? 'Bangladesh',
                    $data['pincode']         ?? null,
                    (float)($data['credit_limit'] ?? 0),
                    (int)($data['credit_days']    ?? 30),
                    (float)($data['opening_balance'] ?? 0),
                    $data['ob_type']         ?? 'debit',
                    $data['price_list_id']   ?: null,
                    $data['currency_id']     ?: null,
                    1,
                    $data['notes']           ?? null,
                ]
            );
            Database::commit();
            return $id;
        } catch (Throwable $e) {
            Database::rollBack();
            throw $e;
        }
    }

    // ---------------------------------------------------------------
    // UPDATE
    // ---------------------------------------------------------------
    public static function update(int $id, array $data, int $companyId): void
    {
        Database::execute(
            "UPDATE parties SET
             name=?, legal_name=?, gstin=?, pan=?, email=?, phone=?, mobile=?,
             address_line1=?, address_line2=?, city=?, state=?, country=?, pincode=?,
             credit_limit=?, credit_days=?, opening_balance=?, ob_type=?,
             price_list_id=?, currency_id=?, is_active=?, notes=?, updated_at=NOW()
             WHERE id=? AND company_id=?",
            [
                trim($data['name']),
                $data['legal_name']    ?? null,
                $data['gstin']         ?? null,
                $data['pan']           ?? null,
                $data['email']         ?? null,
                $data['phone']         ?? null,
                $data['mobile']        ?? null,
                $data['address_line1'] ?? null,
                $data['address_line2'] ?? null,
                $data['city']          ?? null,
                $data['state']         ?? null,
                $data['country']       ?? 'Bangladesh',
                $data['pincode']       ?? null,
                (float)($data['credit_limit']     ?? 0),
                (int)($data['credit_days']        ?? 30),
                (float)($data['opening_balance']  ?? 0),
                $data['ob_type']       ?? 'debit',
                $data['price_list_id'] ?: null,
                $data['currency_id']   ?: null,
                (int)($data['is_active'] ?? 1),
                $data['notes']         ?? null,
                $id,
                $companyId,
            ]
        );
    }

    // ---------------------------------------------------------------
    // STATEMENT: outstanding invoices + payment history
    // ---------------------------------------------------------------
    public static function getStatement(
        int    $customerId,
        int    $companyId,
        string $fromDate,
        string $toDate
    ): array {
        $invoices = Database::fetchAll(
            "SELECT voucher_no, invoice_date, due_date, grand_total,
                    paid_amount, balance_due, status
             FROM invoices
             WHERE party_id=? AND company_id=? AND invoice_type='sales'
               AND invoice_date BETWEEN ? AND ?
             ORDER BY invoice_date ASC",
            [$customerId, $companyId, $fromDate, $toDate]
        );

        $payments = Database::fetchAll(
            "SELECT ip.payment_date, ip.amount, ip.payment_mode,
                    ip.cheque_no, i.voucher_no
             FROM invoice_payments ip
             JOIN invoices i ON i.id = ip.invoice_id
             WHERE ip.company_id=? AND i.party_id=?
               AND ip.payment_date BETWEEN ? AND ?
             ORDER BY ip.payment_date ASC",
            [$companyId, $customerId, $fromDate, $toDate]
        );

        $totalInvoiced = array_sum(array_column($invoices, 'grand_total'));
        $totalPaid     = array_sum(array_column($invoices, 'paid_amount'));
        $totalDue      = array_sum(array_column($invoices, 'balance_due'));

        return compact('invoices', 'payments', 'totalInvoiced', 'totalPaid', 'totalDue');
    }

    // ---------------------------------------------------------------
    // TOP CUSTOMERS by revenue
    // ---------------------------------------------------------------
    public static function getTopCustomers(int $companyId, int $limit = 10): array
    {
        return Database::fetchAll(
            "SELECT p.id, p.name, p.code,
                    COUNT(i.id)         AS invoice_count,
                    SUM(i.grand_total)  AS total_revenue,
                    SUM(i.balance_due)  AS total_due
             FROM parties p
             JOIN invoices i ON i.party_id = p.id
               AND i.company_id = p.company_id
               AND i.invoice_type = 'sales'
               AND i.status NOT IN ('cancelled')
             WHERE p.company_id = ? AND p.party_type IN ('customer','both')
             GROUP BY p.id
             ORDER BY total_revenue DESC
             LIMIT $limit",
            [$companyId]
        );
    }
}
