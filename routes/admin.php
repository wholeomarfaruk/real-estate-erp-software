<?php

use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\Admin\Accounts\AccountReportExportController;
use App\Http\Controllers\Admin\Projects\ProjectPdfController;
use App\Http\Controllers\Admin\Accounts\DailyStatementReportController;
use App\Http\Controllers\Admin\Accounts\StatementReportController;
use App\Http\Controllers\Admin\Accounts\TransactionAttachmentController;
use App\Http\Controllers\Admin\FileUploadController;
use App\Http\Controllers\Admin\Hrm\PayrollDocumentController;
use App\Http\Controllers\Admin\Inventory\PurchaseOrderDocumentController;
use App\Http\Controllers\Admin\Inventory\SupplierPurchaseOrderDownloadController;
use App\Http\Controllers\Admin\Property\ReceiptController;
use App\Http\Controllers\Admin\PushSubscriptionController;
use Illuminate\Support\Facades\Route;

Route::get('/dashboard', \App\Livewire\Admin\Dashboard\Dashboard::class)->name('dashboard');

Route::post('/push-subscriptions', [PushSubscriptionController::class, 'store'])->name('push-subscriptions.store');
Route::delete('/push-subscriptions', [PushSubscriptionController::class, 'destroy'])->name('push-subscriptions.destroy');
Route::post('/push-subscriptions/test', [PushSubscriptionController::class, 'test'])->middleware('throttle:5,1')->name('push-subscriptions.test');

// CRM - Customers
Route::get('/crm/customers', App\Livewire\Admin\Customers\CustomerList::class)->name('crm.customers.index');
Route::get('/crm/customers/{customer}', App\Livewire\Admin\Customers\CustomerShow::class)->name('crm.customers.show');

// CRM - Leads
Route::get('/crm/leads', App\Livewire\Admin\Crm\Lead\LeadList::class)->name('crm.leads.index');
Route::get('/crm/leads/{lead}', App\Livewire\Admin\Crm\Lead\LeadShow::class)->name('crm.leads.show');

// CRM - Lead Sources
Route::get('/crm/lead-sources', App\Livewire\Admin\Crm\LeadSource\LeadSourceList::class)->name('crm.lead-sources.index');

// CRM - Tasks
Route::get('/crm/tasks', App\Livewire\Admin\Crm\Task\CrmTaskList::class)->name('crm.tasks.index');

// Profile and Settings
Route::get('/profile', App\Livewire\Admin\Profile\Profile::class)->name('profile');
Route::get('/settings', App\Livewire\Admin\Settings\Settings::class)->name('settings');
Route::get('/settings/sms-gateway', App\Livewire\Admin\Settings\SmsGatewayList::class)->middleware('can:settings.sms_gateway.view')->name('settings.sms-gateway');
Route::get('/settings/smtp', App\Livewire\Admin\Settings\SmtpConfig::class)->middleware('can:settings.smtp.view')->name('settings.smtp');
Route::get('/settings/notifications', App\Livewire\Admin\Settings\NotificationSettings::class)->middleware('can:settings.notifications.view')->name('settings.notifications');
Route::get('/settings/queue', App\Livewire\Admin\Settings\QueueSettings::class)->middleware('can:settings.queue.view')->name('settings.queue');

// permissions
Route::get('/permissions/roles', App\Livewire\Admin\Permissions\RoleList::class)->name('roles.list');
Route::get('/permissions/role/create', App\Livewire\Admin\Permissions\RoleCreate::class)->name('roles.create');
Route::get('/permissions/role/edit/{id}', App\Livewire\Admin\Permissions\RoleEdit::class)->name('roles.edit');

// projects
Route::get('/projects', App\Livewire\Admin\Projects\ProjectList::class)->name('projects.list');
Route::get('/projects/{project}/details', App\Livewire\Admin\Projects\ProjectDetails::class)->name('projects.details');
Route::get('/projects/{project}/estimates', App\Livewire\Admin\Projects\ProjectEstimates::class)->name('projects.estimates');
Route::get('/projects/{project}/consumption', App\Livewire\Admin\Projects\ProjectConsumption::class)->name('projects.consumption');
Route::get('/projects/{project}/expenses', App\Livewire\Admin\Projects\ProjectExpenses::class)->name('projects.expenses');
Route::get('/projects/{project}/reports', App\Livewire\Admin\Projects\ProjectReports::class)->name('projects.reports');
Route::get('/projects/{project}/pdf/details', [ProjectPdfController::class, 'details'])->name('projects.pdf.details');
Route::get('/projects/{project}/estimates/{estimate}/pdf', [ProjectPdfController::class, 'estimate'])->name('projects.estimates.pdf');

// properties (linked to projects) - Property Management module
Route::get('/projects/properties', App\Livewire\Admin\Properties\PropertyList::class)->name('projects.properties');
Route::get('/projects/properties/create', App\Livewire\Admin\Properties\PropertyCreate::class)->name('projects.properties.create');
Route::get('/projects/properties/{property}/details', App\Livewire\Admin\Properties\PropertyDetails::class)->name('projects.properties.details');
Route::get('/projects/properties/{property}/floors', App\Livewire\Admin\Properties\FloorList::class)->name('projects.properties.floors');
Route::get('/projects/properties/{property}/floors/create', App\Livewire\Admin\Properties\FloorForm::class)->name('projects.properties.floors.create');
Route::get('/projects/properties/{property}/floors/{floor}/edit', App\Livewire\Admin\Properties\FloorForm::class)->name('projects.properties.floors.edit');
Route::get('/projects/properties/{property}/floors/{floor}', App\Livewire\Admin\Properties\FloorView::class)->name('projects.properties.floors.view');
Route::get('/projects/properties/{property}/units', App\Livewire\Admin\Properties\UnitList::class)->name('projects.properties.units');
Route::get('/projects/properties/{property}/units/create', App\Livewire\Admin\Properties\UnitForm::class)->name('projects.properties.units.create');
Route::get('/projects/properties/{property}/units/{unit}/edit', App\Livewire\Admin\Properties\UnitForm::class)->name('projects.properties.units.edit');
Route::get('/projects/properties/{property}/units/{unit}', App\Livewire\Admin\Properties\UnitView::class)->name('projects.properties.units.view');
Route::get('/projects/properties/{property}/overview', App\Livewire\Admin\Properties\Overview::class)->name('projects.properties.overview');

// project calendar
Route::get('/project-calendar', App\Livewire\Admin\Projects\ProjectCalendar::class)->name('project.calendar');
// units (project-level)
Route::get('/units', App\Livewire\Admin\Projects\UnitList::class)->name('units.list');
Route::get('/units/create', App\Livewire\Admin\Projects\UnitForm::class)->name('units.create');
Route::get('/units/{unit}/edit', App\Livewire\Admin\Projects\UnitForm::class)->name('units.edit');
Route::get('/units/{unit}', App\Livewire\Admin\Projects\UnitView::class)->name('units.view');

