<?php
/**
 * modules/journal/JournalEntry.php
 * Journal Entry Model — Handles double-entry vouchers & party allocations
 */
class JournalEntry {

    /**
     * Create a new journal entry (in draft).
     * $lines = [['account_id'=>X, 'party_id'=>Z, 'dr_amount'=>Y, 'cr_amount'=>Z, 'narration'=>'...'], ...]
     */
    public static function create(array $data, array $lines, int $companyId): int {
        self::validateLines($lines);

        $fiscalYear = Company::getActiveFiscalYear($companyId);
        if (!$fiscalYear) throw new Exception('No active fiscal year found.');

        $voucherNo = Company::nextVoucherNo(
            $data['voucher_type'] ?? 'JV',
            $companyId,
            Auth::branchId()
        );

        $totalDr = array_sum(array_column($lines, 'dr_amount'));
        $totalCr = array_sum(array_column($lines, 'cr_amount'));

        $pdo = Database::getInstance();
        $pdo->beginTransaction();
        try {
            // Insert header
            $jeId = Database::execute(
                'INSERT INTO journal_entries
                 (company_id, branch_id, fiscal_year_id, voucher_no, voucher_type,
                  entry_date, reference, narration, party_id, currency_id, exchange_rate,
                  total_debit, total_credit, status, created_by)
                 VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
                [
                    $companyId,
                    Auth::branchId(),
                    $fiscalYear['id'],
                    $voucherNo,
                    $data['voucher_type'] ?? 'JV',
                    $data['entry_date'],
                    $data['reference']    ?? null,
                    $data['narration']    ?? null,
                    !empty($data['party_id']) ? (int)$data['party_id'] : null,
                    !empty($data['currency_id']) ? (int)$data['currency_id'] : null,
                    $data['exchange_rate'] ?? 1,
                    $totalDr,
                    $totalCr,
                    'draft',
                    Auth::id(),
                ]
            );

            // Insert lines
            foreach ($lines as $i => $line) {
                Database::execute(
                    'INSERT INTO journal_lines
                     (journal_entry_id, account_id, party_id, dr_amount, cr_amount, narration, cost_centre_id, line_order)
                     VALUES (?,?,?,?,?,?,?,?)',
                    [
                        $jeId,
                        (int)$line['account_id'],
                        !empty($line['party_id']) ? (int)$line['party_id'] : null,
                        (float)($line['dr_amount'] ?? 0),
                        (float)($line['cr_amount'] ?? 0),
                        $line['narration'] ?? null,
                        !empty($line['cost_centre_id']) ? (int)$line['cost_centre_id'] : null,
                        $i,
                    ]
                );
            }

            $pdo->commit();
            return $jeId;
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    /**
     * Post a draft entry (makes it affect reports).
     */
    public static function post(int $jeId, int $companyId): void {
        $je = self::find($jeId, $companyId);
        if (!$je) throw new Exception('Journal entry not found.');
        if ($je['status'] !== 'draft') throw new Exception('Only draft entries can be posted.');

        // Re-validate balance
        $lines = self::getLines($jeId);
        self::validateLines($lines);

        Database::execute(
            'UPDATE journal_entries
             SET status="posted", posted_by=?, posted_at=NOW()
             WHERE id=? AND company_id=?',
            [Auth::id(), $jeId, $companyId]
        );
    }

    /**
     * Reverse a posted entry — creates a new reversal JV.
     */
    public static function reverse(int $jeId, string $reason, int $companyId): int {
        $je = self::find($jeId, $companyId);
        if (!$je) throw new Exception('Journal entry not found.');
        if ($je['status'] !== 'posted') throw new Exception('Only posted entries can be reversed.');
        if (!empty($je['reversed_by'])) throw new Exception('This entry has already been reversed.');

        $lines = self::getLines($jeId);

        // Swap dr and cr for reversal
        $revLines = array_map(function ($l) {
            return [
                'account_id' => $l['account_id'],
                'party_id'   => $l['party_id'] ?? null,
                'dr_amount'  => $l['cr_amount'],
                'cr_amount'  => $l['dr_amount'],
                'narration'  => 'Reversal: ' . ($l['narration'] ?? ''),
                'cost_centre_id' => $l['cost_centre_id'] ?? null,
            ];
        }, $lines);

        $revData = [
            'voucher_type' => 'JV',
            'entry_date'   => date('Y-m-d'),
            'reference'    => 'Reversal of ' . $je['voucher_no'],
            'narration'    => 'Reversal: ' . $reason,
            'party_id'     => $je['party_id'] ?? null,
        ];

        $revId = self::create($revData, $revLines, $companyId);
        self::post($revId, $companyId);

        Database::execute(
            'UPDATE journal_entries SET reversed_by=? WHERE id=? AND company_id=?',
            [$revId, $jeId, $companyId]
        );

        return $revId;
    }

    public static function find(int $id, int $companyId): ?array {
        return Database::fetchOne(
            'SELECT je.*, b.name AS branch_name, p.name AS party_name, p.code AS party_code, p.party_type
             FROM journal_entries je
             LEFT JOIN branches b ON b.id = je.branch_id
             LEFT JOIN parties  p ON p.id = je.party_id
             WHERE je.id = ? AND je.company_id = ?',
            [$id, $companyId]
        );
    }

    public static function getLines(int $jeId): array {
        return Database::fetchAll(
            'SELECT jl.*, c.code AS account_code, c.name AS account_name,
                    at.name AS type_name, p.name AS party_name, p.code AS party_code
             FROM journal_lines jl
             JOIN chart_of_accounts c  ON c.id  = jl.account_id
             JOIN account_types     at ON at.id = c.account_type_id
             LEFT JOIN parties      p  ON p.id  = jl.party_id
             WHERE jl.journal_entry_id = ?
             ORDER BY jl.line_order',
            [$jeId]
        );
    }

    public static function getList(
        int     $companyId,
        array   $filters  = [],
        int     $page     = 1,
        int     $perPage  = 25
    ): array {
        $where  = ['je.company_id = ?'];
        $params = [$companyId];

        if (!empty($filters['branch_id'])) {
            $where[]  = 'je.branch_id = ?';
            $params[] = $filters['branch_id'];
        }
        if (!empty($filters['voucher_type'])) {
            $where[]  = 'je.voucher_type = ?';
            $params[] = $filters['voucher_type'];
        }
        if (!empty($filters['status'])) {
            $where[]  = 'je.status = ?';
            $params[] = $filters['status'];
        }
        if (!empty($filters['from_date'])) {
            $where[]  = 'je.entry_date >= ?';
            $params[] = $filters['from_date'];
        }
        if (!empty($filters['to_date'])) {
            $where[]  = 'je.entry_date <= ?';
            $params[] = $filters['to_date'];
        }
        if (!empty($filters['party_id'])) {
            $where[]  = '(je.party_id = ? OR jl_p.party_id = ?)';
            $params[] = $filters['party_id'];
            $params[] = $filters['party_id'];
        }
        if (!empty($filters['search'])) {
            $where[]  = '(je.voucher_no LIKE ? OR je.narration LIKE ? OR je.reference LIKE ? OR p.name LIKE ?)';
            $s = '%' . $filters['search'] . '%';
            $params = array_merge($params, [$s, $s, $s, $s]);
        }

        $whereStr = implode(' AND ', $where);
        $offset   = ($page - 1) * $perPage;

        $total = Database::fetchOne(
            "SELECT COUNT(DISTINCT je.id) AS cnt
             FROM journal_entries je
             LEFT JOIN parties p ON p.id = je.party_id
             LEFT JOIN journal_lines jl_p ON jl_p.journal_entry_id = je.id
             WHERE $whereStr",
            $params
        )['cnt'];

        $rows = Database::fetchAll(
            "SELECT DISTINCT je.*, b.name AS branch_name, p.name AS party_name
             FROM journal_entries je
             LEFT JOIN branches b ON b.id = je.branch_id
             LEFT JOIN parties  p ON p.id = je.party_id
             LEFT JOIN journal_lines jl_p ON jl_p.journal_entry_id = je.id
             WHERE $whereStr
             ORDER BY je.entry_date DESC, je.id DESC
             LIMIT $perPage OFFSET $offset",
            $params
        );

        return [
            'rows'       => $rows,
            'total'      => (int)$total,
            'page'       => $page,
            'per_page'   => $perPage,
            'total_pages'=> (int)ceil($total / $perPage),
        ];
    }

    private static function validateLines(array $lines): void {
        if (count($lines) < 2) {
            throw new Exception('A journal entry must have at least 2 lines.');
        }

        $totalDr = 0;
        $totalCr = 0;
        foreach ($lines as $line) {
            $dr = (float)($line['dr_amount'] ?? 0);
            $cr = (float)($line['cr_amount'] ?? 0);
            if ($dr < 0 || $cr < 0) {
                throw new Exception('Amounts cannot be negative.');
            }
            if ($dr > 0 && $cr > 0) {
                throw new Exception('A line cannot have both debit and credit.');
            }
            $totalDr += $dr;
            $totalCr += $cr;
        }

        if (abs($totalDr - $totalCr) > 0.01) {
            throw new Exception(
                sprintf('Entry is unbalanced. Debit: %.2f, Credit: %.2f', $totalDr, $totalCr)
            );
        }
    }
}