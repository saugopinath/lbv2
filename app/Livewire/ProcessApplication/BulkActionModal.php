<?php

namespace App\Livewire\ProcessApplication;

use App\Contracts\WorkflowServiceInterface;
use App\Helpers\CheckAuthHelper;
use App\Helpers\WorkFlowPermissionHelper;
use App\Models\AcceptRejectInfo;
use App\Models\BeneficiaryPersonalDetail;
use App\Models\Codemaster;
use App\Models\SchemeCapacity;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\On;
use Livewire\Component;
use Carbon\Carbon;

class BulkActionModal extends Component
{
    public bool $bulkActionModal = false;

    public array $selectedRows = [];

    public string $bulkActionType = '';

    public ?int $reason = null;

    public string $remark = '';

    public array $reasons = [];

    public array $availableActions = [];

    public $filter_data = [];

    public int $currentUserId;

    public $applicationId;

    public $entryType;

    public $sameLevelRoleId;
    public $nextLevelRoleId;

    public $schemeId;
    public $moduleCode;
    public $schemeModuleId;

    public string $bulkActionTypeLabel = 'Select Operation';

    #[On('openBulkActionModal')]
    public function openModal(array $selectedIds, WorkflowServiceInterface $workflowService)
    {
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

        $this->reset(['bulkActionType', 'reason', 'remark', 'availableActions', 'bulkActionTypeLabel']);
        $this->selectedRows = $selectedIds;

        $this->applicationId = $this->selectedRows['selectedIds']['application_id'];
        $this->entryType = $this->selectedRows['selectedIds']['entry_type'];
        $this->schemeId = $this->selectedRows['selectedIds']['schemeId'];
        $this->moduleCode = $this->selectedRows['selectedIds']['module_code'] ?? null;
        $this->schemeModuleId = $this->selectedRows['selectedIds']['scheme_module_id'] ?? null;

        $levelRoles = $workflowService->getLevelRoles($this->schemeId, null, $this->schemeModuleId, $this->moduleCode);
        if ($levelRoles) {
            $this->sameLevelRoleId = $levelRoles->rank ?? $levelRoles->same_level_role_id;
            $this->nextLevelRoleId = $levelRoles->next_level_role_id;
        }

        if ($this->entryType == 1) {
            $entryType = 1;
        } elseif ($this->entryType == 2) {
            $entryType = 2;
        } else {
            $entryType = null;
        }

        if ($entryType && $levelRoles) {
            $canVerify = WorkFlowPermissionHelper::canBulkActionAllow($entryType, 'verification', true, $this->schemeId);
            $canApprove = WorkFlowPermissionHelper::canBulkActionAllow($entryType, 'approver', true, $this->schemeId);
            $canReject = WorkFlowPermissionHelper::canBulkActionAllow($entryType, 'reject', true, $this->schemeId);
            $canRevert = WorkFlowPermissionHelper::canBulkActionAllow($entryType, 'revert', true, $this->schemeId);

            $defaultForwardLabel = ($canApprove && !$canVerify) ? 'Approve' : 'Verify';
            $verifyLabel = $levelRoles->workflowstep?->label ?? $defaultForwardLabel;
            $approveLabel = $levelRoles->workflowstep?->label ?? 'Approve';

            if (($canVerify || $canApprove) && ((!$levelRoles->is_final_step && !$levelRoles->is_first_step) || ($levelRoles->is_final_step && $levelRoles->is_first_step))) {
                $this->availableActions['V'] = $verifyLabel;
            }

            if (($canApprove || $canVerify) && $levelRoles->is_final_step) {
                $this->availableActions['A'] = $approveLabel;
            }

            if ($canReject && (!$levelRoles->is_first_step || ($levelRoles->is_final_step && $levelRoles->is_first_step))) {
                $this->availableActions['R'] = 'Reject';
            }

            if ($canRevert && (!$levelRoles->is_first_step || ($levelRoles->is_final_step && $levelRoles->is_first_step))) {
                $this->availableActions['T'] = 'Revert';
            }
        }
        $this->bulkActionModal = true;
    }

    public function updatedBulkActionType($value, WorkflowServiceInterface $workflowService)
    {
        if (in_array($value, ['R', 'T'])) {
            if ($value == 'T') {
                $this->nextLevelRoleId = $workflowService->getLevelRoles($this->schemeId, 1)?->same_level_role_id;
            } elseif ($value == 'R') {
                $this->nextLevelRoleId = -100;
            }
            $this->reasons = Codemaster::where('parent_id', 12)
                ->orderBy('id', 'asc')
                ->pluck('name', 'id')
                ->toArray();
        } else {
            $this->reasons = [];
            $this->reason = null;
            $this->remark = '';
        }
    }

