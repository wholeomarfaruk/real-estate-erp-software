<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /** Every panel in config/panels.php can be assigned; these roles can open the Projects menu they already see. */
    public function up(): void
    {
        foreach (config('panels') as $slug => $panel) {
            if (DB::table('panels')->where('slug', $slug)->exists()) {
                DB::table('panels')->where('slug', $slug)->update(['name' => $panel['name'], 'updated_at' => now()]);
            } else {
                DB::table('panels')->insert(['name' => $panel['name'], 'slug' => $slug, 'created_at' => now(), 'updated_at' => now()]);
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        if (Permission::where('name', 'project.view')->where('guard_name', 'web')->exists()) {
            Role::whereIn('name', ['chairman', 'md', 'engineer'])->where('guard_name', 'web')->get()
                ->each(fn (Role $role) => $role->givePermissionTo('project.view'));
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /** Assignments and grants may have been changed by hand since, so they stay. */
    public function down(): void {}
};
