<?php
/**
 * Manufacturing — model for BOM, Work Orders and Job Costing.
 * Uses existing tables: bom_headers, bom_items, work_orders,
 * items, stock_ledger, stock_balance, journal_entries, journal_lines.
 * New tables: wo_material_issues, wo_cost_entries, wo_production_entries.
 */
class Manufacturing
{
    // ════════════════════════════════════════════════════════════════════════
    //  HELPERS
    // ════════════════════════════════════════════════════════════════════════

    public static function getItems(int $companyId): array
    {
        return Database::fetchAll(
            'SELECT i.id, i.code, i.name, i.item_type,
                    i.purchase_price, i.sales_price,
                    u.symbol AS unit_symbol, u.id AS unit_id,
                    COALESCE(SUM(sb.qty), 0) AS stock_qty
             FROM items i
             LEFT JOIN units         u  ON u.id  = i.unit_id
             LEFT JOIN stock_balance sb ON sb.item_id = i.id
                                       AND sb.company_id = i.company_id
             WHERE i.company_id = ? AND i.is_active = 1
             GROUP BY i.id, i.code, i.name, i.item_type,
                      i.purchase_price, i.sales_price,
                      u.symbol, u.id
             ORDER BY i.name',
            [$companyId]
        );
    }

    public static function getUnits(int $companyId): array
    {
        return Database::fetchAll(
            'SELECT * FROM units WHERE company_id = ? ORDER BY name',
            [$companyId]
        );
    }

    public static function getWarehouses(int $companyId): array
    {
        return Database::fetchAll(
            'SELECT * FROM warehouses WHERE company_id = ? AND is_active = 1 ORDER BY name',
            [$companyId]
        );
    }

    public static function getCostCentres(int $companyId): array
    {
        return Database::fetchAll(
            'SELECT * FROM cost_centres WHERE company_id = ? AND is_active = 1 ORDER BY name',
            [$companyId]
        );
    }

    private static function getAccounts(int $companyId): array
    {
        return Database::fetchAll(
            'SELECT id, code, name FROM chart_of_accounts
             WHERE company_id = ? AND is_group = 0 AND is_active = 1
             ORDER BY sort_order, code',
            [$companyId]
        );
    }

    // ════════════════════════════════════════════════════════════════════════
    //  BOM — BILL OF MATERIALS
    // ════════════════════════════════════════════════════════════════════════

    public static function getBOMs(int $companyId, string $search = ''): array
    {
        $sql  = 'SELECT bh.*,
                        i.code AS item_code, i.name AS item_name,
                        u.symbol AS unit_symbol,
                        COUNT(bi.id) AS component_count,
                        ROUND(
                            COALESCE(
                                SUM(bi.qty * (1 + bi.waste_pct/100) * COALESCE(itm.purchase_price,0)),
                                0
                            ) / GREATEST(bh.qty_produced, 0.0001),
                        4) AS unit_cost
                 FROM bom_headers bh
                 JOIN items       i   ON i.id  = bh.finished_item_id
                 LEFT JOIN units  u   ON u.id  = bh.unit_id
                 LEFT JOIN bom_items bi  ON bi.bom_id = bh.id
                 LEFT JOIN items    itm ON itm.id = bi.item_id
                 WHERE bh.company_id = ?';
        $params = [$companyId];
        if ($search) {
            $sql   .= ' AND (i.name LIKE ? OR i.code LIKE ? OR bh.bom_code LIKE ?)';
            $s      = '%' . $search . '%';
            $params = array_merge($params, [$s, $s, $s]);
        }
        $sql .= ' GROUP BY bh.id ORDER BY bh.is_active DESC, i.name';
        return Database::fetchAll($sql, $params);
    }

