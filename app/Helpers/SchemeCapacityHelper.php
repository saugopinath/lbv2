<?php

namespace App\Helpers;

use App\Models\AcceptRejectInfo;
use App\Models\BeneficiaryAadhaar;
use App\Models\BeneficiaryPersonalDetail;
use App\Models\Codemaster;
use App\Models\District;
use App\Models\DynamicWorkflowRequest;
use App\Models\Municipality;
use App\Models\Panchayat;
use App\Models\Scheme;
use App\Models\Block;
use App\Models\SchemeCapacity;
use App\Models\Subdivision;
use App\Models\User;
use App\Models\Ward;
use App\Contracts\WorkflowServiceInterface;
use App\Models\WorkflowsteproleMapping;
use Carbon\Carbon;

class SchemeCapacityHelper
{
    protected static $filters = [];
    protected static $nextLevelRoleIds = [];
    private static array $codemasterCache = [];

    public static function clearCache(): void
    {
        self::$codemasterCache = [];
    }

    private static function getCachedCodemasterId(int $code): ?int
    {
        if (!array_key_exists($code, self::$codemasterCache)) {
            self::$codemasterCache[$code] = Codemaster::getIdByCode($code);
        }

        return self::$codemasterCache[$code];
    }
    private static function initFilters($bencreatAdd = null)
    {
        if (!empty($bencreatAdd)) {
            self::$filters['dist'] = $bencreatAdd['created_by_dist_code'] ?? null;
            self::$filters['local'] = $bencreatAdd['created_by_local_body_code'] ?? null;
            self::$filters['creator'] = $bencreatAdd['creator'] ?? null;
        } else {
            $lgd = session('lgd_session', []);
            self::$filters['dist'] = isset($lgd['district_id'])
                ? \Illuminate\Support\Facades\Crypt::decryptString($lgd['district_id'])
                : null;
            $blockId = isset($lgd['block_id']) ? \Illuminate\Support\Facades\Crypt::decryptString($lgd['block_id']) : null;
            $subId = isset($lgd['subdivision_id']) ? \Illuminate\Support\Facades\Crypt::decryptString($lgd['subdivision_id']) : null;
            self::$filters['local'] = $blockId ?: $subId;
            self::$filters['creator'] = $blockId ? 1 : 2;
        }
    }
    public static function check($schemeId, $actionType, $selectedTypes = [], $bencreatAdd = null)
    {
        $map = WorkflowsteproleMapping::getMinMaxWorkflowStep($schemeId)['max'];
        $workflowService = app(WorkflowServiceInterface::class);
        $levelRoles = $workflowService->getLevelRoles($schemeId, $map);
        if ($actionType == 1) {
            self::$nextLevelRoleIds = [$levelRoles->same_level_role_id, $levelRoles->next_level_role_id];
        } elseif ($actionType == 2) {
            self::$nextLevelRoleIds = [$levelRoles->next_level_role_id];
        }
        self::initFilters($bencreatAdd);
        $res = self::checkScheme($schemeId, $actionType, $selectedTypes);
        if (!$res['is_processed'])
            return $res;
        $res = self::checkDistrict($schemeId, $actionType, $selectedTypes);
        if (!$res['is_processed'])
            return $res;
        $res = self::checkLocal($schemeId, $actionType, $selectedTypes);
        if (!$res['is_processed'])
            return $res;
        return ['is_processed' => true];
    }
    public static function checkScheme($schemeId, $actionType, $selectedTypes)
    {
        $scheme = Scheme::with([
            'capacities' => function ($q) use ($actionType, $selectedTypes) {
                $q->active()->standardQuota()->withinDateWindow()->where('action_type', $actionType)
                    ->where(function ($query) use ($selectedTypes) {
                        $query->whereIn('entry_type', $selectedTypes)->orWhere('entry_type', 0);
                    });
            }
        ])->find($schemeId);
        if (!$scheme || $scheme->capacities->isEmpty())
            return ['is_processed' => true];
        foreach ($scheme->capacities as $capacity) {
            $res = self::calculate($capacity, 'Scheme', $schemeId, $selectedTypes);
            if (!$res['is_processed'])
                return $res;
        }
        return ['is_processed' => true];
    }
    public static function checkDistrict($schemeId, $actionType, $selectedTypes)
    {
        $distId = self::$filters['dist'];
        if (!$distId)
            return ['is_processed' => true];
        $district = District::with([
            'capacities' => function ($q) use ($schemeId, $actionType, $selectedTypes) {
                $q->active()->standardQuota()->withinDateWindow()->where('action_type', $actionType)->where('scheme_id', $schemeId)
                    ->where(function ($query) use ($selectedTypes) {
                        $query->whereIn('entry_type', $selectedTypes)->orWhere('entry_type', 0);
                    });
            }
        ])->find($distId);
        if (!$district || $district->capacities->isEmpty())
            return ['is_processed' => true];
        foreach ($district->capacities as $capacity) {
            $res = self::calculate($capacity, 'District', $schemeId, $selectedTypes);
            if (!$res['is_processed'])
                return $res;
        }
        return ['is_processed' => true];
    }
    public static function checkLocal($schemeId, $actionType, $selectedTypes)
    {
        $localId = self::$filters['local'] ?? null;
        if (!$localId) {
            return ['is_processed' => true];
        }
        $session = session('lgd_session') ?? [];
        $creator = self::$filters['creator'] ?? null;
        $model = match (true) {
            ($creator == 1) || !empty($session['block_id'])
            => Block::class,
            ($creator == 2)
            => !empty($session['subdivision_id']) ? Subdivision::class : Subdivision::class,
            default => Subdivision::class,
        };
        $localBody = $model::with([
            'capacities' => function ($q) use ($schemeId, $actionType, $selectedTypes) {
                $q->active()->standardQuota()->withinDateWindow()
                    ->where('action_type', $actionType)
                    ->where('scheme_id', $schemeId)
                    ->where(function ($query) use ($selectedTypes) {
                        $query->whereIn('entry_type', $selectedTypes)->orWhere('entry_type', 0);
                    });
            }
        ])->find($localId);
        if (!$localBody || $localBody->capacities->isEmpty()) {
            return ['is_processed' => true];
        }
        $label = ($model == Block::class) ? 'Block' : 'Subdivision';
        foreach ($localBody->capacities as $capacity) {
            $res = self::calculate($capacity, $label, $schemeId, $selectedTypes);
            if (!$res['is_processed']) {
                return $res;
            }
        }
        return ['is_processed' => true];
    }
    private static function calculate($capacity, $label, $schemeId, $selectedTypes)
    {
        $total = (int) $capacity->total_capacity;
        $dbType = (int) $capacity->entry_type;
        if ($dbType === 0) {
            $currentRequestCount = empty($selectedTypes) ? 1 : count($selectedTypes);
        } else {
            $currentRequestCount = empty($selectedTypes) ? 1 : count(array_filter($selectedTypes, fn($t) => $t == $dbType));
        }
        if ($currentRequestCount === 0)
            return ['is_processed' => true];
        $query = BeneficiaryPersonalDetail::where('scheme_id', $schemeId)
            ->whereIn('is_clean', [1, 2]);
        $query->when(!empty(self::$nextLevelRoleIds), function ($q) {
            return $q->whereIn('next_level_role_id', self::$nextLevelRoleIds);
        });      
        if ($dbType === 0) {
            $query->whereIn('application_type', [1, 2]);
        } else {
            $query->where('application_type', $dbType);
        }
        if (self::$filters['dist']) {
            $query->where('created_by_dist_code', self::$filters['dist']);
        }
        if (self::$filters['local']) {
            $query->where('created_by_local_body_code', self::$filters['local']);
        }
        $existingCount = $query->count();
        if (($existingCount + $currentRequestCount) > $total) {
            return [
                'is_processed' => false,
                'total_capacity' => $total,
                'already_entered' => $existingCount,
                'remaining_capacity' => max(0, $total - $existingCount),
                'model' => $label
            ];
        }
        return ['is_processed' => true, 'remaining_capacity' => ($total - $existingCount), 'model' => $label];
    }
    public static function checkBulk($schemeId, $actionType, $applicationIds)
    {
        $beneficiaries = BeneficiaryPersonalDetail::whereIn('application_id', $applicationIds)
            ->get(['application_id', 'application_type', 'created_by_dist_code', 'created_by_local_body_code']);
        $groups = [];
        foreach ($beneficiaries as $ben) {
            $creatorType = $ben->creator();
            $key = $ben->created_by_dist_code . '|' . $ben->created_by_local_body_code . '|' . $creatorType;
            $groups[$key]['info'] = [
                'created_by_dist_code' => $ben->created_by_dist_code,
                'created_by_local_body_code' => $ben->created_by_local_body_code,
                'creator' => $creatorType
            ];
            $groups[$key]['types'][] = $ben->application_type;
        }
        foreach ($groups as $group) {
            $res = self::check($schemeId, $actionType, $group['types'], $group['info']);
            if (!$res['is_processed']) {
                return $res;
            }
        }
        return ['is_processed' => true];
    }

