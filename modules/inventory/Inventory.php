<?php
/**
 * Inventory.php — Phase 8 Inventory Engine
 * Handles: stock_ledger writes, stock_balance updates, transfers, adjustments
 */
class Inventory
{
    // ---------------------------------------------------------------
    // POST A STOCK MOVEMENT
    // Single entry-point for all stock changes — keeps balance_qty accurate
    // ---------------------------------------------------------------
    public static function postMovement(array $mv): int
    {
        /*
         * $mv keys:
         *   company_id, item_id, warehouse_id, batch_id (optional),
         *   transaction_type, transaction_date,
         *   ref_type (e.g. 'SI','PO','ST'), ref_id,
         *   in_qty, out_qty, rate
         */
        $companyId   = (int) $mv['company_id'];
        $itemId      = (int) $mv['item_id'];
        $warehouseId = (int) ($mv['warehouse_id'] ?? 0);
        $batchId     = $mv['batch_id'] ? (int)$mv['batch_id'] : null;
        $inQty       = (float)($mv['in_qty']  ?? 0);
        $outQty      = (float)($mv['out_qty'] ?? 0);
        $rate        = (float)($mv['rate']    ?? 0);
        $value       = ($inQty - $outQty) * $rate;

        // Get current balance
        $current = self::getBalance($companyId, $itemId, $warehouseId, $batchId);
        $balQty  = (float)($current['qty']   ?? 0) + $inQty - $outQty;
        $balVal  = (float)($current['value'] ?? 0) + $value;

        // Insert ledger row
        $ledgerId = Database::execute(
            'INSERT INTO stock_ledger
             (company_id, item_id, warehouse_id, batch_id,
              transaction_type, transaction_date,
              ref_type, ref_id,
              in_qty, out_qty, rate, value,
              balance_qty, balance_value)
             VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
            [
                $companyId,
                $itemId,
                $warehouseId ?: null,
                $batchId,
                $mv['transaction_type'],
                $mv['transaction_date'],
                $mv['ref_type'] ?? null,
                $mv['ref_id']   ?? null,
                $inQty,
                $outQty,
                $rate,
                $value,
                $balQty,
                $balVal,
            ]
        );

        // Update stock_balance (upsert)
        self::updateBalance($companyId, $itemId, $warehouseId, $batchId, $inQty - $outQty, $value);

        return $ledgerId;
    }

    // ---------------------------------------------------------------
    // GET BALANCE (single item+wh+batch)
    // ---------------------------------------------------------------
    public static function getBalance(
        int  $companyId,
        int  $itemId,
        int  $warehouseId,
        ?int $batchId = null
    ): array {
        $row = Database::fetchOne(
            'SELECT * FROM stock_balance
             WHERE company_id=? AND item_id=? AND warehouse_id=?
               AND (batch_id=? OR (batch_id IS NULL AND ? IS NULL))',
            [$companyId, $itemId, $warehouseId, $batchId, $batchId]
        );
        return $row ?: ['qty' => 0, 'value' => 0, 'avg_cost' => 0];
    }

    // ---------------------------------------------------------------
    // UPDATE BALANCE (upsert)
    // ---------------------------------------------------------------
    private static function updateBalance(
        int   $companyId,
        int   $itemId,
        int   $warehouseId,
        ?int  $batchId,
        float $deltaQty,
        float $deltaValue
    ): void {
        $existing = self::getBalance($companyId, $itemId, $warehouseId, $batchId);

        $newQty   = (float)($existing['qty']   ?? 0) + $deltaQty;
        $newValue = (float)($existing['value'] ?? 0) + $deltaValue;
        $avgCost  = $newQty > 0 ? ($newValue / $newQty) : 0;

        if (isset($existing['id'])) {
            Database::execute(
                'UPDATE stock_balance SET qty=?, value=?, avg_cost=? WHERE id=?',
                [$newQty, $newValue, $avgCost, $existing['id']]
            );
        } else {
            Database::execute(
                'INSERT INTO stock_balance (company_id, item_id, warehouse_id, batch_id, qty, value, avg_cost)
                 VALUES (?,?,?,?,?,?,?)',
                [$companyId, $itemId, $warehouseId, $batchId, $newQty, $newValue, $avgCost]
            );
        }
    }

