@extends('layouts.app')

@section('title', 'Import Produk')
@section('subtitle', 'Tarik katalog dari marketplace ke ThreeShop')

@section('content')
    <div class="space-y-4">
        <x-ui.breadcrumb :items="[
            ['label' => 'Produk', 'url' => route('products.index')],
            ['label' => 'Import Produk'],
        ]" />

        @if ($shopOptions->isEmpty())
            <x-ui.alert tone="warning">
                Belum ada toko nyata yang terhubung. <a href="{{ route('connections.index') }}" class="font-semibold underline">Hubungkan toko Shopee atau TikTok Shop</a> terlebih dahulu untuk mengimpor produk.
            </x-ui.alert>
        @else
            <div class="grid gap-4 lg:grid-cols-3">
                <section class="card card-pad lg:col-span-2">
                    <h2 class="section-title">Pilih Toko Sumber</h2>
                    <p class="section-subtitle">Produk yang diambil dari marketplace akan ditampilkan dulu sebagai pratinjau sebelum disimpan ke ThreeShop.</p>

                    <form method="POST" action="{{ route('products.import.preview') }}" class="mt-4 space-y-4">
                        @csrf
                        @if ($preselectMasterId)
                            <input type="hidden" name="master_id" value="{{ $preselectMasterId }}">
                        @endif

                        <div>
                            <label for="import-shop" class="label">Toko marketplace</label>
                            <select id="import-shop" name="shop_id" class="input" required>
                                <option value="">Pilih toko…</option>
                                @foreach ($shopOptions->groupBy('marketplace') as $marketplaceLabel => $shops)
                                    <optgroup label="{{ $marketplaceLabel }}">
                                        @foreach ($shops as $shopOption)
                                            <option value="{{ $shopOption['id'] }}" @selected((int) old('shop_id', $selectedShopId) === (int) $shopOption['id']) @disabled(! $shopOption['supported'])>
                                                {{ $shopOption['name'] }}{{ $shopOption['supported'] ? '' : ' (belum mendukung impor)' }}
                                            </option>
                                        @endforeach
                                    </optgroup>
                                @endforeach
                            </select>
                            <p class="form-hint">Hanya toko nyata yang terhubung yang dapat dipakai untuk impor.</p>
                        </div>

                        @if ($preselectMasterId)
                            <div class="rounded-xl bg-forest-50 px-3.5 py-2.5 text-xs text-forest-900 ring-1 ring-inset ring-forest-600/15">
                                Produk yang dipilih akan dihubungkan ke master produk yang sedang dibuka (bisa diubah di pratinjau).
                            </div>
                        @endif

                        <div class="flex flex-wrap items-center justify-end gap-2">
                            <a href="{{ route('products.index') }}" class="btn btn-secondary btn-sm">Batal</a>
                            <button type="submit" class="btn btn-primary btn-sm">
                                <i data-lucide="download" class="h-3.5 w-3.5" aria-hidden="true"></i>
                                Ambil Produk dari Marketplace
                            </button>
                        </div>
                    </form>
                </section>

                <section class="card card-pad">
                    <h3 class="section-title">Dukungan Impor per Marketplace</h3>
                    <ul class="mt-3 space-y-3 text-xs">
                        @foreach ($shopOptions->unique('marketplace') as $shopOption)
                            <li class="rounded-xl border border-ink-100 px-3 py-2.5">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="font-semibold text-ink-900">{{ $shopOption['marketplace'] }}</span>
                                    <x-ui.badge :tone="$shopOption['supported'] ? 'success' : 'neutral'">{{ $shopOption['supported'] ? 'Didukung' : 'Belum tersedia' }}</x-ui.badge>
                                </div>
                                <p class="mt-1 leading-relaxed text-ink-500">{{ $shopOption['note'] }}</p>
                            </li>
                        @endforeach
                    </ul>
                    <p class="mt-3 text-[11px] leading-relaxed text-ink-500">
                        Produk yang sudah pernah diimpor tidak akan dibuat dua kali. SKU yang sama dengan master produk akan ditandai sebagai saran pemetaan dan tetap membutuhkan konfirmasi Anda.
                    </p>
                </section>
            </div>
        @endif
    </div>
@endsection
