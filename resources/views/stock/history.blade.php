@extends('layouts.app')

@section('title', 'Riwayat Stok')
@section('subtitle', 'Riwayat pergerakan barang masuk dan keluar')

@php
    $fmt = fn ($value) => 'Rp' . number_format((float) $value, 0, ',', '.');
    $num = fn ($value) => number_format((int) $value, 0, ',', '.');
    $exportQuery = request()->query();
    $summaryCards = [
        ['label' => 'Total Transaksi', 'value' => $num($summary['count']), 'icon' => 'history', 'tone' => 'bg-forest-50 text-forest-700 ring-forest-600/10', 'valueClass' => 'text-ink-900'],
        ['label' => 'Barang Masuk', 'value' => '+'.$num($summary['in_qty']), 'icon' => 'arrow-down-to-line', 'tone' => 'bg-emerald-50 text-emerald-700 ring-emerald-600/10', 'valueClass' => 'text-emerald-700'],
        ['label' => 'Barang Keluar', 'value' => '-'.$num($summary['out_qty']), 'icon' => 'arrow-up-from-line', 'tone' => 'bg-sky-50 text-sky-700 ring-sky-600/10', 'valueClass' => 'text-sky-700'],
    ];
@endphp

@section('content')
    <div class="space-y-3.5">
        <x-ui.breadcrumb :items="[['label' => 'Stok', 'url' => route('stock.index')], ['label' => 'Riwayat Stok']]" />

        <section class="grid grid-cols-3 gap-2.5 sm:gap-3" aria-label="Ringkasan riwayat stok">
            @foreach ($summaryCards as $card)
                <div class="card flex min-w-0 items-center gap-2 p-3 sm:gap-3 sm:p-3.5">
                    <span class="hidden h-9 w-9 shrink-0 items-center justify-center rounded-xl ring-1 ring-inset sm:flex {{ $card['tone'] }}">
                        <i data-lucide="{{ $card['icon'] }}" class="h-4 w-4" aria-hidden="true"></i>
                    </span>
                    <div class="min-w-0">
                        <p class="truncate text-[10px] font-semibold uppercase tracking-wide text-ink-400 sm:text-[11px]">{{ $card['label'] }}</p>
                        <p class="mt-0.5 text-base font-extrabold tabular-nums sm:text-xl {{ $card['valueClass'] }}">{{ $card['value'] }}</p>
                    </div>
                </div>
            @endforeach
        </section>

        <section class="card overflow-hidden">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-ink-100 px-4 py-3 sm:px-5">
                <div>
                    <h2 class="section-title">Pergerakan Stok</h2>
                    <p class="section-subtitle">{{ $num($movements->total()) }} transaksi ditemukan</p>
                </div>
                <div class="flex items-center gap-1.5">
                    <a href="{{ route('stock.history.export', $exportQuery) }}" class="btn btn-ghost btn-sm" title="Ekspor CSV">
                        <i data-lucide="download" class="h-3.5 w-3.5" aria-hidden="true"></i>
                        <span class="hidden sm:inline">Ekspor CSV</span>
                    </a>
                    <a href="{{ route('stock.history', request()->query()) }}" class="btn btn-ghost btn-icon" title="Muat ulang riwayat" aria-label="Muat ulang riwayat">
                        <i data-lucide="refresh-cw" class="h-4 w-4" aria-hidden="true"></i>
                    </a>
                </div>
            </div>

            <div class="border-b border-ink-100 px-4 py-3 sm:px-5">
                <form method="GET" action="{{ route('stock.history') }}" class="space-y-2.5">
                    @if ($filters['product'] > 0)
                        <input type="hidden" name="product" value="{{ $filters['product'] }}">
                    @endif

                    <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-12 lg:items-center">
                        <div class="min-w-0 lg:col-span-5">
                            <label for="history-search" class="sr-only">Cari riwayat</label>
                            <div class="relative">
                                <i data-lucide="search" class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-ink-400" aria-hidden="true"></i>
                                <input id="history-search" type="search" name="q" value="{{ $filters['q'] }}" placeholder="Cari no. transaksi, referensi, produk" class="input pl-9">
                            </div>
                        </div>
                        <div class="min-w-0 lg:col-span-2">
                            <label for="history-variation" class="sr-only">Produk</label>
                            <select id="history-variation" name="variation" onchange="this.form.submit()" class="input min-w-0">
                                <option value="0">Semua Produk</option>
                                @foreach ($variationOptions as $option)
                                    <option value="{{ $option['id'] }}" @selected((int) $filters['variation'] === (int) $option['id'])>{{ $option['label'] }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="min-w-0 lg:col-span-2">
                            <label for="history-type" class="sr-only">Arah transaksi</label>
                            <select id="history-type" name="type" onchange="this.form.submit()" class="input min-w-0">
                                <option value="">Semua Arah</option>
                                <option value="in" @selected($filters['type'] === 'in')>Barang Masuk</option>
                                <option value="out" @selected($filters['type'] === 'out')>Barang Keluar</option>
                            </select>
                        </div>
                        <div class="min-w-0 lg:col-span-2">
                            <label for="history-category" class="sr-only">Kategori transaksi</label>
                            <select id="history-category" name="category" onchange="this.form.submit()" class="input min-w-0">
                                <option value="">Semua Kategori</option>
                                @foreach ($categoryLabels as $value => $label)
                                    <option value="{{ $value }}" @selected($filters['category'] === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="min-w-0 lg:col-span-1">
                            <label for="history-sort" class="sr-only">Urutan</label>
                            <select id="history-sort" name="sort" onchange="this.form.submit()" class="input min-w-0">
                                <option value="desc" @selected($filters['sort'] === 'desc')>Terbaru</option>
                                <option value="asc" @selected($filters['sort'] === 'asc')>Terlama</option>
                            </select>
                        </div>
                    </div>

                    <details class="rounded-lg border border-ink-100 bg-ink-50/50 px-3 py-2" @if ($filters['supplier'] !== '' || $filters['channel'] !== '' || $filters['user'] > 0 || $filters['status'] !== '' || $filters['date_from'] !== null || $filters['date_to'] !== null) open @endif>
                        <summary class="flex cursor-pointer flex-wrap items-center justify-between gap-2 text-[11px] font-semibold text-ink-600">
                            <span>Filter lanjutan: supplier, kanal, pengguna, status, periode</span>
                            @if ($filtered)
                                <a href="{{ route('stock.history') }}" class="text-ink-500 hover:text-ink-800" onclick="event.stopPropagation()">Reset filter</a>
                            @endif
                        </summary>
                        <div class="mt-2 grid gap-2 sm:grid-cols-2 lg:grid-cols-6">
                            <select name="supplier" class="input min-w-0">
                                <option value="">Semua Supplier</option>
                                @foreach ($supplierOptions as $supplier)
                                    <option value="{{ $supplier }}" @selected($filters['supplier'] === $supplier)>{{ $supplier }}</option>
                                @endforeach
                            </select>
                            <select name="channel" class="input min-w-0">
                                <option value="">Semua Kanal</option>
                                @foreach ($channelOptions as $channel)
                                    <option value="{{ $channel }}" @selected($filters['channel'] === $channel)>{{ $channel }}</option>
                                @endforeach
                            </select>
                            <select name="user" class="input min-w-0">
                                <option value="0">Semua Pengguna</option>
                                @foreach ($userOptions as $userOption)
                                    <option value="{{ $userOption->id }}" @selected($filters['user'] === (int) $userOption->id)>{{ $userOption->name }}</option>
                                @endforeach
                            </select>
                            <select name="status" class="input min-w-0">
                                <option value="">Semua Status</option>
                                @foreach ($statusLabels as $value => $label)
                                    <option value="{{ $value }}" @selected($filters['status'] === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                            <input type="date" name="date_from" value="{{ $filters['date_from'] }}" max="{{ now()->toDateString() }}" class="input min-w-0" title="Tanggal mulai">
                            <input type="date" name="date_to" value="{{ $filters['date_to'] }}" max="{{ now()->toDateString() }}" class="input min-w-0" title="Tanggal akhir">
                        </div>
                        <div class="mt-2 flex justify-end">
                            <button type="submit" class="btn btn-secondary btn-sm">Terapkan Filter</button>
                        </div>
                    </details>
                </form>
            </div>

            @if ($movements->isEmpty())
                <x-ui.empty
                    icon="history"
                    :title="$filtered ? 'Transaksi tidak ditemukan' : 'Belum ada transaksi'"
                    :description="$filtered ? 'Ubah kata kunci, tanggal, atau filter yang digunakan.' : 'Transaksi barang masuk dan keluar akan tampil di sini.'"
                >
                    <x-slot:action>
                        @if ($filtered)
                            <a href="{{ route('stock.history') }}" class="btn btn-secondary btn-sm">Atur ulang filter</a>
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
                    <table class="table w-full min-w-[920px]">
                        <thead class="sticky top-0 z-10 bg-ink-50/90 backdrop-blur-sm">
                            <tr>
                                <th scope="col">Tanggal</th>
                                <th scope="col">Transaksi / Referensi</th>
                                <th scope="col">Produk</th>
                                <th scope="col">Jenis</th>
                                <th scope="col" class="text-right">Jumlah</th>
                                <th scope="col" class="text-right">Perubahan Stok</th>
                                <th scope="col" class="text-right">Nilai</th>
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
                                <tr class="transition-colors hover:bg-ink-50/60 {{ $row['status'] === 'cancelled' ? 'bg-red-50/30' : ($row['status'] === 'corrected' ? 'bg-amber-50/20' : '') }}">
                                    <td class="text-xs text-ink-600">
                                        <p class="font-semibold text-ink-700">{{ optional($movement->occurred_at)->format('d/m/Y') ?? '—' }}</p>
                                        <p class="mt-0.5 text-[10px] text-ink-400">{{ optional($movement->created_at)->format('H:i') }}</p>
                                    </td>
                                    <td class="text-xs">
                                        <div class="flex items-center gap-1.5">
                                            <span class="mono truncate text-[12px] font-semibold text-ink-800">{{ $movement->transaction_no ?: 'STK-'.str_pad((string) $movement->id, 6, '0', STR_PAD_LEFT) }}</span>
                                            @if ($row['hasDocumentation'])
                                                <span class="inline-flex shrink-0 items-center gap-0.5 rounded-md bg-ink-100 px-1 py-0.5 text-[10px] font-semibold text-ink-500" title="{{ $row['attachmentCount'] }} lampiran">
                                                    <i data-lucide="paperclip" class="h-3 w-3" aria-hidden="true"></i>{{ $row['attachmentCount'] }}
                                                </span>
                                            @endif
                                        </div>
                                        <p class="mt-0.5 max-w-[170px] truncate text-[11px] text-ink-500" title="{{ $movement->reference_no }}">{{ $movement->reference_no ?: '—' }}</p>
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
                                                <p class="max-w-[220px] truncate text-[11px] text-ink-500">{{ $variation?->isDefault() ? 'Utama' : ($variation?->name ?: 'Varian') }} &middot; {{ $variation?->sku ?: ($product?->sku ?: ($product?->external_item_id ?: '—')) }}</p>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <x-ui.badge :tone="$isIn ? 'success' : 'info'" :icon="$isIn ? 'arrow-down-to-line' : 'arrow-up-from-line'">
                                            {{ $isIn ? 'Masuk' : 'Keluar' }}
                                        </x-ui.badge>
                                        <div class="mt-1 flex items-center gap-1.5">
                                            <p class="max-w-[135px] truncate text-[11px] text-ink-500" title="{{ $row['categoryLabel'] }}">{{ $row['categoryLabel'] }}</p>
                                            <span class="inline-flex shrink-0 rounded-full px-1.5 py-0.5 text-[9px] font-bold {{ $row['status'] === 'cancelled' ? 'bg-red-50 text-red-700' : ($row['status'] === 'corrected' ? 'bg-amber-50 text-amber-700' : 'bg-emerald-50 text-emerald-700') }}">{{ $row['statusLabel'] }}</span>
                                        </div>
                                    </td>
                                    <td class="text-right text-xs font-bold {{ $isIn ? 'text-emerald-700' : 'text-sky-700' }}">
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
                                    <td class="text-right text-xs">
                                        <p class="font-semibold text-ink-800">{{ $fmt($row['amount']) }}</p>
                                        <p class="mt-0.5 text-[10px] text-ink-400">@ {{ $fmt($row['unitValue']) }}</p>
                                    </td>
                                    <td class="text-right">
                                        <a href="{{ route('stock.movements.show', $movement->id) }}" class="btn btn-secondary btn-icon" title="Lihat Detail" aria-label="Lihat Detail {{ $movement->transaction_no }}">
                                            <i data-lucide="eye" class="h-4 w-4" aria-hidden="true"></i>
                                        </a>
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
                        <article class="flex gap-3 px-4 py-3">
                            @if ($row['image'])
                                <img src="{{ $row['image'] }}" alt="{{ $product?->name ?? 'Produk' }}" loading="lazy" class="h-10 w-10 shrink-0 rounded-lg border border-ink-100 object-cover" referrerpolicy="no-referrer">
                            @else
                                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg border border-ink-100 bg-ink-50 text-ink-400">
                                    <i data-lucide="package" class="h-4 w-4" aria-hidden="true"></i>
                                </span>
                            @endif
                            <div class="min-w-0 flex-1">
                                <div class="flex items-start justify-between gap-2">
                                    <div class="min-w-0">
                                        <p class="truncate text-[13px] font-bold text-ink-900">{{ $product?->name ?? 'Produk' }}</p>
                                        <p class="truncate text-[11px] text-ink-500">{{ $variation?->isDefault() ? 'Utama' : ($variation?->name ?: 'Varian') }} &middot; {{ $variation?->sku ?: ($product?->sku ?: '—') }}</p>
                                    </div>
                                    <a href="{{ route('stock.movements.show', $movement->id) }}" class="btn btn-secondary btn-icon shrink-0" title="Lihat Detail" aria-label="Lihat Detail {{ $movement->transaction_no }}">
                                        <i data-lucide="eye" class="h-4 w-4" aria-hidden="true"></i>
                                    </a>
                                </div>

                                <div class="mt-1.5 flex flex-wrap items-center gap-x-2 gap-y-1 text-[10px] text-ink-500">
                                    <span>{{ optional($movement->occurred_at)->format('d/m/Y') ?? '—' }}</span>
                                    <x-ui.badge :tone="$isIn ? 'success' : 'info'">
                                        {{ $isIn ? 'Masuk' : 'Keluar' }}
                                    </x-ui.badge>
                                    <span class="truncate">{{ $row['categoryLabel'] }}</span>
                                    <span class="inline-flex shrink-0 rounded-full px-1.5 py-0.5 text-[9px] font-bold {{ $row['status'] === 'cancelled' ? 'bg-red-50 text-red-700' : ($row['status'] === 'corrected' ? 'bg-amber-50 text-amber-700' : 'bg-emerald-50 text-emerald-700') }}">{{ $row['statusLabel'] }}</span>
                                    @if ($row['hasDocumentation'])
                                        <span class="inline-flex items-center gap-0.5 font-semibold text-ink-500"><i data-lucide="paperclip" class="h-3 w-3" aria-hidden="true"></i>{{ $row['attachmentCount'] }}</span>
                                    @endif
                                </div>

                                <div class="mt-2 flex items-center justify-between gap-3 border-t border-ink-100 pt-2 tabular-nums">
                                    <div class="flex items-center gap-3 text-[11px]">
                                        <span class="font-bold {{ $isIn ? 'text-emerald-700' : 'text-sky-700' }}">{{ $isIn ? '+' : '-' }}{{ $num($row['qty']) }}</span>
                                        <span class="text-ink-500">
                                            @if ($row['hasSnapshot'])
                                                {{ $num($movement->stock_before) }} <i data-lucide="arrow-right" class="mx-0.5 inline h-2.5 w-2.5 text-ink-400" aria-hidden="true"></i> <span class="font-semibold text-ink-700">{{ $num($movement->stock_after) }}</span>
                                            @else
                                                —
                                            @endif
                                        </span>
                                    </div>
                                    <span class="text-right text-[11px] font-semibold text-ink-800">{{ $fmt($row['amount']) }}</span>
                                </div>
                            </div>
                        </article>
                    @endforeach
                </div>

                @if ($movements->hasPages())
                    <div class="border-t border-ink-100 px-4 py-3 sm:px-5">{{ $movements->links() }}</div>
                @endif
            @endif
        </section>
    </div>
@endsection
