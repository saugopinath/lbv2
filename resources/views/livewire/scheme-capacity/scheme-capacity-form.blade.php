<div class="p-6 bg-white rounded-xl shadow"
    x-data="{
        capacity_type: @entangle('capacity_type'),
        location_level: @entangle('location_level'),
        deletePartialModalOpen: false,
        deletePartialMode: 'single',
        deletePartialRuleId: null,
        deletePartialTitle: 'Delete Partially Open Rule?',
        deletePartialMessage: 'This will permanently remove the Aadhaar whitelist and quota rule.',
        openDeletePartialModal(id) {
            this.deletePartialMode = 'single';
            this.deletePartialRuleId = id;
            this.deletePartialTitle = 'Delete Partially Open Rule?';
            this.deletePartialMessage = 'This will permanently remove the Aadhaar whitelist and quota rule.';
            this.deletePartialModalOpen = true;
        },
        openBulkDeletePartialModal(mode, count) {
            this.deletePartialMode = mode;
            this.deletePartialRuleId = null;
            this.deletePartialTitle = mode === 'selected' ? 'Delete Selected Rules?' : 'Delete Filtered Rules?';
            this.deletePartialMessage = mode === 'selected'
                ? `Are you sure you want to delete all ${count} selected Partially Open rule(s)?`
                : `Are you sure you want to delete ALL ${count} filtered Partially Open rule(s)? This cannot be undone.`;
            this.deletePartialModalOpen = true;
        },
        confirmDeletePartial() {
            if (this.deletePartialMode === 'single' && this.deletePartialRuleId) {
                $wire.deletePartiallyOpenRule(this.deletePartialRuleId);
            } else if (this.deletePartialMode === 'selected') {
                $wire.bulkDeletePartialSelected();
            } else if (this.deletePartialMode === 'filtered') {
                $wire.bulkDeletePartialFiltered();
            }
            this.deletePartialModalOpen = false;
            this.deletePartialRuleId = null;
        },
        resetCapModalOpen: false,
        resetCapMode: 'selected',
        resetCapTitle: 'Reset Selected Capacities?',
        resetCapMessage: '',
        openBulkResetCapModal(mode, count) {
            this.resetCapMode = mode;
            this.resetCapTitle = mode === 'selected' ? 'Reset Selected Capacities?' : 'Reset Filtered Capacities?';
            this.resetCapMessage = mode === 'selected'
                ? `Are you sure you want to reset capacities for all ${count} selected row(s)?`
                : `Are you sure you want to reset capacities for ALL ${count} filtered row(s)? This cannot be undone.`;
            this.resetCapModalOpen = true;
        },
        confirmBulkResetCap() {
            if (this.resetCapMode === 'selected') {
                $wire.bulkResetCapSelected();
            } else {
                $wire.bulkResetCapFiltered();
            }
            this.resetCapModalOpen = false;
        }
     }">

    @if (session()->has('success'))
    <div class="mb-6 p-4 bg-green-50 border-l-4 border-green-500 text-green-800 rounded flex items-center">
        <svg class="w-5 h-5 mr-2" fill="currentColor" viewBox="0 0 20 20">
            <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"></path>
        </svg>
        {{ session('success') }}
    </div>
    @endif
    @if (session()->has('error'))
    <div class="mb-6 p-4 bg-red-50 border-l-4 border-red-500 text-red-800 rounded flex items-center">
        {{ session('error') }}
    </div>
    @endif
    @error('validation')
    <div class="mb-6 p-4 bg-red-50 border-l-4 border-red-500 text-red-800 rounded flex items-center">
        {{ $message }}
    </div>
    @enderror
    @error('location_scheme_id')
    <div class="mb-6 p-4 bg-red-50 border-l-4 border-red-500 text-red-800 rounded flex items-center">
        {{ $message }}
    </div>
    @enderror
    <div class="mb-6 flex flex-col md:flex-row justify-between items-start md:items-center gap-4">
        <div class="flex items-center space-x-3">
            <span class="text-md font-medium text-gray-600">Capacity Type:</span>
            <div class="flex rounded-lg border border-gray-300 overflow-hidden">
                @foreach(['full_scheme' => 'Full Scheme', 'location' => 'Location Wise', 'user' => 'User Wise'] as $value => $label)
                <button type="button"
                    wire:click="$set('capacity_type', '{{ $value }}')"
                    class="px-4 py-2 text-sm font-medium transition-colors cursor-pointer {{ $loop->first ? '' : 'border-l border-gray-300' }} {{ $capacity_type === $value ? 'bg-blue-600 text-white' : 'bg-white text-gray-700 hover:bg-gray-50' }}">
                    {{ $label }}
                </button>
                @endforeach
            </div>
        </div>

        <button type="button"
            wire:click="$dispatch('open-partially-open-modal')"
            class="px-4 py-2 bg-amber-600 hover:bg-amber-700 text-white text-sm font-semibold rounded-lg shadow-sm transition-colors cursor-pointer flex items-center gap-2">
            <span>Partially Open</span>
        </button>
    </div>
    {{-- Top Controls (Fixed Action Type slot prevents column jump/flicker on tab switch) --}}
    <div class="mb-4 grid grid-cols-1 md:grid-cols-3 gap-4">
        <div>
            <x-form.select name="action_type" label="Action Type" wire:model.live="action_type" required>
                <option value="">-- Select Action Type --</option>
                @foreach($appTypeOptions as $key => $label)
                <option value="{{ $key }}">{{ $label }}</option>
                @endforeach
            </x-form.select>
        </div>

        @if($capacity_type === 'location')
            <div wire:key="filter-location-scheme">
                <x-form.select name="location_scheme_id" label="Scheme" wire:model.live="location_scheme_id" required>
                    <option value="">-- Select Scheme --</option>
                    @foreach ($schemes as $scheme)
                    <option value="{{ $scheme->id }}">
                        {{ $scheme->name }}
                    </option>
                    @endforeach
                </x-form.select>
            </div>
        @elseif($capacity_type === 'user')
            <div wire:key="filter-user-scheme">
                <x-form.select name="user_scheme_id" label="Scheme" wire:model.live="user_scheme_id" required>
                    <option value="">-- Select Scheme --</option>
                    @foreach ($schemes as $scheme)
                    <option value="{{ $scheme->id }}">
                        {{ $scheme->name }}
                    </option>
                    @endforeach
                </x-form.select>
            </div>
        @endif
    </div>
    {{-- Location Wise View --}}
    @if($capacity_type === 'location')
    <div wire:key="panel-location">
        @if($location_scheme_id && $action_type !=='')
        {{-- Location Tabs --}}
        <x-location-tabs :location-level="$location_level" set-method="setLocationLevel" />
        {{-- Filters Row --}}
        <div class="mb-4 grid grid-cols-3 gap-4">
            <div>
                <x-form.select name="district_id" label="District" wire:model.live="district_id" :required="$location_level !== 'district'">
                    <option value="">{{ $location_level === 'district' ? '-- All District --' : '-- Select District --' }}</option>
                    @foreach ($districts as $district)
                    <option value="{{ $district->id }}">
                        {{ $district->name }}
                    </option>
                    @endforeach
                </x-form.select>
            </div>

            <div x-show="location_level === 'block' || location_level === 'gp'">
                <x-form.select name="block_id" label="Block" wire:model.live="block_id" :required="$location_level === 'gp'">
                    <option value="">{{ $location_level === 'gp' ? '-- Select Block --' : '-- All Block --' }}</option>
                    @foreach ($blocks as $block)
                    <option value="{{ $block->id }}">
                        {{ $block->name }}
                    </option>
                    @endforeach
                </x-form.select>
            </div>

            <div x-show="location_level === 'sub_district'">
                <x-form.select name="sub_district_id" label="Sub District" wire:model.live="sub_district_id">
                    <option value="">-- All Sub District --</option>
                    @foreach ($subdivisions as $subdivision)
                    <option value="{{ $subdivision->id }}">
                        {{ $subdivision->name }}
                    </option>
                    @endforeach
                </x-form.select>
            </div>

            <div x-show="location_level === 'municipality' || location_level === 'ward'">
                <x-form.select name="municipality_id" label="Municipality" wire:model.live="municipality_id" :required="$location_level === 'ward'">
                    <option value="">{{ $location_level === 'ward' ? '-- Select Municipality --' : '-- All Municipality --' }}</option>
                    @foreach ($municipalities as $muni)
                    <option value="{{ $muni->id }}">
                        {{ $muni->name }}
                    </option>
                    @endforeach
                </x-form.select>
            </div>

            <div x-show="location_level === 'gp'">
                <x-form.select name="gp_id" label="Gram Panchayat" wire:model.live="gp_id">
                    <option value="">-- All GP --</option>
                    @foreach ($gps as $gp)
                    <option value="{{ $gp->id }}">
                        {{ $gp->name }}
                    </option>
                    @endforeach
                </x-form.select>
            </div>

            <div x-show="location_level === 'ward'">
                <x-form.select name="ward_id" label="Ward" wire:model.live="ward_id">
                    <option value="">-- All Ward --</option>
                    @foreach ($wards as $ward)
                    <option value="{{ $ward->id }}">
                        {{ $ward->name }}
                    </option>
                    @endforeach
                </x-form.select>
            </div>
        </div>

        @include('livewire.scheme-capacity._cap-filters-and-bulk', [
            'totalFiltered' => $filteredLocations->count(),
            'showSchemeMultiSelect' => false,
            'schemesFilterList' => $schemesFilterList,
            'selectedCapIds' => $selectedCapIds,
            'searchPlaceholder' => 'Search location name, code, extra condition...',
        ])

        {{-- Locations Table --}}

        <x-capacity-table
            :items="$filteredLocations"
            :type="$location_level"
            :locationLevel="$location_level"
            data="locations_data"
            saveMethod="saveLocation"
            deleteMethod="deleteLocationCapacity"
            titleField="name"
            subtitleField="id"
            subtitlePrefix="Code: "
            :disabled="!$location_scheme_id"
            :selectable="true"
            :showExtraCondition="true" />
        @endif
    </div>
    @elseif($capacity_type === 'full_scheme')
    {{-- Full Scheme View --}}
    <div wire:key="panel-full-scheme">
        @if($action_type !== '')
        @include('livewire.scheme-capacity._cap-filters-and-bulk', [
            'totalFiltered' => $filteredSchemes->count(),
            'showSchemeMultiSelect' => true,
            'schemesFilterList' => $schemesFilterList,
            'selectedCapIds' => $selectedCapIds,
            'searchPlaceholder' => 'Search scheme name, ID, extra condition...',
        ])

        <x-capacity-table
            :items="$filteredSchemes"
            type="scheme"
            data="schemes_data"
            saveMethod="saveScheme"
            deleteMethod="deleteSchemeCapacity"
            titleField="name"
            subtitleField="id"
            subtitlePrefix="ID: "
            :selectable="true"
            :showExtraCondition="true" />
        @endif
    </div>
    @elseif($capacity_type === 'user')
    {{-- User Wise View --}}
    <div wire:key="panel-user">
        @if($user_scheme_id && $action_type !== '')
        @include('livewire.scheme-capacity._cap-filters-and-bulk', [
            'totalFiltered' => $filteredUsers->count(),
            'showSchemeMultiSelect' => false,
            'schemesFilterList' => $schemesFilterList,
            'selectedCapIds' => $selectedCapIds,
            'searchPlaceholder' => 'Search user name, email, ID, extra condition...',
        ])

        <x-capacity-table
            :items="$filteredUsers"
            type="user"
            locationLevel="User"
            data="users_data"
            saveMethod="saveUser"
            deleteMethod="deleteUserCapacity"
            titleField="name"
            subtitleField="email"
            subtitlePrefix=""
            :disabled="!$user_scheme_id"
            :selectable="true"
            :showExtraCondition="true" />
        @endif
    </div>
    @endif

    {{-- Partially Open Rules Table --}}
    <div class="mt-10 border-t border-gray-200 pt-6 space-y-4">
        <div class="flex items-center justify-between">
            <div>
                <h3 class="text-base font-bold text-gray-800">Partially Open Rules (Aadhaar Whitelist &amp; Count Limit)</h3>
                <p class="text-xs text-gray-500">Targeted overrides allowing specific Aadhaar numbers up to a configured count when a scheme is restricted.</p>
            </div>
        </div>

        {{-- Filter & Search Bar --}}
        <div class="bg-gray-50/80 border border-gray-200 rounded-xl p-4 space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-200/80 pb-3">
                <span class="text-xs font-bold text-gray-700 uppercase tracking-wide">Filters &amp; Search</span>
                <button type="button" wire:click="resetPartialFilters"
                        class="px-3 py-1 bg-white hover:bg-slate-100 text-slate-700 border border-slate-300 rounded-lg text-xs font-semibold cursor-pointer">
                    Reset Filters
                </button>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1">Search</label>
                    <input type="text" wire:model.live.debounce.300ms="partialSearch" placeholder="Scheme, Aadhaar last-4, remarks..."
                           class="w-full rounded-lg border border-gray-300 px-3 py-1.5 text-sm bg-white">
                </div>
                <div>
                    <x-form.multiselect
                        label="Scheme"
                        labelClass="block text-xs font-semibold text-gray-600 mb-1"
                        placeholder="All Schemes"
                        :options="$schemesFilterList"
                        wire:model.live="partialFilterSchemeIds" />
                </div>
                <div>
                    <x-form.multiselect
                        label="Action Type"
                        labelClass="block text-xs font-semibold text-gray-600 mb-1"
                        placeholder="All Actions"
                        :options="$appTypeOptions"
                        wire:model.live="partialFilterActionTypes" />
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1">Entry Type</label>
                    <select wire:model.live="partialFilterEntryType" class="w-full rounded-lg border border-gray-300 px-2.5 py-1.5 text-sm bg-white">
                        <option value="">All Entry Types</option>
                        <option value="0">All (Normal &amp; DS)</option>
                        <option value="1">Normal Entry Only</option>
                        <option value="2">DS Entry Only</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1">Status</label>
                    <select wire:model.live="partialFilterActive" class="w-full rounded-lg border border-gray-300 px-2.5 py-1.5 text-sm bg-white">
                        <option value="">All</option>
                        <option value="1">Active</option>
                        <option value="0">Inactive</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1">Per Page</label>
                    <select wire:model.live="partialPerPage" class="w-full rounded-lg border border-gray-300 px-2.5 py-1.5 text-sm bg-white">
                        <option value="10">10</option>
                        <option value="25">25</option>
                        <option value="50">50</option>
                    </select>
                </div>
            </div>
        </div>

        {{-- Bulk Actions Bar --}}
        @if($partiallyOpenRules->total() > 0)
            <div class="flex flex-wrap items-center justify-between gap-3 bg-amber-50/70 border border-amber-200 rounded-xl px-4 py-2.5">
                <div class="flex flex-wrap items-center gap-2">
                    @if(count($selectedPartialIds) > 0)
                        <span class="text-xs font-bold text-amber-900 mr-1">{{ count($selectedPartialIds) }} selected:</span>
                        <button type="button" wire:click="bulkSetPartialActiveSelected(true)"
                                class="px-2.5 py-1 bg-emerald-600 hover:bg-emerald-700 text-white rounded text-xs font-semibold cursor-pointer">
                            Enable Selected
                        </button>
                        <button type="button" wire:click="bulkSetPartialActiveSelected(false)"
                                class="px-2.5 py-1 bg-slate-600 hover:bg-slate-700 text-white rounded text-xs font-semibold cursor-pointer">
                            Disable Selected
                        </button>
                        <button type="button" @click="openBulkDeletePartialModal('selected', {{ count($selectedPartialIds) }})"
                                class="px-2.5 py-1 bg-rose-600 hover:bg-rose-700 text-white rounded text-xs font-semibold cursor-pointer">
                            Delete Selected
                        </button>
                    @else
                        <span class="text-xs text-gray-600">Select rows for bulk actions, or act on all {{ $partiallyOpenRules->total() }} filtered rule(s):</span>
                    @endif
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <button type="button" wire:click="bulkSetPartialActiveFiltered(true)"
                            class="px-2.5 py-1 bg-white hover:bg-emerald-50 text-emerald-700 border border-emerald-300 rounded text-xs font-semibold cursor-pointer">
                        Enable Filtered
                    </button>
                    <button type="button" wire:click="bulkSetPartialActiveFiltered(false)"
                            class="px-2.5 py-1 bg-white hover:bg-slate-100 text-slate-700 border border-slate-300 rounded text-xs font-semibold cursor-pointer">
                        Disable Filtered
                    </button>
                    <button type="button" @click="openBulkDeletePartialModal('filtered', {{ $partiallyOpenRules->total() }})"
                            class="px-2.5 py-1 bg-white hover:bg-rose-50 text-rose-700 border border-rose-300 rounded text-xs font-semibold cursor-pointer">
                        Delete Filtered
                    </button>
                </div>
            </div>
        @endif

        <div class="overflow-x-auto border border-gray-200 rounded-xl">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-amber-700 text-white text-xs uppercase">
                    <tr>
                        <th class="px-3 py-3 text-center w-10">
                            <input type="checkbox" wire:model.live="selectAllPartial" class="rounded border-gray-300 text-amber-600 cursor-pointer" title="Select all on this page">
                        </th>
                        <th class="px-4 py-3 text-left">Scheme</th>
                        <th class="px-4 py-3 text-left">Action</th>
                        <th class="px-4 py-3 text-center">Entry Type</th>
                        <th class="px-4 py-3 text-left">Location Scope</th>
                        <th class="px-4 py-3 text-center">Allowed Aadhaars</th>
                        <th class="px-4 py-3 text-center">Used / Limit</th>
                        <th class="px-4 py-3 text-center">Date Window</th>
                        <th class="px-4 py-3 text-center">Status</th>
                        <th class="px-4 py-3 text-center">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200 bg-white">
                    @forelse($partiallyOpenRules as $rule)
                        @php
                            $extra = is_array($rule->extra_condition) ? $rule->extra_condition : [];
                            $masks = (array) ($extra['aadhaar_masks'] ?? []);
                            $benIds = (array) ($extra['beneficiary_ids'] ?? []);
                            $actionLabel = \App\Models\SchemeCapacity::ACTION_LABELS[(int) $rule->action_type] ?? 'Unknown';
                            $entryTypeLabel = match ((int) ($rule->entry_type ?? 0)) {
                                1 => 'Normal',
                                2 => 'DS',
                                default => 'All',
                            };
                            $scopeName = $rule->model_type === \App\Models\Scheme::class
                                ? 'Full Scheme'
                                : (class_basename($rule->model_type) . ': ' . ($rule->modelable?->name ?? $rule->model_id));
                        @endphp
                        <tr class="hover:bg-amber-50/40" wire:key="partial-rule-{{ $rule->id }}">
                            <td class="px-3 py-3 text-center">
                                <input type="checkbox" wire:model.live="selectedPartialIds" value="{{ $rule->id }}"
                                       class="rounded border-gray-300 text-amber-600 cursor-pointer">
                            </td>
                            <td class="px-4 py-3 font-medium text-gray-900">{{ $rule->scheme?->name ?? ('#' . $rule->scheme_id) }}</td>
                            <td class="px-4 py-3 text-gray-700">{{ $actionLabel }}</td>
                            <td class="px-4 py-3 text-center">
                                <span class="px-2 py-0.5 rounded-full text-xs font-semibold {{ (int)($rule->entry_type ?? 0) === 1 ? 'bg-blue-100 text-blue-800' : ((int)($rule->entry_type ?? 0) === 2 ? 'bg-purple-100 text-purple-800' : 'bg-slate-100 text-slate-700') }}">
                                    {{ $entryTypeLabel }}
                                </span>
                            </td>
                            <td class="px-4 py-3 text-gray-700">{{ $scopeName }}</td>
                            <td class="px-4 py-3 text-center">
                                <div class="flex flex-wrap items-center justify-center gap-1">
                                    @if(count($masks) > 0)
                                        <span class="px-2 py-0.5 bg-amber-100 text-amber-900 rounded-full text-xs font-semibold"
                                              title="{{ implode(', ', $masks) }}">
                                            {{ count($masks) }} Aadhaar(s)
                                        </span>
                                    @endif
                                    @if(count($benIds) > 0)
                                        <span class="px-2 py-0.5 bg-indigo-100 text-indigo-900 rounded-full text-xs font-semibold"
                                              title="{{ implode(', ', $benIds) }}">
                                            {{ count($benIds) }} Ben ID(s)
                                        </span>
                                    @endif
                                    @if(count($masks) === 0 && count($benIds) === 0)
                                        <span class="px-2 py-0.5 bg-slate-100 text-slate-700 rounded-full text-xs font-medium">
                                            Any
                                        </span>
                                    @endif
                                </div>
                            </td>
                            <td class="px-4 py-3 text-center font-semibold text-gray-800">
                                {{ $rule->used_count ?? 0 }} / {{ ($rule->total_capacity !== null && $rule->total_capacity !== '') ? $rule->total_capacity : 'Unlimited' }}
                            </td>
                            <td class="px-4 py-3 text-center text-xs text-gray-600">
                                @if($rule->valid_from || $rule->valid_to)
                                    {{ $rule->valid_from?->format('d M Y H:i') ?? '...' }} &rarr; {{ $rule->valid_to?->format('d M Y H:i') ?? '...' }}
                                @else
                                    All Time
                                @endif
                            </td>
                            <td class="px-4 py-3 text-center">
                                <button type="button" wire:click="togglePartiallyOpenActive({{ $rule->id }})"
                                    role="switch"
                                    aria-checked="{{ $rule->is_active ? 'true' : 'false' }}"
                                    title="{{ $rule->is_active ? 'Active — Click to Disable' : 'Inactive — Click to Enable' }}"
                                    class="relative inline-flex h-5 w-9 shrink-0 cursor-pointer rounded-full border-2 border-transparent transition-colors duration-200 ease-in-out focus:outline-none {{ $rule->is_active ? 'bg-emerald-600' : 'bg-gray-300' }}">
                                    <span class="pointer-events-none inline-block h-4 w-4 transform rounded-full bg-white shadow ring-0 transition duration-200 ease-in-out {{ $rule->is_active ? 'translate-x-4' : 'translate-x-0' }}"></span>
                                </button>
                            </td>
                            <td class="px-4 py-3 text-center">
                                <div class="flex items-center justify-center gap-1.5">
                                    <button type="button"
                                        wire:click="$dispatch('open-partially-open-modal', { payload: { rule_id: {{ $rule->id }} } })"
                                        title="Edit" aria-label="Edit"
                                        class="p-1.5 bg-amber-100 hover:bg-amber-200 text-amber-800 border border-amber-200 rounded cursor-pointer">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                                        </svg>
                                    </button>
                                    <button type="button"
                                        wire:click="$dispatch('open-partially-open-modal', { payload: { rule_id: {{ $rule->id }}, clone: true } })"
                                        title="Clone rule" aria-label="Clone"
                                        class="p-1.5 bg-sky-100 hover:bg-sky-200 text-sky-800 border border-sky-200 rounded cursor-pointer">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z" />
                                        </svg>
                                    </button>
                                    <button type="button"
                                        @click="openDeletePartialModal({{ $rule->id }})"
                                        title="Delete" aria-label="Delete"
                                        class="p-1.5 bg-rose-100 hover:bg-rose-200 text-rose-800 border border-rose-200 rounded cursor-pointer">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                        </svg>
                                    </button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="10" class="px-4 py-6 text-center text-gray-500 text-sm">
                                No Partially Open rules configured yet.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="pt-2">
            {{ $partiallyOpenRules->links() }}
        </div>
    </div>

    {{-- Tailwind + Alpine Delete Confirmation Modal for Partially Open --}}
    <div x-show="deletePartialModalOpen" x-cloak
         class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4">
        <div class="bg-white rounded-xl shadow-xl max-w-md w-full p-6" @click.away="deletePartialModalOpen = false">
            <h4 class="text-base font-bold text-gray-900" x-text="deletePartialTitle"></h4>
            <p class="text-sm text-gray-600 mt-1" x-text="deletePartialMessage"></p>
            <div class="mt-5 flex justify-end gap-3">
                <button type="button" @click="deletePartialModalOpen = false"
                        class="px-4 py-2 rounded-lg border border-gray-300 text-sm font-semibold text-gray-700 hover:bg-gray-50 cursor-pointer">
                    Cancel
                </button>
                <button type="button" @click="confirmDeletePartial()"
                        class="px-4 py-2 rounded-lg bg-rose-600 hover:bg-rose-700 text-white text-sm font-semibold cursor-pointer">
                    Delete
                </button>
            </div>
        </div>
    </div>

    {{-- Tailwind + Alpine Bulk Reset Confirmation Modal for Standard Quotas --}}
    <div x-show="resetCapModalOpen" x-cloak
         class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 backdrop-blur-xs p-4">
        <div class="bg-white rounded-xl shadow-xl max-w-md w-full p-6" @click.away="resetCapModalOpen = false">
            <h4 class="text-base font-bold text-gray-900" x-text="resetCapTitle"></h4>
            <p class="text-sm text-gray-600 mt-1" x-text="resetCapMessage"></p>
            <div class="mt-5 flex justify-end gap-3">
                <button type="button" @click="resetCapModalOpen = false"
                        class="px-4 py-2 rounded-lg border border-gray-300 text-sm font-semibold text-gray-700 hover:bg-gray-50 cursor-pointer">
                    Cancel
                </button>
                <button type="button" @click="confirmBulkResetCap()"
                        class="px-4 py-2 rounded-lg bg-rose-600 hover:bg-rose-700 text-white text-sm font-semibold cursor-pointer">
                    Yes, Reset
                </button>
            </div>
        </div>
    </div>

    <livewire:partially-open-modal />
</div>