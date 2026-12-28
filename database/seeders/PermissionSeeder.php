<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class PermissionSeeder extends Seeder
{
    public function run(): void
    {
        $roles = [
            'superadmin',
            'admin',
            'employee',
            'accounts',
            'storemanager',
            'chiefengineer',
            'engineer',
            'chairman',
            'md',
            'supplier',
            'salesmarketing',
            'client',
        ];

        foreach ($roles as $role) {
            Role::updateOrCreate(['name' => $role]);
        }

        $permissions = [
            ['name' => 'user.show'],
            ['name' => 'user.view'],
            ['name' => 'user.create'],
            ['name' => 'user.edit'],
            ['name' => 'user.delete'],
            ['name' => 'user.role_assign'],
            ['name' => 'user.role_remove'],

            ['name' => 'permission.show'],
            ['name' => 'permission.view'],
            ['name' => 'permission.create'],
            ['name' => 'permission.edit'],
            ['name' => 'permission.delete'],

            ['name' => 'role.view'],
            ['name' => 'role.create'],
            ['name' => 'role.edit'],
            ['name' => 'role.delete'],

            ['name' => 'panel.show'],
            ['name' => 'panel.view'],

            ['name' => 'dashboard.readonly'],
            ['name' => 'dashboard.view'],

            ['name' => 'ui.show'],
            ['name' => 'ui_components.view'],

            ['name' => 'project.view'],
            ['name' => 'project.create'],
            ['name' => 'project.edit'],
            ['name' => 'project.delete'],
            ['name' => 'project.estimate.create'],

            ['name' => 'inventory.store.view'],
            ['name' => 'inventory.store.create'],
            ['name' => 'inventory.store.update'],
            ['name' => 'inventory.store.delete'],

            ['name' => 'inventory.dashboard.view'],

            ['name' => 'inventory.product.view'],
            ['name' => 'inventory.product.create'],
            ['name' => 'inventory.product.update'],
            ['name' => 'inventory.product.delete'],

            ['name' => 'inventory.supplier.view'],
            ['name' => 'inventory.supplier.create'],
            ['name' => 'inventory.supplier.update'],
            ['name' => 'inventory.supplier.delete'],

            ['name' => 'inventory.stock.receive.view'],
            ['name' => 'inventory.stock.receive.create'],
            ['name' => 'inventory.stock.receive.update'],
            ['name' => 'inventory.stock.receive.post'],
            ['name' => 'inventory.stock.receive.delete'],

            ['name' => 'inventory.stock.transfer.view'],
            ['name' => 'inventory.stock.transfer.create'],
            ['name' => 'inventory.stock.transfer.update'],
            ['name' => 'inventory.stock.transfer.request'],
            ['name' => 'inventory.stock.transfer.approve'],
            ['name' => 'inventory.stock.transfer.complete'],
            ['name' => 'inventory.stock.transfer.delete'],

            ['name' => 'inventory.stock.consumption.view'],
            ['name' => 'inventory.stock.consumption.create'],
            ['name' => 'inventory.stock.consumption.update'],
            ['name' => 'inventory.stock.consumption.post'],
            ['name' => 'inventory.stock.consumption.delete'],
            ['name' => 'inventory.stock.consumption.cancel'],

            ['name' => 'inventory.stock.ledger.view'],
            ['name' => 'inventory.stock.report.view'],

            ['name' => 'inventory.stock.adjustment.view'],
            ['name' => 'inventory.stock.adjustment.create'],
            ['name' => 'inventory.stock.adjustment.update'],
            ['name' => 'inventory.stock.adjustment.post'],
            ['name' => 'inventory.stock.adjustment.delete'],

            ['name' => 'inventory.purchase_order.view'],
            ['name' => 'inventory.purchase_order.create'],
            ['name' => 'inventory.purchase_order.update'],
            ['name' => 'inventory.purchase_order.submit'],
            ['name' => 'inventory.purchase_order.engineer_approve'],
            ['name' => 'inventory.purchase_order.chairman_approve'],
            ['name' => 'inventory.purchase_order.accounts_approve'],
            ['name' => 'inventory.purchase_order.fund_release'],
            ['name' => 'inventory.purchase_order.settle'],
            ['name' => 'inventory.purchase_order.complete'],
            ['name' => 'inventory.purchase_order.delete'],

            ['name' => 'inventory.purchase_return.view'],
            ['name' => 'inventory.purchase_return.create'],
            ['name' => 'inventory.purchase_return.update'],
            ['name' => 'inventory.purchase_return.post'],
            ['name' => 'inventory.purchase_return.delete'],

            ['name' => 'inventory.stock_request.view'],
            ['name' => 'inventory.stock_request.create'],
            ['name' => 'inventory.stock_request.update'],
            ['name' => 'inventory.stock_request.submit'],
            ['name' => 'inventory.stock_request.approve'],
            ['name' => 'inventory.stock_request.reject'],
            ['name' => 'inventory.stock_request.delete'],

            // Module Access Permissions
            ['name' => 'module.dashboard.access'],
            ['name' => 'module.uploads.access'],
            ['name' => 'module.materials.access'],
            ['name' => 'module.projects.access'],
            ['name' => 'module.suppliers.access'],
            ['name' => 'module.users.access'],
            ['name' => 'module.permissions.access'],
            ['name' => 'module.ui_components.access'],
            ['name' => 'module.inventory.access'],

            // Section Access Permissions
            ['name' => 'section.quick_actions.access'],
            ['name' => 'section.general.access'],
            ['name' => 'section.settings.access'],
            ['name' => 'section.ui_components.access'],

            // Accounts Module
            ['name' => 'module.accounts.access'],
            ['name' => 'accounts.chart.list'],
            ['name' => 'accounts.chart.create'],
            ['name' => 'accounts.chart.edit'],
            ['name' => 'accounts.chart.delete'],
            ['name' => 'accounts.transaction.list'],
            ['name' => 'accounts.transaction.view'],
            ['name' => 'accounts.payment.list'],
            ['name' => 'accounts.payment.create'],
            ['name' => 'accounts.payment.edit'],
            ['name' => 'accounts.payment.delete'],
            ['name' => 'accounts.collection.list'],
            ['name' => 'accounts.collection.create'],
            ['name' => 'accounts.collection.edit'],
            ['name' => 'accounts.collection.delete'],
            ['name' => 'accounts.expense.list'],
            ['name' => 'accounts.expense.create'],
            ['name' => 'accounts.expense.edit'],
            ['name' => 'accounts.expense.delete'],
            ['name' => 'accounts.purchase-payable.list'],
            ['name' => 'accounts.purchase-payable.create'],
            ['name' => 'accounts.purchase-payable.edit'],
            ['name' => 'accounts.purchase-payable.delete'],
            ['name' => 'accounts.purchase-payable.settle'],
            ['name' => 'accounts.payment.print'],
            ['name' => 'accounts.collection.print'],
            ['name' => 'accounts.expense.print'],
            ['name' => 'accounts.transaction-attachment.view'],
            ['name' => 'accounts.transaction-attachment.create'],
            ['name' => 'accounts.transaction-attachment.delete'],
            ['name' => 'accounts.settings.manage'],
            ['name' => 'module.hrm.access'],
            ['name' => 'hrm.departments.view'],
            ['name' => 'hrm.departments.create'],
            ['name' => 'hrm.departments.update'],
            ['name' => 'hrm.departments.delete'],
            ['name' => 'hrm.designations.view'],
            ['name' => 'hrm.designations.create'],
            ['name' => 'hrm.designations.update'],
            ['name' => 'hrm.designations.delete'],
            ['name' => 'hrm.employees.view'],
            ['name' => 'hrm.employees.create'],
            ['name' => 'hrm.employees.update'],
            ['name' => 'hrm.employees.delete'],
            ['name' => 'hrm.salary-structures.view'],
            ['name' => 'hrm.salary-structures.create'],
            ['name' => 'hrm.salary-structures.update'],
            ['name' => 'hrm.payrolls.view'],
            ['name' => 'hrm.payrolls.create'],
            ['name' => 'hrm.payrolls.update'],
            ['name' => 'hrm.payrolls.pay'],
            ['name' => 'hrm.payrolls.print'],
            ['name' => 'hrm.employee-advances.view'],
            ['name' => 'hrm.employee-advances.create'],
            ['name' => 'hrm.employee-advances.update'],
            ['name' => 'hrm.payroll-payments.view'],
            ['name' => 'hrm.payroll-payments.create'],

            // Inventory Permissions
            ['name' => 'inventory.purchase_order.edit'],
            // property
            ['name' => 'property.view'],
            ['name' => 'property.create'],
            ['name' => 'property.edit'],
            ['name' => 'property.delete'],

            ['name' => 'property.floor.view'],
            ['name' => 'property.floor.create'],
            ['name' => 'property.floor.edit'],
            ['name' => 'property.floor.delete'],

            ['name' => 'property.unit.view'],
            ['name' => 'property.unit.create'],
            ['name' => 'property.unit.edit'],
            ['name' => 'property.unit.delete'],

            // supplier
            ['name' => 'supplier.view'],
            ['name' => 'supplier.create'],
            ['name' => 'supplier.edit'],
            ['name' => 'supplier.delete'],
            ['name' => 'supplier.list.view'],
            ['name' => 'supplier.status.change'],
            ['name' => 'accounts.reports.statement.view'],
            ['name' => 'accounts.reports.statement.print'],
            ['name' => 'accounts.reports.statement.export'],
            ['name' => 'accounts.report.view'],
            ['name' => 'inventory.report.view'],
            ['name' => 'inventory.site_engineer.stock.view'],
            ['name' => 'inventory.site_engineer.stock_request.received'],
            ['name' => 'inventory.site_engineer.stock_request.reject'],
            ['name' => 'inventory.site_engineer.stock_request.create'],
            ['name' => 'inventory.site_engineer.stock_request.update'],
            ['name' => 'inventory.site_engineer.stock_request.view'],
            ['name' => 'inventory.site_engineer.stock_request.delete'],
            ['name' => 'inventory.site_engineer.stock_request.submit'],
            ['name' => 'inventory.purchase_order.chiefengineer_update'],
            ['name' => 'inventory.purchase_order.chairman_update'],
            ['name' => 'inventory.purchase_order.accounts_update'],
            ['name' => 'inventory.stock_request.make_pending'],
            ['name' => 'inventory.stock_request.link_product'],

            // Customer (CRM)
            ['name' => 'customer.view'],
            ['name' => 'customer.create'],
            ['name' => 'customer.edit'],
            ['name' => 'customer.delete'],

            // Property Sales
            ['name' => 'property_sale.view'],
            ['name' => 'property_sale.create'],
            ['name' => 'property_sale.edit'],
            ['name' => 'property_sale.delete'],

            // Purchase Invoice
            ['name' => 'inventory.purchase_invoice.view'],
            ['name' => 'inventory.purchase_invoice.approve'],
            ['name' => 'inventory.purchase_invoice.cancel'],
            ['name' => 'inventory.purchase_invoice.delete'],

            // Advance Refund
            ['name' => 'accounts.advance.refund'],

            // ── CRM Module ───────────────────────────────────────────────────
            // Leads
            ['name' => 'crm.lead.view'],
            ['name' => 'crm.lead.create'],
            ['name' => 'crm.lead.edit'],
            ['name' => 'crm.lead.delete'],
            ['name' => 'crm.lead.convert'],   // convert lead → customer

            // Lead Sources
            ['name' => 'crm.lead_source.view'],
            ['name' => 'crm.lead_source.create'],
            ['name' => 'crm.lead_source.edit'],
            ['name' => 'crm.lead_source.delete'],

            // CRM Tasks
            ['name' => 'crm.task.view'],
            ['name' => 'crm.task.create'],
            ['name' => 'crm.task.edit'],
            ['name' => 'crm.task.delete'],

            // Module-level access gate
            ['name' => 'module.crm.access'],

            // Marketing – Templates
            ['name' => 'marketing.template.view'],
            ['name' => 'marketing.template.create'],
            ['name' => 'marketing.template.edit'],
            ['name' => 'marketing.template.delete'],

            // Marketing – Audiences
            ['name' => 'marketing.audience.view'],
            ['name' => 'marketing.audience.create'],
            ['name' => 'marketing.audience.edit'],
            ['name' => 'marketing.audience.delete'],

            // Marketing – Campaigns
            ['name' => 'marketing.campaign.view'],
            ['name' => 'marketing.campaign.create'],
            ['name' => 'marketing.campaign.edit'],
            ['name' => 'marketing.campaign.delete'],
            ['name' => 'marketing.campaign.send'],

            // Marketing – Messages
            ['name' => 'marketing.message.view'],
            ['name' => 'marketing.message.send'],

            // Marketing – Automations
            ['name' => 'marketing.automation.view'],
            ['name' => 'marketing.automation.create'],
            ['name' => 'marketing.automation.edit'],
            ['name' => 'marketing.automation.delete'],

            // Settings – SMS Gateway
            ['name' => 'settings.sms_gateway.view'],
            ['name' => 'settings.sms_gateway.create'],
            ['name' => 'settings.sms_gateway.edit'],
            ['name' => 'settings.sms_gateway.delete'],

            // Reports Module
            ['name' => 'module.reports.access'],
            ['name' => 'reports.hub.view'],
            ['name' => 'reports.category.view'],

            // SMTP Configuration
            ['name' => 'settings.smtp.view'],

            // Sales Reports (from config/reports.php)
            ['name' => 'reports.sales.regular-client-statement.view'],
            ['name' => 'reports.sales.client-wise-statement.view'],
            ['name' => 'reports.sales.overdue-client-statement.view'],
            ['name' => 'reports.sales.classified-client-statement.view'],
            ['name' => 'reports.sales.detailed-client-statement.view'],
            ['name' => 'reports.sales.all-client-statement.view'],
            ['name' => 'reports.sales.upcoming-installments.view'],
            ['name' => 'reports.sales.collection-performance.view'],
            ['name' => 'reports.sales.defaulter-report.view'],
            ['name' => 'reports.sales.aging-outstanding.view'],
            ['name' => 'reports.sales.rent-collection.view'],
            ['name' => 'reports.sales.export'],

            // Finance Reports (from config/reports.php)
            ['name' => 'reports.finance.daily-statement.view'],
            ['name' => 'reports.finance.export'],
            ['name' => 'reports.finance.company-overview.view'],

            // Projects Reports (from config/reports.php)
            ['name' => 'reports.projects.property-list.view'],
            ['name' => 'reports.projects.export'],
            ['name' => 'reports.projects.project-list.view'],

            // Inventory Reports (from config/reports.php)
            ['name' => 'reports.inventory.stocks-report.view'],
            ['name' => 'reports.inventory.export'],

            // Salary Structure
            ['name' => 'hrm.salary-structures.delete'],

            // Work Stations
            ['name' => 'hrm.work-stations.view'],
            ['name' => 'hrm.work-stations.create'],
            ['name' => 'hrm.work-stations.update'],
            ['name' => 'hrm.work-stations.delete'],

            // Notification Settings
            ['name' => 'settings.notifications.view'],

            // Notification Module
            ['name' => 'notification.view'],
            ['name' => 'notification.create'],
            ['name' => 'notification.edit'],
            ['name' => 'notification.delete'],
            ['name' => 'notification.send'],
            ['name' => 'notification.template.view'],
            ['name' => 'notification.template.create'],
            ['name' => 'notification.template.edit'],
            ['name' => 'notification.template.delete'],

            // Queue Settings
            ['name' => 'settings.queue.view'],
        ];

        foreach ($permissions as $permission) {
            // Match by name, never by id: migrations also create permissions, so ids differ per
            // database, and renaming a row by id would hand its role grants to another permission.
            Permission::firstOrCreate(['name' => $permission['name'], 'guard_name' => 'web']);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

    }
}
