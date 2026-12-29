<?php

namespace App\Services\Shopee;

use App\Models\Product;
use App\Models\ProductVariation;
use App\Models\UserSetting;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

/**
 * Inventory monitoring dari data produk yang sudah disinkronkan.
 *
 * Stok selalu dihitung dari baris varian/model (product_variations):
 * - produk dengan variasi: setiap model adalah satu baris,
 * - produk tanpa variasi: satu baris default (external_model_id "0").
 * Dengan begitu stok produk induk tidak pernah dijumlahkan bersama stok
 * variasinya (tidak ada perhitungan ganda).
 *
 * Ada dua jenis stok per varian:
 * - stock_available = stok asli (barang siap kirim; untuk produk Shopee
 *   mengikuti hasil sinkronisasi),
 * - stock_po = stok pre-order (PO) yang diatur manual dan boleh berapa pun.
 */
class ShopeeInventoryService
{
    public const INDICATOR_IN = 'in_stock';

    public const INDICATOR_LOW = 'low_stock';

    public const INDICATOR_PRE_ORDER = 'pre_order';

    public const INDICATOR_OUT = 'out_of_stock';

    /** @var array<string, string> */
    public const INDICATOR_LABELS = [
        self::INDICATOR_IN => 'Tersedia',
        self::INDICATOR_LOW => 'Stok Menipis',
        self::INDICATOR_PRE_ORDER => 'Pre-Order',
        self::INDICATOR_OUT => 'Stok Habis',
    ];

    public function threshold(int $userId): int
    {
        return UserSetting::lowStockThreshold($userId);
    }

    /**
     * Status stok berdasarkan stok asli dan stok PO.
     *
     * Stok asli 0 tetapi stok PO masih ada dianggap tetap tersedia
     * (Pre-Order), bukan habis.
     */
    public static function indicator(int $stock, int $threshold, int $stockPo = 0): string
    {
        if ($stock <= 0) {
            return $stockPo > 0 ? self::INDICATOR_PRE_ORDER : self::INDICATOR_OUT;
        }

        if ($stock <= $threshold) {
            return self::INDICATOR_LOW;
        }

        return self::INDICATOR_IN;
    }

    /**
     * @param  list<int>  $shopIds
     * @return array{total_stock:int, total_stock_po:int, total_variations:int, low_stock:int, pre_order:int, out_of_stock:int, in_stock:int, products:int, low_stock_products:int, out_of_stock_products:int, avg_stock_per_variation:float}
     */
    public function summary(int $userId, array $shopIds, int $threshold): array
    {
        if ($shopIds === []) {
            return [
                'total_stock' => 0, 'total_stock_po' => 0, 'total_variations' => 0, 'low_stock' => 0, 'pre_order' => 0, 'out_of_stock' => 0, 'in_stock' => 0,
                'products' => 0, 'low_stock_products' => 0, 'out_of_stock_products' => 0, 'avg_stock_per_variation' => 0.0,
            ];
        }

        $threshold = max(1, $threshold);

        $variationBase = fn () => ProductVariation::query()
            ->join('products', 'products.id', '=', 'product_variations.product_id')
            ->where('products.user_id', $userId)
            ->whereIn('products.shop_id', $shopIds);

        $totalVariations = (clone $variationBase())->count();
        $totalStock = (int) (clone $variationBase())->sum('product_variations.stock_available');
        $totalStockPo = (int) (clone $variationBase())->where('products.is_po', true)->sum('product_variations.stock_po');

        $lowStock = (clone $variationBase())
            ->where('product_variations.stock_available', '>', 0)
            ->where('product_variations.stock_available', '<=', $threshold)
            ->count();

        $preOrder = (clone $variationBase())
            ->where('products.is_po', true)
            ->where('product_variations.stock_available', '<=', 0)
            ->where('product_variations.stock_po', '>', 0)
            ->count();

        $outOfStock = (clone $variationBase())
            ->where('product_variations.stock_available', '<=', 0)
            ->where(function ($q) {
                $q->where('products.is_po', false)->orWhere('product_variations.stock_po', '<=', 0);
            })
            ->count();

        $productBase = fn () => Product::query()->where('user_id', $userId)->whereIn('shop_id', $shopIds);

        $products = (clone $productBase())->count();
        $lowStockProducts = (clone $productBase())
            ->where('stock_available', '>', 0)
            ->where('stock_available', '<=', $threshold)
            ->count();
        $outOfStockProducts = (clone $productBase())
            ->where('stock_available', '<=', 0)
            ->where(function ($q) {
                $q->where('is_po', false)->orWhere('stock_po', '<=', 0);
            })
            ->count();

        return [
            'total_stock' => $totalStock,
            'total_stock_po' => $totalStockPo,
            'total_variations' => $totalVariations,
            'low_stock' => $lowStock,
            'pre_order' => $preOrder,
            'out_of_stock' => $outOfStock,
            'in_stock' => max(0, $totalVariations - $lowStock - $preOrder - $outOfStock),
            'products' => $products,
            'low_stock_products' => $lowStockProducts,
            'out_of_stock_products' => $outOfStockProducts,
            'avg_stock_per_variation' => $totalVariations > 0 ? round($totalStock / $totalVariations, 1) : 0.0,
        ];
    }

