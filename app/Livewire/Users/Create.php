<?php

namespace App\Livewire\Users;

use Carbon\Carbon;
use App\Models\Role;
use App\Models\User;
use App\Models\State;
use App\Models\Scheme;
use Livewire\Component;
use App\Models\District;
use App\Models\Codemaster;
use App\Models\ModelHasPermission;
use App\Models\OfficeMaster;
use App\Models\Permission;
use App\Models\UserPersonal;
use Illuminate\Support\Facades\Hash;
use App\Models\RoleOfficeTypeMapping;
use Illuminate\Support\Facades\Config;
use App\Models\UserRoleSchemeOfficeMapping;
use Illuminate\Support\Facades\DB;
use App\Attributes\Loggable;
use Spatie\Permission\PermissionRegistrar;

class Create extends Component
{
    public $name, $email, $password, $mobile;

    public $role, $mapping_level, $selectscheme, $office,
        $selectedMappingLevel, $selectedState, $selectedDistrict,
        $Role, $role_id;

    public $roles = [], $offices = [], $states = [], $mapping_levels = [], $districts = [];
    public $scheme = [], $schemes = [];

    public $mappingCount = 1;

    public $mappings = [
        [
            'scheme' => [],
            'role' => null,
            'office_type' => null,
            'state' => null,
            'district' => null,
            'office' => null,
        ]
    ];

    public $removedMappings = [];

    protected $rules = [
        'name' => 'required|string|max:255',
        'mobile' => 'required|digits:10|unique:users,mobile_no',
        'email' => 'required|email|unique:users,email',
        'password' => 'required|min:6',
        'mappings' => 'required|array|min:1',
        'mappings.*.role' => 'required|exists:roles,id',
        'mappings.*.scheme' => 'required|array|min:1',
        'mappings.*.scheme.*' => 'exists:schemes,id',
        'mappings.*.office_type' => 'required|exists:codemasters,code',
        'mappings.*.state' => 'required|exists:states,id',
        'mappings.*.office' => 'required|exists:office_masters,id',
    ];

    public function mount()
    {
        $this->roles = Role::all();

        $this->schemes = Scheme::pluck('name', 'id')->toArray();

        $this->states = State::where('is_active', 1)
            ->where('lgd_code', 19)
            ->get();

        $this->districts = District::orderBy('name', 'asc')->get();

        $this->mapping_levels[0] = [];
        $this->offices[0] = [];
    }

    public function updatedMappings($value, $key)
    {
        [$index, $field] = explode('.', $key, 2);

        if (in_array($index, $this->removedMappings)) {
            return;
        }

        if ($field === 'role') {
            $this->mappings[$index]['office_type'] = null;
            $this->mappings[$index]['district'] = null;
            $this->mappings[$index]['office'] = null;

            $this->mapping_levels[$index] = [];

            if ($value) {
                $this->mapping_levels[$index] = RoleOfficeTypeMapping::with('officeType')
                    ->where('role_id', $value)
                    ->whereHas('officeType', function ($q) {
                        $q->whereIn('code', [151, 152, 153, 154]);
                    })
                    ->get()
                    ->unique('office_type_id');
            }

            $this->offices[$index] = [];
        }

        if ($field === 'office_type') {
            $this->mappings[$index]['office'] = null;
            $this->mappings[$index]['district'] = null;

            $this->offices[$index] = [];

            if ($value) {
                $this->offices[$index] = OfficeMaster::where(
                    'office_type_id',
                    $value
                )->get();
            }
        }

        if ($field === 'district') {
            $this->mappings[$index]['office'] = null;

            $this->offices[$index] = [];

            if (
                $value &&
                in_array($this->mappings[$index]['office_type'], [153, 154])
            ) {
                $this->offices[$index] = OfficeMaster::where(
                    'office_type_id',
                    $this->mappings[$index]['office_type']
                )
                    ->where('district_id', $value)
                    ->get();
            }
        }
    }