// materials
Route::get('/materials/categories', App\Livewire\Admin\Materials\ProductCategories::class)->middleware('can:inventory.product_category.view')->name('materials.categories');
Route::get('/materials/brands', App\Livewire\Admin\Materials\ProductBrands::class)->middleware('can:inventory.product.view')->name('materials.brands');
Route::get('/materials/products', App\Livewire\Admin\Materials\Products::class)->middleware('can:inventory.product.view')->name('materials.products');
Route::get('/materials/units', App\Livewire\Admin\Materials\ProductUnits::class)->middleware('can:inventory.product_unit.view')->name('materials.units');

// inventory dashboard
Route::get('/inventory/dashboard', App\Livewire\Admin\Inventory\Dashboard\InventoryDashboard::class)
    ->middleware('can:inventory.dashboard.view')
    ->name('inventory.dashboard');

// inventory stores
Route::get('/inventory/stores', App\Livewire\Admin\Inventory\Store\StoreList::class)->name('inventory.stores.index');
Route::get('/inventory/stores/create', App\Livewire\Admin\Inventory\Store\StoreForm::class)->name('inventory.stores.create');
Route::get('/inventory/stores/{store}/edit', App\Livewire\Admin\Inventory\Store\StoreForm::class)->name('inventory.stores.edit');

// inventory stock consumptions
Route::get('/inventory/stock-consumptions', App\Livewire\Admin\Inventory\StockConsumption\StockConsumptionList::class)->name('inventory.stock-consumptions.index');
Route::get('/inventory/stock-consumptions/create', App\Livewire\Admin\Inventory\StockConsumption\StockConsumptionForm::class)->name('inventory.stock-consumptions.create');
Route::get('/inventory/stock-consumptions/{stockConsumption}/edit', App\Livewire\Admin\Inventory\StockConsumption\StockConsumptionForm::class)->name('inventory.stock-consumptions.edit');
Route::get('/inventory/stock-consumptions/{stockConsumption}', App\Livewire\Admin\Inventory\StockConsumption\StockConsumptionView::class)->name('inventory.stock-consumptions.show');

// supplier module
Route::prefix('supplier')->name('supplier.')->group(function (): void {
    Route::get('/suppliers', App\Livewire\Admin\Supplier\Supplier\SupplierList::class)
        ->middleware('can:supplier.list.view')
        ->name('suppliers.index');

    Route::get('/suppliers/create', App\Livewire\Admin\Supplier\Supplier\SupplierForm::class)
        ->middleware('can:supplier.create')
        ->name('suppliers.create');

    Route::get('/suppliers/{supplier}', App\Livewire\Admin\Supplier\Supplier\SupplierView::class)
        ->middleware('can:supplier.view')
        ->name('suppliers.view');

    // Supplier Detail — four tab modules (Details · Invoices · Purchase Orders · Advance Payments)
    Route::get('/suppliers/{supplier}/show',          App\Livewire\Suppliers\Show\Details::class)->name('suppliers.show.details');
    Route::get('/suppliers/{supplier}/show/invoices', App\Livewire\Suppliers\Show\Invoices::class)->name('suppliers.show.invoices');
    Route::get('/suppliers/{supplier}/show/orders',   App\Livewire\Suppliers\Show\Orders::class)->name('suppliers.show.orders');
    Route::get('/suppliers/{supplier}/show/advances', App\Livewire\Suppliers\Show\Advances::class)->name('suppliers.show.advances');

    Route::get('/suppliers/{supplier}/edit', App\Livewire\Admin\Supplier\Supplier\SupplierForm::class)
        ->middleware('can:supplier.edit')
        ->name('suppliers.edit');

    Route::get('/suppliers/{supplier}/purchase-orders/download', [SupplierPurchaseOrderDownloadController::class, 'download'])
        ->middleware('can:supplier.view')
        ->name('suppliers.purchase-orders.download');
});

// inventory suppliers alias (redirects to supplier module)
Route::get('/suppliers/list', App\Livewire\Admin\Supplier\Supplier\SupplierList::class)->name('inventory.suppliers.index');
Route::get('/suppliers/list/create', App\Livewire\Admin\Supplier\Supplier\SupplierForm::class)->name('inventory.suppliers.create');
Route::get('/suppliers/list/{supplier}/edit', App\Livewire\Admin\Supplier\Supplier\SupplierForm::class)->name('inventory.suppliers.edit');
Route::get('/suppliers/list/{supplier}/purchase-orders/download', [SupplierPurchaseOrderDownloadController::class, 'download'])
    ->middleware('can:supplier.view')
    ->name('inventory.suppliers.purchase-orders.download');

// master profiles
Route::prefix('profiles')->name('profiles.')->group(function (): void {
    Route::get('/', App\Livewire\Admin\Profiles\ProfileIndex::class)
        ->middleware('can:profile.view')
        ->name('index');
    Route::get('/balances', App\Livewire\Admin\Profiles\ProfileBalances::class)
        ->middleware('can:profile.view')
        ->name('balances');
    Route::get('/types', App\Livewire\Admin\Profiles\ProfileTypeManager::class)
        ->middleware('can:profile.type.manage')
        ->name('types');
    Route::get('/users', App\Livewire\Admin\Profiles\ProfileUsers::class)
        ->middleware('can:profile.login.manage')
        ->name('users');
    Route::get('/{profile}', App\Livewire\Admin\Profiles\ProfileShow::class)
        ->middleware('can:profile.view')
        ->name('show');
});

