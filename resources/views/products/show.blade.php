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
                @if ($product->isLocal() && $product->shop?->marketplace?->code === 'shopee')
                    <form method="POST" action="{{ route('products.publish', $product->id) }}" class="inline">
                        @csrf
                        <button type="submit" class="btn btn-secondary btn-sm">
                            <i data-lucide="send" class="h-4 w-4" aria-hidden="true"></i>
                            Kirim ke Shopee
                        </button>
                    </form>
                @endif
                <a href="{{ route('products.edit', $product->id) }}" class="btn btn-primary btn-sm">
                    <i data-lucide="pencil" class="h-4 w-4" aria-hidden="true"></i>
                    Edit Produk
                </a>
                <form method="POST" action="{{ route('products.destroy', $product->id) }}" data-confirm="Hapus produk &quot;{{ $product->name }}&quot;? Produk yang dihapus tidak dapat dikembalikan." data-confirm-title="Hapus produk" data-confirm-button="Ya, hapus">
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
        <section class="card card-pad">
            <div class="flex flex-col gap-5 sm:flex-row sm:items-start">
                <div class="shrink-0 space-y-2">
                    @if ($product->image_url)
                        <img src="{{ $product->image_url }}" alt="{{ $product->name }}" class="h-28 w-28 rounded-2xl border border-ink-100 bg-ink-50 object-cover sm:h-32 sm:w-32" referrerpolicy="no-referrer">
                    @else
                        <span class="flex h-28 w-28 items-center justify-center rounded-2xl bg-ink-100 text-ink-400 sm:h-32 sm:w-32"><i data-lucide="package" class="h-10 w-10" aria-hidden="true"></i></span>
                    @endif
                    @if (count($product->imageList()) > 1)
                        <div class="flex w-28 flex-wrap gap-1.5 sm:w-32">
                            @foreach ($product->imageList() as $imgUrl)
                                <img src="{{ $imgUrl }}" alt="" class="h-8 w-8 rounded-lg border border-ink-100 bg-ink-50 object-cover" loading="lazy" referrerpolicy="no-referrer">
                            @endforeach
                        </div>
                    @endif
                </div>

                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <h2 class="text-lg font-extrabold tracking-tight text-ink-900 sm:text-xl">{{ $product->name }}</h2>
                        <x-ui.badge :tone="$product->isActive() ? 'success' : 'neutral'" dot>{{ $product->statusLabel() }}</x-ui.badge>
                        @if ($product->isLocal())
                            <x-ui.badge tone="info">Produk manual</x-ui.badge>
                        @endif
                        @if ($product->is_po)
                            <x-ui.badge tone="info" icon="clock">Pre-Order · {{ $product->poEstimateDays() }} hari</x-ui.badge>
                        @endif
                    </div>

                    <div class="mt-2 flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-ink-500">
                        <span>Kode Produk <span class="mono font-semibold text-ink-800">{{ $product->external_item_id }}</span></span>
                        <span>SKU <span class="font-semibold text-ink-800">{{ $product->sku ?: '—' }}</span></span>
                        @if ($product->category_id)
                            <span>Kategori <span class="font-semibold text-ink-800">{{ $product->category_id }}</span></span>
                        @endif
                        @if ($shop)
                            <span class="inline-flex items-center gap-1.5">
                                <i data-lucide="store" class="h-3.5 w-3.5 text-forest-700" aria-hidden="true"></i>
                                <a href="{{ route('shops.show', $shop->id) }}" class="font-semibold text-ink-800 hover:text-forest-700">{{ $shop->name }}</a>
                            </span>
                        @endif
                    </div>

                    @if ($product->is_po && $product->po_note)
                        <div class="mt-3 rounded-xl bg-sky-50 px-3.5 py-2.5 text-xs text-sky-900 ring-1 ring-inset ring-sky-600/15"><span class="font-semibold">Catatan P.O.:</span> {{ $product->po_note }}</div>
                    @endif

                    <div class="mt-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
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
                            <p class="eyebrow">Stok Asli</p>
                            <p class="mt-1 text-base font-extrabold tracking-tight text-ink-900">{{ $fmtCount($product->stock_available) }}</p>
                            <p class="mt-0.5 text-[10px] text-ink-400">Barang siap kirim</p>
                        </div>
                        <div class="rounded-xl bg-ink-50 px-3.5 py-3">
                            <p class="eyebrow">Stok PO</p>
                            <p class="mt-1 text-base font-extrabold tracking-tight {{ $product->is_po && $product->stock_po > 0 ? 'text-sky-700' : 'text-ink-400' }}">{{ $fmtCount($product->stock_po) }}</p>
                            <p class="mt-0.5 text-[10px] text-ink-400">
                                @if ($product->is_po)
                                    Pre-order · estimasi {{ $product->poEstimateDays() }} hari
                                @else
                                    P.O. tidak aktif
                                @endif
                            </p>
                        </div>
                        <div class="rounded-xl bg-ink-50 px-3.5 py-3">
                            <p class="eyebrow">Status Stok</p>
                            <div class="mt-1.5">
                                <x-ui.badge :tone="$stockTone['badge']" dot>{{ $stockLabels[$stockIndicator] ?? $stockIndicator }}</x-ui.badge>
                            </div>
                            <p class="mt-1 text-[10px] text-ink-400">Batas stok menipis: {{ $threshold }} unit</p>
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
                    @if ($product->description)
                        <div class="mt-4 whitespace-pre-line text-[13px] leading-relaxed text-ink-700">{{ $product->description }}</div>
                    @else
                        <x-ui.empty icon="scroll-text" title="Belum ada deskripsi" description="Tambahkan deskripsi produk melalui tombol Edit Produk." class="py-8" />
                    @endif
                </section>

                @if ($product->video_url)
                    <section class="card card-pad">
                        <h3 class="section-title">Video Produk</h3>
                        <div class="mt-4 overflow-hidden rounded-xl border border-ink-100 bg-ink-50">
                            <video src="{{ $product->video_url }}" controls class="max-h-96 w-full object-contain"></video>
                        </div>
                    </section>
                @endif

                {{-- Variasi --}}
                <section class="card overflow-hidden">
                    <div class="flex flex-wrap items-center justify-between gap-2 px-5 pb-3 pt-5 sm:px-6">
                        <div>
                            <h3 class="section-title">Variasi &amp; Stok</h3>
                            <p class="section-subtitle">
                                {{ $variations->count() }} baris varian. Stok PO bisa diatur dari halaman Inventory atau Edit Produk.
                            </p>
                        </div>
                        <x-ui.badge tone="neutral">{{ $variations->count() }} varian</x-ui.badge>
                    </div>

                    @if ($variations->isEmpty())
                        <x-ui.empty icon="package" title="Data varian belum tersedia" description="Belum ada data varian untuk produk ini. Edit produk untuk menambahkan stok." class="py-8" />
                    @else
                        <div class="overflow-x-auto">
                            <table class="table min-w-[860px]">
                                <thead>
                                    <tr>
                                        <th scope="col">Variasi</th>
                                        <th scope="col">SKU</th>
                                        <th scope="col" class="text-right">Harga</th>
                                        <th scope="col" class="text-right">Stok Asli</th>
                                        <th scope="col" class="text-right">Stok PO</th>
                                        <th scope="col">Status</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-ink-100 bg-white">
                                    @foreach ($variations as $variation)
                                        @php
                                            $variationStock = (int) $variation->stock_available;
                                            $variationPo = (int) $variation->stock_po;
                                            $variationIndicator = ShopeeInventoryService::indicator($variationStock, $threshold, $product->is_po ? $variationPo : 0);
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
                                                        @if ($variation->is_po)
                                                            <p class="mt-1 text-[10px] font-semibold text-sky-600">P.O. {{ $variation->poEstimateDays() }} hari{{ $variation->po_note ? ' · '.$variation->po_note : '' }}</p>
                                                        @endif
                                                    </div>
                                                </div>
                                            </td>
                                            <td class="text-xs text-ink-700">{{ $variation->sku ?: '—' }}</td>
                                            <td class="text-right text-xs">
                                                @if ((float) $variation->original_price > (float) $variation->price)
                                                    <span class="block text-[11px] text-ink-400 line-through">{{ $fmt($variation->original_price, $product->currency) }}</span>
                                                @endif
                                                <span class="font-semibold text-ink-900">{{ $fmt($variation->price, $product->currency) }}</span>
                                            </td>
                                            <td class="text-right">
                                                <span class="text-sm font-bold {{ $variationStock <= 0 ? ($variationPo > 0 ? 'text-sky-700' : 'text-red-700') : ($variationIndicator === ShopeeInventoryService::INDICATOR_LOW ? 'text-amber-700' : 'text-ink-900') }}">{{ $fmtCount($variationStock) }}</span>
                                                @if ($variation->stock_reserved > 0)
                                                    <p class="mt-0.5 text-[10px] text-ink-400">{{ $fmtCount($variation->stock_reserved) }} sedang dipesan</p>
                                                @endif
                                            </td>
                                            <td class="text-right">
                                                <span class="text-sm font-bold {{ $variationPo > 0 ? 'text-sky-700' : 'text-ink-300' }}">{{ $fmtCount($variationPo) }}</span>
                                            </td>
                                            <td>
                                                <x-ui.badge :tone="$variationTone['badge']" dot>{{ $stockLabels[$variationIndicator] ?? $variationIndicator }}</x-ui.badge>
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
                            <dt class="text-ink-500">Status</dt>
                            <dd><x-ui.badge :tone="$product->isActive() ? 'success' : 'neutral'" dot>{{ $product->statusLabel() }}</x-ui.badge></dd>
                        </div>
                        <div class="flex items-center justify-between gap-3">
                            <dt class="text-ink-500">Sumber</dt>
                            <dd class="font-medium text-ink-800">{{ $product->isLocal() ? 'Ditambahkan manual' : 'Dari toko '.($product->shop?->marketplace?->name ?? 'Shopee') }}</dd>
                        </div>
                        <div class="flex items-center justify-between gap-3">
                            <dt class="text-ink-500">Jumlah Variasi</dt>
                            <dd class="font-medium text-ink-800">{{ $variations->count() }}</dd>
                        </div>
                        <div class="flex items-center justify-between gap-3">
                            <dt class="text-ink-500">Kategori</dt>
                            <dd class="text-right text-xs font-medium text-ink-800">{{ $product->category_id ?: '—' }}</dd>
                        </div>
                        <div class="flex items-center justify-between gap-3">
                            <dt class="text-ink-500">Mata Uang</dt>
                            <dd class="font-medium text-ink-800">{{ $product->currency ?: '—' }}</dd>
                        </div>
                        <div class="flex items-center justify-between gap-3">
                            <dt class="text-ink-500">Terakhir Diperbarui</dt>
                            <dd class="text-xs font-medium text-ink-800">{{ $product->item_updated_at?->format('d M Y H:i') ?? '—' }}</dd>
                        </div>
                        <div class="flex items-center justify-between gap-3">
                            <dt class="text-ink-500">Terakhir Diperbarui</dt>
                            <dd class="text-xs font-medium text-ink-800">{{ $product->synced_at?->format('d M Y H:i') ?? 'Belum pernah' }}</dd>
                        </div>
                    </dl>
                </section>

                @if ($extraAttributes !== [])
                    <section class="card card-pad">
                        <h3 class="section-title">Atribut Tambahan</h3>
                        <dl class="mt-4 space-y-3 text-sm">
                            @foreach ($extraAttributes as $label => $value)
                                <div class="flex items-center justify-between gap-3">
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
                        <dl class="mt-4 space-y-3 text-sm">
                            <div class="flex items-center justify-between gap-3">
                                <dt class="text-ink-500">Nama Toko</dt>
                                <dd class="text-right font-semibold text-ink-900">{{ $shop->name }}</dd>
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
    </div>
@endsection
