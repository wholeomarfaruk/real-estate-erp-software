<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Everything a site engineer needs for their own project store: see stock, request
 * material, receive transfers and write consumption. Only adds; nothing is taken away.
 */
return new class extends Migration
{
    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $names = [
            'section.general.access',
            'module.inventory.access',
            'module.projects.access',
            'project.view',
            'inventory.site_engineer.stock.view',
            'inventory.site_engineer.stock_request.view',
            'inventory.site_engineer.stock_request.create',
            'inventory.site_engineer.stock_request.update',
            'inventory.site_engineer.stock_request.submit',
            'inventory.site_engineer.stock_request.delete',
            'inventory.stock.transfer.view',
            'inventory.stock.transfer.complete',
            'inventory.stock.consumption.view',
            'inventory.stock.consumption.create',
            'inventory.stock.consumption.update',
        ];

        foreach ($names as $name) {
            Permission::findOrCreate($name, 'web');
        }

        Role::where('name', 'engineer')->where('guard_name', 'web')->first()?->givePermissionTo($names);
        Role::where('name', 'superadmin')->where('guard_name', 'web')->first()?->givePermissionTo('inventory.site_engineer.stock.view');

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /** Grants may have been changed by hand since, so they stay. */
    public function down(): void {}
};
