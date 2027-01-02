@php
    $user = auth()->user();
    $initials = $user ? strtoupper(mb_substr($user->name, 0, 2)) : 'TC';
    $attention = $navAttentionCount ?? 0;

    $groups = [
        'Main' => [
            ['label' => 'Dashboard', 'icon' => 'layout-dashboard', 'route' => 'dashboard', 'active' => request()->routeIs('dashboard')],
            ['label' => 'Connected Shops', 'icon' => 'store', 'route' => 'shops.index', 'active' => request()->routeIs('shops.*'), 'badge' => $attention],
            ['label' => 'Shop Connections', 'icon' => 'plug-zap', 'route' => 'connections.index', 'active' => request()->routeIs('connections.*') || request()->routeIs('integrations.*') || request()->routeIs('mock.consent*')],
        ],
        'Operations' => [
            ['label' => 'Orders', 'icon' => 'shopping-bag', 'route' => 'orders.index', 'active' => request()->routeIs('orders.*')],
            ['label' => 'Tracking', 'icon' => 'truck', 'route' => 'tracking.index', 'active' => request()->routeIs('tracking.*')],
            ['label' => 'Logistics Map', 'icon' => 'map-pin', 'route' => 'logistics.index', 'active' => request()->routeIs('logistics.*')],
            ['label' => 'Products', 'icon' => 'package', 'route' => 'products.index', 'active' => request()->routeIs('products.*')],
            ['label' => 'Analytics', 'icon' => 'chart-column', 'route' => 'analytics.index', 'active' => request()->routeIs('analytics.*')],
        ],
        'Inventory' => [
            ['label' => 'Stock', 'icon' => 'warehouse', 'route' => 'stock.index', 'active' => request()->routeIs('stock.index')],
            ['label' => 'Stock In', 'icon' => 'arrow-down-to-line', 'route' => 'stock.in', 'active' => request()->routeIs('stock.in')],
            ['label' => 'Stock Out', 'icon' => 'arrow-up-from-line', 'route' => 'stock.out', 'active' => request()->routeIs('stock.out')],
            ['label' => 'Stock History', 'icon' => 'history', 'route' => 'stock.history', 'active' => request()->routeIs('stock.history')],
        ],
        'Master Data' => [
            ['label' => 'Kategori Barang', 'icon' => 'tags', 'route' => 'categories.index', 'active' => request()->routeIs('categories.*')],
            ['label' => 'Satuan Barang', 'icon' => 'ruler', 'route' => 'units.index', 'active' => request()->routeIs('units.*')],
        ],
        'System' => [
            ['label' => 'Activity Log', 'icon' => 'scroll-text', 'route' => 'logs.index', 'active' => request()->routeIs('logs.*')],
            ['label' => 'Settings', 'icon' => 'settings', 'route' => 'settings.index', 'active' => request()->routeIs('settings.*')],
        ],
    ];
@endphp

<aside
    class="fixed inset-y-0 left-0 z-50 flex w-[272px] -translate-x-full flex-col border-r border-ink-200/70 bg-white text-ink-900 shadow-card transition-transform duration-300 ease-out lg:translate-x-0"
    :class="sidebarOpen ? 'translate-x-0' : '-translate-x-full'"
    aria-label="Main navigation"
>
    <div class="pointer-events-none absolute inset-0 bg-dots opacity-60" aria-hidden="true"></div>
    <div class="pointer-events-none absolute -left-24 top-1/3 h-64 w-64 rounded-full bg-forest-100/60 blur-3xl" aria-hidden="true"></div>

    <div class="relative flex items-center justify-between px-5 pb-5 pt-6">
        <a href="{{ route('dashboard') }}" class="group flex items-center gap-3 rounded-xl focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-forest-400">
            <img src="{{ asset('images/tutax-logo.png') }}" alt="Tutax" class="h-10 w-auto object-contain">
            <span class="leading-none">
                <span class="block text-[15px] font-extrabold tracking-tight text-forest-800">Tutax Solutions</span>
                <span class="mt-1 block text-[10px] font-semibold uppercase tracking-[0.22em] text-ink-400">Commerce</span>
            </span>
        </a>

        <button type="button" class="rounded-lg p-2 text-ink-400 transition hover:bg-forest-50 hover:text-forest-700 lg:hidden" @click="sidebarOpen = false" aria-label="Close navigation">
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
                            <i data-lucide="{{ $item['icon'] }}" class="h-[18px] w-[18px] shrink-0 {{ $item['active'] ? 'text-forest-600' : 'text-ink-400' }}" aria-hidden="true"></i>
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

    <div class="relative border-t border-ink-200/70 p-4">
        <div class="flex items-center gap-3 rounded-xl px-2 py-1.5">
            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-forest-600 text-xs font-bold text-white">{{ $initials }}</span>
            <span class="min-w-0 leading-tight">
                <span class="block truncate text-sm font-semibold text-ink-900">{{ $user?->name ?? 'Pengguna' }}</span>
                <span class="block truncate text-[11px] text-ink-500">{{ $user?->email ?? '' }}</span>
            </span>
        </div>
    </div>
</aside>
