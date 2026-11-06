<x-layouts.app>
    <div class="flex-1 p-2 col-end-5 overflow-auto">
        <div class="bg-white dark:bg-gray-800 shadow-md rounded-2xl p-4">

            {{-- @can('view reports') --}}
            {{-- @if (\App\Helpers\WorkFlowPermissionHelper::canViewReport()) --}}
            <form method="GET" action="{{ route('beneficiaries_selection.index') }}">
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
               <div x-data="{ searchType: '', searchValue: '' }"
    class="mt-5 p-5 bg-gray-50 dark:bg-gray-700 border border-gray-200 dark:border-gray-600 rounded-xl">
    <input type="hidden" name="search_type" :value="searchType">
    <input type="hidden" name="search_value" :value="searchValue">
    <h3 class="text-lg font-bold text-gray-800 dark:text-white mb-1">
        Beneficiary Search
    </h3>

    <p class="text-sm font-medium text-gray-600 dark:text-gray-300 mb-4">
        Search By:
    </p>

   <div class="w-full sm:w-1/2">
    <select
        x-model="searchType"
        @change="searchValue = ''"
        class="w-full border border-gray-300 dark:border-gray-500 rounded-lg px-4 py-3
               focus:ring-2 focus:ring-blue-500 focus:border-blue-500
               dark:bg-gray-800 dark:text-white"
    >
        <option value="">--Select--</option>
        <option value="name">Applicant Name</option>
        <option value="mobile">Mobile Number</option>
        <option value="aadhaar">Aadhaar Number</option>
        <option value="bank">Bank Account Number</option>
    </select>
</div>

    <div x-show="searchType !== ''" x-cloak class="mt-4">
        <input type="text"
            x-model="searchValue"
            :placeholder="'Enter ' + {
                name: 'Applicant Name',
                mobile: 'Mobile Number',
                aadhaar: 'Aadhaar Number',
                bank: 'Bank Account Number'
            }[searchType]"
            class="w-full sm:w-1/2 border border-gray-300 dark:border-gray-500 rounded-lg px-4 py-3
                   focus:ring-2 focus:ring-blue-500 focus:border-blue-500
                   dark:bg-gray-800 dark:text-white">
    </div>
</div>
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
