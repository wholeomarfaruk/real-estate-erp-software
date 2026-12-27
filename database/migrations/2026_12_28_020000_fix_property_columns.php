<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The property forms save these columns, but no migration created them. A property may also
 * have no project, which the table did not allow.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('properties', function (Blueprint $table): void {
            foreach (['property_type', 'purpose'] as $column) {
                if (! Schema::hasColumn('properties', $column)) {
                    $table->string($column)->nullable();
                }
            }

            if (! Schema::hasColumn('properties', 'description')) {
                $table->text('description')->nullable();
            }

            if (! Schema::hasColumn('properties', 'total_floors')) {
                $table->unsignedInteger('total_floors')->nullable();
            }
        });

        Schema::table('properties', function (Blueprint $table): void {
            $table->unsignedBigInteger('project_id')->nullable()->change();
        });
    }

    /** Nothing to undo: the columns may have existed before and hold data. */
    public function down(): void {}
};
