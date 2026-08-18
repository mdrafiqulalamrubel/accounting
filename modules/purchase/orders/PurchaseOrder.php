<?php
/**
 * PurchaseOrder.php — Purchase Order model
 */
class PurchaseOrder
{
    // ── List ─────────────────────────────────────────────────

    public static function getList(
        int   $companyId,
        array $filters  = [],
        int   $page     = 1,
        int   $perPage  = 25
    ): array {
        $where  = ['po.company_id = ?'];
        $params = [$companyId];

        if (!empty($filters['supplier_id'])) {
            $where[]  = 'po.supplier_id = ?';
            $params[] = (int)$filters['supplier_id'];
        }
        if (!empty($filters['status'])) {
            $where[]  = 'po.status = ?';
            $params[] = $filters['status'];
        }
        if (!empty($filters['from_date'])) {
            $where[]  = 'po.po_date >= ?';
            $params[] = $filters['from_date'];
        }
        if (!empty($filters['to_date'])) {
            $where[]  = 'po.po_date <= ?';
            $params[] = $filters['to_date'];
        }
        if (!empty($filters['search'])) {
            $where[]  = '(po.po_number LIKE ? OR s.name LIKE ?)';
            $q = '%'.$filters['search'].'%';
            $params[] = $q; $params[] = $q;
        }

        $whereStr = implode(' AND ', $where);
        $offset   = ($page - 1) * $perPage;

        $total = (int)Database::fetchOne(
            "SELECT COUNT(*) AS cnt
             FROM purchase_orders po
             JOIN suppliers s ON s.id = po.supplier_id
             WHERE $whereStr",
            $params
        )['cnt'];

        $rows = Database::fetchAll(
            "SELECT po.*, s.name AS supplier_name, s.gstin AS supplier_gstin,
                    w.name AS warehouse_name, b.name AS branch_name
             FROM purchase_orders po
             JOIN suppliers s ON s.id = po.supplier_id
             LEFT JOIN warehouses w ON w.id = po.warehouse_id
             LEFT JOIN branches   b ON b.id = po.branch_id
             WHERE $whereStr
             ORDER BY po.po_date DESC, po.id DESC
             LIMIT $perPage OFFSET $offset",
            $params
        );

        return [
            'rows'        => $rows,
            'total'       => $total,
            'page'        => $page,
            'per_page'    => $perPage,
            'total_pages' => (int)ceil($total / $perPage),
        ];
    }

    public static function find(int $id, int $companyId): ?array
    {
        return Database::fetchOne(
            'SELECT po.*, s.name AS supplier_name, s.gstin AS supplier_gstin,
                    s.address_line1, s.city, s.state, s.pincode, s.state_code,
                    s.phone AS supplier_phone, s.email AS supplier_email,
                    s.credit_days, w.name AS warehouse_name
             FROM purchase_orders po
             JOIN suppliers s ON s.id = po.supplier_id
             LEFT JOIN warehouses w ON w.id = po.warehouse_id
             WHERE po.id = ? AND po.company_id = ?',
            [$id, $companyId]
        );
    }

    public static function getItems(int $poId): array
    {
        return Database::fetchAll(
            'SELECT poi.*, i.name AS item_name, i.item_code,
                    u.symbol AS unit_symbol, tc.name AS tax_cat_name
             FROM purchase_order_items poi
             JOIN items i ON i.id = poi.item_id
             LEFT JOIN units u ON u.id = poi.unit_id
             LEFT JOIN tax_categories tc ON tc.id = poi.tax_category_id
             WHERE poi.po_id = ?
             ORDER BY poi.line_order',
            [$poId]
        );
    }

    // ── Create ───────────────────────────────────────────────

