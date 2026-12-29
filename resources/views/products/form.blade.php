@extends('layouts.app')

@section('title', $product ? 'Edit Produk' : 'Tambah Produk')
@section('subtitle', $product ? 'Perbarui informasi produk dan stok' : 'Tambahkan produk baru ke katalog toko Shopee Anda')

@php
    $editing = $product !== null;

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
                            <h2 class="section-title">Informasi Produk</h2>
                            <p class="section-subtitle">Nama dan deskripsi yang akan tampil di katalog.</p>

                            <div class="mt-5 space-y-4">
                                <div>
                                    <label for="product-name" class="label">Nama produk <span class="text-red-500">*</span></label>
                                    <input id="product-name" name="name" type="text" value="{{ old('name', $product?->name) }}" required maxlength="255" placeholder="mis. Kaos Polos Premium" class="input @error('name') input-error @enderror">
                                    @error('name')<p class="form-error"><i data-lucide="circle-alert" class="mt-px h-3.5 w-3.5 shrink-0" aria-hidden="true"></i>{{ $message }}</p>@enderror
                                </div>

                                <div class="grid gap-4 sm:grid-cols-2">
                                    <div>
                                        <label for="product-category" class="label">Kategori <span class="font-normal text-ink-400">(opsional)</span></label>
                                        <input id="product-category" name="category_id" type="text" value="{{ old('category_id', $product?->category_id) }}" maxlength="64" placeholder="mis. Fashion Pria" class="input @error('category_id') input-error @enderror">
                                        @error('category_id')<p class="form-error"><i data-lucide="circle-alert" class="mt-px h-3.5 w-3.5 shrink-0" aria-hidden="true"></i>{{ $message }}</p>@enderror
                                    </div>
                                    <div>
                                        <label for="product-status" class="label">Status produk <span class="text-red-500">*</span></label>
                                        <select id="product-status" name="status" class="input @error('status') input-error @enderror" required>
                                            <option value="active" @selected(old('status', $product?->status ?? 'active') === 'active')>Aktif (tampil di katalog)</option>
                                            <option value="inactive" @selected(old('status', $product?->status ?? 'active') === 'inactive')>Nonaktif</option>
                                        </select>
                                        @error('status')<p class="form-error"><i data-lucide="circle-alert" class="mt-px h-3.5 w-3.5 shrink-0" aria-hidden="true"></i>{{ $message }}</p>@enderror
                                    </div>
                                </div>

                                <div>
                                    <label for="product-description" class="label">Deskripsi <span class="font-normal text-ink-400">(opsional)</span></label>
                                    <textarea id="product-description" name="description" rows="5" maxlength="5000" placeholder="Jelaskan keunggulan, bahan, ukuran, atau cara perawatan produk." class="input @error('description') input-error @enderror">{{ old('description', $product?->description) }}</textarea>
                                    @error('description')<p class="form-error"><i data-lucide="circle-alert" class="mt-px h-3.5 w-3.5 shrink-0" aria-hidden="true"></i>{{ $message }}</p>@enderror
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
                                            </div>                                            <div class="lg:col-span-3">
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
                                            </div>                                            <div class="lg:col-span-6">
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
                    </div>

                    {{-- Sidebar --}}
                    <div class="space-y-5">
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
                            <h2 class="section-title">Gambar Produk</h2>
                            <p class="section-subtitle">Bisa unggah beberapa gambar sekaligus (maks. 9). JPG, PNG, atau WEBP, maksimal 2 MB per gambar.</p>

                            @if ($editing && $product->imageList() !== [])
                                <div class="mt-4 flex flex-wrap gap-3">
                                    @foreach ($product->imageList() as $index => $img)
                                        <div class="relative">
                                            <img src="{{ $img }}" alt="{{ $product->name }}" class="h-20 w-20 rounded-xl border border-ink-100 bg-ink-50 object-cover" referrerpolicy="no-referrer">
                                            @if ($index === 0)
                                                <span class="absolute left-1 top-1 rounded bg-ink-900/80 px-1.5 py-0.5 text-[9px] font-semibold text-white">Utama</span>
                                            @endif
                                        </div>
                                    @endforeach
                                </div>
                                <label class="mt-3 inline-flex cursor-pointer items-center gap-2 text-xs text-ink-600">
                                    <input type="checkbox" name="remove_image" value="1" class="checkbox" @checked(old('remove_image'))>
                                    Hapus gambar utama
                                </label>
                            @endif

                            <div class="mt-4">
                                <label for="product-images" class="label">{{ $editing ? 'Tambah gambar' : 'Pilih gambar' }}</label>
                                <input id="product-images" name="images[]" type="file" multiple accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" class="input @error('images') input-error @enderror">
                                @error('images')<p class="form-error"><i data-lucide="circle-alert" class="mt-px h-3.5 w-3.5 shrink-0" aria-hidden="true"></i>{{ $message }}</p>@enderror
                                @error('images.0')<p class="form-error"><i data-lucide="circle-alert" class="mt-px h-3.5 w-3.5 shrink-0" aria-hidden="true"></i>{{ $message }}</p>@enderror
                            </div>
                        </section>
                    </div>
                </div>

                <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                    <a href="{{ $editing ? route('products.show', $product->id) : route('products.index') }}" class="btn btn-secondary">Batal</a>
                    <button type="submit" class="btn btn-primary">
                        <i data-lucide="save" class="h-4 w-4" aria-hidden="true"></i>
                        <span class="btn-label">{{ $editing ? 'Simpan Perubahan' : 'Simpan Produk' }}</span>
                    </button>
                </div>
            </form>
        @endif
    </div>
@endsection
