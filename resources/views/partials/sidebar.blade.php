
@php
    $user = auth()->user();
    $initials = $user ? strtoupper(mb_substr($user->name, 0, 2)) : 'TC';
    $attention = $navAttentionCount ?? 0;

    $groups = [
        'Utama' => [
            ['label' => 'Dashboard', 'icon' => 'layout-dashboard', 'route' => 'dashboard', 'active' => request()->routeIs('dashboard'), 'keywords' => 'ringkasan utama home'],
            ['label' => 'Toko Terhubung', 'icon' => 'store', 'route' => 'shops.index', 'active' => request()->routeIs('shops.*'), 'badge' => $attention, 'keywords' => 'shops toko marketplace'],
            ['label' => 'Koneksi Toko', 'icon' => 'plug-zap', 'route' => 'connections.index', 'active' => request()->routeIs('connections.*') || request()->routeIs('integrations.*') || request()->routeIs('mock.consent*'), 'keywords' => 'connections integrasi oauth'],
        ],
        'Operasional' => [
            ['label' => 'Orders', 'icon' => 'shopping-bag', 'route' => 'orders.index', 'active' => request()->routeIs('orders.*'), 'keywords' => 'pesanan order'],
            ['label' => 'Tracking', 'icon' => 'truck', 'route' => 'tracking.index', 'active' => request()->routeIs('tracking.*'), 'keywords' => 'pelacakan pengiriman resi'],
            ['label' => 'Products', 'icon' => 'package', 'route' => 'products.index', 'active' => request()->routeIs('products.*'), 'keywords' => 'produk katalog barang'],
            ['label' => 'Inventory', 'icon' => 'warehouse', 'route' => 'inventory.index', 'active' => request()->routeIs('inventory.*'), 'keywords' => 'stok inventori gudang'],
            ['label' => 'Analytics', 'icon' => 'chart-column', 'route' => 'analytics.index', 'active' => request()->routeIs('analytics.*'), 'keywords' => 'analitik laporan penjualan'],
        ],
        'Sistem' => [
            ['label' => 'Riwayat Aktivitas', 'icon' => 'scroll-text', 'route' => 'logs.index', 'active' => request()->routeIs('logs.*'), 'keywords' => 'log logs aktivitas'],
            ['label' => 'Pengaturan', 'icon' => 'settings', 'route' => 'settings.index', 'active' => request()->routeIs('settings.*'), 'keywords' => 'settings pengaturan profil'],
        ],
    ];

    $allMenuSearch = collect($groups)->flatten(1)
        ->map(fn ($item) => strtolower($item['label'].' '.$item['route'].' '.($item['keywords'] ?? '')))
        ->implode(' ');
@endphp

<aside
    x-data="{ query: '' }"
    class="fixed inset-y-0 left-0 z-50 flex w-[260px] -translate-x-full flex-col border-r border-ink-200/70 bg-white text-ink-900 shadow-card transition-transform duration-300 ease-out lg:translate-x-0"
    :class="sidebarOpen ? 'translate-x-0' : '-translate-x-full'"
    aria-label="Navigasi utama"
