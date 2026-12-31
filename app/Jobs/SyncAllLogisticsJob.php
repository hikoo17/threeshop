<?php

namespace App\Jobs;

use App\Models\Shop;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Fan-out scheduler: menjadwalkan SyncLogisticsJob untuk setiap user yang
 * memiliki toko nyata aktif (Shopee/TikTok). Dijalankan berkala, bukan
 * polling real-time.
 */
class SyncAllLogisticsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public function handle(): int
    {
        $userIds = Shop::query()
            ->where('status', '!=', Shop::STATUS_DISCONNECTED)
            ->where('is_mock', false)
            ->distinct()
            ->pluck('user_id');

        $dispatched = 0;

        foreach ($userIds as $userId) {
            SyncLogisticsJob::dispatch((int) $userId);
            $dispatched++;
        }

        return $dispatched;
    }
}