    /**
     * Evaluate all applicable standard quotas (Scheme, Location levels, User)
     * across Entry (0), Verification (1), Approval (2), and Marking (3).
     */
    public static function checkQuota(
        int $schemeId,
        int $actionType,
        array $selectedTypes = [],
        ?int $userId = null,
        array $location = [],
        int $incomingCount = 1
    ): array {
        $targets = self::buildTargetPairs($schemeId, $userId, $location);
        if (empty($targets)) {
            return ['is_processed' => true];
        }

        $rules = SchemeCapacity::active()
            ->standardQuota()
            ->withinDateWindow()
            ->select([
                'id', 'scheme_id', 'action_type', 'entry_type',
                'model_type', 'model_id', 'total_capacity', 'extra_condition',
                'valid_from', 'valid_to',
            ])
            ->where('scheme_id', $schemeId)
            ->where('action_type', $actionType)
            ->when(!empty($selectedTypes), function ($q) use ($selectedTypes) {
                $q->where(function ($inner) use ($selectedTypes) {
                    $inner->whereIn('entry_type', $selectedTypes)->orWhere('entry_type', 0);
                });
            })
            ->where(function ($q) use ($targets) {
                foreach ($targets as $pair) {
                    $q->orWhere(function ($sub) use ($pair) {
                        $sub->where('model_type', $pair['model_type'])
                            ->where('model_id', $pair['model_id']);
                    });
                }
            })
            ->get();

        foreach ($rules as $rule) {
            $used = self::countUsedForCapacity($rule, $schemeId, $actionType);
            $limit = (int) $rule->total_capacity;

            if (($used + $incomingCount) > $limit) {
                return [
                    'is_processed' => false,
                    'total_capacity' => $limit,
                    'already_entered' => $used,
                    'remaining_capacity' => max(0, $limit - $used),
                    'model' => class_basename($rule->model_type),
                    'rule_id' => $rule->id,
                ];
            }
        }

        return ['is_processed' => true];
    }

