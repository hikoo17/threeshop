<?php

namespace App\Jobs;

use App\Models\Marketplace;
use App\Models\MarketplaceConnection;
use App\Models\Shop;
use App\Services\Marketplace\MarketplaceManager;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Dipanggil scheduler secara berkala: mencari koneksi aktif yang tokennya
 * sudah masuk masa refresh (lead time Shopee 30 menit, TikTok 24 jam) lalu
 * menjadwalkan RefreshMarketplaceTokenJob per koneksi.
 */
class RefreshExpiringTokensJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public function __construct(public readonly ?string $marketplaceCode = null) {}

    /**
     * @return int jumlah koneksi yang dijadwalkan untuk refresh
     */
    public function handle(MarketplaceManager $manager): int
    {
        $dispatched = 0;

        MarketplaceConnection::query()
            ->with(['marketplace', 'token'])
            ->where('status', '!=', MarketplaceConnection::STATUS_DISCONNECTED)
            ->whereHas('token')
            ->when($this->marketplaceCode, function ($query) {
                $marketplaceId = Marketplace::query()->where('code', $this->marketplaceCode)->value('id');
                $query->where('marketplace_id', $marketplaceId ?? 0);
            })
            ->chunkById(100, function ($connections) use ($manager, &$dispatched) {
                foreach ($connections as $connection) {
                    $token = $connection->token;
                    $marketplace = $connection->marketplace;

                    if (! $token || ! $marketplace) {
                        continue;
                    }

                    $leadMinutes = $manager->driver($marketplace->code, (bool) $connection->is_mock)->refreshLeadMinutes();
                    $refreshExpired = $token->refreshTokenExpired()
                        || ($token->refresh_token_expires_at !== null && $token->refresh_token_expires_at->lte(now()->addDay()));

                    if ($token->needsRefresh($leadMinutes) || $refreshExpired) {
                        RefreshMarketplaceTokenJob::dispatch($connection->id, true);
                        $dispatched++;
                    }
                }
            });

        return $dispatched;
    }
}