    public static function findBOM(int $id, int $companyId): ?array
    {
        $bom = Database::fetchOne(
            'SELECT bh.*,
                    i.code AS item_code, i.name AS item_name, i.item_type,
                    u.symbol AS unit_symbol
             FROM bom_headers bh
             JOIN items      i  ON i.id  = bh.finished_item_id
             LEFT JOIN units u  ON u.id  = bh.unit_id
             WHERE bh.id = ? AND bh.company_id = ?',
            [$id, $companyId]
        );
        if (!$bom) return null;

        $bom['components'] = Database::fetchAll(
            'SELECT bi.*,
                    i.code AS item_code, i.name AS item_name,
                    i.purchase_price,
                    u.symbol AS unit_symbol,
                    COALESCE(SUM(sb.qty), 0) AS stock_qty
             FROM bom_items bi
             JOIN items       i  ON i.id  = bi.item_id
             LEFT JOIN units  u  ON u.id  = bi.unit_id
             LEFT JOIN stock_balance sb ON sb.item_id = i.id
                AND sb.company_id = (SELECT company_id FROM bom_headers WHERE id = bi.bom_id)
             WHERE bi.bom_id = ?
             GROUP BY bi.id, bi.bom_id, bi.item_id, bi.unit_id, bi.qty,
                      bi.waste_pct, bi.is_optional, bi.notes, bi.sequence,
                      i.code, i.name, i.purchase_price, u.symbol
             ORDER BY bi.sequence, bi.id',
            [$id]
        );
        return $bom;
    }

    public static function saveBOM(array $data, array $components, int $companyId): int
    {
        $id = (int)($data['id'] ?? 0);

        // Validate no duplicate BOM for same item+version unless editing
        $dup = Database::fetchOne(
            'SELECT id FROM bom_headers
             WHERE company_id=? AND finished_item_id=? AND version=? AND id!=?',
            [$companyId, (int)$data['finished_item_id'], trim($data['version'] ?? '1.0'), $id]
        );
        if ($dup) throw new Exception('A BOM with this item and version already exists.');

        if (empty($components)) throw new Exception('BOM must have at least one component.');

        Database::beginTransaction();
        try {
            if ($id) {
                Database::execute(
                    'UPDATE bom_headers SET
                     finished_item_id=?, bom_code=?, qty_produced=?, unit_id=?,
                     bom_type=?, version=?, is_active=?, notes=?
                     WHERE id=? AND company_id=?',
                    [
                        (int)$data['finished_item_id'],
                        trim($data['bom_code'] ?? ''),
                        (float)($data['qty_produced'] ?? 1),
                        (int)($data['unit_id']   ?? 0) ?: null,
                        $data['bom_type'] ?? 'standard',
                        trim($data['version'] ?? '1.0'),
                        (int)($data['is_active'] ?? 1),
                        $data['notes'] ?? null,
                        $id, $companyId,
                    ]
                );
                Database::execute('DELETE FROM bom_items WHERE bom_id = ?', [$id]);
            } else {
                $id = Database::execute(
                    'INSERT INTO bom_headers
                     (company_id, finished_item_id, bom_code, qty_produced, unit_id,
                      bom_type, version, is_active, notes)
                     VALUES (?,?,?,?,?,?,?,?,?)',
                    [
                        $companyId,
                        (int)$data['finished_item_id'],
                        trim($data['bom_code'] ?? ''),
                        (float)($data['qty_produced'] ?? 1),
                        (int)($data['unit_id'] ?? 0) ?: null,
                        $data['bom_type'] ?? 'standard',
                        trim($data['version'] ?? '1.0'),
                        (int)($data['is_active'] ?? 1),
                        $data['notes'] ?? null,
                    ]
                );
            }

            foreach ($components as $i => $c) {
                if (empty($c['item_id']) || (float)($c['qty'] ?? 0) <= 0) continue;
                Database::execute(
                    'INSERT INTO bom_items
                     (bom_id, item_id, qty, unit_id, waste_pct, is_optional, sequence, notes)
                     VALUES (?,?,?,?,?,?,?,?)',
                    [
                        $id,
                        (int)$c['item_id'],
                        (float)$c['qty'],
                        (int)($c['unit_id'] ?? 0) ?: null,
                        (float)($c['waste_pct'] ?? 0),
                        (int)($c['is_optional'] ?? 0),
                        $i + 1,
                        $c['notes'] ?? null,
                    ]
                );
            }

            Database::commit();
            return $id;
        } catch (Throwable $e) {
            Database::rollBack();
            throw $e;
        }
    }

