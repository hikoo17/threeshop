<?php

namespace App\Jobs;

use App\Models\MarketplaceConnection;
use App\Services\Marketplace\ConnectionManager;
use App\Services\Marketplace\MarketplaceApiException;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

/**
 * Memperbarui token satu koneksi marketplace.
 * Kegagalan sudah dicatat ke sync_logs oleh ConnectionManager; job tidak
 * melempar ulang agar tidak memicu retry berulang tanpa manfaat.
 */
class RefreshMarketplaceTokenJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public function __construct(
        public readonly int $connectionId,
        public readonly bool $force = true,
    ) {}

    public function handle(ConnectionManager $manager): void
    {
        $connection = MarketplaceConnection::query()
            ->with('marketplace')
            ->find($this->connectionId);

        if (! $connection || $connection->status === MarketplaceConnection::STATUS_DISCONNECTED) {
            return;
        }

        try {
            $manager->refreshConnection($connection, $this->force);
        } catch (MarketplaceApiException) {
            // Sudah dicatat ke sync_logs + status koneksi diperbarui.
        } catch (Throwable $e) {
            report($e);
        }
    }
}