    public static function create(array $header, array $lines, int $companyId): int
    {
        $fy = Company::getActiveFiscalYear($companyId);
        if (!$fy) throw new Exception('No active fiscal year.');

        self::validateLines($lines);

        $poNumber = self::generateNumber($companyId);
        $totals   = self::calcTotals($lines);

        $pdo = Database::getInstance();
        $pdo->beginTransaction();
        try {
            $poId = Database::execute(
                'INSERT INTO purchase_orders
                 (company_id, branch_id, supplier_id, warehouse_id, fiscal_year_id,
                  po_number, po_date, expected_date, supplier_ref, currency_id,
                  exchange_rate, billing_address, shipping_address,
                  subtotal, discount_pct, discount_amount, taxable_amount,
                  cgst_amount, sgst_amount, igst_amount, cess_amount,
                  other_charges, round_off, grand_total,
                  status, narration, terms, created_by)
                 VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
                [
                    $companyId,
                    $header['branch_id']      ?: null,
                    (int)$header['supplier_id'],
                    $header['warehouse_id']   ?: null,
                    $fy['id'],
                    $poNumber,
                    $header['po_date'],
                    $header['expected_date']  ?: null,
                    $header['supplier_ref']   ?? null,
                    $header['currency_id']    ?: null,
                    (float)($header['exchange_rate'] ?? 1),
                    $header['billing_address'] ?? null,
                    $header['shipping_address'] ?? null,
                    $totals['subtotal'],
                    (float)($header['discount_pct'] ?? 0),
                    $totals['discount_amount'],
                    $totals['taxable_amount'],
                    $totals['cgst_amount'],
                    $totals['sgst_amount'],
                    $totals['igst_amount'],
                    $totals['cess_amount'],
                    (float)($header['other_charges'] ?? 0),
                    (float)($header['round_off'] ?? 0),
                    $totals['grand_total'] + (float)($header['other_charges'] ?? 0)
                        + (float)($header['round_off'] ?? 0),
                    $header['status'] ?? 'draft',
                    $header['narration'] ?? null,
                    $header['terms']     ?? null,
                    Auth::id(),
                ]
            );

            // Insert line items
            $lineStmt = Database::getInstance()->prepare(
                'INSERT INTO purchase_order_items
                 (po_id, item_id, description, hsn_code, unit_id, qty_ordered,
                  rate, discount_pct, discount_amount, taxable_amount,
                  tax_category_id, cgst_rate, sgst_rate, igst_rate, cess_rate,
                  cgst_amount, sgst_amount, igst_amount, cess_amount,
                  total_amount, expected_date, warehouse_id, line_order)
                 VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)'
            );
            foreach ($lines as $i => $line) {
                $lineStmt->execute([
                    $poId,
                    (int)$line['item_id'],
                    $line['description']     ?? null,
                    $line['hsn_code']        ?? null,
                    $line['unit_id']         ?: null,
                    (float)$line['qty'],
                    (float)$line['rate'],
                    (float)($line['discount_pct']    ?? 0),
                    (float)($line['discount_amount']  ?? 0),
                    (float)$line['taxable_amount'],
                    $line['tax_category_id'] ?: null,
                    (float)($line['cgst_rate']   ?? 0),
                    (float)($line['sgst_rate']   ?? 0),
                    (float)($line['igst_rate']   ?? 0),
                    (float)($line['cess_rate']   ?? 0),
                    (float)($line['cgst_amount'] ?? 0),
                    (float)($line['sgst_amount'] ?? 0),
                    (float)($line['igst_amount'] ?? 0),
                    (float)($line['cess_amount'] ?? 0),
                    (float)$line['total_amount'],
                    $line['expected_date']   ?: null,
                    $line['warehouse_id']    ?: null,
                    $i,
                ]);
            }

            $pdo->commit();
            return $poId;
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    // ── Update Status ─────────────────────────────────────────

    public static function updateStatus(int $id, int $companyId, string $status): void
    {
        $allowed = ['draft','sent','acknowledged','partial','received','cancelled','closed'];
        if (!in_array($status, $allowed)) throw new Exception('Invalid status.');

        $extra = '';
        $params = [$status];
        if ($status === 'received') {
            $extra    = ', approved_by=?, approved_at=NOW()';
            $params[] = Auth::id();
        }
        $params[] = $id;
        $params[] = $companyId;

        Database::execute(
            "UPDATE purchase_orders SET status=? $extra, updated_at=NOW()
             WHERE id=? AND company_id=?",
            $params
        );
    }

    // ── GRN Progress ─────────────────────────────────────────

    public static function getReceivingProgress(int $poId): array
    {
        return Database::fetchAll(
            'SELECT poi.id, poi.item_id, i.name AS item_name, i.item_code,
                    poi.qty_ordered, poi.qty_received, poi.qty_billed,
                    poi.qty_ordered - poi.qty_received AS qty_pending,
                    u.symbol AS unit_symbol
             FROM purchase_order_items poi
             JOIN items i ON i.id = poi.item_id
             LEFT JOIN units u ON u.id = poi.unit_id
             WHERE poi.po_id = ?
             ORDER BY poi.line_order',
            [$poId]
        );
    }

    // ── Helpers ──────────────────────────────────────────────

    private static function generateNumber(int $companyId): string
    {
        $last = Database::fetchOne(
            'SELECT po_number FROM purchase_orders WHERE company_id=?
             ORDER BY id DESC LIMIT 1',
            [$companyId]
        );
        $num = 1;
        if ($last) {
            preg_match('/(\d+)$/', $last['po_number'], $m);
            $num = (int)($m[1] ?? 0) + 1;
        }
        return 'PO-' . date('Ymd') . '-' . str_pad($num, 4, '0', STR_PAD_LEFT);
    }

    private static function validateLines(array $lines): void
    {
        if (empty($lines)) throw new Exception('At least one line item required.');
        foreach ($lines as $i => $line) {
            if (empty($line['item_id']))
                throw new Exception("Line " . ($i+1) . ": Item is required.");
            if ((float)($line['qty'] ?? 0) <= 0)
                throw new Exception("Line " . ($i+1) . ": Quantity must be > 0.");
            if ((float)($line['rate'] ?? 0) < 0)
                throw new Exception("Line " . ($i+1) . ": Rate cannot be negative.");
        }
    }

    private static function calcTotals(array $lines): array
    {
        $subtotal       = 0;
        $discountAmount = 0;
        $taxableAmount  = 0;
        $cgst = $sgst = $igst = $cess = 0;

        foreach ($lines as $line) {
            $subtotal      += (float)($line['qty'] ?? 0) * (float)($line['rate'] ?? 0);
            $discountAmount += (float)($line['discount_amount'] ?? 0);
            $taxableAmount += (float)($line['taxable_amount']   ?? 0);
            $cgst          += (float)($line['cgst_amount']       ?? 0);
            $sgst          += (float)($line['sgst_amount']       ?? 0);
            $igst          += (float)($line['igst_amount']       ?? 0);
            $cess          += (float)($line['cess_amount']       ?? 0);
        }

        return [
            'subtotal'       => round($subtotal, 4),
            'discount_amount'=> round($discountAmount, 4),
            'taxable_amount' => round($taxableAmount, 4),
            'cgst_amount'    => round($cgst, 4),
            'sgst_amount'    => round($sgst, 4),
            'igst_amount'    => round($igst, 4),
            'cess_amount'    => round($cess, 4),
            'grand_total'    => round($taxableAmount + $cgst + $sgst + $igst + $cess, 4),
        ];
    }
}
