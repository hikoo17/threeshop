<?php

namespace App\Services\Product;

use App\Models\CatalogSyncLog;
use App\Models\MasterProduct;
use App\Models\Product;
use App\Models\Shop;
use App\Services\Shopee\ShopeeProductService;
use App\Services\TikTok\TikTokProductService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Impor katalog marketplace ke ThreeShop dengan pratinjau dan konfirmasi.
 *
 * Alur: pilih toko -> ambil produk dari API (tanpa menulis DB) -> pratinjau
 * (produk yang sudah ada / SKU yang cocok dengan master) -> pengguna memilih
 * produk dan memetakannya ke master baru atau master yang sudah ada -> simpan.
 * Produk yang sudah pernah diimpor tidak pernah dibuat dua kali.
 */
class CatalogImportService
{
    private const CACHE_PREFIX = 'catalog-import:';

    private const CACHE_MINUTES = 30;

    public function __construct(
        private readonly ShopeeProductService $shopee,
        private readonly TikTokProductService $tiktok,
        private readonly CatalogSyncService $sync,
    ) {}

    /**
     * @return array{token: string, entries: list<array<string, mixed>>, note: string}
     */
    public function preview(int $userId, Shop $shop): array
    {
        $shop->loadMissing('marketplace');
        $this->assertShop($userId, $shop);

        $code = (string) ($shop->marketplace?->code ?? '');
        $capabilities = $this->sync->capabilities($code);

        if (! ($capabilities['import']['supported'] ?? false)) {
            throw ValidationException::withMessages([
                'shop_id' => $capabilities['import']['note'] ?: 'Impor produk belum didukung untuk marketplace ini.',
            ]);
        }

        $entries = [];

        if ($code === 'shopee') {
            $remote = $this->shopee->fetchRemote($shop);

            foreach ($remote['entries'] as $entry) {
                if ($entry['product']['metadata']['detail_unavailable'] ?? false) {
                    continue;
                }

                $entries[] = $this->descriptorFromShopee($entry);
            }
        } elseif ($code === 'tiktok') {
            $remote = $this->tiktok->fetchRemote($shop);

            foreach ($remote['products'] as $raw) {
                $entries[] = $this->descriptorFromTikTok($raw);
            }
        }

        $descriptors = $this->enrich($userId, $shop, $entries);
        $token = (string) Str::uuid();

        $cacheEntries = [];

        foreach ($entries as $entry) {
            $cacheEntries[$entry['external_item_id']] = $entry['raw'];
        }

        Cache::put($this->cacheKey($userId, $shop->id, $token), $cacheEntries, now()->addMinutes(self::CACHE_MINUTES));

        return [
            'token' => $token,
            'entries' => $descriptors,
            'note' => $capabilities['import']['note'],
        ];
    }

