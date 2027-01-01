<?php

namespace App\Services\Shopee;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Shop;
use App\Services\Marketplace\MarketplaceApiException;
use App\Support\OrderStatus;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Sinkronisasi pesanan Shopee ke snapshot database.
 *
 * Endpoint resmi (Shop API, ditandatangani):
 * - GET /api/v2/order/get_order_list
 *   time_range_field=create_time|update_time, time_from, time_to (epoch detik,
 *   rentang maksimal 15 hari), page_size (maks 100), cursor, order_status opsional.
 *   Respons: response.order_list[].order_sn, more, next_cursor.
 * - GET /api/v2/order/get_order_detail
 *   order_sn_list (maks 50 per panggilan), response_optional_fields.
 *   Respons: response.orders[].
 */
class ShopeeOrderService
{
    public const PATH_ORDER_LIST = '/api/v2/order/get_order_list';

    public const PATH_ORDER_DETAIL = '/api/v2/order/get_order_detail';

    public const LIST_PAGE_SIZE = 100;

    /** Shopee membatasi rentang time_from..time_to maksimal 15 hari. */
    public const WINDOW_DAYS = 14;

    public const DETAIL_BATCH = 50;

    public const MAX_PAGES_PER_WINDOW = 50;

    public const MAX_ORDERS_PER_SYNC = 5000;

    /**
     * Daftar field opsional yang dikenal Shopee Order API V2.
     */
    public const OPTIONAL_FIELDS = [
        'buyer_user_id',
        'buyer_username',
        'estimated_shipping_fee',
        'recipient_address',
        'actual_shipping_fee',
        'goods_to_declare',
        'note',
        'note_update_time',
        'item_list',
        'pay_time',
        'dropshipper',
        'credit_card_number',
        'dropshipper_phone',
        'split_up',
        'buyer_cancel_reason',
        'cancel_by',
        'cancel_reason',
        'actual_shipping_fee_confirmed',
        'buyer_cpf_id',
        'fulfillment_flag',
        'pickup_done_time',
        'package_list',
        'shipping_carrier',
        'payment_method',
        'total_amount',
        'create_time',
        'days_to_ship',
        'ship_by_date',
    ];

    public function __construct(private readonly ShopeeApiClient $client) {}

    /**
     * @return array{fetched:int, saved:int, windows:int, truncated:bool, batches:int}
     */
    public function syncOrders(Shop $shop, int $initialDays = 30): array
    {
        $now = CarbonImmutable::now((string) config('app.timezone', 'Asia/Jakarta'));
        $windows = [];
        $lastSynced = $shop->orders_synced_at;

        if (! $lastSynced) {
            // Sinkronisasi awal: ambil pesanan yang dibuat dalam N hari terakhir.
            $from = $now->subDays(max(1, $initialDays))->startOfDay();
            $windows = array_merge($windows, $this->windows($from, $now, 'create_time'));
        } else {
            $since = CarbonImmutable::instance($lastSynced)->subDay();
            $floor = $now->subDays(max(1, $initialDays));
            if ($since->lt($floor)) {
                $since = $floor;
            }
            if ($since->gte($now)) {
                $since = $now->subMinutes(5);
            }

            // update_time menangkap perubahan status; create_time menangkap order baru.
            $windows = array_merge(
                $this->windows($since, $now, 'update_time'),
                $this->windows($since, $now, 'create_time'),
            );
        }

        $orderSns = [];
        $truncated = false;

        foreach ($windows as $window) {
            $this->collectOrderSns($shop, $window['field'], $window['from'], $window['to'], $orderSns, $truncated);

            if (count($orderSns) >= self::MAX_ORDERS_PER_SYNC) {
                $truncated = true;
                break;
            }
        }

        $saved = 0;
        $batches = 0;

        foreach (array_chunk(array_keys($orderSns), self::DETAIL_BATCH) as $chunk) {
            $batches++;

            $response = $this->client->get($shop, self::PATH_ORDER_DETAIL, [
                'order_sn_list' => implode(',', $chunk),
                'response_optional_fields' => implode(',', self::OPTIONAL_FIELDS),
            ]);

            $orders = $response['response']['orders'] ?? [];

            if (! is_array($orders) || $orders === []) {
                continue;
            }

            DB::transaction(function () use ($shop, $orders, &$saved) {
                foreach ($orders as $data) {
                    if (! is_array($data) || empty($data['order_sn'])) {
                        continue;
                    }

                    $this->upsertOrder($shop, $data);
                    $saved++;
                }
            });
        }

        return [
            'fetched' => count($orderSns),
            'saved' => $saved,
            'windows' => count($windows),
            'batches' => $batches,
            'truncated' => $truncated,
        ];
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
                'field' => $field,
                'from' => $cursor->getTimestamp(),
                'to' => max($cursor->getTimestamp(), $end->getTimestamp()),
            ];

