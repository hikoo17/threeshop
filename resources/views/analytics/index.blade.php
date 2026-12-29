@extends('layouts.app')

@section('title', 'Analytics')
@section('subtitle', 'Analisis penjualan multi-toko dari snapshot pesanan & produk Shopee')

@php
    $fmt = fn ($value, $currency = null) => \App\Support\Money::format($value, $currency);
    $fmtCount = fn ($value) => number_format((int) $value, 0, ',', '.');
    $curName = fn ($currency) => $currency === 'N/A' ? 'Tanpa mata uang' : $currency;

    $o = $overview['orders'];
    $p = $overview['products'];
    $s = $overview['sales'];

    $orderCards = [
        ['label' => 'Total Orders', 'value' => $o['total'], 'tone' => 'text-ink-900', 'def' => 'Semua pesanan dibuat pada periode (semua status).'],
        ['label' => 'Successful Orders', 'value' => $o['pending'] + $o['shipping'] + $o['completed'], 'tone' => 'text-emerald-700', 'def' => 'Pesanan dibayar & tidak batal/return: pending + shipping + completed.'],
        ['label' => 'Pending', 'value' => $o['pending'], 'tone' => 'text-sky-700', 'def' => 'READY_TO_SHIP, PROCESSED, RETRY_SHIP.'],
        ['label' => 'Ready to Ship', 'value' => $o['ready_to_ship'], 'tone' => 'text-sky-700', 'def' => 'Subset pending berstatus READY_TO_SHIP.'],
        ['label' => 'Shipping', 'value' => $o['shipping'], 'tone' => 'text-violet-700', 'def' => 'SHIPPED, TO_CONFIRM_RECEIVE.'],
        ['label' => 'Completed', 'value' => $o['completed'], 'tone' => 'text-emerald-700', 'def' => 'COMPLETED.'],
        ['label' => 'Unpaid', 'value' => $o['unpaid'], 'tone' => 'text-amber-700', 'def' => 'UNPAID — tidak dihitung penjualan.'],
        ['label' => 'Cancelled', 'value' => $o['cancelled'], 'tone' => 'text-red-700', 'def' => 'CANCELLED, IN_CANCEL — tidak dihitung penjualan.'],
        ['label' => 'Return / Refund', 'value' => $o['return'], 'tone' => 'text-red-700', 'def' => 'TO_RETURN — tidak dihitung penjualan.'],
    ];

    $distTones = ['unpaid' => 'bg-amber-500', 'pending' => 'bg-sky-500', 'shipping' => 'bg-violet-500', 'completed' => 'bg-emerald-500', 'cancelled' => 'bg-red-500', 'return' => 'bg-rose-400', 'other' => 'bg-ink-400'];
    $rangeQuery = ['range' => $range->key] + ($range->key === 'custom' ? ['from' => $range->fromDate(), 'to' => $range->toDate()] : []);
    $hasShops = count($shopIds) > 0;
@endphp

