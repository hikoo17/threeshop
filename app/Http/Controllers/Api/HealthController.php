<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Throwable;

class HealthController extends Controller
{
    /**
     * GET /api/health — publik, tanpa data sensitif.
     */
    public function __invoke(): JsonResponse
    {
        $databaseOk = true;

        try {
            DB::select('select 1');
        } catch (Throwable) {
            $databaseOk = false;
        }

        return response()->json([
            'status' => $databaseOk ? 'ok' : 'degraded',
            'service' => 'tutax-commerce',
            'app' => config('app.name'),
            'environment' => app()->environment(),
            'checks' => [
                'database' => [
                    'status' => $databaseOk ? 'ok' : 'error',
                    'connection' => DB::connection()->getDriverName(),
                ],
            ],
            'time' => now()->toIso8601String(),
        ], $databaseOk ? 200 : 503);
    }
}
