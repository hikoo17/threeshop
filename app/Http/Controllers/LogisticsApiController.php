<?php

namespace App\Http\Controllers;

use App\Jobs\SyncLogisticsJob;
use App\Models\LogisticsAlert;
use App\Services\Logistics\MapDataService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LogisticsApiController extends Controller
{
    public function __construct(private readonly MapDataService $mapData) {}

    public function map(Request $request): JsonResponse
    {
        $userId = (int) $request->user()->id;

        $filters = [
            'status' => (string) $request->query('status', ''),
            'marketplace' => (string) $request->query('marketplace', ''),
            'carrier' => (string) $request->query('carrier', ''),
            'q' => (string) $request->query('q', ''),
        ];

        return response()->json([
            'data' => $this->mapData->mapData($userId, $filters),
            'summary' => $this->mapData->summary($userId),
            'last_sync_at' => $this->mapData->lastSyncAt($userId)?->toIso8601String(),
            'server_time' => now()->toIso8601String(),
        ]);
    }

    public function shipment(Request $request, int $shipment): JsonResponse
    {
        $detail = $this->mapData->shipmentDetail((int) $request->user()->id, $shipment);

        if ($detail === null) {
            return response()->json(['message' => 'Pengiriman tidak ditemukan.'], 404);
        }

        return response()->json(['data' => $detail]);
    }

    public function returns(Request $request): JsonResponse
    {
        return response()->json($this->mapData->returnsList((int) $request->user()->id));
    }

    public function alerts(Request $request): JsonResponse
    {
        return response()->json($this->mapData->alertsList((int) $request->user()->id));
    }

    public function ackAlert(Request $request, int $alert): JsonResponse
    {
        $alertModel = LogisticsAlert::query()
            ->ownedBy((int) $request->user()->id)
            ->find($alert);

        if (! $alertModel) {
            return response()->json(['message' => 'Alert tidak ditemukan.'], 404);
        }

        if ($alertModel->status === LogisticsAlert::STATUS_OPEN) {
            $alertModel->forceFill([
                'status' => LogisticsAlert::STATUS_ACKNOWLEDGED,
                'acknowledged_at' => now(),
            ])->save();
        }

        return response()->json(['data' => [
            'id' => $alertModel->id,
            'status' => $alertModel->status,
            'acknowledged_at' => $alertModel->acknowledged_at?->toIso8601String(),
        ]]);
    }

    public function sync(Request $request): JsonResponse
    {
        SyncLogisticsJob::dispatch((int) $request->user()->id);

        return response()->json([
            'message' => 'Sinkronisasi logistik dijadwalkan. Data akan diperbarui setelah queue worker selesai.',
        ], 202);
    }
}