    public static function deleteBOM(int $id, int $companyId): array
    {
        $used = Database::fetchOne(
            'SELECT COUNT(*) AS cnt FROM work_orders WHERE bom_id = ?', [$id]
        );
        if ($used['cnt'] > 0)
            return ['ok' => false, 'msg' => 'BOM is linked to Work Orders — cannot delete.'];

        Database::execute('DELETE FROM bom_items    WHERE bom_id = ?', [$id]);
        Database::execute('DELETE FROM bom_headers  WHERE id = ? AND company_id = ?', [$id, $companyId]);
        return ['ok' => true, 'msg' => 'BOM deleted.'];
    }

    /**
     * Check if enough stock exists to produce qty units from a BOM.
     * Returns array of component feasibility.
     */
    public static function checkFeasibility(int $bomId, float $qtyToMake, int $companyId): array
    {
        $bom = self::findBOM($bomId, $companyId);
        if (!$bom) return [];

        $ratio    = $qtyToMake / max((float)$bom['qty_produced'], 0.0001);
        $result   = [];
        $canMake  = true;

        foreach ($bom['components'] as $c) {
            $required = round($c['qty'] * $ratio * (1 + (float)$c['waste_pct'] / 100), 4);
            $stock    = (float)$c['stock_qty'];
            $ok       = $stock >= $required;
            if (!$ok && !$c['is_optional']) $canMake = false;
            $result[] = [
                'item_id'    => $c['item_id'],
                'item_name'  => $c['item_name'],
                'item_code'  => $c['item_code'],
                'required'   => $required,
                'available'  => $stock,
                'shortfall'  => max(0, $required - $stock),
                'sufficient' => $ok,
                'is_optional'=> (bool)$c['is_optional'],
                'unit_symbol'=> $c['unit_symbol'],
            ];
        }

        return ['components' => $result, 'can_make' => $canMake];
    }

    // ════════════════════════════════════════════════════════════════════════
    //  WORK ORDERS
    // ════════════════════════════════════════════════════════════════════════

    public static function getWorkOrders(int $companyId, array $filters = []): array
    {
        $where  = ['wo.company_id = ?'];
        $params = [$companyId];

        if (!empty($filters['status'])) {
            $where[]  = 'wo.status = ?';
            $params[] = $filters['status'];
        }
        if (!empty($filters['from_date'])) {
            $where[]  = 'wo.planned_date >= ?';
            $params[] = $filters['from_date'];
        }
        if (!empty($filters['to_date'])) {
            $where[]  = 'wo.planned_date <= ?';
            $params[] = $filters['to_date'];
        }
        if (!empty($filters['search'])) {
            $s        = '%' . $filters['search'] . '%';
            $where[]  = '(wo.wo_number LIKE ? OR i.name LIKE ?)';
            $params   = array_merge($params, [$s, $s]);
        }

        $w = implode(' AND ', $where);
        return Database::fetchAll(
            "SELECT wo.*,
                    bh.qty_produced   AS bom_qty,
                    i.code            AS item_code,
                    i.name            AS item_name,
                    u.symbol          AS unit_symbol,
                    w.name            AS warehouse_name,
                    COALESCE(jcs.total_cost,     0) AS total_cost,
                    COALESCE(jcs.material_cost,  0) AS material_cost,
                    COALESCE(jcs.overhead_cost,  0) AS overhead_cost,
                    COALESCE(jcs.cost_per_unit,  0) AS cost_per_unit
             FROM work_orders    wo
             JOIN bom_headers    bh ON bh.id  = wo.bom_id
             JOIN items          i  ON i.id   = bh.finished_item_id
             LEFT JOIN units     u  ON u.id   = bh.unit_id
             LEFT JOIN warehouses w ON w.id   = wo.warehouse_id
             LEFT JOIN (
                 SELECT wo2.id AS wo_id, wo2.company_id,
                        COALESCE(SUM(bi.qty * (1 + bi.waste_pct/100) * itm.purchase_price
                                     * (wo2.qty_planned / GREATEST(bh2.qty_produced,1))),0) AS material_cost,
                        0.0000 AS overhead_cost,
                        COALESCE(SUM(bi.qty * (1 + bi.waste_pct/100) * itm.purchase_price
                                     * (wo2.qty_planned / GREATEST(bh2.qty_produced,1))),0) AS total_cost,
                        ROUND(COALESCE(SUM(bi.qty * (1 + bi.waste_pct/100) * itm.purchase_price
                                     * (wo2.qty_planned / GREATEST(bh2.qty_produced,1))),0)
                              / GREATEST(wo2.qty_planned,1), 4) AS cost_per_unit
                 FROM work_orders wo2
                 JOIN bom_headers bh2 ON bh2.id = wo2.bom_id
                 LEFT JOIN bom_items bi  ON bi.bom_id  = bh2.id
                 LEFT JOIN items    itm ON itm.id = bi.item_id
                 GROUP BY wo2.id, wo2.company_id, wo2.qty_planned, bh2.qty_produced
             ) jcs ON jcs.wo_id = wo.id
             WHERE $w
             ORDER BY wo.planned_date DESC, wo.id DESC",
            $params
        );
    }

