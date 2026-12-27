<?php

namespace App\Models;

use App\Enums\Inventory\ProductStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Product extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'sku',
        'category_id',
        'brand_id',
        'description',
        'minimum_stock_level',
        'status',
        'unit',
        'product_unit_id',
        'image_id',
    ];

    protected $casts = [
        'minimum_stock_level' => 'decimal:3',
        'status' => ProductStatus::class,
    ];

    /** Keep the unit name and product_unit_id in step, whichever one a form fills. */
    protected static function booted(): void
    {
        static::saving(function (Product $product): void {
            $attributes = $product->getAttributes();
            $name = trim((string) ($attributes['unit'] ?? ''));

            if ($product->isDirty('unit') && $name !== '') {
                $product->product_unit_id = ProductUnit::query()
                    ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
                    ->value('id');
            } elseif ($product->isDirty('product_unit_id')) {
                $product->setAttribute('unit', ProductUnit::query()->whereKey($attributes['product_unit_id'] ?? null)->value('name'));
            } elseif ($product->isDirty('unit')) {
                $product->product_unit_id = null;
            }
        });
    }

    /**
     * Unit name for display. Use this instead of `$product->unit`: the `unit`
     * column hides the unit() relation of the same name.
     */
    public function getUnitNameAttribute(): ?string
    {
        $attributes = $this->getAttributes();

        if (filled($attributes['unit'] ?? null)) {
            return (string) $attributes['unit'];
        }

        return empty($attributes['product_unit_id']) ? null : $this->getRelationValue('unit')?->name;
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ProductCategory::class, 'category_id');
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(ProductBrand::class, 'brand_id');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(ProductUnit::class, 'product_unit_id');
    }

    public function stockBalances(): HasMany
    {
        return $this->hasMany(StockBalance::class);
    }

    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    public function purchaseReturnItems(): HasMany
    {
        return $this->hasMany(PurchaseReturnItem::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', ProductStatus::ACTIVE->value);
    }
}
