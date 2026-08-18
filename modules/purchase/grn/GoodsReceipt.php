<?php
/**
 * modules/purchase/grn/GoodsReceipt.php
 * Goods Receipt Note model
 */
class GoodsReceipt
{
    public static function getList(int $companyId, array $filters = [], int $page = 1, int $perPage = 25): array
    {
        $where  = ['gr.company_id = ?'];
        $params = [$companyId];
        if (!empty($filters['supplier_id'])) { $where[] = 'gr.supplier_id = ?'; $params[] = $filters['supplier_id']; }
        if (!empty($filters['status']))      { $where[] = 'gr.status = ?';      $params[] = $filters['status']; }
        if (!empty($filters['from_date']))   { $where[] = 'gr.grn_date >= ?';   $params[] = $filters['from_date']; }
        if (!empty($filters['to_date']))     { $where[] = 'gr.grn_date <= ?';   $params[] = $filters['to_date']; }

        $whereStr = implode(' AND ', $where);
        $offset   = ($page - 1) * $perPage;
        $total    = (int)Database::fetchOne("SELECT COUNT(*) AS cnt FROM goods_receipts gr WHERE $whereStr", $params)['cnt'];
        $rows     = Database::fetchAll(
            "SELECT gr.*, s.name AS supplier_name, w.name AS warehouse_name,
                    po.po_number
             FROM goods_receipts gr
             JOIN suppliers s ON s.id = gr.supplier_id
             LEFT JOIN warehouses w ON w.id = gr.warehouse_id
             LEFT JOIN purchase_orders po ON po.id = gr.po_id
             WHERE $whereStr ORDER BY gr.grn_date DESC, gr.id DESC
             LIMIT $perPage OFFSET $offset", $params
        );
        return ['rows'=>$rows,'total'=>$total,'page'=>$page,'per_page'=>$perPage,'total_pages'=>(int)ceil($total/$perPage)];
    }

    public static function find(int $id, int $companyId): ?array
    {
        return Database::fetchOne(
            'SELECT gr.*, s.name AS supplier_name, s.gstin AS supplier_gstin,
                    w.name AS warehouse_name, po.po_number
             FROM goods_receipts gr
             JOIN suppliers s ON s.id = gr.supplier_id
             LEFT JOIN warehouses w ON w.id = gr.warehouse_id
             LEFT JOIN purchase_orders po ON po.id = gr.po_id
             WHERE gr.id=? AND gr.company_id=?',
            [$id, $companyId]
        );
    }

    public static function getItems(int $grnId): array
    {
        return Database::fetchAll(
            'SELECT gri.*, i.name AS item_name, i.item_code,
                    u.symbol AS unit_symbol, tc.name AS tax_cat_name
             FROM goods_receipt_items gri
             JOIN items i ON i.id = gri.item_id
             LEFT JOIN units u ON u.id = gri.unit_id
             LEFT JOIN tax_categories tc ON tc.id = gri.tax_category_id
             WHERE gri.grn_id=? ORDER BY gri.line_order',
            [$grnId]
        );
    }

