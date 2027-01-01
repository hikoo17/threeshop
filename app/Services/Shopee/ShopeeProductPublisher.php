<?php

namespace App\Services\Shopee;

use App\Models\Product;
use App\Models\ProductVariation;
use App\Models\Shop;
use App\Services\Marketplace\MarketplaceApiException;
use App\Support\Demo\ProductPoster;
use Illuminate\Support\Str;

/**
 * Mengirim produk lokal dari web ke katalog Shopee lewat Product API
 * (media_space/upload_image + product/add_item).
 */
class ShopeeProductPublisher
{
    public const PATH_UPLOAD_IMAGE = '/api/v2/media_space/upload_image';

    public const PATH_INIT_VIDEO_UPLOAD = '/api/v2/media_space/init_video_upload';

    public const PATH_UPLOAD_VIDEO_PART = '/api/v2/media_space/upload_video_part';

    public const PATH_COMPLETE_VIDEO_UPLOAD = '/api/v2/media_space/complete_video_upload';

    public const PATH_VIDEO_UPLOAD_RESULT = '/api/v2/media_space/get_video_upload_result';

    public const PATH_ADD_ITEM = '/api/v2/product/add_item';

    public const PATH_UPDATE_ITEM = '/api/v2/product/update_item';

    public const PATH_UPDATE_PRICE = '/api/v2/product/update_price';

    public const PATH_UPDATE_STOCK = '/api/v2/product/update_stock';

    public const PATH_DELETE_ITEM = '/api/v2/product/delete_item';

    public const PATH_UPDATE_MODEL = '/api/v2/product/update_model';

    public const PATH_ADD_MODEL = '/api/v2/product/add_model';

    public const PATH_UPDATE_TIER_VARIATION = '/api/v2/product/update_tier_variation';

    public const PATH_INIT_TIER_VARIATION = '/api/v2/product/init_tier_variation';

    public const DEFAULT_CATEGORY_ID = 300332;

    public const DEFAULT_WEIGHT = 0.3;

    public const MAX_VARIATION_PRICE_RATIO = 5;

    /** @var list<int> */
    public const DEFAULT_LOGISTICS = [81017, 81016];

    public function __construct(private readonly ShopeeApiClient $client) {}

    public function publish(Product $product): Product
    {
        $product->loadMissing(['variations', 'shop.marketplace']);
        $shop = $product->shop;

        if (! $shop || ! $shop->supportsCommerceSync()) {
            throw new MarketplaceApiException('shopee', 'add_item', 'Toko Shopee untuk produk ini tidak dapat mengirim produk.', 'shop_unavailable');
        }

        if (! $product->isLocal()) {
            return $product;
        }

        $this->assertVariationPriceRatio($product->variations);

        $imageIds = $this->uploadImages($shop, $product);
        $variationImageIds = $this->uploadVariationImages($shop, $product->variations);
        $videoUploadId = $this->uploadProductVideo($shop, $product);
        $payload = $this->buildPayload($product, $imageIds, $variationImageIds);

        if ($videoUploadId !== null) {
            $payload['video_upload_id'] = [$videoUploadId];
        }

        $response = $this->client->post($shop, self::PATH_ADD_ITEM, [], $payload);
        $itemId = trim((string) ($response['response']['item_id'] ?? ''));

        if ($itemId === '') {
            throw new MarketplaceApiException('shopee', 'add_item', 'Respons add_item Shopee tidak menyertakan item_id.', 'missing_item_id');
        }

        $product->forceFill([
            'external_item_id' => $itemId,
            'raw_status' => $product->status === Product::STATUS_ACTIVE ? 'NORMAL' : 'UNLIST',
            'synced_at' => now(),
            'metadata' => array_merge((array) ($product->metadata ?? []), [
                'source' => 'shopee',
                'published_from_web' => true,
                'published_at' => now()->toIso8601String(),
                'video_upload_id' => $videoUploadId,
                'video_synced_url' => $product->video_url,
            ]),
        ])->save();

        if ($product->variations->count() > 1) {
            $this->client->post($shop, self::PATH_INIT_TIER_VARIATION, [], $this->tierVariationPayload((int) $itemId, $product, $variationImageIds));
        }

        try {
            app(ShopeeProductService::class)->syncProducts($shop);
        } catch (\Throwable) {
        }

        return $product->refresh();
    }

