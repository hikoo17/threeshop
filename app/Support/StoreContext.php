<?php

namespace App\Support;

use App\Models\Shop;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Konteks toko global (global store selector).
 *
 * Pilihan toko disimpan di session dan dapat dioverride lewat query `?shop=ID`
 * atau `?shop=all` pada halaman yang mendukung. Hanya toko aktif milik user
 * yang sedang login yang dapat dipilih.
 */
class StoreContext
{
    public const SESSION_KEY = 'tutax.shop_context';

    /**
     * Toko aktif milik user yang dapat dipilih pada selector.
     *
     * @return Collection<int, Shop>
     */
    public function activeShops(int $userId): Collection
    {
        return Shop::query()
            ->ownedBy($userId)
            ->where('status', '!=', Shop::STATUS_DISCONNECTED)
            ->with(['marketplace', 'connection.token'])
            ->orderBy('name')
            ->get();
    }

    /**
     * Mengembalikan ID toko terpilih (null = semua toko).
     */
    public function selectedShopId(Request $request): ?int
    {
        $userId = $request->user()?->id;

        if (! $userId) {
            return null;
        }

        $activeIds = Shop::query()
            ->ownedBy($userId)
            ->where('status', '!=', Shop::STATUS_DISCONNECTED)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $query = $request->query('shop');

        if (is_string($query) && $query !== '') {
            if ($query === 'all') {
                $request->session()->forget(self::SESSION_KEY);

                return null;
            }

            if (ctype_digit($query) && in_array((int) $query, $activeIds, true)) {
                $request->session()->put(self::SESSION_KEY, (int) $query);

                return (int) $query;
            }
        }

        $session = $request->session()->get(self::SESSION_KEY);

        if ($session !== null && in_array((int) $session, $activeIds, true)) {
            return (int) $session;
        }

        if ($session !== null) {
            $request->session()->forget(self::SESSION_KEY);
        }

        return null;
    }

    public function setSelectedShopId(Request $request, ?int $shopId): void
    {
        if ($shopId === null) {
            $request->session()->forget(self::SESSION_KEY);

            return;
        }

        $request->session()->put(self::SESSION_KEY, $shopId);
    }

    /**
     * Toko terpilih (model) atau null bila "Semua Toko".
     */
    public function selectedShop(Request $request): ?Shop
    {
        $userId = $request->user()?->id;

        if (! $userId) {
            return null;
        }

        $selectedId = $this->selectedShopId($request);

        if ($selectedId === null) {
            return null;
        }

        return $this->activeShops($userId)->firstWhere('id', $selectedId);
    }

    /**
     * ID toko yang datanya dipakai untuk modul commerce (hanya toko Shopee
     * nyata yang aktif; toko simulasi & TikTok Shop belum didukung).
     *
     * @return list<int>
     */
    public function commerceShopIds(Request $request): array
    {
        $userId = $request->user()?->id;

        if (! $userId) {
            return [];
        }

        $ids = Shop::query()
            ->ownedBy($userId)
            ->where('status', '!=', Shop::STATUS_DISCONNECTED)
            ->where('is_mock', false)
            ->orderBy('name')
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $selectedId = $this->selectedShopId($request);

        // Toko simulasi yang dipilih tidak punya data commerce; tampilkan
        // semua toko nyata (Shopee & TikTok Shop).
        if ($selectedId !== null && in_array($selectedId, $ids, true)) {
            return [$selectedId];
        }

        return $ids;
    }

    /**
     * ID toko yang dipakai untuk modul katalog produk & inventory: semua toko
     * nyata (Shopee maupun TikTok Shop), dibatasi ke toko terpilih bila toko
     * yang dipilih termasuk di dalamnya.
     *
     * @return list<int>
     */
    public function productShopIds(Request $request): array
    {
        $userId = $request->user()?->id;

        if (! $userId) {
            return [];
        }

        $ids = Shop::query()
            ->ownedBy($userId)
            ->where('status', '!=', Shop::STATUS_DISCONNECTED)
            ->where('is_mock', false)
            ->orderBy('name')
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $selectedId = $this->selectedShopId($request);

        if ($selectedId !== null && in_array($selectedId, $ids, true)) {
            return [$selectedId];
        }

        return $ids;
    }

    /**
     * @return Collection<int, Shop>
     */
    public function productShops(Request $request): Collection
    {
        $ids = $this->productShopIds($request);

        if ($ids === []) {
            return collect();
        }

        return Shop::query()->whereIn('id', $ids)->with('marketplace')->orderBy('name')->get();
    }

    /**
     * @return Collection<int, Shop>
     */
    public function commerceShops(Request $request): Collection
    {
        $ids = $this->commerceShopIds($request);

        if ($ids === []) {
            return collect();
        }

        return Shop::query()->whereIn('id', $ids)->with('marketplace')->orderBy('name')->get();
    }
}
