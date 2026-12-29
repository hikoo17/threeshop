@extends('layouts.app')

@section('title', $module['title'])
@section('subtitle', $module['subtitle'])

@php
    $accentTiles = [
        'forest' => 'bg-forest-50 text-forest-700 ring-forest-600/10',
        'zest' => 'bg-zest-100 text-forest-800 ring-zest-700/10',
        'amber' => 'bg-amber-50 text-amber-700 ring-amber-600/10',
        'blue' => 'bg-sky-50 text-sky-700 ring-sky-600/10',
    ];
    $tile = $accentTiles[$module['accent'] ?? 'forest'] ?? $accentTiles['forest'];

    $otherModules = [
        'orders' => ['label' => 'Order', 'icon' => 'shopping-bag', 'route' => 'orders', 'subtitle' => 'Pusat pesanan lintas marketplace'],
        'products' => ['label' => 'Produk', 'icon' => 'package', 'route' => 'products', 'subtitle' => 'Katalog produk terpusat'],
        'inventory' => ['label' => 'Inventory', 'icon' => 'warehouse', 'route' => 'inventory', 'subtitle' => 'Pemantauan stok multi-toko'],
        'analytics' => ['label' => 'Analytics & Reports', 'icon' => 'chart-column', 'route' => 'analytics', 'subtitle' => 'Laporan performa penjualan'],
    ];
@endphp

