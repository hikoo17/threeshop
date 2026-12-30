<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#ffffff">
    <link rel="icon" type="image/png" href="{{ asset('favicon.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}">
    <title>@yield('title', 'Dashboard') · {{ config('app.name', 'Tutax Solutions') }}</title>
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

    <div class="flex min-h-screen flex-col lg:pl-[260px]">
        @include('partials.topbar')

        <main class="flex-1 px-4 pb-14 pt-6 sm:px-6 lg:px-8">
            <div class="mx-auto w-full max-w-[1320px]">
                @yield('content')
            </div>
        </main>
    </div>

    {{-- Indikator navigasi halus --}}
    <div id="nav-progress" class="pointer-events-none fixed inset-x-0 top-0 z-[100] h-0.5 origin-left scale-x-0 bg-forest-500 transition-transform duration-300" aria-hidden="true"></div>
</div>

@php
    $flashPayload = array_filter([
        'success' => session('success'),
        'error' => session('error'),
        'warning' => session('warning'),
        'info' => session('info'),
        'errors' => $errors->any() ? $errors->all() : [],
    ], fn ($value) => $value !== null && $value !== '' && $value !== []);
@endphp
<script id="flash-data" type="application/json">{!! json_encode($flashPayload, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) !!}</script>
</body>
</html>
