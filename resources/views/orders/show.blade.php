@extends('layouts.app')

@section('title', 'Detail Pesanan')
@section('subtitle', 'Order '.$order->external_order_id.' — snapshot Shopee Order API')

@php
    $fmt = fn ($value, $currency = null) => \App\Support\Money::format($value, $currency);
    $statusMeta = \App\Support\OrderStatus::MAP[$order->status] ?? null;
    $recipient = is_array($order->recipient) ? $order->recipient : [];
    $meta = is_array($order->metadata) ? $order->metadata : [];
    $shop = $order->shop;
@endphp

@section('content')
    <div class="space-y-5">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <a href="{{ route('orders.index') }}" class="btn btn-secondary btn-sm">
                <i data-lucide="arrow-left" class="h-4 w-4" aria-hidden="true"></i>
                Kembali ke Orders
            </a>
            <div class="flex flex-wrap items-center gap-2">
                @if ($order->hasShippingInfo())
                    <a href="{{ route('tracking.show', $order->id) }}" class="btn btn-secondary btn-sm">
                        <i data-lucide="truck" class="h-4 w-4" aria-hidden="true"></i>
                        Detail Tracking
                    </a>
                @endif
                <x-ui.badge tone="forest" icon="calendar">Dibuat {{ $order->order_created_at?->format('d M Y H:i') ?? '—' }} WIB</x-ui.badge>
            </div>
        </div>

        {{-- Header --}}
        <section class="card card-pad">
            <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2">
                        <h2 class="mono text-lg font-extrabold tracking-tight text-ink-900 sm:text-xl">{{ $order->external_order_id }}</h2>
                        <x-ui.badge :tone="$order->statusTone()" dot>{{ $order->statusLabel() }}</x-ui.badge>
                        <x-ui.badge tone="neutral">{{ $order->status }}</x-ui.badge>
                    </div>
                    <p class="mt-2 max-w-2xl text-[13px] leading-relaxed text-ink-500">
                        {{ $statusMeta['description'] ?? 'Status pesanan dari Shopee tidak dikenali oleh pemetaan aplikasi; pesanan ini tidak dihitung sebagai penjualan.' }}
                    </p>
                    <div class="mt-3 flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-ink-500">
                        <span class="inline-flex items-center gap-1.5"><i data-lucide="store" class="h-3.5 w-3.5 text-forest-700" aria-hidden="true"></i><a href="{{ route('shops.show', $shop->id) }}" class="font-semibold text-ink-800 hover:text-forest-700">{{ $shop->name }}</a></span>
                        <span>Shop ID <span class="mono">{{ $shop->external_shop_id }}</span></span>
                        <span>Kode <span class="mono">{{ $shop->code ?: '—' }}</span></span>
                        @if ($shop->region)<span>Region {{ $shop->region }}</span>@endif
                    </div>
                </div>
                <div class="shrink-0 rounded-2xl bg-forest-950 px-5 py-4 text-white">
                    <p class="text-[10px] font-semibold uppercase tracking-[0.16em] text-forest-200/70">Total Amount (API)</p>
                    <p class="mt-1 text-2xl font-extrabold tracking-tight text-white">{{ $fmt($order->total_amount, $order->currency) }}</p>
                    <p class="mt-1 text-[11px] text-forest-100/60">{{ $order->items_quantity }} item &middot; {{ $order->currency ?: 'mata uang tidak tersedia' }}</p>
                </div>
            </div>
        </section>

        <div class="grid gap-5 lg:grid-cols-3">
            <div class="space-y-5 lg:col-span-2">
                {{-- Produk --}}
                <section class="card overflow-hidden">
                    <div class="flex items-center justify-between px-5 pb-3 pt-5 sm:px-6">
                        <div>
                            <h3 class="section-title">Produk Dipesan</h3>
                            <p class="section-subtitle">{{ $order->items->count() }} baris item dari <span class="mono">item_list</span> Shopee.</p>
                        </div>
                        <x-ui.badge tone="neutral">{{ $order->items_quantity }} pcs</x-ui.badge>
                    </div>
                    @if ($order->items->isEmpty())
                        <x-ui.empty icon="package" title="Detail item tidak tersedia" description="Respons API tidak memuat item_list untuk pesanan ini." class="py-8" />
                    @else
                        <div class="overflow-x-auto">
                            <table class="table min-w-[760px]">
                                <thead>
                                    <tr>
                                        <th scope="col">Produk</th>
                                        <th scope="col">SKU & Variasi</th>
                                        <th scope="col" class="text-right">Harga</th>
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
                                                        <img src="{{ $item->image_url }}" alt="" loading="lazy" class="h-11 w-11 shrink-0 rounded-xl border border-ink-100 object-cover" referrerpolicy="no-referrer">
                                                    @else
                                                        <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-ink-100 text-ink-400"><i data-lucide="package" class="h-5 w-5" aria-hidden="true"></i></span>
                                                    @endif
                                                    <div class="min-w-0">
                                                        <p class="line-clamp-2 max-w-[260px] text-[13px] font-semibold text-ink-900">{{ $item->item_name }}</p>
                                                        <p class="mt-0.5 text-[11px] text-ink-500">Item ID <span class="mono">{{ $item->external_item_id }}</span> &middot; Model ID <span class="mono">{{ $item->external_model_id }}</span></p>
                                                    </div>
                                                </div>
                                            </td>
                                            <td class="text-xs text-ink-600">
                                                <p>SKU: <span class="mono font-semibold text-ink-800">{{ $item->sku ?: '—' }}</span></p>
                                                @if ($item->variationLabel())
                                                    <p class="mt-0.5 text-[11px] text-ink-500">{{ $item->variationLabel() }}</p>
                                                @endif
                                            </td>
                                            <td class="text-right text-xs text-ink-700">
                                                @if ((float) $item->original_price > (float) $item->unit_price)
                                                    <span class="block text-[11px] text-ink-400 line-through">{{ $fmt($item->original_price, $item->currency) }}</span>
                                                @endif
                                                <span class="font-semibold text-ink-900">{{ $fmt($item->unit_price, $item->currency) }}</span>
                                            </td>
                                            <td class="text-right text-sm font-semibold text-ink-900">{{ $item->quantity }}</td>
                                            <td class="text-right text-sm font-bold text-ink-900">{{ $fmt($item->line_total, $item->currency) }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </section>

                {{-- Pengiriman --}}
                <section class="card card-pad">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <h3 class="section-title">Informasi Pengiriman</h3>
                            <p class="section-subtitle">Dari <span class="mono">get_order_detail</span> dan Shopee Logistics API.</p>
                        </div>
                        <x-ui.badge :tone="$tracking['tone']" dot>{{ $tracking['label'] }}</x-ui.badge>
                    </div>
                    <dl class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        <div>
                            <dt class="eyebrow">Kurir</dt>
                            <dd class="mt-1 text-sm font-semibold text-ink-900">{{ $order->shipping_carrier ?: 'Belum tersedia' }}</dd>
                        </div>
                        <div>
                            <dt class="eyebrow">Nomor Resi</dt>
                            <dd class="mt-1 break-all text-sm font-semibold text-ink-900 mono">{{ $order->tracking_number ?: 'Belum tersedia dari API' }}</dd>
                        </div>
                        <div>
                            <dt class="eyebrow">Package Number</dt>
                            <dd class="mt-1 break-all text-sm font-medium text-ink-800 mono">{{ $order->package_number ?: '—' }}</dd>
                        </div>
                        <div>
                            <dt class="eyebrow">Status Logistik (API)</dt>
                            <dd class="mt-1 text-sm font-medium text-ink-800 mono">{{ $order->logistics_status ?: '—' }}</dd>
                        </div>
                        <div>
                            <dt class="eyebrow">Fulfillment Status</dt>
                            <dd class="mt-1 text-sm font-medium text-ink-800 mono">{{ $order->fulfillment_status ?: '—' }}</dd>
                        </div>
                        <div>
                            <dt class="eyebrow">Batas Kirim (Ship by Date)</dt>
                            <dd class="mt-1 text-sm font-medium text-ink-800">{{ $order->ship_by_date?->format('d M Y H:i') ?? '—' }}</dd>
                        </div>
                        <div>
                            <dt class="eyebrow">Pickup Done</dt>
                            <dd class="mt-1 text-sm font-medium text-ink-800">{{ $order->pickup_done_time?->format('d M Y H:i') ?? '—' }}</dd>
                        </div>
                        <div>
                            <dt class="eyebrow">Estimasi Ongkir</dt>
                            <dd class="mt-1 text-sm font-medium text-ink-800">{{ $order->shipping_fee !== null ? $fmt($order->shipping_fee, $order->currency) : '—' }}</dd>
                        </div>
                        <div>
                            <dt class="eyebrow">Terakhir Update di Shopee</dt>
                            <dd class="mt-1 text-sm font-medium text-ink-800">{{ $order->order_updated_at?->format('d M Y H:i') ?? '—' }}</dd>
                        </div>
                    </dl>
                    @if (! $order->tracking_number && in_array($order->status, \App\Support\OrderStatus::SHIPPING_STATUSES, true))
                        <p class="mt-4 inline-flex items-start gap-2 rounded-xl bg-amber-50 px-3.5 py-2.5 text-xs leading-relaxed text-amber-800 ring-1 ring-inset ring-amber-600/15">
                            <i data-lucide="info" class="mt-0.5 h-3.5 w-3.5 shrink-0" aria-hidden="true"></i>
                            Pesanan sudah masuk tahap pengiriman, tetapi Logistics API belum mengembalikan nomor resi. Tracking akan dicoba ulang pada sinkronisasi berikutnya.
                        </p>
                    @endif
                </section>

                {{-- Riwayat pengiriman --}}
                <section class="card card-pad">
                    <h3 class="section-title">Riwayat Status Pengiriman</h3>
                    <p class="section-subtitle">Event dari <span class="mono">get_tracking_info</span> (bila didukung untuk pesanan/kurir ini).</p>
                    @if ($shippingEvents->isEmpty())
                        <x-ui.empty icon="history" title="Belum ada event pengiriman" description="Riwayat status pengiriman belum tersedia dari API untuk pesanan ini. Status tidak dikarang; halaman akan terisi setelah API logistik mengembalikan tracking_info." class="py-8" />
                    @else
                        <ol class="mt-4 space-y-4 border-l border-ink-200 pl-5">
                            @foreach ($shippingEvents as $entry)
                                @php $ev = $entry['event']; @endphp
                                <li class="relative">
                                    <span class="absolute -left-[26px] top-1 flex h-3 w-3 items-center justify-center rounded-full ring-4 ring-white {{ $loop->first ? 'bg-forest-600' : 'bg-ink-300' }}"></span>
                                    <div class="flex flex-wrap items-center gap-2">
                                        <p class="text-sm font-semibold text-ink-900">{{ $entry['status']['label'] }}</p>
                                        <span class="text-[11px] text-ink-500">{{ $ev->event_time?->format('d M Y H:i') ?? 'Waktu tidak tersedia' }}</span>
                                    </div>
                                    @if ($ev->description)
                                        <p class="mt-1 text-[13px] leading-relaxed text-ink-600">{{ $ev->description }}</p>
                                    @endif
                                    @if ($ev->logistics_status)
                                        <p class="mt-0.5 text-[11px] text-ink-400 mono">{{ $ev->logistics_status }}</p>
                                    @endif
                                </li>
                            @endforeach
                        </ol>
                    @endif
                </section>
            </div>

            {{-- Sidebar rincian --}}
            <div class="space-y-5">
                <section class="card card-pad">
                    <h3 class="section-title">Rincian Pembayaran</h3>
                    <dl class="mt-4 space-y-3 text-sm">
                        <div class="flex items-center justify-between gap-3">
                            <dt class="text-ink-500">Total Amount</dt>
                            <dd class="font-bold text-ink-900">{{ $fmt($order->total_amount, $order->currency) }}</dd>
                        </div>
                        <div class="flex items-center justify-between gap-3">
                            <dt class="text-ink-500">Estimasi Ongkir</dt>
                            <dd class="font-medium text-ink-800">{{ $order->shipping_fee !== null ? $fmt($order->shipping_fee, $order->currency) : '—' }}</dd>
                        </div>
                        <div class="flex items-center justify-between gap-3">
                            <dt class="text-ink-500">Metode Pembayaran</dt>
                            <dd class="font-medium text-ink-800">{{ $order->payment_method ?: '—' }}</dd>
                        </div>
                        <div class="flex items-center justify-between gap-3">
                            <dt class="text-ink-500">Waktu Bayar</dt>
                            <dd class="font-medium text-ink-800">{{ $order->pay_time?->format('d M Y H:i') ?? '—' }}</dd>
                        </div>
                        <div class="flex items-center justify-between gap-3">
                            <dt class="text-ink-500">Mata Uang</dt>
                            <dd class="font-medium text-ink-800">{{ $order->currency ?: '—' }}</dd>
                        </div>
                    </dl>
                    <p class="mt-4 rounded-xl bg-ink-50 px-3.5 py-2.5 text-[11px] leading-relaxed text-ink-500">
                        <span class="mono">total_amount</span> adalah nilai pesanan dari Shopee; bukan omzet bersih karena biaya layanan/komisi marketplace tidak termasuk data order.
                    </p>
                </section>

                <section class="card card-pad">
                    <h3 class="section-title">Pembeli</h3>
                    <p class="section-subtitle">Sesuai izin API & region toko.</p>
                    <dl class="mt-4 space-y-3 text-sm">
                        <div class="flex items-center justify-between gap-3">
                            <dt class="text-ink-500">Username</dt>
                            <dd class="font-semibold text-ink-900">{{ $order->buyer_username ?: 'Tidak tersedia' }}</dd>
                        </div>
                        @if (! empty($meta['buyer_user_id']))
                            <div class="flex items-center justify-between gap-3">
                                <dt class="text-ink-500">Buyer User ID</dt>
                                <dd class="mono text-xs font-medium text-ink-800">{{ $meta['buyer_user_id'] }}</dd>
                            </div>
                        @endif
                        @if (! empty($recipient['name']))
                            <div class="flex items-center justify-between gap-3">
                                <dt class="text-ink-500">Nama Penerima</dt>
                                <dd class="text-right font-medium text-ink-800">{{ $recipient['name'] }}</dd>
                            </div>
                        @endif
                        @if (! empty($recipient['phone']))
                            <div class="flex items-center justify-between gap-3">
                                <dt class="text-ink-500">Telepon</dt>
                                <dd class="font-medium text-ink-800">{{ $recipient['phone'] }}</dd>
                            </div>
                        @endif
                        @if (! empty($recipient['full_address']))
                            <div>
                                <dt class="text-ink-500">Alamat</dt>
                                <dd class="mt-1 text-[13px] leading-relaxed text-ink-800">{{ $recipient['full_address'] }}</dd>
                            </div>
                        @endif
                    </dl>
                    @if (empty($recipient) && ! $order->buyer_username)
                        <p class="mt-3 text-[11px] leading-relaxed text-ink-500">Data pembeli tidak dikembalikan API untuk pesanan ini (bisa karena izin akses atau pengaturan privasi region).</p>
                    @endif
                </section>

                @if (! empty($meta['message_to_seller']) || ! empty($meta['note']) || ! empty($meta['cancel_reason']) || ! empty($meta['buyer_cancel_reason']))
                    <section class="card card-pad">
                        <h3 class="section-title">Catatan & Pembatalan</h3>
                        <dl class="mt-4 space-y-3 text-sm">
                            @if (! empty($meta['message_to_seller']))
                                <div><dt class="eyebrow">Pesan Pembeli</dt><dd class="mt-1 text-[13px] leading-relaxed text-ink-800">{{ $meta['message_to_seller'] }}</dd></div>
                            @endif
                            @if (! empty($meta['note']))
                                <div><dt class="eyebrow">Catatan</dt><dd class="mt-1 text-[13px] leading-relaxed text-ink-800">{{ $meta['note'] }}</dd></div>
                            @endif
                            @if (! empty($meta['cancel_reason']))
                                <div><dt class="eyebrow">Alasan Pembatalan</dt><dd class="mt-1 text-[13px] leading-relaxed text-ink-800">{{ $meta['cancel_reason'] }}</dd></div>
                            @endif
                            @if (! empty($meta['buyer_cancel_reason']))
                                <div><dt class="eyebrow">Alasan Batal dari Pembeli</dt><dd class="mt-1 text-[13px] leading-relaxed text-ink-800">{{ $meta['buyer_cancel_reason'] }}</dd></div>
                            @endif
                        </dl>
                    </section>
                @endif

                <section class="card card-pad">
                    <h3 class="section-title">Metadata Sinkronisasi</h3>
                    <dl class="mt-3 space-y-2 text-xs text-ink-500">
                        <div class="flex justify-between gap-2"><dt>Terakhir disinkron</dt><dd class="font-medium text-ink-700">{{ $order->synced_at?->format('d M Y H:i') ?? '—' }}</dd></div>
                        <div class="flex justify-between gap-2"><dt>Order dibuat</dt><dd class="font-medium text-ink-700">{{ $order->order_created_at?->format('d M Y H:i') ?? '—' }}</dd></div>
                        <div class="flex justify-between gap-2"><dt>Order diubah</dt><dd class="font-medium text-ink-700">{{ $order->order_updated_at?->format('d M Y H:i') ?? '—' }}</dd></div>
                    </dl>
                </section>
            </div>
        </div>
    </div>
@endsection
