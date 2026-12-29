<?php

namespace App\Services\Shopee;

use App\Models\Order;
use App\Models\OrderTrackingEvent;
use App\Models\Shop;
use App\Services\Marketplace\MarketplaceApiException;
use App\Support\OrderStatus;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Sinkronisasi informasi pengiriman dari Shopee Logistics API.
 *
 * Endpoint resmi (Shop API):
 * - GET /api/v2/logistics/get_tracking_number?order_sn=...
 *   Respons: response.tracking_number, response.package_number (bila ada).
 * - GET /api/v2/logistics/get_tracking_info?order_sn=...[&package_number=...]
 *   Respons: response.tracking_info.logistics_status,
 *            response.tracking_info.tracking_info[] {update_time, description, logistics_status}.
 *
 * Status tracking dinormalisasi HANYA dari nilai logistics_status yang
 * dikembalikan API. Nilai yang tidak dikenal tidak dipaksa menjadi status lain.
 */
class ShopeeLogisticsService
{
    public const PATH_TRACKING_NUMBER = '/api/v2/logistics/get_tracking_number';

    public const PATH_TRACKING_INFO = '/api/v2/logistics/get_tracking_info';

    /**
     * Pemetaan logistics_status Shopee -> status tampilan.
     *
     * @var array<string, array{normalized: string, label: string, tone: string}>
     */
    public const STATUS_MAP = [
        'LOGISTICS_NOT_INITIALIZED' => ['normalized' => 'awaiting_shipment', 'label' => 'Awaiting Shipment', 'tone' => 'neutral'],
        'LOGISTICS_PENDING_ARRANGE' => ['normalized' => 'awaiting_shipment', 'label' => 'Awaiting Shipment', 'tone' => 'neutral'],
        'LOGISTICS_REQUEST_CREATED' => ['normalized' => 'awaiting_shipment', 'label' => 'Awaiting Shipment', 'tone' => 'neutral'],
        'LOGISTICS_PICKUP_ARRANGE' => ['normalized' => 'awaiting_shipment', 'label' => 'Awaiting Shipment', 'tone' => 'neutral'],
        'LOGISTICS_PICKUP_DONE' => ['normalized' => 'shipped', 'label' => 'Shipped', 'tone' => 'info'],
        'LOGISTICS_COLLECTED' => ['normalized' => 'shipped', 'label' => 'Shipped', 'tone' => 'info'],
        'LOGISTICS_IN_TRANSIT' => ['normalized' => 'in_transit', 'label' => 'In Transit', 'tone' => 'info'],
        'LOGISTICS_DELIVERY_DONE' => ['normalized' => 'delivered', 'label' => 'Delivered', 'tone' => 'success'],
        'LOGISTICS_DELIVERY_FAILED' => ['normalized' => 'delivery_failed', 'label' => 'Delivery Failed', 'tone' => 'danger'],
        'LOGISTICS_PICKUP_FAILED' => ['normalized' => 'delivery_failed', 'label' => 'Delivery Failed (pickup gagal)', 'tone' => 'danger'],
        'LOGISTICS_RETURN_INITIATED' => ['normalized' => 'returned', 'label' => 'Returned', 'tone' => 'warning'],
        'LOGISTICS_RETURNING' => ['normalized' => 'returned', 'label' => 'Returned', 'tone' => 'warning'],
        'LOGISTICS_RETURNED' => ['normalized' => 'returned', 'label' => 'Returned', 'tone' => 'warning'],

        // Status paket TikTok Shop Open API (fulfillment/202309)
        'TO_FULFILL' => ['normalized' => 'awaiting_shipment', 'label' => 'Awaiting Shipment', 'tone' => 'neutral'],
        'PROCESSING' => ['normalized' => 'awaiting_shipment', 'label' => 'Awaiting Shipment', 'tone' => 'neutral'],
        'FULFILLING' => ['normalized' => 'in_transit', 'label' => 'In Transit', 'tone' => 'info'],
        'DELIVERED' => ['normalized' => 'delivered', 'label' => 'Delivered', 'tone' => 'success'],
        'COMPLETED' => ['normalized' => 'delivered', 'label' => 'Delivered', 'tone' => 'success'],
        'CANCELLED' => ['normalized' => 'returned', 'label' => 'Returned', 'tone' => 'warning'],
    ];

    /**
     * Filter status pengiriman pada halaman Tracking.
     *
     * @var array<string, string>
     */
    public const FILTERS = [
        'awaiting_shipment' => 'Awaiting Shipment',
        'shipped' => 'Shipped',
        'in_transit' => 'In Transit',
        'delivered' => 'Delivered',
        'delivery_failed' => 'Delivery Failed',
        'returned' => 'Returned',
        'unknown' => 'Status belum tersedia',
    ];

    public function __construct(private readonly ShopeeApiClient $client) {}

