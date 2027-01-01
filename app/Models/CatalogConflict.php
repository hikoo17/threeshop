<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CatalogConflict extends Model
{
    public const STATUS_OPEN = 'open';

    public const STATUS_RESOLVED_LOCAL = 'resolved_local';

    public const STATUS_RESOLVED_REMOTE = 'resolved_remote';

    public const STATUS_IGNORED = 'ignored';

    /** @var array<string, string> */
    public const FIELD_LABELS = [
        'name' => 'Nama produk',
        'description' => 'Deskripsi',
        'price' => 'Harga',
        'sku' => 'SKU',
    ];

    /** @var array<string, string> */
    public const STATUS_LABELS = [
        self::STATUS_OPEN => 'Perlu keputusan',
        self::STATUS_RESOLVED_LOCAL => 'Memakai data ThreeShop',
        self::STATUS_RESOLVED_REMOTE => 'Memakai data marketplace',
        self::STATUS_IGNORED => 'Diabaikan',
    ];

    protected $fillable = [
        'user_id',
        'master_product_id',
        'product_id',
        'shop_id',
        'field',
        'local_value',
        'remote_value',
        'status',
        'resolved_at',
    ];

    protected function casts(): array
    {
        return [
            'resolved_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function masterProduct(): BelongsTo
    {
        return $this->belongsTo(MasterProduct::class);
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_OPEN);
    }

    public function fieldLabel(): string
    {
        return self::FIELD_LABELS[$this->field] ?? ucfirst((string) $this->field);
    }

    public function statusLabel(): string
    {
        return self::STATUS_LABELS[$this->status] ?? ucfirst((string) $this->status);
    }
}
