@extends('layouts.app')

@section('title', $filters['tab'] === 'masuk' ? 'Barang Masuk' : 'Barang Keluar')
@section('subtitle', $filters['tab'] === 'masuk' ? 'Catat penerimaan barang dan penyesuaian stok' : 'Catat pengeluaran barang dan penyesuaian stok')

@php
    $isIncoming = $filters['tab'] === 'masuk';
    $defaultVariationId = (string) old('variation_id', $initialVariationId ?: '');
    $movementType = $isIncoming ? 'in' : 'out';
    $defaultCategory = old('transaction_category', $isIncoming ? 'purchase' : 'sale_manual');
    $today = now()->toDateString();
@endphp

@section('content')
    <div
        class="mx-auto max-w-7xl space-y-5"
        @combobox-change.window="if ($event.detail.name === 'variation_id') variationId = $event.detail.value"
        x-data="{
            movementType: @js($movementType),
            variationId: @js($defaultVariationId),
            quantity: @js(old('quantity', '')),
            category: @js($defaultCategory),
            condition: @js(old('condition', 'sellable')),
            unitCost: @js(old('unit_cost', '')),
            unitPrice: @js(old('unit_price', '')),
            discount: @js(old('discount', '')),
            extraCost: @js(old('extra_cost', '')),
            attachmentPreviews: [],
            attachmentWarning: '',
            attachmentDragging: false,
            handleAttachmentDrop(event) {
                this.attachmentDragging = false;
                const files = Array.from(event.dataTransfer?.files || []);
                if (!files.length || !this.$refs.attachmentInput) {
                    return;
                }
                if (typeof DataTransfer !== 'undefined') {
                    const transfer = new DataTransfer();
                    files.slice(0, 3).forEach((file) => transfer.items.add(file));
                    this.$refs.attachmentInput.files = transfer.files;
                }
                this.handleAttachments({ target: this.$refs.attachmentInput });
            },
            handleAttachments(event) {
                this.attachmentPreviews.forEach((item) => {
                    if (item.previewUrl) URL.revokeObjectURL(item.previewUrl);
                });
                let files = Array.from(event.target.files || []);
                this.attachmentWarning = '';
                if (files.length > 3) {
                    files = files.slice(0, 3);
                    this.attachmentWarning = 'Maksimal 3 lampiran. Hanya 3 file pertama yang digunakan.';
                    if (typeof DataTransfer !== 'undefined' && event.target) {
                        const transfer = new DataTransfer();
                        files.forEach((file) => transfer.items.add(file));
                        event.target.files = transfer.files;
                    }
                }
                this.attachmentPreviews = files.map((file) => {
                    const isImage = file.type.startsWith('image/');
                    const isPdf = file.type === 'application/pdf';
                    return {
                        name: file.name,
                        size: file.size >= 1048576
                            ? (file.size / 1048576).toFixed(2) + ' MB'
                            : Math.max(1, Math.round(file.size / 1024)) + ' KB',
                        isImage,
                        isPdf,
                        previewUrl: (isImage || isPdf) ? URL.createObjectURL(file) : null,
                    };
                });
            },
            clearAttachments() {
                this.attachmentPreviews.forEach((item) => {
                    if (item.previewUrl) URL.revokeObjectURL(item.previewUrl);
                });
                this.attachmentPreviews = [];
                if (this.$refs.attachmentInput) {
                    this.$refs.attachmentInput.value = '';
                }
            },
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
            init() {
                const validValues = this.categories[this.movementType].map((item) => item.value);
                if (!validValues.includes(this.category)) {
                    this.category = validValues[0];
                }

                if (this.movementType === 'out' && (this.unitPrice === null || this.unitPrice === '')) {
                    this.unitPrice = this.preview?.price ?? '';
                }

                this.$watch('variationId', () => {
                    if (this.movementType === 'out') {
                        this.unitPrice = this.preview?.price ?? '';
                    }
                });

                this.$watch('category', () => {
                    if (this.isSaleCategory && (this.unitPrice === null || this.unitPrice === '')) {
                        this.unitPrice = this.preview?.price ?? '';
                    }
                });
            },
            get preview() {
                return this.variationPreviews[String(this.variationId)] || null;
            },
            get quantityValue() {
                return Math.max(0, Number(this.quantity) || 0);
            },
            get stockBefore() {
                return Number(this.preview?.stock) || 0;
            },
            get isPurchase() { return this.category === 'purchase'; },
            get isOpening() { return this.category === 'opening_stock'; },
            get isCustomerReturn() { return this.category === 'customer_return'; },
            get isMarketplaceOrder() { return this.category === 'marketplace_order'; },
            get isSaleCategory() { return ['sale_manual', 'marketplace_order'].includes(this.category); },
            get isAdjustment() { return ['adjustment_in', 'adjustment_out'].includes(this.category); },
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
                return this.movementType === 'out' && this.affectsStock && this.quantityValue > this.stockBefore;
            },
            parsePositiveNumber(val, fallback) {
                const parsed = parseFloat(val);
                return val !== null && val !== '' && !Number.isNaN(parsed) && parsed >= 0 ? parsed : fallback;
            },
            get effectiveUnitCost() {
                return this.parsePositiveNumber(this.unitCost, Number(this.preview?.hpp) || 0);
            },
            get effectiveUnitPrice() {
                return this.parsePositiveNumber(this.unitPrice, Number(this.preview?.price) || 0);
            },
            get unitValue() {
                if (this.movementType === 'in' && this.showUnitCost) return this.effectiveUnitCost;
                if (this.movementType === 'out' && this.showSalePrice) return this.effectiveUnitPrice;
                return Number(this.preview?.hpp) || 0;
            },
            get previewTotal() {
                const gross = this.quantityValue * this.unitValue;
                const discount = Math.max(0, Number(this.discount) || 0);
                const extra = Math.max(0, Number(this.extraCost) || 0);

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
                if (this.showUnitCost) return 'HPP Produk';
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
        <div class="flex flex-wrap items-center justify-between gap-2">
            <x-ui.breadcrumb :items="[
                ['label' => 'Stok', 'url' => route('stock.index')],
                ['label' => $isIncoming ? 'Barang Masuk' : 'Barang Keluar'],
            ]" />
            <a href="{{ route('stock.movements.export', ['type' => $movementType]) }}" class="btn btn-sm inline-flex items-center gap-1.5 bg-emerald-600 text-white shadow-sm hover:bg-emerald-700 focus-visible:ring-emerald-500">
                <i data-lucide="file-spreadsheet" class="h-3.5 w-3.5 shrink-0" aria-hidden="true"></i>
                Ekspor Excel
            </a>
        </div>

        <div class="grid items-start gap-5 lg:grid-cols-12">
            {{-- Kolom Form Utama --}}
            <div class="min-w-0 lg:col-span-8">
                <section class="card overflow-hidden">
                    <header class="flex items-center gap-3 border-b border-ink-200/70 px-5 py-4 sm:px-6">
                        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl {{ $isIncoming ? 'bg-emerald-50 text-emerald-600' : 'bg-sky-50 text-sky-600' }}">
                            <i data-lucide="{{ $isIncoming ? 'arrow-down-to-line' : 'arrow-up-from-line' }}" class="h-5 w-5" aria-hidden="true"></i>
                        </span>
                        <div class="min-w-0">
                            <h2 class="section-title">Informasi Transaksi</h2>
                            <p class="section-subtitle">Stok utama otomatis diperbarui setelah transaksi disimpan.</p>
                        </div>
                    </header>

                    <form method="POST" action="{{ route('stock.movements.store') }}" enctype="multipart/form-data" class="space-y-5 p-5 sm:p-6">
                        @csrf
                        <input type="hidden" name="type" value="{{ $movementType }}">
                        <input type="hidden" name="idempotency_key" value="{{ old('idempotency_key', (string) \Illuminate\Support\Str::uuid()) }}">

                        {{-- Data Inti --}}
                        <div class="grid gap-4 sm:grid-cols-2">
                            <div class="sm:col-span-2">
                                <label for="stock-category" class="label">Kategori Transaksi <span class="font-normal text-red-600">*</span></label>
                                <select id="stock-category" name="transaction_category" x-model="category" required class="input">
                                    <template x-for="option in categories[movementType]" :key="option.value">
                                        <option :value="option.value" x-text="option.label"></option>
                                    </template>
                                </select>
                                @error('transaction_category')
                                    <p class="form-error">{{ $message }}</p>
                                @enderror
                            </div>

                            <div class="sm:col-span-2">
                                <label for="stock-variation" class="label">Produk / Variasi <span class="font-normal text-red-600">*</span></label>
                                <x-ui.combobox
                                    name="variation_id"
                                    id="stock-variation"
                                    :options="$variationOptions->all()"
                                    :selected="$defaultVariationId"
                                    placeholder="Pilih produk / variasi"
                                    search-placeholder="Cari nama produk, variasi, atau SKU..."
                                />
                                @error('variation_id')
                                    <p class="form-error">{{ $message }}</p>
                                @enderror
                            </div>

                            <div>
                                <label for="stock-quantity" class="label">Jumlah <span class="font-normal text-red-600">*</span></label>
                                <input id="stock-quantity" name="quantity" x-model.number="quantity" type="number" min="1" step="1" required placeholder="0" class="input tabular-nums">
                                @if (! $isIncoming)
                                    <p class="form-hint tabular-nums">Stok tersedia: <span x-text="angka(stockBefore)"></span></p>
                                @endif
                                @error('quantity')
                                    <p class="form-error">{{ $message }}</p>
                                @enderror
                            </div>

                            <div>
                                <label for="stock-date" class="label">Tanggal Transaksi <span class="font-normal text-red-600">*</span></label>
                                <input id="stock-date" name="occurred_at" type="date" value="{{ old('occurred_at', $today) }}" max="{{ $today }}" required class="input">
                                @error('occurred_at')
                                    <p class="form-error">{{ $message }}</p>
                                @enderror
                            </div>

                            <div>
                                <label for="stock-reference" class="label"><span x-text="referenceLabel"></span><span x-show="isMarketplaceOrder" x-cloak class="ml-0.5 font-normal text-red-600">*</span></label>
                                <input
                                    id="stock-reference"
                                    name="reference_no"
                                    type="text"
                                    maxlength="191"
                                    value="{{ old('reference_no') }}"
                                    :placeholder="isMarketplaceOrder ? 'Contoh: 251231ABC123' : 'Nomor referensi transaksi'"
                                    :required="isMarketplaceOrder"
                                    class="input"
                                >
                                @error('reference_no')
                                    <p class="form-error">{{ $message }}</p>
                                @enderror
                            </div>

                            <div x-show="showChannel" x-cloak>
                                <label for="stock-channel" class="label">Kanal / Marketplace <span x-show="isMarketplaceOrder" x-cloak class="font-normal text-red-600">*</span></label>
                                <select
                                    id="stock-channel"
                                    name="channel"
                                    :required="isMarketplaceOrder"
                                    class="input"
                                >
                                    <option value="">Pilih kanal</option>
                                    @foreach ($channelOptions as $channelOption)
                                        <option value="{{ $channelOption }}" @selected(old('channel') === $channelOption)>{{ $channelOption }}</option>
                                    @endforeach
                                </select>
                                @error('channel')
                                    <p class="form-error">{{ $message }}</p>
                                @enderror
                            </div>
                        </div>

                        {{-- Detail Pihak / Alasan Kondisional --}}
                        <div x-show="showSupplier" x-cloak class="grid gap-4 sm:grid-cols-2">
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

                            <div x-show="isPurchase" x-cloak>
                                <label for="stock-po" class="label">No. Purchase Order</label>
                                <input id="stock-po" name="purchase_order_no" type="text" maxlength="191" value="{{ old('purchase_order_no') }}" placeholder="Nomor PO" class="input">
                                @error('purchase_order_no')
                                    <p class="form-error">{{ $message }}</p>
                                @enderror
                            </div>
                        </div>

                        <div x-show="isCustomerReturn" x-cloak class="rounded-xl border border-amber-200 bg-amber-50/70 p-4">
                            <label for="stock-condition" class="label">Kondisi Barang Retur</label>
                            <select id="stock-condition" name="condition" x-model="condition" class="input">
                                <option value="sellable">Layak jual — menambah stok tersedia</option>
                                <option value="damaged">Rusak — tidak menambah stok tersedia</option>
                                <option value="unsellable">Tidak layak jual — tidak menambah stok tersedia</option>
                            </select>
                            <p class="mt-2 flex items-start gap-1.5 text-xs leading-relaxed text-amber-800">
                                <i data-lucide="triangle-alert" class="mt-0.5 h-3.5 w-3.5 shrink-0" aria-hidden="true"></i>
                                <span>Barang retur rusak atau tidak layak jual tetap dicatat untuk audit, tetapi tidak masuk ke stok tersedia.</span>
                            </p>
                        </div>

                        <div x-show="showInternal" x-cloak>
                            <label for="stock-purpose" class="label">Tujuan / Keperluan Internal <span class="font-normal text-red-600">*</span></label>
                            <input id="stock-purpose" name="internal_purpose" type="text" maxlength="191" value="{{ old('internal_purpose') }}" placeholder="Contoh: pemakaian toko, sampel, hadiah" :required="showInternal" class="input">
                            @error('internal_purpose')
                                <p class="form-error">{{ $message }}</p>
                            @enderror
                        </div>

                        <div x-show="showDamage" x-cloak>
                            <label for="stock-damage-type" class="label">Jenis Kerusakan <span class="font-normal text-red-600">*</span></label>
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

                        <div x-show="showLost" x-cloak>
                            <label for="stock-lost-reason" class="label">Alasan Kehilangan <span class="font-normal text-red-600">*</span></label>
                            <input id="stock-lost-reason" name="lost_reason" type="text" maxlength="191" value="{{ old('lost_reason') }}" placeholder="Contoh: hilang saat pengiriman, selisih audit" :required="showLost" class="input">
                            @error('lost_reason')
                                <p class="form-error">{{ $message }}</p>
                            @enderror
                        </div>

                        {{-- Nilai & Biaya --}}
                        <div x-show="showSalePrice || showDiscount || isPurchase" x-cloak class="grid gap-4 sm:grid-cols-2">
                            <div x-show="showSalePrice" x-cloak>
                                <label for="stock-unit-price" class="label">Harga Jual per Unit</label>
                                <input id="stock-unit-price" name="unit_price" x-model="unitPrice" type="number" min="0" step="0.01" :placeholder="preview ? angka(preview.price) : '0'" class="input tabular-nums">
                                <p class="form-hint">Kosongkan untuk memakai harga jual produk saat ini.</p>
                                @error('unit_price')
                                    <p class="form-error">{{ $message }}</p>
                                @enderror
                            </div>

                            <div x-show="showDiscount" x-cloak>
                                <label for="stock-discount" class="label">Diskon Transaksi</label>
                                <input id="stock-discount" name="discount" x-model="discount" type="number" min="0" step="0.01" placeholder="0" class="input tabular-nums">
                                @error('discount')
                                    <p class="form-error">{{ $message }}</p>
                                @enderror
                            </div>

                            <div x-show="isPurchase" x-cloak>
                                <label for="stock-extra-cost" class="label">Biaya Tambahan</label>
                                <input id="stock-extra-cost" name="extra_cost" x-model="extraCost" type="number" min="0" step="0.01" placeholder="0" class="input tabular-nums">
                                @error('extra_cost')
                                    <p class="form-error">{{ $message }}</p>
                                @enderror
                            </div>
                        </div>

                        {{-- Catatan & Lampiran --}}
                        <div class="space-y-4">
                            <div>
                                <label for="stock-note" class="label">
                                    Catatan
                                    <span x-show="isAdjustment" x-cloak class="font-normal text-red-600">*</span>
                                </label>
                                <textarea
                                    id="stock-note"
                                    name="note"
                                    rows="3"
                                    maxlength="500"
                                    :required="isAdjustment"
                                    placeholder="Catatan atau alasan transaksi..."
                                    class="input resize-y"
                                >{{ old('note') }}</textarea>
                                @error('note')
                                    <p class="form-error">{{ $message }}</p>
                                @enderror
                            </div>

                            <div>
                                <label for="stock-attachment" class="label">
                                    Lampiran
                                </label>
                                <label
                                    for="stock-attachment"
                                    class="upload-dropzone group relative flex cursor-pointer flex-col items-center justify-center gap-2 overflow-hidden rounded-xl bg-ink-50/50 px-4 py-10 text-center transition hover:bg-forest-50/40"
                                    :class="{ 'is-dragging bg-forest-50/70': attachmentDragging }"
                                    @dragover.prevent="attachmentDragging = true"
                                    @dragleave.prevent="attachmentDragging = false"
                                    @drop.prevent="handleAttachmentDrop($event)"
                                >
                                    <svg class="pointer-events-none absolute inset-0 h-full w-full text-ink-300" aria-hidden="true">
                                        <rect x="1.25" y="1.25" width="100%" height="100%" rx="11" ry="11" fill="none" stroke="currentColor" stroke-width="1.25" stroke-dasharray="5 5" style="width: calc(100% - 2.5px); height: calc(100% - 2.5px);" />
                                    </svg>
                                    <span class="relative flex h-11 w-11 items-center justify-center rounded-full bg-white text-forest-600 shadow-xs ring-1 ring-ink-200 transition group-hover:ring-forest-200">
                                        <i data-lucide="upload" class="h-5 w-5" aria-hidden="true"></i>
                                    </span>
                                    <span class="text-xs font-semibold text-ink-800">Pilih file atau tarik ke sini</span>
                                    <span class="text-[11px] text-ink-500">Maks. 3 file &middot; JPG, PNG, WebP, atau PDF &middot; 4 MB per file</span>
                                    <input
                                        id="stock-attachment"
                                        name="attachments[]"
                                        type="file"
                                        accept="image/*,application/pdf"
                                        multiple
                                        x-ref="attachmentInput"
                                        @change="handleAttachments($event)"
                                        class="sr-only"
                                    >
                                </label>
                                <p x-show="attachmentWarning" x-text="attachmentWarning" class="mt-1 text-[11px] font-medium text-amber-700"></p>
                                <div x-show="attachmentPreviews.length > 0" x-cloak class="mt-3 space-y-2">
                                    <template x-for="(attachment, index) in attachmentPreviews" :key="index">
                                        <div class="flex items-center gap-3 rounded-xl border border-ink-200 bg-ink-50/60 p-3">
                                            <template x-if="attachment.isImage && attachment.previewUrl">
                                                <img :src="attachment.previewUrl" :alt="attachment.name" class="h-16 w-16 shrink-0 rounded-lg border border-ink-200 bg-white object-cover">
                                            </template>
                                            <template x-if="attachment.isPdf && attachment.previewUrl">
                                                <iframe :src="attachment.previewUrl" title="Preview dokumen" class="h-16 w-24 shrink-0 rounded-lg border border-ink-200 bg-white"></iframe>
                                            </template>
                                            <template x-if="!attachment.isImage && !attachment.isPdf">
                                                <span class="flex h-16 w-16 shrink-0 items-center justify-center rounded-lg border border-ink-200 bg-white text-ink-400">
                                                    <i data-lucide="file-text" class="h-6 w-6" aria-hidden="true"></i>
                                                </span>
                                            </template>
                                            <div class="min-w-0 flex-1">
                                                <p class="break-all text-xs font-semibold text-ink-900" x-text="attachment.name"></p>
                                                <p class="mt-0.5 text-[11px] text-ink-500" x-text="attachment.size"></p>
                                                <p class="mt-1 text-[11px] font-medium text-emerald-700" x-text="attachment.isImage ? 'Preview gambar siap diunggah' : (attachment.isPdf ? 'Preview dokumen siap diunggah' : 'File siap diunggah')"></p>
                                            </div>
                                        </div>
                                    </template>
                                    <button type="button" @click="clearAttachments()" class="text-[11px] font-semibold text-red-600 hover:underline">Hapus semua lampiran</button>
                                </div>
                            @error('attachment')
                                    <p class="form-error">{{ $message }}</p>
                                @enderror
                            </div>
                        </div>

                        <div x-show="isMarketplaceOrder" x-cloak class="rounded-xl border border-sky-200 bg-sky-50/70 px-3.5 py-2.5 text-xs leading-relaxed text-sky-900">
                            Pesanan marketplace yang sudah tersinkron otomatis sudah mengurangi stok. Nomor pesanan yang sama akan ditolak untuk mencegah pengurangan ganda.
                        </div>

                        <div class="flex flex-wrap items-center justify-end gap-3">
                            <button type="submit" class="btn btn-primary" :disabled="isInsufficient">
                                <i data-lucide="save" class="h-4 w-4" aria-hidden="true"></i>
                                {{ $isIncoming ? 'Simpan Barang Masuk' : 'Simpan Barang Keluar' }}
                            </button>
                        </div>
                    </form>
                </section>
            </div>

            {{-- Kolom Ringkasan --}}
            <aside class="min-w-0 lg:col-span-4">
                <section class="card overflow-hidden p-5 sm:p-6 lg:sticky lg:top-24" aria-live="polite">
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <h2 class="section-title">Ringkasan</h2>
                        </div>
                        <span
                            class="shrink-0 rounded-full px-2.5 py-1 text-[11px] font-semibold"
                            :class="movementType === 'in' ? 'bg-emerald-50 text-emerald-700' : 'bg-sky-50 text-sky-700'"
                            x-text="categoryLabel"
                        ></span>
                    </div>

                    <template x-if="preview">
                        <div class="mt-4 rounded-xl border border-ink-200/70 bg-ink-50/60 p-3">
                            <div class="flex items-center gap-3">
                                <template x-if="preview.image_url">
                                    <img :src="preview.image_url" :alt="preview.name" class="h-12 w-12 shrink-0 rounded-lg border border-ink-200 bg-white object-cover" referrerpolicy="no-referrer">
                                </template>
                                <template x-if="!preview.image_url">
                                    <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-lg border border-ink-200 bg-white text-ink-400">
                                        <i data-lucide="package" class="h-5 w-5" aria-hidden="true"></i>
                                    </span>
                                </template>
                                <div class="min-w-0 flex-1">
                                    <p class="truncate text-sm font-bold text-ink-900" x-text="preview.name"></p>
                                    <p class="truncate text-xs text-ink-500"><span x-text="preview.variation"></span><template x-if="preview.sku"><span> &middot; <span x-text="preview.sku"></span></span></template></p>
                                    <p class="mt-0.5 truncate text-[11px] text-ink-400" x-text="preview.shop"></p>
                                </div>
                            </div>
                        </div>
                    </template>

                    <div x-show="!preview" x-cloak class="mt-4 rounded-xl border border-dashed border-ink-200 px-4 py-6 text-center text-xs text-ink-500">
                        Pilih produk atau variasi untuk melihat ringkasan.
                    </div>

                    <dl x-cloak class="mt-5 space-y-2.5 text-sm tabular-nums">
                        <div class="flex items-center justify-between gap-4">
                            <dt class="text-ink-500">Stok Saat Ini</dt>
                            <dd class="font-semibold text-ink-900" x-text="preview ? angka(stockBefore) : '-'"></dd>
                        </div>
                        <div class="flex items-center justify-between gap-4">
                            <dt class="text-ink-500">Stok Minimum</dt>
                            <dd class="font-semibold text-ink-900" x-text="preview ? angka(preview?.min_stock ?? 0) : '-'"></dd>
                        </div>
                        <div class="flex items-center justify-between gap-4">
                            <dt class="text-ink-500" x-text="movementType === 'in' ? 'Jumlah Masuk' : 'Jumlah Keluar'"></dt>
                            <dd
                                class="font-semibold"
                                :class="stockDelta > 0 ? 'text-emerald-700' : (stockDelta < 0 ? 'text-sky-700' : 'text-ink-500')"
                                x-text="preview ? ((stockDelta > 0 ? '+' : stockDelta < 0 ? '-' : '') + angka(Math.abs(stockDelta))) : '-'"
                            ></dd>
                        </div>
                        <div class="flex items-center justify-between gap-4 border-t border-ink-200/70 pt-3">
                            <dt class="font-semibold text-ink-700">Stok Setelah</dt>
                            <dd class="text-base font-bold" :class="stockAfter < 0 ? 'text-red-600' : 'text-ink-900'" x-text="preview ? angka(stockAfter) : '-'"></dd>
                        </div>
                    </dl>

                    <p x-show="preview && !affectsStock" x-cloak class="mt-3 flex items-start gap-1.5 rounded-lg bg-amber-50 px-3 py-2 text-xs font-medium text-amber-800">
                        <i data-lucide="triangle-alert" class="mt-0.5 h-3.5 w-3.5 shrink-0" aria-hidden="true"></i>
                        <span>Barang retur rusak/tidak layak jual tidak menambah stok tersedia.</span>
                    </p>

                    <p x-show="preview && isInsufficient" x-cloak class="mt-3 flex items-start gap-1.5 rounded-lg bg-red-50 px-3 py-2 text-xs font-medium text-red-700">
                        <i data-lucide="triangle-alert" class="mt-0.5 h-3.5 w-3.5 shrink-0" aria-hidden="true"></i>
                        <span>Jumlah keluar melebihi stok yang tersedia.</span>
                    </p>

                    <div x-cloak class="mt-5 space-y-2.5 border-t border-ink-200/70 pt-4 text-sm tabular-nums">
                        <div class="flex items-center justify-between gap-4">
                            <span class="text-ink-500" x-text="unitLabel"></span>
                            <span class="font-semibold text-ink-900" x-text="preview ? rupiah(unitValue) : '-'"></span>
                        </div>
                        <div class="flex items-center justify-between gap-4">
                            <span class="text-ink-500" x-text="totalLabel"></span>
                            <span class="text-base font-bold text-ink-900" x-text="preview ? rupiah(previewTotal) : '-'"></span>
                        </div>
                    </div>

                    <div class="mt-5 flex items-start gap-2 rounded-xl bg-forest-50 px-3.5 py-2.5 text-xs leading-relaxed text-forest-800">
                        <i data-lucide="info" class="mt-0.5 h-4 w-4 shrink-0" aria-hidden="true"></i>
                        <p>Stok PO tidak dihitung sebagai stok tersedia.</p>
                    </div>
                </section>
            </aside>
        </div>
    </div>
@endsection