    public static function findWO(int $id, int $companyId): ?array
    {
        $wo = Database::fetchOne(
            'SELECT wo.*,
                    bh.id             AS bom_id,
                    bh.qty_produced   AS bom_qty_produced,
                    bh.version        AS bom_version,
                    i.code AS item_code, i.name AS item_name,
                    i.stock_account_id, i.purchase_account_id,
                    u.symbol          AS unit_symbol,
                    w.name            AS warehouse_name,
                    comp.name         AS company_name
             FROM work_orders    wo
             JOIN bom_headers    bh ON bh.id = wo.bom_id
             JOIN items          i  ON i.id  = bh.finished_item_id
             LEFT JOIN units     u  ON u.id  = bh.unit_id
             LEFT JOIN warehouses w ON w.id  = wo.warehouse_id
             LEFT JOIN companies comp ON comp.id = wo.company_id
             WHERE wo.id = ? AND wo.company_id = ?',
            [$id, $companyId]
        );
        if (!$wo) return null;

        $wo['bom']              = self::findBOM($wo['bom_id'], $companyId);
        $wo['material_issues']  = self::getWOMaterials($id);
        $wo['cost_entries']     = self::getWOCosts($id);
        $wo['production_log']   = self::getWOProduction($id);

        // Cost summary
        $wo['material_cost']    = array_sum(array_column($wo['material_issues'], 'value'));
        $wo['overhead_cost']    = array_sum(array_column($wo['cost_entries'],    'amount'));
        $wo['total_cost']       = $wo['material_cost'] + $wo['overhead_cost'];
        $wo['cost_per_unit']    = $wo['qty_produced'] > 0
            ? round($wo['total_cost'] / $wo['qty_produced'], 4)
            : 0;

        return $wo;
    }

    public static function createWO(array $data, int $companyId): int
    {
        $bom = self::findBOM((int)$data['bom_id'], $companyId);
        if (!$bom) throw new Exception('BOM not found.');

        $woNo = Company::nextVoucherNo('WO', $companyId, Auth::branchId());

        return Database::execute(
            'INSERT INTO work_orders
             (company_id, branch_id, bom_id, wo_number, planned_date, completion_date,
              qty_planned, warehouse_id, status, notes)
             VALUES (?,?,?,?,?,?,?,?,?,?)',
            [
                $companyId,
                Auth::branchId(),
                (int)$data['bom_id'],
                $woNo,
                $data['planned_date'],
                $data['completion_date'] ?: null,
                (float)$data['qty_planned'],
                (int)($data['warehouse_id'] ?? 0) ?: null,
                'draft',
                $data['notes'] ?? null,
            ]
        );
    }

