<?php

namespace App\Services\Shopee;

use App\Models\CatalogSyncLog;
use App\Models\MasterProduct;
use App\Models\Product;
use App\Models\ProductVariation;
use App\Models\Shop;
use App\Services\Marketplace\MarketplaceApiException;
use App\Services\Product\CatalogConflictService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Sinkronisasi katalog produk Shopee ke snapshot database.
 *
 * Endpoint resmi (Shop API):
 * - GET /api/v2/product/get_item_list
 *   offset, page_size (maks 100), item_status (NORMAL|UNLIST|BANNED|DELETED).
 *   Respons: response.items[], total_count, has_next_page, next (offset berikut).
 * - GET /api/v2/product/get_item_base_info
 *   item_id_list (maks 50). Respons: response.item_list[].
 * - GET /api/v2/product/get_model_list
 *   item_id. Respons: response.model[], response.tier_variation[].
 *
 * Stok yang dipakai adalah stok penjual (stock_info_v2.seller_stock[].stock).
 * Produk tanpa variasi disimpan sebagai satu baris product_variations dengan
 * external_model_id "0" sehingga Inventory selalu menjumlahkan stok di level
 * varian/model dan tidak pernah menjumlahkan stok induk + varian sekaligus.
 */
class ShopeeProductService
{
    public const PATH_ITEM_LIST = '/api/v2/product/get_item_list';

    public const PATH_ITEM_BASE_INFO = '/api/v2/product/get_item_base_info';

    public const PATH_MODEL_LIST = '/api/v2/product/get_model_list';

    /** Nilai item_status yang diterima Shopee (QUEUE ditolak API). */
    public const ITEM_STATUSES = ['NORMAL', 'UNLIST', 'BANNED', 'DELETED'];

    public const PAGE_SIZE = 100;

    public const BASE_BATCH = 50;

    public const MAX_ITEMS = 500;

    public const MAX_PAGES_PER_STATUS = 30;

    public function __construct(
        private readonly ShopeeApiClient $client,
        private readonly CatalogConflictService $conflicts,
    ) {}