    /**
     * @param  list<string>  $selectedIds
     * @param  array<string, string>  $decisions  external_item_id => "new" | "map:{master_id}" | "skip"
     * @return array{imported: int, mapped: int, skipped: int, failed: int, errors: list<string>}
     */
    public function confirm(int $userId, Shop $shop, string $token, array $selectedIds, array $decisions): array
    {
        $shop->loadMissing('marketplace');
        $this->assertShop($userId, $shop);

        $cached = Cache::get($this->cacheKey($userId, $shop->id, $token));

        if (! is_array($cached)) {
            throw ValidationException::withMessages([
                'import' => 'Sesi pratinjau impor sudah kedaluwarsa. Ambil ulang produk dari marketplace.',
            ]);
        }

        $selectedIds = array_values(array_unique(array_filter(array_map('strval', $selectedIds))));

        if ($selectedIds === []) {
            throw ValidationException::withMessages([
                'selected' => 'Pilih minimal satu produk untuk diimpor.',
            ]);
        }

        $masters = MasterProduct::query()->ownedBy($userId)->get()->keyBy('id');
        $code = (string) ($shop->marketplace?->code ?? '');
        $result = ['imported' => 0, 'mapped' => 0, 'skipped' => 0, 'failed' => 0, 'errors' => []];

        foreach ($selectedIds as $externalId) {
            $raw = $cached[$externalId] ?? null;

            if (! is_array($raw)) {
                continue;
            }

            $decision = (string) ($decisions[$externalId] ?? 'new');

            if ($decision === 'skip') {
                $result['skipped']++;

                continue;
            }

            $masterId = null;

            if (str_starts_with($decision, 'map:')) {
                $masterId = (int) substr($decision, 4);
            }

            $master = $masterId ? $masters->get($masterId) : null;

            if ($masterId && ! $master) {
                $result['failed']++;
                $result['errors'][] = 'Master produk yang dipilih untuk listing #'.$externalId.' tidak ditemukan.';

                continue;
            }

            $existing = Product::query()
                ->where('shop_id', $shop->id)
                ->where('external_item_id', $externalId)
                ->first();

            if ($existing) {
                if ($master && (int) $existing->master_product_id !== (int) $master->id) {
                    $existing->forceFill(['master_product_id' => $master->id])->saveQuietly();
                    $this->logImport($shop, $existing, $master, 'map', 'Listing #'.$externalId.' dihubungkan ke master '.$master->internal_code.'.');
                    $result['mapped']++;
                } else {
                    $result['skipped']++;
                }

                continue;
            }

            try {
                $product = $code === 'tiktok'
                    ? $this->tiktok->persistRaw($shop, $raw, $master?->id)
                    : $this->shopee->persistEntry($shop, $raw, false, $master?->id);

                $this->logImport(
                    $shop,
                    $product,
                    $master,
                    $master ? 'map' : 'import',
                    $master
                        ? 'Produk marketplace "'.$product->name.'" diimpor dan dipetakan ke master '.$master->internal_code.'.'
                        : 'Produk marketplace "'.$product->name.'" diimpor sebagai master baru.',
                    $raw,
                );

                $master ? $result['mapped']++ : $result['imported']++;
            } catch (Throwable $e) {
                $result['failed']++;
                $result['errors'][] = 'Gagal mengimpor listing #'.$externalId.': '.$e->getMessage();

                CatalogSyncLog::query()->create([
                    'user_id' => $userId,
                    'master_product_id' => $master?->id,
                    'shop_id' => $shop->id,
                    'marketplace_id' => $shop->marketplace_id,
                    'direction' => CatalogSyncLog::DIRECTION_IMPORT,
                    'action' => 'import',
                    'status' => CatalogSyncLog::STATUS_FAILED,
                    'fields' => ['name', 'description', 'price', 'sku', 'variations', 'images', 'status'],
                    'message' => 'Gagal mengimpor listing #'.$externalId.' dari '.($shop->marketplace?->label() ?? 'marketplace').'.',
                    'error' => mb_substr($e->getMessage(), 0, 1000),
                    'response' => ['external_item_id' => $externalId],
                    'started_at' => now(),
                    'finished_at' => now(),
                ]);
            }
        }

        return $result;
    }

    /**
     * Master product yang bisa dipilih untuk mapping.
     *
     * @return Collection<int, MasterProduct>
     */
    public function masterOptions(int $userId): Collection
    {
        return MasterProduct::query()
            ->ownedBy($userId)
            ->orderBy('name')
            ->get(['id', 'internal_code', 'name', 'sku']);
    }

