<?php

namespace App\Http\Controllers;

use App\Helpers\AadhaarHelper;
use App\Helpers\CheckAuthHelper;
use App\Helpers\CheckDupHelper;
use App\Helpers\WorkFlowPermissionHelper;
use App\Models\AcceptRejectInfo;
use App\Models\ApplicantIncompleteDetail;
use App\Models\BeneficiaryTemEnclosure;
use App\Models\Codemaster;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Validator;

class IncompleteTypeController extends Controller
{
    protected $isAuthorized = false;

    public function __construct()
    {
        if (CheckAuthHelper::isCommonWorkFlow2ndStep()) {
            $this->isAuthorized = true;
        } else {
            redirect()->route('dashboard')
                ->with('error', 'Oops! You are not authorized to perform this action.')
                ->send();
        }
    }

    public function index($stage = null)
    {
        if (empty($stage)) {
            if (WorkFlowPermissionHelper::canVerifierIncomplete()) {
                return redirect()->route('incomplete.types', ['stage' => 'verifier']);
            } elseif (WorkFlowPermissionHelper::canApproverIncomplete()) {
                return redirect()->route('incomplete.types', ['stage' => 'approver']);
            }
        }

        if (in_array($stage, ['verifier', 'revert']) && WorkFlowPermissionHelper::canVerifierIncomplete()) {
            return view('incomplete_types.index', ['stage' => $stage]);
        }

        if ($stage === 'approver' && WorkFlowPermissionHelper::canApproverIncomplete()) {
            return view('incomplete_types.index', ['stage' => 'approver']);
        }

        $header = 'Oops! You do not have permission to view this incomplete stage.';

        return view('CommonRestictedpage.index', compact('header'));
    }

    public function fullUpdate(Request $request, $id, $schemeId)
    {
        if (!WorkFlowPermissionHelper::canUpdateIncomplete()) {
            $header = 'Oops! You do not have permission to update incomplete.';
            return view('CommonRestictedpage.index', compact('header'));
        }

        return $this->handleSubmission($request, $id, $schemeId, false);
    }

    public function revertVerify(Request $request, $id, $schemeId)
    {
        if (!WorkFlowPermissionHelper::canRevertIncomplete()) {
            $header = 'Oops! You do not have permission to revert incomplete.';
            return view('CommonRestictedpage.index', compact('header'));
        }

        return $this->handleSubmission($request, $id, $schemeId, true);
    }

    protected function handleSubmission(Request $request, $id, $schemeId, bool $isRevert)
    {
        try {
            $realId = is_numeric($id) ? (int) $id : Crypt::decrypt($id);
            $realSchemeId = is_numeric($schemeId) ? (int) $schemeId : Crypt::decrypt($schemeId);
        } catch (\Throwable $e) {
            return back()->with('error', 'Invalid application or scheme identifier.');
        }

        try {
            $aadharData = $request->aadhaar_modification;
            $rawMobileData = $request->dup_mobile;
            $mobileData = is_array($rawMobileData) ? ($rawMobileData[$realId] ?? null) : $rawMobileData;
            $bankActionData = (int) $request->bank_action;
            $bankAccData = $request->bank_account_number;
            $confirmAccData = $request->confirmbankaccountnumber;
            $ifscodeData = $request->ifscode;

            // Fetch active issues with minimal columns to optimize memory & query time
            $allIssues = ApplicantIncompleteDetail::where('application_id', $realId)
                ->where('scheme_id', $realSchemeId)
                ->select(['id', 'scheme_id', 'application_id', 'beneficiary_id', 'incomplete_type', 'is_active', 'new_value', 'old_value'])
                ->get();

            if ($allIssues->isEmpty()) {
                return back()->with('error', 'Application not found!');
            }

            // Fetch applicant personal info with minimal columns
            $applicantInfo = $allIssues->first()?->personaldetails;

            // Build dynamic validation rules based on active issues
            [$rules, $messages] = $this->buildValidationRulesAndMessages($allIssues, $realId, $bankActionData);

            $validator = Validator::make(
                [
                    'aadhaar' => $aadharData,
                    'mobile' => $mobileData,
                    'bank_action' => $bankActionData,
                    'bank_account_number' => $bankAccData,
                    'confirmbankaccountnumber' => $confirmAccData,
                    'ifscode' => $ifscodeData,
                    'document_upload_aadhaar' => null,
                    'document_upload_bank' => null,
                ],
                $rules,
                $messages
            );

            if ($validator->fails()) {
                return back()->withErrors($validator)->withInput();
            }

            // Check Verhoeff checksum if Aadhaar is present
            if (!empty($aadharData)) {
                $hasAadhaarIssue = $allIssues->contains(fn($i) => in_array((string)$i->incomplete_type, ['141', '149', '1414']));
                if ($hasAadhaarIssue && !AadhaarHelper::validate($aadharData)) {
                    return back()->withErrors(['aadhaar' => 'Invalid Aadhaar number (checksum validation failed).'])->withInput();
                }
            }

            // Check for duplicates across database only after format validations pass (optimizes DB load)
            $duplicateCheck = $this->checkduplicate($request, $realId, $realSchemeId);
            if ($duplicateCheck !== true) {
                return back()->withErrors(['duplicate_check' => $duplicateCheck])->withInput();
            }

            DB::beginTransaction();

            $this->saveIncompleteSubmission($realId, $realSchemeId, $allIssues, $applicantInfo, $request, $isRevert);

            DB::commit();

            $successMsg = $isRevert
                ? "Reverted details updated and resubmitted to Approver for Application ID: {$realId}"
                : "Application details successfully submitted to Approver for Application ID: {$realId}";

            session()->flash('success', $successMsg);

            $redirectStage = $isRevert ? 'revert' : 'verifier';
            return redirect()->route('incomplete.types', ['stage' => $redirectStage, 'id' => $realId]);
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error("Incomplete submission error for App {$realId}: " . $e->getMessage(), [
                'trace' => $e->getTraceAsString(),
            ]);

            return back()->with('error', 'Something went wrong while processing: ' . $e->getMessage())->withInput();
        }
    }

