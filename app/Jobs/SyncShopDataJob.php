<?php

namespace App\Jobs;

use App\Models\Shop;
use App\Services\Marketplace\MarketplaceApiException;
use App\Services\Shopee\ShopSyncService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

/**
 * Sinkronisasi lengkap satu toko Shopee (metadata toko, pesanan, produk,
 * tracking). Dijalankan lewat queue agar request web tetap cepat.
 */
class SyncShopDataJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 900;

    public function __construct(
        public readonly int $shopId,
        public readonly ?int $actorUserId = null,
        public readonly bool $syncMetadata = true,
    ) {}

    public function handle(ShopSyncService $sync): void
    {
        $shop = Shop::query()->with('marketplace')->find($this->shopId);

        if (! $shop || ! $shop->supportsCommerceSync()) {
            return;
        }

        try {
            $sync->syncShop($shop, $this->actorUserId, $this->syncMetadata);
        } catch (MarketplaceApiException) {
            // Kegagalan sudah dicatat oleh ShopSyncService / ConnectionManager.
        } catch (Throwable $e) {
            report($e);
        }
    }
}
