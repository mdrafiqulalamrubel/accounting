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

/* ── Sidebar ── */
.sidebar{position:fixed;top:0;left:0;width:var(--sw);height:100vh;background:var(--sbg);overflow-y:auto;z-index:300;scrollbar-width:thin;scrollbar-color:#334155 transparent;transition:transform .28s cubic-bezier(.4,0,.2,1)}
.sidebar::-webkit-scrollbar{width:4px}.sidebar::-webkit-scrollbar-thumb{background:#334155;border-radius:2px}
.s-brand{display:flex;align-items:center;gap:10px;padding:14px 18px;color:#fff;font-size:15px;font-weight:700;border-bottom:1px solid rgba(255,255,255,.07);text-decoration:none}
.s-brand i{color:#60A5FA;font-size:20px}

/* ── Sidebar nav items ── */
.sidebar .nav-item{list-style:none}
.sidebar .nav-item>a{display:flex;align-items:center;gap:9px;padding:8px 18px;color:rgba(255,255,255,.65);text-decoration:none;border-radius:6px;margin:1px 8px;font-size:13px;transition:all .15s}
.sidebar .nav-item>a:hover,.sidebar .nav-item>a.active{background:rgba(255,255,255,.08);color:#fff}
.sidebar .nav-item>a.active{background:var(--pri)}
.sidebar .nav-item>a i{width:22px;text-align:center}
.nav-sub{padding:0;margin:0;list-style:none;display:none}
.nav-sub .nav-item>a{padding:6px 18px 6px 45px;font-size:12px;margin:0 8px}
.nav-sub .nav-item>a i{width:20px;font-size:11px}
.nav-header{display:flex;align-items:center;gap:9px;padding:10px 18px;color:rgba(255,255,255,.65);cursor:pointer;border-radius:6px;margin:2px 8px;font-size:13px;transition:all .15s}
.nav-header:hover{background:rgba(255,255,255,.08);color:#fff}
.nav-header i:first-child{width:22px;text-align:center}
.nav-header .chevron{margin-left:auto;font-size:10px;transition:transform .2s}
.nav-header.open .chevron{transform:rotate(90deg)}
.section-divider{padding:12px 18px 4px;font-size:10px;text-transform:uppercase;letter-spacing:1px;color:rgba(255,255,255,.3);font-weight:600}

/* ── Topbar ── */
.topbar{position:fixed;top:0;left:var(--sw);right:0;height:var(--th);background:#fff;border-bottom:1px solid #E2E8F0;display:flex;align-items:center;justify-content:space-between;padding:0 16px;z-index:200;gap:8px;transition:left .28s cubic-bezier(.4,0,.2,1)}
.topbar-title{font-size:15px;font-weight:600;color:#0F172A;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;max-width:220px}
.topbar-right{display:flex;align-items:center;gap:10px;flex-shrink:0}

/* Hamburger */
.sidebar-toggle{display:none;background:none;border:none;cursor:pointer;padding:6px 8px;border-radius:6px;color:#0F172A;font-size:18px;line-height:1;flex-shrink:0}
.sidebar-toggle:hover{background:#F1F5F9}

/* Sidebar overlay (mobile) */
.sidebar-overlay{display:none;position:fixed;inset:0;background:rgba(0,0,0,.45);z-index:290;backdrop-filter:blur(2px)}
.sidebar-overlay.active{display:block}

/* ── Main content ── */
.main{margin-left:var(--sw);margin-top:var(--th);padding:24px;min-height:calc(100vh - var(--th));transition:margin-left .28s cubic-bezier(.4,0,.2,1)}

/* ── Page header ── */
.page-header{display:flex;align-items:center;justify-content:space-between;margin-bottom:20px;flex-wrap:wrap;gap:10px}
.page-header h1{font-size:20px;font-weight:600;color:#0F172A;margin:0}
.page-header-actions{display:flex;gap:8px;flex-wrap:wrap}

/* ── Cards ── */
.card{border:1px solid #E2E8F0;border-radius:10px;box-shadow:0 1px 3px rgba(0,0,0,.04)}
.card-header{background:#F8FAFC;border-bottom:1px solid #E2E8F0;padding:12px 16px}

/* ── Tables ── */
.table-responsive-wrapper{overflow-x:auto;-webkit-overflow-scrolling:touch;width:100%}
.stmt-table{width:100%;border-collapse:collapse;font-size:13px;min-width:600px}
.stmt-table th{background:#0F172A;color:#fff;padding:10px 14px;text-align:left;font-weight:500;white-space:nowrap}
.stmt-table td{padding:8px 14px;border-bottom:1px solid #F1F5F9;vertical-align:middle}
.stmt-table tr:hover td{background:#F8FAFC}
.stmt-table tfoot td{font-weight:600;border-top:2px solid #E2E8F0;background:#F8FAFC;padding:10px 14px}
.stmt-table .dr{color:#16A34A}.stmt-table .cr{color:#DC2626}

/* ── Summary cards ── */
.summary-card{background:#fff;border:1px solid #E2E8F0;border-radius:10px;padding:16px 20px}
.summary-card .label{font-size:12px;color:#64748B;margin-bottom:4px}
.summary-card .value{font-size:22px;font-weight:700;color:#0F172A}
.summary-card.green{border-left:4px solid #16A34A}.summary-card.green .value{color:#16A34A}
.summary-card.red{border-left:4px solid #DC2626}.summary-card.red .value{color:#DC2626}
.summary-card.blue{border-left:4px solid #2563EB}.summary-card.blue .value{color:#2563EB}

/* ── Buttons ── */
.btn-primary{background:var(--pri);border-color:var(--pri)}
.btn-primary:hover{background:var(--pri-dk);border-color:var(--pri-dk)}
.btn-xs{padding:2px 8px;font-size:12px}

/* ── Responsive breakpoints ── */
@media (max-width:991.98px){
  .sidebar{transform:translateX(-100%)}
  .sidebar.sidebar-open{transform:translateX(0)}
  .topbar{left:0}
  .main{margin-left:0;padding:16px}
  .sidebar-toggle{display:flex;align-items:center;justify-content:center}
  .topbar-title{max-width:160px}
}
@media (max-width:767.98px){
  .main{padding:12px}
  .page-header h1{font-size:16px}
  .summary-card .value{font-size:18px}
  .topbar-right .btn{font-size:11px;padding:3px 8px}
  .topbar-right select{display:none}
  .topbar-right .badge{display:none}
  .topbar-right>span.text-muted{display:none}
  .row.g-3>[class*='col-md-']{margin-bottom:0}
  /* Responsive modal tweaks */
  .modal-xl,.modal-lg{--bs-modal-width:95vw}
  /* BOM/WO form: unstack header on mobile */
  .sticky-top{position:static!important}
  /* Page header on small screens */
  .page-header{flex-direction:column;align-items:flex-start;gap:8px}
  /* Card header with buttons */
  .card-header.d-flex{flex-wrap:wrap;gap:6px}
}
@media (max-width:575.98px){
  .main{padding:8px}
  .page-header h1{font-size:15px}
  .summary-card .value{font-size:16px}
  .btn-group.btn-group-sm .btn{padding:2px 6px;font-size:11px}
}

/* ── Global table responsive helper ── */
/* Use .hide-sm on th/td to hide columns on mobile */
/* (individual page styles override with #tableId .hide-sm) */

/* ── Print ── */
@media print{.sidebar,.topbar,.no-print{display:none!important}.main{margin:0!important;padding:12px}.card{border:none;box-shadow:none}body{background:#fff}.stmt-table th{background:#333!important;-webkit-print-color-adjust:exact;print-color-adjust:exact}.print-only{display:block!important}}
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
  if (!function_exists('isActive')) {
      function isActive(string $cur, string $path): string {
          return str_contains($cur, $path) ? 'active' : '';
      }
  }
  if (!function_exists('isSectionOpen')) {
      function isSectionOpen(string $cur, array $paths): bool {
          foreach ($paths as $path) {
              if (str_contains($cur, $path)) return true;
          }
          return false;
      }
  }
  ?>

  <!-- ==================== MAIN ==================== -->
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
    <div class="nav-header <?= isSectionOpen($cur,['accounts','journal','ledger','budget','cost_centre','scenarios']) ? 'open' : '' ?>" onclick="toggleSection(this)">
      <i class="fas fa-book"></i> <span>Accounts</span>
      <i class="fas fa-chevron-right chevron"></i>
    </div>
    <ul class="nav-sub" style="display:<?= isSectionOpen($cur,['accounts','journal','ledger','budget','cost_centre','scenarios']) ? 'block' : 'none' ?>">
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/accounts/index.php"><i class="fas fa-sitemap"></i> Chart of Accounts</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/journal/index.php"><i class="fas fa-book-open"></i> Journal Entries</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/journal/create.php?type=JV"><i class="fas fa-plus-circle"></i> New Journal (JV)</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/journal/create.php?type=PV"><i class="fas fa-money-bill-wave text-danger"></i> Payment Voucher (PV)</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/journal/create.php?type=RV"><i class="fas fa-hand-holding-usd text-success"></i> Receipt Voucher (RV)</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/journal/create.php?type=BPV"><i class="fas fa-university text-warning"></i> Bank Payment (BPV)</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/journal/create.php?type=BRV"><i class="fas fa-piggy-bank text-info"></i> Bank Receipt (BRV)</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/ledger/index.php"><i class="fas fa-book"></i> Ledger Books</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/reports/outstanding.php"><i class="fas fa-balance-scale text-warning"></i> Outstanding</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/budget/index.php"><i class="fas fa-chart-line"></i> Budgeting</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/cost_centre/index.php"><i class="fas fa-diagram-project"></i> Cost Centre</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/scenarios/index.php"><i class="fas fa-flask"></i> Scenarios</a></li>
    </ul>
  </li>

  <!-- ==================== BOOKS ==================== -->
  <div class="section-divider">BOOKS</div>
  <li class="nav-item">
    <div class="nav-header <?= isSectionOpen($cur,['cashbook','bankbook']) ? 'open' : '' ?>" onclick="toggleSection(this)">
      <i class="fas fa-layer-group"></i> <span>Books of Accounts</span>
      <i class="fas fa-chevron-right chevron"></i>
    </div>
    <ul class="nav-sub" style="display:<?= isSectionOpen($cur,['cashbook','bankbook']) ? 'block' : 'none' ?>">
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/cashbook/index.php"><i class="fas fa-money-bill-wave"></i> Cash Book</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/bankbook/index.php"><i class="fas fa-university"></i> Bank Book</a></li>
    </ul>
  </li>

  <!-- ==================== SALES ==================== -->
  <div class="section-divider">SALES</div>
  <li class="nav-item">
    <div class="nav-header <?= isSectionOpen($cur,['customers','sales/invoices','sales/orders','pricelists','credit_notes','sales/returns']) ? 'open' : '' ?>" onclick="toggleSection(this)">
      <i class="fas fa-tag"></i> <span>Sales</span>
      <i class="fas fa-chevron-right chevron"></i>
    </div>
    <ul class="nav-sub" style="display:<?= isSectionOpen($cur,['customers','sales/invoices','sales/orders','pricelists','credit_notes','sales/returns']) ? 'block' : 'none' ?>">
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/customers/index.php"><i class="fas fa-users"></i> Customers</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/sales/invoices/index.php"><i class="fas fa-file-invoice-dollar"></i> Sales Invoices</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/sales/orders/index.php"><i class="fas fa-shopping-bag"></i> Sales Orders</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/sales/delivery/index.php"><i class="fas fa-truck-fast"></i> Delivery Notes</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/credit_notes/index.php"><i class="fas fa-file-circle-minus"></i> Credit Notes</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/sales/returns/index.php"><i class="fas fa-rotate-left"></i> Sales Returns</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/pricelists/index.php"><i class="fas fa-tags"></i> Price Lists</a></li>
    </ul>
  </li>

  <!-- ==================== PURCHASE ==================== -->
  <div class="section-divider">PURCHASE</div>
  <li class="nav-item">
    <div class="nav-header <?= isSectionOpen($cur,['suppliers','purchase/orders','purchase/grn','purchase/invoices','debit_notes']) ? 'open' : '' ?>" onclick="toggleSection(this)">
      <i class="fas fa-shopping-cart"></i> <span>Purchase</span>
      <i class="fas fa-chevron-right chevron"></i>
    </div>
    <ul class="nav-sub" style="display:<?= isSectionOpen($cur,['suppliers','purchase/orders','purchase/grn','purchase/invoices','debit_notes']) ? 'block' : 'none' ?>">
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/suppliers/index.php"><i class="fas fa-truck"></i> Suppliers</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/purchase/orders/index.php"><i class="fas fa-shopping-cart"></i> Purchase Orders</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/purchase/grn/index.php"><i class="fas fa-boxes"></i> Goods Receipt (GRN)</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/purchase/invoices/index.php"><i class="fas fa-file-invoice"></i> Purchase Invoices</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/purchase/debit_notes/index.php"><i class="fas fa-file-minus"></i> Debit Notes</a></li>
    </ul>
  </li>

  <!-- ==================== INVENTORY ==================== -->
  <div class="section-divider">INVENTORY</div>
  <li class="nav-item">
    <div class="nav-header <?= isSectionOpen($cur,['items','inventory','warehouses','stock_reports','stock_ledger','batches']) ? 'open' : '' ?>" onclick="toggleSection(this)">
      <i class="fas fa-boxes"></i> <span>Inventory</span>
      <i class="fas fa-chevron-right chevron"></i>
    </div>
    <ul class="nav-sub" style="display:<?= isSectionOpen($cur,['items','inventory','warehouses','stock_reports','stock_ledger','batches']) ? 'block' : 'none' ?>">
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/items/index.php"><i class="fas fa-box"></i> Items Master</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/items/categories.php"><i class="fas fa-folder-tree"></i> Item Categories</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/warehouses/index.php"><i class="fas fa-warehouse"></i> Warehouses</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/inventory/stock_ledger/index.php"><i class="fas fa-list-check"></i> Stock Ledger</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/inventory/reorder/index.php"><i class="fas fa-triangle-exclamation"></i> Reorder Alerts</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/inventory/transfer/index.php"><i class="fas fa-right-left"></i> Stock Transfer</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/inventory/adjustment/index.php"><i class="fas fa-sliders"></i> Stock Adjustment</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/batches/index.php"><i class="fas fa-layer-group"></i> Batch / Serial Tracking</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/stock_reports/index.php"><i class="fas fa-chart-line"></i> Stock Reports</a></li>
    </ul>
  </li>

  <!-- ==================== MANUFACTURING ==================== -->
  <div class="section-divider">MANUFACTURING</div>
  <li class="nav-item">
    <div class="nav-header <?= isSectionOpen($cur,['manufacturing','bom','work_orders','job_costing']) ? 'open' : '' ?>" onclick="toggleSection(this)">
      <i class="fas fa-industry"></i> <span>Manufacturing</span>
      <i class="fas fa-chevron-right chevron"></i>
    </div>
    <ul class="nav-sub" style="display:<?= isSectionOpen($cur,['manufacturing','bom','work_orders','job_costing']) ? 'block' : 'none' ?>">
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/manufacturing/bom/index.php"><i class="fas fa-chalkboard-user"></i> Bill of Materials</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/manufacturing/work_orders/index.php"><i class="fas fa-clipboard-list"></i> Work Orders</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/manufacturing/production/index.php"><i class="fas fa-gear"></i> Production Planning</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/manufacturing/job_costing/index.php"><i class="fas fa-calculator"></i> Job Costing</a></li>
    </ul>
  </li>

  <!-- ==================== FIXED ASSETS ==================== -->
  <div class="section-divider">FIXED ASSETS</div>
  <li class="nav-item">
    <div class="nav-header <?= isSectionOpen($cur,['fixed_assets','asset_categories']) ? 'open' : '' ?>" onclick="toggleSection(this)">
      <i class="fas fa-building"></i> <span>Fixed Assets</span>
      <i class="fas fa-chevron-right chevron"></i>
    </div>
    <ul class="nav-sub" style="display:<?= isSectionOpen($cur,['fixed_assets','asset_categories']) ? 'block' : 'none' ?>">
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/fixed_assets/index.php"><i class="fas fa-list-ul"></i> Asset Register</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/fixed_assets/create.php"><i class="fas fa-plus-circle"></i> Add Asset</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/fixed_assets/depreciation.php"><i class="fas fa-calculator"></i> Run Depreciation</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/fixed_assets/schedule.php"><i class="fas fa-calendar-alt"></i> Dep. Schedule</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/fixed_assets/disposal.php"><i class="fas fa-trash-arrow-up"></i> Asset Disposal</a></li>
    </ul>
  </li>

  <!-- ==================== BANKING ==================== -->
  <div class="section-divider">BANKING</div>
  <li class="nav-item">
    <div class="nav-header <?= isSectionOpen($cur,['reconciliation','cheques','interest','postdated']) ? 'open' : '' ?>" onclick="toggleSection(this)">
      <i class="fas fa-building-columns"></i> <span>Banking</span>
      <i class="fas fa-chevron-right chevron"></i>
    </div>
    <ul class="nav-sub" style="display:<?= isSectionOpen($cur,['reconciliation','cheques','interest','postdated']) ? 'block' : 'none' ?>">
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/reconciliation/index.php"><i class="fas fa-arrows-rotate"></i> Bank Reconciliation</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/cheques/index.php"><i class="fas fa-money-check"></i> Cheque Management</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/cheques/postdated.php"><i class="fas fa-calendar-days"></i> Post-dated Cheques</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/interest/index.php"><i class="fas fa-percent"></i> Interest Calculation</a></li>
    </ul>
  </li>

  <!-- ==================== GST & TAX ==================== -->
  <div class="section-divider">GST & TAX</div>
  <li class="nav-item">
    <div class="nav-header <?= isSectionOpen($cur,['gst','einvoice','eway']) ? 'open' : '' ?>" onclick="toggleSection(this)">
      <i class="fas fa-file-invoice-dollar"></i> <span>GST & Tax</span>
      <i class="fas fa-chevron-right chevron"></i>
    </div>
    <ul class="nav-sub" style="display:<?= isSectionOpen($cur,['gst','einvoice','eway']) ? 'block' : 'none' ?>">
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/gst/setup/index.php"><i class="fas fa-receipt"></i> GST Setup</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/gst/gstr1.php"><i class="fas fa-file-export"></i> GSTR-1</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/gst/gstr3b.php"><i class="fas fa-file-alt"></i> GSTR-3B</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/gst/ewaybill.php"><i class="fas fa-truck"></i> E-Way Bill</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/einvoice/index.php"><i class="fas fa-file-invoice"></i> E-Invoicing (IRN)</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/gst/settings.php"><i class="fas fa-cog text-success"></i> GST Settings</a></li>
    </ul>
  </li>

  <!-- ==================== HR & PAYROLL ==================== -->
  <div class="section-divider">HR & PAYROLL</div>
  <li class="nav-item">
    <div class="nav-header <?= isSectionOpen($cur,['hr','payroll','attendance_mgmt']) ? 'open' : '' ?>" onclick="toggleSection(this)">
      <i class="fas fa-users-gear"></i> <span>Human Resources</span>
      <i class="fas fa-chevron-right chevron"></i>
    </div>
    <ul class="nav-sub" style="display:<?= isSectionOpen($cur,['hr','payroll','attendance_mgmt']) ? 'block' : 'none' ?>">
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/hr/employees/index.php"><i class="fas fa-user-tie"></i> Employee Master</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/hr/departments/index.php"><i class="fas fa-building"></i> Departments</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/hr/designations/index.php"><i class="fas fa-tag"></i> Designations</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/hr/leaves/index.php"><i class="fas fa-umbrella-beach text-warning"></i> Leave Management</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/attendance_mgmt/index.php"><i class="fas fa-calendar-check"></i> Attendance</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/payroll/index.php"><i class="fas fa-money-bill-wave"></i> Payroll Processing</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/payroll/salary_structure.php"><i class="fas fa-chart-simple"></i> Salary Structure</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/payroll/payslips.php"><i class="fas fa-file-lines"></i> Payslips</a></li>
    </ul>
  </li>

  <!-- ==================== REPORTS ==================== -->
  <div class="section-divider">REPORTS</div>
  <li class="nav-item">
    <div class="nav-header <?= isSectionOpen($cur,['reports/trial_balance','reports/pnl','reports/balance_sheet','reports/aging','reports/cash_flow','reports/outstanding','reports/party_ledger','reports/reminders']) ? 'open' : '' ?>" onclick="toggleSection(this)">
      <i class="fas fa-chart-line"></i> <span>Financial Reports</span>
      <i class="fas fa-chevron-right chevron"></i>
    </div>
    <ul class="nav-sub" style="display:<?= isSectionOpen($cur,['reports/trial_balance','reports/pnl','reports/balance_sheet','reports/aging','reports/cash_flow','reports/outstanding','reports/party_ledger','reports/reminders']) ? 'block' : 'none' ?>">
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/reports/trial_balance.php"><i class="fas fa-scale-balanced"></i> Trial Balance</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/reports/pnl.php"><i class="fas fa-chart-line"></i> Profit &amp; Loss</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/reports/balance_sheet.php"><i class="fas fa-file-invoice-dollar"></i> Balance Sheet</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/reports/aging.php"><i class="fas fa-clock"></i> Aging Analysis</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/reports/cash_flow.php"><i class="fas fa-water"></i> Cash Flow Statement</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/reports/outstanding.php"><i class="fas fa-balance-scale text-warning"></i> Outstanding Balances</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/reports/party_ledger.php"><i class="fas fa-user-clock text-info"></i> Party Ledger</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/reports/reminders.php"><i class="fas fa-bell text-success"></i> Payment Reminders</a></li>
    </ul>
  </li>

  <!-- ==================== MIS REPORTS ==================== -->
  <li class="nav-item">
    <div class="nav-header <?= isSectionOpen($cur,['mis/reports']) ? 'open' : '' ?>" onclick="toggleSection(this)">
      <i class="fas fa-chart-bar"></i> <span>MIS Reports</span>
      <i class="fas fa-chevron-right chevron"></i>
    </div>
    <ul class="nav-sub" style="display:<?= isSectionOpen($cur,['mis/reports']) ? 'block' : 'none' ?>">
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/mis/reports.php?report=sales_summary"><i class="fas fa-shopping-bag"></i> Sales Summary</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/mis/reports.php?report=purchase_summary"><i class="fas fa-cart-shopping"></i> Purchase Summary</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/mis/reports.php?report=expense_analysis"><i class="fas fa-pie-chart"></i> Expense Analysis</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/mis/reports.php?report=item_sales"><i class="fas fa-box"></i> Item-wise Sales</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/mis/reports.php?report=aging&type=receivable"><i class="fas fa-hourglass"></i> AR / AP Aging</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/mis/reports.php?report=stock_summary"><i class="fas fa-warehouse"></i> Stock Summary</a></li>
    </ul>
  </li>

  <!-- ==================== ADMIN ==================== -->
  <div class="section-divider">ADMIN</div>
  <li class="nav-item">
    <div class="nav-header <?= isSectionOpen($cur,['audit','templates','cloud','whatsapp']) ? 'open' : '' ?>" onclick="toggleSection(this)">
      <i class="fas fa-shield-alt"></i> <span>Administration</span>
      <i class="fas fa-chevron-right chevron"></i>
    </div>
    <ul class="nav-sub" style="display:<?= isSectionOpen($cur,['audit','templates','cloud','whatsapp']) ? 'block' : 'none' ?>">
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/audit/index.php"><i class="fas fa-shield-alt"></i> Audit Log</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/templates/index.php"><i class="fas fa-palette"></i> Invoice Templates</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/cloud/whatsapp.php"><i class="fab fa-whatsapp"></i> WhatsApp Sharing</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/cloud/index.php"><i class="fas fa-cloud"></i> Cloud Backup & API</a></li>
    </ul>
  </li>

  <!-- ==================== SETTINGS ==================== -->
  <div class="section-divider">SETTINGS</div>
  <li class="nav-item">
    <div class="nav-header <?= isSectionOpen($cur,['settings']) ? 'open' : '' ?>" onclick="toggleSection(this)">
      <i class="fas fa-cog"></i> <span>Settings</span>
      <i class="fas fa-chevron-right chevron"></i>
    </div>
    <ul class="nav-sub" style="display:<?= isSectionOpen($cur,['settings']) ? 'block' : 'none' ?>">
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/settings/company.php"><i class="fas fa-building"></i> Company Settings</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/settings/users.php"><i class="fas fa-users"></i> User Management</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/settings/roles.php"><i class="fas fa-user-shield"></i> Roles & Permissions</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/settings/fiscal_years.php"><i class="fas fa-calendar-alt"></i> Fiscal Years</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/settings/currencies.php"><i class="fas fa-coins"></i> Currencies</a></li>
      <li class="nav-item"><a href="<?= BASE_URL ?>modules/settings/backup.php"><i class="fas fa-database"></i> Database Backup</a></li>
    </ul>
  </li>

  <!-- LOGOUT -->
  <div style="padding:8px 0 16px">
  <li class="nav-item">
    <a href="<?= BASE_URL ?>logout.php">
      <i class="fas fa-right-from-bracket"></i> Logout
    </a>
  </li>
  </div>

  </ul>
</div>

<!-- Mobile sidebar overlay -->
<div class="sidebar-overlay" id="sidebarOverlay" onclick="closeSidebar()"></div>

<div class="topbar">
  <div class="d-flex align-items-center gap-2" style="min-width:0;flex:1">
    <!-- Hamburger (mobile only) -->
    <button class="sidebar-toggle" id="sidebarToggle" onclick="toggleSidebar()" title="Toggle Menu" aria-label="Toggle navigation">
      <i class="fas fa-bars"></i>
    </button>
    <span class="topbar-title"><?= htmlspecialchars($pageTitle ?? '') ?></span>
    <button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-3 py-1 small d-none d-md-inline-flex" 
            onclick="document.dispatchEvent(new KeyboardEvent('keydown', {key:'g', altKey:true}))" 
            title="Search vouchers, reports & masters (Alt+G / Ctrl+K)">
      <i class="fas fa-search me-1"></i> Go To <kbd class="bg-primary text-white border-0 ms-1 small">Alt+G</kbd>
    </button>
  </div>
  <div class="topbar-right">
    <?php 
      $fy = Company::getActiveFiscalYear(Auth::companyId());
      $allCompanies = Database::fetchAll("SELECT id, name FROM companies ORDER BY name");
      $curCompId    = Auth::companyId();
      $curBranches  = Database::fetchAll("SELECT id, name FROM branches WHERE company_id=? ORDER BY name", [$curCompId]);
      $curBranchId  = Auth::branchId();
    ?>
    <?php if($fy):?><span class="badge bg-secondary small d-none d-lg-inline"><?= htmlspecialchars($fy['name']) ?></span><?php endif;?>
    
    <form action="<?= BASE_URL ?>switch_company.php" method="POST" class="d-flex align-items-center gap-1 m-0">
        <select name="company_id" class="form-select form-select-sm py-0 px-2 small bg-light fw-bold border-primary text-primary" onchange="this.form.submit()" style="font-size:12px; height:28px;">
            <?php foreach ($allCompanies as $ac): ?>
            <option value="<?= $ac['id'] ?>" <?= $curCompId === $ac['id'] ? 'selected' : '' ?>>
                🏢 <?= htmlspecialchars($ac['name']) ?>
            </option>
            <?php endforeach; ?>
        </select>
        <?php if (!empty($curBranches)): ?>
        <select name="branch_id" class="form-select form-select-sm py-0 px-2 small bg-light" onchange="this.form.submit()" style="font-size:12px; height:28px;">
            <?php foreach ($curBranches as $ab): ?>
            <option value="<?= $ab['id'] ?>" <?= $curBranchId === $ab['id'] ? 'selected' : '' ?>>
                📍 <?= htmlspecialchars($ab['name']) ?>
            </option>
            <?php endforeach; ?>
        </select>
        <?php endif; ?>
    </form>

    <span class="text-muted small ms-1 d-none d-md-inline"><i class="fas fa-user me-1"></i><?= htmlspecialchars(Auth::name()) ?></span>
    <a href="<?= BASE_URL ?>logout.php" class="btn btn-sm btn-outline-secondary btn-xs" title="Logout"><i class="fas fa-right-from-bracket"></i></a>
  </div>
</div>

<div class="main">

<script>
window.BASE_URL = '<?= BASE_URL ?>';

// ── Sidebar Section Toggle ──
function toggleSection(header) {
    header.classList.toggle('open');
    const subMenu = header.nextElementSibling;
    if (subMenu && subMenu.classList.contains('nav-sub')) {
        subMenu.style.display = (subMenu.style.display === 'none' || !subMenu.style.display) ? 'block' : 'none';
    }
}

// ── Mobile Sidebar Toggle ──
const _sidebar  = document.querySelector('.sidebar');
const _overlay  = document.getElementById('sidebarOverlay');
const _toggleBtn = document.getElementById('sidebarToggle');

function toggleSidebar() {
    const isOpen = _sidebar.classList.contains('sidebar-open');
    isOpen ? closeSidebar() : openSidebar();
}
function openSidebar() {
    _sidebar.classList.add('sidebar-open');
    _overlay.classList.add('active');
    document.body.style.overflow = 'hidden';
}
function closeSidebar() {
    _sidebar.classList.remove('sidebar-open');
    _overlay.classList.remove('active');
    document.body.style.overflow = '';
}

// Close sidebar on nav link click (mobile)
document.querySelectorAll('.sidebar .nav-item > a').forEach(function(link) {
    link.addEventListener('click', function() {
        if (window.innerWidth < 992) closeSidebar();
    });
});

// Handle resize: restore desktop layout
window.addEventListener('resize', function() {
    if (window.innerWidth >= 992) {
        _sidebar.classList.remove('sidebar-open');
        _overlay.classList.remove('active');
        document.body.style.overflow = '';
    }
});
</script>
<script src="<?= BASE_URL ?>assets/js/keyboard_shortcuts.js"></script>
