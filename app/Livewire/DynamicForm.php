<?php

namespace App\Livewire;

use App\Helpers\{
    DuplicateChecker,
    FormHelper,
    SchemeCapacityHelper,
    WorkFlowPermissionHelper
};
use App\Models\{
    AcceptRejectInfo,
    AgeManagements,
    BeneficiaryAadhaar,
    Codemaster,
    Ifsccodemaster,
    MasterTab,
    UniqueAppBenId,
    CmoSmData,
    DsPhase,
    DynamicWorkflowSchemeModule,
    DynamicWorkflowModule,
    SectionLevelMaster,
    SchemeTabMapping
};
use Illuminate\Support\Facades\{
    Auth,
    Cache,
    Crypt,
    DB,
    File,
    Schema,
    Log
};
use Carbon\Carbon;
use Livewire\Component;
use Throwable;
use App\Attributes\Loggable;
use Illuminate\Validation\ValidationException;
use App\Validation\TabValidationFactory;
use App\Services\TabSavers\TabSaveFactory;
use App\Contracts\DynamicFormHandlerInterface;

#[Loggable(level: 'Normal', nickname: 'Dynamic Form Entry')]

class DynamicForm extends Component
{
    public $schemeId;

    public array $views = [];

    public $tabs;

    public $activeTab = null;

    public int $currentIndex = 0;

    public bool $isFirst = true;

    public bool $isLast = false;

    public $prevTab = null;

    public $nextTab = null;

    public $saveNext, $grievanceId;

    public $form_preview;

    public array $completedTabs = [];

    public bool $allTabsCompleted = false;

    public $applicationId;

    public $beneficiaryId;

    public $moduleCode;

    public $moduleId;

    public $schemeModuleId = null;

    public $moduleName = '';

    public $navMessage = null;

    public $navMessageType = 'success';

    public $showFinalModal = false;

    public array $formData = [];

    public bool $aadhaarVerified = false;

    public $aadhaarPayload = [];

    public $filter_data = [];

    public $schemeName;

    public array $appTypeOptions = [];

    public $heading = '';

    public $maxDate;

    public $minDate;

    public $minDOB;

    public $maxDOB;

    public $isEdit = false;

    public $actionType = 0;

    protected $listeners = [
        'document-validation-passed' => 'onDocumentTabPassed',
        'document-validation-failed' => 'onDocumentTabFailed',
        'aadhaarChecked' => 'onAadhaarChecked',
        'aadhaarCheckedReset' => 'onAadhaarCheckedReset',
    ];

    // Livewire event listener 
    public function onAadhaarCheckedReset()
    {
        $this->aadhaarVerified = false;
        $this->aadhaarPayload = [];
        $this->applicationId = null;
        $this->beneficiaryId = null;
        $this->formData = [];
        $this->initFormDataDefaults();
        $this->completedTabs = [];
        $this->allTabsCompleted = false;
        if (!empty($this->views)) {
            $this->activeTab = (string) $this->views[0];
            $this->updateTabNavigation();
        }
    }
    // Livewire event listener 
    public function onAadhaarChecked($data)
    {
        $aadhaarToken = $data['aadhaar_token'] ?? null;
        if ($this->schemeId && $aadhaarToken) {
            $entryAccess = $data['entry_access'] ?? app(DynamicFormHandlerInterface::class)->evaluateEntryAccess(
                (int) $this->schemeId,
                null,
                null,
                $aadhaarToken
            );
            if (!$entryAccess['allowed']) {
                $this->aadhaarVerified = false;
                $this->aadhaarPayload = [];
                $this->dispatch('toastr', [
                    'type' => 'error',
                    'message' => $entryAccess['message'],
                ]);
                return;
            }
        }

        $this->aadhaarVerified = true;
        $this->aadhaarPayload = [
            // 'encoded' => $data['encoded'],
            // 'hash' => $data['hash'],
            'aadhaar_token' => $data['aadhaar_token'],
        ];
        $this->navMessage = null;
        $this->navMessageType = 'success';
        $this->applicationId = null;
        $this->beneficiaryId = null;
        $this->formData = [];
        $this->initFormDataDefaults();
        $this->completedTabs = [];
        $this->allTabsCompleted = false;
        if (!empty($this->views)) {
            $this->activeTab = (string) $this->views[0];
            $this->updateTabNavigation();
        }
    }
    // Livewire event listener 
    public function onDocumentTabPassed()
    {
        $this->markTabCompleted($this->activeTab);

        if ($this->isLast) {

            $tabsData = $this->prepareTabsReviewData();

            $this->dispatch(
                'openFinalModal',
                applicationId: $this->applicationId,
                tabsData: $tabsData,
                schemeId: $this->schemeId,
                schemeModuleId: $this->schemeModuleId
            );
            $this->dispatch('hideLoader');
            return;
        }

        if ($this->nextTab) {
            $this->activeTab = (string) $this->nextTab;
            $this->updateTabNavigation();
        }
        $this->dispatch('hideLoader');
    }
    // Livewire event listener 
    public function onDocumentTabFailed()
    {
        $this->dispatch('hideLoader');
    }

