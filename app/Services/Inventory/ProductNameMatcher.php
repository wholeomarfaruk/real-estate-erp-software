<?php

namespace App\Services\Inventory;

use App\Models\Product;
use Illuminate\Support\Collection;

/**
 * Finds products whose name looks like a typed name: other word order, spelling
 * mistakes and missing words ("cemnt holcim" finds "Holcim Cement 50kg").
 */
class ProductNameMatcher
{
    private const MINIMUM_SCORE = 0.5;

    /** @var Collection<int, array{product: Product, words: string[]}>|null */
    private ?Collection $products = null;

    /** Same name whatever the letter case and spacing. */
    public static function normalize(?string $name): string
    {
        return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', (string) $name)));
    }

    /**
     * Lower case words. Letters and digits are split, so "10mm" and "10 mm" are the same.
     *
     * @return string[]
     */
    public static function words(?string $name): array
    {
        preg_match_all('/[\p{L}\p{M}]+|\d+/u', mb_strtolower((string) $name), $matches);

        return array_values(array_unique($matches[0]));
    }

    /**
     * Active products that look like the name, best first.
     *
     * @return Collection<int, Product>
     */
    public function similar(string $name, int $limit = 3): Collection
    {
        $typed = self::words($name);

        if ($typed === []) {
            return collect();
        }

        return $this->products()
            ->map(fn (array $row): array => ['product' => $row['product'], 'score' => $this->score($typed, $row['words'])])
            ->filter(fn (array $row): bool => $row['score'] >= self::MINIMUM_SCORE)
            ->sortByDesc('score')
            ->take($limit)
            ->pluck('product')
            ->values();
    }

    /** @return Collection<int, array{product: Product, words: string[]}> */
    private function products(): Collection
    {
        return $this->products ??= Product::query()
            ->active()
            ->orderBy('name')
            ->get(['id', 'name', 'sku', 'unit', 'product_unit_id'])
            ->map(fn (Product $product): array => ['product' => $product, 'words' => self::words($product->name)])
            ->toBase();
    }

    /** Mostly how much of the typed name is in the product name, and a little the other way round. */
    private function score(array $typed, array $words): float
    {
        return $words === [] ? 0.0 : 0.75 * $this->coverage($typed, $words) + 0.25 * $this->coverage($words, $typed);
    }

    /** Share of $needles found in $haystack; longer words count more. */
    private function coverage(array $needles, array $haystack): float
    {
        $found = $total = 0.0;

        foreach ($needles as $needle) {
            $length = mb_strlen($needle);
            $total += $length;
            $found += $length * max(array_map(fn (string $word): float => $this->wordScore($needle, $word), $haystack));
        }

        return $found / $total;
    }

    private function wordScore(string $a, string $b): float
    {
        if ($a === $b) {
            return 1.0;
        }

        // 10 and 12 are different sizes, not a spelling mistake.
        if (ctype_digit($a) || ctype_digit($b)) {
            return 0.0;
        }

        $pairsA = $this->pairs($a);
        $pairsB = $this->pairs($b);

        if ($pairsA === [] || $pairsB === []) {
            return 0.0;
        }

        $score = 2 * count(array_intersect($pairsA, $pairsB)) / (count($pairsA) + count($pairsB));

        return $score >= 0.4 ? min(1.0, $score) : 0.0;
    }

    /**
     * Neighbouring letter pairs, by character so Bangla works too.
     *
     * @return string[]
     */
    private function pairs(string $word): array
    {
        $letters = mb_str_split($word);
        $pairs = [];

        for ($i = 0; $i < count($letters) - 1; $i++) {
            $pairs[] = $letters[$i].$letters[$i + 1];
        }

        return array_values(array_unique($pairs));
    }
}
