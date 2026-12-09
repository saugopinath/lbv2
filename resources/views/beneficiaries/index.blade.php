<x-layouts.app>
    <div class="flex-1 p-2 col-end-5 overflow-auto">
        <div class="bg-white dark:bg-gray-800 shadow-md rounded-2xl p-4">

            {{-- @can('view reports') --}}
            {{-- @if (\App\Helpers\WorkFlowPermissionHelper::canViewReport()) --}}
            <form method="POST" action="{{ route('beneficiaries_selection.search') }}">
    @csrf
                {{-- <x-form.select name="scheme" label="Scheme" required>
                    <option value="">-- Select Scheme --</option>
                    @foreach ($schemes as $scheme)
                        <option value="{{ $scheme->id }}">{{ $scheme->name }}</option>
                    @endforeach
                </x-form.select>                 --}}

                <x-form.select name="report_type" label="Report Type" required>
                    <option value="">-- Select Report Type --</option>
                    @foreach ($reporttypes as $key => $value)
                        <option value="{{ $key }}" {{ (string) request('report_type') === (string) $key ? 'selected' : '' }}>
    {{ $value }}
</option>
                    @endforeach                    
                </x-form.select>

                <x-form.select name="scheme" label="Scheme" required>
                    <option value="">-- Select Scheme --</option>
                    @foreach ($schemes as $scheme)
                       <option value="{{ $scheme->id }}" {{ (string) request('scheme') === (string) $scheme->id ? 'selected' : '' }}>
    {{ $scheme->name }}
</option>
                    @endforeach
                </x-form.select> 
                <livewire:filter-lgd-master :selection-page="true" />
              <livewire:beneficiary-selection-search />
                <div class="flex justify-end mt-4">
                    <div class="flex justify-end">
                        <x-button.primary type="submit" class="bg-blue-500 text-white whitespace-nowrap cursor-pointer"
                            x-data
                            x-on:click.prevent="
                                        Livewire.dispatch('showLoader');
                                        $el.form.submit();
                                    ">
                            GO
                        </x-button.primary>
                    </div>
                </div>
            </form>
            @if($hasResults)
    <div class="bg-white dark:bg-gray-800 shadow-xl rounded-2xl mt-4 p-4">
       <h2 class="text-xl font-semibold text-gray-700 dark:text-white mb-4">
    Beneficiary Report
</h2>

@if(in_array($searchType, ['name', 'mobile', 'bank', 'aadhaar'], true))
    <div class="flex justify-end mb-4">
        <button
            type="button"
            onclick="Livewire.dispatch('exportBeneficiaryReport')"
            class="inline-flex items-center gap-2 px-5 py-2.5
                   bg-green-600 hover:bg-green-700 text-white
                   font-semibold rounded-lg shadow-sm transition">
            Download Beneficiary Report
        </button>
    </div>
@endif

<livewire:beneficiary-table
            :reportType="$reportType"
            :schemeId="$scheme"
            :searchType="$searchType"
            :searchValue="$searchValue"
        />
    </div>
@endif
            {{-- @else --}}
            {{-- <div class="text-center py-10">
                    <h2 class="text-xl font-semibold text-red-600 mb-2">
                        Oops! You don’t have permission to view reports.
                    </h2>
                    <p class="text-gray-600">
                        Please contact your administrator to get access to report viewing.
                    </p>
                </div> --}}
            {{-- @endcan --}}
            {{-- @endif --}}

        </div>
    </div>
</x-layouts.app>
