<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReturnTrackingEvent extends Model
{
    protected $fillable = [
        'logistics_return_id',
        'status_raw',
        'status_normalized',
        'description',
        'location_name',
        'latitude',
        'longitude',
        'location_source',
        'event_time',
        'event_hash',
        'raw',
    ];

    protected function casts(): array
    {
        return [
            'latitude' => 'float',
            'longitude' => 'float',
            'event_time' => 'datetime',
            'raw' => 'array',
        ];
    }

    public function logisticsReturn(): BelongsTo
    {
        return $this->belongsTo(LogisticsReturn::class, 'logistics_return_id');
    }
}
