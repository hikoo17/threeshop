@props(['tone' => 'neutral', 'icon' => null, 'dot' => false])

@php
    $tones = [
        'success' => 'bg-emerald-50 text-emerald-800 ring-emerald-600/20',
        'warning' => 'bg-amber-50 text-amber-800 ring-amber-600/25',
        'danger' => 'bg-red-50 text-red-700 ring-red-600/20',
        'info' => 'bg-sky-50 text-sky-700 ring-sky-600/20',
        'neutral' => 'bg-ink-100 text-ink-700 ring-ink-300/60',
        'mock' => 'bg-violet-50 text-violet-700 ring-violet-500/25',
        'violet' => 'bg-violet-50 text-violet-700 ring-violet-600/20',
        'orange' => 'bg-orange-50 text-orange-700 ring-orange-600/20',
        'forest' => 'bg-forest-50 text-forest-800 ring-forest-600/20',
        'accent' => 'bg-zest-100 text-forest-900 ring-zest-700/20',
    ];
    $toneClasses = $tones[$tone] ?? $tones['neutral'];
    $dotClasses = [
        'success' => 'bg-emerald-500',
        'warning' => 'bg-amber-500',
        'danger' => 'bg-red-500',
        'info' => 'bg-sky-500',
        'neutral' => 'bg-ink-400',
        'mock' => 'bg-violet-500',
        'violet' => 'bg-violet-500',
        'orange' => 'bg-orange-500',
        'forest' => 'bg-forest-600',
        'accent' => 'bg-zest-700',
    ];
@endphp

<span {{ $attributes->merge(['class' => "inline-flex items-center gap-1.5 whitespace-nowrap rounded-full px-2.5 py-0.5 text-[11px] font-semibold ring-1 ring-inset {$toneClasses}"]) }}>
    @if ($dot)
        <span class="h-1.5 w-1.5 shrink-0 rounded-full {{ $dotClasses[$tone] ?? $dotClasses['neutral'] }}" aria-hidden="true"></span>
    @endif
    @if ($icon)
        <i data-lucide="{{ $icon }}" class="h-3.5 w-3.5 shrink-0" aria-hidden="true"></i>
    @endif
    {{ $slot }}
</span>
