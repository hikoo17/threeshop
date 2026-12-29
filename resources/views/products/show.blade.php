@extends('layouts.app')

@section('title', 'Detail Produk')
@section('subtitle', $product->name.' — snapshot Shopee Product API')

@php
    use App\Services\Shopee\ShopeeInventoryService;

    $fmt = fn ($value, $currency = null) => \App\Support\Money::format($value, $currency);
    $fmtCount = fn ($value) => number_format((int) $value, 0, ',', '.');
    $shop = $product->shop;
    $meta = is_array($product->metadata) ? $product->metadata : [];
    $variations = $product->variations;
    $threshold = (int) $lowStockThreshold;
    $stockIndicator = ShopeeInventoryService::indicator((int) $product->stock_available, $threshold);
    $stockTones = [
        ShopeeInventoryService::INDICATOR_IN => ['badge' => 'success', 'text' => 'text-emerald-700'],
        ShopeeInventoryService::INDICATOR_LOW => ['badge' => 'warning', 'text' => 'text-amber-700'],
        ShopeeInventoryService::INDICATOR_OUT => ['badge' => 'danger', 'text' => 'text-red-700'],
    ];
    $stockTone = $stockTones[$stockIndicator] ?? $stockTones[ShopeeInventoryService::INDICATOR_IN];
    $stockLabels = ShopeeInventoryService::INDICATOR_LABELS;
    $formatVariationOptions = function ($options): string {
        if (! is_array($options) || $options === []) {
            return '';
        }

        return collect($options)
            ->map(fn ($opt) => is_array($opt) ? trim(($opt['name'] ?? '').': '.($opt['value'] ?? '')) : (string) $opt)
            ->filter()
            ->implode(' · ');
    };
@endphp

