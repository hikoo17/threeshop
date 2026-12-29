<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserSetting extends Model
{
    public const KEY_LOW_STOCK_THRESHOLD = 'low_stock_threshold';

    public const DEFAULT_LOW_STOCK_THRESHOLD = 5;

    protected $fillable = [
        'user_id',
        'key',
        'value',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function get(int $userId, string $key, ?string $default = null): ?string
    {
        $value = static::query()->where('user_id', $userId)->where('key', $key)->value('value');

        return $value ?? $default;
    }

    public static function put(int $userId, string $key, string $value): void
    {
        static::query()->updateOrCreate(
            ['user_id' => $userId, 'key' => $key],
            ['value' => $value],
        );
    }

    public static function lowStockThreshold(int $userId): int
    {
        $value = static::get($userId, self::KEY_LOW_STOCK_THRESHOLD);

        if ($value === null || ! ctype_digit((string) $value)) {
            return self::DEFAULT_LOW_STOCK_THRESHOLD;
        }

        return max(1, min(100000, (int) $value));
    }
}
