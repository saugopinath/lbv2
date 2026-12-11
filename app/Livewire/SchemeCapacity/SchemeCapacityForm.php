<?php

namespace App\Livewire\SchemeCapacity;

use App\Helpers\SchemeCapacityHelper;
use App\Helpers\SchemeLookupHelper;
use App\Helpers\WorkFlowPermissionHelper;
use App\Models\Block;
use App\Models\District;
use App\Models\Municipality;
use App\Models\Panchayat;
use App\Models\Scheme;
use App\Models\SchemeCapacity;
use App\Models\Subdivision;
use App\Models\User;
use App\Models\Ward;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithPagination;

class SchemeCapacityForm extends Component
{
    use WithPagination;

    public $capacity_type = 'full_scheme';
    public $action_type = '';
    public $location_level = 'district';

    // Filters
    public $district_id;
    public $block_id;
    public $sub_district_id;
    public $municipality_id;
    public $gp_id;
    public $ward_id;
    public $location_scheme_id;
    public $user_scheme_id;
    public $appTypeOptions = [];

    // Standard Quota Filters & Selection (Full Scheme / Location / User)
    public string $capSearch = '';
    public array $capFilterSchemeIds = [];
    public string $capFilterConfigured = '';
    public string $capFilterEntryType = '';
    public $capFilterMinCapacity = '';
    public $capFilterMaxCapacity = '';
    public string $capFilterWindowStatus = '';
    public $capFilterValidFrom = '';
    public $capFilterValidTo = '';
    public array $selectedCapIds = [];
    public bool $selectAllCap = false;

    // Data holders
    public $schemes = [];
    public $districts = [];
    public $blocks = [];
    public $subdivisions = [];
    public $municipalities = [];
    public $gps = [];
    public $wards = [];
    public $schemes_data = [];
    public $locations_data = [];
    public $users_data = [];

    // Partially Open Filters, Selection & Pagination
    public string $partialSearch = '';
    public array $partialFilterSchemeIds = [];
    public array $partialFilterActionTypes = [];
    public string $partialFilterEntryType = '';
    public string $partialFilterActive = '';
    public int $partialPerPage = 10;
    public array $selectedPartialIds = [];
    public bool $selectAllPartial = false;

    protected $paginationTheme = 'tailwind';

    public function mount()
    {
        if (!$this->isAuthorized()) {
            session()->flash('error', 'Oops! You do not have permission to manage scheme capacity.');
            return redirect()->route('dashboard');
        }

        $this->schemes = $this->mapIdNameObjects(SchemeLookupHelper::getActiveSchemesList());
        $this->districts = $this->mapIdNameObjects(SchemeLookupHelper::getDistrictsList());
        $this->appTypeOptions = [
            '0' => 'Entry',
            '1' => 'Verification',
            '2' => 'Approval',
            '3' => 'Marking',
        ];
        $this->resetSchemesData();
    }

    private function isAuthorized(): bool
    {
        return WorkFlowPermissionHelper::isSuperAdmin() || WorkFlowPermissionHelper::canSchemeCapacitySetting();
    }

    private function authorizeMutation(): bool
    {
        if ($this->isAuthorized()) {
            return true;
        }
        $this->dispatch('toastr', ['type' => 'error', 'message' => 'Unauthorized action.']);
        return false;
    }

    private function mapIdNameObjects(array $idNameMap)
    {
        return collect($idNameMap)
            ->map(fn($name, $id) => (object) ['id' => (int) $id, 'name' => $name])
            ->values();
    }

    #[On('partially-open-saved')]
    public function onPartiallyOpenSaved(): void
    {
        // Triggers re-render of Partially Open table
    }

    private function resetSchemesData()
    {
        $ids = collect($this->schemes)->pluck('id')->all();
        $grouped = $this->fetchExistingCapacityDataBatch(null, Scheme::class, $ids, true);

        $this->schemes_data = [];
        foreach ($this->schemes as $scheme) {
            $this->schemes_data[$scheme->id] = $grouped[$scheme->id] ?? $this->getEmptyRow();
        }
    }

    public function updatedActionType($value)
    {
        $this->clearCapSelection();
        $this->resetSchemesData();
        $this->loadLocationsData();
        $this->loadUsersData();
    }

    private function getEmptyRow()
    {
        return [
            'entry_type' => '',
            'total_capacity' => '',
            'normal_capacity' => '',
            'ds_capacity' => '',
            'valid_from' => '',
            'valid_to' => '',
            'extra_condition' => '',
        ];
    }

    public function resetRowCapacities($dataArrayName, $index)
    {
        // if (isset($this->{$dataArrayName}[$index])) {
        //     $this->{$dataArrayName}[$index]['total_capacity'] = '';
        //     $this->{$dataArrayName}[$index]['normal_capacity'] = '';
        //     $this->{$dataArrayName}[$index]['ds_capacity'] = '';
        // }
    }

    /* ---------------- Location Handling ---------------- */

    public function setLocationLevel($level)
    {
        $this->location_level = $level;
        $this->resetLocationFilters();
        $this->loadLocationsData();
    }

    private function resetLocationFilters()
    {
        $this->district_id = null;
        $this->block_id = null;
        $this->sub_district_id = null;
        $this->municipality_id = null;
        $this->gp_id = null;
        $this->ward_id = null;
        $this->blocks = [];
        $this->subdivisions = [];
        $this->municipalities = [];
        $this->gps = [];
        $this->wards = [];
    }

    public function updatedDistrictId($districtId)
    {
        $this->block_id = null;
        $this->sub_district_id = null;
        $this->municipality_id = null;
        $this->gp_id = null;
        $this->ward_id = null;
        $this->gps = [];
        $this->wards = [];

        if (in_array($this->location_level, ['block', 'gp'], true) && $districtId) {
            $this->blocks = $this->mapIdNameObjects(SchemeLookupHelper::getBlocksByDistrict((int) $districtId));
        }

        if ($this->location_level === 'sub_district' && $districtId) {
            $this->subdivisions = $this->mapIdNameObjects(SchemeLookupHelper::getSubdivisionsByDistrict((int) $districtId));
        }

        if (in_array($this->location_level, ['municipality', 'ward'], true) && $districtId) {
            $this->municipalities = $this->mapIdNameObjects(SchemeLookupHelper::getMunicipalitiesByDistrict((int) $districtId));
        }

        $this->loadLocationsData();
    }

