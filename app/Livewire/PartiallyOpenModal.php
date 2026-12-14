<?php

namespace App\Livewire;

use App\Contracts\AadhaarEncryptionServiceInterface;
use App\Contracts\SchemeRestrictionServiceInterface;
use App\Helpers\AadhaarHelper;
use App\Helpers\SchemeLookupHelper;
use App\Helpers\WorkFlowPermissionHelper;
use App\Models\BeneficiaryPersonalDetail;
use App\Models\Block;
use App\Models\District;
use App\Models\Municipality;
use App\Models\Panchayat;
use App\Models\Scheme;
use App\Models\SchemeCapacity;
use App\Models\SchemePermissionSetting;
use App\Models\Ward;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Attributes\On;
use Livewire\Component;

class PartiallyOpenModal extends Component
{
    public bool $showModal = false;
    public ?int $editingRuleId = null;
    public bool $isCloning = false;

    public $scheme_id = '';
    public array $action_types = [0];
    public int $entry_type = 0;
    public $district_id = '';
    public $rural_urban = '';
    public $block_id = '';
    public $municipality_id = '';
    public $gp_id = '';
    public $ward_id = '';
    public $total_capacity = '';
    public $valid_from = '';
    public $valid_to = '';
    public string $aadhaar_numbers = '';
    public string $remarks = '';
    public bool $also_block_scheme = false;
    public bool $has_existing_block = false;

    public array $existing_tokens = [];
    public array $existing_masks = [];
    public bool $append_aadhaars = false;

    public string $beneficiary_ids_input = '';
    public array $existing_beneficiary_ids = [];
    public bool $append_beneficiary_ids = false;

    public array $schemesList = [];
    public array $districtsList = [];
    public array $blocksList = [];
    public array $municipalitiesList = [];
    public array $gpsList = [];
    public array $wardsList = [];

    public function mount(): void
    {
        $this->schemesList = SchemeLookupHelper::getActiveSchemesList();
        $this->districtsList = SchemeLookupHelper::getDistrictsList();
    }

    #[On('open-partially-open-modal')]
    public function openModal(array $payload = []): void
    {
        if (!$this->isAuthorized()) {
            $this->dispatch('toastr', ['type' => 'error', 'message' => 'Unauthorized action.']);
            return;
        }

        $this->resetForm();

        if (!empty($payload['rule_id'])) {
            $rule = SchemeCapacity::partiallyOpen()
                ->select([
                    'id', 'scheme_id', 'action_type', 'entry_type',
                    'total_capacity', 'extra_condition', 'valid_from', 'valid_to',
                ])
                ->find((int) $payload['rule_id']);
            if ($rule) {
                $this->isCloning = !empty($payload['clone']);
                $this->editingRuleId = $this->isCloning ? null : $rule->id;
                $this->scheme_id = (string) $rule->scheme_id;
                $this->action_types = [(int) $rule->action_type];
                $this->entry_type = (int) ($rule->entry_type ?? 0);
                $this->total_capacity = (string) $rule->total_capacity;
                $this->valid_from = $rule->valid_from ? $rule->valid_from->format('Y-m-d\TH:i') : '';
                $this->valid_to = $rule->valid_to ? $rule->valid_to->format('Y-m-d\TH:i') : '';

                $extra = is_array($rule->extra_condition) ? $rule->extra_condition : [];
                $scope = $extra['location_scope'] ?? [];
                $this->remarks = (string) ($extra['remarks'] ?? '');
                $this->existing_tokens = (array) ($extra['aadhaar_tokens'] ?? []);
                $this->existing_masks = (array) ($extra['aadhaar_masks'] ?? []);
                $this->existing_beneficiary_ids = array_values(array_unique(array_map('intval', (array) ($extra['beneficiary_ids'] ?? []))));

                $this->applyLocationScope($scope);
            }
        } else {
            if (!empty($payload['scheme_id'])) {
                $this->scheme_id = (string) $payload['scheme_id'];
            }
            if (isset($payload['action_type']) && $payload['action_type'] !== '') {
                $this->action_types = [(int) $payload['action_type']];
            }
            $this->applyLocationScope($payload);
        }

        $this->refreshExistingBlockStatus();
        $this->showModal = true;
    }

