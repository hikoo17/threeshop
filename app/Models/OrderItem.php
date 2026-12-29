<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderItem extends Model
{
    protected $fillable = [
        'order_id',
        'shop_id',
        'external_item_id',
        'external_model_id',
        'item_name',
        'model_name',
        'sku',
        'variation',
        'image_url',
        'currency',
        'original_price',
        'unit_price',
        'quantity',
        'line_total',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'variation' => 'array',
            'metadata' => 'array',
            'original_price' => 'decimal:2',
            'unit_price' => 'decimal:2',
            'quantity' => 'integer',
            'line_total' => 'decimal:2',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }

    public function variationLabel(): ?string
    {
        if (! empty($this->variation) && is_array($this->variation)) {
            return collect($this->variation)
                ->map(fn ($value, $key) => is_string($key) ? $key.': '.$value : (string) $value)
                ->implode(' · ');
        }

        return $this->model_name ?: null;
    }
}
