<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SyncLog extends Model
{
    use HasFactory;

    public const STATUS_SUCCESS = 'success';

    public const STATUS_INFO = 'info';

    public const STATUS_WARNING = 'warning';

    public const STATUS_ERROR = 'error';

    /** @var array<string, string> */
    public const STATUS_LABELS = [
        self::STATUS_SUCCESS => 'Berhasil',
        self::STATUS_INFO => 'Informasi',
        self::STATUS_WARNING => 'Peringatan',
        self::STATUS_ERROR => 'Gagal',
    ];

    /** @var array<string, string> */
    public const TYPE_LABELS = [
        'oauth.connect' => 'Koneksi OAuth',
        'oauth.callback' => 'Callback OAuth',
        'token.refresh' => 'Refresh token',
        'shop.sync' => 'Sinkronisasi toko',
        'shop.disconnect' => 'Putuskan toko',
        'mock.connect' => 'Simulasi koneksi',
        'order.sync' => 'Sinkronisasi pesanan',
        'product.sync' => 'Sinkronisasi produk',
        'tracking.sync' => 'Sinkronisasi pengiriman',
        'data.sync' => 'Sinkronisasi data',
        'push.callback' => 'Callback Push Shopee',
        'push.process' => 'Sinkronisasi dari Push Shopee',
        'push.config' => 'Pengaturan Push Shopee',
        'api.error' => 'Kesalahan API',
    ];

    protected $fillable = [
        'user_id',
        'marketplace_id',
        'shop_id',
        'marketplace_connection_id',
        'type',
        'status',
        'message',
        'context',
        'request_id',
        'error_code',
    ];

    protected function casts(): array
    {
        return [
            'context' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function marketplace(): BelongsTo
    {
        return $this->belongsTo(Marketplace::class);
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }

    public function connection(): BelongsTo
    {
        return $this->belongsTo(MarketplaceConnection::class, 'marketplace_connection_id');
    }

    public function scopeOwnedBy(Builder $query, int $userId): Builder
    {
        return $query->where('user_id', $userId);
    }

    public function typeLabel(): string
    {
        return self::TYPE_LABELS[$this->type] ?? ucfirst(str_replace(['.', '_'], ' ', $this->type));
    }

    public function statusLabel(): string
    {
        return self::STATUS_LABELS[$this->status] ?? ucfirst($this->status);
    }
}
