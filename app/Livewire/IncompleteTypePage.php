<?php

namespace App\Livewire;

use App\Contracts\AadhaarEncryptionServiceInterface;
use App\Helpers\CheckAuthHelper;
use App\Helpers\CheckDupHelper;
use App\Helpers\WorkFlowPermissionHelper;
use App\Models\AcceptRejectInfo;
use App\Models\ApplicantIncompleteDetail;
use App\Models\BeneficiaryTemEnclosure;
use App\Models\Codemaster;
use App\Models\Ifsccodemaster;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Livewire\Component;

class IncompleteTypePage extends Component
{
    public $page;
    public $applicantInfo;
    public $formData = [];
    public $revertReasons = [];
    public $user_id;
    public $revert_reason_cause_id;
    public $revert_reason_remarks;
    public $aadhaarIssues = [];
    public $mobileIssues = [];
    public $sortedBankIssues = [];
    public $ifscode;
    public $bank_account_number;
    public $bank_action;
    public $confirmbankaccountnumber;
    public $id;
    public $stage;
    public $schemeId;

    protected $listeners = [
        'trigger-update' => 'recivedupdateddata',
        'validate-revert' => 'validateRevert',
        'do-revert' => 'revert',
    ];

    public function mount($id, $stage, $schemeId)
    {
        if (!CheckAuthHelper::isCommonWorkFlow2ndStep()) {
            session()->flash('error', 'Oops! You are not authorized to view this page.');
            return redirect()->route('dashboard');
        }

        try {
            $this->id = is_numeric($id) ? (int) $id : Crypt::decryptString($id);
        } catch (\Throwable $e) {
            $this->id = (int) $id;
        }

        try {
            $this->stage = in_array($stage, ['verifier', 'approver', 'revert']) ? $stage : Crypt::decryptString($stage);
        } catch (\Throwable $e) {
            $this->stage = $stage;
        }

        try {
            $this->schemeId = is_numeric($schemeId) ? (int) $schemeId : Crypt::decryptString($schemeId);
        } catch (\Throwable $e) {
            $this->schemeId = (int) $schemeId;
        }

        $select_lgd = session('lgd_session');
        $this->user_id = Auth::id() ?? (!empty($select_lgd['user_id']) ? Crypt::decryptString($select_lgd['user_id']) : null) ?? 1;

        // Fetch revert reasons with only needed columns
        $this->revertReasons = Codemaster::where('parent_id', Codemaster::getIdByCode(12))
            ->select(['id', 'code', 'name'])
            ->get();

        // Eager-load relations with required columns only for high performance
        $this->page = ApplicantIncompleteDetail::where('application_id', $this->id)
            ->where('scheme_id', $this->schemeId)
            ->whereIn('is_active', [0, 1])
            ->with([
                'incompleteType:id,code,name,short_name',
                'personaldetails:application_id,beneficiary_id,scheme_id,beneficiary_name,ben_father_name',
            ])
            ->get(['id', 'scheme_id', 'application_id', 'beneficiary_id', 'incomplete_type', 'next_level_request_id', 'new_value', 'old_value', 'request_id', 'is_active', 'change_type']);

        $this->applicantInfo = $this->page->first()?->personaldetails;

        foreach ($this->page as $item) {
            if (!empty($item->new_value)) {
                $decoded = is_string($item->new_value) ? json_decode($item->new_value, true) : $item->new_value;

                if (isset($decoded['aadhaar_no'])) {
                    $this->formData['aadhaar_modification'][$item->application_id] = $decoded['aadhaar_no'];
                }

                if (isset($decoded['mobile_no'])) {
                    $this->formData['dup_mobile'][$item->application_id] = $decoded['mobile_no'];
                }

                if (isset($decoded['ifscode']) && empty($this->ifscode)) {
                    $this->ifscode = $decoded['ifscode'];
                }

                if (isset($decoded['bank_account_number']) && empty($this->bank_account_number)) {
                    $this->bank_account_number = $decoded['bank_account_number'];
                }

                if (isset($decoded['confirmbankaccountnumber']) && empty($this->confirmbankaccountnumber)) {
                    $this->confirmbankaccountnumber = $decoded['confirmbankaccountnumber'];
                }

                if (isset($item->change_type) && empty($this->bank_action)) {
                    $this->bank_action = $item->change_type;
                }
            }
        }

        // Preserve form values when redirected back after validation errors
        $oldAadhaar = request()->old('aadhaar_modification');
        if (!is_null($oldAadhaar)) {
            $this->formData['aadhaar_modification'][$this->id] = $oldAadhaar;
        }

        $oldMobile = request()->old('dup_mobile');
        if (is_array($oldMobile)) {
            $oldMobile = $oldMobile[$this->id] ?? null;
        }
        if (!is_null($oldMobile)) {
            $this->formData['dup_mobile'][$this->id] = $oldMobile;
        }

        $oldIfsc = request()->old('ifscode');
        if (!is_null($oldIfsc)) {
            $this->ifscode = $oldIfsc;
        }

        $oldBankAcc = request()->old('bank_account_number');
        if (!is_null($oldBankAcc)) {
            $this->bank_account_number = $oldBankAcc;
        }

        $oldConfirmAcc = request()->old('confirmbankaccountnumber');
        if (!is_null($oldConfirmAcc)) {
            $this->confirmbankaccountnumber = $oldConfirmAcc;
        }

        $oldBankAction = request()->old('bank_action');
        if (!is_null($oldBankAction)) {
            $this->bank_action = $oldBankAction;
        }

        $this->classifyIssues();
    }

