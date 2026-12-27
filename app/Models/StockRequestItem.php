<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockRequestItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'stock_request_id',
        'product_id',
        'product_name',
        'unit',
        'quantity',
        'approved_quantity',
        'fulfilled_quantity',
        'remarks',
    ];

    protected $casts = [
        'quantity' => 'decimal:3',
        'approved_quantity' => 'decimal:3',
        'fulfilled_quantity' => 'decimal:3',
    ];

    public function stockRequest(): BelongsTo
    {
        return $this->belongsTo(StockRequest::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** Item typed by the requester that is not linked to a product yet. */
    public function isUnlisted(): bool
    {
        return $this->product_id === null;
    }

    /** Unit for display: the linked product's, else the one typed by the requester. */
    public function getUnitNameAttribute(): ?string
    {
        return $this->product?->unit_name ?: ($this->unit ?: null);
    }

    /** Product name for display: the linked product, else the typed name. */
    public function getDisplayNameAttribute(): string
    {
        return $this->product?->name ?? ($this->product_name ?: 'N/A');
    }
}
