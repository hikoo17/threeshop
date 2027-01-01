@extends('layouts.app')

@section('title', 'Pesanan')
@section('subtitle', 'Daftar semua pesanan dari toko Shopee Anda')

@php
    $fmt = fn ($value, $currency = null) => \App\Support\Money::format($value, $currency);
    $fmtCount = fn ($value) => number_format((int) $value, 0, ',', '.');
    $rangeHidden = ['range' => $range->key] + ($range->key === 'custom' ? ['from' => $range->fromDate(), 'to' => $range->toDate()] : []);
    $statusCountTotal = (int) $statusCounts->sum();
    $groupTones = ['unpaid' => 'warning', 'pending' => 'info', 'shipping' => 'info', 'completed' => 'success', 'cancelled' => 'danger', 'return' => 'danger', 'other' => 'neutral'];
    $groupDots = ['unpaid' => 'bg-amber-500', 'pending' => 'bg-sky-500', 'shipping' => 'bg-violet-500', 'completed' => 'bg-emerald-500', 'cancelled' => 'bg-red-500', 'return' => 'bg-rose-400', 'other' => 'bg-ink-400'];
@endphp

@section('content')
    <div class="space-y-5">
        @if ($shopIds === [])
            <x-ui.alert tone="warning">
                Belum ada toko Shopee nyata yang terhubung. <a href="{{ route('connections.index') }}" class="font-semibold underline">Hubungkan akun Shopee</a> lalu perbarui data.
            </x-ui.alert>
        @elseif ($selectedShop && ! in_array($selectedShop->id, $shopIds, true))
            <x-ui.alert tone="info">
                Toko <span class="font-semibold">{{ $selectedShop->name }}</span> adalah toko simulasi. Menampilkan pesanan dari semua toko nyata.
            </x-ui.alert>
        @endif

        {{-- Filter rentang tanggal --}}
        <section class="card px-5 py-4 sm:px-6">
            <p class="eyebrow mb-3">Periode pesanan dibuat</p>
            @include('partials.range-filter', ['range' => $range])
        </section>

        {{-- Ringkasan grup status --}}
        @if ($statusCountTotal > 0)
            <section class="flex flex-wrap gap-2" aria-label="Ringkasan status pesanan">
                @foreach ($groupLabels as $group => $label)
                    @php $count = (int) ($statusCounts[$group] ?? 0); @endphp
                    @if ($count > 0 || $group === 'completed')
                        <a href="{{ route('orders.index', array_merge($rangeHidden, ['group' => $group])) }}" class="inline-flex items-center gap-1.5 rounded-xl bg-white px-3 py-1.5 text-xs font-semibold text-ink-700 ring-1 ring-inset ring-ink-200 transition hover:ring-forest-400 {{ $filters['group'] === $group ? 'ring-2 ring-forest-500' : '' }}">
                            <span class="h-2 w-2 rounded-full {{ $groupDots[$group] ?? 'bg-ink-400' }}"></span>
                            {{ $label }}
                            <span class="rounded-md bg-ink-100 px-1.5 py-0.5 text-[10px] font-bold text-ink-700">{{ $fmtCount($count) }}</span>
                        </a>
                    @endif
                @endforeach
            </section>
        @endif

        {{-- Filter --}}
        <section class="card px-5 py-4 sm:px-6">
            <form method="GET" action="{{ route('orders.index') }}" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-12 lg:items-end">
                @foreach ($rangeHidden as $key => $value)
                    <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                @endforeach
                @if ($filters['group'] !== '')
                    <input type="hidden" name="group" value="{{ $filters['group'] }}">
                @endif

                <div class="lg:col-span-4">
                    <label for="order-search" class="label">Cari Order SN / Buyer</label>
                    <div class="relative">
                        <i data-lucide="search" class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-ink-400" aria-hidden="true"></i>
                        <input id="order-search" type="search" name="q" value="{{ $filters['q'] }}" placeholder="mis. 251225ABCDEFG" class="input pl-9">
                    </div>
                </div>

                <div class="lg:col-span-2">
                    <label for="order-shop" class="label">Toko</label>
                    <select id="order-shop" name="shop" class="input">
                        <option value="all" @selected(! $selectedShop)>Semua Toko Shopee</option>
                        @foreach ($contextShops as $ctxShop)
                            <option value="{{ $ctxShop->id }}" @selected($selectedShop?->id === $ctxShop->id)>{{ $ctxShop->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="lg:col-span-2">
                    <label for="order-status" class="label">Status pesanan</label>
                    <select id="order-status" name="status" class="input">
                        <option value="">Semua status</option>
                        @foreach ($statusOptions as $raw => $label)
                            <option value="{{ $raw }}" @selected($filters['status'] === $raw)>{{ $label }} ({{ $raw }})</option>
                        @endforeach
                    </select>
                </div>

                <div class="lg:col-span-2">
                    <label for="order-sort" class="label">Urutkan</label>
                    <select id="order-sort" name="sort" class="input">
                        <option value="newest" @selected($filters['sort'] === 'newest')>Pesanan terbaru</option>
                        <option value="oldest" @selected($filters['sort'] === 'oldest')>Pesanan terlama</option>
                        <option value="total_desc" @selected($filters['sort'] === 'total_desc')>Total terbesar</option>
                        <option value="total_asc" @selected($filters['sort'] === 'total_asc')>Total terkecil</option>
                    </select>
                </div>

                <div class="flex gap-2 lg:col-span-2">
                    <button type="submit" class="btn btn-primary flex-1">
                        <i data-lucide="filter" class="h-4 w-4" aria-hidden="true"></i>
                        Terapkan
                    </button>
                    @if ($filtered || $selectedShop)
                        <a href="{{ route('orders.index', $rangeHidden) }}" class="btn btn-secondary" title="Atur ulang pencarian & filter" aria-label="Atur ulang filter">
                            <i data-lucide="rotate-ccw" class="h-4 w-4" aria-hidden="true"></i>
                        </a>
                    @endif
                </div>
            </form>

            @if ($filters['group'] !== '')
                <div class="mt-3 flex flex-wrap items-center gap-2 border-t border-ink-100 pt-3 text-xs text-ink-600">
                    <span>Filter grup aktif:</span>
                    <x-ui.badge :tone="$groupTones[$filters['group']] ?? 'neutral'">{{ $groupLabels[$filters['group']] }}</x-ui.badge>
                    <a href="{{ route('orders.index', array_filter(array_merge($rangeHidden, ['q' => $filters['q'], 'status' => $filters['status'], 'sort' => $filters['sort'] !== 'newest' ? $filters['sort'] : null, 'shop' => $selectedShop?->id]), fn ($v) => $v !== null && $v !== '')) }}" class="font-semibold text-forest-700 underline">Hapus filter grup</a>
                </div>
            @endif
        </section>

        {{-- Tabel pesanan --}}
        <section class="card overflow-hidden">
            <div class="flex flex-wrap items-center justify-between gap-2 px-5 pb-3 pt-5 sm:px-6">
                <div>
                    <h2 class="section-title">Daftar Pesanan</h2>
                    <p class="section-subtitle">
                        @if ($selectedShop)
                            Toko <span class="font-semibold text-ink-700">{{ $selectedShop->name }}</span> &middot;
                        @else
                            Semua toko Shopee nyata &middot;
                        @endif
                        {{ $fmtCount($orders->total()) }} pesanan ditemukan
                        @if ($orders->total() > 0) &middot; halaman {{ $orders->currentPage() }} dari {{ $orders->lastPage() }} @endif
                    </p>
                </div>
                <div class="flex flex-wrap gap-1.5">
                    <x-ui.badge tone="forest" icon="calendar">{{ $range->label }}</x-ui.badge>
                    <form method="POST" action="{{ route('sync.run') }}">
                        @csrf
                        <input type="hidden" name="shop_id" value="{{ $selectedShop?->id ?? 'all' }}">
                        <button type="submit" class="btn btn-secondary btn-sm" title="Jadwalkan pembaruan pesanan dari Shopee">
                            <i data-lucide="refresh-cw" class="h-3.5 w-3.5" aria-hidden="true"></i>
                            Refresh data
                        </button>
                    </form>
                </div>
            </div>

            @if ($orders->isEmpty())
                <x-ui.empty
                    icon="shopping-bag"
                    :title="$filtered ? 'Tidak ada pesanan yang cocok' : 'Belum ada pesanan pada periode ini'"
                    :description="$filtered ? 'Coba ubah kata kunci, status, atau rentang tanggal.' : ($shopIds === [] ? 'Hubungkan toko Shopee nyata lalu perbarui data.' : 'Data pesanan mengikuti hasil pembaruan terakhir dari Shopee. Jika toko belum memiliki pesanan pada periode ini, daftar akan tetap kosong.')"
                >
                    <x-slot:action>
                        @if ($filtered)
                            <a href="{{ route('orders.index', $rangeHidden) }}" class="btn btn-secondary">Atur ulang filter</a>
                        @else
                            <a href="{{ route('shops.index') }}" class="btn btn-secondary">Lihat Toko</a>
                            <a href="{{ route('logs.index') }}" class="btn btn-secondary">Lihat Riwayat Aktivitas</a>
                        @endif
                    </x-slot:action>
                </x-ui.empty>
            @else
                <div class="overflow-x-auto">
                    <table class="table min-w-[1120px]">
                        <thead>
                            <tr>
                                <th scope="col">No. Pesanan</th>
                                <th scope="col">Toko</th>
                                <th scope="col">Pembeli</th>
                                <th scope="col">Produk</th>
                                <th scope="col" class="text-right">Jumlah</th>
                                <th scope="col" class="text-right">Total Nilai</th>
                                <th scope="col">Status Pesanan</th>
                                <th scope="col">Tanggal Dibuat</th>
                                <th scope="col" class="text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-ink-100 bg-white">
                            @foreach ($orders as $order)
                                @php $firstItem = $order->items->first(); @endphp
                                <tr>
                                    <td>
                                        <a href="{{ route('orders.show', $order->id) }}" class="mono text-xs font-semibold text-forest-700 hover:text-forest-900">{{ $order->external_order_id }}</a>
                                        <p class="mt-1 text-[11px] text-ink-400">{{ $order->payment_method ?: '—' }}</p>
                                    </td>
                                    <td>
                                        <div class="flex items-center gap-2">
                                            <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-forest-50 text-forest-700 ring-1 ring-inset ring-forest-600/10"><i data-lucide="store" class="h-3.5 w-3.5" aria-hidden="true"></i></span>
                                            <div class="min-w-0">
                                                <p class="max-w-[150px] truncate text-xs font-semibold text-ink-900">{{ $order->shop?->name ?? '—' }}</p>
                                                <p class="text-[11px] text-ink-500">{{ $order->shop?->region ?: 'Region tidak tersedia' }}</p>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="text-xs text-ink-700">
                                        @if ($order->buyer_username)
                                            <span class="font-medium">{{ $order->buyer_username }}</span>
                                        @else
                                            <span class="text-ink-400" title="Shopee tidak memberikan nama pembeli untuk pesanan ini">Tidak tersedia</span>
                                        @endif
                                    </td>
                                    <td>
                                        <div class="flex items-center gap-2.5">
                                            @if ($firstItem?->image_url)
                                                <img src="{{ $firstItem->image_url }}" alt="" loading="lazy" class="h-9 w-9 shrink-0 rounded-lg border border-ink-100 object-cover" referrerpolicy="no-referrer">
                                            @else
                                                <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-ink-100 text-ink-400"><i data-lucide="package" class="h-4 w-4" aria-hidden="true"></i></span>
                                            @endif
                                            <div class="min-w-0">
                                                <p class="line-clamp-1 max-w-[220px] text-xs font-medium text-ink-800">{{ $order->itemSummary() }}</p>
                                                <p class="mt-0.5 text-[11px] text-ink-500">{{ $order->items_count }} item &middot; {{ $order->items_quantity }} pcs</p>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="text-right text-sm font-semibold text-ink-900">{{ $order->items_quantity }}</td>
                                    <td class="text-right text-sm font-bold text-ink-900">
                                        {{ $fmt($order->total_amount, $order->currency) }}
                                        @php $shippingDisplay = $order->actual_shipping_fee ?? $order->shipping_fee; @endphp
                                        @if ($shippingDisplay !== null)
                                            <p class="mt-0.5 whitespace-nowrap text-[10px] font-medium text-ink-400">
                                                Ongkir {{ $fmt($shippingDisplay, $order->currency) }}
                                            </p>
                                        @endif
                                    </td>
                                    <td>
                                        <x-ui.badge :tone="$order->statusTone()" dot>{{ $order->statusLabel() }}</x-ui.badge>
                                        <p class="mt-1 text-[10px] text-ink-400">{{ $order->status }}</p>
                                    </td>
                                    <td class="whitespace-nowrap text-xs text-ink-600">
                                        {{ $order->order_created_at?->format('d M Y') ?? '—' }}
                                        <p class="mt-0.5 text-[11px] text-ink-400">{{ $order->order_created_at?->format('H:i') }} WIB</p>
                                    </td>
                                    <td class="text-right">
                                        <a href="{{ route('orders.show', $order->id) }}" class="btn btn-secondary btn-sm">
                                            Detail <i data-lucide="arrow-right" class="h-3.5 w-3.5" aria-hidden="true"></i>
                                        </a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @if ($orders->hasPages())
                    <div class="border-t border-ink-200/70 px-5 py-4 sm:px-6">
                        {{ $orders->links() }}
                    </div>
                @endif
            @endif
        </section>

        <p class="text-[11px] leading-relaxed text-ink-500">
            Data pesanan berasal dari toko Shopee yang terhubung dan diperbarui secara berkala atau saat Anda menekan Refresh data.
            Kolom Pembeli dapat kosong bila Shopee tidak memberikan informasi tersebut untuk akun atau region toko Anda.
        </p>
    </div>
@endsection
