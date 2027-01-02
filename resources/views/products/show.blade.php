@extends('layouts.app')

@section('title', 'Detail Produk')
@section('subtitle', $product->name)

@php
    use App\Services\Shopee\ShopeeInventoryService;

    $fmt = fn ($value, $currency = null) => \App\Support\Money::format($value, $currency);
    $fmtCount = fn ($value) => number_format((int) $value, 0, ',', '.');
    $shop = $product->shop;
    $meta = is_array($product->metadata) ? $product->metadata : [];
    $variations = $product->variations;
    $master = $product->masterProduct;
    $images = array_values(array_unique(array_filter(array_merge(
        [$product->image_url],
        $product->imageList()
    ))));

    $threshold = (int) $lowStockThreshold;
    $activePoStock = $product->is_po ? (int) $product->stock_po : 0;
    $stockIndicator = ShopeeInventoryService::indicator((int) $product->stock_available, $threshold, $activePoStock);
    $stockTones = [
        ShopeeInventoryService::INDICATOR_IN => ['badge' => 'success', 'text' => 'text-emerald-700'],
        ShopeeInventoryService::INDICATOR_LOW => ['badge' => 'warning', 'text' => 'text-amber-700'],
        ShopeeInventoryService::INDICATOR_PRE_ORDER => ['badge' => 'info', 'text' => 'text-sky-700'],
        ShopeeInventoryService::INDICATOR_OUT => ['badge' => 'danger', 'text' => 'text-red-700'],
    ];
    $stockTone = $stockTones[$stockIndicator] ?? $stockTones[ShopeeInventoryService::INDICATOR_IN];
    $stockLabel = ShopeeInventoryService::INDICATOR_LABELS[$stockIndicator] ?? 'Stok';

    $formatVariationOptions = function ($options): string {
        if (! is_array($options) || $options === []) {
            return '';
        }

        return collect($options)
            ->map(fn ($opt) => is_array($opt) ? trim(($opt['name'] ?? '').': '.($opt['value'] ?? '')) : (string) $opt)
            ->filter()
            ->implode(' · ');
    };

    $dimension = $product->package_length && $product->package_width && $product->package_height
        ? $product->package_length.' × '.$product->package_width.' × '.$product->package_height.' cm'
        : (is_array($meta['dimension'] ?? null)
            ? implode(' × ', array_map(fn ($v) => (string) $v, array_filter($meta['dimension']))).' cm'
            : null);

    $extraAttributes = array_filter([
        'Berat' => $product->weight ? $product->weight.' kg' : ($meta['weight'] ?? null),
        'Dimensi Paket' => $dimension,
        'GTIN / Barcode' => $product->gtin_code ?: ($meta['gtin_code'] ?? null),
        'Kondisi' => $meta['condition'] ?? null,
    ], fn ($value) => $value !== null && $value !== '' && ! is_array($value));

    $hasDiscount = (float) $product->original_price > (float) $product->price;
    $discountPct = $hasDiscount && (float) $product->original_price > 0
        ? round((((float) $product->original_price - (float) $product->price) / (float) $product->original_price) * 100)
        : null;

    $code = $shop?->marketplace?->code ?? $product->marketplace?->code ?? '';
    $marketplaceLabel = $capabilities['label'];
    $canExport = (bool) ($capabilities['export']['supported'] ?? false);
    $canPull = $code === 'shopee' && $product->isConnected() && ($shop?->supportsCommerceSync() ?? false);
    $initialTab = in_array(request('tab'), ['informasi', 'harga', 'marketplace', 'sinkronisasi', 'stok'], true)
        ? request('tab')
        : 'informasi';
    $minStockTotal = (int) $variations->sum('min_stock');
    $directionLabels = \App\Models\CatalogSyncLog::DIRECTION_LABELS;
    $tabs = [
        'informasi' => ['label' => 'Informasi Produk', 'icon' => 'file-text'],
        'harga' => ['label' => 'Harga & Variasi', 'icon' => 'tag'],
        'marketplace' => ['label' => 'Marketplace', 'icon' => 'store'],
        'sinkronisasi' => ['label' => 'Sinkronisasi', 'icon' => 'refresh-cw'],
        'stok' => ['label' => 'Stok', 'icon' => 'warehouse'],
    ];
@endphp