    // ---------------------------------------------------------------
    // CONFIRM STOCK TRANSFER
    // ---------------------------------------------------------------
    public static function confirmTransfer(int $transferId, int $companyId): void
    {
        $transfer = Database::fetchOne(
            'SELECT * FROM stock_transfers WHERE id=? AND company_id=?',
            [$transferId, $companyId]
        );
        if (!$transfer) throw new Exception('Transfer not found.');
        if ($transfer['status'] !== 'draft') throw new Exception('Already processed.');

        $lines = Database::fetchAll(
            'SELECT * FROM stock_transfer_items WHERE transfer_id=?',
            [$transferId]
        );
        if (empty($lines)) throw new Exception('No items in transfer.');

        Database::beginTransaction();
        try {
            foreach ($lines as $line) {
                $inQty  = (float)$line['qty'];
                $outQty = $inQty;
                $rate   = (float)$line['rate'];

                // Check sufficient stock at source
                $srcBal = self::getBalance($companyId, $line['item_id'],
                    $transfer['from_warehouse_id'], $line['batch_id'] ?: null);

                if ((float)$srcBal['qty'] < $outQty) {
                    $item = Database::fetchOne('SELECT name FROM items WHERE id=?', [$line['item_id']]);
                    throw new Exception("Insufficient stock for '{$item['name']}'. Available: {$srcBal['qty']}");
                }

                // Auto-fill rate from avg_cost if 0
                if ($rate <= 0) $rate = (float)($srcBal['avg_cost'] ?? 0);

                // OUT from source
                self::postMovement([
                    'company_id'       => $companyId,
                    'item_id'          => $line['item_id'],
                    'warehouse_id'     => $transfer['from_warehouse_id'],
                    'batch_id'         => $line['batch_id'] ?: null,
                    'transaction_type' => 'transfer',
                    'transaction_date' => $transfer['transfer_date'],
                    'ref_type'         => 'ST',
                    'ref_id'           => $transferId,
                    'in_qty'           => 0,
                    'out_qty'          => $outQty,
                    'rate'             => $rate,
                ]);

                // IN to destination
                self::postMovement([
                    'company_id'       => $companyId,
                    'item_id'          => $line['item_id'],
                    'warehouse_id'     => $transfer['to_warehouse_id'],
                    'batch_id'         => $line['batch_id'] ?: null,
                    'transaction_type' => 'transfer',
                    'transaction_date' => $transfer['transfer_date'],
                    'ref_type'         => 'ST',
                    'ref_id'           => $transferId,
                    'in_qty'           => $inQty,
                    'out_qty'          => 0,
                    'rate'             => $rate,
                ]);
            }

            Database::execute(
                'UPDATE stock_transfers SET status="confirmed", updated_at=NOW() WHERE id=?',
                [$transferId]
            );

            Database::commit();
        } catch (Throwable $e) {
            Database::rollBack();
            throw $e;
        }
    }