    public function updatedBlockId($blockId)
    {
        $this->gp_id = null;
        $this->gps = [];

        if ($this->location_level === 'gp' && $blockId) {
            $this->gps = $this->mapIdNameObjects(SchemeLookupHelper::getPanchayatsByBlock((int) $blockId));
        }

        $this->loadLocationsData();
    }

    public function updatedSubDistrictId()
    {
        $this->loadLocationsData();
    }

    public function updatedMunicipalityId($municipalityId)
    {
        $this->ward_id = null;
        $this->wards = [];

        if ($this->location_level === 'ward' && $municipalityId) {
            $this->wards = $this->mapIdNameObjects(SchemeLookupHelper::getWardsByMunicipality((int) $municipalityId));
        }

        $this->loadLocationsData();
    }

    public function updatedGpId()
    {
        $this->loadLocationsData();
    }

    public function updatedWardId()
    {
        $this->loadLocationsData();
    }

    private function loadLocationsData()
    {
        $this->clearCapSelection();

        if (!$this->location_scheme_id || $this->action_type === '' || $this->action_type === null) {
            $this->locations_data = [];
            return;
        }

        $locations = $this->getLocations();
        $modelType = $this->getLocationModelType();
        $grouped = $this->fetchExistingCapacityDataBatch(
            (int) $this->location_scheme_id,
            $modelType,
            $locations->pluck('id')->all()
        );

        $this->locations_data = [];
        foreach ($locations as $location) {
            $this->locations_data[$location->id] = $grouped[$location->id] ?? $this->getEmptyRow();
        }
    }

    private function getLocationModelType(): ?string
    {
        return match ($this->location_level) {
            'district' => District::class,
            'block' => Block::class,
            'sub_district' => Subdivision::class,
            'municipality' => Municipality::class,
            'gp' => Panchayat::class,
            'ward' => Ward::class,
            default => null,
        };
    }

    private function loadUsersData()
    {
        if ($this->capacity_type !== 'user' || !$this->user_scheme_id || $this->action_type === '' || $this->action_type === null) {
            $this->users_data = [];
            return;
        }

        $users = $this->getUsers();
        $grouped = $this->fetchExistingCapacityDataBatch(
            (int) $this->user_scheme_id,
            User::class,
            $users->pluck('id')->all()
        );

        $this->users_data = [];
        foreach ($users as $user) {
            $this->users_data[$user->id] = $grouped[$user->id] ?? $this->getEmptyRow();
        }
    }

    public function updatedUserSchemeId()
    {
        $this->clearCapSelection();
        $this->loadUsersData();
    }

    private function fetchExistingCapacityData($schemeId, $modelType, $modelId)
    {
        if ($this->action_type === null || $this->action_type === '') {
            return $this->getEmptyRow();
        }

        $capacities = SchemeCapacity::standardQuota()
            ->select(['scheme_id', 'model_id', 'entry_type', 'total_capacity', 'valid_from', 'valid_to', 'extra_condition'])
            ->where('scheme_id', $schemeId)
            ->where('model_type', $modelType)
            ->where('model_id', $modelId)
            ->where('action_type', $this->action_type)
            ->where('is_active', true)
            ->get();

        return $this->mapCapacitiesToRow($capacities);
    }

    private function fetchExistingCapacityDataBatch(?int $schemeId, ?string $modelType, array $modelIds, bool $matchSchemeToModel = false): array
    {
        if ($this->action_type === null || $this->action_type === '' || !$modelType || empty($modelIds)) {
            return [];
        }

        $modelIds = array_values(array_unique(array_map('intval', $modelIds)));
        $grouped = [];

        foreach (array_chunk($modelIds, 500) as $chunk) {
            $query = SchemeCapacity::standardQuota()
                ->select(['scheme_id', 'model_id', 'entry_type', 'total_capacity', 'valid_from', 'valid_to', 'extra_condition'])
                ->where('model_type', $modelType)
                ->whereIn('model_id', $chunk)
                ->where('action_type', $this->action_type)
                ->where('is_active', true);

            if ($matchSchemeToModel) {
                $query->whereIn('scheme_id', $chunk);
            } else {
                if (!$schemeId) {
                    return [];
                }
                $query->where('scheme_id', $schemeId);
            }

            foreach ($query->get()->groupBy('model_id') as $mId => $group) {
                $grouped[(int) $mId] = $this->mapCapacitiesToRow($group);
            }
        }

        return $grouped;
    }

    private function mapCapacitiesToRow($capacities): array
    {
        if ($capacities->isEmpty()) {
            return $this->getEmptyRow();
        }

        $row = $this->getEmptyRow();
        $anyEntry = $capacities->where('entry_type', 0)->first();
        if ($anyEntry) {
            $row['entry_type'] = '0';
            $row['total_capacity'] = $anyEntry->total_capacity;
            $row['valid_from'] = $anyEntry->valid_from ? $anyEntry->valid_from->format('Y-m-d\TH:i') : '';
            $row['valid_to'] = $anyEntry->valid_to ? $anyEntry->valid_to->format('Y-m-d\TH:i') : '';
            $row['extra_condition'] = is_array($anyEntry->extra_condition) ? ($anyEntry->extra_condition['note'] ?? '') : ($anyEntry->extra_condition ?? '');
            return $row;
        }

        $normalEntry = $capacities->where('entry_type', 1)->first();
        $dsEntry = $capacities->where('entry_type', 2)->first();

        $firstEntry = $normalEntry ?? $dsEntry;
        if ($firstEntry) {
            $row['valid_from'] = $firstEntry->valid_from ? $firstEntry->valid_from->format('Y-m-d\TH:i') : '';
            $row['valid_to'] = $firstEntry->valid_to ? $firstEntry->valid_to->format('Y-m-d\TH:i') : '';
            $row['extra_condition'] = is_array($firstEntry->extra_condition) ? ($firstEntry->extra_condition['note'] ?? '') : ($firstEntry->extra_condition ?? '');
        }

        if ($normalEntry && $dsEntry) {
            $row['entry_type'] = 'both';
            $row['normal_capacity'] = $normalEntry->total_capacity;
            $row['ds_capacity'] = $dsEntry->total_capacity;
        } elseif ($normalEntry) {
            $row['entry_type'] = '1';
            $row['normal_capacity'] = $normalEntry->total_capacity;
        } elseif ($dsEntry) {
            $row['entry_type'] = '2';
            $row['ds_capacity'] = $dsEntry->total_capacity;
        }

        return $row;
    }

