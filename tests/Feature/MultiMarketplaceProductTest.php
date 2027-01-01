<?php

namespace Tests\Feature;

use App\Models\CatalogSyncLog;
use App\Models\Marketplace;
use App\Models\MarketplaceConnection;
use App\Models\OAuthToken;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductChannel;
use App\Models\Shop;
use App\Models\User;
use App\Services\Logistics\MapDataService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MultiMarketplaceProductTest extends TestCase
{
    use RefreshDatabase;

    private function configureApis(): void
    {
        config([
            'services.shopee.partner_id' => '12345',
            'services.shopee.partner_key' => 'test-partner-key',
            'services.shopee.api_base_url' => 'https://partner.shopeemobile.com',
            'services.shopee.mock_enabled' => false,
            'services.tiktok.api_base_url' => 'https://open-api.tiktokglobalshop.com',
            'services.tiktok.app_key' => 'test-app-key',
            'services.tiktok.app_secret' => 'test-app-secret',
            'services.tiktok.mock_enabled' => false,
            'services.tiktok.default_category_id' => '600032',
        ]);
    }

    private function makeShop(User $user, string $code): Shop
    {
        $marketplace = Marketplace::query()->firstOrCreate(['code' => $code], ['name' => $code === 'tiktok' ? 'TikTok Shop' : ucfirst($code)]);
        $externalShopId = $code === 'shopee' ? '228073390' : '7495169112160503056';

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

    private function fakeApis(): void
    {
        $this->configureApis();

        Http::fake([
            'partner.shopeemobile.com/api/v2/media_space/upload_image*' => Http::response(['error' => '', 'response' => ['image_info' => ['image_id' => 'IMG-1']]]),
            'partner.shopeemobile.com/api/v2/product/add_item*' => Http::response(['error' => '', 'response' => ['item_id' => 555001]]),
            'partner.shopeemobile.com/api/v2/product/get_item_list*' => Http::response(['error' => '', 'response' => ['item' => [], 'has_next_page' => false]]),
            'partner.shopeemobile.com/api/v2/product/get_item_base_info*' => Http::response(['error' => '', 'response' => ['item_list' => []]]),
            'partner.shopeemobile.com/api/v2/product/get_model_list*' => Http::response(['error' => '', 'response' => ['model' => [], 'tier_variation' => []]]),
            '*product/202309/images/upload*' => Http::response(['code' => 0, 'data' => ['uri' => 'tos-test/main-image', 'url' => 'https://example.test/image.jpg', 'width' => 800, 'height' => 800]]),
            '*logistics/202309/warehouses*' => Http::response(['code' => 0, 'data' => ['warehouses' => [[
                'id' => 'WH-1',
                'name' => 'Gudang Penjualan',
                'type' => 'SALES_WAREHOUSE',
                'effect_status' => 'ENABLED',
                'is_default' => true,
            ]]]]),
            '*product/202309/products*' => Http::response(['code' => 0, 'data' => [
                'product_id' => 'TT-PROD-1',
                'skus' => [['id' => 'TT-SKU-1', 'seller_sku' => 'TERMOS-750-BLK']],
                'warnings' => [],
            ]]),
        ]);
    }

    public function test_one_product_published_to_shopee_and_tiktok_and_simulated_orders_appear_on_logistics_map(): void
    {
        $this->fakeApis();

        $user = User::factory()->create();
        $shopee = $this->makeShop($user, 'shopee');
        $tiktok = $this->makeShop($user, 'tiktok');
        $name = 'Tutax Multi Channel - Botol Minum Termos 750ml';

        $response = $this->actingAs($user)->post(route('products.store'), [
            'shop_id' => $shopee->id,
            'channels_present' => 1,
            'channels' => [$shopee->id, $tiktok->id],
            'name' => $name,
            'description' => 'Botol minum termos 750ml dengan tutup anti bocor.',
            'status' => Product::STATUS_ACTIVE,
            'variants' => [
                ['name' => 'Hitam', 'sku' => 'TERMOS-750-BLK', 'price' => 119000, 'stock_available' => 5, 'stock_po' => 0],
            ],
        ]);

        $product = Product::query()->firstOrFail();
        $response->assertRedirect(route('products.show', $product->id));
        $response->assertSessionHasNoErrors();
        $response->assertSessionHas('success');

        $this->assertSame($shopee->id, (int) $product->shop_id);
        $this->assertSame('555001', $product->external_item_id);
        $this->assertSame(Product::SYNC_SYNCED, $product->sync_status);

        $shopeeChannel = ProductChannel::query()->where('product_id', $product->id)->where('shop_id', $shopee->id)->firstOrFail();
        $tiktokChannel = ProductChannel::query()->where('product_id', $product->id)->where('shop_id', $tiktok->id)->firstOrFail();

        $this->assertSame(ProductChannel::STATUS_ACTIVE, $shopeeChannel->status);
        $this->assertSame('555001', $shopeeChannel->external_item_id);
        $this->assertSame(ProductChannel::STATUS_ACTIVE, $tiktokChannel->status);
        $this->assertSame('TT-PROD-1', $tiktokChannel->external_item_id);
        $this->assertSame('tiktok', $tiktokChannel->channel_code);
        $this->assertSame('TT-PROD-1', $tiktokChannel->metadata['tiktok_product_id'] ?? null);

        $this->assertDatabaseHas('catalog_sync_logs', [
            'product_id' => $product->id,
            'shop_id' => $tiktok->id,
            'direction' => CatalogSyncLog::DIRECTION_EXPORT,
            'status' => CatalogSyncLog::STATUS_SUCCESS,
        ]);

        Http::assertSent(function ($request) use ($name) {
            if (! str_contains($request->url(), '/product/202309/products')) {
                return false;
            }

            $data = $request->data();

            return ($data['title'] ?? null) === $name
                && ($data['category_id'] ?? null) === '600032'
                && ($data['category_version'] ?? null) === 'v2'
                && ($data['save_mode'] ?? null) === 'LISTING'
                && ($data['main_images'][0]['uri'] ?? null) === 'tos-test/main-image'
                && ($data['skus'][0]['seller_sku'] ?? null) === 'TERMOS-750-BLK'
                && ($data['skus'][0]['inventory'][0]['warehouse_id'] ?? null) === 'WH-1'
                && (int) ($data['skus'][0]['inventory'][0]['quantity'] ?? 0) === 5
                && ($data['skus'][0]['price']['amount'] ?? null) === '119000';
        });

        $this->actingAs($user)->get(route('products.show', ['product' => $product->id, 'tab' => 'marketplace']))
            ->assertOk()
            ->assertSee($name)
            ->assertSee('TikTok Shop')
            ->assertSee('TT-PROD-1')
            ->assertSee('Terhubung');

        $this->artisan('tutax:simulate', [
            '--marketplace' => 'tiktok',
            '--shop' => $tiktok->id,
            '--product' => $product->id,
            '--orders' => 2,
        ])->assertSuccessful();

        $this->artisan('tutax:simulate', [
            '--marketplace' => 'shopee',
            '--shop' => $shopee->id,
            '--product' => $product->id,
            '--orders' => 1,
            '--no-sync' => true,
        ])->assertSuccessful();

        $this->assertSame(2, Order::query()->where('shop_id', $tiktok->id)->count());
        $this->assertSame(1, Order::query()->where('shop_id', $shopee->id)->where('metadata->simulated', 1)->count());

        $tiktokOrder = Order::query()->where('shop_id', $tiktok->id)->with('items')->firstOrFail();
        $this->assertSame(1, (int) ($tiktokOrder->metadata['simulated'] ?? 0));
        $this->assertSame('TT-PROD-1', $tiktokOrder->items->first()->external_item_id);
        $this->assertSame($name, $tiktokOrder->items->first()->item_name);
        $this->assertDatabaseHas('shipments', ['order_id' => $tiktokOrder->id, 'shop_id' => $tiktok->id, 'marketplace_id' => $tiktok->marketplace_id]);

        $map = app(MapDataService::class)->mapData($user->id);
        $features = collect($map['features']);
        $tiktokFeatures = $features->filter(fn (array $feature) => ($feature['properties']['marketplace'] ?? null) === 'tiktok');
        $shopeeFeatures = $features->filter(fn (array $feature) => ($feature['properties']['marketplace'] ?? null) === 'shopee');

        $this->assertCount(2, $tiktokFeatures);
        $this->assertCount(1, $shopeeFeatures);
        $this->assertSame($name, $tiktokFeatures->first()['properties']['product_name']);
        $this->assertSame($name, $shopeeFeatures->first()['properties']['product_name']);
        $this->assertSame(3, $map['meta']['mapped']);
        $this->assertSame(0, $map['meta']['unlocated']);
    }

    public function test_local_tiktok_product_can_be_published_with_send_button(): void
    {
        $this->fakeApis();

        $user = User::factory()->create();
        $tiktok = $this->makeShop($user, 'tiktok');

        $this->actingAs($user)->post(route('products.store'), [
            'shop_id' => $tiktok->id,
            'name' => 'Tutax Lokal - Botol Minum Termos 750ml',
            'description' => 'Botol minum termos 750ml.',
            'status' => Product::STATUS_ACTIVE,
            'variants' => [
                ['name' => 'Hitam', 'sku' => 'TERMOS-750-BLK', 'price' => 119000, 'stock_available' => 4, 'stock_po' => 0],
            ],
        ])->assertSessionHasNoErrors();

        $product = Product::query()->firstOrFail();
        $this->assertTrue($product->isLocal());
        $this->assertStringStartsWith('LOCAL-', $product->external_item_id);

        $this->actingAs($user)->post(route('products.publish', $product->id))
            ->assertRedirect(route('products.show', $product->id))
            ->assertSessionHas('success');

        $product->refresh();
        $this->assertSame('TT-PROD-1', $product->external_item_id);
        $this->assertSame(Product::SYNC_SYNCED, $product->sync_status);
        $this->assertSame('tiktok', $product->metadata['source'] ?? null);
        $this->assertSame('TT-SKU-1', $product->variations()->firstOrFail()->external_model_id);

        $this->assertDatabaseHas('product_channels', [
            'product_id' => $product->id,
            'shop_id' => $tiktok->id,
            'status' => ProductChannel::STATUS_ACTIVE,
            'external_item_id' => 'TT-PROD-1',
        ]);
    }
}
