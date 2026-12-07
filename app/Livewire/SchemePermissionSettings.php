<?php

namespace App\Livewire;

use App\Helpers\WorkFlowPermissionHelper;
use App\Models\Block;
use App\Models\District;
use App\Models\Municipality;
use App\Models\OfficeMaster;
use App\Models\Panchayat;
use App\Models\Permission;
use App\Models\Scheme;
use App\Models\SchemePermissionSetting;
use App\Models\Subdivision;
use App\Models\User;
use App\Models\UserRoleSchemeOfficeMapping;
use App\Models\Ward;
use App\Services\SchemeRestrictionService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Component;
use Livewire\WithPagination;

class SchemePermissionSettings extends Component
{
    use WithPagination;

    // Filters & Pagination
    public string $search = '';
    public string $filterSchemeId = '';
    public string $filterPermissionId = '';
    public string $filterRuleType = '';
    public string $filterActive = '';
    public int $perPage = 10;

    // Bulk Selection
    public array $selectedGroups = [];
    public bool $selectAll = false;

    // Modal & Form State
    public bool $showModal = false;
    public ?string $editingGroupId = null;
    public array $scheme_ids = [];
    public array $permission_ids = [];
    public int $is_restricted = 1; // 1 = Block, 0 = Selective Unlock
    public array $user_ids = [];
    public $district_id = '';
    public $subdivision_id = '';
    public $rural_urban = '';
    public $block_id = '';
    public $municipality_id = '';
    public $gp_id = '';
    public $ward_id = '';
    public string $remarks = '';

    // Dropdown Options
    public array $schemesList = [];
    public array $permissionsList = [];
    public array $usersList = [];
    public array $districtsList = [];
    public array $subdivisionsList = [];
    public array $blocksList = [];
    public array $municipalitiesList = [];
    public array $gpsList = [];
    public array $wardsList = [];

    protected $paginationTheme = 'tailwind';

    public function mount()
    {
        if (!$this->isAuthorized()) {
            session()->flash('error', 'Oops! You do not have permission to manage scheme permission settings.');
            return redirect()->route('dashboard');
        }

        $this->schemesList = Scheme::where('is_active', 1)
            ->orderBy('name')
            ->pluck('name', 'id')
            ->toArray();

        $this->permissionsList = Permission::select('id', 'name')
            ->orderBy('name')
            ->pluck('name', 'id')
            ->toArray();

        $this->loadUsers();

        $this->districtsList = District::select('id', 'name')
            ->orderBy('name')
            ->pluck('name', 'id')
            ->toArray();
    }

    private function isAuthorized(): bool
    {
        return WorkFlowPermissionHelper::isSuperAdmin() || WorkFlowPermissionHelper::canDefineWorkflow();
    }

    public function updatingSearch(): void { $this->resetPage(); $this->clearSelection(); }
    public function updatingFilterSchemeId(): void { $this->resetPage(); $this->clearSelection(); }
    public function updatingFilterPermissionId(): void { $this->resetPage(); $this->clearSelection(); }
    public function updatingFilterRuleType(): void { $this->resetPage(); $this->clearSelection(); }
    public function updatingFilterActive(): void { $this->resetPage(); $this->clearSelection(); }
    public function updatingPerPage(): void { $this->resetPage(); $this->clearSelection(); }

    public function resetFilters(): void
    {
        $this->reset(['search', 'filterSchemeId', 'filterPermissionId', 'filterRuleType', 'filterActive']);
        $this->clearSelection();
        $this->resetPage();
    }

    private function clearSelection(): void
    {
        $this->selectedGroups = [];
        $this->selectAll = false;
    }

    public function updatedSelectAll($value): void
    {
        if ($value) {
            $this->selectedGroups = $this->buildFilteredQuery()
                ->select('group_id')
                ->selectRaw('MAX(id) as max_id')
                ->groupBy('group_id')
                ->orderByDesc('max_id')
                ->paginate($this->perPage)
                ->pluck('group_id')
                ->filter()
                ->values()
                ->toArray();
        } else {
            $this->selectedGroups = [];
        }
    }

