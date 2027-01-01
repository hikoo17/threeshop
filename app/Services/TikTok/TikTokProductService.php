<?php

namespace App\Services\TikTok;

use App\Models\CatalogSyncLog;
use App\Models\MasterProduct;
use App\Models\Product;
use App\Models\ProductVariation;
use App\Models\Shop;
use App\Services\Marketplace\MarketplaceApiException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Sinkronisasi katalog produk toko TikTok Shop nyata ke snapshot lokal
 * (tabel products & product_variations).
 *
 * Endpoint: POST /product/202309/products/search (butuh scope seller.product.basic).
 * Stok PO lokal tidak ditimpa; stok asli mengikuti jumlah inventori SKU.
 */
class TikTokProductService
{
    public const PATH_SEARCH_PRODUCTS = '/product/202309/products/search';

    public function __construct(private readonly TikTokApiClient $client) {}

    /**
     * @return array{saved: int, pages: int}
     */
    public function syncProducts(Shop $shop): array
    {
        $remote = $this->fetchRemote($shop);

        foreach ($remote['products'] as $productData) {
            $this->persistProduct($shop, $productData);
        }

        $shop->forceFill([
            'products_synced_at' => now(),
            'last_synced_at' => now(),
            'last_sync_status' => 'success',
            'last_sync_error' => null,
        ])->save();

        return ['saved' => count($remote['products']), 'pages' => $remote['pages']];
    }