    private function getLocations()
    {
        if ($this->location_level === 'district') {
            return $this->district_id
                ? District::select(['id', 'name'])->where('id', $this->district_id)->get()
                : District::select(['id', 'name'])->orderBy('name')->get();
        }

        if ($this->location_level === 'block') {
            if (!$this->district_id) {
                return collect();
            }
            return Block::select(['id', 'name'])
                ->where('district_id', $this->district_id)
                ->when($this->block_id, fn($q) => $q->where('id', $this->block_id))
                ->orderBy('name')
                ->get();
        }

        if ($this->location_level === 'sub_district') {
            if (!$this->district_id) {
                return collect();
            }
            return Subdivision::select(['id', 'name'])
                ->where('district_id', $this->district_id)
                ->when($this->sub_district_id, fn($q) => $q->where('id', $this->sub_district_id))
                ->orderBy('name')
                ->get();
        }

        if ($this->location_level === 'municipality') {
            if (!$this->district_id) {
                return collect();
            }
            $subIds = Subdivision::where('district_id', $this->district_id)->pluck('id');
            return Municipality::select(['id', 'name'])
                ->whereIn('subdivision_id', $subIds)
                ->when($this->municipality_id, fn($q) => $q->where('id', $this->municipality_id))
                ->orderBy('name')
                ->get();
        }

        if ($this->location_level === 'gp') {
            if (!$this->block_id || (int) $this->block_id > 32767) {
                return collect();
            }
            return Panchayat::select(['id', 'name'])
                ->where('block_id', (int) $this->block_id)
                ->when($this->gp_id, fn($q) => $q->where('id', $this->gp_id))
                ->orderBy('name')
                ->get();
        }

        if ($this->location_level === 'ward') {
            if (!$this->municipality_id) {
                return collect();
            }
            return Ward::select(['id', 'name'])
                ->where('municipality_id', (int) $this->municipality_id)
                ->when($this->ward_id, fn($q) => $q->where('id', $this->ward_id))
                ->orderBy('name')
                ->get();
        }

        return collect();
    }

    private function getUsers()
    {
        if ($this->capacity_type !== 'user') {
            return collect();
        }

        return User::select('id', 'name', 'email')
            ->orderBy('name')
            ->limit(100)
            ->get();
    }

    /* ---------------- Helper Methods ---------------- */

    private function getCapacityTypeValue(): int
    {
        return match ($this->capacity_type) {
            'full_scheme' => SchemeCapacity::CAPACITY_FULL_SCHEME,
            'location' => SchemeCapacity::CAPACITY_LOCATION,
            'user' => SchemeCapacity::CAPACITY_USER,
            default => SchemeCapacity::CAPACITY_FULL_SCHEME,
        };
    }

    public function isResetDisabled($dataArrayName, $index, $globalDisabled)
    {
        if ($globalDisabled) {
            return true;
        }

        $rowData = $this->{$dataArrayName}[$index] ?? [];

        $entryType = (string)($rowData['entry_type'] ?? '');
        $total = (string)($rowData['total_capacity'] ?? '');
        $normal = (string)($rowData['normal_capacity'] ?? '');
        $ds = (string)($rowData['ds_capacity'] ?? '');

        return $entryType === '' && $total === '' && $normal === '' && $ds === '';
    }

    private function validateCapacityData($data, $type)
    {
        $rules = [];
        $validationData = [];

        if ($type === 'both') {
            $rules = [
                'normal_capacity' => 'required|integer|min:1',
                'ds_capacity' => 'required|integer|min:1',
            ];
            $validationData = [
                'normal_capacity' => $data['normal_capacity'],
                'ds_capacity' => $data['ds_capacity']
            ];
        } elseif ($type === '1') {
            $rules = ['normal_capacity' => 'required|integer|min:1'];
            $validationData = ['normal_capacity' => $data['normal_capacity']];
        } elseif ($type === '2') {
            $rules = ['ds_capacity' => 'required|integer|min:1'];
            $validationData = ['ds_capacity' => $data['ds_capacity']];
        } elseif ($type === '0') {
            $rules = ['total_capacity' => 'required|integer|min:1'];
            $validationData = ['total_capacity' => $data['total_capacity']];
        } else {
            $rules = [
                'total_capacity' => 'required|integer|min:1',
            ];
            $validationData = ['total_capacity' => $data['total_capacity']];
        }

        if (!empty($rules)) {
            $validator = Validator::make($validationData, $rules);

            if ($validator->fails()) {
                $this->addError('validation', $validator->errors()->first());
                // $message = $validator->errors()->first();
                // session()->flash('xerror', $message);
                $this->dispatch('toastr', ['type' => 'error', 'message' => $validator->errors()->first()]);
                return false;
            }
        }

        return true;
    }

    /* ---------------- Save Methods ---------------- */

