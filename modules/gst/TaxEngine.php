<?php
class TaxEngine {
    
    private $companyId;
    private $company;
    
    public function __construct($companyId = null) {
        $this->companyId = $companyId ?? Auth::companyId();
        $this->company = Database::fetchOne('SELECT * FROM companies WHERE id = ?', [$this->companyId]);
    }
    
    public function generateGSTR1(string $fromDate, string $toDate): array {
        $b2b = Database::fetchAll(
            "SELECT i.voucher_no as invoice_no, i.invoice_date, p.gstin as recipient_gstin, p.name as recipient_name,
                    i.taxable_amount, i.cgst_amount, i.sgst_amount, i.igst_amount
             FROM invoices i
             JOIN parties p ON p.id = i.party_id
             WHERE i.company_id = ? AND i.invoice_date BETWEEN ? AND ?
             LIMIT 100",
            [$this->companyId, $fromDate, $toDate]
        );
        
        return ['b2b' => $b2b, 'period' => ['from' => $fromDate, 'to' => $toDate]];
    }
    
    public function generateGSTR3B(int $year, int $month): array {
        $startDate = "$year-$month-01";
        $endDate = date('Y-m-t', strtotime($startDate));
        
        $outward = Database::fetchOne(
            "SELECT COALESCE(SUM(taxable_amount), 0) as taxable_value,
                    COALESCE(SUM(igst_amount), 0) as igst
             FROM invoices
             WHERE company_id = ? AND invoice_date BETWEEN ? AND ?",
            [$this->companyId, $startDate, $endDate]
        );
        
        return [
            'outward_taxable_value' => $outward['taxable_value'],
            'outward_igst' => $outward['igst'],
            'outward_cgst' => 0,
            'outward_sgst' => 0,
            'outward_cess' => 0,
            'itc_cgst' => 0,
            'itc_sgst' => 0,
            'itc_igst' => 0,
            'inward_taxable_value' => 0,
            'inward_igst' => 0
        ];
    }
}