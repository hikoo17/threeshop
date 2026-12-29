<?php

namespace App\Http\Controllers;

use App\Models\MarketplaceConnection;
use App\Models\Shop;
use App\Models\SyncLog;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Halaman fondasi untuk modul yang belum memiliki integrasi API terverifikasi
 * (Order, Produk, Inventory, Analitik & Laporan). Halaman ini jujur menampilkan
 * status modul dan data nyata yang tersedia — tidak memalsukan data order/produk.
 */
class FoundationController extends Controller
{
    /** @var array<string, array<string, mixed>> */
    private const MODULES = [
        'orders' => [
            'title' => 'Order',
            'subtitle' => 'Pusat pesanan lintas marketplace',
            'icon' => 'shopping-bag',
            'accent' => 'forest',
            'description' => 'Modul Order dirancang untuk menarik dan menyatukan pesanan dari Shopee dan TikTok Shop ke satu antrean kerja.',
            'status' => 'Menunggu integrasi order API',
            'sync_type' => null,
            'planned' => [
                'Sinkronisasi daftar pesanan per toko terhubung (butuh scope & endpoint order yang terverifikasi)',
                'Filter status, marketplace, toko, dan rentang tanggal',
                'Detail pesanan beserta item, pengiriman, dan pembayaran',
                'Antrean job sinkronisasi bertahap dengan logging',
            ],
        ],
        'products' => [
            'title' => 'Produk',
            'subtitle' => 'Katalog produk terpusat',
            'icon' => 'package',
            'accent' => 'zest',
            'description' => 'Modul Produk akan menjadi katalog terpusat produk dari semua toko yang terhubung, lengkap dengan stok dan harga per marketplace.',
            'status' => 'Menunggu integrasi product API',
            'sync_type' => null,
            'planned' => [
                'Tarik katalog produk per toko (butuh endpoint product yang terverifikasi)',
                'Variasi, SKU, harga, dan stok per toko',
                'Pencarian dan filter lintas marketplace',
                'Riwayat perubahan harga dan stok',
            ],
        ],
        'inventory' => [
            'title' => 'Inventory',
            'subtitle' => 'Pemantauan stok multi-toko',
            'icon' => 'warehouse',
            'accent' => 'amber',
            'description' => 'Modul Inventory dirancang untuk memantau dan menyelaraskan stok di seluruh toko Shopee dan TikTok Shop.',
            'status' => 'Menunggu integrasi inventory API',
            'sync_type' => null,
            'planned' => [
                'Stok per SKU per toko dan peringatan stok rendah',
                'Sinkronisasi stok antar toko (butuh endpoint inventory terverifikasi)',
                'Riwayat pergerakan stok',
                'Rencana restock sederhana',
            ],
        ],
        'analytics' => [
            'title' => 'Analytics & Reports',
            'subtitle' => 'Laporan performa penjualan',
            'icon' => 'chart-column',
            'accent' => 'blue',
            'description' => 'Modul Analytics & Reports akan merangkum performa penjualan, produk terlaris, dan kesehatan koneksi marketplace dalam satu laporan.',
            'status' => 'Menunggu integrasi data penjualan',
            'sync_type' => null,
            'planned' => [
                'Ringkasan omzet, jumlah pesanan, dan rata-rata nilai pesanan per toko',
                'Produk terlaris dan tren penjualan harian',
                'Laporan kesehatan koneksi & sinkronisasi (sudah tersedia di halaman Sync Logs)',
                'Ekspor laporan CSV/PDF',
            ],
        ],
    ];

    public function orders(Request $request): View
    {
        return $this->page($request, 'orders');
    }

    public function products(Request $request): View
    {
        return $this->page($request, 'products');
    }

    public function inventory(Request $request): View
    {
        return $this->page($request, 'inventory');
    }

    public function analytics(Request $request): View
    {
        return $this->page($request, 'analytics');
    }

    private function page(Request $request, string $module): View
    {
        $userId = $request->user()->id;
        $activeShops = Shop::query()->ownedBy($userId)->where('status', '!=', Shop::STATUS_DISCONNECTED);

        $snapshot = [
            'active_shops' => (clone $activeShops)->count(),
            'active_connections' => MarketplaceConnection::query()->ownedBy($userId)->where('status', '!=', MarketplaceConnection::STATUS_DISCONNECTED)->count(),
            'last_sync' => (clone $activeShops)->max('last_synced_at'),
            'logs_today' => SyncLog::query()->ownedBy($userId)->where('created_at', '>=', now()->startOfDay())->count(),
        ];

        return view('modules.foundation', [
            'moduleKey' => $module,
            'module' => self::MODULES[$module],
            'snapshot' => $snapshot,
        ]);
    }
}