    public function recivedupdateddata($data)
    {
        $this->ifscode = $data['ifscode'] ?? null;
        $this->bank_account_number = $data['bank_account_number'] ?? null;
        $this->bank_action = $data['bank_action'] ?? null;
        $this->confirmbankaccountnumber = $data['confirmbankaccountnumber'] ?? null;
    }

    public function approve()
    {
        if (!WorkFlowPermissionHelper::canApproverIncomplete($this->schemeId)) {
            session()->flash('error', 'Oops! You do not have permission to approve incomplete details.');
            return redirect()->route('dashboard');
        }

        try {
            DB::beginTransaction();

            $opTypeApprove = Codemaster::where('code', 2104)->value('id');

            // Find previous request id for audit parent chaining
            $previousId = AcceptRejectInfo::where('application_id', $this->id)
                ->where('scheme_id', $this->schemeId)
                ->orderByDesc('id')
                ->value('id');

            // Create new approve request
            $request = AcceptRejectInfo::create([
                'application_id' => $this->id,
                'beneficiary_id' => $this->applicantInfo->beneficiary_id ?? null,
                'scheme_id' => $this->schemeId,
                'ip_address' => request()->ip(),
                'user_id' => $this->user_id,
                'browser' => request()->header('User-Agent'),
                'model_name' => class_basename(static::class) . '@approve',
                'op_type' => $opTypeApprove,
                'revert_reason_cause_id' => null,
                'revert_reason_remarks' => null,
                'parent_id' => $previousId,
            ]);

            $bankUpdated = false;
            foreach ($this->page as $item) {
                $typeId = (string) ($item->incomplete_type ?? '');
                if (!$typeId) {
                    continue;
                }

                // Update incomplete item lifecycle status: next_level_request_id = 2 (Finalized), is_active = -1
                if (in_array((int) $item->is_active, [0, 1], true)) {
                    $item->update([
                        'next_level_request_id' => 2,
                        'request_id' => $request->id,
                        'is_active' => -1,
                    ]);
                }

                $isBankIssue = in_array($typeId, ['145', '146', '1411', '1412', '1413']);
                if ($isBankIssue && $bankUpdated) {
                    continue;
                }

                // Update permanent beneficiary tables
                $this->updateOriginalTable($item);

                if ($isBankIssue) {
                    $bankUpdated = true;
                }
            }

            DB::commit();

            session()->flash('success', "Application details approved successfully for Application ID: {$this->id}");
            return redirect()->route('incomplete.types', ['stage' => 'approver', 'id' => $this->id]);
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error("Approve Failed for Application {$this->id}: " . $e->getMessage(), [
                'trace' => $e->getTraceAsString(),
                'application_id' => $this->id,
                'user_id' => $this->user_id,
            ]);

            return redirect()->back()
                ->with('error', 'Something went wrong while approving: ' . $e->getMessage())
                ->withInput();
        }
    }