    public static function create(array $header, array $lines, int $companyId): int
    {
        $fy = Company::getActiveFiscalYear($companyId);
        if (!$fy) throw new Exception('No active fiscal year.');
        if (empty($lines)) throw new Exception('At least one line item required.');

        $grnNumber = self::generateNumber($companyId);
        $totals    = self::calcTotals($lines);

        $pdo = Database::getInstance();
        $pdo->beginTransaction();
        try {
            $grnId = Database::execute(
                'INSERT INTO goods_receipts
                 (company_id, branch_id, supplier_id, po_id, warehouse_id,
                  fiscal_year_id, grn_number, grn_date, supplier_dc_no,
                  supplier_dc_date, vehicle_no, lr_no,
                  subtotal, taxable_amount, cgst_amount, sgst_amount,
                  igst_amount, grand_total, status, narration, created_by)
                 VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
                [
                    $companyId,
                    $header['branch_id']       ?: null,
                    (int)$header['supplier_id'],
                    $header['po_id']           ?: null,
                    $header['warehouse_id']    ?: null,
                    $fy['id'],
                    $grnNumber,
                    $header['grn_date'],
                    $header['supplier_dc_no']  ?? null,
                    $header['supplier_dc_date'] ?: null,
                    $header['vehicle_no']      ?? null,
                    $header['lr_no']           ?? null,
                    $totals['subtotal'],
                    $totals['taxable_amount'],
                    $totals['cgst_amount'],
                    $totals['sgst_amount'],
                    $totals['igst_amount'],
                    $totals['grand_total'],
                    'received',
                    $header['narration']       ?? null,
                    Auth::id(),
                ]
            );

            $lineStmt = $pdo->prepare(
                'INSERT INTO goods_receipt_items
                 (grn_id, po_item_id, item_id, description, hsn_code, unit_id,
                  qty_received, qty_accepted, qty_rejected, reject_reason,
                  rate, taxable_amount, tax_category_id,
                  cgst_rate, sgst_rate, igst_rate,
                  cgst_amount, sgst_amount, igst_amount,
                  total_amount, batch_no, expiry_date, warehouse_id, line_order)
                 VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)'
            );

            foreach ($lines as $i => $line) {
                $qtyReceived = (float)$line['qty_received'];
                $qtyAccepted = (float)($line['qty_accepted'] ?? $qtyReceived);
                $lineStmt->execute([
                    $grnId,
                    $line['po_item_id']     ?: null,
                    (int)$line['item_id'],
                    $line['description']    ?? null,
                    $line['hsn_code']       ?? null,
                    $line['unit_id']        ?: null,
                    $qtyReceived,
                    $qtyAccepted,
                    $qtyReceived - $qtyAccepted,
                    $line['reject_reason']  ?? null,
                    (float)($line['rate']   ?? 0),
                    (float)($line['taxable_amount'] ?? 0),
                    $line['tax_category_id'] ?: null,
                    (float)($line['cgst_rate']   ?? 0),
                    (float)($line['sgst_rate']   ?? 0),
                    (float)($line['igst_rate']   ?? 0),
                    (float)($line['cgst_amount'] ?? 0),
                    (float)($line['sgst_amount'] ?? 0),
                    (float)($line['igst_amount'] ?? 0),
                    (float)($line['total_amount'] ?? 0),
                    $line['batch_no']       ?? null,
                    $line['expiry_date']    ?: null,
                    $line['warehouse_id']   ?: null,
                    $i,
                ]);

                // Update PO item received qty
                if (!empty($line['po_item_id'])) {
                    Database::execute(
                        'UPDATE purchase_order_items
                         SET qty_received = qty_received + ?
                         WHERE id = ?',
                        [$qtyAccepted, (int)$line['po_item_id']]
                    );
                }

                // Update stock balance (accepted qty only)
                if ($qtyAccepted > 0) {
                    self::updateStockBalance(
                        (int)$line['item_id'],
                        (int)($line['warehouse_id'] ?: $header['warehouse_id'] ?: 0),
                        $companyId,
                        $qtyAccepted,
                        (float)($line['rate'] ?? 0),
                        $grnId,
                        $grnNumber,
                        $header['grn_date']
                    );
                }
            }

            // Update PO status if all items received
            if (!empty($header['po_id'])) {
                self::updatePoStatus((int)$header['po_id']);
            }

            $pdo->commit();
            return $grnId;
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    private static function updateStockBalance(
        int    $itemId,
        int    $warehouseId,
        int    $companyId,
        float  $qty,
        float  $rate,
        int    $grnId,
        string $grnNumber,
        string $date
    ): void {
        if (!$warehouseId) return;

        // Get current balance
        $current = Database::fetchOne(
            'SELECT qty, value, avg_cost FROM stock_balance
             WHERE company_id=? AND item_id=? AND warehouse_id=? AND batch_id IS NULL',
            [$companyId, $itemId, $warehouseId]
        );

        $oldQty   = (float)($current['qty']      ?? 0);
        $oldValue = (float)($current['value']     ?? 0);
        $newQty   = $oldQty + $qty;
        $newValue = $oldValue + ($qty * $rate);
        $avgCost  = $newQty > 0 ? $newValue / $newQty : 0;

        // Upsert stock balance
        Database::execute(
            'INSERT INTO stock_balance (company_id, item_id, warehouse_id, qty, value, avg_cost)
             VALUES (?,?,?,?,?,?)
             ON DUPLICATE KEY UPDATE
                qty=VALUES(qty), value=VALUES(value), avg_cost=VALUES(avg_cost)',
            [$companyId, $itemId, $warehouseId, $newQty, $newValue, $avgCost]
        );

        // Stock ledger entry
        Database::execute(
            'INSERT INTO stock_ledger
             (company_id, item_id, warehouse_id, transaction_type, transaction_date,
              ref_type, ref_id, ref_no, in_qty, out_qty, rate, value,
              balance_qty, balance_value, created_by)
             VALUES (?,?,?,?,?,?,?,?,?,0,?,?,?,?,?)',
            [
                $companyId, $itemId, $warehouseId, 'grn', $date,
                'grn', $grnId, $grnNumber,
                $qty, $rate, $qty * $rate, $newQty, $newValue, Auth::id(),
            ]
        );
    }

    private static function updatePoStatus(int $poId): void
    {
        $items = Database::fetchAll(
            'SELECT qty_ordered, qty_received FROM purchase_order_items WHERE po_id=?',
            [$poId]
        );
        if (empty($items)) return;

        $allReceived    = true;
        $anyReceived    = false;
        foreach ($items as $item) {
            if ((float)$item['qty_received'] >= (float)$item['qty_ordered']) {
                $anyReceived = true;
            } else {
                $allReceived = false;
                if ((float)$item['qty_received'] > 0) $anyReceived = true;
            }
        }

        $newStatus = $allReceived ? 'received' : ($anyReceived ? 'partial' : null);
        if ($newStatus) {
            Database::execute(
                'UPDATE purchase_orders SET status=?, updated_at=NOW() WHERE id=?',
                [$newStatus, $poId]
            );
        }
    }

    private static function generateNumber(int $companyId): string
    {
        $last = Database::fetchOne(
            'SELECT grn_number FROM goods_receipts WHERE company_id=? ORDER BY id DESC LIMIT 1',
            [$companyId]
        );
        $num = 1;
        if ($last) { preg_match('/(\d+)$/', $last['grn_number'], $m); $num = (int)($m[1]??0)+1; }
        return 'GRN-'.date('Ymd').'-'.str_pad($num, 4, '0', STR_PAD_LEFT);
    }

    private static function calcTotals(array $lines): array
    {
        $sub=$tax=$cgst=$sgst=$igst=0;
        foreach ($lines as $l) {
            $qty  = (float)($l['qty_received'] ?? 0);
            $rate = (float)($l['rate'] ?? 0);
            $sub += $qty * $rate;
            $cgst += (float)($l['cgst_amount'] ?? 0);
            $sgst += (float)($l['sgst_amount'] ?? 0);
            $igst += (float)($l['igst_amount'] ?? 0);
            $tax  += (float)($l['taxable_amount'] ?? $qty*$rate);
        }
        return [
            'subtotal'       => round($sub, 4),
            'taxable_amount' => round($tax, 4),
            'cgst_amount'    => round($cgst, 4),
            'sgst_amount'    => round($sgst, 4),
            'igst_amount'    => round($igst, 4),
            'grand_total'    => round($tax + $cgst + $sgst + $igst, 4),
        ];
    }
}