    private function saveCapacity($schemeId, $data, $modelType, $modelId, $capacityType)
    {
        if (!$this->authorizeMutation()) {
            return false;
        }
        if ($this->action_type === '' || $this->action_type === null) {
            $this->addError('action_type', 'Action Type is required.');
            return false;
        }
        // Deactivate existing records for this combination
        // SchemeCapacity::where('scheme_id', $schemeId)
        //     ->where('model_type', $modelType)
        //     ->where('model_id', $modelId)
        //     ->where('action_type', $this->action_type)
        //     ->where('is_active', true)
        //     ->update(['is_active' => false]);
        SchemeCapacity::standardQuota()
            ->where('scheme_id', $schemeId)
            ->where('model_type', $modelType)
            ->where('model_id', $modelId)
            ->where('action_type', $this->action_type)
            ->where('is_active', true)
            ->delete();

        $validTo = !empty($data['valid_to']) ? Carbon::parse($data['valid_to'])->format('Y-m-d H:i:s') : null;
        $validFrom = !empty($data['valid_from'])
            ? Carbon::parse($data['valid_from'])->format('Y-m-d H:i:s')
            : ($validTo !== null ? Carbon::now()->format('Y-m-d H:i:s') : null);
        if ($validFrom && $validTo && Carbon::parse($validTo)->lt(Carbon::parse($validFrom))) {
            $this->dispatch('toastr', ['type' => 'error', 'message' => 'Valid To must be on or after Valid From.']);
            return false;
        }

        $extraNote = !empty($data['extra_condition']) ? ['note' => (string) $data['extra_condition']] : null;

        $entryType = (string) ($data['entry_type'] ?? '');
        if (!in_array($entryType, ['0', '1', '2', 'both'], true)) {
            session()->flash('error', 'Please select Normal or DS entry type');
            return false;
        }

        if (!$this->validateCapacityData($data, $entryType)) {
            return false;
        }

        $entries = match ($entryType) {
            '0' => [[0, $data['total_capacity']]],
            '1' => [[1, $data['normal_capacity']]],
            '2' => [[2, $data['ds_capacity']]],
            'both' => [[1, $data['normal_capacity']], [2, $data['ds_capacity']]],
        };

        $now = now();
        $encodedExtra = $extraNote !== null ? json_encode($extraNote) : null;
        $base = [
            'scheme_id' => $schemeId,
            'capacity_type' => $this->getCapacityTypeValue(),
            'action_type' => $this->action_type,
            'model_type' => $modelType,
            'model_id' => $modelId,
            'extra_condition' => $encodedExtra,
            'is_partially_open' => false,
            'valid_from' => $validFrom,
            'valid_to' => $validTo,
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ];

        $rows = array_map(
            fn($pair) => $base + ['entry_type' => $pair[0], 'total_capacity' => $pair[1]],
            $entries
        );

        SchemeCapacity::insert($rows);
        return true;
    }

    public function saveScheme($schemeId, $index)
    {
        DB::beginTransaction();
        try {
            $saved = $this->saveCapacity(
                $schemeId,
                $this->schemes_data[$index],
                Scheme::class,
                $schemeId,
                'full_scheme'
            );
            if ($saved === true) {
                DB::commit();
                $this->schemes_data[$index] = $this->fetchExistingCapacityData($schemeId, Scheme::class, $schemeId);
                $message = "Scheme capacity saved successfully!";
                $this->dispatch('toastr', ['type' => 'success', 'message' => $message]);
            } else {
                DB::rollBack();
            }
        } catch (\Exception $e) {
            DB::rollBack();
            $this->dispatch('toastr', ['type' => 'error', 'message' => 'Failed to save scheme capacity.']);
        }
    }

    public function saveLocation($locationId, $index)
    {
        if (!$this->location_scheme_id) {
            $this->addError('location_scheme_id', 'Scheme is required.');
            return;
        }

        DB::beginTransaction();
        try {
            $modelType = $this->getLocationModelType();

            $saved = $this->saveCapacity(
                $this->location_scheme_id,
                $this->locations_data[$index],
                $modelType,
                $locationId,
                'location'
            );

            if ($saved === true) {
                DB::commit();
                $this->locations_data[$index] = $this->fetchExistingCapacityData(
                    $this->location_scheme_id,
                    $modelType,
                    $locationId
                );
                $message = "Location capacity saved successfully!";
                $this->dispatch('toastr', ['type' => 'success', 'message' => $message]);
            } else {
                DB::rollBack();
            }
        } catch (\Exception $e) {
            DB::rollBack();
            $this->dispatch('toastr', ['type' => 'error', 'message' => 'Failed to save location capacity.']);
        }
    }

    public function deleteSchemeCapacity($schemeId, $index)
    {
        DB::beginTransaction();
        try {
            $deleted = $this->deleteCapacity($schemeId, Scheme::class, $schemeId);

            if ($deleted) {
                DB::commit();
                $this->schemes_data[$index] = $this->getEmptyRow();
                $message = "Scheme capacity reset successfully!";
                $this->dispatch('toastr', ['type' => 'success', 'message' => $message]);
            } else {
                DB::rollBack();
            }
        } catch (\Exception $e) {
            DB::rollBack();
            $this->dispatch('toastr', ['type' => 'error', 'message' => 'Failed to reset scheme capacity.']);
        }
    }

    public function deleteLocationCapacity($locationId, $index)
    {
        if (!$this->location_scheme_id) {
            return;
        }

        DB::beginTransaction();
        try {
            $modelType = $this->getLocationModelType();

            $deleted = $this->deleteCapacity($this->location_scheme_id, $modelType, $locationId);

            if ($deleted) {
                DB::commit();
                $this->locations_data[$index] = $this->getEmptyRow();
                $message = "Location capacity reset successfully!";
                $this->dispatch('toastr', ['type' => 'success', 'message' => $message]);
            } else {
                DB::rollBack();
            }
        } catch (\Exception $e) {
            DB::rollBack();
            $this->dispatch('toastr', ['type' => 'error', 'message' => 'Failed to reset location capacity.']);
        }
    }

    public function saveUser($userId, $index)
    {
        if (!$this->user_scheme_id) {
            $this->addError('user_scheme_id', 'Scheme is required.');
            return;
        }

        DB::beginTransaction();
        try {
            $saved = $this->saveCapacity(
                $this->user_scheme_id,
                $this->users_data[$index],
                User::class,
                $userId,
                'user'
            );

            if ($saved === true) {
                DB::commit();
                $this->users_data[$index] = $this->fetchExistingCapacityData(
                    $this->user_scheme_id,
                    User::class,
                    $userId
                );
                $this->dispatch('toastr', ['type' => 'success', 'message' => 'User capacity saved successfully!']);
            } else {
                DB::rollBack();
            }
        } catch (\Exception $e) {
            DB::rollBack();
            $this->dispatch('toastr', ['type' => 'error', 'message' => 'Failed to save user capacity.']);
        }
    }

