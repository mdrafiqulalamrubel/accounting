<?php
/**
 * Report.php — Phase 3: Statement-style report queries
 * Covers: Cash Book, Bank Book, General Ledger
 */
class Report {

    // ----------------------------------------------------------------
    // SHARED HELPER: opening balance before a date range
    // ----------------------------------------------------------------
    private static function openingBalance(
        int    $accountId,
        int    $companyId,
        string $fromDate
    ): float {
        $account = Database::fetchOne(
            'SELECT opening_balance, ob_type FROM chart_of_accounts WHERE id = ? AND company_id = ?',
            [$accountId, $companyId]
        );
        if (!$account) return 0.0;

        $ob   = (float)$account['opening_balance'];
        $obDr = $account['ob_type'] === 'debit'  ? $ob : 0.0;
        $obCr = $account['ob_type'] === 'credit' ? $ob : 0.0;

        // Sum all posted lines strictly before fromDate
        $row = Database::fetchOne(
            'SELECT COALESCE(SUM(jl.dr_amount),0) AS dr,
                    COALESCE(SUM(jl.cr_amount),0) AS cr
             FROM journal_lines jl
             JOIN journal_entries je ON je.id = jl.journal_entry_id
             WHERE jl.account_id = ?
               AND je.company_id = ?
               AND je.status     = "posted"
               AND je.entry_date < ?',
            [$accountId, $companyId, $fromDate]
        );

        return ($obDr + (float)$row['dr']) - ($obCr + (float)$row['cr']);
    }

    // ----------------------------------------------------------------
    // CASH BOOK
    // Returns all lines for cash accounts (is_cash=1) with running balance
    // ----------------------------------------------------------------
    public static function getCashBook(
        int     $companyId,
        string  $fromDate,
        string  $toDate,
        ?int    $accountId = null,   // null = all cash accounts
        ?int    $branchId  = null
    ): array {
        // Fetch eligible cash accounts
        $cashAccounts = self::getCashAccounts($companyId, $accountId);
        if (empty($cashAccounts)) return [];

        $accIds       = array_column($cashAccounts, 'id');
        $placeholders = implode(',', array_fill(0, count($accIds), '?'));

        $params = array_merge($accIds, [$companyId, $fromDate, $toDate]);
        if ($branchId) {
            $branchSql = 'AND je.branch_id = ?';
            $params[]  = $branchId;
        } else {
            $branchSql = '';
        }

        $rows = Database::fetchAll(
            "SELECT
                je.entry_date,
                je.voucher_no,
                je.voucher_type,
                je.narration          AS je_narration,
                jl.narration          AS line_narration,
                jl.dr_amount,
                jl.cr_amount,
                jl.account_id,
                c.name                AS account_name,
                c.code                AS account_code,
                je.id                 AS journal_entry_id,
                je.reference
             FROM journal_lines jl
             JOIN journal_entries    je ON je.id  = jl.journal_entry_id
             JOIN chart_of_accounts  c  ON c.id   = jl.account_id
             WHERE jl.account_id   IN ($placeholders)
               AND je.company_id    = ?
               AND je.status        = 'posted'
               AND je.entry_date   >= ?
               AND je.entry_date   <= ?
               $branchSql
             ORDER BY je.entry_date ASC, je.id ASC, jl.line_order ASC",
            $params
        );

        // Group rows by account and compute running balance
        return self::attachRunningBalance($rows, $accIds, $companyId, $fromDate, 'cash');
    }

