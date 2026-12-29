@extends('layouts.app')

@section('title', 'Inventory')
@section('subtitle', 'Pantau stok asli dan stok PO setiap produk di semua toko Shopee')

@php
    use App\Services\Shopee\ShopeeInventoryService;

    $fmt = fn ($value, $currency = null) => \App\Support\Money::format($value, $currency);
    $fmtCount = fn ($value) => number_format((int) $value, 0, ',', '.');
    $indicatorTones = [
        ShopeeInventoryService::INDICATOR_IN => ['badge' => 'success', 'dot' => 'bg-emerald-500'],
        ShopeeInventoryService::INDICATOR_LOW => ['badge' => 'warning', 'dot' => 'bg-amber-500'],
        ShopeeInventoryService::INDICATOR_PRE_ORDER => ['badge' => 'info', 'dot' => 'bg-sky-500'],
        ShopeeInventoryService::INDICATOR_OUT => ['badge' => 'danger', 'dot' => 'bg-red-500'],
    ];
    $indicatorCards = [
        ['key' => ShopeeInventoryService::INDICATOR_IN, 'label' => 'Tersedia', 'value' => $summary['in_stock'], 'icon' => 'circle-check', 'tile' => 'bg-emerald-50 text-emerald-700 ring-emerald-600/10', 'hint' => 'Stok asli > '.$threshold],
        ['key' => ShopeeInventoryService::INDICATOR_LOW, 'label' => 'Stok Menipis', 'value' => $summary['low_stock'], 'icon' => 'triangle-alert', 'tile' => 'bg-amber-50 text-amber-700 ring-amber-600/10', 'hint' => 'Stok asli 1–'.$threshold],
        ['key' => ShopeeInventoryService::INDICATOR_PRE_ORDER, 'label' => 'Pre-Order', 'value' => $summary['pre_order'], 'icon' => 'clock', 'tile' => 'bg-sky-50 text-sky-700 ring-sky-600/10', 'hint' => 'Stok asli 0, stok PO tersedia'],
        ['key' => ShopeeInventoryService::INDICATOR_OUT, 'label' => 'Stok Habis', 'value' => $summary['out_of_stock'], 'icon' => 'circle-alert', 'tile' => 'bg-red-50 text-red-700 ring-red-600/10', 'hint' => 'Stok asli & PO 0'],
    ];
@endphp

