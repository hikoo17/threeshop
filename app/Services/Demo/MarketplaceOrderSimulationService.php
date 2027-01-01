<?php

namespace App\Services\Demo;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderTrackingEvent;
use App\Models\Product;
use App\Models\ProductChannel;
use App\Models\ProductVariation;
use App\Models\Shop;
use App\Services\Logistics\TrackingEventProcessor;
use App\Support\OrderStatus;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Simulasi pesanan lokal untuk produk tertentu di marketplace mana pun
 * (dipakai untuk menguji channel TikTok Shop dan produk multi-marketplace).
 * Semua data ditandai metadata.simulated = 1 dan diproses oleh
 * TrackingEventProcessor menjadi shipment + checkpoint peta.
 */
class MarketplaceOrderSimulationService
{
    public function __construct(private readonly TrackingEventProcessor $trackingProcessor) {}

    /**
     * @return array{orders: int, events: int, shipments: int, statuses: array<string, int>}
     */
    public function generate(Shop $shop, ?Product $product = null, ?ProductChannel $channel = null, int $orders = 1, int $days = 30): array
    {
        $orders = max(1, min(200, $orders));
        $days = max(1, min(90, $days));
        $shop->loadMissing('marketplace');

        if ($shop->is_mock) {
            throw new RuntimeException('Toko simulasi (mock) tidak dipakai untuk data commerce.');
        }

        $candidates = $this->candidates($shop, $product, $channel);

        if ($candidates === []) {
            throw new RuntimeException('Tidak ada produk aktif yang bisa disimulasikan di toko ini.');
        }

        $statuses = $this->statuses($orders);
        $now = now();
        $buyers = $this->buyers();
        $createdOrders = 0;
        $createdEvents = 0;
        $createdShipments = 0;

        DB::transaction(function () use (
            $shop,
            $candidates,
            $statuses,
            $buyers,
            $now,
            $days,
            &$createdOrders,
            &$createdEvents,
            &$createdShipments
        ) {
            $origin = ['city' => 'Jakarta Selatan', 'latitude' => -6.2615, 'longitude' => 106.8106];
            $carriers = [
                ['name' => 'J&T Express', 'prefix' => 'JT'],
                ['name' => 'SiCepat', 'prefix' => 'SC'],
                ['name' => 'JNE', 'prefix' => 'JNE'],
            ];

            foreach ($statuses as $index => $status) {
                $candidate = $candidates[$index % count($candidates)];
                $buyer = $buyers[$index % count($buyers)];
                $destination = [
                    'city' => $buyer['city'],
                    'latitude' => $buyer['latitude'],
                    'longitude' => $buyer['longitude'],
                ];
                $carrier = $carriers[$index % count($carriers)];
                $trackingNumber = $carrier['prefix'].random_int(100000000, 999999999).random_int(10, 99);
                $packageNumber = 'PK'.random_int(100000000000, 999999999999);

                [$created, $payTime, $pickupTime, $events, $logisticsStatus, $updatedAt, $pickupDoneTime] = $this->timeline($status, $now, $index, $days, $origin, $destination, $carrier['name']);

                $unitPrice = (float) $candidate['unit_price'];
                $quantity = 1;
                $shippingFee = $index % 2 === 0 ? 0 : random_int(10000, 18000);
                $subtotal = $unitPrice * $quantity;
                $totalAmount = $subtotal + $shippingFee;
                $marketplaceCode = (string) ($shop->marketplace?->code ?? 'marketplace');
                $marketplaceLabel = $shop->marketplace?->label() ?? ucfirst($marketplaceCode);

                $order = Order::query()->create([
                    'user_id' => $shop->user_id,
                    'marketplace_id' => $shop->marketplace_id,
                    'shop_id' => $shop->id,
                    'external_order_id' => 'SIM'.strtoupper($now->format('ymd')).Str::upper(Str::random(8)),
                    'status' => $status,
                    'status_group' => OrderStatus::group($status),
                    'buyer_username' => $buyer['username'],
                    'currency' => 'IDR',
                    'total_amount' => $totalAmount,
                    'shipping_fee' => $shippingFee,
                    'payment_method' => $this->paymentMethod($marketplaceCode, $index),
                    'shipping_carrier' => $carrier['name'],
                    'tracking_number' => $trackingNumber,
                    'package_number' => $packageNumber,
                    'fulfillment_status' => null,
                    'logistics_status' => $logisticsStatus,
                    'items_count' => 1,
                    'items_quantity' => $quantity,
                    'recipient' => [
                        'name' => $buyer['name'],
                        'phone' => $buyer['phone'],
                        'full_address' => $buyer['address'],
                        'city' => $buyer['city'],
                        'state' => $buyer['province'],
                        'zipcode' => $buyer['zipcode'],
                        'district' => $buyer['district'],
                    ],
                    'metadata' => [
                        'simulated' => 1,
                        'source' => 'marketplace_simulation',
                        'simulation_note' => 'Pesanan simulasi lokal; bukan berasal dari '.$marketplaceLabel.' Order API.',
                        'marketplace_code' => $marketplaceCode,
                        'product_channel_id' => $candidate['channel']?->id,
                        'product_id' => $candidate['product']->id,
                        'buyer_user_id' => random_int(1000000, 9999999),
                        'package_list' => [[
                            'package_number' => $packageNumber,
                            'logistics_status' => $logisticsStatus,
                            'shipping_carrier' => $carrier['name'],
                            'tracking_number' => $trackingNumber,
                        ]],
                    ],
                    'order_created_at' => $created,
                    'order_updated_at' => $updatedAt,
                    'pay_time' => $payTime,
                    'ship_by_date' => $payTime->copy()->addDays(2),
                    'pickup_done_time' => $pickupDoneTime,
                    'synced_at' => $now,
                ]);

                $order->items()->create([
                    'shop_id' => $shop->id,
                    'external_item_id' => $candidate['external_item_id'],
                    'external_model_id' => $candidate['external_model_id'],
                    'item_name' => $candidate['item_name'],
                    'model_name' => $candidate['model_name'],
                    'sku' => $candidate['sku'],
                    'variation' => $candidate['variation'],
                    'image_url' => $candidate['image_url'],
                    'currency' => 'IDR',
                    'original_price' => $unitPrice,
                    'unit_price' => $unitPrice,
                    'quantity' => $quantity,
                    'line_total' => $subtotal,
                    'metadata' => ['simulated' => 1, 'source' => 'marketplace_simulation'],
                ]);

                foreach ($events as $event) {
                    OrderTrackingEvent::query()->create([
                        'order_id' => $order->id,
                        'shop_id' => $shop->id,
                        'logistics_status' => $event['logistics_status'],
                        'description' => $event['description'],
                        'event_time' => $event['event_time'],
                        'raw' => $event['raw'],
                    ]);
                }

                if ($this->trackingProcessor->syncOrder($order->load(['shop.marketplace', 'trackingEvents'])) !== null) {
                    $createdShipments++;
                }

                $createdOrders++;
                $createdEvents += count($events);
            }
        });

        $summary = array_count_values($statuses);
        ksort($summary);

        return ['orders' => $createdOrders, 'events' => $createdEvents, 'shipments' => $createdShipments, 'statuses' => $summary];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function candidates(Shop $shop, ?Product $product, ?ProductChannel $channel): array
    {
        if ($channel) {
            $product = $product ?? Product::query()->with('variations')->find($channel->product_id);

            if (! $product) {
                return [];
            }

            return [$this->candidateFromProduct($product, $channel)];
        }

        if ($product) {
            if ((int) $product->shop_id !== (int) $shop->id) {
                $channel = ProductChannel::query()
                    ->where('product_id', $product->id)
                    ->where('shop_id', $shop->id)
                    ->where('status', ProductChannel::STATUS_ACTIVE)
                    ->first();

                if (! $channel) {
                    return [];
                }

                return [$this->candidateFromProduct($product, $channel)];
            }

            return [$this->candidateFromProduct($product, null)];
        }

        $candidates = [];

        $products = Product::query()
            ->where('shop_id', $shop->id)
            ->where('status', Product::STATUS_ACTIVE)
            ->with('variations')
            ->orderBy('id')
            ->get();

        foreach ($products as $shopProduct) {
            $candidates[] = $this->candidateFromProduct($shopProduct, null);
        }

        $channels = ProductChannel::query()
            ->where('shop_id', $shop->id)
            ->where('status', ProductChannel::STATUS_ACTIVE)
            ->with(['product.variations'])
            ->orderBy('id')
            ->get();

        foreach ($channels as $shopChannel) {
            if ($shopChannel->product && (int) $shopChannel->product->shop_id !== (int) $shop->id) {
                $candidates[] = $this->candidateFromProduct($shopChannel->product, $shopChannel);
            }
        }

        return array_values(array_filter($candidates, fn (array $candidate) => $candidate['item_name'] !== ''));
    }

    /**
     * @return array<string, mixed>
     */
    private function candidateFromProduct(Product $product, ?ProductChannel $channel): array
    {
        $product->loadMissing('variations');
        $real = $product->variations->filter(fn (ProductVariation $variation) => ! $variation->isDefault());
        $variation = $real->first() ?? $product->variations->first();

        if (! $variation) {
            $variation = new ProductVariation([
                'name' => 'Default',
                'sku' => $product->sku,
                'price' => $product->price,
                'original_price' => $product->original_price,
                'stock_available' => $product->stock_available,
                'external_model_id' => '0',
            ]);
        }

        $variationMap = [];

        foreach ((array) ($variation->options ?? []) as $option) {
            if (is_array($option) && isset($option['name'], $option['value'])) {
                $variationMap[(string) $option['name']] = (string) $option['value'];
            }
        }

        $price = (float) $variation->price > 0 ? (float) $variation->price : (float) $product->price;
        $externalItemId = $channel && trim((string) $channel->external_item_id) !== ''
            ? (string) $channel->external_item_id
            : (string) $product->external_item_id;

        return [
            'product' => $product,
            'channel' => $channel,
            'external_item_id' => $externalItemId,
            'external_model_id' => (string) ($variation->external_model_id ?: '0'),
            'item_name' => (string) $product->name,
            'model_name' => $variation->isDefault() ? null : $variation->name,
            'sku' => $variation->sku ?: $product->sku,
            'variation' => $variationMap !== [] ? $variationMap : null,
            'image_url' => $variation->image_url ?: $product->image_url,
            'unit_price' => $price,
        ];
    }

    /**
     * @return list<string>
     */
    private function statuses(int $count): array
    {
        $plan = ['COMPLETED', 'SHIPPED', 'READY_TO_SHIP'];

        if ($count === 1) {
            return ['COMPLETED'];
        }

        $statuses = [];

        for ($i = 0; $i < $count; $i++) {
            $statuses[] = $plan[$i % count($plan)];
        }

        return $statuses;
    }

    /**
     * @param  array{city:string, latitude:float, longitude:float}  $origin
     * @param  array{city:string, latitude:float, longitude:float}  $destination
     * @return array{0:\Illuminate\Support\Carbon,1:\Illuminate\Support\Carbon,2:\Illuminate\Support\Carbon,3:list<array<string,mixed>>,4:string,5:\Illuminate\Support\Carbon,6:?\Illuminate\Support\Carbon}
     */
    private function timeline(string $status, \Illuminate\Support\Carbon $now, int $index, int $days, array $origin, array $destination, string $carrier): array
    {
        $limit = $now->copy()->subMinute();
        $offsetHours = min(24 * $days, 48 + ($index * 12));
        $created = $now->copy()->subHours($offsetHours)->subMinutes(15 + ($index * 7));

        if ($created->gt($limit)) {
            $created = $limit->copy()->subHours(2);
        }

        $payTime = $created->copy()->addMinutes(10);

        if ($payTime->gt($limit)) {
            $payTime = $limit->copy();
        }

        $events = [];
        $cursor = $payTime->copy();
        $updatedAt = $payTime->copy();
        $pickupDoneTime = null;

        $addEvent = function (string $eventStatus, string $description, \Illuminate\Support\Carbon $time, array $place) use (&$events, &$cursor, &$updatedAt, $limit, $carrier) {
            $time = CarbonImmutable::instance($time);

            if ($time->gt($limit)) {
                $time = CarbonImmutable::instance($limit);
            }

            if ($time->lt($cursor)) {
                $time = CarbonImmutable::instance($cursor);
            }

            $events[] = [
                'logistics_status' => $eventStatus,
                'description' => $description,
                'event_time' => $time->toMutable(),
                'raw' => [
                    'simulated' => 1,
                    'source' => 'marketplace_simulation',
                    'logistics_status' => $eventStatus,
                    'description' => $description,
                    'location' => $place['city'],
                    'latitude' => $place['latitude'],
                    'longitude' => $place['longitude'],
                    'coordinate_source' => 'simulated',
                    'shipping_carrier' => $carrier,
                    'update_time' => $time->getTimestamp(),
                ],
            ];

            $cursor = $time->toMutable();
            $updatedAt = $time->toMutable();
        };

        $addEvent('LOGISTICS_REQUEST_CREATED', 'Pesanan diteruskan ke kurir. Nomor resi dibuat.', $payTime->copy()->addMinutes(5), $origin);
        $addEvent('LOGISTICS_PICKUP_ARRANGE', 'Kurir dijadwalkan menjemput paket.', $payTime->copy()->addMinutes(45), $origin);

        if ($status === 'READY_TO_SHIP') {
            return [$created, $payTime, null, $events, $events[array_key_last($events)]['logistics_status'], $updatedAt, null];
        }

        $pickupTime = $payTime->copy()->addHours(6);

        if ($pickupTime->gt($limit)) {
            $pickupTime = $limit->copy();
        }

        $addEvent('LOGISTICS_PICKUP_DONE', 'Paket telah diambil kurir.', $pickupTime, $origin);
        $pickupDoneTime = $pickupTime->copy();
        $addEvent('LOGISTICS_IN_TRANSIT', 'Paket dalam perjalanan ke alamat tujuan.', $pickupTime->copy()->addHours(4), $origin);

        if (in_array($status, ['COMPLETED', 'TO_CONFIRM_RECEIVE'], true)) {
            $deliveryTime = $pickupTime->copy()->addHours(12);

            if ($deliveryTime->gt($limit)) {
                $deliveryTime = $limit->copy();
            }

            $addEvent('LOGISTICS_DELIVERY_DONE', 'Paket telah diterima di alamat tujuan.', $deliveryTime, $destination);

            if ($status === 'COMPLETED') {
                $addEvent('LOGISTICS_DELIVERY_DONE', 'Pesanan selesai: pembeli mengonfirmasi penerimaan paket.', $deliveryTime->copy()->addHours(2), $destination);
            }
        }

        return [$created, $payTime, $pickupTime, $events, $events[array_key_last($events)]['logistics_status'], $updatedAt, $pickupDoneTime];
    }

    private function paymentMethod(string $marketplaceCode, int $index): string
    {
        $methods = $marketplaceCode === 'tiktok'
            ? ['TikTok Pay', 'Bank Transfer (BCA)', 'COD', 'Kartu Kredit']
            : ['ShopeePay', 'Bank Transfer (BCA)', 'COD', 'Kartu Kredit'];

        return $methods[$index % count($methods)];
    }

    /**
     * @return list<array{username:string, name:string, phone:string, address:string, city:string, province:string, zipcode:string, district:string, latitude:float, longitude:float}>
     */
    private function buyers(): array
    {
        return [
            ['username' => 'particle.buyer', 'name' => 'Particle (Pembeli Tasikmalaya)', 'phone' => '081234567890', 'address' => 'Jl. Sutisna Senjaya No. 10, RT 002/RW 005, Kel. Empangsari, Kec. Tawang', 'city' => 'Tasikmalaya', 'province' => 'Jawa Barat', 'zipcode' => '46131', 'district' => 'Tawang', 'latitude' => -7.3274, 'longitude' => 108.2207],
            ['username' => 'budi.santoso', 'name' => 'Budi Santoso', 'phone' => '081298765432', 'address' => 'Jl. Merdeka No. 21, Sumur Bandung', 'city' => 'Bandung', 'province' => 'Jawa Barat', 'zipcode' => '40115', 'district' => 'Sumur Bandung', 'latitude' => -6.9175, 'longitude' => 107.6191],
            ['username' => 'siti.wijaya', 'name' => 'Siti Wijaya', 'phone' => '081377712345', 'address' => 'Jl. Sudirman No. 5, Genteng', 'city' => 'Surabaya', 'province' => 'Jawa Timur', 'zipcode' => '60271', 'district' => 'Genteng', 'latitude' => -7.2575, 'longitude' => 112.7521],
            ['username' => 'andi.pratama', 'name' => 'Andi Pratama', 'phone' => '081211198765', 'address' => 'Jl. Ahmad Yani No. 8, Semarang Tengah', 'city' => 'Semarang', 'province' => 'Jawa Tengah', 'zipcode' => '50131', 'district' => 'Semarang Tengah', 'latitude' => -6.9932, 'longitude' => 110.4203],
        ];
    }
}
