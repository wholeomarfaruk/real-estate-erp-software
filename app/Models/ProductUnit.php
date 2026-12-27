<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProductUnit extends Model
{
    protected $fillable = [
        'name',
        'code',
        'status',
    ];

    protected $casts = [
        'status' => 'boolean',
    ];

    /** Products also store the unit by name, so a rename must reach them. */
    protected static function booted(): void
    {
        static::updated(function (ProductUnit $unit): void {
            if ($unit->wasChanged('name')) {
                Product::query()
                    ->where('product_unit_id', $unit->id)
                    ->orWhere('unit', $unit->getOriginal('name'))
                    ->update(['unit' => $unit->name, 'product_unit_id' => $unit->id]);
            }
        });
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class, 'product_unit_id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', true);
    }
}
