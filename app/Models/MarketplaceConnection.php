<?php

namespace App\Models;

use App\Services\Marketplace\MarketplaceManager;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

class MarketplaceConnection extends Model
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
        'name',
        'external_account_id',
        'account_type',
        'status',
        'is_mock',
        'last_synced_at',
        'last_error',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'is_mock' => 'boolean',
            'last_synced_at' => 'datetime',
            'metadata' => 'array',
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

    public function token(): HasOne
    {
        return $this->hasOne(OAuthToken::class);
    }

    public function shops(): HasMany
    {
        return $this->hasMany(Shop::class);
    }

    public function activeShops(): HasMany
    {
        return $this->shops()->where('status', '!=', Shop::STATUS_DISCONNECTED);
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

    public function isConnected(): bool
    {
        return $this->status === self::STATUS_CONNECTED;
    }

    public function requiresReauthorization(): bool
    {
        return $this->status === self::STATUS_NEEDS_REAUTH;
    }

    public function tokenStatus(): string
    {
        $token = $this->relationLoaded('token') ? $this->token : $this->token()->first();

        // Ambang "segera kedaluwarsa" mengikuti lead time refresh masing-masing
        // marketplace agar token Shopee (4 jam) tidak selalu tampak hampir habis.
        $code = $this->marketplace?->code ?? $this->marketplace()->value('code');
        $manager = app(MarketplaceManager::class);
        $leadMinutes = $code && $manager->supports($code)
            ? $manager->driver($code, (bool) $this->is_mock)->refreshLeadMinutes()
            : 1440;

        return OAuthToken::statusFor($token, $leadMinutes);
    }

    public function tokenExpiresAt(): ?Carbon
    {
        $token = $this->relationLoaded('token') ? $this->token : $this->token()->first();

        return $token?->access_token_expires_at;
    }

    public function accountTypeLabel(): string
    {
        return match ($this->account_type) {
            'main_account' => 'Akun Utama',
            'shop' => 'Akun Toko',
            'seller' => 'Seller',
            'mock_account' => 'Simulasi Akun',
            'mock_seller' => 'Simulasi Seller',
            default => ucfirst(str_replace('_', ' ', $this->account_type)),
        };
    }
}
