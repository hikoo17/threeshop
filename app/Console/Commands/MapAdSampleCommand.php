<?php

namespace App\Console\Commands;

use App\Models\Marketplace;
use App\Models\MarketplaceConnection;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Shipment;
use App\Models\ShipmentLocation;
use App\Models\ShipmentTrackingEvent;
use App\Models\Shop;
use App\Models\User;
use App\Services\Logistics\ShipmentNormalizationService;
use App\Support\OrderStatus;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * Contoh shipment TikTok Shop & Lazada untuk tampilan Logistics Map
 * (kebutuhan demo/iklan). Semua data ditandai metadata.simulated = true
 * dan source = map_ad_sample; tidak memanggil API marketplace.
 *
 * Hapus dengan: php artisan tutax:map-samples --clear
 */
class MapAdSampleCommand extends Command
{
    protected $signature = 'tutax:map-samples
        {--clear : Hapus semua contoh shipment TikTok & Lazada}
        {--user= : ID atau email user pemilik data (default: demo@tutax.test)}';

    protected $description = 'Buat contoh shipment TikTok Shop & Lazada untuk tampilan peta (demo/iklan)';

    /** @var array<string, array{0: float, 1: float}> */
    private const CITIES = [
        'Jakarta' => [-6.2088, 106.8456],
        'Balikpapan' => [-1.2379, 116.8529],
        'Banjarmasin' => [-3.3186, 114.5944],
        'Manado' => [1.4748, 124.8421],
        'Kupang' => [-10.1772, 123.6070],
        'Jayapura' => [-2.5916, 140.6690],
        'Pontianak' => [-0.0263, 109.3425],
        'Padang' => [-0.9471, 100.4172],
        'Pekanbaru' => [0.5071, 101.4478],
        'Bandar Lampung' => [-5.3971, 105.2668],
        'Samarinda' => [-0.4948, 117.1436],
    ];

    /** @var list<array{marketplace: string, destination: string, scenario: string, product: string, poster: string}> */
    private const SAMPLES = [
        ['marketplace' => 'tiktok', 'destination' => 'Balikpapan', 'scenario' => 'in_transit', 'product' => 'Sepatu Running Pria', 'poster' => '/demo/posters/sim-item-9001.jpg'],
        ['marketplace' => 'tiktok', 'destination' => 'Banjarmasin', 'scenario' => 'delivered', 'product' => 'Kaos Oversize Cotton', 'poster' => '/demo/posters/sim-item-9002.jpg'],
        ['marketplace' => 'tiktok', 'destination' => 'Jakarta', 'scenario' => 'awaiting', 'product' => 'Tas Selempang Kanvas', 'poster' => '/demo/posters/sim-item-9008.jpg'],
        ['marketplace' => 'tiktok', 'destination' => 'Manado', 'scenario' => 'in_transit', 'product' => 'Jaket Windbreaker', 'poster' => '/demo/posters/sim-item-9004.jpg'],
        ['marketplace' => 'tiktok', 'destination' => 'Kupang', 'scenario' => 'delivered', 'product' => 'Topi Baseball Twill', 'poster' => '/demo/posters/sim-item-9003.jpg'],
        ['marketplace' => 'tiktok', 'destination' => 'Jayapura', 'scenario' => 'return', 'product' => 'Hoodie Basic Fleece', 'poster' => '/demo/posters/sim-item-9005.jpg'],
        ['marketplace' => 'lazada', 'destination' => 'Pontianak', 'scenario' => 'in_transit', 'product' => 'Tumbler Stainless 500ml', 'poster' => '/demo/posters/sim-item-9006.jpg'],
        ['marketplace' => 'lazada', 'destination' => 'Padang', 'scenario' => 'delivered', 'product' => 'Pouch HP Waterproof', 'poster' => '/demo/posters/sim-item-9007.jpg'],
        ['marketplace' => 'lazada', 'destination' => 'Jakarta', 'scenario' => 'awaiting', 'product' => 'Gelas Keramik Motif', 'poster' => '/demo/posters/sim-item-9009.jpg'],
        ['marketplace' => 'lazada', 'destination' => 'Pekanbaru', 'scenario' => 'in_transit', 'product' => 'Botol Minum Sport', 'poster' => '/demo/posters/sim-item-9010.jpg'],
        ['marketplace' => 'lazada', 'destination' => 'Bandar Lampung', 'scenario' => 'delivered', 'product' => 'Payung Lipat Anti UV', 'poster' => '/demo/posters/sim-item-9011.jpg'],
        ['marketplace' => 'lazada', 'destination' => 'Samarinda', 'scenario' => 'problem', 'product' => 'Sandal Comfort Pria', 'poster' => '/demo/posters/sim-item-9012.jpg'],
    ];