    public function availableSchemes($index)
    {
        $currentOfficeType = $this->mappings[$index]['office_type'] ?? null;
        $currentSchemes = $this->mappings[$index]['scheme'] ?? [];

        if (!$currentOfficeType) {
            return $this->schemes;
        }

        $usedSchemeIds = [];

        foreach ($this->mappings as $otherIndex => $otherMapping) {
            if (
                $otherIndex != $index &&
                !in_array($otherIndex, $this->removedMappings) &&
                ($otherMapping['office_type'] ?? null) == $currentOfficeType
            ) {
                $usedSchemeIds = array_merge(
                    $usedSchemeIds,
                    $otherMapping['scheme'] ?? []
                );
            }
        }

        $usedSchemeIds = array_map('strval', $usedSchemeIds);
        $currentSchemes = array_map('strval', $currentSchemes);

        return collect($this->schemes)
            ->filter(function ($name, $schemeId) use ($usedSchemeIds, $currentSchemes) {
                return !in_array((string) $schemeId, $usedSchemeIds, true)
                    || in_array((string) $schemeId, $currentSchemes, true);
            })
            ->toArray();
    }

    public function addMapping()
    {
        $this->mappingCount++;

        $index = count($this->mappings);

        $this->mappings[] = [
            'scheme' => [],
            'role' => null,
            'office_type' => null,
            'state' => null,
            'district' => null,
            'office' => null,
        ];

        $this->mapping_levels[$index] = [];
        $this->offices[$index] = [];
    }

    public function removeMapping($index)
    {
        $this->removedMappings[] = $index;
    }

    #[Loggable(level: 'C', nickname: 'Create User')]
    public function submit()
    {
        $activeMappings = [];

        foreach ($this->mappings as $index => $mapping) {
            if (in_array($index, $this->removedMappings)) {
                continue;
            }

            $activeMappings[$index] = $mapping;
        }

        $this->mappings = $activeMappings;

        $rules = $this->rules;

        foreach ($this->mappings as $index => $mapping) {
            if (in_array($mapping['office_type'], [153, 154])) {
                $rules["mappings.$index.district"] = 'required|exists:districts,id';
            }
        }

        $this->validate($rules);

        // Same Scheme + Same Office Type cannot be used twice.
$usedSchemeOfficeTypes = [];

foreach ($this->mappings as $index => $mapping) {
    foreach ($mapping['scheme'] as $schemeId) {
        $key = $mapping['office_type'] . '-' . $schemeId;

        if (isset($usedSchemeOfficeTypes[$key])) {
            $this->addError(
                "mappings.$index.scheme",
                'This scheme is already selected for this office type.'
            );
        } else {
            $usedSchemeOfficeTypes[$key] = true;
        }
    }
}

if ($this->getErrorBag()->isNotEmpty()) {
    return;
}

        $c_time = Carbon::now()->format('Y/m/d H:i:s');

        $password_expires_at = Carbon::now()
            ->addDays((int) Config::get('app.password_expire_day'))
            ->format('Y/m/d H:i:s');

        try {
            DB::beginTransaction();

            $user = User::create([
                'name' => $this->name,
                'mobile_no' => $this->mobile,
                'email' => $this->email,
                'password' => Hash::make($this->password),
                'password_set_time' => $c_time,
                'password_expires_at' => $password_expires_at,
            ]);

            UserPersonal::create([
                'user_id' => $user->id,
                'name' => $user->name,
            ]);

            foreach ($this->mappings as $mapping) {
                $role = Role::find($mapping['role']);

                foreach ($mapping['scheme'] as $schemeId) {

                    app(PermissionRegistrar::class)
                        ->setPermissionsTeamId($schemeId);

                    if ($role) {
                        $user->assignRole($role);

                        $permissions = $role->permissions;

                        if ($permissions->isNotEmpty()) {
                            $user->givePermissionTo($permissions);
                        }
                    }

                    UserRoleSchemeOfficeMapping::create([
                        'user_id' => $user->id,
                        'scheme_id' => $schemeId,
                        'role_id' => $mapping['role'],
                        'office_id' => $mapping['office'],
                    ]);
                }
            }

            DB::commit();

            session()->flash('success', 'User created successfully!');

            return redirect()->route('user-managements');

        } catch (\Exception $e) {
            DB::rollBack();

            return redirect()->back()
                ->with('error', 'Something went wrong: ' . $e->getMessage())
                ->withInput();
        }
    }

    public function updateReset()
    {
        $this->reset([
            'name',
            'mobile',
            'email',
            'password',
        ]);

        $this->mappingCount = 1;

        $this->mappings = [
            [
                'scheme' => [],
                'role' => null,
                'office_type' => null,
                'state' => null,
                'district' => null,
                'office' => null,
            ]
        ];

        $this->mapping_levels = [0 => []];
        $this->offices = [0 => []];
        $this->removedMappings = [];

        $this->resetValidation();
    }

    public function render()
    {
        return view('livewire.users.create');
    }
}
