<?php

namespace App\Services\Product;

use App\Models\CatalogConflict;
use App\Models\CatalogSyncLog;
use App\Models\MasterProduct;
use App\Models\Product;
use Illuminate\Support\Facades\DB;

/**
 * Mendeteksi dan menerapkan keputusan konflik data katalog antara ThreeShop
 * dan marketplace. Konflik tidak pernah diselesaikan otomatis; pengguna
 * memilih sumber data yang dipakai.
 */
class CatalogConflictService
{
    public const FIELDS = ['name', 'description', 'price', 'sku'];

    /**
     * @param  array<string, mixed>  $remote
     * @return array<string, array{local: ?string, remote: ?string}>
     */
    public function detect(Product $product, array $remote): array
    {
        $conflicts = [];

        foreach (self::FIELDS as $field) {
            if (! array_key_exists($field, $remote)) {
                continue;
            }

            $local = $this->normalize($field, $product->{$field});
            $incoming = $this->normalize($field, $remote[$field]);

            if ($incoming === null) {
                continue;
            }

            if ($local === null || ($field === 'price' && $local === '0.00')) {
                continue;
            }

            $open = CatalogConflict::query()
                ->where('product_id', $product->id)
                ->where('field', $field)
                ->where('status', CatalogConflict::STATUS_OPEN)
                ->first();

            if ($local === $incoming) {
                if ($open) {
                    $open->update([
                        'status' => CatalogConflict::STATUS_IGNORED,
                        'resolved_at' => now(),
                    ]);
                }

                continue;
            }

            $values = [
                'user_id' => $product->user_id,
                'master_product_id' => $product->master_product_id,
                'shop_id' => $product->shop_id,
                'local_value' => $local,
                'remote_value' => $incoming,
            ];

            if ($open) {
                $open->update($values);
            } else {
                CatalogConflict::query()->create($values + [
                    'product_id' => $product->id,
                    'field' => $field,
                    'status' => CatalogConflict::STATUS_OPEN,
                ]);
            }

            $conflicts[$field] = ['local' => $local, 'remote' => $incoming];
        }

        return $conflicts;
    }

    public function applyRemote(CatalogConflict $conflict): CatalogConflict
    {
        return DB::transaction(function () use ($conflict) {
            $product = $conflict->product()->firstOrFail();
            $value = $conflict->remote_value;
            $field = $conflict->field;

            if ($field === 'price') {
                $price = is_numeric($value) ? round((float) $value, 2) : 0.0;
                $product->forceFill(['price' => $price])->saveQuietly();

                $variations = $product->variations()->get();

                if ($variations->count() === 1) {
                    $variations->first()->update([
                        'price' => $price,
                        'original_price' => $price,
                    ]);
                }
            } elseif (in_array($field, ['name', 'description', 'sku'], true)) {
                $product->forceFill([$field => $value !== '' ? $value : null])->saveQuietly();
            }

            $product->refresh();
            MasterProduct::syncFromListing($product);

            $conflict->update([
                'status' => CatalogConflict::STATUS_RESOLVED_REMOTE,
                'resolved_at' => now(),
            ]);

            $this->logResolution($conflict, CatalogSyncLog::STATUS_SUCCESS, 'Konflik '.$conflict->fieldLabel().' diselesaikan memakai data marketplace.');
            $product->markSynced([], CatalogSyncLog::DIRECTION_IMPORT);

            return $conflict->refresh();
        });
    }

    public function ignore(CatalogConflict $conflict): CatalogConflict
    {
        $conflict->update([
            'status' => CatalogConflict::STATUS_IGNORED,
            'resolved_at' => now(),
        ]);

        $this->logResolution($conflict, CatalogSyncLog::STATUS_SUCCESS, 'Konflik '.$conflict->fieldLabel().' diabaikan; data ThreeShop dipertahankan.');

        return $conflict->refresh();
    }

    public function markResolvedLocal(CatalogConflict $conflict): CatalogConflict
    {
        $conflict->update([
            'status' => CatalogConflict::STATUS_RESOLVED_LOCAL,
            'resolved_at' => now(),
        ]);

        return $conflict->refresh();
    }

    public function logResolution(CatalogConflict $conflict, string $status, string $message, ?string $error = null): CatalogSyncLog
    {
        $product = $conflict->product()->first();

        return CatalogSyncLog::query()->create([
            'user_id' => $conflict->user_id,
            'master_product_id' => $conflict->master_product_id,
            'product_id' => $conflict->product_id,
            'shop_id' => $conflict->shop_id,
            'marketplace_id' => $product?->marketplace_id,
            'direction' => CatalogSyncLog::DIRECTION_EXPORT,
            'action' => 'conflict_resolve',
            'status' => $status,
            'fields' => [$conflict->field],
            'message' => $message,
            'error' => $error,
            'response' => [
                'field' => $conflict->field,
                'local_value' => $conflict->local_value,
                'remote_value' => $conflict->remote_value,
            ],
            'started_at' => now(),
            'finished_at' => now(),
        ]);
    }

    private function normalize(string $field, mixed $value): ?string
    {
        if ($value === null || is_array($value) || is_object($value)) {
            return null;
        }

        if ($field === 'price') {
            return is_numeric($value) ? number_format(round((float) $value, 2), 2, '.', '') : null;
        }

        $text = trim((string) $value);

        return $text !== '' ? $text : null;
    }
}
