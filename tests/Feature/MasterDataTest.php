<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Marketplace;
use App\Models\MarketplaceConnection;
use App\Models\MasterProduct;
use App\Models\Product;
use App\Models\Shop;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MasterDataTest extends TestCase
{
    use RefreshDatabase;

    private function makeShop(User $user): Shop
    {
        $marketplace = Marketplace::query()->firstOrCreate(['code' => 'shopee'], ['name' => 'Shopee']);
        $externalShopId = 'SHOP-'.uniqid();

        $connection = MarketplaceConnection::query()->create([
            'user_id' => $user->id,
            'marketplace_id' => $marketplace->id,
            'name' => 'Toko '.$externalShopId,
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
            'name' => 'Toko '.$externalShopId,
            'region' => 'ID',
            'currency' => 'IDR',
            'status' => 'connected',
            'is_mock' => false,
        ]);
    }

    public function test_default_categories_and_units_are_seeded(): void
    {
        $this->assertSame(9, Category::query()->count());
        $this->assertSame(5, Unit::query()->count());
        $this->assertDatabaseHas('categories', ['name' => 'Radiator Hose', 'slug' => 'radiator-hose']);
        $this->assertDatabaseHas('units', ['name' => 'Piece', 'abbreviation' => 'pcs']);
    }

    public function test_user_can_create_update_and_delete_category(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('categories.store'), [
            'name' => 'Interior',
            'description' => 'Produk interior kendaraan',
            'is_active' => '1',
        ])->assertRedirect(route('categories.index'))->assertSessionHasNoErrors();

        $category = Category::query()->where('name', 'Interior')->firstOrFail();
        $this->assertSame('interior', $category->slug);
        $this->assertTrue($category->is_active);

        $this->actingAs($user)->put(route('categories.update', $category->id), [
            'name' => 'Interior Kabin',
            'description' => 'Updated',
            'is_active' => '0',
        ])->assertRedirect(route('categories.index'))->assertSessionHasNoErrors();

        $category->refresh();
        $this->assertSame('Interior Kabin', $category->name);
        $this->assertSame('interior-kabin', $category->slug);
        $this->assertFalse($category->is_active);

        $this->actingAs($user)->post(route('categories.store'), [
            'name' => 'Interior Kabin',
            'is_active' => '1',
        ])->assertSessionHasErrors('name');

        $this->actingAs($user)->delete(route('categories.destroy', $category->id))
            ->assertRedirect(route('categories.index'));

        $this->assertDatabaseMissing('categories', ['id' => $category->id]);
    }

    public function test_category_delete_is_blocked_when_used_by_product(): void
    {
        $user = User::factory()->create();
        $shop = $this->makeShop($user);
        $category = Category::query()->where('name', 'Turbo')->firstOrFail();
        $unit = Unit::query()->where('abbreviation', 'pcs')->firstOrFail();

        $this->actingAs($user)->post(route('products.store'), [
            'shop_id' => $shop->id,
            'name' => 'Produk Turbo',
            'status' => Product::STATUS_ACTIVE,
            'product_category_id' => $category->id,
            'unit_id' => $unit->id,
            'variants' => [
                ['name' => 'Standard', 'sku' => 'TRB-1', 'price' => 100000, 'stock_available' => 2, 'stock_po' => 0],
            ],
        ])->assertSessionHasNoErrors();

        $this->actingAs($user)->delete(route('categories.destroy', $category->id))
            ->assertRedirect(route('categories.index'))
            ->assertSessionHas('error');

        $this->assertDatabaseHas('categories', ['id' => $category->id]);
    }

    public function test_user_can_create_update_and_delete_unit(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('units.store'), [
            'name' => 'Box',
            'abbreviation' => 'box',
            'is_active' => '1',
        ])->assertRedirect(route('units.index'))->assertSessionHasNoErrors();

        $unit = Unit::query()->where('abbreviation', 'box')->firstOrFail();

        $this->actingAs($user)->put(route('units.update', $unit->id), [
            'name' => 'Dus',
            'abbreviation' => 'dus',
            'is_active' => '0',
        ])->assertRedirect(route('units.index'))->assertSessionHasNoErrors();

        $unit->refresh();
        $this->assertSame('Dus', $unit->name);
        $this->assertSame('dus', $unit->abbreviation);
        $this->assertFalse($unit->is_active);

        $this->actingAs($user)->post(route('units.store'), [
            'name' => 'Duplicate',
            'abbreviation' => 'dus',
            'is_active' => '1',
        ])->assertSessionHasErrors('abbreviation');

        $this->actingAs($user)->delete(route('units.destroy', $unit->id))
            ->assertRedirect(route('units.index'));

        $this->assertDatabaseMissing('units', ['id' => $unit->id]);
    }

    public function test_unit_delete_is_blocked_when_used_by_product(): void
    {
        $user = User::factory()->create();
        $shop = $this->makeShop($user);
        $category = Category::query()->where('name', 'Vacuum')->firstOrFail();
        $unit = Unit::query()->where('abbreviation', 'm')->firstOrFail();

        $this->actingAs($user)->post(route('products.store'), [
            'shop_id' => $shop->id,
            'name' => 'Produk Selang',
            'status' => Product::STATUS_ACTIVE,
            'product_category_id' => $category->id,
            'unit_id' => $unit->id,
            'variants' => [
                ['name' => 'Per Meter', 'sku' => 'SLG-1', 'price' => 20000, 'stock_available' => 10, 'stock_po' => 0],
            ],
        ])->assertSessionHasNoErrors();

        $this->actingAs($user)->delete(route('units.destroy', $unit->id))
            ->assertRedirect(route('units.index'))
            ->assertSessionHas('error');

        $this->assertDatabaseHas('units', ['id' => $unit->id]);
    }

    public function test_product_category_unit_and_grouping_are_saved_and_updated(): void
    {
        $user = User::factory()->create();
        $shop = $this->makeShop($user);
        $turbo = Category::query()->where('name', 'Turbo')->firstOrFail();
        $blower = Category::query()->where('name', 'Blower')->firstOrFail();
        $piece = Unit::query()->where('abbreviation', 'pcs')->firstOrFail();
        $set = Unit::query()->where('abbreviation', 'set')->firstOrFail();

        $this->actingAs($user)->post(route('products.store'), [
            'shop_id' => $shop->id,
            'name' => 'Produk Kategori A',
            'status' => Product::STATUS_ACTIVE,
            'category_id' => 'GRUP-A',
            'product_category_id' => $turbo->id,
            'unit_id' => $piece->id,
            'variants' => [
                ['name' => 'Standard', 'sku' => 'KAT-A', 'price' => 100000, 'stock_available' => 4, 'stock_po' => 0],
            ],
        ])->assertSessionHasNoErrors();

        $product = Product::query()->where('name', 'Produk Kategori A')->firstOrFail();
        $master = MasterProduct::query()->findOrFail($product->master_product_id);

        $this->assertSame($turbo->id, (int) $product->product_category_id);
        $this->assertSame($piece->id, (int) $product->unit_id);
        $this->assertSame('GRUP-A', $product->category_id);
        $this->assertSame($turbo->id, (int) $master->product_category_id);
        $this->assertSame($piece->id, (int) $master->unit_id);
        $this->assertSame('GRUP-A', $master->category_id);

        $this->actingAs($user)->put(route('products.update', $product->id), [
            'name' => 'Produk Kategori A',
            'status' => Product::STATUS_ACTIVE,
            'category_id' => 'GRUP-B',
            'product_category_id' => $blower->id,
            'unit_id' => $set->id,
            'variants' => [
                ['id' => $product->variations()->firstOrFail()->id, 'name' => 'Standard', 'sku' => 'KAT-A', 'price' => 100000, 'stock_available' => 4, 'stock_po' => 0],
            ],
        ])->assertSessionHasNoErrors();

        $product->refresh();
        $master->refresh();
        $this->assertSame($blower->id, (int) $product->product_category_id);
        $this->assertSame($set->id, (int) $product->unit_id);
        $this->assertSame('GRUP-B', $product->category_id);
        $this->assertSame($blower->id, (int) $master->product_category_id);
        $this->assertSame($set->id, (int) $master->unit_id);
        $this->assertSame('GRUP-B', $master->category_id);

        $this->actingAs($user)->get(route('products.show', $product->id))
            ->assertOk()
            ->assertSee('Kategori Barang')
            ->assertSee('Satuan Barang')
            ->assertSee('Groupping')
            ->assertSee('Blower')
            ->assertSee('GRUP-B');
    }

    public function test_product_index_can_filter_by_product_category(): void
    {
        $user = User::factory()->create();
        $shop = $this->makeShop($user);
        $turbo = Category::query()->where('name', 'Turbo')->firstOrFail();
        $blower = Category::query()->where('name', 'Blower')->firstOrFail();
        $piece = Unit::query()->where('abbreviation', 'pcs')->firstOrFail();

        $created = [];

        foreach ([['Produk Turbo Filter', $turbo], ['Produk Blower Filter', $blower]] as [$name, $category]) {
            $this->actingAs($user)->post(route('products.store'), [
                'shop_id' => $shop->id,
                'name' => $name,
                'status' => Product::STATUS_ACTIVE,
                'product_category_id' => $category->id,
                'unit_id' => $piece->id,
                'variants' => [
                    ['name' => 'Standard', 'sku' => 'SKU-'.uniqid(), 'price' => 10000, 'stock_available' => 1, 'stock_po' => 0],
                ],
            ])->assertSessionHasNoErrors();

            $created[$name] = Product::query()->where('name', $name)->firstOrFail();
        }

        $this->actingAs($user)->get(route('products.index', ['product_category' => $turbo->id]))
            ->assertOk()
            ->assertSee(route('products.show', $created['Produk Turbo Filter']->id), false)
            ->assertDontSee(route('products.show', $created['Produk Blower Filter']->id), false);
    }

    public function test_master_data_pages_and_product_form_render(): void
    {
        $user = User::factory()->create();
        $this->makeShop($user);

        $this->actingAs($user)->get(route('categories.index'))
            ->assertOk()
            ->assertSee('Kategori Barang')
            ->assertSee('Radiator Hose');

        $this->actingAs($user)->get(route('units.index'))
            ->assertOk()
            ->assertSee('Satuan Barang')
            ->assertSee('Piece');

        $this->actingAs($user)->get(route('products.create'))
            ->assertOk()
            ->assertSee('Kategori Barang')
            ->assertSee('Satuan Barang')
            ->assertSee('Groupping');

        $this->actingAs($user)->get(route('products.index'))
            ->assertOk()
            ->assertSee('Kategori Barang')
            ->assertSee('Groupping');
    }
}
