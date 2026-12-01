<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Site engineers may request items that are not yet in the product master.
 * Such rows keep the typed name in `product_name` with `product_id` = null;
 * the store/admin links them to a real product before approval.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_request_items', function (Blueprint $table): void {
            $table->string('product_name', 255)->nullable()->after('product_id');
            $table->string('unit', 50)->nullable()->after('product_name');
        });

        Schema::table('stock_request_items', function (Blueprint $table): void {
            $table->dropForeign(['product_id']);
        });

        Schema::table('stock_request_items', function (Blueprint $table): void {
            $table->unsignedBigInteger('product_id')->nullable()->change();
            $table->foreign('product_id')->references('id')->on('products')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        // Unlisted rows cannot satisfy NOT NULL; remove them before reverting.
        \Illuminate\Support\Facades\DB::table('stock_request_items')->whereNull('product_id')->delete();

        Schema::table('stock_request_items', function (Blueprint $table): void {
            $table->dropForeign(['product_id']);
        });

        Schema::table('stock_request_items', function (Blueprint $table): void {
            $table->unsignedBigInteger('product_id')->nullable(false)->change();
            $table->foreign('product_id')->references('id')->on('products')->restrictOnDelete();
            $table->dropColumn(['product_name', 'unit']);
        });
    }
};
