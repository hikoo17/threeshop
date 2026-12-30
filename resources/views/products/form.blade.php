@extends('layouts.app')

@section('title', $product ? 'Edit Produk' : 'Tambah Produk')
@section('subtitle', $product ? 'Perbarui informasi produk dan stok' : 'Tambahkan produk baru ke katalog toko Shopee Anda')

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
@endphp

@section('content')
    <div class="space-y-5">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <a href="{{ $editing ? route('products.show', $product->id) : route('products.index') }}" class="btn btn-secondary btn-sm">
                <i data-lucide="arrow-left" class="h-4 w-4" aria-hidden="true"></i>
                Kembali
            </a>
        </div>

        @if (! $editing && $shops->isEmpty())
            <x-ui.alert tone="warning">
                Belum ada toko Shopee nyata yang terhubung. <a href="{{ route('connections.index') }}" class="font-semibold underline">Hubungkan akun Shopee</a> terlebih dahulu sebelum menambahkan produk.
            </x-ui.alert>
        @else
            <form
                method="POST"
                action="{{ $editing ? route('products.update', $product->id) : route('products.store') }}"
                enctype="multipart/form-data"
                class="space-y-5"
                x-data="{
                    variants: {!! \Illuminate\Support\Js::from($initialVariants) !!}.map((variant, index) => ({ ...variant, key: 'v' + index })),
                    coverPreview: '',
                    galleryPreviews: [],
                    videoPreview: '',
                    addVariant() {
                        this.variants.push({
                            key: 'v' + Date.now() + Math.random().toString(16).slice(2),
                            id: '', name: '', sku: '', price: '', stock_available: '0', stock_po: '0', is_po: false, po_days: '7', po_note: '', image_url: '',
                        });
                    },
                    removeVariant(index) {
                        if (this.variants.length > 1) {
                            this.variants.splice(index, 1);
                        }
                    },
                    pickCover(event) {
                        const file = event.target.files[0];
                        this.coverPreview = file ? URL.createObjectURL(file) : '';
                    },
                    pickGallery(event) {
                        this.galleryPreviews = Array.from(event.target.files).map(file => URL.createObjectURL(file));
                    },
                    pickVideo(event) {
                        const file = event.target.files[0];
                        this.videoPreview = file ? URL.createObjectURL(file) : '';
                    },
                }"
            >
                @csrf
                @if ($editing)
                    @method('PUT')
                @endif

                <div class="grid gap-5 lg:grid-cols-3">
                    {{-- Kolom utama --}}
                    <div class="space-y-5 lg:col-span-2">
                        <section class="card card-pad">
                            <div class="flex items-start justify-between gap-3">
                                <div>
                                    <h2 class="section-title">Informasi Produk</h2>
                                    <p class="section-subtitle">Lengkapi informasi dasar produk seperti di Shopee.</p>
                                </div>
                                <span class="badge badge-success shrink-0">Wajib diisi</span>
                            </div>

                            <div class="mt-5 space-y-4">
                                <div>
                                    <label for="product-name" class="label">Nama produk <span class="text-red-500">*</span></label>
                                    <input id="product-name" name="name" type="text" value="{{ old('name', $product?->name) }}" required maxlength="255" placeholder="mis. Kaos Polos Premium Cotton Combed 30s" class="input @error('name') input-error @enderror">
                                    <p class="mt-1 text-[11px] text-ink-500">Maksimal 255 karakter. Gunakan nama yang jelas dan spesifik agar mudah ditemukan pembeli.</p>
                                    @error('name')<p class="form-error"><i data-lucide="circle-alert" class="mt-px h-3.5 w-3.5 shrink-0" aria-hidden="true"></i>{{ $message }}</p>@enderror
                                </div>

                                <div class="grid gap-4 sm:grid-cols-2">
                                    <div>
                                        <label for="product-category" class="label">Kategori Shopee <span class="font-normal text-ink-400">(opsional)</span></label>
                                        <input id="product-category" name="category_id" type="text" value="{{ old('category_id', $product?->category_id) }}" maxlength="64" placeholder="ID kategori, mis. 300332" class="input @error('category_id') input-error @enderror">
                                        <p class="mt-1 text-[11px] text-ink-500">Isi ID kategori Shopee. Jika kosong, sistem memakai kategori default.</p>
                                        @error('category_id')<p class="form-error"><i data-lucide="circle-alert" class="mt-px h-3.5 w-3.5 shrink-0" aria-hidden="true"></i>{{ $message }}</p>@enderror
                                    </div>
                                    <div>
                                        <label for="product-gtin" class="label">GTIN / Barcode <span class="font-normal text-ink-400">(opsional)</span></label>
                                        <input id="product-gtin" name="gtin_code" type="text" inputmode="numeric" value="{{ old('gtin_code', $product?->gtin_code) }}" maxlength="14" placeholder="8–14 digit angka" class="input @error('gtin_code') input-error @enderror">
                                        <p class="mt-1 text-[11px] text-ink-500">Nomor GTIN/ISBN/UPC produk jika tersedia.</p>
                                        @error('gtin_code')<p class="form-error"><i data-lucide="circle-alert" class="mt-px h-3.5 w-3.5 shrink-0" aria-hidden="true"></i>{{ $message }}</p>@enderror
                                    </div>
                                </div>

                                <div>
                                    <label for="product-description" class="label">Deskripsi produk <span class="text-red-500">*</span></label>
                                    <textarea id="product-description" name="description" rows="7" maxlength="5000" placeholder="Jelaskan keunggulan, bahan, ukuran, cara pakai, dan cara perawatan produk." class="input @error('description') input-error @enderror">{{ old('description', $product?->description) }}</textarea>
                                    <p class="mt-1 text-[11px] text-ink-500">Maksimal 5.000 karakter. Deskripsi yang lengkap membantu pembeli memahami produk.</p>
                                    @error('description')<p class="form-error"><i data-lucide="circle-alert" class="mt-px h-3.5 w-3.5 shrink-0" aria-hidden="true"></i>{{ $message }}</p>@enderror
                                </div>
                            </div>
                        </section>

                        <section class="card card-pad">
                            <div class="flex items-start justify-between gap-3">
                                <div>
                                    <h2 class="section-title">Media Produk</h2>
                                    <p class="section-subtitle">Foto cover, galeri produk, dan video produk seperti di Shopee.</p>
                                </div>
                                <span class="badge badge-info shrink-0">1:1 / 3:4</span>
                            </div>

                            <div class="mt-5 space-y-5">
                                {{-- Cover --}}
                                <div>
                                    <label for="product-cover" class="label">Foto cover <span class="font-normal text-ink-400">(1 foto)</span></label>
                                    <p class="mb-2 text-[11px] text-ink-500">Foto utama yang tampil pertama di katalog Shopee. Gunakan rasio 1:1 atau 3:4, JPG/PNG/WEBP maks. 2 MB.</p>

                                    @if ($editing && isset($existingImages[0]))
                                        <div class="mb-3 flex flex-wrap items-center gap-3">
                                            <div class="relative">
                                                <img src="{{ $existingImages[0] }}" alt="Cover {{ $product->name }}" class="h-24 w-24 rounded-xl border border-ink-100 bg-ink-50 object-cover" referrerpolicy="no-referrer">
                                                <span class="absolute left-1 top-1 rounded bg-ink-900/80 px-1.5 py-0.5 text-[9px] font-semibold text-white">Cover</span>
                                            </div>
                                            <label class="inline-flex cursor-pointer items-center gap-2 text-xs text-ink-600">
                                                <input type="checkbox" name="remove_image" value="1" class="checkbox" @checked(old('remove_image'))>
                                                Hapus foto cover saat ini
                                            </label>
                                        </div>
                                    @endif

                                    <div class="flex items-center gap-3">
                                        <template x-if="coverPreview">
                                            <img :src="coverPreview" alt="Preview cover" class="h-24 w-24 shrink-0 rounded-xl border border-ink-100 bg-ink-50 object-cover">
                                        </template>
                                        <input id="product-cover" name="cover_image" type="file" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" @change="pickCover($event)" class="input @error('cover_image') input-error @enderror">
                                    </div>
                                    @error('cover_image')<p class="form-error"><i data-lucide="circle-alert" class="mt-px h-3.5 w-3.5 shrink-0" aria-hidden="true"></i>{{ $message }}</p>@enderror
                                </div>

                                {{-- Galeri --}}
                                <div class="border-t border-ink-200/70 pt-4">
                                    <label for="product-images" class="label">Foto produk lainnya <span class="font-normal text-ink-400">(maks. 9 foto total termasuk cover)</span></label>
                                    <p class="mb-2 text-[11px] text-ink-500">Tambahkan foto dari berbagai sudut. Total maksimal 9 foto.</p>

                                    @if ($editing && count($existingImages) > 1)
                                        <div class="mb-3 flex flex-wrap gap-3">
                                            @foreach (array_slice($existingImages, 1) as $img)
                                                <img src="{{ $img }}" alt="{{ $product->name }}" class="h-20 w-20 rounded-xl border border-ink-100 bg-ink-50 object-cover" referrerpolicy="no-referrer">
                                            @endforeach
                                        </div>
                                    @endif

                                    <template x-if="galleryPreviews.length > 0">
                                        <div class="mb-3 flex flex-wrap gap-3">
                                            <template x-for="(preview, index) in galleryPreviews" :key="index">
                                                <div class="relative">
                                                    <img :src="preview" alt="Preview foto" class="h-20 w-20 rounded-xl border border-ink-100 bg-ink-50 object-cover">
                                                    <span class="absolute left-1 top-1 rounded bg-ink-900/80 px-1.5 py-0.5 text-[9px] font-semibold text-white" x-text="'Foto ' + (index + 2)"></span>
                                                </div>
                                            </template>
                                        </div>
                                    </template>

                                    <input id="product-images" name="images[]" type="file" multiple accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" @change="pickGallery($event)" class="input @error('images') input-error @enderror">
                                    @error('images')<p class="form-error"><i data-lucide="circle-alert" class="mt-px h-3.5 w-3.5 shrink-0" aria-hidden="true"></i>{{ $message }}</p>@enderror
                                    @error('images.0')<p class="form-error"><i data-lucide="circle-alert" class="mt-px h-3.5 w-3.5 shrink-0" aria-hidden="true"></i>{{ $message }}</p>@enderror
                                </div>

                                {{-- Video --}}
                                <div class="border-t border-ink-200/70 pt-4">
                                    <label for="product-video" class="label">Video produk <span class="font-normal text-ink-400">(opsional)</span></label>
                                    <p class="mb-2 text-[11px] text-ink-500">MP4, MOV, atau WEBM. Maksimal 30 MB.</p>

                                    @if ($editing && $product?->video_url)
                                        <div class="mb-3 overflow-hidden rounded-xl border border-ink-100 bg-ink-50">
                                            <video src="{{ $product->video_url }}" controls class="max-h-48 w-full object-contain"></video>
                                        </div>
                                        <label class="mb-3 inline-flex cursor-pointer items-center gap-2 text-xs text-ink-600">
                                            <input type="checkbox" name="remove_video" value="1" class="checkbox" @checked(old('remove_video'))>
                                            Hapus video produk saat ini
                                        </label>
                                    @endif

                                    <template x-if="videoPreview">
                                        <video :src="videoPreview" controls class="mb-3 max-h-48 w-full rounded-xl border border-ink-100 bg-ink-50 object-contain"></video>
                                    </template>
                                    <input id="product-video" name="video" type="file" accept=".mp4,.mov,.webm,video/mp4,video/quicktime,video/webm" @change="pickVideo($event)" class="input @error('video') input-error @enderror">
                                    @error('video')<p class="form-error"><i data-lucide="circle-alert" class="mt-px h-3.5 w-3.5 shrink-0" aria-hidden="true"></i>{{ $message }}</p>@enderror
                                </div>
                            </div>
                        </section>

                        <section class="card card-pad">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div>
                                    <h2 class="section-title">Harga &amp; Stok</h2>
                                    <p class="section-subtitle">Isi satu baris untuk produk tanpa variasi, atau tambah variasi bila produk memiliki pilihan (mis. warna/ukuran).</p>
                                </div>
                                <button type="button" class="btn btn-secondary btn-sm" @click="addVariant()">
                                    <i data-lucide="plus" class="h-3.5 w-3.5" aria-hidden="true"></i>
                                    Tambah variasi
                                </button>
                            </div>

                            <div class="mt-4">
                                <label for="product-original-price" class="label">Harga coret <span class="font-normal text-ink-400">(opsional)</span></label>
                                <div class="relative max-w-xs">
                                    <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5 text-sm font-semibold text-ink-400">Rp</span>
                                    <input id="product-original-price" name="original_price" type="number" min="0" step="0.01" value="{{ old('original_price', $product?->original_price && (float) $product->original_price > (float) $product->price ? $product->original_price : '') }}" placeholder="0" class="input pl-10 @error('original_price') input-error @enderror">
                                </div>
                                <p class="mt-1 text-[11px] text-ink-500">Kosongkan bila tidak ada harga coret. Harga jual diambil dari harga tiap variasi di bawah.</p>
                                @error('original_price')<p class="form-error"><i data-lucide="circle-alert" class="mt-px h-3.5 w-3.5 shrink-0" aria-hidden="true"></i>{{ $message }}</p>@enderror
                            </div>

                            <div class="mt-4 space-y-3">
                                <template x-for="(variant, index) in variants" :key="variant.key">
                                    <div class="rounded-2xl border border-ink-200/80 bg-ink-50/60 p-4">
                                        <div class="mb-3 flex items-center justify-between gap-2">
                                            <p class="text-xs font-semibold text-ink-700" x-text="variants.length > 1 ? 'Variasi ' + (index + 1) : 'Harga & Stok Produk'"></p>
                                            <button type="button" class="btn btn-ghost btn-sm text-red-600 hover:bg-red-50" x-show="variants.length > 1" @click="removeVariant(index)">
                                                <i data-lucide="trash-2" class="h-3.5 w-3.5" aria-hidden="true"></i>
                                                Hapus
                                            </button>
                                        </div>

                                        <input type="hidden" :name="`variants[${index}][id]`" x-model="variant.id">

                                        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-12">
                                            <div class="lg:col-span-4">
                                                <label :for="`variant-name-${index}`" class="label">
                                                    Nama variasi
                                                    <span class="font-normal text-ink-400" x-text="variants.length > 1 ? '(wajib)' : '(opsional)'"></span>
                                                </label>
                                                <input :id="`variant-name-${index}`" :name="`variants[${index}][name]`" x-model="variant.name" type="text" maxlength="255" :required="variants.length > 1" placeholder="mis. Merah / Ukuran L" class="input">
                                            </div>
                                            <div class="lg:col-span-2">
                                                <label :for="`variant-sku-${index}`" class="label">SKU</label>
                                                <input :id="`variant-sku-${index}`" :name="`variants[${index}][sku]`" x-model="variant.sku" type="text" maxlength="191" placeholder="mis. KAOS-MERAH-L" class="input">
                                            </div>
                                            <div class="lg:col-span-2">
                                                <label :for="`variant-price-${index}`" class="label">Harga <span class="text-red-500">*</span></label>
                                                <input :id="`variant-price-${index}`" :name="`variants[${index}][price]`" x-model="variant.price" type="number" min="0" step="0.01" required placeholder="0" class="input">
                                            </div>
                                            <div class="lg:col-span-2">
                                                <label :for="`variant-stock-${index}`" class="label">Stok Asli <span class="text-red-500">*</span></label>
                                                <input :id="`variant-stock-${index}`" :name="`variants[${index}][stock_available]`" x-model.number="variant.stock_available" type="number" min="0" step="1" required class="input">
                                            </div>
                                            <div class="lg:col-span-2">
                                                <label :for="`variant-po-${index}`" class="label">Stok PO <span class="font-normal text-ink-400">(opsional)</span></label>
                                                <input :id="`variant-po-${index}`" :name="`variants[${index}][stock_po]`" x-model.number="variant.stock_po" type="number" min="0" step="1" placeholder="0" class="input">
                                            </div>
                                            <div class="lg:col-span-3">
                                                <label class="label">Pre-Order</label>
                                                <label class="inline-flex h-[42px] items-center gap-2 text-xs font-semibold text-ink-800">
                                                    <input type="checkbox" :name="`variants[${index}][is_po]`" value="1" x-model="variant.is_po" class="h-4 w-4 rounded border-ink-300 text-forest-600 focus:ring-forest-500">
                                                    Aktifkan P.O. varian ini
                                                </label>
                                            </div>
                                            <div class="lg:col-span-3">
                                                <label :for="`variant-po-days-${index}`" class="label">Estimasi P.O. (hari)</label>
                                                <input :id="`variant-po-days-${index}`" :name="`variants[${index}][po_days]`" x-model="variant.po_days" type="number" min="1" max="30" placeholder="7" :disabled="!variant.is_po" class="input disabled:cursor-not-allowed disabled:bg-ink-100 disabled:text-ink-400">
                                            </div>
                                            <div class="lg:col-span-6">
                                                <label :for="`variant-po-note-${index}`" class="label">Catatan P.O. <span class="font-normal text-ink-400">(opsional)</span></label>
                                                <input :id="`variant-po-note-${index}`" :name="`variants[${index}][po_note]`" x-model="variant.po_note" type="text" maxlength="255" placeholder="mis. estimasi produksi 7 hari kerja" :disabled="!variant.is_po" class="input disabled:cursor-not-allowed disabled:bg-ink-100 disabled:text-ink-400">
                                            </div>
                                            <div class="lg:col-span-6">
                                                <label :for="`variant-image-${index}`" class="label">Gambar varian <span class="font-normal text-ink-400">(opsional)</span></label>
                                                <div class="flex items-center gap-2">
                                                    <template x-if="variant.image_url">
                                                        <img :src="variant.image_url" alt="" class="h-10 w-10 shrink-0 rounded-lg border border-ink-100 object-cover">
                                                    </template>
                                                    <input :id="`variant-image-${index}`" :name="`variants[${index}][image]`" type="file" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" class="input">
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </template>
                            </div>

                            <div class="mt-4 rounded-xl bg-sky-50 px-4 py-3 text-xs leading-relaxed text-sky-900 ring-1 ring-inset ring-sky-600/15">
                                <span class="font-semibold">Stok Asli</span> adalah barang yang siap dikirim. <span class="font-semibold">Stok PO</span> adalah stok pre-order dan boleh diisi berapa pun. Stok PO tidak wajib diisi. P.O. diatur per varian: centang "Aktifkan P.O." pada varian yang dijual pre-order, lalu isi estimasi harinya. Status P.O. per varian ini dikirim ke Shopee.
                            </div>
                        </section>

                        <section class="card card-pad">
                            <h2 class="section-title">Berat &amp; Dimensi Paket</h2>
                            <p class="section-subtitle">Informasi pengiriman yang dipakai Shopee untuk menghitung ongkos kirim.</p>

                            <div class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                                <div>
                                    <label for="product-weight" class="label">Berat <span class="font-normal text-ink-400">(kg)</span></label>
                                    <input id="product-weight" name="weight" type="number" min="0.01" step="0.01" value="{{ old('weight', $product?->weight) }}" placeholder="0.3" class="input @error('weight') input-error @enderror">
                                    @error('weight')<p class="form-error"><i data-lucide="circle-alert" class="mt-px h-3.5 w-3.5 shrink-0" aria-hidden="true"></i>{{ $message }}</p>@enderror
                                </div>
                                <div>
                                    <label for="product-length" class="label">Panjang <span class="font-normal text-ink-400">(cm)</span></label>
                                    <input id="product-length" name="package_length" type="number" min="1" step="1" value="{{ old('package_length', $product?->package_length) }}" placeholder="10" class="input @error('package_length') input-error @enderror">
                                    @error('package_length')<p class="form-error"><i data-lucide="circle-alert" class="mt-px h-3.5 w-3.5 shrink-0" aria-hidden="true"></i>{{ $message }}</p>@enderror
                                </div>
                                <div>
                                    <label for="product-width" class="label">Lebar <span class="font-normal text-ink-400">(cm)</span></label>
                                    <input id="product-width" name="package_width" type="number" min="1" step="1" value="{{ old('package_width', $product?->package_width) }}" placeholder="10" class="input @error('package_width') input-error @enderror">
                                    @error('package_width')<p class="form-error"><i data-lucide="circle-alert" class="mt-px h-3.5 w-3.5 shrink-0" aria-hidden="true"></i>{{ $message }}</p>@enderror
                                </div>
                                <div>
                                    <label for="product-height" class="label">Tinggi <span class="font-normal text-ink-400">(cm)</span></label>
                                    <input id="product-height" name="package_height" type="number" min="1" step="1" value="{{ old('package_height', $product?->package_height) }}" placeholder="10" class="input @error('package_height') input-error @enderror">
                                    @error('package_height')<p class="form-error"><i data-lucide="circle-alert" class="mt-px h-3.5 w-3.5 shrink-0" aria-hidden="true"></i>{{ $message }}</p>@enderror
                                </div>
                            </div>
                        </section>
                    </div>

                    {{-- Sidebar --}}
                    <div class="space-y-5">
                        <section class="card card-pad">
                            <h2 class="section-title">Status Produk</h2>
                            <div class="mt-4">
                                <label for="product-status" class="label">Status <span class="text-red-500">*</span></label>
                                <select id="product-status" name="status" class="input @error('status') input-error @enderror" required>
                                    <option value="active" @selected(old('status', $product?->status ?? 'active') === 'active')>Aktif (tampil di katalog)</option>
                                    <option value="inactive" @selected(old('status', $product?->status ?? 'active') === 'inactive')>Nonaktif</option>
                                </select>
                                @error('status')<p class="form-error"><i data-lucide="circle-alert" class="mt-px h-3.5 w-3.5 shrink-0" aria-hidden="true"></i>{{ $message }}</p>@enderror
                            </div>
                        </section>

                        <section class="card card-pad">
                            <h2 class="section-title">Toko</h2>
                            @if ($editing)
                                <p class="section-subtitle">Produk ini terdaftar di toko berikut. Toko tidak dapat diubah saat edit.</p>
                                <div class="mt-4 flex items-center gap-3 rounded-xl border border-ink-200/80 bg-ink-50/60 px-3.5 py-3">
                                    <span class="icon-tile bg-white text-forest-700 ring-1 ring-inset ring-forest-600/10"><i data-lucide="store" class="h-4 w-4" aria-hidden="true"></i></span>
                                    <div class="min-w-0">
                                        <p class="truncate text-sm font-semibold text-ink-900">{{ $product->shop?->name ?? 'Toko' }}</p>
                                        <p class="text-[11px] text-ink-500">{{ $product->shop?->marketplace?->name ?? 'Shopee' }}</p>
                                    </div>
                                </div>
                                @if ($product->isLocal())
                                    <p class="mt-2 text-[11px] text-ink-500">Produk ini ditambahkan manual dari web.</p>
                                @else
                                    <p class="mt-2 text-[11px] text-ink-500">Produk ini berasal dari sinkronisasi Shopee. Perubahan disimpan di aplikasi; sinkronisasi berikutnya dapat memperbarui data dari Shopee.</p>
                                @endif
                            @else
                                <p class="section-subtitle">Pilih toko Shopee tempat produk ini dicatat.</p>
                                <div class="mt-4">
                                    <label for="product-shop" class="label">Toko Shopee <span class="text-red-500">*</span></label>
                                    <select id="product-shop" name="shop_id" required class="input @error('shop_id') input-error @enderror">
                                        @foreach ($shops as $shop)
                                            <option value="{{ $shop->id }}" @selected((int) old('shop_id', $defaultShopId) === $shop->id)>{{ $shop->name }}</option>
                                        @endforeach
                                    </select>
                                    @error('shop_id')<p class="form-error"><i data-lucide="circle-alert" class="mt-px h-3.5 w-3.5 shrink-0" aria-hidden="true"></i>{{ $message }}</p>@enderror
                                </div>
                            @endif
                        </section>

                        <section class="card card-pad">
                            <h2 class="section-title">Tips Produk Shopee</h2>
                            <ul class="mt-3 space-y-2 text-xs leading-relaxed text-ink-500">
                                <li class="flex gap-2"><i data-lucide="check" class="mt-0.5 h-3.5 w-3.5 shrink-0 text-forest-600" aria-hidden="true"></i>Gunakan foto cover dengan rasio 1:1 atau 3:4.</li>
                                <li class="flex gap-2"><i data-lucide="check" class="mt-0.5 h-3.5 w-3.5 shrink-0 text-forest-600" aria-hidden="true"></i>Total foto maksimal 9, termasuk foto cover.</li>
                                <li class="flex gap-2"><i data-lucide="check" class="mt-0.5 h-3.5 w-3.5 shrink-0 text-forest-600" aria-hidden="true"></i>Tulis nama dan deskripsi yang jelas agar mudah ditemukan.</li>
                                <li class="flex gap-2"><i data-lucide="check" class="mt-0.5 h-3.5 w-3.5 shrink-0 text-forest-600" aria-hidden="true"></i>Isi berat serta dimensi paket agar ongkir akurat.</li>
                            </ul>
                        </section>
                    </div>
                </div>

                <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                    <a href="{{ $editing ? route('products.show', $product->id) : route('products.index') }}" class="btn btn-secondary">Batal</a>
                    <button type="submit" class="btn btn-primary">
                        <i data-lucide="save" class="h-4 w-4" aria-hidden="true"></i>
                        <span class="btn-label">{{ $editing ? 'Simpan Perubahan' : 'Simpan &amp; Kirim ke Shopee' }}</span>
                    </button>
                </div>
            </form>
        @endif
    </div>
@endsection