@section('content')
    <div class="space-y-5">
        {{-- Header modul --}}
        <section class="card card-pad">
            <div class="flex flex-col gap-5 lg:flex-row lg:items-start lg:justify-between">
                <div class="flex min-w-0 items-start gap-4">
                    <span class="flex h-14 w-14 shrink-0 items-center justify-center rounded-2xl ring-1 ring-inset {{ $tile }}">
                        <i data-lucide="{{ $module['icon'] }}" class="h-7 w-7" aria-hidden="true"></i>
                    </span>
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <h2 class="text-xl font-extrabold tracking-tight text-ink-900">{{ $module['title'] }}</h2>
                            <x-ui.badge tone="neutral" icon="compass">Fondasi modul</x-ui.badge>
                            <x-ui.badge tone="warning" icon="circle-slash">Belum terhubung API</x-ui.badge>
                        </div>
                        <p class="mt-1.5 max-w-2xl text-sm leading-relaxed text-ink-500">{{ $module['description'] }}</p>
                        <p class="mt-3 text-xs text-ink-500">
                            <span class="font-semibold text-ink-700">Status:</span> {{ $module['status'] }}
                        </p>
                    </div>
                </div>

                <div class="flex shrink-0 flex-wrap items-center gap-2">
                    <a href="{{ route('connections.index') }}" class="btn btn-primary btn-sm">
                        <i data-lucide="plug-zap" class="h-4 w-4" aria-hidden="true"></i>
                        Marketplace Connections
                    </a>
                    <a href="{{ route('shops.index') }}" class="btn btn-secondary btn-sm">
                        <i data-lucide="store" class="h-4 w-4" aria-hidden="true"></i>
                        Kelola Toko
                    </a>
                </div>
            </div>
        </section>

        {{-- Pernyataan jujur tentang status modul --}}
        <x-ui.alert tone="info">
            <p class="font-semibold">Halaman ini adalah fondasi modul, belum terhubung ke API {{ $module['title'] }} Shopee atau TikTok Shop.</p>
            <p class="mt-1 text-[13px] leading-relaxed">
                Tutax Commerce tidak menampilkan data pesanan, produk, stok, atau penjualan yang dibuat-buat. Data di bawah ini adalah
                ringkasan nyata dari toko dan koneksi yang sudah Anda hubungkan. Isi modul akan tersedia setelah endpoint resmi
                marketplace terverifikasi dan scope aplikasi disetujui.
            </p>
        </x-ui.alert>

        {{-- Ringkasan nyata yang tersedia saat ini --}}
        <section aria-label="Ringkasan data nyata">
            <div class="mb-3">
                <h2 class="section-title">Yang sudah bisa dipantau sekarang</h2>
                <p class="section-subtitle">Angka diambil langsung dari database untuk akun Anda.</p>
            </div>

            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <div class="card flex items-center gap-4 p-4 sm:p-5">
                    <span class="icon-tile bg-forest-50 text-forest-700 ring-1 ring-inset ring-forest-600/10">
                        <i data-lucide="store" class="h-5 w-5" aria-hidden="true"></i>
                    </span>
                    <div class="min-w-0">
                        <p class="eyebrow">Toko Aktif</p>
                        <p class="mt-0.5 text-2xl font-extrabold tracking-tight text-ink-900">{{ $snapshot['active_shops'] }}</p>
                    </div>
                </div>

                <div class="card flex items-center gap-4 p-4 sm:p-5">
                    <span class="icon-tile bg-sky-50 text-sky-700 ring-1 ring-inset ring-sky-600/10">
                        <i data-lucide="plug-zap" class="h-5 w-5" aria-hidden="true"></i>
                    </span>
                    <div class="min-w-0">
                        <p class="eyebrow">Koneksi Aktif</p>
                        <p class="mt-0.5 text-2xl font-extrabold tracking-tight text-ink-900">{{ $snapshot['active_connections'] }}</p>
                    </div>
                </div>

                <div class="card flex items-center gap-4 p-4 sm:p-5">
                    <span class="icon-tile bg-amber-50 text-amber-700 ring-1 ring-inset ring-amber-600/10">
                        <i data-lucide="refresh-cw" class="h-5 w-5" aria-hidden="true"></i>
                    </span>
                    <div class="min-w-0">
                        <p class="eyebrow">Sinkron Terakhir</p>
                        @if ($snapshot['last_sync'])
                            <p class="mt-0.5 text-sm font-bold text-ink-900">
                                <x-ui.datetime :value="$snapshot['last_sync']" relative />
                            </p>
                            <p class="text-[11px] text-ink-500">
                                <x-ui.datetime :value="$snapshot['last_sync']" />
                            </p>
                        @else
                            <p class="mt-0.5 text-sm font-bold text-ink-900">Belum pernah</p>
                            <p class="text-[11px] text-ink-500">Menunggu toko terhubung</p>
                        @endif
                    </div>
                </div>

                <div class="card flex items-center gap-4 p-4 sm:p-5">
                    <span class="icon-tile bg-zest-100 text-forest-800 ring-1 ring-inset ring-zest-700/10">
                        <i data-lucide="scroll-text" class="h-5 w-5" aria-hidden="true"></i>
                    </span>
                    <div class="min-w-0">
                        <p class="eyebrow">Log Hari Ini</p>
                        <p class="mt-0.5 text-2xl font-extrabold tracking-tight text-ink-900">{{ $snapshot['logs_today'] }}</p>
                        <a href="{{ route('logs.index') }}" class="text-[11px] font-semibold text-forest-700 hover:text-forest-900">Buka Sync Logs</a>
                    </div>
                </div>
            </div>
        </section>

        <div class="grid gap-5 xl:grid-cols-3">
            {{-- Rencana modul --}}
            <section class="card xl:col-span-2">
                <div class="flex items-center justify-between gap-2 border-b border-ink-200/70 px-5 py-4 sm:px-6">
                    <div>
                        <h2 class="section-title">Rencana isi modul {{ $module['title'] }}</h2>
                        <p class="section-subtitle">Fitur yang akan dibangun di atas fondasi ini.</p>
                    </div>
                    <x-ui.badge tone="neutral" icon="sparkles">Roadmap</x-ui.badge>
                </div>

                <ol class="divide-y divide-ink-100">
                    @foreach ($module['planned'] as $index => $item)
                        <li class="flex items-start gap-3.5 px-5 py-4 sm:px-6">
                            <span class="mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-ink-100 text-[11px] font-bold text-ink-600">
                                {{ $index + 1 }}
                            </span>
                            <p class="min-w-0 flex-1 text-sm leading-relaxed text-ink-700">{{ $item }}</p>
                            <x-ui.badge tone="neutral" icon="clock" class="mt-0.5">Direncanakan</x-ui.badge>
                        </li>
                    @endforeach
                </ol>

                <div class="border-t border-ink-200/70 px-5 py-4 sm:px-6">
                    <p class="flex items-start gap-2 text-xs leading-relaxed text-ink-500">
                        <i data-lucide="info" class="mt-0.5 h-4 w-4 shrink-0 text-ink-400" aria-hidden="true"></i>
                        <span>
                            Penarikan data hanya akan diaktifkan setelah endpoint resmi terverifikasi dan tercatat di dokumentasi integrasi.
                            Sampai saat itu, modul ini tidak menjalankan job sinkronisasi {{ strtolower($module['title']) }} dan tidak menyimpan data contoh.
                        </span>
                    </p>
                </div>
            </section>

            {{-- Modul lain & tautan cepat --}}
            <div class="space-y-5">
                <section class="card">
                    <div class="border-b border-ink-200/70 px-5 py-4">
                        <h2 class="section-title">Modul fondasi lainnya</h2>
                        <p class="section-subtitle">Status yang sama jujurnya.</p>
                    </div>
                    <ul class="divide-y divide-ink-100">
                        @foreach ($otherModules as $key => $other)
                            <li>
                                <a href="{{ route($other['route']) }}" class="flex items-center gap-3 px-5 py-3.5 transition hover:bg-forest-50/50">
                                    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-ink-100 text-ink-600">
                                        <i data-lucide="{{ $other['icon'] }}" class="h-[18px] w-[18px]" aria-hidden="true"></i>
                                    </span>
                                    <span class="min-w-0 flex-1">
                                        <span class="block truncate text-sm font-semibold {{ $key === $moduleKey ? 'text-forest-800' : 'text-ink-900' }}">
                                            {{ $other['label'] }}
                                            @if ($key === $moduleKey)
                                                <span class="ml-1 text-[11px] font-semibold text-forest-600">(halaman ini)</span>
                                            @endif
                                        </span>
                                        <span class="block truncate text-xs text-ink-500">{{ $other['subtitle'] }}</span>
                                    </span>
                                    <i data-lucide="arrow-up-right" class="h-4 w-4 shrink-0 text-ink-400" aria-hidden="true"></i>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </section>

                <section class="card card-pad">
                    <h2 class="section-title">Sambil menunggu</h2>
                    <p class="mt-1 text-sm leading-relaxed text-ink-500">
                        Semua yang sudah berfungsi penuh bisa Anda pakai sekarang: koneksi OAuth, manajemen toko, refresh token, sinkronisasi toko, dan audit log.
                    </p>
                    <div class="mt-4 flex flex-col gap-2">
                        <a href="{{ route('connections.index') }}" class="btn btn-primary btn-sm justify-center">
                            <i data-lucide="plug-zap" class="h-4 w-4" aria-hidden="true"></i>
                            Buka Marketplace Connections
                        </a>
                        <a href="{{ route('shops.index') }}" class="btn btn-secondary btn-sm justify-center">
                            <i data-lucide="store" class="h-4 w-4" aria-hidden="true"></i>
                            Lihat semua toko
                        </a>
                        <a href="{{ route('logs.index') }}" class="btn btn-ghost btn-sm justify-center">
                            <i data-lucide="scroll-text" class="h-4 w-4" aria-hidden="true"></i>
                            Lihat Sync Logs
                        </a>
                    </div>
                </section>
            </div>
        </div>
    </div>
@endsection
