<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\SyncAllShopsJob;
use App\Models\Shop;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SyncController extends Controller
{
    /**
     * POST /api/sync
     * Menjadwalkan sinkronisasi data seluruh toko Shopee nyata milik user.
     */
    public function store(Request $request): JsonResponse
    {
        $eligible = Shop::query()
            ->ownedBy($request->user()->id)
            ->where('status', '!=', Shop::STATUS_DISCONNECTED)
            ->where('is_mock', false)
            ->whereHas('marketplace', fn ($q) => $q->where('code', 'shopee'))
            ->count();

        if ($eligible === 0) {
            return response()->json([
                'message' => 'Belum ada toko Shopee nyata yang dapat disinkronkan.',
            ], 409);
        }

        SyncAllShopsJob::dispatch();

        return response()->json([
            'message' => 'Sinkronisasi data untuk '.$eligible.' toko Shopee nyata telah dijadwalkan.',
            'shops' => $eligible,
        ], 202);
    }
}
