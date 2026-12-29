<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ShopResource;
use App\Jobs\SyncMarketplaceShopsJob;
use App\Models\Marketplace;
use App\Models\Shop;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ShopController extends Controller
{
    /**
     * GET /api/shops
     * Query opsional: marketplace=shopee|tiktok, status=connected|needs_reauth|error|disconnected|all,
     * per_page=1..100. Default hanya toko aktif (bukan disconnected).
     */
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'marketplace' => ['nullable', 'string', Rule::in(\App\Services\Marketplace\MarketplaceManager::SUPPORTED)],
            'status' => ['nullable', 'string', Rule::in(['connected', 'needs_reauth', 'error', 'disconnected', 'all'])],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $userId = $request->user()->id;
        $marketplaceCode = $validated['marketplace'] ?? null;
        $status = $validated['status'] ?? null;
        $perPage = (int) ($validated['per_page'] ?? 30);

        $query = Shop::query()->ownedBy($userId);

        if ($marketplaceCode !== null) {
            $marketplaceId = Marketplace::query()->where('code', $marketplaceCode)->value('id');
            $query->where('marketplace_id', $marketplaceId ?? 0);
        }

        if ($status === null) {
            $query->where('status', '!=', Shop::STATUS_DISCONNECTED);
        } elseif ($status !== 'all') {
            $query->where('status', $status);
        }

        $paginator = $query
            ->with(['marketplace', 'connection.token'])
            ->orderBy('name')
            ->paginate($perPage);

        $summaryBase = Shop::query()->ownedBy($userId)->where('status', '!=', Shop::STATUS_DISCONNECTED);

        $summary = [
            'total' => (clone $summaryBase)->count(),
            'by_marketplace' => [
                'shopee' => (clone $summaryBase)->whereHas('marketplace', fn (Builder $q) => $q->where('code', 'shopee'))->count(),
                'tiktok' => (clone $summaryBase)->whereHas('marketplace', fn (Builder $q) => $q->where('code', 'tiktok'))->count(),
            ],
            'mock' => (clone $summaryBase)->where('is_mock', true)->count(),
            'live' => (clone $summaryBase)->where('is_mock', false)->count(),
            'needs_attention' => (clone $summaryBase)->whereIn('status', [Shop::STATUS_NEEDS_REAUTH, Shop::STATUS_ERROR])->count(),
        ];

        return response()->json([
            'data' => ShopResource::collection($paginator->items())->resolve($request),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'from' => $paginator->firstItem(),
                'to' => $paginator->lastItem(),
            ],
            'summary' => $summary,
        ]);
    }

    /**
     * POST /api/shops/{shop}/sync
     * Menjadwalkan sinkronisasi metadata untuk koneksi pemilik toko (milik user).
     */
    public function sync(Request $request, int $shop): JsonResponse
    {
        $shopModel = Shop::query()->ownedBy($request->user()->id)->find($shop);

        if (! $shopModel) {
            return response()->json(['message' => 'Toko tidak ditemukan.'], 404);
        }

        if ($shopModel->status === Shop::STATUS_DISCONNECTED) {
            return response()->json([
                'message' => 'Toko sudah terputus. Hubungkan ulang melalui Marketplace Connections untuk menyinkronkan.',
            ], 409);
        }

        $shopModel->loadMissing('marketplace');

        if (! $shopModel->supportsCommerceSync()) {
            return response()->json([
                'message' => $shopModel->commerceUnsupportedReason() ?? 'Sinkronisasi data commerce belum didukung untuk toko ini.',
                'shop_id' => $shopModel->id,
            ], 422);
        }

        \App\Jobs\SyncShopDataJob::dispatch($shopModel->id, $request->user()->id);

        return response()->json([
            'message' => 'Sinkronisasi data toko "'.$shopModel->name.'" telah dijadwalkan.',
            'shop_id' => $shopModel->id,
        ], 202);
    }
}
