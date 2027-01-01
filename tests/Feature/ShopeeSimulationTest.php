<?php

namespace Tests\Feature;

use App\Models\Marketplace;
use App\Models\MarketplaceConnection;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderTrackingEvent;
use App\Models\Product;
use App\Models\ProductVariation;
use App\Models\Shop;
use App\Models\User;
use App\Services\Demo\ShopeeSimulationService;
use App\Support\OrderStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ShopeeSimulationTest extends TestCase
{
    use RefreshDatabase;

    private function makeShop(User $user, string $externalShopId = '228073390'): Shop
    {
        $marketplace = Marketplace::query()->firstOrCreate(['code' => 'shopee'], ['name' => 'Shopee']);

        $connection = MarketplaceConnection::query()->create([
            'user_id' => $user->id,
            'marketplace_id' => $marketplace->id,
            'name' => 'Sandbox Shop',
            'external_account_id' => 'acc-'.$externalShopId,
            'account_type' => 'shop',
            'status' => 'connected',
            'is_mock' => false,
        ]);

        return Shop::query()->create([
            'user_id' => $user->id,
            'marketplace_id' => $marketplace->id,
            'marketplace_connection_id' => $connection->id,
            'external_shop_id' => $externalShopId,
            'name' => 'Sandbox Shop',
            'region' => 'ID',
            'currency' => 'IDR',
            'status' => 'connected',
            'is_mock' => false,
        ]);
    }

    public function test_simulation_generates_full_flow_and_can_be_cleared(): void
    {
        $user = User::factory()->create();
        $shop = $this->makeShop($user);

        // Produk nyata (hasil sync API) tidak boleh ikut terhapus saat simulasi dibersihkan.
        $realProduct = Product::query()->create([
            'user_id' => $user->id,
            'marketplace_id' => $shop->marketplace_id,
            'shop_id' => $shop->id,
            'external_item_id' => '846087128',
            'name' => 'Tumbler Stainless 500ml',
            'sku' => 'TUMBLER-500',
            'currency' => 'IDR',
            'price' => 89000,
            'original_price' => 89000,
            'stock_available' => 12,
            'has_model' => false,
            'status' => Product::STATUS_ACTIVE,
            'raw_status' => 'NORMAL',
            'metadata' => ['source' => 'shopee'],
        ]);

        ProductVariation::query()->create([
            'product_id' => $realProduct->id,
            'shop_id' => $shop->id,
            'external_model_id' => '0',
            'name' => 'Default',
            'sku' => 'TUMBLER-500',
            'price' => 89000,
            'original_price' => 89000,
            'stock_available' => 12,
            'status' => 'NORMAL',
        ]);

        $service = app(ShopeeSimulationService::class);

        // Tanpa item Sandbox, seluruh katalog lokal (4 produk, 13 varian) dibuat sebagai simulasi.
        $local = $service->persistLocalProducts($shop, []);
        $this->assertSame(4, $local['products']);
        $this->assertSame(13, $local['variations']);

        $result = $service->generateOrders($shop, 30, 12);
        $this->assertSame(12, $result['orders']);
        $this->assertGreaterThan(0, $result['events']);

        $orders = Order::query()->where('shop_id', $shop->id)->get();
        $this->assertCount(12, $orders);

        foreach ($orders as $order) {
            $this->assertSame(OrderStatus::group($order->status), $order->status_group, 'status_group tidak sesuai untuk '.$order->status);
            $this->assertSame(1, (int) ($order->metadata['simulated'] ?? 0));
            $this->assertGreaterThan(0, $order->items()->count());
            $this->assertGreaterThan(0, (float) $order->total_amount);
            $this->assertNotEmpty($order->buyer_username);
            $this->assertNotEmpty($order->recipient['city'] ?? null);
            $this->assertTrue($order->order_created_at->lte(now()));
            $this->assertTrue($order->order_updated_at->lte(now()));
        }

        foreach ([
            'UNPAID', 'READY_TO_SHIP', 'PROCESSED', 'RETRY_SHIP', 'SHIPPED',
            'TO_CONFIRM_RECEIVE', 'COMPLETED', 'CANCELLED', 'TO_RETURN',
        ] as $status) {
            $this->assertTrue($orders->contains('status', $status), 'Status simulasi tidak ditemukan: '.$status);
        }

        // COMPLETED punya rangkaian event sampai DELIVERY_DONE.
        $completed = $orders->firstWhere('status', 'COMPLETED');
        $this->assertNotNull($completed);
        $this->assertSame('LOGISTICS_DELIVERY_DONE', $completed->logistics_status);
        $this->assertTrue($completed->trackingEvents()->where('logistics_status', 'LOGISTICS_DELIVERY_DONE')->exists());
        $this->assertGreaterThanOrEqual(5, $completed->trackingEvents()->count());

        // RETURN memakai status logistik RETURN_* (dipetakan ke Returned).
        $returned = $orders->firstWhere('status', 'TO_RETURN');
        $this->assertNotNull($returned);
        $this->assertStringStartsWith('LOGISTICS_RETURN', (string) $returned->logistics_status);

        // UNPAID tidak punya resi / event tracking.
        $unpaid = $orders->firstWhere('status', 'UNPAID');
        $this->assertNotNull($unpaid);
        $this->assertNull($unpaid->tracking_number);
        $this->assertNull($unpaid->pay_time);
        $this->assertSame(0, $unpaid->trackingEvents()->count());

        // Event tracking berurutan waktu dan tidak berada di masa depan.
        $times = $completed->trackingEvents()->orderBy('event_time')->pluck('event_time');
        $this->assertTrue($times->first()->lte($times->last()));
        $this->assertTrue($times->last()->lte(now()));

        // Banner mode simulasi mendeteksi data.
        $notice = ShopeeSimulationService::noticeForUser($user->id);
        $this->assertNotNull($notice);
        $this->assertSame(12, $notice['orders']);
        $this->assertSame(4, $notice['products']);

        // Produk lokal simulasi masuk hitungan stok varian (tidak dobel dengan stok induk).
        $simProduct = Product::query()->where('shop_id', $shop->id)->where('external_item_id', 'SIM-ITEM-9001')->firstOrFail();
        $this->assertTrue((bool) $simProduct->has_model);
        $this->assertSame(5, $simProduct->variations_count);
        $this->assertSame((int) $simProduct->variations()->sum('stock_available'), (int) $simProduct->stock_available);

        // Bersihkan simulasi: pesanan, event, item, dan produk simulasi hilang; produk nyata tetap.
        $cleared = $service->clearSimulated($shop);
        $this->assertSame(12, $cleared['orders']);
        $this->assertSame(4, $cleared['products']);
        $this->assertSame(0, Order::query()->where('shop_id', $shop->id)->count());
        $this->assertSame(0, OrderItem::query()->where('shop_id', $shop->id)->count());
        $this->assertSame(0, OrderTrackingEvent::query()->where('shop_id', $shop->id)->count());
        $this->assertDatabaseHas('products', ['id' => $realProduct->id, 'external_item_id' => '846087128']);
        $this->assertDatabaseHas('product_variations', ['product_id' => $realProduct->id, 'external_model_id' => '0']);
        $this->assertNull(ShopeeSimulationService::noticeForUser($user->id));
    }

    public function test_simulation_generates_route_checkpoints_and_shipments_for_map(): void
    {
        $user = User::factory()->create();
        $shop = $this->makeShop($user);
        $service = app(ShopeeSimulationService::class);

        $service->persistLocalProducts($shop, []);
        $service->generateOrders($shop, 30, 8);

        $trackedOrder = Order::query()
            ->where('shop_id', $shop->id)
            ->whereNotNull('tracking_number')
            ->whereHas('trackingEvents')
            ->firstOrFail();

        $event = $trackedOrder->trackingEvents()->firstOrFail();
        $this->assertNotEmpty($event->raw['location'] ?? null);
        $this->assertIsNumeric($event->raw['latitude'] ?? null);
        $this->assertIsNumeric($event->raw['longitude'] ?? null);
        $this->assertSame('simulated', $event->raw['coordinate_source'] ?? null);

        $this->assertDatabaseHas('shipments', ['order_id' => $trackedOrder->id]);
        $this->assertGreaterThan(0, \App\Models\ShipmentLocation::query()->where('source', 'simulated')->count());

        $map = app(\App\Services\Logistics\MapDataService::class)->mapData($user->id);
        $this->assertGreaterThan(0, $map['meta']['mapped']);
        $this->assertSame(0, $map['meta']['unlocated']);
    }

    public function test_simulation_is_isolated_per_shop_and_ignores_catalog_keys_present_in_sandbox(): void
    {
        $user = User::factory()->create();
        $shopA = $this->makeShop($user, '228073390');
        $shopB = $this->makeShop($user, '228073391');

        $service = app(ShopeeSimulationService::class);

        // Anggap 6 katalog Sandbox sudah ada -> hanya 4 produk lokal (kaos, topi, tas selempang, hoodie).
        $sandboxItems = [
            'tumbler_stainless' => '846087128',
            'termos_750' => '846087142',
            'totebag_kanvas' => '803965255',
            'pouch_hp' => '803965256',
            'gelas_keramik' => '803965257',
            'sneakers' => '803965258',
        ];

        $localA = $service->persistLocalProducts($shopA, $sandboxItems);
        $this->assertSame(4, $localA['products']);

        // Produk nyata untuk toko A (biasanya hasil sync) agar ada kandidat order.
        $realA = Product::query()->create([
            'user_id' => $user->id,
            'marketplace_id' => $shopA->marketplace_id,
            'shop_id' => $shopA->id,
            'external_item_id' => '846087128',
            'name' => 'Tumbler Nyata',
            'currency' => 'IDR',
            'price' => 89000,
            'original_price' => 89000,
            'stock_available' => 12,
            'status' => Product::STATUS_ACTIVE,
            'raw_status' => 'NORMAL',
            'metadata' => ['source' => 'shopee'],
        ]);
        ProductVariation::query()->create([
            'product_id' => $realA->id,
            'shop_id' => $shopA->id,
            'external_model_id' => '0',
            'name' => 'Default',
            'price' => 89000,
            'stock_available' => 12,
            'status' => 'NORMAL',
        ]);

        $resultA = $service->generateOrders($shopA, 30, 10);
        $this->assertSame(10, $resultA['orders']);

        // Toko B belum punya produk -> tidak boleh ikut terisi pesanan toko A.
        $this->assertSame(0, Order::query()->where('shop_id', $shopB->id)->count());
        $this->assertSame(10, Order::query()->where('shop_id', $shopA->id)->count());
        $this->assertSame(0, Product::query()->where('shop_id', $shopB->id)->count());

        // Pesanan toko A hanya memakai produk milik toko A.
        $productIdsA = Product::query()->where('shop_id', $shopA->id)->pluck('id')->all();
        $itemProductIds = OrderItem::query()->where('shop_id', $shopA->id)->pluck('external_item_id')->unique()->values()->all();
        $externalIdsA = Product::query()->whereIn('id', $productIdsA)->pluck('external_item_id')->all();
        $this->assertEmpty(array_diff($itemProductIds, $externalIdsA));

        // Toko B tanpa produk aktif harus menolak generate order.
        $this->expectException(\RuntimeException::class);
        $service->generateOrders($shopB, 30, 5);
    }
}