    private function loadExistingApplication(): void
    {
        foreach ($this->views as $tabCode) {

            $tab = MasterTab::select('tab_model_name')->where('tab_code', $tabCode)->first();

            if (!$tab || empty($tab->tab_model_name)) {
                continue;
            }

            $modelClass = "App\\Models\\{$tab->tab_model_name}";

            if (!class_exists($modelClass)) {
                continue;
            }

            $record = $modelClass::where('application_id', $this->applicationId)->first();

            if (!$record) {
                continue;
            }

            $this->completedTabs[] = (string) $tabCode;

            $data = $record->toArray();

            $confirmMap = [];

            $this->activeTab = $tabCode;

            $rules = $this->getValidationRulesForActiveTab();

            foreach ($rules as $fieldKey => $ruleSet) {

                $ruleParts = is_array($ruleSet)
                    ? $ruleSet
                    : explode('|', $ruleSet);

                foreach ($ruleParts as $rule) {

                    if (!is_string($rule)) {
                        continue;
                    }

                    if (str_starts_with($rule, 'same:')) {

                        $originalField = str_replace(
                            'formData.',
                            '',
                            substr($rule, 5)
                        );

                        $confirmField = str_replace(
                            'formData.',
                            '',
                            $fieldKey
                        );

                        $confirmMap[$originalField] = $confirmField;
                    }
                }
            }

            foreach ($data as $key => $value) {

                if ($key === 'other_details') {

                    if (is_string($value)) {
                        $value = json_decode($value, true);
                    }

                    if (is_array($value)) {
                        foreach ($value as $jsonKey => $jsonValue) {

                            $this->formData[$jsonKey] = $jsonValue;

                            if (isset($confirmMap[$jsonKey])) {
                                $this->formData[$confirmMap[$jsonKey]] = $jsonValue;
                            }
                        }
                    }

                    continue;
                }

                $this->formData[$key] = $value;

                if (isset($confirmMap[$key])) {
                    $this->formData[$confirmMap[$key]] = $value;
                }
            }
        }

        if (count($this->completedTabs) === count($this->views)) {
            $this->allTabsCompleted = true;
        }
    }

    private function setInitialActiveTab(): void
    {

        if (!empty($this->completedTabs)) {

            $remainingTabs = array_diff($this->views, $this->completedTabs);

            if (!empty($remainingTabs)) {
                $this->activeTab = (string) reset($remainingTabs);
            } else {
                $this->activeTab = (string) end($this->views);
            }
        } else {
            $this->activeTab = (string) $this->views[0];
        }

        $this->updateTabNavigation();
    }

    public function setActiveTab($tabCode)
    {
        $tabCode = (string) $tabCode;

        if (!$this->allTabsCompleted) {
            if (
                $tabCode !== $this->activeTab &&
                !in_array($tabCode, $this->completedTabs, true)
            ) {
                $this->dispatch('hideLoader');
                return;
            }
        }

        $this->activeTab = $tabCode;
        $this->updateTabNavigation();
        $this->dispatch('hideLoader');
    }

    private function markTabCompleted(string $tabCode): void
    {
        if (!in_array($tabCode, $this->completedTabs, true)) {
            $this->completedTabs[] = $tabCode;
        }
        if (count($this->completedTabs) === count($this->views)) {
            $this->allTabsCompleted = true;
        }
    }

    private function prepareTabsReviewData()
    {
        $review = [];
        $json = $this->getSchemeJson();

        // Pre-fetch all section level names to avoid N+1 queries
        $sectionLevelIds = [];
        foreach ($json['tabs'] ?? [] as $tab) {
            foreach ($tab['fields'] ?? [] as $field) {
                if (!empty($field['section_level_id'])) {
                    $sectionLevelIds[] = $field['section_level_id'];
                }
            }
        }
        $sectionNames = [];
        if (!empty($sectionLevelIds)) {
            $sectionNames = SectionLevelMaster::whereIn('id', array_unique($sectionLevelIds))
                ->pluck('section_level_name', 'id')
                ->toArray();
        }

        foreach ($json['tabs'] ?? [] as $tab) {

            $tabCode = (string) ($tab['tab_code'] ?? '');
            $tabName = $tab['tab_name'] ?? 'Tab';

            if (!$tabCode) {
                continue;
            }

            if (!isset($review[$tabCode])) {
                $review[$tabCode] = [
                    'tab_code' => $tabCode,
                    'tab_name' => $tabName,
                    'fields' => [],
                ];
            }
            if ($tabCode === '104') {
                continue;
            }
            foreach ($tab['fields'] ?? [] as $field) {

                if (empty($field['field_name'])) {
                    continue;
                }
                $fieldName = $field['field_name'];

                if (!array_key_exists($fieldName, $this->formData)) {
                    continue;
                }

                $label = $field['level_name']
                    ?? ucfirst(str_replace('_', ' ', $fieldName));

                $value = FormHelper::resolveValue(
                    $field,
                    data_get($this->formData, $fieldName),
                    $this->formData
                );

                $sectionName = null;
                if (!empty($field['section_level_id']) && isset($sectionNames[$field['section_level_id']])) {
                    $sectionName = $sectionNames[$field['section_level_id']];
                }

                $review[$tabCode]['fields'][] = [
                    'label' => $label,
                    'value' => $value,
                    'field_name' => $fieldName,
                    'field_type' => $field['field_type'] ?? 'text',
                    'section_name' => $sectionName,
                ];
            }
        }

        return array_values($review);
    }

