<?php

namespace App\Services\Logistics;

use App\Models\LogisticsReturn;
use App\Models\Order;
use App\Models\ReturnTrackingEvent;

/**
 * Sinkronisasi data retur / reverse logistics.
 *
 * Saat ini sumber data yang tersedia tanpa scope API tambahan hanyalah status
 * pesanan (mis. Shopee `TO_RETURN`). Integrasi Return API resmi Shopee/TikTok
 * dapat ditambahkan di syncFromMarketplaceApi() setelah permission tersedia.
 *
 * Penting: status pesanan "return/refund" belum tentu berarti barang fisik
 * dikirim balik. Karena itu `is_physical` dibiarkan null (belum diketahui)
 * sampai ada data retur resmi dari marketplace.
 */
class ReturnTrackingService
{
    public function __construct(private readonly ShipmentNormalizationService $normalization) {}

    /**
     * @return array{checked: int, updated: int}
     */
    public function syncFromOrders(int $userId, ?int $shopId = null): array
    {
        $checked = 0;
        $updated = 0;

        $orders = Order::query()
            ->ownedBy($userId)
            ->whereIn('orders.status', ['TO_RETURN'])
            ->when($shopId !== null, fn ($q) => $q->where('orders.shop_id', $shopId))
            ->with(['shop.marketplace'])
            ->cursor();

        foreach ($orders as $order) {
            $checked++;
            $norm = $this->normalization->normalizeReturn($order->status, $order->status);

            $return = LogisticsReturn::query()->firstOrNew([
                'order_id' => $order->id,
                'source' => 'order_status',
            ]);

            $return->fill([
                'user_id' => $order->user_id,
                'shop_id' => $order->shop_id,
                'marketplace_id' => $order->marketplace_id,
                'external_order_id' => $order->external_order_id,
                'tracking_number' => $return->tracking_number ?? $order->tracking_number,
                'carrier' => $return->carrier ?? $order->shipping_carrier,
                'status_raw' => $order->status,
                'status_normalized' => $norm['status'],
                'status_label' => $norm['label'],
                'is_physical' => $return->is_physical,
                'is_returned' => $return->is_returned ?? false,
                'last_event_at' => $order->order_updated_at ?? $order->order_created_at,
                'metadata' => array_merge($return->metadata ?? [], [
                    'order_status' => $order->status,
                    'note' => 'Sumber: status pesanan (Return API marketplace belum terhubung).',
                ]),
            ]);

            if ($return->isDirty() || ! $return->exists) {
                $return->save();
                $updated++;
            }
        }

        return ['checked' => $checked, 'updated' => $updated];
    }

    /**
     * Kerangka integrasi Return API resmi. Belum dipanggil karena scope API
     * retur Shopee/TikTok belum tersedia di aplikasi ini.
     *
     * @param  array<string, mixed>  $payload
     */
    public function recordEvent(LogisticsReturn $return, array $payload): ?ReturnTrackingEvent
    {
        $rawStatus = isset($payload['status']) && is_scalar($payload['status']) ? (string) $payload['status'] : null;
        $description = isset($payload['description']) && is_scalar($payload['description']) ? trim((string) $payload['description']) : null;
        $eventTime = $payload['event_time'] ?? null;
        $eventTimeString = $eventTime instanceof \DateTimeInterface ? $eventTime->format('Y-m-d H:i:s') : (string) $eventTime;
        $hash = sha1(implode('|', [(string) $rawStatus, $eventTimeString, (string) $description]));

        if ($return->events()->where('event_hash', $hash)->exists()) {
            return null;
        }

        $norm = $this->normalization->normalizeReturn($rawStatus, $return->status_raw);

        return $return->events()->create([
            'status_raw' => $rawStatus,
            'status_normalized' => $norm['status'],
            'description' => $description,
            'location_name' => isset($payload['location_name']) && is_scalar($payload['location_name']) ? (string) $payload['location_name'] : null,
            'latitude' => isset($payload['latitude']) && is_numeric($payload['latitude']) ? (float) $payload['latitude'] : null,
            'longitude' => isset($payload['longitude']) && is_numeric($payload['longitude']) ? (float) $payload['longitude'] : null,
            'location_source' => isset($payload['location_source']) && is_scalar($payload['location_source']) ? (string) $payload['location_source'] : null,
            'event_time' => $eventTime instanceof \DateTimeInterface ? $eventTime : ($eventTime ?: null),
            'event_hash' => $hash,
            'raw' => $payload,
        ]);
    }
}