    /**
     * @param  list<string>|null  $fields  field katalog yang dikirim (null = semua field katalog)
     */
    public function update(Product $product, bool $pushStock = true, ?array $fields = null): Product
    {
        $product->loadMissing('shop.marketplace');
        $shop = $product->shop;
        $itemId = trim((string) $product->external_item_id);

        if (! $shop || ! $shop->supportsCommerceSync() || $product->isLocal() || ! ctype_digit($itemId)) {
            return $product;
        }

        $catalogFields = $fields === null
            ? null
            : array_values(array_intersect($fields, ['name', 'description', 'price', 'sku', 'variations', 'status', 'images']));
        $wants = fn (string $field) => $catalogFields === null || in_array($field, $catalogFields, true);

        $itemIdInt = (int) $itemId;
        $variations = $product->variations()->orderBy('id')->get();

        if ($wants('price') || $wants('variations')) {
            $this->assertVariationPriceRatio($variations);
        }

        $isModelVariation = fn (ProductVariation $variation) => ctype_digit((string) $variation->external_model_id) && (int) $variation->external_model_id > 0;
        $models = $variations->filter($isModelVariation)->values();

        // Produk berubah dari single variation menjadi multi variation, atau
        // init_tier_variation sebelumnya belum berhasil: buat tier variation.
        if ($wants('variations') && $variations->count() > 1 && $models->isEmpty()) {
            $variationImageIds = $this->uploadVariationImages($shop, $variations);
            $this->client->post($shop, self::PATH_INIT_TIER_VARIATION, [], $this->tierVariationPayload($itemIdInt, $product, $variationImageIds));
            $this->assignModelIdsFromShopee($shop, $product, $itemIdInt);
            $variations = $product->variations()->orderBy('id')->get();
            $models = $variations->filter($isModelVariation)->values();
        } elseif ($wants('variations') && $models->isNotEmpty()) {
            $current = $this->fetchModelData($shop, $itemIdInt);
            $tierIndexByModelId = [];
            foreach ($current['models'] as $model) {
                $tierIndexByModelId[(string) ($model['model_id'] ?? '')] = (int) ($model['tier_index'][0] ?? 0);
            }

            $existing = $variations
                ->filter(fn (ProductVariation $variation) => $isModelVariation($variation) && isset($tierIndexByModelId[(string) $variation->external_model_id]))
                ->sortBy(fn (ProductVariation $variation) => $tierIndexByModelId[(string) $variation->external_model_id])
                ->values();
            $new = $variations
                ->reject(fn (ProductVariation $variation) => $isModelVariation($variation) && isset($tierIndexByModelId[(string) $variation->external_model_id]))
                ->values();
            $ordered = $existing->concat($new)->values();

            $localModelIds = $variations
                ->filter($isModelVariation)
                ->map(fn (ProductVariation $variation) => (string) $variation->external_model_id)
                ->all();
            $removedModels = collect($current['models'])
                ->reject(fn (array $model) => in_array((string) ($model['model_id'] ?? ''), $localModelIds, true))
                ->values();

            $variationImageIds = $this->uploadVariationImages($shop, $ordered);
            $existingTierOptions = $current['tiers'][0]['option_list'] ?? [];
            $optionList = [];
            $needsTierUpdate = $new->isNotEmpty() || $removedModels->isNotEmpty();

            foreach ($ordered as $variation) {
                $option = ['option' => Str::limit((string) ($variation->name ?: 'Variasi '.$variation->id), 20, '')];
                $oldTierIndex = $isModelVariation($variation)
                    ? ($tierIndexByModelId[(string) $variation->external_model_id] ?? null)
                    : null;

                if (isset($variationImageIds[$variation->id])) {
                    $option['image'] = ['image_id' => $variationImageIds[$variation->id]];
                    $needsTierUpdate = true;
                } elseif ($oldTierIndex !== null && isset($existingTierOptions[$oldTierIndex]['image']['image_id'])) {
                    $option['image'] = ['image_id' => $existingTierOptions[$oldTierIndex]['image']['image_id']];
                }

                if ($oldTierIndex !== null && ($existingTierOptions[$oldTierIndex]['option'] ?? null) !== $option['option']) {
                    $needsTierUpdate = true;
                }

                $optionList[] = $option;
            }

            if ($needsTierUpdate) {
                $payload = [
                    'item_id' => $itemIdInt,
                    'tier_variation' => [[
                        'name' => 'Variasi',
                        'option_list' => $optionList,
                    ]],
                ];

                if ($existing->isNotEmpty()) {
                    $payload['model_list'] = $existing->map(function (ProductVariation $variation) use ($ordered) {
                        $tierIndex = $ordered->search(fn (ProductVariation $row) => $row->id === $variation->id);

                        return [
                            'model_id' => (int) $variation->external_model_id,
                            'tier_index' => [(int) $tierIndex],
                        ];
                    })->values()->all();
                }

                $this->client->post($shop, self::PATH_UPDATE_TIER_VARIATION, [], $payload);
            }

            foreach ($new as $variation) {
                $tierIndex = $ordered->search(fn (ProductVariation $row) => $row->id === $variation->id);
                $response = $this->client->post($shop, self::PATH_ADD_MODEL, [], [
                    'item_id' => $itemIdInt,
                    'model_list' => [[
                        'tier_index' => [(int) $tierIndex],
                        'original_price' => max(1, (int) round((float) $variation->price)),
                        'model_sku' => Str::limit((string) ($variation->sku ?: 'SKU-'.$product->id.'-'.($tierIndex + 1)), 100, ''),
                        'seller_stock' => [['stock' => max(0, (int) $variation->stock_available)]],
                    ]],
                ]);

                $newModelId = $response['response']['model'][0]['model_id'] ?? null;
                if ($newModelId !== null && $newModelId !== '') {
                    $variation->update(['external_model_id' => (string) $newModelId]);
                }
            }

            $models = $product->variations()->get()->filter($isModelVariation)->values();
        }

        $firstVariation = $variations->first();
        $itemPayload = ['item_id' => $itemIdInt];

        if ($wants('name')) {
            $itemPayload['item_name'] = Str::limit(trim((string) $product->name), 120, '');
            $itemPayload['weight'] = $this->productWeight($product);
        }

        if ($wants('description')) {
            $itemPayload['description'] = trim((string) ($product->description ?: $product->name));
        }

        if ($wants('status')) {
            $itemPayload['item_status'] = $product->status === Product::STATUS_ACTIVE ? 'NORMAL' : 'UNLIST';
        }

        if ($wants('name') && ($gtin = trim((string) ($product->gtin_code ?? ''))) !== '') {
            $itemPayload['gtin_code'] = $gtin;
        }

        $videoUploadId = $wants('images') ? $this->uploadProductVideo($shop, $product) : null;

        if ($wants('images')) {
            if ($videoUploadId !== null) {
                $itemPayload['video_upload_id'] = [$videoUploadId];
            } elseif (trim((string) ($product->video_url ?? '')) === '' && ! empty(((array) ($product->metadata ?? []))['video_upload_id'])) {
                $itemPayload['video_upload_id'] = [];
            }
        }

        if ($models->isEmpty() && $wants('variations')) {
            $itemPayload['pre_order'] = $firstVariation
                ? $this->preOrderPayload($firstVariation)
                : ($product->is_po
                    ? ['is_pre_order' => true, 'days_to_ship' => $product->poEstimateDays()]
                    : ['is_pre_order' => false]);
        }

        if (count($itemPayload) > 1) {
            $this->client->post($shop, self::PATH_UPDATE_ITEM, [], $itemPayload);
        }

        if ($wants('images') && ($videoUploadId !== null || (trim((string) ($product->video_url ?? '')) === '' && ! empty(((array) ($product->metadata ?? []))['video_upload_id'])))) {
            $product->forceFill(['metadata' => array_merge((array) ($product->metadata ?? []), [
                'video_upload_id' => $videoUploadId,
                'video_synced_url' => $product->video_url,
            ])])->save();
        }

        if ($models->isEmpty()) {
            if ($wants('price')) {
                $price = max(1, (int) round((float) $product->price));

                $this->client->post($shop, self::PATH_UPDATE_PRICE, [], [
                    'item_id' => $itemIdInt,
                    'price_list' => [['original_price' => $price]],
                ]);
            }

            if ($pushStock) {
                $stock = max(0, (int) $product->stock_available);

                $this->client->post($shop, self::PATH_UPDATE_STOCK, [], [
                    'item_id' => $itemIdInt,
                    'stock_list' => [['seller_stock' => [['stock' => $stock]]]],
                ]);
            }
        } else {
            if ($wants('variations')) {
                $this->client->post($shop, self::PATH_UPDATE_MODEL, [], [
                    'item_id' => $itemIdInt,
                    'model' => $models->map(fn (ProductVariation $variation) => [
                        'model_id' => (int) $variation->external_model_id,
                        'pre_order' => $this->preOrderPayload($variation),
                    ])->values()->all(),
                ]);
            }

            if ($wants('price')) {
                $this->client->post($shop, self::PATH_UPDATE_PRICE, [], [
                    'item_id' => $itemIdInt,
                    'price_list' => $models->map(fn (ProductVariation $variation) => [
                        'model_id' => (int) $variation->external_model_id,
                        'original_price' => max(1, (int) round((float) $variation->price)),
                    ])->values()->all(),
                ]);
            }

            if ($pushStock) {
                $this->client->post($shop, self::PATH_UPDATE_STOCK, [], [
                    'item_id' => $itemIdInt,
                    'stock_list' => $models->map(fn (ProductVariation $variation) => [
                        'model_id' => (int) $variation->external_model_id,
                        'seller_stock' => [['stock' => max(0, (int) $variation->stock_available)]],
                    ])->values()->all(),
                ]);
            }
        }

        $product->forceFill(['item_updated_at' => now()])->save();

        return $product->refresh();
    }

