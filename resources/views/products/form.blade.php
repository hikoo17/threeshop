@extends('layouts.app')

@section('title', $product ? 'Ubah Produk' : 'Tambah Produk')
@section('subtitle', $product ? 'Perbarui informasi dan stok produk' : 'Tambahkan produk baru ke katalog Shopee')

@php
    $editing = $product !== null;
    $existingImages = $editing ? $product->imageList() : [];

    $initialVariants = old('variants');
    if (! is_array($initialVariants) || $initialVariants === []) {
        if ($editing) {
            $initialVariants = $product->variations->map(fn ($variation) => [
                'id' => (string) $variation->id,
                'name' => $variation->isDefault() ? '' : (string) $variation->name,
                'sku' => (string) ($variation->sku ?? ''),
                'price' => (string) $variation->price,
                'stock_available' => (string) $variation->stock_available,
                'stock_po' => (string) $variation->stock_po,
                'is_po' => (bool) $variation->is_po,
                'po_days' => (string) ($variation->po_days ?? '7'),
                'po_note' => (string) ($variation->po_note ?? ''),
                'image_url' => (string) ($variation->image_url ?? ''),
            ])->values()->all();
        }
        if (! is_array($initialVariants) || $initialVariants === []) {
            $initialVariants = [['id' => '', 'name' => '', 'sku' => '', 'price' => '', 'stock_available' => '0', 'stock_po' => '0', 'is_po' => false, 'po_days' => '7', 'po_note' => '', 'image_url' => '']];
        }
    }
    $initialVariants = array_map(fn ($variant) => [
        'id' => (string) ($variant['id'] ?? ''),
        'name' => (string) ($variant['name'] ?? ''),
        'sku' => (string) ($variant['sku'] ?? ''),
        'price' => (string) ($variant['price'] ?? ''),
        'stock_available' => (string) ($variant['stock_available'] ?? '0'),
        'stock_po' => (string) ($variant['stock_po'] ?? '0'),
        'is_po' => filter_var($variant['is_po'] ?? false, FILTER_VALIDATE_BOOLEAN),
        'po_days' => (string) ($variant['po_days'] ?? '7'),
        'po_note' => (string) ($variant['po_note'] ?? ''),
        'image_url' => (string) ($variant['image_url'] ?? ''),
    ], array_values($initialVariants));
    $selectedChannelIds = array_values(array_filter(array_map('intval', (array) old('channels', $selectedChannels ?? []))));
    $selectedPlatformCodes = [];

    foreach (($channelOptions ?? []) as $channelOption) {
        $platformShopIds = array_column($channelOption['shops'] ?? [], 'id');
        if (array_intersect($platformShopIds, $selectedChannelIds)) {
            $selectedPlatformCodes[] = $channelOption['code'];
        }
    }
@endphp

