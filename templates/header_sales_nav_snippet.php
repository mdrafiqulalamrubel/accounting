<!-- ================================================================
     PHASE 6 — SIDEBAR ADDITIONS
     Add this block to templates/header.php
     Insert BEFORE the existing "Accounts" nav-section li tag
     ================================================================

Copy these lines and paste into your header.php after the existing
"<li class="nav-section">Main</li>" block and Dashboard item,
BEFORE "<li class="nav-section">Accounts</li>"
================================================================ -->

    <li class="nav-section">Sales</li>
    <li class="nav-item">
      <a href="<?= BASE_URL ?>modules/customers/index.php"
         class="<?= str_contains($_SERVER['PHP_SELF']??'','customers')?'active':'' ?>">
        <i class="fas fa-users"></i> Customer Master
      </a>
    </li>
    <li class="nav-item">
      <div class="nav-toggle-btn <?= str_contains($_SERVER['PHP_SELF']??'','modules/sales')?'open':'' ?>"
           onclick="toggleMenu(this,'salesMenu')">
        <i class="fas fa-file-invoice-dollar"></i> Sales
        <i class="fas fa-chevron-down chevron"></i>
      </div>
      <ul class="nav-sub" id="salesMenu"
          style="<?= str_contains($_SERVER['PHP_SELF']??'','modules/sales')?'':'display:none' ?>">
        <li class="nav-item">
          <a href="<?= BASE_URL ?>modules/sales/index.php?type=sales"
             class="<?= (str_contains($_SERVER['PHP_SELF']??'','modules/sales/index')&&($_GET['type']??'')==='sales')?'active':'' ?>">
            <i class="fas fa-file-invoice-dollar"></i> Sales Invoices
          </a>
        </li>
        <li class="nav-item">
          <a href="<?= BASE_URL ?>modules/sales/index.php?type=sales_order"
             class="<?= (str_contains($_SERVER['PHP_SELF']??'','modules/sales/index')&&($_GET['type']??'')==='sales_order')?'active':'' ?>">
            <i class="fas fa-cart-shopping"></i> Sales Orders
          </a>
        </li>
        <li class="nav-item">
          <a href="<?= BASE_URL ?>modules/sales/index.php?type=delivery_note"
             class="<?= (str_contains($_SERVER['PHP_SELF']??'','modules/sales/index')&&($_GET['type']??'')==='delivery_note')?'active':'' ?>">
            <i class="fas fa-truck"></i> Delivery Notes
          </a>
        </li>
        <li class="nav-item">
          <a href="<?= BASE_URL ?>modules/sales/credit_notes.php"
             class="<?= str_contains($_SERVER['PHP_SELF']??'','credit_notes')?'active':'' ?>">
            <i class="fas fa-file-circle-minus"></i> Credit Notes
          </a>
        </li>
      </ul>
    </li>
    <li class="nav-item">
      <a href="<?= BASE_URL ?>modules/pricelists/index.php"
         class="<?= str_contains($_SERVER['PHP_SELF']??'','pricelists')?'active':'' ?>">
        <i class="fas fa-tags"></i> Price Lists
      </a>
    </li>
