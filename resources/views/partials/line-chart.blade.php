@php
    $values = $values ?? [];
    $labels = $labels ?? [];
    $mode = $mode ?? 'revenue';
    $currency = $currency ?? '';
    $numericValues = array_map('floatval', array_values($values));
    $max = max(1, $numericValues ? max($numericValues) : 1);
    $count = max(1, count($numericValues));
    $format = fn ($value) => $mode === 'revenue'
        ? \App\Support\Money::format($value, $currency !== '' ? $currency : null)
        : number_format((float) $value, 0, ',', '.');
    $compact = fn ($value) => $mode === 'revenue'
        ? \App\Support\Money::compact($value, $currency !== '' ? $currency : null)
        : number_format((float) $value, 0, ',', '.');

    $points = [];
    foreach ($numericValues as $index => $value) {
        $x = $count > 1 ? 12 + ($index / ($count - 1)) * 576 : 300;
        $y = 166 - (($value / $max) * 136);
        $points[] = [round($x, 1), round($y, 1)];
    }
    $polyline = implode(' ', array_map(fn ($point) => $point[0].','.$point[1], $points));
    $area = $points !== [] ? '12,166 '.$polyline.' 588,166' : '';
    $labelKeys = array_keys($values);
    $step = (int) max(1, ceil($count / 8));
@endphp

<div class="w-full">
    <div class="relative">
        <svg viewBox="0 0 600 180" preserveAspectRatio="none" class="h-44 w-full overflow-visible" role="img" aria-label="Grafik {{ $mode === 'revenue' ? 'pendapatan' : 'jumlah pesanan' }} harian">
            <defs>
                <linearGradient id="line-fill-{{ $mode }}-{{ md5($currency.$mode) }}" x1="0" x2="0" y1="0" y2="1">
                    <stop offset="0%" stop-color="#3378ff" stop-opacity="0.16" />
                    <stop offset="100%" stop-color="#3378ff" stop-opacity="0" />
                </linearGradient>
            </defs>
            @foreach ([0, 45, 90, 135, 166] as $gridY)
                <line x1="12" y1="{{ $gridY }}" x2="588" y2="{{ $gridY }}" stroke="#e6efff" stroke-width="1" vector-effect="non-scaling-stroke" />
            @endforeach
            @if ($area !== '')
                <polygon points="{{ $area }}" fill="url(#line-fill-{{ $mode }}-{{ md5($currency.$mode) }})" />
                <polyline points="{{ $polyline }}" fill="none" stroke="#1a5cf0" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" vector-effect="non-scaling-stroke" />
                @foreach ($points as $index => $point)
                    @php $rawValue = $numericValues[$index] ?? 0; $label = $labels[$labelKeys[$index] ?? $index] ?? ''; @endphp
                    <circle cx="{{ $point[0] }}" cy="{{ $point[1] }}" r="{{ $rawValue > 0 ? 3 : 1.5 }}" fill="{{ $rawValue > 0 ? '#1a5cf0' : '#bfdbfe' }}" stroke="#ffffff" stroke-width="1.5" vector-effect="non-scaling-stroke">
                        <title>{{ $label }}: {{ $format($rawValue) }}</title>
                    </circle>
                @endforeach
            @endif
        </svg>
    </div>
    <div class="mt-1 flex items-stretch gap-1">
        @foreach ($values as $key => $value)
            <div class="min-w-0 flex-1 truncate text-center text-[10px] font-medium text-ink-400">
                @if ($loop->index % $step === 0 || $loop->last)
                    {{ $labels[$key] ?? $key }}
                @endif
            </div>
        @endforeach
    </div>
    <div class="mt-1.5 flex items-center justify-between text-[11px] text-ink-500">
        <span>Maksimum: <span class="font-semibold text-ink-700">{{ $format($max) }}</span></span>
        <span class="inline-flex items-center gap-1.5"><span class="h-0.5 w-4 rounded-full bg-forest-600"></span> {{ $mode === 'revenue' ? 'Pendapatan' : 'Jumlah pesanan' }}</span>
    </div>
</div>
