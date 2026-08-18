<?php
/**
 * Employee.php — Phase 9 HR Module Model
 */
class Employee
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
        $where  = ['e.company_id = ?'];
        $params = [$companyId];

        if (!empty($filters['search'])) {
            $s       = '%' . $filters['search'] . '%';
            $where[] = '(e.name LIKE ? OR e.employee_code LIKE ? OR e.phone LIKE ? OR e.email LIKE ?)';
            $params  = array_merge($params, [$s, $s, $s, $s]);
        }
        if (!empty($filters['department_id'])) {
            $where[]  = 'e.department_id = ?';
            $params[] = (int)$filters['department_id'];
        }
        if (!empty($filters['designation_id'])) {
            $where[]  = 'e.designation_id = ?';
            $params[] = (int)$filters['designation_id'];
        }
        if (isset($filters['is_active']) && $filters['is_active'] !== '') {
            $where[]  = 'e.is_active = ?';
            $params[] = (int)$filters['is_active'];
        }
        if (!empty($filters['employment_type'])) {
            $where[]  = 'e.employment_type = ?';
            $params[] = $filters['employment_type'];
        }

        $whereStr = implode(' AND ', $where);
        $offset   = ($page - 1) * $perPage;

        $total = (int) Database::fetchOne(
            "SELECT COUNT(*) AS cnt FROM employees e WHERE $whereStr", $params
        )['cnt'];

        $rows = Database::fetchAll(
            "SELECT e.*,
                    d.name  AS department_name,
                    dg.name AS designation_name,
                    ss.name AS salary_structure_name
             FROM employees e
             LEFT JOIN departments    d  ON d.id  = e.department_id
             LEFT JOIN designations   dg ON dg.id = e.designation_id
             LEFT JOIN salary_structures ss ON ss.id = e.salary_structure_id
             WHERE $whereStr
             ORDER BY e.name ASC
             LIMIT $perPage OFFSET $offset",
            $params
        );

        return [
            'rows'        => $rows,
            'total'       => $total,
            'page'        => $page,
            'per_page'    => $perPage,
            'total_pages' => (int) ceil($total / $perPage),
        ];
    }

    // ---------------------------------------------------------------
    // FIND SINGLE
    // ---------------------------------------------------------------
    public static function find(int $id, int $companyId): ?array
    {
        return Database::fetchOne(
            "SELECT e.*,
                    d.name  AS department_name,
                    dg.name AS designation_name,
                    ss.name AS salary_structure_name,
                    b.name  AS branch_name,
                    ca.name AS account_name,
                    cc.name AS cost_centre_name
             FROM employees e
             LEFT JOIN departments      d  ON d.id  = e.department_id
             LEFT JOIN designations     dg ON dg.id = e.designation_id
             LEFT JOIN salary_structures ss ON ss.id = e.salary_structure_id
             LEFT JOIN branches         b  ON b.id  = e.branch_id
             LEFT JOIN chart_of_accounts ca ON ca.id = e.account_id
             LEFT JOIN cost_centres     cc ON cc.id = e.cost_centre_id
             WHERE e.id = ? AND e.company_id = ?",
            [$id, $companyId]
        );
    }

    // ---------------------------------------------------------------
    // CREATE
    // ---------------------------------------------------------------
    public static function create(array $data, int $companyId): int
    {
        if (empty($data['employee_code'])) {
            $max = Database::fetchOne(
                "SELECT MAX(CAST(REPLACE(employee_code,'EMP','') AS UNSIGNED)) AS mx
                 FROM employees WHERE company_id=? AND employee_code LIKE 'EMP%'",
                [$companyId]
            );
            $data['employee_code'] = 'EMP' . str_pad(($max['mx'] ?? 0) + 1, 4, '0', STR_PAD_LEFT);
        }

        return Database::execute(
            'INSERT INTO employees
             (company_id, branch_id, department_id, designation_id, employee_code,
              name, father_name, dob, gender, marital_status,
              email, phone, address, join_date, leave_date, employment_type,
              pan, aadhaar, pf_number, esi_number, uan,
              bank_name, bank_account_no, bank_ifsc,
              salary_structure_id, cost_centre_id, account_id, is_active)
             VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,1)',
            [
                $companyId,
                !empty($data['branch_id'])       ? (int)$data['branch_id']       : null,
                !empty($data['department_id'])   ? (int)$data['department_id']   : null,
                !empty($data['designation_id'])  ? (int)$data['designation_id']  : null,
                trim($data['employee_code']),
                trim($data['name']),
                $data['father_name']     ?? null,
                !empty($data['dob'])             ? $data['dob']                  : null,
                $data['gender']          ?? null,
                $data['marital_status']  ?? null,
                $data['email']           ?? null,
                $data['phone']           ?? null,
                $data['address']         ?? null,
                $data['join_date'],
                !empty($data['leave_date'])      ? $data['leave_date']           : null,
                $data['employment_type'] ?? 'full_time',
                $data['pan']             ?? null,
                $data['aadhaar']         ?? null,
                $data['pf_number']       ?? null,
                $data['esi_number']      ?? null,
                $data['uan']             ?? null,
                $data['bank_name']       ?? null,
                $data['bank_account_no'] ?? null,
                $data['bank_ifsc']       ?? null,
                !empty($data['salary_structure_id']) ? (int)$data['salary_structure_id'] : null,
                !empty($data['cost_centre_id'])  ? (int)$data['cost_centre_id']  : null,
                !empty($data['account_id'])      ? (int)$data['account_id']      : null,
            ]
        );
    }

    // ---------------------------------------------------------------
    // UPDATE
    // ---------------------------------------------------------------
    public static function update(int $id, array $data, int $companyId): void
    {
        Database::execute(
            'UPDATE employees SET
             branch_id=?, department_id=?, designation_id=?,
             name=?, father_name=?, dob=?, gender=?, marital_status=?,
             email=?, phone=?, address=?, join_date=?, leave_date=?, employment_type=?,
             pan=?, aadhaar=?, pf_number=?, esi_number=?, uan=?,
             bank_name=?, bank_account_no=?, bank_ifsc=?,
             salary_structure_id=?, cost_centre_id=?, account_id=?, is_active=?
             WHERE id=? AND company_id=?',
            [
                !empty($data['branch_id'])       ? (int)$data['branch_id']       : null,
                !empty($data['department_id'])   ? (int)$data['department_id']   : null,
                !empty($data['designation_id'])  ? (int)$data['designation_id']  : null,
                trim($data['name']),
                $data['father_name']     ?? null,
                !empty($data['dob'])             ? $data['dob']                  : null,
                $data['gender']          ?? null,
                $data['marital_status']  ?? null,
                $data['email']           ?? null,
                $data['phone']           ?? null,
                $data['address']         ?? null,
                $data['join_date'],
                !empty($data['leave_date'])      ? $data['leave_date']           : null,
                $data['employment_type'] ?? 'full_time',
                $data['pan']             ?? null,
                $data['aadhaar']         ?? null,
                $data['pf_number']       ?? null,
                $data['esi_number']      ?? null,
                $data['uan']             ?? null,
                $data['bank_name']       ?? null,
                $data['bank_account_no'] ?? null,
                $data['bank_ifsc']       ?? null,
                !empty($data['salary_structure_id']) ? (int)$data['salary_structure_id'] : null,
                !empty($data['cost_centre_id'])  ? (int)$data['cost_centre_id']  : null,
                !empty($data['account_id'])      ? (int)$data['account_id']      : null,
                (int)($data['is_active'] ?? 1),
                $id, $companyId,
            ]
        );
    }

    // ---------------------------------------------------------------
    // DEPARTMENTS & DESIGNATIONS helpers
    // ---------------------------------------------------------------
    public static function getDepartments(int $companyId): array
    {
        return Database::fetchAll(
            'SELECT d.*, COUNT(e.id) AS emp_count
             FROM departments d
             LEFT JOIN employees e ON e.department_id=d.id AND e.company_id=d.company_id AND e.is_active=1
             WHERE d.company_id=? GROUP BY d.id ORDER BY d.name',
            [$companyId]
        );
    }

    public static function getDesignations(int $companyId): array
    {
        return Database::fetchAll(
            'SELECT * FROM designations WHERE company_id=? ORDER BY name',
            [$companyId]
        );
    }

    public static function createDepartment(string $name, int $companyId): int
    {
        return Database::execute(
            'INSERT INTO departments (company_id, name) VALUES (?,?)',
            [$companyId, trim($name)]
        );
    }

    public static function createDesignation(string $name, int $companyId): int
    {
        return Database::execute(
            'INSERT INTO designations (company_id, name) VALUES (?,?)',
            [$companyId, trim($name)]
        );
    }

    // ---------------------------------------------------------------
    // DASHBOARD STATS
    // ---------------------------------------------------------------
    public static function getDashboardStats(int $companyId): array
    {
        $total = (int)Database::fetchOne('SELECT COUNT(*) AS c FROM employees WHERE company_id=? AND is_active=1', [$companyId])['c'];
        $new30 = (int)Database::fetchOne('SELECT COUNT(*) AS c FROM employees WHERE company_id=? AND join_date >= DATE_SUB(CURDATE(),INTERVAL 30 DAY)', [$companyId])['c'];
        $probation = (int)Database::fetchOne("SELECT COUNT(*) AS c FROM employees WHERE company_id=? AND employment_type='probation' AND is_active=1", [$companyId])['c'];
        $depts = (int)Database::fetchOne('SELECT COUNT(*) AS c FROM departments WHERE company_id=?', [$companyId])['c'];
        return compact('total', 'new30', 'probation', 'depts');
    }
}
