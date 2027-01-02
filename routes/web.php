<?php

use App\Http\Controllers\AnalyticsController;
use App\Http\Controllers\Api\HealthController;
use App\Http\Controllers\Api\IntegrationController as ApiIntegrationController;
use App\Http\Controllers\Api\ShopController as ApiShopController;
use App\Http\Controllers\Api\SyncController as ApiSyncController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\ConnectionController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\IntegrationOAuthController;
use App\Http\Controllers\InventoryController;
use App\Http\Controllers\LogisticsApiController;
use App\Http\Controllers\LogisticsController;
use App\Http\Controllers\MockConsentController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\ShopController;
use App\Http\Controllers\StockController;
use App\Http\Controllers\ShopeePushController;
use App\Http\Controllers\StoreContextController;
use App\Http\Controllers\SyncController;
use App\Http\Controllers\SyncLogController;
use App\Http\Controllers\TrackingController;
use App\Http\Controllers\UnitController;
use Illuminate\Support\Facades\Route;

// Segmen {marketplace} hanya boleh berisi kode yang didukung.
Route::pattern('marketplace', 'shopee|tiktok');

Route::get('/', function () {
    return auth()->check()
        ? redirect()->route('dashboard')
        : redirect()->route('login');
});

/*
|--------------------------------------------------------------------------
| Health check (publik, tanpa data sensitif)
|--------------------------------------------------------------------------
*/
Route::get('/api/health', HealthController::class)->name('api.health');

/*
|--------------------------------------------------------------------------
| Autentikasi (tamu)
|--------------------------------------------------------------------------
*/
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store'])
        ->middleware('throttle:login')
        ->name('login.store');

    Route::get('/register', [RegisteredUserController::class, 'create'])->name('register');
    Route::post('/register', [RegisteredUserController::class, 'store'])
        ->middleware('throttle:login')
        ->name('register.store');
});

/*
|--------------------------------------------------------------------------
| Callback OAuth (publik; identitas user diambil dari state server-side)
|--------------------------------------------------------------------------
*/
Route::get('/integrations/{marketplace}/callback', [IntegrationOAuthController::class, 'callback'])
    ->middleware('throttle:oauth-callback')
    ->name('integrations.callback');

/*
|--------------------------------------------------------------------------
| Callback Push Mechanism Shopee (publik; diverifikasi signature HMAC)
|--------------------------------------------------------------------------
*/
Route::post('/integrations/shopee/push', [ShopeePushController::class, 'handle'])
    ->name('integrations.shopee.push');