// accounts module
Route::prefix('accounts')->name('accounts.')->group(function (): void {
    Route::get('/chart-of-accounts', App\Livewire\Admin\Accounts\Account\AccountList::class)
        ->middleware('can:accounts.chart.list')
        ->name('chart-of-accounts.index');

    Route::get('/banks', App\Livewire\Admin\Accounts\Assets\BankList::class)
        ->name('banks.list');

    Route::get('/transactions', App\Livewire\Admin\Accounts\Transaction\TransactionList::class)
        ->middleware('can:accounts.transaction.list')
        ->name('transactions.index');

    Route::get('/advance-refund', App\Livewire\Admin\Accounts\AdvanceRefundForm::class)
        ->middleware('can:accounts.advance.refund')
        ->name('advance-refund');

    Route::get('/settings', App\Livewire\Admin\Accounts\Settings\AccountingSettings::class)
        ->middleware('can:accounts.chart.list')
        ->name('settings');

    Route::get('/settings/features', App\Livewire\Admin\Accounts\Features\FeatureAccountConfigurator::class)
        ->middleware('can:accounts.chart.list')
        ->name('settings.features');

    Route::get('/journal-posting', App\Livewire\Admin\Accounts\JournalPosting\JournalPostingHub::class)
        ->middleware('can:accounts.chart.list')
        ->name('journal-posting');

    // Permission is checked in the component: accounts.chart.list, or
    // accounts.expense.create for Expenses items (expense category forms redirect here).
    Route::get('/journal-posting/{item:slug}', App\Livewire\Admin\Accounts\JournalPosting\JournalPostingEntryForm::class)
        ->name('journal-posting.entry');

    Route::prefix('expenses')->name('expenses.')->group(function (): void {
        Route::get('/', App\Livewire\Admin\Accounts\Expense\ExpenseList::class)
            ->middleware('can:accounts.expense.list')
            ->name('index');
        Route::get('/new', App\Livewire\Admin\Accounts\Expense\DynamicExpenseForm::class)
            ->middleware('can:accounts.expense.create')
            ->name('create');
    });

    Route::get('/transactions/{transaction}/attachments/{file}/download', [TransactionAttachmentController::class, 'download'])
        ->middleware('can:accounts.transaction-attachment.view')
        ->name('transactions.attachments.download');

    Route::get('/reports/statement', App\Livewire\Admin\Accounts\Reports\StatementReport::class)
        ->middleware('can:accounts.reports.statement.view')
        ->name('reports.statement');

    Route::get('/reports/daily-statement', App\Livewire\Admin\Accounts\Reports\DailyStatementView::class)
        ->middleware('can:accounts.reports.statement.view')
        ->name('reports.daily-statement');

    Route::get('/reports/daily-statement/preview', [DailyStatementReportController::class, 'preview'])
        ->middleware('can:accounts.reports.statement.view')
        ->name('reports.daily-statement.preview');

    Route::get('/reports/daily-statement/pdf', [DailyStatementReportController::class, 'export'])
        ->middleware('can:accounts.reports.statement.export')
        ->name('reports.daily-statement.pdf');

    Route::get('/reports/statement/print', [StatementReportController::class, 'print'])
        ->middleware('can:accounts.reports.statement.print')
        ->name('reports.statement.print');

    Route::get('/reports/statement/pdf', [StatementReportController::class, 'export'])
        ->middleware('can:accounts.reports.statement.export')
        ->name('reports.statement.export');

    Route::get('/reports/assets', App\Livewire\Admin\Accounts\Reports\AssetReport::class)
        ->middleware('can:accounts.report.view')
        ->name('reports.assets');

    Route::get('/reports/liability', App\Livewire\Admin\Accounts\Reports\LiabilityReport::class)
        ->middleware('can:accounts.report.view')
        ->name('reports.liability');

    Route::get('/reports/payment', App\Livewire\Admin\Accounts\Reports\PaymentReport::class)
        ->middleware('can:accounts.report.view')
        ->name('reports.payment');

    Route::get('/reports/collection', App\Livewire\Admin\Accounts\Reports\CollectionReport::class)
        ->middleware('can:accounts.report.view')
        ->name('reports.collection');

    Route::get('/reports/expense', App\Livewire\Admin\Accounts\Reports\ExpenseReport::class)
        ->middleware('can:accounts.report.view')
        ->name('reports.expense');

    Route::get('/reports/cash-book', App\Livewire\Admin\Accounts\Reports\CashBookReport::class)
        ->middleware('can:accounts.report.view')
        ->name('reports.cash-book');

    Route::get('/reports/bank-book', App\Livewire\Admin\Accounts\Reports\BankBookReport::class)
        ->middleware('can:accounts.report.view')
        ->name('reports.bank-book');

    Route::get('/reports/customer-ledger', App\Livewire\Admin\Accounts\Reports\CustomerLedgerReport::class)
        ->middleware('can:accounts.report.view')
        ->name('reports.customer-ledger');

    Route::get('/reports/trial-balance', App\Livewire\Admin\Accounts\Reports\TrialBalanceReport::class)
        ->middleware('can:accounts.report.view')
        ->name('reports.trial-balance');

    Route::get('/reports/profit-loss', App\Livewire\Admin\Accounts\Reports\ProfitLossReport::class)
        ->middleware('can:accounts.report.view')
        ->name('reports.profit-loss');

    Route::get('/reports/balance-sheet', App\Livewire\Admin\Accounts\Reports\BalanceSheetReport::class)
        ->middleware('can:accounts.report.view')
        ->name('reports.balance-sheet');

    Route::get('/reports/daily-summary', App\Livewire\Admin\Accounts\Reports\DailySummaryReport::class)
        ->middleware('can:accounts.report.view')
        ->name('reports.daily-summary');

    Route::get('/reports/account-ledger', App\Livewire\Admin\Accounts\Reports\AccountLedgerReport::class)
        ->middleware('can:accounts.report.view')
        ->name('reports.account-ledger');

    Route::get('/reports/project-wise-expense', App\Livewire\Admin\Accounts\Reports\ProjectWiseExpenseReport::class)
        ->middleware('can:accounts.report.view')
        ->name('reports.project-wise-expense');

    Route::get('/reports/export/{report}/excel', [AccountReportExportController::class, 'excel'])
        ->middleware('can:accounts.report.view')
        ->name('reports.export.excel');

    Route::get('/reports/export/{report}/pdf', [AccountReportExportController::class, 'pdf'])
        ->middleware('can:accounts.report.view')
        ->name('reports.export.pdf');

    Route::prefix('banking')->name('banking.')->group(function (): void {
        Route::get('/', App\Livewire\Admin\Accounts\Banking\BankingManagement::class)
            ->name('index');

        Route::get('/reports', App\Livewire\Admin\Accounts\Banking\BankingReports::class)
            ->name('reports');
    });
});

// hrm module
Route::prefix('hrm')->name('hrm.')->group(function (): void {
    Route::get('/work-stations', App\Livewire\Admin\Hrm\WorkStation\WorkStationList::class)
        ->middleware('can:hrm.work-stations.view')
        ->name('work-stations.index');

    Route::get('/departments', App\Livewire\Admin\Hrm\Department\DepartmentList::class)
        ->middleware('can:hrm.departments.view')
        ->name('departments.index');

    Route::get('/designations', App\Livewire\Admin\Hrm\Designation\DesignationList::class)
        ->middleware('can:hrm.designations.view')
        ->name('designations.index');

    Route::get('/employees', App\Livewire\Admin\Hrm\Employee\EmployeeList::class)
        ->middleware('can:hrm.employees.view')
        ->name('employees.index');

    Route::get('/employees/create', App\Livewire\Admin\Hrm\Employee\EmployeeForm::class)
        ->middleware('can:hrm.employees.create')
        ->name('employees.create');

    Route::get('/employees/{employee}', App\Livewire\Admin\Hrm\Employee\EmployeeView::class)
        ->middleware('can:hrm.employees.view')
        ->name('employees.view');

    Route::get('/employees/{employee}/edit', App\Livewire\Admin\Hrm\Employee\EmployeeForm::class)
        ->middleware('can:hrm.employees.update')
        ->name('employees.edit');

    Route::get('/payrolls', App\Livewire\Admin\Hrm\Payroll\PayrollList::class)
        ->middleware('can:hrm.payrolls.view')
        ->name('payrolls.index');

    Route::get('/payrolls/{payroll}', App\Livewire\Admin\Hrm\Payroll\PayrollView::class)
        ->middleware('can:hrm.payrolls.view')
        ->name('payrolls.view');

    Route::get('/payrolls/{payroll}/payslip/print', [PayrollDocumentController::class, 'payslipPrint'])
        ->middleware('can:hrm.payrolls.print')
        ->name('payrolls.payslip.print');

    Route::get('/employee-advances', App\Livewire\Admin\Hrm\EmployeeAdvance\EmployeeAdvanceList::class)
        ->middleware('can:hrm.employee-advances.view')
        ->name('employee-advances.index');

    Route::get('/employee-advances/{employeeAdvance}', App\Livewire\Admin\Hrm\EmployeeAdvance\EmployeeAdvanceView::class)
        ->middleware('can:hrm.employee-advances.view')
        ->name('employee-advances.view');

    Route::get('/payroll-payments', App\Livewire\Admin\Hrm\PayrollPayment\PayrollPaymentList::class)
        ->middleware('can:hrm.payroll-payments.view')
        ->name('payroll-payments.index');
});

