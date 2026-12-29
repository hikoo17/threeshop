@extends('layouts.app')

@section('title', 'Inventory')
@section('subtitle', 'Monitoring stok per varian/model dari snapshot Product API — hanya baca')

@php
    use App\Services\Shopee\ShopeeInventoryService;

    $fmt = fn ($value, $currency = null) => \App\Support\Money::format($value, $currency);
    $fmtCount = fn ($value) => number_format((int) $value, 0, ',', '.');
    $indicatorTones = [
        ShopeeInventoryService::INDICATOR_IN => ['badge' => 'success', 'dot' => 'bg-emerald-500'],
        ShopeeInventoryService::INDICATOR_LOW => ['badge' => 'warning', 'dot' => 'bg-amber-500'],
        ShopeeInventoryService::INDICATOR_OUT => ['badge' => 'danger', 'dot' => 'bg-red-500'],
    ];
    $indicatorCards = [
        ['key' => ShopeeInventoryService::INDICATOR_IN, 'label' => 'In Stock', 'value' => $summary['in_stock'], 'icon' => 'circle-check', 'tile' => 'bg-emerald-50 text-emerald-700 ring-emerald-600/10'],
        ['key' => ShopeeInventoryService::INDICATOR_LOW, 'label' => 'Low Stock', 'value' => $summary['low_stock'], 'icon' => 'triangle-alert', 'tile' => 'bg-amber-50 text-amber-700 ring-amber-600/10'],
        ['key' => ShopeeInventoryService::INDICATOR_OUT, 'label' => 'Out of Stock', 'value' => $summary['out_of_stock'], 'icon' => 'circle-alert', 'tile' => 'bg-red-50 text-red-700 ring-red-600/10'],
    ];
@endphp

