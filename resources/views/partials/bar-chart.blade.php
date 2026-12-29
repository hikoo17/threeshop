@php
    /**
     * Grafik batang vertikal tanpa library eksternal.
     *
     * @var array<string, string> $labels  key => label sumbu X
     * @var array<string, float|int> $values key => nilai
     * @var string $currency  kode mata uang atau '' untuk jumlah
     * @var string $mode      'revenue' | 'orders'
     */
    $values = $values ?? [];
    $labels = $labels ?? [];
    $mode = $mode ?? 'revenue';
    $currency = $currency ?? '';
    $max = max(1, max(array_map('floatval', array_values($values) ?: [0])));
    $count = max(1, count($values));
    $step = (int) max(1, ceil($count / 8));
    $format = fn ($value) => $mode === 'revenue'
        ? \App\Support\Money::format($value, $currency !== '' ? $currency : null)
        : number_format((float) $value, 0, ',', '.');
    $compact = fn ($value) => $mode === 'revenue'
        ? \App\Support\Money::compact($value, $currency !== '' ? $currency : null)
        : number_format((float) $value, 0, ',', '.');
@endphp

<div class="w-full">
    <div class="flex h-44 items-stretch gap-[3px] sm:gap-1.5" role="img" aria-label="Grafik {{ $mode === 'revenue' ? 'nilai pesanan' : 'jumlah pesanan' }} per tanggal">
        @foreach ($values as $key => $value)
            @php
                $numeric = (float) $value;
                $height = $numeric > 0 ? max(3, round(($numeric / $max) * 100, 1)) : 0;
                $label = $labels[$key] ?? (string) $key;
            @endphp
            <div class="group relative flex h-full min-w-0 flex-1 items-end">
                @if ($numeric > 0)
                    <div
                        class="w-full rounded-t-md bg-forest-600/85 transition group-hover:bg-zest-500"
                        style="height: {{ $height }}%"
                        title="{{ $label }}: {{ $format($numeric) }}"
                    ></div>
                @else
                    <div class="h-[2px] w-full rounded bg-ink-200/70" title="{{ $label }}: {{ $format(0) }}"></div>
                @endif
            </div>
        @endforeach
    </div>
    <div class="mt-2 flex items-stretch gap-[3px] sm:gap-1.5">
        @foreach ($values as $key => $value)
            @php $index = $loop->index; @endphp
            <div class="min-w-0 flex-1 truncate text-center text-[10px] font-medium text-ink-400">
                @if ($index % $step === 0 || $loop->last)
                    {{ $labels[$key] ?? $key }}
                @endif
            </div>
        @endforeach
    </div>
    <div class="mt-2 flex items-center justify-between text-[11px] text-ink-500">
        <span>Maksimum: <span class="font-semibold text-ink-700">{{ $format($max) }}</span></span>
        <span class="inline-flex items-center gap-1.5"><span class="h-2 w-2 rounded-sm bg-forest-600/85"></span> {{ $mode === 'revenue' ? 'Nilai pesanan tercatat' : 'Jumlah pesanan tercatat' }}</span>
    </div>
</div>
