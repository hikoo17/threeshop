<?php

namespace App\Services\Product;

use App\Models\CatalogConflict;
use App\Models\CatalogSyncLog;
use App\Models\Product;
use App\Models\ProductChannel;
use App\Services\Marketplace\MarketplaceApiException;
use App\Services\Shopee\ShopeeProductPublisher;
use App\Services\Shopee\ShopeeProductService;
use Throwable;

/**
 * Sinkronisasi katalog produk (informasi produk) antara ThreeShop dan
 * marketplace. Terpisah dari sinkronisasi stok: operasi ekspor di sini tidak
 * pernah mengirim update_stock dan tidak mengubah stok gudang utama.
 */
class CatalogSyncService
{
    /** @var list<string> */
    public const EXPORT_FIELDS = ['name', 'description', 'price', 'variations', 'status', 'sku', 'images'];

    /** @var list<string> */
    public const PUBLISH_FIELDS = ['name', 'description', 'price', 'variations', 'status', 'sku', 'images'];

    public function __construct(
        private readonly ShopeeProductPublisher $publisher,
        private readonly ShopeeProductService $shopeeProducts,
        private readonly CatalogConflictService $conflicts,
    ) {}

    /**
     * Kemampuan sinkronisasi katalog per marketplace.
     *
     * @return array{label: string, import: array{supported: bool, note: string}, export: array{supported: bool, note: string, fields: array<string, array{supported: bool, note: string}>}}
     */
    public function capabilities(?string $marketplaceCode): array
    {
        $code = (string) $marketplaceCode;

        if ($code === 'shopee') {
            return [
                'label' => 'Shopee',
                'import' => [
                    'supported' => true,
                    'note' => 'Menarik daftar produk, detail, dan varian melalui Product API Shopee (get_item_list, get_item_base_info, get_model_list).',
                ],
                'export' => [
                    'supported' => true,
                    'note' => 'Perubahan katalog dikirim lewat update_item, update_price, dan API varian. Stok tidak dikirim oleh sinkronisasi katalog.',
                    'fields' => [
                        'name' => ['supported' => true, 'note' => 'update_item (item_name)'],
                        'description' => ['supported' => true, 'note' => 'update_item (description)'],
                        'price' => ['supported' => true, 'note' => 'update_price (produk & model)'],
                        'variations' => ['supported' => true, 'note' => 'update_tier_variation, add_model, update_model'],
                        'status' => ['supported' => true, 'note' => 'update_item (item_status NORMAL/UNLIST)'],
                        'sku' => ['supported' => false, 'note' => 'SKU item/variasi yang sudah ada tidak dapat diubah lewat update Shopee; SKU baru didukung saat publikasi atau menambah varian.'],
                        'images' => ['supported' => false, 'note' => 'Unggah gambar hanya tersedia saat publikasi produk baru; update gambar listing belum didukung.'],
                    ],
                ],
            ];
        }

        if ($code === 'tiktok') {
            $fields = [];

            foreach (self::EXPORT_FIELDS as $field) {
                $fields[$field] = ['supported' => false, 'note' => 'Belum didukung untuk TikTok Shop.'];
            }

            return [
                'label' => 'TikTok Shop',
                'import' => [
                    'supported' => true,
                    'note' => 'Menarik produk lewat /product/202309/products/search (butuh scope seller.product.basic).',
                ],
                'export' => [
                    'supported' => false,
                    'note' => 'Update katalog TikTok Shop belum didukung: publisher produk TikTok belum tersedia di aplikasi ini.',
                    'fields' => $fields,
                ],
            ];
        }

        $fields = [];

        foreach (self::EXPORT_FIELDS as $field) {
            $fields[$field] = ['supported' => false, 'note' => 'Integrasi Lazada belum tersedia.'];
        }

        return [
            'label' => $code === 'lazada' ? 'Lazada' : ucfirst($code !== '' ? $code : 'Marketplace'),
            'import' => [
                'supported' => false,
                'note' => 'Integrasi Lazada belum tersedia di aplikasi ini.',
            ],
            'export' => [
                'supported' => false,
                'note' => 'Integrasi Lazada belum tersedia di aplikasi ini.',
                'fields' => $fields,
            ],
        ];
    }

