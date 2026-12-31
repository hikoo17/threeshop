@extends('layouts.app')

@section('title', 'Riwayat Stok')
@section('subtitle', 'Riwayat pergerakan barang masuk dan keluar')

@php
    $fmt = fn ($value) => 'Rp' . number_format((float) $value, 0, ',', '.');
    $num = fn ($value) => number_format((int) $value, 0, ',', '.');
    $exportQuery = request()->query();

    $queryBase = array_filter([
        'q' => $filters['q'] ?: null,
        'product' => $filters['product'] > 0 ? $filters['product'] : null,
        'variation' => (int) $filters['variation'] > 0 ? $filters['variation'] : null,
        'category' => $filters['category'] ?: null,
        'supplier' => $filters['supplier'] ?: null,
        'channel' => $filters['channel'] ?: null,
        'user' => (int) $filters['user'] > 0 ? $filters['user'] : null,
        'status' => $filters['status'] ?: null,
        'date_from' => $filters['date_from'] ?: null,
        'date_to' => $filters['date_to'] ?: null,
        'sort' => $filters['sort'] !== 'desc' ? $filters['sort'] : null,
    ]);

    $hasAdvancedFilter = filled($filters['supplier'])
        || filled($filters['channel'])
        || (int) $filters['user'] > 0
        || filled($filters['status'])
        || filled($filters['date_from'])
        || filled($filters['date_to']);

    $advancedFilterCount = collect([
        $filters['supplier'],
        $filters['channel'],
        (int) $filters['user'] > 0 ? $filters['user'] : null,
        $filters['status'],
        $filters['date_from'],
        $filters['date_to'],
    ])->filter()->count();

    $summaryCards = [
        [
            'label' => 'Total Transaksi',
            'value' => $num($summary['count']),
            'icon' => 'history',
            'tone' => 'bg-forest-50 text-forest-700 ring-forest-600/10',
            'valueClass' => 'text-ink-900',
        ],
        [
            'label' => 'Barang Masuk',
            'value' => '+' . $num($summary['in_qty']),
            'icon' => 'arrow-down-to-line',
            'tone' => 'bg-emerald-50 text-emerald-700 ring-emerald-600/10',
            'valueClass' => 'text-emerald-700',
        ],
        [
            'label' => 'Barang Keluar',
            'value' => '-' . $num($summary['out_qty']),
            'icon' => 'arrow-up-from-line',
            'tone' => 'bg-sky-50 text-sky-700 ring-sky-600/10',
            'valueClass' => 'text-sky-700',
        ],
    ];

    $statusTone = fn (string $status) => match ($status) {
        'cancelled' => 'danger',
        'corrected' => 'warning',
        default => 'success',
    };
@endphp

