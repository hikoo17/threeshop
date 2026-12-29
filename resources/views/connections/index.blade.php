@extends('layouts.app')

@section('title', 'Koneksi Toko')
@section('subtitle', 'Hubungkan dan kelola akun toko Shopee & TikTok Shop Anda')

@section('content')
    <div class="space-y-6">
        {{-- Pengantar alur OAuth --}}
        <section class="card card-pad">
            <div class="flex flex-col gap-5 lg:flex-row lg:items-center lg:justify-between">
                <div class="max-w-3xl">
                    <div class="flex items-center gap-2">
                        <x-ui.badge tone="forest" icon="shield-check">Koneksi aman</x-ui.badge>
                        <x-ui.badge tone="neutral" icon="clock">Berlaku 10 menit</x-ui.badge>
                    </div>
                    <h2 class="mt-3 text-lg font-bold tracking-tight text-ink-900">Hubungkan toko dengan aman</h2>
                    <p class="mt-1.5 text-sm leading-relaxed text-ink-500">
                        Koneksi hanya dibuat setelah Anda menyetujui akses di halaman resmi marketplace. Data akses disimpan terenkripsi di server dan tidak pernah ditampilkan di browser.
                    </p>
                </div>
                <ol class="flex shrink-0 flex-col gap-2 text-sm sm:flex-row lg:flex-col xl:flex-row">
                    <li class="flex items-center gap-2 rounded-xl border border-ink-200/70 bg-white px-3 py-2 text-xs font-semibold text-ink-700">
                        <span class="flex h-5 w-5 items-center justify-center rounded-full bg-forest-900 text-[10px] font-bold text-zest-300">1</span>
                        Setujui akses di marketplace
                    </li>
                    <li class="flex items-center gap-2 rounded-xl border border-ink-200/70 bg-white px-3 py-2 text-xs font-semibold text-ink-700">
                        <span class="flex h-5 w-5 items-center justify-center rounded-full bg-forest-900 text-[10px] font-bold text-zest-300">2</span>
                        Verifikasi koneksi
                    </li>
                    <li class="flex items-center gap-2 rounded-xl border border-ink-200/70 bg-white px-3 py-2 text-xs font-semibold text-ink-700">
                        <span class="flex h-5 w-5 items-center justify-center rounded-full bg-forest-900 text-[10px] font-bold text-zest-300">3</span>
                        Toko siap digunakan
                    </li>
                </ol>
            </div>
        </section>

        {{-- Kartu marketplace --}}
        <section class="space-y-4" aria-label="Marketplace">
            @foreach ($cards as $card)
                @php
                    $code = $card['code'];
                    $isShopee = $code === 'shopee';
                    $tile = $isShopee
                        ? 'bg-orange-50 text-orange-600 ring-orange-600/10'
                        : 'bg-ink-900 text-zest-300 ring-ink-900/10';
                    $icon = $isShopee ? 'shopping-bag' : 'zap';
                    $apiLabel = $isShopee ? 'Terhubung langsung ke Shopee' : 'Terhubung langsung ke TikTok Shop';
                @endphp

                <article class="card overflow-hidden">
                    <div class="border-b border-ink-200/70 p-5 sm:p-6">
                        <div class="flex flex-col gap-5 xl:flex-row xl:items-start xl:justify-between">
                            <div class="flex min-w-0 items-start gap-3.5">
                                <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl ring-1 ring-inset {{ $tile }}">
                                    <i data-lucide="{{ $icon }}" class="h-6 w-6" aria-hidden="true"></i>
                                </span>
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <h3 class="text-base font-bold tracking-tight text-ink-900">{{ $card['label'] }}</h3>
                                        @if ($card['ready'])
                                            <x-ui.badge tone="success" icon="circle-check">Siap</x-ui.badge>
                                        @else
                                            <x-ui.badge tone="warning" icon="triangle-alert">Belum dikonfigurasi</x-ui.badge>
                                        @endif
                                        @if ($card['mock_enabled'])
                                            <x-ui.badge tone="mock" icon="flask-conical">Mode simulasi aktif</x-ui.badge>
                                        @else
                                            <x-ui.badge tone="neutral" icon="circle-slash">Mode simulasi nonaktif</x-ui.badge>
                                        @endif
                                    </div>
                                    <p class="mt-1 text-[11px] text-ink-500">{{ $apiLabel }}</p>
                                    <p class="mt-2 max-w-2xl text-sm leading-relaxed text-ink-500">
                                        @if ($isShopee)
                                            Mendukung akun toko maupun akun utama dengan beberapa toko dalam satu koneksi. Nama dan detail toko diambil otomatis dari Shopee.
                                        @else
                                            Setujui akses dari akun penjual, lalu toko yang Anda hubungkan akan diambil otomatis dari TikTok Shop.
                                        @endif
                                    </p>
                                    @if (! $card['ready'])
                                        <div class="mt-3 rounded-xl border border-amber-200/70 bg-amber-50/70 px-3.5 py-3 text-xs leading-relaxed text-amber-900">
                                            <p class="font-semibold">Koneksi nyata belum bisa dimulai. Lengkapi variabel berikut di <span class="mono">.env</span>:</p>
                                            <div class="mt-1.5 flex flex-wrap gap-1.5">
                                                @foreach ($card['missing'] as $missingVar)
                                                    <span class="mono rounded-md bg-white px-1.5 py-0.5 text-[11px] font-medium text-amber-900 ring-1 ring-inset ring-amber-600/15">{{ $missingVar }}</span>
                                                @endforeach
                                            </div>
                                        </div>
                                    @endif
                                </div>
                            </div>

                            <div class="flex shrink-0 flex-col gap-2 sm:flex-row xl:flex-col 2xl:flex-row">
                                @if ($card['ready'] && $card['marketplace']?->is_active)
                                    <a href="{{ route('integrations.connect', $code) }}" class="btn btn-primary btn-sm">
                                        <i data-lucide="link-2" class="h-4 w-4" aria-hidden="true"></i>
                                        Hubungkan Toko
                                    </a>
                                @else
                                    <a href="{{ route('settings.index') }}#integrasi" class="btn btn-secondary btn-sm">
                                        <i data-lucide="wrench" class="h-4 w-4" aria-hidden="true"></i>
                                        Atur Koneksi
                                    </a>
                                @endif

                                @if ($card['mock_enabled'])
                                    <a href="{{ route('integrations.connect', ['marketplace' => $code, 'mock' => 1]) }}" class="btn btn-secondary btn-sm">
                                        <i data-lucide="flask-conical" class="h-4 w-4" aria-hidden="true"></i>
                                        Mode simulasi
                                    </a>
                                @endif
                            </div>
                        </div>
                    </div>

                    {{-- Daftar koneksi milik marketplace ini --}}
                    @if ($card['connections']->isEmpty())
                        <div class="flex flex-col items-center gap-2 px-5 py-8 text-center sm:px-6">
                            <span class="flex h-11 w-11 items-center justify-center rounded-2xl bg-ink-100 text-ink-500">
                                <i data-lucide="plug-zap" class="h-5 w-5" aria-hidden="true"></i>
                            </span>
                            <p class="text-sm font-semibold text-ink-800">Belum ada koneksi {{ $card['label'] }}</p>
                            <p class="max-w-md text-xs leading-relaxed text-ink-500">
                                @if ($card['ready'])
                                    Klik <span class="font-semibold">Hubungkan Toko</span> untuk membuka halaman izin resmi {{ $card['label'] }}.
                                @else
                                    Lengkapi pengaturan koneksi terlebih dahulu, atau gunakan <span class="font-semibold">Mode simulasi</span> untuk mencoba alurnya tanpa akun asli.
                                @endif
                            </p>
                        </div>
                    @else
                        <ul class="divide-y divide-ink-100">
                            @foreach ($card['connections'] as $connection)
                                <li id="koneksi-{{ $connection->id }}" class="scroll-mt-24 px-5 py-4 sm:px-6">
                                    <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
                                        <div class="min-w-0 flex-1">
                                            <div class="flex flex-wrap items-center gap-2">
                                                <h4 class="text-sm font-bold text-ink-900">{{ $connection->name }}</h4>
                                                @if ($connection->is_mock)
                                                    <x-ui.badge tone="mock" icon="flask-conical">Simulasi &middot; bukan koneksi nyata</x-ui.badge>
                                                @else
                                                    <x-ui.badge tone="forest" icon="shield-check">Nyata</x-ui.badge>
                                                @endif
                                                <x-ui.status-badge :status="$connection->status" />
                                                <x-ui.status-badge :status="$connection->tokenStatus()" />
                                            </div>

                                            <dl class="mt-3 grid gap-x-6 gap-y-2 text-xs sm:grid-cols-2 xl:grid-cols-4">
                                                <div class="min-w-0">
                                                    <dt class="text-ink-500">Tipe akun</dt>
                                                    <dd class="mt-0.5 truncate font-semibold text-ink-800">{{ $connection->accountTypeLabel() }}</dd>
                                                </div>
                                                <div class="min-w-0">
                                                    <dt class="text-ink-500">Toko aktif</dt>
                                                    <dd class="mt-0.5 font-semibold text-ink-800">{{ $connection->active_shops_count }} toko</dd>
                                                </div>
                                                <div class="min-w-0">
                                                    <dt class="text-ink-500">Akses berlaku hingga</dt>
                                                    <dd class="mt-0.5 font-semibold text-ink-800">
                                                        @if ($connection->tokenExpiresAt())
                                                            <x-ui.datetime :value="$connection->tokenExpiresAt()" />
                                                            <span class="font-normal text-ink-500">(<x-ui.datetime :value="$connection->tokenExpiresAt()" relative />)</span>
                                                        @else
                                                            <span class="font-normal text-ink-400">&mdash;</span>
                                                        @endif
                                                    </dd>
                                                </div>
                                                <div class="min-w-0">
                                                    <dt class="text-ink-500">Terakhir diperbarui</dt>
                                                    <dd class="mt-0.5 font-semibold text-ink-800">
                                                        <x-ui.datetime :value="$connection->last_synced_at" relative fallback="Belum pernah" />
                                                    </dd>
                                                </div>
                                            </dl>

                                            @if ($connection->last_error)
                                                <p class="mt-3 flex items-start gap-2 rounded-xl border border-amber-200/70 bg-amber-50/70 px-3 py-2.5 text-xs leading-relaxed text-amber-900">
                                                    <i data-lucide="triangle-alert" class="mt-0.5 h-4 w-4 shrink-0" aria-hidden="true"></i>
                                                    <span>{{ $connection->last_error }}</span>
                                                </p>
                                            @endif
                                        </div>

                                        <div class="flex shrink-0 flex-wrap items-center gap-2 lg:justify-end">
                                            <a href="{{ route('shops.index', ['marketplace' => $code, 'type' => $connection->is_mock ? 'mock' : 'live']) }}" class="btn btn-ghost btn-sm">
                                                <i data-lucide="store" class="h-4 w-4" aria-hidden="true"></i>
                                                Lihat toko
                                            </a>
                                            <button
                                                type="button"
                                                class="btn btn-secondary btn-sm"
                                                data-api-action
                                                data-url="{{ route('api.integrations.refresh', $code) }}"
                                                data-method="POST"
                                                data-body='@json(['connection_id' => $connection->id])'
                                                data-loading-text="Menjadwalkan..."
                                                data-success-message="Permintaan pembaruan akses {{ $card['label'] }} dijadwalkan."
                                                data-reload="1"
                                            >
                                                <i data-lucide="refresh-cw" class="h-4 w-4" aria-hidden="true"></i>
                                                <span class="btn-label">Perbarui Akses</span>
                                            </button>
                                            <a href="{{ route('integrations.connect', $connection->is_mock ? ['marketplace' => $code, 'mock' => 1] : ['marketplace' => $code]) }}" class="btn btn-secondary btn-sm">
                                                <i data-lucide="rotate-cw" class="h-4 w-4" aria-hidden="true"></i>
                                                Hubungkan ulang
                                            </a>
                                        </div>
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </article>
            @endforeach
        </section>

        <section class="grid gap-4 xl:grid-cols-5">
            {{-- Masalah terbaru --}}
            <div class="card xl:col-span-3">
                <div class="flex items-center justify-between gap-2 border-b border-ink-200/70 px-5 py-4 sm:px-6">
                    <div>
                        <h2 class="section-title">Masalah terbaru</h2>
                        <p class="section-subtitle">Koneksi atau pembaruan data yang gagal atau perlu perhatian.</p>
                    </div>
                    <a href="{{ route('logs.index', ['status' => 'error']) }}" class="btn btn-ghost btn-sm">
                        Lihat semua <i data-lucide="arrow-right" class="h-3.5 w-3.5" aria-hidden="true"></i>
                    </a>
                </div>
                @if ($recentIssues->isEmpty())
                    <x-ui.empty icon="shield-check" title="Tidak ada masalah terbaru" description="Semua proses koneksi dan pembaruan data terakhir berjalan lancar." class="py-10" />
                @else
                    <ul class="divide-y divide-ink-100">
                        @foreach ($recentIssues as $issue)
                            <li class="flex items-start gap-3 px-5 py-3.5 sm:px-6">
                                <span class="mt-0.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-lg {{ $issue->status === 'error' ? 'bg-red-50 text-red-700' : 'bg-amber-50 text-amber-700' }}">
                                    <i data-lucide="{{ $issue->status === 'error' ? 'circle-alert' : 'triangle-alert' }}" class="h-4 w-4" aria-hidden="true"></i>
                                </span>
                                <div class="min-w-0 flex-1">
                                    <p class="text-sm leading-relaxed text-ink-800">{{ $issue->message }}</p>
                                    <p class="mt-1 text-[11px] text-ink-500">
                                        {{ $issue->typeLabel() }}
                                        &middot; <x-ui.datetime :value="$issue->created_at" relative />
                                    </p>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>

            {{-- Catatan operasional --}}
            <div class="card xl:col-span-2">
                <div class="border-b border-ink-200/70 px-5 py-4 sm:px-6">
                    <h2 class="section-title">Yang perlu diketahui</h2>
                    <p class="section-subtitle">Hal penting yang perlu Anda ketahui tentang koneksi toko.</p>
                </div>
                <ul class="space-y-3.5 p-5 text-[13px] leading-relaxed text-ink-600 sm:p-6">
                    <li class="flex items-start gap-2.5">
                        <i data-lucide="timer" class="mt-0.5 h-4 w-4 shrink-0 text-forest-600" aria-hidden="true"></i>
                        <span><span class="font-semibold text-ink-800">Pembaruan data berjalan otomatis.</span> Data pesanan, produk, dan stok diperbarui di latar belakang, dan akses toko diperpanjang sebelum masa berlakunya habis.</span>
                    </li>
                    <li class="flex items-start gap-2.5">
                        <i data-lucide="unlink" class="mt-0.5 h-4 w-4 shrink-0 text-forest-600" aria-hidden="true"></i>
                        <span><span class="font-semibold text-ink-800">Memutus koneksi hanya berlaku di aplikasi ini.</span> Toko ditandai terputus dan data aksesnya dihapus. Izin di marketplace tidak dicabut otomatis, sehingga Anda tetap dapat memutusnya dari pengaturan marketplace.</span>
                    </li>
                    <li class="flex items-start gap-2.5">
                        <i data-lucide="flask-conical" class="mt-0.5 h-4 w-4 shrink-0 text-violet-600" aria-hidden="true"></i>
                        <span><span class="font-semibold text-ink-800">Mode simulasi hanya untuk pengujian.</span> Toko simulasi tidak terhubung ke akun Shopee atau TikTok Shop asli dan datanya tidak dihitung sebagai penjualan.</span>
                    </li>
                    <li class="flex items-start gap-2.5">
                        <i data-lucide="store" class="mt-0.5 h-4 w-4 shrink-0 text-forest-600" aria-hidden="true"></i>
                        <span><span class="font-semibold text-ink-800">Satu toko hanya dapat terhubung ke satu akun.</span> Toko yang masih aktif di akun lain tidak dapat dihubungkan; toko yang sudah terputus dapat dihubungkan kembali.</span>
                    </li>
                </ul>
            </div>
        </section>
    </div>
@endsection
