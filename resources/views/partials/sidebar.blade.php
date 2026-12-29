@php
    $user = auth()->user();
    $initials = $user ? strtoupper(mb_substr($user->name, 0, 2)) : 'TC';
    $attention = $navAttentionCount ?? 0;

    $groups = [
        'Utama' => [
            ['label' => 'Dashboard', 'icon' => 'layout-dashboard', 'route' => 'dashboard', 'active' => request()->routeIs('dashboard')],
            ['label' => 'Connected Stores', 'icon' => 'store', 'route' => 'shops.index', 'active' => request()->routeIs('shops.*'), 'badge' => $attention],
            ['label' => 'Marketplace Connections', 'icon' => 'plug-zap', 'route' => 'connections.index', 'active' => request()->routeIs('connections.*') || request()->routeIs('integrations.*') || request()->routeIs('mock.consent*')],
        ],
        'Operasional' => [
            ['label' => 'Orders', 'icon' => 'shopping-bag', 'route' => 'orders.index', 'active' => request()->routeIs('orders.*')],
            ['label' => 'Tracking', 'icon' => 'truck', 'route' => 'tracking.index', 'active' => request()->routeIs('tracking.*')],
            ['label' => 'Products', 'icon' => 'package', 'route' => 'products.index', 'active' => request()->routeIs('products.*')],
            ['label' => 'Inventory', 'icon' => 'warehouse', 'route' => 'inventory.index', 'active' => request()->routeIs('inventory.*')],
            ['label' => 'Analytics', 'icon' => 'chart-column', 'route' => 'analytics.index', 'active' => request()->routeIs('analytics.*')],
        ],
        'Sistem' => [
            ['label' => 'Sync Logs', 'icon' => 'scroll-text', 'route' => 'logs.index', 'active' => request()->routeIs('logs.*')],
            ['label' => 'Settings', 'icon' => 'settings', 'route' => 'settings.index', 'active' => request()->routeIs('settings.*')],
        ],
    ];
@endphp

<aside
    class="fixed inset-y-0 left-0 z-50 flex w-[272px] -translate-x-full flex-col bg-forest-950 text-forest-50 shadow-pop transition-transform duration-300 ease-out lg:translate-x-0"
    :class="sidebarOpen ? 'translate-x-0' : '-translate-x-full'"
    aria-label="Navigasi utama"
>
    <div class="pointer-events-none absolute inset-0 bg-dots opacity-70" aria-hidden="true"></div>
    <div class="pointer-events-none absolute -left-24 top-1/3 h-64 w-64 rounded-full bg-forest-600/30 blur-3xl" aria-hidden="true"></div>

    <div class="relative flex items-center justify-between px-5 pb-5 pt-6">
        <a href="{{ route('dashboard') }}" class="group flex items-center gap-3 rounded-xl focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-zest-400">
            <span class="flex h-10 w-10 items-center justify-center rounded-2xl bg-zest-400 text-forest-950 shadow-[0_10px_24px_-10px_rgba(163,230,53,0.8)] transition group-hover:bg-zest-300">
                <i data-lucide="store" class="h-5 w-5" aria-hidden="true"></i>
            </span>
            <span class="leading-none">
                <span class="block text-[17px] font-extrabold tracking-tight text-white">Tutax</span>
                <span class="mt-1 block text-[10px] font-semibold uppercase tracking-[0.22em] text-forest-200/60">Shopee Management</span>
            </span>
        </a>

        <button type="button" class="rounded-lg p-2 text-forest-100/70 transition hover:bg-white/10 hover:text-white lg:hidden" @click="sidebarOpen = false" aria-label="Tutup navigasi">
            <i data-lucide="x" class="h-5 w-5" aria-hidden="true"></i>
        </button>
    </div>

    <nav class="relative flex-1 overflow-y-auto px-4 pb-6 scrollbar-thin">
        @foreach ($groups as $groupLabel => $items)
            <p class="nav-section">{{ $groupLabel }}</p>
            <ul class="space-y-1">
                @foreach ($items as $item)
                    <li>
                        <a href="{{ route($item['route']) }}" class="nav-link {{ $item['active'] ? 'nav-link-active' : '' }}" @if ($item['active']) aria-current="page" @endif>
                            <i data-lucide="{{ $item['icon'] }}" class="h-[18px] w-[18px] shrink-0 {{ $item['active'] ? 'text-zest-300' : 'text-forest-200/60' }}" aria-hidden="true"></i>
                            <span class="min-w-0 flex-1 truncate">{{ $item['label'] }}</span>
                            @if (! empty($item['badge']))
                                <span class="inline-flex min-w-5 items-center justify-center rounded-full bg-red-500/90 px-1.5 py-0.5 text-[10px] font-bold leading-none text-white">{{ $item['badge'] }}</span>
                            @endif
                        </a>
                    </li>
                @endforeach
            </ul>
        @endforeach
    </nav>

    <div class="relative border-t border-white/5 p-4">
        <div class="rounded-2xl border border-white/10 bg-white/[0.04] p-4">
            <div class="flex items-center gap-2 text-xs font-semibold text-zest-300">
                <i data-lucide="flask-conical" class="h-4 w-4" aria-hidden="true"></i>
                Mode simulasi
            </div>
            <p class="mt-1.5 text-xs leading-relaxed text-forest-100/60">
                Tersedia di non-production untuk mencoba alur OAuth. Toko simulasi selalu ditandai &ldquo;Simulasi&rdquo; dan tidak dipakai pada data Orders, Products, Inventory, Tracking, maupun Analytics.
            </p>
        </div>

        <div class="mt-3 flex items-center gap-3 rounded-xl px-2 py-1.5">
            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-zest-400/90 text-xs font-bold text-forest-950">{{ $initials }}</span>
            <span class="min-w-0 leading-tight">
                <span class="block truncate text-sm font-semibold text-white">{{ $user?->name ?? 'Pengguna' }}</span>
                <span class="block truncate text-[11px] text-forest-100/55">{{ $user?->email ?? '' }}</span>
            </span>
        </div>
    </div>
</aside>
