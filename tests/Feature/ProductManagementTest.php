<?php

namespace Tests\Feature;

use App\Models\Marketplace;
use App\Models\MarketplaceConnection;
use App\Models\Product;
use App\Models\ProductVariation;
use App\Models\Shop;
use App\Models\User;
use App\Services\Shopee\ShopeeInventoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class ProductManagementTest extends TestCase
{
    use RefreshDatabase;

    private function makeShop(User $user, bool $mock = false, string $marketplaceCode = 'shopee', ?string $externalShopId = null): Shop
    {
        $marketplace = Marketplace::query()->firstOrCreate(['code' => $marketplaceCode], ['name' => ucfirst($marketplaceCode)]);
        $externalShopId ??= 'SHOP-'.uniqid();

        $connection = MarketplaceConnection::query()->create([
            'user_id' => $user->id,
            'marketplace_id' => $marketplace->id,
            'name' => ($mock ? 'Simulasi ' : 'Toko ').$externalShopId,
            'external_account_id' => 'acc-'.$externalShopId,
            'account_type' => 'shop',
            'status' => 'connected',
            'is_mock' => $mock,
        ]);

        return Shop::query()->create([
            'user_id' => $user->id,
            'marketplace_id' => $marketplace->id,
            'marketplace_connection_id' => $connection->id,
            'external_shop_id' => $externalShopId,
            'name' => ($mock ? 'Toko Simulasi' : 'Toko Shopee').' '.$externalShopId,
            'region' => 'ID',
            'currency' => 'IDR',
            'status' => 'connected',
            'is_mock' => $mock,
        ]);
    }

    /**
     * @param  array<int, array<string, mixed>>  $variants
     */
    private function createProduct(User $user, Shop $shop, array $variants, string $name = 'Kaos Polos'): Product
    {
        $this->actingAs($user)->post(route('products.store'), [
            'shop_id' => $shop->id,
            'name' => $name,
            'status' => Product::STATUS_ACTIVE,
            'category_id' => '100012',
            'description' => 'Bahan katun nyaman.',
            'original_price' => 90000,
            'variants' => $variants,
        ])->assertSessionHasNoErrors();

        return Product::query()->latest('id')->firstOrFail();
    }

    public function test_user_can_create_local_product_with_variants_and_po_stock(): void
    {
        $user = User::factory()->create();
        $shop = $this->makeShop($user);

        $response = $this->actingAs($user)->post(route('products.store'), [
            'shop_id' => $shop->id,
            'name' => 'Kaos Polos',
            'status' => Product::STATUS_ACTIVE,
            'category_id' => '100012',
            'description' => 'Bahan katun nyaman.',
            'original_price' => 90000,
            'variants' => [
                ['name' => 'Merah L', 'sku' => 'KAOS-MRL', 'price' => 75000, 'stock_available' => 8, 'stock_po' => 100],
                ['name' => 'Biru M', 'sku' => 'KAOS-BRM', 'price' => 70000, 'stock_available' => 0, 'stock_po' => 250000, 'is_po' => 1, 'po_days' => 7, 'po_note' => 'Estimasi produksi 7 hari kerja'],
            ],
        ]);

        $product = Product::query()->firstOrFail();
        $response->assertRedirect(route('products.show', $product->id));

        $this->assertStringStartsWith('LOCAL-', $product->external_item_id);
        $this->assertSame('Kaos Polos', $product->name);
        $this->assertSame($user->id, $product->user_id);
        $this->assertSame($shop->id, $product->shop_id);
        $this->assertSame(8, (int) $product->stock_available);
        $this->assertSame(250100, (int) $product->stock_po);
        $this->assertSame(2, (int) $product->variations_count);
        $this->assertTrue((bool) $product->has_model);
        $this->assertEquals(70000, (float) $product->price);
        $this->assertEquals(90000, (float) $product->original_price);
        $this->assertSame('local', $product->metadata['source'] ?? null);
        $this->assertNull($product->synced_at);
        $this->assertTrue((bool) $product->is_po);
        $this->assertSame(7, (int) $product->po_days);
        $this->assertSame('Estimasi produksi 7 hari kerja', $product->po_note);

        $variations = $product->variations()->orderBy('name')->get();
        $this->assertCount(2, $variations);
        $this->assertSame('Biru M', $variations[0]->name);
        $this->assertSame(0, (int) $variations[0]->stock_available);
        $this->assertSame(250000, (int) $variations[0]->stock_po);
        $this->assertTrue((bool) $variations[0]->is_po);
        $this->assertSame(7, (int) $variations[0]->po_days);
        $this->assertSame('Estimasi produksi 7 hari kerja', $variations[0]->po_note);
        $this->assertFalse((bool) $variations[1]->is_po);
        $this->assertStringStartsWith('LOC-M-', $variations[0]->external_model_id);
        $this->assertSame('Merah L', $variations[1]->name);
        $this->assertSame(8, (int) $variations[1]->stock_available);
        $this->assertSame(100, (int) $variations[1]->stock_po);
        $this->assertStringStartsWith('LOC-M-', $variations[1]->external_model_id);

        // Stok PO boleh jauh lebih besar dari stok asli.
        $this->assertGreaterThan((int) $product->stock_available, (int) $product->stock_po);

        $this->actingAs($user)->get(route('products.show', $product->id))
            ->assertOk()
            ->assertSee('Kaos Polos')
            ->assertDontSee('250.100');

        $this->actingAs($user)->get(route('products.index'))
            ->assertOk()
            ->assertSee('Kaos Polos')
            ->assertDontSee('250.100');

        $this->actingAs($user)->get(route('inventory.index'))
            ->assertOk()
            ->assertSee('Kaos Polos')
            ->assertSee('Pre-Order');

        $summary = app(ShopeeInventoryService::class)->summary($user->id, [$shop->id], 5);
        $this->assertSame(8, $summary['total_stock']);
        $this->assertSame(250100, $summary['total_stock_po']);
        $this->assertSame(2, $summary['total_variations']);
        $this->assertSame(1, $summary['in_stock']);
        $this->assertSame(1, $summary['pre_order']);
        $this->assertSame(0, $summary['out_of_stock']);
        $this->assertSame(0, $summary['low_stock']);
    }

    public function test_create_form_renders_for_user_with_real_shop_and_edit_form_renders_for_owned_product(): void
    {
        $user = User::factory()->create();
        $shop = $this->makeShop($user);

        $this->actingAs($user)->get(route('products.create'))
            ->assertOk()
            ->assertSee('Tambah Produk')
            ->assertSee('Tambah variasi')
            ->assertSee($shop->name);

        $product = $this->createProduct($user, $shop, [
            ['name' => 'Merah L', 'sku' => 'KAOS-MRL', 'price' => 75000, 'stock_available' => 8, 'stock_po' => 100],
        ]);

        $this->actingAs($user)->get(route('products.edit', $product->id))
            ->assertOk()
            ->assertSee('Edit Produk')
            ->assertSee('Kaos Polos')
            ->assertSee('KAOS-MRL');
    }

    public function test_single_variant_without_name_is_saved_as_default_variation(): void
    {
        $user = User::factory()->create();
        $shop = $this->makeShop($user);

        $product = $this->createProduct($user, $shop, [
            ['name' => '', 'sku' => 'TUNGGAL-1', 'price' => 45000, 'stock_available' => 3, 'stock_po' => 12],
        ], 'Produk Tunggal');

        $this->assertFalse((bool) $product->has_model);
        $this->assertSame(0, (int) $product->variations_count);
        $this->assertSame(3, (int) $product->stock_available);
        $this->assertSame(12, (int) $product->stock_po);

        $variation = $product->variations()->firstOrFail();
        $this->assertSame('0', (string) $variation->external_model_id);
        $this->assertSame('Default', $variation->name);
        $this->assertSame(12, (int) $variation->stock_po);
    }

    public function test_user_can_update_product_and_replace_variants(): void
    {
        $user = User::factory()->create();
        $shop = $this->makeShop($user);

        $product = $this->createProduct($user, $shop, [
            ['name' => 'Merah L', 'sku' => 'KAOS-MRL', 'price' => 75000, 'stock_available' => 8, 'stock_po' => 100],
            ['name' => 'Biru M', 'sku' => 'KAOS-BRM', 'price' => 70000, 'stock_available' => 0, 'stock_po' => 250000],
        ]);

        $first = $product->variations()->where('name', 'Merah L')->firstOrFail();
        $removed = $product->variations()->where('name', 'Biru M')->firstOrFail();

        $response = $this->actingAs($user)->put(route('products.update', $product->id), [
            'name' => 'Kaos Polos Premium',
            'status' => Product::STATUS_ACTIVE,
            'description' => 'Versi premium.',
            'original_price' => 100000,
            'variants' => [
                ['id' => $first->id, 'name' => 'Merah XL', 'sku' => 'KAOS-MRXL', 'price' => 80000, 'stock_available' => 2, 'stock_po' => 50],
                ['name' => 'Hijau S', 'sku' => 'KAOS-HJS', 'price' => 65000, 'stock_available' => 10, 'stock_po' => 5],
            ],
        ]);

        $response->assertRedirect(route('products.show', $product->id));
        $product->refresh();

        $this->assertSame('Kaos Polos Premium', $product->name);
        $this->assertStringStartsWith('LOCAL-', $product->external_item_id);
        $this->assertSame(2, (int) $product->variations_count);
        $this->assertTrue((bool) $product->has_model);
        $this->assertSame(12, (int) $product->stock_available);
        $this->assertSame(55, (int) $product->stock_po);
        $this->assertEquals(65000, (float) $product->price);
        $this->assertEquals(100000, (float) $product->original_price);

        $this->assertDatabaseMissing('product_variations', ['id' => $removed->id]);

        $first->refresh();
        $this->assertSame('Merah XL', $first->name);
        $this->assertSame(2, (int) $first->stock_available);
        $this->assertSame(50, (int) $first->stock_po);

        $added = $product->variations()->where('name', 'Hijau S')->firstOrFail();
        $this->assertStringStartsWith('LOC-M-', $added->external_model_id);
        $this->assertSame(10, (int) $added->stock_available);
        $this->assertSame(5, (int) $added->stock_po);

        $this->actingAs($user)->get(route('products.edit', $product->id))
            ->assertOk()
            ->assertSee('Kaos Polos Premium')
            ->assertSee('Merah XL')
            ->assertSee('Hijau S');
    }

    public function test_user_can_upload_image_and_delete_product_with_its_variations(): void
    {
        $user = User::factory()->create();
        $shop = $this->makeShop($user);
        $image = UploadedFile::fake()->image('produk.jpg', 120, 120);

        $this->actingAs($user)->post(route('products.store'), [
            'shop_id' => $shop->id,
            'name' => 'Produk Bergambar',
            'status' => Product::STATUS_ACTIVE,
            'image' => $image,
            'variants' => [
                ['name' => 'Ukuran A', 'sku' => 'IMG-A', 'price' => 20000, 'stock_available' => 5, 'stock_po' => 0],
            ],
        ])->assertSessionHasNoErrors();

        $product = Product::query()->firstOrFail();
        $this->assertStringStartsWith('/uploads/products/', (string) $product->image_url);
        $imagePath = public_path(ltrim((string) $product->image_url, '/'));
        $this->assertFileExists($imagePath);
        $this->assertSame(1, $product->variations()->count());

        $this->actingAs($user)->delete(route('products.destroy', $product->id))
            ->assertRedirect(route('products.index'));

        $this->assertDatabaseMissing('products', ['id' => $product->id]);
        $this->assertDatabaseMissing('product_variations', ['product_id' => $product->id]);
        $this->assertFileDoesNotExist($imagePath);
    }

    public function test_inventory_can_update_real_and_po_stock_for_owned_variation(): void
    {
        $user = User::factory()->create();
        $shop = $this->makeShop($user);

        $product = $this->createProduct($user, $shop, [
            ['name' => 'Merah L', 'sku' => 'KAOS-MRL', 'price' => 75000, 'stock_available' => 8, 'stock_po' => 100],
        ]);
        $product->forceFill(['is_po' => true, 'po_days' => 7])->save();
        $product->variations()->update(['is_po' => true, 'po_days' => 7]);
        $variation = $product->variations()->firstOrFail();

        $response = $this->actingAs($user)->put(route('inventory.stock.update', $variation->id), [
            'stock_available' => 0,
            'stock_po' => 999999,
        ]);

        $response->assertStatus(302)->assertSessionHas('success');

        $variation->refresh();
        $this->assertSame(0, (int) $variation->stock_available);
        $this->assertSame(999999, (int) $variation->stock_po);

        $product->refresh();
        $this->assertSame(0, (int) $product->stock_available);
        $this->assertSame(999999, (int) $product->stock_po);

        $this->assertSame(
            ShopeeInventoryService::INDICATOR_PRE_ORDER,
            ShopeeInventoryService::indicator((int) $variation->stock_available, 5, (int) $variation->stock_po),
        );

        $this->actingAs($user)->get(route('inventory.index', ['indicator' => 'pre_order']))
            ->assertOk()
            ->assertSee('Kaos Polos')
            ->assertSee('999.999');

        // Stok asli 0 dan stok PO 0 berarti habis.
        $this->actingAs($user)->put(route('inventory.stock.update', $variation->id), [
            'stock_available' => 0,
            'stock_po' => 0,
        ])->assertSessionHas('success');

        $product->refresh();
        $this->assertSame(0, (int) $product->stock_po);

        $this->actingAs($user)->get(route('inventory.index', ['indicator' => 'pre_order']))
            ->assertOk()
            ->assertDontSee('KAOS-MRL');

        $this->actingAs($user)->get(route('inventory.index', ['indicator' => 'out_of_stock']))
            ->assertOk()
            ->assertSee('KAOS-MRL');
    }

    public function test_user_cannot_manage_products_or_stock_of_other_user_or_mock_shop(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $shop = $this->makeShop($owner);
        $mockShop = $this->makeShop($owner, true);
        $otherShop = $this->makeShop($other);

        $product = $this->createProduct($owner, $shop, [
            ['name' => 'Merah L', 'sku' => 'KAOS-MRL', 'price' => 75000, 'stock_available' => 8, 'stock_po' => 100],
        ]);
        $variation = $product->variations()->firstOrFail();

        $this->actingAs($other)->get(route('products.show', $product->id))->assertNotFound();
        $this->actingAs($other)->get(route('products.edit', $product->id))->assertNotFound();
        $this->actingAs($other)->put(route('products.update', $product->id), [
            'name' => 'Diambil alih',
            'status' => Product::STATUS_ACTIVE,
            'variants' => [
                ['id' => $variation->id, 'name' => 'X', 'price' => 1, 'stock_available' => 0, 'stock_po' => 0],
            ],
        ])->assertNotFound();
        $this->actingAs($other)->delete(route('products.destroy', $product->id))->assertNotFound();
        $this->actingAs($other)->put(route('inventory.stock.update', $variation->id), [
            'stock_available' => 99,
            'stock_po' => 99,
        ])->assertNotFound();

        $this->assertDatabaseHas('products', ['id' => $product->id, 'name' => 'Kaos Polos']);

        // Tidak bisa membuat produk di toko simulasi atau toko milik pengguna lain.
        $this->actingAs($owner)->post(route('products.store'), [
            'shop_id' => $mockShop->id,
            'name' => 'Produk Simulasi',
            'status' => Product::STATUS_ACTIVE,
            'variants' => [
                ['name' => 'A', 'price' => 1000, 'stock_available' => 1, 'stock_po' => 0],
            ],
        ])->assertSessionHasErrors('shop_id');

        $this->actingAs($owner)->post(route('products.store'), [
            'shop_id' => $otherShop->id,
            'name' => 'Produk Toko Lain',
            'status' => Product::STATUS_ACTIVE,
            'variants' => [
                ['name' => 'A', 'price' => 1000, 'stock_available' => 1, 'stock_po' => 0],
            ],
        ])->assertSessionHasErrors('shop_id');

        $this->assertDatabaseMissing('products', ['name' => 'Produk Simulasi']);
        $this->assertDatabaseMissing('products', ['name' => 'Produk Toko Lain']);
    }

    public function test_stock_po_is_optional_and_po_can_be_enabled_with_estimate(): void
    {
        $user = User::factory()->create();
        $shop = $this->makeShop($user);

        $this->actingAs($user)->post(route('products.store'), [
            'shop_id' => $shop->id,
            'name' => 'Produk Pre-Order',
            'status' => Product::STATUS_ACTIVE,
            'variants' => [
                ['name' => 'Default', 'price' => 50000, 'stock_available' => 0, 'is_po' => 1, 'po_days' => 5],
            ],
        ])->assertSessionHasNoErrors();

        $product = Product::query()->firstOrFail();
        $variation = $product->variations()->firstOrFail();
        $this->assertTrue((bool) $product->is_po);
        $this->assertSame(5, (int) $product->po_days);
        $this->assertSame(0, (int) $product->stock_po);
        $this->assertTrue((bool) $variation->is_po);
        $this->assertSame(5, (int) $variation->po_days);
        $this->actingAs($user)->get(route('products.show', $product->id))
            ->assertOk()
            ->assertSee('Pre-Order')
            ->assertSee('5 hari');
    }
    public function test_product_validation_rejects_incomplete_or_invalid_variants(): void
    {
        $user = User::factory()->create();
        $shop = $this->makeShop($user);

        // Lebih dari satu varian wajib memiliki nama.
        $this->actingAs($user)->post(route('products.store'), [
            'shop_id' => $shop->id,
            'name' => 'Produk Validasi',
            'status' => Product::STATUS_ACTIVE,
            'variants' => [
                ['name' => 'A', 'price' => 10000, 'stock_available' => 1, 'stock_po' => 0],
                ['name' => '', 'price' => 10000, 'stock_available' => 1, 'stock_po' => 0],
            ],
        ])->assertSessionHasErrors('variants.1.name');

        // Stok tidak boleh negatif.
        $this->actingAs($user)->post(route('products.store'), [
            'shop_id' => $shop->id,
            'name' => 'Produk Validasi',
            'status' => Product::STATUS_ACTIVE,
            'variants' => [
                ['name' => 'A', 'price' => 10000, 'stock_available' => -1, 'stock_po' => -5],
            ],
        ])->assertSessionHasErrors(['variants.0.stock_available', 'variants.0.stock_po']);

        $this->assertDatabaseCount('products', 0);
    }

    public function test_product_variation_images_are_saved_on_create_and_update(): void
    {
        $user = User::factory()->create();
        $shop = $this->makeShop($user);

        $this->actingAs($user)->post(route('products.store'), [
            'shop_id' => $shop->id,
            'name' => 'Produk Gambar Varian',
            'status' => Product::STATUS_ACTIVE,
            'category_id' => '100012',
            'variants' => [
                ['name' => 'Merah', 'price' => 10000, 'stock_available' => 1, 'image' => UploadedFile::fake()->image('merah.png')],
                ['name' => 'Biru', 'price' => 12000, 'stock_available' => 2, 'image' => UploadedFile::fake()->image('biru.png')],
            ],
        ])->assertSessionHasNoErrors();

        $product = Product::query()->latest('id')->firstOrFail();
        $variations = $product->variations()->orderBy('id')->get();
        $this->assertCount(2, $variations);
        $this->assertNotNull($variations[0]->image_url);
        $this->assertNotNull($variations[1]->image_url);
        $oldImage = $variations[0]->image_url;

        $this->actingAs($user)->put(route('products.update', $product->id), [
            'name' => 'Produk Gambar Varian',
            'status' => Product::STATUS_ACTIVE,
            'category_id' => '100012',
            'variants' => [
                ['id' => $variations[0]->id, 'name' => 'Merah', 'price' => 10000, 'stock_available' => 1, 'image' => UploadedFile::fake()->image('merah-baru.png')],
                ['id' => $variations[1]->id, 'name' => 'Biru', 'price' => 12000, 'stock_available' => 2, 'image' => UploadedFile::fake()->image('biru-baru.png')],
            ],
        ])->assertSessionHasNoErrors();

        $this->assertNotSame($oldImage, $variations[0]->fresh()->image_url);
        $this->assertNotNull($variations[1]->fresh()->image_url);
    }

    public function test_stock_indicator_matrix(): void
    {
        $threshold = 5;

        $this->assertSame(ShopeeInventoryService::INDICATOR_IN, ShopeeInventoryService::indicator(6, $threshold, 0));
        $this->assertSame(ShopeeInventoryService::INDICATOR_IN, ShopeeInventoryService::indicator(10, $threshold, 100));
        $this->assertSame(ShopeeInventoryService::INDICATOR_LOW, ShopeeInventoryService::indicator(5, $threshold, 0));
        $this->assertSame(ShopeeInventoryService::INDICATOR_LOW, ShopeeInventoryService::indicator(1, $threshold, 0));
        $this->assertSame(ShopeeInventoryService::INDICATOR_PRE_ORDER, ShopeeInventoryService::indicator(0, $threshold, 1));
        $this->assertSame(ShopeeInventoryService::INDICATOR_PRE_ORDER, ShopeeInventoryService::indicator(0, $threshold, 999999));
        $this->assertSame(ShopeeInventoryService::INDICATOR_OUT, ShopeeInventoryService::indicator(0, $threshold, 0));

        $this->assertSame('Tersedia', ShopeeInventoryService::INDICATOR_LABELS[ShopeeInventoryService::INDICATOR_IN]);
        $this->assertSame('Stok Menipis', ShopeeInventoryService::INDICATOR_LABELS[ShopeeInventoryService::INDICATOR_LOW]);
        $this->assertSame('Pre-Order', ShopeeInventoryService::INDICATOR_LABELS[ShopeeInventoryService::INDICATOR_PRE_ORDER]);
        $this->assertSame('Stok Habis', ShopeeInventoryService::INDICATOR_LABELS[ShopeeInventoryService::INDICATOR_OUT]);
    }
}
