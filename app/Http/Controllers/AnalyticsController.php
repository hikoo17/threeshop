<?php

namespace App\Http\Controllers;

use App\Services\Shopee\ShopeeAnalyticsService;
use App\Services\Shopee\ShopeeInventoryService;
use App\Support\DateRange;
use App\Support\StoreContext;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AnalyticsController extends Controller
{
    public function __invoke(
        Request $request,
        StoreContext $context,
        ShopeeAnalyticsService $analytics,
        ShopeeInventoryService $inventory,
    ): View {
        $user = $request->user();
        $range = DateRange::fromRequest($request, '30d');
        $shopIds = $context->commerceShopIds($request);
        $threshold = $inventory->threshold($user->id);

        $overview = $analytics->overview($user->id, $shopIds, $range, $threshold);

        return view('analytics.index', [
            'range' => $range,
            'overview' => $overview,
            'daily' => $analytics->aggregate($overview['chart'], 'day'),
            'weekly' => $analytics->aggregate($overview['chart'], 'week'),
            'monthly' => $analytics->aggregate($overview['chart'], 'month'),
            'presets' => DateRange::PRESETS,
            'selectedShop' => $context->selectedShop($request),
            'shopIds' => $shopIds,
            'contextShops' => $context->commerceShops($request),
            'lowStockThreshold' => $threshold,
        ]);
    }
}
