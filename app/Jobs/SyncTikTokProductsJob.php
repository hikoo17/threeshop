<?php

namespace App\Jobs;

use App\Models\Shop;
use App\Models\SyncLog;
use App\Services\Marketplace\MarketplaceApiException;
use App\Services\Marketplace\SyncLogger;
use App\Services\TikTok\TikTokProductService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

/**
 * Sinkronisasi katalog produk satu toko TikTok Shop nyata di background.
 */
class SyncTikTokProductsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 300;

    public function __construct(
        public readonly int $shopId,
        public readonly ?int $actorUserId = null,
    ) {}

    public function handle(TikTokProductService $products, SyncLogger $logger): void
    {
        $shop = Shop::query()->with(['marketplace', 'connection'])->find($this->shopId);

        if (! $shop || $shop->marketplace?->code !== 'tiktok' || $shop->is_mock) {
            return;
        }

        try {
            $result = $products->syncProducts($shop);

            $logger->log(
                $shop->user_id,
                $shop->marketplace,
                'product.sync',
                SyncLog::STATUS_SUCCESS,
                'Sinkronisasi produk TikTok Shop "'.$shop->name.'" selesai: '.$result['saved'].' produk.',
                $result,
                shop: $shop,
                connection: $shop->connection,
            );
        } catch (MarketplaceApiException $e) {
            $logger->log(
                $shop->user_id,
                $shop->marketplace,
                'product.sync',
                SyncLog::STATUS_ERROR,
                $e->getMessage(),
                $e->safeContext(),
                shop: $shop,
                connection: $shop->connection,
                errorCode: $e->errorCode,
                requestId: $e->requestId,
            );
        } catch (Throwable $e) {
            report($e);

            $logger->log(
                $shop->user_id,
                $shop->marketplace,
                'product.sync',
                SyncLog::STATUS_ERROR,
                'Terjadi kesalahan tak terduga saat sinkronisasi produk TikTok Shop.',
                ['exception' => $e::class],
                shop: $shop,
                connection: $shop->connection,
                errorCode: 'unexpected_error',
            );
        }
    }
}
