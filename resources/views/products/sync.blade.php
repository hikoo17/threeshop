@extends('layouts.app')

@section('title', 'Sinkronisasi Katalog')
@section('subtitle', 'Riwayat impor, ekspor, dan penyelesaian konflik katalog produk')

@php
    $statusOptions = \App\Models\CatalogSyncLog::STATUS_LABELS;
    $directionOptions = \App\Models\CatalogSyncLog::DIRECTION_LABELS;
    $filtered = $filters['status'] !== '' || $filters['direction'] !== '' || $filters['shop'] !== '' || $filters['product'] > 0;
@endphp

@section('content')
    <div class="space-y-4">
        <x-ui.breadcrumb :items="[
            ['label' => 'Produk', 'url' => route('products.index')],
            ['label' => 'Sinkronisasi Katalog'],
        ]" />

        <div class="flex flex-wrap items-center justify-between gap-2">
            <div class="flex flex-wrap items-center gap-2 text-[11px] text-ink-500">
                <span class="rounded-full bg-white px-2.5 py-1 font-semibold text-ink-700 ring-1 ring-inset ring-ink-200/70">{{ $counts['total'] }} total aktivitas</span>
                <span class="rounded-full bg-amber-50 px-2.5 py-1 font-semibold text-amber-800 ring-1 ring-inset ring-amber-600/20">{{ $counts['pending'] }} tertunda</span>
                <span class="rounded-full bg-red-50 px-2.5 py-1 font-semibold text-red-700 ring-1 ring-inset ring-red-600/20">{{ $counts['failed'] }} gagal</span>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('products.index') }}" class="btn btn-secondary btn-sm">
                    <i data-lucide="arrow-left" class="h-3.5 w-3.5" aria-hidden="true"></i>
                    Kembali ke Produk
                </a>
                <a href="{{ route('products.import') }}" class="btn btn-primary btn-sm">
                    <i data-lucide="download" class="h-3.5 w-3.5" aria-hidden="true"></i>
                    Import Produk
                </a>
            </div>
        </div>

        <section class="card px-4 py-3">
            <form method="GET" action="{{ route('products.sync.index') }}" class="grid gap-2 sm:grid-cols-2 lg:grid-cols-12 lg:items-end">
                @if ($filters['product'] > 0)
                    <input type="hidden" name="product" value="{{ $filters['product'] }}">
                @endif
                <div class="lg:col-span-3">
                    <label for="sync-status" class="label">Status</label>
                    <select id="sync-status" name="status" onchange="this.form.submit()" class="input">
                        <option value="">Semua status</option>
                        @foreach ($statusOptions as $value => $label)
                            <option value="{{ $value }}" @selected($filters['status'] === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="lg:col-span-3">
                    <label for="sync-direction" class="label">Arah</label>
                    <select id="sync-direction" name="direction" onchange="this.form.submit()" class="input">
                        <option value="">Semua arah</option>
                        @foreach ($directionOptions as $value => $label)
                            <option value="{{ $value }}" @selected($filters['direction'] === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="lg:col-span-4">
                    <label for="sync-shop" class="label">Toko</label>
                    <select id="sync-shop" name="shop" onchange="this.form.submit()" class="input">
                        <option value="">Semua toko</option>
                        @foreach ($shops as $shopOption)
                            <option value="{{ $shopOption->id }}" @selected((string) $filters['shop'] === (string) $shopOption->id)>
                                {{ $shopOption->name }} · {{ $shopOption->marketplace?->label() ?? 'Marketplace' }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="flex items-center justify-end gap-1.5 lg:col-span-2">
                    @if ($filtered)
                        <a href="{{ route('products.sync.index') }}" class="btn btn-secondary btn-icon" title="Atur ulang filter" aria-label="Atur ulang filter">
                            <i data-lucide="rotate-ccw" class="h-3.5 w-3.5" aria-hidden="true"></i>
                        </a>
                    @endif
                    <button type="submit" class="btn btn-primary btn-sm">
                        <i data-lucide="filter" class="h-3.5 w-3.5" aria-hidden="true"></i>
                        Terapkan
                    </button>
                </div>
            </form>
        </section>

        <section class="card overflow-hidden">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-ink-100 px-4 py-3 sm:px-5">
                <div>
                    <h2 class="section-title">Riwayat Sinkronisasi Katalog</h2>
                    <p class="section-subtitle">{{ number_format($logs->total(), 0, ',', '.') }} aktivitas ditemukan.</p>
                </div>
                @if ($filters['product'] > 0)
                    <a href="{{ route('products.show', $filters['product']) }}" class="btn btn-secondary btn-sm">
                        <i data-lucide="package" class="h-3.5 w-3.5" aria-hidden="true"></i>
                        Lihat Produk
                    </a>
                @endif
            </div>

            @if ($logs->isEmpty())
                <x-ui.empty
                    icon="history"
                    :title="$filtered ? 'Tidak ada aktivitas yang cocok' : 'Belum ada riwayat sinkronisasi'"
                    :description="$filtered ? 'Coba ubah filter status, arah, atau toko.' : 'Riwayat impor, ekspor katalog, dan penyelesaian konflik akan tercatat di sini.'"
                >
                    <x-slot:action>
                        @if ($filtered)
                            <a href="{{ route('products.sync.index') }}" class="btn btn-secondary btn-sm">Atur ulang filter</a>
                        @else
                            <a href="{{ route('products.import') }}" class="btn btn-primary btn-sm">Import Produk</a>
                        @endif
                    </x-slot:action>
                </x-ui.empty>
            @else
                <div class="overflow-x-auto">
                    <table class="table min-w-[980px]">
                        <thead>
                            <tr>
                                <th scope="col">Waktu</th>
                                <th scope="col">Produk</th>
                                <th scope="col">Marketplace / Toko</th>
                                <th scope="col">Arah</th>
                                <th scope="col">Aksi</th>
                                <th scope="col">Field</th>
                                <th scope="col">Status</th>
                                <th scope="col">Keterangan</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-ink-100 bg-white">
                            @foreach ($logs as $log)
                                <tr>
                                    <td class="whitespace-nowrap text-xs text-ink-600">
                                        {{ $log->created_at?->format('d M Y H:i') }}
                                        @if ($log->finished_at && $log->started_at && $log->finished_at->diffInSeconds($log->started_at) > 0)
                                            <p class="text-[10px] text-ink-400">{{ $log->finished_at->diffInSeconds($log->started_at) }} dtk</p>
                                        @endif
                                    </td>
                                    <td>
                                        @if ($log->product)
                                            <a href="{{ route('products.show', ['product' => $log->product->id, 'tab' => 'sinkronisasi']) }}" class="block max-w-[220px] truncate text-[12px] font-semibold text-ink-900 hover:text-forest-700">{{ $log->product->name }}</a>
                                            <p class="text-[10px] text-ink-400">
                                                {{ $log->product->masterProduct?->internal_code ?? $log->masterProduct?->internal_code ?? '—' }}
                                            </p>
                                        @else
                                            <span class="text-xs text-ink-400">{{ $log->masterProduct?->name ?? '—' }}</span>
                                        @endif
                                    </td>
                                    <td class="text-xs text-ink-700">
                                        <p class="font-semibold">{{ $log->marketplace?->label() ?? $log->shop?->marketplace?->label() ?? '—' }}</p>
                                        <p class="text-[11px] text-ink-500">{{ $log->shop?->name ?? '—' }}</p>
                                    </td>
                                    <td>
                                        <x-ui.badge :tone="$log->direction === \App\Models\CatalogSyncLog::DIRECTION_IMPORT ? 'info' : 'forest'">{{ $log->directionLabel() }}</x-ui.badge>
                                    </td>
                                    <td class="text-xs text-ink-700">{{ $log->actionLabel() }}</td>
                                    <td class="max-w-[180px] text-[11px] text-ink-600">{{ $log->fieldLabels() !== [] ? implode(', ', $log->fieldLabels()) : '—' }}</td>
                                    <td><x-ui.badge :tone="$log->statusTone()" dot>{{ $log->statusLabel() }}</x-ui.badge></td>
                                    <td class="max-w-[280px] text-[11px] text-ink-600">
                                        <p class="truncate" title="{{ $log->message }}">{{ $log->message ?: '—' }}</p>
                                        @if ($log->error)
                                            <p class="mt-0.5 truncate text-red-600" title="{{ $log->error }}">{{ $log->error }}</p>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @if ($logs->hasPages())
                    <div class="border-t border-ink-200/70 px-4 py-3 sm:px-5">{{ $logs->links() }}</div>
                @endif
            @endif
        </section>
    </div>
@endsection
