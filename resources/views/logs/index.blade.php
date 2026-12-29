@extends('layouts.app')

@section('title', 'Sync Logs')
@section('subtitle', 'Jejak audit koneksi OAuth, refresh token, sinkronisasi, dan disconnect')

@section('content')
    @php
        $statusTabs = [
            'all' => ['label' => 'Semua', 'icon' => 'list-filter'],
            'success' => ['label' => 'Berhasil', 'icon' => 'circle-check'],
            'info' => ['label' => 'Informasi', 'icon' => 'info'],
            'warning' => ['label' => 'Peringatan', 'icon' => 'triangle-alert'],
            'error' => ['label' => 'Gagal', 'icon' => 'circle-alert'],
        ];
        $tabBase = array_filter([
            'marketplace' => $filters['marketplace'],
            'type' => $filters['type'],
            'q' => $filters['q'],
        ], fn ($value) => $value !== '' && $value !== null);
    @endphp

    <div class="space-y-5">
        {{-- Tab status --}}
        <section class="flex flex-wrap items-center gap-2" aria-label="Filter status log">
            @foreach ($statusTabs as $key => $tab)
                @php
                    $isActive = $key === 'all' ? $filters['status'] === '' : $filters['status'] === $key;
                    $tabParams = $key === 'all' ? $tabBase : $tabBase + ['status' => $key];
                @endphp
                <a
                    href="{{ route('logs.index', $tabParams) }}"
                    class="inline-flex items-center gap-2 rounded-xl border px-3.5 py-2 text-sm font-semibold transition {{ $isActive ? 'border-forest-900 bg-forest-900 text-white shadow-sm' : 'border-ink-200 bg-white text-ink-600 hover:border-ink-300 hover:bg-ink-50 hover:text-ink-900' }}"
                    @if ($isActive) aria-current="page" @endif
                >
                    <i data-lucide="{{ $tab['icon'] }}" class="h-4 w-4 {{ $isActive ? 'text-zest-300' : 'text-ink-400' }}" aria-hidden="true"></i>
                    {{ $tab['label'] }}
                    <span class="rounded-full px-1.5 py-0.5 text-[11px] font-bold leading-none {{ $isActive ? 'bg-white/10 text-zest-200' : 'bg-ink-100 text-ink-600' }}">{{ $statusCounts[$key] ?? 0 }}</span>
                </a>
            @endforeach
        </section>

        {{-- Filter --}}
        <section class="card card-pad">
            <form method="GET" action="{{ route('logs.index') }}" class="grid gap-3 lg:grid-cols-12 lg:items-end">
                @if ($filters['status'] !== '')
                    <input type="hidden" name="status" value="{{ $filters['status'] }}">
                @endif
                <div class="lg:col-span-5">
                    <label for="log-q" class="label">Cari pesan / kode error</label>
                    <div class="relative">
                        <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5 text-ink-400">
                            <i data-lucide="search" class="h-[18px] w-[18px]" aria-hidden="true"></i>
                        </span>
                        <input id="log-q" type="search" name="q" value="{{ $filters['q'] }}" placeholder="Contoh: invalid_state, token, sinkronisasi" class="input pl-10">
                    </div>
                </div>
                <div class="lg:col-span-2">
                    <label for="log-marketplace" class="label">Marketplace</label>
                    <select id="log-marketplace" name="marketplace" class="input">
                        <option value="">Semua</option>
                        <option value="shopee" @selected($filters['marketplace'] === 'shopee')>Shopee</option>
                        <option value="tiktok" @selected($filters['marketplace'] === 'tiktok')>TikTok Shop</option>
                    </select>
                </div>
                <div class="lg:col-span-3">
                    <label for="log-type" class="label">Jenis aktivitas</label>
                    <select id="log-type" name="type" class="input">
                        <option value="">Semua jenis</option>
                        @foreach ($types as $typeKey => $typeLabel)
                            <option value="{{ $typeKey }}" @selected($filters['type'] === $typeKey)>{{ $typeLabel }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="flex items-center gap-2 lg:col-span-2 lg:justify-end">
                    <button type="submit" class="btn btn-primary flex-1 lg:flex-none">
                        <i data-lucide="filter" class="h-4 w-4" aria-hidden="true"></i>
                        <span class="btn-label">Terapkan</span>
                    </button>
                    @if ($filtered)
                        <a href="{{ route('logs.index') }}" class="btn btn-ghost btn-icon" title="Reset filter" aria-label="Reset filter">
                            <i data-lucide="x" class="h-[18px] w-[18px]" aria-hidden="true"></i>
                        </a>
                    @endif
                </div>
            </form>
        </section>

        {{-- Tabel log --}}
        <section class="card overflow-hidden">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-ink-200/70 px-5 py-4 sm:px-6">
                <div>
                    <h2 class="section-title">Riwayat aktivitas</h2>
                    <p class="section-subtitle">
                        @if ($logs->total() > 0)
                            Menampilkan {{ $logs->firstItem() }}&ndash;{{ $logs->lastItem() }} dari {{ $logs->total() }} catatan
                        @else
                            Tidak ada catatan untuk ditampilkan
                        @endif
                    </p>
                </div>
                <x-ui.badge tone="forest" icon="shield-check">Konteks log dibersihkan dari token &amp; secret</x-ui.badge>
            </div>

            @if ($logs->isEmpty())
                @if ($filtered)
                    <x-ui.empty icon="search" title="Tidak ada log yang cocok" description="Coba ubah filter status, marketplace, jenis aktivitas, atau kata kunci pencarian.">
                        <x-slot:action>
                            <a href="{{ route('logs.index') }}" class="btn btn-secondary btn-sm">
                                <i data-lucide="x" class="h-4 w-4" aria-hidden="true"></i>
                                Reset filter
                            </a>
                        </x-slot:action>
                    </x-ui.empty>
                @else
                    <x-ui.empty icon="scroll-text" title="Belum ada aktivitas tercatat" description="Begitu Anda menghubungkan toko atau menjalankan sinkronisasi, setiap langkahnya akan muncul di sini.">
                        <x-slot:action>
                            <a href="{{ route('connections.index') }}" class="btn btn-primary btn-sm">
                                <i data-lucide="plug-zap" class="h-4 w-4" aria-hidden="true"></i>
                                Buka Marketplace Connections
                            </a>
                        </x-slot:action>
                    </x-ui.empty>
                @endif
            @else
                <div class="overflow-x-auto">
                    <table class="table min-w-[980px]">
                        <thead>
                            <tr>
                                <th scope="col">Waktu</th>
                                <th scope="col">Status</th>
                                <th scope="col">Aktivitas</th>
                                <th scope="col">Sumber</th>
                                <th scope="col">Pesan</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-ink-100 bg-white">
                            @foreach ($logs as $log)
                                <tr>
                                    <td class="whitespace-nowrap">
                                        <x-ui.datetime :value="$log->created_at" class="block text-xs font-semibold text-ink-800" />
                                        <x-ui.datetime :value="$log->created_at" relative class="mt-0.5 block text-[11px] text-ink-500" />
                                    </td>
                                    <td>
                                        <x-ui.status-badge :status="$log->status" />
                                    </td>
                                    <td>
                                        <span class="text-sm font-semibold text-ink-800">{{ $log->typeLabel() }}</span>
                                        @if (($log->context['mock'] ?? false) === true || ($log->context['mode'] ?? null) === 'mock')
                                            <span class="mt-1 block text-[11px] text-violet-700">Simulasi</span>
                                        @endif
                                    </td>
                                    <td>
                                        @if ($log->marketplace)
                                            <span class="text-xs font-semibold text-ink-800">{{ $log->marketplace->label() }}</span>
                                        @else
                                            <span class="text-xs text-ink-400">—</span>
                                        @endif
                                        @if ($log->shop)
                                            <a href="{{ route('shops.show', $log->shop->id) }}" class="mt-1 block max-w-[200px] truncate text-[11px] text-forest-700 hover:text-forest-900">{{ $log->shop->name }}</a>
                                        @elseif ($log->connection)
                                            <p class="mt-1 max-w-[200px] truncate text-[11px] text-ink-500">{{ $log->connection->name }}@if ($log->connection->is_mock) &middot; simulasi @endif</p>
                                        @endif
                                    </td>
                                    <td>
                                        <p class="max-w-[420px] text-[13px] leading-relaxed text-ink-800">{{ $log->message }}</p>
                                        @if ($log->error_code || $log->request_id)
                                            <p class="mt-1 flex flex-wrap items-center gap-x-2 gap-y-0.5 text-[11px] text-ink-500">
                                                @if ($log->error_code)
                                                    <span>Kode: <span class="mono font-medium text-ink-700">{{ $log->error_code }}</span></span>
                                                @endif
                                                @if ($log->request_id)
                                                    <span>Request ID: <span class="mono font-medium text-ink-700">{{ \Illuminate\Support\Str::limit($log->request_id, 28) }}</span></span>
                                                @endif
                                            </p>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @if ($logs->hasPages())
                    <div class="border-t border-ink-200/70 px-5 py-4 sm:px-6">
                        {{ $logs->links() }}
                    </div>
                @endif
            @endif
        </section>
    </div>
@endsection
