@extends('layouts.guest')

@section('title', 'Masuk')

@section('content')
    <div class="text-center">
        <div class="inline-flex items-center gap-1.5 rounded-full border border-forest-200/80 bg-forest-50/80 px-3 py-1 text-[11px] font-semibold text-forest-700">
            <span class="h-1.5 w-1.5 rounded-full bg-forest-500" aria-hidden="true"></span>
            Shopee &amp; TikTok Shop
        </div>

        <h1 class="mt-3.5 text-[24px] font-extrabold leading-tight tracking-tight text-ink-900 sm:text-[26px]">
            Masuk ke akun Anda
        </h1>
        <p class="mt-1.5 text-sm leading-relaxed text-ink-500">
            Kelola semua toko dari satu dashboard terpusat.
        </p>
    </div>

    <form method="POST" action="{{ route('login.store') }}" class="mt-6 space-y-4" novalidate>
        @csrf

        <div>
            <label for="email" class="label mb-1.5 block">Email</label>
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
                    class="input h-11 pl-10 @error('email') input-error @enderror"
                >
            </div>
            @error('email')
                <p class="form-error mt-1.5 flex items-center gap-1.5">
                    <i data-lucide="circle-alert" class="h-3.5 w-3.5 shrink-0" aria-hidden="true"></i>
                    <span>{{ $message }}</span>
                </p>
            @enderror
        </div>

        <div x-data="{ visible: false }">
            <div class="mb-1.5 flex items-center justify-between">
                <label for="password" class="label">Password</label>
                @if (Route::has('password.request'))
                    <a href="{{ route('password.request') }}" class="text-xs font-medium text-forest-700 transition hover:text-forest-800 hover:underline">
                        Lupa password?
                    </a>
                @endif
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
                    class="input h-11 pl-10 pr-11 @error('password') input-error @enderror"
                >
                <button
                    type="button"
                    class="absolute inset-y-0 right-0 flex items-center px-3.5 text-ink-400 transition hover:text-ink-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-forest-400/60 rounded-r-xl"
                    @click="visible = !visible"
                    :aria-label="visible ? 'Sembunyikan password' : 'Tampilkan password'"
                    :aria-pressed="visible"
                >
                    <i data-lucide="eye" class="h-[18px] w-[18px]" x-show="!visible" aria-hidden="true"></i>
                    <i data-lucide="eye-off" class="h-[18px] w-[18px]" x-show="visible" x-cloak aria-hidden="true"></i>
                </button>
            </div>
            @error('password')
                <p class="form-error mt-1.5 flex items-center gap-1.5">
                    <i data-lucide="circle-alert" class="h-3.5 w-3.5 shrink-0" aria-hidden="true"></i>
                    <span>{{ $message }}</span>
                </p>
            @enderror
        </div>

        <div class="pt-0.5">
            <label for="remember" class="inline-flex cursor-pointer items-center gap-2.5 text-sm text-ink-600 select-none">
                <input id="remember" name="remember" type="checkbox" value="1" class="checkbox" @checked(old('remember'))>
                <span>Ingat saya di perangkat ini</span>
            </label>
        </div>

        <button type="submit" class="btn btn-primary btn-lg mt-2 w-full justify-center gap-2">
            <span class="btn-label">Masuk ke Dashboard</span>
            <i data-lucide="arrow-right" class="h-4 w-4" aria-hidden="true"></i>
        </button>
    </form>

    <div class="mt-6 border-t border-ink-100 pt-5 text-center">
        <p class="text-sm text-ink-500">
            Belum punya akun?
            <a href="{{ route('register') }}" class="link font-semibold">Daftar gratis</a>
        </p>
    </div>
@endsection
