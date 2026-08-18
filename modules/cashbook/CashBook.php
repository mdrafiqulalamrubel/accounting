<?php
/**
 * CashBook — model for Cash Book report & management
 *
 * A cash book shows every debit (receipt) and credit (payment) movement
 * through accounts marked is_cash = 1, with running balance.
 */
class CashBook
{
    /**
     * Get all cash accounts for a company.
     */
    public static function getCashAccounts(int $companyId): array
    {
        return Database::fetchAll(
            'SELECT c.id, c.code, c.name, c.opening_balance, c.ob_type
             FROM chart_of_accounts c
             WHERE c.company_id = ? AND c.is_cash = 1 AND c.is_active = 1
             ORDER BY c.sort_order, c.code',
            [$companyId]
        );
    }

    /**
     * Get the opening balance for a cash account up to (but not including) fromDate.
     * Returns ['amount' => float, 'side' => 'Dr'|'Cr']
     */
    public static function getOpeningBalance(
        int    $accountId,
        int    $companyId,
        string $fromDate
    ): array {
        $account = Database::fetchOne(
            'SELECT opening_balance, ob_type FROM chart_of_accounts WHERE id = ? AND company_id = ?',
            [$accountId, $companyId]
        );
        if (!$account) return ['amount' => 0, 'side' => 'Dr'];

        $ob   = (float) $account['opening_balance'];
        $obDr = $account['ob_type'] === 'debit'  ? $ob : 0;
        $obCr = $account['ob_type'] === 'credit' ? $ob : 0;

        // Add all posted lines strictly before fromDate
        $totals = Database::fetchOne(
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

        $totalDr = $obDr + (float) $totals['dr'];
        $totalCr = $obCr + (float) $totals['cr'];
        $net     = $totalDr - $totalCr;

        return [
            'amount' => abs($net),
            'side'   => $net >= 0 ? 'Dr' : 'Cr',
        ];
    }

    /**
     * Get all transactions for the cash book in the date range.
     * Returns rows with running balance pre-calculated.
     */
    public static function getTransactions(
        int    $accountId,
        int    $companyId,
        string $fromDate,
        string $toDate
    ): array {
        $rows = Database::fetchAll(
            'SELECT
                je.entry_date,
                je.voucher_no,
                je.voucher_type,
                je.narration           AS je_narration,
                jl.narration           AS line_narration,
                jl.dr_amount,
                jl.cr_amount,
                je.id                  AS je_id,
                -- Opposite account(s) for display
                GROUP_CONCAT(
                    DISTINCT opp.name
                    ORDER BY opp.name
                    SEPARATOR ", "
                )                      AS particulars
             FROM journal_lines jl
             JOIN journal_entries je   ON je.id  = jl.journal_entry_id
             -- Join other lines in same entry to get opposite account names
             LEFT JOIN journal_lines  opp_jl ON opp_jl.journal_entry_id = je.id
                                            AND opp_jl.id <> jl.id
             LEFT JOIN chart_of_accounts opp  ON opp.id = opp_jl.account_id
             WHERE jl.account_id = ?
               AND je.company_id = ?
               AND je.status     = "posted"
               AND je.entry_date BETWEEN ? AND ?
             GROUP BY jl.id
             ORDER BY je.entry_date ASC, je.id ASC',
            [$accountId, $companyId, $fromDate, $toDate]
        );

        return $rows;
    }

    /**
     * Build statement rows with running balance.
     */
    public static function buildStatement(
        int    $accountId,
        int    $companyId,
        string $fromDate,
        string $toDate
    ): array {
        $ob       = self::getOpeningBalance($accountId, $companyId, $fromDate);
        $txns     = self::getTransactions($accountId, $companyId, $fromDate, $toDate);

        $balance  = $ob['side'] === 'Dr' ? $ob['amount'] : -$ob['amount'];
        $rows     = [];
        $totDr    = 0;
        $totCr    = 0;

        foreach ($txns as $t) {
            $dr       = (float) $t['dr_amount'];
            $cr       = (float) $t['cr_amount'];
            $balance += $dr - $cr;
            $totDr   += $dr;
            $totCr   += $cr;

            $rows[] = [
                'date'        => $t['entry_date'],
                'voucher_no'  => $t['voucher_no'],
                'voucher_type'=> $t['voucher_type'],
                'particulars' => $t['particulars'] ?: ($t['line_narration'] ?: $t['je_narration']),
                'narration'   => $t['je_narration'],
                'dr_amount'   => $dr,
                'cr_amount'   => $cr,
                'balance'     => abs($balance),
                'balance_side'=> $balance >= 0 ? 'Dr' : 'Cr',
                'je_id'       => $t['je_id'],
            ];
        }

        $closingBal = $ob['side'] === 'Dr'
            ? ($ob['amount'] + $totDr - $totCr)
            : (-$ob['amount'] + $totDr - $totCr);

        return [
            'opening'      => $ob,
            'rows'         => $rows,
            'total_dr'     => $totDr,
            'total_cr'     => $totCr,
            'closing'      => [
                'amount' => abs($closingBal),
                'side'   => $closingBal >= 0 ? 'Dr' : 'Cr',
            ],
        ];
    }

    /**
     * Get totals summary for dashboard/header cards.
     */
    public static function getDailySummary(int $companyId, string $date): array
    {
        $cashAccountIds = array_column(self::getCashAccounts($companyId), 'id');
        if (empty($cashAccountIds)) {
            return ['receipts' => 0, 'payments' => 0, 'net' => 0];
        }

        $placeholders = implode(',', array_fill(0, count($cashAccountIds), '?'));
        $params       = array_merge($cashAccountIds, [$companyId, $date]);

        $totals = Database::fetchOne(
            "SELECT COALESCE(SUM(jl.dr_amount),0) AS total_dr,
                    COALESCE(SUM(jl.cr_amount),0) AS total_cr
             FROM journal_lines jl
             JOIN journal_entries je ON je.id = jl.journal_entry_id
             WHERE jl.account_id IN ($placeholders)
               AND je.company_id = ?
               AND je.status     = 'posted'
               AND je.entry_date = ?",
            $params
        );

        return [
            'receipts' => (float) $totals['total_dr'],
            'payments' => (float) $totals['total_cr'],
            'net'      => (float) $totals['total_dr'] - (float) $totals['total_cr'],
        ];
    }
}
