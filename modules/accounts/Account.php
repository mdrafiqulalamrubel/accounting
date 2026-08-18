<?php
class Account {

    /**
     * Get the full account tree for a company (recursive-ready flat list).
     */
    public static function getTree(int $companyId): array {
        $rows = Database::fetchAll(
            'SELECT
                c.*,
                at.name       AS type_name,
                at.code       AS type_code,
                at.normal_balance,
                p.name        AS parent_name,
                cur.symbol    AS currency_symbol
             FROM chart_of_accounts c
             LEFT JOIN account_types       at  ON at.id  = c.account_type_id
             LEFT JOIN chart_of_accounts   p   ON p.id   = c.parent_id
             LEFT JOIN currencies          cur ON cur.id = c.currency_id
             WHERE c.company_id = ?
             ORDER BY c.sort_order, c.code',
            [$companyId]
        );

        // Build lookup by id
        $map = [];
        foreach ($rows as $row) {
            $row['children'] = [];
            $map[$row['id']] = $row;
        }

        // Build tree
        $tree = [];
        foreach ($map as $id => &$node) {
            if ($node['parent_id'] && isset($map[$node['parent_id']])) {
                $map[$node['parent_id']]['children'][] = &$node;
            } else {
                $tree[] = &$node;
            }
        }
        return $tree;
    }

    /**
     * Flat list for dropdowns — indented by level.
     */
    public static function getFlat(int $companyId, bool $groupsOnly = false): array {
        $sql = 'SELECT c.*, at.name AS type_name
                FROM chart_of_accounts c
                LEFT JOIN account_types at ON at.id = c.account_type_id
                WHERE c.company_id = ?';
        if ($groupsOnly) $sql .= ' AND c.is_group = 1';
        $sql .= ' ORDER BY c.sort_order, c.code';

        $rows = Database::fetchAll($sql, [$companyId]);

        // Build id→row map
        $map = [];
        foreach ($rows as $r) $map[$r['id']] = $r;

        // Compute indented label
        $result = [];
        foreach ($rows as $r) {
            $depth  = self::getDepth($r, $map);
            $indent = str_repeat('— ', $depth);
            $r['display_name'] = $indent . $r['code'] . ' ' . $r['name'];
            $r['depth']        = $depth;
            $result[]          = $r;
        }
        return $result;
    }

    private static function getDepth(array $row, array $map, int $d = 0): int {
        if (!$row['parent_id'] || !isset($map[$row['parent_id']])) return $d;
        return self::getDepth($map[$row['parent_id']], $map, $d + 1);
    }

    /**
     * Get ledger accounts only (is_group = 0) — used in journal entry selects.
     */
    public static function getLedgers(int $companyId): array {
        return Database::fetchAll(
            'SELECT c.id, c.code, c.name, at.code AS type_code, at.normal_balance
             FROM chart_of_accounts c
             JOIN account_types at ON at.id = c.account_type_id
             WHERE c.company_id = ? AND c.is_group = 0 AND c.is_active = 1
             ORDER BY c.sort_order, c.code',
            [$companyId]
        );
    }

    public static function find(int $id, int $companyId): ?array {
        return Database::fetchOne(
            'SELECT c.*, at.name AS type_name, at.code AS type_code
             FROM chart_of_accounts c
             JOIN account_types at ON at.id = c.account_type_id
             WHERE c.id = ? AND c.company_id = ?',
            [$id, $companyId]
        );
    }

    public static function create(array $data, int $companyId): int {
        // Auto-compute level
        $level = 1;
        if (!empty($data['parent_id'])) {
            $parent = Database::fetchOne(
                'SELECT level FROM chart_of_accounts WHERE id = ?',
                [$data['parent_id']]
            );
            if ($parent) $level = $parent['level'] + 1;
        }

        return Database::execute(
            'INSERT INTO chart_of_accounts
             (company_id, parent_id, account_type_id, code, name, description,
              level, is_group, is_bank, is_cash, bank_name, bank_account_no,
              opening_balance, ob_type, currency_id, sort_order)
             VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
            [
                $companyId,
                $data['parent_id']       ?: null,
                $data['account_type_id'],
                trim($data['code']),
                trim($data['name']),
                $data['description']     ?? null,
                $level,
                (int)($data['is_group']  ?? 0),
                (int)($data['is_bank']   ?? 0),
                (int)($data['is_cash']   ?? 0),
                $data['bank_name']       ?? null,
                $data['bank_account_no'] ?? null,
                (float)($data['opening_balance'] ?? 0),
                $data['ob_type']         ?? 'debit',
                $data['currency_id']     ?: null,
                (int)($data['sort_order'] ?? 0),
            ]
        );
    }