    protected function buildValidationRulesAndMessages($allIssues, int $realId, int $bankActionData): array
    {
        $rules = [];
        $messages = [];

        foreach ($allIssues as $item) {
            $typeCode = (string) ($item->incomplete_type ?? '');
            if (!$typeCode) {
                continue;
            }

            // Aadhaar checks (141: No Aadhaar, 149: Duplicate Aadhaar, 1414: PDS Mismatch)
            if (in_array($typeCode, ['141', '149', '1414'])) {
                $rules['aadhaar'] = 'required|digits:12';
                $messages += [
                    'aadhaar.required' => 'Aadhaar number is required.',
                    'aadhaar.digits' => 'Aadhaar number must be exactly 12 digits.',
                ];

                $uploadedDocsCount = BeneficiaryTemEnclosure::where('application_id', $realId)
                    ->where('document_type', 107)
                    ->count();

                if ($uploadedDocsCount < 1) {
                    $rules['document_upload_aadhaar'] = 'required';
                    $messages['document_upload_aadhaar.required'] = 'Please upload the required Aadhaar card document.';
                }
            }

            // Mobile checks (142: No Mobile, 1410: Duplicate Mobile)
            if (in_array($typeCode, ['142', '1410'])) {
                $rules['mobile'] = 'required|digits:10';
                $messages += [
                    'mobile.required' => 'Mobile number is required.',
                    'mobile.digits' => 'Mobile number must be exactly 10 digits.',
                ];
            }

            // Bank & Payment checks (145, 146, 1411, 1412, 1413)
            if (in_array($typeCode, ['145', '146', '1411', '1412', '1413'])) {
                $rules['bank_action'] = 'required|in:1,2,3,4';
                $messages += [
                    'bank_action.required' => 'Invalid bank action selected.',
                    'bank_action.in' => 'Operation Type is required.',
                ];

                if (in_array($bankActionData, [2, 3])) {
                    $rules += [
                        'bank_account_number' => 'required',
                        'confirmbankaccountnumber' => 'required|same:bank_account_number',
                        'ifscode' => 'required|regex:/^[A-Z]{4}0[A-Z0-9]{6}$/i',
                    ];

                    $messages += [
                        'bank_account_number.required' => 'Bank Account Number is required.',
                        'confirmbankaccountnumber.required' => 'Confirm Bank Account Number is required.',
                        'confirmbankaccountnumber.same' => 'Bank Account Number and Confirm Bank Account Number do not match.',
                        'ifscode.required' => 'IFSC Code is required.',
                        'ifscode.regex' => 'IFSC Code format is invalid.',
                    ];

                    $uploadedDocsCount = BeneficiaryTemEnclosure::where('application_id', $realId)
                        ->where('document_type', 111)
                        ->count();

                    if ($uploadedDocsCount < 1) {
                        $rules['document_upload_bank'] = 'required';
                        $messages['document_upload_bank.required'] = 'Please upload the required Bank passbook document.';
                    }
                }
            }
        }

        return [$rules, $messages];
    }