@section('content')
    <div class="space-y-4">
        {{-- Ringkasan 3 metrik inti --}}
        <section class="grid gap-3 sm:grid-cols-3" aria-label="Ringkasan riwayat stok">
            @foreach ($summaryCards as $card)
                <div class="card flex items-center gap-3 p-3.5">
                    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl ring-1 ring-inset {{ $card['tone'] }}">
                        <i data-lucide="{{ $card['icon'] }}" class="h-4.5 w-4.5" aria-hidden="true"></i>
                    </span>
                    <div class="min-w-0">
                        <p class="text-[10px] font-semibold uppercase tracking-[0.14em] text-ink-400">{{ $card['label'] }}</p>
                        <p class="mt-0.5 text-xl font-extrabold tracking-tight tabular-nums {{ $card['valueClass'] }}">{{ $card['value'] }}</p>
                    </div>
                </div>
            @endforeach
        </section>

        {{-- Filter & daftar riwayat --}}
        <section class="card overflow-hidden">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-ink-100 px-4 py-3 sm:px-5">
                <div>
                    <h2 class="section-title">Pergerakan Stok</h2>
                    <p class="section-subtitle">{{ $num($movements->total()) }} transaksi ditampilkan</p>
                </div>
                <div class="flex flex-wrap items-center gap-1.5">
                    <a href="{{ route('stock.in') }}" class="btn btn-stock-in btn-sm">
                        <i data-lucide="arrow-down-to-line" class="h-3.5 w-3.5" aria-hidden="true"></i>
                        Barang Masuk
                    </a>
                    <a href="{{ route('stock.out') }}" class="btn btn-stock-out btn-sm">
                        <i data-lucide="arrow-up-from-line" class="h-3.5 w-3.5" aria-hidden="true"></i>
                        Barang Keluar
                    </a>
                    <a href="{{ route('stock.history.export', $exportQuery) }}" class="btn btn-sm inline-flex items-center gap-1.5 bg-teal-600 text-white shadow-sm hover:bg-teal-700 focus-visible:ring-teal-500" title="Ekspor data ke CSV">
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="h-3.5 w-3.5 shrink-0" aria-hidden="true">
                            <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                            <path d="M14 2v6h6"/>
                            <path d="M8 13h2"/>
                            <path d="M14 13h2"/>
                            <path d="M8 17h2"/>
                            <path d="M14 17h2"/>
                        </svg>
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
                    @if ($filters['type'])
                        <input type="hidden" name="type" value="{{ $filters['type'] }}">
                    @endif

                    <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-12 lg:items-center">
                        <div class="lg:col-span-4">
                            <label for="history-search" class="sr-only">Cari riwayat</label>
                            <div class="relative">
                                <i data-lucide="search" class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-ink-400" aria-hidden="true"></i>
                                <input
                                    id="history-search"
                                    type="search"
                                    name="q"
                                    value="{{ $filters['q'] }}"
                                    placeholder="Cari no. transaksi, referensi, atau produk"
                                    class="input pl-9"
                                >
                            </div>
                        </div>
                        <div class="lg:col-span-3">
                            <label for="history-variation" class="sr-only">Produk</label>
                            <select id="history-variation" name="variation" onchange="this.form.submit()" class="input">
                                <option value="0">Semua Produk</option>
                                @foreach ($variationOptions as $option)
                                    <option value="{{ $option['id'] }}" @selected((int) $filters['variation'] === (int) $option['id'])>{{ $option['label'] }}</option>
                                @endforeach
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
                        <div class="lg:col-span-2">
                            <label for="history-sort" class="sr-only">Urutan</label>
                            <select id="history-sort" name="sort" onchange="this.form.submit()" class="input">
                                <option value="desc" @selected($filters['sort'] === 'desc')>Terbaru</option>
                                <option value="asc" @selected($filters['sort'] === 'asc')>Terlama</option>
                            </select>
                        </div>
                        <div class="flex items-center justify-end lg:col-span-1">
                            @if ($filtered)
                                <a href="{{ route('stock.history') }}" class="btn btn-ghost btn-icon" title="Atur ulang filter" aria-label="Atur ulang filter">
                                    <i data-lucide="rotate-ccw" class="h-4 w-4" aria-hidden="true"></i>
                                </a>
                            @endif
                        </div>
                    </div>

                    {{-- Filter lanjutan --}}
                    <details class="group rounded-lg border border-ink-200/70 bg-ink-50/40" @if ($hasAdvancedFilter) open @endif>
                        <summary class="flex cursor-pointer list-none items-center justify-between gap-2 px-3 py-2 text-[11px] font-semibold text-ink-600 select-none hover:text-ink-900 [&::-webkit-details-marker]:hidden">
                            <span class="flex items-center gap-1.5">
                                <span>Filter Lanjutan</span>
                                @if ($advancedFilterCount > 0)
                                    <span class="inline-flex h-4 min-w-4 items-center justify-center rounded-full bg-forest-600 px-1 text-[10px] font-bold text-white">
                                        {{ $advancedFilterCount }}
                                    </span>
                                @endif
                            </span>
                            <i data-lucide="chevron-down" class="h-3.5 w-3.5 text-ink-400 transition-transform duration-200 group-open:rotate-180" aria-hidden="true"></i>
                        </summary>

                        <div class="border-t border-ink-100 bg-white p-3">
                            <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-6">
                                <div>
                                    <label class="mb-1 block text-[10px] font-semibold uppercase tracking-[0.1em] text-ink-400">Supplier</label>
                                    <select name="supplier" onchange="this.form.submit()" class="input">
                                        <option value="">Semua Supplier</option>
                                        @foreach ($supplierOptions as $supplier)
                                            <option value="{{ $supplier }}" @selected($filters['supplier'] === $supplier)>{{ $supplier }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div>
                                    <label class="mb-1 block text-[10px] font-semibold uppercase tracking-[0.1em] text-ink-400">Kanal</label>
                                    <select name="channel" onchange="this.form.submit()" class="input">
                                        <option value="">Semua Kanal</option>
                                        @foreach ($channelOptions as $channel)
                                            <option value="{{ $channel }}" @selected($filters['channel'] === $channel)>{{ $channel }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div>
                                    <label class="mb-1 block text-[10px] font-semibold uppercase tracking-[0.1em] text-ink-400">Pengguna</label>
                                    <select name="user" onchange="this.form.submit()" class="input">
                                        <option value="0">Semua Pengguna</option>
                                        @foreach ($userOptions as $userOption)
                                            <option value="{{ $userOption->id }}" @selected($filters['user'] === (int) $userOption->id)>{{ $userOption->name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div>
                                    <label class="mb-1 block text-[10px] font-semibold uppercase tracking-[0.1em] text-ink-400">Status</label>
                                    <select name="status" onchange="this.form.submit()" class="input">
                                        <option value="">Semua Status</option>
                                        @foreach ($statusLabels as $value => $label)
                                            <option value="{{ $value }}" @selected($filters['status'] === $value)>{{ $label }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div>
                                    <label class="mb-1 block text-[10px] font-semibold uppercase tracking-[0.1em] text-ink-400">Dari Tanggal</label>
                                    <input type="date" name="date_from" value="{{ $filters['date_from'] }}" max="{{ now()->toDateString() }}" onchange="this.form.submit()" class="input">
                                </div>
                                <div>
                                    <label class="mb-1 block text-[10px] font-semibold uppercase tracking-[0.1em] text-ink-400">Sampai Tanggal</label>
                                    <input type="date" name="date_to" value="{{ $filters['date_to'] }}" max="{{ now()->toDateString() }}" onchange="this.form.submit()" class="input">
                                </div>
                            </div>
                        </div>
                    </details>

                    {{-- Chip arah transaksi (selaras dengan chip status di halaman Stok) --}}
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="flex flex-wrap items-center gap-1.5">
                            @foreach (['' => 'Semua', 'in' => 'Barang Masuk', 'out' => 'Barang Keluar'] as $typeValue => $typeLabel)
                                <a href="{{ route('stock.history', array_filter(['type' => $typeValue ?: null] + $queryBase)) }}"
                                   class="rounded-md px-2.5 py-1 text-[11px] font-semibold transition {{ $filters['type'] === $typeValue ? 'bg-forest-600 text-white' : 'bg-ink-100 text-ink-600 hover:bg-ink-200' }}">
                                    {{ $typeLabel }}
                                </a>
                            @endforeach
                        </div>
                    </div>
                </form>
            </div>

            @if ($movements->isEmpty())
                <x-ui.empty
                    icon="history"
                    :title="$filtered ? 'Transaksi tidak ditemukan' : 'Belum ada transaksi'"
                    :description="$filtered ? 'Coba ubah kata kunci, rentang tanggal, atau filter yang digunakan.' : 'Transaksi barang masuk dan keluar akan tampil di sini.'"
                >
                    <x-slot:action>
                        @if ($filtered)
                            <a href="{{ route('stock.history') }}" class="btn btn-secondary btn-sm">Atur ulang filter</a>
                        @endif
                    </x-slot:action>
                </x-ui.empty>
            @else
                @php
                    $rows = $movements->map(function ($movement) {
                        $isIn = $movement->type === 'in';
                        $variation = $movement->variation;
                        $product = $movement->product;
                        $qty = (int) $movement->quantity;
                        $isSale = in_array($movement->transaction_category, ['sale_manual', 'marketplace_order'], true);

                        $unitValue = $isIn
                            ? (float) ($movement->unit_cost ?: $variation?->cost_price ?: 0)
                            : ($isSale
                                ? (float) ($movement->unit_price ?: $variation?->price ?: 0)
                                : (float) ($movement->unit_cost ?: $variation?->cost_price ?: 0));

                        $amount = (float) $movement->total_amount;
                        if ($amount <= 0) {
                            $amount = $qty * $unitValue;
                        }

                        $hasSnapshot = ! ((int) $movement->stock_before === 0 && (int) $movement->stock_after === 0 && $movement->metadata === null);
                        $attachmentsCount = (int) ($movement->attachments_count ?? 0);
                        $attachmentCount = $attachmentsCount + ($movement->attachment_path && $attachmentsCount === 0 ? 1 : 0);

                        return [
                            'movement' => $movement,
                            'isIn' => $isIn,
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
                            'attachmentCount' => $attachmentCount,
                            'txNo' => $movement->transaction_no ?: 'STK-' . str_pad((string) $movement->id, 6, '0', STR_PAD_LEFT),
                            'variantLabel' => $variation?->isDefault() ? 'Utama' : ($variation?->name ?: 'Varian'),
                            'skuLabel' => $variation?->sku ?: ($product?->sku ?: ($product?->external_item_id ?: '—')),
                        ];
                    });
                @endphp

                {{-- Tampilan desktop --}}
                <div class="hidden overflow-x-auto md:block">
                    <table class="table w-full min-w-[920px]">
                        <thead class="sticky top-0 z-10 bg-ink-50/90 backdrop-blur-sm">
                            <tr>
                                <th scope="col" class="w-[100px]">Tanggal</th>
                                <th scope="col">Transaksi</th>
                                <th scope="col">Produk</th>
                                <th scope="col">Status</th>
                                <th scope="col" class="text-right">Jumlah</th>
                                <th scope="col" class="text-right">Perubahan Stok</th>
                                <th scope="col" class="text-right">Nilai</th>
                                <th scope="col" class="w-[60px] text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-ink-100 bg-white tabular-nums">
                            @foreach ($rows as $row)
                                @php
                                    $movement = $row['movement'];
                                    $isIn = $row['isIn'];
                                    $rowTint = match ($row['status']) {
                                        'cancelled' => 'bg-red-50/20 shadow-[inset_3px_0_0_#ef4444]',
                                        'corrected' => 'bg-amber-50/20 shadow-[inset_3px_0_0_#f59e0b]',
                                        default => '',
                                    };
                                @endphp
                                <tr class="transition-colors hover:bg-ink-50/60 {{ $rowTint }}">
                                    <td class="whitespace-nowrap text-xs">
                                        <p class="font-semibold text-ink-900">{{ optional($movement->occurred_at)->format('d/m/Y') ?? '—' }}</p>
                                        <p class="text-[11px] text-ink-500">{{ optional($movement->created_at)->format('H:i') }}</p>
                                    </td>
                                    <td class="text-xs">
                                        <div class="flex items-center gap-1.5">
                                            <span class="mono truncate font-semibold text-ink-900">{{ $row['txNo'] }}</span>
                                            @if ($row['attachmentCount'] > 0)
                                                <span class="inline-flex shrink-0 items-center gap-0.5 rounded-md bg-ink-100 px-1.5 py-0.5 text-[10px] font-semibold text-ink-600" title="{{ $row['attachmentCount'] }} lampiran">
                                                    <i data-lucide="paperclip" class="h-3 w-3" aria-hidden="true"></i>{{ $row['attachmentCount'] }}
                                                </span>
                                            @endif
                                        </div>
                                        <p class="max-w-[180px] truncate text-[11px] text-ink-500" title="{{ $movement->reference_no }}">{{ $movement->reference_no ?: '—' }}</p>
                                    </td>
                                    <td>
                                        <div class="flex items-center gap-2.5">
                                            @if ($row['image'])
                                                <img src="{{ $row['image'] }}" alt="{{ $row['product']?->name ?? 'Produk' }}" loading="lazy" class="h-9 w-9 shrink-0 rounded-lg border border-ink-100 object-cover" referrerpolicy="no-referrer">
                                            @else
                                                <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg border border-ink-100 bg-ink-50 text-ink-400">
                                                    <i data-lucide="package" class="h-4 w-4" aria-hidden="true"></i>
                                                </span>
                                            @endif
                                            <div class="min-w-0">
                                                @if ($row['product']?->id)
                                                    <a href="{{ route('products.show', $row['product']->id) }}" class="block max-w-[220px] truncate text-[13px] font-semibold text-ink-900 transition hover:text-forest-700 hover:underline" title="{{ $row['product']->name }}">{{ $row['product']->name }}</a>
                                                @else
                                                    <p class="max-w-[220px] truncate text-[13px] font-semibold text-ink-900">{{ $row['product']?->name ?? 'Produk' }}</p>
                                                @endif
                                                <p class="max-w-[220px] truncate text-[11px] text-ink-500">{{ $row['variantLabel'] }} &middot; {{ $row['skuLabel'] }}</p>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <div class="flex flex-wrap items-center gap-1.5">
                                            <x-ui.badge :tone="$isIn ? 'success' : 'info'" :icon="$isIn ? 'arrow-down-to-line' : 'arrow-up-from-line'">
                                                {{ $isIn ? 'Masuk' : 'Keluar' }}
                                            </x-ui.badge>
                                            <x-ui.badge :tone="$statusTone($row['status'])">{{ $row['statusLabel'] }}</x-ui.badge>
                                        </div>
                                        <p class="mt-0.5 max-w-[160px] truncate text-[11px] text-ink-500" title="{{ $row['categoryLabel'] }}">{{ $row['categoryLabel'] }}</p>
                                    </td>
                                    <td class="whitespace-nowrap text-right">
                                        <span class="text-sm font-extrabold {{ $isIn ? 'text-emerald-700' : 'text-sky-700' }}">{{ $isIn ? '+' : '-' }}{{ $num($row['qty']) }}</span>
                                    </td>
                                    <td class="whitespace-nowrap text-right text-xs text-ink-600">
                                        @if ($row['hasSnapshot'])
                                            <span>{{ $num($movement->stock_before) }}</span>
                                            <i data-lucide="arrow-right" class="mx-1 inline h-3 w-3 text-ink-300" aria-hidden="true"></i>
                                            <span class="font-semibold text-ink-900">{{ $num($movement->stock_after) }}</span>
                                        @else
                                            <span class="text-ink-400">—</span>
                                        @endif
                                    </td>
                                    <td class="whitespace-nowrap text-right text-xs">
                                        <p class="font-semibold text-ink-900">{{ $fmt($row['amount']) }}</p>
                                        <p class="text-[11px] text-ink-500">@ {{ $fmt($row['unitValue']) }}</p>
                                    </td>
                                    <td class="text-right">
                                        <a href="{{ route('stock.movements.show', $movement->id) }}" class="btn btn-ghost btn-icon" title="Lihat detail" aria-label="Lihat detail {{ $row['txNo'] }}">
                                            <i data-lucide="eye" class="h-3.5 w-3.5" aria-hidden="true"></i>
                                        </a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                {{-- Tampilan mobile --}}
                <div class="divide-y divide-ink-100 md:hidden">
                    @foreach ($rows as $row)
                        @php
                            $movement = $row['movement'];
                            $isIn = $row['isIn'];
                            $cardTint = match ($row['status']) {
                                'cancelled' => 'bg-red-50/20 border-l-2 border-l-red-500',
                                'corrected' => 'bg-amber-50/20 border-l-2 border-l-amber-500',
                                default => '',
                            };
                        @endphp
                        <div class="space-y-2 px-4 py-3 {{ $cardTint }}">
                            <div class="flex items-start justify-between gap-2">
                                <div class="flex min-w-0 items-center gap-2.5">
                                    @if ($row['image'])
                                        <img src="{{ $row['image'] }}" alt="{{ $row['product']?->name ?? 'Produk' }}" loading="lazy" class="h-9 w-9 shrink-0 rounded-lg border border-ink-100 object-cover" referrerpolicy="no-referrer">
                                    @else
                                        <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg border border-ink-100 bg-ink-50 text-ink-400">
                                            <i data-lucide="package" class="h-4 w-4" aria-hidden="true"></i>
                                        </span>
                                    @endif
                                    <div class="min-w-0">
                                        @if ($row['product']?->id)
                                            <a href="{{ route('products.show', $row['product']->id) }}" class="block truncate text-[13px] font-semibold text-ink-900 transition hover:text-forest-700 hover:underline">{{ $row['product']->name }}</a>
                                        @else
                                            <p class="truncate text-[13px] font-semibold text-ink-900">{{ $row['product']?->name ?? 'Produk' }}</p>
                                        @endif
                                        <p class="truncate text-[11px] text-ink-500">{{ $row['variantLabel'] }} &middot; {{ $row['skuLabel'] }}</p>
                                    </div>
                                </div>
                                <x-ui.badge :tone="$isIn ? 'success' : 'info'">{{ $isIn ? 'Masuk' : 'Keluar' }}</x-ui.badge>
                            </div>

                            <div class="grid grid-cols-3 gap-2 rounded-lg bg-ink-50 px-3 py-2 text-center tabular-nums">
                                <div>
                                    <p class="text-[10px] text-ink-500">Jumlah</p>
                                    <p class="text-sm font-extrabold {{ $isIn ? 'text-emerald-700' : 'text-sky-700' }}">{{ $isIn ? '+' : '-' }}{{ $num($row['qty']) }}</p>
                                </div>
                                <div>
                                    <p class="text-[10px] text-ink-500">Stok</p>
                                    <p class="text-sm font-semibold text-ink-800">
                                        @if ($row['hasSnapshot'])
                                            {{ $num($movement->stock_before) }} &rarr; {{ $num($movement->stock_after) }}
                                        @else
                                            —
                                        @endif
                                    </p>
                                </div>
                                <div>
                                    <p class="text-[10px] text-ink-500">Nilai</p>
                                    <p class="truncate text-sm font-semibold text-ink-900">{{ $fmt($row['amount']) }}</p>
                                </div>
                            </div>

                            <div class="flex flex-wrap items-center justify-between gap-2 text-[11px] text-ink-500">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <span class="font-medium text-ink-700">{{ optional($movement->occurred_at)->format('d/m/Y') ?? '—' }}</span>
                                    <span>&middot; {{ $row['txNo'] }}</span>
                                    <x-ui.badge :tone="$statusTone($row['status'])">{{ $row['statusLabel'] }}</x-ui.badge>
                                    @if ($row['attachmentCount'] > 0)
                                        <span class="inline-flex items-center gap-0.5 font-semibold text-ink-600">
                                            <i data-lucide="paperclip" class="h-3 w-3" aria-hidden="true"></i>{{ $row['attachmentCount'] }}
                                        </span>
                                    @endif
                                </div>
                                <a href="{{ route('stock.movements.show', $movement->id) }}" class="btn btn-secondary btn-sm">Lihat Detail</a>
                            </div>
                        </div>
                    @endforeach
                </div>

                @if ($movements->hasPages())
                    <div class="border-t border-ink-100 px-4 py-3 sm:px-5">
                        {{ $movements->links() }}
                    </div>
                @endif
            @endif
        </section>
    </div>
@endsection
