@extends('layouts.app')

@section('title', 'Stok')
@section('subtitle', 'Pantau stok utama, stok minimum, dan pergerakan persediaan')

@php
    $fmt = fn ($value) => 'Rp' . number_format((float) $value, 0, ',', '.');
    $num = fn ($value) => number_format((int) $value, 0, ',', '.');
    $defaultVariationId = (string) ($variationOptions->first()['id'] ?? '');
    $queryBase = array_filter([
        'q' => $filters['q'] ?: null,
        'shop' => $selectedShop?->id,
        'sort' => $filters['sort'] !== 'stock_asc' ? $filters['sort'] : null,
    ]);
    $summaryCards = [
        ['label' => 'Total SKU / Varian', 'value' => $num($summary['total_sku']), 'icon' => 'package', 'tone' => 'bg-forest-50 text-forest-700 ring-forest-600/10', 'valueClass' => 'text-ink-900'],
        ['label' => 'Stok Aman', 'value' => $num($summary['aman']), 'icon' => 'circle-check', 'tone' => 'bg-emerald-50 text-emerald-700 ring-emerald-600/10', 'valueClass' => 'text-emerald-700'],
        ['label' => 'Stok Menipis', 'value' => $num($summary['menipis']), 'icon' => 'triangle-alert', 'tone' => 'bg-amber-50 text-amber-700 ring-amber-600/10', 'valueClass' => 'text-amber-700'],
        ['label' => 'Stok Habis', 'value' => $num($summary['habis']), 'icon' => 'circle-slash', 'tone' => 'bg-red-50 text-red-700 ring-red-600/10', 'valueClass' => 'text-red-700'],
    ];
@endphp

