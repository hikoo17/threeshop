<?php

namespace App\Services\TikTok;

use App\Models\Product;
use App\Models\ProductVariation;
use App\Models\Shop;
use App\Services\Marketplace\MarketplaceApiException;
use App\Support\Demo\ProductPoster;
use Illuminate\Support\Str;
use Throwable;

/**
 * Mempublikasikan produk lokal ThreeShop ke katalog TikTok Shop lewat
 * Product API 202309 (images/upload + products).
 */
class TikTokProductPublisher
{
    public const PATH_UPLOAD_IMAGE = '/product/202309/images/upload';

    public const PATH_CREATE_PRODUCT = '/product/202309/products';

    public const PATH_WAREHOUSES = '/logistics/202309/warehouses';

    public const DEFAULT_CATEGORY_ID = '600032';

    public const DEFAULT_WEIGHT = 0.3;

    public function __construct(private readonly TikTokApiClient $client) {}

    /**
     * @return array{product_id: string, skus: list<array<string, mixed>>}
     */
    public function publish(Product $product, Shop $shop): array
    {
        $product->loadMissing(['variations', 'shop.marketplace']);
        $shop->loadMissing('marketplace');

        if ($shop->marketplace?->code !== 'tiktok' || $shop->is_mock || $shop->status === Shop::STATUS_DISCONNECTED) {
            throw new MarketplaceApiException('tiktok', 'create_product', 'Toko TikTok Shop untuk produk ini tidak dapat menerima publikasi.', 'shop_unavailable');
        }

        $imageUris = $this->uploadProductImages($product, $shop);
        $warehouseId = $this->warehouseId($shop);
        $payload = $this->buildPayload($product, $shop, $imageUris, $warehouseId);

        $response = $this->client->post($shop, self::PATH_CREATE_PRODUCT, [], $payload);
        $productId = trim((string) ($response['product_id'] ?? ''));

        if ($productId === '') {
            throw new MarketplaceApiException('tiktok', 'create_product', 'Respons TikTok Shop tidak menyertakan product_id.', 'missing_product_id');
        }

        return [
            'product_id' => $productId,
            'skus' => is_array($response['skus'] ?? null) ? $response['skus'] : [],
        ];
    }

    /**
     * @return list<string>
     */
    private function uploadProductImages(Product $product, Shop $shop): array
    {
        $paths = $this->localImagePaths($product);
        $uris = [];

        foreach (array_slice($paths, 0, 5) as $path) {
            try {
                $uris[] = $this->uploadImage($shop, $path);
            } catch (Throwable) {
                continue;
            }
        }

        if ($uris === []) {
            $fallback = $this->generatePoster($product);
            $uris[] = $this->uploadImage($shop, $fallback);
        }

        return $uris;
    }

    /**
     * @return list<string>
     */
    private function localImagePaths(Product $product): array
    {
        $paths = [];

        foreach ($product->imageList() as $url) {
            if (! is_string($url) || ! str_starts_with($url, '/')) {
                continue;
            }

            $candidates = [
                public_path(ltrim($url, '/')),
                storage_path('app/public/'.ltrim(preg_replace('/^\/storage\//', '', $url) ?? $url, '/')),
            ];

            foreach ($candidates as $candidate) {
                if (! is_file($candidate)) {
                    continue;
                }

                $size = @getimagesize($candidate);

                if ($size !== false && $size[0] >= 300 && $size[1] >= 300 && $size[0] <= 4000 && $size[1] <= 4000) {
                    $paths[] = $candidate;
                }

                break;
            }
        }

        return array_values(array_unique($paths));
    }

    private function generatePoster(Product $product): string
    {
        $slug = 'tiktok-publish-'.$product->id;
        $name = trim((string) $product->name);
        $shape = match (true) {
            str_contains(strtolower($name), 'kaos'), str_contains(strtolower($name), 'baju'), str_contains(strtolower($name), 'shirt') => 'shirt',
            str_contains(strtolower($name), 'hoodie'), str_contains(strtolower($name), 'jaket') => 'hoodie',
            str_contains(strtolower($name), 'topi'), str_contains(strtolower($name), 'cap') => 'cap',
            str_contains(strtolower($name), 'tas'), str_contains(strtolower($name), 'bag') => 'bag',
            str_contains(strtolower($name), 'sepatu'), str_contains(strtolower($name), 'sneaker'), str_contains(strtolower($name), 'shoe') => 'shoe',
            str_contains(strtolower($name), 'pouch') => 'pouch',
            str_contains(strtolower($name), 'gelas'), str_contains(strtolower($name), 'cup'), str_contains(strtolower($name), 'keramik') => 'cup',
            default => 'tumbler',
        };

        return ProductPoster::make($slug, $name, 'Produk resmi Tutax', ['#064e3b', '#16a34a', '#bef264'], $shape);
    }

    private function uploadImage(Shop $shop, string $path): string
    {
        $data = $this->client->postMultipart(
            $shop,
            self::PATH_UPLOAD_IMAGE,
            ['use_case' => 'MAIN_IMAGE'],
            ['data' => $path],
            false,
        );

        $uri = trim((string) ($data['uri'] ?? ''));

        if ($uri === '') {
            throw new MarketplaceApiException('tiktok', 'upload_image', 'Respons unggah gambar TikTok Shop tidak menyertakan uri.', 'missing_image_uri');
        }

        return $uri;
    }