    // ---------------------------------------------------------------
    // CONFIRM STOCK ADJUSTMENT
    // ---------------------------------------------------------------
    public static function confirmAdjustment(int $adjId, int $companyId): void
    {
        $adj = Database::fetchOne(
            'SELECT * FROM stock_adjustments WHERE id=? AND company_id=?',
            [$adjId, $companyId]
        );
        if (!$adj) throw new Exception('Adjustment not found.');
        if ($adj['status'] !== 'draft') throw new Exception('Already processed.');

        $lines = Database::fetchAll(
            'SELECT * FROM stock_adjustment_items WHERE adjustment_id=?',
            [$adjId]
        );
        if (empty($lines)) throw new Exception('No items in adjustment.');

        Database::beginTransaction();
        try {
            $totalVarianceValue = 0.0;

            foreach ($lines as $line) {
                $variance = (float)$line['variance'];   // physical - system
                $rate     = (float)$line['rate'];
                $value    = $variance * $rate;
                $totalVarianceValue += $value;

                if (abs($variance) < 0.0001) continue;

                self::postMovement([
                    'company_id'       => $companyId,
                    'item_id'          => $line['item_id'],
                    'warehouse_id'     => $adj['warehouse_id'],
                    'batch_id'         => $line['batch_id'] ?: null,
                    'transaction_type' => 'adjustment',
                    'transaction_date' => $adj['adj_date'],
                    'ref_type'         => 'SA',
                    'ref_id'           => $adjId,
                    'in_qty'           => $variance > 0 ? $variance  : 0,
                    'out_qty'          => $variance < 0 ? -$variance : 0,
                    'rate'             => $rate,
                ]);
            }

            // Post journal entry for inventory variance
            if (abs($totalVarianceValue) > 0.01) {
                $fy = Company::getActiveFiscalYear($companyId);
                // Find stock account from first item
                $firstLine = $lines[0];
                $item = Database::fetchOne(
                    'SELECT stock_account_id FROM items WHERE id=?', [$firstLine['item_id']]
                );
                $stockAccId = $item['stock_account_id'] ?? null;

                // Find adjustment (variance) account
                $adjAcc = Database::fetchOne(
                    "SELECT id FROM chart_of_accounts WHERE company_id=? AND is_group=0
                     AND (LOWER(name) LIKE '%stock adjustment%' OR LOWER(name) LIKE '%inventory variance%')
                     LIMIT 1",
                    [$companyId]
                );

                if ($stockAccId && $adjAcc) {
                    $dr = $totalVarianceValue > 0 ? $totalVarianceValue : 0;
                    $cr = $totalVarianceValue < 0 ? abs($totalVarianceValue) : 0;
                    $vNo = $adj['voucher_no'];

                    $jeId = Database::execute(
                        'INSERT INTO journal_entries
                         (company_id, fiscal_year_id, voucher_no, voucher_type, entry_date,
                          narration, total_debit, total_credit, status, created_by)
                         VALUES (?,?,?,?,?,?,?,?,?,?)',
                        [$companyId, $fy['id'], $vNo, 'SA', $adj['adj_date'],
                         'Stock Adjustment: '.$vNo,
                         $dr > 0 ? $dr : $cr,
                         $cr > 0 ? $cr : $dr,
                         'posted', Auth::id()]
                    );
                    Database::execute(
                        'INSERT INTO journal_lines (journal_entry_id,account_id,dr_amount,cr_amount,narration,line_order)
                         VALUES (?,?,?,?,?,?)',
                        [$jeId, $stockAccId, $dr, $cr, 'Stock — '.$vNo, 0]
                    );
                    Database::execute(
                        'INSERT INTO journal_lines (journal_entry_id,account_id,dr_amount,cr_amount,narration,line_order)
                         VALUES (?,?,?,?,?,?)',
                        [$jeId, $adjAcc['id'], $cr, $dr, 'Variance — '.$vNo, 1]
                    );
                    Database::execute(
                        'UPDATE stock_adjustments SET journal_entry_id=? WHERE id=?',
                        [$jeId, $adjId]
                    );
                }
            }

            Database::execute(
                'UPDATE stock_adjustments SET status="confirmed", updated_at=NOW() WHERE id=?',
                [$adjId]
            );

            Database::commit();
        } catch (Throwable $e) {
            Database::rollBack();
            throw $e;
        }
    }