@section('content')
    <div class="space-y-5">
        @if ($shopIds === [])
            <x-ui.alert tone="warning">
                @if ($selectedShop)
                    Toko <span class="font-semibold">{{ $selectedShop->name }}</span> {{ $selectedShop->is_mock ? 'adalah toko simulasi' : 'bukan toko Shopee' }}. Inventory hanya menampilkan stok dari toko Shopee nyata.
                    <a href="{{ route('inventory.index', ['shop' => 'all']) }}" class="font-semibold underline">Tampilkan semua toko Shopee</a>.
                @else
                    Belum ada toko Shopee nyata yang terhubung. <a href="{{ route('connections.index') }}" class="font-semibold underline">Hubungkan akun Shopee</a> lalu jalankan sinkronisasi.
                @endif
            </x-ui.alert>
        @endif

        {{-- Ringkasan stok --}}
        <section class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4" aria-label="Ringkasan inventory">
            <div class="card flex items-center gap-4 p-4 sm:p-5">
                <span class="icon-tile bg-forest-50 text-forest-700 ring-1 ring-inset ring-forest-600/10"><i data-lucide="warehouse" class="h-5 w-5" aria-hidden="true"></i></span>
                <div class="min-w-0">
                    <p class="eyebrow">Total Available Stock</p>
                    <p class="mt-0.5 text-2xl font-extrabold tracking-tight text-ink-900">{{ $fmtCount($summary['total_stock']) }}</p>
                    <p class="mt-1 text-[11px] text-ink-500">Σ stok varian &middot; {{ $fmtCount($summary['total_variations']) }} varian dari {{ $fmtCount($summary['products']) }} produk</p>
                </div>
            </div>
            @foreach ($indicatorCards as $card)
                <a href="{{ route('inventory.index', array_filter(['indicator' => $card['key'], 'q' => $filters['q'] ?: null, 'shop' => $selectedShop?->id])) }}" class="card flex items-center gap-4 p-4 transition hover:-translate-y-0.5 hover:border-forest-300 hover:shadow-pop sm:p-5 {{ $filters['indicator'] === $card['key'] ? 'ring-2 ring-forest-500/40' : '' }}">
                    <span class="icon-tile ring-1 ring-inset {{ $card['tile'] }}"><i data-lucide="{{ $card['icon'] }}" class="h-5 w-5" aria-hidden="true"></i></span>
                    <div class="min-w-0">
                        <p class="eyebrow">{{ $card['label'] }}</p>
                        <p class="mt-0.5 text-2xl font-extrabold tracking-tight text-ink-900">{{ $fmtCount($card['value']) }}</p>
                        <p class="mt-1 text-[11px] text-ink-500">
                            @if ($card['key'] === ShopeeInventoryService::INDICATOR_IN)
                                Stok &gt; {{ $threshold }}
                            @elseif ($card['key'] === ShopeeInventoryService::INDICATOR_LOW)
                                Stok 1 – {{ $threshold }}
                            @else
                                Stok 0
                            @endif
                        </p>
                    </div>
                </a>
            @endforeach
        </section>

        <x-ui.alert tone="info">
            Stok dihitung dari <span class="font-semibold">actual variation/model stock</span> (<span class="mono">product_variations</span>). Produk tanpa variasi disimpan sebagai satu model default <span class="mono">"0"</span>, sehingga stok induk tidak pernah dijumlahkan bersama stok varian. Mode inventory ini <span class="font-semibold">read-only</span> — aplikasi tidak mengubah stok di Shopee.
            Ambang low stock saat ini: <span class="font-semibold">{{ $threshold }}</span> unit.
            <a href="{{ route('settings.index') }}#inventory-settings" class="font-semibold underline">Ubah ambang di Settings</a>.
        </x-ui.alert>

        {{-- Filter --}}
        <section class="card px-5 py-4 sm:px-6">
            <form method="GET" action="{{ route('inventory.index') }}" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-12 lg:items-end">
                <div class="lg:col-span-4">
                    <label for="inventory-search" class="label">Cari produk / SKU / Product ID</label>
                    <div class="relative">
                        <i data-lucide="search" class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-ink-400" aria-hidden="true"></i>
                        <input id="inventory-search" type="search" name="q" value="{{ $filters['q'] }}" placeholder="mis. Kaos Polos atau SKU-001" class="input pl-9">
                    </div>
                </div>
                <div class="lg:col-span-3">
                    <label for="inventory-shop" class="label">Toko</label>
                    <select id="inventory-shop" name="shop" class="input">
                        <option value="all" @selected(! $selectedShop)>Semua Toko Shopee</option>
                        @foreach ($contextShops as $ctxShop)
                            <option value="{{ $ctxShop->id }}" @selected($selectedShop?->id === $ctxShop->id)>{{ $ctxShop->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="lg:col-span-2">
                    <label for="inventory-indicator" class="label">Status stok</label>
                    <select id="inventory-indicator" name="indicator" class="input">
                        <option value="">Semua status</option>
                        @foreach ($indicatorLabels as $key => $label)
                            <option value="{{ $key }}" @selected($filters['indicator'] === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="lg:col-span-2">
                    <label for="inventory-sort" class="label">Urutkan</label>
                    <select id="inventory-sort" name="sort" class="input">
                        <option value="stock_asc" @selected($filters['sort'] === 'stock_asc')>Stok terendah</option>
                        <option value="stock_desc" @selected($filters['sort'] === 'stock_desc')>Stok tertinggi</option>
                        <option value="name_asc" @selected($filters['sort'] === 'name_asc')>Nama produk A–Z</option>
                        <option value="updated_desc" @selected($filters['sort'] === 'updated_desc')>Terakhir diperbarui</option>
                    </select>
                </div>
                <div class="flex gap-2 sm:col-span-2 lg:col-span-1 lg:justify-end">
                    @if ($filtered || $selectedShop)
                        <a href="{{ route('inventory.index') }}" class="btn btn-secondary" title="Reset filter" aria-label="Reset filter">
                            <i data-lucide="rotate-ccw" class="h-4 w-4" aria-hidden="true"></i>
                        </a>
                    @endif
                    <button type="submit" class="btn btn-primary flex-1 lg:flex-none">
                        <i data-lucide="filter" class="h-4 w-4" aria-hidden="true"></i>
                        <span class="lg:sr-only">Terapkan</span>
                    </button>
                </div>
            </form>
        </section>

        {{-- Tabel stok per varian --}}
        <section class="card overflow-hidden">
            <div class="flex flex-wrap items-center justify-between gap-2 px-5 pb-3 pt-5 sm:px-6">
                <div>
                    <h2 class="section-title">Stok per Produk &amp; Varian</h2>
                    <p class="section-subtitle">
                        @if ($selectedShop) Toko <span class="font-semibold text-ink-700">{{ $selectedShop->name }}</span> &middot; @else Semua toko Shopee nyata &middot; @endif
                        {{ $fmtCount($variations->total()) }} varian ditemukan
                        @if ($variations->total() > 0) &middot; halaman {{ $variations->currentPage() }} dari {{ $variations->lastPage() }} @endif
                    </p>
                </div>
                <div class="flex flex-wrap items-center gap-1.5">
                    <x-ui.badge tone="amber" icon="triangle-alert">Low stock ≤ {{ $threshold }}</x-ui.badge>
                    <form method="POST" action="{{ route('sync.run') }}">
                        @csrf
                        <input type="hidden" name="shop_id" value="{{ $selectedShop?->id ?? 'all' }}">
                        <button type="submit" class="btn btn-secondary btn-sm">
                            <i data-lucide="refresh-cw" class="h-3.5 w-3.5" aria-hidden="true"></i>
                            Refresh stok
                        </button>
                    </form>
                </div>
            </div>

            @if ($variations->isEmpty())
                <x-ui.empty
                    icon="warehouse"
                    :title="$filtered ? 'Tidak ada varian yang cocok' : 'Belum ada data stok tersinkron'"
                    :description="$filtered ? 'Coba ubah kata kunci, status stok, atau toko.' : ($shopIds === [] ? 'Hubungkan toko Shopee nyata lalu jalankan sinkronisasi.' : 'Stok per varian muncul setelah sinkronisasi produk Shopee (get_item_base_info + get_model_list) selesai. Akun Sandbox tanpa produk akan menampilkan keadaan kosong ini.')"
                >
                    <x-slot:action>
                        @if ($filtered)
                            <a href="{{ route('inventory.index') }}" class="btn btn-secondary">Reset filter</a>
                        @else
                            <a href="{{ route('products.index') }}" class="btn btn-secondary">Lihat Products</a>
                            <a href="{{ route('logs.index') }}" class="btn btn-secondary">Sync Logs</a>
                        @endif
                    </x-slot:action>
                </x-ui.empty>
            @else
                <div class="overflow-x-auto">
                    <table class="table min-w-[1120px]">
                        <thead>
                            <tr>
                                <th scope="col">Product</th>
                                <th scope="col">Variation / Model</th>
                                <th scope="col">SKU</th>
                                <th scope="col">Store</th>
                                <th scope="col" class="text-right">Price</th>
                                <th scope="col" class="text-right">Stock</th>
                                <th scope="col">Inventory Status</th>
                                <th scope="col" class="text-right">Action</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-ink-100 bg-white">
                            @foreach ($variations as $variation)
                                @php
                                    $product = $variation->product;
                                    $indicator = ShopeeInventoryService::indicator((int) $variation->stock_available, $threshold);
                                    $tone = $indicatorTones[$indicator] ?? $indicatorTones[ShopeeInventoryService::INDICATOR_IN];
                                    $options = is_array($variation->options) ? $variation->options : [];
                                @endphp
                                <tr>
                                    <td>
                                        <div class="flex items-center gap-3">
                                            @if ($product?->image_url)
                                                <img src="{{ $product->image_url }}" alt="" loading="lazy" class="h-10 w-10 shrink-0 rounded-lg border border-ink-100 object-cover" referrerpolicy="no-referrer">
                                            @else
                                                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-ink-100 text-ink-400"><i data-lucide="package" class="h-4 w-4" aria-hidden="true"></i></span>
                                            @endif
                                            <div class="min-w-0">
                                                @if ($product)
                                                    <a href="{{ route('products.show', $product->id) }}" class="line-clamp-2 max-w-[230px] text-[13px] font-semibold text-ink-900 hover:text-forest-700">{{ $product->name }}</a>
                                                    <p class="mt-0.5 text-[11px] text-ink-500">Item ID <span class="mono">{{ $product->external_item_id }}</span></p>
                                                @else
                                                    <span class="text-xs text-ink-400">Produk tidak tersedia</span>
                                                @endif
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <p class="max-w-[170px] truncate text-xs font-medium text-ink-900">{{ $variation->name ?: ($variation->isDefault() ? 'Default (tanpa variasi)' : 'Varian') }}</p>
                                        @if ($variation->isDefault())
                                            <p class="mt-0.5 text-[10px] text-ink-400">Model default · stok tingkat produk</p>
                                        @else
                                            <p class="mt-0.5 text-[10px] text-ink-400">Model ID <span class="mono">{{ $variation->external_model_id }}</span></p>
                                        @endif
                                        @if ($options !== [])
                                            <p class="mt-0.5 max-w-[190px] truncate text-[11px] text-ink-500">
                                                {{ collect($options)->map(fn ($opt) => is_array($opt) ? (($opt['name'] ?? '').': '.($opt['value'] ?? '')) : (string) $opt)->implode(' · ') }}
                                            </p>
                                        @endif
                                    </td>
                                    <td class="mono text-xs text-ink-700">{{ $variation->sku ?: ($product?->sku ?: '—') }}</td>
                                    <td>
                                        <p class="max-w-[140px] truncate text-xs font-semibold text-ink-900">{{ $variation->shop?->name ?? '—' }}</p>
                                        <p class="mono text-[11px] text-ink-500">{{ $variation->shop?->external_shop_id }}</p>
                                    </td>
                                    <td class="text-right text-xs font-semibold text-ink-900">{{ $fmt($variation->price, $product?->currency) }}</td>
                                    <td class="text-right">
                                        <span class="text-sm font-bold {{ $indicator === ShopeeInventoryService::INDICATOR_OUT ? 'text-red-700' : ($indicator === ShopeeInventoryService::INDICATOR_LOW ? 'text-amber-700' : 'text-ink-900') }}">{{ $fmtCount($variation->stock_available) }}</span>
                                        @if ($variation->stock_reserved > 0)
                                            <p class="mt-0.5 text-[10px] text-ink-400">{{ $fmtCount($variation->stock_reserved) }} reserved</p>
                                        @endif
                                    </td>
                                    <td>
                                        <x-ui.badge :tone="$tone['badge']" dot>{{ $indicatorLabels[$indicator] ?? $indicator }}</x-ui.badge>
                                    </td>
                                    <td class="text-right">
                                        @if ($product)
                                            <a href="{{ route('products.show', $product->id) }}" class="btn btn-secondary btn-sm">
                                                Detail <i data-lucide="arrow-right" class="h-3.5 w-3.5" aria-hidden="true"></i>
                                            </a>
                                        @else
                                            <span class="text-[11px] text-ink-400">—</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @if ($variations->hasPages())
                    <div class="border-t border-ink-200/70 px-5 py-4 sm:px-6">{{ $variations->links() }}</div>
                @endif
            @endif
        </section>

        <p class="text-[11px] leading-relaxed text-ink-500">
            Sumber stok: <span class="mono">stock_info_v2.seller_stock[].stock</span> pada <span class="mono">get_item_base_info</span> / <span class="mono">get_model_list</span>.
            Inventory bersifat read-only; tidak ada perubahan stok yang dikirim ke Shopee.
        </p>
    </div>
@endsection