    /**
     * @return list<string>
     */
    public function supportedFields(?string $marketplaceCode): array
    {
        $capabilities = $this->capabilities($marketplaceCode);

        return array_values(array_keys(array_filter(
            $capabilities['export']['fields'],
            fn (array $field) => ($field['supported'] ?? false) === true,
        )));
    }

    public function export(Product $product, array $fields = [], ?string $action = null): CatalogSyncLog
    {
        $product->loadMissing(['shop.marketplace', 'marketplace', 'masterProduct', 'variations', 'channels']);
        $shop = $product->shop;
        $code = $shop?->marketplace?->code ?? (string) ($product->marketplace?->code ?? '');
        $capabilities = $this->capabilities($code);
        $label = $capabilities['label'];

        $requested = array_values(array_intersect(
            $fields !== [] ? $fields : self::EXPORT_FIELDS,
            self::EXPORT_FIELDS,
        ));
        $action = $action ?? ($product->isLocal() ? 'publish' : 'update');

        if ($product->isLocal()) {
            $exportable = $requested !== [] ? $requested : self::PUBLISH_FIELDS;
        } else {
            $exportable = array_values(array_filter(
                $requested,
                fn (string $field) => ($capabilities['export']['fields'][$field]['supported'] ?? false) === true,
            ));
        }

        $log = CatalogSyncLog::query()->create([
            'user_id' => $product->user_id,
            'master_product_id' => $product->master_product_id,
            'product_id' => $product->id,
            'shop_id' => $shop?->id,
            'marketplace_id' => $shop?->marketplace_id ?? $product->marketplace_id,
            'direction' => CatalogSyncLog::DIRECTION_EXPORT,
            'action' => $action,
            'status' => CatalogSyncLog::STATUS_PENDING,
            'fields' => $exportable !== [] ? $exportable : $requested,
            'started_at' => now(),
        ]);

        if (! $shop || $shop->is_mock || $shop->status === \App\Models\Shop::STATUS_DISCONNECTED) {
            return $this->failLog($log, $product, 'Toko marketplace untuk produk ini tidak tersedia atau sudah terputus.');
        }

        if ($product->isLocal()) {
            if (! ($capabilities['export']['supported'] ?? false) || $code !== 'shopee') {
                return $this->cancelLog($log, $product, $capabilities['export']['note'] ?: 'Publikasi ke '.$label.' belum didukung.');
            }
        } elseif (! $product->isConnected()) {
            return $this->cancelLog($log, $product, 'Listing belum terhubung ke marketplace. Publikasikan produk terlebih dahulu.');
        }

        if ($exportable === []) {
            $notes = [];

            foreach ($requested as $field) {
                $note = $capabilities['export']['fields'][$field]['note'] ?? null;

                if ($note) {
                    $notes[] = (CatalogSyncLog::FIELD_LABELS[$field] ?? $field).': '.$note;
                }
            }

            $message = $notes !== []
                ? implode(' ', array_unique($notes))
                : ($capabilities['export']['note'] ?: 'Tidak ada field katalog yang didukung untuk '.$label.'.');

            return $this->cancelLog($log, $product, $message);
        }

        try {
            if ($product->isLocal()) {
                $published = $this->publisher->publish($product);
                $product->refresh();
                $product->markSynced($exportable, CatalogSyncLog::DIRECTION_EXPORT);
                $this->touchChannel($product, [
                    'status' => ProductChannel::STATUS_ACTIVE,
                    'external_item_id' => $product->external_item_id,
                    'published_at' => now(),
                    'error' => null,
                    'last_synced_at' => now(),
                    'last_sync_direction' => CatalogSyncLog::DIRECTION_EXPORT,
                    'last_sync_fields' => $exportable,
                ]);

                $log->update([
                    'status' => CatalogSyncLog::STATUS_SUCCESS,
                    'message' => 'Produk "'.$product->name.'" berhasil dipublikasikan ke '.$label.'.',
                    'response' => ['item_id' => $published->external_item_id, 'fields' => $exportable],
                    'finished_at' => now(),
                ]);

                return $log->refresh();
            }

            $this->publisher->update($product, false, $exportable);
            $product->refresh();
            $product->markSynced($exportable, CatalogSyncLog::DIRECTION_EXPORT);
            $this->touchChannel($product, [
                'status' => ProductChannel::STATUS_ACTIVE,
                'error' => null,
                'last_synced_at' => now(),
                'last_sync_direction' => CatalogSyncLog::DIRECTION_EXPORT,
                'last_sync_fields' => $exportable,
            ]);

            $log->update([
                'status' => CatalogSyncLog::STATUS_SUCCESS,
                'message' => 'Perubahan katalog "'.$product->name.'" berhasil dikirim ke '.$label.'.',
                'response' => ['item_id' => $product->external_item_id, 'fields' => $exportable],
                'finished_at' => now(),
            ]);
        } catch (Throwable $e) {
            $product->markFailed($e->getMessage());
            $this->touchChannel($product, [
                'status' => ProductChannel::STATUS_FAILED,
                'error' => mb_substr($e->getMessage(), 0, 500),
            ]);

            $log->update([
                'status' => CatalogSyncLog::STATUS_FAILED,
                'message' => 'Gagal mengirim perubahan katalog "'.$product->name.'" ke '.$label.'.',
                'error' => mb_substr($e->getMessage(), 0, 1000),
                'response' => $e instanceof MarketplaceApiException ? $e->safeContext() : ['exception' => $e::class],
                'finished_at' => now(),
            ]);
        }

        return $log->refresh();
    }