    // ----------------------------------------------------------------
    // BANK BOOK
    // ----------------------------------------------------------------
    public static function getBankBook(
        int     $companyId,
        string  $fromDate,
        string  $toDate,
        ?int    $accountId = null,
        ?int    $branchId  = null
    ): array {
        $bankAccounts = self::getBankAccounts($companyId, $accountId);
        if (empty($bankAccounts)) return [];

        $accIds       = array_column($bankAccounts, 'id');
        $placeholders = implode(',', array_fill(0, count($accIds), '?'));

        $params = array_merge($accIds, [$companyId, $fromDate, $toDate]);
        $branchSql = '';
        if ($branchId) {
            $branchSql = 'AND je.branch_id = ?';
            $params[]  = $branchId;
        }

        $rows = Database::fetchAll(
            "SELECT
                je.entry_date,
                je.voucher_no,
                je.voucher_type,
                je.narration          AS je_narration,
                jl.narration          AS line_narration,
                jl.dr_amount,
                jl.cr_amount,
                jl.account_id,
                c.name                AS account_name,
                c.code                AS account_code,
                c.bank_name,
                c.bank_account_no,
                je.id                 AS journal_entry_id,
                je.reference
             FROM journal_lines jl
             JOIN journal_entries    je ON je.id  = jl.journal_entry_id
             JOIN chart_of_accounts  c  ON c.id   = jl.account_id
             WHERE jl.account_id   IN ($placeholders)
               AND je.company_id    = ?
               AND je.status        = 'posted'
               AND je.entry_date   >= ?
               AND je.entry_date   <= ?
               $branchSql
             ORDER BY jl.account_id ASC, je.entry_date ASC, je.id ASC",
            $params
        );

        return self::attachRunningBalance($rows, $accIds, $companyId, $fromDate, 'bank');
    }

    // ----------------------------------------------------------------
    // GENERAL LEDGER (single account)
    // ----------------------------------------------------------------
    public static function getLedger(
        int     $companyId,
        int     $accountId,
        string  $fromDate,
        string  $toDate,
        ?int    $branchId = null
    ): array {
        $account = Database::fetchOne(
            'SELECT c.*, at.name AS type_name, at.normal_balance,
                    cur.symbol AS currency_symbol
             FROM chart_of_accounts c
             JOIN account_types at ON at.id = c.account_type_id
             LEFT JOIN currencies cur ON cur.id = c.currency_id
             WHERE c.id = ? AND c.company_id = ?',
            [$accountId, $companyId]
        );
        if (!$account) return [];

        $branchSql = '';
        $params    = [$accountId, $companyId, $fromDate, $toDate];
        if ($branchId) {
            $branchSql = 'AND je.branch_id = ?';
            $params[]  = $branchId;
        }

        $rows = Database::fetchAll(
            "SELECT
                je.entry_date,
                je.voucher_no,
                je.voucher_type,
                je.narration     AS je_narration,
                jl.narration     AS line_narration,
                jl.dr_amount,
                jl.cr_amount,
                je.reference,
                je.id            AS journal_entry_id
             FROM journal_lines jl
             JOIN journal_entries je ON je.id = jl.journal_entry_id
             WHERE jl.account_id  = ?
               AND je.company_id  = ?
               AND je.status      = 'posted'
               AND je.entry_date >= ?
               AND je.entry_date <= ?
               $branchSql
             ORDER BY je.entry_date ASC, je.id ASC, jl.line_order ASC",
            $params
        );

        $openingBal = self::openingBalance($accountId, $companyId, $fromDate);
        $running    = $openingBal;
        $totalDr    = 0.0;
        $totalCr    = 0.0;

        foreach ($rows as &$row) {
            $running   += (float)$row['dr_amount'] - (float)$row['cr_amount'];
            $totalDr   += (float)$row['dr_amount'];
            $totalCr   += (float)$row['cr_amount'];
            $row['running_balance'] = $running;
            $row['balance_side']    = $running >= 0 ? 'Dr' : 'Cr';
        }
        unset($row);

        $closingBal = $openingBal + $totalDr - $totalCr;

        return [
            'account'      => $account,
            'opening_bal'  => $openingBal,
            'opening_side' => $openingBal >= 0 ? 'Dr' : 'Cr',
            'rows'         => $rows,
            'total_dr'     => $totalDr,
            'total_cr'     => $totalCr,
            'closing_bal'  => $closingBal,
            'closing_side' => $closingBal >= 0 ? 'Dr' : 'Cr',
        ];
    }

