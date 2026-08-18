<?php
/**
 * Payroll.php — Phase 9 Payroll Engine
 * Handles: Salary computation, PF, ESI, TDS, LOP, journal posting
 */
class Payroll
{
    // ---------------------------------------------------------------
    // STATUTORY CONFIG
    // ---------------------------------------------------------------
    public static function getStatutoryConfig(int $companyId): array
    {
        $cfg = Database::fetchOne(
            'SELECT * FROM statutory_configs WHERE company_id=?', [$companyId]
        );
        return $cfg ?: [
            'pf_employee_rate'   => 12.00,
            'pf_employer_rate'   => 12.00,
            'pf_wage_ceiling'    => 15000.00,
            'esi_employee_rate'  => 0.75,
            'esi_employer_rate'  => 3.25,
            'esi_wage_ceiling'   => 21000.00,
            'standard_working_days' => 26,
            'overtime_rate_multiplier' => 1.5,
        ];
    }

    // ---------------------------------------------------------------
    // GET SALARY STRUCTURE COMPONENTS for an employee
    // Returns merged: structure defaults + employee overrides
    // ---------------------------------------------------------------
    public static function getEmployeeComponents(
        int    $employeeId,
        int    $companyId,
        string $forDate
    ): array {
        $emp = Database::fetchOne(
            'SELECT salary_structure_id FROM employees WHERE id=? AND company_id=?',
            [$employeeId, $companyId]
        );
        if (!$emp || !$emp['salary_structure_id']) return [];

        $ssId = $emp['salary_structure_id'];

        // Base structure components
        $components = Database::fetchAll(
            'SELECT sc.*, ssc.monthly_amount AS structure_amount, ssc.sequence
             FROM salary_structure_components ssc
             JOIN salary_components sc ON sc.id = ssc.component_id
             WHERE ssc.salary_structure_id=? AND sc.is_active=1
             ORDER BY ssc.sequence ASC, sc.component_type ASC',
            [$ssId]
        );

        // Employee overrides (effective for the given date)
        $overrides = Database::fetchAll(
            'SELECT component_id, monthly_amount FROM employee_salary_overrides
             WHERE employee_id=? AND effective_from<=?
               AND (effective_to IS NULL OR effective_to>=?)
             ORDER BY effective_from DESC',
            [$employeeId, $forDate, $forDate]
        );
        $overrideMap = [];
        foreach ($overrides as $o) {
            $overrideMap[$o['component_id']] = (float)$o['monthly_amount'];
        }

        // Apply overrides
        foreach ($components as &$comp) {
            if (isset($overrideMap[$comp['id']])) {
                $comp['monthly_amount'] = $overrideMap[$comp['id']];
            } else {
                $comp['monthly_amount'] = (float)$comp['structure_amount'];
            }
        }
        unset($comp);

        return $components;
    }

