<div class="max-w-7xl mx-auto py-6 px-4 sm:px-6 lg:px-8">
    <div class="bg-white shadow-xl rounded-2xl p-6 space-y-6" x-data="{
        showDeleteModal: false,
        deleteMode: 'single',
        deleteId: null,
        deleteTitle: 'Delete Rule?',
        deleteMessage: 'Are you sure you want to delete this scheme permission rule?',
        openDeleteModal(id) {
            this.deleteMode = 'single';
            this.deleteId = id;
            this.deleteTitle = 'Delete Rule?';
            this.deleteMessage = 'Are you sure you want to delete this scheme permission rule?';
            this.showDeleteModal = true;
        },
        openBulkDeleteModal(mode, count) {
            this.deleteMode = mode;
            this.deleteId = null;
            this.deleteTitle = mode === 'selected' ? 'Delete Selected Rules?' : 'Delete Filtered Rules?';
            this.deleteMessage = mode === 'selected'
                ? `Are you sure you want to delete all ${count} selected rule(s)?`
                : `Are you sure you want to delete ALL ${count} filtered rule(s)? This cannot be undone.`;
            this.showDeleteModal = true;
        },
        closeDeleteModal() {
            this.showDeleteModal = false;
            this.deleteId = null;
        },
        confirmDelete() {
            if (this.deleteMode === 'single' && this.deleteId) {
                $wire.delete(this.deleteId);
            } else if (this.deleteMode === 'selected') {
                $wire.bulkDeleteSelected();
            } else if (this.deleteMode === 'filtered') {
                $wire.bulkDeleteFiltered();
            }
            this.closeDeleteModal();
        }
    }">

        {{-- Page Header --}}
        <div class="flex flex-col md:flex-row justify-between items-start md:items-center gap-4 pb-4 border-b border-gray-200">
            <div>
                <h1 class="text-2xl font-bold text-indigo-700">Scheme Permission Settings</h1>
                <p class="text-sm text-gray-500">Restrict or selectively unlock permissions by Scheme, Location, or User.</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <button type="button" wire:click="$dispatch('open-partially-open-modal')"
                        class="px-4 py-2 bg-amber-600 hover:bg-amber-700 text-white font-medium rounded-lg shadow transition flex items-center gap-2 cursor-pointer">
                    <span>Partially Open</span>
                </button>
                <button type="button" wire:click="openCreateModal"
                        class="px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white font-medium rounded-lg shadow transition flex items-center gap-2 cursor-pointer">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path d="M12 4v16m8-8H4" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" />
                    </svg>
                    <span>Add Rule</span>
                </button>
            </div>
        </div>

        {{-- Filter Bar --}}
        <div class="bg-gray-50/80 border border-gray-200 rounded-xl p-4 space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-200/80 pb-3">
                <div class="flex items-center gap-2">
                    <svg class="w-4 h-4 text-indigo-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2.586a1 1 0 01-.293.707l-6.414 6.414a1 1 0 00-.293.707V17l-4 4v-6.586a1 1 0 00-.293-.707L3.293 7.293A1 1 0 013 6.586V4z" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" />
                    </svg>
                    <span class="text-xs font-bold text-gray-700 uppercase tracking-wide">Filters &amp; Search</span>
                </div>
                <button type="button" wire:click="resetFilters"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-white hover:bg-slate-100 text-slate-700 border border-slate-300 rounded-lg text-xs font-semibold shadow-xs transition-colors cursor-pointer">
                    Reset Filters
                </button>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">
                <div>
                    <label class="block text-xs font-medium text-gray-500 uppercase mb-1">Search</label>
                    <input type="text" wire:model.live.debounce.300ms="search"
                           placeholder="Scheme, Permission, User, Remarks..."
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-indigo-500 text-xs bg-white">
                </div>
                <div>
                    <x-form.multiselect
                        label="Scheme"
                        labelClass="block text-xs font-medium text-gray-500 uppercase mb-1"
                        placeholder="All Schemes"
                        :options="$schemesList"
                        wire:model.live="filterSchemeIds" />
                </div>
                <div>
                    <x-form.multiselect
                        label="Permission"
                        labelClass="block text-xs font-medium text-gray-500 uppercase mb-1"
                        placeholder="All Permissions"
                        :options="$permissionsList"
                        wire:model.live="filterPermissionIds" />
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-500 uppercase mb-1">Rule Type</label>
                    <select wire:model.live="filterRuleType" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-xs bg-white cursor-pointer">
                        <option value="">All Types</option>
                        <option value="1">Blocked</option>
                        <option value="0">Selective Unlock</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-500 uppercase mb-1">Status</label>
                    <select wire:model.live="filterActive" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-xs bg-white cursor-pointer">
                        <option value="">All</option>
                        <option value="1">Active Only</option>
                        <option value="0">Disabled Only</option>
                    </select>
                </div>
            </div>

            <div class="flex items-center justify-between pt-2 border-t border-gray-200/60 text-xs text-gray-500">
                <div>
                    Showing <span class="font-semibold text-gray-800">{{ $settings->firstItem() ?? 0 }}</span> to <span class="font-semibold text-gray-800">{{ $settings->lastItem() ?? 0 }}</span> of <span class="font-semibold text-gray-800">{{ $settings->total() }}</span> entries
                </div>
                <div class="flex items-center space-x-2">
                    <span>Per Page:</span>
                    <select wire:model.live="perPage" class="border border-gray-300 rounded-lg pl-2.5 pr-7 py-1 text-xs bg-white font-semibold cursor-pointer">
                        <option value="10">10</option>
                        <option value="20">20</option>
                        <option value="50">50</option>
                    </select>
                </div>
            </div>
        </div>

        {{-- Bulk Actions Toolbar --}}
        @if($settings->total() > 0)
            <div class="flex flex-wrap items-center justify-between gap-3 bg-indigo-50/70 border border-indigo-200 rounded-xl px-4 py-2.5">
                <div class="flex flex-wrap items-center gap-2">
                    @if(!empty($selectedGroups))
                        <span class="text-xs font-bold text-indigo-800 mr-1">{{ count($selectedGroups) }} selected:</span>
                        <button type="button" wire:click="bulkSetActiveSelected(true)"
                                class="px-2.5 py-1 bg-emerald-600 hover:bg-emerald-700 text-white rounded text-xs font-semibold cursor-pointer">
                            Enable Selected
                        </button>
                        <button type="button" wire:click="bulkSetActiveSelected(false)"
                                class="px-2.5 py-1 bg-slate-600 hover:bg-slate-700 text-white rounded text-xs font-semibold cursor-pointer">
                            Disable Selected
                        </button>
                        <button type="button" @click="openBulkDeleteModal('selected', {{ count($selectedGroups) }})"
                                class="px-2.5 py-1 bg-rose-600 hover:bg-rose-700 text-white rounded text-xs font-semibold cursor-pointer">
                            Delete Selected
                        </button>
                    @else
                        <span class="text-xs text-gray-500">Select rows using checkboxes for bulk actions, or act on all {{ $settings->total() }} filtered rule(s):</span>
                    @endif
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <button type="button" wire:click="bulkSetActiveFiltered(true)"
                            class="px-2.5 py-1 bg-white hover:bg-emerald-50 text-emerald-700 border border-emerald-300 rounded text-xs font-semibold cursor-pointer">
                        Enable Filtered
                    </button>
                    <button type="button" wire:click="bulkSetActiveFiltered(false)"
                            class="px-2.5 py-1 bg-white hover:bg-slate-100 text-slate-700 border border-slate-300 rounded text-xs font-semibold cursor-pointer">
                        Disable Filtered
                    </button>
                    <button type="button" @click="openBulkDeleteModal('filtered', {{ $settings->total() }})"
                            class="px-2.5 py-1 bg-white hover:bg-rose-50 text-rose-700 border border-rose-300 rounded text-xs font-semibold cursor-pointer">
                        Delete Filtered
                    </button>
                </div>
            </div>
        @endif

        {{-- Data Table --}}
        <div class="overflow-x-auto border border-gray-200 rounded-xl">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-violet-800 text-white text-xs uppercase">
                    <tr>
                        <th class="px-3 py-3 text-center w-10">
                            <input type="checkbox" wire:model.live="selectAll" class="rounded border-gray-300 text-indigo-600 cursor-pointer" title="Select all on this page">
                        </th>
                        <th class="px-4 py-3 text-left">#</th>
                        <th class="px-4 py-3 text-left">Scheme</th>
                        <th class="px-4 py-3 text-left">Permission</th>
                        <th class="px-4 py-3 text-center">Rule Type</th>
                        <th class="px-4 py-3 text-left">Scope (User / Location)</th>
                        <th class="px-4 py-3 text-center">Date Window</th>
                        <th class="px-4 py-3 text-center">Status</th>
                        <th class="px-4 py-3 text-center">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200 bg-white">
                    @forelse($settings as $index => $groupRow)
                        @php
                            $groupId = $groupRow->group_id;
                            $groupRows = $rowsByGroup->get($groupId, collect());
                            $row = $groupRows->first();
                            if (!$row) { continue; }

                            $schemeNames = $groupRows->pluck('scheme.name')->filter()->unique()->values();
                            $permNames = $groupRows->pluck('permission.name')->filter()->unique()->values();
                            $userNames = $groupRows->pluck('user.name')->filter()->unique()->values();

                            $locParts = array_filter([
                                $row->district?->name,
                                $row->subdivision?->name,
                                $row->block?->name,
                                $row->municipality?->name,
                                $row->panchayat?->name,
                                $row->ward?->name,
                            ]);
                        @endphp
                        <tr class="hover:bg-gray-50">
                            <td class="px-3 py-3 text-center">
                                <input type="checkbox" wire:model.live="selectedGroups" value="{{ $groupId }}" class="rounded border-gray-300 text-indigo-600 cursor-pointer">
                            </td>
                            <td class="px-4 py-3 text-gray-500">{{ $settings->firstItem() + $index }}</td>
                            <td class="px-4 py-3 font-medium text-gray-900">
                                <div class="flex flex-wrap gap-1">
                                    @foreach($schemeNames as $sName)
                                        <span class="px-2 py-0.5 text-xs rounded bg-indigo-50 text-indigo-700 border border-indigo-200">{{ $sName }}</span>
                                    @endforeach
                                </div>
                            </td>
                            <td class="px-4 py-3 text-gray-700 font-mono text-xs">
                                <div class="flex flex-wrap gap-1">
                                    @foreach($permNames as $pName)
                                        <span class="px-2 py-0.5 text-xs rounded bg-slate-100 text-slate-700 border border-slate-200">{{ $pName }}</span>
                                    @endforeach
                                </div>
                            </td>
                            <td class="px-4 py-3 text-center">
                                @if((int)$row->is_restricted === 1)
                                    <span class="px-2.5 py-1 text-xs font-semibold rounded-full bg-rose-100 text-rose-700">Blocked</span>
                                @else
                                    <span class="px-2.5 py-1 text-xs font-semibold rounded-full bg-emerald-100 text-emerald-700">Selective Unlock</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-xs text-gray-700 space-y-1">
                                @if($userNames->isNotEmpty())
                                    <div class="flex flex-wrap gap-1">
                                        <span class="font-semibold text-gray-600">Users:</span>
                                        @foreach($userNames as $uName)
                                            <span class="px-1.5 py-0.5 rounded bg-amber-50 text-amber-800 border border-amber-200">{{ $uName }}</span>
                                        @endforeach
                                    </div>
                                @endif
                                <div>
                                    {{ !empty($locParts) ? implode(' > ', $locParts) : ($userNames->isEmpty() ? 'Scheme-wide (All Locations & Users)' : 'All Locations') }}
                                </div>
                                @if($row->remarks)
                                    <div class="text-gray-400 italic">{{ $row->remarks }}</div>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-center text-xs text-gray-600 whitespace-nowrap">
                                @if($row->valid_from || $row->valid_to)
                                    <div>{{ $row->valid_from?->format('d M Y H:i') ?? '...' }}</div>
                                    <div class="text-gray-400">&darr;</div>
                                    <div>{{ $row->valid_to?->format('d M Y H:i') ?? '...' }}</div>
                                @else
                                    All Time
                                @endif
                            </td>
                            <td class="px-4 py-3 text-center">
                                <button type="button" wire:click="toggleActive('{{ $groupId }}')"
                                        role="switch"
                                        aria-checked="{{ $row->is_active ? 'true' : 'false' }}"
                                        title="{{ $row->is_active ? 'Active — Click to Disable' : 'Disabled — Click to Enable' }}"
                                        class="relative inline-flex h-5 w-9 shrink-0 cursor-pointer rounded-full border-2 border-transparent transition-colors duration-200 ease-in-out focus:outline-none {{ $row->is_active ? 'bg-indigo-600' : 'bg-gray-300' }}">
                                    <span class="pointer-events-none inline-block h-4 w-4 transform rounded-full bg-white shadow ring-0 transition duration-200 ease-in-out {{ $row->is_active ? 'translate-x-4' : 'translate-x-0' }}"></span>
                                </button>
                            </td>
                            <td class="px-4 py-3 text-center">
                                <div class="flex items-center justify-center gap-1.5">
                                    @if((int)$row->is_restricted === 1)
                                        <button type="button"
                                                wire:click="$dispatch('open-partially-open-modal', { payload: { scheme_id: {{ (int)$row->scheme_id }}, district_id: '{{ $row->district_id ?? '' }}', rural_urban: '{{ $row->rural_urban ?? '' }}', block_id: '{{ $row->block_id ?? '' }}', municipality_id: '{{ $row->municipality_id ?? '' }}', gp_id: '{{ $row->gp_id ?? '' }}', ward_id: '{{ $row->ward_id ?? '' }}' } })"
                                                title="Configure Partially Open"
                                                class="px-2 py-1 bg-amber-600 hover:bg-amber-700 text-white rounded text-[11px] font-semibold cursor-pointer whitespace-nowrap">
                                            Partially Open
                                        </button>
                                    @endif
                                    <button type="button" wire:click="openEditModal('{{ $groupId }}')"
                                            title="Edit" aria-label="Edit"
                                            class="p-1.5 bg-amber-100 hover:bg-amber-200 text-amber-800 border border-amber-200 rounded cursor-pointer">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                                        </svg>
                                    </button>
                                    <button type="button" wire:click="duplicateGroup('{{ $groupId }}')"
                                            title="Clone rule" aria-label="Clone"
                                            class="p-1.5 bg-sky-100 hover:bg-sky-200 text-sky-800 border border-sky-200 rounded cursor-pointer">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z" />
                                        </svg>
                                    </button>
                                    <button type="button" @click="openDeleteModal('{{ $groupId }}')"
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
                            <td colspan="9" class="px-4 py-8 text-center text-gray-500">No scheme permission rules found.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div>
            {{ $settings->links() }}
        </div>

        {{-- Create / Edit Modal --}}
        @if($showModal)
            <div class="fixed inset-0 !m-0 z-50 overflow-y-auto flex items-center justify-center bg-slate-900/60 backdrop-blur-xs p-4">
                <div class="bg-white rounded-2xl shadow-2xl w-full max-w-2xl max-h-[90vh] overflow-y-auto p-6 space-y-5">
                    <div class="flex justify-between items-center pb-3 border-b border-gray-200">
                        <h2 class="text-lg font-bold text-gray-800">
                            {{ $editingGroupId ? 'Edit Permission Setting Rule' : 'Add Permission Setting Rule' }}
                        </h2>
                        <button type="button" wire:click="closeModal" class="text-gray-400 hover:text-gray-600 cursor-pointer">&times;</button>
                    </div>

                    <form wire:submit.prevent="save" class="space-y-4">
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div>
                                <x-form.multiselect
                                    label="Scheme(s)"
                                    labelClass="block text-xs font-semibold text-gray-700 mb-1"
                                    placeholder="Select scheme(s)"
                                    :options="$schemesList"
                                    :required="true"
                                    wire:model="scheme_ids"
                                    :wire:key="'schemes-multiselect-'.($editingGroupId ?? 'new')" />
                                {{-- @error('scheme_ids') <span class="text-xs text-rose-600">{{ $message }}</span> @enderror --}}
                            </div>

                            <div>
                                <x-form.multiselect
                                    label="Permission / Action(s)"
                                    labelClass="block text-xs font-semibold text-gray-700 mb-1"
                                    placeholder="Select permission(s)"
                                    :options="$permissionsList"
                                    :required="true"
                                    wire:model="permission_ids"
                                    :wire:key="'permissions-multiselect-'.($editingGroupId ?? 'new')" />
                                {{-- @error('permission_ids') <span class="text-xs text-rose-600">{{ $message }}</span> @enderror --}}
                            </div>
                        </div>

                        {{-- Optional Expandable Permission / Action(s) Presets --}}
                        <div class="bg-slate-50 border border-gray-200 rounded-lg overflow-hidden" x-data="{ openPresets: false }">
                            <button type="button" @click="openPresets = !openPresets"
                                    class="w-full flex items-center justify-between px-3 py-2 text-left hover:bg-slate-100/80 transition-colors cursor-pointer">
                                <span class="inline-flex items-center gap-2 text-xs font-semibold text-gray-700">
                                    <svg class="w-3.5 h-3.5 text-indigo-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z" />
                                    </svg>
                                    <span>Permission / Action(s) Presets</span>
                                    <span class="text-[11px] font-normal text-gray-400">(Optional)</span>
                                    @if(!empty($quick_action_types))
                                        <span class="px-1.5 py-0.5 rounded-full bg-indigo-100 text-indigo-700 text-[10px] font-semibold">
                                            {{ count($quick_action_types) }} selected
                                        </span>
                                    @endif
                                </span>
                                <svg class="w-4 h-4 text-gray-500 transition-transform duration-150" :class="{ 'rotate-180': openPresets }"
                                     fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                                </svg>
                            </button>

                            <div x-show="openPresets" x-cloak class="px-3 pb-2.5 pt-1 border-t border-gray-200/80">
                                <div class="flex flex-wrap items-end gap-2 w-full mb-1.5">
                                    <div class="flex-1 min-w-[110px]">
                                        <label class="block text-[11px] font-medium text-gray-600 mb-0.5">Entry Type</label>
                                        <select wire:model="quick_entry_type" class="w-full rounded border border-gray-300 py-1 pl-2 pr-6 text-xs bg-white truncate text-ellipsis">
                                            <option value="0">All (Normal &amp; DS)</option>
                                            <option value="1">Normal Only</option>
                                            <option value="2">DS Only</option>
                                        </select>
                                    </div>
                                    <div class="shrink-0">
                                        <label class="block text-[11px] font-medium text-gray-600 mb-0.5">Action Types</label>
                                        <div class="flex flex-wrap items-center gap-2">
                                            @foreach([0 => 'Entry', 1 => 'Verification', 2 => 'Approval', 3 => 'Marking'] as $code => $label)
                                                <label class="shrink-0 inline-flex items-center gap-1.5 px-2.5 py-1 border border-gray-200 rounded bg-white text-xs text-gray-700 cursor-pointer hover:bg-indigo-50/50 whitespace-nowrap">
                                                    <input type="checkbox" wire:model="quick_action_types" value="{{ $code }}" class="rounded text-indigo-600">
                                                    <span>{{ $label }}</span>
                                                </label>
                                            @endforeach
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Rule Type <span class="text-rose-600">*</span></label>
                            <div class="flex gap-6">
                                <label class="inline-flex items-center gap-2 cursor-pointer">
                                    <input type="radio" wire:model="is_restricted" value="1" class="text-rose-600">
                                    <span class="text-sm font-medium text-rose-700">Block (Restrict)</span>
                                </label>
                                <label class="inline-flex items-center gap-2 cursor-pointer">
                                    <input type="radio" wire:model="is_restricted" value="0" class="text-emerald-600">
                                    <span class="text-sm font-medium text-emerald-700">Selective Unlock (Allow)</span>
                                </label>
                            </div>
                        </div>

                        <div class="border-t border-gray-200 pt-4">
                            <p class="text-xs font-bold text-gray-600 uppercase mb-3">Location Scope (Optional - leave blank for Scheme-wide)</p>
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                <div>
                                    <label class="block text-xs font-semibold text-gray-700 mb-1">District</label>
                                    <select wire:model.live="district_id" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                                        <option value="">-- All Districts --</option>
                                        @foreach($districtsList as $id => $name)
                                            <option value="{{ $id }}">{{ $name }}</option>
                                        @endforeach
                                    </select>
                                </div>

                                <div>
                                    <label class="block text-xs font-semibold text-gray-700 mb-1">Area Type</label>
                                    <select wire:model.live="rural_urban" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm disabled:bg-gray-100 disabled:text-gray-400 disabled:cursor-not-allowed" @disabled(empty($district_id))>
                                        <option value="">-- All Areas --</option>
                                        <option value="2">Rural (Block / GP)</option>
                                        <option value="1">Urban (Municipality / Ward)</option>
                                    </select>
                                </div>

                                @if((int)$rural_urban === 2)
                                    <div>
                                        <label class="block text-xs font-semibold text-gray-700 mb-1">Block</label>
                                        <select wire:model.live="block_id" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm disabled:bg-gray-100 disabled:text-gray-400 disabled:cursor-not-allowed" @disabled(empty($district_id) || empty($rural_urban))>
                                            <option value="">-- All Blocks --</option>
                                            @foreach($blocksList as $id => $name)
                                                <option value="{{ $id }}">{{ $name }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div>
                                        <label class="block text-xs font-semibold text-gray-700 mb-1">Gram Panchayat</label>
                                        <select wire:model.live="gp_id" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm disabled:bg-gray-100 disabled:text-gray-400 disabled:cursor-not-allowed" @disabled(empty($block_id))>
                                            <option value="">-- All GPs --</option>
                                            @foreach($gpsList as $id => $name)
                                                <option value="{{ $id }}">{{ $name }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                @elseif((int)$rural_urban === 1)
                                    <div>
                                        <label class="block text-xs font-semibold text-gray-700 mb-1">Municipality</label>
                                        <select wire:model.live="municipality_id" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm disabled:bg-gray-100 disabled:text-gray-400 disabled:cursor-not-allowed" @disabled(empty($district_id) || empty($rural_urban))>
                                            <option value="">-- All Municipalities --</option>
                                            @foreach($municipalitiesList as $id => $name)
                                                <option value="{{ $id }}">{{ $name }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div>
                                        <label class="block text-xs font-semibold text-gray-700 mb-1">Ward</label>
                                        <select wire:model.live="ward_id" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm disabled:bg-gray-100 disabled:text-gray-400 disabled:cursor-not-allowed" @disabled(empty($municipality_id))>
                                            <option value="">-- All Wards --</option>
                                            @foreach($wardsList as $id => $name)
                                                <option value="{{ $id }}">{{ $name }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                @endif
                            </div>
                        </div>

                        <div>
                            <div class="flex items-center justify-between mb-1">
                                <label class="block text-xs font-semibold text-gray-700">Target User(s) (Optional - leave empty for All Users)</label>
                                <span class="text-[11px] text-gray-500">
                                    {{ !empty($district_id) ? 'Filtered by selected location & office (' . count($usersList) . ')' : 'Showing all users (' . count($usersList) . ')' }}
                                </span>
                            </div>
                            <div wire:key="users-multiselect-{{ md5(json_encode($usersList)) }}">
                                <x-form.multiselect
                                    placeholder="All Users (or select specific users)"
                                    :options="$usersList"
                                    wire:model="user_ids" />
                            </div>
                            @error('user_ids') <span class="text-xs text-rose-600">{{ $message }}</span> @enderror
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <label class="block text-xs font-semibold text-gray-700 mb-1">Valid From (Optional)</label>
                                <input type="datetime-local" wire:model="valid_from" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                                @error('valid_from') <span class="text-xs text-rose-600">{{ $message }}</span> @enderror
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-gray-700 mb-1">Valid To (Optional)</label>
                                <input type="datetime-local" wire:model="valid_to" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                                @error('valid_to') <span class="text-xs text-rose-600">{{ $message }}</span> @enderror
                            </div>
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Remarks</label>
                            <textarea wire:model="remarks" rows="2" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm" placeholder="Optional reason or note..."></textarea>
                            @error('remarks') <span class="text-xs text-rose-600">{{ $message }}</span> @enderror
                        </div>

                        <div class="flex justify-end gap-3 pt-4 border-t border-gray-200">
                            <button type="button" wire:click="closeModal" class="px-4 py-2 border border-gray-300 rounded-lg text-sm font-semibold text-gray-700 hover:bg-gray-50 cursor-pointer">
                                Cancel
                            </button>
                            <button type="submit" class="px-5 py-2 bg-indigo-600 hover:bg-indigo-700 text-white rounded-lg text-sm font-semibold shadow cursor-pointer">
                                {{ $editingGroupId ? 'Update Rule' : 'Save Rule' }}
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        @endif

        {{-- Delete Confirmation Modal --}}
        <div x-show="showDeleteModal" x-cloak class="fixed inset-0 !m-0 z-50 flex items-center justify-center bg-slate-900/60 backdrop-blur-xs p-4">
            <div class="bg-white rounded-xl shadow-xl p-6 max-w-sm w-full space-y-4">
                <h3 class="text-lg font-bold text-gray-800" x-text="deleteTitle"></h3>
                <p class="text-sm text-gray-600" x-text="deleteMessage"></p>
                <div class="flex justify-end gap-3">
                    <button type="button" @click="closeDeleteModal()" class="px-4 py-2 border border-gray-300 rounded-lg text-sm font-semibold text-gray-700 cursor-pointer">Cancel</button>
                    <button type="button" @click="confirmDelete()" class="px-4 py-2 bg-rose-600 hover:bg-rose-700 text-white rounded-lg text-sm font-semibold cursor-pointer">Delete</button>
                </div>
            </div>
        </div>

        <livewire:partially-open-modal />

    </div>
</div>