// inventory purchase orders
Route::get('/inventory/purchase-orders', App\Livewire\Admin\Inventory\PurchaseOrder\PurchaseOrderList::class)->name('inventory.purchase-orders.index');
Route::get('/inventory/purchase-orders/create', App\Livewire\Admin\Inventory\PurchaseOrder\PurchaseOrderForm::class)->name('inventory.purchase-orders.create');
Route::get('/inventory/purchase-orders/{purchaseOrder}/view', App\Livewire\Admin\Inventory\PurchaseOrder\PurchaseOrderView::class)->name('inventory.purchase-orders.view');
Route::get('/inventory/purchase-orders/{purchaseOrder}/edit', App\Livewire\Admin\Inventory\PurchaseOrder\PurchaseOrderForm::class)->name('inventory.purchase-orders.edit');
Route::get('/inventory/purchase-orders/{purchaseOrder}/print', [PurchaseOrderDocumentController::class, 'print'])
    ->middleware('can:inventory.purchase_order.view')
    ->name('inventory.purchase-orders.print');
Route::get('/inventory/purchase-orders/{purchaseOrder}/pdf', [PurchaseOrderDocumentController::class, 'pdf'])
    ->middleware('can:inventory.purchase_order.view')
    ->name('inventory.purchase-orders.pdf');
Route::get('/inventory/purchase-orders/{purchaseOrder}/download', [PurchaseOrderDocumentController::class, 'download'])
    ->middleware('can:inventory.purchase_order.view')
    ->name('inventory.purchase-orders.download');
Route::get('/inventory/purchase-orders/{purchaseOrder}/funds', App\Livewire\Admin\Inventory\PurchaseOrder\PurchaseFundForm::class)->name('inventory.purchase-orders.funds');
Route::get('/inventory/purchase-orders/{purchaseOrder}/settlement', App\Livewire\Admin\Inventory\PurchaseOrder\PurchaseSettlementForm::class)->name('inventory.purchase-orders.settlement');

// inventory stock receives
Route::get('/inventory/stock-receives', App\Livewire\Admin\Inventory\StockReceive\StockReceiveList::class)->name('inventory.stock-receives.index');
Route::get('/inventory/stock-receives/create', App\Livewire\Admin\Inventory\StockReceive\StockReceiveForm::class)->name('inventory.stock-receives.create');
Route::get('/inventory/stock-receives/{stockReceive}/view', App\Livewire\Admin\Inventory\StockReceive\StockReceiveView::class)->name('inventory.stock-receives.view');
Route::get('/inventory/stock-receives/{stockReceive}/edit', App\Livewire\Admin\Inventory\StockReceive\StockReceiveForm::class)->name('inventory.stock-receives.edit');

// purchase invoices
Route::get('/inventory/purchase-invoices', App\Livewire\Admin\Inventory\PurchaseInvoice\PurchaseInvoiceList::class)->name('inventory.purchase-invoices.index');
Route::get('/inventory/purchase-invoices/{purchaseInvoice}/view', App\Livewire\Admin\Inventory\PurchaseInvoice\PurchaseInvoiceApprovalForm::class)->name('inventory.purchase-invoices.view');
Route::get('/inventory/purchase-invoices/{purchaseInvoice}/approve', App\Livewire\Admin\Inventory\PurchaseInvoice\PurchaseInvoiceApprovalForm::class)->name('inventory.purchase-invoices.approve');
Route::get('/inventory/purchase-invoices/{purchaseInvoice}/pdf', [App\Http\Controllers\Admin\Inventory\PurchaseInvoicePdfController::class, 'download'])->name('inventory.purchase-invoices.pdf');

// inventory purchase returns
Route::get('/inventory/purchase-returns', App\Livewire\Admin\Inventory\PurchaseReturn\PurchaseReturnList::class)->name('inventory.purchase-returns.index');
Route::get('/inventory/purchase-returns/create', App\Livewire\Admin\Inventory\PurchaseReturn\PurchaseReturnForm::class)->name('inventory.purchase-returns.create');
Route::get('/inventory/purchase-returns/{purchaseReturn}/view', App\Livewire\Admin\Inventory\PurchaseReturn\PurchaseReturnView::class)->name('inventory.purchase-returns.view');
Route::get('/inventory/purchase-returns/{purchaseReturn}/edit', App\Livewire\Admin\Inventory\PurchaseReturn\PurchaseReturnForm::class)->name('inventory.purchase-returns.edit');

// inventory stock requests
Route::get('/inventory/stock-requests', App\Livewire\Admin\Inventory\StockRequest\StockRequestList::class)->name('inventory.stock-requests.index');
Route::get('/inventory/stock-requests/unlisted-products', App\Livewire\Admin\Inventory\StockRequest\UnlistedProducts::class)->name('inventory.stock-requests.unlisted');
Route::get('/inventory/stock-requests/create', App\Livewire\Admin\Inventory\StockRequest\StockRequestForm::class)->name('inventory.stock-requests.create');
Route::get('/inventory/stock-requests/{stockRequest}/view', App\Livewire\Admin\Inventory\StockRequest\StockRequestView::class)->name('inventory.stock-requests.view');
Route::get('/inventory/stock-requests/{stockRequest}/edit', App\Livewire\Admin\Inventory\StockRequest\StockRequestForm::class)->name('inventory.stock-requests.edit');
//for site engineer
// inventory stock requests
Route::get('/inventory/site-engineer/stock', App\Livewire\Admin\Inventory\SiteEngineer\MyStoreStock::class)
    ->middleware('can:inventory.site_engineer.stock.view')
    ->name('inventory.site_engineer.stock');
Route::get('/inventory/site-engineer/stock-requests', App\Livewire\Admin\Inventory\SiteEngineer\StockRequest\StockRequestList::class)->name('inventory.site_engineer.stock-requests.index');
Route::get('/inventory/site-engineer/stock-requests/create', App\Livewire\Admin\Inventory\SiteEngineer\StockRequest\StockRequestForm::class)->name('inventory.site_engineer.stock-requests.create');
Route::get('/inventory/site-engineer/stock-requests/{stockRequest}/view', App\Livewire\Admin\Inventory\SiteEngineer\StockRequest\StockRequestView::class)->name('inventory.site_engineer.stock-requests.view');
Route::get('/inventory/site-engineer/stock-requests/{stockRequest}/edit', App\Livewire\Admin\Inventory\SiteEngineer\StockRequest\StockRequestForm::class)->name('inventory.site_engineer.stock-requests.edit');

