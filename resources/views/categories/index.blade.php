@extends('layouts.app')

@section('title', 'Kategori Barang')
@section('subtitle', 'Master data kategori barang untuk produk')

@section('content')
    <div
        class="space-y-5"
        x-data="{
            modalOpen: {{ $errors->any() ? 'true' : 'false' }},
            editing: @js(old('edit_id') ? ['id' => (int) old('edit_id')] : null),
            form: {
                name: @js(old('name', '')),
                description: @js(old('description', '')),
                is_active: @js((bool) old('is_active', true)),
            },
            openCreate() {
                this.editing = null;
                this.form = { name: '', description: '', is_active: true };
                this.modalOpen = true;
            },
            openEdit(category) {
                this.editing = { id: category.id };
                this.form = {
                    name: category.name ?? '',
                    description: category.description ?? '',
                    is_active: !!category.is_active,
                };
                this.modalOpen = true;
            },
            formAction() {
                return this.editing ? '{{ url('categories') }}/' + this.editing.id : '{{ route('categories.store') }}';
            },
        }"
    >
        <section class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3" aria-label="Ringkasan kategori barang">
            <div class="card flex items-center gap-4 p-4 sm:p-5">
                <span class="icon-tile bg-forest-50 text-forest-700 ring-1 ring-inset ring-forest-600/10">
                    <i data-lucide="tags" class="h-5 w-5" aria-hidden="true"></i>
                </span>
                <div>
                    <p class="eyebrow">Total Kategori</p>
                    <p class="mt-0.5 text-2xl font-extrabold tracking-tight text-ink-900">{{ $totalCount }}</p>
                </div>
            </div>
            <div class="card flex items-center gap-4 p-4 sm:p-5">
                <span class="icon-tile bg-emerald-50 text-emerald-700 ring-1 ring-inset ring-emerald-600/10">
                    <i data-lucide="circle-check" class="h-5 w-5" aria-hidden="true"></i>
                </span>
                <div>
                    <p class="eyebrow">Kategori Aktif</p>
                    <p class="mt-0.5 text-2xl font-extrabold tracking-tight text-ink-900">{{ $activeCount }}</p>
                </div>
            </div>
            <div class="card flex items-center gap-4 p-4 sm:p-5">
                <span class="icon-tile bg-ink-100 text-ink-600 ring-1 ring-inset ring-ink-200">
                    <i data-lucide="circle-slash" class="h-5 w-5" aria-hidden="true"></i>
                </span>
                <div>
                    <p class="eyebrow">Kategori Nonaktif</p>
                    <p class="mt-0.5 text-2xl font-extrabold tracking-tight text-ink-900">{{ $totalCount - $activeCount }}</p>
                </div>
            </div>
        </section>

        <section class="card overflow-hidden">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-ink-200/70 px-5 py-4 sm:px-6">
                <div>
                    <h2 class="section-title">Daftar Kategori Barang</h2>
                    <p class="section-subtitle">
                        @if ($categories->total() > 0)
                            Menampilkan {{ $categories->firstItem() }}&ndash;{{ $categories->lastItem() }} dari {{ $categories->total() }} kategori
                        @else
                            Tidak ada kategori untuk ditampilkan
                        @endif
                    </p>
                </div>
                <button type="button" class="btn btn-primary btn-sm" @click="openCreate()">
                    <i data-lucide="plus" class="h-4 w-4" aria-hidden="true"></i>
                    Tambah Kategori
                </button>
            </div>

            <form method="GET" action="{{ route('categories.index') }}" class="grid gap-3 border-b border-ink-100 px-5 py-4 sm:grid-cols-12 sm:items-end sm:px-6">
                <div class="sm:col-span-6">
                    <label for="filter-q" class="label">Cari kategori</label>
                    <div class="relative">
                        <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5 text-ink-400">
                            <i data-lucide="search" class="h-[18px] w-[18px]" aria-hidden="true"></i>
                        </span>
                        <input id="filter-q" type="search" name="q" value="{{ $filters['q'] }}" placeholder="Nama atau deskripsi kategori" class="input pl-10">
                    </div>
                </div>
                <div class="sm:col-span-3">
                    <label for="filter-status" class="label">Status</label>
                    <select id="filter-status" name="status" class="input">
                        <option value="" @selected($filters['status'] === '')>Semua status</option>
                        <option value="active" @selected($filters['status'] === 'active')>Aktif</option>
                        <option value="inactive" @selected($filters['status'] === 'inactive')>Nonaktif</option>
                    </select>
                </div>
                <div class="flex items-center gap-2 sm:col-span-3 sm:justify-end">
                    <button type="submit" class="btn btn-primary flex-1 sm:flex-none">
                        <i data-lucide="filter" class="h-4 w-4" aria-hidden="true"></i>
                        <span class="btn-label">Terapkan</span>
                    </button>
                    @if ($filters['q'] !== '' || $filters['status'] !== '')
                        <a href="{{ route('categories.index') }}" class="btn btn-ghost btn-icon" title="Atur ulang filter" aria-label="Atur ulang filter">
                            <i data-lucide="x" class="h-[18px] w-[18px]" aria-hidden="true"></i>
                        </a>
                    @endif
                </div>
            </form>

            @if ($categories->isEmpty())
                <x-ui.empty icon="tags" title="Belum ada kategori barang" description="Tambahkan kategori barang untuk mengelompokkan produk Anda.">
                    <x-slot:action>
                        <button type="button" class="btn btn-primary btn-sm" @click="openCreate()">
                            <i data-lucide="plus" class="h-4 w-4" aria-hidden="true"></i>
                            Tambah Kategori
                        </button>
                    </x-slot:action>
                </x-ui.empty>
            @else
                <div class="overflow-x-auto">
                    <table class="table min-w-[760px]">
                        <thead>
                            <tr>
                                <th scope="col">Nama</th>
                                <th scope="col">Slug</th>
                                <th scope="col">Digunakan</th>
                                <th scope="col">Status</th>
                                <th scope="col" class="text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-ink-100 bg-white">
                            @foreach ($categories as $category)
                                <tr>
                                    <td>
                                        <p class="font-semibold text-ink-900">{{ $category->name }}</p>
                                        @if ($category->description)
                                            <p class="mt-0.5 max-w-[360px] truncate text-[11px] text-ink-500" title="{{ $category->description }}">{{ $category->description }}</p>
                                        @endif
                                    </td>
                                    <td>
                                        <code class="rounded bg-ink-100 px-1.5 py-0.5 font-mono text-[11px] text-ink-700">{{ $category->slug }}</code>
                                    </td>
                                    <td>
                                        <p class="text-xs font-medium text-ink-800">{{ number_format((int) $category->products_count, 0, ',', '.') }} produk</p>
                                        <p class="mt-0.5 text-[11px] text-ink-500">{{ number_format((int) $category->master_products_count, 0, ',', '.') }} master produk</p>
                                    </td>
                                    <td>
                                        <x-ui.badge :tone="$category->is_active ? 'success' : 'neutral'" dot>{{ $category->is_active ? 'Aktif' : 'Nonaktif' }}</x-ui.badge>
                                    </td>
                                    <td>
                                        <div class="flex items-center justify-end gap-1">
                                            <button type="button" class="btn btn-secondary btn-sm" @click="openEdit(@js($category))">
                                                <i data-lucide="pencil" class="h-3.5 w-3.5" aria-hidden="true"></i>
                                                Ubah
                                            </button>
                                            <form
                                                method="POST"
                                                action="{{ route('categories.destroy', $category->id) }}"
                                                data-confirm="Kategori &quot;{{ $category->name }}&quot; akan dihapus permanen. Lanjutkan?"
                                                data-confirm-title="Hapus kategori?"
                                                data-confirm-button="Ya, hapus"
                                                data-confirm-tone="danger"
                                            >
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="btn btn-ghost btn-icon text-red-600 hover:bg-red-50 hover:text-red-700" title="Hapus kategori" aria-label="Hapus {{ $category->name }}">
                                                    <i data-lucide="trash-2" class="h-4 w-4" aria-hidden="true"></i>
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @if ($categories->hasPages())
                    <div class="border-t border-ink-200/70 px-5 py-4 sm:px-6">
                        {{ $categories->links() }}
                    </div>
                @endif
            @endif
        </section>

        <div x-show="modalOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4" role="dialog" aria-modal="true" aria-label="Form kategori barang">
            <div class="absolute inset-0 bg-ink-900/40 backdrop-blur-sm" @click="modalOpen = false"></div>
            <div class="relative w-full max-w-lg rounded-2xl border border-ink-200/70 bg-white p-5 shadow-pop">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <h2 class="text-sm font-bold text-ink-900" x-text="editing ? 'Ubah Kategori Barang' : 'Tambah Kategori Barang'"></h2>
                        <p class="mt-0.5 text-xs text-ink-500">Nama kategori harus unik dan slug dibuat otomatis.</p>
                    </div>
                    <button type="button" class="btn btn-ghost btn-icon" @click="modalOpen = false" aria-label="Tutup">
                        <i data-lucide="x" class="h-4 w-4" aria-hidden="true"></i>
                    </button>
                </div>

                <form method="POST" :action="formAction()" class="mt-4 space-y-4">
                    @csrf
                    <input type="hidden" name="_method" value="PUT" :disabled="!editing">
                    <input type="hidden" name="edit_id" :value="editing?.id ?? ''">

                    <div>
                        <label for="category-name" class="label">Nama kategori <span class="text-red-500">*</span></label>
                        <input id="category-name" name="name" type="text" x-model="form.name" required maxlength="100" placeholder="Contoh: Radiator Hose" class="input @error('name') input-error @enderror">
                        @error('name')<p class="form-error"><i data-lucide="circle-alert" class="mt-px h-3.5 w-3.5 shrink-0" aria-hidden="true"></i>{{ $message }}</p>@enderror
                    </div>

                    <div>
                        <label for="category-description" class="label">Deskripsi</label>
                        <textarea id="category-description" name="description" rows="3" maxlength="1000" x-model="form.description" placeholder="Keterangan singkat kategori" class="input @error('description') input-error @enderror"></textarea>
                        @error('description')<p class="form-error"><i data-lucide="circle-alert" class="mt-px h-3.5 w-3.5 shrink-0" aria-hidden="true"></i>{{ $message }}</p>@enderror
                    </div>

                    <input type="hidden" name="is_active" value="0">
                    <label class="inline-flex items-center gap-2 text-xs font-semibold text-ink-700">
                        <input type="checkbox" name="is_active" value="1" x-model="form.is_active" class="checkbox">
                        Kategori aktif
                    </label>

                    <div class="flex items-center justify-end gap-2 border-t border-ink-100 pt-4">
                        <button type="button" class="btn btn-secondary" @click="modalOpen = false">Batal</button>
                        <button type="submit" class="btn btn-primary">
                            <i data-lucide="check" class="h-4 w-4" aria-hidden="true"></i>
                            <span class="btn-label" x-text="editing ? 'Simpan perubahan' : 'Simpan kategori'"></span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection
