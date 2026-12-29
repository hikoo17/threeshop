<?php

namespace App\Http\Controllers;

use App\Jobs\SyncAllShopsJob;
use App\Jobs\SyncShopDataJob;
use App\Models\Shop;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Sinkronisasi manual (semua toko atau toko terpilih) lewat tombol Sync.
 */
class SyncController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'shop_id' => ['nullable', 'string', 'max:32'],
        ]);

        $user = $request->user();
        $shopId = $validated['shop_id'] ?? null;

        if ($shopId === 'all' || $shopId === null || $shopId === '') {
            $eligible = Shop::query()
                ->ownedBy($user->id)
                ->where('status', '!=', Shop::STATUS_DISCONNECTED)
                ->where('is_mock', false)
                ->whereHas('marketplace', fn ($q) => $q->whereIn('code', ['shopee', 'tiktok']))
                ->count();

            if ($eligible === 0) {
                return back()->with('warning', 'Belum ada toko nyata yang dapat disinkronkan. Toko simulasi tidak memakai data nyata.');
            }

            SyncAllShopsJob::dispatch();

            return back()->with('success', 'Sinkronisasi data untuk '.$eligible.' toko nyata (Shopee & TikTok Shop) telah dijadwalkan. Hasil muncul setelah queue worker selesai memproses.');
        }

        if (! ctype_digit($shopId)) {
            return back()->with('error', 'Pilihan toko untuk sinkronisasi tidak valid.');
        }

        $shop = Shop::query()
            ->ownedBy($user->id)
            ->with('marketplace')
            ->find((int) $shopId);

        if (! $shop) {
            return back()->with('error', 'Toko tidak ditemukan.');
        }

        if (! $shop->is_mock && $shop->marketplace?->code === 'tiktok') {
            \App\Jobs\SyncTikTokDataJob::dispatch($shop->id, $user->id);

            return back()->with('success', 'Sinkronisasi data toko TikTok Shop "'.$shop->name.'" telah dijadwalkan. Muat ulang halaman beberapa saat lagi untuk melihat hasilnya.');
        }

        if (! $shop->supportsCommerceSync()) {
            return back()->with('warning', $shop->commerceUnsupportedReason() ?? 'Toko ini belum mendukung sinkronisasi data.');
        }

        SyncShopDataJob::dispatch($shop->id, $user->id);

        return back()->with('success', 'Sinkronisasi data toko "'.$shop->name.'" telah dijadwalkan. Muat ulang halaman beberapa saat lagi untuk melihat hasilnya.');
    }
}
