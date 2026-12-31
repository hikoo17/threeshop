<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ShipmentTrackingEvent extends Model
{
    protected $fillable = [
        'shipment_id',
        'order_id',
        'shop_id',
        'status_raw',
        'status_normalized',
        'description',
        'location_name',
        'event_time',
        'event_hash',
        'raw',
    ];

    protected function casts(): array
    {
        return [
            'event_time' => 'datetime',
            'raw' => 'array',
        ];
    }

    public function shipment(): BelongsTo
    {
        return $this->belongsTo(Shipment::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
