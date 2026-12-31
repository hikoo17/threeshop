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
                @if (session('success'))
                    <x-ui.alert tone="success" class="mb-5">{{ session('success') }}</x-ui.alert>
                @endif

                @if (session('error'))
                    <x-ui.alert tone="error" class="mb-5">{{ session('error') }}</x-ui.alert>
                @endif

                @if (session('warning'))
                    <x-ui.alert tone="warning" class="mb-5">{{ session('warning') }}</x-ui.alert>
                @endif

                @if (session('info'))
                    <x-ui.alert tone="info" class="mb-5">{{ session('info') }}</x-ui.alert>
                @endif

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

    {{-- Toasts (diisi oleh JavaScript) --}}
    <div id="toast-root" class="pointer-events-none fixed inset-x-0 top-4 z-[80] flex flex-col items-center gap-2 px-4 sm:items-end sm:pr-6" aria-live="polite"></div>

    {{-- Modal konfirmasi global untuk form[data-confirm] --}}
    <div id="confirm-modal" class="fixed inset-0 z-[90] hidden items-center justify-center bg-forest-950/55 p-4 backdrop-blur-sm" role="dialog" aria-modal="true" aria-labelledby="confirm-title">
        <div class="w-full max-w-md rounded-2xl border border-ink-200/70 bg-white p-6 shadow-pop">
            <div class="flex items-start gap-4">
                <div id="confirm-icon-wrap" class="icon-tile bg-red-50 text-red-600 ring-1 ring-inset ring-red-600/10">
                    <i data-lucide="triangle-alert" class="h-5 w-5" aria-hidden="true"></i>
                </div>
                <div class="min-w-0 flex-1">
                    <h2 id="confirm-title" class="text-base font-semibold text-ink-900">Konfirmasi tindakan</h2>
                    <p id="confirm-message" class="mt-1.5 text-sm leading-relaxed text-ink-600"></p>
                </div>
            </div>
            <div class="mt-6 flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                <button type="button" id="confirm-cancel" class="btn btn-secondary">Batal</button>
                <button type="button" id="confirm-accept" class="btn btn-danger">Ya, lanjutkan</button>
            </div>
        </div>
    </div>

    {{-- Indikator navigasi halus --}}
    <div id="nav-progress" class="pointer-events-none fixed inset-x-0 top-0 z-[100] h-0.5 origin-left scale-x-0 bg-forest-500 transition-transform duration-300" aria-hidden="true"></div>
</div>
@stack('scripts')
</body>
</html>
