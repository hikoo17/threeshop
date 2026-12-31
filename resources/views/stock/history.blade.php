@extends('layouts.app')

@section('title', 'Riwayat Stok')
@section('subtitle', 'Riwayat pergerakan stok barang masuk dan keluar')

@php
    $fmt = fn ($value) => 'Rp' . number_format((float) $value, 0, ',', '.');
    $num = fn ($value) => number_format((int) $value, 0, ',', '.');
@endphp

@section('content')
    <div class="space-y-5">
        <x-ui.breadcrumb :items="[['label' => 'Stok', 'url' => route('stock.index')], ['label' => 'Riwayat Stok']]" />

        <section class="card px-4 py-3">
            <form method="GET" action="{{ route('stock.history') }}" class="space-y-2">
                <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-12 lg:items-center">
                    <div class="lg:col-span-3">
                        <label for="history-search" class="sr-only">Cari riwayat</label>
                        <div class="relative">
                            <i data-lucide="search" class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-ink-400" aria-hidden="true"></i>
                            <input id="history-search" type="search" name="q" value="{{ $filters['q'] }}" placeholder="Cari referensi, supplier, PO, atau nama barang" class="input pl-9">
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
                    <div class="lg:col-span-3">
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
                    <div class="flex items-center justify-end lg:col-span-1">
                        @if ($filtered)
                            <a href="{{ route('stock.history') }}" class="btn btn-secondary btn-icon" title="Atur ulang filter" aria-label="Atur ulang filter">
                                <i data-lucide="rotate-ccw" class="h-3.5 w-3.5" aria-hidden="true"></i>
                            </a>
                        @endif
                    </div>
                </div>
                <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-12 lg:items-center">
                    <div class="lg:col-span-3">
                        <label for="history-from" class="sr-only">Tanggal mulai</label>
                        <input id="history-from" type="date" name="date_from" value="{{ $filters['date_from'] }}" max="{{ now()->toDateString() }}" onchange="this.form.submit()" class="input" title="Tanggal mulai">
                    </div>
                    <div class="lg:col-span-3">
                        <label for="history-to" class="sr-only">Tanggal akhir</label>
                        <input id="history-to" type="date" name="date_to" value="{{ $filters['date_to'] }}" max="{{ now()->toDateString() }}" onchange="this.form.submit()" class="input" title="Tanggal akhir">
                    </div>
                </div>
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
                            'image' => $variation?->image_url ?: $product?->image_url,
                            'canDelete' => $movement->source !== 'order' && $movement->transaction_category !== 'marketplace_order',
                            'hasStockSnapshot' => ! ((int) $movement->stock_before === 0 && (int) $movement->stock_after === 0 && $movement->metadata === null),
                        ];
                    });
                @endphp

                <div class="hidden overflow-x-auto md:block">
                    <table class="table w-full min-w-[1280px]">
                        <thead>
                            <tr>
                                <th scope="col">Tanggal</th>
                                <th scope="col">Referensi</th>
                                <th scope="col">Produk</th>
                                <th scope="col">Jenis Transaksi</th>
                                <th scope="col" class="text-right">Jumlah</th>
                                <th scope="col" class="text-right">Stok</th>
                                <th scope="col" class="text-right">Harga Satuan</th>
                                <th scope="col" class="text-right">Total</th>
                                <th scope="col">Kanal / Keterangan</th>
                                <th scope="col" class="text-right">Aksi</th>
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
                                <tr>
                                    <td class="text-xs text-ink-600">{{ optional($movement->occurred_at)->format('d/m/Y') ?? '—' }}</td>
                                    <td class="text-xs text-ink-700">
                                        <p class="mono">{{ $movement->reference_no ?: '—' }}</p>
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
                                    <td class="text-right text-xs font-semibold {{ $isIn ? 'text-emerald-700' : 'text-sky-700' }}">
                                        {{ $isIn ? '+' : '-' }}{{ $num($row['qty']) }}
                                    </td>
                                    <td class="text-right text-xs text-ink-600">
                                        @if ($row['hasStockSnapshot'])
                                            <span>{{ $num($movement->stock_before) }}</span>
                                            <i data-lucide="arrow-right" class="mx-0.5 inline h-3 w-3 text-ink-400" aria-hidden="true"></i>
                                            <span class="font-semibold text-ink-800">{{ $num($movement->stock_after) }}</span>
                                        @else
                                            <span class="text-ink-400">—</span>
                                        @endif
                                    </td>
                                    <td class="text-right text-xs text-ink-700">{{ $fmt($row['unitValue']) }}</td>
                                    <td class="text-right text-xs text-ink-700">{{ $fmt($row['amount']) }}</td>
                                    <td class="max-w-[190px] text-xs text-ink-600">
                                        @if ($movement->channel)
                                            <p class="truncate">{{ $movement->channel }}</p>
                                        @endif
                                        @if ($movement->note)
                                            <p class="mt-0.5 truncate text-[11px] text-ink-500" title="{{ $movement->note }}">{{ $movement->note }}</p>
                                        @endif
                                        @if ($movement->attachment_path)
                                            <a href="{{ asset($movement->attachment_path) }}" target="_blank" rel="noopener" class="mt-0.5 inline-flex items-center gap-1 text-[11px] font-semibold text-forest-700 hover:underline">
                                                <i data-lucide="paperclip" class="h-3 w-3" aria-hidden="true"></i>
                                                Lampiran
                                            </a>
                                        @endif
                                        @if (! $movement->channel && ! $movement->note && ! $movement->attachment_path)
                                            <span class="text-ink-400">—</span>
                                        @endif
                                    </td>
                                    <td class="text-right">
                                        @if ($row['canDelete'])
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
                                        @else
                                            <span class="text-[10px] text-ink-400" title="Transaksi pesanan marketplace dikelola otomatis">Otomatis</span>
                                        @endif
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
                            <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-[11px] text-ink-500">
                                <span>{{ optional($movement->occurred_at)->format('d/m/Y') ?? '—' }}</span>
                                <span class="font-semibold text-ink-700">{{ $row['categoryLabel'] }}</span>
                                @if ($movement->reference_no)
                                    <span class="mono">{{ $movement->reference_no }}</span>
                                @endif
                            </div>
                            <div class="grid grid-cols-3 gap-2 rounded-xl bg-ink-50/70 p-3 text-center tabular-nums">
                                <div>
                                    <p class="text-[10px] uppercase tracking-wide text-ink-400">Jumlah</p>
                                    <p class="mt-0.5 text-sm font-bold {{ $isIn ? 'text-emerald-700' : 'text-sky-700' }}">{{ $isIn ? '+' : '-' }}{{ $num($row['qty']) }}</p>
                                </div>
                                <div>
                                    <p class="text-[10px] uppercase tracking-wide text-ink-400">Stok</p>
                                    <p class="mt-0.5 text-xs font-semibold text-ink-800">{{ $row['hasStockSnapshot'] ? $num($movement->stock_before).' → '.$num($movement->stock_after) : '—' }}</p>
                                </div>
                                <div>
                                    <p class="text-[10px] uppercase tracking-wide text-ink-400">{{ $row['isSale'] ? 'Penjualan' : 'Nilai' }}</p>
                                    <p class="mt-0.5 text-xs font-semibold text-ink-800">{{ $fmt($row['amount']) }}</p>
                                </div>
                            </div>
                            @if ($movement->supplier_name || $movement->purchase_order_no)
                                <p class="text-[11px] text-ink-600">
                                    @if ($movement->supplier_name)<span>Supplier: {{ $movement->supplier_name }}</span>@endif
                                    @if ($movement->supplier_name && $movement->purchase_order_no) &middot; @endif
                                    @if ($movement->purchase_order_no)<span>PO: {{ $movement->purchase_order_no }}</span>@endif
                                </p>
                            @endif
                            @if ($movement->note || $movement->attachment_path)
                                <div class="flex flex-wrap items-center gap-2 text-[11px] text-ink-500">
                                    @if ($movement->note)<span class="break-words">{{ $movement->note }}</span>@endif
                                    @if ($movement->attachment_path)
                                        <a href="{{ asset($movement->attachment_path) }}" target="_blank" rel="noopener" class="inline-flex items-center gap-1 font-semibold text-forest-700 hover:underline">
                                            <i data-lucide="paperclip" class="h-3 w-3" aria-hidden="true"></i>
                                            Lampiran
                                        </a>
                                    @endif
                                </div>
                            @endif
                            @if ($row['canDelete'])
                                <form method="POST" action="{{ route('stock.movements.destroy', $movement->id) }}"
                                      data-confirm="Hapus transaksi stok ini? Stok utama akan disesuaikan kembali."
                                      data-confirm-title="Hapus transaksi stok"
                                      data-confirm-button="Ya, hapus">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-secondary btn-sm w-full justify-center text-red-600">
                                        <i data-lucide="trash-2" class="h-3.5 w-3.5" aria-hidden="true"></i>
                                        Hapus transaksi
                                    </button>
                                </form>
                            @else
                                <p class="text-center text-[10px] text-ink-400">Transaksi pesanan marketplace dikelola otomatis.</p>
                            @endif
                        </article>
                    @endforeach
                </div>

                @if ($movements->hasPages())
                    <div class="border-t border-ink-200/70 px-5 py-4 sm:px-6">{{ $movements->links() }}</div>
                @endif
            @endif
        </section>
    </div>
@endsection