    // ---------------------------------------------------------------
    // COMPUTE SALARY for one employee for one payroll run
    // ---------------------------------------------------------------
    public static function computeEmployeeSalary(
        int   $employeeId,
        int   $companyId,
        int   $payrollRunId,
        float $presentDays,
        float $workingDays,
        float $overtimeHrs = 0
    ): array {
        $stat     = self::getStatutoryConfig($companyId);
        $run      = Database::fetchOne('SELECT * FROM payroll_runs WHERE id=?', [$payrollRunId]);
        $emp      = Database::fetchOne('SELECT * FROM employees WHERE id=?', [$employeeId]);
        $forDate  = $run['to_date'];
        $comps    = self::getEmployeeComponents($employeeId, $companyId, $forDate);

        $lopDays  = max(0, $workingDays - $presentDays);
        $lopFactor= $workingDays > 0 ? ($presentDays / $workingDays) : 0;

        // ── STEP 1: Compute earnings ──────────────────────────────
        $earningMap = [];  // code => amount (monthly, before LOP)
        $basic      = 0.0;
        $gross      = 0.0;

        foreach ($comps as $comp) {
            if ($comp['component_type'] !== 'earning') continue;
            $amount = 0.0;

            if ($comp['calc_type'] === 'fixed') {
                $amount = (float)$comp['monthly_amount'];
            } elseif ($comp['calc_type'] === 'percentage') {
                $basis = strtoupper($comp['calc_basis'] ?? '');
                $base  = match($basis) {
                    'BASIC' => $earningMap['BASIC'] ?? 0,
                    'GROSS' => $gross,
                    default => 0,
                };
                $amount = $base * (float)$comp['value'] / 100;
            } elseif ($comp['calc_type'] === 'formula' && $comp['code'] === 'OT') {
                // Overtime: hourly rate × OT hrs × multiplier
                $basicAmt   = $earningMap['BASIC'] ?? 0;
                $hourlyRate = $basicAmt / ($workingDays * 8);  // 8 hours/day
                $amount     = $hourlyRate * $overtimeHrs * (float)$stat['overtime_rate_multiplier'];
            }

            $earningMap[$comp['code']] = $amount;
            if ($comp['code'] === 'BASIC') $basic = $amount;
            $gross += $amount;
        }

        // Apply LOP proportionally to all earnings
        $lopDeductionTotal = 0.0;
        if ($lopFactor < 1 && $workingDays > 0) {
            foreach ($earningMap as $code => $amount) {
                if ($code === 'OT') continue; // OT is actual worked hours
                $actualAmount     = $amount * $lopFactor;
                $lopDeductionTotal+= $amount - $actualAmount;
                $earningMap[$code] = $actualAmount;
            }
            $basic = $earningMap['BASIC'] ?? 0;
            $gross = array_sum($earningMap);
        }

        // ── STEP 2: PF Computation ────────────────────────────────
        $pfWage   = min($basic, (float)$stat['pf_wage_ceiling']);
        $pfEmp    = $pfWage * (float)$stat['pf_employee_rate'] / 100;
        $pfEr     = $pfWage * (float)$stat['pf_employer_rate'] / 100;

        // ── STEP 3: ESI Computation ───────────────────────────────
        $esiEmp = 0.0;
        $esiEr  = 0.0;
        if ($gross <= (float)$stat['esi_wage_ceiling']) {
            $esiEmp = $gross * (float)$stat['esi_employee_rate'] / 100;
            $esiEr  = $gross * (float)$stat['esi_employer_rate'] / 100;
        }

        // ── STEP 4: TDS Computation (simplified monthly) ──────────
        $tds = self::computeTDS($companyId, $employeeId, $gross, $pfEmp);

        // ── STEP 5: Professional Tax (example: ₹200 if gross > 15000) ──
        $pt = ($gross > 15000) ? 200.0 : ($gross > 10000 ? 150.0 : 0.0);

        // ── STEP 6: Deductions ────────────────────────────────────
        $totalDeductions = $pfEmp + $esiEmp + $tds + $pt + $lopDeductionTotal;
        $netSalary       = $gross - $totalDeductions;

        // ── STEP 7: Build component detail array ──────────────────
        $componentDetails = [];
        foreach ($comps as $comp) {
            $code   = $comp['code'];
            $amount = 0.0;

            if ($comp['component_type'] === 'earning') {
                $amount = $earningMap[$code] ?? 0;
            } elseif ($comp['component_type'] === 'deduction') {
                $amount = match($code) {
                    'PF_EMP' => $pfEmp,
                    'ESI_EMP'=> $esiEmp,
                    'TDS'    => $tds,
                    'PT'     => $pt,
                    'LOP'    => $lopDeductionTotal,
                    default  => 0,
                };
            } elseif ($comp['component_type'] === 'employer_contribution') {
                $amount = match($code) {
                    'PF_ER'  => $pfEr,
                    'ESI_ER' => $esiEr,
                    default  => 0,
                };
            }

            $componentDetails[] = [
                'component_id'   => $comp['id'],
                'component_name' => $comp['name'],
                'component_code' => $comp['code'],
                'component_type' => $comp['component_type'],
                'amount'         => round($amount, 2),
            ];
        }

        return [
            'employee_id'     => $employeeId,
            'payroll_run_id'  => $payrollRunId,
            'working_days'    => $workingDays,
            'present_days'    => $presentDays,
            'loss_of_pay_days'=> $lopDays,
            'overtime_hrs'    => $overtimeHrs,
            'gross_salary'    => round($gross, 2),
            'total_deductions'=> round($totalDeductions, 2),
            'net_salary'      => round($netSalary, 2),
            'pf_employee'     => round($pfEmp, 2),
            'esi_employee'    => round($esiEmp, 2),
            'tds_amount'      => round($tds, 2),
            'pf_employer'     => round($pfEr, 2),
            'esi_employer'    => round($esiEr, 2),
            'components'      => $componentDetails,
            'earning_breakup' => $earningMap,
        ];
    }

