@extends('layouts.app')

@section('title', 'Detail Pelacakan')
@section('subtitle', 'Pelacakan paket untuk pesanan '.$order->external_order_id)

@php
    $fmt = fn ($value, $currency = null) => \App\Support\Money::format($value, $currency);
    $recipient = is_array($order->recipient) ? $order->recipient : [];
    $meta = is_array($order->metadata) ? $order->metadata : [];
    $packages = is_array($meta['package_list'] ?? null) ? $meta['package_list'] : [];
    $shop = $order->shop;
    $deliveryTime = $order->pickup_done_time ?? $order->order_updated_at;
    $lastRajaAt = ! empty($rajaongkir['last_synced_at']) ? \Illuminate\Support\Carbon::parse($rajaongkir['last_synced_at']) : null;
@endphp

@section('content')
    <div class="space-y-5">
        <x-ui.breadcrumb :items="[
            ['label' => 'Pelacakan', 'url' => route('tracking.index')],
            ['label' => 'Detail Pelacakan'],
        ]" />
        <div class="flex flex-wrap items-center justify-end gap-2">
                @if ($rajaongkir['configured'] && $order->tracking_number)
                    @if ($rajaongkir['courier_code'])
                        <form method="POST" action="{{ route('tracking.rajaongkir', $order->id) }}">
                            @csrf
                            <button type="submit" class="btn btn-primary btn-sm">
                                <i data-lucide="refresh-cw" class="h-3.5 w-3.5" aria-hidden="true"></i>
                                {{ $rajaongkir['last_synced_at'] ? 'Perbarui via RajaOngkir' : 'Lacak via RajaOngkir' }}
                            </button>
                        </form>
                    @else
                        <span class="inline-flex items-center gap-1.5 rounded-lg border border-ink-200 bg-white px-2.5 py-1.5 text-[11px] font-medium text-ink-400" title="Kurir ini belum dipetakan ke kode kurir RajaOngkir">
                            RajaOngkir: kurir belum didukung
                        </span>
                    @endif
                @endif
                <a href="{{ route('orders.show', $order->id) }}" class="btn btn-secondary btn-sm">
                    <i data-lucide="shopping-bag" class="h-4 w-4" aria-hidden="true"></i>
                    Detail Pesanan
                </a>
        </div>

        {{-- Header paket --}}
        <section class="card card-pad">
            <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2">
                        <h2 class="mono text-lg font-extrabold tracking-tight text-ink-900 sm:text-xl">{{ $order->external_order_id }}</h2>
                        <x-ui.badge :tone="$tracking['tone']" dot>{{ $tracking['label'] }}</x-ui.badge>
                        <x-ui.badge :tone="$order->statusTone()">{{ $order->statusLabel() }}</x-ui.badge>
                    </div>
                    <p class="mt-2 text-[13px] leading-relaxed text-ink-500">
                        Toko <a href="{{ route('shops.show', $shop->id) }}" class="font-semibold text-ink-800 hover:text-forest-700">{{ $shop->name }}</a>
                        @if ($shop->region) &middot; Region {{ $shop->region }} @endif
                    </p>
                </div>
                <div class="shrink-0 rounded-2xl bg-forest-600 px-5 py-4 text-white">
                    <p class="text-[10px] font-semibold uppercase tracking-[0.16em] text-forest-200/70">Nomor Resi</p>
                    <p class="mt-1 break-all text-lg font-extrabold tracking-tight text-white mono">{{ $order->tracking_number ?: 'Belum tersedia' }}</p>
                    <p class="mt-1 text-[11px] text-forest-100/60">{{ $order->shipping_carrier ?: 'Kurir belum terdeteksi' }}</p>
                </div>
            </div>
        </section>

        <div class="grid gap-5 lg:grid-cols-3">
            {{-- Timeline --}}
            <section class="card card-pad lg:col-span-2">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h3 class="section-title">Riwayat Perjalanan Paket</h3>
                        <p class="section-subtitle">Riwayat status paket dari marketplace dan, bila diaktifkan, hasil pelacakan RajaOngkir.</p>
                    </div>
                </div>

                @if ($events->isEmpty())
                    <x-ui.empty
                        icon="history"
                        title="Riwayat pengiriman belum tersedia"
                        description="Marketplace belum memberikan riwayat perjalanan paket untuk pesanan ini. Jika kurir didukung, klik Lacak via RajaOngkir untuk menarik manifest dari kurir (respons di-cache agar hemat kuota)."
                        class="py-10"
                    />
                @else
                    <ol class="mt-5 space-y-5 border-l border-ink-200 pl-5">
                        @foreach ($events as $entry)
                            @php $ev = $entry['event']; @endphp
                            <li class="relative">
                                <span class="absolute -left-[26px] top-1 flex h-3 w-3 items-center justify-center rounded-full ring-4 ring-white {{ $loop->first ? 'bg-forest-600' : 'bg-ink-300' }}"></span>
                                <div class="flex flex-wrap items-center gap-2">
                                    <p class="text-sm font-semibold text-ink-900">{{ $entry['status']['label'] }}</p>
                                    <span class="text-[11px] text-ink-500">{{ $ev->event_time?->format('d M Y H:i') ?? 'Waktu tidak tersedia' }}</span>
                                    @if (($entry['source'] ?? null) === 'rajaongkir')
                                        <span class="rounded-full bg-sky-50 px-2 py-0.5 text-[10px] font-semibold text-sky-700 ring-1 ring-inset ring-sky-600/20">RajaOngkir</span>
                                    @endif
                                </div>
                                @if ($ev->description)
                                    <p class="mt-1 text-[13px] leading-relaxed text-ink-600">{{ $ev->description }}</p>
                                @endif

                            </li>
                        @endforeach
                    </ol>
                @endif
            </section>

            {{-- Detail pengiriman --}}
            <div class="space-y-5">
                <section class="card card-pad">
                    <h3 class="section-title">Informasi Pengiriman</h3>
                    <dl class="mt-4 space-y-3 text-sm">
                        <div class="flex items-center justify-between gap-3">
                            <dt class="text-ink-500">Kurir</dt>
                            <dd class="font-semibold text-ink-900">{{ $order->shipping_carrier ?: '—' }}</dd>
                        </div>
                        <div class="flex items-center justify-between gap-3">
                            <dt class="text-ink-500">Nomor Resi</dt>
                            <dd class="break-all text-right font-semibold text-ink-900 mono">{{ $order->tracking_number ?: '—' }}</dd>
                        </div>
                        <div class="flex items-center justify-between gap-3">
                            <dt class="text-ink-500">Nomor Paket</dt>
                            <dd class="break-all text-right font-medium text-ink-800 mono">{{ $order->package_number ?: '—' }}</dd>
                        </div>
                        <div class="flex items-center justify-between gap-3">
                            <dt class="text-ink-500">Status Pengiriman</dt>
                            <dd class="break-all text-right text-xs font-medium text-ink-800 mono">{{ $order->logistics_status ?: '—' }}</dd>
                        </div>
                        <div class="flex items-center justify-between gap-3">
                            <dt class="text-ink-500">Status Pemenuhan Pesanan</dt>
                            <dd class="text-right font-medium text-ink-800 mono">{{ $order->fulfillment_status ?: '—' }}</dd>
                        </div>
                        <div class="flex items-center justify-between gap-3">
                            <dt class="text-ink-500">Waktu Dijemput Kurir</dt>
                            <dd class="text-right font-medium text-ink-800">{{ $order->pickup_done_time?->format('d M Y H:i') ?? '—' }}</dd>
                        </div>
                        <div class="flex items-center justify-between gap-3">
                            <dt class="text-ink-500">Ongkir Estimasi</dt>
                            <dd class="text-right font-medium text-ink-800">{{ $order->shipping_fee !== null ? $fmt($order->shipping_fee, $order->currency) : '—' }}</dd>
                        </div>
                        @if ($order->actual_shipping_fee !== null)
                            <div class="flex items-center justify-between gap-3">
                                <dt class="text-ink-500">Ongkir Aktual</dt>
                                <dd class="text-right font-medium text-ink-800">
                                    {{ $fmt($order->actual_shipping_fee, $order->currency) }}
                                    @if ($order->actual_shipping_fee_confirmed === false)
                                        <span class="block text-[10px] font-normal text-amber-700">Belum terkonfirmasi</span>
                                    @endif
                                </dd>
                            </div>
                        @endif
                        <div class="flex items-center justify-between gap-3">
                            <dt class="text-ink-500">Batas Kirim</dt>
                            <dd class="text-right font-medium text-ink-800">{{ $order->ship_by_date?->format('d M Y H:i') ?? '—' }}</dd>
                        </div>
                        @if ($lastRajaAt)
                            <div class="flex items-center justify-between gap-3">
                                <dt class="text-ink-500">Terakhir Lacak RajaOngkir</dt>
                                <dd class="text-right font-medium text-ink-800">{{ $lastRajaAt->timezone(config('app.timezone'))->format('d M Y H:i') }}</dd>
                            </div>
                        @endif
                        <div class="flex items-center justify-between gap-3">
                            <dt class="text-ink-500">{{ $order->pickup_done_time ? 'Waktu Pengiriman' : 'Update Pengiriman Terakhir' }}</dt>
                            <dd class="text-right font-medium text-ink-800">{{ $deliveryTime?->format('d M Y H:i') ?? '—' }}</dd>
                        </div>
                        <div class="flex items-center justify-between gap-3">
                            <dt class="text-ink-500">Terakhir Diperbarui</dt>
                            <dd class="text-right font-medium text-ink-800">{{ $order->synced_at?->format('d M Y H:i') ?? '—' }}</dd>
                        </div>
                    </dl>
                    @if (! empty($meta['tracking_error']))
                        <p class="mt-4 rounded-xl bg-amber-50 px-3.5 py-2.5 text-[11px] leading-relaxed text-amber-800 ring-1 ring-inset ring-amber-600/15">
                            Pembaruan data pengiriman terakhir belum berhasil. Kami akan mencoba lagi saat pembaruan berikutnya.
                        </p>
                    @endif
                </section>

                <section class="card card-pad">
                    <h3 class="section-title">Tujuan Pengiriman</h3>
                    <p class="section-subtitle">Alamat tujuan yang tersedia dari Shopee.</p>
                    @if (empty($recipient))
                        <p class="mt-4 text-[13px] leading-relaxed text-ink-500">Alamat tujuan tidak tersedia dari Shopee untuk pesanan ini (bisa karena pengaturan privasi atau region toko).</p>
                    @else
                        <dl class="mt-4 space-y-3 text-sm">
                            @if (! empty($recipient['name']))
                                <div><dt class="eyebrow">Nama Penerima</dt><dd class="mt-1 font-semibold text-ink-900">{{ $recipient['name'] }}</dd></div>
                            @endif
                            @if (! empty($recipient['phone']))
                                <div><dt class="eyebrow">Telepon</dt><dd class="mt-1 font-medium text-ink-800">{{ $recipient['phone'] }}</dd></div>
                            @endif
                            @php
                                $region = collect([
                                    $recipient['town'] ?? null,
                                    $recipient['district'] ?? null,
                                    $recipient['city'] ?? null,
                                    $recipient['state'] ?? null,
                                    $recipient['zipcode'] ?? null,
                                ])->filter()->implode(', ');
                            @endphp
                            @if ($region !== '')
                                <div><dt class="eyebrow">Wilayah</dt><dd class="mt-1 font-medium text-ink-800">{{ $region }}</dd></div>
                            @endif
                            @if (! empty($recipient['full_address']))
                                <div><dt class="eyebrow">Alamat Lengkap</dt><dd class="mt-1 text-[13px] leading-relaxed text-ink-800">{{ $recipient['full_address'] }}</dd></div>
                            @endif
                        </dl>
                    @endif
                </section>

                @if ($packages !== [])
                    <section class="card card-pad">
                        <h3 class="section-title">Daftar Paket</h3>
                        <p class="section-subtitle">Daftar paket dalam pesanan ini.</p>
                        <ul class="mt-4 space-y-2.5">
                            @foreach ($packages as $pkg)
                                <li class="rounded-xl bg-ink-50 px-3.5 py-3 text-xs">
                                    <p class="font-semibold text-ink-900 mono">{{ $pkg['package_number'] ?? 'Package '.($loop->index + 1) }}</p>
                                    <p class="mt-1 text-ink-500">
                                        {{ $pkg['shipping_carrier'] ?? ($order->shipping_carrier ?: 'Kurir —') }}

                                    </p>
                                    @if (! empty($pkg['tracking_number']))
                                        <p class="mt-1 text-ink-700">Resi: <span class="mono font-semibold">{{ $pkg['tracking_number'] }}</span></p>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    </section>
                @endif
            </div>
        </div>

        {{-- Ringkasan isi paket --}}
        <section class="card overflow-hidden">
            <div class="flex items-center justify-between gap-2 px-5 pb-3 pt-5 sm:px-6">
                <div>
                    <h3 class="section-title">Isi Paket</h3>
                    <p class="section-subtitle">{{ $order->items->count() }} item &middot; {{ $order->items_quantity }} pcs &middot; total {{ $fmt($order->total_amount, $order->currency) }}</p>
                </div>
                <a href="{{ route('orders.show', $order->id) }}" class="text-xs font-semibold text-forest-700 hover:text-forest-900">Buka detail pesanan</a>
            </div>
            @if ($order->items->isEmpty())
                <x-ui.empty icon="package" title="Detail produk tidak tersedia" description="Shopee tidak memberikan rincian produk untuk pesanan ini." class="py-8" />
            @else
                <div class="overflow-x-auto">
                    <table class="table min-w-[680px]">
                        <thead>
                            <tr>
                                <th scope="col">Produk</th>
                                <th scope="col">SKU</th>
                                <th scope="col" class="text-right">Qty</th>
                                <th scope="col" class="text-right">Subtotal</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-ink-100 bg-white">
                            @foreach ($order->items as $item)
                                <tr>
                                    <td>
                                        <div class="flex items-center gap-3">
                                            @if ($item->image_url)
                                                <img src="{{ $item->image_url }}" alt="" loading="lazy" class="h-9 w-9 shrink-0 rounded-lg border border-ink-100 object-cover" referrerpolicy="no-referrer">
                                            @endif
                                            <div class="min-w-0">
                                                <p class="line-clamp-1 max-w-[320px] text-[13px] font-medium text-ink-900">{{ $item->item_name }}</p>
                                                @if ($item->variationLabel())
                                                    <p class="text-[11px] text-ink-500">{{ $item->variationLabel() }}</p>
                                                @endif
                                            </div>
                                        </div>
                                    </td>
                                    <td class="mono text-xs text-ink-700">{{ $item->sku ?: '—' }}</td>
                                    <td class="text-right text-sm font-semibold text-ink-900">{{ $item->quantity }}</td>
                                    <td class="text-right text-sm font-semibold text-ink-900">{{ $fmt($item->line_total, $item->currency) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    </div>
@endsection
