@props([
    'totalFiltered' => 0,
    'showSchemeMultiSelect' => false,
    'schemesFilterList' => [],
    'selectedCapIds' => [],
    'searchPlaceholder' => 'Search name, ID, extra condition...',
])

<div class="space-y-2 mb-3">
    {{-- Subtle Filter Bar --}}
    <div class="bg-slate-50/70 border border-gray-200/80 rounded-lg px-3 py-2.5" x-data="{ showAdvancedCapFilters: false }">
        <div class="flex flex-wrap items-center justify-between gap-2 mb-2">
            <span class="text-[11px] font-semibold uppercase tracking-wide text-gray-500">Filters</span>
            <div class="flex items-center gap-2">
                <button type="button" @click="showAdvancedCapFilters = !showAdvancedCapFilters"
                        class="text-[11px] font-medium text-indigo-600 hover:text-indigo-800 cursor-pointer">
                    <span x-text="showAdvancedCapFilters ? 'Hide Capacity & Date Filters' : 'More Filters (Capacity & Dates)'"></span>
                </button>
                <button type="button" wire:click="resetCapFilters"
                        class="px-2 py-0.5 bg-white hover:bg-slate-100 text-gray-600 border border-gray-300 rounded text-[11px] font-medium cursor-pointer">
                    Reset
                </button>
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-{{ $showSchemeMultiSelect ? '4' : '3' }} gap-2.5 items-end">
            <div>
                <label class="block text-[11px] font-medium text-gray-500 mb-0.5">Search</label>
                <input type="text" wire:model.live.debounce.300ms="capSearch" placeholder="{{ $searchPlaceholder }}"
                       class="w-full rounded border border-gray-300 bg-white px-2.5 py-1 text-xs focus:ring-1 focus:ring-blue-500 focus:border-blue-500">
            </div>

            @if($showSchemeMultiSelect)
                <div wire:key="cap-schemes-multiselect">
                    <x-form.multiselect
                        label="Scheme(s)"
                        labelClass="block text-[11px] font-medium text-gray-500 mb-0.5"
                        placeholder="All Schemes"
                        :options="$schemesFilterList"
                        wire:model.live="capFilterSchemeIds" />
                </div>
            @endif

            <div>
                <label class="block text-[11px] font-medium text-gray-500 mb-0.5">Status</label>
                <select wire:model.live="capFilterConfigured" class="w-full rounded border border-gray-300 bg-white py-1 pl-2 pr-6 text-xs">
                    <option value="">All</option>
                    <option value="1">Configured</option>
                    <option value="0">Not Configured</option>
                </select>
            </div>

            <div>
                <label class="block text-[11px] font-medium text-gray-500 mb-0.5">Application Type</label>
                <select wire:model.live="capFilterEntryType" class="w-full rounded border border-gray-300 bg-white py-1 pl-2 pr-6 text-xs">
                    <option value="">All</option>
                    <option value="0">Not Specified</option>
                    <option value="1">Normal Entry Only</option>
                    <option value="2">DS Entry Only</option>
                    <option value="both">Both (Normal &amp; DS)</option>
                </select>
            </div>
        </div>

        {{-- Subtle Collapsible Capacity & Date Window Filters --}}
        <div x-show="showAdvancedCapFilters" x-cloak class="mt-2.5 pt-2.5 border-t border-gray-200/70 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-2.5">
            <div>
                <label class="block text-[11px] font-medium text-gray-500 mb-0.5">Min Capacity</label>
                <input type="number" min="0" wire:model.live.debounce.300ms="capFilterMinCapacity" placeholder="Min"
                       class="w-full rounded border border-gray-300 bg-white px-2 py-1 text-xs">
            </div>
            <div>
                <label class="block text-[11px] font-medium text-gray-500 mb-0.5">Max Capacity</label>
                <input type="number" min="0" wire:model.live.debounce.300ms="capFilterMaxCapacity" placeholder="Max"
                       class="w-full rounded border border-gray-300 bg-white px-2 py-1 text-xs">
            </div>
            <div>
                <label class="block text-[11px] font-medium text-gray-500 mb-0.5">Date Window</label>
                <select wire:model.live="capFilterWindowStatus" class="w-full rounded border border-gray-300 bg-white py-1 pl-2 pr-6 text-xs">
                    <option value="">All</option>
                    <option value="active">Active Now</option>
                    <option value="scheduled">Scheduled (Future)</option>
                    <option value="expired">Expired</option>
                    <option value="all_time">All Time (No Dates)</option>
                </select>
            </div>
            <div>
                <label class="block text-[11px] font-medium text-gray-500 mb-0.5">Valid From (&gt;=)</label>
                <input type="datetime-local" wire:model.live="capFilterValidFrom"
                       class="w-full rounded border border-gray-300 bg-white px-2 py-1 text-xs">
            </div>
            <div>
                <label class="block text-[11px] font-medium text-gray-500 mb-0.5">Valid To (&lt;=)</label>
                <input type="datetime-local" wire:model.live="capFilterValidTo"
                       class="w-full rounded border border-gray-300 bg-white px-2 py-1 text-xs">
            </div>
        </div>
    </div>

    {{-- Subtle Bulk Action Bar --}}
    @if($totalFiltered > 0)
        <div class="flex flex-wrap items-center justify-between gap-2 bg-slate-50/60 border border-gray-200/80 rounded-lg px-3 py-2">
            <div class="flex flex-wrap items-center gap-2">
                @if(count($selectedCapIds) > 0)
                    <span class="text-xs font-semibold text-gray-700">{{ count($selectedCapIds) }} selected:</span>
                    <button type="button" wire:click="bulkSaveCapSelected"
                            class="px-2.5 py-1 bg-emerald-600 hover:bg-emerald-700 text-white rounded text-xs font-semibold cursor-pointer">
                        Save Selected
                    </button>
                    <button type="button" @click="openBulkResetCapModal('selected', {{ count($selectedCapIds) }})"
                            class="px-2.5 py-1 bg-rose-600 hover:bg-rose-700 text-white rounded text-xs font-semibold cursor-pointer">
                        Reset Selected
                    </button>
                @else
                    <span class="text-[11px] text-gray-500">Select rows for bulk actions, or act on all {{ $totalFiltered }} filtered row(s):</span>
                @endif
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <button type="button" wire:click="bulkSaveCapFiltered"
                        class="px-2.5 py-1 bg-white hover:bg-emerald-50 text-emerald-700 border border-emerald-300 rounded text-xs font-semibold cursor-pointer">
                    Save Filtered
                </button>
                <button type="button" @click="openBulkResetCapModal('filtered', {{ $totalFiltered }})"
                        class="px-2.5 py-1 bg-white hover:bg-rose-50 text-rose-700 border border-rose-300 rounded text-xs font-semibold cursor-pointer">
                    Reset Filtered
                </button>
            </div>
        </div>
    @endif
</div>
