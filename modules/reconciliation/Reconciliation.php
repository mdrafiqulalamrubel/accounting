<?php
/**
 * Reconciliation — Bank Reconciliation Statement (BRS)
 *
 * Compares bank statement balance with book balance and identifies
 * uncleared cheques / deposits in transit.
 */
class Reconciliation
{
    /**
     * Get all open / in-progress reconciliations for a company.
     */
    public static function getList(int $companyId): array
    {
        return Database::fetchAll(
            'SELECT r.*, c.name AS account_name, c.bank_name, c.bank_account_no
             FROM bank_reconciliations r
             JOIN chart_of_accounts c ON c.id = r.account_id
             WHERE r.company_id = ?
             ORDER BY r.period_end DESC',
            [$companyId]
        );
    }

    public static function find(int $id, int $companyId): ?array
    {
        return Database::fetchOne(
            'SELECT r.*, c.name AS account_name, c.bank_name, c.bank_account_no
             FROM bank_reconciliations r
             JOIN chart_of_accounts c ON c.id = r.account_id
             WHERE r.id = ? AND r.company_id = ?',
            [$id, $companyId]
        );
    }

    /**
     * Create a new reconciliation for a period.
     */
    public static function create(array $data, int $companyId): int
    {
        return Database::execute(
            'INSERT INTO bank_reconciliations
             (company_id, account_id, period_start, period_end,
              statement_balance, book_balance, status, notes, created_by)
             VALUES (?,?,?,?,?,?,?,?,?)',
            [
                $companyId,
                (int)$data['account_id'],
                $data['period_start'],
                $data['period_end'],
                (float)($data['statement_balance'] ?? 0),
                0,  // will be computed
                'open',
                $data['notes'] ?? null,
                Auth::id(),
            ]
        );
    }

    /**
     * Get all book transactions for the bank account in the period,
     * with cleared status from reconciliation items.
     */
    public static function getBookTransactions(
        int    $reconciliationId,
        int    $accountId,
        int    $companyId,
        string $periodStart,
        string $periodEnd
    ): array {
        return Database::fetchAll(
            'SELECT
                je.entry_date,
                je.voucher_no,
                je.voucher_type,
                je.reference          AS cheque_ref,
                je.narration,
                jl.id                 AS line_id,
                jl.dr_amount,
                jl.cr_amount,
                je.id                 AS je_id,
                COALESCE(ri.is_cleared, 0)   AS is_cleared,
                ri.id                         AS item_id,
                ri.statement_ref,
                ri.cleared_date,
                GROUP_CONCAT(
                    DISTINCT opp.name
                    ORDER BY opp.name SEPARATOR ", "
                )                     AS particulars
             FROM journal_lines jl
             JOIN journal_entries je   ON je.id = jl.journal_entry_id
             LEFT JOIN journal_lines  opp_jl ON opp_jl.journal_entry_id = je.id
                                            AND opp_jl.id <> jl.id
             LEFT JOIN chart_of_accounts opp  ON opp.id = opp_jl.account_id
             LEFT JOIN bank_reconciliation_items ri
                    ON ri.journal_line_id = jl.id
                   AND ri.reconciliation_id = ?
             WHERE jl.account_id = ?
               AND je.company_id = ?
               AND je.status     = "posted"
               AND je.entry_date BETWEEN ? AND ?
             GROUP BY jl.id
             ORDER BY je.entry_date ASC, je.id ASC',
            [$reconciliationId, $accountId, $companyId, $periodStart, $periodEnd]
        );
    }

