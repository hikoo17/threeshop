<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

class OAuthToken extends Model
{
    use HasFactory;

    /**
     * Nama tabel eksplisit: konvensi jamak Eloquent untuk "OAuthToken" adalah
     * "o_auth_tokens", sedangkan migrasi memakai "oauth_tokens".
     */
    protected $table = 'oauth_tokens';

    public const STATUS_VALID = 'valid';

    public const STATUS_EXPIRING_SOON = 'expiring_soon';

    public const STATUS_EXPIRED = 'expired';

    public const STATUS_MISSING = 'missing';

    /** @var array<string, string> */
    public const STATUS_LABELS = [
        self::STATUS_VALID => 'Token aktif',
        self::STATUS_EXPIRING_SOON => 'Token segera kedaluwarsa',
        self::STATUS_EXPIRED => 'Token kedaluwarsa',
        self::STATUS_MISSING => 'Token tidak ada',
    ];

    protected $fillable = [
        'marketplace_connection_id',
        'access_token',
        'refresh_token',
        'token_type',
        'scopes',
        'access_token_expires_at',
        'refresh_token_expires_at',
        'last_refreshed_at',
    ];

    /**
     * Token tidak boleh ikut terserialisasi tanpa sengaja.
     *
     * @var list<string>
     */
    protected $hidden = [
        'access_token',
        'refresh_token',
    ];

    protected function casts(): array
    {
        return [
            'access_token' => 'encrypted',
            'refresh_token' => 'encrypted',
            'scopes' => 'array',
            'access_token_expires_at' => 'datetime',
            'refresh_token_expires_at' => 'datetime',
            'last_refreshed_at' => 'datetime',
        ];
    }

    public function connection(): BelongsTo
    {
        return $this->belongsTo(MarketplaceConnection::class, 'marketplace_connection_id');
    }

    /**
     * @param  int  $expiringSoonLeadMinutes  Ambang "segera kedaluwarsa" sesuai lead time refresh marketplace
     *                                        (Shopee 30 menit, TikTok Shop 24 jam). Default 24 jam.
     */
    public static function statusFor(?self $token, int $expiringSoonLeadMinutes = 1440): string
    {
        if (! $token || blank($token->access_token)) {
            return self::STATUS_MISSING;
        }

        if (! $token->access_token_expires_at || $token->access_token_expires_at->isPast()) {
            return self::STATUS_EXPIRED;
        }

        if ($token->access_token_expires_at->lte(now()->addMinutes(max(1, $expiringSoonLeadMinutes)))) {
            return self::STATUS_EXPIRING_SOON;
        }

        return self::STATUS_VALID;
    }

    public static function labelFor(string $status): string
    {
        return self::STATUS_LABELS[$status] ?? ucfirst($status);
    }

    public function isExpired(): bool
    {
        return ! $this->access_token_expires_at || $this->access_token_expires_at->isPast();
    }

    public function needsRefresh(int $leadMinutes): bool
    {
        return $this->isExpired()
            || $this->access_token_expires_at->lte(now()->addMinutes($leadMinutes));
    }

    public function refreshTokenExpired(): bool
    {
        return $this->refresh_token_expires_at !== null && $this->refresh_token_expires_at->isPast();
    }

    public function accessTokenExpiresAt(): ?Carbon
    {
        return $this->access_token_expires_at;
    }
}