    /**
     * @param  list<int>  $shopIds
     * @param  array{q?: string, stock?: string, indicator?: string, sort?: string}  $filters
     */
    public function variations(int $userId, array $shopIds, array $filters, int $threshold, int $perPage = 20): LengthAwarePaginator
    {
        $query = ProductVariation::query()
            ->select('product_variations.*')
            ->join('products', 'products.id', '=', 'product_variations.product_id')
            ->with(['shop:id,name,external_shop_id,marketplace_id,is_mock', 'shop.marketplace:id,code,name', 'product:id,name,external_item_id,status,raw_status,category_id,image_url,currency,metadata,is_po,po_days'])
            ->where('products.user_id', $userId)
            ->when($shopIds === [], fn (Builder $q) => $q->whereRaw('1 = 0'), fn (Builder $q) => $q->whereIn('products.shop_id', $shopIds));

        $term = trim((string) ($filters['q'] ?? ''));

        if ($term !== '') {
            $like = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $term).'%';
            $query->where(function (Builder $q) use ($like) {
                $q->where('product_variations.name', 'like', $like)
                    ->orWhere('product_variations.sku', 'like', $like)
                    ->orWhere('products.name', 'like', $like)
                    ->orWhere('products.sku', 'like', $like)
                    ->orWhere('products.external_item_id', 'like', $like);
            });
        }

        $indicator = (string) ($filters['indicator'] ?? $filters['stock'] ?? '');

        if ($indicator === self::INDICATOR_OUT) {
            $query->where('product_variations.stock_available', '<=', 0)
                ->where(function (Builder $q) {
                    $q->where('products.is_po', false)->orWhere('product_variations.stock_po', '<=', 0);
                });
        } elseif ($indicator === self::INDICATOR_PRE_ORDER) {
            $query->where('products.is_po', true)
                ->where('product_variations.stock_available', '<=', 0)
                ->where('product_variations.stock_po', '>', 0);
        } elseif ($indicator === self::INDICATOR_LOW) {
            $query->where('product_variations.stock_available', '>', 0)
                ->where('product_variations.stock_available', '<=', $threshold);
        } elseif ($indicator === self::INDICATOR_IN) {
            $query->where('product_variations.stock_available', '>', $threshold);
        }

        $sort = (string) ($filters['sort'] ?? 'stock_asc');

        match ($sort) {
            'stock_desc' => $query->orderByDesc('product_variations.stock_available'),
            'name_asc' => $query->orderBy('products.name')->orderBy('product_variations.name'),
            'updated_desc' => $query->orderByDesc('product_variations.updated_at'),
            default => $query->orderBy('product_variations.stock_available')->orderBy('products.name'),
        };

        return $query->paginate($perPage)->withQueryString();
    }
}
