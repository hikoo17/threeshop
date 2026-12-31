@extends('layouts.app')

@php
    $isMasuk = $filters['tab'] === 'masuk';
    $isKeluar = $filters['tab'] === 'keluar';
    $isRekap = ! $isMasuk && ! $isKeluar;

    $pageTitle = $isMasuk ? 'Barang Masuk' : ($isKeluar ? 'Barang Keluar' : 'Stok');
    $pageSubtitle = $isMasuk
        ? 'Catat dan lihat riwayat barang masuk'
        : ($isKeluar ? 'Catat dan lihat riwayat barang keluar' : 'Kelola stok utama, barang masuk, dan barang keluar');

    $fmt = fn ($value) => 'Rp' . number_format((float) $value, 0, ',', '.');
    $num = fn ($value) => number_format((int) $value, 0, ',', '.');
    $defaultVariationId = (string) ($initialVariationId ?: ($variationOptions->first()['id'] ?? ''));
    $filtered = $filters['q'] !== '' || $filters['status'] !== '';
    $currentRoute = $isMasuk ? 'stock.in' : ($isKeluar ? 'stock.out' : 'stock.index');

    $summaryCards = [
        ['label' => 'Stok Utama', 'value' => $num($summary['total_stock']), 'icon' => 'warehouse', 'tone' => 'bg-forest-50 text-forest-700 ring-forest-600/10', 'valueClass' => 'text-ink-900', 'span' => 'xl:col-span-2'],
        ['label' => 'Nilai Stok', 'value' => $fmt($summary['total_value']), 'icon' => 'wallet', 'tone' => 'bg-sky-50 text-sky-700 ring-sky-600/10', 'valueClass' => 'text-ink-900', 'span' => 'xl:col-span-2'],
        ['label' => 'Total Penjualan', 'value' => $fmt($summary['total_sales']), 'icon' => 'trending-up', 'tone' => 'bg-amber-50 text-amber-700 ring-amber-600/10', 'valueClass' => 'text-ink-900', 'span' => 'xl:col-span-2'],
        ['label' => 'Total Pembelian', 'value' => $fmt($summary['total_purchase']), 'icon' => 'shopping-cart', 'tone' => 'bg-orange-50 text-orange-700 ring-orange-600/10', 'valueClass' => 'text-ink-900', 'span' => 'sm:col-span-2 xl:col-span-3'],
        [
            'label' => 'Laba Total',
            'value' => $fmt($summary['total_profit']),
            'icon' => 'chart-no-axes-combined',
            'tone' => 'bg-emerald-50 text-emerald-700 ring-emerald-600/10',
            'valueClass' => $summary['total_profit'] >= 0 ? 'text-emerald-700' : 'text-red-700',
            'span' => 'sm:col-span-2 xl:col-span-3',
        ],
    ];
@endphp

@section('title', $pageTitle)
@section('subtitle', $pageSubtitle)