    public function handle(ShipmentNormalizationService $normalization): int
    {
        $user = $this->resolveUser();

        if (! $user) {
            $this->error('User tidak ditemukan. Gunakan --user=ID atau --user=email.');

            return self::FAILURE;
        }

        if ($this->option('clear')) {
            $deleted = $this->clearSamples($user);

            $this->info('Contoh shipment TikTok & Lazada dihapus ('.$deleted.' order contoh).');

            return self::SUCCESS;
        }

        if (app()->environment('production')) {
            $this->error('Data contoh hanya boleh dibuat di environment non-production.');

            return self::FAILURE;
        }

        $this->clearSamples($user, keepShops: true);

        $shops = [
            'tiktok' => $this->ensureShop($user, 'tiktok', 'TikTok Shop', 'TikTok Shop (Contoh Iklan)'),
            'lazada' => $this->ensureShop($user, 'lazada', 'Lazada', 'Lazada (Contoh Iklan)'),
        ];

        $now = Carbon::now();
        $created = 0;

        foreach (self::SAMPLES as $index => $sample) {
            $shop = $shops[$sample['marketplace']];
            $this->createSample($shop, $sample, $index, $now, $normalization);
            $created++;
        }

        $this->info('Contoh shipment dibuat: '.$created.' shipment (6 TikTok Shop + 6 Lazada) untuk user '.$user->email.'.');
        $this->line('Semua ditandai metadata.simulated = true (source: map_ad_sample). Hapus dengan: php artisan tutax:map-samples --clear');

        return self::SUCCESS;
    }

    private function resolveUser(): ?User
    {
        $value = trim((string) $this->option('user'));

        if ($value !== '') {
            $query = User::query();
            $user = ctype_digit($value) ? $query->find((int) $value) : $query->where('email', $value)->first();

            if ($user) {
                return $user;
            }
        }

        return User::query()->where('email', 'demo@tutax.test')->first()
            ?? User::query()->orderBy('id')->first();
    }

    private function clearSamples(User $user, bool $keepShops = false): int
    {
        $orders = Order::query()
            ->where('user_id', $user->id)
            ->where('metadata->source', 'map_ad_sample');

        $count = (clone $orders)->count();
        $orders->delete();

        if (! $keepShops) {
            Shop::query()
                ->where('user_id', $user->id)
                ->where('metadata->source', 'map_ad_sample')
                ->delete();

            MarketplaceConnection::query()
                ->where('user_id', $user->id)
                ->where('metadata->source', 'map_ad_sample')
                ->delete();
        }

        return $count;
    }

    private function ensureShop(User $user, string $code, string $marketplaceName, string $shopName): Shop
    {
        $marketplace = Marketplace::query()->firstOrCreate(
            ['code' => $code],
            ['name' => $marketplaceName, 'is_active' => true],
        );

        $connection = MarketplaceConnection::query()->firstOrCreate(
            [
                'user_id' => $user->id,
                'marketplace_id' => $marketplace->id,
                'external_account_id' => 'ads-demo-'.$code,
            ],
            [
                'name' => $shopName,
                'account_type' => 'shop',
                'status' => MarketplaceConnection::STATUS_CONNECTED,
                'is_mock' => true,
                'metadata' => ['simulated' => true, 'source' => 'map_ad_sample'],
            ],
        );

        return Shop::query()->firstOrCreate(
            [
                'marketplace_id' => $marketplace->id,
                'external_shop_id' => 'ADS-DEMO-'.strtoupper($code),
            ],
            [
                'user_id' => $user->id,
                'marketplace_connection_id' => $connection->id,
                'name' => $shopName,
                'region' => 'ID',
                'currency' => 'IDR',
                'status' => Shop::STATUS_CONNECTED,
                'is_mock' => true,
                'metadata' => ['simulated' => true, 'source' => 'map_ad_sample'],
            ],
        );
    }