    public function duplicateGroup(string $groupId): void
    {
        $this->openEditModal($groupId);
        $this->editingGroupId = null;
        $this->is_restricted = (int) !$this->is_restricted; // Conveniently flips Block <-> Unlock if desired, or keep as-is
        $this->is_restricted = (int) SchemePermissionSetting::where('group_id', $groupId)->value('is_restricted');
    }

    public function openCreateModal(): void
    {
        $this->resetValidation();
        $this->resetForm();
        $this->showModal = true;
    }

    public function openEditModal(string $groupId): void
    {
        $this->resetValidation();
        $this->resetForm();

        $rows = SchemePermissionSetting::where('group_id', $groupId)->get();
        if ($rows->isEmpty()) {
            $this->dispatch('toastr', ['type' => 'error', 'message' => 'Setting rule not found.']);
            return;
        }

        $first = $rows->first();
        $this->editingGroupId = $groupId;
        $this->scheme_ids = $rows->pluck('scheme_id')->unique()->map(fn ($id) => (string) $id)->values()->toArray();
        $this->permission_ids = $rows->pluck('permission_id')->unique()->map(fn ($id) => (string) $id)->values()->toArray();
        $this->is_restricted = (int) $first->is_restricted;
        $this->user_ids = $rows->pluck('user_id')->filter()->unique()->map(fn ($id) => (string) $id)->values()->toArray();
        $this->district_id = $first->district_id ? (string) $first->district_id : '';
        $this->remarks = $first->remarks ?? '';

        if ($this->district_id) {
            $this->loadSubdivisions();
            $this->subdivision_id = $first->subdivision_id ? (string) $first->subdivision_id : '';
        }

        $this->rural_urban = $first->rural_urban ? (string) $first->rural_urban : '';
        if ($this->district_id && $this->rural_urban) {
            $this->loadLocalBodies();
            if ((int) $this->rural_urban === 2) {
                $this->block_id = $first->block_id ? (string) $first->block_id : '';
                if ($this->block_id) {
                    $this->loadGps();
                    $this->gp_id = $first->gp_id ? (string) $first->gp_id : '';
                }
            } elseif ((int) $this->rural_urban === 1) {
                $this->municipality_id = $first->municipality_id ? (string) $first->municipality_id : '';
                if ($this->municipality_id) {
                    $this->loadWards();
                    $this->ward_id = $first->ward_id ? (string) $first->ward_id : '';
                }
            }
        }

        $this->loadUsers();
        $this->showModal = true;
    }

    public function closeModal(): void
    {
        $this->showModal = false;
        $this->resetForm();
        $this->resetValidation();
    }

    private function resetForm(): void
    {
        $this->reset([
            'editingGroupId', 'scheme_ids', 'permission_ids', 'user_ids',
            'district_id', 'subdivision_id', 'rural_urban',
            'block_id', 'municipality_id', 'gp_id', 'ward_id', 'remarks',
            'subdivisionsList', 'blocksList', 'municipalitiesList', 'gpsList', 'wardsList',
        ]);
        $this->is_restricted = 1;
        $this->loadUsers();
    }

    public function updatedDistrictId(): void
    {
        $this->reset(['subdivision_id', 'block_id', 'municipality_id', 'gp_id', 'ward_id', 'subdivisionsList', 'blocksList', 'municipalitiesList', 'gpsList', 'wardsList']);
        if ($this->district_id) {
            $this->loadSubdivisions();
            if ($this->rural_urban) {
                $this->loadLocalBodies();
            }
        }
        $this->loadUsers();
    }

    public function updatedSubdivisionId(): void
    {
        $this->reset(['municipality_id', 'ward_id', 'municipalitiesList', 'wardsList']);
        if ($this->district_id && (int) $this->rural_urban === 1) {
            $this->loadLocalBodies();
        }
        $this->loadUsers();
    }

