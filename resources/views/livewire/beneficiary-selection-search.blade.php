

<div class="mt-5 p-5 bg-gray-50 dark:bg-gray-700 border border-gray-200 dark:border-gray-600 rounded-xl">

    <input type="hidden" name="search_type" value="{{ $searchType }}">
    <input type="hidden" name="search_value" value="{{ $searchValue }}">

    <h3 class="text-lg font-bold text-gray-800 dark:text-white mb-1">
        Beneficiary Search
    </h3>

    <p class="text-sm font-medium text-gray-600 dark:text-gray-300 mb-4">
        Search By:
    </p>

    <div class="w-full sm:w-1/2">
        <select
            wire:model.live="searchType"
            class="w-full border border-gray-300 dark:border-gray-500 rounded-lg px-4 py-3
                   focus:ring-2 focus:ring-blue-500 focus:border-blue-500
                   dark:bg-gray-800 dark:text-white"
        >
            <option value="">--Select--</option>

            @foreach ($searchOptions as $key => $label)
                <option value="{{ $key }}">{{ $label }}</option>
            @endforeach

        </select>
    </div>

    @if ($searchType !== '')
        <div class="mt-4">
            <input
                type="text"
                wire:model.live="searchValue"
                placeholder="Enter {{ $searchOptions[$searchType] ?? '' }}"
                class="w-full sm:w-1/2 border border-gray-300 dark:border-gray-500 rounded-lg px-4 py-3
                       focus:ring-2 focus:ring-blue-500 focus:border-blue-500
                       dark:bg-gray-800 dark:text-white">
        </div>
    @endif

</div>