    public function deleteUserCapacity($userId, $index)
    {
        if (!$this->user_scheme_id) {
            return;
        }

        DB::beginTransaction();
        try {
            $deleted = $this->deleteCapacity($this->user_scheme_id, User::class, $userId);
            if ($deleted) {
                DB::commit();
                $this->users_data[$index] = $this->getEmptyRow();
                $this->dispatch('toastr', ['type' => 'success', 'message' => 'User capacity reset successfully!']);
            } else {
                DB::rollBack();
            }
        } catch (\Exception $e) {
            DB::rollBack();
            $this->dispatch('toastr', ['type' => 'error', 'message' => 'Failed to reset user capacity.']);
        }
    }

    private function deleteCapacity($schemeId, $modelType, $modelId)
    {
        if (!$this->authorizeMutation()) {
            return false;
        }
        if ($this->action_type === '' || $this->action_type === null) {
            $this->addError('action_type', 'Action Type is required for reset.');
            return false;
        }

        $deletedCount = SchemeCapacity::standardQuota()
            ->where('scheme_id', $schemeId)
            ->where('model_type', $modelType)
            ->where('model_id', $modelId)
            ->where('action_type', $this->action_type)
            ->where('is_active', true)
            ->delete();

        return $deletedCount > 0;
    }

    public function togglePartiallyOpenActive(int $ruleId): void
    {
        if (!$this->authorizeMutation()) {
            return;
        }
        $rule = SchemeCapacity::partiallyOpen()->select(['id', 'is_active'])->find($ruleId);
        if (!$rule) {
            return;
        }
        $rule->update([
            'is_active' => !$rule->is_active,
        ]);
        $this->dispatch('toastr', [
            'type' => 'success',
            'message' => 'Partially Open rule ' . ($rule->is_active ? 'enabled' : 'disabled') . '.',
        ]);
    }

    public function deletePartiallyOpenRule(int $ruleId): void
    {
        if (!$this->authorizeMutation()) {
            return;
        }
        $deleted = SchemeCapacity::partiallyOpen()->where('id', $ruleId)->delete();
        if ($deleted) {
            $this->selectedPartialIds = array_values(array_diff($this->selectedPartialIds, [$ruleId]));
            $this->dispatch('toastr', ['type' => 'success', 'message' => 'Partially Open rule deleted.']);
        }
    }

    public function resetPartialFilters(): void
    {
        $this->partialSearch = '';
        $this->partialFilterSchemeIds = [];
        $this->partialFilterActionTypes = [];
        $this->partialFilterEntryType = '';
        $this->partialFilterActive = '';
        $this->resetPage('partialPage');
        $this->clearPartialSelection();
    }

    public function updatedSelectAllPartial(bool $value): void
    {
        if ($value) {
            $this->selectedPartialIds = $this->buildPartiallyOpenQuery()
                ->paginate($this->partialPerPage, ['*'], 'partialPage')
                ->pluck('id')
                ->map(fn($id) => (int) $id)
                ->toArray();
        } else {
            $this->selectedPartialIds = [];
        }
    }

    public function updatedSelectedPartialIds(): void
    {
        $this->selectAllPartial = false;
    }

    private function clearPartialSelection(): void
    {
        $this->selectedPartialIds = [];
        $this->selectAllPartial = false;
    }

    public function bulkSetPartialActiveSelected(bool $active): void
    {
        if (!$this->authorizeMutation()) {
            return;
        }
        $ids = array_values(array_unique(array_map('intval', $this->selectedPartialIds)));
        if (empty($ids)) {
            return;
        }

        SchemeCapacity::partiallyOpen()->whereIn('id', $ids)->update(['is_active' => $active]);
        $this->clearPartialSelection();
        $this->dispatch('toastr', [
            'type' => 'success',
            'message' => ($active ? 'Enabled ' : 'Disabled ') . count($ids) . ' Partially Open rule(s).',
        ]);
    }

    public function bulkDeletePartialSelected(): void
    {
        if (!$this->authorizeMutation()) {
            return;
        }
        $ids = array_values(array_unique(array_map('intval', $this->selectedPartialIds)));
        if (empty($ids)) {
            return;
        }

        $count = SchemeCapacity::partiallyOpen()->whereIn('id', $ids)->delete();
        $this->clearPartialSelection();
        $this->dispatch('toastr', ['type' => 'success', 'message' => "Deleted {$count} Partially Open rule(s)."]);
    }

    public function bulkSetPartialActiveFiltered(bool $active): void
    {
        if (!$this->authorizeMutation()) {
            return;
        }
        $ids = $this->buildPartiallyOpenQuery()->pluck('id')->all();
        if (empty($ids)) {
            return;
        }

        SchemeCapacity::partiallyOpen()->whereIn('id', $ids)->update(['is_active' => $active]);
        $this->clearPartialSelection();
        $this->dispatch('toastr', [
            'type' => 'success',
            'message' => ($active ? 'Enabled ' : 'Disabled ') . count($ids) . ' filtered Partially Open rule(s).',
        ]);
    }

    public function bulkDeletePartialFiltered(): void
    {
        if (!$this->authorizeMutation()) {
            return;
        }
        $ids = $this->buildPartiallyOpenQuery()->pluck('id')->all();
        if (empty($ids)) {
            return;
        }

        $count = SchemeCapacity::partiallyOpen()->whereIn('id', $ids)->delete();
        $this->clearPartialSelection();
        $this->dispatch('toastr', ['type' => 'success', 'message' => "Deleted {$count} filtered Partially Open rule(s)."]);
    }

    private function buildPartiallyOpenQuery()
    {
        $q = SchemeCapacity::partiallyOpen()->orderByDesc('id');

        if (!empty($this->partialFilterSchemeIds)) {
            $q->whereIn('scheme_id', array_map('intval', $this->partialFilterSchemeIds));
        }
        if (!empty($this->partialFilterActionTypes)) {
            $q->whereIn('action_type', array_map('intval', $this->partialFilterActionTypes));
        }
        if ($this->partialFilterEntryType !== '') {
            $q->where('entry_type', (int) $this->partialFilterEntryType);
        }
        if ($this->partialFilterActive !== '') {
            $q->where('is_active', $this->partialFilterActive === '1');
        }
        if (trim($this->partialSearch) !== '') {
            $term = '%' . trim($this->partialSearch) . '%';
            $q->where(function ($sub) use ($term) {
                $sub->whereHas('scheme', fn($s) => $s->where('name', 'ilike', $term))
                    ->orWhereRaw("CAST(extra_condition AS TEXT) ILIKE ?", [$term]);
            });
        }

        return $q;
    }

