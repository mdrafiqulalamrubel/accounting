<?php
/**
 * Cheque — Cheque management (issued, received, post-dated, clearing)
 */
class Cheque
{
    public static function getList(
        int   $companyId,
        array $filters  = [],
        int   $page     = 1,
        int   $perPage  = 30
    ): array {
        $where  = ['ch.company_id = ?'];
        $params = [$companyId];

        if (!empty($filters['cheque_type'])) {
            $where[]  = 'ch.cheque_type = ?';
            $params[] = $filters['cheque_type'];
        }
        if (!empty($filters['status'])) {
            $where[]  = 'ch.status = ?';
            $params[] = $filters['status'];
        }
        if (!empty($filters['bank_account_id'])) {
            $where[]  = 'ch.bank_account_id = ?';
            $params[] = $filters['bank_account_id'];
        }
        if (!empty($filters['from_date'])) {
            $where[]  = 'ch.cheque_date >= ?';
            $params[] = $filters['from_date'];
        }
        if (!empty($filters['to_date'])) {
            $where[]  = 'ch.cheque_date <= ?';
            $params[] = $filters['to_date'];
        }
        if (!empty($filters['search'])) {
            $where[]  = '(ch.cheque_no LIKE ? OR p.name LIKE ?)';
            $s = '%'.$filters['search'].'%';
            $params[] = $s; $params[] = $s;
        }

        $whereStr = implode(' AND ', $where);
        $offset   = ($page-1) * $perPage;

        $total = Database::fetchOne(
            "SELECT COUNT(*) AS cnt
             FROM cheques ch
             LEFT JOIN parties p ON p.id = ch.party_id
             WHERE $whereStr",
            $params
        )['cnt'];

        $rows = Database::fetchAll(
            "SELECT ch.*,
                    p.name  AS party_name,
                    ba.name AS bank_account_name,
                    ba.bank_name
             FROM cheques ch
             LEFT JOIN parties p             ON p.id  = ch.party_id
             LEFT JOIN chart_of_accounts ba  ON ba.id = ch.bank_account_id
             WHERE $whereStr
             ORDER BY ch.cheque_date DESC, ch.id DESC
             LIMIT $perPage OFFSET $offset",
            $params
        );

        return [
            'rows'        => $rows,
            'total'       => (int)$total,
            'page'        => $page,
            'per_page'    => $perPage,
            'total_pages' => (int)ceil($total / $perPage),
        ];
    }

    public static function find(int $id, int $companyId): ?array
    {
        return Database::fetchOne(
            'SELECT ch.*, p.name AS party_name, ba.name AS bank_account_name
             FROM cheques ch
             LEFT JOIN parties p            ON p.id  = ch.party_id
             LEFT JOIN chart_of_accounts ba ON ba.id = ch.bank_account_id
             WHERE ch.id = ? AND ch.company_id = ?',
            [$id, $companyId]
        );
    }

    public static function create(array $data, int $companyId): int
    {
        return Database::execute(
            'INSERT INTO cheques
             (company_id, cheque_type, cheque_no, cheque_date, bank_name,
              amount, party_id, bank_account_id, journal_entry_id, status, notes)
             VALUES (?,?,?,?,?,?,?,?,?,?,?)',
            [
                $companyId,
                $data['cheque_type'],
                trim($data['cheque_no']),
                $data['cheque_date'],
                $data['bank_name']      ?? null,
                (float)$data['amount'],
                $data['party_id']       ?: null,
                $data['bank_account_id'] ?: null,
                $data['journal_entry_id'] ?? null,
                $data['status']         ?? 'pending',
                $data['notes']          ?? null,
            ]
        );
    }

    /**
     * Clear / bounce / cancel a cheque and optionally auto-create journal entry.
     */
    public static function updateStatus(
        int    $id,
        int    $companyId,
        string $status,
        string $clearingDate = ''
    ): bool {
        Database::execute(
            'UPDATE cheques
             SET status=?, clearing_date=?, cleared_by=?, updated_at=NOW()
             WHERE id=? AND company_id=?',
            [
                $status,
                $clearingDate ?: null,
                Auth::id(),
                $id,
                $companyId,
            ]
        );
        return true;
    }

    /**
     * Get cheques due for clearing (post-dated cheques whose date has arrived).
     */
    public static function getDueCheques(int $companyId): array
    {
        return Database::fetchAll(
            'SELECT ch.*, p.name AS party_name, ba.name AS bank_account_name
             FROM cheques ch
             LEFT JOIN parties p            ON p.id  = ch.party_id
             LEFT JOIN chart_of_accounts ba ON ba.id = ch.bank_account_id
             WHERE ch.company_id = ?
               AND ch.status      = "post_dated"
               AND ch.cheque_date <= CURDATE()
             ORDER BY ch.cheque_date ASC',
            [$companyId]
        );
    }

    /**
     * Summary totals by type and status.
     */
    public static function getSummary(int $companyId): array
    {
        return Database::fetchAll(
            'SELECT cheque_type, status,
                    COUNT(*)       AS count,
                    SUM(amount)    AS total_amount
             FROM cheques
             WHERE company_id = ?
             GROUP BY cheque_type, status',
            [$companyId]
        );
    }
}
