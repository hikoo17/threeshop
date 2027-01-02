@extends('layouts.app')

@section('title', 'Satuan Barang')
@section('subtitle', 'Master data satuan barang untuk produk')

@section('content')
    <div
        class="space-y-5"
        x-data="{
            modalOpen: {{ $errors->any() ? 'true' : 'false' }},
            editing: @js(old('edit_id') ? ['id' => (int) old('edit_id')] : null),
            form: {
                name: @js(old('name', '')),
                abbreviation: @js(old('abbreviation', '')),
                is_active: @js((bool) old('is_active', true)),
            },
            openCreate() {
                this.editing = null;
                this.form = { name: '', abbreviation: '', is_active: true };
                this.modalOpen = true;
            },
            openEdit(unit) {
                this.editing = { id: unit.id };
                this.form = {
                    name: unit.name ?? '',
                    abbreviation: unit.abbreviation ?? '',
                    is_active: !!unit.is_active,
                };
                this.modalOpen = true;
            },
            formAction() {
                return this.editing ? '{{ url('units') }}/' + this.editing.id : '{{ route('units.store') }}';
            },
        }"
    >
        <section class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3" aria-label="Ringkasan satuan barang">
            <div class="card flex items-center gap-4 p-4 sm:p-5">
                <span class="icon-tile bg-forest-50 text-forest-700 ring-1 ring-inset ring-forest-600/10">
                    <i data-lucide="ruler" class="h-5 w-5" aria-hidden="true"></i>
                </span>
                <div>
                    <p class="eyebrow">Total Satuan</p>
                    <p class="mt-0.5 text-2xl font-extrabold tracking-tight text-ink-900">{{ $totalCount }}</p>
                </div>
            </div>
            <div class="card flex items-center gap-4 p-4 sm:p-5">
                <span class="icon-tile bg-emerald-50 text-emerald-700 ring-1 ring-inset ring-emerald-600/10">
                    <i data-lucide="circle-check" class="h-5 w-5" aria-hidden="true"></i>
                </span>
                <div>
                    <p class="eyebrow">Satuan Aktif</p>
                    <p class="mt-0.5 text-2xl font-extrabold tracking-tight text-ink-900">{{ $activeCount }}</p>
                </div>
            </div>
            <div class="card flex items-center gap-4 p-4 sm:p-5">
                <span class="icon-tile bg-ink-100 text-ink-600 ring-1 ring-inset ring-ink-200">
                    <i data-lucide="circle-slash" class="h-5 w-5" aria-hidden="true"></i>
                </span>
                <div>
                    <p class="eyebrow">Satuan Nonaktif</p>
                    <p class="mt-0.5 text-2xl font-extrabold tracking-tight text-ink-900">{{ $totalCount - $activeCount }}</p>
                </div>
            </div>
        </section>

        <section class="card overflow-hidden">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-ink-200/70 px-5 py-4 sm:px-6">
                <div>
                    <h2 class="section-title">Daftar Satuan Barang</h2>
                    <p class="section-subtitle">
                        @if ($units->total() > 0)
                            Menampilkan {{ $units->firstItem() }}&ndash;{{ $units->lastItem() }} dari {{ $units->total() }} satuan
                        @else
                            Tidak ada satuan untuk ditampilkan
                        @endif
                    </p>
                </div>
                <button type="button" class="btn btn-primary btn-sm" @click="openCreate()">
                    <i data-lucide="plus" class="h-4 w-4" aria-hidden="true"></i>
                    Tambah Satuan
                </button>
            </div>

            <form method="GET" action="{{ route('units.index') }}" class="grid gap-3 border-b border-ink-100 px-5 py-4 sm:grid-cols-12 sm:items-end sm:px-6">
                <div class="sm:col-span-6">
                    <label for="filter-q" class="label">Cari satuan</label>
                    <div class="relative">
                        <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5 text-ink-400">
                            <i data-lucide="search" class="h-[18px] w-[18px]" aria-hidden="true"></i>
                        </span>
                        <input id="filter-q" type="search" name="q" value="{{ $filters['q'] }}" placeholder="Nama atau singkatan satuan" class="input pl-10">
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
                        <a href="{{ route('units.index') }}" class="btn btn-ghost btn-icon" title="Atur ulang filter" aria-label="Atur ulang filter">
                            <i data-lucide="x" class="h-[18px] w-[18px]" aria-hidden="true"></i>
                        </a>
                    @endif
                </div>
            </form>

            @if ($units->isEmpty())
                <x-ui.empty icon="ruler" title="Belum ada satuan barang" description="Tambahkan satuan barang untuk melengkapi data produk Anda.">
                    <x-slot:action>
                        <button type="button" class="btn btn-primary btn-sm" @click="openCreate()">
                            <i data-lucide="plus" class="h-4 w-4" aria-hidden="true"></i>
                            Tambah Satuan
                        </button>
                    </x-slot:action>
                </x-ui.empty>
            @else
                <div class="overflow-x-auto">
                    <table class="table min-w-[720px]">
                        <thead>
                            <tr>
                                <th scope="col">Nama</th>
                                <th scope="col">Singkatan</th>
                                <th scope="col">Digunakan</th>
                                <th scope="col">Status</th>
                                <th scope="col" class="text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-ink-100 bg-white">
                            @foreach ($units as $unit)
                                <tr>
                                    <td>
                                        <p class="font-semibold text-ink-900">{{ $unit->name }}</p>
                                    </td>
                                    <td>
                                        <code class="rounded bg-ink-100 px-1.5 py-0.5 font-mono text-[11px] text-ink-700">{{ $unit->abbreviation }}</code>
                                    </td>
                                    <td>
                                        <p class="text-xs font-medium text-ink-800">{{ number_format((int) $unit->products_count, 0, ',', '.') }} produk</p>
                                        <p class="mt-0.5 text-[11px] text-ink-500">{{ number_format((int) $unit->master_products_count, 0, ',', '.') }} master produk</p>
                                    </td>
                                    <td>
                                        <x-ui.badge :tone="$unit->is_active ? 'success' : 'neutral'" dot>{{ $unit->is_active ? 'Aktif' : 'Nonaktif' }}</x-ui.badge>
                                    </td>
                                    <td>
                                        <div class="flex items-center justify-end gap-1">
                                            <button type="button" class="btn btn-secondary btn-sm" @click="openEdit(@js($unit))">
                                                <i data-lucide="pencil" class="h-3.5 w-3.5" aria-hidden="true"></i>
                                                Ubah
                                            </button>
                                            <form
                                                method="POST"
                                                action="{{ route('units.destroy', $unit->id) }}"
                                                data-confirm="Satuan &quot;{{ $unit->name }}&quot; akan dihapus permanen. Lanjutkan?"
                                                data-confirm-title="Hapus satuan?"
                                                data-confirm-button="Ya, hapus"
                                                data-confirm-tone="danger"
                                            >
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="btn btn-ghost btn-icon text-red-600 hover:bg-red-50 hover:text-red-700" title="Hapus satuan" aria-label="Hapus {{ $unit->name }}">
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

                @if ($units->hasPages())
                    <div class="border-t border-ink-200/70 px-5 py-4 sm:px-6">
                        {{ $units->links() }}
                    </div>
                @endif
            @endif
        </section>

        <div x-show="modalOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4" role="dialog" aria-modal="true" aria-label="Form satuan barang">
            <div class="absolute inset-0 bg-ink-900/40 backdrop-blur-sm" @click="modalOpen = false"></div>
            <div class="relative w-full max-w-lg rounded-2xl border border-ink-200/70 bg-white p-5 shadow-pop">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <h2 class="text-sm font-bold text-ink-900" x-text="editing ? 'Ubah Satuan Barang' : 'Tambah Satuan Barang'"></h2>
                        <p class="mt-0.5 text-xs text-ink-500">Singkatan satuan harus unik.</p>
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
                        <label for="unit-name" class="label">Nama satuan <span class="text-red-500">*</span></label>
                        <input id="unit-name" name="name" type="text" x-model="form.name" required maxlength="50" placeholder="Contoh: Piece" class="input @error('name') input-error @enderror">
                        @error('name')<p class="form-error"><i data-lucide="circle-alert" class="mt-px h-3.5 w-3.5 shrink-0" aria-hidden="true"></i>{{ $message }}</p>@enderror
                    </div>

                    <div>
                        <label for="unit-abbreviation" class="label">Singkatan <span class="text-red-500">*</span></label>
                        <input id="unit-abbreviation" name="abbreviation" type="text" x-model="form.abbreviation" required maxlength="20" placeholder="Contoh: pcs" class="input @error('abbreviation') input-error @enderror">
                        @error('abbreviation')<p class="form-error"><i data-lucide="circle-alert" class="mt-px h-3.5 w-3.5 shrink-0" aria-hidden="true"></i>{{ $message }}</p>@enderror
                    </div>

                    <input type="hidden" name="is_active" value="0">
                    <label class="inline-flex items-center gap-2 text-xs font-semibold text-ink-700">
                        <input type="checkbox" name="is_active" value="1" x-model="form.is_active" class="checkbox">
                        Satuan aktif
                    </label>

                    <div class="flex items-center justify-end gap-2 border-t border-ink-100 pt-4">
                        <button type="button" class="btn btn-secondary" @click="modalOpen = false">Batal</button>
                        <button type="submit" class="btn btn-primary">
                            <i data-lucide="check" class="h-4 w-4" aria-hidden="true"></i>
                            <span class="btn-label" x-text="editing ? 'Simpan perubahan' : 'Simpan satuan'"></span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection
