@props(['items' => []])

<nav aria-label="Breadcrumb" class="flex flex-wrap items-center gap-1.5 text-xs font-medium text-ink-500">
    <a href="{{ route('dashboard') }}" class="transition hover:text-forest-800">Dashboard</a>
    @foreach ($items as $item)
        <i data-lucide="chevron-right" class="h-3.5 w-3.5 text-ink-300" aria-hidden="true"></i>
        @if (! $loop->last && ! empty($item['url']))
            <a href="{{ $item['url'] }}" class="transition hover:text-forest-800">{{ $item['label'] }}</a>
        @else
            <span @if ($loop->last) aria-current="page" class="font-semibold text-ink-800" @endif>{{ $item['label'] }}</span>
        @endif
    @endforeach
</nav>
