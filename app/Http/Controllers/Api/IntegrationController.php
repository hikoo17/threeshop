<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\RefreshConnectionRequest;
use App\Http\Resources\ConnectionResource;
use App\Http\Resources\ShopResource;
use App\Jobs\RefreshMarketplaceTokenJob;
use App\Models\Marketplace;
use App\Models\MarketplaceConnection;
use App\Models\Shop;
use App\Services\Marketplace\ConnectionManager;
use App\Services\Marketplace\MarketplaceManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class IntegrationController extends Controller
{
    /**
     * GET /api/integrations
     * Status integrasi marketplace milik user yang sedang login (tanpa secret).
     */
    public function index(Request $request, MarketplaceManager $manager): JsonResponse
    {
        $userId = $request->user()->id;
        $marketplaces = Marketplace::query()->whereIn('code', MarketplaceManager::SUPPORTED)->get()->keyBy('code');

        $connections = MarketplaceConnection::query()
            ->ownedBy($userId)
            ->where('status', '!=', MarketplaceConnection::STATUS_DISCONNECTED)
            ->with(['marketplace', 'token'])
            ->withCount(['shops as active_shops_count' => fn ($query) => $query->where('status', '!=', Shop::STATUS_DISCONNECTED)])
            ->orderBy('id')
            ->get()
            ->groupBy('marketplace_id');

        $data = collect(MarketplaceManager::SUPPORTED)
            ->map(function (string $code) use ($marketplaces, $connections, $manager, $request) {
                $marketplace = $marketplaces->get($code);
                $missing = $manager->missingConfiguration($code);
                $marketplaceConnections = $marketplace
                    ? $connections->get($marketplace->id, collect())
                    : collect();

                return [
                    'code' => $code,
                    'name' => $manager->label($code),
                    'active' => (bool) $marketplace?->is_active,
                    'configured' => $missing === [],
                    'missing_configuration' => $missing,
                    'mock_enabled' => $manager->isMockEnabled($code),
                    'connections' => $marketplaceConnections
                        ->map(fn (MarketplaceConnection $connection) => (new ConnectionResource($connection))->resolve($request))
                        ->values()
                        ->all(),
                ];
            })
            ->values()
            ->all();

        return response()->json(['data' => $data]);
    }

    /**
     * GET /api/integrations/{marketplace}/shops
     * Daftar toko aktif milik user untuk marketplace tertentu (dari database).
     */
    public function shops(Request $request, string $marketplace, MarketplaceManager $manager): JsonResponse
    {
        $model = Marketplace::query()->where('code', $marketplace)->firstOrFail();

        $shops = Shop::query()
            ->ownedBy($request->user()->id)
            ->where('marketplace_id', $model->id)
            ->where('status', '!=', Shop::STATUS_DISCONNECTED)
            ->with(['marketplace', 'connection.token'])
            ->orderBy('name')
            ->get();

        return response()->json([
            'marketplace' => [
                'code' => $model->code,
                'name' => $manager->label($model->code),
            ],
            'data' => ShopResource::collection($shops)->resolve($request),
            'meta' => [
                'total' => $shops->count(),
                'mock' => $shops->where('is_mock', true)->count(),
                'live' => $shops->where('is_mock', false)->count(),
            ],
        ]);
    }

    /**
     * POST /api/integrations/{marketplace}/refresh
     * Menjadwalkan RefreshMarketplaceTokenJob untuk koneksi aktif milik user.
     * Body opsional: connection_id (hanya koneksi itu).
     */
    public function refresh(RefreshConnectionRequest $request, string $marketplace, MarketplaceManager $manager): JsonResponse
    {
        $model = Marketplace::query()->where('code', $marketplace)->firstOrFail();
        $validated = $request->validated();
        $label = $manager->label($model->code);

        $query = MarketplaceConnection::query()
            ->ownedBy($request->user()->id)
            ->where('marketplace_id', $model->id)
            ->where('status', '!=', MarketplaceConnection::STATUS_DISCONNECTED);

        if (! empty($validated['connection_id'])) {
            $connection = (clone $query)->whereKey((int) $validated['connection_id'])->first();

            if (! $connection) {
                return response()->json([
                    'message' => 'Koneksi '.$label.' tidak ditemukan atau sudah terputus.',
                ], 404);
            }

            $connections = collect([$connection]);
        } else {
            $connections = $query->orderBy('id')->get();
        }

        if ($connections->isEmpty()) {
            return response()->json([
                'message' => 'Belum ada koneksi '.$label.' aktif untuk diperbarui tokennya.',
                'dispatched' => 0,
            ], 422);
        }

        foreach ($connections as $connection) {
            RefreshMarketplaceTokenJob::dispatch($connection->id, true);
        }

        return response()->json([
            'message' => 'Permintaan pembaruan token '.$label.' untuk '.$connections->count().' koneksi telah dijadwalkan.',
            'dispatched' => $connections->count(),
            'connection_ids' => $connections->pluck('id')->values()->all(),
        ], 202);
    }

    /**
     * DELETE /api/integrations/{marketplace}/{shop}
     * Disconnect LOKAL untuk satu toko milik user.
     */
    public function destroy(Request $request, string $marketplace, int $shop, ConnectionManager $manager): JsonResponse
    {
        $model = Marketplace::query()->where('code', $marketplace)->firstOrFail();

        $shopModel = Shop::query()
            ->ownedBy($request->user()->id)
            ->where('marketplace_id', $model->id)
            ->find($shop);

        if (! $shopModel) {
            return response()->json([
                'message' => 'Toko tidak ditemukan.',
            ], 404);
        }

        if ($shopModel->status === Shop::STATUS_DISCONNECTED) {
            return response()->json([
                'message' => 'Toko sudah dalam keadaan terputus.',
                'data' => (new ShopResource($shopModel->load(['marketplace', 'connection.token'])))->resolve($request),
            ]);
        }

        $manager->disconnectShop($shopModel, $request->user()->id);
        $shopModel->refresh()->load(['marketplace', 'connection.token']);

        return response()->json([
            'message' => 'Toko "'.$shopModel->name.'" berhasil diputuskan. Disconnect bersifat lokal; otorisasi di marketplace tidak dicabut otomatis.',
            'data' => (new ShopResource($shopModel))->resolve($request),
        ]);
    }
}