    private function updateTabNavigation(): void
    {
        $index = array_search((string) $this->activeTab, $this->views, true);

        $this->currentIndex = $index;
        $this->isFirst = ($index === 0);
        $this->isLast = ($index === count($this->views) - 1);
        $this->prevTab = $this->views[$index - 1] ?? null;
        $this->nextTab = $this->views[$index + 1] ?? null;
    }

    private function loadScheme($schemeId)
    {
        $this->schemeId = $schemeId;
        $this->views = [];

        $path = resource_path("views/schemes/scheme_{$schemeId}");

        if (!File::exists($path)) {
            return;
        }

        foreach (File::files($path) as $file) {
            $this->views[] = str_replace('.blade.php', '', $file->getFilename());
        }

        $orderedTabs = SchemeTabMapping::where('scheme_id', $schemeId)
            ->where('is_active', true)
            ->orderBy('position')
            ->pluck('tab_code')
            ->toArray();

        if (!empty($orderedTabs)) {
            // Keep only tabs that exist as files, ordered by the DB mapping
            $this->views = array_map('strval', array_values(array_intersect($orderedTabs, $this->views)));
        } else {
            sort($this->views);
        }

        $this->tabs = MasterTab::select('id', 'tab_name', 'tab_icon', 'tab_code')->whereIn('tab_code', $this->views)
            ->get()
            ->keyBy('tab_code');
    }

    private function getSchemeJson(): array
    {
        $path = storage_path("app/final_schemes_formdata/scheme_{$this->schemeId}.json");

        if (!File::exists($path)) {
            return [];
        }

        return json_decode(File::get($path), true);
    }

    public function updatedFormDataIfscode($value)
    {
        if (strlen($value) !== 11) {
            $this->formData['bankname'] = '';
            $this->formData['bank_branch_name'] = '';

            return;
        } else {
            $ifsc = strtoupper($value);
            $this->formData['ifscode'] = $ifsc;
            // $ifs = Ifsccodemaster::with('bankmaster')
            //     ->where('code', $ifsc)
            //     ->where('is_active', 1)
            //     ->first();
            $ifs = Ifsccodemaster::select(['id', 'code', 'branch', 'bankmaster_id'])
                ->with([
                    'bankmaster' => function ($query) {
                        $query->select(['id', 'name']);
                    }
                ])
                ->where('code', $ifsc)
                ->where('is_active', 1)
                ->first();
        }
        if ($ifs) {
            $this->formData['bankname'] = $ifs->bankmaster->name ?? '';
            $this->formData['bank_branch_name'] = $ifs->branch ?? '';
            $this->resetErrorBag('formData.ifscode');
        } else {
            $this->formData['bankname'] = '';
            $this->formData['bank_branch_name'] = '';

            $this->addError(
                'formData.ifscode',
                'This IFSC code is not registered.'
            );
        }
    }

    public function updatedFormDataApplicationType($value)
    {
        if (empty($value)) {
            $this->resetErrorBag('formData.application_type');
            return;
        }

        if (!array_key_exists($value, $this->appTypeOptions)) {
            $this->addError('formData.application_type', 'Unauthorized application type.');
            $this->formData['application_type'] = null;
            return;
        }

        $capacityResult = app(DynamicFormHandlerInterface::class)->isCapacityAvailable(
            (int) $this->schemeId,
            (int) $this->actionType,
            [(int) $value],
            (bool) $this->isEdit,
            $this->applicationId,
            $this->aadhaarPayload['aadhaar_token'] ?? null
        );

        if (!$capacityResult['is_processed']) {
            $msg = $capacityResult['message'] ?? \App\Helpers\SchemeCapacityHelper::formatExceededMessage($capacityResult);
            $this->addError('formData.application_type', $msg);
            $this->dispatch('toastr', [
                'type' => 'error',
                'message' => $msg,
            ]);
            $this->formData['application_type'] = null;
            return;
        }

        $this->resetErrorBag('formData.application_type');
    }

    public function updatedFormDataDob($value)
    {
        if (!empty($value)) {
            $this->formData['age'] = Carbon::parse($value)->age;
        } else {
            $this->formData['age'] = null;
        }
    }

    // Called Automatically, mainly used when validation is being done
    protected function validationAttributes(): array
    {
        $json = $this->getSchemeJson();
        $attributes = [];
        foreach ($json['tabs'] ?? [] as $tab) {
            if ((string) $tab['tab_code'] !== (string) $this->activeTab) {
                continue;
            }
            foreach ($tab['fields'] ?? [] as $field) {
                if (!empty($field['field_name']) && !empty($field['level_name'])) {
                    $attributes["formData.{$field['field_name']}"] = $field['level_name'];

                    if ((string)$this->activeTab === '102') {
                        $attributes["formData.cur_{$field['field_name']}"] = 'Current ' . $field['level_name'];
                    }
                }
            }
        }

        return $attributes;
    }

    // Called Automatically, mainly used when validation is being done
    protected function messages(): array
    {
        return [

            'formData.*.accepted' => 'Please confirm: :attribute.',
            'formData.*.required' => ':attribute is required.',
            'formData.*.regex' => 'Invalid format for :attribute.',
            'formData.*.numeric' => ':attribute must be a number.',
            'formData.*.date' => ':attribute must be a date.',
            'formData.*.required_if' => ':attribute is required.',
            'formData.*.required_unless' => ':attribute is required.',
        ];
    }

