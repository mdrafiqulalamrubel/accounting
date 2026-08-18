<?php
/**
 * modules/fixed_assets/FixedAsset.php
 * Fixed Asset Model — matches real DB schema
 *
 * DB columns (fixed_assets table):
 *   id, company_id, branch_id, category_id, asset_code, name,
 *   description, purchase_date, purchase_cost, salvage_value,
 *   useful_life_years, depreciation_method (straight_line|declining_balance),
 *   current_value, accumulated_dep, last_dep_date, disposal_date,
 *   disposal_value, status (active|disposed|fully_depreciated), notes
 *
 * DB columns (asset_categories table):
 *   id, company_id, name, depreciation_method, useful_life_years,
 *   salvage_percent, asset_account_id, dep_account_id, acc_dep_account_id
 */
class FixedAsset
{
    // Map DB enum values to display labels
    const METHOD_SLM = 'straight_line';
    const METHOD_WDV = 'declining_balance';

    public static function methodLabel(string $method): string
    {
        return $method === self::METHOD_WDV ? 'WDV (Declining Balance)' : 'SLM (Straight Line)';
    }

    public static function methodShort(string $method): string
    {
        return $method === self::METHOD_WDV ? 'WDV' : 'SLM';
    }

    // ─── Asset Register ───────────────────────────────────────────────
    public static function getList(int $companyId, array $filters = [], int $page = 1, int $perPage = 25): array
    {
        $where  = ['fa.company_id = ?'];
        $params = [$companyId];

        if (!empty($filters['category_id'])) { $where[] = 'fa.category_id = ?'; $params[] = $filters['category_id']; }
        if (!empty($filters['status']))       { $where[] = 'fa.status = ?';      $params[] = $filters['status']; }
        if (!empty($filters['search'])) {
            $s = '%' . $filters['search'] . '%';
            $where[] = '(fa.name LIKE ? OR fa.asset_code LIKE ?)';
            $params  = array_merge($params, [$s, $s]);
        }

        $whereStr = implode(' AND ', $where);
        $offset   = ($page - 1) * $perPage;

        $data = Database::fetchAll(
            "SELECT fa.*, ac.name AS category_name
             FROM fixed_assets fa
             LEFT JOIN asset_categories ac ON ac.id = fa.category_id
             WHERE {$whereStr}
             ORDER BY fa.purchase_date DESC, fa.id DESC
             LIMIT {$perPage} OFFSET {$offset}",
            $params
        );

        $total = Database::fetchOne(
            "SELECT COUNT(*) AS cnt FROM fixed_assets fa WHERE {$whereStr}",
            $params
        )['cnt'] ?? 0;

        return ['data' => $data, 'total' => $total];
    }

    public static function find(int $id, int $companyId): ?array
    {
        return Database::fetchOne(
            "SELECT fa.*, ac.name AS category_name, ac.depreciation_method AS default_method,
                    ac.useful_life_years AS default_life
             FROM fixed_assets fa
             LEFT JOIN asset_categories ac ON ac.id = fa.category_id
             WHERE fa.id = ? AND fa.company_id = ?",
            [$id, $companyId]
        ) ?: null;
    }

    // ─── Create Asset ──────────────────────────────────────────────────
    public static function create(array $data, int $companyId): int
    {
        if (empty($data['name'])) throw new Exception('Asset name is required.');
        $purchaseCost = (float)($data['purchase_cost'] ?? 0);
        if ($purchaseCost <= 0) throw new Exception('Purchase cost must be positive.');

        $assetCode = trim($data['asset_code'] ?? '');
        if (!$assetCode) {
            $seq = Database::fetchOne("SELECT COUNT(*)+1 AS n FROM fixed_assets WHERE company_id=?", [$companyId])['n'] ?? 1;
            $assetCode = 'FA-' . str_pad($seq, 4, '0', STR_PAD_LEFT);
        }

        $accDep    = (float)($data['accumulated_depreciation'] ?? 0);
        $currValue = $purchaseCost - $accDep;
        $method    = $data['depreciation_method'] ?? self::METHOD_SLM;
        $categoryId = (int)($data['category_id'] ?? 0);

        if (!$categoryId) throw new Exception('Category is required.');

        Database::execute(
            "INSERT INTO fixed_assets
             (company_id, category_id, asset_code, name, description,
              purchase_date, purchase_cost, salvage_value, useful_life_years,
              depreciation_method, current_value, accumulated_dep, status, notes)
             VALUES (?,?,?,?,?,?,?,?,?,?,?,?,'active',?)",
            [
                $companyId,
                $categoryId,
                $assetCode,
                trim($data['name']),
                trim($data['description'] ?? ''),
                $data['purchase_date'],
                $purchaseCost,
                (float)($data['salvage_value'] ?? 0),
                (float)($data['useful_life_years'] ?? 5),
                $method,
                max(0, $currValue),
                $accDep,
                trim($data['notes'] ?? ''),
            ]
        );

        return Database::lastInsertId();
    }

