@props(['icon' => 'inbox', 'title', 'description' => null])

<div {{ $attributes->merge(['class' => 'flex flex-col items-center justify-center px-6 py-14 text-center']) }}>
    <div class="flex h-14 w-14 items-center justify-center rounded-2xl bg-forest-50 text-forest-700 ring-1 ring-inset ring-forest-600/10">
        <i data-lucide="{{ $icon }}" class="h-6 w-6" aria-hidden="true"></i>
    </div>
    <h3 class="mt-4 text-base font-semibold text-ink-900">{{ $title }}</h3>
    @if ($description)
        <p class="mt-1.5 max-w-md text-sm leading-relaxed text-ink-500">{{ $description }}</p>
    @endif
    @isset($action)
        <div class="mt-5 flex flex-wrap items-center justify-center gap-2">{{ $action }}</div>
    @endisset
</div>
