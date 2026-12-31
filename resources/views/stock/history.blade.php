@extends('layouts.app')

@section('title', 'Riwayat Stok')
@section('subtitle', 'Pusat riwayat, dokumentasi, dan audit transaksi persediaan')

@php
    $fmt = fn ($value) => 'Rp' . number_format((float) $value, 0, ',', '.');
    $num = fn ($value) => number_format((int) $value, 0, ',', '.');
    $exportQuery = request()->query();
@endphp

@section('content')
    <div
        class="space-y-5"
        x-data="historyPage({
            detailUrl: @js(route('stock.movements.detail', ['movement' => '__ID__'])),
            updateUrl: @js(route('stock.movements.update', ['movement' => '__ID__'])),
            cancelUrl: @js(route('stock.movements.cancel', ['movement' => '__ID__'])),
        })"
    >
        <x-ui.breadcrumb :items="[['label' => 'Stok', 'url' => route('stock.index')], ['label' => 'Riwayat Stok']]" />

        <section class="card px-4 py-3.5 sm:px-5">
            <div class="grid grid-cols-2 gap-x-4 gap-y-3 sm:grid-cols-3 lg:grid-cols-5">
                <div>
                    <p class="text-[10px] font-semibold uppercase tracking-wider text-ink-400">Transaksi</p>
                    <p class="mt-1 text-lg font-extrabold text-ink-900">{{ $num($summary['count']) }}</p>
                </div>
                <div>
                    <p class="text-[10px] font-semibold uppercase tracking-wider text-ink-400">Barang Masuk</p>
                    <p class="mt-1 text-lg font-extrabold text-emerald-700">+{{ $num($summary['in_qty']) }}</p>
                </div>
                <div>
                    <p class="text-[10px] font-semibold uppercase tracking-wider text-ink-400">Barang Keluar</p>
                    <p class="mt-1 text-lg font-extrabold text-red-600">-{{ $num($summary['out_qty']) }}</p>
                </div>
                <div>
                    <p class="text-[10px] font-semibold uppercase tracking-wider text-ink-400">Nilai Pembelian</p>
                    <p class="mt-1 text-base font-extrabold text-ink-900">{{ $fmt($summary['purchase_value']) }}</p>
                </div>
                <div>
                    <p class="text-[10px] font-semibold uppercase tracking-wider text-ink-400">Nilai Penjualan</p>
                    <p class="mt-1 text-base font-extrabold text-ink-900">{{ $fmt($summary['sales_value']) }}</p>
                </div>
            </div>
        </section>

        <section class="card px-4 py-3">
            <form method="GET" action="{{ route('stock.history') }}" class="space-y-2">
                @if ($filters['product'] > 0)
                    <input type="hidden" name="product" value="{{ $filters['product'] }}">
                @endif
                <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-12 lg:items-center">
                    <div class="lg:col-span-3">
                        <label for="history-search" class="sr-only">Cari riwayat</label>
                        <div class="relative">
                            <i data-lucide="search" class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-ink-400" aria-hidden="true"></i>
                            <input id="history-search" type="search" name="q" value="{{ $filters['q'] }}" placeholder="Cari no. transaksi, referensi, produk" class="input pl-9">
                        </div>
                    </div>
                    <div class="lg:col-span-2">
                        <label for="history-variation" class="sr-only">Barang</label>
                        <select id="history-variation" name="variation" onchange="this.form.submit()" class="input">
                            <option value="0">Semua Barang</option>
                            @foreach ($variationOptions as $option)
                                <option value="{{ $option['id'] }}" @selected((int) $filters['variation'] === (int) $option['id'])>{{ $option['label'] }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="lg:col-span-2">
                        <label for="history-type" class="sr-only">Arah transaksi</label>
                        <select id="history-type" name="type" onchange="this.form.submit()" class="input">
                            <option value="">Semua Arah</option>
                            <option value="in" @selected($filters['type'] === 'in')>Barang Masuk</option>
                            <option value="out" @selected($filters['type'] === 'out')>Barang Keluar</option>
                        </select>
                    </div>
                    <div class="lg:col-span-2">
                        <label for="history-category" class="sr-only">Kategori transaksi</label>
                        <select id="history-category" name="category" onchange="this.form.submit()" class="input">
                            <option value="">Semua Kategori</option>
                            @foreach ($categoryLabels as $value => $label)
                                <option value="{{ $value }}" @selected($filters['category'] === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="lg:col-span-1">
                        <label for="history-sort" class="sr-only">Urutan</label>
                        <select id="history-sort" name="sort" onchange="this.form.submit()" class="input">
                            <option value="desc" @selected($filters['sort'] === 'desc')>Terbaru</option>
                            <option value="asc" @selected($filters['sort'] === 'asc')>Terlama</option>
                        </select>
                    </div>
                    <div class="flex items-center justify-end gap-1 lg:col-span-2">
                        <a href="{{ route('stock.history.export', $exportQuery) }}" class="btn btn-secondary btn-sm">
                            <i data-lucide="download" class="h-3.5 w-3.5" aria-hidden="true"></i>
                            Ekspor CSV
                        </a>
                        @if ($filtered)
                            <a href="{{ route('stock.history') }}" class="btn btn-secondary btn-icon" title="Atur ulang filter" aria-label="Atur ulang filter">
                                <i data-lucide="rotate-ccw" class="h-3.5 w-3.5" aria-hidden="true"></i>
                            </a>
                        @endif
                    </div>
                </div>

                <details class="rounded-xl border border-ink-200/70 bg-ink-50/40 px-3 py-2" @if ($filters['supplier'] !== '' || $filters['channel'] !== '' || $filters['user'] > 0 || $filters['status'] !== '' || $filters['date_from'] !== null || $filters['date_to'] !== null) open @endif>
                    <summary class="cursor-pointer text-xs font-semibold text-ink-600">Filter lanjutan: supplier, kanal, pengguna, status, periode</summary>
                    <div class="mt-2 grid gap-2 sm:grid-cols-2 lg:grid-cols-6">
                        <select name="supplier" class="input">
                            <option value="">Semua Supplier</option>
                            @foreach ($supplierOptions as $supplier)
                                <option value="{{ $supplier }}" @selected($filters['supplier'] === $supplier)>{{ $supplier }}</option>
                            @endforeach
                        </select>
                        <select name="channel" class="input">
                            <option value="">Semua Kanal</option>
                            @foreach ($channelOptions as $channel)
                                <option value="{{ $channel }}" @selected($filters['channel'] === $channel)>{{ $channel }}</option>
                            @endforeach
                        </select>
                        <select name="user" class="input">
                            <option value="0">Semua Pengguna</option>
                            @foreach ($userOptions as $userOption)
                                <option value="{{ $userOption->id }}" @selected($filters['user'] === (int) $userOption->id)>{{ $userOption->name }}</option>
                            @endforeach
                        </select>
                        <select name="status" class="input">
                            <option value="">Semua Status</option>
                            @foreach ($statusLabels as $value => $label)
                                <option value="{{ $value }}" @selected($filters['status'] === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                        <input type="date" name="date_from" value="{{ $filters['date_from'] }}" max="{{ now()->toDateString() }}" class="input" title="Tanggal mulai">
                        <input type="date" name="date_to" value="{{ $filters['date_to'] }}" max="{{ now()->toDateString() }}" class="input" title="Tanggal akhir">
                    </div>
                    <div class="mt-2 flex justify-end">
                        <button type="submit" class="btn btn-secondary btn-sm">Terapkan Filter</button>
                    </div>
                </details>
            </form>
        </section>

        <section class="card overflow-hidden">
            <div class="flex flex-wrap items-center justify-between gap-2 px-5 pb-3 pt-5 sm:px-6">
                <div>
                    <h2 class="section-title">Pergerakan Stok</h2>
                    <p class="section-subtitle">{{ $num($movements->total()) }} transaksi ditemukan</p>
                </div>
                <a href="{{ route('stock.history', request()->query()) }}" class="btn btn-ghost btn-icon" title="Muat ulang riwayat" aria-label="Muat ulang riwayat">
                    <i data-lucide="refresh-cw" class="h-4 w-4" aria-hidden="true"></i>
                </a>
            </div>

            @if ($movements->isEmpty())
                <x-ui.empty
                    icon="history"
                    :title="$filtered ? 'Transaksi tidak ditemukan' : 'Belum ada transaksi'"
                    :description="$filtered ? 'Ubah kata kunci, tanggal, atau filter yang digunakan.' : 'Transaksi barang masuk dan keluar akan tampil di sini.'"
                >
                    <x-slot:action>
                        @if ($filtered)
                            <a href="{{ route('stock.history') }}" class="btn btn-secondary">Atur ulang filter</a>
                        @endif
                    </x-slot:action>
                </x-ui.empty>
            @else
                @php
                    $rows = $movements->map(function ($movement) use ($fmt) {
                        $isIn = $movement->type === 'in';
                        $variation = $movement->variation;
                        $product = $movement->product;
                        $qty = (int) $movement->quantity;
                        $isSale = in_array($movement->transaction_category, ['sale_manual', 'marketplace_order'], true);
                        $unitValue = $isIn
                            ? (float) ($movement->unit_cost ?: $variation?->cost_price ?: 0)
                            : ($isSale ? (float) ($movement->unit_price ?: $variation?->price ?: 0) : (float) ($movement->unit_cost ?: $variation?->cost_price ?: 0));
                        $amount = (float) $movement->total_amount;
                        if ($amount <= 0) {
                            $amount = $qty * $unitValue;
                        }
                        $hasSnapshot = ! ((int) $movement->stock_before === 0 && (int) $movement->stock_after === 0 && $movement->metadata === null);

                        return [
                            'movement' => $movement,
                            'isIn' => $isIn,
                            'isSale' => $isSale,
                            'variation' => $variation,
                            'product' => $product,
                            'qty' => $qty,
                            'unitValue' => $unitValue,
                            'amount' => $amount,
                            'categoryLabel' => $movement->categoryLabel(),
                            'status' => $movement->status ?: 'recorded',
                            'statusLabel' => $movement->statusLabel(),
                            'image' => $variation?->image_url ?: $product?->image_url,
                            'hasSnapshot' => $hasSnapshot,
                            'hasDocumentation' => ($movement->attachments_count ?? 0) > 0 || $movement->attachment_path,
                            'attachmentCount' => (int) ($movement->attachments_count ?? 0) + ($movement->attachment_path && ($movement->attachments_count ?? 0) === 0 ? 1 : 0),
                        ];
                    });
                @endphp

                <div class="hidden overflow-x-auto md:block">
                    <table class="table w-full min-w-[1120px]">
                        <thead>
                            <tr>
                                <th scope="col">Tanggal</th>
                                <th scope="col">Referensi</th>
                                <th scope="col">Produk</th>
                                <th scope="col">Jenis Transaksi</th>
                                <th scope="col">Status</th>
                                <th scope="col" class="text-right">Jumlah</th>
                                <th scope="col" class="text-right">Stok</th>
                                <th scope="col" class="text-right">Harga Satuan</th>
                                <th scope="col" class="text-right">Total</th>
                                <th scope="col">Kanal / Sumber</th>
                                <th scope="col" class="sticky right-0 bg-ink-50/95 text-right shadow-[-6px_0_12px_-8px_rgba(15,23,42,0.25)]">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-ink-100 bg-white tabular-nums">
                            @foreach ($rows as $row)
                                @php
                                    $movement = $row['movement'];
                                    $isIn = $row['isIn'];
                                    $variation = $row['variation'];
                                    $product = $row['product'];
                                @endphp
                                <tr class="{{ $row['status'] === 'cancelled' ? 'bg-red-50/30' : '' }}">
                                    <td class="text-xs text-ink-600">
                                        <p>{{ optional($movement->occurred_at)->format('d/m/Y') ?? '—' }}</p>
                                        <p class="mt-0.5 text-[10px] text-ink-400">{{ optional($movement->created_at)->format('H:i') ?? '' }}</p>
                                    </td>
                                    <td class="text-xs text-ink-700">
                                        <p class="mono">{{ $movement->transaction_no ?: 'STK-'.str_pad((string) $movement->id, 6, '0', STR_PAD_LEFT) }}</p>
                                        @if ($movement->reference_no)
                                            <p class="mt-0.5 max-w-[160px] truncate text-[11px] text-ink-500" title="{{ $movement->reference_no }}">Ref: {{ $movement->reference_no }}</p>
                                        @endif
                                        @if ($movement->supplier_name)
                                            <p class="mt-0.5 max-w-[160px] truncate text-[11px] text-ink-500" title="{{ $movement->supplier_name }}">{{ $movement->supplier_name }}</p>
                                        @endif
                                        @if ($movement->purchase_order_no)
                                            <p class="mt-0.5 text-[10px] text-ink-400">PO: {{ $movement->purchase_order_no }}</p>
                                        @endif
                                    </td>
                                    <td>
                                        <div class="flex items-center gap-2.5">
                                            @if ($row['image'])
                                                <img src="{{ $row['image'] }}" alt="{{ $product?->name ?? 'Produk' }}" loading="lazy" class="h-9 w-9 shrink-0 rounded-lg border border-ink-100 object-cover" referrerpolicy="no-referrer">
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
                                    <td>
                                        <x-ui.badge :tone="$isIn ? 'success' : 'info'" :icon="$isIn ? 'arrow-down-to-line' : 'arrow-up-from-line'">
                                            {{ $isIn ? 'Masuk' : 'Keluar' }}
                                        </x-ui.badge>
                                        <p class="mt-1 max-w-[170px] truncate text-[11px] text-ink-500" title="{{ $row['categoryLabel'] }}">{{ $row['categoryLabel'] }}</p>
                                    </td>
                                    <td>
                                        <span class="inline-flex rounded-full px-2 py-0.5 text-[10px] font-bold {{ $row['status'] === 'cancelled' ? 'bg-red-50 text-red-700' : ($row['status'] === 'corrected' ? 'bg-amber-50 text-amber-700' : 'bg-emerald-50 text-emerald-700') }}">
                                            {{ $row['statusLabel'] }}
                                        </span>
                                    </td>
                                    <td class="text-right text-xs font-semibold {{ $isIn ? 'text-emerald-700' : 'text-sky-700' }}">
                                        {{ $isIn ? '+' : '-' }}{{ $num($row['qty']) }}
                                    </td>
                                    <td class="text-right text-xs text-ink-600">
                                        @if ($row['hasSnapshot'])
                                            <span>{{ $num($movement->stock_before) }}</span>
                                            <i data-lucide="arrow-right" class="mx-0.5 inline h-3 w-3 text-ink-400" aria-hidden="true"></i>
                                            <span class="font-semibold text-ink-800">{{ $num($movement->stock_after) }}</span>
                                        @else
                                            <span class="text-ink-400">—</span>
                                        @endif
                                    </td>
                                    <td class="text-right text-xs text-ink-700">{{ $fmt($row['unitValue']) }}</td>
                                    <td class="text-right text-xs text-ink-700">{{ $fmt($row['amount']) }}</td>
                                    <td class="max-w-[170px] text-xs text-ink-600">
                                        <div class="flex items-center gap-1.5">
                                            @if ($movement->channel)
                                                <span class="truncate">{{ $movement->channel }}</span>
                                            @endif
                                            @if ($row['hasDocumentation'])
                                                <span class="inline-flex shrink-0 items-center gap-0.5 rounded-md bg-ink-100 px-1.5 py-0.5 text-[10px] font-semibold text-ink-600" title="{{ $row['attachmentCount'] }} lampiran">
                                                    <i data-lucide="paperclip" class="h-3 w-3" aria-hidden="true"></i>
                                                    {{ $row['attachmentCount'] }}
                                                </span>
                                            @endif
                                        </div>
                                        @if ($movement->note)
                                            <p class="mt-0.5 max-w-[150px] truncate text-[11px] text-ink-400" title="{{ $movement->note }}">{{ $movement->note }}</p>
                                        @endif
                                    </td>
                                    <td class="sticky right-0 bg-white/95 text-right shadow-[-6px_0_12px_-8px_rgba(15,23,42,0.25)] backdrop-blur">
                                        <button type="button" @click="openDetail({{ $movement->id }})" class="btn btn-secondary btn-sm whitespace-nowrap">
                                            <i data-lucide="eye" class="h-3.5 w-3.5" aria-hidden="true"></i>
                                            Lihat Detail
                                        </button>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="divide-y divide-ink-100 md:hidden">
                    @foreach ($rows as $row)
                        @php
                            $movement = $row['movement'];
                            $isIn = $row['isIn'];
                            $variation = $row['variation'];
                            $product = $row['product'];
                        @endphp
                        <article class="space-y-3 p-4">
                            <div class="flex items-start justify-between gap-3">
                                <div class="min-w-0">
                                    <p class="truncate text-sm font-bold text-ink-900">{{ $product?->name ?? 'Produk' }}</p>
                                    <p class="mt-0.5 break-words text-[11px] text-ink-500">{{ $variation?->isDefault() ? 'Utama' : ($variation?->name ?: 'Varian') }} &middot; {{ $variation?->sku ?: ($product?->sku ?: '—') }}</p>
                                </div>
                                <x-ui.badge :tone="$isIn ? 'success' : 'info'">
                                    {{ $isIn ? 'Masuk' : 'Keluar' }}
                                </x-ui.badge>
                            </div>
                            <div class="flex flex-wrap items-center gap-x-2 gap-y-1 text-[11px] text-ink-500">
                                <span>{{ optional($movement->occurred_at)->format('d/m/Y') ?? '—' }}</span>
                                <span class="font-semibold text-ink-700">{{ $row['categoryLabel'] }}</span>
                                <span class="inline-flex rounded-full px-1.5 py-0.5 text-[10px] font-bold {{ $row['status'] === 'cancelled' ? 'bg-red-50 text-red-700' : ($row['status'] === 'corrected' ? 'bg-amber-50 text-amber-700' : 'bg-emerald-50 text-emerald-700') }}">{{ $row['statusLabel'] }}</span>
                                @if ($row['hasDocumentation'])
                                    <span class="inline-flex items-center gap-0.5 text-[10px] font-semibold text-ink-600"><i data-lucide="paperclip" class="h-3 w-3" aria-hidden="true"></i>{{ $row['attachmentCount'] }}</span>
                                @endif
                            </div>
                            <div class="grid grid-cols-3 gap-2 rounded-xl bg-ink-50/70 p-3 text-center tabular-nums">
                                <div>
                                    <p class="text-[10px] uppercase tracking-wide text-ink-400">Jumlah</p>
                                    <p class="mt-0.5 text-sm font-bold {{ $isIn ? 'text-emerald-700' : 'text-sky-700' }}">{{ $isIn ? '+' : '-' }}{{ $num($row['qty']) }}</p>
                                </div>
                                <div>
                                    <p class="text-[10px] uppercase tracking-wide text-ink-400">Stok</p>
                                    <p class="mt-0.5 text-xs font-semibold text-ink-800">{{ $row['hasSnapshot'] ? $num($movement->stock_before).' → '.$num($movement->stock_after) : '—' }}</p>
                                </div>
                                <div>
                                    <p class="text-[10px] uppercase tracking-wide text-ink-400">{{ $row['isSale'] ? 'Penjualan' : 'Nilai' }}</p>
                                    <p class="mt-0.5 text-xs font-semibold text-ink-800">{{ $fmt($row['amount']) }}</p>
                                </div>
                            </div>
                            <button type="button" @click="openDetail({{ $movement->id }})" class="btn btn-secondary btn-sm w-full justify-center">
                                <i data-lucide="eye" class="h-3.5 w-3.5" aria-hidden="true"></i>
                                Lihat Detail
                            </button>
                        </article>
                    @endforeach
                </div>

                @if ($movements->hasPages())
                    <div class="border-t border-ink-200/70 px-5 py-4 sm:px-6">{{ $movements->links() }}</div>
                @endif
            @endif
        </section>

        {{-- Drawer detail transaksi --}}
        <div x-show="drawerOpen" x-cloak x-transition.opacity class="fixed inset-0 z-[70]">
            <div class="absolute inset-0 bg-ink-900/40 backdrop-blur-sm" @click="closeDetail()"></div>
            <aside class="absolute inset-y-0 right-0 flex w-full max-w-xl flex-col bg-white shadow-2xl" role="dialog" aria-modal="true" aria-label="Detail transaksi">
                <template x-if="loading">
                    <div class="flex h-full items-center justify-center">
                        <div class="text-center">
                            <span class="spinner mx-auto h-6 w-6 border-ink-300 border-t-forest-600"></span>
                            <p class="mt-3 text-xs text-ink-500">Memuat detail transaksi...</p>
                        </div>
                    </div>
                </template>

                <template x-if="!loading && error">
                    <div class="flex h-full flex-col items-center justify-center p-6 text-center">
                        <p class="text-sm font-semibold text-red-600" x-text="error"></p>
                        <button type="button" @click="closeDetail()" class="btn btn-secondary btn-sm mt-4">Tutup</button>
                    </div>
                </template>

                <template x-if="!loading && detail">
                    <div class="flex h-full flex-col">
                        <header class="flex items-start justify-between gap-3 border-b border-ink-200/70 px-5 py-4 sm:px-6">
                            <div class="min-w-0">
                                <p class="text-[10px] font-semibold uppercase tracking-wider text-ink-400">Detail Transaksi</p>
                                <h2 class="mt-1 truncate text-lg font-extrabold text-ink-900" x-text="detail.transaction_no"></h2>
                                <div class="mt-2 flex flex-wrap items-center gap-1.5">
                                    <span class="inline-flex rounded-full px-2 py-0.5 text-[10px] font-bold" :class="detail.type === 'in' ? 'bg-emerald-50 text-emerald-700' : 'bg-sky-50 text-sky-700'" x-text="detail.type_label"></span>
                                    <span class="inline-flex rounded-full px-2 py-0.5 text-[10px] font-bold" :class="detail.status === 'cancelled' ? 'bg-red-50 text-red-700' : (detail.status === 'corrected' ? 'bg-amber-50 text-amber-700' : 'bg-emerald-50 text-emerald-700')" x-text="detail.status_label"></span>
                                    <span class="text-[11px] text-ink-500" x-text="detail.category_label"></span>
                                </div>
                            </div>
                            <button type="button" @click="closeDetail()" class="btn btn-ghost btn-icon shrink-0" aria-label="Tutup detail">
                                <i data-lucide="x" class="h-4 w-4" aria-hidden="true"></i>
                            </button>
                        </header>

                        <div class="flex-1 space-y-5 overflow-y-auto px-5 py-5 sm:px-6">
                            <div x-show="detail.status === 'cancelled'" class="rounded-xl border border-red-200 bg-red-50/70 p-3 text-xs text-red-800">
                                <p class="font-bold">Transaksi dibatalkan</p>
                                <p class="mt-1" x-text="detail.cancelled.reason ? 'Alasan: ' + detail.cancelled.reason : ''"></p>
                                <p class="mt-0.5 text-[11px] text-red-600" x-text="[detail.cancelled.by, detail.cancelled.at].filter(Boolean).join(' · ')"></p>
                            </div>
                            <div x-show="detail.status === 'corrected'" class="rounded-xl border border-amber-200 bg-amber-50/70 p-3 text-xs text-amber-900">
                                <p class="font-bold">Transaksi dikoreksi</p>
                                <p class="mt-1" x-text="detail.corrected.reason ? 'Alasan: ' + detail.corrected.reason : ''"></p>
                                <p class="mt-0.5 text-[11px] text-amber-700" x-text="[detail.corrected.by, detail.corrected.at].filter(Boolean).join(' · ')"></p>
                            </div>

                            <section class="rounded-xl border border-ink-200/70 p-4">
                                <div class="flex items-start gap-3">
                                    <template x-if="detail.product.image_url">
                                        <img :src="detail.product.image_url" :alt="detail.product.name" class="h-16 w-16 shrink-0 rounded-xl border border-ink-200 object-cover" referrerpolicy="no-referrer">
                                    </template>
                                    <template x-if="!detail.product.image_url">
                                        <span class="flex h-16 w-16 shrink-0 items-center justify-center rounded-xl border border-ink-200 bg-ink-50 text-ink-400">
                                            <i data-lucide="package" class="h-6 w-6" aria-hidden="true"></i>
                                        </span>
                                    </template>
                                    <div class="min-w-0 flex-1">
                                        <p class="break-words text-sm font-extrabold text-ink-900" x-text="detail.product.name"></p>
                                        <p class="mt-0.5 text-xs text-ink-500"><span x-text="detail.variation.name"></span> · SKU <span x-text="detail.product.sku"></span></p>
                                        <p class="mt-1 text-[11px] text-ink-500" x-text="'Gudang: ' + detail.warehouse + (detail.variation.min_stock !== null ? ' · Min. stok: ' + detail.variation.min_stock : '')"></p>
                                    </div>
                                </div>
                            </section>

                            <section>
                                <h3 class="text-xs font-bold uppercase tracking-wider text-ink-400">Perubahan Stok</h3>
                                <div class="mt-2 grid grid-cols-3 gap-2">
                                    <div class="rounded-xl border border-ink-200 bg-ink-50/50 p-3 text-center">
                                        <p class="text-[10px] font-semibold uppercase tracking-wide text-ink-400">Stok Sebelum</p>
                                        <p class="mt-1 text-lg font-extrabold text-ink-900" x-text="detail.stock.has_snapshot ? number(detail.stock.before) : '—'"></p>
                                    </div>
                                    <div class="rounded-xl border border-ink-200 p-3 text-center" :class="detail.type === 'in' ? 'bg-emerald-50/60' : 'bg-red-50/60'">
                                        <p class="text-[10px] font-semibold uppercase tracking-wide text-ink-400" x-text="detail.type === 'in' ? 'Jumlah Masuk' : 'Jumlah Keluar'"></p>
                                        <p class="mt-1 text-lg font-extrabold" :class="detail.type === 'in' ? 'text-emerald-700' : 'text-red-600'" x-text="(detail.stock.delta > 0 ? '+' : detail.stock.delta < 0 ? '-' : '') + number(Math.abs(detail.stock.delta))"></p>
                                    </div>
                                    <div class="rounded-xl border border-ink-200 bg-ink-50/50 p-3 text-center">
                                        <p class="text-[10px] font-semibold uppercase tracking-wide text-ink-400">Stok Sesudah</p>
                                        <p class="mt-1 text-lg font-extrabold text-ink-900" x-text="detail.stock.has_snapshot ? number(detail.stock.after) : '—'"></p>
                                    </div>
                                </div>
                                <p x-show="!detail.stock.affects_stock" class="mt-2 rounded-lg bg-amber-50 px-3 py-2 text-[11px] text-amber-800">Transaksi ini dicatat untuk audit dan tidak mengubah stok tersedia.</p>
                            </section>

                            <section>
                                <h3 class="text-xs font-bold uppercase tracking-wider text-ink-400">Informasi Transaksi</h3>
                                <dl class="mt-2 grid gap-x-4 gap-y-2.5 rounded-xl border border-ink-200/70 p-4 text-xs sm:grid-cols-2">
                                    <div><dt class="text-ink-400">Tanggal</dt><dd class="mt-0.5 font-semibold text-ink-800" x-text="detail.occurred_at_label || '—'"></dd></div>
                                    <div><dt class="text-ink-400">Waktu Pencatatan</dt><dd class="mt-0.5 font-semibold text-ink-800" x-text="detail.created_at_label || '—'"></dd></div>
                                    <div><dt class="text-ink-400">Sumber</dt><dd class="mt-0.5 font-semibold text-ink-800" x-text="detail.source_label || '—'"></dd></div>
                                    <div><dt class="text-ink-400">Kanal / Marketplace</dt><dd class="mt-0.5 font-semibold text-ink-800" x-text="detail.channel || '—'"></dd></div>
                                    <div><dt class="text-ink-400">Nomor Referensi</dt><dd class="mt-0.5 break-all font-semibold text-ink-800" x-text="detail.reference_no || '—'"></dd></div>
                                    <div x-show="detail.supplier_name"><dt class="text-ink-400">Supplier</dt><dd class="mt-0.5 font-semibold text-ink-800" x-text="detail.supplier_name"></dd></div>
                                    <div x-show="detail.purchase_order_no"><dt class="text-ink-400">No. Purchase Order</dt><dd class="mt-0.5 font-semibold text-ink-800" x-text="detail.purchase_order_no"></dd></div>
                                    <div x-show="detail.note" class="sm:col-span-2"><dt class="text-ink-400">Catatan</dt><dd class="mt-0.5 whitespace-pre-line font-semibold text-ink-800" x-text="detail.note"></dd></div>
                                </dl>
                            </section>

                            <section>
                                <h3 class="text-xs font-bold uppercase tracking-wider text-ink-400">Informasi Keuangan</h3>
                                <dl class="mt-2 space-y-2 rounded-xl border border-ink-200/70 p-4 text-xs">
                                    <template x-if="detail.finance.is_purchase">
                                        <div class="space-y-2">
                                            <div class="flex justify-between gap-4"><dt class="text-ink-500">Supplier</dt><dd class="font-semibold text-ink-800" x-text="detail.finance.supplier || '—'"></dd></div>
                                            <div class="flex justify-between gap-4"><dt class="text-ink-500">Harga beli satuan</dt><dd class="font-semibold text-ink-800" x-text="money(detail.finance.unit_cost)"></dd></div>
                                            <div class="flex justify-between gap-4"><dt class="text-ink-500">Jumlah</dt><dd class="font-semibold text-ink-800" x-text="number(detail.stock.quantity)"></dd></div>
                                            <div class="flex justify-between gap-4" x-show="detail.finance.discount > 0"><dt class="text-ink-500">Diskon</dt><dd class="font-semibold text-ink-800" x-text="money(detail.finance.discount)"></dd></div>
                                            <div class="flex justify-between gap-4" x-show="detail.finance.extra_cost > 0"><dt class="text-ink-500">Biaya tambahan</dt><dd class="font-semibold text-ink-800" x-text="money(detail.finance.extra_cost)"></dd></div>
                                            <div class="flex justify-between gap-4 border-t border-ink-200/70 pt-2"><dt class="font-semibold text-ink-700">Total pembelian</dt><dd class="text-sm font-extrabold text-ink-900" x-text="money(detail.finance.total_amount)"></dd></div>
                                        </div>
                                    </template>
                                    <template x-if="detail.finance.is_sale">
                                        <div class="space-y-2">
                                            <div class="flex justify-between gap-4"><dt class="text-ink-500">Harga jual satuan</dt><dd class="font-semibold text-ink-800" x-text="money(detail.finance.unit_price)"></dd></div>
                                            <div class="flex justify-between gap-4"><dt class="text-ink-500">Jumlah</dt><dd class="font-semibold text-ink-800" x-text="number(detail.stock.quantity)"></dd></div>
                                            <div class="flex justify-between gap-4" x-show="detail.finance.discount > 0"><dt class="text-ink-500">Diskon</dt><dd class="font-semibold text-ink-800" x-text="money(detail.finance.discount)"></dd></div>
                                            <div class="flex justify-between gap-4 border-t border-ink-200/70 pt-2"><dt class="font-semibold text-ink-700">Total penjualan</dt><dd class="text-sm font-extrabold text-ink-900" x-text="money(detail.finance.total_amount)"></dd></div>
                                            <div class="flex justify-between gap-4"><dt class="text-ink-500">HPP per unit</dt><dd class="font-semibold text-ink-800" x-text="money(detail.finance.unit_cost)"></dd></div>
                                            <div class="flex justify-between gap-4"><dt class="text-ink-500">Total HPP</dt><dd class="font-semibold text-ink-800" x-text="money(detail.finance.total_cost)"></dd></div>
                                        </div>
                                    </template>
                                    <template x-if="!detail.finance.is_purchase && !detail.finance.is_sale">
                                        <div class="space-y-2">
                                            <div class="flex justify-between gap-4" x-show="detail.type === 'out'"><dt class="text-ink-500">Nilai HPP keluar</dt><dd class="font-semibold text-ink-800" x-text="money(detail.finance.total_cost)"></dd></div>
                                            <div class="flex justify-between gap-4" x-show="detail.type === 'in' && detail.finance.total_amount > 0"><dt class="text-ink-500">Nilai persediaan</dt><dd class="font-semibold text-ink-800" x-text="money(detail.finance.total_amount)"></dd></div>
                                            <div class="flex justify-between gap-4" x-show="detail.finance.reason"><dt class="text-ink-500">Alasan</dt><dd class="max-w-[60%] text-right font-semibold text-ink-800" x-text="detail.finance.reason || '—'"></dd></div>
                                        </div>
                                    </template>
                                </dl>
                            </section>

                            <section>
                                <h3 class="text-xs font-bold uppercase tracking-wider text-ink-400">Dokumentasi Transaksi</h3>
                                <template x-if="detail.attachments.length === 0">
                                    <p class="mt-2 rounded-xl border border-dashed border-ink-200 px-4 py-5 text-center text-xs text-ink-500">Tidak ada dokumentasi pada transaksi ini.</p>
                                </template>
                                <template x-if="detail.attachments.length > 0">
                                    <div class="mt-2 grid gap-2 sm:grid-cols-2">
                                        <template x-for="attachment in detail.attachments" :key="attachment.id || attachment.url">
                                            <div class="flex items-center gap-3 rounded-xl border border-ink-200/70 p-3">
                                                <template x-if="attachment.is_image">
                                                    <button type="button" @click="openLightbox(attachment.url)" class="h-16 w-16 shrink-0 overflow-hidden rounded-lg border border-ink-200 bg-ink-50">
                                                        <img :src="attachment.url" :alt="attachment.name" class="h-full w-full object-cover">
                                                    </button>
                                                </template>
                                                <template x-if="!attachment.is_image">
                                                    <span class="flex h-16 w-16 shrink-0 items-center justify-center rounded-lg border border-ink-200 bg-ink-50 text-ink-500">
                                                        <i data-lucide="file-text" class="h-6 w-6" aria-hidden="true"></i>
                                                    </span>
                                                </template>
                                                <div class="min-w-0 flex-1">
                                                    <p class="break-all text-xs font-semibold text-ink-900" x-text="attachment.name"></p>
                                                    <p class="mt-0.5 text-[10px] uppercase text-ink-400"><span x-text="attachment.extension || attachment.mime_type"></span><span x-show="attachment.size"> · <span x-text="formatSize(attachment.size)"></span></span></p>
                                                    <div class="mt-1 flex flex-wrap items-center gap-2 text-[11px] font-semibold">
                                                        <a :href="attachment.url" target="_blank" rel="noopener" class="text-forest-700 hover:underline">Buka</a>
                                                        <a :href="attachment.download_url" class="text-ink-500 hover:underline">Unduh</a>
                                                    </div>
                                                </div>
                                            </div>
                                        </template>
                                    </div>
                                </template>
                            </section>

                            <section>
                                <h3 class="text-xs font-bold uppercase tracking-wider text-ink-400">Aktivitas Transaksi</h3>
                                <ol class="mt-3 space-y-3 border-l border-ink-200 pl-4">
                                    <template x-for="(item, index) in detail.activity" :key="index">
                                        <li class="relative">
                                            <span class="absolute -left-[21px] top-1 h-2.5 w-2.5 rounded-full border-2 border-white" :class="item.action === 'cancelled' ? 'bg-red-500' : (item.action === 'corrected' ? 'bg-amber-500' : 'bg-emerald-500')"></span>
                                            <p class="text-xs font-bold text-ink-900" x-text="item.action_label"></p>
                                            <p class="mt-0.5 text-[11px] text-ink-500"><span x-text="item.user_name"></span> · <span x-text="item.created_at_label"></span></p>
                                            <p x-show="item.reason" class="mt-1 text-[11px] text-ink-600" x-text="'Alasan: ' + item.reason"></p>
                                            <template x-if="changeList(item.changes).length > 0">
                                                <ul class="mt-1 space-y-0.5 text-[10px] text-ink-500">
                                                    <template x-for="change in changeList(item.changes)" :key="change">
                                                        <li x-text="change"></li>
                                                    </template>
                                                </ul>
                                            </template>
                                        </li>
                                    </template>
                                </ol>
                            </section>
                        </div>

                        <footer class="flex flex-wrap items-center justify-end gap-2 border-t border-ink-200/70 bg-white px-5 py-4 sm:px-6">
                            <button type="button" @click="closeDetail()" class="btn btn-secondary btn-sm">Tutup</button>
                            <button type="button" x-show="detail.can_correct" @click="openCorrection()" class="btn btn-secondary btn-sm">
                                <i data-lucide="pencil" class="h-3.5 w-3.5" aria-hidden="true"></i>
                                Koreksi Transaksi
                            </button>
                            <button type="button" x-show="detail.can_cancel" @click="openCancel()" class="btn btn-danger btn-sm">
                                <i data-lucide="ban" class="h-3.5 w-3.5" aria-hidden="true"></i>
                                Batalkan
                            </button>
                        </footer>
                    </div>
                </template>
            </aside>
        </div>

        {{-- Lightbox lampiran --}}
        <div x-show="lightboxOpen" x-cloak x-transition.opacity class="fixed inset-0 z-[85] flex items-center justify-center bg-ink-950/80 p-4" @click="closeLightbox()">
            <div class="max-h-full max-w-4xl" @click.stop>
                <img :src="lightbox" alt="Preview lampiran" class="max-h-[82vh] w-auto rounded-xl bg-white object-contain shadow-2xl">
                <div class="mt-3 flex justify-center gap-3">
                    <a :href="lightbox" target="_blank" rel="noopener" class="btn btn-secondary btn-sm">Buka ukuran penuh</a>
                    <button type="button" @click="closeLightbox()" class="btn btn-primary btn-sm">Tutup</button>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        function historyPage(config) {
            const csrf = () => document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';

            const escapeHtml = (value) => String(value ?? '').replace(/[&<>"']/g, (char) => ({
                '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
            }[char]));

            return {
                drawerOpen: false,
                loading: false,
                detail: null,
                error: null,
                lightboxOpen: false,
                lightbox: '',

                async openDetail(id) {
                    this.drawerOpen = true;
                    this.loading = true;
                    this.detail = null;
                    this.error = null;

                    try {
                        const response = await fetch(config.detailUrl.replace('__ID__', id), {
                            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                            credentials: 'same-origin',
                        });

                        if (!response.ok) {
                            throw new Error('Detail transaksi gagal dimuat.');
                        }

                        this.detail = await response.json();
                    } catch (error) {
                        this.error = error.message || 'Detail transaksi gagal dimuat.';
                    } finally {
                        this.loading = false;
                    }
                },

                closeDetail() {
                    this.drawerOpen = false;
                    this.detail = null;
                    this.error = null;
                    this.lightboxOpen = false;
                },

                openLightbox(url) {
                    this.lightbox = url;
                    this.lightboxOpen = true;
                },

                closeLightbox() {
                    this.lightboxOpen = false;
                    this.lightbox = '';
                },

                number(value) {
                    return new Intl.NumberFormat('id-ID').format(Number(value) || 0);
                },

                money(value) {
                    return 'Rp' + new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 }).format(Number(value) || 0);
                },

                formatSize(value) {
                    const bytes = Number(value) || 0;
                    if (bytes <= 0) return '';
                    if (bytes >= 1048576) return (bytes / 1048576).toFixed(2) + ' MB';
                    return Math.max(1, Math.round(bytes / 1024)) + ' KB';
                },

                changeList(changes) {
                    if (!changes) return [];
                    const labels = {
                        quantity: 'Jumlah',
                        stock_before: 'Stok sebelum',
                        stock_after: 'Stok sesudah',
                        reference_no: 'Referensi',
                        supplier_name: 'Supplier',
                        purchase_order_no: 'No. PO',
                        note: 'Catatan',
                    };

                    return Object.entries(changes).map(([key, value]) => {
                        const label = labels[key] || key;
                        const before = value?.before;
                        const after = value?.after;
                        if (before === null || before === undefined || before === '') {
                            return `${label}: ${after ?? '—'}`;
                        }
                        return `${label}: ${before} → ${after ?? '—'}`;
                    });
                },

                async openCancel() {
                    if (!this.detail) return;

                    const result = await Swal.fire({
                        icon: 'warning',
                        title: 'Batalkan transaksi?',
                        text: 'Stok akan disesuaikan dan riwayat transaksi tetap tersimpan dengan status dibatalkan.',
                        input: 'textarea',
                        inputPlaceholder: 'Tulis alasan pembatalan...',
                        inputValidator: (value) => (!value || !value.trim() ? 'Alasan pembatalan wajib diisi.' : undefined),
                        showCancelButton: true,
                        confirmButtonText: 'Ya, batalkan',
                        cancelButtonText: 'Batal',
                        confirmButtonColor: '#dc2626',
                        cancelButtonColor: '#64748b',
                        reverseButtons: true,
                    });

                    if (!result.isConfirmed || !result.value) return;

                    try {
                        const response = await fetch(config.cancelUrl.replace('__ID__', this.detail.id), {
                            method: 'POST',
                            credentials: 'same-origin',
                            headers: {
                                Accept: 'application/json',
                                'Content-Type': 'application/json',
                                'X-Requested-With': 'XMLHttpRequest',
                                'X-CSRF-TOKEN': csrf(),
                            },
                            body: JSON.stringify({ reason: result.value }),
                        });
                        const data = await response.json().catch(() => ({}));

                        if (!response.ok) {
                            const firstError = data.errors ? Object.values(data.errors).flat()[0] : null;
                            throw new Error(firstError || data.message || 'Gagal membatalkan transaksi.');
                        }

                        await Swal.fire({ icon: 'success', title: 'Berhasil', text: data.message || 'Transaksi dibatalkan.', confirmButtonColor: '#1d4ed8' });
                        window.location.reload();
                    } catch (error) {
                        await Swal.fire({ icon: 'error', title: 'Gagal', text: error.message || 'Gagal membatalkan transaksi.', confirmButtonColor: '#1d4ed8' });
                    }
                },

                async openCorrection() {
                    if (!this.detail) return;
                    const correction = this.detail.correction || {};

                    const html = `
                        <div class="space-y-3 text-left">
                            <div>
                                <label class="mb-1 block text-xs font-semibold text-slate-600">Jumlah</label>
                                <input id="corr-quantity" type="number" min="1" step="1" class="swal2-input !mt-0 !w-full !max-w-none" value="${escapeHtml(correction.quantity)}">
                            </div>
                            <div>
                                <label class="mb-1 block text-xs font-semibold text-slate-600">Nomor Referensi</label>
                                <input id="corr-reference" type="text" class="swal2-input !mt-0 !w-full !max-w-none" value="${escapeHtml(correction.reference_no || '')}">
                            </div>
                            <div>
                                <label class="mb-1 block text-xs font-semibold text-slate-600">Supplier</label>
                                <input id="corr-supplier" type="text" class="swal2-input !mt-0 !w-full !max-w-none" value="${escapeHtml(correction.supplier_name || '')}">
                            </div>
                            <div>
                                <label class="mb-1 block text-xs font-semibold text-slate-600">No. Purchase Order</label>
                                <input id="corr-po" type="text" class="swal2-input !mt-0 !w-full !max-w-none" value="${escapeHtml(correction.purchase_order_no || '')}">
                            </div>
                            <div>
                                <label class="mb-1 block text-xs font-semibold text-slate-600">Catatan</label>
                                <textarea id="corr-note" rows="2" class="swal2-textarea !mt-0 !w-full !max-w-none">${escapeHtml(correction.note || '')}</textarea>
                            </div>
                            <div>
                                <label class="mb-1 block text-xs font-semibold text-slate-600">Alasan Koreksi <span class="text-red-500">*</span></label>
                                <textarea id="corr-reason" rows="2" class="swal2-textarea !mt-0 !w-full !max-w-none" placeholder="Contoh: kesalahan jumlah penerimaan"></textarea>
                            </div>
                        </div>
                    `;

                    const result = await Swal.fire({
                        title: 'Koreksi Transaksi',
                        html,
                        width: 620,
                        focusConfirm: false,
                        showCancelButton: true,
                        confirmButtonText: 'Simpan Koreksi',
                        cancelButtonText: 'Batal',
                        confirmButtonColor: '#1d4ed8',
                        cancelButtonColor: '#64748b',
                        reverseButtons: true,
                        preConfirm: () => {
                            const reason = document.getElementById('corr-reason')?.value.trim();
                            if (!reason) {
                                Swal.showValidationMessage('Alasan koreksi wajib diisi.');
                                return false;
                            }
                            return {
                                quantity: Number(document.getElementById('corr-quantity')?.value) || null,
                                reference_no: document.getElementById('corr-reference')?.value || '',
                                supplier_name: document.getElementById('corr-supplier')?.value || '',
                                purchase_order_no: document.getElementById('corr-po')?.value || '',
                                note: document.getElementById('corr-note')?.value || '',
                                correction_reason: reason,
                            };
                        },
                    });

                    if (!result.isConfirmed || !result.value) return;

                    try {
                        const response = await fetch(config.updateUrl.replace('__ID__', this.detail.id), {
                            method: 'PUT',
                            credentials: 'same-origin',
                            headers: {
                                Accept: 'application/json',
                                'Content-Type': 'application/json',
                                'X-Requested-With': 'XMLHttpRequest',
                                'X-CSRF-TOKEN': csrf(),
                            },
                            body: JSON.stringify(result.value),
                        });
                        const data = await response.json().catch(() => ({}));

                        if (!response.ok) {
                            const firstError = data.errors ? Object.values(data.errors).flat()[0] : null;
                            throw new Error(firstError || data.message || 'Gagal mengoreksi transaksi.');
                        }

                        await Swal.fire({ icon: 'success', title: 'Berhasil', text: data.message || 'Transaksi dikoreksi.', confirmButtonColor: '#1d4ed8' });
                        window.location.reload();
                    } catch (error) {
                        await Swal.fire({ icon: 'error', title: 'Gagal', text: error.message || 'Gagal mengoreksi transaksi.', confirmButtonColor: '#1d4ed8' });
                    }
                },
            };
        }
    </script>
@endpush
