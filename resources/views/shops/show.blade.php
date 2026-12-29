@extends('layouts.app')

@section('title', $shop->name)
@section('subtitle', 'Detail toko, status koneksi, token, dan riwayat sinkronisasi')

@section('content')
    @php
        $connection = $shop->connection;
        $token = $connection?->token;
        $isShopee = $shop->marketplace?->code === 'shopee';
        $tile = $shop->is_mock
            ? 'bg-violet-50 text-violet-700 ring-violet-500/15'
            : ($isShopee ? 'bg-orange-50 text-orange-600 ring-orange-600/10' : 'bg-ink-900 text-zest-300 ring-ink-900/10');
        $marketIcon = $isShopee ? 'shopping-bag' : 'zap';
        $isDisconnected = $shop->status === 'disconnected';
    @endphp

    <div class="space-y-5">
        <a href="{{ route('shops.index') }}" class="inline-flex items-center gap-1.5 text-sm font-semibold text-ink-500 transition hover:text-forest-800">
            <i data-lucide="arrow-left" class="h-4 w-4" aria-hidden="true"></i>
            Kembali ke daftar toko
        </a>

        {{-- Header toko --}}
        <section class="card card-pad">
            <div class="flex flex-col gap-5 lg:flex-row lg:items-start lg:justify-between">
                <div class="flex min-w-0 items-start gap-4">
                    <span class="flex h-14 w-14 shrink-0 items-center justify-center rounded-2xl ring-1 ring-inset {{ $shop->is_mock ? 'bg-violet-50 text-violet-700 ring-violet-500/15' : 'bg-forest-50 text-forest-700 ring-forest-600/10' }}">
                        <i data-lucide="store" class="h-6 w-6" aria-hidden="true"></i>
                    </span>
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <h2 class="text-xl font-extrabold tracking-tight text-ink-900">{{ $shop->name }}</h2>
                            <x-ui.badge tone="neutral" icon="{{ $marketIcon }}">{{ $shop->marketplace?->label() }}</x-ui.badge>
                            @if ($shop->is_mock)
                                <x-ui.badge tone="mock" icon="flask-conical">Simulasi &middot; bukan koneksi nyata</x-ui.badge>
                            @endif
                        </div>
                        <p class="mono mt-1.5 text-xs text-ink-500">
                            External ID {{ $shop->external_shop_id }}@if ($shop->code) &middot; {{ $shop->code }}@endif
                        </p>
                        <div class="mt-3 flex flex-wrap items-center gap-2">
                            <x-ui.status-badge :status="$shop->status" />
                            <x-ui.status-badge :status="$tokenStatus" />
                            @if ($isDisconnected)
                                <span class="text-xs text-ink-500">Toko ini sudah diputuskan secara lokal. Riwayat dan log tetap tersimpan.</span>
                            @endif
                        </div>
                    </div>
                </div>

                <div class="flex shrink-0 flex-wrap items-center gap-2">
                    @if (! $isDisconnected)
                        <form method="POST" action="{{ route('shops.sync', $shop->id) }}">
                            @csrf
                            <button type="submit" class="btn btn-secondary btn-sm">
                                <i data-lucide="refresh-cw" class="h-4 w-4" aria-hidden="true"></i>
                                <span class="btn-label">Sinkronkan toko</span>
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
                            <button type="submit" class="btn btn-outline-danger btn-sm">
                                <i data-lucide="unlink" class="h-4 w-4" aria-hidden="true"></i>
                                <span class="btn-label">Putuskan toko</span>
                            </button>
                        </form>
                    @else
                        <a href="{{ route('integrations.connect', $shop->is_mock ? ['marketplace' => $shop->marketplace?->code, 'mock' => 1] : ['marketplace' => $shop->marketplace?->code]) }}" class="btn btn-primary btn-sm">
                            <i data-lucide="link-2" class="h-4 w-4" aria-hidden="true"></i>
                            Hubungkan ulang
                        </a>
                    @endif
                </div>
            </div>

            @if ($shop->last_error && ! $isDisconnected)
                <div class="mt-5 flex items-start gap-3 rounded-2xl border border-amber-200/80 bg-amber-50/80 p-4 text-sm leading-relaxed text-amber-900">
                    <i data-lucide="triangle-alert" class="mt-0.5 h-5 w-5 shrink-0 text-amber-600" aria-hidden="true"></i>
                    <div class="min-w-0 flex-1">
                        <p class="font-semibold">Error terakhir</p>
                        <p class="mt-0.5">{{ $shop->last_error }}</p>
                    </div>
                </div>
            @endif
        </section>

        <div class="grid gap-5 xl:grid-cols-3">
            <div class="space-y-5 xl:col-span-2">
                {{-- Informasi toko --}}
                <section class="card">
                    <div class="border-b border-ink-200/70 px-5 py-4 sm:px-6">
                        <h3 class="section-title">Informasi toko</h3>
                        <p class="section-subtitle">Metadata yang tersimpan dari otorisasi dan sinkronisasi terakhir.</p>
                    </div>
                    <dl class="grid gap-x-8 gap-y-5 p-5 sm:grid-cols-2 sm:p-6">
                        <div>
                            <dt class="eyebrow">Marketplace</dt>
                            <dd class="mt-1.5 flex items-center gap-2 text-sm font-semibold text-ink-900">
                                <span class="flex h-7 w-7 items-center justify-center rounded-lg ring-1 ring-inset {{ $isShopee ? 'bg-orange-50 text-orange-600 ring-orange-600/10' : 'bg-ink-900 text-zest-300 ring-ink-900/10' }}">
                                    <i data-lucide="{{ $marketIcon }}" class="h-3.5 w-3.5" aria-hidden="true"></i>
                                </span>
                                {{ $shop->marketplace?->label() }}
                            </dd>
                        </div>
                        <div>
                            <dt class="eyebrow">Tipe seller</dt>
                            <dd class="mt-1.5 text-sm font-semibold text-ink-900">{{ $shop->sellerTypeLabel() }}</dd>
                        </div>
                        <div>
                            <dt class="eyebrow">Region &amp; mata uang</dt>
                            <dd class="mt-1.5 text-sm font-semibold text-ink-900">
                                {{ $shop->region ?: '—' }}
                                @if ($shop->currency)
                                    <span class="text-ink-500">&middot;</span> {{ $shop->currency }}
                                @endif
                            </dd>
                        </div>
                        <div>
                            <dt class="eyebrow">External shop ID</dt>
                            <dd class="mono mt-1.5 text-xs font-medium text-ink-900">{{ $shop->external_shop_id }}</dd>
                        </div>
                        <div>
                            <dt class="eyebrow">Otorisasi berlaku hingga</dt>
                            <dd class="mt-1.5 text-sm font-semibold text-ink-900">
                                @if ($shop->authorization_expires_at)
                                    <x-ui.datetime :value="$shop->authorization_expires_at" />
                                @else
                                    <span class="font-normal text-ink-400">Tidak dicantumkan marketplace</span>
                                @endif
                            </dd>
                        </div>
                        <div>
                            <dt class="eyebrow">Terakhir sinkron</dt>
                            <dd class="mt-1.5 text-sm font-semibold text-ink-900">
                                <x-ui.datetime :value="$shop->last_synced_at" fallback="Belum pernah" />
                            </dd>
                        </div>
                        <div>
                            <dt class="eyebrow">Ditambahkan</dt>
                            <dd class="mt-1.5 text-sm font-semibold text-ink-900">
                                <x-ui.datetime :value="$shop->created_at" />
                            </dd>
                        </div>
                        <div>
                            <dt class="eyebrow">Diperbarui</dt>
                            <dd class="mt-1.5 text-sm font-semibold text-ink-900">
                                <x-ui.datetime :value="$shop->updated_at" relative />
                            </dd>
                        </div>
                    </dl>
                </section>

                {{-- Koneksi & token --}}
                <section class="card">
                    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-ink-200/70 px-5 py-4 sm:px-6">
                        <div>
                            <h3 class="section-title">Koneksi &amp; token</h3>
                            <p class="section-subtitle">Status token koneksi induk. Nilai token tidak pernah ditampilkan.</p>
                        </div>
                        @if ($connection)
                            <a href="{{ route('connections.index') }}#koneksi-{{ $connection->id }}" class="btn btn-ghost btn-sm">
                                Kelola koneksi <i data-lucide="arrow-up-right" class="h-3.5 w-3.5" aria-hidden="true"></i>
                            </a>
                        @endif
                    </div>

                    @if (! $connection)
                        <x-ui.empty icon="unplug" title="Koneksi tidak ditemukan" description="Data koneksi untuk toko ini tidak lagi tersedia." class="py-10" />
                    @else
                        <div class="p-5 sm:p-6">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="text-sm font-bold text-ink-900">{{ $connection->name }}</span>
                                <x-ui.badge tone="neutral">{{ $connection->accountTypeLabel() }}</x-ui.badge>
                                @if ($connection->is_mock)
                                    <x-ui.badge tone="mock" icon="flask-conical">Simulasi</x-ui.badge>
                                @else
                                    <x-ui.badge tone="forest" icon="shield-check">Nyata</x-ui.badge>
                                @endif
                                <x-ui.status-badge :status="$connection->status" />
                                <x-ui.status-badge :status="$tokenStatus" />
                            </div>

                            <dl class="mt-5 grid gap-x-8 gap-y-5 sm:grid-cols-2">
                                <div>
                                    <dt class="eyebrow">Access token kedaluwarsa</dt>
                                    <dd class="mt-1.5 text-sm font-semibold text-ink-900">
                                        @if ($tokenExpiresAt)
                                            <x-ui.datetime :value="$tokenExpiresAt" />
                                            <span class="block text-xs font-normal text-ink-500"><x-ui.datetime :value="$tokenExpiresAt" relative /></span>
                                        @else
                                            <span class="font-normal text-ink-400">Tidak ada token</span>
                                        @endif
                                    </dd>
                                </div>
                                <div>
                                    <dt class="eyebrow">Refresh token kedaluwarsa</dt>
                                    <dd class="mt-1.5 text-sm font-semibold text-ink-900">
                                        @if ($token?->refresh_token_expires_at)
                                            <x-ui.datetime :value="$token->refresh_token_expires_at" />
                                            <span class="block text-xs font-normal text-ink-500"><x-ui.datetime :value="$token->refresh_token_expires_at" relative /></span>
                                        @else
                                            <span class="font-normal text-ink-400">—</span>
                                        @endif
                                    </dd>
                                </div>
                                <div>
                                    <dt class="eyebrow">Terakhir di-refresh</dt>
                                    <dd class="mt-1.5 text-sm font-semibold text-ink-900">
                                        <x-ui.datetime :value="$token?->last_refreshed_at" relative fallback="Belum tercatat" />
                                    </dd>
                                </div>
                                <div>
                                    <dt class="eyebrow">Sinkron terakhir koneksi</dt>
                                    <dd class="mt-1.5 text-sm font-semibold text-ink-900">
                                        <x-ui.datetime :value="$connection->last_synced_at" relative fallback="Belum pernah" />
                                    </dd>
                                </div>
                            </dl>

                            @if ($siblingShops->isNotEmpty())
                                <div class="mt-6 border-t border-ink-100 pt-5">
                                    <p class="eyebrow">Toko lain dalam koneksi yang sama</p>
                                    <div class="mt-2.5 flex flex-wrap gap-2">
                                        @foreach ($siblingShops as $sibling)
                                            <a href="{{ route('shops.show', $sibling->id) }}" class="inline-flex items-center gap-1.5 rounded-full border border-ink-200 bg-white px-3 py-1 text-xs font-semibold text-ink-700 transition hover:border-forest-300 hover:bg-forest-50 hover:text-forest-800">
                                                <i data-lucide="store" class="h-3.5 w-3.5" aria-hidden="true"></i>
                                                {{ $sibling->name }}
                                            </a>
                                        @endforeach
                                    </div>
                                </div>
                            @endif

                            <p class="mt-6 flex items-start gap-2 rounded-xl bg-ink-50 px-3.5 py-3 text-xs leading-relaxed text-ink-500">
                                <i data-lucide="shield-check" class="mt-0.5 h-4 w-4 shrink-0 text-forest-600" aria-hidden="true"></i>
                                <span>Access token dan refresh token disimpan terenkripsi di server. Untuk {{ $isShopee ? 'Shopee' : 'TikTok Shop' }}, refresh otomatis dijalankan scheduler saat token mendekati kedaluwarsa.</span>
                            </p>
                        </div>
                    @endif
                </section>
            </div>

            {{-- Riwayat aktivitas --}}
            <section class="card h-fit">
                <div class="flex items-center justify-between gap-2 border-b border-ink-200/70 px-5 py-4">
                    <div>
                        <h3 class="section-title">Riwayat aktivitas</h3>
                        <p class="section-subtitle">Log untuk toko ini.</p>
                    </div>
                    <a href="{{ route('logs.index') }}" class="btn btn-ghost btn-sm">Semua log</a>
                </div>
                @if ($logs->isEmpty())
                    <x-ui.empty icon="scroll-text" title="Belum ada aktivitas" description="Aktivitas sinkronisasi dan disconnect untuk toko ini akan tercatat di sini." class="py-10" />
                @else
                    <ol class="relative space-y-0 p-5">
                        @foreach ($logs as $log)
                            @php
                                $logIcon = match ($log->status) {
                                    'success' => 'circle-check',
                                    'error' => 'circle-alert',
                                    'warning' => 'triangle-alert',
                                    default => 'info',
                                };
                                $logTone = match ($log->status) {
                                    'success' => 'bg-emerald-50 text-emerald-700',
                                    'error' => 'bg-red-50 text-red-700',
                                    'warning' => 'bg-amber-50 text-amber-700',
                                    default => 'bg-sky-50 text-sky-700',
                                };
                            @endphp
                            <li class="relative flex gap-3 pb-5 last:pb-0">
                                <span class="relative z-10 mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-full {{ $logTone }} ring-4 ring-white">
                                    <i data-lucide="{{ $logIcon }}" class="h-3.5 w-3.5" aria-hidden="true"></i>
                                </span>
                                <div class="min-w-0 flex-1">
                                    <p class="text-[13px] leading-relaxed text-ink-800">{{ $log->message }}</p>
                                    <p class="mt-1 text-[11px] text-ink-500">
                                        {{ $log->typeLabel() }} &middot; <x-ui.datetime :value="$log->created_at" relative />
                                    </p>
                                </div>
                            </li>
                        @endforeach
                    </ol>
                @endif
            </section>
        </div>
    </div>
@endsection
