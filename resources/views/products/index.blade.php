@extends('layouts.app')

@section('title', 'Products')
@section('subtitle', 'Kelola katalog produk dan stok di semua toko Shopee Anda')

@php
    $fmt = fn ($value, $currency = null) => \App\Support\Money::format($value, $currency);
    $fmtCount = fn ($value) => number_format((int) $value, 0, ',', '.');
    $stockState = function (\App\Models\Product $product) use ($lowStockThreshold) {
        if ($product->stock_available > 0 && $product->stock_available <= $lowStockThreshold) {
            return ['label' => 'Stok menipis', 'class' => 'text-amber-600'];
        }
        if ($product->stock_available <= 0) {
            return $product->is_po && $product->stock_po > 0
                ? ['label' => 'Pre-Order', 'class' => 'text-sky-600']
                : ['label' => 'Stok habis', 'class' => 'text-red-600'];
        }

        return null;
    };
@endphp

@section('content')
    <div
        class="space-y-5"
        x-data="{
            poModal: false,
            poAction: '',
            poProduct: '',
            poVariants: [],
            openPo(payload) {
                this.poAction = payload.action;
                this.poProduct = payload.product;
                this.poVariants = payload.variants.map((variant) => ({ ...variant }));
                this.poModal = true;
            },
        }"
    >
        @if ($shopIds === [])
            <x-ui.alert tone="warning">
                @if ($selectedShop)
                    Toko <span class="font-semibold">{{ $selectedShop->name }}</span> {{ $selectedShop->is_mock ? 'adalah toko simulasi' : 'bukan toko Shopee' }}. Halaman ini hanya menampilkan produk dari toko Shopee nyata.
                    <a href="{{ route('products.index', ['shop' => 'all']) }}" class="font-semibold underline">Tampilkan semua toko Shopee</a>.
                @else
                    Belum ada toko Shopee nyata yang terhubung. <a href="{{ route('connections.index') }}" class="font-semibold underline">Hubungkan akun Shopee</a> untuk mulai menambahkan produk.
                @endif
            </x-ui.alert>
        @endif

        {{-- Ringkasan --}}
        <section class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4" aria-label="Ringkasan produk">
            <div class="card flex items-center gap-4 p-4 sm:p-5">
                <span class="icon-tile bg-forest-50 text-forest-700 ring-1 ring-inset ring-forest-600/10"><i data-lucide="package" class="h-5 w-5" aria-hidden="true"></i></span>
                <div>
                    <p class="eyebrow">Total Produk</p>
                    <p class="mt-0.5 text-2xl font-extrabold tracking-tight text-ink-900">{{ $fmtCount($counts['total']) }}</p>
                </div>
            </div>
            <div class="card flex items-center gap-4 p-4 sm:p-5">
                <span class="icon-tile bg-emerald-50 text-emerald-700 ring-1 ring-inset ring-emerald-600/10"><i data-lucide="circle-check" class="h-5 w-5" aria-hidden="true"></i></span>
                <div>
                    <p class="eyebrow">Aktif</p>
                    <p class="mt-0.5 text-2xl font-extrabold tracking-tight text-emerald-700">{{ $fmtCount($counts['active']) }}</p>
                </div>
            </div>
            <div class="card flex items-center gap-4 p-4 sm:p-5">
                <span class="icon-tile bg-ink-100 text-ink-600 ring-1 ring-inset ring-ink-300/40"><i data-lucide="circle-slash" class="h-5 w-5" aria-hidden="true"></i></span>
                <div>
                    <p class="eyebrow">Nonaktif</p>
                    <p class="mt-0.5 text-2xl font-extrabold tracking-tight text-ink-700">{{ $fmtCount($counts['inactive']) }}</p>
                </div>
            </div>
            <a href="{{ route('inventory.index') }}" class="card flex items-center gap-4 p-4 transition hover:border-forest-300 hover:shadow-pop sm:p-5">
                <span class="icon-tile bg-amber-50 text-amber-700 ring-1 ring-inset ring-amber-600/10"><i data-lucide="warehouse" class="h-5 w-5" aria-hidden="true"></i></span>
                <div class="min-w-0">
                    <p class="eyebrow">Total Stok</p>
                    <p class="mt-0.5 text-sm font-bold text-ink-900">Asli {{ $fmtCount($counts['stock']) }} &middot; PO {{ $fmtCount($counts['stock_po']) }}</p>
                    <p class="mt-0.5 text-[11px] font-semibold text-forest-700">Lihat Inventory &rarr;</p>
                </div>
            </a>
        </section>

        {{-- Filter --}}
        <section class="card px-5 py-4 sm:px-6">
            <form method="GET" action="{{ route('products.index') }}" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-12 lg:items-end">
                <div class="lg:col-span-5">
                    <label for="product-search" class="label">Cari produk / SKU / kode</label>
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
                    <label for="product-status" class="label">Status</label>
                    <select id="product-status" name="status" class="input">
                        <option value="">Semua status</option>
                        <option value="active" @selected($filters['status'] === 'active')>Aktif</option>
                        <option value="inactive" @selected($filters['status'] === 'inactive')>Nonaktif</option>
                    </select>
                </div>
                <div class="lg:col-span-2">
                    <label for="product-sort" class="label">Urutkan</label>
                    <select id="product-sort" name="sort" class="input">
                        <option value="name_asc" @selected($filters['sort'] === 'name_asc')>Nama A-Z</option>
                        <option value="updated_desc" @selected($filters['sort'] === 'updated_desc')>Terakhir diubah</option>
                        <option value="newest" @selected($filters['sort'] === 'newest')>Terbaru dibuat</option>
                        <option value="stock_asc" @selected($filters['sort'] === 'stock_asc')>Stok asli terendah</option>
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
                <div class="flex flex-wrap items-center gap-2">
                    <a href="{{ route('products.create') }}" class="btn btn-primary btn-sm">
                        <i data-lucide="plus" class="h-3.5 w-3.5" aria-hidden="true"></i>
                        Tambah Produk
                    </a>
                    <form method="POST" action="{{ route('sync.run') }}">
                        @csrf
                        <input type="hidden" name="shop_id" value="{{ $selectedShop?->id ?? 'all' }}">
                        <button type="submit" class="btn btn-secondary btn-sm">
                            <i data-lucide="refresh-cw" class="h-3.5 w-3.5" aria-hidden="true"></i>
                            Refresh dari Shopee
                        </button>
                    </form>
                </div>
            </div>

            @if ($products->isEmpty())
                <x-ui.empty
                    icon="package"
                    :title="$filtered ? 'Tidak ada produk yang cocok' : 'Belum ada produk'"
                    :description="$filtered ? 'Coba ubah kata kunci atau filter status.' : ($shopIds === [] ? 'Hubungkan toko Shopee nyata terlebih dahulu.' : 'Tambahkan produk secara manual atau jalankan Refresh dari Shopee untuk menarik katalog toko.')"
                >
                    <x-slot:action>
                        @if ($filtered)
                            <a href="{{ route('products.index') }}" class="btn btn-secondary">Reset filter</a>
                        @else
                            <a href="{{ route('products.create') }}" class="btn btn-primary">Tambah Produk</a>
                            <a href="{{ route('shops.index') }}" class="btn btn-secondary">Lihat Toko</a>
                        @endif
                    </x-slot:action>
                </x-ui.empty>
            @else
                <div class="overflow-x-auto">
                    <table class="table min-w-[1280px]">
                        <thead>
                            <tr>
                                <th scope="col">Gambar</th>
                                <th scope="col">Nama Produk</th>
                                <th scope="col">Kode Produk</th>
                                <th scope="col">SKU</th>
                                <th scope="col">Toko</th>
                                <th scope="col" class="text-right">Harga</th>
                                <th scope="col" class="text-right">Stok Asli</th>
                                <th scope="col" class="text-right">Stok PO</th>
                                <th scope="col">Status</th>
                                <th scope="col" class="text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-ink-100 bg-white">
                            @foreach ($products as $product)
                                @php
                                    $firstVariation = $product->variations->first();
                                    $skuLabel = $product->sku ?: ($firstVariation?->sku ?: null);
                                    $variationSkus = $product->variations->pluck('sku')->filter()->unique();
                                    $state = $stockState($product);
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
                                        <p class="mt-1 flex flex-wrap items-center gap-x-2 text-[11px] text-ink-500">
                                            <span>{{ $product->has_model ? $product->variations_count.' variasi' : 'Tanpa variasi' }}</span>
                                            @if ($product->isLocal())
                                                <x-ui.badge tone="info">Produk manual</x-ui.badge>
                                            @endif
                                            @if ($product->is_po)
                                                <x-ui.badge tone="info">P.O. {{ $product->poEstimateDays() }} hari</x-ui.badge>
                                            @endif
                                            @if ($product->category_id) <span>&middot; {{ $product->category_id }}</span> @endif
                                        </p>
                                    </td>
                                    <td class="mono text-xs text-ink-700">{{ $product->external_item_id }}</td>
                                    <td class="text-xs text-ink-700">
                                        @if ($skuLabel)
                                            <span class="font-semibold text-ink-800">{{ $skuLabel }}</span>
                                            @if ($variationSkus->count() > 1)
                                                <p class="mt-0.5 text-[11px] text-ink-400">+{{ $variationSkus->count() - 1 }} SKU varian lain</p>
                                            @endif
                                        @else
                                            <span class="text-ink-400">&mdash;</span>
                                        @endif
                                    </td>
                                    <td>
                                        <p class="max-w-[160px] truncate text-xs font-semibold text-ink-900">{{ $product->shop?->name ?? '—' }}</p>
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
                                        <span class="text-sm font-bold {{ $product->stock_available <= 0 ? 'text-ink-400' : ($state ? 'text-amber-700' : 'text-ink-900') }}">{{ $fmtCount($product->stock_available) }}</span>
                                        @if ($state)
                                            <p class="mt-0.5 text-[10px] font-semibold {{ $state['class'] }}">{{ $state['label'] }}</p>
                                        @endif
                                    </td>
                                    <td class="text-right">
                                        @if ($product->is_po)
                                            <span class="text-sm font-bold {{ $product->stock_po > 0 ? 'text-sky-700' : 'text-ink-300' }}">{{ $fmtCount($product->stock_po) }}</span>
                                            <p class="mt-0.5 text-[10px] font-semibold text-sky-600">P.O. {{ $product->poEstimateDays() }} hari</p>
                                        @else
                                            <span class="text-xs text-ink-300">—</span>
                                        @endif
                                    </td>
                                    <td>
                                        <x-ui.badge :tone="$product->isActive() ? 'success' : 'neutral'" dot>{{ $product->statusLabel() }}</x-ui.badge>
                                    </td>
                                    <td class="text-right">
                                        <div class="flex items-center justify-end gap-1">
                                            <button
                                                type="button"
                                                class="btn btn-secondary btn-sm"
                                                title="Atur stok PO produk ini"
                                                @click="openPo({{ \Illuminate\Support\Js::from([
                                                    'action' => route('products.po.update', $product->id),
                                                    'product' => $product->name,
                                                    'variants' => $product->variations->map(fn ($variation) => [
                                                        'id' => $variation->id,
                                                        'label' => $variation->isDefault() ? 'Default' : ($variation->name ?: 'Varian'),
                                                        'available' => (int) $variation->stock_available,
                                                        'stock_po' => (int) $variation->stock_po,
                                                    ])->values()->all(),
                                                ]) }})"
                                            >
                                                <i data-lucide="clock" class="h-3.5 w-3.5" aria-hidden="true"></i>
                                                Set P.O
                                            </button>
                                            <a href="{{ route('products.show', $product->id) }}" class="btn btn-secondary btn-sm">Detail</a>
                                            <a href="{{ route('products.edit', $product->id) }}" class="btn btn-ghost btn-icon" title="Edit produk" aria-label="Edit {{ $product->name }}">
                                                <i data-lucide="pencil" class="h-4 w-4" aria-hidden="true"></i>
                                            </a>
                                            <form method="POST" action="{{ route('products.destroy', $product->id) }}" data-confirm="Hapus produk &quot;{{ $product->name }}&quot;? Produk yang dihapus tidak dapat dikembalikan." data-confirm-title="Hapus produk" data-confirm-button="Ya, hapus">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="btn btn-ghost btn-icon text-red-600 hover:bg-red-50" title="Hapus produk" aria-label="Hapus {{ $product->name }}">
                                                    <i data-lucide="trash-2" class="h-4 w-4" aria-hidden="true"></i>
                                                </button>
                                            </form>
                                        </div>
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
            Produk manual yang ditambahkan dari web tidak terpengaruh sinkronisasi Shopee. Stok PO tetap tersimpan saat sinkronisasi produk Shopee.
        </p>

        {{-- Modal set stok PO --}}
        <div
            x-show="poModal"
            x-cloak
            x-transition.opacity.duration.150ms
            class="fixed inset-0 z-[95] flex items-center justify-center bg-forest-950/55 p-4 backdrop-blur-sm"
            role="dialog"
            aria-modal="true"
            aria-labelledby="po-modal-title"
            @click.self="poModal = false"
            @keydown.escape.window="poModal = false"
        >
            <div class="w-full max-w-lg rounded-2xl border border-ink-200/70 bg-white p-6 shadow-pop" @click.stop>
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <h2 id="po-modal-title" class="text-base font-semibold text-ink-900">Set Stok PO</h2>
                        <p class="mt-1 truncate text-xs text-ink-500" x-text="poProduct"></p>
                    </div>
                    <button type="button" class="btn btn-ghost btn-icon -mr-1 -mt-1" @click="poModal = false" aria-label="Tutup">
                        <i data-lucide="x" class="h-4 w-4" aria-hidden="true"></i>
                    </button>
                </div>

                <form method="POST" :action="poAction" class="mt-5 space-y-4">
                    @csrf
                    @method('PUT')

                    <div class="max-h-80 space-y-2.5 overflow-y-auto pr-1">
                        <template x-for="variant in poVariants" :key="variant.id">
                            <div class="rounded-xl border border-ink-200/70 bg-ink-50/50 p-3">
                                <div class="flex items-center justify-between gap-3">
                                    <div class="min-w-0">
                                        <p class="truncate text-xs font-semibold text-ink-900" x-text="variant.label"></p>
                                        <p class="mt-0.5 text-[11px] text-ink-500">
                                            Stok asli: <span class="font-semibold text-ink-700" x-text="variant.available"></span>
                                        </p>
                                    </div>
                                    <div class="w-32 shrink-0">
                                        <label class="sr-only" :for="'po-variant-' + variant.id">Stok PO</label>
                                        <input
                                            :id="'po-variant-' + variant.id"
                                            type="number"
                                            min="0"
                                            step="1"
                                            placeholder="0"
                                            x-model.number="variant.stock_po"
                                            :name="'variants[' + variant.id + '][stock_po]'"
                                            class="input text-right"
                                        >
                                    </div>
                                </div>
                            </div>
                        </template>
                    </div>

                    <p class="text-[11px] leading-relaxed text-ink-500">
                        Stok PO sifatnya opsional dan boleh diisi berapa pun. Menyimpan di sini hanya mengubah stok PO; stok asli tidak diubah. Aktifkan P.O. dan atur estimasi harinya dari halaman Edit Produk.
                    </p>

                    <div class="flex flex-col-reverse gap-2 pt-1 sm:flex-row sm:justify-end">
                        <button type="button" class="btn btn-secondary" @click="poModal = false">Batal</button>
                        <button type="submit" class="btn btn-primary">
                            <i data-lucide="save" class="h-4 w-4" aria-hidden="true"></i>
                            <span class="btn-label">Simpan Stok PO</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection
