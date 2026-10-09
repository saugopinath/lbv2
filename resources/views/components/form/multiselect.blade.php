@props([
    'label' => '',
    'placeholder' => null,
    'model',
    'options' => [],
    'required' => false,
    'allowCustom' => false,
    'disabled' => false,
    'labelClass' => null,
])

<div class="relative" x-data="{
    disabled: {{ $disabled ? 'true' : 'false' }},
    open: false,
    search: '',
    selected: $wire.entangle('{{ $attributes->wire('model')->value() }}').live || [],
    options: Object.entries({{ Js::from($options) }}).map(
        ([value, label]) => ({ value, label })
    ),

    get currentSelected() {
        return Array.isArray(this.selected) ? this.selected : [];
    },

    getLabel(item) {
        return typeof item === 'object' ? item.label : item;
    },
    getValue(item) {
        return typeof item === 'object' ? item.value : item;
    },
    isSelected(item) {
        return this.currentSelected.includes(this.getValue(item));
    },
    toggle(item) {
        if (this.disabled) return;
        let value = this.getValue(item);
        let list = [...this.currentSelected];

        if (this.isSelected(item)) {
            this.selected = list.filter(v => v !== value);
        } else {
            list.push(value);
            this.selected = list;
        }
    },
    get filteredOptions() {
        if (this.search === '') return this.options;
        return this.options.filter(i => String(this.getLabel(i)).toLowerCase().includes(this.search.toLowerCase()));
    },
    addCustom() {
        if (this.disabled || !{{ $allowCustom ? 'true' : 'false' }}) return;
        let val = this.search.trim();
        if (val !== '' && !this.currentSelected.includes(val)) {
            this.selected = [...this.currentSelected, val];
            if (!this.options.some(i => this.getValue(i) === val)) {
                this.options.push({ value: val, label: val });
            }
        }
        this.search = '';
    }
}">

    {{-- Label --}}
    @if ($label)
        <label class="{{ $labelClass ?? 'font-semibold mb-1 block text-sm' }}">
            {{ $label }}
            @if ($required)
                <span class="text-red-600">*</span>
            @endif
        </label>
    @endif

    {{-- Selected box --}}
    <div @click="if (!disabled) open = !open" 
         :class="disabled ? 'bg-gray-100 cursor-not-allowed opacity-75 border border-gray-300 outline-none text-gray-900 text-sm rounded-lg block w-full' : 'border border-gray-300 hover:border-blue-500 focus:border-cyan-500 focus:ring-cyan-500 outline-none text-gray-900 text-sm rounded-lg block w-full bg-white cursor-pointer dark:bg-gray-700 dark:border-gray-600 dark:text-white dark:placeholder-gray-400 dark:hover:border-blue-400 dark:focus:border-green-400 dark:focus:ring-green-400'">

        <div class="px-2.5 py-2 max-h-36 overflow-y-auto min-h-[42px] custom-scrollbar">
            <template x-if="!selected || selected.length === 0">
                <span class="text-gray-400">{{ $placeholder ?? ('Select ' . ($label ? strtolower($label) : 'options')) }}</span>
            </template>

            <div class="flex flex-wrap gap-2">
                <template :key="index" x-for="(value, index) in selected">
                    <span class="bg-indigo-100 text-indigo-700 px-2 py-0.5 rounded text-sm flex items-center gap-1 mt-0.5">
                        <span x-text="
                                options.find(o => getValue(o) === value)?.label ?? value
                            "></span>

                        <button x-show="!disabled" @click.stop="selected.splice(index,1)" class="text-indigo-900 border-l border-indigo-200 pl-1 ml-1 hover:text-red-600 font-bold focus:outline-none" type="button">
                            &times;
                        </button>
                    </span>
                </template>
            </div>
        </div>
    </div>

    {{-- Dropdown --}}
    <div @click.outside="open = false" class="absolute z-50 mt-1 w-full bg-white border rounded-lg shadow-xl max-h-64 overflow-y-auto 
         border-gray-300 outline-none text-gray-900 text-sm dark:bg-gray-700 dark:border-gray-600 dark:text-white" style="display: none;" x-show="open && !disabled" x-transition>

        <div class="px-2 py-2 sticky top-0 bg-white border-b z-10">
            <input @keydown.enter.prevent="addCustom" class="w-full px-3 py-1.5 text-sm border border-gray-300 rounded-md focus:outline-none focus:ring-1 focus:ring-indigo-500 focus:border-indigo-500" placeholder="Search..." type="text" x-model="search">
        </div>

        <template :key="getValue(item)" x-for="item in filteredOptions">
            <div :class="{ 'bg-indigo-50/50': isSelected(item) }" @click="toggle(item)" class="px-3 py-2 cursor-pointer hover:bg-indigo-50 flex justify-between items-center border-b border-gray-50 last:border-0">
                <span x-text="getLabel(item)"></span>
                <span class="text-indigo-600 font-bold" x-show="isSelected(item)">✔</span>
            </div>
        </template>

        <div class="px-3 py-3 text-sm text-gray-500 text-center bg-gray-50" x-show="filteredOptions.length === 0 && search.trim() !== ''">
            No results found
        </div>
    </div>

    {{-- Validation error --}}
    {{-- <x-form.error name="{{ $attributes->get('wire:model') }}" /> --}}
         <x-form.error name="{{ $attributes->wire('model')->value() }}" />

</div>
