<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Master product: katalog pusat milik ThreeShop yang dapat terhubung ke
 * satu atau beberapa listing marketplace (tabel products).
 */
class MasterProduct extends Model
{
    protected $fillable = [
        'user_id',
        'internal_code',
        'name',
        'description',
        'category_id',
        'product_category_id',
        'unit_id',
        'sku',
        'currency',
        'price',
        'original_price',
        'status',
        'image_url',
        'images',
        'video_url',
        'gtin_code',
        'weight',
        'package_length',
        'package_width',
        'package_height',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'original_price' => 'decimal:2',
            'images' => 'array',
            'weight' => 'decimal:2',
            'metadata' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    public function productCategory(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'product_category_id');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function scopeOwnedBy(Builder $query, int $userId): Builder
    {
        return $query->where('user_id', $userId);
    }

    public static function generateInternalCode(int $userId): string
    {
        $prefix = 'PRD-';
        $last = self::query()
            ->ownedBy($userId)
            ->where('internal_code', 'like', $prefix.'%')
            ->pluck('internal_code')
            ->map(function (string $code) use ($prefix) {
                $suffix = substr($code, strlen($prefix));

                return ctype_digit($suffix) ? (int) $suffix : 0;
            })
            ->max() ?? 0;

        $next = $last + 1;

        do {
            $code = $prefix.str_pad((string) $next, 4, '0', STR_PAD_LEFT);
            $exists = self::query()->ownedBy($userId)->where('internal_code', $code)->exists();
            $next++;
        } while ($exists);

        return $code;
    }

    public static function ensureForProduct(Product $product): self
    {
        if ($product->master_product_id) {
            $existing = self::query()->find($product->master_product_id);

            if ($existing) {
                return $existing;
            }
        }

        $master = self::query()->create([
            'user_id' => $product->user_id,
            'internal_code' => self::generateInternalCode((int) $product->user_id),
            'name' => $product->name,
            'description' => $product->description,
            'category_id' => $product->category_id,
            'product_category_id' => $product->product_category_id,
            'unit_id' => $product->unit_id,
            'sku' => $product->sku,
            'currency' => $product->currency,
            'price' => $product->price,
            'original_price' => $product->original_price,
            'status' => $product->status,
            'image_url' => $product->image_url,
            'images' => $product->images,
            'video_url' => $product->video_url,
            'gtin_code' => $product->gtin_code,
            'weight' => $product->weight,
            'package_length' => $product->package_length,
            'package_width' => $product->package_width,
            'package_height' => $product->package_height,
            'metadata' => is_array($product->metadata) ? $product->metadata : null,
        ]);

        $product->forceFill(['master_product_id' => $master->id])->saveQuietly();

        return $master;
    }

    /**
     * Samakan data katalog master dengan listing (dipakai saat listing diubah
     * dari ThreeShop atau hasil impor tanpa konflik).
     */
    public static function syncFromListing(Product $product): void
    {
        $master = $product->master_product_id
            ? self::query()->find($product->master_product_id)
            : null;

        if (! $master) {
            self::ensureForProduct($product);

            return;
        }

        $master->fill([
            'name' => $product->name,
            'description' => $product->description,
            'category_id' => $product->category_id,
            'product_category_id' => $product->product_category_id,
            'unit_id' => $product->unit_id,
            'sku' => $product->sku,
            'currency' => $product->currency,
            'price' => $product->price,
            'original_price' => $product->original_price,
            'status' => $product->status,
            'image_url' => $product->image_url,
            'images' => $product->images,
            'video_url' => $product->video_url,
            'gtin_code' => $product->gtin_code,
            'weight' => $product->weight,
            'package_length' => $product->package_length,
            'package_width' => $product->package_width,
            'package_height' => $product->package_height,
        ])->save();
    }

    public function isActive(): bool
    {
        return $this->status === Product::STATUS_ACTIVE;
    }

    public function statusLabel(): string
    {
        return $this->isActive() ? 'Aktif' : 'Nonaktif';
    }

    public function primaryProduct(): ?Product
    {
        return $this->products()
            ->orderByRaw("CASE WHEN external_item_id LIKE 'LOCAL-%' THEN 1 ELSE 0 END")
            ->orderBy('id')
            ->first();
    }
}
