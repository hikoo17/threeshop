@extends('layouts.app')

@section('title', $filters['tab'] === 'masuk' ? 'Barang Masuk' : ($filters['tab'] === 'keluar' ? 'Barang Keluar' : 'Stok'))
@section('subtitle', $filters['tab'] === 'masuk' ? 'Catat dan lihat riwayat barang masuk' : ($filters['tab'] === 'keluar' ? 'Catat dan lihat riwayat barang keluar' : 'Kelola stok utama, barang masuk, dan barang keluar'))

@php
    $fmt = fn ($value) => 'Rp' . number_format((float) $value, 0, ',', '.');
    $num = fn ($value) => number_format((int) $value, 0, ',', '.');
    $defaultVariationId = (string) ($initialVariationId ?: ($variationOptions->first()['id'] ?? ''));
    $filtered = $filters['q'] !== '' || $filters['status'] !== '';
    $currentRoute = $filters['tab'] === 'masuk' ? 'stock.in' : ($filters['tab'] === 'keluar' ? 'stock.out' : 'stock.index');
@endphp

@section('content')
    <div
        class="space-y-5"
        x-data="{
            modalOpen: {{ $initialMovement !== '' ? 'true' : 'false' }},
            costModal: false,
            poModal: false,
            movementType: '{{ $initialMovement ?: 'in' }}',
            defaultVariationId: '{{ $defaultVariationId }}',
            variationId: '{{ $defaultVariationId }}',
            quantity: 1,
            variationPreviews: {!! \Illuminate\Support\Js::from($variationPreviews) !!},
            get preview() {
                return this.variationPreviews[String(this.variationId)] || null;
            },
            get previewTotal() {
                const item = this.preview;
                if (! item) {
                    return 0;
                }
                return (Number(this.quantity) || 0) * (this.movementType === 'in' ? item.hpp : item.price);
            },
            rupiah(value) {
                return 'Rp' + new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 }).format(Number(value) || 0);
            },
            costVariationId: '{{ (string) ($variationOptions->first()['id'] ?? '') }}',
            poVariationId: '{{ (string) ($variationOptions->first()['id'] ?? '') }}',
            openPo() {
                this.poModal = true;
            },
            openCost() {
                this.costModal = true;
            },
            openMovement(type) {
                this.movementType = type;
                if (!this.variationId) {
                    this.variationId = this.defaultVariationId;
                }
                this.modalOpen = true;
            },
        }"
    >
        @if ($shopIds === [])
            <x-ui.alert tone="warning">
                Belum ada toko nyata yang terhubung. <a href="{{ route('connections.index') }}" class="font-semibold underline">Hubungkan toko</a> terlebih dahulu untuk mulai mengelola stok.
            </x-ui.alert>
        @endif

        {{-- Ringkasan --}}
        <section class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3" aria-label="Ringkasan stok">
            <div class="card flex items-center gap-4 p-4 sm:p-5">
                <span class="icon-tile bg-forest-50 text-forest-700 ring-1 ring-inset ring-forest-600/10">
                    <i data-lucide="warehouse" class="h-5 w-5" aria-hidden="true"></i>
                </span>
                <div class="min-w-0">
                    <p class="eyebrow">Stok Utama</p>
                    <p class="mt-0.5 text-2xl font-extrabold tracking-tight text-ink-900">{{ $num($summary['total_stock']) }}</p>
                </div>
            </div>
            <div class="card flex items-center gap-4 p-4 sm:p-5">
                <span class="icon-tile bg-emerald-50 text-emerald-700 ring-1 ring-inset ring-emerald-600/10">
                    <i data-lucide="arrow-down-to-line" class="h-5 w-5" aria-hidden="true"></i>
                </span>
                <div class="min-w-0">
                    <p class="eyebrow">Barang Masuk</p>
                    <p class="mt-0.5 text-2xl font-extrabold tracking-tight text-emerald-700">{{ $num($summary['total_in']) }}</p>
                </div>
            </div>
            <div class="card flex items-center gap-4 p-4 sm:p-5">
                <span class="icon-tile bg-red-50 text-red-700 ring-1 ring-inset ring-red-600/10">
                    <i data-lucide="arrow-up-from-line" class="h-5 w-5" aria-hidden="true"></i>
                </span>
                <div class="min-w-0">
                    <p class="eyebrow">Barang Keluar</p>
                    <p class="mt-0.5 text-2xl font-extrabold tracking-tight text-red-700">{{ $num($summary['total_out']) }}</p>
                </div>
            </div>
            <div class="card flex items-center gap-4 p-4 sm:p-5">
                <span class="icon-tile bg-sky-50 text-sky-700 ring-1 ring-inset ring-sky-600/10">
                    <i data-lucide="wallet" class="h-5 w-5" aria-hidden="true"></i>
                </span>
                <div class="min-w-0">
                    <p class="eyebrow">Nilai Stok</p>
                    <p class="mt-0.5 text-2xl font-extrabold tracking-tight text-ink-900">{{ $fmt($summary['total_value']) }}</p>
                </div>
            </div>
            <div class="card flex items-center gap-4 p-4 sm:p-5">
                <span class="icon-tile bg-amber-50 text-amber-700 ring-1 ring-inset ring-amber-600/10">
                    <i data-lucide="trending-up" class="h-5 w-5" aria-hidden="true"></i>
                </span>
                <div class="min-w-0">
                    <p class="eyebrow">Total Penjualan</p>
                    <p class="mt-0.5 text-2xl font-extrabold tracking-tight text-ink-900">{{ $fmt($summary['total_sales']) }}</p>
                </div>
            </div>
            <div class="card flex items-center gap-4 p-4 sm:p-5">
                <span class="icon-tile bg-orange-50 text-orange-700 ring-1 ring-inset ring-orange-600/10">
                    <i data-lucide="shopping-cart" class="h-5 w-5" aria-hidden="true"></i>
                </span>
                <div class="min-w-0">
                    <p class="eyebrow">Total Pembelian</p>
                    <p class="mt-0.5 text-2xl font-extrabold tracking-tight text-ink-900">{{ $fmt($summary['total_purchase']) }}</p>
                </div>
            </div>
            <div class="card flex items-center gap-4 p-4 sm:p-5">
                <span class="icon-tile bg-violet-50 text-violet-700 ring-1 ring-inset ring-violet-600/10">
                    <i data-lucide="chart-no-axes-combined" class="h-5 w-5" aria-hidden="true"></i>
                </span>
                <div class="min-w-0">
                    <p class="eyebrow">Laba Total</p>
                    <p class="mt-0.5 text-2xl font-extrabold tracking-tight {{ $summary['total_profit'] >= 0 ? 'text-emerald-700' : 'text-red-700' }}">{{ $fmt($summary['total_profit']) }}</p>
                </div>
            </div>
        </section>

        {{-- Filter & Pencarian --}}
        <section class="card px-4 py-3">
            <form method="GET" action="{{ route($currentRoute) }}" class="grid gap-2 sm:grid-cols-2 lg:grid-cols-12 lg:items-center">
                <div class="lg:col-span-4">
                    <label for="stock-search" class="sr-only">Cari produk / SKU / kode</label>
                    <div class="relative">
                        <i data-lucide="search" class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-ink-400" aria-hidden="true"></i>
                        <input id="stock-search" type="search" name="q" value="{{ $filters['q'] }}" placeholder="Cari produk / SKU / kode" class="input pl-9">
                    </div>
                </div>
                <div class="lg:col-span-3">
                    <label for="stock-shop" class="sr-only">Toko</label>
                    <select id="stock-shop" name="shop" onchange="this.form.submit()" class="input">
                        <option value="all" @selected(! $selectedShop)>Semua Toko</option>
                        @foreach ($contextShops as $ctxShop)
                            <option value="{{ $ctxShop->id }}" @selected($selectedShop?->id === $ctxShop->id)>{{ $ctxShop->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="lg:col-span-2">
                    <label for="stock-status" class="sr-only">Status produk</label>
                    <select id="stock-status" name="status" onchange="this.form.submit()" class="input">
                        <option value="">Semua Status</option>
                        <option value="active" @selected($filters['status'] === 'active')>Aktif</option>
                        <option value="inactive" @selected($filters['status'] === 'inactive')>Nonaktif</option>
                    </select>
                </div>
                <div class="flex items-center justify-end gap-1.5 lg:col-span-3">
                    @if ($filtered || $selectedShop)
                        <a href="{{ route($currentRoute) }}" class="btn btn-secondary btn-icon" title="Atur ulang filter" aria-label="Atur ulang filter">
                            <i data-lucide="rotate-ccw" class="h-3.5 w-3.5" aria-hidden="true"></i>
                        </a>
                    @endif
                </div>
            </form>
        </section>

        {{-- Tabel stok --}}
        @if ($filters['tab'] === 'rekap')
            <section class="card overflow-hidden">
                <div class="flex flex-wrap items-center justify-between gap-2 px-5 pb-3 pt-5 sm:px-6">
                    <div>
                        <h2 class="section-title">Laporan Rekap Stok</h2>
                        <p class="section-subtitle">
                            Laporan persediaan dan mutasi stok &middot; {{ $num($reportRows->count()) }} varian ditemukan
                        </p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <button type="button" class="btn btn-secondary btn-sm" @click="openCost()">
                            <i data-lucide="badge-dollar-sign" class="h-3.5 w-3.5" aria-hidden="true"></i>
                            Atur HPP
                        </button>
                        <button type="button" class="btn btn-secondary btn-sm" @click="openPo()">
                            <i data-lucide="clock" class="h-3.5 w-3.5" aria-hidden="true"></i>
                            Atur Stok PO
                        </button>
                        <a href="{{ route('stock.in') }}" class="btn btn-secondary btn-sm">
                            <i data-lucide="arrow-down-to-line" class="h-3.5 w-3.5" aria-hidden="true"></i>
                            Barang Masuk
                        </a>
                        <a href="{{ route('stock.out') }}" class="btn btn-primary btn-sm">
                            <i data-lucide="arrow-up-from-line" class="h-3.5 w-3.5" aria-hidden="true"></i>
                            Barang Keluar
                        </a>
                    </div>
                </div>

                @if ($reportRows->isEmpty())
                    <x-ui.empty
                        icon="warehouse"
                        :title="$filtered ? 'Tidak ada data stok yang cocok' : 'Belum ada data stok'"
                        :description="$filtered ? 'Coba ubah kata kunci pencarian.' : 'Tambahkan produk terlebih dahulu untuk mulai mencatat barang masuk dan keluar.'"
                    >
                        <x-slot:action>
                            @if ($filtered)
                                <a href="{{ route('stock.index') }}" class="btn btn-secondary">Atur ulang filter</a>
                            @else
                                <a href="{{ route('products.create') }}" class="btn btn-primary">Tambah Produk</a>
                            @endif
                        </x-slot:action>
                    </x-ui.empty>
                @else
                    <div class="overflow-x-auto">
                        <table class="table min-w-[1280px]">
                            <thead>
                                <tr>
                                    <th scope="col">No</th>
                                    <th scope="col">Kode</th>
                                    <th scope="col">Nama Barang</th>
                                    <th scope="col">Bagian</th>
                                    <th scope="col" class="text-right">HPP</th>
                                    <th scope="col" class="text-right">Harga Jual</th>
                                    <th scope="col" class="text-right">Laba</th>
                                    <th scope="col" class="text-right">Stok Awal</th>
                                    <th scope="col" class="text-right">Barang Masuk</th>
                                    <th scope="col" class="text-right">Barang Keluar</th>
                                    <th scope="col" class="text-right">Stok Akhir</th>
                                    <th scope="col" class="text-right">Stok PO</th>
                                    <th scope="col" class="text-right">Total Pembelian</th>
                                    <th scope="col" class="text-right">Total Penjualan</th>
                                    <th scope="col" class="text-right">Laba Total</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-ink-100 bg-white tabular-nums">
                                @foreach ($reportRows as $row)
                                    <tr>
                                        <td class="text-xs text-ink-500">{{ $loop->iteration }}</td>
                                        <td class="mono text-xs text-ink-700">{{ $row['code'] }}</td>
                                        <td class="max-w-[260px] truncate text-[13px] font-semibold text-ink-900" title="{{ $row['name'] }}">{{ $row['name'] }}</td>
                                        <td class="text-xs text-ink-600">{{ $row['part'] }}</td>
                                        <td class="text-right text-xs text-ink-700">{{ $fmt($row['hpp']) }}</td>
                                        <td class="text-right text-xs font-semibold text-ink-900">{{ $fmt($row['price']) }}</td>
                                        <td class="text-right text-xs {{ $row['margin'] >= 0 ? 'text-ink-700' : 'text-red-700' }}">{{ $fmt($row['margin']) }}</td>
                                        <td class="text-right text-xs text-ink-600">{{ $num($row['opening']) }}</td>
                                        <td class="text-right text-xs font-semibold text-emerald-700">{{ $num($row['incoming']) }}</td>
                                        <td class="text-right text-xs font-semibold text-red-700">{{ $num($row['outgoing']) }}</td>
                                        <td class="text-right text-xs font-bold text-ink-900">{{ $num($row['ending']) }}</td>
                                        <td class="text-right text-xs font-semibold text-sky-700">{{ $num($row['po']) }}</td>
                                        <td class="text-right text-xs text-ink-700">{{ $fmt($row['purchase_total']) }}</td>
                                        <td class="text-right text-xs text-ink-700">{{ $fmt($row['sales_total']) }}</td>
                                        <td class="text-right text-xs font-semibold {{ $row['profit_total'] >= 0 ? 'text-emerald-700' : 'text-red-700' }}">{{ $fmt($row['profit_total']) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>
        @else
            <section class="card overflow-hidden">
                <div class="flex flex-wrap items-center justify-between gap-2 px-5 pb-3 pt-5 sm:px-6">
                    <div>
                        <h2 class="section-title">{{ $filters['tab'] === 'masuk' ? 'Laporan Barang Masuk' : 'Laporan Barang Keluar' }}</h2>
                        <p class="section-subtitle">
                            {{ $filters['tab'] === 'masuk' ? 'Riwayat penambahan stok utama' : 'Riwayat pengurangan stok utama' }} &middot; {{ $num($movements?->total() ?? 0) }} transaksi ditemukan
                        </p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <a href="{{ route('stock.index') }}" class="btn btn-secondary btn-sm">
                            <i data-lucide="table-2" class="h-3.5 w-3.5" aria-hidden="true"></i>
                            Rekap Stok
                        </a>
                        <button type="button" class="btn btn-secondary btn-sm" @click="openCost()">
                            <i data-lucide="badge-dollar-sign" class="h-3.5 w-3.5" aria-hidden="true"></i>
                            Atur HPP
                        </button>
                        <button type="button" class="btn btn-secondary btn-sm" @click="openPo()">
                            <i data-lucide="clock" class="h-3.5 w-3.5" aria-hidden="true"></i>
                            Atur Stok PO
                        </button>
                        <button type="button" class="btn btn-primary btn-sm" @click="openMovement('{{ $filters['tab'] === 'masuk' ? 'in' : 'out' }}')">
                            <i data-lucide="{{ $filters['tab'] === 'masuk' ? 'plus' : 'minus' }}" class="h-3.5 w-3.5" aria-hidden="true"></i>
                            Catat {{ $filters['tab'] === 'masuk' ? 'Barang Masuk' : 'Barang Keluar' }}
                        </button>
                    </div>
                </div>

                @if (! $movements || $movements->isEmpty())
                    <x-ui.empty
                        icon="clipboard-list"
                        :title="$filtered ? 'Tidak ada transaksi yang cocok' : 'Belum ada transaksi'"
                        :description="$filtered ? 'Coba ubah kata kunci pencarian.' : 'Catat ' . ($filters['tab'] === 'masuk' ? 'barang masuk' : 'barang keluar') . ' lewat tombol di atas.'"
                    >
                        <x-slot:action>
                            @if ($filtered)
                                <a href="{{ route($currentRoute) }}" class="btn btn-secondary">Atur ulang filter</a>
                            @else
                                <button type="button" class="btn btn-primary" @click="openMovement('{{ $filters['tab'] === 'masuk' ? 'in' : 'out' }}')">
                                    Catat {{ $filters['tab'] === 'masuk' ? 'Barang Masuk' : 'Barang Keluar' }}
                                </button>
                            @endif
                        </x-slot:action>
                    </x-ui.empty>
                @else
                    <div class="overflow-x-auto">
                        <table class="table min-w-[1050px]">
                            <thead>
                                <tr>
                                    <th scope="col">Tanggal</th>
                                    <th scope="col">Produk</th>
                                    <th scope="col">No. Pesanan</th>
                                    <th scope="col">Channel / Sumber</th>
                                    <th scope="col" class="text-right">Harga Satuan</th>
                                    <th scope="col" class="text-right">Jumlah</th>
                                    <th scope="col" class="text-right">{{ $filters['tab'] === 'masuk' ? 'Total Pembelian' : 'Total Penjualan' }}</th>
                                    @if ($filters['tab'] === 'keluar')
                                        <th scope="col" class="text-right">Laba</th>
                                    @endif
                                    <th scope="col">Catatan</th>
                                    <th scope="col" class="text-right">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-ink-100 bg-white tabular-nums">
                                @foreach ($movements as $movement)
                                    @php
                                        $variation = $movement->variation;
                                        $product = $movement->product;
                                        $qty = (int) $movement->quantity;
                                        $amount = (float) $movement->total_amount;
                                        $image = $variation?->image_url ?: $product?->image_url;
                                        $unitValue = $filters['tab'] === 'masuk'
                                            ? (float) ($movement->unit_cost ?: $variation?->cost_price ?: 0)
                                            : (float) ($movement->unit_price ?: $variation?->price ?: 0);
                                        $profit = $filters['tab'] === 'keluar'
                                            ? $amount - ((float) ($movement->unit_cost ?: $variation?->cost_price ?: 0) * $qty)
                                            : null;
                                    @endphp
                                    <tr>
                                        <td class="text-xs text-ink-600">{{ optional($movement->occurred_at)->format('d/m/Y') ?? '—' }}</td>
                                        <td>
                                            <div class="flex items-center gap-2.5">
                                                @if ($image)
                                                    <img src="{{ $image }}" alt="{{ $product?->name ?? 'Produk' }}" loading="lazy" class="h-9 w-9 shrink-0 rounded-lg border border-ink-100 object-cover" referrerpolicy="no-referrer">
                                                @else
                                                    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg border border-ink-100 bg-ink-50 text-ink-400">
                                                        <i data-lucide="package" class="h-4 w-4" aria-hidden="true"></i>
                                                    </span>
                                                @endif
                                                <div class="min-w-0">
                                                    <p class="max-w-[220px] truncate text-[13px] font-semibold text-ink-900" title="{{ $product?->name ?? 'Produk' }}">{{ $product?->name ?? 'Produk' }}</p>
                                                    <p class="text-[11px] text-ink-500">{{ $variation?->isDefault() ? 'Utama' : ($variation?->name ?: 'Varian') }} &middot; {{ $variation?->sku ?: ($product?->sku ?: ($product?->external_item_id ?: '—')) }}</p>
                                                </div>
                                            </div>
                                        </td>
                                        <td class="text-xs text-ink-600">{{ $movement->reference_no ?: '—' }}</td>
                                        <td class="text-xs text-ink-600">{{ $movement->channel ?: '—' }}</td>
                                        <td class="text-right text-xs text-ink-700">{{ $fmt($unitValue) }}</td>
                                        <td class="text-right text-xs font-bold text-ink-900">{{ $num($qty) }}</td>
                                        <td class="text-right text-xs text-ink-700">{{ $fmt($amount) }}</td>
                                        @if ($filters['tab'] === 'keluar')
                                            <td class="text-right text-xs font-semibold {{ $profit >= 0 ? 'text-emerald-700' : 'text-red-700' }}">{{ $fmt($profit) }}</td>
                                        @endif
                                        <td class="max-w-[160px] truncate text-xs text-ink-600" title="{{ $movement->note }}">{{ $movement->note ?: '—' }}</td>
                                        <td class="text-right">
                                            <div class="flex items-center justify-end gap-1">
                                                <form method="POST" action="{{ route('stock.movements.destroy', $movement->id) }}"
                                                      data-confirm="Hapus transaksi stok ini? Stok utama akan disesuaikan kembali."
                                                      data-confirm-title="Hapus transaksi stok"
                                                      data-confirm-button="Ya, hapus">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="btn btn-ghost btn-icon text-red-600 hover:bg-red-50" title="Hapus transaksi" aria-label="Hapus transaksi">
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
                    @if ($movements->hasPages())
                        <div class="border-t border-ink-200/70 px-5 py-4 sm:px-6">{{ $movements->links() }}</div>
                    @endif
                @endif
            </section>
        @endif

        {{-- Modals --}}
        <template x-teleport="body">
            <div>
                {{-- Modal transaksi stok --}}
                <div x-show="modalOpen" x-cloak role="dialog" aria-modal="true"
                     class="fixed inset-0 z-50 flex items-center justify-center bg-ink-900/40 p-4 backdrop-blur-sm"
                     @keydown.escape.window="modalOpen = false">
                    <div class="w-full max-w-lg rounded-2xl border border-ink-200/70 bg-white p-5 shadow-pop" @click.outside="modalOpen = false">
                        <div class="flex items-center justify-between gap-3">
                            <div>
                                <h3 class="section-title" x-text="movementType === 'in' ? 'Catat Barang Masuk' : 'Catat Barang Keluar'"></h3>
                                <p class="section-subtitle">Stok utama otomatis bertambah atau berkurang, lalu dikirim ke Shopee.</p>
                            </div>
                            <button type="button" class="btn btn-ghost btn-icon" @click="modalOpen = false" aria-label="Tutup">
                                <i data-lucide="x" class="h-4 w-4" aria-hidden="true"></i>
                            </button>
                        </div>

                        <form method="POST" action="{{ route('stock.movements.store') }}" class="mt-4 space-y-3">
                            @csrf
                            <input type="hidden" name="type" :value="movementType">

                            <div>
                                <label for="stock-variation" class="label">Produk / Variasi</label>
                                <select id="stock-variation" name="variation_id" x-model="variationId" required class="input">
                                    @foreach ($variationOptions as $option)
                                        <option value="{{ $option['id'] }}">{{ $option['label'] }}</option>
                                    @endforeach
                                </select>
                            </div>

                            <div x-show="preview" class="rounded-xl border border-ink-200/70 bg-ink-50/60 p-3">
                                <div class="flex gap-3">
                                    <template x-if="preview && preview.image_url">
                                        <img :src="preview.image_url" :alt="preview.name" class="h-14 w-14 shrink-0 rounded-lg border border-ink-200 bg-white object-cover" referrerpolicy="no-referrer">
                                    </template>
                                    <template x-if="preview && ! preview.image_url">
                                        <span class="flex h-14 w-14 shrink-0 items-center justify-center rounded-lg border border-ink-200 bg-white text-ink-400">
                                            <i data-lucide="package" class="h-5 w-5" aria-hidden="true"></i>
                                        </span>
                                    </template>
                                    <div class="min-w-0 flex-1">
                                        <p class="truncate text-sm font-bold text-ink-900" x-text="preview?.name"></p>
                                        <p class="text-[11px] text-ink-500"><span x-text="preview?.variation"></span> &middot; <span x-text="preview?.sku"></span></p>
                                        <div class="mt-2 grid grid-cols-2 gap-x-3 gap-y-1 text-[11px] text-ink-600">
                                            <span>HPP: <b class="text-ink-900" x-text="rupiah(preview?.hpp)"></b></span>
                                            <span>Harga jual: <b class="text-ink-900" x-text="rupiah(preview?.price)"></b></span>
                                            <span>Stok: <b class="text-ink-900" x-text="preview?.stock"></b></span>
                                            <span>Toko: <b class="truncate text-ink-900" x-text="preview?.shop"></b></span>
                                        </div>
                                    </div>
                                </div>
                                <p class="mt-2 border-t border-ink-200/70 pt-2 text-[11px] text-ink-600">
                                    Total <span x-text="movementType === 'in' ? 'pembelian' : 'penjualan'"></span>:
                                    <b class="text-sm text-ink-900" x-text="rupiah(previewTotal)"></b>
                                </p>
                            </div>

                            <div class="grid gap-3 sm:grid-cols-2">
                                <div>
                                    <label for="stock-quantity" class="label">Jumlah</label>
                                    <input id="stock-quantity" name="quantity" x-model="quantity" type="number" min="1" step="1" required placeholder="1" class="input">
                                </div>
                                <div>
                                    <label for="stock-date" class="label">Tanggal</label>
                                    <input id="stock-date" name="occurred_at" type="date" value="{{ now()->toDateString() }}" class="input">
                                </div>
                            </div>

                            <div>
                                <label for="stock-reference" class="label">No. pesanan</label>
                                <input id="stock-reference" name="reference_no" type="text" maxlength="191" placeholder="No. pesanan / surat jalan" class="input">
                            </div>

                            <div class="grid gap-3 sm:grid-cols-2">
                                <div>
                                    <label for="stock-channel" class="label">Channel / sumber</label>
                                    <select id="stock-channel" name="channel" class="input">
                                        <option value="">—</option>
                                        <option value="Shopee">Shopee</option>
                                        <option value="TikTok">TikTok</option>
                                        <option value="Manual">Manual</option>
                                        <option value="Supplier">Supplier</option>
                                    </select>
                                </div>
                                <div>
                                    <label for="stock-note" class="label">Catatan</label>
                                    <input id="stock-note" name="note" type="text" maxlength="500" placeholder="Catatan tambahan" class="input">
                                </div>
                            </div>

                            <div class="flex justify-end gap-2 pt-2">
                                <button type="button" class="btn btn-secondary" @click="modalOpen = false">Batal</button>
                                <button type="submit" class="btn btn-primary">
                                    <i data-lucide="save" class="h-4 w-4" aria-hidden="true"></i>
                                    Simpan
                                </button>
                            </div>
                        </form>
                    </div>
                </div>

                {{-- Modal atur HPP --}}
                <div x-show="costModal" x-cloak role="dialog" aria-modal="true"
                     class="fixed inset-0 z-50 flex items-center justify-center bg-ink-900/40 p-4 backdrop-blur-sm"
                     @keydown.escape.window="costModal = false">
                    <div class="w-full max-w-sm rounded-2xl border border-ink-200/70 bg-white p-5 shadow-pop" @click.outside="costModal = false">
                        <div class="flex items-center justify-between gap-3">
                            <h3 class="section-title">Atur HPP</h3>
                            <button type="button" class="btn btn-ghost btn-icon" @click="costModal = false" aria-label="Tutup">
                                <i data-lucide="x" class="h-4 w-4" aria-hidden="true"></i>
                            </button>
                        </div>
                        <form method="POST" action="{{ route('stock.cost.update') }}" class="mt-4 space-y-3">
                            @csrf
                            @method('PUT')
                            <div>
                                <label for="cost-variation" class="label">Produk / Variasi</label>
                                <select id="cost-variation" name="variation_id" x-model="costVariationId" required class="input">
                                    @foreach ($variationOptions as $option)
                                        <option value="{{ $option['id'] }}">{{ $option['label'] }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label for="cost-price" class="label">HPP per unit</label>
                                <input id="cost-price" name="cost_price" type="number" min="0" step="0.01" required placeholder="0" class="input">
                            </div>
                            <div class="flex justify-end gap-2 pt-2">
                                <button type="button" class="btn btn-secondary" @click="costModal = false">Batal</button>
                                <button type="submit" class="btn btn-primary">Simpan</button>
                            </div>
                        </form>
                    </div>
                </div>

                {{-- Modal atur Stok PO --}}
                <div x-show="poModal" x-cloak role="dialog" aria-modal="true"
                     class="fixed inset-0 z-50 flex items-center justify-center bg-ink-900/40 p-4 backdrop-blur-sm"
                     @keydown.escape.window="poModal = false">
                    <div class="w-full max-w-sm rounded-2xl border border-ink-200/70 bg-white p-5 shadow-pop" @click.outside="poModal = false">
                        <div class="flex items-center justify-between gap-3">
                            <h3 class="section-title">Atur Stok PO</h3>
                            <button type="button" class="btn btn-ghost btn-icon" @click="poModal = false" aria-label="Tutup">
                                <i data-lucide="x" class="h-4 w-4" aria-hidden="true"></i>
                            </button>
                        </div>
                        <form method="POST" action="{{ route('stock.po.update') }}" class="mt-4 space-y-3">
                            @csrf
                            @method('PUT')
                            <div>
                                <label for="po-variation" class="label">Produk / Variasi</label>
                                <select id="po-variation" name="variation_id" x-model="poVariationId" required class="input">
                                    @foreach ($variationOptions as $option)
                                        <option value="{{ $option['id'] }}">{{ $option['label'] }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label for="po-stock" class="label">Stok PO</label>
                                <input id="po-stock" name="stock_po" type="number" min="0" step="1" required placeholder="0" class="input">
                            </div>
                            <div class="flex justify-end gap-2 pt-2">
                                <button type="button" class="btn btn-secondary" @click="poModal = false">Batal</button>
                                <button type="submit" class="btn btn-primary">Simpan</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </template>
    </div>
@endsection