    /**
     * @return array{checked:int, updated:int, failed:int, no_tracking:int, events:int}
     */
    public function syncTracking(Shop $shop, int $limit = 30): array
    {
        $limit = max(1, min(100, $limit));

        $orders = Order::query()
            ->where('shop_id', $shop->id)
            ->whereIn('status', OrderStatus::SHIPPING_STATUSES)
            // Pesanan simulasi lokal tidak ada di Shopee; lewati agar tidak memanggil API dengan Order SN palsu.
            ->where(function ($query) {
                $query->whereNull('metadata->simulated')->orWhere('metadata->simulated', '!=', 1);
            })
            ->where(function ($query) {
                $query->whereIn('status', ['SHIPPED', 'TO_CONFIRM_RECEIVE'])
                    ->orWhereDoesntHave('trackingEvents');
            })
            ->orderByRaw("CASE WHEN status IN ('SHIPPED','TO_CONFIRM_RECEIVE') THEN 0 ELSE 1 END")
            ->orderByDesc('order_updated_at')
            ->limit($limit)
            ->get();

        $checked = 0;
        $updated = 0;
        $failed = 0;
        $noTracking = 0;
        $eventCount = 0;

        foreach ($orders as $order) {
            $checked++;

            try {
                $numberResponse = $this->client->get($shop, self::PATH_TRACKING_NUMBER, [
                    'order_sn' => $order->external_order_id,
                ]);

                $payload = is_array($numberResponse['response'] ?? null) ? $numberResponse['response'] : [];
                $trackingNumber = $this->stringOrNull($payload['tracking_number'] ?? null);
                $packageNumber = $this->stringOrNull($payload['package_number'] ?? null) ?? $order->package_number;

                $updates = [];

                if ($trackingNumber !== null) {
                    $updates['tracking_number'] = $trackingNumber;
                }

                if ($packageNumber !== null) {
                    $updates['package_number'] = $packageNumber;
                }

                if ($trackingNumber === null) {
                    // API belum mengembalikan nomor resi (mis. kurir belum assign).
                    $noTracking++;
                }

                $logisticsStatus = null;
                $events = [];

                if ($trackingNumber !== null) {
                    $infoResponse = $this->client->get($shop, self::PATH_TRACKING_INFO, array_filter([
                        'order_sn' => $order->external_order_id,
                        'package_number' => $packageNumber,
                    ]));

                    $info = is_array($infoResponse['response']['tracking_info'] ?? null)
                        ? $infoResponse['response']['tracking_info']
                        : [];

                    $logisticsStatus = $this->stringOrNull($info['logistics_status'] ?? null);

                    if ($logisticsStatus !== null) {
                        $updates['logistics_status'] = $logisticsStatus;
                    }

                    foreach ((array) ($info['tracking_info'] ?? []) as $event) {
                        if (! is_array($event)) {
                            continue;
                        }

                        $events[] = [
                            'logistics_status' => $this->stringOrNull($event['logistics_status'] ?? null),
                            'description' => $this->stringOrNull($event['description'] ?? $event['tracking_detail'] ?? null),
                            'event_time' => $this->timestamp($event['update_time'] ?? null),
                            'raw' => array_filter([
                                'logistics_status' => $event['logistics_status'] ?? null,
                                'description' => $event['description'] ?? null,
                                'tracking_detail' => $event['tracking_detail'] ?? null,
                                'update_time' => $event['update_time'] ?? null,
                            ], fn ($value) => $value !== null),
                        ];
                    }
                }

                if ($updates !== []) {
                    if ($logisticsStatus !== null && $this->normalize($logisticsStatus)['normalized'] === 'delivered') {
                        $updates['pickup_done_time'] = $order->pickup_done_time ?? now();
                    }

                    DB::transaction(function () use ($order, $updates, $events, &$eventCount) {
                        $order->forceFill($updates)->save();

                        if ($events !== []) {
                            OrderTrackingEvent::query()->where('order_id', $order->id)->delete();
                            $now = now();
                            $rows = array_map(fn ($event) => [
                                'order_id' => $order->id,
                                'shop_id' => $order->shop_id,
                                'logistics_status' => $event['logistics_status'],
                                'description' => $event['description'],
                                'event_time' => $event['event_time'],
                                'raw' => $event['raw'] !== [] ? json_encode($event['raw'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
                                'created_at' => $now,
                                'updated_at' => $now,
                            ], $events);

                            foreach (array_chunk($rows, 100) as $chunk) {
                                OrderTrackingEvent::query()->insert($chunk);
                            }

                            $eventCount += count($rows);
                        }
                    });

                    $updated++;
                }
            } catch (MarketplaceApiException $e) {
                if ($e->requiresReauth) {
                    throw $e;
                }

                $failed++;
                $metadata = $order->metadata ?? [];
                $metadata['tracking_error'] = ['code' => $e->errorCode, 'message' => mb_substr($e->getMessage(), 0, 240)];
                $order->forceFill(['metadata' => $metadata])->save();
            }
        }

        return [
            'checked' => $checked,
            'updated' => $updated,
            'failed' => $failed,
            'no_tracking' => $noTracking,
            'events' => $eventCount,
        ];
    }

    /**
     * Daftar nilai logistics_status mentah untuk satu status tampilan.
     *
     * @return list<string>
     */
    public static function rawCodesFor(string $normalized): array
    {
        return array_keys(array_filter(self::STATUS_MAP, fn ($entry) => $entry['normalized'] === $normalized));
    }

    /**
     * @return array{normalized: string, label: string, tone: string, raw: ?string}
     */
    public static function normalize(?string $rawStatus): array
    {
        $raw = $rawStatus !== null ? strtoupper(trim($rawStatus)) : '';

        if ($raw === '') {
            return ['normalized' => 'unknown', 'label' => 'Status belum tersedia', 'tone' => 'neutral', 'raw' => null];
        }

        if (isset(self::STATUS_MAP[$raw])) {
            return self::STATUS_MAP[$raw] + ['raw' => $raw];
        }

        return [
            'normalized' => 'unknown',
            'label' => $raw,
            'tone' => 'neutral',
            'raw' => $raw,
        ];
    }

    private function timestamp(mixed $value): ?CarbonImmutable
    {
        if (! is_numeric($value) || (int) $value <= 0) {
            return null;
        }

        return CarbonImmutable::createFromTimestamp((int) $value, (string) config('app.timezone', 'Asia/Jakarta'));
    }

    private function stringOrNull(mixed $value): ?string
    {
        if ($value === null || $value === '' || is_array($value) || is_object($value)) {
            return null;
        }

        $text = trim((string) $value);

        return $text !== '' ? $text : null;
    }
}
