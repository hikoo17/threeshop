<?php

namespace App\Services\Demo;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderTrackingEvent;
use App\Models\Product;
use App\Models\ProductVariation;
use App\Models\Shop;
use App\Services\Logistics\TrackingEventProcessor;
use App\Services\Marketplace\MarketplaceApiException;
use App\Services\Shopee\ShopeeApiClient;
use App\Services\Shopee\ShopSyncService;
use App\Support\Demo\ProductPoster;
use App\Support\Demo\SimulationCatalog;
use App\Support\OrderStatus;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Simulasi alur lengkap untuk toko Shopee Sandbox:
 *
 * 1. Membuat produk nyata di Shopee Sandbox lewat Product API
 *    (media_space/upload_image + product/add_item) dan menyimpannya ke state.
 * 2. Produk nyata ditarik lewat sinkronisasi produk resmi (ShopSyncService).
 * 3. Produk yang kategorinya ditolak Sandbox (atribut wajib) dibuat sebagai
 *    produk simulasi lokal yang ditandai metadata.simulated = 1.
 * 4. Pesanan + item + riwayat pengiriman disimulasikan secara lokal untuk
 *    semua status (UNPAID, READY_TO_SHIP, SHIPPED, COMPLETED, CANCELLED,
 *    TO_RETURN, dll) lengkap dengan checkpoint kota asal/tujuan, lalu
 *    diproses menjadi shipment + lokasi peta. Semua ditandai metadata.simulated = 1.
 *
 * Data bertanda simulated TIDAK pernah dibuat/diubah di Shopee dan dapat
 * dihapus kapan saja dengan `php artisan tutax:simulate --clear`.
 */
class ShopeeSimulationService
{
    public const PATH_UPLOAD_IMAGE = '/api/v2/media_space/upload_image';

    public const PATH_ADD_ITEM = '/api/v2/product/add_item';

    public function __construct(
        private readonly ShopeeApiClient $client,
        private readonly TrackingEventProcessor $trackingProcessor,
    ) {}

    public static function statePath(): string
    {
        return storage_path('app/simulation/state.json');
    }

    /**
     * @return array{items: array<string, string>, failures: array<string, string>}
     */
    public function loadState(): array
    {
        $path = self::statePath();
        $state = is_file($path) ? (json_decode((string) file_get_contents($path), true) ?: []) : [];

        return [
            'items' => is_array($state['items'] ?? null) ? $state['items'] : [],
            'failures' => is_array($state['failures'] ?? null) ? $state['failures'] : [],
        ];
    }