    /**
     * @return array{models: array<int, array<string, mixed>>, tiers: array<int, array<string, mixed>>}
     */
    private function fetchModelData(Shop $shop, int $itemId): array
    {
        $response = $this->client->get($shop, ShopeeProductService::PATH_MODEL_LIST, ['item_id' => $itemId]);
        $payload = $response['response'] ?? [];

        return [
            'models' => is_array($payload['model'] ?? null) ? array_values(array_filter($payload['model'], 'is_array')) : [],
            'tiers' => is_array($payload['tier_variation'] ?? null) ? array_values(array_filter($payload['tier_variation'], 'is_array')) : [],
        ];
    }

    private function assignModelIdsFromShopee(Shop $shop, Product $product, int $itemId): void
    {
        $data = $this->fetchModelData($shop, $itemId);
        $variations = $product->variations()->orderBy('id')->get()->values();

        foreach ($data['models'] as $model) {
            $modelId = (string) ($model['model_id'] ?? '');
            $tierIndex = (int) ($model['tier_index'][0] ?? -1);
            $variation = $variations->get($tierIndex);

            if ($variation && $modelId !== '') {
                $variation->update(['external_model_id' => $modelId]);
            }
        }
    }

    public function delete(Product $product): void
    {
        $product->loadMissing('shop.marketplace');
        $shop = $product->shop;
        $itemId = trim((string) $product->external_item_id);

        if (! $shop || ! $shop->supportsCommerceSync() || $product->isLocal() || ! ctype_digit($itemId)) {
            return;
        }

        $this->client->post($shop, self::PATH_DELETE_ITEM, [], [
            'item_id' => (int) $itemId,
        ]);
    }

