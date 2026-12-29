<?php

namespace App\Services\Product;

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
            $imageUrl = isset($data['image']) && $data['image'] instanceof UploadedFile
                ? $this->storeImage($data['image'])
                : null;

            $status = (string) ($data['status'] ?? Product::STATUS_ACTIVE);
            $singleUnnamed = count($rows) === 1 && $rows[0]['name'] === null;
            $prices = array_map(fn (array $row) => $row['price'], $rows);
            $price = $prices !== [] ? min($prices) : 0.0;
            $original = $this->originalPrice($price, $data['original_price'] ?? null);

            $product = Product::query()->create([
                'user_id' => $shop->user_id,
                'marketplace_id' => $shop->marketplace_id,
                'shop_id' => $shop->id,
                'external_item_id' => $this->generateItemId($shop->id),
                'name' => trim((string) $data['name']),
                'description' => $this->stringOrNull($data['description'] ?? null),
                'category_id' => $this->stringOrNull($data['category_id'] ?? null),
                'sku' => $rows[0]['sku'] ?? null,
                'currency' => $shop->currency ?: 'IDR',
                'price' => $price,
                'original_price' => $original,
                'stock_available' => 0,
                'stock_po' => 0,
                'is_po' => (bool) ($data['is_po'] ?? false),
                'po_days' => ! empty($data['is_po']) ? max(1, (int) ($data['po_days'] ?? 7)) : null,
                'po_note' => ! empty($data['is_po']) ? $this->stringOrNull($data['po_note'] ?? null) : null,
                'stock_reserved' => 0,
                'has_model' => ! $singleUnnamed,
                'status' => $status,
                'raw_status' => 'LOCAL',
                'image_url' => $imageUrl,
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
                    'stock_reserved' => 0,
                    'status' => 'LOCAL',
                    'image_url' => null,
                    'options' => null,
                    'metadata' => ['source' => 'local'],
                ]);
            }

            $this->syncProductTotals($product, $original);

            return $product->refresh();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Product $product, array $data): Product
    {
        $oldImage = $product->image_url;
        $newImage = null;

        if (isset($data['image']) && $data['image'] instanceof UploadedFile) {
            $newImage = $this->storeImage($data['image']);
        }

        DB::transaction(function () use ($product, $data, $newImage, $oldImage) {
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
                ];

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
                    'image_url' => null,
                    'options' => null,
                    'metadata' => ['source' => 'local'],
                ]);
            }

            $imageUrl = $product->image_url;

            if ($newImage !== null) {
                $imageUrl = $newImage;
            } elseif (! empty($data['remove_image'])) {
                $imageUrl = null;
            }

            $metadata = is_array($product->metadata) ? $product->metadata : [];
            if ($isLocal) {
                $metadata['source'] = 'local';
            }

            $product->fill([
                'name' => trim((string) $data['name']),
                'description' => $this->stringOrNull($data['description'] ?? null),
                'category_id' => $this->stringOrNull($data['category_id'] ?? null),
                'sku' => $rows[0]['sku'] ?? null,
                'status' => (string) ($data['status'] ?? $product->status),
                'image_url' => $imageUrl,
                'is_po' => array_key_exists('is_po', $data) ? (bool) $data['is_po'] : (bool) $product->is_po,
                'po_days' => (array_key_exists('is_po', $data) ? (bool) $data['is_po'] : (bool) $product->is_po) ? max(1, (int) ($data['po_days'] ?? $product->po_days ?? 7)) : null,
                'po_note' => (array_key_exists('is_po', $data) ? (bool) $data['is_po'] : (bool) $product->is_po) ? $this->stringOrNull($data['po_note'] ?? $product->po_note) : null,
                'metadata' => $metadata,
                'item_updated_at' => now(),
            ]);

            $this->syncProductTotals($product, $data['original_price'] ?? null);
        });

        if (($newImage !== null || ! empty($data['remove_image'])) && $oldImage !== $newImage) {
            $this->deleteLocalImage($oldImage);
        }

        return $product->refresh();
    }

    public function delete(Product $product): void
    {
        $image = $product->image_url;

        DB::transaction(function () use ($product) {
            $product->delete();
        });

        $this->deleteLocalImage($image);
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

        $product->forceFill([
            'price' => $price,
            'original_price' => $baseOriginal !== null
                ? $this->originalPrice($price, $baseOriginal)
                : (float) $product->original_price,
            'stock_available' => (int) $variations->sum('stock_available'),
            'stock_po' => (int) $variations->sum('stock_po'),
            'stock_reserved' => (int) $variations->sum('stock_reserved'),
            'has_model' => $real->isNotEmpty(),
            'variations_count' => $real->count(),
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
}
