<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Product Categories / Units get their own permissions (were sharing inventory.product.*),
 * plus permissions that the code checks but were never created.
 * Roles that had inventory.product.X get the new category/unit X so nothing disappears.
 */
return new class extends Migration
{
    public function up(): void
    {
        $copyFromProduct = [];
        foreach (['product_category', 'product_unit'] as $group) {
            foreach (['view', 'create', 'update', 'delete'] as $action) {
                $copyFromProduct["inventory.$group.$action"] = "inventory.product.$action";
            }
        }

        foreach ($copyFromProduct as $new => $source) {
            Permission::findOrCreate($new, 'web');
            // On a new database the seeder has not created the source permission yet.
            if (! Permission::query()->where('name', $source)->where('guard_name', 'web')->exists()) {
                continue;
            }

            foreach (Role::permission($source)->get() as $role) {
                $role->givePermissionTo($new);
            }
        }

        foreach ([
            'inventory.site_engineer.stock_request.approve',
            'inventory.purchase_order.approvals.update',
            'inventory.site_engineer.stock.transfer.create',
        ] as $name) {
            Permission::findOrCreate($name, 'web');
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::query()->where('name', 'like', 'inventory.product_category.%')
            ->orWhere('name', 'like', 'inventory.product_unit.%')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
