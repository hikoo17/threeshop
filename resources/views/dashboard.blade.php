@extends('layouts.app')

@section('title', 'Dashboard')
@section('subtitle', 'Ringkasan pesanan, penjualan, produk & stok dari data Shopee Open Platform')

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
    $selectedUnsupported = $selectedShop && (! $selectedShop->is_mock && $selectedShop->marketplace?->code !== 'shopee');
    $selectedIsMock = $selectedShop && $selectedShop->is_mock;
    $productsLink = fn (array $params = []) => route('products.index', $params);

    $orderTiles = [
        ['key' => 'total', 'label' => 'Total Orders', 'value' => $o['total'], 'icon' => 'shopping-bag', 'tone' => 'forest', 'link' => $ordersLink(), 'def' => 'Semua pesanan yang dibuat pada periode terpilih (semua status, termasuk belum dibayar, batal, dan return).'],
        ['key' => 'unpaid', 'label' => 'Unpaid', 'value' => $o['unpaid'], 'icon' => 'clock', 'tone' => 'amber', 'link' => $ordersLink(['group' => 'unpaid']), 'def' => 'Status UNPAID — pesanan dibuat tetapi pembayaran belum diterima.'],
        ['key' => 'pending', 'label' => 'Pending', 'value' => $o['pending'], 'icon' => 'loader-circle', 'tone' => 'sky', 'link' => $ordersLink(['group' => 'pending']), 'def' => 'Perlu diproses penjual: READY_TO_SHIP, PROCESSED, RETRY_SHIP (sudah dibayar, belum diserahkan ke kurir).'],
        ['key' => 'ready', 'label' => 'Ready to Ship', 'value' => $o['ready_to_ship'], 'icon' => 'inbox', 'tone' => 'sky', 'link' => $ordersLink(['status' => 'READY_TO_SHIP']), 'def' => 'Subset Pending berstatus READY_TO_SHIP — siap dikemas dan dikirim.'],
        ['key' => 'shipping', 'label' => 'Shipping', 'value' => $o['shipping'], 'icon' => 'truck', 'tone' => 'violet', 'link' => $ordersLink(['group' => 'shipping']), 'def' => 'SHIPPED dan TO_CONFIRM_RECEIVE — paket sudah diserahkan ke kurir / menunggu konfirmasi penerimaan.'],
        ['key' => 'completed', 'label' => 'Completed', 'value' => $o['completed'], 'icon' => 'check', 'tone' => 'emerald', 'link' => $ordersLink(['group' => 'completed']), 'def' => 'Status COMPLETED — pesanan selesai.'],
        ['key' => 'cancelled', 'label' => 'Cancelled', 'value' => $o['cancelled'], 'icon' => 'circle-slash', 'tone' => 'red', 'link' => $ordersLink(['group' => 'cancelled']), 'def' => 'CANCELLED dan IN_CANCEL — dibatalkan atau pembatalan sedang diproses. Tidak dihitung sebagai penjualan.'],
        ['key' => 'return', 'label' => 'Return / Refund', 'value' => $o['return'], 'icon' => 'rotate-cw', 'tone' => 'red', 'link' => $ordersLink(['group' => 'return']), 'def' => 'Status TO_RETURN — dalam proses pengembalian barang/dana. Tidak dihitung sebagai penjualan.'],
    ];

    $toneMap = [
        'forest' => ['bg-forest-50 text-forest-700 ring-forest-600/10', 'text-ink-900'],
        'amber' => ['bg-amber-50 text-amber-700 ring-amber-600/10', 'text-ink-900'],
        'sky' => ['bg-sky-50 text-sky-700 ring-sky-600/10', 'text-ink-900'],
        'violet' => ['bg-violet-50 text-violet-700 ring-violet-600/10', 'text-ink-900'],
        'emerald' => ['bg-emerald-50 text-emerald-700 ring-emerald-600/10', 'text-ink-900'],
        'red' => ['bg-red-50 text-red-700 ring-red-600/10', 'text-ink-900'],
    ];

    $tokenTotal = array_sum($tokenStats);
    $validShare = $tokenTotal > 0 ? (int) round(($tokenStats['valid'] / $tokenTotal) * 100) : 0;
    $issuesCount = $connectionStats['needs_reauth'] + $connectionStats['error'] + $attentionShops->count();
@endphp

