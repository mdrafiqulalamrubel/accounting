<?php
/**
 * Item.php — Item Master model (Phase 8)
 * Covers: items table with categories, units, HSN, tax, accounts, barcodes
 */
class Item
{
    // ---------------------------------------------------------------
    // LIST with filters + pagination
    // ---------------------------------------------------------------
    public static function getList(
        int   $companyId,
        array $filters  = [],
        int   $page     = 1,
        int   $perPage  = 30
    ): array {
        $where  = ['i.company_id = ?'];
        $params = [$companyId];

        if (!empty($filters['search'])) {
            $s        = '%' . $filters['search'] . '%';
            $where[]  = '(i.name LIKE ? OR i.code LIKE ? OR i.barcode LIKE ? OR i.description LIKE ?)';
            $params   = array_merge($params, [$s, $s, $s, $s]);
        }
        if (!empty($filters['category_id'])) {
            $where[]  = 'i.category_id = ?';
            $params[] = (int)$filters['category_id'];
        }
        if (isset($filters['item_type']) && $filters['item_type'] !== '') {
            $where[]  = 'i.item_type = ?';
            $params[] = $filters['item_type'];
        }
        if (isset($filters['is_active']) && $filters['is_active'] !== '') {
            $where[]  = 'i.is_active = ?';
            $params[] = (int)$filters['is_active'];
        }
        if (!empty($filters['low_stock'])) {
            // Items where stock_balance < min_stock
            $where[] = 'i.min_stock > 0 AND COALESCE((
                SELECT SUM(sb.qty) FROM stock_balance sb
                WHERE sb.item_id = i.id AND sb.company_id = i.company_id
            ), 0) < i.min_stock';
        }

        $whereStr = implode(' AND ', $where);
        $offset   = ($page - 1) * $perPage;

        $total = (int) Database::fetchOne(
            "SELECT COUNT(*) AS cnt FROM items i WHERE $whereStr",
            $params
        )['cnt'];

        $rows = Database::fetchAll(
            "SELECT i.*,
                    ic.name       AS category_name,
                    u.symbol      AS unit_symbol,
                    u.name        AS unit_name,
                    pu.symbol     AS purchase_unit_symbol,
                    tc.name       AS tax_cat_name,
                    hc.hsn_code   AS hsn_code_val,
                    -- Current stock across all warehouses
                    COALESCE((
                        SELECT SUM(sb.qty) FROM stock_balance sb
                        WHERE sb.item_id = i.id AND sb.company_id = i.company_id
                    ), 0) AS stock_qty,
                    COALESCE((
                        SELECT SUM(sb.value) FROM stock_balance sb
                        WHERE sb.item_id = i.id AND sb.company_id = i.company_id
                    ), 0) AS stock_value
             FROM items i
             LEFT JOIN item_categories ic ON ic.id = i.category_id
             LEFT JOIN units           u  ON u.id  = i.unit_id
             LEFT JOIN units           pu ON pu.id = i.purchase_unit_id
             LEFT JOIN tax_categories  tc ON tc.id = i.tax_cat_id
             LEFT JOIN hsn_codes       hc ON hc.id = i.hsn_id
             WHERE $whereStr
             ORDER BY ic.name, i.name ASC
             LIMIT $perPage OFFSET $offset",
            $params
        );

        return compact('rows', 'total', 'page', 'per_page', 'total_pages') + [
            'total_pages' => (int) ceil($total / $perPage),
            'per_page'    => $perPage,
        ];
    }

    // ---------------------------------------------------------------
    // FIND SINGLE ITEM (full detail)
    // ---------------------------------------------------------------
    public static function find(int $id, int $companyId): ?array
    {
        return Database::fetchOne(
            "SELECT i.*,
                    ic.name       AS category_name,
                    u.symbol      AS unit_symbol,
                    u.name        AS unit_name,
                    pu.symbol     AS purchase_unit_symbol,
                    tc.name       AS tax_cat_name,
                    hc.hsn_code   AS hsn_code_val,
                    sa.name       AS sales_account_name,
                    pa.name       AS purchase_account_name,
                    ska.name      AS stock_account_name,
                    COALESCE((
                        SELECT SUM(sb.qty) FROM stock_balance sb
                        WHERE sb.item_id = i.id AND sb.company_id = i.company_id
                    ), 0) AS stock_qty,
                    COALESCE((
                        SELECT SUM(sb.value) FROM stock_balance sb
                        WHERE sb.item_id = i.id AND sb.company_id = i.company_id
                    ), 0) AS stock_value
             FROM items i
             LEFT JOIN item_categories ic  ON ic.id  = i.category_id
             LEFT JOIN units           u   ON u.id   = i.unit_id
             LEFT JOIN units           pu  ON pu.id  = i.purchase_unit_id
             LEFT JOIN tax_categories  tc  ON tc.id  = i.tax_cat_id
             LEFT JOIN hsn_codes       hc  ON hc.id  = i.hsn_id
             LEFT JOIN chart_of_accounts sa  ON sa.id  = i.sales_account_id
             LEFT JOIN chart_of_accounts pa  ON pa.id  = i.purchase_account_id
             LEFT JOIN chart_of_accounts ska ON ska.id = i.stock_account_id
             WHERE i.id = ? AND i.company_id = ?",
            [$id, $companyId]
        );
    }

    // ---------------------------------------------------------------
    // FIND BY BARCODE
    // ---------------------------------------------------------------
    public static function findByBarcode(string $barcode, int $companyId): ?array
    {
        return Database::fetchOne(
            "SELECT i.*,
                    u.symbol AS unit_symbol,
                    ic.name  AS category_name,
                    COALESCE((
                        SELECT SUM(sb.qty) FROM stock_balance sb
                        WHERE sb.item_id = i.id AND sb.company_id = i.company_id
                    ), 0) AS stock_qty
             FROM items i
             LEFT JOIN units           u  ON u.id = i.unit_id
             LEFT JOIN item_categories ic ON ic.id = i.category_id
             WHERE i.barcode = ? AND i.company_id = ? AND i.is_active = 1",
            [$barcode, $companyId]
        );
    }

    // ---------------------------------------------------------------
    // CREATE
    // ---------------------------------------------------------------
    public static function create(array $data, int $companyId): int
    {
        // Auto-generate code if blank
        if (empty($data['code'])) {
            $max = Database::fetchOne(
                "SELECT MAX(CAST(REPLACE(code,'ITEM','') AS UNSIGNED)) AS mx
                 FROM items WHERE company_id=? AND code LIKE 'ITEM%'",
                [$companyId]
            );
            $data['code'] = 'ITEM' . str_pad(($max['mx'] ?? 0) + 1, 4, '0', STR_PAD_LEFT);
        }

        return Database::execute(
            'INSERT INTO items
             (company_id, category_id, code, name, description, item_type,
              hsn_id, tax_cat_id, unit_id, purchase_unit_id,
              sales_price, purchase_price, mrp,
              min_stock, reorder_qty, opening_stock, opening_value,
              valuation_method, is_batch_tracked, is_serial_tracked,
              barcode, image,
              sales_account_id, purchase_account_id, stock_account_id,
              is_active)
             VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
            [
                $companyId,
                $data['category_id']       ?: null,
                trim($data['code']),
                trim($data['name']),
                $data['description']       ?? null,
                $data['item_type']         ?? 'goods',
                $data['hsn_id']            ?: null,
                $data['tax_cat_id']        ?: null,
                $data['unit_id']           ?: null,
                $data['purchase_unit_id']  ?: null,
                (float)($data['sales_price']    ?? 0),
                (float)($data['purchase_price'] ?? 0),
                (float)($data['mrp']            ?? 0),
                (float)($data['min_stock']      ?? 0),
                (float)($data['reorder_qty']    ?? 0),
                (float)($data['opening_stock']  ?? 0),
                (float)($data['opening_value']  ?? 0),
                $data['valuation_method']  ?? 'average',
                (int)($data['is_batch_tracked']  ?? 0),
                (int)($data['is_serial_tracked'] ?? 0),
                $data['barcode']           ?: null,
                $data['image']             ?: null,
                $data['sales_account_id']    ?: null,
                $data['purchase_account_id'] ?: null,
                $data['stock_account_id']    ?: null,
                (int)($data['is_active']   ?? 1),
            ]
        );
    }

    // ---------------------------------------------------------------
    // UPDATE
    // ---------------------------------------------------------------
    public static function update(int $id, array $data, int $companyId): void
    {
        Database::execute(
            'UPDATE items SET
             category_id=?, name=?, description=?, item_type=?,
             hsn_id=?, tax_cat_id=?, unit_id=?, purchase_unit_id=?,
             sales_price=?, purchase_price=?, mrp=?,
             min_stock=?, reorder_qty=?,
             valuation_method=?, is_batch_tracked=?, is_serial_tracked=?,
             barcode=?,
             sales_account_id=?, purchase_account_id=?, stock_account_id=?,
             is_active=?
             WHERE id=? AND company_id=?',
            [
                $data['category_id']       ?: null,
                trim($data['name']),
                $data['description']       ?? null,
                $data['item_type']         ?? 'goods',
                $data['hsn_id']            ?: null,
                $data['tax_cat_id']        ?: null,
                $data['unit_id']           ?: null,
                $data['purchase_unit_id']  ?: null,
                (float)($data['sales_price']    ?? 0),
                (float)($data['purchase_price'] ?? 0),
                (float)($data['mrp']            ?? 0),
                (float)($data['min_stock']      ?? 0),
                (float)($data['reorder_qty']    ?? 0),
                $data['valuation_method']  ?? 'average',
                (int)($data['is_batch_tracked']  ?? 0),
                (int)($data['is_serial_tracked'] ?? 0),
                $data['barcode']           ?: null,
                $data['sales_account_id']    ?: null,
                $data['purchase_account_id'] ?: null,
                $data['stock_account_id']    ?: null,
                (int)($data['is_active']   ?? 1),
                $id,
                $companyId,
            ]
        );
    }

    // ---------------------------------------------------------------
    // CATEGORIES
    // ---------------------------------------------------------------
    public static function getCategories(int $companyId): array
    {
        return Database::fetchAll(
            'SELECT ic.*, COUNT(i.id) AS item_count
             FROM item_categories ic
             LEFT JOIN items i ON i.category_id = ic.id AND i.company_id = ic.company_id
             WHERE ic.company_id = ?
             GROUP BY ic.id ORDER BY ic.name',
            [$companyId]
        );
    }

    public static function createCategory(string $name, int $companyId, ?int $parentId = null): int
    {
        return Database::execute(
            'INSERT INTO item_categories (company_id, parent_id, name) VALUES (?,?,?)',
            [$companyId, $parentId, trim($name)]
        );
    }

    // ---------------------------------------------------------------
    // STOCK PER WAREHOUSE for an item
    // ---------------------------------------------------------------
    public static function getStockByWarehouse(int $itemId, int $companyId): array
    {
        return Database::fetchAll(
            'SELECT sb.*,
                    w.name  AS warehouse_name,
                    w.code  AS warehouse_code,
                    ib.batch_number,
                    ib.expiry_date,
                    ib.lot_number
             FROM stock_balance sb
             JOIN warehouses w ON w.id = sb.warehouse_id
             LEFT JOIN item_batches ib ON ib.id = sb.batch_id
             WHERE sb.item_id = ? AND sb.company_id = ?
             ORDER BY w.name, ib.batch_number',
            [$itemId, $companyId]
        );
    }

    // ---------------------------------------------------------------
    // LOG BARCODE SCAN
    // ---------------------------------------------------------------
    public static function logBarcodeScan(
        string $barcode,
        int    $companyId,
        string $action     = 'lookup',
        ?int   $itemId     = null,
        ?int   $warehouseId= null,
        float  $qty        = 1.0
    ): void {
        Database::execute(
            'INSERT INTO barcode_scans
             (company_id, barcode, item_id, action, warehouse_id, qty, scan_by)
             VALUES (?,?,?,?,?,?,?)',
            [$companyId, $barcode, $itemId, $action, $warehouseId, $qty, Auth::id()]
        );
    }

    // ---------------------------------------------------------------
    // QUICK STATS for dashboard
    // ---------------------------------------------------------------
    public static function getDashboardStats(int $companyId): array
    {
        $totalItems = Database::fetchOne(
            'SELECT COUNT(*) AS cnt FROM items WHERE company_id=? AND is_active=1',
            [$companyId]
        )['cnt'] ?? 0;

        $totalStockValue = Database::fetchOne(
            'SELECT COALESCE(SUM(value),0) AS val
             FROM stock_balance WHERE company_id=?',
            [$companyId]
        )['val'] ?? 0;

        $lowStock = Database::fetchOne(
            "SELECT COUNT(DISTINCT i.id) AS cnt
             FROM items i
             WHERE i.company_id=? AND i.is_active=1 AND i.min_stock > 0
               AND COALESCE((
                   SELECT SUM(sb.qty) FROM stock_balance sb
                   WHERE sb.item_id=i.id AND sb.company_id=i.company_id
               ),0) < i.min_stock",
            [$companyId]
        )['cnt'] ?? 0;

        $expiringBatches = Database::fetchOne(
            "SELECT COUNT(*) AS cnt FROM item_batches
             WHERE company_id=? AND is_active=1
               AND expiry_date IS NOT NULL
               AND expiry_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)",
            [$companyId]
        )['cnt'] ?? 0;

        return compact('totalItems', 'totalStockValue', 'lowStock', 'expiringBatches');
    }
}