    /**
     * Evaluate active "Partially Open" rules for a blocked scheme/action/location,
     * optionally checking a specific application or Aadhaar token against the JSON whitelist.
     */
    public static function checkPartiallyOpen(
        int $schemeId,
        int $actionType,
        array $location = [],
        ?int $applicationId = null,
        ?string $aadhaarToken = null,
        ?int $entryType = null
    ): array {
        $rules = SchemeCapacity::active()
            ->partiallyOpen()
            ->withinDateWindow()
            ->select([
                'id', 'scheme_id', 'action_type', 'entry_type',
                'model_type', 'model_id', 'total_capacity', 'extra_condition',
                'valid_from', 'valid_to',
            ])
            ->where('scheme_id', $schemeId)
            ->where('action_type', $actionType)
            ->when($entryType !== null && in_array($entryType, [1, 2], true), function ($q) use ($entryType) {
                $q->whereIn('entry_type', [$entryType, 0]);
            })
            ->get();

        if ($rules->isEmpty()) {
            return ['allowed' => false, 'reason' => 'no_partially_open_rule', 'remaining' => 0];
        }

        $bestRule = null;
        $bestScore = -1;

        foreach ($rules as $rule) {
            if (!self::matchesPartiallyOpenLocation($rule, $location)) {
                continue;
            }
            $score = self::partiallyOpenSpecificityScore($rule);
            if ($score > $bestScore) {
                $bestScore = $score;
                $bestRule = $rule;
            }
        }

        if (!$bestRule) {
            return ['allowed' => false, 'reason' => 'location_mismatch', 'remaining' => 0];
        }

        $used = self::countUsedForCapacity($bestRule, $schemeId, $actionType);
        $hasLimit = $bestRule->total_capacity !== null && $bestRule->total_capacity !== '';
        $limit = $hasLimit ? (int) $bestRule->total_capacity : null;
        $remaining = $hasLimit ? max(0, $limit - $used) : null;

        if ($hasLimit && $remaining <= 0) {
            return [
                'allowed' => false,
                'reason' => 'quota_exhausted',
                'remaining' => 0,
                'total_capacity' => $limit,
                'rule' => $bestRule,
            ];
        }

        // Page/form open check (applicant Aadhaar not yet known)
        if ($aadhaarToken === null && $applicationId === null) {
            return [
                'allowed' => true,
                'reason' => 'partially_open_available',
                'remaining' => $remaining,
                'total_capacity' => $limit,
                'rule' => $bestRule,
            ];
        }

        $extra = is_array($bestRule->extra_condition) ? $bestRule->extra_condition : [];
        $allowedTokens = array_merge(
            (array) ($extra['aadhaar_tokens'] ?? []),
            (array) ($extra['aadhaar_hashes'] ?? [])
        );

        // If no Aadhaar whitelist is configured, allow any applicant within location/quota/date window
        if (empty($allowedTokens)) {
            return [
                'allowed' => true,
                'reason' => 'partially_open_no_aadhaar_restriction',
                'remaining' => $remaining,
                'total_capacity' => $limit,
                'rule' => $bestRule,
            ];
        }

        $candidateTokens = [];
        if ($aadhaarToken !== null && $aadhaarToken !== '') {
            $candidateTokens[] = $aadhaarToken;
        }
        if ($applicationId !== null) {
            $benAadhaar = BeneficiaryAadhaar::select('aadhaar_token', 'aadhaar_hash')
                ->where('application_id', $applicationId)
                ->first();
            if ($benAadhaar) {
                if (!empty($benAadhaar->aadhaar_token)) {
                    $candidateTokens[] = $benAadhaar->aadhaar_token;
                }
                if (!empty($benAadhaar->aadhaar_hash)) {
                    $candidateTokens[] = $benAadhaar->aadhaar_hash;
                }
            }
        }

        $matched = !empty($candidateTokens) && !empty(array_intersect($candidateTokens, $allowedTokens));

        return [
            'allowed' => $matched,
            'reason' => $matched ? 'aadhaar_whitelisted' : 'aadhaar_not_whitelisted',
            'remaining' => $remaining,
            'total_capacity' => $limit,
            'rule' => $bestRule,
        ];
    }