@section('content')
    <div class="space-y-5">
        @php
            $breadcrumbItems = $editing
                ? [
                    ['label' => 'Produk', 'url' => route('products.index')],
                    ['label' => $product->name, 'url' => route('products.show', $product->id)],
                    ['label' => 'Ubah Produk'],
                ]
                : [
                    ['label' => 'Produk', 'url' => route('products.index')],
                    ['label' => 'Tambah Produk'],
                ];
        @endphp
        <x-ui.breadcrumb :items="$breadcrumbItems" />

        @if (! $editing && $shops->isEmpty())
            <x-ui.alert tone="warning">
                Belum ada toko Shopee terhubung. <a href="{{ route('connections.index') }}" class="font-semibold underline">Hubungkan akun Shopee</a> terlebih dahulu.
            </x-ui.alert>
        @else
            <form
                method="POST"
                action="{{ $editing ? route('products.update', $product->id) : route('products.store') }}"
                enctype="multipart/form-data"
                class="space-y-5"
                x-data="{
                    variants: {!! \Illuminate\Support\Js::from($initialVariants) !!}.map((variant, index) => ({ ...variant, key: 'v' + index, imagePreview: variant.image_url || '' })),
                    platforms: { shopee: {{ in_array('shopee', $selectedPlatformCodes, true) ? 'true' : 'false' }}, tiktok: {{ in_array('tiktok', $selectedPlatformCodes, true) ? 'true' : 'false' }}, lazada: {{ in_array('lazada', $selectedPlatformCodes, true) ? 'true' : 'false' }} },
                    existingImages: {!! \Illuminate\Support\Js::from($existingImages) !!},
                    removedExisting: [],
                    removeImage: {{ old('remove_image') ? 'true' : 'false' }},
                    coverPreview: '',
                    galleryFiles: [],
                    galleryPreviews: [],
                    galleryError: '',
                    videoPreview: '',
                    get existingUsableCount() {
                        return Math.max(0, this.existingImages.length - (this.removeImage ? 1 : 0) - this.removedExisting.length);
                    },
                    toggleExisting(url) {
                        if (this.removedExisting.includes(url)) {
                            this.removedExisting = this.removedExisting.filter(item => item !== url);
                        } else {
                            this.removedExisting.push(url);
                        }
                    },
                    get photoCount() {
                        return this.existingUsableCount + (this.coverPreview ? 1 : 0) + this.galleryFiles.length;
                    },
                    slotForGallery(index) {
                        return this.existingUsableCount + (this.coverPreview ? 1 : 0) + index + 1;
                    },
                    addVariant() {
                        this.variants.push({
                            key: 'v' + Date.now() + Math.random().toString(16).slice(2),
                            id: '', name: '', sku: '', price: '', stock_available: '0', stock_po: '0', is_po: false, po_days: '7', po_note: '', image_url: '', imagePreview: '',
                        });
                    },
                    removeVariant(index) {
                        if (this.variants.length > 1) this.variants.splice(index, 1);
                    },
                    pickCover(event) {
                        const file = event.target.files[0];
                        this.coverPreview = file ? URL.createObjectURL(file) : '';
                    },
                    pickGallery(event) {
                        const input = event.target;
                        const incoming = Array.from(input.files || []);
                        const room = Math.max(0, 9 - this.existingUsableCount - (this.coverPreview ? 1 : 0) - this.galleryFiles.length);
                        const accepted = incoming.slice(0, room);
                        this.galleryFiles = [...this.galleryFiles, ...accepted];
                        this.galleryPreviews = this.galleryFiles.map(file => URL.createObjectURL(file));
                        const dt = new DataTransfer();
                        this.galleryFiles.forEach(file => dt.items.add(file));
                        input.files = dt.files;
                        this.galleryError = accepted.length < incoming.length ? 'Maksimal 9 foto total termasuk cover.' : '';
                    },
                    removeGalleryFile(index) {
                        this.galleryFiles.splice(index, 1);
                        this.galleryPreviews = this.galleryFiles.map(file => URL.createObjectURL(file));
                        const input = document.getElementById('product-images');
                        if (input) {
                            const dt = new DataTransfer();
                            this.galleryFiles.forEach(file => dt.items.add(file));
                            input.files = dt.files;
                        }
                    },
                    pickVariantImage(event, index) {
                        const file = event.target.files[0];
                        this.variants[index].imagePreview = file ? URL.createObjectURL(file) : '';
                    },
                    pickVideo(event) {
                        const file = event.target.files[0];
                        this.videoPreview = file ? URL.createObjectURL(file) : '';
                    },
                }"
            >
                @csrf
                <input type="hidden" name="channels_present" value="1">
                @if ($editing)
                    @method('PUT')
                @endif

                <div class="grid gap-5 lg:grid-cols-3 lg:items-start">
                    {{-- Kolom Utama --}}
                    <div class="space-y-5 lg:col-span-2">
                        {{-- Informasi Produk --}}
                        <section class="card card-pad">
                            <div class="flex items-center justify-between gap-3">
                                <h2 class="section-title">Informasi Produk</h2>
                                <span class="badge badge-success shrink-0">Wajib</span>
                            </div>

                            <div class="mt-4 space-y-4">
                                <div>
                                    <label for="product-name" class="label">Nama produk <span class="text-red-500">*</span></label>
                                    <input id="product-name" name="name" type="text" value="{{ old('name', $product?->name) }}" required maxlength="255" placeholder="Nama produk" class="input @error('name') input-error @enderror">
                                    @error('name')<p class="form-error"><i data-lucide="circle-alert" class="mt-px h-3.5 w-3.5 shrink-0" aria-hidden="true"></i>{{ $message }}</p>@enderror
                                </div>

                                <div class="grid gap-4 sm:grid-cols-2">
                                    <div>
                                        <div class="flex items-center justify-between gap-2">
                                            <label for="product-category-id" class="label">Kategori Barang</label>
                                            <a href="{{ route('categories.index') }}" class="text-[11px] font-semibold text-forest-700 hover:text-forest-900 hover:underline">Kelola</a>
                                        </div>
                                        <select id="product-category-id" name="product_category_id" class="input @error('product_category_id') input-error @enderror">
                                            <option value="">— Pilih kategori barang —</option>
                                            @foreach (($productCategories ?? []) as $categoryOption)
                                                <option value="{{ $categoryOption->id }}" @selected((string) old('product_category_id', $product?->product_category_id) === (string) $categoryOption->id)>{{ $categoryOption->name }}{{ $categoryOption->is_active ? '' : ' (nonaktif)' }}</option>
                                            @endforeach
                                        </select>
                                        @error('product_category_id')<p class="form-error"><i data-lucide="circle-alert" class="mt-px h-3.5 w-3.5 shrink-0" aria-hidden="true"></i>{{ $message }}</p>@enderror
                                    </div>
                                    <div>
                                        <div class="flex items-center justify-between gap-2">
                                            <label for="product-unit-id" class="label">Satuan Barang</label>
                                            <a href="{{ route('units.index') }}" class="text-[11px] font-semibold text-forest-700 hover:text-forest-900 hover:underline">Kelola</a>
                                        </div>
                                        <select id="product-unit-id" name="unit_id" class="input @error('unit_id') input-error @enderror">
                                            <option value="">— Pilih satuan barang —</option>
                                            @foreach (($units ?? []) as $unitOption)
                                                <option value="{{ $unitOption->id }}" @selected((string) old('unit_id', $product?->unit_id) === (string) $unitOption->id)>{{ $unitOption->abbreviation ? $unitOption->abbreviation.' — ' : '' }}{{ $unitOption->name }}{{ $unitOption->is_active ? '' : ' (nonaktif)' }}</option>
                                            @endforeach
                                        </select>
                                        @error('unit_id')<p class="form-error"><i data-lucide="circle-alert" class="mt-px h-3.5 w-3.5 shrink-0" aria-hidden="true"></i>{{ $message }}</p>@enderror
                                    </div>
                                </div>

                                <div class="grid gap-4 sm:grid-cols-2">
                                    <div>
                                        <label for="product-category" class="label">Groupping</label>
                                        <input id="product-category" name="category_id" type="text" value="{{ old('category_id', $product?->category_id) }}" maxlength="64" placeholder="mis. 300332" class="input @error('category_id') input-error @enderror">
                                        <p class="mt-1.5 text-[11px] leading-relaxed text-ink-500">Grup atau ID kategori marketplace untuk pengelompokan produk.</p>
                                        @error('category_id')<p class="form-error"><i data-lucide="circle-alert" class="mt-px h-3.5 w-3.5 shrink-0" aria-hidden="true"></i>{{ $message }}</p>@enderror
                                    </div>
                                    <div>
                                        <label for="product-gtin" class="label">GTIN / Barcode</label>
                                        <input id="product-gtin" name="gtin_code" type="text" inputmode="numeric" value="{{ old('gtin_code', $product?->gtin_code) }}" maxlength="14" placeholder="8–14 digit" class="input @error('gtin_code') input-error @enderror">
                                        @error('gtin_code')<p class="form-error"><i data-lucide="circle-alert" class="mt-px h-3.5 w-3.5 shrink-0" aria-hidden="true"></i>{{ $message }}</p>@enderror
                                    </div>
                                </div>

                                <div>
                                    <label for="product-description" class="label">Deskripsi <span class="text-red-500">*</span></label>
                                    <textarea id="product-description" name="description" rows="6" maxlength="5000" placeholder="Deskripsi produk" class="input @error('description') input-error @enderror">{{ old('description', $product?->description) }}</textarea>
                                    @error('description')<p class="form-error"><i data-lucide="circle-alert" class="mt-px h-3.5 w-3.5 shrink-0" aria-hidden="true"></i>{{ $message }}</p>@enderror
                                </div>
                            </div>
                        </section>

                        {{-- Media Produk --}}
                        <section class="card card-pad">
                            <div class="flex items-center justify-between gap-3">
                                <h2 class="section-title">Media Produk</h2>
                                <span class="badge badge-info shrink-0">1:1 / 3:4 · <span x-text="photoCount + '/9'"></span></span>
                            </div>

                            <div class="mt-4 grid gap-5 sm:grid-cols-2">
                                {{-- Cover --}}
                                <div>
                                    <label for="product-cover" class="label">Foto cover <span class="font-normal text-ink-400">(JPG/PNG/WEBP, maks. 2 MB)</span></label>

                                    @if ($editing && isset($existingImages[0]))
                                        <div class="mb-2.5 flex items-center gap-3">
                                            <div class="relative shrink-0">
                                                <img src="{{ $existingImages[0] }}" alt="Cover {{ $product->name }}" class="h-16 w-16 rounded-lg border border-ink-100 bg-ink-50 object-cover" referrerpolicy="no-referrer">
                                                <span class="absolute left-1 top-1 rounded bg-ink-900/80 px-1 py-0.5 text-[8px] font-semibold text-white">1/9</span>
                                            </div>
                                            <label class="inline-flex cursor-pointer items-center gap-1.5 text-xs text-ink-600">
                                                <input type="checkbox" name="remove_image" value="1" class="checkbox" x-model="removeImage">
                                                Hapus cover
                                            </label>
                                        </div>
                                    @endif

                                    <div class="flex items-center gap-2.5">
                                        <template x-if="coverPreview">
                                            <div class="relative shrink-0">
                                                <img :src="coverPreview" alt="Preview cover" class="h-16 w-16 rounded-lg border border-ink-100 bg-ink-50 object-cover">
                                                <span class="absolute left-1 top-1 rounded bg-ink-900/80 px-1 py-0.5 text-[8px] font-semibold text-white">1/9</span>
                                            </div>
                                        </template>
                                        <input id="product-cover" name="cover_image" type="file" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" @change="pickCover($event)" class="input @error('cover_image') input-error @enderror">
                                    </div>
                                    @error('cover_image')<p class="form-error"><i data-lucide="circle-alert" class="mt-px h-3.5 w-3.5 shrink-0" aria-hidden="true"></i>{{ $message }}</p>@enderror
                                </div>

                                {{-- Galeri --}}
                                <div>
                                    <label for="product-images" class="label">Foto lainnya</label>

                                    @if ($editing && count($existingImages) > 1)
                                        <div class="mb-2.5 flex flex-wrap gap-2">
                                            @foreach (array_slice($existingImages, 1) as $img)
                                                <div class="relative" x-show="!removedExisting.includes(@js($img))">
                                                    <img src="{{ $img }}" alt="{{ $product->name }}" class="h-12 w-12 rounded-lg border border-ink-100 bg-ink-50 object-cover" referrerpolicy="no-referrer">
                                                    <span class="absolute left-1 top-1 rounded bg-ink-900/80 px-1 py-0.5 text-[8px] font-semibold text-white">{{ $loop->iteration + 1 }}/9</span>
                                                    <button type="button" class="absolute -right-1.5 -top-1.5 flex h-4 w-4 items-center justify-center rounded-full bg-red-600 text-[10px] font-bold leading-none text-white shadow-sm" @click="toggleExisting(@js($img))" aria-label="Hapus foto"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" class="h-2.5 w-2.5" aria-hidden="true"><path d="M3 6h18"/><path d="M8 6V4h8v2"/><path d="M19 6l-1 14H6L5 6"/><path d="M10 11v6"/><path d="M14 11v6"/></svg></button>
                                                </div>
                                            @endforeach
                                        </div>
                                        <template x-for="(url, index) in removedExisting" :key="index">
                                            <input type="hidden" name="remove_images[]" :value="url">
                                        </template>
                                    @endif

                                    <template x-if="galleryPreviews.length > 0">
                                        <div class="mb-2.5 flex flex-wrap gap-2">
                                            <template x-for="(preview, index) in galleryPreviews" :key="index">
                                                <div class="relative">
                                                    <img :src="preview" alt="Preview" class="h-12 w-12 rounded-lg border border-ink-100 bg-ink-50 object-cover">
                                                    <span class="absolute left-1 top-1 rounded bg-ink-900/80 px-1 py-0.5 text-[8px] font-semibold text-white" x-text="slotForGallery(index) + '/9'"></span>
                                                    <button type="button" class="absolute -right-1.5 -top-1.5 flex h-4 w-4 items-center justify-center rounded-full bg-red-600 text-[10px] font-bold leading-none text-white shadow-sm" @click="removeGalleryFile(index)" aria-label="Hapus foto"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" class="h-2.5 w-2.5" aria-hidden="true"><path d="M3 6h18"/><path d="M8 6V4h8v2"/><path d="M19 6l-1 14H6L5 6"/><path d="M10 11v6"/><path d="M14 11v6"/></svg></button>
                                                </div>
                                            </template>
                                        </div>
                                    </template>

                                    <input id="product-images" name="images[]" type="file" multiple accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" @change="pickGallery($event)" class="input @error('images') input-error @enderror">
                                    <p class="mt-1 text-[11px] font-medium text-red-600" x-show="galleryError" x-text="galleryError"></p>
                                    @error('images')<p class="form-error"><i data-lucide="circle-alert" class="mt-px h-3.5 w-3.5 shrink-0" aria-hidden="true"></i>{{ $message }}</p>@enderror
                                    @error('images.0')<p class="form-error"><i data-lucide="circle-alert" class="mt-px h-3.5 w-3.5 shrink-0" aria-hidden="true"></i>{{ $message }}</p>@enderror
                                </div>

                                {{-- Video --}}
                                <div class="border-t border-ink-200/70 pt-4 sm:col-span-2">
                                    <label for="product-video" class="label">Video produk <span class="font-normal text-ink-400">(MP4/MOV/WEBM, maks. 30 MB)</span></label>

                                    <div class="mt-1.5 flex flex-col gap-3 sm:flex-row sm:items-center">
                                        @if ($editing && $product?->video_url)
                                            <div class="flex items-center gap-3">
                                                <video src="{{ $product->video_url }}" controls class="h-20 w-32 rounded-lg border border-ink-100 bg-ink-50 object-contain"></video>
                                                <label class="inline-flex cursor-pointer items-center gap-1.5 text-xs text-ink-600">
                                                    <input type="checkbox" name="remove_video" value="1" class="checkbox" @checked(old('remove_video'))>
                                                    Hapus video
                                                </label>
                                            </div>
                                        @endif

                                        <template x-if="videoPreview">
                                            <video :src="videoPreview" controls class="h-20 w-32 rounded-lg border border-ink-100 bg-ink-50 object-contain"></video>
                                        </template>

                                        <input id="product-video" name="video" type="file" accept=".mp4,.mov,.webm,video/mp4,video/quicktime,video/webm" @change="pickVideo($event)" class="input sm:flex-1 @error('video') input-error @enderror">
                                    </div>
                                    @error('video')<p class="form-error"><i data-lucide="circle-alert" class="mt-px h-3.5 w-3.5 shrink-0" aria-hidden="true"></i>{{ $message }}</p>@enderror
                                </div>
                            </div>
                        </section>

                        {{-- Harga & Stok --}}
                        <section class="card card-pad">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <h2 class="section-title">Harga &amp; Variasi</h2>
                                <button type="button" class="btn btn-secondary btn-sm" @click="addVariant()">
                                    <i data-lucide="plus" class="h-3.5 w-3.5" aria-hidden="true"></i>
                                    Tambah variasi
                                </button>
                            </div>

                            <div class="mt-4 flex flex-wrap items-end justify-between gap-3">
                                <div class="w-full max-w-xs">
                                    <label for="product-original-price" class="label">Harga coret</label>
                                    <div class="relative">
                                        <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5 text-sm font-semibold text-ink-400">Rp</span>
                                        <input id="product-original-price" name="original_price" type="number" min="0" step="0.01" value="{{ old('original_price', $product?->original_price && (float) $product->original_price > (float) $product->price ? $product->original_price : '') }}" placeholder="0" class="input pl-10 @error('original_price') input-error @enderror">
                                    </div>
                                    @error('original_price')<p class="form-error"><i data-lucide="circle-alert" class="mt-px h-3.5 w-3.5 shrink-0" aria-hidden="true"></i>{{ $message }}</p>@enderror
                                </div>
                                <p class="text-[11px] text-ink-500">Status P.O. &amp; estimasi hari diatur per varian dan disinkronkan ke Shopee.</p>
                            </div>

                            <div class="mt-4 space-y-3">
                                <template x-for="(variant, index) in variants" :key="variant.key">
                                    <div class="rounded-xl border border-ink-200/80 bg-ink-50/50 p-4">
                                        <div class="mb-3 flex items-center justify-between gap-2">
                                            <p class="text-xs font-semibold text-ink-700" x-text="variants.length > 1 ? 'Variasi ' + (index + 1) : 'Produk Utama'"></p>
                                            <button type="button" class="btn btn-ghost btn-sm text-red-600 hover:bg-red-50" x-show="variants.length > 1" @click="removeVariant(index)">
                                                <i data-lucide="trash-2" class="h-3.5 w-3.5" aria-hidden="true"></i>
                                                Hapus
                                            </button>
                                        </div>

                                        <input type="hidden" :name="`variants[${index}][id]`" x-model="variant.id">
                                        <input type="hidden" :name="`variants[${index}][stock_available]`" :value="variant.stock_available">
                                        <input type="hidden" :name="`variants[${index}][stock_po]`" :value="variant.stock_po">

                                        {{-- Baris 1: Data utama varian --}}
                                        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-12">
                                            <div class="lg:col-span-5">
                                                <label :for="`variant-name-${index}`" class="label">
                                                    Nama variasi <span class="font-normal text-ink-400" x-show="variants.length > 1">*</span>
                                                </label>
                                                <input :id="`variant-name-${index}`" :name="`variants[${index}][name]`" x-model="variant.name" type="text" maxlength="255" :required="variants.length > 1" placeholder="mis. Merah / L" class="input">
                                            </div>
                                            <div class="lg:col-span-3">
                                                <label :for="`variant-sku-${index}`" class="label">SKU</label>
                                                <input :id="`variant-sku-${index}`" :name="`variants[${index}][sku]`" x-model="variant.sku" type="text" maxlength="191" placeholder="KAOS-M-L" class="input">
                                            </div>
                                            <div class="lg:col-span-4">
                                                <label :for="`variant-price-${index}`" class="label">Harga <span class="text-red-500">*</span></label>
                                                <input :id="`variant-price-${index}`" :name="`variants[${index}][price]`" x-model="variant.price" type="number" min="0" step="0.01" required placeholder="0" class="input">
                                            </div>
                                        </div>

                                        {{-- Baris 2: Pre-Order & Gambar --}}
                                        <div class="mt-3 grid gap-3 border-t border-ink-200/60 pt-3 sm:grid-cols-2 lg:grid-cols-12 lg:items-end">
                                            <div class="lg:col-span-3">
                                                <label class="inline-flex h-[42px] cursor-pointer items-center gap-2 text-xs font-semibold text-ink-800">
                                                    <input type="checkbox" :name="`variants[${index}][is_po]`" value="1" x-model="variant.is_po" class="h-4 w-4 rounded border-ink-300 text-forest-600 focus:ring-forest-500">
                                                    Pre-Order (P.O.)
                                                </label>
                                            </div>
                                            <div class="lg:col-span-2">
                                                <label :for="`variant-po-days-${index}`" class="label">Hari P.O.</label>
                                                <input :id="`variant-po-days-${index}`" :name="`variants[${index}][po_days]`" x-model="variant.po_days" type="number" min="1" max="30" placeholder="7" :disabled="!variant.is_po" class="input disabled:cursor-not-allowed disabled:bg-ink-100 disabled:text-ink-400">
                                            </div>
                                            <div class="lg:col-span-3">
                                                <label :for="`variant-po-note-${index}`" class="label">Catatan P.O.</label>
                                                <input :id="`variant-po-note-${index}`" :name="`variants[${index}][po_note]`" x-model="variant.po_note" type="text" maxlength="255" placeholder="mis. 7 hari kerja" :disabled="!variant.is_po" class="input disabled:cursor-not-allowed disabled:bg-ink-100 disabled:text-ink-400">
                                            </div>
                                            <div class="lg:col-span-4">
                                                <label :for="`variant-image-${index}`" class="label">Foto varian</label>
                                                <div class="flex items-center gap-2">
                                                    <template x-if="variant.imagePreview || variant.image_url">
                                                        <img :src="variant.imagePreview || variant.image_url" alt="Preview foto varian" class="h-10 w-10 shrink-0 rounded-lg border border-ink-100 bg-ink-50 object-cover">
                                                    </template>
                                                    <input :id="`variant-image-${index}`" :name="`variants[${index}][image]`" type="file" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" @change="pickVariantImage($event, index)" class="input">
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </template>
                            </div>
                        </section>

                        {{-- Berat & Dimensi --}}
                        <section class="card card-pad">
                            <h2 class="section-title">Berat &amp; Dimensi Paket</h2>

                            <div class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                                <div>
                                    <label for="product-weight" class="label">Berat (kg)</label>
                                    <input id="product-weight" name="weight" type="number" min="0.01" step="0.01" value="{{ old('weight', $product?->weight) }}" placeholder="0.3" class="input @error('weight') input-error @enderror">
                                    @error('weight')<p class="form-error"><i data-lucide="circle-alert" class="mt-px h-3.5 w-3.5 shrink-0" aria-hidden="true"></i>{{ $message }}</p>@enderror
                                </div>
                                <div>
                                    <label for="product-length" class="label">Panjang (cm)</label>
                                    <input id="product-length" name="package_length" type="number" min="1" step="1" value="{{ old('package_length', $product?->package_length) }}" placeholder="10" class="input @error('package_length') input-error @enderror">
                                    @error('package_length')<p class="form-error"><i data-lucide="circle-alert" class="mt-px h-3.5 w-3.5 shrink-0" aria-hidden="true"></i>{{ $message }}</p>@enderror
                                </div>
                                <div>
                                    <label for="product-width" class="label">Lebar (cm)</label>
                                    <input id="product-width" name="package_width" type="number" min="1" step="1" value="{{ old('package_width', $product?->package_width) }}" placeholder="10" class="input @error('package_width') input-error @enderror">
                                    @error('package_width')<p class="form-error"><i data-lucide="circle-alert" class="mt-px h-3.5 w-3.5 shrink-0" aria-hidden="true"></i>{{ $message }}</p>@enderror
                                </div>
                                <div>
                                    <label for="product-height" class="label">Tinggi (cm)</label>
                                    <input id="product-height" name="package_height" type="number" min="1" step="1" value="{{ old('package_height', $product?->package_height) }}" placeholder="10" class="input @error('package_height') input-error @enderror">
                                    @error('package_height')<p class="form-error"><i data-lucide="circle-alert" class="mt-px h-3.5 w-3.5 shrink-0" aria-hidden="true"></i>{{ $message }}</p>@enderror
                                </div>
                            </div>
                        </section>
                    </div>

                    {{-- Sidebar Sticky --}}
                    <div class="space-y-5 lg:sticky lg:top-5">
                        <section class="card card-pad">
                            <h2 class="section-title">Status &amp; Kanal Marketplace</h2>

                            <div class="mt-4 space-y-4">
                                <input type="hidden" name="status" value="{{ old('status', $product?->status ?? 'inactive') }}">

                                <div class="rounded-xl border border-ink-200/80 bg-ink-50/60 px-3.5 py-3">
                                    <div class="flex items-center justify-between gap-2">
                                        <p class="text-xs font-semibold text-ink-700">Status publikasi</p>
                                        @if (($product?->status ?? 'inactive') === 'active')
                                            <x-ui.badge tone="success" dot>Aktif</x-ui.badge>
                                        @else
                                            <x-ui.badge tone="neutral" dot>Nonaktif</x-ui.badge>
                                        @endif
                                    </div>
                                    <p class="mt-1.5 text-[11px] leading-relaxed text-ink-500">Aktif otomatis jika produk sudah terkirim ke minimal satu channel ecommerce. Nonaktif berarti produk masih draft di web.</p>
                                </div>

                                <div>
                                    <label class="label">Upload ke Ecommerce</label>
                                    <div class="space-y-2">
                                        @foreach ($channelOptions as $channel)
                                            <div class="rounded-xl border border-ink-200/80 bg-white p-3">
                                                <label class="flex items-center gap-2.5">
                                                    <input type="checkbox" x-model="platforms.{{ $channel['code'] }}" class="checkbox">
                                                    <span class="text-xs font-semibold text-ink-900">{{ $channel['label'] }}</span>
                                                    <span class="text-[11px] text-ink-400">({{ count($channel['shops']) }} toko)</span>
                                                </label>
                                                <div x-show="platforms.{{ $channel['code'] }}" x-cloak class="mt-2 space-y-1.5 border-t border-ink-100 pt-2">
                                                    @forelse ($channel['shops'] as $shopOption)
                                                        <label class="flex items-center gap-2 text-[11px] text-ink-700">
                                                            <input type="checkbox" name="channels[]" value="{{ $shopOption['id'] }}" @checked(in_array($shopOption['id'], $selectedChannelIds, true)) class="checkbox">
                                                            {{ $shopOption['name'] }}
                                                        </label>
                                                    @empty
                                                        <p class="text-[11px] text-ink-500">Belum ada toko {{ $channel['label'] }} yang terhubung.</p>
                                                    @endforelse
                                                </div>
                                            </div>
                                        @endforeach
                                    </div>
                                    <input type="hidden" name="shop_id" value="{{ old('shop_id', $defaultShopId) }}">
                                    @error('channels')<p class="form-error"><i data-lucide="circle-alert" class="mt-px h-3.5 w-3.5 shrink-0" aria-hidden="true"></i>{{ $message }}</p>@enderror
                                    @error('channels.*')<p class="form-error"><i data-lucide="circle-alert" class="mt-px h-3.5 w-3.5 shrink-0" aria-hidden="true"></i>{{ $message }}</p>@enderror
                                    @error('shop_id')<p class="form-error"><i data-lucide="circle-alert" class="mt-px h-3.5 w-3.5 shrink-0" aria-hidden="true"></i>{{ $message }}</p>@enderror
                                </div>
                            </div>

                            <div class="mt-5 flex flex-col gap-2 border-t border-ink-200/70 pt-4">
                                <button type="submit" class="btn btn-primary w-full justify-center">
                                    <i data-lucide="save" class="h-4 w-4" aria-hidden="true"></i>
                                    {{ $editing ? 'Simpan Perubahan' : 'Simpan Produk' }}
                                </button>
                                <a href="{{ $editing ? route('products.show', $product->id) : route('products.index') }}" class="btn btn-secondary w-full justify-center">
                                    Batal
                                </a>
                            </div>
                        </section>
                    </div>
                </div>
            </form>
        @endif
    </div>
@endsection
