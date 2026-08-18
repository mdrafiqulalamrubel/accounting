<?php
/**
 * modules/suppliers/Supplier.php
 * Supplier/Vendor master using parties table
 */
class Supplier
{
    /**
     * Get all suppliers
     */
    public static function getAll(int $companyId, bool $activeOnly = true): array
    {
        $sql = "SELECT id, code as supplier_code, name, gstin, credit_days
                FROM parties 
                WHERE company_id = ? AND party_type IN ('supplier', 'both')";
        if ($activeOnly) $sql .= " AND is_active = 1";
        $sql .= " ORDER BY name";
        return Database::fetchAll($sql, [$companyId]);
    }
    
    /**
     * Get supplier by ID
     */
    public static function find(int $id, int $companyId): ?array
    {
        return Database::fetchOne(
            "SELECT p.* 
             FROM parties p
             WHERE p.id = ? AND p.company_id = ? AND p.party_type IN ('supplier', 'both')",
            [$id, $companyId]
        );
    }
    
    /**
     * Get list with filters
     */
    public static function getList(int $companyId, array $filters = [], int $page = 1, int $perPage = 25): array
    {
        $where = ["p.company_id = ? AND p.party_type IN ('supplier', 'both')"];
        $params = [$companyId];
        
        if (!empty($filters['search'])) {
            $where[] = "(p.name LIKE ? OR p.code LIKE ? OR p.gstin LIKE ? OR p.phone LIKE ?)";
            $q = '%' . $filters['search'] . '%';
            array_push($params, $q, $q, $q, $q);
        }
        if (isset($filters['is_active']) && $filters['is_active'] !== '') {
            $where[] = "p.is_active = ?";
            $params[] = (int)$filters['is_active'];
        }
        if (!empty($filters['supplier_type'])) {
            $where[] = "p.supplier_type = ?";
            $params[] = $filters['supplier_type'];
        }
        
        $whereStr = implode(' AND ', $where);
        $offset = ($page - 1) * $perPage;
        
        $total = (int)Database::fetchOne(
            "SELECT COUNT(*) AS cnt FROM parties p WHERE $whereStr",
            $params
        )['cnt'];
        
        $rows = Database::fetchAll(
            "SELECT p.* 
             FROM parties p
             WHERE $whereStr
             ORDER BY p.name
             LIMIT $perPage OFFSET $offset",
            $params
        );
        
        return [
            'rows' => $rows,
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'total_pages' => (int)ceil($total / $perPage)
        ];
    }
    