// inventory stock transfers
Route::get('/inventory/stock-transfers', App\Livewire\Admin\Inventory\StockTransfer\StockTransferList::class)->name('inventory.stock-transfers.index');
Route::get('/inventory/stock-transfers/create', App\Livewire\Admin\Inventory\StockTransfer\StockTransferForm::class)->name('inventory.stock-transfers.create');
Route::get('/inventory/stock-transfers/{transferTransaction}/view', App\Livewire\Admin\Inventory\StockTransfer\StockTransferView::class)->name('inventory.stock-transfers.view');
Route::get('/inventory/stock-transfers/{transferTransaction}/edit', App\Livewire\Admin\Inventory\StockTransfer\StockTransferForm::class)->name('inventory.stock-transfers.edit');

// inventory stock adjustments
Route::get('/inventory/stock-adjustments', App\Livewire\Admin\Inventory\StockAdjustment\StockAdjustmentList::class)->name('inventory.stock-adjustments.index');
Route::get('/inventory/stock-adjustments/create', App\Livewire\Admin\Inventory\StockAdjustment\StockAdjustmentForm::class)->name('inventory.stock-adjustments.create');
Route::get('/inventory/stock-adjustments/{stockAdjustment}/view', App\Livewire\Admin\Inventory\StockAdjustment\StockAdjustmentView::class)->name('inventory.stock-adjustments.view');
Route::get('/inventory/stock-adjustments/{stockAdjustment}/edit', App\Livewire\Admin\Inventory\StockAdjustment\StockAdjustmentForm::class)->name('inventory.stock-adjustments.edit');

// inventory reports
Route::get('/inventory/reports/product-ledger', App\Livewire\Admin\Inventory\Reports\ProductLedger::class)->name('inventory.reports.product-ledger');
Route::get('/inventory/reports/store-ledger', App\Livewire\Admin\Inventory\Reports\StoreLedger::class)->name('inventory.reports.store-ledger');
Route::get('/inventory/reports/project-ledger', App\Livewire\Admin\Inventory\Reports\ProjectLedger::class)->name('inventory.reports.project-ledger');
Route::get('/inventory/reports/supplier-purchase-history', App\Livewire\Admin\Inventory\Reports\SupplierPurchaseHistory::class)->name('inventory.reports.supplier-purchase-history');
Route::get('/inventory/reports/stock-movement', App\Livewire\Admin\Inventory\Reports\StockMovementReport::class)->name('inventory.reports.stock-movement');
Route::get('/inventory/reports/total-stock-summary', App\Livewire\Admin\Inventory\Reports\TotalStockSummary::class)->name('inventory.reports.total-stock-summary');
Route::get('/inventory/reports/office-store-summary', App\Livewire\Admin\Inventory\Reports\OfficeStoreSummary::class)->name('inventory.reports.office-store-summary');
Route::get('/inventory/reports/project-store-summary', App\Livewire\Admin\Inventory\Reports\ProjectStoreSummary::class)->name('inventory.reports.project-store-summary');
Route::get('/inventory/reports/product-stock-summary', App\Livewire\Admin\Inventory\Reports\ProductStockSummary::class)->name('inventory.reports.product-stock-summary');
Route::get('/inventory/reports/product-cost', App\Livewire\Admin\Inventory\Reports\ProductWiseCostReport::class)
    ->middleware('can:inventory.report.view')
    ->name('inventory.reports.product-cost');
Route::get('/inventory/reports/low-stock', App\Livewire\Admin\Inventory\Reports\LowStockReport::class)->name('inventory.reports.low-stock');
Route::get('/inventory/reports/out-of-stock', App\Livewire\Admin\Inventory\Reports\OutOfStockReport::class)->name('inventory.reports.out-of-stock');
Route::get('/inventory/reports/store-stock-value', App\Livewire\Admin\Inventory\Reports\StoreStockValueSummary::class)->name('inventory.reports.store-stock-value');

// uploads
Route::get('/uploads', App\Livewire\Admin\File\Uploads::class)->middleware('can:module.uploads.access')->name('uploads');
Route::post('/upload', [FileUploadController::class, 'storeAdmin']);
Route::delete('/upload/revert', [FileUploadController::class, 'revertAdmin']);


// ─── Real Estate ──────────────────────────────────────────────────────────────
Route::get('/properties', App\Livewire\Admin\Properties\PropertyCatalog::class)->name('properties.index');
Route::get('/properties/sales', App\Livewire\Admin\Properties\PropertySaleList::class)->name('properties.sales.index');
Route::get('/properties/sales/create', App\Livewire\Admin\Properties\PropertySaleCreate::class)->name('properties.sales.create');
Route::get('/properties/sales/{sale}/invoice', [App\Http\Controllers\Admin\Property\PropertySaleInvoiceController::class, 'show'])->name('properties.sales.invoice');
Route::get('/properties/sales/{sale}/schedule', [App\Http\Controllers\Admin\Property\PropertySaleInvoiceController::class, 'schedule'])->name('properties.sales.schedule');
Route::get('/properties/sales/{sale}', App\Livewire\Admin\Properties\PropertySaleDetails::class)->name('properties.sales.show');
Route::get('/properties/{property}', App\Livewire\Admin\Properties\PropertyShow::class)->name('properties.show');
Route::get('/properties/sales/receipts/{transaction}', [ReceiptController::class, 'show'])->name('properties.receipts.show');


Route::post('/properties/{property}/floors/reorder', function (\App\Models\Property $property, \Illuminate\Http\Request $request) {
    $order = $request->input('order', []);
    foreach ($order as $i => $floorId) {
        \App\Models\PropertyFloor::where('id', $floorId)
            ->where('property_id', $property->id)
            ->update(['sort_order' => $i + 1]);
    }
    return response()->json(['ok' => true]);
})->middleware('can:property.edit')->name('properties.floors.reorder');

Route::post('/properties/{property}/units/reorder', function (\App\Models\Property $property, \Illuminate\Http\Request $request) {
    $floors = $request->input('floors', []);
    foreach ($floors as $floorId => $unitIds) {
        if (! $property->floors()->whereKey($floorId)->exists()) {
            continue;
        }
        foreach ($unitIds as $i => $unitId) {
            \App\Models\PropertyUnit::where('id', $unitId)
                ->where('property_id', $property->id)
                ->update(['sort_order' => $i + 1, 'property_floor_id' => $floorId]);
        }
    }
    return response()->json(['ok' => true]);
})->middleware('can:property.edit')->name('properties.units.reorder');