    /**
     * Ambil katalog dari Shopee tanpa menulis ke database.
     *
     * @param  list<string>|null  $onlyItemIds
     * @param  list<string>  $statuses
     * @return array{entries: list<array<string, mixed>>, item_statuses: array<string, string>, active_ids: list<string>, deleted_ids: list<string>, missing: int, failed: int, truncated: bool}
     */
    public function fetchRemote(Shop $shop, ?array $onlyItemIds = null, array $statuses = self::ITEM_STATUSES): array
    {
        $itemStatuses = [];
        $truncated = false;

        if ($onlyItemIds !== null) {
            foreach ($onlyItemIds as $id) {
                $id = trim((string) $id);

                if ($id !== '') {
                    $itemStatuses[$id] = strtoupper((string) ($statuses[0] ?? 'NORMAL'));
                }
            }
        } else {
            foreach ($statuses as $itemStatus) {
                $offset = 0;
                $pages = 0;

                while ($pages < self::MAX_PAGES_PER_STATUS) {
                    $pages++;

                    $response = $this->client->get($shop, self::PATH_ITEM_LIST, [
                        'offset' => $offset,
                        'page_size' => self::PAGE_SIZE,
                        'item_status' => $itemStatus,
                    ]);

                    $payload = $response['response'] ?? [];
                    // Respons asli Shopee memakai key "item"; terima juga "items" untuk kompatibilitas.
                    $items = is_array($payload['item'] ?? null)
                        ? $payload['item']
                        : (is_array($payload['items'] ?? null) ? $payload['items'] : []);

                    foreach ($items as $row) {
                        $id = (string) ($row['item_id'] ?? '');

                        if ($id !== '' && ! isset($itemStatuses[$id])) {
                            $itemStatuses[$id] = strtoupper((string) ($row['item_status'] ?? $itemStatus));
                        }
                    }

                    if (count($itemStatuses) >= self::MAX_ITEMS) {
                        $truncated = true;
                        break 2;
                    }

                    $hasNext = (bool) ($payload['has_next_page'] ?? false);
                    $next = $payload['next_offset'] ?? $payload['next'] ?? null;

                    if (! $hasNext || $items === []) {
                        break;
                    }

                    if (is_numeric($next) && (int) $next > $offset) {
                        $offset = (int) $next;
                    } else {
                        $offset += self::PAGE_SIZE;
                    }
                }
            }
        }

        $deletedIds = array_keys(array_filter($itemStatuses, fn (string $status) => in_array($status, ['DELETED', 'SELLER_DELETE'], true)));
        $activeIds = array_values(array_diff(array_keys($itemStatuses), $deletedIds));
        $missing = 0;
        $failed = 0;
        $entries = [];

        foreach (array_chunk($activeIds, self::BASE_BATCH) as $chunk) {
            $response = $this->client->get($shop, self::PATH_ITEM_BASE_INFO, [
                'item_id_list' => implode(',', $chunk),
            ]);

            $payload = $response['response'] ?? [];
            $baseItems = is_array($payload['item_list'] ?? null) ? $payload['item_list'] : [];
            $byId = [];

            foreach ($baseItems as $item) {
                if (is_array($item) && isset($item['item_id'])) {
                    $byId[(string) $item['item_id']] = $item;
                }
            }

            foreach ($chunk as $itemId) {
                $base = $byId[$itemId] ?? null;

                if (! $base) {
                    $missing++;
                    $entries[] = $this->preparePlaceholder($shop, (string) $itemId, $itemStatuses[$itemId] ?? 'UNKNOWN');

                    continue;
                }

                $payloadItem = $this->prepareProduct($shop, $base, $itemStatuses[$itemId] ?? null);

                if ($payloadItem['has_model']) {
                    try {
                        $models = $this->fetchModels($shop, (string) $itemId);
                        $payloadItem['variations'] = $this->mapModelVariations($payloadItem['base'], $models['models'], $models['tiers']);
                    } catch (MarketplaceApiException $e) {
                        if ($e->requiresReauth) {
                            throw $e;
                        }

                        // Gagal mengambil model: pakai stok level produk sebagai varian default.
                        $failed++;
                        $payloadItem['variations'] = [$this->baseVariation($payloadItem['base'], $payloadItem['product'])];
                    }
                } else {
                    $payloadItem['variations'] = [$this->baseVariation($payloadItem['base'], $payloadItem['product'])];
                }

                $entries[] = $payloadItem;
            }
        }

        return [
            'entries' => $entries,
            'item_statuses' => $itemStatuses,
            'active_ids' => $activeIds,
            'deleted_ids' => $deletedIds,
            'missing' => $missing,
            'failed' => $failed,
            'truncated' => $truncated,
        ];
    }

    /**
     * Ambil detail satu produk Shopee (base info + model) untuk ditarik manual.
     *
     * @return array<string, mixed>
     */
    public function fetchRemoteItem(Shop $shop, string $itemId): array
    {
        $remote = $this->fetchRemote($shop, [$itemId], ['NORMAL']);
        $entry = $remote['entries'][0] ?? null;

        if (! $entry || ($entry['product']['metadata']['detail_unavailable'] ?? false)) {
            throw new MarketplaceApiException('shopee', 'get_item_base_info', 'Detail produk #'.$itemId.' tidak ditemukan di Shopee.', 'item_not_found');
        }

        return $entry;
    }

