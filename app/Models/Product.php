<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Product extends Model
{
    public const STATUS_ACTIVE = 'active';

    public const STATUS_INACTIVE = 'inactive';

    protected $fillable = [
        'user_id',
        'marketplace_id',
        'shop_id',
        'external_item_id',
        'name',
        'description',
        'category_id',
        'sku',
        'currency',
        'price',
        'original_price',
        'stock_available',
        'backorder_qty',
        'stock_po',
        'is_po',
        'po_days',
        'po_note',
        'stock_reserved',
        'has_model',
        'status',
        'raw_status',
        'image_url',
        'images',
        'video_url',
        'gtin_code',
        'weight',
        'package_length',
        'package_width',
        'package_height',
        'variations_count',
        'metadata',
        'item_created_at',
        'item_updated_at',
        'synced_at',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'original_price' => 'decimal:2',
            'stock_available' => 'integer',
            'backorder_qty' => 'integer',
            'stock_po' => 'integer',
            'is_po' => 'boolean',
            'po_days' => 'integer',
            'stock_reserved' => 'integer',
            'has_model' => 'boolean',
            'variations_count' => 'integer',
            'images' => 'array',
            'weight' => 'decimal:2',
            'metadata' => 'array',
            'item_created_at' => 'datetime',
            'item_updated_at' => 'datetime',
            'synced_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }

    public function marketplace(): BelongsTo
    {
        return $this->belongsTo(Marketplace::class);
    }

    public function channels(): HasMany
    {
        return $this->hasMany(ProductChannel::class);
    }

    public function variations(): HasMany
    {
        return $this->hasMany(ProductVariation::class);
    }

    public function scopeOwnedBy(Builder $query, int $userId): Builder
    {
        return $query->where('products.user_id', $userId);
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    /** @return list<string> */
    public function imageList(): array
    {
        $images = is_array($this->images) ? $this->images : [];
        if ($images === [] && $this->image_url) {
            $images = [$this->image_url];
        }

        return array_values(array_filter($images, fn ($url) => is_string($url) && $url !== ''));
    }

    public function poEstimateDays(): int
    {
        return max(1, (int) ($this->po_days ?: 7));
    }

    /**
     * Produk yang ditambahkan manual dari web (bukan hasil sinkronisasi Shopee).
     */
    public function isLocal(): bool
    {
        return is_array($this->metadata) && ($this->metadata['source'] ?? null) === 'local';
    }

    public function statusLabel(): string
    {
        return $this->isActive() ? 'Aktif' : 'Nonaktif';
    }
}
