<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

class Shop extends Model
{
    use HasFactory;

    public const STATUS_CONNECTED = 'connected';

    public const STATUS_NEEDS_REAUTH = 'needs_reauth';

    public const STATUS_ERROR = 'error';

    public const STATUS_DISCONNECTED = 'disconnected';

    /** @var array<string, string> */
    public const STATUS_LABELS = [
        self::STATUS_CONNECTED => 'Terhubung',
        self::STATUS_NEEDS_REAUTH => 'Perlu otorisasi ulang',
        self::STATUS_ERROR => 'Gangguan koneksi',
        self::STATUS_DISCONNECTED => 'Terputus',
    ];

    protected $fillable = [
        'user_id',
        'marketplace_id',
        'marketplace_connection_id',
        'external_shop_id',
        'name',
        'code',
        'region',
        'currency',
        'seller_type',
        'shop_cipher',
        'status',
        'is_mock',
        'authorization_expires_at',
        'last_synced_at',
        'orders_synced_at',
        'products_synced_at',
        'tracking_synced_at',
        'last_sync_status',
        'last_sync_error',
        'last_error',
        'metadata',
    ];

    /**
     * Cipher dan metadata mentah tidak boleh ikut terserialisasi ke frontend.
     *
     * @var list<string>
     */
    protected $hidden = [
        'shop_cipher',
    ];

    protected function casts(): array
    {
        return [
            'shop_cipher' => 'encrypted',
            'is_mock' => 'boolean',
            'authorization_expires_at' => 'datetime',
            'last_synced_at' => 'datetime',
            'orders_synced_at' => 'datetime',
            'products_synced_at' => 'datetime',
            'tracking_synced_at' => 'datetime',
            'metadata' => 'array',
        ];
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    /**
     * Toko yang datanya dapat disinkronkan dari API commerce (saat ini hanya
     * toko Shopee nyata; toko simulasi dan TikTok Shop belum didukung).
     */
    public function supportsCommerceSync(): bool
    {
        return ! $this->is_mock
            && $this->marketplace?->code === Marketplace::CODE_SHOPEE
            && $this->status !== self::STATUS_DISCONNECTED;
    }

    public function commerceUnsupportedReason(): ?string
    {
        if ($this->is_mock) {
            return 'Toko simulasi tidak disinkronkan dengan data nyata.';
        }

        if ($this->marketplace?->code !== Marketplace::CODE_SHOPEE) {
            return 'Sinkronisasi data commerce baru tersedia untuk Shopee.';
        }

        if ($this->status === self::STATUS_DISCONNECTED) {
            return 'Toko sudah terputus.';
        }

        return null;
    }

    public function syncStatusLabel(): string
    {
        return match ($this->last_sync_status) {
            'running' => 'Menyinkronkan…',
            'success' => 'Sinkron',
            'partial' => 'Sebagian berhasil',
            'error' => 'Gagal sinkron',
            default => 'Belum disinkronkan',
        };
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function marketplace(): BelongsTo
    {
        return $this->belongsTo(Marketplace::class);
    }

    public function connection(): BelongsTo
    {
        return $this->belongsTo(MarketplaceConnection::class, 'marketplace_connection_id');
    }

    public function syncLogs(): HasMany
    {
        return $this->hasMany(SyncLog::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', '!=', self::STATUS_DISCONNECTED);
    }

    public function scopeOwnedBy(Builder $query, int $userId): Builder
    {
        return $query->where('user_id', $userId);
    }

    public function isMock(): bool
    {
        return (bool) $this->is_mock;
    }

    public function needsAttention(): bool
    {
        return in_array($this->status, [self::STATUS_NEEDS_REAUTH, self::STATUS_ERROR], true)
            || in_array($this->tokenStatus(), ['expired', 'missing'], true);
    }

    public function tokenStatus(): string
    {
        // Catatan: di dalam kelas Model, `$this->connection` merujuk ke properti
        // bawaan Eloquent (nama koneksi database), bukan relasi. Gunakan getRelation().
        $connection = $this->relationLoaded('connection') ? $this->getRelation('connection') : $this->connection()->first();

        return $connection?->tokenStatus() ?? 'missing';
    }

    public function tokenExpiresAt(): ?Carbon
    {
        $connection = $this->relationLoaded('connection') ? $this->getRelation('connection') : $this->connection()->first();

        return $connection?->tokenExpiresAt();
    }

    public function statusLabel(): string
    {
        return self::STATUS_LABELS[$this->status] ?? ucfirst($this->status);
    }

    public function sellerTypeLabel(): string
    {
        return match ($this->seller_type) {
            'CROSS_BORDER' => 'Cross-border',
            'LOCAL' => 'Lokal',
            'mock' => 'Simulasi',
            default => $this->seller_type ? ucfirst(strtolower(str_replace('_', ' ', $this->seller_type))) : '—',
        };
    }
}
