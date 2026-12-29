@props(['tone' => 'info'])

@php
    $tones = [
        'success' => ['classes' => 'border-emerald-200/80 bg-emerald-50/80 text-emerald-900', 'icon' => 'circle-check', 'iconClass' => 'text-emerald-600'],
        'error' => ['classes' => 'border-red-200/80 bg-red-50/80 text-red-900', 'icon' => 'circle-alert', 'iconClass' => 'text-red-600'],
        'warning' => ['classes' => 'border-amber-200/80 bg-amber-50/80 text-amber-900', 'icon' => 'triangle-alert', 'iconClass' => 'text-amber-600'],
        'info' => ['classes' => 'border-sky-200/80 bg-sky-50/80 text-sky-900', 'icon' => 'info', 'iconClass' => 'text-sky-600'],
    ];
    $style = $tones[$tone] ?? $tones['info'];
@endphp

<div
    x-data="{ show: true }"
    x-show="show"
    x-transition.opacity.duration.200ms
    role="{{ in_array($tone, ['error', 'warning'], true) ? 'alert' : 'status' }}"
    {{ $attributes->merge(['class' => "flex items-start gap-3 rounded-2xl border p-4 text-sm shadow-xs {$style['classes']}"]) }}
>
    <i data-lucide="{{ $style['icon'] }}" class="mt-0.5 h-5 w-5 shrink-0 {{ $style['iconClass'] }}" aria-hidden="true"></i>
    <div class="min-w-0 flex-1 leading-relaxed">{{ $slot }}</div>
    <button type="button" @click="show = false" class="-mr-1 -mt-1 rounded-lg p-1 opacity-60 transition hover:bg-black/5 hover:opacity-100" aria-label="Tutup notifikasi">
        <i data-lucide="x" class="h-4 w-4" aria-hidden="true"></i>
    </button>
</div>
