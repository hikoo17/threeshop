@extends('layouts.app')

@section('title', 'Logistics Command Center')
@section('subtitle', 'Pemantauan pengiriman Shopee & TikTok Shop')

@section('content')
    @vite('resources/js/logistics.js')

    <style>
        #logistics-drawer {
            transform: translateX(-110%);
            transition: transform 0.25s ease;
        }

        #logistics-drawer.open {
            transform: translateX(0);
        }

        .logistics-dark-scroll::-webkit-scrollbar {
            width: 6px;
        }

        .logistics-dark-scroll::-webkit-scrollbar-thumb {
            background: #334155;
            border-radius: 9999px;
        }

        #logistics-app .maplibregl-popup-content {
            background: #0f172a;
            color: #e2e8f0;
            border: 1px solid #334155;
            border-radius: 10px;
            padding: 8px 10px;
            box-shadow: 0 12px 28px rgba(2, 6, 23, 0.55);
        }

        #logistics-app .maplibregl-popup-tip {
            border-top-color: #0f172a !important;
            border-bottom-color: #0f172a !important;
            border-left-color: #0f172a !important;
            border-right-color: #0f172a !important;
        }
    </style>

    <div id="logistics-app" class="relative overflow-hidden rounded-2xl border border-slate-800 bg-[#0b1220] text-slate-200 shadow-2xl">
        {{-- Header --}}
        <div class="flex flex-wrap items-center gap-3 border-b border-slate-800 px-3 py-3 sm:px-4">
            <button id="drawer-toggle" type="button" class="flex items-center gap-2 rounded-md border border-slate-700 bg-slate-900 px-3 py-1.5 text-xs font-semibold text-slate-200 transition hover:border-sky-500 hover:text-sky-200" aria-label="Buka panel informasi">
                <span class="text-base leading-none">☰</span>
                Menu
            </button>

            <div class="min-w-0">
                <h1 class="truncate text-base font-extrabold tracking-tight text-white sm:text-lg">Logistics Command Center</h1>
                <p id="logistics-meta" class="truncate font-mono text-[10px] text-slate-400">Memuat metadata…</p>
            </div>

            <div class="ml-auto flex flex-wrap items-center gap-2">
                <span class="hidden rounded-md border border-slate-700 bg-slate-900 px-2 py-1 font-mono text-[10px] text-slate-400 sm:inline-block">
                    Status: <span id="logistics-sync-status" class="text-sky-300">Menyiapkan…</span>
                </span>
                <button id="sync-logistics" type="button" class="rounded-md border border-sky-500/60 bg-sky-500/10 px-3 py-1.5 text-xs font-semibold text-sky-200 transition hover:bg-sky-500/20">
                    Sync Logistik
                </button>
            </div>
        </div>

        {{-- Map area (full width, the main focus) --}}
        <div class="relative">
            <div id="logistics-map" class="h-[76vh] min-h-[560px] w-full bg-slate-950"></div>

            <div id="map-empty" class="pointer-events-none absolute inset-x-4 top-4 hidden rounded-lg border border-amber-500/40 bg-amber-950/80 px-3 py-2 text-center text-xs text-amber-200 backdrop-blur">
                Belum ada paket dengan koordinat checkpoint di map. Data tetap tersedia di panel detail — posisi tidak dibuat-buat tanpa lokasi aktual.
            </div>

            {{-- Zoom/status mini chips --}}
            <div class="pointer-events-none absolute right-3 top-3 hidden items-center gap-1.5 rounded-lg border border-slate-700/80 bg-slate-950/85 px-2.5 py-1.5 font-mono text-[10px] text-slate-300 backdrop-blur sm:flex">
                <span id="logistics-sync-status-mobile" class="text-sky-300">Menyiapkan…</span>
            </div>

            {{-- Legend --}}
            <div class="absolute bottom-3 left-3 max-w-[220px] rounded-xl border border-slate-700/80 bg-slate-950/85 p-2.5 text-[10px] backdrop-blur">
                <button id="legend-toggle" type="button" class="flex w-full items-center justify-between gap-2 font-mono text-[10px] font-semibold uppercase tracking-[0.12em] text-slate-300">
                    Legenda status
                    <span class="text-slate-500">▾</span>
                </button>
                <div id="legend-body" class="mt-2 space-y-1">
                    <p class="flex items-center gap-2"><span class="inline-block h-2.5 w-2.5 rounded-full" style="background: {{ $colors['in_transit'] ?? '#3b82f6' }}"></span> Dalam perjalanan</p>
                    <p class="flex items-center gap-2"><span class="inline-block h-2.5 w-2.5 rounded-full" style="background: {{ $colors['awaiting'] ?? '#facc15' }}"></span> Menunggu pickup / diproses</p>
                    <p class="flex items-center gap-2"><span class="inline-block h-2.5 w-2.5 rounded-full" style="background: {{ $colors['delivered'] ?? '#22c55e' }}"></span> Berhasil diterima</p>
                    <p class="flex items-center gap-2"><span class="inline-block h-2.5 w-2.5 rounded-full" style="background: {{ $colors['problem'] ?? '#ef4444' }}"></span> Bermasalah</p>
                    <p class="flex items-center gap-2"><span class="inline-block h-2.5 w-2.5 rounded-full" style="background: {{ $colors['return'] ?? '#f97316' }}"></span> Dalam proses retur</p>
                    <p class="flex items-center gap-2"><span class="inline-block h-2.5 w-2.5 rounded-full" style="background: {{ $colors['unknown'] ?? '#9ca3af' }}"></span> Status tidak diketahui</p>
                </div>
            </div>

            {{-- Off-canvas info drawer (hamburger) --}}
            <aside id="logistics-drawer" class="logistics-dark-scroll absolute inset-y-0 left-0 z-30 flex w-[380px] max-w-[90%] flex-col border-r border-slate-800 bg-slate-950/95 backdrop-blur">
                <div class="flex items-center justify-between border-b border-slate-800 px-3 py-2.5">
                    <div class="flex flex-wrap gap-1">
                        <button type="button" data-tab="info" class="rounded-md bg-sky-500/20 px-2.5 py-1.5 text-[11px] font-semibold text-slate-100">Info</button>
                        <button type="button" data-tab="detail" class="rounded-md px-2.5 py-1.5 text-[11px] font-semibold text-slate-300">Detail</button>
                        <button type="button" data-tab="alerts" class="rounded-md px-2.5 py-1.5 text-[11px] font-semibold text-slate-300">
                            Alerts <span id="alerts-count" class="text-[10px] text-rose-300">{{ (int) ($summary['open_alerts'] ?? 0) }}</span>
                        </button>
                        <button type="button" data-tab="returns" class="rounded-md px-2.5 py-1.5 text-[11px] font-semibold text-slate-300">
                            Returns <span class="text-[10px] text-orange-300">{{ (int) ($summary['returns'] ?? 0) }}</span>
                        </button>
                    </div>
                    <button id="drawer-close" type="button" class="rounded-md p-1.5 text-slate-400 hover:bg-slate-800 hover:text-slate-100" aria-label="Tutup panel">✕</button>
                </div>

                <div class="flex-1 overflow-y-auto p-3">
                    {{-- Info panel: summary + filters --}}
                    <div data-tab-panel="info">
                        <div class="grid grid-cols-2 gap-2">
                            @foreach ([
                                ['key' => 'total', 'label' => 'Total Paket', 'tone' => 'text-slate-200'],
                                ['key' => 'in_transit', 'label' => 'Dalam Perjalanan', 'tone' => 'text-sky-400'],
                                ['key' => 'awaiting', 'label' => 'Menunggu Pickup', 'tone' => 'text-yellow-300'],
                                ['key' => 'delivered', 'label' => 'Diterima', 'tone' => 'text-emerald-400'],
                                ['key' => 'problem', 'label' => 'Bermasalah', 'tone' => 'text-red-400'],
                                ['key' => 'returns', 'label' => 'Retur', 'tone' => 'text-orange-400'],
                                ['key' => 'open_alerts', 'label' => 'Alert Aktif', 'tone' => 'text-rose-300'],
                            ] as $tile)
                                <div class="rounded-xl border border-slate-800 bg-slate-900/60 px-3 py-2.5">
                                    <p class="text-[10px] uppercase tracking-[0.12em] text-slate-500">{{ $tile['label'] }}</p>
                                    <p data-summary="{{ $tile['key'] }}" class="mt-1 font-mono text-lg font-bold {{ $tile['tone'] }}">{{ number_format((int) ($summary[$tile['key']] ?? 0), 0, ',', '.') }}</p>
                                </div>
                            @endforeach
                        </div>

                        <div class="mt-4 space-y-3 rounded-xl border border-slate-800 bg-slate-900/40 p-3">
                            <p class="font-mono text-[10px] uppercase tracking-[0.18em] text-slate-500">Filter</p>

                            <label class="flex flex-col gap-1 text-[10px] uppercase tracking-[0.12em] text-slate-500">
                                Cari order / resi
                                <input id="filter-search" type="search" placeholder="Order ID / tracking number" class="w-full rounded-md border border-slate-700 bg-slate-950 px-2.5 py-1.5 font-mono text-xs text-slate-100 placeholder:text-slate-600 focus:border-sky-500 focus:outline-none">
                            </label>
                            <label class="flex flex-col gap-1 text-[10px] uppercase tracking-[0.12em] text-slate-500">
                                Status
                                <select id="filter-status" class="w-full rounded-md border border-slate-700 bg-slate-950 px-2.5 py-1.5 text-xs text-slate-100 focus:border-sky-500 focus:outline-none">
                                    <option value="">Semua status</option>
                                    <option value="in_transit">Dalam perjalanan</option>
                                    <option value="awaiting">Menunggu pickup / diproses</option>
                                    <option value="delivered">Diterima</option>
                                    <option value="problem">Bermasalah</option>
                                    <option value="return">Retur</option>
                                    <option value="unknown">Tidak diketahui</option>
                                </select>
                            </label>
                            <label class="flex flex-col gap-1 text-[10px] uppercase tracking-[0.12em] text-slate-500">
                                Marketplace
                                <select id="filter-marketplace" class="w-full rounded-md border border-slate-700 bg-slate-950 px-2.5 py-1.5 text-xs text-slate-100 focus:border-sky-500 focus:outline-none">
                                    <option value="">Semua</option>
                                    @foreach ($marketplaces as $marketplace)
                                        <option value="{{ $marketplace['code'] }}">{{ $marketplace['label'] }}</option>
                                    @endforeach
                                </select>
                            </label>
                            <label class="flex flex-col gap-1 text-[10px] uppercase tracking-[0.12em] text-slate-500">
                                Ekspedisi
                                <select id="filter-carrier" class="w-full rounded-md border border-slate-700 bg-slate-950 px-2.5 py-1.5 text-xs text-slate-100 focus:border-sky-500 focus:outline-none">
                                    <option value="">Semua</option>
                                    @foreach ($couriers as $courier)
                                        <option value="{{ $courier }}">{{ $courier }}</option>
                                    @endforeach
                                </select>
                            </label>
                            <button id="filter-reset" type="button" class="w-full rounded-md border border-slate-700 px-3 py-1.5 text-xs text-slate-400 hover:border-slate-500 hover:text-slate-200">
                                Reset filter
                            </button>
                        </div>

                        <p class="mt-3 text-[10px] leading-relaxed text-slate-500">
                            Posisi marker berasal dari checkpoint ekspedisi hasil geocoding (estimasi), bukan GPS real-time. Paket tanpa lokasi tidak dipaksakan muncul di map.
                        </p>
                    </div>

                    {{-- Detail panel --}}
                    <div data-tab-panel="detail" class="hidden">
                        <div id="detail-panel">
                            <p class="text-xs text-slate-500">Klik marker paket pada map untuk melihat detail pengiriman dan riwayat perjalanan.</p>
                        </div>
                    </div>

                    {{-- Alerts panel --}}
                    <div data-tab-panel="alerts" class="hidden">
                        <div id="alerts-list" class="space-y-2">
                            <p class="text-[11px] text-slate-500">Memuat alert…</p>
                        </div>
                    </div>

                    {{-- Returns panel --}}
                    <div data-tab-panel="returns" class="hidden">
                        <div id="returns-list" class="space-y-2">
                            <p class="text-[11px] text-slate-500">Memuat data retur…</p>
                        </div>
                    </div>
                </div>
            </aside>
        </div>
    </div>

    <script type="application/json" id="logistics-config">@json($mapConfig)</script>
@endsection
