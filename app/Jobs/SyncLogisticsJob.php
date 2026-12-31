<?php

namespace App\Jobs;

use App\Models\User;
use App\Services\Logistics\MarketplaceTrackingService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Sinkronisasi data logistik (shipments, event, retur, alert) untuk satu user.
 */
class SyncLogisticsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 600;

    public function __construct(public readonly int $userId) {}

    public function handle(MarketplaceTrackingService $service): void
    {
        $user = User::query()->find($this->userId);

        if (! $user) {
            return;
        }

        $service->syncUser($user);
    }
}
