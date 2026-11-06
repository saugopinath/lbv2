<x-layouts.app>
    <div class="bg-white dark:bg-gray-800 shadow-md rounded-2xl p-4">
        <div class="bg-white dark:bg-gray-800 shadow-md rounded-2xl p-4 space-y-2 flex items-center justify-between">
            <h1 class="text-xl font-bold text-indigo-800 dark:text-white mt-2 pl-4">
                Applicant Address
            </h1>
            <x-form.back-button url="/beneficiaries_selection" />
        </div>
        <livewire:filter-lgd-master :button_show="1" />


    </div>
{{-- Beneficiary Search
<div class="bg-white shadow-xl rounded-2xl mb-4">
    <h2 class="text-xl font-semibold text-gray-700 mb-4 p-4">
        Beneficiary Search
    </h2>

    <div class="bg-white dark:bg-gray-800 shadow-md rounded p-4 space-y-4">
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
            <div>
                <label class="block text-sm font-medium mb-1">
                    Applicant Name
                </label>
                <input
                    type="text"
                    class="w-full rounded-lg border-gray-300"
                    placeholder="Enter applicant name">
            </div>

            <div>
                <label class="block text-sm font-medium mb-1">
                    Mobile Number
                </label>
                <input
                    type="text"
                    class="w-full rounded-lg border-gray-300"
                    placeholder="Enter mobile number">
            </div>

            <div>
                <label class="block text-sm font-medium mb-1">
                    Aadhaar Number
                </label>
                <input
                    type="text"
                    class="w-full rounded-lg border-gray-300"
                    placeholder="Enter Aadhaar number">
            </div>
        </div>

        <div class="flex justify-end gap-3">
            <button
                type="button"
                class="px-4 py-2 rounded-lg border border-gray-300 text-gray-700">
                Clear
            </button>

            <button
                type="button"
                class="px-4 py-2 rounded-lg bg-indigo-600 text-white">
                Search
            </button>
        </div>
    </div>
</div> --}}

{{-- Beneficiary Report --}}
<div class="bg-white shadow-xl rounded-2xl">
    <h2 class="text-xl font-semibold text-gray-700 mb-4 p-4">
        Beneficiary Report
    </h2>

    <div class="bg-white dark:bg-gray-800 shadow-md rounded p-4 space-y-4">
        <livewire:beneficiary-table
            :reportType="$reportType"
            :schemeId="$scheme"
            :searchType="$searchType"
:searchValue="$searchValue"
        />
    </div>
</div>

</x-layouts.app>