    // ─── Calculate Annual Depreciation ────────────────────────────────
    public static function calculateDepreciation(array $asset): float
    {
        $method  = $asset['depreciation_method'] ?? self::METHOD_SLM;
        $cost    = (float)$asset['purchase_cost'];
        $salvage = (float)($asset['salvage_value'] ?? 0);
        $bv      = (float)($asset['current_value'] ?? $cost);
        $life    = (float)($asset['useful_life_years'] ?? 5);

        if ($method === self::METHOD_SLM) {
            return $life > 0 ? ($cost - $salvage) / $life : 0;
        } else {
            // Declining Balance: need a rate; derive from life using Rule of 72 or use 2/life
            $rate = $life > 0 ? (2 / $life) : 0.2;
            return max(0, ($bv - $salvage) * $rate);
        }
    }

    // ─── Run Depreciation ──────────────────────────────────────────────
    public static function runDepreciation(int $assetId, int $companyId, string $depDate, float $amount, string $narration = ''): int
    {
        $asset = self::find($assetId, $companyId);
        if (!$asset) throw new Exception('Asset not found.');
        if ($asset['status'] !== 'active') throw new Exception('Asset is not active.');

        $newAccumDep = (float)$asset['accumulated_dep'] + $amount;
        $newCurrValue = max((float)$asset['salvage_value'], (float)$asset['purchase_cost'] - $newAccumDep);
        $newStatus   = $newCurrValue <= (float)$asset['salvage_value'] ? 'fully_depreciated' : 'active';

        Database::execute(
            "UPDATE fixed_assets SET accumulated_dep=?, current_value=?, last_dep_date=?, status=? WHERE id=?",
            [$newAccumDep, $newCurrValue, $depDate, $newStatus, $assetId]
        );

        // Log it in journal_entries as a general ledger entry
        // (category dep_account_id → acc_dep_account_id)
        return $assetId; // return asset id as log reference
    }

    // ─── Dispose Asset ─────────────────────────────────────────────────
    public static function dispose(int $assetId, int $companyId, array $data): void
    {
        $asset = self::find($assetId, $companyId);
        if (!$asset) throw new Exception('Asset not found.');
        if ($asset['status'] === 'disposed') throw new Exception('Already disposed.');

        Database::execute(
            "UPDATE fixed_assets
             SET status='disposed', disposal_date=?, disposal_value=?, notes=CONCAT(IFNULL(notes,''), '\nDisposed: ', ?)
             WHERE id=? AND company_id=?",
            [
                $data['disposal_date'],
                (float)($data['sale_price'] ?? 0),
                trim($data['reason'] ?? ''),
                $assetId,
                $companyId,
            ]
        );
    }

    // ─── Depreciation Schedule ─────────────────────────────────────────
    public static function getSchedule(array $asset): array
    {
        $schedule  = [];
        $cost      = (float)$asset['purchase_cost'];
        $salvage   = (float)($asset['salvage_value'] ?? 0);
        $life      = max(1, (float)($asset['useful_life_years'] ?? 5));
        $method    = $asset['depreciation_method'] ?? self::METHOD_SLM;
        $year      = (int)date('Y', strtotime($asset['purchase_date']));
        $bv        = $cost;
        $accumDep  = 0;
        $rate      = $method === self::METHOD_WDV && $life > 0 ? 2 / $life : 0;

        for ($y = 1; $y <= (int)$life; $y++) {
            if ($method === self::METHOD_SLM) {
                $dep = $life > 0 ? ($cost - $salvage) / $life : 0;
            } else {
                $dep = max(0, ($bv - $salvage) * $rate);
            }
            $dep      = min($dep, max(0, $bv - $salvage));
            $accumDep += $dep;
            $bv       -= $dep;

            $schedule[] = [
                'year'          => $y,
                'period'        => 'Year ' . $y . ' (' . ($year + $y - 1) . '-' . ($year + $y) . ')',
                'opening_value' => $bv + $dep,
                'depreciation'  => $dep,
                'accum_dep'     => $accumDep,
                'closing_value' => max($salvage, $bv),
            ];
            if ($bv <= $salvage + 0.01) break;
        }

        return $schedule;
    }

    // ─── Summary Stats ─────────────────────────────────────────────────
    public static function getSummaryStats(int $companyId): array
    {
        return Database::fetchOne(
            "SELECT COUNT(*) AS total_assets,
                    COALESCE(SUM(purchase_cost), 0) AS total_cost,
                    COALESCE(SUM(accumulated_dep), 0) AS total_dep,
                    COALESCE(SUM(current_value), 0) AS total_book_value,
                    COUNT(CASE WHEN status='active' THEN 1 END) AS active_count,
                    COUNT(CASE WHEN status='disposed' THEN 1 END) AS disposed_count,
                    COUNT(CASE WHEN status='fully_depreciated' THEN 1 END) AS fully_dep_count
             FROM fixed_assets WHERE company_id=?",
            [$companyId]
        ) ?? [];
    }

    public static function lastInsertId(): int
    {
        return (int)Database::fetchOne("SELECT LAST_INSERT_ID() AS id")['id'];
    }
}
