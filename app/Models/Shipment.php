<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Shipment extends Model
{
    protected $fillable = [
        'user_id',
        'order_id',
        'shop_id',
        'marketplace_id',
        'external_order_id',
        'tracking_number',
        'carrier',
        'status_raw',
        'status_normalized',
        'status_label',
        'marker_color',
        'last_location_name',
        'last_location_id',
        'last_event_at',
        'delivered_at',
        'ship_by_date',
        'is_return',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'last_event_at' => 'datetime',
            'delivered_at' => 'datetime',
            'ship_by_date' => 'datetime',
            'is_return' => 'boolean',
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
        return $this->hasMany(ShipmentTrackingEvent::class)->orderBy('event_time')->orderBy('id');
    }

    public function locations(): HasMany
    {
        return $this->hasMany(ShipmentLocation::class);
    }

    public function lastLocation(): BelongsTo
    {
        return $this->belongsTo(ShipmentLocation::class, 'last_location_id');
    }

    public function alerts(): HasMany
    {
        return $this->hasMany(LogisticsAlert::class);
    }

    public function scopeOwnedBy(Builder $query, int $userId): Builder
    {
        return $query->where('shipments.user_id', $userId);
    }
}
