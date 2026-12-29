<?php

namespace App\Http\Controllers;

use App\Models\Shop;
use App\Support\StoreContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Mengubah toko aktif pada global store selector (disimpan di session).
 */
class StoreContextController extends Controller
{
    public function __invoke(Request $request, StoreContext $context): RedirectResponse
    {
        $validated = $request->validate([
            'shop_id' => ['required', 'string', 'max:32'],
            'redirect' => ['nullable', 'string', 'max:2048'],
        ]);

        $userId = $request->user()->id;
        $value = (string) $validated['shop_id'];
        $target = null;

        if ($value === 'all') {
            $context->setSelectedShopId($request, null);
            $target = null;
        } elseif (ctype_digit($value)) {
            $shop = Shop::query()
                ->ownedBy($userId)
                ->where('status', '!=', Shop::STATUS_DISCONNECTED)
                ->find((int) $value);

            if (! $shop) {
                return back()->with('error', 'Toko yang dipilih tidak ditemukan atau sudah terputus.');
            }

            $context->setSelectedShopId($request, $shop->id);
            $target = $shop;
        } else {
            return back()->with('error', 'Pilihan toko tidak valid.');
        }

        $redirect = (string) ($validated['redirect'] ?? '');
        $base = rtrim(url('/'), '/');

        $isInternal = $redirect !== '' && (
            $redirect === $base
            || str_starts_with($redirect, $base.'/')
            || str_starts_with($redirect, $base.'?')
        );

        $url = $isInternal ? $redirect : route('dashboard');

        // Hapus parameter `shop` lama dari URL agar tidak menimpa pilihan baru.
        $url = $this->stripShopQuery($url);

        $message = $target
            ? 'Konteks toko diubah ke "'.$target->name.'".'
            : 'Konteks toko diubah ke Semua Toko.';

        return redirect()->to($url)->with('success', $message);
    }

    private function stripShopQuery(string $url): string
    {
        $parts = parse_url($url);

        if (! is_array($parts) || empty($parts['query'])) {
            return $url;
        }

        parse_str($parts['query'], $query);
        unset($query['shop']);

        $base = ($parts['scheme'] ?? 'http').'://'.($parts['host'] ?? 'localhost')
            .(isset($parts['port']) ? ':'.$parts['port'] : '')
            .($parts['path'] ?? '');

        return $query !== [] ? $base.'?'.http_build_query($query) : $base;
    }
}
