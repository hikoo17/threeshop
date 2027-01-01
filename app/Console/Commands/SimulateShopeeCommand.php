<?php

namespace App\Console\Commands;

use App\Models\Product;
use App\Models\ProductChannel;
use App\Models\Shop;
use App\Models\SyncLog;
use App\Services\Demo\MarketplaceOrderSimulationService;
use App\Services\Demo\ShopeeSimulationService;
use App\Services\Shopee\ShopSyncService;
use Illuminate\Console\Command;
use Throwable;

/**
 * Simulasi alur penuh toko:
 * - Shopee Sandbox: tambah produk (Add Item API) -> sinkronisasi -> pesanan & pengiriman simulasi.
 * - TikTok Shop: pesanan & pengiriman simulasi untuk produk/channel TikTok yang sudah terhubung.
 */
class SimulateShopeeCommand extends Command
{
    protected $signature = 'tutax:simulate
        {--marketplace=shopee : Marketplace toko target (shopee|tiktok)}
        {--shop= : ID toko nyata (default: otomatis bila hanya ada satu)}
        {--product= : ID produk target simulasi (opsional)}
        {--channel= : ID channel produk target (opsional)}
        {--days=30 : Rentang hari data pesanan simulasi (1-90)}
        {--orders=42 : Jumlah pesanan simulasi (1-200)}
        {--clear : Hapus semua data simulasi pada toko tanpa membuat ulang}
        {--fresh : Hapus data simulasi lalu buat ulang dari awal}
        {--no-sync : Jangan membuat produk Sandbox / memanggil Shopee API; pakai produk tersimpan + produk lokal}';

    protected $description = 'Buat produk di Shopee Sandbox atau simulasikan pesanan & tracking untuk mendemokan seluruh alur aplikasi';

