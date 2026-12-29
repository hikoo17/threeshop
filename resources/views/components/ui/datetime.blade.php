@props(['value', 'format' => null, 'fallback' => '—', 'relative' => false])

@if ($value)
    @php
        $date = $value instanceof \Carbon\CarbonInterface ? $value : \Illuminate\Support\Carbon::parse($value);
        $local = $date->copy()->timezone(config('app.timezone'))->locale('id');
        $text = $relative
            ? $local->diffForHumans()
            : $local->translatedFormat($format ?? 'd M Y, H:i');
        $title = $local->translatedFormat('l, d F Y • H:i T');
    @endphp
    <time datetime="{{ $date->toIso8601String() }}" title="{{ $title }}" {{ $attributes->merge(['class' => 'whitespace-nowrap']) }}>{{ $text }}</time>
@else
    <span {{ $attributes->merge(['class' => 'text-ink-400']) }}>{{ $fallback }}</span>
@endif
