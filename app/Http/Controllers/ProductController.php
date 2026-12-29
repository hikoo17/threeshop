<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\Shop;
use App\Support\StoreContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ProductController extends Controller
{
    public function index(Request $request, StoreContext $context): View
    {
        $user = $request->user();
        $shopIds = $context->commerceShopIds($request);
        $selectedShop = $context->selectedShop($request);

        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'status' => (string) $request->query('status', ''),
            'sort' => (string) $request->query('sort', 'name_asc'),
        ];

        if (! in_array($filters['status'], ['active', 'inactive'], true)) {
            $filters['status'] = '';
        }

        if (! in_array($filters['sort'], ['name_asc', 'updated_desc', 'newest', 'stock_asc', 'price_desc'], true)) {
            $filters['sort'] = 'name_asc';
        }

        $base = Product::query()
            ->ownedBy($user->id)
            ->when($shopIds === [], fn (Builder $q) => $q->whereRaw('1 = 0'), fn (Builder $q) => $q->whereIn('shop_id', $shopIds));

        $counts = [
            'total' => (clone $base)->count(),
            'active' => (clone $base)->where('status', Product::STATUS_ACTIVE)->count(),
            'inactive' => (clone $base)->where('status', Product::STATUS_INACTIVE)->count(),
        ];

        $query = (clone $base)
            ->with(['shop:id,name,external_shop_id,marketplace_id,is_mock,region,currency', 'shop.marketplace:id,code,name', 'variations:id,product_id,external_model_id,name,sku,stock_available,price']);

        if ($filters['q'] !== '') {
            $term = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $filters['q']).'%';
            $query->where(function (Builder $q) use ($term) {
                $q->where('name', 'like', $term)
                    ->orWhere('sku', 'like', $term)
                    ->orWhere('external_item_id', 'like', $term)
                    ->orWhereHas('variations', fn (Builder $v) => $v->where('sku', 'like', $term)->orWhere('name', 'like', $term));
            });
        }

        if ($filters['status'] !== '') {
            $query->where('status', $filters['status']);
        }

        match ($filters['sort']) {
            'updated_desc' => $query->orderByDesc('item_updated_at')->orderBy('name'),
            'newest' => $query->orderByDesc('item_created_at')->orderBy('name'),
            'stock_asc' => $query->orderBy('stock_available')->orderBy('name'),
            'price_desc' => $query->orderByDesc('price')->orderBy('name'),
            default => $query->orderBy('name'),
        };

        $products = $query->paginate(15)->withQueryString();

        return view('products.index', [
            'products' => $products,
            'filters' => $filters,
            'counts' => $counts,
            'shopIds' => $shopIds,
            'selectedShop' => $selectedShop,
            'contextShops' => $context->commerceShops($request),
            'lowStockThreshold' => app(\App\Services\Shopee\ShopeeInventoryService::class)->threshold($user->id),
            'filtered' => $filters['q'] !== '' || $filters['status'] !== '',
        ]);
    }

    public function show(Request $request, int $product, StoreContext $context): View
    {
        $userId = $request->user()->id;

        $productModel = Product::query()
            ->ownedBy($userId)
            ->whereHas('shop', fn (Builder $q) => $q->where('user_id', $userId)->where('is_mock', false)->whereHas('marketplace', fn ($m) => $m->where('code', 'shopee')))
            ->with(['shop.marketplace', 'variations' => fn ($q) => $q->orderByRaw("CASE WHEN external_model_id = '0' THEN 0 ELSE 1 END")->orderBy('id')])
            ->findOrFail($product);

        $threshold = app(\App\Services\Shopee\ShopeeInventoryService::class)->threshold($userId);

        return view('products.show', [
            'product' => $productModel,
            'lowStockThreshold' => $threshold,
        ]);
    }
}
