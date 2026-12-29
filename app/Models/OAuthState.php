<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OAuthState extends Model
{
    use HasFactory;

    /**
     * Nama tabel eksplisit: konvensi jamak Eloquent untuk "OAuthState" adalah
     * "o_auth_states", sedangkan migrasi memakai "oauth_states".
     */
    protected $table = 'oauth_states';

    protected $fillable = [
        'user_id',
        'marketplace_id',
        'state_hash',
        'payload',
        'expires_at',
        'consumed_at',
    ];

    protected $hidden = [
        'state_hash',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'expires_at' => 'datetime',
            'consumed_at' => 'datetime',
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

    public function isPending(): bool
    {
        return $this->consumed_at === null && $this->expires_at->isFuture();
    }

    public function isMock(): bool
    {
        return ($this->payload['mode'] ?? 'live') === 'mock';
    }
}