    public function closeModal(): void
    {
        $this->showModal = false;
        $this->resetValidation();
    }

    public function updatedDistrictId($value): void
    {
        $this->rural_urban = '';
        $this->block_id = '';
        $this->municipality_id = '';
        $this->gp_id = '';
        $this->ward_id = '';
        $this->blocksList = [];
        $this->municipalitiesList = [];
        $this->gpsList = [];
        $this->wardsList = [];
        $this->refreshExistingBlockStatus();
    }

    public function updatedRuralUrban($value): void
    {
        $this->block_id = '';
        $this->municipality_id = '';
        $this->gp_id = '';
        $this->ward_id = '';
        $this->blocksList = [];
        $this->municipalitiesList = [];
        $this->gpsList = [];
        $this->wardsList = [];

        if ($this->district_id === '') {
            return;
        }

        $distId = (int) $this->district_id;
        if ((string) $value === '2') {
            $this->blocksList = SchemeLookupHelper::getBlocksByDistrict($distId);
        } elseif ((string) $value === '1') {
            $this->municipalitiesList = SchemeLookupHelper::getMunicipalitiesByDistrict($distId);
        }
        $this->refreshExistingBlockStatus();
    }

    public function updatedBlockId($value): void
    {
        $this->gp_id = '';
        $this->gpsList = $value !== '' ? SchemeLookupHelper::getPanchayatsByBlock((int) $value) : [];
        $this->refreshExistingBlockStatus();
    }

    public function updatedMunicipalityId($value): void
    {
        $this->ward_id = '';
        $this->wardsList = $value !== '' ? SchemeLookupHelper::getWardsByMunicipality((int) $value) : [];
        $this->refreshExistingBlockStatus();
    }

    public function updatedSchemeId(): void
    {
        $this->refreshExistingBlockStatus();
    }