@section('content')
    <div class="space-y-4" x-data="{ tab: @js($initialTab), activeImg: @js($images[0] ?? '') }">
        <x-ui.breadcrumb :items="[
            ['label' => 'Produk', 'url' => route('products.index')],
            ['label' => $product->name],
        ]" />

        {{-- Aksi --}}
        <div class="flex flex-wrap items-center justify-end gap-2">
            <a href="{{ route('stock.index', ['movement' => 'in', 'variation' => $variations->first()?->id]) }}" class="btn btn-secondary btn-sm">
                <i data-lucide="warehouse" class="h-3.5 w-3.5" aria-hidden="true"></i>
                Tambah Stok
            </a>
            @if ($product->isLocal() && in_array($code, ['shopee', 'tiktok'], true))
                <form method="POST" action="{{ route('products.publish', $product->id) }}" class="inline">
                    @csrf
                    <button type="submit" class="btn btn-secondary btn-sm">
                        <i data-lucide="send" class="h-3.5 w-3.5" aria-hidden="true"></i>
                        Kirim ke {{ $code === 'tiktok' ? 'TikTok Shop' : 'Shopee' }}
                    </button>
                </form>
            @endif
            <a href="{{ route('stock.history', ['product' => $product->id]) }}" class="btn btn-secondary btn-sm">
                <i data-lucide="history" class="h-3.5 w-3.5" aria-hidden="true"></i>
                Riwayat Pergerakan
            </a>
            <a href="{{ route('products.edit', $product->id) }}" class="btn btn-primary btn-sm">
                <i data-lucide="pencil" class="h-3.5 w-3.5" aria-hidden="true"></i>
                Ubah Produk
            </a>
            <form method="POST" action="{{ route('products.destroy', $product->id) }}"
                  data-confirm="Hapus produk &quot;{{ $product->name }}&quot;? Produk yang dihapus tidak dapat dikembalikan."
                  data-confirm-title="Hapus produk"
                  data-confirm-button="Ya, hapus">
                @csrf
                @method('DELETE')
                <button type="submit" class="btn btn-danger btn-sm">
                    <i data-lucide="trash-2" class="h-3.5 w-3.5" aria-hidden="true"></i>
                    Hapus
                </button>
            </form>
        </div>

        {{-- Header produk --}}
        <section class="card card-pad">
            <div class="flex flex-col gap-5 lg:flex-row lg:items-start">
                <div class="shrink-0 space-y-2">
                    <div class="relative h-32 w-32 overflow-hidden rounded-2xl border border-ink-100 bg-ink-50 sm:h-40 sm:w-40">
                        <template x-if="activeImg">
                            <img :src="activeImg" alt="{{ $product->name }}" class="h-full w-full object-cover" referrerpolicy="no-referrer">
                        </template>
                        <template x-if="!activeImg">
                            <span class="flex h-full w-full items-center justify-center text-ink-400">
                                <i data-lucide="package" class="h-10 w-10" aria-hidden="true"></i>
                            </span>
                        </template>
                        @if ($discountPct)
                            <span class="absolute left-2 top-2 rounded-md bg-rose-600 px-1.5 py-0.5 text-[10px] font-bold text-white shadow-sm">
                                -{{ $discountPct }}%
                            </span>
                        @endif
                    </div>

                    @if (count($images) > 1)
                        <div class="flex w-32 flex-wrap gap-1.5 sm:w-40">
                            @foreach ($images as $imgUrl)
                                <button type="button"
                                        @click="activeImg = @js($imgUrl)"
                                        :class="activeImg === @js($imgUrl) ? 'ring-2 ring-forest-600 border-forest-600' : 'border-ink-200 opacity-80 hover:opacity-100'"
                                        class="h-9 w-9 overflow-hidden rounded-lg border bg-ink-50 transition">
                                    <img src="{{ $imgUrl }}" alt="Thumbnail {{ $loop->iteration }}" class="h-full w-full object-cover" loading="lazy" referrerpolicy="no-referrer">
                                </button>
                            @endforeach
                        </div>
                    @endif
                </div>

                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <h2 class="text-xl font-extrabold tracking-tight text-ink-900">{{ $product->name }}</h2>
                        <x-ui.badge :tone="$product->isActive() ? 'success' : 'neutral'" dot>{{ $product->statusLabel() }}</x-ui.badge>
                        <x-ui.badge :tone="$stockTone['badge']">{{ $stockLabel }}</x-ui.badge>
                        @if ($product->isLocal())
                            <x-ui.badge tone="info">Produk manual</x-ui.badge>
                        @endif
                        @if ($product->is_po)
                            <x-ui.badge tone="info" icon="clock">Pre-Order · {{ $product->poEstimateDays() }} hari</x-ui.badge>
                        @endif
                    </div>

                    <div class="mt-2.5 flex flex-wrap items-center gap-x-4 gap-y-1.5 text-xs text-ink-500">
                        @if ($master?->internal_code)
                            <span class="inline-flex items-center gap-1.5">
                                Kode Internal
                                <code class="rounded bg-ink-100 px-1.5 py-0.5 font-mono text-[11px] font-semibold text-ink-800">{{ $master->internal_code }}</code>
                            </span>
                        @endif
                        <span class="inline-flex items-center gap-1.5">
                            SKU
                            <span class="font-semibold text-ink-800">{{ $product->sku ?: '—' }}</span>
                        </span>
                        @if ($product->productCategory)
                            <span>Kategori Barang <span class="font-semibold text-ink-800">{{ $product->productCategory->name }}</span></span>
                        @endif
                        @if ($product->unit)
                            <span>Satuan <span class="font-semibold text-ink-800">{{ $product->unit->abbreviation ?: $product->unit->name }}</span></span>
                        @endif
                        @if ($product->category_id)
                            <span>Groupping <span class="font-semibold text-ink-800">{{ $product->category_id }}</span></span>
                        @endif
                        @if ($shop)
                            <span class="inline-flex items-center gap-1.5">
                                <i data-lucide="store" class="h-3.5 w-3.5 text-forest-700" aria-hidden="true"></i>
                                <a href="{{ route('shops.show', $shop->id) }}" class="font-semibold text-ink-800 underline-offset-2 hover:text-forest-700 hover:underline">{{ $shop->name }}</a>
                            </span>
                        @endif
                    </div>

                    @if ($product->is_po && $product->po_note)
                        <div class="mt-3 flex items-start gap-2 rounded-xl bg-sky-50 px-3.5 py-2.5 text-xs text-sky-900 ring-1 ring-inset ring-sky-600/15">
                            <i data-lucide="info" class="mt-0.5 h-4 w-4 shrink-0 text-sky-700" aria-hidden="true"></i>
                            <div><span class="font-semibold">Catatan P.O.:</span> {{ $product->po_note }}</div>
                        </div>
                    @endif

                    <div class="mt-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                        <div class="rounded-xl border border-ink-100 bg-ink-50/70 px-3.5 py-3">
                            <p class="eyebrow">Harga</p>
                            <div class="mt-1">
                                @if ($hasDiscount)
                                    <span class="block text-[11px] text-ink-400 line-through">{{ $fmt($product->original_price, $product->currency) }}</span>
                                @endif
                                <p class="text-base font-extrabold tracking-tight text-ink-900">{{ $fmt($product->price, $product->currency) }}</p>
                                @if ($product->has_model && $product->variations_count > 1)
                                    <p class="text-[10px] text-ink-500">Harga mulai dari</p>
                                @endif
                            </div>
                        </div>
                        <div class="rounded-xl border border-ink-100 bg-ink-50/70 px-3.5 py-3">
                            <p class="eyebrow">Stok Tersedia</p>
                            <p class="mt-1 text-base font-extrabold tracking-tight {{ $stockTone['text'] }}">{{ $fmtCount($product->stock_available) }}</p>
                        </div>
                        <div class="rounded-xl border border-ink-100 bg-ink-50/70 px-3.5 py-3">
                            <p class="eyebrow">Total Variasi</p>
                            <p class="mt-1 text-base font-extrabold tracking-tight text-ink-900">{{ $fmtCount($variations->count()) }}</p>
                        </div>
                        <div class="rounded-xl border border-ink-100 bg-ink-50/70 px-3.5 py-3">
                            <p class="eyebrow">Sinkronisasi</p>
                            <div class="mt-1 flex items-center gap-1.5">
                                <x-ui.badge :tone="$product->syncStateTone()" dot>{{ $product->syncStateLabel() }}</x-ui.badge>
                                @if ($openConflicts->isNotEmpty())
                                    <x-ui.badge tone="warning">{{ $openConflicts->count() }} konflik</x-ui.badge>
                                @endif
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        {{-- Tab --}}
        <div class="border-b border-ink-200/70">
            <nav class="-mb-px flex gap-1 overflow-x-auto" aria-label="Bagian detail produk">
                @foreach ($tabs as $key => $tab)
                    <button type="button" @click="tab = @js($key)"
                            :class="tab === @js($key) ? 'border-forest-600 text-forest-700' : 'border-transparent text-ink-500 hover:text-ink-800'"
                            class="inline-flex items-center gap-1.5 whitespace-nowrap border-b-2 px-3 py-2.5 text-xs font-semibold transition">
                        <i data-lucide="{{ $tab['icon'] }}" class="h-3.5 w-3.5" aria-hidden="true"></i>
                        {{ $tab['label'] }}
                        @if ($key === 'marketplace' && $extraChannels->isNotEmpty())
                            <span class="rounded-full bg-ink-100 px-1.5 py-0.5 text-[10px] font-bold text-ink-600">{{ $extraChannels->count() }}</span>
                        @endif
                        @if ($key === 'sinkronisasi' && $openConflicts->isNotEmpty())
                            <span class="rounded-full bg-amber-100 px-1.5 py-0.5 text-[10px] font-bold text-amber-800">{{ $openConflicts->count() }}</span>
                        @endif
                    </button>
                @endforeach
            </nav>
        </div>

        {{-- Informasi Produk --}}
        <div x-show="tab === 'informasi'" class="grid gap-4 lg:grid-cols-3">
            <div class="space-y-4 lg:col-span-2">
                <section class="card card-pad">
                    <div class="flex items-center justify-between gap-2">
                        <h3 class="section-title">Deskripsi Produk</h3>
                        @if ($product->description)
                            <span class="text-xs text-ink-400">{{ mb_strlen($product->description) }} karakter</span>
                        @endif
                    </div>

                    @if ($product->description)
                        <div class="mt-3.5 whitespace-pre-line text-[13px] leading-relaxed text-ink-700">{{ $product->description }}</div>
                    @else
                        <x-ui.empty icon="scroll-text" title="Belum ada deskripsi" description="Tambahkan deskripsi produk melalui tombol Ubah Produk." class="py-8" />
                    @endif
                </section>

                @if ($product->video_url)
                    <section class="card card-pad">
                        <h3 class="section-title">Video Produk</h3>
                        <div class="mt-3.5 overflow-hidden rounded-xl border border-ink-100 bg-ink-950">
                            <video src="{{ $product->video_url }}" controls preload="metadata" class="max-h-96 w-full object-contain"></video>
                        </div>
                    </section>
                @endif
            </div>

            <div class="space-y-4">
                <section class="card card-pad">
                    <h3 class="section-title">Informasi Produk</h3>
                    <dl class="mt-3 divide-y divide-ink-100 text-sm">
                        <div class="flex items-center justify-between gap-3 py-2.5 first:pt-0">
                            <dt class="text-ink-500">Status</dt>
                            <dd><x-ui.badge :tone="$product->isActive() ? 'success' : 'neutral'" dot>{{ $product->statusLabel() }}</x-ui.badge></dd>
                        </div>
                        <div class="flex items-center justify-between gap-3 py-2.5">
                            <dt class="text-ink-500">Kode Internal</dt>
                            <dd class="font-mono text-[11px] font-semibold text-ink-800">{{ $master?->internal_code ?: '—' }}</dd>
                        </div>
                        <div class="flex items-center justify-between gap-3 py-2.5">
                            <dt class="text-ink-500">Sumber</dt>
                            <dd class="text-right font-medium text-ink-800">{{ $product->isLocal() ? 'Ditambahkan manual' : 'Dari toko '.($shop?->marketplace?->name ?? 'Shopee') }}</dd>
                        </div>
                        <div class="flex items-center justify-between gap-3 py-2.5">
                            <dt class="text-ink-500">Jumlah Variasi</dt>
                            <dd class="font-medium text-ink-800">{{ $fmtCount($variations->count()) }}</dd>
                        </div>
                        <div class="flex items-center justify-between gap-3 py-2.5">
                            <dt class="text-ink-500">Kategori Barang</dt>
                            <dd class="text-right text-xs font-medium text-ink-800">{{ $product->productCategory?->name ?: '—' }}</dd>
                        </div>
                        <div class="flex items-center justify-between gap-3 py-2.5">
                            <dt class="text-ink-500">Satuan Barang</dt>
                            <dd class="text-right text-xs font-medium text-ink-800">{{ $product->unit ? (($product->unit->abbreviation ? $product->unit->abbreviation.' — ' : '').$product->unit->name) : '—' }}</dd>
                        </div>
                        <div class="flex items-center justify-between gap-3 py-2.5">
                            <dt class="text-ink-500">Groupping</dt>
                            <dd class="text-right text-xs font-medium text-ink-800">{{ $product->category_id ?: '—' }}</dd>
                        </div>
                        <div class="flex items-center justify-between gap-3 py-2.5">
                            <dt class="text-ink-500">Mata Uang</dt>
                            <dd class="font-medium text-ink-800">{{ $product->currency ?: '—' }}</dd>
                        </div>
                        <div class="flex items-center justify-between gap-3 py-2.5">
                            <dt class="text-ink-500">Update Item</dt>
                            <dd class="text-xs font-medium text-ink-800">{{ $product->item_updated_at?->format('d M Y H:i') ?? '—' }}</dd>
                        </div>
                        <div class="flex items-center justify-between gap-3 py-2.5 last:pb-0">
                            <dt class="text-ink-500">Sinkronisasi Terakhir</dt>
                            <dd class="text-xs font-medium text-ink-800">{{ $product->synced_at?->format('d M Y H:i') ?? 'Belum pernah' }}</dd>
                        </div>
                    </dl>
                </section>

                @if ($extraAttributes !== [])
                    <section class="card card-pad">
                        <h3 class="section-title">Atribut Tambahan</h3>
                        <dl class="mt-3 divide-y divide-ink-100 text-sm">
                            @foreach ($extraAttributes as $label => $value)
                                <div class="flex items-center justify-between gap-3 py-2.5 first:pt-0 last:pb-0">
                                    <dt class="text-ink-500">{{ $label }}</dt>
                                    <dd class="text-right text-xs font-medium text-ink-800">{{ is_bool($value) ? ($value ? 'Ya' : 'Tidak') : $value }}</dd>
                                </div>
                            @endforeach
                        </dl>
                    </section>
                @endif

                @if ($shop)
                    <section class="card card-pad">
                        <h3 class="section-title">Toko</h3>
                        <dl class="mt-3 divide-y divide-ink-100 text-sm">
                            <div class="flex items-center justify-between gap-3 py-2.5 first:pt-0">
                                <dt class="text-ink-500">Nama Toko</dt>
                                <dd class="text-right font-semibold text-ink-900">{{ $shop->name }}</dd>
                            </div>
                            @if ($shop->region)
                                <div class="flex items-center justify-between gap-3 py-2.5">
                                    <dt class="text-ink-500">Region</dt>
                                    <dd class="font-medium text-ink-800">{{ $shop->region }}</dd>
                                </div>
                            @endif
                            <div class="flex items-center justify-between gap-3 py-2.5 last:pb-0">
                                <dt class="text-ink-500">Marketplace</dt>
                                <dd class="font-medium text-ink-800">{{ $marketplaceLabel }}</dd>
                            </div>
                        </dl>
                    </section>
                @endif
            </div>
        </div>

        {{-- Harga & Variasi --}}
        <div x-show="tab === 'harga'" class="space-y-4">
            <section class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                <div class="card p-3.5">
                    <p class="eyebrow">Harga Jual</p>
                    <p class="mt-1 text-lg font-extrabold tracking-tight text-ink-900">{{ $fmt($product->price, $product->currency) }}</p>
                    @if ($product->has_model && $product->variations_count > 1)
                        <p class="text-[10px] text-ink-500">Harga mulai dari varian terendah</p>
                    @endif
                </div>
                <div class="card p-3.5">
                    <p class="eyebrow">Harga Coret</p>
                    <p class="mt-1 text-lg font-extrabold tracking-tight text-ink-900">{{ $hasDiscount ? $fmt($product->original_price, $product->currency) : '—' }}</p>
                    @if ($discountPct)
                        <p class="text-[10px] text-emerald-600">Diskon {{ $discountPct }}%</p>
                    @endif
                </div>
                <div class="card p-3.5">
                    <p class="eyebrow">Jumlah Variasi</p>
                    <p class="mt-1 text-lg font-extrabold tracking-tight text-ink-900">{{ $fmtCount($variations->count()) }}</p>
                    <p class="text-[10px] text-ink-500">{{ $product->has_model ? $product->variations_count.' variasi aktif' : 'Produk tanpa variasi' }}</p>
                </div>
                <div class="card p-3.5">
                    <p class="eyebrow">SKU Utama</p>
                    <p class="mt-1 truncate font-mono text-sm font-semibold text-ink-900">{{ $product->sku ?: '—' }}</p>
                    <p class="text-[10px] text-ink-500">{{ $variations->pluck('sku')->filter()->unique()->count() }} SKU varian</p>
                </div>
            </section>

            <section class="card overflow-hidden">
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-ink-100 px-4 py-3 sm:px-5">
                    <div>
                        <h3 class="section-title">Variasi Produk</h3>
                        <p class="section-subtitle">{{ $fmtCount($variations->count()) }} baris varian terdaftar.</p>
                    </div>
                    <x-ui.badge tone="neutral">{{ $fmtCount($variations->count()) }} varian</x-ui.badge>
                </div>

                @if ($variations->isEmpty())
                    <x-ui.empty icon="package" title="Data varian belum tersedia" description="Belum ada data varian untuk produk ini. Edit produk untuk menambahkan stok." class="py-8" />
                @else
                    <div class="overflow-x-auto">
                        <table class="table min-w-[760px]">
                            <thead>
                                <tr>
                                    <th scope="col">Variasi</th>
                                    <th scope="col">SKU</th>
                                    <th scope="col" class="text-right">Harga</th>
                                    <th scope="col" class="text-right">Stok</th>
                                    <th scope="col" class="text-right">Min. Stok</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-ink-100 bg-white">
                                @foreach ($variations as $variation)
                                    @php
                                        $variationOptions = $formatVariationOptions($variation->options);
                                        $varDiscount = (float) $variation->original_price > (float) $variation->price;
                                    @endphp
                                    <tr class="hover:bg-ink-50/50">
                                        <td>
                                            <div class="flex items-center gap-2.5">
                                                @if ($variation->image_url && $variation->image_url !== $product->image_url)
                                                    <img src="{{ $variation->image_url }}" alt="{{ $variation->name }}" loading="lazy"
                                                         class="h-9 w-9 shrink-0 rounded-lg border border-ink-100 object-cover" referrerpolicy="no-referrer">
                                                @endif
                                                <div class="min-w-0">
                                                    <p class="max-w-[260px] truncate text-[13px] font-semibold text-ink-900">
                                                        {{ $variation->name ?: ($variation->isDefault() ? 'Utama (tanpa variasi)' : 'Varian') }}
                                                    </p>
                                                    @if ($variationOptions !== '')
                                                        <p class="mt-0.5 max-w-[280px] truncate text-[11px] text-ink-500" title="{{ $variationOptions }}">{{ $variationOptions }}</p>
                                                    @endif
                                                    @if ($variation->is_po)
                                                        <p class="mt-1 text-[10px] font-semibold text-sky-600">
                                                            Pre-Order · {{ $variation->poEstimateDays() }} hari{{ $variation->po_note ? ' · '.$variation->po_note : '' }}
                                                        </p>
                                                    @endif
                                                </div>
                                            </div>
                                        </td>
                                        <td class="font-mono text-xs text-ink-700">{{ $variation->sku ?: '—' }}</td>
                                        <td class="text-right text-xs">
                                            @if ($varDiscount)
                                                <span class="block text-[11px] text-ink-400 line-through">{{ $fmt($variation->original_price, $product->currency) }}</span>
                                            @endif
                                            <span class="font-semibold text-ink-900">{{ $fmt($variation->price, $product->currency) }}</span>
                                        </td>
                                        <td class="text-right text-xs font-semibold text-ink-900">{{ $fmtCount($variation->stock_available) }}</td>
                                        <td class="text-right text-xs text-ink-600">{{ $fmtCount($variation->min_stock) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>
        </div>

        {{-- Marketplace --}}
        <div x-show="tab === 'marketplace'" class="space-y-4">
            <section class="card card-pad">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h3 class="section-title">Listing Marketplace</h3>
                        <p class="section-subtitle">Master <span class="font-semibold text-ink-700">{{ $master?->internal_code ?? '—' }}</span> terhubung ke listing di bawah ini. Produk di marketplace tidak pernah dihapus dari halaman ini.</p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <a href="{{ route('products.import', array_filter(['shop' => $product->shop_id, 'master' => $product->master_product_id])) }}" class="btn btn-secondary btn-sm">
                            <i data-lucide="link" class="h-3.5 w-3.5" aria-hidden="true"></i>
                            Hubungkan Listing
                        </a>
                        <a href="{{ route('products.import', ['shop' => $product->shop_id]) }}" class="btn btn-secondary btn-sm">
                            <i data-lucide="download" class="h-3.5 w-3.5" aria-hidden="true"></i>
                            Import Produk
                        </a>
                    </div>
                </div>

                <div class="mt-3 flex items-start gap-2 rounded-xl bg-ink-50 px-3.5 py-2.5 text-xs text-ink-600 ring-1 ring-inset ring-ink-200/70">
                    <i data-lucide="info" class="mt-0.5 h-4 w-4 shrink-0 text-ink-400" aria-hidden="true"></i>
                    <div>
                        <span class="font-semibold text-ink-800">Impor {{ $marketplaceLabel }}:</span> {{ $capabilities['import']['note'] }}
                        <span class="mt-0.5 block"><span class="font-semibold text-ink-800">Update katalog:</span> {{ $capabilities['export']['note'] }}</span>
                    </div>
                </div>
            </section>

            {{-- Listing utama --}}
            <section class="card overflow-hidden">
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-ink-100 px-4 py-3 sm:px-5">
                    <div>
                        <h3 class="section-title">Listing Utama</h3>
                        <p class="section-subtitle">Listing yang menyimpan varian dan stok produk ini.</p>
                    </div>
                    <x-ui.badge :tone="$product->syncStateTone()" dot>{{ $product->syncStateLabel() }}</x-ui.badge>
                </div>
                <div class="grid gap-3 px-4 py-4 text-sm sm:grid-cols-2 sm:px-5 lg:grid-cols-4">
                    <div>
                        <p class="eyebrow">Marketplace</p>
                        <p class="mt-1 font-semibold text-ink-900">{{ $marketplaceLabel }}</p>
                    </div>
                    <div>
                        <p class="eyebrow">Toko</p>
                        <p class="mt-1 truncate font-semibold text-ink-900">{{ $shop?->name ?? '—' }}</p>
                    </div>
                    <div>
                        <p class="eyebrow">ID Produk Marketplace</p>
                        <p class="mt-1 truncate font-mono text-xs font-semibold text-ink-900">{{ $product->external_item_id }}</p>
                    </div>
                    <div>
                        <p class="eyebrow">Status Listing</p>
                        <p class="mt-1 font-semibold text-ink-900">{{ $product->raw_status ?: ($product->isActive() ? 'NORMAL' : 'UNLIST') }}</p>
                    </div>
                    <div>
                        <p class="eyebrow">Sinkronisasi Terakhir</p>
                        <p class="mt-1 text-xs font-medium text-ink-800">{{ $product->synced_at?->format('d M Y H:i') ?? 'Belum pernah' }}</p>
                    </div>
                    <div>
                        <p class="eyebrow">Arah Terakhir</p>
                        <p class="mt-1 text-xs font-medium text-ink-800">{{ $directionLabels[$product->last_sync_direction] ?? '—' }}</p>
                    </div>
                    <div>
                        <p class="eyebrow">Field Terakhir</p>
                        <p class="mt-1 text-xs font-medium text-ink-800">{{ is_array($product->last_sync_fields) && $product->last_sync_fields !== [] ? implode(', ', $product->last_sync_fields) : '—' }}</p>
                    </div>
                    <div>
                        <p class="eyebrow">Error</p>
                        <p class="mt-1 text-xs font-medium {{ $product->sync_error ? 'text-red-600' : 'text-ink-500' }}">{{ $product->sync_error ?: '—' }}</p>
                    </div>
                </div>
                <div class="flex flex-wrap items-center gap-2 border-t border-ink-100 px-4 py-3 sm:px-5">
                    @if ($canPull)
                        <form method="POST" action="{{ route('products.pull', $product->id) }}">
                            @csrf
                            <button type="submit" class="btn btn-secondary btn-sm">
                                <i data-lucide="arrow-down-to-line" class="h-3.5 w-3.5" aria-hidden="true"></i>
                                Tarik Data dari {{ $marketplaceLabel }}
                            </button>
                        </form>
                    @endif
                    <a href="{{ route('products.show', ['product' => $product->id, 'tab' => 'sinkronisasi']) }}" @click="tab = 'sinkronisasi'" class="btn btn-secondary btn-sm">
                        <i data-lucide="refresh-cw" class="h-3.5 w-3.5" aria-hidden="true"></i>
                        Buka Sinkronisasi
                    </a>
                </div>
            </section>

            {{-- Channel tambahan --}}
            <section class="card overflow-hidden">
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-ink-100 px-4 py-3 sm:px-5">
                    <div>
                        <h3 class="section-title">Channel Tambahan</h3>
                        <p class="section-subtitle">{{ $extraChannels->count() }} channel terdaftar untuk produk ini.</p>
                    </div>
                </div>

                @if ($extraChannels->isEmpty())
                    <div class="flex items-center gap-2.5 px-4 py-4 text-sm text-ink-500 sm:px-5">
                        <i data-lucide="info" class="h-4 w-4 text-ink-400" aria-hidden="true"></i>
                        Belum ada channel tambahan. Pilih channel saat mengubah produk atau hubungkan listing marketplace yang sudah ada.
                    </div>
                @else
                    <div class="overflow-x-auto">
                        <table class="table min-w-[760px]">
                            <thead>
                                <tr>
                                    <th scope="col">Marketplace</th>
                                    <th scope="col">Toko</th>
                                    <th scope="col">ID Marketplace</th>
                                    <th scope="col">Status</th>
                                    <th scope="col">Sinkronisasi Terakhir</th>
                                    <th scope="col" class="text-right">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-ink-100 bg-white">
                                @foreach ($extraChannels as $channel)
                                    <tr>
                                        <td class="text-xs font-semibold text-ink-900">{{ $channel->marketplace?->label() ?? ucfirst((string) $channel->channel_code) }}</td>
                                        <td class="text-xs text-ink-700">{{ $channel->shop?->name ?? '—' }}</td>
                                        <td class="font-mono text-xs text-ink-700">{{ $channel->external_item_id ?: '—' }}</td>
                                        <td>
                                            <x-ui.badge :tone="$channel->statusTone()" dot>{{ $channel->statusLabel() }}</x-ui.badge>
                                            @if ($channel->error)
                                                <p class="mt-0.5 max-w-[220px] truncate text-[10px] text-red-600" title="{{ $channel->error }}">{{ $channel->error }}</p>
                                            @endif
                                        </td>
                                        <td class="text-xs text-ink-600">
                                            {{ $channel->last_synced_at?->format('d M Y H:i') ?? ($channel->published_at?->format('d M Y H:i') ?? '—') }}
                                        </td>
                                        <td class="text-right">
                                            <form method="POST" action="{{ route('products.channels.disconnect', [$product->id, $channel->id]) }}"
                                                  data-confirm="Putuskan listing {{ $channel->marketplace?->label() ?? $channel->channel_code }} di {{ $channel->shop?->name ?? 'toko' }} dari produk ini? Produk di marketplace tidak akan dihapus."
                                                  data-confirm-title="Putuskan listing"
                                                  data-confirm-button="Ya, putuskan">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="btn btn-outline-danger btn-sm">
                                                    <i data-lucide="unlink" class="h-3.5 w-3.5" aria-hidden="true"></i>
                                                    Putuskan
                                                </button>
                                            </form>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>

            @if ($masterListings->isNotEmpty())
                <section class="card overflow-hidden">
                    <div class="border-b border-ink-100 px-4 py-3 sm:px-5">
                        <h3 class="section-title">Listing Lain dari Master {{ $master?->internal_code }}</h3>
                        <p class="section-subtitle">{{ $masterListings->count() }} listing lain terhubung ke master produk yang sama.</p>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="table min-w-[680px]">
                            <thead>
                                <tr>
                                    <th scope="col">Marketplace</th>
                                    <th scope="col">Toko</th>
                                    <th scope="col">ID Marketplace</th>
                                    <th scope="col">Status</th>
                                    <th scope="col">Sinkronisasi</th>
                                    <th scope="col" class="text-right">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-ink-100 bg-white">
                                @foreach ($masterListings as $listing)
                                    <tr>
                                        <td class="text-xs font-semibold text-ink-900">{{ $listing->shop?->marketplace?->label() ?? 'Marketplace' }}</td>
                                        <td class="text-xs text-ink-700">{{ $listing->shop?->name ?? '—' }}</td>
                                        <td class="font-mono text-xs text-ink-700">{{ $listing->external_item_id }}</td>
                                        <td><x-ui.badge :tone="$listing->isActive() ? 'success' : 'neutral'" dot>{{ $listing->statusLabel() }}</x-ui.badge></td>
                                        <td><x-ui.badge :tone="$listing->syncStateTone()">{{ $listing->syncStateLabel() }}</x-ui.badge></td>
                                        <td class="text-right">
                                            <a href="{{ route('products.show', $listing->id) }}" class="btn btn-ghost btn-sm">Lihat</a>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </section>
            @endif
        </div>

        {{-- Sinkronisasi --}}
        <div x-show="tab === 'sinkronisasi'" class="space-y-4">
            @if ($openConflicts->isNotEmpty())
                <section class="card overflow-hidden">
                    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-amber-200/70 bg-amber-50/70 px-4 py-3 sm:px-5">
                        <div class="flex items-start gap-2.5">
                            <i data-lucide="triangle-alert" class="mt-0.5 h-4 w-4 shrink-0 text-amber-600" aria-hidden="true"></i>
                            <div>
                                <h3 class="section-title text-amber-900">Konflik Data ({{ $openConflicts->count() }})</h3>
                                <p class="text-xs text-amber-800">Data ThreeShop dan {{ $marketplaceLabel }} berbeda. Pilih sumber data yang dipakai untuk tiap field.</p>
                            </div>
                        </div>
                    </div>
                    <div class="divide-y divide-ink-100">
                        @foreach ($openConflicts as $conflict)
                            <div class="flex flex-wrap items-center justify-between gap-3 px-4 py-3 sm:px-5">
                                <div class="min-w-0">
                                    <p class="text-xs font-semibold text-ink-900">{{ $conflict->fieldLabel() }}</p>
                                    <div class="mt-1 flex flex-wrap items-center gap-x-4 gap-y-1 text-[11px] text-ink-600">
                                        <span>ThreeShop: <b class="text-ink-900">{{ $conflict->field === 'price' && is_numeric($conflict->local_value) ? $fmt($conflict->local_value, $product->currency) : ($conflict->local_value ?: '—') }}</b></span>
                                        <span>{{ $marketplaceLabel }}: <b class="text-ink-900">{{ $conflict->field === 'price' && is_numeric($conflict->remote_value) ? $fmt($conflict->remote_value, $product->currency) : ($conflict->remote_value ?: '—') }}</b></span>
                                    </div>
                                </div>
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <form method="POST" action="{{ route('products.conflicts.resolve', [$product->id, $conflict->id]) }}"
                                          data-confirm="Pakai data ThreeShop untuk {{ $conflict->fieldLabel() }} dan kirim ke {{ $marketplaceLabel }}?"
                                          data-confirm-title="Pakai data ThreeShop" data-confirm-button="Ya, kirim" data-confirm-tone="primary">
                                        @csrf
                                        <input type="hidden" name="choice" value="local">
                                        <button type="submit" class="btn btn-primary btn-sm">Pakai Data ThreeShop</button>
                                    </form>
                                    <form method="POST" action="{{ route('products.conflicts.resolve', [$product->id, $conflict->id]) }}"
                                          data-confirm="Ambil data {{ $marketplaceLabel }} untuk {{ $conflict->fieldLabel() }} dan timpa data ThreeShop?"
                                          data-confirm-title="Ambil data marketplace" data-confirm-button="Ya, ambil">
                                        @csrf
                                        <input type="hidden" name="choice" value="remote">
                                        <button type="submit" class="btn btn-secondary btn-sm">Ambil Data Marketplace</button>
                                    </form>
                                    <form method="POST" action="{{ route('products.conflicts.resolve', [$product->id, $conflict->id]) }}">
                                        @csrf
                                        <input type="hidden" name="choice" value="ignore">
                                        <button type="submit" class="btn btn-ghost btn-sm">Abaikan</button>
                                    </form>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </section>
            @endif

            <div class="grid gap-4 lg:grid-cols-3">
                <section class="card card-pad lg:col-span-2">
                    <h3 class="section-title">Kirim Perubahan ke {{ $marketplaceLabel }}</h3>
                    <p class="section-subtitle">Sinkronisasi katalog hanya mengirim informasi produk. Stok gudang utama tetap dikelola lewat halaman Stok.</p>

                    @if ($canExport)
                        <form method="POST" action="{{ route('products.sync', $product->id) }}" class="mt-3.5 space-y-3">
                            @csrf
                            <fieldset>
                                <legend class="label">Field yang dikirim</legend>
                                <div class="grid gap-2 sm:grid-cols-2">
                                    @foreach ($exportFields as $field => $label)
                                        @php $supported = in_array($field, $supportedFields, true); @endphp
                                        <label class="flex items-start gap-2 rounded-lg border border-ink-100 px-2.5 py-2 text-[11px] {{ $supported ? 'text-ink-700' : 'bg-ink-50 text-ink-400' }}">
                                            <input type="checkbox" name="fields[]" value="{{ $field }}" class="checkbox mt-0.5" @checked($supported) @disabled(! $supported)>
                                            <span>
                                                <span class="block font-semibold">{{ $label }}</span>
                                                <span class="block text-[10px] leading-snug text-ink-400">{{ $capabilities['export']['fields'][$field]['note'] ?? '' }}</span>
                                            </span>
                                        </label>
                                    @endforeach
                                </div>
                            </fieldset>
                            <div class="flex flex-wrap items-center gap-2">
                                <button type="submit" class="btn btn-primary btn-sm">
                                    <i data-lucide="upload" class="h-3.5 w-3.5" aria-hidden="true"></i>
                                    Sinkronkan ke {{ $marketplaceLabel }}
                                </button>
                                @if ($canPull)
                                    <button type="submit" form="pull-form" class="btn btn-secondary btn-sm">
                                        <i data-lucide="arrow-down-to-line" class="h-3.5 w-3.5" aria-hidden="true"></i>
                                        Tarik Data dari {{ $marketplaceLabel }}
                                    </button>
                                @endif
                            </div>
                        </form>
                    @else
                        <div class="mt-3.5 flex items-start gap-2 rounded-xl bg-amber-50 px-3.5 py-2.5 text-xs text-amber-900 ring-1 ring-inset ring-amber-600/15">
                            <i data-lucide="info" class="mt-0.5 h-4 w-4 shrink-0 text-amber-600" aria-hidden="true"></i>
                            <div>{{ $capabilities['export']['note'] }}</div>
                        </div>
                        @if ($canPull)
                            <form id="pull-form" method="POST" action="{{ route('products.pull', $product->id) }}" class="mt-3">
                                @csrf
                                <button type="submit" class="btn btn-secondary btn-sm">
                                    <i data-lucide="arrow-down-to-line" class="h-3.5 w-3.5" aria-hidden="true"></i>
                                    Tarik Data dari {{ $marketplaceLabel }}
                                </button>
                            </form>
                        @endif
                    @endif

                    @if ($canExport && $canPull)
                        <form id="pull-form" method="POST" action="{{ route('products.pull', $product->id) }}" class="hidden">@csrf</form>
                    @endif
                </section>

                <section class="card card-pad">
                    <h3 class="section-title">Status Sinkronisasi</h3>
                    <dl class="mt-3 divide-y divide-ink-100 text-sm">
                        <div class="flex items-center justify-between gap-3 py-2.5 first:pt-0">
                            <dt class="text-ink-500">Status</dt>
                            <dd><x-ui.badge :tone="$product->syncStateTone()" dot>{{ $product->syncStateLabel() }}</x-ui.badge></dd>
                        </div>
                        <div class="flex items-center justify-between gap-3 py-2.5">
                            <dt class="text-ink-500">Terakhir</dt>
                            <dd class="text-xs font-medium text-ink-800">{{ $product->synced_at?->format('d M Y H:i') ?? 'Belum pernah' }}</dd>
                        </div>
                        <div class="flex items-center justify-between gap-3 py-2.5">
                            <dt class="text-ink-500">Arah</dt>
                            <dd class="text-xs font-medium text-ink-800">{{ $directionLabels[$product->last_sync_direction] ?? '—' }}</dd>
                        </div>
                        <div class="flex items-start justify-between gap-3 py-2.5">
                            <dt class="text-ink-500">Field</dt>
                            <dd class="text-right text-xs font-medium text-ink-800">{{ is_array($product->last_sync_fields) && $product->last_sync_fields !== [] ? implode(', ', $product->last_sync_fields) : '—' }}</dd>
                        </div>
                        <div class="flex items-start justify-between gap-3 py-2.5 last:pb-0">
                            <dt class="text-ink-500">Error</dt>
                            <dd class="max-w-[180px] text-right text-xs font-medium {{ $product->sync_error ? 'text-red-600' : 'text-ink-500' }}">{{ $product->sync_error ?: '—' }}</dd>
                        </div>
                    </dl>
                </section>
            </div>

            <section class="card overflow-hidden">
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-ink-100 px-4 py-3 sm:px-5">
                    <div>
                        <h3 class="section-title">Riwayat Sinkronisasi</h3>
                        <p class="section-subtitle">{{ $syncLogs->count() }} aktivitas terakhir untuk produk ini.</p>
                    </div>
                    <a href="{{ route('products.sync.index', ['product' => $product->id]) }}" class="btn btn-secondary btn-sm">
                        <i data-lucide="history" class="h-3.5 w-3.5" aria-hidden="true"></i>
                        Semua Riwayat
                    </a>
                </div>

                @if ($syncLogs->isEmpty())
                    <div class="flex items-center gap-2.5 px-4 py-4 text-sm text-ink-500 sm:px-5">
                        <i data-lucide="info" class="h-4 w-4 text-ink-400" aria-hidden="true"></i>
                        Belum ada riwayat sinkronisasi katalog untuk produk ini.
                    </div>
                @else
                    <div class="overflow-x-auto">
                        <table class="table min-w-[820px]">
                            <thead>
                                <tr>
                                    <th scope="col">Waktu</th>
                                    <th scope="col">Arah</th>
                                    <th scope="col">Aksi</th>
                                    <th scope="col">Field</th>
                                    <th scope="col">Status</th>
                                    <th scope="col">Keterangan</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-ink-100 bg-white">
                                @foreach ($syncLogs as $log)
                                    <tr>
                                        <td class="whitespace-nowrap text-xs text-ink-600">{{ $log->created_at?->format('d M Y H:i') }}</td>
                                        <td class="text-xs text-ink-700">{{ $log->directionLabel() }}</td>
                                        <td class="text-xs text-ink-700">{{ $log->actionLabel() }}</td>
                                        <td class="max-w-[200px] text-[11px] text-ink-600">{{ $log->fieldLabels() !== [] ? implode(', ', $log->fieldLabels()) : '—' }}</td>
                                        <td><x-ui.badge :tone="$log->statusTone()" dot>{{ $log->statusLabel() }}</x-ui.badge></td>
                                        <td class="max-w-[280px] text-[11px] text-ink-600">
                                            <p class="truncate" title="{{ $log->message }}">{{ $log->message ?: '—' }}</p>
                                            @if ($log->error)
                                                <p class="mt-0.5 truncate text-red-600" title="{{ $log->error }}">{{ $log->error }}</p>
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

        {{-- Stok ringkas --}}
        <div x-show="tab === 'stok'" class="space-y-4">
            <section class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                <div class="card p-3.5">
                    <p class="eyebrow">Stok Gudang Utama</p>
                    <p class="mt-1 text-lg font-extrabold tracking-tight {{ $stockTone['text'] }}">{{ $fmtCount($product->stock_available) }}</p>
                    <p class="text-[10px] text-ink-500">{{ $stockLabel }}</p>
                </div>
                <div class="card p-3.5">
                    <p class="eyebrow">Total Stok Minimum</p>
                    <p class="mt-1 text-lg font-extrabold tracking-tight text-ink-900">{{ $fmtCount($minStockTotal) }}</p>
                    <p class="text-[10px] text-ink-500">Ambang peringatan stok menipis</p>
                </div>
                <div class="card p-3.5">
                    <p class="eyebrow">Stok Dipesan</p>
                    <p class="mt-1 text-lg font-extrabold tracking-tight text-ink-900">{{ $fmtCount($product->stock_reserved) }}</p>
                    <p class="text-[10px] text-ink-500">Reservasi dari pesanan marketplace</p>
                </div>
                <div class="card p-3.5">
                    <p class="eyebrow">Jumlah Varian</p>
                    <p class="mt-1 text-lg font-extrabold tracking-tight text-ink-900">{{ $fmtCount($variations->count()) }}</p>
                    <p class="text-[10px] text-ink-500">Baris stok per varian</p>
                </div>
            </section>

            <section class="card card-pad">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h3 class="section-title">Ringkasan Persediaan</h3>
                        <p class="section-subtitle">Barang masuk/keluar, penyesuaian stok, purchase order, dan riwayat pergerakan dikelola di halaman Stok.</p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <a href="{{ route('stock.index') }}" class="btn btn-primary btn-sm">
                            <i data-lucide="warehouse" class="h-3.5 w-3.5" aria-hidden="true"></i>
                            Buka Halaman Stok
                        </a>
                        <a href="{{ route('stock.history', ['product' => $product->id]) }}" class="btn btn-secondary btn-sm">
                            <i data-lucide="history" class="h-3.5 w-3.5" aria-hidden="true"></i>
                            Riwayat Stok
                        </a>
                    </div>
                </div>
                <div class="mt-3 rounded-xl bg-ink-50 px-3.5 py-2.5 text-xs text-ink-600 ring-1 ring-inset ring-ink-200/70">
                    Perubahan stok di ThreeShop tetap otomatis mengirim stok ke marketplace melalui alur sinkronisasi stok yang sudah berjalan. Sinkronisasi katalog di tab Sinkronisasi tidak mengubah stok gudang utama.
                </div>
            </section>
        </div>
    </div>
@endsection
