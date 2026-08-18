<!-- ================================================================
     PHASE 9 — HR & PAYROLL SIDEBAR ADDITIONS
     Paste into templates/header.php after the Inventory nav section
     ================================================================ -->

    <li class="nav-section">HR & Payroll</li>
    <li class="nav-item">
        <a href="<?= BASE_URL ?>modules/hr/dashboard.php"
           class="<?= str_contains($_SERVER['PHP_SELF']??'','hr/dashboard')?'active':'' ?>">
            <i class="fas fa-users-gear"></i> HR Dashboard
        </a>
    </li>
    <li class="nav-item">
        <div class="nav-toggle-btn <?= str_contains($_SERVER['PHP_SELF']??'','modules/hr')
                                     && !str_contains($_SERVER['PHP_SELF']??'','dashboard')?'open':'' ?>"
             onclick="toggleMenu(this,'hrMenu')">
            <i class="fas fa-users"></i> Employees
            <i class="fas fa-chevron-down chevron"></i>
        </div>
        <ul class="nav-sub" id="hrMenu"
            style="<?= (str_contains($_SERVER['PHP_SELF']??'','modules/hr')
                       && !str_contains($_SERVER['PHP_SELF']??'','dashboard'))
                       ?'':'display:none' ?>">
            <li class="nav-item">
                <a href="<?= BASE_URL ?>modules/hr/employees/index.php"
                   class="<?= str_contains($_SERVER['PHP_SELF']??'','hr/employees')?'active':'' ?>">
                    <i class="fas fa-id-card"></i> Employee Master
                </a>
            </li>
            <li class="nav-item">
                <a href="<?= BASE_URL ?>modules/hr/departments/index.php"
                   class="<?= str_contains($_SERVER['PHP_SELF']??'','hr/departments')?'active':'' ?>">
                    <i class="fas fa-building"></i> Departments
                </a>
            </li>
        </ul>
    </li>
    <li class="nav-item">
        <a href="<?= BASE_URL ?>modules/attendance_mgmt/attendance.php"
           class="<?= str_contains($_SERVER['PHP_SELF']??'','attendance_mgmt')?'active':'' ?>">
            <i class="fas fa-calendar-check"></i> Attendance
        </a>
    </li>
    <li class="nav-item">
        <a href="<?= BASE_URL ?>modules/hr/leaves/index.php"
           class="<?= str_contains($_SERVER['PHP_SELF']??'','hr/leaves')?'active':'' ?>">
            <i class="fas fa-umbrella-beach"></i> Leave Management
        </a>
    </li>
    <li class="nav-item">
        <div class="nav-toggle-btn <?= str_contains($_SERVER['PHP_SELF']??'','modules/payroll')?'open':'' ?>"
             onclick="toggleMenu(this,'payrollMenu')">
            <i class="fas fa-money-bill-wave"></i> Payroll
            <i class="fas fa-chevron-down chevron"></i>
        </div>
        <ul class="nav-sub" id="payrollMenu"
            style="<?= str_contains($_SERVER['PHP_SELF']??'','modules/payroll')?'':'display:none' ?>">
            <li class="nav-item">
                <a href="<?= BASE_URL ?>modules/payroll/payroll_run.php"
                   class="<?= str_contains($_SERVER['PHP_SELF']??'','payroll_run')?'active':'' ?>">
                    <i class="fas fa-play"></i> Payroll Runs
                </a>
            </li>
            <li class="nav-item">
                <a href="<?= BASE_URL ?>modules/payroll/salary_structure.php"
                   class="<?= str_contains($_SERVER['PHP_SELF']??'','salary_structure')?'active':'' ?>">
                    <i class="fas fa-layer-group"></i> Salary Structures
                </a>
            </li>
            <li class="nav-item">
                <a href="<?= BASE_URL ?>modules/payroll/salary_components.php"
                   class="<?= str_contains($_SERVER['PHP_SELF']??'','salary_components')?'active':'' ?>">
                    <i class="fas fa-list"></i> Salary Components
                </a>
            </li>
            <li class="nav-item">
                <a href="<?= BASE_URL ?>modules/payroll/statutory_settings.php"
                   class="<?= str_contains($_SERVER['PHP_SELF']??'','statutory_settings')?'active':'' ?>">
                    <i class="fas fa-shield-halved"></i> Statutory Settings
                </a>
            </li>
        </ul>
    </li>