    /**
     * Tarik ulang data satu listing dari marketplace dan deteksi konflik.
     *
     * @return array{log: CatalogSyncLog, conflicts: int}
     */
    public function pull(Product $product): array
    {
        $product->loadMissing(['shop.marketplace', 'marketplace', 'masterProduct', 'variations']);
        $shop = $product->shop;
        $code = $shop?->marketplace?->code ?? (string) ($product->marketplace?->code ?? '');
        $capabilities = $this->capabilities($code);
        $label = $capabilities['label'];
        $fields = ['name', 'description', 'price', 'sku', 'variations'];

        $log = CatalogSyncLog::query()->create([
            'user_id' => $product->user_id,
            'master_product_id' => $product->master_product_id,
            'product_id' => $product->id,
            'shop_id' => $shop?->id,
            'marketplace_id' => $shop?->marketplace_id ?? $product->marketplace_id,
            'direction' => CatalogSyncLog::DIRECTION_IMPORT,
            'action' => 'pull',
            'status' => CatalogSyncLog::STATUS_PENDING,
            'fields' => $fields,
            'started_at' => now(),
        ]);

        if ($code !== 'shopee' || ! $shop || ! $shop->supportsCommerceSync() || ! $product->isConnected()) {
            $reason = $code === 'tiktok'
                ? 'Tarik data per listing belum tersedia untuk TikTok Shop; gunakan Impor Produk untuk menarik katalog.'
                : ($capabilities['import']['note'] ?: 'Tarik data hanya tersedia untuk listing Shopee yang terhubung.');

            $log->update([
                'status' => CatalogSyncLog::STATUS_CANCELLED,
                'message' => $reason,
                'error' => $reason,
                'finished_at' => now(),
            ]);

            return ['log' => $log->refresh(), 'conflicts' => 0];
        }

        try {
            $entry = $this->shopeeProducts->fetchRemoteItem($shop, trim((string) $product->external_item_id));
            $persisted = $this->shopeeProducts->persistEntry($shop, $entry, true);
            $openConflicts = $persisted->openConflicts()->get();
            $count = $openConflicts->count();

            $log->update([
                'status' => $count > 0 ? CatalogSyncLog::STATUS_PARTIAL : CatalogSyncLog::STATUS_SUCCESS,
                'message' => $count > 0
                    ? 'Data ditarik dari '.$label.', tetapi ada '.$count.' perbedaan yang perlu diputuskan.'
                    : 'Data produk berhasil ditarik dari '.$label.'.',
                'response' => [
                    'item_id' => $persisted->external_item_id,
                    'conflicts' => $openConflicts->pluck('field')->all(),
                ],
                'finished_at' => now(),
            ]);
        } catch (Throwable $e) {
            $product->markFailed($e->getMessage());

            $log->update([
                'status' => CatalogSyncLog::STATUS_FAILED,
                'message' => 'Gagal menarik data produk dari '.$label.'.',
                'error' => mb_substr($e->getMessage(), 0, 1000),
                'response' => $e instanceof MarketplaceApiException ? $e->safeContext() : ['exception' => $e::class],
                'finished_at' => now(),
            ]);
        }

        return ['log' => $log->refresh(), 'conflicts' => $product->openConflicts()->count()];
    }

