<?php

namespace App\Services\TikTok;

use App\Models\Order;
use App\Models\OrderTrackingEvent;
use App\Models\Shop;
use App\Services\Marketplace\MarketplaceApiException;
use App\Support\OrderStatus;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Sinkronisasi informasi pengiriman TikTok Shop dari Fulfillment API.
 *
 * Endpoint resmi (Shop API 202309):
 * - POST /fulfillment/202309/packages/search
 *   Respons: data.packages[] { id, orders[{id}], tracking_number,
 *   shipping_provider_name, package_status, update_time, ... }
 */
class TikTokLogisticsService
{
    public const PATH_PACKAGE_SEARCH = '/fulfillment/202309/packages/search';

    public const MAX_PAGES = 5;

    public const PAGE_SIZE = 50;

    public function __construct(private readonly TikTokApiClient $client) {}

    /**
     * @return array{checked:int, updated:int, failed:int, no_tracking:int, events:int}
     */
    public function syncTracking(Shop $shop, int $limit = 30): array
    {
        $limit = max(1, min(100, $limit));

        $orders = Order::query()
            ->where('shop_id', $shop->id)
            ->whereIn('status', OrderStatus::SHIPPING_STATUSES)
            ->where(function ($query) {
                $query->whereNull('metadata->simulated')->orWhere('metadata->simulated', '!=', 1);
            })
            ->orderByDesc('order_updated_at')
            ->limit($limit)
            ->get();

        if ($orders->isEmpty()) {
            return ['checked' => 0, 'updated' => 0, 'failed' => 0, 'no_tracking' => 0, 'events' => 0];
        }

        $packages = $this->fetchPackages($shop);
        $byOrderId = [];

        foreach ($packages as $package) {
            $packageId = $this->stringOrNull($package['id'] ?? $package['package_id'] ?? null);

            if ($packageId === null) {
                continue;
            }

            foreach ((array) ($package['orders'] ?? []) as $linked) {
                $orderId = is_array($linked)
                    ? $this->stringOrNull($linked['id'] ?? $linked['order_id'] ?? null)
                    : $this->stringOrNull($linked);

                if ($orderId !== null) {
                    $byOrderId[$orderId] = $package + ['id' => $packageId];
                }
            }
        }

        $checked = 0;
        $updated = 0;
        $failed = 0;
        $noTracking = 0;
        $eventCount = 0;

        foreach ($orders as $order) {
            $checked++;
            $package = $byOrderId[(string) $order->external_order_id] ?? null;

            try {
                if (! is_array($package)) {
                    $noTracking++;
                    continue;
                }

                $trackingNumber = $this->stringOrNull($package['tracking_number'] ?? null);
                $status = strtoupper((string) ($this->stringOrNull($package['package_status'] ?? $package['status'] ?? null) ?? ''));
                $carrier = $this->stringOrNull($package['shipping_provider_name'] ?? null);
                $packageId = $this->stringOrNull($package['id'] ?? null);
                $eventTime = $this->timestamp($package['update_time'] ?? $package['create_time'] ?? null);

                $updates = array_filter([
                    'tracking_number' => $trackingNumber,
                    'package_number' => $packageId,
                    'shipping_carrier' => $carrier,
                    'logistics_status' => $status !== '' ? $status : null,
                ], fn ($value) => $value !== null);

                if ($trackingNumber === null) {
                    $noTracking++;
                }

                if ($updates === []) {
                    continue;
                }

                if ($status !== '' && in_array($status, ['COMPLETED', 'DELIVERED'], true)) {
                    $updates['pickup_done_time'] = $order->pickup_done_time ?? now();
                }

                DB::transaction(function () use ($order, $updates, $status, $packageId, $eventTime, &$eventCount) {
                    $order->forceFill($updates)->save();

                    if ($status !== '') {
                        OrderTrackingEvent::query()->where('order_id', $order->id)->delete();

                        OrderTrackingEvent::query()->create([
                            'order_id' => $order->id,
                            'shop_id' => $order->shop_id,
                            'logistics_status' => $status,
                            'description' => 'Status paket TikTok Shop: '.$status,
                            'event_time' => $eventTime ?? now(),
                            'raw' => array_filter([
                                'package_id' => $packageId,
                                'package_status' => $status,
                            ], fn ($value) => $value !== null),
                        ]);

                        $eventCount++;
                    }
                });

                $updated++;
            } catch (MarketplaceApiException $e) {
                if ($e->requiresReauth) {
                    throw $e;
                }

                $failed++;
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
     * @return list<array<string, mixed>>
     */
    private function fetchPackages(Shop $shop): array
    {
        $packages = [];
        $pageToken = null;
        $pages = 0;

        do {
            $pages++;
            $query = [
                'page_size' => self::PAGE_SIZE,
                'sort_field' => 'update_time',
                'sort_order' => 'DESC',
            ];

            if (is_string($pageToken) && $pageToken !== '') {
                $query['page_token'] = $pageToken;
            }

            $data = $this->client->post($shop, self::PATH_PACKAGE_SEARCH, $query, []);

            foreach ((array) ($data['packages'] ?? []) as $package) {
                if (is_array($package)) {
                    $packages[] = $package;
                }
            }

            $pageToken = is_string($data['next_page_token'] ?? null) ? trim($data['next_page_token']) : null;
        } while ($pageToken !== null && $pageToken !== '' && $pages < self::MAX_PAGES);

        return $packages;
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