// Marketing module
Route::prefix('marketing')->name('marketing.')->group(function (): void {
    Route::get('/templates', App\Livewire\Admin\Marketing\Template\TemplateList::class)
        ->middleware('can:marketing.template.view')
        ->name('templates.index');

    Route::get('/audiences', App\Livewire\Admin\Marketing\Audience\AudienceList::class)
        ->middleware('can:marketing.audience.view')
        ->name('audiences.index');

    Route::get('/campaigns', App\Livewire\Admin\Marketing\Campaign\CampaignList::class)
        ->middleware('can:marketing.campaign.view')
        ->name('campaigns.index');

    Route::get('/messages', App\Livewire\Admin\Marketing\Message\MessageList::class)
        ->middleware('can:marketing.message.view')
        ->name('messages.index');

    Route::get('/automations', App\Livewire\Admin\Marketing\Automation\AutomationList::class)
        ->middleware('can:marketing.automation.view')
        ->name('automations.index');
});

// Notification module
Route::prefix('notification')->name('notification.')->group(function (): void {
    Route::get('/', App\Livewire\Admin\Notifications\NotificationList::class)
        ->middleware('can:notification.view')
        ->name('list');

    Route::get('/templates', App\Livewire\Admin\Notifications\Template\TemplateList::class)
        ->middleware('can:notification.template.view')
        ->name('templates.index');
});

// Reports module
Route::get('/reports', \App\Livewire\Admin\Reports\ReportsHub::class)->name('reports.index');
Route::get('/reports/{key}', \App\Livewire\Admin\Reports\ReportsCategory::class)->name('reports.category');

Route::controller(ReportController::class)->prefix('reports')->name('reports.')->group(function () {
    Route::get('/dashboard', 'dashboard')->name('dashboard');
    Route::get('/builder',   'builder')  ->name('builder');
    Route::get('/scheduled', 'scheduled')->name('scheduled');
});

// HR and marketing reports, one page each, as listed in config/reports.php. A config cache
// from before a category existed must not stop the app, or optimize:clear could not run either.
foreach (['hr', 'marketing'] as $category) {
    foreach (config("reports.{$category}.reports") ?? [] as $slug => $report) {
        Route::get("/reports/{$category}/{$slug}", App\Livewire\Admin\Reports\TableReport::class)
            ->defaults('category', $category)->defaults('report', $slug)
            ->middleware(array_map(fn (string $permission): string => 'can:'.$permission, (array) $report['permission']))
            ->name("reports.{$category}.{$slug}");
    }
}

Route::get('/reports/{category}/{report}/export/{format}', App\Http\Controllers\Admin\Reports\TableReportExportController::class)
    ->whereIn('category', ['hr', 'marketing'])->whereIn('format', ['excel', 'pdf'])
    ->name('reports.table.export');

// Finance Reports
Route::prefix('reports/finance')->name('reports.finance.')->group(function () {
    Route::get('/daily-statement',
        App\Livewire\Admin\Reports\Finance\DailyStatement::class)
        ->middleware('can:reports.finance.daily-statement.view')
        ->name('daily-statement');

    // Exports
    Route::get('/daily-statement/pdf',
        [App\Http\Controllers\Admin\Reports\DailyStatementExportController::class, 'pdf'])
        ->middleware('can:reports.finance.export')
        ->name('daily-statement.pdf');

    Route::get('/daily-statement/excel',
        [App\Http\Controllers\Admin\Reports\DailyStatementExportController::class, 'excel'])
        ->middleware('can:reports.finance.export')
        ->name('daily-statement.excel');

    Route::get('/daily-statement/print',
        [App\Http\Controllers\Admin\Reports\DailyStatementExportController::class, 'print'])
        ->middleware('can:reports.finance.export')
        ->name('daily-statement.print');

    Route::get('/daily-statement/print-standalone',
        [App\Http\Controllers\Admin\Reports\DailyStatementExportController::class, 'printStandalone'])
        ->middleware('can:reports.finance.export')
        ->name('daily-statement.print-standalone');

    // Company Overview Report
    Route::get('/company-overview',
        App\Livewire\Admin\Reports\Finance\CompanyOverview::class)
        ->middleware('can:reports.finance.company-overview.view')
        ->name('company-overview');

    Route::get('/company-overview/pdf',
        [App\Http\Controllers\Admin\Reports\CompanyOverviewExportController::class, 'pdf'])
        ->middleware('can:reports.finance.export')
        ->name('company-overview.pdf');

    Route::get('/company-overview/excel',
        [App\Http\Controllers\Admin\Reports\CompanyOverviewExportController::class, 'excel'])
        ->middleware('can:reports.finance.export')
        ->name('company-overview.excel');

    Route::get('/company-overview/print',
        [App\Http\Controllers\Admin\Reports\CompanyOverviewExportController::class, 'print'])
        ->middleware('can:reports.finance.export')
        ->name('company-overview.print');

    Route::get('/company-overview/print-standalone',
        [App\Http\Controllers\Admin\Reports\CompanyOverviewExportController::class, 'printStandalone'])
        ->middleware('can:reports.finance.export')
        ->name('company-overview.print-standalone');

    // Accounts reports, linked into the Reports Hub's Finance category. These
    // route names (reports.finance.<slug>) are the ones ConfigBasedRegistry
    // generates for config/reports.php entries; they point at the exact same
    // Livewire report components already registered under admin.accounts.reports.*
    // — this only adds an additional, Hub-discoverable path to each report, it
    // does not duplicate or replace the existing accounts.reports.* routes.
    Route::get('/assets', App\Livewire\Admin\Accounts\Reports\AssetReport::class)
        ->middleware('can:accounts.report.view')
        ->name('assets');

    Route::get('/liability', App\Livewire\Admin\Accounts\Reports\LiabilityReport::class)
        ->middleware('can:accounts.report.view')
        ->name('liability');

    Route::get('/payment', App\Livewire\Admin\Accounts\Reports\PaymentReport::class)
        ->middleware('can:accounts.report.view')
        ->name('payment');

    Route::get('/collection', App\Livewire\Admin\Accounts\Reports\CollectionReport::class)
        ->middleware('can:accounts.report.view')
        ->name('collection');

    Route::get('/expense', App\Livewire\Admin\Accounts\Reports\ExpenseReport::class)
        ->middleware('can:accounts.report.view')
        ->name('expense');

    Route::get('/cash-book', App\Livewire\Admin\Accounts\Reports\CashBookReport::class)
        ->middleware('can:accounts.report.view')
        ->name('cash-book');

    Route::get('/bank-book', App\Livewire\Admin\Accounts\Reports\BankBookReport::class)
        ->middleware('can:accounts.report.view')
        ->name('bank-book');

    Route::get('/customer-ledger', App\Livewire\Admin\Accounts\Reports\CustomerLedgerReport::class)
        ->middleware('can:accounts.report.view')
        ->name('customer-ledger');

    Route::get('/trial-balance', App\Livewire\Admin\Accounts\Reports\TrialBalanceReport::class)
        ->middleware('can:accounts.report.view')
        ->name('trial-balance');

    Route::get('/profit-loss', App\Livewire\Admin\Accounts\Reports\ProfitLossReport::class)
        ->middleware('can:accounts.report.view')
        ->name('profit-loss');

    Route::get('/balance-sheet', App\Livewire\Admin\Accounts\Reports\BalanceSheetReport::class)
        ->middleware('can:accounts.report.view')
        ->name('balance-sheet');

    Route::get('/daily-summary', App\Livewire\Admin\Accounts\Reports\DailySummaryReport::class)
        ->middleware('can:accounts.report.view')
        ->name('daily-summary');

    Route::get('/account-ledger', App\Livewire\Admin\Accounts\Reports\AccountLedgerReport::class)
        ->middleware('can:accounts.report.view')
        ->name('account-ledger');

    Route::get('/project-wise-expense', App\Livewire\Admin\Accounts\Reports\ProjectWiseExpenseReport::class)
        ->middleware('can:accounts.report.view')
        ->name('project-wise-expense');

    Route::get('/monthly-summary', App\Livewire\Admin\Accounts\Reports\MonthlySummaryReport::class)
        ->middleware('can:accounts.report.view')
        ->name('monthly-summary');

    Route::get('/monthly-expense', App\Livewire\Admin\Accounts\Reports\MonthlyExpenseReport::class)
        ->middleware('can:accounts.report.view')
        ->name('monthly-expense');

    Route::get('/project-profit', App\Livewire\Admin\Accounts\Reports\ProjectProfitReport::class)
        ->middleware('can:accounts.report.view')
        ->name('project-profit');

    Route::get('/cash-flow', App\Livewire\Admin\Accounts\Reports\CashFlowReport::class)
        ->middleware('can:accounts.report.view')
        ->name('cash-flow');

    Route::get('/supplier-ledger', App\Livewire\Admin\Accounts\Reports\SupplierLedgerReport::class)
        ->middleware('can:accounts.report.view')
        ->name('supplier-ledger');

    Route::get('/supplier-due', App\Livewire\Admin\Accounts\Reports\SupplierDueReport::class)
        ->middleware('can:accounts.report.view')
        ->name('supplier-due');

    Route::get('/customer-due', App\Livewire\Admin\Accounts\Reports\CustomerDueReport::class)
        ->middleware('can:accounts.report.view')
        ->name('customer-due');

    Route::get('/salary', App\Livewire\Admin\Accounts\Reports\SalaryReport::class)
        ->middleware('can:accounts.report.view')
        ->name('salary');

    Route::get('/employee-advance', App\Livewire\Admin\Accounts\Reports\EmployeeAdvanceReport::class)
        ->middleware('can:accounts.report.view')
        ->name('employee-advance');

    Route::get('/statement', App\Livewire\Admin\Accounts\Reports\StatementReport::class)
        ->middleware('can:accounts.reports.statement.view')
        ->name('statement');
});