    /**
     * Create supplier
     */
    public static function create(array $data, int $companyId): int
    {
        if (empty($data['code'])) {
            $data['code'] = self::generateCode($companyId);
        }
        
        return Database::execute(
            "INSERT INTO parties 
             (company_id, party_type, code, name, legal_name, gstin, pan, email, phone, mobile,
              address_line1, address_line2, city, state, country, pincode, state_code,
              credit_limit, credit_days, opening_balance, ob_type, is_active, notes, supplier_type, lead_time_days)
             VALUES (?, 'supplier', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
            [
                $companyId,
                $data['code'],
                $data['name'],
                $data['legal_name'] ?? null,
                strtoupper($data['gstin'] ?? ''),
                strtoupper($data['pan'] ?? ''),
                $data['email'] ?? null,
                $data['phone'] ?? null,
                $data['mobile'] ?? null,
                $data['address_line1'] ?? null,
                $data['address_line2'] ?? null,
                $data['city'] ?? null,
                $data['state'] ?? null,
                $data['country'] ?? 'India',
                $data['pincode'] ?? null,
                $data['state_code'] ?? null,
                (float)($data['credit_limit'] ?? 0),
                (int)($data['credit_days'] ?? 30),
                (float)($data['opening_balance'] ?? 0),
                $data['ob_type'] ?? 'credit',
                (int)($data['is_active'] ?? 1),
                $data['notes'] ?? null,
                $data['supplier_type'] ?? 'trader',
                (int)($data['lead_time_days'] ?? 0)
            ]
        );
    }
    
    /**
     * Update supplier
     */
    public static function update(int $id, array $data, int $companyId): void
    {
        Database::execute(
            "UPDATE parties SET 
             code = ?, name = ?, legal_name = ?, gstin = ?, pan = ?, email = ?, 
             phone = ?, mobile = ?, address_line1 = ?, address_line2 = ?, city = ?, 
             state = ?, country = ?, pincode = ?, state_code = ?, credit_limit = ?, 
             credit_days = ?, opening_balance = ?, ob_type = ?, is_active = ?, notes = ?,
             supplier_type = ?, lead_time_days = ?
             WHERE id = ? AND company_id = ?",
            [
                $data['code'],
                $data['name'],
                $data['legal_name'] ?? null,
                strtoupper($data['gstin'] ?? ''),
                strtoupper($data['pan'] ?? ''),
                $data['email'] ?? null,
                $data['phone'] ?? null,
                $data['mobile'] ?? null,
                $data['address_line1'] ?? null,
                $data['address_line2'] ?? null,
                $data['city'] ?? null,
                $data['state'] ?? null,
                $data['country'] ?? 'India',
                $data['pincode'] ?? null,
                $data['state_code'] ?? null,
                (float)($data['credit_limit'] ?? 0),
                (int)($data['credit_days'] ?? 30),
                (float)($data['opening_balance'] ?? 0),
                $data['ob_type'] ?? 'credit',
                (int)($data['is_active'] ?? 1),
                $data['notes'] ?? null,
                $data['supplier_type'] ?? 'trader',
                (int)($data['lead_time_days'] ?? 0),
                $id,
                $companyId
            ]
        );
    }
    
    /**
     * Delete supplier
     */
    public static function delete(int $id, int $companyId): array
    {
        $used = Database::fetchOne(
            "SELECT COUNT(*) AS cnt FROM purchase_invoices WHERE supplier_id = ?",
            [$id]
        );
        if ((int)$used['cnt'] > 0) {
            return ['ok' => false, 'msg' => 'Cannot delete: supplier has purchase invoices.'];
        }
        
        Database::execute(
            "DELETE FROM parties WHERE id = ? AND company_id = ? AND party_type IN ('supplier', 'both')",
            [$id, $companyId]
        );
        return ['ok' => true, 'msg' => 'Supplier deleted.'];
    }
    
    /**
     * Get supplier balance
     */
    public static function getBalance(int $supplierId, int $companyId): array
    {
        $supplier = self::find($supplierId, $companyId);
        
        $ob = (float)($supplier['opening_balance'] ?? 0);
        $obN = ($supplier['ob_type'] ?? 'credit') === 'credit' ? -$ob : $ob;
        
        // Get total purchases from journal entries
        $purchases = Database::fetchOne(
            "SELECT COALESCE(SUM(jl.cr_amount), 0) as total_purchases
             FROM journal_lines jl
             JOIN journal_entries je ON je.id = jl.journal_entry_id
             JOIN chart_of_accounts ca ON ca.id = jl.account_id
             WHERE ca.code = '2010' AND je.company_id = ? AND je.status = 'posted'",
            [$companyId]
        );
        
        // Get total payments
        $payments = Database::fetchOne(
            "SELECT COALESCE(SUM(jl.dr_amount), 0) as total_payments
             FROM journal_lines jl
             JOIN journal_entries je ON je.id = jl.journal_entry_id
             JOIN chart_of_accounts ca ON ca.id = jl.account_id
             WHERE ca.code IN ('1010', '1020') AND je.company_id = ? AND je.status = 'posted'",
            [$companyId]
        );
        
        $balance = $obN + (($purchases['total_purchases'] ?? 0) - ($payments['total_payments'] ?? 0));
        
        return [
            'balance' => abs($balance),
            'side' => $balance >= 0 ? 'Dr' : 'Cr',
            'overdue' => 0
        ];
    }
    
    /**
     * Get purchase stats
     */
    public static function getPurchaseStats(int $supplierId, int $companyId): array
    {
        return Database::fetchOne(
            "SELECT
                COUNT(*) AS total_orders,
                COALESCE(SUM(grand_total), 0) AS total_value,
                MAX(invoice_date) AS last_order_date,
                AVG(grand_total) AS avg_order_value
             FROM purchase_invoices
             WHERE supplier_id = ? AND company_id = ? AND status != 'cancelled'",
            [$supplierId, $companyId]
        ) ?? ['total_orders'=>0, 'total_value'=>0, 'last_order_date'=>null, 'avg_order_value'=>0];
    }
    
    /**
     * Generate supplier code
     */
    private static function generateCode(int $companyId): string
    {
        $last = Database::fetchOne(
            "SELECT code FROM parties WHERE company_id = ? AND party_type IN ('supplier', 'both')
             ORDER BY id DESC LIMIT 1",
            [$companyId]
        );
        $num = 1;
        if ($last && preg_match('/(\d+)$/', $last['code'], $m)) {
            $num = (int)$m[1] + 1;
        }
        return 'SUP-' . str_pad($num, 4, '0', STR_PAD_LEFT);
    }
    
    /**
     * Validate GSTIN
     */
    public static function validateGstin(string $gstin): bool
    {
        return (bool)preg_match('/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z]{1}[1-9A-Z]{1}Z[0-9A-Z]{1}$/', strtoupper($gstin));
    }
}
?>