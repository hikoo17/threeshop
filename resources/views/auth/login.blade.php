@extends('layouts.guest')

@section('title', 'Masuk')

@section('content')
    <div>
        <h1 class="text-2xl font-extrabold tracking-tight text-ink-900 sm:text-[28px]">Masuk ke akun Anda</h1>
        <p class="mt-2 text-sm leading-relaxed text-ink-500">Kelola semua toko Shopee dan TikTok Shop Anda dari satu tempat.</p>
    </div>

    @if (session('status'))
        <x-ui.alert tone="info" class="mt-6">{{ session('status') }}</x-ui.alert>
    @endif

    @if (session('error'))
        <x-ui.alert tone="error" class="mt-6">{{ session('error') }}</x-ui.alert>
    @endif

    <form method="POST" action="{{ route('login.store') }}" class="mt-7 space-y-5" novalidate>
        @csrf

        <div>
            <label for="email" class="label">Email</label>
            <div class="relative">
                <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5 text-ink-400">
                    <i data-lucide="inbox" class="h-[18px] w-[18px]" aria-hidden="true"></i>
                </span>
                <input
                    id="email"
                    name="email"
                    type="email"
                    value="{{ old('email') }}"
                    required
                    autofocus
                    autocomplete="username"
                    placeholder="nama@perusahaan.com"
                    class="input pl-10 @error('email') input-error @enderror"
                >
            </div>
            @error('email')
                <p class="form-error"><i data-lucide="circle-alert" class="mt-px h-3.5 w-3.5 shrink-0" aria-hidden="true"></i>{{ $message }}</p>
            @enderror
        </div>

        <div x-data="{ visible: false }">
            <div class="flex items-center justify-between">
                <label for="password" class="label">Password</label>
            </div>
            <div class="relative">
                <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5 text-ink-400">
                    <i data-lucide="lock-keyhole" class="h-[18px] w-[18px]" aria-hidden="true"></i>
                </span>
                <input
                    id="password"
                    name="password"
                    type="password"
                    x-bind:type="visible ? 'text' : 'password'"
                    required
                    autocomplete="current-password"
                    placeholder="Masukkan password Anda"
                    class="input pl-10 pr-11 @error('password') input-error @enderror"
                >
                <button
                    type="button"
                    class="absolute inset-y-0 right-0 flex items-center px-3.5 text-ink-400 transition hover:text-ink-700"
                    @click="visible = !visible"
                    :aria-label="visible ? 'Sembunyikan password' : 'Tampilkan password'"
                    :aria-pressed="visible"
                >
                    <i data-lucide="eye" class="h-[18px] w-[18px]" x-show="!visible" aria-hidden="true"></i>
                    <i data-lucide="eye-off" class="h-[18px] w-[18px]" x-show="visible" x-cloak aria-hidden="true"></i>
                </button>
            </div>
            @error('password')
                <p class="form-error"><i data-lucide="circle-alert" class="mt-px h-3.5 w-3.5 shrink-0" aria-hidden="true"></i>{{ $message }}</p>
            @enderror
        </div>

        <div class="flex items-center justify-between">
            <label for="remember" class="inline-flex cursor-pointer items-center gap-2.5 text-sm text-ink-600">
                <input id="remember" name="remember" type="checkbox" value="1" class="checkbox" @checked(old('remember'))>
                Ingat saya di perangkat ini
            </label>
        </div>

        <button type="submit" class="btn btn-primary btn-lg w-full">
            <i data-lucide="arrow-right" class="h-4 w-4" aria-hidden="true"></i>
            <span class="btn-label">Masuk ke Dashboard</span>
        </button>
    </form>

    <p class="mt-7 text-center text-sm text-ink-500">
        Belum punya akun?
        <a href="{{ route('register') }}" class="link">Daftar gratis</a>
    </p>

    @if (app()->environment('local'))
        <div class="mt-8 rounded-2xl border border-dashed border-forest-300 bg-forest-50/70 p-4">
            <div class="flex items-start gap-3">
                <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-white text-forest-700 ring-1 ring-inset ring-forest-600/10">
                    <i data-lucide="flask-conical" class="h-[18px] w-[18px]" aria-hidden="true"></i>
                </span>
                <div class="min-w-0 text-xs leading-relaxed text-forest-900/80">
                    <p class="text-[13px] font-semibold text-forest-900">Akun demo lokal</p>
                    <p class="mt-1">Email <code class="mono rounded bg-white px-1.5 py-0.5 text-forest-900">demo@tutax.test</code> &middot; password <code class="mono rounded bg-white px-1.5 py-0.5 text-forest-900">password</code></p>
                    <p class="mt-1 text-forest-900/60">Tersedia setelah menjalankan <code class="mono">php artisan migrate --seed</code>. Hanya ada di environment lokal.</p>
                </div>
            </div>
        </div>
    @endif
@endsection