// Sales Reports
Route::prefix('reports/sales')->name('reports.sales.')->group(function () {
    Route::get('/regular-client-statement',
        App\Livewire\Admin\Reports\Sales\RegularClientStatement::class)
        ->middleware('can:reports.sales.regular-client-statement.view')
        ->name('regular-client-statement');

    Route::get('/client-wise-statement',
        App\Livewire\Admin\Reports\Sales\ClientWiseStatement::class)
        ->middleware('can:reports.sales.client-wise-statement.view')
        ->name('client-wise-statement');

    Route::get('/overdue-client-statement',
        App\Livewire\Admin\Reports\Sales\OverdueClientStatement::class)
        ->middleware('can:reports.sales.overdue-client-statement.view')
        ->name('overdue-client-statement');

    Route::get('/classified-client-statement',
        App\Livewire\Admin\Reports\Sales\ClassifiedClientStatement::class)
        ->middleware('can:reports.sales.classified-client-statement.view')
        ->name('classified-client-statement');

    Route::get('/detailed-client-statement',
        App\Livewire\Admin\Reports\Sales\RegularClientStatement::class)
        ->middleware('can:reports.sales.detailed-client-statement.view')
        ->name('detailed-client-statement');

    Route::get('/all-client-statement',
        App\Livewire\Admin\Reports\Sales\AllClientStatement::class)
        ->middleware('can:reports.sales.all-client-statement.view')
        ->name('all-client-statement');

    Route::get('/upcoming-installments',
        App\Livewire\Admin\Reports\Sales\RegularClientStatement::class)
        ->middleware('can:reports.sales.upcoming-installments.view')
        ->name('upcoming-installments');

    Route::get('/collection-performance',
        App\Livewire\Admin\Reports\Sales\RegularClientStatement::class)
        ->middleware('can:reports.sales.collection-performance.view')
        ->name('collection-performance');

    Route::get('/defaulter-report',
        App\Livewire\Admin\Reports\Sales\RegularClientStatement::class)
        ->middleware('can:reports.sales.defaulter-report.view')
        ->name('defaulter-report');

    Route::get('/aging-outstanding',
        App\Livewire\Admin\Reports\Sales\RegularClientStatement::class)
        ->middleware('can:reports.sales.aging-outstanding.view')
        ->name('aging-outstanding');

    Route::get('/rent-collection',
        App\Livewire\Admin\Reports\Sales\RegularClientStatement::class)
        ->middleware('can:reports.sales.rent-collection.view')
        ->name('rent-collection');

    // Exports (shared controller, {report} slug selects the service)
    Route::get('/export/{report}/pdf',
        [App\Http\Controllers\Admin\Reports\SalesReportExportController::class, 'pdf'])
        ->middleware('can:reports.sales.export')
        ->name('export.pdf');

    Route::get('/export/{report}/excel',
        [App\Http\Controllers\Admin\Reports\SalesReportExportController::class, 'excel'])
        ->middleware('can:reports.sales.export')
        ->name('export.excel');

    Route::get('/export/{report}/print',
        [App\Http\Controllers\Admin\Reports\SalesReportExportController::class, 'print'])
        ->middleware('can:reports.sales.export')
        ->name('export.print');

    Route::get('/export/{report}/print-standalone',
        [App\Http\Controllers\Admin\Reports\SalesReportExportController::class, 'printStandalone'])
        ->middleware('can:reports.sales.export')
        ->name('export.print-standalone');

    // Dedicated exports for Client Wise Statement (own controller + templates)
    Route::get('/client-wise/pdf',
        [App\Http\Controllers\Admin\Reports\ClientWiseStatementExportController::class, 'pdf'])
        ->middleware('can:reports.sales.export')
        ->name('client-wise.pdf');

    Route::get('/client-wise/excel',
        [App\Http\Controllers\Admin\Reports\ClientWiseStatementExportController::class, 'excel'])
        ->middleware('can:reports.sales.export')
        ->name('client-wise.excel');

    Route::get('/client-wise/print',
        [App\Http\Controllers\Admin\Reports\ClientWiseStatementExportController::class, 'print'])
        ->middleware('can:reports.sales.export')
        ->name('client-wise.print');

    Route::get('/client-wise/print-standalone',
        [App\Http\Controllers\Admin\Reports\ClientWiseStatementExportController::class, 'printStandalone'])
        ->middleware('can:reports.sales.export')
        ->name('client-wise.print-standalone');

    // Dedicated exports for Overdue Client Statement (own controller, shared templates)
    Route::get('/overdue/pdf',
        [App\Http\Controllers\Admin\Reports\OverdueClientStatementExportController::class, 'pdf'])
        ->middleware('can:reports.sales.export')
        ->name('overdue.pdf');

    Route::get('/overdue/excel',
        [App\Http\Controllers\Admin\Reports\OverdueClientStatementExportController::class, 'excel'])
        ->middleware('can:reports.sales.export')
        ->name('overdue.excel');

    Route::get('/overdue/print',
        [App\Http\Controllers\Admin\Reports\OverdueClientStatementExportController::class, 'print'])
        ->middleware('can:reports.sales.export')
        ->name('overdue.print');

    Route::get('/overdue/print-standalone',
        [App\Http\Controllers\Admin\Reports\OverdueClientStatementExportController::class, 'printStandalone'])
        ->middleware('can:reports.sales.export')
        ->name('overdue.print-standalone');

    // Dedicated exports for Classified Client Statement (own controller + templates)
    Route::get('/classified/pdf',
        [App\Http\Controllers\Admin\Reports\ClassifiedClientStatementExportController::class, 'pdf'])
        ->middleware('can:reports.sales.export')
        ->name('classified.pdf');

    Route::get('/classified/excel',
        [App\Http\Controllers\Admin\Reports\ClassifiedClientStatementExportController::class, 'excel'])
        ->middleware('can:reports.sales.export')
        ->name('classified.excel');

    Route::get('/classified/print',
        [App\Http\Controllers\Admin\Reports\ClassifiedClientStatementExportController::class, 'print'])
        ->middleware('can:reports.sales.export')
        ->name('classified.print');

    Route::get('/classified/print-standalone',
        [App\Http\Controllers\Admin\Reports\ClassifiedClientStatementExportController::class, 'printStandalone'])
        ->middleware('can:reports.sales.export')
        ->name('classified.print-standalone');

    // Dedicated exports for All Client Statement (own controller + templates)
    Route::get('/all/pdf',
        [App\Http\Controllers\Admin\Reports\AllClientStatementExportController::class, 'pdf'])
        ->middleware('can:reports.sales.export')
        ->name('all.pdf');

    Route::get('/all/excel',
        [App\Http\Controllers\Admin\Reports\AllClientStatementExportController::class, 'excel'])
        ->middleware('can:reports.sales.export')
        ->name('all.excel');

    Route::get('/all/print',
        [App\Http\Controllers\Admin\Reports\AllClientStatementExportController::class, 'print'])
        ->middleware('can:reports.sales.export')
        ->name('all.print');

    Route::get('/all/print-standalone',
        [App\Http\Controllers\Admin\Reports\AllClientStatementExportController::class, 'printStandalone'])
        ->middleware('can:reports.sales.export')
        ->name('all.print-standalone');
});