    public function handle(ShopeeSimulationService $simulation, ShopSyncService $sync): int
    {
        $marketplace = strtolower(trim((string) $this->option('marketplace')));

        if (! in_array($marketplace, ['shopee', 'tiktok'], true)) {
            $this->error('Opsi --marketplace harus shopee atau tiktok.');

            return self::FAILURE;
        }

        $shop = $this->resolveShop($marketplace);

        if (! $shop) {
            return self::FAILURE;
        }

        $label = $marketplace === 'tiktok' ? 'TikTok Shop' : 'Shopee';
        $this->info('Toko target: #'.$shop->id.' '.$shop->name.' ('.$label.', sandbox/live nyata)');

        if ($marketplace === 'tiktok') {
            return $this->handleTikTok($simulation, $shop);
        }

        if (! $shop->supportsCommerceSync()) {
            $this->error('Toko ini tidak mendukung sinkronisasi data commerce Shopee.');

            return self::FAILURE;
        }

        if ($this->option('clear')) {
            $cleared = $simulation->clearSimulated($shop);
            $this->info('Data simulasi dihapus: '.$cleared['orders'].' pesanan, '.$cleared['products'].' produk simulasi lokal.');
            $this->line('Produk nyata hasil sinkronisasi Shopee tetap tersimpan. Jalankan tanpa --clear untuk membuat ulang.');

            return self::SUCCESS;
        }

        $days = (int) $this->option('days');
        $orders = (int) $this->option('orders');

        if ($days < 1 || $days > 90) {
            $this->error('Opsi --days harus antara 1 dan 90.');

            return self::FAILURE;
        }

        if ($orders < 1 || $orders > 200) {
            $this->error('Opsi --orders harus antara 1 dan 200.');

            return self::FAILURE;
        }

        $targetProduct = null;
        $productId = $this->option('product');

        if ($productId !== null && $productId !== '') {
            $targetProduct = Product::query()
                ->where('user_id', $shop->user_id)
                ->where('shop_id', $shop->id)
                ->find((int) $productId);

            if (! $targetProduct) {
                $this->error('Produk Shopee dengan ID '.$productId.' tidak ditemukan di toko ini.');

                return self::FAILURE;
            }
        }

        try {
            $state = $simulation->loadState();

            if (! $this->option('no-sync')) {
                $this->line('1/4 Membuat produk katalog di Shopee Sandbox (Add Item API) bila belum ada...');
                $remote = $simulation->ensureSandboxProducts($shop);

                foreach ($remote['created'] as $key => $itemId) {
                    $this->line('    + dibuat: '.$key.' -> item_id '.$itemId);
                }

                foreach ($remote['failed'] as $key => $message) {
                    $this->warn('    ! gagal di Sandbox (akan memakai produk simulasi lokal): '.$key.' -> '.$message);
                }

                $this->line('    Produk Sandbox: '.count($remote['created']).' baru, '.$remote['existing'].' sudah ada, '.count($remote['failed']).' ditolak kategori.');

                $this->line('2/4 Sinkronisasi Shopee (produk nyata + data toko)...');
                $syncResult = $sync->syncShop($shop);

                if ($syncResult['status'] === 'skipped') {
                    $this->warn('    '.$syncResult['message'].' Coba lagi beberapa saat.');
                } elseif ($syncResult['status'] === 'error') {
                    $this->error('    Sinkronisasi gagal: '.$syncResult['message']);

                    return self::FAILURE;
                } else {
                    $this->line('    Status sinkronisasi: '.$syncResult['status'].' ('.$syncResult['message'].')');
                }

                $state = $simulation->loadState();
            } else {
                $this->warn('Mode --no-sync: melewati pembuatan produk Sandbox & sinkronisasi Shopee.');
            }

            $this->line('3/4 Menyiapkan produk simulasi lokal & menghapus simulasi lama...');
            $cleared = $simulation->clearSimulated($shop);

            if ($cleared['orders'] > 0 || $cleared['products'] > 0) {
                $this->line('    Dibersihkan: '.$cleared['orders'].' pesanan & '.$cleared['products'].' produk simulasi lama.');
            }

            $local = $simulation->persistLocalProducts($shop, $state['items']);
            $this->line('    Produk simulasi lokal: '.$local['products'].' produk, '.$local['variations'].' varian.');

            $this->line('4/4 Membuat '.$orders.' pesanan simulasi untuk '.$days.' hari terakhir...');
            $result = $simulation->generateOrders($shop, $days, $orders, $targetProduct);

            SyncLog::query()->create([
                'user_id' => $shop->user_id,
                'marketplace_id' => $shop->marketplace_id,
                'shop_id' => $shop->id,
                'marketplace_connection_id' => $shop->marketplace_connection_id,
                'type' => 'data.sync',
                'status' => SyncLog::STATUS_SUCCESS,
                'message' => 'Simulasi lokal dibuat: '.$result['orders'].' pesanan, '.$result['events'].' riwayat pengiriman, '.$result['shipments'].' shipment peta, '.$local['products'].' produk simulasi lokal. Data simulasi ditandai metadata.simulated dan bukan berasal dari Shopee API.',
                'context' => [
                    'simulated' => true,
                    'marketplace' => 'shopee',
                    'product_id' => $targetProduct?->id,
                    'orders' => $result['orders'],
                    'events' => $result['events'],
                    'shipments' => $result['shipments'],
                    'local_products' => $local['products'],
                    'statuses' => $result['statuses'],
                    'days' => $days,
                ],
            ]);
        } catch (Throwable $e) {
            $this->error('Simulasi gagal: '.$e->getMessage());

            return self::FAILURE;
        }

        $this->newLine();
        $this->info('Selesai. '.$result['orders'].' pesanan simulasi, '.$result['events'].' event tracking & '.$result['shipments'].' shipment peta dibuat otomatis.');

        foreach ($result['statuses'] as $status => $total) {
            $this->line('  - '.$status.': '.$total);
        }

        $simProducts = $shop->products()->where('metadata->simulated', 1)->count();
        $realProducts = $shop->products()->count() - $simProducts;
        $totalOrders = $shop->orders()->count();

        $this->newLine();
        $this->line('Katalog toko saat ini: '.$realProducts.' produk nyata (Shopee API) + '.$simProducts.' produk simulasi lokal.');
        $this->line('Total pesanan tersimpan di toko ini: '.$totalOrders.' (simulasi ditandai metadata.simulated = 1).');
        $this->warn('Pesanan/tracking/produk simulasi TIDAK dibuat di Shopee dan TIDAK akan muncul di Seller Center. Hapus dengan: php artisan tutax:simulate --clear');
        $this->line('Buka /dashboard, /orders, /tracking, /products, /inventory, /analytics untuk melihat hasilnya.');

        return self::SUCCESS;
    }

