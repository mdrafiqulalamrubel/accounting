<?php
/**
 * LedgerBook — model for individual account ledger statement
 *
 * Shows all debit/credit postings to any account with running balance.
 * Used for all accounts in Chart of Accounts.
 */
class LedgerBook
{
    /**
     * Get opening balance for an account before the fromDate.
     */
    public static function getOpeningBalance(
        int    $accountId,
        int    $companyId,
        string $fromDate
    ): array {
        $account = Database::fetchOne(
            'SELECT opening_balance, ob_type, name
             FROM chart_of_accounts
             WHERE id = ? AND company_id = ?',
            [$accountId, $companyId]
        );
        if (!$account) return ['amount' => 0, 'side' => 'Dr'];

        $ob   = (float)$account['opening_balance'];
        $obDr = $account['ob_type'] === 'debit'  ? $ob : 0;
        $obCr = $account['ob_type'] === 'credit' ? $ob : 0;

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

        $totalDr = $obDr + (float)$totals['dr'];
        $totalCr = $obCr + (float)$totals['cr'];
        $net     = $totalDr - $totalCr;

        return ['amount' => abs($net), 'side' => $net >= 0 ? 'Dr' : 'Cr'];
    }

    /**
     * Get all posted transactions for an account in the date range.
     */
    public static function getTransactions(
        int    $accountId,
        int    $companyId,
        string $fromDate,
        string $toDate
    ): array {
        return Database::fetchAll(
            'SELECT
                je.entry_date,
                je.voucher_no,
                je.voucher_type,
                je.reference,
                je.narration          AS je_narration,
                jl.narration          AS line_narration,
                jl.dr_amount,
                jl.cr_amount,
                je.id                 AS je_id,
                b.name                AS branch_name,
                GROUP_CONCAT(
                    DISTINCT CONCAT(opp.code," ",opp.name)
                    ORDER BY opp.code
                    SEPARATOR " / "
                )                     AS contra_accounts
             FROM journal_lines jl
             JOIN journal_entries je   ON je.id = jl.journal_entry_id
             LEFT JOIN branches       b   ON b.id  = je.branch_id
             LEFT JOIN journal_lines  opp_jl ON opp_jl.journal_entry_id = je.id
                                            AND opp_jl.id <> jl.id
             LEFT JOIN chart_of_accounts opp  ON opp.id = opp_jl.account_id
             WHERE jl.account_id = ?
               AND je.company_id = ?
               AND je.status     = "posted"
               AND je.entry_date BETWEEN ? AND ?
             GROUP BY jl.id
             ORDER BY je.entry_date ASC, je.id ASC, jl.line_order ASC',
            [$accountId, $companyId, $fromDate, $toDate]
        );
    }

    /**
     * Build full statement with running balance.
     */
    public static function buildStatement(
        int    $accountId,
        int    $companyId,
        string $fromDate,
        string $toDate
    ): array {
        $ob      = self::getOpeningBalance($accountId, $companyId, $fromDate);
        $txns    = self::getTransactions($accountId, $companyId, $fromDate, $toDate);
        $account = Database::fetchOne(
            'SELECT c.*, at.name AS type_name, at.code AS type_code, at.normal_balance
             FROM chart_of_accounts c
             JOIN account_types at ON at.id = c.account_type_id
             WHERE c.id = ? AND c.company_id = ?',
            [$accountId, $companyId]
        );

        $balance = $ob['side'] === 'Dr' ? $ob['amount'] : -$ob['amount'];
        $rows    = [];
        $totDr   = 0;
        $totCr   = 0;

        foreach ($txns as $t) {
            $dr       = (float)$t['dr_amount'];
            $cr       = (float)$t['cr_amount'];
            $balance += $dr - $cr;
            $totDr   += $dr;
            $totCr   += $cr;

            $rows[] = [
                'date'             => $t['entry_date'],
                'voucher_no'       => $t['voucher_no'],
                'voucher_type'     => $t['voucher_type'],
                'reference'        => $t['reference'],
                'particulars'      => $t['contra_accounts']
                                        ?: ($t['line_narration'] ?: $t['je_narration']),
                'narration'        => $t['je_narration'],
                'branch'           => $t['branch_name'],
                'dr_amount'        => $dr,
                'cr_amount'        => $cr,
                'balance'          => abs($balance),
                'balance_side'     => $balance >= 0 ? 'Dr' : 'Cr',
                'je_id'            => $t['je_id'],
            ];
        }

        $closingBal = ($ob['side'] === 'Dr' ? $ob['amount'] : -$ob['amount'])
                      + $totDr - $totCr;

        return [
            'account'  => $account,
            'opening'  => $ob,
            'rows'     => $rows,
            'total_dr' => $totDr,
            'total_cr' => $totCr,
            'closing'  => [
                'amount' => abs($closingBal),
                'side'   => $closingBal >= 0 ? 'Dr' : 'Cr',
            ],
        ];
    }

    /**
     * Get all accounts (flat) for the account selector dropdown.
     */
    public static function getAllAccounts(int $companyId): array
    {
        return Database::fetchAll(
            'SELECT c.id, c.code, c.name, c.is_group, c.level,
                    at.name AS type_name, at.code AS type_code
             FROM chart_of_accounts c
             JOIN account_types at ON at.id = c.account_type_id
             WHERE c.company_id = ? AND c.is_active = 1
             ORDER BY c.sort_order, c.code',
            [$companyId]
        );
    }

    /**
     * Get all ledger accounts grouped by type — for the account chooser modal.
     */
    public static function getGrouped(int $companyId): array
    {
        $accounts = self::getAllAccounts($companyId);
        $grouped  = [];
        foreach ($accounts as $a) {
            $grouped[$a['type_name']][] = $a;
        }
        return $grouped;
    }
}
