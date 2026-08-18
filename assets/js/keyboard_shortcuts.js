/**
 * keyboard_shortcuts.js — Tally ERP Power Shortcuts & Global Command Palette (Ctrl+K / Alt+G)
 */

(function() {
    'use strict';

    // Inject Command Palette Modal HTML into document
    document.addEventListener('DOMContentLoaded', () => {
        const paletteHTML = `
        <div class="modal fade" id="tallyCommandPaletteModal" tabindex="-1" aria-hidden="true" style="z-index: 1060;">
            <div class="modal-dialog modal-dialog-top modal-lg mt-5">
                <div class="modal-content shadow-lg border-0 rounded-4 overflow-hidden">
                    <div class="modal-header bg-dark text-white p-3 border-0">
                        <div class="d-flex align-items-center gap-2 w-100">
                            <i class="fas fa-search text-primary fs-5"></i>
                            <input type="text" id="tallySearchInput" class="form-control form-control-lg bg-transparent text-white border-0 shadow-none ps-2" 
                                   placeholder="Go To (Alt+G / Ctrl+K) — Type voucher, report, customer or page..." autocomplete="off">
                            <span class="badge bg-secondary opacity-75">ESC to close</span>
                        </div>
                    </div>
                    <div class="modal-body p-0" style="max-height: 420px; overflow-y: auto;">
                        <div class="list-group list-group-flush" id="tallySearchResults">
                            <!-- Populated via JS -->
                        </div>
                    </div>
                    <div class="modal-footer bg-light py-2 px-3 justify-content-between border-top">
                        <small class="text-muted"><i class="fas fa-keyboard me-1"></i>Shortcuts: <kbd>F4</kbd> Contra | <kbd>F5</kbd> Payment | <kbd>F6</kbd> Receipt | <kbd>F7</kbd> Journal | <kbd>F8</kbd> Sales | <kbd>F9</kbd> Purchase</small>
                        <small class="text-primary fw-semibold"><?= APP_NAME ?></small>
                    </div>
                </div>
            </div>
        </div>
        `;
        document.body.insertAdjacentHTML('beforeend', paletteHTML);

        const commandModal = new bootstrap.Modal(document.getElementById('tallyCommandPaletteModal'));
        const searchInput  = document.getElementById('tallySearchInput');
        const resultsList  = document.getElementById('tallySearchResults');

        const menuItems = [
            { title: 'Create Sales Invoice (F8)', url: 'modules/sales/invoices/create.php', icon: 'fa-file-invoice-dollar', category: 'Vouchers' },
            { title: 'Payment Voucher (F5)', url: 'modules/journal/create.php?type=PV', icon: 'fa-money-bill-wave', category: 'Vouchers' },
            { title: 'Receipt Voucher (F6)', url: 'modules/journal/create.php?type=RV', icon: 'fa-hand-holding-dollar', category: 'Vouchers' },
            { title: 'Journal Voucher (F7)', url: 'modules/journal/create.php?type=JV', icon: 'fa-book', category: 'Vouchers' },
            { title: 'Purchase Order / Bill (F9)', url: 'modules/purchase/index.php', icon: 'fa-cart-shopping', category: 'Vouchers' },
            { title: 'Contra Entry (F4)', url: 'modules/journal/create.php?type=CV', icon: 'fa-arrow-right-left', category: 'Vouchers' },
            
            { title: 'General Ledger Report', url: 'modules/ledger/index.php', icon: 'fa-list-check', category: 'Reports' },
            { title: 'Trial Balance Report', url: 'modules/reports/trial_balance.php', icon: 'fa-scale-balanced', category: 'Reports' },
            { title: 'Profit & Loss Statement', url: 'modules/reports/profit_loss.php', icon: 'fa-chart-line', category: 'Reports' },
            { title: 'Balance Sheet Statement', url: 'modules/reports/balance_sheet.php', icon: 'fa-building-columns', category: 'Reports' },
            { title: 'GSTR-1 GST Return', url: 'modules/gst/gstr1.php', icon: 'fa-shield-halved', category: 'Reports' },
            { title: 'GSTR-3B GST Return', url: 'modules/gst/gstr3b.php', icon: 'fa-file-signature', category: 'Reports' },
            { title: 'Job Costing & Project P&L', url: 'modules/reports/job_costing.php', icon: 'fa-diagram-project', category: 'Reports' },
            { title: 'Consolidated Financial Statements', url: 'modules/reports/consolidated.php', icon: 'fa-diagram-successor', category: 'Reports' },

            { title: 'Employee Master & Payroll', url: 'modules/hr/employees/index.php', icon: 'fa-users-gear', category: 'HR & Payroll' },
            { title: 'Departments & Designations', url: 'modules/hr/departments/index.php', icon: 'fa-building', category: 'HR & Payroll' },
            { title: 'Customer Directory', url: 'modules/customers/index.php', icon: 'fa-user-tie', category: 'Masters' },
            { title: 'Supplier Directory', url: 'modules/suppliers/index.php', icon: 'fa-truck-field', category: 'Masters' },
            { title: 'Custom Voucher Types', url: 'modules/accounts/voucher_types.php', icon: 'fa-barcode', category: 'Settings' }
        ];

        function renderResults(filterText = '') {
            resultsList.innerHTML = '';
            const query = filterText.toLowerCase().trim();
            const filtered = menuItems.filter(item => item.title.toLowerCase().includes(query) || item.category.toLowerCase().includes(query));

            if (filtered.length === 0) {
                resultsList.innerHTML = `<div class="p-4 text-center text-muted">No matching vouchers or reports found.</div>`;
                return;
            }

            filtered.forEach(item => {
                const a = document.createElement('a');
                a.href = (window.BASE_URL || '/accounting/') + item.url;
                a.className = 'list-group-item list-group-item-action d-flex align-items-center justify-content-between p-3 border-bottom';
                a.innerHTML = `
                    <div class="d-flex align-items-center gap-3">
                        <div class="rounded-3 bg-primary bg-opacity-10 p-2 text-primary">
                            <i class="fas ${item.icon} fs-5"></i>
                        </div>
                        <div>
                            <div class="fw-bold text-dark">${item.title}</div>
                            <small class="text-muted">${item.category}</small>
                        </div>
                    </div>
                    <i class="fas fa-chevron-right text-muted small"></i>
                `;
                resultsList.appendChild(a);
            });
        }

        document.addEventListener('keydown', (e) => {
            // Global Command Palette: Alt+G or Ctrl+K
            if ((e.altKey && (e.key === 'g' || e.key === 'G')) || (e.ctrlKey && (e.key === 'k' || e.key === 'K'))) {
                e.preventDefault();
                renderResults();
                commandModal.show();
                setTimeout(() => searchInput.focus(), 200);
            }

            // Tally Function Key Navigation (if not typing in input)
            if (['INPUT', 'TEXTAREA', 'SELECT'].includes(document.activeElement.tagName)) return;

            const baseUrl = window.BASE_URL || '/accounting/';
            if (e.key === 'F4') { e.preventDefault(); window.location.href = baseUrl + 'modules/journal/create.php?type=CV'; }
            if (e.key === 'F5') { e.preventDefault(); window.location.href = baseUrl + 'modules/journal/create.php?type=PV'; }
            if (e.key === 'F6') { e.preventDefault(); window.location.href = baseUrl + 'modules/journal/create.php?type=RV'; }
            if (e.key === 'F7') { e.preventDefault(); window.location.href = baseUrl + 'modules/journal/create.php?type=JV'; }
            if (e.key === 'F8') { e.preventDefault(); window.location.href = baseUrl + 'modules/sales/invoices/create.php'; }
            if (e.key === 'F9') { e.preventDefault(); window.location.href = baseUrl + 'modules/purchase/index.php'; }
        });

        searchInput.addEventListener('input', (e) => renderResults(e.target.value));
    });
})();