    /**
     * @return array{found:int, saved:int, models:int, missing:int, failed:int, deleted:int, truncated:bool}
     */
    public function syncProducts(Shop $shop): array
    {
        $remote = $this->fetchRemote($shop);
        $saved = 0;
        $modelCount = 0;
        $deleted = 0;

        if ($remote['deleted_ids'] !== []) {
            $deleted += $this->deleteShopeeProducts($shop, $remote['deleted_ids']);
        }

        foreach (array_chunk($remote['entries'], self::BASE_BATCH) as $chunk) {
            DB::transaction(function () use ($shop, $chunk, &$saved, &$modelCount) {
                foreach ($chunk as $entry) {
                    $result = $this->persistEntryData($shop, $entry);
                    $modelCount += $result['variations'];
                    $saved++;
                }
            });
        }

        if (! $remote['truncated']) {
            $deleted += $this->reconcileDeletedProducts($shop, $remote['active_ids']);
        }

        return [
            'found' => count($remote['item_statuses']),
            'saved' => $saved,
            'models' => $modelCount,
            'missing' => $remote['missing'],
            'failed' => $remote['failed'],
            'deleted' => $deleted,
            'truncated' => $remote['truncated'],
        ];
    }

    /**
     * Hapus produk lokal untuk item Shopee yang sudah berstatus DELETED.
     *
     * @param  list<string>  $itemIds
     */
    private function deleteShopeeProducts(Shop $shop, array $itemIds): int
    {
        if ($itemIds === []) {
            return 0;
        }

        $products = Product::query()
            ->where('shop_id', $shop->id)
            ->whereIn('external_item_id', $itemIds)
            ->get();

        return $this->deleteLocalProducts($products);
    }

    /**
     * Produk Shopee yang tidak muncul lagi di daftar item dianggap sudah
     * dihapus dari Shopee. Produk lokal (LOCAL-*) tidak disentuh, dan produk
     * yang baru dibuat/diubah dalam 2 menit terakhir dilewati untuk menghindari
     * race dengan proses publish yang baru selesai.
     *
     * @param  list<string>  $activeItemIds
     */
    private function reconcileDeletedProducts(Shop $shop, array $activeItemIds): int
    {
        $products = Product::query()
            ->where('shop_id', $shop->id)
            ->where('external_item_id', 'regexp', '^[0-9]+$')
            ->when($activeItemIds !== [], fn ($query) => $query->whereNotIn('external_item_id', $activeItemIds))
            ->where(function ($query) {
                $query->whereNull('updated_at')->orWhere('updated_at', '<', now()->subMinutes(2));
            })
            ->get();

        return $this->deleteLocalProducts($products);
    }

    /**
     * @param  \Illuminate\Database\Eloquent\Collection<int, Product>  $products
     */
    private function deleteLocalProducts($products): int
    {
        $count = 0;

        foreach ($products as $product) {
            app(\App\Services\Product\ProductCatalogService::class)->delete($product);
            $count++;
        }

        return $count;
    }

    /**
     * @return array{models: list<array<string, mixed>>, tiers: list<array<string, mixed>>}
     */
    private function fetchModels(Shop $shop, string $itemId): array
    {
        $response = $this->client->get($shop, self::PATH_MODEL_LIST, ['item_id' => $itemId]);
        $payload = $response['response'] ?? [];

        return [
            'models' => is_array($payload['model'] ?? null) ? array_values(array_filter($payload['model'], 'is_array')) : [],
            'tiers' => is_array($payload['tier_variation'] ?? null) ? array_values(array_filter($payload['tier_variation'], 'is_array')) : [],
        ];
    }

