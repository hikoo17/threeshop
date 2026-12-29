@extends('layouts.app')

@section('title', 'Products')
@section('subtitle', 'Katalog produk Shopee dari snapshot Product API — multi-toko')

@php
    $fmt = fn ($value, $currency = null) => \App\Support\Money::format($value, $currency);
    $fmtCount = fn ($value) => number_format((int) $value, 0, ',', '.');
    $hasStockAlert = fn (\App\Models\Product $product) => $product->stock_available <= 0 ? 'out' : ($product->stock_available <= $lowStockThreshold ? 'low' : null);
@endphp

@section('content')
    <div class="space-y-5">
        @if ($shopIds === [])
            <x-ui.alert tone="warning">
                @if ($selectedShop)
                    Toko <span class="font-semibold">{{ $selectedShop->name }}</span> {{ $selectedShop->is_mock ? 'adalah toko simulasi' : 'bukan toko Shopee' }}. Products hanya menampilkan katalog dari toko Shopee nyata.
                    <a href="{{ route('products.index', ['shop' => 'all']) }}" class="font-semibold underline">Tampilkan semua toko Shopee</a>.
                @else
                    Belum ada toko Shopee nyata yang terhubung. <a href="{{ route('connections.index') }}" class="font-semibold underline">Hubungkan akun Shopee</a> lalu jalankan sinkronisasi.
                @endif
            </x-ui.alert>
        @endif

        {{-- Ringkasan --}}
        <section class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4" aria-label="Ringkasan produk">
            <div class="card flex items-center gap-4 p-4 sm:p-5">
                <span class="icon-tile bg-forest-50 text-forest-700 ring-1 ring-inset ring-forest-600/10"><i data-lucide="package" class="h-5 w-5" aria-hidden="true"></i></span>
                <div>
                    <p class="eyebrow">Total Products</p>
                    <p class="mt-0.5 text-2xl font-extrabold tracking-tight text-ink-900">{{ $fmtCount($counts['total']) }}</p>
                </div>
            </div>
            <div class="card flex items-center gap-4 p-4 sm:p-5">
                <span class="icon-tile bg-emerald-50 text-emerald-700 ring-1 ring-inset ring-emerald-600/10"><i data-lucide="circle-check" class="h-5 w-5" aria-hidden="true"></i></span>
                <div>
                    <p class="eyebrow">Active</p>
                    <p class="mt-0.5 text-2xl font-extrabold tracking-tight text-emerald-700">{{ $fmtCount($counts['active']) }}</p>
                </div>
            </div>
            <div class="card flex items-center gap-4 p-4 sm:p-5">
                <span class="icon-tile bg-ink-100 text-ink-600 ring-1 ring-inset ring-ink-300/40"><i data-lucide="circle-slash" class="h-5 w-5" aria-hidden="true"></i></span>
                <div>
                    <p class="eyebrow">Inactive</p>
                    <p class="mt-0.5 text-2xl font-extrabold tracking-tight text-ink-700">{{ $fmtCount($counts['inactive']) }}</p>
                </div>
            </div>
            <a href="{{ route('inventory.index') }}" class="card flex items-center gap-4 p-4 transition hover:border-forest-300 hover:shadow-pop sm:p-5">
                <span class="icon-tile bg-amber-50 text-amber-700 ring-1 ring-inset ring-amber-600/10"><i data-lucide="warehouse" class="h-5 w-5" aria-hidden="true"></i></span>
                <div>
                    <p class="eyebrow">Inventory Monitoring</p>
                    <p class="mt-0.5 text-sm font-bold text-forest-700">Lihat stok per varian &amp; alert →</p>
                </div>
            </a>
        </section>

        {{-- Filter --}}
        <section class="card px-5 py-4 sm:px-6">
            <form method="GET" action="{{ route('products.index') }}" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-12 lg:items-end">
                <div class="lg:col-span-5">
                    <label for="product-search" class="label">Cari nama produk / SKU / ID</label>
                    <div class="relative">
                        <i data-lucide="search" class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-ink-400" aria-hidden="true"></i>
                        <input id="product-search" type="search" name="q" value="{{ $filters['q'] }}" placeholder="mis. Kaos Polos atau SKU-001" class="input pl-9">
                    </div>
                </div>
                <div class="lg:col-span-3">
                    <label for="product-shop" class="label">Toko</label>
                    <select id="product-shop" name="shop" class="input">
                        <option value="all" @selected(! $selectedShop)>Semua Toko Shopee</option>
                        @foreach ($contextShops as $ctxShop)
                            <option value="{{ $ctxShop->id }}" @selected($selectedShop?->id === $ctxShop->id)>{{ $ctxShop->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="lg:col-span-2">
                    <label for="product-status" class="label">Status listing</label>
                    <select id="product-status" name="status" class="input">
                        <option value="">Semua status</option>
                        <option value="active" @selected($filters['status'] === 'active')>Aktif (NORMAL)</option>
                        <option value="inactive" @selected($filters['status'] === 'inactive')>Nonaktif (UNLIST/BANNED/DELETED)</option>
                    </select>
                </div>
                <div class="lg:col-span-2">
                    <label for="product-sort" class="label">Urutkan</label>
                    <select id="product-sort" name="sort" class="input">
                        <option value="name_asc" @selected($filters['sort'] === 'name_asc')>Nama A–Z</option>
                        <option value="updated_desc" @selected($filters['sort'] === 'updated_desc')>Terakhir diubah</option>
                        <option value="newest" @selected($filters['sort'] === 'newest')>Terbaru dibuat</option>
                        <option value="stock_asc" @selected($filters['sort'] === 'stock_asc')>Stok terendah</option>
                        <option value="price_desc" @selected($filters['sort'] === 'price_desc')>Harga tertinggi</option>
                    </select>
                </div>
                <div class="flex gap-2 sm:col-span-2 lg:col-span-12 lg:justify-end">
                    @if ($filtered || $selectedShop)
                        <a href="{{ route('products.index') }}" class="btn btn-secondary">
                            <i data-lucide="rotate-ccw" class="h-4 w-4" aria-hidden="true"></i>
                            Reset
                        </a>
                    @endif
                    <button type="submit" class="btn btn-primary">
                        <i data-lucide="filter" class="h-4 w-4" aria-hidden="true"></i>
                        Terapkan filter
                    </button>
                </div>
            </form>
        </section>

        {{-- Tabel produk --}}
        <section class="card overflow-hidden">
            <div class="flex flex-wrap items-center justify-between gap-2 px-5 pb-3 pt-5 sm:px-6">
                <div>
                    <h2 class="section-title">Daftar Produk</h2>
                    <p class="section-subtitle">
                        @if ($selectedShop) Toko <span class="font-semibold text-ink-700">{{ $selectedShop->name }}</span> &middot; @else Semua toko Shopee nyata &middot; @endif
                        {{ $fmtCount($products->total()) }} produk ditemukan
                    </p>
                </div>
                <form method="POST" action="{{ route('sync.run') }}">
                    @csrf
                    <input type="hidden" name="shop_id" value="{{ $selectedShop?->id ?? 'all' }}">
                    <button type="submit" class="btn btn-secondary btn-sm">
                        <i data-lucide="refresh-cw" class="h-3.5 w-3.5" aria-hidden="true"></i>
                        Refresh produk
                    </button>
                </form>
            </div>

            @if ($products->isEmpty())
                <x-ui.empty
                    icon="package"
                    :title="$filtered ? 'Tidak ada produk yang cocok' : 'Belum ada produk tersinkron'"
                    :description="$filtered ? 'Coba ubah kata kunci atau filter status.' : ($shopIds === [] ? 'Hubungkan toko Shopee nyata lalu jalankan sinkronisasi.' : 'Produk diambil dari get_item_list, get_item_base_info, dan get_model_list. Akun Sandbox Shopee yang belum memiliki produk akan menampilkan keadaan kosong ini.')"
                >
                    <x-slot:action>
                        @if ($filtered)
                            <a href="{{ route('products.index') }}" class="btn btn-secondary">Reset filter</a>
                        @else
                            <a href="{{ route('shops.index') }}" class="btn btn-secondary">Connected Stores</a>
                            <a href="{{ route('logs.index') }}" class="btn btn-secondary">Sync Logs</a>
                        @endif
                    </x-slot:action>
                </x-ui.empty>
            @else
                <div class="overflow-x-auto">
                    <table class="table min-w-[1180px]">
                        <thead>
                            <tr>
                                <th scope="col">Product Image</th>
                                <th scope="col">Product Name</th>
                                <th scope="col">Product ID</th>
                                <th scope="col">SKU</th>
                                <th scope="col">Store</th>
                                <th scope="col" class="text-right">Price</th>
                                <th scope="col" class="text-right">Stock</th>
                                <th scope="col">Status</th>
                                <th scope="col" class="text-right">Action</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-ink-100 bg-white">
                            @foreach ($products as $product)
                                @php
                                    $firstVariation = $product->variations->first();
                                    $skuLabel = $product->sku ?: ($firstVariation?->sku ?: null);
                                    $alert = $hasStockAlert($product);
                                    $variationSkus = $product->variations->pluck('sku')->filter()->unique();
                                @endphp
                                <tr>
                                    <td>
                                        @if ($product->image_url)
                                            <img src="{{ $product->image_url }}" alt="{{ $product->name }}" loading="lazy" class="h-12 w-12 rounded-xl border border-ink-100 object-cover" referrerpolicy="no-referrer">
                                        @else
                                            <span class="flex h-12 w-12 items-center justify-center rounded-xl bg-ink-100 text-ink-400"><i data-lucide="package" class="h-5 w-5" aria-hidden="true"></i></span>
                                        @endif
                                    </td>
                                    <td>
                                        <a href="{{ route('products.show', $product->id) }}" class="line-clamp-2 max-w-[260px] text-[13px] font-semibold text-ink-900 hover:text-forest-700">{{ $product->name }}</a>
                                        <p class="mt-1 text-[11px] text-ink-500">
                                            @if ($product->has_model)
                                                {{ $product->variations_count }} variasi
                                            @else
                                                Tanpa variasi
                                            @endif
                                            @if ($product->category_id) &middot; Kategori <span class="mono">{{ $product->category_id }}</span> @endif
                                        </p>
                                    </td>
                                    <td class="mono text-xs text-ink-700">{{ $product->external_item_id }}</td>
                                    <td class="text-xs text-ink-700">
                                        @if ($skuLabel)
                                            <span class="mono font-semibold text-ink-800">{{ $skuLabel }}</span>
                                            @if ($variationSkus->count() > 1)
                                                <p class="mt-0.5 text-[11px] text-ink-400">+{{ $variationSkus->count() - 1 }} SKU varian lain</p>
                                            @endif
                                        @else
                                            <span class="text-ink-400">—</span>
                                        @endif
                                    </td>
                                    <td>
                                        <p class="max-w-[150px] truncate text-xs font-semibold text-ink-900">{{ $product->shop?->name ?? '—' }}</p>
                                        <p class="mono text-[11px] text-ink-500">{{ $product->shop?->external_shop_id }}</p>
                                    </td>
                                    <td class="text-right text-xs">
                                        @if ($product->original_price > $product->price)
                                            <span class="block text-[11px] text-ink-400 line-through">{{ $fmt($product->original_price, $product->currency) }}</span>
                                        @endif
                                        <span class="font-semibold text-ink-900">{{ $fmt($product->price, $product->currency) }}</span>
                                        @if ($product->has_model && $product->variations_count > 1)
                                            <p class="mt-0.5 text-[10px] text-ink-400">harga mulai</p>
                                        @endif
                                    </td>
                                    <td class="text-right">
                                        <span class="text-sm font-bold {{ $product->stock_available <= 0 ? 'text-red-700' : ($alert === 'low' ? 'text-amber-700' : 'text-ink-900') }}">{{ $fmtCount($product->stock_available) }}</span>
                                        @if ($alert === 'out')
                                            <p class="mt-0.5 text-[10px] font-semibold text-red-600">Out of Stock</p>
                                        @elseif ($alert === 'low')
                                            <p class="mt-0.5 text-[10px] font-semibold text-amber-600">Low Stock</p>
                                        @endif
                                    </td>
                                    <td>
                                        <x-ui.badge :tone="$product->isActive() ? 'success' : 'neutral'" dot>{{ $product->statusLabel() }}</x-ui.badge>
                                        <p class="mt-1 text-[10px] text-ink-400 mono">{{ $product->raw_status }}</p>
                                    </td>
                                    <td class="text-right">
                                        <a href="{{ route('products.show', $product->id) }}" class="btn btn-secondary btn-sm">
                                            Detail <i data-lucide="arrow-right" class="h-3.5 w-3.5" aria-hidden="true"></i>
                                        </a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @if ($products->hasPages())
                    <div class="border-t border-ink-200/70 px-5 py-4 sm:px-6">{{ $products->links() }}</div>
                @endif
            @endif
        </section>

        <p class="text-[11px] leading-relaxed text-ink-500">
            Sumber: <span class="mono">GET /api/v2/product/get_item_list</span> (status NORMAL, UNLIST, BANNED, DELETED), <span class="mono">GET /api/v2/product/get_item_base_info</span>, dan <span class="mono">GET /api/v2/product/get_model_list</span>.
            Stok yang ditampilkan adalah stok penjual (<span class="mono">stock_info_v2.seller_stock</span>) dan tidak diubah oleh aplikasi ini.
        </p>
    </div>
@endsection
