<?php

namespace App\Jobs;

use App\Models\Product;
use App\Services\Product\CatalogSyncService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Mengirim perubahan katalog satu produk ke marketplace di background.
 *
 * tries = 1 agar job tidak mengulang update secara membabi buta saat gagal;
 * kegagalan dicatat di catalog_sync_logs dan dapat dicoba ulang manual dari
 * halaman detail produk.
 */
class SyncCatalogProductJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 120;

    /**
     * @param  list<string>  $fields
     */
    public function __construct(
        public readonly int $productId,
        public readonly array $fields = [],
        public readonly ?int $actorUserId = null,
    ) {}

    public function handle(CatalogSyncService $sync): void
    {
        $product = Product::query()
            ->with(['shop.marketplace', 'marketplace', 'masterProduct', 'variations', 'channels'])
            ->find($this->productId);

        if (! $product) {
            return;
        }

        if ($this->actorUserId !== null && (int) $product->user_id !== $this->actorUserId) {
            return;
        }

        $sync->export($product, $this->fields);
    }
}
