@extends('layouts.app')

@section('title', 'Riwayat Stok')
@section('subtitle', 'Riwayat pergerakan stok barang masuk dan keluar')

@php
    $fmt = fn ($value) => 'Rp' . number_format((float) $value, 0, ',', '.');
    $num = fn ($value) => number_format((int) $value, 0, ',', '.');
@endphp

@section('content')
    <div class="space-y-5">
        <x-ui.breadcrumb :items="[['label' => 'Stok', 'url' => route('stock.index')], ['label' => 'Riwayat Stok']]" />

        <section class="card px-4 py-3">
            <form method="GET" action="{{ route('stock.history') }}" class="space-y-2">
                <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-12 lg:items-center">
                    <div class="lg:col-span-4">
                        <label for="history-search" class="sr-only">Cari riwayat</label>
                        <div class="relative">
                            <i data-lucide="search" class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-ink-400" aria-hidden="true"></i>
                            <input id="history-search" type="search" name="q" value="{{ $filters['q'] }}" placeholder="Cari referensi, kode, atau nama barang" class="input pl-9">
                        </div>
                    </div>
                    <div class="lg:col-span-3">
                        <label for="history-variation" class="sr-only">Barang</label>
                        <select id="history-variation" name="variation" onchange="this.form.submit()" class="input">
                            <option value="0">Semua Barang</option>
                            @foreach ($variationOptions as $option)
                                <option value="{{ $option['id'] }}" @selected((int) $filters['variation'] === (int) $option['id'])>{{ $option['label'] }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="lg:col-span-2">
                        <label for="history-type" class="sr-only">Jenis transaksi</label>
                        <select id="history-type" name="type" onchange="this.form.submit()" class="input">
                            <option value="">Semua Jenis</option>
                            <option value="in" @selected($filters['type'] === 'in')>Barang Masuk</option>
                            <option value="out" @selected($filters['type'] === 'out')>Barang Keluar</option>
                        </select>
                    </div>
                    <div class="lg:col-span-2">
                        <label for="history-sort" class="sr-only">Urutan</label>
                        <select id="history-sort" name="sort" onchange="this.form.submit()" class="input">
                            <option value="desc" @selected($filters['sort'] === 'desc')>Terbaru</option>
                            <option value="asc" @selected($filters['sort'] === 'asc')>Terlama</option>
                        </select>
                    </div>
                    <div class="flex items-center justify-end lg:col-span-1">
                        @if ($filtered)
                            <a href="{{ route('stock.history') }}" class="btn btn-secondary btn-icon" title="Atur ulang filter" aria-label="Atur ulang filter">
                                <i data-lucide="rotate-ccw" class="h-3.5 w-3.5" aria-hidden="true"></i>
                            </a>
                        @endif
                    </div>
                </div>
                <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-12 lg:items-center">
                    <div class="lg:col-span-3">
                        <label for="history-from" class="sr-only">Tanggal mulai</label>
                        <input id="history-from" type="date" name="date_from" value="{{ $filters['date_from'] }}" max="{{ now()->toDateString() }}" onchange="this.form.submit()" class="input" title="Tanggal mulai">
                    </div>
                    <div class="lg:col-span-3">
                        <label for="history-to" class="sr-only">Tanggal akhir</label>
                        <input id="history-to" type="date" name="date_to" value="{{ $filters['date_to'] }}" max="{{ now()->toDateString() }}" onchange="this.form.submit()" class="input" title="Tanggal akhir">
                    </div>
                </div>
            </form>
        </section>

        <section class="card overflow-hidden">
            <div class="flex flex-wrap items-center justify-between gap-2 px-5 pb-3 pt-5 sm:px-6">
                <div>
                    <h2 class="section-title">Pergerakan Stok</h2>
                    <p class="section-subtitle">{{ $num($movements->total()) }} transaksi ditemukan</p>
                </div>
                <a href="{{ route('stock.history', request()->query()) }}" class="btn btn-ghost btn-icon" title="Muat ulang riwayat" aria-label="Muat ulang riwayat">
                    <i data-lucide="refresh-cw" class="h-4 w-4" aria-hidden="true"></i>
                </a>
            </div>

            @if ($movements->isEmpty())
                <x-ui.empty
                    icon="history"
                    :title="$filtered ? 'Transaksi tidak ditemukan' : 'Belum ada transaksi'"
                    :description="$filtered ? 'Ubah kata kunci, tanggal, atau filter yang digunakan.' : 'Transaksi barang masuk dan keluar akan tampil di sini.'"
                >
                    <x-slot:action>
                        @if ($filtered)
                            <a href="{{ route('stock.history') }}" class="btn btn-secondary">Atur ulang filter</a>
                        @endif
                    </x-slot:action>
                </x-ui.empty>
            @else
                <div class="overflow-x-auto">
                    <table class="table w-full min-w-[1180px]">
                        <thead>
                            <tr>
                                <th scope="col">Tanggal</th>
                                <th scope="col">Referensi</th>
                                <th scope="col">Produk</th>
                                <th scope="col">Jenis</th>
                                <th scope="col" class="text-right">Jumlah</th>
                                <th scope="col" class="text-right">Harga Satuan</th>
                                <th scope="col" class="text-right">Total</th>
                                <th scope="col">Kanal / Sumber</th>
                                <th scope="col">Keterangan</th>
                                <th scope="col" class="text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-ink-100 bg-white tabular-nums">
                            @foreach ($movements as $movement)
                                @php
                                    $isIn = $movement->type === 'in';
                                    $variation = $movement->variation;
                                    $product = $movement->product;
                                    $qty = (int) $movement->quantity;
                                    $image = $variation?->image_url ?: $product?->image_url;
                                    $unitValue = $isIn
                                        ? (float) ($movement->unit_cost ?: $variation?->cost_price ?: 0)
                                        : (float) ($movement->unit_price ?: $variation?->price ?: 0);
                                    $amount = (float) $movement->total_amount;
                                    if ($amount <= 0) {
                                        $amount = $qty * $unitValue;
                                    }
                                @endphp
                                <tr>
                                    <td class="text-xs text-ink-600">{{ optional($movement->occurred_at)->format('d/m/Y') ?? '—' }}</td>
                                    <td class="mono text-xs text-ink-700">{{ $movement->reference_no ?: '—' }}</td>
                                    <td>
                                        <div class="flex items-center gap-2.5">
                                            @if ($image)
                                                <img src="{{ $image }}" alt="{{ $product?->name ?? 'Produk' }}" loading="lazy" class="h-9 w-9 shrink-0 rounded-lg border border-ink-100 object-cover" referrerpolicy="no-referrer">
                                            @else
                                                <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg border border-ink-100 bg-ink-50 text-ink-400">
                                                    <i data-lucide="package" class="h-4 w-4" aria-hidden="true"></i>
                                                </span>
                                            @endif
                                            <div class="min-w-0">
                                                <p class="max-w-[220px] truncate text-[13px] font-semibold text-ink-900" title="{{ $product?->name ?? 'Produk' }}">{{ $product?->name ?? 'Produk' }}</p>
                                                <p class="text-[11px] text-ink-500">{{ $variation?->isDefault() ? 'Utama' : ($variation?->name ?: 'Varian') }} &middot; {{ $variation?->sku ?: ($product?->sku ?: ($product?->external_item_id ?: '—')) }}</p>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <x-ui.badge :tone="$isIn ? 'success' : 'info'" :icon="$isIn ? 'arrow-down-to-line' : 'arrow-up-from-line'">
                                            {{ $isIn ? 'Barang Masuk' : 'Barang Keluar' }}
                                        </x-ui.badge>
                                    </td>
                                    <td class="text-right text-xs font-semibold {{ $isIn ? 'text-emerald-700' : 'text-sky-700' }}">{{ $isIn ? '+' : '-' }}{{ $num($qty) }}</td>
                                    <td class="text-right text-xs text-ink-700">{{ $fmt($unitValue) }}</td>
                                    <td class="text-right text-xs text-ink-700">{{ $fmt($amount) }}</td>
                                    <td class="text-xs text-ink-600">{{ $movement->channel ?: '—' }}</td>
                                    <td class="max-w-[170px] truncate text-xs text-ink-600" title="{{ $movement->note }}">{{ $movement->note ?: '—' }}</td>
                                    <td class="text-right">
                                        <form method="POST" action="{{ route('stock.movements.destroy', $movement->id) }}"
                                              data-confirm="Hapus transaksi stok ini? Stok utama akan disesuaikan kembali."
                                              data-confirm-title="Hapus transaksi stok"
                                              data-confirm-button="Ya, hapus">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-ghost btn-icon text-red-600 hover:bg-red-50" title="Hapus transaksi" aria-label="Hapus transaksi">
                                                <i data-lucide="trash-2" class="h-4 w-4" aria-hidden="true"></i>
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @if ($movements->hasPages())
                    <div class="border-t border-ink-200/70 px-5 py-4 sm:px-6">{{ $movements->links() }}</div>
                @endif
            @endif
        </section>
    </div>
@endsection