    private function handleTikTok(ShopeeSimulationService $simulation, Shop $shop): int
    {
        if ($this->option('clear')) {
            $cleared = $simulation->clearSimulated($shop);
            $this->info('Data simulasi dihapus: '.$cleared['orders'].' pesanan, '.$cleared['products'].' produk simulasi lokal.');
            $this->line('Produk nyata hasil sinkronisasi TikTok tetap tersimpan. Jalankan tanpa --clear untuk membuat ulang.');

            return self::SUCCESS;
        }

        $days = (int) $this->option('days');
        $orders = (int) $this->option('orders');

        if ($days < 1 || $days > 90) {
            $this->error('Opsi --days harus antara 1 dan 90.');

            return self::FAILURE;
        }

        if ($orders < 1 || $orders > 200) {
            $this->error('Opsi --orders harus antara 1 dan 200.');

            return self::FAILURE;
        }

        $target = $this->resolveTikTokTarget($shop);

        if ($target === null) {
            return self::FAILURE;
        }

        try {
            $result = app(MarketplaceOrderSimulationService::class)->generate(
                $shop,
                $target['product'],
                $target['channel'],
                $orders,
                $days,
            );

            SyncLog::query()->create([
                'user_id' => $shop->user_id,
                'marketplace_id' => $shop->marketplace_id,
                'shop_id' => $shop->id,
                'marketplace_connection_id' => $shop->marketplace_connection_id,
                'type' => 'data.sync',
                'status' => SyncLog::STATUS_SUCCESS,
                'message' => 'Simulasi lokal TikTok dibuat: '.$result['orders'].' pesanan, '.$result['events'].' riwayat pengiriman, '.$result['shipments'].' shipment peta. Data simulasi ditandai metadata.simulated dan bukan berasal dari TikTok Shop API.',
                'context' => [
                    'simulated' => true,
                    'marketplace' => 'tiktok',
                    'product_id' => $target['product']?->id,
                    'channel_id' => $target['channel']?->id,
                    'orders' => $result['orders'],
                    'events' => $result['events'],
                    'shipments' => $result['shipments'],
                    'statuses' => $result['statuses'],
                    'days' => $days,
                ],
            ]);
        } catch (Throwable $e) {
            $this->error('Simulasi gagal: '.$e->getMessage());

            return self::FAILURE;
        }

        $this->newLine();
        $this->info('Selesai. '.$result['orders'].' pesanan simulasi TikTok, '.$result['events'].' event tracking & '.$result['shipments'].' shipment peta dibuat otomatis.');

        foreach ($result['statuses'] as $status => $total) {
            $this->line('  - '.$status.': '.$total);
        }

        $totalOrders = $shop->orders()->count();

        $this->newLine();
        $this->line('Total pesanan tersimpan di toko TikTok ini: '.$totalOrders.' (simulasi ditandai metadata.simulated = 1).');
        $this->warn('Pesanan/tracking simulasi TIDAK dibuat di TikTok Shop dan TIDAK akan muncul di Seller Center. Hapus dengan: php artisan tutax:simulate --marketplace=tiktok --clear');
        $this->line('Buka /dashboard, /orders, /tracking, /products, /inventory, /analytics untuk melihat hasilnya.');

        return self::SUCCESS;
    }

