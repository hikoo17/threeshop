<?php

namespace App\Console\Commands;

use App\Models\LogisticsReturn;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\ReturnTrackingEvent;
use App\Models\Shipment;
use App\Models\ShipmentLocation;
use App\Models\ShipmentTrackingEvent;
use App\Models\Shop;
use App\Services\Logistics\AlertDetectionService;
use App\Services\Logistics\ShipmentNormalizationService;
use App\Support\OrderStatus;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * Data demo khusus development untuk mencoba Logistics Command Center saat
 * marketplace belum memiliki pesanan dengan checkpoint lokasi.
 *
 * Semua data ditandai metadata.simulated = true & source = logistics_demo
 * (tidak pernah dianggap data produksi; tidak memanggil API marketplace).
 * Hapus dengan: php artisan tutax:logistics-demo --clear
 */
class LogisticsDemoCommand extends Command
{
    protected $signature = 'tutax:logistics-demo {--clear : Hapus semua data demo logistik} {--shop= : ID toko nyata tertentu}';

    protected $description = 'Buat data demo logistik (shipments, checkpoint, retur, alert) bertanda simulated untuk development';

    /** @var array<string, array{0: float, 1: float}> */
    private const CITIES = [
        'Jakarta' => [-6.2088, 106.8456],
        'Bekasi' => [-6.2383, 106.9756],
        'Bandung' => [-6.9175, 107.6191],
        'Cirebon' => [-6.7320, 108.5523],
        'Semarang' => [-6.9667, 110.4167],
        'Yogyakarta' => [-7.7956, 110.3695],
        'Surabaya' => [-7.2575, 112.7521],
        'Malang' => [-7.9666, 112.6326],
    ];

    public function handle(AlertDetectionService $alerts, ShipmentNormalizationService $normalization): int
    {
        if ($this->option('clear')) {
            $deleted = Order::query()->where('metadata->source', 'logistics_demo')->delete();

            $this->info('Data demo logistik dihapus ('.$deleted.' order demo).');

            return self::SUCCESS;
        }

        if (app()->environment('production')) {
            $this->error('Data demo hanya boleh dibuat di environment non-production.');

            return self::FAILURE;
        }

        $shops = Shop::query()
            ->with('marketplace')
            ->where('is_mock', false)
            ->where('status', '!=', Shop::STATUS_DISCONNECTED)
            ->when($this->option('shop'), fn ($q) => $q->whereKey((int) $this->option('shop')))
            ->orderBy('id')
            ->get()
            ->filter(fn (Shop $shop) => in_array($shop->marketplace?->code, ['shopee', 'tiktok'], true))
            ->values();

        if ($shops->isEmpty()) {
            $this->error('Tidak ada toko nyata Shopee/TikTok aktif. Hubungkan toko terlebih dahulu.');

            return self::FAILURE;
        }

        // Bersihkan data demo lama agar idempotent.
        Order::query()->where('metadata->source', 'logistics_demo')->delete();

        $createdOrders = 0;
        $userId = (int) $shops->first()->user_id;

        foreach ($shops as $shopIndex => $shop) {
            $code = (string) $shop->marketplace?->code;
            $offsetDays = $shopIndex * 2;

            $createdOrders += $this->createScenario($shop, $code, 'transit', $offsetDays);
            $createdOrders += $this->createScenario($shop, $code, 'awaiting', $offsetDays);
            $createdOrders += $this->createScenario($shop, $code, 'delivered', $offsetDays);
            $createdOrders += $this->createScenario($shop, $code, 'problem', $offsetDays);
            $createdOrders += $this->createScenario($shop, $code, 'return', $offsetDays);
        }

        $alertCount = $alerts->evaluateUser($userId);

        $this->info('Data demo logistik dibuat: '.$createdOrders.' shipment simulasi untuk '.$shops->count().' toko, '.$alertCount.' alert baru.');
        $this->line('Semua data ditandai metadata.simulated = true (source: logistics_demo). Hapus dengan: php artisan tutax:logistics-demo --clear');

        return self::SUCCESS;
    }

