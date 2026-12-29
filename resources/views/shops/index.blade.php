@extends('layouts.app')

@section('title', 'Toko')
@section('subtitle', 'Shop Management — semua toko marketplace milik Anda')

@section('content')
    <div class="space-y-5">
        {{-- Ringkasan --}}
        <section class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4" aria-label="Ringkasan toko">
            <div class="card flex items-center gap-4 p-4 sm:p-5">
                <span class="icon-tile bg-forest-50 text-forest-700 ring-1 ring-inset ring-forest-600/10">
                    <i data-lucide="store" class="h-5 w-5" aria-hidden="true"></i>
                </span>
                <div>
                    <p class="eyebrow">Toko Aktif</p>
                    <p class="mt-0.5 text-2xl font-extrabold tracking-tight text-ink-900">{{ $counts['active'] }}</p>
                </div>
            </div>
            <div class="card flex items-center gap-4 p-4 sm:p-5">
                <span class="icon-tile bg-amber-50 text-amber-700 ring-1 ring-inset ring-amber-600/10">
                    <i data-lucide="shield-alert" class="h-5 w-5" aria-hidden="true"></i>
                </span>
                <div>
                    <p class="eyebrow">Perlu Perhatian</p>
                    <p class="mt-0.5 text-2xl font-extrabold tracking-tight text-ink-900">{{ $counts['attention'] }}</p>
                </div>
            </div>
            <div class="card flex items-center gap-4 p-4 sm:p-5">
                <span class="icon-tile bg-sky-50 text-sky-700 ring-1 ring-inset ring-sky-600/10">
                    <i data-lucide="shield-check" class="h-5 w-5" aria-hidden="true"></i>
                </span>
                <div>
                    <p class="eyebrow">Koneksi Nyata</p>
                    <p class="mt-0.5 text-2xl font-extrabold tracking-tight text-ink-900">{{ $counts['live'] }}</p>
                </div>
            </div>
            <div class="card flex items-center gap-4 p-4 sm:p-5">
                <span class="icon-tile bg-violet-50 text-violet-700 ring-1 ring-inset ring-violet-500/15">
                    <i data-lucide="flask-conical" class="h-5 w-5" aria-hidden="true"></i>
                </span>
                <div>
                    <p class="eyebrow">Toko Simulasi</p>
                    <p class="mt-0.5 text-2xl font-extrabold tracking-tight text-ink-900">{{ $counts['mock'] }}</p>
                </div>
            </div>
        </section>

        {{-- Filter --}}
        <section class="card card-pad">
            <form method="GET" action="{{ route('shops.index') }}" class="grid gap-3 lg:grid-cols-12 lg:items-end">
                <div class="lg:col-span-4">
                    <label for="filter-q" class="label">Cari toko</label>
                    <div class="relative">
                        <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5 text-ink-400">
                            <i data-lucide="search" class="h-[18px] w-[18px]" aria-hidden="true"></i>
                        </span>
                        <input id="filter-q" type="search" name="q" value="{{ $filters['q'] }}" placeholder="Nama, kode, ID toko, atau region" class="input pl-10">
                    </div>
                </div>
                <div class="lg:col-span-2">
                    <label for="filter-marketplace" class="label">Marketplace</label>
                    <select id="filter-marketplace" name="marketplace" class="input">
                        <option value="">Semua</option>
                        <option value="shopee" @selected($filters['marketplace'] === 'shopee')>Shopee</option>
                        <option value="tiktok" @selected($filters['marketplace'] === 'tiktok')>TikTok Shop</option>
                    </select>
                </div>
                <div class="lg:col-span-2">
                    <label for="filter-status" class="label">Status</label>
                    <select id="filter-status" name="status" class="input">
                        <option value="" @selected($filters['status'] === '')>Aktif (default)</option>
                        <option value="all" @selected($filters['status'] === 'all')>Semua status</option>
                        <option value="connected" @selected($filters['status'] === 'connected')>Terhubung</option>
                        <option value="needs_reauth" @selected($filters['status'] === 'needs_reauth')>Perlu otorisasi ulang</option>
                        <option value="error" @selected($filters['status'] === 'error')>Gangguan koneksi</option>
                        <option value="disconnected" @selected($filters['status'] === 'disconnected')>Terputus</option>
                    </select>
                </div>
                <div class="lg:col-span-2">
                    <label for="filter-type" class="label">Tipe koneksi</label>
                    <select id="filter-type" name="type" class="input">
                        <option value="">Semua</option>
                        <option value="live" @selected($filters['type'] === 'live')>Nyata</option>
                        <option value="mock" @selected($filters['type'] === 'mock')>Simulasi</option>
                    </select>
                </div>
                <div class="flex items-center gap-2 lg:col-span-2 lg:justify-end">
                    <button type="submit" class="btn btn-primary flex-1 lg:flex-none">
                        <i data-lucide="filter" class="h-4 w-4" aria-hidden="true"></i>
                        <span class="btn-label">Terapkan</span>
                    </button>
                    @if ($filtered)
                        <a href="{{ route('shops.index') }}" class="btn btn-ghost btn-icon" title="Reset filter" aria-label="Reset filter">
                            <i data-lucide="x" class="h-[18px] w-[18px]" aria-hidden="true"></i>
                        </a>
                    @endif
                </div>
            </form>
        </section>

        {{-- Daftar toko --}}
        <section class="card overflow-hidden">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-ink-200/70 px-5 py-4 sm:px-6">
                <div>
                    <h2 class="section-title">Daftar toko</h2>
                    <p class="section-subtitle">
                        @if ($shops->total() > 0)
                            Menampilkan {{ $shops->firstItem() }}&ndash;{{ $shops->lastItem() }} dari {{ $shops->total() }} toko
                        @else
                            Tidak ada toko untuk ditampilkan
                        @endif
                    </p>
                </div>
                <a href="{{ route('connections.index') }}" class="btn btn-secondary btn-sm">
                    <i data-lucide="plus" class="h-4 w-4" aria-hidden="true"></i>
                    Hubungkan Toko
                </a>
            </div>

            @if ($shops->isEmpty())
                @if ($filtered)
                    <x-ui.empty icon="search" title="Tidak ada toko yang cocok" description="Coba ubah kata kunci atau reset filter untuk melihat semua toko aktif Anda.">
                        <x-slot:action>
                            <a href="{{ route('shops.index') }}" class="btn btn-secondary btn-sm">
                                <i data-lucide="x" class="h-4 w-4" aria-hidden="true"></i>
                                Reset filter
                            </a>
                        </x-slot:action>
                    </x-ui.empty>
                @else
                    <x-ui.empty icon="store" title="Belum ada toko terhubung" description="Hubungkan toko Shopee atau TikTok Shop pertama Anda. Di environment non-production Anda juga bisa mencoba mode simulasi untuk melihat cara kerjanya.">
                        <x-slot:action>
                            <a href="{{ route('connections.index') }}" class="btn btn-primary btn-sm">
                                <i data-lucide="plus" class="h-4 w-4" aria-hidden="true"></i>
                                Buka Marketplace Connections
                            </a>
                        </x-slot:action>
                    </x-ui.empty>
                @endif
            @else
                <div class="overflow-x-auto">
                    <table class="table min-w-[920px]">
                        <thead>
                            <tr>
                                <th scope="col">Toko</th>
                                <th scope="col">Marketplace</th>
                                <th scope="col">Region</th>
                                <th scope="col">Status</th>
                                <th scope="col">Sinkron terakhir</th>
                                <th scope="col" class="text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-ink-100 bg-white">
                            @foreach ($shops as $shop)
                                <tr class="{{ $shop->status === 'disconnected' ? 'opacity-65' : '' }}">
                                    <td>
                                        <div class="flex items-center gap-3">
                                            <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl ring-1 ring-inset {{ $shop->is_mock ? 'bg-violet-50 text-violet-700 ring-violet-500/15' : 'bg-forest-50 text-forest-700 ring-forest-600/10' }}">
                                                <i data-lucide="store" class="h-[18px] w-[18px]" aria-hidden="true"></i>
                                            </span>
                                            <div class="min-w-0">
                                                <div class="flex flex-wrap items-center gap-1.5">
                                                    <a href="{{ route('shops.show', $shop->id) }}" class="font-semibold text-ink-900 transition hover:text-forest-700">{{ $shop->name }}</a>
                                                    @if ($shop->is_mock)
                                                        <x-ui.badge tone="mock" icon="flask-conical">Simulasi</x-ui.badge>
                                                    @endif
                                                </div>
                                                <p class="mono mt-0.5 text-[11px] text-ink-500">
                                                    ID {{ $shop->external_shop_id }}@if ($shop->code) &middot; {{ $shop->code }}@endif
                                                </p>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <div class="flex items-center gap-2">
                                            <span class="flex h-7 w-7 items-center justify-center rounded-lg ring-1 ring-inset {{ $shop->marketplace?->code === 'shopee' ? 'bg-orange-50 text-orange-600 ring-orange-600/10' : 'bg-ink-900 text-zest-300 ring-ink-900/10' }}">
                                                <i data-lucide="{{ $shop->marketplace?->code === 'shopee' ? 'shopping-bag' : 'zap' }}" class="h-3.5 w-3.5" aria-hidden="true"></i>
                                            </span>
                                            <span class="text-sm font-medium text-ink-800">{{ $shop->marketplace?->label() }}</span>
                                        </div>
                                        <p class="mt-1 truncate text-[11px] text-ink-500">{{ $shop->connection?->name }}</p>
                                    </td>
                                    <td>
                                        <p class="mono text-xs font-medium text-ink-800">{{ $shop->region ?: '—' }}@if ($shop->currency) &middot; {{ $shop->currency }}@endif</p>
                                        <p class="mt-0.5 text-[11px] text-ink-500">{{ $shop->sellerTypeLabel() }}</p>
                                    </td>
                                    <td>
                                        <div class="flex flex-col items-start gap-1.5">
                                            <x-ui.status-badge :status="$shop->status" />
                                            <x-ui.status-badge :status="$shop->tokenStatus()" />
                                        </div>
                                    </td>
                                    <td>
                                        <x-ui.datetime :value="$shop->last_synced_at" relative fallback="Belum pernah" class="text-xs font-medium text-ink-700" />
                                        @if ($shop->last_error && $shop->status !== 'disconnected')
                                            <p class="mt-1 max-w-[220px] truncate text-[11px] text-amber-700" title="{{ $shop->last_error }}">{{ $shop->last_error }}</p>
                                        @endif
                                    </td>
                                    <td>
                                        <div class="flex items-center justify-end gap-1">
                                            <a href="{{ route('shops.show', $shop->id) }}" class="btn btn-secondary btn-sm">
                                                <i data-lucide="arrow-up-right" class="h-4 w-4" aria-hidden="true"></i>
                                                Detail
                                            </a>
                                            @if ($shop->status !== 'disconnected')
                                                <form method="POST" action="{{ route('shops.sync', $shop->id) }}">
                                                    @csrf
                                                    <button type="submit" class="btn btn-ghost btn-icon" title="Sinkronkan toko" aria-label="Sinkronkan {{ $shop->name }}">
                                                        <i data-lucide="refresh-cw" class="h-4 w-4" aria-hidden="true"></i>
                                                    </button>
                                                </form>
                                                <form
                                                    method="POST"
                                                    action="{{ route('shops.destroy', $shop->id) }}"
                                                    data-confirm="Toko &quot;{{ $shop->name }}&quot; akan ditandai terputus di Tutax Commerce. Disconnect bersifat lokal dan tidak mencabut otorisasi di {{ $shop->marketplace?->label() }}. Lanjutkan?"
                                                    data-confirm-title="Putuskan toko ini?"
                                                    data-confirm-button="Ya, putuskan"
                                                    data-confirm-tone="danger"
                                                >
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="btn btn-ghost btn-icon text-red-600 hover:bg-red-50 hover:text-red-700" title="Putuskan toko" aria-label="Putuskan {{ $shop->name }}">
                                                        <i data-lucide="unlink" class="h-4 w-4" aria-hidden="true"></i>
                                                    </button>
                                                </form>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @if ($shops->hasPages())
                    <div class="border-t border-ink-200/70 px-5 py-4 sm:px-6">
                        {{ $shops->links() }}
                    </div>
                @endif
            @endif
        </section>
    </div>
@endsection
