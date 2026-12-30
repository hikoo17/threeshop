<?php

namespace App\Services\TikTok;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Shop;
use App\Services\Marketplace\MarketplaceApiException;
use App\Support\OrderStatus;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Sinkronisasi pesanan TikTok Shop ke snapshot lokal.
 *
 * Endpoint resmi (Shop API 202309):
 * - POST /order/202309/orders/search  (daftar ID order per rentang create_time/update_time)
 * - GET  /order/202309/orders?ids=..  (detail maks. 50 order per panggilan)
 */
class TikTokOrderService
{
    public const PATH_ORDER_SEARCH = '/order/202309/orders/search';

    public const PATH_ORDER_DETAIL = '/order/202309/orders';

    public const LIST_PAGE_SIZE = 100;

    public const DETAIL_BATCH = 50;

    public const WINDOW_DAYS = 30;

    public const MAX_PAGES_PER_WINDOW = 50;

    public const MAX_ORDERS_PER_SYNC = 5000;

    public function __construct(private readonly TikTokApiClient $client) {}

    /**
     * @return array{fetched:int, saved:int, windows:int, truncated:bool}
     */
    public function syncOrders(Shop $shop, int $initialDays = 30): array
    {
        $now = CarbonImmutable::now((string) config('app.timezone', 'Asia/Jakarta'));
        $windows = [];
        $lastSynced = $shop->orders_synced_at;

        if (! $lastSynced) {
            $from = $now->subDays(max(1, $initialDays));
            $windows[] = ['field' => 'create_time_ge', 'from' => $from->getTimestamp(), 'to' => $now->getTimestamp()];
        } else {
            $since = CarbonImmutable::instance($lastSynced)->subDay();
            $floor = $now->subDays(max(1, $initialDays));

            if ($since->lt($floor)) {
                $since = $floor;
            }

            if ($since->gte($now)) {
                $since = $now->subMinutes(5);
            }

            $windows = array_merge(
                $this->windows($since, $now, 'update_time'),
                $this->windows($since, $now, 'create_time'),
            );
        }

        $orderIds = [];
        $truncated = false;

        foreach ($windows as $window) {
            $this->collectOrderIds($shop, $window['field'], $window['from'], $window['to'], $orderIds, $truncated);

            if (count($orderIds) >= self::MAX_ORDERS_PER_SYNC) {
                $truncated = true;
                break;
            }
        }

        $saved = 0;

        foreach (array_chunk(array_keys($orderIds), self::DETAIL_BATCH) as $chunk) {
            $response = $this->client->get($shop, self::PATH_ORDER_DETAIL, [
                'ids' => implode(',', $chunk),
            ]);

            $orders = is_array($response['orders'] ?? null) ? $response['orders'] : [];

            if ($orders === []) {
                continue;
            }

            DB::transaction(function () use ($shop, $orders, &$saved) {
                foreach ($orders as $data) {
                    if (! is_array($data) || empty($data['id'])) {
                        continue;
                    }

                    $this->upsertOrder($shop, $data);
                    $saved++;
                }
            });
        }

        $shop->forceFill([
            'orders_synced_at' => now(),
            'last_synced_at' => now(),
            'last_sync_status' => 'success',
            'last_sync_error' => null,
        ])->save();

        return [
            'fetched' => count($orderIds),
            'saved' => $saved,
            'windows' => count($windows),
            'truncated' => $truncated,
        ];
    }

    public function syncOrderById(Shop $shop, string $orderId): ?Order
    {
        $orderId = trim($orderId);

        if ($orderId === '') {
            return null;
        }

        $response = $this->client->get($shop, self::PATH_ORDER_DETAIL, ['ids' => $orderId]);
        $orders = is_array($response['orders'] ?? null) ? $response['orders'] : [];

        if ($orders === []) {
            return null;
        }

        $saved = null;

        DB::transaction(function () use ($shop, $orders, &$saved) {
            foreach ($orders as $data) {
                if (! is_array($data) || empty($data['id'])) {
                    continue;
                }

                $saved = $this->upsertOrder($shop, $data);
            }
        });

        return $saved;
    }

    /**
     * @return list<array{field:string, from:int, to:int}>
     */
    private function windows(CarbonImmutable $from, CarbonImmutable $to, string $field): array
    {
        $windows = [];
        $cursor = $from->copy();
        $guard = 0;

        while ($cursor->lt($to) && $guard < 40) {
            $guard++;
            $end = $cursor->copy()->addDays(self::WINDOW_DAYS);

            if ($end->gt($to)) {
                $end = $to->copy();
            }

            $windows[] = [
                'field' => $field.'_ge',
                'from' => $cursor->getTimestamp(),
                'to' => max($cursor->getTimestamp(), $end->getTimestamp()),
            ];

            $cursor = $end->copy()->addSecond();
        }

        return $windows;
    }