    protected function updateOriginalTable($item)
    {
        $beneficiary = $item->personaldetails;
        if (!$beneficiary) {
            return;
        }

        $typeId = (int) $item->incomplete_type;

        switch ($typeId) {
            case 141:  // NO AADHAAR NUMBER
            case 149:  // DUPLICATE AADHAAR NUMBER
            case 1414: // PDS MISMATCH
                $newAadhaar = $item->new_value['aadhaar_no'] ?? null;
                if (!empty($newAadhaar)) {
                    $encryptedAadhaar = app(AadhaarEncryptionServiceInterface::class)->generateEncryptedAadhaar($newAadhaar);

                    $beneficiary->aadhaar()->updateOrCreate(
                        ['application_id' => $this->id],
                        [
                            'beneficiary_id' => $beneficiary->beneficiary_id,
                            'aadhaar_token' => $encryptedAadhaar,
                            'scheme_id' => $this->schemeId,
                            'is_clean' => 1,
                            'updated_at' => now(),
                        ]
                    );

                    // Migrate Aadhaar document (107) from temporary to permanent table
                    $this->migrateEnclosure($beneficiary, 107);
                }
                break;

            case 142:  // NO MOBILE NUMBER
            case 1410: // DUPLICATE MOBILE NUMBER
                $newMobile = $item->new_value['mobile_no'] ?? null;
                if (!empty($newMobile)) {
                    $beneficiary->update([
                        'other_details->mobile_no' => $newMobile,
                        'updated_at' => now(),
                    ]);

                    if ($beneficiary->contact) {
                        $beneficiary->contact()->update([
                            'mobile_no' => $newMobile,
                            'updated_at' => now(),
                        ]);
                    }
                }
                break;

            case 145:  // NAME VALIDATION FAILED IN BANK
            case 146:  // ACCOUNT NUMBER VALIDATION FAILED IN BANK
            case 1411: // DUPLICATE BANK ACCOUNT NUMBER
            case 1412: // MINOR MISMATCH (40% - 89%)
            case 1413: // MINOR MISMATCH (90% - 100%)
                $bankAction = $item->change_type ?? ($item->new_value['bank_action'] ?? 1);
                $newifscode = $item->new_value['ifscode'] ?? null;
                $newBankAccountNumber = $item->new_value['bank_account_number'] ?? null;

                $this->updateBankAndPaymentDetails($beneficiary, $bankAction, $newBankAccountNumber, $newifscode);
                break;

            default:
                break;
        }
    }

    protected function updateBankAndPaymentDetails($beneficiary, $bankAction, ?string $newAcc, ?string $newIfsc): void
    {
        if (in_array((int) $bankAction, [2, 3]) && !empty($newAcc) && !empty($newIfsc)) {
            $ifscRecord = Ifsccodemaster::with('bank')
                ->where('code', $newIfsc)
                ->where('is_active', 1)
                ->first() ?? Ifsccodemaster::with('bank')->where('code', $newIfsc)->first();

            $bankUpdateData = [
                'bankaccountnumber' => $newAcc,
                'ifscode' => $newIfsc,
                'updated_at' => now(),
            ];

            if ($ifscRecord) {
                $bankUpdateData['bankname'] = $ifscRecord->bank->name ?? null;
                $bankUpdateData['bank_branch_name'] = $ifscRecord->branch ?? null;
            }

            $beneficiary->banks()->updateOrCreate(
                ['application_id' => $this->id],
                $bankUpdateData
            );

            // Migrate bank passbook enclosure (111) to permanent documents
            $this->migrateEnclosure($beneficiary, 111);

            if ($beneficiary->benPaymentDetails) {
                $beneficiary->benPaymentDetails()->update([
                    'acc_validated' => 0,
                    'last_accno' => $newAcc,
                    'last_ifsc' => $newIfsc,
                    'updated_at' => now(),
                ]);
            }
        } else {
            // Keep same account / existing account confirmed
            if ($beneficiary->benPaymentDetails) {
                $beneficiary->benPaymentDetails()->update([
                    'acc_validated' => 2,
                    'updated_at' => now(),
                ]);
            }
        }
    }

    protected function migrateEnclosure($beneficiary, int $docType): void
    {
        $temp = BeneficiaryTemEnclosure::where('application_id', $this->id)
            ->where('document_type', $docType)
            ->first();

        if ($temp) {
            $beneficiary->enclosers()->updateOrCreate(
                ['application_id' => $this->id, 'document_type' => $docType],
                [
                    'scheme_id' => $temp->scheme_id ?? $this->schemeId,
                    'beneficiary_id' => $beneficiary->beneficiary_id,
                    'attched_document' => $temp->attched_document,
                    'document_type' => $docType,
                    'document_extension' => $temp->document_extension,
                    'document_mime_type' => $temp->document_mime_type,
                    'ip_address' => request()->ip(),
                    'created_by' => Auth::id() ?? $this->user_id ?? $temp->created_by ?? 1,
                    'updated_at' => now(),
                ]
            );

            $temp->delete();
        }
    }