    protected function saveIncompleteSubmission($realId, $schemeId, $allIssues, $applicantInfo, Request $request, bool $isRevert = false): AcceptRejectInfo
    {
        $select_lgd = session('lgd_session');
        $user_id = Auth::id() ?? (!empty($select_lgd['user_id']) ? Crypt::decryptString($select_lgd['user_id']) : null) ?? 1;

        $previousId = null;
        if ($isRevert) {
            $previousId = AcceptRejectInfo::where('application_id', $realId)
                ->where('scheme_id', $schemeId)
                ->orderByDesc('id')
                ->value('id');
        }

        $opTypeVerify = Codemaster::where('code', 2103)->value('id');
        $modelName = Route::current()
            ? class_basename(Route::current()->controller) . '@' . (Route::getCurrentRoute()?->getActionMethod() ?? 'action')
            : 'IncompleteTypeController@submit';

        $acceptReject = AcceptRejectInfo::create([
            'application_id' => $realId,
            'scheme_id' => $schemeId,
            'beneficiary_id' => $applicantInfo->beneficiary_id ?? null,
            'ip_address' => $request->ip(),
            'user_id' => $user_id,
            'browser' => $request->header('User-Agent'),
            'model_name' => $modelName,
            'op_type' => $opTypeVerify,
            'revert_reason_cause_id' => null,
            'revert_reason_remarks' => null,
            'parent_id' => $previousId,
        ]);

        $aadharData = $request->aadhaar_modification;
        $rawMobileData = $request->dup_mobile;
        $mobileData = is_array($rawMobileData) ? ($rawMobileData[$realId] ?? null) : $rawMobileData;
        $bankActionData = (int) $request->bank_action;
        $bankAccData = $request->bank_account_number;
        $confirmAccData = $request->confirmbankaccountnumber;
        $ifscodeData = $request->ifscode;

        $bankIssues = $allIssues->filter(fn($i) => in_array((string)$i->incomplete_type, ['145', '146', '1411', '1412', '1413']));
        $dupbankacc = $bankIssues->contains(fn($i) => (string)$i->incomplete_type === '1411');
        $primaryBankIssueId = $dupbankacc
            ? $bankIssues->first(fn($i) => (string)$i->incomplete_type === '1411')?->id
            : $bankIssues->first()?->id;

        foreach ($allIssues as $item) {
            $typeCode = (string) ($item->incomplete_type ?? '');
            if (!$typeCode) {
                continue;
            }

            // Aadhaar issues
            if (in_array($typeCode, ['141', '149', '1414'])) {
                $item->update([
                    'new_value' => ['aadhaar_no' => $aadharData],
                    'change_type' => null,
                    'next_level_request_id' => 1,
                    'request_id' => $acceptReject->id,
                    'is_active' => 1,
                ]);
            }
            // Mobile issues
            elseif (in_array($typeCode, ['142', '1410'])) {
                $item->update([
                    'new_value' => ['mobile_no' => $mobileData],
                    'change_type' => null,
                    'next_level_request_id' => 1,
                    'request_id' => $acceptReject->id,
                    'is_active' => 1,
                ]);
            }
            // Bank & Payment failure issues
            elseif (in_array($typeCode, ['145', '146', '1411', '1412', '1413'])) {
                $jsonValue = [
                    'ifscode' => $ifscodeData,
                    'bank_account_number' => $bankAccData,
                    'confirmbankaccountnumber' => $confirmAccData,
                ];

                $isActive = 1;
                if ($bankIssues->count() > 1) {
                    $isActive = ($item->id === $primaryBankIssueId) ? 1 : 0;
                }

                $item->update([
                    'new_value' => $jsonValue,
                    'change_type' => $bankActionData ?: null,
                    'next_level_request_id' => 1,
                    'request_id' => $acceptReject->id,
                    'is_active' => $isActive,
                ]);
            }
        }

        return $acceptReject;
    }

    public function checkduplicate(Request $request, $id, $schemeId)
    {
        try {
            $realId = is_numeric($id) ? (int) $id : Crypt::decrypt($id);
            $realSchemeId = is_numeric($schemeId) ? (int) $schemeId : Crypt::decrypt($schemeId);
        } catch (\Throwable $e) {
            return 'Invalid application or scheme identifier.';
        }

        $aadharData = $request->aadhaar_modification;
        $rawMobileData = $request->dup_mobile;
        $mobileData = is_array($rawMobileData) ? ($rawMobileData[$realId] ?? null) : $rawMobileData;
        $confirmAccData = $request->confirmbankaccountnumber;

        $allIssues = ApplicantIncompleteDetail::where('application_id', $realId)
            ->where('scheme_id', $realSchemeId)
            ->select(['id', 'application_id', 'scheme_id', 'incomplete_type'])
            ->get();

        if ($allIssues->isEmpty()) {
            return true;
        }

        foreach ($allIssues as $item) {
            $typeCode = (string) ($item->incomplete_type ?? '');

            if (in_array($typeCode, ['141', '149', '1414']) && !empty($aadharData)) {
                $result = CheckDupHelper::checkDuplicate('aadhaar', $aadharData, $typeCode, $realSchemeId, $realId);
                if ($result !== true) {
                    return $result;
                }
            } elseif (in_array($typeCode, ['142', '1410']) && !empty($mobileData)) {
                $result = CheckDupHelper::checkDuplicate('mobile', $mobileData, $typeCode, $realSchemeId, $realId);
                if ($result !== true) {
                    return $result;
                }
            } elseif (in_array($typeCode, ['145', '146', '1411', '1412', '1413']) && !empty($confirmAccData)) {
                $result = CheckDupHelper::checkDuplicate('bank', $confirmAccData, $typeCode, $realSchemeId, $realId);
                if ($result !== true) {
                    return $result;
                }
            }
        }

        return true;
    }

    public function incompleteDetails()
    {
        return view('incomplete.incompleteDetails');
    }
}