@section('content')
    <div
        class="space-y-5"
        x-data="{
            stockModal: false,
            stockPoOnly: false,
            stockAction: '',
            stockProduct: '',
            stockVariant: '',
            stockAvailable: 0,
            stockPo: 0,
            openStock(payload) {
                this.stockAction = payload.action;
                this.stockProduct = payload.product;
                this.stockVariant = payload.variant;
                this.stockAvailable = payload.available;
                this.stockPo = payload.po;
                this.stockPoOnly = false;
                this.stockModal = true;
            },
            openPo(payload) {
                this.stockAction = payload.action;
                this.stockProduct = payload.product;
                this.stockVariant = payload.variant;
                this.stockAvailable = payload.available;
                this.stockPo = payload.po;
                this.stockPoOnly = true;
                this.stockModal = true;
            },
        }"
    >
        @if ($shopIds === [])
            <x-ui.alert tone="warning">
                @if ($selectedShop)
                    Toko <span class="font-semibold">{{ $selectedShop->name }}</span> {{ $selectedShop->is_mock ? 'adalah toko simulasi' : 'bukan toko Shopee' }}. Halaman ini hanya menampilkan stok dari toko Shopee nyata.
                    <a href="{{ route('inventory.index', ['shop' => 'all']) }}" class="font-semibold underline">Tampilkan semua toko Shopee</a>.
                @else
                    Belum ada toko Shopee nyata yang terhubung. <a href="{{ route('connections.index') }}" class="font-semibold underline">Hubungkan akun Shopee</a> untuk mulai mengelola stok.
                @endif
            </x-ui.alert>
        @endif

        {{-- Ringkasan stok --}}
        <section class="grid gap-4 sm:grid-cols-2 xl:grid-cols-5" aria-label="Ringkasan inventory">
            <div class="card flex items-center gap-4 p-4 sm:p-5">
                <span class="icon-tile bg-forest-50 text-forest-700 ring-1 ring-inset ring-forest-600/10"><i data-lucide="warehouse" class="h-5 w-5" aria-hidden="true"></i></span>
                <div class="min-w-0">
                    <p class="eyebrow">Total Stok Asli</p>
                    <p class="mt-0.5 text-2xl font-extrabold tracking-tight text-ink-900">{{ $fmtCount($summary['total_stock']) }}</p>
                    <p class="mt-1 text-[11px] text-ink-500">Stok PO {{ $fmtCount($summary['total_stock_po']) }} &middot; {{ $fmtCount($summary['total_variations']) }} varian</p>
                </div>
            </div>
            @foreach ($indicatorCards as $card)
                <a href="{{ route('inventory.index', array_filter(['indicator' => $card['key'], 'q' => $filters['q'] ?: null, 'shop' => $selectedShop?->id])) }}" class="card flex items-center gap-4 p-4 transition hover:-translate-y-0.5 hover:border-forest-300 hover:shadow-pop sm:p-5 {{ $filters['indicator'] === $card['key'] ? 'ring-2 ring-forest-500/40' : '' }}">
                    <span class="icon-tile ring-1 ring-inset {{ $card['tile'] }}"><i data-lucide="{{ $card['icon'] }}" class="h-5 w-5" aria-hidden="true"></i></span>
                    <div class="min-w-0">
                        <p class="eyebrow">{{ $card['label'] }}</p>
                        <p class="mt-0.5 text-2xl font-extrabold tracking-tight text-ink-900">{{ $fmtCount($card['value']) }}</p>
                        <p class="mt-1 text-[11px] text-ink-500">{{ $card['hint'] }}</p>
                    </div>
                </a>
            @endforeach
        </section>

        <x-ui.alert tone="info">
            <span class="font-semibold">Stok Asli</span> adalah barang siap kirim. <span class="font-semibold">Stok PO</span> adalah stok pre-order dan boleh diisi berapa pun. Jika Stok Asli habis tetapi Stok PO masih ada, status stok menjadi <span class="font-semibold">Pre-Order</span>.
            Untuk produk Shopee, tombol Refresh dari Shopee memperbarui stok asli, sedangkan stok PO tetap tersimpan.
            Batas stok menipis saat ini: <span class="font-semibold">{{ $threshold }}</span> unit.
            <a href="{{ route('settings.index') }}#inventory-settings" class="font-semibold underline">Ubah di Settings</a>.
        </x-ui.alert>

        {{-- Filter --}}
        <section class="card px-5 py-4 sm:px-6">
            <form method="GET" action="{{ route('inventory.index') }}" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-12 lg:items-end">
                <div class="lg:col-span-4">
                    <label for="inventory-search" class="label">Cari produk / SKU / kode</label>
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
                        <option value="stock_asc" @selected($filters['sort'] === 'stock_asc')>Stok asli terendah</option>
                        <option value="stock_desc" @selected($filters['sort'] === 'stock_desc')>Stok asli tertinggi</option>
                        <option value="name_asc" @selected($filters['sort'] === 'name_asc')>Nama produk A-Z</option>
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
                <div class="flex flex-wrap items-center gap-2">
                    <x-ui.badge tone="amber" icon="triangle-alert">Stok menipis &le; {{ $threshold }}</x-ui.badge>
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

            @if ($variations->isEmpty())
                <x-ui.empty
                    icon="warehouse"
                    :title="$filtered ? 'Tidak ada varian yang cocok' : 'Belum ada data stok'"
                    :description="$filtered ? 'Coba ubah kata kunci, status stok, atau toko.' : ($shopIds === [] ? 'Hubungkan toko Shopee nyata terlebih dahulu.' : 'Tambahkan produk atau jalankan Refresh dari Shopee untuk menarik data stok.')"
                >
                    <x-slot:action>
                        @if ($filtered)
                            <a href="{{ route('inventory.index') }}" class="btn btn-secondary">Reset filter</a>
                        @else
                            <a href="{{ route('products.create') }}" class="btn btn-primary">Tambah Produk</a>
                            <a href="{{ route('products.index') }}" class="btn btn-secondary">Lihat Products</a>
                        @endif
                    </x-slot:action>
                </x-ui.empty>
            @else
                <div class="overflow-x-auto">
                    <table class="table min-w-[1280px]">
                        <thead>
                            <tr>
                                <th scope="col">Produk</th>
                                <th scope="col">Variasi</th>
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
                            @foreach ($variations as $variation)
                                @php
                                    $product = $variation->product;
                                    $available = (int) $variation->stock_available;
                                    $poStock = (int) $variation->stock_po;
                                    $po = $product?->is_po ? $poStock : 0;
                                    $indicator = ShopeeInventoryService::indicator($available, $threshold, $po);
                                    $tone = $indicatorTones[$indicator] ?? $indicatorTones[ShopeeInventoryService::INDICATOR_IN];
                                    $options = is_array($variation->options) ? $variation->options : [];
                                    $variantLabel = $variation->name ?: ($variation->isDefault() ? 'Default' : 'Varian');
                                    $stockPayload = [
                                        'action' => route('inventory.stock.update', $variation->id),
                                        'product' => $product?->name ?? 'Produk',
                                        'variant' => $variantLabel,
                                        'available' => $available,
                                        'po' => $poStock,
                                    ];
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
                                                    <p class="mt-0.5 text-[11px] text-ink-500">Kode {{ $product->external_item_id }}</p>
                                                @else
                                                    <span class="text-xs text-ink-400">Produk tidak tersedia</span>
                                                @endif
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <p class="max-w-[170px] truncate text-xs font-medium text-ink-900">{{ $variantLabel }}</p>
                                        @if ($variation->isDefault())
                                            <p class="mt-0.5 text-[10px] text-ink-400">Tanpa variasi</p>
                                        @endif
                                        @if ($options !== [])
                                            <p class="mt-0.5 max-w-[190px] truncate text-[11px] text-ink-500">
                                                {{ collect($options)->map(fn ($opt) => is_array($opt) ? (($opt['name'] ?? '').': '.($opt['value'] ?? '')) : (string) $opt)->implode(' · ') }}
                                            </p>
                                        @endif
                                    </td>
                                    <td class="text-xs text-ink-700">{{ $variation->sku ?: ($product?->sku ?: '—') }}</td>
                                    <td>
                                        <p class="max-w-[150px] truncate text-xs font-semibold text-ink-900">{{ $variation->shop?->name ?? '—' }}</p>
                                    </td>
                                    <td class="text-right text-xs font-semibold text-ink-900">{{ $fmt($variation->price, $product?->currency) }}</td>
                                    <td class="text-right">
                                        <span class="text-sm font-bold {{ $available <= 0 ? ($po > 0 ? 'text-sky-700' : 'text-red-700') : ($indicator === ShopeeInventoryService::INDICATOR_LOW ? 'text-amber-700' : 'text-ink-900') }}">{{ $fmtCount($available) }}</span>
                                        @if ($product?->is_po)
                                            <p class="mt-0.5 text-[10px] font-semibold text-sky-600">P.O. {{ $product->poEstimateDays() }} hari</p>
                                        @endif
                                        @if ($variation->stock_reserved > 0)
                                            <p class="mt-0.5 text-[10px] text-ink-400">{{ $fmtCount($variation->stock_reserved) }} sedang dipesan</p>
                                        @endif
                                    </td>
                                    <td class="text-right">
                                        <span class="text-sm font-bold {{ $po > 0 ? 'text-sky-700' : 'text-ink-300' }}">{{ $fmtCount($po) }}</span>
                                    </td>
                                    <td>
                                        <x-ui.badge :tone="$tone['badge']" dot>{{ $indicatorLabels[$indicator] ?? $indicator }}</x-ui.badge>
                                    </td>
                                    <td class="text-right">
                                        <div class="flex items-center justify-end gap-1">
                                            <button
                                                type="button"
                                                class="btn btn-ghost btn-sm"
                                                title="Atur stok PO varian ini"
                                                @click="openPo({{ \Illuminate\Support\Js::from($stockPayload) }})"
                                            >
                                                <i data-lucide="clock" class="h-3.5 w-3.5" aria-hidden="true"></i>
                                                Set PO
                                            </button>
                                            <button
                                                type="button"
                                                class="btn btn-secondary btn-sm"
                                                title="Atur stok asli dan stok PO"
                                                @click="openStock({{ \Illuminate\Support\Js::from($stockPayload) }})"
                                            >
                                                <i data-lucide="pencil" class="h-3.5 w-3.5" aria-hidden="true"></i>
                                                Atur Stok
                                            </button>
                                        </div>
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

        {{-- Modal atur stok --}}
        <div
            x-show="stockModal"
            x-cloak
            x-transition.opacity.duration.150ms
            class="fixed inset-0 z-[95] flex items-center justify-center bg-forest-950/55 p-4 backdrop-blur-sm"
            role="dialog"
            aria-modal="true"
            aria-labelledby="stock-modal-title"
            @click.self="stockModal = false"
            @keydown.escape.window="stockModal = false"
        >
            <div class="w-full max-w-md rounded-2xl border border-ink-200/70 bg-white p-6 shadow-pop" @click.stop>
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <h2 id="stock-modal-title" class="text-base font-semibold text-ink-900" x-text="stockPoOnly ? 'Set Stok PO' : 'Atur Stok'">Atur Stok</h2>
                        <p class="mt-1 truncate text-xs text-ink-500" x-text="stockProduct + ' · ' + stockVariant"></p>
                    </div>
                    <button type="button" class="btn btn-ghost btn-icon -mr-1 -mt-1" @click="stockModal = false" aria-label="Tutup">
                        <i data-lucide="x" class="h-4 w-4" aria-hidden="true"></i>
                    </button>
                </div>

                <form method="POST" :action="stockAction" class="mt-5 space-y-4">
                    @csrf
                    @method('PUT')
                    <div x-show="!stockPoOnly">
                        <label for="modal-stock-available" class="label">Stok Asli</label>
                        <input id="modal-stock-available" name="stock_available" type="number" min="0" step="1" required x-model.number="stockAvailable" class="input">
                        <p class="mt-1 text-[11px] text-ink-500">Barang siap kirim.</p>
                    </div>
                    <div x-show="stockPoOnly" class="rounded-xl bg-ink-50 px-3.5 py-3 text-xs text-ink-600">
                        Stok asli saat ini: <span class="font-bold text-ink-900" x-text="stockAvailable"></span> (tidak diubah)
                    </div>
                    <div>
                        <label for="modal-stock-po" class="label">Stok PO</label>
                        <input id="modal-stock-po" name="stock_po" type="number" min="0" step="1" required x-model.number="stockPo" class="input">
                        <p class="mt-1 text-[11px] text-ink-500">Stok pre-order, boleh diisi berapa pun.</p>
                    </div>
                    <div class="flex flex-col-reverse gap-2 pt-1 sm:flex-row sm:justify-end">
                        <button type="button" class="btn btn-secondary" @click="stockModal = false">Batal</button>
                        <button type="submit" class="btn btn-primary">
                            <i data-lucide="save" class="h-4 w-4" aria-hidden="true"></i>
                            <span class="btn-label" x-text="stockPoOnly ? 'Simpan Stok PO' : 'Simpan Stok'">Simpan Stok</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection
