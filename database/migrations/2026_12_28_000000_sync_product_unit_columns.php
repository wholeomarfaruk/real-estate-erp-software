<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Products keep their unit twice: `unit` (name) and `product_unit_id`.
 * Older forms filled only one of them, so fill whichever is missing.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (DB::table('product_units')->get(['id', 'name']) as $unit) {
            DB::table('products')
                ->where('product_unit_id', $unit->id)
                ->where(fn ($query) => $query->whereNull('unit')->orWhere('unit', ''))
                ->update(['unit' => $unit->name]);

            DB::table('products')
                ->whereNull('product_unit_id')
                ->whereRaw('LOWER(unit) = ?', [mb_strtolower($unit->name)])
                ->update(['product_unit_id' => $unit->id]);
        }
    }

    public function down(): void
    {
        // Data fill only; nothing to revert.
    }
};
