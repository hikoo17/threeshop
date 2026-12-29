@props(['status', 'label' => null])

@php
    $map = [
        'connected' => ['success', 'circle-check'],
        'valid' => ['success', 'circle-check'],
        'success' => ['success', 'circle-check'],
        'expiring_soon' => ['warning', 'timer'],
        'warning' => ['warning', 'triangle-alert'],
        'needs_reauth' => ['warning', 'shield-alert'],
        'error' => ['danger', 'circle-alert'],
        'expired' => ['danger', 'clock'],
        'missing' => ['neutral', 'circle-slash'],
        'info' => ['info', 'info'],
        'disconnected' => ['neutral', 'unlink'],
    ];

    [$tone, $icon] = $map[$status] ?? ['neutral', 'info'];

    $labels = [
        'connected' => 'Terhubung',
        'needs_reauth' => 'Perlu otorisasi ulang',
        'error' => 'Gangguan koneksi',
        'disconnected' => 'Terputus',
        'valid' => 'Token aktif',
        'expiring_soon' => 'Segera kedaluwarsa',
        'expired' => 'Token kedaluwarsa',
        'missing' => 'Token tidak ada',
        'success' => 'Berhasil',
        'info' => 'Informasi',
        'warning' => 'Peringatan',
    ];

    $text = $label ?? ($labels[$status] ?? ucfirst(str_replace('_', ' ', (string) $status)));
@endphp

<x-ui.badge :tone="$tone" :icon="$icon">{{ $text }}</x-ui.badge>