    // ---------------------------------------------------------------
    // TDS COMPUTATION (simplified monthly estimate)
    // ---------------------------------------------------------------
    public static function computeTDS(
        int   $companyId,
        int   $employeeId,
        float $monthlyGross,
        float $pfDeduction
    ): float {
        $annualGross = $monthlyGross * 12;
        $annualPF    = $pfDeduction  * 12;

        // Standard deduction (India): ₹50,000
        $stdDeduction   = 50000;
        $taxableIncome  = max(0, $annualGross - $annualPF - $stdDeduction);

        // Get TDS slabs
        $slabs = Database::fetchAll(
            "SELECT * FROM tds_slabs WHERE company_id=? AND regime='new' ORDER BY from_amount ASC",
            [$companyId]
        );

        if (empty($slabs)) {
            // Default new regime slabs
            $slabs = [
                ['from_amount'=>0,       'to_amount'=>300000,  'rate'=>0],
                ['from_amount'=>300000,  'to_amount'=>600000,  'rate'=>5],
                ['from_amount'=>600000,  'to_amount'=>900000,  'rate'=>10],
                ['from_amount'=>900000,  'to_amount'=>1200000, 'rate'=>15],
                ['from_amount'=>1200000, 'to_amount'=>1500000, 'rate'=>20],
                ['from_amount'=>1500000, 'to_amount'=>null,    'rate'=>30],
            ];
        }

        $annualTax = 0.0;
        foreach ($slabs as $slab) {
            $from = (float)$slab['from_amount'];
            $to   = $slab['to_amount'] !== null ? (float)$slab['to_amount'] : PHP_FLOAT_MAX;
            $rate = (float)$slab['rate'];

            if ($taxableIncome <= $from) break;
            $slabAmount = min($taxableIncome, $to) - $from;
            $annualTax += $slabAmount * $rate / 100;
        }

        // Rebate u/s 87A: no tax if taxable income ≤ 7L (new regime)
        if ($taxableIncome <= 700000) $annualTax = 0;

        // Add 4% health & education cess
        $annualTax *= 1.04;

        return round($annualTax / 12, 2);
    }

    // ---------------------------------------------------------------
    // CREATE PAYROLL RUN
    // ---------------------------------------------------------------
    public static function createRun(array $data, int $companyId): int
    {
        // Check for duplicate
        $exists = Database::fetchOne(
            'SELECT id FROM payroll_runs WHERE company_id=? AND pay_month=? AND pay_year=? AND status!="draft"',
            [$companyId, (int)$data['pay_month'], (int)$data['pay_year']]
        );
        if ($exists) throw new Exception('A payroll run already exists for this month.');

        $fy    = Company::getActiveFiscalYear($companyId);
        $vNo   = Company::nextVoucherNo('PR', $companyId, Auth::branchId());

        return Database::execute(
            'INSERT INTO payroll_runs
             (company_id, branch_id, pay_month, pay_year, from_date, to_date,
              status, created_by)
             VALUES (?,?,?,?,?,?,?,?)',
            [
                $companyId,
                Auth::branchId(),
                (int)$data['pay_month'],
                (int)$data['pay_year'],
                $data['from_date'],
                $data['to_date'],
                'draft',
                Auth::id(),
            ]
        );
    }

