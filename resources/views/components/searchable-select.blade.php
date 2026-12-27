{{--
    Dropdown with a search box.

    1. Around a normal <select> (everything on the select keeps working: wire:model, x-model, disabled, class, optgroup):
        <x-searchable-select>
            <select wire:model.live="supplier_id" class="..."> <option>...</option> </select>
        </x-searchable-select>

    2. Or from a [value => label] list:
        <x-searchable-select field="project_id" :options="$projects" placeholder="Select project" />

    The <select> stays the field; this only opens a searchable list instead of the browser's own.
    Script: resources/js/searchable-select.js
--}}
@props([
    'field' => null,
    'options' => [],
    'value' => null, // not needed, the select follows the Livewire property
    'placeholder' => 'All',
    'searchPlaceholder' => 'Search…',
    'disabled' => false,
])

<div x-data="searchableSelect" {{ $attributes->class('searchable-select') }}>
    @if ($field)
        <select wire:model.live="{{ $field }}" @disabled($disabled)
            class="h-10 w-full min-w-[160px] rounded-lg border border-gray-300 bg-white px-3 text-sm text-gray-700 focus:border-indigo-500 focus:outline-none disabled:bg-gray-50 disabled:text-gray-400">
            <option value="">{{ $placeholder }}</option>
            @foreach ($options as $optionValue => $label)
                <option value="{{ $optionValue }}">{{ $label }}</option>
            @endforeach
        </select>
    @else
        {{ $slot }}
    @endif

    <div wire:ignore x-ref="panel" popover="manual" x-cloak x-on:click.prevent
        class="searchable-select-panel rounded-lg border border-gray-200 bg-white text-left text-sm font-normal text-gray-700 shadow-lg">
        <div class="border-b border-gray-100 p-2">
            <input type="text" x-ref="search" x-model="query" autocomplete="off" role="combobox" aria-expanded="true"
                aria-label="{{ $searchPlaceholder }}" placeholder="{{ $searchPlaceholder }}"
                x-on:input.stop x-on:change.stop
                x-on:keydown.down.prevent="move(1)" x-on:keydown.up.prevent="move(-1)"
                x-on:keydown.enter.prevent.stop="choose(filtered[active])"
                class="h-9! w-full! rounded-md! border! border-gray-300! px-2.5! text-sm! text-gray-800! focus:border-indigo-500! focus:outline-none!">
        </div>
        <div x-ref="list" role="listbox" class="max-h-60 overflow-y-auto overscroll-contain py-1">
            <template x-for="(option, i) in visible" :key="option.index">
                <div>
                    <p x-show="option.group && option.group !== visible[i - 1]?.group" x-text="option.group" class="px-3 pt-2 pb-1 text-xs font-medium text-gray-500"></p>
                    <button type="button" role="option" tabindex="-1" x-text="option.label" :disabled="option.disabled"
                        :aria-selected="option.index === current" :data-active="i === active"
                        x-on:click="choose(option)" x-on:mousemove="active = i"
                        class="block w-full px-3 py-2 text-left break-words disabled:text-gray-400"
                        :class="{ 'bg-gray-100': i === active, 'font-semibold text-indigo-700': option.index === current }"></button>
                </div>
            </template>
            <p x-show="filtered.length === 0" class="px-3 py-2 text-gray-500">No match found</p>
            <p x-show="filtered.length > visible.length" class="px-3 py-2 text-xs text-gray-500">Type to find more</p>
        </div>
    </div>
</div>