>
    {{-- Background decoration: mempertahankan style lama --}}
    <div class="pointer-events-none absolute inset-0 bg-dots opacity-60" aria-hidden="true"></div>
    <div class="pointer-events-none absolute -left-24 top-1/3 h-64 w-64 rounded-full bg-forest-100/60 blur-3xl" aria-hidden="true"></div>

    {{-- Brand --}}
    <div class="relative flex h-[76px] shrink-0 items-center justify-between px-5">
        <a href="{{ route('dashboard') }}" class="group flex items-center gap-3 rounded-xl focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-forest-400">
            <img
                src="{{ asset('images/tutax-logo.png') }}"
                alt="Tutax"
                class="h-9 w-auto object-contain"
            >

            <span class="leading-none">
                <span class="block text-[15px] font-extrabold tracking-tight text-forest-800">
                    Tutax Solutions
                </span>
                <span class="mt-1.5 block text-[9px] font-semibold uppercase tracking-[0.22em] text-ink-400">
                    Commerce
                </span>
            </span>
        </a>

        <button
            type="button"
            class="rounded-lg p-2 text-ink-400 transition hover:bg-forest-50 hover:text-forest-700 lg:hidden"
            @click="sidebarOpen = false"
            aria-label="Tutup navigasi"
        >
            <i data-lucide="x" class="h-5 w-5" aria-hidden="true"></i>
        </button>
    </div>

    {{-- Search --}}
    <div class="relative px-4 pb-4 pt-1">
        <div class="relative">
            <i data-lucide="search" class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-ink-400" aria-hidden="true"></i>

            <input
                type="search"
                x-model.trim="query"
                @keydown.escape="query = ''"
                placeholder="Cari menu..."
                aria-label="Cari menu"
                class="input h-10 w-full rounded-xl pl-9 pr-8 text-xs"
            >

            <button
                type="button"
                x-show="query"
                x-cloak
                @click="query = ''"
                class="absolute inset-y-0 right-0 flex items-center px-2.5 text-ink-400 transition hover:text-ink-700"
                aria-label="Hapus pencarian"
            >
                <i data-lucide="x" class="h-3.5 w-3.5" aria-hidden="true"></i>
            </button>
        </div>
    </div>

    {{-- Navigation --}}
    <nav class="relative min-h-0 flex-1 overflow-y-auto px-3 pb-5 scrollbar-thin">
        @foreach ($groups as $groupLabel => $items)
            @php
                $groupSearch = collect($items)
                    ->map(fn ($item) => strtolower($item['label'].' '.$item['route'].' '.($item['keywords'] ?? '')))
                    ->implode(' ');
            @endphp

            <div
                class="mb-5"
                x-show="!query || '{{ addslashes($groupSearch) }}'.includes(query.toLowerCase())"
            >
                <p class="mb-2 px-3 text-[10px] font-bold uppercase tracking-[0.16em] text-ink-400">
                    {{ $groupLabel }}
                </p>

                <ul class="space-y-1">
                    @foreach ($items as $item)
                        @php
                            $itemSearch = strtolower($item['label'].' '.$item['route'].' '.($item['keywords'] ?? ''));
                        @endphp

                        <li x-show="!query || '{{ addslashes($itemSearch) }}'.includes(query.toLowerCase())">
                            <a
                                href="{{ route($item['route']) }}"
                                class="nav-link {{ $item['active'] ? 'nav-link-active' : '' }}"
                                @if ($item['active']) aria-current="page" @endif
                            >
                                <i
                                    data-lucide="{{ $item['icon'] }}"
                                    class="h-[18px] w-[18px] shrink-0 {{ $item['active'] ? 'text-forest-600' : 'text-ink-400' }}"
                                    aria-hidden="true"
                                ></i>

                                <span class="min-w-0 flex-1 truncate">
                                    {{ $item['label'] }}
                                </span>

                                @if (!empty($item['badge']))
                                    <span class="inline-flex min-w-5 items-center justify-center rounded-full bg-red-500/90 px-1.5 py-0.5 text-[10px] font-bold leading-none text-white">
                                        {{ $item['badge'] }}
                                    </span>
                                @endif
                            </a>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endforeach

        <div
            x-show="query && !'{{ addslashes($allMenuSearch) }}'.includes(query.toLowerCase())"
            x-cloak
            class="px-3 pt-5 text-center"
        >
            <p class="text-xs text-ink-500">Menu tidak ditemukan.</p>
        </div>
    </nav>

    {{-- User profile: style lama, proporsi lebih compact --}}
    <div class="relative shrink-0 border-t border-ink-200/70 p-3">
        <div class="flex items-center gap-3 rounded-xl px-2 py-2">
            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-forest-600 text-xs font-bold text-white">
                {{ $initials }}
            </span>

            <span class="min-w-0 flex-1 leading-tight">
                <span class="block truncate text-sm font-semibold text-ink-900">
                    {{ $user?->name ?? 'Pengguna' }}
                </span>
                <span class="mt-0.5 block truncate text-[11px] text-ink-500">
                    {{ $user?->email ?? '' }}
                </span>
            </span>
        </div>
    </div>
</aside>