    /**
     * @return array{ok: bool, message: string, log: ?CatalogSyncLog}
     */
    public function resolveConflict(CatalogConflict $conflict, string $choice): array
    {
        $conflict->loadMissing(['product.shop.marketplace', 'product.marketplace', 'product.masterProduct', 'product.variations', 'product.channels']);

        if ($choice === 'local') {
            $product = $conflict->product;
            $log = $this->export($product, [$conflict->field], 'conflict_resolve');

            if ($log->status !== CatalogSyncLog::STATUS_SUCCESS) {
                return [
                    'ok' => false,
                    'message' => $log->error ?: ($log->message ?: 'Perubahan belum dapat dikirim ke marketplace.'),
                    'log' => $log,
                ];
            }

            $this->conflicts->markResolvedLocal($conflict);

            return [
                'ok' => true,
                'message' => 'Konflik '.$conflict->fieldLabel().' diselesaikan memakai data ThreeShop dan dikirim ke marketplace.',
                'log' => $log,
            ];
        }

        if ($choice === 'remote') {
            $this->conflicts->applyRemote($conflict);

            return [
                'ok' => true,
                'message' => 'Data marketplace untuk '.$conflict->fieldLabel().' diterapkan ke ThreeShop.',
                'log' => null,
            ];
        }

        if ($choice === 'ignore') {
            $this->conflicts->ignore($conflict);

            return [
                'ok' => true,
                'message' => 'Konflik '.$conflict->fieldLabel().' diabaikan; data ThreeShop dipertahankan.',
                'log' => null,
            ];
        }

        return ['ok' => false, 'message' => 'Pilihan penyelesaian konflik tidak dikenal.', 'log' => null];
    }

    private function cancelLog(CatalogSyncLog $log, Product $product, string $message): CatalogSyncLog
    {
        $log->update([
            'status' => CatalogSyncLog::STATUS_CANCELLED,
            'message' => $message,
            'error' => $message,
            'finished_at' => now(),
        ]);

        return $log->refresh();
    }

    private function failLog(CatalogSyncLog $log, Product $product, string $message): CatalogSyncLog
    {
        $product->markFailed($message);

        $log->update([
            'status' => CatalogSyncLog::STATUS_FAILED,
            'message' => $message,
            'error' => $message,
            'finished_at' => now(),
        ]);

        return $log->refresh();
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function touchChannel(Product $product, array $values): void
    {
        $channel = $product->channels()
            ->where('shop_id', $product->shop_id)
            ->first();

        if ($channel) {
            $channel->update($values);
        }
    }
}