    // ----------------------------------------------------------------
    // LEDGER SUMMARY — all accounts (for Ledger Book list view)
    // ----------------------------------------------------------------
    public static function getLedgerSummaryList(
        int    $companyId,
        string $fromDate,
        string $toDate,
        string $typeCode = ''
    ): array {
        $typeSql  = '';
        $params   = [$companyId, $fromDate, $toDate];
        if ($typeCode) {
            $typeSql  = 'AND at.code = ?';
            $params[] = $typeCode;
        }

        return Database::fetchAll(
            "SELECT
                c.id,
                c.code,
                c.name,
                at.name    AS type_name,
                at.code    AS type_code,
                c.is_cash,
                c.is_bank,
                COALESCE(SUM(jl.dr_amount),0) AS period_dr,
                COALESCE(SUM(jl.cr_amount),0) AS period_cr
             FROM chart_of_accounts c
             JOIN account_types at ON at.id = c.account_type_id
             LEFT JOIN journal_lines jl ON jl.account_id = c.id
             LEFT JOIN journal_entries je
                    ON je.id = jl.journal_entry_id
                   AND je.company_id = ?
                   AND je.status = 'posted'
                   AND je.entry_date >= ?
                   AND je.entry_date <= ?
             WHERE c.company_id = ?
               AND c.is_group   = 0
               $typeSql
             GROUP BY c.id
             ORDER BY at.sort_order, c.sort_order, c.code",
            array_merge($params, [$companyId])
        );
    }

    // ----------------------------------------------------------------
    // Helper: get cash accounts
    // ----------------------------------------------------------------
    public static function getCashAccounts(int $companyId, ?int $filterAccId = null): array {
        $extra  = $filterAccId ? 'AND c.id = ?' : '';
        $params = $filterAccId ? [$companyId, $filterAccId] : [$companyId];
        return Database::fetchAll(
            "SELECT c.id, c.code, c.name FROM chart_of_accounts c
             WHERE c.company_id = ? AND c.is_cash = 1 AND c.is_active = 1 $extra
             ORDER BY c.sort_order, c.code",
            $params
        );
    }

    // ----------------------------------------------------------------
    // Helper: get bank accounts
    // ----------------------------------------------------------------
    public static function getBankAccounts(int $companyId, ?int $filterAccId = null): array {
        $extra  = $filterAccId ? 'AND c.id = ?' : '';
        $params = $filterAccId ? [$companyId, $filterAccId] : [$companyId];
        return Database::fetchAll(
            "SELECT c.id, c.code, c.name, c.bank_name, c.bank_account_no
             FROM chart_of_accounts c
             WHERE c.company_id = ? AND c.is_bank = 1 AND c.is_active = 1 $extra
             ORDER BY c.sort_order, c.code",
            $params
        );
    }

    // ----------------------------------------------------------------
    // Private: attach opening balance and running balance to rows
    // Rows grouped by account_id
    // ----------------------------------------------------------------
    private static function attachRunningBalance(
        array  $rows,
        array  $accIds,
        int    $companyId,
        string $fromDate,
        string $bookType   // 'cash' | 'bank'
    ): array {
        // Pre-compute opening balance per account
        $obMap = [];
        foreach ($accIds as $id) {
            $obMap[$id] = self::openingBalance($id, $companyId, $fromDate);
        }

        // Group rows by account
        $grouped = [];
        foreach ($rows as $row) {
            $grouped[$row['account_id']][] = $row;
        }

        $result = [];
        foreach ($accIds as $accId) {
            $accountRows = $grouped[$accId] ?? [];
            $opening     = $obMap[$accId];
            $running     = $opening;
            $totalDr     = 0.0;
            $totalCr     = 0.0;

            foreach ($accountRows as &$r) {
                $running  += (float)$r['dr_amount'] - (float)$r['cr_amount'];
                $totalDr  += (float)$r['dr_amount'];
                $totalCr  += (float)$r['cr_amount'];
                $r['running_balance'] = $running;
                $r['balance_side']    = $running >= 0 ? 'Dr' : 'Cr';
            }
            unset($r);

            $result[$accId] = [
                'account_id'   => $accId,
                'rows'         => $accountRows,
                'opening_bal'  => $opening,
                'opening_side' => $opening >= 0 ? 'Dr' : 'Cr',
                'total_dr'     => $totalDr,
                'total_cr'     => $totalCr,
                'closing_bal'  => $running,
                'closing_side' => $running >= 0 ? 'Dr' : 'Cr',
            ];
        }

        return $result;
    }
}