    /**
     * @return array{product: ?Product, channel: ?ProductChannel}|null
     */
    private function resolveTikTokTarget(Shop $shop): ?array
    {
        $productId = $this->option('product');
        $channelId = $this->option('channel');
        $product = null;
        $channel = null;

        if ($productId !== null && $productId !== '') {
            $product = Product::query()
                ->where('user_id', $shop->user_id)
                ->with(['variations', 'channels'])
                ->find((int) $productId);

            if (! $product) {
                $this->error('Produk dengan ID '.$productId.' tidak ditemukan.');

                return null;
            }

            if ((int) $product->shop_id !== (int) $shop->id) {
                $query = ProductChannel::query()
                    ->where('product_id', $product->id)
                    ->where('shop_id', $shop->id);

                if ($channelId !== null && $channelId !== '') {
                    $query->where('id', (int) $channelId);
                }

                $channel = $query->first();

                if (! $channel) {
                    $this->error('Produk #'.$product->id.' belum memiliki channel TikTok di toko #'.$shop->id.'. Pilih TikTok saat membuat/mengubah produk atau publikasikan terlebih dahulu.');

                    return null;
                }

                if ($channel->status !== ProductChannel::STATUS_ACTIVE) {
                    $this->error('Channel TikTok produk #'.$product->id.' belum aktif (status: '.$channel->status.'). Perbaiki publikasi TikTok terlebih dahulu.');

                    return null;
                }
            } elseif ($channelId !== null && $channelId !== '') {
                $channel = ProductChannel::query()
                    ->where('product_id', $product->id)
                    ->where('shop_id', $shop->id)
                    ->find((int) $channelId);
            }
        } elseif ($channelId !== null && $channelId !== '') {
            $channel = ProductChannel::query()
                ->where('shop_id', $shop->id)
                ->where('status', ProductChannel::STATUS_ACTIVE)
                ->with(['product.variations'])
                ->find((int) $channelId);

            if (! $channel || ! $channel->product) {
                $this->error('Channel TikTok aktif dengan ID '.$channelId.' tidak ditemukan di toko ini.');

                return null;
            }

            $product = $channel->product;
        }

        return ['product' => $product, 'channel' => $channel];
    }

    private function resolveShop(string $marketplace = 'shopee'): ?Shop
    {
        $shopId = $this->option('shop');
        $label = $marketplace === 'tiktok' ? 'TikTok Shop' : 'Shopee';

        $query = Shop::query()
            ->with('marketplace')
            ->where('is_mock', false)
            ->whereHas('marketplace', fn ($builder) => $builder->where('code', $marketplace));

        if ($shopId !== null && $shopId !== '') {
            $shop = (clone $query)->find((int) $shopId);

            if (! $shop) {
                $this->error('Toko '.$label.' nyata dengan ID '.$shopId.' tidak ditemukan.');

                return null;
            }

            return $shop;
        }

        $shops = $query->orderBy('id')->get();

        if ($shops->isEmpty()) {
            $this->error('Belum ada toko '.$label.' nyata yang terhubung. Hubungkan toko lewat menu Marketplace Connections terlebih dahulu.');
            $this->line('Catatan: toko simulasi (mock) sengaja tidak dipakai untuk data commerce.');

            return null;
        }

        if ($shops->count() > 1) {
            $this->error('Ada lebih dari satu toko '.$label.' nyata. Tentukan dengan --shop=ID. Daftar toko: ');

            foreach ($shops as $candidate) {
                $this->line('  - #'.$candidate->id.' '.$candidate->name);
            }

            return null;
        }

        $shop = $shops->first();

        if ($shop->status !== 'connected') {
            $this->warn('Status koneksi toko saat ini "'.$shop->status.'". Bila token sudah tidak berlaku, otorisasi ulang toko sebelum menjalankan simulasi.');
        }

        return $shop;
    }
}