@section('content')
    <div class="space-y-5">
        @if (! $hasShops)
            <x-ui.alert tone="warning">
                @if ($selectedShop)
                    Toko <span class="font-semibold">{{ $selectedShop->name }}</span> {{ $selectedShop->is_mock ? 'adalah toko simulasi' : 'bukan toko Shopee' }}. Analytics hanya menghitung data dari toko Shopee nyata.
                    <a href="{{ route('analytics.index', ['shop' => 'all']) }}" class="font-semibold underline">Tampilkan semua toko Shopee</a>.
                @else
                    Belum ada toko Shopee nyata yang terhubung. <a href="{{ route('connections.index') }}" class="font-semibold underline">Hubungkan akun Shopee</a> lalu jalankan sinkronisasi.
                @endif
            </x-ui.alert>
        @endif

        {{-- Periode --}}
        <section class="card px-5 py-4 sm:px-6">
            <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                <div>
                    <p class="eyebrow">Periode analisis</p>
                    <p class="mt-0.5 text-xs text-ink-500">
                        @if ($selectedShop)
                            Toko <span class="font-semibold text-ink-700">{{ $selectedShop->name }}</span> &middot;
                        @else
                            Semua toko Shopee nyata &middot;
                        @endif
                        Tanggal mengikuti <span class="mono">create_time</span> pesanan Shopee.
                    </p>
                </div>
                <form method="POST" action="{{ route('sync.run') }}">
                    @csrf
                    <input type="hidden" name="shop_id" value="{{ $selectedShop?->id ?? 'all' }}">
                    <button type="submit" class="btn btn-secondary btn-sm">
                        <i data-lucide="refresh-cw" class="h-3.5 w-3.5" aria-hidden="true"></i>
                        Refresh data
                    </button>
                </form>
            </div>
            @include('partials.range-filter', ['range' => $range, 'presets' => $presets])
        </section>

        {{-- Filter toko --}}
        <section class="card px-5 py-4 sm:px-6">
            <form method="GET" action="{{ route('analytics.index') }}" class="flex flex-wrap items-end gap-3">
                @foreach ($rangeQuery as $key => $value)
                    <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                @endforeach
                <div class="min-w-[220px] flex-1 sm:max-w-xs">
                    <label for="analytics-shop" class="label">Toko</label>
                    <select id="analytics-shop" name="shop" class="input">
                        <option value="all" @selected(! $selectedShop)>Semua Toko Shopee</option>
                        @foreach ($contextShops as $ctxShop)
                            <option value="{{ $ctxShop->id }}" @selected($selectedShop?->id === $ctxShop->id)>{{ $ctxShop->name }}</option>
                        @endforeach
                    </select>
                </div>
                <button type="submit" class="btn btn-primary">
                    <i data-lucide="filter" class="h-4 w-4" aria-hidden="true"></i>
                    Terapkan toko
                </button>
                @if ($selectedShop)
                    <a href="{{ route('analytics.index', $rangeQuery) }}" class="btn btn-secondary">Semua Toko</a>
                @endif
            </form>
        </section>

        {{-- KPI Penjualan --}}
        <section aria-labelledby="analytics-kpi-title">
            <div class="mb-3">
                <h2 id="analytics-kpi-title" class="section-title">Ringkasan Penjualan</h2>
                <p class="section-subtitle">Hanya pesanan berstatus sukses penjualan (sudah dibayar, tidak dibatalkan, tidak return/refund) yang dihitung.</p>
            </div>
            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <div class="card card-pad">
                    <div class="flex items-center justify-between">
                        <span class="eyebrow">Total Revenue</span>
                        <span class="icon-tile bg-emerald-50 text-emerald-700 ring-1 ring-inset ring-emerald-600/10"><i data-lucide="coins" class="h-5 w-5" aria-hidden="true"></i></span>
                    </div>
                    @if ($s['revenue_by_currency'] === [])
                        <p class="mt-4 text-2xl font-extrabold tracking-tight text-ink-900">—</p>
                        <p class="mt-2 text-xs text-ink-500">Belum ada penjualan sukses pada periode ini.</p>
                    @else
                        <div class="mt-3 space-y-1">
                            @foreach ($s['revenue_by_currency'] as $currency => $amount)
                                <p class="text-[22px] font-extrabold leading-tight tracking-tight text-ink-900">{{ $fmt($amount, $currency) }}</p>
                            @endforeach
                        </div>
                        <p class="mt-2 text-xs leading-relaxed text-ink-500">Σ <span class="mono">total_amount</span> pesanan sukses. <span class="font-semibold text-ink-700">Bukan net revenue</span> — komisi &amp; biaya layanan tidak termasuk data Order API.</p>
                    @endif
                </div>

                <div class="card card-pad">
                    <div class="flex items-center justify-between">
                        <span class="eyebrow">Successful Orders</span>
                        <span class="icon-tile bg-sky-50 text-sky-700 ring-1 ring-inset ring-sky-600/10"><i data-lucide="shopping-bag" class="h-5 w-5" aria-hidden="true"></i></span>
                    </div>
                    <p class="mt-4 text-3xl font-extrabold tracking-tight text-ink-900">{{ $fmtCount($s['total_sales']) }}</p>
                    <p class="mt-2 text-xs leading-relaxed text-ink-500">Pending + Shipping + Completed. Cancelled, unpaid, dan return/refund dikecualikan.</p>
                </div>

                <div class="card card-pad">
                    <div class="flex items-center justify-between">
                        <span class="eyebrow">Total Products Sold</span>
                        <span class="icon-tile bg-violet-50 text-violet-700 ring-1 ring-inset ring-violet-600/10"><i data-lucide="package" class="h-5 w-5" aria-hidden="true"></i></span>
                    </div>
                    <p class="mt-4 text-3xl font-extrabold tracking-tight text-ink-900">{{ $fmtCount($s['items_sold']) }}</p>
                    <p class="mt-2 text-xs leading-relaxed text-ink-500">Σ kuantitas item dari pesanan sukses penjualan.</p>
                </div>

                <div class="card card-pad">
                    <div class="flex items-center justify-between">
                        <span class="eyebrow">Average Order Value</span>
                        <span class="icon-tile bg-amber-50 text-amber-700 ring-1 ring-inset ring-amber-600/10"><i data-lucide="chart-column" class="h-5 w-5" aria-hidden="true"></i></span>
                    </div>
                    @if ($s['aov_by_currency'] === [])
                        <p class="mt-4 text-2xl font-extrabold tracking-tight text-ink-900">—</p>
                    @else
                        <div class="mt-3 space-y-1">
                            @foreach ($s['aov_by_currency'] as $currency => $aov)
                                <p class="text-[22px] font-extrabold leading-tight tracking-tight text-ink-900">{{ $fmt($aov, $currency) }}</p>
                            @endforeach
                        </div>
                    @endif
                    <p class="mt-2 text-xs leading-relaxed text-ink-500">Total Revenue ÷ Successful Orders, dihitung per mata uang.</p>
                </div>
            </div>
        </section>

        {{-- Grafik --}}
        <section class="card card-pad" x-data="{ bucket: 'day', metric: 'revenue' }">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h2 class="section-title">Grafik Penjualan</h2>
                    <p class="section-subtitle">Pesanan sukses penjualan per periode, dipisah per mata uang (tidak dijumlahkan lintas mata uang).</p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <div class="inline-flex rounded-lg bg-ink-100 p-0.5" role="group" aria-label="Kelompok waktu">
                        <button type="button" class="rounded-md px-2.5 py-1 text-xs font-semibold transition" :class="bucket === 'day' ? 'bg-white text-ink-900 shadow-sm' : 'text-ink-500 hover:text-ink-800'" @click="bucket = 'day'">Harian</button>
                        <button type="button" class="rounded-md px-2.5 py-1 text-xs font-semibold transition" :class="bucket === 'week' ? 'bg-white text-ink-900 shadow-sm' : 'text-ink-500 hover:text-ink-800'" @click="bucket = 'week'">Mingguan</button>
                        <button type="button" class="rounded-md px-2.5 py-1 text-xs font-semibold transition" :class="bucket === 'month' ? 'bg-white text-ink-900 shadow-sm' : 'text-ink-500 hover:text-ink-800'" @click="bucket = 'month'">Bulanan</button>
                    </div>
                    <div class="inline-flex rounded-lg bg-ink-100 p-0.5" role="group" aria-label="Metrik grafik">
                        <button type="button" class="rounded-md px-2.5 py-1 text-xs font-semibold transition" :class="metric === 'revenue' ? 'bg-white text-ink-900 shadow-sm' : 'text-ink-500 hover:text-ink-800'" @click="metric = 'revenue'">Nilai Pesanan</button>
                        <button type="button" class="rounded-md px-2.5 py-1 text-xs font-semibold transition" :class="metric === 'orders' ? 'bg-white text-ink-900 shadow-sm' : 'text-ink-500 hover:text-ink-800'" @click="metric = 'orders'">Jumlah Pesanan</button>
                    </div>
                </div>
            </div>

            @if (! $overview['has_sales'])
                <x-ui.empty icon="chart-column" title="Belum ada penjualan sukses" description="Grafik akan terisi setelah pesanan berstatus sukses penjualan tersinkron dari Shopee pada rentang tanggal yang dipilih." class="py-10" />
            @else
                @foreach (['day' => $daily, 'week' => $weekly, 'month' => $monthly] as $bucketKey => $series)
                    <div class="mt-5 space-y-6" x-show="bucket === '{{ $bucketKey }}'" @if ($bucketKey !== 'day') x-cloak @endif>
                        @foreach ($s['by_currency'] as $row)
                            @php $currency = $row['currency']; $bucketValues = $series['revenue'][$currency] ?? []; $bucketOrders = $series['orders'][$currency] ?? []; @endphp
                            <div>
                                <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
                                    <p class="text-xs font-semibold uppercase tracking-wide text-ink-500">{{ $curName($currency) }}</p>
                                    <p class="text-xs text-ink-500">{{ $fmtCount($row['orders']) }} pesanan &middot; {{ $fmt($row['revenue'], $currency) }}</p>
                                </div>
                                <div x-show="metric === 'revenue'">
                                    @include('partials.bar-chart', ['labels' => $series['labels'], 'values' => $bucketValues, 'currency' => $currency === 'N/A' ? '' : $currency, 'mode' => 'revenue'])
                                </div>
                                <div x-show="metric === 'orders'" x-cloak>
                                    @include('partials.bar-chart', ['labels' => $series['labels'], 'values' => $bucketOrders, 'currency' => '', 'mode' => 'orders'])
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endforeach
            @endif
        </section>

        {{-- Distribusi & statistik pesanan --}}
        <section class="grid gap-5 xl:grid-cols-3">
            <div class="card card-pad xl:col-span-2">
                <h2 class="section-title">Statistik Pesanan</h2>
                <p class="section-subtitle">Semua status pesanan pada periode terpilih, termasuk yang tidak dihitung sebagai penjualan.</p>
                <div class="mt-4 grid gap-3 sm:grid-cols-3">
                    @foreach ($orderCards as $card)
                        <div class="rounded-xl bg-ink-50 px-3.5 py-3">
                            <p class="eyebrow">{{ $card['label'] }}</p>
                            <p class="mt-1 text-xl font-extrabold tracking-tight {{ $card['tone'] }}">{{ $fmtCount($card['value']) }}</p>
                            <p class="mt-1 line-clamp-2 text-[10px] leading-relaxed text-ink-500">{{ $card['def'] }}</p>
                        </div>
                    @endforeach
                </div>
            </div>

            <div class="card card-pad">
                <h2 class="section-title">Distribusi Status Pesanan</h2>
                <p class="section-subtitle">Persentase terhadap total pesanan pada periode.</p>
                @if (! $overview['has_orders'])
                    <x-ui.empty icon="shopping-bag" title="Belum ada pesanan" description="Tidak ada pesanan pada rentang tanggal ini." class="py-8" />
                @else
                    <ul class="mt-5 space-y-3.5">
                        @foreach ($overview['status_distribution'] as $entry)
                            @if ($entry['count'] === 0 && $entry['group'] === 'other') @continue @endif
                            <li>
                                <div class="flex items-center justify-between gap-2 text-xs">
                                    <span class="font-semibold text-ink-700">{{ $entry['label'] }}</span>
                                    <span class="text-ink-500"><span class="font-semibold text-ink-900">{{ $fmtCount($entry['count']) }}</span> &middot; {{ $entry['percent'] }}%</span>
                                </div>
                                <div class="mt-1.5 h-2 overflow-hidden rounded-full bg-ink-100">
                                    <div class="h-full rounded-full {{ $distTones[$entry['group']] ?? 'bg-ink-400' }}" style="width: {{ max(0, min(100, $entry['percent'])) }}%"></div>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
        </section>

        {{-- Produk terlaris --}}
        <section class="card overflow-hidden">
            <div class="flex flex-wrap items-center justify-between gap-2 px-5 pb-3 pt-5 sm:px-6">
                <div>
                    <h2 class="section-title">Best-Selling Products</h2>
                    <p class="section-subtitle">Berdasarkan kuantitas terjual dari pesanan sukses penjualan pada periode terpilih.</p>
                </div>
                <a href="{{ route('products.index', array_filter(['shop' => $selectedShop?->id])) }}" class="text-xs font-semibold text-forest-700 hover:text-forest-900">Semua produk</a>
            </div>
            @if ($overview['top_products']->isEmpty())
                <x-ui.empty icon="package" title="Belum ada produk terjual" description="Produk terlaris dihitung dari item_list pesanan yang dihitung sebagai penjualan." class="py-10" />
            @else
                <div class="overflow-x-auto">
                    <table class="table min-w-[780px]">
                        <thead>
                            <tr>
                                <th scope="col" class="w-10 text-right">#</th>
                                <th scope="col">Produk</th>
                                <th scope="col">SKU</th>
                                <th scope="col" class="text-right">Qty</th>
                                <th scope="col" class="text-right">Nilai</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-ink-100 bg-white">
                            @foreach ($overview['top_products'] as $row)
                                <tr>
                                    <td class="text-right text-xs font-semibold text-ink-400">{{ $loop->iteration }}</td>
                                    <td>
                                        <p class="line-clamp-1 max-w-[340px] text-[13px] font-semibold text-ink-900">{{ $row->item_name }}</p>
                                        <p class="mt-0.5 text-[11px] text-ink-500">
                                            @if ($row->model_name){{ $row->model_name }} &middot; @endif
                                            Item ID <span class="mono">{{ $row->external_item_id }}</span>
                                        </p>
                                    </td>
                                    <td class="mono text-xs text-ink-700">{{ $row->sku ?: '—' }}</td>
                                    <td class="text-right text-sm font-semibold text-ink-900">{{ $fmtCount($row->qty) }}</td>
                                    <td class="text-right text-sm font-semibold text-ink-900">{{ $fmt($row->revenue, $row->cur) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>

        {{-- Perbandingan toko --}}
        <section class="card overflow-hidden">
            <div class="flex flex-wrap items-center justify-between gap-2 px-5 pb-3 pt-5 sm:px-6">
                <div>
                    <h2 class="section-title">Store Performance Comparison</h2>
                    <p class="section-subtitle">Perbandingan performa setiap toko pada periode terpilih. Setiap toko memakai token &amp; shop context sendiri.</p>
                </div>
                <a href="{{ route('shops.index') }}" class="text-xs font-semibold text-forest-700 hover:text-forest-900">Connected Stores</a>
            </div>
            @if ($overview['stores'] === [])
                <x-ui.empty icon="store" title="Tidak ada toko dalam konteks ini" description="Pilih Semua Toko atau toko Shopee nyata pada selector untuk melihat perbandingan toko." class="py-10" />
            @else
                <div class="overflow-x-auto">
                    <table class="table min-w-[900px]">
                        <thead>
                            <tr>
                                <th scope="col">Toko</th>
                                <th scope="col" class="text-right">Total Orders</th>
                                <th scope="col" class="text-right">Successful Orders</th>
                                <th scope="col" class="text-right">Items Sold</th>
                                <th scope="col" class="text-right">Total Revenue</th>
                                <th scope="col" class="text-right">Products / Stock</th>
                                <th scope="col" class="text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-ink-100 bg-white">
                            @foreach ($overview['stores'] as $store)
                                @php $st = $store['shop']; @endphp
                                <tr>
                                    <td>
                                        <div class="flex items-center gap-3">
                                            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-forest-50 text-forest-700 ring-1 ring-inset ring-forest-600/10"><i data-lucide="store" class="h-4 w-4" aria-hidden="true"></i></span>
                                            <div class="min-w-0">
                                                <a href="{{ route('shops.show', $st->id) }}" class="block max-w-[200px] truncate font-semibold text-ink-900 hover:text-forest-700">{{ $st->name }}</a>
                                                <p class="mt-0.5 text-[11px] text-ink-500">Shop ID <span class="mono">{{ $st->external_shop_id }}</span></p>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="text-right font-semibold text-ink-900">{{ $fmtCount($store['total_orders']) }}</td>
                                    <td class="text-right text-ink-800">{{ $fmtCount($store['sales_orders']) }}</td>
                                    <td class="text-right text-ink-800">{{ $fmtCount($store['items_sold']) }}</td>
                                    <td class="text-right text-xs font-semibold text-ink-900">
                                        @if ($store['revenue_by_currency'] === [])
                                            <span class="text-ink-400">—</span>
                                        @else
                                            @foreach ($store['revenue_by_currency'] as $currency => $amount)
                                                <span class="block">{{ $fmt($amount, $currency) }}</span>
                                            @endforeach
                                        @endif
                                    </td>
                                    <td class="text-right text-xs text-ink-600">{{ $fmtCount($store['products']) }} / {{ $fmtCount($store['stock']) }}</td>
                                    <td class="text-right">
                                        <a href="{{ route('analytics.index', array_merge($rangeQuery, ['shop' => $st->id])) }}" class="btn btn-secondary btn-sm">Analisis</a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>

        {{-- Catatan metrik --}}
        <details class="card px-5 py-4 sm:px-6">
            <summary class="flex cursor-pointer list-none items-center justify-between gap-3 text-sm font-semibold text-ink-800">
                <span class="inline-flex items-center gap-2"><i data-lucide="info" class="h-4 w-4 text-forest-700" aria-hidden="true"></i> Definisi metrik &amp; batasan perhitungan</span>
                <span class="text-xs font-medium text-forest-700">Lihat penjelasan</span>
            </summary>
            <div class="mt-4 grid gap-4 text-[13px] leading-relaxed text-ink-600 md:grid-cols-2">
                <div class="space-y-2">
                    <p><span class="font-semibold text-ink-900">Total Revenue</span> — Σ <span class="mono">orders.total_amount</span> dari pesanan sukses penjualan. Nilai ini bukan net revenue: komisi, biaya layanan, dan potongan marketplace lain tidak tersedia di Order API.</p>
                    <p><span class="font-semibold text-ink-900">Successful Orders</span> — pesanan dengan <span class="mono">status_group</span> pending (READY_TO_SHIP, PROCESSED, RETRY_SHIP), shipping (SHIPPED, TO_CONFIRM_RECEIVE), atau completed (COMPLETED). UNPAID, IN_CANCEL, CANCELLED, TO_RETURN, dan status tak dikenal tidak dihitung.</p>
                    <p><span class="font-semibold text-ink-900">Total Products Sold</span> — Σ <span class="mono">orders.items_quantity</span> dari pesanan sukses.</p>
                </div>
                <div class="space-y-2">
                    <p><span class="font-semibold text-ink-900">Daily / Weekly / Monthly Sales</span> — agregasi <span class="mono">order_created_at</span> per hari, per minggu (mulai Senin), dan per bulan, dihitung per mata uang.</p>
                    <p><span class="font-semibold text-ink-900">Average Order Value</span> — Total Revenue ÷ Successful Orders, dihitung terpisah per mata uang.</p>
                    <p><span class="font-semibold text-ink-900">Store Performance</span> — metrik yang sama dihitung per toko. Snapshot produk &amp; stok ({{ $fmtCount($p['total']) }} produk, {{ $fmtCount($p['stock']) }} stok) mengikuti kondisi terkini, tidak dibatasi periode.</p>
                </div>
            </div>
        </details>
    </div>
@endsection