            $cursor = $end->copy()->addSecond();
        }

        return $windows;
    }

    /**
     * @param  array<string, true>  $orderSns
     */
    private function collectOrderSns(Shop $shop, string $field, int $from, int $to, array &$orderSns, bool &$truncated): void
    {
        $cursor = '';
        $pages = 0;

        do {
            $pages++;

            $response = $this->client->get($shop, self::PATH_ORDER_LIST, [
                'time_range_field' => $field,
                'time_from' => $from,
                'time_to' => $to,
                'page_size' => self::LIST_PAGE_SIZE,
                'cursor' => $cursor,
            ]);

            $payload = $response['response'] ?? [];
            $list = is_array($payload) && is_array($payload['order_list'] ?? null) ? $payload['order_list'] : [];

            foreach ($list as $row) {
                $sn = trim((string) ($row['order_sn'] ?? ''));

                if ($sn !== '') {
                    $orderSns[$sn] = true;
                }
            }

            $more = (bool) ($payload['more'] ?? false);
            $cursor = (string) ($payload['next_cursor'] ?? '');

            if (count($orderSns) >= self::MAX_ORDERS_PER_SYNC) {
                $truncated = true;

                return;
            }
        } while ($more && $cursor !== '' && $pages < self::MAX_PAGES_PER_WINDOW);

        if ($more && $pages >= self::MAX_PAGES_PER_WINDOW) {
            $truncated = true;
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function upsertOrder(Shop $shop, array $data): Order
    {
        $orderSn = trim((string) $data['order_sn']);
        $rawStatus = strtoupper(trim((string) ($data['order_status'] ?? '')));
        $status = $rawStatus !== '' ? $rawStatus : 'UNKNOWN';
        $currency = $this->stringOrNull($data['currency'] ?? null);

        $existing = Order::query()
            ->where('shop_id', $shop->id)
            ->where('external_order_id', $orderSn)
            ->first();

        $items = is_array($data['item_list'] ?? null) ? $data['item_list'] : [];
        $itemRows = [];
        $quantity = 0;
        $itemsTotal = 0.0;

        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }

            $qty = max(0, (int) ($item['model_quantity_purchased'] ?? 0));
            $unitPrice = $this->money($item['model_discounted_price'] ?? $item['model_original_price'] ?? 0);
            $originalPrice = $this->money($item['model_original_price'] ?? $unitPrice);
            $lineTotal = round($unitPrice * $qty, 2);
            $quantity += $qty;
            $itemsTotal += $lineTotal;

            $variation = null;

            if (isset($item['model_variation']) && is_array($item['model_variation'])) {
                $variation = [];
                foreach ($item['model_variation'] as $tier) {
                    if (is_array($tier) && isset($tier['variation_name'])) {
                        $variation[(string) $tier['variation_name']] = (string) ($tier['variation_value'] ?? '');
                    }
                }
                $variation = $variation !== [] ? $variation : null;
            }

            $itemRows[] = [
                'shop_id' => $shop->id,
                'external_item_id' => (string) ($item['item_id'] ?? '0'),
                'external_model_id' => (string) ($item['model_id'] ?? '0'),
                'item_name' => (string) ($item['item_name'] ?? 'Produk'),
                'model_name' => $this->stringOrNull($item['model_name'] ?? null),
                'sku' => $this->stringOrNull($item['model_sku'] ?? null) ?? $this->stringOrNull($item['item_sku'] ?? null),
                'variation' => $variation,
                'image_url' => $this->stringOrNull($item['image_info']['image_url'] ?? null),
                'currency' => $currency,
                'original_price' => $originalPrice,
                'unit_price' => $unitPrice,
                'quantity' => $qty,
                'line_total' => $lineTotal,
                'metadata' => array_filter([
                    'item_sku' => $this->stringOrNull($item['item_sku'] ?? null),
                    'model_sku' => $this->stringOrNull($item['model_sku'] ?? null),
                    'promotion_type' => $this->stringOrNull($item['promotion_type'] ?? null),
                    'is_presale' => $item['is_presale'] ?? null,
                ], fn ($value) => $value !== null),
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }

        $packages = is_array($data['package_list'] ?? null) ? $data['package_list'] : [];
        $firstPackage = is_array($packages[0] ?? null) ? $packages[0] : [];
        $totalAmount = array_key_exists('total_amount', $data)
            ? $this->money($data['total_amount'])
            : round($itemsTotal, 2);

        $values = [
            'user_id' => $shop->user_id,
            'marketplace_id' => $shop->marketplace_id,
            'status' => $status,
            'status_group' => OrderStatus::group($status),
            'buyer_username' => $this->stringOrNull($data['buyer_username'] ?? null),
            'currency' => $currency,
            'total_amount' => $totalAmount,
            'shipping_fee' => array_key_exists('estimated_shipping_fee', $data) ? $this->money($data['estimated_shipping_fee']) : null,
            'payment_method' => $this->stringOrNull($data['payment_method'] ?? null),
            'shipping_carrier' => $this->stringOrNull($data['shipping_carrier'] ?? null),
            'package_number' => $this->stringOrNull($firstPackage['package_number'] ?? $data['package_number'] ?? null) ?? $existing?->package_number,
            'fulfillment_status' => $this->stringOrNull($data['fulfillment_status'] ?? null),
            'items_count' => count($itemRows),
            'items_quantity' => $quantity,
            'recipient' => is_array($data['recipient_address'] ?? null) ? $data['recipient_address'] : null,
            'metadata' => array_filter([
                'buyer_user_id' => $this->stringOrNull($data['buyer_user_id'] ?? null),
                'message_to_seller' => $this->stringOrNull($data['message_to_seller'] ?? null),
                'note' => $this->stringOrNull($data['note'] ?? null),
                'cancel_reason' => $this->stringOrNull($data['cancel_reason'] ?? null),
                'buyer_cancel_reason' => $this->stringOrNull($data['buyer_cancel_reason'] ?? null),
                'cancel_by' => $this->stringOrNull($data['cancel_by'] ?? null),
                'days_to_ship' => $data['days_to_ship'] ?? null,
                'goods_to_declare' => $data['goods_to_declare'] ?? null,
                'package_list' => $packages !== [] ? $packages : null,
            ], fn ($value) => $value !== null),
            'order_created_at' => $this->timestamp($data['create_time'] ?? null),
            'order_updated_at' => $this->timestamp($data['update_time'] ?? null),
            'pay_time' => $this->timestamp($data['pay_time'] ?? null),
            'ship_by_date' => $this->timestamp($data['ship_by_date'] ?? null),
            'pickup_done_time' => $this->timestamp($data['pickup_done_time'] ?? null),
            'synced_at' => now(),
        ];

        if (array_key_exists('actual_shipping_fee', $data)) {
            $values['actual_shipping_fee'] = $this->money($data['actual_shipping_fee']);
        }

        if (array_key_exists('actual_shipping_fee_confirmed', $data)) {
            $values['actual_shipping_fee_confirmed'] = (bool) $data['actual_shipping_fee_confirmed'];
        }

        // Jangan menimpa informasi tracking yang sudah diambil dari Logistics API
        // dengan null ketika detail order tidak memuatnya.
        $packageTracking = $this->stringOrNull($firstPackage['tracking_number'] ?? null);

        if ($packageTracking !== null && $existing?->tracking_number === null) {
            $values['tracking_number'] = $packageTracking;
        }

        $packageLogistics = $this->stringOrNull($firstPackage['logistics_status'] ?? null);

        if ($packageLogistics !== null && $existing?->logistics_status === null) {
            $values['logistics_status'] = $packageLogistics;
        }

        if ($existing) {
            $existing->fill($values)->save();
            $order = $existing;
        } else {
            $order = Order::query()->create($values + ['shop_id' => $shop->id, 'external_order_id' => $orderSn]);
        }

        // Item selalu diganti dengan snapshot terbaru dari API.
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
     * Sinkronisasi satu pesanan berdasarkan Order SN (dipakai push callback).
     */
    public function syncOrderBySn(Shop $shop, string $orderSn): ?Order
    {
        $orderSn = trim($orderSn);

        if ($orderSn === '') {
            return null;
        }

        $response = $this->client->get($shop, self::PATH_ORDER_DETAIL, [
            'order_sn_list' => $orderSn,
            'response_optional_fields' => implode(',', self::OPTIONAL_FIELDS),
        ]);

        $orders = $response['response']['orders'] ?? [];

        if (! is_array($orders) || $orders === []) {
            return null;
        }

        $saved = null;

        DB::transaction(function () use ($shop, $orders, &$saved) {
            foreach ($orders as $data) {
                if (! is_array($data) || empty($data['order_sn'])) {
                    continue;
                }

                $saved = $this->upsertOrder($shop, $data);
            }
        });

        return $saved;
    }

    private function money(mixed $value): float
    {
        if (is_numeric($value)) {
            return round((float) $value, 2);
        }

        // Sebagian respons lama memakai format "1.234,56" / string.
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

        return trim((string) $value) !== '' ? trim((string) $value) : null;
    }
}