    /**
     * @param  array<string, true>  $orderIds
     */
    private function collectOrderIds(Shop $shop, string $field, int $from, int $to, array &$orderIds, bool &$truncated): void
    {
        $pageToken = null;
        $pages = 0;
        $ltField = str_replace('_ge', '_lt', $field);

        do {
            $pages++;

            $query = [
                'page_size' => self::LIST_PAGE_SIZE,
                'sort_field' => str_starts_with($field, 'update') ? 'update_time' : 'create_time',
                'sort_order' => 'ASC',
            ];

            if (is_string($pageToken) && $pageToken !== '') {
                $query['page_token'] = $pageToken;
            }

            $data = $this->client->post($shop, self::PATH_ORDER_SEARCH, $query, [
                $field => $from,
                $ltField => $to,
            ]);

            foreach ((array) ($data['orders'] ?? []) as $row) {
                if (is_array($row) && ! empty($row['id'])) {
                    $orderIds[(string) $row['id']] = true;
                }
            }

            $pageToken = is_string($data['next_page_token'] ?? null) ? trim($data['next_page_token']) : null;

            if (count($orderIds) >= self::MAX_ORDERS_PER_SYNC) {
                $truncated = true;

                return;
            }
        } while ($pageToken !== null && $pageToken !== '' && $pages < self::MAX_PAGES_PER_WINDOW);

        if ($pageToken !== null && $pageToken !== '' && $pages >= self::MAX_PAGES_PER_WINDOW) {
            $truncated = true;
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function upsertOrder(Shop $shop, array $data): Order
    {
        $orderId = trim((string) $data['id']);
        $rawStatus = strtoupper(trim((string) ($data['status'] ?? '')));
        $status = $rawStatus !== '' ? $rawStatus : 'UNKNOWN';
        $payment = is_array($data['payment'] ?? null) ? $data['payment'] : [];
        $currency = $this->stringOrNull($payment['currency'] ?? ($data['currency'] ?? null));

        $existing = Order::query()
            ->where('shop_id', $shop->id)
            ->where('external_order_id', $orderId)
            ->first();

        $items = is_array($data['line_items'] ?? null)
            ? $data['line_items']
            : (is_array($data['items'] ?? null) ? $data['items'] : []);

        $itemRows = [];
        $quantity = 0;
        $itemsTotal = 0.0;

        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }

            $qty = max(0, (int) ($item['quantity'] ?? 0));
            $unitPrice = $this->itemPrice($item);
            $lineTotal = round($unitPrice * $qty, 2);
            $quantity += $qty;
            $itemsTotal += $lineTotal;

            $productName = $this->stringOrNull($item['product_name'] ?? $item['item_name'] ?? $item['title'] ?? null) ?? 'Produk';
            $skuName = $this->stringOrNull($item['sku_name'] ?? $item['model_name'] ?? null);

            $itemRows[] = [
                'shop_id' => $shop->id,
                'external_item_id' => (string) ($item['product_id'] ?? $item['item_id'] ?? '0'),
                'external_model_id' => (string) ($item['sku_id'] ?? $item['model_id'] ?? '0'),
                'item_name' => $productName,
                'model_name' => $skuName,
                'sku' => $this->stringOrNull($item['seller_sku'] ?? $item['sku'] ?? null),
                'variation' => null,
                'image_url' => $this->stringOrNull($item['image_url'] ?? $item['sku_image']['url'] ?? null),
                'currency' => $currency,
                'original_price' => $unitPrice,
                'unit_price' => $unitPrice,
                'quantity' => $qty,
                'line_total' => $lineTotal,
                'metadata' => array_filter([
                    'line_item_id' => $this->stringOrNull($item['id'] ?? null),
                    'sku_name' => $skuName,
                    'seller_sku' => $this->stringOrNull($item['seller_sku'] ?? null),
                    'sku_id' => $this->stringOrNull($item['sku_id'] ?? null),
                    'product_id' => $this->stringOrNull($item['product_id'] ?? null),
                ], fn ($value) => $value !== null),
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }

        $packages = is_array($data['packages'] ?? null)
            ? $data['packages']
            : (is_array($data['package_list'] ?? null) ? $data['package_list'] : []);

        $firstPackage = is_array($packages[0] ?? null) ? $packages[0] : [];

        $totalAmount = array_key_exists('total_amount', $payment)
            ? $this->money($payment['total_amount'])
            : $itemsTotal;

        $recipient = $data['recipient_address'] ?? $data['shipping_address'] ?? $data['address'] ?? null;

        $values = [
            'user_id' => $shop->user_id,
            'marketplace_id' => $shop->marketplace_id,
            'status' => $status,
            'status_group' => OrderStatus::group($status),
            'buyer_username' => $this->stringOrNull($data['buyer_username'] ?? $data['buyer_email'] ?? null),
            'currency' => $currency,
            'total_amount' => $totalAmount,
            'shipping_fee' => array_key_exists('shipping_fee', $payment) ? $this->money($payment['shipping_fee']) : null,
            'payment_method' => $this->stringOrNull($data['payment_method'] ?? null),
            'shipping_carrier' => $this->stringOrNull($data['shipping_provider'] ?? ($firstPackage['shipping_provider_name'] ?? null)),
            'package_number' => $this->stringOrNull($firstPackage['id'] ?? ($firstPackage['package_id'] ?? null)) ?? $existing?->package_number,
            'fulfillment_status' => $this->stringOrNull($data['fulfillment_type'] ?? $data['shipping_type'] ?? null),
            'items_count' => count($itemRows),
            'items_quantity' => $quantity,
            'recipient' => is_array($recipient) ? $recipient : null,
            'metadata' => array_filter([
                'buyer_user_id' => $this->stringOrNull($data['user_id'] ?? $data['buyer_user_id'] ?? null),
                'buyer_message' => $this->stringOrNull($data['buyer_message'] ?? null),
                'cancellation_initiator' => $this->stringOrNull($data['cancellation_initiator'] ?? null),
                'cancel_reason' => $this->stringOrNull($data['cancel_reason'] ?? null),
                'shipping_type' => $this->stringOrNull($data['shipping_type'] ?? null),
                'shipping_provider_id' => $this->stringOrNull($data['shipping_provider_id'] ?? null),
                'packages' => $packages !== [] ? $packages : null,
                'payment' => $payment !== [] ? $payment : null,
            ], fn ($value) => $value !== null),
            'order_created_at' => $this->timestamp($data['create_time'] ?? null),
            'order_updated_at' => $this->timestamp($data['update_time'] ?? null),
            'pay_time' => $this->timestamp($data['pay_time'] ?? $data['paid_time'] ?? null),
            'ship_by_date' => $this->timestamp($data['ship_by_time'] ?? $data['rts_sla_time'] ?? null),
            'pickup_done_time' => $this->timestamp($data['collection_time'] ?? null),
            'synced_at' => now(),
        ];

        $packageTracking = $this->stringOrNull($firstPackage['tracking_number'] ?? ($data['tracking_number'] ?? null));

        if ($packageTracking !== null && $existing?->tracking_number === null) {
            $values['tracking_number'] = $packageTracking;
        }

        $packageStatus = $this->stringOrNull($firstPackage['package_status'] ?? ($firstPackage['status'] ?? null));

        if ($packageStatus !== null && $existing?->logistics_status === null) {
            $values['logistics_status'] = strtoupper($packageStatus);
        }

        if ($existing) {
            $existing->fill($values)->save();
            $order = $existing;
        } else {
            $order = Order::query()->create($values + [
                'shop_id' => $shop->id,
                'external_order_id' => $orderId,
            ]);
        }

        OrderItem::query()->where('order_id', $order->id)->delete();

        if ($itemRows !== []) {
            foreach (array_chunk($itemRows, 100) as $chunk) {
                OrderItem::query()->insert(array_map(fn ($row) => $row + ['order_id' => $order->id], $chunk));
            }
        }

        $order->load('items');
        app(\App\Services\Product\OrderStockService::class)->syncOrder($order);

        return $order;
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function itemPrice(array $item): float
    {
        $price = $item['price'] ?? 0;

        if (is_array($price)) {
            foreach (['sale_price', 'tax_exclusive_price', 'price'] as $key) {
                if (is_numeric($price[$key] ?? null)) {
                    return round((float) $price[$key], 2);
                }
            }

            return 0.0;
        }

        return $this->money($price);
    }

    private function money(mixed $value): float
    {
        if (is_numeric($value)) {
            return round((float) $value, 2);
        }

        $clean = preg_replace('/[^0-9.\-]/', '', (string) $value) ?? '0';

        return round((float) $clean, 2);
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