    public function updatedRuralUrban(): void
    {
        $this->reset(['block_id', 'municipality_id', 'gp_id', 'ward_id', 'blocksList', 'municipalitiesList', 'gpsList', 'wardsList']);
        if ($this->district_id && $this->rural_urban) {
            $this->loadLocalBodies();
        }
        $this->loadUsers();
    }

    public function updatedBlockId(): void
    {
        $this->reset(['gp_id', 'gpsList']);
        if ($this->block_id) {
            $this->loadGps();
        }
        $this->loadUsers();
    }

    public function updatedMunicipalityId(): void
    {
        $this->reset(['ward_id', 'wardsList']);
        if ($this->municipality_id) {
            $this->loadWards();
        }
        $this->loadUsers();
    }

    public function updatedGpId(): void
    {
        $this->loadUsers();
    }

    public function updatedWardId(): void
    {
        $this->loadUsers();
    }

    private function loadUsers(): void
    {
        $query = User::select('id', 'name', 'email')->orderBy('name');

        if (!empty($this->district_id)) {
            if ((int) $this->district_id > 32767 || ((int) $this->rural_urban === 2 && !empty($this->block_id) && (int) $this->block_id > 32767)) {
                $officeIds = collect();
            } else {
                $officeQuery = OfficeMaster::where('district_id', (int) $this->district_id);

                if (!empty($this->subdivision_id)) {
                    $officeQuery->where('subdivision_id', (int) $this->subdivision_id);
                }

                if ((int) $this->rural_urban === 2) {
                    $officeQuery->whereNotNull('block_id');
                    if (!empty($this->block_id)) {
                        $officeQuery->where('block_id', (int) $this->block_id);
                    }
                    if (!empty($this->gp_id)) {
                        $officeQuery->where('panchayat_id', (int) $this->gp_id);
                    }
                } elseif ((int) $this->rural_urban === 1) {
                    $officeQuery->whereNotNull('municipalitiy_id');
                    if (!empty($this->municipality_id)) {
                        $officeQuery->where('municipalitiy_id', (int) $this->municipality_id);
                    }
                    if (!empty($this->ward_id)) {
                        $officeQuery->where('ward_id', (int) $this->ward_id);
                    }
                }

                $officeIds = $officeQuery->pluck('id');
            }
            $mappedUserIds = $officeIds->isNotEmpty()
                ? UserRoleSchemeOfficeMapping::whereIn('office_id', $officeIds)->distinct()->pluck('user_id')
                : collect();

            $query->whereIn('id', $mappedUserIds);
        }

        $this->usersList = $query->get()
            ->mapWithKeys(fn ($u) => [(string) $u->id => $u->name . ($u->email ? " ({$u->email})" : '')])
            ->toArray();

        if (!empty($this->user_ids)) {
            $this->user_ids = array_values(array_filter(
                $this->user_ids,
                fn ($id) => array_key_exists((string) $id, $this->usersList)
            ));
        }
    }

    private function loadSubdivisions(): void
    {
        $this->subdivisionsList = Subdivision::where('district_id', (int) $this->district_id)
            ->orderBy('name')
            ->pluck('name', 'id')
            ->toArray();
    }

    private function loadLocalBodies(): void
    {
        if ((int) $this->rural_urban === 2) {
            $this->blocksList = Block::where('district_id', (int) $this->district_id)
                ->orderBy('name')
                ->pluck('name', 'id')
                ->toArray();
        } elseif ((int) $this->rural_urban === 1) {
            $query = Municipality::query();
            if ($this->subdivision_id) {
                $query->where('subdivision_id', (int) $this->subdivision_id);
            } else {
                $query->whereIn(
                    'subdivision_id',
                    Subdivision::where('district_id', (int) $this->district_id)->select('id')
                );
            }
            $this->municipalitiesList = $query->orderBy('name')->pluck('name', 'id')->toArray();
        }
    }

    private function loadGps(): void
    {
        if ((int) $this->block_id > 32767) {
            $this->gpsList = [];
            return;
        }

        $this->gpsList = Panchayat::where('block_id', (int) $this->block_id)
            ->orderBy('name')
            ->pluck('name', 'id')
            ->toArray();
    }

