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

        #detail-drawer {
            transform: translateX(110%);
            transition: transform 0.25s ease;
        }

        #detail-drawer.open {
            transform: translateX(0);
        }

        .logistics-scroll::-webkit-scrollbar {
            width: 6px;
        }

        .logistics-scroll::-webkit-scrollbar-thumb {
            background: #d6e0ea;
            border-radius: 9999px;
        }

        #logistics-app .maplibregl-popup-content {
            background: #ffffff;
            color: #1d2733;
            border: 1px solid #d6e0ea;
            border-radius: 12px;
            padding: 8px 10px;
            box-shadow: 0 12px 28px rgba(15, 23, 42, 0.12);
        }

        #logistics-app .maplibregl-popup-tip {
            border-top-color: #ffffff !important;
            border-bottom-color: #ffffff !important;
            border-left-color: #ffffff !important;
            border-right-color: #ffffff !important;
        }
    </style>

    <div id="logistics-app" class="card relative overflow-hidden">
        {{-- Header --}}
        <div class="flex flex-wrap items-center gap-3 border-b border-ink-200/70 px-3 py-3 sm:px-4">
            <button id="drawer-toggle" type="button" class="btn btn-secondary btn-sm" aria-label="Buka panel informasi">
                <i data-lucide="menu" class="h-3.5 w-3.5" aria-hidden="true"></i>
                Menu
            </button>

            <div class="min-w-0">
                <p id="logistics-meta" class="truncate text-[11px] text-ink-500">Memuat metadata…</p>
            </div>

            <div class="ml-auto flex flex-wrap items-center gap-2">
                <span class="hidden items-center gap-1.5 rounded-full bg-forest-50 px-2.5 py-1 text-[11px] font-semibold text-forest-800 ring-1 ring-inset ring-forest-600/15 sm:inline-flex">
                    Status: <span id="logistics-sync-status" class="text-forest-700">Menyiapkan…</span>
                </span>
                <button id="sync-logistics" type="button" class="btn btn-primary btn-sm">
                    <i data-lucide="refresh-cw" class="h-3.5 w-3.5" aria-hidden="true"></i>
                    Sync Logistik
                </button>
            </div>
        </div>

        {{-- Map area (full width, the main focus) --}}
        <div class="relative">
            <div id="logistics-map" class="h-[76vh] min-h-[560px] w-full bg-ink-100"></div>

            <div id="map-empty" class="pointer-events-none absolute inset-x-4 top-4 hidden rounded-lg border border-amber-200 bg-amber-50/95 px-3 py-2 text-center text-xs font-medium text-amber-800 shadow-sm backdrop-blur">
                Belum ada paket dengan koordinat checkpoint di map. Data tetap tersedia di panel detail — posisi tidak dibuat-buat tanpa lokasi aktual.
            </div>

            {{-- Legend --}}
            <div class="absolute bottom-3 left-3 max-w-[220px] rounded-xl border border-ink-200 bg-white/95 p-2.5 text-[10px] text-ink-700 shadow-sm backdrop-blur">
                <button id="legend-toggle" type="button" class="flex w-full items-center justify-between gap-2 text-[10px] font-semibold uppercase tracking-[0.12em] text-ink-600">
                    Legenda status
                    <span class="text-ink-400">▾</span>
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
            <aside id="logistics-drawer" class="logistics-scroll absolute inset-y-0 left-0 z-30 flex w-[380px] max-w-[90%] flex-col border-r border-ink-200 bg-white/95 shadow-xl backdrop-blur">
                <div class="flex items-center justify-between border-b border-ink-200/70 px-3 py-2.5">
                    <div class="flex flex-wrap gap-1">
                        <button type="button" data-tab="info" class="rounded-lg bg-forest-600 px-2.5 py-1.5 text-[11px] font-semibold text-white transition">Info</button>
                        <button type="button" data-tab="alerts" class="rounded-lg px-2.5 py-1.5 text-[11px] font-semibold text-ink-600 transition hover:bg-ink-100">
                            Alerts <span id="alerts-count" class="text-[10px] font-bold text-red-600">{{ (int) ($summary['open_alerts'] ?? 0) }}</span>
                        </button>
                        <button type="button" data-tab="returns" class="rounded-lg px-2.5 py-1.5 text-[11px] font-semibold text-ink-600 transition hover:bg-ink-100">
                            Returns <span class="text-[10px] font-bold text-orange-600">{{ (int) ($summary['returns'] ?? 0) }}</span>
                        </button>
                    </div>
                    <button id="drawer-close" type="button" class="rounded-lg p-1.5 text-ink-400 transition hover:bg-ink-100 hover:text-ink-700" aria-label="Tutup panel">✕</button>
                </div>

                <div class="flex-1 overflow-y-auto p-3">
                    {{-- Info panel: summary + filters --}}
                    <div data-tab-panel="info">
                        <div class="grid grid-cols-2 gap-2">
                            @foreach ([
                                ['key' => 'total', 'label' => 'Total Paket', 'tone' => 'text-ink-900'],
                                ['key' => 'in_transit', 'label' => 'Dalam Perjalanan', 'tone' => 'text-forest-700'],
                                ['key' => 'awaiting', 'label' => 'Menunggu Pickup', 'tone' => 'text-amber-600'],
                                ['key' => 'delivered', 'label' => 'Diterima', 'tone' => 'text-emerald-600'],
                                ['key' => 'problem', 'label' => 'Bermasalah', 'tone' => 'text-red-600'],
                                ['key' => 'returns', 'label' => 'Retur', 'tone' => 'text-orange-600'],
                                ['key' => 'open_alerts', 'label' => 'Alert Aktif', 'tone' => 'text-rose-600'],
                            ] as $tile)
                                <div class="card-muted px-3 py-2.5">
                                    <p class="eyebrow">{{ $tile['label'] }}</p>
                                    <p data-summary="{{ $tile['key'] }}" class="mt-1 font-mono text-lg font-bold {{ $tile['tone'] }}">{{ number_format((int) ($summary[$tile['key']] ?? 0), 0, ',', '.') }}</p>
                                </div>
                            @endforeach
                        </div>

                        <div class="card-muted mt-4 space-y-3 p-3">
                            <p class="eyebrow">Filter</p>

                            <label class="block">
                                <span class="label">Cari order / resi</span>
                                <input id="filter-search" type="search" placeholder="Order ID / tracking number" class="input font-mono">
                            </label>
                            <label class="block">
                                <span class="label">Status</span>
                                <select id="filter-status" class="input">
                                    <option value="">Semua status</option>
                                    <option value="in_transit">Dalam perjalanan</option>
                                    <option value="awaiting">Menunggu pickup / diproses</option>
                                    <option value="delivered">Diterima</option>
                                    <option value="problem">Bermasalah</option>
                                    <option value="return">Retur</option>
                                    <option value="unknown">Tidak diketahui</option>
                                </select>
                            </label>
                            <label class="block">
                                <span class="label">Marketplace</span>
                                <select id="filter-marketplace" class="input">
                                    <option value="">Semua</option>
                                    @foreach ($marketplaces as $marketplace)
                                        <option value="{{ $marketplace['code'] }}">{{ $marketplace['label'] }}</option>
                                    @endforeach
                                </select>
                            </label>
                            <label class="block">
                                <span class="label">Ekspedisi</span>
                                <select id="filter-carrier" class="input">
                                    <option value="">Semua</option>
                                    @foreach ($couriers as $courier)
                                        <option value="{{ $courier }}">{{ $courier }}</option>
                                    @endforeach
                                </select>
                            </label>
                            <button id="filter-reset" type="button" class="btn btn-secondary btn-sm w-full">
                                Reset filter
                            </button>
                        </div>

                        <div class="card-muted mt-4 p-3">
                            <div class="flex items-center justify-between gap-2">
                                <p class="eyebrow">Paket tanpa koordinat</p>
                                <span id="unlocated-count" class="font-mono text-[10px] text-ink-500"></span>
                            </div>
                            <p class="mt-1 text-[10px] leading-relaxed text-ink-500">
                                Paket berresi yang belum punya titik di map. Tombol Lacak menarik manifest kurir via RajaOngkir; hasil disimpan dan di-cache agar kuota API hemat.
                            </p>
                            <div id="unlocated-list" class="mt-2 space-y-1.5">
                                <p class="text-[11px] text-ink-500">Memuat paket…</p>
                            </div>
                        </div>

                        <p class="form-hint">
                            Posisi marker berasal dari checkpoint ekspedisi hasil geocoding (estimasi), bukan GPS real-time. Paket tanpa lokasi tidak dipaksakan muncul di map.
                        </p>
                    </div>

                    {{-- Alerts panel --}}
                    <div data-tab-panel="alerts" class="hidden">
                        <div id="alerts-list" class="space-y-2">
                            <p class="text-[11px] text-ink-500">Memuat alert…</p>
                        </div>
                    </div>

                    {{-- Returns panel --}}
                    <div data-tab-panel="returns" class="hidden">
                        <div id="returns-list" class="space-y-2">
                            <p class="text-[11px] text-ink-500">Memuat data retur…</p>
                        </div>
                    </div>
                </div>
            </aside>

            {{-- Panel detail terpisah dari menu --}}
            <aside id="detail-drawer" class="logistics-scroll absolute inset-y-0 right-0 z-30 flex w-[380px] max-w-[90%] flex-col border-l border-ink-200 bg-white/95 shadow-xl backdrop-blur">
                <div class="flex items-center justify-between border-b border-ink-200/70 px-3 py-2.5">
                    <h2 class="section-title">Detail Pengiriman</h2>
                    <button id="detail-close" type="button" class="rounded-lg p-1.5 text-ink-400 transition hover:bg-ink-100 hover:text-ink-700" aria-label="Tutup detail">✕</button>
                </div>
                <div class="flex-1 overflow-y-auto p-3">
                    <div id="detail-panel">
                        <p class="text-xs text-ink-500">Klik marker paket pada map untuk melihat detail pengiriman dan riwayat perjalanan.</p>
                    </div>
                </div>
            </aside>
        </div>
    </div>

    <script type="application/json" id="logistics-config">@json($mapConfig)</script>
@endsection
