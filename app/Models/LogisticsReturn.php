<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LogisticsReturn extends Model
{
    protected $table = 'returns';

    protected $fillable = [
        'user_id',
        'order_id',
        'shop_id',
        'marketplace_id',
        'return_id',
        'external_order_id',
        'tracking_number',
        'carrier',
        'status_raw',
        'status_normalized',
        'status_label',
        'is_physical',
        'source',
        'is_returned',
        'last_location_name',
        'last_event_at',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'is_physical' => 'boolean',
            'is_returned' => 'boolean',
            'last_event_at' => 'datetime',
            'metadata' => 'array',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }

    public function marketplace(): BelongsTo
    {
        return $this->belongsTo(Marketplace::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(ReturnTrackingEvent::class, 'logistics_return_id')->orderBy('event_time')->orderBy('id');
    }

    public function alerts(): HasMany
    {
        return $this->hasMany(LogisticsAlert::class, 'logistics_return_id');
    }

    public function scopeOwnedBy(Builder $query, int $userId): Builder
    {
        return $query->where('returns.user_id', $userId);
    }
}
