<?php

namespace App\Http\Controllers;

use App\Models\ProductVariation;
use App\Models\StockMovement;
use App\Services\Product\ProductCatalogService;
use App\Services\Product\StockService;
use App\Support\StoreContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class StockController extends Controller
{
    public function __construct(
        private readonly StoreContext $context,
        private readonly StockService $stock,
    ) {}

    public function incoming(Request $request): View
    {
        return $this->renderStock($request, 'masuk');
    }

    public function outgoing(Request $request): View
    {
        return $this->renderStock($request, 'keluar');
    }

    public function history(Request $request): View
    {
        $user = $request->user();
        $shopIds = $this->context->productShopIds($request);

        $variations = ProductVariation::query()
            ->with(['product:id,name,sku,external_item_id,shop_id', 'shop:id,name,marketplace_id', 'shop.marketplace:id,code,name'])
            ->whereHas('product', fn (Builder $q) => $q
                ->where('user_id', $user->id)
                ->when($shopIds !== [], fn (Builder $qq) => $qq->whereIn('shop_id', $shopIds), fn (Builder $qq) => $qq->whereRaw('1 = 0')))
            ->orderBy('product_id')
            ->orderBy('id')
            ->get();

        $variationOptions = $variations->map(fn (ProductVariation $variation) => [
            'id' => $variation->id,
            'label' => ($variation->product?->name ?? 'Produk') . ' — ' . ($variation->isDefault() ? 'Utama' : ($variation->name ?: 'Varian')),
        ])->values();

        $dateOrNull = function (mixed $value): ?string {
            $text = is_string($value) ? trim($value) : '';

            return preg_match('/^\d{4}-\d{2}-\d{2}$/', $text) ? $text : null;
        };

        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'variation' => (int) $request->query('variation', 0),
            'type' => in_array($request->query('type'), [StockMovement::TYPE_IN, StockMovement::TYPE_OUT], true) ? (string) $request->query('type') : '',
            'category' => array_key_exists((string) $request->query('category'), StockMovement::CATEGORY_LABELS) ? (string) $request->query('category') : '',
            'date_from' => $dateOrNull($request->query('date_from')),
            'date_to' => $dateOrNull($request->query('date_to')),
            'sort' => $request->query('sort') === 'asc' ? 'asc' : 'desc',
        ];

        $query = StockMovement::query()
            ->with(['variation:id,name,sku,image_url,product_id', 'product:id,name,sku,image_url,external_item_id', 'shop:id,name'])
            ->where('user_id', $user->id)
            ->whereIn('variation_id', $variations->pluck('id')->all());

        if ($filters['q'] !== '') {
            $like = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $filters['q']).'%';
            $query->where(function (Builder $q) use ($like) {
                $q->where('reference_no', 'like', $like)
                    ->orWhere('note', 'like', $like)
                    ->orWhere('channel', 'like', $like)
                    ->orWhere('supplier_name', 'like', $like)
                    ->orWhere('purchase_order_no', 'like', $like)
                    ->orWhereHas('variation', fn (Builder $v) => $v->where('name', 'like', $like)->orWhere('sku', 'like', $like))
                    ->orWhereHas('product', fn (Builder $p) => $p->where('name', 'like', $like)->orWhere('sku', 'like', $like)->orWhere('external_item_id', 'like', $like));
            });
        }

        if ($filters['variation'] > 0) {
            $query->where('variation_id', $filters['variation']);
        }

        if ($filters['type'] !== '') {
            $query->where('type', $filters['type']);
        }

        if ($filters['category'] !== '') {
            $query->where('transaction_category', $filters['category']);
        }

        if ($filters['date_from'] !== null) {
            $query->whereDate('occurred_at', '>=', $filters['date_from']);
        }

        if ($filters['date_to'] !== null) {
            $query->whereDate('occurred_at', '<=', $filters['date_to']);
        }

        $movements = $query
            ->orderBy('occurred_at', $filters['sort'])
            ->orderBy('id', $filters['sort'])
            ->paginate(15)
            ->withQueryString();

        $filtered = $filters['q'] !== ''
            || $filters['variation'] > 0
            || $filters['type'] !== ''
            || $filters['category'] !== ''
            || $filters['date_from'] !== null
            || $filters['date_to'] !== null
            || $filters['sort'] !== 'desc';

        return view('stock.history', [
            'movements' => $movements,
            'filters' => $filters,
            'filtered' => $filtered,
            'variationOptions' => $variationOptions,
            'categoryLabels' => StockMovement::CATEGORY_LABELS,
        ]);
    }

    public function index(Request $request): View
    {
        $tab = in_array($request->query('tab'), ['masuk', 'keluar'], true) ? (string) $request->query('tab') : 'rekap';

        return $this->renderStock($request, $tab);
    }

    private function renderStock(Request $request, string $tab): View
    {
        $user = $request->user();
        $shopIds = $this->context->productShopIds($request);

        $baseQuery = ProductVariation::query()
            ->with(['product:id,name,sku,image_url,currency,shop_id,created_at,item_created_at', 'shop:id,name,external_shop_id,is_mock,marketplace_id', 'shop.marketplace:id,code,name'])
            ->whereHas('product', fn (Builder $q) => $q
                ->where('user_id', $user->id)
                ->when($shopIds !== [], fn (Builder $qq) => $qq->whereIn('shop_id', $shopIds), fn (Builder $qq) => $qq->whereRaw('1 = 0')));

        $allVariations = (clone $baseQuery)->orderBy('product_id')->orderBy('id')->get();

        $variationOptions = $allVariations->map(fn (ProductVariation $variation) => [
            'id' => $variation->id,
            'label' => ($variation->product?->name ?? 'Produk') . ' — ' . ($variation->isDefault() ? 'Utama' : ($variation->name ?: 'Varian')) . ' (stok ' . $variation->stock_available . ')',
        ])->values();

        $variationPreviews = $allVariations->mapWithKeys(function (ProductVariation $variation) {
            $status = $this->stockStatus($variation);

            return [
                $variation->id => [
                    'name' => $variation->product?->name ?? 'Produk',
                    'variation' => $variation->isDefault() ? 'Utama' : ($variation->name ?: 'Varian'),
                    'sku' => $variation->sku ?: ($variation->product?->sku ?: ($variation->product?->external_item_id ?: '—')),
                    'image_url' => $variation->image_url ?: $variation->product?->image_url,
                    'hpp' => (float) $variation->cost_price,
                    'price' => (float) $variation->price,
                    'stock' => (int) $variation->stock_available,
                    'min_stock' => (int) $variation->min_stock,
                    'stock_po' => (int) $variation->stock_po,
                    'shop' => $variation->shop?->name ?? '—',
                    'channel' => $variation->shop?->marketplace?->name ?? '—',
                    'status' => $status['code'],
                    'status_label' => $status['label'],
                ],
            ];
        })->all();

        $channelOptions = StockMovement::query()
            ->where('user_id', $user->id)
            ->whereNotNull('channel')
            ->where('channel', '!=', '')
            ->distinct()
            ->orderBy('channel')
            ->pluck('channel')
            ->all();
        $channelOptions = array_values(array_unique(array_merge($channelOptions, ['Shopee', 'TikTok', 'Manual', 'Supplier'])));

        $initialVariationId = (int) $request->query('variation', $variationOptions->first()['id'] ?? 0);
        $initialMovement = in_array($request->query('movement'), [StockMovement::TYPE_IN, StockMovement::TYPE_OUT], true) ? (string) $request->query('movement') : '';

        if (in_array($tab, ['masuk', 'keluar'], true)) {
            $supplierOptions = StockMovement::query()
                ->where('user_id', $user->id)
                ->whereNotNull('supplier_name')
                ->where('supplier_name', '!=', '')
                ->distinct()
                ->orderBy('supplier_name')
                ->pluck('supplier_name')
                ->all();

            return view('stock.movement', [
                'variationOptions' => $variationOptions,
                'variationPreviews' => $variationPreviews,
                'initialVariationId' => $initialVariationId,
                'initialMovement' => $initialMovement,
                'channelOptions' => $channelOptions,
                'supplierOptions' => $supplierOptions,
                'filters' => ['tab' => $tab],
                'selectedShop' => $this->context->selectedShop($request),
                'contextShops' => $this->context->productShops($request),
                'shopIds' => $shopIds,
            ]);
        }

        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'tab' => 'rekap',
            'stock_status' => in_array($request->query('stock_status'), ['habis', 'menipis', 'aman', 'attention'], true) ? (string) $request->query('stock_status') : '',
            'sort' => in_array($request->query('sort'), ['stock_asc', 'stock_desc', 'name_asc'], true) ? (string) $request->query('sort') : 'stock_asc',
        ];

        $summary = ['total_sku' => 0, 'aman' => 0, 'menipis' => 0, 'habis' => 0];
        $alertRows = [];

        foreach ($allVariations as $variation) {
            $status = $this->stockStatus($variation);
            $summary['total_sku']++;
            $summary[$status['code']]++;

            if ($status['code'] !== 'aman') {
                $alertRows[] = $this->stockRow($variation, $status);
            }
        }

        usort($alertRows, function (array $a, array $b): int {
            $priority = ['habis' => 0, 'menipis' => 1];
            $left = $priority[$a['status_code']] ?? 2;
            $right = $priority[$b['status_code']] ?? 2;

            return $left <=> $right ?: $a['stock'] <=> $b['stock'];
        });

        $alertsTotal = count($alertRows);
        $alerts = array_slice($alertRows, 0, 5);

        $tableQuery = clone $baseQuery;

        if ($filters['q'] !== '') {
            $like = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $filters['q']).'%';
            $tableQuery->where(function (Builder $q) use ($like) {
                $q->where('product_variations.name', 'like', $like)
                    ->orWhere('product_variations.sku', 'like', $like)
                    ->orWhereHas('product', fn (Builder $p) => $p
                        ->where('name', 'like', $like)
                        ->orWhere('sku', 'like', $like)
                        ->orWhere('external_item_id', 'like', $like));
            });
        }

        if ($filters['stock_status'] !== '') {
            $statusFilter = $filters['stock_status'];
            $tableQuery->where(function (Builder $q) use ($statusFilter) {
                if ($statusFilter === 'habis' || $statusFilter === 'attention') {
                    $q->where('stock_available', '<=', 0);
                }

                if ($statusFilter === 'menipis' || $statusFilter === 'attention') {
                    $method = $statusFilter === 'attention' ? 'orWhere' : 'where';
                    $q->{$method}(function (Builder $qq) {
                        $qq->where('stock_available', '>', 0)
                            ->whereColumn('stock_available', '<=', 'min_stock');
                    });
                }

                if ($statusFilter === 'aman') {
                    $q->whereColumn('stock_available', '>', 'min_stock');
                }
            });
        }

        if ($filters['sort'] === 'stock_desc') {
            $tableQuery->orderByDesc('stock_available');
        } elseif ($filters['sort'] === 'name_asc') {
            $tableQuery->orderBy('product_id');
        } else {
            $tableQuery->orderBy('stock_available');
        }

        $tableQuery->orderBy('product_id')->orderBy('id');

        $paginator = $tableQuery->paginate(15)->withQueryString();
        $rows = collect($paginator->items())
            ->map(fn (ProductVariation $variation) => $this->stockRow($variation, $this->stockStatus($variation)));

        $paginator->setCollection($rows);

        $filtered = $filters['q'] !== ''
            || $filters['stock_status'] !== ''
            || $filters['sort'] !== 'stock_asc';

        return view('stock.index', [
            'rows' => $paginator,
            'alerts' => $alerts,
            'alertsTotal' => $alertsTotal,
            'summary' => $summary,
            'variationOptions' => $variationOptions,
            'variationPreviews' => $variationPreviews,
            'filters' => $filters,
            'filtered' => $filtered,
            'selectedShop' => $this->context->selectedShop($request),
            'contextShops' => $this->context->productShops($request),
            'shopIds' => $shopIds,
        ]);
    }

    /**
     * @return array{code:string,label:string,tone:string}
     */
    private function stockStatus(ProductVariation $variation): array
    {
        $stock = (int) $variation->stock_available;
        $minimum = max(0, (int) $variation->min_stock);

        if ($stock <= 0) {
            return ['code' => 'habis', 'label' => 'Habis', 'tone' => 'danger'];
        }

        if ($stock <= $minimum) {
            return ['code' => 'menipis', 'label' => 'Menipis', 'tone' => 'warning'];
        }

        return ['code' => 'aman', 'label' => 'Aman', 'tone' => 'success'];
    }

    /**
     * @param  array{code:string,label:string,tone:string}  $status
     * @return array<string, mixed>
     */
    private function stockRow(ProductVariation $variation, array $status): array
    {
        $product = $variation->product;

        return [
            'variation_id' => $variation->id,
            'product_id' => $product?->id,
            'name' => $product?->name ?? 'Produk',
            'sku' => $variation->sku ?: ($product?->sku ?: ($product?->external_item_id ?: '—')),
            'variation' => $variation->isDefault() ? 'Utama' : ($variation->name ?: 'Varian'),
            'image_url' => $variation->image_url ?: $product?->image_url,
            'stock' => (int) $variation->stock_available,
            'min_stock' => max(0, (int) $variation->min_stock),
            'po' => (int) $variation->stock_po,
            'hpp' => (float) $variation->cost_price,
            'price' => (float) $variation->price,
            'shop' => $variation->shop?->name ?? '—',
            'status_code' => $status['code'],
            'status_label' => $status['label'],
            'status_tone' => $status['tone'],
            'po_in_progress' => (int) $variation->stock_available <= 0 && (int) $variation->stock_po > 0,
        ];
    }

    public function updateCost(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'variation_id' => ['required', 'integer'],
            'cost_price' => ['required', 'numeric', 'min:0', 'max:999999999999'],
        ]);

        $variation = ProductVariation::query()
            ->whereKey($validated['variation_id'])
            ->whereHas('product', fn (Builder $q) => $q->where('user_id', $request->user()->id))
            ->firstOrFail();

        $variation->update(['cost_price' => round((float) $validated['cost_price'], 2)]);

        return back()->with('success', 'HPP produk berhasil diperbarui.');
    }

    public function updateMinimum(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'variation_id' => ['required', 'integer'],
            'min_stock' => ['required', 'integer', 'min:0', 'max:1000000000'],
        ]);

        $variation = ProductVariation::query()
            ->whereKey($validated['variation_id'])
            ->whereHas('product', fn (Builder $q) => $q->where('user_id', $request->user()->id))
            ->firstOrFail();

        $variation->update(['min_stock' => (int) $validated['min_stock']]);

        return back()->with('success', 'Stok minimum berhasil diperbarui.');
    }

    public function destroyMovement(Request $request, int $movement): RedirectResponse
    {
        $stockMovement = StockMovement::query()
            ->whereKey($movement)
            ->whereHas('product', fn (Builder $q) => $q->where('user_id', $request->user()->id))
            ->firstOrFail();

        $this->stock->deleteMovement($stockMovement);

        return back()->with('success', 'Transaksi stok berhasil dihapus dan stok utama disesuaikan.');
    }

    public function updatePo(Request $request, ProductCatalogService $catalog): RedirectResponse
    {
        $validated = $request->validate([
            'variation_id' => ['required', 'integer'],
            'stock_po' => ['required', 'integer', 'min:0', 'max:1000000000'],
        ]);

        $variation = ProductVariation::query()
            ->whereKey($validated['variation_id'])
            ->whereHas('product', fn (Builder $q) => $q->where('user_id', $request->user()->id))
            ->with('product')
            ->firstOrFail();

        $catalog->updatePo($variation->product, [
            ['id' => $variation->id, 'stock_po' => (int) $validated['stock_po']],
        ]);

        return back()->with('success', 'Stok PO berhasil diperbarui.');
    }

    public function storeMovement(Request $request): RedirectResponse
    {
        $incomingCategories = StockService::INCOMING_CATEGORIES;
        $outgoingCategories = StockService::OUTGOING_CATEGORIES;

        $validated = $request->validate([
            'variation_id' => ['required', 'integer'],
            'type' => ['required', Rule::in([StockMovement::TYPE_IN, StockMovement::TYPE_OUT])],
            'transaction_category' => ['nullable', 'string', Rule::in(array_merge($incomingCategories, $outgoingCategories))],
            'quantity' => ['required', 'integer', 'min:1', 'max:100000000'],
            'unit_cost' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
            'unit_price' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
            'discount' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
            'extra_cost' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
            'reference_no' => ['nullable', 'string', 'max:191'],
            'channel' => ['nullable', 'string', 'max:40'],
            'supplier_name' => ['nullable', 'string', 'max:191'],
            'purchase_order_no' => ['nullable', 'string', 'max:191'],
            'note' => ['nullable', 'string', 'max:500'],
            'condition' => ['nullable', Rule::in(['sellable', 'damaged', 'unsellable'])],
            'damage_type' => ['nullable', 'string', 'max:120'],
            'internal_purpose' => ['nullable', 'string', 'max:191'],
            'lost_reason' => ['nullable', 'string', 'max:191'],
            'attachment' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:4096'],
            'idempotency_key' => ['nullable', 'string', 'max:80'],
            'occurred_at' => ['nullable', 'date', 'before_or_equal:today'],
        ]);

        $type = $validated['type'];
        $category = $validated['transaction_category'] ?? null;
        $category = $category ?: ($type === StockMovement::TYPE_IN ? 'purchase' : 'sale_manual');

        $allowed = $type === StockMovement::TYPE_IN ? $incomingCategories : $outgoingCategories;
        if (! in_array($category, $allowed, true)) {
            throw ValidationException::withMessages([
                'transaction_category' => 'Kategori transaksi tidak sesuai dengan arah pergerakan stok.',
            ]);
        }

        $userId = (int) $request->user()->id;

        $variation = ProductVariation::query()
            ->whereKey($validated['variation_id'])
            ->whereHas('product', fn (Builder $q) => $q->where('user_id', $userId))
            ->firstOrFail();

        $referenceNo = trim((string) ($validated['reference_no'] ?? ''));
        if ($category === 'marketplace_order' && $referenceNo !== '') {
            $alreadyReduced = StockMovement::query()
                ->where('variation_id', $variation->id)
                ->where('type', StockMovement::TYPE_OUT)
                ->where('reference_no', $referenceNo)
                ->where(function (Builder $q) {
                    $q->where('source', 'order')->orWhere('transaction_category', 'marketplace_order');
                })
                ->exists();

            if ($alreadyReduced) {
                throw ValidationException::withMessages([
                    'reference_no' => 'Pesanan marketplace dengan nomor ini sudah mengurangi stok. Transaksi tidak dicatat ulang untuk mencegah stok ganda.',
                ]);
            }
        }

        $condition = $validated['condition'] ?? 'sellable';
        $affectsStock = ! ($category === 'customer_return' && in_array($condition, ['damaged', 'unsellable'], true));
        $metadata = [
            'condition' => $condition,
            'damage_type' => $validated['damage_type'] ?? null,
            'internal_purpose' => $validated['internal_purpose'] ?? null,
            'lost_reason' => $validated['lost_reason'] ?? null,
        ];
        $metadata = array_filter($metadata, fn ($value) => $value !== null && $value !== '');

        $attachmentPath = null;
        if ($request->hasFile('attachment')) {
            $file = $request->file('attachment');
            $directory = public_path('uploads/stock');
            if (! is_dir($directory)) {
                mkdir($directory, 0775, true);
            }
            $filename = Str::uuid()->toString().'.'.($file->extension() ?: 'bin');
            $file->move($directory, $filename);
            $attachmentPath = 'uploads/stock/'.$filename;
        }

        $channel = trim((string) ($validated['channel'] ?? ''));
        if ($channel === '') {
            $channel = match ($category) {
                'purchase' => 'Supplier',
                'marketplace_order' => 'Marketplace',
                'sale_manual' => 'Manual',
                default => null,
            };
        }

        $movement = $this->stock->record($variation, array_merge($validated, [
            'transaction_category' => $category,
            'source' => 'manual',
            'channel' => $channel,
            'metadata' => $metadata,
            'affects_stock' => $affectsStock,
            'attachment_path' => $attachmentPath,
        ]));

        $label = StockMovement::CATEGORY_LABELS[$category] ?? ($type === StockMovement::TYPE_IN ? 'Barang masuk' : 'Barang keluar');
        $message = $movement->wasRecentlyCreated
            ? $label.' berhasil dicatat. Stok utama sudah diperbarui.'
            : 'Transaksi yang sama sudah tercatat sebelumnya, tidak ada stok yang diubah lagi.';

        return back()->with('success', $message);
    }
}
