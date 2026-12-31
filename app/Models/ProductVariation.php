<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProductVariation extends Model
{
    protected $fillable = [
        'product_id',
        'shop_id',
        'external_model_id',
        'name',
        'sku',
        'price',
        'cost_price',
        'original_price',
        'stock_available',
        'backorder_qty',
        'min_stock',
        'stock_po',
        'is_po',
        'po_days',
        'po_note',
        'stock_reserved',
        'status',
        'image_url',
        'options',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'cost_price' => 'decimal:2',
            'original_price' => 'decimal:2',
            'stock_available' => 'integer',
            'backorder_qty' => 'integer',
            'min_stock' => 'integer',
            'stock_po' => 'integer',
            'is_po' => 'boolean',
            'po_days' => 'integer',
            'stock_reserved' => 'integer',
            'options' => 'array',
            'metadata' => 'array',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }

    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class, 'variation_id');
    }

    public function isDefault(): bool
    {
        return (string) $this->external_model_id === '0';
    }

    public function poEstimateDays(): int
    {
        return max(1, (int) ($this->po_days ?: 7));
    }
}
