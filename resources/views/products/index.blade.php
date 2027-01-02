@extends('layouts.app')

@section('title', 'Produk')

@php
    $fmt = fn ($value, $currency = null) => \App\Support\Money::format($value, $currency);
    $fmtCount = fn ($value) => number_format((int) $value, 0, ',', '.');
    $pageIds = $products->pluck('id')->map(fn ($id) => (int) $id)->values()->all();

    $syncLabels = [
        '' => 'Semua status sinkron',
        \App\Models\Product::SYNC_SYNCED => 'Tersinkron',
        'unsynced' => 'Belum tersinkron',
        \App\Models\Product::SYNC_PENDING => 'Menunggu',
        \App\Models\Product::SYNC_FAILED => 'Gagal',
        \App\Models\Product::SYNC_NOT_CONNECTED => 'Belum terhubung',
    ];
    $connectionLabels = ['connected' => 'Terhubung ke marketplace', 'unconnected' => 'Belum terhubung'];
    $statusLabels = ['active' => 'Aktif', 'inactive' => 'Nonaktif'];

    $syncDots = [
        'success' => 'bg-emerald-500',
        'warning' => 'bg-amber-500',
        'danger' => 'bg-red-500',
        'neutral' => 'bg-ink-300',
    ];

    $queryBase = array_filter([
        'q' => $filters['q'] ?: null,
        'shop' => $selectedShop?->id,
        'status' => $filters['status'] ?: null,
        'sort' => $filters['sort'] !== 'name_asc' ? $filters['sort'] : null,
        'category' => $filters['category'] ?: null,
        'product_category' => $filters['product_category'] ?: null,
        'sync' => $filters['sync'] ?: null,
        'connection' => $filters['connection'] ?: null,
        'price_min' => $filters['price_min'] ?: null,
        'price_max' => $filters['price_max'] ?: null,
    ]);

    $chips = [];

    if ($selectedShop) {
        $chips[] = ['label' => 'Toko', 'value' => $selectedShop->name, 'remove' => route('products.index', array_merge(array_diff_key($queryBase, ['shop' => true]), ['shop' => 'all']))];
    }
    if ($filters['q'] !== '') {
        $chips[] = ['label' => 'Cari', 'value' => $filters['q'], 'remove' => route('products.index', array_diff_key($queryBase, ['q' => true]))];
    }
    if ($filters['status'] !== '') {
        $chips[] = ['label' => 'Status', 'value' => $statusLabels[$filters['status']] ?? $filters['status'], 'remove' => route('products.index', array_diff_key($queryBase, ['status' => true]))];
    }
    if ($filters['category'] !== '') {
        $chips[] = ['label' => 'Groupping', 'value' => $filters['category'], 'remove' => route('products.index', array_diff_key($queryBase, ['category' => true]))];
    }
    if ($filters['product_category'] !== '') {
        $selectedCategory = $productCategories->firstWhere('id', (int) $filters['product_category']);
        $chips[] = ['label' => 'Kategori Barang', 'value' => $selectedCategory?->name ?? $filters['product_category'], 'remove' => route('products.index', array_diff_key($queryBase, ['product_category' => true]))];
    }
    if ($filters['sync'] !== '') {
        $chips[] = ['label' => 'Sinkronisasi', 'value' => $syncLabels[$filters['sync']] ?? $filters['sync'], 'remove' => route('products.index', array_diff_key($queryBase, ['sync' => true]))];
    }
    if ($filters['connection'] !== '') {
        $chips[] = ['label' => 'Koneksi', 'value' => $connectionLabels[$filters['connection']] ?? $filters['connection'], 'remove' => route('products.index', array_diff_key($queryBase, ['connection' => true]))];
    }
    if ($filters['price_min'] !== '' || $filters['price_max'] !== '') {
        $range = ($filters['price_min'] !== '' ? $fmt($filters['price_min']) : 'Min') . ' – ' . ($filters['price_max'] !== '' ? $fmt($filters['price_max']) : 'Maks');
        $chips[] = ['label' => 'Harga', 'value' => $range, 'remove' => route('products.index', array_diff_key($queryBase, ['price_min' => true, 'price_max' => true]))];
    }

    $activeAdvanced = collect([$filters['category'], $filters['product_category'], $filters['sync'], $filters['connection'], $filters['price_min'], $filters['price_max']])->filter(fn ($value) => $value !== '')->count();
    $resetUrl = route('products.index', $selectedShop ? ['shop' => 'all'] : []);
    $categoryTones = ['info', 'violet', 'orange', 'forest', 'accent'];
    $productCategoryOptions = ['' => '— Kosongkan —'] + $productCategories->mapWithKeys(fn ($category) => [(string) $category->id => $category->name])->all();
    $unitOptions = ['' => '— Kosongkan —'] + $units->mapWithKeys(fn ($unit) => [(string) $unit->id => ($unit->abbreviation ? $unit->abbreviation.' — ' : '').$unit->name])->all();

    $productRows = $products->getCollection()->mapWithKeys(function (\App\Models\Product $product) use ($categoryTones) {
        $firstVariation = $product->variations->first();
        $variations = $product->variations
            ->filter(fn (\App\Models\ProductVariation $variation) => (string) $variation->external_model_id !== '0')
            ->values();
        $master = $product->masterProduct;
        $code = $product->shop?->marketplace?->code;
        $category = trim((string) $product->category_id);
        $productCategory = $product->productCategory?->name;
        $unitLabel = $product->unit?->abbreviation ?: $product->unit?->name;
        $extraChannelCodes = $product->extraChannels()
            ->where('status', \App\Models\ProductChannel::STATUS_ACTIVE)
            ->pluck('channel_code')
            ->filter()
            ->unique();

        return [$product->id => [
            'category' => $category,
            'categoryTone' => $category !== '' ? $categoryTones[abs(crc32($category)) % count($categoryTones)] : null,
            'productCategory' => $productCategory,
            'unit' => $unitLabel,
            'skuLabel' => $product->sku ?: ($firstVariation?->sku ?: null),
            'master' => $master,
            'listingCount' => $product->connectedListingCount(),
            'codes' => collect([$code])->filter()->merge($extraChannelCodes)->unique()->values(),
            'variations' => $variations,
            'hasVariations' => $variations->isNotEmpty(),
            'variationCount' => $variations->count(),
            'familyCount' => (int) ($master?->products_count ?? 1),
            'syncHint' => $product->sync_error ?: ($product->pending_fields ? 'Menunggu kirim: '.implode(', ', $product->pending_fields) : ''),
            'syncDot' => $syncDots[$product->syncStateTone()] ?? 'bg-ink-300',
            'syncState' => $product->syncState(),
            'syncLabel' => $product->syncStateLabel(),
        ]];
    });
@endphp