    // For if(isFirst && !isLast) Server Validation -> Application type permission -> Capacity -> Check application ID present -> Duplicate Check -> Save
    #[Loggable(level: 'Moderate', nickname: 'Save Application details')]
    public function saveAndNext($nextTab)
    {
        if ((string) $this->activeTab === '104') {
            $this->dispatch('check-documents-before-next');
            $this->dispatch('hideLoader');
            return;
        }
        $rules = $this->getValidationRulesForActiveTab();

        if (!empty($rules)) {
            // Ensure all keys exist in formData to trigger required rules even if field wasn't touched
            foreach ($rules as $key => $r) {
                $dottedKey = str_replace('formData.', '', $key);
                if (!array_key_exists($dottedKey, $this->formData)) {
                    $this->formData[$dottedKey] = null;
                }
            }
            try {
                $this->validate($rules);
            } catch (\Illuminate\Validation\ValidationException $e) {
                $this->dispatch('hideLoader');
                $this->dispatch('toastr', [
                    'type' => 'error',
                    'message' => 'Validation failed: ' . implode(', ', \Illuminate\Support\Arr::flatten($e->errors())),
                ]);
                throw $e;
            }
        }

        if ($this->isFirst) {
            $handler = app(DynamicFormHandlerInterface::class);
            try {
                $handler->processSubmission(
                    $this->formData,
                    (int) $this->schemeId,
                    (int) $this->actionType,
                    $this->isEdit,
                    $this->applicationId,
                    $this->aadhaarPayload['aadhaar_token'] ?? null
                );
            } catch (\Exception $e) {
                $this->dispatch('hideLoader');
                $this->dispatch('toastr', [
                    'type' => 'error',
                    'message' => $e->getMessage(),
                ]);
                return;
            }
        }
        $this->ensureApplicationIds();
        if (!$this->checkDuplicateEntries()) {
            $this->dispatch('hideLoader');
            return;
        }

        $saved = $this->saveCurrentTabData();

        if ($saved !== true) {
            $this->dispatch('hideLoader');
            $this->dispatch('toastr', [
                'type' => 'error',
                'message' => 'Save failed. Please check the form.',
            ]);
            return;
        }
        $this->markTabCompleted($this->activeTab);

        if ($nextTab) {
            $this->activeTab = (string) $nextTab;
            $this->updateTabNavigation();
        }
        $this->dispatch('hideLoader');
    }

    // For if(isFirst && !isLast) Server Validation -> Application type permission -> Capacity -> Check application ID present -> Duplicate Check -> Save
    public function finalSubmit()
    {

        if (!$this->isLast) {
            $this->dispatch('hideLoader');
            return;
        }

        $handler = app(DynamicFormHandlerInterface::class);
        try {
            $handler->processSubmission(
                $this->formData,
                (int) $this->schemeId,
                (int) $this->actionType,
                $this->isEdit,
                $this->applicationId,
                $this->aadhaarPayload['aadhaar_token'] ?? null
            );
        } catch (\Exception $e) {
            $this->dispatch('hideLoader');
            $this->dispatch('toastr', [
                'type' => 'error',
                'message' => $e->getMessage(),
            ]);
            return;
        }

        if ((string) $this->activeTab === '104') {
            $this->dispatch('check-documents-before-next');
            $this->dispatch('hideLoader');
            return;
        }

        $rules = $this->getValidationRulesForActiveTab();

        try {
            if (!empty($rules)) {
                $this->validate($rules);
            }
        } catch (ValidationException $e) {
            $this->dispatch('hideLoader');
            throw $e;
        }

        $this->ensureApplicationIds();
        $this->saveCurrentTabData();

        $tabsData = $this->prepareTabsReviewData();

        if (!$this->checkDuplicateEntries()) {
            $this->dispatch('hideLoader');
            return;
        }

        $this->dispatch(
            'openFinalModal',
            applicationId: $this->applicationId,
            tabsData: $tabsData,
            schemeId: $this->schemeId,
            schemeModuleId: $this->schemeModuleId
        );
        $this->dispatch('hideLoader');
    }

    // For checking the Capacity of the scheme via Service Handler
    // private function checkCapacity(): bool
    // {
    //     if ($this->isEdit || !empty($this->applicationId)) {
    //         return true;
    //     }
    //     $result = SchemeCapacityHelper::check(
    //         $this->schemeId,
    //         $this->actionType,
    //         [(int) $this->formData['application_type']]
    //     );
    //     if (!$result['is_processed']) {
    //         $msg = 'Capacity exceeded for ' . ($result['model'] ?? 'Scheme') .
    //             '! Available: ' . ($result['remaining_capacity'] ?? 0);
    //         $this->dispatch('toastr', [
    //             'type' => 'error',
    //             'message' => $msg,
    //         ]);
    //         return false;
    //     }
    //     return true;
    // }

    // For checking if the application_type that was submitted, operator has permission to submit an entry. Used for checking before saving
    // private function checkApplicationTypePermission: bool
    // {
    //     $type = $this->formData['application_type'] ?? null;

    //     if (empty($type)) {
    //         $this->dispatch('toastr', [
    //             'type' => 'error',
    //             'message' => 'Application type is required or not authorized.'
    //         ]);
    //         return false;
    //     }

    //     if ($type == 1 && !WorkFlowPermissionHelper::canNormalEntryAllow($this->schemeId)) {

    //         $this->dispatch('toastr', [
    //             'type' => 'error',
    //             'message' => 'Normal entry is not allowed.'
    //         ]);

    //         return false;
    //     }

