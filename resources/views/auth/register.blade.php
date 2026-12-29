@extends('layouts.guest')

@section('title', 'Daftar')

@section('content')
    <div>
        <h1 class="text-2xl font-extrabold tracking-tight text-ink-900 sm:text-[28px]">Buat akun Tutax Solutions</h1>
        <p class="mt-2 text-sm leading-relaxed text-ink-500">Gratis untuk mulai. Hubungkan toko Shopee dan TikTok Shop Anda setelah akun dibuat.</p>
    </div>

    <form method="POST" action="{{ route('register.store') }}" class="mt-7 space-y-5" novalidate>
        @csrf

        <div>
            <label for="name" class="label">Nama lengkap</label>
            <div class="relative">
                <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5 text-ink-400">
                    <i data-lucide="user" class="h-[18px] w-[18px]" aria-hidden="true"></i>
                </span>
                <input
                    id="name"
                    name="name"
                    type="text"
                    value="{{ old('name') }}"
                    required
                    autofocus
                    autocomplete="name"
                    placeholder="Nama Anda"
                    class="input pl-10 @error('name') input-error @enderror"
                >
            </div>
            @error('name')
                <p class="form-error"><i data-lucide="circle-alert" class="mt-px h-3.5 w-3.5 shrink-0" aria-hidden="true"></i>{{ $message }}</p>
            @enderror
        </div>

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
                    autocomplete="email"
                    placeholder="nama@perusahaan.com"
                    class="input pl-10 @error('email') input-error @enderror"
                >
            </div>
            @error('email')
                <p class="form-error"><i data-lucide="circle-alert" class="mt-px h-3.5 w-3.5 shrink-0" aria-hidden="true"></i>{{ $message }}</p>
            @enderror
        </div>

        <div class="grid gap-5 sm:grid-cols-2">
            <div>
                <label for="password" class="label">Password</label>
                <div class="relative">
                    <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5 text-ink-400">
                        <i data-lucide="lock-keyhole" class="h-[18px] w-[18px]" aria-hidden="true"></i>
                    </span>
                    <input
                        id="password"
                        name="password"
                        type="password"
                        required
                        autocomplete="new-password"
                        placeholder="Min. 8 karakter"
                        class="input pl-10 @error('password') input-error @enderror"
                    >
                </div>
                @error('password')
                    <p class="form-error"><i data-lucide="circle-alert" class="mt-px h-3.5 w-3.5 shrink-0" aria-hidden="true"></i>{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="password_confirmation" class="label">Ulangi password</label>
                <div class="relative">
                    <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5 text-ink-400">
                        <i data-lucide="shield-check" class="h-[18px] w-[18px]" aria-hidden="true"></i>
                    </span>
                    <input
                        id="password_confirmation"
                        name="password_confirmation"
                        type="password"
                        required
                        autocomplete="new-password"
                        placeholder="Ketik ulang password"
                        class="input pl-10"
                    >
                </div>
            </div>
        </div>
        <p class="form-hint -mt-2">Gunakan minimal 8 karakter dengan kombinasi huruf dan angka.</p>

        <button type="submit" class="btn btn-primary btn-lg w-full">
            <i data-lucide="sparkles" class="h-4 w-4" aria-hidden="true"></i>
            <span class="btn-label">Buat Akun</span>
        </button>
    </form>

    <p class="mt-7 text-center text-sm text-ink-500">
        Sudah punya akun?
        <a href="{{ route('login') }}" class="link">Masuk di sini</a>
    </p>
@endsection
