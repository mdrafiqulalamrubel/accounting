<?php
/**
 * modules/purchase/debit_notes/actions.php
 * AJAX Actions for Debit Notes
 */
require_once '../../../config/config.php';
require_once '../../../core/Database.php';
require_once '../../../core/Auth.php';
require_once '../../../core/Company.php';

header('Content-Type: application/json');

Auth::check();
$companyId = Auth::companyId();
$action = $_POST['action'] ?? '';

try {
    if ($action === 'approve') {
        $dnId = (int)$_POST['id'];
        
        // Get debit note details
        $debitNote = Database::fetchOne(
            "SELECT dn.*, p.name as supplier_name 
             FROM debit_notes dn
             JOIN parties p ON p.id = dn.supplier_id
             WHERE dn.id = ? AND dn.company_id = ?",
            [$dnId, $companyId]
        );
        
        if (!$debitNote) throw new Exception('Debit note not found.');
        if ($debitNote['status'] !== 'draft') throw new Exception('Only draft debit notes can be approved.');
        
        $fy = Company::getActiveFiscalYear($companyId);
        
        // Create journal entry for debit note (reduces supplier liability)
        $voucherNo = Company::nextVoucherNo('JV', $companyId, Auth::branchId());
        
        // Get supplier account
        $supplierAccount = Database::fetchOne(
            "SELECT id FROM chart_of_accounts 
             WHERE company_id = ? AND code = ?",
            [$companyId, 'AP' . str_pad($debitNote['supplier_id'], 5, '0', STR_PAD_LEFT)]
        );
        
        if (!$supplierAccount) {
            throw new Exception('Supplier account not found. Please set up chart of accounts.');
        }
        
        // Get purchase account
        $purchaseAccount = Database::fetchOne(
            "SELECT id FROM chart_of_accounts WHERE company_id = ? AND code = '5000'",
            [$companyId]
        );
        
        $jeLines = [];
        
        // Credit: Purchase Account (reduces purchase value)
        if ($purchaseAccount) {
            $jeLines[] = [
                'account_id' => $purchaseAccount['id'],
                'dr_amount' => 0,
                'cr_amount' => $debitNote['taxable_amount'],
                'narration' => 'Debit note adjustment - ' . $debitNote['reason']
            ];
        }
        
        // Credit: GST accounts (if any)
        if ($debitNote['cgst_amount'] > 0) {
            $cgstAccount = Database::fetchOne(
                "SELECT id FROM chart_of_accounts WHERE company_id = ? AND code = '2121'",
                [$companyId]
            );
            if ($cgstAccount) {
                $jeLines[] = [
                    'account_id' => $cgstAccount['id'],
                    'dr_amount' => 0,
                    'cr_amount' => $debitNote['cgst_amount'],
                    'narration' => 'CGST adjustment'
                ];
            }
        }
        
        if ($debitNote['sgst_amount'] > 0) {
            $sgstAccount = Database::fetchOne(
                "SELECT id FROM chart_of_accounts WHERE company_id = ? AND code = '2122'",
                [$companyId]
            );
            if ($sgstAccount) {
                $jeLines[] = [
                    'account_id' => $sgstAccount['id'],
                    'dr_amount' => 0,
                    'cr_amount' => $debitNote['sgst_amount'],
                    'narration' => 'SGST adjustment'
                ];
            }
        }
        
        if ($debitNote['igst_amount'] > 0) {
            $igstAccount = Database::fetchOne(
                "SELECT id FROM chart_of_accounts WHERE company_id = ? AND code = '2123'",
                [$companyId]
            );
            if ($igstAccount) {
                $jeLines[] = [
                    'account_id' => $igstAccount['id'],
                    'dr_amount' => 0,
                    'cr_amount' => $debitNote['igst_amount'],
                    'narration' => 'IGST adjustment'
                ];
            }
        }
        
        // Debit: Supplier Account (reduces amount payable)
        $jeLines[] = [
            'account_id' => $supplierAccount['id'],
            'dr_amount' => $debitNote['grand_total'],
            'cr_amount' => 0,
            'narration' => 'Debit note #' . $debitNote['debit_note_number']
        ];
        
        $totalDr = array_sum(array_column($jeLines, 'dr_amount'));
        $totalCr = array_sum(array_column($jeLines, 'cr_amount'));
        
        // Create journal entry
        $jeId = Database::execute(
            "INSERT INTO journal_entries 
             (company_id, branch_id, fiscal_year_id, voucher_no, voucher_type,
              entry_date, narration, total_debit, total_credit, status, created_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'posted', ?)",
            [
                $companyId, Auth::branchId(), $fy['id'],
                $voucherNo, 'JV', $debitNote['debit_note_date'],
                'Debit Note: ' . $debitNote['debit_note_number'] . ' - ' . $debitNote['reason_description'],
                $totalDr, $totalCr, Auth::id()
            ]
        );
        
        foreach ($jeLines as $i => $line) {
            Database::execute(
                "INSERT INTO journal_lines (journal_entry_id, account_id, dr_amount, cr_amount, narration, line_order)
                 VALUES (?, ?, ?, ?, ?, ?)",
                [$jeId, $line['account_id'], $line['dr_amount'], $line['cr_amount'], $line['narration'], $i]
            );
        }
        
        // Update debit note status
        Database::execute(
            "UPDATE debit_notes SET status = 'issued', journal_entry_id = ?, updated_at = NOW() WHERE id = ?",
            [$jeId, $dnId]
        );
        
        echo json_encode(['ok' => true, 'msg' => 'Debit note approved and journal entry created.']);
    } else {
        throw new Exception('Unknown action.');
    }
} catch (Exception $e) {
    echo json_encode(['ok' => false, 'msg' => $e->getMessage()]);
}