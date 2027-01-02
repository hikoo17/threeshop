<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreProductRequest;
use App\Http\Requests\UpdateProductPoRequest;
use App\Http\Requests\UpdateProductRequest;
use App\Jobs\SyncCatalogProductJob;
use App\Models\CatalogSyncLog;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductChannel;
use App\Models\ProductVariation;
use App\Models\Shop;
use App\Models\Unit;
use App\Services\Product\CatalogImportService;
use App\Services\Product\CatalogSyncService;
use App\Services\Product\ProductCatalogService;
use App\Services\Shopee\ShopeeProductPublisher;
use App\Support\StoreContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProductController extends Controller
{
    public function __construct(
        private readonly StoreContext $context,
        private readonly ProductCatalogService $catalog,
        private readonly CatalogSyncService $sync,
        private readonly CatalogImportService $import,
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
            'category' => trim((string) $request->query('category', '')),
            'product_category' => trim((string) $request->query('product_category', '')),
            'sync' => (string) $request->query('sync', ''),
            'connection' => (string) $request->query('connection', ''),
            'price_min' => trim((string) $request->query('price_min', '')),
            'price_max' => trim((string) $request->query('price_max', '')),
        ];

        if (! in_array($filters['status'], ['active', 'inactive'], true)) {
            $filters['status'] = '';
        }

        if (! in_array($filters['sort'], ['name_asc', 'updated_desc', 'newest', 'stock_asc', 'price_desc', 'price_asc'], true)) {
            $filters['sort'] = 'name_asc';
        }

        if (! in_array($filters['sync'], [Product::SYNC_SYNCED, Product::SYNC_PENDING, Product::SYNC_FAILED, Product::SYNC_NOT_CONNECTED, 'unsynced'], true)) {
            $filters['sync'] = '';
        }

        if (! in_array($filters['connection'], ['connected', 'unconnected'], true)) {
            $filters['connection'] = '';
        }

        if ($filters['product_category'] !== '' && ! ctype_digit($filters['product_category'])) {
            $filters['product_category'] = '';
        }

        foreach (['price_min', 'price_max'] as $priceKey) {
            if ($filters[$priceKey] !== '' && ! is_numeric($filters[$priceKey])) {
                $filters[$priceKey] = '';
            }
        }

        $base = Product::query()
            ->ownedBy($user->id)
            ->when($shopIds === [], fn (Builder $q) => $q->whereRaw('1 = 0'), fn (Builder $q) => $q->whereIn('shop_id', $shopIds));

        $pendingCount = (clone $base)->where('sync_status', Product::SYNC_PENDING)->count();
        $failedCount = (clone $base)->where('sync_status', Product::SYNC_FAILED)->count();

        $scopedShopIds = $shopIds !== [] ? $shopIds : [-1];
        $connectedListings = (clone $base)->where('sync_status', '!=', Product::SYNC_NOT_CONNECTED)->count();
        $extraChannelListings = DB::table('product_channels')
            ->join('products', 'products.id', '=', 'product_channels.product_id')
            ->whereIn('products.shop_id', $scopedShopIds)
            ->where('product_channels.status', ProductChannel::STATUS_ACTIVE)
            ->whereColumn('product_channels.shop_id', '!=', 'products.shop_id')
            ->count();

        $counts = [
            'total' => (clone $base)->count(),
            'active' => (clone $base)->where('status', Product::STATUS_ACTIVE)->count(),
            'inactive' => (clone $base)->where('status', Product::STATUS_INACTIVE)->count(),
            'pending' => $pendingCount,
            'failed' => $failedCount,
            'needs_sync' => $pendingCount + $failedCount,
            'needs_attention' => $pendingCount + $failedCount,
            'not_connected' => (clone $base)->where('sync_status', Product::SYNC_NOT_CONNECTED)->count(),
            'listings' => $connectedListings + $extraChannelListings,
            'variations' => ProductVariation::query()->whereIn('product_id', (clone $base)->select('id'))->count(),
            'stock' => (int) (clone $base)->sum('stock_available'),
            'stock_po' => (int) (clone $base)->sum('stock_po'),
        ];

        $shopsByCode = Shop::query()
            ->ownedBy($user->id)
            ->whereIn('id', $scopedShopIds)
            ->where('is_mock', false)
            ->with('marketplace:id,code,name')
            ->get()
            ->groupBy(fn (Shop $shop) => (string) ($shop->marketplace?->code ?? ''));

        $connectedByCode = DB::table('products')
            ->join('marketplaces', 'marketplaces.id', '=', 'products.marketplace_id')
            ->where('products.user_id', $user->id)
            ->whereIn('products.shop_id', $scopedShopIds)
            ->where('products.sync_status', '!=', Product::SYNC_NOT_CONNECTED)
            ->groupBy('marketplaces.code')
            ->selectRaw('marketplaces.code as code, count(*) as total')
            ->pluck('total', 'code');

        $channelsByCode = DB::table('product_channels')
            ->join('products', 'products.id', '=', 'product_channels.product_id')
            ->join('marketplaces', 'marketplaces.id', '=', 'product_channels.marketplace_id')
            ->whereIn('products.shop_id', $scopedShopIds)
            ->where('product_channels.status', ProductChannel::STATUS_ACTIVE)
            ->whereColumn('product_channels.shop_id', '!=', 'products.shop_id')
            ->groupBy('marketplaces.code')
            ->selectRaw('marketplaces.code as code, count(*) as total')
            ->pluck('total', 'code');

        $marketplaceSummary = [];

        foreach (['shopee' => 'Shopee', 'tiktok' => 'TikTok Shop', 'lazada' => 'Lazada'] as $code => $label) {
            $shopCount = (int) ($shopsByCode->get($code)?->count() ?? 0);
            $listingCount = (int) ($connectedByCode[$code] ?? 0) + (int) ($channelsByCode[$code] ?? 0);
            $integrated = in_array($code, ['shopee', 'tiktok'], true);

            $marketplaceSummary[] = [
                'code' => $code,
                'label' => $label,
                'shops' => $shopCount,
                'listings' => $listingCount,
                'integrated' => $integrated,
                'connected' => $integrated && ($shopCount > 0 || $listingCount > 0),
            ];
        }

        $query = (clone $base)
            ->with([
                'shop:id,name,external_shop_id,marketplace_id,is_mock,region,currency',
                'shop.marketplace:id,code,name',
                'productCategory:id,name',
                'unit:id,name,abbreviation',
                'masterProduct' => fn ($q) => $q->withCount('products'),
                'channels:id,product_id,shop_id,marketplace_id,channel_code,status,external_item_id',
                'channels.shop:id,name',
                'variations:id,product_id,external_model_id,name,sku,stock_available,stock_po,price,status,image_url',
            ]);

        if ($filters['q'] !== '') {
            $term = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $filters['q']).'%';
            $query->where(function (Builder $q) use ($term) {
                $q->where('name', 'like', $term)
                    ->orWhere('sku', 'like', $term)
                    ->orWhere('external_item_id', 'like', $term)
                    ->orWhereHas('masterProduct', fn (Builder $m) => $m->where('internal_code', 'like', $term)->orWhere('sku', 'like', $term)->orWhere('name', 'like', $term))
                    ->orWhereHas('variations', fn (Builder $v) => $v->where('sku', 'like', $term)->orWhere('name', 'like', $term));
            });
        }

        if ($filters['status'] !== '') {
            $query->where('status', $filters['status']);
        }

        if ($filters['category'] !== '') {
            $query->where('category_id', $filters['category']);
        }

        if ($filters['product_category'] !== '') {
            $query->where('product_category_id', (int) $filters['product_category']);
        }

        if ($filters['sync'] === 'unsynced') {
            $query->where('sync_status', Product::SYNC_SYNCED)
                ->whereNull('synced_at')
                ->where('external_item_id', 'not like', 'LOCAL-%');
        } elseif ($filters['sync'] !== '') {
            $query->where('sync_status', $filters['sync']);
        }

        if ($filters['connection'] === 'connected') {
            $query->where('sync_status', '!=', Product::SYNC_NOT_CONNECTED);
        } elseif ($filters['connection'] === 'unconnected') {
            $query->where('sync_status', Product::SYNC_NOT_CONNECTED);
        }

        if ($filters['price_min'] !== '') {
            $query->where('price', '>=', (float) $filters['price_min']);
        }

        if ($filters['price_max'] !== '') {
            $query->where('price', '<=', (float) $filters['price_max']);
        }

        match ($filters['sort']) {
            'updated_desc' => $query->orderByDesc('item_updated_at')->orderBy('name'),
            'newest' => $query->orderByDesc('item_created_at')->orderBy('name'),
            'stock_asc' => $query->orderBy('stock_available')->orderBy('name'),
            'price_desc' => $query->orderByDesc('price')->orderBy('name'),
            'price_asc' => $query->orderBy('price')->orderBy('name'),
            default => $query->orderBy('name'),
        };

        $products = $query->paginate(15)->withQueryString();

        $categories = (clone $base)
            ->whereNotNull('category_id')
            ->where('category_id', '!=', '')
            ->distinct()
            ->orderBy('category_id')
            ->pluck('category_id')
            ->values();

        $filtered = $filters['q'] !== ''
            || $filters['status'] !== ''
            || $filters['category'] !== ''
            || $filters['product_category'] !== ''
            || $filters['sync'] !== ''
            || $filters['connection'] !== ''
            || $filters['price_min'] !== ''
            || $filters['price_max'] !== '';

        $capabilityMap = [];
        $productMeta = [];

        foreach ($products as $product) {
            $code = (string) ($product->shop?->marketplace?->code ?? '');

            if (! isset($capabilityMap[$code])) {
                $capability = $this->sync->capabilities($code);
                $capabilityMap[$code] = [
                    'label' => $capability['label'],
                    'export' => (bool) ($capability['export']['supported'] ?? false),
                    'fields' => collect($capability['export']['fields'])
                        ->map(fn (array $field) => (bool) ($field['supported'] ?? false))
                        ->all(),
                ];
            }

            $productMeta[(string) $product->id] = [
                'name' => $product->name,
                'marketplace' => $capabilityMap[$code]['label'] ?? 'Marketplace',
                'code' => $code,
                'shop' => $product->shop?->name ?? '—',
                'connected' => $product->isConnected(),
                'supported' => $capabilityMap[$code]['export'] ?? false,
            ];
        }

        return view('products.index', [
            'products' => $products,
            'filters' => $filters,
            'counts' => $counts,
            'shopIds' => $shopIds,
            'selectedShop' => $selectedShop,
            'contextShops' => $this->context->productShops($request),
            'lowStockThreshold' => app(\App\Services\Shopee\ShopeeInventoryService::class)->threshold($user->id),
            'filtered' => $filtered,
            'categories' => $categories,
            'productCategories' => Category::query()->orderBy('name')->get(['id', 'name', 'is_active']),
            'units' => Unit::query()->orderBy('name')->get(['id', 'name', 'abbreviation', 'is_active']),
            'exportFields' => $this->exportFieldOptions(),
            'marketplaceSummary' => $marketplaceSummary,
            'capabilityMap' => $capabilityMap,
            'productMeta' => $productMeta,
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
            'productCategories' => Category::query()->orderBy('name')->get(['id', 'name', 'is_active']),
            'units' => Unit::query()->orderBy('name')->get(['id', 'name', 'abbreviation', 'is_active']),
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
            $log = $this->sync->export($product, [], 'publish');

            if ($log->status === CatalogSyncLog::STATUS_SUCCESS) {
                $published = true;
            } else {
                $warnings[] = 'Produk tersimpan di web, tetapi gagal dikirim ke Shopee: '.($log->error ?? $log->message);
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
        $productModel->loadMissing('shop.marketplace');
        $code = $productModel->shop?->marketplace?->code;
        $label = $code === 'tiktok' ? 'TikTok Shop' : 'Shopee';
        $log = $this->sync->export($productModel, [], 'publish');

        if ($log->status === CatalogSyncLog::STATUS_SUCCESS) {
            return redirect()
                ->route('products.show', $productModel->id)
                ->with('success', 'Produk "'.$productModel->name.'" berhasil dikirim ke '.$label.'.');
        }

        return redirect()
            ->route('products.show', $productModel->id)
            ->with('error', 'Gagal mengirim produk ke '.$label.': '.($log->error ?? $log->message));
    }

    public function edit(Request $request, int $product): View
    {
        $productModel = $this->findOwnedProduct((int) $request->user()->id, $product);

        $productModel->loadMissing(['channels', 'masterProduct']);

        return view('products.form', [
            'product' => $productModel,
            'shops' => $this->formShops((int) $request->user()->id),
            'defaultShopId' => $productModel->shop_id,
            'productCategories' => Category::query()->orderBy('name')->get(['id', 'name', 'is_active']),
            'units' => Unit::query()->orderBy('name')->get(['id', 'name', 'abbreviation', 'is_active']),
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
        $productModel->refresh()->loadMissing(['shop.marketplace', 'masterProduct']);
        $warnings = [];

        if ($isChannelFlow) {
            [, $channelWarnings] = $this->publishSelectedChannels($productModel, $channelIds, true);
            $warnings = array_merge($warnings, $channelWarnings);
        } elseif (! $productModel->isLocal() && $productModel->shop?->supportsCommerceSync()) {
            $pendingFields = is_array($productModel->pending_fields) ? $productModel->pending_fields : [];

            if ($pendingFields !== []) {
                $log = $this->sync->export($productModel, $pendingFields);

                if ($log->status !== CatalogSyncLog::STATUS_SUCCESS) {
                    $warnings[] = 'Perubahan tersimpan di web, tetapi gagal dikirim ke Shopee: '.($log->error ?? $log->message);
                }
            }

            // Sinkronisasi stok otomatis tetap berjalan seperti sebelumnya saat
            // produk diubah dari form produk.
            try {
                app(ShopeeProductPublisher::class)->pushStock($productModel->refresh());
            } catch (\Throwable $e) {
                $warnings[] = 'Perubahan tersimpan di web, tetapi stok gagal dikirim ke Shopee: '.$e->getMessage();
            }
        }

        $response = redirect()
            ->route('products.show', $productModel->id)
            ->with('success', 'Produk "'.$productModel->name.'" berhasil diperbarui.');

        return $warnings !== []
            ? $response->with('warning', implode(' ', $warnings))
            : $response;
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
        $marketplaceCode = $productModel->shop?->marketplace?->code ?? $productModel->marketplace?->code;

        $masterListings = collect();

        if ($productModel->master_product_id) {
            $masterListings = Product::query()
                ->where('master_product_id', $productModel->master_product_id)
                ->where('id', '!=', $productModel->id)
                ->with(['shop.marketplace', 'masterProduct'])
                ->orderBy('id')
                ->get();
        }

        $syncLogs = $productModel->catalogSyncLogs()
            ->with(['shop.marketplace', 'marketplace'])
            ->latest('id')
            ->limit(20)
            ->get();

        $openConflicts = $productModel->openConflicts()->orderBy('field')->get();

        return view('products.show', [
            'product' => $productModel,
            'lowStockThreshold' => $threshold,
            'capabilities' => $this->sync->capabilities($marketplaceCode),
            'exportFields' => $this->exportFieldOptions($marketplaceCode),
            'supportedFields' => $this->sync->supportedFields($marketplaceCode),
            'openConflicts' => $openConflicts,
            'syncLogs' => $syncLogs,
            'masterListings' => $masterListings,
            'extraChannels' => $productModel->extraChannels(),
        ]);
    }

    public function importForm(Request $request): View
    {
        $userId = (int) $request->user()->id;
        $shops = $this->formShops($userId);
        $shopOptions = $shops->map(function (Shop $shop) {
            $capabilities = $this->sync->capabilities($shop->marketplace?->code);

            return [
                'id' => $shop->id,
                'name' => $shop->name,
                'marketplace' => $shop->marketplace?->label() ?? ucfirst((string) $shop->marketplace?->code),
                'code' => $shop->marketplace?->code,
                'supported' => (bool) ($capabilities['import']['supported'] ?? false),
                'note' => $capabilities['import']['note'] ?? '',
            ];
        });

        $selectedShopId = (int) $request->query('shop', 0);
        $preselectMasterId = (int) $request->query('master', 0);

        return view('products.import', [
            'shopOptions' => $shopOptions,
            'selectedShopId' => $selectedShopId,
            'preselectMasterId' => $preselectMasterId ?: null,
        ]);
    }

    public function importPreview(Request $request): View
    {
        $userId = (int) $request->user()->id;
        $validated = $request->validate([
            'shop_id' => [
                'required',
                'integer',
                Rule::exists(Shop::class, 'id')->where(fn ($query) => $query
                    ->where('user_id', $userId)
                    ->where('is_mock', false)
                    ->where('status', '!=', Shop::STATUS_DISCONNECTED)),
            ],
        ]);

        $shop = Shop::query()->with('marketplace')->findOrFail((int) $validated['shop_id']);

        try {
            $preview = $this->import->preview($userId, $shop);
        } catch (ValidationException $e) {
            return redirect()
                ->route('products.import')
                ->withInput()
                ->with('error', collect($e->errors())->flatten()->first() ?? 'Impor produk belum didukung untuk toko ini.');
        } catch (\Throwable $e) {
            return redirect()
                ->route('products.import', ['shop' => $shop->id])
                ->with('error', 'Gagal mengambil produk dari marketplace: '.$e->getMessage());
        }

        $preselectMasterId = (int) $request->input('master_id', 0);

        return view('products.import-preview', [
            'shop' => $shop,
            'token' => $preview['token'],
            'entries' => $preview['entries'],
            'note' => $preview['note'],
            'masters' => $this->import->masterOptions($userId),
            'preselectMasterId' => $preselectMasterId ?: null,
        ]);
    }

    public function importStore(Request $request): RedirectResponse
    {
        $userId = (int) $request->user()->id;
        $validated = $request->validate([
            'shop_id' => [
                'required',
                'integer',
                Rule::exists(Shop::class, 'id')->where(fn ($query) => $query
                    ->where('user_id', $userId)
                    ->where('is_mock', false)
                    ->where('status', '!=', Shop::STATUS_DISCONNECTED)),
            ],
            'token' => ['required', 'string', 'max:64'],
            'selected' => ['required', 'array', 'min:1'],
            'selected.*' => ['string', 'max:64'],
            'decisions' => ['nullable', 'array'],
            'decisions.*' => ['string', 'max:64'],
        ], [
            'selected.required' => 'Pilih minimal satu produk untuk diimpor.',
            'selected.min' => 'Pilih minimal satu produk untuk diimpor.',
        ]);

        $shop = Shop::query()->with('marketplace')->findOrFail((int) $validated['shop_id']);

        try {
            $result = $this->import->confirm(
                $userId,
                $shop,
                (string) $validated['token'],
                array_values((array) $validated['selected']),
                (array) ($validated['decisions'] ?? []),
            );
        } catch (ValidationException $e) {
            return redirect()
                ->route('products.import', ['shop' => $shop->id])
                ->with('error', collect($e->errors())->flatten()->first() ?? 'Impor gagal diproses.');
        }

        $message = 'Impor selesai: '.$result['imported'].' produk baru, '.$result['mapped'].' dipetakan ke master yang ada, '.$result['skipped'].' dilewati (sudah ada).';

        if ($result['failed'] > 0) {
            $message .= ' '.$result['failed'].' gagal: '.implode(' ', array_slice($result['errors'], 0, 3));
        }

        return redirect()
            ->route('products.index')
            ->with($result['failed'] > 0 ? 'warning' : 'success', $message);
    }

    public function syncIndex(Request $request): View
    {
        $user = $request->user();
        $filters = [
            'status' => (string) $request->query('status', ''),
            'direction' => (string) $request->query('direction', ''),
            'shop' => (string) $request->query('shop', ''),
            'product' => (int) $request->query('product', 0),
        ];

        if (! array_key_exists($filters['status'], CatalogSyncLog::STATUS_LABELS)) {
            $filters['status'] = '';
        }

        if (! array_key_exists($filters['direction'], CatalogSyncLog::DIRECTION_LABELS)) {
            $filters['direction'] = '';
        }

        $shops = Shop::query()
            ->ownedBy($user->id)
            ->where('is_mock', false)
            ->with('marketplace')
            ->orderBy('name')
            ->get();

        $query = CatalogSyncLog::query()
            ->ownedBy($user->id)
            ->with(['product:id,name,external_item_id,master_product_id', 'product.masterProduct:id,internal_code,name', 'shop:id,name,marketplace_id', 'shop.marketplace:id,code,name', 'marketplace:id,code,name', 'masterProduct:id,internal_code,name']);

        if ($filters['status'] !== '') {
            $query->where('status', $filters['status']);
        }

        if ($filters['direction'] !== '') {
            $query->where('direction', $filters['direction']);
        }

        if ($filters['shop'] !== '' && ctype_digit($filters['shop'])) {
            $query->where('shop_id', (int) $filters['shop']);
        }

        if ($filters['product'] > 0) {
            $query->where('product_id', $filters['product']);
        }

        $logs = $query->latest('id')->paginate(20)->withQueryString();

        $counts = [
            'total' => CatalogSyncLog::query()->ownedBy($user->id)->count(),
            'failed' => CatalogSyncLog::query()->ownedBy($user->id)->where('status', CatalogSyncLog::STATUS_FAILED)->count(),
            'pending' => CatalogSyncLog::query()->ownedBy($user->id)->where('status', CatalogSyncLog::STATUS_PENDING)->count(),
        ];

        return view('products.sync', [
            'logs' => $logs,
            'filters' => $filters,
            'shops' => $shops,
            'counts' => $counts,
        ]);
    }

    public function bulk(Request $request): RedirectResponse|StreamedResponse
    {
        $userId = (int) $request->user()->id;
        $validated = $request->validate([
            'action' => ['required', Rule::in(['activate', 'deactivate', 'delete', 'sync', 'export', 'category', 'product_category', 'unit'])],
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
            'fields' => ['nullable', 'array'],
            'fields.*' => [Rule::in(CatalogSyncService::EXPORT_FIELDS)],
            'shop_ids' => ['nullable', 'array'],
            'shop_ids.*' => ['integer'],
            'category_id' => ['nullable', 'string', 'max:64'],
            'product_category_id' => ['nullable', 'integer', Rule::exists('categories', 'id')],
            'unit_id' => ['nullable', 'integer', Rule::exists('units', 'id')],
        ], [
            'ids.required' => 'Pilih minimal satu produk terlebih dahulu.',
            'ids.min' => 'Pilih minimal satu produk terlebih dahulu.',
        ]);

        $action = (string) $validated['action'];
        $products = Product::query()
            ->ownedBy($userId)
            ->whereIn('id', array_map('intval', (array) $validated['ids']))
            ->with(['shop.marketplace', 'productCategory', 'unit', 'masterProduct', 'variations', 'channels'])
            ->get();

        if ($products->isEmpty()) {
            return redirect()->route('products.index')->with('warning', 'Produk yang dipilih tidak ditemukan.');
        }

        if ($action === 'export') {
            return $this->exportCsv($products);
        }

        if ($action === 'delete') {
            $deleted = 0;
            $failed = [];

            foreach ($products as $product) {
                try {
                    if (! $product->isLocal() && $product->shop?->supportsCommerceSync()) {
                        app(ShopeeProductPublisher::class)->delete($product);
                    }

                    $this->catalog->delete($product);
                    $deleted++;
                } catch (\Throwable $e) {
                    $failed[] = $product->name;
                }
            }

            $redirect = redirect()
                ->route('products.index', $request->only(['q', 'shop', 'status', 'sort', 'category', 'product_category', 'sync', 'connection', 'price_min', 'price_max', 'page']));

            if ($deleted > 0) {
                $redirect->with('success', $deleted.' produk berhasil dihapus.');
            }

            if ($failed !== []) {
                $redirect->with('warning', count($failed).' produk gagal dihapus: '.implode(', ', array_slice($failed, 0, 3)).(count($failed) > 3 ? ', ...' : '').'.');
            }

            return $redirect;
        }

        if (in_array($action, ['activate', 'deactivate'], true)) {
            $status = $action === 'activate' ? Product::STATUS_ACTIVE : Product::STATUS_INACTIVE;
            $queued = 0;

            DB::transaction(function () use ($products, $status, $userId, &$queued) {
                foreach ($products as $product) {
                    $product->forceFill(['status' => $status, 'item_updated_at' => now()])->save();

                    if ($product->master_product_id) {
                        $product->masterProduct?->forceFill(['status' => $status])->save();
                    }

                    if ($product->isConnected() && $product->shop?->supportsCommerceSync()) {
                        $product->markPending(['status']);
                        SyncCatalogProductJob::dispatch($product->id, ['status'], $userId);
                        $queued++;
                    }
                }
            });

            $label = $status === Product::STATUS_ACTIVE ? 'diaktifkan' : 'dinonaktifkan';

            return redirect()
                ->route('products.index', $request->only(['q', 'shop', 'status', 'sort', 'category', 'product_category', 'sync', 'connection', 'price_min', 'price_max', 'page']))
                ->with('success', $products->count().' produk '.$label.($queued > 0 ? '; status listing dikirim ke Shopee untuk '.$queued.' produk.' : '.'));
        }

        if ($action === 'category') {
            $category = trim((string) ($validated['category_id'] ?? ''));

            DB::transaction(function () use ($products, $category) {
                foreach ($products as $product) {
                    $product->forceFill(['category_id' => $category !== '' ? $category : null, 'item_updated_at' => now()])->save();

                    if ($product->master_product_id) {
                        $product->masterProduct?->forceFill(['category_id' => $category !== '' ? $category : null])->save();
                    }
                }
            });

            return redirect()
                ->route('products.index', $request->only(['q', 'shop', 'status', 'sort', 'category', 'product_category', 'sync', 'connection', 'price_min', 'price_max', 'page']))
                ->with('success', 'Groupping untuk '.$products->count().' produk berhasil diperbarui.');
        }

        if ($action === 'product_category') {
            $categoryId = isset($validated['product_category_id']) ? (int) $validated['product_category_id'] : null;

            DB::transaction(function () use ($products, $categoryId) {
                foreach ($products as $product) {
                    $product->forceFill(['product_category_id' => $categoryId, 'item_updated_at' => now()])->save();

                    if ($product->master_product_id) {
                        $product->masterProduct?->forceFill(['product_category_id' => $categoryId])->save();
                    }
                }
            });

            return redirect()
                ->route('products.index', $request->only(['q', 'shop', 'status', 'sort', 'category', 'product_category', 'sync', 'connection', 'price_min', 'price_max', 'page']))
                ->with('success', 'Kategori barang untuk '.$products->count().' produk berhasil diperbarui.');
        }

        if ($action === 'unit') {
            $unitId = isset($validated['unit_id']) ? (int) $validated['unit_id'] : null;

            DB::transaction(function () use ($products, $unitId) {
                foreach ($products as $product) {
                    $product->forceFill(['unit_id' => $unitId, 'item_updated_at' => now()])->save();

                    if ($product->master_product_id) {
                        $product->masterProduct?->forceFill(['unit_id' => $unitId])->save();
                    }
                }
            });

            return redirect()
                ->route('products.index', $request->only(['q', 'shop', 'status', 'sort', 'category', 'product_category', 'sync', 'connection', 'price_min', 'price_max', 'page']))
                ->with('success', 'Satuan barang untuk '.$products->count().' produk berhasil diperbarui.');
        }

        // action === sync
        $fields = array_values(array_unique(array_map('strval', (array) ($validated['fields'] ?? []))));
        $shopIds = array_values(array_map('intval', (array) ($validated['shop_ids'] ?? [])));
        $ownedShopIds = Shop::query()->ownedBy($userId)->pluck('id')->map(fn ($id) => (int) $id)->all();
        $targetShopIds = array_values(array_intersect($shopIds, $ownedShopIds));

        $queued = 0;
        $skippedLocal = 0;
        $skippedUnsupported = 0;

        foreach ($products as $product) {
            if ($targetShopIds !== [] && ! in_array((int) $product->shop_id, $targetShopIds, true)) {
                continue;
            }

            $code = $product->shop?->marketplace?->code;
            $capabilities = $this->sync->capabilities($code);

            if (! $product->isConnected()) {
                $skippedLocal++;

                continue;
            }

            if (! ($capabilities['export']['supported'] ?? false)) {
                $skippedUnsupported++;

                continue;
            }

            SyncCatalogProductJob::dispatch($product->id, $fields, $userId);
            $queued++;
        }

        $message = $queued > 0
            ? 'Sinkronisasi katalog dijadwalkan untuk '.$queued.' produk.'
            : 'Tidak ada produk yang dapat disinkronkan.';
        $warnings = [];

        if ($skippedLocal > 0) {
            $warnings[] = $skippedLocal.' produk lokal belum terhubung ke marketplace dan dilewati (publikasikan terlebih dahulu).';
        }

        if ($skippedUnsupported > 0) {
            $warnings[] = $skippedUnsupported.' produk berada di marketplace yang belum mendukung update katalog.';
        }

        $response = redirect()
            ->route('products.index', $request->only(['q', 'shop', 'status', 'sort', 'category', 'product_category', 'sync', 'connection', 'price_min', 'price_max', 'page']))
            ->with($queued > 0 ? 'success' : 'info', $message);

        return $warnings !== [] ? $response->with('warning', implode(' ', $warnings)) : $response;
    }

    public function syncProduct(Request $request, int $product): RedirectResponse
    {
        $userId = (int) $request->user()->id;
        $productModel = $this->findOwnedProduct($userId, $product);

        $validated = $request->validate([
            'fields' => ['nullable', 'array'],
            'fields.*' => [Rule::in(CatalogSyncService::EXPORT_FIELDS)],
        ]);

        $fields = array_values(array_unique(array_map('strval', (array) ($validated['fields'] ?? []))));
        $log = $this->sync->export($productModel, $fields);

        $redirect = redirect()->route('products.show', ['product' => $productModel->id, 'tab' => 'sinkronisasi']);

        return match ($log->status) {
            CatalogSyncLog::STATUS_SUCCESS => $redirect->with('success', $log->message ?: 'Katalog produk berhasil disinkronkan.'),
            CatalogSyncLog::STATUS_CANCELLED => $redirect->with('warning', $log->message ?: 'Sinkronisasi katalog tidak didukung untuk marketplace ini.'),
            default => $redirect->with('error', 'Sinkronisasi katalog gagal: '.($log->error ?? $log->message)),
        };
    }

    public function pullProduct(Request $request, int $product): RedirectResponse
    {
        $userId = (int) $request->user()->id;
        $productModel = $this->findOwnedProduct($userId, $product);
        $result = $this->sync->pull($productModel);
        $log = $result['log'];

        $redirect = redirect()->route('products.show', ['product' => $productModel->id, 'tab' => 'sinkronisasi']);

        return match ($log->status) {
            CatalogSyncLog::STATUS_SUCCESS => $redirect->with('success', $log->message ?: 'Data produk berhasil ditarik.'),
            CatalogSyncLog::STATUS_PARTIAL => $redirect->with('warning', $log->message ?: 'Data ditarik dengan beberapa konflik.'),
            CatalogSyncLog::STATUS_CANCELLED => $redirect->with('warning', $log->message ?: 'Tarik data tidak tersedia untuk listing ini.'),
            default => $redirect->with('error', 'Gagal menarik data produk: '.($log->error ?? $log->message)),
        };
    }

    public function resolveConflict(Request $request, int $product, int $conflict): RedirectResponse
    {
        $userId = (int) $request->user()->id;
        $productModel = $this->findOwnedProduct($userId, $product);
        $conflictModel = $productModel->catalogConflicts()->findOrFail($conflict);

        $validated = $request->validate([
            'choice' => ['required', Rule::in(['local', 'remote', 'ignore'])],
        ]);

        $result = $this->sync->resolveConflict($conflictModel, (string) $validated['choice']);

        $redirect = redirect()->route('products.show', ['product' => $productModel->id, 'tab' => 'sinkronisasi']);

        return $result['ok']
            ? $redirect->with('success', $result['message'])
            : $redirect->with('error', $result['message']);
    }

    public function disconnectChannel(Request $request, int $product, int $channel): RedirectResponse
    {
        $userId = (int) $request->user()->id;
        $productModel = $this->findOwnedProduct($userId, $product);
        $channelModel = $productModel->channels()->with(['shop', 'marketplace'])->findOrFail($channel);
        $shopName = $channelModel->shop?->name ?? 'toko';
        $marketplaceLabel = $channelModel->marketplace?->label() ?? ucfirst((string) $channelModel->channel_code);

        CatalogSyncLog::query()->create([
            'user_id' => $productModel->user_id,
            'master_product_id' => $productModel->master_product_id,
            'product_id' => $productModel->id,
            'shop_id' => $channelModel->shop_id,
            'marketplace_id' => $channelModel->marketplace_id,
            'direction' => CatalogSyncLog::DIRECTION_EXPORT,
            'action' => 'disconnect',
            'status' => CatalogSyncLog::STATUS_SUCCESS,
            'fields' => null,
            'message' => 'Listing '.$marketplaceLabel.' di '.$shopName.' diputuskan dari ThreeShop. Produk di marketplace tidak dihapus.',
            'response' => ['external_item_id' => $channelModel->external_item_id, 'shop_id' => $channelModel->shop_id],
            'started_at' => now(),
            'finished_at' => now(),
        ]);

        $channelModel->delete();

        return redirect()
            ->route('products.show', ['product' => $productModel->id, 'tab' => 'marketplace'])
            ->with('success', 'Listing '.$marketplaceLabel.' di '.$shopName.' berhasil diputuskan. Produk di marketplace tidak diubah.');
    }

    /**
     * @return array<string, string>
     */
    private function exportFieldOptions(?string $marketplaceCode = null): array
    {
        $options = [];

        foreach (CatalogSyncService::EXPORT_FIELDS as $field) {
            $options[$field] = CatalogSyncLog::FIELD_LABELS[$field] ?? $field;
        }

        if ($marketplaceCode === null) {
            return $options;
        }

        $capabilities = $this->sync->capabilities($marketplaceCode);

        foreach ($options as $field => $label) {
            $supported = $capabilities['export']['fields'][$field]['supported'] ?? false;
            $options[$field] = $label.($supported ? '' : ' (tidak didukung)');
        }

        return $options;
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

                $log = $this->sync->export($product, [], $product->isLocal() ? 'publish' : 'update');
                $product->refresh();

                if ($log->status === CatalogSyncLog::STATUS_SUCCESS) {
                    $channel->update([
                        'status' => ProductChannel::STATUS_ACTIVE,
                        'external_item_id' => $product->external_item_id,
                        'published_at' => now(),
                        'error' => null,
                        'last_synced_at' => now(),
                        'last_sync_direction' => CatalogSyncLog::DIRECTION_EXPORT,
                        'last_sync_fields' => is_array($log->fields) ? $log->fields : null,
                    ]);
                    $published = true;
                } else {
                    $product->forceFill(['status' => $previousStatus])->save();
                    $channel->update(['status' => ProductChannel::STATUS_FAILED, 'error' => $log->error ?? $log->message]);
                    $warnings[] = 'Gagal mengirim ke Shopee: '.($log->error ?? $log->message);
                }
            } elseif ($code === 'tiktok') {
                if ($channel->status === ProductChannel::STATUS_ACTIVE && trim((string) $channel->external_item_id) !== '') {
                    $published = true;

                    continue;
                }

                $previousStatus = $product->status;
                $product->forceFill(['status' => Product::STATUS_ACTIVE])->save();

                $log = $this->sync->publishTikTokChannel($product, $channel);
                $product->refresh();

                if ($log->status === CatalogSyncLog::STATUS_SUCCESS) {
                    $published = true;
                } else {
                    $product->forceFill(['status' => $previousStatus])->save();
                    $warnings[] = 'Gagal mengirim ke TikTok Shop: '.($log->error ?? $log->message);
                }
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
                'marketplace',
                'masterProduct',
                'productCategory:id,name',
                'unit:id,name,abbreviation',
                'channels.marketplace',
                'channels.shop',
                'variations' => fn ($v) => $v->orderByRaw("CASE WHEN external_model_id = '0' THEN 0 ELSE 1 END")->orderBy('id'),
            ]))
            ->findOrFail($productId);
    }

    /**
     * @param  Collection<int, Product>  $products
     */
    private function exportCsv(Collection $products): StreamedResponse
    {
        $filename = 'produk-threeshop-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($products) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Kode Internal', 'Nama Produk', 'SKU', 'Kategori Barang', 'Satuan', 'Groupping', 'Harga', 'Harga Coret', 'Status', 'Status Sinkronisasi', 'Marketplace', 'Toko', 'ID Marketplace', 'Jumlah Variasi', 'Stok']);

            foreach ($products as $product) {
                $sku = $product->sku ?: $product->variations->first()?->sku;

                fputcsv($out, [
                    $product->masterProduct?->internal_code,
                    $product->name,
                    $sku,
                    $product->productCategory?->name,
                    $product->unit?->abbreviation ?: $product->unit?->name,
                    $product->category_id,
                    (float) $product->price,
                    (float) $product->original_price,
                    $product->statusLabel(),
                    $product->syncStateLabel(),
                    $product->shop?->marketplace?->label(),
                    $product->shop?->name,
                    $product->external_item_id,
                    $product->variations->count(),
                    (int) $product->stock_available,
                ]);
            }

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
