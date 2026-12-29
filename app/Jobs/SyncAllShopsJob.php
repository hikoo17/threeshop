<?php

namespace App\Jobs;

use App\Models\Marketplace;
use App\Models\Shop;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Dipanggil scheduler: menjadwalkan sinkronisasi data untuk setiap toko
 * Shopee nyata yang aktif. Setiap toko diproses sebagai job terpisah agar
 * kegagalan satu toko tidak memengaruhi toko lain (isolasi per toko).
 */
class SyncAllShopsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    /**
     * @return int jumlah toko yang dijadwalkan
     */
    public function handle(): int
    {
        $dispatched = 0;

        Shop::query()
            ->where('status', '!=', Shop::STATUS_DISCONNECTED)
            ->where('is_mock', false)
            ->whereHas('marketplace', fn ($query) => $query->where('code', Marketplace::CODE_SHOPEE))
            ->orderBy('id')
            ->chunkById(50, function ($shops) use (&$dispatched) {
                foreach ($shops as $shop) {
                    SyncShopDataJob::dispatch($shop->id);
                    $dispatched++;
                }
            });

        Shop::query()
            ->where('status', '!=', Shop::STATUS_DISCONNECTED)
            ->where('is_mock', false)
            ->whereHas('marketplace', fn ($query) => $query->where('code', Marketplace::CODE_TIKTOK))
            ->orderBy('id')
            ->chunkById(50, function ($shops) use (&$dispatched) {
                foreach ($shops as $shop) {
                    SyncTikTokDataJob::dispatch($shop->id);
                    $dispatched++;
                }
            });

        return $dispatched;
    }
}
