<?php

namespace App\Http\Controllers\DynamicWorkflow;

use App\Contracts\SchemeRestrictionServiceInterface;
use App\Helpers\WorkFlowPermissionHelper;
use App\Http\Controllers\Controller;
use App\Models\DynamicWorkflowModule;
use Illuminate\Http\RedirectResponse;

class UpdateMarkBeneficiaryDetailsController extends Controller
{
    public function __construct(
        private SchemeRestrictionServiceInterface $restrictionService
    ) {
    }
    public function index()
    {
        $schemeId = WorkFlowPermissionHelper::getSchemeId();
        if (WorkFlowPermissionHelper::canUpdateMarkBeneficiaryDetails($schemeId)) {
            if ($redirect = $this->checkMarkingAccess('update-mark-beneficiary-details', $schemeId, false)) {
                return $redirect;
            }
            return view('dynamic-workflow.process-workflow-table');
        } else {
            $header = 'Oops! You do not have permission to update mark beneficiary details.';

            return view('CommonRestictedpage.index', compact('header'));
        }
    }

    public function listdetails()
    {
        $schemeId = WorkFlowPermissionHelper::getSchemeId();
        if (WorkFlowPermissionHelper::canUpdateBeneficiaryList($schemeId)) {
            if ($redirect = $this->checkMarkingAccess('update-beneficiary-list', $schemeId, false)) {
                return $redirect;
            }
            $moduleCode = config('constants.module_codes.update_mark_beneficiary');
            $module = DynamicWorkflowModule::where('module_code', $moduleCode)->first();
            if (! $module) {
                abort(404, 'Module not found');
            }
            $moduleName = $module->module_name;
            $moduleId = $module->id;

            return view('dynamic-workflow.ListDetails-page', compact('moduleCode', 'module', 'moduleName', 'moduleId'));
        } else {
            $header = 'Oops! You do not have permission to update mark beneficiary details.';

            return view('CommonRestictedpage.index', compact('header'));
        }
    }

    public function updateRequest()
    {
        $schemeId = WorkFlowPermissionHelper::getSchemeId();
        if (WorkFlowPermissionHelper::canRequestUpdateBeneficiary($schemeId)) {
            if ($redirect = $this->checkMarkingAccess('request-update-beneficiary', $schemeId, true)) {
                return $redirect;
            }
            $moduleCode = config('constants.module_codes.update_mark_beneficiary');
            $module = DynamicWorkflowModule::where('module_code', $moduleCode)->first();
            if (! $module) {
                // dd('module not found');
                abort(404, 'Module not found');
            }
            $moduleName = $module->module_name;
            $moduleId = $module->id;

            return view('dynamic-workflow.beneficiary-details-update', compact('moduleCode', 'module', 'moduleName', 'moduleId'));
        } else {
            $header = 'Oops! You do not have permission to update mark beneficiary details.';

            return view('CommonRestictedpage.index', compact('header'));
        }
    }

    private function checkMarkingAccess(string $permission, ?int $schemeId, bool $checkQuota): ?RedirectResponse
    {
        if (!$schemeId) {
            return null;
        }

        $access = $this->restrictionService->authorizeMarkingRequest(
            (int) $schemeId,
            null,
            $checkQuota,
            null,
            $permission
        );

        if (!$access['allowed']) {
            return redirect()->route('dashboard')->with('error', $access['message']);
        }

        return null;
    }
}
