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
<body class="relative min-h-full overflow-x-hidden bg-ink-50/70 text-ink-900 antialiased">
    <div class="pointer-events-none fixed inset-0 bg-dots opacity-40" aria-hidden="true"></div>
    <div class="pointer-events-none fixed -right-32 -top-24 h-96 w-96 rounded-full bg-forest-200/30 blur-3xl" aria-hidden="true"></div>
    <div class="pointer-events-none fixed -bottom-28 -left-20 h-96 w-96 rounded-full bg-zest-200/30 blur-3xl" aria-hidden="true"></div>

    <main class="relative flex min-h-screen flex-col items-center justify-center px-4 py-10 sm:px-6">
        <div class="w-full max-w-[380px] rounded-2xl border border-forest-100 bg-white p-5 shadow-card sm:p-6">
            <div class="mb-5 flex justify-center">
                <a href="{{ url('/') }}" class="inline-flex items-center gap-3 rounded-xl focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-forest-400">
                    <img src="{{ asset('images/tutax-logo.png') }}" alt="Tutax" class="h-10 w-auto object-contain">
                    <span class="leading-none">
                        <span class="block text-base font-extrabold tracking-tight text-forest-800">Tutax Solutions</span>
                        <span class="mt-1 block text-[10px] font-semibold uppercase tracking-[0.22em] text-forest-600/70">Commerce</span>
                    </span>
                </a>
            </div>

            @yield('content')
        </div>

        <p class="mt-6 text-xs text-ink-400">
            &copy; {{ date('Y') }} Tutax Solutions
        </p>
    </main>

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
