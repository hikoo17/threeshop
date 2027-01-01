<?php

namespace App\Http\Controllers;

use App\Models\Marketplace;
use App\Models\Shipment;
use App\Services\Logistics\MapDataService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class LogisticsController extends Controller
{
    public function __construct(private readonly MapDataService $mapData) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $userId = (int) $user->id;

        $summary = $this->mapData->summary($userId);
        $mapData = $this->mapData->mapData($userId);
        $alerts = $this->mapData->alertsList($userId);
        $returns = $this->mapData->returnsList($userId);
        $lastSync = $this->mapData->lastSyncAt($userId);

        $marketplaces = Marketplace::query()
            ->whereIn('code', ['shopee', 'tiktok', 'lazada'])
            ->orderBy('id')
            ->get(['code', 'name'])
            ->map(fn ($m) => ['code' => $m->code, 'label' => $m->label()])
            ->values();

        $couriers = Shipment::query()
            ->ownedBy($userId)
            ->whereNotNull('carrier')
            ->where('carrier', '!=', '')
            ->distinct()
            ->orderBy('carrier')
            ->pluck('carrier')
            ->values();

        $mapConfig = [
            'tileMode' => (string) config('logistics.map.tile_mode', 'osm'),
            'maptilerKey' => (string) config('logistics.map.maptiler_key', ''),
            'osmTileUrl' => (string) config('logistics.map.osm_tile_url'),
            'center' => [(float) config('logistics.map.center_lng'), (float) config('logistics.map.center_lat')],
            'zoom' => (int) config('logistics.map.zoom'),
        ];

        return view('logistics.index', [
            'summary' => $summary,
            'mapData' => $mapData,
            'alerts' => $alerts,
            'returns' => $returns,
            'lastSync' => $lastSync,
            'marketplaces' => $marketplaces,
            'couriers' => $couriers,
            'mapConfig' => $mapConfig,
            'colors' => config('logistics.marker_colors'),
        ]);
    }
}