    /**
     * @param  array<string, mixed>  $base
     * @return array{base: array<string, mixed>, product: array<string, mixed>, has_model: bool}
     */
    private function prepareProduct(Shop $shop, array $base, ?string $fallbackStatus): array
    {
        $rawStatus = strtoupper((string) ($base['item_status'] ?? $fallbackStatus ?? 'NORMAL'));
        [$currency, $originalPrice, $currentPrice] = $this->priceInfo($base['price_info'] ?? null);
        [$stock, $reserved] = $this->stockInfo($base['stock_info_v2'] ?? null);

        $image = $this->stringOrNull($base['image']['image_url_list'][0] ?? $base['image_url'] ?? null);
        $hasModel = (bool) ($base['has_model'] ?? false);

        $preOrder = is_array($base['pre_order'] ?? null) ? $base['pre_order'] : [];
        $isPo = filter_var($preOrder['is_pre_order'] ?? false, FILTER_VALIDATE_BOOLEAN);

        $dimension = is_array($base['dimension'] ?? null) ? $base['dimension'] : [];
        $weight = is_numeric($base['weight'] ?? null) ? round((float) $base['weight'], 2) : null;

        $metadata = array_filter([
            'weight' => $base['weight'] ?? null,
            'dimension' => $base['dimension'] ?? null,
            'condition' => $base['condition'] ?? null,
            'pre_order' => $base['pre_order'] ?? null,
            'gtin_code' => $this->stringOrNull($base['gtin_code'] ?? null),
            'item_status' => $rawStatus,
        ], fn ($value) => $value !== null && $value !== '');

        $product = [
            'user_id' => $shop->user_id,
            'marketplace_id' => $shop->marketplace_id,
            'shop_id' => $shop->id,
            'external_item_id' => (string) $base['item_id'],
            'name' => $this->limit(trim((string) ($base['item_name'] ?? 'Produk')), 255) ?: 'Produk',
            'description' => $this->stringOrNull($base['description'] ?? null),
            'gtin_code' => $this->stringOrNull($base['gtin_code'] ?? null),
            'weight' => $weight,
            'package_length' => is_numeric($dimension['package_length'] ?? null) ? max(1, (int) $dimension['package_length']) : null,
            'package_width' => is_numeric($dimension['package_width'] ?? null) ? max(1, (int) $dimension['package_width']) : null,
            'package_height' => is_numeric($dimension['package_height'] ?? null) ? max(1, (int) $dimension['package_height']) : null,
            'category_id' => $this->stringOrNull($base['category_id'] ?? null),
            'sku' => $this->stringOrNull($base['item_sku'] ?? null),
            'currency' => $currency,
            'price' => $currentPrice,
            'original_price' => $originalPrice,
            'stock_available' => $stock,
            'stock_reserved' => $reserved,
            'is_po' => $isPo,
            'po_days' => $isPo ? max(1, (int) ($preOrder['days_to_ship'] ?? 7)) : null,
            'has_model' => $hasModel,
            'status' => $rawStatus === 'NORMAL' ? Product::STATUS_ACTIVE : Product::STATUS_INACTIVE,
            'raw_status' => $this->limit($rawStatus, 32),
            'image_url' => $image,
            'variations_count' => 0,
            'metadata' => $metadata,
            'item_created_at' => $this->timestamp($base['create_time'] ?? null),
            'item_updated_at' => $this->timestamp($base['update_time'] ?? null),
            'synced_at' => now(),
        ];

        return ['base' => $base, 'product' => $product, 'has_model' => $hasModel];
    }

    /**
     * @return array{base: array<string, mixed>, product: array<string, mixed>, has_model: bool}
     */
    private function preparePlaceholder(Shop $shop, string $itemId, string $rawStatus): array
    {
        $status = strtoupper($rawStatus);

        $product = [
            'user_id' => $shop->user_id,
            'marketplace_id' => $shop->marketplace_id,
            'shop_id' => $shop->id,
            'external_item_id' => $itemId,
            'name' => 'Produk #'.$itemId.' (detail tidak tersedia)',
            'description' => null,
            'category_id' => null,
            'sku' => null,
            'currency' => null,
            'price' => 0,
            'original_price' => 0,
            'stock_available' => 0,
            'stock_reserved' => 0,
            'has_model' => false,
            'status' => Product::STATUS_INACTIVE,
            'raw_status' => $this->limit($status, 32),
            'image_url' => null,
            'variations_count' => 0,
            'metadata' => ['detail_unavailable' => true, 'item_status' => $status],
            'item_created_at' => null,
            'item_updated_at' => null,
            'synced_at' => now(),
        ];

        return ['base' => [], 'product' => $product, 'has_model' => false];
    }

