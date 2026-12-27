<?php

/*
 * The panels a login can enter, keyed by `panels.slug`. Who may enter which is set per login
 * in Master Profiles; `area` is the route group a panel lives in.
 *
 * `menu` replaces the full sidebar inside that panel: section => [label, route, permission].
 * Entries show only when the user holds the permission, or all of them when it is a list. A panel without `menu` keeps the full sidebar.
 * `default_for` are the roles for which the panel is pre-ticked when a login is created.
 */

return [
    'admin' => [
        'name'        => 'Admin',
        'description' => 'All modules your role allows',
        'area'        => 'admin',
        'home'        => 'admin.dashboard',
        'icon'        => 'M3 5h8v6H3zM13 5h8v4h-8zM13 11h8v8h-8zM3 13h8v6H3z',
        'default_for' => ['superadmin', 'admin', 'accounts', 'storemanager', 'salesmarketing', 'employee'],
    ],

    'chairman' => [
        'name'        => 'Chairman',
        'description' => 'Approvals, sales and collection',
        'area'        => 'admin',
        'home'        => 'admin.dashboard',
        'icon'        => 'M12 3l7 4v5c0 5-3 7.5-7 9-4-1.5-7-4-7-9V7zM9 12l2 2 4-4',
        'default_for' => ['chairman'],
        'roles'       => ['chairman', 'md', 'admin', 'superadmin'],
        'menu'        => [
            'Work' => [
                ['Dashboard', 'admin.dashboard', null],
                ['Purchase Orders', 'admin.inventory.purchase-orders.index', 'inventory.purchase_order.view'],
                ['Projects', 'admin.projects.list', 'project.view'],
            ],
            'Reports' => [
                ['Sales & Collection', 'admin.reports.projects.sales-collection', 'reports.finance.company-overview.view'],
                ['Company Overview', 'admin.reports.finance.company-overview', 'reports.finance.company-overview.view'],
                ['Daily Statement', 'admin.reports.finance.daily-statement', 'reports.finance.daily-statement.view'],
                ['Stock Report', 'admin.reports.inventory.stocks-report', 'reports.inventory.stocks-report.view'],
                ['All Reports', 'admin.reports.index', 'reports.hub.view'],
            ],
            'Business' => [
                ['Inventory', 'admin.inventory.dashboard', 'inventory.dashboard.view'],
                ['Payrolls', 'admin.hrm.payrolls.index', 'hrm.payrolls.view'],
                ['Leads', 'admin.crm.leads.index', 'crm.lead.view'],
                ['Tasks', 'admin.crm.tasks.index', 'crm.task.view'],
            ],
        ],
    ],

    'managingdirector' => [
        'name'        => 'Managing Director',
        'description' => 'Company figures, accounts and staff',
        'area'        => 'admin',
        'home'        => 'admin.dashboard',
        'icon'        => 'M4 20h16M6 20V10M11 20V4M16 20v-7M20 20V8',
        'default_for' => ['md'],
        'roles'       => ['md', 'chairman', 'admin', 'superadmin'],
        'menu'        => [
            'Work' => [
                ['Dashboard', 'admin.dashboard', null],
                ['Purchase Orders', 'admin.inventory.purchase-orders.index', 'inventory.purchase_order.view'],
                ['Projects', 'admin.projects.list', 'project.view'],
                ['Customers', 'admin.crm.customers.index', 'customer.view'],
                ['Property Sales', 'admin.properties.sales.index', 'property_sale.view'],
                ['Suppliers', 'admin.supplier.suppliers.index', 'supplier.list.view'],
            ],
            'Reports' => [
                ['Sales & Collection', 'admin.reports.projects.sales-collection', 'reports.finance.company-overview.view'],
                ['Company Overview', 'admin.reports.finance.company-overview', 'reports.finance.company-overview.view'],
                ['Daily Statement', 'admin.reports.finance.daily-statement', 'reports.finance.daily-statement.view'],
                ['Stock Report', 'admin.reports.inventory.stocks-report', 'reports.inventory.stocks-report.view'],
                ['All Reports', 'admin.reports.index', 'reports.hub.view'],
            ],
            'Accounts' => [
                ['Transactions', 'admin.accounts.transactions.index', 'accounts.transaction.list'],
                ['Banking', 'admin.accounts.banking.index', 'accounts.chart.list'],
                ['Expenses', 'admin.accounts.expenses.index', 'accounts.expense.list'],
                ['Bank Accounts', 'admin.accounts.banks.list', 'accounts.chart.list'],
                ['Chart of Accounts', 'admin.accounts.chart-of-accounts.index', 'accounts.chart.list'],
            ],
            'Staff' => [
                ['Employees', 'admin.hrm.employees.index', 'hrm.employees.view'],
                ['Payrolls', 'admin.hrm.payrolls.index', 'hrm.payrolls.view'],
                ['Payroll Payments', 'admin.hrm.payroll-payments.index', 'hrm.payroll-payments.view'],
                ['Employee Advances', 'admin.hrm.employee-advances.index', 'hrm.employee-advances.view'],
            ],
            'More' => [
                ['Inventory', 'admin.inventory.dashboard', 'inventory.dashboard.view'],
                ['Leads', 'admin.crm.leads.index', 'crm.lead.view'],
                ['Tasks', 'admin.crm.tasks.index', 'crm.task.view'],
            ],
        ],
    ],

    'engineers' => [
        'name'        => 'Engineer',
        'description' => 'Your projects and stock requests',
        'area'        => 'admin',
        'home'        => 'admin.dashboard',
        'icon'        => 'M4 17h16M6 17v-3a6 6 0 0112 0v3M10 8V5h4v3M3 20h18',
        'default_for' => ['engineer', 'chiefengineer'],
        'roles'       => ['engineer', 'chiefengineer', 'admin', 'superadmin'],
        'menu'        => [
            'Work' => [
                ['Dashboard', 'admin.dashboard', null],
                ['Store Stock', 'admin.inventory.site_engineer.stock', 'inventory.site_engineer.stock.view'],
                ['My Stock Requests', 'admin.inventory.site_engineer.stock-requests.index', 'inventory.site_engineer.stock_request.view'],
                ['Projects', 'admin.projects.list', 'project.view'],
            ],
            'Inventory' => [
                ['Stock Requests', 'admin.inventory.stock-requests.index', 'inventory.stock_request.view'],
                ['Purchase Orders', 'admin.inventory.purchase-orders.index', 'inventory.purchase_order.view'],
                ['Stock Transfers', 'admin.inventory.stock-transfers.index', 'inventory.stock.transfer.view'],
                ['Stock Consumption', 'admin.inventory.stock-consumptions.index', 'inventory.stock.consumption.view'],
                ['Stock Receive', 'admin.inventory.stock-receives.index', 'inventory.stock.receive.view'],
                ['Stores', 'admin.inventory.stores.index', 'inventory.store.view'],
            ],
            'Reports' => [
                ['Stock In & Out', 'admin.inventory.reports.stock-movement', 'inventory.stock.ledger.view'],
                ['Product Ledger', 'admin.inventory.reports.product-ledger', 'inventory.stock.ledger.view'],
                ['Store Ledger', 'admin.inventory.reports.store-ledger', 'inventory.stock.ledger.view'],
                ['Project Ledger', 'admin.inventory.reports.project-ledger', 'inventory.stock.ledger.view'],
                ['Received from Suppliers', 'admin.inventory.reports.supplier-purchase-history', 'inventory.stock.ledger.view'],
                ['Total Stock Summary', 'admin.inventory.reports.total-stock-summary', 'inventory.stock.report.view'],
                ['Central Store Summary', 'admin.inventory.reports.office-store-summary', 'inventory.stock.report.view'],
                ['Project Store Summary', 'admin.inventory.reports.project-store-summary', 'inventory.stock.report.view'],
                ['Product Stock Summary', 'admin.inventory.reports.product-stock-summary', 'inventory.stock.report.view'],
                ['Low Stock', 'admin.inventory.reports.low-stock', 'inventory.stock.report.view'],
                ['Out of Stock', 'admin.inventory.reports.out-of-stock', 'inventory.stock.report.view'],
                ['Material Prices', 'admin.inventory.reports.product-cost', 'inventory.report.view'],
                ['Store Stock Value', 'admin.inventory.reports.store-stock-value', ['inventory.stock.report.view', 'inventory.report.view']],
                ['Stock Report', 'admin.reports.inventory.stocks-report', 'reports.inventory.stocks-report.view'],
                ['Project List', 'admin.reports.projects.project-list', 'reports.projects.project-list.view'],
            ],
        ],
    ],

    'suppliers' => [
        'name'        => 'Vendor',
        'description' => 'Your orders, bills and payments',
        'area'        => 'vendor',
        'home'        => 'vendor.home',
        'icon'        => 'M3 7h11v9H3zM14 10h4l3 3v3h-7zM7 19a2 2 0 100-4 2 2 0 000 4zM17 19a2 2 0 100-4 2 2 0 000 4z',
        'default_for' => ['supplier'],
    ],
];
