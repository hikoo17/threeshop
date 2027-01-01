@props([
    'code',
    'label' => null,
    'variant' => 'mark',
    'class' => null,
])

@php
    $logoCode = in_array((string) $code, ['shopee', 'tiktok', 'lazada'], true) ? (string) $code : null;
    $logoLabel = $label ?? match ((string) $code) {
        'shopee' => 'Shopee',
        'tiktok' => 'TikTok Shop',
        'lazada' => 'Lazada',
        default => ucfirst((string) $code),
    };
    $isFull = $variant === 'full';
    $asset = $logoCode ? asset('images/'.$logoCode.($isFull ? '-logo' : '-mark').'.svg') : null;
    $sizeClass = $class ?? ($isFull ? 'h-6 w-auto' : 'h-5 w-5');
@endphp

@if ($asset && $isFull)
    <img
        src="{{ $asset }}"
        alt="{{ $logoLabel }}"
        title="{{ $logoLabel }}"
        class="{{ $sizeClass }} shrink-0 self-center object-contain"
        loading="lazy"
    >
@elseif ($asset)
    <span class="inline-flex shrink-0 items-center justify-center {{ $sizeClass }}" title="{{ $logoLabel }}">
        <img
            src="{{ $asset }}"
            alt="{{ $logoLabel }}"
            class="h-full w-full object-contain"
            loading="lazy"
        >
    </span>
@else
    <span
        class="inline-flex shrink-0 items-center justify-center rounded-md bg-ink-100 text-ink-500 ring-1 ring-inset ring-ink-300/60 {{ $sizeClass }}"
        title="{{ $logoLabel }}"
    >
        <i data-lucide="store" class="h-2/3 w-2/3" aria-hidden="true"></i>
    </span>
@endif