@section('content')
    <div
        class="space-y-4"
        x-data="{
            selected: [],
            syncModal: false,
            menuOpen: null,
            menuPos: { top: 0, left: 0 },
            expanded: {},
            pageIds: @js(array_map('strval', $pageIds)),
            products: @js($productMeta),
            capabilities: @js($capabilityMap),
            productCategoryOptions: @js($productCategoryOptions),
            unitOptions: @js($unitOptions),
            toggleVariations(id) {
                this.expanded[id] = !this.expanded[id];
            },
            get allSelected() {
                return this.pageIds.length > 0 && this.pageIds.every((id) => this.selected.includes(id));
            },
            toggleAll() {
                if (this.allSelected) {
                    this.selected = this.selected.filter((id) => !this.pageIds.includes(String(id)));
                    return;
                }
                this.selected = Array.from(new Set([...this.selected.map(String), ...this.pageIds]));
            },
            clearSelection() {
                this.selected = [];
            },
            toggleMenu(id, event) {
                if (this.menuOpen === id) {
                    this.menuOpen = null;
                    return;
                }
                const rect = event.currentTarget.getBoundingClientRect();
                const width = 208;
                this.menuPos = {
                    top: Math.max(8, Math.min(rect.bottom + 6, window.innerHeight - 260)),
                    left: Math.max(8, Math.min(rect.right - width, window.innerWidth - width - 8)),
                };
                this.menuOpen = id;
            },
            get selectedProducts() {
                return this.selected.map((id) => this.products[String(id)]).filter(Boolean);
            },
            get targetProducts() {
                return this.selectedProducts.filter((product) => product.connected && product.supported);
            },
            get skippedCount() {
                return this.selectedProducts.length - this.targetProducts.length;
            },
            get targetSummary() {
                const counts = {};
                this.targetProducts.forEach((product) => {
                    const key = product.marketplace + ' · ' + product.shop;
                    counts[key] = (counts[key] || 0) + 1;
                });
                return Object.entries(counts).map(([label, count]) => ({ label, count }));
            },
            fieldSupported(field) {
                return this.targetProducts.some((product) => !!(this.capabilities[product.code]?.fields?.[field]));
            },
            openSync() {
                if (this.selected.length === 0) return;
                this.syncModal = true;
            },
            submitBulk(action, extra = {}) {
                if (action !== 'export' && this.selected.length === 0) return;
                const form = document.getElementById('bulk-form');
                if (!form) return;
                form.querySelector('[name=action]').value = action;
                const categoryInput = form.querySelector('[name=category_id]');
                if (categoryInput) categoryInput.value = extra.category_id ?? '';
                const productCategoryInput = form.querySelector('[name=product_category_id]');
                if (productCategoryInput) productCategoryInput.value = extra.product_category_id ?? '';
                const unitInput = form.querySelector('[name=unit_id]');
                if (unitInput) unitInput.value = extra.unit_id ?? '';
                form.requestSubmit();
            },
            confirmDeactivate() {
                if (this.selected.length === 0) return;
                const proceed = () => this.submitBulk('deactivate');
                if (window.Swal) {
                    window.Swal.fire({
                        icon: 'warning',
                        title: 'Nonaktifkan produk terpilih?',
                        text: this.selected.length + ' produk akan dinonaktifkan. Status listing di Shopee ikut diperbarui.',
                        showCancelButton: true,
                        confirmButtonText: 'Ya, nonaktifkan',
                        cancelButtonText: 'Batal',
                        confirmButtonColor: '#dc2626',
                        cancelButtonColor: '#64748b',
                        reverseButtons: true,
                    }).then((result) => { if (result.isConfirmed) proceed(); });
                } else if (window.confirm('Nonaktifkan ' + this.selected.length + ' produk terpilih?')) {
                    proceed();
                }
            },
            confirmDelete() {
                if (this.selected.length === 0) return;
                const proceed = () => this.submitBulk('delete');
                if (window.Swal) {
                    window.Swal.fire({
                        icon: 'warning',
                        title: 'Hapus produk terpilih?',
                        text: this.selected.length + ' produk akan dihapus permanen. Listing di Shopee juga ikut dihapus.',
                        showCancelButton: true,
                        confirmButtonText: 'Ya, hapus',
                        cancelButtonText: 'Batal',
                        confirmButtonColor: '#dc2626',
                        cancelButtonColor: '#64748b',
                        reverseButtons: true,
                    }).then((result) => { if (result.isConfirmed) proceed(); });
                } else if (window.confirm('Hapus ' + this.selected.length + ' produk terpilih? Produk yang dihapus tidak dapat dikembalikan.')) {
                    proceed();
                }
            },
            openCategory() {
                if (this.selected.length === 0) return;
                const submit = (value) => this.submitBulk('category', { category_id: value });
                if (window.Swal) {
                    window.Swal.fire({
                        title: 'Atur groupping',
                        input: 'text',
                        inputLabel: 'ID / nama groupping',
                        inputPlaceholder: 'Contoh: 100012',
                        showCancelButton: true,
                        confirmButtonText: 'Terapkan',
                        cancelButtonText: 'Batal',
                        confirmButtonColor: '#1a5cf0',
                        cancelButtonColor: '#64748b',
                        reverseButtons: true,
                    }).then((result) => { if (result.isConfirmed) submit((result.value ?? '').trim()); });
                }
            },
            openProductCategory() {
                if (this.selected.length === 0) return;
                const submit = (value) => this.submitBulk('product_category', { product_category_id: value });
                if (window.Swal) {
                    window.Swal.fire({
                        title: 'Atur kategori barang',
                        input: 'select',
                        inputOptions: this.productCategoryOptions,
                        showCancelButton: true,
                        confirmButtonText: 'Terapkan',
                        cancelButtonText: 'Batal',
                        confirmButtonColor: '#1a5cf0',
                        cancelButtonColor: '#64748b',
                        reverseButtons: true,
                    }).then((result) => { if (result.isConfirmed) submit(result.value ?? ''); });
                } else {
                    const value = window.prompt('ID kategori barang (kosongkan untuk menghapus):', '');
                    if (value !== null) submit(value.trim());
                }
            },
            openUnit() {
                if (this.selected.length === 0) return;
                const submit = (value) => this.submitBulk('unit', { unit_id: value });
                if (window.Swal) {
                    window.Swal.fire({
                        title: 'Atur satuan barang',
                        input: 'select',
                        inputOptions: this.unitOptions,
                        showCancelButton: true,
                        confirmButtonText: 'Terapkan',
                        cancelButtonText: 'Batal',
                        confirmButtonColor: '#1a5cf0',
                        cancelButtonColor: '#64748b',
                        reverseButtons: true,
                    }).then((result) => { if (result.isConfirmed) submit(result.value ?? ''); });
                } else {
                    const value = window.prompt('ID satuan barang (kosongkan untuk menghapus):', '');
                    if (value !== null) submit(value.trim());
                }
            },
        }"
    >
        @if ($shopIds === [])
            <x-ui.alert tone="warning">
                Belum ada toko nyata yang terhubung. <a href="{{ route('connections.index') }}" class="font-semibold underline">Hubungkan akun Shopee atau TikTok Shop</a> untuk mulai menambahkan produk.
            </x-ui.alert>
        @endif

        {{-- Ringkasan --}}
        <section class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4" aria-label="Ringkasan produk">
            <div class="card flex items-center gap-3 p-3.5">
                <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-forest-50 text-forest-700 ring-1 ring-inset ring-forest-600/10">
                    <i data-lucide="package" class="h-4.5 w-4.5" aria-hidden="true"></i>
                </span>
                <div class="min-w-0">
                    <p class="text-[10px] font-semibold uppercase tracking-[0.14em] text-ink-400">Total Produk</p>
                    <p class="mt-0.5 text-xl font-extrabold tracking-tight text-ink-900">{{ $fmtCount($counts['total']) }}</p>
                </div>
            </div>
            <div class="card flex items-center gap-3 p-3.5">
                <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-emerald-50 text-emerald-700 ring-1 ring-inset ring-emerald-600/10">
                    <i data-lucide="circle-check" class="h-4.5 w-4.5" aria-hidden="true"></i>
                </span>
                <div class="min-w-0">
                    <p class="text-[10px] font-semibold uppercase tracking-[0.14em] text-ink-400">Produk Aktif</p>
                    <p class="mt-0.5 text-xl font-extrabold tracking-tight text-emerald-700">{{ $fmtCount($counts['active']) }}</p>
                </div>
            </div>
            <div class="card flex items-center gap-3 p-3.5">
                <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-amber-50 text-amber-700 ring-1 ring-inset ring-amber-600/10">
                    <i data-lucide="triangle-alert" class="h-4.5 w-4.5" aria-hidden="true"></i>
                </span>
                <div class="min-w-0">
                    <p class="text-[10px] font-semibold uppercase tracking-[0.14em] text-ink-400">Perlu Perhatian</p>
                    <p class="mt-0.5 text-xl font-extrabold tracking-tight {{ $counts['needs_attention'] > 0 ? 'text-amber-700' : 'text-ink-900' }}">{{ $fmtCount($counts['needs_attention']) }}</p>
                </div>
            </div>
            <div class="card flex items-center gap-3 p-3.5">
                <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-sky-50 text-sky-700 ring-1 ring-inset ring-sky-600/10">
                    <i data-lucide="store" class="h-4.5 w-4.5" aria-hidden="true"></i>
                </span>
                <div class="min-w-0">
                    <p class="text-[10px] font-semibold uppercase tracking-[0.14em] text-ink-400">Total Listing Marketplace</p>
                    <p class="mt-0.5 text-xl font-extrabold tracking-tight text-ink-900">{{ $fmtCount($counts['listings']) }}</p>
                </div>
            </div>
        </section>

        {{-- Ringkasan koneksi marketplace --}}
        <section class="card flex flex-col divide-y divide-ink-100 sm:flex-row sm:divide-x sm:divide-y-0" aria-label="Koneksi marketplace">
            @foreach ($marketplaceSummary as $marketplace)
                <div class="flex min-w-0 flex-1 items-center gap-2.5 px-4 py-2.5">
                    <x-marketplace-logo :code="$marketplace['code']" :label="$marketplace['label']" class="h-5 w-5" />
                    <div class="min-w-0 flex-1">
                        <p class="truncate text-[11px] font-semibold text-ink-900">{{ $marketplace['label'] }}</p>
                        <p class="truncate text-[10px] font-medium {{ $marketplace['connected'] ? 'text-emerald-700' : 'text-ink-500' }}">
                            @if ($marketplace['connected'])
                                {{ $fmtCount($marketplace['listings']) }} listing marketplace
                            @elseif (! $marketplace['integrated'])
                                Belum terintegrasi
                            @else
                                Belum terhubung
                            @endif
                        </p>
                    </div>
                    <span class="h-1.5 w-1.5 shrink-0 rounded-full {{ $marketplace['connected'] ? 'bg-emerald-500' : 'bg-ink-300' }}" title="{{ $marketplace['connected'] ? 'Terhubung' : 'Belum terhubung' }}"></span>
                </div>
            @endforeach
        </section>

        {{-- Form bulk (di luar tabel agar tidak ada form bersarang) --}}
        <form id="bulk-form" method="POST" action="{{ route('products.bulk') }}" class="hidden">
            @csrf
            <input type="hidden" name="action" value="">
            <input type="hidden" name="category_id" value="">
            <input type="hidden" name="product_category_id" value="">
            <input type="hidden" name="unit_id" value="">
        </form>

        {{-- Workspace produk --}}
        <section class="card overflow-hidden">
            <div class="border-b border-ink-100 px-4 py-3.5 sm:px-5">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h2 class="section-title">Daftar Produk</h2>
                        <p class="section-subtitle">
                            @if ($selectedShop) Toko <span class="font-semibold text-ink-700">{{ $selectedShop->name }}</span> &middot; @else Semua Toko &middot; @endif
                            {{ $fmtCount($products->total()) }} produk
                        </p>
                    </div>
                    <div class="flex flex-wrap items-center gap-1.5">
                        <a href="{{ route('products.import', $selectedShop ? ['shop' => $selectedShop->id] : []) }}" class="btn btn-secondary btn-sm">
                            <i data-lucide="download" class="h-3.5 w-3.5" aria-hidden="true"></i>
                            Import Produk
                        </a>
                        <div class="relative" x-data="{ syncMenu: false }" @click.outside="syncMenu = false" @keydown.escape.window="syncMenu = false">
                            <button type="button" class="btn btn-secondary btn-sm" @click="syncMenu = !syncMenu" :aria-expanded="syncMenu" aria-haspopup="menu">
                                <i data-lucide="refresh-cw" class="h-3.5 w-3.5" aria-hidden="true"></i>
                                Sinkronisasi
                                <i data-lucide="chevron-down" class="h-3 w-3 text-ink-400" aria-hidden="true"></i>
                            </button>
                            <div x-show="syncMenu" x-cloak x-transition.opacity.duration.150ms class="absolute right-0 z-40 mt-2 w-52 rounded-xl border border-ink-200/70 bg-white p-1.5 shadow-pop" role="menu">
                                <a href="{{ route('products.sync.index') }}" class="flex items-center gap-2.5 rounded-lg px-2.5 py-2 text-xs font-semibold text-ink-700 transition hover:bg-ink-50" role="menuitem">
                                    <i data-lucide="history" class="h-4 w-4 text-ink-400" aria-hidden="true"></i>
                                    Riwayat Sinkronisasi
                                </a>
                                <form method="POST" action="{{ route('sync.run') }}" class="border-t border-ink-100 pt-1">
                                    @csrf
                                    <input type="hidden" name="shop_id" value="{{ $selectedShop?->id ?? 'all' }}">
                                    <button type="submit" class="flex w-full items-center gap-2.5 rounded-lg px-2.5 py-2 text-left text-xs font-semibold text-ink-700 transition hover:bg-ink-50" role="menuitem">
                                        <i data-lucide="arrow-down-to-line" class="h-4 w-4 text-ink-400" aria-hidden="true"></i>
                                        Refresh Data Toko
                                    </button>
                                </form>
                            </div>
                        </div>
                        <a href="{{ route('products.create') }}" class="btn btn-primary btn-sm">
                            <i data-lucide="plus" class="h-3.5 w-3.5" aria-hidden="true"></i>
                            Tambah Produk
                        </a>
                    </div>
                </div>
                {{-- Pencarian & filter --}}
                <form method="GET" action="{{ route('products.index') }}" class="mt-3 space-y-2.5">
                    <div class="flex flex-wrap items-center gap-2">
                        <div class="min-w-[200px] flex-1">
                            <label for="product-search" class="sr-only">Cari produk, SKU, atau kode</label>
                            <div class="relative">
                                <i data-lucide="search" class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-ink-400" aria-hidden="true"></i>
                                <input id="product-search" type="search" name="q" value="{{ $filters['q'] }}" placeholder="Cari produk, SKU, atau kode" class="input pl-9" oninput="clearTimeout(this._t); this._t=setTimeout(() => this.form.requestSubmit(), 450)">
                            </div>
                        </div>
                        <div class="w-full sm:w-[150px]">
                            <label for="product-shop" class="sr-only">Toko</label>
                            <select id="product-shop" name="shop" onchange="this.form.submit()" class="input">
                                <option value="all" @selected(! $selectedShop)>Semua Toko</option>
                                @foreach ($contextShops as $ctxShop)
                                    <option value="{{ $ctxShop->id }}" @selected($selectedShop?->id === $ctxShop->id)>{{ $ctxShop->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="w-[calc(50%-0.25rem)] sm:w-[120px]">
                            <label for="product-status" class="sr-only">Status produk</label>
                            <select id="product-status" name="status" onchange="this.form.submit()" class="input">
                                <option value="">Semua status</option>
                                <option value="active" @selected($filters['status'] === 'active')>Aktif</option>
                                <option value="inactive" @selected($filters['status'] === 'inactive')>Nonaktif</option>
                            </select>
                        </div>
                        <div class="w-[calc(50%-0.25rem)] sm:w-[150px]">
                            <label for="product-sort" class="sr-only">Urutkan</label>
                            <select id="product-sort" name="sort" onchange="this.form.submit()" class="input">
                                <option value="name_asc" @selected($filters['sort'] === 'name_asc')>Nama A-Z</option>
                                <option value="updated_desc" @selected($filters['sort'] === 'updated_desc')>Terakhir diubah</option>
                                <option value="newest" @selected($filters['sort'] === 'newest')>Terbaru dibuat</option>
                                <option value="price_desc" @selected($filters['sort'] === 'price_desc')>Harga tertinggi</option>
                                <option value="price_asc" @selected($filters['sort'] === 'price_asc')>Harga terendah</option>
                                <option value="stock_asc" @selected($filters['sort'] === 'stock_asc')>Stok terendah</option>
                            </select>
                        </div>
                    </div>

                    <details class="group rounded-xl border border-ink-100 bg-ink-50/50" @if ($activeAdvanced > 0) open @endif>
                        <summary class="flex cursor-pointer list-none items-center justify-between gap-2 px-3 py-2 text-[11px] font-semibold text-ink-600 select-none [&::-webkit-details-marker]:hidden">
                            <span class="inline-flex items-center gap-1.5">
                                <i data-lucide="sliders-horizontal" class="h-3.5 w-3.5 text-ink-400" aria-hidden="true"></i>
                                Filter lanjutan
                                @if ($activeAdvanced > 0)
                                    <span class="rounded-full bg-forest-100 px-1.5 py-0.5 text-[10px] font-bold text-forest-800">{{ $activeAdvanced }} aktif</span>
                                @endif
                            </span>
                            <i data-lucide="chevron-down" class="h-3.5 w-3.5 text-ink-400 transition-transform group-open:rotate-180" aria-hidden="true"></i>
                        </summary>
                        <div class="grid gap-2 border-t border-ink-100 px-3 py-3 sm:grid-cols-2 lg:grid-cols-3">
                            <div>
                                <label for="filter-product-category" class="label">Kategori Barang</label>
                                <select id="filter-product-category" name="product_category" onchange="this.form.submit()" class="input">
                                    <option value="">Semua kategori barang</option>
                                    @foreach ($productCategories as $productCategory)
                                        <option value="{{ $productCategory->id }}" @selected((string) $filters['product_category'] === (string) $productCategory->id)>{{ $productCategory->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label for="filter-category" class="label">Groupping</label>
                                <select id="filter-category" name="category" onchange="this.form.submit()" class="input">
                                    <option value="">Semua groupping</option>
                                    @foreach ($categories as $category)
                                        <option value="{{ $category }}" @selected($filters['category'] === $category)>{{ $category }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label for="filter-sync" class="label">Status sinkronisasi</label>
                                <select id="filter-sync" name="sync" onchange="this.form.submit()" class="input">
                                    @foreach ($syncLabels as $value => $label)
                                        <option value="{{ $value }}" @selected($filters['sync'] === $value)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label for="filter-connection" class="label">Koneksi listing</label>
                                <select id="filter-connection" name="connection" onchange="this.form.submit()" class="input">
                                    <option value="">Semua koneksi</option>
                                    <option value="connected" @selected($filters['connection'] === 'connected')>Terhubung ke marketplace</option>
                                    <option value="unconnected" @selected($filters['connection'] === 'unconnected')>Belum terhubung</option>
                                </select>
                            </div>
                            <div>
                                <label for="filter-price-min" class="label">Harga minimum</label>
                                <input id="filter-price-min" type="number" min="0" step="1" name="price_min" value="{{ $filters['price_min'] }}" placeholder="0" class="input" onchange="this.form.submit()">
                            </div>
                            <div>
                                <label for="filter-price-max" class="label">Harga maksimum</label>
                                <input id="filter-price-max" type="number" min="0" step="1" name="price_max" value="{{ $filters['price_max'] }}" placeholder="Tanpa batas" class="input" onchange="this.form.submit()">
                            </div>
                        </div>
                    </details>
                </form>

                {{-- Chip filter aktif --}}
                @if ($chips !== [])
                    <div class="mt-2.5 flex flex-wrap items-center gap-1.5">
                        @foreach ($chips as $chip)
                            <a href="{{ $chip['remove'] }}" class="inline-flex items-center gap-1.5 rounded-full border border-ink-200/80 bg-white px-2.5 py-1 text-[11px] font-medium text-ink-700 transition hover:border-ink-300 hover:bg-ink-50" title="Hapus filter {{ $chip['label'] }}">
                                <span class="text-ink-500">{{ $chip['label'] }}:</span>
                                <span class="font-semibold text-ink-900">{{ \Illuminate\Support\Str::limit($chip['value'], 28) }}</span>
                                <i data-lucide="x" class="h-3 w-3 text-ink-400" aria-hidden="true"></i>
                            </a>
                        @endforeach
                        <a href="{{ $resetUrl }}" class="ml-1 text-[11px] font-semibold text-forest-700 hover:text-forest-900 hover:underline">Reset semua</a>
                    </div>
                @endif

                {{-- Aksi massal --}}
                <div class="mt-3 flex flex-wrap items-center gap-1.5 rounded-xl bg-ink-50/70 px-2.5 py-2" x-show="selected.length > 0" x-cloak>
                    <span class="inline-flex shrink-0 items-center gap-1.5 whitespace-nowrap rounded-full bg-white px-2 py-0.5 text-[11px] font-bold text-ink-700 ring-1 ring-inset ring-ink-200/70">
                        <span x-text="selected.length"></span> dipilih
                    </span>
                    <button type="button" class="btn btn-secondary btn-sm" @click="submitBulk('activate')">
                        <i data-lucide="circle-check" class="h-3.5 w-3.5 text-ink-400" aria-hidden="true"></i>
                        Aktifkan
                    </button>
                    <button type="button" class="btn btn-secondary btn-sm" @click="confirmDeactivate()">
                        <i data-lucide="circle-slash" class="h-3.5 w-3.5 text-ink-400" aria-hidden="true"></i>
                        Nonaktifkan
                    </button>
                    <button type="button" class="btn btn-secondary btn-sm" @click="openSync()">
                        <i data-lucide="refresh-cw" class="h-3.5 w-3.5 text-ink-400" aria-hidden="true"></i>
                        Sinkronkan Katalog
                    </button>
                    <button type="button" class="btn btn-secondary btn-sm" @click="openProductCategory()">
                        <i data-lucide="tags" class="h-3.5 w-3.5 text-ink-400" aria-hidden="true"></i>
                        Kategori Barang
                    </button>
                    <button type="button" class="btn btn-secondary btn-sm" @click="openUnit()">
                        <i data-lucide="ruler" class="h-3.5 w-3.5 text-ink-400" aria-hidden="true"></i>
                        Satuan
                    </button>
                    <button type="button" class="btn btn-secondary btn-sm" @click="openCategory()">
                        <i data-lucide="folder-tree" class="h-3.5 w-3.5 text-ink-400" aria-hidden="true"></i>
                        Ubah Groupping
                    </button>
                    <button type="button" class="btn btn-secondary btn-sm" @click="submitBulk('export')">
                        <i data-lucide="file-spreadsheet" class="h-3.5 w-3.5 text-ink-400" aria-hidden="true"></i>
                        Ekspor CSV
                    </button>
                    <button type="button" class="btn btn-outline-danger btn-sm" @click="confirmDelete()">
                        <i data-lucide="trash-2" class="h-3.5 w-3.5" aria-hidden="true"></i>
                        Hapus
                    </button>
                    <button type="button" class="btn btn-ghost btn-sm ml-auto" @click="clearSelection()" aria-label="Batalkan pilihan" title="Batalkan pilihan">
                        <i data-lucide="x" class="h-3.5 w-3.5" aria-hidden="true"></i>
                        Batalkan
                    </button>
                </div>
            </div>

            @if ($products->isEmpty())
                <x-ui.empty
                    icon="package"
                    :title="$filtered ? 'Tidak ada produk yang cocok' : 'Belum ada produk'"
                    :description="$filtered ? 'Coba ubah kata kunci atau filter yang dipakai.' : ($shopIds === [] ? 'Hubungkan toko Shopee atau TikTok Shop terlebih dahulu.' : 'Tambahkan produk, impor dari marketplace, atau sinkronkan toko.')"
                >
                    <x-slot:action>
                        @if ($filtered)
                            <a href="{{ $resetUrl }}" class="btn btn-secondary btn-sm">Atur ulang filter</a>
                        @else
                            <a href="{{ route('products.create') }}" class="btn btn-primary btn-sm">Tambah Produk</a>
                            <a href="{{ route('products.import') }}" class="btn btn-secondary btn-sm">Import Produk</a>
                        @endif
                    </x-slot:action>
                </x-ui.empty>
            @else
                {{-- Tabel desktop --}}
                <div class="hidden overflow-x-auto xl:block">
                    <table class="table w-full min-w-[800px]">
                        <thead>
                            <tr>
                                <th scope="col" class="w-10 px-3">
                                    <input type="checkbox" class="checkbox" :checked="allSelected" @change="toggleAll()" aria-label="Pilih semua produk di halaman ini">
                                </th>
                                <th scope="col" class="px-3">Produk</th>
                                <th scope="col" class="px-3">Variasi</th>
                                <th scope="col" class="w-[100px] px-3">Marketplace</th>
                                <th scope="col" class="px-3 text-right">Harga</th>
                                <th scope="col" class="px-3">Status</th>
                                <th scope="col" class="px-3 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="bg-white">
                            @foreach ($products as $product)
                                @php
                                    $row = $productRows[$product->id];
                                    $master = $row['master'];
                                    $skuLabel = $row['skuLabel'];
                                    $codes = $row['codes'];
                                    $listingCount = $row['listingCount'];
                                    $variations = $row['variations'];
                                    $hasVariations = $row['hasVariations'];
                                    $variationCount = $row['variationCount'];
                                    $familyCount = $row['familyCount'];
                                    $syncHint = $row['syncHint'];
                                    $syncDot = $row['syncDot'];
                                    $syncState = $row['syncState'];
                                    $syncLabel = $row['syncLabel'];
                                    $category = $row['category'];
                                    $categoryTone = $row['categoryTone'];
                                    $productCategory = $row['productCategory'];
                                    $unit = $row['unit'];
                                @endphp
                                <tr class="border-b border-ink-100 transition-colors hover:bg-ink-50/40">
                                    <td class="px-3 py-3 align-middle">
                                        <input type="checkbox" name="ids[]" value="{{ $product->id }}" form="bulk-form" x-model="selected" class="checkbox" aria-label="Pilih {{ $product->name }}">
                                    </td>
                                    <td class="px-3 py-3 align-middle">
                                        <div class="flex items-center gap-2.5">
                                            <span class="relative flex h-10 w-10 shrink-0 items-center justify-center overflow-hidden rounded-lg border border-ink-100 bg-ink-100 text-ink-400">
                                                <i data-lucide="package" class="h-4 w-4" aria-hidden="true"></i>
                                                @if ($product->image_url)
                                                    <img src="{{ $product->image_url }}" alt="{{ $product->name }}" loading="lazy" class="absolute inset-0 h-full w-full object-cover" referrerpolicy="no-referrer" onerror="this.style.display='none'">
                                                @endif
                                            </span>
                                            <div class="min-w-0">
                                                <a href="{{ route('products.show', $product->id) }}" class="line-clamp-2 max-w-[260px] text-[13px] font-semibold leading-snug text-ink-900 hover:text-forest-700">{{ $product->name }}</a>
                                                <div class="mt-0.5 flex flex-wrap items-center gap-x-1.5 gap-y-0.5 text-[11px] text-ink-500">
                                                    @if ($productCategory)
                                                        <x-ui.badge tone="info" icon="tags" :title="'Kategori Barang: '.$productCategory">
                                                            <span class="inline-block max-w-[150px] truncate align-bottom">{{ $productCategory }}</span>
                                                        </x-ui.badge>
                                                    @endif
                                                    @if ($unit)
                                                        <x-ui.badge tone="neutral" icon="ruler" :title="'Satuan: '.$unit">{{ $unit }}</x-ui.badge>
                                                    @endif
                                                    @if ($category !== '')
                                                        <x-ui.badge :tone="$categoryTone" icon="folder-tree" :title="'Groupping: '.$category">
                                                            <span class="inline-block max-w-[150px] truncate align-bottom">{{ $category }}</span>
                                                        </x-ui.badge>
                                                    @endif
                                                    @if ($master?->internal_code)
                                                        <code class="rounded bg-ink-100 px-1 py-0.5 font-mono text-[10px] font-semibold text-ink-700" @if ($familyCount > 1) title="+{{ $familyCount - 1 }} listing lain di master ini" @endif>{{ $master->internal_code }}</code>
                                                    @endif
                                                    @if ($skuLabel)
                                                        <span class="font-mono">{{ $skuLabel }}</span>
                                                    @endif
                                                    @if ($product->is_po)
                                                        <x-ui.badge tone="info">P.O. {{ $product->poEstimateDays() }} hari</x-ui.badge>
                                                    @endif
                                                </div>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="px-3 py-3 align-middle">
                                        @if ($hasVariations)
                                            <button type="button"
                                                class="inline-flex items-center gap-1.5 rounded-lg border border-ink-200/80 bg-white px-2 py-1 text-[11px] font-semibold text-ink-700 transition hover:border-ink-300 hover:bg-ink-50"
                                                @click="toggleVariations({{ $product->id }})"
                                                :aria-expanded="expanded[{{ $product->id }}] ? 'true' : 'false'"
                                                aria-controls="variations-{{ $product->id }}"
                                            >
                                                {{ number_format($variationCount, 0, ',', '.') }} Variasi
                                                <i data-lucide="chevron-down" class="h-3.5 w-3.5 text-ink-400 transition-transform duration-200" :class="expanded[{{ $product->id }}] && 'rotate-180'" aria-hidden="true"></i>
                                            </button>
                                        @else
                                            <span class="text-[11px] text-ink-400">&mdash;</span>
                                        @endif
                                    </td>
                                    <td class="px-3 py-3 align-middle">
                                        @if ($codes->isNotEmpty())
                                            <div class="flex flex-wrap items-center gap-1.5" title="{{ $product->shop?->name ?? '' }}">
                                                @foreach ($codes as $marketCode)
                                                    <x-marketplace-logo :code="$marketCode" class="h-5 w-5" />
                                                @endforeach
                                            </div>
                                        @endif
                                        <p class="mt-1 whitespace-nowrap text-[11px] font-medium {{ $listingCount > 0 ? 'text-ink-600' : 'text-ink-400' }}">
                                            {{ $listingCount > 0 ? $listingCount.' listing' : 'Belum terhubung' }}
                                        </p>
                                    </td>
                                    <td class="whitespace-nowrap px-3 py-3 text-right align-middle text-xs">
                                        @if ((float) $product->original_price > (float) $product->price)
                                            <span class="block text-[11px] text-ink-400 line-through">{{ $fmt($product->original_price, $product->currency) }}</span>
                                        @endif
                                        <span class="font-semibold text-ink-900">{{ $fmt($product->price, $product->currency) }}</span>
                                    </td>
                                    <td class="px-3 py-3 align-middle">
                                        <div class="flex flex-col items-start gap-1">
                                            <x-ui.badge :tone="$product->isActive() ? 'success' : 'neutral'" dot>{{ $product->statusLabel() }}</x-ui.badge>
                                            <span class="inline-flex items-center gap-1.5 whitespace-nowrap text-[11px] text-ink-500" title="{{ $syncHint }}">
                                                <span class="h-1.5 w-1.5 shrink-0 rounded-full {{ $syncDot }}"></span>
                                                {{ $syncLabel }}
                                            </span>
                                        </div>
                                        @if ($syncState === \App\Models\Product::SYNC_FAILED && $product->sync_error)
                                            <p class="mt-1 max-w-[140px] truncate text-[10px] text-red-600" title="{{ $product->sync_error }}">{{ $product->sync_error }}</p>
                                        @endif
                                    </td>
                                    <td class="px-3 py-3 text-right align-middle">
                                        <button type="button" class="btn btn-ghost btn-icon" @click.stop="toggleMenu({{ $product->id }}, $event)" :aria-expanded="menuOpen === {{ $product->id }}" aria-haspopup="menu" aria-label="Aksi untuk {{ $product->name }}">
                                            <i data-lucide="more-horizontal" class="h-4 w-4" aria-hidden="true"></i>
                                        </button>
                                    </td>
                                </tr>
                                @if ($hasVariations)
                                    <tr>
                                        <td colspan="7" class="p-0">
                                            <div class="grid transition-[grid-template-rows] duration-200 ease-out" :class="expanded[{{ $product->id }}] ? 'grid-rows-[1fr]' : 'grid-rows-[0fr]'">
                                                <div class="overflow-hidden">
                                                    <div id="variations-{{ $product->id }}" class="border-b border-ink-100 bg-ink-50/50 py-2 pl-[62px] pr-4" :aria-hidden="expanded[{{ $product->id }}] ? 'false' : 'true'">
                                                        <div class="border-l-2 border-ink-200/70 pl-3.5">
                                                            @include('products.partials.variation-list', ['product' => $product, 'variations' => $variations])
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </td>
                                    </tr>
                                @endif
                            @endforeach
                        </tbody>
                    </table>
                </div>

                {{-- Daftar kartu: tablet & mobile --}}
                <div class="divide-y divide-ink-100 xl:hidden">
                    <div class="flex items-center justify-between gap-2 bg-ink-50/60 px-4 py-2">
                        <label class="inline-flex items-center gap-2 text-[11px] font-semibold text-ink-600">
                            <input type="checkbox" class="checkbox" :checked="allSelected" @change="toggleAll()">
                            Pilih semua di halaman ini
                        </label>
                    </div>
                    @foreach ($products as $product)
                        @php
                            $row = $productRows[$product->id];
                            $master = $row['master'];
                            $skuLabel = $row['skuLabel'];
                            $codes = $row['codes'];
                            $listingCount = $row['listingCount'];
                            $variations = $row['variations'];
                            $hasVariations = $row['hasVariations'];
                            $variationCount = $row['variationCount'];
                            $familyCount = $row['familyCount'];
                            $syncHint = $row['syncHint'];
                            $syncDot = $row['syncDot'];
                            $syncState = $row['syncState'];
                            $syncLabel = $row['syncLabel'];
                            $category = $row['category'];
                            $categoryTone = $row['categoryTone'];
                            $productCategory = $row['productCategory'];
                            $unit = $row['unit'];
                        @endphp
                        <div>
                            <div class="flex gap-3 px-4 py-3">
                                <input type="checkbox" name="ids[]" value="{{ $product->id }}" form="bulk-form" x-model="selected" class="checkbox mt-1 shrink-0" aria-label="Pilih {{ $product->name }}">
                                <span class="relative flex h-11 w-11 shrink-0 items-center justify-center overflow-hidden rounded-lg border border-ink-100 bg-ink-100 text-ink-400">
                                    <i data-lucide="package" class="h-4 w-4" aria-hidden="true"></i>
                                    @if ($product->image_url)
                                        <img src="{{ $product->image_url }}" alt="{{ $product->name }}" loading="lazy" class="absolute inset-0 h-full w-full object-cover" referrerpolicy="no-referrer" onerror="this.style.display='none'">
                                    @endif
                                </span>
                                <div class="min-w-0 flex-1">
                                    <div class="flex items-start justify-between gap-2">
                                        <div class="min-w-0">
                                            <a href="{{ route('products.show', $product->id) }}" class="line-clamp-2 text-[13px] font-semibold leading-snug text-ink-900 hover:text-forest-700">{{ $product->name }}</a>
                                            <div class="mt-0.5 flex flex-wrap items-center gap-x-1.5 gap-y-0.5 text-[11px] text-ink-500">
                                                @if ($productCategory)
                                                    <x-ui.badge tone="info" icon="tags" :title="'Kategori Barang: '.$productCategory">
                                                        <span class="inline-block max-w-[150px] truncate align-bottom">{{ $productCategory }}</span>
                                                    </x-ui.badge>
                                                @endif
                                                @if ($unit)
                                                    <x-ui.badge tone="neutral" icon="ruler" :title="'Satuan: '.$unit">{{ $unit }}</x-ui.badge>
                                                @endif
                                                @if ($category !== '')
                                                    <x-ui.badge :tone="$categoryTone" icon="folder-tree" :title="'Groupping: '.$category">
                                                        <span class="inline-block max-w-[150px] truncate align-bottom">{{ $category }}</span>
                                                    </x-ui.badge>
                                                @endif
                                                @if ($master?->internal_code)
                                                    <code class="rounded bg-ink-100 px-1 py-0.5 font-mono text-[10px] font-semibold text-ink-700" @if ($familyCount > 1) title="+{{ $familyCount - 1 }} listing lain di master ini" @endif>{{ $master->internal_code }}</code>
                                                @endif
                                                @if ($skuLabel)
                                                    <span class="font-mono">{{ $skuLabel }}</span>
                                                @endif
                                                @if ($product->is_po)
                                                    <x-ui.badge tone="info">P.O. {{ $product->poEstimateDays() }} hari</x-ui.badge>
                                                @endif
                                            </div>
                                        </div>
                                        <button type="button" class="btn btn-ghost btn-icon -mr-1 -mt-1 shrink-0" @click.stop="toggleMenu({{ $product->id }}, $event)" :aria-expanded="menuOpen === {{ $product->id }}" aria-haspopup="menu" aria-label="Aksi untuk {{ $product->name }}">
                                            <i data-lucide="more-horizontal" class="h-4 w-4" aria-hidden="true"></i>
                                        </button>
                                    </div>
                                    <div class="mt-2 flex flex-wrap items-center gap-x-2 gap-y-1 text-[11px]">
                                        @if ((float) $product->original_price > (float) $product->price)
                                            <span class="text-[10px] text-ink-400 line-through">{{ $fmt($product->original_price, $product->currency) }}</span>
                                        @endif
                                        <span class="whitespace-nowrap font-semibold text-ink-900">{{ $fmt($product->price, $product->currency) }}</span>
                                        <x-ui.badge :tone="$product->isActive() ? 'success' : 'neutral'" dot>{{ $product->statusLabel() }}</x-ui.badge>
                                        <span class="inline-flex items-center gap-1.5 whitespace-nowrap text-[11px] text-ink-500" title="{{ $syncHint }}">
                                            <span class="h-1.5 w-1.5 shrink-0 rounded-full {{ $syncDot }}"></span>
                                            {{ $syncLabel }}
                                        </span>
                                    </div>
                                    <div class="mt-2 flex flex-wrap items-center justify-between gap-2">
                                        <div class="flex flex-wrap items-center gap-2">
                                            @if ($codes->isNotEmpty())
                                                <span class="inline-flex items-center gap-1.5" title="{{ $product->shop?->name ?? '' }}">
                                                    @foreach ($codes as $marketCode)
                                                        <x-marketplace-logo :code="$marketCode" class="h-5 w-5" />
                                                    @endforeach
                                                </span>
                                            @endif
                                            <span class="text-[11px] font-medium {{ $listingCount > 0 ? 'text-ink-600' : 'text-ink-400' }}">
                                                {{ $listingCount > 0 ? $listingCount.' listing' : 'Belum terhubung' }}
                                            </span>
                                        </div>
                                        @if ($hasVariations)
                                            <button
                                                type="button"
                                                class="inline-flex items-center gap-1 rounded-lg border border-ink-200/80 bg-white px-2 py-1 text-[11px] font-semibold text-ink-700 transition hover:border-ink-300 hover:bg-ink-50"
                                                @click="toggleVariations({{ $product->id }})"
                                                :aria-expanded="expanded[{{ $product->id }}] ? 'true' : 'false'"
                                                aria-controls="variations-mobile-{{ $product->id }}"
                                            >
                                                {{ number_format($variationCount, 0, ',', '.') }} Variasi
                                                <i data-lucide="chevron-down" class="h-3 w-3 text-ink-400 transition-transform duration-200" :class="expanded[{{ $product->id }}] && 'rotate-180'" aria-hidden="true"></i>
                                            </button>
                                        @endif
                                    </div>
                                    @if ($syncState === \App\Models\Product::SYNC_FAILED && $product->sync_error)
                                        <p class="mt-1 line-clamp-2 text-[10px] text-red-600" title="{{ $product->sync_error }}">{{ $product->sync_error }}</p>
                                    @endif
                                </div>
                            </div>
                            @if ($hasVariations)
                                <div class="grid transition-[grid-template-rows] duration-200 ease-out" :class="expanded[{{ $product->id }}] ? 'grid-rows-[1fr]' : 'grid-rows-[0fr]'">
                                    <div class="overflow-hidden">
                                        <div id="variations-mobile-{{ $product->id }}" class="mx-4 mb-3 rounded-xl bg-ink-50/60 px-3" :aria-hidden="expanded[{{ $product->id }}] ? 'false' : 'true'">
                                            @include('products.partials.variation-list', ['product' => $product, 'variations' => $variations])
                                        </div>
                                    </div>
                                </div>
                            @endif
                        </div>
                    @endforeach
                </div>

                @if ($products->hasPages())
                    <div class="border-t border-ink-200/70 px-4 py-3 sm:px-5">{{ $products->links() }}</div>
                @endif
            @endif
        </section>

        {{-- Modal sinkronisasi katalog massal --}}
        <div x-show="syncModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4" role="dialog" aria-modal="true" aria-label="Sinkronkan katalog">
            <div class="absolute inset-0 bg-ink-900/40 backdrop-blur-sm" @click="syncModal = false"></div>
            <div class="relative w-full max-w-lg rounded-2xl border border-ink-200/70 bg-white p-5 shadow-pop">
                <div class="flex items-start justify-between gap-3">
                    <h2 class="text-sm font-bold text-ink-900">Sinkronkan Katalog</h2>
                    <button type="button" class="btn btn-ghost btn-icon" @click="syncModal = false" aria-label="Tutup">
                        <i data-lucide="x" class="h-4 w-4" aria-hidden="true"></i>
                    </button>
                </div>

                <div class="mt-4 rounded-xl border border-ink-100 bg-ink-50/70 px-3.5 py-3 text-xs">
                    <p class="font-semibold text-ink-800"><span x-text="selected.length"></span> produk dipilih · <span x-text="targetProducts.length"></span> siap disinkronkan</p>
                    <ul class="mt-1.5 space-y-1 text-[11px] text-ink-600">
                        <template x-for="target in targetSummary" :key="target.label">
                            <li class="flex items-center justify-between gap-2">
                                <span x-text="target.label"></span>
                                <span class="font-semibold text-ink-800" x-text="target.count + ' produk'"></span>
                            </li>
                        </template>
                    </ul>
                    <p x-show="skippedCount > 0" x-cloak class="mt-2 rounded-lg bg-amber-50 px-2.5 py-1.5 text-[11px] text-amber-800 ring-1 ring-inset ring-amber-600/15">
                        <span x-text="skippedCount"></span> produk akan dilewati karena belum terhubung ke marketplace atau marketplace-nya belum mendukung update katalog.
                    </p>
                    <p x-show="targetProducts.length === 0" x-cloak class="mt-2 text-[11px] font-medium text-amber-800">Tidak ada produk terpilih yang dapat disinkronkan katalognya.</p>
                </div>

                <fieldset class="mt-4">
                    <legend class="label">Field yang dikirim</legend>
                    <div class="grid grid-cols-1 gap-2 sm:grid-cols-2">
                        @foreach ($exportFields as $field => $label)
                            <label class="flex items-center gap-2 rounded-lg border border-ink-100 px-2.5 py-2 text-[11px] font-medium text-ink-700" :class="!fieldSupported('{{ $field }}') ? 'opacity-40' : ''">
                                <input type="checkbox" name="fields[]" value="{{ $field }}" form="bulk-form" class="checkbox" checked :disabled="!fieldSupported('{{ $field }}')">
                                {{ $label }}
                            </label>
                        @endforeach
                    </div>
                </fieldset>

                <div class="mt-5 flex items-center justify-end gap-2">
                    <button type="button" class="btn btn-secondary btn-sm" @click="syncModal = false">Batal</button>
                    <button type="button" class="btn btn-primary btn-sm" :disabled="targetProducts.length === 0" @click="syncModal = false; submitBulk('sync')">
                        <i data-lucide="refresh-cw" class="h-3.5 w-3.5" aria-hidden="true"></i>
                        Sinkronkan <span x-text="targetProducts.length"></span> Produk
                    </button>
                </div>
            </div>
        </div>

        {{-- Menu aksi per produk (fixed agar tidak terpotong tabel) --}}
        <div @scroll.window.passive="menuOpen = null" @keydown.escape.window="menuOpen = null">
            @foreach ($products as $product)
                @php
                    $code = $product->shop?->marketplace?->code;
                    $capability = $capabilityMap[$code ?? ''] ?? null;
                    $rowCanSync = $product->isConnected() && ($capability['export'] ?? false);
                    $rowCanPull = $code === 'shopee' && $product->isConnected();
                    $rowCanPublish = $product->isLocal() && in_array($code, ['shopee', 'tiktok'], true);
                @endphp
                <div x-show="menuOpen === {{ $product->id }}" x-cloak class="pointer-events-none fixed inset-0 z-[60]">
                    <div
                        :style="`top:${menuPos.top}px; left:${menuPos.left}px;`"
                        @click.outside="menuOpen = null"
                        @keydown.escape.window="menuOpen = null"
                        class="pointer-events-auto absolute w-52 rounded-xl border border-ink-200/70 bg-white p-1.5 shadow-pop"
                        role="menu"
                    >
                        <div class="border-b border-ink-100 px-2.5 pb-2 pt-1.5">
                            <p class="truncate text-[11px] font-semibold text-ink-900">{{ $product->name }}</p>
                            <p class="mt-0.5 truncate font-mono text-[10px] text-ink-400">{{ $product->masterProduct?->internal_code ?: $product->external_item_id }}</p>
                        </div>
                        <div class="py-1">
                            <a href="{{ route('products.show', $product->id) }}" class="flex items-center gap-2 rounded-lg px-2.5 py-2 text-[11px] font-medium text-ink-700 transition hover:bg-ink-50" role="menuitem">
                                <i data-lucide="eye" class="h-3.5 w-3.5 text-ink-400" aria-hidden="true"></i>
                                Lihat Detail
                            </a>
                            <a href="{{ route('products.edit', $product->id) }}" class="flex items-center gap-2 rounded-lg px-2.5 py-2 text-[11px] font-medium text-ink-700 transition hover:bg-ink-50" role="menuitem">
                                <i data-lucide="pencil" class="h-3.5 w-3.5 text-ink-400" aria-hidden="true"></i>
                                Ubah Produk
                            </a>
                            @if ($rowCanSync)
                                <form method="POST" action="{{ route('products.sync', $product->id) }}">
                                    @csrf
                                    <button type="submit" class="flex w-full items-center gap-2 rounded-lg px-2.5 py-2 text-left text-[11px] font-medium text-ink-700 transition hover:bg-ink-50" role="menuitem">
                                        <i data-lucide="refresh-cw" class="h-3.5 w-3.5 text-ink-400" aria-hidden="true"></i>
                                        {{ $product->syncState() === \App\Models\Product::SYNC_FAILED ? 'Kirim Ulang Katalog' : 'Sinkronkan Katalog' }}
                                    </button>
                                </form>
                            @endif
                            @if ($rowCanPull)
                                <form method="POST" action="{{ route('products.pull', $product->id) }}">
                                    @csrf
                                    <button type="submit" class="flex w-full items-center gap-2 rounded-lg px-2.5 py-2 text-left text-[11px] font-medium text-ink-700 transition hover:bg-ink-50" role="menuitem">
                                        <i data-lucide="arrow-down-to-line" class="h-3.5 w-3.5 text-ink-400" aria-hidden="true"></i>
                                        Tarik Perubahan Marketplace
                                    </button>
                                </form>
                            @endif
                            @if ($rowCanPublish)
                                <form method="POST" action="{{ route('products.publish', $product->id) }}">
                                    @csrf
                                    <button type="submit" class="flex w-full items-center gap-2 rounded-lg px-2.5 py-2 text-left text-[11px] font-medium text-ink-700 transition hover:bg-ink-50" role="menuitem">
                                        <i data-lucide="send" class="h-3.5 w-3.5 text-ink-400" aria-hidden="true"></i>
                                        Kirim ke {{ $code === 'tiktok' ? 'TikTok Shop' : 'Shopee' }}
                                    </button>
                                </form>
                            @endif
                        </div>
                        <div class="border-t border-ink-100 pt-1">
                            <form method="POST" action="{{ route('products.destroy', $product->id) }}" data-confirm="Hapus produk &quot;{{ $product->name }}&quot;? Produk yang dihapus tidak dapat dikembalikan." data-confirm-title="Hapus produk" data-confirm-button="Ya, hapus">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="flex w-full items-center gap-2 rounded-lg px-2.5 py-2 text-left text-[11px] font-medium text-red-600 transition hover:bg-red-50" role="menuitem">
                                    <i data-lucide="trash-2" class="h-3.5 w-3.5" aria-hidden="true"></i>
                                    Hapus Produk
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
    </div>
@endsection