    public static function updateWOStatus(int $id, string $status, int $companyId): void
    {
        $allowed = ['draft', 'released', 'in_progress', 'completed', 'cancelled'];
        if (!in_array($status, $allowed)) throw new Exception('Invalid status.');

        $wo = Database::fetchOne(
            'SELECT * FROM work_orders WHERE id=? AND company_id=?', [$id, $companyId]
        );
        if (!$wo) throw new Exception('Work order not found.');

        // Guard: cannot go back to draft from completed/cancelled
        if (in_array($wo['status'], ['completed','cancelled']) && $status !== $wo['status']) {
            throw new Exception("Cannot change status of a {$wo['status']} work order.");
        }

        $extra = '';
        if ($status === 'completed') $extra = ', completion_date = CURDATE()';

        Database::execute(
            "UPDATE work_orders SET status=? $extra WHERE id=? AND company_id=?",
            [$status, $id, $companyId]
        );
    }

    // ── Material Issues ──────────────────────────────────────────────────────

    public static function getWOMaterials(int $woId): array
    {
        return Database::fetchAll(
            'SELECT mi.*,
                    i.code AS item_code, i.name AS item_name,
                    u.symbol AS unit_symbol
             FROM wo_material_issues mi
             JOIN items      i  ON i.id = mi.item_id
             LEFT JOIN units u  ON u.id = (SELECT unit_id FROM items WHERE id = mi.item_id)
             WHERE mi.wo_id = ?
             ORDER BY mi.issue_date, mi.id',
            [$woId]
        );
    }

    public static function issueMaterial(int $woId, array $data, int $companyId): int
    {
        $wo = Database::fetchOne(
            'SELECT * FROM work_orders WHERE id=? AND company_id=?', [$woId, $companyId]
        );
        if (!$wo) throw new Exception('Work order not found.');
        if (!in_array($wo['status'], ['released','in_progress']))
            throw new Exception('Material can only be issued to Released or In Progress work orders.');

        $item = Database::fetchOne(
            'SELECT i.*, COALESCE(SUM(sb.qty),0) AS stock_qty
             FROM items i
             LEFT JOIN stock_balance sb ON sb.item_id=i.id AND sb.company_id=i.company_id
             WHERE i.id=? AND i.company_id=?
             GROUP BY i.id',
            [(int)$data['item_id'], $companyId]
        );
        if (!$item) throw new Exception('Item not found.');

        $qty   = (float)$data['issued_qty'];
        $rate  = (float)($data['rate'] ?? $item['purchase_price'] ?? 0);
        $value = round($qty * $rate, 4);

        if ($item['stock_qty'] < $qty)
            throw new Exception("Insufficient stock. Available: {$item['stock_qty']} {$item['unit_symbol']}");

        Database::beginTransaction();
        try {
            // Record issue
            $issueId = Database::execute(
                'INSERT INTO wo_material_issues
                 (wo_id, company_id, issue_date, item_id, bom_item_id, warehouse_id,
                  planned_qty, issued_qty, rate, value, notes, created_by)
                 VALUES (?,?,?,?,?,?,?,?,?,?,?,?)',
                [
                    $woId, $companyId,
                    $data['issue_date'] ?? date('Y-m-d'),
                    (int)$data['item_id'],
                    (int)($data['bom_item_id'] ?? 0) ?: null,
                    (int)($data['warehouse_id'] ?? 0) ?: null,
                    (float)($data['planned_qty'] ?? 0),
                    $qty,
                    $rate,
                    $value,
                    $data['notes'] ?? null,
                    Auth::id(),
                ]
            );

            // Deduct stock
            Database::execute(
                'INSERT INTO stock_ledger
                 (company_id,item_id,warehouse_id,transaction_type,
                  transaction_date,ref_type,ref_id,in_qty,out_qty,rate,value)
                 VALUES (?,?,?,?,?,?,?,0,?,?,?)',
                [
                    $companyId, (int)$data['item_id'],
                    (int)($data['warehouse_id'] ?? 0) ?: null,
                    'consume', $data['issue_date'] ?? date('Y-m-d'),
                    'WO', $woId, $qty, $rate, $value,
                ]
            );

            // Update stock_balance (deduct consumed material)
            Database::execute(
                'INSERT INTO stock_balance (company_id,item_id,warehouse_id,qty,value)
                 VALUES (?,?,?,?,?)
                 ON DUPLICATE KEY UPDATE
                   qty  = qty   - VALUES(qty),
                   value= value - VALUES(value)',
                [
                    $companyId, (int)$data['item_id'],
                    (int)($data['warehouse_id'] ?? 0) ?: null,
                    $qty, $value,
                ]
            );

            // Auto-release WO if still draft
            if ($wo['status'] === 'released') {
                Database::execute(
                    "UPDATE work_orders SET status='in_progress' WHERE id=?", [$woId]
                );
            }

            Database::commit();
            return $issueId;
        } catch (Throwable $e) {
            Database::rollBack();
            throw $e;
        }
    }