    /**
     * @param  array{items: array<string, string>, failures: array<string, string>}  $state
     */
    public function saveState(array $state): void
    {
        $path = self::statePath();
        @mkdir(dirname($path), 0775, true);
        file_put_contents($path, json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }

    /**
     * Membuat produk katalog di Shopee Sandbox bila belum ada di state.
     *
     * @return array{created: array<string, string>, existing: int, failed: array<string, string>}
     */
    public function ensureSandboxProducts(Shop $shop): array
    {
        $state = $this->loadState();
        $items = $state['items'];
        $failures = [];
        $created = [];
        $existing = 0;

        foreach (SimulationCatalog::products() as $key => $def) {
            if (! empty($items[$key])) {
                $existing++;

                continue;
            }

            if (! empty($def['known_item_id'])) {
                $items[$key] = (string) $def['known_item_id'];
                $existing++;

                continue;
            }

            try {
                $slug = 'real-'.$key;
                $image1 = ProductPoster::make($slug, (string) $def['name'], (string) $def['subtitle'], $def['palette'], (string) $def['shape']);
                $image2 = ProductPoster::make($slug.'-alt', (string) $def['name'], (string) $def['subtitle'], ['#111827', '#1f2937', '#fbbf24'], (string) $def['shape']);

                $imageIds = [];

                foreach ([$image1, $image2] as $imagePath) {
                    $upload = $this->client->postMultipart($shop, self::PATH_UPLOAD_IMAGE, ['scene' => 'normal'], ['image' => $imagePath]);
                    $imageId = $upload['response']['image_info']['image_id'] ?? null;

                    if (is_string($imageId) && $imageId !== '') {
                        $imageIds[] = $imageId;
                    }
                }

                if (count($imageIds) < 2) {
                    throw new RuntimeException('Gagal mengunggah 2 gambar produk ke Shopee Media Space.');
                }

                $response = $this->client->post($shop, self::PATH_ADD_ITEM, [], $this->buildAddItemPayload($def, $imageIds));
                $itemId = (string) ($response['response']['item_id'] ?? '');

                if ($itemId === '') {
                    throw new RuntimeException('Respons add_item tidak menyertakan item_id.');
                }

                $items[$key] = $itemId;
                $created[$key] = $itemId;

                usleep(250000);
            } catch (MarketplaceApiException $e) {
                $failures[$key] = $e->getMessage();
            } catch (Throwable $e) {
                $failures[$key] = $e->getMessage();
            }
        }

        $state['items'] = $items;
        $state['failures'] = $failures;
        $this->saveState($state);

        return ['created' => $created, 'existing' => $existing, 'failed' => $failures];
    }

    /**
     * @param  array<string, mixed>  $def
     * @param  list<string>  $imageIds
     * @return array<string, mixed>
     */
    private function buildAddItemPayload(array $def, array $imageIds): array
    {
        $payload = [
            'category_id' => (int) $def['category_id'],
            'item_name' => (string) $def['name'],
            'description' => (string) $def['description'],
            'original_price' => (int) $def['price'],
            'weight' => (float) $def['weight'],
            'dimension' => [
                'package_length' => (int) $def['dimension'][0],
                'package_width' => (int) $def['dimension'][1],
                'package_height' => (int) $def['dimension'][2],
            ],
            'logistic_info' => [
                ['logistic_id' => 81017, 'enabled' => true],
                ['logistic_id' => 81016, 'enabled' => true],
            ],
            'image' => ['image_id_list' => $imageIds],
            'item_status' => 'NORMAL',
            'condition' => 'NEW',
            'brand' => ['brand_id' => 0, 'original_brand_name' => 'No Brand'],
            'seller_stock' => [['location_id' => '', 'stock' => (int) $def['stock']]],
        ];

        if (! empty($def['variants']['options'])) {
            $options = $def['variants']['options'];

            $payload['tier_variation'] = [[
                'name' => (string) $def['variants']['tier_name'],
                'option_list' => array_map(fn (array $option) => ['option' => (string) $option['option']], $options),
            ]];

            $payload['model'] = [];

            foreach ($options as $index => $option) {
                $payload['model'][] = [
                    'tier_index' => [$index],
                    'seller_stock' => [['location_id' => '', 'stock' => (int) $option['stock']]],
                    'original_price' => (int) $option['price'],
                    'model_sku' => (string) $option['sku'],
                ];
            }

            $payload['seller_stock'] = [['location_id' => '', 'stock' => array_sum(array_column($options, 'stock'))]];
        }

        return $payload;
    }

    /**
     * Membuat produk simulasi lokal untuk katalog yang gagal dibuat di Sandbox.
     *
     * @param  array<string, string>  $sandboxItems  item_id nyata per catalog key
     * @return array{products: int, variations: int}
     */
    public function persistLocalProducts(Shop $shop, array $sandboxItems): array
    {
        $now = now();
        $products = 0;
        $variations = 0;

        foreach (SimulationCatalog::localProducts() as $def) {
            if (! empty($sandboxItems[$def['catalog_key']])) {
                continue;
            }

            $slug = strtolower((string) $def['external_item_id']);
            $poster = ProductPoster::make($slug, (string) $def['name'], 'Data simulasi lokal • Tutax', $def['palette'], (string) $def['shape'], public_path('demo/posters/'.$slug.'.jpg'));
            $imageUrl = '/demo/posters/'.basename($poster);

            $variants = $def['variants'];
            $realVariants = array_values(array_filter($variants, fn (array $variant) => (string) $variant['model_id'] !== '0'));
            $rawStatus = strtoupper((string) $def['raw_status']);

            $product = Product::query()->updateOrCreate(
                ['shop_id' => $shop->id, 'external_item_id' => $def['external_item_id']],
                [
                    'user_id' => $shop->user_id,
                    'marketplace_id' => $shop->marketplace_id,
                    'name' => $def['name'],
                    'description' => $def['description'],
                    'category_id' => (string) $def['category_id'],
                    'sku' => $def['sku'],
                    'currency' => 'IDR',
                    'price' => min(array_column($variants, 'price')),
                    'original_price' => $def['original_price'],
                    'stock_available' => array_sum(array_column($variants, 'stock')),
                    'stock_reserved' => 0,
                    'has_model' => $realVariants !== [],
                    'status' => $rawStatus === 'NORMAL' ? Product::STATUS_ACTIVE : Product::STATUS_INACTIVE,
                    'raw_status' => $rawStatus,
                    'image_url' => $imageUrl,
                    'variations_count' => count($realVariants),
                    'metadata' => [
                        'simulated' => 1,
                        'simulation_note' => 'Produk simulasi lokal; tidak dibuat di Shopee.',
                        'item_status' => $rawStatus,
                    ],
                    'item_created_at' => $now->copy()->subDays(45),
                    'item_updated_at' => $now->copy()->subDay(),
                    'synced_at' => $now,
                ],
            );

            $keepIds = [];

            foreach ($variants as $variant) {
                $model = ProductVariation::query()->updateOrCreate(
                    ['product_id' => $product->id, 'external_model_id' => (string) $variant['model_id']],
                    [
                        'shop_id' => $shop->id,
                        'name' => $variant['name'],
                        'sku' => $variant['sku'],
                        'price' => $variant['price'],
                        'original_price' => $def['original_price'],
                        'stock_available' => (int) $variant['stock'],
                        'stock_reserved' => 0,
                        'status' => $rawStatus,
                        'image_url' => $imageUrl,
                        'options' => $variant['options'] !== [] ? $variant['options'] : null,
                        'metadata' => ['simulated' => 1],
                    ],
                );

                $keepIds[] = $model->id;
                $variations++;
            }

            ProductVariation::query()
                ->where('product_id', $product->id)
                ->when($keepIds !== [], fn ($query) => $query->whereNotIn('id', $keepIds))
                ->delete();

            $products++;
        }

        return ['products' => $products, 'variations' => $variations];
    }

    /**
     * Menghapus seluruh data simulasi (pesanan, item, event, produk lokal)
     * pada toko. Produk nyata hasil sinkronisasi tidak disentuh.
     *
     * @return array{orders: int, products: int}
     */
    public function clearSimulated(Shop $shop): array
    {
        return DB::transaction(function () use ($shop) {
            $orderIds = Order::query()
                ->where('shop_id', $shop->id)
                ->where('metadata->simulated', 1)
                ->pluck('id');

            if ($orderIds->isNotEmpty()) {
                OrderTrackingEvent::query()->whereIn('order_id', $orderIds)->delete();
                OrderItem::query()->whereIn('order_id', $orderIds)->delete();
                Order::query()->whereIn('id', $orderIds)->delete();
            }

            $productIds = Product::query()
                ->where('shop_id', $shop->id)
                ->where('metadata->simulated', 1)
                ->pluck('id');

            if ($productIds->isNotEmpty()) {
                ProductVariation::query()->whereIn('product_id', $productIds)->delete();
                Product::query()->whereIn('id', $productIds)->delete();
            }

            return ['orders' => $orderIds->count(), 'products' => $productIds->count()];
        });
    }

    /**
     * Membuat pesanan + item + riwayat tracking simulasi.
     *
     * @return array{orders: int, events: int, statuses: array<string, int>}
     */
    public function generateOrders(Shop $shop, int $days = 30, int $ordersCount = 42, ?Product $onlyProduct = null): array
    {
        $days = max(1, min(90, $days));
        $ordersCount = max(1, min(200, $ordersCount));

        $candidates = $this->sellableCandidates($shop, $onlyProduct);

        if ($candidates === []) {
            throw new RuntimeException($onlyProduct
                ? 'Produk #'.$onlyProduct->id.' tidak aktif atau bukan milik toko ini.'
                : 'Tidak ada produk aktif untuk disimulasikan. Sinkronkan produk terlebih dahulu.');
        }

        $now = now();
        $limit = $now->copy()->subMinute();
        $statuses = $this->statusPlan($ordersCount);
        $buyers = $this->buyers();
        $paymentMethods = ['ShopeePay', 'Bank Transfer (BCA)', 'Bank Transfer (Mandiri)', 'Kartu Kredit', 'COD', 'Alfamart'];
        $carriers = [
            ['name' => 'J&T Express', 'prefix' => 'JT'],
            ['name' => 'J&T Cargo', 'prefix' => 'JTC'],
            ['name' => 'SPX Express', 'prefix' => 'SPX'],
        ];
        $cancelReasons = [
            'Pembeli tidak jadi membeli',
            'Stok produk habis',
            'Alamat pengiriman tidak valid',
            'Pembayaran tidak berhasil',
        ];

        $createdOrders = 0;
        $createdEvents = 0;
        $createdShipments = 0;
        $shippedIndex = 0;

        DB::transaction(function () use (
            $shop,
            $candidates,
            $statuses,
            $buyers,
            $paymentMethods,
            $carriers,
            $cancelReasons,
            $days,
            $now,
            $limit,
            &$createdOrders,
            &$createdEvents,
            &$createdShipments,
            &$shippedIndex
        ) {
            $origin = ['city' => 'Jakarta Selatan', 'latitude' => -6.2615, 'longitude' => 106.8106];
            $tasikBuyerAssigned = false;

            foreach ($statuses as $status) {
                $buyer = ! $tasikBuyerAssigned ? $buyers[0] : $buyers[array_rand($buyers)];
                $destination = [
                    'city' => $buyer['city'],
                    'latitude' => $buyer['latitude'],
                    'longitude' => $buyer['longitude'],
                ];
                $created = $this->randomCreatedAt($status, $days, $now);

                $cancelledUnpaid = $status === 'CANCELLED' && random_int(1, 100) <= 40;
                $hasPay = $status !== 'UNPAID' && ! $cancelledUnpaid;
                $payTime = $hasPay
                    ? $this->notAfter($created->copy()->addMinutes(random_int(1, 20)), $limit)
                    : null;
                $shipBy = $payTime?->copy()->addDays(2);

                $carrier = $carriers[array_rand($carriers)];
                $needsTracking = in_array($status, ['SHIPPED', 'TO_CONFIRM_RECEIVE', 'COMPLETED', 'TO_RETURN', 'RETRY_SHIP'], true);
                $maybeTracking = in_array($status, ['READY_TO_SHIP', 'PROCESSED'], true) && random_int(1, 100) <= 50;
                $assignTracking = ($needsTracking || $maybeTracking) && $payTime !== null;

                $trackingNumber = null;
                $packageNumber = null;
                $logisticsStatus = null;
                $pickupDoneTime = null;
                $events = [];
                $updatedAt = $payTime ? $payTime->copy() : $created->copy();

                if ($assignTracking) {
                    if (! $tasikBuyerAssigned) {
                        $tasikBuyerAssigned = true;
                    }

                    $trackingNumber = $carrier['prefix'].random_int(100000000, 999999999).random_int(10, 99);
                    $packageNumber = 'PK'.random_int(100000000000, 999999999999);

                    $cursor = $payTime->copy();
                    $addEvent = function (string $eventStatus, string $description, CarbonInterface $time, array $place) use (&$events, &$cursor, &$updatedAt, $limit) {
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
                            'event_time' => $time,
                            'raw' => [
                                'simulated' => 1,
                                'logistics_status' => $eventStatus,
                                'description' => $description,
                                'location' => $place['city'],
                                'latitude' => $place['latitude'],
                                'longitude' => $place['longitude'],
                                'coordinate_source' => 'simulated',
                                'update_time' => $time->getTimestamp(),
                            ],
                        ];

                        $cursor = $time->toMutable();
                        $updatedAt = $time->toMutable();
                    };

                    $addEvent('LOGISTICS_REQUEST_CREATED', 'Pesanan diteruskan ke kurir. Nomor resi dibuat.', $payTime->copy()->addMinutes(random_int(5, 15)), $origin);
                    $addEvent('LOGISTICS_PICKUP_ARRANGE', 'Kurir dijadwalkan menjemput paket.', $payTime->copy()->addMinutes(random_int(40, 90)), $origin);

                    $pickupTime = $payTime->copy()->addHours(random_int(6, 20));

                    if ($status === 'RETRY_SHIP') {
                        $addEvent('LOGISTICS_PICKUP_FAILED', 'Kurir gagal menjemput paket. Penjemputan ulang akan dijadwalkan.', $pickupTime, $origin);
                    } elseif (in_array($status, ['READY_TO_SHIP', 'PROCESSED'], true)) {
                        // Masih menunggu penjemputan kurir.
                    } else {
                        $addEvent('LOGISTICS_PICKUP_DONE', 'Paket telah diambil kurir.', $pickupTime, $origin);
                        $pickupDoneTime = $this->notAfter($pickupTime, $limit);

                        $transitTime = $pickupTime->copy()->addHours(random_int(3, 8));
                        // Sebagian pesanan SHIPPED berhenti di PICKUP_DONE (Shipped), sebagian lanjut IN_TRANSIT.
                        $inTransit = $status !== 'SHIPPED' || ($shippedIndex++ % 2 === 0);

                        if ($inTransit) {
                            $addEvent('LOGISTICS_IN_TRANSIT', 'Paket dalam perjalanan ke alamat tujuan.', $transitTime, $origin);
                        }

                        if (in_array($status, ['TO_CONFIRM_RECEIVE', 'COMPLETED', 'TO_RETURN'], true)) {
                            $deliveryTime = $transitTime->copy()->addHours(random_int(6, 18));
                            $addEvent('LOGISTICS_DELIVERY_DONE', 'Paket telah diterima di alamat tujuan.', $deliveryTime, $destination);

                            if ($status === 'COMPLETED') {
                                $addEvent('LOGISTICS_DELIVERY_DONE', 'Pesanan selesai: pembeli mengonfirmasi penerimaan paket.', $deliveryTime->copy()->addHours(random_int(10, 36)), $destination);
                            }

                            if ($status === 'TO_RETURN') {
                                $returnTime = $deliveryTime->copy()->addHours(random_int(6, 24));
                                $addEvent('LOGISTICS_RETURN_INITIATED', 'Pembeli mengajukan pengembalian barang/refund.', $returnTime, $destination);

                                if (random_int(1, 100) <= 50) {
                                    $addEvent('LOGISTICS_RETURNING', 'Paket pengembalian sedang dikirim kembali ke penjual.', $returnTime->copy()->addHours(random_int(8, 24)), $origin);
                                }
                            }
                        }
                    }

                    $logisticsStatus = $events === [] ? null : $events[array_key_last($events)]['logistics_status'];
                }

                if ($status === 'CANCELLED') {
                    $updatedAt = $this->notAfter(($payTime ?? $created)->copy()->addHours(random_int(1, 8)), $limit);
                } elseif ($status === 'UNPAID' || ! $assignTracking) {
                    $updatedAt = $payTime ? $payTime->copy() : $created->copy();
                }

                // Item pesanan (1-2 produk, qty 1-2)
                $itemCount = random_int(1, 100) <= 68 ? 1 : 2;
                $pickedKeys = (array) array_rand($candidates, min($itemCount, count($candidates)));
                $items = [];
                $subtotal = 0.0;
                $quantityTotal = 0;

                foreach ($pickedKeys as $index) {
                    $candidate = $candidates[$index];
                    $product = $candidate['product'];
                    $variation = $candidate['variation'];

                    $quantity = random_int(1, 2);
                    $unitPrice = (float) $variation->price > 0 ? (float) $variation->price : (float) $product->price;
                    $lineTotal = $unitPrice * $quantity;

                    $variationMap = [];

                    foreach ((array) ($variation->options ?? []) as $option) {
                        if (is_array($option) && isset($option['name'], $option['value'])) {
                            $variationMap[(string) $option['name']] = (string) $option['value'];
                        }
                    }

                    $items[] = [
                        'shop_id' => $shop->id,
                        'external_item_id' => (string) $product->external_item_id,
                        'external_model_id' => (string) $variation->external_model_id,
                        'item_name' => $product->name,
                        'model_name' => $variation->isDefault() ? null : $variation->name,
                        'sku' => $variation->sku ?: $product->sku,
                        'variation' => $variationMap !== [] ? $variationMap : null,
                        'image_url' => $variation->image_url ?: $product->image_url,
                        'currency' => 'IDR',
                        'original_price' => (float) $variation->original_price > 0 ? (float) $variation->original_price : $unitPrice,
                        'unit_price' => $unitPrice,
                        'quantity' => $quantity,
                        'line_total' => $lineTotal,
                        'metadata' => ['simulated' => 1],
                    ];

                    $subtotal += $lineTotal;
                    $quantityTotal += $quantity;
                }

                $shippingFee = random_int(1, 100) <= 35 ? 0 : random_int(10000, 18000);
                $totalAmount = $subtotal + $shippingFee;

                $metadata = [
                    'simulated' => 1,
                    'simulation_note' => 'Pesanan simulasi lokal; bukan berasal dari Shopee Order API.',
                    'buyer_user_id' => random_int(1000000, 9999999),
                    'package_list' => $trackingNumber !== null ? [[
                        'package_number' => $packageNumber,
                        'logistics_status' => $logisticsStatus,
                        'shipping_carrier' => $carrier['name'],
                        'tracking_number' => $trackingNumber,
                    ]] : [],
                ];

                if ($status === 'CANCELLED') {
                    $metadata['cancel_reason'] = $cancelReasons[array_rand($cancelReasons)];
                }

                if (random_int(1, 100) <= 25) {
                    $metadata['message_to_seller'] = 'Tolong dikemas aman ya kak, terima kasih.';
                }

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
                    'payment_method' => $paymentMethods[array_rand($paymentMethods)],
                    'shipping_carrier' => $trackingNumber !== null ? $carrier['name'] : null,
                    'tracking_number' => $trackingNumber,
                    'package_number' => $packageNumber,
                    'fulfillment_status' => null,
                    'logistics_status' => $logisticsStatus,
                    'items_count' => count($items),
                    'items_quantity' => $quantityTotal,
                    'recipient' => [
                        'name' => $buyer['name'],
                        'phone' => $buyer['phone'],
                        'full_address' => $buyer['address'],
                        'city' => $buyer['city'],
                        'state' => $buyer['province'],
                        'zipcode' => $buyer['zipcode'],
                        'district' => $buyer['district'],
                    ],
                    'metadata' => $metadata,
                    'order_created_at' => $created,
                    'order_updated_at' => $updatedAt,
                    'pay_time' => $payTime,
                    'ship_by_date' => $shipBy,
                    'pickup_done_time' => $pickupDoneTime,
                    'synced_at' => $now,
                ]);

                $order->items()->createMany($items);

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
     * Ringkasan data simulasi milik user untuk banner UI.
     *
     * @return array{orders: int, products: int}|null
     */
    public static function noticeForUser(int $userId): ?array
    {
        $orders = Order::query()
            ->where('user_id', $userId)
            ->where('metadata->simulated', 1)
            ->count();

        if ($orders === 0) {
            return null;
        }

        $products = Product::query()
            ->where('user_id', $userId)
            ->where('metadata->simulated', 1)
            ->count();

        return ['orders' => $orders, 'products' => $products];
    }

    /**
     * @return list<array{product: Product, variation: ProductVariation}>
     */
    private function sellableCandidates(Shop $shop, ?Product $onlyProduct = null): array
    {
        $products = Product::query()
            ->where('shop_id', $shop->id)
            ->where('status', Product::STATUS_ACTIVE)
            ->when($onlyProduct, fn ($query) => $query->where('id', $onlyProduct->id))
            ->with('variations')
            ->orderBy('id')
            ->get();

        $candidates = [];

        foreach ($products as $product) {
            $real = $product->variations->filter(fn (ProductVariation $variation) => ! $variation->isDefault());
            $variations = $real->isNotEmpty() ? $real : $product->variations;

            foreach ($variations as $variation) {
                $candidates[] = ['product' => $product, 'variation' => $variation];
            }
        }

        return $candidates;
    }

    /**
     * @return list<string>
     */
    private function statusPlan(int $count): array
    {
        $weights = [
            'COMPLETED' => 16,
            'TO_CONFIRM_RECEIVE' => 3,
            'SHIPPED' => 4,
            'READY_TO_SHIP' => 6,
            'PROCESSED' => 2,
            'UNPAID' => 4,
            'CANCELLED' => 4,
            'TO_RETURN' => 2,
            'RETRY_SHIP' => 1,
        ];

        $totalWeight = array_sum($weights);
        $plan = [];

        foreach ($weights as $status => $weight) {
            $n = (int) floor($count * $weight / $totalWeight);

            if ($count >= count($weights) && $n === 0) {
                $n = 1;
            }

            $plan = array_merge($plan, array_fill(0, $n, $status));
        }

        while (count($plan) < $count) {
            $plan[] = 'COMPLETED';
        }

        $plan = array_slice($plan, 0, $count);
        shuffle($plan);

        return $plan;
    }

    /**
     * Sebaran tanggal dibuat pesanan per status dalam rentang `$days` hari.
     */
    private function randomCreatedAt(string $status, int $days, CarbonInterface $now): CarbonInterface
    {
        [$minFraction, $maxFraction] = match ($status) {
            'COMPLETED' => [0.28, 1.0],
            'TO_RETURN' => [0.2, 0.8],
            'TO_CONFIRM_RECEIVE' => [0.12, 0.35],
            'SHIPPED' => [0.03, 0.15],
            'CANCELLED' => [0.0, 0.22],
            'UNPAID' => [0.0, 0.06],
            'READY_TO_SHIP', 'PROCESSED', 'RETRY_SHIP' => [0.0, 0.08],
            default => [0.0, 0.5],
        };

        $maxAgo = max(0, $days - 1);
        $minAgo = (int) floor($minFraction * $days);
        $maxAgoCalc = min($maxAgo, max($minAgo, (int) ceil($maxFraction * $days) - 1));
        $minAgo = min($minAgo, $maxAgoCalc);
        $agoDays = random_int($minAgo, $maxAgoCalc);

        $created = $now->copy()->subDays($agoDays)->subHours(random_int(0, 6))->subMinutes(random_int(0, 59));
        $floor = $now->copy()->subDays($days)->startOfDay();

        if ($created->lt($floor)) {
            $created = $floor->copy()->addMinutes(random_int(30, 360));
        }

        if ($created->gte($now)) {
            $created = $now->copy()->subMinutes(random_int(10, 90));
        }

        return $created;
    }

    private function notAfter(CarbonInterface $time, CarbonInterface $limit): CarbonInterface
    {
        $immutable = CarbonImmutable::instance($time);

        return ($immutable->gt($limit) ? CarbonImmutable::instance($limit) : $immutable)->toMutable();
    }

    /**
     * @return list<array{username: string, name: string, phone: string, address: string, city: string, province: string, zipcode: string, district: string}>
     */
    private function buyers(): array
    {
        $firstNames = ['Budi', 'Siti', 'Agus', 'Dewi', 'Rizky', 'Putri', 'Andi', 'Nadia', 'Fajar', 'Intan', 'Bayu', 'Sari', 'Dimas', 'Ayu', 'Hendra', 'Laras'];
        $lastNames = ['Santoso', 'Wijaya', 'Pratama', 'Lestari', 'Nugroho', 'Saputra', 'Hidayat', 'Permata', 'Kurniawan', 'Maharani'];
        $cities = [
            ['city' => 'Jakarta Selatan', 'province' => 'DKI Jakarta', 'zipcode' => '12190', 'district' => 'Kebayoran Baru', 'latitude' => -6.2615, 'longitude' => 106.8106],
            ['city' => 'Bandung', 'province' => 'Jawa Barat', 'zipcode' => '40115', 'district' => 'Sumur Bandung', 'latitude' => -6.9175, 'longitude' => 107.6191],
            ['city' => 'Surabaya', 'province' => 'Jawa Timur', 'zipcode' => '60271', 'district' => 'Genteng', 'latitude' => -7.2575, 'longitude' => 112.7521],
            ['city' => 'Semarang', 'province' => 'Jawa Tengah', 'zipcode' => '50131', 'district' => 'Semarang Tengah', 'latitude' => -6.9932, 'longitude' => 110.4203],
            ['city' => 'Yogyakarta', 'province' => 'DI Yogyakarta', 'zipcode' => '55223', 'district' => 'Gondokusuman', 'latitude' => -7.7956, 'longitude' => 110.3695],
            ['city' => 'Medan', 'province' => 'Sumatera Utara', 'zipcode' => '20112', 'district' => 'Medan Baru', 'latitude' => 3.5952, 'longitude' => 98.6722],
            ['city' => 'Makassar', 'province' => 'Sulawesi Selatan', 'zipcode' => '90111', 'district' => 'Ujung Pandang', 'latitude' => -5.1477, 'longitude' => 119.4327],
            ['city' => 'Denpasar', 'province' => 'Bali', 'zipcode' => '80235', 'district' => 'Denpasar Barat', 'latitude' => -8.6705, 'longitude' => 115.2126],
            ['city' => 'Tangerang', 'province' => 'Banten', 'zipcode' => '15138', 'district' => 'Cibodas', 'latitude' => -6.1781, 'longitude' => 106.6300],
            ['city' => 'Bekasi', 'province' => 'Jawa Barat', 'zipcode' => '17148', 'district' => 'Bekasi Barat', 'latitude' => -6.2383, 'longitude' => 106.9756],
            ['city' => 'Palembang', 'province' => 'Sumatera Selatan', 'zipcode' => '30126', 'district' => 'Ilir Barat I', 'latitude' => -2.9761, 'longitude' => 104.7754],
            ['city' => 'Malang', 'province' => 'Jawa Timur', 'zipcode' => '65119', 'district' => 'Klojen', 'latitude' => -7.9666, 'longitude' => 112.6326],
        ];
        $streets = ['Jl. Merdeka', 'Jl. Sudirman', 'Jl. Diponegoro', 'Jl. Ahmad Yani', 'Jl. Gatot Subroto', 'Jl. Melati', 'Jl. Kenanga', 'Jl. Mangga', 'Jl. Cendana', 'Jl. Anggrek'];

        $buyers = [[
            'username' => 'particle.buyer',
            'name' => 'Particle (Pembeli Tasikmalaya)',
            'phone' => '081234567890',
            'address' => 'Jl. Sutisna Senjaya No. 10, RT 002/RW 005, Kel. Empangsari, Kec. Tawang',
            'city' => 'Tasikmalaya',
            'province' => 'Jawa Barat',
            'zipcode' => '46131',
            'district' => 'Tawang',
            'latitude' => -7.3274,
            'longitude' => 108.2207,
        ]];

        for ($i = 0; $i < 24; $i++) {
            $first = $firstNames[$i % count($firstNames)];
            $last = $lastNames[($i * 3) % count($lastNames)];
            $location = $cities[$i % count($cities)];
            $street = $streets[($i * 7) % count($streets)];
            $number = random_int(1, 220);

            $buyers[] = [
                'username' => strtolower($first.'.'.$last).random_int(10, 999),
                'name' => $first.' '.$last,
                'phone' => '08'.random_int(1000000000, 9999999999),
                'address' => $street.' No. '.$number.', RT 00'.random_int(1, 9).'/RW 00'.random_int(1, 9).', Kel. '.$location['district'],
                'city' => $location['city'],
                'province' => $location['province'],
                'zipcode' => $location['zipcode'],
                'district' => $location['district'],
                'latitude' => $location['latitude'],
                'longitude' => $location['longitude'],
            ];
        }

        return $buyers;
    }
}