    private function loadWards(): void
    {
        $this->wardsList = Ward::where('municipality_id', (int) $this->municipality_id)
            ->orderBy('name')
            ->pluck('name', 'id')
            ->toArray();
    }

    public function save(): void
    {
        if (!$this->isAuthorized()) {
            $this->dispatch('toastr', ['type' => 'error', 'message' => 'Unauthorized action.']);
            return;
        }

        $this->validate([
            'scheme_ids' => 'required|array|min:1',
            'scheme_ids.*' => 'exists:schemes,id',
            'permission_ids' => 'required|array|min:1',
            'permission_ids.*' => 'exists:permissions,id',
            'is_restricted' => 'required|in:0,1',
            'user_ids' => 'nullable|array',
            'user_ids.*' => 'exists:users,id',
            'district_id' => 'nullable|exists:districts,id',
            'subdivision_id' => 'nullable|exists:subdivisions,id',
            'rural_urban' => 'nullable|in:1,2',
            'block_id' => 'nullable|exists:blocks,id',
            'municipality_id' => 'nullable|exists:municipalities,id',
            'gp_id' => 'nullable|exists:panchayats,id',
            'ward_id' => 'nullable|exists:wards,id',
            'remarks' => 'nullable|string|max:500',
        ], [
            'scheme_ids.required' => 'Please select at least one scheme.',
            'scheme_ids.min' => 'Please select at least one scheme.',
            'permission_ids.required' => 'Please select at least one permission/action.',
            'permission_ids.min' => 'Please select at least one permission/action.',
        ]);

        $basePayload = [
            'is_restricted' => (int) $this->is_restricted,
            'district_id' => $this->district_id ? (int) $this->district_id : null,
            'subdivision_id' => null,
            'rural_urban' => $this->rural_urban ? (int) $this->rural_urban : null,
            'block_id' => ((int) $this->rural_urban === 2 && $this->block_id) ? (int) $this->block_id : null,
            'municipality_id' => ((int) $this->rural_urban === 1 && $this->municipality_id) ? (int) $this->municipality_id : null,
            'gp_id' => ((int) $this->rural_urban === 2 && $this->gp_id) ? (int) $this->gp_id : null,
            'ward_id' => ((int) $this->rural_urban === 1 && $this->ward_id) ? (int) $this->ward_id : null,
            'remarks' => !empty(trim($this->remarks)) ? trim($this->remarks) : null,
            'updated_by' => Auth::id(),
        ];

        $targetUsers = !empty($this->user_ids)
            ? array_values(array_unique(array_map('intval', $this->user_ids)))
            : [null];

        $combinations = [];
        foreach (array_unique(array_map('intval', $this->scheme_ids)) as $sId) {
            foreach (array_unique(array_map('intval', $this->permission_ids)) as $pId) {
                foreach ($targetUsers as $uId) {
                    $combinations[] = [
                        'scheme_id' => $sId,
                        'permission_id' => $pId,
                        'user_id' => $uId,
                    ];
                }
            }
        }

        $groupId = $this->editingGroupId ?: (string) Str::uuid();
        $isEdit = !empty($this->editingGroupId);
        $savedCount = 0;
        $skippedCount = 0;

        DB::transaction(function () use ($combinations, $basePayload, $groupId, $isEdit, &$savedCount, &$skippedCount) {
            if ($isEdit) {
                SchemePermissionSetting::where('group_id', $groupId)->delete();
            }

            foreach ($combinations as $combo) {
                $payload = array_merge($basePayload, $combo, ['group_id' => $groupId]);

                $dupQuery = SchemePermissionSetting::where('scheme_id', $payload['scheme_id'])
                    ->where('permission_id', $payload['permission_id'])
                    ->where('is_active', true);

                foreach (['user_id', 'district_id', 'subdivision_id', 'rural_urban', 'block_id', 'municipality_id', 'gp_id', 'ward_id'] as $col) {
                    is_null($payload[$col]) ? $dupQuery->whereNull($col) : $dupQuery->where($col, $payload[$col]);
                }

                if ($dupQuery->exists()) {
                    $skippedCount++;
                    continue;
                }

                $payload['created_by'] = Auth::id();
                $payload['is_active'] = true;
                SchemePermissionSetting::create($payload);
                $savedCount++;
            }
        });

        if ($savedCount === 0 && $skippedCount > 0) {
            $this->addError('scheme_ids', 'Active rule(s) already exist for the selected Scheme, Permission, and Scope.');
            return;
        }

        SchemeRestrictionService::clearCache();
        $this->closeModal();

        $msg = $isEdit
            ? "Restriction rule group updated ({$savedCount} combination(s))."
            : "Restriction rule saved ({$savedCount} combination(s)" . ($skippedCount > 0 ? ", {$skippedCount} duplicate(s) skipped)." : ').');

        $this->dispatch('toastr', ['type' => 'success', 'message' => $msg]);
    }

