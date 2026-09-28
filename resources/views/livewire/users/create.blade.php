<div class="bg-gray-100 p-4 rounded shadow mb-4">
    @if (session()->has('success'))
        <div class="bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded mb-4">
            {{ session('success') }}
        </div>
    @endif

    <form wire:submit.prevent="submit">

        <div class="bg-white shadow-md rounded-2xl p-4 flex justify-between items-center">
            <h2 class="text-xl font-semibold text-gray-700">User</h2>
            <x-form.back-button :url="route('user-managements')" />
        </div>

        <div class="bg-white shadow-md rounded p-4 space-y-8">

            <fieldset class="border border-gray-200 rounded-xl p-4">
                <div class="grid gap-6 mt-3 md:grid-cols-3">

                    <x-form.input
                        id="name"
                        name="name"
                        label="Name"
                        required
                        wire:model="name"
                        x-on:input="$el.value = $el.value.replace(/[^A-Za-z\s]/g, '')"
                    />

                    <x-form.input
                        id="mobile"
                        name="mobile"
                        label="Mobile number"
                        required
                        wire:model.defer="mobile"
                        x-on:input="
                            $el.value = $el.value.replace(/[^0-9]/g, '').slice(0,10);
                            $wire.set('mobile', $el.value);
                        "
                    />

                    <x-form.input
                        id="email"
                        name="email"
                        type="email"
                        label="Email address"
                        required
                        wire:model="email"
                    />

                    <x-form.input
                        id="password"
                        name="password"
                        type="password"
                        label="Password"
                        required
                        wire:model="password"
                    />

                </div>
            </fieldset>


            @for ($i = 0; $i < $mappingCount; $i++)

                @if (!in_array($i, $removedMappings))

                    <fieldset
                        wire:key="mapping-{{ $i }}"
                        class="border border-gray-200 rounded-xl p-4 relative"
                    >

                        @if ($i > 0)
                            <button
                                type="button"
                                wire:click="removeMapping({{ $i }})"
                                class="absolute top-3 right-3 text-red-500 hover:text-red-700 text-xl font-bold"
                                title="Remove"
                            >
                                &times;
                            </button>
                        @endif

                        <div class="grid gap-6 mt-3 md:grid-cols-3">

                            {{-- Scheme --}}
                            <x-form.multiselect
    wire:key="scheme-{{ $i }}-{{ md5(json_encode($mappings)) }}"
    name="scheme"
    label="Scheme"
    wire:model.live="mappings.{{ $i }}.scheme"
    :options="$this->availableSchemes($i)"
    required
/>


                            {{-- Role --}}
                            <x-form.select
                                name="role"
                                id="role-{{ $i }}"
                                label="Role"
                                required
                                wire:model.live="mappings.{{ $i }}.role"
                            >
                                <option value="">----Select Role----</option>

                                @foreach ($roles as $role)
                                    <option value="{{ $role->id }}">
                                        {{ $role->name }}
                                    </option>
                                @endforeach
                            </x-form.select>


                            {{-- Office Type --}}
                            <x-form.select
                                name="mapping_level"
                                label="Office Type"
                                required
                                wire:model.live="mappings.{{ $i }}.office_type"
                            >
                                <option value="">-- Select Office Type --</option>

                                @foreach ($mapping_levels[$i] ?? [] as $mapping_level)
                                    <option value="{{ $mapping_level->office_type_id }}">
                                        {{ $mapping_level->officeType?->name }}
                                    </option>
                                @endforeach
                            </x-form.select>


                            {{-- State --}}
                            <x-form.select
                                name="state"
                                label="State"
                                required
                                wire:model.live="mappings.{{ $i }}.state"
                            >
                                <option value="">-- Select State --</option>

                                @foreach ($states as $state)
                                    <option value="{{ $state->id }}">
                                        {{ $state->name }}
                                    </option>
                                @endforeach
                            </x-form.select>


                            {{-- District --}}
                            @if (in_array($mappings[$i]['office_type'] ?? null, [153, 154]))

                                <x-form.select
                                    name="district"
                                    label="District"
                                    required
                                    wire:model.live="mappings.{{ $i }}.district"
                                >
                                    <option value="">-- Select District --</option>

                                    @foreach ($districts as $district)
                                        <option value="{{ $district->id }}">
                                            {{ $district->name }}
                                        </option>
                                    @endforeach
                                </x-form.select>

                            @endif


                            {{-- Office --}}
                            <x-form.select
                                name="office"
                                id="office-{{ $i }}"
                                label="Offices"
                                required
                                wire:model="mappings.{{ $i }}.office"
                            >
                                <option value="">-- Select Office --</option>

                                @forelse ($offices[$i] ?? [] as $office)
                                    <option value="{{ $office->id }}">
                                        {{ $office->name }}
                                    </option>
                                @empty
                                    <option disabled>
                                        No offices found for this selection
                                    </option>
                                @endforelse
                            </x-form.select>

                        </div>
                    </fieldset>

                @endif

            @endfor


            {{-- Add More --}}
            <div class="flex justify-end mt-6">
                <x-button.primary
                    type="button"
                    wire:click="addMapping"
                >
                    Add More
                </x-button.primary>
            </div>


            {{-- Create / Reset --}}
            <div class="flex items-center mt-6 gap-3">

                <x-button.primary
                    type="submit"
                    class="bg-blue-500 text-white whitespace-nowrap cursor-pointer"
                >
                    Create
                </x-button.primary>

                <x-button.success
                    class="bg-blue-500 text-white whitespace-nowrap cursor-pointer"
                    wire:click="updateReset"
                >
                    Reset
                </x-button.success>

            </div>

        </div>
    </form>
</div>