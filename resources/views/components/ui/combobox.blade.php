@props([
    'name',
    'id' => null,
    'options' => [],
    'selected' => '',
    'placeholder' => 'Pilih atau ketik...',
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
    @click.outside="close()"
>
    <input type="hidden" name="{{ $name }}" :value="value">

    <div class="relative">
        <input
            type="text"
            id="{{ $componentId }}"
            x-ref="input"
            x-model="query"
            @focus="onFocus()"
            @input="onInput()"
            @keydown.arrow-down.prevent="move(1)"
            @keydown.arrow-up.prevent="move(-1)"
            @keydown.enter.prevent="selectHighlighted()"
            @keydown.escape.prevent="close()"
            placeholder="{{ $placeholder }}"
            autocomplete="off"
            role="combobox"
            aria-autocomplete="list"
            :aria-expanded="open"
            aria-controls="{{ $componentId }}-listbox"
            class="input pr-9 text-left"
            :class="open ? 'border-forest-500 ring-2 ring-forest-500/20' : ''"
        >
        <i data-lucide="chevron-down" class="pointer-events-none absolute right-3 top-1/2 h-4 w-4 -translate-y-1/2 text-ink-400 transition-transform duration-150" :class="open && 'rotate-180'" aria-hidden="true"></i>
    </div>

    <div
        x-show="open"
        x-cloak
        x-transition.opacity.duration.100ms
        class="absolute z-40 mt-1 w-full overflow-hidden rounded-lg border border-ink-200 bg-white shadow-pop"
    >
        <ul id="{{ $componentId }}-listbox" role="listbox" class="alert-scroll max-h-56 overflow-y-auto py-1">
            <template x-for="(option, index) in filtered" :key="option.value">
                <li role="option" :aria-selected="option.value === value">
                    <button
                        type="button"
                        @mousedown.prevent="select(option)"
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
