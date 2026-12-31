@props([
    'name',
    'id' => null,
    'options' => [],
    'selected' => '',
    'placeholder' => 'Pilih opsi',
    'searchPlaceholder' => 'Cari...',
    'autoSubmit' => false,
])

@php
    $componentId = $id ?: $name;
    $normalizedOptions = collect($options)->map(function ($option) {
        return [
            'value' => (string) ($option['value'] ?? $option['id'] ?? ''),
            'label' => (string) ($option['label'] ?? $option['name'] ?? ''),
        ];
    })->values()->all();
    $selectedValue = (string) $selected;
@endphp

<div
    {{ $attributes->merge(['class' => 'relative']) }}
    x-data="combobox({
        options: @js($normalizedOptions),
        value: @js($selectedValue),
        placeholder: @js($placeholder),
        name: @js($name),
        autoSubmit: @js((bool) $autoSubmit),
    })"
    @click.outside="open = false"
>
    <input type="hidden" name="{{ $name }}" :value="value">

    <button
        type="button"
        id="{{ $componentId }}"
        x-ref="trigger"
        @click="toggle()"
        @keydown.enter.prevent="toggle()"
        @keydown.space.prevent="toggle()"
        @keydown.arrow-down.prevent="openList()"
        class="input flex items-center justify-between gap-2 text-left"
        :class="open ? 'border-forest-500 ring-2 ring-forest-500/20' : ''"
        aria-haspopup="listbox"
        :aria-expanded="open"
        aria-controls="{{ $componentId }}-listbox"
    >
        <span class="truncate" :class="selectedLabel ? 'text-ink-900' : 'text-ink-400'" x-text="selectedLabel || placeholder"></span>
        <i data-lucide="chevron-down" class="h-4 w-4 shrink-0 text-ink-400 transition-transform duration-150" :class="open && 'rotate-180'" aria-hidden="true"></i>
    </button>

    <div
        x-show="open"
        x-cloak
        x-transition.opacity.duration.100ms
        class="absolute z-40 mt-1 w-full overflow-hidden rounded-lg border border-ink-200 bg-white shadow-pop"
    >
        <div class="border-b border-ink-100 p-2">
            <div class="relative">
                <i data-lucide="search" class="pointer-events-none absolute left-2.5 top-1/2 h-3.5 w-3.5 -translate-y-1/2 text-ink-400" aria-hidden="true"></i>
                <input
                    x-ref="search"
                    x-model="query"
                    type="search"
                    placeholder="{{ $searchPlaceholder }}"
                    class="input h-8 py-1.5 pl-8 text-[11px]"
                    @keydown.arrow-down.prevent="move(1)"
                    @keydown.arrow-up.prevent="move(-1)"
                    @keydown.enter.prevent="selectHighlighted()"
                    @keydown.escape.prevent="close()"
                >
            </div>
        </div>

        <ul id="{{ $componentId }}-listbox" role="listbox" class="alert-scroll max-h-56 overflow-y-auto py-1">
            <template x-for="(option, index) in filtered" :key="option.value">
                <li role="option" :aria-selected="option.value === value">
                    <button
                        type="button"
                        @click="select(option)"
                        @mouseenter="highlighted = index"
                        class="flex w-full items-center justify-between gap-2 px-3 py-2 text-left text-xs transition-colors"
                        :class="highlighted === index ? 'bg-forest-50 text-forest-800' : 'text-ink-700 hover:bg-ink-50'"
                    >
                        <span class="truncate" x-text="option.label"></span>
                        <span x-show="option.value === value" class="shrink-0 text-[11px] font-bold text-forest-600">✓</span>
                    </button>
                </li>
            </template>
            <li x-show="filtered.length === 0" class="px-3 py-4 text-center text-xs text-ink-400">
                Pilihan tidak ditemukan
            </li>
        </ul>
    </div>
</div>
