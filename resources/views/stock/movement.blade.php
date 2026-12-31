@extends('layouts.app')

@section('title', $filters['tab'] === 'masuk' ? 'Barang Masuk' : 'Barang Keluar')
@section('subtitle', $filters['tab'] === 'masuk' ? 'Catat penerimaan barang' : 'Catat pengeluaran barang')

@php
    $isIncoming = $filters['tab'] === 'masuk';
    $defaultVariationId = (string) ($initialVariationId ?: ($variationOptions->first()['id'] ?? ''));
    $movementType = $isIncoming ? 'in' : 'out';
@endphp

@section('content')
    <div
        class="space-y-5"
        x-data="{
            movementType: '{{ $movementType }}',
            defaultVariationId: '{{ $defaultVariationId }}',
            variationId: '{{ $defaultVariationId }}',
            quantity: 1,
            variationPreviews: {!! \Illuminate\Support\Js::from($variationPreviews) !!},
            get preview() {
                return this.variationPreviews[String(this.variationId)] || null;
            },
            get quantityValue() {
                return Number(this.quantity) || 0;
            },
            get stockBefore() {
                return Number(this.preview?.stock) || 0;
            },
            get stockAfter() {
                return this.movementType === 'in' ? this.stockBefore + this.quantityValue : this.stockBefore - this.quantityValue;
            },
            get isInsufficient() {
                return this.movementType === 'out' && this.quantityValue > this.stockBefore;
            },
            get unitValue() {
                return this.preview ? (this.movementType === 'in' ? this.preview.hpp : this.preview.price) : 0;
            },
            get previewTotal() {
                return this.quantityValue * this.unitValue;
            },
            angka(value) {
                return new Intl.NumberFormat('id-ID').format(Number(value) || 0);
            },
            rupiah(value) {
                return 'Rp' + new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 }).format(Number(value) || 0);
            },
        }"
    >
        <x-ui.breadcrumb :items="[['label' => 'Stok', 'url' => route('stock.index')], ['label' => $isIncoming ? 'Barang Masuk' : 'Barang Keluar']]" />

        <div class="grid gap-5 lg:grid-cols-3">
            <div class="min-w-0 lg:col-span-2">
                <section class="card overflow-hidden">
                    <div class="flex items-center gap-2.5 border-b border-ink-200/70 px-5 py-4 sm:px-6">
                        <span class="flex h-9 w-9 items-center justify-center rounded-lg {{ $isIncoming ? 'bg-emerald-50 text-emerald-600' : 'bg-sky-50 text-sky-600' }}">
                            <i data-lucide="{{ $isIncoming ? 'arrow-down-to-line' : 'arrow-up-from-line' }}" class="h-5 w-5" aria-hidden="true"></i>
                        </span>
                        <div>
                            <h2 class="section-title">Informasi Transaksi</h2>
                            <p class="section-subtitle">Stok utama otomatis diperbarui setelah transaksi disimpan.</p>
                        </div>
                    </div>

                    <form method="POST" action="{{ route('stock.movements.store') }}" class="space-y-4 p-5 sm:p-6">
                        @csrf
                        <input type="hidden" name="type" value="{{ $movementType }}">

                        <div>
                            <label for="stock-variation" class="label">Produk / Variasi</label>
                            <select id="stock-variation" name="variation_id" x-model="variationId" required class="input">
                                @foreach ($variationOptions as $option)
                                    <option value="{{ $option['id'] }}">{{ $option['label'] }}</option>
                                @endforeach
                            </select>
                            @error('variation_id')
                                <p class="form-error">{{ $message }}</p>
                            @enderror
                        </div>

                        <div class="grid gap-4 sm:grid-cols-2">
                            <div>
                                <label for="stock-quantity" class="label">Jumlah</label>
                                <input id="stock-quantity" name="quantity" x-model="quantity" type="number" min="1" step="1" required placeholder="0" class="input">
                                @if (! $isIncoming)
                                    <p class="form-hint">Stok tersedia: <span x-text="angka(stockBefore)"></span>.</p>
                                @endif
                                @error('quantity')
                                    <p class="form-error">{{ $message }}</p>
                                @enderror
                            </div>
                            <div>
                                <label for="stock-date" class="label">Tanggal Transaksi</label>
                                <input id="stock-date" name="occurred_at" type="date" value="{{ now()->toDateString() }}" max="{{ now()->toDateString() }}" class="input">
                                @error('occurred_at')
                                    <p class="form-error">{{ $message }}</p>
                                @enderror
                            </div>
                            <div>
                                <label for="stock-reference" class="label">No. Pesanan / Referensi</label>
                                <input id="stock-reference" name="reference_no" type="text" maxlength="191" placeholder="No. pesanan / surat jalan" class="input">
                            </div>
                            <div>
                                <label for="stock-channel" class="label">Kanal / Sumber</label>
                                <input id="stock-channel" name="channel" type="text" list="stock-channel-options" maxlength="40" value="{{ old('channel') }}" placeholder="Pilih atau ketik kanal / sumber" class="input">
                                <datalist id="stock-channel-options">
                                    @foreach ($channelOptions as $channelOption)
                                        <option value="{{ $channelOption }}"></option>
                                    @endforeach
                                </datalist>
                            </div>
                        </div>

                        <div>
                            <label for="stock-note" class="label">Catatan</label>
                            <textarea id="stock-note" name="note" rows="3" maxlength="500" placeholder="Catatan tambahan mengenai transaksi ini..." class="input resize-y"></textarea>
                        </div>

                        <div class="flex justify-end gap-2 border-t border-ink-200/70 pt-4">
                            <button type="submit" class="btn btn-primary">
                                <i data-lucide="save" class="h-4 w-4" aria-hidden="true"></i>
                                {{ $isIncoming ? 'Simpan Barang Masuk' : 'Simpan Barang Keluar' }}
                            </button>
                        </div>
                    </form>
                </section>
            </div>

            <div class="min-w-0">
                <section class="card overflow-hidden p-5 sm:p-6 lg:sticky lg:top-24">
                    <h2 class="section-title">Ringkasan</h2>
                    <p class="mt-1 text-xs text-ink-500">Perkiraan perubahan stok.</p>

                    <template x-if="preview">
                        <div class="mt-4 rounded-xl border border-ink-200/70 bg-ink-50/60 p-3">
                            <div class="flex gap-3">
                                <template x-if="preview.image_url">
                                    <img :src="preview.image_url" :alt="preview.name" class="h-14 w-14 shrink-0 rounded-lg border border-ink-200 bg-white object-cover" referrerpolicy="no-referrer">
                                </template>
                                <template x-if="! preview.image_url">
                                    <span class="flex h-14 w-14 shrink-0 items-center justify-center rounded-lg border border-ink-200 bg-white text-ink-400">
                                        <i data-lucide="package" class="h-5 w-5" aria-hidden="true"></i>
                                    </span>
                                </template>
                                <div class="min-w-0 flex-1">
                                    <p class="truncate text-sm font-bold text-ink-900" x-text="preview.name"></p>
                                    <p class="break-words text-[11px] text-ink-500 [overflow-wrap:anywhere]"><span x-text="preview.variation"></span> &middot; <span x-text="preview.sku"></span></p>
                                    <p class="mt-1 break-words text-[11px] text-ink-500 [overflow-wrap:anywhere]" x-text="preview.shop"></p>
                                </div>
                            </div>
                        </div>
                    </template>

                    <dl x-show="preview" class="mt-5 space-y-3 text-sm">
                        <div class="flex items-center justify-between gap-4">
                            <dt class="text-ink-500">Stok Saat Ini</dt>
                            <dd class="font-semibold text-ink-900" x-text="angka(stockBefore)"></dd>
                        </div>
                        <div class="flex items-center justify-between gap-4">
                            <dt class="text-ink-500">Stok Minimum</dt>
                            <dd class="font-semibold text-ink-900" x-text="angka(preview?.min_stock ?? 0)"></dd>
                        </div>
                        <div class="flex items-center justify-between gap-4">
                            <dt class="text-ink-500" x-text="movementType === 'in' ? 'Jumlah Masuk' : 'Jumlah Keluar'"></dt>
                            <dd class="font-semibold" :class="movementType === 'in' ? 'text-emerald-700' : 'text-sky-700'" x-text="(movementType === 'in' ? '+' : '-') + angka(quantityValue)"></dd>
                        </div>
                        <div class="flex items-center justify-between gap-4 border-t border-ink-200/70 pt-3">
                            <dt class="font-semibold text-ink-700">Stok Setelah</dt>
                            <dd class="text-base font-bold" :class="stockAfter < 0 ? 'text-red-600' : 'text-ink-900'" x-text="angka(stockAfter)"></dd>
                        </div>
                    </dl>

                    <p x-show="isInsufficient" class="mt-3 flex items-start gap-1.5 text-xs font-medium text-red-600">
                        <i data-lucide="triangle-alert" class="mt-0.5 h-3.5 w-3.5 shrink-0" aria-hidden="true"></i>
                        <span>Jumlah keluar melebihi stok yang tersedia.</span>
                    </p>

                    <div x-show="preview" class="mt-5 space-y-3 border-t border-ink-200/70 pt-4 text-sm">
                        <div class="flex items-center justify-between gap-4">
                            <span class="text-ink-500" x-text="movementType === 'in' ? 'HPP' : 'Harga Jual'"></span>
                            <span class="font-semibold text-ink-900" x-text="rupiah(unitValue)"></span>
                        </div>
                        <div class="flex items-center justify-between gap-4">
                            <span class="text-ink-500" x-text="movementType === 'in' ? 'Total Pembelian' : 'Total Penjualan'"></span>
                            <span class="font-bold text-ink-900" x-text="rupiah(previewTotal)"></span>
                        </div>
                    </div>

                    <div x-show="!preview" class="mt-4 rounded-xl border border-dashed border-ink-200 px-4 py-6 text-center text-xs text-ink-500">
                        Pilih barang untuk melihat ringkasan.
                    </div>

                    <div class="mt-5 flex items-start gap-2 rounded-xl bg-forest-50 px-3 py-2.5 text-[11px] leading-relaxed text-forest-800">
                        <i data-lucide="info" class="mt-0.5 h-3.5 w-3.5 shrink-0" aria-hidden="true"></i>
                        <p>HPP dan harga jual mengikuti data produk. Stok diperbarui otomatis saat transaksi disimpan.</p>
                    </div>

                    <a href="{{ route('stock.history') }}" class="btn btn-secondary btn-sm mt-4 w-full justify-center">
                        <i data-lucide="history" class="h-4 w-4" aria-hidden="true"></i>
                        Lihat Riwayat Stok
                    </a>
                </section>
            </div>
        </div>
    </div>
@endsection
