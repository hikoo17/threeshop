<?php

namespace App\Http\Controllers;

use App\Models\Marketplace;
use App\Models\SyncLog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SyncLogController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();

        $filters = [
            'status' => (string) $request->query('status', ''),
            'marketplace' => (string) $request->query('marketplace', ''),
            'type' => (string) $request->query('type', ''),
            'q' => trim((string) $request->query('q', '')),
        ];

        $base = SyncLog::query()->ownedBy($user->id);

        $statusCounts = [
            'all' => (clone $base)->count(),
            SyncLog::STATUS_SUCCESS => (clone $base)->where('status', SyncLog::STATUS_SUCCESS)->count(),
            SyncLog::STATUS_INFO => (clone $base)->where('status', SyncLog::STATUS_INFO)->count(),
            SyncLog::STATUS_WARNING => (clone $base)->where('status', SyncLog::STATUS_WARNING)->count(),
            SyncLog::STATUS_ERROR => (clone $base)->where('status', SyncLog::STATUS_ERROR)->count(),
        ];

        $query = SyncLog::query()
            ->ownedBy($user->id)
            ->with(['marketplace', 'shop', 'connection']);

        if ($filters['status'] !== '' && array_key_exists($filters['status'], SyncLog::STATUS_LABELS)) {
            $query->where('status', $filters['status']);
        }

        if ($filters['marketplace'] !== '') {
            $query->whereHas('marketplace', fn (Builder $q) => $q->where('code', $filters['marketplace']));
        }

        if ($filters['type'] !== '' && array_key_exists($filters['type'], SyncLog::TYPE_LABELS)) {
            $query->where('type', $filters['type']);
        }

        if ($filters['q'] !== '') {
            $term = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $filters['q']).'%';
            $query->where(function (Builder $q) use ($term) {
                $q->where('message', 'like', $term)
                    ->orWhere('error_code', 'like', $term)
                    ->orWhere('request_id', 'like', $term);
            });
        }

        $logs = $query->latest('id')->paginate(20)->withQueryString();
        $marketplaceCodes = Marketplace::query()->pluck('code', 'id')->flip();

        return view('logs.index', [
            'logs' => $logs,
            'filters' => $filters,
            'statusCounts' => $statusCounts,
            'types' => SyncLog::TYPE_LABELS,
            'marketplaceCodes' => $marketplaceCodes,
            'filtered' => $filters['status'] !== '' || $filters['marketplace'] !== '' || $filters['type'] !== '' || $filters['q'] !== '',
        ]);
    }
}