    //     if ($type == 2 && !WorkFlowPermissionHelper::canDuareSarkarEntryAllow($this->schemeId)) {

    //         $this->dispatch('toastr', [
    //             'type' => 'error',
    //             'message' => 'Duare Sarkar entry is not allowed.'
    //         ]);
    //         return false;
    //     }
    //     return true;
    // }

    // Load the application types that have permission for the application_type <select>
    private function loadAppTypeOptions(): void
    {
        $json = $this->getSchemeJson();
        $rawOptions = [];
        foreach ($json['tabs'] ?? [] as $tab) {
            foreach ($tab['fields'] ?? [] as $field) {

                if (($field['field_name'] ?? '') === 'application_type') {
                    $rawOptions = $field['options'] ?? [];
                    break 2;
                }
            }
        }

        $handler = app(DynamicFormHandlerInterface::class);
        $this->appTypeOptions = $handler->getPermittedApplicationTypes((int) $this->schemeId, $rawOptions);
    }

    // private function loadAppTypeOptions(): void
    // {
    //     $json = $this->getSchemeJson();
    //     $options = [];
    //     foreach ($json['tabs'] ?? [] as $tab) {
    //         foreach ($tab['fields'] ?? [] as $field) {

    //             if (($field['field_name'] ?? '') === 'application_type') {
    //                 $options = $field['options'] ?? [];
    //                 break 2;
    //             }
    //         }
    //     }
    //     if (!WorkFlowPermissionHelper::canNormalEntryAllow($this->schemeId)) {
    //         unset($options[1]);
    //     }
    //     if (!WorkFlowPermissionHelper::canDuareSarkarEntryAllow($this->schemeId)) {
    //         unset($options[2]);
    //     }
    //     $this->appTypeOptions = $options;
    // }

    // Save Data to table
    private function saveCurrentTabData(): bool
    {
        if (!$this->checkDuplicateEntries()) {
            return false;
        }

        $saver = TabSaveFactory::make((string) $this->schemeId, (string) $this->activeTab);

        return $saver->save($this);
    }

    // Ensure Application id and beneficiary Id is present
    private function ensureApplicationIds(): void
    {
        if ($this->applicationId && $this->beneficiaryId) {
            return;
        }
        $row = UniqueAppBenId::create([
            'scheme_id' => $this->schemeId,
            'module_id' => $this->moduleId,
        ]);
        $beneficiary_id_obj = UniqueAppBenId::select('beneficiary_id')->where('application_id', $row->application_id)->first();
        $this->applicationId = $row->application_id;
        $this->beneficiaryId = $beneficiary_id_obj->beneficiary_id;

        $this->formData['scheme_id'] = $this->schemeId;
        $this->formData['application_id'] = $this->applicationId;
        $this->formData['beneficiary_id'] = $this->beneficiaryId;
    }

    /**
     * 1. Primary Rules Method (Used Everywhere in Backend)
     * Returns clean Laravel validation rules so $this->validate(...) works natively.
     */
    private function getValidationRulesForActiveTab(): array
    {
        $validator = TabValidationFactory::make((string) $this->schemeId, (string) $this->activeTab);

        return $validator->getLaravelRules();
    }

    /**
     * 2. Structured Rules Method (Used specifically for View / Alpine JS / Blade)
     * Returns full payload including 'level_name' for label mapping and client-side guard.
     */
    private function getValidationRulesWithMetadata(): array
    {
        $validator = TabValidationFactory::make((string) $this->schemeId, (string) $this->activeTab);

        return $validator->getRules();
    }

    // Check if the data being entered is Not duplicated
    private function checkDuplicateEntries(): bool
    {
        if (!$this->applicationId) {
            $this->ensureApplicationIds();
        }
        $result = DuplicateChecker::check(
            $this->schemeId,
            $this->applicationId,
            $this->formData,
            $this->aadhaarPayload
        );
        if (is_array($result)) {
            $this->addError($result['field'], $result['message']);
            $this->dispatch('toastr', [
                'type' => 'error',
                'message' => $result['message'],
            ]);
            return false;
        }

        return true;
    }

    private function initFormDataDefaults(): void
    {
        $json = $this->getSchemeJson();
        foreach ($json['tabs'] ?? [] as $tab) {
            foreach ($tab['fields'] ?? [] as $field) {
                if (empty($field['field_name'])) continue;

                $fieldName = $field['field_name'];

                if (
                    ($field['field_type'] === 'checkbox' && !empty($field['is_multiple'])) ||
                    ($field['field_type'] === 'select' && !empty($field['is_multiple']))
                ) {
                    if (!isset($this->formData[$fieldName])) {
                        $this->formData[$fieldName] = [];
                    }
                }
            }
        }
    }

