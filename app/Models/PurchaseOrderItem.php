<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PurchaseOrderItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'purchase_order_id',
        'product_id',
        'supplier_id',
        'quantity',
        'unit',
        'estimated_unit_price',
        'estimated_total_price',
        'approved_quantity',
        'approved_unit_price',
        'approved_total_price',
        'eng_approved_quantity',
        'eng_approved_unit_price',
        'eng_approved_total_price',
        'remarks',
    ];

    protected $casts = [
        'quantity' => 'decimal:3',
        'estimated_unit_price' => 'decimal:2',
        'estimated_total_price' => 'decimal:2',
        'approved_quantity' => 'decimal:3',
        'approved_unit_price' => 'decimal:2',
        'approved_total_price' => 'decimal:2',
        'eng_approved_quantity' => 'decimal:3',
        'eng_approved_unit_price' => 'decimal:2',
        'eng_approved_total_price' => 'decimal:2',
    ];

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function stockReceiveItems(): HasMany
    {
        return $this->hasMany(StockReceiveItem::class, 'purchase_order_item_id');
    }

    public function purchaseReturnItems(): HasMany
    {
        return $this->hasMany(PurchaseReturnItem::class, 'purchase_order_item_id');
    }

    /** Unit for display: the one saved on the order, else the product's. */
    public function getUnitNameAttribute(): ?string
    {
        return $this->unit ?: $this->product?->unit_name;
    }

    // What the chairman sees: own figure if set, else the engineer's, else the estimate.
    public function chairmanQuantity(): float
    {
        return (float) ($this->approved_quantity ?? $this->eng_approved_quantity ?? $this->quantity ?? 0);
    }

    public function chairmanUnitPrice(): float
    {
        return (float) ($this->approved_unit_price ?? $this->eng_approved_unit_price ?? $this->estimated_unit_price ?? 0);
    }
}