@section('content')
    <div
        class="space-y-5"
        x-data="stockPage({
            modalOpen: {{ $initialMovement !== '' ? 'true' : 'false' }},
            movementType: '{{ $isMasuk ? 'in' : ($isKeluar ? 'out' : ($initialMovement ?: 'in')) }}',
            defaultVariationId: '{{ $defaultVariationId }}',
            variationId: '{{ old('variation_id', $defaultVariationId) }}',
            quantity: {{ (int) old('quantity', 1) }},
            costVariationId: '{{ (string) ($variationOptions->first()['id'] ?? '') }}',
            poVariationId: '{{ (string) ($variationOptions->first()['id'] ?? '') }}',
            variationPreviews: @js($variationPreviews),
        })"
    >
        @if ($shopIds === [])
            <x-ui.alert tone="warning">
                Belum ada toko nyata yang terhubung.
                <a href="{{ route('connections.index') }}" class="font-semibold underline">Hubungkan toko</a>
                terlebih dahulu untuk mulai mengelola stok.
            </x-ui.alert>
        @endif

        @if ($errors->any())
            <x-ui.alert tone="danger">
                <p class="font-semibold">Periksa kembali input Anda:</p>
                <ul class="mt-1 list-disc pl-5 text-xs">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </x-ui.alert>
        @endif

        @if ($isRekap)
            {{-- Ringkasan --}}
            <section class="grid gap-4 sm:grid-cols-2 xl:grid-cols-6" aria-label="Ringkasan stok">
                @foreach ($summaryCards as $card)
                    <div class="card flex items-center gap-4 p-4 sm:p-5 {{ $card['span'] }}">
                        <span class="icon-tile {{ $card['tone'] }} ring-1 ring-inset">
                            <i data-lucide="{{ $card['icon'] }}" class="h-5 w-5" aria-hidden="true"></i>
                        </span>
                        <div class="min-w-0">
                            <p class="eyebrow">{{ $card['label'] }}</p>
                            <p class="mt-0.5 truncate text-2xl font-extrabold tracking-tight {{ $card['valueClass'] }}">
                                {{ $card['value'] }}
                            </p>
                        </div>
                    </div>
                @endforeach
            </section>

            {{-- Filter & Pencarian --}}
            <section class="card px-4 py-3">
                <form method="GET" action="{{ route($currentRoute) }}" class="grid gap-2.5 sm:grid-cols-2 lg:grid-cols-12 lg:items-center">
                    <div class="lg:col-span-5">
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
                    <div class="lg:col-span-3">
                        <label for="stock-status" class="sr-only">Status produk</label>
                        <select id="stock-status" name="status" onchange="this.form.submit()" class="input">
                            <option value="">Semua Status</option>
                            <option value="active" @selected($filters['status'] === 'active')>Aktif</option>
                            <option value="inactive" @selected($filters['status'] === 'inactive')>Nonaktif</option>
                        </select>
                    </div>
                    <div class="flex items-center justify-end lg:col-span-1">
                        @if ($filtered || $selectedShop)
                            <a href="{{ route($currentRoute) }}" class="btn btn-ghost btn-icon" title="Atur ulang filter" aria-label="Atur ulang filter">
                                <i data-lucide="rotate-ccw" class="h-4 w-4" aria-hidden="true"></i>
                            </a>
                        @endif
                    </div>
                </form>
            </section>

            {{-- Tabel Rekap Stok --}}
            <section class="card overflow-hidden">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-ink-100 px-5 py-4 sm:px-6">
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
                        :description="$filtered ? 'Coba ubah kata kunci atau filter toko/status.' : 'Tambahkan produk terlebih dahulu untuk mulai mencatat barang masuk dan keluar.'"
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
                        <table class="table min-w-[1140px]">
                            <thead class="sticky top-0 z-10 bg-ink-50/90 backdrop-blur-sm">
                                <tr>
                                    <th scope="col">No</th>
                                    <th scope="col">Tanggal Ditambahkan</th>
                                    <th scope="col">Kode</th>
                                    <th scope="col">Nama Barang</th>
                                    <th scope="col">Bagian</th>
                                    <th scope="col" class="text-right">HPP</th>
                                    <th scope="col" class="text-right">Harga Jual</th>
                                    <th scope="col" class="text-right">Laba</th>
                                    <th scope="col" class="text-right">Stok</th>
                                    <th scope="col" class="text-right">Stok PO</th>
                                    <th scope="col" class="text-right">Total Pembelian</th>
                                    <th scope="col" class="text-right">Total Penjualan</th>
                                    <th scope="col" class="text-right">Laba Total</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-ink-100 bg-white tabular-nums">
                                @foreach ($reportRows as $row)
                                    @php
                                        $createdAt = $row['product']?->item_created_at ?? $row['product']?->created_at;
                                    @endphp
                                    <tr class="transition-colors hover:bg-ink-50/60">
                                        <td class="text-xs text-ink-500">{{ $loop->iteration }}</td>
                                        <td class="text-xs text-ink-600">{{ optional($createdAt)->format('d/m/Y') ?? '—' }}</td>
                                        <td class="mono text-xs text-ink-700">{{ $row['code'] }}</td>
                                        <td class="max-w-[260px] truncate text-[13px] font-semibold text-ink-900" title="{{ $row['name'] }}">{{ $row['name'] }}</td>
                                        <td class="text-xs text-ink-600">{{ $row['part'] }}</td>
                                        <td class="text-right text-xs text-ink-700">{{ $fmt($row['hpp']) }}</td>
                                        <td class="text-right text-xs font-semibold text-ink-900">{{ $fmt($row['price']) }}</td>
                                        <td class="text-right text-xs {{ $row['margin'] >= 0 ? 'text-ink-700' : 'text-red-700' }}">{{ $fmt($row['margin']) }}</td>
                                        <td class="text-right text-xs font-bold text-ink-900">{{ $num($row['ending']) }}</td>
                                        <td class="text-right text-xs font-semibold text-sky-700">{{ $num($row['po']) }}</td>
                                        <td class="text-right text-xs text-ink-700">{{ $fmt($row['purchase_total']) }}</td>
                                        <td class="text-right text-xs text-ink-700">{{ $fmt($row['sales_total']) }}</td>
                                        <td class="text-right text-xs font-semibold {{ $row['profit_total'] >= 0 ? 'text-emerald-700' : 'text-red-700' }}">
                                            {{ $fmt($row['profit_total']) }}
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>
        @else
            <x-ui.breadcrumb :items="[['label' => 'Stok', 'url' => route('stock.index')], ['label' => $pageTitle]]" />

            {{-- Form Mutasi --}}
            <section class="card p-5 sm:p-6">
                <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h2 class="section-title">{{ $isMasuk ? 'Catat Barang Masuk' : 'Catat Barang Keluar' }}</h2>
                        <p class="section-subtitle">HPP dan harga jual mengikuti data produk. Stok utama langsung diperbarui setelah disimpan.</p>
                    </div>
                    <a href="{{ route('stock.index') }}" class="btn btn-ghost btn-sm">
                        <i data-lucide="arrow-left" class="h-4 w-4" aria-hidden="true"></i>
                        Kembali ke Rekap
                    </a>
                </div>

                <form method="POST" action="{{ route('stock.movements.store') }}" class="space-y-4">
                    @csrf
                    <input type="hidden" name="type" value="{{ $isMasuk ? 'in' : 'out' }}">

                    <div class="grid gap-4 lg:grid-cols-2">
                        <div>
                            <label for="stock-variation" class="label">Produk / Variasi</label>
                            <select id="stock-variation" name="variation_id" x-model="variationId" required class="input">
                                @foreach ($variationOptions as $option)
                                    <option value="{{ $option['id'] }}">{{ $option['label'] }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div x-show="preview" x-cloak class="rounded-xl border border-ink-200/70 bg-ink-50/60 p-3.5">
                            <div class="flex gap-3">
                                <template x-if="preview?.image_url">
                                    <img :src="preview.image_url" :alt="preview.name" class="h-14 w-14 shrink-0 rounded-lg border border-ink-200 bg-white object-cover" referrerpolicy="no-referrer">
                                </template>
                                <template x-if="!preview?.image_url">
                                    <span class="flex h-14 w-14 shrink-0 items-center justify-center rounded-lg border border-ink-200 bg-white text-ink-400">
                                        <i data-lucide="package" class="h-5 w-5" aria-hidden="true"></i>
                                    </span>
                                </template>
                                <div class="min-w-0 flex-1">
                                    <p class="truncate text-sm font-bold text-ink-900" x-text="preview?.name"></p>
                                    <p class="truncate text-[11px] text-ink-500">
                                        <span x-text="preview?.variation"></span> &middot; <span x-text="preview?.sku"></span>
                                    </p>
                                    <div class="mt-2 grid grid-cols-2 gap-x-3 gap-y-1 text-[11px] text-ink-600">
                                        <span>HPP: <b class="text-ink-900" x-text="rupiah(preview?.hpp)"></b></span>
                                        <span>Harga jual: <b class="text-ink-900" x-text="rupiah(preview?.price)"></b></span>
                                        <span>Stok: <b class="text-ink-900" x-text="preview?.stock"></b></span>
                                        <span class="min-w-0 break-words [overflow-wrap:anywhere]">Toko: <b class="break-words text-ink-900" x-text="preview?.shop"></b></span>
                                    </div>
                                </div>
                            </div>
                            <div class="mt-2.5 flex items-center justify-between border-t border-ink-200/70 pt-2 text-xs text-ink-600">
                                <span>Estimasi total {{ $isMasuk ? 'pembelian' : 'penjualan' }}</span>
                                <b class="text-sm text-ink-900" x-text="rupiah(previewTotal)"></b>
                            </div>
                        </div>
                    </div>

                    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                        <div>
                            <label for="stock-quantity" class="label">Jumlah</label>
                            <input id="stock-quantity" name="quantity" x-model.number="quantity" type="number" min="1" step="1" required class="input">
                        </div>
                        <div>
                            <label for="stock-date" class="label">Tanggal</label>
                            <input id="stock-date" name="occurred_at" type="date" value="{{ old('occurred_at', now()->toDateString()) }}" class="input">
                        </div>
                        <div>
                            <label for="stock-reference" class="label">No. pesanan</label>
                            <input id="stock-reference" name="reference_no" type="text" maxlength="191" value="{{ old('reference_no') }}" placeholder="No. pesanan / surat jalan" class="input">
                        </div>
                        <div>
                            <label for="stock-channel" class="label">Kanal / sumber</label>
                            <input id="stock-channel" name="channel" type="text" list="stock-channel-options" maxlength="40" value="{{ old('channel') }}" placeholder="Pilih atau ketik kanal / sumber" class="input">
                            <datalist id="stock-channel-options">
                                @foreach (($channelOptions ?? []) as $channelOption)
                                    <option value="{{ $channelOption }}"></option>
                                @endforeach
                            </datalist>
                        </div>
                    </div>

                    <div class="grid gap-4 sm:grid-cols-12 sm:items-end">
                        <div class="sm:col-span-8">
                            <label for="stock-note" class="label">Catatan</label>
                            <input id="stock-note" name="note" type="text" maxlength="500" value="{{ old('note') }}" placeholder="Catatan tambahan" class="input">
                        </div>
                        <div class="flex justify-end sm:col-span-4">
                            <button type="submit" class="btn btn-primary w-full sm:w-auto">
                                <i data-lucide="save" class="h-4 w-4" aria-hidden="true"></i>
                                Simpan {{ $pageTitle }}
                            </button>
                        </div>
                    </div>
                </form>
            </section>

            {{-- Riwayat Mutasi --}}
            <section class="card overflow-hidden">
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-ink-100 px-5 py-4 sm:px-6">
                    <div>
                        <h2 class="section-title">Riwayat {{ $pageTitle }}</h2>
                        <p class="section-subtitle">
                            {{ $isMasuk ? 'Riwayat penambahan stok utama' : 'Riwayat pengurangan stok utama' }}
                            &middot; {{ $num($movements?->total() ?? 0) }} transaksi ditemukan
                        </p>
                    </div>
                </div>

                @if (! $movements || $movements->isEmpty())
                    <x-ui.empty
                        icon="clipboard-list"
                        title="Belum ada transaksi"
                        :description="'Catat ' . mb_strtolower($pageTitle) . ' lewat form di atas.'"
                    />
                @else
                    <div class="overflow-x-auto">
                        <table class="table min-w-[1050px]">
                            <thead class="bg-ink-50/90">
                                <tr>
                                    <th scope="col">Tanggal</th>
                                    <th scope="col">Produk</th>
                                    <th scope="col">No. Pesanan</th>
                                    <th scope="col">Channel / Sumber</th>
                                    <th scope="col" class="text-right">Harga Satuan</th>
                                    <th scope="col" class="text-right">Jumlah</th>
                                    <th scope="col" class="text-right">{{ $isMasuk ? 'Total Pembelian' : 'Total Penjualan' }}</th>
                                    @if ($isKeluar)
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
                                        $costUnit = (float) ($movement->unit_cost ?: $variation?->cost_price ?: 0);
                                        $unitValue = $isMasuk
                                            ? $costUnit
                                            : (float) ($movement->unit_price ?: $variation?->price ?: 0);
                                        $profit = $isKeluar ? $amount - ($costUnit * $qty) : null;
                                    @endphp
                                    <tr class="transition-colors hover:bg-ink-50/60">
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
                                                    <p class="max-w-[220px] truncate text-[13px] font-semibold text-ink-900" title="{{ $product?->name ?? 'Produk' }}">
                                                        {{ $product?->name ?? 'Produk' }}
                                                    </p>
                                                    <p class="truncate text-[11px] text-ink-500">
                                                        {{ $variation?->isDefault() ? 'Utama' : ($variation?->name ?: 'Varian') }}
                                                        &middot; {{ $variation?->sku ?: ($product?->sku ?: ($product?->external_item_id ?: '—')) }}
                                                    </p>
                                                </div>
                                            </div>
                                        </td>
                                        <td class="mono text-xs text-ink-600">{{ $movement->reference_no ?: '—' }}</td>
                                        <td class="text-xs text-ink-600">
                                            @if ($movement->channel)
                                                <span class="inline-flex rounded-md bg-ink-100 px-2 py-0.5 text-[11px] font-medium text-ink-700">
                                                    {{ $movement->channel }}
                                                </span>
                                            @else
                                                —
                                            @endif
                                        </td>
                                        <td class="text-right text-xs text-ink-700">{{ $fmt($unitValue) }}</td>
                                        <td class="text-right text-xs font-bold {{ $isMasuk ? 'text-emerald-700' : 'text-red-700' }}">
                                            {{ $isMasuk ? '+' : '-' }}{{ $num($qty) }}
                                        </td>
                                        <td class="text-right text-xs text-ink-700">{{ $fmt($amount) }}</td>
                                        @if ($isKeluar)
                                            <td class="text-right text-xs font-semibold {{ $profit >= 0 ? 'text-emerald-700' : 'text-red-700' }}">
                                                {{ $fmt($profit) }}
                                            </td>
                                        @endif
                                        <td class="max-w-[160px] truncate text-xs text-ink-600" title="{{ $movement->note }}">
                                            {{ $movement->note ?: '—' }}
                                        </td>
                                        <td class="text-right">
                                            <form method="POST" action="{{ route('stock.movements.destroy', $movement->id) }}"
                                                  class="inline-flex"
                                                  data-confirm="Hapus transaksi stok ini? Stok utama akan disesuaikan kembali."
                                                  data-confirm-title="Hapus transaksi stok"
                                                  data-confirm-button="Ya, hapus">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="btn btn-ghost btn-icon text-red-600 hover:bg-red-50" title="Hapus transaksi" aria-label="Hapus transaksi">
                                                    <i data-lucide="trash-2" class="h-4 w-4" aria-hidden="true"></i>
                                                </button>
                                            </form>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    @if ($movements->hasPages())
                        <div class="border-t border-ink-200/70 px-5 py-4 sm:px-6">
                            {{ $movements->links() }}
                        </div>
                    @endif
                @endif
            </section>
        @endif

        {{-- Modals --}}
        <template x-teleport="body">
            <div>
                {{-- Modal Atur HPP --}}
                <div x-show="costModal" x-cloak role="dialog" aria-modal="true" aria-labelledby="cost-modal-title"
                     class="fixed inset-0 z-50 flex items-center justify-center bg-ink-900/40 p-4 backdrop-blur-sm"
                     @keydown.escape.window="costModal = false">
                    <div class="w-full max-w-sm rounded-2xl border border-ink-200/70 bg-white p-5 shadow-pop" @click.outside="costModal = false">
                        <div class="flex items-center justify-between gap-3">
                            <h3 id="cost-modal-title" class="section-title">Atur HPP</h3>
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
                                <input id="cost-price" name="cost_price" type="number" min="0" step="1" required class="input" placeholder="0">
                            </div>
                            <div class="flex justify-end gap-2 pt-2">
                                <button type="button" class="btn btn-secondary btn-sm" @click="costModal = false">Batal</button>
                                <button type="submit" class="btn btn-primary btn-sm">Simpan HPP</button>
                            </div>
                        </form>
                    </div>
                </div>

                {{-- Modal Atur Stok PO --}}
                <div x-show="poModal" x-cloak role="dialog" aria-modal="true" aria-labelledby="po-modal-title"
                     class="fixed inset-0 z-50 flex items-center justify-center bg-ink-900/40 p-4 backdrop-blur-sm"
                     @keydown.escape.window="poModal = false">
                    <div class="w-full max-w-sm rounded-2xl border border-ink-200/70 bg-white p-5 shadow-pop" @click.outside="poModal = false">
                        <div class="flex items-center justify-between gap-3">
                            <h3 id="po-modal-title" class="section-title">Atur Stok PO</h3>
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
                                <label for="po-quantity" class="label">Jumlah Stok PO</label>
                                <input id="po-quantity" name="po_stock" type="number" min="0" step="1" required class="input" placeholder="0">
                            </div>
                            <div class="flex justify-end gap-2 pt-2">
                                <button type="button" class="btn btn-secondary btn-sm" @click="poModal = false">Batal</button>
                                <button type="submit" class="btn btn-primary btn-sm">Simpan PO</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </template>
    </div>
@endsection

@push('scripts')
<script>
    document.addEventListener('alpine:init', () => {
        Alpine.data('stockPage', (config) => ({
            modalOpen: config.modalOpen,
            costModal: false,
            poModal: false,
            movementType: config.movementType,
            defaultVariationId: config.defaultVariationId,
            variationId: config.variationId,
            quantity: config.quantity,
            costVariationId: config.costVariationId,
            poVariationId: config.poVariationId,
            variationPreviews: config.variationPreviews || {},
            get preview() {
                return this.variationPreviews[String(this.variationId)] || null;
            },
            get previewTotal() {
                const item = this.preview;
                if (!item) return 0;
                const unit = this.movementType === 'in' ? item.hpp : item.price;
                return (Number(this.quantity) || 0) * (Number(unit) || 0);
            },
            rupiah(value) {
                return 'Rp' + new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 }).format(Number(value) || 0);
            },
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
        }));
    });
</script>
@endpush