    public function mount($schemeId = null, $schemeName = null, $saveNext = null, $applicationId = null, $beneficiaryId = null, $form_preview = null, $grievanceId = null, $moduleCode = null, $schemeModuleId = null)
    {
        if ($moduleCode && $schemeId) {
            if (!WorkFlowPermissionHelper::canAccessModule($moduleCode, (int) $schemeId)) {
                abort(403, 'You are not authorized to access this module for the selected scheme.');
            }
        }

        $handler = app(DynamicFormHandlerInterface::class);
        $entryAccess = $handler->evaluateEntryAccess((int) $schemeId);
        if (!$entryAccess['allowed']) {
            session()->flash('error', $entryAccess['message']);
            return redirect()->route('form');
        }

        // if (!WorkFlowPermissionHelper::canEntry($schemeId)) {
        //     abort(403, 'You are not authorized to create entry.');
        // }

        // if (!WorkFlowPermissionHelper::canCreateEntry($schemeId)) {
        //     abort(403, 'You are not authorized for any application type entry.');
        // }

        $this->schemeId = $schemeId;
        $this->loadAppTypeOptions();
        $this->loadScheme($schemeId);
        $this->initFormDataDefaults();

        if (!empty($this->views)) {
            $this->activeTab = (string) $this->views[0];
            $this->updateTabNavigation();
        }
        $this->schemeId = $schemeId;
        $this->schemeName = $schemeName;
        $this->moduleCode = $moduleCode;
        $this->schemeModuleId = $schemeModuleId;

        $schemeModule = null;
        if ($this->schemeModuleId) {
            $schemeModule = DynamicWorkflowSchemeModule::with(['module' => fn($q) => $q->select('id', 'module_name')])
                ->select('id', 'module_id', 'main_module_code')
                ->find($this->schemeModuleId);
        } elseif ($this->moduleCode && $this->schemeId) {
            $schemeModule = DynamicWorkflowSchemeModule::with(['module' => fn($q) => $q->select('id', 'module_name')])
                ->select('id', 'module_id', 'main_module_code')
                ->where('scheme_id', $this->schemeId)
                ->where('main_module_code', $this->moduleCode)
                ->where('is_disabled', false)
                ->first();
            if ($schemeModule) {
                $this->schemeModuleId = $schemeModule->id;
            }
        }

        if ($schemeModule) {
            $this->moduleId = $schemeModule->module_id;
            $this->moduleName = $schemeModule->module?->module_name ?? $schemeModule->main_module_code;
        } elseif ($this->moduleCode) {
            $module = DynamicWorkflowModule::select('id', 'module_name')
                ->where('module_code', $this->moduleCode)
                ->first();
            if ($module) {
                $this->moduleId = $module->id;
                $this->moduleName = $module->module_name;
            } else {
                $this->moduleName = ucwords(str_replace(['_', '-'], ' ', $this->moduleCode));
            }
        }
        $this->heading = 'Government Of West Bengal ' . $this->schemeName . ' Scheme';
        $this->saveNext = $saveNext;
        $this->form_preview = $form_preview;
        $this->applicationId = $applicationId;
        $this->beneficiaryId = $beneficiaryId;

        if ($this->applicationId) {
            $this->aadhaarVerified = true;
            $this->isEdit = true;
            $this->loadExistingApplication();
        }

        if (!empty($this->views)) {
            $this->setInitialActiveTab();
        }

        $this->maxDate = Carbon::now()->format('Y-m-d');
        $this->minDate = Carbon::now()->subYears(2)->format('Y-m-d');
        /* OLD CODE PRESERVED FOR BACKWARD COMPATIBILITY:
        $ageConfig = AgeManagements::select('min_age', 'max_age')->where('scheme_id', $schemeId)->first();
        if ($ageConfig) {
            if ($ageConfig['max_age']) {
                $this->minDOB = now()->subYears($ageConfig['max_age'])->format('Y-m-d');
            }
            if ($ageConfig['min_age']) {
                $this->maxDOB = now()->subYears($ageConfig['min_age'])->format('Y-m-d');
            }
        }
        */

        $ageConfig = AgeManagements::select('min_age', 'max_age', 'is_special', 'special_case')->where('scheme_id', $schemeId)->first();
        if ($ageConfig) {
            $effectiveMinAge = $ageConfig['min_age'] ?? null;
            $effectiveMaxAge = $ageConfig['max_age'] ?? null;

            // If special cases are configured, determine the widest allowed age bounds for the DOB picker
            if (!empty($ageConfig['is_special']) && !empty($ageConfig['special_case'])) {
                $specialCases = is_array($ageConfig['special_case']) ? $ageConfig['special_case'] : json_decode($ageConfig['special_case'], true);
                foreach ((array) $specialCases as $sc) {
                    if (isset($sc['min']) && is_numeric($sc['min'])) {
                        $effectiveMinAge = is_null($effectiveMinAge) ? (int)$sc['min'] : min((int)$effectiveMinAge, (int)$sc['min']);
                    }
                    if (isset($sc['max']) && is_numeric($sc['max'])) {
                        $effectiveMaxAge = is_null($effectiveMaxAge) ? (int)$sc['max'] : max((int)$effectiveMaxAge, (int)$sc['max']);
                    }
                }
            }

            if ($effectiveMaxAge) {
                $this->minDOB = now()->subYears($effectiveMaxAge)->format('Y-m-d');
            }
            if ($effectiveMinAge) {
                $this->maxDOB = now()->subYears($effectiveMinAge)->format('Y-m-d');
            }
        }
        if ($grievanceId) {
            $this->grievanceId = $grievanceId;
        }
        $select_lgd = session('lgd_session');

        if (!empty($select_lgd['district_id'])) {
            $this->filter_data['created_by_dist_code'] = Crypt::decryptString($select_lgd['district_id']);
        }

        if (!empty($select_lgd['block_id'])) {
            $this->filter_data['created_by_local_body_code'] = Crypt::decryptString($select_lgd['block_id']);
        }

        if (!empty($select_lgd['subdivision_id'])) {
            $this->filter_data['created_by_local_body_code'] = Crypt::decryptString($select_lgd['subdivision_id']);
        }
    }

