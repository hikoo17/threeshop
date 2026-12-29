<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#0b1f17">
    <title>@yield('title', 'Masuk') · {{ config('app.name', 'Tutax Commerce') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-full bg-canvas">
<div class="grid min-h-screen lg:grid-cols-[minmax(0,0.95fr)_minmax(0,1.05fr)]">
    {{-- Panel brand --}}
    <aside class="relative hidden overflow-hidden bg-forest-950 text-forest-50 lg:flex lg:flex-col lg:justify-between lg:p-10 xl:p-14">
        <div class="pointer-events-none absolute inset-0 bg-dots opacity-60" aria-hidden="true"></div>
        <div class="pointer-events-none absolute -right-32 -top-24 h-96 w-96 rounded-full bg-forest-600/40 blur-3xl" aria-hidden="true"></div>
        <div class="pointer-events-none absolute -bottom-28 -left-20 h-96 w-96 rounded-full bg-zest-500/15 blur-3xl" aria-hidden="true"></div>

        <a href="{{ url('/') }}" class="relative flex items-center gap-3 self-start rounded-xl focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-zest-400">
            <span class="flex h-11 w-11 items-center justify-center rounded-2xl bg-zest-400 text-forest-950 shadow-[0_10px_24px_-10px_rgba(163,230,53,0.8)]">
                <i data-lucide="store" class="h-5 w-5" aria-hidden="true"></i>
            </span>
            <span class="leading-none">
                <span class="block text-lg font-extrabold tracking-tight text-white">Tutax</span>
                <span class="mt-1 block text-[10px] font-semibold uppercase tracking-[0.22em] text-forest-200/60">Commerce</span>
            </span>
        </a>

        <div class="relative max-w-xl">
            <span class="inline-flex items-center gap-2 rounded-full border border-white/10 bg-white/5 px-3 py-1 text-[11px] font-semibold uppercase tracking-[0.14em] text-zest-300">
                <span class="h-1.5 w-1.5 rounded-full bg-zest-400"></span>
                Multi-marketplace command center
            </span>
            <h2 class="mt-6 text-4xl font-extrabold leading-[1.1] tracking-tight text-white xl:text-[44px]">
                Semua toko Shopee &amp; TikTok Shop dalam
                <span class="text-zest-300">satu dashboard.</span>
            </h2>
            <p class="mt-5 max-w-lg text-[15px] leading-relaxed text-forest-100/70">
                Hubungkan toko, pantau status koneksi dan token, lalu sinkronkan data toko tanpa berpindah-pindah Seller Centre.
            </p>

            <ul class="mt-9 space-y-4">
                <li class="flex items-start gap-3.5">
                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-white/10 bg-white/5 text-zest-300">
                        <i data-lucide="shield-check" class="h-5 w-5" aria-hidden="true"></i>
                    </span>
                    <span>
                        <span class="block text-sm font-semibold text-white">OAuth yang aman by design</span>
                        <span class="mt-0.5 block text-sm leading-relaxed text-forest-100/60">State sekali pakai dan kedaluwarsa, token terenkripsi, secret tetap di server.</span>
                    </span>
                </li>
                <li class="flex items-start gap-3.5">
                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-white/10 bg-white/5 text-zest-300">
                        <i data-lucide="building-2" class="h-5 w-5" aria-hidden="true"></i>
                    </span>
                    <span>
                        <span class="block text-sm font-semibold text-white">Isolasi multi-pengguna</span>
                        <span class="mt-0.5 block text-sm leading-relaxed text-forest-100/60">Setiap akun hanya melihat dan mengelola toko miliknya sendiri.</span>
                    </span>
                </li>
                <li class="flex items-start gap-3.5">
                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-white/10 bg-white/5 text-zest-300">
                        <i data-lucide="activity" class="h-5 w-5" aria-hidden="true"></i>
                    </span>
                    <span>
                        <span class="block text-sm font-semibold text-white">Operasional yang terpantau</span>
                        <span class="mt-0.5 block text-sm leading-relaxed text-forest-100/60">Status koneksi, masa berlaku token, sinkronisasi, dan error tercatat rapi di Sync Logs.</span>
                    </span>
                </li>
            </ul>
        </div>

        <p class="relative text-xs text-forest-100/40">
            &copy; {{ date('Y') }} Tutax Commerce &middot; Laravel {{ Illuminate\Foundation\Application::VERSION }}
        </p>
    </aside>

    {{-- Panel konten --}}
    <main class="flex items-center justify-center px-5 py-10 sm:px-10 lg:px-12">
        <div class="w-full max-w-[440px]">
            <a href="{{ url('/') }}" class="mb-8 inline-flex items-center gap-3 rounded-xl lg:hidden">
                <span class="flex h-10 w-10 items-center justify-center rounded-2xl bg-forest-950 text-zest-400">
                    <i data-lucide="store" class="h-5 w-5" aria-hidden="true"></i>
                </span>
                <span class="leading-none">
                    <span class="block text-base font-extrabold tracking-tight text-ink-900">Tutax</span>
                    <span class="mt-1 block text-[10px] font-semibold uppercase tracking-[0.22em] text-ink-500">Commerce</span>
                </span>
            </a>

            @yield('content')
        </div>
    </main>
</div>
</body>
</html>