    // ── Labour / Overhead Cost Entries ────────────────────────────────────────

    public static function getWOCosts(int $woId): array
    {
        return Database::fetchAll(
            'SELECT ce.*,
                    acc.name AS account_name,
                    cc.name  AS cost_centre_name
             FROM wo_cost_entries ce
             LEFT JOIN chart_of_accounts acc ON acc.id = ce.account_id
             LEFT JOIN cost_centres      cc  ON cc.id  = ce.cost_centre_id
             WHERE ce.wo_id = ?
             ORDER BY ce.entry_date, ce.id',
            [$woId]
        );
    }

    public static function addCostEntry(int $woId, array $data, int $companyId): int
    {
        $wo = Database::fetchOne(
            'SELECT status FROM work_orders WHERE id=? AND company_id=?', [$woId, $companyId]
        );
        if (!$wo) throw new Exception('Work order not found.');
        if (in_array($wo['status'], ['cancelled','completed']))
            throw new Exception('Cannot add costs to a completed or cancelled work order.');

        $hours  = (float)($data['hours'] ?? 0);
        $rate   = (float)($data['rate_per_hour'] ?? 0);
        $amount = $hours > 0 && $rate > 0
            ? round($hours * $rate, 4)
            : (float)($data['amount'] ?? 0);

        return Database::execute(
            'INSERT INTO wo_cost_entries
             (wo_id,company_id,entry_date,cost_type,description,
              hours,rate_per_hour,amount,account_id,cost_centre_id,created_by)
             VALUES (?,?,?,?,?,?,?,?,?,?,?)',
            [
                $woId, $companyId,
                $data['entry_date'] ?? date('Y-m-d'),
                $data['cost_type'] ?? 'labour',
                $data['description'],
                $hours, $rate, $amount,
                (int)($data['account_id']     ?? 0) ?: null,
                (int)($data['cost_centre_id'] ?? 0) ?: null,
                Auth::id(),
            ]
        );
    }

    // ── Production / Completion ───────────────────────────────────────────────

    public static function getWOProduction(int $woId): array
    {
        return Database::fetchAll(
            'SELECT pe.*, w.name AS warehouse_name
             FROM wo_production_entries pe
             LEFT JOIN warehouses w ON w.id = pe.warehouse_id
             WHERE pe.wo_id = ?
             ORDER BY pe.production_date, pe.id',
            [$woId]
        );
    }