    public function render()
    {
        // Resolves rules for active tab (e.g. ['formData.first_name' => 'required|string|max:150'])
        $activeRules = $this->getValidationRulesWithMetadata();

        return view('livewire.dynamic-form', [
            'activeRules' => $activeRules,
        ]);
    }

    // ------------------------------VVVV-- The Below methods are not being used as per my investigation --VVVV-----------------------------------

    // private function saveCurrentTabData(): bool
    // {
    //     if (!$this->applicationId) {
    //         return false;
    //     }
    //     $tab = DB::table('master_tabs')
    //         ->where('tab_code', $this->activeTab)
    //         ->first();
    //     if (!$tab || empty($tab->tab_model_name)) {
    //         return false;
    //     }
    //     $modelClass = "App\\Models\\{$tab->tab_model_name}";
    //     if (!class_exists($modelClass)) {
    //         return false;
    //     }
    //     $json = $this->getSchemeJson();
    //     $dbData = [
    //         'scheme_id' => $this->schemeId,
    //         'application_id' => $this->applicationId,
    //         'beneficiary_id' => $this->beneficiaryId,
    //     ];
    //     $otherDetails = [];
    //     foreach ($json['tabs'] ?? [] as $tabJson) {
    //         if ((string) $tabJson['tab_code'] !== (string) $this->activeTab) {
    //             continue;
    //         }
    //         foreach ($tabJson['fields'] ?? [] as $field) {
    //             $fieldName = $field['field_name'];
    //             if (!array_key_exists($fieldName, $this->formData)) {
    //                 continue;
    //             }
    //             if (!empty($field['db_column']) && $field['db_column'] !== 'other_details') {
    //                 $dbData[$field['db_column']] = $this->formData[$fieldName];
    //             } elseif (!empty($field['db_column']) && $field['db_column'] == 'other_details') {
    //                 $otherDetails[$fieldName] = $this->formData[$fieldName];
    //             } else {
    //                 continue;
    //             }
    //         }
    //     }
    //     if (!empty($otherDetails)) {
    //         $dbData['other_details'] = $otherDetails;
    //     }
    //     $model = new $modelClass;
    //     $tableName = $model->getTable();
    //     $columns = Cache::remember(
    //         "Schema_columns_$tableName",
    //         86400,
    //         fn() => Schema::getColumnListing($tableName)
    //     );

    //     $extraFields = [
    //         'created_by_dist_code' => $this->filter_data['created_by_dist_code'] ?? null,
    //         'created_by_local_body_code' => $this->filter_data['created_by_local_body_code'] ?? null,
    //         'created_by' => Auth::id(),
    //         'updated_by' => Auth::id(),
    //     ];
    //     if (!$this->isEdit) {
    //         if (!empty($this->formData['ds_registration_no'])) {
    //             $currentPhase = DsPhase::where('is_current', true)->value('phase_code');
    //             $extraFields['ds_phase'] = $currentPhase;
    //         }
    //     }
    //     foreach ($extraFields as $column => $value) {
    //         if (in_array($column, $columns)) {
    //             $dbData[$column] = $value;
    //         }
    //     }
    //     $dbData = array_intersect_key(
    //         $dbData,
    //         array_flip($columns)
    //     );
    //     if (!$this->checkDuplicateEntries()) {
    //         return false;
    //     }

    //     DB::beginTransaction();
    //     try {
    //         $existingRecord = $modelClass::where('application_id', $this->applicationId)->first();
    //         if ($existingRecord) {
    //             if ($existingRecord['application_type']) {
    //                 $dbData['application_type'] = $existingRecord['application_type'];
    //                 $dbData['ds_date'] = $existingRecord['ds_date'];
    //                 $dbData['ds_registration_no'] = $existingRecord['ds_registration_no'];
    //             }

    //             $updated = $existingRecord->update($dbData);
    //             if ($updated) {
    //                 $this->navMessage = 'Application updated successfully! ID: ' . $this->applicationId;
    //                 $this->navMessageType = 'success';
    //                 $this->dispatch('toastr', [
    //                     'type' => 'success',
    //                     'message' => 'Application updated successfully. Application ID: ' . $this->applicationId,
    //                 ]);
    //                 DB::commit();

    //                 return true;
    //             }
    //         } else {
    //             $created = $modelClass::create($dbData);
    //             if ($this->isFirst) {

    //                 if ($this->aadhaarVerified && !empty($this->aadhaarPayload) && $created) {
    //                     BeneficiaryAadhaar::create(
    //                         [
    //                             'application_id' => $this->applicationId,
    //                             'beneficiary_id' => $this->beneficiaryId,
    //                             'scheme_id' => $this->schemeId,
    //                             'aadhaar_hash' => $this->aadhaarPayload['hash'],
    //                             'encoded_aadhaar' => $this->aadhaarPayload['encoded'],
    //                             'encode_key' => null,
    //                             'aadhaar_vault' => $this->aadhaarPayload['hash'],
    //                         ]
    //                     );
    //                     if ($this->grievanceId) {
    //                         $grievanceId = Crypt::decryptString($this->grievanceId);
    //                         $CmoSmData = CmoSmData::find($grievanceId);
    //                         $CmoSmData->lb_application_id = $this->applicationId;
    //                         $CmoSmData->is_mark = 1;
    //                         $CmoSmData->save();
    //                     }
    //                 }

