@extends('layouts.app')

@section('title', 'Pengaturan')
@section('subtitle', 'Profil, keamanan akun, dan pengaturan toko')

@section('content')
    <div class="space-y-5">
        @if ($errors->any())
            <x-ui.alert tone="error">
                <p class="font-semibold">Periksa kembali data yang Anda kirim.</p>
                <ul class="mt-1 list-inside list-disc space-y-0.5 text-[13px]">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </x-ui.alert>
        @endif

        <div class="grid gap-5 xl:grid-cols-3">
            <div class="space-y-5 xl:col-span-2">
                {{-- Profil --}}
                <section class="card">
                    <div class="border-b border-ink-200/70 px-5 py-4 sm:px-6">
                        <h2 class="section-title">Profil akun</h2>
                        <p class="section-subtitle">Nama dan email yang dipakai untuk masuk ke Tutax Commerce.</p>
                    </div>
                    <form method="POST" action="{{ route('settings.profile.update') }}" class="space-y-5 p-5 sm:p-6">
                        @csrf
                        @method('PUT')

                        <div class="grid gap-5 sm:grid-cols-2">
                            <div>
                                <label for="name" class="label">Nama lengkap</label>
                                <input id="name" name="name" type="text" value="{{ old('name', $user->name) }}" required autocomplete="name" class="input @error('name') input-error @enderror">
                                @error('name')
                                    <p class="form-error"><i data-lucide="circle-alert" class="mt-px h-3.5 w-3.5 shrink-0" aria-hidden="true"></i>{{ $message }}</p>
                                @enderror
                            </div>
                            <div>
                                <label for="email" class="label">Email</label>
                                <input id="email" name="email" type="email" value="{{ old('email', $user->email) }}" required autocomplete="email" class="input @error('email') input-error @enderror">
                                @error('email')
                                    <p class="form-error"><i data-lucide="circle-alert" class="mt-px h-3.5 w-3.5 shrink-0" aria-hidden="true"></i>{{ $message }}</p>
                                @enderror
                            </div>
                        </div>

                        <div class="flex items-center justify-end">
                            <button type="submit" class="btn btn-primary">
                                <i data-lucide="check" class="h-4 w-4" aria-hidden="true"></i>
                                <span class="btn-label">Simpan profil</span>
                            </button>
                        </div>
                    </form>
                </section>

                {{-- Password --}}
                <section class="card">
                    <div class="border-b border-ink-200/70 px-5 py-4 sm:px-6">
                        <h2 class="section-title">Ubah password</h2>
                        <p class="section-subtitle">Gunakan minimal 8 karakter dengan kombinasi huruf dan angka.</p>
                    </div>
                    <form method="POST" action="{{ route('settings.password.update') }}" class="space-y-5 p-5 sm:p-6">
                        @csrf
                        @method('PUT')

                        <div>
                            <label for="current_password" class="label">Password saat ini</label>
                            <input id="current_password" name="current_password" type="password" required autocomplete="current-password" class="input @error('current_password') input-error @enderror">
                            @error('current_password')
                                <p class="form-error"><i data-lucide="circle-alert" class="mt-px h-3.5 w-3.5 shrink-0" aria-hidden="true"></i>{{ $message }}</p>
                            @enderror
                        </div>

                        <div class="grid gap-5 sm:grid-cols-2">
                            <div>
                                <label for="password" class="label">Password baru</label>
                                <input id="password" name="password" type="password" required autocomplete="new-password" class="input @error('password') input-error @enderror">
                                @error('password')
                                    <p class="form-error"><i data-lucide="circle-alert" class="mt-px h-3.5 w-3.5 shrink-0" aria-hidden="true"></i>{{ $message }}</p>
                                @enderror
                            </div>
                            <div>
                                <label for="password_confirmation" class="label">Ulangi password baru</label>
                                <input id="password_confirmation" name="password_confirmation" type="password" required autocomplete="new-password" class="input">
                            </div>
                        </div>

                        <div class="flex items-center justify-end">
                            <button type="submit" class="btn btn-primary">
                                <i data-lucide="lock-keyhole" class="h-4 w-4" aria-hidden="true"></i>
                                <span class="btn-label">Perbarui password</span>
                            </button>
                        </div>
                    </form>
                </section>
                {{-- Inventory threshold --}}
                <section class="card scroll-mt-24" id="inventory-settings">
                    <div class="border-b border-ink-200/70 px-5 py-4 sm:px-6">
                        <h2 class="section-title">Ambang stok menipis</h2>
                        <p class="section-subtitle">Varian dengan stok asli 1 sampai nilai ini ditandai <span class="font-semibold">Stok Menipis</span>. Stok asli 0 ditandai <span class="font-semibold">Pre-Order</span> bila stok PO tersedia, atau <span class="font-semibold">Stok Habis</span> bila stok PO juga 0.</p>
                    </div>
                    <form method="POST" action="{{ route('settings.inventory.update') }}" class="space-y-5 p-5 sm:p-6">
                        @csrf
                        @method('PUT')

                        <div class="max-w-xs">
                            <label for="low_stock_threshold" class="label">Ambang stok menipis (unit)</label>
                            <input id="low_stock_threshold" name="low_stock_threshold" type="number" min="1" max="100000" step="1" value="{{ old('low_stock_threshold', $lowStockThreshold) }}" required class="input @error('low_stock_threshold') input-error @enderror">
                            @error('low_stock_threshold')
                                <p class="form-error"><i data-lucide="circle-alert" class="mt-px h-3.5 w-3.5 shrink-0" aria-hidden="true"></i>{{ $message }}</p>
                            @enderror
                            <p class="mt-1.5 text-[11px] leading-relaxed text-ink-500">Berlaku untuk dashboard, Inventory, Products, dan Analytics milik akun Anda.</p>
                        </div>

                        <div class="flex items-center justify-end">
                            <button type="submit" class="btn btn-primary">
                                <i data-lucide="warehouse" class="h-4 w-4" aria-hidden="true"></i>
                                <span class="btn-label">Simpan ambang</span>
                            </button>
                        </div>
                    </form>
                </section>
            </div>

            <div class="space-y-5">
                {{-- Runtime --}}
                <section class="card">
                    <div class="border-b border-ink-200/70 px-5 py-4">
                        <h2 class="section-title">Informasi sistem</h2>
                        <p class="section-subtitle">Nilai aktif dari pengaturan server.</p>
                    </div>
                    <dl class="divide-y divide-ink-100 px-5 text-sm">
                        <div class="flex items-center justify-between gap-3 py-3">
                            <dt class="text-ink-500">Lingkungan aplikasi</dt>
                            <dd><x-ui.badge :tone="$runtime['app_env'] === 'production' ? 'forest' : 'info'">{{ $runtime['app_env'] === 'production' ? 'Produksi' : ($runtime['app_env'] === 'local' ? 'Lokal' : $runtime['app_env']) }}</x-ui.badge></dd>
                        </div>
                        <div class="flex items-center justify-between gap-3 py-3">
                            <dt class="text-ink-500">Koneksi antrean</dt>
                            <dd class="text-right text-xs font-semibold text-ink-900">{{ $runtime['queue_connection'] }}</dd>
                        </div>
                        <div class="flex items-center justify-between gap-3 py-3">
                            <dt class="text-ink-500">Penyimpanan sementara</dt>
                            <dd class="text-right text-xs font-semibold text-ink-900">{{ $runtime['cache_store'] }}</dd>
                        </div>
                        <div class="flex items-center justify-between gap-3 py-3">
                            <dt class="text-ink-500">Penyimpanan sesi</dt>
                            <dd class="text-right text-xs font-semibold text-ink-900">{{ $runtime['session_driver'] }}</dd>
                        </div>
                        <div class="flex items-center justify-between gap-3 py-3">
                            <dt class="text-ink-500">Bahasa / zona waktu</dt>
                            <dd class="text-right text-xs font-semibold text-ink-900">{{ $runtime['locale'] }} &middot; {{ $runtime['timezone'] }}</dd>
                        </div>
                        <div class="flex items-center justify-between gap-3 py-3">
                            <dt class="text-ink-500">Masa berlaku tautan koneksi</dt>
                            <dd class="text-right text-xs font-semibold text-ink-900">{{ $runtime['state_ttl'] }} menit</dd>
                        </div>
                        <div class="py-3">
                            <dt class="text-ink-500">Alamat aplikasi</dt>
                            <dd class="mono mt-1 break-all text-xs font-semibold text-ink-900">{{ $runtime['app_url'] }}</dd>
                        </div>
                    </dl>
                </section>

                {{-- Keamanan --}}
                <section class="card">
                    <div class="border-b border-ink-200/70 px-5 py-4">
                        <h2 class="section-title">Keamanan koneksi</h2>
                        <p class="section-subtitle">Perlindungan yang selalu aktif.</p>
                    </div>
                    <ul class="space-y-3.5 p-5 text-[13px] leading-relaxed text-ink-600">
                        <li class="flex items-start gap-2.5">
                            <i data-lucide="shield-check" class="mt-0.5 h-4 w-4 shrink-0 text-forest-600" aria-hidden="true"></i>
                            <span>Tautan koneksi hanya dapat digunakan sekali dan berlaku selama {{ $runtime['state_ttl'] }} menit.</span>
                        </li>
                        <li class="flex items-start gap-2.5">
                            <i data-lucide="lock-keyhole" class="mt-0.5 h-4 w-4 shrink-0 text-forest-600" aria-hidden="true"></i>
                            <span>Data akses toko disimpan dalam bentuk terenkripsi di server.</span>
                        </li>
                        <li class="flex items-start gap-2.5">
                            <i data-lucide="key-round" class="mt-0.5 h-4 w-4 shrink-0 text-forest-600" aria-hidden="true"></i>
                            <span>Kunci rahasia aplikasi hanya tersimpan di server dan tidak pernah ditampilkan di halaman ini.</span>
                        </li>
                        <li class="flex items-start gap-2.5">
                            <i data-lucide="flask-conical" class="mt-0.5 h-4 w-4 shrink-0 text-violet-600" aria-hidden="true"></i>
                            <span>Mode simulasi otomatis nonaktif saat aplikasi berjalan di lingkungan produksi.</span>
                        </li>
                    </ul>
                </section>
            </div>
        </div>

        {{-- Integrasi --}}
        <section class="card scroll-mt-24" id="integrasi">
            <div class="border-b border-ink-200/70 px-5 py-4 sm:px-6">
                <h2 class="section-title">Integrasi &amp; Kredensial</h2>
                <p class="section-subtitle">Status pengaturan koneksi marketplace. Nilai rahasia tidak pernah ditampilkan &mdash; hanya nama pengaturan yang belum diisi.</p>
            </div>

            <div class="grid gap-0 divide-y divide-ink-100 xl:grid-cols-2 xl:divide-x xl:divide-y-0">
                @foreach ($integrations as $integration)
                    <div class="p-5 sm:p-6">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div class="flex items-center gap-3">
                                <span class="flex h-10 w-10 items-center justify-center rounded-xl ring-1 ring-inset {{ $integration['code'] === 'shopee' ? 'bg-orange-50 text-orange-600 ring-orange-600/10' : 'bg-ink-900 text-zest-300 ring-ink-900/10' }}">
                                    <i data-lucide="{{ $integration['code'] === 'shopee' ? 'shopping-bag' : 'zap' }}" class="h-5 w-5" aria-hidden="true"></i>
                                </span>
                                <div>
                                    <h3 class="text-sm font-bold text-ink-900">{{ $integration['label'] }}</h3>
                                    <p class="text-[11px] text-ink-500">{{ $integration['code'] === 'shopee' ? 'Koneksi resmi Shopee' : 'Koneksi resmi TikTok Shop' }}</p>
                                </div>
                            </div>
                            <div class="flex flex-wrap items-center gap-1.5">
                                @if ($integration['configured'])
                                    <x-ui.badge tone="success" icon="circle-check">Kredensial lengkap</x-ui.badge>
                                @else
                                    <x-ui.badge tone="warning" icon="triangle-alert">Belum lengkap</x-ui.badge>
                                @endif
                                @if ($integration['mock_enabled'])
                                    <x-ui.badge tone="mock" icon="flask-conical">Mode simulasi aktif</x-ui.badge>
                                @else
                                    <x-ui.badge tone="neutral" icon="circle-slash">Mode simulasi nonaktif</x-ui.badge>
                                @endif
                            </div>
                        </div>

                        <dl class="mt-5 space-y-3 text-[13px]">
                            @if ($integration['environment'])
                                <div class="grid gap-1 sm:grid-cols-[130px_minmax(0,1fr)] sm:gap-3">
                                    <dt class="text-ink-500">Lingkungan</dt>
                                    <dd class="break-all text-xs font-medium text-ink-800">{{ $integration['environment'] === 'production' ? 'Produksi' : ($integration['environment'] === 'sandbox' ? 'Uji coba (sandbox)' : $integration['environment']) }}</dd>
                                </div>
                            @endif
                            <div class="grid gap-1 sm:grid-cols-[130px_minmax(0,1fr)] sm:gap-3">
                                <dt class="text-ink-500">Alamat layanan</dt>
                                <dd class="mono break-all text-xs font-medium text-ink-800">{{ $integration['api_base_url'] ?: '—' }}</dd>
                            </div>
                            <div class="grid gap-1 sm:grid-cols-[130px_minmax(0,1fr)] sm:gap-3">
                                <dt class="text-ink-500">Alamat otorisasi</dt>
                                <dd class="mono break-all text-xs font-medium text-ink-800">{{ $integration['auth_base_url'] ?: '—' }}</dd>
                            </div>
                            @if ($integration['token_base_url'])
                                <div class="grid gap-1 sm:grid-cols-[130px_minmax(0,1fr)] sm:gap-3">
                                    <dt class="text-ink-500">Alamat akses</dt>
                                    <dd class="mono break-all text-xs font-medium text-ink-800">{{ $integration['token_base_url'] }}</dd>
                                </div>
                            @endif
                            <div class="grid gap-1 sm:grid-cols-[130px_minmax(0,1fr)] sm:gap-3">
                                <dt class="text-ink-500">Alamat pengembalian</dt>
                                <dd class="mono break-all text-xs font-medium text-ink-800">{{ $integration['redirect_url'] ?: '—' }}</dd>
                            </div>
                            <div class="grid gap-1 sm:grid-cols-[130px_minmax(0,1fr)] sm:gap-3">
                                <dt class="text-ink-500">Alamat verifikasi</dt>
                                <dd class="mono break-all text-xs font-medium text-ink-800">{{ $integration['callback_route'] }}</dd>
                            </div>
                            @if ($integration['push_callback_url'])
                                <div class="grid gap-1 sm:grid-cols-[130px_minmax(0,1fr)] sm:gap-3">
                                    <dt class="text-ink-500">Callback Push</dt>
                                    <dd class="mono break-all text-xs font-medium text-ink-800">{{ $integration['push_callback_url'] }}</dd>
                                </div>
                            @endif
                            <div class="grid gap-1 sm:grid-cols-[130px_minmax(0,1fr)] sm:gap-3">
                                <dt class="text-ink-500">Perpanjangan akses otomatis</dt>
                                <dd class="text-xs font-medium text-ink-800">{{ $integration['refresh_lead'] >= 60 ? intdiv($integration['refresh_lead'], 60).' jam' : $integration['refresh_lead'].' menit' }} sebelum masa akses habis</dd>
                            </div>
                        </dl>

                        @if (! $integration['configured'])
                            <div class="mt-4 rounded-xl border border-amber-200/70 bg-amber-50/70 px-3.5 py-3 text-xs leading-relaxed text-amber-900">
                                <p class="font-semibold">Pengaturan yang belum diisi:</p>
                                <div class="mt-1.5 flex flex-wrap gap-1.5">
                                    @foreach ($integration['missing'] as $missingVar)
                                        <span class="mono rounded-md bg-white px-1.5 py-0.5 text-[11px] font-medium text-amber-900 ring-1 ring-inset ring-amber-600/15">{{ $missingVar }}</span>
                                    @endforeach
                                </div>
                                <p class="mt-2 text-amber-900/70">Setelah pengaturan diisi, muat ulang konfigurasi aplikasi agar perubahan berlaku.</p>
                            </div>
                        @endif

                        <div class="mt-5 flex flex-wrap items-center gap-2">
                            @if ($integration['configured'])
                                <a href="{{ route('integrations.connect', $integration['code']) }}" class="btn btn-primary btn-sm">
                                    <i data-lucide="link-2" class="h-4 w-4" aria-hidden="true"></i>
                                    Hubungkan Toko
                                </a>
                            @endif
                            @if ($integration['mock_enabled'])
                                <a href="{{ route('integrations.connect', ['marketplace' => $integration['code'], 'mock' => 1]) }}" class="btn btn-secondary btn-sm">
                                    <i data-lucide="flask-conical" class="h-4 w-4" aria-hidden="true"></i>
                                    Mode simulasi
                                </a>
                            @endif
                            @if ($integration['code'] === 'shopee' && $integration['configured'])
                                <form method="POST" action="{{ route('integrations.shopee.push.register') }}" class="inline">
                                    @csrf
                                    <button type="submit" class="btn btn-secondary btn-sm">
                                        <i data-lucide="webhook" class="h-4 w-4" aria-hidden="true"></i>
                                        Daftarkan Callback Push
                                    </button>
                                </form>
                            @endif
                            <a href="{{ route('connections.index') }}" class="btn btn-ghost btn-sm">
                                Kelola koneksi <i data-lucide="arrow-right" class="h-3.5 w-3.5" aria-hidden="true"></i>
                            </a>
                        </div>
                    </div>
                @endforeach
            </div>
        </section>
    </div>
@endsection
