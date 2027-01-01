@extends('layouts.app')

@section('title', 'Pratinjau Impor Produk')
@section('subtitle', 'Pilih dan petakan produk dari '.$shop->name)

@php
    $fmt = fn ($value) => \App\Support\Money::format($value, $shop->currency);
    $existingCount = collect($entries)->whereNotNull('existing_product_id')->count();
    $suggestedCount = collect($entries)->whereNull('existing_product_id')->whereNotNull('suggested_master_id')->count();
    $masterOptions = $masters->map(fn ($master) => [
        'id' => $master->id,
        'label' => $master->internal_code.' · '.$master->name.($master->sku ? ' ('.$master->sku.')' : ''),
    ])->values()->all();
    $preselected = $preselectMasterId ? 'map:'.$preselectMasterId : null;
    $newIds = collect($entries)->whereNull('existing_product_id')->pluck('external_item_id')->values()->all();
    $initialSelected = $preselected ? collect($entries)->pluck('external_item_id')->values()->all() : $newIds;
@endphp

@section('content')
    <div
        class="space-y-4"
        x-data="{
            selected: @js($initialSelected),
            allChecked: @js($preselected ? true : true),
            toggleAll(ids) {
                this.selected = this.allChecked ? ids : [];
            },
        }"
    >
        <x-ui.breadcrumb :items="[
            ['label' => 'Produk', 'url' => route('products.index')],
            ['label' => 'Import Produk', 'url' => route('products.import', array_filter(['shop' => $shop->id, 'master' => $preselectMasterId]))],
            ['label' => 'Pratinjau'],
        ]" />

        <section class="card card-pad">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h2 class="section-title">Pratinjau Produk {{ $shop->marketplace?->label() }} — {{ $shop->name }}</h2>
                    <p class="section-subtitle">{{ count($entries) }} produk ditemukan di marketplace · {{ $existingCount }} sudah ada di ThreeShop · {{ $suggestedCount }} SKU cocok dengan master.</p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <a href="{{ route('products.import', array_filter(['shop' => $shop->id, 'master' => $preselectMasterId])) }}" class="btn btn-secondary btn-sm">
                        <i data-lucide="arrow-left" class="h-3.5 w-3.5" aria-hidden="true"></i>
                        Pilih Toko Lain
                    </a>
                </div>
            </div>
            <div class="mt-3 flex items-start gap-2 rounded-xl bg-ink-50 px-3.5 py-2.5 text-xs text-ink-600 ring-1 ring-inset ring-ink-200/70">
                <i data-lucide="info" class="mt-0.5 h-4 w-4 shrink-0 text-ink-400" aria-hidden="true"></i>
                <div>{{ $note }} Produk yang sudah ada tidak diduplikasi. Produk dengan SKU yang sama tidak digabung otomatis — pilih master tujuan secara sadar.</div>
            </div>
        </section>

        @if (count($entries) === 0)
            <section class="card">
                <x-ui.empty icon="package" title="Tidak ada produk di marketplace" description="Toko ini tidak mengembalikan produk yang dapat diimpor. Pastikan produk sudah dibuat di marketplace dan koneksi memiliki izin baca katalog.">
                    <x-slot:action>
                        <a href="{{ route('products.index') }}" class="btn btn-secondary btn-sm">Kembali ke Produk</a>
                    </x-slot:action>
                </x-ui.empty>
            </section>
        @else
            <form method="POST" action="{{ route('products.import.store') }}" class="space-y-4">
                @csrf
                <input type="hidden" name="shop_id" value="{{ $shop->id }}">
                <input type="hidden" name="token" value="{{ $token }}">

                <section class="card overflow-hidden">
                    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-ink-100 px-4 py-3 sm:px-5">
                        <div>
                            <h3 class="section-title">Pilih Produk untuk Diimpor</h3>
                            <p class="section-subtitle">Centang produk lalu tentukan apakah dibuat sebagai master baru atau dihubungkan ke master yang sudah ada.</p>
                        </div>
                        <div class="flex items-center gap-2">
                            <label class="inline-flex items-center gap-1.5 text-[11px] font-semibold text-ink-600">
                                <input type="checkbox" class="checkbox" x-model="allChecked" @change="toggleAll(@js(collect($entries)->pluck('external_item_id')->values()->all()))">
                                Pilih semua produk
                            </label>
                        </div>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="table min-w-[1040px]">
                            <thead>
                                <tr>
                                    <th scope="col" class="w-8"></th>
                                    <th scope="col">Produk</th>
                                    <th scope="col">SKU</th>
                                    <th scope="col" class="text-right">Harga</th>
                                    <th scope="col">Status</th>
                                    <th scope="col">Keterangan</th>
                                    <th scope="col">Mapping Master</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-ink-100 bg-white">
                                @foreach ($entries as $entry)
                                    @php
                                        $externalId = (string) $entry['external_item_id'];
                                        $isExisting = ! empty($entry['existing_product_id']);
                                        $suggested = $entry['suggested_master_id'] ?? null;
                                        $defaultDecision = $isExisting
                                            ? ($preselected ?: 'skip')
                                            : ($preselected ?: 'new');
                                    @endphp
                                    <tr>
                                        <td>
                                            <input type="checkbox" name="selected[]" value="{{ $externalId }}" class="checkbox" x-model="selected" aria-label="Pilih {{ $entry['name'] }}">
                                        </td>
                                        <td>
                                            <div class="flex items-center gap-2.5">
                                                @if (! empty($entry['image_url']))
                                                    <img src="{{ $entry['image_url'] }}" alt="{{ $entry['name'] }}" loading="lazy" class="h-10 w-10 shrink-0 rounded-lg border border-ink-100 object-cover" referrerpolicy="no-referrer">
                                                @else
                                                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-ink-100 text-ink-400">
                                                        <i data-lucide="package" class="h-4 w-4" aria-hidden="true"></i>
                                                    </span>
                                                @endif
                                                <div class="min-w-0">
                                                    <p class="line-clamp-2 max-w-[260px] text-[13px] font-semibold text-ink-900">{{ $entry['name'] }}</p>
                                                    <p class="mt-0.5 text-[11px] text-ink-500">
                                                        {{ $entry['variations_count'] > 0 ? $entry['variations_count'].' variasi' : 'Tanpa variasi' }}
                                                        @if (! empty($entry['variation_names']))
                                                            · {{ implode(', ', $entry['variation_names']) }}
                                                        @endif
                                                    </p>
                                                </div>
                                            </div>
                                        </td>
                                        <td class="font-mono text-xs text-ink-700">{{ $entry['sku'] ?: '—' }}</td>
                                        <td class="text-right text-xs font-semibold text-ink-900">{{ $fmt($entry['price']) }}</td>
                                        <td>
                                            <x-ui.badge :tone="$entry['status'] === \App\Models\Product::STATUS_ACTIVE ? 'success' : 'neutral'" dot>
                                                {{ $entry['status'] === \App\Models\Product::STATUS_ACTIVE ? 'Aktif' : 'Nonaktif' }}
                                            </x-ui.badge>
                                        </td>
                                        <td>
                                            <div class="flex flex-col items-start gap-1">
                                                @if ($isExisting)
                                                    <x-ui.badge tone="info">Sudah ada</x-ui.badge>
                                                    <span class="text-[10px] text-ink-400">Master {{ $entry['existing_master_code'] ?: '—' }}</span>
                                                @else
                                                    <x-ui.badge tone="success">Baru</x-ui.badge>
                                                @endif
                                                @if ($suggested && ! $isExisting)
                                                    <x-ui.badge tone="warning">SKU cocok: {{ $entry['suggested_master_label'] }}</x-ui.badge>
                                                @endif
                                            </div>
                                        </td>
                                        <td>
                                            <select name="decisions[{{ $externalId }}]" class="input min-w-[220px]">
                                                @if ($isExisting)
                                                    <option value="skip" @selected($defaultDecision === 'skip')>Sudah ada — lewati</option>
                                                @else
                                                    <option value="new" @selected($defaultDecision === 'new')>Buat master baru</option>
                                                @endif
                                                @foreach ($masterOptions as $option)
                                                    <option value="map:{{ $option['id'] }}" @selected($defaultDecision === 'map:'.$option['id'])>
                                                        Hubungkan ke {{ $option['label'] }}
                                                    </option>
                                                @endforeach
                                            </select>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </section>

                <div class="flex flex-wrap items-center justify-end gap-2">
                    <a href="{{ route('products.index') }}" class="btn btn-secondary btn-sm">Batal</a>
                    <button type="submit" class="btn btn-primary btn-sm" :disabled="selected.length === 0">
                        <i data-lucide="check" class="h-3.5 w-3.5" aria-hidden="true"></i>
                        Impor <span x-text="selected.length"></span> Produk Terpilih
                    </button>
                </div>
            </form>
        @endif
    </div>
@endsection
