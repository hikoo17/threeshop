@extends('layouts.app')

@section('title', 'Dashboard')
@section('subtitle', 'Ringkasan semua toko')

@php
    $hour = (int) now()->format('G');
    $greeting = $hour < 11 ? 'Selamat pagi' : ($hour < 15 ? 'Selamat siang' : ($hour < 18 ? 'Selamat sore' : 'Selamat malam'));
    $firstName = \Illuminate\Support\Str::of(auth()->user()->name)->explode(' ')->first();
    $o = $commerce['orders'];
    $p = $commerce['products'];
    $s = $commerce['sales'];
    $fmt = fn ($value, $currency = null) => \App\Support\Money::format($value, $currency);
    $fmtCount = fn ($value) => number_format((int) $value, 0, ',', '.');
    $curName = fn ($currency) => $currency === 'N/A' ? 'Tanpa mata uang' : $currency;
    $rangeQuery = ['range' => $range->key] + ($range->key === 'custom' ? ['from' => $range->fromDate(), 'to' => $range->toDate()] : []);
    $ordersLink = fn (array $params = []) => route('orders.index', array_merge($rangeQuery, $params));
    $hasCommerceShops = count($commerceShopIds) > 0;
    $productsLink = fn (array $params = []) => route('products.index', $params);

    $orderTiles = [
        ['label' => 'Belum Dibayar', 'value' => $o['unpaid'], 'icon' => 'clock', 'tone' => 'amber', 'link' => $ordersLink(['group' => 'unpaid']), 'priority' => true],
        ['label' => 'Perlu Diproses', 'value' => $o['pending'], 'icon' => 'loader-circle', 'tone' => 'sky', 'link' => $ordersLink(['group' => 'pending']), 'priority' => true],
        ['label' => 'Siap Dikirim', 'value' => $o['ready_to_ship'], 'icon' => 'inbox', 'tone' => 'blue', 'link' => $ordersLink(['status' => 'READY_TO_SHIP']), 'priority' => true],
        ['label' => 'Dikirim', 'value' => $o['shipping'], 'icon' => 'truck', 'tone' => 'violet', 'link' => $ordersLink(['group' => 'shipping'])],
        ['label' => 'Selesai', 'value' => $o['completed'], 'icon' => 'check', 'tone' => 'emerald', 'link' => $ordersLink(['group' => 'completed'])],
        ['label' => 'Dibatalkan', 'value' => $o['cancelled'], 'icon' => 'circle-slash', 'tone' => 'red', 'link' => $ordersLink(['group' => 'cancelled'])],
        ['label' => 'Return / Refund', 'value' => $o['return'], 'icon' => 'rotate-cw', 'tone' => 'red', 'link' => $ordersLink(['group' => 'return'])],
    ];

    $toneMap = [
        'amber' => ['bg-amber-50 text-amber-700 ring-amber-600/10', 'border-amber-200'],
        'sky' => ['bg-sky-50 text-sky-700 ring-sky-600/10', 'border-sky-200'],
        'blue' => ['bg-forest-50 text-forest-700 ring-forest-600/10', 'border-forest-200'],
        'violet' => ['bg-violet-50 text-violet-700 ring-violet-600/10', 'border-violet-200'],
        'emerald' => ['bg-emerald-50 text-emerald-700 ring-emerald-600/10', 'border-emerald-200'],
        'red' => ['bg-red-50 text-red-700 ring-red-600/10', 'border-red-200'],
    ];

    $tokenTotal = array_sum($tokenStats);
    $validShare = $tokenTotal > 0 ? (int) round(($tokenStats['valid'] / $tokenTotal) * 100) : 0;
    $issuesCount = $connectionStats['needs_reauth'] + $connectionStats['error'] + $attentionShops->count();
@endphp