    private function warehouseId(Shop $shop): string
    {
        $data = $this->client->get($shop, self::PATH_WAREHOUSES);
        $warehouses = array_values(array_filter(
            (array) ($data['warehouses'] ?? []),
            fn ($warehouse) => is_array($warehouse)
                && ($warehouse['type'] ?? null) === 'SALES_WAREHOUSE'
                && ($warehouse['effect_status'] ?? 'ENABLED') === 'ENABLED'
                && trim((string) ($warehouse['id'] ?? '')) !== '',
        ));

        usort($warehouses, fn (array $a, array $b) => (int) ($b['is_default'] ?? false) <=> (int) ($a['is_default'] ?? false));

        $id = trim((string) ($warehouses[0]['id'] ?? ''));

        if ($id === '') {
            throw new MarketplaceApiException('tiktok', 'warehouse_list', 'Gudang penjualan TikTok Shop tidak ditemukan untuk toko ini.', 'warehouse_missing');
        }

        return $id;
    }

    /**
     * @param  list<string>  $imageUris
     * @return array<string, mixed>
     */
    private function buildPayload(Product $product, Shop $shop, array $imageUris, string $warehouseId): array
    {
        $variations = $product->variations->values();

        if ($variations->isEmpty()) {
            $variations = collect([new ProductVariation([
                'name' => 'Default',
                'sku' => $product->sku,
                'price' => $product->price,
                'stock_available' => $product->stock_available,
            ])]);
        }

        $multiple = $variations->count() > 1;
        $skus = [];

        foreach ($variations as $index => $variation) {
            $sku = [
                'seller_sku' => $this->sellerSku($product, $variation, $index),
                'price' => [
                    'currency' => $product->currency ?: 'IDR',
                    'amount' => $this->price($product, $variation),
                ],
                'inventory' => [[
                    'warehouse_id' => $warehouseId,
                    'quantity' => max(1, min(99999, (int) $variation->stock_available)),
                ]],
            ];

            if ($multiple) {
                $sku['sales_attributes'] = [[
                    'name' => 'Variasi',
                    'value_name' => Str::limit(trim((string) ($variation->name ?: 'Varian '.($index + 1))), 50, ''),
                ]];
            }

            $skus[] = $sku;
        }

        [$length, $width, $height] = $this->dimensions($product);
        $weight = $product->weight !== null && (float) $product->weight > 0
            ? (float) $product->weight
            : (float) (((array) ($product->metadata ?? []))['weight'] ?? self::DEFAULT_WEIGHT);

        $payload = [
            'save_mode' => $product->status === Product::STATUS_ACTIVE ? 'LISTING' : 'AS_DRAFT',
            'title' => $this->title($product),
            'description' => $this->description($product),
            'category_id' => $this->categoryId($product),
            'category_version' => 'v2',
            'main_images' => array_map(fn (string $uri) => ['uri' => $uri], $imageUris),
            'package_weight' => ['value' => number_format(max(0.01, $weight), 2, '.', ''), 'unit' => 'KILOGRAM'],
            'package_dimensions' => [
                'length' => (string) $length,
                'width' => (string) $width,
                'height' => (string) $height,
                'unit' => 'CENTIMETER',
            ],
            'skus' => $skus,
            'external_product_id' => Str::limit(($product->masterProduct?->internal_code ?: 'TUTAX-'.$product->id), 990, ''),
        ];

        $attributes = ((array) ($product->metadata ?? []))['tiktok_product_attributes'] ?? null;

        if (is_array($attributes) && $attributes !== []) {
            $payload['product_attributes'] = $attributes;
        }

        return $payload;
    }

    private function title(Product $product): string
    {
        $title = trim((string) $product->name);

        if (mb_strlen($title) < 25) {
            $title = trim($title.' - Produk Resmi Tutax');
        }

        return mb_substr($title, 0, 255);
    }

    private function description(Product $product): string
    {
        $description = trim((string) ($product->description ?? ''));

        if ($description === '') {
            $description = trim((string) $product->name);
        }

        if (! str_contains($description, '<')) {
            $description = '<p>'.e($description).'</p>';
        }

        return mb_substr($description, 0, 10000);
    }

    private function categoryId(Product $product): string
    {
        $metadata = is_array($product->metadata) ? $product->metadata : [];
        $override = trim((string) ($metadata['tiktok_category_id'] ?? ''));

        if (ctype_digit($override)) {
            return $override;
        }

        $configured = trim((string) config('services.tiktok.default_category_id', self::DEFAULT_CATEGORY_ID));

        return ctype_digit($configured) ? $configured : self::DEFAULT_CATEGORY_ID;
    }

    private function sellerSku(Product $product, ProductVariation $variation, int $index): string
    {
        $raw = trim((string) ($variation->sku ?: $product->sku ?: ''));
        $sku = strtoupper(preg_replace('/[^A-Za-z0-9_-]/', '-', $raw) ?? '');

        if (strlen($sku) < 6) {
            $sku = 'TUTAX-'.(int) $product->id.'-'.($index + 1);
        }

        return substr($sku, 0, 50);
    }

    private function price(Product $product, ProductVariation $variation): string
    {
        $price = (float) $variation->price > 0 ? (float) $variation->price : (float) $product->price;

        return (string) max(1, (int) round($price));
    }

    /**
     * @return array{0:int,1:int,2:int}
     */
    private function dimensions(Product $product): array
    {
        $length = (int) ($product->package_length ?: 0);
        $width = (int) ($product->package_width ?: 0);
        $height = (int) ($product->package_height ?: 0);

        if ($length <= 0 || $width <= 0 || $height <= 0) {
            $meta = (array) (((array) ($product->metadata ?? []))['dimension'] ?? []);
            $length = $length > 0 ? $length : (int) ($meta['package_length'] ?? $meta[0] ?? 10);
            $width = $width > 0 ? $width : (int) ($meta['package_width'] ?? $meta[1] ?? 10);
            $height = $height > 0 ? $height : (int) ($meta['package_height'] ?? $meta[2] ?? 10);
        }

        return [max(1, $length), max(1, $width), max(1, $height)];
    }
}