    public static function update(int $id, array $data, int $companyId): bool {
        Database::execute(
            'UPDATE chart_of_accounts SET
             parent_id=?, account_type_id=?, code=?, name=?, description=?,
             is_group=?, is_bank=?, is_cash=?, bank_name=?, bank_account_no=?,
             opening_balance=?, ob_type=?, currency_id=?, sort_order=?, updated_at=NOW()
             WHERE id=? AND company_id=?',
            [
                $data['parent_id']       ?: null,
                $data['account_type_id'],
                trim($data['code']),
                trim($data['name']),
                $data['description']     ?? null,
                (int)($data['is_group']  ?? 0),
                (int)($data['is_bank']   ?? 0),
                (int)($data['is_cash']   ?? 0),
                $data['bank_name']       ?? null,
                $data['bank_account_no'] ?? null,
                (float)($data['opening_balance'] ?? 0),
                $data['ob_type']         ?? 'debit',
                $data['currency_id']     ?: null,
                (int)($data['sort_order'] ?? 0),
                $id,
                $companyId,
            ]
        );
        return true;
    }

    public static function delete(int $id, int $companyId): array {
        // Check for children
        $children = Database::fetchOne(
            'SELECT COUNT(*) AS cnt FROM chart_of_accounts WHERE parent_id = ?', [$id]
        );
        if ($children['cnt'] > 0) {
            return ['ok' => false, 'msg' => 'Cannot delete: account has sub-accounts.'];
        }
        // Check for journal lines
        $used = Database::fetchOne(
            'SELECT COUNT(*) AS cnt FROM journal_lines WHERE account_id = ?', [$id]
        );
        if ($used['cnt'] > 0) {
            return ['ok' => false, 'msg' => 'Cannot delete: account has posted transactions.'];
        }
        Database::execute(
            'DELETE FROM chart_of_accounts WHERE id = ? AND company_id = ?',
            [$id, $companyId]
        );
        return ['ok' => true, 'msg' => 'Account deleted.'];
    }

    /**
     * Get running balance for an account (opening + all posted lines).
     */
    public static function getBalance(
        int     $accountId,
        int     $companyId,
        ?string $fromDate = null,
        ?string $toDate   = null
    ): array {
        $account = self::find($accountId, $companyId);
        if (!$account) return ['dr' => 0, 'cr' => 0, 'balance' => 0, 'ob_type' => 'debit'];

        $ob    = (float) $account['opening_balance'];
        $obDr  = $account['ob_type'] === 'debit'  ? $ob : 0;
        $obCr  = $account['ob_type'] === 'credit' ? $ob : 0;

        $sql  = 'SELECT COALESCE(SUM(jl.dr_amount),0) AS dr,
                        COALESCE(SUM(jl.cr_amount),0) AS cr
                 FROM journal_lines jl
                 JOIN journal_entries je ON je.id = jl.journal_entry_id
                 WHERE jl.account_id = ? AND je.company_id = ? AND je.status = "posted"';
        $params = [$accountId, $companyId];

        if ($fromDate) { $sql .= ' AND je.entry_date >= ?'; $params[] = $fromDate; }
        if ($toDate)   { $sql .= ' AND je.entry_date <= ?'; $params[] = $toDate; }

        $totals = Database::fetchOne($sql, $params);
        $totalDr = $obDr + (float)$totals['dr'];
        $totalCr = $obCr + (float)$totals['cr'];
        $balance = $totalDr - $totalCr;

        return [
            'dr'      => $totalDr,
            'cr'      => $totalCr,
            'balance' => abs($balance),
            'side'    => $balance >= 0 ? 'Dr' : 'Cr',
        ];
    }
}