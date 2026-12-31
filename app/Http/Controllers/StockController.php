<?php

namespace App\Http\Controllers;

use App\Models\ProductVariation;
use App\Models\StockMovement;
use App\Models\StockMovementAttachment;
use App\Models\StockMovementAudit;
use App\Models\User;
use App\Services\Product\ProductCatalogService;
use App\Services\Product\StockService;
use App\Services\Stock\StockMovementExcelExporter;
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
        $filters = $this->historyFilters($request);
        $variations = $this->historyVariations($user->id, $shopIds, $filters['product']);

        $variationOptions = $variations->map(fn (ProductVariation $variation) => [
            'id' => $variation->id,
            'label' => ($variation->product?->name ?? 'Produk') . ' — ' . ($variation->isDefault() ? 'Utama' : ($variation->name ?: 'Varian')),
        ])->values();

        $query = $this->historyQuery((int) $user->id, $variations, $filters);

        $summary = [
            'count' => (clone $query)->count(),
            'in_qty' => (int) (clone $query)->where('type', StockMovement::TYPE_IN)->sum('quantity'),
            'out_qty' => (int) (clone $query)->where('type', StockMovement::TYPE_OUT)->sum('quantity'),
            'purchase_value' => (float) (clone $query)->where('transaction_category', 'purchase')->sum('total_amount'),
            'sales_value' => (float) (clone $query)->whereIn('transaction_category', ['sale_manual', 'marketplace_order'])->sum('total_amount'),
        ];

        $movements = $query
            ->withCount('attachments')
            ->orderBy('occurred_at', $filters['sort'])
            ->orderBy('id', $filters['sort'])
            ->paginate(15)
            ->withQueryString();

        $filtered = $filters['q'] !== ''
            || $filters['variation'] > 0
            || $filters['product'] > 0
            || $filters['type'] !== ''
            || $filters['category'] !== ''
            || $filters['supplier'] !== ''
            || $filters['channel'] !== ''
            || $filters['user'] > 0
            || $filters['status'] !== ''
            || $filters['date_from'] !== null
            || $filters['date_to'] !== null
            || $filters['sort'] !== 'desc';

        $supplierOptions = StockMovement::query()
            ->where('user_id', $user->id)
            ->whereNotNull('supplier_name')
            ->where('supplier_name', '!=', '')
            ->distinct()
            ->orderBy('supplier_name')
            ->pluck('supplier_name')
            ->all();

        $channelOptions = StockMovement::query()
            ->where('user_id', $user->id)
            ->whereNotNull('channel')
            ->where('channel', '!=', '')
            ->distinct()
            ->orderBy('channel')
            ->pluck('channel')
            ->all();

        $userIds = StockMovement::query()
            ->where('user_id', $user->id)
            ->whereNotNull('user_id')
            ->distinct()
            ->pluck('user_id')
            ->all();
        $userOptions = User::query()->whereIn('id', $userIds)->orderBy('name')->get(['id', 'name']);

        return view('stock.history', [
            'movements' => $movements,
            'filters' => $filters,
            'filtered' => $filtered,
            'summary' => $summary,
            'variationOptions' => $variationOptions,
            'categoryLabels' => StockMovement::CATEGORY_LABELS,
            'statusLabels' => StockMovement::STATUS_LABELS,
            'supplierOptions' => $supplierOptions,
            'channelOptions' => $channelOptions,
            'userOptions' => $userOptions,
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
                    'sku' => $variation->sku ?: ($variation->product?->sku ?: ''),
                    'image_url' => $variation->image_url ?: $variation->product?->image_url,
                    'hpp' => (float) $variation->cost_price,
                    'price' => (float) $variation->price,
                    'stock' => max(0, (int) $variation->stock_available),
                    'backorder' => max(0, (int) $variation->backorder_qty),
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

        $initialVariationId = (int) $request->query('variation', 0);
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

        $filters = $this->stockListingFilters($request);

        $summary = ['total_sku' => 0, 'aman' => 0, 'menipis' => 0, 'habis' => 0, 'backorder' => 0];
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
            $priority = ['backorder' => 0, 'habis' => 1, 'menipis' => 2];
            $left = $priority[$a['status_code']] ?? 2;
            $right = $priority[$b['status_code']] ?? 2;

            return $left <=> $right ?: $a['stock'] <=> $b['stock'];
        });

        $alertsTotal = count($alertRows);
        $alerts = $alertRows;

        $tableQuery = $this->stockListingQuery((int) $user->id, $shopIds, $filters);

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
        $stock = max(0, (int) $variation->stock_available);
        $backorder = max(0, (int) $variation->backorder_qty);
        $minimum = max(0, (int) $variation->min_stock);

        if ($backorder > 0) {
            return ['code' => 'backorder', 'label' => 'Backorder', 'tone' => 'orange'];
        }

        if ($stock === 0) {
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
    private function stockListingFilters(Request $request): array
    {
        return [
            'q' => trim((string) $request->query('q', '')),
            'tab' => 'rekap',
            'stock_status' => in_array($request->query('stock_status'), ['habis', 'menipis', 'aman', 'backorder', 'attention'], true) ? (string) $request->query('stock_status') : '',
            'sort' => in_array($request->query('sort'), ['stock_asc', 'stock_desc', 'name_asc'], true) ? (string) $request->query('sort') : 'stock_asc',
        ];
    }

    private function stockListingQuery(int $userId, array $shopIds, array $filters): Builder
    {
        $query = ProductVariation::query()
            ->with(['product:id,name,sku,image_url,currency,shop_id,created_at,item_created_at', 'shop:id,name,external_shop_id,is_mock,marketplace_id', 'shop.marketplace:id,code,name'])
            ->whereHas('product', fn (Builder $q) => $q
                ->where('user_id', $userId)
                ->when($shopIds !== [], fn (Builder $qq) => $qq->whereIn('shop_id', $shopIds), fn (Builder $qq) => $qq->whereRaw('1 = 0')));

        if ($filters['q'] !== '') {
            $like = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $filters['q']).'%';
            $query->where(function (Builder $q) use ($like) {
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
            $query->where(function (Builder $q) use ($statusFilter) {
                if ($statusFilter === 'backorder' || $statusFilter === 'attention') {
                    $q->where('backorder_qty', '>', 0);
                }

                if ($statusFilter === 'habis' || $statusFilter === 'attention') {
                    $method = $statusFilter === 'attention' ? 'orWhere' : 'where';
                    $q->{$method}(function (Builder $qq) {
                        $qq->where('stock_available', '<=', 0)->where('backorder_qty', '<=', 0);
                    });
                }

                if ($statusFilter === 'menipis' || $statusFilter === 'attention') {
                    $method = $statusFilter === 'attention' ? 'orWhere' : 'where';
                    $q->{$method}(function (Builder $qq) {
                        $qq->where('stock_available', '>', 0)
                            ->where('backorder_qty', '<=', 0)
                            ->whereColumn('stock_available', '<=', 'min_stock');
                    });
                }

                if ($statusFilter === 'aman') {
                    $q->whereColumn('stock_available', '>', 'min_stock')
                        ->where('backorder_qty', '<=', 0);
                }
            });
        }

        if ($filters['sort'] === 'stock_desc') {
            $query->orderByDesc('stock_available');
        } elseif ($filters['sort'] === 'name_asc') {
            $query->orderBy('product_id');
        } else {
            $query->orderBy('stock_available');
        }

        return $query->orderBy('product_id')->orderBy('id');
    }

    private function stockRow(ProductVariation $variation, array $status): array
    {
        $product = $variation->product;

        return [
            'variation_id' => $variation->id,
            'product_id' => $product?->id,
            'name' => $product?->name ?? 'Produk',
            'sku' => $variation->sku ?: ($product?->sku ?: ''),
            'variation' => $variation->isDefault() ? 'Utama' : ($variation->name ?: 'Varian'),
            'image_url' => $variation->image_url ?: $product?->image_url,
            'stock' => max(0, (int) $variation->stock_available),
            'backorder' => max(0, (int) $variation->backorder_qty),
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
        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $stockMovement = $this->ownedMovement($request, $movement);
        $this->stock->cancelMovement(
            $stockMovement,
            (int) $request->user()->id,
            $validated['reason'] ?? 'Dibatalkan oleh pengguna.'
        );

        return back()->with('success', 'Transaksi stok berhasil dibatalkan dan stok utama disesuaikan.');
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

    public function exportHistory(Request $request)
    {
        $user = $request->user();
        $shopIds = $this->context->productShopIds($request);
        $filters = $this->historyFilters($request);
        $variations = $this->historyVariations($user->id, $shopIds, $filters['product']);
        $movements = $this->historyQuery((int) $user->id, $variations, $filters)
            ->with(['variation:id,name,sku,product_id', 'product:id,name,sku,external_item_id', 'user:id,name'])
            ->orderBy('occurred_at', $filters['sort'])
            ->orderBy('id', $filters['sort'])
            ->limit(5000)
            ->get();

        $filename = 'riwayat-stok-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($movements) {
            $output = fopen('php://output', 'w');
            fwrite($output, "\xEF\xBB\xBF");
            fputcsv($output, [
                'No Transaksi', 'Tanggal', 'Arah', 'Kategori', 'Referensi', 'Supplier', 'No PO',
                'Produk', 'Variasi', 'SKU', 'Jumlah', 'Stok Sebelum', 'Stok Sesudah',
                'Harga Satuan', 'Total', 'Kanal', 'Status', 'Catatan', 'Dibuat Oleh',
            ]);

            foreach ($movements as $movement) {
                $isIn = $movement->type === StockMovement::TYPE_IN;
                $isSale = in_array($movement->transaction_category, ['sale_manual', 'marketplace_order'], true);
                $unitValue = $isIn
                    ? (float) $movement->unit_cost
                    : ($isSale ? (float) $movement->unit_price : (float) $movement->unit_cost);

                fputcsv($output, [
                    $movement->transaction_no ?: 'STK-'.str_pad((string) $movement->id, 6, '0', STR_PAD_LEFT),
                    optional($movement->occurred_at)->format('Y-m-d') ?? '',
                    $isIn ? 'Barang Masuk' : 'Barang Keluar',
                    $movement->categoryLabel(),
                    $movement->reference_no ?? '',
                    $movement->supplier_name ?? '',
                    $movement->purchase_order_no ?? '',
                    $movement->product?->name ?? '',
                    $movement->variation?->isDefault() ? 'Utama' : ($movement->variation?->name ?? ''),
                    $movement->variation?->sku ?: ($movement->product?->sku ?? ''),
                    (int) $movement->quantity,
                    (int) $movement->stock_before,
                    (int) $movement->stock_after,
                    $unitValue,
                    (float) $movement->total_amount,
                    $movement->channel ?? '',
                    $movement->statusLabel(),
                    $movement->note ?? '',
                    $movement->user?->name ?? '',
                ]);
            }

            fclose($output);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function exportMovements(Request $request, StockMovementExcelExporter $exporter)
    {
        $filters = $this->historyFilters($request);
        $type = $filters['type'] !== '' ? $filters['type'] : null;
        $shopIds = $this->context->productShopIds($request);
        $binary = $exporter->build((int) $request->user()->id, $shopIds, $type, $filters);
        $suffix = $type === StockMovement::TYPE_IN ? 'masuk' : ($type === StockMovement::TYPE_OUT ? 'keluar' : 'masuk-keluar');
        $filename = 'rekap-barang-'.$suffix.'-'.now()->format('Ymd-His').'.xlsx';

        return response()->streamDownload(function () use ($binary) {
            echo $binary;
        }, $filename, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    public function exportStock(Request $request)
    {
        $user = $request->user();
        $shopIds = $this->context->productShopIds($request);
        $filters = $this->stockListingFilters($request);
        $variations = $this->stockListingQuery((int) $user->id, $shopIds, $filters)
            ->limit(5000)
            ->get();

        $filename = 'daftar-stok-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($variations) {
            $output = fopen('php://output', 'w');
            fwrite($output, "\xEF\xBB\xBF");
            fputcsv($output, [
                'Produk', 'Variasi', 'SKU', 'Toko', 'Stok Utama', 'Stok Minimum', 'Stok PO',
                'Status', 'HPP', 'Harga Jual', 'Nilai Stok',
            ]);

            foreach ($variations as $variation) {
                $row = $this->stockRow($variation, $this->stockStatus($variation));
                fputcsv($output, [
                    $row['name'],
                    $row['variation'],
                    $row['sku'],
                    $row['shop'],
                    $row['stock'],
                    $row['min_stock'],
                    $row['po'],
                    $row['status_label'],
                    $row['hpp'],
                    $row['price'],
                    $row['stock'] * $row['hpp'],
                ]);
            }

            fclose($output);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function exportStockExcel(Request $request, StockMovementExcelExporter $exporter)
    {
        $user = $request->user();
        $shopIds = $this->context->productShopIds($request);
        $filters = $this->stockListingFilters($request);
        $rows = $this->stockListingQuery((int) $user->id, $shopIds, $filters)
            ->limit(5000)
            ->get()
            ->map(fn (ProductVariation $variation) => $this->stockRow($variation, $this->stockStatus($variation)))
            ->all();
        $binary = $exporter->buildStockList($rows);
        $filename = 'daftar-stok-'.now()->format('Ymd-His').'.xlsx';

        return response()->streamDownload(function () use ($binary) {
            echo $binary;
        }, $filename, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    public function movementDetail(Request $request, int $movement)
    {
        $stockMovement = $this->ownedMovement($request, $movement)->load([
            'product', 'variation.shop', 'variation.product', 'shop', 'user',
            'cancelledBy', 'correctedBy', 'attachments', 'audits.user',
        ]);

        return response()->json($this->serializeMovement($stockMovement));
    }

    public function attachment(Request $request, StockMovementAttachment $attachment)
    {
        $attachment->loadMissing('movement.product');
        abort_unless((int) $attachment->movement?->product?->user_id === (int) $request->user()->id, 403);

        $path = public_path($attachment->file_path);
        abort_unless(is_file($path), 404);

        if ($request->boolean('download')) {
            return response()->download($path, $attachment->original_name ?: basename($path));
        }

        return response()->file($path, ['Content-Type' => $attachment->mime_type ?: 'application/octet-stream']);
    }

    public function legacyAttachment(Request $request, int $movement)
    {
        $stockMovement = $this->ownedMovement($request, $movement);
        abort_unless($stockMovement->attachment_path, 404);
        $path = public_path($stockMovement->attachment_path);
        abort_unless(is_file($path), 404);

        if ($request->boolean('download')) {
            return response()->download($path, basename($path));
        }

        return response()->file($path);
    }

    public function updateMovement(Request $request, int $movement): RedirectResponse|\Illuminate\Http\JsonResponse
    {
        $validated = $request->validate([
            'correction_reason' => ['required', 'string', 'max:500'],
            'transaction_category' => ['nullable', 'string', Rule::in(array_merge(StockService::INCOMING_CATEGORIES, StockService::OUTGOING_CATEGORIES))],
            'quantity' => ['nullable', 'integer', 'min:1', 'max:100000000'],
            'reference_no' => ['nullable', 'string', 'max:191'],
            'supplier_name' => ['nullable', 'string', 'max:191'],
            'purchase_order_no' => ['nullable', 'string', 'max:191'],
            'note' => ['nullable', 'string', 'max:500'],
            'discount' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
            'extra_cost' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
            'attachments' => ['nullable', 'array', 'max:3'],
            'attachments.*' => ['file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:4096'],
            'remove_attachments' => ['nullable', 'array'],
            'remove_attachments.*' => ['integer'],
        ]);

        $stockMovement = $this->ownedMovement($request, $movement);
        $existingAttachments = $stockMovement->attachments()->get();
        $removeIds = collect($validated['remove_attachments'] ?? [])
            ->map(fn ($id) => (int) $id)
            ->intersect($existingAttachments->pluck('id'))
            ->values();
        $newFiles = $request->file('attachments', []);
        if (! is_array($newFiles)) {
            $newFiles = [$newFiles];
        }
        $newFiles = array_values(array_filter($newFiles, fn ($file) => $file && $file->isValid()));

        $legacyCount = $stockMovement->attachment_path ? 1 : 0;
        $beforeCount = $existingAttachments->count() + $legacyCount;
        $afterCount = ($existingAttachments->count() - $removeIds->count()) + $legacyCount + count($newFiles);

        if ($afterCount > 3) {
            throw ValidationException::withMessages([
                'attachments' => 'Total lampiran maksimal 3 file.',
            ]);
        }

        $payload = $validated;
        unset($payload['attachments'], $payload['remove_attachments']);
        $payload['attachment_changes'] = $removeIds->isNotEmpty() || $newFiles !== [];
        $payload['attachment_count_before'] = $beforeCount;
        $payload['attachment_count_after'] = $afterCount;

        $updated = $this->stock->correctMovement($stockMovement, $payload, (int) $request->user()->id);

        foreach ($removeIds as $attachmentId) {
            $attachment = $existingAttachments->firstWhere('id', $attachmentId);
            if (! $attachment) {
                continue;
            }
            $path = public_path($attachment->file_path);
            if (is_file($path)) {
                @unlink($path);
            }
            $attachment->delete();
        }

        if ($newFiles !== []) {
            $directory = public_path('uploads/stock');
            if (! is_dir($directory)) {
                mkdir($directory, 0775, true);
            }

            foreach ($newFiles as $file) {
                $originalName = $file->getClientOriginalName();
                $mimeType = $file->getClientMimeType();
                $size = $file->getSize();
                $filename = Str::uuid()->toString().'.'.($file->extension() ?: 'bin');
                $file->move($directory, $filename);
                $updated->attachments()->create([
                    'file_path' => 'uploads/stock/'.$filename,
                    'original_name' => $originalName,
                    'mime_type' => $mimeType,
                    'size' => $size,
                ]);
            }
        }

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Transaksi berhasil dikoreksi.',
                'movement' => $this->serializeMovement($updated->refresh()->load([
                    'product', 'variation.shop', 'variation.product', 'shop', 'user',
                    'cancelledBy', 'correctedBy', 'attachments', 'audits.user',
                ])),
            ]);
        }

        return back()->with('success', 'Transaksi berhasil dikoreksi.');
    }

    public function cancelMovement(Request $request, int $movement): RedirectResponse|\Illuminate\Http\JsonResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $stockMovement = $this->ownedMovement($request, $movement);
        $this->stock->cancelMovement($stockMovement, (int) $request->user()->id, $validated['reason']);

        if ($request->expectsJson()) {
            return response()->json(['message' => 'Transaksi berhasil dibatalkan dan stok disesuaikan.']);
        }

        return back()->with('success', 'Transaksi berhasil dibatalkan dan stok disesuaikan.');
    }

    private function historyFilters(Request $request): array
    {
        $dateOrNull = function (mixed $value): ?string {
            $text = is_string($value) ? trim($value) : '';

            return preg_match('/^\d{4}-\d{2}-\d{2}$/', $text) ? $text : null;
        };

        $category = (string) $request->query('category', '');
        $status = (string) $request->query('status', '');

        return [
            'q' => trim((string) $request->query('q', '')),
            'variation' => (int) $request->query('variation', 0),
            'product' => (int) $request->query('product', 0),
            'type' => in_array($request->query('type'), [StockMovement::TYPE_IN, StockMovement::TYPE_OUT], true) ? (string) $request->query('type') : '',
            'category' => array_key_exists($category, StockMovement::CATEGORY_LABELS) ? $category : '',
            'supplier' => trim((string) $request->query('supplier', '')),
            'channel' => trim((string) $request->query('channel', '')),
            'user' => (int) $request->query('user', 0),
            'status' => array_key_exists($status, StockMovement::STATUS_LABELS) ? $status : '',
            'date_from' => $dateOrNull($request->query('date_from')),
            'date_to' => $dateOrNull($request->query('date_to')),
            'sort' => $request->query('sort') === 'asc' ? 'asc' : 'desc',
        ];
    }

    private function historyVariations(int $userId, array $shopIds, int $productId)
    {
        return ProductVariation::query()
            ->with(['product:id,name,sku,external_item_id,shop_id', 'shop:id,name,marketplace_id', 'shop.marketplace:id,code,name'])
            ->whereHas('product', fn (Builder $q) => $q
                ->where('user_id', $userId)
                ->when($shopIds !== [], fn (Builder $qq) => $qq->whereIn('shop_id', $shopIds), fn (Builder $qq) => $qq->whereRaw('1 = 0')))
            ->when($productId > 0, fn (Builder $q) => $q->where('product_id', $productId))
            ->orderBy('product_id')
            ->orderBy('id')
            ->get();
    }

    private function historyQuery(int $userId, $variations, array $filters): Builder
    {
        $query = StockMovement::query()
            ->with(['variation:id,name,sku,image_url,product_id', 'product:id,name,sku,image_url,external_item_id', 'shop:id,name', 'user:id,name,email'])
            ->where('user_id', $userId)
            ->whereIn('variation_id', $variations->pluck('id')->all());

        if ($filters['q'] !== '') {
            $like = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $filters['q']).'%';
            $query->where(function (Builder $q) use ($like) {
                $q->where('transaction_no', 'like', $like)
                    ->orWhere('reference_no', 'like', $like)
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

        if ($filters['supplier'] !== '') {
            $query->where('supplier_name', $filters['supplier']);
        }

        if ($filters['channel'] !== '') {
            $query->where('channel', $filters['channel']);
        }

        if ($filters['user'] > 0) {
            $query->where('user_id', $filters['user']);
        }

        if ($filters['status'] !== '') {
            $query->where('status', $filters['status']);
        }

        if ($filters['date_from'] !== null) {
            $query->whereDate('occurred_at', '>=', $filters['date_from']);
        }

        if ($filters['date_to'] !== null) {
            $query->whereDate('occurred_at', '<=', $filters['date_to']);
        }

        return $query;
    }

    private function ownedMovement(Request $request, int $movement): StockMovement
    {
        return StockMovement::query()
            ->whereKey($movement)
            ->whereHas('product', fn (Builder $q) => $q->where('user_id', $request->user()->id))
            ->firstOrFail();
    }

    public function movementDetailPage(Request $request, int $movement): View
    {
        $stockMovement = $this->ownedMovement($request, $movement)->load([
            'product', 'variation.shop', 'variation.product', 'shop', 'user',
            'cancelledBy', 'correctedBy', 'attachments', 'audits.user',
        ]);

        $allowedCategories = $stockMovement->type === StockMovement::TYPE_IN
            ? StockService::INCOMING_CATEGORIES
            : StockService::OUTGOING_CATEGORIES;

        return view('stock.movement-detail', [
            'movement' => $stockMovement,
            'detail' => $this->serializeMovement($stockMovement),
            'categoryLabels' => StockMovement::CATEGORY_LABELS,
            'allowedCategories' => $allowedCategories,
        ]);
    }

    private function serializeMovement(StockMovement $movement): array
    {
        $variation = $movement->variation;
        $product = $movement->product;
        $shop = $variation?->shop ?? $movement->shop;
        $metadata = is_array($movement->metadata) ? $movement->metadata : [];
        $isIn = $movement->type === StockMovement::TYPE_IN;
        $isSale = in_array($movement->transaction_category, ['sale_manual', 'marketplace_order'], true);
        $isPurchase = $movement->transaction_category === 'purchase';
        $quantity = (int) $movement->quantity;
        $hasSnapshot = ! ((int) $movement->stock_before === 0 && (int) $movement->stock_after === 0 && $movement->metadata === null);
        $stockDelta = $hasSnapshot
            ? (int) $movement->stock_after - (int) $movement->stock_before
            : ($isIn ? $quantity : -$quantity);

        $attachments = $movement->attachments->map(function (StockMovementAttachment $attachment) {
            $extension = strtolower(pathinfo($attachment->file_path, PATHINFO_EXTENSION));
            $isImage = in_array($extension, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true);

            return [
                'id' => $attachment->id,
                'name' => $attachment->original_name ?: basename($attachment->file_path),
                'mime_type' => $attachment->mime_type ?: $extension,
                'extension' => $extension,
                'size' => $attachment->size,
                'is_image' => $isImage,
                'url' => route('stock.attachments.show', $attachment->id),
                'download_url' => route('stock.attachments.show', ['attachment' => $attachment->id, 'download' => 1]),
            ];
        })->values()->all();

        if ($attachments === [] && $movement->attachment_path) {
            $extension = strtolower(pathinfo($movement->attachment_path, PATHINFO_EXTENSION));
            $isImage = in_array($extension, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true);
            $attachments[] = [
                'id' => null,
                'name' => basename($movement->attachment_path),
                'mime_type' => $extension,
                'extension' => $extension,
                'size' => is_file(public_path($movement->attachment_path)) ? filesize(public_path($movement->attachment_path)) : null,
                'is_image' => $isImage,
                'url' => route('stock.movements.legacy-attachment', $movement->id),
                'download_url' => route('stock.movements.legacy-attachment', ['movement' => $movement->id, 'download' => 1]),
            ];
        }

        $auditEvents = $movement->audits->map(function (StockMovementAudit $audit) {
            return [
                'action' => $audit->action,
                'action_label' => match ($audit->action) {
                    'created' => 'Transaksi dibuat',
                    'corrected' => 'Transaksi dikoreksi',
                    'cancelled' => 'Transaksi dibatalkan',
                    default => ucfirst((string) $audit->action),
                },
                'user_name' => $audit->user?->name ?? 'Sistem',
                'user_email' => $audit->user?->email,
                'created_at' => optional($audit->created_at)->toIso8601String(),
                'created_at_label' => optional($audit->created_at)?->locale('id')?->translatedFormat('d F Y, H:i'),
                'reason' => $audit->reason,
                'changes' => $audit->changes,
            ];
        })->values()->all();

        if (! $movement->audits->contains('action', 'created')) {
            array_unshift($auditEvents, [
                'action' => 'created',
                'action_label' => 'Transaksi dibuat',
                'user_name' => $movement->user?->name ?? 'Sistem',
                'user_email' => $movement->user?->email,
                'created_at' => optional($movement->created_at)->toIso8601String(),
                'created_at_label' => optional($movement->created_at)?->locale('id')?->translatedFormat('d F Y, H:i'),
                'reason' => null,
                'changes' => null,
            ]);
        }

        $expenseReason = $metadata['internal_purpose'] ?? $metadata['damage_type'] ?? $metadata['lost_reason'] ?? null;
        if (! $expenseReason && $movement->transaction_category === 'customer_return' && ($metadata['condition'] ?? null) && $metadata['condition'] !== 'sellable') {
            $expenseReason = 'Barang retur tidak layak jual';
        }

        $isAutomaticOrder = $movement->source === 'order' || $movement->transaction_category === 'marketplace_order';
        $canMutate = $movement->status !== 'cancelled' && ! $isAutomaticOrder;

        return [
            'id' => $movement->id,
            'transaction_no' => $movement->transaction_no ?: 'STK-'.str_pad((string) $movement->id, 6, '0', STR_PAD_LEFT),
            'type' => $movement->type,
            'type_label' => $isIn ? 'Barang Masuk' : 'Barang Keluar',
            'transaction_category' => $movement->transaction_category,
            'category_label' => $movement->categoryLabel(),
            'occurred_at' => optional($movement->occurred_at)->toDateString(),
            'occurred_at_label' => optional($movement->occurred_at)?->locale('id')?->translatedFormat('d F Y'),
            'created_at' => optional($movement->created_at)->toIso8601String(),
            'created_at_label' => optional($movement->created_at)?->locale('id')?->translatedFormat('d F Y, H:i'),
            'updated_at_label' => optional($movement->updated_at)?->locale('id')?->translatedFormat('d F Y, H:i'),
            'status' => $movement->status ?: 'recorded',
            'status_label' => $movement->statusLabel(),
            'source' => $movement->source,
            'source_label' => $isAutomaticOrder ? 'Order Marketplace' : ($movement->source === 'manual' ? 'Input Manual' : ($movement->source ?: 'Manual')),
            'reference_no' => $movement->reference_no,
            'channel' => $movement->channel,
            'supplier_name' => $movement->supplier_name,
            'purchase_order_no' => $movement->purchase_order_no,
            'note' => $movement->note,
            'product' => [
                'id' => $product?->id,
                'name' => $product?->name ?? 'Produk',
                'sku' => $variation?->sku ?: ($product?->sku ?: ($product?->external_item_id ?: '—')),
                'image_url' => $variation?->image_url ?: $product?->image_url,
            ],
            'variation' => [
                'id' => $variation?->id,
                'name' => $variation ? ($variation->isDefault() ? 'Utama' : ($variation->name ?: 'Varian')) : '—',
                'sku' => $variation?->sku ?: ($product?->sku ?: ''),
                'min_stock' => $variation?->min_stock,
            ],
            'warehouse' => $shop?->name ?? 'Gudang Utama',
            'stock' => [
                'before' => (int) $movement->stock_before,
                'after' => (int) $movement->stock_after,
                'quantity' => $quantity,
                'delta' => $stockDelta,
                'has_snapshot' => $hasSnapshot,
                'affects_stock' => ! array_key_exists('affects_stock', $metadata) || (bool) $metadata['affects_stock'],
            ],
            'finance' => [
                'is_purchase' => $isPurchase,
                'is_sale' => $isSale,
                'unit_cost' => (float) $movement->unit_cost,
                'unit_price' => (float) $movement->unit_price,
                'total_amount' => (float) $movement->total_amount,
                'discount' => (float) ($metadata['discount'] ?? 0),
                'extra_cost' => (float) ($metadata['extra_cost'] ?? 0),
                'total_cost' => round($quantity * (float) $movement->unit_cost, 2),
                'supplier' => $movement->supplier_name,
                'reason' => $expenseReason ?: $movement->note,
            ],
            'attachments' => $attachments,
            'activity' => $auditEvents,
            'cancelled' => [
                'at' => optional($movement->cancelled_at)?->locale('id')?->translatedFormat('d F Y, H:i'),
                'by' => $movement->cancelledBy?->name,
                'reason' => $movement->cancel_reason,
            ],
            'corrected' => [
                'at' => optional($movement->corrected_at)?->locale('id')?->translatedFormat('d F Y, H:i'),
                'by' => $movement->correctedBy?->name,
                'reason' => $movement->correction_reason,
            ],
            'can_correct' => $canMutate,
            'can_cancel' => $canMutate,
            'correction' => [
                'transaction_category' => $movement->transaction_category,
                'quantity' => $quantity,
                'reference_no' => $movement->reference_no,
                'supplier_name' => $movement->supplier_name,
                'purchase_order_no' => $movement->purchase_order_no,
                'discount' => (float) ($metadata['discount'] ?? 0),
                'extra_cost' => (float) ($metadata['extra_cost'] ?? 0),
                'note' => $movement->note,
            ],
        ];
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
            'attachments' => ['nullable', 'array', 'max:3'],
            'attachments.*' => ['file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:4096'],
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

        $directory = public_path('uploads/stock');
        if (! is_dir($directory)) {
            mkdir($directory, 0775, true);
        }

        $attachmentPath = null;
        $pendingAttachments = [];

        if ($request->hasFile('attachment')) {
            $file = $request->file('attachment');
            $filename = Str::uuid()->toString().'.'.($file->extension() ?: 'bin');
            $file->move($directory, $filename);
            $attachmentPath = 'uploads/stock/'.$filename;
        }

        $uploadedFiles = $request->file('attachments', []);
        if (! is_array($uploadedFiles)) {
            $uploadedFiles = [$uploadedFiles];
        }

        foreach ($uploadedFiles as $file) {
            if (! $file || ! $file->isValid()) {
                continue;
            }

            $originalName = $file->getClientOriginalName();
            $mimeType = $file->getClientMimeType();
            $size = $file->getSize();
            $filename = Str::uuid()->toString().'.'.($file->extension() ?: 'bin');
            $file->move($directory, $filename);
            $pendingAttachments[] = [
                'file_path' => 'uploads/stock/'.$filename,
                'original_name' => $originalName,
                'mime_type' => $mimeType,
                'size' => $size,
            ];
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
            'actor_id' => $userId,
        ]));

        if ($movement->wasRecentlyCreated && $pendingAttachments !== []) {
            foreach ($pendingAttachments as $pending) {
                $movement->attachments()->create($pending);
            }
        }

        $label = StockMovement::CATEGORY_LABELS[$category] ?? ($type === StockMovement::TYPE_IN ? 'Barang masuk' : 'Barang keluar');
        $message = $movement->wasRecentlyCreated
            ? $label.' berhasil dicatat. Stok utama sudah diperbarui.'
            : 'Transaksi yang sama sudah tercatat sebelumnya, tidak ada stok yang diubah lagi.';

        return back()->with('success', $message);
    }
}
