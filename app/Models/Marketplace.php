<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Marketplace extends Model
{
    use HasFactory;

    public const CODE_SHOPEE = 'shopee';

    public const CODE_TIKTOK = 'tiktok';

    public const CODE_LAZADA = 'lazada';

    /** @var array<string, string> */
    public const CODE_LABELS = [
        self::CODE_SHOPEE => 'Shopee',
        self::CODE_TIKTOK => 'TikTok Shop',
        self::CODE_LAZADA => 'Lazada',
    ];

    protected $fillable = [
        'code',
        'name',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function connections(): HasMany
    {
        return $this->hasMany(MarketplaceConnection::class);
    }

    public function shops(): HasMany
    {
        return $this->hasMany(Shop::class);
    }

    public function label(): string
    {
        return self::CODE_LABELS[$this->code] ?? $this->name;
    }
}