@section('content')
    <div class="space-y-5">
        {{-- Header ringkas + filter tanggal --}}
        <section class="relative overflow-hidden rounded-2xl bg-gradient-to-br from-forest-600 via-forest-600 to-forest-500 p-4 text-white shadow-pop sm:p-5">
            <div class="pointer-events-none absolute inset-0 bg-dots opacity-60" aria-hidden="true"></div>
            <div class="pointer-events-none absolute -right-24 -top-24 h-64 w-64 rounded-full bg-white/10 blur-3xl" aria-hidden="true"></div>
            <div class="pointer-events-none absolute -bottom-24 left-1/3 h-56 w-56 rounded-full bg-forest-300/20 blur-3xl" aria-hidden="true"></div>

            <div class="relative flex flex-col gap-4 xl:flex-row xl:items-start xl:justify-between">
                <div class="min-w-0">
                    <div class="flex flex-wrap items-baseline gap-x-3 gap-y-1">
                        <h2 class="text-xl font-extrabold tracking-tight text-white sm:text-2xl">{{ $greeting }}, {{ $firstName }}.</h2>
                        <span class="text-xs text-forest-50/80">{{ now()->locale('id')->translatedFormat('l, d F Y') }}</span>
                    </div>
                    <div class="mt-2 flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-forest-50/85">
                        <span class="inline-flex items-center gap-1.5 font-medium text-white">
                            <i data-lucide="store" class="h-3.5 w-3.5 text-forest-100" aria-hidden="true"></i>
                            @if ($selectedShop)
                                {{ $selectedShop->name }}
                                <span class="font-normal text-forest-50/70">({{ $selectedShop->marketplace?->name ?? 'Marketplace' }}{{ $selectedShop->is_mock ? ' · simulasi' : '' }})</span>
                            @else
                                Semua toko nyata
                            @endif
                        </span>
                        <span class="text-white/40">·</span>
                        <span>Diperbarui {{ $commerceLastSync ? $commerceLastSync->locale('id')->diffForHumans() : 'belum pernah' }}</span>
                        @if ($excludedMock > 0)
                            <span class="text-white/40">·</span>
                            <span>{{ $excludedMock }} toko simulasi tidak dihitung</span>
                        @endif
                    </div>
                </div>

                <div class="flex shrink-0 flex-wrap items-center gap-2">
                    <a href="#koneksi" class="btn btn-sm border border-white/20 bg-white/10 text-white hover:bg-white/15 focus-visible:ring-white/40">
                        <i data-lucide="shield-check" class="h-4 w-4" aria-hidden="true"></i>
                        Status Koneksi
                        @if ($issuesCount > 0)
                            <span class="rounded-full bg-white/20 px-1.5 py-0.5 text-[10px] font-bold text-white">{{ $issuesCount }}</span>
                        @endif
                    </a>
                    <a href="{{ route('logs.index') }}" class="btn btn-sm border border-white/20 bg-white/10 text-white hover:bg-white/15 focus-visible:ring-white/40">
                        <i data-lucide="scroll-text" class="h-4 w-4" aria-hidden="true"></i>
                        Aktivitas
                    </a>
                </div>
            </div>

            <div class="relative mt-4 border-t border-white/15 pt-4">
                <div class="rounded-xl bg-white/95 p-3">
                    @include('partials.range-filter', ['range' => $range, 'presets' => \App\Support\DateRange::PRESETS])
                </div>
            </div>
        </section>

        @if (! $hasCommerceShops)
            <x-ui.alert tone="warning">
                Belum ada toko nyata yang terhubung agar dashboard terisi data.
                <a href="{{ route('connections.index') }}" class="font-semibold underline">Hubungkan toko</a>.
            </x-ui.alert>
        @elseif ($selectedShop && ! in_array($selectedShop->id, $commerceShopIds, true))
            <x-ui.alert tone="info">
                Toko <span class="font-semibold">{{ $selectedShop->name }}</span> adalah toko simulasi. Statistik menampilkan toko nyata.
            </x-ui.alert>
        @endif

        {{-- KPI utama --}}
        <section aria-label="Ringkasan bisnis">
            <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                <div class="card p-4 sm:p-5">
                    <div class="flex items-center justify-between gap-2">
                        <p class="eyebrow">Total Revenue</p>
                        <span class="icon-tile h-9 w-9 bg-emerald-50 text-emerald-700 ring-1 ring-inset ring-emerald-600/10"><i data-lucide="coins" class="h-4 w-4" aria-hidden="true"></i></span>
                    </div>
                    <div class="mt-3 space-y-0.5">
                        @forelse ($s['revenue_by_currency'] as $currency => $amount)
                            <p class="text-[22px] font-extrabold leading-tight tracking-tight text-ink-900">{{ $fmt($amount, $currency) }}</p>
                        @empty
                            <p class="text-2xl font-extrabold tracking-tight text-ink-400">—</p>
                        @endforelse
                    </div>
                    <p class="mt-1.5 text-[11px] text-ink-500">Nilai pesanan, bukan omzet bersih.</p>
                </div>

                <a href="{{ $ordersLink() }}" class="card p-4 transition hover:border-forest-300 hover:shadow-pop sm:p-5">
                    <div class="flex items-center justify-between gap-2">
                        <p class="eyebrow">Total Orders</p>
                        <span class="icon-tile h-9 w-9 bg-forest-50 text-forest-700 ring-1 ring-inset ring-forest-600/10"><i data-lucide="shopping-bag" class="h-4 w-4" aria-hidden="true"></i></span>
                    </div>
                    <p class="mt-3 text-3xl font-extrabold leading-none tracking-tight text-ink-900">{{ $fmtCount($o['total']) }}</p>
                    <p class="mt-1.5 text-[11px] text-ink-500">Semua status pesanan</p>
                </a>

                <div class="card p-4 sm:p-5">
                    <div class="flex items-center justify-between gap-2">
                        <p class="eyebrow">Total Sales</p>
                        <span class="icon-tile h-9 w-9 bg-sky-50 text-sky-700 ring-1 ring-inset ring-sky-600/10"><i data-lucide="badge-check" class="h-4 w-4" aria-hidden="true"></i></span>
                    </div>
                    <p class="mt-3 text-3xl font-extrabold leading-none tracking-tight text-ink-900">{{ $fmtCount($s['total_sales']) }}</p>
                    <p class="mt-1.5 text-[11px] text-ink-500">{{ $fmtCount($s['items_sold']) }} item terjual</p>
                </div>

                <div class="card p-4 sm:p-5">
                    <div class="flex items-center justify-between gap-2">
                        <p class="eyebrow">Average Order Value</p>
                        <span class="icon-tile h-9 w-9 bg-amber-50 text-amber-700 ring-1 ring-inset ring-amber-600/10"><i data-lucide="chart-column" class="h-4 w-4" aria-hidden="true"></i></span>
                    </div>
                    <div class="mt-3 space-y-0.5">
                        @forelse ($s['aov_by_currency'] as $currency => $aov)
                            <p class="text-[22px] font-extrabold leading-tight tracking-tight text-ink-900">{{ $fmt($aov, $currency) }}</p>
                        @empty
                            <p class="text-2xl font-extrabold tracking-tight text-ink-400">—</p>
                        @endforelse
                    </div>
                    <p class="mt-1.5 text-[11px] text-ink-500">Per transaksi yang tercatat</p>
                </div>
            </div>
        </section>

        {{-- Status pesanan --}}
        <section aria-labelledby="order-stats-title">
            <div class="mb-3 flex flex-wrap items-end justify-between gap-2">
                <h2 id="order-stats-title" class="section-title">Status Pesanan</h2>
                <a href="{{ $ordersLink() }}" class="inline-flex items-center gap-1 text-xs font-semibold text-forest-700 hover:text-forest-900">
                    Semua pesanan <i data-lucide="arrow-right" class="h-3.5 w-3.5" aria-hidden="true"></i>
                </a>
            </div>
            <div class="grid gap-2.5 sm:grid-cols-2 lg:grid-cols-4 xl:grid-cols-7">
                @foreach ($orderTiles as $tile)
                    @php [$toneClass, $borderClass] = $toneMap[$tile['tone']] ?? $toneMap['blue']; @endphp
                    <a href="{{ $tile['link'] }}" class="card group relative overflow-hidden p-3.5 transition hover:-translate-y-0.5 hover:border-forest-300 hover:shadow-pop {{ ! empty($tile['priority']) ? 'ring-1 ring-inset '.$borderClass : '' }}" title="{{ $tile['label'] }}">
                        <div class="flex items-start justify-between gap-2">
                            <p class="text-[10px] font-semibold uppercase leading-tight tracking-[0.12em] text-ink-500">{{ $tile['label'] }}</p>
                            <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg ring-1 ring-inset {{ $toneClass }}">
                                <i data-lucide="{{ $tile['icon'] }}" class="h-4 w-4" aria-hidden="true"></i>
                            </span>
                        </div>
                        <p class="mt-2 text-2xl font-extrabold leading-none tracking-tight text-ink-900">{{ $fmtCount($tile['value']) }}</p>
                    </a>
                @endforeach
            </div>
        </section>

        {{-- Grafik penjualan + distribusi status --}}
        <section class="grid gap-4 xl:grid-cols-[minmax(0,1.8fr)_minmax(0,1fr)]" aria-label="Analitik penjualan">
            <div class="card p-4 sm:p-5" x-data="{ metric: 'revenue' }">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h2 class="section-title">Tren Penjualan</h2>
                    <div class="inline-flex rounded-lg bg-ink-100 p-0.5">
                        <button type="button" class="rounded-md px-2.5 py-1 text-xs font-semibold transition" :class="metric === 'revenue' ? 'bg-white text-ink-900 shadow-sm' : 'text-ink-500 hover:text-ink-800'" @click="metric = 'revenue'">Revenue</button>
                        <button type="button" class="rounded-md px-2.5 py-1 text-xs font-semibold transition" :class="metric === 'orders' ? 'bg-white text-ink-900 shadow-sm' : 'text-ink-500 hover:text-ink-800'" @click="metric = 'orders'">Orders</button>
                    </div>
                </div>

                @if ($daily['labels'] === [] || $s['by_currency'] === [])
                    <x-ui.empty icon="chart-column" title="Belum ada penjualan pada periode ini" description="Grafik akan terisi setelah ada pesanan tercatat." class="py-10" />
                @else
                    <div class="mt-4 space-y-5">
                        @foreach ($s['by_currency'] as $row)
                            @php $currency = $row['currency']; @endphp
                            <div>
                                <div class="mb-2 flex items-center justify-between gap-2">
                                    <p class="text-xs font-semibold uppercase tracking-wide text-ink-500">{{ $curName($currency) }}</p>
                                    <p class="text-xs text-ink-500">{{ $fmtCount($row['orders']) }} pesanan &middot; {{ $fmt($row['revenue'], $currency) }}</p>
                                </div>
                                <div x-show="metric === 'revenue'">
                                    @include('partials.bar-chart', ['labels' => $daily['labels'], 'values' => $daily['revenue'][$currency] ?? [], 'currency' => $currency === 'N/A' ? '' : $currency, 'mode' => 'revenue'])
                                </div>
                                <div x-show="metric === 'orders'" x-cloak>
                                    @include('partials.bar-chart', ['labels' => $daily['labels'], 'values' => $daily['orders'][$currency] ?? [], 'currency' => '', 'mode' => 'orders'])
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>

            <div class="card p-4 sm:p-5">
                <h2 class="section-title">Distribusi Pesanan</h2>
                @if (! $commerce['has_orders'])
                    <x-ui.empty icon="shopping-bag" title="Belum ada pesanan" description="Tidak ada pesanan pada rentang tanggal ini." class="py-10" />
                @else
                    @php
                        $distTones = ['unpaid' => 'bg-amber-500', 'pending' => 'bg-sky-500', 'shipping' => 'bg-violet-500', 'completed' => 'bg-emerald-500', 'cancelled' => 'bg-red-500', 'return' => 'bg-rose-400', 'other' => 'bg-ink-400'];
                    @endphp
                    <ul class="mt-4 space-y-3">
                        @foreach ($commerce['status_distribution'] as $entry)
                            @if ($entry['count'] === 0 && $entry['group'] === 'other') @continue @endif
                            <li>
                                <div class="flex items-center justify-between gap-2 text-xs">
                                    <span class="font-semibold text-ink-700">{{ $entry['label'] }}</span>
                                    <span class="text-ink-500"><span class="font-semibold text-ink-900">{{ $fmtCount($entry['count']) }}</span> &middot; {{ $entry['percent'] }}%</span>
                                </div>
                                <div class="mt-1.5 h-1.5 overflow-hidden rounded-full bg-ink-100">
                                    <div class="h-full rounded-full {{ $distTones[$entry['group']] ?? 'bg-ink-400' }}" style="width: {{ max(0, min(100, $entry['percent'])) }}%"></div>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
        </section>

        {{-- Produk & inventori --}}
        <section class="grid gap-4 xl:grid-cols-[minmax(0,1.4fr)_minmax(0,1fr)]" aria-label="Produk dan inventori">
            <div class="card p-4 sm:p-5">
                <div class="flex items-center justify-between gap-2">
                    <h2 class="section-title">Katalog Produk</h2>
                    <a href="{{ $productsLink() }}" class="inline-flex items-center gap-1 text-xs font-semibold text-forest-700 hover:text-forest-900">Semua produk <i data-lucide="arrow-right" class="h-3.5 w-3.5" aria-hidden="true"></i></a>
                </div>
                <div class="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-4">
                    <div class="rounded-xl border border-forest-100 bg-forest-50/30 p-3">
                        <p class="text-[10px] font-semibold uppercase tracking-[0.12em] text-ink-500">Total Produk</p>
                        <p class="mt-1.5 text-2xl font-extrabold tracking-tight text-ink-900">{{ $fmtCount($p['total']) }}</p>
                    </div>
                    <div class="rounded-xl border border-forest-100 bg-forest-50/30 p-3">
                        <p class="text-[10px] font-semibold uppercase tracking-[0.12em] text-ink-500">Aktif</p>
                        <p class="mt-1.5 text-2xl font-extrabold tracking-tight text-emerald-700">{{ $fmtCount($p['active']) }}</p>
                    </div>
                    <div class="rounded-xl border border-forest-100 bg-forest-50/30 p-3">
                        <p class="text-[10px] font-semibold uppercase tracking-[0.12em] text-ink-500">Nonaktif</p>
                        <p class="mt-1.5 text-2xl font-extrabold tracking-tight text-ink-700">{{ $fmtCount($p['inactive']) }}</p>
                    </div>
                    <div class="rounded-xl border border-forest-100 bg-forest-50/30 p-3">
                        <p class="text-[10px] font-semibold uppercase tracking-[0.12em] text-ink-500">Variasi</p>
                        <p class="mt-1.5 text-2xl font-extrabold tracking-tight text-ink-900">{{ $fmtCount($p['variations']) }}</p>
                    </div>
                </div>
            </div>

            <div class="card p-4 sm:p-5">
                <div class="flex items-center justify-between gap-2">
                    <h2 class="section-title">Stok</h2>
                    <a href="{{ route('inventory.index') }}" class="inline-flex items-center gap-1 text-xs font-semibold text-forest-700 hover:text-forest-900">Inventori <i data-lucide="arrow-right" class="h-3.5 w-3.5" aria-hidden="true"></i></a>
                </div>
                <div class="mt-4 grid grid-cols-3 gap-3">
                    <div class="rounded-xl border border-forest-100 bg-forest-50/30 p-3">
                        <p class="text-[10px] font-semibold uppercase tracking-[0.12em] text-ink-500">Total Stok</p>
                        <p class="mt-1.5 text-2xl font-extrabold tracking-tight text-forest-700">{{ $fmtCount($p['stock']) }}</p>
                        <p class="mt-0.5 text-[10px] text-ink-500">PO {{ $fmtCount($p['stock_po'] ?? 0) }}</p>
                    </div>
                    <a href="{{ route('inventory.index', ['indicator' => 'low_stock']) }}" class="rounded-xl border border-amber-200/80 bg-amber-50/70 p-3 transition hover:border-amber-300 hover:shadow-xs">
                        <p class="text-[10px] font-semibold uppercase tracking-[0.12em] text-amber-800">Stok Menipis</p>
                        <p class="mt-1.5 text-2xl font-extrabold tracking-tight text-amber-700">{{ $fmtCount($p['low_stock']) }}</p>
                        <p class="mt-0.5 text-[10px] text-amber-800/70">1 – {{ $lowStockThreshold }}</p>
                    </a>
                    <a href="{{ route('inventory.index', ['indicator' => 'out_of_stock']) }}" class="rounded-xl border border-red-200/80 bg-red-50/70 p-3 transition hover:border-red-300 hover:shadow-xs">
                        <p class="text-[10px] font-semibold uppercase tracking-[0.12em] text-red-800">Stok Habis</p>
                        <p class="mt-1.5 text-2xl font-extrabold tracking-tight text-red-700">{{ $fmtCount($p['out_of_stock']) }}</p>
                        <p class="mt-0.5 text-[10px] text-red-800/70">Asli &amp; PO 0</p>
                    </a>
                </div>
            </div>
        </section>

        {{-- Produk terlaris & pesanan terbaru --}}
        <section class="grid gap-4 xl:grid-cols-2">
            <div class="card overflow-hidden">
                <div class="flex items-center justify-between gap-2 px-5 pb-3 pt-4 sm:px-6">
                    <h2 class="section-title">Produk Terlaris</h2>
                    <a href="{{ $productsLink() }}" class="text-xs font-semibold text-forest-700 hover:text-forest-900">Semua</a>
                </div>
                @if ($commerce['top_products']->isEmpty())
                    <x-ui.empty icon="package" title="Belum ada produk terjual" description="Produk terlaris dihitung dari pesanan yang tercatat sebagai penjualan." class="py-8" />
                @else
                    <div class="overflow-x-auto">
                        <table class="table min-w-[520px]">
                            <thead>
                                <tr>
                                    <th scope="col">Produk</th>
                                    <th scope="col">SKU</th>
                                    <th scope="col" class="text-right">Qty</th>
                                    <th scope="col" class="text-right">Nilai</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-ink-100 bg-white">
                                @foreach ($commerce['top_products'] as $row)
                                    <tr>
                                        <td class="max-w-[260px]">
                                            <p class="truncate font-semibold text-ink-900" title="{{ $row->item_name }}">{{ $row->item_name }}</p>
                                            @if ($row->model_name)
                                                <p class="mt-0.5 truncate text-[11px] text-ink-500">{{ $row->model_name }}</p>
                                            @endif
                                        </td>
                                        <td class="max-w-[120px] truncate text-xs text-ink-500" title="{{ $row->sku }}">{{ $row->sku ?: '—' }}</td>
                                        <td class="text-right font-semibold text-ink-900">{{ $fmtCount($row->qty) }}</td>
                                        <td class="text-right text-xs font-medium text-ink-800">{{ $fmt($row->revenue, $row->cur) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>

            <div class="card overflow-hidden">
                <div class="flex items-center justify-between gap-2 px-5 pb-3 pt-4 sm:px-6">
                    <h2 class="section-title">Pesanan Terbaru</h2>
                    <a href="{{ $ordersLink() }}" class="text-xs font-semibold text-forest-700 hover:text-forest-900">Semua</a>
                </div>
                @if ($commerce['recent_orders']->isEmpty())
                    <x-ui.empty icon="inbox" title="Belum ada pesanan" description="Pesanan dari toko Anda akan muncul di sini." class="py-8" />
                @else
                    <div class="overflow-x-auto">
                        <table class="table min-w-[520px]">
                            <thead>
                                <tr>
                                    <th scope="col">Order</th>
                                    <th scope="col">Toko</th>
                                    <th scope="col">Status</th>
                                    <th scope="col" class="text-right">Total</th>
                                    <th scope="col" class="text-right">Tanggal</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-ink-100 bg-white">
                                @foreach ($commerce['recent_orders'] as $recent)
                                    <tr>
                                        <td>
                                            <a href="{{ route('orders.show', $recent->id) }}" class="mono text-xs font-semibold text-forest-700 hover:text-forest-900">{{ $recent->external_order_id }}</a>
                                        </td>
                                        <td class="max-w-[120px] truncate text-xs text-ink-600">{{ $recent->shop?->name ?? '—' }}</td>
                                        <td><x-ui.badge :tone="$recent->statusTone()" dot>{{ $recent->statusLabel() }}</x-ui.badge></td>
                                        <td class="text-right text-xs font-semibold text-ink-900">{{ $fmt($recent->total_amount, $recent->currency) }}</td>
                                        <td class="whitespace-nowrap text-right text-xs text-ink-500">{{ $recent->order_created_at?->format('d M H:i') ?? '—' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </section>

        {{-- Kesehatan koneksi & aktivitas --}}
        <section id="koneksi" class="space-y-4" aria-labelledby="connection-health-title">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 id="connection-health-title" class="section-title">Kesehatan Koneksi</h2>
                <a href="{{ route('connections.index') }}" class="inline-flex items-center gap-1 text-xs font-semibold text-forest-700 hover:text-forest-900">
                    Kelola Koneksi <i data-lucide="arrow-right" class="h-3.5 w-3.5" aria-hidden="true"></i>
                </a>
            </div>

            <div class="grid gap-4 xl:grid-cols-[minmax(0,1.2fr)_minmax(0,1fr)]">
                <div class="grid gap-3 sm:grid-cols-2">
                    <div class="card p-4">
                        <div class="flex items-center justify-between">
                            <p class="eyebrow">Koneksi Marketplace</p>
                            <span class="icon-tile h-9 w-9 bg-sky-50 text-sky-700 ring-1 ring-inset ring-sky-600/10"><i data-lucide="plug-zap" class="h-4 w-4" aria-hidden="true"></i></span>
                        </div>
                        <p class="mt-3 text-3xl font-extrabold tracking-tight text-ink-900">{{ $connectionStats['total'] }}</p>
                        <p class="mt-1 text-xs text-ink-500"><span class="font-semibold text-emerald-700">{{ $connectionStats['connected'] }} terhubung</span> · {{ $connectionStats['needs_reauth'] }} reauth · {{ $connectionStats['error'] }} error</p>
                        <p class="mt-1 text-[11px] text-ink-500">{{ $connectionStats['live'] }} nyata · {{ $connectionStats['mock'] }} simulasi</p>
                    </div>

                    <div class="card p-4">
                        <div class="flex items-center justify-between">
                            <p class="eyebrow">Akses Toko</p>
                            <span class="icon-tile h-9 w-9 bg-forest-50 text-forest-700 ring-1 ring-inset ring-forest-600/10"><i data-lucide="key-round" class="h-4 w-4" aria-hidden="true"></i></span>
                        </div>
                        <p class="mt-3 flex items-baseline gap-1.5">
                            <span class="text-3xl font-extrabold tracking-tight text-ink-900">{{ $tokenStats['valid'] }}</span>
                            <span class="text-xs text-ink-500">/ {{ $tokenTotal }} aktif</span>
                        </p>
                        <div class="mt-2.5">
                            <div class="progress-track" role="progressbar" aria-valuenow="{{ $validShare }}" aria-valuemin="0" aria-valuemax="100" aria-label="Persentase akses aktif">
                                <div class="progress-bar bg-forest-600" style="width: {{ $validShare }}%"></div>
                            </div>
                        </div>
                        <p class="mt-1.5 text-[11px] text-ink-500">{{ $tokenStats['expiring_soon'] }} segera berakhir · {{ $tokenStats['expired'] }} berakhir</p>
                    </div>

                    <div class="card p-4 sm:col-span-2">
                        <div class="flex items-center justify-between gap-2">
                            <p class="eyebrow">Perlu Perhatian</p>
                            @if ($attentionShops->isEmpty() && $errorConnections->isEmpty())
                                <x-ui.badge tone="success" icon="circle-check">Sehat</x-ui.badge>
                            @else
                                <x-ui.badge tone="warning" icon="triangle-alert">{{ $issuesCount }} masalah</x-ui.badge>
                            @endif
                        </div>
                        @if ($attentionShops->isEmpty() && $errorConnections->isEmpty())
                            <p class="mt-2 text-xs text-ink-500">Semua koneksi dan pembaruan data berjalan normal.</p>
                        @else
                            <ul class="mt-3 grid gap-2 sm:grid-cols-2">
                                @foreach ($errorConnections->take(4) as $conn)
                                    <li class="flex items-center gap-2 rounded-lg bg-ink-50 px-2.5 py-2 text-xs">
                                        <x-ui.status-badge :status="$conn->status" />
                                        <span class="min-w-0 flex-1 truncate text-ink-700">{{ $conn->name }}</span>
                                    </li>
                                @endforeach
                                @foreach ($attentionShops->take(4) as $attShop)
                                    <li class="flex items-center gap-2 rounded-lg bg-ink-50 px-2.5 py-2 text-xs">
                                        <x-ui.status-badge :status="$attShop->status" />
                                        <span class="min-w-0 flex-1 truncate text-ink-700">{{ $attShop->name }}</span>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                </div>

                <div class="card overflow-hidden">
                    <div class="flex items-center justify-between gap-2 px-5 pb-3 pt-4 sm:px-6">
                        <h3 class="section-title">Aktivitas Terbaru</h3>
                        <a href="{{ route('logs.index') }}" class="text-xs font-semibold text-forest-700 hover:text-forest-900">Semua</a>
                    </div>
                    @if ($recentLogs->isEmpty())
                        <x-ui.empty icon="scroll-text" title="Belum ada aktivitas" description="Aktivitas pembaruan data dan koneksi akan tercatat di sini." class="py-8" />
                    @else
                        <ul class="divide-y divide-ink-100">
                            @foreach ($recentLogs->take(6) as $log)
                                @php $logTone = match ($log->status) { 'success' => 'success', 'warning' => 'warning', 'error' => 'danger', default => 'neutral' }; @endphp
                                <li class="flex items-center gap-3 px-5 py-3 sm:px-6">
                                    <span class="h-2 w-2 shrink-0 rounded-full {{ $log->status === 'success' ? 'bg-emerald-500' : ($log->status === 'error' ? 'bg-red-500' : ($log->status === 'warning' ? 'bg-amber-500' : 'bg-ink-300')) }}"></span>
                                    <div class="min-w-0 flex-1">
                                        <p class="truncate text-xs font-semibold text-ink-800">{{ $log->typeLabel() }}</p>
                                        <p class="truncate text-[11px] text-ink-500">{{ $log->shop?->name ?? 'Semua toko' }} · {{ $log->created_at?->format('d M H:i') }}</p>
                                    </div>
                                    <x-ui.badge :tone="$logTone" dot>{{ $log->statusLabel() }}</x-ui.badge>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            </div>
        </section>

        {{-- Performa per toko --}}
        <section class="card overflow-hidden">
            <div class="flex flex-wrap items-center justify-between gap-2 px-5 pb-3 pt-4 sm:px-6">
                <h2 class="section-title">Performa per Toko</h2>
                <a href="{{ route('shops.index') }}" class="inline-flex items-center gap-1 text-xs font-semibold text-forest-700 hover:text-forest-900">
                    Lihat Toko <i data-lucide="arrow-right" class="h-3.5 w-3.5" aria-hidden="true"></i>
                </a>
            </div>
            @if ($commerce['stores'] === [])
                <x-ui.empty icon="store" title="Tidak ada toko dalam konteks ini" description="Pilih Semua Toko atau toko nyata pada selector untuk melihat performa per toko." class="py-8" />
            @else
                <div class="overflow-x-auto">
                    <table class="table min-w-[820px]">
                        <thead>
                            <tr>
                                <th scope="col">Toko</th>
                                <th scope="col">Sinkronisasi</th>
                                <th scope="col" class="text-right">Pesanan</th>
                                <th scope="col" class="text-right">Barang Terjual</th>
                                <th scope="col" class="text-right">Nilai Pesanan</th>
                                <th scope="col" class="text-right">Produk / Stok</th>
                                <th scope="col" class="text-right"></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-ink-100 bg-white">
                            @foreach ($commerce['stores'] as $store)
                                @php
                                    $st = $store['shop'];
                                    $syncTone = match ($st->last_sync_status) { 'success' => 'success', 'partial' => 'warning', 'error' => 'danger', 'running' => 'info', default => 'neutral' };
                                @endphp
                                <tr>
                                    <td>
                                        <a href="{{ route('shops.show', $st->id) }}" class="block max-w-[190px] truncate font-semibold text-ink-900 hover:text-forest-700">{{ $st->name }}</a>
                                        <p class="mt-0.5 text-[11px] text-ink-500">{{ $st->marketplace?->label() ?? 'Marketplace' }}{{ $st->region ? ' · '.$st->region : '' }}</p>
                                    </td>
                                    <td>
                                        <x-ui.badge :tone="$syncTone" dot>{{ $st->syncStatusLabel() }}</x-ui.badge>
                                        <p class="mt-1 text-[11px] text-ink-500">{{ $st->last_synced_at ? $st->last_synced_at->locale('id')->diffForHumans() : 'Belum pernah' }}</p>
                                    </td>
                                    <td class="text-right font-semibold text-ink-900">{{ $fmtCount($store['total_orders']) }}</td>
                                    <td class="text-right text-ink-800">{{ $fmtCount($store['items_sold']) }}</td>
                                    <td class="text-right text-xs font-semibold text-ink-900">
                                        @forelse ($store['revenue_by_currency'] as $currency => $amount)
                                            <span class="block">{{ $fmt($amount, $currency) }}</span>
                                        @empty
                                            <span class="text-ink-400">—</span>
                                        @endforelse
                                    </td>
                                    <td class="text-right text-xs text-ink-600">{{ $fmtCount($store['products']) }} / {{ $fmtCount($store['stock']) }}</td>
                                    <td class="text-right">
                                        <a href="{{ $ordersLink(['shop' => $st->id]) }}" class="btn btn-secondary btn-sm">Orders</a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    </div>
@endsection
