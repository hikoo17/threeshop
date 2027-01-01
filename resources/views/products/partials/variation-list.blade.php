<div class="divide-y divide-ink-100/80">
    @foreach ($variations as $variation)
        @php
            $variationActive = $variation->status === null || str_contains(strtoupper((string) $variation->status), 'NORMAL');
            $variationImage = $variation->image_url ?: $product->image_url;
        @endphp
        <div class="grid grid-cols-[minmax(0,1fr)_auto] items-center gap-x-3 gap-y-1.5 py-2.5 sm:grid-cols-[minmax(0,1fr)_110px_112px_88px]">
            <div class="flex min-w-0 items-center gap-2.5">
                <span class="relative flex h-9 w-9 shrink-0 items-center justify-center overflow-hidden rounded-lg bg-white text-ink-400 ring-1 ring-inset ring-ink-100">
                    <i data-lucide="package" class="h-3.5 w-3.5" aria-hidden="true"></i>
                    @if ($variationImage)
                        <img src="{{ $variationImage }}" alt="{{ $variation->name }}" loading="lazy" class="absolute inset-0 h-full w-full object-cover" referrerpolicy="no-referrer" onerror="this.style.display='none'">
                    @endif
                </span>
                <div class="min-w-0">
                    <p class="truncate text-xs font-semibold text-ink-900" title="{{ $variation->name }}">{{ $variation->name ?: 'Varian' }}</p>
                    <p class="truncate font-mono text-[10px] text-ink-400" title="{{ $variation->sku }}">{{ $variation->sku ?: '—' }}</p>
                </div>
            </div>
            <div class="whitespace-nowrap text-right text-xs font-semibold text-ink-900">{{ $fmt($variation->price, $product->currency) }}</div>
            <div class="flex items-center gap-1.5 whitespace-nowrap text-[11px] text-ink-500 sm:justify-end">
                <span>Stok</span>
                <span class="font-semibold {{ (int) $variation->stock_available <= 0 ? 'text-red-600' : 'text-ink-900' }}">{{ number_format((int) $variation->stock_available, 0, ',', '.') }}</span>
                @if ((int) $variation->stock_po > 0)
                    <span class="font-medium text-sky-600" title="Stok pre-order">P.O. +{{ number_format((int) $variation->stock_po, 0, ',', '.') }}</span>
                @endif
            </div>
            <div class="flex justify-end sm:justify-start">
                <x-ui.badge :tone="$variationActive ? 'success' : 'neutral'" dot>{{ $variationActive ? 'Aktif' : 'Nonaktif' }}</x-ui.badge>
            </div>
        </div>
    @endforeach
</div>
