<?php

namespace Tests\Feature;

use App\Models\Marketplace;
use App\Models\MarketplaceConnection;
use App\Models\OAuthToken;
use App\Models\Order;
use App\Models\OrderTrackingEvent;
use App\Models\Shipment;
use App\Models\Shop;
use App\Models\User;
use App\Services\Shopee\ShopeeOrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class RajaOngkirTrackingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
    }

    private function configureShopee(): void
    {
        config([
            'services.shopee.partner_id' => '12345',
            'services.shopee.partner_key' => 'test-partner-key',
            'services.shopee.api_base_url' => 'https://partner.shopeemobile.com',
            'services.shopee.mock_enabled' => false,
        ]);
    }

    private function configureRajaOngkir(array $overrides = []): void
    {
        config(array_merge([
            'logistics.rajaongkir.enabled' => true,
            'logistics.rajaongkir.key' => 'test-rajaongkir-key',
            'logistics.rajaongkir.base_url' => 'https://rajaongkir.komerce.id/api/v1',
            'logistics.rajaongkir.timeout' => 5,
            'logistics.rajaongkir.cache_ttl' => 1800,
            'logistics.rajaongkir.delivered_cache_ttl' => 21600,
            'logistics.rajaongkir.error_cache_ttl' => 300,
            'logistics.rajaongkir.daily_limit' => 150,
            'logistics.rajaongkir.min_interval_ms' => 0,
        ], $overrides));
    }

    private function makeShop(User $user, string $code = 'shopee', string $externalShopId = '228073390'): Shop
    {
        $marketplace = Marketplace::query()->firstOrCreate(['code' => $code], ['name' => $code === 'tiktok' ? 'TikTok Shop' : ucfirst($code)]);

        $connection = MarketplaceConnection::query()->create([
            'user_id' => $user->id,
            'marketplace_id' => $marketplace->id,
            'name' => 'Toko '.$externalShopId,
            'external_account_id' => 'acc-'.$externalShopId,
            'account_type' => 'shop',
            'status' => 'connected',
            'is_mock' => false,
        ]);

        $shop = Shop::query()->create([
            'user_id' => $user->id,
            'marketplace_id' => $marketplace->id,
            'marketplace_connection_id' => $connection->id,
            'external_shop_id' => $externalShopId,
            'name' => 'Toko '.$externalShopId,
            'region' => 'ID',
            'currency' => 'IDR',
            'status' => 'connected',
            'is_mock' => false,
            'shop_cipher' => $code === 'tiktok' ? 'cipher-'.$externalShopId : null,
        ]);

        OAuthToken::query()->create([
            'marketplace_connection_id' => $connection->id,
            'access_token' => 'test-access-token',
            'refresh_token' => 'test-refresh-token',
            'token_type' => 'Bearer',
            'access_token_expires_at' => now()->addHours(12),
            'refresh_token_expires_at' => now()->addDays(30),
        ]);

        return $shop;
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function makeOrder(User $user, Shop $shop, array $overrides = []): Order
    {
        $externalId = $overrides['external_order_id'] ?? ('ORDER-'.random_int(1000, 9999));

        return Order::query()->create(array_merge([
            'user_id' => $user->id,
            'marketplace_id' => $shop->marketplace_id,
            'shop_id' => $shop->id,
            'external_order_id' => $externalId,
            'status' => 'SHIPPED',
            'status_group' => 'shipping',
            'buyer_username' => 'pembeli_uji',
            'currency' => 'IDR',
            'total_amount' => 100000,
            'shipping_fee' => 15000,
            'actual_shipping_fee' => 12500,
            'actual_shipping_fee_confirmed' => true,
            'payment_method' => 'COD',
            'shipping_carrier' => 'JNE Reguler',
            'tracking_number' => 'JNE1234567890',
            'items_count' => 1,
            'items_quantity' => 1,
            'recipient' => ['name' => 'Pembeli Uji', 'phone' => '081234567890', 'city' => 'Bandung'],
            'order_created_at' => now()->subDay(),
            'order_updated_at' => now()->subHour(),
        ], $overrides));
    }

    private function fakeRajaOngkirManifest(string $awb = 'JNE1234567890', bool $delivered = false): void
    {
        Http::fake([
            'rajaongkir.komerce.id/api/v1/track/waybill*' => Http::response([
                'meta' => ['message' => 'success', 'code' => 200, 'status' => 'success'],
                'data' => [
                    'delivered' => $delivered,
                    'summary' => [
                        'courier_code' => 'jne',
                        'courier_name' => 'JNE',
                        'waybill_number' => $awb,
                        'service_code' => 'REG',
                        'origin' => 'Jakarta',
                        'destination' => 'Bandung',
                        'status' => $delivered ? 'DELIVERED' : 'IN_TRANSIT',
                    ],
                    'delivery_status' => [
                        'status' => $delivered ? 'DELIVERED' : 'IN_TRANSIT',
                    ],
                    'manifest' => [
                        [
                            'manifest_code' => 'PICKUP',
                            'manifest_description' => 'Paket dijemput kurir',
                            'manifest_date' => '2027-01-01',
                            'manifest_time' => '10:00:00',
                            'city_name' => 'Jakarta Selatan',
                        ],
                        [
                            'manifest_code' => 'TRANSIT',
                            'manifest_description' => 'Paket dalam perjalanan ke Bandung',
                            'manifest_date' => '2027-01-01',
                            'manifest_time' => '14:30:00',
                            'city_name' => 'Bandung',
                        ],
                    ],
                ],
            ], 200),
        ]);
    }

    public function test_shopee_order_sync_maps_actual_shipping_fee_and_order_detail_shows_breakdown(): void
    {
        $this->configureShopee();

        $user = User::factory()->create();
        $shop = $this->makeShop($user);

        Http::fake([
            'partner.shopeemobile.com/api/v2/order/get_order_detail*' => Http::response([
                'error' => '',
                'message' => '',
                'response' => [
                    'orders' => [[
                        'order_sn' => 'SHP-1001',
                        'status' => 'SHIPPED',
                        'currency' => 'IDR',
                        'total_amount' => 100000,
                        'estimated_shipping_fee' => 15000,
                        'actual_shipping_fee' => 12500,
                        'actual_shipping_fee_confirmed' => true,
                        'shipping_carrier' => 'JNE Reguler',
                        'payment_method' => 'COD',
                        'create_time' => now()->subDay()->timestamp,
                        'update_time' => now()->subHour()->timestamp,
                        'item_list' => [],
                    ]],
                ],
            ], 200),
        ]);

        $order = app(ShopeeOrderService::class)->syncOrderBySn($shop, 'SHP-1001');

        $this->assertNotNull($order);
        $this->assertSame('15000.00', (string) $order->shipping_fee);
        $this->assertSame('12500.00', (string) $order->actual_shipping_fee);
        $this->assertTrue($order->actual_shipping_fee_confirmed);

        $this->actingAs($user)->get(route('orders.show', $order->id))
            ->assertOk()
            ->assertSee('Ongkir Estimasi')
            ->assertSee('Ongkir Aktual')
            ->assertSee('Rp 15.000')
            ->assertSee('Rp 12.500');
    }

    public function test_tracking_rajaongkir_button_fetches_manifest_once_and_uses_cache(): void
    {
        $this->configureRajaOngkir();
        $this->fakeRajaOngkirManifest();

        $user = User::factory()->create();
        $shop = $this->makeShop($user);
        $order = $this->makeOrder($user, $shop, ['tracking_number' => 'JNE1234567890', 'logistics_status' => null]);

        $this->actingAs($user)->get(route('tracking.show', $order->id))
            ->assertOk()
            ->assertSee('Lacak via RajaOngkir')
            ->assertSee('Ongkir Estimasi')
            ->assertSee('Ongkir Aktual');

        Http::assertNothingSent();

        $this->actingAs($user)->post(route('tracking.rajaongkir', $order->id))
            ->assertRedirect(route('tracking.show', $order->id))
            ->assertSessionHas('success');

        $this->assertSame(2, OrderTrackingEvent::query()->where('order_id', $order->id)->count());
        $this->assertDatabaseHas('shipments', ['order_id' => $order->id]);
        $this->assertSame('LOGISTICS_IN_TRANSIT', $order->fresh()->logistics_status);
        $this->assertSame('jne', $order->fresh()->metadata['rajaongkir']['courier_code'] ?? null);

        Http::assertSentCount(1);

        $this->actingAs($user)->post(route('tracking.rajaongkir', $order->id))
            ->assertRedirect(route('tracking.show', $order->id))
            ->assertSessionHas('success');

        $this->assertSame(2, OrderTrackingEvent::query()->where('order_id', $order->id)->count());
        Http::assertSentCount(1);

        $this->actingAs($user)->get(route('tracking.show', $order->id))
            ->assertOk()
            ->assertSee('Perbarui via RajaOngkir')
            ->assertSee('Paket dalam perjalanan ke Bandung');
    }

    public function test_rajaongkir_daily_limit_blocks_extra_api_calls(): void
    {
        $this->configureRajaOngkir(['logistics.rajaongkir.daily_limit' => 1]);
        $this->fakeRajaOngkirManifest();

        $user = User::factory()->create();
        $shop = $this->makeShop($user);
        $first = $this->makeOrder($user, $shop, ['external_order_id' => 'ORDER-A', 'tracking_number' => 'JNE1111111111', 'logistics_status' => null]);
        $second = $this->makeOrder($user, $shop, ['external_order_id' => 'ORDER-B', 'tracking_number' => 'JNE2222222222', 'logistics_status' => null]);

        $this->actingAs($user)->post(route('tracking.rajaongkir', $first->id))->assertSessionHas('success');
        $this->actingAs($user)->post(route('tracking.rajaongkir', $second->id))->assertSessionHas('warning');

        Http::assertSentCount(1);
        $this->assertSame(0, OrderTrackingEvent::query()->where('order_id', $second->id)->count());
    }

    public function test_logistics_map_lists_unlocated_shipments_and_track_endpoint_enriches_detail(): void
    {
        $this->configureRajaOngkir();
        $this->fakeRajaOngkirManifest();

        $user = User::factory()->create();
        $shop = $this->makeShop($user);
        $order = $this->makeOrder($user, $shop, ['external_order_id' => 'ORDER-MAP', 'tracking_number' => 'JNE1234567890', 'logistics_status' => 'LOGISTICS_IN_TRANSIT']);

        $shipment = Shipment::query()->create([
            'user_id' => $user->id,
            'order_id' => $order->id,
            'shop_id' => $shop->id,
            'marketplace_id' => $shop->marketplace_id,
            'external_order_id' => $order->external_order_id,
            'tracking_number' => $order->tracking_number,
            'carrier' => $order->shipping_carrier,
            'status_raw' => 'LOGISTICS_IN_TRANSIT',
            'status_normalized' => 'in_transit',
            'status_label' => 'Dalam perjalanan',
            'marker_color' => 'blue',
            'last_event_at' => now()->subHour(),
        ]);

        $map = $this->actingAs($user)->getJson(route('api.logistics.map'));
        $map->assertOk();
        $this->assertSame($shipment->id, $map->json('unlocated.0.id'));
        $this->assertSame(1, $map->json('data.meta.unlocated'));

        $detail = $this->actingAs($user)->getJson(route('api.logistics.shipment', $shipment->id));
        $detail->assertOk();
        $this->assertSame('15000.00', (string) $detail->json('data.shipment.shipping_fee'));
        $this->assertSame('12500.00', (string) $detail->json('data.shipment.actual_shipping_fee'));

        $track = $this->actingAs($user)->postJson(route('api.logistics.shipments.track', $shipment->id));
        $track->assertOk();
        $this->assertSame(2, $track->json('events_added'));
        $this->assertSame('rajaongkir', $track->json('detail.timeline.0.source'));
        Http::assertSentCount(1);
    }
}