    public function updatedCapacityType()
    {
        $this->reset([
            'location_scheme_id',
            'user_scheme_id',
            'district_id',
            'block_id',
            'sub_district_id',
            'municipality_id',
            'gp_id',
            'ward_id',
        ]);

        // Clear dependent data
        $this->blocks = [];
        $this->subdivisions = [];
        $this->municipalities = [];
        $this->gps = [];
        $this->wards = [];
        $this->locations_data = [];
        $this->users_data = [];
        $this->resetCapFilters();

        if ($this->capacity_type === 'full_scheme' && $this->action_type !== '') {
            $this->resetSchemesData();
        }
    }

    public function updating(string $property): void
    {
        $root = explode('.', $property)[0];

        if (in_array($root, [
            'capSearch',
            'capFilterSchemeIds',
            'capFilterConfigured',
            'capFilterEntryType',
            'capFilterMinCapacity',
            'capFilterMaxCapacity',
            'capFilterWindowStatus',
            'capFilterValidFrom',
            'capFilterValidTo',
        ], true)) {
            $this->clearCapSelection();
            return;
        }

        if (in_array($root, [
            'partialSearch',
            'partialFilterSchemeIds',
            'partialFilterActionTypes',
            'partialFilterEntryType',
            'partialFilterActive',
            'partialPerPage',
        ], true)) {
            $this->resetPage('partialPage');
            $this->clearPartialSelection();
        }
    }

    public function resetCapFilters(): void
    {
        $this->capSearch = '';
        $this->capFilterSchemeIds = [];
        $this->capFilterConfigured = '';
        $this->capFilterEntryType = '';
        $this->capFilterMinCapacity = '';
        $this->capFilterMaxCapacity = '';
        $this->capFilterWindowStatus = '';
        $this->capFilterValidFrom = '';
        $this->capFilterValidTo = '';
        $this->clearCapSelection();
    }

    private function clearCapSelection(): void
    {
        $this->selectedCapIds = [];
        $this->selectAllCap = false;
    }

    public function updatedSelectAllCap(bool $value): void
    {
        if (!$value) {
            $this->selectedCapIds = [];
            return;
        }

        $ctx = $this->getCurrentTabContext();
        $filtered = $this->filterStandardItems($ctx['items'], $this->{$ctx['dataKey']});

        $this->selectedCapIds = $filtered
            ->pluck('id')
            ->map(fn($id) => (string) $id)
            ->values()
            ->toArray();
    }

    public function updatedSelectedCapIds(): void
    {
        $this->selectAllCap = false;
    }

    public function bulkSaveCapSelected(): void
    {
        if (!$this->authorizeMutation()) {
            return;
        }

        $ids = array_values(array_unique(array_map('intval', $this->selectedCapIds)));
        if (empty($ids)) {
            $this->dispatch('toastr', ['type' => 'warning', 'message' => 'No rows selected.']);
            return;
        }

        $this->performBulkSave($ids);
    }

    public function bulkSaveCapFiltered(): void
    {
        if (!$this->authorizeMutation()) {
            return;
        }

        $ctx = $this->getCurrentTabContext();
        $ids = $this->filterStandardItems($ctx['items'], $this->{$ctx['dataKey']})
            ->pluck('id')
            ->map(fn($id) => (int) $id)
            ->all();

        if (empty($ids)) {
            $this->dispatch('toastr', ['type' => 'warning', 'message' => 'No filtered rows found.']);
            return;
        }

        $this->performBulkSave($ids);
    }

    public function bulkResetCapSelected(): void
    {
        if (!$this->authorizeMutation()) {
            return;
        }

        $ids = array_values(array_unique(array_map('intval', $this->selectedCapIds)));
        if (empty($ids)) {
            $this->dispatch('toastr', ['type' => 'warning', 'message' => 'No rows selected.']);
            return;
        }

        $this->performBulkReset($ids);
    }

    public function bulkResetCapFiltered(): void
    {
        if (!$this->authorizeMutation()) {
            return;
        }

        $ctx = $this->getCurrentTabContext();
        $ids = $this->filterStandardItems($ctx['items'], $this->{$ctx['dataKey']})
            ->pluck('id')
            ->map(fn($id) => (int) $id)
            ->all();

        if (empty($ids)) {
            $this->dispatch('toastr', ['type' => 'warning', 'message' => 'No filtered rows found.']);
            return;
        }

        $this->performBulkReset($ids);
    }

