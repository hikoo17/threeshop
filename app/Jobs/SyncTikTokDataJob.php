<?php

namespace App\Jobs;

use App\Models\Shop;
use App\Models\SyncLog;
use App\Services\Marketplace\MarketplaceApiException;
use App\Services\Marketplace\SyncLogger;
use App\Services\TikTok\TikTokLogisticsService;
use App\Services\TikTok\TikTokOrderService;
use App\Services\TikTok\TikTokProductService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

/**
 * Sinkronisasi lengkap satu toko TikTok Shop nyata (produk, pesanan, tracking)
 * di background.
 */
class SyncTikTokDataJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 600;

    public function __construct(
        public readonly int $shopId,
        public readonly ?int $actorUserId = null,
    ) {}

    public function handle(
        TikTokProductService $products,
        TikTokOrderService $orders,
        TikTokLogisticsService $logistics,
        SyncLogger $logger,
    ): void {
        $shop = Shop::query()->with(['marketplace', 'connection'])->find($this->shopId);

        if (! $shop || $shop->marketplace?->code !== 'tiktok' || $shop->is_mock) {
            return;
        }

        $shop->forceFill(['last_sync_status' => 'running', 'last_sync_error' => null])->save();

        $sections = [];
        $errors = [];

        foreach ([
            'products' => fn () => $products->syncProducts($shop),
            'orders' => fn () => $orders->syncOrders($shop),
            'tracking' => fn () => $logistics->syncTracking($shop),
        ] as $section => $callback) {
            try {
                $sections[$section] = ['status' => 'success', 'result' => $callback()];
            } catch (MarketplaceApiException $e) {
                $sections[$section] = ['status' => 'error', 'error_code' => $e->errorCode];
                $errors[$section] = $e->getMessage();

                $logger->log(
                    $shop->user_id,
                    $shop->marketplace,
                    $section === 'products' ? 'product.sync' : ($section === 'orders' ? 'order.sync' : 'tracking.sync'),
                    SyncLog::STATUS_ERROR,
                    $e->getMessage(),
                    $e->safeContext(),
                    shop: $shop,
                    connection: $shop->connection,
                    errorCode: $e->errorCode,
                    requestId: $e->requestId,
                );

                if ($e->requiresReauth) {
                    break;
                }
            } catch (Throwable $e) {
                report($e);
                $sections[$section] = ['status' => 'error', 'error_code' => 'unexpected_error'];
                $errors[$section] = 'Terjadi kesalahan tak terduga saat sinkronisasi TikTok Shop.';

                $logger->log(
                    $shop->user_id,
                    $shop->marketplace,
                    $section === 'products' ? 'product.sync' : ($section === 'orders' ? 'order.sync' : 'tracking.sync'),
                    SyncLog::STATUS_ERROR,
                    $errors[$section],
                    ['exception' => $e::class],
                    shop: $shop,
                    connection: $shop->connection,
                    errorCode: 'unexpected_error',
                );
            }
        }

        $successCount = count(array_filter($sections, fn ($section) => ($section['status'] ?? '') === 'success'));
        $status = match (true) {
            $errors === [] && $successCount === 3 => 'success',
            $successCount > 0 => 'partial',
            default => 'error',
        };

        $shop->forceFill([
            'last_sync_status' => $status,
            'last_sync_error' => $errors !== [] ? mb_substr((string) reset($errors), 0, 480) : null,
            'last_synced_at' => now(),
        ])->save();

        $logger->log(
            $shop->user_id,
            $shop->marketplace,
            'data.sync',
            $status === 'success' ? SyncLog::STATUS_SUCCESS : ($status === 'partial' ? SyncLog::STATUS_WARNING : SyncLog::STATUS_ERROR),
            'Sinkronisasi toko TikTok Shop "'.$shop->name.'" selesai ('.$status.').',
            ['sections' => $sections, 'errors' => $errors],
            shop: $shop,
            connection: $shop->connection,
        );
    }
}
