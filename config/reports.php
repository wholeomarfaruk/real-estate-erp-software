<?php

/**
 * Reports Configuration
 *
 * Define all available reports in the system.
 * Single source of truth for report metadata, services, and components.
 *
 * Structure:
 * 'category' => [
 *     'name' => 'Display name',
 *     'description' => 'Category description',
 *     'icon' => 'icon-name',
 *     'reports' => [
 *         'report-slug' => [
 *             'group' => 'Heading it is listed under', // optional
 *             'title' => 'Report title',
 *             'description' => 'Report description',
 *             'service' => ServiceClass::class,
 *             'component' => ComponentClass::class,
 *             'view' => 'view.path.to.component',
 *             'permission' => 'permission.name', // or a list, all of which are needed
 *             'route' => 'route.name', // only when it is not admin.reports.<category>.<report-slug>
 *         ],
 *     ],
 * ]
 */

return [
    'finance' => [
        'name' => 'Finance Reports',
        'description' => 'Bank statements, daily reports, cash flows, and financial summaries.',
        'icon' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="1" x2="12" y2="23"></line><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"></path></svg>',
        'reports' => [
            'daily-statement' => [
                'group' => 'Day and month',
                'title' => 'Daily Statement',
                'description' => 'Bank accounts ledger, receipts, and payments for a single day.',
                'service' => App\Services\Reports\Finance\DailyStatementService::class,
                'component' => App\Livewire\Admin\Reports\Finance\DailyStatement::class,
                'view' => 'livewire.admin.reports.finance.daily-statement',
                'permission' => 'reports.finance.daily-statement.view',
            ],

            'company-overview' => [
                'group' => 'Company accounts',
                'title' => 'Company Overview Report',
                'description' => 'One wide row per sale — flat, financials, installment plan, recovery & outstanding.',
                'service' => App\Services\Reports\Finance\CompanyOverviewService::class,
                'component' => App\Livewire\Admin\Reports\Finance\CompanyOverview::class,
                'view' => 'livewire.admin.reports.finance.company-overview',
                'permission' => 'reports.finance.company-overview.view',
            ],

            // Accounts reports — routed via reports.finance.<slug> aliases in
            // routes/admin.php that point at the existing accounts.reports.*
            // Livewire components (App\Services\Accounts\AccountReportService
            // powers all of these except 'statement').
            'profit-loss' => [
                'group' => 'Company accounts',
                'title' => 'Profit & Loss',
                'description' => 'Income, expense and net profit for a period, for the company or one project.',
                'service' => App\Services\Accounts\AccountReportService::class,
                'component' => App\Livewire\Admin\Accounts\Reports\ProfitLossReport::class,
                'view' => 'livewire.admin.accounts.reports.base-account-report',
                'permission' => 'accounts.report.view',
            ],

            'balance-sheet' => [
                'group' => 'Company accounts',
                'title' => 'Balance Sheet',
                'description' => 'Assets, liabilities and equity on a given date.',
                'service' => App\Services\Accounts\AccountReportService::class,
                'component' => App\Livewire\Admin\Accounts\Reports\BalanceSheetReport::class,
                'view' => 'livewire.admin.accounts.reports.balance-sheet-report',
                'permission' => 'accounts.report.view',
            ],

            'trial-balance' => [
                'group' => 'Company accounts',
                'title' => 'Trial Balance',
                'description' => 'Opening, period and closing debit/credit of every account.',
                'service' => App\Services\Accounts\AccountReportService::class,
                'component' => App\Livewire\Admin\Accounts\Reports\TrialBalanceReport::class,
                'view' => 'livewire.admin.accounts.reports.base-account-report',
                'permission' => 'accounts.report.view',
            ],

            'cash-flow' => [
                'group' => 'Company accounts',
                'title' => 'Cash Flow (Receipts & Payments)',
                'description' => 'Opening cash and bank, where money came from, where it went, and closing.',
                'service' => App\Services\Accounts\AccountReportService::class,
                'component' => App\Livewire\Admin\Accounts\Reports\CashFlowReport::class,
                'view' => 'livewire.admin.accounts.reports.base-account-report',
                'permission' => 'accounts.report.view',
            ],

            'monthly-summary' => [
                'group' => 'Day and month',
                'title' => 'Monthly Summary',
                'description' => 'Money in, money out, income, expense and profit of each month.',
                'service' => App\Services\Accounts\AccountReportService::class,
                'component' => App\Livewire\Admin\Accounts\Reports\MonthlySummaryReport::class,
                'view' => 'livewire.admin.accounts.reports.base-account-report',
                'permission' => 'accounts.report.view',
            ],

            'monthly-expense' => [
                'group' => 'Day and month',
                'title' => 'Monthly Expense',
                'description' => 'Every expense head with one column per month.',
                'service' => App\Services\Accounts\AccountReportService::class,
                'component' => App\Livewire\Admin\Accounts\Reports\MonthlyExpenseReport::class,
                'view' => 'livewire.admin.accounts.reports.base-account-report',
                'permission' => 'accounts.report.view',
            ],

            'daily-summary' => [
                'group' => 'Day and month',
                'title' => 'Daily Summary',
                'description' => 'Money in, money out and expense booked, day by day.',
                'service' => App\Services\Accounts\AccountReportService::class,
                'component' => App\Livewire\Admin\Accounts\Reports\DailySummaryReport::class,
                'view' => 'livewire.admin.accounts.reports.base-account-report',
                'permission' => 'accounts.report.view',
            ],

            'expense' => [
                'group' => 'Expenses and projects',
                'title' => 'Expense Report',
                'description' => 'Every expense entry with its project, for all projects or one.',
                'service' => App\Services\Accounts\AccountReportService::class,
                'component' => App\Livewire\Admin\Accounts\Reports\ExpenseReport::class,
                'view' => 'livewire.admin.accounts.reports.base-account-report',
                'permission' => 'accounts.report.view',
            ],

            'project-wise-expense' => [
                'group' => 'Expenses and projects',
                'title' => 'Project Wise Expense',
                'description' => 'Material and other expense totalled per project.',
                'service' => App\Services\Accounts\AccountReportService::class,
                'component' => App\Livewire\Admin\Accounts\Reports\ProjectWiseExpenseReport::class,
                'view' => 'livewire.admin.accounts.reports.base-account-report',
                'permission' => 'accounts.report.view',
            ],

            'project-profit' => [
                'group' => 'Expenses and projects',
                'title' => 'Project Wise Profit & Loss',
                'description' => 'Collection, cost, income and profit side by side per project.',
                'service' => App\Services\Accounts\AccountReportService::class,
                'component' => App\Livewire\Admin\Accounts\Reports\ProjectProfitReport::class,
                'view' => 'livewire.admin.accounts.reports.base-account-report',
                'permission' => 'accounts.report.view',
            ],

            'payment' => [
                'group' => 'Money and ledgers',
                'title' => 'Payment Report',
                'description' => 'Money paid out of cash and bank, with payee and reference.',
                'service' => App\Services\Accounts\AccountReportService::class,
                'component' => App\Livewire\Admin\Accounts\Reports\PaymentReport::class,
                'view' => 'livewire.admin.accounts.reports.base-account-report',
                'permission' => 'accounts.report.view',
            ],

            'collection' => [
                'group' => 'Money and ledgers',
                'title' => 'Collection Report',
                'description' => 'Money received in cash and bank, with payer and reference.',
                'service' => App\Services\Accounts\AccountReportService::class,
                'component' => App\Livewire\Admin\Accounts\Reports\CollectionReport::class,
                'view' => 'livewire.admin.accounts.reports.base-account-report',
                'permission' => 'accounts.report.view',
            ],

            'cash-book' => [
                'group' => 'Money and ledgers',
                'title' => 'Cash Book',
                'description' => 'Cash account register with running balance.',
                'service' => App\Services\Accounts\AccountReportService::class,
                'component' => App\Livewire\Admin\Accounts\Reports\CashBookReport::class,
                'view' => 'livewire.admin.accounts.reports.base-account-report',
                'permission' => 'accounts.report.view',
            ],

            'bank-book' => [
                'group' => 'Money and ledgers',
                'title' => 'Bank Book',
                'description' => 'Bank and mobile banking register with running balance.',
                'service' => App\Services\Accounts\AccountReportService::class,
                'component' => App\Livewire\Admin\Accounts\Reports\BankBookReport::class,
                'view' => 'livewire.admin.accounts.reports.base-account-report',
                'permission' => 'accounts.report.view',
            ],

            'account-ledger' => [
                'group' => 'Money and ledgers',
                'title' => 'Account Ledger',
                'description' => 'Full transaction history and running balance for any account.',
                'service' => App\Services\Accounts\AccountReportService::class,
                'component' => App\Livewire\Admin\Accounts\Reports\AccountLedgerReport::class,
                'view' => 'livewire.admin.accounts.reports.base-account-report',
                'permission' => 'accounts.report.view',
            ],

            'assets' => [
                'group' => 'Money and ledgers',
                'title' => 'Assets Report',
                'description' => 'Asset accounts and their balances on a given date.',
                'service' => App\Services\Accounts\AccountReportService::class,
                'component' => App\Livewire\Admin\Accounts\Reports\AssetReport::class,
                'view' => 'livewire.admin.accounts.reports.base-account-report',
                'permission' => 'accounts.report.view',
            ],

            'liability' => [
                'group' => 'Money and ledgers',
                'title' => 'Liability Report',
                'description' => 'Liability accounts and their balances on a given date.',
                'service' => App\Services\Accounts\AccountReportService::class,
                'component' => App\Livewire\Admin\Accounts\Reports\LiabilityReport::class,
                'view' => 'livewire.admin.accounts.reports.base-account-report',
                'permission' => 'accounts.report.view',
            ],

            'customer-ledger' => [
                'group' => 'Customers, suppliers and staff',
                'title' => 'Customer Ledger',
                'description' => 'Installments due against money received, per customer.',
                'service' => App\Services\Accounts\AccountReportService::class,
                'component' => App\Livewire\Admin\Accounts\Reports\CustomerLedgerReport::class,
                'view' => 'livewire.admin.accounts.reports.base-account-report',
                'permission' => 'accounts.report.view',
            ],

            'customer-due' => [
                'group' => 'Customers, suppliers and staff',
                'title' => 'Customer Due (Aging)',
                'description' => 'Who owes how much and how many days late.',
                'service' => App\Services\Accounts\AccountReportService::class,
                'component' => App\Livewire\Admin\Accounts\Reports\CustomerDueReport::class,
                'view' => 'livewire.admin.accounts.reports.base-account-report',
                'permission' => 'accounts.report.view',
            ],

            'supplier-ledger' => [
                'group' => 'Customers, suppliers and staff',
                'title' => 'Supplier Ledger',
                'description' => 'Bills against payments and advances, per supplier.',
                'service' => App\Services\Accounts\AccountReportService::class,
                'component' => App\Livewire\Admin\Accounts\Reports\SupplierLedgerReport::class,
                'view' => 'livewire.admin.accounts.reports.base-account-report',
                'permission' => 'accounts.report.view',
            ],

            'supplier-due' => [
                'group' => 'Customers, suppliers and staff',
                'title' => 'Supplier Due (Aging)',
                'description' => 'Unpaid supplier bills by how many days late.',
                'service' => App\Services\Accounts\AccountReportService::class,
                'component' => App\Livewire\Admin\Accounts\Reports\SupplierDueReport::class,
                'view' => 'livewire.admin.accounts.reports.base-account-report',
                'permission' => 'accounts.report.view',
            ],

            'salary' => [
                'group' => 'Customers, suppliers and staff',
                'title' => 'Salary Report',
                'description' => 'Salary, paid and due of each employee per month.',
                'service' => App\Services\Accounts\AccountReportService::class,
                'component' => App\Livewire\Admin\Accounts\Reports\SalaryReport::class,
                'view' => 'livewire.admin.accounts.reports.base-account-report',
                'permission' => 'accounts.report.view',
            ],

            'employee-advance' => [
                'group' => 'Customers, suppliers and staff',
                'title' => 'Employee Advance Due',
                'description' => 'Staff advances that are not recovered yet.',
                'service' => App\Services\Accounts\AccountReportService::class,
                'component' => App\Livewire\Admin\Accounts\Reports\EmployeeAdvanceReport::class,
                'view' => 'livewire.admin.accounts.reports.base-account-report',
                'permission' => 'accounts.report.view',
            ],

            'statement' => [
                'group' => 'Money and ledgers',
                'title' => 'Statement Report',
                'description' => 'Bank, project or property statement with date-range presets.',
                'service' => App\Services\Accounts\StatementReportService::class,
                'component' => App\Livewire\Admin\Accounts\Reports\StatementReport::class,
                'view' => 'livewire.admin.accounts.reports.statement-report',
                'permission' => 'accounts.reports.statement.view',
            ],
        ],
    ],

    'sales' => [
        'name' => 'Sales & Rents Reports',
        'description' => 'Complete picture of bookings, leases, cancellations and salesperson achievement.',
        'icon' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/></svg>',
        'reports' => [
            'regular-client-statement' => [
                'title' => 'Regular Client Statement',
                'description' => 'All clients with outstanding balances regardless of overdue status.',
                'service' => App\Services\Reports\Sales\RegularClientStatementService::class,
                'component' => App\Livewire\Admin\Reports\Sales\RegularClientStatement::class,
                'view' => 'livewire.admin.reports.sales.regular-client-statement',
                'permission' => 'reports.sales.regular-client-statement.view',
            ],

            'client-wise-statement' => [
                'title' => 'Client Wise Statement',
                'description' => 'Detailed sales and rent transactions for a specific client.',
                'service' => App\Services\Reports\Sales\ClientWiseStatementService::class,
                'component' => App\Livewire\Admin\Reports\Sales\ClientWiseStatement::class,
                'view' => 'livewire.admin.reports.sales.client-wise-statement',
                'permission' => 'reports.sales.client-wise-statement.view',
            ],

            'overdue-client-statement' => [
                'title' => 'Overdue Client Statement',
                'description' => 'Clients with one or more overdue installments.',
                'service' => App\Services\Reports\Sales\OverdueClientStatementService::class,
                'component' => App\Livewire\Admin\Reports\Sales\OverdueClientStatement::class,
                'view' => 'livewire.admin.reports.sales.overdue-client-statement',
                'permission' => 'reports.sales.overdue-client-statement.view',
            ],

            'classified-client-statement' => [
                'title' => 'Classified Client Statement',
                'description' => 'High-risk clients with more than 3 overdue installments requiring collection action.',
                'service' => App\Services\Reports\Sales\ClassifiedClientStatementService::class,
                'component' => App\Livewire\Admin\Reports\Sales\ClassifiedClientStatement::class,
                'view' => 'livewire.admin.reports.sales.classified-client-statement',
                'permission' => 'reports.sales.classified-client-statement.view',
            ],

            // 'detailed-client-statement' => [
            //     'title' => 'Detailed Client Statement',
            //     'description' => 'Single client ledger with full payment schedule and history.',
            //     'service' => App\Services\Reports\Sales\DetailedClientStatementService::class,
            //     'component' => App\Livewire\Admin\Reports\Sales\DetailedClientStatement::class,
            //     'view' => 'livewire.admin.reports.sales.detailed-client-statement',
            //     'permission' => 'reports.sales.detailed-client-statement.view',
            // ],

            'all-client-statement' => [
                'title' => 'All Client Statement',
                'description' => 'Master statement of all clients with outstanding balances — total, paid, outstanding, overdue amount, scheduled & overdue installments.',
                'service' => App\Services\Reports\Sales\AllClientStatementService::class,
                'component' => App\Livewire\Admin\Reports\Sales\AllClientStatement::class,
                'view' => 'livewire.admin.reports.sales.all-client-statement',
                'permission' => 'reports.sales.all-client-statement.view',
            ],

            // 'upcoming-installments' => [
            //     'title' => 'Upcoming Installments',
            //     'description' => 'Installments due within the next 7, 15, or 30 days.',
            //     'service' => App\Services\Reports\Sales\UpcomingInstallmentsService::class,
            //     'component' => App\Livewire\Admin\Reports\Sales\UpcomingInstallments::class,
            //     'view' => 'livewire.admin.reports.sales.upcoming-installments',
            //     'permission' => 'reports.sales.upcoming-installments.view',
            // ],

            // 'collection-performance' => [
            //     'title' => 'Collection Performance',
            //     'description' => 'Monthly collection target vs. actual with performance metrics.',
            //     'service' => App\Services\Reports\Sales\CollectionPerformanceService::class,
            //     'component' => App\Livewire\Admin\Reports\Sales\CollectionPerformance::class,
            //     'view' => 'livewire.admin.reports.sales.collection-performance',
            //     'permission' => 'reports.sales.collection-performance.view',
            // ],

            // 'defaulter-report' => [
            //     'title' => 'Defaulter Report',
            //     'description' => 'Clients with no payment received in the last X months.',
            //     'service' => App\Services\Reports\Sales\DefaulterReportService::class,
            //     'component' => App\Livewire\Admin\Reports\Sales\DefaulterReport::class,
            //     'view' => 'livewire.admin.reports.sales.defaulter-report',
            //     'permission' => 'reports.sales.defaulter-report.view',
            // ],

            // 'aging-outstanding' => [
            //     'title' => 'Aging Outstanding',
            //     'description' => 'Outstanding amounts grouped into age buckets (0-30, 31-60, 61-90, etc.).',
            //     'service' => App\Services\Reports\Sales\AgingOutstandingService::class,
            //     'component' => App\Livewire\Admin\Reports\Sales\AgingOutstanding::class,
            //     'view' => 'livewire.admin.reports.sales.aging-outstanding',
            //     'permission' => 'reports.sales.aging-outstanding.view',
            // ],

            // 'rent-collection' => [
            //     'title' => 'Rent Collection Report',
            //     'description' => 'Tenant rent status, payment history, and collection metrics.',
            //     'service' => App\Services\Reports\Sales\RentCollectionService::class,
            //     'component' => App\Livewire\Admin\Reports\Sales\RentCollection::class,
            //     'view' => 'livewire.admin.reports.sales.rent-collection',
            //     'permission' => 'reports.sales.rent-collection.view',
            // ],
        ],
    ],

    'projects' => [
        'name' => 'Projects Reports',
        'description' => 'Project progress, sales, collections, properties and units.',
        'icon' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 21h18M5 21V7l8-4v18M19 21V11l-6-4"/></svg>',
        'reports' => [
            'sales-collection' => [
                'title' => 'Project Sales & Collection',
                'description' => 'Project status, flats sold, collections and dues for today or any dates.',
                'service' => App\Services\Reports\Projects\SalesCollectionService::class,
                'component' => App\Livewire\Admin\Reports\Projects\SalesCollection::class,
                'view' => 'livewire.admin.reports.projects.sales-collection',
                'permission' => 'reports.finance.company-overview.view',
            ],

            'project-list' => [
                'title' => 'Project List',
                'description' => 'All projects with type, location, area, budget, progress and counts.',
                'service' => App\Services\Reports\Projects\ProjectListService::class,
                'component' => App\Livewire\Admin\Reports\Projects\ProjectList::class,
                'view' => 'livewire.admin.reports.projects.project-list',
                'permission' => 'reports.projects.project-list.view',
            ],

            'property-list' => [
                'title' => 'Property List',
                'description' => 'All properties with their project, type, area and unit counts.',
                'service' => App\Services\Reports\Projects\PropertyListService::class,
                'component' => App\Livewire\Admin\Reports\Projects\PropertyList::class,
                'view' => 'livewire.admin.reports.projects.property-list',
                'permission' => 'reports.projects.property-list.view',
            ],
        ],
    ],

    'hr' => [
        'name' => 'HR Reports',
        'description' => 'Employees, salary, payroll and staff advances.',
        'icon' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><line x1="19" y1="8" x2="19" y2="14"/><line x1="22" y1="11" x2="16" y2="11"/></svg>',
        'reports' => [
            'employee-list' => [
                'group' => 'Employees',
                'title' => 'Employee List',
                'description' => 'Everyone with department, designation, phone, joining date and service time.',
                'service' => App\Services\Reports\Hr\HrReportService::class,
                'component' => App\Livewire\Admin\Reports\TableReport::class,
                'view' => 'livewire.admin.reports.table-report',
                'permission' => 'hrm.employees.view',
            ],

            'department-summary' => [
                'group' => 'Employees',
                'title' => 'Department Summary',
                'description' => 'People and monthly salary cost of each department.',
                'service' => App\Services\Reports\Hr\HrReportService::class,
                'component' => App\Livewire\Admin\Reports\TableReport::class,
                'view' => 'livewire.admin.reports.table-report',
                'permission' => ['hrm.employees.view', 'hrm.salary-structures.view'],
            ],

            'joining-exit' => [
                'group' => 'Employees',
                'title' => 'Joining & Exit',
                'description' => 'Who joined and who left in a period.',
                'service' => App\Services\Reports\Hr\HrReportService::class,
                'component' => App\Livewire\Admin\Reports\TableReport::class,
                'view' => 'livewire.admin.reports.table-report',
                'permission' => 'hrm.employees.view',
            ],

            'salary-structure' => [
                'group' => 'Salary and advance',
                'title' => 'Salary Structure',
                'description' => 'Basic, allowances and gross salary of each active employee.',
                'service' => App\Services\Reports\Hr\HrReportService::class,
                'component' => App\Livewire\Admin\Reports\TableReport::class,
                'view' => 'livewire.admin.reports.table-report',
                'permission' => 'hrm.salary-structures.view',
            ],

            'salary-sheet' => [
                'group' => 'Salary and advance',
                'title' => 'Salary Sheet',
                'description' => 'Salary of every employee for a month with bonus, deduction, paid and due.',
                'service' => App\Services\Reports\Hr\HrReportService::class,
                'component' => App\Livewire\Admin\Reports\TableReport::class,
                'view' => 'livewire.admin.reports.table-report',
                'permission' => 'hrm.payrolls.view',
            ],

            'payroll-summary' => [
                'group' => 'Salary and advance',
                'title' => 'Monthly Payroll Summary',
                'description' => 'Total salary, paid and due of each month.',
                'service' => App\Services\Reports\Hr\HrReportService::class,
                'component' => App\Livewire\Admin\Reports\TableReport::class,
                'view' => 'livewire.admin.reports.table-report',
                'permission' => 'hrm.payrolls.view',
            ],

            'salary-payments' => [
                'group' => 'Salary and advance',
                'title' => 'Salary Payments',
                'description' => 'Every salary payment with date, method and reference.',
                'service' => App\Services\Reports\Hr\HrReportService::class,
                'component' => App\Livewire\Admin\Reports\TableReport::class,
                'view' => 'livewire.admin.reports.table-report',
                'permission' => 'hrm.payroll-payments.view',
            ],

            'advance-register' => [
                'group' => 'Salary and advance',
                'title' => 'Employee Advance Register',
                'description' => 'Advances given, recovered and remaining.',
                'service' => App\Services\Reports\Hr\HrReportService::class,
                'component' => App\Livewire\Admin\Reports\TableReport::class,
                'view' => 'livewire.admin.reports.table-report',
                'permission' => 'hrm.employee-advances.view',
            ],
        ],
    ],

    'marketing' => [
        'name' => 'Marketing Reports',
        'description' => 'Where leads come from, how many buy, and how campaigns and messages perform.',
        'icon' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 11l18-5v12L3 14v-3z"/><path d="M11.6 16.8a3 3 0 1 1-5.8-1.6"/></svg>',
        'reports' => [
            'lead-source' => [
                'group' => 'Leads',
                'title' => 'Lead Source Performance',
                'description' => 'Leads, won and lost by source, to see which channel works.',
                'service' => App\Services\Reports\Marketing\MarketingReportService::class,
                'component' => App\Livewire\Admin\Reports\TableReport::class,
                'view' => 'livewire.admin.reports.table-report',
                'permission' => 'crm.lead.view',
            ],

            'project-leads' => [
                'group' => 'Leads',
                'title' => 'Project Wise Leads',
                'description' => 'Interest and conversion for each project.',
                'service' => App\Services\Reports\Marketing\MarketingReportService::class,
                'component' => App\Livewire\Admin\Reports\TableReport::class,
                'view' => 'livewire.admin.reports.table-report',
                'permission' => 'crm.lead.view',
            ],

            'monthly-leads' => [
                'group' => 'Leads',
                'title' => 'Monthly Leads',
                'description' => 'Leads that came in each month and how many were won.',
                'service' => App\Services\Reports\Marketing\MarketingReportService::class,
                'component' => App\Livewire\Admin\Reports\TableReport::class,
                'view' => 'livewire.admin.reports.table-report',
                'permission' => 'crm.lead.view',
            ],

            'lost-leads' => [
                'group' => 'Leads',
                'title' => 'Lost Leads',
                'description' => 'Lost leads with source, project and the reason.',
                'service' => App\Services\Reports\Marketing\MarketingReportService::class,
                'component' => App\Livewire\Admin\Reports\TableReport::class,
                'view' => 'livewire.admin.reports.table-report',
                'permission' => 'crm.lead.view',
            ],

            'campaign-performance' => [
                'group' => 'Campaigns and messages',
                'title' => 'Campaign Performance',
                'description' => 'Messages sent, delivered and failed for each campaign.',
                'service' => App\Services\Reports\Marketing\MarketingReportService::class,
                'component' => App\Livewire\Admin\Reports\TableReport::class,
                'view' => 'livewire.admin.reports.table-report',
                'permission' => 'marketing.campaign.view',
            ],

            'message-delivery' => [
                'group' => 'Campaigns and messages',
                'title' => 'SMS & Email Delivery',
                'description' => 'Messages sent, delivered and failed, day by day.',
                'service' => App\Services\Reports\Marketing\MarketingReportService::class,
                'component' => App\Livewire\Admin\Reports\TableReport::class,
                'view' => 'livewire.admin.reports.table-report',
                'permission' => 'marketing.message.view',
            ],

            'audience-summary' => [
                'group' => 'Campaigns and messages',
                'title' => 'Audience Summary',
                'description' => 'People and campaigns of each audience.',
                'service' => App\Services\Reports\Marketing\MarketingReportService::class,
                'component' => App\Livewire\Admin\Reports\TableReport::class,
                'view' => 'livewire.admin.reports.table-report',
                'permission' => 'marketing.audience.view',
            ],
        ],
    ],

    'inventory' => [
        'name' => 'Inventory Reports',
        'description' => 'Stock levels, purchases, supplier dues and material consumption across warehouses.',
        'icon' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/><polyline points="3.27 6.96 12 12.01 20.73 6.96"/><line x1="12" y1="22.08" x2="12" y2="12"/></svg>',
        'reports' => [
            'stocks-report' => [
                'group' => 'Stock now',
                'title' => 'Stocks Report',
                'description' => 'Current stock balances by product and store with quantity and value.',
                'service' => App\Services\Reports\Inventory\StocksReportService::class,
                'component' => App\Livewire\Admin\Reports\Inventory\StocksReport::class,
                'view' => 'livewire.admin.reports.inventory.stocks-report',
                'permission' => 'reports.inventory.stocks-report.view',
            ],

            // Pages of the inventory module; they have no export service.
            'product-ledger' => [
                'group' => 'Movement and ledgers',
                'title' => 'Product Ledger',
                'description' => 'Every stock movement of a product with running balance.',
                'route' => 'admin.inventory.reports.product-ledger',
                'permission' => 'inventory.stock.ledger.view',
            ],
            'store-ledger' => [
                'group' => 'Movement and ledgers',
                'title' => 'Store Ledger',
                'description' => 'Every stock movement of a store with running balance.',
                'route' => 'admin.inventory.reports.store-ledger',
                'permission' => 'inventory.stock.ledger.view',
            ],
            'project-ledger' => [
                'group' => 'Movement and ledgers',
                'title' => 'Project Ledger',
                'description' => 'Materials that moved in and out for a project.',
                'route' => 'admin.inventory.reports.project-ledger',
                'permission' => 'inventory.stock.ledger.view',
            ],
            'stock-movement' => [
                'group' => 'Movement and ledgers',
                'title' => 'Stock Movement Report',
                'description' => 'All stock in and out by date, store and product.',
                'route' => 'admin.inventory.reports.stock-movement',
                'permission' => 'inventory.stock.ledger.view',
            ],
            'supplier-purchase-history' => [
                'group' => 'Purchase and cost',
                'title' => 'Supplier Purchase History',
                'description' => 'Materials received from each supplier.',
                'route' => 'admin.inventory.reports.supplier-purchase-history',
                'permission' => 'inventory.stock.ledger.view',
            ],
            'total-stock-summary' => [
                'group' => 'Stock now',
                'title' => 'Total Stock Summary',
                'description' => 'Current stock across all stores.',
                'route' => 'admin.inventory.reports.total-stock-summary',
                'permission' => 'inventory.stock.report.view',
            ],
            'office-store-summary' => [
                'group' => 'Stock now',
                'title' => 'Central Store Summary',
                'description' => 'Current stock in the central stores.',
                'route' => 'admin.inventory.reports.office-store-summary',
                'permission' => 'inventory.stock.report.view',
            ],
            'project-store-summary' => [
                'group' => 'Stock now',
                'title' => 'Project Store Summary',
                'description' => 'Current stock in the project stores.',
                'route' => 'admin.inventory.reports.project-store-summary',
                'permission' => 'inventory.stock.report.view',
            ],
            'product-stock-summary' => [
                'group' => 'Stock now',
                'title' => 'Product Stock Summary',
                'description' => 'Total quantity of each product across stores.',
                'route' => 'admin.inventory.reports.product-stock-summary',
                'permission' => 'inventory.stock.report.view',
            ],
            'product-cost' => [
                'group' => 'Purchase and cost',
                'title' => 'Product Wise Cost',
                'description' => 'Purchase rates and cost of each product.',
                'route' => 'admin.inventory.reports.product-cost',
                'permission' => 'inventory.report.view',
            ],
            'low-stock' => [
                'group' => 'Stock now',
                'title' => 'Low Stock Report',
                'description' => 'Products at or below their minimum stock.',
                'route' => 'admin.inventory.reports.low-stock',
                'permission' => 'inventory.stock.report.view',
            ],
            'out-of-stock' => [
                'group' => 'Stock now',
                'title' => 'Out Of Stock Report',
                'description' => 'Products with no stock left.',
                'route' => 'admin.inventory.reports.out-of-stock',
                'permission' => 'inventory.stock.report.view',
            ],
            'store-stock-value' => [
                'group' => 'Stock now',
                'title' => 'Store Stock Value Summary',
                'description' => 'Total stock value of each store.',
                'route' => 'admin.inventory.reports.store-stock-value',
                'permission' => ['inventory.stock.report.view', 'inventory.report.view'],
            ],
        ],
    ],
];