    // ---------------------------------------------------------------
    // PROCESS PAYROLL RUN (compute all employees)
    // ---------------------------------------------------------------
    public static function processRun(int $runId, int $companyId): array
    {
        $run = Database::fetchOne(
            'SELECT * FROM payroll_runs WHERE id=? AND company_id=?', [$runId, $companyId]
        );
        if (!$run) throw new Exception('Payroll run not found.');
        if ($run['status'] === 'paid') throw new Exception('Cannot reprocess a paid payroll.');

        $stat = self::getStatutoryConfig($companyId);
        $stdDays = (float)$stat['standard_working_days'];

        // Get all active employees
        $employees = Database::fetchAll(
            'SELECT id FROM employees WHERE company_id=? AND is_active=1 AND salary_structure_id IS NOT NULL',
            [$companyId]
        );

        if (empty($employees)) throw new Exception('No employees with salary structures found.');

        Database::beginTransaction();
        try {
            // Remove existing details for this run
            $existingDetails = Database::fetchAll(
                'SELECT id FROM payroll_details WHERE payroll_run_id=?', [$runId]
            );
            foreach ($existingDetails as $ed) {
                Database::execute('DELETE FROM payroll_component_details WHERE payroll_detail_id=?', [$ed['id']]);
            }
            Database::execute('DELETE FROM payroll_details WHERE payroll_run_id=?', [$runId]);

            $totalGross = $totalDed = $totalNet = 0.0;
            $results    = [];

            foreach ($employees as $emp) {
                $empId = $emp['id'];

                // Get attendance for this period
                $attRow = Database::fetchOne(
                    "SELECT
                        COUNT(*) AS total_days,
                        SUM(CASE WHEN status='present' THEN 1 WHEN status='half_day' THEN 0.5 ELSE 0 END) AS present_cnt,
                        SUM(CASE WHEN status='leave' AND lt.is_paid=1 THEN 1 ELSE 0 END) AS paid_leave_cnt,
                        SUM(overtime_hrs) AS ot_hrs
                     FROM attendance a
                     LEFT JOIN leave_applications la ON la.employee_id=a.employee_id
                          AND la.from_date<=a.att_date AND la.to_date>=a.att_date
                          AND la.status='approved'
                     LEFT JOIN leave_types lt ON lt.id=la.leave_type_id
                     WHERE a.company_id=? AND a.employee_id=?
                       AND a.att_date BETWEEN ? AND ?
                       AND a.status NOT IN ('weekly_off','holiday')",
                    [$companyId, $empId, $run['from_date'], $run['to_date']]
                );

                $presentDays  = (float)($attRow['present_cnt']   ?? $stdDays);
                $paidLeaveDays= (float)($attRow['paid_leave_cnt'] ?? 0);
                $effectiveDays= $presentDays + $paidLeaveDays;
                $otHrs        = (float)($attRow['ot_hrs'] ?? 0);

                $computed = self::computeEmployeeSalary(
                    $empId, $companyId, $runId,
                    $effectiveDays, $stdDays, $otHrs
                );

                // Insert payroll detail
                $detailId = Database::execute(
                    'INSERT INTO payroll_details
                     (payroll_run_id, employee_id, working_days, present_days,
                      loss_of_pay_days, overtime_hrs,
                      gross_salary, total_deductions, net_salary,
                      pf_employee, esi_employee, tds_amount, pf_employer, esi_employer)
                     VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
                    [
                        $runId, $empId,
                        $stdDays, $effectiveDays,
                        $computed['loss_of_pay_days'],
                        $otHrs,
                        $computed['gross_salary'],
                        $computed['total_deductions'],
                        $computed['net_salary'],
                        $computed['pf_employee'],
                        $computed['esi_employee'],
                        $computed['tds_amount'],
                        $computed['pf_employer'],
                        $computed['esi_employer'],
                    ]
                );

                // Insert component details
                foreach ($computed['components'] as $cd) {
                    if ($cd['amount'] <= 0) continue;
                    Database::execute(
                        'INSERT INTO payroll_component_details (payroll_detail_id, component_id, amount)
                         VALUES (?,?,?)',
                        [$detailId, $cd['component_id'], $cd['amount']]
                    );
                }

                $totalGross += $computed['gross_salary'];
                $totalDed   += $computed['total_deductions'];
                $totalNet   += $computed['net_salary'];
                $results[]   = array_merge($computed, ['detail_id' => $detailId]);
            }

            // Update run totals
            Database::execute(
                'UPDATE payroll_runs SET status="processed", total_gross=?, total_deductions=?, total_net=?
                 WHERE id=?',
                [$totalGross, $totalDed, $totalNet, $runId]
            );

            Database::commit();
            return ['processed' => count($results), 'total_gross' => $totalGross,
                    'total_net' => $totalNet, 'results' => $results];

        } catch (Throwable $e) {
            Database::rollBack();
            throw $e;
        }
    }

