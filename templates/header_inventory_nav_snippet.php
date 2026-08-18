<!-- ================================================================
     PHASE 8 — SIDEBAR ADDITIONS
     Paste into templates/header.php after the Sales nav section
     ================================================================ -->

    <li class="nav-section">Inventory</li>
    <li class="nav-item">
        <a href="<?= BASE_URL ?>modules/inventory/dashboard.php"
           class="<?= str_contains($_SERVER['PHP_SELF']??'','inventory/dashboard')?'active':'' ?>">
            <i class="fas fa-gauge-high"></i> Inventory Dashboard
        </a>
    </li>
    <li class="nav-item">
        <a href="<?= BASE_URL ?>modules/items/index.php"
           class="<?= str_contains($_SERVER['PHP_SELF']??'','modules/items')?'active':'' ?>">
            <i class="fas fa-boxes-stacked"></i> Item Master
        </a>
    </li>
    <li class="nav-item">
        <a href="<?= BASE_URL ?>modules/warehouses/index.php"
           class="<?= str_contains($_SERVER['PHP_SELF']??'','modules/warehouses')?'active':'' ?>">
            <i class="fas fa-warehouse"></i> Warehouses
        </a>
    </li>
    <li class="nav-item">
        <div class="nav-toggle-btn <?= str_contains($_SERVER['PHP_SELF']??'','modules/inventory')
                                     && !str_contains($_SERVER['PHP_SELF']??'','dashboard') ?'open':'' ?>"
             onclick="toggleMenu(this,'invMenu')">
            <i class="fas fa-boxes-packing"></i> Stock Operations
            <i class="fas fa-chevron-down chevron"></i>
        </div>
        <ul class="nav-sub" id="invMenu"
            style="<?= (str_contains($_SERVER['PHP_SELF']??'','modules/inventory')
                       && !str_contains($_SERVER['PHP_SELF']??'','dashboard'))
                       ? '' : 'display:none' ?>">
            <li class="nav-item">
                <a href="<?= BASE_URL ?>modules/inventory/transfer.php"
                   class="<?= str_contains($_SERVER['PHP_SELF']??'','inventory/transfer')?'active':'' ?>">
                    <i class="fas fa-exchange-alt"></i> Stock Transfers
                </a>
            </li>
            <li class="nav-item">
                <a href="<?= BASE_URL ?>modules/inventory/adjustment.php"
                   class="<?= str_contains($_SERVER['PHP_SELF']??'','inventory/adjustment')?'active':'' ?>">
                    <i class="fas fa-sliders"></i> Stock Adjustments
                </a>
            </li>
            <li class="nav-item">
                <a href="<?= BASE_URL ?>modules/inventory/batches.php"
                   class="<?= str_contains($_SERVER['PHP_SELF']??'','inventory/batches')?'active':'' ?>">
                    <i class="fas fa-layer-group"></i> Batch Inventory
                </a>
            </li>
            <li class="nav-item">
                <a href="<?= BASE_URL ?>modules/inventory/barcode.php"
                   class="<?= str_contains($_SERVER['PHP_SELF']??'','inventory/barcode')?'active':'' ?>">
                    <i class="fas fa-barcode"></i> Barcode Generator
                </a>
            </li>
        </ul>
    </li>
    <li class="nav-item">
        <div class="nav-toggle-btn <?= str_contains($_SERVER['PHP_SELF']??'','stock_reports')?'open':'' ?>"
             onclick="toggleMenu(this,'stockRptMenu')">
            <i class="fas fa-chart-bar"></i> Stock Reports
            <i class="fas fa-chevron-down chevron"></i>
        </div>
        <ul class="nav-sub" id="stockRptMenu"
            style="<?= str_contains($_SERVER['PHP_SELF']??'','stock_reports')?'':'display:none' ?>">
            <li class="nav-item">
                <a href="<?= BASE_URL ?>modules/stock_reports/stock_ledger.php"
                   class="<?= str_contains($_SERVER['PHP_SELF']??'','stock_ledger')?'active':'' ?>">
                    <i class="fas fa-list-check"></i> Stock Ledger
                </a>
            </li>
            <li class="nav-item">
                <a href="<?= BASE_URL ?>modules/stock_reports/stock_summary.php?report=summary"
                   class="<?= (str_contains($_SERVER['PHP_SELF']??'','stock_summary')&&($_GET['report']??'')==='summary')?'active':'' ?>">
                    <i class="fas fa-table"></i> Stock Summary
                </a>
            </li>
            <li class="nav-item">
                <a href="<?= BASE_URL ?>modules/stock_reports/stock_summary.php?report=valuation"
                   class="<?= (str_contains($_SERVER['PHP_SELF']??'','stock_summary')&&($_GET['report']??'')==='valuation')?'active':'' ?>">
                    <i class="fas fa-coins"></i> Stock Valuation
                </a>
            </li>
            <li class="nav-item">
                <a href="<?= BASE_URL ?>modules/stock_reports/stock_summary.php?report=low_stock"
                   class="<?= (str_contains($_SERVER['PHP_SELF']??'','stock_summary')&&($_GET['report']??'')==='low_stock')?'active':'' ?>">
                    <i class="fas fa-triangle-exclamation"></i> Low Stock
                </a>
            </li>
            <li class="nav-item">
                <a href="<?= BASE_URL ?>modules/stock_reports/stock_summary.php?report=movement"
                   class="<?= (str_contains($_SERVER['PHP_SELF']??'','stock_summary')&&($_GET['report']??'')==='movement')?'active':'' ?>">
                    <i class="fas fa-arrow-right-arrow-left"></i> Movement Summary
                </a>
            </li>
            <li class="nav-item">
                <a href="<?= BASE_URL ?>modules/stock_reports/batch_report.php"
                   class="<?= str_contains($_SERVER['PHP_SELF']??'','batch_report')?'active':'' ?>">
                    <i class="fas fa-clock"></i> Batch Expiry Report
                </a>
            </li>
        </ul>
    </li>
