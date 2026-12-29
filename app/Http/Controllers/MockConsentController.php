<?php

namespace App\Http\Controllers;

use App\Http\Requests\MockConsentRequest;
use App\Models\Marketplace;
use App\Services\Marketplace\MarketplaceManager;
use App\Services\Marketplace\OAuthStateManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Halaman consent internal untuk mode simulasi. Alur tetap melewati state
 * OAuth dan callback yang sama seperti koneksi nyata, sehingga validasi state
 * tetap teruji — hanya saja tidak ada request ke Shopee/TikTok.
 */
class MockConsentController extends Controller
{
    public function show(Request $request, string $marketplace, OAuthStateManager $states, MarketplaceManager $manager): View|RedirectResponse
    {
        $model = Marketplace::query()->where('code', $marketplace)->firstOrFail();
        $rawState = $request->query('state');
        $pending = $states->findPending(is_string($rawState) ? $rawState : '', $request->user(), $model);

        if (! $pending || ! $pending->isMock()) {
            return redirect()->route('connections.index')->with('error', 'Sesi koneksi simulasi tidak valid atau sudah kedaluwarsa. Silakan ulangi proses koneksi.');
        }

        if (! $manager->isMockEnabled($model->code)) {
            return redirect()->route('connections.index')->with('error', 'Mode simulasi tidak diaktifkan untuk '.$manager->label($model->code).' di environment ini.');
        }

        return view('mock-consent', [
            'marketplace' => $model,
            'label' => $manager->label($model->code),
            'rawState' => $rawState,
            'expiresAt' => $pending->expires_at,
            'catalog' => $manager->catalog($model->code),
            'accountName' => $manager->mockAccountName($model->code),
        ]);
    }

    public function submit(MockConsentRequest $request, string $marketplace, OAuthStateManager $states): RedirectResponse
    {
        $model = Marketplace::query()->where('code', $marketplace)->firstOrFail();
        $validated = $request->validated();

        $pending = $states->findPending($validated['state'], $request->user(), $model);

        if (! $pending || ! $pending->isMock()) {
            return redirect()->route('connections.index')->with('error', 'Sesi koneksi simulasi tidak valid atau sudah kedaluwarsa. Silakan ulangi proses koneksi.');
        }

        $states->updatePayload($pending, [
            'mock_shops' => array_values($validated['shops']),
        ]);

        // Callback tetap dipanggil dengan state mentah yang sama; di sanalah
        // state dikonsumsi, token simulasi dibuat, dan koneksi disimpan.
        return redirect()->route('integrations.callback', [
            'marketplace' => $model->code,
            'state' => $validated['state'],
        ]);
    }
}
