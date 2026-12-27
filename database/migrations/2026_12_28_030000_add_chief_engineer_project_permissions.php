<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Chief engineers can open their assigned projects, write estimates for them and see
 * the stock of every store. Only adds; nothing is taken away.
 */
return new class extends Migration
{
    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $names = [
            'section.general.access',
            'module.projects.access',
            'module.inventory.access',
            'project.view',
            'project.estimate.create',
            'inventory.site_engineer.stock.view',
        ];

        foreach ($names as $name) {
            Permission::findOrCreate($name, 'web');
        }

        Role::where('name', 'chiefengineer')->where('guard_name', 'web')->first()?->givePermissionTo($names);
        Role::where('name', 'superadmin')->where('guard_name', 'web')->first()?->givePermissionTo('project.estimate.create');

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /** Grants may have been changed by hand since, so they stay. */
    public function down(): void {}
};
