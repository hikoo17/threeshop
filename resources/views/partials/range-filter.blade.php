@php
    $presetOptions = $presets ?? \App\Support\DateRange::PRESETS;
    $preserve = collect(request()->query())->except(['range', 'from', 'to', 'page'])->all();
    $baseUrl = request()->url();
    $linkFor = fn (string $key) => $baseUrl.'?'.http_build_query(array_merge($preserve, ['range' => $key]));
    $customFrom = request()->query('from', $range->fromDate());
    $customTo = request()->query('to', $range->toDate());
@endphp

<div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
    <div class="flex flex-wrap items-center gap-1.5" role="group" aria-label="Pilih rentang tanggal">
        @foreach ($presetOptions as $key => $label)
            @continue($key === 'custom')
            <a
                href="{{ $linkFor($key) }}"
                class="inline-flex items-center gap-1.5 rounded-lg px-2.5 py-1.5 text-xs font-semibold transition {{ $range->key === $key ? 'bg-forest-900 text-white shadow-sm' : 'bg-white text-ink-600 ring-1 ring-inset ring-ink-200 hover:bg-ink-50 hover:text-ink-900' }}"
                @if ($range->key === $key) aria-current="true" @endif
            >
                {{ $label }}
            </a>
        @endforeach
    </div>

    <form method="GET" action="{{ $baseUrl }}" class="flex flex-wrap items-center gap-1.5">
        @foreach ($preserve as $key => $value)
            @if (is_scalar($value))
                <input type="hidden" name="{{ $key }}" value="{{ $value }}">
            @endif
        @endforeach
        <input type="hidden" name="range" value="custom">
        <label class="sr-only" for="range-from">Dari tanggal</label>
        <input id="range-from" type="date" name="from" value="{{ $customFrom }}" max="{{ now()->toDateString() }}" class="h-8 rounded-lg border border-ink-200 bg-white px-2 text-xs font-medium text-ink-700 focus:border-forest-500 focus:outline-none focus:ring-2 focus:ring-forest-500/20">
        <span class="text-xs text-ink-400">s.d.</span>
        <label class="sr-only" for="range-to">Sampai tanggal</label>
        <input id="range-to" type="date" name="to" value="{{ $customTo }}" max="{{ now()->toDateString() }}" class="h-8 rounded-lg border border-ink-200 bg-white px-2 text-xs font-medium text-ink-700 focus:border-forest-500 focus:outline-none focus:ring-2 focus:ring-forest-500/20">
        <button type="submit" class="btn btn-secondary btn-sm {{ $range->key === 'custom' ? 'ring-2 ring-forest-500/30' : '' }}">
            <i data-lucide="calendar" class="h-3.5 w-3.5" aria-hidden="true"></i>
            Terapkan
        </button>
        <span class="ml-1 hidden text-[11px] font-medium text-ink-500 xl:inline">
            {{ $range->start->locale('id')->translatedFormat('d M Y') }} – {{ $range->end->locale('id')->translatedFormat('d M Y') }}
        </span>
    </form>
</div>
