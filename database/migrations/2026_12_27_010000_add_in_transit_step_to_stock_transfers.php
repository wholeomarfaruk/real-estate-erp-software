<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Transfers get a dispatch step (goods in transit) with its own permission, and
 * site engineers set on a project get access to that project's store.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transfer_transactions', function (Blueprint $table): void {
            $table->foreignId('dispatched_by')->nullable()->after('approved_by')->constrained('users')->nullOnDelete();
            $table->timestamp('dispatched_at')->nullable()->after('approved_at');
        });

        // Whoever could complete a transfer can also dispatch it.
        $dispatch = Permission::findOrCreate('inventory.stock.transfer.dispatch', 'web');
        if (Permission::where('name', 'inventory.stock.transfer.complete')->where('guard_name', 'web')->exists()) {
            foreach (Role::permission('inventory.stock.transfer.complete')->get() as $role) {
                $role->givePermissionTo($dispatch);
            }
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (DB::table('projects')->whereNotNull('site_engineer_id')->get(['id', 'site_engineer_id']) as $project) {
            $row = ['project_id' => $project->id, 'user_id' => $project->site_engineer_id];
            if (! DB::table('engineer_projects')->where($row)->exists()) {
                DB::table('engineer_projects')->insert($row);
            }
        }
    }

    public function down(): void
    {
        Schema::table('transfer_transactions', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('dispatched_by');
            $table->dropColumn('dispatched_at');
        });

        Permission::where('name', 'inventory.stock.transfer.dispatch')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
