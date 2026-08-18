<?php
/**
 * PriceList.php — Price List model (Phase 6)
 */
class PriceList
{
    public static function getAll(int $companyId): array
    {
        return Database::fetchAll(
            'SELECT pl.*, cur.code AS currency_code,
                    COUNT(pli.id) AS item_count
             FROM price_lists pl
             LEFT JOIN currencies cur     ON cur.id = pl.currency_id
             LEFT JOIN price_list_items pli ON pli.price_list_id = pl.id
             WHERE pl.company_id = ?
             GROUP BY pl.id
             ORDER BY pl.name',
            [$companyId]
        );
    }

    public static function find(int $id, int $companyId): ?array
    {
        return Database::fetchOne(
            'SELECT pl.*, cur.code AS currency_code
             FROM price_lists pl
             LEFT JOIN currencies cur ON cur.id = pl.currency_id
             WHERE pl.id = ? AND pl.company_id = ?',
            [$id, $companyId]
        );
    }

    public static function getItems(int $priceListId): array
    {
        return Database::fetchAll(
            'SELECT pli.*,
                    i.code AS item_code,
                    i.name AS item_name,
                    i.sales_price AS default_price,
                    i.item_type,
                    u.symbol AS unit_symbol
             FROM price_list_items pli
             JOIN items i ON i.id = pli.item_id
             LEFT JOIN units u ON u.id = i.unit_id
             WHERE pli.price_list_id = ?
             ORDER BY i.name',
            [$priceListId]
        );
    }

    public static function create(array $data, int $companyId): int
    {
        return Database::execute(
            'INSERT INTO price_lists
             (company_id, name, currency_id, discount_pct, valid_from, valid_to, is_active, notes)
             VALUES (?,?,?,?,?,?,?,?)',
            [
                $companyId,
                trim($data['name']),
                $data['currency_id']   ?: null,
                (float)($data['discount_pct'] ?? 0),
                $data['valid_from']    ?: null,
                $data['valid_to']      ?: null,
                (int)($data['is_active'] ?? 1),
                $data['notes']         ?? null,
            ]
        );
    }

    public static function update(int $id, array $data, int $companyId): void
    {
        Database::execute(
            'UPDATE price_lists
             SET name=?, currency_id=?, discount_pct=?, valid_from=?, valid_to=?, is_active=?, notes=?
             WHERE id=? AND company_id=?',
            [
                trim($data['name']),
                $data['currency_id']   ?: null,
                (float)($data['discount_pct'] ?? 0),
                $data['valid_from']    ?: null,
                $data['valid_to']      ?: null,
                (int)($data['is_active'] ?? 1),
                $data['notes']         ?? null,
                $id,
                $companyId,
            ]
        );
    }

    /**
     * Save all items for a price list (full replace).
     */
    public static function saveItems(int $priceListId, array $items): void
    {
        Database::execute(
            'DELETE FROM price_list_items WHERE price_list_id = ?',
            [$priceListId]
        );
        foreach ($items as $item) {
            if (empty($item['item_id']) || !isset($item['rate'])) continue;
            Database::execute(
                'INSERT INTO price_list_items (price_list_id, item_id, rate, discount_pct, min_qty)
                 VALUES (?,?,?,?,?)',
                [
                    $priceListId,
                    (int) $item['item_id'],
                    (float) $item['rate'],
                    (float)($item['discount_pct'] ?? 0),
                    (float)($item['min_qty'] ?? 0),
                ]
            );
        }
    }

    /**
     * Get price for a specific item from a price list.
     * Falls back to item's default sales_price.
     */
    public static function getItemPrice(int $priceListId, int $itemId): ?array
    {
        $row = Database::fetchOne(
            'SELECT rate, discount_pct FROM price_list_items
             WHERE price_list_id = ? AND item_id = ?',
            [$priceListId, $itemId]
        );
        return $row ?: null;
    }

    /**
     * API: Get price list items as JSON for JS (item_id => rate map).
     */
    public static function getPriceMap(int $priceListId): array
    {
        $rows = Database::fetchAll(
            'SELECT item_id, rate, discount_pct FROM price_list_items WHERE price_list_id = ?',
            [$priceListId]
        );
        $map = [];
        foreach ($rows as $r) {
            $map[$r['item_id']] = ['rate' => (float)$r['rate'], 'disc' => (float)$r['discount_pct']];
        }
        return $map;
    }

    public static function delete(int $id, int $companyId): void
    {
        // Check usage
        $used = Database::fetchOne(
            'SELECT COUNT(*) AS cnt FROM invoices WHERE price_list_id = ? AND company_id = ?',
            [$id, $companyId]
        );
        if ((int)($used['cnt'] ?? 0) > 0) {
            throw new Exception('Cannot delete — price list is used in invoices.');
        }
        Database::execute('DELETE FROM price_lists WHERE id = ? AND company_id = ?', [$id, $companyId]);
    }
}