    /**
     * Toggle cleared status of a transaction line.
     */
    public static function toggleClear(
        int    $reconciliationId,
        int    $lineId,
        bool   $cleared,
        string $statementRef = '',
        string $clearedDate  = ''
    ): void {
        $existing = Database::fetchOne(
            'SELECT id FROM bank_reconciliation_items
             WHERE reconciliation_id = ? AND journal_line_id = ?',
            [$reconciliationId, $lineId]
        );

        if ($existing) {
            Database::execute(
                'UPDATE bank_reconciliation_items
                 SET is_cleared=?, statement_ref=?, cleared_date=?
                 WHERE id=?',
                [
                    $cleared ? 1 : 0,
                    $statementRef ?: null,
                    $clearedDate  ?: null,
                    $existing['id'],
                ]
            );
        } else {
            Database::execute(
                'INSERT INTO bank_reconciliation_items
                 (reconciliation_id, journal_line_id, is_cleared, statement_ref, cleared_date)
                 VALUES (?,?,?,?,?)',
                [
                    $reconciliationId,
                    $lineId,
                    $cleared ? 1 : 0,
                    $statementRef ?: null,
                    $clearedDate  ?: null,
                ]
            );
        }
    }

    /**
     * Calculate BRS summary.
     * Returns book balance, statement balance, and the difference.
     */
    public static function getSummary(
        int    $reconciliationId,
        int    $accountId,
        int    $companyId,
        string $periodStart,
        string $periodEnd,
        float  $statementBalance
    ): array {
        $txns = self::getBookTransactions(
            $reconciliationId, $accountId, $companyId, $periodStart, $periodEnd
        );

        // Book balance = opening + all movements
        $ob = Database::fetchOne(
            'SELECT opening_balance, ob_type FROM chart_of_accounts WHERE id = ?',
            [$accountId]
        );
        $bookBalance = $ob
            ? ($ob['ob_type'] === 'debit' ? (float)$ob['opening_balance'] : -(float)$ob['opening_balance'])
            : 0.0;

        // Add all prior period movements
        $prior = Database::fetchOne(
            'SELECT COALESCE(SUM(jl.dr_amount),0) AS dr,
                    COALESCE(SUM(jl.cr_amount),0) AS cr
             FROM journal_lines jl
             JOIN journal_entries je ON je.id = jl.journal_entry_id
             WHERE jl.account_id = ? AND je.company_id = ? AND je.status="posted"
               AND je.entry_date < ?',
            [$accountId, $companyId, $periodStart]
        );
        $bookBalance += (float)$prior['dr'] - (float)$prior['cr'];

        $unclearedDr = 0;
        $unclearedCr = 0;
        $clearedDr   = 0;
        $clearedCr   = 0;

        foreach ($txns as $t) {
            $bookBalance += (float)$t['dr_amount'] - (float)$t['cr_amount'];
            if ($t['is_cleared']) {
                $clearedDr += (float)$t['dr_amount'];
                $clearedCr += (float)$t['cr_amount'];
            } else {
                $unclearedDr += (float)$t['dr_amount'];
                $unclearedCr += (float)$t['cr_amount'];
            }
        }

        // BRS formula:
        // Statement Balance
        // + Deposits in transit (uncleared Dr in books but not in bank)
        // - Outstanding cheques (uncleared Cr in books but not in bank)
        // = Adjusted Bank Balance = Book Balance
        $adjustedBank = $statementBalance + $unclearedDr - $unclearedCr;
        $difference   = $bookBalance - $adjustedBank;

        return [
            'book_balance'     => $bookBalance,
            'statement_balance'=> $statementBalance,
            'adjusted_bank'    => $adjustedBank,
            'difference'       => $difference,
            'uncleared_dr'     => $unclearedDr,   // deposits in transit
            'uncleared_cr'     => $unclearedCr,   // outstanding cheques
            'cleared_dr'       => $clearedDr,
            'cleared_cr'       => $clearedCr,
            'is_reconciled'    => abs($difference) < 0.01,
        ];
    }

    /**
     * Mark a reconciliation as fully reconciled.
     */
    public static function markReconciled(int $id, int $companyId, float $bookBalance): void
    {
        Database::execute(
            'UPDATE bank_reconciliations
             SET status="reconciled", book_balance=?, updated_at=NOW()
             WHERE id=? AND company_id=?',
            [$bookBalance, $id, $companyId]
        );
    }
}