    public function save(): void
    {
        if (!$this->isAuthorized()) {
            $this->dispatch('toastr', ['type' => 'error', 'message' => 'Unauthorized action.']);
            return;
        }

        $this->validate([
            'scheme_id' => 'required|integer|exists:schemes,id',
            'action_types' => 'required|array|min:1',
            'action_types.*' => 'integer|in:0,1,2,3',
            'entry_type' => 'required|integer|in:0,1,2',
            'total_capacity' => 'nullable|integer|min:1',
            'valid_from' => 'nullable|date',
            'valid_to' => 'nullable|date|after_or_equal:valid_from',
            'aadhaar_numbers' => 'nullable|string',
            'beneficiary_ids_input' => 'nullable|string',
            'remarks' => 'nullable|string|max:500',
        ], [
            'scheme_id.required' => 'Please select a scheme.',
            'action_types.required' => 'Select at least one action type.',
        ]);

        $actionTypesToSave = $this->editingRuleId
            ? [(int) ($this->action_types[0] ?? 0)]
            : array_values(array_unique(array_map('intval', $this->action_types)));

        $supportsBeneficiaryIds = !empty(array_intersect($actionTypesToSave, [
            SchemeCapacity::ACTION_VERIFICATION,
            SchemeCapacity::ACTION_APPROVAL,
            SchemeCapacity::ACTION_MARKING,
        ]));

        $tokens = $this->existing_tokens;
        $masks = $this->existing_masks;

        if (trim($this->aadhaar_numbers) !== '') {
            $parsed = $this->parseAndTokenizeAadhaars($this->aadhaar_numbers);
            if ($parsed === null) {
                return;
            }
            if (($this->editingRuleId || $this->isCloning) && $this->append_aadhaars && !empty($tokens)) {
                foreach ($parsed['tokens'] as $idx => $newToken) {
                    if (!in_array($newToken, $tokens, true)) {
                        $tokens[] = $newToken;
                        $masks[] = $parsed['masks'][$idx] ?? '';
                    }
                }
            } else {
                $tokens = $parsed['tokens'];
                $masks = $parsed['masks'];
            }
        }

        $beneficiaryIds = $supportsBeneficiaryIds ? $this->existing_beneficiary_ids : [];

        if ($supportsBeneficiaryIds && trim($this->beneficiary_ids_input) !== '') {
            $parsedBenIds = $this->parseAndValidateBeneficiaryIds($this->beneficiary_ids_input, (int) $this->scheme_id);
            if ($parsedBenIds === null) {
                return;
            }
            if (($this->editingRuleId || $this->isCloning) && $this->append_beneficiary_ids && !empty($beneficiaryIds)) {
                $beneficiaryIds = array_values(array_unique(array_merge($beneficiaryIds, $parsedBenIds)));
            } else {
                $beneficiaryIds = $parsedBenIds;
            }
        }

        $capacityValue = ($this->total_capacity !== '' && $this->total_capacity !== null)
            ? (string) ((int) $this->total_capacity)
            : '';

        [$modelType, $modelId, $capacityType, $locationScope] = $this->resolveTargetModel();

        $entryType = (int) $this->entry_type;
        $conflictingEntryTypes = $entryType === 0 ? [0, 1, 2] : [0, $entryType];

        $conflictingIds = SchemeCapacity::partiallyOpen()
            ->active()
            ->where('scheme_id', (int) $this->scheme_id)
            ->whereIn('action_type', $actionTypesToSave)
            ->where('model_type', $modelType)
            ->where('model_id', $modelId)
            ->whereIn('entry_type', $conflictingEntryTypes)
            ->when($this->editingRuleId, fn($q) => $q->where('id', '!=', $this->editingRuleId))
            ->pluck('action_type')
            ->unique()
            ->all();

        $conflictingActions = array_map(
            fn($at) => SchemeCapacity::ACTION_LABELS[(int) $at] ?? (string) $at,
            $conflictingIds
        );

        if (!empty($conflictingActions)) {
            $msg = 'An active Partially Open rule already exists for this Scheme, Location, and Action Type(s): ' . implode(', ', $conflictingActions) . '. Please edit or disable the existing rule instead.';
            $this->addError('action_types', $msg);
            $this->dispatch('toastr', ['type' => 'error', 'message' => $msg]);
            return;
        }

        $baseExtraCondition = [
            'doc_type' => 'aadhaar',
            'aadhaar_tokens' => $tokens,
            'aadhaar_masks' => $masks,
            'location_scope' => $locationScope,
            'remarks' => trim($this->remarks),
        ];

        $userId = Auth::id();

        $validTo = $this->valid_to !== '' ? Carbon::parse($this->valid_to)->format('Y-m-d H:i:s') : null;
        $validFrom = $this->valid_from !== ''
            ? Carbon::parse($this->valid_from)->format('Y-m-d H:i:s')
            : ($validTo !== null ? Carbon::now()->format('Y-m-d H:i:s') : null);

        if ($validFrom && $validTo && Carbon::parse($validTo)->lt(Carbon::parse($validFrom))) {
            $this->addError('valid_to', 'Valid To must be on or after Valid From (current time).');
            return;
        }

        DB::beginTransaction();
        try {
            if ($this->editingRuleId) {
                $rule = SchemeCapacity::partiallyOpen()->findOrFail($this->editingRuleId);
                $actionType = (int) $this->action_types[0];
                $ruleExtra = $baseExtraCondition;
                if ($actionType !== SchemeCapacity::ACTION_ENTRY && !empty($beneficiaryIds)) {
                    $ruleExtra['beneficiary_ids'] = $beneficiaryIds;
                }
                $rule->update([
                    'scheme_id' => (int) $this->scheme_id,
                    'capacity_type' => $capacityType,
                    'action_type' => $actionType,
                    'model_type' => $modelType,
                    'model_id' => $modelId,
                    'entry_type' => $entryType,
                    'total_capacity' => $capacityValue,
                    'extra_condition' => $ruleExtra,
                    'is_partially_open' => true,
                    'valid_from' => $validFrom,
                    'valid_to' => $validTo,
                ]);
            } else {
                $now = now();
                $rowsToInsert = array_map(function ($actionType) use ($baseExtraCondition, $beneficiaryIds, $capacityType, $modelType, $modelId, $entryType, $capacityValue, $validFrom, $validTo, $now) {
                    $rowExtra = $baseExtraCondition;
                    if ((int) $actionType !== SchemeCapacity::ACTION_ENTRY && !empty($beneficiaryIds)) {
                        $rowExtra['beneficiary_ids'] = $beneficiaryIds;
                    }

                    return [
                        'scheme_id' => (int) $this->scheme_id,
                        'capacity_type' => $capacityType,
                        'action_type' => $actionType,
                        'model_type' => $modelType,
                        'model_id' => $modelId,
                        'entry_type' => $entryType,
                        'total_capacity' => $capacityValue,
                        'extra_condition' => json_encode($rowExtra),
                        'is_partially_open' => true,
                        'valid_from' => $validFrom,
                        'valid_to' => $validTo,
                        'is_active' => true,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }, $actionTypesToSave);

                SchemeCapacity::insert($rowsToInsert);
            }

            if ($this->also_block_scheme && !$this->has_existing_block) {
                $this->createRestrictionBlockRules($locationScope, $userId);
            }

            DB::commit();

            $this->showModal = false;
            $this->dispatch('partially-open-saved');
            $this->dispatch('toastr', ['type' => 'success', 'message' => 'Partially Open rule saved successfully.']);
        } catch (\Throwable $e) {
            DB::rollBack();
            $this->dispatch('toastr', ['type' => 'error', 'message' => 'Failed to save Partially Open rule: ' . $e->getMessage()]);
        }
    }

    private function parseAndTokenizeAadhaars(string $raw): ?array
    {
        $parts = array_values(array_unique(array_filter(array_map('trim', preg_split('/[\s,;]+/', $raw)))));
        if (empty($parts)) {
            $this->addError('aadhaar_numbers', 'Please enter at least one valid 12-digit Aadhaar number.');
            return null;
        }

        $encryptionService = app(AadhaarEncryptionServiceInterface::class);
        $tokens = [];
        $masks = [];
        $invalid = [];

        foreach ($parts as $aadhaar) {
            $digits = preg_replace('/\D/', '', $aadhaar);
            if (!preg_match('/^\d{12}$/', $digits) || !AadhaarHelper::validate($digits)) {
                $invalid[] = $aadhaar;
                continue;
            }
            $token = $encryptionService->generateEncryptedAadhaar($digits);
            if (!in_array($token, $tokens, true)) {
                $tokens[] = $token;
                $masks[] = 'XXXX-XXXX-' . substr($digits, -4);
            }
        }

        if (!empty($invalid)) {
            $this->addError('aadhaar_numbers', 'Invalid 12-digit Aadhaar number(s): ' . implode(', ', array_slice($invalid, 0, 5)));
            return null;
        }

        return [
            'tokens' => $tokens,
            'masks' => $masks,
        ];
    }

    private function parseAndValidateBeneficiaryIds(string $raw, int $schemeId): ?array
    {
        $parts = array_values(array_unique(array_filter(array_map('trim', preg_split('/[\s,;]+/', $raw)))));
        if (empty($parts)) {
            $this->addError('beneficiary_ids_input', 'Please enter at least one valid Beneficiary ID.');
            return null;
        }

        $invalid = [];
        $ids = [];
        foreach ($parts as $part) {
            if (!preg_match('/^\d+$/', $part) || (int) $part <= 0) {
                $invalid[] = $part;
                continue;
            }
            $ids[] = (int) $part;
        }

        if (!empty($invalid)) {
            $this->addError('beneficiary_ids_input', 'Invalid Beneficiary ID(s): ' . implode(', ', array_slice($invalid, 0, 5)));
            return null;
        }

        $ids = array_values(array_unique($ids));
        $found = BeneficiaryPersonalDetail::where('scheme_id', $schemeId)
            ->whereIn('beneficiary_id', $ids)
            ->pluck('beneficiary_id')
            ->map(fn($id) => (int) $id)
            ->all();

        $missing = array_values(array_diff($ids, $found));
        if (!empty($missing)) {
            $this->addError(
                'beneficiary_ids_input',
                'Beneficiary ID(s) not found for the selected scheme: ' . implode(', ', array_slice($missing, 0, 5))
            );
            return null;
        }

        return $ids;
    }

    private function resolveTargetModel(): array
    {
        $locationScope = array_filter([
            'district_id' => $this->district_id !== '' ? (int) $this->district_id : null,
            'rural_urban' => $this->rural_urban !== '' ? (int) $this->rural_urban : null,
            'block_id' => $this->block_id !== '' ? (int) $this->block_id : null,
            'municipality_id' => $this->municipality_id !== '' ? (int) $this->municipality_id : null,
            'gp_id' => $this->gp_id !== '' ? (int) $this->gp_id : null,
            'ward_id' => $this->ward_id !== '' ? (int) $this->ward_id : null,
        ], fn($v) => $v !== null);

        if (!empty($locationScope['gp_id'])) {
            return [Panchayat::class, $locationScope['gp_id'], SchemeCapacity::CAPACITY_LOCATION, $locationScope];
        }
        if (!empty($locationScope['ward_id'])) {
            return [Ward::class, $locationScope['ward_id'], SchemeCapacity::CAPACITY_LOCATION, $locationScope];
        }
        if (!empty($locationScope['block_id'])) {
            return [Block::class, $locationScope['block_id'], SchemeCapacity::CAPACITY_LOCATION, $locationScope];
        }
        if (!empty($locationScope['municipality_id'])) {
            return [Municipality::class, $locationScope['municipality_id'], SchemeCapacity::CAPACITY_LOCATION, $locationScope];
        }
        if (!empty($locationScope['district_id'])) {
            return [District::class, $locationScope['district_id'], SchemeCapacity::CAPACITY_LOCATION, $locationScope];
        }

        return [Scheme::class, (int) $this->scheme_id, SchemeCapacity::CAPACITY_FULL_SCHEME, []];
    }

    private function applyLocationScope(array $scope): void
    {
        if (!empty($scope['district_id'])) {
            $this->district_id = (string) $scope['district_id'];
        }
        if (!empty($scope['rural_urban'])) {
            $this->rural_urban = (string) $scope['rural_urban'];
            $this->updatedRuralUrban($this->rural_urban);
        }
        if (!empty($scope['block_id'])) {
            $this->block_id = (string) $scope['block_id'];
            $this->updatedBlockId($this->block_id);
        }
        if (!empty($scope['municipality_id'])) {
            $this->municipality_id = (string) $scope['municipality_id'];
            $this->updatedMunicipalityId($this->municipality_id);
        }
        if (!empty($scope['gp_id'])) {
            $this->gp_id = (string) $scope['gp_id'];
        }
        if (!empty($scope['ward_id'])) {
            $this->ward_id = (string) $scope['ward_id'];
        }
    }

    private function refreshExistingBlockStatus(): void
    {
        if ($this->scheme_id === '') {
            $this->has_existing_block = false;
            return;
        }

        $q = SchemePermissionSetting::active()
            ->where('scheme_id', (int) $this->scheme_id)
            ->where('is_restricted', 1);

        if ($this->district_id !== '') {
            $q->where(function ($sub) {
                $sub->whereNull('district_id')->orWhere('district_id', (int) $this->district_id);
            });
        }

        $this->has_existing_block = $q->exists();
    }

    private function createRestrictionBlockRules(array $locationScope, ?int $userId): void
    {
        $permissionIds = SchemeLookupHelper::resolvePermissionIdsForActions(
            (array) $this->action_types,
            (int) $this->entry_type
        );
        if (empty($permissionIds)) {
            return;
        }

        $existingPermIds = SchemePermissionSetting::active()
            ->where('scheme_id', (int) $this->scheme_id)
            ->whereIn('permission_id', $permissionIds)
            ->where('is_restricted', 1)
            ->whereNull('user_id')
            ->where('district_id', $locationScope['district_id'] ?? null)
            ->where('rural_urban', $locationScope['rural_urban'] ?? null)
            ->where('block_id', $locationScope['block_id'] ?? null)
            ->where('municipality_id', $locationScope['municipality_id'] ?? null)
            ->where('gp_id', $locationScope['gp_id'] ?? null)
            ->where('ward_id', $locationScope['ward_id'] ?? null)
            ->pluck('permission_id')
            ->all();

        $newPermIds = array_values(array_diff($permissionIds, $existingPermIds));
        if (empty($newPermIds)) {
            return;
        }

        $groupId = (string) Str::uuid();
        $now = now();
        $rowsToInsert = array_map(fn($permId) => [
            'group_id' => $groupId,
            'scheme_id' => (int) $this->scheme_id,
            'permission_id' => $permId,
            'is_restricted' => 1,
            'user_id' => null,
            'district_id' => $locationScope['district_id'] ?? null,
            'subdivision_id' => null,
            'rural_urban' => $locationScope['rural_urban'] ?? null,
            'block_id' => $locationScope['block_id'] ?? null,
            'municipality_id' => $locationScope['municipality_id'] ?? null,
            'gp_id' => $locationScope['gp_id'] ?? null,
            'ward_id' => $locationScope['ward_id'] ?? null,
            'valid_from' => null,
            'valid_to' => null,
            'remarks' => 'Auto-created with Partially Open rule',
            'is_active' => true,
            'created_by' => $userId,
            'updated_by' => $userId,
            'created_at' => $now,
            'updated_at' => $now,
        ], $newPermIds);

        SchemePermissionSetting::insert($rowsToInsert);

        app(SchemeRestrictionServiceInterface::class)::clearCache();
    }

    private function resetForm(): void
    {
        $this->resetValidation();
        $this->editingRuleId = null;
        $this->isCloning = false;
        $this->scheme_id = '';
        $this->action_types = [0];
        $this->entry_type = 0;
        $this->district_id = '';
        $this->rural_urban = '';
        $this->block_id = '';
        $this->municipality_id = '';
        $this->gp_id = '';
        $this->ward_id = '';
        $this->total_capacity = '';
        $this->valid_from = '';
        $this->valid_to = '';
        $this->aadhaar_numbers = '';
        $this->remarks = '';
        $this->also_block_scheme = false;
        $this->has_existing_block = false;
        $this->existing_tokens = [];
        $this->existing_masks = [];
        $this->append_aadhaars = false;
        $this->beneficiary_ids_input = '';
        $this->existing_beneficiary_ids = [];
        $this->append_beneficiary_ids = false;
        $this->blocksList = [];
        $this->municipalitiesList = [];
        $this->gpsList = [];
        $this->wardsList = [];
    }

    private function isAuthorized(): bool
    {
        return WorkFlowPermissionHelper::isSuperAdmin()
            || WorkFlowPermissionHelper::canDefineWorkflow()
            || WorkFlowPermissionHelper::canSchemeCapacitySetting();
    }

    public function render()
    {
        return view('livewire.partially-open-modal');
    }
}