    public function pushStock(Product $product): void
    {
        $product->loadMissing(['variations', 'shop.marketplace']);
        $shop = $product->shop;
        $itemId = trim((string) $product->external_item_id);

        if (! $shop || ! $shop->supportsCommerceSync() || ! ctype_digit($itemId)) {
            return;
        }

        $variations = $product->variations()->get();
        $models = $variations
            ->filter(fn (ProductVariation $variation) => ctype_digit((string) $variation->external_model_id) && (int) $variation->external_model_id > 0)
            ->values();

        if ($models->isEmpty()) {
            $this->client->post($shop, self::PATH_UPDATE_STOCK, [], [
                'item_id' => (int) $itemId,
                'stock_list' => [[
                    'seller_stock' => [['stock' => max(0, (int) $variations->sum('stock_available'))]],
                ]],
            ]);

            return;
        }

        $this->client->post($shop, self::PATH_UPDATE_STOCK, [], [
            'item_id' => (int) $itemId,
            'stock_list' => $models->map(fn (ProductVariation $variation) => [
                'model_id' => (int) $variation->external_model_id,
                'seller_stock' => [['stock' => max(0, (int) $variation->stock_available)]],
            ])->values()->all(),
        ]);
    }

    /**
     * @return array{is_pre_order: bool, days_to_ship?: int}
     */
    private function preOrderPayload(ProductVariation $variation): array
    {
        if (! $variation->is_po) {
            return ['is_pre_order' => false];
        }

        return [
            'is_pre_order' => true,
            'days_to_ship' => $variation->poEstimateDays(),
        ];
    }
    /**
     * @return list<string>
     */
    private function uploadProductVideo(Shop $shop, Product $product): ?string
    {
        $url = trim((string) ($product->video_url ?? ''));

        if (! str_starts_with($url, '/uploads/')) {
            return null;
        }

        $path = public_path(ltrim($url, '/'));

        if (! is_file($path)) {
            return null;
        }

        $size = filesize($path);
        if (! $size || $size > 30 * 1024 * 1024) {
            return null;
        }

        $chunks = [];

        try {
            $init = $this->client->post($shop, self::PATH_INIT_VIDEO_UPLOAD, [], [
                'file_md5' => md5_file($path),
                'file_size' => $size,
            ]);
            $uploadId = trim((string) ($init['response']['video_upload_id'] ?? ''));

            if ($uploadId === '') {
                return null;
            }

            $chunkSize = 4 * 1024 * 1024;
            $seqList = [];
            $handle = fopen($path, 'rb');

            if (! $handle) {
                return null;
            }

            $seq = 0;
            while (! feof($handle)) {
                $data = fread($handle, $chunkSize);
                if ($data === '' || $data === false) {
                    break;
                }

                $chunkPath = tempnam(sys_get_temp_dir(), 'shopee-video-');
                file_put_contents($chunkPath, $data);
                $chunks[] = $chunkPath;
                $this->client->postMultipart(
                    $shop,
                    self::PATH_UPLOAD_VIDEO_PART,
                    [],
                    ['part_content' => $chunkPath],
                    [
                        'video_upload_id' => $uploadId,
                        'part_seq' => (string) $seq,
                        'content_md5' => md5_file($chunkPath),
                    ],
                );
                $seqList[] = $seq;
                $seq++;
            }
            fclose($handle);

            if ($seqList === []) {
                return null;
            }

            $this->client->post($shop, self::PATH_COMPLETE_VIDEO_UPLOAD, [], [
                'video_upload_id' => $uploadId,
                'part_seq_list' => $seqList,
                'upload_cost' => 0,
            ]);

            for ($attempt = 0; $attempt < 8; $attempt++) {
                $result = $this->client->get($shop, self::PATH_VIDEO_UPLOAD_RESULT, ['video_upload_id' => $uploadId]);
                $payload = $result['response'] ?? [];
                $status = strtoupper((string) ($payload['status'] ?? $payload['video_status'] ?? $payload['video_upload_result']['status'] ?? ''));

                if ($status === 'SUCCEEDED') {
                    return $uploadId;
                }

                if (in_array($status, ['FAILED', 'CANCELLED'], true)) {
                    return null;
                }

                sleep(2);
            }
        } catch (\Throwable) {
            return null;
        } finally {
            foreach ($chunks as $chunkPath) {
                if (is_file($chunkPath)) {
                    @unlink($chunkPath);
                }
            }
        }

        return null;
    }

