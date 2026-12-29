<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#ffffff">
    <link rel="icon" type="image/png" href="{{ asset('favicon.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}">
    <title>@yield('title', 'Masuk') · {{ config('app.name', 'Tutax Solutions') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-full bg-white">
<div class="grid min-h-screen lg:grid-cols-[minmax(0,0.95fr)_minmax(0,1.05fr)]">
    {{-- Panel brand --}}
    <aside class="relative hidden overflow-hidden border-r border-ink-200/70 bg-forest-50/60 text-ink-900 lg:flex lg:flex-col lg:justify-between lg:p-10 xl:p-14">
        <div class="pointer-events-none absolute inset-0 bg-dots opacity-50" aria-hidden="true"></div>
        <div class="pointer-events-none absolute -right-32 -top-24 h-96 w-96 rounded-full bg-forest-200/40 blur-3xl" aria-hidden="true"></div>
        <div class="pointer-events-none absolute -bottom-28 -left-20 h-96 w-96 rounded-full bg-zest-200/40 blur-3xl" aria-hidden="true"></div>

        <a href="{{ url('/') }}" class="relative flex items-center gap-3 self-start rounded-xl focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-forest-400">
            <img src="{{ asset('images/tutax-logo.png') }}" alt="Tutax" class="h-12 w-auto object-contain">
            <span class="leading-none">
                <span class="block text-base font-extrabold tracking-tight text-forest-800">Tutax Solutions</span>
                <span class="mt-1 block text-[10px] font-semibold uppercase tracking-[0.22em] text-forest-600/70">Commerce</span>
            </span>
        </a>

        <div class="relative max-w-xl">
            <span class="inline-flex items-center gap-2 rounded-full border border-forest-200 bg-white px-3 py-1 text-[11px] font-semibold uppercase tracking-[0.14em] text-forest-700 shadow-xs">
                <span class="h-1.5 w-1.5 rounded-full bg-forest-500"></span>
                Pusat kendali multi-marketplace
            </span>
            <h2 class="mt-6 text-4xl font-extrabold leading-[1.1] tracking-tight text-ink-900 xl:text-[44px]">
                Semua toko Shopee &amp; TikTok Shop dalam
                <span class="text-forest-600">satu dashboard.</span>
            </h2>
            <p class="mt-5 max-w-lg text-[15px] leading-relaxed text-ink-500">
                Hubungkan toko, pantau status koneksi, lalu perbarui data toko tanpa berpindah-pindah Seller Centre.
            </p>

            <ul class="mt-9 space-y-4">
                <li class="flex items-start gap-3.5">
                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-forest-200 bg-white text-forest-600 shadow-xs">
                        <i data-lucide="shield-check" class="h-5 w-5" aria-hidden="true"></i>
                    </span>
                    <span>
                        <span class="block text-sm font-semibold text-ink-900">Koneksi yang aman</span>
                        <span class="mt-0.5 block text-sm leading-relaxed text-ink-500">Akses hanya berlaku sekali pakai dan kedaluwarsa otomatis. Data akses disimpan terenkripsi di server.</span>
                    </span>
                </li>
                <li class="flex items-start gap-3.5">
                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-forest-200 bg-white text-forest-600 shadow-xs">
                        <i data-lucide="building-2" class="h-5 w-5" aria-hidden="true"></i>
                    </span>
                    <span>
                        <span class="block text-sm font-semibold text-ink-900">Isolasi multi-pengguna</span>
                        <span class="mt-0.5 block text-sm leading-relaxed text-ink-500">Setiap akun hanya melihat dan mengelola toko miliknya sendiri.</span>
                    </span>
                </li>
                <li class="flex items-start gap-3.5">
                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-forest-200 bg-white text-forest-600 shadow-xs">
                        <i data-lucide="activity" class="h-5 w-5" aria-hidden="true"></i>
                    </span>
                    <span>
                        <span class="block text-sm font-semibold text-ink-900">Operasional yang terpantau</span>
                        <span class="mt-0.5 block text-sm leading-relaxed text-ink-500">Status koneksi, masa berlaku akses, pembaruan data, dan kendala tercatat rapi di Riwayat Aktivitas.</span>
                    </span>
                </li>
            </ul>
        </div>

        <p class="relative text-xs text-ink-400">
            &copy; {{ date('Y') }} Tutax Solutions
        </p>
    </aside>

    {{-- Panel konten --}}
    <main class="flex items-center justify-center bg-white px-5 py-10 sm:px-10 lg:px-12">
        <div class="w-full max-w-[440px]">
            <a href="{{ url('/') }}" class="mb-8 inline-flex items-center gap-3 rounded-xl lg:hidden">
                <img src="{{ asset('images/tutax-logo.png') }}" alt="Tutax" class="h-10 w-auto object-contain">
                <span class="leading-none">
                    <span class="block text-sm font-extrabold tracking-tight text-forest-800">Tutax Solutions</span>
                    <span class="mt-1 block text-[10px] font-semibold uppercase tracking-[0.22em] text-ink-500">Commerce</span>
                </span>
            </a>

            @yield('content')
        </div>
    </main>
</div>

@php
    $flashPayload = array_filter([
        'status' => session('status'),
        'error' => session('error'),
        'success' => session('success'),
        'warning' => session('warning'),
        'info' => session('info'),
        'errors' => $errors->any() ? $errors->all() : [],
    ], fn ($value) => $value !== null && $value !== '' && $value !== []);
@endphp
<script id="flash-data" type="application/json">{!! json_encode($flashPayload, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) !!}</script>
</body>
</html>