    /**
     * Count processed records matching a SchemeCapacity rule's action, target, and date window.
     */
    public static function countUsedForCapacity(SchemeCapacity $capacity, int $schemeId, int $actionType): int
    {
        $from = $capacity->valid_from ? Carbon::parse($capacity->valid_from) : null;
        $to = $capacity->valid_to ? Carbon::parse($capacity->valid_to) : null;
        $extra = is_array($capacity->extra_condition) ? $capacity->extra_condition : [];
        $extraScope = $extra['location_scope'] ?? [];
        $allowedTokens = array_values(array_filter((array) ($extra['aadhaar_tokens'] ?? [])));
        $allowedHashes = array_values(array_filter((array) ($extra['aadhaar_hashes'] ?? [])));

        if ($actionType === SchemeCapacity::ACTION_ENTRY) {
            $q = BeneficiaryPersonalDetail::where('scheme_id', $schemeId)
                ->whereIn('is_clean', [1, 2]);

            if ((int) $capacity->entry_type !== 0) {
                $q->where('application_type', (int) $capacity->entry_type);
            }
            if ($from) {
                $q->where('created_at', '>=', $from);
            }
            if ($to) {
                $q->where('created_at', '<=', $to);
            }

            self::applyModelScopeToBeneficiary($q, $capacity->model_type, (int) $capacity->model_id, $extraScope);
            self::applyAadhaarWhitelistFilter($q, 'application_id', $allowedTokens, $allowedHashes);
            return $q->count();
        }

        if ($actionType === SchemeCapacity::ACTION_VERIFICATION || $actionType === SchemeCapacity::ACTION_APPROVAL) {
            $opCode = $actionType === SchemeCapacity::ACTION_VERIFICATION ? 23 : 0;
            $opTypeId = self::getCachedCodemasterId($opCode);

            $q = AcceptRejectInfo::where('scheme_id', $schemeId)
                ->when($opTypeId, fn($inner) => $inner->where('op_type', $opTypeId));

            if ($from) {
                $q->where('created_at', '>=', $from);
            }
            if ($to) {
                $q->where('created_at', '<=', $to);
            }

            if ($capacity->model_type === User::class) {
                $q->where('user_id', (int) $capacity->model_id);
            } else {
                $contactFilters = self::extractContactFilters($capacity->model_type, (int) $capacity->model_id, $extraScope);
                if (!empty($contactFilters)) {
                    $q->whereIn('application_id', function ($sub) use ($contactFilters) {
                        $sub->select('application_id')->from('pension.beneficiary_contacts');
                        foreach ($contactFilters as $col => $val) {
                            $sub->where($col, $val);
                        }
                    });
                }
            }

            self::applyAadhaarWhitelistFilter($q, 'application_id', $allowedTokens, $allowedHashes);
            return $q->distinct('application_id')->count('application_id');
        }

        if ($actionType === SchemeCapacity::ACTION_MARKING) {
            $q = DynamicWorkflowRequest::where('scheme_id', $schemeId);

            if ($from) {
                $q->where('created_at', '>=', $from);
            }
            if ($to) {
                $q->where('created_at', '<=', $to);
            }

            if ($capacity->model_type === User::class) {
                $q->where('created_by', (int) $capacity->model_id);
            } else {
                $contactFilters = self::extractContactFilters($capacity->model_type, (int) $capacity->model_id, $extraScope);
                if (!empty($contactFilters)) {
                    $q->whereIn('ref_id', function ($sub) use ($contactFilters) {
                        $sub->select('application_id')->from('pension.beneficiary_contacts');
                        foreach ($contactFilters as $col => $val) {
                            $sub->where($col, $val);
                        }
                    });
                }
            }

            self::applyAadhaarWhitelistFilter($q, 'ref_id', $allowedTokens, $allowedHashes);
            return (!empty($allowedTokens) || !empty($allowedHashes))
                ? $q->distinct('ref_id')->count('ref_id')
                : $q->count();
        }

        return 0;
    }