@section('content')
    <div class="space-y-5">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <a href="{{ route('products.index') }}" class="btn btn-secondary btn-sm">
                <i data-lucide="arrow-left" class="h-4 w-4" aria-hidden="true"></i>
                Kembali ke Products
            </a>
            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('inventory.index', ['q' => $product->external_item_id]) }}" class="btn btn-secondary btn-sm">
                    <i data-lucide="warehouse" class="h-4 w-4" aria-hidden="true"></i>
                    Lihat di Inventory
                </a>
            </div>
        </div>

        {{-- Header produk --}}
        <section class="card card-pad">
            <div class="flex flex-col gap-5 sm:flex-row sm:items-start">
                <div class="shrink-0">
                    @if ($product->image_url)
                        <img src="{{ $product->image_url }}" alt="{{ $product->name }}" class="h-28 w-28 rounded-2xl border border-ink-100 bg-ink-50 object-cover sm:h-32 sm:w-32" referrerpolicy="no-referrer">
                    @else
                        <span class="flex h-28 w-28 items-center justify-center rounded-2xl bg-ink-100 text-ink-400 sm:h-32 sm:w-32"><i data-lucide="package" class="h-10 w-10" aria-hidden="true"></i></span>
                    @endif
                </div>

                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <h2 class="text-lg font-extrabold tracking-tight text-ink-900 sm:text-xl">{{ $product->name }}</h2>
                        <x-ui.badge :tone="$product->isActive() ? 'success' : 'neutral'" dot>{{ $product->statusLabel() }}</x-ui.badge>
                        <x-ui.badge tone="neutral">{{ $product->raw_status ?: ($product->isActive() ? 'NORMAL' : '—') }}</x-ui.badge>
                    </div>

                    <div class="mt-2 flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-ink-500">
                        <span>Product ID <span class="mono font-semibold text-ink-800">{{ $product->external_item_id }}</span></span>
                        <span>SKU <span class="mono font-semibold text-ink-800">{{ $product->sku ?: '—' }}</span></span>
                        @if ($product->category_id)
                            <span>Kategori <span class="mono font-semibold text-ink-800">{{ $product->category_id }}</span></span>
                        @endif
                        @if ($shop)
                            <span class="inline-flex items-center gap-1.5">
                                <i data-lucide="store" class="h-3.5 w-3.5 text-forest-700" aria-hidden="true"></i>
                                <a href="{{ route('shops.show', $shop->id) }}" class="font-semibold text-ink-800 hover:text-forest-700">{{ $shop->name }}</a>
                                <span>· Shop ID <span class="mono">{{ $shop->external_shop_id }}</span></span>
                            </span>
                        @endif
                    </div>

                    <div class="mt-4 grid gap-3 sm:grid-cols-3">
                        <div class="rounded-xl bg-ink-50 px-3.5 py-3">
                            <p class="eyebrow">Harga</p>
                            <div class="mt-1">
                                @if ((float) $product->original_price > (float) $product->price)
                                    <span class="block text-[11px] text-ink-400 line-through">{{ $fmt($product->original_price, $product->currency) }}</span>
                                @endif
                                <p class="text-base font-extrabold tracking-tight text-ink-900">{{ $fmt($product->price, $product->currency) }}</p>
                                @if ($product->has_model && $product->variations_count > 1)
                                    <p class="text-[10px] text-ink-400">harga mulai</p>
                                @endif
                            </div>
                        </div>
                        <div class="rounded-xl bg-ink-50 px-3.5 py-3">
                            <p class="eyebrow">Total Stock</p>
                            <p class="mt-1 text-base font-extrabold tracking-tight {{ $stockTone['text'] }}">{{ $fmtCount($product->stock_available) }}</p>
                            <p class="mt-0.5 text-[10px] text-ink-400">Σ stok per varian/model &middot; {{ $fmtCount($product->stock_reserved) }} reserved</p>
                        </div>
                        <div class="rounded-xl bg-ink-50 px-3.5 py-3">
                            <p class="eyebrow">Inventory Status</p>
                            <div class="mt-1.5">
                                <x-ui.badge :tone="$stockTone['badge']" dot>{{ $stockLabels[$stockIndicator] ?? $stockIndicator }}</x-ui.badge>
                            </div>
                            <p class="mt-1 text-[10px] text-ink-400">Ambang low stock: {{ $threshold }} unit</p>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <div class="grid gap-5 lg:grid-cols-3">
            <div class="space-y-5 lg:col-span-2">
                {{-- Deskripsi --}}
                <section class="card card-pad">
                    <h3 class="section-title">Deskripsi Produk</h3>
                    <p class="section-subtitle">Dari <span class="mono">get_item_base_info.description</span>.</p>
                    @if ($product->description)
                        <div class="mt-4 whitespace-pre-line text-[13px] leading-relaxed text-ink-700">{{ $product->description }}</div>
                    @else
                        <x-ui.empty icon="scroll-text" title="Deskripsi tidak tersedia" description="Respons API tidak memuat deskripsi untuk produk ini." class="py-8" />
                    @endif
                </section>

                {{-- Variasi --}}
                <section class="card overflow-hidden">
                    <div class="flex flex-wrap items-center justify-between gap-2 px-5 pb-3 pt-5 sm:px-6">
                        <div>
                            <h3 class="section-title">Variasi &amp; Model</h3>
                            <p class="section-subtitle">
                                @if ($product->has_model)
                                    {{ $variations->count() }} model dari <span class="mono">get_model_list</span>.
                                @else
                                    Produk tanpa variasi — satu baris stok model default.
                                @endif
                            </p>
                        </div>
                        <x-ui.badge tone="neutral">{{ $variations->count() }} varian</x-ui.badge>
                    </div>

                    @if ($variations->isEmpty())
                        <x-ui.empty icon="package" title="Data varian belum tersedia" description="Belum ada baris varian/model untuk produk ini. Jalankan sinkronisasi produk untuk memperbarui." class="py-8" />
                    @else
                        <div class="overflow-x-auto">
                            <table class="table min-w-[860px]">
                                <thead>
                                    <tr>
                                        <th scope="col">Variasi</th>
                                        <th scope="col">Model ID</th>
                                        <th scope="col">SKU</th>
                                        <th scope="col" class="text-right">Harga</th>
                                        <th scope="col" class="text-right">Stok</th>
                                        <th scope="col">Status</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-ink-100 bg-white">
                                    @foreach ($variations as $variation)
                                        @php
                                            $variationStock = (int) $variation->stock_available;
                                            $variationIndicator = ShopeeInventoryService::indicator($variationStock, $threshold);
                                            $variationTone = $stockTones[$variationIndicator] ?? $stockTones[ShopeeInventoryService::INDICATOR_IN];
                                            $variationOptions = $formatVariationOptions($variation->options);
                                        @endphp
                                        <tr>
                                            <td>
                                                <div class="flex items-center gap-2.5">
                                                    @if ($variation->image_url && $variation->image_url !== $product->image_url)
                                                        <img src="{{ $variation->image_url }}" alt="" loading="lazy" class="h-9 w-9 shrink-0 rounded-lg border border-ink-100 object-cover" referrerpolicy="no-referrer">
                                                    @endif
                                                    <div class="min-w-0">
                                                        <p class="max-w-[220px] truncate text-[13px] font-semibold text-ink-900">{{ $variation->name ?: ($variation->isDefault() ? 'Default (tanpa variasi)' : 'Varian') }}</p>
                                                        @if ($variationOptions !== '')
                                                            <p class="mt-0.5 max-w-[240px] truncate text-[11px] text-ink-500" title="{{ $variationOptions }}">{{ $variationOptions }}</p>
                                                        @endif
                                                    </div>
                                                </div>
                                            </td>
                                            <td>
                                                <span class="mono text-xs text-ink-700">{{ $variation->external_model_id }}</span>
                                                @if ($variation->isDefault())
                                                    <p class="mt-0.5 text-[10px] text-ink-400">stok tingkat produk</p>
                                                @endif
                                            </td>
                                            <td class="mono text-xs text-ink-700">{{ $variation->sku ?: '—' }}</td>
                                            <td class="text-right text-xs">
                                                @if ((float) $variation->original_price > (float) $variation->price)
                                                    <span class="block text-[11px] text-ink-400 line-through">{{ $fmt($variation->original_price, $product->currency) }}</span>
                                                @endif
                                                <span class="font-semibold text-ink-900">{{ $fmt($variation->price, $product->currency) }}</span>
                                            </td>
                                            <td class="text-right">
                                                <span class="text-sm font-bold {{ $variationIndicator === ShopeeInventoryService::INDICATOR_OUT ? 'text-red-700' : ($variationIndicator === ShopeeInventoryService::INDICATOR_LOW ? 'text-amber-700' : 'text-ink-900') }}">{{ $fmtCount($variationStock) }}</span>
                                                @if ($variation->stock_reserved > 0)
                                                    <p class="mt-0.5 text-[10px] text-ink-400">{{ $fmtCount($variation->stock_reserved) }} reserved</p>
                                                @endif
                                            </td>
                                            <td>
                                                <x-ui.badge :tone="$variationTone['badge']" dot>{{ $stockLabels[$variationIndicator] ?? $variationIndicator }}</x-ui.badge>
                                                @if ($variation->status)
                                                    <p class="mt-1 text-[10px] text-ink-400 mono">{{ $variation->status }}</p>
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </section>
            </div>

            {{-- Sidebar info --}}
            <div class="space-y-5">
                <section class="card card-pad">
                    <h3 class="section-title">Informasi Produk</h3>
                    <dl class="mt-4 space-y-3 text-sm">
                        <div class="flex items-center justify-between gap-3">
                            <dt class="text-ink-500">Listing Status</dt>
                            <dd><x-ui.badge :tone="$product->isActive() ? 'success' : 'neutral'" dot>{{ $product->statusLabel() }}</x-ui.badge></dd>
                        </div>
                        <div class="flex items-center justify-between gap-3">
                            <dt class="text-ink-500">Raw Status</dt>
                            <dd class="mono text-xs font-medium text-ink-800">{{ $product->raw_status ?: '—' }}</dd>
                        </div>
                        <div class="flex items-center justify-between gap-3">
                            <dt class="text-ink-500">Punya Variasi</dt>
                            <dd class="font-medium text-ink-800">{{ $product->has_model ? 'Ya ('.$product->variations_count.' model)' : 'Tidak' }}</dd>
                        </div>
                        <div class="flex items-center justify-between gap-3">
                            <dt class="text-ink-500">Kategori</dt>
                            <dd class="mono text-xs font-medium text-ink-800">{{ $product->category_id ?: '—' }}</dd>
                        </div>
                        <div class="flex items-center justify-between gap-3">
                            <dt class="text-ink-500">Mata Uang</dt>
                            <dd class="font-medium text-ink-800">{{ $product->currency ?: '—' }}</dd>
                        </div>
                        <div class="flex items-center justify-between gap-3">
                            <dt class="text-ink-500">Dibuat di Shopee</dt>
                            <dd class="text-xs font-medium text-ink-800">{{ $product->item_created_at?->format('d M Y H:i') ?? '—' }}</dd>
                        </div>
                        <div class="flex items-center justify-between gap-3">
                            <dt class="text-ink-500">Diubah di Shopee</dt>
                            <dd class="text-xs font-medium text-ink-800">{{ $product->item_updated_at?->format('d M Y H:i') ?? '—' }}</dd>
                        </div>
                        <div class="flex items-center justify-between gap-3">
                            <dt class="text-ink-500">Terakhir Disinkron</dt>
                            <dd class="text-xs font-medium text-ink-800">{{ $product->synced_at?->format('d M Y H:i') ?? '—' }}</dd>
                        </div>
                    </dl>
                </section>

                @if ($meta !== [])
                    <section class="card card-pad">
                        <h3 class="section-title">Atribut Tambahan</h3>
                        <p class="section-subtitle">Dari <span class="mono">get_item_base_info</span>.</p>
                        <dl class="mt-4 space-y-3 text-sm">
                            @foreach ([
                                'weight' => 'Berat',
                                'condition' => 'Kondisi',
                                'pre_order' => 'Pre-order',
                                'gtin_code' => 'GTIN / Barcode',
                                'item_status' => 'Item Status',
                            ] as $key => $label)
                                @if (array_key_exists($key, $meta) && $meta[$key] !== null && $meta[$key] !== '')
                                    <div class="flex items-center justify-between gap-3">
                                        <dt class="text-ink-500">{{ $label }}</dt>
                                        <dd class="text-right text-xs font-medium text-ink-800">
                                            @if (is_bool($meta[$key]))
                                                {{ $meta[$key] ? 'Ya' : 'Tidak' }}
                                            @elseif (is_array($meta[$key]))
                                                <span class="mono">{{ json_encode($meta[$key], JSON_UNESCAPED_UNICODE) }}</span>
                                            @else
                                                {{ $meta[$key] }}
                                            @endif
                                        </dd>
                                    </div>
                                @endif
                            @endforeach
                            @if (! empty($meta['detail_unavailable']))
                                <div class="rounded-xl bg-amber-50 px-3 py-2 text-[11px] leading-relaxed text-amber-800 ring-1 ring-inset ring-amber-600/15">
                                    Detail produk tidak tersedia dari <span class="mono">get_item_base_info</span> pada sinkronisasi terakhir.
                                </div>
                            @endif
                        </dl>
                    </section>
                @endif

                @if ($shop)
                    <section class="card card-pad">
                        <h3 class="section-title">Toko</h3>
                        <dl class="mt-4 space-y-3 text-sm">
                            <div class="flex items-center justify-between gap-3">
                                <dt class="text-ink-500">Nama Toko</dt>
                                <dd class="text-right font-semibold text-ink-900">{{ $shop->name }}</dd>
                            </div>
                            <div class="flex items-center justify-between gap-3">
                                <dt class="text-ink-500">Shop ID</dt>
                                <dd class="mono text-xs font-medium text-ink-800">{{ $shop->external_shop_id }}</dd>
                            </div>
                            @if ($shop->region)
                                <div class="flex items-center justify-between gap-3">
                                    <dt class="text-ink-500">Region</dt>
                                    <dd class="font-medium text-ink-800">{{ $shop->region }}</dd>
                                </div>
                            @endif
                            <div class="flex items-center justify-between gap-3">
                                <dt class="text-ink-500">Marketplace</dt>
                                <dd class="font-medium text-ink-800">{{ $shop->marketplace?->name ?? 'Shopee' }}</dd>
                            </div>
                        </dl>
                    </section>
                @endif
            </div>
        </div>

        <p class="text-[11px] leading-relaxed text-ink-500">
            Sumber: <span class="mono">GET /api/v2/product/get_item_base_info</span> dan <span class="mono">GET /api/v2/product/get_model_list</span>.
            Stok dihitung dari <span class="mono">stock_info_v2.seller_stock</span> per model; aplikasi tidak mengubah stok di Shopee.
        </p>
    </div>
@endsection
