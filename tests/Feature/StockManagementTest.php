<?php

namespace Tests\Feature;

use App\Models\Marketplace;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\MarketplaceConnection;
use App\Models\Product;
use App\Models\ProductVariation;
use App\Models\Shop;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\Product\OrderStockService;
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
        $this->actingAs($user)->get(route('stock.in'))->assertOk();
        $this->actingAs($user)->get(route('stock.out'))->assertOk();
        $this->actingAs($user)->get(route('stock.history'))->assertOk();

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

        $this->actingAs($user)->put(route('stock.cost.update'), [
            'variation_id' => $variation->id,
            'cost_price' => 15000,
        ])->assertRedirect();
        $this->assertEquals(15000, (float) $variation->refresh()->cost_price);

        $this->actingAs($user)->put(route('stock.po.update'), [
            'variation_id' => $variation->id,
            'stock_po' => 7,
        ])->assertRedirect();
        $this->assertSame(7, (int) $variation->refresh()->stock_po);

        $this->actingAs($user)->put(route('stock.minimum.update'), [
            'variation_id' => $variation->id,
            'min_stock' => 20,
        ])->assertRedirect();
        $this->assertSame(20, (int) $variation->refresh()->min_stock);

        $this->actingAs($user)->get(route('stock.index', ['stock_status' => 'menipis']))->assertOk()->assertSee('Produk Stok');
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

    public function test_synced_order_creates_outgoing_stock_and_cancelled_order_restores_it(): void
    {
        $user = User::factory()->create();
        $variation = $this->makeStockProduct($user);
        $product = $variation->product;
        $product->update(['external_item_id' => '1001']);

        $order = Order::query()->create([
            'user_id' => $user->id,
            'marketplace_id' => $product->marketplace_id,
            'shop_id' => $product->shop_id,
            'external_order_id' => 'ORDER-1001',
            'status' => 'READY_TO_SHIP',
            'status_group' => 'pending',
            'currency' => 'IDR',
            'total_amount' => 80000,
            'items_count' => 1,
            'items_quantity' => 4,
        ]);

        OrderItem::query()->create([
            'order_id' => $order->id,
            'shop_id' => $product->shop_id,
            'external_item_id' => '1001',
            'external_model_id' => '0',
            'item_name' => 'Produk Stok',
            'quantity' => 4,
            'unit_price' => 20000,
            'original_price' => 20000,
            'line_total' => 80000,
            'currency' => 'IDR',
        ]);

        $service = app(OrderStockService::class);
        $service->syncOrder($order->refresh()->load('items'));
        $this->assertSame(6, (int) $variation->refresh()->stock_available);
        $this->assertDatabaseHas('stock_movements', [
            'variation_id' => $variation->id,
            'type' => 'out',
            'source' => 'order',
            'reference_no' => 'ORDER-1001',
            'quantity' => 4,
        ]);

        $service->syncOrder($order->refresh()->load('items'));
        $this->assertSame(6, (int) $variation->refresh()->stock_available);

        $order->update(['status' => 'CANCELLED', 'status_group' => 'cancelled']);
        $service->syncOrder($order->refresh()->load('items'));
        $this->assertSame(10, (int) $variation->refresh()->stock_available);
        $this->assertDatabaseMissing('stock_movements', [
            'variation_id' => $variation->id,
            'source' => 'order',
            'reference_no' => 'ORDER-1001',
        ]);
    }
}