    // ---------------------------------------------------------------
    // APPROVE & POST JOURNAL
    // ---------------------------------------------------------------
    public static function approveRun(int $runId, int $companyId): void
    {
        $run = Database::fetchOne(
            'SELECT * FROM payroll_runs WHERE id=? AND company_id=?', [$runId, $companyId]
        );
        if (!$run) throw new Exception('Run not found.');
        if ($run['status'] !== 'processed') throw new Exception('Only processed payrolls can be approved.');

        $stat = self::getStatutoryConfig($companyId);
        $fy   = Company::getActiveFiscalYear($companyId);
        $period = date('M Y', mktime(0,0,0,$run['pay_month'],1,$run['pay_year']));

        // Fetch account IDs from statutory config
        $salExpAcc = $stat['salary_expense_account_id'] ?? null;
        $salPayAcc = $stat['salary_payable_account_id'] ?? null;
        $pfAcc     = $stat['pf_account_id']             ?? null;
        $esiAcc    = $stat['esi_account_id']            ?? null;
        $tdsAcc    = $stat['tds_account_id']            ?? null;
        $pfErExpAcc= $stat['pf_employer_expense_account_id'] ?? null;
        $esiErExpAcc=$stat['esi_employer_expense_account_id']?? null;

        Database::beginTransaction();
        try {
            $details = Database::fetchAll(
                'SELECT * FROM payroll_details WHERE payroll_run_id=?', [$runId]
            );

            $totalGross   = (float)$run['total_gross'];
            $totalPfEmp   = array_sum(array_column($details, 'pf_employee'));
            $totalEsiEmp  = array_sum(array_column($details, 'esi_employee'));
            $totalTds     = array_sum(array_column($details, 'tds_amount'));
            $totalPfEr    = array_sum(array_column($details, 'pf_employer'));
            $totalEsiEr   = array_sum(array_column($details, 'esi_employer'));
            $totalNet     = (float)$run['total_net'];

            $jeLines = [];

            // DR Salary Expense (gross)
            if ($salExpAcc) {
                $jeLines[] = ['account_id'=>$salExpAcc, 'dr'=>$totalGross, 'cr'=>0,
                              'narration'=>"Salary expense — $period"];
            }

            // CR Salary Payable (net)
            if ($salPayAcc) {
                $jeLines[] = ['account_id'=>$salPayAcc, 'dr'=>0, 'cr'=>$totalNet,
                              'narration'=>"Net salary payable — $period"];
            }

            // CR PF Employee (deducted from salary)
            if ($pfAcc && $totalPfEmp > 0) {
                $jeLines[] = ['account_id'=>$pfAcc, 'dr'=>0, 'cr'=>$totalPfEmp,
                              'narration'=>"PF employee deduction — $period"];
            }

            // CR ESI Employee
            if ($esiAcc && $totalEsiEmp > 0) {
                $jeLines[] = ['account_id'=>$esiAcc, 'dr'=>0, 'cr'=>$totalEsiEmp,
                              'narration'=>"ESI employee deduction — $period"];
            }

            // CR TDS
            if ($tdsAcc && $totalTds > 0) {
                $jeLines[] = ['account_id'=>$tdsAcc, 'dr'=>0, 'cr'=>$totalTds,
                              'narration'=>"TDS deduction — $period"];
            }

            // Employer PF contribution
            if ($pfErExpAcc && $pfAcc && $totalPfEr > 0) {
                $jeLines[] = ['account_id'=>$pfErExpAcc, 'dr'=>$totalPfEr, 'cr'=>0,
                              'narration'=>"PF employer contribution — $period"];
                $jeLines[] = ['account_id'=>$pfAcc, 'dr'=>0, 'cr'=>$totalPfEr,
                              'narration'=>"PF employer payable — $period"];
            }

            // Employer ESI contribution
            if ($esiErExpAcc && $esiAcc && $totalEsiEr > 0) {
                $jeLines[] = ['account_id'=>$esiErExpAcc, 'dr'=>$totalEsiEr, 'cr'=>0,
                              'narration'=>"ESI employer contribution — $period"];
                $jeLines[] = ['account_id'=>$esiAcc, 'dr'=>0, 'cr'=>$totalEsiEr,
                              'narration'=>"ESI employer payable — $period"];
            }

            if (!empty($jeLines)) {
                $totalDr = array_sum(array_column($jeLines, 'dr'));
                $totalCr = array_sum(array_column($jeLines, 'cr'));
                $payDate = date('Y-m-t', mktime(0,0,0,$run['pay_month'],1,$run['pay_year']));

                $jeId = Database::execute(
                    'INSERT INTO journal_entries
                     (company_id, fiscal_year_id, voucher_no, voucher_type, entry_date,
                      narration, total_debit, total_credit, status, created_by)
                     VALUES (?,?,?,?,?,?,?,?,?,?)',
                    [$companyId, $fy['id'], 'PR-'.$runId, 'PR', $payDate,
                     "Payroll — $period", $totalDr, $totalCr, 'posted', Auth::id()]
                );

                foreach ($jeLines as $i => $jl) {
                    Database::execute(
                        'INSERT INTO journal_lines (journal_entry_id, account_id, dr_amount, cr_amount, narration, line_order)
                         VALUES (?,?,?,?,?,?)',
                        [$jeId, $jl['account_id'], $jl['dr'], $jl['cr'], $jl['narration'], $i]
                    );
                }

                Database::execute(
                    'UPDATE payroll_runs SET status="approved", journal_entry_id=? WHERE id=?',
                    [$jeId, $runId]
                );
            } else {
                Database::execute('UPDATE payroll_runs SET status="approved" WHERE id=?', [$runId]);
            }

            Database::commit();
        } catch (Throwable $e) {
            Database::rollBack();
            throw $e;
        }
    }

