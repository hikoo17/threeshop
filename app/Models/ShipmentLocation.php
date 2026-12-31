<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ShipmentLocation extends Model
{
    protected $fillable = [
        'shipment_id',
        'shipment_tracking_event_id',
        'name',
        'query',
        'latitude',
        'longitude',
        'source',
        'display_name',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'latitude' => 'float',
            'longitude' => 'float',
            'metadata' => 'array',
        ];
    }

    public function shipment(): BelongsTo
    {
        return $this->belongsTo(Shipment::class);
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(ShipmentTrackingEvent::class, 'shipment_tracking_event_id');
    }
}
