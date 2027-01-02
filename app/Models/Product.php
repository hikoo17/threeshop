<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

class Product extends Model
{
    public const STATUS_ACTIVE = 'active';

    public const STATUS_INACTIVE = 'inactive';

    public const SYNC_SYNCED = 'synced';

    public const SYNC_PENDING = 'pending';

    public const SYNC_FAILED = 'failed';

    public const SYNC_NOT_CONNECTED = 'not_connected';

    /** @var array<string, string> */
    public const SYNC_LABELS = [
        self::SYNC_SYNCED => 'Tersinkron',
        self::SYNC_PENDING => 'Menunggu',
        self::SYNC_FAILED => 'Gagal',
        self::SYNC_NOT_CONNECTED => 'Belum terhubung',
    ];

    /** @var array<string, string> */
    public const SYNC_TONES = [
        self::SYNC_SYNCED => 'success',
        self::SYNC_PENDING => 'warning',
        self::SYNC_FAILED => 'danger',
        self::SYNC_NOT_CONNECTED => 'neutral',
    ];

    protected $fillable = [
        'user_id',
        'master_product_id',
        'marketplace_id',
        'shop_id',
        'external_item_id',
        'name',
        'description',
        'category_id',
        'product_category_id',
        'unit_id',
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
        'sync_status',
        'sync_error',
        'pending_fields',
        'last_sync_direction',
        'last_sync_fields',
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
            'pending_fields' => 'array',
            'last_sync_fields' => 'array',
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

    public function masterProduct(): BelongsTo
    {
        return $this->belongsTo(MasterProduct::class);
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }

    public function marketplace(): BelongsTo
    {
        return $this->belongsTo(Marketplace::class);
    }

    public function productCategory(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'product_category_id');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function channels(): HasMany
    {
        return $this->hasMany(ProductChannel::class);
    }

    public function variations(): HasMany
    {
        return $this->hasMany(ProductVariation::class);
    }

    public function catalogSyncLogs(): HasMany
    {
        return $this->hasMany(CatalogSyncLog::class);
    }

    public function catalogConflicts(): HasMany
    {
        return $this->hasMany(CatalogConflict::class);
    }

    public function openConflicts(): HasMany
    {
        return $this->catalogConflicts()->where('status', CatalogConflict::STATUS_OPEN);
    }

    public function scopeOwnedBy(Builder $query, int $userId): Builder
    {
        return $query->where('products.user_id', $userId);
    }

    public function scopeNeedsSync(Builder $query): Builder
    {
        return $query->whereIn('products.sync_status', [self::SYNC_PENDING, self::SYNC_FAILED]);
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

    /**
     * Listing sudah punya identitas di marketplace (bukan produk lokal draft).
     */
    public function isConnected(): bool
    {
        $externalId = trim((string) $this->external_item_id);

        return ! $this->isLocal()
            && $externalId !== ''
            && ! str_starts_with($externalId, 'LOCAL-');
    }

    /**
     * Channel tambahan di luar toko utama listing (channel toko utama tidak
     * dihitung dua kali sebagai listing terpisah).
     */
    public function extraChannels(): Collection
    {
        return $this->channels
            ->filter(fn (ProductChannel $channel) => (int) $channel->shop_id !== (int) $this->shop_id)
            ->values();
    }

    public function connectedListingCount(): int
    {
        $primary = $this->isConnected() ? 1 : 0;
        $extra = $this->extraChannels()
            ->where('status', ProductChannel::STATUS_ACTIVE)
            ->count();

        return $primary + $extra;
    }

    public function syncState(): string
    {
        $state = (string) ($this->sync_status ?: '');

        if (in_array($state, [self::SYNC_SYNCED, self::SYNC_PENDING, self::SYNC_FAILED, self::SYNC_NOT_CONNECTED], true)) {
            return $state;
        }

        return $this->isConnected() ? self::SYNC_SYNCED : self::SYNC_NOT_CONNECTED;
    }

    public function syncStateLabel(): string
    {
        $state = $this->syncState();

        if ($state === self::SYNC_SYNCED && $this->isConnected() && ! $this->synced_at) {
            return 'Belum tersinkron';
        }

        return self::SYNC_LABELS[$state] ?? 'Belum terhubung';
    }

    public function syncStateTone(): string
    {
        if ($this->syncStateLabel() === 'Belum tersinkron') {
            return 'warning';
        }

        return self::SYNC_TONES[$this->syncState()] ?? 'neutral';
    }

    /**
     * @param  list<string>  $fields
     */
    public function markPending(array $fields = []): void
    {
        $existing = is_array($this->pending_fields) ? $this->pending_fields : [];
        $merged = array_values(array_unique(array_merge($existing, $fields)));

        $this->forceFill([
            'sync_status' => self::SYNC_PENDING,
            'pending_fields' => $merged !== [] ? $merged : null,
            'sync_error' => null,
        ])->saveQuietly();
    }

    /**
     * @param  list<string>  $fields
     */
    public function markSynced(array $fields = [], string $direction = CatalogSyncLog::DIRECTION_EXPORT): void
    {
        $remaining = array_values(array_diff(
            is_array($this->pending_fields) ? $this->pending_fields : [],
            $fields,
        ));

        $this->forceFill([
            'sync_status' => $remaining === [] ? self::SYNC_SYNCED : self::SYNC_PENDING,
            'pending_fields' => $remaining !== [] ? $remaining : null,
            'sync_error' => null,
            'last_sync_direction' => $direction,
            'last_sync_fields' => $fields !== [] ? $fields : null,
            'synced_at' => now(),
        ])->saveQuietly();
    }

    public function markFailed(string $error): void
    {
        $this->forceFill([
            'sync_status' => self::SYNC_FAILED,
            'sync_error' => mb_substr(trim($error), 0, 1000),
        ])->saveQuietly();
    }

    public function statusLabel(): string
    {
        return $this->isActive() ? 'Aktif' : 'Nonaktif';
    }
}
