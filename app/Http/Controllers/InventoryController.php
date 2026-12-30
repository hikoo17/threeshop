<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateVariationStockRequest;
use App\Models\ProductVariation;
use App\Services\Product\ProductCatalogService;
use App\Services\Shopee\ShopeeInventoryService;
use App\Services\Shopee\ShopeeProductPublisher;
use App\Support\StoreContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class InventoryController extends Controller
{
    public function __construct(
        private readonly StoreContext $context,
        private readonly ShopeeInventoryService $inventory,
    ) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $shopIds = $this->context->productShopIds($request);
        $threshold = $this->inventory->threshold($user->id);

        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'indicator' => (string) $request->query('indicator', $request->query('stock', '')),
            'sort' => (string) $request->query('sort', 'stock_asc'),
        ];

        if (! array_key_exists($filters['indicator'], ShopeeInventoryService::INDICATOR_LABELS)) {
            $filters['indicator'] = '';
        }

        if (! in_array($filters['sort'], ['stock_asc', 'stock_desc', 'name_asc', 'updated_desc'], true)) {
            $filters['sort'] = 'stock_asc';
        }

        $summary = $this->inventory->summary($user->id, $shopIds, $threshold);
        $variations = $this->inventory->variations($user->id, $shopIds, $filters, $threshold, 20);

        return view('inventory.index', [
            'variations' => $variations,
            'summary' => $summary,
            'filters' => $filters,
            'threshold' => $threshold,
            'indicatorLabels' => ShopeeInventoryService::INDICATOR_LABELS,
            'shopIds' => $shopIds,
            'selectedShop' => $this->context->selectedShop($request),
            'contextShops' => $this->context->productShops($request),
            'filtered' => $filters['q'] !== '' || $filters['indicator'] !== '' || $filters['sort'] !== 'stock_asc',
        ]);
    }

    public function updateStock(UpdateVariationStockRequest $request, int $variation, ProductCatalogService $catalog): RedirectResponse
    {
        $userId = (int) $request->user()->id;

        $variationModel = ProductVariation::query()
            ->whereKey($variation)
            ->whereHas('product', fn (Builder $q) => $q
                ->where('user_id', $userId)
                ->whereHas('shop', fn (Builder $s) => $s
                    ->where('user_id', $userId)
                    ->where('is_mock', false)))
            ->firstOrFail();

        $validated = $request->validated();
        $catalog->updateStock(
            $variationModel,
            (int) $validated['stock_available'],
            (int) $validated['stock_po'],
        );

        try {
            app(ShopeeProductPublisher::class)->pushStock($variationModel->refresh()->product);
        } catch (\Throwable) {
            // Stok lokal tetap tersimpan walaupun Shopee sedang tidak dapat dihubungi.
        }

        return back()->with('success', 'Stok berhasil diperbarui.');
    }
}
