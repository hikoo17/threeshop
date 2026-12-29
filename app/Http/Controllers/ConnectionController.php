<?php

namespace App\Http\Controllers;

use App\Models\Marketplace;
use App\Models\MarketplaceConnection;
use App\Models\SyncLog;
use App\Services\Marketplace\MarketplaceManager;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ConnectionController extends Controller
{
    public function index(Request $request, MarketplaceManager $manager): View
    {
        $user = $request->user();
        $marketplaces = Marketplace::query()->orderBy('id')->get()->keyBy('code');

        $connections = MarketplaceConnection::query()
            ->ownedBy($user->id)
            ->with(['marketplace', 'token'])
            ->withCount(['shops as active_shops_count' => fn ($query) => $query->where('status', '!=', \App\Models\Shop::STATUS_DISCONNECTED)])
            ->orderBy('id')
            ->get();

        $activeConnections = $connections
            ->where('status', '!=', MarketplaceConnection::STATUS_DISCONNECTED)
            ->values();

        $cards = collect(MarketplaceManager::SUPPORTED)
            ->map(function (string $code) use ($marketplaces, $activeConnections, $manager) {
                $marketplace = $marketplaces->get($code);
                $missing = $manager->missingConfiguration($code);
                $mockEnabled = $manager->isMockEnabled($code);
                $codeConnections = $activeConnections->where('marketplace_id', $marketplace?->id)->values();

                return [
                    'code' => $code,
                    'label' => $manager->label($code),
                    'marketplace' => $marketplace,
                    'ready' => $missing === [],
                    'missing' => $missing,
                    'mock_enabled' => $mockEnabled,
                    'can_connect' => (bool) $marketplace?->is_active && ($missing === [] || $mockEnabled),
                    'connections' => $codeConnections,
                    'shops_count' => (int) $codeConnections->sum('active_shops_count'),
                ];
            })
            ->values();

        $mockConnections = $activeConnections->where('is_mock', true)->values();
        $liveConnections = $activeConnections->where('is_mock', false)->values();

        $recentIssues = SyncLog::query()
            ->ownedBy($user->id)
            ->whereIn('status', [SyncLog::STATUS_ERROR, SyncLog::STATUS_WARNING])
            ->with('marketplace')
            ->latest('id')
            ->limit(5)
            ->get();

        return view('connections.index', [
            'cards' => $cards,
            'mockConnections' => $mockConnections,
            'liveConnections' => $liveConnections,
            'recentIssues' => $recentIssues,
            'hasDatabaseMarketplaces' => $marketplaces->isNotEmpty(),
        ]);
    }
}