    private function uploadImages(Shop $shop, Product $product): array
    {
        $paths = [];

        foreach ($product->imageList() as $url) {
            if (str_starts_with($url, '/uploads/')) {
                $local = public_path(ltrim($url, '/'));

                if (is_file($local)) {
                    $paths[] = $local;
                }
            }
        }

        $palettes = [
            ['#0f172a', '#334155', '#38bdf8'],
            ['#064e3b', '#16a34a', '#bef264'],
            ['#1e1b4b', '#4338ca', '#c7d2fe'],
        ];

        // Shopee mewajibkan 2–9 gambar produk.
        while (count($paths) < 2) {
            $index = count($paths) + 1;
            $paths[] = ProductPoster::make(
                'local-product-'.$product->id.'-'.$index,
                (string) $product->name,
                'Produk dari web • Tutax',
                $palettes[($index - 1) % count($palettes)],
                $index === 1 ? 'tumbler' : 'shirt',
            );
        }

        $paths = array_slice($paths, 0, 9);
        $imageIds = [];

        foreach ($paths as $path) {
            $upload = $this->client->postMultipart($shop, self::PATH_UPLOAD_IMAGE, ['scene' => 'normal'], ['image' => $path]);
            $imageId = $upload['response']['image_info']['image_id'] ?? null;

            if (is_string($imageId) && $imageId !== '') {
                $imageIds[] = $imageId;
            }
        }

        if ($imageIds === []) {
            throw new MarketplaceApiException('shopee', 'upload_image', 'Gagal mengunggah gambar produk ke Shopee Media Space.', 'upload_failed');
        }

        return $imageIds;
    }

