<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\ProductVariation;
use App\Models\StockMovement;
use App\Services\Product\ProductCatalogService;
use App\Services\Product\StockService;
use App\Support\OrderStatus;
use App\Support\StoreContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class StockController extends Controller
{
    public function __construct(
        private readonly StoreContext $context,
        private readonly StockService $stock,
    ) {}

    public function incoming(Request $request): View
    {
        return $this->renderStock($request, 'masuk');
    }

    public function outgoing(Request $request): View
    {
        return $this->renderStock($request, 'keluar');
    }

    public function history(Request $request): View
    {
        $user = $request->user();
        $shopIds = $this->context->productShopIds($request);

        $variations = ProductVariation::query()
            ->with(['product:id,name,sku,external_item_id,shop_id,created_at,item_created_at', 'shop:id,name,marketplace_id', 'shop.marketplace:id,code,name'])
            ->whereHas('product', fn (Builder $q) => $q
                ->where('user_id', $user->id)
                ->when($shopIds !== [], fn (Builder $qq) => $qq->whereIn('shop_id', $shopIds), fn (Builder $qq) => $qq->whereRaw('1 = 0')))
            ->orderBy('product_id')
            ->orderBy('id')
            ->get();

        $variationOptions = $variations->map(fn (ProductVariation $variation) => [
            'id' => $variation->id,
            'label' => ($variation->product?->name ?? 'Produk') . ' — ' . ($variation->isDefault() ? 'Utama' : ($variation->name ?: 'Varian')),
        ])->values();

        $dateOrNull = function (mixed $value): ?string {
            $text = is_string($value) ? trim($value) : '';

            return preg_match('/^\d{4}-\d{2}-\d{2}$/', $text) ? $text : null;
        };

        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'variation' => (int) $request->query('variation', 0),
            'type' => in_array($request->query('type'), [StockMovement::TYPE_IN, StockMovement::TYPE_OUT], true) ? (string) $request->query('type') : '',
            'date_from' => $dateOrNull($request->query('date_from')),
            'date_to' => $dateOrNull($request->query('date_to')),
            'sort' => $request->query('sort') === 'asc' ? 'asc' : 'desc',
        ];

        $query = StockMovement::query()
            ->with(['variation:id,name,sku,image_url,product_id', 'product:id,name,sku,image_url,external_item_id', 'shop:id,name'])
            ->where('user_id', $user->id)
            ->whereIn('variation_id', $variations->pluck('id')->all());

        if ($filters['q'] !== '') {
            $like = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $filters['q']).'%';
            $query->where(function (Builder $q) use ($like) {
                $q->where('reference_no', 'like', $like)
                    ->orWhere('note', 'like', $like)
                    ->orWhere('channel', 'like', $like)
                    ->orWhereHas('variation', fn (Builder $v) => $v->where('name', 'like', $like)->orWhere('sku', 'like', $like))
                    ->orWhereHas('product', fn (Builder $p) => $p->where('name', 'like', $like)->orWhere('sku', 'like', $like)->orWhere('external_item_id', 'like', $like));
            });
        }

        if ($filters['variation'] > 0) {
            $query->where('variation_id', $filters['variation']);
        }

        if ($filters['type'] !== '') {
            $query->where('type', $filters['type']);
        }

        if ($filters['date_from'] !== null) {
            $query->whereDate('occurred_at', '>=', $filters['date_from']);
        }

        if ($filters['date_to'] !== null) {
            $query->whereDate('occurred_at', '<=', $filters['date_to']);
        }

        $movements = $query
            ->orderBy('occurred_at', $filters['sort'])
            ->orderBy('id', $filters['sort'])
            ->paginate(15)
            ->withQueryString();

        $filtered = $filters['q'] !== ''
            || $filters['variation'] > 0
            || $filters['type'] !== ''
            || $filters['date_from'] !== null
            || $filters['date_to'] !== null
            || $filters['sort'] !== 'desc';

        return view('stock.history', [
            'movements' => $movements,
            'filters' => $filters,
            'filtered' => $filtered,
            'variationOptions' => $variationOptions,
        ]);
    }

    public function index(Request $request): View
    {
        $tab = in_array($request->query('tab'), ['masuk', 'keluar'], true) ? (string) $request->query('tab') : 'rekap';

        return $this->renderStock($request, $tab);
    }

    private function renderStock(Request $request, string $tab): View
    {
        $user = $request->user();
        $shopIds = $this->context->productShopIds($request);

        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'tab' => $tab,
            'status' => in_array($request->query('status'), ['active', 'inactive'], true) ? (string) $request->query('status') : '',
        ];

        $variationQuery = ProductVariation::query()
            ->with(['product:id,name,sku,image_url,currency,shop_id,created_at,item_created_at', 'shop:id,name,external_shop_id,is_mock,marketplace_id', 'shop.marketplace:id,code,name'])
            ->whereHas('product', fn (Builder $q) => $q
                ->where('user_id', $user->id)
                ->when($shopIds !== [], fn (Builder $qq) => $qq->whereIn('shop_id', $shopIds), fn (Builder $qq) => $qq->whereRaw('1 = 0')));

        if ($filters['q'] !== '') {
            $like = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $filters['q']).'%';
            $variationQuery->where(function (Builder $q) use ($like) {
                $q->where('product_variations.name', 'like', $like)
                    ->orWhere('product_variations.sku', 'like', $like)
                    ->orWhereHas('product', fn (Builder $p) => $p
                        ->where('name', 'like', $like)
                        ->orWhere('sku', 'like', $like)
                        ->orWhere('external_item_id', 'like', $like));
            });
        }

        $allVariations = (clone $variationQuery)->orderBy('product_id')->orderBy('id')->get();
        $variationOptions = $allVariations->map(fn ($variation) => [
            'id' => $variation->id,
            'label' => ($variation->product?->name ?? 'Produk') . ' — ' . ($variation->isDefault() ? 'Utama' : ($variation->name ?: 'Varian')) . ' (stok ' . $variation->stock_available . ')',
        ])->values();
        $variationPreviews = $allVariations->mapWithKeys(fn (ProductVariation $variation) => [
            $variation->id => [
                'name' => $variation->product?->name ?? 'Produk',
                'variation' => $variation->isDefault() ? 'Utama' : ($variation->name ?: 'Varian'),
                'sku' => $variation->sku ?: ($variation->product?->sku ?: ($variation->product?->external_item_id ?: '—')),
                'image_url' => $variation->image_url ?: $variation->product?->image_url,
                'hpp' => (float) $variation->cost_price,
                'price' => (float) $variation->price,
                'stock' => (int) $variation->stock_available,
                'shop' => $variation->shop?->name ?? '—',
                'channel' => $variation->shop?->marketplace?->name ?? '—',
            ],
        ])->all();
        $variationIds = $allVariations->pluck('id')->all();

        $movementsByVariation = StockMovement::query()
            ->whereIn('variation_id', $variationIds)
            ->get()
            ->groupBy('variation_id');

        $manualSalesTotal = 0.0;

        $reportRows = $allVariations->map(function (ProductVariation $variation) use ($movementsByVariation, &$manualSalesTotal) {
            $movements = $movementsByVariation->get($variation->id, collect());
            $incoming = $movements->where('type', StockMovement::TYPE_IN);
            $outgoing = $movements->where('type', StockMovement::TYPE_OUT);

            $stock = (int) $variation->stock_available;
            $inQty = (int) $incoming->sum('quantity');
            $outQty = (int) $outgoing->sum('quantity');
            $hpp = (float) $variation->cost_price;
            $price = (float) $variation->price;

            $purchaseTotal = (float) $incoming->sum(function (StockMovement $movement) use ($hpp) {
                $unitCost = (float) ($movement->unit_cost ?? 0);
                if ($unitCost <= 0) {
                    $unitCost = $hpp;
                }
                $total = (float) ($movement->total_amount ?? 0);

                return $total > 0 ? $total : (float) $movement->quantity * $unitCost;
            });

            $salesTotal = (float) $outgoing->sum(function (StockMovement $movement) use ($price) {
                $unitPrice = (float) ($movement->unit_price ?? 0);
                if ($unitPrice <= 0) {
                    $unitPrice = $price;
                }
                $total = (float) ($movement->total_amount ?? 0);

                return $total > 0 ? $total : (float) $movement->quantity * $unitPrice;
            });

            $manualSalesTotal += (float) $outgoing
                ->where('source', '!=', 'order')
                ->sum(function (StockMovement $movement) use ($price) {
                    $unitPrice = (float) ($movement->unit_price ?? 0);
                    if ($unitPrice <= 0) {
                        $unitPrice = $price;
                    }
                    $total = (float) ($movement->total_amount ?? 0);

                    return $total > 0 ? $total : (float) $movement->quantity * $unitPrice;
                });

            $cogsTotal = (float) $outgoing->sum(function (StockMovement $movement) use ($hpp) {
                $unitCost = (float) ($movement->unit_cost ?? 0);
                if ($unitCost <= 0) {
                    $unitCost = $hpp;
                }

                return $unitCost * (int) $movement->quantity;
            });

            return [
                'variation' => $variation,
                'product' => $variation->product,
                'code' => $variation->sku ?: ($variation->product?->sku ?: $variation->product?->external_item_id ?: '—'),
                'name' => $variation->product?->name ?? 'Produk',
                'part' => $variation->isDefault() ? 'Utama' : ($variation->name ?: 'Varian'),
                'hpp' => $hpp,
                'price' => $price,
                'margin' => $price - $hpp,
                'opening' => $stock - $inQty + $outQty,
                'incoming' => $inQty,
                'outgoing' => $outQty,
                'ending' => $stock,
                'po' => (int) $variation->stock_po,
                'purchase_total' => $purchaseTotal,
                'sales_total' => $salesTotal,
                'profit_total' => $salesTotal - $cogsTotal,
            ];
        });

        $movementType = $filters['tab'] === 'masuk' ? StockMovement::TYPE_IN : ($filters['tab'] === 'keluar' ? StockMovement::TYPE_OUT : null);

        $movements = null;
        if ($movementType !== null) {
            $movements = StockMovement::query()
                ->with(['variation:id,name,sku,image_url,product_id', 'product:id,name,sku,image_url,external_item_id', 'shop:id,name'])
                ->where('user_id', $user->id)
                ->whereIn('variation_id', $variationIds)
                ->where('type', $movementType)
                ->orderByDesc('occurred_at')
                ->orderByDesc('id')
                ->paginate(50)
                ->withQueryString();
        }

        $allMovementQuery = StockMovement::query()
            ->where('user_id', $user->id)
            ->whereIn('variation_id', $variationIds);

        $orderSales = (float) Order::query()
            ->where('user_id', $user->id)
            ->when($shopIds !== [], fn (Builder $q) => $q->whereIn('shop_id', $shopIds), fn (Builder $q) => $q->whereRaw('1 = 0'))
            ->whereIn('status_group', OrderStatus::SALES_GROUPS)
            ->sum('total_amount');

        $totalPurchase = (float) $reportRows->sum('purchase_total');
        $totalSales = $orderSales + $manualSalesTotal;

        $summary = [
            'total_stock' => $allVariations->sum('stock_available'),
            'total_po' => $allVariations->sum('stock_po'),
            'total_in' => (int) (clone $allMovementQuery)->where('type', StockMovement::TYPE_IN)->sum('quantity'),
            'total_out' => (int) (clone $allMovementQuery)->where('type', StockMovement::TYPE_OUT)->sum('quantity'),
            'total_value' => (float) $allVariations->sum(fn (ProductVariation $variation) => (float) $variation->stock_available * (float) $variation->cost_price),
            'total_sales' => $totalSales,
            'total_purchase' => $totalPurchase,
            'total_profit' => $totalSales - $totalPurchase,
        ];

        $initialVariationId = (int) $request->query('variation', $variationOptions->first()['id'] ?? 0);
        $initialMovement = in_array($request->query('movement'), [StockMovement::TYPE_IN, StockMovement::TYPE_OUT], true) ? (string) $request->query('movement') : '';

        $channelOptions = StockMovement::query()
            ->where('user_id', $user->id)
            ->whereNotNull('channel')
            ->where('channel', '!=', '')
            ->distinct()
            ->orderBy('channel')
            ->pluck('channel')
            ->all();
        $channelOptions = array_values(array_unique(array_merge($channelOptions, ['Shopee', 'TikTok', 'Manual', 'Supplier'])));

        $view = in_array($filters['tab'], ['masuk', 'keluar'], true) ? 'stock.movement' : 'stock.index';

        return view($view, [
            'reportRows' => $reportRows,
            'variationOptions' => $variationOptions,
            'variationPreviews' => $variationPreviews,
            'initialVariationId' => $initialVariationId,
            'initialMovement' => $initialMovement,
            'channelOptions' => $channelOptions,
            'movements' => $movements,
            'stockVariations' => $allVariations,
            'filters' => $filters,
            'filtered' => $filters['q'] !== '' || $filters['status'] !== '',
            'summary' => $summary,
            'selectedShop' => $this->context->selectedShop($request),
            'contextShops' => $this->context->productShops($request),
            'shopIds' => $shopIds,
        ]);
    }

    public function updateCost(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'variation_id' => ['required', 'integer'],
            'cost_price' => ['required', 'numeric', 'min:0', 'max:999999999999'],
        ]);

        $variation = ProductVariation::query()
            ->whereKey($validated['variation_id'])
            ->whereHas('product', fn (Builder $q) => $q->where('user_id', $request->user()->id))
            ->firstOrFail();

        $variation->update(['cost_price' => round((float) $validated['cost_price'], 2)]);

        return back()->with('success', 'HPP produk berhasil diperbarui.');
    }

    public function destroyMovement(Request $request, int $movement): RedirectResponse
    {
        $stockMovement = StockMovement::query()
            ->whereKey($movement)
            ->whereHas('product', fn (Builder $q) => $q->where('user_id', $request->user()->id))
            ->firstOrFail();

        $this->stock->deleteMovement($stockMovement);

        return back()->with('success', 'Transaksi stok berhasil dihapus dan stok utama disesuaikan.');
    }

    public function updatePo(Request $request, ProductCatalogService $catalog): RedirectResponse
    {
        $validated = $request->validate([
            'variation_id' => ['required', 'integer'],
            'stock_po' => ['required', 'integer', 'min:0', 'max:1000000000'],
        ]);

        $variation = ProductVariation::query()
            ->whereKey($validated['variation_id'])
            ->whereHas('product', fn (Builder $q) => $q->where('user_id', $request->user()->id))
            ->with('product')
            ->firstOrFail();

        $catalog->updatePo($variation->product, [
            ['id' => $variation->id, 'stock_po' => (int) $validated['stock_po']],
        ]);

        return back()->with('success', 'Stok PO berhasil diperbarui.');
    }

    public function storeMovement(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'variation_id' => ['required', 'integer'],
            'type' => ['required', Rule::in([StockMovement::TYPE_IN, StockMovement::TYPE_OUT])],
            'quantity' => ['required', 'integer', 'min:1', 'max:100000000'],
            'unit_cost' => ['nullable', 'numeric', 'min:0'],
            'unit_price' => ['nullable', 'numeric', 'min:0'],
            'reference_no' => ['nullable', 'string', 'max:191'],
            'channel' => ['nullable', 'string', 'max:40'],
            'note' => ['nullable', 'string', 'max:500'],
            'occurred_at' => ['nullable', 'date'],
        ]);

        $userId = (int) $request->user()->id;

        $variation = ProductVariation::query()
            ->whereKey($validated['variation_id'])
            ->whereHas('product', fn (Builder $q) => $q->where('user_id', $userId))
            ->firstOrFail();

        $this->stock->record($variation, $validated);

        $label = $validated['type'] === StockMovement::TYPE_IN ? 'Barang masuk' : 'Barang keluar';

        return back()->with('success', $label.' berhasil dicatat. Stok utama sudah diperbarui.');
    }
}
