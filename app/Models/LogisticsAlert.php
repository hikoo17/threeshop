<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LogisticsAlert extends Model
{
    public const PRIORITY_CRITICAL = 'CRITICAL';

    public const PRIORITY_HIGH = 'HIGH';

    public const PRIORITY_MEDIUM = 'MEDIUM';

    public const PRIORITY_LOW = 'LOW';

    public const STATUS_OPEN = 'open';

    public const STATUS_ACKNOWLEDGED = 'acknowledged';

    public const STATUS_RESOLVED = 'resolved';

    /** @var array<string, string> */
    public const PRIORITY_LABELS = [
        self::PRIORITY_CRITICAL => 'Kritis',
        self::PRIORITY_HIGH => 'Tinggi',
        self::PRIORITY_MEDIUM => 'Sedang',
        self::PRIORITY_LOW => 'Rendah',
    ];

    protected $fillable = [
        'user_id',
        'order_id',
        'shipment_id',
        'logistics_return_id',
        'tracking_number',
        'type',
        'rule',
        'priority',
        'status',
        'title',
        'description',
        'reason',
        'detected_at',
        'acknowledged_at',
        'resolved_at',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'detected_at' => 'datetime',
            'acknowledged_at' => 'datetime',
            'resolved_at' => 'datetime',
            'metadata' => 'array',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function shipment(): BelongsTo
    {
        return $this->belongsTo(Shipment::class);
    }

    public function logisticsReturn(): BelongsTo
    {
        return $this->belongsTo(LogisticsReturn::class, 'logistics_return_id');
    }

    public function scopeOwnedBy(Builder $query, int $userId): Builder
    {
        return $query->where('logistics_alerts.user_id', $userId);
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->where('logistics_alerts.status', '!=', self::STATUS_RESOLVED);
    }
}
