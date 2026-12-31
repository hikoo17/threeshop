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
use App\Models\StockMovementAttachment;
use App\Models\StockMovementAudit;
use App\Models\User;
use App\Services\Product\OrderStockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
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
        $this->actingAs($user)->post(route('stock.movements.cancel', $outgoing->id), [
            'reason' => 'Salah catat penjualan',
        ])->assertRedirect();
        $this->assertSame(15, (int) $variation->refresh()->stock_available);
        $this->assertDatabaseHas('stock_movements', [
            'id' => $outgoing->id,
            'status' => 'cancelled',
            'cancel_reason' => 'Salah catat penjualan',
        ]);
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
            'transaction_category' => 'marketplace_order',
            'reference_no' => 'ORDER-1001',
            'quantity' => 4,
            'stock_before' => 10,
            'stock_after' => 6,
        ]);

        $this->actingAs($user)->post(route('stock.movements.store'), [
            'variation_id' => $variation->id,
            'type' => StockMovement::TYPE_OUT,
            'transaction_category' => 'marketplace_order',
            'quantity' => 1,
            'reference_no' => 'ORDER-1001',
            'channel' => 'Shopee',
        ])->assertSessionHasErrors('reference_no');
        $this->assertSame(6, (int) $variation->refresh()->stock_available);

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

    public function test_order_can_create_backorder_when_stock_is_empty_and_po_arrival_covers_it(): void
    {
        $user = User::factory()->create();
        $variation = $this->makeStockProduct($user);
        $variation->update(['stock_available' => 0, 'stock_po' => 5]);
        $product = $variation->product;
        $product->update(['external_item_id' => '2002']);

        $order = Order::query()->create([
            'user_id' => $user->id,
            'marketplace_id' => $product->marketplace_id,
            'shop_id' => $product->shop_id,
            'external_order_id' => 'ORDER-2002',
            'status' => 'READY_TO_SHIP',
            'status_group' => 'pending',
            'currency' => 'IDR',
            'total_amount' => 40000,
            'items_count' => 1,
            'items_quantity' => 2,
        ]);

        OrderItem::query()->create([
            'order_id' => $order->id,
            'shop_id' => $product->shop_id,
            'external_item_id' => '2002',
            'external_model_id' => '0',
            'item_name' => 'Produk Stok',
            'quantity' => 2,
            'unit_price' => 20000,
            'original_price' => 20000,
            'line_total' => 40000,
            'currency' => 'IDR',
        ]);

        $service = app(OrderStockService::class);
        $service->syncOrder($order->refresh()->load('items'));

        $variation->refresh();
        $this->assertSame(0, (int) $variation->stock_available);
        $this->assertSame(2, (int) $variation->backorder_qty);
        $this->assertSame(5, (int) $variation->stock_po);
        $this->actingAs($user)->get(route('stock.index'))->assertOk()->assertSee('Backorder');

        $this->actingAs($user)->post(route('stock.movements.store'), [
            'variation_id' => $variation->id,
            'type' => StockMovement::TYPE_IN,
            'transaction_category' => 'purchase',
            'quantity' => 5,
            'unit_cost' => 10000,
            'occurred_at' => now()->toDateString(),
        ])->assertRedirect();

        $variation->refresh();
        $this->assertSame(3, (int) $variation->stock_available);
        $this->assertSame(0, (int) $variation->backorder_qty);
        $this->assertSame(0, (int) $variation->stock_po);
    }

    public function test_transaction_categories_audit_stock_and_idempotency(): void
    {
        $user = User::factory()->create();
        $variation = $this->makeStockProduct($user);
        $baseUrl = route('stock.movements.store');

        $this->actingAs($user)->post($baseUrl, [
            'variation_id' => $variation->id,
            'type' => 'in',
            'transaction_category' => 'purchase',
            'quantity' => 5,
            'unit_cost' => 12000,
            'discount' => 1000,
            'extra_cost' => 500,
            'supplier_name' => 'PT Sumber Jaya',
            'purchase_order_no' => 'PO-2026-001',
            'reference_no' => 'INV-001',
            'channel' => 'Supplier',
            'occurred_at' => now()->toDateString(),
            'idempotency_key' => 'purchase-key-1',
        ])->assertRedirect();

        $purchase = StockMovement::query()->where('idempotency_key', 'purchase-key-1')->firstOrFail();
        $this->assertSame('purchase', $purchase->transaction_category);
        $this->assertSame(10, $purchase->stock_before);
        $this->assertSame(15, $purchase->stock_after);
        $this->assertSame('PT Sumber Jaya', $purchase->supplier_name);
        $this->assertSame('PO-2026-001', $purchase->purchase_order_no);
        $this->assertEquals(59500, (float) $purchase->total_amount);
        $this->assertSame(15, (int) $variation->refresh()->stock_available);
        $this->assertEquals(12000, (float) $variation->cost_price);

        $this->actingAs($user)->post($baseUrl, [
            'variation_id' => $variation->id,
            'type' => 'in',
            'transaction_category' => 'purchase',
            'quantity' => 5,
            'unit_cost' => 12000,
            'occurred_at' => now()->toDateString(),
            'idempotency_key' => 'purchase-key-1',
        ])->assertRedirect();

        $this->assertSame(1, StockMovement::query()->where('idempotency_key', 'purchase-key-1')->count());
        $this->assertSame(15, (int) $variation->refresh()->stock_available);

        $this->actingAs($user)->post($baseUrl, [
            'variation_id' => $variation->id,
            'type' => 'in',
            'transaction_category' => 'customer_return',
            'quantity' => 2,
            'condition' => 'damaged',
            'reference_no' => 'RET-001',
            'occurred_at' => now()->toDateString(),
        ])->assertRedirect();

        $damagedReturn = StockMovement::query()->where('reference_no', 'RET-001')->firstOrFail();
        $this->assertSame(15, $damagedReturn->stock_before);
        $this->assertSame(15, $damagedReturn->stock_after);
        $this->assertFalse($damagedReturn->metadata['affects_stock']);
        $this->assertSame(15, (int) $variation->refresh()->stock_available);

        $this->actingAs($user)->delete(route('stock.movements.destroy', $damagedReturn->id))->assertRedirect();
        $this->assertSame(15, (int) $variation->refresh()->stock_available);

        $this->actingAs($user)->post($baseUrl, [
            'variation_id' => $variation->id,
            'type' => 'in',
            'transaction_category' => 'opening_stock',
            'quantity' => 4,
            'unit_cost' => 11000,
            'occurred_at' => now()->toDateString(),
        ])->assertRedirect();
        $this->assertSame(19, (int) $variation->refresh()->stock_available);
        $this->assertEquals(11000, (float) $variation->cost_price);

        $this->actingAs($user)->post($baseUrl, [
            'variation_id' => $variation->id,
            'type' => 'in',
            'transaction_category' => 'customer_return',
            'quantity' => 1,
            'condition' => 'sellable',
            'occurred_at' => now()->toDateString(),
        ])->assertRedirect();
        $this->assertSame(20, (int) $variation->refresh()->stock_available);
        $this->assertEquals(11000, (float) $variation->cost_price);

        $this->actingAs($user)->post($baseUrl, [
            'variation_id' => $variation->id,
            'type' => 'in',
            'transaction_category' => 'adjustment_in',
            'quantity' => 2,
            'note' => 'Selisih hitung stok',
            'occurred_at' => now()->toDateString(),
        ])->assertRedirect();
        $this->assertSame(22, (int) $variation->refresh()->stock_available);
        $this->assertEquals(11000, (float) $variation->cost_price);

        $this->actingAs($user)->post($baseUrl, [
            'variation_id' => $variation->id,
            'type' => 'out',
            'transaction_category' => 'sale_manual',
            'quantity' => 2,
            'unit_price' => 25000,
            'discount' => 1000,
            'channel' => 'Manual',
            'occurred_at' => now()->toDateString(),
        ])->assertRedirect();
        $sale = StockMovement::query()->where('transaction_category', 'sale_manual')->firstOrFail();
        $this->assertEquals(49000, (float) $sale->total_amount);
        $this->assertSame(20, (int) $variation->refresh()->stock_available);

        $outCases = [
            ['internal_use', 'internal_purpose', 'Pemakaian toko'],
            ['damaged', 'damage_type', 'Pecah'],
            ['lost', 'lost_reason', 'Hilang saat kirim'],
            ['supplier_return', 'supplier_name', 'PT Sumber Jaya'],
            ['adjustment_out', 'note', 'Koreksi stok'],
        ];

        foreach ($outCases as [$category, $field, $value]) {
            $this->actingAs($user)->post($baseUrl, [
                'variation_id' => $variation->id,
                'type' => 'out',
                'transaction_category' => $category,
                'quantity' => 1,
                $field => $value,
                'occurred_at' => now()->toDateString(),
            ])->assertRedirect();

            $row = StockMovement::query()->where('transaction_category', $category)->firstOrFail();
            $this->assertSame(0.0, (float) $row->unit_price);
            $this->assertEquals(11000, (float) $row->total_amount);
            $this->assertSame((int) $row->stock_before - 1, (int) $row->stock_after);
        }

        $this->assertSame(15, (int) $variation->refresh()->stock_available);

        $this->actingAs($user)->post($baseUrl, [
            'variation_id' => $variation->id,
            'type' => 'out',
            'transaction_category' => 'purchase',
            'quantity' => 1,
            'occurred_at' => now()->toDateString(),
        ])->assertSessionHasErrors('transaction_category');

        $this->actingAs($user)->get(route('stock.history', ['category' => 'damaged']))->assertOk()->assertSee('Barang Rusak / Cacat');
    }

    public function test_history_detail_attachments_and_export_work(): void
    {
        $user = User::factory()->create();
        $variation = $this->makeStockProduct($user);
        $baseUrl = route('stock.movements.store');

        $this->actingAs($user)->post($baseUrl, [
            'variation_id' => $variation->id,
            'type' => 'in',
            'transaction_category' => 'purchase',
            'quantity' => 5,
            'supplier_name' => 'PT Sumber Jaya',
            'purchase_order_no' => 'PO-77',
            'reference_no' => 'INV-77',
            'occurred_at' => now()->toDateString(),
            'attachments' => [
                UploadedFile::fake()->image('barang.jpg'),
                UploadedFile::fake()->create('invoice.pdf', 120, 'application/pdf'),
            ],
        ])->assertRedirect();

        $movement = StockMovement::query()->firstOrFail();
        $this->assertNotNull($movement->transaction_no);
        $this->assertSame('recorded', $movement->status);
        $this->assertCount(2, $movement->attachments);
        $this->assertDatabaseHas('stock_movement_audits', [
            'stock_movement_id' => $movement->id,
            'action' => 'created',
        ]);

        $variation->update(['stock_available' => 999]);

        $detail = $this->actingAs($user)->getJson(route('stock.movements.detail', $movement->id))
            ->assertOk()
            ->assertJsonPath('transaction_no', $movement->transaction_no)
            ->assertJsonPath('product.name', 'Produk Stok')
            ->assertJsonPath('stock.before', 10)
            ->assertJsonPath('stock.after', 15)
            ->assertJsonPath('status_label', 'Tercatat')
            ->assertJsonCount(2, 'attachments')
            ->assertJsonPath('activity.0.action', 'created')
            ->json();

        $this->assertTrue($detail['attachments'][0]['is_image']);
        $this->assertFalse($detail['attachments'][1]['is_image']);
        $this->assertStringContainsString(route('stock.attachments.show', $movement->attachments->first()->id), $detail['attachments'][0]['url']);

        $attachmentResponse = $this->actingAs($user)->get($detail['attachments'][0]['url']);
        $attachmentResponse->assertOk();

        $otherUser = User::factory()->create();
        $this->actingAs($otherUser)->getJson(route('stock.movements.detail', $movement->id))->assertNotFound();

        $this->actingAs($user)->post($baseUrl, [
            'variation_id' => $variation->id,
            'type' => 'in',
            'transaction_category' => 'adjustment_in',
            'quantity' => 2,
            'note' => 'Penyesuaian audit',
            'occurred_at' => now()->toDateString(),
        ])->assertRedirect();

        $noAttachment = StockMovement::query()->where('transaction_category', 'adjustment_in')->firstOrFail();
        $this->actingAs($user)->getJson(route('stock.movements.detail', $noAttachment->id))
            ->assertOk()
            ->assertJsonCount(0, 'attachments');

        $this->actingAs($user)->get(route('stock.history', ['supplier' => 'PT Sumber Jaya']))
            ->assertOk()
            ->assertSee('Produk Stok')
            ->assertSee('Lihat Detail');

        $export = $this->actingAs($user)->get(route('stock.history.export', ['category' => 'purchase']));
        $export->assertOk();
        $this->assertStringContainsString('text/csv', (string) $export->headers->get('content-type'));
        $content = $export->streamedContent();
        $this->assertStringContainsString('INV-77', $content);
        $this->assertStringContainsString('PT Sumber Jaya', $content);
        $this->assertStringNotContainsString('Penyesuaian audit', $content);

        foreach (StockMovementAttachment::query()->pluck('file_path') as $path) {
            @unlink(public_path($path));
        }
    }

    public function test_stock_list_export_returns_excel_workbook(): void
    {
        $user = User::factory()->create();
        $this->makeStockProduct($user);

        $csv = $this->actingAs($user)->get(route('stock.export'));
        $csv->assertOk();
        $this->assertStringContainsString('text/csv', (string) $csv->headers->get('content-type'));

        $response = $this->actingAs($user)->get(route('stock.export.excel'));
        $response->assertOk();
        $this->assertStringContainsString('spreadsheetml.sheet', (string) $response->headers->get('content-type'));
        $content = $response->streamedContent();
        $this->assertStringStartsWith('PK', $content);

        $tmp = tempnam(sys_get_temp_dir(), 'xlsx-stock-');
        file_put_contents($tmp, $content);
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($tmp) === true);
        $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
        $this->assertNotFalse($sheet);
        $this->assertStringContainsString('LAPORAN REKAP PERSEDIAAN BARANG', $sheet);
        $this->assertStringContainsString('autoFilter', (string) $zip->getFromName('xl/tables/table1.xml'));
        $zip->close();
        @unlink($tmp);
    }

    public function test_stock_movement_excel_export_returns_workbook(): void
    {
        $user = User::factory()->create();
        $variation = $this->makeStockProduct($user);

        $this->actingAs($user)->post(route('stock.movements.store'), [
            'variation_id' => $variation->id,
            'type' => 'in',
            'transaction_category' => 'purchase',
            'quantity' => 3,
            'unit_cost' => 10000,
            'occurred_at' => now()->toDateString(),
        ])->assertRedirect();

        $this->actingAs($user)->post(route('stock.movements.store'), [
            'variation_id' => $variation->id,
            'type' => 'out',
            'transaction_category' => 'sale_manual',
            'quantity' => 1,
            'unit_price' => 25000,
            'reference_no' => 'INV-XLSX',
            'occurred_at' => now()->toDateString(),
        ])->assertRedirect();

        $response = $this->actingAs($user)->get(route('stock.movements.export'));
        $response->assertOk();
        $this->assertStringContainsString('spreadsheetml.sheet', (string) $response->headers->get('content-type'));
        $content = $response->streamedContent();
        $this->assertStringStartsWith('PK', $content);

        $tmp = tempnam(sys_get_temp_dir(), 'xlsx-test-');
        file_put_contents($tmp, $content);
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($tmp) === true);
        $sheet1 = $zip->getFromName('xl/worksheets/sheet1.xml');
        $sheet2 = $zip->getFromName('xl/worksheets/sheet2.xml');
        $this->assertNotFalse($sheet1);
        $this->assertNotFalse($sheet2);
        $this->assertStringContainsString('PLATFORM', $sheet1);
        $this->assertStringContainsString('KETERANGAN', $sheet1);
        $this->assertStringContainsString('NAMA TOKO', $sheet2);
        $this->assertStringContainsString('autoFilter', (string) $zip->getFromName('xl/tables/table2.xml'));
        $zip->close();
        @unlink($tmp);
    }

    public function test_transaction_correction_and_cancellation_keep_audit_history(): void
    {
        $user = User::factory()->create();
        $variation = $this->makeStockProduct($user);
        $baseUrl = route('stock.movements.store');

        $this->actingAs($user)->post($baseUrl, [
            'variation_id' => $variation->id,
            'type' => 'in',
            'transaction_category' => 'purchase',
            'quantity' => 5,
            'supplier_name' => 'Toko Lama',
            'occurred_at' => now()->toDateString(),
        ])->assertRedirect();
        $movement = StockMovement::query()->firstOrFail();

        $this->actingAs($user)->putJson(route('stock.movements.update', $movement->id), [
            'quantity' => 7,
            'supplier_name' => 'Toko Baru',
            'correction_reason' => 'Kesalahan jumlah penerimaan',
        ])->assertOk()->assertJsonPath('message', 'Transaksi berhasil dikoreksi.');

        $movement->refresh();
        $this->assertSame(7, (int) $movement->quantity);
        $this->assertSame(17, (int) $variation->refresh()->stock_available);
        $this->assertSame('corrected', $movement->status);
        $this->assertSame('Toko Baru', $movement->supplier_name);
        $this->assertSame(10, (int) $movement->stock_before);
        $this->assertSame(17, (int) $movement->stock_after);
        $this->assertSame('Kesalahan jumlah penerimaan', $movement->correction_reason);
        $this->assertDatabaseHas('stock_movement_audits', [
            'stock_movement_id' => $movement->id,
            'user_id' => $user->id,
            'action' => 'corrected',
            'reason' => 'Kesalahan jumlah penerimaan',
        ]);

        $detail = $this->actingAs($user)->getJson(route('stock.movements.detail', $movement->id))
            ->assertOk()
            ->assertJsonPath('status_label', 'Dikoreksi')
            ->assertJsonPath('corrected.reason', 'Kesalahan jumlah penerimaan')
            ->assertJsonFragment(['action' => 'corrected', 'action_label' => 'Transaksi dikoreksi'])
            ->json();
        $this->assertCount(2, $detail['activity']);

        $this->actingAs($user)->postJson(route('stock.movements.cancel', $movement->id), [
            'reason' => 'Salah input transaksi',
        ])->assertOk()->assertJsonPath('message', 'Transaksi berhasil dibatalkan dan stok disesuaikan.');

        $movement->refresh();
        $this->assertSame('cancelled', $movement->status);
        $this->assertSame(10, (int) $variation->refresh()->stock_available);
        $this->assertNotNull($movement->cancelled_at);
        $this->assertSame($user->id, (int) $movement->cancelled_by);
        $this->assertSame('Salah input transaksi', $movement->cancel_reason);
        $this->assertDatabaseHas('stock_movements', ['id' => $movement->id]);
        $this->assertDatabaseHas('stock_movement_audits', [
            'stock_movement_id' => $movement->id,
            'action' => 'cancelled',
            'reason' => 'Salah input transaksi',
        ]);

        $this->actingAs($user)->getJson(route('stock.movements.detail', $movement->id))
            ->assertOk()
            ->assertJsonPath('status_label', 'Dibatalkan')
            ->assertJsonPath('can_cancel', false)
            ->assertJsonPath('can_correct', false)
            ->assertJsonPath('cancelled.reason', 'Salah input transaksi');

        $this->actingAs($user)->postJson(route('stock.movements.cancel', $movement->id), [
            'reason' => 'Coba lagi',
        ])->assertStatus(422);
    }
}
