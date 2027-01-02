<?php

namespace App\Services\Product;

use App\Models\MasterProduct;
use App\Models\Product;
use App\Models\ProductVariation;
use App\Models\Shop;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Kelola produk dan stok dari halaman web (tambah, ubah, hapus, atur stok).
 *
 * Produk baru disimpan sebagai produk lokal (external_item_id "LOCAL-...").
 * Produk hasil sinkronisasi Shopee tetap bisa diubah di aplikasi ini, namun
 * sinkronisasi berikutnya dapat memperbarui data dari Shopee.
 */
class ProductCatalogService
{
    private const IMAGE_DIR = 'uploads/products';

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Product
    {
        return DB::transaction(function () use ($data) {
            $shop = Shop::query()->findOrFail((int) $data['shop_id']);
            $rows = $this->normalizeRows($data['variants'] ?? []);
            $imageUrls = $this->collectUploadedImages($data);
            $imageUrl = $imageUrls[0] ?? null;
            $videoUrl = $this->storeUploadedVideo($data);

            $status = (string) ($data['status'] ?? Product::STATUS_ACTIVE);
            $singleUnnamed = count($rows) === 1 && $rows[0]['name'] === null;
            $prices = array_map(fn (array $row) => $row['price'], $rows);
            $price = $prices !== [] ? min($prices) : 0.0;
            $original = $this->originalPrice($price, $data['original_price'] ?? null);

            $poRows = array_values(array_filter($rows, fn (array $row) => $row['is_po']));

            $master = MasterProduct::query()->create([
                'user_id' => $shop->user_id,
                'internal_code' => MasterProduct::generateInternalCode((int) $shop->user_id),
                'name' => trim((string) $data['name']),
                'description' => $this->stringOrNull($data['description'] ?? null),
                'category_id' => $this->stringOrNull($data['category_id'] ?? null),
                'product_category_id' => $this->nullableInt($data['product_category_id'] ?? null),
                'unit_id' => $this->nullableInt($data['unit_id'] ?? null),
                'sku' => $rows[0]['sku'] ?? null,
                'currency' => $shop->currency ?: 'IDR',
                'price' => $price,
                'original_price' => $original,
                'status' => $status,
                'image_url' => $imageUrl,
                'images' => $imageUrls !== [] ? $imageUrls : null,
                'video_url' => $videoUrl,
                'gtin_code' => $this->stringOrNull($data['gtin_code'] ?? null),
                'weight' => $this->nullableNumber($data['weight'] ?? null),
                'package_length' => $this->nullableInt($data['package_length'] ?? null),
                'package_width' => $this->nullableInt($data['package_width'] ?? null),
                'package_height' => $this->nullableInt($data['package_height'] ?? null),
                'metadata' => ['source' => 'local'],
            ]);

            $product = Product::query()->create([
                'user_id' => $shop->user_id,
                'master_product_id' => $master->id,
                'marketplace_id' => $shop->marketplace_id,
                'shop_id' => $shop->id,
                'external_item_id' => $this->generateItemId($shop->id),
                'name' => trim((string) $data['name']),
                'description' => $this->stringOrNull($data['description'] ?? null),
                'gtin_code' => $this->stringOrNull($data['gtin_code'] ?? null),
                'weight' => $this->nullableNumber($data['weight'] ?? null),
                'package_length' => $this->nullableInt($data['package_length'] ?? null),
                'package_width' => $this->nullableInt($data['package_width'] ?? null),
                'package_height' => $this->nullableInt($data['package_height'] ?? null),
                'category_id' => $this->stringOrNull($data['category_id'] ?? null),
                'product_category_id' => $this->nullableInt($data['product_category_id'] ?? null),
                'unit_id' => $this->nullableInt($data['unit_id'] ?? null),
                'sku' => $rows[0]['sku'] ?? null,
                'currency' => $shop->currency ?: 'IDR',
                'price' => $price,
                'original_price' => $original,
                'stock_available' => 0,
                'stock_po' => 0,
                'is_po' => $poRows !== [],
                'po_days' => $poRows !== [] ? max(array_map(fn (array $row) => $row['po_days'] ?? 7, $poRows)) : null,
                'po_note' => $poRows !== [] ? ($poRows[0]['po_note'] ?? null) : null,
                'stock_reserved' => 0,
                'has_model' => ! $singleUnnamed,
                'status' => $status,
                'raw_status' => 'LOCAL',
                'sync_status' => Product::SYNC_NOT_CONNECTED,
                'image_url' => $imageUrl,
                'images' => $imageUrls !== [] ? $imageUrls : null,
                'video_url' => $videoUrl,
                'variations_count' => 0,
                'metadata' => ['source' => 'local'],
                'item_created_at' => now(),
                'item_updated_at' => now(),
                'synced_at' => null,
            ]);

            foreach ($rows as $index => $row) {
                $price = $row['price'];
                $isDefault = $singleUnnamed;

                ProductVariation::query()->create([
                    'product_id' => $product->id,
                    'shop_id' => $shop->id,
                    'external_model_id' => $isDefault ? '0' : $this->generateModelId(),
                    'name' => $row['name'] ?? ($isDefault ? 'Default' : 'Variasi '.($index + 1)),
                    'sku' => $row['sku'],
                    'price' => $price,
                    'original_price' => $this->originalPrice($price, $data['original_price'] ?? null),
                    'stock_available' => $row['stock_available'],
                    'stock_po' => $row['stock_po'],
                    'is_po' => $row['is_po'],
                    'po_days' => $row['po_days'],
                    'po_note' => $row['po_note'],
                    'image_url' => $row['image'] instanceof UploadedFile ? $this->storeImage($row['image']) : null,
                    'stock_reserved' => 0,
                    'status' => 'LOCAL',
                    'options' => null,
                    'metadata' => ['source' => 'local'],
                ]);
            }

            $this->syncProductTotals($product, $original);
            MasterProduct::syncFromListing($product->refresh());

            return $product->refresh();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Product $product, array $data): Product
    {
        $oldImage = $product->image_url;
        $oldVideo = $product->video_url;
        $newImages = $this->collectUploadedImages($data);
        $coverUploaded = ($data['cover_image'] ?? null) instanceof UploadedFile;
        $coverImage = $coverUploaded ? array_shift($newImages) : null;
        $newVideo = $this->storeUploadedVideo($data);

        $before = [
            'name' => (string) $product->name,
            'description' => (string) ($product->description ?? ''),
            'status' => (string) $product->status,
            'price' => (float) $product->price,
            'sku' => (string) ($product->sku ?? ''),
            'images' => $product->imageList(),
            'variations' => $product->variations()->get()
                ->map(fn (ProductVariation $variation) => [
                    'name' => (string) $variation->name,
                    'sku' => (string) ($variation->sku ?? ''),
                    'price' => (float) $variation->price,
                ])
                ->values()
                ->all(),
        ];

        DB::transaction(function () use ($product, $data, $newImages, $coverImage, $newVideo) {
            $product->loadMissing('variations');

            // Hapus varian lama yang tidak lagi dikirim dari form terlebih dulu
            // agar external_model_id default "0" bisa dipakai ulang tanpa bentrok.
            $submittedIds = [];
            foreach ($data['variants'] as $row) {
                if (! empty($row['id'])) {
                    $submittedIds[] = (int) $row['id'];
                }
            }

            $product->variations()
                ->when($submittedIds !== [], fn ($query) => $query->whereNotIn('id', $submittedIds))
                ->when($submittedIds === [], fn ($query) => $query)
                ->delete();

            $existing = $product->variations()->get()->keyBy('id');
            $rows = $this->normalizeRows($data['variants']);
            $isLocal = $product->isLocal();

            foreach ($rows as $index => $row) {
                $current = $row['id'] !== null ? $existing->get($row['id']) : null;
                $payload = [
                    'sku' => $row['sku'],
                    'price' => $row['price'],
                    'original_price' => $this->originalPrice($row['price'], $data['original_price'] ?? null),
                    'stock_available' => $row['stock_available'],
                    'stock_po' => $row['stock_po'],
                    'is_po' => $row['is_po'],
                    'po_days' => $row['po_days'],
                    'po_note' => $row['po_note'],
                ];

                if (($row['image'] ?? null) instanceof UploadedFile) {
                    $payload['image_url'] = $this->storeImage($row['image']);
                }

                if ($current) {
                    $isDefault = (string) $current->external_model_id === '0';
                    $payload['name'] = $row['name'] ?? ($isDefault ? 'Default' : $current->name);

                    // Produk lokal dengan satu varian default yang diberi nama
                    // diubah menjadi varian bernama (model ID lokal baru).
                    if ($isLocal && $isDefault && $row['name'] !== null) {
                        $payload['external_model_id'] = $this->generateModelId();
                    }

                    $current->update($payload);

                    continue;
                }

                $singleUnnamed = count($rows) === 1 && $row['name'] === null
                    && ! $existing->contains(fn (ProductVariation $variation) => (string) $variation->external_model_id === '0');

                ProductVariation::query()->create($payload + [
                    'product_id' => $product->id,
                    'shop_id' => $product->shop_id,
                    'external_model_id' => $singleUnnamed ? '0' : $this->generateModelId(),
                    'name' => $row['name'] ?? ($singleUnnamed ? 'Default' : 'Variasi '.($index + 1)),
                    'stock_reserved' => 0,
                    'status' => 'LOCAL',
                    'options' => null,
                    'metadata' => ['source' => 'local'],
                ]);
            }

            $gallery = $product->imageList();

            if (! empty($data['remove_image'])) {
                array_shift($gallery);
            }

            $removeImages = array_values(array_filter(array_map('strval', (array) ($data['remove_images'] ?? []))));
            if ($removeImages !== []) {
                $gallery = array_values(array_diff($gallery, $removeImages));
            }

            if ($coverImage !== null) {
                array_unshift($gallery, $coverImage);
            }

            $gallery = array_values(array_unique(array_merge($gallery, $newImages)));
            $gallery = array_slice($gallery, 0, 9);
            $imageUrl = $gallery[0] ?? null;
            $videoUrl = $product->video_url;

            if (! empty($data['remove_video'])) {
                $videoUrl = null;
            }

            if ($newVideo !== null) {
                $videoUrl = $newVideo;
            }

            $metadata = is_array($product->metadata) ? $product->metadata : [];
            if ($isLocal) {
                $metadata['source'] = 'local';
            }

            $product->fill([
                'name' => trim((string) $data['name']),
                'description' => $this->stringOrNull($data['description'] ?? null),
                'gtin_code' => $this->stringOrNull($data['gtin_code'] ?? null),
                'weight' => $this->nullableNumber($data['weight'] ?? null),
                'package_length' => $this->nullableInt($data['package_length'] ?? null),
                'package_width' => $this->nullableInt($data['package_width'] ?? null),
                'package_height' => $this->nullableInt($data['package_height'] ?? null),
                'category_id' => $this->stringOrNull($data['category_id'] ?? null),
                'product_category_id' => $this->nullableInt($data['product_category_id'] ?? null),
                'unit_id' => $this->nullableInt($data['unit_id'] ?? null),
                'sku' => $rows[0]['sku'] ?? null,
                'status' => (string) ($data['status'] ?? $product->status),
                'image_url' => $imageUrl,
                'images' => $gallery !== [] ? $gallery : null,
                'video_url' => $videoUrl,
                'metadata' => $metadata,
                'item_updated_at' => now(),
            ]);

            $this->syncProductTotals($product, $data['original_price'] ?? null);
            MasterProduct::syncFromListing($product->refresh());
        });

        if (! empty($data['remove_image']) && $oldImage !== null) {
            $this->deleteLocalImage($oldImage);
        }

        foreach ((array) ($data['remove_images'] ?? []) as $removedImage) {
            if (is_string($removedImage)) {
                $this->deleteLocalImage($removedImage);
            }
        }

        if (($oldVideo !== null) && (! empty($data['remove_video']) || $newVideo !== null)) {
            $this->deleteLocalVideo($oldVideo);
        }

        $product->refresh();
        $changed = $this->changedCatalogFields($product, $before);

        if ($product->isConnected() && $changed !== []) {
            $product->markPending($changed);
        }

        return $product->refresh();
    }

    /**
     * @param  array{name:string, description:string, status:string, price:float, sku:string, images:list<string>, variations:list<array{name:string, sku:string, price:float}>}  $before
     * @return list<string>
     */
    private function changedCatalogFields(Product $product, array $before): array
    {
        $changed = [];

        if ($before['name'] !== (string) $product->name) {
            $changed[] = 'name';
        }

        if ($before['description'] !== (string) ($product->description ?? '')) {
            $changed[] = 'description';
        }

        if ($before['status'] !== (string) $product->status) {
            $changed[] = 'status';
        }

        if (abs($before['price'] - (float) $product->price) > 0.001) {
            $changed[] = 'price';
        }

        if ($before['sku'] !== (string) ($product->sku ?? '')) {
            $changed[] = 'sku';
        }

        if ($before['images'] !== $product->imageList()) {
            $changed[] = 'images';
        }

        $after = $product->variations()->get()
            ->map(fn (ProductVariation $variation) => [
                'name' => (string) $variation->name,
                'sku' => (string) ($variation->sku ?? ''),
                'price' => (float) $variation->price,
            ])
            ->values()
            ->all();

        if ($before['variations'] !== $after) {
            $changed[] = 'variations';
        }

        return $changed;
    }

    public function delete(Product $product): void
    {
        $image = $product->image_url;
        $video = $product->video_url;
        $masterId = $product->master_product_id;

        DB::transaction(function () use ($product, $masterId) {
            $product->delete();

            if ($masterId) {
                $master = MasterProduct::query()->find($masterId);

                if ($master && ! $master->products()->exists()) {
                    $master->delete();
                }
            }
        });

        $this->deleteLocalImage($image);
        $this->deleteLocalVideo($video);
    }

    /**
     * Atur stok asli & stok PO satu varian, lalu perbarui total produk.
     */
    public function updateStock(ProductVariation $variation, int $stockAvailable, int $stockPo): ProductVariation
    {
        DB::transaction(function () use ($variation, $stockAvailable, $stockPo) {
            $variation->update([
                'stock_available' => max(0, $stockAvailable),
                'stock_po' => max(0, $stockPo),
            ]);

            $product = $variation->product()->firstOrFail();
            $this->syncProductTotals($product);
        });

        return $variation->refresh();
    }

    /**
     * Atur stok PO (pre-order) saja untuk varian milik produk.
     *
     * Stok asli (stock_available) dan data lain tidak diubah. Format input
     * fleksibel: daftar dengan kunci "id", atau array yang di-key oleh ID
     * varian (mis. variants[12][stock_po]).
     *
     * @param  array<int|string, mixed>  $variants
     */
    public function updatePo(Product $product, array $variants): Product
    {
        $map = [];

        foreach ($variants as $key => $row) {
            if (! is_array($row)) {
                continue;
            }

            $rawId = $row['id'] ?? $key;
            $id = is_numeric($rawId) ? (int) $rawId : 0;

            if ($id <= 0) {
                continue;
            }

            $map[$id] = max(0, (int) ($row['stock_po'] ?? 0));
        }

        if ($map === []) {
            throw ValidationException::withMessages([
                'variants' => 'Pilih minimal satu varian untuk diatur stok PO-nya.',
            ]);
        }

        DB::transaction(function () use ($product, $map) {
            $owned = $product->variations()->whereIn('id', array_keys($map))->get()->keyBy('id');
            $unknown = array_values(array_diff(array_keys($map), $owned->keys()->all()));

            if ($unknown !== []) {
                throw ValidationException::withMessages([
                    'variants' => 'Data varian tidak sesuai dengan produk yang dipilih.',
                ]);
            }

            foreach ($map as $id => $stockPo) {
                $owned[$id]->update(['stock_po' => $stockPo]);
            }

            $product->forceFill(['item_updated_at' => now()])->save();
            $this->syncProductTotals($product);
        });

        return $product->refresh();
    }

    private function syncProductTotals(Product $product, mixed $baseOriginal = null): void
    {
        $variations = $product->variations()->get();
        $real = $variations->filter(fn (ProductVariation $variation) => (string) $variation->external_model_id !== '0');

        $price = $variations->isNotEmpty()
            ? (float) $variations->min('price')
            : (float) $product->price;

        $poVariations = $variations->filter(fn (ProductVariation $variation) => (bool) $variation->is_po);

        $product->forceFill([
            'price' => $price,
            'original_price' => $baseOriginal !== null
                ? $this->originalPrice($price, $baseOriginal)
                : (float) $product->original_price,
            'stock_available' => (int) $variations->sum('stock_available'),
            'backorder_qty' => (int) $variations->sum('backorder_qty'),
            'stock_po' => (int) $variations->sum('stock_po'),
            'stock_reserved' => (int) $variations->sum('stock_reserved'),
            'has_model' => $real->isNotEmpty(),
            'variations_count' => $real->count(),
            'is_po' => $poVariations->isNotEmpty(),
            'po_days' => $poVariations->isNotEmpty() ? (int) $poVariations->max('po_days') : null,
            'po_note' => $poVariations->isNotEmpty() ? $poVariations->first()->po_note : null,
        ])->save();
    }

    /**
     * @param  array<int, array<string, mixed>>  $variants
     * @return list<array{id: ?int, name: ?string, sku: ?string, price: float, stock_available: int, stock_po: int}>
     */
    private function normalizeRows(array $variants): array
    {
        $rows = [];

        foreach ($variants as $row) {
            if (! is_array($row)) {
                continue;
            }

            $rows[] = [
                'id' => ! empty($row['id']) ? (int) $row['id'] : null,
                'name' => $this->stringOrNull($row['name'] ?? null),
                'sku' => $this->stringOrNull($row['sku'] ?? null),
                'price' => round(max(0, (float) ($row['price'] ?? 0)), 2),
                'stock_available' => max(0, (int) ($row['stock_available'] ?? 0)),
                'stock_po' => max(0, (int) ($row['stock_po'] ?? 0)),
                'is_po' => filter_var($row['is_po'] ?? false, FILTER_VALIDATE_BOOLEAN),
                'po_days' => filter_var($row['is_po'] ?? false, FILTER_VALIDATE_BOOLEAN) ? max(1, (int) ($row['po_days'] ?? 7)) : null,
                'po_note' => filter_var($row['is_po'] ?? false, FILTER_VALIDATE_BOOLEAN) ? $this->stringOrNull($row['po_note'] ?? null) : null,
                'image' => ($row['image'] ?? null) instanceof UploadedFile ? $row['image'] : null,
            ];
        }

        return $rows;
    }

    private function originalPrice(float $price, mixed $original): float
    {
        $original = is_numeric($original) ? round((float) $original, 2) : 0.0;

        return $original >= $price && $original > 0 ? $original : $price;
    }

    private function stringOrNull(mixed $value): ?string
    {
        if (is_array($value) || is_object($value)) {
            return null;
        }

        $text = trim((string) ($value ?? ''));

        return $text !== '' ? $text : null;
    }

    private function generateItemId(int $shopId): string
    {
        do {
            $id = 'LOCAL-'.Str::upper(Str::random(8));
        } while (Product::query()->where('shop_id', $shopId)->where('external_item_id', $id)->exists());

        return $id;
    }

    private function generateModelId(): string
    {
        return 'LOC-M-'.Str::upper(Str::random(10));
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<string>
     */
    private function collectUploadedImages(array $data): array
    {
        $urls = [];

        if (isset($data['cover_image']) && $data['cover_image'] instanceof UploadedFile) {
            $urls[] = $this->storeImage($data['cover_image']);
        }

        if (isset($data['image']) && $data['image'] instanceof UploadedFile) {
            $urls[] = $this->storeImage($data['image']);
        }

        if (is_array($data['images'] ?? null)) {
            foreach ($data['images'] as $file) {
                if ($file instanceof UploadedFile) {
                    $urls[] = $this->storeImage($file);
                }
            }
        }

        return $urls;
    }
    private function nullableNumber(mixed $value): ?float
    {
        return is_numeric($value) ? round((float) $value, 2) : null;
    }

    private function nullableInt(mixed $value): ?int
    {
        return is_numeric($value) ? max(1, (int) $value) : null;
    }

    private function storeUploadedVideo(array $data): ?string
    {
        $file = $data['video'] ?? null;

        if (! $file instanceof UploadedFile) {
            return null;
        }

        $dir = public_path('uploads/products/videos');

        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        $extension = strtolower((string) ($file->guessExtension() ?: $file->extension() ?: 'mp4'));
        $extension = in_array($extension, ['mp4', 'mov', 'webm'], true) ? $extension : 'mp4';
        $filename = Str::uuid()->toString().'.'.$extension;
        $file->move($dir, $filename);

        return '/uploads/products/videos/'.$filename;
    }

    private function storeImage(UploadedFile $file): string
    {
        $dir = public_path(self::IMAGE_DIR);

        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        $extension = strtolower((string) ($file->guessExtension() ?: $file->extension() ?: 'jpg'));
        $extension = in_array($extension, ['jpg', 'jpeg', 'png', 'webp'], true) ? $extension : 'jpg';
        $filename = Str::uuid()->toString().'.'.$extension;
        $file->move($dir, $filename);

        return '/'.self::IMAGE_DIR.'/'.$filename;
    }

    private function deleteLocalImage(?string $imageUrl): void
    {
        if (! $imageUrl || ! str_starts_with($imageUrl, '/'.self::IMAGE_DIR.'/')) {
            return;
        }

        $path = public_path(ltrim($imageUrl, '/'));

        if (is_file($path)) {
            @unlink($path);
        }
    }

    private function deleteLocalVideo(?string $videoUrl): void
    {
        if (! $videoUrl || ! str_starts_with($videoUrl, '/uploads/products/videos/')) {
            return;
        }

        $path = public_path(ltrim($videoUrl, '/'));

        if (is_file($path)) {
            @unlink($path);
        }
    }
}
