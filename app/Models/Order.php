<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Order extends Model
{
    protected $fillable = [
        'user_id',
        'marketplace_id',
        'shop_id',
        'external_order_id',
        'status',
        'status_group',
        'buyer_username',
        'currency',
        'total_amount',
        'shipping_fee',
        'actual_shipping_fee',
        'actual_shipping_fee_confirmed',
        'payment_method',
        'shipping_carrier',
        'tracking_number',
        'package_number',
        'fulfillment_status',
        'logistics_status',
        'items_count',
        'items_quantity',
        'recipient',
        'metadata',
        'order_created_at',
        'order_updated_at',
        'pay_time',
        'ship_by_date',
        'pickup_done_time',
        'synced_at',
    ];

    protected function casts(): array
    {
        return [
            'total_amount' => 'decimal:2',
            'shipping_fee' => 'decimal:2',
            'actual_shipping_fee' => 'decimal:2',
            'actual_shipping_fee_confirmed' => 'boolean',
            'items_count' => 'integer',
            'items_quantity' => 'integer',
            'recipient' => 'array',
            'metadata' => 'array',
            'order_created_at' => 'datetime',
            'order_updated_at' => 'datetime',
            'pay_time' => 'datetime',
            'ship_by_date' => 'datetime',
            'pickup_done_time' => 'datetime',
            'synced_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }

    public function marketplace(): BelongsTo
    {
        return $this->belongsTo(Marketplace::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function trackingEvents(): HasMany
    {
        return $this->hasMany(OrderTrackingEvent::class);
    }

    public function scopeOwnedBy(Builder $query, int $userId): Builder
    {
        return $query->where('orders.user_id', $userId);
    }

    public function scopeSalesCounted(Builder $query): Builder
    {
        return $query->whereIn('orders.status_group', \App\Support\OrderStatus::SALES_GROUPS);
    }

    public function statusLabel(): string
    {
        return \App\Support\OrderStatus::label($this->status);
    }

    public function statusTone(): string
    {
        return \App\Support\OrderStatus::tone($this->status);
    }

    public function itemSummary(): string
    {
        $first = $this->relationLoaded('items') ? $this->items->first() : $this->items()->first();

        if (! $first) {
            return '—';
        }

        $extra = max(0, $this->items_count - 1);

        return $first->item_name.($extra > 0 ? ' +'.$extra.' lainnya' : '');
    }

    public function hasShippingInfo(): bool
    {
        return filled($this->tracking_number) || filled($this->logistics_status) || filled($this->shipping_carrier);
    }
}
