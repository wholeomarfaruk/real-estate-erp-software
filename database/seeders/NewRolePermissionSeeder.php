<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Gives existing roles their new permissions on a database that is already in use:
 *
 *     php artisan db:seed --class=NewRolePermissionSeeder --force
 *
 * Only adds, so permissions set by hand on the Roles page stay, and it can run any number of times.
 * (AssignPermissionSeeder resets every role to its defaults; it is for new installs.)
 * Add new permissions here instead of writing a migration, and to AssignPermissionSeeder too.
 * Take a line out once it is live if the role may lose that permission by hand later.
 */
class NewRolePermissionSeeder extends Seeder
{
    /** @var array<string, string[]> role => permissions */
    private const GRANTS = [
        // Reports of their own project stores, without prices.
        'engineer' => [
            'inventory.stock.ledger.view',
            'inventory.stock.report.view',
        ],
        // Reports of every store, with prices, and of the projects assigned to them.
        'chiefengineer' => [
            'inventory.stock.ledger.view',
            'inventory.stock.report.view',
            'inventory.report.view',
            'reports.inventory.stocks-report.view',
            'reports.inventory.export',
            'reports.projects.project-list.view',
            'reports.projects.export',
        ],
        // Link the products site engineers typed by hand, or add them to the product list.
        'storemanager' => [
            'inventory.stock_request.link_product',
            // Materials Management menu. Deleting is left out: a deleted category takes its products with it.
            'module.materials.access',
            'inventory.product.view',
            'inventory.product.create',
            'inventory.product.update',
            'inventory.product_category.view',
            'inventory.product_category.create',
            'inventory.product_category.update',
            'inventory.product_unit.view',
            'inventory.product_unit.create',
            'inventory.product_unit.update',
        ],
        // Second approval and payment of purchase orders, and what they need to look up for it.
        'accounts' => [
            'section.general.access',
            'module.inventory.access',
            'inventory.purchase_order.view',
            'inventory.purchase_order.accounts_approve',
            'inventory.purchase_order.fund_release',
            'inventory.stock.receive.view',
            'customer.view',
        ],
        'admin' => ['inventory.stock_request.link_product'],
        'superadmin' => ['inventory.stock_request.link_product'],
    ];

    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (self::GRANTS as $roleName => $permissions) {
            foreach ($permissions as $permission) {
                Permission::findOrCreate($permission, 'web');
            }

            Role::query()->where('name', $roleName)->where('guard_name', 'web')->first()?->givePermissionTo($permissions);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
