@extends('layouts.app')

@section('title', $filters['tab'] === 'masuk' ? 'Barang Masuk' : 'Barang Keluar')
@section('subtitle', $filters['tab'] === 'masuk' ? 'Catat penerimaan barang dan penyesuaian stok' : 'Catat pengeluaran barang dan penyesuaian stok')

@php
    $isIncoming = $filters['tab'] === 'masuk';
    $defaultVariationId = (string) old('variation_id', $initialVariationId ?: ($variationOptions->first()['id'] ?? ''));
    $movementType = $isIncoming ? 'in' : 'out';
    $defaultCategory = old('transaction_category', $isIncoming ? 'purchase' : 'sale_manual');
    $today = now()->toDateString();
@endphp

@section('content')
    <div
        class="space-y-5"
        x-data="{
            movementType: @js($movementType),
            variationId: @js($defaultVariationId),
            quantity: @js((int) old('quantity', 1)),
            category: @js($defaultCategory),
            condition: @js(old('condition', 'sellable')),
            unitCost: @js(old('unit_cost')),
            unitPrice: @js(old('unit_price')),
            discount: @js(old('discount', 0)),
            extraCost: @js(old('extra_cost', 0)),
            categories: {
                in: [
                    { value: 'purchase', label: 'Pembelian dari Supplier' },
                    { value: 'opening_stock', label: 'Stok Awal' },
                    { value: 'customer_return', label: 'Retur Pelanggan / Marketplace' },
                    { value: 'adjustment_in', label: 'Penyesuaian Stok Masuk' },
                ],
                out: [
                    { value: 'sale_manual', label: 'Penjualan Manual' },
                    { value: 'marketplace_order', label: 'Pesanan Marketplace' },
                    { value: 'internal_use', label: 'Pemakaian Internal' },
                    { value: 'damaged', label: 'Barang Rusak / Cacat' },
                    { value: 'lost', label: 'Barang Hilang' },
                    { value: 'supplier_return', label: 'Retur ke Supplier' },
                    { value: 'adjustment_out', label: 'Penyesuaian Stok Keluar' },
                ],
            },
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
            get isPurchase() { return this.category === 'purchase'; },
            get isOpening() { return this.category === 'opening_stock'; },
            get isCustomerReturn() { return this.category === 'customer_return'; },
            get isMarketplaceOrder() { return this.category === 'marketplace_order'; },
            get isSaleCategory() { return ['sale_manual', 'marketplace_order'].includes(this.category); },
            get showSupplier() { return ['purchase', 'supplier_return'].includes(this.category); },
            get showUnitCost() { return ['purchase', 'opening_stock'].includes(this.category); },
            get showSalePrice() { return this.isSaleCategory; },
            get showDiscount() { return this.isPurchase || this.isSaleCategory; },
            get showChannel() { return ['sale_manual', 'marketplace_order', 'customer_return'].includes(this.category); },
            get showInternal() { return this.category === 'internal_use'; },
            get showDamage() { return this.category === 'damaged'; },
            get showLost() { return this.category === 'lost'; },
            get affectsStock() {
                return !(this.isCustomerReturn && this.condition !== 'sellable');
            },
            get stockDelta() {
                if (!this.affectsStock) return 0;
                return this.movementType === 'in' ? this.quantityValue : -this.quantityValue;
            },
            get stockAfter() {
                return this.stockBefore + this.stockDelta;
            },
            get isInsufficient() {
                return this.movementType === 'out' && this.quantityValue > this.stockBefore;
            },
            get effectiveUnitCost() {
                const v = parseFloat(this.unitCost);
                return this.unitCost !== null && this.unitCost !== '' && !Number.isNaN(v) && v > 0 ? v : (Number(this.preview?.hpp) || 0);
            },
            get effectiveUnitPrice() {
                const v = parseFloat(this.unitPrice);
                return this.unitPrice !== null && this.unitPrice !== '' && !Number.isNaN(v) && v > 0 ? v : (Number(this.preview?.price) || 0);
            },
            get unitValue() {
                if (this.movementType === 'in' && this.showUnitCost) return this.effectiveUnitCost;
                if (this.movementType === 'out' && this.showSalePrice) return this.effectiveUnitPrice;
                return Number(this.preview?.hpp) || 0;
            },
            get previewTotal() {
                const gross = this.quantityValue * this.unitValue;
                const discount = Number(this.discount) || 0;
                const extra = Number(this.extraCost) || 0;
                if (this.isPurchase) return Math.max(0, gross + extra - discount);
                if (this.isSaleCategory) return Math.max(0, gross - discount);
                return Math.max(0, gross);
            },
            get referenceLabel() {
                return ({
                    purchase: 'No. Invoice / Surat Jalan',
                    opening_stock: 'No. Referensi',
                    customer_return: 'No. Pesanan Asal',
                    adjustment_in: 'No. Referensi',
                    sale_manual: 'No. Referensi / Invoice',
                    marketplace_order: 'No. Pesanan Marketplace',
                    internal_use: 'No. Referensi',
                    damaged: 'No. Referensi',
                    lost: 'No. Referensi',
                    supplier_return: 'No. Retur / Surat Jalan',
                    adjustment_out: 'No. Referensi',
                })[this.category] || 'No. Referensi';
            },
            get unitLabel() {
                if (this.showUnitCost) return 'Harga Beli / HPP per Unit';
                if (this.showSalePrice) return 'Harga Jual per Unit';
                return 'Nilai HPP per Unit';
            },
            get totalLabel() {
                if (this.isPurchase) return 'Total Pembelian';
                if (this.isSaleCategory) return 'Total Penjualan';
                if (this.isCustomerReturn) return 'Nilai Retur';
                if (this.movementType === 'in') return 'Nilai Persediaan Masuk';
                return 'Nilai HPP Keluar';
            },
            get categoryLabel() {
                return (this.categories[this.movementType].find((item) => item.value === this.category) || {}).label || 'Transaksi';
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
                        <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg {{ $isIncoming ? 'bg-emerald-50 text-emerald-600' : 'bg-sky-50 text-sky-600' }}">
                            <i data-lucide="{{ $isIncoming ? 'arrow-down-to-line' : 'arrow-up-from-line' }}" class="h-5 w-5" aria-hidden="true"></i>
                        </span>
                        <div class="min-w-0">
                            <h2 class="section-title">Informasi Transaksi</h2>
                            <p class="section-subtitle">Stok utama otomatis diperbarui setelah transaksi disimpan.</p>
                        </div>
                    </div>

                    <form method="POST" action="{{ route('stock.movements.store') }}" enctype="multipart/form-data" class="space-y-4 p-5 sm:p-6">
                        @csrf
                        <input type="hidden" name="type" value="{{ $movementType }}">
                        <input type="hidden" name="idempotency_key" value="{{ old('idempotency_key', (string) \Illuminate\Support\Str::uuid()) }}">

                        <div class="grid gap-4 sm:grid-cols-2">
                            <div class="sm:col-span-2">
                                <label for="stock-category" class="label">Kategori Transaksi</label>
                                <select id="stock-category" name="transaction_category" x-model="category" required class="input">
                                    <template x-for="option in categories[movementType]" :key="option.value">
                                        <option :value="option.value" x-text="option.label" :selected="category === option.value"></option>
                                    </template>
                                </select>
                                @error('transaction_category')
                                    <p class="form-error">{{ $message }}</p>
                                @enderror
                            </div>

                            <div class="sm:col-span-2">
                                <label for="stock-variation" class="label">Produk / Variasi</label>
                                <select id="stock-variation" name="variation_id" x-model="variationId" required class="input">
                                    @foreach ($variationOptions as $option)
                                        <option value="{{ $option['id'] }}" @selected($defaultVariationId === (string) $option['id'])>{{ $option['label'] }}</option>
                                    @endforeach
                                </select>
                                @error('variation_id')
                                    <p class="form-error">{{ $message }}</p>
                                @enderror
                            </div>

                            <div>
                                <label for="stock-quantity" class="label">Jumlah</label>
                                <input id="stock-quantity" name="quantity" x-model.number="quantity" type="number" min="1" step="1" required placeholder="0" class="input">
                                @if (! $isIncoming)
                                    <p class="form-hint">Stok tersedia: <span x-text="angka(stockBefore)"></span>.</p>
                                @endif
                                @error('quantity')
                                    <p class="form-error">{{ $message }}</p>
                                @enderror
                            </div>
                            <div>
                                <label for="stock-date" class="label">Tanggal Transaksi</label>
                                <input id="stock-date" name="occurred_at" type="date" value="{{ old('occurred_at', $today) }}" max="{{ $today }}" required class="input">
                                @error('occurred_at')
                                    <p class="form-error">{{ $message }}</p>
                                @enderror
                            </div>

                            <div>
                                <label for="stock-reference" class="label" x-text="referenceLabel"></label>
                                <input id="stock-reference" name="reference_no" type="text" maxlength="191" value="{{ old('reference_no') }}" :placeholder="isMarketplaceOrder ? 'Contoh: 251231ABC123' : 'Nomor referensi transaksi'" :required="isMarketplaceOrder" class="input">
                                @error('reference_no')
                                    <p class="form-error">{{ $message }}</p>
                                @enderror
                            </div>

                            <div x-show="showChannel">
                                <label for="stock-channel" class="label">Kanal / Marketplace</label>
                                <input id="stock-channel" name="channel" type="text" list="stock-channel-options" maxlength="40" value="{{ old('channel') }}" placeholder="Pilih atau ketik kanal" :required="isMarketplaceOrder" class="input">
                                <datalist id="stock-channel-options">
                                    @foreach ($channelOptions as $channelOption)
                                        <option value="{{ $channelOption }}"></option>
                                    @endforeach
                                </datalist>
                                @error('channel')
                                    <p class="form-error">{{ $message }}</p>
                                @enderror
                            </div>
                        </div>

                        <div x-show="showSupplier" class="grid gap-4 sm:grid-cols-2">
                            <div>
                                <label for="stock-supplier" class="label">Supplier</label>
                                <input id="stock-supplier" name="supplier_name" type="text" list="stock-supplier-options" maxlength="191" value="{{ old('supplier_name') }}" placeholder="Nama supplier / vendor" class="input">
                                <datalist id="stock-supplier-options">
                                    @foreach (($supplierOptions ?? []) as $supplierOption)
                                        <option value="{{ $supplierOption }}"></option>
                                    @endforeach
                                </datalist>
                                @error('supplier_name')
                                    <p class="form-error">{{ $message }}</p>
                                @enderror
                            </div>
                            <div x-show="isPurchase">
                                <label for="stock-po" class="label">No. Purchase Order</label>
                                <input id="stock-po" name="purchase_order_no" type="text" maxlength="191" value="{{ old('purchase_order_no') }}" placeholder="Nomor PO (opsional)" class="input">
                                @error('purchase_order_no')
                                    <p class="form-error">{{ $message }}</p>
                                @enderror
                            </div>
                        </div>

                        <div x-show="isCustomerReturn" class="rounded-xl border border-amber-200 bg-amber-50/70 p-4">
                            <label for="stock-condition" class="label">Kondisi Barang Retur</label>
                            <select id="stock-condition" name="condition" x-model="condition" class="input">
                                <option value="sellable" @selected(old('condition', 'sellable') === 'sellable')>Layak jual — menambah stok tersedia</option>
                                <option value="damaged" @selected(old('condition') === 'damaged')>Rusak — tidak menambah stok tersedia</option>
                                <option value="unsellable" @selected(old('condition') === 'unsellable')>Tidak layak jual — tidak menambah stok tersedia</option>
                            </select>
                            <p class="mt-2 flex items-start gap-1.5 text-[11px] leading-relaxed text-amber-800">
                                <i data-lucide="triangle-alert" class="mt-0.5 h-3.5 w-3.5 shrink-0" aria-hidden="true"></i>
                                <span>Barang retur rusak/tidak layak jual tetap dicatat sebagai audit, tetapi tidak ditambahkan ke stok tersedia.</span>
                            </p>
                        </div>

                        <div x-show="showInternal">
                            <label for="stock-purpose" class="label">Tujuan / Keperluan Internal</label>
                            <input id="stock-purpose" name="internal_purpose" type="text" maxlength="191" value="{{ old('internal_purpose') }}" placeholder="Contoh: pemakaian toko, sampel, hadiah" :required="showInternal" class="input">
                            @error('internal_purpose')
                                <p class="form-error">{{ $message }}</p>
                            @enderror
                        </div>

                        <div x-show="showDamage">
                            <label for="stock-damage-type" class="label">Jenis Kerusakan</label>
                            <input id="stock-damage-type" name="damage_type" type="text" list="stock-damage-options" maxlength="120" value="{{ old('damage_type') }}" placeholder="Contoh: pecah, cacat produksi, kemasan rusak" :required="showDamage" class="input">
                            <datalist id="stock-damage-options">
                                <option value="Pecah / rusak fisik"></option>
                                <option value="Cacat produksi"></option>
                                <option value="Kemasan rusak"></option>
                                <option value="Kadaluarsa"></option>
                            </datalist>
                            @error('damage_type')
                                <p class="form-error">{{ $message }}</p>
                            @enderror
                        </div>

                        <div x-show="showLost">
                            <label for="stock-lost-reason" class="label">Alasan Kehilangan</label>
                            <input id="stock-lost-reason" name="lost_reason" type="text" maxlength="191" value="{{ old('lost_reason') }}" placeholder="Contoh: hilang saat pengiriman, selisih audit" :required="showLost" class="input">
                            @error('lost_reason')
                                <p class="form-error">{{ $message }}</p>
                            @enderror
                        </div>

                        <div class="grid gap-4 sm:grid-cols-2" x-show="showUnitCost || showSalePrice">
                            <div x-show="showUnitCost">
                                <label for="stock-unit-cost" class="label">Harga Beli / HPP per Unit</label>
                                <input id="stock-unit-cost" name="unit_cost" x-model="unitCost" type="number" min="0" step="0.01" :placeholder="preview ? angka(preview.hpp) : '0'" class="input">
                                <p class="form-hint">Kosongkan untuk memakai HPP produk saat ini.</p>
                                @error('unit_cost')
                                    <p class="form-error">{{ $message }}</p>
                                @enderror
                            </div>
                            <div x-show="showSalePrice">
                                <label for="stock-unit-price" class="label">Harga Jual per Unit</label>
                                <input id="stock-unit-price" name="unit_price" x-model="unitPrice" type="number" min="0" step="0.01" :placeholder="preview ? angka(preview.price) : '0'" class="input">
                                <p class="form-hint">Kosongkan untuk memakai harga jual produk saat ini.</p>
                                @error('unit_price')
                                    <p class="form-error">{{ $message }}</p>
                                @enderror
                            </div>
                        </div>

                        <div class="grid gap-4 sm:grid-cols-2" x-show="showDiscount || isPurchase">
                            <div x-show="showDiscount">
                                <label for="stock-discount" class="label">Diskon Transaksi</label>
                                <input id="stock-discount" name="discount" x-model="discount" type="number" min="0" step="0.01" placeholder="0" class="input">
                                @error('discount')
                                    <p class="form-error">{{ $message }}</p>
                                @enderror
                            </div>
                            <div x-show="isPurchase">
                                <label for="stock-extra-cost" class="label">Biaya Tambahan</label>
                                <input id="stock-extra-cost" name="extra_cost" x-model="extraCost" type="number" min="0" step="0.01" placeholder="0" class="input">
                                <p class="form-hint">Contoh: ongkos kirim atau biaya bongkar.</p>
                                @error('extra_cost')
                                    <p class="form-error">{{ $message }}</p>
                                @enderror
                            </div>
                        </div>

                        <div>
                            <label for="stock-note" class="label">Catatan</label>
                            <textarea id="stock-note" name="note" rows="3" maxlength="500" :required="['adjustment_in', 'adjustment_out'].includes(category)" placeholder="Catatan atau alasan transaksi..." class="input resize-y">{{ old('note') }}</textarea>
                            @error('note')
                                <p class="form-error">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="stock-attachment" class="label">Lampiran <span class="font-normal text-ink-400">(opsional)</span></label>
                            <input id="stock-attachment" name="attachment" type="file" accept="image/*,application/pdf" class="block w-full text-xs text-ink-600 file:mr-3 file:rounded-lg file:border-0 file:bg-ink-100 file:px-3 file:py-2 file:text-xs file:font-semibold file:text-ink-700 hover:file:bg-ink-200">
                            <p class="form-hint">Foto barang rusak, invoice, surat jalan, atau bukti retur. Maks. 4 MB.</p>
                            @error('attachment')
                                <p class="form-error">{{ $message }}</p>
                            @enderror
                        </div>

                        <div x-show="isMarketplaceOrder" class="rounded-xl border border-sky-200 bg-sky-50/70 px-3 py-2.5 text-[11px] leading-relaxed text-sky-900">
                            <p>Pesanan marketplace yang sudah tersinkron otomatis sudah mengurangi stok. Nomor pesanan yang sama akan ditolak untuk mencegah pengurangan stok ganda.</p>
                        </div>

                        <div class="flex flex-wrap justify-end gap-2 border-t border-ink-200/70 pt-4">
                            <a href="{{ route('stock.history') }}" class="btn btn-secondary">Riwayat Stok</a>
                            <button type="submit" class="btn btn-primary" :disabled="isInsufficient">
                                <i data-lucide="save" class="h-4 w-4" aria-hidden="true"></i>
                                {{ $isIncoming ? 'Simpan Barang Masuk' : 'Simpan Barang Keluar' }}
                            </button>
                        </div>
                    </form>
                </section>
            </div>

            <div class="min-w-0">
                <section class="card overflow-hidden p-5 sm:p-6 lg:sticky lg:top-24">
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <h2 class="section-title">Ringkasan</h2>
                            <p class="mt-1 text-xs text-ink-500">Perkiraan perubahan stok.</p>
                        </div>
                        <span class="rounded-full px-2.5 py-1 text-[10px] font-bold" :class="movementType === 'in' ? 'bg-emerald-50 text-emerald-700' : 'bg-sky-50 text-sky-700'" x-text="categoryLabel"></span>
                    </div>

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
                            <dd class="font-semibold" :class="movementType === 'in' ? 'text-emerald-700' : 'text-sky-700'" x-text="(stockDelta > 0 ? '+' : stockDelta < 0 ? '-' : '') + angka(Math.abs(stockDelta))"></dd>
                        </div>
                        <div class="flex items-center justify-between gap-4 border-t border-ink-200/70 pt-3">
                            <dt class="font-semibold text-ink-700">Stok Setelah</dt>
                            <dd class="text-base font-bold" :class="stockAfter < 0 ? 'text-red-600' : 'text-ink-900'" x-text="angka(stockAfter)"></dd>
                        </div>
                    </dl>

                    <p x-show="!affectsStock" class="mt-3 flex items-start gap-1.5 rounded-lg bg-amber-50 px-2.5 py-2 text-[11px] font-medium text-amber-800">
                        <i data-lucide="triangle-alert" class="mt-0.5 h-3.5 w-3.5 shrink-0" aria-hidden="true"></i>
                        <span>Barang retur rusak tidak menambah stok tersedia.</span>
                    </p>

                    <p x-show="isInsufficient" class="mt-3 flex items-start gap-1.5 text-xs font-medium text-red-600">
                        <i data-lucide="triangle-alert" class="mt-0.5 h-3.5 w-3.5 shrink-0" aria-hidden="true"></i>
                        <span>Jumlah keluar melebihi stok yang tersedia.</span>
                    </p>

                    <div x-show="preview" class="mt-5 space-y-3 border-t border-ink-200/70 pt-4 text-sm">
                        <div class="flex items-center justify-between gap-4">
                            <span class="text-ink-500" x-text="unitLabel"></span>
                            <span class="font-semibold text-ink-900" x-text="rupiah(unitValue)"></span>
                        </div>
                        <div class="flex items-center justify-between gap-4">
                            <span class="text-ink-500" x-text="totalLabel"></span>
                            <span class="font-bold text-ink-900" x-text="rupiah(previewTotal)"></span>
                        </div>
                    </div>

                    <div x-show="!preview" class="mt-4 rounded-xl border border-dashed border-ink-200 px-4 py-6 text-center text-xs text-ink-500">
                        Pilih barang untuk melihat ringkasan.
                    </div>

                    <div class="mt-5 flex items-start gap-2 rounded-xl bg-forest-50 px-3 py-2.5 text-[11px] leading-relaxed text-forest-800">
                        <i data-lucide="info" class="mt-0.5 h-3.5 w-3.5 shrink-0" aria-hidden="true"></i>
                        <p>HPP diperbarui hanya dari pembelian dan stok awal. Penjualan, retur, dan penyesuaian tidak mengubah HPP. Stok PO tidak dihitung sebagai stok tersedia.</p>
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