    private static function applyAadhaarWhitelistFilter($query, string $appIdCol, array $allowedTokens, array $allowedHashes): void
    {
        if (empty($allowedTokens) && empty($allowedHashes)) {
            return;
        }

        $query->whereIn($appIdCol, function ($sub) use ($allowedTokens, $allowedHashes) {
            $sub->select('application_id')
                ->from('pension.beneficiary_aadhaars')
                ->where(function ($w) use ($allowedTokens, $allowedHashes) {
                    if (!empty($allowedTokens)) {
                        $w->whereIn('aadhaar_token', $allowedTokens);
                    }
                    if (!empty($allowedHashes)) {
                        $method = !empty($allowedTokens) ? 'orWhereIn' : 'whereIn';
                        $w->{$method}('aadhaar_hash', $allowedHashes);
                    }
                });
        });
    }

    private static function buildTargetPairs(int $schemeId, ?int $userId, array $location): array
    {
        $pairs = [
            ['model_type' => Scheme::class, 'model_id' => $schemeId],
        ];

        $map = [
            'district_id' => District::class,
            'subdivision_id' => Subdivision::class,
            'block_id' => Block::class,
            'municipality_id' => Municipality::class,
            'gp_id' => Panchayat::class,
            'ward_id' => Ward::class,
        ];

        foreach ($map as $key => $class) {
            if (!empty($location[$key])) {
                $pairs[] = ['model_type' => $class, 'model_id' => (int) $location[$key]];
            }
        }

        if ($userId) {
            $pairs[] = ['model_type' => User::class, 'model_id' => $userId];
        }

        return $pairs;
    }