    public function toggleActive(string $groupId): void
    {
        if (!$this->isAuthorized()) {
            $this->dispatch('toastr', ['type' => 'error', 'message' => 'Unauthorized action.']);
            return;
        }

        $first = SchemePermissionSetting::where('group_id', $groupId)->first();
        if (!$first) {
            $this->dispatch('toastr', ['type' => 'error', 'message' => 'Rule not found.']);
            return;
        }

        $newState = !$first->is_active;
        SchemePermissionSetting::where('group_id', $groupId)->update([
            'is_active' => $newState,
            'updated_by' => Auth::id(),
            'updated_at' => now(),
        ]);

        SchemeRestrictionService::clearCache();
        $this->dispatch('toastr', [
            'type' => 'success',
            'message' => $newState ? 'Rule enabled.' : 'Rule disabled.',
        ]);
    }

    public function delete(string $groupId): void
    {
        if (!$this->isAuthorized()) {
            $this->dispatch('toastr', ['type' => 'error', 'message' => 'Unauthorized action.']);
            return;
        }

        $deleted = SchemePermissionSetting::where('group_id', $groupId)->delete();
        if (!$deleted) {
            $this->dispatch('toastr', ['type' => 'error', 'message' => 'Rule not found.']);
            return;
        }

        SchemeRestrictionService::clearCache();
        $this->clearSelection();
        $this->dispatch('toastr', ['type' => 'success', 'message' => 'Rule deleted successfully.']);
    }

    public function bulkSetActiveSelected(bool $active): void
    {
        if (!$this->isAuthorized()) {
            $this->dispatch('toastr', ['type' => 'error', 'message' => 'Unauthorized action.']);
            return;
        }

        if (empty($this->selectedGroups)) {
            $this->dispatch('toastr', ['type' => 'warning', 'message' => 'No rules selected.']);
            return;
        }

        $count = count($this->selectedGroups);
        SchemePermissionSetting::whereIn('group_id', $this->selectedGroups)->update([
            'is_active' => $active,
            'updated_by' => Auth::id(),
            'updated_at' => now(),
        ]);

        SchemeRestrictionService::clearCache();
        $this->clearSelection();
        $this->dispatch('toastr', [
            'type' => 'success',
            'message' => "{$count} selected rule(s) " . ($active ? 'enabled.' : 'disabled.'),
        ]);
    }

    public function bulkDeleteSelected(): void
    {
        if (!$this->isAuthorized()) {
            $this->dispatch('toastr', ['type' => 'error', 'message' => 'Unauthorized action.']);
            return;
        }

        if (empty($this->selectedGroups)) {
            $this->dispatch('toastr', ['type' => 'warning', 'message' => 'No rules selected.']);
            return;
        }

        $count = count($this->selectedGroups);
        SchemePermissionSetting::whereIn('group_id', $this->selectedGroups)->delete();

        SchemeRestrictionService::clearCache();
        $this->clearSelection();
        $this->dispatch('toastr', ['type' => 'success', 'message' => "{$count} selected rule(s) deleted."]);
    }