@section('content')
    <div class="space-y-6">
        {{-- Hero ringkas --}}
        <section class="relative overflow-hidden rounded-3xl bg-forest-950 px-6 py-6 text-white shadow-pop sm:px-8">
            <div class="pointer-events-none absolute inset-0 bg-dots opacity-60" aria-hidden="true"></div>
            <div class="pointer-events-none absolute -right-24 -top-28 h-72 w-72 rounded-full bg-forest-600/40 blur-3xl" aria-hidden="true"></div>
            <div class="pointer-events-none absolute -bottom-32 left-1/3 h-64 w-64 rounded-full bg-zest-500/10 blur-3xl" aria-hidden="true"></div>

            <div class="relative flex flex-col gap-5 lg:flex-row lg:items-center lg:justify-between">
                <div class="max-w-2xl">
                    <span class="inline-flex items-center gap-2 rounded-full border border-white/10 bg-white/5 px-3 py-1 text-[11px] font-semibold uppercase tracking-[0.14em] text-zest-300">
                        <span class="h-1.5 w-1.5 rounded-full bg-zest-400"></span>
                        {{ now()->locale('id')->translatedFormat('l, d F Y') }}
                        &middot; {{ $range->start->locale('id')->translatedFormat('d M') }} – {{ $range->end->locale('id')->translatedFormat('d M Y') }}
                    </span>
                    <h2 class="mt-3 text-2xl font-extrabold tracking-tight sm:text-[26px]">{{ $greeting }}, {{ $firstName }}.</h2>
                    <p class="mt-1.5 max-w-xl text-sm leading-relaxed text-forest-100/70">
                        @if ($selectedShop)
                            Menampilkan data toko <span class="font-semibold text-white">{{ $selectedShop->name }}</span>
                            @if ($selectedShop->is_mock)
                                <span class="font-semibold text-violet-300">(simulasi)</span>
                            @else
                                &middot; {{ $selectedShop->marketplace?->name }}
                            @endif
                        @else
                            Menampilkan data <span class="font-semibold text-white">semua toko Shopee nyata</span> milik Anda.
                        @endif
                        &middot; Sinkron terakhir:
                        <span class="font-semibold text-white">{{ $commerceLastSync ? $commerceLastSync->locale('id')->diffForHumans() : 'belum pernah' }}</span>.
                    </p>
                    @if ($excludedMock > 0 || $excludedOther > 0)
                        <p class="mt-3 inline-flex items-start gap-2 rounded-xl border border-white/10 bg-white/5 px-3 py-2 text-xs leading-relaxed text-forest-100/75">
                            <i data-lucide="flask-conical" class="mt-0.5 h-3.5 w-3.5 shrink-0 text-violet-300" aria-hidden="true"></i>
                            <span>
                                @if ($excludedMock > 0)<span class="font-semibold text-white">{{ $excludedMock }} toko simulasi</span>@endif
                                @if ($excludedMock > 0 && $excludedOther > 0) dan @endif
                                @if ($excludedOther > 0)<span class="font-semibold text-white">{{ $excludedOther }} toko non-Shopee</span>@endif
                                tidak dihitung pada statistik commerce. Data di halaman ini berasal dari snapshot API Shopee Open Platform.
                            </span>
                        </p>
                    @endif
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <a href="{{ route('logs.index') }}" class="btn border border-white/15 bg-white/5 text-white hover:bg-white/10 focus-visible:ring-zest-400">
                        <i data-lucide="scroll-text" class="h-4 w-4" aria-hidden="true"></i>
                        Sync Logs
                    </a>
                    <a href="#koneksi" class="btn border border-white/15 bg-white/5 text-white hover:bg-white/10 focus-visible:ring-zest-400">
                        <i data-lucide="shield-check" class="h-4 w-4" aria-hidden="true"></i>
                        Kesehatan Koneksi
                        @if ($issuesCount > 0)
                            <span class="ml-0.5 rounded-full bg-amber-400/90 px-1.5 py-0.5 text-[10px] font-bold text-forest-950">{{ $issuesCount }}</span>
                        @endif
                    </a>
                </div>
            </div>
        </section>

        {{-- Peringatan konteks toko --}}
        @if (! $hasCommerceShops)
            <x-ui.alert tone="warning">
                @if ($selectedIsMock)
                    Toko yang dipilih adalah <span class="font-semibold">toko simulasi</span>. Modul commerce hanya menampilkan data dari koneksi Shopee nyata. Pilih <span class="font-semibold">Semua Toko</span> atau toko Shopee nyata pada selector di atas.
                @elseif ($selectedUnsupported)
                    Toko yang dipilih berasal dari <span class="font-semibold">{{ $selectedShop->marketplace?->name }}</span>. Integrasi data commerce baru tersedia untuk Shopee; pilih toko Shopee nyata atau Semua Toko.
                @else
                    Belum ada toko Shopee nyata yang terhubung. Hubungkan akun Shopee Anda, lalu jalankan sinkronisasi agar dashboard terisi data pesanan, produk, dan penjualan.
                    <a href="{{ route('connections.index') }}" class="font-semibold underline">Buka Marketplace Connections</a>.
                @endif
            </x-ui.alert>
        @endif

        {{-- Filter rentang tanggal --}}
        <section class="card px-5 py-4 sm:px-6">
            <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                <div>
                    <p class="eyebrow">Periode analisis</p>
                    <p class="mt-0.5 text-xs text-ink-500">Tanggal pesanan mengikuti <span class="mono">create_time</span> dari Shopee. Data mengikuti rentang yang sudah disinkronkan ke database.</p>
                </div>
                @if ($commerceLastSync)
                    <x-ui.badge tone="forest" icon="database">Snapshot {{ $commerceLastSync->format('d M Y H:i') }}</x-ui.badge>
                @endif
            </div>
            @include('partials.range-filter', ['range' => $range, 'presets' => \App\Support\DateRange::PRESETS])
        </section>

        {{-- ============================ ORDER STATS ============================ --}}
        <section aria-labelledby="order-stats-title">
            <div class="mb-3 flex flex-wrap items-end justify-between gap-2">
                <div>
                    <h2 id="order-stats-title" class="section-title">Order Statistics</h2>
                    <p class="section-subtitle">Jumlah pesanan pada periode terpilih berdasarkan status pesanan Shopee. Klik kartu untuk melihat daftar pesanannya.</p>
                </div>
                <a href="{{ $ordersLink() }}" class="inline-flex items-center gap-1 text-xs font-semibold text-forest-700 hover:text-forest-900">
                    Semua pesanan <i data-lucide="arrow-right" class="h-3.5 w-3.5" aria-hidden="true"></i>
                </a>
            </div>
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ($orderTiles as $tile)
                    @php [$tileTone, $valueTone] = $toneMap[$tile['tone']] ?? $toneMap['forest']; @endphp
                    <a href="{{ $tile['link'] }}" class="card group relative block p-4 transition hover:-translate-y-0.5 hover:border-forest-300 hover:shadow-pop" title="{{ $tile['def'] }}">
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                <p class="eyebrow">{{ $tile['label'] }}</p>
                                <p class="mt-2 text-[26px] font-extrabold leading-none tracking-tight {{ $valueTone }}">{{ $fmtCount($tile['value']) }}</p>
                            </div>
                            <span class="icon-tile ring-1 ring-inset {{ $tileTone }}">
                                <i data-lucide="{{ $tile['icon'] }}" class="h-[18px] w-[18px]" aria-hidden="true"></i>
                            </span>
                        </div>
                        <p class="mt-3 line-clamp-2 text-[11px] leading-relaxed text-ink-500">{{ $tile['def'] }}</p>
                    </a>
                @endforeach
            </div>
        </section>

        {{-- ============================ SALES STATS ============================ --}}
        <section aria-labelledby="sales-stats-title">
            <div class="mb-3">
                <h2 id="sales-stats-title" class="section-title">Sales Statistics</h2>
                <p class="section-subtitle">Hanya pesanan yang sudah dibayar dan tidak dibatalkan / return-refund yang dihitung sebagai penjualan berhasil.</p>
            </div>
            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <div class="card card-pad">
                    <div class="flex items-center justify-between">
                        <span class="eyebrow">Total Revenue (Nilai Pesanan)</span>
                        <span class="icon-tile bg-emerald-50 text-emerald-700 ring-1 ring-inset ring-emerald-600/10"><i data-lucide="coins" class="h-5 w-5" aria-hidden="true"></i></span>
                    </div>
                    @if ($s['revenue_by_currency'] === [])
                        <p class="mt-4 text-2xl font-extrabold tracking-tight text-ink-900">—</p>
                        <p class="mt-2 text-xs text-ink-500">Belum ada pesanan tercatat pada periode ini.</p>
                    @else
                        <div class="mt-3 space-y-1">
                            @foreach ($s['revenue_by_currency'] as $currency => $amount)
                                <p class="text-[22px] font-extrabold leading-tight tracking-tight text-ink-900">{{ $fmt($amount, $currency) }}</p>
                            @endforeach
                        </div>
                        <p class="mt-2 text-xs leading-relaxed text-ink-500">Σ <span class="mono">total_amount</span> pesanan tercatat. <span class="font-semibold text-ink-700">Bukan omzet bersih</span> — biaya layanan/komisi marketplace belum dikurangkan.</p>
                    @endif
                </div>
                <div class="card card-pad">
                    <div class="flex items-center justify-between">
                        <span class="eyebrow">Total Sales</span>
                        <span class="icon-tile bg-sky-50 text-sky-700 ring-1 ring-inset ring-sky-600/10"><i data-lucide="shopping-bag" class="h-5 w-5" aria-hidden="true"></i></span>
                    </div>
                    <p class="mt-4 text-3xl font-extrabold tracking-tight text-ink-900">{{ $fmtCount($s['total_sales']) }}</p>
                    <p class="mt-2 text-xs leading-relaxed text-ink-500">Jumlah pesanan sukses penjualan: Ready to Ship, Processed, Retry Ship, Shipped, To Confirm Receive, Completed.</p>
                </div>
                <div class="card card-pad">
                    <div class="flex items-center justify-between">
                        <span class="eyebrow">Total Items Sold</span>
                        <span class="icon-tile bg-violet-50 text-violet-700 ring-1 ring-inset ring-violet-600/10"><i data-lucide="package" class="h-5 w-5" aria-hidden="true"></i></span>
                    </div>
                    <p class="mt-4 text-3xl font-extrabold tracking-tight text-ink-900">{{ $fmtCount($s['items_sold']) }}</p>
                    <p class="mt-2 text-xs leading-relaxed text-ink-500">Total kuantitas item dari pesanan yang dihitung sebagai penjualan.</p>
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
                    <p class="mt-2 text-xs leading-relaxed text-ink-500">Nilai pesanan ÷ Total Sales, dihitung terpisah per mata uang (tidak dijumlahkan lintas mata uang).</p>
                </div>
            </div>

            <details class="card mt-4 px-5 py-4 sm:px-6">
                <summary class="flex cursor-pointer list-none items-center justify-between gap-3 text-sm font-semibold text-ink-800">
                    <span class="inline-flex items-center gap-2"><i data-lucide="info" class="h-4 w-4 text-forest-700" aria-hidden="true"></i> Definisi metrik & batasan data</span>
                    <span class="text-xs font-medium text-forest-700">Lihat penjelasan</span>
                </summary>
                <div class="mt-4 grid gap-4 text-[13px] leading-relaxed text-ink-600 md:grid-cols-2">
                    <div class="space-y-2.5">
                        <p><span class="font-semibold text-ink-900">Total Orders</span> — semua pesanan dengan <span class="mono">create_time</span> pada periode, semua status.</p>
                        <p><span class="font-semibold text-ink-900">Pending / Ready to Ship / Shipping / Completed / Cancelled / Return</span> — pemetaan langsung dari <span class="mono">order_status</span> Shopee. <span class="font-semibold text-ink-900">Pending</span> = READY_TO_SHIP + PROCESSED + RETRY_SHIP; <span class="font-semibold text-ink-900">Shipping</span> = SHIPPED + TO_CONFIRM_RECEIVE; <span class="font-semibold text-ink-900">Cancelled</span> = CANCELLED + IN_CANCEL; <span class="font-semibold text-ink-900">Return / Refund</span> = TO_RETURN.</p>
                        <p><span class="font-semibold text-ink-900">Total Revenue (Nilai Pesanan)</span> — Σ <span class="mono">total_amount</span> dari pesanan yang dihitung sebagai penjualan. Nilai ini <span class="font-semibold text-ink-900">bukan omzet bersih</span>: API order tidak memuat komisi, biaya layanan, atau potongan marketplace lain sehingga angka bersih tidak dapat dihitung dari data ini.</p>
                    </div>
                    <div class="space-y-2.5">
                        <p><span class="font-semibold text-ink-900">Total Sales</span> — jumlah pesanan pada status yang sudah dibayar dan tidak dibatalkan/dikembalikan: READY_TO_SHIP, PROCESSED, RETRY_SHIP, SHIPPED, TO_CONFIRM_RECEIVE, COMPLETED. UNPAID, IN_CANCEL, CANCELLED, TO_RETURN, dan status tak dikenal tidak dihitung.</p>
                        <p><span class="font-semibold text-ink-900">Total Items Sold</span> — Σ <span class="mono">model_quantity_purchased</span> item pada pesanan tersebut. <span class="font-semibold text-ink-900">AOV</span> = Nilai Pesanan ÷ Total Sales per mata uang.</p>
                        <p><span class="font-semibold text-ink-900">Product Statistics</span> — snapshot terkini hasil sinkronisasi produk (tidak dibatasi periode): Total Products, Active (<span class="mono">NORMAL</span>), Inactive (UNLIST/BANNED/DELETED), Total Variations (jumlah model varian), Total Stock (Σ stok aktual per varian/model), Low Stock (stok total produk 1 s.d. ambang {{ $lowStockThreshold }}), Out of Stock (stok total 0).</p>
                        <p>Nilai moneter tidak pernah dijumlahkan lintas mata uang. Sandbox Shopee dapat mengembalikan data kosong bila toko uji belum memiliki pesanan/produk.</p>
                    </div>
                </div>
            </details>
        </section>

        {{-- ============================ PRODUCT STATS ============================ --}}
        <section aria-labelledby="product-stats-title">
            <div class="mb-3 flex flex-wrap items-end justify-between gap-2">
                <div>
                    <h2 id="product-stats-title" class="section-title">Product Statistics</h2>
                    <p class="section-subtitle">Kondisi katalog & stok saat ini dari snapshot produk Shopee (bukan dibatasi rentang tanggal).</p>
                </div>
                <a href="{{ $productsLink() }}" class="inline-flex items-center gap-1 text-xs font-semibold text-forest-700 hover:text-forest-900">
                    Semua produk <i data-lucide="arrow-right" class="h-3.5 w-3.5" aria-hidden="true"></i>
                </a>
            </div>
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4 xl:grid-cols-7">
                <div class="card p-4">
                    <p class="eyebrow">Total Products</p>
                    <p class="mt-2 text-2xl font-extrabold tracking-tight text-ink-900">{{ $fmtCount($p['total']) }}</p>
                    <p class="mt-1.5 text-[11px] text-ink-500">Semua produk tersinkron</p>
                </div>
                <div class="card p-4">
                    <p class="eyebrow">Active</p>
                    <p class="mt-2 text-2xl font-extrabold tracking-tight text-emerald-700">{{ $fmtCount($p['active']) }}</p>
                    <p class="mt-1.5 text-[11px] text-ink-500">Status listing NORMAL</p>
                </div>
                <div class="card p-4">
                    <p class="eyebrow">Inactive</p>
                    <p class="mt-2 text-2xl font-extrabold tracking-tight text-ink-700">{{ $fmtCount($p['inactive']) }}</p>
                    <p class="mt-1.5 text-[11px] text-ink-500">UNLIST / BANNED / DELETED</p>
                </div>
                <div class="card p-4">
                    <p class="eyebrow">Total Variations</p>
                    <p class="mt-2 text-2xl font-extrabold tracking-tight text-ink-900">{{ $fmtCount($p['variations']) }}</p>
                    <p class="mt-1.5 text-[11px] text-ink-500">Model varian dari API</p>
                </div>
                <div class="card p-4">
                    <p class="eyebrow">Total Stock</p>
                    <p class="mt-2 text-2xl font-extrabold tracking-tight text-forest-700">{{ $fmtCount($p['stock']) }}</p>
                    <p class="mt-1.5 text-[11px] text-ink-500">Σ stok per varian/model</p>
                </div>
                <a href="{{ route('inventory.index', ['indicator' => 'low_stock']) }}" class="card p-4 transition hover:border-amber-300 hover:shadow-pop">
                    <p class="eyebrow">Low Stock</p>
                    <p class="mt-2 text-2xl font-extrabold tracking-tight text-amber-700">{{ $fmtCount($p['low_stock']) }}</p>
                    <p class="mt-1.5 text-[11px] text-ink-500">Stok 1 – {{ $lowStockThreshold }} (ambang)</p>
                </a>
                <a href="{{ route('inventory.index', ['indicator' => 'out_of_stock']) }}" class="card p-4 transition hover:border-red-300 hover:shadow-pop">
                    <p class="eyebrow">Out of Stock</p>
                    <p class="mt-2 text-2xl font-extrabold tracking-tight text-red-700">{{ $fmtCount($p['out_of_stock']) }}</p>
                    <p class="mt-1.5 text-[11px] text-ink-500">Stok total 0</p>
                </a>
            </div>
        </section>

        {{-- ============================ CHARTS ============================ --}}
        <section class="grid gap-4 xl:grid-cols-3" aria-label="Grafik penjualan dan status pesanan">
            <div class="card card-pad xl:col-span-2" x-data="{ metric: 'revenue' }">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h2 class="section-title">Grafik Penjualan per Tanggal</h2>
                        <p class="section-subtitle">Pesanan tercatat (bukan batal/refund) berdasarkan tanggal dibuat, dikelompokkan per mata uang.</p>
                    </div>
                    <div class="inline-flex rounded-lg bg-ink-100 p-0.5">
                        <button type="button" class="rounded-md px-2.5 py-1 text-xs font-semibold transition" :class="metric === 'revenue' ? 'bg-white text-ink-900 shadow-sm' : 'text-ink-500 hover:text-ink-800'" @click="metric = 'revenue'">Nilai Pesanan</button>
                        <button type="button" class="rounded-md px-2.5 py-1 text-xs font-semibold transition" :class="metric === 'orders' ? 'bg-white text-ink-900 shadow-sm' : 'text-ink-500 hover:text-ink-800'" @click="metric = 'orders'">Jumlah Pesanan</button>
                    </div>
                </div>

                @if ($daily['labels'] === [] || $s['by_currency'] === [])
                    <x-ui.empty icon="chart-column" title="Belum ada penjualan pada periode ini" description="Grafik akan terisi setelah pesanan berstatus sukses penjualan tersinkron dari Shopee untuk rentang tanggal yang dipilih." class="py-10" />
                @else
                    <div class="mt-5 space-y-6">
                        @foreach ($s['by_currency'] as $row)
                            @php $currency = $row['currency']; @endphp
                            <div>
                                <div class="mb-2 flex items-center justify-between">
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

            <div class="card card-pad">
                <h2 class="section-title">Order per Status</h2>
                <p class="section-subtitle">Distribusi seluruh pesanan pada periode berdasarkan grup status.</p>

                @if (! $commerce['has_orders'])
                    <x-ui.empty icon="shopping-bag" title="Belum ada pesanan" description="Tidak ada pesanan pada rentang tanggal ini." class="py-10" />
                @else
                    @php
                        $distTones = ['unpaid' => 'bg-amber-500', 'pending' => 'bg-sky-500', 'shipping' => 'bg-violet-500', 'completed' => 'bg-emerald-500', 'cancelled' => 'bg-red-500', 'return' => 'bg-rose-400', 'other' => 'bg-ink-400'];
                    @endphp
                    <ul class="mt-5 space-y-3.5">
                        @foreach ($commerce['status_distribution'] as $entry)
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
                    <div class="mt-5 rounded-xl bg-ink-50 px-3.5 py-3 text-[11px] leading-relaxed text-ink-500">
                        Order yang dibatalkan, belum dibayar, dan return/refund tetap tampil di distribusi ini, tetapi tidak dihitung pada Sales Statistics.
                    </div>
                @endif
            </div>
        </section>

        {{-- ============================ TOP PRODUCTS & RECENT ORDERS ============================ --}}
        <section class="grid gap-4 xl:grid-cols-2">
            <div class="card overflow-hidden">
                <div class="flex items-center justify-between gap-2 px-5 pb-3 pt-5 sm:px-6">
                    <div>
                        <h2 class="section-title">Produk Terlaris</h2>
                        <p class="section-subtitle">Berdasarkan kuantitas terjual pada pesanan tercatat di periode ini.</p>
                    </div>
                    <i data-lucide="sparkles" class="h-5 w-5 text-forest-600" aria-hidden="true"></i>
                </div>
                @if ($commerce['top_products']->isEmpty())
                    <x-ui.empty icon="package" title="Belum ada produk terjual" description="Produk terlaris dihitung dari item pada pesanan yang tercatat sebagai penjualan." class="py-10" />
                @else
                    <div class="overflow-x-auto">
                        <table class="table min-w-[560px]">
                            <thead>
                                <tr>
                                    <th scope="col">Produk</th>
                                    <th scope="col" class="text-right">Qty</th>
                                    <th scope="col" class="text-right">Nilai</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-ink-100 bg-white">
                                @foreach ($commerce['top_products'] as $row)
                                    <tr>
                                        <td>
                                            <p class="line-clamp-1 max-w-[300px] font-semibold text-ink-900">{{ $row->item_name }}</p>
                                            <p class="mt-0.5 text-[11px] text-ink-500">
                                                @if ($row->model_name) {{ $row->model_name }} &middot; @endif
                                                SKU: <span class="mono">{{ $row->sku ?: '—' }}</span> &middot; ID {{ $row->external_item_id }}
                                            </p>
                                        </td>
                                        <td class="text-right font-semibold text-ink-900">{{ $fmtCount($row->qty) }}</td>
                                        <td class="text-right font-medium text-ink-800">{{ $fmt($row->revenue, $row->cur) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>

            <div class="card overflow-hidden">
                <div class="flex items-center justify-between gap-2 px-5 pb-3 pt-5 sm:px-6">
                    <div>
                        <h2 class="section-title">Aktivitas Pesanan Terbaru</h2>
                        <p class="section-subtitle">Pesanan terbaru berdasarkan waktu dibuat pada periode terpilih.</p>
                    </div>
                    <a href="{{ $ordersLink() }}" class="text-xs font-semibold text-forest-700 hover:text-forest-900">Semua</a>
                </div>
                @if ($commerce['recent_orders']->isEmpty())
                    <x-ui.empty icon="inbox" title="Belum ada aktivitas pesanan" description="Pesanan yang tersinkron dari Shopee akan muncul di sini." class="py-10" />
                @else
                    <div class="overflow-x-auto">
                        <table class="table min-w-[560px]">
                            <thead>
                                <tr>
                                    <th scope="col">Order SN</th>
                                    <th scope="col">Toko</th>
                                    <th scope="col">Status</th>
                                    <th scope="col" class="text-right">Total</th>
                                    <th scope="col" class="text-right">Dibuat</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-ink-100 bg-white">
                                @foreach ($commerce['recent_orders'] as $recent)
                                    <tr>
                                        <td>
                                            <a href="{{ route('orders.show', $recent->id) }}" class="mono text-xs font-semibold text-forest-700 hover:text-forest-900">{{ $recent->external_order_id }}</a>
                                        </td>
                                        <td class="max-w-[140px] truncate text-xs text-ink-600">{{ $recent->shop?->name ?? '—' }}</td>
                                        <td><x-ui.badge :tone="$recent->statusTone()" dot>{{ $recent->statusLabel() }}</x-ui.badge></td>
                                        <td class="text-right text-xs font-semibold text-ink-900">{{ $fmt($recent->total_amount, $recent->currency) }}</td>
                                        <td class="text-right text-xs text-ink-500">{{ $recent->order_created_at?->format('d M H:i') ?? '—' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </section>

        {{-- ============================ STORE PERFORMANCE ============================ --}}
        <section class="card overflow-hidden">
            <div class="flex flex-wrap items-center justify-between gap-2 px-5 pb-3 pt-5 sm:px-6">
                <div>
                    <h2 class="section-title">Ringkasan Performa per Toko</h2>
                    <p class="section-subtitle">Perbandingan toko Shopee nyata pada periode terpilih. Setiap toko memakai shop context & token sendiri.</p>
                </div>
                <a href="{{ route('shops.index') }}" class="inline-flex items-center gap-1 text-xs font-semibold text-forest-700 hover:text-forest-900">
                    Connected Stores <i data-lucide="arrow-right" class="h-3.5 w-3.5" aria-hidden="true"></i>
                </a>
            </div>
            @if ($commerce['stores'] === [])
                <x-ui.empty icon="store" title="Tidak ada toko dalam konteks ini" description="Pilih Semua Toko atau toko Shopee nyata pada selector untuk melihat performa per toko." class="py-10" />
            @else
                <div class="overflow-x-auto">
                    <table class="table min-w-[880px]">
                        <thead>
                            <tr>
                                <th scope="col">Toko</th>
                                <th scope="col">Sinkronisasi</th>
                                <th scope="col" class="text-right">Total Orders</th>
                                <th scope="col" class="text-right">Sales Orders</th>
                                <th scope="col" class="text-right">Items Sold</th>
                                <th scope="col" class="text-right">Nilai Pesanan</th>
                                <th scope="col" class="text-right">Produk / Stok</th>
                                <th scope="col" class="text-right">Aksi</th>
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
                                        <div class="flex items-center gap-3">
                                            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-forest-50 text-forest-700 ring-1 ring-inset ring-forest-600/10"><i data-lucide="store" class="h-4 w-4" aria-hidden="true"></i></span>
                                            <div class="min-w-0">
                                                <a href="{{ route('shops.show', $st->id) }}" class="block max-w-[200px] truncate font-semibold text-ink-900 hover:text-forest-700">{{ $st->name }}</a>
                                                <p class="mt-0.5 text-[11px] text-ink-500">Shop ID <span class="mono">{{ $st->external_shop_id }}</span> &middot; {{ $st->region ?: '—' }}</p>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <x-ui.badge :tone="$syncTone" dot>{{ $st->syncStatusLabel() }}</x-ui.badge>
                                        <p class="mt-1 text-[11px] text-ink-500">{{ $st->last_synced_at ? $st->last_synced_at->locale('id')->diffForHumans() : 'Belum pernah' }}</p>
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
                                        <a href="{{ $ordersLink(['shop' => $st->id]) }}" class="btn btn-secondary btn-sm">Orders</a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>

        {{-- ============================ KESEHATAN KONEKSI ============================ --}}
        <section id="koneksi" class="space-y-4" aria-labelledby="connection-health-title">
            <div class="flex flex-wrap items-end justify-between gap-2">
                <div>
                    <h2 id="connection-health-title" class="section-title">Koneksi & Sinkronisasi</h2>
                    <p class="section-subtitle">Status OAuth, token, dan aktivitas sinkronisasi terakhir. Kredensial & token tidak pernah dikirim ke frontend.</p>
                </div>
                <a href="{{ route('connections.index') }}" class="inline-flex items-center gap-1 text-xs font-semibold text-forest-700 hover:text-forest-900">
                    Marketplace Connections <i data-lucide="arrow-right" class="h-3.5 w-3.5" aria-hidden="true"></i>
                </a>
            </div>

            <div class="grid gap-4 lg:grid-cols-3">
                <div class="card card-pad">
                    <div class="flex items-center justify-between">
                        <span class="eyebrow">Koneksi Marketplace</span>
                        <span class="icon-tile bg-sky-50 text-sky-700 ring-1 ring-inset ring-sky-600/10"><i data-lucide="plug-zap" class="h-5 w-5" aria-hidden="true"></i></span>
                    </div>
                    <p class="mt-3 text-3xl font-extrabold tracking-tight text-ink-900">{{ $connectionStats['total'] }}</p>
                    <p class="mt-1.5 text-xs leading-relaxed text-ink-500">
                        <span class="font-semibold text-emerald-700">{{ $connectionStats['connected'] }} terhubung</span>
                        &middot; {{ $connectionStats['needs_reauth'] }} perlu otorisasi ulang
                        &middot; {{ $connectionStats['error'] }} gangguan
                    </p>
                    <p class="mt-2 text-[11px] text-ink-500">{{ $connectionStats['live'] }} koneksi nyata &middot; {{ $connectionStats['mock'] }} simulasi &middot; {{ $totalShops }} toko aktif</p>
                </div>

                <div class="card card-pad">
                    <div class="flex items-center justify-between">
                        <span class="eyebrow">Kesehatan Token</span>
                        <span class="icon-tile bg-zest-100 text-forest-800 ring-1 ring-inset ring-zest-700/10"><i data-lucide="key-round" class="h-5 w-5" aria-hidden="true"></i></span>
                    </div>
                    <p class="mt-3 flex items-baseline gap-2">
                        <span class="text-3xl font-extrabold tracking-tight text-ink-900">{{ $tokenStats['valid'] }}</span>
                        <span class="text-xs font-medium text-ink-500">/ {{ $tokenTotal }} token aktif</span>
                    </p>
                    <div class="mt-3">
                        <div class="progress-track" role="progressbar" aria-valuenow="{{ $validShare }}" aria-valuemin="0" aria-valuemax="100" aria-label="Persentase token aktif">
                            <div class="progress-bar bg-forest-600" style="width: {{ $validShare }}%"></div>
                        </div>
                    </div>
                    <p class="mt-2 text-[11px] text-ink-500">
                        {{ $tokenStats['expiring_soon'] }} segera kedaluwarsa &middot; {{ $tokenStats['expired'] }} kedaluwarsa &middot; {{ $tokenStats['missing'] }} tidak ada
                    </p>
                </div>

                <div class="card card-pad">
                    <div class="flex items-center justify-between">
                        <span class="eyebrow">Perlu Perhatian</span>
                        <span class="icon-tile bg-amber-50 text-amber-700 ring-1 ring-inset ring-amber-600/10"><i data-lucide="shield-alert" class="h-5 w-5" aria-hidden="true"></i></span>
                    </div>
                    @if ($attentionShops->isEmpty() && $errorConnections->isEmpty())
                        <p class="mt-3 text-sm font-semibold text-emerald-700">Semua koneksi terlihat sehat.</p>
                        <p class="mt-1.5 text-xs leading-relaxed text-ink-500">Sinkronisasi otomatis berjalan lewat scheduler; token diperbarui sebelum kedaluwarsa.</p>
                    @else
                        <ul class="mt-3 space-y-2">
                            @foreach ($errorConnections->take(3) as $conn)
                                <li class="flex items-start gap-2 text-xs">
                                    <x-ui.status-badge :status="$conn->status" />
                                    <span class="min-w-0 flex-1 truncate text-ink-600">{{ $conn->name }}</span>
                                </li>
                            @endforeach
                            @foreach ($attentionShops->take(3) as $attShop)
                                <li class="flex items-start gap-2 text-xs">
                                    <x-ui.status-badge :status="$attShop->status" />
                                    <span class="min-w-0 flex-1 truncate text-ink-600">{{ $attShop->name }}</span>
                                </li>
                            @endforeach
                        </ul>
                        <a href="{{ route('shops.index') }}" class="mt-3 inline-flex items-center gap-1 text-xs font-semibold text-forest-700 hover:text-forest-900">Tindak lanjuti <i data-lucide="arrow-right" class="h-3.5 w-3.5" aria-hidden="true"></i></a>
                    @endif
                </div>
            </div>

            <div class="card overflow-hidden">
                <div class="flex items-center justify-between px-5 pb-3 pt-5 sm:px-6">
                    <div>
                        <h3 class="section-title">Aktivitas Sinkronisasi Terakhir</h3>
                        <p class="section-subtitle">Termasuk sinkronisasi data otomatis/manual, OAuth, dan refresh token.</p>
                    </div>
                    <span class="text-[11px] text-ink-500">Terakhir: {{ $lastSync ? $lastSync->locale('id')->diffForHumans() : 'belum pernah' }}</span>
                </div>
                @if ($recentLogs->isEmpty())
                    <x-ui.empty icon="scroll-text" title="Belum ada aktivitas" description="Aktivitas sinkronisasi dan koneksi akan tercatat di sini." class="py-8" />
                @else
                    <div class="overflow-x-auto">
                        <table class="table min-w-[720px]">
                            <thead>
                                <tr>
                                    <th scope="col">Waktu</th>
                                    <th scope="col">Aktivitas</th>
                                    <th scope="col">Toko</th>
                                    <th scope="col">Status</th>
                                    <th scope="col">Keterangan</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-ink-100 bg-white">
                                @foreach ($recentLogs as $log)
                                    @php
                                        $logTone = match ($log->status) { 'success' => 'success', 'warning' => 'warning', 'error' => 'danger', default => 'neutral' };
                                    @endphp
                                    <tr>
                                        <td class="whitespace-nowrap text-xs text-ink-500">{{ $log->created_at?->format('d M Y H:i') }}</td>
                                        <td class="text-xs font-semibold text-ink-900">{{ $log->typeLabel() }}</td>
                                        <td class="max-w-[160px] truncate text-xs text-ink-600">{{ $log->shop?->name ?? '—' }}</td>
                                        <td><x-ui.badge :tone="$logTone" dot>{{ $log->statusLabel() }}</x-ui.badge></td>
                                        <td class="max-w-[340px] truncate text-xs text-ink-500" title="{{ $log->message }}">{{ $log->message }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </section>
    </div>
@endsection
