<?php

namespace Tests\Feature;

use App\Jobs\SyncCatalogProductJob;
use App\Models\CatalogConflict;
use App\Models\CatalogSyncLog;
use App\Models\Marketplace;
use App\Models\MarketplaceConnection;
use App\Models\MasterProduct;
use App\Models\OAuthToken;
use App\Models\Product;
use App\Models\ProductChannel;
use App\Models\ProductVariation;
use App\Models\Shop;
use App\Models\User;
use App\Services\Product\CatalogSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class CatalogSynchronizationTest extends TestCase
{
    use RefreshDatabase;

    private function configureShopee(): void
    {
        config([
            'services.shopee.partner_id' => '12345',
            'services.shopee.partner_key' => 'test-partner-key',
            'services.shopee.api_base_url' => 'https://partner.shopeemobile.com',
            'services.shopee.mock_enabled' => false,
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function fakeShopee(array $overrides = []): void
    {
        $this->configureShopee();

        Http::fake(array_merge([
            'partner.shopeemobile.com/api/v2/product/get_item_list*' => Http::response(['error' => '', 'response' => ['item' => [], 'has_next_page' => false]]),
            'partner.shopeemobile.com/api/v2/product/get_item_base_info*' => Http::response(['error' => '', 'response' => ['item_list' => []]]),
            'partner.shopeemobile.com/api/v2/product/get_model_list*' => Http::response(['error' => '', 'response' => ['model' => [], 'tier_variation' => []]]),
            'partner.shopeemobile.com/api/v2/product/update_item*' => Http::response(['error' => '', 'response' => []]),
            'partner.shopeemobile.com/api/v2/product/update_price*' => Http::response(['error' => '', 'response' => []]),
            'partner.shopeemobile.com/api/v2/product/update_stock*' => Http::response(['error' => '', 'response' => []]),
            'partner.shopeemobile.com/api/v2/product/update_model*' => Http::response(['error' => '', 'response' => []]),
            'partner.shopeemobile.com/api/v2/product/add_model*' => Http::response(['error' => '', 'response' => ['model' => [['model_id' => 999]]]]),
            'partner.shopeemobile.com/api/v2/product/update_tier_variation*' => Http::response(['error' => '', 'response' => []]),
            'partner.shopeemobile.com/api/v2/product/init_tier_variation*' => Http::response(['error' => '', 'response' => []]),
            'partner.shopeemobile.com/api/v2/product/delete_item*' => Http::response(['error' => '', 'response' => []]),
            'partner.shopeemobile.com/api/v2/media_space/*' => Http::response(['error' => 'upload_failed', 'message' => 'fake'], 200),
        ], $overrides));
    }

    private function makeShop(User $user, string $code = 'shopee', bool $withToken = true): Shop
    {
        $marketplace = Marketplace::query()->firstOrCreate(['code' => $code], ['name' => $code === 'tiktok' ? 'TikTok Shop' : ucfirst($code)]);
        $externalShopId = $code === 'shopee' ? '228073390' : 'TT-228073390';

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

        if ($withToken) {
            OAuthToken::query()->create([
                'marketplace_connection_id' => $connection->id,
                'access_token' => 'test-access-token',
                'refresh_token' => 'test-refresh-token',
                'token_type' => 'Bearer',
                'access_token_expires_at' => now()->addHours(12),
                'refresh_token_expires_at' => now()->addDays(30),
            ]);
        }

        return $shop;
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function makeListing(User $user, Shop $shop, array $overrides = [], ?int $stock = 10): Product
    {
        $code = $shop->marketplace?->code ?? 'shopee';
        $externalId = $overrides['external_item_id'] ?? (string) random_int(100000, 999999);
        $price = $overrides['price'] ?? 75000;

        $product = Product::query()->create(array_merge([
            'user_id' => $user->id,
            'marketplace_id' => $shop->marketplace_id,
            'shop_id' => $shop->id,
            'external_item_id' => $externalId,
            'name' => 'Produk Listing '.$externalId,
            'description' => 'Deskripsi lokal',
            'category_id' => '100012',
            'sku' => 'SKU-'.$externalId,
            'currency' => 'IDR',
            'price' => $price,
            'original_price' => $price,
            'stock_available' => $stock,
            'has_model' => false,
            'status' => Product::STATUS_ACTIVE,
            'raw_status' => 'NORMAL',
            'sync_status' => Product::SYNC_SYNCED,
            'last_sync_direction' => CatalogSyncLog::DIRECTION_IMPORT,
            'variations_count' => 0,
            'metadata' => ['source' => $code],
        ], $overrides));

        ProductVariation::query()->create([
            'product_id' => $product->id,
            'shop_id' => $shop->id,
            'external_model_id' => '0',
            'name' => 'Default',
            'sku' => $product->sku,
            'price' => $price,
            'original_price' => $price,
            'stock_available' => $stock,
            'status' => 'NORMAL',
        ]);

        MasterProduct::ensureForProduct($product);

        return $product->refresh();
    }

    public function test_product_index_shows_summary_cards_master_code_and_supports_advanced_filters(): void
    {
        $user = User::factory()->create();
        $shop = $this->makeShop($user, 'tiktok', false);

        $this->actingAs($user)->post(route('products.store'), [
            'shop_id' => $shop->id,
            'name' => 'Kaos Polos Premium',
            'status' => Product::STATUS_ACTIVE,
            'category_id' => '100012',
            'variants' => [
                ['name' => 'Merah L', 'sku' => 'KAOS-001', 'price' => 50000, 'stock_available' => 4, 'stock_po' => 0],
            ],
        ])->assertSessionHasNoErrors();

        $product = Product::query()->firstOrFail();
        $master = $product->masterProduct;

        $this->assertNotNull($master);
        $this->assertSame('PRD-0001', $master->internal_code);
        $this->assertSame('KAOS-001', $master->sku);

        $this->actingAs($user)->get(route('products.index'))
            ->assertOk()
            ->assertSee('Total Produk')
            ->assertSee('Produk Aktif')
            ->assertSee('Perlu Perhatian')
            ->assertSee('Total Listing Marketplace')
            ->assertSee('Ringkasan', false)
            ->assertSee('PRD-0001')
            ->assertSee('Belum terhubung')
            ->assertSee('Import Produk')
            ->assertSee('Sinkronkan Katalog')
            ->assertSee('Kaos Polos Premium');

        // Cari memakai kode internal master.
        $this->actingAs($user)->get(route('products.index', ['q' => 'PRD-0001']))
            ->assertOk()
            ->assertSee('Kaos Polos Premium');

        // Filter status sinkronisasi: belum terhubung cocok, gagal tidak.
        $this->actingAs($user)->get(route('products.index', ['sync' => Product::SYNC_NOT_CONNECTED]))
            ->assertOk()
            ->assertSee('Kaos Polos Premium');

        $this->actingAs($user)->get(route('products.index', ['sync' => Product::SYNC_FAILED]))
            ->assertOk()
            ->assertDontSee('Kaos Polos Premium');

        // Filter rentang harga.
        $this->actingAs($user)->get(route('products.index', ['price_min' => 60000]))
            ->assertOk()
            ->assertDontSee('Kaos Polos Premium');
    }

    public function test_creating_and_updating_product_creates_and_syncs_master_product(): void
    {
        $user = User::factory()->create();
        $shop = $this->makeShop($user, 'tiktok', false);

        $this->actingAs($user)->post(route('products.store'), [
            'shop_id' => $shop->id,
            'name' => 'Jaket Awal',
            'description' => 'Deskripsi awal',
            'status' => Product::STATUS_ACTIVE,
            'variants' => [
                ['name' => 'Hitam M', 'sku' => 'JKT-001', 'price' => 120000, 'stock_available' => 5, 'stock_po' => 0],
            ],
        ])->assertSessionHasNoErrors();

        $product = Product::query()->firstOrFail();
        $master = $product->masterProduct()->firstOrFail();
        $this->assertSame('Jaket Awal', $master->name);
        $this->assertSame('JKT-001', $master->sku);
        $this->assertEquals(120000, (float) $master->price);

        $variation = $product->variations()->firstOrFail();

        $this->actingAs($user)->put(route('products.update', $product->id), [
            'name' => 'Jaket Premium',
            'description' => 'Deskripsi baru',
            'status' => Product::STATUS_ACTIVE,
            'original_price' => 150000,
            'variants' => [
                ['id' => $variation->id, 'name' => 'Hitam M', 'sku' => 'JKT-001', 'price' => 135000, 'stock_available' => 5, 'stock_po' => 0],
            ],
        ])->assertSessionHasNoErrors();

        $master->refresh();
        $this->assertSame('Jaket Premium', $master->name);
        $this->assertSame('Deskripsi baru', $master->description);
        $this->assertEquals(135000, (float) $master->price);
        $this->assertEquals(150000, (float) $master->original_price);
    }

    public function test_shopee_import_preview_and_confirm_creates_master_and_prevents_duplicates(): void
    {
        $user = User::factory()->create();
        $shop = $this->makeShop($user);

        $baseItem = [
            'item_id' => 1001,
            'item_name' => 'Produk Impor Shopee',
            'description' => 'Deskripsi dari Shopee',
            'category_id' => 100012,
            'item_sku' => 'IMP-001',
            'price_info' => [['currency' => 'IDR', 'original_price' => 75000, 'current_price' => 70000]],
            'stock_info_v2' => ['seller_stock' => [['stock' => 9]], 'summary_info' => ['total_reserved_stock' => 0]],
            'image' => ['image_url_list' => ['https://example.com/a.jpg']],
            'has_model' => false,
            'item_status' => 'NORMAL',
            'create_time' => 1700000000,
            'update_time' => 1700000001,
        ];

        $this->fakeShopee([
            'partner.shopeemobile.com/api/v2/product/get_item_list*' => Http::response([
                'error' => '',
                'response' => ['item' => [['item_id' => 1001, 'item_status' => 'NORMAL']], 'has_next_page' => false],
            ]),
            'partner.shopeemobile.com/api/v2/product/get_item_base_info*' => Http::response([
                'error' => '',
                'response' => ['item_list' => [$baseItem]],
            ]),
        ]);

        $preview = $this->actingAs($user)->post(route('products.import.preview'), ['shop_id' => $shop->id]);
        $preview->assertOk()
            ->assertSee('Produk Impor Shopee')
            ->assertSee('IMP-001')
            ->assertSee('Buat master baru');

        $token = $preview->viewData('token');
        $this->assertNotEmpty($token);

        $confirm = $this->actingAs($user)->post(route('products.import.store'), [
            'shop_id' => $shop->id,
            'token' => $token,
            'selected' => ['1001'],
            'decisions' => ['1001' => 'new'],
        ]);

        $confirm->assertRedirect(route('products.index'));
        $confirm->assertSessionHas('success');

        $product = Product::query()->where('shop_id', $shop->id)->where('external_item_id', '1001')->firstOrFail();
        $this->assertSame('Produk Impor Shopee', $product->name);
        $this->assertEquals(70000, (float) $product->price);
        $this->assertSame(Product::SYNC_SYNCED, $product->sync_status);
        $this->assertNotNull($product->master_product_id);

        $master = $product->masterProduct;
        $this->assertSame('IMP-001', $master->sku);
        $this->assertSame('Produk Impor Shopee', $master->name);
        $this->assertSame(1, $product->variations()->count());
        $this->assertDatabaseHas('catalog_sync_logs', [
            'product_id' => $product->id,
            'direction' => CatalogSyncLog::DIRECTION_IMPORT,
            'action' => 'import',
            'status' => CatalogSyncLog::STATUS_SUCCESS,
        ]);

        // Konfirmasi ulang tidak boleh menduplikasi listing maupun master.
        $masterCount = MasterProduct::query()->count();
        $second = $this->actingAs($user)->post(route('products.import.store'), [
            'shop_id' => $shop->id,
            'token' => $token,
            'selected' => ['1001'],
            'decisions' => ['1001' => 'new'],
        ]);

        $second->assertRedirect(route('products.index'));
        $second->assertSessionHas('success');
        $this->assertSame(1, Product::query()->where('shop_id', $shop->id)->where('external_item_id', '1001')->count());
        $this->assertSame($masterCount, MasterProduct::query()->count());
    }

    public function test_imported_product_can_be_mapped_to_existing_master_using_sku_suggestion(): void
    {
        $user = User::factory()->create();
        $shop = $this->makeShop($user);
        $otherShop = $this->makeShop($user, 'tiktok', false);

        // Master yang sudah ada dengan SKU yang sama.
        $existingProduct = $this->makeListing($user, $otherShop, [
            'external_item_id' => 'LOCAL-TEST01',
            'name' => 'Kaos Polos Premium',
            'sku' => 'KAOS-001',
            'price' => 50000,
        ], 7);
        $existingMaster = $existingProduct->masterProduct;
        $masterCount = MasterProduct::query()->count();

        $this->fakeShopee([
            'partner.shopeemobile.com/api/v2/product/get_item_list*' => Http::response([
                'error' => '',
                'response' => ['item' => [['item_id' => 1002, 'item_status' => 'NORMAL']], 'has_next_page' => false],
            ]),
            'partner.shopeemobile.com/api/v2/product/get_item_base_info*' => Http::response([
                'error' => '',
                'response' => ['item_list' => [[
                    'item_id' => 1002,
                    'item_name' => 'Kaos Polos Shopee',
                    'description' => 'Dari Shopee',
                    'item_sku' => 'KAOS-001',
                    'price_info' => [['currency' => 'IDR', 'original_price' => 55000, 'current_price' => 55000]],
                    'stock_info_v2' => ['seller_stock' => [['stock' => 3]]],
                    'has_model' => false,
                    'item_status' => 'NORMAL',
                ]]],
            ]),
        ]);

        $preview = $this->actingAs($user)->post(route('products.import.preview'), ['shop_id' => $shop->id]);
        $preview->assertOk()
            ->assertSee('SKU cocok')
            ->assertSee($existingMaster->internal_code);

        $token = $preview->viewData('token');

        $this->actingAs($user)->post(route('products.import.store'), [
            'shop_id' => $shop->id,
            'token' => $token,
            'selected' => ['1002'],
            'decisions' => ['1002' => 'map:'.$existingMaster->id],
        ])->assertRedirect(route('products.index'));

        $imported = Product::query()->where('shop_id', $shop->id)->where('external_item_id', '1002')->firstOrFail();
        $this->assertSame($existingMaster->id, $imported->master_product_id);
        $this->assertSame($masterCount, MasterProduct::query()->count());
        // Data master lama tidak ditimpa diam-diam oleh data marketplace.
        $existingMaster->refresh();
        $this->assertSame('Kaos Polos Premium', $existingMaster->name);
        $this->assertEquals(50000, (float) $existingMaster->price);
        $this->assertDatabaseHas('catalog_sync_logs', [
            'product_id' => $imported->id,
            'action' => 'map',
            'status' => CatalogSyncLog::STATUS_SUCCESS,
        ]);
    }

    public function test_pull_detects_conflicts_and_resolution_updates_three_shop_or_marketplace(): void
    {
        $user = User::factory()->create();
        $shop = $this->makeShop($user);
        $product = $this->makeListing($user, $shop, [
            'external_item_id' => '2001',
            'name' => 'Nama Lokal',
            'description' => 'Deskripsi lokal',
            'sku' => 'LOC-2001',
            'price' => 50000,
        ], 4);

        $this->fakeShopee([
            'partner.shopeemobile.com/api/v2/product/get_item_base_info*' => Http::response([
                'error' => '',
                'response' => ['item_list' => [[
                    'item_id' => 2001,
                    'item_name' => 'Nama dari Shopee',
                    'description' => 'Deskripsi lokal',
                    'item_sku' => 'LOC-2001',
                    'price_info' => [['currency' => 'IDR', 'original_price' => 55000, 'current_price' => 55000]],
                    'stock_info_v2' => ['seller_stock' => [['stock' => 99]]],
                    'has_model' => false,
                    'item_status' => 'NORMAL',
                ]]],
            ]),
        ]);

        $response = $this->actingAs($user)->post(route('products.pull', $product->id));
        $response->assertRedirect(route('products.show', ['product' => $product->id, 'tab' => 'sinkronisasi']));
        $response->assertSessionHas('warning');

        $product->refresh();
        $this->assertSame('Nama Lokal', $product->name);
        $this->assertEquals(50000, (float) $product->price);
        // Stok gudang utama tidak ditimpa oleh tarik data marketplace.
        $this->assertSame(4, (int) $product->stock_available);
        $this->assertSame(Product::SYNC_PENDING, $product->sync_status);

        $conflicts = $product->openConflicts()->get()->keyBy('field');
        $this->assertTrue($conflicts->has('name'));
        $this->assertTrue($conflicts->has('price'));
        $this->assertSame('50000.00', $conflicts['price']->local_value);
        $this->assertSame('55000.00', $conflicts['price']->remote_value);

        $this->actingAs($user)->get(route('products.show', ['product' => $product->id, 'tab' => 'sinkronisasi']))
            ->assertOk()
            ->assertSee('Konflik Data')
            ->assertSee('Pakai Data ThreeShop')
            ->assertSee('Ambil Data Marketplace');

        // Opsi 1: ambil data marketplace untuk harga.
        $this->actingAs($user)->post(route('products.conflicts.resolve', [$product->id, $conflicts['price']->id]), [
            'choice' => 'remote',
        ])->assertRedirect(route('products.show', ['product' => $product->id, 'tab' => 'sinkronisasi']))
            ->assertSessionHas('success');

        $this->assertSame(CatalogConflict::STATUS_RESOLVED_REMOTE, $conflicts['price']->fresh()->status);
        $product->refresh();
        $this->assertEquals(55000, (float) $product->price);
        $this->assertEquals(55000, (float) $product->masterProduct->fresh()->price);
        $this->assertEquals(55000, (float) $product->variations()->firstOrFail()->price);

        // Opsi 2: pakai data ThreeShop untuk nama dan kirim ke Shopee.
        $this->actingAs($user)->post(route('products.conflicts.resolve', [$product->id, $conflicts['name']->id]), [
            'choice' => 'local',
        ])->assertRedirect(route('products.show', ['product' => $product->id, 'tab' => 'sinkronisasi']))
            ->assertSessionHas('success');

        $this->assertSame(CatalogConflict::STATUS_RESOLVED_LOCAL, $conflicts['name']->fresh()->status);
        $this->assertSame('Nama Lokal', $product->fresh()->name);

        Http::assertSent(function ($request) {
            return str_contains($request->url(), '/api/v2/product/update_item')
                && ($request->data()['item_name'] ?? null) === 'Nama Lokal';
        });
    }

    public function test_catalog_export_sends_only_catalog_fields_and_records_history(): void
    {
        $user = User::factory()->create();
        $shop = $this->makeShop($user);
        $product = $this->makeListing($user, $shop, [
            'external_item_id' => '3001',
            'name' => 'Produk Ekspor',
            'price' => 60000,
        ], 10);

        $this->fakeShopee();

        $response = $this->actingAs($user)->post(route('products.sync', $product->id), [
            'fields' => ['name', 'price'],
        ]);

        $response->assertRedirect(route('products.show', ['product' => $product->id, 'tab' => 'sinkronisasi']));
        $response->assertSessionHas('success');

        Http::assertSent(fn ($request) => str_contains($request->url(), '/api/v2/product/update_item')
            && ($request->data()['item_name'] ?? null) === 'Produk Ekspor');
        Http::assertSent(fn ($request) => str_contains($request->url(), '/api/v2/product/update_price')
            && ($request->data()['price_list'][0]['original_price'] ?? null) === 60000);
        Http::assertNotSent(fn ($request) => str_contains($request->url(), '/api/v2/product/update_stock'));

        $product->refresh();
        $this->assertSame(Product::SYNC_SYNCED, $product->sync_status);
        $this->assertSame(CatalogSyncLog::DIRECTION_EXPORT, $product->last_sync_direction);
        $this->assertSame(['name', 'price'], $product->last_sync_fields);
        $this->assertSame(10, (int) $product->stock_available);
        $this->assertSame(10, (int) $product->variations()->firstOrFail()->stock_available);

        $log = CatalogSyncLog::query()->where('product_id', $product->id)->latest('id')->firstOrFail();
        $this->assertSame(CatalogSyncLog::STATUS_SUCCESS, $log->status);
        $this->assertSame(CatalogSyncLog::DIRECTION_EXPORT, $log->direction);
        $this->assertSame('update', $log->action);
        $this->assertSame(['name', 'price'], $log->fields);

        $this->actingAs($user)->get(route('products.show', ['product' => $product->id, 'tab' => 'sinkronisasi']))
            ->assertOk()
            ->assertSee('Riwayat Sinkronisasi')
            ->assertSee('Update katalog')
            ->assertSee('Berhasil');

        $this->actingAs($user)->get(route('products.sync.index'))
            ->assertOk()
            ->assertSee('Riwayat Sinkronisasi Katalog')
            ->assertSee('Produk Ekspor')
            ->assertSee('Update katalog');

        $this->actingAs($user)->get(route('products.sync.index', ['direction' => 'export', 'status' => 'success']))
            ->assertOk()
            ->assertSee('Produk Ekspor');

        $this->actingAs($user)->get(route('products.sync.index', ['status' => 'failed']))
            ->assertOk()
            ->assertDontSee('Produk Ekspor');
    }

    public function test_failed_catalog_export_marks_product_failed_and_shows_error(): void
    {
        $user = User::factory()->create();
        $shop = $this->makeShop($user);
        $product = $this->makeListing($user, $shop, ['external_item_id' => '3002'], 5);

        $this->fakeShopee([
            'partner.shopeemobile.com/api/v2/product/update_item*' => Http::response([
                'error' => 'error_param',
                'message' => 'item_name tidak valid',
            ]),
        ]);

        $response = $this->actingAs($user)->post(route('products.sync', $product->id), [
            'fields' => ['name'],
        ]);

        $response->assertRedirect(route('products.show', ['product' => $product->id, 'tab' => 'sinkronisasi']));
        $response->assertSessionHas('error');

        $product->refresh();
        $this->assertSame(Product::SYNC_FAILED, $product->sync_status);
        $this->assertStringContainsString('item_name tidak valid', (string) $product->sync_error);

        $log = CatalogSyncLog::query()->where('product_id', $product->id)->latest('id')->firstOrFail();
        $this->assertSame(CatalogSyncLog::STATUS_FAILED, $log->status);
        $this->assertNotNull($log->error);

        $this->actingAs($user)->get(route('products.show', ['product' => $product->id, 'tab' => 'sinkronisasi']))
            ->assertOk()
            ->assertSee('Gagal')
            ->assertSee('item_name tidak valid');
    }

    public function test_variation_price_ratio_above_shopee_limit_is_rejected_before_calling_api(): void
    {
        $user = User::factory()->create();
        $shop = $this->makeShop($user);
        $product = $this->makeListing($user, $shop, [
            'external_item_id' => '3101',
            'name' => 'Apa aja',
            'price' => 5000,
        ], 5);

        $product->variations()->firstOrFail()->update([
            'name' => 'logo smkn 2',
            'price' => 5000,
            'external_model_id' => '11',
        ]);

        ProductVariation::query()->create([
            'product_id' => $product->id,
            'shop_id' => $shop->id,
            'external_model_id' => '12',
            'name' => 'logo sma 1',
            'sku' => 'SKU-3101-2',
            'price' => 40000,
            'original_price' => 40000,
            'stock_available' => 2,
            'status' => 'NORMAL',
        ]);

        $this->fakeShopee();

        $response = $this->actingAs($user)->post(route('products.sync', $product->id), [
            'fields' => ['price'],
        ]);

        $response->assertRedirect(route('products.show', ['product' => $product->id, 'tab' => 'sinkronisasi']));
        $response->assertSessionHas('error');

        Http::assertNothingSent();

        $product->refresh();
        $this->assertSame(Product::SYNC_FAILED, $product->sync_status);
        $this->assertStringContainsString('Rasio harga variasi', (string) $product->sync_error);
        $this->assertStringContainsString('Rp5.000', (string) $product->sync_error);
        $this->assertStringContainsString('Rp40.000', (string) $product->sync_error);

        $log = CatalogSyncLog::query()->where('product_id', $product->id)->latest('id')->firstOrFail();
        $this->assertSame(CatalogSyncLog::STATUS_FAILED, $log->status);
        $this->assertStringContainsString('8x', (string) $log->error);
    }

    public function test_variation_price_ratio_at_shopee_limit_is_allowed(): void
    {
        $user = User::factory()->create();
        $shop = $this->makeShop($user);
        $product = $this->makeListing($user, $shop, [
            'external_item_id' => '3102',
            'name' => 'Produk Rasio Lima',
            'price' => 10000,
        ], 5);

        $product->variations()->firstOrFail()->update([
            'name' => 'Varian Murah',
            'price' => 10000,
            'external_model_id' => '21',
        ]);

        ProductVariation::query()->create([
            'product_id' => $product->id,
            'shop_id' => $shop->id,
            'external_model_id' => '22',
            'name' => 'Varian Mahal',
            'sku' => 'SKU-3102-2',
            'price' => 50000,
            'original_price' => 50000,
            'stock_available' => 2,
            'status' => 'NORMAL',
        ]);

        $this->fakeShopee();

        $response = $this->actingAs($user)->post(route('products.sync', $product->id), [
            'fields' => ['price'],
        ]);

        $response->assertRedirect(route('products.show', ['product' => $product->id, 'tab' => 'sinkronisasi']));
        $response->assertSessionHas('success');

        Http::assertSent(fn ($request) => str_contains($request->url(), '/api/v2/product/update_price')
            && collect($request->data()['price_list'] ?? [])->pluck('original_price')->sort()->values()->all() === [10000, 50000]);

        $this->assertSame(Product::SYNC_SYNCED, $product->refresh()->sync_status);
    }

    public function test_tiktok_export_is_reported_unsupported_and_lazada_has_no_integration(): void
    {
        $user = User::factory()->create();
        $shop = $this->makeShop($user, 'tiktok', false);
        $product = $this->makeListing($user, $shop, ['external_item_id' => '9001'], 6);

        Http::fake();

        $response = $this->actingAs($user)->post(route('products.sync', $product->id), [
            'fields' => ['name', 'price'],
        ]);

        $response->assertRedirect(route('products.show', ['product' => $product->id, 'tab' => 'sinkronisasi']));
        $response->assertSessionHas('warning');
        Http::assertNothingSent();

        $log = CatalogSyncLog::query()->where('product_id', $product->id)->latest('id')->firstOrFail();
        $this->assertSame(CatalogSyncLog::STATUS_CANCELLED, $log->status);
        $this->assertStringContainsString('belum didukung', strtolower((string) $log->error));

        $this->actingAs($user)->get(route('products.show', ['product' => $product->id, 'tab' => 'sinkronisasi']))
            ->assertOk()
            ->assertSee('belum didukung');

        $sync = app(CatalogSyncService::class);
        $this->assertFalse($sync->capabilities('tiktok')['export']['supported']);
        $this->assertTrue($sync->capabilities('tiktok')['import']['supported']);
        $this->assertFalse($sync->capabilities('lazada')['import']['supported']);
        $this->assertFalse($sync->capabilities('lazada')['export']['supported']);
    }

    public function test_bulk_actions_activate_deactivate_category_sync_and_export_csv(): void
    {
        Queue::fake();

        $user = User::factory()->create();
        $shopeeShop = $this->makeShop($user);
        $tiktokShop = $this->makeShop($user, 'tiktok', false);

        $connected = $this->makeListing($user, $shopeeShop, ['external_item_id' => '4001', 'name' => 'Produk Terhubung'], 8);
        $local = $this->makeListing($user, $tiktokShop, [
            'external_item_id' => 'LOCAL-BULK01',
            'name' => 'Produk Lokal',
            'metadata' => ['source' => 'local'],
            'sync_status' => Product::SYNC_NOT_CONNECTED,
        ], 3);

        // Bulk sync: hanya produk terhubung yang dijadwalkan.
        $syncResponse = $this->actingAs($user)->post(route('products.bulk'), [
            'action' => 'sync',
            'ids' => [$connected->id, $local->id],
            'fields' => ['name', 'price'],
        ]);

        $syncResponse->assertRedirect();
        $syncResponse->assertSessionHas('success');
        $syncResponse->assertSessionHas('warning');

        Queue::assertPushed(SyncCatalogProductJob::class, fn (SyncCatalogProductJob $job) => $job->productId === $connected->id && $job->fields === ['name', 'price']);
        Queue::assertNotPushed(SyncCatalogProductJob::class, fn (SyncCatalogProductJob $job) => $job->productId === $local->id);

        // Bulk nonaktifkan.
        $this->actingAs($user)->post(route('products.bulk'), [
            'action' => 'deactivate',
            'ids' => [$connected->id, $local->id],
        ])->assertRedirect();

        $this->assertSame(Product::STATUS_INACTIVE, $connected->fresh()->status);
        $this->assertSame(Product::STATUS_INACTIVE, $local->fresh()->status);
        $this->assertSame(Product::STATUS_INACTIVE, $connected->masterProduct->fresh()->status);

        // Bulk aktifkan kembali.
        $this->actingAs($user)->post(route('products.bulk'), [
            'action' => 'activate',
            'ids' => [$connected->id],
        ])->assertRedirect();

        $this->assertSame(Product::STATUS_ACTIVE, $connected->fresh()->status);

        // Bulk kategori.
        $this->actingAs($user)->post(route('products.bulk'), [
            'action' => 'category',
            'ids' => [$connected->id, $local->id],
            'category_id' => '555001',
        ])->assertRedirect();

        $this->assertSame('555001', $connected->fresh()->category_id);
        $this->assertSame('555001', $local->fresh()->category_id);
        $this->assertSame('555001', $connected->masterProduct->fresh()->category_id);

        // Bulk ekspor CSV.
        $export = $this->actingAs($user)->post(route('products.bulk'), [
            'action' => 'export',
            'ids' => [$connected->id, $local->id],
        ]);

        $export->assertOk();
        $this->assertStringContainsString('text/csv', (string) $export->headers->get('content-type'));
        $csv = $export->streamedContent();
        $this->assertStringContainsString('Produk Terhubung', $csv);
        $this->assertStringContainsString('Produk Lokal', $csv);
        $this->assertStringContainsString($connected->masterProduct->fresh()->internal_code, $csv);
    }

    public function test_bulk_delete_removes_owned_products_and_ignores_other_users_products(): void
    {
        $this->fakeShopee();

        $user = User::factory()->create();
        $shopeeShop = $this->makeShop($user);
        $tiktokShop = $this->makeShop($user, 'tiktok', false);
        $otherUser = User::factory()->create();
        $otherShop = $this->makeShop($otherUser, 'lazada', false);

        $connected = $this->makeListing($user, $shopeeShop, ['external_item_id' => '7001', 'name' => 'Produk Terhubung Hapus'], 4);
        $local = $this->makeListing($user, $tiktokShop, [
            'external_item_id' => 'LOCAL-DEL01',
            'name' => 'Produk Lokal Hapus',
            'metadata' => ['source' => 'local'],
            'sync_status' => Product::SYNC_NOT_CONNECTED,
        ], 2);
        $otherProduct = $this->makeListing($otherUser, $otherShop, ['external_item_id' => '7002', 'name' => 'Produk Pengguna Lain'], 1);

        $response = $this->actingAs($user)->post(route('products.bulk'), [
            'action' => 'delete',
            'ids' => [$connected->id, $local->id, $otherProduct->id],
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('success');

        $this->assertDatabaseMissing('products', ['id' => $connected->id]);
        $this->assertDatabaseMissing('products', ['id' => $local->id]);
        $this->assertDatabaseMissing('product_variations', ['product_id' => $connected->id]);
        $this->assertDatabaseMissing('product_variations', ['product_id' => $local->id]);
        $this->assertDatabaseHas('products', ['id' => $otherProduct->id]);

        Http::assertSent(fn ($request) => str_contains($request->url(), '/product/delete_item'));
    }

    public function test_catalog_sync_never_touches_inventory_and_existing_stock_sync_still_works(): void
    {
        $user = User::factory()->create();
        $shop = $this->makeShop($user);
        $product = $this->makeListing($user, $shop, ['external_item_id' => '5001', 'price' => 65000], 10);
        $variation = $product->variations()->firstOrFail();

        $this->fakeShopee();

        // Sinkronisasi katalog penuh tidak boleh mengirim update_stock.
        $this->actingAs($user)->post(route('products.sync', $product->id), [
            'fields' => ['name', 'description', 'price', 'variations', 'status'],
        ])->assertSessionHas('success');

        Http::assertNotSent(fn ($request) => str_contains($request->url(), '/api/v2/product/update_stock'));
        $this->assertSame(10, (int) $variation->fresh()->stock_available);
        $this->assertSame(10, (int) $product->fresh()->stock_available);

        // Alur stok yang sudah ada tetap mengirim stok ke marketplace.
        $this->actingAs($user)->put(route('inventory.stock.update', $variation->id), [
            'stock_available' => 25,
            'stock_po' => 0,
        ])->assertSessionHas('success');

        $this->assertSame(25, (int) $variation->fresh()->stock_available);
        $this->assertSame(25, (int) $product->fresh()->stock_available);

        Http::assertSent(function ($request) {
            return str_contains($request->url(), '/api/v2/product/update_stock')
                && (int) ($request->data()['stock_list'][0]['seller_stock'][0]['stock'] ?? -1) === 25;
        });
    }

    public function test_catalog_actions_are_isolated_between_users_and_stores(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $shop = $this->makeShop($owner);
        $product = $this->makeListing($owner, $shop, ['external_item_id' => '6001'], 5);

        $conflict = CatalogConflict::query()->create([
            'user_id' => $owner->id,
            'master_product_id' => $product->master_product_id,
            'product_id' => $product->id,
            'shop_id' => $shop->id,
            'field' => 'price',
            'local_value' => '50000.00',
            'remote_value' => '55000.00',
            'status' => CatalogConflict::STATUS_OPEN,
        ]);

        $channel = ProductChannel::query()->create([
            'product_id' => $product->id,
            'marketplace_id' => $shop->marketplace_id,
            'shop_id' => $shop->id,
            'channel_code' => 'shopee',
            'status' => ProductChannel::STATUS_ACTIVE,
            'external_item_id' => '6001',
        ]);

        // Pengguna lain tidak bisa memakai toko milik owner untuk impor.
        $this->fakeShopee();
        $this->actingAs($other)->post(route('products.import.preview'), ['shop_id' => $shop->id])
            ->assertSessionHasErrors('shop_id');

        // Pengguna lain tidak bisa menyentuh listing, konflik, channel, atau bulk milik owner.
        $this->actingAs($other)->post(route('products.sync', $product->id), ['fields' => ['name']])->assertNotFound();
        $this->actingAs($other)->post(route('products.pull', $product->id))->assertNotFound();
        $this->actingAs($other)->post(route('products.conflicts.resolve', [$product->id, $conflict->id]), ['choice' => 'remote'])->assertNotFound();
        $this->actingAs($other)->delete(route('products.channels.disconnect', [$product->id, $channel->id]))->assertNotFound();

        $this->actingAs($other)->post(route('products.bulk'), [
            'action' => 'deactivate',
            'ids' => [$product->id],
        ])->assertRedirect(route('products.index'));

        $this->assertSame(Product::STATUS_ACTIVE, $product->fresh()->status);
        $this->assertSame(CatalogConflict::STATUS_OPEN, $conflict->fresh()->status);
        $this->assertDatabaseHas('product_channels', ['id' => $channel->id]);

        // Riwayat milik owner tidak terlihat oleh pengguna lain.
        CatalogSyncLog::query()->create([
            'user_id' => $owner->id,
            'product_id' => $product->id,
            'shop_id' => $shop->id,
            'marketplace_id' => $shop->marketplace_id,
            'direction' => CatalogSyncLog::DIRECTION_EXPORT,
            'action' => 'update',
            'status' => CatalogSyncLog::STATUS_SUCCESS,
            'message' => 'Rahasia owner',
        ]);

        $this->actingAs($other)->get(route('products.sync.index'))
            ->assertOk()
            ->assertDontSee('Rahasia owner');
    }

    public function test_owner_can_disconnect_channel_without_deleting_marketplace_product(): void
    {
        $user = User::factory()->create();
        $shop = $this->makeShop($user, 'tiktok', false);
        $product = $this->makeListing($user, $shop, ['external_item_id' => 'LOCAL-CH01', 'metadata' => ['source' => 'local'], 'sync_status' => Product::SYNC_NOT_CONNECTED], 2);

        $channel = ProductChannel::query()->create([
            'product_id' => $product->id,
            'marketplace_id' => $shop->marketplace_id,
            'shop_id' => $shop->id,
            'channel_code' => 'tiktok',
            'status' => ProductChannel::STATUS_PENDING,
        ]);

        $this->actingAs($user)->delete(route('products.channels.disconnect', [$product->id, $channel->id]))
            ->assertRedirect(route('products.show', ['product' => $product->id, 'tab' => 'marketplace']))
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('product_channels', ['id' => $channel->id]);
        $this->assertDatabaseHas('products', ['id' => $product->id]);
        $this->assertDatabaseHas('catalog_sync_logs', [
            'product_id' => $product->id,
            'action' => 'disconnect',
            'status' => CatalogSyncLog::STATUS_SUCCESS,
        ]);
    }

    public function test_product_index_paginates_and_preserves_filter_query_string(): void
    {
        $user = User::factory()->create();
        $shop = $this->makeShop($user, 'tiktok', false);

        for ($i = 1; $i <= 16; $i++) {
            $this->makeListing($user, $shop, [
                'external_item_id' => 'LOCAL-PAGE'.$i,
                'name' => sprintf('Produk Halaman %02d', $i),
                'metadata' => ['source' => 'local'],
                'sync_status' => Product::SYNC_NOT_CONNECTED,
            ], 1);
        }

        $this->actingAs($user)->get(route('products.index'))
            ->assertOk()
            ->assertSee('Produk Halaman 01')
            ->assertDontSee('Produk Halaman 16');

        $this->actingAs($user)->get(route('products.index', ['page' => 2, 'status' => 'active']))
            ->assertOk()
            ->assertSee('Produk Halaman 16')
            ->assertDontSee('Produk Halaman 01')
            ->assertSee('status=active', false);
    }

    public function test_primary_store_channel_is_not_counted_as_a_second_marketplace_listing(): void
    {
        $user = User::factory()->create();
        $shop = $this->makeShop($user);
        $product = $this->makeListing($user, $shop, ['external_item_id' => '8001'], 4);

        ProductChannel::query()->create([
            'product_id' => $product->id,
            'marketplace_id' => $shop->marketplace_id,
            'shop_id' => $shop->id,
            'channel_code' => 'shopee',
            'status' => ProductChannel::STATUS_ACTIVE,
            'external_item_id' => '8001',
        ]);

        $this->actingAs($user)->get(route('products.index'))
            ->assertOk()
            ->assertSee('1 listing')
            ->assertDontSee('2 listing');

        $this->actingAs($user)->get(route('products.show', ['product' => $product->id, 'tab' => 'marketplace']))
            ->assertOk()
            ->assertSee('Belum ada channel tambahan');

        $this->assertSame(1, $product->fresh(['channels'])->connectedListingCount());
    }

    public function test_import_page_renders_store_options_and_capability_notes(): void
    {
        $user = User::factory()->create();
        $shopee = $this->makeShop($user);
        $tiktok = $this->makeShop($user, 'tiktok', false);

        $this->actingAs($user)->get(route('products.import'))
            ->assertOk()
            ->assertSee('Pilih Toko Sumber')
            ->assertSee('Ambil Produk dari Marketplace')
            ->assertSee($shopee->name)
            ->assertSee($tiktok->name)
            ->assertSee('Shopee')
            ->assertSee('TikTok Shop');
    }

    public function test_automatic_shopee_product_sync_detects_conflicts_without_overwriting_local_data(): void
    {
        $user = User::factory()->create();
        $shop = $this->makeShop($user);
        $product = $this->makeListing($user, $shop, [
            'external_item_id' => '7001',
            'name' => 'Nama Lokal Terjaga',
            'description' => 'Deskripsi lokal',
            'sku' => 'LOC-7001',
            'price' => 80000,
        ], 6);

        $this->fakeShopee([
            'partner.shopeemobile.com/api/v2/product/get_item_list*' => Http::response([
                'error' => '',
                'response' => ['item' => [['item_id' => 7001, 'item_status' => 'NORMAL']], 'has_next_page' => false],
            ]),
            'partner.shopeemobile.com/api/v2/product/get_item_base_info*' => Http::response([
                'error' => '',
                'response' => ['item_list' => [[
                    'item_id' => 7001,
                    'item_name' => 'Nama Berubah di Shopee',
                    'description' => 'Deskripsi lokal',
                    'item_sku' => 'LOC-7001',
                    'price_info' => [['currency' => 'IDR', 'original_price' => 85000, 'current_price' => 85000]],
                    'stock_info_v2' => ['seller_stock' => [['stock' => 2]]],
                    'has_model' => false,
                    'item_status' => 'NORMAL',
                ]]],
            ]),
        ]);

        $result = app(\App\Services\Shopee\ShopeeProductService::class)->syncProducts($shop);
        $this->assertSame(1, $result['saved']);

        $product->refresh();
        $this->assertSame('Nama Lokal Terjaga', $product->name);
        $this->assertEquals(80000, (float) $product->price);
        $this->assertSame(6, (int) $product->stock_available);
        $this->assertSame(Product::SYNC_PENDING, $product->sync_status);

        $conflicts = $product->openConflicts()->pluck('field')->sort()->values()->all();
        $this->assertSame(['name', 'price'], $conflicts);
    }
}
