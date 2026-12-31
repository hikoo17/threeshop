<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#ffffff">
    <link rel="icon" type="image/png" href="{{ asset('images/tutax-logo.png') }}">
    <link rel="shortcut icon" type="image/png" href="{{ asset('images/tutax-logo.png') }}">
    <title>@yield('title', 'Dasbor') · {{ config('app.name', 'Tutax Commerce') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-full">
<div x-data="{ sidebarOpen: false }" class="min-h-screen">
    {{-- Overlay sidebar mobile --}}
    <div
        x-show="sidebarOpen"
        x-cloak
        x-transition.opacity
        class="fixed inset-0 z-40 bg-ink-900/30 backdrop-blur-sm lg:hidden"
        @click="sidebarOpen = false"
        aria-hidden="true"
    ></div>

    @include('partials.sidebar')

    <div class="flex min-h-screen flex-col lg:pl-[272px]">
        @include('partials.topbar')

        <main class="flex-1 px-4 pb-14 pt-6 sm:px-6 lg:px-8">
            <div class="mx-auto w-full max-w-[1320px]">
                @if ($errors->any() && ! request()->routeIs('login', 'register', 'settings.*'))
                    <x-ui.alert tone="error" class="mb-5">
                        <p class="font-semibold">Periksa kembali data yang Anda kirim.</p>
                        <ul class="mt-1 list-inside list-disc space-y-0.5 text-[13px]">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </x-ui.alert>
                @endif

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

    {{-- Indikator navigasi halus --}}
    <div id="nav-progress" class="pointer-events-none fixed inset-x-0 top-0 z-[100] h-0.5 origin-left scale-x-0 bg-forest-500 transition-transform duration-300" aria-hidden="true"></div>
</div>
@stack('scripts')
</body>
</html>