    public function performBulkAction(WorkflowServiceInterface $workflowService)
    {
        $validated = $this->validate([
            'bulkActionType' => 'required|in:V,A,R,T',

            'reason' => in_array($this->bulkActionType, ['R', 'T'])
                ? 'required'
                : 'nullable',

            'remark' => in_array($this->bulkActionType, ['R', 'T', 'A', 'V'])
                ? 'required|string|max:255'
                : 'nullable',
        ]);

        $approverRoleId = Codemaster::getIdByCode(23);
        $ids = (array) $this->applicationId;
        $entryType = $this->entryType ? (int) $this->entryType : null;
        $isBulk = count($ids) > 1;

        $authAction = match ($this->bulkActionType) {
            'V' => SchemeCapacity::ACTION_VERIFICATION,
            'A' => SchemeCapacity::ACTION_APPROVAL,
            'R', 'T' => $this->bulkActionType,
            default => null,
        };

        if ($authAction !== null) {
            $items = array_map(fn($id) => [
                'application_id' => (int) $id,
                'entry_type' => $entryType,
            ], $ids);

            $auth = $workflowService->authorizeWorkflowActions(
                (int) $this->schemeId,
                $authAction,
                $items,
                $isBulk
            );
            if (!$auth['allowed']) {
                $this->dispatch('toastr', [
                    'type' => 'error',
                    'message' => $auth['message'],
                ]);
                return;
            }
        }

        if ($this->bulkActionType === 'V') {
            foreach ($ids as $id) {
                DB::beginTransaction();
                try {
                    $dbData = [
                        'next_level_role_id' => $this->nextLevelRoleId,
                        'verification_date' => Carbon::now(),
                        'verified_by' => Auth::id(),
                        'verified_by_ip' => request()->ip(),
                    ];
                    $existingRecord = BeneficiaryPersonalDetail::where('application_id', $id)->where($this->filter_data)->first();
                    $existingRecord->update($dbData);

                    $beneficiary_id = BeneficiaryPersonalDetail::where('application_id', $id)->value('beneficiary_id');
                    $AcceptRejectInfo = new AcceptRejectInfo;
                    $AcceptRejectInfo->application_id = $id;
                    $AcceptRejectInfo->beneficiary_id = $beneficiary_id;
                    $AcceptRejectInfo->ip_address = request()->ip();
                    $AcceptRejectInfo->scheme_id = $this->schemeId;
                    $AcceptRejectInfo->user_id = Auth::id();
                    $AcceptRejectInfo->browser = request()->header('User-Agent');
                    $AcceptRejectInfo->model_name = null;
                    $AcceptRejectInfo->op_type = $approverRoleId;
                    $AcceptRejectInfo->revert_reason_cause_id = null;
                    $AcceptRejectInfo->revert_reason_remarks = $validated['remark'];
                    $AcceptRejectInfo->parent_id = AcceptRejectInfo::where('application_id', $id)
                        ->latest('id')
                        ->value('id') ?? null;
                    $AcceptRejectInfo->save();
                    DB::commit();
                    $this->dispatch('toastr', [
                        'type' => 'success',
                        'message' => 'Application verified successfully!',
                    ]);
                } catch (\Exception $e) {
                    DB::rollBack();
                    throw $e;
                }
            }
        } elseif ($this->bulkActionType === 'A') {
            foreach ($ids as $id) {
                DB::beginTransaction();
                try {

                    $dbData = [
                        'next_level_role_id' => $this->nextLevelRoleId,
                        'is_clean' => 1,
                        'approval_date' => Carbon::now(),
                        'approved_by' => Auth::id(),
                        'approved_by_ip' => request()->ip(),
                    ];
                    $existingRecord = BeneficiaryPersonalDetail::where('application_id', $id)->where($this->filter_data)->first();
                    $existingRecord->update($dbData);

                    $beneficiary_id = BeneficiaryPersonalDetail::where('application_id', $id)->value('beneficiary_id');
                    $AcceptRejectInfo = new AcceptRejectInfo;
                    $AcceptRejectInfo->application_id = $id;
                    $AcceptRejectInfo->beneficiary_id = $beneficiary_id;
                    $AcceptRejectInfo->ip_address = request()->ip();
                    $AcceptRejectInfo->scheme_id = $this->schemeId;
                    $AcceptRejectInfo->user_id = Auth::id();
                    $AcceptRejectInfo->browser = request()->header('User-Agent');
                    $AcceptRejectInfo->model_name = null;
                    $AcceptRejectInfo->op_type = Codemaster::getIdByCode(0);
                    $AcceptRejectInfo->revert_reason_cause_id = null;
                    $AcceptRejectInfo->revert_reason_remarks = $validated['remark'];
                    $AcceptRejectInfo->parent_id = AcceptRejectInfo::where('application_id', $id)
                        ->latest('id')
                        ->value('id') ?? null;
                    $AcceptRejectInfo->save();
                    DB::commit();
                    $this->dispatch('toastr', [
                        'type' => 'success',
                        'message' => 'Application approved successfully!',
                    ]);
                } catch (\Exception $e) {
                    DB::rollBack();
                    throw $e;
                }
            }
        } elseif ($this->bulkActionType === 'T') {

            if (CheckAuthHelper::isCommonApprover()) {
                $next_level_role_id = Codemaster::getIdByCode(22);
            }
            if (CheckAuthHelper::isCommmonVerifier()) {
                $next_level_role_id = Codemaster::getIdByCode(21);
            }
            foreach ($ids as $id) {
                DB::beginTransaction();
                try {
                    $dbData = [
                        'next_level_role_id' => $this->nextLevelRoleId,
                    ];
                    $existingRecord = BeneficiaryPersonalDetail::where('application_id', $id)->where($this->filter_data)->first();
                    $existingRecord->update($dbData);

                    $beneficiary_id = BeneficiaryPersonalDetail::where('application_id', $id)->value('beneficiary_id');
                    $AcceptRejectInfo = new AcceptRejectInfo;
                    $AcceptRejectInfo->application_id = $id;
                    $AcceptRejectInfo->beneficiary_id = $beneficiary_id;
                    $AcceptRejectInfo->ip_address = request()->ip();
                    $AcceptRejectInfo->scheme_id = $this->schemeId;
                    $AcceptRejectInfo->user_id = Auth::id();
                    $AcceptRejectInfo->browser = request()->header('User-Agent');
                    $AcceptRejectInfo->model_name = null;
                    $AcceptRejectInfo->op_type = $next_level_role_id;
                    $AcceptRejectInfo->revert_reason_cause_id = $validated['reason'];
                    $AcceptRejectInfo->revert_reason_remarks = $validated['remark'];
                    $AcceptRejectInfo->parent_id = AcceptRejectInfo::where('application_id', $id)
                        ->latest('id')
                        ->value('id') ?? null;
                    $AcceptRejectInfo->save();
                    // BeneficiaryPersonalDetail::where('application_id', $id)->update([
                    //     'next_level_role_id' => $this->nextLevelRoleId,
                    // ]);
                    DB::commit();
                    $this->dispatch('toastr', [
                        'type' => 'warning',
                        'message' => 'Application reverted successfully!',
                    ]);
                } catch (\Exception $e) {
                    DB::rollBack();
                    throw $e;
                }
            }
        } elseif ($this->bulkActionType === 'R') {
            foreach ($ids as $id) {
                DB::beginTransaction();
                try {
                    $dbData = [
                        'next_level_role_id' => $this->nextLevelRoleId,
                        'is_clean' => 10,
                        'rejection_date' => Carbon::now()->toDateString(),
                    ];
                    $existingRecord = BeneficiaryPersonalDetail::where('application_id', $id)->where($this->filter_data)->first();
                    $existingRecord->update($dbData);

                    $beneficiary_id = BeneficiaryPersonalDetail::where('application_id', $id)->value('beneficiary_id');
                    $AcceptRejectInfo = new AcceptRejectInfo;
                    $AcceptRejectInfo->application_id = $id;
                    $AcceptRejectInfo->beneficiary_id = $beneficiary_id;
                    $AcceptRejectInfo->ip_address = request()->ip();
                    $AcceptRejectInfo->scheme_id = $this->schemeId;
                    $AcceptRejectInfo->user_id = Auth::id();
                    $AcceptRejectInfo->browser = request()->header('User-Agent');
                    $AcceptRejectInfo->model_name = null;
                    $AcceptRejectInfo->op_type = Codemaster::getIdByCode(-1);
                    $AcceptRejectInfo->revert_reason_cause_id = $validated['reason'];
                    $AcceptRejectInfo->revert_reason_remarks = $validated['remark'];
                    $AcceptRejectInfo->parent_id = AcceptRejectInfo::where('application_id', $id)
                        ->latest('id')
                        ->value('id') ?? null;
                    $AcceptRejectInfo->save();
                    DB::commit();
                    $this->dispatch('toastr', [
                        'type' => 'error',
                        'message' => 'Application rejected successfully!',
                    ]);
                } catch (\Exception $e) {
                    DB::rollBack();
                    throw $e;
                }
            }
        }
        $this->bulkActionModal = false;

        $this->reset(['bulkActionType', 'reason', 'remark', 'selectedRows', 'bulkActionTypeLabel']);

        $params = [
            'scheme_id' => Crypt::encryptString($this->schemeId),
        ];
        if (!empty($this->moduleCode)) {
            $params['module'] = Crypt::encryptString($this->moduleCode);
        }

        return redirect()->route('lb-application-list', $params);
    }
    public function render()
    {
        return view('livewire.process-application.bulk-action-modal');
    }
}