    // ---------------------------------------------------------------
    // MARK AS PAID
    // ---------------------------------------------------------------
    public static function markPaid(int $runId, int $companyId): void
    {
        Database::execute(
            'UPDATE payroll_runs SET status="paid" WHERE id=? AND company_id=? AND status="approved"',
            [$runId, $companyId]
        );
        Database::execute(
            'UPDATE payroll_details SET is_paid=1, payment_date=CURDATE() WHERE payroll_run_id=?',
            [$runId]
        );
    }

    // ---------------------------------------------------------------
    // SALARY STRUCTURES CRUD
    // ---------------------------------------------------------------
    public static function getStructures(int $companyId): array
    {
        return Database::fetchAll(
            'SELECT ss.*,
                    COUNT(ssc.id) AS component_count,
                    COUNT(e.id)   AS employee_count
             FROM salary_structures ss
             LEFT JOIN salary_structure_components ssc ON ssc.salary_structure_id=ss.id
             LEFT JOIN employees e ON e.salary_structure_id=ss.id AND e.is_active=1
             WHERE ss.company_id=?
             GROUP BY ss.id ORDER BY ss.name',
            [$companyId]
        );
    }

    public static function getStructureComponents(int $structId): array
    {
        return Database::fetchAll(
            'SELECT ssc.*, sc.name AS component_name, sc.code AS component_code,
                    sc.component_type, sc.calc_type, sc.calc_basis, sc.value AS default_value
             FROM salary_structure_components ssc
             JOIN salary_components sc ON sc.id=ssc.component_id
             WHERE ssc.salary_structure_id=?
             ORDER BY ssc.sequence ASC',
            [$structId]
        );
    }

    public static function saveStructureComponents(int $structId, array $items): void
    {
        Database::execute('DELETE FROM salary_structure_components WHERE salary_structure_id=?', [$structId]);
        foreach ($items as $i => $item) {
            if (empty($item['component_id'])) continue;
            Database::execute(
                'INSERT INTO salary_structure_components (salary_structure_id, component_id, monthly_amount, sequence)
                 VALUES (?,?,?,?)',
                [$structId, (int)$item['component_id'], (float)($item['monthly_amount'] ?? 0), $i]
            );
        }
    }
}