    /**
     * @param  iterable<ProductVariation>  $variations
     * @return array<int, string> variation id => Shopee image_id
     */
    private function uploadVariationImages(Shop $shop, iterable $variations): array
    {
        $ids = [];

        foreach ($variations as $variation) {
            $url = (string) ($variation->image_url ?? '');

            if (! str_starts_with($url, '/uploads/')) {
                continue;
            }

            $local = public_path(ltrim($url, '/'));

            if (! is_file($local)) {
                continue;
            }

            $upload = $this->client->postMultipart($shop, self::PATH_UPLOAD_IMAGE, ['scene' => 'normal'], ['image' => $local]);
            $imageId = $upload['response']['image_info']['image_id'] ?? null;

            if (is_string($imageId) && $imageId !== '') {
                $ids[$variation->id] = $imageId;
            }
        }

        return $ids;
    }
    /**
     * @param  array<int, string>  $variationImageIds
     * @return array<string, mixed>
     */
    private function tierVariationPayload(int $itemId, Product $product, array $variationImageIds = []): array
    {
        $variations = $product->variations->values();

        return [
            'item_id' => $itemId,
            'tier_variation' => [[
                'name' => 'Variasi',
                'option_list' => $variations->map(function (ProductVariation $variation) use ($variationImageIds) {
                    $option = ['option' => Str::limit((string) ($variation->name ?: 'Variasi '.$variation->id), 20, '')];
                    if (isset($variationImageIds[$variation->id])) {
                        $option['image'] = ['image_id' => $variationImageIds[$variation->id]];
                    }

                    return $option;
                })->all(),
            ]],
            'model' => $variations->map(fn (ProductVariation $variation, int $index) => [
                'tier_index' => [$index],
                'seller_stock' => [['location_id' => '', 'stock' => max(0, (int) $variation->stock_available)]],
                'original_price' => max(1, (int) round((float) $variation->price)),
                'model_sku' => Str::limit((string) ($variation->sku ?: 'SKU-'.$product->id.'-'.($index + 1)), 60, ''),
                'pre_order' => $this->preOrderPayload($variation),
            ])->all(),
        ];
    }
    /**
     * @param  list<string>  $imageIds
     * @return array<string, mixed>
     */
    /**
     * Shopee menolak harga variasi bila rasio termahal/termurah melebihi 5x
     * (product.error_price_ratio). Validasi sebelum memanggil API agar tidak
     * ada perubahan sebagian dan pesan errornya jelas.
     *
     * @param  iterable<ProductVariation>  $variations
     */
    private function assertVariationPriceRatio(iterable $variations): void
    {
        $priced = collect($variations)
            ->map(fn (ProductVariation $variation) => [
                'name' => (string) ($variation->name ?: 'Variasi '.$variation->id),
                'price' => max(1, (int) round((float) $variation->price)),
            ])
            ->filter(fn (array $variation) => $variation['price'] > 0)
            ->values();

        if ($priced->count() < 2) {
            return;
        }

        $cheapest = $priced->sortBy('price')->first();
        $priciest = $priced->sortByDesc('price')->first();
        $ratio = $priciest['price'] / $cheapest['price'];

        if (round($ratio, 6) <= self::MAX_VARIATION_PRICE_RATIO) {
            return;
        }

        $ratioLabel = rtrim(rtrim(number_format($ratio, 2, '.', ''), '0'), '.');

        throw new MarketplaceApiException(
            'shopee',
            'price_ratio',
            sprintf(
                'Rasio harga variasi melebihi batas Shopee (maksimal %dx antara variasi termahal dan termurah, termasuk harga promo). Termurah Rp%s (%s), termahal Rp%s (%s) = %sx. Samakan rentang harga variasi atau pecah produk menjadi beberapa listing, lalu coba lagi.',
                self::MAX_VARIATION_PRICE_RATIO,
                number_format($cheapest['price'], 0, ',', '.'),
                $cheapest['name'],
                number_format($priciest['price'], 0, ',', '.'),
                $priciest['name'],
                $ratioLabel,
            ),
            'product.error_price_ratio',
        );
    }