    /**
     * Record production output: adds finished goods to stock,
     * posts journal entry (Dr Finished Goods / Cr WIP / Work In Progress).
     */
    public static function recordProduction(int $woId, array $data, int $companyId): int
    {
        $wo = self::findWO($woId, $companyId);
        if (!$wo) throw new Exception('Work order not found.');
        if (!in_array($wo['status'], ['released','in_progress']))
            throw new Exception('Work order must be Released or In Progress to record production.');

        $qtyProduced = (float)$data['qty_produced'];
        $qtyRejected = (float)($data['qty_rejected'] ?? 0);
        if ($qtyProduced <= 0) throw new Exception('Produced quantity must be > 0.');

        // Cost per unit based on current total cost
        $totalCost  = $wo['total_cost'];
        $totalPlanned = max((float)$wo['qty_planned'], 0.0001);
        $costPerUnit  = $totalCost > 0
            ? round($totalCost / $totalPlanned, 4)
            : round($wo['bom']['components'][0]['purchase_price'] ?? 0, 4);

        $stockValue = round($qtyProduced * $costPerUnit, 4);

        Database::beginTransaction();
        try {
            $prodId = Database::execute(
                'INSERT INTO wo_production_entries
                 (wo_id,company_id,production_date,qty_produced,qty_rejected,
                  warehouse_id,notes,created_by)
                 VALUES (?,?,?,?,?,?,?,?)',
                [
                    $woId, $companyId,
                    $data['production_date'] ?? date('Y-m-d'),
                    $qtyProduced, $qtyRejected,
                    (int)($data['warehouse_id'] ?? 0) ?: null,
                    $data['notes'] ?? null,
                    Auth::id(),
                ]
            );

            // Add to stock
            $whId = (int)($data['warehouse_id'] ?? 0) ?: null;
            Database::execute(
                'INSERT INTO stock_ledger
                 (company_id,item_id,warehouse_id,transaction_type,
                  transaction_date,ref_type,ref_id,in_qty,out_qty,rate,value)
                 VALUES (?,?,?,?,?,?,?,?,0,?,?)',
                [
                    $companyId,
                    $wo['bom']['finished_item_id'],
                    $whId, 'manufacture',
                    $data['production_date'] ?? date('Y-m-d'),
                    'WO', $woId,
                    $qtyProduced, $costPerUnit, $stockValue,
                ]
            );

            Database::execute(
                'INSERT INTO stock_balance
                 (company_id,item_id,warehouse_id,qty,value)
                 VALUES (?,?,?,?,?)
                 ON DUPLICATE KEY UPDATE
                   qty  = qty   + VALUES(qty),
                   value= value + VALUES(value)',
                [
                    $companyId,
                    $wo['bom']['finished_item_id'],
                    $whId, $qtyProduced, $stockValue,
                ]
            );

            // Update WO qty_produced
            $newQty = (float)$wo['qty_produced'] + $qtyProduced;
            Database::execute(
                'UPDATE work_orders SET qty_produced=?,status=?
                 WHERE id=? AND company_id=?',
                [
                    $newQty,
                    $newQty >= (float)$wo['qty_planned'] ? 'completed' : 'in_progress',
                    $woId, $companyId,
                ]
            );

            // Post journal entry if accounts are mapped
            $finishedAccId = $wo['stock_account_id'];
            $wipAccId      = null;
            // Try to find a WIP account
            $wipAcc = Database::fetchOne(
                "SELECT id FROM chart_of_accounts
                 WHERE company_id=? AND is_group=0 AND is_active=1
                   AND (name LIKE '%WIP%' OR name LIKE '%Work in Progress%')
                 LIMIT 1",
                [$companyId]
            );
            if ($wipAcc) $wipAccId = $wipAcc['id'];

            if ($finishedAccId && $wipAccId && $stockValue > 0) {
                $fy = Company::getActiveFiscalYear($companyId);
                if ($fy) {
                    $vno  = Company::nextVoucherNo('JV', $companyId, Auth::branchId());
                    $jeId = Database::execute(
                        'INSERT INTO journal_entries
                         (company_id,branch_id,fiscal_year_id,voucher_no,voucher_type,
                          entry_date,reference,narration,total_debit,total_credit,
                          status,created_by)
                         VALUES (?,?,?,?,?,?,?,?,?,?,?,?)',
                        [
                            $companyId, Auth::branchId(), $fy['id'], $vno, 'JV',
                            $data['production_date'] ?? date('Y-m-d'),
                            $wo['wo_number'],
                            'Production Entry - ' . $wo['wo_number'],
                            $stockValue, $stockValue, 'posted', Auth::id(),
                        ]
                    );
                    Database::execute(
                        'INSERT INTO journal_lines
                         (journal_entry_id,account_id,dr_amount,cr_amount,narration,line_order)
                         VALUES (?,?,?,0,?,1),(?,?,0,?,?,2)',
                        [
                            $jeId, $finishedAccId, $stockValue,
                            'Finished Goods - '.$wo['item_name'],
                            $jeId, $wipAccId, $stockValue,
                            'WIP cleared - '.$wo['wo_number'],
                        ]
                    );
                    Database::execute(
                        'UPDATE wo_production_entries SET journal_entry_id=? WHERE id=?',
                        [$jeId, $prodId]
                    );
                }
            }

            Database::commit();
            return $prodId;
        } catch (Throwable $e) {
            Database::rollBack();
            throw $e;
        }
    }

