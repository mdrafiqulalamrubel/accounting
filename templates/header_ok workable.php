<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= htmlspecialchars($pageTitle ?? APP_NAME) ?> — <?= APP_NAME ?></title>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<style>
:root{--sw:280px;--th:54px;--pri:#2563EB;--pri-dk:#1D4ED8;--sbg:#0F172A}
*{box-sizing:border-box}
body{margin:0;font-family:'Segoe UI',system-ui,sans-serif;background:#F1F5F9;font-size:14px}
.sidebar{position:fixed;top:0;left:0;width:var(--sw);height:100vh;background:var(--sbg);overflow-y:auto;z-index:200;scrollbar-width:thin;scrollbar-color:#334155 transparent}
.sidebar::-webkit-scrollbar{width:4px}.sidebar::-webkit-scrollbar-thumb{background:#334155;border-radius:2px}
.s-brand{display:flex;align-items:center;gap:10px;padding:14px 18px;color:#fff;font-size:15px;font-weight:700;border-bottom:1px solid rgba(255,255,255,.07);text-decoration:none}
.s-brand i{color:#60A5FA;font-size:20px}
.nav-item{list-style:none}
.nav-item>a{display:flex;align-items:center;gap:9px;padding:8px 18px;color:rgba(255,255,255,.65);text-decoration:none;border-radius:6px;margin:1px 8px;font-size:13px;transition:all .15s}
.nav-item>a:hover,.nav-item>a.active{background:rgba(255,255,255,.08);color:#fff}
.nav-item>a.active{background:var(--pri)}
.nav-item>a i{width:22px;text-align:center}
.nav-sub{padding:0;margin:0;list-style:none;display:none}
.nav-sub .nav-item>a{padding:6px 18px 6px 45px;font-size:12px;margin:0 8px}
.nav-sub .nav-item>a i{width:20px;font-size:11px}
.nav-header{display:flex;align-items:center;gap:9px;padding:10px 18px;color:rgba(255,255,255,.65);cursor:pointer;border-radius:6px;margin:2px 8px;font-size:13px;transition:all .15s}
.nav-header:hover{background:rgba(255,255,255,.08);color:#fff}
.nav-header i:first-child{width:22px;text-align:center}
.nav-header .chevron{margin-left:auto;font-size:10px;transition:transform .2s}
.nav-header.open .chevron{transform:rotate(90deg)}
.section-divider{padding:12px 18px 4px;font-size:10px;text-transform:uppercase;letter-spacing:1px;color:rgba(255,255,255,.3);font-weight:600}
.topbar{position:fixed;top:0;left:var(--sw);right:0;height:var(--th);background:#fff;border-bottom:1px solid #E2E8F0;display:flex;align-items:center;justify-content:space-between;padding:0 24px;z-index:100}
.topbar-title{font-size:15px;font-weight:600;color:#0F172A}
.topbar-right{display:flex;align-items:center;gap:14px}
.main{margin-left:var(--sw);margin-top:var(--th);padding:24px;min-height:calc(100vh - var(--th))}
.page-header{display:flex;align-items:center;justify-content:space-between;margin-bottom:20px}
.page-header h1{font-size:20px;font-weight:600;color:#0F172A;margin:0}
.card{border:1px solid #E2E8F0;border-radius:10px;box-shadow:0 1px 3px rgba(0,0,0,.04)}
.card-header{background:#F8FAFC;border-bottom:1px solid #E2E8F0;padding:12px 16px}
.btn-primary{background:var(--pri);border-color:var(--pri)}
.btn-primary:hover{background:var(--pri-dk);border-color:var(--pri-dk)}
.btn-xs{padding:2px 8px;font-size:12px}
@media print{.sidebar,.topbar,.no-print{display:none!important}.main{margin:0;padding:12px}}
</style>
</head>
<body>

<div class="sidebar">
  <a href="<?= BASE_URL ?>index.php" class="s-brand">
    <i class="fas fa-calculator"></i>
    <span><?= APP_NAME ?></span>
  </a>
  
  <ul class="nav flex-column mt-1" style="padding:0;margin:0">
  <?php
  $cur = $_SERVER['PHP_SELF'] ?? '';
  function isActive(string $cur, string $path): string { 
      return str_contains($cur, $path) ? 'active' : ''; 
  }
  function isSectionOpen(string $cur, array $paths): bool {
      foreach ($paths as $path) {
          if (str_contains($cur, $path)) return true;
      }
      return false;
  }
  ?>
  
  <!-- ==================== DASHBOARD & MAIN ==================== -->
  <div class="section-divider">MAIN</div>
  <li class="nav-item">
    <a href="<?= BASE_URL ?>index.php" class="<?= basename($cur)==='index.php'&&!str_contains($cur,'/modules/')?'active':'' ?>">
      <i class="fas fa-gauge-high"></i> Dashboard
    </a>
  </li>
  <li class="nav-item">
    <a href="<?= BASE_URL ?>modules/mis/dashboard.php" class="<?= isActive($cur,'mis/dashboard') ?>">
      <i class="fas fa-chart-pie"></i> MIS Dashboard
    </a>
  </li>

  <!-- ==================== ACCOUNTS ==================== -->
  <div class="section-divider">ACCOUNTS</div>
  <li class="nav-item">
    <div class="nav-header <?= isSectionOpen($cur, ['accounts', 'journal', 'ledger', 'budget']) ? 'open' : '' ?>" onclick="toggleSection(this)">
      <i class="fas fa-book"></i> <span>Accounts</span>
      <i class="fas fa-chevron-right chevron"></i>
    </div>
    <ul class="nav-sub" style="display: <?= isSectionOpen($cur, ['accounts', 'journal', 'ledger', 'budget']) ? 'block' : 'none' ?>">
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/accounts/index.php"><i class="fas fa-sitemap"></i> Chart of Accounts</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/journal/index.php"><i class="fas fa-book-open"></i> Journal Entries</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/ledger/index.php"><i class="fas fa-book"></i> Ledger Books</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/budget/index.php"><i class="fas fa-chart-line"></i> Budgeting</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/cost_centre/index.php"><i class="fas fa-diagram-project"></i> Cost Centre</a></li>
    </ul>
  </li>

  <!-- ==================== BOOKS ==================== -->
  <div class="section-divider">BOOKS</div>
  <li class="nav-item">
    <div class="nav-header <?= isSectionOpen($cur, ['cashbook', 'bankbook']) ? 'open' : '' ?>" onclick="toggleSection(this)">
      <i class="fas fa-layer-group"></i> <span>Books</span>
      <i class="fas fa-chevron-right chevron"></i>
    </div>
    <ul class="nav-sub" style="display: <?= isSectionOpen($cur, ['cashbook', 'bankbook']) ? 'block' : 'none' ?>">
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/cashbook/index.php"><i class="fas fa-money-bill-wave"></i> Cash Book</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/bankbook/index.php"><i class="fas fa-university"></i> Bank Book</a></li>
    </ul>
  </li>

  <!-- ==================== PURCHASE ==================== -->
  <div class="section-divider">PURCHASE</div>
  <li class="nav-item">
    <div class="nav-header <?= isSectionOpen($cur, ['suppliers', 'purchase/orders', 'purchase/grn', 'purchase/invoices', 'debit_notes']) ? 'open' : '' ?>" onclick="toggleSection(this)">
      <i class="fas fa-shopping-cart"></i> <span>Purchase</span>
      <i class="fas fa-chevron-right chevron"></i>
    </div>
    <ul class="nav-sub" style="display: <?= isSectionOpen($cur, ['suppliers', 'purchase/orders', 'purchase/grn', 'purchase/invoices', 'debit_notes']) ? 'block' : 'none' ?>">
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/suppliers/index.php"><i class="fas fa-truck"></i> Suppliers</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/purchase/orders/index.php"><i class="fas fa-shopping-cart"></i> Purchase Orders</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/purchase/grn/index.php"><i class="fas fa-boxes"></i> Goods Receipt Note</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/purchase/invoices/index.php"><i class="fas fa-file-invoice"></i> Purchase Invoices</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/purchase/debit_notes/index.php"><i class="fas fa-file-minus"></i> Debit Notes</a></li>
    </ul>
  </li>

  <!-- ==================== SALES ==================== -->
  <div class="section-divider">SALES</div>
  <li class="nav-item">
    <div class="nav-header <?= isSectionOpen($cur, ['customers', 'sales/invoices', 'pricelists']) ? 'open' : '' ?>" onclick="toggleSection(this)">
      <i class="fas fa-tag"></i> <span>Sales</span>
      <i class="fas fa-chevron-right chevron"></i>
    </div>
    <ul class="nav-sub" style="display: <?= isSectionOpen($cur, ['customers', 'sales/invoices', 'pricelists']) ? 'block' : 'none' ?>">
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/customers/index.php"><i class="fas fa-users"></i> Customers</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/sales/invoices/index.php"><i class="fas fa-file-invoice-dollar"></i> Sales Invoices</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/sales/orders/index.php"><i class="fas fa-shopping-bag"></i> Sales Orders</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/pricelists/index.php"><i class="fas fa-tags"></i> Price Lists</a></li>
    </ul>
  </li>

  <!-- ==================== INVENTORY ==================== -->
  <div class="section-divider">INVENTORY</div>
  <li class="nav-item">
    <div class="nav-header <?= isSectionOpen($cur, ['items', 'inventory', 'warehouses', 'stock_reports']) ? 'open' : '' ?>" onclick="toggleSection(this)">
      <i class="fas fa-boxes"></i> <span>Inventory</span>
      <i class="fas fa-chevron-right chevron"></i>
    </div>
    <ul class="nav-sub" style="display: <?= isSectionOpen($cur, ['items', 'inventory', 'warehouses', 'stock_reports']) ? 'block' : 'none' ?>">
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/items/index.php"><i class="fas fa-box"></i> Items Master</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/inventory/reorder/index.php"><i class="fas fa-triangle-exclamation"></i> Reorder Alerts</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/warehouses/index.php"><i class="fas fa-warehouse"></i> Warehouses</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/stock_reports/index.php"><i class="fas fa-chart-line"></i> Stock Reports</a></li>
    </ul>
  </li>

  <!-- ==================== MANUFACTURING ==================== -->
  <div class="section-divider">MANUFACTURING</div>
  <li class="nav-item">
    <div class="nav-header <?= isSectionOpen($cur, ['manufacturing']) ? 'open' : '' ?>" onclick="toggleSection(this)">
      <i class="fas fa-industry"></i> <span>Manufacturing</span>
      <i class="fas fa-chevron-right chevron"></i>
    </div>
    <ul class="nav-sub" style="display: <?= isSectionOpen($cur, ['manufacturing']) ? 'block' : 'none' ?>">
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/manufacturing/bom/index.php"><i class="fas fa-chalkboard-user"></i> BOM (Bill of Materials)</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/manufacturing/work_orders/index.php"><i class="fas fa-clipboard-list"></i> Work Orders</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/manufacturing/production/index.php"><i class="fas fa-gear"></i> Production Planning</a></li>
    </ul>
  </li>

  <!-- ==================== BANKING ==================== -->
  <div class="section-divider">BANKING</div>
  <li class="nav-item">
    <div class="nav-header <?= isSectionOpen($cur, ['reconciliation', 'cheques', 'interest']) ? 'open' : '' ?>" onclick="toggleSection(this)">
      <i class="fas fa-building-columns"></i> <span>Banking</span>
      <i class="fas fa-chevron-right chevron"></i>
    </div>
    <ul class="nav-sub" style="display: <?= isSectionOpen($cur, ['reconciliation', 'cheques', 'interest']) ? 'block' : 'none' ?>">
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/reconciliation/index.php"><i class="fas fa-arrows-rotate"></i> Bank Reconciliation</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/cheques/index.php"><i class="fas fa-money-check"></i> Cheque Management</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/interest/index.php"><i class="fas fa-percent"></i> Interest Configuration</a></li>
    </ul>
  </li>

  <!-- ==================== GST / TAX ==================== -->
  <div class="section-divider">GST & TAX</div>
  <li class="nav-item">
    <div class="nav-header <?= isSectionOpen($cur, ['gst', 'einvoice']) ? 'open' : '' ?>" onclick="toggleSection(this)">
      <i class="fas fa-file-invoice-dollar"></i> <span>GST & Tax</span>
      <i class="fas fa-chevron-right chevron"></i>
    </div>
    <ul class="nav-sub" style="display: <?= isSectionOpen($cur, ['gst', 'einvoice']) ? 'block' : 'none' ?>">
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/gst/setup/index.php"><i class="fas fa-receipt"></i> GST Setup</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/gst/gstr1.php"><i class="fas fa-file-export"></i> GSTR-1</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/gst/gstr3b.php"><i class="fas fa-file-alt"></i> GSTR-3B</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/gst/ewaybill.php"><i class="fas fa-truck"></i> E-Way Bill</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/einvoice/index.php"><i class="fas fa-file-invoice"></i> E-Invoicing (IRN)</a></li>
    </ul>
  </li>

  <!-- ==================== HR & PAYROLL ==================== -->
  <div class="section-divider">HR & PAYROLL</div>
  <li class="nav-item">
    <div class="nav-header <?= isSectionOpen($cur, ['hr', 'payroll', 'attendance_mgmt']) ? 'open' : '' ?>" onclick="toggleSection(this)">
      <i class="fas fa-users-gear"></i> <span>Human Resources</span>
      <i class="fas fa-chevron-right chevron"></i>
    </div>
    <ul class="nav-sub" style="display: <?= isSectionOpen($cur, ['hr', 'payroll', 'attendance_mgmt']) ? 'block' : 'none' ?>">
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/hr/employees/index.php"><i class="fas fa-user-tie"></i> Employee Master</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/hr/departments/index.php"><i class="fas fa-building"></i> Departments</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/hr/designations/index.php"><i class="fas fa-tag"></i> Designations</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/attendance_mgmt/index.php"><i class="fas fa-calendar-check"></i> Attendance Management</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/payroll/index.php"><i class="fas fa-money-bill-wave"></i> Payroll Processing</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/payroll/salary_structure.php"><i class="fas fa-chart-simple"></i> Salary Structure</a></li>
    </ul>
  </li>

  <!-- ==================== REPORTS ==================== -->
  <div class="section-divider">REPORTS</div>
  <li class="nav-item">
    <div class="nav-header <?= isSectionOpen($cur, ['reports/trial_balance', 'reports/pnl', 'reports/balance_sheet', 'reports/aging', 'reports/cash_flow']) ? 'open' : '' ?>" onclick="toggleSection(this)">
      <i class="fas fa-chart-line"></i> <span>Financial Reports</span>
      <i class="fas fa-chevron-right chevron"></i>
    </div>
    <ul class="nav-sub" style="display: <?= isSectionOpen($cur, ['reports/trial_balance', 'reports/pnl', 'reports/balance_sheet', 'reports/aging', 'reports/cash_flow']) ? 'block' : 'none' ?>">
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/reports/trial_balance.php"><i class="fas fa-scale-balanced"></i> Trial Balance</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/reports/pnl.php"><i class="fas fa-chart-line"></i> Profit & Loss</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/reports/balance_sheet.php"><i class="fas fa-file-invoice-dollar"></i> Balance Sheet</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/reports/aging.php"><i class="fas fa-clock"></i> Aging Analysis</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/reports/cash_flow.php"><i class="fas fa-water"></i> Cash Flow Statement</a></li>
    </ul>
  </li>

  <!-- ==================== MIS REPORTS ==================== -->
  <li class="nav-item">
    <div class="nav-header <?= isSectionOpen($cur, ['mis/reports']) ? 'open' : '' ?>" onclick="toggleSection(this)">
      <i class="fas fa-chart-bar"></i> <span>MIS Reports</span>
      <i class="fas fa-chevron-right chevron"></i>
    </div>
    <ul class="nav-sub" style="display: <?= isSectionOpen($cur, ['mis/reports']) ? 'block' : 'none' ?>">
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/mis/reports.php?report=sales_summary"><i class="fas fa-shopping-bag"></i> Sales Summary</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/mis/reports.php?report=purchase_summary"><i class="fas fa-cart-shopping"></i> Purchase Summary</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/mis/reports.php?report=expense_analysis"><i class="fas fa-pie-chart"></i> Expense Analysis</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/mis/reports.php?report=item_sales"><i class="fas fa-box"></i> Item-wise Sales</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/mis/reports.php?report=aging&type=receivable"><i class="fas fa-hourglass"></i> AR / AP Aging</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/mis/reports.php?report=stock_summary"><i class="fas fa-warehouse"></i> Stock Summary</a></li>
    </ul>
  </li>

  <!-- ==================== ADMIN & SETTINGS ==================== -->
  <div class="section-divider">ADMIN</div>
  <li class="nav-item">
    <div class="nav-header <?= isSectionOpen($cur, ['audit', 'templates', 'cloud', 'whatsapp']) ? 'open' : '' ?>" onclick="toggleSection(this)">
      <i class="fas fa-shield-alt"></i> <span>Administration</span>
      <i class="fas fa-chevron-right chevron"></i>
    </div>
    <ul class="nav-sub" style="display: <?= isSectionOpen($cur, ['audit', 'templates', 'cloud', 'whatsapp']) ? 'block' : 'none' ?>">
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/audit/index.php"><i class="fas fa-shield-alt"></i> Audit Log</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/templates/index.php"><i class="fas fa-palette"></i> Invoice Templates</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/cloud/index.php"><i class="fas fa-cloud"></i> Cloud Backup & Restore</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/whatsapp/index.php"><i class="fab fa-whatsapp"></i> WhatsApp Integration</a></li>
    </ul>
  </li>

  <!-- ==================== SETTINGS ==================== -->
  <div class="section-divider">SETTINGS</div>
  <li class="nav-item">
    <div class="nav-header <?= isSectionOpen($cur, ['settings']) ? 'open' : '' ?>" onclick="toggleSection(this)">
      <i class="fas fa-cog"></i> <span>Settings</span>
      <i class="fas fa-chevron-right chevron"></i>
    </div>
    <ul class="nav-sub" style="display: <?= isSectionOpen($cur, ['settings']) ? 'block' : 'none' ?>">
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/settings/company.php"><i class="fas fa-building"></i> Company Settings</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/settings/users.php"><i class="fas fa-users"></i> User Management</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/settings/backup.php"><i class="fas fa-database"></i> Database Backup</a></li>
    </ul>
  </li>

  <!-- LOGOUT -->
  <li class="nav-item">
    <a href="<?= BASE_URL ?>logout.php">
      <i class="fas fa-right-from-bracket"></i> Logout
    </a>
  </li>
  </ul>
</div>

<div class="topbar">
  <span class="topbar-title"><?= htmlspecialchars($pageTitle ?? '') ?></span>
  <div class="topbar-right">
    <?php $fy = Company::getActiveFiscalYear(Auth::companyId()); $co = Company::getCurrent(); ?>
    <?php if($fy):?><span class="badge bg-secondary small"><?= htmlspecialchars($fy['name']) ?></span><?php endif;?>
    <span class="badge bg-primary"><?= htmlspecialchars($co['name'] ?? '') ?></span>
    <span class="text-muted small"><i class="fas fa-user me-1"></i><?= htmlspecialchars(Auth::name()) ?></span>
    <a href="<?= BASE_URL ?>logout.php" class="btn btn-sm btn-outline-secondary btn-xs"><i class="fas fa-right-from-bracket"></i></a>
  </div>
</div>

<div class="main">

<script>
function toggleSection(header) {
    header.classList.toggle('open');
    const subMenu = header.nextElementSibling;
    if (subMenu && subMenu.classList.contains('nav-sub')) {
        if (subMenu.style.display === 'none' || !subMenu.style.display) {
            subMenu.style.display = 'block';
        } else {
            subMenu.style.display = 'none';
        }
    }
}

// Keyboard shortcuts
document.addEventListener('keydown', function(e) {
    if (e.target.tagName === 'INPUT' || e.target.tagName === 'TEXTAREA') return;
    
    if (e.ctrlKey && e.key === 'h') {
        e.preventDefault();
        window.location.href = '<?= BASE_URL ?>index.php';
    }
    if (e.ctrlKey && e.key === 'l') {
        e.preventDefault();
        if (confirm('Logout?')) window.location.href = '<?= BASE_URL ?>logout.php';
    }
});
</script>