    /**
     * @param  array<string, mixed>  $base
     * @param  array<string, mixed>  $product
     * @return array<string, mixed>
     */
    private function baseVariation(array $base, array $product): array
    {
        return [
            'external_model_id' => '0',
            'name' => 'Default',
            'sku' => $product['sku'],
            'price' => $product['price'],
            'original_price' => $product['original_price'],
            'stock_available' => (int) $product['stock_available'],
            'stock_reserved' => (int) $product['stock_reserved'],
            'is_po' => (bool) ($product['is_po'] ?? false),
            'po_days' => $product['po_days'] ?? null,
            'status' => $product['raw_status'],
            'image_url' => $product['image_url'],
            'options' => null,
            'metadata' => ['source' => 'item_base_info'],
        ];
    }

    /**
     * @param  array<string, mixed>  $base
     * @param  list<array<string, mixed>>  $models
     * @param  list<array<string, mixed>>  $tiers
     * @return list<array<string, mixed>>
     */
    private function mapModelVariations(array $base, array $models, array $tiers): array
    {
        $productImage = $this->stringOrNull($base['image']['image_url_list'][0] ?? $base['image_url'] ?? null);
        $variations = [];

        foreach ($models as $model) {
            $modelId = (string) ($model['model_id'] ?? '');

            if ($modelId === '') {
                continue;
            }

            [$currency, $originalPrice, $currentPrice] = $this->priceInfo($model['price_info'] ?? null);
            [$stock, $reserved] = $this->stockInfo($model['stock_info_v2'] ?? null);

            $options = [];
            $tierIndex = is_array($model['tier_index'] ?? null) ? $model['tier_index'] : [];

            foreach ($tierIndex as $index => $optionIndex) {
                $tier = $tiers[$index] ?? null;

                if (! is_array($tier)) {
                    continue;
                }

                $option = $tier['option_list'][(int) $optionIndex] ?? null;

                if (is_array($option)) {
                    $options[] = [
                        'name' => (string) ($tier['name'] ?? 'Variasi'),
                        'value' => (string) ($option['option'] ?? ''),
                    ];
                }
            }

            $image = $this->stringOrNull($model['image']['image_url_list'][0] ?? $model['image_url'] ?? null) ?? $productImage;
            $rawStatus = strtoupper((string) ($model['model_status'] ?? 'MODEL_NORMAL'));
            $preOrder = is_array($model['pre_order'] ?? null) ? $model['pre_order'] : [];
            $modelIsPo = filter_var($preOrder['is_pre_order'] ?? false, FILTER_VALIDATE_BOOLEAN);

            $variations[] = [
                'external_model_id' => $modelId,
                'name' => $this->limit($this->stringOrNull($model['model_name'] ?? null) ?? 'Variasi '.$modelId, 255),
                'sku' => $this->stringOrNull($model['model_sku'] ?? null),
                'price' => $currentPrice,
                'original_price' => $originalPrice,
                'stock_available' => $stock,
                'stock_reserved' => $reserved,
                'is_po' => $modelIsPo,
                'po_days' => $modelIsPo ? max(1, (int) ($preOrder['days_to_ship'] ?? 7)) : null,
                'status' => $this->limit($rawStatus, 32),
                'image_url' => $image,
                'options' => $options !== [] ? $options : null,
                'metadata' => array_filter([
                    'currency' => $currency,
                    'model_status' => $rawStatus,
                    'tier_index' => $tierIndex !== [] ? $tierIndex : null,
                ], fn ($value) => $value !== null),
            ];
        }

        return $variations;
    }

    /**
     * Simpan satu entry katalog Shopee (hasil fetchRemote / cache impor)
     * menjadi listing Product beserta variasinya.
     *
     * @param  array<string, mixed>  $entry
     */
    public function persistEntry(Shop $shop, array $entry, bool $detectConflicts = true, ?int $masterId = null): Product
    {
        return $this->persistEntryData($shop, $entry, $detectConflicts, $masterId)['product'];
    }