    // ---------------------------------------------------------------
    // CREATE TRANSFER
    // ---------------------------------------------------------------
    public static function createTransfer(array $data, array $lines, int $companyId): int
    {
        if (empty($lines)) throw new Exception('Add at least one item.');
        $fy    = Company::getActiveFiscalYear($companyId);
        $vNo   = Company::nextVoucherNo('ST', $companyId, Auth::branchId());

        Database::beginTransaction();
        try {
            $id = Database::execute(
                'INSERT INTO stock_transfers
                 (company_id, voucher_no, transfer_date, from_warehouse_id,
                  to_warehouse_id, narration, status, fiscal_year_id, created_by)
                 VALUES (?,?,?,?,?,?,?,?,?)',
                [
                    $companyId, $vNo,
                    $data['transfer_date'],
                    (int)$data['from_warehouse_id'],
                    (int)$data['to_warehouse_id'],
                    $data['narration'] ?? null,
                    'draft',
                    $fy['id'],
                    Auth::id(),
                ]
            );

            foreach ($lines as $i => $line) {
                Database::execute(
                    'INSERT INTO stock_transfer_items
                     (transfer_id, item_id, batch_id, unit_id, qty, rate, line_order, notes)
                     VALUES (?,?,?,?,?,?,?,?)',
                    [
                        $id,
                        (int)$line['item_id'],
                        $line['batch_id'] ?: null,
                        $line['unit_id']  ?: null,
                        (float)$line['qty'],
                        (float)($line['rate'] ?? 0),
                        $i,
                        $line['notes'] ?? null,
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

    // ---------------------------------------------------------------
    // CREATE ADJUSTMENT
    // ---------------------------------------------------------------
    public static function createAdjustment(array $data, array $lines, int $companyId): int
    {
        if (empty($lines)) throw new Exception('Add at least one item.');
        $fy  = Company::getActiveFiscalYear($companyId);
        $vNo = Company::nextVoucherNo('SA', $companyId, Auth::branchId());

        Database::beginTransaction();
        try {
            $id = Database::execute(
                'INSERT INTO stock_adjustments
                 (company_id, voucher_no, adj_date, warehouse_id, adj_type,
                  narration, status, fiscal_year_id, created_by)
                 VALUES (?,?,?,?,?,?,?,?,?)',
                [
                    $companyId, $vNo,
                    $data['adj_date'],
                    (int)$data['warehouse_id'],
                    $data['adj_type'] ?? 'correction',
                    $data['narration'] ?? null,
                    'draft',
                    $fy['id'],
                    Auth::id(),
                ]
            );

            foreach ($lines as $i => $line) {
                $sysQty = (float)$line['qty_system'];
                $phyQty = (float)$line['qty_physical'];
                $rate   = (float)($line['rate'] ?? 0);

                // Auto-fill rate from avg_cost
                if ($rate <= 0) {
                    $bal  = self::getBalance($companyId, (int)$line['item_id'], (int)$data['warehouse_id']);
                    $rate = (float)($bal['avg_cost'] ?? 0);
                }

                Database::execute(
                    'INSERT INTO stock_adjustment_items
                     (adjustment_id, item_id, batch_id, unit_id, qty_system, qty_physical, rate, line_order)
                     VALUES (?,?,?,?,?,?,?,?)',
                    [
                        $id,
                        (int)$line['item_id'],
                        $line['batch_id'] ?: null,
                        $line['unit_id']  ?: null,
                        $sysQty,
                        $phyQty,
                        $rate,
                        $i,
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

    // ---------------------------------------------------------------
    // GET STOCK SUMMARY (for reports)
    // ---------------------------------------------------------------
    public static function getStockSummary(
        int  $companyId,
        ?int $warehouseId  = null,
        ?int $categoryId   = null
    ): array {
        $where  = ['sb.company_id = ?'];
        $params = [$companyId];

        if ($warehouseId) {
            $where[]  = 'sb.warehouse_id = ?';
            $params[] = $warehouseId;
        }
        if ($categoryId) {
            $where[]  = 'i.category_id = ?';
            $params[] = $categoryId;
        }

        $whereStr = implode(' AND ', $where);

        return Database::fetchAll(
            "SELECT i.id, i.code, i.name, i.item_type,
                    i.min_stock, i.reorder_qty, i.sales_price, i.purchase_price,
                    ic.name      AS category_name,
                    u.symbol     AS unit_symbol,
                    SUM(sb.qty)   AS total_qty,
                    SUM(sb.value) AS total_value,
                    AVG(sb.avg_cost) AS avg_cost,
                    GROUP_CONCAT(w.name ORDER BY w.name SEPARATOR ', ') AS warehouses
             FROM stock_balance sb
             JOIN items i ON i.id = sb.item_id
             LEFT JOIN item_categories ic ON ic.id = i.category_id
             LEFT JOIN units           u  ON u.id  = i.unit_id
             LEFT JOIN warehouses      w  ON w.id  = sb.warehouse_id
             WHERE $whereStr AND i.is_active = 1
             GROUP BY i.id
             ORDER BY ic.name, i.name",
            $params
        );
    }
}