    private function performBulkSave(array $targetIds): void
    {
        if ($this->action_type === '' || $this->action_type === null) {
            $this->dispatch('toastr', ['type' => 'error', 'message' => 'Action Type is required.']);
            return;
        }

        $ctx = $this->getCurrentTabContext();
        if (!$ctx['modelType']) {
            return;
        }
        if ($this->capacity_type !== 'full_scheme' && !$ctx['schemeId']) {
            $this->dispatch('toastr', ['type' => 'error', 'message' => 'Scheme is required.']);
            return;
        }

        $dataKey = $ctx['dataKey'];
        $rowsToInsert = [];
        $validTargetIds = [];
        $skipped = 0;
        $now = now();
        $capType = $this->getCapacityTypeValue();

        foreach ($targetIds as $targetId) {
            $row = $this->{$dataKey}[$targetId] ?? null;
            if (!$row || ($row['entry_type'] ?? '') === '') {
                $skipped++;
                continue;
            }

            $entryType = (string) $row['entry_type'];
            if (!in_array($entryType, ['0', '1', '2', 'both'], true) || !$this->validateCapacityData($row, $entryType)) {
                return;
            }

            $validTo = !empty($row['valid_to']) ? Carbon::parse($row['valid_to'])->format('Y-m-d H:i:s') : null;
            $validFrom = !empty($row['valid_from'])
                ? Carbon::parse($row['valid_from'])->format('Y-m-d H:i:s')
                : ($validTo !== null ? Carbon::now()->format('Y-m-d H:i:s') : null);

            if ($validFrom && $validTo && Carbon::parse($validTo)->lt(Carbon::parse($validFrom))) {
                $this->dispatch('toastr', ['type' => 'error', 'message' => 'Valid To must be on or after Valid From.']);
                return;
            }

            $extraNote = !empty($row['extra_condition']) ? ['note' => (string) $row['extra_condition']] : null;
            $encodedExtra = $extraNote !== null ? json_encode($extraNote) : null;
            $effectiveSchemeId = $this->capacity_type === 'full_scheme' ? $targetId : (int) $ctx['schemeId'];

            $entries = match ($entryType) {
                '0' => [[0, $row['total_capacity']]],
                '1' => [[1, $row['normal_capacity']]],
                '2' => [[2, $row['ds_capacity']]],
                'both' => [[1, $row['normal_capacity']], [2, $row['ds_capacity']]],
            };

            $validTargetIds[] = $targetId;
            foreach ($entries as $pair) {
                $rowsToInsert[] = [
                    'scheme_id' => $effectiveSchemeId,
                    'capacity_type' => $capType,
                    'action_type' => (int) $this->action_type,
                    'model_type' => $ctx['modelType'],
                    'model_id' => $targetId,
                    'entry_type' => $pair[0],
                    'total_capacity' => $pair[1],
                    'extra_condition' => $encodedExtra,
                    'is_partially_open' => false,
                    'valid_from' => $validFrom,
                    'valid_to' => $validTo,
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }

        if (empty($validTargetIds)) {
            $this->dispatch('toastr', ['type' => 'warning', 'message' => 'No configured rows to save (select Application Type & capacity on rows first).']);
            return;
        }

        DB::transaction(function () use ($ctx, $validTargetIds, $rowsToInsert) {
            foreach (array_chunk($validTargetIds, 500) as $chunk) {
                $del = SchemeCapacity::standardQuota()
                    ->where('model_type', $ctx['modelType'])
                    ->whereIn('model_id', $chunk)
                    ->where('action_type', (int) $this->action_type)
                    ->where('is_active', true);

                if ($this->capacity_type === 'full_scheme') {
                    $del->whereIn('scheme_id', $chunk);
                } else {
                    $del->where('scheme_id', (int) $ctx['schemeId']);
                }
                $del->delete();
            }

            foreach (array_chunk($rowsToInsert, 500) as $chunk) {
                SchemeCapacity::insert($chunk);
            }
        });

        $this->clearCapSelection();
        $savedCount = count($validTargetIds);
        $msg = "Saved {$savedCount} capacity row(s)" . ($skipped > 0 ? " ({$skipped} unconfigured skipped)." : '.');
        $this->dispatch('toastr', ['type' => 'success', 'message' => $msg]);
    }

    private function performBulkReset(array $targetIds): void
    {
        if ($this->action_type === '' || $this->action_type === null) {
            $this->dispatch('toastr', ['type' => 'error', 'message' => 'Action Type is required for reset.']);
            return;
        }

        $ctx = $this->getCurrentTabContext();
        if (!$ctx['modelType']) {
            return;
        }
        if ($this->capacity_type !== 'full_scheme' && !$ctx['schemeId']) {
            return;
        }

        $deletedTotal = 0;
        DB::transaction(function () use ($ctx, $targetIds, &$deletedTotal) {
            foreach (array_chunk($targetIds, 500) as $chunk) {
                $del = SchemeCapacity::standardQuota()
                    ->where('model_type', $ctx['modelType'])
                    ->whereIn('model_id', $chunk)
                    ->where('action_type', (int) $this->action_type)
                    ->where('is_active', true);

                if ($this->capacity_type === 'full_scheme') {
                    $del->whereIn('scheme_id', $chunk);
                } else {
                    $del->where('scheme_id', (int) $ctx['schemeId']);
                }
                $deletedTotal += $del->delete();
            }
        });

        $dataKey = $ctx['dataKey'];
        foreach ($targetIds as $id) {
            $this->{$dataKey}[$id] = $this->getEmptyRow();
        }

        $this->clearCapSelection();
        $this->dispatch('toastr', ['type' => 'success', 'message' => "Reset {$deletedTotal} capacity record(s)."]);
    }

    private function getCurrentTabContext(): array
    {
        return match ($this->capacity_type) {
            'location' => [
                'items' => $this->getLocations(),
                'dataKey' => 'locations_data',
                'modelType' => $this->getLocationModelType(),
                'schemeId' => $this->location_scheme_id ? (int) $this->location_scheme_id : null,
            ],
            'user' => [
                'items' => $this->getUsers(),
                'dataKey' => 'users_data',
                'modelType' => User::class,
                'schemeId' => $this->user_scheme_id ? (int) $this->user_scheme_id : null,
            ],
            default => [
                'items' => collect($this->schemes),
                'dataKey' => 'schemes_data',
                'modelType' => Scheme::class,
                'schemeId' => null,
            ],
        };
    }

    private function filterStandardItems($items, array $dataMap)
    {
        $collection = collect($items);

        $schemeFilterIds = $this->capacity_type === 'full_scheme' && !empty($this->capFilterSchemeIds)
            ? array_map('intval', $this->capFilterSchemeIds)
            : [];

        $search = strtolower(trim($this->capSearch));
        $configured = $this->capFilterConfigured;
        $entryType = $this->capFilterEntryType;
        $minCap = $this->capFilterMinCapacity !== '' && $this->capFilterMinCapacity !== null ? (int) $this->capFilterMinCapacity : null;
        $maxCap = $this->capFilterMaxCapacity !== '' && $this->capFilterMaxCapacity !== null ? (int) $this->capFilterMaxCapacity : null;
        $winStatus = $this->capFilterWindowStatus;
        $filterFrom = $this->capFilterValidFrom !== '' && $this->capFilterValidFrom !== null ? Carbon::parse($this->capFilterValidFrom) : null;
        $filterTo = $this->capFilterValidTo !== '' && $this->capFilterValidTo !== null ? Carbon::parse($this->capFilterValidTo) : null;
        $now = Carbon::now();

        return $collection->filter(function ($item) use (
            $dataMap,
            $schemeFilterIds,
            $search,
            $configured,
            $entryType,
            $minCap,
            $maxCap,
            $winStatus,
            $filterFrom,
            $filterTo,
            $now
        ) {
            $id = (int) $item->id;
            if (!empty($schemeFilterIds) && !in_array($id, $schemeFilterIds, true)) {
                return false;
            }

            $row = $dataMap[$id] ?? $this->getEmptyRow();
            $isConfigured = ($row['entry_type'] ?? '') !== '';

            if ($search !== '') {
                $haystack = strtolower(
                    ($item->name ?? '') . ' ' . $id . ' ' . ($item->email ?? '') . ' ' . ($row['extra_condition'] ?? '')
                );
                if (!str_contains($haystack, $search)) {
                    return false;
                }
            }

            if ($configured === '1' && !$isConfigured) {
                return false;
            }
            if ($configured === '0' && $isConfigured) {
                return false;
            }

            if ($entryType !== '' && (string) ($row['entry_type'] ?? '') !== $entryType) {
                return false;
            }

            if ($minCap !== null || $maxCap !== null) {
                if (!$isConfigured) {
                    return false;
                }
                $caps = array_filter([
                    $row['total_capacity'] !== '' ? (int) $row['total_capacity'] : null,
                    $row['normal_capacity'] !== '' ? (int) $row['normal_capacity'] : null,
                    $row['ds_capacity'] !== '' ? (int) $row['ds_capacity'] : null,
                ], fn($v) => $v !== null);

                if (empty($caps)) {
                    return false;
                }
                $matchedCap = false;
                foreach ($caps as $c) {
                    if (($minCap === null || $c >= $minCap) && ($maxCap === null || $c <= $maxCap)) {
                        $matchedCap = true;
                        break;
                    }
                }
                if (!$matchedCap) {
                    return false;
                }
            }

            if ($winStatus !== '' || $filterFrom !== null || $filterTo !== null) {
                if (!$isConfigured) {
                    return false;
                }
                $rFrom = !empty($row['valid_from']) ? Carbon::parse($row['valid_from']) : null;
                $rTo = !empty($row['valid_to']) ? Carbon::parse($row['valid_to']) : null;

                if ($winStatus === 'all_time' && ($rFrom !== null || $rTo !== null)) {
                    return false;
                }
                if ($winStatus === 'active' && (($rFrom && $rFrom->gt($now)) || ($rTo && $rTo->lt($now)))) {
                    return false;
                }
                if ($winStatus === 'scheduled' && (!$rFrom || $rFrom->lte($now))) {
                    return false;
                }
                if ($winStatus === 'expired' && (!$rTo || $rTo->gte($now))) {
                    return false;
                }

                if ($filterFrom !== null && (!$rFrom || $rFrom->lt($filterFrom))) {
                    return false;
                }
                if ($filterTo !== null && (!$rTo || $rTo->gt($filterTo))) {
                    return false;
                }
            }

            return true;
        })->values();
    }
    // public function updatedLocationSchemeId()
    // {
    //     if ($this->location_scheme_id) {
    //         $this->loadAppTypeOptions();
    //     } else {
    //         $this->appTypeOptions = [];
    //         $this->action_type = ''; // Reset when scheme is deselected
    //     }

    //     if ($this->capacity_type === 'location' && $this->location_scheme_id) {
    //         $this->loadLocationsData();
    //     }
    // }
    public function updatedLocationSchemeId()
    {
        if ($this->capacity_type !== 'location') {
            return;
        }
        if ($this->location_scheme_id) {
            $this->loadLocationsData();
        }
    }

    // private function loadAppTypeOptions(): void
    // {
    //     $path = storage_path("app/final_schemes_formdata/scheme_{$this->location_scheme_id}.json");
    //     $options = [];

    //     if (File::exists($path)) {
    //         $json = json_decode(File::get($path), true);
    //         foreach ($json['tabs'] ?? [] as $tab) {
    //             foreach ($tab['fields'] ?? [] as $field) {
    //                 if (($field['field_name'] ?? '') === 'action_type') {
    //                     $options = $field['options'] ?? [];
    //                     break 2;
    //                 }
    //             }
    //         }
    //     }

    //     $this->appTypeOptions = $options;
    //     // Auto-select if only one option or reset if not in options
    //     if (!array_key_exists($this->action_type, $this->appTypeOptions)) {
    //         $this->action_type = '';
    //     }
    // }

    public function render()
    {
        $partiallyOpenRules = $this->buildPartiallyOpenQuery()
            ->select([
                'id',
                'scheme_id',
                'capacity_type',
                'action_type',
                'entry_type',
                'model_type',
                'model_id',
                'total_capacity',
                'extra_condition',
                'valid_from',
                'valid_to',
                'is_active',
            ])
            ->with(['scheme:id,name', 'modelable'])
            ->paginate($this->partialPerPage, ['*'], 'partialPage');

        $partiallyOpenRules->getCollection()->transform(function (SchemeCapacity $rule) {
            $rule->used_count = SchemeCapacityHelper::countUsedForCapacity(
                $rule,
                (int) $rule->scheme_id,
                (int) $rule->action_type
            );
            return $rule;
        });

        $filteredSchemes = $this->capacity_type === 'full_scheme' && $this->action_type !== ''
            ? $this->filterStandardItems($this->schemes, $this->schemes_data)
            : collect();

        $filteredLocations = $this->capacity_type === 'location' && $this->location_scheme_id && $this->action_type !== ''
            ? $this->filterStandardItems($this->getLocations(), $this->locations_data)
            : collect();

        $filteredUsers = $this->capacity_type === 'user' && $this->user_scheme_id && $this->action_type !== ''
            ? $this->filterStandardItems($this->getUsers(), $this->users_data)
            : collect();

        $schemesFilterList = collect($this->schemes)->pluck('name', 'id')->toArray();

        return view('livewire.scheme-capacity.scheme-capacity-form', [
            'filteredSchemes' => $filteredSchemes,
            'filteredLocations' => $filteredLocations,
            'filteredUsers' => $filteredUsers,
            'schemesFilterList' => $schemesFilterList,
            'partiallyOpenRules' => $partiallyOpenRules,
        ]);
    }
}
