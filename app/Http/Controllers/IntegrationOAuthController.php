<?php

namespace App\Http\Controllers;

use App\Models\Marketplace;
use App\Services\Marketplace\ConnectionManager;
use App\Services\Marketplace\MarketplaceApiException;
use App\Services\Marketplace\MarketplaceManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class IntegrationOAuthController extends Controller
{
    /**
     * GET /integrations/{marketplace}/connect?mock=1
     * Membuat state OAuth baru lalu mengarahkan ke halaman otorisasi.
     */
    public function connect(Request $request, string $marketplace, ConnectionManager $manager): RedirectResponse
    {
        $model = Marketplace::query()->where('code', $marketplace)->firstOrFail();

        try {
            $url = $manager->begin($request->user(), $model, $request->boolean('mock'));
        } catch (MarketplaceApiException $e) {
            return redirect()->route('connections.index')->with('error', $e->getMessage());
        }

        return redirect()->away($url);
    }

    /**
     * GET /integrations/{marketplace}/callback?code=..&state=..
     * Publik (tanpa auth) karena berasal dari redirect marketplace; identitas
     * user diambil dari state yang tersimpan di server dan sudah divalidasi.
     */
    public function callback(Request $request, string $marketplace, ConnectionManager $manager, MarketplaceManager $marketplaces): RedirectResponse
    {
        $model = Marketplace::query()->where('code', $marketplace)->firstOrFail();

        $state = $request->query('state');
        $params = [];

        foreach ($request->query() as $key => $value) {
            if (is_string($key) && (is_scalar($value) || $value === null)) {
                $params[$key] = $value;
            }
        }

        try {
            $result = $manager->complete($model->code, is_string($state) ? $state : '', $params, $request->user());
        } catch (MarketplaceApiException $e) {
            return $this->redirectTarget($request)->with('error', $e->getMessage());
        }

        $label = $marketplaces->label($model->code);
        $count = $result['shops']->count();

        $message = $result['is_mock']
            ? 'Koneksi simulasi '.$label.' aktif untuk '.$count.' toko. Ini BUKAN koneksi nyata — seluruh data bersifat fiktif untuk pengembangan.'
            : 'Koneksi '.$label.' berhasil. '.$count.' toko kini tersedia di dashboard Anda.';

        $target = $this->redirectTarget($request);

        return $target->with($request->user() ? 'success' : 'status', $message);
    }

    private function redirectTarget(Request $request): RedirectResponse
    {
        return $request->user()
            ? redirect()->route('connections.index')
            : redirect()->route('login');
    }
}
