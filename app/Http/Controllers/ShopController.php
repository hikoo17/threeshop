<?php

namespace App\Http\Controllers;

use App\Jobs\SyncShopDataJob;
use App\Models\Marketplace;
use App\Models\MarketplaceConnection;
use App\Models\Shop;
use App\Services\Marketplace\ConnectionManager;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ShopController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $marketplaceCodes = Marketplace::query()->pluck('code', 'id');

        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'marketplace' => (string) $request->query('marketplace', ''),
            'status' => (string) $request->query('status', ''),
            'type' => (string) $request->query('type', ''),
        ];

        $base = Shop::query()->ownedBy($user->id);

        $counts = [
            'active' => (clone $base)->where('status', '!=', Shop::STATUS_DISCONNECTED)->count(),
            'attention' => (clone $base)->whereIn('status', [Shop::STATUS_NEEDS_REAUTH, Shop::STATUS_ERROR])->count(),
            'mock' => (clone $base)->where('status', '!=', Shop::STATUS_DISCONNECTED)->where('is_mock', true)->count(),
            'live' => (clone $base)->where('status', '!=', Shop::STATUS_DISCONNECTED)->where('is_mock', false)->count(),
        ];

        $query = Shop::query()
            ->ownedBy($user->id)
            ->with(['marketplace', 'connection.token']);

        if ($filters['status'] === '') {
            $query->where('status', '!=', Shop::STATUS_DISCONNECTED);
        } elseif ($filters['status'] === 'all') {
            // semua status, termasuk yang sudah terputus
        } else {
            $query->where('status', $filters['status']);
        }

        if ($filters['marketplace'] !== '') {
            $query->whereHas('marketplace', fn (Builder $q) => $q->where('code', $filters['marketplace']));
        }

        if ($filters['type'] === 'mock') {
            $query->where('is_mock', true);
        } elseif ($filters['type'] === 'live') {
            $query->where('is_mock', false);
        }

        if ($filters['q'] !== '') {
            $term = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $filters['q']).'%';
            $query->where(function (Builder $q) use ($term) {
                $q->where('name', 'like', $term)
                    ->orWhere('code', 'like', $term)
                    ->orWhere('external_shop_id', 'like', $term)
                    ->orWhere('region', 'like', $term);
            });
        }

        $shops = $query
            ->orderByRaw("CASE WHEN status = 'needs_reauth' THEN 0 WHEN status = 'error' THEN 1 WHEN status = 'connected' THEN 2 ELSE 3 END")
            ->orderBy('name')
            ->paginate(12)
            ->withQueryString();

        return view('shops.index', [
            'shops' => $shops,
            'filters' => $filters,
            'counts' => $counts,
            'marketplaceCodes' => $marketplaceCodes->flip(),
            'filtered' => $filters['q'] !== '' || $filters['marketplace'] !== '' || $filters['status'] !== '' || $filters['type'] !== '',
        ]);
    }

    public function show(Request $request, int $shop): View
    {
        $shopModel = Shop::query()
            ->ownedBy($request->user()->id)
            ->with(['marketplace', 'connection.token', 'connection.marketplace'])
            ->findOrFail($shop);

        $connection = $shopModel->connection;
        $siblingShops = $connection
            ? $connection->shops()
                ->where('id', '!=', $shopModel->id)
                ->where('status', '!=', Shop::STATUS_DISCONNECTED)
                ->orderBy('name')
                ->get()
            : collect();

        $logs = $shopModel->syncLogs()
            ->with(['marketplace', 'connection'])
            ->latest('id')
            ->limit(12)
            ->get();

        return view('shops.show', [
            'shop' => $shopModel,
            'tokenStatus' => $shopModel->tokenStatus(),
            'tokenExpiresAt' => $shopModel->tokenExpiresAt(),
            'siblingShops' => $siblingShops,
            'logs' => $logs,
        ]);
    }

    public function sync(Request $request, int $shop): RedirectResponse
    {
        $shopModel = Shop::query()->ownedBy($request->user()->id)->findOrFail($shop);

        if ($shopModel->status === Shop::STATUS_DISCONNECTED) {
            return back()->with('error', 'Toko sudah terputus. Hubungkan ulang melalui Marketplace Connections untuk menyinkronkan.');
        }

        $shopModel->loadMissing('marketplace');

        if ($shopModel->supportsCommerceSync()) {
            SyncShopDataJob::dispatch($shopModel->id, $request->user()->id);

            return back()->with('success', 'Sinkronisasi data toko "'.$shopModel->name.'" telah dijadwalkan. Muat ulang halaman beberapa saat lagi untuk melihat hasilnya.');
        }

        if (! $shopModel->is_mock && $shopModel->marketplace?->code === Marketplace::CODE_TIKTOK) {
            \App\Jobs\SyncTikTokDataJob::dispatch($shopModel->id, $request->user()->id);

            return back()->with('success', 'Sinkronisasi data toko TikTok Shop "'.$shopModel->name.'" telah dijadwalkan. Muat ulang halaman beberapa saat lagi untuk melihat hasilnya.');
        }

        if ($shopModel->marketplace_connection_id) {
            \App\Jobs\SyncMarketplaceShopsJob::dispatch($shopModel->marketplace_connection_id);
        }

        return back()->with('warning', ($shopModel->commerceUnsupportedReason() ?? 'Sinkronisasi data commerce belum didukung untuk toko ini.').' Metadata toko tetap dijadwalkan untuk diperbarui.');
    }

    public function destroy(Request $request, int $shop, ConnectionManager $manager): RedirectResponse
    {
        $shopModel = Shop::query()->ownedBy($request->user()->id)->findOrFail($shop);

        if ($shopModel->status === Shop::STATUS_DISCONNECTED) {
            return redirect()->route('shops.index')->with('success', 'Toko "'.$shopModel->name.'" sudah dalam keadaan terputus.');
        }

        $manager->disconnectShop($shopModel, $request->user()->id);

        return redirect()->route('shops.index')->with('success', 'Toko "'.$shopModel->name.'" diputuskan dari Tutax Commerce. Disconnect bersifat lokal: otorisasi di marketplace tidak dicabut otomatis dan data riwayat tetap tersimpan.');
    }
}