    /**
     * @param  array{base?: array<string, mixed>, product: array<string, mixed>, variations?: list<array<string, mixed>>}  $entry
     * @return array{product: Product, variations: int}
     */
    private function persistEntryData(Shop $shop, array $entry, bool $detectConflicts = true, ?int $masterId = null): array
    {
        $variations = $entry['variations'] ?? [];
        $productValues = $entry['product'];
        unset($productValues['master_product_id']);

        // Stok utama adalah sumber kebenaran: jangan menimpa stok varian
        // yang sudah ada saat menarik data produk dari Shopee.
        $existingProduct = Product::query()
            ->where('shop_id', $shop->id)
            ->where('external_item_id', $productValues['external_item_id'])
            ->first();

        $existingStocks = [];
        $existingVariations = collect();

        if ($existingProduct) {
            $existingVariations = ProductVariation::query()
                ->where('product_id', $existingProduct->id)
                ->get()
                ->keyBy('external_model_id');
            $existingStocks = $existingVariations
                ->map(fn (ProductVariation $variation) => (int) $variation->stock_available)
                ->all();

            foreach ($variations as &$variation) {
                $modelId = (string) $variation['external_model_id'];
                if (array_key_exists($modelId, $existingStocks)) {
                    $variation['stock_available'] = (int) $existingStocks[$modelId];
                }
            }
            unset($variation);
        }

        // Stok produk induk = jumlah stok varian aktual (tidak pernah dijumlahkan dengan stok varian lagi).
        $productValues['stock_available'] = array_sum(array_map(fn ($variation) => (int) $variation['stock_available'], $variations));
        $productValues['stock_reserved'] = array_sum(array_map(fn ($variation) => (int) $variation['stock_reserved'], $variations));

        $realVariations = array_values(array_filter($variations, fn ($variation) => (string) $variation['external_model_id'] !== '0'));
        $productValues['variations_count'] = count($realVariations);
        $productValues['has_model'] = $productValues['has_model'] && $realVariations !== [];

        // Harga produk: harga varian terendah bila ada model, selain itu harga dasar.
        if ($realVariations !== []) {
            $productValues['price'] = min(array_map(fn ($variation) => (float) $variation['price'], $realVariations));
        }

        $conflictFields = [];

        if ($existingProduct && $detectConflicts) {
            $conflictFields = array_keys($this->conflicts->detect($existingProduct, [
                'name' => $productValues['name'] ?? null,
                'description' => $productValues['description'] ?? null,
                'price' => $productValues['price'] ?? 0,
                'sku' => $productValues['sku'] ?? null,
            ]));

            foreach ($conflictFields as $field) {
                $productValues[$field] = $existingProduct->{$field};
            }

            if (in_array('price', $conflictFields, true)) {
                foreach ($variations as &$variation) {
                    $existing = $existingVariations->get((string) $variation['external_model_id']);
                    if ($existing) {
                        $variation['price'] = $existing->price;
                        $variation['original_price'] = $existing->original_price;
                    }
                }
                unset($variation);
            }
        }

        $productValues['master_product_id'] = $existingProduct?->master_product_id ?: $masterId;
        $productValues['sync_status'] = $conflictFields !== [] ? Product::SYNC_PENDING : Product::SYNC_SYNCED;
        $productValues['sync_error'] = null;
        $productValues['last_sync_direction'] = CatalogSyncLog::DIRECTION_IMPORT;
        $productValues['last_sync_fields'] = ['name', 'description', 'price', 'sku', 'variations', 'status', 'images', 'category'];

        if (! $existingProduct) {
            $productValues['pending_fields'] = null;
        }

        $product = Product::query()->updateOrCreate(
            ['shop_id' => $shop->id, 'external_item_id' => $productValues['external_item_id']],
            $productValues,
        );

        $keepIds = [];

        foreach ($variations as $variation) {
            // stock_po sengaja tidak ditulis di sini agar stok PO manual pada
            // varian yang sama tidak hilang saat sinkronisasi.
            $model = ProductVariation::query()->updateOrCreate(
                ['product_id' => $product->id, 'external_model_id' => (string) $variation['external_model_id']],
                [
                    'shop_id' => $shop->id,
                    'name' => $variation['name'],
                    'sku' => $variation['sku'],
                    'price' => $variation['price'],
                    'original_price' => $variation['original_price'],
                    'stock_available' => (int) $variation['stock_available'],
                    'stock_reserved' => (int) $variation['stock_reserved'],
                    'is_po' => (bool) ($variation['is_po'] ?? false),
                    'po_days' => $variation['po_days'] ?? null,
                    'status' => $variation['status'],
                    'image_url' => $variation['image_url'],
                    'options' => $variation['options'],
                    'metadata' => $variation['metadata'],
                ],
            );

            $keepIds[] = $model->id;
        }

        // Hapus varian yang sudah tidak ada di API untuk produk ini.
        ProductVariation::query()
            ->where('product_id', $product->id)
            ->when($keepIds !== [], fn ($query) => $query->whereNotIn('id', $keepIds))
            ->delete();

        // Stok PO produk = total stok PO varian yang tersisa.
        $poVariations = ProductVariation::query()->where('product_id', $product->id)->where('is_po', true)->get();
        $product->forceFill([
            'stock_po' => (int) ProductVariation::query()->where('product_id', $product->id)->sum('stock_po'),
            'is_po' => $poVariations->isNotEmpty(),
            'po_days' => $poVariations->isNotEmpty() ? (int) $poVariations->max('po_days') : null,
        ])->saveQuietly();

        if ($masterId === null) {
            MasterProduct::syncFromListing($product->refresh());
        } elseif (! $product->master_product_id) {
            MasterProduct::ensureForProduct($product);
        }

        return ['product' => $product->refresh(), 'variations' => count($variations)];
    }