    private static function extractContactFilters(string $modelType, int $modelId, array $extraScope = []): array
    {
        if (!empty($extraScope)) {
            $filters = [];
            if (!empty($extraScope['district_id'])) {
                $filters['district_id'] = (int) $extraScope['district_id'];
            }
            if (!empty($extraScope['rural_urban'])) {
                $filters['rural_urban'] = (int) $extraScope['rural_urban'];
            }
            if (!empty($extraScope['block_id'])) {
                $filters['blockurban'] = (int) $extraScope['block_id'];
            } elseif (!empty($extraScope['municipality_id'])) {
                $filters['blockurban'] = (int) $extraScope['municipality_id'];
            }
            if (!empty($extraScope['gp_id'])) {
                $filters['gpward'] = (int) $extraScope['gp_id'];
            } elseif (!empty($extraScope['ward_id'])) {
                $filters['gpward'] = (int) $extraScope['ward_id'];
            }
            return $filters;
        }

        return match ($modelType) {
            District::class => ['district_id' => $modelId],
            Block::class => ['rural_urban' => 2, 'blockurban' => $modelId],
            Municipality::class => ['rural_urban' => 1, 'blockurban' => $modelId],
            Panchayat::class => ['rural_urban' => 2, 'gpward' => $modelId],
            Ward::class => ['rural_urban' => 1, 'gpward' => $modelId],
            default => [],
        };
    }

    private static function applyModelScopeToBeneficiary($query, string $modelType, int $modelId, array $extraScope = []): void
    {
        if ($modelType === User::class) {
            $query->where('created_by', $modelId);
            return;
        }

        if ($modelType === Subdivision::class && empty($extraScope)) {
            $query->where('created_by_local_body_code', $modelId);
            return;
        }

        $contactFilters = self::extractContactFilters($modelType, $modelId, $extraScope);
        if (!empty($contactFilters)) {
            $query->whereHas('contact', function ($q) use ($contactFilters) {
                foreach ($contactFilters as $col => $val) {
                    $q->where($col, $val);
                }
            });
        }
    }

    private static function matchesPartiallyOpenLocation(SchemeCapacity $rule, array $location): bool
    {
        $scope = is_array($rule->extra_condition) ? ($rule->extra_condition['location_scope'] ?? []) : [];

        if (!empty($scope)) {
            foreach (['district_id', 'subdivision_id', 'rural_urban', 'block_id', 'municipality_id', 'gp_id', 'ward_id'] as $key) {
                if (!empty($scope[$key])) {
                    $ctx = $location[$key] ?? null;
                    if ($ctx === null || (int) $scope[$key] !== (int) $ctx) {
                        return false;
                    }
                }
            }
            return true;
        }

        return match ($rule->model_type) {
            Scheme::class => true,
            District::class => (int) ($location['district_id'] ?? 0) === (int) $rule->model_id,
            Subdivision::class => (int) ($location['subdivision_id'] ?? 0) === (int) $rule->model_id,
            Block::class => (int) ($location['block_id'] ?? 0) === (int) $rule->model_id,
            Municipality::class => (int) ($location['municipality_id'] ?? 0) === (int) $rule->model_id,
            Panchayat::class => (int) ($location['gp_id'] ?? 0) === (int) $rule->model_id,
            Ward::class => (int) ($location['ward_id'] ?? 0) === (int) $rule->model_id,
            default => false,
        };
    }

    private static function partiallyOpenSpecificityScore(SchemeCapacity $rule): int
    {
        $scope = is_array($rule->extra_condition) ? ($rule->extra_condition['location_scope'] ?? []) : [];
        if (!empty($scope)) {
            $score = 1;
            if (!empty($scope['gp_id']) || !empty($scope['ward_id'])) $score += 50;
            if (!empty($scope['block_id']) || !empty($scope['municipality_id'])) $score += 40;
            if (!empty($scope['subdivision_id'])) $score += 30;
            if (!empty($scope['district_id'])) $score += 20;
            if (!empty($scope['rural_urban'])) $score += 5;
            return $score;
        }

        return match ($rule->model_type) {
            Panchayat::class, Ward::class => 51,
            Block::class, Municipality::class => 41,
            Subdivision::class => 31,
            District::class => 21,
            default => 1,
        };
    }
}