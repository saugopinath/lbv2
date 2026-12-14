<div>
    @if($showModal)
        <div class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4">
            <div class="bg-white rounded-2xl shadow-2xl w-full max-w-3xl max-h-[90vh] overflow-y-auto border border-gray-200" @click.away="$wire.closeModal()">
                <div class="px-6 py-4 border-b border-gray-200 flex items-center justify-between bg-amber-50/70 rounded-t-2xl">
                    <div>
                        <h3 class="text-lg font-bold text-gray-800">
                            {{ $editingRuleId ? 'Edit Partially Open Rule' : ($isCloning ? 'Clone Partially Open Rule' : 'Partially Open (Aadhaar Whitelist & Quota)') }}
                        </h3>
                        <p class="text-xs text-gray-500 mt-0.5">
                            Allow a restricted scheme/location for specific Aadhaar numbers up to the configured count limit.
                        </p>
                    </div>
                    <button type="button" wire:click="closeModal" class="text-gray-400 hover:text-gray-600 text-xl font-bold px-2 cursor-pointer">&times;</button>
                </div>

                <form wire:submit.prevent="save" class="p-6 space-y-5">
                    {{-- Scheme, Entry Type & Max Count --}}
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                        <div class="min-w-0">
                            <label class="block text-sm font-semibold text-gray-700 mb-1">
                                Scheme <span class="text-red-500">*</span>
                            </label>
                            <select wire:model.live="scheme_id" class="w-full rounded-lg border border-gray-300 pl-3 pr-7 py-2 text-sm truncate text-ellipsis focus:ring-2 focus:ring-amber-500 focus:border-amber-500">
                                <option value="">-- Select Scheme --</option>
                                @foreach($schemesList as $id => $name)
                                    <option value="{{ $id }}">{{ $name }}</option>
                                @endforeach
                            </select>
                            @error('scheme_id') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
                        </div>

                        <div class="min-w-0">
                            <label class="block text-sm font-semibold text-gray-700 mb-1">
                                Entry Type <span class="text-red-500">*</span>
                            </label>
                            <select wire:model="entry_type" class="w-full rounded-lg border border-gray-300 pl-3 pr-7 py-2 text-sm truncate text-ellipsis focus:ring-2 focus:ring-amber-500 focus:border-amber-500">
                                <option value="0">All (Normal &amp; DS)</option>
                                <option value="1">Normal Entry Only</option>
                                <option value="2">Duare Sarkar (DS) Only</option>
                            </select>
                            @error('entry_type') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
                        </div>

                        <div class="min-w-0">
                            <label class="block text-sm font-semibold text-gray-700 mb-1">
                                Max Count Limit <span class="text-xs font-normal text-gray-400">(Optional)</span>
                            </label>
                            <input type="number" min="1" wire:model="total_capacity" placeholder="Leave blank for unlimited"
                                   class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:ring-2 focus:ring-amber-500 focus:border-amber-500">
                            @error('total_capacity') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
                        </div>
                    </div>

                    {{-- Action Types --}}
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">
                            Action Type(s) <span class="text-red-500">*</span>
                        </label>
                        <div class="grid grid-cols-2 sm:grid-cols-4 gap-2">
                            @foreach([0 => 'Entry', 1 => 'Verification', 2 => 'Approval', 3 => 'Marking'] as $code => $label)
                                <label class="flex items-center gap-2 px-3 py-2 border rounded-lg cursor-pointer text-sm {{ in_array($code, $action_types) ? 'bg-amber-50 border-amber-400 text-amber-900 font-medium' : 'bg-white border-gray-200 text-gray-700' }}">
                                    @if($editingRuleId)
                                        <input type="radio" wire:model.live="action_types.0" value="{{ $code }}" class="text-amber-600 focus:ring-amber-500">
                                    @else
                                        <input type="checkbox" wire:model.live="action_types" value="{{ $code }}" class="rounded text-amber-600 focus:ring-amber-500">
                                    @endif
                                    <span>{{ $label }}</span>
                                </label>
                            @endforeach
                        </div>
                        @error('action_types') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
                    </div>

                    {{-- Location Scope --}}
                    <div class="border border-gray-200 rounded-xl p-4 bg-slate-50/60 space-y-3">
                        <div class="text-xs font-semibold uppercase tracking-wider text-gray-500">Location Scope (Optional - blank = Full Scheme)</div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-4 gap-3">
                            <div>
                                <label class="block text-xs font-medium text-gray-600 mb-1">District</label>
                                <select wire:model.live="district_id" class="w-full rounded-lg border border-gray-300 px-2.5 py-1.5 text-sm bg-white">
                                    <option value="">All Districts</option>
                                    @foreach($districtsList as $id => $name)
                                        <option value="{{ $id }}">{{ $name }}</option>
                                    @endforeach
                                </select>
                            </div>

                            <div>
                                <label class="block text-xs font-medium text-gray-600 mb-1">Area Type</label>
                                <select wire:model.live="rural_urban" @disabled($district_id === '')
                                        class="w-full rounded-lg border border-gray-300 px-2.5 py-1.5 text-sm bg-white disabled:bg-gray-100 disabled:text-gray-400">
                                    <option value="">Both</option>
                                    <option value="2">Rural</option>
                                    <option value="1">Urban</option>
                                </select>
                            </div>

                            @if((string)$rural_urban === '1')
                                <div>
                                    <label class="block text-xs font-medium text-gray-600 mb-1">Municipality</label>
                                    <select wire:model.live="municipality_id" @disabled($district_id === '')
                                            class="w-full rounded-lg border border-gray-300 px-2.5 py-1.5 text-sm bg-white disabled:bg-gray-100">
                                        <option value="">All Municipalities</option>
                                        @foreach($municipalitiesList as $id => $name)
                                            <option value="{{ $id }}">{{ $name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div>
                                    <label class="block text-xs font-medium text-gray-600 mb-1">Ward</label>
                                    <select wire:model.live="ward_id" @disabled($municipality_id === '')
                                            class="w-full rounded-lg border border-gray-300 px-2.5 py-1.5 text-sm bg-white disabled:bg-gray-100">
                                        <option value="">All Wards</option>
                                        @foreach($wardsList as $id => $name)
                                            <option value="{{ $id }}">{{ $name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            @else
                                <div>
                                    <label class="block text-xs font-medium text-gray-600 mb-1">Block</label>
                                    <select wire:model.live="block_id" @disabled($rural_urban === '')
                                            class="w-full rounded-lg border border-gray-300 px-2.5 py-1.5 text-sm bg-white disabled:bg-gray-100 disabled:text-gray-400">
                                        <option value="">All Blocks</option>
                                        @foreach($blocksList as $id => $name)
                                            <option value="{{ $id }}">{{ $name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div>
                                    <label class="block text-xs font-medium text-gray-600 mb-1">GP</label>
                                    <select wire:model.live="gp_id" @disabled($block_id === '')
                                            class="w-full rounded-lg border border-gray-300 px-2.5 py-1.5 text-sm bg-white disabled:bg-gray-100 disabled:text-gray-400">
                                        <option value="">All GPs</option>
                                        @foreach($gpsList as $id => $name)
                                            <option value="{{ $id }}">{{ $name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            @endif
                        </div>
                    </div>

                    {{-- Date & Time Window --}}
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-sm font-semibold text-gray-700 mb-1">Valid From (Optional)</label>
                            <input type="datetime-local" wire:model="valid_from" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">
                            @error('valid_from') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label class="block text-sm font-semibold text-gray-700 mb-1">Valid To (Optional)</label>
                            <input type="datetime-local" wire:model="valid_to" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">
                            @error('valid_to') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
                        </div>
                    </div>

                    {{-- Allowed Aadhaar Numbers --}}
                    @php
                        $selectedActionInts = array_map('intval', (array) $action_types);
                        $supportsBeneficiaryIds = !empty(array_intersect($selectedActionInts, [1, 2, 3]));
                        $hasEntrySelected = in_array(0, $selectedActionInts, true);
                    @endphp
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-1">
                            Allowed Aadhaar Numbers (comma-separated)
                            <span class="text-xs font-normal text-gray-400">(Optional)</span>
                        </label>
                        @if(($editingRuleId || $isCloning) && !empty($existing_masks))
                            <div class="mb-2 p-2.5 bg-amber-50 border border-amber-200 rounded-lg text-xs text-amber-900 space-y-1.5">
                                <div>
                                    <span class="font-semibold">Currently whitelisted ({{ count($existing_masks) }}):</span>
                                    {{ implode(', ', array_slice($existing_masks, 0, 8)) }}@if(count($existing_masks) > 8) ... (+{{ count($existing_masks) - 8 }} more)@endif
                                </div>
                                <div class="text-amber-700">Leave blank below to keep existing list, or enter new Aadhaar numbers to replace it.</div>
                                <label class="inline-flex items-center gap-2 font-medium text-amber-900 cursor-pointer pt-0.5">
                                    <input type="checkbox" wire:model="append_aadhaars" class="rounded border-amber-400 text-amber-600 focus:ring-amber-500">
                                    <span>Add to existing Aadhaar list (instead of replacing)</span>
                                </label>
                            </div>
                        @endif
                        <textarea rows="3" wire:model="aadhaar_numbers" placeholder="e.g. 123456789012, 987654321098"
                                  class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm font-mono focus:ring-2 focus:ring-amber-500 focus:border-amber-500"></textarea>
                        <p class="text-xs text-gray-500 mt-1">Numbers are validated and stored as encrypted/tokenized JSON (never in plaintext).</p>
                        @error('aadhaar_numbers') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
                    </div>

                    {{-- Allowed Beneficiary IDs (Verification, Approval & Marking only) --}}
                    @if($supportsBeneficiaryIds)
                        <div>
                            <label class="block text-sm font-semibold text-gray-700 mb-1">
                                Allowed Beneficiary IDs (comma-separated)
                                <span class="text-xs font-normal text-gray-400">(Optional &mdash; Verification, Approval &amp; Marking only)</span>
                            </label>
                            @if($hasEntrySelected)
                                <div class="mb-2 px-2.5 py-1.5 bg-blue-50 border border-blue-200 rounded-lg text-xs text-blue-800">
                                    <strong>Note:</strong> Entry is also selected. Beneficiary IDs only apply to Verification, Approval, and Marking and will <strong>not</strong> be saved to the Entry rule.
                                </div>
                            @endif
                            @if(($editingRuleId || $isCloning) && !empty($existing_beneficiary_ids))
                                <div class="mb-2 p-2.5 bg-amber-50 border border-amber-200 rounded-lg text-xs text-amber-900 space-y-1.5">
                                    <div>
                                        <span class="font-semibold">Currently whitelisted ({{ count($existing_beneficiary_ids) }}):</span>
                                        {{ implode(', ', array_slice($existing_beneficiary_ids, 0, 8)) }}@if(count($existing_beneficiary_ids) > 8) ... (+{{ count($existing_beneficiary_ids) - 8 }} more)@endif
                                    </div>
                                    <div class="text-amber-700">Leave blank below to keep existing list, or enter new Beneficiary IDs to replace it.</div>
                                    <label class="inline-flex items-center gap-2 font-medium text-amber-900 cursor-pointer pt-0.5">
                                        <input type="checkbox" wire:model="append_beneficiary_ids" class="rounded border-amber-400 text-amber-600 focus:ring-amber-500">
                                        <span>Add to existing Beneficiary IDs list (instead of replacing)</span>
                                    </label>
                                </div>
                            @endif
                            <textarea rows="2" wire:model="beneficiary_ids_input" placeholder="e.g. 20000001, 20000002"
                                      class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm font-mono focus:ring-2 focus:ring-amber-500 focus:border-amber-500"></textarea>
                            <p class="text-xs text-gray-500 mt-1">Must belong to existing applications for the selected scheme. Merged into the same rule JSON alongside Aadhaars without double-counting.</p>
                            @error('beneficiary_ids_input') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
                        </div>
                    @endif

                    {{-- Remarks --}}
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-1">Remarks (Optional)</label>
                        <input type="text" wire:model="remarks" placeholder="Reason or reference..."
                               class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">
                    </div>

                    {{-- Optional auto-block in Permission Settings --}}
                    @if($scheme_id !== '' && !$has_existing_block)
                        <div class="p-3 bg-indigo-50 border border-indigo-200 rounded-xl flex items-start gap-2.5 text-xs text-indigo-900">
                            <input type="checkbox" id="also_block_scheme" wire:model="also_block_scheme" class="mt-0.5 rounded text-indigo-600">
                            <label for="also_block_scheme" class="cursor-pointer">
                                <span class="font-semibold">General access for this scheme/location is not currently restricted in Permission Settings.</span>
                                Check this box to automatically restrict general access so that only this Partially Open rule is allowed.
                            </label>
                        </div>
                    @endif

                    <div class="pt-3 border-t border-gray-200 flex justify-end gap-3">
                        <button type="button" wire:click="closeModal"
                                class="px-4 py-2 rounded-lg border border-gray-300 text-gray-700 text-sm font-semibold hover:bg-gray-50 cursor-pointer">
                            Cancel
                        </button>
                        <button type="submit" wire:loading.attr="disabled" wire:target="save"
                                class="px-5 py-2 rounded-lg bg-amber-600 hover:bg-amber-700 text-white text-sm font-semibold shadow-sm cursor-pointer disabled:opacity-50">
                            <span wire:loading.remove wire:target="save">{{ $editingRuleId ? 'Update Rule' : 'Save Partially Open' }}</span>
                            <span wire:loading wire:target="save">Saving...</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>
