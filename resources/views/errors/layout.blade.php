<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#0b1f17">
    <meta name="robots" content="noindex">
    <link rel="icon" type="image/png" href="{{ asset('images/tutax-logo.png') }}">
    <title>@yield('title') &middot; {{ config('app.name', 'Tutax Commerce') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-full bg-canvas">
    <div class="relative flex min-h-screen flex-col items-center justify-center overflow-hidden px-5 py-12">
        <div class="pointer-events-none absolute inset-0 bg-grid opacity-70" aria-hidden="true"></div>
        <div class="pointer-events-none absolute -top-32 right-1/4 h-96 w-96 rounded-full bg-forest-200/50 blur-3xl" aria-hidden="true"></div>
        <div class="pointer-events-none absolute -bottom-32 left-1/4 h-96 w-96 rounded-full bg-zest-200/40 blur-3xl" aria-hidden="true"></div>

        <main class="relative w-full max-w-xl">
            <a href="{{ url('/') }}" class="mx-auto flex w-fit items-center gap-3 rounded-xl focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-forest-600">
                <span class="flex h-11 w-11 items-center justify-center rounded-2xl bg-forest-600 text-white shadow-[0_10px_24px_-10px_rgba(11,31,23,0.6)]">
                    <i data-lucide="store" class="h-5 w-5" aria-hidden="true"></i>
                </span>
                <span class="leading-none">
                    <span class="block text-lg font-extrabold tracking-tight text-ink-900">Tutax</span>
                    <span class="mt-1 block text-[10px] font-semibold uppercase tracking-[0.22em] text-ink-500">Commerce</span>
                </span>
            </a>

            <section class="card mt-8 overflow-hidden text-center shadow-pop">
                <div class="relative bg-gradient-to-br from-forest-600 to-forest-500 px-6 py-8 text-white">
                    <div class="pointer-events-none absolute inset-0 bg-dots opacity-60" aria-hidden="true"></div>
                    <div class="relative flex flex-col items-center">
                        <span class="flex h-14 w-14 items-center justify-center rounded-2xl @yield('icon-class', 'bg-white/10 text-zest-300')">
                            <i data-lucide="@yield('icon', 'circle-alert')" class="h-7 w-7" aria-hidden="true"></i>
                        </span>
                        <p class="mt-4 text-5xl font-extrabold leading-none tracking-tight text-zest-300 sm:text-6xl">@yield('code')</p>
                        <h1 class="mt-3 text-xl font-bold tracking-tight text-white sm:text-2xl">@yield('heading')</h1>
                    </div>
                </div>

                <div class="px-6 py-7 sm:px-8">
                    <p class="mx-auto max-w-md text-sm leading-relaxed text-ink-500">
                        @yield('message')
                    </p>

                    <div class="mt-7 flex flex-col-reverse items-stretch justify-center gap-2 sm:flex-row sm:items-center">
                        <a href="{{ url('/') }}" class="btn btn-secondary">
                            <i data-lucide="arrow-left" class="h-4 w-4" aria-hidden="true"></i>
                            Kembali ke beranda
                        </a>
                        <a href="{{ url('/dashboard') }}" class="btn btn-primary" data-no-progress>
                            <i data-lucide="layout-dashboard" class="h-4 w-4" aria-hidden="true"></i>
                            Buka Dashboard
                        </a>
                    </div>

                    <p class="mt-6 text-xs text-ink-400">
                        Kode kesalahan <span class="font-semibold text-ink-500">@yield('code')</span>
                        &middot; Jika masalah berlanjut, periksa Riwayat Aktivitas atau hubungi administrator.
                    </p>
                </div>
            </section>

            <p class="mt-6 text-center text-xs text-ink-400">
                &copy; {{ date('Y') }} Tutax Commerce
            </p>
        </main>
    </div>
</body>
</html>
