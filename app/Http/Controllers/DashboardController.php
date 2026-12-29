<?php

namespace App\Http\Controllers;

use App\Models\Marketplace;
use App\Models\MarketplaceConnection;
use App\Models\Shop;
use App\Models\SyncLog;
use App\Services\Marketplace\MarketplaceManager;
use App\Services\Shopee\ShopeeAnalyticsService;
use App\Services\Shopee\ShopeeInventoryService;
use App\Support\DateRange;
use App\Support\StoreContext;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(
        Request $request,
        MarketplaceManager $manager,
        StoreContext $context,
        ShopeeAnalyticsService $analytics,
        ShopeeInventoryService $inventory,
    ): View {
        $user = $request->user();
        $marketplaces = Marketplace::query()->orderBy('id')->get()->keyBy('code');

        $activeShops = Shop::query()
            ->ownedBy($user->id)
            ->where('status', '!=', Shop::STATUS_DISCONNECTED);

        $totalShops = (clone $activeShops)->count();
        $mockShops = (clone $activeShops)->where('is_mock', true)->count();

        $shopsByMarketplace = (clone $activeShops)
            ->join('marketplaces', 'marketplaces.id', '=', 'shops.marketplace_id')
            ->selectRaw('marketplaces.code as code, count(*) as total')
            ->groupBy('marketplaces.code')
            ->pluck('total', 'code');

        $connections = MarketplaceConnection::query()
            ->ownedBy($user->id)
            ->with(['marketplace', 'token'])
            ->withCount(['shops as active_shops_count' => fn ($query) => $query->where('status', '!=', Shop::STATUS_DISCONNECTED)])
            ->orderBy('id')
            ->get();

        $activeConnections = $connections
            ->where('status', '!=', MarketplaceConnection::STATUS_DISCONNECTED)
            ->values();

        $connectionStats = [
            'total' => $activeConnections->count(),
            'connected' => $activeConnections->where('status', MarketplaceConnection::STATUS_CONNECTED)->count(),
            'needs_reauth' => $activeConnections->where('status', MarketplaceConnection::STATUS_NEEDS_REAUTH)->count(),
            'error' => $activeConnections->where('status', MarketplaceConnection::STATUS_ERROR)->count(),
            'mock' => $activeConnections->where('is_mock', true)->count(),
            'live' => $activeConnections->where('is_mock', false)->count(),
        ];

        $tokenStats = ['valid' => 0, 'expiring_soon' => 0, 'expired' => 0, 'missing' => 0];

        foreach ($activeConnections as $connection) {
            $status = $connection->tokenStatus();
            $tokenStats[$status] = ($tokenStats[$status] ?? 0) + 1;
        }

        $attentionShops = Shop::query()
            ->ownedBy($user->id)
            ->where('status', '!=', Shop::STATUS_DISCONNECTED)
            ->whereIn('status', [Shop::STATUS_NEEDS_REAUTH, Shop::STATUS_ERROR])
            ->with('marketplace')
            ->latest('updated_at')
            ->limit(4)
            ->get();

        $errorConnections = $activeConnections
            ->filter(fn (MarketplaceConnection $connection) => $connection->status !== MarketplaceConnection::STATUS_CONNECTED || filled($connection->last_error))
            ->values();

        $lastSyncRaw = Shop::query()
            ->ownedBy($user->id)
            ->where('status', '!=', Shop::STATUS_DISCONNECTED)
            ->max('last_synced_at');

        $lastSync = $lastSyncRaw
            ? Carbon::parse($lastSyncRaw)
            : $activeConnections->pluck('last_synced_at')->filter()->max();

        $recentLogs = SyncLog::query()
            ->ownedBy($user->id)
            ->with(['marketplace', 'shop'])
            ->latest('id')
            ->limit(6)
            ->get();

        $marketplaceCards = collect(MarketplaceManager::SUPPORTED)
            ->map(function (string $code) use ($marketplaces, $activeConnections, $manager, $shopsByMarketplace) {
                $marketplace = $marketplaces->get($code);
                $missing = $manager->missingConfiguration($code);
                $mockEnabled = $manager->isMockEnabled($code);
                $codeConnections = $activeConnections->where('marketplace_id', $marketplace?->id);

                return [
                    'code' => $code,
                    'label' => $manager->label($code),
                    'environment' => $marketplace?->is_active ?? false,
                    'ready' => $missing === [],
                    'missing' => $missing,
                    'mock_enabled' => $mockEnabled,
                    'can_connect' => (bool) $marketplace?->is_active && ($missing === [] || $mockEnabled),
                    'connections_count' => $codeConnections->count(),
                    'shops_count' => (int) ($shopsByMarketplace[$code] ?? 0),
                    'attention_count' => $codeConnections
                        ->filter(fn (MarketplaceConnection $connection) => $connection->status !== MarketplaceConnection::STATUS_CONNECTED)
                        ->count(),
                ];
            })
            ->values();

        // ------------------------------------------------------------------
        // Data commerce (snapshot hasil sinkronisasi Shopee)
        // ------------------------------------------------------------------
        $range = DateRange::fromRequest($request, '30d');
        $shopIds = $context->commerceShopIds($request);
        $selectedShop = $context->selectedShop($request);
        $lowStockThreshold = $inventory->threshold($user->id);

        $commerce = $analytics->overview($user->id, $shopIds, $range, $lowStockThreshold);
        $daily = $analytics->aggregate($commerce['chart'], 'day');

        $activeIds = $context->activeShops($user->id)->pluck('id')->all();
        $excludedMock = Shop::query()->ownedBy($user->id)->where('status', '!=', Shop::STATUS_DISCONNECTED)->where('is_mock', true)->whereIn('id', $activeIds)->count();
        $excludedOther = Shop::query()->ownedBy($user->id)->where('status', '!=', Shop::STATUS_DISCONNECTED)->where('is_mock', false)->where('marketplace_id', '!=', $marketplaces->get('shopee')?->id)->count();

        $commerceLastSync = $shopIds !== []
            ? Shop::query()->whereIn('id', $shopIds)->max('last_synced_at')
            : null;

        return view('dashboard', [
            // Koneksi & toko (dipertahankan dari modul sebelumnya)
            'totalShops' => $totalShops,
            'mockShops' => $mockShops,
            'shopsByMarketplace' => $shopsByMarketplace,
            'connectionStats' => $connectionStats,
            'tokenStats' => $tokenStats,
            'attentionShops' => $attentionShops,
            'errorConnections' => $errorConnections,
            'lastSync' => $lastSync,
            'recentLogs' => $recentLogs,
            'marketplaceCards' => $marketplaceCards,
            'hasAnyConnection' => $connections->isNotEmpty(),

            // Commerce
            'range' => $range,
            'commerce' => $commerce,
            'daily' => $daily,
            'selectedShop' => $selectedShop,
            'commerceShopIds' => $shopIds,
            'lowStockThreshold' => $lowStockThreshold,
            'excludedMock' => $excludedMock,
            'excludedOther' => $excludedOther,
            'commerceLastSync' => $commerceLastSync ? Carbon::parse($commerceLastSync) : null,
        ]);
    }
}