    /**
     * @param  array{marketplace: string, destination: string, scenario: string, product: string, poster: string}  $sample
     */
    private function createSample(Shop $shop, array $sample, int $index, Carbon $now, ShipmentNormalizationService $normalization): void
    {
        $marketplace = $shop->marketplace;
        $code = (string) $marketplace?->code;
        $isTikTok = $code === 'tiktok';
        $scenario = $sample['scenario'];
        $destination = $sample['destination'];
        $origin = 'Jakarta';

        $rawStatus = match (true) {
            $isTikTok && $scenario === 'in_transit' => 'FULFILLING',
            $isTikTok && $scenario === 'delivered' => 'DELIVERED',
            $isTikTok && $scenario === 'awaiting' => 'TO_FULFILL',
            $isTikTok && $scenario === 'return' => 'RETURNING',
            ! $isTikTok && $scenario === 'in_transit' => 'IN_TRANSIT',
            ! $isTikTok && $scenario === 'delivered' => 'DELIVERED',
            ! $isTikTok && $scenario === 'awaiting' => 'PENDING',
            ! $isTikTok && $scenario === 'problem' => 'DELIVERY_FAILED',
            default => 'IN_TRANSIT',
        };

        $orderStatus = match ($scenario) {
            'awaiting' => 'READY_TO_SHIP',
            'delivered' => 'COMPLETED',
            'return' => 'TO_RETURN',
            'problem' => 'SHIPPED',
            default => 'SHIPPED',
        };

        $normalized = $normalization->normalize($rawStatus, $orderStatus);
        $carrier = $isTikTok ? 'TikTok Shipping' : 'Lazada Express';
        $externalId = 'ADS-'.strtoupper($code).'-'.str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT).'-'.$now->format('Hi');
        $trackingNumber = ($isTikTok ? 'TTADS' : 'LZADS').$now->format('ymd').random_int(100000, 999999);
        $createdAt = $now->copy()->subDays(2 + ($index % 4))->subHours(2);
        $shipByDate = $scenario === 'problem' ? $now->copy()->subDay() : $now->copy()->addDay();

        $order = Order::query()->create([
            'user_id' => $shop->user_id,
            'marketplace_id' => $shop->marketplace_id,
            'shop_id' => $shop->id,
            'external_order_id' => $externalId,
            'status' => $orderStatus,
            'status_group' => OrderStatus::group($orderStatus),
            'buyer_username' => 'pembeli_'.$code.'_'.($index + 1),
            'currency' => 'IDR',
            'total_amount' => 145000 + ($index * 12500),
            'shipping_fee' => 18000,
            'actual_shipping_fee' => 16500,
            'actual_shipping_fee_confirmed' => true,
            'payment_method' => $isTikTok ? 'TikTok Pay' : 'Lazada Wallet',
            'shipping_carrier' => $carrier,
            'tracking_number' => $trackingNumber,
            'package_number' => 'PKG-ADS-'.strtoupper($code).'-'.($index + 1),
            'fulfillment_status' => 'sample',
            'logistics_status' => $rawStatus,
            'items_count' => 1,
            'items_quantity' => 1 + ($index % 2),
            'recipient' => [
                'name' => 'Pembeli Contoh '.($index + 1),
                'address' => 'Jl. Contoh Iklan No. '.($index + 1).', '.$destination,
                'city' => $destination,
                'state' => '-',
                'zipcode' => '00000',
            ],
            'metadata' => [
                'simulated' => true,
                'source' => 'map_ad_sample',
                'advertising_sample' => true,
                'note' => 'Contoh data untuk tampilan peta/iklan; bukan pesanan marketplace nyata.',
            ],
            'order_created_at' => $createdAt,
            'order_updated_at' => $now->copy()->subHours(1 + ($index % 5)),
            'pay_time' => $createdAt->copy()->addMinutes(12),
            'ship_by_date' => $shipByDate,
            'synced_at' => $now,
        ]);

        OrderItem::query()->create([
            'order_id' => $order->id,
            'shop_id' => $shop->id,
            'external_item_id' => 'ADS-ITEM-'.strtoupper($code).'-'.($index + 1),
            'external_model_id' => '0',
            'item_name' => $sample['product'],
            'sku' => strtoupper($code).'-ADS-'.($index + 1),
            'currency' => 'IDR',
            'original_price' => 120000,
            'unit_price' => 120000,
            'quantity' => 1,
            'line_total' => 120000,
            'image_url' => $sample['poster'],
            'metadata' => ['simulated' => true, 'source' => 'map_ad_sample'],
        ]);

        $checkpoints = $this->checkpointsFor($scenario, $origin, $destination, $carrier);