    private function createScenario(Shop $shop, string $marketplace, string $scenario, int $offsetDays): int
    {
        $now = Carbon::now();
        $externalId = 'DEMO-LOGI-'.strtoupper($marketplace).'-'.$shop->id.'-'.strtoupper($scenario).'-'.$now->format('His');

        $isShopee = $marketplace === 'shopee';
        $rawStatus = match ($scenario) {
            'transit' => $isShopee ? 'LOGISTICS_IN_TRANSIT' : 'FULFILLING',
            'awaiting' => $isShopee ? 'LOGISTICS_PENDING_ARRANGE' : 'TO_FULFILL',
            'delivered' => $isShopee ? 'LOGISTICS_DELIVERY_DONE' : 'DELIVERED',
            'problem' => $isShopee ? 'LOGISTICS_DELIVERY_FAILED' : 'CANCELLED',
            'return' => $isShopee ? 'LOGISTICS_RETURNING' : 'CANCELLED',
            default => 'LOGISTICS_IN_TRANSIT',
        };

        $orderStatus = match ($scenario) {
            'transit' => 'SHIPPED',
            'awaiting' => 'READY_TO_SHIP',
            'delivered' => 'COMPLETED',
            'problem' => 'SHIPPED',
            'return' => 'TO_RETURN',
            default => 'SHIPPED',
        };

        $createdAt = $now->copy()->subDays($offsetDays + 3);
        $shipByDate = in_array($scenario, ['transit', 'problem'], true) ? $now->copy()->subDay() : $now->copy()->addDays(3);

        $normalized = (new ShipmentNormalizationService())->normalize($rawStatus, $orderStatus);

        $order = Order::query()->create([
            'user_id' => $shop->user_id,
            'marketplace_id' => $shop->marketplace_id,
            'shop_id' => $shop->id,
            'external_order_id' => $externalId,
            'status' => $orderStatus,
            'status_group' => OrderStatus::group($orderStatus),
            'buyer_username' => 'demo_buyer_'.$scenario,
            'currency' => 'IDR',
            'total_amount' => 150000 + random_int(0, 90000),
            'shipping_fee' => 15000,
            'payment_method' => 'Demo Transfer',
            'shipping_carrier' => $isShopee ? 'J&T Express (Demo)' : 'TikTok Shipping (Demo)',
            'tracking_number' => 'DEMO'.strtoupper(substr($scenario, 0, 3)).$shop->id.random_int(100000, 999999),
            'package_number' => 'PKG-DEMO-'.$shop->id.'-'.strtoupper($scenario),
            'fulfillment_status' => 'demo',
            'logistics_status' => $rawStatus,
            'items_count' => 1,
            'items_quantity' => random_int(1, 3),
            'recipient' => [
                'name' => 'Penerima Demo '.ucfirst($scenario),
                'address' => 'Jl. Demo Komersial No. 1',
                'city' => 'Jakarta',
                'zip' => '12345',
            ],
            'metadata' => [
                'simulated' => true,
                'source' => 'logistics_demo',
                'scenario' => $scenario,
            ],
            'order_created_at' => $createdAt,
            'order_updated_at' => $now->copy()->subHours(2 + $offsetDays * 12),
            'pay_time' => $createdAt->copy()->addMinutes(15),
            'ship_by_date' => $shipByDate,
            'synced_at' => now(),
        ]);

        OrderItem::query()->create([
            'order_id' => $order->id,
            'shop_id' => $shop->id,
            'external_item_id' => 'DEMO-ITEM-'.$shop->id,
            'external_model_id' => '0',
            'item_name' => 'Produk Demo '.ucfirst($scenario),
            'sku' => 'DEMO-SKU-'.strtoupper($scenario),
            'currency' => 'IDR',
            'original_price' => 100000,
            'unit_price' => 100000,
            'quantity' => 1,
            'line_total' => 100000,
            'metadata' => ['simulated' => true, 'source' => 'logistics_demo'],
        ]);

        $checkpoints = $this->checkpointsFor($scenario, $offsetDays);

        $shipment = Shipment::query()->create([
            'user_id' => $shop->user_id,
            'order_id' => $order->id,
            'shop_id' => $shop->id,
            'marketplace_id' => $shop->marketplace_id,
            'external_order_id' => $externalId,
            'tracking_number' => $order->tracking_number,
            'carrier' => $order->shipping_carrier,
            'status_raw' => $rawStatus,
            'status_normalized' => $normalized['status'],
            'status_label' => $normalized['label'],
            'marker_color' => $normalized['color'],
            'last_event_at' => $now->copy()->subHours(2),
            'delivered_at' => $scenario === 'delivered' ? $now->copy()->subHours(5) : null,
            'ship_by_date' => $shipByDate,
            'is_return' => $scenario === 'return',
            'metadata' => ['simulated' => true, 'source' => 'logistics_demo', 'scenario' => $scenario],
        ]);

        $lastLocation = null;
        $lastEvent = null;

        foreach ($checkpoints as $index => $checkpoint) {
            $eventTime = $now->copy()->subHours((count($checkpoints) - $index) * 6);

            $event = ShipmentTrackingEvent::query()->create([
                'shipment_id' => $shipment->id,
                'order_id' => $order->id,
                'shop_id' => $shop->id,
                'status_raw' => $checkpoint['raw_status'],
                'status_normalized' => $checkpoint['normalized'],
                'description' => $checkpoint['description'],
                'location_name' => $checkpoint['city'],
                'event_time' => $eventTime,
                'event_hash' => sha1($shipment->id.'|'.$index.'|'.$checkpoint['city']),
                'raw' => ['simulated' => true, 'source' => 'logistics_demo', 'location' => $checkpoint['city']],
            ]);

            [$lat, $lng] = self::CITIES[$checkpoint['city']];

            $location = ShipmentLocation::query()->create([
                'shipment_id' => $shipment->id,
                'shipment_tracking_event_id' => $event->id,
                'name' => $checkpoint['city'],
                'query' => strtolower($checkpoint['city']),
                'latitude' => $lat + (random_int(-8, 8) / 1000),
                'longitude' => $lng + (random_int(-8, 8) / 1000),
                'source' => 'estimated',
                'display_name' => $checkpoint['city'].', Indonesia (titik estimasi demo)',
                'metadata' => ['simulated' => true, 'source' => 'logistics_demo'],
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

        if ($scenario === 'return') {
            $this->createDemoReturn($shop, $order, $now->copy()->subHours(1));
        }

        return 1;
    }

    /**
     * @return list<array{raw_status: string, normalized: string, description: string, city: string}>
     */
    private function checkpointsFor(string $scenario, int $offsetDays): array
    {
        $rotations = [
            ['Jakarta', 'Cirebon', 'Semarang', 'Surabaya'],
            ['Jakarta', 'Bekasi', 'Bandung', 'Cirebon'],
            ['Bandung', 'Cirebon', 'Semarang', 'Yogyakarta'],
        ];

        $route = $rotations[$offsetDays % count($rotations)];

        return match ($scenario) {
            'awaiting' => [
                ['raw_status' => 'LOGISTICS_PENDING_ARRANGE', 'normalized' => 'awaiting', 'description' => 'Paket menunggu dijemput kurir di gudang penjual.', 'city' => $route[0]],
            ],
            'transit' => [
                ['raw_status' => 'LOGISTICS_PICKUP_DONE', 'normalized' => 'in_transit', 'description' => 'Paket dijemput kurir.', 'city' => $route[0]],
                ['raw_status' => 'LOGISTICS_IN_TRANSIT', 'normalized' => 'in_transit', 'description' => 'Paket tiba di sortir center.', 'city' => $route[1]],
                ['raw_status' => 'LOGISTICS_IN_TRANSIT', 'normalized' => 'in_transit', 'description' => 'Paket dalam perjalanan menuju kota tujuan.', 'city' => $route[2]],
            ],
            'delivered' => [
                ['raw_status' => 'LOGISTICS_PICKUP_DONE', 'normalized' => 'in_transit', 'description' => 'Paket dijemput kurir.', 'city' => $route[0]],
                ['raw_status' => 'LOGISTICS_IN_TRANSIT', 'normalized' => 'in_transit', 'description' => 'Paket transit di hub.', 'city' => $route[1]],
                ['raw_status' => 'LOGISTICS_DELIVERY_DONE', 'normalized' => 'delivered', 'description' => 'Paket berhasil diterima pembeli.', 'city' => $route[3]],
            ],
            'problem' => [
                ['raw_status' => 'LOGISTICS_PICKUP_DONE', 'normalized' => 'in_transit', 'description' => 'Paket dijemput kurir.', 'city' => $route[0]],
                ['raw_status' => 'LOGISTICS_DELIVERY_FAILED', 'normalized' => 'problem', 'description' => 'Percobaan pengiriman gagal — pembeli tidak di tempat.', 'city' => $route[1]],
            ],
            'return' => [
                ['raw_status' => 'LOGISTICS_IN_TRANSIT', 'normalized' => 'in_transit', 'description' => 'Paket terkirim ke pembeli.', 'city' => $route[0]],
                ['raw_status' => 'LOGISTICS_RETURNING', 'normalized' => 'return', 'description' => 'Paket retur dalam perjalanan kembali ke penjual.', 'city' => $route[1]],
            ],
            default => [],
        };
    }

    private function createDemoReturn(Shop $shop, Order $order, Carbon $updatedAt): void
    {
        $return = LogisticsReturn::query()->create([
            'user_id' => $shop->user_id,
            'order_id' => $order->id,
            'shop_id' => $shop->id,
            'marketplace_id' => $shop->marketplace_id,
            'return_id' => 'DEMO-RET-'.$order->id,
            'external_order_id' => $order->external_order_id,
            'tracking_number' => $order->tracking_number,
            'carrier' => $order->shipping_carrier,
            'status_raw' => 'RETURN_REQUESTED',
            'status_normalized' => 'return_requested',
            'status_label' => 'Return requested',
            'is_physical' => null,
            'source' => 'order_status',
            'is_returned' => false,
            'last_location_name' => 'Cirebon',
            'last_event_at' => $updatedAt,
            'metadata' => ['simulated' => true, 'source' => 'logistics_demo'],
        ]);

        [$lat, $lng] = self::CITIES['Cirebon'];

        ReturnTrackingEvent::query()->create([
            'logistics_return_id' => $return->id,
            'status_raw' => 'RETURN_REQUESTED',
            'status_normalized' => 'return_requested',
            'description' => 'Permintaan retur dibuat pembeli (data demo).',
            'location_name' => 'Cirebon',
            'latitude' => $lat,
            'longitude' => $lng,
            'location_source' => 'estimated',
            'event_time' => $updatedAt,
            'event_hash' => sha1($return->id.'|demo'),
            'raw' => ['simulated' => true, 'source' => 'logistics_demo'],
        ]);
    }
}