    private function buildPayload(Product $product, array $imageIds, array $variationImageIds = []): array
    {
        $variations = $product->variations->values();
        $price = max(1, (int) round((float) $product->price));
        $stock = max(0, (int) $product->stock_available);

        $payload = [
            'category_id' => $this->categoryId($product),
            'item_name' => Str::limit(trim((string) $product->name), 120, ''),
            'description' => trim((string) ($product->description ?: $product->name)),
            'original_price' => $price,
            'weight' => $this->productWeight($product),
            'dimension' => $this->productDimension($product),
            'logistic_info' => array_map(
                fn (int $id) => ['logistic_id' => $id, 'enabled' => true],
                self::DEFAULT_LOGISTICS,
            ),
            'image' => ['image_id_list' => $imageIds],
            'item_status' => $product->status === Product::STATUS_ACTIVE ? 'NORMAL' : 'UNLIST',
            'condition' => 'NEW',
            'brand' => ['brand_id' => 0, 'original_brand_name' => 'No Brand'],
            'seller_stock' => [['location_id' => '', 'stock' => $stock]],
        ];

        if (($gtin = trim((string) ($product->gtin_code ?? ''))) !== '') {
            $payload['gtin_code'] = $gtin;
        }

        if ($variations->count() <= 1) {
            $payload['pre_order'] = $this->preOrderPayload($variations->first() ?? new ProductVariation());
        }

        if ($variations->count() > 1) {
            $payload['tier_variation'] = [[
                'name' => 'Variasi',
                'option_list' => $variations->map(function (ProductVariation $variation) use ($variationImageIds) {
                    $option = [
                        'option' => Str::limit((string) ($variation->name ?: 'Variasi '.$variation->id), 20, ''),
                    ];

                    if (isset($variationImageIds[$variation->id])) {
                        $option['image'] = ['image_id' => $variationImageIds[$variation->id]];
                    }

                    return $option;
                })->all(),
            ]];

            $payload['model'] = $variations->values()->map(fn (ProductVariation $variation, int $index) => [
                'tier_index' => [$index],
                'seller_stock' => [['location_id' => '', 'stock' => max(0, (int) $variation->stock_available)]],
                'original_price' => max(1, (int) round((float) $variation->price)),
                'model_sku' => Str::limit((string) ($variation->sku ?: 'SKU-'.$product->id.'-'.($index + 1)), 60, ''),
                'pre_order' => $this->preOrderPayload($variation),
            ])->all();

            $payload['seller_stock'] = [['location_id' => '', 'stock' => $variations->sum('stock_available')]];
            $payload['original_price'] = max(1, (int) round((float) $variations->min('price')));
        }

        return $payload;
    }

    private function productWeight(Product $product): float
    {
        $weight = $product->weight;

        return $weight !== null && (float) $weight > 0 ? (float) $weight : self::DEFAULT_WEIGHT;
    }

    /**
     * @return array{package_length: int, package_width: int, package_height: int}
     */
    private function productDimension(Product $product): array
    {
        return [
            'package_length' => (int) ($product->package_length ?: 10),
            'package_width' => (int) ($product->package_width ?: 10),
            'package_height' => (int) ($product->package_height ?: 10),
        ];
    }

    private function categoryId(Product $product): int
    {
        $category = trim((string) ($product->category_id ?? ''));

        if (ctype_digit($category) && (int) $category > 0) {
            return (int) $category;
        }

        return self::DEFAULT_CATEGORY_ID;
    }
}
