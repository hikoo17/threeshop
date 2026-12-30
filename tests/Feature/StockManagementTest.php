<?php

namespace Tests\Feature;

use App\Models\Marketplace;
use App\Models\MarketplaceConnection;
use App\Models\Product;
use App\Models\ProductVariation;
use App\Models\Shop;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StockManagementTest extends TestCase
{
    use RefreshDatabase;

    private function makeStockProduct(User $user): ProductVariation
    {
        $marketplace = Marketplace::query()->firstOrCreate(['code' => 'shopee'], ['name' => 'Shopee']);
        $connection = MarketplaceConnection::query()->create([
            'user_id' => $user->id,
            'marketplace_id' => $marketplace->id,
            'name' => 'Toko Tes',
            'external_account_id' => 'acc-stock',
            'account_type' => 'shop',
            'status' => 'connected',
            'is_mock' => false,
        ]);
        $shop = Shop::query()->create([
            'user_id' => $user->id,
            'marketplace_id' => $marketplace->id,
            'marketplace_connection_id' => $connection->id,
            'external_shop_id' => 'SHOP-STOCK',
            'name' => 'Toko Stok',
            'region' => 'ID',
            'currency' => 'IDR',
            'status' => 'connected',
            'is_mock' => false,
        ]);

        $product = Product::query()->create([
            'user_id' => $user->id,
            'marketplace_id' => $marketplace->id,
            'shop_id' => $shop->id,
            'external_item_id' => 'LOCAL-STOCK',
            'name' => 'Produk Stok',
            'description' => 'Produk uji stok',
            'category_id' => '300332',
            'sku' => 'STK-001',
            'currency' => 'IDR',
            'price' => 20000,
            'original_price' => 20000,
            'stock_available' => 10,
            'status' => Product::STATUS_ACTIVE,
            'raw_status' => 'LOCAL',
            'has_model' => false,
        ]);

        return ProductVariation::query()->create([
            'product_id' => $product->id,
            'shop_id' => $shop->id,
            'external_model_id' => '0',
            'name' => 'Default',
            'sku' => 'STK-001',
            'price' => 20000,
            'cost_price' => 10000,
            'original_price' => 20000,
            'stock_available' => 10,
            'stock_po' => 0,
            'status' => 'LOCAL',
        ]);
    }

    public function test_stock_page_and_in_out_movements_update_main_stock(): void
    {
        $user = User::factory()->create();
        $variation = $this->makeStockProduct($user);

        $this->actingAs($user)->get(route('stock.index'))->assertOk();
        $this->actingAs($user)->get(route('stock.index', ['tab' => 'masuk']))->assertOk();
        $this->actingAs($user)->get(route('stock.index', ['tab' => 'keluar']))->assertOk();

        $this->actingAs($user)->post(route('stock.movements.store'), [
            'variation_id' => $variation->id,
            'type' => StockMovement::TYPE_IN,
            'quantity' => 5,
            'unit_cost' => 12000,
            'occurred_at' => now()->toDateString(),
        ])->assertRedirect();

        $variation->refresh();
        $this->assertSame(15, (int) $variation->stock_available);
        $this->assertEquals(12000, (float) $variation->cost_price);
        $this->assertDatabaseHas('stock_movements', ['variation_id' => $variation->id, 'type' => 'in', 'quantity' => 5]);

        $this->actingAs($user)->post(route('stock.movements.store'), [
            'variation_id' => $variation->id,
            'type' => StockMovement::TYPE_OUT,
            'quantity' => 3,
            'unit_price' => 20000,
            'channel' => 'Shopee',
            'reference_no' => 'INV-001',
            'occurred_at' => now()->toDateString(),
        ])->assertRedirect();

        $this->assertSame(12, (int) $variation->refresh()->stock_available);
        $this->assertDatabaseHas('stock_movements', ['variation_id' => $variation->id, 'type' => 'out', 'quantity' => 3]);

        $this->actingAs($user)->post(route('stock.movements.store'), [
            'variation_id' => $variation->id,
            'type' => StockMovement::TYPE_OUT,
            'quantity' => 999,
        ])->assertSessionHasErrors('quantity');

        $this->assertSame(12, (int) $variation->refresh()->stock_available);

        $outgoing = StockMovement::query()->where('type', 'out')->firstOrFail();
        $this->actingAs($user)->delete(route('stock.movements.destroy', $outgoing->id))->assertRedirect();
        $this->assertSame(15, (int) $variation->refresh()->stock_available);
        $this->assertDatabaseMissing('stock_movements', ['id' => $outgoing->id]);
    }
}