    private function assertShop(int $userId, Shop $shop): void
    {
        $shop->loadMissing('marketplace');

        if ((int) $shop->user_id !== $userId) {
            abort(404);
        }

        if ($shop->is_mock || $shop->status === Shop::STATUS_DISCONNECTED) {
            throw ValidationException::withMessages([
                'shop_id' => 'Toko ini tidak dapat dipakai untuk impor katalog.',
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $entry
     * @return array<string, mixed>
     */
    private function descriptorFromShopee(array $entry): array
    {
        $product = $entry['product'];
        $variations = is_array($entry['variations'] ?? null) ? $entry['variations'] : [];
        $names = array_values(array_filter(array_map(
            fn (array $variation) => (string) ($variation['name'] ?? ''),
            array_filter($variations, fn ($variation) => is_array($variation) && (string) ($variation['external_model_id'] ?? '0') !== '0'),
        )));

        return [
            'external_item_id' => (string) $product['external_item_id'],
            'name' => (string) ($product['name'] ?? 'Produk'),
            'description' => $product['description'] ?? null,
            'sku' => $product['sku'] ?? null,
            'price' => (float) ($product['price'] ?? 0),
            'original_price' => (float) ($product['original_price'] ?? 0),
            'status' => (string) ($product['status'] ?? Product::STATUS_INACTIVE),
            'image_url' => $product['image_url'] ?? null,
            'variations_count' => count($names),
            'variation_names' => array_slice($names, 0, 4),
            'raw' => $entry,
        ];
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array<string, mixed>
     */
    private function descriptorFromTikTok(array $raw): array
    {
        $skus = array_values(array_filter((array) ($raw['skus'] ?? []), fn ($sku) => is_array($sku) && ! empty($sku['id'])));
        $minPrice = null;
        $names = [];

        foreach ($skus as $sku) {
            $price = $sku['price']['sale_price'] ?? $sku['price']['tax_exclusive_price'] ?? $sku['price']['price'] ?? null;

            if (is_numeric($price)) {
                $minPrice = $minPrice === null ? (float) $price : min($minPrice, (float) $price);
            }

            $attributes = [];

            foreach ((array) ($sku['sales_attributes'] ?? []) as $attribute) {
                if (is_array($attribute)) {
                    $value = trim((string) ($attribute['value_name'] ?? $attribute['name'] ?? ''));

                    if ($value !== '') {
                        $attributes[] = $value;
                    }
                }
            }

            if ($attributes !== []) {
                $names[] = implode(' / ', $attributes);
            }
        }

        $status = strtoupper(trim((string) ($raw['status'] ?? 'DRAFT')));
        $firstSku = isset($skus[0]['seller_sku']) && is_scalar($skus[0]['seller_sku']) ? trim((string) $skus[0]['seller_sku']) : null;

        return [
            'external_item_id' => trim((string) $raw['id']),
            'name' => trim((string) ($raw['title'] ?? 'TikTok Product '.$raw['id'])),
            'description' => is_string($raw['description'] ?? null) ? $raw['description'] : null,
            'sku' => $firstSku !== '' ? $firstSku : null,
            'price' => $minPrice ?? 0.0,
            'original_price' => $minPrice ?? 0.0,
            'status' => in_array($status, ['ACTIVATE', 'ACTIVE'], true) ? Product::STATUS_ACTIVE : Product::STATUS_INACTIVE,
            'image_url' => null,
            'variations_count' => count($skus),
            'variation_names' => array_slice($names, 0, 4),
            'raw' => $raw,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $entries
     * @return list<array<string, mixed>>
     */
    private function enrich(int $userId, Shop $shop, array $entries): array
    {
        $ids = array_map(fn (array $entry) => (string) $entry['external_item_id'], $entries);

        $existing = Product::query()
            ->where('shop_id', $shop->id)
            ->whereIn('external_item_id', $ids)
            ->with('masterProduct:id,internal_code,name')
            ->get()
            ->keyBy('external_item_id');

        $masters = MasterProduct::query()
            ->ownedBy($userId)
            ->get(['id', 'internal_code', 'name', 'sku']);

        foreach ($entries as &$entry) {
            $product = $existing->get($entry['external_item_id']);
            $sku = trim((string) ($entry['sku'] ?? ''));

            $suggestion = $sku !== ''
                ? $masters->first(fn (MasterProduct $master) => strcasecmp(trim((string) $master->sku), $sku) === 0)
                : null;

            $entry['existing_product_id'] = $product?->id;
            $entry['existing_master_id'] = $product?->master_product_id;
            $entry['existing_master_code'] = $product?->masterProduct?->internal_code;
            $entry['suggested_master_id'] = $suggestion?->id;
            $entry['suggested_master_label'] = $suggestion
                ? $suggestion->internal_code.' · '.$suggestion->name
                : null;
            $entry['master_sku_matches'] = $suggestion?->id;
            unset($entry['raw']);
        }
        unset($entry);

        return $entries;
    }

    /**
     * @param  array<string, mixed>|null  $raw
     */
    private function logImport(Shop $shop, Product $product, ?MasterProduct $master, string $action, string $message, ?array $raw = null): void
    {
        $variationCount = is_array($raw)
            ? (is_array($raw['variations'] ?? null) ? count($raw['variations']) : count((array) ($raw['skus'] ?? [])))
            : $product->variations()->count();

        CatalogSyncLog::query()->create([
            'user_id' => $product->user_id,
            'master_product_id' => $product->master_product_id,
            'product_id' => $product->id,
            'shop_id' => $shop->id,
            'marketplace_id' => $shop->marketplace_id,
            'direction' => CatalogSyncLog::DIRECTION_IMPORT,
            'action' => $action,
            'status' => CatalogSyncLog::STATUS_SUCCESS,
            'fields' => ['name', 'description', 'price', 'sku', 'variations', 'images', 'status'],
            'message' => $message,
            'response' => [
                'external_item_id' => $product->external_item_id,
                'master_product_id' => $product->master_product_id,
                'master_internal_code' => $master?->internal_code ?? $product->masterProduct?->internal_code,
                'variations' => $variationCount,
            ],
            'started_at' => now(),
            'finished_at' => now(),
        ]);
    }

    private function cacheKey(int $userId, int $shopId, string $token): string
    {
        return self::CACHE_PREFIX.$userId.':'.$shopId.':'.$token;
    }
}
