<?php
/**
 * Company — active company/branch/fiscal year context
 */
class Company
{
    public static function getCurrent(): ?array
    {
        $id = Auth::companyId();
        if (!$id) return null;
        return Database::fetchOne('SELECT * FROM companies WHERE id = ?', [$id]);
    }

    public static function getActiveFiscalYear(int $companyId): ?array
    {
        return Database::fetchOne(
            'SELECT * FROM fiscal_years
             WHERE company_id = ? AND is_active = 1 AND is_closed = 0
             LIMIT 1',
            [$companyId]
        );
    }

    public static function getBranches(int $companyId): array
    {
        return Database::fetchAll(
            'SELECT * FROM branches WHERE company_id = ? AND is_active = 1 ORDER BY name',
            [$companyId]
        );
    }

    /**
     * Generate next voucher number safely (row-level lock).
     */
    public static function nextVoucherNo(string $type, int $companyId, ?int $branchId = null): string
    {
        $pdo = Database::getInstance();
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare(
                'SELECT id, prefix, last_number, pad_length
                 FROM voucher_sequences
                 WHERE company_id = ? AND voucher_type = ?
                   AND (branch_id = ? OR (branch_id IS NULL AND ? IS NULL))
                 FOR UPDATE'
            );
            $stmt->execute([$companyId, $type, $branchId, $branchId]);
            $seq = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$seq) {
                $pdo->prepare(
                    'INSERT INTO voucher_sequences
                     (company_id, branch_id, voucher_type, prefix, last_number, pad_length)
                     VALUES (?,?,?,?,0,5)'
                )->execute([$companyId, $branchId, $type, $type . '-']);
                $seqId  = (int) $pdo->lastInsertId();
                $next   = 1;
                $prefix = $type . '-';
                $pad    = 5;
            } else {
                $next   = $seq['last_number'] + 1;
                $seqId  = $seq['id'];
                $prefix = $seq['prefix'];
                $pad    = $seq['pad_length'];
            }

            $pdo->prepare('UPDATE voucher_sequences SET last_number = ? WHERE id = ?')
                ->execute([$next, $seqId]);
            $pdo->commit();
            return $prefix . str_pad($next, $pad, '0', STR_PAD_LEFT);
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }
}
