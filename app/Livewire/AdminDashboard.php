<?php

namespace App\Livewire;

use Livewire\Component;
use App\Models\User;
use App\Models\Scheme;
use App\Models\UserPageVisitLog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use App\Models\UserRoleSchemeOfficeMapping;
use Illuminate\Support\Facades\Crypt;
use Carbon\Carbon;
use Spatie\Activitylog\Models\Activity;

class AdminDashboard extends Component
{
    public $stats = [];
    public $deviceData = [];
    public $browserData = [];
    public $hourlyVisits = [];
    public $recentActivity = [];
    public $schemes = [];
    public $selectedRole = '';
    public $selectedOffice = '';
    public $duties = [];
    public $officeAddress = '';
    public $dutyMessage = '';

    public function mount()
    {
        $this->schemes = DB::table('user_role_scheme_office_mappings')
            ->where('user_id', Auth::id())
            ->where('is_active', 1)
            ->pluck('scheme_id')
            ->unique()
            ->values()
            ->toArray();
            $this->duties = UserRoleSchemeOfficeMapping::with('Office')
    ->where('user_id', Auth::id())
    ->where('is_active', 1)
    ->get();

        $this->loadStats();
        $this->loadChartData();
        $this->loadRecentActivity();
    }
    public function updatedSelectedOffice($officeId)
{
    $this->officeAddress = DB::table('office_masters')
        ->where('id', $officeId)
        ->value('address') ?? '';
}
    public function saveDuty($roleId, $officeId)
{
    $mapping = UserRoleSchemeOfficeMapping::where('user_id', Auth::id())
        ->where('role_id', $roleId)
        ->where('office_id', $officeId)
        ->where('is_active', 1)
        ->first();

    if ($mapping && $mapping->Office) {
        $schemeList = Scheme::whereIn(
        'id',
        UserRoleSchemeOfficeMapping::where('user_id', Auth::id())
            ->where('role_id', $mapping->role_id)
            ->where('is_active', 1)
            ->pluck('scheme_id')
    )
    ->get(['id', 'name', 'short_name', 'description', 'department_id'])
    ->map(function ($scheme) {
        return [
            'id' => $scheme->id,
            'name' => $scheme->name,
            'short_name' => $scheme->short_name,
            'description' => $scheme->description,
            'department_id' => $scheme->department_id,
        ];
    })
    ->toArray();
        $duty = [
    'role' => $mapping->role_id,
    'office' => $mapping->office_id,
    'office_address' => $mapping->Office->address,
    'office_type_id' => $mapping->Office->office_type_id,
    'office_name' => $mapping->Office->name,
    'scheme_list' => $schemeList,
];

session()->put('cur-duty', Crypt::encrypt($duty));
// dd(Crypt::decrypt(session()->get('cur-duty')));
        // dd(session()->get('cur-duty'));
        $this->dutyMessage = 'Duty selected successfully.';
        
    }
}
    public function loadStats()
    {
        $this->stats = [
            'total_users' => User::where('is_active', 1)->count(),
            'online_users' => User::where('is_login', 1)->count(),
            'avg_engagement' => '657.8%',
            'new_users_30d' => User::where('created_at', '>=', Carbon::now()->subDays(30))->count(),
            'modules_onboarded' => Scheme::count(),
            'total_admins' => User::role('Super Admin')->count() ?? 0,
        ];

        if ($this->stats['total_admins'] == 0) {
            $this->stats['total_admins'] = DB::table('model_has_roles')->where('role_id', 1)->count();
        }
    }

    public function loadChartData()
    {
        $devices = UserPageVisitLog::select('platform', DB::raw('count(*) as total'))
            ->groupBy('platform')
            ->orderBy('total', 'desc')
            ->take(5)
            ->get();

        $this->deviceData = [
            'labels' => $devices->pluck('platform')->toArray(),
            'data' => $devices->pluck('total')->toArray(),
        ];

        $browsers = UserPageVisitLog::select('browser', DB::raw('count(*) as total'))
            ->groupBy('browser')
            ->orderBy('total', 'desc')
            ->take(5)
            ->get();

        $this->browserData = [
            'labels' => $browsers->pluck('browser')->toArray(),
            'data' => $browsers->pluck('total')->toArray(),
        ];

        $visits = UserPageVisitLog::select(DB::raw('extract(hour from visit_time) as hour'), DB::raw('count(*) as total'))
            ->where('visit_time', '>=', Carbon::now()->subDay())
            ->groupBy('hour')
            ->orderBy('hour')
            ->get();

        $hours = [];
        $counts = [];
        $now = Carbon::now();

        for ($i = 23; $i >= 0; $i--) {
            $time = (clone $now)->subHours($i);
            $hourInt = (int)$time->format('H');

            // Full label for tooltip (Date and Time)
            $hours[] = $time->format('d M, H:i');

            $found = $visits->firstWhere('hour', $hourInt);
            $counts[] = $found ? $found->total : 0;
        }

        $this->hourlyVisits = [
            'labels' => $hours,
            'data' => $counts,
        ];
    }

    public function loadRecentActivity()
    {
        $this->recentActivity = UserPageVisitLog::with('User')
            ->orderBy('visit_time', 'desc')
            ->get();
    }

    public function render()
    {
        return view('livewire.admin-dashboard');
    }
}