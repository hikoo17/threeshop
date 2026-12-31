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

        <main class="relative w-full max-w-[360px]">
            <div class="rounded-xl border border-white/80 bg-white px-5 py-6 shadow-[0_20px_55px_-30px_rgba(18,46,120,0.28),0_1px_4px_rgba(18,46,120,0.04)] sm:px-7 sm:py-8">
                <div class="mb-5 flex justify-center">
                    <a href="{{ url('/') }}" class="group flex items-center gap-2.5 rounded-lg focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-forest-400 focus-visible:ring-offset-4">
                        <img src="{{ asset('images/tutax-logo.png') }}" alt="Tutax" class="h-9 w-auto object-contain">
                        <span class="leading-none text-left">
                            <span class="block text-[14px] font-extrabold tracking-tight text-forest-800">Tutax Solutions</span>
                            <span class="mt-1 block text-[9px] font-semibold uppercase tracking-[0.22em] text-ink-400">Commerce</span>
                        </span>
                    </a>
                </div>

                @yield('content')
            </div>

        </main>
    </div>

    @php
        $flashPayload = collect(['success', 'error', 'warning', 'info'])
            ->mapWithKeys(fn ($key) => [$key => session($key)])
            ->filter(fn ($message) => is_string($message) && trim($message) !== '')
            ->all();
    @endphp
    @if ($flashPayload !== [])
        <script type="application/json" id="flash-payload">{!! json_encode($flashPayload, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) !!}</script>
    @endif
</body>
</html>