@section('content')
    <div
        class="space-y-4"
        x-data="stockPage({
            variationPreviews: @js($variationPreviews),
            costVariationId: '{{ $defaultVariationId }}',
            poVariationId: '{{ $defaultVariationId }}',
            minVariationId: '{{ $defaultVariationId }}',
        })"
    >
        @if ($shopIds === [])
            <x-ui.alert tone="warning">
                Belum ada toko nyata yang terhubung. <a href="{{ route('connections.index') }}" class="font-semibold underline">Hubungkan toko</a> terlebih dahulu untuk mulai mengelola stok.
            </x-ui.alert>
        @endif

        {{-- Ringkasan 4 metrik inti --}}
        <section class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4" aria-label="Ringkasan stok">
            @foreach ($summaryCards as $card)
                <div class="card flex items-center gap-3 p-3.5">
                    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl ring-1 ring-inset {{ $card['tone'] }}">
                        <i data-lucide="{{ $card['icon'] }}" class="h-4.5 w-4.5" aria-hidden="true"></i>
                    </span>
                    <div class="min-w-0">
                        <p class="text-[10px] font-semibold uppercase tracking-[0.14em] text-ink-400">{{ $card['label'] }}</p>
                        <p class="mt-0.5 text-xl font-extrabold tracking-tight {{ $card['valueClass'] }}">{{ $card['value'] }}</p>
                    </div>
                </div>
            @endforeach
        </section>

        {{-- Stock alerts --}}
        @php
            $poAlertCount = collect($alerts)->filter(fn ($alert) => $alert['po_in_progress'] ?? false)->count();
        @endphp
        <details class="group card overflow-hidden" open aria-label="Perlu perhatian">
            <summary class="cursor-pointer list-none border-b border-ink-100 px-4 py-3 select-none [&::-webkit-details-marker]:hidden sm:px-5">
                <div class="flex flex-wrap items-start justify-between gap-2">
                    <div>
                        <h2 class="section-title">Perlu Perhatian</h2>
                        <p class="section-subtitle">{{ $num($alertsTotal) }} varian membutuhkan perhatian</p>
                    </div>
                    <div class="flex items-center gap-1.5">
                        <a href="{{ route('stock.index', array_filter(['stock_status' => 'attention'] + $queryBase)) }}" class="btn btn-secondary btn-sm" onclick="event.stopPropagation()">
                            Lihat semua
                            <i data-lucide="arrow-right" class="h-3.5 w-3.5" aria-hidden="true"></i>
                        </a>
                        <i data-lucide="chevron-down" class="h-4 w-4 text-ink-400 transition-transform duration-200 group-open:rotate-180" aria-hidden="true"></i>
                    </div>
                </div>
                <div class="mt-2 flex flex-wrap items-center gap-1.5 text-[10px] font-semibold">
                    <span class="inline-flex items-center gap-1 rounded-md bg-ink-100 px-2 py-0.5 text-ink-600">
                        Total <b class="tabular-nums text-ink-900">{{ $num($alertsTotal) }}</b>
                    </span>
                    <span class="inline-flex items-center gap-1 rounded-md bg-amber-50 px-2 py-0.5 text-amber-700">
                        Menipis <b class="tabular-nums">{{ $num($summary['menipis']) }}</b>
                    </span>
                    <span class="inline-flex items-center gap-1 rounded-md bg-red-50 px-2 py-0.5 text-red-700">
                        Habis <b class="tabular-nums">{{ $num($summary['habis']) }}</b>
                    </span>
                    @if ($poAlertCount > 0)
                        <span class="inline-flex items-center gap-1 rounded-md bg-sky-50 px-2 py-0.5 text-sky-700">
                            PO berjalan <b class="tabular-nums">{{ $num($poAlertCount) }}</b>
                        </span>
                    @endif
                </div>
            </summary>

            @if (empty($alerts))
                <div class="flex items-center gap-2.5 px-4 py-4 text-sm text-emerald-700 sm:px-5">
                    <i data-lucide="circle-check" class="h-4 w-4" aria-hidden="true"></i>
                    Semua stok dalam kondisi aman.
                </div>
            @else
                <div class="alert-scroll max-h-[340px] divide-y divide-ink-100 overflow-y-auto overscroll-contain">
                    @foreach ($alerts as $alert)
                        <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1.5 px-4 py-2.5 transition-colors hover:bg-ink-50/60 sm:px-5">
                            <div class="flex min-w-0 flex-1 items-center gap-2.5">
                                @if ($alert['image_url'])
                                    <img src="{{ $alert['image_url'] }}" alt="{{ $alert['name'] }}" loading="lazy" class="h-8 w-8 shrink-0 rounded-lg border border-ink-100 object-cover" referrerpolicy="no-referrer">
                                @else
                                    <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg border border-ink-100 bg-ink-50 text-ink-400">
                                        <i data-lucide="package" class="h-3.5 w-3.5" aria-hidden="true"></i>
                                    </span>
                                @endif
                                <div class="min-w-0">
                                    <a href="{{ $alert['product_id'] ? route('products.show', $alert['product_id']) : '#' }}" class="block max-w-[240px] truncate text-[13px] font-semibold text-ink-900 transition hover:text-forest-700 hover:underline">{{ $alert['name'] }}</a>
                                    <p class="truncate text-[11px] text-ink-500">{{ $alert['variation'] }} &middot; {{ $alert['sku'] }}</p>
                                </div>
                            </div>
                            <div class="flex flex-wrap items-center gap-x-2.5 gap-y-1 text-[11px] text-ink-500 tabular-nums">
                                <span>Stok <b class="{{ $alert['status_code'] === 'habis' ? 'text-red-700' : 'text-amber-700' }}">{{ $num($alert['stock']) }}</b></span>
                                <span>Min <b class="text-ink-900">{{ $num($alert['min_stock']) }}</b></span>
                                @if ($alert['po'] > 0)
                                    <span class="inline-flex items-center gap-1 rounded-md bg-sky-50 px-1.5 py-0.5 text-[10px] font-semibold text-sky-700">
                                        PO <b>{{ $num($alert['po']) }}</b>
                                    </span>
                                    @if ($alert['po_in_progress'])
                                        <span class="rounded-md border border-sky-200 bg-white px-1.5 py-0.5 text-[10px] font-semibold text-sky-700">PO berjalan</span>
                                    @endif
                                @endif
                                <x-ui.badge :tone="$alert['status_tone']">{{ $alert['status_label'] }}</x-ui.badge>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </details>

        {{-- Filter & daftar stok --}}
        <section class="card overflow-hidden">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-ink-100 px-4 py-3 sm:px-5">
                <div>
                    <h2 class="section-title">Daftar Stok</h2>
                    <p class="section-subtitle">{{ $num($rows->total()) }} varian ditampilkan</p>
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
                    <button type="button" class="btn btn-secondary btn-sm" @click="openCost()">
                        <i data-lucide="badge-dollar-sign" class="h-3.5 w-3.5" aria-hidden="true"></i>
                        Atur HPP
                    </button>
                    <button type="button" class="btn btn-secondary btn-sm" @click="openPo()">
                        <i data-lucide="clock" class="h-3.5 w-3.5" aria-hidden="true"></i>
                        Atur Stok PO
                    </button>
                    <button type="button" class="btn btn-secondary btn-sm" @click="openMin()">
                        <i data-lucide="settings" class="h-3.5 w-3.5" aria-hidden="true"></i>
                        Atur Stok Minimum
                    </button>
                </div>
            </div>

            <div class="border-b border-ink-100 px-4 py-3 sm:px-5">
                <form method="GET" action="{{ route('stock.index') }}" class="flex flex-wrap items-center gap-2">
                    <div class="min-w-[220px] flex-1">
                        <label for="stock-search" class="sr-only">Cari produk / SKU / kode</label>
                        <div class="relative">
                            <i data-lucide="search" class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-ink-400" aria-hidden="true"></i>
                            <input id="stock-search" type="search" name="q" value="{{ $filters['q'] }}" placeholder="Cari produk / SKU / kode" class="input pl-9">
                        </div>
                    </div>
                    <div class="w-full min-w-0 sm:w-[220px] lg:w-[250px]">
                        <label for="stock-shop" class="sr-only">Toko</label>
                        <select id="stock-shop" name="shop" onchange="this.form.submit()" class="input">
                            <option value="all" @selected(! $selectedShop)>Semua Toko</option>
                            @foreach ($contextShops as $ctxShop)
                                <option value="{{ $ctxShop->id }}" @selected($selectedShop?->id === $ctxShop->id)>{{ $ctxShop->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="w-full min-w-0 sm:w-[150px]">
                        <label for="stock-sort" class="sr-only">Urutkan</label>
                        <select id="stock-sort" name="sort" onchange="this.form.submit()" class="input">
                            <option value="stock_asc" @selected($filters['sort'] === 'stock_asc')>Stok terendah</option>
                            <option value="stock_desc" @selected($filters['sort'] === 'stock_desc')>Stok tertinggi</option>
                            <option value="name_asc" @selected($filters['sort'] === 'name_asc')>Nama produk</option>
                        </select>
                    </div>
                    <div class="flex shrink-0 items-center justify-end">
                        @if ($filtered || $selectedShop)
                            <a href="{{ route('stock.index') }}" class="btn btn-ghost btn-icon" title="Atur ulang filter" aria-label="Atur ulang filter">
                                <i data-lucide="rotate-ccw" class="h-4 w-4" aria-hidden="true"></i>
                            </a>
                        @endif
                    </div>
                </form>

                <div class="mt-2.5 flex flex-wrap items-center gap-1.5">
                    @foreach (['' => 'Semua', 'habis' => 'Habis', 'menipis' => 'Menipis', 'aman' => 'Aman'] as $statusValue => $statusLabel)
                        <a href="{{ route('stock.index', array_filter(['stock_status' => $statusValue ?: null] + $queryBase)) }}"
                           class="rounded-md px-2.5 py-1 text-[11px] font-semibold transition {{ $filters['stock_status'] === $statusValue ? 'bg-forest-600 text-white' : 'bg-ink-100 text-ink-600 hover:bg-ink-200' }}">
                            {{ $statusLabel }}
                        </a>
                    @endforeach
                </div>
            </div>

            @if ($rows->isEmpty())
                <x-ui.empty
                    icon="warehouse"
                    :title="$filtered ? 'Tidak ada data stok yang cocok' : 'Belum ada data stok'"
                    :description="$filtered ? 'Coba ubah kata kunci atau filter.' : 'Tambahkan produk terlebih dahulu untuk mulai mengelola stok.'"
                >
                    <x-slot:action>
                        @if ($filtered)
                            <a href="{{ route('stock.index') }}" class="btn btn-secondary btn-sm">Atur ulang filter</a>
                        @else
                            <a href="{{ route('products.create') }}" class="btn btn-primary btn-sm">Tambah Produk</a>
                        @endif
                    </x-slot:action>
                </x-ui.empty>
            @else
                <div class="hidden overflow-x-auto md:block">
                    <table class="table w-full min-w-[920px]">
                        <thead class="sticky top-0 z-10 bg-ink-50/90 backdrop-blur-sm">
                            <tr>
                                <th scope="col">Produk</th>
                                <th scope="col" class="text-right">Stok Utama</th>
                                <th scope="col" class="text-right">Stok Minimum</th>
                                <th scope="col" class="text-right">Stok PO</th>
                                <th scope="col">Status</th>
                                <th scope="col" class="text-right">HPP</th>
                                <th scope="col" class="text-right">Harga Jual</th>
                                <th scope="col" class="text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-ink-100 bg-white tabular-nums">
                            @foreach ($rows as $row)
                                <tr class="transition-colors hover:bg-ink-50/60">
                                    <td>
                                        <div class="flex items-center gap-2.5">
                                            @if ($row['image_url'])
                                                <img src="{{ $row['image_url'] }}" alt="{{ $row['name'] }}" loading="lazy" class="h-9 w-9 shrink-0 rounded-lg border border-ink-100 object-cover" referrerpolicy="no-referrer">
                                            @else
                                                <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg border border-ink-100 bg-ink-50 text-ink-400">
                                                    <i data-lucide="package" class="h-4 w-4" aria-hidden="true"></i>
                                                </span>
                                            @endif
                                            <div class="min-w-0">
                                                @if ($row['product_id'])
                                                    <a href="{{ route('products.show', $row['product_id']) }}" class="block max-w-[220px] truncate text-[13px] font-semibold text-ink-900 transition hover:text-forest-700 hover:underline" title="{{ $row['name'] }}">{{ $row['name'] }}</a>
                                                @else
                                                    <p class="max-w-[220px] truncate text-[13px] font-semibold text-ink-900" title="{{ $row['name'] }}">{{ $row['name'] }}</p>
                                                @endif
                                                <p class="truncate text-[11px] text-ink-500">{{ $row['variation'] }} &middot; {{ $row['sku'] }}</p>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="text-right">
                                        <span class="text-sm font-extrabold {{ $row['status_code'] === 'habis' ? 'text-red-700' : ($row['status_code'] === 'menipis' ? 'text-amber-700' : 'text-ink-900') }}">{{ $num($row['stock']) }}</span>
                                    </td>
                                    <td class="text-right text-xs text-ink-600">{{ $num($row['min_stock']) }}</td>
                                    <td class="text-right">
                                        @if ($row['po'] > 0)
                                            <span class="text-xs font-semibold text-sky-700">{{ $num($row['po']) }}</span>
                                            @if ($row['po_in_progress'])
                                                <p class="text-[10px] font-medium text-sky-600">PO dalam proses</p>
                                            @endif
                                        @else
                                            <span class="text-xs text-ink-400">—</span>
                                        @endif
                                    </td>
                                    <td><x-ui.badge :tone="$row['status_tone']">{{ $row['status_label'] }}</x-ui.badge></td>
                                    <td class="text-right text-xs text-ink-700">{{ $fmt($row['hpp']) }}</td>
                                    <td class="text-right text-xs font-semibold text-ink-900">{{ $fmt($row['price']) }}</td>
                                    <td class="text-right">
                                        <div class="flex items-center justify-end gap-0.5">
                                            <button type="button" class="btn btn-ghost btn-icon" title="Atur HPP" aria-label="Atur HPP {{ $row['name'] }}" @click="openCost({{ $row['variation_id'] }})">
                                                <i data-lucide="badge-dollar-sign" class="h-3.5 w-3.5" aria-hidden="true"></i>
                                            </button>
                                            <button type="button" class="btn btn-ghost btn-icon" title="Atur Stok PO" aria-label="Atur Stok PO {{ $row['name'] }}" @click="openPo({{ $row['variation_id'] }})">
                                                <i data-lucide="clock" class="h-3.5 w-3.5" aria-hidden="true"></i>
                                            </button>
                                            <button type="button" class="btn btn-ghost btn-icon" title="Atur stok minimum" aria-label="Atur stok minimum {{ $row['name'] }}" @click="openMin({{ $row['variation_id'] }})">
                                                <i data-lucide="settings" class="h-3.5 w-3.5" aria-hidden="true"></i>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                {{-- Tampilan mobile --}}
                <div class="divide-y divide-ink-100 md:hidden">
                    @foreach ($rows as $row)
                        <div class="space-y-2 px-4 py-3">
                            <div class="flex items-start justify-between gap-2">
                                <div class="flex min-w-0 items-center gap-2.5">
                                    @if ($row['image_url'])
                                        <img src="{{ $row['image_url'] }}" alt="{{ $row['name'] }}" class="h-9 w-9 shrink-0 rounded-lg border border-ink-100 object-cover" referrerpolicy="no-referrer">
                                    @else
                                        <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg border border-ink-100 bg-ink-50 text-ink-400">
                                            <i data-lucide="package" class="h-4 w-4" aria-hidden="true"></i>
                                        </span>
                                    @endif
                                    <div class="min-w-0">
                                        @if ($row['product_id'])
                                            <a href="{{ route('products.show', $row['product_id']) }}" class="block truncate text-[13px] font-semibold text-ink-900 transition hover:text-forest-700 hover:underline">{{ $row['name'] }}</a>
                                        @else
                                            <p class="truncate text-[13px] font-semibold text-ink-900">{{ $row['name'] }}</p>
                                        @endif
                                        <p class="truncate text-[11px] text-ink-500">{{ $row['variation'] }} &middot; {{ $row['sku'] }}</p>
                                    </div>
                                </div>
                                <x-ui.badge :tone="$row['status_tone']">{{ $row['status_label'] }}</x-ui.badge>
                            </div>
                            <div class="grid grid-cols-3 gap-2 rounded-lg bg-ink-50 px-3 py-2 text-center">
                                <div>
                                    <p class="text-[10px] text-ink-500">Stok</p>
                                    <p class="text-sm font-extrabold {{ $row['status_code'] === 'habis' ? 'text-red-700' : ($row['status_code'] === 'menipis' ? 'text-amber-700' : 'text-ink-900') }}">{{ $num($row['stock']) }}</p>
                                </div>
                                <div>
                                    <p class="text-[10px] text-ink-500">Minimum</p>
                                    <p class="text-sm font-semibold text-ink-800">{{ $num($row['min_stock']) }}</p>
                                </div>
                                <div>
                                    <p class="text-[10px] text-ink-500">Stok PO</p>
                                    <p class="text-sm font-semibold text-sky-700">{{ $num($row['po']) }}</p>
                                </div>
                            </div>
                            @if ($row['po_in_progress'])
                                <p class="text-[11px] font-medium text-sky-700">PO dalam proses, stok utama masih habis.</p>
                            @endif
                            <div class="flex items-center justify-end gap-1">
                                <button type="button" class="btn btn-secondary btn-sm" @click="openCost({{ $row['variation_id'] }})">Atur HPP</button>
                                <button type="button" class="btn btn-secondary btn-sm" @click="openPo({{ $row['variation_id'] }})">Atur PO</button>
                                <button type="button" class="btn btn-secondary btn-sm" @click="openMin({{ $row['variation_id'] }})">Atur Minimum</button>
                            </div>
                        </div>
                    @endforeach
                </div>

                @if ($rows->hasPages())
                    <div class="border-t border-ink-200/70 px-4 py-3 sm:px-5">{{ $rows->links() }}</div>
                @endif
            @endif
        </section>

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
                                <select id="cost-variation" name="variation_id" x-model="costVariationId" @change="syncCost()" required class="input">
                                    @foreach ($variationOptions as $option)
                                        <option value="{{ $option['id'] }}">{{ $option['label'] }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label for="cost-price" class="label">HPP per unit <span class="font-normal text-red-600">*</span></label>
                                <input id="cost-price" name="cost_price" x-model="costPrice" type="number" min="0" step="1" required class="input" placeholder="0">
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
                                <select id="po-variation" name="variation_id" x-model="poVariationId" @change="syncPo()" required class="input">
                                    @foreach ($variationOptions as $option)
                                        <option value="{{ $option['id'] }}">{{ $option['label'] }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label for="po-quantity" class="label">Jumlah Stok PO <span class="font-normal text-red-600">*</span></label>
                                <input id="po-quantity" name="stock_po" x-model="poStock" type="number" min="0" step="1" required class="input" placeholder="0">
                            </div>
                            <p class="text-[11px] leading-relaxed text-ink-500">Stok PO tidak dihitung sebagai stok tersedia. Status stok tetap berdasarkan stok utama.</p>
                            <div class="flex justify-end gap-2 pt-2">
                                <button type="button" class="btn btn-secondary btn-sm" @click="poModal = false">Batal</button>
                                <button type="submit" class="btn btn-primary btn-sm">Simpan PO</button>
                            </div>
                        </form>
                    </div>
                </div>

                {{-- Modal Atur Stok Minimum --}}
                <div x-show="minModal" x-cloak role="dialog" aria-modal="true" aria-labelledby="min-modal-title"
                     class="fixed inset-0 z-50 flex items-center justify-center bg-ink-900/40 p-4 backdrop-blur-sm"
                     @keydown.escape.window="minModal = false">
                    <div class="w-full max-w-sm rounded-2xl border border-ink-200/70 bg-white p-5 shadow-pop" @click.outside="minModal = false">
                        <div class="flex items-center justify-between gap-3">
                            <h3 id="min-modal-title" class="section-title">Atur Stok Minimum</h3>
                            <button type="button" class="btn btn-ghost btn-icon" @click="minModal = false" aria-label="Tutup">
                                <i data-lucide="x" class="h-4 w-4" aria-hidden="true"></i>
                            </button>
                        </div>
                        <form method="POST" action="{{ route('stock.minimum.update') }}" class="mt-4 space-y-3">
                            @csrf
                            @method('PUT')
                            <div>
                                <label for="min-variation" class="label">Produk / Variasi</label>
                                <select id="min-variation" name="variation_id" x-model="minVariationId" @change="syncMin()" required class="input">
                                    @foreach ($variationOptions as $option)
                                        <option value="{{ $option['id'] }}">{{ $option['label'] }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label for="min-stock" class="label">Stok Minimum <span class="font-normal text-red-600">*</span></label>
                                <input id="min-stock" name="min_stock" x-model="minStock" type="number" min="0" step="1" required class="input" placeholder="5">
                            </div>
                            <p class="text-[11px] leading-relaxed text-ink-500">Status menipis jika stok utama lebih dari 0 dan kurang dari atau sama dengan stok minimum.</p>
                            <div class="flex justify-end gap-2 pt-2">
                                <button type="button" class="btn btn-secondary btn-sm" @click="minModal = false">Batal</button>
                                <button type="submit" class="btn btn-primary btn-sm">Simpan Minimum</button>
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
            costModal: false,
            poModal: false,
            minModal: false,
            variationPreviews: config.variationPreviews || {},
            costVariationId: config.costVariationId || '',
            costPrice: 0,
            poVariationId: config.poVariationId || '',
            poStock: 0,
            minVariationId: config.minVariationId || '',
            minStock: 5,
            init() {
                this.syncCost();
                this.syncPo();
                this.syncMin();
            },
            item(id) {
                return this.variationPreviews[String(id)] || null;
            },
            syncCost() {
                const item = this.item(this.costVariationId);
                this.costPrice = item ? item.hpp : 0;
            },
            syncPo() {
                const item = this.item(this.poVariationId);
                this.poStock = item ? item.stock_po : 0;
            },
            syncMin() {
                const item = this.item(this.minVariationId);
                this.minStock = item ? item.min_stock : 5;
            },
            openCost(id = null) {
                if (id !== null) {
                    this.costVariationId = String(id);
                }
                this.syncCost();
                this.costModal = true;
            },
            openPo(id = null) {
                if (id !== null) {
                    this.poVariationId = String(id);
                }
                this.syncPo();
                this.poModal = true;
            },
            openMin(id = null) {
                if (id !== null) {
                    this.minVariationId = String(id);
                }
                this.syncMin();
                this.minModal = true;
            },
        }));
    });
</script>
@endpush
