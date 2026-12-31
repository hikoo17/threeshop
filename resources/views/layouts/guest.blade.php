<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#f3f5f8">
    <link rel="icon" type="image/png" href="{{ asset('images/tutax-logo.png') }}">
    <link rel="shortcut icon" type="image/png" href="{{ asset('images/tutax-logo.png') }}">
    <title>@yield('title', 'Masuk') · {{ config('app.name', 'Tutax Solutions Commerce') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-full bg-[#f3f5f8] font-sans text-ink-900 antialiased">
    <div class="relative flex min-h-screen items-center justify-center overflow-hidden px-4 py-10 sm:px-6">
        <div class="pointer-events-none absolute inset-0 bg-dots opacity-70" aria-hidden="true"></div>
        <div class="pointer-events-none absolute left-1/2 top-0 h-72 w-[38rem] -translate-x-1/2 rounded-full bg-white/70 blur-3xl" aria-hidden="true"></div>

        <main class="relative w-full max-w-[420px]">
            <div class="rounded-[1.75rem] border border-white/80 bg-white px-6 py-8 shadow-[0_24px_70px_-32px_rgba(18,46,120,0.28),0_2px_8px_rgba(18,46,120,0.04)] sm:px-9 sm:py-10">
                <div class="mb-7 flex flex-col items-center text-center">
                    <a href="{{ url('/') }}" class="inline-flex rounded-xl focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-forest-400 focus-visible:ring-offset-4">
                        <img src="{{ asset('images/tutax-logo.png') }}" alt="Tutax" class="h-11 w-auto object-contain">
                    </a>
                    <p class="mt-3 text-[9px] font-semibold uppercase tracking-[0.24em] text-ink-400">Tutax Solutions Commerce</p>
                </div>

                @yield('content')
            </div>

            <p class="mt-5 text-center text-[10px] text-ink-400">Tutax Solutions Commerce &middot; Platform manajemen toko</p>
        </main>
    </div>
</body>
</html>
