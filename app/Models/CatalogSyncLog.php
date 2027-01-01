<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CatalogSyncLog extends Model
{
    public const DIRECTION_IMPORT = 'import';

    public const DIRECTION_EXPORT = 'export';

    public const STATUS_PENDING = 'pending';

    public const STATUS_SUCCESS = 'success';

    public const STATUS_FAILED = 'failed';

    public const STATUS_PARTIAL = 'partial';

    public const STATUS_CANCELLED = 'cancelled';

    /** @var array<string, string> */
    public const DIRECTION_LABELS = [
        self::DIRECTION_IMPORT => 'Impor',
        self::DIRECTION_EXPORT => 'Ekspor',
    ];

    /** @var array<string, string> */
    public const STATUS_LABELS = [
        self::STATUS_PENDING => 'Tertunda',
        self::STATUS_SUCCESS => 'Berhasil',
        self::STATUS_FAILED => 'Gagal',
        self::STATUS_PARTIAL => 'Sebagian',
        self::STATUS_CANCELLED => 'Dibatalkan',
    ];

    /** @var array<string, string> */
    public const STATUS_TONES = [
        self::STATUS_PENDING => 'warning',
        self::STATUS_SUCCESS => 'success',
        self::STATUS_FAILED => 'danger',
        self::STATUS_PARTIAL => 'warning',
        self::STATUS_CANCELLED => 'neutral',
    ];

    /** @var array<string, string> */
    public const ACTION_LABELS = [
        'import' => 'Impor produk',
        'map' => 'Mapping listing',
        'publish' => 'Publikasi produk',
        'update' => 'Update katalog',
        'pull' => 'Tarik data',
        'conflict_resolve' => 'Penyelesaian konflik',
        'disconnect' => 'Putuskan listing',
    ];

    /** @var array<string, string> */
    public const FIELD_LABELS = [
        'name' => 'Nama produk',
        'description' => 'Deskripsi',
        'price' => 'Harga',
        'sku' => 'SKU',
        'variations' => 'Variasi',
        'status' => 'Status listing',
        'images' => 'Gambar',
        'category' => 'Kategori',
    ];

    protected $fillable = [
        'user_id',
        'master_product_id',
        'product_id',
        'shop_id',
        'marketplace_id',
        'direction',
        'action',
        'status',
        'fields',
        'message',
        'error',
        'response',
        'started_at',
        'finished_at',
    ];

    protected function casts(): array
    {
        return [
            'fields' => 'array',
            'response' => 'array',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function masterProduct(): BelongsTo
    {
        return $this->belongsTo(MasterProduct::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }

    public function marketplace(): BelongsTo
    {
        return $this->belongsTo(Marketplace::class);
    }

    public function scopeOwnedBy(Builder $query, int $userId): Builder
    {
        return $query->where('user_id', $userId);
    }

    public function directionLabel(): string
    {
        return self::DIRECTION_LABELS[$this->direction] ?? ucfirst((string) $this->direction);
    }

    public function statusLabel(): string
    {
        return self::STATUS_LABELS[$this->status] ?? ucfirst((string) $this->status);
    }

    public function statusTone(): string
    {
        return self::STATUS_TONES[$this->status] ?? 'neutral';
    }

    public function actionLabel(): string
    {
        return self::ACTION_LABELS[$this->action] ?? ucfirst(str_replace('_', ' ', (string) $this->action));
    }

    /**
     * @return list<string>
     */
    public function fieldLabels(): array
    {
        $fields = is_array($this->fields) ? $this->fields : [];

        return array_values(array_map(
            fn (string $field) => self::FIELD_LABELS[$field] ?? $field,
            array_filter($fields, 'is_string'),
        ));
    }
}
