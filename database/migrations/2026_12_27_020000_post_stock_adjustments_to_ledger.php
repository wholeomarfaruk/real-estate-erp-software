<?php

use Database\Seeders\StockAdjustmentAccountingSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_adjustments', function (Blueprint $table): void {
            $table->boolean('is_opening')->default(false)->after('adjustment_type');
            $table->foreignId('transaction_id')->nullable()->after('status')->constrained('transactions')->nullOnDelete();
        });

        (new StockAdjustmentAccountingSeeder)->run();
    }

    /** The accounts and events stay: posted transactions may use them. */
    public function down(): void
    {
        Schema::table('stock_adjustments', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('transaction_id');
            $table->dropColumn('is_opening');
        });
    }
};
