<?php

namespace App\Http\Controllers;

use App\Helpers\CheckAuthHelper;
use App\Helpers\WorkFlowPermissionHelper;
use App\Models\Scheme;
use App\Models\UserRoleSchemeOfficeMapping;
use App\Models\SchemeFinalSubmitCheck;
use Illuminate\Http\Request;

class BeneficiaryListController extends Controller
{
    protected $isAuthorized = false;

    protected $schemes = [];

    protected $reportTypes = [];

    public function __construct()
    {
        // $this->schemes = SchemeFinalSubmitCheck::where('is_final_submitted', true)
        //     ->whereHas('scheme')
        //     ->with('scheme')
        //     ->get()
        //     ->pluck('scheme')
        //     ->unique('id')
        //     ->values();
        // $this->schemes = Scheme::orderBy('name')->get();
        $schemesQuery = Scheme::query()->orderBy('name');

// if (CheckAuthHelper::isCommmonVerifier()) {
if (\Illuminate\Support\Facades\Auth::check()) {
    $userId = WorkFlowPermissionHelper::getUserId();

    $schemesQuery->whereIn('id', UserRoleSchemeOfficeMapping::query()
        ->select('scheme_id')
        ->where('user_id', $userId)
        // ->whereIn('role_id', [6, 7])
        ->where('is_active', 1));
}

$this->schemes = $schemesQuery->get();
        $verifier = CheckAuthHelper::isCommmonVerifier();
        $approver = CheckAuthHelper::isCommonApprover();
        $this->reportTypes = [];
        if ($verifier) {
            $this->reportTypes = [
                '2' => 'Verified List',
                '4' => 'Rejected List',
                '5' => 'Reverted List',
                '3' => 'Approved List',
            ];
        } elseif ($approver) {
            $this->reportTypes = [
                '3' => 'Approved List',
                '4' => 'Rejected List',
                '5' => 'Reverted List',
            ];
        } else {
            $this->reportTypes = [
                '1' => 'Partial Entry List',
                '2' => 'Verified List',
                '3' => 'Approved List',
                '4' => 'Rejected List',
                '5' => 'Reverted List',
                '6' => 'Submitted List',
            ];
        }
        if (CheckAuthHelper::isCommonWorkFlow4thStep()) {
            $this->isAuthorized = true;
        } else {
            redirect()->route('dashboard')
                ->with('error', 'Oops! You are not authorized to perform this action.')
                ->send();
        }
    }

   public function index(Request $request)
{
    if (!WorkFlowPermissionHelper::canViewBeneficiaries()) {
        $header = 'Oops! You do not have permission to view beneficiaries.';
        return view('CommonRestictedpage.index', compact('header'));
    }

    $reportType = null;
    $scheme = null;
    $searchType = '';
    $searchValue = '';
    $hasResults = false;

    if ($request->query->has('report_type') || $request->query->has('scheme')) {
        $validated = $request->validate([
            'report_type' => 'required|in:1,2,3,4,5,6',
            'scheme' => 'required',
            'search_type' => 'nullable|in:name,mobile,aadhaar,bank',
            'search_value' => 'nullable|string|max:255',
        ]);

        if (!WorkFlowPermissionHelper::canViewReport()) {
            $header = 'Oops! You do not have permission to view reports.';
            return view('CommonRestictedpage.index', compact('header'));
        }

        $reportType = $validated['report_type'];
        $scheme = $validated['scheme'];
        $searchType = $validated['search_type'] ?? '';
        $searchValue = trim($validated['search_value'] ?? '');
        $hasResults = true;
    }

    $schemes = $this->schemes;
    $reporttypes = $this->reportTypes;

    return view('beneficiaries.index', compact(
        'schemes',
        'reporttypes',
        'reportType',
        'scheme',
        'searchType',
        'searchValue',
        'hasResults'
    ));
}
    
    public function show(Request $request)
    {
        $validated = $request->validate([
            'report_type' => 'required|in:1,2,3,4,5,6',
            'scheme' => 'required',
            'search_type' => 'nullable|in:name,mobile,aadhaar,bank',
'search_value' => 'nullable|string|max:255',
        ], [
            'report_type.required' => 'Please select a report type before proceeding.',
            'report_type.in' => 'Invalid report type selected.',
        ]);

        if (WorkFlowPermissionHelper::canViewReport()) {
            $reportType = $validated['report_type'];
           $scheme = data_get($validated['scheme'], 'id', $validated['scheme']);
            $searchType = $validated['search_type'] ?? '';
$searchValue = trim($validated['search_value'] ?? '');

            return view('beneficiaries.report', compact('reportType', 'scheme', 'searchType', 'searchValue'));
        }

        $header = 'Oops! You do not have permission to view reports.';

        return view('CommonRestictedpage.index', compact('header'));
    }
}