    /**
     * Ambil produk TikTok Shop tanpa menyimpan ke database (untuk pratinjau impor).
     *
     * @return array{products: list<array<string, mixed>>, pages: int}
     */
    public function fetchRemote(Shop $shop): array
    {
        $shop->loadMissing('marketplace');

        if ($shop->marketplace?->code !== 'tiktok' || $shop->is_mock || $shop->status === Shop::STATUS_DISCONNECTED) {
            throw new MarketplaceApiException('tiktok', 'product_sync', $shop->commerceUnsupportedReason() ?? 'Toko ini tidak mendukung sinkronisasi produk TikTok Shop.', 'sync_unsupported');
        }

        $products = [];
        $pages = 0;
        $pageToken = null;

        do {
            $query = ['page_size' => 100];

            if (is_string($pageToken) && $pageToken !== '') {
                $query['page_token'] = $pageToken;
            }

            $data = $this->client->post($shop, self::PATH_SEARCH_PRODUCTS, $query, []);
            $pages++;

            foreach ((array) ($data['products'] ?? []) as $productData) {
                if (is_array($productData) && ! empty($productData['id'])) {
                    $products[] = $productData;
                }
            }

            $pageToken = is_string($data['next_page_token'] ?? null) ? trim($data['next_page_token']) : null;
        } while ($pageToken !== null && $pageToken !== '' && $pages < 20);

        return ['products' => $products, 'pages' => $pages];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function persistRaw(Shop $shop, array $data, ?int $masterId = null): Product
    {
        return $this->persistProduct($shop, $data, $masterId);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function persistProduct(Shop $shop, array $data, ?int $masterId = null): Product
    {
        $skus = array_values(array_filter(
            (array) ($data['skus'] ?? []),
            fn ($sku) => is_array($sku) && ! empty($sku['id']),
        ));

        $currency = null;
        $minPrice = null;
        $totalStock = 0;

        foreach ($skus as $sku) {
            $price = $this->skuPrice($sku);
            $minPrice = $minPrice === null ? $price : min($minPrice, $price);
            $skuCurrency = $sku['price']['currency'] ?? null;

            if ($currency === null && is_string($skuCurrency) && trim($skuCurrency) !== '') {
                $currency = trim($skuCurrency);
            }

            $totalStock += $this->skuStock($sku);
        }

        $rawStatus = strtoupper(trim((string) ($data['status'] ?? 'DRAFT')));
        $isActive = in_array($rawStatus, ['ACTIVATE', 'ACTIVE'], true);
        $title = trim((string) ($data['title'] ?? ''));
        $title = $title !== '' ? $title : 'TikTok Product '.$data['id'];
        $firstSku = isset($skus[0]['seller_sku']) && is_scalar($skus[0]['seller_sku']) ? trim((string) $skus[0]['seller_sku']) : null;
        $createdAt = $this->timestamp($data['create_time'] ?? null);
        $updatedAt = $this->timestamp($data['update_time'] ?? null);
        $externalId = trim((string) $data['id']);

        $product = DB::transaction(function () use ($shop, $data, $skus, $currency, $minPrice, $totalStock, $rawStatus, $isActive, $title, $firstSku, $createdAt, $updatedAt, $externalId, $masterId): Product {
            $product = Product::query()->firstOrNew([
                'shop_id' => $shop->id,
                'external_item_id' => $externalId,
            ]);

            $product->fill([
                'user_id' => $shop->user_id,
                'marketplace_id' => $shop->marketplace_id,
                'description' => is_string($data['description'] ?? null) ? $data['description'] : $product->description,
                'category_id' => $this->stringOrNull($data['category_id'] ?? null) ?? $product->category_id,
                'sku' => $firstSku !== null && $firstSku !== '' ? mb_substr($firstSku, 0, 191) : $product->sku,
                'currency' => $currency ?? $product->currency,
                'price' => $minPrice ?? 0,
                'original_price' => $minPrice ?? 0,
                'stock_available' => $totalStock,
                'stock_reserved' => 0,
                'has_model' => count($skus) > 1,
                'status' => $isActive ? Product::STATUS_ACTIVE : Product::STATUS_INACTIVE,
                'raw_status' => mb_substr($rawStatus, 0, 32),
                'sync_status' => Product::SYNC_SYNCED,
                'sync_error' => null,
                'last_sync_direction' => CatalogSyncLog::DIRECTION_IMPORT,
                'last_sync_fields' => ['name', 'description', 'price', 'sku', 'variations', 'status'],
                'variations_count' => count($skus),
                'metadata' => array_merge($product->metadata ?? [], [
                    'source' => 'tiktok',
                    'raw_status' => $rawStatus,
                ]),
                'item_created_at' => $createdAt,
                'item_updated_at' => $updatedAt,
                'synced_at' => now(),
            ]);
            $product->name = mb_substr($title, 0, 255);

            if (! $product->master_product_id && $masterId !== null) {
                $product->master_product_id = $masterId;
            }

            if (! $product->exists) {
                $product->pending_fields = null;
            }

            $product->save();

            $existing = ProductVariation::query()
                ->where('product_id', $product->id)
                ->get()
                ->keyBy('external_model_id');

            $keep = [];

            if ($skus === []) {
                $keep[] = '0';
                $variation = $existing->get('0') ?? new ProductVariation([
                    'product_id' => $product->id,
                    'external_model_id' => '0',
                ]);
                $variation->fill([
                    'shop_id' => $shop->id,
                    'name' => $product->name,
                    'sku' => $product->sku,
                    'price' => $product->price,
                    'original_price' => $product->price,
                    'stock_available' => $totalStock,
                    'stock_po' => $existing->get('0')?->stock_po ?? 0,
                    'stock_reserved' => 0,
                    'status' => $isActive ? Product::STATUS_ACTIVE : Product::STATUS_INACTIVE,
                ]);
                $variation->save();
            }

            foreach ($skus as $sku) {
                $modelId = trim((string) $sku['id']);
                $keep[] = $modelId;
                $old = $existing->get($modelId);
                $skuPrice = $this->skuPrice($sku);

                $variation = $old ?? new ProductVariation([
                    'product_id' => $product->id,
                    'external_model_id' => $modelId,
                ]);

                $variation->fill([
                    'shop_id' => $shop->id,
                    'name' => $this->skuName($sku) ?? $product->name,
                    'sku' => $this->stringOrNull($sku['seller_sku'] ?? null),
                    'price' => $skuPrice,
                    'original_price' => $skuPrice,
                    'stock_available' => $this->skuStock($sku),
                    'stock_po' => $old?->stock_po ?? 0,
                    'stock_reserved' => 0,
                    'status' => $isActive ? Product::STATUS_ACTIVE : Product::STATUS_INACTIVE,
                    'options' => $this->skuOptions($sku),
                    'metadata' => array_merge($old?->metadata ?? [], [
                        'sku_id' => $modelId,
                        'source' => 'tiktok',
                    ]),
                ]);
                $variation->save();
            }

            ProductVariation::query()
                ->where('product_id', $product->id)
                ->whereNotIn('external_model_id', $keep)
                ->delete();

            return $product->refresh();
        });

        if ($masterId === null) {
            MasterProduct::syncFromListing($product);
        } elseif (! $product->master_product_id) {
            MasterProduct::ensureForProduct($product);
        }

        return $product->refresh();
    }

    /**
     * @param  array<string, mixed>  $sku
     */
    private function skuPrice(array $sku): float
    {
        $price = $sku['price'] ?? [];

        if (! is_array($price)) {
            return 0.0;
        }

        foreach (['sale_price', 'tax_exclusive_price', 'price'] as $key) {
            $value = $price[$key] ?? null;

            if (is_numeric($value)) {
                return (float) $value;
            }
        }

        return 0.0;
    }

    /**
     * @param  array<string, mixed>  $sku
     */
    private function skuStock(array $sku): int
    {
        $total = 0;

        foreach ((array) ($sku['inventory'] ?? []) as $warehouse) {
            if (is_array($warehouse) && is_numeric($warehouse['quantity'] ?? null)) {
                $total += max(0, (int) $warehouse['quantity']);
            }
        }

        return $total;
    }

    /**
     * @param  array<string, mixed>  $sku
     */
    private function skuName(array $sku): ?string
    {
        $attributes = (array) ($sku['sales_attributes'] ?? []);
        $parts = [];

        foreach ($attributes as $attribute) {
            if (! is_array($attribute)) {
                continue;
            }

            $value = trim((string) ($attribute['value_name'] ?? $attribute['name'] ?? ''));

            if ($value !== '') {
                $parts[] = $value;
            }
        }

        if ($parts !== []) {
            return mb_substr(implode(' / ', $parts), 0, 255);
        }

        $name = $this->stringOrNull($sku['name'] ?? null);

        return $name !== null ? mb_substr($name, 0, 255) : null;
    }

    /**
     * @param  array<string, mixed>  $sku
     * @return array<string, mixed>|null
     */
    private function skuOptions(array $sku): ?array
    {
        $options = [];

        foreach ((array) ($sku['sales_attributes'] ?? []) as $attribute) {
            if (is_array($attribute)) {
                $name = trim((string) ($attribute['name'] ?? ''));
                $value = trim((string) ($attribute['value_name'] ?? $attribute['name'] ?? ''));

                if ($name !== '' && $value !== '') {
                    $options[$name] = $value;
                }
            }
        }

        return $options !== [] ? $options : null;
    }

    private function timestamp(mixed $value): ?Carbon
    {
        if (is_numeric($value) && (int) $value > 0) {
            return Carbon::createFromTimestamp((int) $value);
        }

        return null;
    }

    private function stringOrNull(mixed $value): ?string
    {
        if ($value === null || $value === '' || is_array($value) || is_object($value)) {
            return null;
        }

        return (string) $value;
    }
}