    //                 $AcceptRejectInfo = new AcceptRejectInfo;
    //                 $AcceptRejectInfo->application_id = $this->applicationId;
    //                 $AcceptRejectInfo->beneficiary_id = $this->beneficiaryId;
    //                 $AcceptRejectInfo->ip_address = request()->ip();
    //                 $AcceptRejectInfo->scheme_id = $this->schemeId;
    //                 $AcceptRejectInfo->user_id = Auth::id();
    //                 $AcceptRejectInfo->browser = request()->header('User-Agent');
    //                 $AcceptRejectInfo->model_name = null;
    //                 $AcceptRejectInfo->op_type = Codemaster::getIdByCode(2106);
    //                 $AcceptRejectInfo->revert_reason_cause_id = null;
    //                 $AcceptRejectInfo->revert_reason_remarks = null;
    //                 $AcceptRejectInfo->parent_id = AcceptRejectInfo::where('application_id', $this->applicationId)
    //                     ->latest('id')
    //                     ->value('id') ?? null;
    //                 $AcceptRejectInfo->save();
    //             }

    //             if ($created) {
    //                 if ($this->isFirst) {
    //                     if ($AcceptRejectInfo) {
    //                         DB::commit();
    //                         $this->navMessage = 'Application created successfully! ID: ' . $this->applicationId;
    //                         $this->navMessageType = 'success';

    //                         $this->dispatch('toastr', [
    //                             'type' => 'success',
    //                             'message' => 'Application created successfully. Application ID: ' . $this->applicationId,
    //                         ]);

    //                         return true;
    //                     } else {
    //                         DB::rollBack();
    //                         $this->dispatch('toastr', [
    //                             'type' => 'error',
    //                             'message' => 'Application not created. Please try again.',
    //                         ]);

    //                         return false;
    //                     }
    //                 } else {
    //                     DB::commit();
    //                     $this->navMessage = 'Application created successfully! ID: ' . $this->applicationId;
    //                     $this->navMessageType = 'success';
    //                     $this->dispatch('toastr', [
    //                         'type' => 'success',
    //                         'message' => 'Application created successfully. Application ID: ' . $this->applicationId,
    //                     ]);

    //                     return true;
    //                 }
    //             } else {
    //                 DB::rollBack();
    //                 $this->dispatch('toastr', [
    //                     'type' => 'error',
    //                     'message' => 'Application not created. Please try again.',
    //                 ]);

    //                 return false;
    //             }
    //         }
    //     } catch (Throwable $e) {
    //         dd($e);
    //         DB::rollBack();
    //         $this->dispatch('toastr', [
    //             'type' => 'error',
    //             'message' => 'Something went wrong while saving data. Please try again.',
    //         ]);

    //         return false;
    //     }

    //     return false;
    // }

    // private function getValidationRulesForActiveTab(): array
    // {
    //     $json = $this->getSchemeJson();
    //     $rules = [];
    //     $ageConfig = AgeManagements::where('scheme_id', $this->schemeId)->first();
    //     foreach ($json['tabs'] ?? [] as $tab) {
    //         if ((string) $tab['tab_code'] !== (string) $this->activeTab) {
    //             continue;
    //         }
    //         foreach ($tab['fields'] ?? [] as $field) {
    //             $fieldName = $field['field_name'];
    //             $fieldRules = explode('|', $field['validation_rule'] ?? '');
    //             if ($field['field_type'] === 'checkbox') {

    //                 $fieldRules = array_map(function ($rule) {

    //                     return $rule === 'required'
    //                         ? 'accepted'
    //                         : $rule;
    //                 }, $fieldRules);
    //             }
    //             if ($fieldName === 'age' && $ageConfig) {
    //                 $fieldRules = array_filter($fieldRules, function ($rule) {
    //                     $r = trim($rule);

    //                     return !str_starts_with($r, 'min:') &&
    //                         !str_starts_with($r, 'max:') &&
    //                         $r !== 'integer' &&
    //                         $r !== 'numeric';
    //                 });
    //                 $fieldRules[] = 'integer';
    //                 if (!is_null($ageConfig->min_age)) {
    //                     $fieldRules[] = "min:{$ageConfig->min_age}";
    //                 }
    //                 if (!is_null($ageConfig->max_age)) {
    //                     $fieldRules[] = "max:{$ageConfig->max_age}";
    //                 }
    //             }
    //             if ($fieldName === 'dob' && $ageConfig) {
    //                 $fieldRules = array_filter($fieldRules, function ($rule) {
    //                     $r = trim($rule);

    //                     return !str_starts_with($r, 'after_or_equal:') &&
    //                         !str_starts_with($r, 'before_or_equal:');
    //                 });
    //                 if (!is_null($ageConfig->max_age)) {
    //                     $minDate = now()->subYears($ageConfig->max_age)->format('Y-m-d');
    //                     $fieldRules[] = "after_or_equal:{$minDate}";
    //                 }
    //                 if (!is_null($ageConfig->min_age)) {
    //                     $maxDate = now()->subYears($ageConfig->min_age)->format('Y-m-d');
    //                     $fieldRules[] = "before_or_equal:{$maxDate}";
    //                 }
    //             }

    //             $rules["formData.{$fieldName}"] = array_values(array_filter($fieldRules));
    //         }
    //     }

    //     return $rules;
    // }
}
