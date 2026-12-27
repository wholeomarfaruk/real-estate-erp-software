<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /** The cancel button checks this permission, but it was never created, so nobody could cancel. */
    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $permission = Permission::firstOrCreate(['name' => 'inventory.stock.consumption.cancel', 'guard_name' => 'web']);
        Role::whereIn('name', ['superadmin', 'storemanager'])->where('guard_name', 'web')->get()
            ->each(fn (Role $role) => $role->givePermissionTo($permission));
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /** Grants may have been changed by hand since, so they stay. */
    public function down(): void {}
};