    public function bulkSetActiveFiltered(bool $active): void
    {
        if (!$this->isAuthorized()) {
            $this->dispatch('toastr', ['type' => 'error', 'message' => 'Unauthorized action.']);
            return;
        }

        $groupIds = $this->buildFilteredQuery()->distinct()->pluck('group_id')->filter()->values()->toArray();
        if (empty($groupIds)) {
            $this->dispatch('toastr', ['type' => 'warning', 'message' => 'No matching rules found.']);
            return;
        }

        SchemePermissionSetting::whereIn('group_id', $groupIds)->update([
            'is_active' => $active,
            'updated_by' => Auth::id(),
            'updated_at' => now(),
        ]);

        SchemeRestrictionService::clearCache();
        $this->clearSelection();
        $this->dispatch('toastr', [
            'type' => 'success',
            'message' => count($groupIds) . ' filtered rule(s) ' . ($active ? 'enabled.' : 'disabled.'),
        ]);
    }

    public function bulkDeleteFiltered(): void
    {
        if (!$this->isAuthorized()) {
            $this->dispatch('toastr', ['type' => 'error', 'message' => 'Unauthorized action.']);
            return;
        }

        $groupIds = $this->buildFilteredQuery()->distinct()->pluck('group_id')->filter()->values()->toArray();
        if (empty($groupIds)) {
            $this->dispatch('toastr', ['type' => 'warning', 'message' => 'No matching rules found.']);
            return;
        }

        SchemePermissionSetting::whereIn('group_id', $groupIds)->delete();

        SchemeRestrictionService::clearCache();
        $this->clearSelection();
        $this->dispatch('toastr', ['type' => 'success', 'message' => count($groupIds) . ' filtered rule(s) deleted.']);
    }

    private function buildFilteredQuery()
    {
        $baseQuery = SchemePermissionSetting::query();

        if (!empty(trim($this->search))) {
            $term = '%' . trim($this->search) . '%';
            $baseQuery->where(function ($q) use ($term) {
                $q->where('remarks', 'ILIKE', $term)
                    ->orWhereHas('scheme', fn ($sq) => $sq->where('name', 'ILIKE', $term))
                    ->orWhereHas('permission', fn ($pq) => $pq->where('name', 'ILIKE', $term))
                    ->orWhereHas('user', fn ($uq) => $uq->where('name', 'ILIKE', $term)->orWhere('email', 'ILIKE', $term));
            });
        }

        if ($this->filterSchemeId !== '') {
            $baseQuery->where('scheme_id', (int) $this->filterSchemeId);
        }

        if ($this->filterPermissionId !== '') {
            $baseQuery->where('permission_id', (int) $this->filterPermissionId);
        }

        if ($this->filterRuleType !== '') {
            $baseQuery->where('is_restricted', (int) $this->filterRuleType);
        }

        if ($this->filterActive === '1') {
            $baseQuery->where('is_active', true);
        } elseif ($this->filterActive === '0') {
            $baseQuery->where('is_active', false);
        }

        return $baseQuery;
    }

    public function render()
    {
        $groupedPaginator = $this->buildFilteredQuery()
            ->select('group_id')
            ->selectRaw('MAX(id) as max_id')
            ->groupBy('group_id')
            ->orderByDesc('max_id')
            ->paginate($this->perPage);

        $groupIds = $groupedPaginator->pluck('group_id')->filter()->values()->toArray();

        $rowsByGroup = !empty($groupIds)
            ? SchemePermissionSetting::with([
                'scheme:id,name',
                'permission:id,name',
                'user:id,name,email',
                'district:id,name',
                'subdivision:id,name',
                'block:id,name',
                'municipality:id,name',
                'panchayat:id,name',
                'ward:id,name',
            ])
                ->whereIn('group_id', $groupIds)
                ->get()
                ->groupBy('group_id')
            : collect();

        return view('livewire.scheme-permission-settings', [
            'settings' => $groupedPaginator,
            'rowsByGroup' => $rowsByGroup,
        ]);
    }
}
