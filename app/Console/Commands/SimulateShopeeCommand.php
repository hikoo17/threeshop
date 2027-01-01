<?php

namespace App\Console\Commands;

use App\Models\Shop;
use App\Models\SyncLog;
use App\Services\Demo\ShopeeSimulationService;
use App\Services\Shopee\ShopSyncService;
use Illuminate\Console\Command;
use Throwable;

/**
 * Simulasi alur penuh toko Shopee Sandbox:
 * tambah produk (Add Item API) -> sinkronisasi -> pesanan & pengiriman simulasi.
 */
class SimulateShopeeCommand extends Command
{
    protected $signature = 'tutax:simulate
        {--shop= : ID toko Shopee nyata (default: otomatis bila hanya ada satu)}
        {--days=30 : Rentang hari data pesanan simulasi (1-90)}
        {--orders=42 : Jumlah pesanan simulasi (1-200)}
        {--clear : Hapus semua data simulasi pada toko tanpa membuat ulang}
        {--fresh : Hapus data simulasi lalu buat ulang dari awal}
        {--no-sync : Jangan membuat produk Sandbox / memanggil Shopee API; pakai produk tersimpan + produk lokal}';

    protected $description = 'Buat produk di Shopee Sandbox lalu simulasikan pesanan & tracking untuk mendemokan seluruh alur aplikasi';

    public function handle(ShopeeSimulationService $simulation, ShopSyncService $sync): int
    {
        $shop = $this->resolveShop();

        if (! $shop) {
            return self::FAILURE;
        }

        $this->info('Toko target: #'.$shop->id.' '.$shop->name.' (Shopee, sandbox/live nyata)');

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
            $result = $simulation->generateOrders($shop, $days, $orders);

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

    private function resolveShop(): ?Shop
    {
        $shopId = $this->option('shop');

        $query = Shop::query()
            ->with('marketplace')
            ->where('is_mock', false)
            ->whereHas('marketplace', fn ($builder) => $builder->where('code', 'shopee'));

        if ($shopId !== null && $shopId !== '') {
            $shop = (clone $query)->find((int) $shopId);

            if (! $shop) {
                $this->error('Toko Shopee nyata dengan ID '.$shopId.' tidak ditemukan.');

                return null;
            }

            return $shop;
        }

        $shops = $query->orderBy('id')->get();

        if ($shops->isEmpty()) {
            $this->error('Belum ada toko Shopee nyata yang terhubung. Hubungkan toko lewat menu Marketplace Connections terlebih dahulu.');
            $this->line('Catatan: toko simulasi (mock) sengaja tidak dipakai untuk data commerce.');

            return null;
        }

        if ($shops->count() > 1) {
            $this->error('Ada lebih dari satu toko Shopee nyata. Tentukan dengan --shop=ID. Daftar toko: ');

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