    // ════════════════════════════════════════════════════════════════════════
    //  JOB COSTING REPORT
    // ════════════════════════════════════════════════════════════════════════

    public static function getJobCostReport(int $companyId, array $filters = []): array
    {
        $where  = ['wo.company_id = ?', "wo.status NOT IN ('draft','cancelled')"];
        $params = [$companyId];

        if (!empty($filters['from_date'])) { $where[] = 'wo.planned_date >= ?'; $params[] = $filters['from_date']; }
        if (!empty($filters['to_date']))   { $where[] = 'wo.planned_date <= ?'; $params[] = $filters['to_date']; }
        if (!empty($filters['status']))    { $where[] = 'wo.status = ?';        $params[] = $filters['status']; }

        $w = implode(' AND ', $where);
        return Database::fetchAll(
            "SELECT jcs.*,
                    wo.planned_date, wo.completion_date, wo.qty_planned,
                    wo.status, wo.warehouse_id
             FROM (
                 SELECT wo2.id AS wo_id, wo2.company_id, wo2.wo_number,
                        bh2.finished_item_id,
                        fi.code AS finished_item_code, fi.name AS finished_item_name,
                        COALESCE(SUM(bi.qty * (1 + bi.waste_pct/100) * itm.purchase_price
                                     * (wo2.qty_planned / GREATEST(bh2.qty_produced,1))),0) AS material_cost,
                        0.0000 AS overhead_cost,
                        COALESCE(SUM(bi.qty * (1 + bi.waste_pct/100) * itm.purchase_price
                                     * (wo2.qty_planned / GREATEST(bh2.qty_produced,1))),0) AS total_cost,
                        ROUND(COALESCE(SUM(bi.qty * (1 + bi.waste_pct/100) * itm.purchase_price
                                     * (wo2.qty_planned / GREATEST(bh2.qty_produced,1))),0)
                              / GREATEST(wo2.qty_planned,1), 4) AS unit_cost,
                        ROUND(COALESCE(SUM(bi.qty * (1 + bi.waste_pct/100) * itm.purchase_price
                                     * (wo2.qty_planned / GREATEST(bh2.qty_produced,1))),0)
                              / GREATEST(wo2.qty_planned,1), 4) AS cost_per_unit
                 FROM work_orders wo2
                 JOIN bom_headers bh2 ON bh2.id = wo2.bom_id
                 JOIN items fi         ON fi.id  = bh2.finished_item_id
                 LEFT JOIN bom_items bi  ON bi.bom_id  = bh2.id
                 LEFT JOIN items    itm ON itm.id = bi.item_id
                 GROUP BY wo2.id, wo2.company_id, wo2.wo_number,
                          bh2.finished_item_id, fi.code, fi.name,
                          wo2.qty_planned, bh2.qty_produced
             ) jcs
             JOIN work_orders wo ON wo.id = jcs.wo_id
             WHERE $w
             ORDER BY wo.planned_date DESC",
            $params
        );
    }
}
