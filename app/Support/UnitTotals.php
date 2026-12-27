<?php

namespace App\Support;

use App\Models\StockBalance;

/**
 * Totals a quantity per measurement unit ("10 bag, 2.5 kg").
 * Adding bags to kilograms gives a number that means nothing.
 */
class UnitTotals
{
    /**
     * @param  iterable<mixed>  $items  rows exposing `unit_name`, unless $unit says where the unit is
     * @param  callable(mixed):float  $quantity
     * @param  (callable(mixed):?string)|null  $unit
     */
    public static function format(iterable $items, callable $quantity, ?callable $unit = null): string
    {
        $totals = [];

        foreach ($items as $item) {
            $name = trim((string) ($unit ? $unit($item) : $item->unit_name));
            $totals[$name] = ($totals[$name] ?? 0) + (float) $quantity($item);
        }

        // Units that add up to nothing only make the list longer.
        $totals = array_filter($totals, fn (float $total): bool => round($total, 3) != 0);

        if ($totals === []) {
            return '0';
        }

        return collect($totals)
            ->map(fn (float $total, string|int $unit): string => trim(self::number($total).' '.$unit))
            ->implode(', ');
    }

    /**
     * Stock held in each store.
     *
     * @param  array<int, int>  $storeIds
     * @return array<int, array{text: string, units: int}>  keyed by store id; `units` = how many different units it holds
     */
    public static function byStore(array $storeIds): array
    {
        return StockBalance::query()
            ->join('products', 'products.id', '=', 'stock_balances.product_id')
            ->whereIn('stock_balances.store_id', $storeIds)
            ->groupBy('stock_balances.store_id', 'products.unit')
            ->orderBy('products.unit')
            ->selectRaw('stock_balances.store_id, products.unit AS unit_label, SUM(stock_balances.quantity) AS total_qty')
            ->toBase()
            ->get()
            ->groupBy('store_id')
            ->map(fn ($rows): array => [
                'text' => self::format($rows, fn ($row): float => (float) $row->total_qty, fn ($row): ?string => $row->unit_label),
                'units' => $rows->filter(fn ($row): bool => round((float) $row->total_qty, 3) != 0)->count(),
            ])
            ->all();
    }

    private static function number(float $value): string
    {
        return rtrim(rtrim(number_format($value, 3), '0'), '.');
    }
}
