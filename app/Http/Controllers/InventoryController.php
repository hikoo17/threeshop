<?php

namespace App\Http\Controllers;

use App\Services\Shopee\ShopeeInventoryService;
use App\Support\StoreContext;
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
        $shopIds = $this->context->commerceShopIds($request);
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
            'contextShops' => $this->context->commerceShops($request),
            'filtered' => $filters['q'] !== '' || $filters['indicator'] !== '' || $filters['sort'] !== 'stock_asc',
        ]);
    }
}