    public function validateRevert()
    {
        $this->validate([
            'revert_reason_cause_id' => 'required|exists:codemasters,id',
            'revert_reason_remarks' => 'required|string|max:255',
        ], [
            'revert_reason_cause_id.required' => 'Please select a revert reason.',
            'revert_reason_cause_id.exists' => 'Invalid revert reason selected.',
            'revert_reason_remarks.required' => 'Remarks are required.',
            'revert_reason_remarks.max' => 'Remarks cannot exceed 255 characters.',
        ]);

        $this->dispatch('confirm-revert');
    }
    public function revert()
    {
        if (!WorkFlowPermissionHelper::canApproverIncomplete($this->schemeId)) {
            session()->flash('error', 'Oops! You do not have permission to revert incomplete details.');
            return redirect()->route('dashboard');
        }

        DB::beginTransaction();

        try {
            $opTypeRevert = Codemaster::where('code', 2105)->value('id');

            // Find parent verification record (op_type 2103)
            $previousId = AcceptRejectInfo::where('application_id', $this->id)
                ->where('scheme_id', $this->schemeId)
                ->orderByDesc('id')
                ->value('id');

            $request = AcceptRejectInfo::create([
                'application_id' => $this->id,
                'beneficiary_id' => $this->applicantInfo->beneficiary_id ?? null,
                'scheme_id' => $this->schemeId,
                'ip_address' => request()->ip(),
                'user_id' => $this->user_id,
                'browser' => request()->header('User-Agent'),
                'model_name' => class_basename(static::class) . '@revert',
                'op_type' => $opTypeRevert,
                'revert_reason_cause_id' => $this->revert_reason_cause_id,
                'revert_reason_remarks' => $this->revert_reason_remarks,
                'parent_id' => $previousId,
            ]);

            foreach ($this->page as $item) {
                $item->update([
                    'is_active' => 1,
                    'new_value' => null,
                    'next_level_request_id' => -50,
                    'request_id' => $request->id,
                    'change_type' => null,
                ]);
            }

            DB::commit();

            session()->flash('success', "Application reverted successfully for Application ID: {$this->id}");
            return redirect()->route('incomplete.types', ['stage' => 'approver', 'id' => $this->id]);
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error("Revert failed for Application ID {$this->id}: " . $e->getMessage(), [
                'trace' => $e->getTraceAsString(),
            ]);

            session()->flash('error', 'Something went wrong while reverting the application. Please try again.');
            return redirect()->back()->withInput();
        }
    }

    private function classifyIssues()
    {
        $aadhaarIssues = [];
        $mobileIssues = [];
        $bankIssues = [];

        $bankPriority = [
            'DUPLICATE BANK ACCOUNT NUMBER',
            'NAME VALIDATION  FAILED IN BANK',
            'ACCOUNT NUMBER VALIDATION  FAILED IN BANK',
            'MINOR MISMATCH(40% - 89%)',
            'MINOR MISMATCH(90% - 100%)',
        ];

        foreach ($this->page as $item) {
            $typeName = $item->incompleteType?->name ?? '';

            if (in_array($typeName, ['PDS MISMATCH', 'NO AADHAAR NUMBER', 'DUPLICATE AADHAAR NUMBER'])) {
                $aadhaarIssues[] = $item;
            } elseif (in_array($typeName, ['NO MOBILE NUMBER', 'DUPLICATE MOBILE NUMBER'])) {
                $mobileIssues[] = $item;
            } elseif (in_array($typeName, $bankPriority)) {
                $bankIssues[] = $item;
            }
        }

        $sorted = collect($bankIssues)->sortBy(
            fn($item) => array_search($item->incompleteType?->name, $bankPriority)
        )->values();

        $hasDuplicate = $sorted->contains(fn($item) => $item->incompleteType?->name === 'DUPLICATE BANK ACCOUNT NUMBER');

        foreach ($sorted as $item) {
            $item->dupAction = $hasDuplicate ? 1 : null;
        }

        $this->aadhaarIssues = $aadhaarIssues;
        $this->mobileIssues = $mobileIssues;
        $this->sortedBankIssues = $sorted;
    }

    public function render()
    {
        return view('livewire.incomplete-type-page', [
            'applicantInfo' => $this->applicantInfo,
            'aadhaarIssues' => $this->aadhaarIssues,
            'mobileIssues' => $this->mobileIssues,
            'sortedBankIssues' => $this->sortedBankIssues,
            'stage' => $this->stage,
            'revertReasons' => $this->revertReasons,
            'id' => $this->id,
        ]);
    }
}
