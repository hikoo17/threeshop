@extends('layouts.app')

@section('title', 'Tracking')
@section('subtitle', 'Status pengiriman pesanan dari Shopee Logistics API — per toko dengan token masing-masing')

@php
    $fmtCount = fn ($value) => number_format((int) $value, 0, ',', '.');
    $toneMap = ['awaiting_shipment' => 'neutral', 'shipped' => 'info', 'in_transit' => 'info', 'delivered' => 'success', 'delivery_failed' => 'danger', 'returned' => 'warning', 'unknown' => 'neutral'];
    $totalShipments = array_sum($statusCounts);
@endphp

@section('content')
    <div class="space-y-5">
        @if ($shopIds === [])
            <x-ui.alert tone="warning">
                @if ($selectedShop)
                    Toko <span class="font-semibold">{{ $selectedShop->name }}</span> {{ $selectedShop->is_mock ? 'adalah toko simulasi' : 'bukan toko Shopee' }}. Tracking hanya menampilkan data pengiriman dari toko Shopee nyata.
                    <a href="{{ route('tracking.index', ['shop' => 'all']) }}" class="font-semibold underline">Tampilkan semua toko Shopee</a>.
                @else
                    Belum ada toko Shopee nyata yang terhubung. <a href="{{ route('connections.index') }}" class="font-semibold underline">Hubungkan akun Shopee</a> lalu jalankan sinkronisasi.
                @endif
            </x-ui.alert>
        @endif

        <x-ui.alert tone="info">
            <span class="font-semibold">Cara data pengiriman dibentuk:</span> tracking hanya diambil untuk pesanan berstatus <span class="mono">SHIPPED</span>, <span class="mono">TO_CONFIRM_RECEIVE</span>, <span class="mono">COMPLETED</span>, atau <span class="mono">TO_RETURN</span> melalui
            <span class="mono">GET /api/v2/logistics/get_tracking_number</span> lalu <span class="mono">GET /api/v2/logistics/get_tracking_info</span>.
            Status pengiriman dipetakan apa adanya dari nilai <span class="mono">logistics_status</span> yang dikembalikan API (Awaiting Shipment, Shipped, In Transit, Delivered, Delivery Failed, Returned). Nilai yang tidak dikenal ditampilkan sebagai status mentah &ldquo;belum tersedia&rdquo; — tidak pernah dikarang. Pesanan tanpa nomor resi/status logistik belum tampil di halaman ini.
        </x-ui.alert>

        {{-- Ringkasan status pengiriman --}}
        <section class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4 xl:grid-cols-7" aria-label="Ringkasan status pengiriman">
            @foreach ($shippingFilters as $key => $label)
                <a href="{{ route('tracking.index', array_filter(['shipping_status' => $key, 'q' => $filters['q'] ?: null, 'shop' => $selectedShop?->id])) }}" class="card p-4 transition hover:-translate-y-0.5 hover:border-forest-300 hover:shadow-pop {{ $filters['shipping_status'] === $key ? 'ring-2 ring-forest-500/40' : '' }}">
                    <div class="flex items-center justify-between gap-2">
                        <p class="eyebrow truncate">{{ $label }}</p>
                        <span class="h-2 w-2 shrink-0 rounded-full {{ ['awaiting_shipment' => 'bg-ink-400', 'shipped' => 'bg-sky-500', 'in_transit' => 'bg-indigo-500', 'delivered' => 'bg-emerald-500', 'delivery_failed' => 'bg-red-500', 'returned' => 'bg-amber-500', 'unknown' => 'bg-ink-300'][$key] ?? 'bg-ink-300' }}"></span>
                    </div>
                    <p class="mt-2 text-2xl font-extrabold tracking-tight text-ink-900">{{ $fmtCount($statusCounts[$key] ?? 0) }}</p>
                </a>
            @endforeach
        </section>

        {{-- Filter --}}
        <section class="card px-5 py-4 sm:px-6">
            <form method="GET" action="{{ route('tracking.index') }}" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-12 lg:items-end">
                <div class="lg:col-span-4">
                    <label for="tracking-search" class="label">Cari Order SN / Nomor Resi / Kurir</label>
                    <div class="relative">
                        <i data-lucide="search" class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-ink-400" aria-hidden="true"></i>
                        <input id="tracking-search" type="search" name="q" value="{{ $filters['q'] }}" placeholder="mis. SPXID123456789" class="input pl-9">
                    </div>
                </div>
                <div class="lg:col-span-3">
                    <label for="tracking-shop" class="label">Toko</label>
                    <select id="tracking-shop" name="shop" class="input">
                        <option value="all" @selected(! $selectedShop)>Semua Toko Shopee</option>
                        @foreach ($contextShops as $ctxShop)
                            <option value="{{ $ctxShop->id }}" @selected($selectedShop?->id === $ctxShop->id)>{{ $ctxShop->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="lg:col-span-3">
                    <label for="tracking-status" class="label">Status pengiriman</label>
                    <select id="tracking-status" name="shipping_status" class="input">
                        <option value="">Semua status</option>
                        @foreach ($shippingFilters as $key => $label)
                            <option value="{{ $key }}" @selected($filters['shipping_status'] === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="flex gap-2 lg:col-span-2">
                    <button type="submit" class="btn btn-primary flex-1">
                        <i data-lucide="filter" class="h-4 w-4" aria-hidden="true"></i>
                        Terapkan
                    </button>
                    @if ($filtered || $selectedShop)
                        <a href="{{ route('tracking.index') }}" class="btn btn-secondary" title="Reset filter" aria-label="Reset filter">
                            <i data-lucide="rotate-ccw" class="h-4 w-4" aria-hidden="true"></i>
                        </a>
                    @endif
                </div>
            </form>
        </section>

        {{-- Tabel pengiriman --}}
        <section class="card overflow-hidden">
            <div class="flex flex-wrap items-center justify-between gap-2 px-5 pb-3 pt-5 sm:px-6">
                <div>
                    <h2 class="section-title">Paket dengan Informasi Pengiriman</h2>
                    <p class="section-subtitle">
                        @if ($selectedShop) Toko <span class="font-semibold text-ink-700">{{ $selectedShop->name }}</span> &middot; @else Semua toko Shopee nyata &middot; @endif
                        {{ $fmtCount($shipments->total()) }} paket &middot; {{ $fmtCount($totalShipments) }} total dengan data resi/logistik
                    </p>
                </div>
                <form method="POST" action="{{ route('sync.run') }}">
                    @csrf
                    <input type="hidden" name="shop_id" value="{{ $selectedShop?->id ?? 'all' }}">
                    <button type="submit" class="btn btn-secondary btn-sm">
                        <i data-lucide="refresh-cw" class="h-3.5 w-3.5" aria-hidden="true"></i>
                        Refresh tracking
                    </button>
                </form>
            </div>

            @if ($shipments->isEmpty())
                <x-ui.empty
                    icon="truck"
                    :title="$filtered ? 'Tidak ada paket yang cocok' : 'Belum ada data pengiriman'"
                    :description="$filtered ? 'Coba ubah kata kunci atau status pengiriman.' : ($shopIds === [] ? 'Hubungkan toko Shopee nyata lalu jalankan sinkronisasi.' : 'Nomor resi dan status logistik muncul setelah pesanan berstatus SHIPPED ke atas dan Shopee Logistics API mengembalikan datanya. Pada akun Sandbox yang belum memiliki pesanan, daftar ini akan kosong.')"
                >
                    <x-slot:action>
                        @if ($filtered)
                            <a href="{{ route('tracking.index') }}" class="btn btn-secondary">Reset filter</a>
                        @else
                            <a href="{{ route('orders.index') }}" class="btn btn-secondary">Lihat Orders</a>
                            <a href="{{ route('logs.index') }}" class="btn btn-secondary">Sync Logs</a>
                        @endif
                    </x-slot:action>
                </x-ui.empty>
            @else
                <div class="overflow-x-auto">
                    <table class="table min-w-[1180px]">
                        <thead>
                            <tr>
                                <th scope="col">Order SN</th>
                                <th scope="col">Store</th>
                                <th scope="col">No. Resi</th>
                                <th scope="col">Kurir</th>
                                <th scope="col">Status Pengiriman</th>
                                <th scope="col">Waktu Pengiriman</th>
                                <th scope="col">Tujuan</th>
                                <th scope="col" class="text-right">Action</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-ink-100 bg-white">
                            @foreach ($shipments as $shipment)
                                @php
                                    $tracking = $shipment->tracking;
                                    $recipient = is_array($shipment->recipient) ? $shipment->recipient : [];
                                    $destination = collect([$recipient['city'] ?? null, $recipient['state'] ?? null, $recipient['zipcode'] ?? null])->filter()->implode(', ');
                                    $deliveryTime = $shipment->pickup_done_time ?? $shipment->order_updated_at;
                                @endphp
                                <tr>
                                    <td>
                                        <a href="{{ route('tracking.show', $shipment->id) }}" class="mono text-xs font-semibold text-forest-700 hover:text-forest-900">{{ $shipment->external_order_id }}</a>
                                        <p class="mt-1 max-w-[200px] truncate text-[11px] text-ink-500">{{ $shipment->itemSummary() }}</p>
                                    </td>
                                    <td>
                                        <p class="max-w-[150px] truncate text-xs font-semibold text-ink-900">{{ $shipment->shop?->name ?? '—' }}</p>
                                        <p class="mono text-[11px] text-ink-500">{{ $shipment->shop?->external_shop_id }}</p>
                                    </td>
                                    <td>
                                        @if ($shipment->tracking_number)
                                            <span class="mono text-xs font-semibold text-ink-900">{{ $shipment->tracking_number }}</span>
                                        @else
                                            <span class="text-[11px] text-ink-400">Belum tersedia</span>
                                        @endif
                                        @if ($shipment->package_number)
                                            <p class="mt-0.5 text-[10px] text-ink-400">Pkg <span class="mono">{{ $shipment->package_number }}</span></p>
                                        @endif
                                    </td>
                                    <td class="text-xs text-ink-700">{{ $shipment->shipping_carrier ?: '—' }}</td>
                                    <td>
                                        <x-ui.badge :tone="$toneMap[$tracking['normalized']] ?? 'neutral'" dot>{{ $tracking['label'] }}</x-ui.badge>
                                        @if ($tracking['raw'])
                                            <p class="mt-1 text-[10px] text-ink-400 mono">{{ $tracking['raw'] }}</p>
                                        @endif
                                    </td>
                                    <td class="whitespace-nowrap text-xs text-ink-600">
                                        {{ $deliveryTime?->format('d M Y H:i') ?? '—' }}
                                        <p class="mt-0.5 text-[10px] text-ink-400">{{ $shipment->pickup_done_time ? 'Pickup done' : 'Update terakhir' }}</p>
                                    </td>
                                    <td class="max-w-[190px] text-xs text-ink-600">
                                        @if ($destination !== '')
                                            {{ $destination }}
                                        @elseif (! empty($recipient['full_address']))
                                            <span class="line-clamp-2" title="{{ $recipient['full_address'] }}">{{ \Illuminate\Support\Str::limit($recipient['full_address'], 60) }}</span>
                                        @else
                                            <span class="text-ink-400">Tidak tersedia</span>
                                        @endif
                                        <p class="mt-0.5 text-[10px] text-ink-400">{{ $shipment->trackingEvents_count }} event tracking</p>
                                    </td>
                                    <td class="text-right">
                                        <a href="{{ route('tracking.show', $shipment->id) }}" class="btn btn-secondary btn-sm">
                                            Lacak <i data-lucide="arrow-right" class="h-3.5 w-3.5" aria-hidden="true"></i>
                                        </a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @if ($shipments->hasPages())
                    <div class="border-t border-ink-200/70 px-5 py-4 sm:px-6">{{ $shipments->links() }}</div>
                @endif
            @endif
        </section>

        <details class="card px-5 py-4 sm:px-6">
            <summary class="flex cursor-pointer list-none items-center justify-between gap-2 text-sm font-semibold text-ink-800">
                <span class="inline-flex items-center gap-2"><i data-lucide="info" class="h-4 w-4 text-forest-700" aria-hidden="true"></i> Pemetaan status pengiriman (nilai asli API → label)</span>
                <span class="text-xs font-medium text-forest-700">Lihat</span>
            </summary>
            <div class="mt-4 grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                @foreach (\App\Services\Shopee\ShopeeLogisticsService::STATUS_MAP as $raw => $entry)
                    <div class="flex items-center justify-between gap-2 rounded-xl bg-ink-50 px-3 py-2 text-xs">
                        <span class="mono text-[11px] text-ink-600">{{ $raw }}</span>
                        <x-ui.badge :tone="$entry['tone']">{{ $entry['label'] }}</x-ui.badge>
                    </div>
                @endforeach
            </div>
            <p class="mt-3 text-[11px] leading-relaxed text-ink-500">Nilai <span class="mono">logistics_status</span> lain di luar daftar di atas tidak dipetakan ke status tertentu; UI menampilkannya sebagai status mentah dengan label &ldquo;status belum tersedia&rdquo;.</p>
        </details>
    </div>
@endsection