// Projects Reports
Route::prefix('reports/projects')->name('reports.projects.')->group(function () {
    Route::get('/sales-collection', App\Livewire\Admin\Reports\Projects\SalesCollection::class)
        ->middleware('can:reports.finance.company-overview.view')
        ->name('sales-collection');

    Route::get('/sales-collection/{format}', App\Http\Controllers\Admin\Reports\SalesCollectionExportController::class)
        ->middleware(['can:reports.finance.company-overview.view', 'can:reports.finance.export'])
        ->whereIn('format', ['print', 'pdf', 'excel'])
        ->name('sales-collection.export');

    Route::get('/project-list',
        App\Livewire\Admin\Reports\Projects\ProjectList::class)
        ->middleware('can:reports.projects.project-list.view')
        ->name('project-list');

    Route::get('/project-list/pdf',
        [App\Http\Controllers\Admin\Reports\ProjectListExportController::class, 'pdf'])
        ->middleware('can:reports.projects.export')
        ->name('project-list.pdf');

    Route::get('/project-list/excel',
        [App\Http\Controllers\Admin\Reports\ProjectListExportController::class, 'excel'])
        ->middleware('can:reports.projects.export')
        ->name('project-list.excel');

    Route::get('/project-list/print',
        [App\Http\Controllers\Admin\Reports\ProjectListExportController::class, 'print'])
        ->middleware('can:reports.projects.export')
        ->name('project-list.print');

    Route::get('/project-list/print-standalone',
        [App\Http\Controllers\Admin\Reports\ProjectListExportController::class, 'printStandalone'])
        ->middleware('can:reports.projects.export')
        ->name('project-list.print-standalone');

    Route::get('/property-list',
        App\Livewire\Admin\Reports\Projects\PropertyList::class)
        ->middleware('can:reports.projects.property-list.view')
        ->name('property-list');

    Route::get('/property-list/pdf',
        [App\Http\Controllers\Admin\Reports\PropertyListExportController::class, 'pdf'])
        ->middleware(['can:reports.projects.property-list.view', 'can:reports.projects.export'])
        ->name('property-list.pdf');

    Route::get('/property-list/excel',
        [App\Http\Controllers\Admin\Reports\PropertyListExportController::class, 'excel'])
        ->middleware(['can:reports.projects.property-list.view', 'can:reports.projects.export'])
        ->name('property-list.excel');

    Route::get('/property-list/print',
        [App\Http\Controllers\Admin\Reports\PropertyListExportController::class, 'print'])
        ->middleware(['can:reports.projects.property-list.view', 'can:reports.projects.export'])
        ->name('property-list.print');

    Route::get('/property-list/print-standalone',
        [App\Http\Controllers\Admin\Reports\PropertyListExportController::class, 'printStandalone'])
        ->middleware(['can:reports.projects.property-list.view', 'can:reports.projects.export'])
        ->name('property-list.print-standalone');
});

// Inventory Reports
Route::prefix('reports/inventory')->name('reports.inventory.')->group(function () {
    Route::get('/stocks-report',
        App\Livewire\Admin\Reports\Inventory\StocksReport::class)
        ->middleware('can:reports.inventory.stocks-report.view')
        ->name('stocks-report');

    Route::get('/stocks-report/pdf',
        [App\Http\Controllers\Admin\Reports\StocksReportExportController::class, 'pdf'])
        ->middleware('can:reports.inventory.export')
        ->name('stocks-report.pdf');

    Route::get('/stocks-report/excel',
        [App\Http\Controllers\Admin\Reports\StocksReportExportController::class, 'excel'])
        ->middleware('can:reports.inventory.export')
        ->name('stocks-report.excel');

    Route::get('/stocks-report/print',
        [App\Http\Controllers\Admin\Reports\StocksReportExportController::class, 'print'])
        ->middleware('can:reports.inventory.export')
        ->name('stocks-report.print');

    Route::get('/stocks-report/print-standalone',
        [App\Http\Controllers\Admin\Reports\StocksReportExportController::class, 'printStandalone'])
        ->middleware('can:reports.inventory.export')
        ->name('stocks-report.print-standalone');
});
