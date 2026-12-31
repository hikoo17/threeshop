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
@endphp

@section('content')
    <div class="space-y-5">
        {{-- Top bar aksi --}}
        <div class="flex flex-wrap items-center justify-between gap-2">
            <a href="{{ route('products.index') }}" class="btn btn-secondary btn-sm">
                <i data-lucide="arrow-left" class="h-4 w-4" aria-hidden="true"></i>
                Kembali
            </a>

            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('stock.index', ['movement' => 'in', 'variation' => $variations->first()?->id]) }}" class="btn btn-secondary btn-sm">
                    <i data-lucide="warehouse" class="h-4 w-4" aria-hidden="true"></i>
                    Tambah Stok
                </a>

                @if ($product->isLocal() && $product->shop?->marketplace?->code === 'shopee')
                    <form method="POST" action="{{ route('products.publish', $product->id) }}" class="inline">
                        @csrf
                        <button type="submit" class="btn btn-secondary btn-sm">
                            <i data-lucide="send" class="h-4 w-4" aria-hidden="true"></i>
                            Kirim ke Shopee
                        </button>
                    </form>
                @endif

                <a href="{{ route('stock.history', ['product' => $product->id]) }}" class="btn btn-secondary btn-sm">
                    <i data-lucide="history" class="h-4 w-4" aria-hidden="true"></i>
                    Riwayat Pergerakan
                </a>

                <a href="{{ route('products.edit', $product->id) }}" class="btn btn-primary btn-sm">
                    <i data-lucide="pencil" class="h-4 w-4" aria-hidden="true"></i>
                    Ubah Produk
                </a>

                <form method="POST" action="{{ route('products.destroy', $product->id) }}"
                      data-confirm="Hapus produk &quot;{{ $product->name }}&quot;? Produk yang dihapus tidak dapat dikembalikan."
                      data-confirm-title="Hapus produk"
                      data-confirm-button="Ya, hapus">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-danger btn-sm">
                        <i data-lucide="trash-2" class="h-4 w-4" aria-hidden="true"></i>
                        Hapus
                    </button>
                </form>
            </div>
        </div>

        {{-- Header produk --}}
        <section class="card card-pad" x-data="{ activeImg: '{{ $images[0] ?? '' }}' }">
            <div class="flex flex-col gap-6 lg:flex-row lg:items-start">
                {{-- Galeri --}}
                <div class="shrink-0 space-y-2.5">
                    <div class="relative h-36 w-36 overflow-hidden rounded-2xl border border-ink-100 bg-ink-50 sm:h-44 sm:w-44">
                        <template x-if="activeImg">
                            <img :src="activeImg" alt="{{ $product->name }}" class="h-full w-full object-cover" referrerpolicy="no-referrer">
                        </template>
                        <template x-if="!activeImg">
                            <span class="flex h-full w-full items-center justify-center text-ink-400">
                                <i data-lucide="package" class="h-11 w-11" aria-hidden="true"></i>
                            </span>
                        </template>
                        @if ($discountPct)
                            <span class="absolute left-2 top-2 rounded-md bg-rose-600 px-1.5 py-0.5 text-[10px] font-bold text-white shadow-sm">
                                -{{ $discountPct }}%
                            </span>
                        @endif
                    </div>

                    @if (count($images) > 1)
                        <div class="flex w-36 flex-wrap gap-1.5 sm:w-44">
                            @foreach ($images as $imgUrl)
                                <button type="button"
                                        @click="activeImg = '{{ e($imgUrl) }}'"
                                        :class="activeImg === '{{ e($imgUrl) }}' ? 'ring-2 ring-forest-600 border-forest-600' : 'border-ink-200 opacity-80 hover:opacity-100'"
                                        class="h-10 w-10 overflow-hidden rounded-lg border bg-ink-50 transition">
                                    <img src="{{ $imgUrl }}" alt="Thumbnail {{ $loop->iteration }}" class="h-full w-full object-cover" loading="lazy" referrerpolicy="no-referrer">
                                </button>
                            @endforeach
                        </div>
                    @endif
                </div>

                {{-- Detail utama --}}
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

                    {{-- Metadata singkat --}}
                    <div class="mt-2.5 flex flex-wrap items-center gap-x-4 gap-y-1.5 text-xs text-ink-500">
                        <span class="inline-flex items-center gap-1.5">
                            Kode Produk
                            <code class="rounded bg-ink-100 px-1.5 py-0.5 font-mono text-[11px] font-semibold text-ink-800">{{ $product->external_item_id }}</code>
                        </span>
                        <span class="inline-flex items-center gap-1.5">
                            SKU
                            <span class="font-semibold text-ink-800">{{ $product->sku ?: '—' }}</span>
                        </span>
                        @if ($product->category_id)
                            <span>Kategori <span class="font-semibold text-ink-800">{{ $product->category_id }}</span></span>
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

                    {{-- KPI cards --}}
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
                            <p class="mt-1 text-base font-extrabold tracking-tight {{ $stockTone['text'] }}">
                                {{ $fmtCount($product->stock_available) }}
                            </p>
                        </div>

                        <div class="rounded-xl border border-ink-100 bg-ink-50/70 px-3.5 py-3">
                            <p class="eyebrow">Stok P.O.</p>
                            <p class="mt-1 text-base font-extrabold tracking-tight text-ink-900">
                                {{ $product->is_po ? $fmtCount($product->stock_po) : '—' }}
                            </p>
                        </div>

                        <div class="rounded-xl border border-ink-100 bg-ink-50/70 px-3.5 py-3">
                            <p class="eyebrow">Total Variasi</p>
                            <p class="mt-1 text-base font-extrabold tracking-tight text-ink-900">{{ $fmtCount($variations->count()) }}</p>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        {{-- Konten utama + sidebar --}}
        <div class="grid gap-5 lg:grid-cols-3">
            <div class="space-y-5 lg:col-span-2">
                {{-- Deskripsi --}}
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

                {{-- Video --}}
                @if ($product->video_url)
                    <section class="card card-pad">
                        <h3 class="section-title">Video Produk</h3>
                        <div class="mt-3.5 overflow-hidden rounded-xl border border-ink-100 bg-ink-950">
                            <video src="{{ $product->video_url }}" controls preload="metadata" class="max-h-96 w-full object-contain"></video>
                        </div>
                    </section>
                @endif

                {{-- Variasi --}}
                <section class="card overflow-hidden">
                    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-ink-100 px-5 py-4 sm:px-6">
                        <div>
                            <h3 class="section-title">Variasi</h3>
                            <p class="section-subtitle">{{ $fmtCount($variations->count()) }} baris varian terdaftar.</p>
                        </div>
                        <x-ui.badge tone="neutral">{{ $fmtCount($variations->count()) }} varian</x-ui.badge>
                    </div>

                    @if ($variations->isEmpty())
                        <x-ui.empty icon="package" title="Data varian belum tersedia" description="Belum ada data varian untuk produk ini. Edit produk untuk menambahkan stok." class="py-8" />
                    @else
                        <div class="overflow-x-auto">
                            <table class="table min-w-[600px]">
                                <thead>
                                    <tr>
                                        <th scope="col">Variasi</th>
                                        <th scope="col">SKU</th>
                                        <th scope="col" class="text-right">Harga</th>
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
                                                            {{ $variation->name ?: ($variation->isUtama() ? 'Utama (tanpa variasi)' : 'Varian') }}
                                                        </p>
                                                        @if ($variationOptions !== '')
                                                            <p class="mt-0.5 max-w-[280px] truncate text-[11px] text-ink-500" title="{{ $variationOptions }}">
                                                                {{ $variationOptions }}
                                                            </p>
                                                        @endif
                                                        @if ($variation->is_po)
                                                            <p class="mt-1 text-[10px] font-semibold text-sky-600">
                                                                P.O. {{ $variation->poEstimateDays() }} hari{{ $variation->po_note ? ' · '.$variation->po_note : '' }}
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
                    <dl class="mt-4 divide-y divide-ink-100 text-sm">
                        <div class="flex items-center justify-between gap-3 py-2.5 first:pt-0">
                            <dt class="text-ink-500">Status</dt>
                            <dd><x-ui.badge :tone="$product->isActive() ? 'success' : 'neutral'" dot>{{ $product->statusLabel() }}</x-ui.badge></dd>
                        </div>
                        <div class="flex items-center justify-between gap-3 py-2.5">
                            <dt class="text-ink-500">Sumber</dt>
                            <dd class="text-right font-medium text-ink-800">{{ $product->isLocal() ? 'Ditambahkan manual' : 'Dari toko '.($product->shop?->marketplace?->name ?? 'Shopee') }}</dd>
                        </div>
                        <div class="flex items-center justify-between gap-3 py-2.5">
                            <dt class="text-ink-500">Jumlah Variasi</dt>
                            <dd class="font-medium text-ink-800">{{ $fmtCount($variations->count()) }}</dd>
                        </div>
                        <div class="flex items-center justify-between gap-3 py-2.5">
                            <dt class="text-ink-500">Kategori</dt>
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
                        <dl class="mt-4 divide-y divide-ink-100 text-sm">
                            @foreach ($extraAttributes as $label => $value)
                                <div class="flex items-center justify-between gap-3 py-2.5 first:pt-0 last:pb-0">
                                    <dt class="text-ink-500">{{ $label }}</dt>
                                    <dd class="text-right text-xs font-medium text-ink-800">
                                        {{ is_bool($value) ? ($value ? 'Ya' : 'Tidak') : $value }}
                                    </dd>
                                </div>
                            @endforeach
                        </dl>
                    </section>
                @endif

                @if ($shop)
                    <section class="card card-pad">
                        <h3 class="section-title">Toko</h3>
                        <dl class="mt-4 divide-y divide-ink-100 text-sm">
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
                                <dd class="font-medium text-ink-800">{{ $shop->marketplace?->name ?? 'Shopee' }}</dd>
                            </div>
                        </dl>
                    </section>
                @endif
            </div>
        </div>
    </div>
@endsection