    /**
     * @return array{0: ?string, 1: float, 2: float} [currency, original_price, current_price]
     */
    private function priceInfo(mixed $priceInfo): array
    {
        if (! is_array($priceInfo) || $priceInfo === []) {
            return [null, 0.0, 0.0];
        }

        $first = $priceInfo[0] ?? null;

        if (! is_array($first)) {
            return [null, 0.0, 0.0];
        }

        $original = $this->money($first['original_price'] ?? 0);
        $current = array_key_exists('current_price', $first) ? $this->money($first['current_price']) : $original;

        return [
            $this->stringOrNull($first['currency'] ?? null),
            round($original, 2),
            round($current, 2),
        ];
    }

    /**
     * @return array{0: int, 1: int} [available, reserved]
     */
    private function stockInfo(mixed $stockInfo): array
    {
        if (! is_array($stockInfo)) {
            return [0, 0];
        }

        $available = null;
        $reserved = 0;

        if (is_array($stockInfo['seller_stock'] ?? null)) {
            $available = 0;
            foreach ($stockInfo['seller_stock'] as $entry) {
                if (is_array($entry) && is_numeric($entry['stock'] ?? null)) {
                    $available += max(0, (int) $entry['stock']);
                }
            }
        }

        if (is_array($stockInfo['summary_info'] ?? null)) {
            if ($available === null && is_numeric($stockInfo['summary_info']['total_available_stock'] ?? null)) {
                $available = max(0, (int) $stockInfo['summary_info']['total_available_stock']);
            }

            if (is_numeric($stockInfo['summary_info']['total_reserved_stock'] ?? null)) {
                $reserved = max(0, (int) $stockInfo['summary_info']['total_reserved_stock']);
            }
        }

        return [max(0, (int) ($available ?? 0)), $reserved];
    }

    private function money(mixed $value): float
    {
        return is_numeric($value) ? round((float) $value, 2) : 0.0;
    }

    private function timestamp(mixed $value): ?CarbonImmutable
    {
        if (! is_numeric($value) || (int) $value <= 0) {
            return null;
        }

        return CarbonImmutable::createFromTimestamp((int) $value, (string) config('app.timezone', 'Asia/Jakarta'));
    }

    private function stringOrNull(mixed $value): ?string
    {
        if ($value === null || $value === '' || is_array($value) || is_object($value)) {
            return null;
        }

        $text = trim((string) $value);

        return $text !== '' ? $text : null;
    }

    private function limit(?string $value, int $length): ?string
    {
        return $value === null ? null : mb_substr($value, 0, $length);
    }
}
