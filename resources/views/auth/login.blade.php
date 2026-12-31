@extends('layouts.guest')

@section('title', 'Masuk')

@section('content')
    <div class="text-center">
        <h1 class="text-[26px] font-extrabold tracking-tight text-ink-900">Selamat Datang</h1>
        <p class="mt-1.5 text-sm text-ink-500">Masuk untuk mengelola toko Anda.</p>
    </div>

    @if (session('status'))
        <x-ui.alert tone="info" class="mt-6">{{ session('status') }}</x-ui.alert>
    @endif

    @if (session('error'))
        <x-ui.alert tone="error" class="mt-6">{{ session('error') }}</x-ui.alert>
    @endif

    <form
        method="POST"
        action="{{ route('login.store') }}"
        class="mt-7 space-y-4"
        novalidate
        x-data="{ submitting: false }"
        @submit="submitting = true"
    >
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
            <label for="password" class="label">Kata sandi</label>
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
                    placeholder="Kata sandi"
                    class="input pl-10 pr-11 @error('password') input-error @enderror"
                >
                <button
                    type="button"
                    class="absolute inset-y-0 right-0 flex items-center px-3.5 text-ink-400 transition hover:text-ink-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-forest-400"
                    @click="visible = !visible"
                    :aria-label="visible ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi'"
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

        <div class="flex items-center justify-between pt-0.5">
            <label for="remember" class="inline-flex cursor-pointer items-center gap-2.5 text-xs text-ink-600">
                <input id="remember" name="remember" type="checkbox" value="1" class="checkbox" @checked(old('remember'))>
                Ingat saya
            </label>
        </div>

        <button
            type="submit"
            class="btn btn-primary btn-lg w-full !py-2.5 !text-sm"
            :disabled="submitting"
            :class="{ 'is-loading': submitting }"
        >
            <span x-show="!submitting" class="inline-flex items-center gap-2">
                Masuk ke Dashboard
                <i data-lucide="arrow-right" class="h-4 w-4" aria-hidden="true"></i>
            </span>
            <span x-show="submitting" x-cloak class="inline-flex items-center gap-2">
                <span class="spinner" aria-hidden="true"></span>
                Memproses...
            </span>
        </button>
    </form>

    <div class="my-6 h-px bg-ink-100" aria-hidden="true"></div>

    <div class="text-center">
        <p class="text-xs font-semibold text-ink-600">Tutax Solutions Commerce</p>
        <p class="mt-1 text-[10px] text-ink-400">&copy; 2026 All rights reserved.</p>
    </div>
@endsection
