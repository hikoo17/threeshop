@php
    $user = auth()->user();
    $initials = $user ? strtoupper(mb_substr($user->name, 0, 2)) : 'TC';
    $attention = $navAttentionCount ?? 0;
    $selectorShops = $storeSelectorShops ?? collect();
    $selectedId = $selectedStoreId ?? null;
    $isCommerceRoute = request()->routeIs('dashboard', 'orders.*', 'tracking.*', 'products.*', 'inventory.*', 'analytics.*');
@endphp

<header class="sticky top-0 z-30 border-b border-ink-200/60 bg-canvas/85 backdrop-blur-md">
    <div class="flex h-16 items-center gap-2 px-4 sm:gap-3 sm:px-6 lg:px-8">
        <button
            type="button"
            class="btn btn-ghost btn-icon -ml-1.5 lg:hidden"
            @click="sidebarOpen = true"
            aria-label="Buka navigasi"
        >
            <i data-lucide="menu" class="h-5 w-5" aria-hidden="true"></i>
        </button>

        <div class="min-w-0 flex-1">
            <h1 class="truncate text-[17px] font-bold tracking-tight text-ink-900 sm:text-lg">@yield('title', 'Dashboard')</h1>
            @hasSection('subtitle')
                <p class="hidden truncate text-xs text-ink-500 sm:block">@yield('subtitle')</p>
            @endif
        </div>

        <div class="flex items-center gap-1.5 sm:gap-2">
            {{-- Global store selector --}}
            <form method="GET" action="{{ route('store.select') }}" class="hidden items-center md:flex" aria-label="Pilih konteks toko">
                <input type="hidden" name="redirect" value="{{ url()->full() }}">
                <label for="global-store-selector" class="sr-only">Konteks toko</label>
                <div class="relative">
                    <i data-lucide="store" class="pointer-events-none absolute left-2.5 top-1/2 h-4 w-4 -translate-y-1/2 text-forest-700" aria-hidden="true"></i>
                    <select
                        id="global-store-selector"
                        name="shop_id"
                        onchange="this.form.submit()"
                        class="h-9 w-[190px] cursor-pointer appearance-none truncate rounded-xl border border-ink-200 bg-white py-1.5 pl-8 pr-8 text-xs font-semibold text-ink-800 shadow-sm transition hover:border-forest-400 focus:border-forest-500 focus:outline-none focus:ring-2 focus:ring-forest-500/20 xl:w-[230px]"
                    >
                        <option value="all" @selected($selectedId === null)>Semua Toko</option>
                        @foreach ($selectorShops as $shopOption)
                            <option value="{{ $shopOption->id }}" @selected($selectedId === $shopOption->id)>
                                {{ $shopOption->name }} · {{ $shopOption->marketplace?->name ?? 'Marketplace' }}{{ $shopOption->is_mock ? ' (Simulasi)' : '' }}
                            </option>
                        @endforeach
                    </select>
                    <i data-lucide="chevron-down" class="pointer-events-none absolute right-2.5 top-1/2 h-3.5 w-3.5 -translate-y-1/2 text-ink-400" aria-hidden="true"></i>
                </div>
                <noscript><button type="submit" class="btn btn-secondary btn-sm ml-1">Terapkan</button></noscript>
            </form>

            @if ($isCommerceRoute)
                {{-- Sync manual: toko terpilih (jika toko nyata Shopee) atau semua toko --}}
                <form method="POST" action="{{ route('sync.run') }}">
                    @csrf
                    <input type="hidden" name="shop_id" value="{{ $selectedId ?? 'all' }}">
                    <button type="submit" class="btn btn-secondary btn-sm" title="Jadwalkan sinkronisasi data dari Shopee Open Platform">
                        <i data-lucide="refresh-cw" class="h-4 w-4" aria-hidden="true"></i>
                        <span class="hidden lg:inline">Sync</span>
                    </button>
                </form>
            @endif

            <a
                href="{{ route('shops.index', ['status' => 'needs_reauth']) }}"
                class="btn btn-ghost btn-icon relative"
                aria-label="Toko yang perlu perhatian"
                title="Toko yang perlu perhatian"
            >
                <i data-lucide="bell" class="h-[18px] w-[18px]" aria-hidden="true"></i>
                @if ($attention > 0)
                    <span class="absolute -right-0.5 -top-0.5 flex h-4 min-w-4 items-center justify-center rounded-full bg-red-500 px-1 text-[10px] font-bold leading-none text-white ring-2 ring-canvas">{{ $attention > 9 ? '9+' : $attention }}</span>
                @endif
            </a>

            <a href="{{ route('connections.index') }}" class="btn btn-primary btn-sm hidden xl:inline-flex">
                <i data-lucide="plus" class="h-4 w-4" aria-hidden="true"></i>
                Hubungkan Toko
            </a>

            <div class="relative" x-data="{ open: false }" @click.outside="open = false" @keydown.escape.window="open = false">
                <button
                    type="button"
                    class="flex items-center gap-2 rounded-xl p-1 pr-1.5 transition hover:bg-white sm:pr-2"
                    @click="open = !open"
                    :aria-expanded="open"
                    aria-haspopup="menu"
                >
                    <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-forest-900 text-xs font-bold text-zest-300">{{ $initials }}</span>
                    <span class="hidden text-left leading-tight md:block">
                        <span class="block max-w-[140px] truncate text-sm font-semibold text-ink-900">{{ $user?->name }}</span>
                        <span class="block max-w-[140px] truncate text-[11px] text-ink-500">{{ $user?->email }}</span>
                    </span>
                    <i data-lucide="chevron-down" class="h-4 w-4 text-ink-400" aria-hidden="true"></i>
                </button>

                <div
                    x-show="open"
                    x-cloak
                    x-transition:enter="transition ease-out duration-150"
                    x-transition:enter-start="opacity-0 scale-95"
                    x-transition:enter-end="opacity-100 scale-100"
                    x-transition:leave="transition ease-in duration-100"
                    x-transition:leave-start="opacity-100 scale-100"
                    x-transition:leave-end="opacity-0 scale-95"
                    class="absolute right-0 z-50 mt-2 w-64 origin-top-right rounded-2xl border border-ink-200/70 bg-white p-1.5 shadow-pop"
                    role="menu"
                >
                    <div class="border-b border-ink-100 px-3 pb-2.5 pt-2">
                        <p class="truncate text-sm font-semibold text-ink-900">{{ $user?->name }}</p>
                        <p class="truncate text-xs text-ink-500">{{ $user?->email }}</p>
                    </div>
                    <div class="py-1">
                        <a href="{{ route('settings.index') }}" class="flex items-center gap-2.5 rounded-lg px-3 py-2 text-sm font-medium text-ink-700 transition hover:bg-ink-50 hover:text-ink-900" role="menuitem">
                            <i data-lucide="settings" class="h-4 w-4 text-ink-400" aria-hidden="true"></i>
                            Settings
                        </a>
                        <a href="{{ route('logs.index') }}" class="flex items-center gap-2.5 rounded-lg px-3 py-2 text-sm font-medium text-ink-700 transition hover:bg-ink-50 hover:text-ink-900" role="menuitem">
                            <i data-lucide="scroll-text" class="h-4 w-4 text-ink-400" aria-hidden="true"></i>
                            Sync Logs
                        </a>
                        <a href="{{ route('connections.index') }}" class="flex items-center gap-2.5 rounded-lg px-3 py-2 text-sm font-medium text-ink-700 transition hover:bg-ink-50 hover:text-ink-900" role="menuitem">
                            <i data-lucide="plug-zap" class="h-4 w-4 text-ink-400" aria-hidden="true"></i>
                            Marketplace Connections
                        </a>
                    </div>
                    <div class="border-t border-ink-100 pt-1">
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit" class="flex w-full items-center gap-2.5 rounded-lg px-3 py-2 text-sm font-medium text-red-600 transition hover:bg-red-50" role="menuitem">
                                <i data-lucide="log-out" class="h-4 w-4" aria-hidden="true"></i>
                                Keluar
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Store selector versi mobile --}}
    <div class="border-t border-ink-200/50 px-4 py-1.5 md:hidden">
        <form method="GET" action="{{ route('store.select') }}" class="flex items-center gap-2">
            <input type="hidden" name="redirect" value="{{ url()->full() }}">
            <label for="mobile-store-selector" class="sr-only">Konteks toko</label>
            <div class="relative min-w-0 flex-1">
                <i data-lucide="store" class="pointer-events-none absolute left-2.5 top-1/2 h-3.5 w-3.5 -translate-y-1/2 text-forest-700" aria-hidden="true"></i>
                <select id="mobile-store-selector" name="shop_id" onchange="this.form.submit()" class="h-8 w-full cursor-pointer appearance-none truncate rounded-lg border border-ink-200 bg-white py-1 pl-8 pr-7 text-xs font-semibold text-ink-800">
                    <option value="all" @selected($selectedId === null)>Semua Toko</option>
                    @foreach ($selectorShops as $shopOption)
                        <option value="{{ $shopOption->id }}" @selected($selectedId === $shopOption->id)>
                            {{ $shopOption->name }} · {{ $shopOption->marketplace?->name ?? 'Marketplace' }}{{ $shopOption->is_mock ? ' (Simulasi)' : '' }}
                        </option>
                    @endforeach
                </select>
                <i data-lucide="chevron-down" class="pointer-events-none absolute right-2 top-1/2 h-3.5 w-3.5 -translate-y-1/2 text-ink-400" aria-hidden="true"></i>
            </div>
        </form>
    </div>
</header>