        $shipment = Shipment::query()->create([
            'user_id' => $shop->user_id,
            'order_id' => $order->id,
            'shop_id' => $shop->id,
            'marketplace_id' => $shop->marketplace_id,
            'external_order_id' => $externalId,
            'tracking_number' => $trackingNumber,
            'carrier' => $carrier,
            'status_raw' => $rawStatus,
            'status_normalized' => $normalized['status'],
            'status_label' => $normalized['label'],
            'marker_color' => $normalized['color'],
            'last_event_at' => $now->copy()->subHours(1 + ($index % 5)),
            'delivered_at' => $scenario === 'delivered' ? $now->copy()->subHours(2) : null,
            'ship_by_date' => $shipByDate,
            'is_return' => $scenario === 'return',
            'metadata' => [
                'simulated' => true,
                'source' => 'map_ad_sample',
                'advertising_sample' => true,
                'scenario' => $scenario,
            ],
        ]);

        $lastLocation = null;
        $lastEvent = null;
        $eventCount = count($checkpoints);

        foreach ($checkpoints as $eventIndex => $checkpoint) {
            $eventTime = $now->copy()->subHours(($eventCount - $eventIndex) * 5 + ($index % 3));

            $event = ShipmentTrackingEvent::query()->create([
                'shipment_id' => $shipment->id,
                'order_id' => $order->id,
                'shop_id' => $shop->id,
                'status_raw' => $checkpoint['raw_status'],
                'status_normalized' => $normalization->normalize($checkpoint['raw_status'], $orderStatus)['status'],
                'description' => $checkpoint['description'],
                'location_name' => $checkpoint['city'],
                'event_time' => $eventTime,
                'event_hash' => sha1($shipment->id.'|'.$eventIndex.'|'.$checkpoint['city']),
                'raw' => [
                    'simulated' => true,
                    'source' => 'map_ad_sample',
                    'location' => $checkpoint['city'],
                    'latitude' => self::CITIES[$checkpoint['city']][0],
                    'longitude' => self::CITIES[$checkpoint['city']][1],
                    'coordinate_source' => 'simulated',
                ],
            ]);

            [$lat, $lng] = self::CITIES[$checkpoint['city']];

            $location = ShipmentLocation::query()->create([
                'shipment_id' => $shipment->id,
                'shipment_tracking_event_id' => $event->id,
                'name' => $checkpoint['city'],
                'query' => strtolower($checkpoint['city']),
                'latitude' => $lat + (random_int(-8, 8) / 1000),
                'longitude' => $lng + (random_int(-8, 8) / 1000),
                'source' => 'simulated',
                'display_name' => $checkpoint['city'].', Indonesia (contoh iklan)',
                'metadata' => ['simulated' => true, 'source' => 'map_ad_sample'],
            ]);

            $lastLocation = $location;
            $lastEvent = $event;
        }

        if ($lastLocation && $lastEvent) {
            $shipment->forceFill([
                'last_location_id' => $lastLocation->id,
                'last_location_name' => $lastLocation->name,
                'last_event_at' => $lastEvent->event_time,
            ])->save();
        }
    }

    /**
     * @return list<array{raw_status: string, description: string, city: string}>
     */
    private function checkpointsFor(string $scenario, string $origin, string $destination, string $carrier): array
    {
        if ($scenario === 'awaiting') {
            return [[
                'raw_status' => 'LOGISTICS_PENDING_ARRANGE',
                'description' => 'Paket menunggu dijemput kurir di gudang penjual.',
                'city' => $origin,
            ]];
        }

        $pickup = [
            'raw_status' => 'LOGISTICS_PICKUP_DONE',
            'description' => 'Paket dijemput kurir '.$carrier.'.',
            'city' => $origin,
        ];

        $destinationEvent = match ($scenario) {
            'delivered' => [
                'raw_status' => 'LOGISTICS_DELIVERY_DONE',
                'description' => 'Paket berhasil diterima pembeli di '.$destination.'.',
                'city' => $destination,
            ],
            'return' => [
                'raw_status' => 'LOGISTICS_RETURN_INITIATED',
                'description' => 'Pembeli mengajukan pengembalian paket di '.$destination.'.',
                'city' => $destination,
            ],
            'problem' => [
                'raw_status' => 'LOGISTICS_DELIVERY_FAILED',
                'description' => 'Percobaan pengiriman gagal — pembeli tidak di tempat.',
                'city' => $destination,
            ],
            default => [
                'raw_status' => 'LOGISTICS_IN_TRANSIT',
                'description' => 'Paket dalam perjalanan menuju '.$destination.'.',
                'city' => $destination,
            ],
        };

        return [$pickup, $destinationEvent];
    }
}
