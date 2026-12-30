<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreProductRequest;
use App\Http\Requests\UpdateProductPoRequest;
use App\Http\Requests\UpdateProductRequest;
use App\Models\Product;
use App\Models\ProductChannel;
use App\Models\Shop;
use App\Services\Product\ProductCatalogService;
use App\Services\Shopee\ShopeeProductPublisher;
use App\Support\StoreContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class ProductController extends Controller
{
    public function __construct(
        private readonly StoreContext $context,
        private readonly ProductCatalogService $catalog,
    ) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $shopIds = $this->context->productShopIds($request);
        $selectedShop = $this->context->selectedShop($request);

        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'status' => (string) $request->query('status', ''),
            'sort' => (string) $request->query('sort', 'name_asc'),
        ];

        if (! in_array($filters['status'], ['active', 'inactive'], true)) {
            $filters['status'] = '';
        }

        if (! in_array($filters['sort'], ['name_asc', 'updated_desc', 'newest', 'stock_asc', 'price_desc'], true)) {
            $filters['sort'] = 'name_asc';
        }

        $base = Product::query()
            ->ownedBy($user->id)
            ->when($shopIds === [], fn (Builder $q) => $q->whereRaw('1 = 0'), fn (Builder $q) => $q->whereIn('shop_id', $shopIds));

        $counts = [
            'total' => (clone $base)->count(),
            'active' => (clone $base)->where('status', Product::STATUS_ACTIVE)->count(),
            'inactive' => (clone $base)->where('status', Product::STATUS_INACTIVE)->count(),
            'stock' => (int) (clone $base)->sum('stock_available'),
            'stock_po' => (int) (clone $base)->sum('stock_po'),
        ];

        $query = (clone $base)
            ->with(['shop:id,name,external_shop_id,marketplace_id,is_mock,region,currency', 'shop.marketplace:id,code,name', 'variations:id,product_id,external_model_id,name,sku,stock_available,stock_po,price']);

        if ($filters['q'] !== '') {
            $term = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $filters['q']).'%';
            $query->where(function (Builder $q) use ($term) {
                $q->where('name', 'like', $term)
                    ->orWhere('sku', 'like', $term)
                    ->orWhere('external_item_id', 'like', $term)
                    ->orWhereHas('variations', fn (Builder $v) => $v->where('sku', 'like', $term)->orWhere('name', 'like', $term));
            });
        }

        if ($filters['status'] !== '') {
            $query->where('status', $filters['status']);
        }

        match ($filters['sort']) {
            'updated_desc' => $query->orderByDesc('item_updated_at')->orderBy('name'),
            'newest' => $query->orderByDesc('item_created_at')->orderBy('name'),
            'stock_asc' => $query->orderBy('stock_available')->orderBy('name'),
            'price_desc' => $query->orderByDesc('price')->orderBy('name'),
            default => $query->orderBy('name'),
        };

        $products = $query->paginate(15)->withQueryString();

        return view('products.index', [
            'products' => $products,
            'filters' => $filters,
            'counts' => $counts,
            'shopIds' => $shopIds,
            'selectedShop' => $selectedShop,
            'contextShops' => $this->context->productShops($request),
            'lowStockThreshold' => app(\App\Services\Shopee\ShopeeInventoryService::class)->threshold($user->id),
            'filtered' => $filters['q'] !== '' || $filters['status'] !== '',
        ]);
    }

    public function create(Request $request): View
    {
        $shops = $this->formShops((int) $request->user()->id);
        $selectedShop = $this->context->selectedShop($request);
        $defaultShopId = $selectedShop && $shops->contains('id', $selectedShop->id)
            ? $selectedShop->id
            : $shops->first()?->id;

        return view('products.form', [
            'product' => null,
            'shops' => $shops,
            'defaultShopId' => $defaultShopId,
            'channelOptions' => $this->channelOptions((int) $request->user()->id),
            'selectedChannels' => array_map('intval', (array) old('channels', [])),
        ]);
    }

    public function store(StoreProductRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $channelIds = array_values(array_filter(array_map('intval', (array) $request->input('channels', []))));
        $isChannelFlow = $request->boolean('channels_present');
        unset($data['channels']);

        if ($channelIds !== []) {
            $primaryShop = Shop::query()->with('marketplace')->whereIn('id', $channelIds)->get()
                ->sortBy(fn (Shop $shop) => $shop->marketplace?->code === 'shopee' ? 0 : 1)
                ->first();
            if ($primaryShop) {
                $data['shop_id'] = $primaryShop->id;
            }
        }

        if ($isChannelFlow && $channelIds === []) {
            $data['status'] = Product::STATUS_INACTIVE;
        }

        $product = $this->catalog->create($data);
        $product->loadMissing('shop.marketplace');

        $published = false;
        $warnings = [];

        if ($isChannelFlow) {
            [$published, $warnings] = $this->publishSelectedChannels($product, $channelIds, true);
        } elseif ($product->isLocal() && $product->shop?->supportsCommerceSync()) {
            try {
                app(ShopeeProductPublisher::class)->publish($product);
                $published = true;
            } catch (\Throwable $e) {
                $warnings[] = 'Produk tersimpan di web, tetapi gagal dikirim ke Shopee: '.$e->getMessage();
            }
        }

        $response = redirect()
            ->route('products.show', $product->id)
            ->with('success', $published
                ? 'Produk "'.$product->name.'" berhasil ditambahkan dan dikirim ke channel ecommerce.'
                : 'Produk "'.$product->name.'" berhasil ditambahkan sebagai draft.');

        return $warnings !== [] ? $response->with('warning', implode(' ', $warnings)) : $response;
    }

    public function publish(Request $request, int $product): RedirectResponse
    {
        $productModel = $this->findOwnedProduct((int) $request->user()->id, $product);

        try {
            app(ShopeeProductPublisher::class)->publish($productModel);

            return redirect()
                ->route('products.show', $productModel->id)
                ->with('success', 'Produk "'.$productModel->name.'" berhasil dikirim ke Shopee.');
        } catch (\Throwable $e) {
            return redirect()
                ->route('products.show', $productModel->id)
                ->with('error', 'Gagal mengirim produk ke Shopee: '.$e->getMessage());
        }
    }
    public function edit(Request $request, int $product): View
    {
        $productModel = $this->findOwnedProduct((int) $request->user()->id, $product);

        $productModel->loadMissing('channels');

        return view('products.form', [
            'product' => $productModel,
            'shops' => $this->formShops((int) $request->user()->id),
            'defaultShopId' => $productModel->shop_id,
            'channelOptions' => $this->channelOptions((int) $request->user()->id),
            'selectedChannels' => $productModel->channels->pluck('shop_id')->filter()->map(fn ($id) => (int) $id)->all(),
        ]);
    }

    public function update(UpdateProductRequest $request, int $product): RedirectResponse
    {
        $productModel = $this->findOwnedProduct((int) $request->user()->id, $product);
        $data = $request->validated();
        unset($data['channels']);
        $channelIds = array_values(array_filter(array_map('intval', (array) $request->input('channels', []))));
        $isChannelFlow = $request->boolean('channels_present');

        if ($isChannelFlow) {
            $data['status'] = $productModel->status;
        }

        $this->catalog->update($productModel, $data);
        $productModel->refresh()->loadMissing('shop.marketplace');

        $warning = null;

        if ($isChannelFlow) {
            [, $warnings] = $this->publishSelectedChannels($productModel, $channelIds, true);
            $warning = $warnings !== [] ? implode(' ', $warnings) : null;
        } elseif (! $productModel->isLocal() && $productModel->shop?->supportsCommerceSync()) {
            try {
                app(ShopeeProductPublisher::class)->update($productModel);
            } catch (\Throwable $e) {
                $warning = 'Perubahan tersimpan di web, tetapi gagal dikirim ke Shopee: '.$e->getMessage();
            }
        }
        $response = redirect()
            ->route('products.show', $productModel->id)
            ->with('success', 'Produk "'.$productModel->name.'" berhasil diperbarui.');

        return $warning !== null ? $response->with('warning', $warning) : $response;
    }

    public function updatePo(UpdateProductPoRequest $request, int $product): RedirectResponse
    {
        $productModel = $this->findOwnedProduct((int) $request->user()->id, $product);
        $this->catalog->updatePo($productModel, $request->validated('variants'));

        return redirect()
            ->route('products.index')
            ->with('success', 'Stok PO produk "'.$productModel->name.'" berhasil diperbarui.');
    }

    public function destroy(Request $request, int $product): RedirectResponse
    {
        $productModel = $this->findOwnedProduct((int) $request->user()->id, $product);
        $name = $productModel->name;
        $productModel->loadMissing('shop.marketplace');

        if (! $productModel->isLocal() && $productModel->shop?->supportsCommerceSync()) {
            try {
                app(ShopeeProductPublisher::class)->delete($productModel);
            } catch (\Throwable $e) {
                return redirect()
                    ->route('products.show', $productModel->id)
                    ->with('error', 'Gagal menghapus produk dari Shopee: '.$e->getMessage());
            }
        }

        $this->catalog->delete($productModel);

        return redirect()
            ->route('products.index')
            ->with('success', 'Produk "'.$name.'" berhasil dihapus.');
    }

    public function show(Request $request, int $product): View
    {
        $userId = (int) $request->user()->id;
        $productModel = $this->findOwnedProduct($userId, $product, true);
        $threshold = app(\App\Services\Shopee\ShopeeInventoryService::class)->threshold($userId);

        return view('products.show', [
            'product' => $productModel,
            'lowStockThreshold' => $threshold,
        ]);
    }

    /**
     * @return list<array{code:string,label:string,shops:list<array{id:int,name:string}>}>
     */
    private function channelOptions(int $userId): array
    {
        $shops = Shop::query()
            ->ownedBy($userId)
            ->where('is_mock', false)
            ->where('status', '!=', Shop::STATUS_DISCONNECTED)
            ->with('marketplace:id,code,name')
            ->orderBy('name')
            ->get()
            ->groupBy(fn (Shop $shop) => $shop->marketplace?->code);

        $options = [];

        foreach (['shopee' => 'Shopee', 'tiktok' => 'TikTok Shop', 'lazada' => 'Lazada'] as $code => $label) {
            $options[] = [
                'code' => $code,
                'label' => $label,
                'shops' => $shops->get($code, collect())
                    ->map(fn (Shop $shop) => ['id' => $shop->id, 'name' => $shop->name])
                    ->values()
                    ->all(),
            ];
        }

        return $options;
    }

    /**
     * @param  list<int>  $shopIds
     * @return array{0:bool,1:list<string>}
     */
    private function publishSelectedChannels(Product $product, array $shopIds, bool $isChannelFlow): array
    {
        $published = false;
        $warnings = [];
        $shops = Shop::query()->with('marketplace')->whereIn('id', $shopIds)->get();

        foreach ($shops as $shop) {
            $code = $shop->marketplace?->code ?: 'unknown';
            $channel = ProductChannel::query()->updateOrCreate(
                ['product_id' => $product->id, 'shop_id' => $shop->id],
                ['marketplace_id' => $shop->marketplace_id, 'channel_code' => $code, 'status' => ProductChannel::STATUS_PENDING, 'error' => null],
            );

            if ($code === 'shopee') {
                if ($shop->id !== $product->shop_id) {
                    $channel->update(['status' => ProductChannel::STATUS_FAILED, 'error' => 'Hanya satu toko Shopee yang didukung per produk.']);
                    $warnings[] = 'Channel Shopee tambahan belum didukung untuk produk ini.';

                    continue;
                }

                $previousStatus = $product->status;
                $product->forceFill(['status' => Product::STATUS_ACTIVE])->save();

                try {
                    if ($product->isLocal()) {
                        app(ShopeeProductPublisher::class)->publish($product);
                    } else {
                        app(ShopeeProductPublisher::class)->update($product);
                    }

                    $product->refresh();
                    $channel->update([
                        'status' => ProductChannel::STATUS_ACTIVE,
                        'external_item_id' => $product->external_item_id,
                        'published_at' => now(),
                        'error' => null,
                    ]);
                    $published = true;
                } catch (\Throwable $e) {
                    $product->forceFill(['status' => $previousStatus])->save();
                    $channel->update(['status' => ProductChannel::STATUS_FAILED, 'error' => $e->getMessage()]);
                    $warnings[] = 'Gagal mengirim ke Shopee: '.$e->getMessage();
                }
            } elseif ($code === 'tiktok') {
                $channel->update(['status' => ProductChannel::STATUS_PENDING, 'error' => 'Publisher TikTok belum tersedia; produk disimpan sebagai draft.']);
                $warnings[] = 'Produk tersimpan, tetapi publikasi TikTok belum tersedia dari aplikasi ini.';
            } else {
                $channel->update(['status' => ProductChannel::STATUS_PENDING, 'error' => 'Integrasi publish '.$code.' belum tersedia.']);
                $warnings[] = 'Integrasi publish '.$code.' belum tersedia.';
            }
        }

        if ($isChannelFlow) {
            $product->forceFill(['status' => $published ? Product::STATUS_ACTIVE : Product::STATUS_INACTIVE])->save();
        }

        return [$published, $warnings];
    }

    /**
     * Toko nyata milik user yang bisa dipakai untuk produk.
     *
     * @return Collection<int, Shop>
     */
    private function formShops(int $userId): Collection
    {
        return Shop::query()
            ->ownedBy($userId)
            ->where('status', '!=', Shop::STATUS_DISCONNECTED)
            ->where('is_mock', false)
            ->with('marketplace:id,code,name')
            ->orderBy('name')
            ->get();
    }

    private function findOwnedProduct(int $userId, int $productId, bool $withDetails = false): Product
    {
        return Product::query()
            ->ownedBy($userId)
            ->whereHas('shop', fn (Builder $q) => $q->where('user_id', $userId)->where('is_mock', false))
            ->when($withDetails, fn (Builder $q) => $q->with([
                'shop.marketplace',
                'channels.marketplace',
                'channels.shop',
                'variations' => fn ($v) => $v->orderByRaw("CASE WHEN external_model_id = '0' THEN 0 ELSE 1 END")->orderBy('id'),
            ]))
            ->findOrFail($productId);
    }
}