/*
|--------------------------------------------------------------------------
| Area terautentikasi
|--------------------------------------------------------------------------
*/
Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');

    Route::get('/dashboard', DashboardController::class)->name('dashboard');

    // Marketplace Connections
    Route::get('/connections', [ConnectionController::class, 'index'])->name('connections.index');

    Route::get('/integrations/{marketplace}/connect', [IntegrationOAuthController::class, 'connect'])
        ->middleware('throttle:oauth-connect')
        ->name('integrations.connect');

    Route::post('/integrations/shopee/push/register', [ShopeePushController::class, 'register'])
        ->name('integrations.shopee.push.register');

    // Alur consent internal untuk mode simulasi (tetap melewati callback + state)
    Route::get('/integrations/{marketplace}/mock/consent', [MockConsentController::class, 'show'])
        ->middleware('throttle:mock-consent')
        ->name('mock.consent');
    Route::post('/integrations/{marketplace}/mock/consent', [MockConsentController::class, 'submit'])
        ->middleware('throttle:mock-consent')
        ->name('mock.consent.submit');

    // Shop Management
    Route::get('/shops', [ShopController::class, 'index'])->name('shops.index');
    Route::get('/shops/{shop}', [ShopController::class, 'show'])->whereNumber('shop')->name('shops.show');
    Route::post('/shops/{shop}/sync', [ShopController::class, 'sync'])->whereNumber('shop')->name('shops.sync');
    Route::delete('/shops/{shop}', [ShopController::class, 'destroy'])->whereNumber('shop')->name('shops.destroy');

    // Global store selector
    Route::get('/store/select', StoreContextController::class)->name('store.select');

    // Sinkronisasi manual (semua toko / toko terpilih)
    Route::post('/sync', SyncController::class)->middleware('throttle:api-user')->name('sync.run');

    // Order Management — snapshot Shopee Order API (multi-toko)
    Route::get('/orders', [OrderController::class, 'index'])->name('orders.index');
    Route::get('/orders/{order}', [OrderController::class, 'show'])->whereNumber('order')->name('orders.show');

    // Package Tracking — snapshot Shopee Logistics API
    Route::get('/tracking', [TrackingController::class, 'index'])->name('tracking.index');
    Route::get('/tracking/{order}', [TrackingController::class, 'show'])->whereNumber('order')->name('tracking.show');
    Route::post('/tracking/{order}/rajaongkir', [TrackingController::class, 'trackWithRajaOngkir'])->whereNumber('order')->name('tracking.rajaongkir');

    // Logistics Command Center
    Route::get('/logistics', [LogisticsController::class, 'index'])->name('logistics.index');

    // Master Data - kategori & satuan barang
    Route::get('/categories', [CategoryController::class, 'index'])->name('categories.index');
    Route::post('/categories', [CategoryController::class, 'store'])->name('categories.store');
    Route::put('/categories/{category}', [CategoryController::class, 'update'])->whereNumber('category')->name('categories.update');
    Route::delete('/categories/{category}', [CategoryController::class, 'destroy'])->whereNumber('category')->name('categories.destroy');

    Route::get('/units', [UnitController::class, 'index'])->name('units.index');
    Route::post('/units', [UnitController::class, 'store'])->name('units.store');
    Route::put('/units/{unit}', [UnitController::class, 'update'])->whereNumber('unit')->name('units.update');
    Route::delete('/units/{unit}', [UnitController::class, 'destroy'])->whereNumber('unit')->name('units.destroy');

    // Products - katalog produk & stok
    Route::get('/products', [ProductController::class, 'index'])->name('products.index');
    Route::get('/products/create', [ProductController::class, 'create'])->name('products.create');
    Route::post('/products', [ProductController::class, 'store'])->name('products.store');
    Route::get('/products/import', [ProductController::class, 'importForm'])->name('products.import');
    Route::post('/products/import/preview', [ProductController::class, 'importPreview'])->name('products.import.preview');
    Route::post('/products/import', [ProductController::class, 'importStore'])->name('products.import.store');
    Route::get('/products/sync', [ProductController::class, 'syncIndex'])->name('products.sync.index');
    Route::post('/products/bulk', [ProductController::class, 'bulk'])->name('products.bulk');
    Route::post('/products/{product}/sync', [ProductController::class, 'syncProduct'])->whereNumber('product')->name('products.sync');
    Route::post('/products/{product}/pull', [ProductController::class, 'pullProduct'])->whereNumber('product')->name('products.pull');
    Route::post('/products/{product}/conflicts/{conflict}/resolve', [ProductController::class, 'resolveConflict'])
        ->whereNumber('product')
        ->whereNumber('conflict')
        ->name('products.conflicts.resolve');
    Route::delete('/products/{product}/channels/{channel}', [ProductController::class, 'disconnectChannel'])
        ->whereNumber('product')
        ->whereNumber('channel')
        ->name('products.channels.disconnect');
    Route::post('/products/{product}/publish', [ProductController::class, 'publish'])->whereNumber('product')->name('products.publish');
    Route::get('/products/{product}/edit', [ProductController::class, 'edit'])->whereNumber('product')->name('products.edit');
    Route::put('/products/{product}/po', [ProductController::class, 'updatePo'])->whereNumber('product')->name('products.po.update');
    Route::put('/products/{product}', [ProductController::class, 'update'])->whereNumber('product')->name('products.update');
    Route::delete('/products/{product}', [ProductController::class, 'destroy'])->whereNumber('product')->name('products.destroy');
    Route::get('/products/{product}', [ProductController::class, 'show'])->whereNumber('product')->name('products.show');

    // Inventory - stok asli & stok PO per varian
    Route::get('/inventory', [InventoryController::class, 'index'])->name('inventory.index');
    Route::put('/inventory/variations/{variation}/stock', [InventoryController::class, 'updateStock'])
        ->whereNumber('variation')
        ->name('inventory.stock.update');

    // Stock - halaman stok utama dan laporan barang masuk/keluar
    Route::get('/stock', [StockController::class, 'index'])->name('stock.index');
    Route::get('/stock/masuk', [StockController::class, 'incoming'])->name('stock.in');
    Route::get('/stock/keluar', [StockController::class, 'outgoing'])->name('stock.out');
    Route::get('/stock/riwayat', [StockController::class, 'history'])->name('stock.history');
    Route::get('/stock/export', [StockController::class, 'exportStock'])->name('stock.export');
    Route::get('/stock/export/excel', [StockController::class, 'exportStockExcel'])->name('stock.export.excel');
    Route::get('/stock/export/movements', [StockController::class, 'exportMovements'])->name('stock.movements.export');
    Route::get('/stock/riwayat/export', [StockController::class, 'exportHistory'])->name('stock.history.export');
    Route::get('/stock/riwayat/{movement}', [StockController::class, 'movementDetailPage'])->whereNumber('movement')->name('stock.movements.show');
    Route::get('/stock/movements/{movement}/detail', [StockController::class, 'movementDetail'])->whereNumber('movement')->name('stock.movements.detail');
    Route::get('/stock/movements/{movement}/legacy-attachment', [StockController::class, 'legacyAttachment'])->whereNumber('movement')->name('stock.movements.legacy-attachment');
    Route::get('/stock/attachments/{attachment}', [StockController::class, 'attachment'])->whereNumber('attachment')->name('stock.attachments.show');
    Route::post('/stock/movements', [StockController::class, 'storeMovement'])->name('stock.movements.store');
    Route::put('/stock/cost', [StockController::class, 'updateCost'])->name('stock.cost.update');
    Route::put('/stock/po', [StockController::class, 'updatePo'])->name('stock.po.update');
    Route::put('/stock/minimum', [StockController::class, 'updateMinimum'])->name('stock.minimum.update');
    Route::put('/stock/movements/{movement}', [StockController::class, 'updateMovement'])->whereNumber('movement')->name('stock.movements.update');
    Route::post('/stock/movements/{movement}/cancel', [StockController::class, 'cancelMovement'])->whereNumber('movement')->name('stock.movements.cancel');
    Route::delete('/stock/movements/{movement}', [StockController::class, 'destroyMovement'])->whereNumber('movement')->name('stock.movements.destroy');

    // Analytics penjualan
    Route::get('/analytics', AnalyticsController::class)->name('analytics.index');

    // Sync Logs
    Route::get('/logs', [SyncLogController::class, 'index'])->name('logs.index');

    // Settings
    Route::get('/settings', [SettingsController::class, 'index'])->name('settings.index');
    Route::put('/settings/profile', [SettingsController::class, 'updateProfile'])->name('settings.profile.update');
    Route::put('/settings/password', [SettingsController::class, 'updatePassword'])->name('settings.password.update');
    Route::put('/settings/inventory', [SettingsController::class, 'updateInventory'])->name('settings.inventory.update');

    /*
    |----------------------------------------------------------------------
    | API ber-session (auth + CSRF dari middleware web, throttle per user)
    |----------------------------------------------------------------------
    */
    Route::prefix('api')->middleware('throttle:api-user')->group(function () {
        Route::get('/integrations', [ApiIntegrationController::class, 'index'])->name('api.integrations.index');
        Route::get('/integrations/{marketplace}/shops', [ApiIntegrationController::class, 'shops'])->name('api.integrations.shops');
        Route::post('/integrations/{marketplace}/refresh', [ApiIntegrationController::class, 'refresh'])->name('api.integrations.refresh');
        Route::delete('/integrations/{marketplace}/{shop}', [ApiIntegrationController::class, 'destroy'])
            ->whereNumber('shop')
            ->name('api.integrations.destroy');

        Route::get('/shops', [ApiShopController::class, 'index'])->name('api.shops.index');
        Route::post('/shops/{shop}/sync', [ApiShopController::class, 'sync'])
            ->whereNumber('shop')
            ->name('api.shops.sync');

        Route::post('/sync', [ApiSyncController::class, 'store'])->name('api.sync.run');

        // Logistics Command Center API
        Route::get('/logistics/map', [LogisticsApiController::class, 'map'])->name('api.logistics.map');
        Route::get('/logistics/shipments/{shipment}', [LogisticsApiController::class, 'shipment'])
            ->whereNumber('shipment')
            ->name('api.logistics.shipment');
        Route::post('/logistics/shipments/{shipment}/track', [LogisticsApiController::class, 'trackShipment'])
            ->whereNumber('shipment')
            ->name('api.logistics.shipments.track');
        Route::get('/logistics/returns', [LogisticsApiController::class, 'returns'])->name('api.logistics.returns');
        Route::get('/logistics/alerts', [LogisticsApiController::class, 'alerts'])->name('api.logistics.alerts');
        Route::post('/logistics/alerts/{alert}/ack', [LogisticsApiController::class, 'ackAlert'])
            ->whereNumber('alert')
            ->name('api.logistics.alerts.ack');
        Route::post('/logistics/sync', [LogisticsApiController::class, 'sync'])->name('api.logistics.sync');
    });
});
