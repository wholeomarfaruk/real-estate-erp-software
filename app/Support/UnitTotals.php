<?php

namespace App\Support;

/**
 * Totals a quantity per measurement unit ("10 bag, 2.5 kg").
 * Adding bags to kilograms gives a number that means nothing.
 */
class UnitTotals
{
    /**
     * @param  iterable<mixed>  $items  rows exposing `unit_name`
     * @param  callable(mixed):float  $quantity
     */
    public static function format(iterable $items, callable $quantity): string
    {
        $totals = [];

        foreach ($items as $item) {
            $unit = (string) $item->unit_name;
            $totals[$unit] = ($totals[$unit] ?? 0) + (float) $quantity($item);
        }

        if ($totals === []) {
            return '0';
        }

        return collect($totals)
            ->map(fn (float $total, string|int $unit): string => trim(self::number($total).' '.$unit))
            ->implode(', ');
    }

    private static function number(float $value): string
    {
        return rtrim(rtrim(number_format($value, 3), '0'), '.');
    }
}
