<x-layouts.app>
    <div class="bg-white dark:bg-gray-800 shadow-md rounded-xl p-2 space-x-2">
        <div class="px-2 py-2">
            <h1 class="text-2xl font-bold text-indigo-800 dark:text-white">Scheme Capacity Configuration</h1>
            <p class="text-sm text-gray-500 dark:text-gray-400">Configure quota limits and Partially Open Aadhaar exceptions by Scheme, Location, or User.</p>
        </div>
    </div>
    <div class="bg-white dark:bg-gray-800 shadow-md rounded-xl p-2 space-x-2">
        <livewire:scheme-capacity.scheme-capacity-form />
    </div>
</x-layouts.app>